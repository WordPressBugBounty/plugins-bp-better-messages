<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Site_Icons' ) ) {

    final class WordPlus_SDK_Site_Icons
    {
        const OPTION = 'wordplus_site_icons';

        const FOLDER = 'wordplus/site-icons';

        const FETCH = 'wordplus_site_icons_fetch';

        const PAGE_BYTES = 524288;

        const ICON_BYTES = 262144;

        const TIMEOUT = 5;

        const TRIES = 4;

        const TYPES = array(
            'png'  => 'image/png',
            'ico'  => 'image/x-icon',
            'jpg'  => 'image/jpeg',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
        );

        private $reader;

        public function __construct( $reader = null )
        {
            $this->reader = $reader;
        }

        public function get( $plugin, $key )
        {
            $kept    = $this->kept( $plugin, $key );
            $picture = (int) ( $kept['picture'] ?? 0 );
            $picture = $picture > 0 && $this->is_picture( $picture ) ? $picture : 0;
            $favicon = array(
                'url'     => $this->file_url( (string) ( $kept['file'] ?? '' ) ),
                'address' => (string) ( $kept['address'] ?? '' ),
                'at'      => (int) ( $kept['at'] ?? 0 ),
                'error'   => (string) ( $kept['error'] ?? '' ),
                'message' => (string) ( $kept['message'] ?? '' ),
            );
            $shown   = $picture ? (string) wp_get_attachment_image_url( $picture, array( 96, 96 ) ) : '';

            if ( '' !== $shown ) {
                return array( 'url' => $shown, 'from' => 'picture', 'picture' => $picture, 'favicon' => $favicon );
            }

            return array( 'url' => $favicon['url'], 'from' => '' === $favicon['url'] ? '' : 'favicon', 'picture' => 0, 'favicon' => $favicon );
        }

        public function url( $plugin, $key )
        {
            return (string) $this->get( $plugin, $key )['url'];
        }

        public function site( $size = 96 )
        {
            return function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( (int) $size ) : '';
        }

        public function picture( $plugin, $key, $attachment )
        {
            $attachment = (int) $attachment;
            if ( $attachment > 0 && ! $this->is_picture( $attachment ) ) {
                return new WP_Error( 'wordplus_site_icon_picture', _x( 'This file is not a picture of the media library.', 'Site icons', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $kept            = $this->kept( $plugin, $key );
            $kept['picture'] = max( 0, $attachment );
            $this->keep( $plugin, $key, $kept );

            return $this->get( $plugin, $key );
        }

        public function due( $plugin, $key, $address )
        {
            $home = self::home( $address );
            $kept = $this->kept( $plugin, $key );

            return '' !== $home && ( empty( $kept['at'] ) || (string) ( $kept['address'] ?? '' ) !== $home );
        }

        public function soon( $plugin, $key, $address )
        {
            if ( ! $this->due( $plugin, $key, $address ) ) {
                return false;
            }

            $home            = self::home( $address );
            $kept            = $this->kept( $plugin, $key );
            $kept['pending'] = $home;
            $this->keep( $plugin, $key, $kept );

            $args = array( (string) $plugin, (string) $key, $home );
            if ( ! wp_next_scheduled( self::FETCH, $args ) ) {
                wp_schedule_single_event( time(), self::FETCH, $args );
            }

            return true;
        }

        public function run( $plugin, $key, $address )
        {
            $kept = $this->kept( $plugin, $key );
            if ( self::home( $address ) === (string) ( $kept['pending'] ?? '' ) && $this->due( $plugin, $key, $address ) ) {
                $this->fetch( $plugin, $key, $address );
            }
        }

        public function fetch( $plugin, $key, $address )
        {
            $home = self::home( $address );
            $kept = $this->kept( $plugin, $key );
            $old  = (string) ( $kept['file'] ?? '' );

            $found = '' === $home
                ? new WP_Error( 'wordplus_site_icon_address', _x( 'This website has no address to read its icon from.', 'Site icons', 'wordplus-sdk' ), array( 'why' => 'address' ) )
                : $this->find( $home );
            $file  = is_wp_error( $found ) ? $found : $this->save( $plugin, $key, $found );

            $kept['address'] = $home;
            $kept['at']      = time();
            unset( $kept['pending'] );
            if ( is_wp_error( $file ) ) {
                $data            = $file->get_error_data();
                $kept['file']    = '';
                $kept['error']   = is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : 'none';
                $kept['message'] = $file->get_error_message();
            } else {
                $kept['file']    = $file;
                $kept['error']   = '';
                $kept['message'] = '';
            }
            $this->keep( $plugin, $key, $kept );

            if ( '' !== $old && $old !== $kept['file'] ) {
                $this->delete_file( $old );
            }

            return is_wp_error( $file ) ? $file : $this->get( $plugin, $key );
        }

        public function find( $home )
        {
            $reader = $this->reader();
            $page   = $reader->fetch( $home, array( 'bytes' => self::PAGE_BYTES, 'timeout' => self::TIMEOUT, 'accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5' ) );

            if ( is_wp_error( $page ) ) {
                $data = $page->get_error_data();
                $why  = is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : '';
                if ( 'too_big' !== $why ) {
                    return $page;
                }
                $page = null;
            }

            $links = array();
            $base  = $home;
            if ( is_array( $page ) && 200 === (int) $page['status'] && false !== strpos( (string) $page['type'], 'html' ) ) {
                $base  = (string) $page['url'];
                $links = array_slice( self::candidates( (string) $page['body'], $base ), 0, self::TRIES );
            }
            $root    = self::absolute( '/favicon.ico', $base );
            $links   = array_values( array_unique( array_merge( $links, array( $root ) ) ) );
            $refusal = null;

            foreach ( $links as $link ) {
                $icon = $reader->fetch( $link, array( 'bytes' => self::ICON_BYTES, 'timeout' => self::TIMEOUT, 'accept' => 'image/png,image/x-icon,image/vnd.microsoft.icon,image/webp,image/jpeg,image/gif;q=0.9,*/*;q=0.1' ) );
                if ( is_wp_error( $icon ) ) {
                    $data = $icon->get_error_data();
                    $why  = is_array( $data ) && isset( $data['why'] ) ? (string) $data['why'] : '';
                    if ( 'too_big' === $why ) {
                        $refusal = self::refused( 'too_big', _x( 'The icon of the website is too large to keep.', 'Site icons', 'wordplus-sdk' ) );
                    } elseif ( null === $refusal ) {
                        $refusal = $icon;
                    }
                    continue;
                }
                if ( 200 !== (int) $icon['status'] ) {
                    continue;
                }

                $ext = self::sniff( (string) $icon['body'] );
                if ( '' === $ext ) {
                    $refusal = $refusal ?? self::refused( 'type', _x( 'The icon of the website is not a picture of a kind that can be shown.', 'Site icons', 'wordplus-sdk' ) );
                    continue;
                }

                return array( 'body' => (string) $icon['body'], 'ext' => $ext, 'url' => (string) $icon['url'] );
            }

            return $refusal ?? self::refused( 'none', _x( 'The website names no icon, and it has no favicon.ico.', 'Site icons', 'wordplus-sdk' ) );
        }

        public static function candidates( $html, $base )
        {
            $head = (string) $html;
            $end  = stripos( $head, '</head' );
            if ( false !== $end ) {
                $head = substr( $head, 0, $end );
            }

            if ( ! preg_match_all( '/<link\b[^>]*>/i', $head, $tags ) ) {
                return array();
            }

            $found = array();
            foreach ( $tags[0] as $order => $tag ) {
                $attributes = self::attributes( $tag );
                $rel        = preg_split( '/\s+/', strtolower( trim( (string) ( $attributes['rel'] ?? '' ) ) ) );
                $rel        = is_array( $rel ) ? $rel : array();
                $apple      = in_array( 'apple-touch-icon', $rel, true ) || in_array( 'apple-touch-icon-precomposed', $rel, true );
                $href       = html_entity_decode( trim( (string) ( $attributes['href'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $type       = strtolower( trim( (string) ( $attributes['type'] ?? '' ) ) );
                $sizes      = strtolower( trim( (string) ( $attributes['sizes'] ?? '' ) ) );

                if ( ( ! $apple && ! in_array( 'icon', $rel, true ) ) || '' === $href ) {
                    continue;
                }
                if ( false !== strpos( $type, 'svg' ) || 'any' === $sizes || preg_match( '/\.svgz?(\?|$)/i', $href ) ) {
                    continue;
                }

                $url = self::absolute( $href, $base );
                if ( 0 !== stripos( $url, 'https://' ) ) {
                    continue;
                }

                $size = $apple ? 180 : 32;
                if ( preg_match_all( '/(\d+)x(\d+)/', $sizes, $pairs ) ) {
                    $size = max( array_map( 'intval', $pairs[1] ) );
                }

                $found[] = array( 'url' => $url, 'size' => $size, 'order' => $order );
            }

            usort(
                $found,
                static function ( $a, $b ) {
                    $big_a = $a['size'] >= 64;
                    $big_b = $b['size'] >= 64;
                    if ( $big_a !== $big_b ) {
                        return $big_a ? -1 : 1;
                    }
                    if ( $a['size'] !== $b['size'] ) {
                        return $big_a ? $a['size'] - $b['size'] : $b['size'] - $a['size'];
                    }

                    return $a['order'] - $b['order'];
                }
            );

            return array_values( array_unique( array_column( $found, 'url' ) ) );
        }

        public static function sniff( $bytes )
        {
            $bytes = (string) $bytes;
            $ext   = '';

            if ( 0 === strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 ) ) {
                $ext = 'png';
            } elseif ( 0 === strncmp( $bytes, "\x00\x00\x01\x00", 4 ) && strlen( $bytes ) >= 22 ) {
                $ext = 'ico';
            } elseif ( 0 === strncmp( $bytes, "\xFF\xD8\xFF", 3 ) ) {
                $ext = 'jpg';
            } elseif ( 0 === strncmp( $bytes, 'RIFF', 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
                $ext = 'webp';
            } elseif ( 0 === strncmp( $bytes, 'GIF87a', 6 ) || 0 === strncmp( $bytes, 'GIF89a', 6 ) ) {
                $ext = 'gif';
            }

            if ( '' !== $ext && 'ico' !== $ext && function_exists( 'getimagesizefromstring' ) && false === @getimagesizefromstring( $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                return '';
            }

            return $ext;
        }

        public function forget( $plugin, $key )
        {
            $all = $this->all();
            $id  = self::id( $plugin, $key );
            if ( isset( $all[ $id ] ) ) {
                $this->delete_file( (string) ( $all[ $id ]['file'] ?? '' ) );
                unset( $all[ $id ] );
                $this->store( $all );
            }
        }

        public function forget_plugin( $plugin )
        {
            foreach ( array_keys( $this->all() ) as $id ) {
                $parts = explode( '|', (string) $id, 2 );
                if ( (string) $plugin === $parts[0] && isset( $parts[1] ) ) {
                    $this->forget( $parts[0], $parts[1] );
                }
            }
        }

        public static function home( $address )
        {
            $address = strtolower( trim( (string) $address ) );
            $address = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $address );
            $address = (string) preg_replace( '#[/?\#].*$#', '', $address );
            $address = (string) preg_replace( '/^\*\./', '', $address );

            if ( '' === $address || ! preg_match( '/^[a-z0-9.\-\[\]:]+$/', $address ) ) {
                return '';
            }

            return 'https://' . $address . '/';
        }

        private function reader()
        {
            if ( null === $this->reader ) {
                if ( ! class_exists( 'WordPlus_SDK_Web_Reader' ) ) {
                    require_once __DIR__ . '/class-web-reader.php';
                }
                $this->reader = function_exists( 'wordplus_web_reader' ) && wordplus_web_reader() ? wordplus_web_reader() : new WordPlus_SDK_Web_Reader();
            }

            return $this->reader;
        }

        private function save( $plugin, $key, array $found )
        {
            $uploads = wp_upload_dir();
            $folder  = empty( $uploads['error'] ) ? rtrim( (string) $uploads['basedir'], '/' ) . '/' . self::FOLDER : '';

            if ( '' === $folder || ! wp_mkdir_p( $folder ) ) {
                return self::refused( 'folder', _x( 'The icon could not be saved, as the uploads folder cannot be written to.', 'Site icons', 'wordplus-sdk' ) );
            }

            $name = substr( md5( self::id( $plugin, $key ) . wp_salt( 'auth' ) ), 0, 16 ) . '-' . substr( md5( (string) $found['body'] ), 0, 10 ) . '.' . $found['ext'];
            if ( false === file_put_contents( $folder . '/' . $name, (string) $found['body'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                return self::refused( 'folder', _x( 'The icon could not be saved, as the uploads folder cannot be written to.', 'Site icons', 'wordplus-sdk' ) );
            }

            return self::FOLDER . '/' . $name;
        }

        private function file_url( $file )
        {
            if ( '' === $file || ! preg_match( '#^' . preg_quote( self::FOLDER, '#' ) . '/[a-f0-9]{16}-[a-f0-9]{10}\.(png|ico|jpg|webp|gif)$#D', $file ) ) {
                return '';
            }

            $uploads = wp_upload_dir( null, false );
            if ( ! empty( $uploads['error'] ) || ! file_exists( rtrim( (string) $uploads['basedir'], '/' ) . '/' . $file ) ) {
                return '';
            }

            return rtrim( (string) $uploads['baseurl'], '/' ) . '/' . $file;
        }

        private function delete_file( $file )
        {
            if ( '' === $file || ! preg_match( '#^' . preg_quote( self::FOLDER, '#' ) . '/[a-f0-9]{16}-[a-f0-9]{10}\.(png|ico|jpg|webp|gif)$#D', $file ) ) {
                return;
            }

            $uploads = wp_upload_dir( null, false );
            $path    = rtrim( (string) $uploads['basedir'], '/' ) . '/' . $file;
            if ( empty( $uploads['error'] ) && file_exists( $path ) ) {
                wp_delete_file( $path );
            }
        }

        private function is_picture( $attachment )
        {
            return function_exists( 'wp_attachment_is_image' ) ? (bool) wp_attachment_is_image( (int) $attachment ) : false;
        }

        private function kept( $plugin, $key )
        {
            $all = $this->all();
            $one = $all[ self::id( $plugin, $key ) ] ?? array();

            return is_array( $one ) ? $one : array();
        }

        private function keep( $plugin, $key, array $kept )
        {
            $all                              = $this->all();
            $all[ self::id( $plugin, $key ) ] = array_intersect_key( $kept, array_flip( array( 'picture', 'file', 'address', 'at', 'error', 'message', 'pending' ) ) );
            $this->store( $all );
        }

        private function all()
        {
            $all = get_option( self::OPTION, array() );

            return is_array( $all ) ? $all : array();
        }

        private function store( array $all )
        {
            if ( empty( $all ) ) {
                delete_option( self::OPTION );

                return;
            }
            update_option( self::OPTION, $all, false );
        }

        private static function id( $plugin, $key )
        {
            return sanitize_key( (string) $plugin ) . '|' . preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $key );
        }

        private static function absolute( $link, $base )
        {
            if ( ! class_exists( 'WordPlus_SDK_Web_Reader' ) ) {
                require_once __DIR__ . '/class-web-reader.php';
            }

            return WordPlus_SDK_Web_Reader::absolute( $link, $base );
        }

        private static function attributes( $tag )
        {
            $attributes = array();
            if ( preg_match_all( '/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/', (string) $tag, $pairs, PREG_SET_ORDER ) ) {
                foreach ( $pairs as $pair ) {
                    $name = strtolower( $pair[1] );
                    if ( ! isset( $attributes[ $name ] ) ) {
                        $attributes[ $name ] = $pair[2] . ( $pair[3] ?? '' ) . ( $pair[4] ?? '' );
                    }
                }
            }

            return $attributes;
        }

        private static function refused( $code, $message )
        {
            return new WP_Error( 'wordplus_site_icon_' . $code, $message, array( 'why' => $code ) );
        }
    }
}
