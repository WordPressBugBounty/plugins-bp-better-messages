<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Functions' ) ):

    class Better_Messages_Functions
    {
        private $held_locks = array();

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Functions();
            }

            return $instance;
        }

        public function can_send_message_filter( $allowed, $user_id, $thread_id, $purpose = 'message' ){
            $legacy = apply_filters('bp_better_messages_can_send_message', $allowed, $user_id, $thread_id, $purpose );
            return apply_filters('better_messages_can_send_message', $legacy, $user_id, $thread_id, $purpose );
        }

        public function before_new_thread_filter( &$args, &$errors ){
            do_action_ref_array( 'bp_better_messages_before_new_thread', array( &$args, &$errors ));
            do_action_ref_array( 'better_messages_before_new_thread', array( &$args, &$errors ));
        }

        public function before_message_send_filter( &$args, &$errors ){
            do_action_ref_array( 'bp_better_messages_before_message_send', array( &$args, &$errors ));
            do_action_ref_array( 'better_messages_before_message_send', array( &$args, &$errors ));
        }

        public function before_message_edit_filter( &$args, &$errors ){
            do_action_ref_array( 'better_messages_before_message_edit', array( &$args, &$errors ));
        }

        public function before_subject_change_filter( &$args, &$errors ){
            do_action_ref_array( 'better_messages_before_subject_change', array( &$args, &$errors ));
        }

        public function before_add_participants_filter( &$args, &$errors ){
            do_action_ref_array( 'better_messages_before_add_participants', array( &$args, &$errors ));
        }

        public function get_max_participants( $user_id, $thread_id = 0 ){
            $setting = (int) Better_Messages()->settings['maxParticipants'];

            if( $setting <= 0 ){
                return 0;
            }

            $user_id = (int) $user_id;

            if( $user_id > 0 && user_can( $user_id, 'bm_can_administrate' ) ){
                return 0;
            }

            $limit = (int) apply_filters( 'better_messages_max_participants', max( 2, $setting ), $user_id, (int) $thread_id );

            return $limit > 0 ? max( 2, $limit ) : 0;
        }

        public function new_participant_ids( $user_ids, $exclude = array() ){
            $exclude = array_map( 'intval', (array) $exclude );
            $ids     = array();

            foreach( (array) $user_ids as $user_id ){
                if( ! is_scalar( $user_id ) ){
                    continue;
                }

                $user_id = (int) $user_id;

                if( $user_id === 0 || in_array( $user_id, $exclude, true ) ){
                    continue;
                }

                $ids[ $user_id ] = $user_id;
            }

            return array_values( $ids );
        }

        public function create_conversation_link( int $user_id, string $subject = '', string $message = '', bool $fast_start = false, bool $scrollToContainer = true ): string
        {
            $args = [
              'to' => $user_id
            ];

            if( ! empty($subject) ) {
                $args['subject'] = $subject;
            }

            if( ! empty($message) ) {
                $args['message'] = $message;
            }

            if( $scrollToContainer ) {
                $args['scrollToContainer'] = '';
            }

            if( $fast_start ){
                $args['bm-fast-start'] = '1';
                return add_query_arg($args, Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));
            } else {
                return Better_Messages()->functions->add_hash_arg('new-conversation', $args, Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));
            }
        }

        public function private_message_link(int $user_id ): string
        {
            return $this->create_conversation_link( $user_id, '', '', Better_Messages()->settings['fastStart'] == '1' );
        }

        public function get_user_messages_url( int $user_id, ?int $thread_id = null ): string {
            $link = Better_Messages()->functions->get_link( $user_id );

            if( ! is_string( $link ) || $link === '' ) {
                return '';
            }

            if( $thread_id ) {
                return Better_Messages()->functions->add_hash_arg('conversation/' . $thread_id, [
                    'scrollToContainer' => ''
                ], $link);
            } else {
                return Better_Messages()->functions->add_hash_arg('', [
                    'scrollToContainer' => ''
                ], $link );
            }
        }

        public function reply_reasons( array $reasons ): array
        {
            return array_values( array_map( static function ( $reason ) {
                return is_array( $reason ) ? (string) ( $reason['text'] ?? '' ) : $reason;
            }, $reasons ) );
        }

        public function can_reply_in_conversation($user_id, $thread_id, $purpose = 'message' ): array
        {
            $can_send = $this->can_send_message_filter( Better_Messages()->functions->check_access( $thread_id ), $user_id, $thread_id, $purpose );

            if( $can_send ){
                return [
                    'result' => 'allowed'
                ];
            } else {
                $_errors = [];
                global $bp_better_messages_restrict_send_message;
                if( is_array( $bp_better_messages_restrict_send_message ) && count($bp_better_messages_restrict_send_message) > 0 ){
                    $_errors = $this->reply_reasons( $bp_better_messages_restrict_send_message );
                }

                return [
                    'result' => 'not_allowed',
                    'errors' => $_errors
                ];
            }
        }


        public function can_start_conversation($starter_id, array $recipients = [], $uniqueKey = null, $creating = false ): array
        {
            $args = array(
                'sender_id'     => $starter_id,
                'new_thread'    => true,
                'error_type'    => 'wp_error',
                'append_thread' => false,
                'recipients'    => $recipients,
                'action'        => $creating ? 'start' : 'probe'
            );

            if( $uniqueKey ){
                $args['unique_key'] = $uniqueKey;
                if( Better_Messages()->settings['singleThreadMode'] == '1' ) {
                    remove_action( 'better_messages_before_new_thread', array( Better_Messages_Hooks::instance(), 'disable_start_thread_if_thread_exist' ), 10, 2 );
                }
            }

            Better_Messages()->functions->before_new_thread_filter( $args, $errors );

            if( $uniqueKey ){
                if( Better_Messages()->settings['singleThreadMode'] == '1' ) {
                    add_action( 'better_messages_before_new_thread', array( Better_Messages_Hooks::instance(), 'disable_start_thread_if_thread_exist' ), 10, 2 );
                }
            }

            if( empty( $errors ) ){
                return [
                    'result' => 'new_thread'
                ];
            } else {
                $_errors = [];
                foreach( $errors as $error ){
                    $_errors[] = $error;
                }
                return [
                    'result' => 'not_allowed',
                    'errors' => $_errors
                ];
            }
        }

        public function can_erase_thread( $user_id, $thread_id ){
            $can_erase = false;

            if( user_can( $user_id, 'bm_can_administrate' ) ){
                $can_erase = true;
            }

            return apply_filters( 'bp_better_messages_can_erase_thread', $can_erase, $user_id, $thread_id );
        }

        public function can_clear_thread( $user_id, $thread_id ){
            $can_erase = false;

            if( user_can( $user_id, 'bm_can_administrate' ) ){
                $can_erase = true;
            }

            return apply_filters( 'bp_better_messages_can_clear_thread', $can_erase, $user_id, $thread_id );
        }

        public function can_invite( $user_id, $thread_id ){
            $type = $this->get_thread_type( $thread_id );

            if( $type === 'chat-room' ){
                if( $user_id <= 0 ) return false;

                if( Better_Messages()->network->elsewhere( $thread_id ) ){
                    return Better_Messages()->network->of_thread( $thread_id, function () use ( $user_id, $thread_id ) {
                        return $this->can_invite( $user_id, $thread_id );
                    } );
                }

                $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

                if( ! $chat_id || Better_Messages_Chats()->is_ephemeral_chat( $chat_id ) ){
                    return false;
                }

                if( user_can( $user_id, 'bm_can_administrate' ) ){
                    return apply_filters( 'better_messages_can_invite', true, $user_id, $thread_id );
                }

                if( $this->is_thread_moderator( $thread_id, $user_id ) ){
                    $settings = Better_Messages_Chats()->get_chat_settings( $chat_id );

                    if( $settings['moderators_can_invite'] === '1' ){
                        return apply_filters( 'better_messages_can_invite', true, $user_id, $thread_id );
                    }
                }

                return apply_filters( 'better_messages_can_invite', false, $user_id, $thread_id );
            }

            if( $type === 'group' || $type === 'course' || $type === 'booking' ) return false;
            if( $user_id <= 0 ) return false;

            $participants = $this->get_participants( $thread_id );

            $is_moderator = Better_Messages()->functions->is_thread_super_moderator( $user_id, $thread_id );

            if( count($participants['recipients']) > 1 ) {
                $allow_invite = ( Better_Messages()->functions->get_thread_meta($thread_id, 'allow_invite') === 'yes' );

                if ($is_moderator || $allow_invite) {
                    return apply_filters( 'better_messages_can_invite', true, $user_id, $thread_id );
                }
            }

            if( count($participants['recipients']) === 1 ) {
                $allow_invite = (Better_Messages()->settings['privateThreadInvite'] === '1');

                if ( current_user_can('manage_options') || $is_moderator || $allow_invite ) {
                    return apply_filters( 'better_messages_can_invite', true, $user_id, $thread_id );
                }
            }

            return apply_filters( 'better_messages_can_invite', false, $user_id, $thread_id );
        }


        public function can_leave( $user_id, $thread_id ): bool
        {
            $type = $this->get_thread_type( $thread_id );
            if( $type === 'chat-room' ) return false;
            if( $type === 'group' || $type === 'course' || $type === 'booking' ) return false;

            if( Better_Messages()->settings['allowGroupLeave'] === '1' ) {
                $participants = $this->get_participants( $thread_id );
                if( $participants['count'] > 2 ) {
                    return true;
                }
            }

            return false;
        }

        public function erase_thread_error( $thread_id ){
            return (string) apply_filters( 'better_messages_erase_thread_error', '', (int) $thread_id );
        }

        public function erase_thread( $thread_id ){
            global $wpdb;

            do_action( 'better_messages_before_thread_erased', (int) $thread_id );

            $message_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM " . bm_get_table('messages') . " WHERE `thread_id` = %d", $thread_id));

            if( count( $message_ids ) > 0 ){
                foreach ( $message_ids as $message_id ) {
                    Better_Messages()->functions->delete_message($message_id, $thread_id, false, 'delete');
                }
            }

            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('threadsmeta') . " WHERE `bm_thread_id` = %d", $thread_id));
            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('recipients') . " WHERE `thread_id` = %d", $thread_id));
            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('threads') . " WHERE `id` = %d", $thread_id));
            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('threadsmeta') . " WHERE `bm_thread_id` = %d", $thread_id));

            Better_Messages()->functions->update_thread_meta( $thread_id, 'bm_last_update', Better_Messages()->functions->get_microtime() );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_thread_erased', $thread_id );
        }

        public function clear_thread( $thread_id ){
            set_time_limit(0);

            global $wpdb;

            $message_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM " . bm_get_table('messages') . " WHERE `thread_id` = %d", $thread_id));

            if( count( $message_ids ) > 0 ){
                foreach ( $message_ids as $message_id ) {
                    Better_Messages()->functions->delete_message( $message_id, $thread_id, false, 'delete' );
                }
            }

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
        }

        public function delete_message_files( $message_id, $attachment_ids ){
            foreach( (array) $attachment_ids as $attachment_id ){
                $attachment_id = (int) $attachment_id;

                if ( $attachment_id <= 0 || ! Better_Messages()->network->is_file_of( $attachment_id, $message_id ) ) {
                    continue;
                }

                $message_refs = get_post_meta( $attachment_id, 'bp-better-messages-message-id' );
                if( count( $message_refs ) > 1 ) {
                    delete_post_meta( $attachment_id, 'bp-better-messages-message-id', $message_id );
                } else {
                    $file_path = get_attached_file( $attachment_id );
                    wp_delete_attachment( $attachment_id, true );
                    if ( $file_path ) {
                        Better_Messages()->files->cleanup_empty_directories( $file_path );
                    }
                }
            }
        }

        public function get_message_attachment_ids( $message_id ){
            global $wpdb;

            $message_id = (int) $message_id;
            $listed     = $this->get_message_meta( $message_id, 'attachments', true );
            $candidates = is_array( $listed ) ? array_keys( $listed ) : array();

            foreach ( array( 'bpbm_voice_messages', 'bpbm_video_messages' ) as $meta_key ) {
                $candidates[] = $this->get_message_meta( $message_id, $meta_key, true );
            }

            $candidates = array_values( array_unique( array_filter( array_map( 'intval', $candidates ), function ( $id ) {
                return $id > 0;
            } ) ) );

            if ( $message_id <= 0 || empty( $candidates ) ) {
                return array();
            }

            $placeholders = implode( ',', array_fill( 0, count( $candidates ), '%d' ) );

            return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT `posts`.`ID`
                 FROM `{$wpdb->posts}` `posts`
                 INNER JOIN `{$wpdb->postmeta}` `marker`
                     ON `posts`.`ID` = `marker`.`post_id`
                     AND `marker`.`meta_key` = 'bp-better-messages-attachment'
                     AND `marker`.`meta_value` = '1'
                 INNER JOIN `{$wpdb->postmeta}` `link`
                     ON `posts`.`ID` = `link`.`post_id`
                     AND `link`.`meta_key` = 'bp-better-messages-message-id'
                     AND `link`.`meta_value` = %s
                 WHERE `posts`.`ID` IN ({$placeholders})
                 AND `posts`.`post_type` = 'attachment'
                 AND `posts`.`post_status` IN ('inherit','private')
                 GROUP BY `posts`.`ID`",
                array_merge( array( (string) $message_id ), $candidates )
            ) ) );
        }

        public function delete_message( $message_id, $thread_id = false, $update_thread = true, $deleteMethod = null ){
            global $wpdb;

            if( ! $deleteMethod ) {
                $deleteMethod = Better_Messages()->settings['deleteMethod'];
            }

            $message = new BM_Messages_Message( $message_id );

            if ( (int) $message->sender_id === 0 && is_string( $message->message ) && strpos( $message->message, '<!-- BM-SYSTEM-MESSAGE:' ) === 0 ) {
                $deleteMethod = 'delete';
            }

            do_action( 'better_messages_before_message_delete', $message_id, $thread_id, $deleteMethod );

            Better_Messages()->network->of_files( $message_id, function () use ( $message_id, $deleteMethod ) {
                $attachments = $this->get_message_attachment_ids( $message_id );

                if ( $deleteMethod !== 'replace' ) {
                    $kept        = array_filter( Better_Messages()->moderation->review_copy_files( $message_id ), function ( $attachment_id ) use ( $message_id ) {
                        return Better_Messages()->network->is_file_of( $attachment_id, $message_id );
                    } );
                    $attachments = array_values( array_unique( array_merge( $attachments, $kept ) ) );
                }

                $this->delete_message_files( $message_id, $attachments );
            } );

            if( $deleteMethod === 'replace' ) {
                Better_Messages()->functions->update_message([
                    'sender_id'    => $message->sender_id,
                    'thread_id'    => $thread_id,
                    'message_id'   => $message_id,
                    'content'      => '<!-- BM-DELETED-MESSAGE -->',
                    'send_push'    => false,
                    'mobile_push'  => false,
                    'count_unread' => false
                ]);
            } else {
                $time = Better_Messages()->functions->get_microtime();

                $sql = $wpdb->prepare("UPDATE `" . bm_get_table('recipients') . "`
                SET unread_count = IF(unread_count < 0, unread_count, GREATEST(unread_count - 1, 0)),
                    last_update = %d
                WHERE `thread_id` = %d
                AND `last_read` < ( SELECT date_sent FROM `" . bm_get_table('messages') . "` WHERE `id` = %d )", $time, $thread_id, $message_id );

                $wpdb->query( $sql );

                $sql = $wpdb->prepare("DELETE FROM `" . bm_get_table('messages') . "` WHERE id = %d", $message_id);
                $wpdb->query($sql);
                $sql = $wpdb->prepare("DELETE FROM `" . bm_get_table('meta') . "` WHERE bm_message_id = %d", $message_id);
                $wpdb->query($sql);

                $this->forget_emptied_thread( $message->thread_id );

                do_action('bp_better_messages_message_deleted', $message_id );

                $this->update_message_update_time($message_id, false, true);
            }

            if ( ! empty( $message->is_pending ) && ! empty( $message->temp_id ) ) {
                do_action( 'better_messages_pending_message_removed', $message, $deleteMethod );
            }

            if( $update_thread ){
                do_action( 'better_messages_thread_updated', $thread_id );
            }

            return true;
        }

        public function get_user_unread_for_thread( $user_id, $thread_id ){
            global $wpdb;

            return $wpdb->get_var( $wpdb->prepare("
                SELECT unread_count 
                FROM `" . bm_get_table('recipients') . "`
                WHERE `user_id` = %d 
                AND `thread_id` = %d", $user_id, $thread_id ) );
        }

        public function decrease_unread( $thread_id, $user_ids = [], $decrease_by = 1 ){
            if( ! is_array( $user_ids ) ) {
                return false;
            }

            $user_ids = array_map('intval', $user_ids);

            if( count( $user_ids ) === 0 ){
                return false;
            }

            global $wpdb;

            $time = Better_Messages()->functions->get_microtime();

            $sql = $wpdb->prepare("UPDATE " . bm_get_table('recipients') . "
                SET unread_count = IF(unread_count < 0, unread_count, GREATEST(unread_count - %d, 0)),
                last_update = %d
                WHERE `thread_id` = %d
                AND `user_id` IN (" . implode(',', $user_ids ) . ")
                ", $decrease_by, $time, $thread_id );

            $wpdb->query( $sql );

            return true;
        }

        public function is_thread_super_moderator($user_id, $thread_id, $include_admin = true ){
            if( $include_admin && user_can( $user_id, 'bm_can_administrate') ) {
                return true;
            }

            if( Better_Messages()->network->elsewhere( $thread_id ) ){
                return Better_Messages()->network->of_thread( $thread_id, function () use ( $user_id, $thread_id, $include_admin ) {
                    return $this->is_thread_super_moderator( $user_id, $thread_id, $include_admin );
                } );
            }

            $type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $type === 'group' ) {
                if (function_exists('bp_get_user_groups')) {
                    $group_id = Better_Messages()->functions->get_thread_meta($thread_id, 'group_id');
                    if (!!$group_id) {
                        $user_groups = bp_get_user_groups($user_id, array(
                            'is_admin' => null,
                            'is_mod' => null,
                        ));

                        if (isset($user_groups[$group_id])) {
                            if ($user_groups[$group_id]->is_admin || $user_groups[$group_id]->is_mod) {
                                return true;
                            }
                        }

                        return false;
                    }
                }

                if (class_exists('PeepSoGroupsPlugin')) {
                    $group_id = Better_Messages()->functions->get_thread_meta($thread_id, 'peepso_group_id');
                    if ( !! $group_id ) {
                        return Better_Messages_Peepso_Groups::instance()->user_can_moderate( $group_id, $user_id );
                    }
                }

                if ( class_exists('UM_Groups')) {
                    $group_id = Better_Messages()->functions->get_thread_meta($thread_id, 'um_group_id');
                    if ( !! $group_id ) {
                        return Better_Messages_Ultimate_Member_Groups::instance()->user_can_moderate( $group_id, $user_id );
                    }
                }

                if( class_exists('Better_Messages_Fluent_Community_Spaces') ) {
                    $group_id = Better_Messages()->network->linked_id( $thread_id, 'fluentcommunity_group_id' );
                    if( !! $group_id ){
                        return Better_Messages_Fluent_Community_Spaces::instance()->user_can_moderate( $group_id, $user_id );
                    }
                }

                if( class_exists('Better_Messages_Profile_Grid_Groups') ) {
                    $group_id = Better_Messages()->functions->get_thread_meta($thread_id, 'pg_group_id');
                    if( !! $group_id ){
                        return Better_Messages_Profile_Grid_Groups::instance()->user_can_moderate( $group_id, $user_id );
                    }
                }
            }

            if( $type === 'thread' ) {
                $participants = Better_Messages()->functions->get_participants( $thread_id );

                if( $participants['count'] > 2 ){
                    $moderators = Better_Messages()->functions->get_moderators( $thread_id );

                    if( count( $moderators ) > 0 ){
                        return in_array( intval($user_id), $moderators );
                    } else if ( metadata_exists( 'bm_thread', $thread_id, 'moderators' ) ) {
                        return false;
                    } else if ( ( $stored = $this->get_thread( $thread_id ) ) && $stored->type !== 'thread' ) {
                        return false;
                    } else {
                        global $wpdb;

                        $admin_user = (int) $wpdb->get_var( $wpdb->prepare("
                            SELECT sender_id 
                            FROM `" . bm_get_table('messages') . "` 
                            WHERE `thread_id` = %d 
                            AND   `sender_id` != '0'
                            ORDER BY `" . bm_get_table('messages') . "`.`created_at` ASC
                            LIMIT 0, 1
                        ", $thread_id ));

                        if( $admin_user === 0 ){
                            return false;
                        }

                        Better_Messages()->functions->add_moderator( $thread_id, $admin_user );

                        if( intval($user_id) === $admin_user){
                            return true;
                        }
                    }
                }
            }

            return false;
        }

        public function is_thread_participant( $user_id, $thread_id, $include_deleted = false ){
            global $wpdb;

            if( ! $include_deleted ) {
                $userIsParticipant = (bool)$wpdb->get_var($wpdb->prepare("
                    SELECT COUNT(*) FROM `" . bm_get_table('recipients') . "` 
                    WHERE `user_id` = %d 
                    AND `thread_id` = %d 
                    AND `is_deleted` = '0'
                ", $user_id, $thread_id));
            } else {
                $userIsParticipant = (bool)$wpdb->get_var($wpdb->prepare("
                    SELECT COUNT(*) FROM `" . bm_get_table('recipients') . "` 
                    WHERE `user_id` = %d 
                    AND `thread_id` = %d 
                ", $user_id, $thread_id));
            }

            if( $userIsParticipant ){
                return true;
            }

            return false;
        }

        public function get_thread_subject($thread_id){
            global $wpdb;

            $subject = $wpdb->get_var( $wpdb->prepare( "
                SELECT subject 
                FROM `" . bm_get_table('threads') . "` 
                WHERE `id` = %d 
                LIMIT 0, 1
            ", $thread_id ) );

            $subject = Better_Messages()->encryption->open_subject( $subject, $thread_id );

            return $this->clean_no_subject( wp_unslash( esc_attr( $subject )) );
        }

        public function change_thread_subject($thread_id, $new_subject){
            global $wpdb;

            $old_subject = Better_Messages()->encryption->open_subject( $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM " . bm_get_table('threads') . " WHERE id = %d LIMIT 1", $thread_id ) ), $thread_id );

            $wpdb->update(
                bm_get_table('threads'),
                array( 'subject' => Better_Messages()->encryption->seal_subject( $new_subject, $thread_id ) ),
                array( 'id' => $thread_id ), array( '%s' ), array( '%d' )
            );

            Better_Messages()->encryption->index_subject( $thread_id, $new_subject );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_info_changed', $thread_id );

            if ( (string) $old_subject !== (string) $new_subject ) {
                do_action( 'better_messages_thread_subject_changed', $thread_id, $new_subject, $old_subject );
            }

            return wp_unslash( esc_attr( $new_subject ) );
        }


        public function get_threads($user_id = false )
        {
            if( $user_id === false ) $user_id = Better_Messages()->functions->get_current_user_id();

            $data = Better_Messages()->api->get_threads( [], false, false, true, true, $user_id );

            if( $data['threads'] ) {
                return $data['threads'];
            }

            return [];
        }

        public function get_thread_message_count($thread_id){
            global $wpdb;

            return $wpdb->get_var( $wpdb->prepare( "
            SELECT COUNT(*)
            FROM  " . bm_get_table('messages') . "
            WHERE `thread_id` = %d
            ", $thread_id ) );
        }

        public function get_message( $message_id ){
            global $wpdb;

            return Better_Messages()->encryption->open_row( $wpdb->get_row( $wpdb->prepare( "
            SELECT *
            FROM  " . bm_get_table('messages') . "
            WHERE `id` = %d
            ", $message_id ) ) );
        }

        public function get_valid_reply_to( $value, $thread_id, $new_thread = false ){
            if( $new_thread || (int) $thread_id <= 0 ){
                return 0;
            }

            if( is_int( $value ) ){
                $message_id = $value;
            } else if( is_string( $value ) && $value !== '' && ctype_digit( $value ) ){
                $message_id = (int) $value;
            } else {
                return 0;
            }

            if( $message_id <= 0 ){
                return 0;
            }

            $replied = $this->get_message( $message_id );

            if( ! $replied || (int) $replied->thread_id !== (int) $thread_id ){
                return 0;
            }

            return $message_id;
        }

        public function get_messages( $thread_id, $message = false, $action = 'last_messages', $count = 50 ){
            global $wpdb;

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $pending_sql = user_can( $current_user_id, 'bm_can_administrate' ) ? "" : $wpdb->prepare(" AND ( `messages`.`is_pending` != 1 OR `messages`.`sender_id` = %d ) ", $current_user_id );

            switch ($action){
                case 'last_messages':
                    $query = $wpdb->prepare( "
                    SELECT id, thread_id, sender_id, message, created_at, updated_at, temp_id, is_pending
                    FROM  " . bm_get_table('messages') . " messages
                    WHERE `thread_id` = %d
                    $pending_sql
                    ORDER BY `created_at` DESC
                    LIMIT 0, %d
                    ", $thread_id, $count );
                    break;
                case 'from_message':
                    $query = $wpdb->prepare( "
                    SELECT id, thread_id, sender_id, message, created_at, updated_at, temp_id, is_pending
                    FROM  " . bm_get_table('messages') . " messages
                    WHERE `thread_id` = %d
                    AND   `id` <= %d
                    $pending_sql
                    ORDER BY `created_at` DESC
                    LIMIT 0, %d
                    ", $thread_id, $message, $count );
                    break;
                case 'to_message':
                    $query = $wpdb->prepare( "
                    SELECT id, thread_id, sender_id, message, created_at, updated_at, temp_id, is_pending
                    FROM  " . bm_get_table('messages') . " messages
                    WHERE `thread_id` = %d
                    AND   `id` >= %d
                    $pending_sql
                    ORDER BY `created_at` DESC
                    ", $thread_id, $message );
                    break;
            }

            return Better_Messages()->encryption->open_rows( $wpdb->get_results( $query ) );
        }

        public function is_message_starred( $message_id, $user_id ){
            if( Better_Messages()->settings['disableFavoriteMessages'] === '0' ) {
                $starred = array_flip( (array) $this->get_message_meta( $message_id, 'starred_by_user', false ) );
                return isset( $starred[ $user_id ] );
            } else {
                return false;
            }
        }

        public function get_recipients( $thread_id = 0, $cache = true ) {
            global $wpdb;

            $thread_id = (int) $thread_id;

            $recipients = false;
            if( $cache ){
                $recipients = wp_cache_get( 'bm_thread_recipients_' . $thread_id, 'bm_messages' );

                if ( is_array( $recipients ) && ! empty( $recipients ) ) {
                    $first = current( $recipients );

                    if ( ! is_object( $first ) || ! isset( $first->user_id ) || ! is_int( $first->user_id ) ) {
                        $recipients = false;
                    }
                }
            }

            if ( false === $recipients ) {
                $recipients = array();
                $sql = $wpdb->prepare("
                SELECT `recipients`.*
                FROM " . bm_get_table('recipients') . " `recipients`
                LEFT JOIN " . $wpdb->users . " users
                    ON `users`.`ID` = `recipients`.`user_id`
                WHERE `recipients`.`thread_id` = %d
                AND (  ( `recipients`.`user_id` >= 0 AND `users`.`ID` IS NOT NULL ) OR ( `recipients`.`user_id` < 0 ) )", $thread_id );

                $results    = $wpdb->get_results( $sql );

                foreach ( (array) $results as $recipient ) {
                    $recipients[ $recipient->user_id ] = (object) array_map( 'intval', (array) $recipient );
                }

                wp_cache_set( 'bm_thread_recipients_' . $thread_id, $recipients, 'bm_messages' );
            }

            return apply_filters( 'bm_messages_thread_get_recipients', $recipients, $thread_id );
        }

        public function maybe_sort_participants( $user_ids, $thread_type ){
            if ( ( Better_Messages()->settings['participantsSortBy'] ?? 'join' ) !== 'display_name' ) {
                return $user_ids;
            }

            if ( $thread_type === 'thread' && count( $user_ids ) <= 2 ) {
                return $user_ids;
            }

            return $this->sort_user_ids_by_display_name( $user_ids );
        }

        public function sort_user_ids_by_display_name( $user_ids ){
            $user_ids = array_values( array_map( 'intval', (array) $user_ids ) );

            if ( count( $user_ids ) < 2 ) {
                return $user_ids;
            }

            global $wpdb;

            $ids_in = implode( ',', $user_ids );

            $sorted = $wpdb->get_col( "SELECT `ID` FROM `" . bm_get_table('users') . "` WHERE `ID` IN ({$ids_in}) ORDER BY `display_name` ASC, `ID` ASC" );

            if ( empty( $sorted ) ) {
                return $user_ids;
            }

            $sorted  = array_map( 'intval', $sorted );
            $missing = array_values( array_diff( $user_ids, $sorted ) );

            return array_merge( $sorted, $missing );
        }

        public function get_recipients_ids( int $thread_id, bool $cache = true ): array
        {
            $recipients = $this->get_recipients( $thread_id, $cache );

            if( count ( $recipients ) === 0 ) return [];

            $users_ids = [];
            foreach ( $recipients as $user_id => $_user ){
                $users_ids[] = intval( $user_id );
            }

            return array_unique( $users_ids );
        }

        public function get_participants( $thread_id )
        {
            $current_user_id = Better_Messages()->functions->get_current_user_id();
            $recipients = $this->get_recipients( $thread_id );

            $users = [];
            foreach ( $recipients as $user_id => $_user ){
                $users[ $user_id ] = $user_id;
            }

            $participants = array(
                'recipients' => $users,
                'count'      => count($recipients)
            );

            if( isset( $participants['recipients'][$current_user_id]) ) {
                unset($participants['recipients'][$current_user_id]);
            }

            return $participants;
        }

        public function get_displayed_user_id(){
            $current_user_id = Better_Messages()->functions->get_current_user_id();

            if( doing_action('wp_ajax_buddyboss_theme_get_header_unread_messages') ){
                $user_id = $current_user_id;
            }

            if ( ! isset( $user_id ) || $user_id == false ) {
                $user_id = bp_displayed_user_id();
            }

            if ( ! isset( $user_id ) || $user_id == false ) {
                $user_id = $current_user_id;
            }

            return $user_id;
        }

        private $links_for_members = false;

        public function member_thread_urls( array $user_ids, $thread_id, array $args = array( 'scrollToContainer' => '' ), $room_link = true ): array
        {
            $urls = array();
            $room = $room_link && $thread_id ? Better_Messages()->chats->thread_room_link( $thread_id ) : '';

            $shared = is_numeric( Better_Messages()->settings['chatPage'] ) && Better_Messages()->settings['chatPage'] !== '0' && ! has_filter( 'bp_better_messages_page' );

            foreach ( $this->members_by_language( $user_ids ) as $language => $members ) {
                $language = (string) $language;

                if ( $room !== '' ) {
                    $urls += array_fill_keys( $members, $language !== '' ? (string) apply_filters( 'wpml_permalink', $room, $language ) : $room );
                    continue;
                }

                $urls += $this->in_language( $language, function () use ( $members, $thread_id, $args, $shared ) {
                    $links = array();
                    $link  = null;

                    foreach ( $members as $member ) {
                        if ( null === $link || ! $shared ) {
                            $link = (string) $this->get_link( $member );
                        }

                        $links[ $member ] = $link !== '' && $thread_id ? $this->add_hash_arg( 'conversation/' . (int) $thread_id, $args, $link ) : $link;
                    }

                    return $links;
                } );
            }

            return $urls;
        }

        public function member_thread_url( $user_id, $thread_id, array $args = array( 'scrollToContainer' => '' ), $room_link = true ): string
        {
            $urls = $this->member_thread_urls( array( (int) $user_id ), $thread_id, $args, $room_link );

            return isset( $urls[ (int) $user_id ] ) ? $urls[ (int) $user_id ] : '';
        }

        public function in_member_language( $user_id, callable $make )
        {
            return $this->in_language( (string) key( $this->members_by_language( array( (int) $user_id ) ) ), $make );
        }

        private function in_language( $language, callable $make )
        {
            $language = $this->language_to_switch_to( $language );
            $before   = $this->links_for_members;

            if ( $language !== '' ) {
                do_action( 'wpml_switch_language', $language );
            }

            $this->links_for_members = true;

            try {
                return $make();
            } finally {
                $this->links_for_members = $before;

                if ( $language !== '' ) {
                    do_action( 'wpml_switch_language', null );
                }
            }
        }

        private function members_by_language( array $user_ids ): array
        {
            $user_ids = array_values( array_unique( array_map( 'intval', $user_ids ) ) );

            if ( empty( $user_ids ) || ! has_filter( 'wpml_user_language' ) ) {
                return empty( $user_ids ) ? array() : array( '' => $user_ids );
            }

            cache_users( array_filter( $user_ids, function ( $user_id ) { return $user_id > 0; } ) );

            $default  = apply_filters( 'wpml_default_language', null );
            $switches = is_string( $default ) && $default !== '' && $default !== apply_filters( 'wpml_current_language', null );
            $groups   = array();

            if ( $switches ) {
                do_action( 'wpml_switch_language', $default );
            }

            try {
                foreach ( $user_ids as $user_id ) {
                    $user     = $user_id > 0 ? get_userdata( $user_id ) : false;
                    $language = $user ? apply_filters( 'wpml_user_language', null, $user->user_email ) : '';

                    $groups[ is_string( $language ) ? $language : '' ][] = $user_id;
                }
            } finally {
                if ( $switches ) {
                    do_action( 'wpml_switch_language', null );
                }
            }

            return $groups;
        }

        private function language_to_switch_to( $language ): string
        {
            if ( $language === '' ) {
                return '';
            }

            $page_id = is_numeric( Better_Messages()->settings['chatPage'] ) ? (int) Better_Messages()->settings['chatPage'] : 0;

            if ( $page_id > 0 && get_post_status( (int) apply_filters( 'wpml_object_id', $page_id, 'page', true, $language ) ) !== 'publish' ) {
                $language = apply_filters( 'wpml_default_language', null );
            }

            return is_string( $language ) && $language !== apply_filters( 'wpml_current_language', null ) ? $language : '';
        }

        public function get_link( $user_id = false )
        {
            $for_member = Better_Messages()->notifications->is_sending_notifications() || ( $this->links_for_members && (int) $user_id > 0 );

            if( ! is_user_logged_in() && ! $for_member ) {
                $guest_chat_page_id = Better_Messages()->guests->guest_chat_page_id();
                if( $guest_chat_page_id ) {
                    return get_permalink( $guest_chat_page_id );
                }
                if( ! is_numeric( Better_Messages()->settings['chatPage'] ) || Better_Messages()->settings['chatPage'] === '0' ) {
                    return apply_filters( 'better_messages_login_url', wp_login_url( add_query_arg([]) ) );
                }
            }

            $current_user_id = $this->get_displayed_user_id();

            $slug = Better_Messages()->settings['bpProfileSlug'];

            if ( $user_id == false ) {
                $user_id = $current_user_id;
            }

            $url_overwritten = apply_filters( 'bp_better_messages_page', null, $user_id );

            if( $url_overwritten !== null ){
                return $url_overwritten;
            }

            if( is_user_logged_in() || $for_member ) {
                if (class_exists('AsgarosForum') && Better_Messages()->settings['chatPage'] === 'asgaros-forum') {
                    global $asgarosforum;
                    $link = $asgarosforum->get_link('profile', $user_id) . 'messages/';
                    return $link;
                }

                if (class_exists('WooCommerce') && Better_Messages()->settings['chatPage'] === 'woocommerce') {
                    $woo_slug = Better_Messages()->settings['wooCommerceMessagesSlug'];
                    $link = trailingslashit(get_permalink(get_option('woocommerce_myaccount_page_id'))) . $woo_slug . '/';
                    return $link;
                }

                if ( defined('SUREDASHBOARD_VER') && Better_Messages()->settings['chatPage'] === 'suredash-portal' ) {
                    $community_slug = function_exists('suredash_get_community_slug') ? suredash_get_community_slug() : 'portal';
                    return home_url( '/' . $community_slug . '/messages/' );
                }

                if ( class_exists('LearnPress') && Better_Messages()->settings['chatPage'] === 'learnpress-profile' && function_exists('learn_press_user_profile_link') ) {
                    $profile_url = learn_press_user_profile_link( $user_id, 'messages' );
                    if ( $profile_url && strpos( $profile_url, '//messages' ) === false ) {
                        return $profile_url;
                    }

                    if ( class_exists( '\LearnPress\Models\UserModel' ) ) {
                        $wp_user = get_userdata( $user_id );
                        if ( $wp_user instanceof WP_User ) {
                            $user_model = new \LearnPress\Models\UserModel( $wp_user );
                            if ( method_exists( $user_model, 'generate_pretty_slug' ) ) {
                                $user_model->generate_pretty_slug();
                                $profile_url = learn_press_user_profile_link( $user_id, 'messages' );
                                if ( $profile_url && strpos( $profile_url, '//messages' ) === false ) {
                                    return $profile_url;
                                }
                            }
                        }
                    }
                }

                if ( defined('TUTOR_VERSION') && Better_Messages()->settings['chatPage'] === 'tutor-dashboard' ) {
                    $dashboard_url = tutor_utils()->get_tutor_dashboard_page_permalink( 'messages' );
                    if ( $dashboard_url ) {
                        return $dashboard_url;
                    }
                }

                if ( defined('STM_LMS_VERSION') && Better_Messages()->settings['chatPage'] === 'masterstudy-account' && function_exists('ms_plugin_user_account_url') ) {
                    $account_url = ms_plugin_user_account_url( 'messages' );
                    if ( $account_url ) {
                        return $account_url;
                    }
                }

                if ( defined('ATBDP_VERSION') && Better_Messages()->settings['chatPage'] === 'directorist-dashboard' && class_exists('ATBDP_Permalink') ) {
                    $dashboard_url = ATBDP_Permalink::get_dashboard_page_link();
                    if ( $dashboard_url ) {
                        return trailingslashit( $dashboard_url ) . '#bm_messages';
                    }
                }

                if ( ( defined('RTCL_VERSION') || function_exists('rtcl') ) && Better_Messages()->settings['chatPage'] === 'classified-listing-dashboard' && class_exists('\\Rtcl\\Helpers\\Link') ) {
                    $messages_url = \Rtcl\Helpers\Link::get_account_endpoint_url( 'better-messages' );
                    if ( $messages_url ) {
                        return $messages_url;
                    }
                }

                if ( defined('STM_LISTINGS_V') && Better_Messages()->settings['chatPage'] === 'motors-dashboard' && $user_id > 0 ) {
                    $author_url = apply_filters( 'stm_get_author_link', $user_id );
                    if ( ! $author_url ) {
                        $author_url = get_author_posts_url( $user_id );
                    }
                    if ( $author_url ) {
                        return add_query_arg( 'page', 'better-messages', $author_url );
                    }
                }

                if ( defined('HOUZEZ_THEME_VERSION') && Better_Messages()->settings['chatPage'] === 'houzez-dashboard' && class_exists('Better_Messages_Houzez') ) {
                    $houzez_page_id = Better_Messages_Houzez::instance()->get_live_chat_page_id();
                    if ( $houzez_page_id ) {
                        return get_permalink( $houzez_page_id );
                    }
                }

                if ( defined('RH_TEXT_DOMAIN') && Better_Messages()->settings['chatPage'] === 'realhomes-dashboard' && class_exists('Better_Messages_RealHomes') ) {
                    $realhomes_url = Better_Messages_RealHomes::instance()->get_live_chat_url();
                    if ( $realhomes_url ) {
                        return $realhomes_url;
                    }
                }
            }

            if( is_numeric( Better_Messages()->settings['chatPage'] ) && Better_Messages()->settings['chatPage'] !== '0' ){
                $chat_page_id = (int) Better_Messages()->settings['chatPage'];

                if( ( $this->links_for_members || Better_Messages()->notifications->is_sending_notifications() ) && has_filter( 'wpml_user_language' ) ){
                    $chat_page_id = (int) apply_filters( 'wpml_object_id', $chat_page_id, 'page', true );
                }

                $chat_page_link = get_permalink( $chat_page_id );
                return $chat_page_link ? $chat_page_link : '';
            }

            if( is_user_logged_in() || wp_doing_cron() || $for_member ) {
                if (class_exists('BuddyPress') && $user_id !== $current_user_id) {
                    return $this->bp_core_get_user_domain($user_id) . $slug . '/';
                }

                if ( class_exists('BuddyPress') ) {
                    return $this->bp_core_get_user_domain($user_id) . $slug . '/';
                }
            }

            return '';
        }

        public function bp_core_get_user_domain( $user_id )
        {
            if( function_exists('bp_members_get_user_url') ){
                return trailingslashit( bp_members_get_user_url($user_id) );
            } else {
                return trailingslashit( bp_core_get_user_domain($user_id) );
            }
        }

        public function format_message( $message = '', $message_id = 0, $context = 'stack', $user_id = false )
        {
            global $processedUrls;

            if ( !isset( $processedUrls ) ) $processedUrls = array();

            if ( Better_Messages_Encryption::is_sealed( $message ) ) {
                $stored  = $message_id ? $this->get_message( $message_id ) : null;
                $message = $stored && ! Better_Messages_Encryption::is_sealed( $stored->message ) ? $stored->message : Better_Messages_Encryption::unreadable();
            }

            $message = apply_filters( 'bp_better_messages_pre_format_message', $message, $message_id, $context, $user_id );

            if ( $context == 'site' ) {
                $message = $this->truncate( $message, 100 );
            } else {
            }

            $message = apply_filters( 'bp_better_messages_after_format_message', $message, $message_id, $context, $user_id );

            if ( isset( $processedUrls[ $message_id ] ) && !empty( $processedUrls[ $message_id ] ) ) {
                foreach ( $processedUrls[ $message_id ] as $index => $link ) {
                    $message = str_replace( '%%link_' . ( $index + 1 ) . '%%', $link, $message );
                }
            }

            return $this->clean_string( $message );
        }

        public function filter_message_content( $content ){
            $overwrite = apply_filters('better_messages_filter_message_content_overwrite', '', $content );

            if( $overwrite !== '' ) {
                return $overwrite;
            }

            $content = str_replace(['<br/>', '<br />'], '<br>', $content);

            $allowed_tags = [
                'p', 'b', 'i', 'u', 'strong', 'br', 'strike', 'sub', 'sup', 'span'
            ];

            $content = $this->strip_all_tags( $content, $allowed_tags );


            $allowed_tags = [
                'p', 'b', 'i', 'u', 'strong', 'br', 'strike', 'sub', 'sup'
            ];

            if (substr($content, 0, strlen('<p>')) == '<p>') {
                $content = substr($content, strlen('<p>'));
            }

            if (substr($content, 0 - strlen('</p>') ) == '</p>') {
                $content = substr($content, 0, 0 - strlen('</p>'));
            }

            $content = str_replace(array(' style=""', ' style=\"\"'), '', $content);
            $content = esc_textarea( str_replace('<br>', "\n", $content) );

            foreach( $allowed_tags as $tag ){
                $content = str_replace("&lt;".$tag."&gt;", "<".$tag.">",  $content);
                $content = str_replace("&lt;/".$tag."&gt;", "</".$tag.">", $content);
            }


            $content = trim(str_replace(array("&nbsp;", '&amp;nbsp;'), " ", $content));

            return $content;
        }

        public function markdown_to_plain_text( $text ) {
            static $converted = array();

            $text = (string) $text;

            if ( $text === '' || strlen( $text ) > 20000 ) {
                return $text;
            }

            if ( isset( $converted[ $text ] ) ) {
                return $converted[ $text ];
            }

            $lines = preg_split( "/\r\n|\r|\n/", $text );
            $out   = array();
            $fence = false;

            foreach ( $lines as $line ) {
                if ( preg_match( '/^ {0,3}(`{3,}|~{3,})/', $line ) ) {
                    $fence = ! $fence;
                    continue;
                }

                if ( $fence || strlen( $line ) > 2000 ) {
                    $out[] = $line;
                    continue;
                }

                $line = preg_replace( '/^( {0,3})#{1,6} +(.*?)(?: +#+ *)?$/', '$1$2', $line );
                $line = preg_replace( '/^ {0,3}> ?/', '', $line );

                $line = preg_replace_callback( '/(!?)\[((?:\\\\.|[^\\\\\]])*)\]\(\s*<?([^\s)>]+)>?\s*\)/', function ( $match ) {
                    $label = trim( preg_replace( '/\\\\([\\\\\[\]])/', '$1', $match[2] ) );
                    $href  = $match[3];

                    if ( $match[1] === '!' ) {
                        return $label;
                    }

                    $shown = preg_match( '/^(mailto|tel):/i', $href ) ? preg_replace( '/^(mailto|tel):/i', '', $href ) : $href;

                    if ( $label === '' || $label === $href || $label === $shown || 'https://' . $label === $href || 'http://' . $label === $href ) {
                        return $shown;
                    }

                    return $label . ' (' . $shown . ')';
                }, $line );

                $urls = array();
                $line = preg_replace_callback( '#(?:https?://|mailto:|tel:)[^\s()<>]+#i', function ( $match ) use ( &$urls ) {
                    $urls[] = $match[0];
                    return "\x1A" . ( count( $urls ) - 1 ) . "\x1A";
                }, $line );

                $line = preg_replace( '/`([^`]+)`/', '$1', $line );

                $plain = preg_replace( '/(\*{1,3}|~~)(?=\S)(.*?\S)\1/u', '$2', $line );
                if ( $plain !== null ) {
                    $line = $plain;
                }

                $plain = preg_replace( '/(^|[^\p{L}\p{N}_])(_{1,3})(?=\S)(.*?\S)\2(?![\p{L}\p{N}_])/u', '$1$3', $line );
                if ( $plain !== null ) {
                    $line = $plain;
                }

                $line = preg_replace_callback( '/\x1A(\d+)\x1A/', function ( $match ) use ( $urls ) {
                    return isset( $urls[ (int) $match[1] ] ) ? $urls[ (int) $match[1] ] : '';
                }, $line );

                $out[] = $line;
            }

            if ( count( $converted ) >= 20 ) {
                $converted = array();
            }

            $converted[ $text ] = implode( "\n", $out );

            return $converted[ $text ];
        }

        public function message_text_length( $content ) {
            $text = html_entity_decode( (string) $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $text = trim( wp_strip_all_tags( $text ) );

            if ( $text === '' ) {
                return 0;
            }

            if ( function_exists( 'grapheme_strlen' ) ) {
                $length = grapheme_strlen( $text );
                if ( $length !== false && $length !== null ) {
                    return $length;
                }
            }

            return mb_strlen( $text );
        }


        function truncate( $text, $length ) {
            $is_sticker  = ( strpos( $text, '<span class="bm-sticker">', 0 ) === 0 || strpos( $text, '<span class="bpbm-sticker">', 0 ) === 0 );
            $file_icon   = strpos( $text, '<i class="fas fa-file">' );
            $is_file     = $file_icon !== false;
            $bottom_html = false;

            if( $is_file ){
                $bottom_html = substr($text, $file_icon, strlen( $text ) - $file_icon );
                $text = substr($text, 0, $file_icon );
            }

            if( ! $is_sticker && ! $is_file ) {
                $text = strip_tags($text);
            }

            $length = abs( (int) $length );

            if(strlen($text) > $length) {
                $text = preg_replace("/^(.{1,$length})(\s.*|$)/s", '\\1...', $text);
            }

            if( $bottom_html !== false ) {
                if( strlen(trim($text)) > 0 ) {
                    $text .= "<br><br>";
                }
                $text .= $bottom_html;
            }

            return($text);
        }

        public function get_thread_count( $thread_id, $user_id )
        {
            global $wpdb, $bp;

            return $wpdb->get_var( $wpdb->prepare( "
            SELECT unread_count
            FROM   " . bm_get_table('recipients') . "
            WHERE  `thread_id` = %d
            AND    `user_id`   = %d
            ", $thread_id, $user_id ) );
        }

        public function get_name($user_id){
            if( $user_id >= 0 ) {
                $user = get_userdata($user_id);

                if (is_object($user)) {
                    $name = (!empty($user->fullname)) ? $user->fullname : $user->display_name;
                } else {
                    $name = __('Deleted User', 'bp-better-messages');
                    $user_id = 0;
                }

                return $this->sanitize_display_name( apply_filters( 'bp_better_messages_display_name', $name, $user_id ) );
            } else {
                return $this->sanitize_display_name( apply_filters( 'better_messages_guest_display_name', "", $user_id ) );
            }
        }

        public function display_name_allowed_html(){
            $global = array(
                'class'  => true,
                'id'     => true,
                'title'  => true,
                'style'  => true,
                'dir'    => true,
                'lang'   => true,
                'role'   => true,
                'data-*' => true,
                'aria-*' => true,
            );

            $allowed = array(
                'img'    => array_merge( $global, array( 'src' => true, 'srcset' => true, 'sizes' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true ) ),
                'a'      => array_merge( $global, array( 'href' => true, 'target' => true, 'rel' => true ) ),
                'abbr'   => $global,
                'b'      => $global,
                'bdi'    => $global,
                'br'     => array(),
                'em'     => $global,
                'i'      => $global,
                'mark'   => $global,
                's'      => $global,
                'small'  => $global,
                'span'   => $global,
                'strong' => $global,
                'sub'    => $global,
                'sup'    => $global,
                'u'      => $global,
            );

            return apply_filters( 'better_messages_display_name_allowed_html', $allowed );
        }

        private function display_name_attribute_allowed( $allowed_for_tag, $attribute ){
            $attribute = strtolower( $attribute );

            if( strpos( $attribute, 'on' ) === 0 ) return false;
            if( $attribute === 'srcdoc' || $attribute === 'formaction' ) return false;

            if( ! empty( $allowed_for_tag[ $attribute ] ) ) return true;

            foreach( $allowed_for_tag as $pattern => $enabled ){
                if( empty( $enabled ) ) continue;
                if( substr( $pattern, -1 ) !== '*' ) continue;
                if( strpos( $attribute, substr( $pattern, 0, -1 ) ) === 0 ) return true;
            }

            return false;
        }

        private static $display_name_cache = array();

        private static $display_name_dropped_tags = array(
            'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
            'template', 'noscript', 'svg', 'math', 'link', 'meta', 'base', 'title',
            'form', 'input', 'textarea', 'select', 'button', 'option',
            'audio', 'video', 'source', 'track', 'canvas', 'portal', 'dialog',
        );

        private static $display_name_control_classes = array(
            'bm-pm-button', 'bpbm-pm-button', 'bm-lc-button', 'bm-self-button',
        );

        private function strip_display_name_controls( $html ){
            if( stripos( $html, 'class' ) === false ) return $html;

            return preg_replace_callback( '/(\sclass\s*=\s*)(["\'])(.*?)\2/is', function( $match ){
                $tokens = preg_split( '/\s+/', trim( $match[3] ) );
                $kept   = array();

                foreach( $tokens as $token ){
                    if( $token === '' ) continue;
                    if( in_array( strtolower( $token ), self::$display_name_control_classes, true ) ) continue;
                    $kept[] = $token;
                }

                if( empty( $kept ) ) return '';

                return $match[1] . $match[2] . implode( ' ', $kept ) . $match[2];
            }, $html );
        }

        public function sanitize_display_name( $name ){
            $name = (string) $name;

            if( $name === '' ) return '';

            $key = md5( $name );

            if( isset( self::$display_name_cache[ $key ] ) ){
                return self::$display_name_cache[ $key ];
            }

            $result = $this->strip_display_name_controls( $this->build_sanitized_display_name( $name ) );

            if( count( self::$display_name_cache ) > 500 ){
                self::$display_name_cache = array();
            }

            self::$display_name_cache[ $key ] = $result;

            return $result;
        }

        public function json_attribute( $data, $as_typed = false ){
            if( $as_typed ){
                $data = map_deep( $data, static function( $value ){
                    return is_string( $value ) ? wp_specialchars_decode( $value, ENT_QUOTES ) : $value;
                } );
            }

            return esc_attr( (string) wp_json_encode( $data, JSON_HEX_AMP ) );
        }

        private function build_sanitized_display_name( $name ){
            for( $pass = 0; $pass < 5; $pass ++ ){
                $decoded = html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                if( $decoded === $name ) break;
                $name = $decoded;
            }

            if( strpos( $name, '<' ) === false ){
                return esc_html( $name );
            }

            $name = preg_replace( '#<(?![a-zA-Z!?]|/[a-zA-Z])#', '&lt;', $name );

            $allowed = $this->display_name_allowed_html();

            if( ! class_exists( 'DOMDocument' ) ){
                return wp_kses( $name, $allowed );
            }

            $document = new DOMDocument();
            $internal = libxml_use_internal_errors( true );

            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"?><html><body>' . $name . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );

            libxml_clear_errors();
            libxml_use_internal_errors( $internal );

            $body = $loaded ? $document->getElementsByTagName( 'body' )->item( 0 ) : null;

            if( ! $body ){
                return wp_kses( $name, $allowed );
            }

            $surviving = array();

            $this->scrub_display_name_node( $body, $allowed, $surviving );

            $html = '';

            foreach( $body->childNodes as $child ){
                $html .= $document->saveHTML( $child );
            }

            foreach( $surviving as $tag => $attributes ){
                $allowed[ $tag ] = isset( $allowed[ $tag ] ) ? array_merge( $allowed[ $tag ], $attributes ) : $attributes;
            }

            return wp_kses( $html, $allowed );
        }

        private function scrub_display_name_node( $node, $allowed, &$surviving ){
            $children = array();

            foreach( $node->childNodes as $child ){
                $children[] = $child;
            }

            foreach( $children as $child ){
                if( $child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE ){
                    $node->removeChild( $child );
                    continue;
                }

                if( $child->nodeType !== XML_ELEMENT_NODE ) continue;

                $tag = strtolower( $child->nodeName );

                if( in_array( $tag, self::$display_name_dropped_tags, true ) ){
                    $node->removeChild( $child );
                    continue;
                }

                if( ! isset( $allowed[ $tag ] ) ){
                    $this->scrub_display_name_node( $child, $allowed, $surviving );

                    while( $child->firstChild ){
                        $node->insertBefore( $child->firstChild, $child );
                    }

                    $node->removeChild( $child );
                    continue;
                }

                $names = array();

                foreach( $child->attributes as $attribute ){
                    $names[] = $attribute->nodeName;
                }

                foreach( $names as $attribute_name ){
                    if( ! $this->display_name_attribute_allowed( $allowed[ $tag ], $attribute_name ) ){
                        $child->removeAttribute( $attribute_name );
                        continue;
                    }

                    $surviving[ $tag ][ strtolower( $attribute_name ) ] = true;
                }

                $this->scrub_display_name_node( $child, $allowed, $surviving );
            }
        }

        public function get_plain_name( $user_id ){
            $user = $this->rest_user_item( $user_id, false );
            $name = isset( $user['name'] ) ? (string) $user['name'] : '';
            $name = wp_strip_all_tags( $name );
            $name = wp_strip_all_tags( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            $name = preg_replace( '/\s+/u', ' ', $name );

            return trim( $name );
        }


        public function get_rest_avatar($user_id){
            $user = Better_Messages()->functions->rest_user_item( $user_id );

            if( ! $user || ! $user['avatar'] ){
                return $this->own_address( Better_Messages()->url . 'assets/images/avatar.png' );
            }

            return $user['avatar'];
        }

        public function avatar_url( $url ){
            if( ! is_string( $url ) || $url === '' ){
                return $url;
            }

            $url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );

            if( strpos( $url, '//' ) === 0 ){
                $url = 'https://' . substr( $url, 2 );
            }

            return $this->own_address( $url );
        }

        public function own_address( $url ){
            if( ! is_string( $url ) || stripos( $url, 'http://' ) !== 0 || is_ssl() ){
                return $url;
            }

            $home = wp_parse_url( home_url() );

            if( ! isset( $home['scheme'], $home['host'] ) || $home['scheme'] !== 'https' || strcasecmp( $home['host'], (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== 0 ){
                return $url;
            }

            return set_url_scheme( $url, 'https' );
        }

        public function get_avatar($user_id, $size, $args = array()){
            if( $size === 0 ) return '';

            if( ! Better_Messages()->functions->show_avatars() ) {
                return $this->own_address( Better_Messages()->url . 'assets/images/avatar.png' );
            }

            $user = get_userdata($user_id);

            if ( is_object( $user ) ) {
                $fullname = (!empty($user->fullname)) ? $user->fullname : $user->display_name;
            } else {
                $fullname = __('Deleted User', 'bp-better-messages');
            }

            $_user_id = ( is_object( $user ) ) ? $user->ID : 0;

            $defaults = array(
                'type'   => 'full',
                'width'  => $size,
                'height' => $size,
                'class'  => 'avatar',
                'html'   => true,
                'id'     => false,
                'alt'    => sprintf( __( 'Profile picture of %s', 'bp-better-messages' ), $fullname )
            );

            $r = wp_parse_args( $args, $defaults );
            $r['class'] .= ' bm-avatar-user-id-' . $_user_id;

            extract( $r, EXTR_SKIP );

            $email = ( is_object( $user ) ) ? $user->user_email : '';

            $extra_attr = apply_filters('bp_better_messages_avatar_extra_attr', ' data-size="' . $size . '" data-user-id="' . $_user_id . '"', $_user_id, $size );

            $avatar = apply_filters( 'bp_get_member_avatar',
                bp_core_fetch_avatar(
                    array(
                        'item_id' => $_user_id,
                        'type' => $type,
                        'alt' => $alt,
                        'css_id' => $id,
                        'class' => $class,
                        'width' => $width,
                        'height' => $height,
                        'email' => $email,
                        'html'  => $html,
                        'extra_attr' => $extra_attr
                    )
            ), $r );

            if( $r['html'] !== true ){
                return $this->avatar_url( $avatar );
            }

            if( strpos($avatar, '//', 0) === 0 ){
                $avatar = 'https://' . substr( $avatar, 2 );
            }

            return str_replace('src="//', 'src="https://', $avatar);
        }


        public function is_user_participant(int $thread_id, int $user_id ): bool
        {
            if( ! $this->is_conversation_exists( $thread_id ) || ! $this->is_user_exists( $user_id ) ){
                return false;
            }

            global $wpdb;

            return (bool) $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) FROM `" . bm_get_table('recipients') . "` 
            WHERE `user_id` = %d 
            AND `thread_id` = %d
            ", $user_id, $thread_id));
        }

        public function add_participant_to_thread( int $thread_id, int $user_id, string $context = '' ): bool
        {
            if( ! $this->is_conversation_exists( $thread_id ) || ! $this->is_user_exists( $user_id ) ){
                return false;
            }

            if ( $user_id < 0 && class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id ) ) {
                if ( isset( Better_Messages()->ai ) && Better_Messages()->ai->get_bot_id_from_user( $user_id ) ) {
                    return false;
                }
            }

            global $wpdb;

            $added = $this->with_lock( 'thread_participants|' . $thread_id, function () use ( $wpdb, $thread_id, $user_id, $context ) {
                if( $this->is_user_participant( $thread_id, $user_id ) ) {
                    return false;
                }

                if( ! apply_filters( 'better_messages_can_add_participant', true, $thread_id, $user_id, $context ) ) {
                    return false;
                }

                return (bool) $wpdb->insert(
                    bm_get_table('recipients'),
                    array(
                        'user_id' => $user_id,
                        'thread_id' => $thread_id,
                        'unread_count' => 0,
                        'is_deleted' => 0
                    )
                );
            } );

            if( $added ) {
                do_action('better_messages_thread_updated', $thread_id);
                do_action('better_messages_info_changed', $thread_id, [ $user_id ], [ 'added' => [ $user_id ] ] );
                do_action('better_messages_participant_added', $thread_id, $user_id, $context );
                return true;
            }

            return false;
        }

        public function remove_participant_from_thread(int $thread_id, int $user_id ): bool
        {
            if( ! $this->is_conversation_exists( $thread_id ) || ! $this->is_user_exists( $user_id ) ){
                return false;
            }

            $userIsParticipant = $this->is_user_participant( $thread_id, $user_id );
            if( ! $userIsParticipant ) return false;

            global $wpdb;

            $result = $this->with_lock( 'thread_participants|' . $thread_id, function () use ( $wpdb, $thread_id, $user_id ) {
                for ( $try = 1; ; $try++ ) {
                    $deleted = $wpdb->delete(
                        bm_get_table('recipients'),
                        array(
                            'user_id' => $user_id,
                            'thread_id' => $thread_id
                        ),
                        array( '%d', '%d' )
                    );

                    if ( $deleted !== false || $try >= 3 || stripos( $wpdb->last_error, 'deadlock' ) === false ) {
                        return $deleted;
                    }

                    usleep( 50000 );
                }
            } );

            if( $result ) {
                do_action('better_messages_thread_updated', $thread_id);
                do_action('better_messages_info_changed', $thread_id, [], [ 'removed' => [ $user_id ] ] );
                do_action('better_messages_participant_removed', $thread_id, $user_id );
                return true;
            }

            return false;
        }

        public function find_existing_threads( $from, $to, $exclude_deleted = null ){
            global $wpdb;

            $query_exclude = "SELECT 
            group_concat(meta_value) as thread_id 
            FROM `{$wpdb->postmeta}` as `postmeta`
            RIGHT JOIN `{$wpdb->posts}` as `posts`
            ON `posts`.`ID` = `postmeta`.`post_id`
            WHERE `posts`.`post_type` = 'bpbm-bulk-report'
            AND `postmeta`.`meta_key` = 'thread_ids'
            AND `postmeta`.`meta_value` REGEXP '^[0-9]+$'";

            $threads_excluded = $wpdb->get_var($query_exclude);

            if ($threads_excluded !== null) {
                $threads_excluded = rtrim($threads_excluded, ',');
            }

            if (empty($threads_excluded)) {
                $threads_excluded = '0';
            }

            if( $exclude_deleted === null ){
                $exclude_deleted = Better_Messages()->settings['deletedBehaviour'] !== 'include';
            }

            $exclude_deleted_sql = '';
            if( $exclude_deleted ) $exclude_deleted_sql = 'AND recipients.is_deleted = 0';

            $exclude_e2e_join = '';
            $exclude_e2e_where = '';
            if ( Better_Messages()->settings['e2eEncryption'] !== '1' ) {
                $exclude_e2e_join  = "LEFT JOIN " . bm_get_table('threadsmeta') . " e2emeta ON ( e2emeta.`bm_thread_id` = threads.`id` AND e2emeta.meta_key = 'bm_e2e' )";
                $exclude_e2e_where = "AND e2emeta.`meta_value` IS NULL";
            }

            $threads_between_users = $wpdb->prepare("
            SELECT recipients.thread_id
            FROM " . bm_get_table('recipients') . " as recipients
            INNER JOIN " . bm_get_table('threads') . " as threads
                ON recipients.thread_id = threads.id
            LEFT JOIN " . bm_get_table('threadsmeta') . " threadsmeta ON
                ( threadsmeta.`bm_thread_id` = threads.`id` AND threadsmeta.meta_key = 'unique_tag' )
            {$exclude_e2e_join}
            WHERE recipients.user_id IN (%d, %d)
            {$exclude_deleted_sql}
            AND threads.type = 'thread'
            AND `threadsmeta`.`meta_value` IS NULL
            {$exclude_e2e_where}
            AND threads.id NOT IN (" . $threads_excluded . ")
            AND NOT EXISTS (
                SELECT 1
                FROM " . bm_get_table('bulk_job_threads') . " AS bjt
                INNER JOIN " . bm_get_table('bulk_jobs') . " AS bj ON bj.id = bjt.job_id
                WHERE bjt.thread_id = threads.id
                AND bj.disable_reply = 1
            )
            GROUP BY recipients.thread_id
            HAVING COUNT(recipients.thread_id) = 2", $from, $to);

            $query = "SELECT thread_id, COUNT(*) as count
                FROM " . bm_get_table('recipients') . "
                WHERE " . bm_get_table('recipients') . ".thread_id IN ({$threads_between_users})
                GROUP BY thread_id
                HAVING count = 2";

            $threads = $wpdb->get_results($query);

            $thread_ids = [];

            if( count($threads) > 0 ){
                foreach ( $threads as $thread ){
                    $thread_ids[] = intval( $thread->thread_id );
                }

                if( ! $exclude_deleted ){
                    $sql = $wpdb->prepare("SELECT thread_id
                    FROM " . bm_get_table('recipients') . " as recipients
                    WHERE recipients.thread_id IN (" . implode( ',', $thread_ids ) . ")
                    AND user_id = %d
                    ORDER BY is_deleted ASC", $from);

                    $thread_ids = $wpdb->get_col( $sql );
                }
            }

            return $thread_ids;
        }

        public function get_private_conversation_id( int $to, ?int $from = null, bool $create = true, string $subject = '', $uniqueKey = null): array{
            if( ! $create ) {
                return $this->find_or_create_private_conversation( $to, $from, $create, $subject, $uniqueKey );
            }

            $pair = array( $to, (int) ( $from ?: $this->get_current_user_id() ) );
            sort( $pair );

            return $this->with_lock( 'private_conversation|' . implode( '|', $pair ) . '|' . (string) $uniqueKey, function () use ( $to, $from, $create, $subject, $uniqueKey ) {
                return $this->find_or_create_private_conversation( $to, $from, $create, $subject, $uniqueKey );
            } );
        }

        private function find_or_create_private_conversation( int $to, ?int $from, bool $create, string $subject, $uniqueKey ): array{
            if( ! Better_Messages()->functions->is_user_authorized() ) {
                return [
                    'result' => 'not_allowed',
                    'errors' => [ _x('Error while creating new conversation', 'Rest API Error', 'bp-better-messages') ]
                ];
            }

            if( ! Better_Messages()->functions->is_user_exists( $to ) ) {
                return [
                    'result' => 'not_allowed',
                    'errors' => [ _x('User does not exists', 'Rest API Error', 'bp-better-messages') ]
                ];
            }

            if( ! $from ) $from = Better_Messages()->functions->get_current_user_id();

            if( $from === $to ) {
                return [
                    'result' => 'not_allowed',
                    'errors' => [ _x('You can not start a conversation with yourself', 'Shortcode error', 'bp-better-messages') ]
                ];
            }

            if( ! $uniqueKey ){
                $existing_threads = $this->find_existing_threads( $from, $to );

                if( count( $existing_threads ) > 0 ){
                    return [
                        'result'    => 'thread_found',
                        'thread_id' => (int) $existing_threads[0]
                    ];
                }
            }

            $creating  = $create && ( ! $uniqueKey || ! $this->find_unique_conversation_id( [ $from, $to ], $uniqueKey ) );
            $can_start = $this->can_start_conversation( $from, [ $to ], $uniqueKey, $creating );

            if( $can_start['result'] === 'new_thread' && $create ){
                if( ! $uniqueKey ){
                    $new_thread_id = $this->create_new_conversation( [ $from, $to ], $subject );
                } else {
                    $new_thread_id = $this->get_unique_conversation_id( [ $from, $to ], $uniqueKey, $subject );
                }

                if( ! $new_thread_id ){
                    return [
                        'result' => 'not_allowed',
                        'errors' => [ _x('Error while creating new conversation', 'Rest API Error', 'bp-better-messages') ]
                    ];
                }

                return [
                    'result'    => $uniqueKey && ! $this->unique_conversation_created ? 'thread_found' : 'thread_created',
                    'thread_id' => (int) $new_thread_id
                ];
            }

            return $can_start;
        }

        public function get_pm_thread_id( int $to, ?int $from = null, bool $create = true, string $subject = '' ): array
        {
            return $this->get_private_conversation_id( $to, $from, $create, $subject );
        }


        public function get_unique_pm_thread_id( string $uniqueKey, int $to, ?int $from = null, bool $create = true, string $subject = '' ): array
        {
            return $this->get_private_conversation_id( $to, $from, $create, $subject, $uniqueKey );
        }


        public function is_file_for_new_conversation( $attachment_id, $user_id ){
            $attachment_id = (int) $attachment_id;

            return ! empty( get_post_meta( $attachment_id, 'bp-better-messages-attachment', true ) )
                && 0 === (int) get_post_meta( $attachment_id, 'bp-better-messages-thread-id', true )
                && (int) get_post_meta( $attachment_id, 'bp-better-messages-uploader-user-id', true ) === (int) $user_id
                && empty( get_post_meta( $attachment_id, 'bp-better-messages-message-id', true ) );
        }

        public function create_new_conversation( array $user_ids, string $subject = '' ){
            if( ! is_array( $user_ids ) || count( $user_ids ) === 0 ){
                return false;
            }

            global $wpdb;

            $seal_subject = Better_Messages()->encryption->on() && '' !== trim( $subject );

            if( ! $wpdb->insert( bm_get_table('threads'), [ 'type' => 'thread', 'subject' => $seal_subject ? '' : trim($subject) ], [ '%s', '%s' ] ) ){
                return false;
            }

            $new_thread_id = (int) $wpdb->insert_id;

            if ( $seal_subject ) {
                $wpdb->update( bm_get_table('threads'), [ 'subject' => Better_Messages()->encryption->seal_subject( trim( $subject ), $new_thread_id ) ], [ 'id' => $new_thread_id ], [ '%s' ], [ '%d' ] );
                Better_Messages()->encryption->index_subject( $new_thread_id, trim( $subject ) );
            }

            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('threadsmeta') . " WHERE `bm_thread_id` = %d", $new_thread_id));
            $wpdb->query($wpdb->prepare("DELETE FROM " . bm_get_table('recipients') . " WHERE `thread_id` = %d", $new_thread_id));

            foreach( $user_ids as $user_id ) {
                $wpdb->insert(bm_get_table('recipients'), [
                    'user_id'   =>  $user_id,
                    'thread_id' => $new_thread_id
                ], ['%d', '%d'] );
            }

            if( ! apply_filters( 'better_messages_new_conversation_ready', true, $new_thread_id, $user_ids ) ){
                $this->erase_thread( $new_thread_id );

                return false;
            }

            do_action( 'bp_better_messages_new_thread_created', $new_thread_id, null );

            return $new_thread_id;
        }

        public function get_unique_conversation_id( array $user_ids, string $unique_key, string $subject = '' ){
            if( ! is_array( $user_ids ) || count( $user_ids ) === 0 ){
                return false;
            }

            $members = array_map( 'intval', array_unique( $user_ids ) );
            sort( $members );

            return $this->with_lock( 'unique_conversation|' . $unique_key . '|' . implode( '|', $members ), function () use ( $user_ids, $unique_key, $subject ) {
                return $this->find_or_create_unique_conversation( $user_ids, $unique_key, $subject );
            } );
        }

        public function find_unique_conversation_id( array $user_ids, string $unique_key ){
            global $wpdb;

            $user_ids = array_unique( array_map( 'intval', $user_ids ) );
            $where    = [];
            $args     = [ $unique_key . '|%' ];

            foreach( $user_ids as $user_id ){
                $where[] = "AND `meta_value` LIKE '%s'";
                $args[]  = '%|' . $user_id . '|%';
            }

            return (int) $wpdb->get_var( $wpdb->prepare( "
                SELECT `bm_thread_id`
                FROM " . bm_get_table('threadsmeta') . "
                WHERE `meta_key` = 'unique_tag'
                AND `meta_value` LIKE %s
                " . implode( ' ', $where ) . Better_Messages()->network->own_tags_sql( $unique_key, $user_ids, '`' . bm_get_table('threadsmeta') . '`.`bm_thread_id`' ) . "
                LIMIT 0, 1", $args ) );
        }

        private $unique_conversation_created = false;

        private function find_or_create_unique_conversation( array $user_ids, string $unique_key, string $subject ){
            global $wpdb;

            $this->unique_conversation_created = false;

            $user_ids = array_unique( $user_ids );

            $users_tag  = '|' . implode( '|', $user_ids) . '|';

            $unique_tag = $unique_key . $users_tag;

            $where = [];

            $args = [
                $unique_key . '|%'
            ];

            foreach( $user_ids as $user_id ){
                $where[] = "AND `meta_value` LIKE '%s'";
                $args[] = '%|' . intval( $user_id ) . '|%';
            }

            $where[] = Better_Messages()->network->own_tags_sql( $unique_key, $user_ids, '`thread_meta`.`bm_thread_id`' );

            $sql = $wpdb->prepare("
            SELECT thread_meta.bm_thread_id
                FROM " . bm_get_table('threadsmeta') . " thread_meta
            WHERE `meta_key` = 'unique_tag'
            AND `meta_value` LIKE %s
            " . implode(' ', $where) . "
            LIMIT 0, 1", $args);

            $exclude_deleted = Better_Messages()->settings['deletedBehaviour'] !== 'include';
            if( $exclude_deleted && count($user_ids) === 2 ){
                $sql = $wpdb->prepare("
                SELECT thread_meta.bm_thread_id, 
                    SUM(`recipients`.`is_deleted`) as deleted_count, 
                    COUNT(`recipients`.`user_id`) as recipients
                FROM `" . bm_get_table('threadsmeta') . "` `thread_meta`
                    RIGHT JOIN `" . bm_get_table('recipients') . "` `recipients`
                     ON `thread_meta`.`bm_thread_id` = `recipients`.`thread_id`
                 WHERE `meta_key` = 'unique_tag'
                AND `meta_value` LIKE %s
                " . implode(' ', $where) . "
                GROUP BY `thread_meta`.`bm_thread_id`
                HAVING deleted_count = 0  AND recipients = 2
                LIMIT 0, 1", $args);
            }

            $thread_id = (int) $wpdb->get_var( $sql );

            if( $thread_id ){
                $thread = $this->get_thread( $thread_id );

                if( $thread ) {
                    if ( Better_Messages()->settings['e2eEncryption'] !== '1'
                        && class_exists( 'Better_Messages_E2E_Encryption' )
                        && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id )
                    ) {
                    } else {
                        return $thread_id;
                    }
                }
            }

            $thread_id = $this->create_new_conversation( $user_ids, $subject );

            if( ! $thread_id ){
                return false;
            }

            $this->update_thread_meta( $thread_id, 'unique_tag', $unique_tag );
            Better_Messages()->network->keep_tag_site( $thread_id, $unique_key );
            $this->unique_conversation_created = true;

            return $thread_id;
        }

        public function get_member_id(){
            $user_id = apply_filters('better_messages_get_member_id', null );

            if( $user_id ){
                return $user_id;
            }

            if( function_exists('bp_get_member_user_id') ) {
                global $members_template;

                if( ! empty( $members_template->in_the_loop ) ) {
                    $loop_user_id = bp_get_member_user_id();
                    if ( !! $loop_user_id ) return $loop_user_id;
                }
            }

            $displayed_user_id = bp_displayed_user_id();

            if( !! $displayed_user_id ) return $displayed_user_id;

            if( is_singular() ){
                $author_id = get_the_author_meta('ID');
                if( !! $author_id ) return $author_id;
            }

            return false;
        }

        public function is_conversation_exists(int $thread_id ) : bool {
            $thread = $this->get_thread( $thread_id );

            if( $thread ){
                return true;
            }

            return false;
        }

        public function is_user_exists(int $user_id ) : bool {
            if( $user_id >= 0 ) {
                $user = get_userdata($user_id);
                if ($user) {
                    return true;
                }
            } else {
                $guest_exists = Better_Messages()->guests->is_guest_exists( $user_id );
                if( $guest_exists ){
                    return true;
                }
            }

            return false;
        }


        public function add_user_to_thread(int $thread_id, int $user_id ) : bool{
            return $this->add_participant_to_thread( $thread_id, $user_id );
        }

        public function clean_string( $string )
        {
            return trim($string);
        }

        public function clean_site_url( $url )
        {
            $url = strtolower( $url );

            $url = str_replace( '://www.', '://', $url );

            $url = str_replace( array( 'http://', 'https://' ), '', $url );

            return sanitize_text_field( $url );
        }

        public function hex2rgba($color, $opacity = false) {

            $default = 'rgb(0,0,0)';

            if(empty($color))
                return $default;

            if ($color[0] == '#' ) {
                $color = substr( $color, 1 );
            }

            if (strlen($color) == 6) {
                $hex = array( $color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5] );
            } elseif ( strlen( $color ) == 3 ) {
                $hex = array( $color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2] );
            } else {
                return $default;
            }

            $rgb =  array_map('hexdec', $hex);

            if($opacity){
                if(abs($opacity) > 1)
                    $opacity = 1.0;
                $output = 'rgba('.implode(",",$rgb).','.$opacity.')';
            } else {
                $output = 'rgb('.implode(",",$rgb).')';
            }

            return $output;
        }

        public function get_undeleted_recipients($thread_id){
            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            $undeleted = [];

            if( count($recipients) > 0 ){
                foreach ( $recipients as $recipient ){
                    if( ! $recipient->is_deleted ){
                        $undeleted[$recipient->user_id] = $recipient;
                    }
                }
            }

            return $undeleted;
        }

        public function get_conversation_layout(int $thread_id ){
            $initialHeight = $this->initial_container_height();
            return '<div class="bm-single-thread-wrap" style="height: ' . esc_attr( $initialHeight ) . '" data-thread-id="' . $thread_id . '">' . Better_Messages()->functions->container_placeholder() . '</div>';
        }

        public function get_page( $args = [] ){
            if (defined('WP_DEBUG') && true === WP_DEBUG) {
            } else {
                error_reporting(0);
            }

            if( ! is_array( $args ) ) $args = [];

            $args = wp_parse_args( $args, [
               'full_screen' => false,
               'host_sized'  => false
            ] );

            $full_screen = $args['full_screen'] ? '1' : '0';

            $host_sized = ! empty( $args['host_sized'] ) && 'false' !== $args['host_sized'] && '0' !== $args['host_sized'];
            $host_sized = (bool) apply_filters( 'better_messages_host_sized_messenger', $host_sized, $args );

            $class = 'bm-wrap-main' . ( $host_sized ? ' bm-host-sized' : '' );
            $style = $host_sized ? '' : ' style="height: ' . esc_attr( $this->initial_container_height() ) . '"';

            $fill = Better_Messages_Design::instance()->get_design_option( 'messengerFill', false )
                ? ' data-fill-window="1"' : '';

            ob_start();
            do_action('bp_better_messages_before_main_template_rendered');
            echo '<div class="' . $class . '"' . $style . $fill . ' data-full-screen="' . $full_screen . '">' . Better_Messages()->functions->container_placeholder( true ) . '</div>';
            do_action('bp_better_messages_after_main_template_rendered');
            return ob_get_clean();
        }

        public function get_group_page( $group_id ){
            if (defined('WP_DEBUG') && true === WP_DEBUG) {
            } else {
                error_reporting(0);
            }

            $thread_id = Better_Messages()->groups->get_group_thread_id( $group_id );
            ob_start();
            $is_in_groups_now = bm_bp_is_current_component('groups');
            $initialHeight = $this->initial_container_height();
            ?>
            <div style="height:<?php echo esc_attr( $initialHeight ); ?>" class="bm-wrap-group <?php if( $is_in_groups_now ) { echo 'bm-group-thread'; }; ?> <?php Better_Messages()->functions->messages_classes($thread_id, 'group'); ?>" data-thread-id="<?php esc_attr_e($thread_id); ?>"><?php echo Better_Messages()->functions->container_placeholder( false, 'group' ); ?></div>
            <?php
            return ob_get_clean();
        }

        public function get_threads_html( $user_id = null, $height = 400 ){
            return $this->get_conversations_layout( $height );
        }

        public function get_conversations_layout( $height = 400 ){
            ob_start();
            echo '<div class="bm-wrap bm-threads-list" style="height:' . $height . 'px"></div>';
            return ob_get_clean();
        }

        public function lock( $key, $timeout = 10 ) {
            global $wpdb;

            $name = 'bm_' . md5( DB_NAME . '|' . $wpdb->base_prefix . '|' . $key );
            $got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $timeout ) );

            if ( $got === null ) {
                return null;
            }

            return (int) $got === 1 ? $name : false;
        }

        public function unlock( $lock ) {
            global $wpdb;

            if ( is_string( $lock ) && $lock !== '' ) {
                $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
            }
        }

        public function is_encrypted_thread( $thread_id ) {
            return (int) $thread_id > 0 && ! empty( $this->get_thread_meta( (int) $thread_id, 'bm_e2e' ) );
        }

        public function with_lock( $key, callable $work, $timeout = 10, $or_refuse = false ) {
            $lock = $this->lock( $key, $timeout );

            if ( false === $lock && $or_refuse ) {
                return new WP_Error( 'bm_busy', __( 'Something went wrong. Please try again.', 'bp-better-messages' ), array( 'status' => 503 ) );
            }

            try {
                return $work();
            } finally {
                $this->unlock( $lock );
            }
        }

        public function hold_lock( $key, $timeout = 10 ) {
            if ( isset( $this->held_locks[ $key ] ) ) {
                return true;
            }

            $lock = $this->lock( $key, $timeout );

            if ( ! is_string( $lock ) ) {
                return $lock;
            }

            if ( empty( $this->held_locks ) ) {
                add_action( 'shutdown', array( $this, 'release_held_locks' ), 0 );
            }

            $this->held_locks[ $key ] = $lock;

            return true;
        }

        public function release_lock( $key ) {
            if ( ! isset( $this->held_locks[ $key ] ) ) {
                return;
            }

            $this->unlock( $this->held_locks[ $key ] );
            unset( $this->held_locks[ $key ] );
        }

        public function release_held_locks() {
            foreach ( $this->held_locks as $lock ) {
                $this->unlock( $lock );
            }

            $this->held_locks = array();
        }

        public function claim_transient( $transient, $expiration ) {
            return $this->with_lock( 'transient|' . $transient, function () use ( $transient, $expiration ) {
                if ( get_transient( $transient ) ) {
                    return false;
                }

                set_transient( $transient, 1, $expiration );

                return true;
            } );
        }

        public function get_thread_meta( $thread_id, $key = '' ) {
            $failed = $this->failed_reads();
            $retval = get_metadata( 'bm_thread', $thread_id, $key, true );

            if( $this->failed_reads() > $failed ){
                wp_cache_delete( $thread_id, 'bm_thread_meta' );
                $failed = $this->failed_reads();
                $retval = get_metadata( 'bm_thread', $thread_id, $key, true );

                if( $this->failed_reads() > $failed ){
                    wp_cache_delete( $thread_id, 'bm_thread_meta' );
                }
            }

            return $retval;
        }

        public function failed_reads() {
            return count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? [] ) );
        }

        public function update_thread_meta( $thread_id, $meta_key, $meta_value ) {
            $retval = update_metadata( 'bm_thread', $thread_id, $meta_key, $meta_value );
            return $retval;
        }

        public function delete_thread_meta( $thread_id, $meta_key ) {
            $retval = delete_metadata( 'bm_thread', $thread_id, $meta_key);
            return $retval;
        }

        public function add_message_meta( $message_id, $meta_key, $meta_value, $unique = true ) {
            $retval = add_metadata( 'bm_message', $message_id, $meta_key, $meta_value, $unique );
            return $retval;
        }

        public function get_message_meta( $message_id, $key = '',  $single = true ) {
            $retval = get_metadata( 'bm_message', $message_id, $key, $single );
            return $retval;
        }

        public function update_message_meta( $message_id, $meta_key, $meta_value ) {
            $retval = update_metadata( 'bm_message', $message_id, $meta_key, $meta_value );
            return $retval;
        }

        public function delete_message_meta( $message_id, $meta_key, $meta_value = null ) {
            $retval = delete_metadata( 'bm_message', $message_id, $meta_key, $meta_value );
            return $retval;
        }

        public function filter_client_message_meta( $meta ) {
            if ( ! is_array( $meta ) ) {
                return array();
            }

            $allowed = (array) apply_filters( 'better_messages_client_message_meta_keys', array(
                'reply_to',
                'location',
                'e2eFileKeys'
            ) );

            $keys = array();

            foreach ( $allowed as $key ) {
                if ( is_string( $key ) || is_int( $key ) ) {
                    $keys[ $key ] = true;
                }
            }

            return array_intersect_key( $meta, $keys );
        }

        public function get_user_muted_threads( $user_id ){
            if( Better_Messages()->settings['allowMuteThreads'] !== '1' ) {
                return [];
            }

            $muted_threads = [];

            global $wpdb;

            $sql = $wpdb->prepare("SELECT thread_id
            FROM `" . bm_get_table('recipients') . "`
            WHERE `is_muted` IN (1, 4, 5) AND `user_id` = %d", $user_id);

            $results = $wpdb->get_col( $sql );

            if( is_array( $results ) && count( $results ) > 0 ) {
                foreach ( $results as $thread_id ){
                    $muted_threads[ (int) $thread_id ] = (int) $thread_id;
                }
            }

            return $muted_threads;
        }


        public function get_thread(int $thread_id ){
            global $wpdb;

            $thread = wp_cache_get( 'thread_' . $thread_id, 'bm_messages' );

            if( ! $thread ){
                $thread = $wpdb->get_row( $wpdb->prepare("SELECT * FROM " . bm_get_table('threads') . " WHERE id = %d", $thread_id ) );

                if( ! $thread ) {
                    $thread = false;
                }

                wp_cache_set('thread_' . $thread_id, $thread, 'bm_messages');
            }

            if ( $thread && isset( $thread->subject ) && Better_Messages_Encryption::is_sealed( $thread->subject ) ) {
                $thread          = clone $thread;
                $thread->subject = Better_Messages()->encryption->open_subject( $thread->subject, $thread_id );
            }

            return $thread;
        }

        public function thread_type_key( $thread_id ): string {
            $home = Better_Messages()->network->home();

            return 'thread_' . (int) $thread_id . '_type' . ( $home > 0 ? '_' . $home : '' );
        }

        public function get_thread_type( int $thread_id, bool $sure = false ): string {
            $thread_type = wp_cache_get( Better_Messages()->functions->thread_type_key( $thread_id ), 'bm_messages' );

            if( $thread_type ){
                return $thread_type;
            }

            $failed = $this->failed_reads();
            $thread = $this->get_thread( $thread_id );

            $thread_type = 'thread';

            if( ! $thread ) {
                if( $this->failed_reads() > $failed ) return $sure ? '' : $thread_type;

                wp_cache_set(Better_Messages()->functions->thread_type_key( $thread_id ), $thread_type, 'bm_messages');
                return $thread_type;
            }

            if( $thread->type === 'group' ) {
                $is_valid_group = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    return apply_filters( 'better_messages_is_valid_group', false, $thread_id );
                } );

                if( $is_valid_group ){
                    $thread_type = 'group';
                }
            } else if( $thread->type === 'course' ) {
                $is_valid_course = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    return apply_filters( 'better_messages_is_valid_course', false, $thread_id );
                } );

                if( $is_valid_course ){
                    $thread_type = 'course';
                }
            } else if( $thread->type === 'booking' ) {
                $thread_type = 'booking';
            } else {
                $is_room = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

                    return ! empty( $chat_id ) && get_post_type( $chat_id ) === 'bpbm-chat';
                } );

                if ( $is_room ) {
                    $thread_type = 'chat-room';
                }
            }

            $known = 'thread' !== $thread_type || ( $this->failed_reads() === $failed && ! Better_Messages()->network->waits( $thread_id ) );

            if( ! $known && $sure ) return '';

            $thread_type = apply_filters( 'better_messages_get_thread_type', $thread_type, $thread_id );

            if( $known ) wp_cache_set(Better_Messages()->functions->thread_type_key( $thread_id ), $thread_type, 'bm_messages');

            return $thread_type;
        }

        public function is_group_like_thread_type( $type ){
            return $type === 'group' || $type === 'course' || $type === 'booking';
        }

        public function get_thread_title( int $thread_id ){
            $thread = $this->get_thread( $thread_id );
            if( ! $thread ) return "";

            $title = html_entity_decode( $thread->subject );

            if( Better_Messages()->settings['disableSubject'] === '1' && empty( $thread->subject ) ){
                $thread_type = $this->get_thread_type( $thread_id );
                if( $thread_type === 'thread' ){
                    $recipients = Better_Messages()->functions->get_recipients( $thread_id );
                    $title = sprintf(_x('%s Participants', 'Thread Title (when subjects are disabled)', 'bp-better-messages'), count( $recipients) );
                }
            }

            return Better_Messages()->network->of_thread( $thread_id, function () use ( $title, $thread_id, $thread ) {
                return apply_filters('better_messages_thread_title', $title, $thread_id, $thread );
            } );
        }

        public function get_thread_image( $thread_id ){
            $image = "";
            $thread = $this->get_thread( $thread_id );
            if( ! $thread ) return $image;

            return Better_Messages()->network->of_thread( $thread_id, function () use ( $image, $thread_id, $thread ) {
                return apply_filters('better_messages_thread_image', $image, $thread_id, $thread );
            } );
        }

        public function get_thread_url( $thread_id ){
            $url = "";
            $thread = $this->get_thread( $thread_id );
            if( ! $thread ) return $url;

            return Better_Messages()->network->of_thread( $thread_id, function () use ( $url, $thread_id, $thread ) {
                return apply_filters('better_messages_thread_url', $url, $thread_id, $thread );
            } );
        }

        public function is_friends_active(){
            return apply_filters( 'better_messages_friends_active', false );
        }

        public function is_only_friends_mode(){
            if( ! $this->is_friends_active() ) return false;

            return apply_filters( 'better_messages_only_friends_mode', false );
        }

        public function is_friends( $user_id_1, $user_id_2 ){
            if( ! $this->is_friends_active() ) return false;

            if( function_exists('friends_check_friendship') ){
                return friends_check_friendship( $user_id_1, $user_id_2 );
            }

            return apply_filters( 'better_messages_is_friends', false, $user_id_1, $user_id_2 );
        }

        public function is_followers_active(){
            return apply_filters( 'better_messages_followers_active', false );
        }

        public function is_only_followers_mode(){
            if( ! $this->is_followers_active() ) return false;

            return apply_filters( 'better_messages_only_followers_mode', false );
        }

        public function is_groups_active(){
            return apply_filters( 'better_messages_groups_active', false );
        }

        public function is_courses_active(){
            return apply_filters( 'better_messages_courses_active', false );
        }

        public function user_has_friends( $user_id ) {
            if ( $user_id <= 0 ) return false;
            return (bool) apply_filters( 'better_messages_user_has_friends', false, $user_id );
        }

        public function user_has_groups( $user_id ) {
            if ( $user_id <= 0 ) return false;
            return (bool) apply_filters( 'better_messages_user_has_groups', false, $user_id );
        }

        public function user_has_courses( $user_id ) {
            if ( $user_id <= 0 ) return false;
            return (bool) apply_filters( 'better_messages_user_has_courses', false, $user_id );
        }

        public function user_has_users( $user_id ) {
            global $wpdb;

            $mode = isset( Better_Messages()->settings['widgetUsersDisplayMode'] )
                ? Better_Messages()->settings['widgetUsersDisplayMode']
                : 'all';

            if ( $mode !== 'roles' && $mode !== 'specific' ) {
                return true;
            }

            $users_table  = bm_get_table( 'users' );
            $roles_table  = bm_get_table( 'roles' );
            $guests_table = bm_get_table( 'guests' );

            $exclude_self_sql = '';
            if ( $user_id !== 0 ) {
                $exclude_self_sql = $wpdb->prepare( ' AND bm_u.`ID` != %d', $user_id );
            }

            $existence_sql = '( '
                . '( bm_u.`ID` > 0 AND wp_u.`ID` IS NOT NULL )'
                . ' OR ( bm_u.`ID` < 0 AND bm_g.`id` IS NOT NULL AND bm_g.`deleted_at` IS NULL'
                .       ' AND bm_g.`bot_id` = 0 )'
                . ' )';

            if ( $mode === 'roles' ) {
                $roles = $this->role_list_roles( 'widgetUsersRoles' );

                if ( $this->role_list_mode( 'widgetUsersRoles' ) === 'restrict' ) {
                    if ( empty( $roles ) ) return true;

                    $placeholders = implode( ',', array_fill( 0, count( $roles ), '%s' ) );
                    $sql = "SELECT 1 FROM `{$users_table}` bm_u
                            LEFT JOIN `{$wpdb->users}` wp_u ON wp_u.`ID` = bm_u.`ID`
                            LEFT JOIN `{$guests_table}` bm_g ON bm_g.`id` = -bm_u.`ID`
                            WHERE {$existence_sql}
                            AND NOT EXISTS ( SELECT 1 FROM `{$roles_table}` bm_rx WHERE bm_rx.`user_id` = bm_u.`ID` AND bm_rx.`role` IN ({$placeholders}) ){$exclude_self_sql}
                            LIMIT 1";
                    $found = $wpdb->get_var( $wpdb->prepare( $sql, $roles ) );
                    return ! empty( $found );
                }

                if ( empty( $roles ) ) return false;

                $placeholders = implode( ',', array_fill( 0, count( $roles ), '%s' ) );
                $sql = "SELECT 1 FROM `{$users_table}` bm_u
                        LEFT JOIN `{$wpdb->users}` wp_u ON wp_u.`ID` = bm_u.`ID`
                        LEFT JOIN `{$guests_table}` bm_g ON bm_g.`id` = -bm_u.`ID`
                        INNER JOIN `{$roles_table}` bm_r ON bm_r.`user_id` = bm_u.`ID`
                        WHERE {$existence_sql} AND bm_r.`role` IN ({$placeholders}){$exclude_self_sql}
                        LIMIT 1";
                $found = $wpdb->get_var( $wpdb->prepare( $sql, $roles ) );
                return ! empty( $found );
            }

            $ids = isset( Better_Messages()->settings['widgetUsersIds'] ) && is_array( Better_Messages()->settings['widgetUsersIds'] )
                ? array_values( array_filter( array_map( 'intval', Better_Messages()->settings['widgetUsersIds'] ), function( $id ){ return $id !== 0; } ) )
                : array();
            if ( empty( $ids ) ) return false;

            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            $sql = "SELECT 1 FROM `{$users_table}` bm_u
                    LEFT JOIN `{$wpdb->users}` wp_u ON wp_u.`ID` = bm_u.`ID`
                    LEFT JOIN `{$guests_table}` bm_g ON bm_g.`id` = -bm_u.`ID`
                    WHERE {$existence_sql} AND bm_u.`ID` IN ({$placeholders}){$exclude_self_sql}
                    LIMIT 1";
            $found = $wpdb->get_var( $wpdb->prepare( $sql, $ids ) );
            return ! empty( $found );
        }

        public function user_has_ai_bots( $user_id ) {
            if ( ! class_exists( 'Better_Messages_AI' ) ) return false;

            $display_mode = isset( Better_Messages()->settings['widgetAIBotsDisplayMode'] )
                ? Better_Messages()->settings['widgetAIBotsDisplayMode']
                : 'all';
            $allowed_ids  = isset( Better_Messages()->settings['widgetAIBotsIds'] ) && is_array( Better_Messages()->settings['widgetAIBotsIds'] )
                ? array_map( 'intval', Better_Messages()->settings['widgetAIBotsIds'] )
                : array();

            $args = array(
                'post_type'        => 'bm-ai-chat-bot',
                'post_status'      => 'publish',
                'posts_per_page'   => 200,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => true,
            );

            if ( $display_mode === 'specific' ) {
                if ( empty( $allowed_ids ) ) return false;
                $args['post__in'] = $allowed_ids;
                $args['orderby']  = 'post__in';
            }

            $ai = Better_Messages_AI::instance();
            $post_ids = get_posts( $args );
            foreach ( $post_ids as $bot_post_id ) {
                $settings = $ai->get_bot_settings( $bot_post_id );
                if ( isset( $settings['enabled'] ) && $settings['enabled'] === '1' ) {
                    return true;
                }
            }
            return false;
        }

        public function user_has_chat_rooms( $user_id ) {
            if ( $user_id !== 0 ) {
                return $this->scan_user_chat_rooms( $user_id );
            }

            $cached = get_transient( 'bm_guest_has_chat_rooms' );

            if ( $cached === '1' || $cached === '0' ) {
                return $cached === '1';
            }

            $has_rooms = $this->scan_user_chat_rooms( 0 );

            set_transient( 'bm_guest_has_chat_rooms', $has_rooms ? '1' : '0', 10 * MINUTE_IN_SECONDS );

            return $has_rooms;
        }

        private function scan_user_chat_rooms( $user_id ) {
            $display_mode = isset( Better_Messages()->settings['widgetChatRoomsDisplayMode'] )
                ? Better_Messages()->settings['widgetChatRoomsDisplayMode']
                : 'all';
            $allowed_ids  = isset( Better_Messages()->settings['widgetChatRoomsIds'] ) && is_array( Better_Messages()->settings['widgetChatRoomsIds'] )
                ? array_map( 'intval', Better_Messages()->settings['widgetChatRoomsIds'] )
                : array();

            if ( $display_mode === 'specific' && empty( $allowed_ids ) ) return false;

            if ( ! isset( Better_Messages()->chats ) ) return false;
            $chats = Better_Messages()->chats;

            Better_Messages()->network->settle_of_user( $user_id );

            global $wpdb;

            $joined_sql = "SELECT 1
                FROM `" . bm_get_table( 'recipients' ) . "` `recipients`
                INNER JOIN `" . bm_get_table( 'threadsmeta' ) . "` `meta`
                    ON `meta`.`bm_thread_id` = `recipients`.`thread_id`
                    AND `meta`.`meta_key` = 'chat_id'
                INNER JOIN `{$wpdb->posts}` `posts`
                    ON `posts`.`ID` = `meta`.`meta_value`
                    AND `posts`.`post_type` = 'bpbm-chat'
                    AND `posts`.`post_status` = 'publish'
                WHERE `recipients`.`user_id` = %d" . Better_Messages()->network->own_threads_sql( '`recipients`.`thread_id`' );

            $joined_params = array( $user_id );

            if ( $display_mode === 'specific' ) {
                $joined_sql .= ' AND `posts`.`ID` IN (' . implode( ',', array_map( 'intval', $allowed_ids ) ) . ')';
            }

            $joined_sql .= ' LIMIT 1';

            if ( (bool) $wpdb->get_var( $wpdb->prepare( $joined_sql, $joined_params ) ) ) {
                return true;
            }

            $args = array(
                'post_type'        => 'bpbm-chat',
                'post_status'      => 'publish',
                'posts_per_page'   => 200,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => true,
            );

            if ( $display_mode === 'specific' ) {
                $args['post__in'] = $allowed_ids;
                $args['orderby']  = 'post__in';
            }

            foreach ( array( 'publish', 'draft' ) as $status ) {
                $closed = $status === 'draft';
                $args['post_status'] = $status;
                $paged = 1;

                while ( true ) {
                    $args['paged'] = $paged;

                    $post_ids = get_posts( $args );
                    if ( empty( $post_ids ) ) break;

                    update_meta_cache( 'post', $post_ids );

                    foreach ( $post_ids as $chat_id ) {
                        if ( $closed && ! $chats->is_listed_while_closed( $chat_id ) ) continue;

                        $listed = ! $chats->is_guest_kept_out( $user_id, $chat_id ) && ( $chats->is_ephemeral_chat( $chat_id )
                            ? $chats->user_can_read( $user_id, $chat_id )
                            : $chats->user_can_join( $user_id, $chat_id, $closed ) );

                        if ( ! $listed && $closed && $user_id !== 0 ) {
                            $listed = $this->is_user_participant( (int) $chats->get_chat_thread_id( $chat_id ), $user_id );
                        }

                        if ( $listed || $chats->is_shown_to_guest( $user_id, $chat_id ) ) {
                            return true;
                        }
                    }

                    if ( count( $post_ids ) < $args['posts_per_page'] ) break;

                    $paged++;
                }
            }

            return false;
        }

        public function is_followers( $user_id_1, $user_id_2 ){
            return apply_filters( 'better_messages_is_followers', false, $user_id_1, $user_id_2 );
        }

        public function is_verified( $user_id ){
            return apply_filters( 'better_messages_is_verified', false, $user_id );
        }

        public function video_calls_active(){
            return Better_Messages()->settings['videoCalls'] === '1';
        }

        public function audio_calls_active(){
            return Better_Messages()->settings['audioCalls'] === '1';
        }

        public function is_calls_only_friends(){
            return $this->is_friends_active() && Better_Messages()->settings['callsLimitFriends'] === '1';
        }

        public function prime_user_items( array $user_ids ){
            global $wpdb;

            $user_ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );

            if ( empty( $user_ids ) ) {
                return;
            }

            $seen = $wpdb->get_results( 'SELECT `ID`, `last_activity` FROM `' . bm_get_table( 'users' ) . '` WHERE `ID` IN (' . implode( ',', $user_ids ) . ')', OBJECT_K );

            foreach ( $user_ids as $id ) {
                wp_cache_add( 'last_active_' . $id, ! empty( $seen[ $id ]->last_activity ) ? $seen[ $id ]->last_activity : gmdate( 'Y-m-d H:i:s', 0 ), 'bm_messages' );
            }

            $members = array_values( array_filter( $user_ids, function ( $id ) {
                return $id > 0;
            } ) );

            if ( empty( $members ) ) {
                return;
            }

            cache_users( $members );

            foreach ( count_many_users_posts( $members ) as $id => $count ) {
                $this->posts_written[ (int) $id ] = (int) apply_filters( 'get_usernumposts', $count, $id, 'post', false );
            }

            $viewer = $this->get_current_user_id();

            if ( $viewer > 0 && $this->is_friends_active() && is_callable( array( 'BP_Friends_Friendship', 'update_bp_friends_cache' ) ) ) {
                BP_Friends_Friendship::update_bp_friends_cache( $viewer, $members );
            }
        }

        private $posts_written = array();

        public function rest_user_item( $user_id, $include_personal = true ){
            $url = false;

            if( ( isset( $this->posts_written[ (int) $user_id ] ) ? $this->posts_written[ (int) $user_id ] : count_user_posts($user_id) ) > 0 ) {
                $url = get_author_posts_url($user_id);
            }

            $item = [
                'id'         => (string) $user_id,
                'user_id'    => (int) $user_id,
                'name'       => Better_Messages()->functions->get_name( $user_id ),
                'avatar'     => Better_Messages()->functions->get_avatar( $user_id, 100, ['html' => false] ),
                'url'        => $url,
                'verified'   => (int) $this->is_verified( $user_id ),
                'lastActive' => Better_Messages()->functions->get_last_activity( $user_id )
            ];

            $statuses_enabled = Better_Messages()->settings['userStatuses'] === '1';

            if( $statuses_enabled ) {
                $status   = Better_Messages()->websocket->get_user_status($user_id);
                $statuses = Better_Messages()->websocket->get_all_statuses();

                $item['status'] = [
                    'slug'  => $status,
                    'icon'  => $statuses[$status]['icon'],
                    'label' => Better_Messages()->websocket->get_status_display_name($status)
                ];
            }

            if( $include_personal ){
                $item['isFriend'] = (int) $this->is_friends( Better_Messages()->functions->get_current_user_id(), $user_id );

                if( ! $this->is_calls_only_friends() ) {
                    $item['canVideo'] = (int) $this->video_calls_active();
                    $item['canAudio'] = (int) $this->audio_calls_active();
                } else {
                    $item['canVideo'] = (int) $this->video_calls_active() && $item['isFriend'];
                    $item['canAudio'] = (int) $this->audio_calls_active() && $item['isFriend'];
                }
            }

            $item = apply_filters( 'better_messages_rest_user_item', $item, $user_id, $include_personal );

            if( isset( $item['name'] ) ){
                $item['name'] = $this->sanitize_display_name( $item['name'] );
            }

            return $item;
        }

        public function build_ws_profile( $user_id, $user_data = null ) {
            if ( ! $user_data ) {
                $user_data = $this->rest_user_item( $user_id, false );
            }

            $role_hashes = $this->get_user_role_hashes( $user_id );

            $sealing = Better_Messages_WebSocket()->relay_encryption_enabled();
            $profile = $sealing ? Better_Messages_Relay_Keys()->profile( $user_id ) : null;

            if ( null !== $profile ) {
                $encrypted = $profile['pd'];
                $hash      = $profile['pdh'];

                unset( $encrypted['role_hashes'] );
            } else if ( $sealing ) {
                $encrypted = [
                    'user_id'  => (int) $user_id,
                    'verified' => (int) ( $user_data['verified'] ?? 0 ),
                ];

                $hash = md5( json_encode( [ (int) $user_id, $role_hashes ] ) );
            } else {
                $plaintext = [
                    'user_id'     => (int) $user_id,
                    'name'        => $user_data['name'],
                    'avatar'      => $user_data['avatar'],
                    'url'         => $user_data['url'] ?? '',
                    'verified'    => (int) ( $user_data['verified'] ?? 0 ),
                    'role_hashes' => $role_hashes,
                ];

                $bot = ! empty( $user_data['is_bot'] ) ? [ 'is_bot' => 1, 'botActive' => (int) ( $user_data['botActive'] ?? 0 ) ] : [];

                $hash = md5( json_encode( $plaintext + $bot ) );

                $encrypted = [
                    'user_id'  => (int) $user_id,
                    'name'     => $user_data['name'],
                    'avatar'   => $user_data['avatar'],
                    'url'      => $user_data['url'] ? $user_data['url'] : '',
                    'verified' => (int) ( $user_data['verified'] ?? 0 ),
                ] + $bot;
            }

            if ( isset( $user_data['status'] ) ) {
                $encrypted['status'] = $user_data['status'];
            }

            $sig = hash_hmac( 'sha256', $hash, Better_Messages_WebSocket()->secret_key );

            $role_hashes_for_sig = $role_hashes;
            sort( $role_hashes_for_sig );
            $role_hashes_sig = hash_hmac( 'sha256', implode( ',', $role_hashes_for_sig ), Better_Messages_WebSocket()->secret_key );

            return [
                'pd'              => $encrypted,
                'pdh'             => $hash,
                'pds'             => $sig,
                'role_hashes'     => $role_hashes,
                'role_hashes_sig' => $role_hashes_sig,
            ];
        }

        public function get_user_role_hashes( $user_id ) {
            $roles = $this->get_user_roles( $user_id );
            if ( ! is_array( $roles ) || empty( $roles ) ) {
                return array();
            }
            $secret = $this->role_hash_secret();
            $hashes = array();
            foreach ( $roles as $role ) {
                $hashes[] = hash_hmac( 'sha256', (string) $role, $secret );
            }
            return array_values( array_unique( $hashes ) );
        }

        public function hash_role_slugs( $role_slugs ) {
            if ( ! is_array( $role_slugs ) || empty( $role_slugs ) ) {
                return array();
            }
            $secret = $this->role_hash_secret();
            $hashes = array();
            foreach ( $role_slugs as $slug ) {
                $slug = (string) $slug;
                if ( $slug === '' ) continue;
                $hashes[] = hash_hmac( 'sha256', $slug, $secret );
            }
            return array_values( array_unique( $hashes ) );
        }

        private function role_hash_secret() {
            $license_secret = '';
            if ( class_exists( 'Better_Messages_License' ) ) {
                $license_secret = (string) Better_Messages_License::instance()->get_key();
            }
            if ( $license_secret !== '' ) return $license_secret;
            return wp_salt( 'auth' );
        }

        public function get_message_by_order( $thread_id, $message_number = 1 ){
            global $wpdb;

            $offset = $message_number - 1;
            if( $offset < 0 ) $offset = 0;

            $message_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id
            FROM `" . bm_get_table('messages') . "` 
            WHERE `thread_id` = %d  
            ORDER BY `created_at` DESC
            LIMIT %d, 1", $thread_id, $offset));

            return $message_id;
        }

        public function get_friends_sorted( $user_id, $count = 'all' ){
            global $wpdb;

            $friends = apply_filters( 'better_messages_get_friends', [], $user_id );

            if( count( $friends ) === 0 ) {
                return [];
            }

            if( empty ( $friends ) ) return [];

            $last_active_users = [];

            foreach ( $friends as $friend ){
                $last_active_users[ $friend['id'] ] = 0;
            }

            $query = "SELECT `ID`, `last_activity` 
            FROM `" . bm_get_table('users') . "` users_index
            WHERE `ID` IN (" . implode( ',', array_keys( $last_active_users ) ) . ") 
            ORDER BY `last_activity` DESC";

            if( $count !== 'all' ) {
                $query .= $wpdb->prepare(' LIMIT 0, %d', $count );
            }

            $last_activity = $wpdb->get_results( $query );


            if ( ! empty ( $last_activity ) ) {
                foreach ($last_activity as $item) {
                    $last_active_users[$item->ID] = strtotime( $item->last_activity );
                }
            }

            arsort($last_active_users);

            if( $count !== 'all' ) {
                $last_active_users = array_slice( $last_active_users, 0, $count, true );
            }

            return $last_active_users;
        }

        public function get_users_sorted( $user_id, $exclude = [], $count = 10 ){
            if( $count === 0 ){
                return [];
            }

            global $wpdb;
            $last_active_users = [];

            $excluded = [];
            $excluded_sql = '';
            if( count( $exclude ) > 0 ) {
                foreach ($exclude as $item) {
                    $excluded[] = (int) $item;
                }

                $excluded_sql = "AND `ID` NOT IN (" . implode( ',', $excluded ) . ")";
            }

            $initial_sql = [];

            if( ! Better_Messages()->guests->guest_access_enabled() ){
                $initial_sql[] = "AND `ID` NOT IN(SELECT DISTINCT(user_id) FROM `" . bm_get_table('roles')  . "` WHERE `role` = 'bm-guest' )";
            }

            $additional_sql_condition = apply_filters('better_messages_search_user_sql_condition', $initial_sql, array_map('intval', $excluded ), '', $user_id );

            $query = $wpdb->prepare("
            SELECT `ID`, `last_activity`
            FROM `" . bm_get_table('users') . "`
            WHERE `ID` != %d 
            " . $excluded_sql . "
            " . implode(' ', $additional_sql_condition ) . "
            ORDER BY `last_activity` DESC", $user_id);

            $query .= $wpdb->prepare(' LIMIT 0, %d', $count );

            $last_activity = $wpdb->get_results( $query );

            if ( ! empty ( $last_activity ) ) {
                foreach ($last_activity as $item) {
                    $last_active_users[$item->ID] = strtotime( $item->last_activity );
                }
            }

            arsort($last_active_users);

            return $last_active_users;
        }

        public function check_this_is_multsite() {
            global $wpmu_version;
            if (function_exists('is_multisite')){
                if (is_multisite()) {
                    return true;
                }
                if (!empty($wpmu_version)){
                    return true;
                }
            }
            return false;
        }

        public function is_ajax(){
            if( ! empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest' ) {
                return true;
            }

            return false;
        }

        public function minify_js($input) {
            if(trim($input) === "") return $input;
            return preg_replace(
                array(
                    '#\s*("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\')\s*|\s*\/\*(?!\!|@cc_on)(?>[\s\S]*?\*\/)\s*|\s*(?<![\:\=])\/\/.*(?=[\n\r]|$)|^\s*|\s*$#',
                    '#("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\'|\/\*(?>.*?\*\/)|\/(?!\/)[^\n\r]*?\/(?=[\s.,;]|[gimuy]|$))|\s*([!%&*\(\)\-=+\[\]\{\}|;:,.<>?\/])\s*#s',
                    '#;+\}#',
                    '#([\{,])([\'])(\d+|[a-z_][a-z0-9_]*)\2(?=\:)#i',
                    '#([a-z0-9_\)\]])\[([\'"])([a-z_][a-z0-9_]*)\2\]#i'
                ),
                array(
                    '$1',
                    '$1$2',
                    '}',
                    '$1$3',
                    '$1.$3'
                ),
                $input);
        }

        public function minify_css($input) {
            if(trim($input) === "") return $input;
            return preg_replace(
                array(
                    '#("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\')|\/\*(?!\!)(?>.*?\*\/)|^\s*|\s*$#s',
                    '#("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\'|\/\*(?>.*?\*\/))|\s*+;\s*+(})\s*+|\s*+([*$~^|]?+=|[{};,>~]|\s(?![0-9\.])|!important\b)\s*+|([[(:])\s++|\s++([])])|\s++(:)\s*+(?!(?>[^{}"\']++|"(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\')*+{)|^\s++|\s++\z|(\s)\s+#si',
                    '#(?<=[\s:])(0)(cm|em|ex|in|mm|pc|pt|px|vh|vw|%)#si',
                    '#:(0\s+0|0\s+0\s+0\s+0)(?=[;\}]|\!important)#i',
                    '#(background-position):0(?=[;\}])#si',
                    '#(?<=[\s:,\-])0+\.(\d+)#s',
                    '#(\/\*(?>.*?\*\/))|(?<!content\:)([\'"])([a-z_][a-z0-9\-_]*?)\2(?=[\s\{\}\];,])#si',
                    '#(\/\*(?>.*?\*\/))|(\burl\()([\'"])([^\s]+?)\3(\))#si',
                    '#(?<=[\s:,\-]\#)([a-f0-6]+)\1([a-f0-6]+)\2([a-f0-6]+)\3#i',
                    '#(?<=[\{;])(border|outline):none(?=[;\}\!])#',
                    '#(\/\*(?>.*?\*\/))|(^|[\{\}])(?:[^\s\{\}]+)\{\}#s'
                ),
                array(
                    '$1',
                    '$1$2$3$4$5$6$7',
                    '$1',
                    ':0',
                    '$1:0 0',
                    '.$1',
                    '$1$3',
                    '$1$2$4$5',
                    '$1$2$3',
                    '$1:0',
                    '$1$2'
                ),
                $input);
        }

        public function license_proposal( $return = false ){
            ob_start();
            if( ! Better_Messages()->functions->can_use_premium_code() ) {
                echo '<a style="font-size: 10px;" href="' .  admin_url('admin.php?page=better-messages-pricing') . '">' . __('Get WebSocket License', 'bp-better-messages') . '</a>';
            } else {
                if( ! $this->is_websocket_build() ){
                    $url = Better_Messages_License::ACCOUNT_URL;
                    $string = sprintf(__('<a href="%s" target="_blank">Download</a> and install the WebSocket version of the plugin to use this feature', 'bp-better-messages'), $url);
                    echo '<span style="display: block;margin: 10px 0;max-width: 200px;padding: 10px;color: #721c24;background-color: #f8d7da;border: 1px solid #f5c6cb;">' . $string . '</span>';
                }
            }

            $html = ob_get_clean();

            if( $return ) {
                return $html;
            } else {
                echo $html;
            }
        }

        public function show_avatars(){
            return ! empty( get_option('show_avatars') );
        }

        function strip_all_tags( $string, $allowed_tags = [], $remove_breaks = false ) {
            $string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $string );
            $string = strip_tags( $string, $allowed_tags );

            if ( $remove_breaks ) {
                $string = preg_replace( '/[\r\n\t ]+/', ' ', $string );
            }

            return trim( $string );
        }

        public function messages_classes( $thread_id = false, $type = 'thread' ){
            global $bpbmCurrentClass;
            $classes = [];

            if( $type === 'chat-room' ){
                $chat_settings = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    return Better_Messages()->chats->get_chat_settings( Better_Messages()->network->linked_id( $thread_id, 'chat_id' ) );
                } );

                if( $chat_settings['template'] === 'default' ){
                    $class = 'bm-template-' . Better_Messages()->settings['template'];
                } else {
                    $class = 'bm-template-' . $chat_settings['template'];
                }

                if( $class === 'bm-template-modern' ) {
                    if( $chat_settings['modernLayout'] === 'default' ) {
                        $classes[] = $class . '-' . Better_Messages()->settings['modernLayout'];
                    } else {
                        $classes[] = $class . '-' . $chat_settings['modernLayout'];
                    }
                }

            } else {
                $class = 'bm-template-' . Better_Messages()->settings['template'];

                if (Better_Messages()->settings['template'] === 'modern') {
                    $classes[] = $class . '-' . Better_Messages()->settings['modernLayout'];
                }
            }

            $classes[] = $class;

            if( ! is_user_logged_in() ) {
                $classes[] = 'bm-not-logged-in';
            }

            $bpbmCurrentClass = implode(' ',  $classes);

            echo $bpbmCurrentClass;
        }

        public function remove_re( $str ){
            $prefix = 're:';

            $str = trim($str);

            while( substr(strtolower($str), 0, strlen($prefix)) == $prefix ) {
                $str = trim(substr($str, strlen($prefix)));
            }

            return trim($str);
        }

        public function clean_no_subject( $subject ){
            if( defined('BP_PLATFORM_VERSION') ){
                $text = __( 'No Subject', 'buddyboss' );
            } else {
                $text = __( 'No Subject', 'buddypress' );
            }

            if( trim( $subject ) === $text || ! preg_match( '/[^\p{Z}\p{C}]/u', (string) $subject ) ){
                return '';
            } else {
                return $subject;
            }
        }

        function array_insert_before($key, array &$array, $new_key, $new_value) {
            if (array_key_exists($key, $array)) {
                $new = array();
                foreach ($array as $k => $value) {
                    if ($k === $key) {
                        $new[$new_key] = $new_value;
                    }
                    $new[$k] = $value;
                }
                return $new;
            }
            return FALSE;
        }

        function array_insert_after($key, array &$array, $new_key, $new_value) {
            if (array_key_exists ($key, $array)) {
                $new = array();
                foreach ($array as $k => $value) {
                    $new[$k] = $value;
                    if ($k === $key) {
                        $new[$new_key] = $new_value;
                    }
                }
                return $new;
            }
            return FALSE;
        }

        public function messages_mark_thread_read( $thread_id, $user_id = false ){
            global $wpdb;

            if( $user_id === false ) {
                $user_id = Better_Messages()->functions->get_current_user_id();
            }

            $row = $wpdb->get_row( $wpdb->prepare("SELECT unread_count, is_muted FROM " . bm_get_table('recipients') . " WHERE user_id = %d AND thread_id = %d", $user_id, $thread_id) );

            if( $row && (int) $row->is_muted === Better_Messages_Message_Requests::REQUEST ){
                return false;
            }

            $current_unread = $row ? (int) $row->unread_count : 0;

            $mysql_time = bp_core_current_time();
            if( $current_unread !== 0 ){
                $time = Better_Messages()->functions->get_microtime();
                $wpdb->query( $wpdb->prepare( "UPDATE " . bm_get_table('recipients'). " SET unread_count = 0, last_update = %d, last_read = %s, last_delivered = %s WHERE user_id = %d AND thread_id = %d", $time, $mysql_time, $mysql_time, $user_id, $thread_id ) );
            } else {
                $wpdb->query( $wpdb->prepare( "UPDATE " . bm_get_table('recipients'). " SET last_read = %s, last_delivered = %s WHERE user_id = %d AND thread_id = %d", $mysql_time, $mysql_time, $user_id, $thread_id ) );
            }

            wp_cache_delete( 'thread_recipients_' . $thread_id, 'bp_messages' );
            wp_cache_delete( 'bm_thread_recipients_' . $thread_id, 'bm_messages' );
            wp_cache_delete( $user_id, 'bp_messages_unread_count' );

            if( $current_unread < 0 ){
                do_action( 'better_messages_set_user_thread_unread_count', $user_id, $thread_id, 0 );
            }

            $this->clean_thread_notifications( $thread_id, $user_id );

            do_action('better_messages_mark_thread_read', $thread_id, $user_id );

            return true;
        }

        public function mark_thread_unread( $thread_id, $user_id, $only_read = false ){
            if( ( Better_Messages()->settings['markUnread'] ?? '1' ) !== '1' ){
                return false;
            }

            if( Better_Messages_Chats()->is_ephemeral_thread( $thread_id ) || ! $this->is_thread_participant( $user_id, $thread_id ) ){
                return false;
            }

            if( $only_read && (int) $this->get_user_unread_for_thread( $user_id, $thread_id ) > 0 ){
                return false;
            }

            $this->set_user_unread_count_for_thread( $user_id, $thread_id, -1 );

            do_action( 'better_messages_thread_marked_unread', $thread_id, $user_id );

            return true;
        }

        function sanitize_xss($value) {
            return htmlspecialchars(strip_tags($value));
        }

        public function clean_thread_notifications($thread_id, $user_id){
            if ( ! function_exists('bp_notifications_add_notification') ) {
                return false;
            }

            Better_Messages_Notifications()->mark_notification_as_read( $thread_id, $user_id );

        }

        public function can_use_premium_code_premium_only(){
            return $this->is_websocket_build() && $this->can_use_premium_code();
        }

        public function can_use_premium_code(){
            return Better_Messages_License::instance()->is_active();
        }

        public function is_websocket_build(){
            return better_messages_is_websocket_build();
        }

        public function render_login_form(){
            Better_Messages()->enqueue_css();

            ob_start();
            ?>
            <style type="text/css">
                .bm-login-form{
                    background: rgba(var(--bm-color-bg), 1);
                    border: 1px solid rgba(var(--bm-color-border), 1);
                    border-radius: var(--bm-radius-button);
                    color: rgba(var(--bm-color-text-primary), 1);
                    font-family: var(--bm-messenger-font, inherit);
                    padding: 28px 32px;
                    margin: 20px auto;
                    width: 100%;
                    max-width: 420px;
                    box-sizing: border-box;
                    font-size: 14px;
                    line-height: 1.5;
                }

                .bm-login-form *,
                .bm-login-form *::before,
                .bm-login-form *::after{
                    box-sizing: border-box;
                }

                .bm-login-form .bm-login-text{
                    color: rgba(var(--bm-color-text-primary), 1);
                    font-size: 18px;
                    line-height: 1.3;
                    margin: 0 0 22px;
                    padding: 0;
                    font-weight: 600;
                    text-align: center;
                }

                .bm-login-form form p{
                    margin: 0 0 14px;
                    padding: 0;
                }

                .bm-login-form form label{
                    display: block;
                    width: 100%;
                    margin: 0 0 6px;
                    padding: 0;
                    color: rgba(var(--bm-color-text-primary), 0.85);
                    font-size: 13px;
                    font-weight: 500;
                    line-height: 1.4;
                }

                .bm-login-form form input[type="text"],
                .bm-login-form form input[type="password"],
                .bm-login-form form input[type="email"]{
                    display: block;
                    width: 100%;
                    height: auto;
                    margin: 0;
                    padding: 9px 12px;
                    background: rgba(var(--bm-color-bg-secondary), 1);
                    border: 1px solid rgba(var(--bm-color-border), 1);
                    border-radius: var(--bm-radius-button);
                    color: rgba(var(--bm-color-text-primary), 1);
                    font-family: inherit;
                    font-size: 14px;
                    line-height: 1.4;
                    outline: none;
                    box-shadow: none;
                    transition: border-color 0.15s ease, box-shadow 0.15s ease;
                    -webkit-appearance: none;
                    appearance: none;
                }

                .bm-login-form form input[type="text"]:focus,
                .bm-login-form form input[type="password"]:focus,
                .bm-login-form form input[type="email"]:focus{
                    border-color: rgba(var(--bm-color-accent), 1);
                    box-shadow: 0 0 0 3px rgba(var(--bm-color-accent), 0.15);
                }

                .bm-login-form form .login-remember{
                    margin: 4px 0 18px;
                }

                .bm-login-form form .login-remember label{
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    margin: 0;
                    font-size: 13px;
                    color: rgba(var(--bm-color-text-primary), 0.8);
                    cursor: pointer;
                }

                .bm-login-form form .login-remember input[type="checkbox"]{
                    margin: 0;
                    width: 16px;
                    height: 16px;
                    flex-shrink: 0;
                    accent-color: rgba(var(--bm-color-accent), 1);
                }

                .bm-login-form form .login-submit{
                    margin: 0;
                }

                .bm-login-form form input[type="submit"],
                .bm-login-form form button[type="submit"]{
                    display: block;
                    width: 100%;
                    margin: 0;
                    padding: 10px 16px;
                    background: rgba(var(--bm-color-accent), 1);
                    border: 1px solid rgba(var(--bm-color-accent), 1);
                    border-radius: var(--bm-radius-button);
                    color: #ffffff;
                    font-family: inherit;
                    font-size: 14px;
                    font-weight: 500;
                    line-height: 1.4;
                    text-align: center;
                    cursor: pointer;
                    outline: none;
                    box-shadow: none;
                    text-shadow: none;
                    transition: filter 0.15s ease, box-shadow 0.15s ease;
                    -webkit-appearance: none;
                    appearance: none;
                }

                .bm-login-form form input[type="submit"]:hover,
                .bm-login-form form button[type="submit"]:hover{
                    filter: brightness(1.1);
                }

                .bm-login-form form input[type="submit"]:focus,
                .bm-login-form form button[type="submit"]:focus{
                    box-shadow: 0 0 0 3px rgba(var(--bm-color-accent), 0.3);
                }

                body.bm-messages-dark .bm-login-form form input[type="text"],
                body.bm-messages-dark .bm-login-form form input[type="password"],
                body.bm-messages-dark .bm-login-form form input[type="email"]{
                    background: rgba(var(--bm-color-bg), 1);
                    border-color: rgba(var(--bm-color-border), 0.5);
                }

                body.bm-messages-dark .bm-login-form form input[type="text"]:focus,
                body.bm-messages-dark .bm-login-form form input[type="password"]:focus,
                body.bm-messages-dark .bm-login-form form input[type="email"]:focus{
                    border-color: rgba(var(--bm-color-border), 1);
                    box-shadow: 0 0 0 3px rgba(var(--bm-color-border), 0.4);
                }

                body.bm-messages-dark .bm-login-form form input[type="submit"],
                body.bm-messages-dark .bm-login-form form button[type="submit"]{
                    background: rgba(var(--bm-color-bg-secondary), 1);
                    border: 1px solid rgba(var(--bm-color-border), 0.5);
                    color: rgba(var(--bm-color-text-primary), 1);
                }

                body.bm-messages-dark .bm-login-form form input[type="submit"]:focus,
                body.bm-messages-dark .bm-login-form form button[type="submit"]:focus{
                    box-shadow: 0 0 0 3px rgba(var(--bm-color-border), 0.5);
                }
            </style>
            <div class="bm-login-form">
                <?php
                echo '<p class="bm-login-text">' . _x('Login required', 'Login form for unlogged users', 'bp-better-messages') . '</p>';

                wp_login_form([
                    'form_id'  => 'bm-login-form',
                    'redirect' => add_query_arg([])
                ]);
                ?>
            </div>
            <?php return ob_get_clean();
        }

        public function pm_link( $user_id = false )
        {
            if( ! $user_id ) {
                $user_id = Better_Messages()->functions->get_member_id();
            }

            if( Better_Messages()->settings['fastStart'] == '1' ){
                return add_query_arg([
                    'bm-fast-start' => '1',
                    'to' => $user_id
                ], Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));
            } else {
                return Better_Messages()->functions->add_hash_arg('new-conversation', [
                    'to' => $user_id
                ], Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));
            }
        }

        public function pre_template_include(){
            remove_filter( 'the_content', 'convert_smilies', 20 );
        }

        public function after_template_include(){
        }

        public function archive_thread( $user_id, $thread_id ){
            global $wpdb;
            do_action( 'bp_messages_thread_before_mark_delete', $thread_id, $user_id );

            $time = Better_Messages()->functions->get_microtime();

            $wpdb->query( $wpdb->prepare( "UPDATE " . bm_get_table('recipients') . " SET is_deleted = 1, last_update = %d WHERE thread_id = %d AND user_id = %d", $time, $thread_id, $user_id ) );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_thread_self_update', $thread_id, $user_id );
        }

        public function new_message( $args = '' ) {
            if( is_array($args) && ! is_user_logged_in() ) {
                if ( ! array_key_exists('sender_id', $args) ) {
                    $args['sender_id'] = Better_Messages()->functions->get_current_user_id();
                }
            }

            $microtime = Better_Messages()->functions->get_microtime();

            $r = bp_parse_args( $args, array(
                'sender_id'        => Better_Messages()->functions->get_current_user_id(),
                'thread_id'        => false,
                'recipients'       => array(),
                'subject'          => false,
                'content'          => false,
                'send_push'        => true,
                'mobile_push'      => true,
                'count_unread'     => true,
                'show_on_site'     => true,
                'meta'             => false,
                'notification'     => false,
                'send_global'      => true,
                'bulk_hide'        => false,
                'is_pending'       => null,
                'skip_moderation'  => false,
                'date_sent'        => bp_core_current_time(),
                'created_at'       => $microtime,
                'updated_at'       => $microtime,
                'meta_data'        => [],
                'attachments'      => [],
                'temp_id'          => '',
                'return'           => 'thread_id',
                'error_type'       => 'bool',
                'is_update'        => false,
                'ai_moderation_result' => null,
                'ai_moderation_provider' => null,
                'ai_moderation_deferred' => false,
                'suppress_new_thread_created' => false,
                'process_mentions' => true,
                'notify_everyone'  => false,
                'notify_exclude'   => [],
                'unread_exclude'   => [],
                'is_call'          => false,
            ), 'bm_new_message' );

            if ( ( ! is_numeric( $r['sender_id'] ) || $r['sender_id'] === false ) || empty( $r['content'] ) ) {
                if ( 'wp_error' === $r['error_type'] ) {
                    if ( ! is_numeric( $r['sender_id'] ) || $r['sender_id'] === false ) {
                        $error_code = 'messages_empty_sender';
                        $feedback   = __( 'Your message was not sent. Please use a valid sender.', 'bp-better-messages' );
                    } else {
                        $error_code = 'messages_empty_content';
                        $feedback   = __( 'Your message was not sent. Please enter some content.', 'bp-better-messages' );
                    }

                    return new WP_Error( $error_code, $feedback );

                } else {
                    return false;
                }
            }

            if ( ! empty( $r['temp_id'] ) && ! empty( $r['thread_id'] ) && (int) $r['sender_id'] !== 0 && ! $r['is_update'] ) {
                $existing_message_id = Better_Messages_Rest_Api()->get_temp_id_message( (int) $r['thread_id'], $r['temp_id'], (int) $r['sender_id'] );

                if ( $existing_message_id > 0 ) {
                    if ( $r['return'] === 'message_id' ) {
                        return $existing_message_id;
                    }

                    if ( $r['return'] === 'both' ) {
                        return [
                            'thread_id'  => (int) $r['thread_id'],
                            'message_id' => $existing_message_id
                        ];
                    }

                    return (int) $r['thread_id'];
                }
            }

            if ( $r['is_pending'] === null ) {
                $r['is_pending'] = 0;

                if ( ! $r['skip_moderation'] && (int) $r['sender_id'] !== 0 ) {
                    $r['is_pending'] = (int) Better_Messages()->moderation->is_moderation_enabled(
                        (int) $r['sender_id'],
                        empty( $r['thread_id'] ) ? null : (int) $r['thread_id'],
                        empty( $r['thread_id'] )
                    );
                }
            }

            $message                = new BM_Messages_Message;
            $message->thread_id     = $r['thread_id'];
            $message->sender_id     = $r['sender_id'];
            $message->subject       = $r['subject'];
            $message->message       = $r['content'];
            $message->date_sent     = $r['date_sent'];
            $message->created_at    = $r['created_at'];
            $message->updated_at    = $r['updated_at'];
            $message->temp_id       = $r['temp_id'];
            $message->is_pending    = $r['is_pending'];
            $message->skip_moderation = (bool) $r['skip_moderation'];
            $message->is_call       = (bool) $r['is_call'];
            $message->bulk_hide     = $r['bulk_hide'];
            $message->send_global   = $r['send_global'];
            $message->count_unread  = (bool) $r['count_unread'];
            $message->show_on_site  = (bool) $r['show_on_site'];
            $message->send_push     = $r['send_push'];
            $message->mobile_push   = $r['mobile_push'];
            $message->meta          = $r['meta'];
            $message->notification  = $r['notification'];
            $message->is_update     = $r['is_update'];
            $message->ai_moderation_result = $r['ai_moderation_result'];
            $message->ai_moderation_provider = $r['ai_moderation_provider'];
            $message->ai_moderation_deferred = $r['ai_moderation_deferred'];
            $message->notify_everyone = (bool) $r['notify_everyone'];
            $message->notify_exclude  = array_map( 'intval', (array) $r['notify_exclude'] );
            $message->unread_exclude  = array_values( array_filter( array_map( 'intval', (array) $r['unread_exclude'] ) ) );

            $is_pending = $message->is_pending;
            $new_thread = false;

            if ( ! empty( $r['thread_id'] ) ) {
                $message->recipients = Better_Messages()->functions->get_recipients( $r['thread_id'] );

                if ( isset( $message->recipients[ $r['sender_id'] ] ) && ( count( $message->recipients ) > 1 ) ) {
                    unset( $message->recipients[ $r['sender_id'] ] );
                }

                if ( empty( $message->subject ) && isset( $thread->messages[0] ) ) {
                    $message->subject = sprintf( __( 'Re: %s', 'bp-better-messages' ), $thread->messages[0]->subject );
                }

            } else {
                if ( empty( $r['recipients'] ) ) {
                    if ( 'wp_error' === $r['error_type'] ) {
                        return new WP_Error( 'message_empty_recipients', _x( 'Please select recipient(s) before sending the message', 'User tried to send message with no recipients', 'bp-better-messages' ));
                    } else {
                        return false;
                    }
                }

                if( ! is_array( $r['recipients'] ) ){
                    $r['recipients'] = [$r['recipients']];
                }
                $recipient_ids = array_map( 'intval', array_unique( $r['recipients'] ) );

                if( ! $message->recipients ) $message->recipients = [];

                foreach ( (array) $recipient_ids as $i => $recipient_id ) {
                    $message->recipients[ $i ]          = new stdClass;
                    $message->recipients[ $i ]->user_id = $recipient_id;
                }

                $new_thread = true;
            }

            if( ! $new_thread ){
                $type = Better_Messages()->functions->get_thread_type( $message->thread_id );

                if( $type === 'chat-room' ) {
                    $chat_id = Better_Messages()->functions->get_thread_meta($message->thread_id, 'chat_id');

                    if ( ! empty($chat_id) ) {
                        if ( Better_Messages_Chats()->is_ephemeral_thread( $message->thread_id ) ) {
                            $message->count_unread = false;
                            $message->send_global  = false;
                            $message->send_push    = false;
                            $message->mobile_push  = false;
                        }

                        $excluded_from_thread_list = Better_Messages()->functions->get_thread_meta($message->thread_id, 'exclude_from_threads_list');
                        if (!empty($excluded_from_thread_list) && ! Better_Messages()->notification_levels->notifies_while_hidden( $message->thread_id )) {
                            $message->count_unread = false;
                            $message->send_global = false;
                            $message->send_push = false;
                            $message->mobile_push = false;
                        }
                    }
                }
            }

            $message->new_thread = (bool) $new_thread;
            if ( class_exists( 'Better_Messages_Points_Agreements', false ) ) {
                Better_Messages_Points_Agreements::describe( $message, $r );
            }

            $send = $message->send();

            if ( false === is_int( $send ) ) {
                if ( $message->points_ticket ) {
                    do_action( 'better_messages_authorized_message_failed', $message->points_ticket, $message );
                }
                if ( 'wp_error' === $r['error_type'] ) {
                    if ( is_wp_error( $send ) ) {
                        return $send;
                    } else {
                        return new WP_Error( 'message_generic_error', __( 'Message was not sent. Please try again.', 'bp-better-messages' ) );
                    }
                }

                return false;
            }

            if( $new_thread ){
                Better_Messages()->functions->delete_all_thread_meta( $message->thread_id );
                Better_Messages()->functions->update_thread_meta( $message->thread_id, 'thread_starter_user_id', $r['sender_id'] );
                Better_Messages()->functions->update_thread_meta( $message->thread_id, 'thread_start_time', time() );

                if ( 1 === (int) $is_pending && 0 !== (int) $r['sender_id'] ) {
                    Better_Messages()->moderation->hold_title( (int) $message->thread_id, (int) $r['sender_id'] );
                }

                if ( empty( $r['suppress_new_thread_created'] ) ) {
                    do_action( 'bp_better_messages_new_thread_created', $message->thread_id, $message->id );
                }
            }

            $this->delete_all_message_meta( $message->id );

            if( isset( $args['meta_data'] ) && is_array( $args['meta_data'] ) && array_key_exists( 'reply_to', $args['meta_data'] ) ){
                $valid_reply_to = $this->get_valid_reply_to( $args['meta_data']['reply_to'], (int) $message->thread_id, $new_thread );

                if( $valid_reply_to > 0 ){
                    $args['meta_data']['reply_to'] = $valid_reply_to;
                } else {
                    unset( $args['meta_data']['reply_to'] );
                }
            }

            if( isset( $args['meta_data'] ) && is_array( $args['meta_data'] ) ){
                $quote = Better_Messages_Message_Quotes()->take( $args['meta_data'], (int) $message->thread_id, (int) $message->sender_id, ! empty( $args['reply_quote_checked'] ) );

                if( $quote ){
                    Better_Messages_Message_Quotes()->save( $message->id, $args['meta_data']['reply_to'], $quote );
                }
            }

            if( isset($args['meta_data']) && is_array( $args['meta_data'] ) && count( $args['meta_data'] ) > 0 ){
                $sanitize_meta_value = function( $value ) use ( &$sanitize_meta_value ) {
                    if ( is_array( $value ) ) {
                        return array_map( $sanitize_meta_value, $value );
                    }
                    return is_numeric( $value ) ? $value : sanitize_text_field( $value );
                };

                foreach( $args['meta_data'] as $key => $value ){
                    $value = $sanitize_meta_value( $value );

                    Better_Messages()->functions->update_message_meta( $message->id, sanitize_text_field($key), $value );
                }
            }

            if ( $message->points_ticket ) {
                do_action( 'better_messages_authorized_message_saved', $message->points_ticket, $message );
                $message->points_ticket = null;
            }

            if( isset( $args['attachments'] ) && is_array( $args['attachments'] ) && count( $args['attachments'] ) > 0 ){
                $attachment_meta = [];

                $enable_double_check = apply_filters('better_messages_ensure_file_is_not_from_other_gallery', true );

                foreach( $args['attachments'] as $attachment_id ){
                    if( $enable_double_check ) {
                        if ( empty( get_post_meta($attachment_id, 'bp-better-messages-attachment', true) ) ) continue;
                        $attachment_thread_id = (int) get_post_meta( $attachment_id, 'bp-better-messages-thread-id', true );
                        if ($attachment_thread_id !== ( $new_thread ? 0 : (int) $message->thread_id ) ) continue;
                        $attachment_uploader_id = (int) get_post_meta($attachment_id, 'bp-better-messages-uploader-user-id', true);
                        if ( $attachment_uploader_id !== (int) $message->sender_id ) continue;
                    }

                    if( $enable_double_check && $new_thread ) {
                        if ( function_exists( 'Better_Messages_Files' ) ) {
                            Better_Messages_Files()->relocate_attachment_to_thread( $attachment_id, (int) $message->thread_id );
                        }
                        update_post_meta($attachment_id, 'bp-better-messages-thread-id', $message->thread_id);
                    }

                    $attachment_meta[ $attachment_id ] = wp_get_attachment_url( $attachment_id );

                    if( $enable_double_check ) {
                        add_post_meta($attachment_id, 'bp-better-messages-message-id', $message->id, true);
                        delete_post_meta($attachment_id, 'better-messages-waiting-for-message');
                    }
                }

                if( count( $attachment_meta ) > 0 ) {
                    Better_Messages()->functions->update_message_meta($message->id, 'attachments', $attachment_meta);
                }
            }

            if ( function_exists( 'Better_Messages_Message_Addresses' ) ) {
                Better_Messages_Message_Addresses()->record( (int) $message->id, (int) $message->sender_id );
            }

            if ( function_exists( 'Better_Messages_Chat_Minutes' ) ) {
                Better_Messages_Chat_Minutes()->mark( $message );
            }

            if ( class_exists( 'Better_Messages_Points_Reading', false ) ) {
                Better_Messages_Points_Reading::mark( $message );
            }

            if ( ! empty( $r['temp_id'] ) && ! empty( $r['thread_id'] ) ) {
                Better_Messages_Rest_Api()->release_temp_id_lock( (int) $r['thread_id'], (int) $r['sender_id'], $r['temp_id'] );
            }

            if( $r['process_mentions'] ) {
                Better_Messages()->mentions->process_mentions( $message->thread_id, $message->id, $message->message );
            }

            if( $is_pending !== 1 ){
                if( $is_pending === 2 ){
                    $message->push_intent        = (bool) $message->send_push;
                    $message->mobile_push_intent = (bool) $message->mobile_push;
                    $message->push_deferred      = true;
                    $message->send_push          = false;
                }

                do_action_ref_array( 'better_messages_message_sent', array( &$message ) );

                if( isset( $args['meta_data']['reply_to'] ) && ! empty( $args['meta_data']['reply_to'] ) ){
                    $replied_to_message_id = (int) $args['meta_data']['reply_to'];
                    $replied_to_message = $this->get_message( $replied_to_message_id );

                    if( $replied_to_message ){
                        do_action( 'better_messages_message_reply', $message, $replied_to_message );
                    }
                }

                if( $is_pending === 2 ){
                    Better_Messages()->functions->update_message_meta( $message->id, 'pending_args', $message );
                }
            } else {
                Better_Messages()->functions->update_message_meta( $message->id, 'pending_args', $message );
                do_action_ref_array( 'better_messages_message_pending', array( &$message ) );
            }

            if( $r['return'] === 'message_id' ){
                return (int) $message->id;
            }

            if( $r['return'] === 'both' ){
                return [
                    'thread_id'  => (int) $message->thread_id,
                    'message_id' => (int) $message->id
                ];
            }
            return (int) $message->thread_id;
        }

        public function send_system_message( $thread_id, $type, $data = [], $overrides = [] ) {
            $content = '<!-- BM-SYSTEM-MESSAGE:' . sanitize_key( $type ) . ' -->';

            $args = [
                'sender_id'    => 0,
                'thread_id'    => $thread_id,
                'content'      => $content,
                'count_unread' => false,
                'show_on_site' => false,
                'send_push'    => false,
                'mobile_push'  => false,
                'notification' => false,
                'send_global'  => true,
                'return'       => 'message_id',
                'meta_data'    => [ 'system_data' => $data ],
            ];

            foreach ( array( 'count_unread', 'show_on_site', 'send_push', 'mobile_push', 'notification', 'notify_everyone', 'notify_exclude', 'unread_exclude', 'created_at', 'temp_id', 'is_call' ) as $key ) {
                if ( array_key_exists( $key, (array) $overrides ) ) {
                    $args[ $key ] = $overrides[ $key ];
                }
            }

            if ( ! empty( $overrides['meta_data'] ) && is_array( $overrides['meta_data'] ) ) {
                $args['meta_data'] = array_merge( $args['meta_data'], $overrides['meta_data'] );
            }

            return $this->new_message( $args );
        }

        public function update_message_update_time( $message_id, $new_message = false, $deleted_message = false, $last_update = true ){
            $microtime = Better_Messages()->functions->get_microtime();

            $update_format = [];
            $update_args = [];

            if( $last_update ) {
                $update_args['updated_at'] = $microtime;
                $update_format[] = '%d';
            }

            if( $new_message ){
                $update_args['created_at'] = $microtime;
                $update_format[] = '%d';
            }

            if( count( $update_args ) > 0 ){
                global $wpdb;
                $wpdb->update( bm_get_table('messages'), $update_args, ['id' => $message_id], $update_format, ['%d'] );
            }

            if( $deleted_message ){
                Better_Messages()->functions->update_message_meta( $message_id, 'bm_deleted_time', $microtime );
            }
        }

        public function update_message( $args = '' ){
            global $wpdb;

            $r = bp_parse_args( $args, array(
                'sender_id'    => Better_Messages()->functions->get_current_user_id(),
                'thread_id'    => false,
                'message_id'   => false,
                'send_push'    => false,
                'mobile_push'  => false,
                'count_unread' => false,
                'notification' => false,
                'show_on_site' => false,
                'subject'      => false,
                'content'      => false,
                'is_update'    => true
            ), 'better_messages_update_message' );

            $message = new BM_Messages_Message( $r['message_id'] );

            if( empty( $message->id ) ){
                return false;
            }

            if( (int) $r['sender_id'] !== (int) $message->sender_id ) {
                return false;
            }

            $message->recipients = Better_Messages()->functions->get_recipients( $message->thread_id );

            $message->message = apply_filters( 'better_messages_message_content_before_save', $r['content'], $message->id );

            $wpdb->update(bm_get_table('messages'), [
                'message' => Better_Messages()->encryption->seal_message( $message->message, $message->thread_id )
            ], [
                'id' => $message->id
            ], ['%s'], ['%d']);

            $this->update_message_update_time( $message->id );

            if ( $r['is_update'] ) {
                do_action( 'better_messages_message_edited', $message->id, $message->thread_id );
            }

            do_action( 'better_messages_thread_updated', $message->thread_id );

            Better_Messages()->mentions->process_mentions( $message->thread_id, $message->id, $message->message, true );

            if( function_exists('Better_Messages_WebSocket') ) {
                $message->count_unread     = $r['count_unread'] ? true : false;
                $message->send_push        = $r['send_push'];
                $message->mobile_push      = $r['mobile_push'];
                $message->show_on_site     = $r['show_on_site'] ? true : false;
                $message->notification     = $r['notification'];
                $message->is_update        = $r['is_update'];

                if( isset( $r['meta'] ) ) {
                    $message->meta = $r['meta'];
                } else {
                    $message->meta = [];
                }

                Better_Messages_WebSocket()->on_message_sent($message);
            }

            return true;
        }

        function delete_all_thread_meta( $thread_id ) {
            global $wpdb;
            $table = bm_get_table('threadsmeta');

            return $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE `bm_thread_id` = %d", $thread_id) );
        }

        function delete_all_message_meta( $message_id ) {
            global $wpdb;
            $table = bm_get_table('meta');

            return $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE `bm_message_id` = %d", $message_id) );
        }

        public function get_last_activity( $user_id ){
            return Better_Messages()->users->get_last_activity( $user_id );
        }

        public function check_access( $thread_id, $user_id = 0, $acccess_type = 'access' ) {
            if ( empty( $user_id ) ) {
                $user_id = Better_Messages()->functions->get_current_user_id();
            }

            if( Better_Messages()->network->waits( $thread_id ) ){
                return false;
            }

            $type = $this->get_thread_type( $thread_id );

            if( $type === 'chat-room' ){
                return $this->check_chat_room_access( $thread_id, $user_id, $acccess_type );
            }

            if( $user_id !== 0 && isset( Better_Messages()->moderation ) && Better_Messages()->moderation->is_banned( (int) $thread_id, (int) $user_id ) ){
                return false;
            }

            if( $type === 'group' || $type === 'course' ){
                return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id, $user_id ) {
                    return apply_filters( 'better_messages_has_access_to_group_chat', false, $thread_id, $user_id );
                } );
            }

            $recipients = $this->get_recipients( $thread_id );

            $is_overridden = apply_filters('better_messages_check_access_override', null, $thread_id, $user_id, $acccess_type );

            if( ! is_null( $is_overridden ) ){
                return $is_overridden;
            }

            if ( isset( $recipients[ $user_id ] ) ) {
                return true;
            } else {
                return null;
            }
        }

        public function get_user_unread_count( $user_id )
        {
            global $wpdb;
            return (int) $wpdb->get_var($wpdb->prepare( "SELECT SUM(unread_count) FROM  " . bm_get_table('recipients') . " WHERE user_id = %d AND is_deleted = 0 AND unread_count > 0 AND is_muted NOT IN (4, 5) ", $user_id ));
        }

        public function set_user_unread_count_for_thread( $user_id, $thread_id, $unread_count = 0 )
        {
            if( $unread_count < -1 ) $unread_count = -1;

            global $wpdb;

            $wpdb->query( $wpdb->prepare( "UPDATE " . bm_get_table('recipients') . " SET unread_count = %d WHERE user_id = %d AND thread_id = %d", $unread_count, $user_id, $thread_id ) );

            wp_cache_delete( 'thread_recipients_' . $thread_id, 'bp_messages' );
            wp_cache_delete( 'bm_thread_recipients_' . $thread_id, 'bm_messages' );
            wp_cache_delete( $user_id, 'bp_messages_unread_count' );

            do_action('better_messages_set_user_thread_unread_count', $user_id, $thread_id, $unread_count );

            Better_Messages()->functions->thread_updated_for_user($thread_id, $user_id);
        }

        public function check_chat_room_access( $thread_id, $user_id, $type ){
            if( Better_Messages()->network->elsewhere( $thread_id ) ){
                return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id, $user_id, $type ) {
                    return $this->check_chat_room_access( $thread_id, $user_id, $type );
                } );
            }

            if( $user_id <= 0 && ! $this->is_ai_bot_user( $user_id ) ){
                $chat_id  = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
                $settings = $chat_id ? Better_Messages_Chats()->get_chat_settings( $chat_id ) : array();

                if( ! isset( $settings['allow_guests'] ) || $settings['allow_guests'] !== '1' ){
                    return false;
                }
            }

            if( $type === 'reply' ){
                if( Better_Messages_Chats()->is_ephemeral_thread( $thread_id ) ){
                    $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
                    return Better_Messages_Chats()->user_can_reply( $user_id, $chat_id );
                }

                $recipients = $this->get_recipients( $thread_id );

                if ( isset( $recipients[ $user_id ] ) ) {
                    return true;
                } else {
                    return false;
                }
            }

            return true;
        }

        public function can_read_chat_messages( $thread_id, $user_id ){
            if( $this->get_thread_type( $thread_id ) !== 'chat-room' ){
                return true;
            }

            if( Better_Messages()->network->elsewhere( $thread_id ) ){
                return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id, $user_id ) {
                    return $this->can_read_chat_messages( $thread_id, $user_id );
                } );
            }

            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            if( ! $chat_id ){
                return true;
            }

            if( Better_Messages_Chats()->is_ephemeral_chat( $chat_id ) ){
                return Better_Messages_Chats()->user_can_read( $user_id, $chat_id );
            }

            $settings = Better_Messages_Chats()->get_chat_settings( $chat_id );

            if( $settings['only_joined_can_read'] !== '1' ){
                return true;
            }

            if( $user_id > 0 && user_can( $user_id, 'manage_options' ) ){
                return true;
            }

            if( $this->is_thread_moderator( $thread_id, $user_id ) ){
                return true;
            }

            $recipients = $this->get_recipients( $thread_id );

            return isset( $recipients[ $user_id ] );
        }

        public function can_list_participants( $thread_id, $user_id ){
            if( $this->get_thread_type( $thread_id ) !== 'chat-room' ){
                return true;
            }

            if( Better_Messages()->network->elsewhere( $thread_id ) ){
                return Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id, $user_id ) {
                    return $this->can_list_participants( $thread_id, $user_id );
                } );
            }

            $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

            if( ! $chat_id ){
                return true;
            }

            if( $user_id > 0 && user_can( $user_id, 'manage_options' ) ){
                return true;
            }

            if( $this->is_thread_moderator( $thread_id, $user_id ) ){
                return true;
            }

            $settings = Better_Messages_Chats()->get_chat_settings( $chat_id );

            if( Better_Messages_Chats()->is_ephemeral_chat( $chat_id ) ){
                if( ! Better_Messages_Chats()->user_can_read( $user_id, $chat_id ) ){
                    return false;
                }

                return $settings['hide_participants'] !== '1';
            }

            $recipients = $this->get_recipients( $thread_id );

            if( ! isset( $recipients[ $user_id ] ) ){
                return false;
            }

            return $settings['hide_participants'] !== '1';
        }

        public function user_has_role( $user_id, $roles = [] ){
            if( ! $this->is_valid_user_id( $user_id ) ) {
                return false;
            }

            $user_roles  = $this->get_user_roles( $user_id );

            $has_role = false;

            foreach( $user_roles as $user_role ){
                if( in_array( $user_role, $roles ) ){
                    $has_role = true;
                }
            }

            return $has_role;
        }

        public function role_lists(){
            $lists = array(
                'restrictNewThreads'      => 'restrict',
                'restrictNewReplies'      => 'restrict',
                'restrictViewMessages'    => 'restrict',
                'restrictMobilePopup'     => 'restrict',
                'restrictBlockUsers'      => 'restrict',
                'restrictBlockUsersImmun' => 'restrict',
                'restrictCalls'           => 'restrict',
                'restrictGroupCallsStart' => 'restrict',
                'restrictGroupCallsJoin'  => 'restrict',
                'restrictVoiceMessages'   => 'restrict',
                'restrictVideoMessages'   => 'restrict',
                'locationRestrictRoles'   => 'restrict',
                'pollsRestrictRoles'      => 'restrict',
                'scheduledRestrictRoles'  => 'restrict',
                'transcriptRestrictRoles' => 'allow',
                'plannedCallsRoles'       => 'allow',
            );

            foreach ( array( 'Mini', 'Side', 'Mobile' ) as $context ) {
                foreach ( array( 'Threads', 'Friends', 'Groups', 'AIBots', 'ChatRooms', 'Users', 'Courses' ) as $widget ) {
                    $lists[ 'restrictView' . $context . $widget ] = 'restrict';
                }
            }

            $lists['invisibleModeRoles'] = 'allow';
            $lists['aiTranslationRoles'] = 'allow';
            $lists['widgetUsersRoles']   = 'allow';

            return $lists;
        }

        public function role_list_roles( $key ){
            $roles = Better_Messages()->settings[ $key ] ?? array();

            return is_array( $roles ) ? array_values( array_filter( array_map( 'strval', $roles ) ) ) : array();
        }

        public function role_list_mode( $key ){
            $lists = $this->role_lists();

            if ( ! isset( $lists[ $key ] ) ) {
                return 'restrict';
            }

            $modes = Better_Messages()->settings['roleListModes'] ?? array();

            if ( is_array( $modes ) && isset( $modes[ $key ] ) && in_array( $modes[ $key ], array( 'restrict', 'allow' ), true ) ) {
                return $modes[ $key ];
            }

            if ( $key === 'aiTranslationRoles' ) {
                return empty( $this->role_list_roles( $key ) ) ? 'restrict' : 'allow';
            }

            return $lists[ $key ];
        }

        public function role_list_active( $key ){
            return $this->role_list_mode( $key ) === 'allow' || ! empty( $this->role_list_roles( $key ) );
        }

        public function role_list_allows( $key, $user_id ){
            $user_id    = (int) $user_id;
            $mode       = $this->role_list_mode( $key );
            $roles      = $this->role_list_roles( $key );
            $user_roles = array_map( 'strval', (array) $this->get_user_roles( $user_id ) );
            $has_role   = count( array_intersect( $user_roles, $roles ) ) > 0;

            if ( $key === 'aiTranslationRoles' && $user_id > 0 && ( in_array( 'administrator', $user_roles, true ) || user_can( $user_id, 'manage_options' ) ) ) {
                return true;
            }

            if ( $mode !== 'allow' ) {
                return ! $has_role;
            }

            if ( $has_role ) {
                return true;
            }

            if ( in_array( $key, array( 'invisibleModeRoles', 'aiTranslationRoles', 'widgetUsersRoles' ), true ) ) {
                return false;
            }

            if ( count( array_intersect( $user_roles, array( 'administrator', 'bm-bot' ) ) ) > 0 ) {
                return true;
            }

            return $user_id > 0 && user_can( $user_id, 'manage_options' );
        }

        public function role_list_restricts( $key, $user_id ){
            return ! $this->role_list_allows( $key, $user_id );
        }

        public function get_microtime(){
            $max_int = strlen( PHP_INT_MAX );

            $length = 14;

            if( $max_int < $length ) $length = $max_int;

            $microtime = str_replace('.', '', (string) microtime(true)) ;

            if( strlen($microtime) > $length ){
                $microtime = substr( $microtime, 0, $length );
            }

            if( strlen( $microtime ) < $length ){
                $microtime = str_pad($microtime, $length, '0', STR_PAD_RIGHT);
            }

            return (int) $microtime;
        }

        public function to_microtime( $time )
        {
            $time = (string) $time;

            $max_int = strlen( PHP_INT_MAX );

            $length = 14;

            if( $max_int < $length ) $length = $max_int;

            if( strlen($time) > $length ){
                $microtime = substr( $time, 0, $length );
            }

            if( strlen( $time ) < $length ){
                $microtime = str_pad($time, $length, '0', STR_PAD_RIGHT);
            }

            return (int) $microtime;
        }

        function add_hash_arg( $subpage, ...$args ) {
            if ( is_array( $args[0] ) ) {
                if ( count( $args ) < 2 || false === $args[1] ) {
                    $uri = $_SERVER['REQUEST_URI'];
                } else {
                    $uri = $args[1];
                }
            } else {
                if ( count( $args ) < 3 || false === $args[2] ) {
                    $uri = $_SERVER['REQUEST_URI'];
                } else {
                    $uri = $args[2];
                }
            }

            $frag = strstr( $uri, '#' );

            if ( $frag ) {
                $uri = substr( $uri, 0, -strlen( $frag ) );
            } else {
                $frag = '';
            }

            if ( 0 === stripos( $uri, 'http://' ) ) {
                $protocol = 'http://';
                $uri      = substr( $uri, 7 );
            } elseif ( 0 === stripos( $uri, 'https://' ) ) {
                $protocol = 'https://';
                $uri      = substr( $uri, 8 );
            } else {
                $protocol = '';
            }

            $hashAdded = false;
            if ( strpos( $uri, '?' ) !== false ) {
                list( $base, $query ) = explode( '?', $uri, 2 );
                $base                .= '?';

            } elseif ( $protocol || strpos( $uri, '=' ) === false ) {
                $base  = $uri . '#/' . $subpage . '?&';
                $hashAdded = true;
                $query = '';
            } else {
                $base  = '';
                $query = $uri;
            }

            wp_parse_str( $query, $qs );
            $qs = urlencode_deep( $qs );
            $hash_args = [];
            if ( is_array( $args[0] ) ) {
                foreach ( $args[0] as $k => $v ) {
                    $hash_args[ $k ] = $v;
                }
            } else {
                $qs[ $args[0] ] = $args[1];
            }


            $ret = build_query( $qs );
            $ret = trim( $ret, '?' );
            $ret = preg_replace( '#=(&|$)#', '$1', $ret );
            $ret = $protocol . $base . $ret . $frag;
            $ret = rtrim( $ret, '?' );
            $ret = str_replace( '?#', '#', $ret );;

            $hasgArgsAdded = false;
            if( ! $hashAdded ){
                $ret .= '#/' . $subpage;
                $hasgArgsAdded = true;
                if( count( $hash_args ) > 0 ){
                    $ret .= '?&';

                    foreach ( $hash_args as $key => $value ){
                        $ret .= $key . '=' . $value . '&';
                    }
                }
            }

            if( ! $hasgArgsAdded && str_ends_with( $ret, '?&') ){
                if( count( $hash_args ) > 0 ){
                    foreach ( $hash_args as $key => $value ){
                        $ret .= $key . '=' . $value . '&';
                    }
                }
            }

            if( str_ends_with( $ret, '?&') ){
                $ret = substr($ret, 0, -2);
            }

            if( str_ends_with( $ret, '=&') ){
                $ret = substr($ret, 0, -2);
            }

            return $ret;
        }

        public function can_moderate_thread( int $thread_id, int $user_id ){
            if( $this->is_thread_super_moderator( $user_id, $thread_id ) ){
                return true;
            }

            if( $this->is_thread_moderator( $thread_id, $user_id ) ){
                return true;
            }

            return false;
        }

        public function is_thread_moderator( int $thread_id, int $user_id ){
            $type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $type !== 'chat-room' ) {
                return false;
            }

            $moderators = $this->get_moderators( $thread_id );

            return in_array( ( int ) $user_id, $moderators);
        }

        public function get_moderators( $thread_id ){
            $moderators = $this->get_thread_meta( $thread_id, 'moderators' );

            if( ! is_array( $moderators ) ){
                $moderators = [];
            }

            $moderators = array_map( 'intval', array_values($moderators) );

            return (array) array_values( array_filter( $moderators, function( $moderator_id ){
                return $moderator_id > 0;
            } ) );
        }

        public function add_moderator( $thread_id, $user_id ){
            if( (int) $user_id <= 0 ){
                return;
            }

            $moderators = $this->get_moderators( $thread_id );

            if ( ! in_array( ( int ) $user_id, $moderators) ) {
                $moderators[] = (int) $user_id;
                $this->update_thread_meta( $thread_id, 'moderators', array_unique( $moderators ) );
                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_info_changed', $thread_id );
                do_action( 'better_messages_user_promoted', (int) $thread_id, (int) $user_id, (int) $this->get_current_user_id() );
            }
        }

        public function get_user_thread_url($thread_id, $user_id ): string
        {
            return $this->get_user_messages_url( $user_id, $thread_id );
        }

        public function remove_moderator( $thread_id, $user_id ){
            $moderators = $this->get_moderators( $thread_id );

            if (( $key = array_search( ( int ) $user_id, $moderators ) ) !== false) {
                unset( $moderators[$key] );
                $this->update_thread_meta( $thread_id, 'moderators', array_unique( $moderators ) );
                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_info_changed', $thread_id );
                do_action( 'better_messages_user_demoted', (int) $thread_id, (int) $user_id, (int) $this->get_current_user_id() );
            }

        }

        public function plugin_mode(){
            if( class_exists('BuddyPress') ){
                return 'buddypress';
            }


            return 'wordpress';
        }

        public function redirect_to_messages_link( $thread_id = false ){
            $array = ['bm-redirect-to-messages' => ''];

            if( $thread_id ){
                $array['thread-id'] = $thread_id;
            }

            return add_query_arg($array, $this->own_address( site_url('/') ));
        }

        public static function get_total_threads_for_user( $user_id, $type = 'all' ) {
            global $wpdb;

            $exclude_sender = $type_sql = '';

            if ( $type === 'unread' ) {
                $type_sql = 'AND unread_count > 0';
            } elseif ( $type === 'read' ) {
                $type_sql = 'AND unread_count <= 0';
            }

            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(thread_id) FROM " . bm_get_table('recipients') . " WHERE user_id = %d AND is_deleted = 0 {$exclude_sender} {$type_sql}", $user_id ) );
        }

        public function get_message_ranges( $message_ids = [] ){
            if( count( $message_ids ) < 2 ) return [];

            sort( $message_ids );

            $min = $message_ids[0];
            $currentRange = 0;
            $preRanges = [];

            foreach ($message_ids as $element) {
                if( $min + 1 < $element ) {
                    $currentRange++;
                }

                $preRanges[$currentRange][] = $element;
                $min = $element;
            }

            $ranges = [];
            $lastMax = false;
            foreach ( $preRanges  as $preRange ) {
                if( ! $lastMax ){
                    $lastMax =  max( $preRange );
                    continue;
                }

                $range = [ $lastMax, min( $preRange ) ];
                $lastMax = max( $preRange );
                $ranges[] = $range;
            }


            return $ranges;
        }

        public function get_missed_message_ids( $thread_id, $message_ids = [] ){
            global $wpdb;

            $ranges = $this->get_message_ranges( $message_ids );

            if( count( $ranges ) === 0 ) return [];

            $args = [ $thread_id ];

            $betweens = [];

            foreach( $ranges as $range ){
                $args[] = $range[0] + 1;
                $args[] = $range[1] - 1;
                $betweens[] = 'id BETWEEN %d AND %d';
            }

            $query = $wpdb->prepare("SELECT id
            FROM " . bm_get_table('messages') . " messages
            WHERE thread_id = %d
            AND (" . implode( ' OR ', $betweens ) . ")", $args );

            return $wpdb->get_col($query);
        }

        public function threads_placeholder( $loop_times = 8 ){
            $rows = '';

            for ( $i = 0; $i < $loop_times; $i++ ) {
                $name    = 46 + ( ( $i * 13 ) % 30 );
                $preview = 52 + ( ( $i * 13 ) % 36 );

                $rows .= '<div class="bm-thread-row">'
                    . '<div class="bm-thread-row__avatar"><span class="bm-skel bm-skel--avatar" style="width:40px;height:40px"></span></div>'
                    . '<div class="bm-thread-row__body">'
                    . '<div class="bm-thread-row-title">'
                    . '<span class="bm-thread-row-title__name bm-skel-text" style="--bm-skel-w:' . $name . '%"><span class="bm-thread-row-title__name-text">&nbsp;</span></span>'
                    . '<span class="bm-thread-row-title__time bm-skel-text" style="width:52px">&nbsp;</span>'
                    . '</div>'
                    . '<div class="bm-thread-row-preview">'
                    . '<span class="bm-thread-row-preview__text bm-skel-text bm-skel--dim" style="--bm-skel-w:' . $preview . '%">&nbsp;</span>'
                    . '</div>'
                    . '</div>'
                    . '</div>';
            }

            return '<div class="bm-skel-list" aria-hidden="true">' . $rows . '</div>';
        }

        public function header_placeholder( $with_thread = false, $with_avatar = true ){
            $icon    = '<span class="bm-skel" style="width:18px;height:18px"></span>';
            $actions = '';

            for ( $i = 0; $i < ( $with_thread ? 4 : 3 ); $i++ ) {
                $actions .= '<span class="bm-btn bm-icon-btn">' . $icon . '</span>';
            }

            $avatar = ( $with_thread && $with_avatar )
                ? '<span class="bm-btn bm-thread-header__avatar-btn"><span class="bm-skel bm-skel--avatar" style="width:44px;height:44px"></span></span>'
                : '';

            $body = $with_thread
                ? '<div class="bm-thread-header__body">'
                    . '<div class="bm-thread-header__title"><span class="bm-thread-header__name bm-skel-text" style="width:150px">&nbsp;</span></div>'
                    . '<div class="bm-thread-header__subtitle"><span class="bm-skel-text" style="width:92px">&nbsp;</span></div>'
                    . '</div>'
                : '<div class="bm-thread-header__body"></div>';

            return '<header class="bm-thread-header">'
                . $avatar
                . $body
                . '<div class="bm-thread-header__actions expandingButtons">' . $actions . '</div>'
                . '</header>';
        }

        private function messages_placeholder( $thread_type = 'thread', $bubbles = null ){
            $design = Better_Messages_Design::instance();

            if ( $bubbles === null ) {
                $maxHeight = (int) apply_filters( 'bp_better_messages_max_height', $design->get_design_var_int( '--bm-max-height' ) );
                $bubbles   = max( 7, min( 40, (int) ceil( $maxHeight / 64 ) + 1 ) );
            }

            $layout = $design->get_design_option( 'messagesLayout', 'default' );
            $fill   = $design->get_design_option( 'bubbleFill', 'filled' );
            $mode   = $design->get_design_option( 'avatarsList', 'show' );
            $self   = (bool) $design->get_design_option( 'showAvatarSelf', true );

            $private = $thread_type === 'thread';
            $hide    = $private
                ? ( $mode === 'hide_private' || $mode === 'hide' )
                : ( $mode === 'hide_groups' || $mode === 'hide' );

            $stacks = array();
            $mine   = false;
            $left   = $bubbles;
            $i      = 0;

            while ( $left > 0 ) {
                $count = min( $left, ( $i % 2 === 0 ) ? 2 : 1 );
                $stacks[] = array( $mine, $count );
                $left -= $count;
                $mine = ! $mine;
                $i++;
            }

            $html = '';
            $n    = 0;

            foreach ( $stacks as $index => $stack ) {
                list( $is_mine, $count ) = $stack;

                if ( $layout === 'single' ) {
                    $side = 'left';
                } else {
                    $side = ( $is_mine !== ( $layout === 'reversed' ) ) ? 'right' : 'left';
                }

                $avatar = '';

                if ( ! $hide && ( $self || ! $is_mine ) ) {
                    $avatar = '<div class="bm-msg-stack__avatar"><span class="bm-skel bm-skel--avatar" style="width:32px;height:32px"></span></div>';
                }

                $bodies = '';

                for ( $b = 0; $b < $count; $b++ ) {
                    $width = 38 + ( ( $n * 13 ) % 46 );
                    $n++;

                    $bodies .= '<div class="bm-msg-body" style="width:' . $width . '%">'
                        . '<div class="bm-msg-main"><div class="bm-msg-bubble">'
                        . '<div class="bm-msg-bubble__text bm-skel-text">&nbsp;</div>'
                        . '</div></div>'
                        . '</div>';
                }

                $html .= '<div class="bm-msg-stack"' . ( $is_mine ? ' data-is-me="1"' : '' ) . ' data-side="' . esc_attr( $side ) . '" data-bubble="' . esc_attr( $fill ) . '">'
                    . $avatar
                    . '<div class="bm-msg-stack__bubbles">'
                    . '<div class="bm-msg-stack__info"><span class="bm-skel-text" style="width:' . ( 58 + ( $index % 3 ) * 14 ) . 'px">&nbsp;</span></div>'
                    . $bodies
                    . '</div>'
                    . '</div>';
            }

            return '<div class="bm-skel-msgs" aria-hidden="true"><div class="bm-msg-day">' . $html . '</div></div>';
        }

        private function room_gate_placeholder(){
            return '<div class="bm-room-gate">'
                . '<div class="bm-room-gate__text"><span class="bm-skel-text bm-skel-text--sized" style="width:220px">&nbsp;</span></div>'
                . '<div class="bm-room-gate__actions"><span class="bm-btn bm-room-gate__btn bm-room-gate__btn--primary"><span class="bm-skel-text" style="width:76px">&nbsp;</span></span></div>'
                . '</div>';
        }

        private function composer_placeholder(){
            $icon = '<span class="bm-skel" style="width:18px;height:18px"></span>';

            return '<div class="bm-composer"><div class="bm-composer__row">'
                . '<div class="bm-composer__attach-wrap"><span class="bm-btn bm-icon-btn">' . $icon . '</span></div>'
                . '<div class="bm-editor bm-composer__editor"><span class="bm-skel-text bm-skel-text--sized" style="width:140px">&nbsp;</span></div>'
                . '<span class="bm-btn bm-icon-btn">' . $icon . '</span>'
                . '<span class="bm-btn bm-icon-btn">' . $icon . '</span>'
                . '<span class="bm-btn bm-icon-btn">' . $icon . '</span>'
                . '</div></div>';
        }

        private function side_tabs_count(){
            $vars = Better_Messages()->script_variables;

            if ( empty( $vars ) ) {
                $vars = Better_Messages()->get_script_variables();
            }

            $logged = is_user_logged_in();
            $count  = 1;

            $tabs = array(
                array( 'friends', 'combinedFriends' ),
                array( 'groups',  'combinedGroups' ),
                array( 'courses', 'combinedCourses' ),
                array( '',        'combinedAIBots' ),
                array( '',        'combinedChatRooms' ),
                array( '',        'combinedUsers' ),
            );

            foreach ( $tabs as $tab ) {
                list( $feature, $flag ) = $tab;

                if ( $feature !== '' && ( ! $logged || ( $vars[ $feature ] ?? '0' ) !== '1' ) ) {
                    continue;
                }

                if ( ( $vars[ $flag ] ?? '0' ) !== '1' ) {
                    continue;
                }

                $count++;
            }

            return $count + Better_Messages()->navigation->has_tabs_on( 'side' );
        }

        private function side_tabs_placeholder(){
            $count = $this->side_tabs_count();

            if ( $count < 2 ) {
                return '';
            }

            $icons_only = isset( Better_Messages()->settings['sidePanelIconsOnly'] ) && Better_Messages()->settings['sidePanelIconsOnly'] === '1';
            $tab_class  = 'bm-btn bm-ei-tab' . ( $icons_only ? '' : ' bm-tab-labeled' );
            $tabs       = '';

            for ( $i = 0; $i < $count; $i++ ) {
                $tabs .= '<span class="' . $tab_class . '">'
                    . '<span class="bm-ei-tab__icon-wrap"><span class="bm-skel" style="width:17px;height:17px"></span></span>'
                    . ( $icons_only ? '' : '<span class="bm-ei-tab__label bm-skel-text" style="width:52px">&nbsp;</span>' )
                    . '</span>';
            }

            return '<div class="bm-ei-tabs bm-side-tabs" data-surface="side"' . ( $icons_only ? ' data-icons-only="1"' : '' ) . '>' . $tabs . '</div>';
        }

        private function inbox_search_placeholder(){
            $icon = '<span class="bm-skel" style="width:18px;height:18px"></span>';

            $favorites_in_list = ( ! isset( Better_Messages()->settings['disableFavoriteMessages'] ) || Better_Messages()->settings['disableFavoriteMessages'] != '1' )
                && Better_Messages_Design::instance()->get_design_option( 'favoritesButton', 'list' ) !== 'index';

            return '<div class="bm-ei-search">'
                . '<span class="bm-btn bm-icon-btn bm-ei-search__lead">' . $icon . '</span>'
                . '<div class="bm-ei-search__pinned">'
                . '<span class="bm-skel" style="width:14px;height:14px"></span>'
                . '<span class="bm-skel-text" style="width:74px">&nbsp;</span>'
                . '</div>'
                . ( $favorites_in_list ? '<span class="bm-btn bm-icon-btn bm-ei-search__boot-favorites">' . $icon . '</span>' : '' )
                . '<span class="bm-btn bm-icon-btn">' . $icon . '</span>'
                . '</div>';
        }

        private function footer_me_placeholder(){
            return '<div class="bm-footer-me"><div class="bm-footer-me__row">'
                . '<span class="bm-btn bm-footer-me__me">'
                . '<span class="bm-footer-me__avatar-wrap"><span class="bm-skel bm-skel--avatar" style="width:32px;height:32px"></span></span>'
                . '<span class="bm-footer-me__lines">'
                . '<span class="bm-footer-me__name bm-skel-text" style="--bm-skel-w:64%">&nbsp;</span>'
                . '<span class="bm-footer-me__status-label bm-skel-text" style="width:44px">&nbsp;</span>'
                . '</span>'
                . '</span>'
                . '<span class="bm-btn bm-icon-btn"><span class="bm-skel" style="width:18px;height:18px"></span></span>'
                . '</div></div>';
        }

        public function initial_container_height(){
            $design    = Better_Messages_Design::instance();
            $minHeight = $design->get_design_var_int( '--bm-min-height' );
            $maxToken  = $design->get_design_var_int( '--bm-max-height' );
            $maxHeight = (int) apply_filters( 'bp_better_messages_max_height', $maxToken );

            $viewport = '100vh - var(--bm-viewport-offset, 0px)';

            if( is_admin_bar_showing() && ! $design->is_preview_mode() ){
                $viewport .= ' - var(--wp-admin--admin-bar--height, 32px)';
            }

            $min = 'var(--bm-min-height, ' . $minHeight . 'px)';
            $max = $maxHeight === $maxToken ? 'var(--bm-max-height, ' . $maxToken . 'px)' : $maxHeight . 'px';

            return 'calc(clamp(' . $min . ', ' . $viewport . ', ' . $max . ') - 20px)';
        }

        public function container_placeholder( $with_sidebar = false, $thread_type = 'thread', $can_reply = true, $with_avatar = true ){
            $card = $with_sidebar
                ? 'bm-card bm-threads-wrapper bm-chat-content wp-exclude-emoji'
                : 'bm-card bm-card--thread-embed bm-chat-content wp-exclude-emoji';

            $inbox         = '';
            $single_column = '';

            if ( $with_sidebar ) {
                $below         = Better_Messages_Design::instance()->preview_side_list_min_width();
                $single_column = ' data-single-column-below="' . ( $below > 0 ? (int) $below : 'always' ) . '"';

                $inbox = '<aside class="bm-embedded-inbox"' . ( $this->side_tabs_count() >= 2 ? ' data-tabs-top="1"' : '' ) . '>'
                    . $this->inbox_search_placeholder()
                    . $this->side_tabs_placeholder()
                    . ( $this->side_tabs_count() >= 2
                        ? '<div class="bm-inbox-panel" data-active="1">' . $this->threads_placeholder() . '</div>'
                        : $this->threads_placeholder() )
                    . $this->footer_me_placeholder()
                    . '</aside>';
            }

            $column = $with_sidebar
                ? $this->header_placeholder() . '<div class="bm-msg-list-wrap"></div>'
                : $this->header_placeholder( true, $with_avatar )
                    . '<div class="bm-thread-col__split"><div class="bm-thread-col__main">'
                    . '<div class="bm-msg-list-wrap"><div class="bm-msg-list">' . $this->messages_placeholder( $thread_type ) . '</div></div>'
                    . ( $can_reply ? $this->composer_placeholder() : $this->room_gate_placeholder() )
                    . '</div></div>';

            return '<div class="' . esc_attr( $card ) . '"' . $single_column . '>'
                . $inbox
                . '<section class="bm-thread-col">'
                . $column
                . '</section>'
                . '</div>';
        }

        public function generateRandomString($length = 25) {
            $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $charactersLength = strlen($characters);
            $randomString = '';
            for ($i = 0; $i < $length; $i++) {
                $randomString .= $characters[random_int(0, $charactersLength - 1)];
            }
            return $randomString;
        }

        public function get_rest_api_url($namespace = 'better-messages/v1'){
            return esc_url_raw(get_rest_url(null, '/' . $namespace . '/') );
        }

        public function thread_updated_for_user( int $thread_id, int $user_id, $update_table = true ){
            global $wpdb;

            do_action( 'better_messages_thread_self_update', $thread_id, $user_id );

            if( $update_table ) {
                $wpdb->update(bm_get_table('recipients'),
                    ['last_update' => Better_Messages()->functions->get_microtime()],
                    ['thread_id' => $thread_id, 'user_id' => $user_id],
                    ['%d'], ['%d', '%d']
                );
            }
        }

        public function thread_last_message_at_expr( $created_at_ref = '`messages`.`created_at`', $sender_id_ref = '`messages`.`sender_id`' ){
            if( Better_Messages()->settings['systemMessagesIgnoreInSort'] === '1' ){
                return "MAX(CASE WHEN {$sender_id_ref} != 0 THEN {$created_at_ref} END)";
            }

            return "MAX({$created_at_ref})";
        }

        public function threads_order_sql( $with_emptied = false ){
            if( Better_Messages()->settings['pinnedThreads'] == '1' ) {
                $sql = "GROUP BY `threads`.`id`, `recipients`.`is_pinned`
                    ORDER BY is_pinned DESC, created_at DESC";
            } else {
                $sql = "GROUP BY `threads`.`id`
                    ORDER BY created_at DESC";
            }

            if( $with_emptied && $this->keeps_emptied_threads() ){
                $sql .= ", MAX( CAST( `emptiedmeta`.`meta_value` AS UNSIGNED ) ) DESC";
            }

            return $sql;
        }

        public function keeps_emptied_threads(){
            return Better_Messages()->settings['keepEmptiedThreads'] === '1';
        }

        public function note_emptied_thread( $thread_id, $last_created_at ){
            global $wpdb;

            $thread_id = (int) $thread_id;

            if( $thread_id <= 0 || $this->get_thread_type( $thread_id ) !== 'thread' ) return;

            $has_messages = $wpdb->get_var( $wpdb->prepare(
                "SELECT `id` FROM `" . bm_get_table('messages') . "` WHERE `thread_id` = %d LIMIT 1",
                $thread_id
            ) );

            if( $has_messages ) return;

            $this->update_thread_meta( $thread_id, 'auto_emptied_at', (string) $last_created_at );
        }

        public function forget_emptied_thread( $thread_id ){
            $thread_id = (int) $thread_id;

            if( $thread_id > 0 && $this->get_thread_meta( $thread_id, 'auto_emptied_at' ) !== '' ){
                $this->delete_thread_meta( $thread_id, 'auto_emptied_at' );
            }
        }

        public function get_thread_emptied_at( $thread_id ){
            if( ! $this->keeps_emptied_threads() ) return 0;

            return (int) $this->get_thread_meta( $thread_id, 'auto_emptied_at' );
        }

        public function threads_emptied_join_sql(){
            if( ! $this->keeps_emptied_threads() ) return '';

            return "LEFT JOIN " . bm_get_table('threadsmeta') . " emptiedmeta ON
                    ( emptiedmeta.`bm_thread_id` = threads.`id`
                AND emptiedmeta.meta_key = 'auto_emptied_at' )";
        }

        public function threads_listed_sql(){
            $sql = "`messages`.`id` IS NOT NULL OR `threads`.`type` IN ('chat-room', 'group')";

            if( $this->keeps_emptied_threads() ){
                $sql .= " OR `emptiedmeta`.`meta_value` IS NOT NULL";
            }

            return "({$sql})";
        }

        public function record_message_edit_history( $message_id, $old_message, $edited_by = false ){
            $history = Better_Messages()->functions->get_message_meta( $message_id, 'edit_history' );
            if( ! $history || ! is_array( $history ) ){
                $history = [];
            }

            if( ! $edited_by ){
                $edited_by = Better_Messages()->functions->get_current_user_id();
            }

            $edit_time = time();
            $edit_item = [
                'user_id' => $edited_by,
                'old_message' => $old_message
            ];

            $history[$edit_time] = $edit_item;

            Better_Messages()->functions->update_message_meta( $message_id, 'edit_history', $history );
        }

        public function get_message_last_edit( $message_id ){
            $history = Better_Messages()->functions->get_message_meta( $message_id, 'edit_history' );
            if( ! $history || ! is_array( $history ) ){
                return false;
            }

            $timestamps = array_keys( $history );

            $last_edit =  max($timestamps);

            return date('Y-m-d H:i:s', $last_edit);
        }

        public function get_current_user_id(){
            $forced_user_id = apply_filters( 'better_messages_forced_current_user_id', null );

            if( $forced_user_id !== null ){
                return (int) $forced_user_id;
            }

            if( is_user_logged_in() ){
                return (int) apply_filters('better_messages_logged_in_user_id', get_current_user_id() );
            } else {
                return (int) apply_filters('better_messages_guest_user_id', 0);
            }
        }

        public function is_ai_bot_user( $user_id ){
            if( $user_id >= 0 ) return false;

            return Better_Messages()->guests->get_bot_id( $user_id ) > 0;
        }

        public function has_voice_messages_addon(){
            return class_exists( 'BP_Better_Messages_Voice_Messages' );
        }

        public function voice_messages_addon_supported(){
            if( ! $this->has_voice_messages_addon() ) return false;

            return method_exists( 'BP_Better_Messages_Voice_Messages', 'video_messages_script_vars' );
        }

        public function voice_messages_addon_licensed(){
            if( ! $this->has_voice_messages_addon() ) return false;

            if( class_exists( 'Better_Messages_Voice_License' ) ) {
                return Better_Messages_Voice_License::instance()->is_active();
            }

            return ! class_exists( 'Better_Messages_Legacy_Voice_Addon' ) || ! Better_Messages_Legacy_Voice_Addon::adopted() || Better_Messages_Legacy_Voice_Addon::is_licensed();
        }

        public function voice_messages_addon_usable(){
            return $this->voice_messages_addon_supported() && $this->voice_messages_addon_licensed();
        }

        public function is_valid_user_id( $user_id ){
            if( $user_id > 0 ){
                $user = get_userdata( $user_id );
                if( ! $user ){
                    return false;
                }
            } elseif ( $user_id < 0 ){
                $guest = Better_Messages()->guests->get_guest_user( $user_id );
                if( ! $guest ){
                    return false;
                }
            } else {
                return false;
            }

            return true;
        }

        public function is_user_authorized(){
            return (bool) $this->get_current_user_id() !== 0;
        }

        public function update_user_meta( $user_id, $meta_key, $meta_value, $prev_value = '' ){
            if( $user_id > 0 ){
                return update_user_meta($user_id, $meta_key, $meta_value, $prev_value );
            } else {
                return Better_Messages()->guests->update_guest_meta( $user_id, $meta_key, $meta_value );
            }
        }

        public function get_user_meta( $user_id, $key = '', $single = false ){
            if( $user_id > 0 ){
                return get_user_meta($user_id, $key, $single);
            } else {
                return Better_Messages()->guests->get_guest_meta( $user_id, $key );
            }
        }

        public function delete_user_meta( $user_id, $meta_key, $meta_value = '' ){
            if( $user_id > 0 ){
                return delete_user_meta( $user_id, $meta_key, $meta_value);
            } else {
                return Better_Messages()->guests->delete_guest_meta( $user_id, $meta_key );
            }
        }

        public function is_onsite_notification_enabled( $user_id ){
            $enabled = ( Better_Messages()->settings['disableOnSiteNotification'] !== '1' );

            if( Better_Messages()->settings['allowOnSiteNotificationControl'] === '1' && (int) $user_id !== 0 ){
                $choice = $this->get_user_meta( $user_id, 'bm_onsite_notification', true );

                if( $choice === 'yes' ){
                    $enabled = true;
                } elseif( $choice === 'no' ){
                    $enabled = false;
                }
            }

            return (bool) apply_filters( 'better_messages_onsite_notification_enabled', $enabled, $user_id );
        }

        public function is_tab_notification_enabled( $user_id ){
            $enabled = true;

            if( Better_Messages()->settings['allowTabNotificationControl'] === '1' && (int) $user_id !== 0 ){
                $enabled = $this->get_user_meta( $user_id, 'bm_tab_notifications', true ) !== 'no';
            }

            return (bool) apply_filters( 'better_messages_tab_notification_enabled', $enabled, $user_id );
        }

        public function is_enter_to_send_enabled( $user_id ){
            $enabled = ( Better_Messages()->settings['disableEnterForDesktop'] !== '1' );

            if( Better_Messages()->settings['allowEnterToSendControl'] === '1' && (int) $user_id !== 0 ){
                $choice = $this->get_user_meta( $user_id, 'bm_enter_to_send', true );

                if( $choice === 'yes' ){
                    $enabled = true;
                } elseif( $choice === 'no' ){
                    $enabled = false;
                }
            }

            return (bool) apply_filters( 'better_messages_enter_to_send_enabled', $enabled, $user_id );
        }

        public function get_restrict_to_roles( $user_id ): array
        {
            $restricted_roles = (array) Better_Messages()->settings['restrictRoleBlock'];
            $user_roles       = Better_Messages()->functions->get_user_roles( $user_id );

            $restrict_to = [];

            foreach( $restricted_roles as $restricted_role ){
                if( in_array($restricted_role['from'], $user_roles) ){
                    $restrict_to[ $restricted_role['to'] ] = $restricted_role['message'];
                }
            }

            return $restrict_to;
        }

        public function get_user_roles( $user_id ){
            if( $user_id > 0 ){
                $user = get_userdata( $user_id );

                if( ! $user ){
                    return [];
                }

                return apply_filters( 'better_messages_get_user_roles', (array) $user->roles, $user_id );
            } else {
                return apply_filters( 'better_messages_get_user_roles', ['bm-guest'], $user_id );
            }
        }

        public function get_pending_messages_count(): int
        {
            global $wpdb;
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `" . bm_get_table('messages') . "` WHERE `is_pending` = 1" );
        }

        public function get_user_secret_key( $user_id ){
            if( $user_id <= 0 ){
                return 'unencrypted';
            }

            $secret_key = Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_secret_key', true );

            if( empty($secret_key) ){
                $secret_key = $this->random_string(20);
                Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_secret_key', $secret_key );
            }

            return $secret_key;
        }

        public function is_response_good($response)
        {
            if ( is_wp_error($response) ) {
                return new WP_Error('request_failed', 'The network request failed: ' . $response->get_error_message());
            }

            if (wp_remote_retrieve_response_code($response) == 401) {
                return new WP_Error('unauthorized', 'The request was not authorized.');
            }

            return true;
        }

        public function random_string($length): string
        {
            $key = '';
            $keys = array_merge(range(0, 9), range('a', 'z'));
            $max  = count( $keys ) - 1;

            for ($i = 0; $i < $length; $i++) {
                try {
                    $index = random_int( 0, $max );
                } catch ( Exception $e ) {
                    $index = wp_rand( 0, $max );
                }

                $key .= $keys[ $index ];
            }

            return $key;
        }

        public function get_client_ip(){
            $sources = [ 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ];

            foreach( $sources as $source ){
                if( empty( $_SERVER[ $source ] ) ) continue;

                $ip = trim( explode( ',', (string) $_SERVER[ $source ] )[0] );

                if( filter_var( $ip, FILTER_VALIDATE_IP ) !== false ){
                    return $ip;
                }
            }

            return '';
        }

        public function get_site_domain()
        {
            $site_url = get_site_url();
            $parse = parse_url($site_url);
            return $parse['host'];
        }

        public function get_allowedtags() {
            global $allowedtags;

            return array_merge_recursive( $allowedtags, array(
                'a' => array(
                    'aria-label'      => array(),
                    'class'           => array(),
                    'data-bp-tooltip' => array(),
                    'id'              => array(),
                    'rel'             => array(),
                ),
                'img' => array(
                    'src'    => array(),
                    'alt'    => array(),
                    'width'  => array(),
                    'height' => array(),
                    'class'  => array(),
                    'id'     => array(),
                ),
                'span'=> array(
                    'class'          => array(),
                    'data-livestamp' => array(),
                ),
                'ul'  => array(),
                'ol'  => array(),
                'li'  => array(),
                'u'   => array(),
                'sub' => array(),
                'sup' => array(),
                'p'   => array(),
                'br'  => array(),
            ) );
        }

        public function messages_filter_kses( $content ) {
            $messages_allowedtags      = $this->get_allowedtags();
            $messages_allowedtags['p'] = array();

            $messages_allowedtags = apply_filters( 'better_messages_allowed_tags', $messages_allowedtags );

            return wp_kses( $content, $messages_allowedtags );
        }

        function current_time( $gmt = true, $type = 'mysql' ) {
            return current_time( $type, $gmt );
        }

        function end_browser_output()
        {
            ignore_user_abort(true);
            set_time_limit(0);

            if ( function_exists('fastcgi_finish_request') ) {
                fastcgi_finish_request();
            }  else if ( function_exists( 'litespeed_finish_request' ) ) {
                litespeed_finish_request();
            } else {
                ob_end_flush();
                flush();
            }
        }

        public function get_group_call_participants( $thread_id, $type = 'video' ){
            $thread_id = (int) $thread_id;

            if( $thread_id <= 0 ){
                return 0;
            }

            if( $type !== 'audio' ){
                $type = 'video';
            }

            $site_id    = Better_Messages()->websocket->site_id;
            $secret_key = Better_Messages()->websocket->secret_key;

            if( empty( $secret_key ) ){
                return 0;
            }

            $cache_key  = 'bm_group_call_count_' . $thread_id . '_' . $type;
            $cache_time = (int) apply_filters( 'better_messages_group_call_participants_cache_time', 5, $thread_id, $type );

            if( $cache_time > 0 ){
                $cached = get_transient( $cache_key );

                if( $cached !== false ){
                    return (int) $cached;
                }
            }

            $server = Better_Messages()->websocket->api_server();

            $response = wp_remote_post( $server . 'checkGroupRoom', array(
                'blocking' => true,
                'timeout'  => 10,
                'body'     => array(
                    'site_id'    => $site_id,
                    'secret_key' => sha1( $site_id . $secret_key ),
                    'thread_id'  => $thread_id,
                    'type'       => $type
                )
            ) );

            if( is_wp_error( $response ) ){
                return 0;
            }

            $body = json_decode( wp_remote_retrieve_body( $response ), true );

            $count = isset( $body['count'] ) ? (int) $body['count'] : 0;

            if( $cache_time > 0 ){
                set_transient( $cache_key, $count, $cache_time );
            }

            return $count;
        }
    }

endif;

function Better_Messages_Functions()
{
    return Better_Messages_Functions::instance();
}

if( ! function_exists('BP_Better_Messages_Functions') ) {
    function BP_Better_Messages_Functions()
    {
        return Better_Messages_Functions();
    }
}

