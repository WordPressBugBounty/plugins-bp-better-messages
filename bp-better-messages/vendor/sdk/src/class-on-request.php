<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_On_Request' ) ) {
    final class WordPlus_SDK_On_Request
    {
        const LIST_FILE = 'on-request.json';

        const OPTION = 'wordplus_sdk_on_request';

        const TYPES = array( 'mo', 'svg', 'json', 'webp', 'png', 'jpg' );

        private $name;

        private $root;

        private $elsewhere;

        private $items = null;

        private $found = array();

        public function __construct( $name, $root, $elsewhere = null )
        {
            $this->name      = sanitize_key( (string) $name );
            $this->root      = untrailingslashit( (string) $root );
            $this->elsewhere = is_callable( $elsewhere ) ? $elsewhere : null;
        }

        public function items()
        {
            if ( null === $this->items ) {
                $this->items = array();
                $file        = $this->root . '/' . self::LIST_FILE;
                $list        = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;

                foreach ( is_array( $list ) && isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array() as $item => $data ) {
                    if ( self::valid_item( $item, $data ) ) {
                        $this->items[ (string) $item ] = array(
                            'cloud' => (string) $data['cloud'],
                            'bytes' => (int) $data['bytes'],
                            'files' => array_map( 'strval', $data['files'] ),
                        );
                    }
                }
            }

            return $this->items;
        }

        public function item_of( $relative )
        {
            $relative = trim( (string) $relative, '/' );

            foreach ( $this->items() as $item => $data ) {
                foreach ( array_keys( $data['files'] ) as $path ) {
                    if ( $path === $relative || 0 === strpos( $path, $relative . '/' ) ) {
                        return $item;
                    }
                }
            }

            return null;
        }

        public function find( $relative )
        {
            $relative = trim( (string) $relative, '/' );

            if ( ! array_key_exists( $relative, $this->found ) ) {
                $this->found[ $relative ] = $this->look( $relative );
            }

            return $this->found[ $relative ];
        }

        private function look( $relative )
        {
            $item = $this->item_of( $relative );

            if ( null === $item ) {
                return null;
            }

            $probe = $this->probe( $item, $relative );

            if ( is_readable( $this->root . '/' . $probe ) ) {
                return $this->at( $this->root, $relative );
            }

            if ( $this->elsewhere ) {
                $found = call_user_func( $this->elsewhere, $probe );

                if ( is_string( $found ) && '' !== $found ) {
                    return $this->at( substr( $found, 0, - strlen( '/' . $probe ) ), $relative );
                }
            }

            if ( is_readable( $this->dir() . $probe ) ) {
                return array(
                    'path' => $this->dir() . $relative,
                    'url'  => $this->dir_url() . $relative,
                );
            }

            return null;
        }

        public function status()
        {
            $fetched = $this->fetched();
            $status  = array();

            foreach ( $this->items() as $item => $data ) {
                $probe = (string) array_keys( $data['files'] )[0];
                $state = 'missing';

                if ( is_readable( $this->root . '/' . $probe ) || ( $this->elsewhere && call_user_func( $this->elsewhere, $probe ) ) ) {
                    $state = 'here';
                } elseif ( is_readable( $this->dir() . $probe ) ) {
                    $state = isset( $fetched[ $item ] ) && $fetched[ $item ] === $data['cloud'] ? 'downloaded' : 'older';
                }

                $status[ $item ] = array(
                    'state' => $state,
                    'bytes' => $data['bytes'],
                    'files' => count( $data['files'] ),
                    'from'  => self::cloud_files() ? (string) wp_parse_url( WordPlus_SDK_Cloud_Files::cdn_url( $this->address( $data['cloud'] ) ), PHP_URL_HOST ) : '',
                );
            }

            return $status;
        }

        public function wanted( $item )
        {
            $status = $this->status();

            return isset( $status[ $item ] ) && in_array( $status[ $item ]['state'], array( 'missing', 'older' ), true );
        }

        public function fetch( $item, $timeout = 60 )
        {
            $items = $this->items();

            if ( ! isset( $items[ $item ] ) ) {
                return new WP_Error( 'wordplus_on_request_unknown', __( 'There is nothing to download by that name.', 'wordplus-sdk' ) );
            }

            if ( ! self::cloud_files() ) {
                return new WP_Error( 'wordplus_on_request_failed', __( 'The download failed. Try again later.', 'wordplus-sdk' ) );
            }

            $data     = $items[ $item ];
            $response = WordPlus_SDK_Cloud_Files::get( $this->address( $data['cloud'] ), array( 'timeout' => max( 1, (int) $timeout ) ), array( __CLASS__, 'is_payload' ) );

            if ( is_wp_error( $response ) ) {
                return $response;
            }

            if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
                return new WP_Error( 'wordplus_on_request_failed', __( 'The download failed. Try again later.', 'wordplus-sdk' ) );
            }

            $payload = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            $files   = array();

            foreach ( $data['files'] as $path => $hash ) {
                $bytes = isset( $payload['files'][ $path ] ) && is_string( $payload['files'][ $path ] ) ? base64_decode( $payload['files'][ $path ], true ) : false;

                if ( false === $bytes || ! hash_equals( $hash, hash( 'sha256', $bytes ) ) ) {
                    return new WP_Error( 'wordplus_on_request_mismatch', __( 'The downloaded files are not the ones expected, so none was kept.', 'wordplus-sdk' ) );
                }

                $files[ $path ] = $bytes;
            }

            foreach ( $files as $path => $bytes ) {
                $file = $this->dir() . $path;

                if ( ! wp_mkdir_p( dirname( $file ) ) || false === file_put_contents( $file, $bytes ) ) {
                    return new WP_Error( 'wordplus_on_request_save', __( 'The files could not be saved in the uploads folder.', 'wordplus-sdk' ) );
                }
            }

            $fetched            = $this->fetched();
            $fetched[ $item ]   = $data['cloud'];
            $all                = (array) get_option( self::OPTION, array() );
            $all[ $this->name ] = $fetched;
            update_option( self::OPTION, $all, false );

            $this->found = array();

            do_action( 'wordplus_sdk_on_request_fetched', $this->name, $item, array_keys( $files ) );

            return true;
        }

        public static function is_payload( $body )
        {
            $data = json_decode( (string) $body, true );

            return is_array( $data ) && isset( $data['files'] ) && is_array( $data['files'] );
        }

        public function rest_status()
        {
            return rest_ensure_response( array( 'name' => $this->name, 'items' => $this->status() ) );
        }

        public function rest_fetch( WP_REST_Request $request )
        {
            $done = $this->fetch( (string) $request->get_param( 'item' ) );

            return is_wp_error( $done ) ? $done : $this->rest_status();
        }

        private function at( $root, $relative )
        {
            return array(
                'path' => $root . '/' . $relative,
                'url'  => plugins_url( $relative, $root . '/' . self::LIST_FILE ),
            );
        }

        private function probe( $item, $relative )
        {
            $files = array_keys( $this->items()[ $item ]['files'] );

            foreach ( $files as $path ) {
                if ( $path === $relative || 0 === strpos( $path, $relative . '/' ) ) {
                    return $path;
                }
            }

            return (string) $files[0];
        }

        private function fetched()
        {
            $all = (array) get_option( self::OPTION, array() );

            return isset( $all[ $this->name ] ) && is_array( $all[ $this->name ] ) ? $all[ $this->name ] : array();
        }

        private function address( $cloud )
        {
            return self::cloud_files() ? WordPlus_SDK_Cloud_Files::ORIGIN . WordPlus_SDK_Cloud_Files::FILES . ltrim( $cloud, '/' ) : '';
        }

        private static function cloud_files()
        {
            if ( ! class_exists( 'WordPlus_SDK_Cloud_Files' ) ) {
                $helper = WordPlus_SDK::instance()->path( 'src/pickers/class-cloud-files.php' );

                if ( ! is_readable( $helper ) ) {
                    return false;
                }

                require_once $helper;
            }

            return true;
        }

        private function dir()
        {
            $upload = wp_upload_dir( null, false );

            return untrailingslashit( (string) $upload['basedir'] ) . '/wordplus/data/' . $this->name . '/';
        }

        private function dir_url()
        {
            $upload = wp_upload_dir( null, false );

            return untrailingslashit( (string) $upload['baseurl'] ) . '/wordplus/data/' . $this->name . '/';
        }

        private static function valid_item( $item, $data )
        {
            if ( ! is_string( $item ) || ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/i', $item ) || ! is_array( $data ) ) {
                return false;
            }

            if ( ! isset( $data['cloud'], $data['bytes'], $data['files'] ) || ! is_string( $data['cloud'] ) || ! is_array( $data['files'] ) || ! $data['files'] ) {
                return false;
            }

            if ( ! preg_match( '#^sdk/data/[A-Za-z0-9][A-Za-z0-9._-]*\.json$#', $data['cloud'] ) ) {
                return false;
            }

            foreach ( $data['files'] as $path => $hash ) {
                $path = (string) $path;

                if ( ! preg_match( '#^[A-Za-z0-9][A-Za-z0-9._-]*(/[A-Za-z0-9][A-Za-z0-9._-]*)*$#', $path ) || false !== strpos( $path, '..' )
                    || ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::TYPES, true ) || ! is_string( $hash ) || ! preg_match( '/^[0-9a-f]{64}$/', $hash ) ) {
                    return false;
                }
            }

            return true;
        }
    }
}
