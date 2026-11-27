<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Web_Search' ) ) {

    final class WordPlus_SDK_Web_Search
    {
        const KINDS = array( 'wordpress', 'algolia', 'meilisearch', 'typesense', 'json' );

        const KEYED = array( 'algolia', 'meilisearch', 'typesense' );

        const BYTES = 524288;

        const TIMEOUT = 3.0;

        const TOTAL = 4.0;

        const LEAST = 0.25;

        const LOCATE_TIMEOUT = 5;

        const MOST = 5;

        const LIST_MOST = 20;

        const DEPTH = 32;

        const WORDS = 200;

        const TEXT = 1500;

        const QUERY = '{query}';

        const LIMIT = '{limit}';

        const HEADERS_REFUSED = array( 'host', 'cookie', 'set-cookie', 'content-length', 'content-type', 'transfer-encoding', 'connection', 'referer', 'origin', 'user-agent', 'accept', 'accept-encoding', 'te', 'upgrade', 'expect', 'forwarded', 'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-proto', 'x-real-ip', 'proxy-authorization' );

        const FIELDS = array(
            'meilisearch' => array(
                'list'  => 'hits',
                'title' => array( 'title', 'hierarchy_lvl1', 'hierarchy_radio_lvl1', 'name', 'hierarchy_lvl0' ),
                'url'   => array( 'url', 'link', 'permalink' ),
                'text'  => array( 'content', 'text', 'description', 'excerpt', 'body' ),
            ),
            'typesense'   => array(
                'list'  => 'hits',
                'title' => array( 'title', 'hierarchy.lvl1', 'name', 'hierarchy.lvl0' ),
                'url'   => array( 'url', 'link', 'permalink' ),
                'text'  => array( 'content', 'text', 'description', 'excerpt', 'body' ),
            ),
            'json'        => array(
                'list'  => '',
                'title' => array( 'title', 'name', 'label' ),
                'url'   => array( 'url', 'link', 'permalink', 'href' ),
                'text'  => array( 'content', 'text', 'excerpt', 'snippet', 'summary', 'description', 'body' ),
            ),
        );

        public static $clock = null;

        private $reader;

        public function __construct( $reader = null )
        {
            $this->reader = $reader;
        }

        private function reader()
        {
            if ( null === $this->reader ) {
                $this->reader = function_exists( 'wordplus_web_reader' ) ? wordplus_web_reader() : null;
                if ( null === $this->reader ) {
                    require_once __DIR__ . '/class-web-reader.php';
                    $this->reader = new WordPlus_SDK_Web_Reader();
                }
            }

            return $this->reader;
        }

        private static function now()
        {
            return is_callable( self::$clock ) ? (float) call_user_func( self::$clock ) : microtime( true );
        }

        public static function settings( array $args )
        {
            $kind = sanitize_key( (string) ( isset( $args['kind'] ) ? $args['kind'] : '' ) );
            $out  = array(
                'kind'      => $kind,
                'address'   => '',
                'host'      => '',
                'header'    => '',
                'prefix'    => '',
                'headers'   => array(),
                'needs_key' => in_array( $kind, self::KEYED, true ),
                'list'      => '',
                'title'     => array(),
                'url'       => array(),
                'text'      => array(),
                'fields'    => array(),
            );

            switch ( $kind ) {
                case 'wordpress':
                    $site = self::origin( isset( $args['site'] ) ? $args['site'] : ( isset( $args['url'] ) ? $args['url'] : '' ), true );
                    if ( is_wp_error( $site ) ) {
                        return $site;
                    }
                    $out['address'] = $site . '/wp-json/wp/v2/search?search=' . self::QUERY . '&per_page=' . self::LIMIT . '&_embed=self';
                    $out['fields']  = array( 'site' => $site );
                    break;

                case 'algolia':
                    $app   = strtoupper( trim( (string) ( isset( $args['app'] ) ? $args['app'] : '' ) ) );
                    $index = trim( (string) ( isset( $args['index'] ) ? $args['index'] : '' ) );
                    if ( ! preg_match( '/^[A-Z0-9]{6,32}$/', $app ) ) {
                        return self::refused( 'app', _x( 'Give the Application ID, letters and digits as Algolia shows it.', 'Web search', 'wordplus-sdk' ) );
                    }
                    if ( ! preg_match( '/^[A-Za-z0-9_.\-]{1,128}$/', $index ) ) {
                        return self::refused( 'index', _x( 'Give the name of the index.', 'Web search', 'wordplus-sdk' ) );
                    }
                    $out['address'] = 'https://' . strtolower( $app ) . '-dsn.algolia.net/1/indexes/' . rawurlencode( $index ) . '?query=' . self::QUERY . '&hitsPerPage=' . self::LIMIT;
                    $out['header']  = 'X-Algolia-API-Key';
                    $out['headers'] = array( 'X-Algolia-Application-Id' => $app );
                    $out['list']    = 'hits';
                    $out['fields']  = array( 'app' => $app, 'index' => $index );
                    break;

                case 'meilisearch':
                    $host  = self::origin( isset( $args['host'] ) ? $args['host'] : '', true );
                    $index = trim( (string) ( isset( $args['index'] ) ? $args['index'] : '' ) );
                    if ( is_wp_error( $host ) ) {
                        return $host;
                    }
                    if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,400}$/', $index ) ) {
                        return self::refused( 'index', _x( 'Give the name of the index.', 'Web search', 'wordplus-sdk' ) );
                    }
                    $out['address'] = $host . '/indexes/' . $index . '/search?q=' . self::QUERY . '&limit=' . self::LIMIT;
                    $out['header']  = 'Authorization';
                    $out['prefix']  = 'Bearer ';
                    $out['fields']  = array( 'host' => $host, 'index' => $index );
                    break;

                case 'typesense':
                    $host       = self::origin( isset( $args['host'] ) ? $args['host'] : '', true );
                    $collection = trim( (string) ( isset( $args['collection'] ) ? $args['collection'] : '' ) );
                    $by         = self::names( isset( $args['fields'] ) ? $args['fields'] : '' );
                    if ( is_wp_error( $host ) ) {
                        return $host;
                    }
                    if ( ! preg_match( '/^[A-Za-z0-9_.\-]{1,128}$/', $collection ) ) {
                        return self::refused( 'collection', _x( 'Give the name of the collection.', 'Web search', 'wordplus-sdk' ) );
                    }
                    if ( is_wp_error( $by ) ) {
                        return $by;
                    }
                    $by             = empty( $by ) ? array( 'content' ) : $by;
                    $out['address'] = $host . '/collections/' . $collection . '/documents/search?q=' . self::QUERY . '&query_by=' . rawurlencode( implode( ',', $by ) ) . '&per_page=' . self::LIMIT;
                    $out['header']  = 'X-TYPESENSE-API-KEY';
                    $out['fields']  = array( 'host' => $host, 'collection' => $collection, 'fields' => implode( ',', $by ) );
                    break;

                case 'json':
                    $address = self::address( isset( $args['address'] ) ? $args['address'] : '' );
                    if ( is_wp_error( $address ) ) {
                        return $address;
                    }
                    $header = trim( (string) ( isset( $args['header'] ) ? $args['header'] : '' ) );
                    if ( '' !== $header && ( ! preg_match( '/^[A-Za-z0-9\-]{1,64}$/', $header ) || in_array( strtolower( $header ), self::HEADERS_REFUSED, true ) ) ) {
                        return self::refused( 'header', _x( 'Give the name of the header of the key, such as Authorization or X-API-Key.', 'Web search', 'wordplus-sdk' ) );
                    }
                    $out['address']   = $address;
                    $out['header']    = $header;
                    $out['needs_key'] = '' !== $header;
                    $out['fields']    = array( 'address' => $address, 'header' => $header );
                    break;

                default:
                    return self::refused( 'kind', _x( 'Choose what answers the search.', 'Web search', 'wordplus-sdk' ) );
            }

            if ( isset( self::FIELDS[ $kind ] ) ) {
                foreach ( array( 'list', 'title', 'url', 'text' ) as $name ) {
                    $given = trim( (string) ( isset( $args[ $name ] ) ? $args[ $name ] : '' ) );
                    if ( '' !== $given && ! preg_match( '/^[A-Za-z0-9_\-]+(\.[A-Za-z0-9_\-]+)*$/', $given ) ) {
                        return self::refused( 'path', _x( 'Give where the results are by the names in the answer, such as hits or document.title.', 'Web search', 'wordplus-sdk' ) );
                    }
                    if ( 'list' === $name ) {
                        $out['list'] = '' !== $given ? $given : self::FIELDS[ $kind ]['list'];
                    } else {
                        $out[ $name ] = '' !== $given ? array( $given ) : self::FIELDS[ $kind ][ $name ];
                    }
                    if ( '' !== $given ) {
                        $out['fields'][ $name ] = $given;
                    }
                }
            }

            $host = self::host_of( $out['address'] );
            if ( '' === $host ) {
                return self::refused( 'address', _x( 'Give the full address, starting with https.', 'Web search', 'wordplus-sdk' ) );
            }
            $out['host'] = $host;

            $port = (int) wp_parse_url( str_replace( array( self::QUERY, self::LIMIT ), array( 'q', '5' ), $out['address'] ), PHP_URL_PORT );
            if ( $port > 0 && ! in_array( $port, array( 80, 443, 8080 ), true ) && true !== apply_filters( 'wordplus_web_reader_private', false, (string) $out['address'] ) ) {
                return self::refused( 'port', _x( 'Searches are asked on the port of https, 443. Give the address the search answers at without a port, as its own pages are served.', 'Web search', 'wordplus-sdk' ) );
            }

            return $out;
        }

        private static function origin( $given, $path )
        {
            $url = trim( (string) $given );
            $url = '' !== $url && ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? 'https://' . $url : $url;
            $got = self::checked_url( $url );
            if ( is_wp_error( $got ) ) {
                return $got;
            }

            return 'https://' . $got['authority'] . ( $path ? rtrim( $got['path'], '/' ) : '' );
        }

        private static function address( $given )
        {
            $url = trim( (string) $given );
            $url = '' !== $url && ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? 'https://' . $url : $url;

            if ( false === strpos( $url, self::QUERY ) ) {
                return self::refused( 'query', _x( 'Write {query} where the words go, after the address of the site.', 'Web search', 'wordplus-sdk' ) );
            }

            $marked = str_replace( array( self::QUERY, self::LIMIT ), array( 'wpsdkquerymark', '5' ), $url );
            $got    = self::checked_url( $marked );
            if ( is_wp_error( $got ) ) {
                return $got;
            }
            if ( false !== strpos( $got['authority'], 'wpsdkquerymark' ) || false === strpos( $got['path'] . '?' . $got['query'], 'wpsdkquerymark' ) ) {
                return self::refused( 'query_host', _x( 'The words may go in the path or the query of the address alone, never in the name of the site.', 'Web search', 'wordplus-sdk' ) );
            }

            return (string) strtok( $url, '#' );
        }

        private static function checked_url( $url )
        {
            $parts = '' === $url ? false : wp_parse_url( $url );
            if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return self::refused( 'address', _x( 'Give the full address, starting with https.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
                return self::refused( 'http', _x( 'Only https addresses are searched, so what is read cannot be changed on the way.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
                return self::refused( 'address', _x( 'Give the address alone, with no name or password in it.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( '/^[a-z0-9.\-\[\]:]+$/i', (string) $parts['host'] ) ) {
                return self::refused( 'address', _x( 'Give the full address, starting with https.', 'Web search', 'wordplus-sdk' ) );
            }

            return array(
                'authority' => strtolower( (string) $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ),
                'path'      => isset( $parts['path'] ) ? (string) $parts['path'] : '',
                'query'     => isset( $parts['query'] ) ? (string) $parts['query'] : '',
            );
        }

        private static function names( $given )
        {
            $list = is_array( $given ) ? $given : explode( ',', (string) $given );
            $out  = array();

            foreach ( $list as $name ) {
                $name = trim( (string) $name );
                if ( '' === $name ) {
                    continue;
                }
                if ( ! preg_match( '/^[A-Za-z0-9_.\-]{1,64}$/', $name ) ) {
                    return self::refused( 'fields', _x( 'Give the fields it searches by their names, with commas between them.', 'Web search', 'wordplus-sdk' ) );
                }
                $out[] = $name;
            }

            return array_slice( array_values( array_unique( $out ) ), 0, 10 );
        }

        public static function host_of( $url )
        {
            $parts = wp_parse_url( str_replace( array( self::QUERY, self::LIMIT ), array( 'q', '5' ), (string) $url ) );

            return is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( (string) $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) : '';
        }

        public static function url( array $settings, $query, $limit )
        {
            $address = (string) $settings['address'];
            $query   = self::words( $query );
            $split   = strpos( $address, '?' );
            $words   = rawurlencode( $query );
            $limit   = (string) max( 1, min( self::LIST_MOST, (int) $limit ) );

            $path  = false === $split ? $address : substr( $address, 0, $split );
            $rest  = false === $split ? '' : substr( $address, $split );
            $path  = str_replace( array( self::QUERY, self::LIMIT ), array( str_replace( '.', '%2E', $words ), $limit ), $path );
            $rest  = str_replace( array( self::QUERY, self::LIMIT ), array( $words, $limit ), $rest );

            return $path . $rest;
        }

        public static function words( $query )
        {
            $query = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $query ) ) );

            return function_exists( 'mb_substr' ) ? mb_substr( $query, 0, self::WORDS ) : substr( $query, 0, self::WORDS );
        }

        public function locate( array $settings )
        {
            if ( 'algolia' === $settings['kind'] ) {
                return $settings;
            }

            $wordpress = 'wordpress' === $settings['kind'];
            $tries     = array( $settings );
            if ( $wordpress ) {
                $other            = $settings;
                $other['address'] = $settings['fields']['site'] . '/?rest_route=/wp/v2/search&search=' . self::QUERY . '&per_page=' . self::LIMIT . '&_embed=self';
                $tries[]          = $other;
            }

            $failed = null;
            foreach ( $tries as $try ) {
                $url = self::url( $try, $wordpress ? '' : 'help', 1 );
                $got = $this->reader()->fetch( $url, array( 'accept' => 'application/json', 'bytes' => self::BYTES, 'timeout' => self::LOCATE_TIMEOUT ) );
                if ( is_wp_error( $got ) ) {
                    return self::from_reader( $got );
                }

                $moved = $this->moved( $try, $url, (string) $got['url'] );
                if ( is_wp_error( $moved ) ) {
                    return $moved;
                }

                if ( ! $wordpress ) {
                    return $moved;
                }

                $data = self::decode( $got, $moved['host'] );
                if ( ! is_wp_error( $data ) && is_array( $data ) && ( empty( $data ) || isset( $data[0]['url'] ) ) ) {
                    return $moved;
                }
                $failed = $data;
            }

            return is_wp_error( $failed ) && 'not_json' !== $failed->get_error_data()['why']
                ? $failed
                : self::refused( 'not_wordpress', _x( 'No WordPress search answered at this address. Check that it is the address of a WordPress site.', 'Web search', 'wordplus-sdk' ) );
        }

        private function moved( array $settings, $asked, $ended )
        {
            if ( $asked === $ended ) {
                return $settings;
            }

            $from = wp_parse_url( $asked );
            $to   = wp_parse_url( $ended );
            $same = is_array( $from ) && is_array( $to )
                && ( isset( $from['path'] ) ? $from['path'] : '' ) === ( isset( $to['path'] ) ? $to['path'] : '' )
                && ( isset( $from['query'] ) ? $from['query'] : '' ) === ( isset( $to['query'] ) ? $to['query'] : '' );

            if ( ! $same ) {
                return self::refused( 'moved', _x( 'The search sends the reader to another address. Give the address it ends at.', 'Web search', 'wordplus-sdk' ) );
            }

            $host = self::host_of( $ended );
            $old  = 'https://' . $settings['host'];
            $new  = 'https://' . $host;

            $settings['address'] = $new . substr( (string) $settings['address'], strlen( $old ) );
            $settings['host']    = $host;
            foreach ( array( 'site', 'host', 'address' ) as $field ) {
                if ( isset( $settings['fields'][ $field ] ) && 0 === strpos( (string) $settings['fields'][ $field ], $old ) ) {
                    $settings['fields'][ $field ] = $new . substr( (string) $settings['fields'][ $field ], strlen( $old ) );
                }
            }

            return $settings;
        }

        public function ask( array $settings, $query, $limit = 3, $key = '', array $args = array() )
        {
            $start   = self::now();
            $timeout = min( self::TIMEOUT, max( 0.1, isset( $args['timeout'] ) ? (float) $args['timeout'] : self::TIMEOUT ) );
            $until   = isset( $args['until'] ) ? (float) $args['until'] : $start + $timeout;
            $until   = min( $until, $start + $timeout );
            $query   = self::words( $query );
            $limit   = max( 1, min( self::MOST, (int) $limit ) );
            $key     = (string) $key;

            if ( '' === $query ) {
                return self::refused( 'empty', _x( 'Give a few words to search for.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( ! empty( $settings['needs_key'] ) && '' === $key ) {
                return self::refused( 'key', _x( 'The search needs its key before it can be asked.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( preg_match( '/[\r\n\0]/', $key ) ) {
                return self::refused( 'key', _x( 'The key has a line break in it. Give it again as one line.', 'Web search', 'wordplus-sdk' ) );
            }

            $url = self::url( $settings, $query, $limit );
            if ( '' === (string) $settings['host'] || self::host_of( $url ) !== (string) $settings['host'] ) {
                return self::refused( 'host', _x( 'The search address changed its site. Add it again.', 'Web search', 'wordplus-sdk' ) );
            }

            $headers = array( 'Accept' => 'application/json' );
            foreach ( (array) $settings['headers'] as $name => $value ) {
                $headers[ (string) $name ] = (string) $value;
            }
            if ( '' !== (string) $settings['header'] && '' !== $key ) {
                $headers[ (string) $settings['header'] ] = (string) $settings['prefix'] . $key;
            }

            $got = $this->request( $url, $headers, $until - self::now() );
            if ( is_wp_error( $got ) ) {
                return $got;
            }

            $data = self::decode( $got, (string) $settings['host'] );
            if ( is_wp_error( $data ) ) {
                return $data;
            }

            $results = 'wordpress' === $settings['kind']
                ? $this->wordpress( $settings, $data, $query, $limit, $until )
                : self::map( $settings, $data, $query, $limit );

            return array(
                'results' => $results,
                'ms'      => (int) round( ( self::now() - $start ) * 1000 ),
            );
        }

        public function many( array $jobs, $total = self::TOTAL )
        {
            $until = self::now() + max( 0.1, (float) $total );
            $out   = array();

            foreach ( $jobs as $id => $job ) {
                $left = $until - self::now();
                if ( $left < self::LEAST ) {
                    $out[ $id ] = array(
                        'error' => self::refused( 'timeout', _x( 'The search took too long to answer.', 'Web search', 'wordplus-sdk' ) ),
                        'ms'    => 0,
                        'slow'  => true,
                    );
                    continue;
                }

                $start  = self::now();
                $answer = $this->ask(
                    (array) $job['settings'],
                    isset( $job['query'] ) ? (string) $job['query'] : '',
                    isset( $job['limit'] ) ? (int) $job['limit'] : 3,
                    isset( $job['key'] ) ? (string) $job['key'] : '',
                    array(
                        'timeout' => isset( $job['timeout'] ) ? (float) $job['timeout'] : self::TIMEOUT,
                        'until'   => $until,
                    )
                );
                $ms = (int) round( ( self::now() - $start ) * 1000 );

                $out[ $id ] = is_wp_error( $answer )
                    ? array(
                        'error' => $answer,
                        'ms'    => $ms,
                        'slow'  => 'timeout' === self::why( $answer ),
                    )
                    : array(
                        'results' => $answer['results'],
                        'ms'      => $ms,
                        'slow'    => false,
                    );
            }

            return $out;
        }

        private function request( $url, array $headers, $seconds )
        {
            if ( $seconds < 0.1 ) {
                return self::refused( 'timeout', _x( 'The search took too long to answer.', 'Web search', 'wordplus-sdk' ) );
            }

            $pin = $this->reader()->checked( $url );
            if ( is_wp_error( $pin ) ) {
                return self::from_reader( $pin );
            }

            $pinned = function ( $handle ) use ( $pin ) {
                if ( ! empty( $pin ) && defined( 'CURLOPT_RESOLVE' ) ) {
                    curl_setopt( $handle, CURLOPT_RESOLVE, $pin ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                }
            };
            $request = array(
                'timeout'             => round( $seconds, 2 ),
                'redirection'         => 0,
                'limit_response_size' => self::BYTES + 1,
                'headers'             => $headers,
                'cookies'             => array(),
            );

            $private = true === apply_filters( 'wordplus_web_reader_private', false, (string) $url );

            add_action( 'http_api_curl', $pinned, 10, 1 );
            $response = $private ? wp_remote_get( $url, $request ) : wp_safe_remote_get( $url, $request );
            remove_filter( 'http_api_curl', $pinned, 10 );

            if ( method_exists( 'WordPlus_SDK', 'service_log' ) && method_exists( WordPlus_SDK::service_log( 'wordplus_web_search_log' ), 'heard' ) ) {
                WordPlus_SDK::service_log( 'wordplus_web_search_log' )->heard( $response, '', array( 'provider' => strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) ) ) );
            }

            if ( is_wp_error( $response ) ) {
                $timed = false !== stripos( $response->get_error_message(), 'timed out' );

                return $timed
                    ? self::refused( 'timeout', _x( 'The search took too long to answer.', 'Web search', 'wordplus-sdk' ) )
                    : self::refused( 'unreachable', _x( 'The search did not answer.', 'Web search', 'wordplus-sdk' ) );
            }

            $status = (int) wp_remote_retrieve_response_code( $response );
            if ( $status >= 300 && $status < 400 ) {
                return self::refused( 'redirected', _x( 'The search sent the reader to another address, which is not followed when searching. Add the search again at its new address.', 'Web search', 'wordplus-sdk' ) );
            }

            $body = (string) wp_remote_retrieve_body( $response );
            if ( strlen( $body ) > self::BYTES ) {
                return self::refused( 'too_big', _x( 'The search answered with more than 512 KB.', 'Web search', 'wordplus-sdk' ) );
            }

            $type = wp_remote_retrieve_header( $response, 'content-type' );
            $type = is_array( $type ) ? (string) end( $type ) : (string) $type;

            return array(
                'status' => $status,
                'body'   => $body,
                'type'   => strtolower( trim( (string) strtok( $type, ';' ) ) ),
            );
        }

        private static function decode( array $got, $host )
        {
            $status = (int) $got['status'];
            if ( 401 === $status || 403 === $status ) {
                return self::refused( 'refused', _x( 'The search refused its key. Check the key, and that it may search.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( 404 === $status ) {
                return self::refused( 'missing', _x( 'Nothing answers at this search address. Check the address.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( 429 === $status ) {
                return self::refused( 'busy', _x( 'The search is busy and asks to wait. It is asked again with the next question.', 'Web search', 'wordplus-sdk' ) );
            }
            if ( $status < 200 || $status >= 300 ) {
                return self::refused( 'down', _x( 'The search did not answer properly. Try again later.', 'Web search', 'wordplus-sdk' ) );
            }

            $type = (string) $got['type'];
            $json = 'application/json' === $type || '+json' === substr( $type, -5 );
            $data = $json ? json_decode( (string) $got['body'], true, self::DEPTH ) : null;

            if ( ! $json || ( null === $data && 'null' !== trim( (string) $got['body'] ) ) ) {
                $short = (string) preg_replace( '/^www\./', '', (string) strtok( (string) $host, ':' ) );

                return self::refused(
                    'not_json',
                    /* translators: %s: a site, as help.brewschool.example */
                    sprintf( _x( '%s answered with a page, not JSON.', 'Web search', 'wordplus-sdk' ), $short ),
                    _x( 'Check the address: it should give the results themselves, as an app asks for them, not the page of search results that people see.', 'Web search', 'wordplus-sdk' )
                );
            }

            return $data;
        }

        private static function map( array $settings, $data, $query, $limit )
        {
            $list = '' === (string) $settings['list'] ? $data : self::path( $data, (string) $settings['list'] );

            if ( 'json' === $settings['kind'] && '' === (string) $settings['list'] && is_array( $list ) && ! self::is_list( $list ) ) {
                foreach ( array( 'hits', 'results', 'items', 'data', 'documents' ) as $name ) {
                    if ( isset( $list[ $name ] ) && is_array( $list[ $name ] ) && self::is_list( $list[ $name ] ) ) {
                        $list = $list[ $name ];
                        break;
                    }
                }
            }

            if ( ! is_array( $list ) || ! self::is_list( $list ) ) {
                return array();
            }

            $out = array();
            foreach ( array_slice( $list, 0, self::LIST_MOST ) as $hit ) {
                if ( ! is_array( $hit ) ) {
                    continue;
                }
                if ( 'typesense' === $settings['kind'] && isset( $hit['document'] ) && is_array( $hit['document'] ) ) {
                    $hit = $hit['document'];
                }

                if ( 'algolia' === $settings['kind'] ) {
                    $item = self::docsearch( $hit, $query );
                } else {
                    $item = array(
                        'title' => self::plain( self::first( $hit, (array) $settings['title'] ), 200 ),
                        'url'   => self::link( self::first( $hit, (array) $settings['url'] ) ),
                        'text'  => self::passage( self::plain( self::first( $hit, (array) $settings['text'] ), 0 ), $query ),
                    );
                }

                if ( '' === $item['title'] && '' === $item['text'] ) {
                    continue;
                }
                $out[] = $item;
                if ( count( $out ) >= $limit ) {
                    break;
                }
            }

            return $out;
        }

        private static function docsearch( array $hit, $query )
        {
            $levels = isset( $hit['hierarchy'] ) && is_array( $hit['hierarchy'] ) ? $hit['hierarchy'] : array();
            $names  = array();
            for ( $level = 0; $level <= 6; $level++ ) {
                $name = isset( $levels[ 'lvl' . $level ] ) ? self::plain( $levels[ 'lvl' . $level ], 200 ) : '';
                if ( '' !== $name ) {
                    $names[ $level ] = $name;
                }
            }

            $page  = isset( $names[1] ) ? $names[1] : ( isset( $names[0] ) ? $names[0] : self::plain( self::first( $hit, array( 'title' ) ), 200 ) );
            $text  = self::plain( self::first( $hit, array( 'content', '_snippetResult.content.value' ) ), 0 );
            $under = array_values( array_filter( $names, static function ( $level ) {
                return $level >= 2;
            }, ARRAY_FILTER_USE_KEY ) );

            if ( '' === $text && ! empty( $under ) ) {
                $text = implode( '. ', $under );
            }

            return array(
                'title' => $page,
                'url'   => self::link( self::first( $hit, array( 'url', 'url_without_anchor' ) ) ),
                'text'  => self::passage( $text, $query ),
            );
        }

        private function wordpress( array $settings, $data, $query, $limit, $until )
        {
            if ( ! is_array( $data ) || ! self::is_list( $data ) ) {
                return array();
            }

            $items = array();
            $asks  = array();
            foreach ( array_slice( $data, 0, self::LIST_MOST ) as $hit ) {
                if ( ! is_array( $hit ) ) {
                    continue;
                }
                $embedded = isset( $hit['_embedded']['self'][0] ) && is_array( $hit['_embedded']['self'][0] ) ? $hit['_embedded']['self'][0] : array();
                $index    = count( $items );
                $items[]  = array(
                    'title' => self::plain( isset( $hit['title'] ) ? $hit['title'] : '', 200 ),
                    'url'   => self::link( isset( $hit['url'] ) ? $hit['url'] : '' ),
                    'text'  => self::plain( isset( $embedded['excerpt'] ) ? $embedded['excerpt'] : '', 0 ),
                );

                $href = isset( $hit['_links']['self'][0]['href'] ) ? (string) $hit['_links']['self'][0]['href'] : '';
                $one  = '' !== $href ? self::collection( $href, (string) $settings['host'] ) : null;
                if ( null !== $one ) {
                    $asks[ $one['collection'] ][ $one['id'] ] = $index;
                }

                if ( count( $items ) >= $limit ) {
                    break;
                }
            }

            foreach ( array_slice( $asks, 0, 3, true ) as $collection => $ids ) {
                $url = add_query_arg(
                    array(
                        'include'  => implode( ',', array_keys( $ids ) ),
                        '_fields'  => 'id,content',
                        'per_page' => count( $ids ),
                    ),
                    $collection
                );
                $got = $this->request( $url, array( 'Accept' => 'application/json' ), $until - self::now() );
                $got = is_wp_error( $got ) ? $got : self::decode( $got, (string) $settings['host'] );
                if ( is_wp_error( $got ) || ! is_array( $got ) ) {
                    continue;
                }
                foreach ( $got as $post ) {
                    $id = is_array( $post ) && isset( $post['id'] ) ? (int) $post['id'] : 0;
                    if ( isset( $ids[ $id ] ) ) {
                        $content = self::plain( isset( $post['content'] ) ? $post['content'] : '', 0 );
                        if ( '' !== $content ) {
                            $items[ $ids[ $id ] ]['text'] = $content;
                        }
                    }
                }
            }

            $out = array();
            foreach ( $items as $item ) {
                $item['text'] = self::passage( $item['text'], $query );
                if ( '' !== $item['title'] || '' !== $item['text'] ) {
                    $out[] = $item;
                }
            }

            return $out;
        }

        private static function collection( $href, $host )
        {
            $parts = wp_parse_url( $href );
            if ( ! is_array( $parts ) || 'https' !== strtolower( isset( $parts['scheme'] ) ? (string) $parts['scheme'] : '' ) || self::host_of( $href ) !== $host || isset( $parts['user'] ) ) {
                return null;
            }

            $origin = 'https://' . $host;
            $path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
            if ( isset( $parts['query'] ) ) {
                parse_str( (string) $parts['query'], $query );
                if ( isset( $query['rest_route'] ) && is_string( $query['rest_route'] ) && preg_match( '#^(/[A-Za-z0-9_\-/]+)/(\d+)$#', $query['rest_route'], $m ) ) {
                    return array(
                        'collection' => $origin . $path . '?rest_route=' . $m[1],
                        'id'         => (int) $m[2],
                    );
                }

                return null;
            }

            return preg_match( '#^(/[A-Za-z0-9_\-/.]*?)/(\d+)/?$#', $path, $m ) && false === strpos( $m[1], '..' )
                ? array(
                    'collection' => $origin . $m[1],
                    'id'         => (int) $m[2],
                )
                : null;
        }

        private static function path( $data, $path )
        {
            if ( '' === $path ) {
                return $data;
            }
            if ( is_array( $data ) && array_key_exists( $path, $data ) ) {
                return $data[ $path ];
            }

            foreach ( explode( '.', $path ) as $name ) {
                if ( ! is_array( $data ) ) {
                    return null;
                }
                if ( array_key_exists( $name, $data ) ) {
                    $data = $data[ $name ];
                } elseif ( ctype_digit( $name ) && array_key_exists( (int) $name, $data ) ) {
                    $data = $data[ (int) $name ];
                } else {
                    return null;
                }
            }

            return $data;
        }

        private static function first( array $hit, array $paths )
        {
            foreach ( $paths as $path ) {
                $value = self::path( $hit, (string) $path );
                if ( is_array( $value ) && isset( $value['rendered'] ) ) {
                    $value = $value['rendered'];
                } elseif ( is_array( $value ) && isset( $value['value'] ) ) {
                    $value = $value['value'];
                }
                if ( ( is_string( $value ) || is_numeric( $value ) ) && '' !== trim( (string) $value ) ) {
                    return $value;
                }
            }

            return '';
        }

        private static function plain( $value, $most )
        {
            if ( is_array( $value ) && isset( $value['rendered'] ) ) {
                $value = $value['rendered'];
            }
            if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
                return '';
            }

            $value = (string) preg_replace( '#<(/?(?:p|div|h[1-6]|li|ul|ol|br|hr|tr|td|th|section|article|blockquote|pre|dt|dd)\b[^>]*)>#i', ' <$1> ', (string) $value );
            $text  = html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

            return $most > 0 && function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $most ) : $text;
        }

        private static function link( $value )
        {
            $url = is_string( $value ) ? trim( $value ) : '';

            return 0 === stripos( $url, 'https://' ) ? esc_url_raw( $url, array( 'https' ) ) : '';
        }

        public static function passage( $text, $query )
        {
            $text = (string) $text;
            if ( ! function_exists( 'mb_strlen' ) || mb_strlen( $text ) <= self::TEXT ) {
                return function_exists( 'mb_substr' ) ? $text : substr( $text, 0, self::TEXT );
            }

            $at = -1;
            foreach ( preg_split( '/[\s,.;:!?"()]+/u', (string) $query ) as $word ) {
                if ( mb_strlen( $word ) < 3 ) {
                    continue;
                }
                $found = mb_stripos( $text, $word );
                if ( false !== $found && ( $at < 0 || $found < $at ) ) {
                    $at = $found;
                }
            }

            $start = $at > 300 ? $at - 300 : 0;
            if ( $start > 0 ) {
                $space = mb_strpos( $text, ' ', $start );
                $start = false === $space ? $start : $space + 1;
            }
            $cut = mb_substr( $text, $start, self::TEXT );

            return ( $start > 0 ? '…' : '' ) . trim( $cut ) . ( $start + self::TEXT < mb_strlen( $text ) ? '…' : '' );
        }

        private static function is_list( array $value )
        {
            return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
        }

        public static function why( $error )
        {
            $data = is_wp_error( $error ) ? $error->get_error_data() : null;

            return is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : '';
        }

        private static function from_reader( $error )
        {
            $why = self::why( $error );

            return 'timeout' === $why
                ? self::refused( 'timeout', _x( 'The search took too long to answer.', 'Web search', 'wordplus-sdk' ) )
                : new WP_Error( 'wordplus_web_search_' . ( '' !== $why ? $why : 'unreachable' ), $error->get_error_message(), array( 'why' => '' !== $why ? $why : 'unreachable' ) );
        }

        private static function refused( $code, $message, $hint = '' )
        {
            return new WP_Error( 'wordplus_web_search_' . $code, $message, array( 'why' => $code, 'hint' => $hint ) );
        }
    }
}
