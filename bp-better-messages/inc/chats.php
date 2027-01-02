<?php
defined( 'ABSPATH' ) || exit;

class Better_Messages_Chats
{
    public const AUTO_REMOVE_INACTIVE_MODES = array( 'site', 'no-message', 'no-visit' );
    public const AUTO_CLEANUP_MODES = array( 'schedule', 'limit' );
    public const AUTO_CLEANUP_FREQUENCIES = array( 'daily', 'weekly' );

    public const ROOM_LINK_VAR = 'bm-chat-room';
    public const ROOM_LINK_OWN_LANGUAGE_VAR = 'bm-own-language';
    public const ROOM_PAGE_META = '_bm_shows_chat_room';
    public const ROOM_PAGES_SCANNED = 'bm_chat_room_pages_scanned';

    private $chat_thread_id_cache = array();

    private $room_pages_found = array();

    public static function instance()
    {

        static $instance = null;

        if ( null === $instance ) {
            $instance = new Better_Messages_Chats;
            $instance->setup_actions();
        }

        return $instance;

    }

    public function setup_actions(){
        add_action( 'init',      array( $this, 'register_post_type' ) );
        add_action( 'save_post', array( $this, 'save_post' ), 1, 2 );
        add_action( 'edit_form_after_title', array( $this, 'render_chat_settings' ) );

        add_shortcode( 'bp_better_messages_chat_room', array( $this, 'layout' ) );
        add_shortcode( 'better_messages_chat_room', array( $this, 'layout' ) );
        add_shortcode( 'better_messages_chat_rooms', array( $this, 'rooms_list' ) );

        add_action( "save_post_bpbm-chat", array( $this, 'on_chat_update' ), 10, 3 );
        add_action( 'before_delete_post',  array( $this, 'on_chat_delete' ), 10, 1 );

        add_action( 'update_option_bp-better-chat-settings', array( $this, 'flush_guest_rooms_cache' ) );
        add_action( 'added_post_meta',   array( $this, 'flush_guest_rooms_cache_on_meta' ), 10, 3 );
        add_action( 'updated_post_meta', array( $this, 'flush_guest_rooms_cache_on_meta' ), 10, 3 );
        add_action( 'deleted_post_meta', array( $this, 'flush_guest_rooms_cache_on_meta' ), 10, 3 );

        add_action( 'added_post_meta',   array( $this, 'room_meta_changed' ), 10, 3 );
        add_action( 'updated_post_meta', array( $this, 'room_meta_changed' ), 10, 3 );
        add_action( 'deleted_post_meta', array( $this, 'room_meta_changed' ), 10, 3 );

        add_action( 'better_messages_chat_room_sync_auto_add_users', array( $this, 'sync_auto_add_users'), 10, 1 );

        add_action( 'user_register', array( $this, 'on_user_register' ), 20, 2 );
        add_action( 'add_user_role', array( $this, 'on_user_role_change' ), 20, 2 );
        add_action( 'remove_user_role', array( $this, 'on_user_role_change' ), 20, 2 );

        add_action( 'set_user_role', array( $this, 'on_user_role_change' ), 20, 3 );
        add_action( 'better_messages_guest_registered', array( $this, 'guest_registered' ), 20, 1 );

        add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
        add_filter( 'better_messages_rest_thread_item', array( $this, 'rest_thread_item'), 10, 5 );

        add_filter('better_messages_thread_title', array( $this, 'chat_thread_title' ), 10, 3 );
        add_action('better_messages_before_message_send',  array( $this, 'before_message_send' ), 20, 2 );

        add_filter( 'better_messages_guest_register_allowed', array( $this, 'check_if_chat_room_guests_allowed' ), 10,2 );

        add_action( 'template_redirect', array( $this, 'open_room_link' ), 0 );
        add_action( 'save_post', array( $this, 'remember_room_pages' ), 20, 2 );
        add_action( 'admin_init', array( $this, 'scan_room_pages_for_admin' ) );
    }

    public function check_if_chat_room_guests_allowed( $allowed, $registerData )
    {
        if( is_array( $registerData ) && isset( $registerData['chatId'] ) ){
            $chat_id  = intval($registerData['chatId']);
            if( $this->is_chat_room( $chat_id ) ) {
                $settings = $this->get_chat_settings($chat_id);

                if( $settings['allow_guests'] !== '1' ){
                    return $allowed;
                }

                if( $this->is_ephemeral_chat( $chat_id ) ){
                    if( in_array( 'bm-guest', $settings['can_reply'] ) ){
                        $allowed = true;
                    }
                } else if( in_array( 'bm-guest', $settings['can_join'] ) ){
                    $allowed = true;
                }
            }
        }

        return $allowed;
    }

    public function is_chat_room( $chat_id )
    {
        $chat = get_post( $chat_id );

        if( $chat && $chat->post_type === 'bpbm-chat' ){
            return true;
        }

        return false;
    }

    public function is_ephemeral_chat( $chat_id )
    {
        if( ! Better_Messages()->realtime ) return false;
        if( ! $this->is_chat_room( $chat_id ) ) return false;

        $settings = $this->get_chat_settings( $chat_id );

        return $settings['ephemeral_participants'] === '1';
    }

    public function is_ephemeral_thread( $thread_id )
    {
        if( ! Better_Messages()->realtime ) return false;
        if( Better_Messages()->functions->get_thread_type( $thread_id ) !== 'chat-room' ) return false;

        return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            return $chat_id > 0 && $this->is_ephemeral_chat( $chat_id );
        } );
    }

    public function get_chat_online_users( $chat_id )
    {
        $chat_id = (int) $chat_id;

        if ( ! Better_Messages()->websocket || ! $this->is_chat_room( $chat_id ) ) {
            return array();
        }

        $thread_id = (int) $this->get_chat_thread_id( $chat_id );

        if ( $thread_id <= 0 ) {
            return array();
        }

        $members   = Better_Messages()->functions->get_recipients_ids( $thread_id );
        $ephemeral = $this->is_ephemeral_chat( $chat_id );
        $connected = array();
        $online    = array();

        if ( $ephemeral ) {
            $rooms  = Better_Messages()->websocket->get_room_online_users( array( $thread_id ) );
            $online = isset( $rooms[ $thread_id ] ) ? $rooms[ $thread_id ] : array();
        } else if ( count( $members ) > 0 ) {
            $connected = Better_Messages()->websocket->get_online_users();
        }

        foreach ( $members as $user_id ) {
            $user_id = (int) $user_id;

            if ( in_array( $user_id, $online, true ) ) {
                continue;
            }

            if ( isset( $connected[ $user_id ] ) || $this->is_answering_bot( $user_id ) ) {
                $online[] = $user_id;
            }
        }

        return $online;
    }

    public function get_rooms_online_users( $chat_ids ) {
        $chat_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $chat_ids ), function ( $chat_id ) {
            return $chat_id > 0;
        } ) ) );

        $threads  = array();
        $presence = array();

        foreach ( $chat_ids as $chat_id ) {
            if ( ! $this->is_chat_room( $chat_id ) ) continue;

            $thread_id = (int) $this->get_chat_thread_id( $chat_id );

            if ( $thread_id <= 0 ) continue;

            $threads[ $chat_id ] = $thread_id;

            if ( $this->is_ephemeral_chat( $chat_id ) ) {
                $presence[ $chat_id ] = $thread_id;
            }
        }

        if ( empty( $threads ) ) {
            return array();
        }

        $websocket = Better_Messages()->realtime ? Better_Messages()->websocket : null;

        if ( ! $websocket || ! method_exists( $websocket, 'get_room_online_users' ) ) {
            return array_fill_keys( array_keys( $threads ), null );
        }

        $rooms          = array();
        $rooms_answered = true;

        if ( ! empty( $presence ) ) {
            $rooms = $websocket->get_room_online_users( array_values( $presence ), $rooms_answered );
        }

        $connected      = array();
        $site_answered  = true;
        $ordinary_count = count( $threads ) - count( $presence );

        if ( $ordinary_count > 0 ) {
            $connected = $websocket->get_online_users( $site_answered );
        }

        $bots = array();

        if ( function_exists( 'Better_Messages_AI' ) && method_exists( Better_Messages_AI(), 'bot_users' ) ) {
            foreach ( Better_Messages_AI()->bot_users() as $bot_user_id => $bot_id ) {
                if ( Better_Messages_AI()->bot_can_answer( $bot_id ) ) {
                    $bots[] = (int) $bot_user_id;
                }
            }
        }

        $online_ids = array();

        foreach ( array_keys( $connected ) as $user_id ) {
            if ( (int) $user_id !== 0 ) {
                $online_ids[] = (int) $user_id;
            }
        }

        $wanted  = array_values( array_unique( array_merge( $ordinary_count > 0 ? $online_ids : array(), $bots ) ) );
        $members = array();

        if ( ! empty( $wanted ) ) {
            global $wpdb;

            $rows = $wpdb->get_results(
                "SELECT `thread_id`, `user_id` FROM `" . bm_get_table( 'recipients' ) . "`
                 WHERE `thread_id` IN (" . implode( ',', array_map( 'intval', array_values( $threads ) ) ) . ")
                 AND `user_id` IN (" . implode( ',', array_map( 'intval', $wanted ) ) . ")"
            );

            foreach ( $rows as $row ) {
                $members[ (int) $row->thread_id ][] = (int) $row->user_id;
            }
        }

        $answer = array();

        foreach ( $threads as $chat_id => $thread_id ) {
            $is_presence = isset( $presence[ $chat_id ] );

            if ( $is_presence ? ! $rooms_answered : ! $site_answered ) {
                $answer[ $chat_id ] = null;
                continue;
            }

            $online = $is_presence && isset( $rooms[ $thread_id ] ) ? array_map( 'intval', $rooms[ $thread_id ] ) : array();

            foreach ( isset( $members[ $thread_id ] ) ? $members[ $thread_id ] : array() as $user_id ) {
                if ( in_array( $user_id, $online, true ) ) continue;

                if ( in_array( $user_id, $bots, true ) || ( ! $is_presence && isset( $connected[ $user_id ] ) ) ) {
                    $online[] = $user_id;
                }
            }

            $answer[ $chat_id ] = $online;
        }

        return $answer;
    }

    private function is_answering_bot( $user_id )
    {
        if ( $user_id >= 0 || ! function_exists( 'Better_Messages_AI' ) ) {
            return false;
        }

        $bot_id = (int) Better_Messages()->guests->get_bot_id( $user_id );

        return $bot_id > 0 && Better_Messages_AI()->bot_can_answer( $bot_id );
    }

    function before_message_send( &$args, &$errors ){
        $thread_id = $args['thread_id'];
        $type = Better_Messages()->functions->get_thread_type( $thread_id );
        if( $type !== 'chat-room' ) return;

        $user_id = (isset($args['sender_id'])) ? $args['sender_id'] : Better_Messages()->functions->get_current_user_id();

        $refused = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id, $user_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            return $chat_id && ! $this->user_can_reply( $user_id, $chat_id ) ? $this->get_chat_settings( $chat_id )['not_allowed_reply_text'] : null;
        } );

        if( $refused !== null ) {
            $errors['not_allowed_to_reply'] = $refused;
        }
    }

    public function chat_thread_title(string $title, int $thread_id, $thread ){
        $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );
        if( $thread_type !== 'chat-room' ) return $title;

        return Better_Messages()->network->of_thread( $thread_id, function () use ( $title, $thread_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
            $chat    = $chat_id ? get_post( $chat_id ) : null;

            return $chat ? $chat->post_title : $title;
        } );
    }

    public function rest_api_init(){
        register_rest_route('better-messages/v1/admin', '/getChatParticipants', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'get_chat_participants'),
            'permission_callback' => array($this, 'user_is_admin'),
        ));

        register_rest_route( 'better-messages/v1', '/getChatRooms', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_get_user_facing_chat_rooms' ),
            'permission_callback' => '__return_true',
        ) );

        register_rest_route( 'better-messages/v1', '/chat/(?P<id>\d+)/join', array(
            'methods' => 'POST',
            'callback' => array( $this, 'join_chat' ),
            'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' )
        ) );

        register_rest_route( 'better-messages/v1', '/chat/(?P<id>\d+)/leave', array(
            'methods' => 'POST',
            'callback' => array( $this, 'leave_chat' ),
            'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' )
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_admin_list_chat_rooms' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_admin_create_chat_room' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_admin_update_chat_room' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)', array(
            'methods'             => 'DELETE',
            'callback'            => array( $this, 'rest_admin_delete_chat_room' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/participants', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'rest_admin_get_participants' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/participants', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_admin_add_participant' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/participants/(?P<user_id>-?\d+)', array(
            'methods'             => 'DELETE',
            'callback'            => array( $this, 'rest_admin_remove_participant' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/duplicate', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_admin_duplicate_chat_room' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/clear', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'rest_admin_clear_chat_room' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );

        register_rest_route( 'better-messages/v1', '/admin/chat-rooms/(?P<id>\d+)/participants', array(
            'methods'             => 'DELETE',
            'callback'            => array( $this, 'rest_admin_remove_all_participants' ),
            'permission_callback' => array( $this, 'user_is_admin' ),
        ) );
    }

    public function user_is_admin(){
        return current_user_can('manage_options');
    }

    public function get_chat_participants( WP_REST_Request $request ){
        global $wpdb;

        $chat_id = intval( $request->get_param('chatId') );

        $thread_id = $this->get_chat_thread_id( $chat_id );

        $page   = ( $request->has_param('page') ) ? intval( $request->get_param('page') ) : 1;

        $per_page = 10;

        $offset = 0;

        if( $page > 1 ){
            $offset = ( $page - 1 ) * $per_page;
        }

        $table = bm_get_table('recipients');

        $total_results = (int) $wpdb->get_var( $wpdb->prepare("SELECT COUNT(*) 
        FROM `{$table}` `recipients`
        LEFT JOIN " . $wpdb->users . " `users`
            ON `users`.`ID` = `recipients`.`user_id`
        WHERE `thread_id` = %d
        AND (  ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )", $thread_id ) );

        $sql = $wpdb->prepare("
        SELECT `user_id` 
        FROM `{$table}` `recipients`
        LEFT JOIN " . $wpdb->users . " `users`
            ON `users`.`ID` = `recipients`.`user_id`
        WHERE `thread_id` = %d 
        AND (  ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )
        LIMIT {$offset}, {$per_page}", $thread_id );

        $results = $wpdb->get_col( $sql );

        $pages = ceil( $total_results / $per_page );

        $users = [];

        foreach ( $results as $user_id ) {
            $users[] = Better_Messages()->functions->rest_user_item($user_id);
        }

        $result = [
            'total' => $total_results,
            'pages' => $pages,
            'users' => $users
        ];


        return $result;
    }

    public function rest_get_user_facing_chat_rooms( WP_REST_Request $request ) {
        Better_Messages_Rest_Api()->is_user_authorized( $request );

        $text = function ( $name ) use ( $request ) {
            $value = $request->get_param( $name );
            return is_scalar( $value ) ? (string) $value : '';
        };

        $ids = $request->get_param( 'ids' );
        $ids = is_array( $ids ) ? array_filter( $ids, 'is_scalar' ) : explode( ',', $text( 'ids' ) );

        $user_id = Better_Messages()->functions->get_current_user_id();

        $list = $this->list_chat_rooms( $user_id, array(
            'ids'                => array_slice( array_values( $ids ), 0, 100 ),
            'all'                => ! empty( $request->get_param( 'all' ) ),
            'search'             => $text( 'search' ),
            'page'               => $text( 'page' ),
            'per_page'           => $text( 'per_page' ),
            'orderby'            => $text( 'orderby' ),
            'order'              => $text( 'order' ),
            'online_from_server' => $request->get_param( 'online' ) === 'server',
            'full_for'           => array_slice( explode( ',', $text( 'full' ) ), 0, 1000 ),
        ) );

        return $text( 'preview' ) === '1' ? Better_Messages_Chat_Room_Previews()->add( $list, $user_id ) : $list;
    }

    public function get_rooms( $args = array() ) {
        $args = is_array( $args ) ? $args : array();

        $user_id = array_key_exists( 'user_id', $args ) && null !== $args['user_id']
            ? (int) $args['user_id']
            : Better_Messages()->functions->get_current_user_id();

        $ids = isset( $args['ids'] ) ? (array) $args['ids'] : array();

        return $this->list_chat_rooms( $user_id, array(
            'ids'      => $ids,
            'all'      => empty( $ids ),
            'search'   => isset( $args['search'] ) ? (string) $args['search'] : '',
            'page'     => isset( $args['page'] ) ? $args['page'] : 1,
            'per_page' => isset( $args['per_page'] ) ? $args['per_page'] : 20,
            'orderby'  => isset( $args['orderby'] ) ? (string) $args['orderby'] : '',
            'order'    => isset( $args['order'] ) ? (string) $args['order'] : '',
        ) );
    }

    private function list_chat_rooms( $user_id, array $args ) {
        $ids = array_values( array_unique( array_filter( array_map( 'intval', isset( $args['ids'] ) ? (array) $args['ids'] : array() ), function ( $id ) {
            return $id > 0;
        } ) ) );

        $page     = min( 10000, max( 1, (int) ( isset( $args['page'] ) ? $args['page'] : 1 ) ) );
        $per_page = (int) ( isset( $args['per_page'] ) ? $args['per_page'] : 20 );
        if ( $per_page <= 0 || $per_page > 100 ) $per_page = 20;

        $search  = trim( isset( $args['search'] ) ? (string) $args['search'] : '' );
        $orderby = isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'title', 'members', 'activity' ), true ) ? $args['orderby'] : '';
        $order   = isset( $args['order'] ) ? strtolower( (string) $args['order'] ) : '';
        if ( $order !== 'asc' && $order !== 'desc' ) {
            $order = ( $orderby === 'members' || $orderby === 'activity' ) ? 'desc' : 'asc';
        }

        $online_from_server = ! empty( $args['online_from_server'] );
        $full_for = array_filter( array_map( 'intval', isset( $args['full_for'] ) ? (array) $args['full_for'] : array() ) );

        if ( ! empty( $ids ) ) {
            $allowed_ids = $ids;
        } else if ( ! empty( $args['all'] ) ) {
            $allowed_ids = array();
        } else {
            $display_mode = isset( Better_Messages()->settings['widgetChatRoomsDisplayMode'] )
                ? Better_Messages()->settings['widgetChatRoomsDisplayMode']
                : 'all';
            $allowed_ids  = $display_mode === 'specific' && isset( Better_Messages()->settings['widgetChatRoomsIds'] ) && is_array( Better_Messages()->settings['widgetChatRoomsIds'] )
                ? array_values( array_filter( array_map( 'intval', Better_Messages()->settings['widgetChatRoomsIds'] ) ) )
                : array();

            if ( $display_mode === 'specific' && empty( $allowed_ids ) ) {
                return $this->chat_rooms_response( array(), $user_id, $page, $per_page, false );
            }
        }

        $needed     = $page * $per_page;
        $accessible = array();
        $offset     = 0;
        $chunk      = (int) apply_filters( 'better_messages_chat_rooms_scan_chunk', 200 );
        if ( $chunk < 1 ) $chunk = 200;

        while ( true ) {
            $candidates = $this->query_chat_room_candidates( $search, $allowed_ids, $offset, $chunk, $orderby, $order );

            if ( empty( $candidates ) ) break;

            $offset += count( $candidates );

            foreach ( $this->scan_accessible_chat_rooms( $candidates, $user_id ) as $entry ) {
                $accessible[] = $entry;
            }

            if ( count( $accessible ) > $needed ) break;
            if ( count( $candidates ) < $chunk ) break;
        }

        $has_more = count( $accessible ) > $needed;
        $slice    = array_slice( $accessible, ( $page - 1 ) * $per_page, $per_page );

        return $this->chat_rooms_response( $slice, $user_id, $page, $per_page, $has_more, $online_from_server, $full_for );
    }

    private function query_chat_room_candidates( $search, array $allowed_ids, $offset, $limit, $orderby = '', $order = 'asc' ) {
        global $wpdb;

        $where  = array( "`posts`.`post_type` = 'bpbm-chat'", "`posts`.`post_status` IN ('publish', 'draft')" );
        $params = array();

        if ( $search !== '' ) {
            $where[]  = '`posts`.`post_title` LIKE %s';
            $params[] = '%' . $wpdb->esc_like( $search ) . '%';
        }

        $direction = $order === 'desc' ? 'DESC' : 'ASC';

        $join      = '';
        $thread_of = '`room_threads`.`thread_id`';

        if ( $orderby === 'members' || $orderby === 'activity' ) {
            $join = "LEFT JOIN (
                        SELECT CAST( `meta`.`meta_value` AS UNSIGNED ) AS `chat_id`, MAX( `meta`.`bm_thread_id` ) AS `thread_id`
                        FROM `" . bm_get_table( 'threadsmeta' ) . "` `meta`
                        WHERE `meta`.`meta_key` = 'chat_id'" . Better_Messages()->network->own_threads_sql( '`meta`.`bm_thread_id`' ) . "
                        GROUP BY `chat_id`
                     ) `room_threads` ON `room_threads`.`chat_id` = `posts`.`ID`";
        }

        if ( $orderby === 'members' ) {
            $order_sql = "( SELECT COUNT(*) FROM `" . bm_get_table( 'recipients' ) . "` `recipients` WHERE `recipients`.`thread_id` = {$thread_of} ) {$direction}, `posts`.`post_title` ASC, `posts`.`ID` ASC";
        } else if ( $orderby === 'activity' ) {
            $order_sql = "( SELECT MAX( `messages`.`created_at` ) FROM `" . bm_get_table( 'messages' ) . "` `messages` WHERE `messages`.`thread_id` = {$thread_of} ) {$direction}, `posts`.`post_title` ASC, `posts`.`ID` ASC";
        } else if ( $orderby === 'title' || empty( $allowed_ids ) ) {
            $order_sql = "`posts`.`post_title` {$direction}, `posts`.`ID` {$direction}";
        } else {
            $order_sql = 'FIELD( `posts`.`ID`, ' . implode( ',', array_map( 'intval', $allowed_ids ) ) . ' )';
        }

        if ( ! empty( $allowed_ids ) ) {
            $where[] = '`posts`.`ID` IN (' . implode( ',', array_map( 'intval', $allowed_ids ) ) . ')';
        }

        $sql = "SELECT `posts`.`ID`, `posts`.`post_title`, `posts`.`post_status`
                FROM `{$wpdb->posts}` `posts`
                {$join}
                WHERE " . implode( ' AND ', $where ) . "
                ORDER BY {$order_sql}
                LIMIT %d OFFSET %d";

        $params[] = (int) $limit;
        $params[] = (int) $offset;

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
    }

    private function scan_accessible_chat_rooms( array $candidates, $user_id ) {
        global $wpdb;

        $chat_ids = array();
        foreach ( $candidates as $candidate ) {
            $chat_ids[] = (int) $candidate->ID;
        }

        _prime_post_caches( $chat_ids, false, true );

        $thread_map = $this->map_chat_thread_ids( $chat_ids );

        foreach ( $chat_ids as $chat_id ) {
            $cache_key = $this->thread_cache_key( $chat_id );

            if ( ! array_key_exists( $cache_key, $this->chat_thread_id_cache ) && isset( $thread_map[ $chat_id ] ) ) {
                $this->chat_thread_id_cache[ $cache_key ] = $thread_map[ $chat_id ];
            }
        }

        if ( $user_id !== 0 && ! empty( $thread_map ) && isset( Better_Messages()->moderation ) ) {
            Better_Messages()->moderation->prime_user_restrictions( array_values( $thread_map ), $user_id );
        }

        $joined = array();
        if ( $user_id !== 0 && ! empty( $thread_map ) ) {
            $thread_ids  = array_values( $thread_map );
            $placeholders = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

            $params = $thread_ids;
            $params[] = $user_id;

            $rows = $wpdb->get_col( $wpdb->prepare(
                "SELECT `thread_id` FROM `" . bm_get_table( 'recipients' ) . "`
                 WHERE `thread_id` IN ({$placeholders}) AND `user_id` = %d",
                $params
            ) );

            foreach ( $rows as $tid ) {
                $joined[ (int) $tid ] = true;
            }
        }

        $entries = array();

        foreach ( $candidates as $candidate ) {
            $chat_id = (int) $candidate->ID;

            $thread_id = isset( $thread_map[ $chat_id ] )
                ? $thread_map[ $chat_id ]
                : (int) $this->get_chat_thread_id( $chat_id );

            if ( ! $thread_id ) continue;

            $closed = $candidate->post_status === 'draft';

            if ( $closed && ! $this->is_listed_while_closed( $chat_id ) ) continue;

            $is_ephemeral   = $this->is_ephemeral_chat( $chat_id );
            $kept_out       = $this->is_guest_kept_out( $user_id, $chat_id );
            $login_required = false;

            if ( $is_ephemeral ) {
                $is_joined = false;
                $can_join  = false;

                if ( $kept_out || ! $this->user_can_read( $user_id, $chat_id ) ) {
                    if ( ! $this->is_shown_to_guest( $user_id, $chat_id ) ) continue;
                    $login_required = true;
                }
            } else {
                $is_joined  = ! $kept_out && isset( $joined[ $thread_id ] );
                $would_join = ! $kept_out && $this->user_can_join( $user_id, $chat_id, true );
                $can_join   = ! $closed && $would_join;

                if ( ! $is_joined && ! $would_join ) {
                    if ( ! $this->is_shown_to_guest( $user_id, $chat_id ) ) continue;
                    $login_required = true;
                }
            }

            $entries[] = array(
                'chat_id'       => $chat_id,
                'thread_id'     => $thread_id,
                'title'         => $candidate->post_title,
                'isJoined'      => $is_joined ? 1 : 0,
                'canJoin'       => $can_join ? 1 : 0,
                'ephemeral'     => $is_ephemeral ? 1 : 0,
                'loginRequired' => $login_required ? 1 : 0,
                'closed'        => $closed ? 1 : 0,
            );
        }

        return $entries;
    }

    private function map_chat_thread_ids( array $chat_ids ) {
        return Better_Messages()->network->find_threads( 'chat_id', $chat_ids );
    }

    private function chat_rooms_response( array $entries, $user_id, $page, $per_page, $has_more, $online_from_server = false, $full_for = array() ) {
        global $wpdb;

        $recipients_table = bm_get_table( 'recipients' );
        $rooms            = array();
        $thread_ids       = array();

        foreach ( $entries as $entry ) {
            if ( $entry['ephemeral'] !== 1 && empty( $entry['loginRequired'] ) ) {
                $thread_ids[] = $entry['thread_id'];
            }
        }

        $member_counts = array();

        if ( ! empty( $thread_ids ) ) {
            $count_placeholders = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

            $users_table = $wpdb->users;

            $count_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `recipients`.`thread_id`, COUNT(*) AS `total`
                 FROM `{$recipients_table}` `recipients`
                 LEFT JOIN `{$users_table}` `users`
                     ON `users`.`ID` = `recipients`.`user_id`
                 WHERE `recipients`.`thread_id` IN ({$count_placeholders})
                 AND ( ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )
                 GROUP BY `recipients`.`thread_id`",
                $thread_ids
            ) );

            foreach ( $count_rows as $count_row ) {
                $member_counts[ (int) $count_row->thread_id ] = (int) $count_row->total;
            }
        }

        $activity_threads = array();

        foreach ( $entries as $entry ) {
            if ( empty( $entry['loginRequired'] ) ) {
                $activity_threads[] = (int) $entry['thread_id'];
            }
        }

        $last_messages = array();

        if ( ! empty( $activity_threads ) ) {
            $activity_rows = $wpdb->get_results(
                "SELECT `thread_id`, MAX(`created_at`) AS `last`
                 FROM `" . bm_get_table( 'messages' ) . "`
                 WHERE `thread_id` IN (" . implode( ',', $activity_threads ) . ")
                 GROUP BY `thread_id`"
            );

            foreach ( $activity_rows as $activity_row ) {
                $last_messages[ (int) $activity_row->thread_id ] = (int) floor( (float) $activity_row->last / 10 );
            }
        }

        $this->prime_room_pages_found( array_column( $entries, 'chat_id' ) );

        foreach ( $entries as $entry ) {
            $chat_id = $entry['chat_id'];

            $image_url = '';
            if ( has_post_thumbnail( $chat_id ) ) {
                $image_id = (int) get_post_thumbnail_id( $chat_id );
                if ( $image_id ) {
                    $src = wp_get_attachment_image_src( $image_id, array( 100, 100 ) );
                    if ( $src ) {
                        $image_url = $src[0];
                    }
                }
            }

            $member_count = 0;

            if ( $entry['ephemeral'] !== 1 && isset( $member_counts[ $entry['thread_id'] ] ) ) {
                $member_count = $member_counts[ $entry['thread_id'] ];
            }

            $hide_members = false;
            $hide_count   = false;

            if ( $entry['ephemeral'] !== 1 && empty( $entry['loginRequired'] ) ) {
                $room_settings = $this->get_chat_settings( $chat_id );

                if ( $room_settings['hide_participants'] === '1' || $room_settings['hide_participants_count'] === '1' ) {
                    $is_moderator = user_can( $user_id, 'manage_options' ) || Better_Messages()->functions->is_thread_moderator( $entry['thread_id'], $user_id );

                    $hide_members = ! $is_moderator && $room_settings['hide_participants'] === '1';
                    $hide_count   = ! $is_moderator && $room_settings['hide_participants_count'] === '1';
                }
            }

            $room = array(
                'chat_id'               => $chat_id,
                'thread_id'             => $entry['thread_id'],
                'title'                 => $entry['title'],
                'description'           => $this->get_chat_description( $chat_id ),
                'image'                 => $image_url,
                'isJoined'              => $entry['isJoined'],
                'canJoin'               => $entry['canJoin'],
                'memberCount'           => $hide_count ? 0 : $member_count,
                'participants'          => array(),
                'showOnline'            => 0,
                'ephemeral'             => $entry['ephemeral'],
                'closed'                => $entry['closed'],
                'lastMessageAt'         => isset( $last_messages[ $entry['thread_id'] ] ) ? $last_messages[ $entry['thread_id'] ] : 0,
                'link'                  => $this->room_link( $chat_id ),
                'pageUrl'               => $this->room_page_url( $chat_id ),
                'hideParticipants'      => $hide_members ? 1 : 0,
                'hideParticipantsCount' => $hide_count ? 1 : 0,
            );

            if ( ! empty( $entry['loginRequired'] ) ) {
                $settings = $this->get_chat_settings( $chat_id );

                $room['loginRequired']   = 1;
                $room['mustLoginText']   = $settings['must_login_text'];
                $room['loginButtonText'] = $settings['login_button_text'];
            }

            $rooms[] = $room;
        }

        $show_online = Better_Messages()->realtime
            && ! empty( Better_Messages()->settings['chatRoomsShowOnline'] )
            && Better_Messages()->settings['chatRoomsShowOnline'] === '1';

        if ( $show_online ) {
            foreach ( $rooms as &$room ) {
                $room['showOnline'] = empty( $room['loginRequired'] ) && $room['hideParticipantsCount'] !== 1 ? 1 : 0;

                if ( $room['showOnline'] === 1 ) {
                    $room['onlineToken'] = Better_Messages()->websocket->get_room_online_token( $room['thread_id'] );
                }
            }
            unset( $room );
        }

        if ( Better_Messages()->realtime && Better_Messages()->websocket && method_exists( Better_Messages()->websocket, 'get_room_watch_token' ) ) {
            foreach ( $rooms as &$room ) {
                if ( ! empty( $room['loginRequired'] ) ) continue;
                $room['watchToken'] = Better_Messages()->websocket->get_room_watch_token( $room['thread_id'] );
            }
            unset( $room );
        }

        if ( ! empty( $thread_ids ) ) {
            $thread_placeholders = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

            $by_thread = $this->fetch_packed_recipients( $thread_ids, $thread_placeholders );

            foreach ( $rooms as &$room ) {
                if ( $room['ephemeral'] === 1 ) continue;
                if ( $room['hideParticipants'] === 1 && $room['showOnline'] !== 1 ) continue;
                $room['participants'] = isset( $by_thread[ $room['thread_id'] ] )
                    ? $by_thread[ $room['thread_id'] ]
                    : array();
            }
            unset( $room );
        }

        $rooms = apply_filters( 'better_messages_get_chat_rooms', $rooms, $user_id );

        if ( $online_from_server && $show_online ) {
            foreach ( $rooms as &$room ) {
                if ( ! is_array( $room ) || empty( $room['onlineToken'] ) || in_array( (int) $room['thread_id'], $full_for, true ) ) continue;

                $room['participants']        = ( $room['hideParticipants'] === 1 || ! empty( $room['image'] ) )
                    ? array()
                    : $this->avatar_members( $room['participants'] );
                $room['participantsTrimmed'] = 1;
            }
            unset( $room );
        }

        return array(
            'items'   => array_values( $rooms ),
            'page'    => (int) $page,
            'perPage' => (int) $per_page,
            'hasMore' => (bool) $has_more,
        );
    }

    private function avatar_members( $entries ) {
        $members = array();
        $guests  = array();

        foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
            $from = is_array( $entry ) ? (int) $entry[0] : (int) $entry;
            $to   = is_array( $entry ) ? (int) $entry[1] : (int) $entry;

            for ( $id = $from; $id <= $to; $id++ ) {
                if ( $id > 0 ) {
                    $members[] = $id;
                } elseif ( $id === 0 ) {
                    continue;
                } elseif ( count( $guests ) < 4 ) {
                    $guests[] = $id;
                } else {
                    $id = min( $to, -1 );
                }

                if ( count( $members ) >= 4 ) break 2;
            }
        }

        return array_slice( array_merge( $members, $guests ), 0, 4 );
    }

    private function fetch_packed_recipients( array $thread_ids, $thread_placeholders ) {
        global $wpdb;

        if ( $this->db_supports_window_functions() ) {
            $recipients = bm_get_table( 'recipients' );

            $prev_suppress = $wpdb->suppress_errors( true );
            $prev_show     = $wpdb->show_errors( false );

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `thread_id`, MIN(`user_id`) AS `rs`, MAX(`user_id`) AS `re`
                 FROM (
                    SELECT `thread_id`, `user_id`,
                        `user_id` - CAST(ROW_NUMBER() OVER (PARTITION BY `thread_id` ORDER BY `user_id`) AS SIGNED) AS `grp`
                    FROM `{$recipients}`
                    WHERE `thread_id` IN ({$thread_placeholders})
                      AND `is_deleted` = 0
                 ) `t`
                 GROUP BY `thread_id`, `grp`
                 ORDER BY `thread_id` ASC, `rs` ASC",
                $thread_ids
            ) );

            $error = $wpdb->last_error;
            $wpdb->show_errors( $prev_show );
            $wpdb->suppress_errors( $prev_suppress );

            if ( empty( $error ) && is_array( $rows ) ) {
                $by_thread = array();
                foreach ( $rows as $row ) {
                    $tid = (int) $row->thread_id;
                    $rs  = (int) $row->rs;
                    $re  = (int) $row->re;
                    if ( ! isset( $by_thread[ $tid ] ) ) $by_thread[ $tid ] = array();
                    $by_thread[ $tid ][] = ( $rs === $re ) ? $rs : array( $rs, $re );
                }
                return $by_thread;
            }
        }

        return $this->fetch_packed_recipients_php( $thread_ids, $thread_placeholders );
    }

    private function db_supports_window_functions() {
        static $supports = null;
        if ( $supports !== null ) return $supports;

        global $wpdb;

        $version = $wpdb->db_version();
        $server  = '';
        if ( method_exists( $wpdb, 'db_server_info' ) ) {
            $server = (string) $wpdb->db_server_info();
        }

        if ( empty( $version ) ) {
            return $supports = false;
        }

        if ( stripos( $server, 'mariadb' ) !== false ) {
            $supports = version_compare( $version, '10.2', '>=' );
        } else {
            $supports = version_compare( $version, '8.0', '>=' );
        }

        return $supports;
    }

    private function fetch_packed_recipients_php( array $thread_ids, $thread_placeholders ) {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT `thread_id`, `user_id`
             FROM `" . bm_get_table( 'recipients' ) . "`
             WHERE `thread_id` IN ({$thread_placeholders})
               AND `is_deleted` = 0
             ORDER BY `thread_id` ASC, `user_id` ASC",
            $thread_ids
        ) );

        $by_thread       = array();
        $current_tid     = null;
        $current_entries = array();
        $range_start     = null;
        $range_end       = null;

        $flush_run = function() use ( &$current_entries, &$range_start, &$range_end ) {
            if ( $range_start === null ) return;
            $current_entries[] = ( $range_start === $range_end )
                ? $range_start
                : array( $range_start, $range_end );
            $range_start = null;
            $range_end   = null;
        };

        foreach ( $rows as $row ) {
            $tid = (int) $row->thread_id;
            $uid = (int) $row->user_id;

            if ( $current_tid !== $tid ) {
                if ( $current_tid !== null ) {
                    $flush_run();
                    $by_thread[ $current_tid ] = $current_entries;
                }
                $current_tid     = $tid;
                $current_entries = array();
                $range_start     = $uid;
                $range_end       = $uid;
                continue;
            }

            if ( $uid === $range_end + 1 ) {
                $range_end = $uid;
            } else {
                $flush_run();
                $range_start = $uid;
                $range_end   = $uid;
            }
        }
        if ( $current_tid !== null ) {
            $flush_run();
            $by_thread[ $current_tid ] = $current_entries;
        }

        return $by_thread;
    }

    public function rest_admin_list_chat_rooms( WP_REST_Request $request ) {
        $page     = max( 1, (int) ( $request->get_param('page') ?: 1 ) );
        $per_page = max( 1, min( 100, (int) ( $request->get_param('per_page') ?: 20 ) ) );
        $search   = sanitize_text_field( $request->get_param('search') ?: '' );

        $query_args = array(
            'post_type'      => 'bpbm-chat',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'post_status'    => array( 'publish', 'draft' ),
            'orderby'        => 'title',
            'order'          => 'ASC',
        );

        if ( ! empty( $search ) ) {
            $query_args['s'] = $search;
        }

        $include = $request->get_param('include');
        if ( ! empty( $include ) ) {
            $query_args['post__in'] = array_map( 'intval', (array) $include );
            $query_args['posts_per_page'] = count( $query_args['post__in'] );
            unset( $query_args['paged'] );
        }

        $query = new WP_Query( $query_args );

        $chat_rooms = array();
        foreach ( $query->posts as $post ) {
            $item = $this->format_chat_room_for_rest( $post->ID );
            if ( $item ) $chat_rooms[] = $item;
        }

        return array(
            'items'   => $chat_rooms,
            'total'   => (int) $query->found_posts,
            'page'    => $page,
            'perPage' => $per_page,
            'pages'   => (int) $query->max_num_pages,
        );
    }

    public function rest_admin_create_chat_room( WP_REST_Request $request ) {
        $title = sanitize_text_field( $request->get_param( 'title' ) );

        if ( empty( $title ) ) {
            return new WP_Error( 'missing_title', __( 'Chat room title is required', 'bp-better-messages' ), array( 'status' => 400 ) );
        }

        $access   = (string) $request->get_param( 'access' );
        $settings = in_array( $access, self::ACCESS_MODES, true ) ? array( 'access_mode' => $access ) : array();

        $post_id = $this->create_chat_room( $title, $settings );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return $this->format_chat_room_for_rest( $post_id );
    }

    public function create_chat_room( $title, $settings = array() ) {
        $post_id = wp_insert_post( array(
            'post_type'   => 'bpbm-chat',
            'post_title'  => $title,
            'post_status' => 'publish',
        ), true );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        $this->save_chat_settings( $post_id, array_merge( $this->get_chat_settings( 0, true ), $settings ) );

        return (int) $post_id;
    }

    public function rest_admin_update_chat_room( WP_REST_Request $request ) {
        $chat_id = intval( $request->get_param( 'id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $title  = $request->get_param( 'title' );
        $status = $request->get_param( 'status' );

        $update = array( 'ID' => $chat_id );
        if ( $title !== null ) {
            $update['post_title'] = sanitize_text_field( $title );
        }
        if ( $status !== null && in_array( $status, array( 'publish', 'draft' ), true ) ) {
            $update['post_status'] = $status;
        }
        if ( count( $update ) > 1 ) {
            wp_update_post( $update );
        }

        $image_id = $request->get_param( 'imageId' );
        if ( $image_id !== null ) {
            $image_id = intval( $image_id );
            if ( $image_id > 0 ) {
                set_post_thumbnail( $chat_id, $image_id );
            } else {
                delete_post_thumbnail( $chat_id );
            }
        }

        $settings = $request->get_param( 'settings' );
        if ( is_array( $settings ) ) {
            $this->save_chat_settings( $chat_id, $settings );
        }

        $moderators = $request->get_param( 'moderators' );
        if ( is_array( $moderators ) ) {
            $this->save_chat_moderators( $chat_id, $moderators );
        }

        return $this->format_chat_room_for_rest( $chat_id );
    }

    private function save_chat_moderators( $chat_id, $moderators ) {
        $thread_id = $this->get_chat_thread_id( $chat_id );

        if ( ! $thread_id ) {
            return;
        }

        $user_ids = array();

        foreach ( $moderators as $user_id ) {
            $user_id = intval( $user_id );

            if ( $user_id <= 0 ) continue;
            if ( in_array( $user_id, $user_ids, true ) ) continue;
            if ( ! Better_Messages()->functions->is_user_exists( $user_id ) ) continue;

            $user_ids[] = $user_id;
        }

        $previous = Better_Messages()->functions->get_moderators( $thread_id );

        if ( count( $user_ids ) > 0 ) {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'moderators', $user_ids );
        } else {
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'moderators' );
        }

        if ( ! $this->is_ephemeral_chat( $chat_id ) ) {
            foreach ( $user_ids as $user_id ) {
                if ( ! Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true ) ) {
                    Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id, 'admin' );
                }
            }
        }

        $changed = count( array_diff( $user_ids, $previous ) ) > 0 || count( array_diff( $previous, $user_ids ) ) > 0;

        if ( $changed ) {
            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_info_changed', $thread_id );
        }
    }

    public function rest_admin_delete_chat_room( WP_REST_Request $request ) {
        $chat_id = intval( $request->get_param( 'id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        if ( $this->is_waiting( $chat_id ) ) {
            return Better_Messages()->network->busy();
        }

        $error = Better_Messages()->functions->erase_thread_error( (int) $this->get_chat_thread_id( $chat_id ) );

        if ( $error !== '' ) {
            return new WP_Error( 'bm_not_erasable', $error, array( 'status' => 409 ) );
        }

        wp_delete_post( $chat_id, true );

        return array( 'deleted' => true );
    }

    public function rest_admin_get_participants( WP_REST_Request $request ) {
        global $wpdb;

        $chat_id   = intval( $request->get_param( 'id' ) );
        $post      = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );
        $page      = max( 1, intval( $request->get_param( 'page' ) ?: 1 ) );
        $per_page  = 10;
        $offset    = ( $page - 1 ) * $per_page;
        $search    = sanitize_text_field( $request->get_param( 'search' ) ?: '' );

        $table = bm_get_table( 'recipients' );

        $search_clause = '';
        if ( ! empty( $search ) ) {
            $like = '%' . $wpdb->esc_like( $search ) . '%';
            $search_clause = $wpdb->prepare(
                " AND ( `users`.`display_name` LIKE %s OR `users`.`user_login` LIKE %s OR `users`.`user_email` LIKE %s )",
                $like, $like, $like
            );
        }

        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
            FROM `{$table}` `recipients`
            LEFT JOIN {$wpdb->users} `users` ON `users`.`ID` = `recipients`.`user_id`
            WHERE `thread_id` = %d
            AND ( ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )"
            . $search_clause,
            $thread_id
        ) );

        $user_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT `user_id`
            FROM `{$table}` `recipients`
            LEFT JOIN {$wpdb->users} `users` ON `users`.`ID` = `recipients`.`user_id`
            WHERE `thread_id` = %d
            AND ( ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )"
            . $search_clause .
            " ORDER BY `user_id` ASC
            LIMIT %d, %d",
            $thread_id, $offset, $per_page
        ) );

        $users = array();
        foreach ( $user_ids as $user_id ) {
            $users[] = Better_Messages()->functions->rest_user_item( $user_id );
        }

        return array(
            'users' => $users,
            'total' => $total,
            'pages' => (int) ceil( $total / $per_page ),
        );
    }

    public function rest_admin_add_participant( WP_REST_Request $request ) {
        $chat_id  = intval( $request->get_param( 'id' ) );
        $post     = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $user_ids = $request->get_param( 'user_ids' );
        if ( ! is_array( $user_ids ) ) {
            $user_ids = array( intval( $user_ids ) );
        }
        $user_ids = array_map( 'intval', $user_ids );

        if ( $this->is_waiting( $chat_id ) ) {
            return Better_Messages()->network->busy();
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );
        $added = 0;

        foreach ( $user_ids as $user_id ) {
            if ( ! Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true ) ) {
                Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id, 'admin' );
                $added++;
            }
        }

        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed', $thread_id );

        return array( 'added' => $added );
    }

    public function rest_admin_remove_participant( WP_REST_Request $request ) {
        $chat_id = intval( $request->get_param( 'id' ) );
        $user_id = intval( $request->get_param( 'user_id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );

        if ( ! Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true ) ) {
            return new WP_Error( 'not_participant', __( 'User is not a participant', 'bp-better-messages' ), array( 'status' => 400 ) );
        }

        Better_Messages()->functions->remove_participant_from_thread( $thread_id, $user_id );

        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed', $thread_id );

        return array( 'removed' => true );
    }

    public function rest_admin_duplicate_chat_room( WP_REST_Request $request ) {
        $chat_id = intval( $request->get_param( 'id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $settings = $this->get_chat_settings( $chat_id, true );

        if ( ctype_digit( (string) $settings['room_page'] ) ) {
            $settings['room_page'] = '';
        }

        $new_id = wp_insert_post( array(
            'post_type'   => 'bpbm-chat',
            'post_title'  => $post->post_title . ' (' . __( 'Copy', 'bp-better-messages' ) . ')',
            'post_status' => 'publish',
        ) );

        if ( is_wp_error( $new_id ) ) {
            return $new_id;
        }

        update_post_meta( $new_id, 'bpbm-chat-settings', $settings );
        $this->mark_drop_in_hours( $new_id, wp_parse_args( $settings, array( 'room_type' => 'chat', 'drop_in_hours' => array() ) ) );

        $can_join = get_post_meta( $chat_id, 'bpbm-chat-can-join', true );
        if ( ! empty( $can_join ) ) {
            update_post_meta( $new_id, 'bpbm-chat-can-join', $can_join );
        }

        $auto_add = get_post_meta( $chat_id, 'bpbm-chat-auto-add', true );
        if ( ! empty( $auto_add ) ) {
            update_post_meta( $new_id, 'bpbm-chat-auto-add', $auto_add );
        }

        if ( has_post_thumbnail( $chat_id ) ) {
            set_post_thumbnail( $new_id, get_post_thumbnail_id( $chat_id ) );
        }

        $this->save_chat_settings( $new_id, $settings );

        $copy_participants = ! empty( $request->get_param( 'copyParticipants' ) );

        if ( $copy_participants ) {
            $source_thread_id = $this->get_chat_thread_id( $chat_id );
            if ( $source_thread_id ) {
                $new_thread_id = $this->get_chat_thread_id( $new_id );
                if ( $new_thread_id ) {
                    $recipient_ids = Better_Messages()->functions->get_recipients_ids( $source_thread_id );
                    foreach ( $recipient_ids as $user_id ) {
                        Better_Messages()->functions->add_participant_to_thread( $new_thread_id, $user_id, 'admin' );
                    }

                    $moderators = Better_Messages()->functions->get_moderators( $source_thread_id );
                    if ( count( $moderators ) > 0 ) {
                        Better_Messages()->functions->update_thread_meta( $new_thread_id, 'moderators', $moderators );
                    }
                }
            }
        }

        return $this->format_chat_room_for_rest( $new_id );
    }

    public function rest_admin_clear_chat_room( WP_REST_Request $request ) {
        $chat_id = intval( $request->get_param( 'id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );

        if ( ! $thread_id ) {
            return new WP_Error( 'no_thread', __( 'Chat room has no thread', 'bp-better-messages' ), array( 'status' => 400 ) );
        }

        return $this->clear_thread_messages( $thread_id, 50 );
    }

    public function rest_admin_remove_all_participants( WP_REST_Request $request ) {
        global $wpdb;

        $chat_id = intval( $request->get_param( 'id' ) );
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' ) {
            return new WP_Error( 'not_found', __( 'Chat room not found', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );

        if ( ! $thread_id ) {
            return new WP_Error( 'no_thread', __( 'Chat room has no thread', 'bp-better-messages' ), array( 'status' => 400 ) );
        }

        $wpdb->delete( bm_get_table( 'recipients' ), array( 'thread_id' => $thread_id ), array( '%d' ) );

        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed', $thread_id );

        return array( 'removed' => true );
    }

    private function format_chat_room_for_rest( $chat_id ) {
        $post = get_post( $chat_id );
        if ( ! $post ) return null;

        $settings = $this->get_chat_settings( $chat_id, true );
        $thread_id = $this->get_chat_thread_id( $chat_id );

        $image_id  = 0;
        $image_url = '';

        if ( has_post_thumbnail( $chat_id ) ) {
            $image_id = (int) get_post_thumbnail_id( $chat_id );
            if ( $image_id ) {
                $src = wp_get_attachment_image_src( $image_id, array( 100, 100 ) );
                if ( $src ) {
                    $image_url = $src[0];
                }
            }
        }

        $inbox_url = '';
        if ( $thread_id ) {
            $inbox_url = Better_Messages()->functions->get_user_messages_url( get_current_user_id(), $thread_id );
        }

        $message_count = 0;
        if ( $thread_id ) {
            $message_count = (int) Better_Messages()->functions->get_thread_message_count( $thread_id );
        }

        $auto_cleanup_next = null;
        $auto_cleanup_last = null;

        if ( in_array( $settings['auto_cleanup'], self::AUTO_CLEANUP_MODES, true ) ) {
            $datetime_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

            if ( $settings['auto_cleanup'] === 'schedule' ) {
                $occurrences = $this->get_auto_cleanup_occurrences( $settings );
                if ( $occurrences ) {
                    $auto_cleanup_next = wp_date( $datetime_format, $occurrences['next'] );
                }
            }

            $last_cleaned = (int) get_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-cleaned', true );
            if ( $last_cleaned > 0 ) {
                $auto_cleanup_last = wp_date( $datetime_format, $last_cleaned );
            }
        }

        $moderators = array();

        if ( $thread_id ) {
            foreach ( Better_Messages()->functions->get_moderators( $thread_id ) as $moderator_id ) {
                if ( $moderator_id <= 0 ) continue;
                if ( ! Better_Messages()->functions->is_user_exists( $moderator_id ) ) continue;

                $moderators[] = Better_Messages()->functions->rest_user_item( $moderator_id );
            }
        }

        return array(
            'id'              => (int) $post->ID,
            'title'           => $post->post_title,
            'status'          => $post->post_status,
            'threadId'        => (int) $thread_id,
            'inboxUrl'        => $inbox_url,
            'imageId'         => $image_id,
            'imageUrl'        => $image_url,
            'settings'        => $settings,
            'moderators'      => $moderators,
            'messageCount'    => $message_count,
            'autoCleanupNext' => $auto_cleanup_next,
            'autoCleanupLast' => $auto_cleanup_last,
            'roomLink'        => $this->room_link( $chat_id ),
            'roomPageFound'   => $this->room_page_item( $this->room_page_found( $chat_id ) ),
            'roomPage'        => $this->room_page_item( $this->room_page_id( $chat_id ) ),
        );
    }

    private function room_page_item( $post_id ) {
        $post = $post_id > 0 ? get_post( (int) $post_id ) : null;

        if ( ! $post ) {
            return null;
        }

        return array(
            'id'    => (int) $post->ID,
            'title' => $post->post_title !== '' ? $post->post_title : '#' . $post->ID,
            'url'   => (string) get_permalink( $post ),
            'type'  => $post->post_type,
        );
    }

    const DESCRIPTION_MAX = 500;

    public function sanitize_description( $text ) {
        if ( ! is_string( $text ) ) {
            return '';
        }

        $text = wp_check_invalid_utf8( $text );
        $text = str_replace( array( "\r\n", "\r" ), "\n", $text );
        $text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
        $text = preg_replace( '@<[a-zA-Z!/?][^>]*>@', '', (string) $text );
        $text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $text );
        $text = preg_replace( '/[ \t]+\n/', "\n", (string) $text );
        $text = preg_replace( '/\n{3,}/', "\n\n", (string) $text );
        $text = trim( (string) $text );

        if ( function_exists( 'mb_substr' ) ) {
            $text = mb_substr( $text, 0, self::DESCRIPTION_MAX );
        } else {
            $text = substr( $text, 0, self::DESCRIPTION_MAX );
        }

        return trim( $text );
    }

    public function get_chat_description( $chat_id ) {
        $settings = get_post_meta( $chat_id, 'bpbm-chat-settings', true );

        return is_array( $settings ) && isset( $settings['description'] ) && is_string( $settings['description'] )
            ? $settings['description']
            : '';
    }

    private function save_chat_settings( $chat_id, $settings ) {
        $thread_id = $this->get_chat_thread_id( $chat_id );

        $checkbox_fields = array(
            'only_joined_can_read', 'auto_join', 'auto_exclude', 'auto_remove_inactive',
            'hide_participants', 'hide_participants_count', 'enable_chat_email_notifications',
            'enable_files', 'hide_from_thread_list', 'enable_notifications', 'allow_guests', 'show_to_guests', 'show_when_closed',
            'show_online_users', 'open_online_users', 'enable_system_messages', 'ephemeral_participants',
            'moderators_can_invite', 'notify_while_hidden'
        );

        foreach ( $checkbox_fields as $field ) {
            if ( ! isset( $settings[ $field ] ) ) {
                $settings[ $field ] = '0';
            }
        }

        if ( $settings['ephemeral_participants'] === '1' ) {
            $settings['auto_join']                       = '0';
            $settings['auto_exclude']                    = '0';
            $settings['auto_remove_inactive']            = '0';
            $settings['auto_add']                        = isset( $settings['roles_mode'] ) && $settings['roles_mode'] === 'restrict' ? $this->listed_roles() : array();
            $settings['enable_notifications']            = '0';
            $settings['notification_level']              = 'none';
            $settings['enable_chat_email_notifications'] = '0';
            $settings['hide_from_thread_list']           = '1';
            $settings['notify_while_hidden']             = '0';
        }

        $this->normalize_notification_settings( $settings );

        $stored_settings = $this->get_chat_settings( $chat_id, true );
        $previous_level  = $stored_settings['notification_level'];
        $was_ephemeral   = $stored_settings['ephemeral_participants'] === '1';

        foreach ( array( 'group_video_calls', 'group_audio_calls', 'transcript_download' ) as $call_field ) {
            if ( isset( $settings[ $call_field ] ) ) {
                $settings[ $call_field ] = $settings[ $call_field ] === '1' ? '1' : '0';
            }
        }

        $this->sanitize_auto_remove_inactive_settings( $settings );
        $this->sanitize_auto_cleanup_settings( $settings );

        if ( in_array( $settings['auto_cleanup'], self::AUTO_CLEANUP_MODES, true ) ) {
            update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup', $settings['auto_cleanup'] );
        } else {
            delete_post_meta( $chat_id, 'bpbm-chat-auto-cleanup' );
        }

        if ( $settings['auto_cleanup'] === 'schedule' ) {
            if ( get_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run', true ) === '' ) {
                update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run', (string) time() );
            }
        } else {
            delete_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run' );
        }

        if ( ! isset( $settings['auto_exclude'] ) || $settings['auto_exclude'] !== '1' ) {
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_exclude_hash' );
        }

        $kses_fields = array( 'must_join_message', 'not_allowed_text', 'not_allowed_reply_text', 'must_login_text', 'closed_message' );
        foreach ( $kses_fields as $field ) {
            if ( isset( $settings[ $field ] ) && ! empty( $settings[ $field ] ) ) {
                $settings[ $field ] = wp_kses( $settings[ $field ], 'user_description' );
            }
        }

        $text_fields = array( 'join_button_text', 'login_button_text', 'guest_button_text' );
        foreach ( $text_fields as $field ) {
            if ( isset( $settings[ $field ] ) && ! empty( $settings[ $field ] ) ) {
                $settings[ $field ] = sanitize_text_field( $settings[ $field ] );
            }
        }

        $settings['description'] = isset( $settings['description'] )
            ? $this->sanitize_description( $settings['description'] )
            : $stored_settings['description'];

        $settings['room_page'] = isset( $settings['room_page'] )
            ? $this->sanitize_room_page( $settings['room_page'] )
            : $stored_settings['room_page'];

        $valid_event_keys = Better_Messages_System_Messages::get_event_keys();
        $settings['system_messages_disabled_types'] = isset( $settings['system_messages_disabled_types'] ) && is_array( $settings['system_messages_disabled_types'] )
            ? array_values( array_intersect( $settings['system_messages_disabled_types'], $valid_event_keys ) )
            : array();

        $leave_delay = isset( $settings['presence_leave_delay'] ) ? trim( (string) $settings['presence_leave_delay'] ) : '';
        $settings['presence_leave_delay'] = is_numeric( $leave_delay ) ? (string) min( 300, max( 0, (int) round( (float) $leave_delay ) ) ) : '';

        $this->sanitize_drop_in_settings( $settings, $stored_settings );
        $this->mark_drop_in_hours( $chat_id, $settings );
        $this->sanitize_access_settings( $settings, $stored_settings );

        update_post_meta( $chat_id, 'bpbm-chat-settings', $settings );

        if ( Better_Messages()->realtime && $settings['ephemeral_participants'] === '1' && ! $was_ephemeral && $thread_id ) {
            global $wpdb;
            $wpdb->delete( bm_get_table( 'recipients' ), array( 'thread_id' => $thread_id ), array( '%d' ) );
            Better_Messages()->hooks->clean_thread_cache( $thread_id );
        }

        $notifications_enabled = $this->sync_hidden_room( $thread_id, $settings );

        if ( $settings['enable_notifications'] === '1' ) {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'enable_notifications', '1' );
        } else {
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'enable_notifications' );
            $notifications_enabled = false;
        }

        if ( $settings['enable_system_messages'] === '1' ) {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'enable_system_messages', 'yes' );
        } else {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'enable_system_messages', 'no' );
        }

        if ( ! empty( $settings['system_messages_disabled_types'] ) ) {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'system_messages_disabled_types', $settings['system_messages_disabled_types'] );
        } else {
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'system_messages_disabled_types' );
        }

        if ( ! $notifications_enabled ) {
            Better_Messages()->functions->update_thread_meta( $thread_id, 'email_disabled', '1' );
        } else {
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'email_disabled' );
        }

        $this->sync_notification_meta( $thread_id, $settings, $previous_level );

        $resolved = $this->get_chat_settings( $chat_id );

        if ( isset( $settings['can_join'] ) ) {
            update_post_meta( $chat_id, 'bpbm-chat-can-join', $resolved['can_join'] );
        } else {
            delete_post_meta( $chat_id, 'bpbm-chat-can-join' );
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_exclude_hash' );
        }

        if ( isset( $settings['auto_add'] ) ) {
            update_post_meta( $chat_id, 'bpbm-chat-auto-add', $resolved['auto_add'] );
        } else {
            delete_post_meta( $chat_id, 'bpbm-chat-auto-add' );
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_add_hash' );
        }

        $this->sync_auto_add_users( $chat_id );

        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed', $thread_id );
    }

    private function sanitize_drop_in_settings( array &$settings, array $stored ) {
        foreach ( array( 'room_type', 'drop_in_readers', 'drop_in_hours', 'drop_in_closing' ) as $field ) {
            if ( ! array_key_exists( $field, $settings ) ) {
                $settings[ $field ] = $stored[ $field ];
            }
        }

        if ( ! in_array( $settings['room_type'], array( 'chat', 'video', 'audio' ), true ) ) {
            $settings['room_type'] = 'chat';
        }

        if ( ! in_array( $settings['drop_in_readers'], array( 'watch', 'chat' ), true ) ) {
            $settings['drop_in_readers'] = 'watch';
        }

        if ( ! in_array( $settings['drop_in_closing'], array( 'end', 'finish' ), true ) ) {
            $settings['drop_in_closing'] = 'end';
        }

        $settings['drop_in_hours'] = $this->sanitize_drop_in_hours( $settings['drop_in_hours'] );
    }

    public function sanitize_drop_in_hours( $hours ) {
        if ( ! is_array( $hours ) ) {
            return array();
        }

        $clean = array();

        foreach ( array_slice( array_values( $hours ), 0, 50 ) as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['day'], $row['from'], $row['to'] ) ) {
                continue;
            }

            $day  = (int) $row['day'];
            $from = trim( (string) $row['from'] );
            $to   = trim( (string) $row['to'] );

            if ( $day < 0 || $day > 6 ) {
                continue;
            }

            if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $from ) || ! preg_match( '/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $to ) ) {
                continue;
            }

            if ( $to === $from ) {
                continue;
            }

            $clean[] = array( 'day' => $day, 'from' => $from, 'to' => $to );
        }

        usort( $clean, function ( $a, $b ) {
            return $a['day'] === $b['day'] ? strcmp( $a['from'], $b['from'] ) : $a['day'] - $b['day'];
        } );

        return $clean;
    }

    private function mark_drop_in_hours( $chat_id, array $settings ) {
        if ( $settings['room_type'] !== 'chat' && ! empty( $settings['drop_in_hours'] ) ) {
            update_post_meta( $chat_id, 'bpbm-chat-drop-in-hours', '1' );
        } else {
            delete_post_meta( $chat_id, 'bpbm-chat-drop-in-hours' );
        }
    }

    public function drop_in_type( $chat_id, $settings = null ) {
        if ( ! Better_Messages()->websocket ) {
            return '';
        }

        if ( $settings === null ) {
            $settings = $this->get_chat_settings( $chat_id );
        }

        return in_array( $settings['room_type'], array( 'video', 'audio' ), true ) ? $settings['room_type'] : '';
    }

    public function drop_in_type_of_thread( $thread_id ) {
        if ( Better_Messages()->functions->get_thread_type( $thread_id ) !== 'chat-room' ) {
            return '';
        }

        return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            return $chat_id ? $this->drop_in_type( $chat_id ) : '';
        } );
    }

    public function drop_in_windows( array $hours, $now = null, $days = 8 ) {
        if ( empty( $hours ) ) {
            return array();
        }

        $now      = $now === null ? time() : (int) $now;
        $timezone = wp_timezone();
        $windows  = array();

        $today = new DateTime( '@' . $now );
        $today->setTimezone( $timezone );
        $today->setTime( 12, 0, 0 );

        for ( $offset = -1; $offset <= $days; $offset++ ) {
            $date = clone $today;
            $date->modify( ( $offset >= 0 ? '+' : '' ) . $offset . ' day' );
            $weekday = (int) $date->format( 'w' );
            $ymd     = $date->format( 'Y-m-d' );

            foreach ( $hours as $row ) {
                if ( (int) $row['day'] !== $weekday ) {
                    continue;
                }

                $start = new DateTime( $ymd . ' ' . $row['from'] . ':00', $timezone );

                if ( $row['to'] === '24:00' ) {
                    $end = new DateTime( $ymd . ' 00:00:00', $timezone );
                    $end->modify( '+1 day' );
                } else {
                    $end = new DateTime( $ymd . ' ' . $row['to'] . ':00', $timezone );

                    if ( strcmp( $row['to'], $row['from'] ) < 0 ) {
                        $end->modify( '+1 day' );
                    }
                }

                $windows[] = array( $start->getTimestamp(), $end->getTimestamp() );
            }
        }

        usort( $windows, function ( $a, $b ) {
            return $a[0] - $b[0];
        } );

        $merged = array();

        foreach ( $windows as $window ) {
            $last = count( $merged ) - 1;

            if ( $last >= 0 && $window[0] <= $merged[ $last ][1] ) {
                $merged[ $last ][1] = max( $merged[ $last ][1], $window[1] );
            } else {
                $merged[] = $window;
            }
        }

        return array_values( array_filter( $merged, function ( $window ) use ( $now ) {
            return $window[1] > $now;
        } ) );
    }

    public function is_drop_in_open( array $settings, $now = null ) {
        if ( empty( $settings['drop_in_hours'] ) ) {
            return true;
        }

        $now = $now === null ? time() : (int) $now;

        foreach ( $this->drop_in_windows( $settings['drop_in_hours'], $now, 1 ) as $window ) {
            if ( $window[0] <= $now && $now < $window[1] ) {
                return true;
            }
        }

        return false;
    }

    public function drop_in_opens_at( array $settings, $now = null ) {
        $now = $now === null ? time() : (int) $now;

        foreach ( $this->drop_in_windows( $settings['drop_in_hours'], $now ) as $window ) {
            if ( $window[0] > $now ) {
                return $window[0];
            }
        }

        return 0;
    }

    private function sanitize_auto_remove_inactive_settings( array &$settings ) {
        $settings['auto_remove_inactive_days'] = isset( $settings['auto_remove_inactive_days'] )
            ? (string) max( 1, (int) $settings['auto_remove_inactive_days'] )
            : '30';

        if ( ! isset( $settings['auto_remove_inactive_mode'] ) || ! in_array( $settings['auto_remove_inactive_mode'], self::AUTO_REMOVE_INACTIVE_MODES, true ) ) {
            $settings['auto_remove_inactive_mode'] = 'site';
        }

        if ( ! function_exists( 'get_editable_roles' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $valid_roles   = array_keys( get_editable_roles() );
        $valid_roles[] = 'bm-guest';

        $submitted = isset( $settings['auto_remove_inactive_roles'] ) && is_array( $settings['auto_remove_inactive_roles'] )
            ? $settings['auto_remove_inactive_roles']
            : array();

        $settings['auto_remove_inactive_roles'] = array_values( array_unique( array_intersect(
            array_map( 'sanitize_key', $submitted ),
            $valid_roles
        ) ) );
    }

    private function sanitize_auto_cleanup_settings( array &$settings ) {
        if ( ! isset( $settings['auto_cleanup'] ) || ! in_array( $settings['auto_cleanup'], self::AUTO_CLEANUP_MODES, true ) ) {
            $settings['auto_cleanup'] = '0';
        }

        if ( ! isset( $settings['auto_cleanup_frequency'] ) || ! in_array( $settings['auto_cleanup_frequency'], self::AUTO_CLEANUP_FREQUENCIES, true ) ) {
            $settings['auto_cleanup_frequency'] = 'daily';
        }

        $day = isset( $settings['auto_cleanup_day'] ) ? (int) $settings['auto_cleanup_day'] : 1;
        if ( $day < 0 || $day > 6 ) {
            $day = 1;
        }
        $settings['auto_cleanup_day'] = (string) $day;

        $time = isset( $settings['auto_cleanup_time'] ) ? trim( (string) $settings['auto_cleanup_time'] ) : '03:00';
        if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time ) ) {
            $time = '03:00';
        }
        $settings['auto_cleanup_time'] = $time;

        $limit = isset( $settings['auto_cleanup_limit'] ) ? (int) $settings['auto_cleanup_limit'] : 1000;
        if ( $limit < 1 ) {
            $limit = 1000;
        }
        $settings['auto_cleanup_limit'] = (string) $limit;
    }

    public function get_auto_cleanup_occurrences( $settings ) {
        if ( ! isset( $settings['auto_cleanup'] ) || $settings['auto_cleanup'] !== 'schedule' ) {
            return false;
        }

        $time = isset( $settings['auto_cleanup_time'] ) ? (string) $settings['auto_cleanup_time'] : '03:00';

        if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches ) ) {
            $matches = array( '03:00', '03', '00' );
        }

        $hour   = (int) $matches[1];
        $minute = (int) $matches[2];

        $timezone = wp_timezone();
        $now      = new DateTime( 'now', $timezone );

        $previous = new DateTime( 'now', $timezone );
        $previous->setTime( $hour, $minute, 0 );

        if ( isset( $settings['auto_cleanup_frequency'] ) && $settings['auto_cleanup_frequency'] === 'weekly' ) {
            $target_day  = isset( $settings['auto_cleanup_day'] ) ? (int) $settings['auto_cleanup_day'] : 1;
            $current_day = (int) $previous->format( 'w' );
            $diff        = $target_day - $current_day;

            if ( $diff !== 0 ) {
                $previous->modify( ( $diff > 0 ? '+' : '' ) . $diff . ' days' );
            }

            if ( $previous > $now ) {
                $previous->modify( '-7 days' );
            }

            $next = clone $previous;
            $next->modify( '+7 days' );
        } else {
            if ( $previous > $now ) {
                $previous->modify( '-1 day' );
            }

            $next = clone $previous;
            $next->modify( '+1 day' );
        }

        return array(
            'previous' => $previous->getTimestamp(),
            'next'     => $next->getTimestamp(),
        );
    }

    public function clear_thread_messages( $thread_id, $batch_size = 50 ) {
        global $wpdb;

        $thread_id  = (int) $thread_id;
        $batch_size = max( 1, (int) $batch_size );
        $table      = bm_get_table( 'messages' );

        $message_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM `{$table}` WHERE `thread_id` = %d LIMIT %d",
            $thread_id, $batch_size
        ) );

        $deleted = count( $message_ids );

        if ( $deleted > 0 ) {
            foreach ( $message_ids as $message_id ) {
                Better_Messages()->functions->delete_message( (int) $message_id, $thread_id, false, 'delete' );
            }
        }

        $remaining = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE `thread_id` = %d",
            $thread_id
        ) );

        $done = $remaining === 0;

        if ( $done ) {
            $time = bp_core_current_time();

            $wpdb->query( $wpdb->prepare(
                "UPDATE " . bm_get_table('recipients') . "
                SET unread_count = 0,
                last_read = %s,
                last_delivered = %s
                WHERE thread_id = %d",
                $time, $time, $thread_id
            ) );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_thread_cleared', $thread_id );
        }

        return array(
            'done'      => $done,
            'deleted'   => $deleted,
            'remaining' => $remaining,
        );
    }

    private function room_image_srcset( $image_id, $base_src ){
        $sharp_side = 600;

        $meta = wp_get_attachment_metadata( $image_id );

        if( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
            return '';
        }

        $full_w = (int) $meta['width'];
        $full_h = (int) $meta['height'];

        $base_side = empty( $base_src[3] ) ? min( $full_w, $full_h ) : min( (int) $base_src[1], (int) $base_src[2] );

        if( $base_side <= 0 || $base_side >= $sharp_side ) {
            return '';
        }

        $sizes = ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) ? $meta['sizes'] : array();
        $sizes['full'] = array( 'width' => $full_w, 'height' => $full_h );

        $registered = wp_get_registered_image_subsizes();
        $candidates = array();

        foreach( $sizes as $name => $size ){
            if( ! is_array( $size ) || empty( $size['width'] ) || empty( $size['height'] ) ) continue;

            $w    = (int) $size['width'];
            $h    = (int) $size['height'];
            $side = min( $w, $h );

            if( $side <= $base_side ) continue;

            $crop = isset( $registered[ $name ]['crop'] ) ? $registered[ $name ]['crop'] : false;
            if( is_array( $crop ) && array_values( $crop ) !== array( 'center', 'center' ) ) continue;

            if( abs( $w - $h ) > 1 && ! wp_image_matches_ratio( $w, $h, $full_w, $full_h ) ) continue;

            if( ! isset( $candidates[ $side ] ) || $w * $h < $candidates[ $side ]['area'] ) {
                $candidates[ $side ] = array( 'name' => $name, 'area' => $w * $h );
            }
        }

        ksort( $candidates, SORT_NUMERIC );

        $entries = array( str_replace( ' ', '%20', $base_src[0] ) . ' ' . $base_side . 'w' );
        $seen    = array( $base_src[0] => true );

        foreach( $candidates as $side => $candidate ){
            $src = wp_get_attachment_image_src( $image_id, $candidate['name'] );

            if( ! $src || isset( $seen[ $src[0] ] ) ) continue;

            $seen[ $src[0] ] = true;
            $entries[] = str_replace( ' ', '%20', $src[0] ) . ' ' . $side . 'w';

            if( $side >= $sharp_side ) break;
        }

        return count( $entries ) > 1 ? implode( ', ', $entries ) : '';
    }

    public function rest_thread_item( $thread_item, $thread_id, $thread_type, $include_personal, $user_id ){
        if( $thread_type !== 'chat-room'){
            return $thread_item;
        }

        if( Better_Messages()->network->elsewhere( $thread_id ) ){
            return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_item, $thread_id, $thread_type, $include_personal, $user_id ) {
                return $this->rest_thread_item( $thread_item, $thread_id, $thread_type, $include_personal, $user_id );
            } );
        }

        $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
        $settings = $this->get_chat_settings( $chat_id );

        $recipients = Better_Messages()->functions->get_recipients( $thread_id );



        $is_participant = isset( $recipients[$user_id] );

        $thread_item['imageSrcset'] = '';

        if( has_post_thumbnail( $chat_id ) ) {
            $image_id = get_post_thumbnail_id($chat_id);

            if ($image_id) {
                $image_src = wp_get_attachment_image_src($image_id, [100, 100]);
                if ($image_src) {
                    $thread_item['image'] = $image_src[0];
                    $thread_item['imageSrcset'] = $this->room_image_srcset( (int) $image_id, $image_src );
                }
            }
        }

        $thread_item['chatRoom']['id']                   = (int) $chat_id;

        if( Better_Messages()->network->is_active() ){
            $thread_item['chatRoom']['site'] = get_current_blog_id();
        }

        $post = get_post( $chat_id );
        $is_closed = ( $post && $post->post_status === 'draft' );
        $thread_item['chatRoom']['isClosed']             = $is_closed;

        $template =  $settings['template'];
        $thread_item['chatRoom']['template']             = $template;
        $thread_item['chatRoom']['modernLayout']         = $settings['modernLayout'];

        $thread_item['chatRoom']['onlyJoinedCanRead']    = ( $settings['only_joined_can_read'] === '1' );
        $thread_item['chatRoom']['enableFiles']          = ( $settings['enable_files'] === '1' );
        $thread_item['chatRoom']['guestAllowed']         = in_array( 'bm-guest', $settings['can_join'] );
        $thread_item['chatRoom']['mustJoinMessage']      = $settings['must_join_message'];
        $thread_item['chatRoom']['joinButtonText']       = $settings['join_button_text'];
        $thread_item['chatRoom']['notAllowedText']       = $settings['not_allowed_text'];
        $thread_item['chatRoom']['notAllowedReplyText']  = $settings['not_allowed_reply_text'];
        $thread_item['chatRoom']['mustLoginText']        = $settings['must_login_text'];
        $thread_item['chatRoom']['loginButtonText']      = $settings['login_button_text'];
        $thread_item['chatRoom']['guestButtonText']        = $settings['guest_button_text'];
        $thread_item['chatRoom']['showOnlineUsers']        = ( $settings['show_online_users'] === '1' );
        $thread_item['chatRoom']['openOnlineUsers']        = ( $settings['show_online_users'] === '1' && $settings['open_online_users'] === '1' );
        $thread_item['chatRoom']['closedMessage']            = $settings['closed_message'];
        $thread_item['chatRoom']['description']              = (string) $settings['description'];

        $drop_in = $this->drop_in_type( $chat_id, $settings );
        $thread_item['chatRoom']['roomType'] = $drop_in !== '' ? $drop_in : 'chat';

        if ( $drop_in !== '' ) {
            $thread_item['chatRoom']['dropIn'] = array(
                'readers'  => $settings['drop_in_readers'],
                'closing'  => $settings['drop_in_closing'],
                'always'   => empty( $settings['drop_in_hours'] ),
                'windows'  => $this->drop_in_windows( $settings['drop_in_hours'] ),
            );
        }

        $is_ephemeral = $this->is_ephemeral_chat( $chat_id );
        $thread_item['chatRoom']['ephemeral'] = $is_ephemeral;

        if( $is_ephemeral ){
            $thread_item['chatRoom']['guestAllowed'] = in_array( 'bm-guest', $settings['can_reply'] );
        }

        $banned_until = ( $include_personal && (int) $user_id !== 0 && isset( Better_Messages()->moderation ) )
            ? Better_Messages()->moderation->get_ban_expiration( (int) $thread_id, (int) $user_id )
            : 0;

        if( $include_personal && $is_ephemeral ) {
            $is_moderator = user_can( $user_id, 'manage_options') || Better_Messages()->functions->is_thread_moderator( $thread_id, $user_id ) ;

            $can_read = $this->user_can_read( $user_id, $chat_id );

            if( Better_Messages()->websocket ){
                $thread_item['chatRoom']['broadcastToken'] = $can_read && ! Better_Messages()->hooks->is_view_restricted( $user_id )
                    ? Better_Messages()->websocket->get_thread_broadcast_token( $thread_id )
                    : '';

                if( (int) $user_id === 0 ){
                    $thread_item['chatRoom']['visitorPass'] = $this->visitor_may_hear( $thread_id )
                        ? Better_Messages()->websocket->get_room_visitor_pass( $thread_id )
                        : '';
                }
            }

            $thread_item['isHidden'] = 1;
            $thread_item['permissions']['canMinimize'] = false;
            $thread_item['permissions']['canMuteThread'] = false;

            $thread_item['chatRoom']['autoJoin'] = false;
            $thread_item['chatRoom']['isJoined'] = false;
            $thread_item['chatRoom']['canJoin']  = false;
            $thread_item['chatRoom']['canRead']  = $can_read;
            $thread_item['chatRoom']['bannedUntil'] = $can_read ? 0 : $banned_until;
            $thread_item['chatRoom']['hideParticipants'] = ! $can_read || ( ! $is_moderator && $settings['hide_participants'] === '1' );
            $thread_item['chatRoom']['hideParticipantsCount'] = ! $can_read || ( ! $is_moderator && $settings['hide_participants_count'] === '1' );

            if( $is_moderator ){
                $thread_item['restricted'] = Better_Messages()->moderation->get_restricted_users( $thread_id );
                $thread_item['chatRoom']['protectedUsers'] = Better_Messages()->moderation->get_protected_users( $thread_id, $user_id );
            }

            if ( ! $can_read ) {
                $thread_item['permissions']['canReply'] = false;

                if( count($thread_item['permissions']['canReplyMsg']) === 0 ){
                    $thread_item['permissions']['canReplyMsg']['cant_reply_to_chat'] = $settings['not_allowed_reply_text'];
                }
            } else if ( $is_closed && ! $is_moderator ) {
                $thread_item['permissions']['canReply'] = false;
                $thread_item['permissions']['canReplyMsg']['chat_room_closed'] = $settings['closed_message'];
            } else {
                $can_reply = $this->user_can_reply( $user_id, $chat_id );
                $thread_item['permissions']['canReply'] = $can_reply;

                if( ! $can_reply && count($thread_item['permissions']['canReplyMsg']) === 0 ){
                    $thread_item['permissions']['canReplyMsg']['cant_reply_to_chat'] = $settings['not_allowed_reply_text'];
                }
            }
        } else if( $include_personal ) {
            $is_moderator = user_can( $user_id, 'manage_options') || Better_Messages()->functions->is_thread_moderator( $thread_id, $user_id ) ;

            $auto_join = $this->auto_join_enabled( $chat_id, $user_id );

            if( $auto_join && ! $is_participant ){
                $is_participant = $this->add_to_chat( $user_id, $chat_id );

                if( $is_participant && isset( $thread_item['participants'] ) && is_array( $thread_item['participants'] ) && ! in_array( (int) $user_id, $thread_item['participants'], true ) ){
                    $thread_item['participants'][] = (int) $user_id;
                    $thread_item['participantsCount'] = count( $thread_item['participants'] );
                }
            }

            $thread_item['chatRoom']['autoJoin'] = $auto_join;
            $thread_item['chatRoom']['isJoined'] = $is_participant;
            $thread_item['chatRoom']['canJoin']  = $this->user_can_join($user_id, $chat_id);
            $thread_item['chatRoom']['bannedUntil'] = $thread_item['chatRoom']['canJoin'] ? 0 : $banned_until;
            $thread_item['chatRoom']['hideParticipants'] = ( ! $is_moderator && $settings['hide_participants'] === '1' );
            $thread_item['chatRoom']['hideParticipantsCount'] = ( ! $is_moderator && $settings['hide_participants_count'] === '1' );

            if ( ! $is_participant ) {
                $thread_item['isHidden'] = 1;
                $thread_item['notifiesWhileHidden'] = 0;
                $thread_item['permissions']['canReply'] = false;
                $thread_item['permissions']['canMinimize'] = false;
                $thread_item['permissions']['canMuteThread'] = false;
                $thread_item['chatRoom']['hideParticipants'] = true;
                $thread_item['chatRoom']['hideParticipantsCount'] = true;
            } else {
                if( $is_moderator ){
                    $thread_item['restricted'] = Better_Messages()->moderation->get_restricted_users( $thread_id );
                    $thread_item['chatRoom']['protectedUsers'] = Better_Messages()->moderation->get_protected_users( $thread_id, $user_id );
                }

                if ( $is_closed && ! $is_moderator ) {
                    $thread_item['permissions']['canReply'] = false;
                    $thread_item['permissions']['canReplyMsg']['chat_room_closed'] = $settings['closed_message'];
                } else {
                    $can_reply = $this->user_can_reply( $user_id, $chat_id );
                    $thread_item['permissions']['canReply'] = $can_reply;

                    if( ! $can_reply ){
                        if( count($thread_item['permissions']['canReplyMsg']) === 0 ) $thread_item['permissions']['canReplyMsg']['cant_reply_to_chat'] = $settings['not_allowed_reply_text'];
                    }
                }
            }
        }

        return $thread_item;
    }

    public function on_user_register( $user_id, $userdata = null ){
        $roles = Better_Messages()->functions->get_user_roles( $user_id );

        if( count($roles) === 0 ) return false;

        global $wpdb;

        $clauses = [];

        foreach( $roles as $role ){
            $clauses[] = $wpdb->prepare("( `postmeta`.`meta_key` = 'bpbm-chat-auto-add' AND `postmeta`.`meta_value` LIKE %s )", '%"' . $role . '"%');
        }

        $chat_ids = $wpdb->get_col("SELECT 
        `posts`.`ID`
        FROM {$wpdb->posts} posts
        INNER JOIN {$wpdb->postmeta} postmeta 
        ON ( `posts`.`ID` = `postmeta`.`post_id` ) 
        WHERE 1=1  
        AND ( " . implode(' OR ', $clauses ) . " ) 
        AND `posts`.`post_type` = 'bpbm-chat' 
        GROUP BY `posts`.ID");

        if( count( $chat_ids ) > 0 ){
            foreach ( $chat_ids as $chat_id ) {
                if ( $this->role_denied( $this->get_chat_settings( $chat_id ), 'auto_add', $user_id ) ) {
                    continue;
                }

                $this->add_to_chat( $user_id, $chat_id, 'admin' );
            }
        }
    }

    public function guest_registered( $guest_id ){
        global $wpdb;

        $guest_id =  -1 * abs( $guest_id );

        $chat_ids = $wpdb->get_col("SELECT 
        `posts`.`ID`
        FROM {$wpdb->posts} posts
        INNER JOIN {$wpdb->postmeta} postmeta 
        ON ( `posts`.`ID` = `postmeta`.`post_id` ) 
        WHERE 1=1  
        AND `postmeta`.`meta_key` = 'bpbm-chat-auto-add'
        AND `postmeta`.`meta_value` LIKE '%bm-guest%'
        AND `posts`.`post_type` = 'bpbm-chat'   
        GROUP BY `posts`.ID");

        if( count( $chat_ids ) > 0 ){
            foreach ( $chat_ids as $chat_id ) {
                $this->add_to_chat( $guest_id, $chat_id, 'admin' );
            }
        }
    }

    public function on_user_role_change( $user_id, $role, $old_roles = [] ){
        $old_roles[] = $role;
        $this->sync_roles_update( array_unique( $old_roles ) );
    }

    public function on_chat_update( $post_ID, $post, $update ){
        $this->flush_guest_rooms_cache();

        $thread_id = $this->get_chat_thread_id( $post_ID );

        $name = html_entity_decode( get_the_title( $post_ID ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        global $wpdb;

        $wpdb->update(
            bm_get_table('threads'),
            array(
                'subject'   => $name,
            ),
            array(
                'id' => $thread_id,
            ),
            array( '%s' ), array( '%d' )
        );

        wp_cache_delete( Better_Messages()->functions->thread_type_key( $thread_id ), 'bm_messages' );
        wp_cache_delete( 'thread_' . $thread_id, 'bm_messages' );

        $this->room_changed( $post_ID, $thread_id );
    }

    public function on_chat_delete( $post_ID ){
        $post = get_post( $post_ID );
        if( $post->post_type === 'bpbm-chat' ){
            $this->flush_guest_rooms_cache();
            $thread_id = $this->get_chat_thread_id( $post_ID );
            $this->room_changed( $post_ID, $thread_id );

            if( $thread_id ){
                Better_Messages()->functions->erase_thread( $thread_id );
            }

            $this->flush_chat_thread_id_cache( $post_ID );
        }
    }

    public function on_message_sent( $message )
    {
        if( ! isset($message->thread_id) ) return false;

        $thread_id = $message->thread_id;
        $chat_id   = Better_Messages()->functions->get_thread_meta( $thread_id, 'chat_id' );

        if( ! $chat_id ) return false;
        global $wpdb;
        $wpdb->update(bm_get_table('recipients'), ['unread_count' => 0], ['thread_id' => $thread_id], ['%d'], ['%d']);
        Better_Messages()->hooks->clean_thread_cache( $thread_id );

        return true;
    }

    public function auto_join_enabled( $chat_id, $user_id ){
        $settings = Better_Messages()->chats->get_chat_settings( $chat_id );

        $auto_join = $settings['auto_join'] === '1';

        if( ! $auto_join && isset($settings['auto_add']) && count($settings['auto_add']) > 0 ){
            $user_roles = Better_Messages()->functions->get_user_roles($user_id);
            $common_roles = array_intersect($user_roles, $settings['auto_add']);
            if( count($common_roles) > 0 ){
                $auto_join = true;
            }
        }

        return $auto_join;
    }

    private function on_room_site( WP_REST_Request $request, callable $work ){
        $thread_id = (int) $request->get_param( 'thread_id' );
        $site      = $thread_id > 0 ? Better_Messages()->network->elsewhere( $thread_id ) : 0;

        $done = ! $site ? $work() : Better_Messages()->network->run( $site, function () use ( $request, $thread_id, $work ) {
            if( Better_Messages()->network->linked_id( $thread_id, 'chat_id' ) !== (int) $request->get_param( 'id' ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return $work();
        } );

        if( is_wp_error( $done ) ){
            return $done;
        }

        $return = Better_Messages()->api->get_threads( [ $done[0] ], false, false );
        $return['result'] = $done[1];

        if( $site ){
            $return['elsewhere'] = true;
        }

        return $return;
    }

    public function leave_chat( WP_REST_Request $request ){
        return $this->on_room_site( $request, function () use ( $request ) {
            return $this->leave_own_chat( $request );
        } );
    }

    private function leave_own_chat( WP_REST_Request $request ){
        $user_id = Better_Messages()->functions->get_current_user_id();
        $chat_id = intval($request->get_param('id'));

        if( $this->is_waiting( $chat_id ) ){
            return Better_Messages()->network->busy();
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );

        $auto_join = $this->auto_join_enabled( $chat_id, $user_id );

        if( $auto_join || $this->is_ephemeral_chat( $chat_id ) ){
            return new WP_Error(
                'rest_forbidden',
                _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                array( 'status' => rest_authorization_required_code() )
            );
        }

        $result = Better_Messages()->functions->remove_participant_from_thread( $thread_id, $user_id );

        Better_Messages()->hooks->clean_thread_cache( $thread_id );

        do_action( 'better_messages_after_chat_left', $thread_id, $chat_id );
        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed',   $thread_id );

        return array( $thread_id, $result );
    }

    public function join_chat( WP_REST_Request $request ){
        return $this->on_room_site( $request, function () use ( $request ) {
            return $this->join_own_chat( $request );
        } );
    }

    private function join_own_chat( WP_REST_Request $request ){
        $user_id = Better_Messages()->functions->get_current_user_id();
        $chat_id = intval($request->get_param('id'));

        if( $this->is_ephemeral_chat( $chat_id ) ){
            return new WP_Error(
                'rest_forbidden',
                _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                array( 'status' => rest_authorization_required_code() )
            );
        }

        if( $this->is_waiting( $chat_id ) ){
            return Better_Messages()->network->busy();
        }

        $is_joined = $this->add_to_chat( $user_id, $chat_id );

        return array( $this->get_chat_thread_id( $chat_id ), $is_joined );
    }

    private function is_waiting( $chat_id ): bool {
        return ! $this->get_chat_thread_id( $chat_id ) && Better_Messages()->network->waits_for( 'chat_id', $chat_id );
    }

    public function add_to_chat( $user_id, $chat_id, $context = '' ){
        if( $this->is_ephemeral_chat( $chat_id ) || $this->is_waiting( $chat_id ) ){
            return false;
        }

        if( ! $this->user_can_join( $user_id, $chat_id ) ){
            return false;
        }

        $thread_id = $this->get_chat_thread_id( $chat_id );

        $result = Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id, $context );

        do_action( 'better_messages_after_chat_join', $thread_id, $chat_id );
        do_action( 'better_messages_thread_updated', $thread_id );
        do_action( 'better_messages_info_changed',   $thread_id );

        return $result;
    }

    public function register_post_type(){
        $args = array(
            'public'               => false,
            'labels'               => [
                'name'          => _x( 'Chat Rooms', 'Chat Rooms', 'bp-better-messages' ),
                'singular_name' => _x( 'Chat Room', 'Chat Rooms', 'bp-better-messages' ),
                'add_new'       => _x( 'Create new Chat Room', 'Chat Rooms', 'bp-better-messages' ),
                'add_new_item'  => _x( 'Create new Chat Room', 'Chat Rooms', 'bp-better-messages' ),
                'edit_item'     => _x( 'Edit Chat Room', 'Chat Rooms', 'bp-better-messages' ),
                'new_item'      => _x( 'New Chat Room', 'Chat Rooms', 'bp-better-messages' ),
                'featured_image'        => _x( 'Chat Thumbnail', 'Chat Rooms', 'bp-better-messages' ),
                'set_featured_image'    => _x( 'Set chat thumbnail', 'Chat Rooms', 'bp-better-messages' ),
                'remove_featured_image' => _x( 'Remove chat thumbnail', 'Chat Rooms', 'bp-better-messages' ),
                'use_featured_image'    => _x( 'Use as chat thumbnail', 'Chat Rooms', 'bp-better-messages' ),
            ],
            'publicly_queryable'   => false,
            'show_ui'              => true,
            'show_in_menu'         => false,
            'show_in_rest'         => true,
            'menu_position'        => 1,
            'query_var'            => false,
            'capability_type'      => 'page',
            'has_archive'          => false,
            'hierarchical'         => false,
            'show_in_admin_bar'    => false,
            'show_in_nav_menus'    => false,
            'supports'             => array( 'title', 'thumbnail' )

        );

        register_post_type( 'bpbm-chat', $args );
    }

    public function chat_participants( $post ){
        echo '<div class="bm-chat-participants" data-chat-id="' . intval( $post->ID ) . '">' . __( 'Loading', 'bp-better-messages' ) . '</div>';
    }

    public function get_chat_settings( $chat_id, $raw = false ){
        $defaults = array(
            'only_joined_can_read'            => '0',
            'enable_chat_email_notifications' => '0',
            'can_join'                        => [],
            'can_reply'                       => [],
            'auto_add'                        => [],
            'template'                        => 'default',
            'modernLayout'                    => 'default',
            'auto_join'                       => '0',
            'auto_exclude'                    => '0',
            'auto_remove_inactive'            => '0',
            'auto_remove_inactive_days'       => '30',
            'auto_remove_inactive_mode'       => 'site',
            'auto_remove_inactive_roles'      => array(),
            'auto_cleanup'                    => '0',
            'auto_cleanup_frequency'          => 'daily',
            'auto_cleanup_day'                => '1',
            'auto_cleanup_time'               => '03:00',
            'auto_cleanup_limit'              => '1000',
            'enable_system_messages'          => '0',
            'system_messages_disabled_types'  => array(),
            'enable_notifications'            => '0',
            'notification_level'              => '',
            'mention_all'                     => 'default',
            'call_alerts'                     => 'default',
            'allow_guests'                    => '0',
            'show_to_guests'                  => '0',
            'show_when_closed'                => '0',
            'hide_participants'               => '0',
            'hide_participants_count'         => '0',
            'show_online_users'              => '0',
            'open_online_users'              => '0',
            'moderators_can_invite'           => '0',
            'ephemeral_participants'          => '0',
            'presence_leave_delay'            => '',
            'group_video_calls'               => '1',
            'group_audio_calls'               => '1',
            'transcript_download'             => '1',
            'access_mode'                     => '',
            'access_write'                    => 'all',
            'access_auto_add'                 => '0',
            'roles_mode'                      => 'allow',
            'auto_remove_inactive_roles_mode' => 'allow',
            'room_type'                       => 'chat',
            'drop_in_readers'                 => 'watch',
            'drop_in_hours'                   => array(),
            'drop_in_closing'                 => 'end',
            'enable_files'                    => '0',
            'hide_from_thread_list'           => '1',
            'notify_while_hidden'             => '0',
            'must_join_message'               => _x('You need to join this chat room to send messages', 'Chat rooms settings page', 'bp-better-messages'),
            'join_button_text'                => _x('Join chat room', 'Chat rooms settings page', 'bp-better-messages'),
            'not_allowed_text'                => _x('You are not allowed to join this chat room', 'Chat rooms settings page', 'bp-better-messages'),
            'not_allowed_reply_text'          => _x('You are not allowed to reply in this chat room', 'Chat rooms settings page', 'bp-better-messages'),
            'must_login_text'                 => _x('You need to login to website to send messages', 'Chat rooms settings page', 'bp-better-messages'),
            'login_button_text'               => _x('Login', 'Chat rooms settings page', 'bp-better-messages'),
            'guest_button_text'               => _x('Chat as Guest', 'Chat rooms settings page', 'bp-better-messages'),
            'closed_message'                  => _x('This chat room is currently closed', 'Chat rooms settings page', 'bp-better-messages'),
            'description'                     => '',
            'room_page'                       => ''
        );

        $args = get_post_meta( $chat_id, 'bpbm-chat-settings', true );

        if( empty($args) || ! is_array($args) ){
            $args = array();
        }

        $result = wp_parse_args( $args, $defaults );

        if( isset($result['allow_guests_chat']) && $result['allow_guests_chat'] === '1' ){
            $result['can_join'][] = 'bm-guest';
            $result['can_reply'][] = 'bm-guest';
        }

        $this->normalize_notification_settings( $result );

        if ( ! in_array( $result['access_mode'], self::ACCESS_MODES, true ) ) {
            $result['access_mode'] = '';
        }

        $result['access'] = $this->access_of( $result );
        $result['deny']   = array( 'join' => array(), 'reply' => array(), 'auto_add' => array() );

        if ( ! $raw ) {
            $this->resolve_access( $result );
        }

        return $result;
    }

    const ACCESS_MODES = array( 'members', 'everyone', 'roles', 'invite' );

    public function access_of( array $settings ) {
        if ( isset( $settings['access_mode'] ) && in_array( $settings['access_mode'], self::ACCESS_MODES, true ) ) {
            if ( $settings['access_mode'] === 'invite' && isset( $settings['ephemeral_participants'] ) && $settings['ephemeral_participants'] === '1' ) {
                return 'roles';
            }

            return $settings['access_mode'];
        }

        return empty( $settings['can_join'] ) && empty( $settings['can_reply'] ) ? 'invite' : 'roles';
    }

    private function resolve_access( array &$settings ) {
        if ( $settings['access'] === 'roles' && $settings['roles_mode'] === 'restrict' ) {
            $every = $this->listed_roles( $settings['allow_guests'] === '1' );

            $settings['deny'] = array(
                'join'     => array_values( array_intersect( $every, (array) $settings['can_join'] ) ),
                'reply'    => array_values( array_intersect( $every, (array) $settings['can_reply'] ) ),
                'auto_add' => array_values( array_intersect( $every, array_merge( (array) $settings['auto_add'], (array) $settings['can_join'] ) ) ),
            );

            $settings['can_join']  = array_values( array_diff( $every, (array) $settings['can_join'] ) );
            $settings['can_reply'] = array_values( array_diff( $every, (array) $settings['can_reply'] ) );
            $settings['auto_add']  = $settings['ephemeral_participants'] === '1'
                ? array()
                : array_values( array_diff( array_intersect( $every, $settings['can_join'] ), (array) $settings['auto_add'], array( 'bm-guest' ) ) );

            return;
        }

        if ( $settings['access_mode'] === '' || $settings['access'] === 'roles' ) {
            return;
        }

        if ( $settings['access'] === 'invite' ) {
            $settings['can_join']     = array();
            $settings['can_reply']    = array();
            $settings['auto_add']     = array();
            $settings['allow_guests'] = '0';
            $settings['auto_exclude'] = '0';
            return;
        }

        $roles  = array_keys( wp_roles()->roles );
        $guests = $settings['access'] === 'everyone' && Better_Messages()->guests->guest_access_enabled();

        if ( $guests ) {
            $roles[] = 'bm-guest';
        }

        $settings['can_join']     = $roles;
        $settings['can_reply']    = $settings['access_write'] === 'moderators' ? array() : $roles;
        $settings['auto_add']     = $settings['access_auto_add'] === '1' ? array_values( array_diff( $roles, array( 'bm-guest' ) ) ) : array();
        $settings['allow_guests'] = $guests ? '1' : '0';
        $settings['auto_exclude'] = '0';
    }

    private function listed_roles( $with_guests = true ) {
        $roles = array_values( array_diff( array_keys( wp_roles()->roles ), array( 'administrator' ) ) );

        if ( $with_guests ) {
            $roles[] = 'bm-guest';
        }

        return $roles;
    }

    private function role_denied( array $settings, $what, $user_id ) {
        if ( empty( $settings['deny'][ $what ] ) ) {
            return false;
        }

        return count( array_intersect( (array) Better_Messages()->functions->get_user_roles( $user_id ), $settings['deny'][ $what ] ) ) > 0;
    }

    public function deny_users_sql( array $roles, $column ) {
        $roles = array_values( array_diff( $roles, array( 'bm-guest' ) ) );

        if ( empty( $roles ) ) {
            return '';
        }

        $list = "'" . implode( "','", array_map( 'esc_sql', array_map( 'sanitize_key', $roles ) ) ) . "'";

        return " AND {$column} NOT IN ( SELECT `denied`.`user_id` FROM `" . bm_get_table( 'roles' ) . "` `denied` WHERE `denied`.`role` IN ({$list}) )";
    }

    private function sanitize_access_settings( array &$settings, array $stored ) {
        foreach ( array( 'access_mode', 'access_write', 'access_auto_add', 'roles_mode', 'auto_remove_inactive_roles_mode' ) as $field ) {
            if ( ! array_key_exists( $field, $settings ) ) {
                $settings[ $field ] = $stored[ $field ];
            }
        }

        if ( ! in_array( $settings['access_mode'], self::ACCESS_MODES, true ) ) {
            $settings['access_mode'] = '';
        }

        if ( $settings['access_mode'] === 'invite' && isset( $settings['ephemeral_participants'] ) && $settings['ephemeral_participants'] === '1' ) {
            $settings['access_mode'] = 'roles';
        }

        $settings['access_write']    = $settings['access_write'] === 'moderators' ? 'moderators' : 'all';
        $settings['access_auto_add'] = $settings['access_auto_add'] === '1' ? '1' : '0';
        $settings['roles_mode']      = $settings['roles_mode'] === 'restrict' ? 'restrict' : 'allow';
        $settings['auto_remove_inactive_roles_mode'] = $settings['auto_remove_inactive_roles_mode'] === 'restrict' ? 'restrict' : 'allow';

        unset( $settings['access'], $settings['deny'] );
    }

    public function normalize_notification_settings( array &$settings ) {
        if ( ! isset( $settings['notification_level'] ) || ! in_array( $settings['notification_level'], array( 'all', 'mentions', 'none' ), true ) ) {
            $settings['notification_level'] = ( isset( $settings['enable_notifications'] ) && $settings['enable_notifications'] === '1' ) ? 'all' : 'mentions';
        }

        $settings['enable_notifications'] = $settings['notification_level'] === 'all' ? '1' : '0';

        if ( ! isset( $settings['mention_all'] ) || ! in_array( $settings['mention_all'], array( 'default', 'nobody', 'moderators', 'everyone' ), true ) ) {
            $settings['mention_all'] = 'default';
        }

        if ( ! isset( $settings['call_alerts'] ) || ! in_array( $settings['call_alerts'], array( 'default', 'on', 'off' ), true ) ) {
            $settings['call_alerts'] = 'default';
        }
    }

    private function sync_notification_meta( $thread_id, array $settings, $previous_level = '' ) {
        if ( ! $thread_id ) {
            return;
        }

        Better_Messages()->functions->update_thread_meta( $thread_id, 'notification_level', $settings['notification_level'] );

        foreach ( array( 'mention_all', 'call_alerts' ) as $key ) {
            if ( $settings[ $key ] === 'default' ) {
                Better_Messages()->functions->delete_thread_meta( $thread_id, $key );
            } else {
                Better_Messages()->functions->update_thread_meta( $thread_id, $key, $settings[ $key ] );
            }
        }

        $rank = array( 'none' => 0, 'mentions' => 1, 'all' => 2 );

        if ( $previous_level !== '' && isset( $rank[ $previous_level ] ) && $rank[ $settings['notification_level'] ] > $rank[ $previous_level ] ) {
            global $wpdb;

            $wpdb->query( $wpdb->prepare(
                "UPDATE `" . bm_get_table( 'recipients' ) . "` SET `last_email` = %s WHERE `thread_id` = %d AND `is_muted` = 0",
                gmdate( 'Y-m-d H:i:s' ), $thread_id
            ) );
        }

        Better_Messages()->notification_levels->forget_thread( $thread_id );
    }

    private function sync_hidden_room( $thread_id, array $settings ) {
        $functions = Better_Messages()->functions;
        $key       = Better_Messages_Notification_Levels::NOTIFY_HIDDEN;

        $was_hidden   = $functions->get_thread_meta( $thread_id, 'exclude_from_threads_list' ) === '1';
        $was_notified = $functions->get_thread_meta( $thread_id, $key ) === '1';

        $hidden   = $settings['hide_from_thread_list'] === '1';
        $notifies = $hidden && $settings['notify_while_hidden'] === '1' && $settings['ephemeral_participants'] !== '1';

        if ( $hidden ) {
            $functions->update_thread_meta( $thread_id, 'exclude_from_threads_list', '1' );
        } else {
            $functions->delete_thread_meta( $thread_id, 'exclude_from_threads_list' );
        }

        if ( $notifies ) {
            $functions->update_thread_meta( $thread_id, $key, '1' );
        } else if ( $was_notified ) {
            $functions->delete_thread_meta( $thread_id, $key );
        }

        if ( $thread_id && $hidden && $was_hidden && $notifies !== $was_notified ) {
            global $wpdb;

            $wpdb->query( $wpdb->prepare(
                "UPDATE `" . bm_get_table( 'recipients' ) . "` SET `unread_count` = 0 WHERE `thread_id` = %d AND `unread_count` != 0",
                $thread_id
            ) );

            Better_Messages()->hooks->clean_thread_cache( $thread_id );
        }

        return ! $hidden || $notifies;
    }

    public function save_post( $post_id, $post ){
        if( ! isset($_POST['bpbm_save_chat_nonce']) ){
            return $post->ID;
        }

        if ( ! wp_verify_nonce($_POST['bpbm_save_chat_nonce'], 'bpbm-save-chat-settings-' . $post->ID ) ) {
            return $post->ID;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return $post->ID;
        }

        $thread_id = $this->get_chat_thread_id( $post->ID );

        if( isset( $_POST['bpbm'] ) && is_array($_POST['bpbm']) ){
            $settings = (array) $_POST['bpbm'];

            if ( ! isset( $settings['ephemeral_participants'] ) ) {
                $stored = $this->get_chat_settings( $post->ID, true );
                $settings['ephemeral_participants'] = $stored['ephemeral_participants'];
            }

            if ( ! isset( $settings['show_when_closed'] ) ) {
                $stored = $this->get_chat_settings( $post->ID, true );
                $settings['show_when_closed'] = $stored['show_when_closed'];
            }

            if ( ! isset( $settings['notify_while_hidden'] ) ) {
                $stored = $this->get_chat_settings( $post->ID, true );
                $settings['notify_while_hidden'] = $stored['notify_while_hidden'];
            }

            $settings['notify_while_hidden'] = $settings['notify_while_hidden'] === '1' ? '1' : '0';

            if ( ! isset( $settings['room_page'] ) ) {
                $stored = $this->get_chat_settings( $post->ID, true );
                $settings['room_page'] = $stored['room_page'];
            } else {
                $settings['room_page'] = $this->sanitize_room_page( wp_unslash( $settings['room_page'] ) );
            }

            if ( ! isset( $settings['description'] ) ) {
                $stored = $this->get_chat_settings( $post->ID, true );
                $settings['description'] = $stored['description'];
            } else {
                $settings['description'] = $this->sanitize_description( wp_unslash( $settings['description'] ) );
            }

            if ( ! isset( $settings['only_joined_can_read'] ) ) {
                $settings['only_joined_can_read'] = '0';
            }

            if ( ! isset( $settings['auto_join'] ) ) {
                $settings['auto_join'] = '0';
            }

            if ( ! isset( $settings['auto_exclude'] ) ) {
                $settings['auto_exclude'] = '0';
                Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_exclude_hash' );
            }

            if ( ! isset( $settings['auto_remove_inactive'] ) ) {
                $settings['auto_remove_inactive'] = '0';
            }

            $this->sanitize_auto_remove_inactive_settings( $settings );

            if ( ! isset( $settings['hide_participants'] ) ) {
                $settings['hide_participants'] = '0';
            }

            if ( ! isset( $settings['hide_participants_count'] ) ) {
                $settings['hide_participants_count'] = '0';
            }

            if ( ! isset( $settings['enable_chat_email_notifications'] ) ) {
                $settings['enable_chat_email_notifications'] = '0';
            }

            if ( ! isset( $settings['enable_files'] ) ) {
                $settings['enable_files'] = '0';
            }

            if ( ! isset( $settings['hide_from_thread_list'] ) ) {
                $settings['hide_from_thread_list'] = '0';
            }

            if ( ! isset( $settings['enable_notifications'] ) ) {
                $settings['enable_notifications'] = '0';
            }

            $stored_settings = $this->get_chat_settings( $post->ID, true );
            $previous_level  = $stored_settings['notification_level'];

            foreach ( array( 'notification_level', 'mention_all', 'call_alerts', 'transcript_download' ) as $notification_key ) {
                if ( ! isset( $settings[ $notification_key ] ) ) {
                    $settings[ $notification_key ] = $stored_settings[ $notification_key ];
                }
            }

            $settings['transcript_download'] = $settings['transcript_download'] === '0' ? '0' : '1';

            $this->normalize_notification_settings( $settings );

            if ( ! isset( $settings['allow_guests'] ) ) {
                $settings['allow_guests'] = '0';
            }

            if ( ! isset( $settings['show_to_guests'] ) ) {
                $settings['show_to_guests'] = '0';
            }

            if ( ! isset( $settings['show_online_users'] ) ) {
                $settings['show_online_users'] = '0';
            }

            if ( ! isset( $settings['open_online_users'] ) ) {
                $settings['open_online_users'] = '0';
            }

            if ( ! isset( $settings['must_join_message'] ) || empty( $settings['must_join_message'] )  ) {
                $settings['must_join_message'] = _x('You need to join this chat room to send messages', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['must_join_message'] = wp_kses( $settings['must_join_message'], 'user_description' );
            }

            if ( ! isset( $settings['join_button_text'] ) || empty( $settings['join_button_text'] )  ) {
                $settings['join_button_text'] = _x('Join chat room', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['join_button_text'] = sanitize_text_field( $settings['join_button_text'] );
            }

            if ( ! isset( $settings['login_button_text'] ) || empty( $settings['login_button_text'] )  ) {
                $settings['login_button_text'] = _x('Login', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['login_button_text'] = sanitize_text_field( $settings['login_button_text'] );
            }

            if ( ! isset( $settings['guest_button_text'] ) || empty( $settings['guest_button_text'] )  ) {
                $settings['guest_button_text'] = _x('Chat as Guest', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['guest_button_text'] = sanitize_text_field( $settings['guest_button_text'] );
            }

            if ( ! isset( $settings['must_login_text'] ) || empty( $settings['must_login_text'] )  ) {
                $settings['must_login_text'] =  _x('You need to login to website to send messages', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['must_login_text'] = wp_kses( $settings['must_login_text'], 'user_description' );
            }

            if ( ! isset( $settings['not_allowed_text'] ) || empty( $settings['not_allowed_text'] )  ) {
                $settings['not_allowed_text'] = _x('You are not allowed to join this chat room', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['not_allowed_text'] = wp_kses( $settings['not_allowed_text'], 'user_description' );
            }

            if ( ! isset( $settings['not_allowed_reply_text'] ) || empty( $settings['not_allowed_reply_text'] )  ) {
                $settings['not_allowed_reply_text'] = _x('You are not allowed to reply in this chat room', 'Chat rooms settings page', 'bp-better-messages');
            } else {
                $settings['not_allowed_reply_text'] = wp_kses( $settings['not_allowed_reply_text'], 'user_description' );
            }

            $this->sanitize_drop_in_settings( $settings, $this->get_chat_settings( $post->ID, true ) );
            $this->mark_drop_in_hours( $post->ID, $settings );

            update_post_meta( $post->ID, 'bpbm-chat-settings', $settings );

            $notifications_enabled = $this->sync_hidden_room( $thread_id, $settings );

            if( $settings['enable_notifications'] === '1' ) {
                Better_Messages()->functions->update_thread_meta($thread_id, 'enable_notifications', '1');
            } else {
                Better_Messages()->functions->delete_thread_meta($thread_id, 'enable_notifications');
                $notifications_enabled = false;
            }

            if( ! $notifications_enabled ){
                Better_Messages()->functions->update_thread_meta($thread_id, 'email_disabled', '1');
            } else {
                Better_Messages()->functions->delete_thread_meta( $thread_id, 'email_disabled' );
            }

            $this->sync_notification_meta( $thread_id, $settings, $previous_level );

            if( isset( $settings['can_join'] ) ) {
                update_post_meta( $post->ID, 'bpbm-chat-can-join', $settings['can_join'] );
            } else {
                delete_post_meta( $post->ID, 'bpbm-chat-can-join' );
                Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_exclude_hash' );
            }

            if( isset( $settings['auto_add'] ) ) {
                update_post_meta( $post->ID, 'bpbm-chat-auto-add', $settings['auto_add'] );
            } else {
                delete_post_meta( $post->ID, 'bpbm-chat-auto-add' );
                Better_Messages()->functions->delete_thread_meta( $thread_id, 'auto_add_hash' );
            }

            $this->sync_auto_add_users( $post->ID );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_info_changed',   $thread_id );
        }

    }

    public function bpbm_chat_settings( $post ){
        $this->render_chat_settings( $post );
    }

    public function render_chat_settings( $post ){
        if ( $post->post_type !== 'bpbm-chat' ) {
            return;
        }

        $roles = get_editable_roles();
        if(isset($roles['administrator'])) unset( $roles['administrator'] );

        $roles['bm-guest'] = [
            'name' => _x('Guests', 'Settings page', 'bp-better-messages' )
        ];

        wp_nonce_field( 'bpbm-save-chat-settings-' . $post->ID, 'bpbm_save_chat_nonce' );

        $settings = $this->get_chat_settings( $post->ID, true );
        $thread_id = $this->get_chat_thread_id( $post->ID );
        $inbox_url = $thread_id ? Better_Messages()->functions->get_user_messages_url( get_current_user_id(), $thread_id ) : '';
        $is_websocket = Better_Messages()->settings['mechanism'] === 'websocket' ? '1' : '0'; ?>
        <div class="bm-chat-settings" data-chat-id="<?php echo esc_attr($post->ID); ?>" data-thread-id="<?php echo esc_attr($thread_id ? $thread_id : ''); ?>" data-inbox-url="<?php echo esc_attr($inbox_url); ?>" data-settings="<?php echo Better_Messages()->functions->json_attribute( $settings, true ); ?>" data-roles="<?php echo Better_Messages()->functions->json_attribute( $roles, true ); ?>" data-is-websocket="<?php echo esc_attr($is_websocket); ?>">
            <p style="text-align: center"><?php _ex( 'Loading',  'WP Admin', 'bp-better-messages' ); ?></p>
        </div>
    <?php
    }

    public function layout( $args ){
        $chat_id = $args['id'];
        $disable_init = isset($args['disable_auto_init']);
        $full_screen = isset($args['full_screen']) ? $args['full_screen'] : '0';

        if (defined('WP_DEBUG') && true === WP_DEBUG) {
        } else {
            error_reporting(0);
        }

        $thread_id     = $this->get_chat_thread_id( $chat_id );

        if( ! $thread_id ) return false;

        $chat_settings = $this->get_chat_settings( $chat_id );

        if( ! is_user_logged_in() ){
            $allow_guests = $chat_settings['allow_guests'] === '1';
            if( ! $allow_guests ) {
                return Better_Messages()->functions->render_login_form();
            } else {
                Better_Messages()->enqueue_js();
                Better_Messages()->enqueue_css();
            }
        }

        $this->sync_auto_add_users( $chat_id );

        global $bpbm_errors;
        $bpbm_errors = [];

        do_action('bp_better_messages_before_chat', $chat_id, $thread_id );

        ob_start();

        if( ! Better_Messages()->functions->is_ajax() && count( $bpbm_errors ) > 0 ) {
            echo '<p class="bm-chat-notice">' . implode('</p><p class="bm-chat-notice">', $bpbm_errors) . '</p>';
        }

        $initialHeight = Better_Messages()->functions->initial_container_height();
        $class = 'bm-chat-wrap';
        if( $disable_init ) $class .= ' bm-disable-auto-init';

        $viewer_id = Better_Messages()->functions->get_current_user_id();

        $placeholder_can_reply = $this->is_ephemeral_chat( $chat_id )
            ? ( $viewer_id !== 0 && $this->user_can_read( $viewer_id, $chat_id ) && $this->user_can_reply( $viewer_id, $chat_id ) )
            : Better_Messages()->functions->is_thread_participant( $viewer_id, $thread_id );

        $placeholder_avatar = has_post_thumbnail( $chat_id ) || count( Better_Messages()->functions->get_recipients( $thread_id ) ) > 0;

        echo '<div class="' . $class . '" style="height: ' . esc_attr( $initialHeight ) . '" data-thread-id="' .  esc_attr($thread_id) . '" data-chat-id="'  . esc_attr($chat_id) . '" data-full-screen="' . esc_attr($full_screen) . '">' . Better_Messages()->functions->container_placeholder( false, 'chat-room', $placeholder_can_reply, $placeholder_avatar ) . '</div>';

        $content = ob_get_clean();
        $content = str_replace( 'loading="lazy"', '', $content );

        do_action('bp_better_messages_after_chat', $chat_id, $thread_id);

        return $content;
    }

    public function rooms_list( $atts = array() ) {
        $options = $this->rooms_list_options( is_array( $atts ) ? $atts : array() );

        Better_Messages()->enqueue_js();
        Better_Messages()->enqueue_css();

        $skeleton = '';

        for ( $i = 0, $rows = min( $options['perPage'], 6 ); $i < $rows; $i++ ) {
            $skeleton .= '<div class="bm-rooms-list__skeleton-row"><span class="bm-rooms-list__skeleton-picture"></span><span class="bm-rooms-list__skeleton-lines"><span></span><span></span></span></div>';
        }

        $rows = $this->rooms_list_rows( $options );

        return '<div class="bm-wrap bm-rooms-list bm-rooms-list--' . esc_attr( $options['layout'] ) . '"'
            . ' style="--bm-rooms-list-columns: ' . (int) $options['columns'] . '"'
            . ' data-options="' . Better_Messages()->functions->json_attribute( $options ) . '"'
            . ( $rows !== '' ? ' data-rooms="' . esc_attr( $rows ) . '"' : '' ) . '>'
            . ( $options['search'] ? '<div class="bm-rooms-list__search-placeholder"></div>' : '' )
            . '<div class="bm-rooms-list__placeholder" aria-busy="true">' . $skeleton . '</div>'
            . '</div>';
    }

    private function rooms_list_rows( array $options ) {
        if ( is_admin() || is_feed() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return '';
        }

        if ( ! apply_filters( 'better_messages_chat_rooms_list_in_page', true, $options ) ) {
            return '';
        }

        $viewer = (int) Better_Messages()->functions->get_current_user_id();

        static $drawn = array();
        $key = $viewer . '|' . md5( wp_json_encode( $options ) );
        if ( isset( $drawn[ $key ] ) ) return $drawn[ $key ];

        $answer = $this->list_chat_rooms( $viewer, array(
            'ids'                => $options['ids'],
            'all'                => empty( $options['ids'] ),
            'search'             => '',
            'page'               => 1,
            'per_page'           => $options['perPage'],
            'orderby'            => $options['orderby'],
            'order'              => $options['order'],
        ) );

        $json = wp_json_encode( array(
            'viewer' => $viewer,
            'at'     => time(),
            'answer' => $answer,
        ), JSON_HEX_AMP );

        $drawn[ $key ] = is_string( $json ) && strlen( $json ) <= 262144 ? $json : '';

        return $drawn[ $key ];
    }

    public function rooms_list_options( array $atts ) {
        $text = function ( $key, $default ) use ( $atts ) {
            return isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? strtolower( trim( (string) $atts[ $key ] ) ) : $default;
        };

        $one_of = function ( $key, array $allowed, $default ) use ( $text ) {
            $value = $text( $key, $default );

            return in_array( $value, $allowed, true ) ? $value : $default;
        };

        $list = function ( $key ) use ( $atts ) {
            if ( ! isset( $atts[ $key ] ) ) {
                return null;
            }

            $value = is_array( $atts[ $key ] ) ? $atts[ $key ] : explode( ',', (string) $atts[ $key ] );

            return array_values( array_filter( array_map( function ( $item ) {
                return is_scalar( $item ) ? strtolower( trim( (string) $item ) ) : '';
            }, $value ), 'strlen' ) );
        };

        $ids = array();

        foreach ( (array) $list( 'ids' ) as $id ) {
            if ( ctype_digit( $id ) && (int) $id > 0 && ! in_array( (int) $id, $ids, true ) ) {
                $ids[] = (int) $id;
            }
        }

        $parts = array( 'image', 'description', 'members', 'online', 'activity' );
        $show  = $list( 'show' );
        $show  = $show === null ? $parts : array_values( array_intersect( $parts, $show ) );

        $per_page = (int) $text( 'per_page', '20' );
        $columns  = (int) $text( 'columns', '3' );

        $options = array(
            'ids'     => array_slice( $ids, 0, 100 ),
            'orderby' => $one_of( 'orderby', array( '', 'title', 'members', 'activity' ), '' ),
            'order'   => $one_of( 'order', array( 'asc', 'desc' ), '' ),
            'perPage' => $per_page >= 1 && $per_page <= 100 ? $per_page : 20,
            'search'  => in_array( $text( 'search', '0' ), array( '1', 'true', 'yes', 'on' ), true ),
            'layout'  => $one_of( 'layout', array( 'list', 'grid' ), 'list' ),
            'columns' => $columns >= 1 && $columns <= 6 ? $columns : 3,
            'show'    => $show,
            'open'    => $one_of( 'open', array( 'auto', 'here', 'page' ), 'auto' ),
        );

        return apply_filters( 'better_messages_chat_rooms_list_options', $options, $atts );
    }

    public function user_can_join( $user_id, $chat_id, $ignore_closed = false ){
        if( user_can( $user_id, 'manage_options') ) return true;
        if( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) return true;
        if( $this->is_guest_kept_out( $user_id, $chat_id ) ) return false;

        $post = get_post( $chat_id );
        if ( ! $ignore_closed && $post && $post->post_status === 'draft' ) return false;

        $settings = $this->get_chat_settings( $chat_id );
        $thread_id = $this->get_chat_thread_id( $chat_id );

        $has_access = false;

        $user_roles = Better_Messages()->functions->get_user_roles($user_id);

        foreach ($user_roles as $role) {
            if (in_array($role, $settings['can_join'])) {
                $has_access = true;
            }
        }

        if ( $this->role_denied( $settings, 'join', $user_id ) ) {
            $has_access = false;
        }

        if ( ! $has_access && ( $this->open_to_member( $settings, $user_id ) || $this->came_as_guest( $settings, 'join', $user_id, $chat_id ) ) ) {
            $has_access = true;
        }

        return apply_filters( 'better_messages_chat_user_can_join', $has_access, $user_id, $chat_id, $thread_id );
    }

    const GUEST_ROOMS_META = 'bm_rooms_as_guest';

    private function guest_rooms_key(){
        global $wpdb;

        return $wpdb->get_blog_prefix() . self::GUEST_ROOMS_META;
    }

    private function came_as_guest( array $settings, $what, $user_id, $chat_id ){
        if ( (int) $user_id <= 0 || ! $this->guests_may( $settings, $what ) ) return false;

        $rooms = get_user_meta( (int) $user_id, $this->guest_rooms_key(), true );

        return is_array( $rooms ) && in_array( (int) $chat_id, $rooms, true );
    }

    private function guests_may( array $settings, $what ){
        return $settings['allow_guests'] === '1'
            && in_array( 'bm-guest', (array) $settings[ 'can_' . $what ], true )
            && ! in_array( 'bm-guest', (array) ( $settings['deny'][ $what ] ?? array() ), true );
    }

    public function keep_guest_seat( $guest_id, $user_id, $chat_id ){
        $settings = $this->get_chat_settings( $chat_id );
        $roles    = Better_Messages()->functions->get_user_roles( $user_id );
        $lacks    = false;

        foreach ( array( 'join', 'reply' ) as $what ) {
            $may = ( array_intersect( $roles, (array) $settings[ 'can_' . $what ] ) && ! $this->role_denied( $settings, $what, $user_id ) )
                || ( $this->open_to_member( $settings, $user_id ) && ( $what === 'join' || $settings['access_write'] !== 'moderators' ) );

            $lacks = $lacks || ( ! $may && $this->guests_may( $settings, $what ) );
        }

        if ( $lacks && ! $this->is_user_banned_in_thread( (int) $this->get_chat_thread_id( $chat_id ), $guest_id ) ) {
            $rooms = get_user_meta( (int) $user_id, $this->guest_rooms_key(), true );
            $rooms = is_array( $rooms ) ? $rooms : array();

            update_user_meta( (int) $user_id, $this->guest_rooms_key(), array_values( array_unique( array_merge( $rooms, array( (int) $chat_id ) ) ) ) );
        }

        return $this->user_can_join( $user_id, $chat_id, true );
    }

    public function keep_guest_seat_in( $guest_id, $user_id, $thread_id ){
        return (bool) Better_Messages()->network->of_thread( $thread_id, function () use ( $guest_id, $user_id, $thread_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            return $chat_id <= 0 || $this->keep_guest_seat( $guest_id, $user_id, $chat_id );
        } );
    }

    public function guest_presence_rooms( $guest_id ){
        $rooms = array();

        if ( ! Better_Messages()->realtime ) return $rooms;

        foreach ( get_posts( array( 'post_type' => 'bpbm-chat', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 500, 'fields' => 'ids', 'no_found_rows' => true, 'suppress_filters' => true ) ) as $chat_id ) {
            if ( $this->is_ephemeral_chat( $chat_id ) && $this->user_can_read( $guest_id, $chat_id ) ) {
                $rooms[ (int) $chat_id ] = (int) $this->get_chat_thread_id( $chat_id );
            }
        }

        return array_filter( $rooms );
    }

    private function open_to_member( array $settings, $user_id ){
        return (int) $user_id > 0 && $settings['access_mode'] !== '' && in_array( $settings['access'], array( 'members', 'everyone' ), true );
    }

    public function is_guest_kept_out( $user_id, $chat_id ){
        if( $user_id > 0 || Better_Messages()->functions->is_ai_bot_user( $user_id ) ) return false;

        $settings = $this->get_chat_settings( $chat_id );

        return $settings['allow_guests'] !== '1';
    }

    public function is_shown_to_guest( $user_id, $chat_id ){
        if( ! $this->is_guest_kept_out( $user_id, $chat_id ) ) return false;

        $settings = $this->get_chat_settings( $chat_id );

        return isset( $settings['show_to_guests'] ) && $settings['show_to_guests'] === '1';
    }

    public function is_listed_while_closed( $chat_id ){
        $settings = $this->get_chat_settings( $chat_id );

        return isset( $settings['show_when_closed'] ) && $settings['show_when_closed'] === '1';
    }

    public function flush_guest_rooms_cache(){
        delete_transient( 'bm_guest_has_chat_rooms' );
    }

    public function flush_guest_rooms_cache_on_meta( $meta_id, $object_id, $meta_key ){
        if( $meta_key === 'bpbm-chat-settings' ) {
            $this->flush_guest_rooms_cache();
        }
    }

    private $changed_rooms = null;

    public function room_meta_changed( $meta_id, $object_id, $meta_key ){
        if ( ( $meta_key === 'bpbm-chat-settings' || $meta_key === '_thumbnail_id' ) && get_post_type( $object_id ) === 'bpbm-chat' ) {
            $this->room_changed( (int) $object_id );
        }
    }

    public function room_changed( $chat_id, $thread_id = 0 ){
        if ( ! Better_Messages()->realtime || ! Better_Messages()->websocket || ! method_exists( Better_Messages()->websocket, 'rooms_changed' ) ) return;

        if ( $this->changed_rooms === null ) {
            $this->changed_rooms = array( 'chats' => array(), 'threads' => array() );
            add_action( 'shutdown', array( $this, 'send_changed_rooms' ) );
        }

        if ( (int) $thread_id > 0 ) $this->changed_rooms['threads'][ (int) $thread_id ] = (int) $thread_id;
        else if ( (int) $chat_id > 0 ) $this->changed_rooms['chats'][ (int) $chat_id ] = (int) $chat_id;
    }

    public function send_changed_rooms(){
        $changed = $this->changed_rooms;
        $this->changed_rooms = null;

        if ( ! is_array( $changed ) ) return;

        $thread_ids = array_values( $changed['threads'] );

        if ( ! empty( $changed['chats'] ) ) {
            foreach ( Better_Messages()->network->find_threads( 'chat_id', $changed['chats'] ) as $thread_id ) $thread_ids[] = $thread_id;
        }

        if ( ! empty( $thread_ids ) ) Better_Messages()->websocket->rooms_changed( $thread_ids );
    }

    public function sync_auto_add_users_on_open( $chat_id ){
        if( get_post_status( $chat_id ) !== 'publish' ) return false;

        $settings = $this->get_chat_settings( $chat_id );

        if( count( $settings['auto_add'] ) === 0 && $settings['auto_exclude'] !== '1' ) return false;

        $throttle_key = 'bm_chat_auto_add_' . (int) $chat_id;

        if( get_transient( $throttle_key ) ) return false;

        set_transient( $throttle_key, 1, 5 * MINUTE_IN_SECONDS );

        return $this->sync_auto_add_users( $chat_id );
    }

    public function visitor_may_hear( $thread_id ){
        $thread_id = (int) $thread_id;

        return Better_Messages()->websocket
            && $this->is_ephemeral_thread( $thread_id )
            && Better_Messages()->functions->check_access( $thread_id, 0 )
            && Better_Messages()->functions->can_read_chat_messages( $thread_id, 0 )
            && ! Better_Messages()->hooks->is_view_restricted( 0 );
    }

    public function user_can_read( $user_id, $chat_id ){
        if( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) return true;
        if( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) return true;

        $settings = $this->get_chat_settings( $chat_id );
        $thread_id = $this->get_chat_thread_id( $chat_id );

        if( Better_Messages()->functions->is_thread_moderator( $thread_id, $user_id ) ) return true;

        if( $this->is_ephemeral_chat( $chat_id ) && $this->is_user_banned_in_thread( $thread_id, $user_id ) ) return false;

        return (bool) apply_filters( 'better_messages_chat_user_can_read', $this->default_can_read( $user_id, $chat_id, $settings ), $user_id, $chat_id, $thread_id );
    }

    private function default_can_read( $user_id, $chat_id, array $settings ){
        $user_roles = Better_Messages()->functions->get_user_roles( $user_id );

        if ( ! $this->role_denied( $settings, 'join', $user_id ) ) {
            foreach ( $user_roles as $role ) {
                if ( in_array( $role, $settings['can_join'] ) ) return true;
            }
        }

        if ( $this->open_to_member( $settings, $user_id ) || $this->came_as_guest( $settings, 'join', $user_id, $chat_id ) ) return true;

        if ( $this->user_can_reply( $user_id, $chat_id ) ) return true;

        if ( $user_id < 0 && Better_Messages()->guests->awaits_confirmation( $user_id ) ) {
            $post = get_post( $chat_id );

            if ( $post && $post->post_status === 'draft' ) return false;

            foreach ( $user_roles as $role ) {
                if ( in_array( $role, $settings['can_reply'] ) ) return true;
            }
        }

        return false;
    }

    public function is_user_banned_in_thread( $thread_id, $user_id ){
        if( ! $thread_id || ! isset( Better_Messages()->moderation ) ) return false;

        $restrictions = Better_Messages()->moderation->is_user_restricted( (int) $thread_id, (int) $user_id );

        return isset( $restrictions['ban'] );
    }

    public function user_can_reply( $user_id, $chat_id ){
        if( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) return true;

        $thread_id = $this->get_chat_thread_id( $chat_id );

        if( user_can( $user_id, 'manage_options') || Better_Messages()->functions->is_thread_moderator( $thread_id, $user_id ) ){
            return isset( Better_Messages()->moderation ) ? Better_Messages()->moderation->can_send_reply( true, $user_id, $thread_id ) : true;
        }

        $post = get_post( $chat_id );
        if ( $post && $post->post_status === 'draft' ) return false;

        $settings = $this->get_chat_settings( $chat_id );

        $has_access = false;

        $user_roles = Better_Messages()->functions->get_user_roles($user_id);

        foreach ($user_roles as $role) {
            if (in_array($role, $settings['can_reply'])) {
                $has_access = true;
            }
        }

        if ( $this->role_denied( $settings, 'reply', $user_id ) ) {
            $has_access = false;
        }

        if ( ! $has_access && $settings['access_mode'] !== '' ) {
            if ( $settings['access'] === 'invite' ) {
                $has_access = (bool) Better_Messages()->functions->is_thread_participant( $user_id, $thread_id );
            } else if ( $settings['access_write'] !== 'moderators' && $this->open_to_member( $settings, $user_id ) ) {
                $has_access = true;
            }
        }

        $has_access = $has_access || $this->came_as_guest( $settings, 'reply', $user_id, $chat_id );

        return Better_Messages()->functions->can_send_message_filter( $has_access, $user_id, $thread_id );
    }

    public function room_link( $chat_id ) {
        return add_query_arg( self::ROOM_LINK_VAR, (int) $chat_id, home_url( '/' ) );
    }

    public function thread_room_link( $thread_id ) {
        $thread_id = (int) $thread_id;

        if ( $thread_id <= 0 || Better_Messages()->functions->get_thread_type( $thread_id ) !== 'chat-room' ) {
            return '';
        }

        return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            return $chat_id > 0 && get_post_type( $chat_id ) === 'bpbm-chat' ? $this->room_link( $chat_id ) : '';
        } );
    }

    public function open_room_link() {
        if ( ! isset( $_GET[ self::ROOM_LINK_VAR ] ) || ! is_scalar( $_GET[ self::ROOM_LINK_VAR ] ) ) {
            return;
        }

        $chat_id = absint( wp_unslash( $_GET[ self::ROOM_LINK_VAR ] ) );
        $user_id = get_current_user_id();
        $find    = function () use ( $chat_id, $user_id ) {
            $url = $chat_id > 0 ? $this->room_link_destination( $chat_id, $user_id ) : '';

            return $url === '' && $user_id > 0 ? Better_Messages()->functions->get_user_messages_url( $user_id ) : $url;
        };
        $url     = isset( $_GET[ self::ROOM_LINK_OWN_LANGUAGE_VAR ] ) ? Better_Messages()->functions->in_member_language( $user_id, $find ) : $find();

        if ( $url === '' ) {
            $url = home_url( '/' );
        }

        nocache_headers();
        wp_redirect( $url );
        exit;
    }

    public function room_link_destination( $chat_id, $user_id ) {
        $chat_id = (int) $chat_id;
        $user_id = (int) $user_id;
        $post    = get_post( $chat_id );

        if ( ! $post || $post->post_type !== 'bpbm-chat' || ! in_array( $post->post_status, array( 'publish', 'draft' ), true ) ) {
            return '';
        }

        $page = $this->room_page_url( $chat_id );

        if ( $page !== '' ) {
            return $page;
        }

        $thread_id = (int) $this->get_chat_thread_id( $chat_id );

        if ( $thread_id <= 0 ) {
            return '';
        }

        if ( $user_id > 0 ) {
            return Better_Messages()->functions->get_user_messages_url( $user_id, $thread_id );
        }

        $settings = $this->get_chat_settings( $chat_id, true );

        if ( $settings['allow_guests'] === '1' && Better_Messages()->guests->guest_access_enabled() ) {
            $messages = Better_Messages()->guests->messages_page_url();

            if ( $messages !== '' ) {
                return Better_Messages()->functions->add_hash_arg( 'conversation/' . $thread_id, array( 'scrollToContainer' => '' ), $messages );
            }
        }

        $back = $this->room_link( $chat_id );

        return add_query_arg( 'redirect', urlencode( $back ), apply_filters( 'better_messages_login_url', wp_login_url( $back ) ) );
    }

    public function room_page_url( $chat_id ) {
        $page_id = $this->room_page_id( $chat_id );

        if ( $page_id <= 0 ) {
            return '';
        }

        $url = get_permalink( $page_id );

        return is_string( $url ) ? $url : '';
    }

    public function room_page_id( $chat_id ) {
        $settings = get_post_meta( (int) $chat_id, 'bpbm-chat-settings', true );
        $choice   = is_array( $settings ) && isset( $settings['room_page'] ) && is_scalar( $settings['room_page'] ) ? (string) $settings['room_page'] : '';

        if ( $choice === 'none' ) {
            return 0;
        }

        if ( ctype_digit( $choice ) && (int) $choice > 0 && get_post_status( (int) $choice ) === 'publish' && $this->is_room_page_type( get_post_type( (int) $choice ) ) ) {
            return (int) $choice;
        }

        return $this->room_page_found( $chat_id );
    }

    private function is_room_page_type( $post_type ) {
        return is_string( $post_type ) && $post_type !== 'bpbm-chat' && is_post_type_viewable( $post_type );
    }

    private function room_page_types() {
        return array_values( array_filter( get_post_types(), array( $this, 'is_room_page_type' ) ) );
    }

    public function room_page_found( $chat_id ) {
        $chat_id = (int) $chat_id;

        if ( isset( $this->room_pages_found[ get_current_blog_id() ][ $chat_id ] ) ) {
            return $this->room_pages_found[ get_current_blog_id() ][ $chat_id ];
        }

        $found = $this->query_room_pages_found( array( $chat_id ) );

        return isset( $found[ $chat_id ] ) ? $found[ $chat_id ] : 0;
    }

    public function prime_room_pages_found( array $chat_ids ) {
        $site     = get_current_blog_id();
        $chat_ids = array_values( array_diff( array_unique( array_filter( array_map( 'intval', $chat_ids ) ) ), array_keys( $this->room_pages_found[ $site ] ?? array() ) ) );

        if ( empty( $chat_ids ) ) {
            return;
        }

        $found = $this->query_room_pages_found( $chat_ids );

        foreach ( $chat_ids as $chat_id ) {
            $this->room_pages_found[ $site ][ $chat_id ] = isset( $found[ $chat_id ] ) ? $found[ $chat_id ] : 0;
        }
    }

    private function query_room_pages_found( array $chat_ids ) {
        global $wpdb;

        $this->scan_room_pages_once();

        $types = $this->room_page_types();

        if ( empty( $types ) || empty( $chat_ids ) ) {
            return array();
        }

        $type_in = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
        $room_in = implode( ', ', array_fill( 0, count( $chat_ids ), '%s' ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT `meta`.`meta_value` AS `chat_id`, `meta`.`post_id`
             FROM `{$wpdb->postmeta}` `meta`
             INNER JOIN `{$wpdb->posts}` `posts` ON `posts`.`ID` = `meta`.`post_id`
             WHERE `meta`.`meta_key` = %s
               AND `meta`.`meta_value` IN ( {$room_in} )
               AND `posts`.`post_status` = 'publish'
               AND `posts`.`post_type` IN ( {$type_in} )
             ORDER BY ( `posts`.`post_type` = 'page' ) DESC, `posts`.`ID` ASC",
            array_merge( array( self::ROOM_PAGE_META ), array_map( 'strval', $chat_ids ), $types )
        ) );

        $found = array();

        foreach ( (array) $rows as $row ) {
            $chat_id = (int) $row->chat_id;

            if ( ! isset( $found[ $chat_id ] ) ) {
                $found[ $chat_id ] = (int) $row->post_id;
            }
        }

        return $found;
    }

    public function remember_room_pages( $post_id, $post ) {
        $this->room_pages_found = array();

        if ( ! $post instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $this->is_room_page_type( $post->post_type ) ) {
            return;
        }

        $this->store_room_pages( (int) $post_id, $this->rooms_shown_in( (string) $post->post_content ), $post->post_type, (int) $post->post_author );
    }

    private function store_room_pages( $post_id, array $chat_ids, $post_type, $author_id ) {
        if ( $post_type !== 'page' && ! user_can( (int) $author_id, 'edit_others_pages' ) ) {
            $chat_ids = array();
        }

        $stored = array_map( 'intval', get_post_meta( $post_id, self::ROOM_PAGE_META ) );
        sort( $stored );

        if ( $stored === $chat_ids ) {
            return;
        }

        delete_post_meta( $post_id, self::ROOM_PAGE_META );

        foreach ( $chat_ids as $chat_id ) {
            add_post_meta( $post_id, self::ROOM_PAGE_META, $chat_id );
        }
    }

    public function rooms_shown_in( $content ) {
        $ids = array();

        if ( ! is_string( $content ) || $content === '' ) {
            return $ids;
        }

        if ( strpos( $content, 'better_messages_chat_room' ) !== false ) {
            preg_match_all( '/' . get_shortcode_regex( array( 'better_messages_chat_room', 'bp_better_messages_chat_room' ) ) . '/', $content, $matches, PREG_SET_ORDER );

            foreach ( $matches as $match ) {
                if ( $match[1] === '[' && $match[6] === ']' ) {
                    continue;
                }

                $atts = shortcode_parse_atts( $match[3] );

                if ( is_array( $atts ) && isset( $atts['id'] ) ) {
                    $ids[] = (int) $atts['id'];
                }
            }
        }

        if ( strpos( $content, 'wp:better-messages/chat-room' ) !== false && function_exists( 'parse_blocks' ) ) {
            $this->rooms_in_blocks( parse_blocks( $content ), $ids );
        }

        $ids = array_values( array_unique( array_filter( $ids, function ( $id ) {
            return $id > 0;
        } ) ) );

        sort( $ids );

        return $ids;
    }

    private function rooms_in_blocks( array $blocks, array &$ids ) {
        foreach ( $blocks as $block ) {
            if ( isset( $block['blockName'] ) && $block['blockName'] === 'better-messages/chat-room' && ! empty( $block['attrs']['chatId'] ) ) {
                $ids[] = (int) $block['attrs']['chatId'];
            }

            if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                $this->rooms_in_blocks( $block['innerBlocks'], $ids );
            }
        }
    }

    public function scan_room_pages_once() {
        global $wpdb;

        if ( get_option( self::ROOM_PAGES_SCANNED ) ) {
            return;
        }

        update_option( self::ROOM_PAGES_SCANNED, '1', true );

        $rows = $wpdb->get_results(
            "SELECT `ID`, `post_type`, `post_author`, `post_content`
             FROM `{$wpdb->posts}`
             WHERE `post_type` NOT IN ( 'revision', 'bpbm-chat', 'attachment', 'nav_menu_item' )
               AND `post_status` NOT IN ( 'auto-draft', 'inherit', 'trash' )
               AND ( `post_content` LIKE '%better_messages_chat_room%' OR `post_content` LIKE '%wp:better-messages/chat-room%' )
             LIMIT 2000"
        );

        foreach ( (array) $rows as $row ) {
            if ( $this->is_room_page_type( $row->post_type ) ) {
                $this->store_room_pages( (int) $row->ID, $this->rooms_shown_in( (string) $row->post_content ), $row->post_type, (int) $row->post_author );
            }
        }
    }

    public function scan_room_pages_for_admin() {
        if ( ! get_option( self::ROOM_PAGES_SCANNED ) && current_user_can( 'manage_options' ) ) {
            $this->scan_room_pages_once();
        }
    }

    private function sanitize_room_page( $value ) {
        $value = is_scalar( $value ) ? trim( (string) $value ) : '';

        if ( $value === 'none' ) {
            return 'none';
        }

        if ( ctype_digit( $value ) && (int) $value > 0 ) {
            $post = get_post( (int) $value );

            if ( $post && $this->is_room_page_type( $post->post_type ) && ! in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
                return (string) (int) $value;
            }
        }

        return '';
    }

    private function thread_cache_key( $chat_id ){
        return get_current_blog_id() . ':' . (int) $chat_id;
    }

    public function get_chat_thread_id( $chat_id ){
        $cache_key = $this->thread_cache_key( $chat_id );

        if ( array_key_exists( $cache_key, $this->chat_thread_id_cache ) ) {
            return $this->chat_thread_id_cache[ $cache_key ];
        }

        return Better_Messages()->functions->with_lock( 'chat_thread|' . $cache_key, function () use ( $chat_id ) {
            return $this->find_or_create_chat_thread( $chat_id );
        } );
    }

    private function find_or_create_chat_thread( $chat_id ){
        global $wpdb;

        $cache_key = $this->thread_cache_key( $chat_id );

        $thread_id = Better_Messages()->network->find_thread( 'chat_id', $chat_id );

        if( $thread_id === 0 ) {
            $thread_id = false;
        } else {
            $messages_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*)  FROM `" . bm_get_table('threads') . "` WHERE `id` = %d", $thread_id));

            if( $messages_count === 0 ) {
                $thread_id = false;
            }
        }

        if( ! $thread_id && Better_Messages()->network->waits_for( 'chat_id', $chat_id ) ) {
            return false;
        }

        if( ! $thread_id ) {
            $chat = get_post($chat_id);
            if( ! $chat || ! in_array( $chat->post_type, (array) apply_filters( 'better_messages_chat_room_post_types', array( 'bpbm-chat' ), $chat ), true ) ) {
                $this->chat_thread_id_cache[ $cache_key ] = false;
                return false;
            }

            Better_Messages()->network->forget_links( 'chat_id', $chat_id );

            $name = html_entity_decode( get_the_title( $chat_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            $wpdb->insert(
                bm_get_table('threads'),
                array(
                    'subject' => $name,
                    'type'    => 'chat-room'
                )
            );

            $thread_id = $wpdb->insert_id;

            Better_Messages()->network->keep_thread_site( $thread_id );
            Better_Messages()->functions->update_thread_meta( $thread_id, 'chat_thread', true );
            Better_Messages()->functions->update_thread_meta( $thread_id, 'chat_id', $chat_id );

            wp_cache_delete( Better_Messages()->functions->thread_type_key( $thread_id ), 'bm_messages' );
            wp_cache_delete( 'thread_' . $thread_id, 'bm_messages' );
        }

        $this->chat_thread_id_cache[ $cache_key ] = $thread_id;

        return $thread_id;
    }

    public function flush_chat_thread_id_cache( $chat_id = null ){
        if ( $chat_id === null ) {
            $this->chat_thread_id_cache = array();
            return;
        }

        unset( $this->chat_thread_id_cache[ $this->thread_cache_key( $chat_id ) ] );
    }

    public function sync_roles_update( $roles = [] ){
        if( count( $roles ) === 0 ) return false;

        global $wpdb;

        $clauses = [];

        foreach( $roles as $role ){
            $clauses[] = $wpdb->prepare("( `postmeta`.`meta_key` = 'bpbm-chat-auto-add' AND `postmeta`.`meta_value` LIKE %s )", '%"' . $role . '"%');
        }

        $chat_ids = $wpdb->get_col("SELECT 
        `posts`.`ID`
        FROM {$wpdb->posts} posts
        INNER JOIN {$wpdb->postmeta} postmeta 
        ON ( `posts`.`ID` = `postmeta`.`post_id` ) 
        WHERE 1=1  
        AND ( " . implode(' OR ', $clauses ) . " ) 
        AND `posts`.`post_type` = 'bpbm-chat' 
        GROUP BY `posts`.ID");

        foreach( $chat_ids as $chat_id ){
            if( ! wp_get_scheduled_event( 'better_messages_chat_room_sync_auto_add_users', [ $chat_id ] ) ){
                wp_schedule_single_event( time(), 'better_messages_chat_room_sync_auto_add_users', [ $chat_id ] );
            }
        }
    }

    private function extend_sync_limits(){
        set_time_limit(0);
        ignore_user_abort(true);
        ini_set('memory_limit', '-1');
    }

    public function sync_auto_add_users( $chat_id ){
        $thread_id  = $this->get_chat_thread_id( $chat_id );

        if( ! $thread_id ) return false;

        if( $this->is_ephemeral_chat( $chat_id ) ) return false;

        $settings = Better_Messages()->chats->get_chat_settings( $chat_id );

        if( $settings['allow_guests'] !== '1' ){
            $settings['auto_add'] = array_values( array_diff( $settings['auto_add'], array( 'bm-guest' ) ) );
            $settings['can_join'] = array_values( array_diff( $settings['can_join'], array( 'bm-guest' ) ) );
        }

        $auto_exclude = $settings['auto_exclude'] === '1';
        $auto_add     = count( $settings['auto_add'] ) > 0;
        $deny_add     = $this->deny_users_sql( $settings['deny']['auto_add'], '`roles`.`user_id`' ) . Better_Messages()->network->own_people_sql( $thread_id, '`roles`.`user_id`' );
        $deny_join    = $this->deny_users_sql( $settings['deny']['join'], '`roles`.`user_id`' );

        if( ! $auto_add && ! $auto_exclude ) {
            return false;
        }

        $changed = false;

        global $wpdb;

        if( $auto_add ){
            $roles = $settings['auto_add'];
            $role_placeholders = implode(',', array_fill(0, count($roles), '%s'));

            $users_hash_sql = $wpdb->prepare("
            SELECT CONCAT( COUNT(*), ':', COALESCE( SUM( `role_users`.`user_id` ), 0 ), ':', COALESCE( BIT_XOR( CRC32( `role_users`.`user_id` ) ), 0 ) ) as users_hash
            FROM (
                SELECT DISTINCT `roles`.`user_id`
                FROM `" . bm_get_table('roles') . "` `roles`
                LEFT JOIN `" . bm_get_table('moderation') . "` `moderation`
                ON `roles`.`user_id` = `moderation`.`user_id`
                AND `moderation`.`thread_id` = %d
                AND `moderation`.`type` = 'ban'
                AND `moderation`.`expiration` > NOW()
                WHERE `roles`.`role` IN ({$role_placeholders})
                AND `moderation`.`user_id` IS NULL{$deny_add}
            ) `role_users`", array_merge([$thread_id], $roles));

            $users_hash = $wpdb->get_var($users_hash_sql);

            $thread_hash = Better_Messages()->functions->get_thread_meta( $thread_id, 'auto_add_hash' );

            if( $users_hash !== $thread_hash ){
                $this->extend_sync_limits();

                $not_added_users_count_sql = $wpdb->prepare("
                SELECT COUNT(DISTINCT(`roles`.`user_id`)) as user_ids
                FROM `" . bm_get_table('roles') . "` `roles`
                LEFT JOIN `" . bm_get_table('recipients') . "` `recipients`
                ON `roles`.`user_id` = `recipients`.`user_id`
                AND `recipients`.`thread_id` = %d
                LEFT JOIN `" . bm_get_table('moderation') . "` `moderation`
                ON `roles`.`user_id` = `moderation`.`user_id`
                AND `moderation`.`thread_id` = %d
                AND `moderation`.`type` = 'ban'
                AND `moderation`.`expiration` > NOW()
                WHERE `roles`.`role` IN ({$role_placeholders})
                AND `recipients`.`user_id` IS NULL
                AND `moderation`.`user_id` IS NULL{$deny_add}", array_merge([$thread_id, $thread_id], $roles));

                $not_added_users_count = (int) $wpdb->get_var($not_added_users_count_sql);

                if( $not_added_users_count > 0 ){
                    $insert_sql = $wpdb->prepare("
                    INSERT IGNORE INTO " . bm_get_table('recipients') . " (user_id, thread_id, unread_count, is_deleted)
                    SELECT DISTINCT(`roles`.`user_id`) as user_id, %d, 0, 0
                    FROM `" . bm_get_table('roles') . "` `roles`
                    LEFT JOIN `" . bm_get_table('recipients') . "` `recipients`
                    ON `roles`.`user_id` = `recipients`.`user_id`
                    AND `recipients`.`thread_id` = %d
                    LEFT JOIN `" . bm_get_table('moderation') . "` `moderation`
                    ON `roles`.`user_id` = `moderation`.`user_id`
                    AND `moderation`.`thread_id` = %d
                    AND `moderation`.`type` = 'ban'
                    AND `moderation`.`expiration` > NOW()
                    WHERE `roles`.`role` IN ({$role_placeholders})
                    AND `recipients`.`user_id` IS NULL
                    AND `moderation`.`user_id` IS NULL{$deny_add}", array_merge([$thread_id, $thread_id, $thread_id], $roles));

                    $wpdb->query($insert_sql);

                    $changed = true;
                }

                Better_Messages()->functions->update_thread_meta( $thread_id, 'auto_add_hash', $users_hash );
            }
        }


        if( $auto_exclude ){
            $not_exclude_roles = array_merge(['administrator'], $settings['can_join']);
            $exclude_role_placeholders = implode(',', array_fill(0, count($not_exclude_roles), '%s'));

            $users_hash_sql = $wpdb->prepare("SELECT CONCAT( COUNT(*), ':', COALESCE( SUM( `role_users`.`user_id` ), 0 ), ':', COALESCE( BIT_XOR( CRC32( `role_users`.`user_id` ) ), 0 ) ) as users_hash
            FROM (
                SELECT DISTINCT `roles`.`user_id`
                FROM `" . bm_get_table('roles') . "` `roles`
                WHERE `roles`.`role` IN ({$exclude_role_placeholders}){$deny_join}
            ) `role_users`", $not_exclude_roles);

            $users_hash = $wpdb->get_var($users_hash_sql);

            $thread_hash = Better_Messages()->functions->get_thread_meta( $thread_id, 'auto_exclude_hash' );

            if( $users_hash !== $thread_hash ){
                $this->extend_sync_limits();

                $to_exclude_users_sql = $wpdb->prepare("
                SELECT DISTINCT(`roles`.`user_id`) as user_id
                FROM `" . bm_get_table('roles') . "` `roles`
                LEFT JOIN `" . bm_get_table('recipients') . "` `recipients`
                    ON `roles`.`user_id` = `recipients`.`user_id`
                AND `recipients`.`thread_id` = %d
                WHERE `recipients`.`user_id` NOT IN (
                    SELECT DISTINCT(`roles`.`user_id`) as user_id
                    FROM `" . bm_get_table('roles') . "` `roles`
                    LEFT JOIN `" . bm_get_table('recipients') . "` `recipients`
                        ON `roles`.`user_id` = `recipients`.`user_id`
                        AND `recipients`.`thread_id` = %d
                    WHERE `roles`.`role` IN ({$exclude_role_placeholders})
                    AND `recipients`.`user_id` IS NOT NULL{$deny_join}
                )", array_merge([$thread_id, $thread_id], $not_exclude_roles));

                $to_exclude_users = array_map('intval', $wpdb->get_col($to_exclude_users_sql));

                if( count($to_exclude_users) > 0 ){
                    $moderators = Better_Messages()->functions->get_moderators( $thread_id );

                    if( count( $moderators ) > 0 ){
                        $to_exclude_users = array_diff( $to_exclude_users, $moderators );
                    }
                }

                if( count($to_exclude_users) > 0 ){
                    $to_exclude_users = array_filter( $to_exclude_users, function( $uid ) {
                        return $uid > 0 || ! Better_Messages()->functions->is_ai_bot_user( $uid );
                    });
                }

                if( count($to_exclude_users) > 0 && $this->guests_may( $settings, 'join' ) ){
                    update_meta_cache( 'user', array_filter( $to_exclude_users, function( $uid ) { return $uid > 0; } ) );

                    $to_exclude_users = array_filter( $to_exclude_users, function( $uid ) use ( $settings, $chat_id ) {
                        return ! $this->came_as_guest( $settings, 'join', $uid, $chat_id );
                    });
                }

                if( count($to_exclude_users) > 0 ){
                    $delete_sql = $wpdb->prepare("
                    DELETE FROM `" . bm_get_table('recipients') . "`
                    WHERE `user_id` IN (" . implode(',', $to_exclude_users) . ")
                    AND `thread_id` = %d", $thread_id);

                    $wpdb->query( $delete_sql );

                    $changed = true;
                }

                Better_Messages()->functions->update_thread_meta( $thread_id, 'auto_exclude_hash', $users_hash );
            }
        }

        if( $changed ) {
            Better_Messages()->hooks->clean_thread_cache($thread_id);
            do_action('better_messages_thread_updated', $thread_id);
            do_action('better_messages_info_changed', $thread_id);
        }
    }
}

function Better_Messages_Chats()
{
    return Better_Messages_Chats::instance();
}
