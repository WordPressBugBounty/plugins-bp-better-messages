<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Websites' ) ) {
    final class WordPlus_SDK_Knowledge_Websites
    {
        private $owner;

        public function __construct( WordPlus_SDK_Knowledge_Owner $owner )
        {
            $this->owner = $owner;
        }

        private function passages()
        {
            return $this->owner->passages();
        }

        public function state_name()
        {
            return (string) $this->owner->arg( 'website_state' );
        }

        private function code( $name )
        {
            return $this->owner->code( $name );
        }

        const KIND = 'website';

        const STATE = '';

        const BUCKETS = 64;

        const MAX_PAGES = 5000;

        const DETECT_SECONDS = 15;

        const PER_RUN = 10;

        const SECONDS = 20;

        const PAGE_BYTES = 2097152;

        const LIST_BYTES = 5242880;

        const SITEMAPS = 20;

        const LISTS = 20;

        const LIST_WITH = 2;

        const UNSURE = 3;

        const AGAIN = 72000;

        const READ_WITH = 3;

        public function init(): void {
            add_action( (string) $this->owner->arg( 'daily_hook' ), array( $this, 'daily' ) );
            add_filter( (string) $this->owner->arg( 'link_hosts_filter' ), array( $this, 'link_hosts' ) );
        }

        private function reader() {
            return function_exists( 'wordplus_web_reader' ) ? wordplus_web_reader() : null;
        }

        public function sources(): array {
            return array_values(
                array_filter(
                    (array) $this->owner->call( 'sources', array(), array() ),
                    function ( $source ) {
                        return self::KIND === ( $source['kind'] ?? '' );
                    }
                )
            );
        }

        public function settings( array $args ) {
            $url   = trim( (string) ( $args['url'] ?? '' ) );
            $url   = '' !== $url && ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ? 'https://' . $url : $url;
            $url   = esc_url_raw( $url, array( 'https', 'http' ) );
            $parts = wp_parse_url( $url );

            if ( '' === $url || ! is_array( $parts ) || empty( $parts['host'] ) ) {
                return new WP_Error( $this->code( 'website_address' ), __( 'Give the address of an llms.txt, a sitemap, a text file or a page, starting with https.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }
            if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
                return new WP_Error( $this->code( 'website_https' ), __( 'Only https addresses are read, so what the assistant reads cannot be changed on the way.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }
            if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
                return new WP_Error( $this->code( 'website_address' ), __( 'Give the address alone, with no name or password in it.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            return array(
                'url'      => (string) strtok( $url, '#' ),
                'include'  => $this->paths( $args['include'] ?? array() ),
                'skip'     => $this->paths( $args['skip'] ?? array() ),
                'optional' => rest_sanitize_boolean( $args['optional'] ?? false ),
            );
        }

        public function max_pages(): int {
            return max( 1, (int) apply_filters( (string) $this->owner->arg( 'max_pages_filter' ), self::MAX_PAGES ) );
        }

        public function paths( $paths ): array {
            $list = is_array( $paths ) ? $paths : preg_split( '/[\s,]+/', (string) $paths );
            $out  = array();

            foreach ( (array) $list as $path ) {
                $path = trim( sanitize_text_field( (string) $path ) );
                if ( '' === $path ) {
                    continue;
                }
                if ( preg_match( '#^https?://#i', $path ) ) {
                    $path = (string) wp_parse_url( $path, PHP_URL_PATH );
                }
                $path = '/' . ltrim( $path, '/' );
                if ( ! in_array( $path, $out, true ) ) {
                    $out[] = mb_substr( $path, 0, 200 );
                }
            }

            return array_slice( $out, 0, 20 );
        }

        public function source( array $settings, int $number, ?array $before = null ): array {
            $source = array(
                'id'     => self::KIND . '-' . $number,
                'kind'   => self::KIND,
                'number' => $number,
            ) + $settings;

            if ( $before && (string) ( $before['url'] ?? '' ) !== $settings['url'] ) {
                $this->forget( $number );
            }

            $this->start( $number );

            return $source;
        }

        public function start( int $number ): void {
            $state = $this->state( $number );

            $state['state']     = 'reading';
            $state['phase']     = 'list';
            $state['run']       = wp_generate_password( 12, false );
            $state['started']   = time();
            $state['at']        = 0;
            $state['total']     = 0;
            $state['documents'] = 0;
            $state['robots']    = array();
            $state['left']      = 0;
            $state['failed']    = 0;
            $state['error']     = '';

            $this->keep( $number, $state );
            $this->owner->call( 'schedule', array(), null );
        }

        public function refresh( string $id ) {
            $source = $this->owner->call( 'find_source', array( $id ), null );
            if ( ! $source || self::KIND !== ( $source['kind'] ?? '' ) ) {
                return new WP_Error( $this->code( 'no_source' ), __( 'This source does not exist.', 'wordplus-sdk' ), array( 'status' => 404 ) );
            }

            $this->start( (int) $source['number'] );

            return ( $this->owner->has( 'present_source' ) ? $this->owner->call( 'present_source', array( $source ), array() ) : $this->present( $source ) );
        }

        public function forget( int $number ): void {
            $this->passages()->remove( self::KIND, $number );
            $this->delete_options( $this->state_name() . $number . '_' );
            delete_option( $this->state_name() . $number );
        }

        private function delete_options( string $prefix ): void {
            global $wpdb;

            $names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM %i WHERE option_name LIKE %s", $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) );
            foreach ( $names as $name ) {
                delete_option( (string) $name );
            }
        }

        public function state( int $number ): array {
            $state = get_option( $this->state_name() . $number, array() );
            $state = is_array( $state ) ? $state : array();

            if ( isset( $state['pages'] ) || isset( $state['queue'] ) ) {
                $state['count'] = isset( $state['pages']['file'] ) ? (int) ( $state['pages']['file']['count'] ?? 1 ) : count( (array) ( $state['pages'] ?? array() ) );
                unset( $state['pages'], $state['queue'], $state['listed'], $state['seen'] );
                if ( 'reading' === ( $state['state'] ?? '' ) ) {
                    $state['phase'] = 'list';
                }
            }

            return $state + array(
                'state'     => 'reading',
                'phase'     => 'list',
                'run'       => '',
                'kind'      => '',
                'title'     => '',
                'error'     => '',
                'started'   => 0,
                'read_at'   => 0,
                'at'        => 0,
                'total'     => 0,
                'count'     => 0,
                'documents' => 0,
                'robots'    => array(),
                'list'      => array(),
                'left'      => 0,
                'failed'    => 0,
                'unsure'    => 0,
            );
        }

        private function keep( int $number, array &$state ): void {
            foreach ( array_keys( (array) ( $state['_dirty'] ?? array() ) ) as $bucket ) {
                $pages = (array) ( $state['_pages'][ $bucket ] ?? array() );
                if ( empty( $pages ) ) {
                    delete_option( $this->state_name() . $number . '_pages_' . $bucket );
                } else {
                    update_option( $this->state_name() . $number . '_pages_' . $bucket, $pages, false );
                }
            }
            $state['_dirty'] = array();

            if ( isset( $state['_listed'] ) ) {
                if ( empty( $state['_listed'] ) ) {
                    delete_option( $this->state_name() . $number . '_list' );
                } else {
                    update_option( $this->state_name() . $number . '_list', array_values( (array) $state['_listed'] ), false );
                }
                unset( $state['_listed'] );
            }

            update_option( $this->state_name() . $number, array_diff_key( $state, array_flip( array( '_pages', '_dirty', '_queue' ) ) ), false );
        }

        private function bucket( string $key ): int {
            return crc32( $key ) & ( self::BUCKETS - 1 );
        }

        private function record( int $number, array &$state, string $key ): array {
            $bucket = $this->bucket( $key );
            if ( ! isset( $state['_pages'][ $bucket ] ) ) {
                $kept                        = get_option( $this->state_name() . $number . '_pages_' . $bucket, array() );
                $state['_pages'][ $bucket ] = is_array( $kept ) ? $kept : array();
            }

            return (array) ( $state['_pages'][ $bucket ][ $key ] ?? array() );
        }

        private function put_record( int $number, array &$state, string $key, ?array $record ): void {
            $had    = ! empty( $this->record( $number, $state, $key ) );
            $bucket = $this->bucket( $key );
            if ( null === $record ) {
                unset( $state['_pages'][ $bucket ][ $key ] );
            } else {
                $state['_pages'][ $bucket ][ $key ] = $record;
            }
            $state['_dirty'][ $bucket ] = true;
            if ( 'file' !== $key ) {
                $state['count'] = max( 0, (int) $state['count'] + ( null === $record ? -(int) $had : (int) ! $had ) );
            }
        }

        private function kept( int $number, array &$state, string $key, string $document ): array {
            $record = $this->record( $number, $state, $key );
            if ( ! empty( $record ) && (int) ( $record['count'] ?? 1 ) > 0 && ! $this->passages()->has_key( self::KIND, $number, $document ) ) {
                $this->put_record( $number, $state, $key, null );
                return array();
            }

            return $record;
        }

        private function seen( int $number, array &$state, string $key ): void {
            $record = $this->record( $number, $state, $key );
            if ( ! empty( $record ) ) {
                $state['documents'] += max( 1, (int) ( $record['count'] ?? 1 ) );
            }
        }

        private function gone( int $number, array &$state, string $key ): void {
            $record = $this->record( $number, $state, $key );
            if ( ! empty( $record ) ) {
                $this->drop_page( $number, $key, (int) ( $record['count'] ?? 1 ) );
                $this->put_record( $number, $state, $key, null );
            }
        }

        private function records( int $number, array &$state ): array {
            $all = array();
            for ( $bucket = 0; $bucket < self::BUCKETS; $bucket++ ) {
                if ( ! isset( $state['_pages'][ $bucket ] ) ) {
                    $kept                        = get_option( $this->state_name() . $number . '_pages_' . $bucket, array() );
                    $state['_pages'][ $bucket ] = is_array( $kept ) ? $kept : array();
                }
                $all += $state['_pages'][ $bucket ];
            }

            return $all;
        }

        private function queue( int $number, array $source, array &$state ): array {
            if ( ! isset( $state['_queue'] ) ) {
                $listed          = isset( $state['_listed'] ) ? (array) $state['_listed'] : $this->listed( $number );
                $state['_queue'] ='page' === $state['kind'] ? $listed : ( 'text' === $state['kind'] ? array() : $this->kept_to( $source, $listed ) );
            }

            return $state['_queue'];
        }

        private function listed( int $number ): array {
            $listed = get_option( $this->state_name() . $number . '_list', array() );

            return is_array( $listed ) ? array_values( $listed ) : array();
        }

        public function daily(): void {
            foreach ( $this->sources() as $source ) {
                $state = $this->state( (int) $source['number'] );
                if ( 'reading' !== $state['state'] && (int) $state['read_at'] < time() - self::AGAIN ) {
                    $this->start( (int) $source['number'] );
                } elseif ( 'reading' === $state['state'] && (int) $state['started'] < time() - self::AGAIN ) {
                    $this->start( (int) $source['number'] );
                } elseif ( 'reading' === $state['state'] ) {
                    $this->owner->call( 'schedule', array(), null );
                }
            }
        }

        public function link_hosts( $hosts ): array {
            $hosts = (array) $hosts;

            foreach ( $this->sources() as $source ) {
                $host = strtolower( (string) wp_parse_url( (string) $source['url'], PHP_URL_HOST ) );
                if ( '' !== $host ) {
                    $hosts[] = $host;
                    $hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
                }
            }

            return array_values( array_unique( $hosts ) );
        }

        public function uninstall(): void {
            $this->delete_options( $this->state_name() );
        }

        public function read( int $most = self::PER_RUN, int $seconds = self::SECONDS ): bool {
            $reader = $this->reader();
            if ( null === $reader ) {
                return false;
            }

            $until = microtime( true ) + $seconds;
            $more  = false;

            foreach ( $this->sources() as $source ) {
                $number = (int) $source['number'];
                $state  = $this->state( $number );
                $run    = (string) ( $state['run'] ?? '' );
                if ( 'reading' !== $state['state'] ) {
                    continue;
                }

                if ( 'list' === $state['phase'] ) {
                    if ( $most <= 0 || microtime( true ) > $until ) {
                        $more = true;
                        continue;
                    }
                    --$most;
                    $state = $this->read_list( $reader, $source, $state, $until );
                    if ( ! $this->alive( $number, $run ) ) {
                        $this->abandon( $number, $source, array( 'file', $this->key( (string) $source['url'] ) ), $state );
                        $more = true;
                        continue;
                    }
                }

                $queue = 'reading' === $state['state'] && 'pages' === $state['phase'] ? $this->queue( $number, $source, $state ) : array();
                while ( 'reading' === $state['state'] && 'pages' === $state['phase'] && $state['at'] < count( $queue ) ) {
                    if ( $most <= 0 || microtime( true ) > $until ) {
                        break;
                    }
                    --$most;
                    $url   = (string) $queue[ $state['at'] ];
                    $state = $this->read_page( $reader, $source, $state, $url );
                    ++$state['at'];
                    if ( ! $this->alive( $number, $run ) ) {
                        $this->abandon( $number, $source, array( $this->key( $url ) ), $state );
                        $more = true;
                        continue 2;
                    }
                }

                if ( 'reading' === $state['state'] && 'pages' === $state['phase'] && $state['at'] >= count( $queue ) ) {
                    $state = $this->finish( $number, $state, $queue );
                }

                if ( ! $this->alive( $number, $run ) ) {
                    continue;
                }
                $this->keep( $number, $state );
                $more = $more || 'reading' === $state['state'];
            }

            return $more;
        }

        private function alive( int $number, string $run ): bool {
            wp_cache_delete( $this->state_name() . $number, 'options' );
            wp_cache_delete( (string) $this->owner->arg( 'sources_option' ), 'options' );
            wp_cache_delete( 'notoptions', 'options' );

            $state = get_option( $this->state_name() . $number );
            if ( ! is_array( $state ) || (string) ( $state['run'] ?? '' ) !== $run ) {
                return false;
            }
            foreach ( (array) $this->owner->call( 'sources', array(), array() ) as $kept ) {
                if ( self::KIND . '-' . $number === ( $kept['id'] ?? '' ) ) {
                    return true;
                }
            }

            return false;
        }

        private function abandon( int $number, array $source, array $keys, array $state ): void {
            $now = null;
            foreach ( (array) $this->owner->call( 'sources', array(), array() ) as $kept ) {
                if ( self::KIND . '-' . $number === ( $kept['id'] ?? '' ) ) {
                    $now = $kept;
                }
            }

            if ( null === $now ) {
                $this->forget( $number );
                return;
            }
            if ( (string) $now['url'] === (string) $source['url'] ) {
                return;
            }
            foreach ( $keys as $key ) {
                $record = $this->record( $number, $state, $key );
                if ( 'file' === $key ) {
                    for ( $index = 0, $documents = (int) ( $record['count'] ?? 0 ); $index < $documents; $index++ ) {
                        $this->passages()->remove_keyed( self::KIND, $number, 'file:' . $index );
                    }
                } else {
                    $this->drop_page( $number, $key, (int) ( $record['count'] ?? 1 ) );
                }
            }
        }

        private function read_list( $reader, array $source, array $state, float $until = 0.0 ): array {
            $url    = (string) $source['url'];
            $robots = $this->robots( $reader, $state, $url );
            if ( is_wp_error( $robots ) ) {
                return $this->failed( $state, $robots->get_error_message() );
            }
            if ( ! WordPlus_SDK_Web_Reader::allowed( $robots, $url ) ) {
                return $this->failed( $state, __( 'The robots.txt of the website asks not to read this address.', 'wordplus-sdk' ) );
            }

            $number = (int) $source['number'];
            $listed = 'text' === $state['kind'] ? array() : $this->listed( $number );
            $asked  = ! empty( $listed ) && self::LIST_WITH === (int) ( $state['list']['with'] ?? 1 );
            $got    = $reader->fetch(
                $url,
                array(
                    'bytes'    => self::LIST_BYTES,
                    'etag'     => $asked ? (string) ( $state['list']['etag'] ?? '' ) : '',
                    'modified' => $asked ? (string) ( $state['list']['modified'] ?? '' ) : '',
                )
            );

            if ( is_wp_error( $got ) ) {
                return $this->failed( $state, $got->get_error_message() );
            }

            if ( 304 === $got['status'] && $asked ) {
                unset( $state['_queue'] );
                $state['total'] = count( $this->queue( $number, $source, $state ) );
                $state['phase'] = 'pages';
                return $state;
            }

            if ( 200 !== $got['status'] ) {
                /* translators: %d: an HTTP status, such as 404 */
                return $this->failed( $state, sprintf( __( 'The address answered %d, so nothing was read.', 'wordplus-sdk' ), (int) $got['status'] ) );
            }

            $kind          = WordPlus_SDK_Web_Reader::kind( $got['url'], $got['body'], $got['type'] );
            $state['kind'] = $kind;
            $state['list'] = array(
                'etag'     => $got['etag'],
                'modified' => $got['modified'],
                'with'     => self::LIST_WITH,
            );

            if ( 'text' === $kind ) {
                $state['title']  = '';
                $state           = $this->read_text( $source, $state, $got );
                $state['_queue']  = array();
                $state['_listed'] = array();
                $state['total']   = 0;
                $state['phase']   = 'pages';
                return $state;
            }

            $list = $this->listing( $reader, $state, $got, ! empty( $source['optional'] ), $until );
            if ( 'llms' === $kind ) {
                $state['title'] = $list['title'];
            }
            if ( $list['lists'] > 0 || $list['unsure'] ) {
                $state['list']['etag']     = '';
                $state['list']['modified'] = '';
            }

            if ( $list['unsure'] && ! empty( $listed ) && (int) $state['unsure'] < self::UNSURE ) {
                ++$state['unsure'];
                ++$state['failed'];
                unset( $state['_queue'] );
                $state['total'] = count( $this->queue( $number, $source, $state ) );
                $state['phase'] = 'pages';
                return $state;
            }
            $state['unsure'] = 0;

            $state['_listed'] = $list['pages'];
            unset( $state['_queue'] );
            $queue          = $this->queue( $number, $source, $state );
            $state['total'] = count( $queue );
            $state['phase'] = 'pages';

            if ( 'page' === $kind && ! empty( $queue ) ) {
                $state = $this->put_page( $source, $state, $got['url'], $got );
                $state['at'] = 1;
            }
            if ( empty( $queue ) && 'page' !== $kind ) {
                $state['error'] = __( 'The address names no page of its website to read.', 'wordplus-sdk' );
            }

            return $state;
        }

        private function listing( $reader, array &$state, array $got, bool $optional, float $until = 0.0, int $stop = 0 ): array {
            $kind  = WordPlus_SDK_Web_Reader::kind( $got['url'], $got['body'], $got['type'] );
            $out   = array(
                'kind'     => $kind,
                'title'    => '',
                'pages'    => array(),
                'optional' => 0,
                'more'     => false,
                'lists'    => 0,
                'unsure'   => false,
            );

            switch ( $kind ) {
                case 'llms':
                    $lists        = array( (string) strtok( (string) $got['url'], '#' ) => 'list' );
                    $read         = $this->llms_pages( $reader, $state, (string) $got['url'], (string) $got['url'], (string) $got['body'], $optional, $until, $lists, $out );
                    $out['title'] = mb_substr( sanitize_text_field( $read['title'] ), 0, 120 );
                    $out['pages'] = $read['pages'];
                    return $out;

                case 'sitemap':
                    $listed = $this->sitemap_pages( $reader, $state, $got, $until, $stop, $out['more'] );
                    break;

                default:
                    $listed = array( $got['url'] );
            }

            $out['pages'] = $this->own_pages( $got['url'], $listed );

            return $out;
        }

        private function llms_pages( $reader, array &$state, string $root, string $url, string $body, bool $optional, float $until, array &$lists, array &$out ): array {
            $read  = WordPlus_SDK_Web_Reader::llms( $body, $url );
            $main  = array();
            $extra = array();
            foreach ( $read['sections'] as $section ) {
                $links = array_column( (array) $section['links'], 'url' );
                if ( empty( $section['optional'] ) ) {
                    $main = array_merge( $main, $links );
                } else {
                    $extra = array_merge( $extra, $links );
                }
            }
            $main             = $this->own_pages( $root, $main );
            $extra            = array_values( array_diff( $this->own_pages( $root, $extra ), $main ) );
            $out['optional'] += count( $extra );

            $pages = array();
            foreach ( $optional ? array_merge( $main, $extra ) : $main as $link ) {
                $name = strtolower( basename( (string) wp_parse_url( $link, PHP_URL_PATH ) ) );
                if ( preg_match( '/^llms[\w.-]*-full\.txt$/', $name ) ) {
                    $list = (string) preg_replace( '/-full(\.txt)(?=\?|$)/i', '$1', $link );
                    if ( 'list' !== $this->linked_list( $reader, $state, $root, $list, $optional, $until, $lists, $out, $pages ) ) {
                        $pages[] = $link;
                    }
                } elseif ( preg_match( '/^llms[\w.-]*\.txt$/', $name ) ) {
                    if ( 'text' === $this->linked_list( $reader, $state, $root, $link, $optional, $until, $lists, $out, $pages ) ) {
                        $pages[] = $link;
                    }
                } else {
                    $pages[] = $link;
                }
            }

            return array(
                'title' => (string) $read['title'],
                'pages' => array_values( array_unique( $pages ) ),
            );
        }

        private function linked_list( $reader, array &$state, string $root, string $url, bool $optional, float $until, array &$lists, array &$out, array &$pages ): string {
            if ( isset( $lists[ $url ] ) ) {
                return $lists[ $url ];
            }
            if ( count( $lists ) > self::LISTS ) {
                return 'text';
            }

            $got = null;
            if ( $until > 0 && microtime( true ) > $until ) {
                $as = 'later';
            } else {
                $robots = $this->robots( $reader, $state, $url );
                if ( is_wp_error( $robots ) ) {
                    $as = 'later';
                } elseif ( ! WordPlus_SDK_Web_Reader::allowed( $robots, $url ) ) {
                    $as = 'gone';
                } else {
                    $got = $reader->fetch( $url, array( 'bytes' => self::LIST_BYTES ) );
                    if ( is_wp_error( $got ) || $got['status'] >= 500 || in_array( $got['status'], array( 401, 403, 408, 429 ), true ) ) {
                        $as = 'later';
                    } elseif ( 200 !== $got['status'] ) {
                        $as = 'gone';
                    } else {
                        $as = 'llms' === WordPlus_SDK_Web_Reader::kind( $got['url'], $got['body'], $got['type'] ) ? 'list' : 'text';
                    }
                }
            }

            $lists[ $url ] = $as;
            if ( 'later' === $as ) {
                $out['unsure'] = true;
            }
            if ( 'list' === $as ) {
                ++$out['lists'];
                $read  = $this->llms_pages( $reader, $state, $root, (string) $got['url'], (string) $got['body'], $optional, $until, $lists, $out );
                $pages = array_merge( $pages, $read['pages'] );
            }

            return $as;
        }

        private function sitemap_pages( $reader, array &$state, array $got, float $until = 0.0, int $stop = 0, bool &$more = false ): array {
            $read = WordPlus_SDK_Web_Reader::sitemap( $got['body'], $got['url'] );
            if ( ! $read['index'] ) {
                return $read['urls'];
            }

            $pages    = array();
            $sitemaps = $this->own_pages( $got['url'], $read['urls'] );
            $more     = count( $sitemaps ) > self::SITEMAPS;
            foreach ( array_slice( $sitemaps, 0, self::SITEMAPS ) as $sitemap ) {
                if ( ( $until > 0 && microtime( true ) > $until ) || ( $stop > 0 && count( $pages ) >= $stop ) ) {
                    $more = true;
                    break;
                }
                $robots = $this->robots( $reader, $state, $sitemap );
                if ( is_wp_error( $robots ) || ! WordPlus_SDK_Web_Reader::allowed( $robots, $sitemap ) ) {
                    continue;
                }
                $one = $reader->fetch( $sitemap, array( 'bytes' => self::LIST_BYTES ) );
                if ( is_wp_error( $one ) || 200 !== $one['status'] ) {
                    continue;
                }
                $child = WordPlus_SDK_Web_Reader::sitemap( $one['body'], $one['url'] );
                if ( ! $child['index'] ) {
                    $pages = array_merge( $pages, $child['urls'] );
                }
            }

            return array_values( array_unique( $pages ) );
        }

        private function own_pages( string $list, array $pages ): array {
            $out = array();

            foreach ( $pages as $page ) {
                $page = (string) strtok( (string) $page, '#' );
                if ( '' !== $page && WordPlus_SDK_Web_Reader::same_site( $page, $list ) && 'https' === strtolower( (string) wp_parse_url( $page, PHP_URL_SCHEME ) ) ) {
                    $out[ $page ] = true;
                }
            }

            return array_keys( $out );
        }

        public function kept_to( array $source, array $pages ): array {
            $include = (array) ( $source['include'] ?? array() );
            $skip    = (array) ( $source['skip'] ?? array() );
            $out     = array();

            foreach ( $pages as $page ) {
                $path = (string) wp_parse_url( (string) $page, PHP_URL_PATH );
                $path = '' === $path ? '/' : $path;
                if ( ! empty( $include ) && ! $this->under( $path, $include ) ) {
                    continue;
                }
                if ( $this->under( $path, $skip ) ) {
                    continue;
                }
                $out[] = (string) $page;
            }

            return array_slice( $out, 0, $this->max_pages() );
        }

        private function under( string $path, array $paths ): bool {
            foreach ( $paths as $prefix ) {
                $prefix = (string) $prefix;
                if ( '' !== $prefix && ( 0 === strpos( $path, $prefix ) || rtrim( $prefix, '/' ) === $path ) ) {
                    return true;
                }
            }

            return false;
        }

        private function robots( $reader, array &$state, string $url ) {
            $origin = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) . ':' . (int) wp_parse_url( $url, PHP_URL_PORT );

            if ( ! isset( $state['robots'][ $origin ] ) ) {
                $rules                       = $reader->robots( $url );
                $state['robots'][ $origin ] = is_wp_error( $rules ) ? array( 'error' => $rules->get_error_message() ) : array( 'rules' => $rules );
            }

            $kept = $state['robots'][ $origin ];

            return isset( $kept['error'] ) ? new WP_Error( $this->code( 'website_robots' ), (string) $kept['error'] ) : (array) $kept['rules'];
        }

        private function read_page( $reader, array $source, array $state, string $url ): array {
            $number = (int) $source['number'];
            $key    = $this->key( $url );
            $before = $this->kept( $number, $state, $key, $key );

            if ( (int) $state['documents'] >= $this->max_pages() ) {
                $this->gone( $number, $state, $key );
                return $state;
            }

            $robots = $this->robots( $reader, $state, $url );
            if ( is_wp_error( $robots ) ) {
                $this->seen( $number, $state, $key );
                ++$state['failed'];
                return $state;
            }
            if ( ! WordPlus_SDK_Web_Reader::allowed( $robots, $url ) ) {
                $this->gone( $number, $state, $key );
                ++$state['left'];
                return $state;
            }

            $got = $reader->fetch(
                $url,
                array(
                    'bytes'    => preg_match( '/\.(txt|md)$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ? self::LIST_BYTES : self::PAGE_BYTES,
                    'etag'     => self::READ_WITH === (int) ( $before['with'] ?? 0 ) ? (string) ( $before['etag'] ?? '' ) : '',
                    'modified' => self::READ_WITH === (int) ( $before['with'] ?? 0 ) ? (string) ( $before['modified'] ?? '' ) : '',
                )
            );

            if ( is_wp_error( $got ) || $got['status'] >= 500 || in_array( $got['status'], array( 401, 403, 408, 429 ), true ) ) {
                $this->seen( $number, $state, $key );
                ++$state['failed'];
                return $state;
            }

            if ( 304 === $got['status'] && ! empty( $before ) ) {
                $this->seen( $number, $state, $key );
                return $state;
            }

            if ( 200 !== $got['status'] ) {
                $this->gone( $number, $state, $key );
                return $state;
            }

            return $this->put_page( $source, $state, $url, $got );
        }

        private function put_page( array $source, array $state, string $url, array $got ): array {
            $number = (int) $source['number'];
            $key    = $this->key( $url );
            $before = $this->record( $number, $state, $key );
            $hash   = md5( self::READ_WITH . ':' . (string) $got['body'] );
            $kind   = WordPlus_SDK_Web_Reader::kind( $got['url'], $got['body'], $got['type'] );
            $room = $this->max_pages() - (int) $state['documents'];
            if ( $room <= 0 ) {
                $this->gone( $number, $state, $key );
                return $state;
            }

            if ( 'page' === $kind ) {
                $page = WordPlus_SDK_Web_Reader::page( $got['body'] );
                if ( $page['noindex'] ) {
                    $this->gone( $number, $state, $key );
                    return $state;
                }
                $title    = (string) $page['title'];
                $sections = WordPlus_SDK_Knowledge_Text::sections_of_markup( (string) $page['html'] );
            } elseif ( 'sitemap' === $kind ) {
                $this->gone( $number, $state, $key );
                return $state;
            } else {
                $named     = '';
                $documents = array_slice( $this->documents( WordPlus_SDK_Web_Reader::sections( $got['body'] ), $named ), 0, $room );
                $title     = '' !== $named ? $named : (string) ( $documents[0]['title'] ?? '' );
            }

            $title = '' !== trim( $title ) ? $title : $this->short( $url );
            $title = mb_substr( sanitize_text_field( $title ), 0, 200 );
            $count = isset( $documents ) ? max( 1, count( $documents ) ) : 1;

            if ( ( $before['hash'] ?? '' ) === $hash && ( $before['title'] ?? '' ) === $title && (int) ( $before['count'] ?? 1 ) === $count ) {
                if ( (string) ( $before['etag'] ?? '' ) !== (string) $got['etag'] || (string) ( $before['modified'] ?? '' ) !== (string) $got['modified'] ) {
                    $this->put_record( $number, $state, $key, array_merge( $before, array( 'etag' => $got['etag'], 'modified' => $got['modified'] ) ) );
                }
                $state['documents'] += $count;
                return $state;
            }

            $this->drop_page( $number, $key, (int) ( $before['count'] ?? 1 ) );
            if ( isset( $documents ) ) {
                foreach ( $documents as $index => $document ) {
                    $name = '' !== $document['title'] ? $document['title'] : $title;
                    $this->passages()->put_keyed( self::KIND, $number, 0 === $index ? $key : $key . ':' . $index, mb_substr( sanitize_text_field( $name ), 0, 200 ), $url, $document['sections'] );
                }
            } else {
                $this->passages()->put_keyed( self::KIND, $number, $key, $title, $url, $sections );
            }

            $this->put_record(
                $number,
                $state,
                $key,
                array(
                    'url'      => $url,
                    'title'    => $title,
                    'etag'     => $got['etag'],
                    'modified' => $got['modified'],
                    'hash'     => $hash,
                    'with'     => self::READ_WITH,
                    'count'    => $count,
                )
            );
            $state['documents'] += $count;

            return $state;
        }

        private function drop_page( int $number, string $key, int $count ): void {
            $this->passages()->remove_keyed( self::KIND, $number, $key );
            for ( $index = 1; $index < $count; $index++ ) {
                $this->passages()->remove_keyed( self::KIND, $number, $key . ':' . $index );
            }
        }

        private function documents( array $sections, string &$named, int &$all = 0 ): array {
            $named = '';
            $top   = 0;
            foreach ( $sections as $section ) {
                if ( $section['level'] > 0 && ( 0 === $top || $section['level'] < $top ) ) {
                    $top = (int) $section['level'];
                }
            }
            $tops = array_filter(
                $sections,
                function ( $section ) use ( $top ) {
                    return $section['level'] === $top;
                }
            );
            if ( 1 === count( $tops ) && $top > 0 ) {
                $named = mb_substr( sanitize_text_field( (string) reset( $tops )['heading'] ), 0, 120 );
                $next  = 0;
                foreach ( $sections as $section ) {
                    if ( $section['level'] > $top && ( 0 === $next || $section['level'] < $next ) ) {
                        $next = (int) $section['level'];
                    }
                }
                $top = $next > 0 ? $next : $top;
            }

            $documents = array();
            $current   = -1;
            foreach ( $sections as $section ) {
                if ( -1 === $current || ( $top > 0 && $section['level'] === $top ) ) {
                    $documents[] = array(
                        'title'    => (string) $section['heading'],
                        'sections' => array(),
                    );
                    $current     = count( $documents ) - 1;
                }
                $documents[ $current ]['sections'][] = array(
                    'heading' => (string) $section['heading'],
                    'lines'   => (array) $section['lines'],
                );
            }

            $documents = array_values(
                array_filter(
                    $documents,
                    function ( $document ) {
                        return ! empty( array_merge( ...array_column( $document['sections'], 'lines' ) ) );
                    }
                )
            );
            $all       = count( $documents );

            return array_slice( $documents, 0, $this->max_pages() );
        }

        private function read_text( array $source, array $state, array $got ): array {
            $number = (int) $source['number'];
            $hash   = md5( self::READ_WITH . ':' . (string) $got['body'] );
            $before = $this->kept( $number, $state, 'file', 'file:0' );

            if ( ( $before['hash'] ?? '' ) === $hash && (int) ( $before['max'] ?? 0 ) === $this->max_pages() ) {
                $this->seen( $number, $state, 'file' );
                $state['count'] = (int) ( $before['count'] ?? 0 );
                return $state;
            }

            $named     = '';
            $documents = $this->documents( WordPlus_SDK_Web_Reader::sections( $got['body'] ), $named );
            if ( '' !== $named ) {
                $state['title'] = $named;
            }

            $this->passages()->remove( self::KIND, $number );
            $fallback = '' !== $state['title'] ? $state['title'] : $this->short( $got['url'] );
            foreach ( $documents as $index => $document ) {
                $title = '' !== $document['title'] ? $document['title'] : $fallback;
                $this->passages()->put_keyed( self::KIND, $number, 'file:' . $index, mb_substr( sanitize_text_field( $title ), 0, 200 ), (string) $source['url'], $document['sections'] );
            }

            foreach ( array_keys( $this->records( $number, $state ) ) as $key ) {
                $this->put_record( $number, $state, (string) $key, null );
            }
            $this->put_record(
                $number,
                $state,
                'file',
                array(
                    'url'   => (string) $source['url'],
                    'title' => $fallback,
                    'hash'  => $hash,
                    'count' => count( $documents ),
                    'max'   => $this->max_pages(),
                )
            );
            $state['count']     = count( $documents );
            $state['documents'] = count( $documents );

            return $state;
        }

        private function finish( int $number, array $state, array $queue ): array {
            $named = array();
            foreach ( 'text' === $state['kind'] ? array() : $queue as $url ) {
                $named[ $this->key( (string) $url ) ] = true;
            }
            if ( 'text' === $state['kind'] ) {
                $named['file'] = true;
            }
            $keys = array();
            foreach ( $this->records( $number, $state ) as $key => $record ) {
                $key = (string) $key;
                if ( ! isset( $named[ $key ] ) ) {
                    if ( 'file' === $key ) {
                        for ( $index = 0, $documents = (int) ( $record['count'] ?? 0 ); $index < $documents; $index++ ) {
                            $this->passages()->remove_keyed( self::KIND, $number, 'file:' . $index );
                        }
                    } else {
                        $this->drop_page( $number, $key, (int) ( $record['count'] ?? 1 ) );
                    }
                    $this->put_record( $number, $state, $key, null );
                    continue;
                }
                for ( $index = 0, $documents = max( 1, (int) ( $record['count'] ?? 1 ) ); $index < $documents; $index++ ) {
                    $keys[ 'file' === $key ? 'file:' . $index : ( 0 === $index ? $key : $key . ':' . $index ) ] = true;
                }
            }
            foreach ( $this->passages()->keys( self::KIND, $number ) as $key ) {
                if ( ! isset( $keys[ $key ] ) ) {
                    $this->passages()->remove_keyed( self::KIND, $number, $key );
                }
            }

            $all              = $this->records( $number, $state );
            $state['count']   = isset( $all['file'] ) ? (int) ( $all['file']['count'] ?? 1 ) : count( $all );
            $state['state']   = 'ok';
            $state['phase']   = '';
            $state['read_at'] = time();
            $state['robots']  = array();
            unset( $state['_queue'] );
            if ( empty( $all ) && '' === $state['error'] ) {
                $state['state'] = 'failed';
                $state['error'] = $state['failed'] > 0 ? __( 'No page of the website answered. It is tried again tomorrow.', 'wordplus-sdk' ) : __( 'No page could be read at this address.', 'wordplus-sdk' );
            } elseif ( '' !== $state['error'] ) {
                $state['state'] = 'failed';
            }

            return $state;
        }

        private function failed( array $state, string $why ): array {
            $state['state']   = 'failed';
            $state['phase']   = '';
            $state['error']   = $why;
            $state['read_at'] = time();
            $state['robots']  = array();
            unset( $state['_queue'] );

            return $state;
        }

        public function key( string $url ): string {
            return md5( $url );
        }

        public function short( string $url ): string {
            $host = (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
            $path = (string) wp_parse_url( $url, PHP_URL_PATH );

            return $host . ( '/' === $path ? '' : rtrim( $path, '/' ) );
        }

        public function discover( string $site, int $seconds = 45 ) {
            $site = trim( $site );
            if ( '' !== $site && false === strpos( $site, '://' ) ) {
                $site = 'https://' . $site;
            }
            $host = (string) wp_parse_url( $site, PHP_URL_HOST );
            $port = wp_parse_url( $site, PHP_URL_PORT );
            if ( '' === $host || false !== strpos( $host, '*' ) ) {
                return new WP_Error( $this->code( 'website_fetch' ), __( 'Give the full address, starting with https.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }
            $reader = $this->reader();
            if ( null === $reader ) {
                return new WP_Error( $this->code( 'website_reader' ), __( 'This site cannot read other websites, as the WordPlus SDK it carries has no web reader.', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $origin = 'https://' . strtolower( $host ) . ( $port ? ':' . (int) $port : '' );
            $until  = microtime( true ) + max( 1, $seconds );

            $robots = $reader->fetch( $origin . '/robots.txt', array( 'bytes' => WordPlus_SDK_Web_Reader::ROBOTS_BYTES, 'accept' => 'text/plain' ) );
            if ( is_wp_error( $robots ) ) {
                return new WP_Error( $this->code( 'website_fetch' ), $robots->get_error_message(), array( 'status' => 400 ) );
            }
            if ( $robots['status'] >= 500 ) {
                return new WP_Error( $this->code( 'website_fetch' ), __( 'The website did not answer, so it is looked at later.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }
            $named = 200 === $robots['status'] ? WordPlus_SDK_Web_Reader::robots_sitemaps( $robots['body'] ) : array();

            $sitemaps = array();
            foreach ( array_merge( $named, array( '/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml' ) ) as $address ) {
                $address = WordPlus_SDK_Web_Reader::absolute( $address, $origin . '/' );
                if ( is_string( $address ) && 0 === strpos( $address, 'https://' ) && WordPlus_SDK_Web_Reader::same_site( $address, $origin ) && ! in_array( $address, $sitemaps, true ) ) {
                    $sitemaps[] = $address;
                }
            }

            $found = array();
            $look  = function ( string $url, string $kind ) use ( &$found, $until ): bool {
                if ( microtime( true ) >= $until ) {
                    return false;
                }
                $got = $this->detect( array( 'url' => $url ) );
                if ( is_wp_error( $got ) || $kind !== $got['kind'] || ( $got['count'] < 1 && empty( $got['more'] ) ) ) {
                    return false;
                }
                $found[] = array(
                    'url'     => (string) $got['url'],
                    'kind'    => $kind,
                    'title'   => (string) $got['title'],
                    'count'   => (int) $got['count'],
                    'more'    => (bool) $got['more'],
                    'summary' => (string) $got['summary'],
                );

                return true;
            };

            $look( $origin . '/llms.txt', 'llms' );
            foreach ( array_slice( $sitemaps, 0, 5 ) as $url ) {
                if ( $look( $url, 'sitemap' ) ) {
                    break;
                }
            }

            return $found;
        }

        public function detect( array $args ) {
            $settings = $this->settings( array( 'url' => $args['url'] ?? '' ) );
            if ( is_wp_error( $settings ) ) {
                return $settings;
            }
            $reader = $this->reader();
            if ( null === $reader ) {
                return new WP_Error( $this->code( 'website_reader' ), __( 'This site cannot read other websites, as the WordPlus SDK it carries has no web reader.', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $url   = (string) $settings['url'];
            $state = array( 'robots' => array() );
            $why   = function ( string $code, string $message ) {
                return new WP_Error( $code, $message, array( 'status' => 400 ) );
            };

            $robots = $this->robots( $reader, $state, $url );
            if ( is_wp_error( $robots ) ) {
                return $why( $this->code( 'website_fetch' ), $robots->get_error_message() );
            }
            if ( ! WordPlus_SDK_Web_Reader::allowed( $robots, $url ) ) {
                return $why( $this->code( 'website_robots' ), __( 'The robots.txt of the website asks not to read this address.', 'wordplus-sdk' ) );
            }

            $got = $reader->fetch( $url, array( 'bytes' => self::LIST_BYTES ) );
            if ( is_wp_error( $got ) ) {
                return $why( $this->code( 'website_fetch' ), $got->get_error_message() );
            }
            if ( 200 !== $got['status'] ) {
                /* translators: %d: an HTTP status, such as 404 */
                return $why( $this->code( 'website_status' ), sprintf( __( 'The address answered %d, so nothing was read.', 'wordplus-sdk' ), (int) $got['status'] ) );
            }

            $most  = $this->max_pages();
            $kind  = WordPlus_SDK_Web_Reader::kind( $got['url'], $got['body'], $got['type'] );
            $title = '';
            $extra = 0;
            $more  = false;

            if ( 'text' === $kind ) {
                $named = '';
                $all   = 0;
                $found = $this->documents( WordPlus_SDK_Web_Reader::sections( $got['body'] ), $named, $all );
                if ( 0 === $all ) {
                    return $why( $this->code( 'website_empty' ), __( 'The file has no words to read.', 'wordplus-sdk' ) );
                }
                $title = '' !== $named ? $named : (string) ( $found[0]['title'] ?? '' );
                $count = $all;
            } elseif ( 'page' === $kind ) {
                $page = WordPlus_SDK_Web_Reader::page( $got['body'] );
                if ( $page['noindex'] ) {
                    return $why( $this->code( 'website_noindex' ), __( 'The page asks not to be indexed, so it is not read.', 'wordplus-sdk' ) );
                }
                $title = (string) $page['title'];
                $count = 1;
            } else {
                $list  = $this->listing( $reader, $state, $got, false, microtime( true ) + self::DETECT_SECONDS, $most + 1 );
                $title = 'llms' === $kind ? (string) $list['title'] : '';
                $count = count( $list['pages'] );
                $extra = (int) $list['optional'];
                $more  = (bool) $list['more'];
                if ( 0 === $count && 0 === $extra && ! $more ) {
                    return $why( $this->code( 'website_empty' ), __( 'The address names no page of its website to read.', 'wordplus-sdk' ) );
                }
            }

            $title = mb_substr( sanitize_text_field( $title ), 0, 120 );
            $over  = $count > $most;

            return array(
                'kind'     => $kind,
                'url'      => $url,
                'title'    => $title,
                'count'    => $count,
                'more'     => $more,
                'optional' => $extra,
                'most'     => $most,
                'over'     => $over,
                'summary'  => $this->summary( $kind, $count, $more ),
                'note'     => $over ? $this->over( $kind, $count, $more, $most ) : '',
            );
        }

        private function summary( string $kind, int $count, bool $partial ): string {
            $number = number_format_i18n( $count );

            switch ( $kind ) {
                case 'text':
                    /* translators: %s: how many sections, as 160 */
                    return sprintf( _n( 'A full text file, %s section', 'A full text file, %s sections', $count, 'wordplus-sdk' ), $number );
                case 'llms':
                    /* translators: %s: how many pages, as 199 */
                    return sprintf( _n( 'An llms.txt, %s page', 'An llms.txt, %s pages', $count, 'wordplus-sdk' ), $number );
                case 'sitemap':
                    return $partial
                        /* translators: %s: how many pages, as 1,200 */
                        ? sprintf( _n( 'A sitemap, %s page or more', 'A sitemap, %s pages or more', $count, 'wordplus-sdk' ), $number )
                        /* translators: %s: how many pages, as 1,200 */
                        : sprintf( _n( 'A sitemap, %s page', 'A sitemap, %s pages', $count, 'wordplus-sdk' ), $number );
                default:
                    return __( 'One page', 'wordplus-sdk' );
            }
        }

        private function over( string $kind, int $count, bool $more, int $most ): string {
            $number = number_format_i18n( $more ? $most : $count );
            $first  = number_format_i18n( $most );

            if ( 'text' === $kind ) {
                /* translators: 1: how many sections the file has, 2: how many are read */
                return sprintf( __( 'This file has %1$s sections. The first %2$s are read', 'wordplus-sdk' ), $number, $first );
            }
            if ( 'llms' === $kind ) {
                /* translators: 1: how many pages it lists, 2: how many are read */
                return sprintf( __( 'This llms.txt lists %1$s pages. The first %2$s are read. Choose which pages to read the ones you need', 'wordplus-sdk' ), $number, $first );
            }

            return $more
                /* translators: %s: how many pages are read, as 5,000 */
                ? sprintf( __( 'This sitemap lists more than %1$s pages. The first %1$s are read. Choose which pages to read the ones you need', 'wordplus-sdk' ), $first )
                /* translators: 1: how many pages it lists, 2: how many are read */
                : sprintf( __( 'This sitemap lists %1$s pages. The first %2$s are read. Choose which pages to read the ones you need', 'wordplus-sdk' ), $number, $first );
        }

        private function count( array $state ): int {
            return max( 0, (int) $state['count'] );
        }

        public function present( array $source ): array {
            $state   = $this->state( (int) $source['number'] );
            $address = $this->short( (string) $source['url'] );
            $count   = $this->count( $state );
            $title   = '' !== $state['title'] ? (string) $state['title'] : $address;
            $total   = 0;

            if ( 'reading' === $state['state'] ) {
                $total = (int) $state['total'];
                $detail = 'list' === $state['phase'] || 0 === $total
                    /* translators: %s: an address, as better-messages.com/llms.txt */
                    ? sprintf( __( 'Finding the pages of %s', 'wordplus-sdk' ), $address )
                    /* translators: 1: how many pages are read, 2: of how many, 3: an address */
                    : sprintf( _n( '%1$d of %2$d page read, from %3$s', '%1$d of %2$d pages read, from %3$s', $total, 'wordplus-sdk' ), min( (int) $state['at'], $total ), $total, $address );
                $status = 'reading';
            } elseif ( 'failed' === $state['state'] ) {
                $detail = (string) $state['error'];
                if ( $count > 0 ) {
                    /* translators: %d: how many pages */
                    $detail .= ' ' . sprintf( _n( 'The assistant answers from the %d page read before.', 'The assistant answers from the %d pages read before.', $count, 'wordplus-sdk' ), $count );
                }
                $status = 'failed';
            } else {
                /* translators: 1: an address, 2: how many pages, 3: how long ago, as 2 hours */
                $detail = sprintf( _n( '%1$s, %2$d page, read again daily, last %3$s ago', '%1$s, %2$d pages, read again daily, last %3$s ago', $count, 'wordplus-sdk' ), $address, $count, human_time_diff( (int) $state['read_at'], time() ) );
                if ( $state['left'] > 0 ) {
                    /* translators: %d: how many pages */
                    $detail .= ', ' . sprintf( _n( '%d left out by its robots.txt', '%d left out by its robots.txt', (int) $state['left'], 'wordplus-sdk' ), (int) $state['left'] );
                }
                if ( $state['failed'] > 0 ) {
                    /* translators: %d: how many pages */
                    $detail .= ', ' . sprintf( _n( '%d did not answer', '%d did not answer', (int) $state['failed'], 'wordplus-sdk' ), (int) $state['failed'] );
                }
                $status = 'ok';
            }

            return array(
                'title'   => $title,
                'detail'  => $detail,
                'status'  => $status,
                'done'    => 'reading' === $status && $total > 0 ? min( (int) $state['at'], $total ) : null,
                'total'   => 'reading' === $status && $total > 0 ? $total : null,
                'host'    => (string) preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( (string) $source['url'], PHP_URL_HOST ) ) ),
                'website' => array(
                    'url'      => (string) $source['url'],
                    'include'  => array_values( (array) ( $source['include'] ?? array() ) ),
                    'skip'     => array_values( (array) ( $source['skip'] ?? array() ) ),
                    'optional' => ! empty( $source['optional'] ),
                    'found'    => (string) $state['kind'],
                    'pages'    => $count,
                    'refreshed' => (int) $state['read_at'] > 0 ? gmdate( 'c', (int) $state['read_at'] ) : null,
                ),
            );
        }
    }
}
