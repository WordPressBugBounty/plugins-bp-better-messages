<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Cleaner' ) ):

    class Better_Messages_Cleaner
    {   public static function instance()
        {

            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Cleaner();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'init', array( $this, 'register_event' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_deleted_messages_meta' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_old_messages' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_preview_messages' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_orphaned_bulk_attachments' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_old_voice_messages' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_old_video_messages' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_inactive_chat_users' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean_chat_rooms_auto_cleanup' ) );
        }

        public function register_event(){
            Better_Messages_Worker()->add_task( 'better_messages_cleaner_job', 5 * MINUTE_IN_SECONDS );
        }

        public function clean_deleted_messages_meta(){
            $time = Better_Messages()->functions->to_microtime(strtotime('-1 month'));
            global $wpdb;
            $sql = $wpdb->prepare("DELETE FROM `" . bm_get_table('meta') . "` WHERE `meta_key` = 'bm_deleted_time' AND `meta_value` <= %d", $time );
            $wpdb->query( $sql );
        }

        public function clean_old_messages()
        {
            global $wpdb;

            $old_days = (int) Better_Messages()->settings['deleteOldMessages'];

            if( $old_days > 0 ){
                $old_time = strtotime("-$old_days days");

                if ($old_time === false) {
                    return;
                }

                $batch_size = apply_filters( 'better_messages_delete_old_messages_batch_size', 100 );

                $table = bm_get_table('messages');

                $sql = $wpdb->prepare("
                SELECT `id`, `thread_id`, `created_at`
                FROM `{$table}`
                WHERE LEFT(`created_at`, 10) <= %d
                ORDER BY `{$table}`.`created_at` ASC
                LIMIT 0, %d", $old_time, $batch_size);

                $old_messages = $wpdb->get_results( $sql );

                if( !empty( $old_messages ) ) {
                    $this->delete_messages( $old_messages );
                }
            }
        }

        private function delete_messages( $messages )
        {
            $last_deleted = [];

            foreach( $messages as $message ) {
                $thread_id = (int) $message->thread_id;

                Better_Messages()->functions->delete_message( (int) $message->id, $thread_id, false, 'delete');

                $last_deleted[ $thread_id ] = $message->created_at;
            }

            foreach( $last_deleted as $thread_id => $created_at ) {
                Better_Messages()->functions->note_emptied_thread( $thread_id, $created_at );

                do_action( 'better_messages_thread_updated', $thread_id );
            }
        }

        public function clean_orphaned_bulk_attachments(){
            global $wpdb;

            $two_hours_ago = strtotime('-2 hours');

            $sql = $wpdb->prepare("
                SELECT `posts`.ID
                FROM {$wpdb->posts} `posts`
                INNER JOIN {$wpdb->postmeta} `bulk_meta`
                    ON `posts`.ID = `bulk_meta`.post_id
                    AND `bulk_meta`.meta_key = 'bp-better-messages-bulk-attachment'
                INNER JOIN {$wpdb->postmeta} `time_meta`
                    ON `posts`.ID = `time_meta`.post_id
                    AND `time_meta`.meta_key = 'bp-better-messages-upload-time'
                    AND `time_meta`.meta_value <= %d
                WHERE `posts`.post_type = 'attachment'
                LIMIT 50
            ", $two_hours_ago );

            $orphaned = $wpdb->get_col( $sql );

            if ( ! empty( $orphaned ) ) {
                foreach ( $orphaned as $attachment_id ) {
                    wp_delete_attachment( (int) $attachment_id, true );
                }
            }
        }

        public function clean_old_voice_messages()
        {
            $this->clean_old_media_messages(
                'bpbm_voice_messages',
                (int) Better_Messages()->settings['voiceMessagesAutoDelete'],
                Better_Messages()->settings['voiceMessagesAutoDeleteMode'],
                '<!-- BM-VOICE-MESSAGE-EXPIRED -->',
                'better_messages_delete_old_voice_messages_batch_size'
            );
        }

        public function clean_old_video_messages()
        {
            $this->clean_old_media_messages(
                'bpbm_video_messages',
                (int) Better_Messages()->settings['videoMessagesAutoDelete'],
                Better_Messages()->settings['videoMessagesAutoDeleteMode'],
                '<!-- BM-VIDEO-MESSAGE-EXPIRED -->',
                'better_messages_delete_old_video_messages_batch_size'
            );
        }

        private function clean_old_media_messages( $meta_key, $days, $mode, $expired_marker, $batch_filter )
        {
            if ( $days <= 0 ) {
                return;
            }

            $old_time = strtotime( "-$days days" );

            if ( $old_time === false ) {
                return;
            }

            global $wpdb;

            $batch_size   = apply_filters( $batch_filter, 100 );
            $table        = bm_get_table( 'messages' );
            $meta_table   = bm_get_table( 'meta' );

            $sql = $wpdb->prepare(
                "SELECT m.`id`, m.`thread_id`, m.`created_at`
                 FROM `{$table}` m
                 INNER JOIN `{$meta_table}` mm
                    ON m.`id` = mm.`bm_message_id`
                    AND mm.`meta_key` = %s
                 WHERE LEFT(m.`created_at`, 10) <= %d
                 ORDER BY m.`created_at` ASC
                 LIMIT 0, %d",
                $meta_key,
                $old_time,
                $batch_size
            );

            $old_messages = $wpdb->get_results( $sql );

            if ( empty( $old_messages ) ) {
                return;
            }

            if ( $mode === 'complete' ) {
                $this->delete_messages( $old_messages );
            } else {
                foreach ( array_map( 'intval', wp_list_pluck( $old_messages, 'id' ) ) as $message_id ) {
                    $message = Better_Messages()->functions->get_message( $message_id );

                    if ( ! $message ) {
                        continue;
                    }

                    $attachment_id = Better_Messages()->functions->get_message_meta( $message_id, $meta_key, true );

                    if ( $attachment_id ) {
                        Better_Messages()->network->of_files( $message_id, function () use ( $attachment_id, $message_id ) {
                            if ( ! Better_Messages()->network->is_file_of( $attachment_id, $message_id ) ) {
                                return;
                            }

                            $file_path = get_attached_file( (int) $attachment_id );
                            wp_delete_attachment( (int) $attachment_id, true );
                            if ( $file_path && function_exists( 'Better_Messages_Files' ) ) {
                                Better_Messages()->files->cleanup_empty_directories( $file_path );
                            }
                        } );

                        if ( ! Better_Messages()->network->knows_files_site( $message_id ) ) {
                            Better_Messages()->network->keep_files_left( $message_id );
                        }
                    }

                    Better_Messages()->functions->delete_message_meta( $message_id, $meta_key );

                    Better_Messages()->functions->update_message( array(
                        'sender_id'    => $message->sender_id,
                        'thread_id'    => $message->thread_id,
                        'message_id'   => $message_id,
                        'content'      => $expired_marker,
                        'send_push'    => false,
                        'mobile_push'  => false,
                        'count_unread' => false,
                    ) );
                }
            }
        }

        public function clean_inactive_chat_users()
        {
            $chat_ids = get_posts( array(
                'post_type'      => 'bpbm-chat',
                'post_status'    => array( 'publish', 'draft' ),
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ) );

            if ( empty( $chat_ids ) ) {
                return;
            }

            global $wpdb;

            $batch_size  = (int) apply_filters( 'better_messages_clean_inactive_chat_users_batch_size', 100 );
            $exclude_ids = (array) apply_filters( 'better_messages_clean_inactive_chat_users_exclude_user_ids', array() );
            $exclude_ids = array_map( 'intval', $exclude_ids );

            if ( $batch_size <= 0 ) {
                return;
            }

            $recipients_table = bm_get_table( 'recipients' );
            $bm_users_table   = bm_get_table( 'users' );
            $messages_table   = bm_get_table( 'messages' );
            $roles_table      = bm_get_table( 'roles' );

            foreach ( $chat_ids as $chat_id ) {
                $settings = Better_Messages()->chats->get_chat_settings( (int) $chat_id );

                if ( $settings['auto_remove_inactive'] !== '1' ) {
                    continue;
                }

                $days = (int) $settings['auto_remove_inactive_days'];
                if ( $days <= 0 ) {
                    continue;
                }

                $mode = $settings['auto_remove_inactive_mode'];
                if ( ! in_array( $mode, Better_Messages_Chats::AUTO_REMOVE_INACTIVE_MODES, true ) ) {
                    $mode = 'site';
                }

                $thread_id = Better_Messages()->chats->get_chat_thread_id( (int) $chat_id );
                if ( ! $thread_id ) {
                    continue;
                }

                $cutoff_unix = strtotime( "-{$days} days" );
                if ( $cutoff_unix === false ) {
                    continue;
                }
                $cutoff_datetime = gmdate( 'Y-m-d H:i:s', $cutoff_unix );

                $roles_filter   = is_array( $settings['auto_remove_inactive_roles'] ) ? $settings['auto_remove_inactive_roles'] : array();

                $except_sql = '';

                if ( isset( $settings['auto_remove_inactive_roles_mode'] ) && $settings['auto_remove_inactive_roles_mode'] === 'restrict' && ! empty( $roles_filter ) ) {
                    $except_sql = Better_Messages()->chats->deny_users_sql( array_merge( $roles_filter, array( 'administrator' ) ), 'r.user_id' );

                    if ( in_array( 'bm-guest', $roles_filter, true ) ) {
                        $except_sql .= ' AND r.user_id >= 0';
                    }

                    $roles_filter = array();
                }

                $include_guests = in_array( 'bm-guest', $roles_filter, true );
                $wp_roles       = array_values( array_diff( $roles_filter, array( 'bm-guest' ) ) );

                $participant_join  = '';
                $participant_where = '';
                $participant_args  = array();

                if ( empty( $roles_filter ) ) {
                    $participant_where = " AND ( ( r.user_id >= 0 AND u.ID IS NOT NULL ) OR ( r.user_id < 0 ) )" . $except_sql;
                } elseif ( $include_guests && empty( $wp_roles ) ) {
                    $participant_where = " AND r.user_id < 0";
                } else {
                    $role_placeholders = implode( ',', array_fill( 0, count( $wp_roles ), '%s' ) );
                    $join_type         = $include_guests ? 'LEFT JOIN' : 'INNER JOIN';
                    $participant_join  = " {$join_type} `{$roles_table}` br ON br.user_id = r.user_id AND br.role IN ({$role_placeholders})";
                    $participant_args  = $wp_roles;

                    if ( $include_guests ) {
                        $participant_where = " AND ( r.user_id < 0 OR ( r.user_id >= 0 AND u.ID IS NOT NULL AND br.user_id IS NOT NULL ) )";
                    } else {
                        $participant_where = " AND r.user_id >= 0 AND u.ID IS NOT NULL AND br.user_id IS NOT NULL";
                    }
                }

                if ( $mode === 'site' ) {
                    $sql = $wpdb->prepare(
                        "SELECT r.user_id
                         FROM `{$recipients_table}` r
                         LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                         LEFT JOIN `{$bm_users_table}` bmu ON bmu.ID = r.user_id
                         {$participant_join}
                         WHERE r.thread_id = %d
                           AND r.created_at <= %s
                           {$participant_where}
                           AND ( bmu.last_activity IS NULL OR bmu.last_activity < %s )
                         LIMIT %d",
                        array_merge(
                            $participant_args,
                            array( $thread_id, $cutoff_datetime, $cutoff_datetime, $batch_size )
                        )
                    );
                } elseif ( $mode === 'no-message' ) {
                    $sql = $wpdb->prepare(
                        "SELECT r.user_id
                         FROM `{$recipients_table}` r
                         LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                         LEFT JOIN (
                             SELECT sender_id, MAX( LEFT(created_at, 10) ) AS last_msg_unix
                             FROM `{$messages_table}`
                             WHERE thread_id = %d
                             GROUP BY sender_id
                         ) lm ON lm.sender_id = r.user_id
                         {$participant_join}
                         WHERE r.thread_id = %d
                           AND r.created_at <= %s
                           {$participant_where}
                           AND ( lm.last_msg_unix IS NULL OR lm.last_msg_unix < %d )
                         LIMIT %d",
                        array_merge(
                            array( $thread_id ),
                            $participant_args,
                            array( $thread_id, $cutoff_datetime, $cutoff_unix, $batch_size )
                        )
                    );
                } else {
                    $sql = $wpdb->prepare(
                        "SELECT r.user_id
                         FROM `{$recipients_table}` r
                         LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id
                         {$participant_join}
                         WHERE r.thread_id = %d
                           AND r.created_at <= %s
                           {$participant_where}
                           AND r.last_read < %s
                         LIMIT %d",
                        array_merge(
                            $participant_args,
                            array( $thread_id, $cutoff_datetime, $cutoff_datetime, $batch_size )
                        )
                    );
                }

                $user_ids = array_map( 'intval', $wpdb->get_col( $sql ) );

                $moderators = Better_Messages()->functions->get_moderators( $thread_id );

                foreach ( $user_ids as $user_id ) {
                    if ( in_array( $user_id, $exclude_ids, true ) ) {
                        continue;
                    }

                    if ( in_array( $user_id, $moderators, true ) ) {
                        continue;
                    }

                    if ( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                        continue;
                    }

                    if ( isset( Better_Messages()->system_messages ) ) {
                        Better_Messages()->system_messages->suppress_user_left( $thread_id, $user_id );
                    }

                    Better_Messages()->functions->remove_participant_from_thread( $thread_id, $user_id );
                }
            }
        }

        public function clean_chat_rooms_auto_cleanup()
        {
            $chat_ids = get_posts( array(
                'post_type'      => 'bpbm-chat',
                'post_status'    => array( 'publish', 'draft' ),
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_key'       => 'bpbm-chat-auto-cleanup',
                'meta_compare'   => 'EXISTS',
            ) );

            if ( empty( $chat_ids ) ) {
                return;
            }

            $max_batches = (int) apply_filters( 'better_messages_auto_cleanup_max_batches', 20 );
            $batch_size  = (int) apply_filters( 'better_messages_auto_cleanup_batch_size', 100 );

            if ( $max_batches <= 0 || $batch_size <= 0 ) {
                return;
            }

            foreach ( $chat_ids as $chat_id ) {
                $chat_id  = (int) $chat_id;
                $settings = Better_Messages()->chats->get_chat_settings( $chat_id );
                $mode     = $settings['auto_cleanup'];

                if ( ! in_array( $mode, Better_Messages_Chats::AUTO_CLEANUP_MODES, true ) ) {
                    delete_post_meta( $chat_id, 'bpbm-chat-auto-cleanup' );
                    continue;
                }

                $thread_id = Better_Messages()->chats->get_chat_thread_id( $chat_id );

                if ( ! $thread_id ) {
                    continue;
                }

                if ( $mode === 'schedule' ) {
                    $this->auto_cleanup_scheduled_wipe( $chat_id, $thread_id, $settings, $max_batches, $batch_size );
                } else {
                    $this->auto_cleanup_limit_trim( $chat_id, $thread_id, $settings, $max_batches, $batch_size );
                }
            }
        }

        private function auto_cleanup_scheduled_wipe( $chat_id, $thread_id, $settings, $max_batches, $batch_size )
        {
            $occurrences = Better_Messages()->chats->get_auto_cleanup_occurrences( $settings );

            if ( ! $occurrences ) {
                return;
            }

            $last_run = (int) get_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run', true );

            if ( $last_run >= $occurrences['previous'] ) {
                return;
            }

            global $wpdb;

            $messages_table = bm_get_table( 'messages' );

            $latest_content = $wpdb->get_var( $wpdb->prepare(
                "SELECT `message` FROM `{$messages_table}` WHERE `thread_id` = %d ORDER BY `created_at` DESC LIMIT 1",
                $thread_id
            ) );

            if ( $latest_content === null || strpos( (string) $latest_content, '<!-- BM-SYSTEM-MESSAGE:history_cleared' ) === 0 ) {
                update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run', (string) time() );
                return;
            }

            $deleted_total = 0;
            $done          = false;

            for ( $i = 0; $i < $max_batches; $i++ ) {
                $result = Better_Messages()->chats->clear_thread_messages( $thread_id, $batch_size );

                $deleted_total += $result['deleted'];

                if ( $result['done'] ) {
                    $done = true;
                    break;
                }

                if ( $result['deleted'] === 0 ) {
                    break;
                }
            }

            if ( ! $done ) {
                return;
            }

            if ( $deleted_total > 0 ) {
                Better_Messages()->functions->send_system_message( $thread_id, 'history_cleared', array() );
                update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-cleaned', (string) time() );
            }

            update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-run', (string) time() );

            do_action( 'better_messages_chat_room_auto_cleanup', $thread_id, $chat_id, 'schedule', $deleted_total );
        }

        private function auto_cleanup_limit_trim( $chat_id, $thread_id, $settings, $max_batches, $batch_size )
        {
            global $wpdb;

            $messages_table = bm_get_table( 'messages' );

            $limit = max( 1, (int) $settings['auto_cleanup_limit'] );

            $count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$messages_table}` WHERE `thread_id` = %d",
                $thread_id
            ) );

            $excess = $count - $limit;

            if ( $excess <= 0 ) {
                return;
            }

            $to_delete = min( $excess, $max_batches * $batch_size );

            $message_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `{$messages_table}` WHERE `thread_id` = %d ORDER BY `created_at` ASC LIMIT %d",
                $thread_id, $to_delete
            ) ) );

            if ( empty( $message_ids ) ) {
                return;
            }

            foreach ( $message_ids as $message_id ) {
                Better_Messages()->functions->delete_message( $message_id, $thread_id, false, 'delete' );
            }

            update_post_meta( $chat_id, 'bpbm-chat-auto-cleanup-last-cleaned', (string) time() );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_chat_room_auto_cleanup', $thread_id, $chat_id, 'limit', count( $message_ids ) );
        }

        public function clean_preview_messages(){
            global $wpdb;

            $one_hour_ago = Better_Messages()->functions->to_microtime( strtotime('-1 hour') );
            $table        = bm_get_table('messages');
            $meta_table   = bm_get_table('meta');

            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `{$table}` WHERE `thread_id` = 0 AND `created_at` <= %d",
                $one_hour_ago
            ) );

            if ( ! empty( $ids ) ) {
                $placeholders = implode( ',', array_map( 'intval', $ids ) );
                $wpdb->query( "DELETE FROM `{$meta_table}` WHERE `bm_message_id` IN ({$placeholders})" );
                $wpdb->query( "DELETE FROM `{$table}` WHERE `id` IN ({$placeholders})" );
            }
        }
    }

endif;

function Better_Messages_Cleaner()
{
    return Better_Messages_Cleaner::instance();
}
