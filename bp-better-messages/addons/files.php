<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Files' ) ):

    class Better_Messages_Files
    {

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Files();
            }

            return $instance;
        }

        public function __construct()
        {
            add_filter( 'bp_better_messages_pre_format_message', array( $this, 'nice_files' ), 90, 4 );
            add_action( 'better_messages_cleaner_job', array($this, 'remove_old_attachments') );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'files_message_meta'), 10, 4 );

            add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'attachments_script_vars' ), 10, 1 );

            if ( Better_Messages()->settings['attachmentsEnable'] === '1' ) {

                if ( Better_Messages()->settings['attachmentsUploadMethod'] === 'tus' ) {
                    add_filter( 'rest_pre_dispatch', array( $this, 'intercept_tus_requests' ), 10, 3 );
                    add_filter( 'rest_pre_serve_request', array( $this, 'add_tus_headers' ), 10, 4 );
                    add_action( 'better_messages_cleaner_job', array( $this, 'cleanup_stale_uploads' ) );
                }

                if ( Better_Messages()->settings['attachmentsProxy'] === '1' && ! Better_Messages()->network->is_active() ) {
                    add_filter( 'better_messages_attachment_url', array( $this, 'proxy_attachment_url' ), 10, 4 );
                }
            }

            if ( Better_Messages()->network->is_active() ) {
                add_filter( 'better_messages_attachment_url', array( $this, 'proxy_attachment_url_of_subsite' ), 10, 4 );
            }

            add_action( 'bp_better_chat_settings_updated', array($this, 'create_index_file') );
            add_action( 'bp_better_chat_settings_updated', array( $this, 'update_htaccess_protection' ) );

            add_action( 'wp_set_password', array( $this, 'on_password_set' ), 10, 3 );
            add_action( 'profile_update', array( $this, 'on_profile_update' ), 10, 2 );
            add_action( 'after_password_reset', array( $this, 'on_password_reset' ), 10, 1 );

            add_action( 'wp_ajax_bm_ffmpeg_wasm', array( __CLASS__, 'serve_ffmpeg_wasm' ) );
            add_action( 'wp_ajax_nopriv_bm_ffmpeg_wasm', array( __CLASS__, 'serve_ffmpeg_wasm' ) );
            add_action( 'wp_ajax_bm_libheif_wasm', array( __CLASS__, 'serve_libheif_wasm' ) );
            add_action( 'wp_ajax_nopriv_bm_libheif_wasm', array( __CLASS__, 'serve_libheif_wasm' ) );
        }

        private string $subfolder = '';
        private string $tus_version = '1.0.0';
        private array $password_seen_for = array();

        const SIGNING_KEY_META = 'bm_file_signing_key';

        const HTACCESS_CONTENT = "Options -Indexes\n";
        const INDEX_CONTENT = "<?php\n// Silence is golden.";


        public function prime_messages( array $message_ids ){
            $message_ids = array_values( array_unique( array_filter( array_map( 'intval', $message_ids ) ) ) );

            if ( empty( $message_ids ) ) {
                return;
            }

            update_meta_cache( 'bm_message', $message_ids );

            $attachment_ids = array();

            foreach ( $message_ids as $message_id ) {
                $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );

                if ( is_array( $attachments ) && Better_Messages()->network->has_files_here( $message_id ) ) {
                    foreach ( array_keys( $attachments ) as $attachment_id ) {
                        $attachment_ids[] = (int) $attachment_id;
                    }
                }
            }

            $this->prime_attachments( $attachment_ids );
        }

        private function is_proxied(): bool {
            return Better_Messages()->network->own_settings()['attachmentsProxy'] === '1';
        }

        public function prime_attachments( array $attachment_ids ){
            $attachment_ids = array_values( array_unique( array_filter( array_map( 'intval', $attachment_ids ) ) ) );

            if ( empty( $attachment_ids ) ) {
                return;
            }

            _prime_post_caches( $attachment_ids, false, true );

            if ( Better_Messages()->storage && Better_Messages()->storage->has_locations() ) {
                Better_Messages()->storage->prime( $attachment_ids );
            }
        }

        public function files_message_meta( $meta, $message_id, $thread_id, $content ){
            if( $content === '<!-- BM-DELETED-MESSAGE -->' ){
                return $meta;
            }

            $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );

            $files = [];

            if( is_array( $attachments) && count( $attachments ) > 0 ){
                foreach ( $attachments as $attachment_id => $url ) {
                    $attachment = get_post( $attachment_id );
                    if( ! $attachment ) continue;

                    $url = apply_filters('better_messages_attachment_url', $url, $attachment_id, $message_id, $thread_id );

                    $mime_type = $attachment->post_mime_type;
                    $e2e_mime = get_post_meta( $attachment_id, 'bm-e2e-original-mime', true );
                    if ( ! empty( $e2e_mime ) ) {
                        $mime_type = $e2e_mime;
                    } else if ( $mime_type === 'application/octet-stream' || empty( $mime_type ) ) {
                        $original_url = wp_get_attachment_url( $attachment_id );
                        $fallback_name = wp_basename( $original_url );
                        $fallback_mime = wp_check_filetype( $fallback_name, wp_get_mime_types() );
                        if ( ! empty( $fallback_mime['type'] ) ) {
                            $mime_type = $fallback_mime['type'];
                        }
                    }

                    $thumb_url = wp_get_attachment_image_url($attachment->ID, array(200, 200));
                    $local_path = get_attached_file( $attachment_id );
                    $file_exists_locally = $local_path && file_exists( $local_path );
                    $in_storage = Better_Messages()->storage && Better_Messages()->storage->is_cloud_bound( $attachment_id );

                    if ( ! empty( $e2e_mime ) ) {
                        $thumb_url = $url;
                    } else if ( $in_storage ) {
                        $thumb_url = $url;
                    } else if ( $file_exists_locally && $this->is_proxied() ) {
                        $thumb_url = $this->get_proxy_url( $attachment->ID );
                    }

                    $file = [
                        'id'       => $attachment->ID,
                        'thumb'    => $thumb_url,
                        'url'      => $url,
                        'mimeType' => $mime_type
                    ];

                    $size = $file_exists_locally ? filesize( $local_path ) : 0;
                    if ( $in_storage ) {
                        $size = Better_Messages()->storage->get_file_size( $attachment_id );
                    }
                    $original_url = wp_get_attachment_url( $attachment_id );
                    $ext = pathinfo( $original_url, PATHINFO_EXTENSION );
                    $name = get_post_meta($attachment_id, 'bp-better-messages-original-name', true);
                    if( empty($name) ) $name = wp_basename( $original_url );

                    $file['name']  = $name;
                    $file['size'] = $size;
                    $file['ext']  = $ext;

                    if ( strpos( (string) $mime_type, 'audio/' ) === 0 ) {
                        $attachment_meta = wp_get_attachment_metadata( $attachment_id );
                        if ( is_array( $attachment_meta ) && ! empty( $attachment_meta['length'] ) && is_numeric( $attachment_meta['length'] ) ) {
                            $file['duration'] = (float) $attachment_meta['length'];
                        }
                    }

                    $files[] = $file;
                }
            }

            if( count( $files ) > 0 ){
                $meta['files'] = $files;
            }

            return $meta;
        }

        public function attachments_script_vars( $vars ){
            $vars['attachmentsBrowserEnable'] = Better_Messages()->settings['attachmentsBrowserEnable'] === '1';
            $vars['attachmentsReplyThumbnail'] = Better_Messages()->settings['attachmentsReplyThumbnail'] === '1' ? '1' : '0';

            $attachments_enabled = Better_Messages()->settings['attachmentsEnable'] === '1';
            $has_voice_messages  = Better_Messages()->functions->voice_messages_addon_usable();

            if ( $attachments_enabled || $has_voice_messages ) {
                $vars['attachments'] = [
                    'maxSize'        => intval(Better_Messages()->settings['attachmentsMaxSize']),
                    'maxSizes'       => array_map( 'intval', $this->max_sizes() ),
                    'maxItems'       => intval(Better_Messages()->settings['attachmentsMaxNumber']),
                    'formats'        => array_map(function ($str) { return ".$str"; }, Better_Messages()->settings['attachmentsFormats']),
                    'allowPhoto'     => (int) ( Better_Messages()->settings['attachmentsAllowPhoto'] == '1' ? '1' : '0' ),
                    'tusEndpoint'    => esc_url_raw( get_rest_url( null, '/better-messages/v1/tus/' ) ),
                    'uploadMethod'   => Better_Messages()->settings['attachmentsUploadMethod'],
                    'randomizeFilenames'   => Better_Messages()->settings['attachmentsRandomizeFilenames'] === '1',
                    'voiceOnly'      => ! $attachments_enabled && $has_voice_messages,
                ];
            }

            $vars['transcodingImageFormat']  = Better_Messages()->settings['transcodingImageFormat'];
            $vars['transcodingImageQuality'] = intval( Better_Messages()->settings['transcodingImageQuality'] );
            $vars['transcodingImageMaxResolution'] = intval( Better_Messages()->settings['transcodingImageMaxResolution'] );
            $vars['transcodingStripMetadata'] = Better_Messages()->settings['transcodingStripMetadata'];
            $vars['transcodingVideoFormat']  = Better_Messages()->settings['transcodingVideoFormat'];

            $ffmpeg_url = self::get_ffmpeg_wasm_url();
            if ( $ffmpeg_url ) {
                $vars['transcodingFFmpegUrl'] = $ffmpeg_url;
            }

            $vars['transcodingLibheifUrl'] = self::get_libheif_wasm_url();

            return $vars;
        }

        public function rest_api_init(){
            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/attachments', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_thread_attachments' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                    'page' => array(
                        'default' => 1,
                        'validate_callback' => function ($param) {
                            return is_numeric($param) && intval($param) >= 1;
                        },
                        'sanitize_callback' => 'absint',
                    ),
                    'per_page' => array(
                        'default' => 20,
                        'validate_callback' => function ($param) {
                            return is_numeric($param) && intval($param) >= 1 && intval($param) <= 100;
                        },
                        'sanitize_callback' => 'absint',
                    ),
                    'type' => array(
                        'default' => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            ));

            register_rest_route( 'better-messages/v1/admin', '/testProxyMethod', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'test_proxy_method' ),
                'permission_callback' => function() {
                    return current_user_can( 'manage_options' );
                },
            ) );

            register_rest_route( 'better-messages/v1/admin', '/downloadFFmpeg', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_download_ffmpeg' ),
                'permission_callback' => function() {
                    return current_user_can( 'manage_options' );
                },
            ) );

            register_rest_route( 'better-messages/v1/admin', '/removeFFmpeg', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_remove_ffmpeg' ),
                'permission_callback' => function() {
                    return current_user_can( 'manage_options' );
                },
            ) );

            $proxy_route = $this->uploads_available() && Better_Messages()->settings['attachmentsProxy'] === '1';

            if ( $proxy_route || ( Better_Messages()->storage && Better_Messages()->storage->resolver_needed() ) || Better_Messages()->encryption->ever_used() ) {
                register_rest_route( 'better-messages/v1', '/file/(?P<id>\d+)', array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'serve_proxy_file' ),
                    'permission_callback' => '__return_true',
                    'args'                => array(
                        'id' => array(
                            'validate_callback' => function ( $param ) {
                                return is_numeric( $param );
                            },
                        ),
                    ),
                ) );
            }

            if ( ! $this->uploads_available() ) {
                return;
            }

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/upload', array(
                'methods' => 'POST',
                'callback' => array( $this, 'handle_upload' ),
                'permission_callback' => array( $this, 'user_can_upload_callback' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            if ( Better_Messages()->settings['attachmentsUploadMethod'] === 'tus' ) {
                register_rest_route( 'better-messages/v1', '/tus/(?P<thread_id>\d+)', array(
                    array(
                        'methods'             => 'POST',
                        'callback'            => array( $this, 'handle_tus_creation' ),
                        'permission_callback' => array( $this, 'check_tus_upload_permission' ),
                        'args' => array(
                            'thread_id' => array(
                                'validate_callback' => function ( $param ) {
                                    return is_numeric( $param );
                                }
                            ),
                        ),
                    ),
                ));

                register_rest_route( 'better-messages/v1', '/tus(?:/(?P<thread_id>\d+))?(?:/(?P<upload_id>[a-f0-9-]+))?', array(
                    array(
                        'methods'             => 'OPTIONS',
                        'callback'            => array( $this, 'handle_tus_options' ),
                        'permission_callback' => '__return_true',
                    ),
                ));

                register_rest_route( 'better-messages/v1', '/tus/(?P<thread_id>\d+)/(?P<upload_id>[a-f0-9-]+)', array(
                    array(
                        'methods'             => 'DELETE',
                        'callback'            => array( $this, 'handle_tus_delete_upload' ),
                        'permission_callback' => array( $this, 'check_tus_upload_permission' ),
                    ),
                ));
            }

        }

        public function get_thread_attachments( WP_REST_Request $request ) {
            global $wpdb;

            $thread_id   = intval( $request->get_param( 'id' ) );
            $page        = intval( $request->get_param( 'page' ) );
            $per_page    = intval( $request->get_param( 'per_page' ) );
            $type        = $request->get_param( 'type' );
            $offset      = ( $page - 1 ) * $per_page;

            $active_type = '';
            $counts_data = null;

            $user_id = Better_Messages()->functions->get_current_user_id();

            if ( ! Better_Messages()->functions->can_read_chat_messages( $thread_id, $user_id ) || Better_Messages()->hooks->is_view_restricted( $user_id ) ) {
                $empty = array(
                    'files'   => array(),
                    'hasMore' => false,
                    'page'    => $page,
                );

                if ( $page === 1 && empty( $type ) ) {
                    $empty['counts']     = array( 'photos' => 0, 'videos' => 0, 'audio' => 0, 'files' => 0 );
                    $empty['activeType'] = '';
                }

                return $empty;
            }

            $thread_files = $this->get_thread_files( $thread_id );
            $closed       = Better_Messages_Points_Reading::closed( array_column( $thread_files, 'message_id' ), array( $user_id ) );

            if ( ! empty( $closed ) ) {
                $thread_files = array_values( array_filter( $thread_files, function ( $thread_file ) use ( $closed ) {
                    return empty( $closed[ (int) $thread_file['message_id'] ] );
                } ) );
            }

            if ( $page === 1 && empty( $type ) ) {
                $counts_data = array( 'photos' => 0, 'videos' => 0, 'audio' => 0, 'files' => 0 );

                foreach ( $thread_files as $thread_file ) {
                    $counts_data[ $thread_file['type'] ]++;
                }

                foreach ( array( 'photos', 'videos', 'audio', 'files' ) as $t ) {
                    if ( $counts_data[ $t ] > 0 ) {
                        $active_type = $t;
                        $type = $t;
                        break;
                    }
                }
            }

            if ( in_array( $type, array( 'photos', 'videos', 'audio', 'files' ), true ) ) {
                $thread_files = array_values( array_filter( $thread_files, function ( $thread_file ) use ( $type ) {
                    return $thread_file['type'] === $type;
                } ) );
            }

            $files    = array();
            $selected = array_slice( $thread_files, $offset, $per_page + 1 );
            $has_more = count( $selected ) > $per_page;

            if ( $has_more ) {
                array_pop( $selected );
            }

            foreach ( $this->by_site( $selected ) as $site => $of_site ) {
                Better_Messages()->network->run( $site, function () use ( $of_site, $thread_id, &$files ) {
                    $this->prime_attachments( array_column( $of_site, 'id' ) );

                    foreach ( $of_site as $place => $thread_file ) {
                        $file = $this->describe_thread_file( $thread_file, $thread_id );

                        if ( $file ) {
                            $files[ $place ] = $file;
                        }
                    }
                } );
            }

            ksort( $files );

            $files = array_values( $files );

            $result = array(
                'files'   => $files,
                'hasMore' => $has_more,
                'page'    => $page,
            );

            if ( $counts_data !== null ) {
                $result['counts']     = $counts_data;
                $result['activeType'] = $active_type;
            }

            return $result;
        }

        private function by_site( array $files ): array {
            $sites = array();

            foreach ( $files as $place => $file ) {
                $sites[ $file['site'] ][ $place ] = $file;
            }

            return $sites;
        }

        private function describe_thread_file( array $thread_file, int $thread_id ): ?array {
            $attachment_id = $thread_file['id'];
            $attachment    = get_post( $attachment_id );
            if ( ! $attachment ) return null;

            $url = wp_get_attachment_url( $attachment_id );
            $url = apply_filters( 'better_messages_attachment_url', $url, $attachment_id, $thread_file['message_id'], $thread_id );

            $thumb_url   = wp_get_attachment_image_url( (int) $attachment_id, array( 200, 200 ) );
            $local_path  = get_attached_file( $attachment_id );
            $file_exists_locally = $local_path && file_exists( $local_path );
            $in_storage  = Better_Messages()->storage && Better_Messages()->storage->is_cloud_bound( $attachment_id );

            if ( $in_storage ) {
                $thumb_url = $url;
            } else if ( $file_exists_locally && $this->is_proxied() ) {
                $url       = $this->get_proxy_url( (int) $attachment_id );
                $thumb_url = $this->get_proxy_url( (int) $attachment_id );
            }

            $size         = $file_exists_locally ? filesize( $local_path ) : 0;
            if ( $in_storage ) {
                $size = Better_Messages()->storage->get_file_size( $attachment_id );
            }
            $original_url = wp_get_attachment_url( $attachment_id );
            $ext          = pathinfo( $original_url, PATHINFO_EXTENSION );
            $name         = get_post_meta( $attachment_id, 'bp-better-messages-original-name', true );
            if ( empty( $name ) ) $name = wp_basename( $original_url );

            $file = array(
                'id'        => (int) $attachment_id,
                'url'       => $url,
                'thumb'     => $thumb_url,
                'mimeType'  => $attachment->post_mime_type,
                'name'      => $name,
                'size'      => $size,
                'ext'       => $ext,
                'date'      => $attachment->post_date,
                'messageId' => $thread_file['message_id'],
            );

            $link = $in_storage ? Better_Messages()->storage->file_link( (int) $attachment_id ) : null;
            if ( $link ) {
                $file['link'] = $link;
            }

            if ( Better_Messages()->encryption->files()->is_encrypted( $attachment_id ) ) {
                $file = Better_Messages()->encryption->files()->describe( $file, (int) $attachment_id );
            }

            return Better_Messages()->network->name_site_of_file( $file );
        }

        public function get_thread_files( int $thread_id ): array {
            global $wpdb;

            $messages_table = bm_get_table( 'messages' );
            $meta_table     = bm_get_table( 'meta' );

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT m.id, mm.meta_value
                 FROM `{$messages_table}` m
                 INNER JOIN `{$meta_table}` mm
                     ON mm.bm_message_id = m.id
                     AND mm.meta_key = 'attachments'
                 WHERE m.thread_id = %d
                 AND m.is_pending = 0
                 AND NOT EXISTS (
                     SELECT 1 FROM `{$meta_table}` vm
                     WHERE vm.bm_message_id = m.id
                     AND vm.meta_key IN ('bpbm_voice_messages', 'bpbm_video_messages')
                 )
                 ORDER BY m.created_at DESC, m.id DESC",
                $thread_id
            ) );

            $sent       = array();
            $on_network = Better_Messages()->network->is_active();

            if ( $on_network ) {
                foreach ( array_chunk( array_column( $rows, 'id' ), 500 ) as $chunk ) {
                    update_meta_cache( 'bm_message', $chunk );
                }
            }

            foreach ( $rows as $row ) {
                $attachments = maybe_unserialize( $row->meta_value );

                if ( ! is_array( $attachments ) ) continue;

                $site = $on_network ? Better_Messages()->network->files_site( $row->id ) : 0;

                if ( $on_network && $site === 0 ) continue;

                foreach ( array_keys( $attachments ) as $attachment_id ) {
                    $attachment_id = (int) $attachment_id;

                    if ( $attachment_id > 0 && ! isset( $sent[ $site . ':' . $attachment_id ] ) ) {
                        $sent[ $site . ':' . $attachment_id ] = array( 'id' => $attachment_id, 'message_id' => (int) $row->id, 'site' => $site );
                    }
                }
            }

            if ( empty( $sent ) ) {
                return array();
            }

            $sent  = array_values( $sent );
            $files = array();

            foreach ( $this->by_site( $sent ) as $site => $of_site ) {
                $mimes = Better_Messages()->network->run( $site, function () use ( $of_site ) {
                    return $this->mimes_of_files( array_column( $of_site, 'id' ) );
                } );

                foreach ( $of_site as $place => $file ) {
                    if ( ! isset( $mimes[ $file['id'] ] ) ) continue;

                    $mime = (string) $mimes[ $file['id'] ]->post_mime_type;

                    if ( strpos( $mime, 'image/' ) === 0 ) {
                        $type = 'photos';
                    } else if ( strpos( $mime, 'video/' ) === 0 ) {
                        $type = 'videos';
                    } else if ( strpos( $mime, 'audio/' ) === 0 ) {
                        $type = 'audio';
                    } else {
                        $type = 'files';
                    }

                    $files[ $place ] = $file + array( 'type' => $type );
                }
            }

            ksort( $files );

            return array_values( $files );
        }

        private function mimes_of_files( array $ids ): array {
            global $wpdb;

            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

            return (array) $wpdb->get_results( $wpdb->prepare(
                "SELECT p.ID, p.post_mime_type
                 FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} pm_attach
                     ON p.ID = pm_attach.post_id
                     AND pm_attach.meta_key = 'bp-better-messages-attachment'
                     AND pm_attach.meta_value = '1'
                 WHERE p.ID IN ({$placeholders})
                 AND p.post_type = 'attachment'
                 AND p.post_status IN ('inherit','private')",
                $ids
            ), OBJECT_K );
        }

        public function remove_old_attachments(){
            global $wpdb;

            $sql = $wpdb->prepare( "SELECT `posts`.ID
            FROM {$wpdb->posts} `posts`
            INNER JOIN {$wpdb->postmeta} `meta`
                ON ( `posts`.ID = `meta`.post_id )
            WHERE  `meta`.meta_key = 'better-messages-waiting-for-message'
            AND `meta`.meta_value <= %d
            AND `posts`.`post_type` = 'attachment'
            LIMIT 0, 50", strtotime("-2 hours") );

            $expired_attachments = $wpdb->get_col( $sql );
            if( count( $expired_attachments ) > 0 ){
                foreach ( $expired_attachments as $attachment_id ){
                    $file_path = get_attached_file( $attachment_id );
                    wp_delete_attachment($attachment_id, true);
                    if ( $file_path ) {
                        $this->cleanup_empty_directories( $file_path );
                    }
                }
            }

            $delete_after_days = (int) Better_Messages()->settings['attachmentsRetention'];
            if( $delete_after_days < 1 ) {
                return;
            }

            $delete_after = $delete_after_days * 24 * 60 * 60;
            $delete_after_time = time() - $delete_after;

            $sql = $wpdb->prepare("SELECT {$wpdb->posts}.ID
            FROM {$wpdb->posts}
            INNER JOIN {$wpdb->postmeta}
            ON ( {$wpdb->posts}.ID = {$wpdb->postmeta}.post_id )
            INNER JOIN {$wpdb->postmeta} AS mt1
            ON ( {$wpdb->posts}.ID = mt1.post_id )
            LEFT JOIN {$wpdb->postmeta} AS mt_fwd
            ON ( {$wpdb->posts}.ID = mt_fwd.post_id AND mt_fwd.meta_key = 'bp-better-messages-last-forwarded' )
            LEFT JOIN {$wpdb->postmeta} AS mt_sched
            ON ( {$wpdb->posts}.ID = mt_sched.post_id AND mt_sched.meta_key = 'better-messages-scheduled' )
            WHERE mt_sched.meta_id IS NULL
            AND ( ( {$wpdb->postmeta}.meta_key = 'bp-better-messages-attachment'
            AND {$wpdb->postmeta}.meta_value = '1' )
            AND ( mt1.meta_key = 'bp-better-messages-upload-time'
            AND mt1.meta_value < %d ) )
            AND ( mt_fwd.meta_value IS NULL OR mt_fwd.meta_value < %d )
            AND {$wpdb->posts}.post_type = 'attachment'
            AND (({$wpdb->posts}.post_status IN ('inherit','private')))
            GROUP BY {$wpdb->posts}.ID
            ORDER BY {$wpdb->posts}.post_date DESC
            LIMIT 0, 50", $delete_after_time, $delete_after_time);

            $old_attachments = $wpdb->get_col( $sql );

            foreach($old_attachments as $attachment){
                $this->remove_attachment($attachment, true);
            }
        }

        public function remove_attachment($attachment_id, $expired = false){
            global $wpdb;
            $message_id = get_post_meta($attachment_id, 'bp-better-messages-message-id', true);
            if( ! $message_id ) return false;

            $table = bm_get_table('messages');
            $message_attachments = Better_Messages()->functions->get_message_meta($message_id, 'attachments', true);

            $message_refs = get_post_meta( $attachment_id, 'bp-better-messages-message-id' );
            if( count( $message_refs ) > 1 ) {
                delete_post_meta( $attachment_id, 'bp-better-messages-message-id', $message_id );
            } else {
                $file_path = get_attached_file( $attachment_id );
                wp_delete_attachment($attachment_id, true);
                if ( $file_path ) {
                    $this->cleanup_empty_directories( $file_path );
                }
            }

            if( isset( $message_attachments[$attachment_id] ) ) {
                $message = $wpdb->get_row( $wpdb->prepare("SELECT * FROM `{$table}` WHERE `id` = %d", $message_id) );

                if( ! $message ){
                    Better_Messages()->functions->delete_all_message_meta($message_id);
                    return true;
                }

                $opened = Better_Messages()->encryption->open_or_null( $message->message, $message->thread_id );

                if( null === $opened ){
                    unset($message_attachments[$attachment_id]);
                    Better_Messages()->functions->update_message_meta($message_id, 'attachments', $message_attachments);
                    return true;
                }

                $content = str_replace( $message_attachments[$attachment_id], '', $opened );
                $other_files = count( $message_attachments ) > 1;

                if( empty( trim( $content ) ) || ( ! $other_files && trim( str_replace( '<!-- BM-ONLY-FILES -->', '', $content ) ) === '' ) ){
                    do_action( 'better_messages_points_message_removing', $message_id );

                    Better_Messages()->functions->delete_all_message_meta($message_id);
                    $wpdb->delete($table, array('id' => $message_id));

                    if( $expired ){
                        Better_Messages()->functions->note_emptied_thread( (int) $message->thread_id, $message->created_at );
                    } else {
                        Better_Messages()->functions->forget_emptied_thread( $message->thread_id );
                    }
                } else {
                    unset($message_attachments[$attachment_id]);
                    Better_Messages()->functions->update_message_meta($message_id, 'attachments', $message_attachments);
                    $wpdb->update($table, array('message' => Better_Messages()->encryption->seal_message( $content, $message->thread_id )), array('id' => $message_id));
                }
            }

            return true;

        }

        public function nice_files( $message, $message_id, $context, $user_id )
        {
            if( $context === 'email' || $context === 'mobile_app' ) {
                if( class_exists('Better_Messages_Voice_Messages') ){
                    $is_voice_message = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages', true );

                    if ( ! empty( $is_voice_message ) ) {
                        return __('Voice Message', 'bp-better-messages');
                    }
                }
            }

            $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );

            $desc = false;
            if( is_array($attachments) ) {
                if (count($attachments) > 0) {
                    $desc = '';

                    if( $context !== 'mobile_app' ){
                        $desc .= "<i class=\"fas fa-file\"></i> ";
                    } else {
                        $desc .= "\n";
                        $message = str_replace("<!-- BM-ONLY-FILES -->", "", $message);
                    }

                    $desc .= count($attachments) . " " . __('attachments', 'bp-better-messages');
                }
            }

            if ( $context !== 'stack' ) {
                if( $desc !== false ){
                    foreach ( $attachments as $attachment ){
                        $message = str_replace($attachment, '', $message);
                    }

                    if( ! empty( trim($message) ) ){
                        $message .= "";
                    }

                    $message .= $desc;
                }

                return $message;
            }

            if ( !empty( $attachments ) ) {
                foreach ( $attachments as $attachment_id => $url ) {
                    $message = str_replace( array( $url . "\n", "" . $url, $url ), '', $message );
                }

            }

            return $message;
        }

        public function get_archive_extensions(){
            return array(
                "7z",
                "a",
                "apk",
                "ar",
                "cab",
                "cpio",
                "deb",
                "dmg",
                "egg",
                "epub",
                "iso",
                "jar",
                "mar",
                "pea",
                "rar",
                "s7z",
                "shar",
                "tar",
                "tbz2",
                "tgz",
                "tlz",
                "war",
                "whl",
                "xpi",
                "zip",
                "zipx"
            );
        }

        public function get_text_extensions(){
            return array(
                "txt", "rtf"
            );
        }

        public function random_string($length) {
            $key = '';
            $keys = array_merge(range(0, 9), range('a', 'z'));

            for ($i = 0; $i < $length; $i++) {
                $key .= $keys[array_rand($keys)];
            }

            return $key;
        }

        public function handle_delete()
        {
            $user_id       = (int) Better_Messages()->functions->get_current_user_id();
            $attachment_id = intval( $_POST[ 'file_id' ] );
            $thread_id     = intval( $_POST[ 'thread_id' ] );
            $attachment    = get_post( $attachment_id );

            $has_access = Better_Messages()->functions->check_access( $thread_id, $user_id );

            if( $thread_id === 0 ){
                $has_access = true;
            }
            if ( ( ! $has_access && ! current_user_can('manage_options') ) ||
                ! wp_verify_nonce( $_POST[ 'nonce' ], 'file-delete-' . $thread_id ) ||
                ( (int) $attachment->post_author !== $user_id ) || ! $attachment
            ) {
                wp_send_json( false );
                exit;
            }

            if ( (int) get_post_meta( $attachment->ID, 'bp-better-messages-thread-id', true ) !== $thread_id ) {
                wp_send_json( false );
                exit;
            }

            $file_path = get_attached_file( $attachment->ID );
            $result = wp_delete_attachment( $attachment->ID, true );
            if ( $result ) {
                if ( $file_path ) {
                    $this->cleanup_empty_directories( $file_path );
                }
                wp_send_json( true );
            } else {
                wp_send_json( false );
            }

            exit;
        }

        public function create_index_file()
        {
            $upload_dir = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $base_path = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name;

            if ( ! is_dir( $base_path ) ) {
                wp_mkdir_p( $base_path );
            }

            $this->protect_root_directory( $base_path );
        }

        public function protect_root_directory( string $dir_path ): void {
            $dir_path = trailingslashit( $dir_path );

            $htaccess_content = self::HTACCESS_CONTENT;
            if ( Better_Messages()->settings['attachmentsProxy'] === '1' ) {
                $htaccess_content = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
            }

            @file_put_contents( $dir_path . '.htaccess', $htaccess_content );

            if ( ! file_exists( $dir_path . 'index.php' ) ) {
                @file_put_contents( $dir_path . 'index.php', self::INDEX_CONTENT );
            }
        }

        public function protect_upload_hierarchy(): void {
            $upload_dir = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $base_path = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name;

            $this->protect_root_directory( $base_path );

            if ( $this->subfolder !== '' ) {
                $parts = array_filter( explode( '/', $this->subfolder ) );
                $current = $base_path;
                foreach ( $parts as $part ) {
                    $current = trailingslashit( $current ) . $part;
                    if ( is_dir( $current ) ) {
                        $dir = trailingslashit( $current );
                        if ( ! file_exists( $dir . '.htaccess' ) ) {
                            @file_put_contents( $dir . '.htaccess', self::HTACCESS_CONTENT );
                        }
                        if ( ! file_exists( $dir . 'index.php' ) ) {
                            @file_put_contents( $dir . 'index.php', self::INDEX_CONTENT );
                        }
                    }
                }
            }
        }

        public function cleanup_empty_directories( string $file_path ): void {
            $upload_dir = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $stop_at = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name;

            $dir = dirname( $file_path );

            while ( $dir !== $stop_at && strlen( $dir ) > strlen( $stop_at ) ) {
                if ( ! is_dir( $dir ) ) {
                    break;
                }

                $entries = @scandir( $dir );
                if ( $entries === false ) {
                    break;
                }

                $real_entries = array_filter( $entries, function( $entry ) {
                    return ! in_array( $entry, [ '.', '..', '.htaccess', 'index.php' ], true );
                });

                if ( count( $real_entries ) > 0 ) {
                    break;
                }

                @unlink( trailingslashit( $dir ) . '.htaccess' );
                @unlink( trailingslashit( $dir ) . 'index.php' );

                if ( ! @rmdir( $dir ) ) {
                    break;
                }

                $dir = dirname( $dir );
            }
        }

        public function relocate_attachment_to_thread( int $attachment_id, int $thread_id ): bool {
            if ( Better_Messages()->storage && Better_Messages()->storage->is_cloud_bound( $attachment_id ) ) {
                return false;
            }

            $old_path = get_attached_file( $attachment_id );
            if ( ! $old_path || ! file_exists( $old_path ) ) {
                return false;
            }

            $old_url = wp_get_attachment_url( $attachment_id );

            $upload_dir    = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $base_path     = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name;

            $base_path_slash = trailingslashit( $base_path );
            if ( strpos( $old_path, $base_path_slash ) !== 0 ) {
                return false;
            }
            $relative = substr( $old_path, strlen( $base_path_slash ) );

            if ( ! preg_match( '#^(\d{4}/\d{2})/0/(.+)$#', $relative, $matches ) ) {
                return false;
            }

            $date_part = $matches[1];
            $after_zero = $matches[2];

            $new_relative = $date_part . '/' . $thread_id . '/' . $after_zero;
            $new_path = $base_path_slash . $new_relative;
            $new_dir = dirname( $new_path );

            if ( ! wp_mkdir_p( $new_dir ) ) {
                return false;
            }

            if ( ! @rename( $old_path, $new_path ) ) {
                if ( ! @copy( $old_path, $new_path ) || ! @unlink( $old_path ) ) {
                    @unlink( $new_path );
                    return false;
                }
            }

            update_attached_file( $attachment_id, $new_path );

            if ( $old_url ) {
                $old_url_relative = $date_part . '/0/' . $after_zero;
                $new_url_relative = $date_part . '/' . $thread_id . '/' . $after_zero;

                $new_url = str_replace( $old_url_relative, $new_url_relative, $old_url );
                if ( $new_url !== $old_url ) {
                    wp_update_post( array(
                        'ID'   => $attachment_id,
                        'guid' => $new_url,
                    ) );
                }
            }

            clean_post_cache( $attachment_id );

            $this->set_subfolder( '/' . $new_relative );
            $this->protect_upload_hierarchy();
            $this->reset_subfolder();

            $this->cleanup_empty_directories( $old_path );

            return true;
        }

        public function set_subfolder( string $subfolder ): void {
            $this->subfolder = $subfolder;
        }

        public function reset_subfolder(): void {
            $this->subfolder = '';
        }

        public function upload_dir($dir){
            $dirName = apply_filters('bp_better_messages_upload_dir_name', 'bp-better-messages');

            if( $this->subfolder !== '' ){
                $dirName .= $this->subfolder;
            }

            return array(
                'path'   => $dir['basedir'] . '/' . $dirName,
                'url'    => $dir['baseurl'] . '/' . $dirName,
                'subdir' => '/' . $dirName
            ) + $dir;
        }

        public function upload_mimes($mimes, $user){
            $allowedExtensions = Better_Messages()->settings['attachmentsFormats'];

            if ( Better_Messages()->settings['transcodingImageFormat'] !== 'original' ) {
                foreach ( array( 'jpg', 'jpeg', 'webp', 'avif' ) as $fmt ) {
                    if ( ! in_array( $fmt, $allowedExtensions ) ) {
                        $allowedExtensions[] = $fmt;
                    }
                }
            }
            if ( Better_Messages()->settings['transcodingVideoFormat'] !== 'original' ) {
                if ( ! in_array( 'mp4', $allowedExtensions ) ) {
                    $allowedExtensions[] = 'mp4';
                }
            }

            $allowed = array();

            foreach( wp_get_mime_types() as $extensions => $mime_type ){
                $key = array();

                foreach(explode('|', $extensions) as $ext){
                    if( in_array($ext, $allowedExtensions) ) $key[] = $ext;
                }

                if( ! empty($key) ){
                    $key = implode('|', $key);
                    $allowed[$key] = $mime_type;
                }
            }

            return $allowed;
        }

        public function save_file( $file, $message_id, $user_id )
        {
            $message = Better_Messages()->functions->get_message( $message_id );

            if( ! $message ){
                return new WP_Error( 'better_messages_error_message', 'Message does not exist' );
            }

            $thread_id = $message->thread_id;

            $this->subfolder = '/' . date('Y') . '/' . date('m') . '/' . $thread_id . '/' . wp_generate_uuid4();

            add_filter( 'upload_dir', array( $this, 'upload_dir' ) );
            add_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10, 2 );

            try {
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';

                $name = wp_basename($file['name']);

                $file['name'] = $this->limit_filename_bytes( sanitize_file_name( $name ) );

                add_filter('intermediate_image_sizes', '__return_empty_array');
                add_filter('big_image_size_threshold', '__return_false');
                $attachment_id = $this->media_handle( $file );
                remove_filter('big_image_size_threshold', '__return_false');
                remove_filter('intermediate_image_sizes', '__return_empty_array');

                if ( is_wp_error($attachment_id) ) {
                    return $attachment_id;
                }

                add_post_meta($attachment_id, 'bp-better-messages-message-id', $message_id, true);
                add_post_meta($attachment_id, 'bp-better-messages-attachment', true, true);
                add_post_meta($attachment_id, 'bp-better-messages-thread-id', $thread_id, true);
                add_post_meta($attachment_id, 'bp-better-messages-uploader-user-id', $user_id, true);
                add_post_meta($attachment_id, 'bp-better-messages-upload-time', time(), true);
                add_post_meta($attachment_id, 'bp-better-messages-original-name', $name, true);

                do_action( 'better_messages_attachment_created', $attachment_id, 'save_file' );

                if ( Better_Messages()->storage ) {
                    Better_Messages()->storage->attachment_linked( $attachment_id, (int) $message_id );
                }

                return $attachment_id;
            } finally {
                remove_filter( 'upload_dir', array( $this, 'upload_dir' ) );
                remove_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10 );

                $this->protect_upload_hierarchy();
                $this->subfolder = '';
            }
        }

        public function size_group( $file_name, $is_e2e = false, $original_mime = '' )
        {
            $mime = $is_e2e ? sanitize_mime_type( (string) $original_mime ) : (string) wp_check_filetype( $file_name )['type'];

            return Better_Messages_Storage::file_group( 'file', $mime );
        }

        public function max_sizes()
        {
            $settings = Better_Messages()->settings;
            $general  = (float) $settings['attachmentsMaxSize'];
            $sizes    = array();

            foreach ( array( 'images' => 'attachmentsMaxSizeImages', 'videos' => 'attachmentsMaxSizeVideos', 'audio' => 'attachmentsMaxSizeAudio', 'other' => 'attachmentsMaxSizeOther' ) as $type => $key ) {
                $value          = isset( $settings[ $key ] ) ? (int) $settings[ $key ] : 0;
                $sizes[ $type ] = $value > 0 ? $value : $general;
            }

            return $sizes;
        }

        public function max_upload_mb( $group, $thread_id, $user_id )
        {
            $types = array( 'images' => 'images', 'videos' => 'videos', 'video_messages' => 'videos', 'audio' => 'audio', 'voice_messages' => 'audio' );
            $sizes = $this->max_sizes();
            $type  = isset( $types[ $group ] ) ? $types[ $group ] : 'other';

            return apply_filters( 'bp_better_messages_attachment_max_size', $sizes[ $type ], $thread_id, $user_id, $group );
        }

        public function media_handle( $file, $mark_waiting = false, array $overrides = array( 'test_form' => false ) )
        {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';

            $mark = function ( $attachment_id ) {
                add_post_meta( $attachment_id, 'better-messages-waiting-for-message', time(), true );
            };

            if ( $mark_waiting ) {
                add_action( 'add_attachment', $mark );
            }

            $limit     = (string) ini_get( 'memory_limit' );
            $unbounded = wp_convert_hr_to_bytes( $limit ) <= 0;
            $bounded   = false;

            if ( $unbounded ) {
                $bound = apply_filters( 'better_messages_upload_memory_limit', '2048M' );

                if ( ! empty( $bound ) && wp_convert_hr_to_bytes( (string) $bound ) > memory_get_usage( true ) && false !== ini_set( 'memory_limit', (string) $bound ) ) {
                    $bounded = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) > 0;
                }
            }

            try {
                if ( $unbounded && ! $bounded && $this->is_media_upload( $file ) ) {
                    return $this->insert_without_media_metadata( $file, $overrides );
                }

                if ( is_array( $file ) ) {
                    return media_handle_sideload( $file, 0, null, array( 'post_status' => 'private' ) );
                }

                return media_handle_upload( $file, 0, array( 'post_status' => 'private' ), $overrides );
            } finally {
                if ( $bounded ) {
                    ini_set( 'memory_limit', $limit );
                }

                if ( $mark_waiting ) {
                    remove_action( 'add_attachment', $mark );
                }
            }
        }

        private function is_media_upload( $file )
        {
            if ( is_array( $file ) ) {
                $name = isset( $file['name'] ) ? (string) $file['name'] : '';
            } else {
                $name = isset( $_FILES[ $file ]['name'] ) ? (string) $_FILES[ $file ]['name'] : '';
            }

            $type = (string) wp_check_filetype( $name )['type'];

            return strpos( $type, 'audio/' ) === 0 || strpos( $type, 'video/' ) === 0;
        }

        private function insert_without_media_metadata( $file, array $overrides )
        {
            $time = current_time( 'mysql' );

            if ( is_array( $file ) ) {
                $name    = (string) $file['name'];
                $handled = wp_handle_sideload( $file, array( 'test_form' => false ), $time );
            } else {
                $name    = (string) $_FILES[ $file ]['name'];
                $handled = wp_handle_upload( $_FILES[ $file ], $overrides, $time );
            }

            if ( isset( $handled['error'] ) ) {
                return new WP_Error( 'upload_error', $handled['error'] );
            }

            $attachment_id = wp_insert_attachment( array(
                'post_mime_type' => $handled['type'],
                'guid'           => $handled['url'],
                'post_parent'    => 0,
                'post_title'     => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
                'post_content'   => '',
                'post_status'    => 'private',
            ), $handled['file'], 0, true );

            if ( ! is_wp_error( $attachment_id ) ) {
                wp_update_attachment_metadata( $attachment_id, array( 'filesize' => (int) filesize( $handled['file'] ) ) );
            }

            return $attachment_id;
        }

        public function handle_upload( WP_REST_Request $request )
        {
            $user_id    = Better_Messages()->functions->get_current_user_id();
            $thread_id  = intval($request->get_param('id'));

            $this->subfolder = '/' . date('Y') . '/' . date('m') . '/' . $thread_id . '/' . wp_generate_uuid4();

            add_filter( 'upload_dir', array( $this, 'upload_dir' ) );
            add_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10, 2 );

            $result = array(
                'result' => false,
                'error'  => ''
            );

            $files = $request->get_file_params();

            if ( isset( $files['file']) && ! empty( $files[ 'file' ] ) ) {

                $file = $files['file'];

                $extensions = $this->allowed_upload_extensions( $thread_id, $user_id );

                $is_e2e_upload = class_exists( 'Better_Messages_E2E_Encryption' ) && (
                    Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
                    || ( $thread_id === 0 && ! empty( $request->get_param( 'e2e_encrypted' ) ) )
                );

                $extension = pathinfo( $file['name'], PATHINFO_EXTENSION );

                if ( $is_e2e_upload ) {
                    if ( strtolower( $extension ) !== 'enc' ) {
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'Encrypted file uploads must use .enc extension', 'File Uploader Error', 'bp-better-messages' ),
                            array( 'status' => rest_authorization_required_code() )
                        );
                    }
                } else {
                    if ( empty( $extension ) ) {
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'Sorry, you are not allowed to upload this file type', 'File Uploader Error', 'bp-better-messages' ),
                            array( 'status' => rest_authorization_required_code() )
                        );
                    }

                    if( ! in_array( strtolower($extension), $extensions ) ){
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'Sorry, you are not allowed to upload this file type', 'File Uploader Error', 'bp-better-messages' ),
                            array( 'status' => rest_authorization_required_code() )
                        );
                    }
                }

                $name = wp_basename( $file['name'] );

                $_FILES['file']['name'] = $this->limit_filename_bytes( sanitize_file_name( $name ) );

                $maxSizeMb = $this->max_upload_mb( $this->size_group( $name, $is_e2e_upload, $request->get_param( 'e2e_original_mime' ) ), $thread_id, $user_id );

                $maxSize = $maxSizeMb * 1024 * 1024;

                if ( $file['size'] > $maxSize ) {
                    return new WP_Error(
                        'rest_upload_failed',
                        sprintf( _x( '%s is too large! Please upload file up to %d MB.', 'File Uploader Error', 'bp-better-messages' ), $file['name'], $maxSizeMb ),
                        array( 'status' => 413 )
                    );
                }

                $upload_meta = array(
                    'filename' => $name,
                    'filetype' => $file['type'],
                );
                do_action( 'better_messages_post_before_upload', $upload_meta );

                require_once( ABSPATH . 'wp-admin/includes/image.php' );
                require_once( ABSPATH . 'wp-admin/includes/file.php' );
                require_once( ABSPATH . 'wp-admin/includes/media.php' );

                $upload_overrides = array( 'test_form' => false );
                if ( $is_e2e_upload ) {
                    $upload_overrides['test_type'] = false;

                    $e2e_flag = $request->get_param( 'e2e_encrypted' );
                    if ( empty( $e2e_flag ) ) {
                        return new WP_Error(
                            'rest_e2e_required',
                            _x( 'Files in encrypted conversations must be encrypted before uploading.', 'E2E Encryption', 'bp-better-messages' ),
                            array( 'status' => 403 )
                        );
                    }
                }

                add_filter( 'intermediate_image_sizes', '__return_empty_array' );
                add_filter( 'big_image_size_threshold', '__return_false' );
                $attachment_id = $this->media_handle( 'file', true, $upload_overrides );
                remove_filter( 'big_image_size_threshold', '__return_false' );
                remove_filter( 'intermediate_image_sizes', '__return_empty_array' );

                if ( is_wp_error( $attachment_id ) ) {
                    status_header( 400 );
                    $result[ 'error' ] = $attachment_id->get_error_message();
                } else {
                    add_post_meta( $attachment_id, 'bp-better-messages-attachment', true, true );
                    add_post_meta( $attachment_id, 'bp-better-messages-thread-id', $thread_id, true );
                    add_post_meta( $attachment_id, 'bp-better-messages-uploader-user-id', $user_id, true );
                    add_post_meta( $attachment_id, 'bp-better-messages-upload-time', time(), true );
                    add_post_meta( $attachment_id, 'bp-better-messages-original-name', $name, true );
                    add_post_meta( $attachment_id, 'better-messages-waiting-for-message', time(), true );

                    if ( $is_e2e_upload ) {
                        $e2e_mime = $request->get_param( 'e2e_original_mime' );
                        if ( ! empty( $e2e_mime ) ) {
                            add_post_meta( $attachment_id, 'bm-e2e-original-mime', sanitize_mime_type( $e2e_mime ), true );
                        }
                    }

                    $this->strip_photo( $attachment_id );

                    do_action( 'better_messages_attachment_created', $attachment_id, 'upload' );

                    $result[ 'id' ] = $attachment_id;

                    status_header( 200 );
                }
            } else {
                status_header( 406 );
                $result[ 'error' ] = _x( 'Your request is empty.', 'File Uploader Error', 'bp-better-messages' );
            }

            remove_filter( 'upload_dir', array( $this, 'upload_dir' ) );
            remove_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10 );

            $this->protect_upload_hierarchy();
            $this->subfolder = '';

            if( $result['error'] ){
                return new WP_Error(
                    'rest_upload_failed',
                    $result['error'],
                    array( 'status' => 403 )
                );
            }

            return $result;
        }

        public function uploads_available() {
            return Better_Messages()->settings['attachmentsEnable'] === '1' || Better_Messages()->functions->voice_messages_addon_usable();
        }

        public function allowed_upload_extensions( $thread_id, $user_id ) {
            if ( Better_Messages()->settings['attachmentsEnable'] !== '1' ) {
                return apply_filters( 'bp_better_messages_attachment_allowed_extensions', array(), $thread_id, $user_id );
            }

            $extensions = apply_filters( 'bp_better_messages_attachment_allowed_extensions', Better_Messages()->settings['attachmentsFormats'], $thread_id, $user_id );

            return self::get_expanded_extensions( $extensions );
        }

        public function user_can_upload( $user_id, $thread_id ) {
            if ( ! $this->uploads_available() ) return false;

            if( $thread_id === 0 ) return true;

            return apply_filters( 'bp_better_messages_user_can_upload_files', Better_Messages()->functions->check_access( $thread_id, $user_id, 'reply' ), $user_id, $thread_id );
        }

        public function user_can_upload_callback(WP_REST_Request $request) {
            if ( ! $this->uploads_available() ) return false;

            $authorized = Better_Messages_Rest_Api()->is_user_authorized( $request );
            if ( $authorized !== true ) {
                return $authorized;
            }

            $user_id    = Better_Messages()->functions->get_current_user_id();

            $thread_id  = intval($request->get_param('id'));

            if( $thread_id === 0 ) return true;

            $can_upload = apply_filters( 'bp_better_messages_user_can_upload_files', Better_Messages()->functions->check_access( $thread_id, $user_id, 'reply' ), $user_id, $thread_id );

            if ( ! $can_upload ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to upload files', 'File Uploader Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return $can_upload;
        }

        public function decode_original_name( $encoded ) {
            if ( ! is_string( $encoded ) ) {
                return '';
            }

            $decoded = base64_decode( $encoded, true );

            return $decoded !== false ? wp_basename( $decoded ) : '';
        }

        public function limit_filename_bytes( $filename, $max_bytes = 255 ) {
            if ( strlen( $filename ) <= $max_bytes ) {
                return $filename;
            }

            $extension    = pathinfo( $filename, PATHINFO_EXTENSION );
            $ext_with_dot = ! empty( $extension ) ? '.' . $extension : '';
            $base         = mb_strcut( $filename, 0, $max_bytes - strlen( $ext_with_dot ), 'UTF-8' );
            $base         = rtrim( $base, '.' );

            return $base . $ext_with_dot;
        }

        private function base64url_encode( string $data ): string {
            return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
        }

        private function base64url_decode( string $data ): string {
            return base64_decode( strtr( $data, '-_', '+/' ) );
        }

        public function validate_file_access_token( string $token, int $attachment_id = 0 ) {
            $parts = explode( '.', $token, 2 );
            if ( count( $parts ) !== 2 ) {
                return false;
            }

            $payload_b64 = $parts[0];
            $sig_b64     = $parts[1];

            $payload_json = $this->base64url_decode( $payload_b64 );
            $payload      = json_decode( $payload_json, true );

            if ( ! $payload || ! isset( $payload['uid'] ) ) {
                return false;
            }

            if ( ! isset( $payload['iat'] ) ) {
                return false;
            }
            if ( time() - intval( $payload['iat'] ) > 86400 ) {
                return false;
            }

            $user_id = intval( $payload['uid'] );

            if ( $user_id === 0 ) {
                return false;
            }

            if ( $user_id < 0 ) {
                if ( $attachment_id <= 0 ) {
                    return false;
                }
                $guest = Better_Messages()->guests->get_guest_user( $user_id );
                if ( ! $guest || empty( $guest->secret ) ) {
                    return false;
                }
                $expected_sig = $this->base64url_encode(
                    hash_hmac( 'sha256', $payload_b64 . '.' . $attachment_id, $guest->secret, true )
                );
                if ( hash_equals( $expected_sig, $sig_b64 ) ) {
                    return $user_id;
                }
                return false;
            }

            if ( ! get_userdata( $user_id ) ) {
                return false;
            }

            $far_ahead = intval( $payload['iat'] ) - time() > WEEK_IN_SECONDS;

            if ( $this->signed_with( $this->signing_key( $user_id ), $payload_b64, $sig_b64, $attachment_id ) ) {
                return ! $far_ahead || $this->browser_signed_in_as( $user_id ) ? $user_id : false;
            }

            $previous_key = $this->previous_signing_key( $user_id );

            if ( $previous_key === '' || ! $this->signed_with( $previous_key, $payload_b64, $sig_b64, $attachment_id ) ) {
                return false;
            }

            return $this->browser_signed_in_as( $user_id ) || ( ! $far_ahead && $this->app_awaits_new_key( $user_id ) ) ? $user_id : false;
        }

        private function signed_with( string $key, string $payload, string $signature, int $attachment_id ): bool {
            $for_this_file = $this->base64url_encode( hash_hmac( 'sha256', $payload . '.' . $attachment_id, $key, true ) );

            if ( $attachment_id > 0 && hash_equals( $for_this_file, $signature ) ) {
                return true;
            }

            return hash_equals( $this->base64url_encode( hash_hmac( 'sha256', $payload, $key, true ) ), $signature );
        }

        private function browser_signed_in_as( int $user_id ): bool {
            return (int) wp_validate_auth_cookie( '', 'logged_in' ) === $user_id;
        }

        private function app_awaits_new_key( int $user_id ): bool {
            $app = Better_Messages()->mobile_app;

            if ( ! $app || empty( $app->can_build ) || $app->settings->sign_out_on_password_change() ) {
                return false;
            }

            $renewed = Better_Messages()->functions->get_user_meta( $user_id, self::SIGNING_KEY_META, true );

            return time() - (int) $renewed['renewed'] < DAY_IN_SECONDS && ! empty( $app->functions->get_user_devices( $user_id ) );
        }

        public function signing_key( int $user_id ): string {
            $renewed = Better_Messages()->functions->get_user_meta( $user_id, self::SIGNING_KEY_META, true );

            return $this->derive_signing_key( $user_id, is_array( $renewed ) ? (string) $renewed['key'] : '' );
        }

        private function previous_signing_key( int $user_id ): string {
            $renewed = Better_Messages()->functions->get_user_meta( $user_id, self::SIGNING_KEY_META, true );

            return is_array( $renewed ) ? $this->derive_signing_key( $user_id, (string) $renewed['previous'] ) : '';
        }

        private function derive_signing_key( int $user_id, string $part ): string {
            return hash_hmac( 'sha256', Better_Messages()->functions->get_user_secret_key( $user_id ) . $part, wp_salt( 'auth' ) );
        }

        public function renew_signing_key( int $user_id ) {
            if ( $user_id <= 0 || empty( Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_secret_key', true ) ) ) {
                return;
            }

            $renewed = Better_Messages()->functions->get_user_meta( $user_id, self::SIGNING_KEY_META, true );

            Better_Messages()->functions->update_user_meta( $user_id, self::SIGNING_KEY_META, array(
                'key'      => Better_Messages()->functions->random_string( 32 ),
                'previous' => is_array( $renewed ) ? (string) $renewed['key'] : '',
                'renewed'  => time(),
            ) );
        }

        public function on_password_set( $password, $user_id, $old_user_data = null ) {
            $user_id = (int) $user_id;

            $this->password_seen_for[ $user_id ] = true;

            if ( $old_user_data instanceof WP_User && is_string( $password ) && $password !== '' && wp_check_password( $password, $old_user_data->user_pass, $user_id ) ) {
                return;
            }

            $this->renew_signing_key( $user_id );
        }

        public function on_profile_update( $user_id, $old_user_data = null ) {
            $user = get_userdata( (int) $user_id );

            if ( ! $user || ! $old_user_data instanceof WP_User || isset( $this->password_seen_for[ $user->ID ] ) || $user->user_pass === $old_user_data->user_pass ) {
                return;
            }

            $this->renew_signing_key( $user->ID );
        }

        public function on_password_reset( $user ) {
            if ( $user instanceof WP_User && ! isset( $this->password_seen_for[ $user->ID ] ) ) {
                $this->renew_signing_key( $user->ID );
            }
        }

        public function access_token( int $user_id, int $attachment_id ): string {
            $payload = $this->base64url_encode( wp_json_encode( array( 'uid' => $user_id, 'iat' => (int) ( floor( time() / 43200 ) * 43200 ) ) ) );

            return $payload . '.' . $this->base64url_encode( hash_hmac( 'sha256', $payload . '.' . $attachment_id, $this->signing_key( $user_id ), true ) );
        }

        public function signed_proxy_url( int $attachment_id ): string {
            return add_query_arg( 'token', rawurlencode( $this->access_token( get_current_user_id(), $attachment_id ) ), $this->get_proxy_url( $attachment_id ) );
        }

        public function addresses_are_signed(): bool {
            return Better_Messages()->network->is_active()
                || Better_Messages()->settings['attachmentsProxy'] === '1'
                || ( Better_Messages()->storage && Better_Messages()->storage->private_links_available() )
                || Better_Messages()->encryption->ever_used();
        }

        public function get_proxy_url( int $attachment_id ): string {
            $url = get_rest_url( null, 'better-messages/v1/file/' . $attachment_id );

            return Better_Messages()->network->is_active() ? add_query_arg( 'site', get_current_blog_id(), $url ) : $url;
        }

        public function proxy_attachment_url_of_subsite( $url, $attachment_id, $message_id, $thread_id ) {
            $settings = Better_Messages()->network->own_settings();

            return $settings['attachmentsEnable'] === '1' && $settings['attachmentsProxy'] === '1'
                ? $this->proxy_attachment_url( $url, $attachment_id, $message_id, $thread_id )
                : $url;
        }

        private function allow_other_subsites(): void {
            $origin = get_http_origin();
            $host   = $origin ? wp_parse_url( $origin, PHP_URL_HOST ) : null;

            if ( $host && Better_Messages()->network->is_active() && ! empty( get_sites( array( 'domain' => $host, 'number' => 1, 'fields' => 'ids' ) ) ) ) {
                header( 'Access-Control-Allow-Origin: ' . esc_url_raw( $origin ) );
                header( 'Vary: Origin', false );
            }
        }

        public function proxy_attachment_url( $url, $attachment_id, $message_id, $thread_id ): string {
            $file_path = get_attached_file( $attachment_id );
            if ( ! $file_path || ! file_exists( $file_path ) ) {
                return $url;
            }
            return $this->get_proxy_url( (int) $attachment_id );
        }

        private function messages_showing( int $attachment_id ): array {
            return array_filter( array_map( 'intval', (array) get_post_meta( $attachment_id, 'bp-better-messages-message-id' ) ), function ( $message_id ) use ( $attachment_id ) {
                return $message_id && ! in_array( $attachment_id, Better_Messages()->moderation->review_copy_files( $message_id ), true );
            } );
        }

        public function can_open_through_messages( int $attachment_id, int $user_id, int $checked_thread_id = 0 ): bool {
            global $wpdb;

            $message_ids = $this->messages_showing( $attachment_id );

            if ( empty( $message_ids ) ) {
                return false;
            }

            $message_ids = Better_Messages_Points_Reading::readable( $message_ids, $user_id );

            if ( empty( $message_ids ) ) {
                return false;
            }

            $thread_ids = $wpdb->get_col(
                "SELECT DISTINCT `thread_id` FROM `" . bm_get_table('messages') . "` WHERE `id` IN (" . implode( ',', $message_ids ) . ") AND `is_pending` = 0"
            );

            foreach ( $thread_ids as $thread_id ) {
                $thread_id = (int) $thread_id;

                if ( $thread_id === $checked_thread_id ) {
                    continue;
                }

                if ( Better_Messages()->functions->check_access( $thread_id, $user_id )
                    && Better_Messages()->functions->can_read_chat_messages( $thread_id, $user_id ) ) {
                    return true;
                }
            }

            return false;
        }

        private function can_open_through_bulk( int $attachment_id, int $job_id, int $user_id ): bool {
            global $wpdb;

            $sent = $wpdb->get_results( $wpdb->prepare(
                "SELECT jt.thread_id, jt.message_id, j.sender_id FROM " . bm_get_table('bulk_job_threads') . " jt
                 INNER JOIN " . bm_get_table('recipients') . " r
                   ON r.thread_id = jt.thread_id AND r.user_id = %d
                 LEFT JOIN " . bm_get_table('bulk_jobs') . " j ON j.id = jt.job_id
                 WHERE jt.job_id = %d",
                $user_id, $job_id
            ) );

            foreach ( $sent as $row ) {
                if ( (int) $row->sender_id === $user_id ) {
                    return true;
                }

                $message_id = (int) $row->message_id;

                if ( $message_id <= 0 ) {
                    $message_id = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT `id` FROM `" . bm_get_table('messages') . "` WHERE `thread_id` = %d AND `sender_id` = %d ORDER BY `id` ASC LIMIT 1",
                        (int) $row->thread_id, (int) $row->sender_id
                    ) );
                }

                $message = $message_id > 0 ? Better_Messages()->functions->get_message( $message_id ) : null;

                if ( ! $message || false !== strpos( (string) $message->message, '<!-- BM-DELETED-MESSAGE -->' ) ) {
                    continue;
                }

                $files = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );

                if ( is_array( $files ) && isset( $files[ $attachment_id ] ) && ! empty( Better_Messages_Points_Reading::readable( array( $message_id ), $user_id ) ) ) {
                    return true;
                }
            }

            return false;
        }

        public function can_read_in_thread( int $attachment_id, int $thread_id, int $user_id ): bool {
            global $wpdb;

            if ( ! Better_Messages()->functions->check_access( $thread_id, $user_id )
                || ! Better_Messages()->functions->can_read_chat_messages( $thread_id, $user_id ) ) {
                return false;
            }

            $is_own = $user_id !== 0 && (int) get_post_meta( $attachment_id, 'bp-better-messages-uploader-user-id', true ) === $user_id;

            if ( empty( array_filter( (array) get_post_meta( $attachment_id, 'bp-better-messages-message-id' ) ) ) ) {
                return $is_own || ( empty( get_post_meta( $attachment_id, 'better-messages-waiting-for-message', true ) )
                    && (int) get_post_meta( $attachment_id, 'better-messages-scheduled', true ) <= 0 );
            }

            $message_ids = $this->messages_showing( $attachment_id );

            if ( empty( $message_ids ) ) {
                return $is_own;
            }

            $rows = $wpdb->get_results(
                "SELECT `id`, `thread_id`, `sender_id`, `is_pending` FROM `" . bm_get_table('messages') . "` WHERE `id` IN (" . implode( ',', $message_ids ) . ")"
            );

            if ( empty( $rows ) ) {
                return $is_own;
            }

            $closed = Better_Messages_Points_Reading::closed( wp_list_pluck( $rows, 'id' ), array( $user_id ) );

            foreach ( $rows as $row ) {
                if ( (int) $row->thread_id === $thread_id && ( (int) $row->is_pending !== 1 || (int) $row->sender_id === $user_id ) && empty( $closed[ (int) $row->id ] ) ) {
                    return true;
                }
            }

            return false;
        }

        public function access_error( int $attachment_id, int $user_id ) {
            $is_bm_attachment = get_post_meta( $attachment_id, 'bp-better-messages-attachment', true );
            if ( empty( $is_bm_attachment ) ) {
                return new WP_Error(
                    'rest_not_found',
                    _x( 'File not found.', 'File Proxy Error', 'bp-better-messages' ),
                    array( 'status' => 404 )
                );
            }

            if ( ! ( $user_id > 0 && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'bm_can_administrate' ) ) ) ) {
                if ( Better_Messages()->hooks->is_view_restricted( $user_id ) && (int) get_post_meta( $attachment_id, 'bp-better-messages-uploader-user-id', true ) !== $user_id ) {
                    return new WP_Error( 'rest_forbidden', _x( 'File access denied.', 'File Proxy Error', 'bp-better-messages' ), array( 'status' => 403 ) );
                }

                $thread_id = (int) get_post_meta( $attachment_id, 'bp-better-messages-thread-id', true );

                if ( $thread_id <= 0 ) {
                    $bulk_job_id = (int) get_post_meta( $attachment_id, 'bp-better-messages-bulk-job-id', true );
                    $has_access  = $bulk_job_id > 0 && $this->can_open_through_bulk( $attachment_id, $bulk_job_id, $user_id );

                    if ( ! $has_access ) {
                        $has_access = $this->can_open_through_messages( $attachment_id, $user_id, $thread_id );
                    }

                    if ( ! $has_access ) {
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'File access denied.', 'File Proxy Error', 'bp-better-messages' ),
                            array( 'status' => 403 )
                        );
                    }
                } else {
                    $has_access = $this->can_read_in_thread( $attachment_id, $thread_id, $user_id );
                    if ( ! $has_access ) {
                        $has_access = $this->can_open_through_messages( $attachment_id, $user_id, $thread_id );
                    }
                    if ( ! $has_access ) {
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'You do not have access to this conversation.', 'File Proxy Error', 'bp-better-messages' ),
                            array( 'status' => 403 )
                        );
                    }
                }
            }

            return null;
        }

        public function serve_proxy_file( WP_REST_Request $request ) {
            $attachment_id = intval( $request->get_param( 'id' ) );
            $token         = $request->get_param( 'token' );

            if ( empty( $token ) ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Authentication required.', 'File Proxy Error', 'bp-better-messages' ),
                    array( 'status' => 401 )
                );
            }

            $user_id = $this->validate_file_access_token( $token, $attachment_id );
            if ( ! $user_id ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Invalid file access token.', 'File Proxy Error', 'bp-better-messages' ),
                    array( 'status' => 401 )
                );
            }

            $access_error = $this->access_error( $attachment_id, (int) $user_id );
            if ( $access_error ) {
                return $access_error;
            }

            $this->allow_other_subsites();

            if ( Better_Messages()->encryption->files()->is_encrypted( $attachment_id ) ) {
                return Better_Messages()->encryption->files()->serve( $attachment_id, $request );
            }

            if ( Better_Messages()->storage && Better_Messages()->storage->is_cloud_file( $attachment_id ) ) {
                return Better_Messages()->storage->serve_cloud_file( $attachment_id, $request );
            }

            $file_path = get_attached_file( $attachment_id );
            if ( ! $file_path || ! file_exists( $file_path ) ) {
                return new WP_Error(
                    'rest_not_found',
                    _x( 'File not found on disk. It may have been moved to cloud storage.', 'File Proxy Error', 'bp-better-messages' ),
                    array( 'status' => 404 )
                );
            }

            $attachment = get_post( $attachment_id );
            if ( ! $attachment ) {
                return new WP_Error(
                    'rest_not_found',
                    _x( 'File not found.', 'File Proxy Error', 'bp-better-messages' ),
                    array( 'status' => 404 )
                );
            }

            $mime_type = $attachment->post_mime_type;
            $file_size = filesize( $file_path );
            $file_name = get_post_meta( $attachment_id, 'bp-better-messages-original-name', true );
            if ( empty( $file_name ) ) {
                $file_name = wp_basename( $file_path );
            }

            $last_modified = filemtime( $file_path );
            $etag          = '"' . md5( $file_path . $last_modified . $file_size ) . '"';

            $if_none_match     = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
            $if_modified_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) : 0;

            if ( ( $if_none_match && $if_none_match === $etag ) ||
                 ( $if_modified_since && $if_modified_since >= $last_modified ) ) {
                status_header( 304 );
                exit;
            }

            $inline_types = array( 'image/', 'video/', 'audio/', 'application/pdf' );
            $disposition  = 'attachment';
            foreach ( $inline_types as $type ) {
                if ( substr( $mime_type, 0, strlen( $type ) ) === $type ) {
                    $disposition = 'inline';
                    break;
                }
            }

            header( 'Content-Type: ' . $mime_type );
            header( 'Content-Length: ' . $file_size );
            $safe_name = str_replace( array( '"', "\r", "\n" ), '', $file_name );
            header( 'Content-Disposition: ' . $disposition . '; filename="' . $safe_name . '"' );
            header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $last_modified ) . ' GMT' );
            header( 'ETag: ' . $etag );
            header( 'Cache-Control: private, max-age=86400' );
            header( 'Accept-Ranges: bytes' );
            header( 'X-Content-Type-Options: nosniff' );
            header( 'Referrer-Policy: no-referrer' );

            while ( ob_get_level() ) {
                ob_end_clean();
            }

            set_time_limit( 0 );

            $method = Better_Messages()->settings['attachmentsProxyMethod'];

            switch ( $method ) {
                case 'xsendfile':
                    header( 'X-Sendfile: ' . $file_path );
                    exit;

                case 'xaccel':
                    $prefix = Better_Messages()->settings['attachmentsXAccelPrefix'];
                    if ( empty( $prefix ) ) {
                        $prefix = '/bm-files/';
                    }
                    $prefix = trailingslashit( $prefix );

                    $upload_dir = wp_upload_dir();
                    $base_dir = trailingslashit( $upload_dir['basedir'] );

                    if ( strpos( $file_path, $base_dir ) === 0 ) {
                        $relative_path = substr( $file_path, strlen( $base_dir ) );
                    } else {
                        $relative_path = wp_basename( dirname( $file_path ) ) . '/' . wp_basename( $file_path );
                    }

                    header_remove( 'Content-Length' );
                    header( 'X-Accel-Redirect: ' . $prefix . $relative_path );
                    exit;

                case 'litespeed':
                    header( 'X-LiteSpeed-Location: ' . $file_path );
                    exit;

                case 'php':
                default:
                    $range = $this->get_requested_range( $file_size, $etag, $last_modified );

                    if ( $range === false ) {
                        status_header( 416 );
                        header( 'Content-Range: bytes */' . $file_size );
                        header( 'Content-Length: 0' );
                        exit;
                    }

                    if ( $range === null ) {
                        readfile( $file_path );
                        exit;
                    }

                    list( $start, $end ) = $range;
                    $length = $end - $start + 1;

                    status_header( 206 );
                    header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $file_size );
                    header( 'Content-Length: ' . $length );

                    $handle = fopen( $file_path, 'rb' );

                    if ( ! $handle ) {
                        status_header( 500 );
                        header( 'Content-Length: 0' );
                        exit;
                    }

                    fseek( $handle, $start );

                    $remaining = $length;

                    while ( $remaining > 0 && ! feof( $handle ) && ! connection_aborted() ) {
                        $chunk = fread( $handle, min( 1048576, $remaining ) );

                        if ( $chunk === false ) {
                            break;
                        }

                        echo $chunk;
                        flush();

                        $remaining -= strlen( $chunk );
                    }

                    fclose( $handle );
                    exit;
            }
        }

        private function get_requested_range( int $file_size, string $etag, int $last_modified ) {
            if ( empty( $_SERVER['HTTP_RANGE'] ) ) {
                return null;
            }

            $range_header = trim( wp_unslash( $_SERVER['HTTP_RANGE'] ) );

            if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', $range_header, $matches ) ) {
                return null;
            }

            if ( $matches[1] === '' && $matches[2] === '' ) {
                return null;
            }

            if ( isset( $_SERVER['HTTP_IF_RANGE'] ) ) {
                $if_range = trim( wp_unslash( $_SERVER['HTTP_IF_RANGE'] ) );

                if ( $if_range !== $etag ) {
                    $if_range_time = strtotime( $if_range );

                    if ( ! $if_range_time || $if_range_time < $last_modified ) {
                        return null;
                    }
                }
            }

            if ( $matches[1] === '' ) {
                $suffix = (int) $matches[2];

                if ( $suffix === 0 ) {
                    return false;
                }

                $start = max( 0, $file_size - $suffix );
                $end   = $file_size - 1;
            } else {
                $start = (int) $matches[1];
                $end   = ( $matches[2] === '' ) ? $file_size - 1 : min( (int) $matches[2], $file_size - 1 );
            }

            if ( $start >= $file_size || $start > $end ) {
                return false;
            }

            return array( $start, $end );
        }

        public function test_proxy_method( WP_REST_Request $request ) {
            $method = $request->get_param( 'method' );

            if ( ! in_array( $method, array( 'php', 'xsendfile', 'xaccel', 'litespeed' ), true ) ) {
                return new WP_Error( 'invalid_method', 'Invalid method', array( 'status' => 400 ) );
            }

            $upload_dir    = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $temp_dir      = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name . '/.tus-temp';

            if ( ! is_dir( $temp_dir ) ) {
                wp_mkdir_p( $temp_dir );
            }

            $test_file = trailingslashit( $temp_dir ) . 'proxy-test-' . wp_generate_uuid4() . '.txt';
            $test_content = 'BM_PROXY_TEST_OK';

            if ( file_put_contents( $test_file, $test_content ) === false ) {
                return new WP_Error( 'write_error', 'Failed to create test file', array( 'status' => 500 ) );
            }

            header( 'Content-Type: text/plain' );
            header( 'Content-Length: ' . strlen( $test_content ) );
            header( 'Cache-Control: no-store' );

            while ( ob_get_level() ) {
                ob_end_clean();
            }

            switch ( $method ) {
                case 'xsendfile':
                    header( 'X-Sendfile: ' . $test_file );
                    register_shutdown_function( function() use ( $test_file ) {
                        sleep( 1 );
                        @unlink( $test_file );
                    });
                    exit;

                case 'xaccel':
                    $prefix = $request->get_param( 'xaccel_prefix' );
                    if ( empty( $prefix ) ) {
                        $prefix = '/bm-files/';
                    }
                    $prefix = trailingslashit( $prefix );

                    $base_dir = trailingslashit( $upload_dir['basedir'] );
                    if ( strpos( $test_file, $base_dir ) === 0 ) {
                        $relative_path = substr( $test_file, strlen( $base_dir ) );
                    } else {
                        $relative_path = wp_basename( $test_file );
                    }

                    header_remove( 'Content-Length' );
                    header( 'X-Accel-Redirect: ' . $prefix . $relative_path );
                    register_shutdown_function( function() use ( $test_file ) {
                        sleep( 1 );
                        @unlink( $test_file );
                    });
                    exit;

                case 'litespeed':
                    header( 'X-LiteSpeed-Location: ' . $test_file );
                    register_shutdown_function( function() use ( $test_file ) {
                        sleep( 1 );
                        @unlink( $test_file );
                    });
                    exit;

                case 'php':
                default:
                    readfile( $test_file );
                    @unlink( $test_file );
                    exit;
            }
        }

        public function update_htaccess_protection( $settings ) {
            $upload_dir    = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $base_path     = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name;

            if ( ! is_dir( $base_path ) ) {
                return;
            }

            if ( isset( $settings['attachmentsProxy'] ) && $settings['attachmentsProxy'] === '1' ) {
                $htaccess_content = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
            } else {
                $htaccess_content = self::HTACCESS_CONTENT;
            }

            @file_put_contents( trailingslashit( $base_path ) . '.htaccess', $htaccess_content );
        }

        private function get_tus_temp_dir(): string {
            $upload_dir = wp_upload_dir();
            $base_dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
            $temp = trailingslashit( $upload_dir['basedir'] ) . $base_dir_name . '/.tus-temp';

            if ( ! is_dir( $temp ) ) {
                wp_mkdir_p( $temp );

                @file_put_contents( trailingslashit( $temp ) . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n" );
                @file_put_contents( trailingslashit( $temp ) . 'index.php', "<?php\n// Silence is golden." );
            }

            return $temp;
        }

        public function intercept_tus_requests( $result, $server, $request ) {
            $route = $request->get_route();
            $method = $request->get_method();

            if ( ! preg_match( '#^/better-messages/v1/tus/(\d+)/([a-f0-9-]+)$#', $route, $matches ) ) {
                return $result;
            }

            if ( $method !== 'HEAD' && $method !== 'GET' && $method !== 'PATCH' ) {
                return $result;
            }

            $permission = $this->check_tus_upload_permission( $request );
            if ( is_wp_error( $permission ) || $permission === false ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to upload files', 'File Uploader Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $request->set_param( 'thread_id', $matches[1] );
            $request->set_param( 'upload_id', $matches[2] );

            if ( $method === 'HEAD' || $method === 'GET' ) {
                return $this->handle_tus_head( $request );
            }

            if ( $method === 'PATCH' ) {
                return $this->handle_tus_patch( $request );
            }

            return $result;
        }

        public function add_tus_headers( $served, $result, $request, $server ) {
            $route = $request->get_route();

            if ( strpos( $route, '/better-messages/v1/tus' ) === false ) {
                return $served;
            }

            header( 'Tus-Resumable: ' . $this->tus_version );
            header( 'Access-Control-Expose-Headers: Upload-Offset, Upload-Length, Location, Tus-Resumable, Tus-Version, Tus-Extension, Tus-Max-Size, X-BM-Attachment-Id' );
            header( 'Access-Control-Allow-Headers: Content-Type, Upload-Offset, Upload-Length, Upload-Metadata, Tus-Resumable, X-WP-Nonce, X-Requested-With, Authorization, Cache-Control, Pragma, Expires, BM-Guest-ID, BM-Guest-Secret' );
            header( 'Access-Control-Allow-Methods: POST, GET, HEAD, PATCH, DELETE, OPTIONS' );

            return $served;
        }

        public function check_tus_upload_permission( WP_REST_Request $request ) {
            $authorized = Better_Messages_Rest_Api()->is_user_authorized( $request );
            if ( $authorized !== true ) {
                return $authorized;
            }

            $user_id   = Better_Messages()->functions->get_current_user_id();
            $thread_id = intval( $request->get_param( 'thread_id' ) );

            return $this->user_can_upload( $user_id, $thread_id );
        }

        public function handle_tus_options( WP_REST_Request $request ) {
            $response = new WP_REST_Response( null, 204 );
            $response->header( 'Tus-Resumable', $this->tus_version );
            $response->header( 'Tus-Version', $this->tus_version );
            $response->header( 'Tus-Extension', 'creation,termination' );

            $max_size = intval( max( $this->max_sizes() ) ) * 1024 * 1024;
            $response->header( 'Tus-Max-Size', (string) $max_size );

            return $response;
        }

        public function handle_tus_creation( WP_REST_Request $request ) {
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $thread_id = intval( $request->get_param( 'thread_id' ) );

            $is_e2e_upload = false;

            $upload_length = $request->get_header( 'upload_length' );
            if ( $upload_length === null || ! is_numeric( $upload_length ) ) {
                return new WP_Error(
                    'tus_missing_upload_length',
                    'Upload-Length header is required',
                    array( 'status' => 400 )
                );
            }

            $upload_length = intval( $upload_length );

            if ( $upload_length < 0 ) {
                return new WP_Error(
                    'tus_invalid_upload_length',
                    'Upload-Length must not be negative',
                    array( 'status' => 400 )
                );
            }

            $metadata = $this->parse_tus_metadata( $request->get_header( 'upload_metadata' ) );

            $filename = isset( $metadata['filename'] ) ? $metadata['filename'] : '';
            $filetype = isset( $metadata['filetype'] ) ? $metadata['filetype'] : '';
            if ( empty( $filename ) ) {
                return new WP_Error(
                    'tus_missing_filename',
                    'filename is required in Upload-Metadata',
                    array( 'status' => 400 )
                );
            }

            $is_e2e_upload = class_exists( 'Better_Messages_E2E_Encryption' ) && (
                Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
                || ( $thread_id === 0 && ! empty( $metadata['e2e_encrypted'] ) )
            );

            if ( $is_e2e_upload ) {
                $e2e_flag = isset( $metadata['e2e_encrypted'] ) ? $metadata['e2e_encrypted'] : '';
                if ( empty( $e2e_flag ) ) {
                    return new WP_Error(
                        'rest_e2e_required',
                        _x( 'Files in encrypted conversations must be encrypted before uploading.', 'E2E Encryption', 'bp-better-messages' ),
                        array( 'status' => 403 )
                    );
                }
                $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
                if ( $extension !== 'enc' ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Encrypted file uploads must use .enc extension', 'File Uploader Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            } else {
                $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
                if ( empty( $extension ) ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are not allowed to upload this file type', 'File Uploader Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }

                $extensions = $this->allowed_upload_extensions( $thread_id, $user_id );
                if ( ! in_array( $extension, $extensions, true ) ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are not allowed to upload this file type', 'File Uploader Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            }

            $maxSizeMb = $this->max_upload_mb( $this->size_group( $filename, $is_e2e_upload, isset( $metadata['e2e_original_mime'] ) ? $metadata['e2e_original_mime'] : '' ), $thread_id, $user_id );
            $maxSize = $maxSizeMb * 1024 * 1024;

            if ( $upload_length > $maxSize ) {
                return new WP_Error(
                    'tus_file_too_large',
                    sprintf( _x( 'File is too large! Please upload file up to %d MB.', 'File Uploader Error', 'bp-better-messages' ), $maxSizeMb ),
                    array( 'status' => 413 )
                );
            }

            $upload_id = wp_generate_uuid4();

            $meta = array(
                'upload_id'  => $upload_id,
                'thread_id'  => $thread_id,
                'user_id'    => $user_id,
                'filename'   => $this->limit_filename_bytes( sanitize_file_name( $filename ) ),
                'filetype'   => sanitize_mime_type( $filetype ),
                'filesize'   => $upload_length,
                'offset'     => 0,
                'created_at' => time(),
                'expires_at' => time() + DAY_IN_SECONDS,
                'is_e2e'     => $is_e2e_upload,
            );

            if ( $is_e2e_upload ) {
                $e2e_mime = isset( $metadata['e2e_original_mime'] ) ? sanitize_mime_type( $metadata['e2e_original_mime'] ) : '';
                if ( ! empty( $e2e_mime ) ) {
                    $meta['e2e_original_mime'] = $e2e_mime;
                }
            }

            $temp_dir = $this->get_tus_temp_dir();
            $meta_file = trailingslashit( $temp_dir ) . $upload_id . '.json';
            $part_file = trailingslashit( $temp_dir ) . $upload_id . '.part';

            if ( file_put_contents( $meta_file, wp_json_encode( $meta ) ) === false ) {
                return new WP_Error(
                    'tus_write_error',
                    'Failed to create upload metadata',
                    array( 'status' => 500 )
                );
            }

            if ( file_put_contents( $part_file, '' ) === false ) {
                @unlink( $meta_file );
                return new WP_Error(
                    'tus_write_error',
                    'Failed to create upload file',
                    array( 'status' => 500 )
                );
            }

            $location = get_rest_url( null, '/better-messages/v1/tus/' . $thread_id . '/' . $upload_id );

            $response = new WP_REST_Response( null, 201 );
            $response->header( 'Location', $location );
            $response->header( 'Tus-Resumable', $this->tus_version );
            $response->header( 'Upload-Offset', '0' );

            return $response;
        }

        public function handle_tus_head( WP_REST_Request $request ) {
            $upload_id = sanitize_text_field( $request->get_param( 'upload_id' ) );
            $user_id   = Better_Messages()->functions->get_current_user_id();

            $meta = $this->get_tus_upload_meta( $upload_id );
            if ( ! $meta ) {
                return new WP_Error( 'tus_not_found', 'Upload not found', array( 'status' => 404 ) );
            }

            if ( (int) $meta['user_id'] !== $user_id ) {
                return new WP_Error( 'rest_forbidden', 'Unauthorized', array( 'status' => 403 ) );
            }

            $response = new WP_REST_Response( null, 200 );
            $response->header( 'Upload-Offset', (string) $meta['offset'] );
            $response->header( 'Upload-Length', (string) $meta['filesize'] );
            $response->header( 'Tus-Resumable', $this->tus_version );
            $response->header( 'Cache-Control', 'no-store' );

            return $response;
        }

        public function handle_tus_patch( WP_REST_Request $request ) {
            $lock = Better_Messages()->functions->lock( 'tus_upload|' . sanitize_text_field( $request->get_param( 'upload_id' ) ), 0 );

            if ( $lock === false ) {
                return new WP_Error( 'tus_locked', 'Another request is writing to this upload', array( 'status' => 423 ) );
            }

            try {
                return $this->append_tus_chunk( $request );
            } finally {
                Better_Messages()->functions->unlock( $lock );
            }
        }

        private function append_tus_chunk( WP_REST_Request $request ) {
            $upload_id = sanitize_text_field( $request->get_param( 'upload_id' ) );
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $thread_id = intval( $request->get_param( 'thread_id' ) );

            $meta = $this->get_tus_upload_meta( $upload_id );
            if ( ! $meta ) {
                return new WP_Error( 'tus_not_found', 'Upload not found', array( 'status' => 404 ) );
            }

            if ( (int) $meta['user_id'] !== $user_id ) {
                return new WP_Error( 'rest_forbidden', 'Unauthorized', array( 'status' => 403 ) );
            }

            $content_type = $request->get_content_type();
            if ( ! $content_type || $content_type['value'] !== 'application/offset+octet-stream' ) {
                return new WP_Error(
                    'tus_invalid_content_type',
                    'Content-Type must be application/offset+octet-stream',
                    array( 'status' => 415 )
                );
            }

            $client_offset = $request->get_header( 'upload_offset' );
            if ( $client_offset === null || ! is_numeric( $client_offset ) ) {
                return new WP_Error(
                    'tus_missing_offset',
                    'Upload-Offset header is required',
                    array( 'status' => 400 )
                );
            }

            $client_offset = intval( $client_offset );
            if ( $client_offset !== (int) $meta['offset'] ) {
                return new WP_Error(
                    'tus_offset_mismatch',
                    'Upload-Offset does not match current offset',
                    array( 'status' => 409 )
                );
            }

            $temp_dir = $this->get_tus_temp_dir();
            $part_file = trailingslashit( $temp_dir ) . $upload_id . '.part';

            if ( ! file_exists( $part_file ) ) {
                return new WP_Error( 'tus_not_found', 'Upload file not found', array( 'status' => 404 ) );
            }

            $input = fopen( 'php://input', 'rb' );
            if ( ! $input ) {
                return new WP_Error( 'tus_read_error', 'Failed to read request body', array( 'status' => 500 ) );
            }

            $output = fopen( $part_file, 'cb' );
            if ( ! $output || ! ftruncate( $output, $client_offset ) || fseek( $output, $client_offset ) !== 0 ) {
                fclose( $input );
                return new WP_Error( 'tus_write_error', 'Failed to open upload file', array( 'status' => 500 ) );
            }

            $bytes_written = 0;
            $bytes_left    = (int) $meta['filesize'] - $client_offset;
            while ( ! feof( $input ) ) {
                $chunk = fread( $input, 8192 );
                if ( $chunk === false ) {
                    break;
                }
                if ( $bytes_written + strlen( $chunk ) > $bytes_left ) {
                    fclose( $input );
                    fclose( $output );
                    $this->delete_tus_upload( $upload_id );
                    return new WP_Error( 'tus_upload_too_long', 'The upload is longer than its Upload-Length', array( 'status' => 413 ) );
                }
                $written = fwrite( $output, $chunk );
                if ( $written === false ) {
                    fclose( $input );
                    fclose( $output );
                    return new WP_Error( 'tus_write_error', 'Failed to write data', array( 'status' => 500 ) );
                }
                $bytes_written += $written;
            }

            fclose( $input );
            fclose( $output );

            $new_offset = $client_offset + $bytes_written;
            $meta['offset'] = $new_offset;

            $meta_file = trailingslashit( $temp_dir ) . $upload_id . '.json';
            file_put_contents( $meta_file, wp_json_encode( $meta ) );

            if ( $new_offset >= (int) $meta['filesize'] ) {
                $attachment_id = $this->finalize_tus_upload( $meta );

                @unlink( $meta_file );
                if ( file_exists( $part_file ) ) {
                    @unlink( $part_file );
                }

                if ( is_wp_error( $attachment_id ) ) {
                    return $attachment_id;
                }

                $response = new WP_REST_Response( null, 204 );
                $response->header( 'Upload-Offset', (string) $new_offset );
                $response->header( 'Tus-Resumable', $this->tus_version );
                $response->header( 'X-BM-Attachment-Id', (string) $attachment_id );

                return $response;
            }

            $response = new WP_REST_Response( null, 204 );
            $response->header( 'Upload-Offset', (string) $new_offset );
            $response->header( 'Tus-Resumable', $this->tus_version );

            return $response;
        }

        public function handle_tus_delete_upload( WP_REST_Request $request ) {
            $upload_id = sanitize_text_field( $request->get_param( 'upload_id' ) );
            $user_id   = Better_Messages()->functions->get_current_user_id();

            $meta = $this->get_tus_upload_meta( $upload_id );
            if ( ! $meta ) {
                return new WP_Error( 'tus_not_found', 'Upload not found', array( 'status' => 404 ) );
            }

            if ( (int) $meta['user_id'] !== $user_id ) {
                return new WP_Error( 'rest_forbidden', 'Unauthorized', array( 'status' => 403 ) );
            }

            $this->delete_tus_upload( $upload_id );

            return new WP_REST_Response( null, 204 );
        }

        private function delete_tus_upload( $upload_id ) {
            $temp_dir = $this->get_tus_temp_dir();
            @unlink( trailingslashit( $temp_dir ) . $upload_id . '.json' );
            @unlink( trailingslashit( $temp_dir ) . $upload_id . '.part' );
        }

        private function finalize_tus_upload( array $meta ) {
            $thread_id = (int) $meta['thread_id'];
            $user_id   = (int) $meta['user_id'];
            $filename  = $meta['filename'];
            $filetype  = $meta['filetype'];
            $is_e2e    = ! empty( $meta['is_e2e'] );

            $temp_dir  = $this->get_tus_temp_dir();
            $part_file = trailingslashit( $temp_dir ) . $meta['upload_id'] . '.part';

            if ( ! $is_e2e ) {
                $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
                $extensions = $this->allowed_upload_extensions( $thread_id, $user_id );

                if ( ! in_array( $extension, $extensions, true ) ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are not allowed to upload this file type', 'File Uploader Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            }

            $uuid = wp_generate_uuid4();
            $this->set_subfolder( '/' . date('Y') . '/' . date('m') . '/' . $thread_id . '/' . $uuid );

            do_action( 'better_messages_tus_before_finalize', $meta );

            add_filter( 'upload_dir', array( $this, 'upload_dir' ) );
            add_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10, 2 );

            try {
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';

                $file_array = array(
                    'name'     => $this->limit_filename_bytes( sanitize_file_name( $filename ) ),
                    'type'     => $filetype,
                    'tmp_name' => $part_file,
                    'error'    => 0,
                    'size'     => filesize( $part_file ),
                );

                if ( $is_e2e ) {
                    add_filter( 'wp_check_filetype_and_ext', function( $data ) use ( $meta ) {
                        $data['ext']  = 'enc';
                        $data['type'] = 'application/octet-stream';
                        return $data;
                    }, 10, 1 );
                }

                add_filter( 'intermediate_image_sizes', '__return_empty_array' );
                add_filter( 'big_image_size_threshold', '__return_false' );
                $attachment_id = $this->media_handle( $file_array, true );
                remove_filter( 'big_image_size_threshold', '__return_false' );
                remove_filter( 'intermediate_image_sizes', '__return_empty_array' );

                if ( is_wp_error( $attachment_id ) ) {
                    return $attachment_id;
                }

                add_post_meta( $attachment_id, 'bp-better-messages-attachment', true, true );
                add_post_meta( $attachment_id, 'bp-better-messages-thread-id', $thread_id, true );
                add_post_meta( $attachment_id, 'bp-better-messages-uploader-user-id', $user_id, true );
                add_post_meta( $attachment_id, 'bp-better-messages-upload-time', time(), true );
                add_post_meta( $attachment_id, 'bp-better-messages-original-name', $filename, true );
                add_post_meta( $attachment_id, 'better-messages-waiting-for-message', time(), true );

                if ( $is_e2e && ! empty( $meta['e2e_original_mime'] ) ) {
                    add_post_meta( $attachment_id, 'bm-e2e-original-mime', $meta['e2e_original_mime'], true );
                }

                $this->strip_photo( $attachment_id );

                do_action( 'better_messages_attachment_created', $attachment_id, 'tus' );

                return $attachment_id;
            } finally {
                remove_filter( 'upload_dir', array( $this, 'upload_dir' ) );
                remove_filter( 'upload_mimes', array( $this, 'upload_mimes' ), 10 );

                $this->protect_upload_hierarchy();
                $this->reset_subfolder();
            }
        }

        private function strip_photo( $attachment_id ) {
            $file_path = Better_Messages()->settings['transcodingStripMetadata'] === '1' && wp_attachment_is_image( $attachment_id ) ? get_attached_file( $attachment_id ) : false;

            if ( ! $file_path || ! in_array( get_post_mime_type( $attachment_id ), array( 'image/jpeg', 'image/png' ), true ) ) {
                return;
            }

            $editor = wp_get_image_editor( $file_path );

            if ( is_wp_error( $editor ) ) {
                return;
            }

            if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
                $editor->maybe_exif_rotate();
            }

            $editor->set_quality( 100 );
            $saved = $editor->save( $file_path );

            if ( is_wp_error( $saved ) ) {
                return;
            }

            if ( ! $editor instanceof WP_Image_Editor_GD && class_exists( 'Imagick' ) ) {
                try {
                    $image  = new Imagick( $file_path );
                    $colour = $image->getImageProfiles( 'icc', true );
                    $image->stripImage();

                    if ( ! empty( $colour['icc'] ) ) {
                        $image->profileImage( 'icc', $colour['icc'] );
                    }

                    $image->setImageCompressionQuality( 100 );
                    $image->writeImage( $file_path );
                    $image->clear();
                } catch ( Exception $e ) {
                    error_log( 'Better Messages: the metadata of a photo could not be removed: ' . $e->getMessage() );
                }
            }

            $metadata = wp_get_attachment_metadata( $attachment_id, true );
            $original = empty( $metadata['original_image'] ) ? $file_path : path_join( dirname( $file_path ), $metadata['original_image'] );

            if ( $original !== $file_path ) {
                unset( $metadata['original_image'] );
                wp_update_attachment_metadata( $attachment_id, $metadata );
                wp_delete_file( $original );
            }
        }

        private function parse_tus_metadata( ?string $header ): array {
            $result = array();

            if ( empty( $header ) ) {
                return $result;
            }

            $pairs = explode( ',', $header );
            foreach ( $pairs as $pair ) {
                $pair = trim( $pair );
                $parts = explode( ' ', $pair, 2 );

                $key = trim( $parts[0] );
                $value = isset( $parts[1] ) ? base64_decode( trim( $parts[1] ) ) : '';

                if ( ! empty( $key ) ) {
                    $result[ $key ] = $value;
                }
            }

            return $result;
        }

        private function get_tus_upload_meta( string $upload_id ): ?array {
            if ( ! preg_match( '/^[a-f0-9-]+$/', $upload_id ) ) {
                return null;
            }

            $temp_dir = $this->get_tus_temp_dir();
            $meta_file = trailingslashit( $temp_dir ) . $upload_id . '.json';

            if ( ! file_exists( $meta_file ) ) {
                return null;
            }

            $contents = file_get_contents( $meta_file );
            if ( $contents === false ) {
                return null;
            }

            $meta = json_decode( $contents, true );
            if ( ! is_array( $meta ) ) {
                return null;
            }

            return $meta;
        }

        public function cleanup_stale_uploads() {
            $temp_dir = $this->get_tus_temp_dir();

            if ( ! is_dir( $temp_dir ) ) {
                return;
            }

            $files = @scandir( $temp_dir );
            if ( ! $files ) {
                return;
            }

            foreach ( $files as $file ) {
                if ( ! str_ends_with( $file, '.json' ) ) {
                    continue;
                }

                $meta_file = trailingslashit( $temp_dir ) . $file;
                $contents = @file_get_contents( $meta_file );
                if ( $contents === false ) {
                    continue;
                }

                $meta = json_decode( $contents, true );
                if ( ! is_array( $meta ) || ! isset( $meta['expires_at'] ) ) {
                    continue;
                }

                if ( time() > (int) $meta['expires_at'] ) {
                    $upload_id = pathinfo( $file, PATHINFO_FILENAME );
                    @unlink( $meta_file );
                    @unlink( trailingslashit( $temp_dir ) . $upload_id . '.part' );
                }
            }
        }

        public static function detect_server_capabilities(): array {
            $server_software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? $_SERVER['SERVER_SOFTWARE'] : '';
            $result = array(
                'server'    => 'unknown',
                'available' => array( 'php' ),
            );

            if ( stripos( $server_software, 'LiteSpeed' ) !== false || defined( 'LSCWP_V' ) ) {
                $result['server'] = 'litespeed';
                $result['available'][] = 'litespeed';
                $result['available'][] = 'xsendfile';
                return $result;
            }

            if ( stripos( $server_software, 'Apache' ) !== false || function_exists( 'apache_get_modules' ) ) {
                $result['server'] = 'apache';
                if ( function_exists( 'apache_get_modules' ) ) {
                    $modules = apache_get_modules();
                    if ( in_array( 'mod_xsendfile', $modules, true ) ) {
                        $result['available'][] = 'xsendfile';
                    }
                } else {
                    $result['available'][] = 'xsendfile';
                }
                return $result;
            }

            if ( stripos( $server_software, 'nginx' ) !== false ) {
                $result['server'] = 'nginx';
                $result['available'][] = 'xaccel';
                return $result;
            }

            return $result;
        }

        public static function get_expanded_extensions( $extensions ) {
            $imageFormat = Better_Messages()->settings['transcodingImageFormat'];
            $videoFormat = Better_Messages()->settings['transcodingVideoFormat'];

            $heicExts = array( 'heic', 'heif' );
            if ( ! empty( array_intersect( $extensions, $heicExts ) ) ) {
                $heicTarget = ( $imageFormat !== 'original' ) ? $imageFormat : 'jpeg';
                $heicTargetMap = array(
                    'webp' => array( 'webp' ),
                    'avif' => array( 'avif' ),
                    'jpeg' => array( 'jpg', 'jpeg' ),
                );
                $heicTargets = isset( $heicTargetMap[ $heicTarget ] ) ? $heicTargetMap[ $heicTarget ] : array( 'jpg', 'jpeg' );
                foreach ( $heicTargets as $t ) {
                    if ( ! in_array( $t, $extensions ) ) {
                        $extensions[] = $t;
                    }
                }
            }

            if ( $imageFormat !== 'original' ) {
                $force_accept = array( 'jpg', 'jpeg', 'webp', 'avif' );
                foreach ( $force_accept as $t ) {
                    if ( ! in_array( $t, $extensions ) ) {
                        $extensions[] = $t;
                    }
                }
            }

            if ( $videoFormat !== 'original' ) {
                if ( ! in_array( 'mp4', $extensions ) ) {
                    $extensions[] = 'mp4';
                }
            }

            return $extensions;
        }

        public static function get_ffmpeg_wasm_dir() {
            $upload_dir = wp_upload_dir();
            return $upload_dir['basedir'] . '/better-messages/wasm/ffmpeg';
        }

        public static function get_ffmpeg_wasm_url() {
            $dir = self::get_ffmpeg_wasm_dir();
            if ( ! file_exists( $dir . '/ffmpeg-core.wasm' ) ) {
                return false;
            }

            if ( defined( 'BETTER_MESSAGES_WASM_FALLBACK' ) && BETTER_MESSAGES_WASM_FALLBACK === true ) {
                return admin_url( 'admin-ajax.php' ) . '?action=bm_ffmpeg_wasm&file=';
            }

            $upload_dir = wp_upload_dir();
            return $upload_dir['baseurl'] . '/better-messages/wasm/ffmpeg/';
        }

        public static function is_ffmpeg_installed() {
            $dir = self::get_ffmpeg_wasm_dir();
            return file_exists( $dir . '/ffmpeg-core.wasm' ) && file_exists( $dir . '/ffmpeg-core.js' );
        }

        public static function get_ffmpeg_info() {
            $dir = self::get_ffmpeg_wasm_dir();
            $wasm_file = $dir . '/ffmpeg-core.wasm';
            $size = file_exists( $wasm_file ) ? size_format( filesize( $wasm_file ) ) : '0 B';
            return array( 'size' => $size );
        }

        public function rest_download_ffmpeg( WP_REST_Request $request ) {
            if ( ! function_exists( 'download_url' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            if ( ! function_exists( 'unzip_file' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $version = '0.12.10';
            $zip_url = 'https://www.better-messages.com/downloads/ffmpeg-core-' . $version . '.zip';

            $dir = self::get_ffmpeg_wasm_dir();
            wp_mkdir_p( $dir );

            $tmp_file = download_url( $zip_url, 300 );
            if ( is_wp_error( $tmp_file ) ) {
                return new WP_Error( 'download_failed', $tmp_file->get_error_message(), array( 'status' => 500 ) );
            }

            WP_Filesystem();
            $result = unzip_file( $tmp_file, $dir );
            @unlink( $tmp_file );

            if ( is_wp_error( $result ) ) {
                return new WP_Error( 'extract_failed', $result->get_error_message(), array( 'status' => 500 ) );
            }

            if ( ! file_exists( $dir . '/ffmpeg-core.wasm' ) || ! file_exists( $dir . '/ffmpeg-core.js' ) ) {
                return new WP_Error( 'extract_failed', 'Failed to extract FFmpeg files', array( 'status' => 500 ) );
            }

            self::write_wasm_htaccess( $dir );

            return rest_ensure_response( array(
                'success' => true,
                'version' => $version,
                'size'    => size_format( filesize( $dir . '/ffmpeg-core.wasm' ) ),
            ) );
        }

        public function rest_remove_ffmpeg( WP_REST_Request $request ) {
            $dir = self::get_ffmpeg_wasm_dir();

            $files = array( 'ffmpeg-core.wasm', 'ffmpeg-core.js', 'ffmpeg-core.worker.js', '.htaccess' );
            foreach ( $files as $file ) {
                $path = $dir . '/' . $file;
                if ( file_exists( $path ) ) {
                    @unlink( $path );
                }
            }

            @rmdir( $dir );
            @rmdir( dirname( $dir ) );

            $settings = Better_Messages_Options::instance()->get_stored_settings();
            $settings['transcodingVideoFormat'] = 'original';
            Better_Messages_Options::instance()->update_settings( $settings );

            return rest_ensure_response( array( 'success' => true ) );
        }

        private static function write_wasm_htaccess( $dir ) {
            $htaccess = $dir . '/.htaccess';
            $content  = "<IfModule mod_headers.c>\n";
            $content .= "    <FilesMatch \"\\.wasm$\">\n";
            $content .= "        Header set Content-Type \"application/wasm\"\n";
            $content .= "    </FilesMatch>\n";
            $content .= "    <FilesMatch \"\\.js$\">\n";
            $content .= "        Header set Content-Type \"application/javascript\"\n";
            $content .= "    </FilesMatch>\n";
            $content .= "</IfModule>\n";
            $content .= "\n";
            $content .= "# Fallback for servers without mod_headers\n";
            $content .= "<IfModule mod_mime.c>\n";
            $content .= "    AddType application/wasm .wasm\n";
            $content .= "    AddType application/javascript .js\n";
            $content .= "</IfModule>\n";

            @file_put_contents( $htaccess, $content );
        }

        public static function serve_ffmpeg_wasm() {
            $file = isset( $_GET['file'] ) ? sanitize_file_name( $_GET['file'] ) : '';

            $allowed = array(
                'ffmpeg-core.js'   => 'application/javascript',
                'ffmpeg-core.wasm' => 'application/wasm',
            );

            if ( ! isset( $allowed[ $file ] ) ) {
                wp_die( 'Invalid file', '', array( 'response' => 404 ) );
            }

            $dir  = self::get_ffmpeg_wasm_dir();
            $path = $dir . '/' . $file;

            if ( ! file_exists( $path ) ) {
                wp_die( 'File not found', '', array( 'response' => 404 ) );
            }

            header( 'Content-Type: ' . $allowed[ $file ] );
            header( 'Content-Length: ' . filesize( $path ) );
            header( 'Cache-Control: public, max-age=31536000' );
            readfile( $path );
            exit;
        }

        public static function get_libheif_wasm_url() {
            $is_dev = defined( 'BM_DEV' ) && file_exists( Better_Messages()->path . 'assets/js/modules/transcode/libheif.wasm' );
            $suffix  = $is_dev ? '' : '.min';
            $filename = 'libheif' . $suffix . '.wasm';

            if ( defined( 'BETTER_MESSAGES_WASM_FALLBACK' ) && BETTER_MESSAGES_WASM_FALLBACK === true ) {
                return admin_url( 'admin-ajax.php' ) . '?action=bm_libheif_wasm&file=' . $filename . '&ver=' . rawurlencode( Better_Messages()->version );
            }

            return Better_Messages()->url . 'assets/js/modules/transcode/' . $filename . '?ver=' . rawurlencode( Better_Messages()->version );
        }

        public static function serve_libheif_wasm() {
            $file = isset( $_GET['file'] ) ? sanitize_file_name( $_GET['file'] ) : '';

            $allowed = array(
                'libheif.wasm'     => 'application/wasm',
                'libheif.min.wasm' => 'application/wasm',
            );

            if ( ! isset( $allowed[ $file ] ) ) {
                wp_die( 'Invalid file', '', array( 'response' => 404 ) );
            }

            $path = Better_Messages()->path . 'assets/js/modules/transcode/' . $file;

            if ( ! file_exists( $path ) ) {
                wp_die( 'File not found', '', array( 'response' => 404 ) );
            }

            header( 'Content-Type: ' . $allowed[ $file ] );
            header( 'Content-Length: ' . filesize( $path ) );
            header( 'Cache-Control: public, max-age=31536000' );
            readfile( $path );
            exit;
        }

    }

endif;


function Better_Messages_Files()
{
    return Better_Messages_Files::instance();
}
