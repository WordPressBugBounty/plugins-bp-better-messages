<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Poly_Community_Stories' ) ) {

    class Better_Messages_Poly_Community_Stories
    {

        const META = 'poly_story';

        const META_AUTHOR = 'poly_story_author';

        const TOLD_MOST = 200;

        private static $instance = null;

        private $answers = array();

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new Better_Messages_Poly_Community_Stories();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_filter( 'poly_community_messaging_may_send', array( $this, 'may_send' ), 10, 3 );
            add_filter( 'poly_community_messaging_send', array( $this, 'send' ), 10, 5 );
            add_action( 'poly_community_messaging_about_changed', array( $this, 'story_changed' ), 10, 2 );
            add_action( 'better_messages_before_message_send', array( $this, 'keep_story' ), 10, 2 );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'message_meta' ), 10, 2 );
        }

        public function may_send( $may, $from, $to )
        {
            $functions = Better_Messages()->functions;
            $from      = (int) $from;
            $to        = (int) $to;

            if ( $may || $from <= 0 || $to <= 0 || $from !== (int) $functions->get_current_user_id() ) {
                return (bool) $may;
            }

            $found  = $functions->get_pm_thread_id( $to, $from, false );
            $thread = 'thread_found' === $found['result'] ? (int) $found['thread_id'] : 0;

            if ( ! $thread && 'new_thread' !== $found['result'] ) {
                return false;
            }

            if ( $this->encrypted( $thread ) || $this->has_price( $thread, $from, $to ) ) {
                return false;
            }

            return ! $thread || $this->may_write_in( $thread, $from );
        }

        private function may_write_in( $thread, $user_id )
        {
            $access = Better_Messages()->functions->check_access( $thread, $user_id, 'reply' );

            return $access && ! Better_Messages()->api->get_send_policy_errors( $thread, $user_id, $access );
        }

        private function encrypted( $thread )
        {
            if ( $thread ) {
                return class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread );
            }

            $settings = Better_Messages()->settings;

            return '1' === (string) ( $settings['e2eEncryption'] ?? '0' )
                && ( '1' === (string) ( $settings['e2eForceSend'] ?? '0' ) || '1' === (string) ( $settings['e2eDefault'] ?? '0' ) );
        }

        private function has_price( $thread, $from, $to )
        {
            if ( 'none' === (string) ( Better_Messages()->settings['pointsSystem'] ?? 'none' ) ) {
                return false;
            }

            if ( class_exists( 'Better_Messages_Points_Agreements' ) && Better_Messages_Points_Agreements::active() ) {
                return (bool) Better_Messages_Points_Agreements::priced( $thread, array( $to ), $from );
            }

            $points   = Better_Messages_Points();
            $provider = $points->get_provider();

            if ( ! $provider ) {
                return false;
            }

            $item = $points->add_message_charge_to_thread( array(), $thread, 'thread', true, $from );

            if ( ! empty( $item['messageCharge'] ) ) {
                return true;
            }

            $types = (array) ( Better_Messages()->settings[ $provider->setting_key( 'NewThreadChargeTypes' ) ] ?? array() );

            return ! $thread && in_array( 'thread', $types, true ) && $provider->get_user_charge_rate( $from, $provider->setting_key( 'NewThreadCharge' ) ) > 0;
        }

        public function send( $sent, $from, $to, $text, $about )
        {
            if ( null !== $sent || 'story' !== ( $about['kind'] ?? '' ) ) {
                return $sent;
            }

            if ( ! $this->may_send( false, $from, $to ) ) {
                return $this->refused();
            }

            $thread = $this->conversation( (int) $from, (int) $to );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            if ( $this->encrypted( $thread ) || ! $this->may_write_in( $thread, (int) $from ) ) {
                return $this->refused();
            }

            $request = new WP_REST_Request( 'POST' );
            $request->set_param( 'id', $thread );
            $request->set_param( 'message', esc_html( $text ) );

            $this->answers = array(
                self::META        => (int) $about['id'],
                self::META_AUTHOR => (int) $to,
            );

            try {
                $answer = Better_Messages()->api->send_message( $request );
            } finally {
                $this->answers = array();
            }

            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            if ( empty( $answer['result'] ) || empty( $answer['message_id'] ) ) {
                return $this->refused( (array) ( $answer['errors'] ?? array() ) );
            }

            $message = Better_Messages()->functions->get_message( (int) $answer['message_id'] );

            return array(
                'thread' => $thread,
                'waits'  => $message && 1 === (int) $message->is_pending,
            );
        }

        private function conversation( $from, $to )
        {
            $found = Better_Messages()->functions->get_pm_thread_id( $to, $from, true );
            $found = apply_filters( 'better_messages_private_thread_result', $found, $to, $from );

            return empty( $found['thread_id'] ) ? $this->refused( (array) ( $found['errors'] ?? array() ) ) : (int) $found['thread_id'];
        }

        private function refused( array $errors = array() )
        {
            $words = trim( wp_strip_all_tags( implode( ' ', array_filter( $errors, 'is_string' ) ) ) );

            return new WP_Error(
                'better_messages_refused',
                '' !== $words ? $words : _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ),
                array( 'status' => 403 )
            );
        }

        public function keep_story( &$args, &$errors )
        {
            if ( $this->answers ) {
                $args['meta_data'] = array_merge( (array) ( $args['meta_data'] ?? array() ), $this->answers );
            }
        }

        public function message_meta( $meta, $message_id )
        {
            $story = (int) Better_Messages()->functions->get_message_meta( $message_id, self::META, true );

            if ( $story <= 0 ) {
                return $meta;
            }

            $messaging = Poly_Community()->messaging;
            $about     = method_exists( $messaging, 'about' ) ? $messaging->about( 'story', $story ) : null;
            $up        = $about && empty( $about['over'] );

            $meta['polyStory'] = array(
                'id'    => $story,
                'user'  => (int) Better_Messages()->functions->get_message_meta( $message_id, self::META_AUTHOR, true ),
                'url'   => $up ? (string) $about['url'] : '',
                'cover' => $up ? (string) $about['cover'] : '',
                'ends'  => $up && '' !== (string) $about['ends'] ? (int) strtotime( $about['ends'] . ' UTC' ) : 0,
                'over'  => ! $up,
            );

            return $meta;
        }

        public function story_changed( $kind, $story_id )
        {
            global $wpdb;

            if ( 'story' !== $kind || (int) $story_id <= 0 ) {
                return;
            }

            $rows = $wpdb->get_results( $wpdb->prepare(
                'SELECT `messages`.`id`, `messages`.`thread_id` FROM %i `meta` JOIN %i `messages` ON `messages`.`id` = `meta`.`bm_message_id` WHERE `meta`.`meta_key` = %s AND `meta`.`meta_value` = %s ORDER BY `messages`.`id` DESC LIMIT %d',
                bm_get_table( 'meta' ), bm_get_table( 'messages' ), self::META, (string) (int) $story_id, self::TOLD_MOST
            ) );

            foreach ( (array) $rows as $row ) {
                Better_Messages()->functions->update_message_update_time( (int) $row->id );
                do_action( 'better_messages_message_meta_updated', (int) $row->thread_id, (int) $row->id, self::META, (int) $story_id );
            }
        }
    }
}
