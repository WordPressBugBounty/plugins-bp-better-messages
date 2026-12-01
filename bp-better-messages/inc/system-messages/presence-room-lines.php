<?php
defined( 'ABSPATH' ) || exit;

if ( ! trait_exists( 'Better_Messages_Presence_Room_Lines' ) ):

    trait Better_Messages_Presence_Room_Lines
    {
        private function presence_room_line( $thread_id, $event_type, $event_data, $user_id )
        {
            $zone  = array_values( $this->get_transient_zone( $thread_id ) );
            $merge = $this->tidies_join_leave() ? $this->presence_merge_seconds( $thread_id ) : 0;

            $this->join_leave_line( $thread_id, $event_type, $event_data, $zone, $user_id, $merge, 5 );
        }

        private function presence_merge_seconds( $thread_id )
        {
            return max( 0, (int) apply_filters( 'better_messages_presence_line_merge_seconds', 300, (int) $thread_id ) );
        }

        public function presence_leave_grace()
        {
            return min( 300, max( 0, (int) apply_filters( 'better_messages_presence_leave_grace', 30 ) ) );
        }

        public function presence_leave_graces( $thread_ids )
        {
            $graces = array();

            foreach ( (array) $thread_ids as $thread_id ) {
                $chat_id = (int) Better_Messages()->functions->get_thread_meta( (int) $thread_id, 'chat_id' );
                if ( $chat_id <= 0 ) {
                    continue;
                }

                $own = Better_Messages_Chats()->get_chat_settings( $chat_id )['presence_leave_delay'] ?? '';
                if ( is_numeric( $own ) ) {
                    $graces[ (string) (int) $thread_id ] = min( 300, max( 0, (int) $own ) );
                }
            }

            return $graces;
        }

        public static function is_presence_line( $system_data )
        {
            return is_array( $system_data ) && ! empty( $system_data['presence_ids'] );
        }
    }

endif;
