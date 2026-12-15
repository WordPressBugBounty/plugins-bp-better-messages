<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Refused_Messages' ) ) :

    class Better_Messages_Refused_Messages {

        const TASK       = 'better_messages_refused_prune';
        const DB_VERSION = 3.11;
        const PER_PAGE   = 20;
        const PER_SENDER = 50;
        const LENGTH     = 5000;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Refused_Messages();
            }

            return $instance;
        }

        public function __construct() {
            foreach ( array( 'better_messages_before_new_thread', 'better_messages_before_message_send', 'better_messages_before_message_edit', 'better_messages_before_subject_change' ) as $hook ) {
                add_action( $hook, array( $this, 'record' ), 100000, 2 );
            }

            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( self::TASK, array( $this, 'prune' ) );

            add_action( 'better_messages_thread_erased', array( $this, 'thread_erased' ) );
            add_action( 'deleted_user', array( $this, 'erase_user' ) );
            add_action( 'better_messages_guest_deleted', array( $this, 'erase_guest' ) );
            add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
            add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
        }

        public function table() {
            return bm_get_table( 'refused' );
        }

        public function ready() {
            return (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION;
        }

        public function keep_days() {
            return max( 0, (int) Better_Messages()->settings['badWordsKeepDays'] );
        }

        public function keeps() {
            return $this->keep_days() > 0 && ! defined( 'BM_DISABLE_MESSAGES_VIEWER' ) && Better_Messages()->settings['messagesViewer'] !== '0';
        }

        public function shown() {
            return $this->ready() && $this->keeps() && Better_Messages_Hooks()->bad_words_enabled();
        }

        public function record( $args, $errors ) {
            $refused = Better_Messages_Hooks()->take_refused_word();

            if ( $refused === null || ! is_array( $errors ) || empty( $errors['restrictBadWord'] ) || ! $this->keeps() || ! $this->ready() ) {
                return;
            }

            global $wpdb;

            $sender_id = isset( $args['sender_id'] ) ? (int) $args['sender_id'] : (int) Better_Messages()->functions->get_current_user_id();
            $thread_id = isset( $args['thread_id'] ) ? (int) $args['thread_id'] : 0;
            $text      = trim( mb_substr( (string) $refused['text'], 0, self::LENGTH ) );
            $word      = mb_substr( (string) $refused['word'], 0, 190 );

            if ( $sender_id === 0 || $text === '' ) {
                return;
            }

            $now  = time();
            $blog = (int) get_current_blog_id();
            $same = hash_hmac( 'sha256', implode( '|', array( $blog, $refused['kind'], $thread_id, $word, $text ) ), wp_salt( 'auth' ) );

            $again = (int) $wpdb->get_var( $wpdb->prepare( "SELECT `id` FROM `{$this->table()}` WHERE `sender_id` = %d AND `same` = %s LIMIT 1", $sender_id, $same ) );

            if ( $again > 0 ) {
                $wpdb->query( $wpdb->prepare( "UPDATE `{$this->table()}` SET `times` = `times` + 1, `last_at` = %d WHERE `id` = %d", $now, $again ) );
                return;
            }

            $wpdb->insert( $this->table(), array(
                'blog_id'   => $blog,
                'sender_id' => $sender_id,
                'thread_id' => $thread_id,
                'kind'      => $refused['kind'],
                'word'      => $word,
                'message'   => Better_Messages()->encryption->seal_refused( $text, $sender_id ),
                'same'      => $same,
                'times'     => 1,
                'first_at'  => $now,
                'last_at'   => $now,
            ), array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d' ) );

            $this->cap( $sender_id, $blog );
        }

        private function cap( $sender_id, $blog ) {
            global $wpdb;

            $old = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `{$this->table()}` WHERE `sender_id` = %d AND `blog_id` = %d ORDER BY `last_at` DESC, `id` DESC LIMIT %d, 100",
                $sender_id, $blog, self::PER_SENDER
            ) ) );

            if ( ! empty( $old ) ) {
                $wpdb->query( "DELETE FROM `{$this->table()}` WHERE `id` IN (" . implode( ',', $old ) . ')' );
            }
        }

        public function register_task() {
            if ( function_exists( 'Better_Messages_Worker' ) ) {
                Better_Messages_Worker()->add_task( self::TASK, HOUR_IN_SECONDS );
            }
        }

        public function prune() {
            global $wpdb;

            if ( ! $this->ready() ) {
                return;
            }

            $before = $this->keeps() ? time() - $this->keep_days() * DAY_IN_SECONDS : time() + 1;

            $wpdb->query( $wpdb->prepare( "DELETE FROM `{$this->table()}` WHERE `blog_id` = %d AND `last_at` < %d", (int) get_current_blog_id(), $before ) );
        }

        public function thread_erased( $thread_id ) {
            global $wpdb;

            if ( (int) $thread_id > 0 && $this->ready() ) {
                $wpdb->delete( $this->table(), array( 'thread_id' => (int) $thread_id ), array( '%d' ) );
            }
        }

        private function delete_sender( $sender_id ) {
            global $wpdb;

            return $this->ready() ? (int) $wpdb->delete( $this->table(), array( 'sender_id' => (int) $sender_id ), array( '%d' ) ) : 0;
        }

        public function erase_user( $user_id ) {
            $this->delete_sender( (int) $user_id );
        }

        public function erase_guest( $guest_id ) {
            $this->delete_sender( -1 * abs( (int) $guest_id ) );
        }

        public function routes() {
            register_rest_route( 'better-messages/v1/admin', '/refused', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_list' ),
                'permission_callback' => array( $this, 'can_see' ),
            ) );

            register_rest_route( 'better-messages/v1/admin', '/refused/(?P<id>\d+)/delete', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_delete' ),
                'permission_callback' => array( $this, 'can_see' ),
            ) );
        }

        public function can_see() {
            return Better_Messages()->moderation->can_review_messages();
        }

        public function rest_list( WP_REST_Request $request ) {
            global $wpdb;

            $page   = max( 1, (int) $request->get_param( 'page' ) );
            $sender = (int) $request->get_param( 'sender_id' );
            $rows   = array();
            $total  = 0;

            if ( $this->ready() ) {
                $where = $wpdb->prepare( '`blog_id` = %d AND `last_at` >= %d', (int) get_current_blog_id(), time() - $this->keep_days() * DAY_IN_SECONDS );

                if ( $sender !== 0 ) {
                    $where .= $wpdb->prepare( ' AND `sender_id` = %d', $sender );
                }

                $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$this->table()}` WHERE {$where}" );
                $rows  = (array) $wpdb->get_results( "SELECT * FROM `{$this->table()}` WHERE {$where} ORDER BY `last_at` DESC, `id` DESC LIMIT " . ( ( $page - 1 ) * self::PER_PAGE ) . ', ' . self::PER_PAGE );
            }

            return array(
                'rows'  => array_map( array( $this, 'row' ), $rows ),
                'total' => $total,
                'pages' => (int) ceil( $total / self::PER_PAGE ),
                'days'  => $this->keep_days(),
            );
        }

        private function row( $row ) {
            $item = Better_Messages()->functions->rest_user_item( (int) $row->sender_id );
            $name = isset( $item['name'] ) ? trim( wp_strip_all_tags( (string) $item['name'] ) ) : '';

            return array(
                'id'       => (int) $row->id,
                'sender'   => array(
                    'id'     => (int) $row->sender_id,
                    'name'   => $name !== '' ? $name : _x( 'Deleted user', 'WP Admin', 'bp-better-messages' ),
                    'avatar' => isset( $item['avatar'] ) ? (string) $item['avatar'] : '',
                    'url'    => isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '',
                ),
                'kind'     => (string) $row->kind,
                'word'     => (string) $row->word,
                'text'     => (string) Better_Messages()->encryption->open_refused( $row->message, (int) $row->sender_id ),
                'threadId' => (int) $row->thread_id,
                'times'    => (int) $row->times,
                'firstAt'  => (int) $row->first_at,
                'lastAt'   => (int) $row->last_at,
            );
        }

        public function rest_delete( WP_REST_Request $request ) {
            global $wpdb;

            $deleted = $this->ready() ? (int) $wpdb->delete( $this->table(), array( 'id' => (int) $request->get_param( 'id' ), 'blog_id' => (int) get_current_blog_id() ), array( '%d', '%d' ) ) : 0;

            return array( 'deleted' => $deleted > 0 );
        }

        public function register_exporter( $exporters ) {
            $exporters['better-messages-refused'] = array(
                'exporter_friendly_name' => _x( 'Refused messages', 'WP Admin', 'bp-better-messages' ),
                'callback'               => array( $this, 'export_personal_data' ),
            );

            return $exporters;
        }

        public function register_eraser( $erasers ) {
            $erasers['better-messages-refused'] = array(
                'eraser_friendly_name' => _x( 'Refused messages', 'WP Admin', 'bp-better-messages' ),
                'callback'             => array( $this, 'erase_personal_data' ),
            );

            return $erasers;
        }

        public function export_personal_data( $email_address, $page = 1 ) {
            global $wpdb;

            $user = get_user_by( 'email', $email_address );
            $data = array();

            if ( $user && $this->ready() ) {
                foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `sender_id` = %d ORDER BY `id` ASC", (int) $user->ID ) ) as $row ) {
                    $data[] = array(
                        'group_id'    => 'better-messages-refused',
                        'group_label' => _x( 'Refused messages', 'WP Admin', 'bp-better-messages' ),
                        'item_id'     => 'bm-refused-' . (int) $row->id,
                        'data'        => array(
                            array( 'name' => _x( 'Message', 'WP Admin', 'bp-better-messages' ), 'value' => esc_html( Better_Messages()->encryption->open_refused( $row->message, (int) $row->sender_id ) ) ),
                            array( 'name' => _x( 'Refused at', 'WP Admin', 'bp-better-messages' ), 'value' => gmdate( 'Y-m-d H:i:s', (int) $row->last_at ) . ' UTC' ),
                        ),
                    );
                }
            }

            return array( 'data' => $data, 'done' => true );
        }

        public function erase_personal_data( $email_address, $page = 1 ) {
            $user = get_user_by( 'email', $email_address );

            return array(
                'items_removed'  => $user && $this->delete_sender( (int) $user->ID ) > 0,
                'items_retained' => false,
                'messages'       => array(),
                'done'           => true,
            );
        }
    }

endif;

function Better_Messages_Refused_Messages() {
    return Better_Messages_Refused_Messages::instance();
}
