<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Chat_Room_Previews' ) ) :

    class Better_Messages_Chat_Room_Previews {

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Chat_Room_Previews();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'better_messages_before_message_delete', array( $this, 'last_message_changed' ), 10, 2 );
            add_action( 'better_messages_message_edited', array( $this, 'last_message_changed' ), 10, 2 );
        }

        public function last_message_changed( $message_id, $thread_id = 0 ) {
            global $wpdb;

            if ( ! Better_Messages()->realtime || (int) $message_id < 1 ) {
                return;
            }

            $messages = bm_get_table( 'messages' );

            if ( (int) $thread_id < 1 ) {
                $thread_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT `thread_id` FROM `{$messages}` WHERE `id` = %d", $message_id ) );
            }

            if ( (int) $thread_id < 1 || Better_Messages()->functions->get_thread_type( (int) $thread_id ) !== 'chat-room' ) {
                return;
            }

            $newest = $wpdb->get_var( $wpdb->prepare( "SELECT `id` FROM `{$messages}` WHERE `thread_id` = %d ORDER BY `created_at` DESC LIMIT 1", $thread_id ) );

            if ( (int) $newest === (int) $message_id ) {
                Better_Messages_Chats()->room_changed( 0, (int) $thread_id );
            }
        }

        public function add( array $list, $user_id ) {
            if ( ( Better_Messages()->settings['chatRoomsShowLastMessage'] ?? '0' ) !== '1' ) {
                return $list;
            }

            $user_id = (int) $user_id;
            $threads = array();

            foreach ( $list['items'] as $index => $room ) {
                if ( is_array( $room ) && $this->may_read( $room, $user_id ) ) {
                    $threads[ $index ] = (int) $room['thread_id'];
                }
            }

            $list['users']      = array();
            $list['previewsAt'] = Better_Messages()->functions->get_microtime();

            if ( empty( $threads ) ) {
                return $list;
            }

            $by_thread = array();
            $last      = $this->last_message_ids( array_values( $threads ), $user_id );

            if ( ! empty( $last ) ) {
                Better_Messages()->functions->prime_user_items( array_column( $last, 'sender_id' ) );

                $found         = Better_Messages()->api->get_messages( 0, array_column( $last, 'id' ) );
                $list['users'] = $found['users'];

                foreach ( $found['messages'] as $message ) {
                    unset( $message->temp_id );
                    $by_thread[ (int) $message->thread_id ] = $message;
                }
            }

            foreach ( $threads as $index => $thread_id ) {
                $list['items'][ $index ]['lastMessage'] = isset( $by_thread[ $thread_id ] ) ? $by_thread[ $thread_id ] : null;
            }

            return $list;
        }

        private function may_read( array $room, $user_id ) {
            if ( empty( $room['chat_id'] ) || empty( $room['thread_id'] ) || ! empty( $room['loginRequired'] ) ) {
                return false;
            }

            $chats   = Better_Messages_Chats();
            $chat_id = (int) $room['chat_id'];

            if ( $chats->is_guest_kept_out( $user_id, $chat_id ) ) {
                return false;
            }

            if ( $chats->is_ephemeral_chat( $chat_id ) ) {
                return $chats->user_can_read( $user_id, $chat_id );
            }

            $settings = $chats->get_chat_settings( $chat_id );

            return $settings['only_joined_can_read'] !== '1'
                || ! empty( $room['isJoined'] )
                || ( $user_id > 0 && user_can( $user_id, 'manage_options' ) )
                || Better_Messages()->functions->is_thread_moderator( (int) $room['thread_id'], $user_id );
        }

        private function last_message_ids( array $thread_ids, $user_id ) {
            global $wpdb;

            $messages = bm_get_table( 'messages' );
            $threads  = bm_get_table( 'threads' );

            $pending = user_can( $user_id, 'bm_can_administrate' )
                ? ''
                : $wpdb->prepare( 'AND ( `newest`.`is_pending` != 1 OR `newest`.`sender_id` = %d )', $user_id );

            return $wpdb->get_results(
                "SELECT `messages`.`id`, `messages`.`sender_id`
                 FROM (
                    SELECT (
                        SELECT `newest`.`id`
                        FROM `{$messages}` `newest`
                        WHERE `newest`.`thread_id` = `threads`.`id` {$pending}
                        ORDER BY `newest`.`created_at` DESC
                        LIMIT 1
                    ) AS `id`
                    FROM `{$threads}` `threads`
                    WHERE `threads`.`id` IN (" . implode( ',', array_map( 'intval', $thread_ids ) ) . ")
                 ) `last`
                 INNER JOIN `{$messages}` `messages` ON `messages`.`id` = `last`.`id`"
            );
        }
    }

endif;

function Better_Messages_Chat_Room_Previews() {
    return Better_Messages_Chat_Room_Previews::instance();
}
