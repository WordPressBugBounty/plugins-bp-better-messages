<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Locked_Files' ) ) :

    class Better_Messages_Locked_Files {

        const FOLDER = 'locked';
        const GOOD_FOR = HOUR_IN_SECONDS;
        const TEAM_FOR = 10 * MINUTE_IN_SECONDS;
        const UNSENT = 7;
        const PREVIEW = 3000;

        private $known = array();

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Locked_Files();
            }

            return $instance;
        }

        private static function no( $code, $text, $status = 409, array $more = array() ) {
            return new WP_Error( $code, $text, array( 'status' => $status ) + $more );
        }

        private static function table() {
            return bm_get_table( 'locked_files' );
        }

        public static function available() {
            if ( ! class_exists( 'WordPlus_SDK_Encryption_Files', false ) ) {
                $engine = Better_Messages()->encryption->engine();

                if ( ! $engine || ! method_exists( $engine, 'files' ) || ! $engine->files() ) {
                    return false;
                }
            }

            return WordPlus_SDK_Encryption_Files::available();
        }

        public function forget() {
            $this->known = array();
        }

        private function rows( $where, ...$values ) {
            global $wpdb;

            $found = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE ' . $where, ...$values ) );

            if ( '' !== (string) $wpdb->last_error || ! is_array( $found ) ) {
                return null;
            }

            $rows = array();

            foreach ( $found as $row ) {
                foreach ( array( 'id', 'item', 'blog_id', 'seller', 'size', 'seconds', 'width', 'height', 'place', 'created_at' ) as $key ) {
                    $row->$key = (int) $row->$key;
                }

                $rows[ $row->id ] = $row;
            }

            return $rows;
        }

        public function ahead( array $items ) {
            $new  = array_values( array_filter( $items, function ( $item ) { return ! isset( $this->known[ $item ] ); } ) );
            $rows = $new ? $this->rows( 'item IN (' . implode( ',', array_fill( 0, count( $new ), '%d' ) ) . ') ORDER BY item,place,id', ...$new ) : null;

            if ( null !== $rows ) {
                $this->known += array_fill_keys( $new, array() );

                foreach ( $rows as $id => $row ) {
                    $this->known[ $row->item ][ $id ] = $row;
                }
            }
        }

        private function all( $item ) {
            if ( ! isset( $this->known[ $item ] ) ) {
                $rows = $this->rows( 'item=%d ORDER BY place,id', $item );

                if ( null === $rows ) {
                    return null;
                }

                $this->known[ $item ] = $rows;
            }

            return $this->known[ $item ];
        }

        public function of( $item ) {
            return array_keys( (array) $this->all( $item ) );
        }

        public function has( $item, $file = 0 ) {
            $rows = $this->all( $item );

            return null === $rows ? null : ( $file ? isset( $rows[ $file ] ) : (bool) $rows );
        }

        public function are( $item, array $files, $blurred ) {
            $rows = $this->all( $item );

            return null === $rows ? null : count( $rows ) === count( $files ) && ! array_diff( $files, array_keys( $rows ) ) && ( $blurred || ! array_filter( array_column( $rows, 'preview' ) ) );
        }

        public function ready( $item, $file = 0 ) {
            $rows = $this->all( $item );

            foreach ( (array) $rows as $row ) {
                if ( ( ! $file || $row->id === $file ) && ( null === $this->key_of( $row ) || ! is_readable( $this->path_of( $row ) ) ) ) {
                    return false;
                }
            }

            return null !== $rows;
        }

        public function shown( $send ) {
            return array_values( array_map( static function ( $row ) use ( $send ) {
                return array(
                    'id' => $row->id, 'kind' => $row->kind, 'size' => $row->size, 'seconds' => $row->seconds, 'width' => $row->width, 'height' => $row->height,
                    'preview' => $row->preview, 'price' => $send->prices[ $row->id ] ?? 0,
                );
            }, (array) $this->all( $send->item ) ) );
        }

        public function kind_of( $send, $file ) {
            $rows = (array) $this->all( $send->item );

            if ( $file ) {
                return isset( $rows[ $file ] ) ? $rows[ $file ]->kind : 'file';
            }

            return ! $rows ? 'text' : ( 1 === count( $rows ) && '' === (string) $send->hidden ? reset( $rows )->kind : 'all' );
        }

        public function form( $thread_id, $member ) {
            $files = Better_Messages_Files();
            $may   = self::available() && $files->user_can_upload( $member, $thread_id );
            $sizes = array();

            foreach ( array( 'images', 'videos', 'audio', 'other' ) as $group ) {
                $sizes[ $group ] = (int) min( (float) $files->max_upload_mb( $group, $thread_id, $member ) * MB_IN_BYTES, wp_max_upload_size() );
            }

            return array( 'upload' => $may ? array( 'formats' => array_values( $files->allowed_upload_extensions( $thread_id, $member ) ), 'sizes' => $sizes ) : null );
        }

        public function add( $member, $thread_id, array $file, array $facts = array() ) {
            global $wpdb;

            if ( ! self::available() ) {
                return self::no( 'locked_files_off', _x( 'Files can’t be locked on this site. A hidden text can.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            $files   = Better_Messages_Files();
            $waiting = $this->rows( 'seller=%d AND item=0', $member );

            if ( null === $waiting || count( $waiting ) >= 3 * Better_Messages_Locked::FILES ) {
                return self::no( 'locked_files_many', _x( 'Send or remove the files you added before.', 'Locked messages', 'bp-better-messages' ), 429 );
            }

            $name = isset( $file['name'] ) ? wp_basename( (string) $file['name'] ) : '';
            $type = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

            if ( '' === $type || ! $files->user_can_upload( $member, $thread_id ) || ! in_array( $type, $files->allowed_upload_extensions( $thread_id, $member ), true ) ) {
                return self::no( 'locked_file_type', _x( 'This type of file can’t be sent here.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            $file = apply_filters( 'wp_handle_upload_prefilter', $file );
            $path = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
            $size = '' === $path || ! is_file( $path ) ? 0 : (int) filesize( $path );

            if ( ! empty( $file['error'] ) || ! $size ) {
                return self::no( 'locked_file_failed', is_string( $file['error'] ?? null ) && ! is_numeric( $file['error'] ) && '' !== $file['error'] ? wp_strip_all_tags( $file['error'] ) :
                    _x( 'The file couldn’t be added. Try again, or pick a smaller one.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            if ( $size > (float) $files->max_upload_mb( $files->size_group( $name ), $thread_id, $member ) * MB_IN_BYTES ) {
                return self::no( 'locked_file_large', _x( 'This file is too large.', 'Locked messages', 'bp-better-messages' ), 413 );
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';

            $real = wp_check_filetype_and_ext( $path, $name, $files->upload_mimes( array(), $member ) );

            if ( empty( $real['type'] ) || empty( $real['ext'] ) ) {
                return self::no( 'locked_file_type', _x( 'This type of file can’t be sent here.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            $clean = $this->without_place( $path, $real['type'] );

            if ( null === $clean ) {
                return self::no( 'locked_file_type', _x( 'This photo can’t be read here. Try another one.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            $target = $this->new_path();
            $key    = WordPlus_SDK_Encryption_Files::new_key();
            $shape  = 0 === strpos( $real['type'], 'image/' ) ? wp_getimagesize( $clean ) : false;
            $done   = $target ? WordPlus_SDK_Encryption_Files::encrypt_file( $clean, $this->folder() . $target, $key ) : self::no( 'locked_folder', '' );
            $size   = (int) filesize( $clean );

            if ( $clean !== $path ) {
                wp_delete_file( $clean );
            }

            if ( is_wp_error( $done ) ) {
                return self::no( 'locked_file_failed', _x( 'The file couldn’t be stored. Try again.', 'Locked messages', 'bp-better-messages' ), 500 );
            }

            $kinds = array( 'images' => 'photo', 'videos' => 'video', 'audio' => 'audio' );
            $kind  = $kinds[ $files->size_group( 'file.' . $real['ext'] ) ] ?? 'file';
            $seal  = Better_Messages()->encryption;
            $made  = $wpdb->insert( self::table(), array(
                'blog_id' => get_current_blog_id(), 'seller' => $member, 'path' => $target,
                'file_key' => $seal->seal_locked( WordPlus_SDK_Encryption_Files::base64url( $key ), $member ),
                'name' => $seal->seal_locked( $files->limit_filename_bytes( sanitize_text_field( $real['proper_filename'] ? $real['proper_filename'] : $name ), 200 ), $member ),
                'mime' => $real['type'], 'kind' => $kind, 'size' => $size, 'seconds' => self::number( $facts['seconds'] ?? 0, DAY_IN_SECONDS ),
                'width' => $shape ? (int) $shape[0] : self::number( $facts['width'] ?? 0, 20000 ), 'height' => $shape ? (int) $shape[1] : self::number( $facts['height'] ?? 0, 20000 ),
                'preview' => self::preview( $facts['preview'] ?? '' ), 'created_at' => time(),
            ), array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%d' ) );

            if ( ! $made ) {
                wp_delete_file( $this->folder() . $target );

                return self::no( 'locked_file_failed', _x( 'The file couldn’t be stored. Try again.', 'Locked messages', 'bp-better-messages' ), 500 );
            }

            return array( 'id' => (int) $wpdb->insert_id, 'kind' => $kind, 'size' => $size );
        }

        private static function number( $value, $most ) {
            return is_numeric( $value ) ? (int) max( 0, min( $most, (int) $value ) ) : 0;
        }

        private static function preview( $data ) {
            if ( ! is_string( $data ) || strlen( $data ) > self::PREVIEW || ! preg_match( '#^data:image/(?:jpeg|png|webp);base64,([A-Za-z0-9+/]+={0,2})$#D', $data, $found ) ) {
                return '';
            }

            $shape = getimagesizefromstring( (string) base64_decode( $found[1], true ) );

            return $shape && $shape[0] <= 32 && $shape[1] <= 32 ? $data : '';
        }

        private function without_place( $path, $mime ) {
            if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
                return $path;
            }

            $editor = wp_get_image_editor( $path, array( 'mime_type' => $mime ) );

            if ( is_wp_error( $editor ) ) {
                return null;
            }

            if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
                $editor->maybe_exif_rotate();
            }

            $editor->set_quality( 92 );
            $saved = $editor->save( get_temp_dir() . 'bm-locked-' . strtolower( wp_generate_password( 20, false ) ) . ( 'image/png' === $mime ? '.png' : '.jpg' ), $mime );
            $saved = is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ? null : $saved['path'];

            if ( null !== $saved && ! $editor instanceof WP_Image_Editor_GD && ! self::strip( $saved ) ) {
                wp_delete_file( $saved );

                return null;
            }

            return $saved;
        }

        private static function strip( $path ) {
            if ( ! class_exists( 'Imagick' ) ) {
                return false;
            }

            try {
                $image  = new Imagick( $path );
                $colour = $image->getImageProfiles( 'icc', true );
                $image->stripImage();

                if ( ! empty( $colour['icc'] ) ) {
                    $image->profileImage( 'icc', $colour['icc'] );
                }

                $done = $image->writeImage( $path );
                $image->clear();

                return (bool) $done;
            } catch ( Exception $e ) {
                return false;
            }
        }

        private function folder( $blog_id = 0 ) {
            $away = $blog_id && is_multisite() && get_current_blog_id() !== $blog_id;

            if ( $away ) {
                switch_to_blog( $blog_id );
            }

            $uploads = wp_get_upload_dir();

            if ( $away ) {
                restore_current_blog();
            }

            return trailingslashit( $uploads['basedir'] ) . apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' ) . '/' . self::FOLDER . '/';
        }

        private function new_path() {
            $root = $this->folder();
            $sub  = gmdate( 'Y/m' ) . '/';

            if ( ! wp_mkdir_p( $root . $sub ) ) {
                return '';
            }

            if ( ! file_exists( $root . '.htaccess' ) ) {
                file_put_contents( $root . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
                file_put_contents( $root . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }

            return $sub . strtolower( wp_generate_password( 40, false ) ) . '.bin';
        }

        private function path_of( $row ) {
            return $this->folder( $row->blog_id ) . $row->path;
        }

        private function key_of( $row ) {
            $key = self::available() ? Better_Messages()->encryption->open_locked( $row->file_key, $row->seller ) : null;
            $key = null === $key ? false : WordPlus_SDK_Encryption_Files::unbase64url( $key );

            return is_string( $key ) && 32 === strlen( $key ) ? $key : null;
        }

        public function prices( $member, array $files, $prices, $price, array $rules ) {
            $no = static function ( $field, $text ) { return self::no( 'locked_field', $text, 400, array( 'field' => $field ) ); };

            if ( count( $files ) > min( Better_Messages_Locked::FILES, (int) $rules['files'] ) ) {
                /* translators: %s: a number. */
                return $no( 'files', sprintf( _x( 'A message can have up to %s locked files.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( min( Better_Messages_Locked::FILES, (int) $rules['files'] ) ) ) );
            }

            if ( $files ) {
                $mine = $this->rows( 'seller=%d AND item=0', $member );

                if ( null === $mine || array_diff( $files, array_keys( $mine ) ) || ! self::available() ) {
                    return $no( 'files', _x( 'A file is no longer there. Add it again.', 'Locked messages', 'bp-better-messages' ) );
                }
            }

            $prices = is_array( $prices ) ? array_filter( $prices, static function ( $one ) { return null !== $one; } ) : array();

            if ( ! $prices || count( $files ) < 2 ) {
                return array();
            }

            $clean = array();

            foreach ( $files as $file ) {
                $one = $prices[ $file ] ?? null;

                if ( ! is_int( $one ) || $one < $rules['least'] || $one > $price ) {
                    return $no( 'prices', sprintf(
                        /* translators: 1: the lowest price, 2: the highest price, both numbers. */
                        _x( 'Enter a price from %1$s to %2$s for each file.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( $rules['least'] ), number_format_i18n( $price ) ) );
                }

                $clean[ $file ] = $one;
            }

            if ( $price > array_sum( $clean ) ) {
                /* translators: %s: a number of Coins. */
                return $no( 'price', sprintf( _x( 'All files one by one cost %s. The price for everything can’t be higher.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( array_sum( $clean ) ) ) );
            }

            return $clean;
        }

        public function take( $member, array $files, $item, $blurred = true ) {
            global $wpdb;

            if ( $files && ! $blurred && false === $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET preview='' WHERE seller=%d AND item=0 AND id IN (" . implode( ',', array_map( 'intval', $files ) ) . ')', $member ) ) ) {
                return false;
            }

            foreach ( array_values( $files ) as $place => $file ) {
                if ( 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET item=%d,place=%d WHERE id=%d AND seller=%d AND item=0', $item, $place, $file, $member ) ) ) {
                    $this->release( $item );

                    return false;
                }
            }

            $this->forget();

            return true;
        }

        public function release( $item ) {
            global $wpdb;

            if ( $item > 0 ) {
                $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET item=0 WHERE item=%d', $item ) );
                $this->forget();
            }
        }

        public function pictures( array $files ) {
            $files = array_filter( array_map( 'intval', $files ) );
            $rows  = $files ? (array) $this->rows( "kind='photo' AND size<=%d AND id IN (" . implode( ',', $files ) . ')', 20 * MB_IN_BYTES ) : array();
            $found = array();

            foreach ( $rows as $row ) {
                $key   = $this->key_of( $row );
                $bytes = null === $key ? null : WordPlus_SDK_Encryption_Files::decrypt_string( $this->path_of( $row ), $key );

                if ( is_string( $bytes ) ) {
                    $found[] = 'data:' . $row->mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
                }
            }

            return $found;
        }

        public function opened( $send, $member, $only = null, $team = false ) {
            $files = array();

            foreach ( (array) $this->all( $send->item ) as $row ) {
                if ( null === $only || in_array( $row->id, $only, true ) ) {
                    $files[] = array(
                        'id' => $row->id, 'kind' => $row->kind, 'mime' => $row->mime, 'size' => $row->size, 'seconds' => $row->seconds, 'width' => $row->width, 'height' => $row->height,
                        'name' => (string) Better_Messages()->encryption->open_locked( $row->name, $row->seller ), 'url' => $this->address( $row, $send, $member, $team ),
                    );
                }
            }

            return $files;
        }

        private function address( $row, $send, $member, $team ) {
            $until = time() + ( $team ? self::TEAM_FOR : self::GOOD_FOR );

            return add_query_arg( array( 'm' => $member, 'u' => $until, 't' => $team ? 1 : 0, 's' => $this->signature( $row, $send, $member, $until, $team ) ), rest_url( 'better-messages/v1/locked/file/' . $row->id ) );
        }

        private function signature( $row, $send, $member, $until, $team ) {
            $has  = $team ? array( 'open' => array() ) : Better_Messages_Locked()->has( $send, $member );
            $have = array();

            foreach ( is_wp_error( $has ) ? array() : $has['open'] as $open ) {
                if ( 0 === $open->file || $open->file === $row->id ) {
                    $have[] = $open->file . '.' . $open->try;
                }
            }

            sort( $have );

            return substr( hash_hmac( 'sha256', implode( '|', array( 'locked-file', $row->id, $row->path, $member, $until, $team ? 1 : 0, implode( ',', $have ) ) ), wp_salt( 'auth' ) ), 0, 40 );
        }

        public function found( $id, array $asked, $range = '' ) {
            $rows   = $this->rows( 'id=%d AND item>0', (int) $id );
            $row    = $rows ? reset( $rows ) : null;
            $member = (int) ( $asked['m'] ?? 0 );
            $until  = (int) ( $asked['u'] ?? 0 );
            $team   = 1 === (int) ( $asked['t'] ?? 0 );
            $no     = self::no( 'locked_closed', _x( 'This is locked.', 'Locked messages', 'bp-better-messages' ), 403 );

            if ( null === $rows ) {
                return Better_Messages_Locked::unsure();
            }

            if ( ! $row || ! is_string( $asked['s'] ?? null ) || $until < time() || $member < 1 ) {
                return $no;
            }

            $item = Better_Messages_Locked()->item( $row->item );

            if ( ! $item ) {
                return false === $item ? Better_Messages_Locked::unsure() : $no;
            }

            if ( ! hash_equals( $this->signature( $row, $item, $member, $until, $team ), $asked['s'] ) ) {
                return $no;
            }

            if ( $team ) {
                if ( ! user_can( $member, 'bm_can_administrate' ) ) {
                    return $no;
                }
            } else {
                $has = Better_Messages_Locked()->has( $item, $member );

                if ( is_wp_error( $has ) || ! Better_Messages_Locked::got( $has, $row->id ) ) {
                    return is_wp_error( $has ) ? $has : $no;
                }
            }

            $key  = $this->key_of( $row );
            $path = $this->path_of( $row );
            $size = null === $key || ! is_readable( $path ) ? null : WordPlus_SDK_Encryption_Files::plain_size( $path );

            if ( null === $size ) {
                return self::no( 'locked_file_gone', _x( 'This file can’t be read now.', 'Locked messages', 'bp-better-messages' ), 404 );
            }

            $part  = '' === (string) $range ? null : WordPlus_SDK_Encryption_Files::parse_range( $range, $size );
            $start = $part ? $part[0] : 0;
            $end   = $part ? $part[1] : max( 0, $size - 1 );
            $show  = in_array( $row->kind, array( 'photo', 'video', 'audio' ), true ) && 'image/svg+xml' !== $row->mime;
            $name  = (string) Better_Messages()->encryption->open_locked( $row->name, $row->seller );
            $heads = array(
                'Content-Type'            => $show ? $row->mime : 'application/octet-stream',
                'Content-Length'          => $size ? $end - $start + 1 : 0,
                'Content-Disposition'     => ( $show ? 'inline' : 'attachment' ) . "; filename*=UTF-8''" . rawurlencode( $name ),
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'X-Content-Type-Options'  => 'nosniff',
                'Cache-Control'           => 'no-store, private',
                'Referrer-Policy'         => 'no-referrer',
                'Accept-Ranges'           => 'bytes',
            );

            if ( $part ) {
                $heads['Content-Range'] = "bytes $start-$end/$size";
            }

            return array( 'status' => $part ? 206 : 200, 'headers' => $heads, 'read' => static function ( $write ) use ( $path, $key, $start, $end, $size ) {
                return $size ? WordPlus_SDK_Encryption_Files::stream( $path, $key, $start, $end, $write ) : true;
            } );
        }

        public function routes( callable $route, callable $member ) {
            $route( '/locked/files', 'POST', $member, function ( $request, $user ) {
                $thread = (int) $request->get_param( 'thread' );
                $asked  = (int) $request->get_param( 'request' );
                $can    = $asked ? Better_Messages_Locked_Requests()->delivering( $user, $asked ) : Better_Messages_Locked()->can_lock( $thread, $user );
                $files  = $request->get_file_params();
                $file   = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();

                if ( is_wp_error( $can ) ) {
                    return $can;
                }

                if ( empty( $file['error'] ) && ! is_uploaded_file( (string) ( $file['tmp_name'] ?? '' ) ) ) {
                    return self::no( 'locked_file_failed', _x( 'The file couldn’t be added. Try again, or pick a smaller one.', 'Locked messages', 'bp-better-messages' ), 400 );
                }

                return $this->add( $user, $thread, $file, $request->get_params() );
            } );
            $route( '/locked/files/(?P<file>\d+)', 'DELETE', $member, function ( $request, $user ) {
                $rows = $this->rows( 'id=%d AND seller=%d AND item=0', (int) $request['file'], $user );

                foreach ( (array) $rows as $row ) {
                    $this->delete( $row );
                }

                return array( 'done' => true );
            } );

            register_rest_route( 'better-messages/v1', '/locked/file/(?P<file>\d+)', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => array( $this, 'serve' ) ) );
        }

        public function serve( $request ) {
            $asked = array_intersect_key( $request->get_query_params(), array_flip( array( 'm', 'u', 't', 's' ) ) );
            $found = $this->found( (int) $request['file'], $asked, (string) $request->get_header( 'range' ) );

            if ( is_wp_error( $found ) ) {
                $response = rest_convert_error_to_response( $found );
                $response->header( 'Cache-Control', 'no-store, private' );

                return $response;
            }

            status_header( $found['status'] );

            foreach ( $found['headers'] as $name => $value ) {
                header( $name . ': ' . $value );
            }

            while ( ob_get_level() ) {
                ob_end_clean();
            }

            set_time_limit( 0 );
            $found['read']( static function ( $bytes ) {
                echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                flush();

                return ! connection_aborted();
            } );
            exit;
        }

        private function delete( $row ) {
            global $wpdb;

            $path = $this->path_of( $row );

            if ( is_file( $path ) ) {
                wp_delete_file( $path );
            }

            if ( ! is_file( $path ) ) {
                $wpdb->delete( self::table(), array( 'id' => $row->id ), array( '%d' ) );
            }

            $this->forget();
        }

        public function clear( $item ) {
            foreach ( (array) $this->all( $item ) as $row ) {
                $this->delete( $row );
            }
        }

        public function clean() {
            $rows = $this->rows( 'item=0 AND blog_id=%d AND created_at<%d ORDER BY id LIMIT 50', get_current_blog_id(), time() - self::UNSENT * DAY_IN_SECONDS );

            foreach ( (array) $rows as $row ) {
                $this->delete( $row );
            }

            return 50 === count( (array) $rows );
        }
    }

endif;
