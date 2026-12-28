<?php
if ( !class_exists( 'Better_Messages_Rest_Api_Conversations' ) ):

    class Better_Messages_Rest_Api_Conversations
    {

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Rest_Api_Conversations();
            }

            return $instance;
        }

        public function __construct(){
            add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
        }

        public function rest_api_init(){
            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/changeSubject', array(
                'methods' => 'POST',
                'callback' => array( $this, 'change_subject' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );
            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/changeMeta', array(
                'methods' => 'POST',
                'callback' => array( $this, 'change_meta' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/mentionsSuggestions', array(
                'methods' => 'POST',
                'callback' => array( $this, 'get_mentions_suggestions' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/clearMessages', array(
                'methods' => 'POST',
                'callback' => array( $this, 'clear_messages' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/erase', array(
                'methods' => 'POST',
                'callback' => array( $this, 'erase_thread' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/removeParticipant', array(
                'methods' => 'POST',
                'callback' => array( $this, 'remove_participant' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/addParticipant', array(
                'methods' => 'POST',
                'callback' => array( $this, 'add_participant' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/searchMessages', array(
                'methods' => 'POST',
                'callback' => array( $this, 'search_messages' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/makeModerator', array(
                'methods' => 'POST',
                'callback' => array( $this, 'make_moderator' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/unmakeModerator', array(
                'methods' => 'POST',
                'callback' => array( $this, 'unmake_moderator' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/leaveThread', array(
                'methods' => 'POST',
                'callback' => array( $this, 'leave_thread' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );

            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/markUnread', array(
                'methods' => 'POST',
                'callback' => array( $this, 'mark_unread' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ) );
        }

        public function mark_unread( WP_REST_Request $request ){
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $thread_id = intval( $request->get_param('id') );

            if( ! Better_Messages()->functions->mark_thread_unread( $thread_id, $user_id ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return array( 'unread' => (int) Better_Messages()->functions->get_user_unread_for_thread( $user_id, $thread_id ) );
        }

        public function leave_thread( WP_REST_Request $request ){
            $user_id = Better_Messages()->functions->get_current_user_id();
            $thread_id = intval($request->get_param('id'));

            $can_leave = Better_Messages()->functions->can_leave( $user_id, $thread_id );

            if( ! $can_leave ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $moderator = Better_Messages()->functions->is_thread_super_moderator( $user_id, $thread_id );

            if( $moderator ){
                $moderators = Better_Messages()->functions->get_moderators( $thread_id );

                $otherModerators = array_diff($moderators, [$user_id]);

                if ( empty($otherModerators) ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are moderator of this conversation, please assign other moderator, before you can leave it', 'Rest API Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }

            }

            return Better_Messages()->functions->remove_participant_from_thread( $thread_id, $user_id );
        }

        public function unmake_moderator( WP_REST_Request $request ){
            $thread_id = intval( $request->get_param('id') );
            $user_id   = intval( $request->get_param('user_id') );

            $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $thread_type === 'chat-room' ){
                if( ! current_user_can('manage_options') ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            }  else if( $thread_type === 'thread'){
                $can_unmake = Better_Messages()->functions->is_thread_super_moderator( Better_Messages()->functions->get_current_user_id(), $thread_id );

                if( ! $can_unmake ){
                    return new WP_Error(
                        'rest_forbidden',
                        _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                        array('status' => rest_authorization_required_code())
                    );
                }
            } else {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            if( ! Better_Messages()->moderation->can_moderate_user( $thread_id, $user_id ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'You can not unmake user moderator if he is not participant of the conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            Better_Messages()->functions->remove_moderator( $thread_id, $user_id );

            return true;
        }

        public function make_moderator( WP_REST_Request $request ){
            $thread_id = intval( $request->get_param('id') );
            $user_id   = intval( $request->get_param('user_id') );

            $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $thread_type === 'chat-room' ) {
                if ( ! current_user_can('manage_options') ) {
                    return new WP_Error(
                        'rest_forbidden',
                        _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                        array('status' => rest_authorization_required_code())
                    );
                }
            } else if( $thread_type === 'thread'){
                $can_make = Better_Messages()->functions->is_thread_super_moderator( Better_Messages()->functions->get_current_user_id(), $thread_id );

                if( ! $can_make ){
                    return new WP_Error(
                        'rest_forbidden',
                        _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                        array('status' => rest_authorization_required_code())
                    );
                }
            } else {
                return new WP_Error(
                    'rest_forbidden',
                    _x('Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages'),
                    array('status' => rest_authorization_required_code())
                );
            }

            if( ! Better_Messages()->moderation->can_moderate_user( $thread_id, $user_id ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'You can not make user moderator if he is not participant of the conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            Better_Messages()->functions->add_moderator( $thread_id, $user_id );

            return true;
        }

        public function add_participant( WP_REST_Request $request ){
            $thread_id = intval( $request->get_param('id') );
            $user_ids = $request->get_param('user_id');

            if( ! $user_ids ) return new WP_Error(
                'rest_forbidden',
                _x( 'Something went wrong', 'Rest API Error', 'bp-better-messages' ),
                array( 'status' => rest_authorization_required_code() )
            );

            if( is_array( $user_ids ) ){
                $user_ids = array_map('intval', $user_ids );
            } else {
                $user_ids = [ intval( $request->get_param('user_id') ) ];
            }

            $can_invite = Better_Messages()->functions->can_invite(Better_Messages()->functions->get_current_user_id(), $thread_id);

            if( ! $can_invite ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to add participants to this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $lock = Better_Messages()->functions->lock( 'thread_participants|' . $thread_id );

            if( $lock === false ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Please try again in a moment.', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 409 )
                );
            }

            try {
                return $this->add_participants( $thread_id, $user_ids );
            } finally {
                Better_Messages()->functions->unlock( $lock );
            }
        }

        private function add_participants( $thread_id, $user_ids ){
            global $wpdb;

            $actor_id = Better_Messages()->functions->get_current_user_id();
            $new_ids  = array();

            foreach( Better_Messages()->functions->new_participant_ids( $user_ids ) as $user_id ){
                if( ! Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true ) ){
                    $new_ids[] = $user_id;
                }
            }

            $limit = Better_Messages()->functions->get_max_participants( $actor_id, $thread_id );

            if( ! empty( $new_ids ) && $limit > 0 && Better_Messages()->functions->get_thread_type( $thread_id ) === 'thread' ){
                $current = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `" . bm_get_table('recipients') . "` WHERE `thread_id` = %d", $thread_id ) );
                $room    = max( 0, $limit - $current );

                if( count( $new_ids ) > $room ){
                    return new WP_Error(
                        'max_participants',
                        $room === 0
                            ? _x( 'This conversation already has the most participants it can have.', 'Rest API Error', 'bp-better-messages' )
                            : sprintf(
                                _nx( 'This conversation can have up to %1$s participants. There is room for %2$s more person.', 'This conversation can have up to %1$s participants. There is room for %2$s more people.', $room, 'Rest API Error', 'bp-better-messages' ),
                                number_format_i18n( $limit ),
                                number_format_i18n( $room )
                            ),
                        array( 'status' => 403 )
                    );
                }
            }

            if( ! empty( $new_ids ) ){
                $add_args = array(
                    'thread_id' => $thread_id,
                    'sender_id' => $actor_id,
                    'user_ids'  => $new_ids,
                );

                $add_errors = array();

                Better_Messages()->functions->before_add_participants_filter( $add_args, $add_errors );

                if( ! empty( $add_errors ) ){
                    return new WP_Error(
                        'participants_refused',
                        wp_strip_all_tags( (string) reset( $add_errors ) ),
                        array( 'status' => 403 )
                    );
                }
            }

            $added   = false;
            $refused = false;

            foreach( $user_ids as $user_id ){
                $is_participant = Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true );

                if( ! $is_participant ) {
                    $add = Better_Messages()->functions->add_participant_to_thread( $thread_id, $user_id );
                    if( $add ) {
                        $added = true;
                    } else {
                        $refused = true;
                    }
                } else if( count( $user_ids ) === 1 ){
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, this user already participating in this conversation', 'Rest API Error', 'bp-better-messages' ),
                        array( 'status' => rest_authorization_required_code() )
                    );
                }
            }

            if( ! $added ){
                return new WP_Error(
                    'rest_forbidden',
                    $refused
                        ? _x( 'Sorry, you are not allowed to add participants to this conversation', 'Rest API Error', 'bp-better-messages' )
                        : _x( 'All selected users are already participating in this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            return $added;
        }

        public function remove_participant( WP_REST_Request $request ){
            $thread_id = intval( $request->get_param('id') );
            $user_id   = intval( $request->get_param('user_id') );

            $isSuperModerator  = Better_Messages_Functions()->is_thread_super_moderator( Better_Messages()->functions->get_current_user_id(), $thread_id );
            $isThreadModerator = Better_Messages()->functions->is_thread_moderator( $thread_id, Better_Messages()->functions->get_current_user_id() );

            if( ! $isSuperModerator && ! $isThreadModerator ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to remove participants from this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $is_participant = Better_Messages()->functions->is_thread_participant( $user_id, $thread_id, true );

            if( ! $is_participant ) {
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, this user is not participant of this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            if( ! $isSuperModerator && Better_Messages_Functions()->is_thread_super_moderator( $user_id, $thread_id ) ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to remove this user from conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $actor_id = (int) Better_Messages()->functions->get_current_user_id();

            if ( isset( Better_Messages()->system_messages ) ) {
                Better_Messages()->system_messages->suppress_user_left( $thread_id, $user_id );
            }

            do_action( 'better_messages_user_kicked', (int) $thread_id, (int) $user_id, $actor_id );

            return Better_Messages()->functions->remove_participant_from_thread( $thread_id, $user_id );
        }

        public function erase_thread( WP_REST_Request $request ){
            $thread_id      = intval($request->get_param('id'));
            $can_erase = BP_Better_Messages()->functions->can_erase_thread( Better_Messages()->functions->get_current_user_id(), $thread_id );

            if( ! $can_erase ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to delete this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $error = Better_Messages()->functions->erase_thread_error( $thread_id );

            if( $error !== '' ){
                return new WP_Error( 'bm_not_erasable', $error, array( 'status' => 409 ) );
            }

            Better_Messages()->functions->erase_thread( $thread_id );
            BP_Better_Messages()->hooks->clean_thread_cache( $thread_id );

            return true;
        }

        public function clear_messages( WP_REST_Request $request ){
            $thread_id      = intval($request->get_param('id'));

            $can_erase = BP_Better_Messages()->functions->can_clear_thread( Better_Messages()->functions->get_current_user_id(), $thread_id );

            if( ! $can_erase ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to delete this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            set_time_limit(0);

            global $wpdb;

            $messages_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . bm_get_table('messages') . " WHERE `thread_id` = %d", $thread_id));

            if( $messages_count > 0 ){
                global $wpdb;

                $message_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM " . bm_get_table('messages') . " WHERE `thread_id` = %d LIMIT 0, 50", $thread_id));

                if( count( $message_ids ) > 0 ){
                    foreach ( $message_ids as $message_id ) {
                        Better_Messages()->functions->delete_message( $message_id, $thread_id, false, 'delete' );
                    }
                }
            }

            $messages_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . bm_get_table('messages') . " WHERE `thread_id` = %d", $thread_id));

            if( $messages_count === 0 ){
                $time = bp_core_current_time();

                $wpdb->query( $wpdb->prepare(
                "UPDATE " . bm_get_table('recipients') . "
                SET unread_count = 0,
                last_read = %s,
                last_delivered = %s
                WHERE thread_id = %d",
                $time, $time, $thread_id ) );

                $wpdb->query( $wpdb->prepare( "DELETE FROM `" . bm_get_table('mentions') . "` WHERE `thread_id` = %d", $thread_id ) );

                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_thread_cleared', $thread_id );

                BP_Better_Messages()->hooks->clean_thread_cache( $thread_id );
            }

            return $messages_count;
        }

        public function get_mentions_suggestions( WP_REST_Request $request ){
            global $wpdb;
            $thread_id      = intval($request->get_param('id'));
            $search_request = sanitize_text_field( $request->get_param('search' ) );
            $search_like    = $wpdb->esc_like( $search_request );
            $search         = '%' . $search_like . '%';

            $query = $wpdb->prepare("
                SELECT `user_index`.`ID`
                FROM `" . bm_get_table('users') . "` as user_index
                INNER JOIN `" . bm_get_table('recipients') . "` recipients
                ON ( `user_index`.`ID` = `recipients`.`user_id`
                    AND `recipients`.`thread_id` = %d
                    AND `recipients`.`user_id` != %d
                    AND `recipients`.`is_deleted` = 0)
                WHERE `user_index`.`display_name` LIKE %s
                   OR `user_index`.`user_nicename` LIKE %s
                ORDER BY CASE
                    WHEN `user_index`.`display_name` LIKE %s THEN 0
                    WHEN `user_index`.`display_name` LIKE %s THEN 1
                    ELSE 2
                END ASC, `user_index`.`display_name` ASC
                LIMIT 0, 50
            ", $thread_id, Better_Messages()->functions->get_current_user_id(), $search, $search, $search_like . '%', '% ' . $search_like . '%' );

            $user_ids = $wpdb->get_col( $query );

            $response = array_values( array_unique( array_map( 'intval', $user_ids ) ) );

            return $response;
        }

        public function change_subject( WP_REST_Request $request ){
            $thread_id  = intval($request->get_param('id'));
            $subject    = $request->get_param('subject');

            $subject = apply_filters( 'better_messages_change_subject_content',
                sanitize_text_field( $subject ),
                $subject, $thread_id
            );

            $can_change = Better_Messages()->functions->is_thread_super_moderator( Better_Messages()->functions->get_current_user_id(), $thread_id );

            if( ! $can_change ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            $subject_args = array(
                'sender_id' => Better_Messages()->functions->get_current_user_id(),
                'thread_id' => $thread_id,
                'subject'   => $subject,
            );

            $subject_errors = array();

            Better_Messages()->functions->before_subject_change_filter( $subject_args, $subject_errors );

            if( ! empty( $subject_errors ) ){
                return new WP_Error(
                    'subject_refused',
                    wp_strip_all_tags( (string) reset( $subject_errors ) ),
                    array( 'status' => 400 )
                );
            }

            Better_Messages()->functions->change_thread_subject( $thread_id, $subject );

            return Better_Messages()->api->get_threads( [ $thread_id ], false, false );
        }

        public function search_messages( WP_REST_Request $request ){
            global $wpdb;

            $thread_id = intval( $request->get_param('id') );
            $search    = trim( sanitize_text_field( $request->get_param('search') ) );

            if( ! Better_Messages()->functions->can_read_chat_messages( $thread_id, Better_Messages()->functions->get_current_user_id() ) ){
                return array( 'results' => array() );
            }

            if( Better_Messages()->hooks->is_view_restricted( Better_Messages()->functions->get_current_user_id() ) ){
                return array( 'results' => array() );
            }

            if( mb_strlen( $search ) < 2 ){
                return array( 'results' => array() );
            }

            $message_ids = $wpdb->get_col( $wpdb->prepare("
                SELECT `id`
                FROM `" . bm_get_table('messages') . "`
                WHERE `thread_id` = %d
                AND   `sender_id` != 0
                AND   `message` LIKE %s
                ORDER BY `id` DESC
                LIMIT 0, 20
            ", $thread_id, '%' . $wpdb->esc_like( $search ) . '%' ) );

            $message_ids = array_map( 'intval', $message_ids );

            if ( Better_Messages()->encryption->searching() ) {
                $message_ids = array_unique( array_merge( $message_ids, array_keys( Better_Messages()->encryption->find_messages( $search, array( $thread_id ), 20, 'AND `sender_id` != 0' ) ) ) );
                rsort( $message_ids );
                $message_ids = array_slice( $message_ids, 0, 20 );
            }

            $message_ids = Better_Messages_Points_Reading::readable( $message_ids, Better_Messages()->functions->get_current_user_id() );

            $return = array( 'results' => $message_ids );

            if( count( $message_ids ) > 0 ){
                $return['update'] = Better_Messages_Rest_Api()->get_messages( null, $message_ids );
            }

            return $return;
        }

        public function change_meta( WP_REST_Request $request ){
            $thread_id  = intval($request->get_param('id'));
            $key   = sanitize_text_field( $request->get_param('key') );
            $value = sanitize_text_field( $request->get_param('value') );

            $can_change = Better_Messages()->functions->is_thread_super_moderator( Better_Messages()->functions->get_current_user_id(), $thread_id );

            if( ! $can_change ){
                return new WP_Error(
                    'rest_forbidden',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => rest_authorization_required_code() )
                );
            }

            switch( $key ){
                case 'allow_invite':
                    Better_Messages()->functions->update_thread_meta( $thread_id, 'allow_invite', $value );
                    do_action( 'better_messages_thread_updated', $thread_id );
                    do_action( 'better_messages_info_changed', $thread_id );
                    break;
                case 'enable_system_messages':
                    $allow_override = isset( Better_Messages()->settings['enableSystemMessagesOverride'] )
                        ? Better_Messages()->settings['enableSystemMessagesOverride']
                        : '1';

                    if ( $allow_override !== '1' ) {
                        return new WP_Error(
                            'rest_forbidden',
                            _x( 'Per-conversation override is disabled by site settings', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 403 )
                        );
                    }

                    if ( ! in_array( $value, array( 'yes', 'no' ), true ) ) {
                        return new WP_Error(
                            'rest_invalid_param',
                            _x( 'Invalid value for enable_system_messages', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 400 )
                        );
                    }

                    Better_Messages()->functions->update_thread_meta( $thread_id, 'enable_system_messages', $value );
                    do_action( 'better_messages_thread_updated', $thread_id );
                    do_action( 'better_messages_info_changed', $thread_id );
                    break;
                default:
                    do_action( 'better_messages_change_thread_meta', $thread_id, $key, $value );
                    break;
            }

            return apply_filters( 'better_messages_thread_meta_change_answer', true, $thread_id, $key, $value );
        }
    }


    function Better_Messages_Rest_Api_Conversations(){
        return Better_Messages_Rest_Api_Conversations::instance();
    }
endif;
