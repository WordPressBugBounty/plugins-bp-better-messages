<?php
defined( 'ABSPATH' ) || exit;

if ( ! trait_exists( 'Better_Messages_Regular_Room_Lines' ) ):

    trait Better_Messages_Regular_Room_Lines
    {
        private function regular_room_line( $thread_id, $event_type, $event_data, $user_id )
        {
            if ( ! $this->tidies_join_leave() ) {
                if ( $this->gates_pass_for_emit( $thread_id, $event_type, $user_id, 0 ) ) {
                    $event_data['users'] = array( $this->build_user_entry_from_event( $event_data ) );
                    Better_Messages()->functions->send_system_message( $thread_id, $event_type, $event_data );
                }
                return;
            }

            $zone     = array_values( $this->get_transient_zone( $thread_id ) );
            $person   = (int) ( $event_data['user_id'] ?? 0 );
            $opposite = $event_type === 'user_joined' ? 'user_left' : 'user_joined';

            foreach ( $zone as $row ) {
                if ( $this->row_event_type( $row ) !== $opposite ) {
                    continue;
                }

                $users = $this->row_users( $row );
                $index = $this->find_user_index( $users, $person );

                if ( $index === -1 ) {
                    continue;
                }

                array_splice( $users, $index, 1 );
                $this->clear_user_cooldown( $thread_id, $opposite, $person );

                if ( empty( $users ) ) {
                    $this->delete_system_row( $row, $thread_id );
                } else {
                    $this->persist_users( $row, $thread_id, $users );
                }

                return;
            }

            foreach ( $zone as $row ) {
                if ( $this->row_event_type( $row ) === $event_type && $this->find_user_index( $this->row_users( $row ), $person ) !== -1 ) {
                    return;
                }
            }

            $this->join_leave_line( $thread_id, $event_type, $event_data, $zone, $user_id, null, 5 );
        }

        private function regular_kick_takes_join_back()
        {
            return $this->tidies_join_leave();
        }
    }

endif;
