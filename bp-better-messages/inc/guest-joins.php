<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Guest_Joins' ) ) {
    class Better_Messages_Guest_Joins
    {
        const BECAME = 'became';

        const MOVES     = 'moves';
        const MOVES_FOR = 2 * MINUTE_IN_SECONDS;

        const CALL_COOKIE = 'bm_guest_call';

        const LEAVES = 'better_messages_joined_guest_leaves';
        const LONGEST_CALL = 12 * HOUR_IN_SECONDS;

        const FRESH = 10 * MINUTE_IN_SECONDS;

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new self();
            }

            return $instance;
        }

        private function __construct()
        {
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_action( self::LEAVES, array( $this, 'leaves' ) );
            add_filter( 'rest_request_after_callbacks', array( $this, 'answers' ), 10, 3 );
            add_action( 'wordplus_joined', array( $this, 'joined' ), 10, 2 );
            add_filter( 'wordplus_join_may', array( $this, 'may' ), 10, 2 );
            add_filter( 'wordplus_join_holds', array( $this, 'holds' ), 10, 2 );
            add_filter( 'wordplus_join_question_comes', array( $this, 'question_comes' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ) );
            add_action( 'wordplus_join_disowned', array( $this, 'disowned' ) );
            add_action( 'wordplus_join_taken_over', array( $this, 'taken_over' ) );
            add_action( 'wp_login', array( $this, 'let_back' ), 10, 2 );
            add_filter( 'better_messages_guest_display_name', array( $this, 'display_name' ), 20, 2 );
        }

        public function joined( $user_id, $guest_id )
        {
            if ( (int) $guest_id < 0 && Better_Messages()->guests->get_guest_user( (int) $guest_id ) && Better_Messages()->guests->is_guest_of_visitor( $guest_id ) ) {
                Better_Messages_Profiles()->carry_restrictions( (int) $guest_id, (int) $user_id, true );
            }
        }

        public function moves( $guest_id )
        {
            Better_Messages()->guests->update_guest_meta( -1 * abs( (int) $guest_id ), self::MOVES, time() );
        }

        public function answers( $answer, $handler, $request )
        {
            $guests = Better_Messages()->guests;
            $guest  = $guests->authenticated_guest_id();

            if ( $guest >= 0 || is_user_logged_in() || 0 !== strpos( $request->get_route(), '/better-messages/v1/' ) || ! $this->closes( $answer ) ) {
                return $answer;
            }

            $is_member = $this->member_of( $guest ) > 0;

            if ( ! $is_member && (int) $guests->get_guest_meta( $guest, self::MOVES ) < time() - self::MOVES_FOR ) {
                return $answer;
            }

            return self::asks_as_member( $is_member );
        }

        public static function asks_as_member( $is_member = true )
        {
            return new WP_Error( 'guest_became_member', _x( 'Guest authorization failed', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 401, 'is_member' => (bool) $is_member ) );
        }

        private function closes( $answer )
        {
            if ( is_wp_error( $answer ) ) {
                return in_array( $answer->get_error_code(), array( 'rest_thread_forbidden', 'rest_thread_not_exists' ), true );
            }

            $said = $answer instanceof WP_REST_Response ? $answer->get_data() : $answer;

            return is_array( $said ) && ( ! empty( $said['missedThreads'] ) || ! empty( $said['deletedThreads'] ) );
        }

        public function became( $guest_id, $user_id )
        {
            $guest_id = -1 * abs( (int) $guest_id );
            $guests   = Better_Messages()->guests;

            $guests->update_guest_meta( $guest_id, self::BECAME, (int) $user_id );

            if ( ! empty( $_COOKIE[ self::CALL_COOKIE ] ) ) {
                wp_schedule_single_event( time() + self::LONGEST_CALL, self::LEAVES, array( $guest_id ) );

                return;
            }

            $guests->delete_guest_user( $guest_id, true );
        }

        public function member_of( $guest_id )
        {
            $guest_id = (int) $guest_id;

            if ( $guest_id >= 0 ) {
                return 0;
            }

            $member = (int) Better_Messages()->guests->get_guest_meta( $guest_id, self::BECAME );

            return $member > 0 && get_userdata( $member ) ? $member : 0;
        }

        public function in_call_as( $user_id, $as )
        {
            return is_numeric( $as ) && (int) $as < 0 && (int) $user_id > 0 && $this->member_of( (int) $as ) === (int) $user_id ? (int) $as : (int) $user_id;
        }

        public function leaves( $guest_id )
        {
            wp_clear_scheduled_hook( self::LEAVES, array( (int) $guest_id ) );

            if ( $this->member_of( $guest_id ) > 0 ) {
                Better_Messages()->guests->delete_guest_user( (int) $guest_id, true );
            }
        }

        public function display_name( $name, $user_id )
        {
            if ( '' !== (string) $name && null !== $name ) {
                return $name;
            }

            $member = $this->member_of( $user_id );

            return $member > 0 ? Better_Messages()->functions->get_name( $member ) : $name;
        }

        public function routes()
        {
            register_rest_route( 'better-messages/v1', '/guests/joined', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_joined' ),
                'permission_callback' => 'is_user_logged_in',
            ) );
        }

        public function rest_joined( WP_REST_Request $request )
        {
            $user_id = get_current_user_id();
            $guest   = Better_Messages()->guests->authenticated_guest_id();
            $member  = $guest < 0 ? $this->member_of( $guest ) : 0;

            if ( rest_sanitize_boolean( $request->get_param( 'call_over' ) ) ) {
                if ( $member === $user_id ) {
                    $this->leaves( $guest );
                }

                return rest_ensure_response( array( 'result' => true ) );
            }

            if ( $guest < 0 && 0 === $member && 0 === Better_Messages()->guests->get_bot_id( $guest ) && $this->is_new( $user_id ) ) {
                $this->joined( $user_id, $guest );
                Better_Messages_Profiles()->visitor_move( $guest, $user_id );

                $member = $user_id;
            }

            $response = rest_ensure_response( array(
                'moved'     => $guest >= 0 || $member === $user_id,
                'variables' => $this->as_printed( Better_Messages()->get_script_variables() ),
            ) );

            foreach ( wp_get_nocache_headers() as $name => $value ) {
                $response->header( $name, $value );
            }

            return $response;
        }

        private function as_printed( array $variables )
        {
            foreach ( $variables as $key => $value ) {
                if ( is_scalar( $value ) ) {
                    $variables[ $key ] = html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
                }
            }

            return $variables;
        }

        private function is_new( $user_id )
        {
            if ( ! function_exists( 'wordplus_joins' ) || ! wordplus_joins()->made_here( $user_id ) ) {
                return false;
            }

            $user = get_userdata( $user_id );

            return $user && strtotime( $user->user_registered . ' UTC' ) > time() - self::FRESH;
        }

        public function pays()
        {
            return is_callable( array( $this->wallet(), 'one_press' ) ) && function_exists( 'wordplus_joins' ) && true === wordplus_joins()->may( array( 'plugin' => 'better-messages', 'what' => 'message', 'context' => array() ) );
        }

        public function enqueue()
        {
            $wallet = is_user_logged_in() ? null : $this->wallet();

            if ( is_callable( array( $wallet, 'one_press' ) ) ) {
                $wallet->one_press( array( 'plugin' => 'better-messages', 'what' => 'message', 'context' => array() ) );
            }
        }

        private function wallet()
        {
            return function_exists( 'wordplus_payments_wallet' ) ? wordplus_payments_wallet() : null;
        }

        public function question_comes( $comes )
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $paid = isset( $_GET[ Better_Messages_Locked::BACK ] ) || isset( $_GET['wordplus_order'] );

            return $comes && ! $paid && empty( $_COOKIE[ self::CALL_COOKIE ] );
        }

        public function script_vars( $vars )
        {
            if ( function_exists( 'wordplus_joins' ) && wordplus_joins()->api() >= 2 ) {
                $vars['marksCalls'] = '1';
            }

            return $vars;
        }

        public function holds( $answers, $user_id )
        {
            global $wpdb;

            $holds = false;
            $looks = array(
                'SELECT 1 FROM `' . bm_get_table( 'messages' ) . '` WHERE `sender_id` = %d LIMIT 1',
                'SELECT 1 FROM `' . bm_get_table( 'moderation' ) . '` WHERE `user_id` = %d LIMIT 1',
                'SELECT 1 FROM `' . bm_get_table( 'recipients' ) . '` `recipients` INNER JOIN `' . bm_get_table( 'threads' ) . "` `threads` ON `threads`.`id` = `recipients`.`thread_id`
                WHERE `recipients`.`user_id` = %d AND `threads`.`type` NOT IN ('chat-room','group') LIMIT 1",
            );

            foreach ( $user_id > 0 ? $looks : array() as $look ) {
                $row = $wpdb->get_var( $wpdb->prepare( $look, $user_id ) );

                if ( '' !== (string) $wpdb->last_error ) {
                    $holds = null;
                    break;
                }

                if ( $row ) {
                    $holds = true;
                    break;
                }
            }

            $answers['better-messages'] = $holds;

            return $answers;
        }

        public function disowned( $user_id )
        {
            do_action( 'better_messages_revoke_user', (int) $user_id, 'disowned' );
        }

        public function taken_over( $user_id )
        {
            $user_id = (int) $user_id;

            Better_Messages()->functions->delete_user_meta( $user_id, 'bpbm_messages_push_subscriptions' );

            if ( ! empty( Better_Messages()->mobile_app->devices ) ) {
                Better_Messages()->mobile_app->devices->sign_out_user_devices( $user_id, 'taken-over' );
            }

            if ( function_exists( 'wordplus_joins' ) && is_callable( array( wordplus_joins(), 'disowned' ) ) && wordplus_joins()->disowned( $user_id ) ) {
                return;
            }

            if ( WP_Session_Tokens::get_instance( $user_id )->get_all() || ! function_exists( 'Better_Messages_WebSocket' ) || ! is_callable( array( Better_Messages_WebSocket(), 'restore_user' ) ) ) {
                if ( function_exists( 'Better_Messages_Relay_Keys' ) ) {
                    Better_Messages_Relay_Keys()->on_user_revoked( $user_id );
                }

                return;
            }

            do_action( 'better_messages_revoke_user', $user_id, 'taken-over' );
            Better_Messages_WebSocket()->restore_user( $user_id, 'taken-over' );
        }

        public function let_back( $login, $user = null )
        {
            if ( $user instanceof WP_User && function_exists( 'Better_Messages_WebSocket' ) && is_callable( array( Better_Messages_WebSocket(), 'restore_user' ) ) ) {
                Better_Messages_WebSocket()->restore_user( $user->ID, 'disowned' );
            }
        }

        public function may( $may, $for )
        {
            if ( true !== $may || is_user_logged_in() || ! function_exists( 'wordplus_visitors' ) || ! wordplus_visitors() ) {
                return $may;
            }

            $guest = Better_Messages()->guests->authenticated_guest_id();
            $guest = $guest < 0 ? $guest : (int) wordplus_visitors()->current();

            if ( $guest >= 0 || ! Better_Messages()->guests->get_guest_user( $guest ) || ! Better_Messages()->guests->is_guest_of_visitor( $guest ) || ! isset( Better_Messages()->moderation ) ) {
                return $may;
            }

            if ( isset( Better_Messages()->anti_spam ) && Better_Messages()->anti_spam->is_suspended( $guest ) ) {
                return new WP_Error( 'rest_forbidden', _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            $context   = is_array( $for ) && 'better-messages' === ( $for['plugin'] ?? '' ) && is_array( $for['context'] ?? null ) ? $for['context'] : array();
            $thread_id = (int) ( $context['thread'] ?? 0 );
            $call      = 'call' === ( $for['what'] ?? '' );
            $held      = $thread_id > 0 ? Better_Messages()->moderation->is_user_restricted( $thread_id, $guest ) : array();

            if ( isset( $held['ban'] ) ) {
                $why = sprintf( _x( 'You were banned in this conversation until %s', 'Message when user was banned in conversation', 'bp-better-messages' ), Better_Messages()->moderation->format_time( $held['ban'] ) );
            } else if ( isset( $held['mute'] ) ) {
                $why = sprintf( _x( 'You were muted in this conversation until %s', 'Message when user was muted in conversation', 'bp-better-messages' ), Better_Messages()->moderation->format_time( $held['mute'] ) );
            } else if ( $call && isset( $held['call_ban'] ) ) {
                $why = sprintf( _x( 'A moderator removed you from the calls of this conversation until %s', 'Message when user was banned from group calls', 'bp-better-messages' ), Better_Messages()->moderation->format_time( $held['call_ban'] ) );
            } else {
                $why = $thread_id > 0 ? $this->refused( $guest, $thread_id, $call, (int) ( $context['locked'] ?? 0 ), (int) ( $context['file'] ?? 0 ) ) : '';
            }

            return '' === $why ? $may : new WP_Error( 'bm_guest_restricted', $why, array( 'status' => 403 ) );
        }

        private function refused( $guest, $thread_id, $call, $locked, $file )
        {
            global $bp_better_messages_restrict_send_message;

            $functions = Better_Messages()->functions;
            $before    = $bp_better_messages_restrict_send_message;
            $as_guest  = static function () use ( $guest ) { return $guest; };

            add_filter( 'better_messages_forced_current_user_id', $as_guest, 99 );

            try {
                if ( $locked > 0 ) {
                    $can = Better_Messages_Locked()->opens_to( $guest, $locked, $file );

                    return is_wp_error( $can ) ? $can->get_error_message() : '';
                }

                $bp_better_messages_restrict_send_message = array();

                if ( 'allowed' === $functions->can_reply_in_conversation( $guest, $thread_id, $call ? 'call' : 'message' )['result'] ) {
                    return '';
                }

                $why = array_diff_key( (array) $bp_better_messages_restrict_send_message, array( 'waiting_for_ai_response' => true ) );

                if ( ! $why && $bp_better_messages_restrict_send_message ) {
                    return '';
                }

                $said = trim( wp_strip_all_tags( implode( ' ', $functions->reply_reasons( $why ) ) ) );

                return '' !== $said ? $said : _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' );
            } finally {
                $bp_better_messages_restrict_send_message = $before;
                remove_filter( 'better_messages_forced_current_user_id', $as_guest, 99 );
            }
        }
    }

    function Better_Messages_Guest_Joins()
    {
        return Better_Messages_Guest_Joins::instance();
    }
}
