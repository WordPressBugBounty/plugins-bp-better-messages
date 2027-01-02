<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Scheduled_Messages' ) ) :

    class Better_Messages_Scheduled_Messages {

        const TASK          = 'better_messages_scheduled_messages';
        const CLAIM_META    = 'better-messages-scheduled';
        const BATCH         = 50;
        const RETRY_SECONDS = 300;
        const STUCK_SECONDS = 600;
        const PREVIEW_BASE  = 900000000000000;

        private $ready = null;

        private $counts = array();

        private $previews = array();

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Scheduled_Messages();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_action( 'init', array( $this, 'register_worker_task' ) );
            add_action( self::TASK, array( $this, 'deliver_due' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_old_rows' ) );

            add_filter( 'better_messages_rest_thread_item', array( $this, 'thread_item' ), 30, 5 );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ), 10, 1 );

            add_action( 'deleted_user', array( $this, 'erase_user' ) );
            add_action( 'better_messages_guest_deleted', array( $this, 'erase_guest' ) );
            add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
            add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
        }

        public function table() {
            return bm_get_table( 'scheduled' );
        }

        public function ready() {
            if ( null === $this->ready ) {
                global $wpdb;

                $table       = $this->table();
                $this->ready = $table && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
            }

            return $this->ready;
        }

        public function blog_id() {
            return (int) get_current_blog_id();
        }

        public function is_enabled() {
            return ( Better_Messages()->settings['scheduledMessages'] ?? '0' ) === '1';
        }

        public function user_allowed( $user_id ) {
            $user_id = (int) $user_id;

            if ( $user_id <= 0 || ! $this->is_enabled() || ! $this->ready() ) {
                return false;
            }

            return Better_Messages()->functions->role_list_allows( 'scheduledRestrictRoles', $user_id );
        }

        public function can_schedule( $thread_id, $user_id ) {
            $thread_id = (int) $thread_id;

            if ( $thread_id <= 0 || ! $this->user_allowed( $user_id ) ) {
                return false;
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id ) ) {
                return false;
            }

            if ( class_exists( 'Better_Messages_Chats' ) && Better_Messages_Chats()->is_ephemeral_thread( $thread_id ) ) {
                return false;
            }

            return (bool) apply_filters( 'better_messages_can_schedule_message', true, $thread_id, (int) $user_id );
        }

        public function min_delay() {
            return max( 60, (int) apply_filters( 'better_messages_scheduled_min_delay', 60 ) );
        }

        public function max_ahead() {
            return max( DAY_IN_SECONDS, (int) apply_filters( 'better_messages_scheduled_max_ahead', YEAR_IN_SECONDS ) );
        }

        public function max_per_user() {
            return max( 1, (int) apply_filters( 'better_messages_scheduled_max_per_user', 100 ) );
        }

        public function overdue_seconds() {
            return max( HOUR_IN_SECONDS, (int) apply_filters( 'better_messages_scheduled_overdue_seconds', DAY_IN_SECONDS ) );
        }

        public function register_worker_task() {
            if ( $this->is_enabled() ) {
                Better_Messages_Worker()->add_task( self::TASK, MINUTE_IN_SECONDS );
            }
        }

        public function script_vars( $vars ) {
            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            if ( $this->user_allowed( $user_id ) ) {
                $vars['scheduleMessages'] = '1';
            }

            return $vars;
        }

        public function thread_item( $thread_item, $thread_id, $thread_type, $personal_data, $user_id ) {
            if ( ! isset( $thread_item['permissions'] ) || ! is_array( $thread_item['permissions'] ) ) {
                return $thread_item;
            }

            $user_id = (int) $user_id;
            $can     = ! empty( $thread_item['permissions']['canReply'] ) && $this->can_schedule( (int) $thread_id, $user_id );

            $thread_item['permissions']['canSchedule'] = $can;

            if ( $user_id > 0 && $this->ready() ) {
                $counts = $this->counts_for_user( $user_id );
                $thread_item['scheduled'] = isset( $counts[ (int) $thread_id ] ) ? $counts[ (int) $thread_id ] : 0;
            }

            return $thread_item;
        }

        public function counts_for_user( $user_id ) {
            global $wpdb;

            $user_id = (int) $user_id;

            if ( ! isset( $this->counts[ $user_id ] ) ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `thread_id`, COUNT(*) AS `total` FROM `{$this->table()}` WHERE `sender_id` = %d AND `blog_id` = %d AND `status` IN ('scheduled','sending','failed') GROUP BY `thread_id`",
                    $user_id, $this->blog_id()
                ) );

                $counts = array();

                foreach ( (array) $rows as $row ) {
                    $counts[ (int) $row->thread_id ] = (int) $row->total;
                }

                $this->counts[ $user_id ] = $counts;
            }

            return $this->counts[ $user_id ];
        }

        public function count_for_thread( $thread_id, $user_id ) {
            global $wpdb;

            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$this->table()}` WHERE `thread_id` = %d AND `sender_id` = %d AND `blog_id` = %d AND `status` IN ('scheduled','sending','failed')",
                $thread_id, $user_id, $this->blog_id()
            ) );
        }

        public function count_waiting( $user_id ) {
            global $wpdb;

            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$this->table()}` WHERE `sender_id` = %d AND `blog_id` = %d AND `status` IN ('scheduled','sending')",
                $user_id, $this->blog_id()
            ) );
        }

        public function get_row( $id ) {
            global $wpdb;

            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `id` = %d", (int) $id ) );
        }


        public function routes() {
            $id_arg = array(
                'id' => array(
                    'validate_callback' => function ( $param ) {
                        return is_numeric( $param );
                    },
                ),
            );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/schedule', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_schedule' ),
                'permission_callback' => array( $this, 'permission' ),
                'args'                => $id_arg,
            ) );

            register_rest_route( 'better-messages/v1', '/scheduled', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_list' ),
                'permission_callback' => array( $this, 'own_permission' ),
            ) );

            register_rest_route( 'better-messages/v1', '/scheduled/(?P<id>\d+)', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_update' ),
                'permission_callback' => array( $this, 'permission' ),
                'args'                => $id_arg,
            ) );

            register_rest_route( 'better-messages/v1', '/scheduled/(?P<id>\d+)/send', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_send_now' ),
                'permission_callback' => array( $this, 'permission' ),
                'args'                => $id_arg,
            ) );

            register_rest_route( 'better-messages/v1', '/scheduled/(?P<id>\d+)/delete', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_delete' ),
                'permission_callback' => array( $this, 'own_permission' ),
                'args'                => $id_arg,
            ) );
        }

        public function permission( WP_REST_Request $request ) {
            $authorized = Better_Messages_Rest_Api()->is_user_authorized( $request );

            if ( $authorized !== true ) {
                return $authorized;
            }

            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            if ( ! $this->user_allowed( $user_id ) ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return true;
        }

        public function own_permission( WP_REST_Request $request ) {
            $authorized = Better_Messages_Rest_Api()->is_user_authorized( $request );

            if ( $authorized !== true ) {
                return $authorized;
            }

            if ( (int) Better_Messages()->functions->get_current_user_id() <= 0 || ! $this->ready() ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return true;
        }

        private function error( $code, $message, $status = 400 ) {
            return new WP_Error( $code, $message, array( 'status' => $status ) );
        }

        private function check_time( $send_at ) {
            $send_at = (int) $send_at;
            $now     = time();

            if ( $send_at < $now + $this->min_delay() - 5 ) {
                return $this->error( 'bm_scheduled_too_soon', _x( 'Choose a time at least one minute from now', 'Scheduled messages', 'bp-better-messages' ) );
            }

            if ( $send_at > $now + $this->max_ahead() ) {
                return $this->error( 'bm_scheduled_too_far', _x( 'Choose a time within one year', 'Scheduled messages', 'bp-better-messages' ) );
            }

            return $send_at;
        }

        private function check_message( $thread_id, $user_id, $content, $raw, $files ) {
            $has_access = Better_Messages()->functions->check_access( $thread_id, $user_id, 'reply' );

            if ( ! $has_access ) {
                return $this->error( 'rest_forbidden', _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ), rest_authorization_required_code() );
            }

            $policy = Better_Messages_Rest_Api()->get_send_policy_errors( $thread_id, $user_id, $has_access );

            if ( ! empty( $policy ) ) {
                return $this->error( 'bm_scheduled_refused', (string) reset( $policy ), 403 );
            }

            if ( trim( wp_strip_all_tags( (string) $content, true ) ) === '' && empty( $files ) && strpos( (string) $content, '<img' ) === false ) {
                return $this->error( 'bm_scheduled_empty', _x( 'The message you were trying to send was empty', 'User tried to send empty message error', 'bp-better-messages' ) );
            }

            $max_length = (int) Better_Messages()->settings['maximumMessageLength'];

            if ( $max_length > 0 && Better_Messages()->functions->message_text_length( $raw ) > $max_length ) {
                return $this->error( 'bm_scheduled_too_long', sprintf(
                    _x( 'Message is too long. Maximum allowed length is %d characters', 'Send message error', 'bp-better-messages' ),
                    $max_length
                ) );
            }

            return true;
        }

        private function own_files( $files, $thread_id, $user_id, $row_id = 0 ) {
            if ( ! is_array( $files ) ) {
                return array();
            }

            $ids = array();

            foreach ( $files as $file_id ) {
                if ( ! is_numeric( $file_id ) ) {
                    continue;
                }

                $file_id = (int) $file_id;

                if ( $file_id <= 0 || get_post_type( $file_id ) !== 'attachment' ) {
                    continue;
                }

                if ( empty( get_post_meta( $file_id, 'bp-better-messages-attachment', true ) ) ) {
                    continue;
                }

                if ( (int) get_post_meta( $file_id, 'bp-better-messages-thread-id', true ) !== (int) $thread_id ) {
                    continue;
                }

                if ( (int) get_post_meta( $file_id, 'bp-better-messages-uploader-user-id', true ) !== (int) $user_id ) {
                    continue;
                }

                if ( ! empty( get_post_meta( $file_id, 'bp-better-messages-message-id', true ) ) ) {
                    continue;
                }

                $claimed = (int) get_post_meta( $file_id, self::CLAIM_META, true );

                if ( $claimed > 0 && $claimed !== (int) $row_id ) {
                    continue;
                }

                $ids[] = $file_id;
            }

            return array_values( array_unique( $ids ) );
        }

        private function claim_files( $file_ids, $row_id ) {
            foreach ( $file_ids as $file_id ) {
                delete_post_meta( $file_id, 'better-messages-waiting-for-message' );
                update_post_meta( $file_id, self::CLAIM_META, (int) $row_id );
            }
        }

        private function release_files( $file_ids ) {
            foreach ( $file_ids as $file_id ) {
                if ( (int) get_post_meta( $file_id, self::CLAIM_META, true ) <= 0 ) {
                    continue;
                }

                delete_post_meta( $file_id, self::CLAIM_META );

                if ( empty( get_post_meta( $file_id, 'bp-better-messages-message-id', true ) ) ) {
                    update_post_meta( $file_id, 'better-messages-waiting-for-message', time() );
                }
            }
        }

        private function row_files( $row ) {
            $files = json_decode( (string) $row->attachments, true );

            return is_array( $files ) ? array_values( array_filter( array_map( 'intval', $files ) ) ) : array();
        }

        private function row_meta( $row ) {
            $meta = json_decode( (string) $row->meta, true );

            return is_array( $meta ) ? $meta : array();
        }

        private function client_meta( $request_meta, $thread_id ) {
            $meta  = Better_Messages()->functions->filter_client_message_meta( is_array( $request_meta ) ? $request_meta : array() );
            $clean = array();

            if ( isset( $meta['reply_to'] ) ) {
                $reply_to = Better_Messages()->functions->get_valid_reply_to( $meta['reply_to'], $thread_id );

                if ( (int) $reply_to > 0 ) {
                    $clean['reply_to'] = (int) $reply_to;
                    $meta['reply_to']  = (int) $reply_to;

                    $quote = Better_Messages_Message_Quotes()->take( $meta, (int) $thread_id, Better_Messages()->functions->get_current_user_id() );

                    if ( $quote && $quote[0] === Better_Messages_Message_Quotes::META ) {
                        $clean['reply_quote'] = array( 'text' => $this->seal( $quote[1]['text'], $thread_id ), 'at' => $quote[1]['at'] );
                    }
                }
            }

            if ( isset( $meta['location'] ) && is_array( $meta['location'] ) ) {
                $clean['location'] = $meta['location'];
            }

            if ( isset( $meta['poll'] ) && is_array( $meta['poll'] ) ) {
                $clean['poll'] = $meta['poll'];
            }

            return $clean;
        }

        public function voice_available() {
            return class_exists( 'BP_Better_Messages_Voice_Messages' );
        }

        private function poll_check( $definition, $thread_id, $user_id ) {
            if ( ! class_exists( 'Better_Messages_Polls' ) || ! function_exists( 'wordplus_polls' ) || null === wordplus_polls() || ! Better_Messages_Polls::instance()->is_enabled() ) {
                return $this->error( 'bm_scheduled_poll', _x( 'You cannot create a poll in this conversation', 'Polls', 'bp-better-messages' ), 403 );
            }

            if ( ! Better_Messages_Polls::instance()->can_create( (int) $thread_id, (int) $user_id ) ) {
                return $this->error( 'bm_scheduled_poll', _x( 'You cannot create a poll in this conversation', 'Polls', 'bp-better-messages' ), 403 );
            }

            $checked = wordplus_polls()->check( $definition );

            if ( is_wp_error( $checked ) ) {
                return $this->error( 'bm_scheduled_poll', $checked->get_error_message() );
            }

            return $checked;
        }

        private function kind_of( $row_or_meta ) {
            $meta = is_object( $row_or_meta ) ? $this->row_meta( $row_or_meta ) : (array) $row_or_meta;

            if ( ! empty( $meta['kind'] ) && in_array( $meta['kind'], array( 'voice', 'video' ), true ) ) {
                return $meta['kind'];
            }

            if ( ! empty( $meta['poll'] ) ) {
                return 'poll';
            }

            if ( ! empty( $meta['location'] ) ) {
                return 'location';
            }

            return 'text';
        }

        private function seal( $content, $thread_id ) {
            return Better_Messages()->encryption->seal_message( (string) $content, (int) $thread_id );
        }

        private function open( $content, $thread_id ) {
            return (string) Better_Messages()->encryption->open_message( (string) $content, (int) $thread_id );
        }

        private function reply_quote( $meta, $thread_id ) {
            if ( empty( $meta['reply_quote']['text'] ) || ! is_string( $meta['reply_quote']['text'] ) ) {
                return null;
            }

            return array( 'text' => $this->open( $meta['reply_quote']['text'], $thread_id ), 'at' => (int) ( $meta['reply_quote']['at'] ?? 0 ) );
        }

        private function agree( $thread_id, $content, $meta, $files ) {
            if ( ! class_exists( 'Better_Messages_Points_Agreements', false ) || ! Better_Messages_Points_Agreements::active() ) {
                return null;
            }

            return Better_Messages_Points_Agreements::review( $thread_id, array(), Better_Messages_Points_Agreements::consent(),
                Better_Messages_Points_AI_Replies::asked( $content, isset( $meta['reply_to'] ) ? (int) $meta['reply_to'] : 0, $thread_id ),
                ! empty( $files ) && ! in_array( isset( $meta['kind'] ) ? $meta['kind'] : '', array( 'voice', 'video' ), true ) );
        }

        public function rest_schedule( WP_REST_Request $request ) {
            global $wpdb;

            $thread_id = (int) $request->get_param( 'id' );
            $user_id   = (int) Better_Messages()->functions->get_current_user_id();

            if ( ! $this->can_schedule( $thread_id, $user_id ) ) {
                return $this->error( 'rest_forbidden', _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ), rest_authorization_required_code() );
            }

            if ( $this->count_waiting( $user_id ) >= $this->max_per_user() ) {
                return $this->error( 'bm_scheduled_limit', sprintf(
                    _x( 'You can have up to %d scheduled messages', 'Scheduled messages', 'bp-better-messages' ),
                    $this->max_per_user()
                ) );
            }

            $send_at = $this->check_time( $request->get_param( 'send_at' ) );

            if ( is_wp_error( $send_at ) ) {
                return $send_at;
            }

            $raw     = (string) $request->get_param( 'message' );
            $content = Better_Messages()->functions->filter_message_content( $raw );
            $files   = $this->own_files( $request->get_param( 'files' ), $thread_id, $user_id );
            $meta    = $this->client_meta( $request->get_param( 'meta' ), $thread_id );
            $kind    = (string) $request->get_param( 'kind' );

            if ( in_array( $kind, array( 'voice', 'video' ), true ) ) {
                if ( ! $this->voice_available() || count( $files ) !== 1 ) {
                    return $this->error( 'bm_scheduled_media', _x( 'Sorry, the message could not be scheduled', 'Scheduled messages', 'bp-better-messages' ) );
                }

                $restrict = $kind === 'voice' ? 'restrictVoiceMessages' : 'restrictVideoMessages';

                if ( Better_Messages()->functions->role_list_restricts( $restrict, $user_id ) ) {
                    return $this->error( 'rest_forbidden', $kind === 'voice'
                        ? _x( 'Sorry, you are not allowed to send voice messages', 'Rest API Error', 'bp-better-messages' )
                        : _x( 'Sorry, you are not allowed to send video messages', 'Rest API Error', 'bp-better-messages' ), 403 );
                }

                $media    = (array) $request->get_param( 'media' );
                $duration = isset( $media['duration'] ) && is_numeric( $media['duration'] ) ? (float) $media['duration'] : 0;

                if ( $kind === 'voice' ) {
                    if ( isset( $media['waveform'] ) && is_array( $media['waveform'] ) ) {
                        update_post_meta( $files[0], 'bm-voice-waveform', array_map( 'floatval', array_slice( $media['waveform'], 0, 200 ) ) );
                    }

                    if ( $duration > 0 ) {
                        update_post_meta( $files[0], 'bm-voice-duration', $duration );
                    }

                    $content = '<!-- BPBM-VOICE-MESSAGE -->';
                } else {
                    if ( $duration > 0 ) {
                        update_post_meta( $files[0], 'bm-video-duration', $duration );
                    }

                    $content = '<!-- BPBM-VIDEO-MESSAGE -->';
                }

                unset( $meta['poll'], $meta['location'] );
                $meta['kind'] = $kind;
                $raw          = '';
            } elseif ( isset( $meta['poll'] ) ) {
                $checked = $this->poll_check( $meta['poll'], $thread_id, $user_id );

                if ( is_wp_error( $checked ) ) {
                    return $checked;
                }

                $raw     = WordPlus_SDK_Polls::label( $checked['question'] );
                $content = Better_Messages_Polls::message_label( $checked['question'] );

                if ( ! empty( $meta['poll']['closesAt'] ) && is_numeric( $meta['poll']['closesAt'] ) ) {
                    $meta['poll_ends_in'] = max( 60, (int) $meta['poll']['closesAt'] - time() );
                }
            }

            if ( in_array( $kind, array( 'voice', 'video' ), true ) ) {
                $check = $this->check_message( $thread_id, $user_id, $content, '', $files );
            } else {
                $check = $this->check_message( $thread_id, $user_id, $content, $raw, $files );
            }

            if ( is_wp_error( $check ) ) {
                return $check;
            }

            $agreed = $this->agree( $thread_id, $content, $meta, $files );

            if ( is_wp_error( $agreed ) ) {
                return $agreed;
            }

            if ( null !== $agreed ) {
                $meta['points_agreed'] = $agreed;
            }

            $now = time();

            $inserted = $wpdb->insert( $this->table(), array(
                'blog_id'     => $this->blog_id(),
                'thread_id'   => $thread_id,
                'sender_id'   => $user_id,
                'message'     => $this->seal( $content, $thread_id ),
                'meta'        => wp_json_encode( $meta ),
                'attachments' => wp_json_encode( $files ),
                'send_at'     => $send_at,
                'next_try'    => $send_at,
                'status'      => 'scheduled',
                'attempts'    => 0,
                'message_id'  => 0,
                'error'       => '',
                'created_at'  => $now,
                'updated_at'  => $now,
            ) );

            if ( ! $inserted ) {
                return $this->error( 'bm_scheduled_failed', _x( 'Sorry, the message could not be scheduled', 'Scheduled messages', 'bp-better-messages' ), 500 );
            }

            $row_id = (int) $wpdb->insert_id;

            $this->claim_files( $files, $row_id );
            $this->changed( $thread_id, $user_id );

            do_action( 'better_messages_message_scheduled', $row_id, $thread_id, $user_id, $send_at );

            return array(
                'result'    => true,
                'scheduled' => $this->rest_item( $this->get_row( $row_id ) ),
                'count'     => $this->count_for_thread( $thread_id, $user_id ),
            );
        }

        public function rest_list( WP_REST_Request $request ) {
            global $wpdb;

            $user_id   = (int) Better_Messages()->functions->get_current_user_id();
            $thread_id = (int) $request->get_param( 'thread_id' );

            $where = $wpdb->prepare( '`sender_id` = %d AND `blog_id` = %d', $user_id, $this->blog_id() );

            if ( $thread_id > 0 ) {
                $where .= $wpdb->prepare( ' AND `thread_id` = %d', $thread_id );
            }

            $rows = $wpdb->get_results( "SELECT * FROM `{$this->table()}` WHERE {$where} AND `status` IN ('scheduled','sending','failed') ORDER BY `send_at` ASC, `id` ASC LIMIT 500" );

            $items      = array();
            $thread_ids = array();

            foreach ( (array) $rows as $row ) {
                $items[]                              = $this->rest_item( $row );
                $thread_ids[ (int) $row->thread_id ] = true;
            }

            $threads = array();

            foreach ( array_keys( $thread_ids ) as $id ) {
                $threads[] = array(
                    'thread_id' => (int) $id,
                    'title'     => $this->thread_title( (int) $id, $user_id ),
                );
            }

            return array(
                'scheduled' => $items,
                'threads'   => $threads,
            );
        }

        private function thread_title( $thread_id, $user_id ) {
            $subject = Better_Messages()->functions->remove_re( Better_Messages()->functions->get_thread_subject( $thread_id ) );

            if ( trim( (string) $subject ) !== '' ) {
                return html_entity_decode( (string) $subject, ENT_QUOTES );
            }

            $names = array();

            foreach ( array_slice( Better_Messages()->functions->get_recipients_ids( $thread_id ), 0, 4 ) as $member_id ) {
                if ( (int) $member_id === (int) $user_id ) {
                    continue;
                }

                $names[] = html_entity_decode( wp_strip_all_tags( Better_Messages()->functions->get_name( (int) $member_id ) ), ENT_QUOTES );
            }

            return implode( ', ', $names );
        }

        public function rest_item( $row ) {
            if ( ! $row ) {
                return null;
            }

            $content = $this->open( $row->message, (int) $row->thread_id );
            $meta    = $this->row_meta( $row );
            $kind    = $this->kind_of( $row );
            $item    = array(
                'id'        => (int) $row->id,
                'thread_id' => (int) $row->thread_id,
                'message'   => (string) $content,
                'send_at'   => (int) $row->send_at,
                'status'    => $row->status === 'failed' ? 'failed' : 'scheduled',
                'error'     => (string) $row->error,
                'kind'      => $kind,
                'preview'   => $this->preview( $row, $content ),
            );

            if ( $kind === 'poll' && isset( $meta['poll'] ) && is_array( $meta['poll'] ) ) {
                $item['poll']   = $meta['poll'];
                $item['endsIn'] = isset( $meta['poll_ends_in'] ) ? (int) $meta['poll_ends_in'] : 0;
            }

            return $item;
        }

        public function preview_id( $row ) {
            return self::PREVIEW_BASE + (int) $row->id;
        }

        private function preview_meta_map( $row ) {
            $meta  = $this->row_meta( $row );
            $kind  = $this->kind_of( $row );
            $files = $this->row_files( $row );
            $map   = array();

            if ( ( $kind === 'voice' || $kind === 'video' ) && ! empty( $files ) ) {
                $map[ $kind === 'voice' ? 'bpbm_voice_messages' : 'bpbm_video_messages' ] = (int) $files[0];
            } elseif ( ! empty( $files ) ) {
                $attachments = array();

                foreach ( $files as $file_id ) {
                    $attachments[ $file_id ] = wp_get_attachment_url( $file_id );
                }

                $map['attachments'] = $attachments;
            }

            if ( ! empty( $files ) && Better_Messages()->network->is_active() ) {
                $map[ Better_Messages_Network::FILES_SITE ] = get_current_blog_id();
            }

            if ( ! empty( $meta['reply_to'] ) ) {
                $map['reply_to'] = (int) $meta['reply_to'];
            }

            $quote = $this->reply_quote( $meta, $row->thread_id );

            if ( $quote ) {
                $map['reply_quote'] = $quote;
            }

            if ( ! empty( $meta['location'] ) ) {
                $map['location'] = $meta['location'];
            }

            if ( ! empty( $meta['cache'] ) && is_array( $meta['cache'] ) ) {
                $map += $meta['cache'];
            }

            return $map;
        }

        public function preview_meta_read( $check, $object_id, $meta_key, $single ) {
            if ( ! isset( $this->previews[ (int) $object_id ] ) ) {
                return $check;
            }

            $map = $this->previews[ (int) $object_id ]['meta'];

            if ( $meta_key === '' || $meta_key === null ) {
                $all = array();

                foreach ( $map as $key => $value ) {
                    $all[ $key ] = array( $value );
                }

                return $all;
            }

            if ( array_key_exists( $meta_key, $map ) ) {
                return array( $map[ $meta_key ] );
            }

            return $single ? array( '' ) : array();
        }

        public function preview_meta_write( $check, $object_id, $meta_key, $meta_value = null ) {
            if ( ! isset( $this->previews[ (int) $object_id ] ) ) {
                return $check;
            }

            if ( strpos( (string) $meta_key, 'url_info_' ) === 0 || strpos( (string) $meta_key, 'media_info_' ) === 0 ) {
                $this->previews[ (int) $object_id ]['meta'][ $meta_key ]  = $meta_value;
                $this->previews[ (int) $object_id ]['cache'][ $meta_key ] = $meta_value;
            }

            return true;
        }

        private function preview( $row, $content ) {
            global $wpdb;

            $id        = $this->preview_id( $row );
            $thread_id = (int) $row->thread_id;
            $sender_id = (int) $row->sender_id;

            $this->previews[ $id ] = array( 'meta' => $this->preview_meta_map( $row ), 'cache' => array() );

            add_filter( 'get_bm_message_metadata', array( $this, 'preview_meta_read' ), 1, 4 );
            add_filter( 'update_bm_message_metadata', array( $this, 'preview_meta_write' ), 1, 4 );
            add_filter( 'add_bm_message_metadata', array( $this, 'preview_meta_write' ), 1, 4 );
            add_filter( 'delete_bm_message_metadata', array( $this, 'preview_meta_write' ), 1, 4 );

            try {
                $meta = Better_Messages()->network->message_meta( $id, $thread_id, $content );
                $html = Better_Messages()->functions->format_message( $content, $id, 'stack', $sender_id );
            } finally {
                remove_filter( 'get_bm_message_metadata', array( $this, 'preview_meta_read' ), 1 );
                remove_filter( 'update_bm_message_metadata', array( $this, 'preview_meta_write' ), 1 );
                remove_filter( 'add_bm_message_metadata', array( $this, 'preview_meta_write' ), 1 );
                remove_filter( 'delete_bm_message_metadata', array( $this, 'preview_meta_write' ), 1 );

                $cache = $this->previews[ $id ]['cache'];
                unset( $this->previews[ $id ] );

                if ( ! empty( $cache ) ) {
                    $stored          = $this->row_meta( $row );
                    $stored['cache'] = array_merge( isset( $stored['cache'] ) && is_array( $stored['cache'] ) ? $stored['cache'] : array(), $cache );
                    $wpdb->update( $this->table(), array( 'meta' => wp_json_encode( $stored ) ), array( 'id' => (int) $row->id ) );
                }
            }

            $at = (int) $row->send_at * 10000;

            return array(
                'thread_id'  => $thread_id,
                'sender_id'  => $sender_id,
                'message'    => (string) $html,
                'created_at' => $at,
                'updated_at' => $at,
                'favorited'  => 0,
                'meta'       => empty( $meta ) ? (object) array() : $meta,
            );
        }

        private function own_row( WP_REST_Request $request ) {
            $row     = $this->get_row( (int) $request->get_param( 'id' ) );
            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            if ( ! $row || (int) $row->sender_id !== $user_id || (int) $row->blog_id !== $this->blog_id() || ! in_array( $row->status, array( 'scheduled', 'failed' ), true ) ) {
                return $this->error( 'rest_not_found', _x( 'Message not found', 'Rest API Error', 'bp-better-messages' ), 404 );
            }

            return $row;
        }

        public function rest_update( WP_REST_Request $request ) {
            global $wpdb;

            $row = $this->own_row( $request );

            if ( is_wp_error( $row ) ) {
                return $row;
            }

            $thread_id = (int) $row->thread_id;
            $user_id   = (int) $row->sender_id;

            if ( ! $this->can_schedule( $thread_id, $user_id ) ) {
                return $this->error( 'rest_forbidden', _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ), rest_authorization_required_code() );
            }

            $update = array( 'updated_at' => time() );

            if ( $request->has_param( 'send_at' ) ) {
                $send_at = $this->check_time( $request->get_param( 'send_at' ) );

                if ( is_wp_error( $send_at ) ) {
                    return $send_at;
                }

                $update['send_at']  = $send_at;
                $update['next_try'] = $send_at;
                $update['status']   = 'scheduled';
                $update['attempts'] = 0;
                $update['error']    = '';
            }

            $files = $this->row_files( $row );

            if ( $request->has_param( 'message' ) && $this->kind_of( $row ) !== 'text' && $this->kind_of( $row ) !== 'location' ) {
                return $this->error( 'bm_scheduled_no_edit', _x( 'Only the time of this message can be changed', 'Scheduled messages', 'bp-better-messages' ) );
            }

            if ( $request->has_param( 'message' ) ) {
                $raw     = (string) $request->get_param( 'message' );
                $content = Better_Messages()->functions->filter_message_content( $raw );
            } else {
                $content = $this->open( $row->message, $thread_id );
                $raw     = $content;
            }

            $check = $this->check_message( $thread_id, $user_id, $content, $raw, $files );

            if ( is_wp_error( $check ) ) {
                return $check;
            }

            $update['message'] = $this->seal( $content, $thread_id );

            $meta = $this->row_meta( $row );

            if ( class_exists( 'Better_Messages_Points_Agreements', false ) && ( ! isset( $meta['points_agreed'] ) || Better_Messages_Points_Agreements::consent() !== '' ) ) {
                $agreed = $this->agree( $thread_id, $content, $meta, $files );

                if ( is_wp_error( $agreed ) ) {
                    return $agreed;
                }

                if ( null !== $agreed ) {
                    $meta['points_agreed'] = $agreed;
                    $update['meta']        = wp_json_encode( $meta );
                }
            }

            $claimed = $wpdb->update( $this->table(), $update, array( 'id' => (int) $row->id, 'status' => $row->status ) );

            if ( ! $claimed ) {
                return $this->error( 'rest_not_found', _x( 'Message not found', 'Rest API Error', 'bp-better-messages' ), 404 );
            }

            $this->changed( $thread_id, $user_id );

            return array(
                'result'    => true,
                'scheduled' => $this->rest_item( $this->get_row( (int) $row->id ) ),
                'count'     => $this->count_for_thread( $thread_id, $user_id ),
            );
        }

        public function rest_send_now( WP_REST_Request $request ) {
            global $wpdb;

            $row = $this->own_row( $request );

            if ( is_wp_error( $row ) ) {
                return $row;
            }

            $claimed = $wpdb->query( $wpdb->prepare(
                "UPDATE `{$this->table()}` SET `status` = 'sending', `updated_at` = %d WHERE `id` = %d AND `status` = %s",
                time(), (int) $row->id, $row->status
            ) );

            if ( ! $claimed ) {
                return $this->error( 'rest_not_found', _x( 'Message not found', 'Rest API Error', 'bp-better-messages' ), 404 );
            }

            $result = $this->deliver( $this->get_row( (int) $row->id ), true );

            if ( is_wp_error( $result ) ) {
                return $result;
            }

            return array(
                'result'     => true,
                'message_id' => (int) $result,
                'thread_id'  => (int) $row->thread_id,
                'count'      => $this->count_for_thread( (int) $row->thread_id, (int) $row->sender_id ),
            );
        }

        public function rest_delete( WP_REST_Request $request ) {
            $row = $this->own_row( $request );

            if ( is_wp_error( $row ) ) {
                return $row;
            }

            $this->delete_row( $row );

            return array(
                'result' => true,
                'count'  => $this->count_for_thread( (int) $row->thread_id, (int) $row->sender_id ),
            );
        }

        private function delete_row( $row, $notify = true ) {
            global $wpdb;

            $deleted = $wpdb->delete( $this->table(), array( 'id' => (int) $row->id ) );

            if ( $deleted ) {
                $this->release_files( $this->row_files( $row ) );

                if ( $notify ) {
                    $this->changed( (int) $row->thread_id, (int) $row->sender_id );
                }
            }

            return (bool) $deleted;
        }

        private function changed( $thread_id, $user_id ) {
            unset( $this->counts[ (int) $user_id ] );
            do_action( 'better_messages_thread_self_update', (int) $thread_id, (int) $user_id );
        }


        public function deliver_due() {
            global $wpdb;

            if ( ! $this->is_enabled() || ! $this->ready() ) {
                return;
            }

            $now = time();

            $stuck = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `status` = 'sending' AND `blog_id` = %d AND `updated_at` < %d LIMIT 20",
                $this->blog_id(), $now - self::STUCK_SECONDS
            ) );

            foreach ( (array) $stuck as $row ) {
                $this->recover( $row );
            }

            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `{$this->table()}` WHERE `status` = 'scheduled' AND `blog_id` = %d AND `next_try` <= %d ORDER BY `next_try` ASC, `id` ASC LIMIT %d",
                $this->blog_id(), $now, self::BATCH
            ) );

            $started = microtime( true );

            foreach ( $ids as $id ) {
                $claimed = $wpdb->query( $wpdb->prepare(
                    "UPDATE `{$this->table()}` SET `status` = 'sending', `updated_at` = %d WHERE `id` = %d AND `status` = 'scheduled'",
                    time(), (int) $id
                ) );

                if ( ! $claimed ) {
                    continue;
                }

                $this->deliver( $this->get_row( (int) $id ), false );

                if ( microtime( true ) - $started > 30 ) {
                    Better_Messages_Worker()->run_soon( self::TASK );
                    return;
                }
            }

            if ( count( $ids ) >= self::BATCH ) {
                Better_Messages_Worker()->run_soon( self::TASK );
            }
        }

        private function recover( $row ) {
            global $wpdb;

            $message_id = (int) $wpdb->get_var( $wpdb->prepare(
                'SELECT `bm_message_id` FROM `' . bm_get_table( 'meta' ) . "` WHERE `meta_key` = 'scheduled_id' AND `meta_value` = %s LIMIT 1",
                (string) (int) $row->id
            ) );

            if ( $message_id > 0 ) {
                $wpdb->update( $this->table(), array( 'status' => 'sent', 'message_id' => $message_id, 'updated_at' => time() ), array( 'id' => (int) $row->id ) );
                $this->changed( (int) $row->thread_id, (int) $row->sender_id );
                return;
            }

            if ( (int) $row->attempts >= 5 ) {
                $this->fail( $row, 'not_sent' );
                return;
            }

            $wpdb->update( $this->table(), array(
                'status'     => 'scheduled',
                'attempts'   => (int) $row->attempts + 1,
                'next_try'   => time(),
                'updated_at' => time(),
            ), array( 'id' => (int) $row->id ) );
        }

        private function fail( $row, $code ) {
            global $wpdb;

            $wpdb->update( $this->table(), array(
                'status'     => 'failed',
                'error'      => substr( sanitize_key( $code ), 0, 60 ),
                'updated_at' => time(),
            ), array( 'id' => (int) $row->id ) );

            $this->changed( (int) $row->thread_id, (int) $row->sender_id );

            do_action( 'better_messages_scheduled_message_failed', (int) $row->id, (int) $row->thread_id, (int) $row->sender_id, $code );
        }

        private function retry( $row, $code ) {
            global $wpdb;

            if ( time() - (int) $row->send_at > $this->overdue_seconds() || (int) $row->attempts >= 300 ) {
                $this->fail( $row, $code );
                return;
            }

            $wpdb->update( $this->table(), array(
                'status'     => 'scheduled',
                'attempts'   => (int) $row->attempts + 1,
                'next_try'   => time() + self::RETRY_SECONDS,
                'error'      => substr( sanitize_key( $code ), 0, 60 ),
                'updated_at' => time(),
            ), array( 'id' => (int) $row->id ) );
        }

        public function deliver( $row, $now ) {
            global $wpdb;

            if ( ! $row || $row->status !== 'sending' ) {
                return new WP_Error( 'rest_not_found', _x( 'Message not found', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $thread_id = (int) $row->thread_id;
            $user_id   = (int) $row->sender_id;

            $refuse = function ( $code, $message, $passing = false ) use ( $row, $now ) {
                if ( $now ) {
                    global $wpdb;
                    $wpdb->update( $this->table(), array( 'status' => $row->status === 'sending' ? 'scheduled' : $row->status, 'updated_at' => time() ), array( 'id' => (int) $row->id, 'status' => 'sending' ) );

                    if ( (int) $row->send_at <= time() || ! $passing ) {
                        $this->fail( $row, $code );
                    }

                    return new WP_Error( 'bm_scheduled_' . $code, $message, array( 'status' => 403 ) );
                }

                if ( $passing ) {
                    $this->retry( $row, $code );
                } else {
                    $this->fail( $row, $code );
                }

                return new WP_Error( 'bm_scheduled_' . $code, $message, array( 'status' => 403 ) );
            };

            if ( ! $now && time() - (int) $row->send_at > $this->overdue_seconds() ) {
                return $refuse( 'overdue', _x( 'The message was not sent on time', 'Scheduled messages', 'bp-better-messages' ) );
            }

            if ( ! Better_Messages()->functions->is_valid_user_id( $user_id ) ) {
                return $refuse( 'no_sender', _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ) );
            }

            $thread_exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . bm_get_table( 'threads' ) . '` WHERE `id` = %d', $thread_id ) );

            if ( $thread_exists === 0 ) {
                return $refuse( 'thread_deleted', _x( 'This conversation was deleted', 'Scheduled messages', 'bp-better-messages' ) );
            }

            $previous_user = get_current_user_id();
            wp_set_current_user( $user_id );

            try {
                if ( ! $this->user_allowed( $user_id ) || ! $this->can_schedule( $thread_id, $user_id ) ) {
                    return $refuse( 'not_allowed', _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ) );
                }

                $has_access = Better_Messages()->functions->check_access( $thread_id, $user_id, 'reply' );

                if ( ! $has_access ) {
                    $code = Better_Messages()->functions->is_thread_participant( $user_id, $thread_id ) || Better_Messages()->functions->get_thread_type( $thread_id ) === 'chat-room' ? 'no_access' : 'not_member';

                    return $refuse( $code, _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ) );
                }

                $policy = Better_Messages_Rest_Api()->get_send_policy_errors( $thread_id, $user_id, $has_access );

                if ( ! empty( $policy ) ) {
                    return $refuse( 'refused', (string) reset( $policy ) );
                }

                $kind    = $this->kind_of( $row );
                $media   = in_array( $kind, array( 'voice', 'video' ), true );
                $content = $this->open( $row->message, $thread_id );

                if ( ! $media ) {
                    $content = apply_filters( 'better_messages_send_message_content', $content, $content, $thread_id );
                }

                $files = array();

                foreach ( $this->row_files( $row ) as $file_id ) {
                    if ( get_post_type( $file_id ) === 'attachment' ) {
                        $files[] = $file_id;
                    }
                }

                if ( trim( (string) $content ) === '' ) {
                    $content = empty( $files ) ? '' : '<!-- BM-ONLY-FILES -->';
                } elseif ( $content === '0' ) {
                    $content .= ' ';
                }

                if ( $content === '' ) {
                    return $refuse( 'empty', _x( 'The message you were trying to send was empty', 'User tried to send empty message error', 'bp-better-messages' ) );
                }

                $group_id = Better_Messages()->functions->get_thread_meta( $thread_id, 'group_id' );

                $meta                 = $this->row_meta( $row );
                $meta['scheduled_id'] = (int) $row->id;
                $agreed               = (int) ( $meta['points_agreed'] ?? 0 );
                unset( $meta['kind'], $meta['cache'], $meta['points_agreed'] );

                if ( $media ) {
                    if ( empty( $files ) || ! $this->voice_available() ) {
                        return $refuse( 'not_sent', _x( 'Sorry, the message could not be sent', 'Scheduled messages', 'bp-better-messages' ) );
                    }

                    $meta[ $kind === 'voice' ? 'bpbm_voice_messages' : 'bpbm_video_messages' ] = (int) $files[0];
                }

                if ( isset( $meta['poll'] ) && is_array( $meta['poll'] ) && isset( $meta['poll_ends_in'] ) ) {
                    $meta['poll']['closesAt'] = time() + (int) $meta['poll_ends_in'];
                }

                unset( $meta['poll_ends_in'] );

                if ( isset( $meta['reply_to'] ) ) {
                    $meta['reply_to'] = (int) Better_Messages()->functions->get_valid_reply_to( $meta['reply_to'], $thread_id );

                    if ( $meta['reply_to'] <= 0 ) {
                        unset( $meta['reply_to'] );
                    }
                }

                $meta['reply_quote'] = $this->reply_quote( $meta, $thread_id );

                $args = array(
                    'sender_id'    => $user_id,
                    'content'      => $content,
                    'thread_id'    => $thread_id,
                    'is_pending'   => (int) Better_Messages()->moderation->is_moderation_enabled( $user_id, $thread_id, false ),
                    'return'       => 'message_id',
                    'group_thread' => ! empty( $group_id ),
                    'error_type'   => 'wp_error',
                    'meta_data'    => $meta,
                    'reply_quote_checked' => true,
                );

                if ( ! empty( $files ) && ! $media ) {
                    $args['attachments'] = $files;
                }

                $args['points_agreed'] = $agreed;

                $errors = array();

                Better_Messages()->functions->before_message_send_filter( $args, $errors );

                if ( ! empty( $errors ) ) {
                    $keys = array_keys( $errors );
                    $why = count( $errors ) === 1 ? array( 'restrictRateLimitReply' => 'rate_limit', 'chat_minutes_unread' => 'points_unavailable' )[ $keys[0] ] ?? '' : '';

                    return $refuse( $why ? $why : 'refused', (string) reset( $errors ), '' !== $why );
                }

                foreach ( $files as $file_id ) {
                    delete_post_meta( $file_id, self::CLAIM_META );
                    update_post_meta( $file_id, 'bp-better-messages-upload-time', time() );
                }

                $message_id = Better_Messages()->functions->new_message( $args );

                if ( is_wp_error( $message_id ) || ! $message_id ) {
                    $this->claim_files( $files, (int) $row->id );

                    $why = is_wp_error( $message_id ) ? (string) $message_id->get_error_code() : '';

                    if ( strpos( $why, 'points_' ) === 0 ) {
                        return $refuse( $why, $message_id->get_error_message(), $why === 'points_unavailable' );
                    }

                    return $refuse( 'refused', is_wp_error( $message_id ) ? $message_id->get_error_message() : _x( 'Sorry, the message could not be sent', 'Scheduled messages', 'bp-better-messages' ) );
                }

                if ( $media ) {
                    add_post_meta( (int) $files[0], 'bp-better-messages-message-id', (int) $message_id, true );
                    delete_post_meta( (int) $files[0], 'better-messages-waiting-for-message' );
                }

                if ( $now ) {
                    Better_Messages()->functions->messages_mark_thread_read( $thread_id, $user_id );
                }

                $wpdb->update( $this->table(), array(
                    'status'     => 'sent',
                    'message_id' => (int) $message_id,
                    'error'      => '',
                    'updated_at' => time(),
                ), array( 'id' => (int) $row->id ) );

                $this->changed( $thread_id, $user_id );

                do_action( 'better_messages_scheduled_message_sent', (int) $row->id, (int) $message_id, $thread_id, $user_id );

                return (int) $message_id;
            } finally {
                wp_set_current_user( $previous_user );
            }
        }


        public function clean_old_rows() {
            global $wpdb;

            if ( ! $this->ready() ) {
                return;
            }

            $wpdb->query( $wpdb->prepare(
                "DELETE FROM `{$this->table()}` WHERE `status` = 'sent' AND `updated_at` < %d LIMIT 500",
                time() - WEEK_IN_SECONDS
            ) );

            $failed = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `status` = 'failed' AND `updated_at` < %d LIMIT 100",
                time() - 30 * DAY_IN_SECONDS
            ) );

            foreach ( (array) $failed as $row ) {
                $switched = is_multisite() && (int) $row->blog_id !== $this->blog_id() && switch_to_blog( (int) $row->blog_id );
                $this->delete_row( $row, false );

                if ( $switched ) {
                    restore_current_blog();
                }
            }
        }

        private function delete_user_rows( $user_id ) {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `sender_id` = %d", (int) $user_id ) );
            $count = 0;

            foreach ( (array) $rows as $row ) {
                if ( $row->status === 'sent' ) {
                    $wpdb->delete( $this->table(), array( 'id' => (int) $row->id ) );
                    continue;
                }

                $files    = $this->row_files( $row );
                $switched = is_multisite() && (int) $row->blog_id !== $this->blog_id() && switch_to_blog( (int) $row->blog_id );

                if ( $this->delete_row( $row, false ) ) {
                    $count++;

                    foreach ( $files as $file_id ) {
                        wp_delete_attachment( $file_id, true );
                    }
                }

                if ( $switched ) {
                    restore_current_blog();
                }
            }

            return $count;
        }

        public function erase_user( $user_id ) {
            $this->delete_user_rows( (int) $user_id );
        }

        public function erase_guest( $guest_id ) {
            $this->delete_user_rows( -1 * abs( (int) $guest_id ) );
        }

        public function register_exporter( $exporters ) {
            $exporters['better-messages-scheduled'] = array(
                'exporter_friendly_name' => _x( 'Scheduled messages', 'Scheduled messages', 'bp-better-messages' ),
                'callback'               => array( $this, 'export_personal_data' ),
            );

            return $exporters;
        }

        public function register_eraser( $erasers ) {
            $erasers['better-messages-scheduled'] = array(
                'eraser_friendly_name' => _x( 'Scheduled messages', 'Scheduled messages', 'bp-better-messages' ),
                'callback'             => array( $this, 'erase_personal_data' ),
            );

            return $erasers;
        }

        public function export_personal_data( $email_address, $page = 1 ) {
            global $wpdb;

            $user = get_user_by( 'email', $email_address );

            if ( ! $user || ! $this->ready() ) {
                return array( 'data' => array(), 'done' => true );
            }

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `sender_id` = %d AND `status` IN ('scheduled','sending','failed') ORDER BY `id` ASC",
                (int) $user->ID
            ) );

            $data = array();

            foreach ( (array) $rows as $row ) {
                $data[] = array(
                    'group_id'    => 'better-messages-scheduled',
                    'group_label' => _x( 'Scheduled messages', 'Scheduled messages', 'bp-better-messages' ),
                    'item_id'     => 'bm-scheduled-' . (int) $row->id,
                    'data'        => array(
                        array( 'name' => _x( 'Conversation', 'Scheduled messages', 'bp-better-messages' ), 'value' => (int) $row->thread_id ),
                        array( 'name' => _x( 'Message', 'Scheduled messages', 'bp-better-messages' ), 'value' => wp_strip_all_tags( $this->open( $row->message, (int) $row->thread_id ) ) ),
                        array( 'name' => _x( 'Send at', 'Scheduled messages', 'bp-better-messages' ), 'value' => gmdate( 'Y-m-d H:i:s', (int) $row->send_at ) . ' UTC' ),
                    ),
                );
            }

            return array( 'data' => $data, 'done' => true );
        }

        public function erase_personal_data( $email_address, $page = 1 ) {
            $user    = get_user_by( 'email', $email_address );
            $removed = $user ? $this->delete_user_rows( (int) $user->ID ) : 0;

            return array(
                'items_removed'  => $removed > 0,
                'items_retained' => false,
                'messages'       => array(),
                'done'           => true,
            );
        }
    }

endif;

function Better_Messages_Scheduled_Messages() {
    return Better_Messages_Scheduled_Messages::instance();
}
