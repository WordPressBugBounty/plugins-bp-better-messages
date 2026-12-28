<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_AI_Retry' ) ) {
    class Better_Messages_AI_Retry
    {
        const MAX = 3;

        const KINDS = array( 'rate', 'down', 'empty' );

        const LATE_KINDS = array( 'rate', 'down' );

        const LATE = 'better_messages_ai_late_retry';

        const LATE_DELAY = 180;

        private static $instance = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'message_meta' ), 14, 4 );
            add_action( self::LATE, array( $this, 'late' ), 10, 2 );
        }

        public function kind( $kind, $raw_error )
        {
            $failures = Better_Messages()->ai->failures;
            $kind     = $failures ? (string) $failures->kind_of( (string) $raw_error, (string) $kind ) : (string) $kind;

            if ( ! in_array( $kind, self::KINDS, true ) && 1 === preg_match( '/timed? ?out|interrupted/i', (string) $raw_error ) ) {
                $kind = 'down';
            }

            return $kind;
        }

        public function failed( $bot_id, $message_id, $ai_message_id, $kind, $raw_error )
        {
            $kind = $this->kind( $kind, $raw_error );

            Better_Messages()->functions->update_message_meta( $ai_message_id, 'ai_response_error_kind', $kind );

            $settings = Better_Messages()->settings;

            if ( ! isset( $settings['aiLateRetry'] ) || '1' !== (string) $settings['aiLateRetry'] || ! in_array( $kind, self::LATE_KINDS, true ) ) {
                return;
            }

            if ( ! empty( Better_Messages()->functions->get_message_meta( $message_id, 'ai_late_retried' ) ) ) {
                return;
            }

            $delay = max( 60, (int) apply_filters( 'better_messages_ai_late_retry_delay', self::LATE_DELAY, (int) $bot_id, (int) $message_id ) );

            if ( ! wp_next_scheduled( self::LATE, array( (int) $bot_id, (int) $message_id ) ) ) {
                wp_schedule_single_event( time() + $delay, self::LATE, array( (int) $bot_id, (int) $message_id ) );
            }
        }

        private function tries( $message_id )
        {
            return (int) Better_Messages()->functions->get_message_meta( $message_id, 'ai_retry_count' );
        }

        public function can_retry( $ai_message_id )
        {
            $functions = Better_Messages()->functions;

            if ( empty( $functions->get_message_meta( $ai_message_id, 'ai_response_error' ) ) ) {
                return false;
            }

            if ( ! in_array( (string) $functions->get_message_meta( $ai_message_id, 'ai_response_error_kind' ), self::KINDS, true ) ) {
                return false;
            }

            $message_id = (int) $functions->get_message_meta( $ai_message_id, 'ai_response_for' );

            if ( $message_id <= 0 || (int) $functions->get_message_meta( $message_id, 'ai_response_id' ) !== (int) $ai_message_id ) {
                return false;
            }

            return $this->tries( $message_id ) < (int) apply_filters( 'better_messages_ai_max_retries', self::MAX, (int) $ai_message_id );
        }

        public function message_meta( $meta, $message_id, $thread_id, $content )
        {
            if ( is_array( $meta ) && ! empty( $meta['aiError'] ) && $this->can_retry( (int) $message_id ) ) {
                $meta['aiRetry'] = 1;
            }

            return $meta;
        }

        public function retry( $ai_message_id, $late = false )
        {
            $functions = Better_Messages()->functions;
            $lock      = $functions->lock( 'ai_retry|' . (int) $ai_message_id, 0 );

            if ( $lock === false ) {
                return new WP_Error( 'bm_ai_retry_busy', _x( 'The bot is answering already', 'AI answer', 'bp-better-messages' ), array( 'status' => 409 ) );
            }

            try {
                return $this->ask_again( (int) $ai_message_id, $late );
            } finally {
                $functions->unlock( $lock );
            }
        }

        private function ask_again( $ai_message_id, $late )
        {
            $functions  = Better_Messages()->functions;
            $ai         = Better_Messages()->ai;
            $ai_message = $functions->get_message( (int) $ai_message_id );

            if ( ! $ai_message || (int) $ai_message->sender_id >= 0 || ! $this->can_retry( (int) $ai_message_id ) ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'This answer cannot be tried again', 'AI answer', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $thread_id  = (int) $ai_message->thread_id;
            $bot_id     = (int) $ai->get_bot_id_from_user( (int) $ai_message->sender_id );
            $message_id = (int) $functions->get_message_meta( $ai_message_id, 'ai_response_for' );
            $message    = $functions->get_message( $message_id );

            if ( $bot_id <= 0 || ! $message || (int) $message->thread_id !== $thread_id ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'This answer cannot be tried again', 'AI answer', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $waiting = (int) $functions->get_thread_meta( $thread_id, 'ai_waiting_for_response' );

            if ( $waiting > 0 && time() - $waiting < 5 * MINUTE_IN_SECONDS ) {
                return new WP_Error( 'bm_ai_retry_busy', _x( 'The bot is answering already', 'AI answer', 'bp-better-messages' ), array( 'status' => 409 ) );
            }

            $bot_settings = $ai->get_bot_settings( $bot_id );

            if ( empty( $bot_settings['enabled'] ) || '1' !== (string) $bot_settings['enabled'] ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'This bot is turned off', 'AI answer', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if ( ! Better_Messages_Points_AI_Replies::asks( $message_id, $bot_id ) ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'This answer cannot be tried again', 'AI answer', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $allowed = apply_filters( 'better_messages_ai_retry_allowed', true, $bot_id, $message_id, $ai_message_id, $late );

            if ( is_wp_error( $allowed ) ) {
                Better_Messages_Points_AI_Replies::over( $message_id, $bot_id );

                return $allowed;
            }

            $functions->update_message_meta( $message_id, 'ai_retry_count', $this->tries( $message_id ) + 1 );

            if ( $late ) {
                $functions->update_message_meta( $message_id, 'ai_late_retried', time() );
            }

            $functions->delete_message_meta( $ai_message_id, 'ai_response_error' );
            $functions->delete_message_meta( $ai_message_id, 'ai_response_error_kind' );
            $functions->delete_message_meta( $message_id, 'ai_response_error' );
            $functions->update_message_meta( $ai_message_id, 'ai_response_status', 'retrying' );

            $functions->update_message( array(
                'sender_id'  => (int) $ai_message->sender_id,
                'thread_id'  => $thread_id,
                'message_id' => (int) $ai_message_id,
                'content'    => '<!-- BM-AI -->',
            ) );

            $functions->update_message_meta( $message_id, 'ai_waiting_for_response', time() );
            $functions->update_thread_meta( $thread_id, 'ai_waiting_for_response', time() );

            do_action( 'better_messages_thread_self_update', $thread_id, (int) $message->sender_id );
            do_action( 'better_messages_thread_updated', $thread_id, (int) $message->sender_id );

            if ( ! wp_get_scheduled_event( 'better_messages_ai_bot_ensure_completion', array( $bot_id, $message_id ) ) ) {
                wp_schedule_single_event( time() + 15, 'better_messages_ai_bot_ensure_completion', array( $bot_id, $message_id ) );
            }

            if ( apply_filters( 'better_messages_ai_retry_request', true, $bot_id, $message_id ) ) {
                wp_remote_get( add_query_arg( array(
                    'bot_id'     => $bot_id,
                    'message_id' => $message_id,
                    'secret'     => $ai->get_ai_request_secret(),
                ), $functions->get_rest_api_url() . 'ai/createResponse' ), array( 'blocking' => false, 'timeout' => 0 ) );
            }

            return true;
        }

        public function late( $bot_id, $message_id )
        {
            if ( true !== $this->try_late( $message_id ) ) {
                Better_Messages_Points_AI_Replies::over( $message_id, $bot_id, 'later' );
            }
        }

        private function try_late( $message_id )
        {
            global $wpdb;

            $functions = Better_Messages()->functions;
            $message   = $functions->get_message( (int) $message_id );

            if ( ! $message || ! empty( $functions->get_message_meta( $message_id, 'ai_late_retried' ) ) ) {
                return false;
            }

            $ai_message_id = (int) $functions->get_message_meta( $message_id, 'ai_response_id' );

            if ( $ai_message_id <= 0 || ! $this->can_retry( $ai_message_id ) ) {
                return false;
            }

            $newest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(`id`) FROM `' . bm_get_table( 'messages' ) . '` WHERE `thread_id` = %d', (int) $message->thread_id ) );

            if ( $newest !== $ai_message_id && $newest !== (int) $message_id ) {
                return false;
            }

            return $this->retry( $ai_message_id, true );
        }

        public function rest_api_init()
        {
            register_rest_route( 'better-messages/v1/ai', '/retryResponse/(?P<id>\d+)', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_retry' ),
                'permission_callback' => array( Better_Messages()->api, 'check_thread_access' ),
                'args'                => array(
                    'messageId' => array( 'required' => true, 'validate_callback' => function ( $param ) {
                        return is_numeric( $param );
                    } ),
                ),
            ) );
        }

        public function rest_retry( WP_REST_Request $request )
        {
            $thread_id     = (int) $request->get_param( 'id' );
            $ai_message_id = (int) $request->get_param( 'messageId' );
            $ai_message    = Better_Messages()->functions->get_message( $ai_message_id );

            if ( ! $ai_message || (int) $ai_message->thread_id !== $thread_id ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'This answer cannot be tried again', 'AI answer', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $message_id = (int) Better_Messages()->functions->get_message_meta( $ai_message_id, 'ai_response_for' );
            $message    = $message_id > 0 ? Better_Messages()->functions->get_message( $message_id ) : null;

            if ( ! $message || (int) $message->sender_id !== (int) Better_Messages()->functions->get_current_user_id() ) {
                return new WP_Error( 'bm_ai_retry_refused', _x( 'Only who asked can ask again', 'AI answer', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            $done = $this->retry( $ai_message_id );

            return is_wp_error( $done ) ? $done : array( 'retrying' => true );
        }
    }
}
