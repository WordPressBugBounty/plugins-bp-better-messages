<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Rest_Api' ) ):

    class Better_Messages_Rest_Api
    {

        const UNREAD_THREADS_BATCH = 50;

        private $temp_id_locks = array();

        private $unread_threads_left = 0;

        public static function instance()
        {

            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Rest_Api();
            }

            return $instance;
        }

        public function __construct()
        {
            require_once 'api/search.php';
            Better_Messages_Search();

            require_once('api/db-migrate.php');
            Better_Messages_Rest_Api_DB_Migrate();

            require_once('api/conversations.php');
            Better_Messages_Rest_Api_Conversations();

            require_once('api/push-notifications.php');
            Better_Messages_Rest_Push_Notifications();

            require_once('api/friends.php');
            Better_Messages_Rest_Friends();

            require_once('api/groups.php');
            Better_Messages_Rest_Groups();

            require_once('api/courses.php');
            Better_Messages_Rest_Courses();

            require_once('api/users.php');
            Better_Messages_Rest_Users();

            require_once('api/favorited.php');
            Better_Messages_Rest_Api_Favorited();

            require_once('api/admin.php');
            Better_Messages_Rest_Api_Admin();
            require_once('api/administration.php');
            Better_Messages_Rest_Api_Administration();

            require_once('api/live-chat-builder.php');
            Better_Messages_Live_Chat_Builder();

            require_once('api/bulk-message.php');
            Better_Messages_Rest_Api_Bulk_Message();

            add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
            add_filter( 'query', array( $this, 'keep_db_charset' ), 1 );

            add_action( 'wp_ajax_better_messages_new_nonce_token', array( $this, 'rest_nonce' ) );
            add_action( 'wp_ajax_nopriv_better_messages_new_nonce_token', array( $this, 'rest_nonce' ) );

            add_filter('rest_post_dispatch', array( $this, 'rest_post_dispatch'), 10 , 3 );
        }

        private $charset_unsure = true;

        public function keep_db_charset( $query ){
            if ( ! is_string( $query ) ) {
                return $query;
            }

            if ( preg_match( '/^\s*SET\s+(NAMES|CHARACTER\s+SET)\b/i', $query ) ) {
                $this->charset_unsure = true;
                return $query;
            }

            if ( ! $this->charset_unsure || ! preg_match( '/^\s*(INSERT|UPDATE|REPLACE)\b/i', $query ) ) {
                return $query;
            }

            global $wpdb;

            if ( ! $wpdb instanceof wpdb || empty( $wpdb->dbh ) || empty( $wpdb->charset ) ) {
                return $query;
            }

            $ours = false;

            foreach ( array_unique( array( $wpdb->prefix, $wpdb->base_prefix ) ) as $prefix ) {
                if ( false !== strpos( $query, $prefix . 'bm_' ) || false !== strpos( $query, $prefix . 'wordplus_' ) ) {
                    $ours = true;
                    break;
                }
            }

            if ( $ours ) {
                $this->charset_unsure = false;
                $wpdb->set_charset( $wpdb->dbh );
            }

            return $query;
        }

        public function rest_post_dispatch( $result, $server, WP_REST_Request $request ){
            $route = $request->get_route();

            if ( ! str_starts_with( $route, '/better-messages/' ) ) {
                return $result;
            }

            if ( str_ends_with( $route, '/send' ) ) {
                if ( isset( $result->data ) ) {
                    if ( isset( $result->data['code'] ) && $result->data['code'] === 'rest_cookie_invalid_nonce' ) {
                        $temp_id = $request->get_param('temp_id');

                        if ( $temp_id ) {
                            $temp_id_explode = explode('_', $temp_id);
                            $thread_id = (int) $temp_id_explode[1];

                            do_action( 'better_messages_on_message_not_sent', $thread_id, $temp_id, [] );
                        }
                    }
                }
            }

            $headers = apply_filters( 'better_messages_rest_response_headers', [], $result, $request );

            foreach ( $headers as $name => $value ) {
                $result->header( $name, $value );
            }

            return $result;
        }

        public function rest_nonce(){
            wp_send_json([
                'user_id' => Better_Messages()->functions->get_current_user_id(),
                'nonce'   => wp_create_nonce( 'wp_rest' )
            ]);
        }

        public function rest_api_init(){
            register_rest_route( 'better-messages/v1', '/ping', array(
                'methods' => 'GET',
                'callback' => array( $this, 'ping' ),
                'permission_callback' => '__return_true'
            ) );

            register_rest_route( 'better-messages/v1', '/checkNew', array(
                'methods' => 'POST',
                'callback' => array( $this, 'checkNew' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/openThreads', array(
                'methods' => 'POST',
                'callback' => array( $this, 'openThreads' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/markAllRead', array(
                'methods' => 'GET',
                'callback' => array( $this, 'markAllRead' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/threads', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_threads' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/threads', array(
                'methods' => 'POST',
                'callback' => array( $this, 'get_threads' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)', array(
                'methods' => 'POST',
                'callback' => array( $this, 'get_thread' ),
                'permission_callback' => array( $this, 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/searchParticipants', array(
                'methods' => 'POST',
                'callback' => array( $this, 'search_participants' ),
                'permission_callback' => array( $this, 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/loadMore', array(
                'methods' => 'POST',
                'callback' => array( $this, 'load_more' ),
                'permission_callback' => array( $this, 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/suggestions', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_suggestions' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/userSuggestions', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_user_suggestions' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            if( Better_Messages()->settings['allowMuteThreads'] === '1' ) {
                register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/mute', array(
                    'methods' => 'POST',
                    'callback' => array($this, 'mute_thread'),
                    'permission_callback' => array($this, 'check_thread_access'),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function ($param, $request, $key) {
                                return is_numeric($param);
                            }
                        ),
                    ),
                ));

                register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/unmute', array(
                    'methods' => 'POST',
                    'callback' => array($this, 'unmute_thread'),
                    'permission_callback' => array($this, 'check_thread_access'),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function ($param, $request, $key) {
                                return is_numeric($param);
                            }
                        ),
                    ),
                ));

                register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/notifications', array(
                    'methods' => 'POST',
                    'callback' => array($this, 'set_thread_notifications'),
                    'permission_callback' => array($this, 'check_thread_access'),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function ($param, $request, $key) {
                                return is_numeric($param);
                            }
                        ),
                    ),
                ));
            }

            register_rest_route('better-messages/v1', '/thread/suggest', array(
                'methods' => 'POST',
                'callback' => array($this, 'suggest_thread'),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ));

            register_rest_route('better-messages/v1', '/getPrivateThread', array(
                'methods' => 'POST',
                'callback' => array($this, 'get_pm_thread'),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ));

            register_rest_route('better-messages/v1', '/thread/new', array(
                'methods' => 'POST',
                'callback' => array($this, 'start_new_thread'),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/send', array(
                'methods' => 'POST',
                'callback' => array($this, 'send_message'),
                'permission_callback' => array($this, 'can_reply'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/abortFastMessage', array(
                'methods' => 'POST',
                'callback' => array($this, 'abort_fast_message'),
                'permission_callback' => array($this, 'can_reply'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/save', array(
                'methods' => 'POST',
                'callback' => array($this, 'save_message'),
                'permission_callback' => array($this, 'can_reply'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/deleteMessages', array(
                'methods' => 'POST',
                'callback' => array($this, 'delete_messages'),
                'permission_callback' => array($this, 'check_thread_access'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/delete', array(
                'methods' => 'POST',
                'callback' => array($this, 'delete_thread'),
                'permission_callback' => array($this, 'check_thread_access'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/restore', array(
                'methods' => 'POST',
                'callback' => array($this, 'restore_thread'),
                'permission_callback' => array($this, 'is_user_authorized'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function ($param, $request, $key) {
                            return is_numeric($param);
                        }
                    ),
                ),
            ));

            register_rest_route( 'better-messages/v1', '/lazyPool', array(
                'methods' => 'POST',
                'callback' => array( $this, 'lazy_pool' ),
                'permission_callback' => array( $this, 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/publicProfiles', array(
                'methods' => 'POST',
                'callback' => array( $this, 'public_profiles' ),
                'permission_callback' => '__return_true'
            ) );

            if( Better_Messages()->hooks->bad_words_enabled() ) {
                register_rest_route('better-messages/v1', '/getBlockList', array(
                    'methods' => 'GET',
                    'callback' => array($this, 'get_block_list'),
                    'permission_callback' => array($this, 'is_user_authorized')
                ));
            }

            register_rest_route( 'better-messages/v1', '/getUniqueConversation', array(
                'methods' => 'POST',
                'callback' => array( $this, 'get_unique_conversation' ),
                'permission_callback' => '__return_false'

            ) );

            if( Better_Messages()->settings['enableForwardMessages'] === '1' ) {
                register_rest_route('better-messages/v1', '/threadsPicker', array(
                    'methods' => 'POST',
                    'callback' => array($this, 'get_threads_picker'),
                    'permission_callback' => array($this, 'is_user_authorized')
                ));

                register_rest_route('better-messages/v1', '/message/(?P<message_id>\d+)/forward', array(
                    'methods' => 'POST',
                    'callback' => array($this, 'forward_message'),
                    'permission_callback' => array($this, 'is_user_authorized'),
                    'args' => array(
                        'message_id' => array(
                            'validate_callback' => function ($param, $request, $key) {
                                return is_numeric($param);
                            }
                        ),
                    ),
                ));
            }
        }

        public function get_unique_conversation( WP_REST_Request $request ){
            $thread_id = apply_filters('better_messages_get_unique_conversation', 0, sanitize_text_field( $request->get_param('key') ), Better_Messages()->functions->get_current_user_id() );

            if ( $thread_id
                && Better_Messages()->settings['e2eEncryption'] !== '1'
                && class_exists( 'Better_Messages_E2E_Encryption' )
                && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
            ) {
                $thread_id = 0;
            }

            if( $thread_id ){
                $return = $this->get_threads([ $thread_id ]);
                $return['thread_id'] = $thread_id;
                return $return;
            }

            return false;
        }

        public function get_block_list( WP_REST_Request $request ){
            $lines = function( $list ){
                return array_values( array_filter( array_map( 'trim', explode( "\n", $list ) ), function( $line ){
                    return $line !== '' && ! Better_Messages_Bad_Words::is_regex( $line );
                } ) );
            };

            $refuse = $lines( Better_Messages()->settings['badWordsList'] );
            $hold   = $lines( Better_Messages()->settings['badWordsHoldList'] );

            if( ! empty( $request->get_param('lists') ) ){
                return array( 'refuse' => $refuse, 'hold' => $hold );
            }

            return array_merge( $refuse, $hold );
        }

        public function is_user_authorized( WP_REST_Request $request ){
            if( is_user_logged_in() ) {
                return true;
            }

            return apply_filters('better_messages_rest_is_user_authorized', false, $request );
        }

        public function lazy_pool(WP_REST_Request $request){
            $users    = (array) $request->get_param('users');
            $messages = (array) $request->get_param('messages');

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $return = [];

            if( count( $messages ) > 0 ) {
                $return['messages'] = [];
                foreach ( $messages as $message_id ){
                    $message = Better_Messages()->functions->get_message( $message_id );
                    if( $message ){
                        $has_access = Better_Messages()->functions->check_access( $message->thread_id, $current_user_id )
                            && Better_Messages()->functions->can_read_chat_messages( $message->thread_id, $current_user_id );

                        if( $has_access && (int) $message->is_pending === 1 && (int) $message->sender_id !== (int) $current_user_id
                            && ! ( $current_user_id > 0 && user_can( $current_user_id, 'bm_can_administrate' ) ) ){
                            $has_access = false;
                        }
                        if( $has_access ){
                            $message->message_id = (int) $message->id;
                            unset( $message->id );
                            $_user_id            = (int) $message->sender_id;
                            $_thread_id          = (int) $message->thread_id;
                            $message->updated_at = (int) $message->updated_at;
                            $message->created_at = (int) $message->created_at;

                            $message->sender_id  = $_user_id;
                            $message->thread_id  = $_thread_id;

                            $meta                = Better_Messages()->network->message_meta( (int) $message->message_id, (int) $message->thread_id, $message->message );
                            if( empty( $meta ) ) $meta = (object) [];
                            $message->meta       = $meta;

                            $message->favorited = (Better_Messages()->functions->is_message_starred($message->message_id, $current_user_id)) ? 1 : 0;
                            $message->message   = Better_Messages()->functions->format_message($message->message, (int) $message->message_id, 'stack', $current_user_id);

                            foreach ( (array) apply_filters( 'better_messages_rest_message_user_fields', array(), (int) $message->message_id, (int) $message->thread_id, $current_user_id, $meta ) as $field => $value ) {
                                $message->{$field} = $value;
                            }

                            $return['messages'][] = $message;
                        }
                    }
                }
            }

            if( count( $users ) > 0 ) {
                $return['users'] = [];
                foreach ( $users as $user_id ){
                    $item = Better_Messages()->functions->rest_user_item( $user_id );

                    $return['users'][] = $item;
                }
            }

            if( $request->get_param('profile') && $current_user_id !== 0 && Better_Messages()->websocket ) {
                $return['profile'] = Better_Messages()->functions->build_ws_profile( $current_user_id );
            }

            return $return;
        }

        public function public_profiles( WP_REST_Request $request ){
            $return = [ 'users' => [] ];

            if( ! Better_Messages()->guests->guest_access_enabled() ){
                return $return;
            }

            $users = (array) $request->get_param('users');
            $users = array_slice( array_values( array_unique( array_map( 'intval', $users ) ) ), 0, 100 );

            foreach ( $users as $user_id ){
                if( $user_id === 0 ) continue;
                if( ! Better_Messages()->functions->is_user_exists( $user_id ) ) continue;

                $return['users'][] = Better_Messages()->functions->rest_user_item( $user_id, false );
            }

            return $return;
        }

        public function markAllRead(){
            global $wpdb;

            $user_id = Better_Messages()->functions->get_current_user_id();

            $time = Better_Messages()->functions->get_microtime();
            $mysql_time = bp_core_current_time();

            $wpdb->query($wpdb->prepare(
                "UPDATE " . bm_get_table('recipients') . " 
                SET unread_count = 0, last_read = %s, last_delivered = %s, last_update = %d
                WHERE user_id = %d", $mysql_time, $mysql_time, $time, $user_id));

            do_action( 'better_messages_mark_all_read', $user_id );

            return true;
        }

        public function openThreads( WP_REST_Request $request ){
            $thread_ids = (array) $request->get_param('thread_ids');

            if( count( $thread_ids ) > 0 ){
                foreach ( $thread_ids as $thread_id ){
                    Better_Messages()->functions->messages_mark_thread_read( $thread_id, Better_Messages()->functions->get_current_user_id() );
                }
            }

            return true;
        }

        public function checkNew( WP_REST_Request $request ) {
            $lastClient = intval( $request->get_param( 'lastUpdate' ) );
            if( $lastClient < 0 ) $lastClient = 0;

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $time = Better_Messages()->functions->get_microtime();

            $visibleThreads = (array) $request->get_param('visibleThreads');

            if( count( $visibleThreads ) > 0 ){
                foreach ( $visibleThreads as $thread_id ){
                    Better_Messages()->functions->messages_mark_thread_read( $thread_id, Better_Messages()->functions->get_current_user_id() );
                }
            }

            if( $lastClient > 0 ) {
                $return = $this->get_messages(null, $lastClient);
            } else {
                $return = $this->get_threads( $request );
            }

            if( ! isset( $return['threads'] ) ) $return['threads'] = [];
            if( ! isset( $return['users'] ) ) $return['users'] = [];
            if( ! isset( $return['messages'] ) ) $return['messages'] = [];

            if( $lastClient > 0 ) {
                $changedThreads = $this->get_changed_threads($lastClient, $current_user_id);

                if (count($changedThreads) > 0) {
                    $thread_ids = array_column($return['threads'], 'thread_id');

                    foreach ($changedThreads as $index => $thread_id) {
                        if ( in_array($thread_id, $thread_ids) ) unset($changedThreads[$index]);
                    }

                    if (count($changedThreads) > 0) {
                        $deletedThreads = $changedThreads;

                        $threads = $this->get_threads($changedThreads, false);

                        $return['threads'] = array_merge( $return['threads'], $threads['threads'] );
                        $return['users'] = array_merge( $return['users'], $threads['users'] );

                        $thread_ids = array_column( $return['threads'], 'thread_id' );

                        foreach ($deletedThreads as $index => $thread_id) {
                            if ( in_array( $thread_id, $thread_ids ) ) unset($deletedThreads[$index]);
                        }

                        if (count($deletedThreads) > 0) {
                            $return['deletedThreads'] = array_values($deletedThreads);
                        }
                    }
                }
            }

            $alreadyRequestedThreads =  array_column($return['threads'], 'thread_id');
            $clientThreads = array_unique(array_merge($alreadyRequestedThreads, (array) $request->get_param( 'threadIds' )));

            if( $clientThreads ){
                $missedThreads = $this->check_missing_threads( $current_user_id, $clientThreads );

                if( count( $missedThreads ) > 0 && count( $visibleThreads ) > 0 ){
                    $openThreads = array_map( 'intval', $visibleThreads );

                    foreach( $missedThreads as $index => $thread_id ){
                        if( in_array( $thread_id, $openThreads, true ) && Better_Messages()->functions->is_user_participant( $thread_id, $current_user_id ) ){
                            unset( $missedThreads[ $index ] );
                        }
                    }

                    $missedThreads = array_values( $missedThreads );
                }

                if( count( $missedThreads ) > 0 ){
                    $return['missedThreads'] = $missedThreads;
                }
            }

            $askedThreads = $clientThreads;
            $foundThreads = 0;

            do {
                $unloadedThreads = $this->check_unloaded_threads($current_user_id, $askedThreads);

                if( count( $unloadedThreads ) === 0 ) break;

                $getUnloadedThreads = $this->get_threads($unloadedThreads);

                $return['threads'] = array_merge($return['threads'], $getUnloadedThreads['threads']);
                $return['users'] = array_merge($return['users'], $getUnloadedThreads['users']);
                $return['messages'] = array_merge($return['messages'], $getUnloadedThreads['messages']);

                $askedThreads  = array_merge( $askedThreads, $unloadedThreads );
                $foundThreads += count( $getUnloadedThreads['threads'] );
            } while( $this->unread_threads_left > 0 && $foundThreads < self::UNREAD_THREADS_BATCH / 2 );

            if( $lastClient > 0 ) {
                $return['deletedMessages'] = $this->get_deleted_messages( $lastClient, $current_user_id );

                if (count($return['deletedMessages']) > 0) {
                    $message_ids = array_column($return['messages'], 'message_id');
                    foreach ($return['deletedMessages'] as $index => $message_id) {
                        if (in_array($message_id, $message_ids)) {
                            unset($return['deletedMessages'][$index]);
                        }
                    }
                }

                if (count($return['deletedMessages']) === 0) unset($return['deletedMessages']);

                $changedUsers = $this->get_changed_users( $lastClient );

                if( count( $changedUsers ) > 0 ) {
                    foreach ($changedUsers as $user_id) {
                        $user_ids = array_column($return['users'], 'user_id');

                        if( ! in_array( $user_id, $user_ids ) ){
                            $return['users'][] = Better_Messages()->functions->rest_user_item( $user_id );
                        }
                    }
                }
            }

            if( $this->unread_threads_left > 0 ){
                $return['unreadLeft'] = $this->unread_threads_left;
            }

            if( Better_Messages()->network->has_left_out() ){
                $return['isWaiting'] = true;
            }

            $return['currentTime'] = $time;

            if ( Better_Messages()->realtime ) {
                if ( Better_Messages()->settings['continuousFallback'] === '1' ) {
                    $return['fallback'] = 'enabled';
                } else {
                    $return['transport'] = 'websocket';
                }
            }

            $to_review = Better_Messages()->moderation->get_messages_to_review();

            if ( $to_review !== null ) {
                $return['toReview'] = $to_review;
            }

            return apply_filters( 'better_messages_rest_api_update_data', $return, $current_user_id, $lastClient );
        }

        public function start_new_thread( WP_REST_Request $request ){
            $members   = array_map( 'strval', array_filter( (array) $request->get_param( 'recipients' ), 'is_scalar' ) );
            $members[] = (string) Better_Messages()->functions->get_current_user_id();
            $members   = array_unique( $members );
            sort( $members, SORT_STRING );

            $attempt = $request->get_param( 'attempt' );
            $attempt = is_string( $attempt ) && preg_match( '/^[A-Za-z0-9-]{16,64}$/', $attempt )
                ? 'bm_new_thread_' . Better_Messages()->functions->get_current_user_id() . '_' . $attempt : '';

            return Better_Messages()->functions->with_lock( 'new_conversation|' . implode( '|', $members ), function () use ( $request, $attempt ) {
                $sent = '' !== $attempt ? $this->sent_by_attempt( $attempt ) : null;

                return $sent ? $this->new_thread_answer( $sent ) : $this->create_thread_from_request( $request, $attempt );
            }, 10, '' !== $attempt );
        }

        private function sent_by_attempt( $attempt ){
            $sent = get_transient( $attempt );

            if ( ! is_array( $sent ) || empty( $sent['thread_id'] ) || empty( $sent['message_id'] ) ) {
                return null;
            }

            $message = Better_Messages()->functions->get_message( (int) $sent['message_id'] );

            return $message && (int) $message->thread_id === (int) $sent['thread_id']
                && Better_Messages()->functions->is_thread_participant( Better_Messages()->functions->get_current_user_id(), (int) $sent['thread_id'] ) ? $sent : null;
        }

        private function new_thread_answer( array $sent ){
            $result = array(
                'result'     => true,
                'thread_id'  => $sent['thread_id'],
                'message_id' => $sent['message_id']
            );

            $thread_data = $this->get_threads( [ (int) $sent['thread_id'] ] );

            if( isset( $thread_data['threads'] ) )  $result['threads']  = $thread_data['threads'];
            if( isset( $thread_data['users'] ) )    $result['users']    = $thread_data['users'];
            if( isset( $thread_data['messages'] ) ) $result['messages'] = $thread_data['messages'];

            return $result;
        }

        private function create_thread_from_request( WP_REST_Request $request, $attempt = '' ){
            $recipients = (array) $request->get_param( 'recipients');

            $e2e_init = apply_filters( 'better_messages_new_thread_e2e_init', null, $request, $recipients );

            if ( $e2e_init ) {
                $subject = $e2e_init['subject'];
                $content = $e2e_init['content'];
            } else {
                if ( rest_sanitize_boolean( $request->get_param( 'e2e' ) ) && is_string( $request->get_param( 'message' ) )
                    && preg_match( '/^e2e:(?:k[1-9][0-9]{0,5}\.)?[A-Za-z0-9+\/=]+$/', $request->get_param( 'message' ) ) ) {
                    return [
                        'result' => false,
                        'errors' => [ _x( 'This message was encrypted, which this site no longer does. Please reload the page and try again.', 'E2E Encryption', 'bp-better-messages' ) ]
                    ];
                }

                $subject = sanitize_text_field( $request->get_param( 'subject') );
                $content = Better_Messages()->functions->filter_message_content( $request->get_param('message') );
            }

            $uploaded_files = $request->get_param('files');

            if ( ! is_array($uploaded_files) || array_filter($uploaded_files, 'is_numeric') !== $uploaded_files ) {
                $uploaded_files = false;
            }

            if ( $uploaded_files && apply_filters( 'better_messages_ensure_file_is_not_from_other_gallery', true ) ) {
                foreach ( $uploaded_files as $file_id ) {
                    if ( ! Better_Messages()->functions->is_file_for_new_conversation( $file_id, Better_Messages()->functions->get_current_user_id() ) ) {
                        return [
                            'result' => false,
                            'errors' => [ 'files_gone' => _x( 'Some of the files are no longer on the site. Please attach them again.', 'Rest API Error', 'bp-better-messages' ) ]
                        ];
                    }
                }
            }

            $args = array(
                'subject'       => $subject,
                'content'       => $content,
                'recipients'    => $recipients,
                'return'        => 'both',
                'new_thread'    => true,
                'temp_id'       => is_string( $request->get_param( 'temp_id' ) ) ? sanitize_text_field( $request->get_param( 'temp_id' ) ) : '',
                'error_type'    => 'wp_error',
                'append_thread' => false
            );

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $args['is_pending'] = (int) Better_Messages()->moderation->is_moderation_enabled( $current_user_id, null, true );

            if( ! $e2e_init ) {
                if( trim($args['content']) == '') {
                    if( $uploaded_files ){
                        $args['content'] .= '<!-- BM-ONLY-FILES -->';
                    }
                } else if ($args['content'] === '0') {
                    $args['content'] .= ' ';
                }
            }

            if( ! empty( $uploaded_files ) ){
                $args['attachments'] = apply_filters( 'better_messages_new_thread_attachments', $uploaded_files, $request );
            }

            Better_Messages()->functions->before_new_thread_filter( $args, $errors );

            if( empty( $errors ) ){
                $sent = Better_Messages()->functions->new_message( $args );

                if ( is_wp_error( $sent ) ) {
                    $errors[] = $sent->get_error_message();
                }
            }

            if( ! empty( $errors ) ) {
                return array(
                    'result' => false,
                    'errors' => $errors
                );
            } else {
                $sent = apply_filters( 'better_messages_new_thread_after_create', $sent, $request, $current_user_id );

                if ( is_wp_error( $sent ) ) {
                    return array(
                        'result' => false,
                        'errors' => array( 'e2e_keys_changed' === $sent->get_error_code() ? 'e2e_keys_changed' : 0 => $sent->get_error_message() )
                    );
                }

                if ( '' !== $attempt ) {
                    set_transient( $attempt, array( 'thread_id' => (int) $sent['thread_id'], 'message_id' => (int) $sent['message_id'] ), DAY_IN_SECONDS );
                }

                return $this->new_thread_answer( $sent );
            }
        }

        public function suggest_thread( WP_REST_Request $request ){
            $current_user_id = Better_Messages()->functions->get_current_user_id();
            $recipients = (array) $request->get_param( 'recipients');
            $forceNew   = (bool) $request->get_param( 'forceNew');

            if( count( $recipients ) === 0 ) return false;

            if( ! $forceNew && count( $recipients ) === 1 ){
                return Better_Messages()->functions->get_pm_thread_id( (int) $recipients[0], Better_Messages()->functions->get_current_user_id(), false );
            }

            return Better_Messages()->functions->can_start_conversation($current_user_id, $recipients);
        }

        public function get_pm_thread( WP_REST_Request $request ){
            $user_id   = intval( $request->get_param('user_id') );
            $create    = boolval( $request->get_param('create') );
            $subject   = trim( sanitize_text_field( urldecode( (string) $request->get_param('subject') ) ) );
            $object_id = intval( $request->get_param('objectId') );

            $uniqueKeyParam = $request->get_param('uniqueKey');
            $uniqueKey = $uniqueKeyParam !== null ? trim( sanitize_text_field( urldecode( $request->get_param('uniqueKey') ) ) ) : '';

            $refusal = $create ? apply_filters( 'better_messages_private_thread_refusal', null, $user_id, Better_Messages()->functions->get_current_user_id() ) : null;

            if( $refusal && $uniqueKey !== '' && Better_Messages()->functions->find_unique_conversation_id( [ Better_Messages()->functions->get_current_user_id(), $user_id ], $uniqueKey ) ){
                $refusal = null;
            }

            if( $refusal ) $create = false;

            if( empty( $uniqueKey ) ){
                $result = Better_Messages()->functions->get_pm_thread_id( $user_id, Better_Messages()->functions->get_current_user_id(), $create, $subject );
            } else {
                $result = Better_Messages()->functions->get_unique_pm_thread_id( $uniqueKey, $user_id, Better_Messages()->functions->get_current_user_id(), $create, $subject );
            }

            if( $refusal && $result['result'] === 'new_thread' ){
                $result = [
                    'result' => 'not_allowed',
                    'errors' => [ $refusal ]
                ];
            }

            $result = apply_filters( 'better_messages_private_thread_result', $result, $user_id, Better_Messages()->functions->get_current_user_id() );

            if( $result['result'] === 'thread_created' && $object_id > 0 && isset( $result['thread_id'] ) ){
                $thread_id = (int) $result['thread_id'];
                $existing  = Better_Messages()->functions->get_thread_meta( $thread_id, 'context_post_id' );
                if( empty( $existing ) ){
                    Better_Messages()->functions->update_thread_meta( $thread_id, 'context_post_id', $object_id );
                }
            }

            if( $result['result'] === 'thread_found' || $result['result'] === 'thread_created' ){
                $thread_id = (int) $result['thread_id'];

                $thread_data = $this->get_threads( [ $thread_id ] );

                if( isset( $thread_data['threads'] ) )  $result['threads'] = $thread_data['threads'];
                if( isset( $thread_data['users'] ) )    $result['users'] = $thread_data['users'];
                if( isset( $thread_data['messages'] ) ) $result['messages'] = $thread_data['messages'];
            }

            return $result;
        }

        public function delete_messages( WP_REST_Request $request ){
            $messages_ids = $request->get_param( 'messageIds' );

            if ( ! is_array( $messages_ids ) ) {
                return new WP_Error( 'bm_missing_message_ids', _x( 'No messages were given to delete.', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $messages_ids = array_map( 'absint', $messages_ids );

            $user_id = Better_Messages()->functions->get_current_user_id();

            $replaceMethod = Better_Messages()->settings['deleteMethod'] === 'replace';

            $deleted_messages = [];
            $hard_deleted_messages = [];
            $kept_for_review = [];
            $errors = [];

            foreach( $messages_ids as $message_id ){
                $message = new BM_Messages_Message( $message_id );

                if ( ! $message->thread_id ) {
                    continue;
                }

                $canDelete = $user_id !== 0 && Better_Messages()->settings['allowDeleteMessages'] === '1' && $message->sender_id === $user_id;

                if( ! $canDelete ) {
                    if ( Better_Messages()->functions->is_thread_super_moderator($user_id, $message->thread_id) ) {
                        $canDelete = true;
                    } else if ( Better_Messages()->functions->is_thread_moderator($message->thread_id, $user_id) ) {
                        if ( ! Better_Messages()->functions->is_thread_super_moderator($message->sender_id, $message->thread_id) ) {
                            $canDelete = true;
                        } else {
                            $errors[] = _x('You are not allowed to delete message of super moderator.', 'Rest API Error', 'bp-better-messages');
                        }
                    }
                }

                if( $canDelete && $message->sender_id !== $user_id && true === $request->get_param( 'returnPaid' ) ){
                    $returned = Better_Messages_Points_Agreements::give_back( $message_id );

                    if( is_wp_error( $returned ) ){
                        $errors[]  = $returned->get_error_message();
                        $canDelete = false;
                    }
                }

                if( $canDelete ){
                    $is_system = $message->sender_id === 0 && is_string( $message->message ) && strpos( $message->message, '<!-- BM-SYSTEM-MESSAGE:' ) === 0;

                    if ( ! $is_system && Better_Messages()->moderation->keep_for_review( $message, $user_id ) ) {
                        Better_Messages()->moderation->hide_kept_message( $message_id, $message->thread_id );
                        $kept_for_review[] = $message_id;
                    } else {
                        Better_Messages()->functions->delete_message( $message_id, $message->thread_id );
                    }

                    $deleted_messages[] = $message_id;

                    if ( $is_system ) {
                        $hard_deleted_messages[] = $message_id;
                    }
                }
            }

            $return = [];

            if( $replaceMethod || ! empty( $kept_for_review ) ){
                $replaced_messages = $replaceMethod ? array_values( array_diff( $deleted_messages, $hard_deleted_messages ) ) : $kept_for_review;
                $removed_messages  = $replaceMethod ? $hard_deleted_messages : array_values( array_diff( $deleted_messages, $kept_for_review ) );
                if ( ! empty( $replaced_messages ) ) {
                    $return = Better_Messages()->api->get_messages(null, $replaced_messages);
                } else {
                    $return = array( 'users' => array(), 'messages' => array() );
                }
                if ( ! empty( $removed_messages ) ) {
                    $return['deleted'] = $removed_messages;
                }
            } else {
                $return['deleted'] = $deleted_messages;
            }

            $return['errors'] = $errors;

            return $return;
        }

        public function delete_thread( WP_REST_Request $request ){
            global $wpdb;

            $thread_id  = intval($request->get_param('id'));
            $user_id    = Better_Messages()->functions->get_current_user_id();

            $has_access = (bool) $wpdb->get_var( $wpdb->prepare( "
                SELECT COUNT(*)
                FROM " . bm_get_table('recipients') . "
                WHERE `thread_id`  = %d
                AND   `user_id`    = %d
            ", $thread_id, $user_id ) );

            if( ! apply_filters( 'bp_better_messages_can_delete_thread', $has_access, $thread_id, Better_Messages()->functions->get_current_user_id() ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to delete this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $delete_allowed = Better_Messages()->settings['restrictThreadsDeleting'] === '0';

            if( current_user_can('manage_options') ) {
                $delete_allowed = true;
            }

            if( ! $delete_allowed ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to delete this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $user_id = Better_Messages()->functions->get_current_user_id();

            Better_Messages()->functions->archive_thread( $user_id, $thread_id );
        }

        public function restore_thread( WP_REST_Request $request ){
            global $wpdb;

            $user_id = Better_Messages()->functions->get_current_user_id();
            $thread_id  = intval($request->get_param('id'));

            $has_access = (bool) $wpdb->get_var( $wpdb->prepare( "
                SELECT COUNT(*)
                FROM " . bm_get_table('recipients') . "
                WHERE `thread_id`  = %d
                AND   `user_id`    = %d
            ", $thread_id, $user_id ) );

            if ( ! $has_access ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to restore this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $delete_allowed = Better_Messages()->settings['restrictThreadsDeleting'] === '0';

            if( current_user_can('manage_options') ) {
                $delete_allowed = true;
            }

            if( ! $delete_allowed ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to restore this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $time = Better_Messages()->functions->get_microtime();

            $restored = $wpdb->update( bm_get_table('recipients'), array(
                'is_deleted'  => 0,
                'last_update' => $time
            ), array(
                'thread_id' => $thread_id,
                'user_id'   => $user_id
            ) );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_thread_self_update', $thread_id, $user_id );

            return !! $restored;
        }

        public function get_temp_id_message( $thread_id, $temp_id, $user_id = 0 ){
            global $wpdb;

            if( empty( $temp_id ) ) {
                return 0;
            }

            if( empty( $user_id ) ) {
                $user_id = Better_Messages()->functions->get_current_user_id();
            }

            $this->lock_temp_id( $thread_id, $user_id, $temp_id );

            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT `id` FROM `" . bm_get_table('messages') . "` WHERE `thread_id` = %d AND `sender_id` = %d AND `temp_id` = %s ORDER BY `id` DESC LIMIT 1",
                $thread_id, $user_id, $temp_id
            ) );
        }

        private function temp_id_lock_key( $thread_id, $user_id, $temp_id ){
            return 'temp_id|' . bm_get_table('messages') . '|' . (int) $thread_id . '|' . (int) $user_id . '|' . $temp_id;
        }

        private function lock_temp_id( $thread_id, $user_id, $temp_id ){
            $key = $this->temp_id_lock_key( $thread_id, $user_id, $temp_id );

            if( array_key_exists( $key, $this->temp_id_locks ) ) {
                return;
            }

            $lock = Better_Messages()->functions->lock( $key, 30 );

            if( ! is_string( $lock ) ) {
                return;
            }

            if( empty( $this->temp_id_locks ) ) {
                add_action( 'shutdown', array( $this, 'release_temp_id_locks' ) );
            }

            $this->temp_id_locks[ $key ] = $lock;
        }

        public function release_temp_id_lock( $thread_id, $user_id, $temp_id ){
            $key = $this->temp_id_lock_key( $thread_id, $user_id, $temp_id );

            if( ! isset( $this->temp_id_locks[ $key ] ) ) {
                return;
            }

            Better_Messages()->functions->unlock( $this->temp_id_locks[ $key ] );
            unset( $this->temp_id_locks[ $key ] );
        }

        public function release_temp_id_locks(){
            foreach( $this->temp_id_locks as $lock ) {
                Better_Messages()->functions->unlock( $lock );
            }

            $this->temp_id_locks = array();
        }

        public function get_message_update( $thread_id, $message_id ){
            $update = $this->get_messages( $thread_id, [ $message_id ] );

            $get_threads = Better_Messages()->api->get_threads( [ $thread_id ], false, false, true );

            if( isset( $get_threads['threads'][0] ) ) {
                $update['threads'][] = $get_threads['threads'][0];
            }

            return $update;
        }

        public function apply_temp_id( &$args, $temp_id, $temp_time = '' ){
            if( empty( $temp_id ) ) {
                return;
            }

            $args['temp_id'] = $temp_id;

            if( empty( $temp_time ) || ! Better_Messages()->realtime ) {
                return;
            }

            $time_diff = Better_Messages()->functions->get_microtime() - (int) $temp_time;

            if( $time_diff < 600000 && $time_diff > -600000 ) {
                $args['date_sent']  = gmdate( 'Y-m-d H:i:s', (int) ( $temp_time / 10000 ) );
                $args['created_at'] = $temp_time;
                $args['updated_at'] = $temp_time;
            }
        }

        public function send_message( WP_REST_Request $request ){
            $thread_id  = intval($request->get_param('id'));
            $temp_id    = sanitize_text_field($request->get_param('temp_id'));
            $temp_time  = sanitize_text_field($request->get_param('temp_time'));

            $raw_message = $request->get_param( 'message' );
            $content = apply_filters( 'better_messages_send_message_content',
                Better_Messages()->functions->filter_message_content( $raw_message ),
                $raw_message, $thread_id
            );

            $group_id = Better_Messages()->functions->get_thread_meta($thread_id, 'group_id');

            $group_thread = false;

            if( ! empty( $group_id ) ) {
                $group_thread = true;
            }

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            if ( $current_user_id === 0 ) {
                do_action( 'better_messages_on_message_not_sent', $thread_id, $temp_id, [] );

                return new WP_Error(
                    'rest_anonymous_sender',
                    _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $existing_message_id = $this->get_temp_id_message( $thread_id, $temp_id, $current_user_id );

            if ( $existing_message_id > 0 ) {
                return array(
                    'result'     => true,
                    'message_id' => $existing_message_id,
                    'thread_id'  => $thread_id,
                    'redirect'   => false,
                    'update'     => $this->get_message_update( $thread_id, $existing_message_id )
                );
            }

            $is_pending = (int) Better_Messages()->moderation->is_moderation_enabled( $current_user_id, $thread_id, false );

            $args = array(
                'sender_id'    => $current_user_id,
                'content'      => $content,
                'thread_id'    => $thread_id,
                'is_pending'   => $is_pending,
                'return'       => 'message_id',
                'group_thread' => $group_thread,
                'error_type'   => 'wp_error'
            );

            $meta = Better_Messages()->functions->filter_client_message_meta( $request->get_param('meta') );

            $this->apply_temp_id( $args, $temp_id, $temp_time );

            $uploaded_files = $request->get_param('files');

            if ( ! is_array($uploaded_files) || array_filter($uploaded_files, 'is_numeric') !== $uploaded_files ) {
                $uploaded_files = false;
            }

            if( count( $meta ) > 0 ){
                $args['meta_data'] = $meta;
            }

            if( trim($args['content']) == '') {
                if( $uploaded_files ){
                    $args['content'] .= '<!-- BM-ONLY-FILES -->';
                } else {
                    $errors['empty'] = _x('The message you were trying to send was empty', 'User tried to send empty message error', 'bp-better-messages');
                }
            } else if ($args['content'] === '0') {
                $args['content'] .= ' ';
            }

            $max_length = (int) Better_Messages()->settings['maximumMessageLength'];
            if ( $max_length > 0 && Better_Messages()->functions->message_text_length( $raw_message ) > $max_length ) {
                $errors['maxLength'] = sprintf(
                    _x( 'Message is too long. Maximum allowed length is %d characters', 'Send message error', 'bp-better-messages' ),
                    $max_length
                );
            }

            if( ! empty( $uploaded_files ) ){
                $args['attachments'] = $uploaded_files;
            }

            Better_Messages()->functions->before_message_send_filter( $args, $errors );

            $is_pending = (int) ( $args['is_pending'] ?? 0 );

            if( empty( $errors ) ){
                $message_id = Better_Messages()->functions->new_message( $args );

                if ( is_wp_error( $message_id ) ) {
                    $errors[] = $message_id->get_error_message();
                } else {
                    Better_Messages()->functions->messages_mark_thread_read( $thread_id );
                }
            }

            if( ! empty( $errors ) ) {
                do_action( 'better_messages_on_message_not_sent', $thread_id, $temp_id, $errors );

                $redirect = 'refresh';

                if( count( $errors ) === 1 && ( isset( $errors['empty'] ) || isset( $errors['restrictBadWord'] ) || isset( $errors['maxLength'] ) ) ){
                    $redirect = false;
                }

                $thread = $this->get_threads( [$thread_id] );

                return array(
                    'result'   => false,
                    'errors'   => $errors,
                    'update'   => $thread,
                    'redirect' => $redirect
                );
            } else {
                $update = false;

                $include_updated_data = ! isset( $args['temp_id'] ) || $is_pending || ! empty( $request->get_param('include_update') );

                if( $include_updated_data ) {
                    $update = $this->get_messages($thread_id, [$message_id]);

                    $get_threads = Better_Messages()->api->get_threads([$thread_id], false, false, true);

                    if (isset($get_threads['threads'][0])) {
                        $thread = $get_threads['threads'][0];
                        $update['threads'][] = $thread;
                    }
                }

                $result = array(
                    'result'     => true,
                    'message_id' => $message_id,
                    'thread_id'  => $thread_id,
                    'redirect'   => false
                );

                if( $update ){
                    $result['update'] = $update;
                }

                return $result;
            }
        }

        public function abort_fast_message( WP_REST_Request $request ){
            $thread_id = intval( $request->get_param('id') );
            $temp_id   = sanitize_text_field( $request->get_param('temp_id') );

            if ( empty( $temp_id ) || strpos( $temp_id, 'tmp_' . $thread_id . '_' ) !== 0 ) {
                return new WP_Error(
                    'rest_invalid_param',
                    _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                    array('status' => 400)
                );
            }

            do_action( 'better_messages_on_message_not_sent', $thread_id, $temp_id, [] );

            return array( 'result' => true );
        }

        public function forward_message( WP_REST_Request $request ){
            if( Better_Messages()->settings['enableForwardMessages'] !== '1' ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                    array('status' => rest_authorization_required_code())
                );
            }

            $message_id      = intval( $request->get_param('message_id') );
            $thread_ids      = (array) $request->get_param('thread_ids');
            $temp_id         = sanitize_text_field( (string) $request->get_param('temp_id') );
            $temp_time       = sanitize_text_field( (string) $request->get_param('temp_time') );
            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $original_message = Better_Messages()->functions->get_message( $message_id );

            $hidden_original = $original_message
                && ( ! Better_Messages()->functions->can_read_chat_messages( (int) $original_message->thread_id, $current_user_id )
                    || ( (int) $original_message->is_pending === 1 && (int) $original_message->sender_id !== (int) $current_user_id
                        && ! ( $current_user_id > 0 && user_can( $current_user_id, 'bm_can_administrate' ) ) ) );

            if( ! $original_message || $original_message->message === '<!-- BM-DELETED-MESSAGE -->' || $hidden_original ) {
                return new WP_Error(
                    'rest_not_found',
                    _x('Message not found', 'Rest API Error', 'bp-better-messages'),
                    array('status' => 404)
                );
            }

            $has_access = Better_Messages()->functions->check_access( $original_message->thread_id, $current_user_id );

            if( ! $has_access ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                    array('status' => rest_authorization_required_code())
                );
            }

            if( Better_Messages()->hooks->is_view_restricted( $current_user_id ) ) {
                return new WP_Error( 'rest_forbidden', Better_Messages()->settings['restrictViewMessagesMessage'], array( 'status' => 403 ) );
            }

            $forward_error = apply_filters( 'better_messages_can_forward_message', null, $original_message, $current_user_id );
            if ( is_wp_error( $forward_error ) ) {
                return $forward_error;
            }

            if( empty( $thread_ids ) ) {
                return new WP_Error(
                    'rest_invalid',
                    _x('No destination conversations specified', 'Rest API Error', 'bp-better-messages'),
                    array('status' => 400)
                );
            }

            $thread_ids = array_map( 'intval', $thread_ids );
            $thread_ids = array_filter( $thread_ids, function( $id ) { return $id > 0; } );
            $thread_ids = array_unique( $thread_ids );
            $thread_ids = array_slice( $thread_ids, 0, 20 );

            if( count( $thread_ids ) !== 1 ) {
                $temp_id   = '';
                $temp_time = '';
            }

            if( ! empty( $temp_id ) ) {
                $only_thread_id = (int) reset( $thread_ids );
                $existing_message_id = $this->get_temp_id_message( $only_thread_id, $temp_id, $current_user_id );

                if( $existing_message_id > 0 ) {
                    return array(
                        'result' => true,
                        'sent'   => array( $only_thread_id => $existing_message_id ),
                        'errors' => [],
                        'update' => $this->get_message_update( $only_thread_id, $existing_message_id ),
                    );
                }
            }

            $content = $original_message->message;
            $show_attribution = Better_Messages()->settings['forwardMessagesAttribution'] === '1';

            $original_attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );
            $attachment_ids = [];
            if( is_array( $original_attachments ) && count( $original_attachments ) > 0 ) {
                $attachment_ids = array_keys( $original_attachments );
            }

            $voice_attachment_id = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages', true );
            $video_attachment_id = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_video_messages', true );

            $on_network = Better_Messages()->network->is_active();
            $files_site = $on_network ? Better_Messages()->network->files_site( $message_id ) : 0;

            if( $on_network && $files_site === 0 ) {
                $attachment_ids      = [];
                $voice_attachment_id = 0;
                $video_attachment_id = 0;
            }

            $results = [];
            $errors  = [];

            global $bp_better_messages_restrict_send_message;

            foreach( $thread_ids as $thread_id ) {
                $can_reply = Better_Messages()->functions->check_access( $thread_id, $current_user_id, 'reply' );

                if( ! $can_reply ) {
                    $errors[ $thread_id ] = _x('Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages');
                    continue;
                }

                $bp_better_messages_restrict_send_message = [];

                $policy_errors = $this->get_send_policy_errors( $thread_id, $current_user_id, $can_reply );

                if( ! empty( $policy_errors ) ) {
                    $errors[ $thread_id ] = implode( ' ', $policy_errors );
                    continue;
                }

                $meta_data = array(
                    'forwarded_from_message' => $message_id,
                );

                if( $files_site > 0 ) {
                    $meta_data[ Better_Messages_Network::FILES_SITE ] = $files_site;
                }

                if( $show_attribution ) {
                    $existing_forwarded_user = Better_Messages()->functions->get_message_meta( $message_id, 'forwarded_from_user', true );
                    if( $existing_forwarded_user ) {
                        $meta_data['forwarded_from_user'] = (int) $existing_forwarded_user;
                    } else {
                        $meta_data['forwarded_from_user'] = (int) $original_message->sender_id;
                    }
                }

                if( ! empty( $voice_attachment_id ) ) {
                    $meta_data['bpbm_voice_messages'] = (int) $voice_attachment_id;
                }

                if( ! empty( $video_attachment_id ) ) {
                    $meta_data['bpbm_video_messages'] = (int) $video_attachment_id;
                }

                $args = array(
                    'sender_id'    => $current_user_id,
                    'content'      => $content,
                    'thread_id'    => $thread_id,
                    'is_pending'   => (int) Better_Messages()->moderation->is_moderation_enabled( $current_user_id, $thread_id, false ),
                    'return'       => 'message_id',
                    'error_type'   => 'wp_error',
                    'meta_data'    => $meta_data,
                    'points_files' => ! empty( $attachment_ids ),
                );

                $this->apply_temp_id( $args, $temp_id, $temp_time );

                $send_errors = [];
                Better_Messages()->functions->before_message_send_filter( $args, $send_errors );

                if( ! empty( $send_errors ) ) {
                    $errors[ $thread_id ] = implode( ' ', $send_errors );
                    continue;
                }

                $new_message_id = Better_Messages()->functions->new_message( $args );

                if( is_wp_error( $new_message_id ) ) {
                    $errors[ $thread_id ] = $new_message_id->get_error_message();
                } else {
                    Better_Messages()->network->run( $files_site, function () use ( $attachment_ids, $voice_attachment_id, $video_attachment_id, $new_message_id ) {
                        if( ! empty( $attachment_ids ) ) {
                            $attachment_meta = [];
                            foreach( $attachment_ids as $att_id ) {
                                $url = wp_get_attachment_url( $att_id );
                                if( $url ) {
                                    $attachment_meta[ $att_id ] = $url;
                                    add_post_meta( $att_id, 'bp-better-messages-message-id', $new_message_id );
                                    update_post_meta( $att_id, 'bp-better-messages-last-forwarded', time() );
                                }
                            }
                            if( ! empty( $attachment_meta ) ) {
                                Better_Messages()->functions->update_message_meta( $new_message_id, 'attachments', $attachment_meta );
                            }
                        }

                        if( ! empty( $voice_attachment_id ) ) {
                            add_post_meta( (int) $voice_attachment_id, 'bp-better-messages-message-id', $new_message_id );
                        }

                        if( ! empty( $video_attachment_id ) ) {
                            add_post_meta( (int) $video_attachment_id, 'bp-better-messages-message-id', $new_message_id );
                        }
                    } );

                    $results[ $thread_id ] = $new_message_id;
                }
            }

            $response = array(
                'result' => empty( $errors ),
                'sent'   => $results,
                'errors' => $errors,
            );

            if( ! empty( $temp_id ) && count( $results ) === 1 ) {
                $sent_thread_id = (int) array_key_first( $results );
                $response['update'] = $this->get_message_update( $sent_thread_id, (int) $results[ $sent_thread_id ] );
            }

            return $response;
        }

        public function save_message( WP_REST_Request $request ){
            if( Better_Messages()->settings['allowEditMessages'] !== '1' ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                    array('status' => rest_authorization_required_code())
                );
            }

            global $wpdb;

            $user_id     = Better_Messages()->functions->get_current_user_id();
            $thread_id   = intval( $request->get_param('id') );
            $message_id  = intval( $request->get_param('message_id') );
            $raw_message = $request->get_param('message');
            $content     = Better_Messages()->functions->filter_message_content( $raw_message );

            $content = apply_filters( 'better_messages_send_message_content', $content, $raw_message, $thread_id );

            if( trim($content) == '') {
                return new WP_Error(
                    'rest_forbidden',
                    __( 'Message content was empty.', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_read_only( $thread_id ) ) {
                return new WP_Error(
                    'rest_forbidden',
                    Better_Messages_E2E_Encryption::read_only_message(),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' )
                && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
                && ! Better_Messages_E2E_Encryption::is_valid_e2e_ciphertext( $content )
            ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Messages in encrypted conversations must be encrypted. Please reload the page and try again.', 'E2E Encryption', 'bp-better-messages' ),
                    array( 'status' => 400 )
                );
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' )
                && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
                && Better_Messages_E2E_Encryption::is_under_another_key( $thread_id, $content )
            ) {
                return new WP_Error(
                    Better_Messages_E2E_Encryption::OLD_KEY,
                    _x( 'Messages in encrypted conversations must be encrypted. Please reload the page and try again.', 'E2E Encryption', 'bp-better-messages' ),
                    array( 'status' => 409 )
                );
            }

            $max_length = (int) Better_Messages()->settings['maximumMessageLength'];
            if ( $max_length > 0 && Better_Messages()->functions->message_text_length( $raw_message ) > $max_length ) {
                return new WP_Error(
                    'too_long',
                    sprintf(
                        _x( 'Message is too long. Maximum allowed length is %d characters', 'Edit message error', 'bp-better-messages' ),
                        $max_length
                    ),
                    array( 'status' => 400 )
                );
            }

            $old_message_row     = $wpdb->get_row( $wpdb->prepare( "SELECT message, thread_id FROM " . bm_get_table('messages') ." WHERE id = %d AND sender_id = %d", $message_id, $user_id ) );

            if ( $old_message_row && null === Better_Messages()->encryption->open_or_null( $old_message_row->message, $old_message_row->thread_id ) ) {
                return new WP_Error(
                    'better_messages_encryption_unreadable',
                    _x( 'This message cannot be edited while the encryption key of this site is missing', 'Edit message error', 'bp-better-messages' ),
                    array( 'status' => 409 )
                );
            }

            $old_message_content = $old_message_row ? Better_Messages()->encryption->open_message( $old_message_row->message, $old_message_row->thread_id ) : null;

            $forwarded_from = Better_Messages()->functions->get_message_meta( $message_id, 'forwarded_from_user', true );
            if( Better_Messages()->settings['enableForwardMessages'] === '1' && $forwarded_from ){
                return new WP_Error(
                    'rest_forbidden',
                    _x('Forwarded messages cannot be edited', 'Rest API Error', 'bp-better-messages'),
                    array('status' => rest_authorization_required_code())
                );
            }

            $old_message = $old_message_content;

            $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );
            if( is_array( $attachments ) && count( $attachments ) > 0 ) {
                foreach ($attachments as $attachment) {
                    $old_message_content = str_replace($attachment, '', $old_message_content);
                }
            }

            $old_message_content = trim($old_message_content);

            $update_message = str_replace( $old_message_content, $content, $old_message );

            $message = Better_Messages()->encryption->open_row( $wpdb->get_row($wpdb->prepare(
                "SELECT *
                FROM `" . bm_get_table('messages') . "`
                WHERE `thread_id` = %d
                AND `id` = %d
                AND `sender_id` = %d"
                , $thread_id, $message_id, $user_id)
            ) );

            if( ! $message ) {
                return new WP_Error(
                    'rest_forbidden',
                    __( 'Message not found', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $edit_time_limit = (int) Better_Messages()->settings['editMessageTimeLimit'];
            if ( $edit_time_limit > 0 && ! current_user_can( 'bm_can_administrate' ) ) {
                $threshold = Better_Messages()->functions->to_microtime( time() - $edit_time_limit * MINUTE_IN_SECONDS );

                if ( (int) $message->created_at < $threshold ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'The edit time limit for this message has expired.', 'Rest API Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            }

            $edit_args = array(
                'sender_id'  => $user_id,
                'thread_id'  => $thread_id,
                'message_id' => $message_id,
                'content'    => $content,
            );

            $edit_errors = array();

            Better_Messages()->functions->before_message_edit_filter( $edit_args, $edit_errors );

            if ( ! empty( $edit_errors ) ) {
                return array(
                    'result' => false,
                    'errors' => $edit_errors,
                );
            }

            if ( isset( $edit_args['content'] ) && is_string( $edit_args['content'] ) && $edit_args['content'] !== $content ) {
                $update_message = str_replace( $old_message_content, $edit_args['content'], $old_message );
            }

            $args = array(
                'sender_id'   => $user_id,
                'thread_id'   => $thread_id,
                'content'     => $update_message,
                'message_id'  => $message_id,
                'return'      => 'message_id',
                'send_push'   => false,
                'mobile_push' => true
            );

            Better_Messages()->functions->record_message_edit_history( $message_id, $old_message_content );

            Better_Messages()->functions->update_message( $args );

            return Better_Messages_Rest_Api()->get_messages( $thread_id, [ $message_id ] );
        }

        public function mute_thread(WP_REST_Request $request) {
            $thread_id = intval( $request->get_param('id') );
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $levels    = Better_Messages()->notification_levels;

            $stored = $levels->get_stored_level( $thread_id, $user_id );

            if( is_null( $stored ) ) return false;

            if( $stored !== Better_Messages_Notification_Levels::NONE ){
                $result = $levels->set_user_level( $thread_id, $user_id, 'none' );

                if( is_wp_error( $result ) ) return false;
            }

            return true;
        }

        public function unmute_thread(WP_REST_Request $request) {
            $thread_id = intval( $request->get_param('id') );
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $levels    = Better_Messages()->notification_levels;

            $stored = $levels->get_stored_level( $thread_id, $user_id );

            if( is_null( $stored ) ) return false;

            if( $levels->resolve_level( $stored, $thread_id ) === 'none' ){
                $level = ( ! $levels->is_one_to_one( $thread_id ) && $levels->get_thread_default_level( $thread_id ) === 'none' ) ? 'all' : 'default';

                $result = $levels->set_user_level( $thread_id, $user_id, $level );

                if( is_wp_error( $result ) ) return false;
            }

            return true;
        }

        public function set_thread_notifications( WP_REST_Request $request ) {
            $thread_id = intval( $request->get_param('id') );
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $level     = sanitize_key( (string) $request->get_param('level') );
            $minutes   = intval( $request->get_param('minutes') );
            $levels    = Better_Messages()->notification_levels;

            if( ! in_array( $level, array( 'default', 'all', 'mentions', 'none' ), true ) ){
                return new WP_Error( 'invalid_level', _x( 'This notification level is not available here', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if( $minutes > 0 && ! in_array( $minutes, Better_Messages_Notification_Levels::snooze_durations(), true ) ){
                return new WP_Error( 'invalid_duration', _x( 'This duration is not available', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $result = $levels->set_user_level( $thread_id, $user_id, $level, max( 0, $minutes ) );

            if( is_wp_error( $result ) ){
                return $result;
            }

            return $levels->thread_payload( $thread_id, $user_id );
        }

        public function get_user_suggestions(){
            $user_ids = apply_filters('better_messages_predefined_suggestions_user_ids', []);

            if( ! is_array( $user_ids ) || count( $user_ids ) === 0 ){
                $total_to_get = 12;

                $friends = Better_Messages()->functions->get_friends_sorted( Better_Messages()->functions->get_current_user_id(), $total_to_get );

                $user_ids = [];

                if( count( $friends ) > 0 ) {
                    foreach ( $friends as $user_id => $time ){
                        $user_ids[] = $user_id;
                        $total_to_get--;
                    }
                }

                $get_all_users = $total_to_get > 0;

                if( Better_Messages()->functions->is_only_friends_mode() ){
                    $get_all_users = false;
                }

                if( current_user_can('manage_options') ){
                    $get_all_users = true;
                }

                if( $get_all_users ) {
                    if ( Better_Messages()->settings['searchAllUsers'] === '1' || ! Better_Messages()->functions->is_friends_active() ) {
                        $other_users = Better_Messages()->functions->get_users_sorted( Better_Messages()->functions->get_current_user_id(), array_keys($friends), $total_to_get );

                        if (count($other_users) > 0) {
                            foreach ($other_users as $user_id => $time) {
                                $user_ids[] = $user_id;
                            }
                        }
                    }
                }
            }

            $user_ids = array_values( array_filter( $user_ids, function( $user_id ){
                return Better_Messages()->functions->is_valid_user_id( $user_id );
            } ) );

            return $user_ids;

        }

        public function get_suggestions( WP_REST_Request $request ){
            global $wpdb;

            $search     = sanitize_text_field($request->get_param('search'));
            $thread_id  = intval( $request->get_param('threadId') );
            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $exclude_sql = '';
            $exclude = [];
            $exclude_current_user = true;


            if( $thread_id > 0 ){
                $exclude = array_unique(array_merge($exclude, array_map('intval', array_keys(Better_Messages()->functions->get_recipients( $thread_id )))));

                if( count( $exclude ) > 0 ){
                    $exclude_sql = " AND `ID` NOT IN (" . implode(',', $exclude) . ") ";
                }

                $exclude_current_user = false;
            } else {
                $exclude[] = $current_user_id;
            }

            if( Better_Messages()->settings['disableUsersSearch'] === '1' ){
                $sql = $wpdb->prepare("
                    SELECT ID 
                    FROM `{$wpdb->users}`
                    WHERE `user_login` LIKE %s
                    OR `user_nicename` LIKE %s
                    OR `display_name`  LIKE %s 
                    {$exclude_sql}
                    LIMIT 0,1", $search, $search, $search);

                $user_id = $wpdb->get_var($sql);

                if( $user_id ) {
                    return [Better_Messages()->functions->rest_user_item($user_id)];
                } else {
                    return [];
                }
            }

            $count = apply_filters('better_messages_search_users_limit', 50 );

            $suggestions = Better_Messages_Search()->get_users_results( $search, $current_user_id, $exclude, $exclude_current_user, $count );

            if ( $thread_id > 0 && class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id ) ) {
                $suggestions = array_filter( $suggestions, function( $uid ) {
                    return ! ( $uid < 0 && isset( Better_Messages()->ai ) && Better_Messages()->ai->get_bot_id_from_user( $uid ) );
                } );
            }

            $users = [];

            if ( count( $suggestions ) > 0 ) {
                foreach ( $suggestions as $suggestion ) {
                    $item = Better_Messages()->functions->rest_user_item( $suggestion );
                    $users[] = $item;
                }
            }

            return $users;
        }

        public function get_messages( $thread_id = null, $message_ids = [], $added_users = [], $count = 80, $apply_filters = true ){
            global $wpdb;

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $return = [
                'users' => [],
                'messages' => []
            ];

            Better_Messages()->network->settle_of_user( $current_user_id );

            $mode = 'standard';

            if( is_int( $message_ids ) ) {
                $mode = 'changed_since';

                if( is_int( $thread_id ) ){
                    $mode = 'from_message';
                }
            }

            $pending_sql = user_can( $current_user_id, 'bm_can_administrate' ) ? "" : $wpdb->prepare(" AND ( `messages`.`is_pending` != 1 OR `messages`.`sender_id` = %d )", $current_user_id );

            if( $mode === 'from_message' ){
                $messages = Better_Messages()->functions->get_messages( $thread_id, $message_ids, 'from_message', $count );
            } else if( $mode === 'changed_since' ) {
                $sql = $wpdb->prepare("SELECT messages.*
                FROM " . bm_get_table('messages') . " messages
                INNER JOIN " . bm_get_table('recipients') . " recipients
                    ON messages.`thread_id` = recipients.`thread_id`
                    AND recipients.user_id = %d
                WHERE `messages`.`updated_at` > %d
                $pending_sql", $current_user_id, $message_ids);

                $messages = $wpdb->get_results($sql);
            } else {
                $message_ids = array_map('intval', $message_ids);

                if( !! $thread_id && count( $message_ids ) > 0 ) {
                    $query = $wpdb->prepare( "
                        SELECT id, thread_id, sender_id, message, created_at, updated_at, temp_id, is_pending
                        FROM  " . bm_get_table('messages') . " messages
                        WHERE `thread_id` = %d
                        AND `id` IN (" . implode(',', $message_ids) . ")
                        $pending_sql
                        ORDER BY `created_at` DESC
                        ", $thread_id );

                    $messages = $wpdb->get_results( $query );
                } elseif ( ! $thread_id && count( $message_ids ) > 0 ) {
                    $query = "
                        SELECT id, thread_id, sender_id, message, created_at, updated_at, temp_id, is_pending
                        FROM  " . bm_get_table('messages') . " messages
                        WHERE `id` IN (" . implode(',', $message_ids) . ")
                        $pending_sql
                        ORDER BY `created_at` DESC
                    ";

                    $messages = $wpdb->get_results( $query );
                } else {
                    $messages = Better_Messages()->functions->get_messages( $thread_id, false, 'last_messages', $count );
                }
            }

            $messages = Better_Messages()->network->without_waiting( $messages );

            if( count ( $messages ) === 0 ) {
                return $return;
            }

            $messages = Better_Messages()->encryption->open_rows( $messages );

            if ( function_exists( 'Better_Messages_Files' ) ) {
                Better_Messages_Files()->prime_messages( wp_list_pluck( $messages, 'id' ) );
            }

            Better_Messages_Points_Reading::ahead( $messages, [ $current_user_id ] );

            if ( function_exists( 'Better_Messages_Locked' ) ) {
                Better_Messages_Locked()->ahead( wp_list_pluck( $messages, 'id' ), $current_user_id );
            }

            $user_ids   = [];
            $thread_ids = [];

            foreach( $messages as $key => $message ){
                $messages[ $key ]->message_id = (int) $message->id;
                unset($messages[ $key ]->id);
                $is_pending     = (int) $message->is_pending;
                unset($messages[ $key ]->is_pending);
                $user_id        = (int) $message->sender_id;
                $_thread_id     = (int) $message->thread_id;
                $user_ids[]     = $user_id;
                $thread_ids[]   = $_thread_id;
                $message->updated_at = (int) $message->updated_at;
                $message->created_at = (int) $message->created_at;

                $messages[ $key ]->sender_id  = $user_id;
                $messages[ $key ]->thread_id  = $_thread_id;

                $meta = [];
                if( $is_pending === 1 ){
                    $meta['isPending'] = true;
                    $meta = Better_Messages()->anti_spam->pending_meta( $meta, (int) $message->message_id, (int) $user_id );
                }

                $last_edit_time = Better_Messages()->functions->get_message_last_edit( $message->message_id );

                if( $last_edit_time ){
                    $meta['lastEdit'] = $last_edit_time;
                }

                $meta = Better_Messages()->network->message_meta( (int) $message->message_id, (int) $message->thread_id, $message->message, $meta );
                if( empty( $meta ) ) $meta = (object) [];
                $messages[ $key ]->meta = $meta;

                if( $apply_filters ) {
                    $messages[$key]->favorited = (Better_Messages()->functions->is_message_starred($message->message_id, $current_user_id)) ? 1 : 0;
                    $messages[$key]->message   = Better_Messages()->functions->format_message($message->message, (int) $message->message_id, 'stack', $current_user_id);

                    foreach ( (array) apply_filters( 'better_messages_rest_message_user_fields', array(), (int) $message->message_id, (int) $message->thread_id, $current_user_id, $meta ) as $field => $value ) {
                        $messages[$key]->{$field} = $value;
                    }
                } else {
                    $messages[$key]->favorited = 0;
                }
            }

            if( is_null($thread_id) ) {
                $thread_ids = array_unique($thread_ids);
                $result = $this->get_threads( $thread_ids, false );
                $return['threads'] = $result['threads'];
                $return['users']   = $result['users'];
            } else {
                $user_ids = array_unique( $user_ids );

                foreach ( $user_ids as $user_id ){
                    if ( $user_id === 0 ) continue;
                    if ( in_array($user_id, $added_users ) ) continue;

                    $return['users'][] = Better_Messages()->functions->rest_user_item( $user_id, $apply_filters );

                    $added_users[] = $user_id;
                }
            }

            $return['messages'] = $messages;

            return $return;
        }

        public function get_changed_threads( $since, $user_id ){
            global $wpdb;

            return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT thread_id
            FROM " . bm_get_table('recipients') . "
            WHERE `user_id` = %d
            AND `last_update` > %d
            ", $user_id, $since ) ) );
        }

        public function get_changed_users( $since ){
            global $wpdb;

            $user_id = Better_Messages()->functions->get_current_user_id();

            return array_map( 'intval', $wpdb->get_col(
                $wpdb->prepare(" SELECT ID
                FROM `" . bm_get_table('users') . "`
                WHERE `last_changed` > %d
                AND `ID` != %d
                ", $since, $user_id ) ) );
        }

        public function check_missing_threads( $user_id, $thread_ids = [] ){
            global $wpdb;

            $thread_ids = array_map( 'intval', $thread_ids );

            if( count( $thread_ids ) === 0 ) return [];

            $thread_ids = array_map( 'intval', $thread_ids );

            $placeholders = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

            $sql = $wpdb->prepare( "
                SELECT threads.id
                FROM " . bm_get_table('threads') . " threads
                WHERE threads.id IN ( $placeholders )
                  AND (
                    threads.type = 'chat-room'
                    OR EXISTS (
                        SELECT 1
                        FROM " . bm_get_table('recipients') . " r
                        WHERE r.thread_id = threads.id
                          AND r.user_id = %d
                          AND r.is_deleted = 0
                        LIMIT 1
                    )
                  )
            ", array_merge( $thread_ids, [ $user_id ] ) );

            $existing = array_map( 'intval', $wpdb->get_col( $sql ) );

            return array_values(array_diff( $thread_ids, $existing ));
        }

        private function notifies_while_hidden_sql(){
            global $wpdb;

            return $wpdb->prepare( "EXISTS (
                SELECT 1 FROM " . bm_get_table('threadsmeta') . " `notifies`
                WHERE `notifies`.`bm_thread_id` = `threads`.`id`
                AND `notifies`.`meta_key` = %s
                AND `notifies`.`meta_value` = '1'
            )", Better_Messages_Notification_Levels::NOTIFY_HIDDEN );
        }

        public function check_unloaded_threads( $user_id, $thread_ids = [] ){
            global $wpdb;

            $thread_ids = array_map( 'intval', $thread_ids );

            $exclude_sql = '';
            if( count( $thread_ids ) > 0 ) $exclude_sql = "`threads`.`id` NOT IN(" . implode(',', $thread_ids ) . ") AND ";

            $sql = $wpdb->prepare("
                SELECT
                `threads`.`id` as `thread_id`,
                ( SELECT `id`
                    FROM " . bm_get_table('messages') . "
                    WHERE `thread_id` = `threads`.`id`
                    ORDER BY `created_at` DESC
                    LIMIT 1
                ) as `message_id`,
                COALESCE(" . Better_Messages()->functions->thread_last_message_at_expr() . ", 0) as `created_at`
                FROM " . bm_get_table('threads') . " threads
                INNER JOIN " . bm_get_table('recipients') . " recipients
                    ON threads.`id` = recipients.`thread_id`
                LEFT JOIN " . bm_get_table('messages') . " messages
                    ON recipients.`thread_id` = messages.`thread_id`
                LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                    ( threadsmeta.`bm_thread_id` = threads.`id`
                AND threadsmeta.meta_key = 'exclude_from_threads_list' )
                " . Better_Messages()->functions->threads_emptied_join_sql() . "
                WHERE
                    {$exclude_sql}
                    recipients.`user_id` = %d
                    AND recipients.`is_deleted` = 0
                    AND recipients.`unread_count` != 0
                    AND ( `threadsmeta`.`meta_value` IS NULL OR " . $this->notifies_while_hidden_sql() . " )
                    AND " . Better_Messages()->functions->threads_listed_sql() . "
                    " . Better_Messages()->functions->threads_order_sql( true ) . "
                    ", $user_id);

            $results = $wpdb->get_results( $sql, ARRAY_A );

            $this->unread_threads_left = max( 0, count( $results ) - self::UNREAD_THREADS_BATCH );

            $results = array_slice( $results, 0, self::UNREAD_THREADS_BATCH );

            $unloaded_unread_count = count( $results );

            if( $unloaded_unread_count < 20 ){
                $toLoad             = 20 - $unloaded_unread_count;
                $unread_thread_ids = array_map( 'intval', array_column( $results, 'thread_id' ));

                $exclude_sql = '';
                if( count( $unread_thread_ids ) > 0 ) {
                    $exclude_sql = "`threads`.`id` NOT IN(" . implode(',', $unread_thread_ids ) . ") AND ";
                }

                $sql = $wpdb->prepare("
                    SELECT
                    `threads`.`id`    	         as `thread_id`,
                    ( SELECT `id`
                        FROM " . bm_get_table('messages') . "
                        WHERE `thread_id` = `threads`.`id`
                        ORDER BY `created_at` DESC
                        LIMIT 1
                    ) as `message_id`,
                    COALESCE(" . Better_Messages()->functions->thread_last_message_at_expr() . ", 0) as `created_at`
                    FROM " . bm_get_table('threads') . " threads
                    INNER JOIN " . bm_get_table('recipients') . " recipients
                        ON threads.`id` = recipients.`thread_id`
                    LEFT JOIN " . bm_get_table('messages') . " messages
                        ON recipients.`thread_id` = messages.`thread_id`
                    LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                        ( threadsmeta.`bm_thread_id` = threads.`id`
                    AND threadsmeta.meta_key = 'exclude_from_threads_list' )
                    " . Better_Messages()->functions->threads_emptied_join_sql() . "
                    WHERE
                        {$exclude_sql}
                        recipients.`user_id` = %d
                        AND recipients.`is_deleted` = 0
                        AND `threadsmeta`.`meta_value` IS NULL
                        AND " . Better_Messages()->functions->threads_listed_sql() . "
                    " . Better_Messages()->functions->threads_order_sql( true ) . "
                        LIMIT 0, %d
                        ", $user_id, $toLoad);

                $results = array_merge( $results, $wpdb->get_results( $sql, ARRAY_A ) );
            }


            $results = array_column( Better_Messages()->network->without_waiting( $results ), 'thread_id' );
            sort( $results );

            $unloadedThreads = [];
            foreach( $results as $thread_id ){
                if( ! in_array( $thread_id, $thread_ids ) ){
                    $unloadedThreads[] = (string) $thread_id;
                }
            }

            return $unloadedThreads;
        }

        public function get_deleted_messages( $since, $user_id = 0 ){
            global $wpdb;

            $hidden_sql = '';

            if( (int) $user_id !== 0 && ! user_can( (int) $user_id, 'bm_can_administrate' ) ){
                $hidden_sql = $wpdb->prepare( " OR ( `messages`.`is_pending` = 1 AND `messages`.`sender_id` <> %d )", (int) $user_id );
            }

            return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT messagesmeta.bm_message_id
            FROM " . bm_get_table('messages') . " messages
            RIGHT JOIN " . bm_get_table('meta') . " messagesmeta ON
                `messagesmeta`.`bm_message_id` = `messages`.`id`
            WHERE messagesmeta.meta_value > %d
            AND messagesmeta.meta_key = 'bm_deleted_time'
            AND ( `messages`.`id` IS NULL" . $hidden_sql . " )", $since ) ) );
        }

        public function load_more( WP_REST_Request $request ){
            global $wpdb;

            $thread_id   = intval($request->get_param('id'));
            $message_ids = array_map('intval', $request->get_param('loaded'));
            $to          = intval($request->get_param('to'));
            $mode        = sanitize_text_field($request->get_param('mode'));

            $return = [
                'messages' => [],
                'users' => []
            ];

            if( ! Better_Messages()->functions->can_read_chat_messages( $thread_id, Better_Messages()->functions->get_current_user_id() ) ){
                return $return;
            }

            $missed_messages = Better_Messages()->functions->get_missed_message_ids( $thread_id, $message_ids );

            if( count( $missed_messages ) > 0 ){
                $message_ids = array_unique( array_merge( $message_ids, $missed_messages ) );
                $get_missed_messages = $this->get_messages( $thread_id, $missed_messages );
                $return['messages'] = array_merge($return['messages'], $get_missed_messages['messages']);
                $return['users']    = array_merge($return['users'], $get_missed_messages['users']);
            }

            $lazyLoadCount = 80;

            $from = 0;
            if( count( $message_ids ) > 0 ){
                $from = min( $message_ids );
            }

            if( $mode === 'until' ){
                $sql = $wpdb->prepare("
                SELECT `created_at`
                FROM `" . bm_get_table('messages') . "`
                WHERE `thread_id` = %d
                AND `id` = %d", $thread_id, $to );

                $from_time = $wpdb->get_var( $sql );

                if( $from_time ) {
                    $sql = $wpdb->prepare("
                    SELECT id
                    FROM `" . bm_get_table('messages') . "`
                    WHERE `thread_id` = %d
                    AND `created_at` >= %d
                    ORDER BY `created_at` DESC", $thread_id, $from_time);

                    $from = array_map('intval', $wpdb->get_col($sql));
                } else {
                    return new WP_Error(
                        'rest_forbidden',
                        __( 'Message not found in this conversation', 'bp-better-messages' ),
                        array( 'status' => 400 )
                    );
                }
            } else if( $mode === 'around' ){
                $sql = $wpdb->prepare("
                SELECT `created_at`
                FROM `" . bm_get_table('messages') . "`
                WHERE `thread_id` = %d
                AND `id` = %d", $thread_id, $to );

                $from_time = $wpdb->get_var( $sql );

                if( $from_time ) {
                    $older = $wpdb->get_col( $wpdb->prepare("
                    SELECT id
                    FROM `" . bm_get_table('messages') . "`
                    WHERE `thread_id` = %d
                    AND `created_at` <= %d
                    ORDER BY `created_at` DESC
                    LIMIT %d", $thread_id, $from_time, $lazyLoadCount + 1 ) );

                    $newer = $wpdb->get_col( $wpdb->prepare("
                    SELECT id
                    FROM `" . bm_get_table('messages') . "`
                    WHERE `thread_id` = %d
                    AND `created_at` > %d
                    ORDER BY `created_at` ASC
                    LIMIT %d", $thread_id, $from_time, $lazyLoadCount ) );

                    $from = array_map('intval', array_merge( $older, $newer ) );
                } else {
                    return new WP_Error(
                        'rest_forbidden',
                        __( 'Message not found in this conversation', 'bp-better-messages' ),
                        array( 'status' => 400 )
                    );
                }
            } else if( $mode === 'newer' ){
                $sql = $wpdb->prepare("
                SELECT `created_at`
                FROM `" . bm_get_table('messages') . "`
                WHERE `thread_id` = %d
                AND `id` = %d", $thread_id, $to );

                $from_time = $wpdb->get_var( $sql );

                if( $from_time ) {
                    $sql = $wpdb->prepare("
                    SELECT id
                    FROM `" . bm_get_table('messages') . "`
                    WHERE `thread_id` = %d
                    AND `created_at` > %d
                    ORDER BY `created_at` ASC
                    LIMIT %d", $thread_id, $from_time, $lazyLoadCount );

                    $from = array_map('intval', $wpdb->get_col($sql));
                } else {
                    return new WP_Error(
                        'rest_forbidden',
                        __( 'Message not found in this conversation', 'bp-better-messages' ),
                        array( 'status' => 400 )
                    );
                }
            } else if( $from > 0 && $to > 0 ){
                $sql = $wpdb->prepare("
                SELECT `created_at`
                FROM `" . bm_get_table('messages') . "` 
                WHERE `thread_id` = %d 
                AND `id` = %d", $thread_id, $from );

                $from_time = $wpdb->get_var( $sql );

                if( $from_time ) {
                    $sql = $wpdb->prepare("SELECT id
                FROM `" . bm_get_table('messages') . "` 
                WHERE `thread_id` = %d 
                AND `created_at` < %d
                ORDER BY `created_at` DESC
                LIMIT %d, %d", $thread_id, $from_time, 0, $lazyLoadCount);

                    $from = array_map('intval', $wpdb->get_col($sql));
                } else {
                    $from = [];
                }
            }

            if( is_array( $from ) && count( $from ) === 0 ){
                return $return;
            }

            $get_messages = $this->get_messages( $thread_id, $from, array_column($return['users'], 'user_id') );

            if( ! empty($get_messages['messages']) ) $return['messages'] = array_merge($return['messages'], $get_messages['messages']);
            if( ! empty($get_messages['users']) )    $return['users']    = array_merge($return['users'], $get_messages['users']);

            return $return;
        }

        public function search_participants( WP_REST_Request $request ){
            global $wpdb;

            $thread_id   = intval($request->get_param('id'));
            $search      = '%' . sanitize_text_field( $request->get_param('search') ) . '%';

            if( ! Better_Messages()->functions->can_list_participants( $thread_id, Better_Messages()->functions->get_current_user_id() ) ){
                return [];
            }

            $sql = $wpdb->prepare( "SELECT user_id
                FROM `" . bm_get_table('recipients') . "` `recipients`
            RIGHT JOIN `" . bm_get_table('users') . "` `user_index`
                ON `recipients`.`user_id` = `user_index`.`ID`
            WHERE `recipients`.`thread_id` = %d
            AND ( 
                `user_nicename` LIKE %s
                OR `display_name` LIKE %s
                OR `first_name` LIKE %s
                OR `last_name` LIKE %s
                OR `nickname` LIKE %s
            )
            ORDER BY `user_index`.`last_activity` DESC", $thread_id, $search, $search, $search, $search, $search );

            $results = $wpdb->get_col( $sql );

            $users = [];

            if( count( $results ) > 0 ){
                foreach( $results as $user_id ){
                    $users[] = Better_Messages()->functions->rest_user_item( $user_id );
                }
            }

            return $users;
        }

        public function get_thread( WP_REST_Request $request ) {
            global $wpdb;

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $thread_id   = intval($request->get_param('id'));

            $message_ids = (array) $request->get_param('messages');

            $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $thread_type === 'chat-room' ){
                Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
                    if( $chat_id > 0 ) {
                        Better_Messages_Chats()->sync_auto_add_users_on_open( $chat_id );
                    }
                } );
            }

            $return     = $this->get_threads( [ $thread_id ], false );

            Better_Messages()->functions->messages_mark_thread_read( $thread_id, Better_Messages()->functions->get_current_user_id() );

            $return['threads'][0]['unread'] = 0;
            $return['threads'][0]['mentions'] = [];

            if( ! Better_Messages()->functions->can_read_chat_messages( $thread_id, $current_user_id ) ){
                $return['messages'] = [];
                return $return;
            }

            $added_user_ids     = array_column($return['users'], 'user_id');

            $tail_count   = 80;
            $get_messages = $this->get_messages($thread_id, [], $added_user_ids, $tail_count);

            $return['messages'] = $get_messages['messages'];
            $page_ids = array_map( 'intval', array_column( $get_messages['messages'], 'message_id' ) );
            $return['threads'][0]['tailFirst'] = count( $page_ids ) > 0 ? min( $page_ids ) : 0;
            $return['historyComplete'] = count( $page_ids ) < $tail_count;
            $return['users']    = array_merge($return['users'], $get_messages['users']);

            $pending_sql = user_can( $current_user_id, 'bm_can_administrate' ) ? "" : $wpdb->prepare(" AND ( `messages`.`is_pending` != 1 OR `messages`.`sender_id` = %d )", $current_user_id );

            if( count( $message_ids ) > 0 ){
                $sql = $wpdb->prepare("SELECT id
                FROM " . bm_get_table('messages') . " messages
                WHERE `thread_id` = %d
                $pending_sql
                AND id IN(" . implode( ",", array_map( 'intval', $message_ids ) ) . ")", $thread_id, $current_user_id );

                $existing_messages = $wpdb->get_col($sql);
                $existing_messages = array_map( 'intval', $existing_messages );

                $deleted_messages = [];

                foreach( $message_ids as $message_id ){
                    if( ! in_array( $message_id, $existing_messages ) ){
                        $deleted_messages[] = $message_id;
                    }
                }

                if( count( $deleted_messages ) > 0 ){
                    $return['deleted_messages'] = $deleted_messages;
                }

                $missed_messages = Better_Messages()->functions->get_missed_message_ids( $thread_id, $message_ids );

                if( count( $missed_messages ) > 0 && count( $return['messages'] ) > 0 ){
                    foreach ( $return['messages'] as $message ){
                        $match = array_search( $message->message_id, $missed_messages );

                        if( $match !== false ){
                            unset( $missed_messages[ $match ] );
                        }
                    }
                }

                if( count( $missed_messages ) > 0 ){
                    $get_missed_messages = $this->get_messages( $thread_id, $missed_messages, array_column($return['users'], 'user_id') );
                    $return['messages'] = array_merge($return['messages'], $get_missed_messages['messages']);
                    $return['users']    = array_merge($return['users'], $get_missed_messages['users']);
                }
            }

            $pinned_ids = isset( $return['threads'][0]['pinned'] ) ? array_map( 'intval', (array) $return['threads'][0]['pinned'] ) : array();

            if( count( $pinned_ids ) > 0 ){
                $loaded_ids   = array_map( 'intval', array_column( $return['messages'], 'message_id' ) );
                $missing_pins = array_values( array_diff( $pinned_ids, $loaded_ids ) );

                if( count( $missing_pins ) > 0 ){
                    $get_pinned = $this->get_messages( $thread_id, $missing_pins, array_column( $return['users'], 'user_id' ) );
                    $return['messages'] = array_merge( $return['messages'], $get_pinned['messages'] );
                    $return['users']    = array_merge( $return['users'], $get_pinned['users'] );
                }
            }

            return $return;
        }

        public function get_threads( $thread_ids = [], $fetch_messages = true, $fetch_users = true, $personal_data = true, $cache = true, $user_id = false ){
            set_time_limit(0);

            $excluded = [];

            if( is_a($thread_ids, 'WP_REST_Request' ) ){
                $request = $thread_ids;
                $excluded = (array) $request->get_param('exclude');
                $thread_ids = array_values( array_filter( array_map( 'intval', (array) $request->get_param('include') ) ) );

                if( count( $thread_ids ) > 0 ){
                    $fetch_messages = false;
                }
            }

            global $wpdb;

            $current_user_id = $user_id ? : Better_Messages()->functions->get_current_user_id();
            $server_time     = Better_Messages()->functions->get_microtime();

            Better_Messages()->network->settle_of_user( $current_user_id );

            $excluded_sql = '';
            if( count( $excluded ) > 0 ){
                $excluded_sql = " AND threads.id NOT IN(" . implode(',', array_map('intval', $excluded)) . ") ";
            }

            $accessChecked = true;

            $pending_sql = user_can( $current_user_id, 'bm_can_administrate' ) ? "" : $wpdb->prepare(" AND ( `messages`.`is_pending` != 1 OR `messages`.`sender_id` = %d ) ", $current_user_id );

            $sql = $wpdb->prepare("
                SELECT
                `threads`.`id`    	        as `thread_id`,
                `threads`.`type`    	    as `type`,
                `threads`.`subject`    	    as `subject`,
                `recipients`.`unread_count` as `unread_count`,
                `recipients`.`is_muted`     as `is_muted`,
                `recipients`.`is_pinned`    as `is_pinned`,
                `recipients`.`is_translated` as `is_translated`,
                `recipients`.`last_update`  as `last_update`,
                COALESCE(" . Better_Messages()->functions->thread_last_message_at_expr() . ", 0) as `created_at`
                FROM " . bm_get_table('threads') . " threads
                INNER JOIN " . bm_get_table('recipients') . " recipients
                    ON threads.`id` = recipients.`thread_id`
                LEFT JOIN " . bm_get_table('messages') . " messages
                    ON recipients.`thread_id` = messages.`thread_id` $pending_sql
                LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                    ( threadsmeta.`bm_thread_id` = threads.`id`
                AND threadsmeta.meta_key = 'exclude_from_threads_list' )
                " . Better_Messages()->functions->threads_emptied_join_sql() . "
                WHERE
                    recipients.`user_id` = %d
                    AND recipients.`is_deleted` = 0
                    AND `threadsmeta`.`meta_value` IS NULL
                    AND " . Better_Messages()->functions->threads_listed_sql() . "
                    {$excluded_sql}
                    " . Better_Messages()->functions->threads_order_sql( true ) . "
                    LIMIT 0, 20
                    ", $current_user_id);

            if( count($thread_ids) > 0 ) {
                $sql = $wpdb->prepare("
                SELECT
                `threads`.`id`    	         as `thread_id`,
                `threads`.`type`    	     as `type`,
                `threads`.`subject`    	     as `subject`,
                `recipients`.`unread_count`  as `unread_count`,
                `recipients`.`is_muted`      as `is_muted`,
                `recipients`.`is_pinned`     as `is_pinned`,
                `recipients`.`is_translated` as `is_translated`,
                `recipients`.`last_update`   as `last_update`,
                `recipients`.`is_deleted`    as `is_deleted`,
                " . Better_Messages()->functions->thread_last_message_at_expr() . " as `created_at`
                FROM " . bm_get_table('threads') . " threads
                LEFT JOIN " . bm_get_table('recipients') . " recipients
                    ON threads.`id` = recipients.`thread_id`
                    AND recipients.user_id = %d
                LEFT JOIN " . bm_get_table('messages') . " messages 
                    ON recipients.`thread_id` = messages.`thread_id` $pending_sql
                LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                    ( threadsmeta.`bm_thread_id` = messages.`thread_id`
                    AND threadsmeta.meta_key = 'exclude_from_threads_list' )
                WHERE 
                    `threads`.`id` IN (" . implode(',', array_map( 'intval', $thread_ids) ) . ")
                    " . Better_Messages()->functions->threads_order_sql() . "
                ", $current_user_id);

                $accessChecked = false;

                if( ! $personal_data ) {
                    $pending_sql = " AND `messages`.`is_pending` != 1 ";

                    $sql = "
                    SELECT
                    `threads`.`id`    	         as `thread_id`,
                    `threads`.`type`    	     as `type`,
                    `threads`.`subject`    	     as `subject`,
                    " . Better_Messages()->functions->thread_last_message_at_expr() . " as `created_at`
                    FROM " . bm_get_table('threads') . " threads
                    LEFT JOIN " . bm_get_table('messages') . " messages
                        ON threads.`id` = messages.`thread_id` $pending_sql
                    WHERE  `threads`.`id` IN (" . implode(',', array_map('intval', $thread_ids)) . ")
                    GROUP BY `threads`.`id`
                    ORDER BY `created_at` DESC";
                }
            }

            $get_threads = $wpdb->get_results( $sql );

            if( empty( $get_threads ) && ! empty( $wpdb->last_error ) && strpos( $wpdb->last_error, 'is_translated' ) !== false ){
                $sql = str_replace( '`recipients`.`is_translated` as `is_translated`', '0 as `is_translated`', $sql );
                $get_threads = $wpdb->get_results( $sql );
            }

            $get_threads = Better_Messages()->network->without_waiting( $get_threads );

            $users = [];

            $threads  = [];
            $messages = [];
            $user_ids = [ $current_user_id ];
            $added_users = [];

            $prevent_voice_messages = Better_Messages()->functions->is_valid_user_id( $current_user_id ) && Better_Messages()->functions->role_list_restricts( 'restrictVoiceMessages', $current_user_id );
            $prevent_video_messages = Better_Messages()->functions->is_valid_user_id( $current_user_id ) && Better_Messages()->functions->role_list_restricts( 'restrictVideoMessages', $current_user_id );

            if( function_exists( 'Better_Messages_Planned_Calls' ) ){
                Better_Messages_Planned_Calls()->prime( wp_list_pluck( $get_threads, 'thread_id' ) );
            }

            if( $personal_data ){
                $restricted_batch = array();

                foreach ( $get_threads as $thread ){
                    if( $thread->type !== 'chat-room' ) $restricted_batch[] = (int) $thread->thread_id;
                }

                Better_Messages()->moderation->expect_restricted_users( $restricted_batch, (int) $current_user_id );

                if( class_exists( 'Better_Messages_Points_Agreements', false ) ){
                    Better_Messages_Points_Agreements::ahead( $restricted_batch, (int) $current_user_id );
                }
            }

            foreach ( $get_threads as $thread ){
                wp_cache_set('thread_' . $thread->thread_id, (object) [
                    'id'      => $thread->thread_id,
                    'subject' => $thread->subject,
                    'type'    => $thread->type
                ], 'bm_messages');

                $title_held      = Better_Messages()->moderation->is_title_held( (int) $thread->thread_id, $personal_data ? (int) $current_user_id : 0 );
                $thread->subject = $title_held ? '' : Better_Messages()->encryption->open_subject( $thread->subject, $thread->thread_id );

                $admin_access = false;

                if( $personal_data && ! $accessChecked ){
                    $has_access = Better_Messages()->functions->check_access( $thread->thread_id, $current_user_id );

                    if( ! $has_access && $current_user_id > 0 && user_can( $current_user_id, 'bm_can_administrate' ) ){
                        $has_access   = true;
                        $admin_access = true;
                    }

                    if( ! $has_access ) continue;
                }

                $is_participant = false;
                $recipients = Better_Messages()->functions->get_recipients( $thread->thread_id, $cache );

                if( isset($recipients[$current_user_id]) ){
                    unset($recipients[$current_user_id]);
                    $is_participant = true;
                }

                $_all_user_ids = array_map( 'intval', array_keys($recipients) );

                if( $is_participant ){
                    $_all_user_ids[] = intval($current_user_id);
                }

                $thread_type = Better_Messages()->functions->get_thread_type( $thread->thread_id );

                $_all_user_ids = Better_Messages()->functions->maybe_sort_participants( $_all_user_ids, $thread_type );

                foreach ( array_slice($_all_user_ids, 0, 10) as $user_id ){ $user_ids[] = $user_id; }

                $title    = $title_held ? '' : Better_Messages()->functions->get_thread_title( $thread->thread_id );
                $image    = Better_Messages()->functions->get_thread_image( $thread->thread_id );
                $url      = Better_Messages()->functions->get_thread_url( $thread->thread_id );

                $delete_allowed = Better_Messages()->settings['restrictThreadsDeleting'] === '0';

                if( ! $is_participant || $thread_type !== 'thread' ){
                    $delete_allowed = false;
                }

                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message = [];
                $can_reply = Better_Messages()->functions->can_send_message_filter( Better_Messages()->functions->check_access( $thread->thread_id, $current_user_id ), $current_user_id, $thread->thread_id );

                $thread_id  = (int) $thread->thread_id;
                $is_hidden  = ( Better_Messages()->functions->get_thread_meta($thread_id, 'exclude_from_threads_list') === '1' );
                $is_deleted = ( isset( $thread->is_deleted ) ? ($thread->is_deleted === '1') : false );
                $moderators = in_array( $thread_type, array( 'thread', 'chat-room' ), true ) ? (array) Better_Messages()->functions->get_moderators( $thread_id ) : array();

                $thread_item =  [
                    'thread_id'          => $thread_id,
                    'isHidden'           => (int) $is_hidden,
                    'notifiesWhileHidden' => (int) ( $is_hidden && Better_Messages()->notification_levels->notifies_while_hidden( $thread_id ) ),
                    'isDeleted'          => (int) $is_deleted,
                    'type'               => $thread_type,
                    'title'              => html_entity_decode($title),
                    'subject'            => (string) html_entity_decode($thread->subject),
                    'image'              => $image,
                    'lastTime'           => (int) $thread->created_at,
                    'emptiedAt'          => (int) $thread->created_at === 0 ? Better_Messages()->functions->get_thread_emptied_at( $thread_id ) : 0,
                    'participants'       => array_map( 'intval', array_values($_all_user_ids) ),
                    'participantsCount'  => (int) count( $_all_user_ids ),
                    'moderators'         => $moderators,
                    'url'                => $url,
                    'meta'              => [
                        'allowInvite'              => Better_Messages()->functions->get_thread_meta($thread_id, 'allow_invite') === 'yes',
                    ]
                ];

                if( $admin_access ){
                    $thread_item['adminAccess'] = true;
                }

                $notification_levels = Better_Messages()->notification_levels;

                if( $personal_data && $is_participant && isset( $thread->is_muted ) && ! is_null( $thread->is_muted ) ){
                    $notification_payload = $notification_levels->thread_payload( $thread_id, $current_user_id, (int) $thread->is_muted );
                } else {
                    $notification_payload = $notification_levels->thread_payload( $thread_id, null );

                    if( $personal_data ){
                        $notification_payload['notificationLevel']      = 'default';
                        $notification_payload['notificationMutedUntil'] = null;
                        $notification_payload['isMuted']                = false;
                    }
                }

                $thread_item['notificationDefault'] = $notification_payload['notificationDefault'];
                $thread_item['notificationLocked']  = $notification_payload['notificationLocked'];

                if( $personal_data ){
                    $unread = (int) $thread->unread_count;

                    $thread_item['isPinned'] = ( Better_Messages()->settings['pinnedThreads'] == '1' ) ? (int) $thread->is_pinned : 0;
                    $thread_item['isMuted'] = (bool) $notification_payload['isMuted'];
                    $thread_item['notificationLevel']      = $notification_payload['notificationLevel'];
                    $thread_item['notificationMutedUntil'] = $notification_payload['notificationMutedUntil'];
                    $thread_item['isRequest'] = ! empty( $notification_payload['isRequest'] );

                    if( $thread_item['isRequest'] ){
                        $thread_item['requestFrom'] = (int) $notification_payload['requestFrom'];
                    }

                    $thread_item['isTranslated'] = (bool) apply_filters( 'better_messages_thread_is_translated', false, (int) $thread->is_translated, $current_user_id, $thread->thread_id );
                    $thread_item['permissions'] = [
                        'isModerator'          => Better_Messages()->functions->is_thread_super_moderator( $current_user_id, $thread->thread_id ),
                        'deleteAllowed'        => $delete_allowed,
                        'canDeleteOwnMessages' => Better_Messages()->settings['allowDeleteMessages'] === '1',
                        'canDeleteAllMessages' => $current_user_id > 0 && user_can( $current_user_id, 'bm_can_administrate' ),
                        'canEditOwnMessages'   => Better_Messages()->settings['allowEditMessages'] === '1',
                        'canEditAllMessages'   => $current_user_id > 0 && user_can( $current_user_id, 'bm_can_administrate' ),
                        'canFavorite'          => Better_Messages()->settings['disableFavoriteMessages'] !== '1',
                        'canMuteThread'        => ( Better_Messages()->settings['allowMuteThreads'] === '1' && ! $admin_access && $is_participant && ! $notification_payload['notificationLocked'] ),
                        'canMentionAll'        => ( ! $admin_access && Better_Messages()->mentions->can_mention_all( $thread_id, $current_user_id ) ),
                        'canTranslate'         => ( ! $admin_access && apply_filters( 'better_messages_can_translate_thread', false, $current_user_id, $thread->thread_id, $thread_type ) ),
                        'canEraseThread'       => Better_Messages()->functions->can_erase_thread( $current_user_id, $thread->thread_id ),
                        'canClearThread'       => Better_Messages()->functions->can_clear_thread( $current_user_id, $thread->thread_id ),
                        'canInvite'            => Better_Messages()->functions->can_invite( $current_user_id, $thread->thread_id ),
                        'canLeave'             => Better_Messages()->functions->can_leave( $current_user_id, $thread->thread_id ),
                        'canUpload'            => Better_Messages()->files->user_can_upload( $current_user_id, $thread->thread_id ),
                        'canVideoCall'         => false,
                        'canAudioCall'         => false,
                        'canMaximize'          => true,
                        'canPinMessages'       => apply_filters('better_messages_can_pin_messages', false, $current_user_id, $thread->thread_id ),
                        'canMinimize'          => Better_Messages()->functions->is_user_authorized() && Better_Messages()->settings['miniChatsEnable'] === '1',
                        'canReply'             => (bool) $can_reply,
                        'canReplyMsg'          => $bp_better_messages_restrict_send_message,
                        'requireModeration'    => Better_Messages()->moderation->is_moderation_enabled( $current_user_id, $thread_id, false ),
                        'preventVoiceMessages' => $prevent_voice_messages,
                        'preventVideoMessages' => $prevent_video_messages,
                        'refuseTranscript'     => Better_Messages_Transcripts()->refuses( $current_user_id, $thread_id ),
                    ];

                    if ( $thread_type !== 'thread' || count( $_all_user_ids ) > 2 ) {
                        $thread_item['systemMessages'] = Better_Messages()->system_messages->get_thread_payload(
                            $thread_id,
                            $thread_type,
                            count( $_all_user_ids ),
                            (bool) $thread_item['permissions']['isModerator']
                        );
                    }

                    $mentions = [];

                    $thread_item['mentions'] = $mentions;
                    $thread_item['unread'] = $unread;
                }

                $thread_item = apply_filters('better_messages_rest_thread_item', $thread_item, $thread_item['thread_id'], $thread_item['type'], $personal_data, $current_user_id );

                if( isset( $thread_item['chatRoom']['bots'] ) && is_array( $thread_item['chatRoom']['bots'] ) ){
                    foreach ( $thread_item['chatRoom']['bots'] as $bot_user_id ){
                        $user_ids[] = (int) $bot_user_id;
                    }
                }

                $threads[] = $thread_item;

                if( $fetch_messages && Better_Messages()->functions->can_read_chat_messages( $thread->thread_id, $current_user_id ) ) {
                    $get_messages = $this->get_messages($thread->thread_id, [], $added_users, 20);

                    $messages = array_merge( $messages, $get_messages['messages'] );
                    $page_ids = array_map( 'intval', array_column( $get_messages['messages'], 'message_id' ) );
                    $threads[ count( $threads ) - 1 ]['tailFirst'] = count( $page_ids ) > 0 ? min( $page_ids ) : 0;
                    $users    = array_merge( $users, $get_messages['users'] );
                    $added_users = array_merge( $added_users, array_column($users, 'user_id') );
                }
            }

            if( $personal_data ){
                Better_Messages()->moderation->expect_restricted_users( array() );
            }

            if( $fetch_users ) {
                $user_ids = array_unique($user_ids);

                foreach ($user_ids as $user_id) {
                    if (in_array($user_id, $added_users)) continue;

                    if( $user_id > 0 ){
                        $user = get_userdata($user_id);
                        if ( ! $user ) continue;
                    }

                    $users[] = Better_Messages()->functions->rest_user_item($user_id);

                    $added_users[] = $user_id;
                }
            }

            $return = apply_filters( 'better_messages_rest_api_update_data', [
                'threads'    => $threads,
                'users'      => $users,
                'messages'   => $messages,
                'serverTime' => $server_time
            ] + ( Better_Messages()->network->has_left_out() ? [ 'isWaiting' => true ] : [] ), $current_user_id, 0 );

            return $return;
        }

        public function get_threads_picker( WP_REST_Request $request ){
            global $wpdb;

            $current_user_id = Better_Messages()->functions->get_current_user_id();
            $excluded        = (array) $request->get_param('exclude');
            $search          = sanitize_text_field( (string) $request->get_param('search') );
            $exclude_thread  = intval( $request->get_param('excludeThread') );

            $excluded_sql = '';
            $excluded = array_map( 'intval', $excluded );
            if( $exclude_thread > 0 ){
                $excluded[] = $exclude_thread;
            }
            $excluded = array_filter( $excluded, function( $id ) { return $id > 0; } );
            $excluded = array_unique( $excluded );
            if( count( $excluded ) > 0 ){
                $excluded_sql = " AND threads.id NOT IN(" . implode(',', $excluded) . ") ";
            }

            $search_sql  = '';
            $prepare_args = [ $current_user_id ];

            if( ! empty( $search ) ){
                $like = '%' . $wpdb->esc_like( $search ) . '%';
                $recipients_table = bm_get_table('recipients');
                $users_table = bm_get_table('users');
                $named_ids = Better_Messages()->encryption->searching() ? array_map( 'intval', Better_Messages()->encryption->find_subjects( $search, 200 ) ) : array();
                $named_sql = empty( $named_ids ) ? '' : ' OR threads.id IN (' . implode( ',', $named_ids ) . ') ';
                $search_sql = " AND (
                    threads.subject LIKE %s {$named_sql}
                    OR EXISTS (
                        SELECT 1 FROM {$recipients_table} r2
                        INNER JOIN {$users_table} ui ON r2.user_id = ui.ID
                        WHERE r2.thread_id = threads.id
                        AND r2.user_id != " . intval($current_user_id) . "
                        AND (
                            ui.display_name LIKE %s
                            OR ui.user_nicename LIKE %s
                            OR ui.nickname LIKE %s
                        )
                        LIMIT 1
                    )
                ) ";
                $prepare_args[] = $like;
                $prepare_args[] = $like;
                $prepare_args[] = $like;
                $prepare_args[] = $like;
            }

            $messages_table = bm_get_table('messages');

            $sql = $wpdb->prepare("
                SELECT
                `threads`.`id`              as `thread_id`,
                `threads`.`type`            as `type`,
                `threads`.`subject`         as `subject`,
                `recipients`.`is_pinned`    as `is_pinned`,
                (SELECT " . Better_Messages()->functions->thread_last_message_at_expr( 'm.created_at', 'm.sender_id' ) . " FROM {$messages_table} m WHERE m.thread_id = threads.id) as `created_at`
                FROM " . bm_get_table('threads') . " threads
                INNER JOIN " . bm_get_table('recipients') . " recipients
                    ON threads.`id` = recipients.`thread_id`
                LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                    ( threadsmeta.`bm_thread_id` = threads.`id`
                AND threadsmeta.meta_key = 'exclude_from_threads_list' )
                WHERE
                    recipients.`user_id` = %d
                    AND recipients.`is_deleted` = 0
                    AND `threadsmeta`.`meta_value` IS NULL
                    AND NOT EXISTS (
                        SELECT 1 FROM " . bm_get_table('threadsmeta') . " tm_e2e
                        WHERE tm_e2e.`bm_thread_id` = threads.`id`
                        AND tm_e2e.`meta_key` = 'bm_e2e'
                        AND tm_e2e.`meta_value` = '1'
                    )
                    AND (
                        threads.`type` != 'thread'
                        OR EXISTS (
                            SELECT 1 FROM " . bm_get_table('recipients') . " rc
                            INNER JOIN " . bm_get_table('users') . " u ON rc.user_id = u.ID
                            WHERE rc.thread_id = threads.id
                            AND rc.is_deleted = 0
                            AND rc.user_id != " . intval($current_user_id) . "
                            LIMIT 1
                        )
                    )
                    {$excluded_sql}
                    {$search_sql}
                    ORDER BY `created_at` DESC
                    LIMIT 0, 20
                    ", ...$prepare_args);

            $get_threads = Better_Messages()->network->without_waiting( $wpdb->get_results( $sql ) );

            $threads  = [];
            $users    = [];
            $user_ids = [];
            $added_users = [];
            foreach ( $get_threads as $thread ){
                wp_cache_set('thread_' . $thread->thread_id, (object) [
                    'id'      => $thread->thread_id,
                    'subject' => $thread->subject,
                    'type'    => $thread->type
                ], 'bm_messages');

                $title_held      = Better_Messages()->moderation->is_title_held( (int) $thread->thread_id, (int) $current_user_id );
                $thread->subject = $title_held ? '' : Better_Messages()->encryption->open_subject( $thread->subject, $thread->thread_id );

                $recipients = Better_Messages()->functions->get_recipients( $thread->thread_id );

                if( isset($recipients[$current_user_id]) ){
                    unset($recipients[$current_user_id]);
                }

                $_all_user_ids = array_map( 'intval', array_keys($recipients) );
                $_all_user_ids[] = intval($current_user_id);

                $thread_type = Better_Messages()->functions->get_thread_type( $thread->thread_id );

                $_all_user_ids = Better_Messages()->functions->maybe_sort_participants( $_all_user_ids, $thread_type );

                foreach ( array_slice($_all_user_ids, 0, 10) as $user_id ){
                    $user_ids[] = $user_id;
                }

                $title       = $title_held ? '' : Better_Messages()->functions->get_thread_title( $thread->thread_id );
                $image       = Better_Messages()->functions->get_thread_image( $thread->thread_id );

                if( ! $image && $thread_type === 'chat-room' ){
                    $image = Better_Messages()->network->of_thread( $thread->thread_id, function () use ( $thread, $image ) {
                        $chat_id   = Better_Messages()->network->linked_id( $thread->thread_id, 'chat_id' );
                        $image_id  = $chat_id ? get_post_thumbnail_id( $chat_id ) : 0;
                        $image_src = $image_id ? wp_get_attachment_image_src( $image_id, [100, 100] ) : false;

                        return $image_src ? $image_src[0] : $image;
                    } );
                }

                $threads[] = [
                    'thread_id'          => (int) $thread->thread_id,
                    'type'               => $thread_type,
                    'title'              => html_entity_decode($title),
                    'subject'            => (string) html_entity_decode($thread->subject),
                    'image'              => $image,
                    'participants'       => array_map( 'intval', array_values($_all_user_ids) ),
                    'participantsCount'  => (int) count( $_all_user_ids ),
                ];
            }

            $user_ids = array_unique($user_ids);
            foreach ( $user_ids as $user_id ){
                if( in_array($user_id, $added_users) ) continue;
                if( $user_id > 0 ){
                    $user = get_userdata($user_id);
                    if ( ! $user ) continue;
                }
                $users[] = Better_Messages()->functions->rest_user_item( $user_id, false );
                $added_users[] = $user_id;
            }

            return [
                'threads' => $threads,
                'users'   => $users,
            ];
        }

        public function get_send_policy_errors( $thread_id, $user_id, $has_access ) {
            if ( Better_Messages()->functions->can_send_message_filter( $has_access, $user_id, $thread_id ) ) {
                return [];
            }

            global $bp_better_messages_restrict_send_message;

            if( is_array( $bp_better_messages_restrict_send_message ) && count( $bp_better_messages_restrict_send_message ) > 0 ){
                return Better_Messages()->functions->reply_reasons( $bp_better_messages_restrict_send_message );
            }

            return [ _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ) ];
        }

        public function can_reply(WP_REST_Request $request) {

            $authorized = $this->is_user_authorized( $request );
            if ( $authorized !== true ) {
                return $authorized;
            }

            $user_id    = Better_Messages()->functions->get_current_user_id();
            $thread_id  = intval($request->get_param('id'));

            $has_access = Better_Messages()->functions->check_access( $thread_id, $user_id, 'reply' );

            if( ! $has_access ){
                $temp_id = sanitize_text_field( $request->get_param('temp_id') );
                do_action('better_messages_on_message_not_sent', $thread_id, $temp_id, [] );

                $thread = $this->get_threads([$thread_id]);

                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to reply into this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array(
                        'status' => rest_authorization_required_code(),
                        'update' => $thread
                    )
                );
            }

            $errors = $this->get_send_policy_errors( $thread_id, $user_id, $has_access );

            if( count( $errors ) === 0 ) {
                return true;
            } else {
                $error = new WP_Error();

                $temp_id = sanitize_text_field( $request->get_param('temp_id') );

                global $bp_better_messages_restrict_send_message;
                $skip_abort = is_array( $bp_better_messages_restrict_send_message ) && isset( $bp_better_messages_restrict_send_message['waiting_for_ai_response'] );

                if( ! $skip_abort ) {
                    do_action('better_messages_on_message_not_sent', $thread_id, $temp_id, $errors );
                }

                $thread = $this->get_threads( [$thread_id] );

                foreach ( $errors as $_error ) {
                    $error->add(
                        'rest_forbidden',
                        $_error,
                        array('status' => rest_authorization_required_code())
                    );
                }

                $error->add_data(['update' => $thread]);

                return $error;
            }
        }

        public function check_thread_access(WP_REST_Request $request) {
            $authorized = $this->is_user_authorized( $request );
            if ( is_wp_error( $authorized ) ) {
                return $authorized;
            }

            $user_id    = Better_Messages()->functions->get_current_user_id();
            $thread_id  = intval($request->get_param('id'));
            $thread     = Better_Messages()->functions->get_thread( $thread_id );

            if( ! $thread ){
                return new WP_Error(
                    'rest_thread_not_exists',
                    _x( 'Sorry, the conversation which you tried to access does not exists', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $has_access = current_user_can('bm_can_administrate');

            if( ! $has_access ) {
                $has_access = Better_Messages()->functions->check_access($thread_id, $user_id);
            }

            if( ! $has_access ){
                return new WP_Error(
                    'rest_thread_forbidden',
                    _x( 'Sorry, you are not allowed to access this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return true;
        }

        public function ping(){
            return 'pong';
        }

    }
endif;

function Better_Messages_Rest_Api()
{
    return Better_Messages_Rest_Api::instance();
}
