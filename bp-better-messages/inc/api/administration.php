<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Rest_Api_Administration' ) ) :

    class Better_Messages_Rest_Api_Administration {

        const PER_PAGE = 20;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Rest_Api_Administration();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'rest_api_init', array( $this, 'routes' ) );
        }

        public function can_view() {
            return current_user_can( 'bm_can_administrate' );
        }

        public function can_destroy() {
            return current_user_can( 'manage_options' );
        }

        public function routes() {
            $ns = 'better-messages/v1/admin';

            register_rest_route( $ns, '/conversations', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'conversations' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/conversations/ids', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'conversation_ids' ),
                'permission_callback' => array( $this, 'can_destroy' ),
            ) );

            register_rest_route( $ns, '/conversations/(?P<id>\d+)', array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'conversation' ),
                    'permission_callback' => array( $this, 'can_view' ),
                ),
                array(
                    'methods'             => 'DELETE',
                    'callback'            => array( $this, 'delete_conversation' ),
                    'permission_callback' => array( $this, 'can_destroy' ),
                ),
            ) );

            register_rest_route( $ns, '/conversations/(?P<id>\d+)/participants', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'change_participants' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/conversations/(?P<id>\d+)/clear', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'clear_conversation' ),
                'permission_callback' => array( $this, 'can_destroy' ),
            ) );

            register_rest_route( $ns, '/conversations/(?P<id>\d+)/moderate', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'moderate_participant' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/conversations/(?P<id>\d+)/edit', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'edit_conversation' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/conversations/bulk', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'bulk_conversations' ),
                'permission_callback' => array( $this, 'can_destroy' ),
            ) );

            register_rest_route( $ns, '/conversations/new', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'new_conversation' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/calls', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'calls' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/calls/running', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'running_calls' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/calls/running/count', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'running_calls_count' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( $ns, '/members', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'members' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );
        }

        private function person( $user_id ) {
            $item = Better_Messages()->functions->rest_user_item( (int) $user_id );

            $name = isset( $item['name'] ) ? trim( wp_strip_all_tags( (string) $item['name'] ) ) : '';

            return array(
                'id'     => (int) $user_id,
                'name'   => $name !== '' ? $name : _x( 'Deleted user', 'WP Admin', 'bp-better-messages' ),
                'avatar' => isset( $item['avatar'] ) ? (string) $item['avatar'] : '',
                'url'    => isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '',
            );
        }

        private function view_link( $thread_id ) {
            return (string) Better_Messages()->functions->add_hash_arg( 'conversation/' . (int) $thread_id, array( 'scrollToContainer' => '' ), Better_Messages()->functions->get_link() );
        }

        private function page_of( WP_REST_Request $request ) {
            return max( 1, (int) $request->get_param( 'page' ) );
        }

        private function is_e2e( $thread_id ) {
            return class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( (int) $thread_id );
        }

        private function chat_id_of( $thread_id ) {
            $chat_id = (int) Better_Messages()->functions->get_thread_meta( (int) $thread_id, 'chat_id' );

            return $chat_id > 0 && get_post_type( $chat_id ) === 'bpbm-chat' ? $chat_id : 0;
        }

        private function conversation_row( $thread ) {
            global $wpdb;

            $thread_id    = (int) $thread->id;
            $type         = Better_Messages()->functions->get_thread_type( $thread_id );
            $participants = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . bm_get_table( 'recipients' ) . '` WHERE `thread_id` = %d', $thread_id ) );
            $messages     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . bm_get_table( 'messages' ) . '` WHERE `thread_id` = %d', $thread_id ) );
            $last         = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(`created_at`) FROM `' . bm_get_table( 'messages' ) . '` WHERE `thread_id` = %d', $thread_id ) );
            $first_ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT `user_id` FROM `' . bm_get_table( 'recipients' ) . '` WHERE `thread_id` = %d ORDER BY `id` ASC LIMIT 4', $thread_id ) );
            $faces        = array_map( array( $this, 'person' ), array_map( 'intval', (array) $first_ids ) );
            $chat_id      = $type === 'chat-room' ? $this->chat_id_of( $thread_id ) : 0;

            if ( $type === 'thread' ) {
                $banned = $participants > 2 ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM `' . bm_get_table( 'moderation' ) . "` WHERE `thread_id` = %d AND `type` = 'ban' AND `expiration` > NOW()", $thread_id ) );
                $kind   = $participants + $banned > 2 ? 'group-conversation' : 'private';
            } else {
                $kind = $type;
            }

            $subject = trim( html_entity_decode( (string) Better_Messages()->encryption->open_subject( (string) $thread->subject, $thread_id ), ENT_QUOTES ) );

            if ( $chat_id ) {
                $title = html_entity_decode( get_the_title( $chat_id ), ENT_QUOTES );
            } else if ( $subject !== '' ) {
                $title = Better_Messages()->functions->remove_re( $subject );
            } else {
                $title = implode( ', ', wp_list_pluck( $faces, 'name' ) );
            }

            $encrypted = $this->is_e2e( $thread_id );
            $can       = $this->abilities( $kind, $encrypted );

            return array(
                'id'           => $thread_id,
                'title'        => (string) $title,
                'subject'      => $kind === 'group-conversation' ? (string) Better_Messages()->functions->remove_re( $subject ) : '',
                'kind'         => $kind,
                'participants' => $participants,
                'messages'     => $messages,
                'lastActivity' => $last > 0 ? (int) floor( $last / 10000 ) : 0,
                'faces'        => $faces,
                'encrypted'    => $encrypted,
                'chatRoomId'   => $chat_id,
                'manageable'   => $can['participants'],
                'erasable'     => $can['delete'],
                'can'          => $can,
                'viewLink'     => $this->view_link( $thread_id ),
            );
        }

        private function abilities( $kind, $encrypted ) {
            $group = $kind === 'group-conversation';
            $room  = $kind === 'chat-room';
            $owned = in_array( $kind, array( 'group', 'course', 'booking' ), true );

            return array(
                'clear'        => ! $encrypted,
                'delete'       => $kind === 'private' || $group,
                'participants' => $group || $room,
                'moderators'   => $group || $room,
                'ban'          => $group || $room || $owned,
                'mute'         => $group || $room || $owned,
                'subject'      => $group,
                'settings'     => $group,
            );
        }

        private function settings_of( $thread_id ) {
            $override = ( Better_Messages()->settings['enableSystemMessagesOverride'] ?? '1' ) === '1';
            $stored   = (string) Better_Messages()->functions->get_thread_meta( (int) $thread_id, 'enable_system_messages' );

            return array(
                'allowInvite'          => Better_Messages()->functions->get_thread_meta( (int) $thread_id, 'allow_invite' ) === 'yes',
                'systemMessages'       => in_array( $stored, array( 'yes', 'no' ), true ) ? $stored : '',
                'systemMessagesGlobal' => ( Better_Messages()->settings['enableSystemMessages'] ?? '0' ) === '1',
                'systemMessagesOwn'    => $override,
            );
        }

        private function restrictions_of( $thread_id ) {
            global $wpdb;

            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT `user_id`, `type`, TIMESTAMPDIFF(SECOND, NOW(), `expiration`) AS `left_seconds` FROM `' . bm_get_table( 'moderation' ) . "` WHERE `thread_id` = %d AND `type` IN ('mute','ban') AND `expiration` > NOW()", (int) $thread_id ) );
            $list = array( 'mute' => array(), 'ban' => array() );

            foreach ( (array) $rows as $row ) {
                $list[ $row->type ][ (int) $row->user_id ] = time() + (int) $row->left_seconds;
            }

            return $list;
        }

        public function conversations( WP_REST_Request $request ) {
            global $wpdb;

            $threads = bm_get_table( 'threads' );
            $page    = $this->page_of( $request );
            $sql     = $this->conversations_where( $request );
            $total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$threads}` `threads` WHERE {$sql}" );
            $offset  = ( $page - 1 ) * self::PER_PAGE;
            $order   = $this->order_of( $request );
            $rows    = $wpdb->get_results( $wpdb->prepare( "SELECT `threads`.`id`, `threads`.`subject`, `threads`.`type` FROM `{$threads}` `threads` WHERE {$sql} ORDER BY {$order} LIMIT %d, %d", $offset, self::PER_PAGE ) );

            return array(
                'total'         => $total,
                'page'          => $page,
                'pages'         => (int) ceil( $total / self::PER_PAGE ),
                'canDestroy'    => $this->can_destroy(),
                'conversations' => array_map( array( $this, 'conversation_row' ), (array) $rows ),
            );
        }

        public function conversation_ids( WP_REST_Request $request ) {
            global $wpdb;

            $threads  = bm_get_table( 'threads' );
            $messages = bm_get_table( 'messages' );
            $sql      = $this->conversations_where( $request );

            if ( ! rest_sanitize_boolean( $request->get_param( 'all' ) ) ) {
                $sql .= " AND EXISTS ( SELECT 1 FROM `{$messages}` `messages` WHERE `messages`.`thread_id` = `threads`.`id` )";
            }

            $ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT `threads`.`id` FROM `{$threads}` `threads` WHERE {$sql} ORDER BY `threads`.`id` DESC" ) );

            return array( 'ids' => $ids );
        }

        private function order_of( WP_REST_Request $request ) {
            $messages   = bm_get_table( 'messages' );
            $recipients = bm_get_table( 'recipients' );

            switch ( sanitize_key( (string) $request->get_param( 'sort' ) ) ) {
                case 'last':
                    return "( SELECT MAX(`sorted`.`created_at`) FROM `{$messages}` `sorted` WHERE `sorted`.`thread_id` = `threads`.`id` ) DESC, `threads`.`id` DESC";
                case 'oldest':
                    return "COALESCE( ( SELECT MAX(`sorted`.`created_at`) FROM `{$messages}` `sorted` WHERE `sorted`.`thread_id` = `threads`.`id` ), 0 ) ASC, `threads`.`id` ASC";
                case 'messages':
                    return "( SELECT COUNT(*) FROM `{$messages}` `sorted` WHERE `sorted`.`thread_id` = `threads`.`id` ) DESC, `threads`.`id` DESC";
                case 'participants':
                    return "( SELECT COUNT(*) FROM `{$recipients}` `sorted` WHERE `sorted`.`thread_id` = `threads`.`id` ) DESC, `threads`.`id` DESC";
                default:
                    return '`threads`.`id` DESC';
            }
        }

        private function conversations_where( WP_REST_Request $request ) {
            global $wpdb;

            $meta    = bm_get_table( 'threadsmeta' );
            $kind    = sanitize_key( (string) $request->get_param( 'kind' ) );
            $member  = (int) $request->get_param( 'member' );
            $search  = trim( sanitize_text_field( (string) $request->get_param( 'search' ) ) );
            $where   = array( '1=1' );
            $is_room = "EXISTS ( SELECT 1 FROM `{$meta}` `room` WHERE `room`.`bm_thread_id` = `threads`.`id` AND `room`.`meta_key` = 'chat_id' )";

            if ( $kind === 'thread' ) {
                $where[] = "`threads`.`type` = 'thread' AND NOT {$is_room}";
            } else if ( $kind === 'chat-room' ) {
                $where[] = "( `threads`.`type` = 'chat-room' OR {$is_room} )";
            } else if ( in_array( $kind, array( 'group', 'course', 'booking' ), true ) ) {
                $where[] = $wpdb->prepare( '`threads`.`type` = %s', $kind );
            }

            if ( $member !== 0 ) {
                $where[] = $wpdb->prepare( 'EXISTS ( SELECT 1 FROM `' . bm_get_table( 'recipients' ) . '` `member` WHERE `member`.`thread_id` = `threads`.`id` AND `member`.`user_id` = %d )', $member );
            }

            $messages  = bm_get_table( 'messages' );
            $has_any   = "EXISTS ( SELECT 1 FROM `{$messages}` `any_message` WHERE `any_message`.`thread_id` = `threads`.`id` )";

            switch ( sanitize_key( (string) $request->get_param( 'state' ) ) ) {
                case 'encrypted':
                    $where[] = "EXISTS ( SELECT 1 FROM `{$meta}` `e2e` WHERE `e2e`.`bm_thread_id` = `threads`.`id` AND `e2e`.`meta_key` = 'bm_e2e' AND `e2e`.`meta_value` != '' AND `e2e`.`meta_value` != '0' )";
                    break;
                case 'with-messages':
                    $where[] = $has_any;
                    break;
                case 'empty':
                    $where[] = "NOT {$has_any}";
                    break;
                case 'restricted':
                    $where[] = 'EXISTS ( SELECT 1 FROM `' . bm_get_table( 'moderation' ) . "` `restricted` WHERE `restricted`.`thread_id` = `threads`.`id` AND `restricted`.`type` IN ('mute','ban') AND `restricted`.`expiration` > NOW() )";
                    break;
            }

            $after  = (int) $request->get_param( 'active_after' );
            $before = (int) $request->get_param( 'active_before' );

            if ( $after > 0 ) {
                $where[] = $wpdb->prepare( "EXISTS ( SELECT 1 FROM `{$messages}` `recent` WHERE `recent`.`thread_id` = `threads`.`id` AND `recent`.`created_at` >= %d )", $after * 10000 );
            }

            if ( $before > 0 ) {
                $where[] = $has_any;
                $where[] = $wpdb->prepare( "NOT EXISTS ( SELECT 1 FROM `{$messages}` `later` WHERE `later`.`thread_id` = `threads`.`id` AND `later`.`created_at` >= %d )", $before * 10000 );
            }

            if ( $search !== '' ) {
                if ( ctype_digit( $search ) ) {
                    $where[] = $wpdb->prepare( '`threads`.`id` = %d', (int) $search );
                } else {
                    $found = method_exists( Better_Messages()->encryption, 'find_subjects' ) ? Better_Messages()->encryption->find_subjects( $search, 200 ) : array();
                    $term  = '%' . $wpdb->esc_like( $search ) . '%';
                    $any   = array( $wpdb->prepare( '`threads`.`subject` LIKE %s', $term ) );

                    if ( ! empty( $found ) ) {
                        $any[] = '`threads`.`id` IN (' . implode( ',', array_map( 'intval', (array) $found ) ) . ')';
                    }

                    $people = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT `ID` FROM `{$wpdb->users}` WHERE `display_name` LIKE %s OR `user_login` LIKE %s ORDER BY `ID` ASC LIMIT 25", $term, $term ) ) );
                    $guests = array_map( 'intval', (array) $wpdb->get_col( 'SELECT `guests`.`id` FROM `' . bm_get_table( 'guests' ) . '` `guests` WHERE `guests`.`deleted_at` IS NULL AND ' . Better_Messages()->encryption->guest_search_sql( $search, 'guests' ) . ' ORDER BY `guests`.`id` ASC LIMIT 25' ) );

                    foreach ( $guests as $guest_id ) {
                        $people[] = -1 * abs( $guest_id );
                    }

                    if ( ! empty( $people ) ) {
                        $any[] = 'EXISTS ( SELECT 1 FROM `' . bm_get_table( 'recipients' ) . '` `named` WHERE `named`.`thread_id` = `threads`.`id` AND `named`.`user_id` IN (' . implode( ',', $people ) . ') )';
                    }

                    $where[] = '( ' . implode( ' OR ', $any ) . ' )';
                }
            }

            return implode( ' AND ', $where );
        }

        private function thread_or_error( $thread_id ) {
            $thread = Better_Messages()->functions->get_thread( (int) $thread_id );

            if ( ! $thread ) {
                return new WP_Error( 'rest_not_found', _x( 'Conversation not found', 'WP Admin', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            return $thread;
        }

        public function conversation( WP_REST_Request $request ) {
            global $wpdb;

            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $thread_id    = (int) $thread->id;
            $page         = $this->page_of( $request );
            $per_page     = 50;
            $show         = sanitize_key( (string) $request->get_param( 'show' ) );
            $moderators   = array_map( 'intval', (array) Better_Messages()->functions->get_moderators( $thread_id ) );
            $restrictions = $this->restrictions_of( $thread_id );
            $recipients   = bm_get_table( 'recipients' );

            if ( $show === 'banned' ) {
                $all   = array_keys( $restrictions['ban'] );
                $total = count( $all );
                $ids   = array_slice( $all, ( $page - 1 ) * $per_page, $per_page );
            } else {
                $only = '';

                if ( $show === 'moderators' ) {
                    $only = empty( $moderators ) ? ' AND 1=0' : ' AND `user_id` IN (' . implode( ',', $moderators ) . ')';
                } else if ( $show === 'muted' ) {
                    $muted = array_keys( $restrictions['mute'] );
                    $only  = empty( $muted ) ? ' AND 1=0' : ' AND `user_id` IN (' . implode( ',', array_map( 'intval', $muted ) ) . ')';
                }

                $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$recipients}` WHERE `thread_id` = %d{$only}", $thread_id ) );
                $ids   = $wpdb->get_col( $wpdb->prepare( "SELECT `user_id` FROM `{$recipients}` WHERE `thread_id` = %d{$only} ORDER BY `id` ASC LIMIT %d, %d", $thread_id, ( $page - 1 ) * $per_page, $per_page ) );
            }

            $people = array();

            foreach ( (array) $ids as $user_id ) {
                $user_id             = (int) $user_id;
                $person              = $this->person( $user_id );
                $person['moderator'] = in_array( $user_id, $moderators, true );
                $person['guest']     = $user_id < 0;
                $person['mutedUntil']  = $restrictions['mute'][ $user_id ] ?? 0;
                $person['bannedUntil'] = $restrictions['ban'][ $user_id ] ?? 0;
                $person['self']        = $user_id === (int) Better_Messages()->functions->get_current_user_id();
                $people[]              = $person;
            }

            $row = $this->conversation_row( $thread );

            return array(
                'conversation' => $row,
                'people'       => $people,
                'page'         => $page,
                'pages'        => (int) ceil( $total / $per_page ),
                'show'         => in_array( $show, array( 'moderators', 'muted', 'banned' ), true ) ? $show : '',
                'counts'       => array(
                    'moderators' => count( $moderators ),
                    'muted'      => count( $restrictions['mute'] ),
                    'banned'     => count( $restrictions['ban'] ),
                ),
                'settings'     => $row['can']['settings'] ? $this->settings_of( $thread_id ) : null,
                'canDestroy'   => $this->can_destroy(),
            );
        }

        public function change_participants( WP_REST_Request $request ) {
            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $thread_id = (int) $thread->id;
            $row       = $this->conversation_row( $thread );

            if ( ! $row['manageable'] ) {
                return new WP_Error( 'bm_not_manageable', _x( 'The participants of this conversation are not managed here', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if ( $row['kind'] === 'chat-room' && ! $this->can_destroy() ) {
                return new WP_Error( 'rest_forbidden', _x( 'Only an administrator manages the people of a chat room', 'WP Admin', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            $remove = (int) $request->get_param( 'remove' );
            $add    = array_filter( array_map( 'intval', (array) $request->get_param( 'add' ) ) );

            if ( $remove !== 0 ) {
                Better_Messages()->functions->remove_participant_from_thread( $thread_id, $remove );
            }

            foreach ( $add as $user_id ) {
                if ( Better_Messages()->functions->is_valid_user_id( $user_id ) && ! Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true ) ) {
                    if ( $row['kind'] === 'chat-room' ) {
                        Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id, 'admin' );
                    } else {
                        Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id );
                    }
                }
            }

            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            if ( $row['kind'] === 'chat-room' ) {
                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_info_changed', $thread_id );
            }

            return $this->conversation( $request );
        }

        private function clear_error( $row ) {
            if ( ! $row['can']['clear'] ) {
                return new WP_Error( 'bm_encrypted', _x( 'An end-to-end encrypted conversation can only be deleted', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            return null;
        }

        private function delete_error( $row ) {
            if ( ! $row['can']['delete'] ) {
                return new WP_Error( 'bm_not_erasable', _x( 'This conversation belongs to a chat room, a group, a course or a booking, and is deleted with it', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $error = Better_Messages()->functions->erase_thread_error( (int) $row['id'] );

            if ( $error !== '' ) {
                return new WP_Error( 'bm_not_erasable', $error, array( 'status' => 409 ) );
            }

            return null;
        }

        public function clear_conversation( WP_REST_Request $request ) {
            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $error = $this->clear_error( $this->conversation_row( $thread ) );

            if ( $error ) {
                return $error;
            }

            Better_Messages()->functions->clear_thread( (int) $thread->id );

            return array( 'result' => true, 'conversation' => $this->conversation_row( $thread ) );
        }

        public function delete_conversation( WP_REST_Request $request ) {
            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $error = $this->delete_error( $this->conversation_row( $thread ) );

            if ( $error ) {
                return $error;
            }

            Better_Messages()->functions->erase_thread( (int) $thread->id );

            return array( 'result' => true );
        }

        public function bulk_conversations( WP_REST_Request $request ) {
            $action = sanitize_key( (string) $request->get_param( 'action' ) );
            $ids    = array_slice( array_values( array_unique( array_filter( array_map( 'intval', (array) $request->get_param( 'ids' ) ) ) ) ), 0, 50 );

            if ( ! in_array( $action, array( 'clear', 'delete' ), true ) ) {
                return new WP_Error( 'rest_invalid_param', _x( 'Unknown action', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $done    = array();
            $skipped = array();

            foreach ( $ids as $thread_id ) {
                $thread = Better_Messages()->functions->get_thread( $thread_id );

                if ( ! $thread ) {
                    $skipped[] = $thread_id;
                    continue;
                }

                $row = $this->conversation_row( $thread );

                if ( $action === 'clear' ) {
                    if ( $this->clear_error( $row ) || $row['messages'] === 0 ) {
                        $skipped[] = $thread_id;
                        continue;
                    }

                    Better_Messages()->functions->clear_thread( $thread_id );
                } else {
                    if ( $this->delete_error( $row ) ) {
                        $skipped[] = $thread_id;
                        continue;
                    }

                    Better_Messages()->functions->erase_thread( $thread_id );
                }

                $done[] = $thread_id;
            }

            return array( 'done' => $done, 'skipped' => $skipped );
        }

        private function minutes_of( $duration ) {
            $duration = (int) $duration;

            return $duration > 0 ? $duration : 100 * 365 * 24 * 60;
        }

        public function moderate_participant( WP_REST_Request $request ) {
            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $thread_id = (int) $thread->id;
            $user_id   = (int) $request->get_param( 'user_id' );
            $action    = sanitize_key( (string) $request->get_param( 'action' ) );
            $row       = $this->conversation_row( $thread );
            $can       = $row['can'];
            $refused   = new WP_Error( 'rest_forbidden', _x( 'This cannot be done in this conversation', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );

            if ( $user_id === 0 ) {
                return $refused;
            }

            if ( $user_id === (int) Better_Messages()->functions->get_current_user_id() && in_array( $action, array( 'mute', 'ban' ), true ) ) {
                return new WP_Error( 'rest_forbidden', _x( 'You cannot mute or ban yourself', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if ( $row['kind'] === 'chat-room' && ! $this->can_destroy() ) {
                return new WP_Error( 'rest_forbidden', _x( 'Only an administrator manages the people of a chat room', 'WP Admin', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            if ( in_array( $action, array( 'mute', 'ban' ), true ) && $user_id > 0 && ! $this->can_destroy() && user_can( $user_id, 'manage_options' ) ) {
                return new WP_Error( 'rest_forbidden', _x( 'Only an administrator can mute or ban an administrator', 'WP Admin', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            $participant = Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true );

            switch ( $action ) {
                case 'moderator':
                case 'unmoderator':
                    if ( ! $can['moderators'] || ! $participant ) return $refused;

                    if ( $action === 'moderator' ) {
                        Better_Messages()->functions->add_moderator( $thread_id, $user_id );
                    } else {
                        Better_Messages()->functions->remove_moderator( $thread_id, $user_id );
                    }
                    break;
                case 'mute':
                    if ( ! $can['mute'] || ! $participant ) return $refused;
                    Better_Messages()->moderation->restrict_user( 'mute', $user_id, $thread_id, $this->minutes_of( $request->get_param( 'duration' ) ) );
                    break;
                case 'unmute':
                    Better_Messages()->moderation->un_restrict_user( 'mute', $user_id, $thread_id );
                    break;
                case 'ban':
                    if ( ! $can['ban'] || ! $participant ) return $refused;
                    Better_Messages()->moderation->ban_user( $thread_id, $user_id, $this->minutes_of( $request->get_param( 'duration' ) ) );
                    break;
                case 'unban':
                    $lifted = Better_Messages()->moderation->un_restrict_user( 'ban', $user_id, $thread_id );

                    if ( $lifted && $row['kind'] === 'group-conversation' && ! $participant && Better_Messages()->functions->is_valid_user_id( $user_id ) ) {
                        Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id );
                    }
                    break;
                default:
                    return $refused;
            }

            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            return $this->conversation( $request );
        }

        public function edit_conversation( WP_REST_Request $request ) {
            $thread = $this->thread_or_error( $request->get_param( 'id' ) );

            if ( is_wp_error( $thread ) ) {
                return $thread;
            }

            $thread_id = (int) $thread->id;
            $row       = $this->conversation_row( $thread );

            if ( $request->has_param( 'subject' ) ) {
                if ( ! $row['can']['subject'] ) {
                    return new WP_Error( 'rest_forbidden', _x( 'The subject of this conversation is not changed here', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
                }

                $raw     = (string) $request->get_param( 'subject' );
                $subject = apply_filters( 'better_messages_change_subject_content', sanitize_text_field( $raw ), $raw, $thread_id );
                $args    = array( 'sender_id' => Better_Messages()->functions->get_current_user_id(), 'thread_id' => $thread_id, 'subject' => $subject );
                $errors  = array();

                Better_Messages()->functions->before_subject_change_filter( $args, $errors );

                if ( ! empty( $errors ) ) {
                    return new WP_Error( 'subject_refused', wp_strip_all_tags( (string) reset( $errors ) ), array( 'status' => 400 ) );
                }

                Better_Messages()->functions->change_thread_subject( $thread_id, $subject );
            }

            $changed = false;

            if ( $request->has_param( 'allow_invite' ) ) {
                if ( ! $row['can']['settings'] ) {
                    return new WP_Error( 'rest_forbidden', _x( 'The settings of this conversation are not changed here', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
                }

                Better_Messages()->functions->update_thread_meta( $thread_id, 'allow_invite', rest_sanitize_boolean( $request->get_param( 'allow_invite' ) ) ? 'yes' : 'no' );
                $changed = true;
            }

            if ( $request->has_param( 'system_messages' ) ) {
                $value = sanitize_key( (string) $request->get_param( 'system_messages' ) );

                if ( ! $row['can']['settings'] || ! $this->settings_of( $thread_id )['systemMessagesOwn'] || ! in_array( $value, array( 'yes', 'no', '' ), true ) ) {
                    return new WP_Error( 'rest_forbidden', _x( 'The settings of this conversation are not changed here', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
                }

                if ( $value === '' ) {
                    Better_Messages()->functions->delete_thread_meta( $thread_id, 'enable_system_messages' );
                } else {
                    Better_Messages()->functions->update_thread_meta( $thread_id, 'enable_system_messages', $value );
                }

                $changed = true;
            }

            if ( $changed ) {
                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_info_changed', $thread_id );
            }

            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            return $this->conversation( $request );
        }

        public function new_conversation( WP_REST_Request $request ) {
            $sender     = (int) Better_Messages()->functions->get_current_user_id();
            $recipients = array_values( array_unique( array_filter( array_map( 'intval', (array) $request->get_param( 'recipients' ) ), function ( $id ) use ( $sender ) {
                return $id !== 0 && $id !== $sender && Better_Messages()->functions->is_valid_user_id( $id );
            } ) ) );
            $subject    = sanitize_text_field( (string) $request->get_param( 'subject' ) );
            $content    = Better_Messages()->functions->filter_message_content( (string) $request->get_param( 'message' ) );

            if ( empty( $recipients ) ) {
                return new WP_Error( 'rest_invalid_param', _x( 'Choose who the conversation is with', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if ( trim( wp_strip_all_tags( (string) $content ) ) === '' ) {
                return new WP_Error( 'rest_invalid_param', _x( 'Write the first message', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $args = array(
                'sender_id'       => $sender,
                'subject'         => $subject,
                'content'         => $content,
                'recipients'      => $recipients,
                'new_thread'      => true,
                'append_thread'   => false,
                'skip_moderation' => true,
                'is_pending'      => 0,
                'return'          => 'thread_id',
                'error_type'      => 'wp_error',
            );

            if ( count( $recipients ) === 1 && $subject === '' ) {
                $existing = Better_Messages()->functions->get_pm_thread_id( $recipients[0], $sender, false );

                if ( isset( $existing['result'], $existing['thread_id'] ) && $existing['result'] === 'thread_found'
                    && ! Better_Messages()->functions->is_encrypted_thread( $existing['thread_id'] ) ) {
                    $args['thread_id']  = (int) $existing['thread_id'];
                    $args['new_thread'] = false;
                    unset( $args['subject'], $args['recipients'] );
                }
            }

            $sent = Better_Messages()->functions->new_message( $args );

            if ( is_wp_error( $sent ) ) {
                return new WP_Error( 'bm_not_sent', $sent->get_error_message(), array( 'status' => 400 ) );
            }

            if ( ! $sent ) {
                return new WP_Error( 'bm_not_sent', _x( 'The conversation could not be started', 'WP Admin', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            return array( 'id' => (int) $sent );
        }

        public function calls( WP_REST_Request $request ) {
            global $wpdb;

            $meta     = bm_get_table( 'meta' );
            $messages = bm_get_table( 'messages' );
            $page     = $this->page_of( $request );
            $member   = (int) $request->get_param( 'member' );
            $outcome  = sanitize_key( (string) $request->get_param( 'outcome' ) );
            $where    = array( "`calls`.`meta_key` = 'bpbm_call'" );
            $joins    = "INNER JOIN `{$messages}` `messages` ON `messages`.`id` = `calls`.`bm_message_id`";

            if ( $member !== 0 ) {
                $where[] = $wpdb->prepare( 'EXISTS ( SELECT 1 FROM `' . bm_get_table( 'recipients' ) . '` `member` WHERE `member`.`thread_id` = `messages`.`thread_id` AND `member`.`user_id` = %d )', $member );
            }

            if ( $outcome === 'missed' || $outcome === 'answered' ) {
                $joins  .= " LEFT JOIN `{$meta}` `missed` ON `missed`.`bm_message_id` = `calls`.`bm_message_id` AND `missed`.`meta_key` = 'bpbm_missed_call'";
                $where[] = $outcome === 'missed' ? "`missed`.`meta_value` = '1'" : "( `missed`.`meta_value` IS NULL OR `missed`.`meta_value` != '1' )";
            }

            $sql    = implode( ' AND ', $where );
            $total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$meta}` `calls` {$joins} WHERE {$sql}" );
            $offset = ( $page - 1 ) * self::PER_PAGE;
            $rows   = $wpdb->get_results( $wpdb->prepare( "SELECT `messages`.`id`, `messages`.`thread_id`, `messages`.`sender_id`, `messages`.`message`, `messages`.`created_at` FROM `{$meta}` `calls` {$joins} WHERE {$sql} ORDER BY `messages`.`id` DESC LIMIT %d, %d", $offset, self::PER_PAGE ) );
            $calls  = array_map( array( $this, 'call_row' ), (array) $rows );

            $known   = apply_filters( 'better_messages_private_call_charges', null, array_column( $calls, 'id' ) );
            $charges = is_array( $known ) && is_string( $known['name'] ?? null ) ? $known['name'] : '';

            foreach ( $calls as $key => $call ) {
                $paid = '' !== $charges ? $known['calls'][ $call['id'] ] ?? '' : '';

                if ( is_string( $paid ) && '' !== $paid ) {
                    $calls[ $key ]['paid'] = $paid;
                }
            }

            return ( '' !== $charges ? array( 'charges' => $charges ) : array() ) + array(
                'total' => $total,
                'page'  => $page,
                'pages' => (int) ceil( $total / self::PER_PAGE ),
                'calls' => $calls,
                'chargesPoints' => function_exists( 'Better_Messages_Points' ) && null !== Better_Messages_Points()->get_provider(),
            );
        }

        private function call_row( $row ) {
            global $wpdb;

            $message_id = (int) $row->id;
            $thread_id  = (int) $row->thread_id;
            $caller_id  = (int) $row->sender_id;
            $body       = (string) Better_Messages()->encryption->open_message( (string) $row->message, $thread_id );
            $others     = $wpdb->get_col( $wpdb->prepare( 'SELECT `user_id` FROM `' . bm_get_table( 'recipients' ) . '` WHERE `thread_id` = %d AND `user_id` != %d ORDER BY `id` ASC LIMIT 1', $thread_id, $caller_id ) );
            $status     = preg_match( '/(?<![\w-])call-([a-z-]+)/', $body, $match ) ? $match[1] : '';
            $mins       = (int) Better_Messages()->functions->get_message_meta( $message_id, 'mins', true );
            $secs       = (int) Better_Messages()->functions->get_message_meta( $message_id, 'secs', true );
            $charged    = Better_Messages()->functions->get_message_meta( $message_id, 'call_points_charged', true );

            return array(
                'id'        => $message_id,
                'threadId'  => $thread_id,
                'viewLink'  => $this->view_link( $thread_id ),
                'caller'    => $this->person( $caller_id ),
                'callee'    => ! empty( $others ) ? $this->person( (int) $others[0] ) : null,
                'video'     => strpos( $body, 'bm-call-video' ) !== false,
                'status'    => $status,
                'text'      => trim( wp_strip_all_tags( $body ) ),
                'missed'    => (string) Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_missed_call', true ) === '1',
                'seconds'   => $mins * 60 + $secs,
                'points'    => $charged !== '' && $charged !== null && $charged !== false ? (float) $charged : null,
                'at'        => (int) floor( (float) $row->created_at / 10000 ),
                'startedAt' => preg_match( '/(?<![\w-])bm-call-at-(\d+)/', $body, $at ) ? (int) $at[1] : 0,
            );
        }

        private function running_one_to_one( $count = false ) {
            global $wpdb;

            $meta     = bm_get_table( 'meta' );
            $messages = bm_get_table( 'messages' );
            $horizon  = (int) apply_filters( 'better_messages_call_reconcile_horizon', 2 * DAY_IN_SECONDS );
            $from     = $wpdb->prepare( "FROM `{$messages}` `messages`
                INNER JOIN `{$meta}` `calls` ON `calls`.`bm_message_id` = `messages`.`id` AND `calls`.`meta_key` = 'bpbm_call'
                WHERE `messages`.`created_at` >= %d
                  AND `messages`.`message` LIKE %s
                  AND NOT EXISTS ( SELECT 1 FROM `{$meta}` `settled` WHERE `settled`.`bm_message_id` = `messages`.`id` AND `settled`.`meta_key` = 'call_finalized' AND `settled`.`meta_value` NOT IN ( '', '0' ) )",
                ( time() - $horizon ) * 10000,
                '%' . $wpdb->esc_like( 'call-ongoing' ) . '%'
            );

            if ( $count ) {
                return (int) $wpdb->get_var( "SELECT COUNT(*) {$from}" );
            }

            $rows = $wpdb->get_results( "SELECT `messages`.`id`, `messages`.`thread_id`, `messages`.`sender_id`, `messages`.`message`, `messages`.`created_at` {$from} ORDER BY `messages`.`id` DESC LIMIT 50" );

            return array_map( array( $this, 'call_row' ), (array) $rows );
        }

        public function running_calls( WP_REST_Request $request ) {
            return array( 'running' => $this->running_one_to_one() );
        }

        public function running_calls_count( WP_REST_Request $request ) {
            $group = 0;

            if ( function_exists( 'Better_Messages_Group_Calls_Log' ) ) {
                Better_Messages_Group_Calls_Log()->close_ended_soon();
                $group = Better_Messages_Group_Calls_Log()->running_count();
            }

            $one_to_one = $this->running_one_to_one( true );

            return array(
                'running'  => $group + $one_to_one,
                'group'    => $group,
                'oneToOne' => $one_to_one,
            );
        }

        public function members( WP_REST_Request $request ) {
            global $wpdb;

            $index      = bm_get_table( 'users' );
            $recipients = bm_get_table( 'recipients' );
            $page       = $this->page_of( $request );
            $search     = trim( sanitize_text_field( (string) $request->get_param( 'search' ) ) );
            $status     = sanitize_key( (string) $request->get_param( 'status' ) );
            $where      = array( "`members`.`ID` > 0", "EXISTS ( SELECT 1 FROM `{$recipients}` `in` WHERE `in`.`user_id` = `members`.`ID` )" );

            if ( $search !== '' ) {
                $like    = '%' . $wpdb->esc_like( $search ) . '%';
                $where[] = $wpdb->prepare( "( `members`.`display_name` LIKE %s OR `members`.`user_nicename` LIKE %s OR `members`.`ID` IN ( SELECT `ID` FROM `{$wpdb->users}` WHERE `user_email` LIKE %s ) )", $like, $like, $like );
            }

            if ( $status === 'trusted' || $status === 'review' ) {
                $type    = $status === 'trusted' ? 'bypass_moderation' : 'force_moderation';
                $where[] = $wpdb->prepare( 'EXISTS ( SELECT 1 FROM `' . bm_get_table( 'moderation' ) . '` `state` WHERE `state`.`user_id` = `members`.`ID` AND `state`.`thread_id` = 0 AND `state`.`type` = %s AND ( `state`.`expiration` IS NULL OR `state`.`expiration` > NOW() ) )', $type );
            }

            $sql    = implode( ' AND ', $where );
            $total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$index}` `members` WHERE {$sql}" );
            $offset = ( $page - 1 ) * self::PER_PAGE;
            $rows   = $wpdb->get_results( $wpdb->prepare( "
                SELECT `members`.`ID`, `members`.`last_activity`,
                ( SELECT COUNT(*) FROM `" . bm_get_table( 'messages' ) . "` WHERE `sender_id` = `members`.`ID` ) `messages`,
                ( SELECT COUNT(*) FROM `{$recipients}` WHERE `user_id` = `members`.`ID` ) `conversations`
                FROM `{$index}` `members`
                WHERE {$sql}
                ORDER BY `members`.`last_activity` DESC, `members`.`ID` DESC
                LIMIT %d, %d", $offset, self::PER_PAGE ) );

            $members    = array();
            $moderation = Better_Messages_Moderation();
            $spam       = isset( Better_Messages()->anti_spam ) ? Better_Messages()->anti_spam : null;

            foreach ( (array) $rows as $row ) {
                $user_id = (int) $row->ID;
                $user    = get_userdata( $user_id );

                if ( ! $user ) {
                    continue;
                }

                $last   = (string) $row->last_activity;
                $roles  = array();

                foreach ( (array) $user->roles as $role ) {
                    $roles[] = isset( wp_roles()->roles[ $role ] ) ? translate_user_role( wp_roles()->roles[ $role ]['name'] ) : $role;
                }

                $person = $this->person( $user_id );

                $members[] = $person + array(
                    'email'         => (string) $user->user_email,
                    'roles'         => $roles,
                    'messages'      => (int) $row->messages,
                    'conversations' => (int) $row->conversations,
                    'lastActiveAt'  => ( '' === $last || 0 === strpos( $last, '1970' ) ) ? null : wp_date( 'Y-m-d H:i:s', (int) strtotime( $last . ' UTC' ) ),
                    'trusted'       => $moderation->is_user_whitelisted( $user_id ),
                    'underReview'   => $moderation->is_user_blacklisted( $user_id ),
                    'suspended'     => $spam && method_exists( $spam, 'is_suspended' ) ? (bool) $spam->is_suspended( $user_id ) : false,
                    'administrator' => user_can( $user_id, 'bm_can_administrate' ),
                    'profileUrl'    => $person['url'] !== '' ? $person['url'] : (string) get_edit_user_link( $user_id ),
                );
            }

            return array(
                'total'   => $total,
                'page'    => $page,
                'pages'   => (int) ceil( $total / self::PER_PAGE ),
                'members' => $members,
            );
        }
    }

endif;

function Better_Messages_Rest_Api_Administration() {
    return Better_Messages_Rest_Api_Administration::instance();
}
