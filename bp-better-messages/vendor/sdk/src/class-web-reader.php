<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Web_Reader' ) ) {

    final class WordPlus_SDK_Web_Reader
    {
        const BYTES = 2097152;

        const ROBOTS_BYTES = 524288;

        const TIMEOUT = 10;

        const REDIRECTS = 5;

        const REDIRECT_CODES = array( 301, 302, 303, 307, 308 );

        public function fetch( $url, array $args = array() )
        {
            $bytes   = isset( $args['bytes'] ) ? max( 1024, (int) $args['bytes'] ) : self::BYTES;
            $timeout = isset( $args['timeout'] ) ? max( 1, (int) $args['timeout'] ) : self::TIMEOUT;
            $headers = array( 'Accept' => isset( $args['accept'] ) ? (string) $args['accept'] : 'text/html,application/xhtml+xml,text/markdown,text/plain,application/xml;q=0.9,*/*;q=0.5' );

            if ( ! empty( $args['etag'] ) ) {
                $headers['If-None-Match'] = (string) $args['etag'];
            }
            if ( ! empty( $args['modified'] ) ) {
                $headers['If-Modified-Since'] = (string) $args['modified'];
            }

            $private = $this->private_allowed( $url );
            $current = trim( (string) $url );

            for ( $hop = 0; ; $hop++ ) {
                $pin = $this->guard( $current, $private );
                if ( is_wp_error( $pin ) ) {
                    return $pin;
                }

                $pinned = function ( $handle ) use ( $pin ) {
                    if ( ! empty( $pin ) && defined( 'CURLOPT_RESOLVE' ) ) {
                        curl_setopt( $handle, CURLOPT_RESOLVE, $pin ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                    }
                };
                add_action( 'http_api_curl', $pinned, 10, 1 );
                $request  = array(
                    'timeout'             => $timeout,
                    'redirection'         => 0,
                    'limit_response_size' => $bytes + 1,
                    'headers'             => $headers,
                );
                $response = $private ? wp_remote_get( $current, $request ) : wp_safe_remote_get( $current, $request );
                remove_filter( 'http_api_curl', $pinned, 10 );

                if ( is_wp_error( $response ) ) {
                    $timed = false !== stripos( $response->get_error_message(), 'timed out' );

                    return self::refused( $timed ? 'timeout' : 'unreachable', $timed ? _x( 'The site took too long to answer.', 'Web reader', 'wordplus-sdk' ) : _x( 'The site did not answer.', 'Web reader', 'wordplus-sdk' ) );
                }

                $status = (int) wp_remote_retrieve_response_code( $response );

                if ( in_array( $status, self::REDIRECT_CODES, true ) ) {
                    $location = self::header( $response, 'location' );
                    if ( '' === $location ) {
                        return self::refused( 'redirect', _x( 'The site sent the reader on without saying where.', 'Web reader', 'wordplus-sdk' ) );
                    }
                    if ( $hop >= self::REDIRECTS ) {
                        return self::refused( 'redirects', _x( 'The address sends the reader on too many times.', 'Web reader', 'wordplus-sdk' ) );
                    }
                    $current = self::absolute( $location, $current );
                    continue;
                }

                $body = 304 === $status ? '' : (string) wp_remote_retrieve_body( $response );
                if ( strlen( $body ) > $bytes ) {
                    return self::refused( 'too_big', _x( 'The page is too long to read.', 'Web reader', 'wordplus-sdk' ) );
                }

                $type = strtolower( trim( (string) strtok( self::header( $response, 'content-type' ), ';' ) ) );

                return array(
                    'status'   => $status,
                    'url'      => $current,
                    'body'     => $body,
                    'type'     => $type,
                    'etag'     => self::header( $response, 'etag' ),
                    'modified' => self::header( $response, 'last-modified' ),
                );
            }
        }

        public function checked( $url )
        {
            return $this->guard( trim( (string) $url ), $this->private_allowed( $url ) );
        }

        private function private_allowed( $url )
        {
            return true === apply_filters( 'wordplus_web_reader_private', false, (string) $url );
        }

        private function guard( $url, $private )
        {
            $parts = '' === $url ? false : wp_parse_url( $url );
            if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return self::refused( 'invalid', _x( 'Give the full address, starting with https.', 'Web reader', 'wordplus-sdk' ) );
            }
            if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
                return self::refused( 'http', _x( 'Only https addresses are read, so what is read cannot be changed on the way.', 'Web reader', 'wordplus-sdk' ) );
            }
            if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
                return self::refused( 'invalid', _x( 'Give the address alone, with no name or password in it.', 'Web reader', 'wordplus-sdk' ) );
            }

            $address = $this->address_class();
            if ( '' === $address ) {
                return array();
            }

            $where = call_user_func( array( $address, 'read' ), strtok( $url, '#' ), '' );
            if ( is_wp_error( $where ) ) {
                $data = $where->get_error_data();
                $why  = is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : '';

                if ( 'unpinned' === $why ) {
                    return self::refused( 'unpinned', $where->get_error_message() );
                }

                return 'unknown' === $why
                    ? self::refused( 'unknown', _x( 'No site was found at this address.', 'Web reader', 'wordplus-sdk' ) )
                    : self::refused( 'private', _x( 'This address is not on the internet, so it is not read.', 'Web reader', 'wordplus-sdk' ) );
            }

            if ( constant( $address . '::PUBLIC' ) !== $where['network'] && ! $private ) {
                return self::refused( 'private', _x( 'This address is not on the internet, so it is not read.', 'Web reader', 'wordplus-sdk' ) );
            }

            $pin = isset( $where['pin'] ) ? (array) $where['pin'] : array();

            if ( ! empty( $pin ) && ! method_exists( $address, 'can_pin' ) && ! ( function_exists( 'curl_exec' ) && defined( 'CURLOPT_RESOLVE' ) && defined( 'CURL_VERSION_SSL' ) && function_exists( 'curl_version' ) && ( (int) ( curl_version()['features'] ?? 0 ) & CURL_VERSION_SSL ) ) ) {
                return self::refused( 'unpinned', _x( 'This server cannot hold a request to the address it checked, as PHP here has no cURL with TLS, so the address is not called. Ask your host to turn on cURL for PHP.', 'MCP', 'wordplus-sdk' ) );
            }

            return $pin;
        }

        private function address_class()
        {
            if ( ! class_exists( 'WordPlus_SDK_AI_MCP_Address' ) && class_exists( 'WordPlus_SDK' ) ) {
                $sdk  = WordPlus_SDK::instance();
                $file = method_exists( $sdk, 'has_part' ) && $sdk->has_part( 'ai' ) ? $sdk->path( 'src/ai/class-mcp-address.php' ) : '';
                if ( '' !== $file && is_readable( $file ) ) {
                    require_once $file;
                }
            }

            return class_exists( 'WordPlus_SDK_AI_MCP_Address' ) ? 'WordPlus_SDK_AI_MCP_Address' : '';
        }

        public function robots( $url )
        {
            $parts = wp_parse_url( (string) $url );
            if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
                return self::refused( 'invalid', _x( 'Give the full address, starting with https.', 'Web reader', 'wordplus-sdk' ) );
            }

            $origin   = 'https://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
            $response = $this->fetch( $origin . '/robots.txt', array( 'bytes' => self::ROBOTS_BYTES, 'accept' => 'text/plain' ) );

            if ( is_wp_error( $response ) ) {
                $data = $response->get_error_data();
                $why  = is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : '';
                if ( 'too_big' === $why ) {
                    return array();
                }

                return in_array( $why, array( 'invalid', 'http', 'private', 'unknown' ), true )
                    ? $response
                    : self::refused( 'robots', _x( 'The robots.txt of the site did not answer, so it is read later.', 'Web reader', 'wordplus-sdk' ) );
            }
            if ( $response['status'] >= 500 ) {
                return self::refused( 'robots', _x( 'The robots.txt of the site did not answer, so it is read later.', 'Web reader', 'wordplus-sdk' ) );
            }
            if ( 200 !== $response['status'] ) {
                return array();
            }

            return self::robots_rules( $response['body'] );
        }

        public static function robots_rules( $text, $name = 'wordpress' )
        {
            $groups  = array();
            $current = null;
            $agents  = true;

            foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
                $line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
                if ( ! preg_match( '/^([a-z-]+)\s*:\s*(.*)$/i', $line, $m ) ) {
                    continue;
                }
                $field = strtolower( $m[1] );
                $value = trim( $m[2] );

                if ( 'user-agent' === $field ) {
                    if ( ! $agents || null === $current ) {
                        $groups[] = array( 'agents' => array(), 'rules' => array() );
                        $current  = count( $groups ) - 1;
                    }
                    $groups[ $current ]['agents'][] = strtolower( $value );
                    $agents                         = true;
                    continue;
                }

                $agents = false;
                if ( null !== $current && ( 'allow' === $field || 'disallow' === $field ) && '' !== $value ) {
                    $groups[ $current ]['rules'][] = array( 'allow' => 'allow' === $field, 'path' => $value );
                }
            }

            $own = array();
            $all = array();
            foreach ( $groups as $group ) {
                foreach ( $group['agents'] as $agent ) {
                    if ( '*' === $agent ) {
                        $all = array_merge( $all, $group['rules'] );
                    } elseif ( '' !== $agent && 0 === strpos( strtolower( $name ), $agent ) ) {
                        $own = array_merge( $own, $group['rules'] );
                    }
                }
            }

            return empty( $own ) ? $all : $own;
        }

        public static function robots_sitemaps( $text )
        {
            $found = array();
            foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
                $line = trim( (string) preg_replace( '/\s#.*$/', '', $line ) );
                if ( preg_match( '/^sitemap\s*:\s*(\S+)$/i', $line, $m ) && ! in_array( $m[1], $found, true ) ) {
                    $found[] = $m[1];
                }
            }

            return $found;
        }

        public static function allowed( array $rules, $url )
        {
            $parts = wp_parse_url( (string) $url );
            $path  = ( is_array( $parts ) && isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/' ) . ( is_array( $parts ) && isset( $parts['query'] ) ? '?' . $parts['query'] : '' );

            if ( '/robots.txt' === $path ) {
                return true;
            }

            $best  = -1;
            $allow = true;
            foreach ( $rules as $rule ) {
                $pattern = (string) $rule['path'];
                $anchor  = '$' === substr( $pattern, -1 );
                $regex   = '#^' . str_replace( '\*', '.*', preg_quote( $anchor ? substr( $pattern, 0, -1 ) : $pattern, '#' ) ) . ( $anchor ? '$' : '' ) . '#';

                if ( ! preg_match( $regex, $path ) && ! preg_match( $regex, rawurldecode( $path ) ) ) {
                    continue;
                }

                $length = strlen( $pattern );
                if ( $length > $best || ( $length === $best && ! empty( $rule['allow'] ) ) ) {
                    $best  = $length;
                    $allow = ! empty( $rule['allow'] );
                }
            }

            return $allow;
        }

        public static function kind( $url, $body, $type = '' )
        {
            $head = ltrim( substr( (string) $body, 0, 4096 ), "\xEF\xBB\xBF \t\r\n" );
            $path = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
            $name = basename( $path );
            $type = strtolower( (string) $type );

            if ( preg_match( '/<(?:\w+:)?(urlset|sitemapindex)\b/i', $head ) ) {
                return 'sitemap';
            }
            if ( preg_match( '/^(<\?xml[^>]*>\s*)?(<!doctype\s+html|<html\b|<head\b|<body\b)/i', $head ) ) {
                return 'page';
            }
            if ( 'llms.txt' === $name || ( 'llms-full.txt' !== $name && self::is_llms( (string) $body ) ) ) {
                return 'llms';
            }
            if ( false !== strpos( $type, 'html' ) && '<' === substr( $head, 0, 1 ) ) {
                return 'page';
            }

            return 'text';
        }

        private static function is_llms( $text )
        {
            $lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ), 'strlen' ) );
            if ( empty( $lines ) || 0 !== strpos( $lines[0], '# ' ) ) {
                return false;
            }

            $links = 0;
            $other = 0;
            foreach ( array_slice( $lines, 1 ) as $line ) {
                if ( preg_match( '/^#{2,6}\s|^>/', $line ) ) {
                    continue;
                }
                if ( null !== self::link_line( $line ) ) {
                    ++$links;
                } else {
                    ++$other;
                }
            }

            return $links >= 3 && $links >= 2 * $other;
        }

        public static function llms( $text, $base )
        {
            $out     = array( 'title' => '', 'summary' => '', 'sections' => array() );
            $current = -1;
            $code    = false;

            foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
                $trimmed = trim( $line );
                if ( preg_match( '/^(```|~~~)/', $trimmed ) ) {
                    $code = ! $code;
                    continue;
                }
                if ( $code || '' === $trimmed ) {
                    continue;
                }

                if ( '' === $out['title'] && preg_match( '/^#\s+(.+)$/', $trimmed, $m ) ) {
                    $out['title'] = trim( $m[1] );
                    continue;
                }
                if ( preg_match( '/^##\s+(.+?)\s*#*$/', $trimmed, $m ) ) {
                    $out['sections'][] = array( 'title' => trim( $m[1] ), 'optional' => 'optional' === strtolower( trim( $m[1] ) ), 'links' => array() );
                    $current           = count( $out['sections'] ) - 1;
                    continue;
                }
                if ( -1 === $current && '' === $out['summary'] && preg_match( '/^>\s*(.*)$/', $trimmed, $m ) ) {
                    $out['summary'] = trim( $m[1] );
                    continue;
                }

                $link = self::link_line( $trimmed );
                if ( null === $link ) {
                    continue;
                }
                $url = self::absolute( $link['url'], $base );
                if ( ! preg_match( '#^https?://#i', $url ) ) {
                    continue;
                }
                if ( -1 === $current ) {
                    array_unshift( $out['sections'], array( 'title' => '', 'optional' => false, 'links' => array() ) );
                    $current = 0;
                }
                $out['sections'][ $current ]['links'][] = array( 'title' => $link['title'], 'url' => $url, 'note' => $link['note'] );
            }

            return $out;
        }

        private static function link_line( $line )
        {
            if ( ! preg_match( '/^[-*+]\s+\[([^\]]*)\]\(\s*<?([^)\s>]+)>?(?:\s+"[^"]*")?\s*\)\s*(?::\s*(.*))?$/', trim( $line ), $m ) ) {
                return null;
            }

            return array( 'title' => trim( $m[1] ), 'url' => trim( $m[2] ), 'note' => isset( $m[3] ) ? trim( $m[3] ) : '' );
        }

        public static function sitemap( $xml, $base )
        {
            $xml      = (string) $xml;
            $index    = 1 === preg_match( '/<(?:\w+:)?sitemapindex\b/i', $xml );
            $urls     = array();
            $modified = array();

            preg_match_all( '#<((?:\w+:)?(?:url|sitemap))\b[^>]*>(.*?)</\1\s*>#is', $xml, $blocks );
            foreach ( $blocks[2] as $block ) {
                if ( ! preg_match( '#<(?:\w+:)?loc\b[^>]*>(.*?)</(?:\w+:)?loc\s*>#is', $block, $loc ) ) {
                    continue;
                }
                $url = self::xml_text( $loc[1] );
                if ( ! preg_match( '#^https?://#i', $url ) || isset( $urls[ $url ] ) ) {
                    continue;
                }
                $urls[ $url ] = true;
                if ( preg_match( '#<(?:\w+:)?lastmod\b[^>]*>(.*?)</(?:\w+:)?lastmod\s*>#is', $block, $last ) ) {
                    $modified[ $url ] = self::xml_text( $last[1] );
                }
            }

            return array( 'index' => $index, 'urls' => array_keys( $urls ), 'modified' => $modified );
        }

        private static function xml_text( $value )
        {
            $value = (string) preg_replace( '/<!\[CDATA\[(.*?)\]\]>/s', '$1', (string) $value );

            return trim( html_entity_decode( $value, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
        }

        public static function page( $html )
        {
            $html = (string) $html;
            $html = (string) preg_replace( '/<!--.*?(-->|$)/s', ' ', $html );
            $html = (string) preg_replace( '#<(script|style|noscript|template|svg|iframe|object|embed|canvas|select|textarea|button)\b[^>]*>.*?</\1\s*>#is', ' ', $html );
            $html = (string) preg_replace( '#<(script|style|link|meta\s+http-equiv)\b[^>]*/?>#i', ' ', $html );
            $html = (string) preg_replace( '#<a\b[^>]*>\s*(?:\#|&\#8203;|\x{200B}|\x{00B6}|\x{00A7}|&para;|&sect;|&\#182;)\s*</a>#iu', '', $html );

            $noindex = false;
            if ( preg_match_all( '#<meta\b[^>]*>#i', $html, $metas ) ) {
                foreach ( $metas[0] as $meta ) {
                    if ( preg_match( '#\bname\s*=\s*["\']?(robots|wordpress)\b#i', $meta ) && preg_match( '#\bcontent\s*=\s*["\']([^"\']*)#i', $meta, $content ) && preg_match( '/\b(noindex|none)\b/i', $content[1] ) ) {
                        $noindex = true;
                    }
                }
            }

            $title = preg_match( '#<title\b[^>]*>(.*?)</title\s*>#is', $html, $m ) ? self::plain( $m[1] ) : '';

            $main = class_exists( 'DOMDocument' ) ? self::main_by_dom( $html ) : null;
            if ( null === $main ) {
                $main = self::main_by_text( $html );
            }

            $heading = preg_match( '#<h1\b[^>]*>(.*?)</h1\s*>#is', $main, $h ) ? self::plain( $h[1] ) : '';
            if ( '' === $heading && '' !== $title ) {
                $parts   = preg_split( '/\s+[|–—·•»-]\s+/u', $title );
                $heading = mb_strlen( (string) $parts[0] ) >= 3 ? (string) $parts[0] : $title;
            }

            return array( 'title' => '' !== $heading ? $heading : $title, 'html' => $main, 'noindex' => $noindex );
        }

        private static function main_by_dom( $html )
        {
            $doc      = new DOMDocument();
            $previous = libxml_use_internal_errors( true );
            $loaded   = $doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );
            if ( ! $loaded ) {
                return null;
            }

            $xpath = new DOMXPath( $doc );
            $main  = $xpath->query( '//main | //*[@role="main"]' )->item( 0 );
            if ( null === $main ) {
                $main = $xpath->query( '//body' )->item( 0 );
            }
            if ( null === $main ) {
                return null;
            }

            $articles = $xpath->query( './/article', $main );
            if ( 1 === $articles->length ) {
                $main = $articles->item( 0 );
            }

            if ( 'body' !== strtolower( $main->nodeName ) ) {
                $headings = array();
                foreach ( $xpath->query( './/header//h1[not(ancestor-or-self::*[@aria-hidden="true" or @hidden])]', $main ) as $heading ) {
                    $headings[] = $heading;
                }
                foreach ( $headings as $heading ) {
                    $header = null;
                    for ( $node = $heading->parentNode; $node && ! $node->isSameNode( $main ); $node = $node->parentNode ) {
                        if ( in_array( strtolower( $node->nodeName ), array( 'nav', 'aside', 'footer', 'form', 'dialog' ), true ) ) {
                            $header = null;
                            break;
                        }
                        if ( 'header' === strtolower( $node->nodeName ) ) {
                            $header = $node;
                        }
                    }
                    if ( $header && $header->parentNode ) {
                        $header->parentNode->insertBefore( $heading, $header );
                    }
                }
            }

            $away = array();
            foreach ( $xpath->query( './/nav | .//header | .//footer | .//aside | .//form | .//dialog | .//*[@role="navigation" or @role="banner" or @role="contentinfo" or @role="complementary" or @role="search" or @aria-hidden="true" or @hidden]', $main ) as $node ) {
                $away[] = $node;
            }
            foreach ( $xpath->query( './/*[@class or @id]', $main ) as $node ) {
                $names = ( $node instanceof DOMElement ? $node->getAttribute( 'class' ) . ' ' . $node->getAttribute( 'id' ) : '' );
                if ( preg_match( '/(^|[\s_-])(sidebar|breadcrumbs?|navbar|menu|toc|table-?of-?contents|tableofcontents|cookies?|skip-?link|pagination|share|social)([\s_-]|$)/i', $names ) ) {
                    $away[] = $node;
                }
            }
            foreach ( $away as $node ) {
                if ( $node->parentNode ) {
                    $node->parentNode->removeChild( $node );
                }
            }

            $out = '';
            foreach ( $main->childNodes as $child ) {
                $out .= $doc->saveHTML( $child );
            }

            return $out;
        }

        private static function main_by_text( $html )
        {
            $own = false;
            foreach ( array( '#<main\b[^>]*>(.*)</main\s*>#is', '#<article\b[^>]*>(.*)</article\s*>#is', '#<body\b[^>]*>(.*)</body\s*>#is' ) as $index => $pattern ) {
                if ( preg_match( $pattern, $html, $m ) ) {
                    $html = $m[1];
                    $own  = $index < 2;
                    break;
                }
            }

            if ( $own ) {
                $html = (string) preg_replace_callback(
                    '#<header\b[^>]*>(.*?)</header\s*>#is',
                    function ( $header ) {
                        return preg_match_all( '#<h1\b[^>]*>.*?</h1\s*>#is', $header[1], $headings ) ? ' ' . implode( ' ', $headings[0] ) . ' ' : ' ';
                    },
                    $html
                );
            }

            return (string) preg_replace( '#<(nav|header|footer|aside|form)\b[^>]*>.*?</\1\s*>#is', ' ', $html );
        }

        private static function plain( $html )
        {
            return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
        }

        public static function sections( $text )
        {
            $sections = array( array( 'heading' => '', 'level' => 0, 'lines' => array() ) );
            $code     = false;
            $last     = 0;

            foreach ( preg_split( '/\r\n|\r|\n/', ltrim( (string) $text, "\xEF\xBB\xBF" ) ) as $line ) {
                $trimmed = rtrim( $line );
                if ( preg_match( '/^\s*(```|~~~)/', $trimmed ) ) {
                    $code = ! $code;
                    continue;
                }
                if ( ! $code && preg_match( '/^(#{1,6})\s+(.+?)\s*#*\s*$/', $trimmed, $m ) ) {
                    $sections[] = array( 'heading' => self::inline( $m[2] ), 'level' => strlen( $m[1] ), 'lines' => array() );
                    $last       = count( $sections ) - 1;
                    continue;
                }
                $words = $code ? trim( $trimmed ) : self::inline( $trimmed );
                if ( '' !== $words ) {
                    $sections[ $last ]['lines'][] = $words;
                }
            }

            return array_values(
                array_filter(
                    $sections,
                    function ( $section ) {
                        return '' !== $section['heading'] || ! empty( $section['lines'] );
                    }
                )
            );
        }

        private static function inline( $line )
        {
            $line = (string) preg_replace( '/!\[([^\]]*)\]\([^)]*\)/', '$1', (string) $line );
            $line = (string) preg_replace( '/\[([^\]]+)\]\([^)]*\)/', '$1', $line );
            $line = (string) preg_replace( '/(\*\*|__|`)/', '', $line );

            return trim( (string) preg_replace( '/\s+/u', ' ', $line ) );
        }

        public static function absolute( $link, $base )
        {
            $link = trim( (string) $link );
            $link = (string) strtok( $link, '#' );

            if ( '' === $link ) {
                return (string) strtok( (string) $base, '#' );
            }
            if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $link ) ) {
                return $link;
            }

            $parts = wp_parse_url( (string) $base );
            if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
                return $link;
            }

            $origin = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
            if ( 0 === strpos( $link, '//' ) ) {
                return ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . ':' . $link;
            }
            if ( '/' === $link[0] ) {
                return $origin . self::dots( $link );
            }
            if ( '?' === $link[0] ) {
                return $origin . ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . $link;
            }

            $dir = isset( $parts['path'] ) ? substr( $parts['path'], 0, (int) strrpos( $parts['path'], '/' ) + 1 ) : '/';

            return $origin . self::dots( ( '' === $dir ? '/' : $dir ) . $link );
        }

        private static function dots( $path )
        {
            $query = '';
            if ( false !== strpos( $path, '?' ) ) {
                list( $path, $query ) = explode( '?', $path, 2 );
                $query                = '?' . $query;
            }

            $out = array();
            foreach ( explode( '/', $path ) as $segment ) {
                if ( '..' === $segment ) {
                    if ( count( $out ) > 1 ) {
                        array_pop( $out );
                    }
                } elseif ( '.' !== $segment ) {
                    $out[] = $segment;
                }
            }
            $joined = implode( '/', $out );
            if ( ( '..' === substr( $path, -2 ) || '.' === substr( $path, -1 ) ) && '/' !== substr( $joined, -1 ) ) {
                $joined .= '/';
            }

            return ( '' === $joined || '/' !== $joined[0] ? '/' . $joined : $joined ) . $query;
        }

        public static function same_site( $a, $b )
        {
            $host = function ( $url ) {
                return (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) );
            };

            return '' !== $host( $a ) && $host( $a ) === $host( $b );
        }

        private static function header( $response, $name )
        {
            $value = wp_remote_retrieve_header( $response, $name );

            return is_array( $value ) ? (string) end( $value ) : (string) $value;
        }

        private static function refused( $code, $message )
        {
            return new WP_Error( 'wordplus_web_' . $code, $message, array( 'why' => $code ) );
        }
    }
}
