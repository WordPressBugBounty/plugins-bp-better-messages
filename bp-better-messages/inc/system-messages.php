<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/system-messages/regular-room-lines.php';
require_once __DIR__ . '/system-messages/presence-room-lines.php';

if ( ! class_exists( 'Better_Messages_System_Messages' ) ):

    class Better_Messages_System_Messages
    {
        use Better_Messages_Regular_Room_Lines, Better_Messages_Presence_Room_Lines;

        private $suppress_user_left = array();

        private $presence_event = null;

        private $presence_rows = array( '', 0 );

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_System_Messages();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'better_messages_participant_added',        array( $this, 'on_participant_added' ),        10, 3 );
            add_action( 'better_messages_participant_removed',      array( $this, 'on_participant_removed' ),      10, 2 );
            add_action( 'better_messages_thread_subject_changed',   array( $this, 'on_subject_changed' ),          10, 3 );
            add_action( 'added_post_meta',                          array( $this, 'on_chat_room_thumbnail_meta' ), 10, 4 );
            add_action( 'updated_post_meta',                        array( $this, 'on_chat_room_thumbnail_meta' ), 10, 4 );
            add_action( 'better_messages_user_promoted',            array( $this, 'on_user_promoted' ),            10, 3 );
            add_action( 'better_messages_user_demoted',             array( $this, 'on_user_demoted' ),             10, 3 );
            add_action( 'better_messages_user_kicked',              array( $this, 'on_user_kicked' ),              10, 3 );
            add_action( 'better_messages_user_muted',               array( $this, 'on_user_muted' ),               10, 4 );
            add_action( 'better_messages_user_banned',              array( $this, 'on_user_banned' ),              10, 4 );
            add_action( 'better_messages_group_call_joined',        array( $this, 'on_group_call_joined' ),        10, 4 );
            add_filter( 'better_messages_rest_message_meta',        array( $this, 'drop_missing_actor' ),          11, 4 );
        }

        public function suppress_user_left( $thread_id, $user_id )
        {
            $this->suppress_user_left[ (int) $thread_id . ':' . (int) $user_id ] = true;
        }

        private function cooldown_window( $thread_id, $event_type, $user_id )
        {
            $default = (int) ( Better_Messages()->settings['systemMessagesUserCooldownSeconds'] ?? 86400 );

            return (int) apply_filters(
                'better_messages_system_message_user_cooldown_seconds',
                $default,
                $event_type,
                $thread_id,
                $user_id
            );
        }

        private function cooldown_allows( $thread_id, $event_type, $user_id )
        {
            $user_id = (int) $user_id;

            if ( $user_id === 0 ) {
                return true;
            }

            $window = $this->cooldown_window( $thread_id, $event_type, $user_id );

            if ( $window <= 0 ) {
                return true;
            }

            $last_emit = (int) Better_Messages()->functions->get_thread_meta( $thread_id, '_bm_sysmsg_user_' . $event_type . '_' . $user_id );

            return ! ( $last_emit && ( $this->now() - $last_emit ) < $window );
        }

        private function now()
        {
            return $this->presence_event !== null ? (int) floor( $this->presence_event['at'] / 1000 ) : time();
        }

        private function rate_limits( $thread_id, $event_type, $default_max )
        {
            $max = (int) apply_filters(
                'better_messages_system_message_thread_rate_max',
                $default_max,
                $event_type,
                $thread_id
            );

            $window = (int) apply_filters(
                'better_messages_system_message_thread_rate_seconds',
                300,
                $event_type,
                $thread_id
            );

            return array( $max, $window );
        }

        private function rate_timestamps( $thread_id, $event_type, $window )
        {
            $raw    = Better_Messages()->functions->get_thread_meta( $thread_id, '_bm_sysmsg_rate_' . $event_type );
            $cutoff = $this->now() - $window;

            $timestamps = array();
            if ( is_string( $raw ) && $raw !== '' ) {
                foreach ( explode( ',', $raw ) as $ts ) {
                    $ts = (int) $ts;
                    if ( $ts >= $cutoff ) {
                        $timestamps[] = $ts;
                    }
                }
            }

            return $timestamps;
        }

        private function rate_allows( $thread_id, $event_type, $default_max = 5 )
        {
            list( $max, $window ) = $this->rate_limits( $thread_id, $event_type, $default_max );

            if ( $max <= 0 || $window <= 0 ) {
                return true;
            }

            $now = $this->now();

            return count( array_filter( $this->rate_timestamps( $thread_id, $event_type, $window ), function ( $ts ) use ( $now ) {
                return $ts <= $now;
            } ) ) < $max;
        }

        private function record_line( $thread_id, $event_type, $user_id, $default_max = 5 )
        {
            $user_id = (int) $user_id;

            if ( $user_id !== 0 && $this->cooldown_window( $thread_id, $event_type, $user_id ) > 0 ) {
                Better_Messages()->functions->update_thread_meta( $thread_id, '_bm_sysmsg_user_' . $event_type . '_' . $user_id, $this->now() );
            }

            list( $max, $window ) = $this->rate_limits( $thread_id, $event_type, $default_max );

            if ( $max > 0 && $window > 0 ) {
                $timestamps   = $this->rate_timestamps( $thread_id, $event_type, $window );
                $timestamps[] = $this->now();
                Better_Messages()->functions->update_thread_meta( $thread_id, '_bm_sysmsg_rate_' . $event_type, implode( ',', $timestamps ) );
            }
        }

        private function get_transient_zone( $thread_id )
        {
            global $wpdb;
            $table = bm_get_table( 'messages' );

            $until = $this->presence_event !== null ? (int) $this->presence_event['at'] * 10 : PHP_INT_MAX;

            $sql = $wpdb->prepare(
                "SELECT * FROM `{$table}`
                 WHERE thread_id = %d
                   AND sender_id = 0
                   AND created_at <= %d
                   AND created_at > COALESCE(
                       ( SELECT MAX(created_at) FROM `{$table}` WHERE thread_id = %d AND sender_id != 0 AND created_at <= %d ),
                       0
                   )
                 ORDER BY created_at ASC",
                (int) $thread_id,
                $until,
                (int) $thread_id,
                $until
            );

            $rows = $wpdb->get_results( $sql );
            return is_array( $rows ) ? $rows : array();
        }

        private function row_event_type( $row )
        {
            if ( ! isset( $row->message ) || ! is_string( $row->message ) ) {
                return null;
            }
            if ( preg_match( '/<!-- BM-SYSTEM-MESSAGE:(\w+)/', $row->message, $m ) ) {
                return $m[1];
            }
            return null;
        }

        private function row_users( $row )
        {
            return $this->data_users( Better_Messages()->functions->get_message_meta( (int) $row->id, 'system_data', true ) );
        }

        private function data_users( $data )
        {
            if ( ! is_array( $data ) ) {
                return array();
            }

            if ( isset( $data['users'] ) && is_array( $data['users'] ) ) {
                $out = array();
                foreach ( $data['users'] as $u ) {
                    if ( is_array( $u ) && isset( $u['user_id'] ) ) {
                        $out[] = $this->normalize_user_entry( $u );
                    }
                }
                return $out;
            }

            if ( isset( $data['user_id'] ) ) {
                return array( $this->normalize_user_entry( $data ) );
            }

            return array();
        }

        private function normalize_user_entry( $entry )
        {
            $out = array(
                'user_id'   => (int) ( $entry['user_id'] ?? 0 ),
                'user_name' => (string) ( $entry['user_name'] ?? '' ),
            );
            if ( isset( $entry['actor_id'] ) && (int) $entry['actor_id'] !== 0 ) {
                $out['actor_id']   = (int) $entry['actor_id'];
                $out['actor_name'] = (string) ( $entry['actor_name'] ?? '' );
            }
            return $out;
        }

        private function find_user_index( $users, $user_id )
        {
            $user_id = (int) $user_id;
            foreach ( $users as $i => $u ) {
                if ( (int) ( $u['user_id'] ?? 0 ) === $user_id ) {
                    return $i;
                }
            }
            return -1;
        }

        private function build_user_entry_from_event( $event_data )
        {
            return $this->normalize_user_entry( $event_data );
        }

        private function persist_users( $row, $thread_id, $users, $extra = array() )
        {
            $existing = Better_Messages()->functions->get_message_meta( (int) $row->id, 'system_data', true );
            if ( ! is_array( $existing ) ) {
                $existing = array();
            }

            $existing = array_merge( $existing, $extra );
            $existing['users'] = array_values( $users );

            if ( ! empty( $users ) ) {
                $first = $users[0];
                $existing['user_id']   = (int) ( $first['user_id'] ?? 0 );
                $existing['user_name'] = (string) ( $first['user_name'] ?? '' );
                if ( isset( $first['actor_id'] ) ) {
                    $existing['actor_id']   = (int) $first['actor_id'];
                    $existing['actor_name'] = (string) ( $first['actor_name'] ?? '' );
                } else {
                    unset( $existing['actor_id'], $existing['actor_name'] );
                }
            }

            Better_Messages()->functions->update_message_meta( (int) $row->id, 'system_data', $existing );
            Better_Messages()->functions->update_message_update_time( (int) $row->id );
            do_action( 'better_messages_message_meta_updated', (int) $thread_id, (int) $row->id, 'system_data', $existing );
        }

        private function persist_data( $row, $thread_id, $data )
        {
            Better_Messages()->functions->update_message_meta( (int) $row->id, 'system_data', $data );
            Better_Messages()->functions->update_message_update_time( (int) $row->id );
            do_action( 'better_messages_message_meta_updated', (int) $thread_id, (int) $row->id, 'system_data', $data );
        }

        private function delete_system_row( $row, $thread_id = 0 )
        {
            $thread_id = (int) ( $thread_id ?: ( $row->thread_id ?? 0 ) );
            $event_type = $this->row_event_type( $row );

            if ( $thread_id > 0 && $event_type !== null ) {
                foreach ( $this->row_users( $row ) as $u ) {
                    $this->clear_user_cooldown( $thread_id, $event_type, (int) ( $u['user_id'] ?? 0 ) );
                }
            }

            Better_Messages()->functions->delete_message( (int) $row->id, $thread_id, true, 'delete' );
        }

        private function clear_user_cooldown( $thread_id, $event_type, $user_id )
        {
            if ( $user_id === 0 || $event_type === null ) {
                return;
            }
            Better_Messages()->functions->delete_thread_meta( $thread_id, '_bm_sysmsg_user_' . $event_type . '_' . $user_id );
        }

        private function gates_pass_for_emit( $thread_id, $event_type, $user_id = 0, $default_rate_max = 5 )
        {
            if ( $user_id !== 0 && ! $this->cooldown_allows( $thread_id, $event_type, $user_id ) ) {
                return false;
            }
            if ( ! $this->rate_allows( $thread_id, $event_type, $default_rate_max ) ) {
                return false;
            }
            $this->record_line( $thread_id, $event_type, $user_id, $default_rate_max );
            return true;
        }

        private function is_presence_room( $thread_id )
        {
            return Better_Messages_Chats()->is_ephemeral_thread( $thread_id );
        }

        private function join_leave_line( $thread_id, $event_type, $event_data, $zone, $user_id, $merge_within, $rate_max )
        {
            $last = empty( $zone ) ? null : $zone[ count( $zone ) - 1 ];

            if ( $merge_within !== 0 && $last !== null && $this->row_event_type( $last ) === $event_type
                && ( $merge_within === null || $this->row_changed_within( $last, $merge_within ) ) ) {
                $this->put_on_line( $last, $thread_id, $event_data );
                return;
            }

            if ( $user_id !== 0 && ! $this->cooldown_allows( $thread_id, $event_type, $user_id ) ) {
                return;
            }

            if ( ! $this->rate_allows( $thread_id, $event_type, $rate_max ) ) {
                for ( $i = count( $zone ) - 1; $i >= 0; $i-- ) {
                    if ( $this->row_event_type( $zone[ $i ] ) === $event_type ) {
                        $this->put_on_line( $zone[ $i ], $thread_id, $event_data );
                        return;
                    }
                }
            }

            $overrides = array();

            if ( $this->presence_event !== null ) {
                $temp_id = 'tmp_pl_' . $this->presence_event['key'] . ( $this->presence_event['rows'] > 0 ? '_' . ( $user_id < 0 ? 'g' . abs( $user_id ) : $user_id ) : '' );

                $this->presence_event['rows']++;

                if ( $this->line_written( $thread_id, $temp_id ) ) {
                    return;
                }
                $event_data['presence_ids'] = array( $this->presence_event['key'] );
                $event_data['presence_at']  = (int) $this->presence_event['at'];
                $overrides = array( 'created_at' => (int) $this->presence_event['at'] * 10, 'temp_id' => $temp_id );
            }

            $this->record_line( $thread_id, $event_type, $user_id, $rate_max );
            $event_data['users'] = array( $this->build_user_entry_from_event( $event_data ) );
            Better_Messages()->functions->send_system_message( $thread_id, $event_type, $event_data, $overrides );
        }

        private function line_written( $thread_id, $temp_id )
        {
            global $wpdb;

            return (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT `id` FROM `" . bm_get_table( 'messages' ) . "` WHERE `thread_id` = %d AND `temp_id` = %s LIMIT 1",
                (int) $thread_id,
                $temp_id
            ) );
        }

        private function put_on_line( $row, $thread_id, $event_data )
        {
            $users = $this->row_users( $row );
            $extra = array();
            $known = $this->find_user_index( $users, (int) ( $event_data['user_id'] ?? 0 ) ) !== -1;

            if ( $this->presence_event !== null ) {
                $data = Better_Messages()->functions->get_message_meta( (int) $row->id, 'system_data', true );
                $ids  = is_array( $data ) && isset( $data['presence_ids'] ) && is_array( $data['presence_ids'] ) ? $data['presence_ids'] : array();

                if ( ! in_array( $this->presence_event['key'], $ids, true ) ) {
                    $ids[] = $this->presence_event['key'];
                    $extra = array( 'presence_ids' => array_slice( $ids, -50 ), 'presence_at' => (int) $this->presence_event['at'] );
                }
            }

            if ( $known && empty( $extra ) ) {
                return;
            }

            if ( ! $known ) {
                $users[] = $this->build_user_entry_from_event( $event_data );
            }

            $this->persist_users( $row, $thread_id, $users, $extra );
        }

        private function row_changed_within( $row, $seconds )
        {
            if ( $this->presence_event !== null ) {
                $data  = Better_Messages()->functions->get_message_meta( (int) $row->id, 'system_data', true );
                $stamp = is_array( $data ) && ! empty( $data['presence_at'] )
                    ? (int) floor( (int) $data['presence_at'] / 1000 )
                    : (int) floor( (int) ( $row->created_at ?? 0 ) / 10000 );

                return $stamp > 0 && abs( $this->now() - $stamp ) <= (int) $seconds;
            }

            $stamp = max( (int) ( $row->updated_at ?? 0 ), (int) ( $row->created_at ?? 0 ) );

            return $stamp > 0 && ( time() - (int) floor( $stamp / 10000 ) ) <= (int) $seconds;
        }

        private function tidies_join_leave()
        {
            return ( Better_Messages()->settings['systemMessagesTidyJoinLeave'] ?? '1' ) !== '0';
        }

        private function emit_event( $thread_id, $event_type, $event_data, $user_id = 0 )
        {
            if ( $event_type === 'user_joined' || $event_type === 'user_left' ) {
                if ( $this->is_presence_room( $thread_id ) ) {
                    $this->presence_room_line( $thread_id, $event_type, $event_data, $user_id );
                } else {
                    $this->regular_room_line( $thread_id, $event_type, $event_data, $user_id );
                }
                return;
            }

            $zone = $this->get_transient_zone( $thread_id );

            switch ( $event_type ) {
                case 'user_promoted':
                    $this->emit_with_cancel( $thread_id, 'user_promoted', 'user_demoted', $event_data, $zone, $user_id );
                    return;
                case 'user_demoted':
                    $this->emit_with_cancel( $thread_id, 'user_demoted', 'user_promoted', $event_data, $zone, $user_id );
                    return;
                case 'user_muted':
                    $this->emit_with_cancel( $thread_id, 'user_muted', null, $event_data, $zone, $user_id );
                    return;
                case 'user_kicked':
                case 'user_banned':
                    $this->emit_kick_or_ban( $thread_id, $event_type, $event_data, $zone, $user_id );
                    return;
                case 'subject_changed':
                    $this->emit_subject_changed( $thread_id, $event_data, $zone );
                    return;
                case 'image_changed':
                    $this->emit_image_changed( $thread_id, $event_data, $zone );
                    return;
            }

            if ( $this->gates_pass_for_emit( $thread_id, $event_type, $user_id ) ) {
                Better_Messages()->functions->send_system_message( $thread_id, $event_type, $event_data );
            }
        }

        private function emit_with_cancel( $thread_id, $event_type, $opposite_type, $event_data, $zone, $user_id )
        {
            $new_user_id = (int) ( $event_data['user_id'] ?? 0 );

            if ( $opposite_type !== null ) {
                foreach ( $zone as $row ) {
                    if ( $this->row_event_type( $row ) !== $opposite_type ) {
                        continue;
                    }
                    $users = $this->row_users( $row );
                    $idx   = $this->find_user_index( $users, $new_user_id );
                    if ( $idx === -1 ) {
                        continue;
                    }
                    array_splice( $users, $idx, 1 );
                    $this->clear_user_cooldown( $thread_id, $opposite_type, $new_user_id );
                    if ( empty( $users ) ) {
                        $this->delete_system_row( $row, $thread_id );
                    } else {
                        $this->persist_users( $row, $thread_id, $users );
                    }
                    return;
                }
            }

            if ( $this->add_to_line( $thread_id, $event_type, $event_data, $zone ) ) {
                return;
            }

            if ( ! $this->gates_pass_for_emit( $thread_id, $event_type, $user_id ) ) {
                return;
            }

            $event_data['users'] = array( $this->build_user_entry_from_event( $event_data ) );
            Better_Messages()->functions->send_system_message( $thread_id, $event_type, $event_data );
        }

        private function emit_kick_or_ban( $thread_id, $event_type, $event_data, $zone, $user_id )
        {
            $new_user_id = (int) ( $event_data['user_id'] ?? 0 );
            $take_back   = ! $this->is_presence_room( $thread_id ) && $this->regular_kick_takes_join_back();

            foreach ( $take_back ? $zone : array() as $row ) {
                if ( $this->row_event_type( $row ) !== 'user_joined' ) {
                    continue;
                }
                $users = $this->row_users( $row );
                $idx   = $this->find_user_index( $users, $new_user_id );
                if ( $idx === -1 ) {
                    continue;
                }
                array_splice( $users, $idx, 1 );
                $this->clear_user_cooldown( $thread_id, 'user_joined', $new_user_id );
                if ( empty( $users ) ) {
                    $this->delete_system_row( $row, $thread_id );
                } else {
                    $this->persist_users( $row, $thread_id, $users );
                }
                break;
            }

            $zone = $this->get_transient_zone( $thread_id );

            if ( $this->add_to_line( $thread_id, $event_type, $event_data, $zone ) ) {
                return;
            }

            if ( ! $this->gates_pass_for_emit( $thread_id, $event_type, $user_id ) ) {
                return;
            }

            $event_data['users'] = array( $this->build_user_entry_from_event( $event_data ) );
            Better_Messages()->functions->send_system_message( $thread_id, $event_type, $event_data );
        }

        private function add_to_line( $thread_id, $event_type, $event_data, $zone )
        {
            $new_user_id = (int) ( $event_data['user_id'] ?? 0 );
            $entry       = $this->build_user_entry_from_event( $event_data );
            $by_actor    = in_array( $event_type, self::$actor_events, true ) && $this->shows_actor();
            $line        = null;

            foreach ( $zone as $row ) {
                if ( $this->row_event_type( $row ) !== $event_type ) {
                    continue;
                }
                $users = $this->row_users( $row );
                if ( $this->find_user_index( $users, $new_user_id ) !== -1 ) {
                    return true;
                }
                if ( ! $by_actor ) {
                    $line = array( $row, $users );
                    break;
                }
                if ( $line === null && $this->common_actor( $users ) === (int) ( $entry['actor_id'] ?? 0 ) ) {
                    $line = array( $row, $users );
                }
            }

            if ( $line === null ) {
                return false;
            }

            list( $row, $users ) = $line;
            $users[] = $entry;
            $this->persist_users( $row, $thread_id, $users );
            return true;
        }

        private function emit_subject_changed( $thread_id, $event_data, $zone )
        {
            foreach ( $zone as $row ) {
                if ( $this->row_event_type( $row ) !== 'subject_changed' ) {
                    continue;
                }
                $existing = Better_Messages()->functions->get_message_meta( (int) $row->id, 'system_data', true );
                if ( ! is_array( $existing ) ) {
                    $existing = array();
                }
                $existing['new_subject'] = (string) ( $event_data['new_subject'] ?? '' );
                $existing['user_id']     = (int) ( $event_data['user_id'] ?? 0 );
                $existing['user_name']   = (string) ( $event_data['user_name'] ?? '' );
                $this->persist_data( $row, $thread_id, $existing );
                return;
            }

            if ( ! $this->gates_pass_for_emit( $thread_id, 'subject_changed', 0 ) ) {
                return;
            }

            Better_Messages()->functions->send_system_message( $thread_id, 'subject_changed', $event_data );
        }

        private function emit_image_changed( $thread_id, $event_data, $zone )
        {
            foreach ( $zone as $row ) {
                if ( $this->row_event_type( $row ) === 'image_changed' ) {
                    return;
                }
            }

            if ( ! $this->gates_pass_for_emit( $thread_id, 'image_changed', 0 ) ) {
                return;
            }

            Better_Messages()->functions->send_system_message( $thread_id, 'image_changed', $event_data );
        }

        private static $event_setting_keys = array(
            'user_joined'      => 'enableSystemMessagesUserJoined',
            'user_left'        => 'enableSystemMessagesUserLeft',
            'subject_changed'  => 'enableSystemMessagesSubjectChanged',
            'image_changed'    => 'enableSystemMessagesImageChanged',
            'user_promoted'    => 'enableSystemMessagesUserPromoted',
            'user_demoted'     => 'enableSystemMessagesUserDemoted',
            'user_kicked'      => 'enableSystemMessagesUserKicked',
            'user_muted'       => 'enableSystemMessagesUserMuted',
            'user_banned'      => 'enableSystemMessagesUserBanned',
            'call_started'     => 'enableSystemMessagesCallStarted',
        );

        public static function get_event_keys()
        {
            return array_keys( self::$event_setting_keys );
        }

        private static $actor_events = array( 'user_kicked', 'user_muted', 'user_banned' );

        public function shows_actor()
        {
            return ( Better_Messages()->settings['systemMessagesShowActor'] ?? '0' ) === '1';
        }

        private function common_actor( $users )
        {
            $actor_id = 0;

            foreach ( $users as $u ) {
                $id = (int) ( $u['actor_id'] ?? 0 );
                if ( $id === 0 || ( $actor_id !== 0 && $id !== $actor_id ) ) {
                    return 0;
                }
                $actor_id = $id;
            }

            if ( $actor_id !== 0 && $this->find_user_index( $users, $actor_id ) !== -1 ) {
                return 0;
            }

            return $actor_id;
        }

        public function line_actor( $type, $data )
        {
            if ( ! in_array( $type, self::$actor_events, true ) || ! $this->shows_actor() ) {
                return 0;
            }

            $actor_id = $this->common_actor( $this->data_users( $data ) );

            if ( $actor_id === 0 || ! Better_Messages()->functions->is_valid_user_id( $actor_id ) ) {
                return 0;
            }

            return $actor_id;
        }

        public function moderation_text( $type, $data )
        {
            if ( ! in_array( $type, self::$actor_events, true ) ) {
                return '';
            }

            $data = is_array( $data ) ? $data : array();
            $name = isset( $data['user_name'] ) ? trim( wp_strip_all_tags( html_entity_decode( (string) $data['user_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) : '';
            $name = $name !== '' ? $name : __( 'A user', 'bp-better-messages' );

            $actor_id = $this->line_actor( $type, $data );

            if ( $actor_id !== 0 ) {
                $actor = Better_Messages()->functions->get_plain_name( $actor_id );

                if ( $actor !== '' ) {
                    switch ( $type ) {
                        case 'user_kicked':
                            return sprintf( __( '%1$s was removed from the conversation by %2$s', 'bp-better-messages' ), $name, $actor );
                        case 'user_muted':
                            return sprintf( __( '%1$s was muted by %2$s', 'bp-better-messages' ), $name, $actor );
                        default:
                            return sprintf( __( '%1$s was banned by %2$s', 'bp-better-messages' ), $name, $actor );
                    }
                }
            }

            switch ( $type ) {
                case 'user_kicked':
                    return sprintf( __( '%s was removed from the conversation', 'bp-better-messages' ), $name );
                case 'user_muted':
                    return sprintf( __( '%s was muted', 'bp-better-messages' ), $name );
                default:
                    return sprintf( __( '%s was banned', 'bp-better-messages' ), $name );
            }
        }

        public function drop_missing_actor( $meta, $message_id, $thread_id, $message_content )
        {
            if ( ! is_array( $meta ) || ! isset( $meta['systemData'] ) || ! is_array( $meta['systemData'] ) || ! $this->shows_actor() ) {
                return $meta;
            }

            if ( ! is_string( $message_content ) || ! preg_match( '/^<!-- BM-SYSTEM-MESSAGE:(\w+)/', $message_content, $m ) || ! in_array( $m[1], self::$actor_events, true ) ) {
                return $meta;
            }

            $actor_id = $this->common_actor( $this->data_users( $meta['systemData'] ) );

            if ( $actor_id === 0 || Better_Messages()->functions->is_valid_user_id( $actor_id ) ) {
                return $meta;
            }

            $data = $meta['systemData'];
            unset( $data['actor_id'], $data['actor_name'] );

            if ( isset( $data['users'] ) && is_array( $data['users'] ) ) {
                foreach ( $data['users'] as $i => $u ) {
                    if ( is_array( $u ) ) {
                        unset( $data['users'][ $i ]['actor_id'], $data['users'][ $i ]['actor_name'] );
                    }
                }
            }

            $meta['systemData'] = $data;

            return $meta;
        }

        public function get_thread_payload( $thread_id, $type, $participants_count, $is_moderator )
        {
            $thread_id = (int) $thread_id;

            $allow_override = ( Better_Messages()->settings['enableSystemMessagesOverride'] ?? '1' ) === '1';
            $can_override   = (bool) (
                $is_moderator
                && $allow_override
                && $type !== 'chat-room'
                && ( $type !== 'thread' || $participants_count > 2 )
            );

            $stored   = Better_Messages()->functions->get_thread_meta( $thread_id, 'enable_system_messages' );
            $override = $stored === 'yes' ? true : ( $stored === 'no' ? false : null );

            return [
                'enabled'     => (bool) $this->is_enabled_for_thread( $thread_id ),
                'canOverride' => $can_override,
                'override'    => $override,
            ];
        }

        public function should_emit( $thread_id, $event_type = null )
        {
            $thread_id = (int) $thread_id;
            if ( $thread_id <= 0 ) {
                return false;
            }

            if ( $event_type !== null && ! isset( self::$event_setting_keys[ $event_type ] ) ) {
                return false;
            }

            return (bool) apply_filters( 'better_messages_system_message_should_emit', $this->event_enabled( $thread_id, $event_type ), $thread_id, $event_type );
        }

        private function event_enabled( $thread_id, $event_type )
        {
            if ( ! $this->is_enabled_for_thread( $thread_id ) ) {
                return false;
            }

            if ( $event_type !== null ) {
                if ( $this->is_event_disabled_for_chat_room( $thread_id, $event_type ) ) {
                    return false;
                }

                $global_enabled = ( Better_Messages()->settings['enableSystemMessages'] ?? '0' ) === '1';
                if ( $global_enabled ) {
                    $key = self::$event_setting_keys[ $event_type ];
                    if ( ( Better_Messages()->settings[ $key ] ?? '1' ) !== '1' ) {
                        return false;
                    }
                }
            }

            return true;
        }

        private function is_event_disabled_for_chat_room( $thread_id, $event_type )
        {
            if ( Better_Messages()->functions->get_thread_type( $thread_id ) !== 'chat-room' ) {
                return false;
            }

            $disabled = Better_Messages()->functions->get_thread_meta( $thread_id, 'system_messages_disabled_types' );

            if ( ! is_array( $disabled ) ) {
                return false;
            }

            return in_array( $event_type, $disabled, true );
        }

        private function is_enabled_for_thread( $thread_id )
        {
            $global_enabled = ( Better_Messages()->settings['enableSystemMessages'] ?? '0' ) === '1';
            $allow_override = ( Better_Messages()->settings['enableSystemMessagesOverride'] ?? '1' ) === '1';

            if ( ! $allow_override ) {
                return $global_enabled;
            }

            $thread_setting = Better_Messages()->functions->get_thread_meta( $thread_id, 'enable_system_messages' );

            if ( $thread_setting === 'no' ) {
                return false;
            }

            if ( $thread_setting === 'yes' ) {
                if ( $global_enabled ) {
                    return true;
                }
                return Better_Messages()->functions->get_thread_type( $thread_id ) === 'chat-room';
            }

            return $global_enabled;
        }

        public function on_participant_added( $thread_id, $user_id, $context = '' )
        {
            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;

            if ( ! $this->should_emit( $thread_id, 'user_joined' ) ) {
                return;
            }

            if ( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return;
            }

            $data = array(
                'user_id'   => $user_id,
                'user_name' => Better_Messages()->functions->get_name( $user_id ),
            );

            if ( $context !== 'admin' ) {
                $actor_id = (int) Better_Messages()->functions->get_current_user_id();
                if ( $actor_id !== 0 && $actor_id !== $user_id && ! Better_Messages()->functions->is_ai_bot_user( $actor_id ) ) {
                    $data['actor_id']   = $actor_id;
                    $data['actor_name'] = Better_Messages()->functions->get_name( $actor_id );
                }
            }

            $this->emit_event( $thread_id, 'user_joined', $data, $user_id );
        }

        public function on_participant_removed( $thread_id, $user_id )
        {
            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;

            $key = $thread_id . ':' . $user_id;
            if ( isset( $this->suppress_user_left[ $key ] ) ) {
                unset( $this->suppress_user_left[ $key ] );
                return;
            }

            if ( ! $this->should_emit( $thread_id, 'user_left' ) ) {
                return;
            }

            if ( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return;
            }

            $name = Better_Messages()->functions->get_name( $user_id );

            $this->emit_event( $thread_id, 'user_left', array(
                'user_id'   => $user_id,
                'user_name' => $name,
            ), $user_id );
        }

        public function on_room_presence( $thread_id, $user_id, $event_type, $event = null )
        {
            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;

            if ( $user_id === 0 || ! in_array( $event_type, array( 'user_joined', 'user_left' ), true ) ) {
                return;
            }

            if ( is_array( $event ) && ! empty( $event['at'] ) && ! empty( $event['key'] ) ) {
                $key = (string) $event['key'];

                if ( $this->presence_rows[0] !== $key ) {
                    $this->presence_rows = array( $key, 0 );
                }

                $this->presence_event = array( 'at' => (int) $event['at'], 'key' => $key, 'rows' => $this->presence_rows[1] );

                try {
                    $this->room_presence( $thread_id, $user_id, $event_type );
                } finally {
                    $this->presence_rows  = array( $key, $this->presence_event['rows'] );
                    $this->presence_event = null;
                }

                return;
            }

            $this->room_presence( $thread_id, $user_id, $event_type );
        }

        private function room_presence( $thread_id, $user_id, $event_type )
        {

            if ( ! $this->should_emit( $thread_id, $event_type ) ) {
                return;
            }

            if ( ! Better_Messages()->functions->is_valid_user_id( $user_id ) || Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return;
            }

            if ( Better_Messages_Chats()->is_user_banned_in_thread( $thread_id, $user_id ) ) {
                return;
            }

            $this->emit_event( $thread_id, $event_type, array(
                'user_id'   => $user_id,
                'user_name' => Better_Messages()->functions->get_name( $user_id ),
            ), $user_id );
        }

        public function on_subject_changed( $thread_id, $new_subject, $old_subject )
        {
            $thread_id = (int) $thread_id;

            if ( ! $this->should_emit( $thread_id, 'subject_changed' ) ) {
                return;
            }

            $actor_id   = (int) Better_Messages()->functions->get_current_user_id();
            $actor_name = $actor_id !== 0 ? Better_Messages()->functions->get_name( $actor_id ) : '';

            $this->emit_event( $thread_id, 'subject_changed', array(
                'user_id'     => $actor_id,
                'user_name'   => $actor_name,
                'new_subject' => (string) $new_subject,
                'old_subject' => (string) $old_subject,
            ) );
        }

        public function on_chat_room_thumbnail_meta( $meta_id, $object_id, $meta_key, $meta_value )
        {
            if ( $meta_key !== '_thumbnail_id' ) {
                return;
            }

            $post_id = (int) $object_id;
            if ( $post_id <= 0 ) {
                return;
            }

            if ( get_post_type( $post_id ) !== 'bpbm-chat' ) {
                return;
            }

            if ( ! isset( Better_Messages()->chats ) ) {
                return;
            }

            $thread_id = (int) Better_Messages()->chats->get_chat_thread_id( $post_id );
            if ( $thread_id <= 0 ) {
                return;
            }

            if ( ! $this->should_emit( $thread_id, 'image_changed' ) ) {
                return;
            }

            $this->emit_event( $thread_id, 'image_changed', array() );
        }

        public function on_user_promoted( $thread_id, $user_id, $actor_id = 0 )
        {
            $this->emit_moderation_event( $thread_id, $user_id, $actor_id, 'user_promoted' );
        }

        public function on_user_demoted( $thread_id, $user_id, $actor_id = 0 )
        {
            $this->emit_moderation_event( $thread_id, $user_id, $actor_id, 'user_demoted' );
        }

        public function on_user_kicked( $thread_id, $user_id, $actor_id = 0 )
        {
            $this->emit_moderation_event( $thread_id, $user_id, $actor_id, 'user_kicked' );
        }

        public function on_user_muted( $thread_id, $user_id, $actor_id = 0, $expiration = 0 )
        {
            $this->emit_moderation_event( $thread_id, $user_id, $actor_id, 'user_muted', array(
                'expiration' => (int) $expiration,
            ) );
        }

        public function on_user_banned( $thread_id, $user_id, $actor_id = 0, $expiration = 0 )
        {
            $this->emit_moderation_event( $thread_id, $user_id, $actor_id, 'user_banned', array(
                'expiration' => (int) $expiration,
            ) );
        }

        private function emit_moderation_event( $thread_id, $user_id, $actor_id, $event_type, $extra = array() )
        {
            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;
            $actor_id  = (int) $actor_id;

            if ( ! $this->should_emit( $thread_id, $event_type ) ) {
                return;
            }

            if ( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return;
            }

            if ( $actor_id !== 0 && Better_Messages()->functions->is_ai_bot_user( $actor_id ) ) {
                return;
            }

            $data = array(
                'user_id'    => $user_id,
                'user_name'  => Better_Messages()->functions->get_name( $user_id ),
                'actor_id'   => $actor_id,
                'actor_name' => $actor_id !== 0 ? Better_Messages()->functions->get_name( $actor_id ) : '',
            );

            if ( ! empty( $extra ) ) {
                $data = array_merge( $data, $extra );
            }

            $this->emit_event( $thread_id, $event_type, $data, $user_id );
        }

        public function on_group_call_joined( $thread_id, $type, $user_id, $is_room_start )
        {
            if ( ! $is_room_start ) {
                return;
            }

            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;

            if ( $user_id !== 0 && Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return;
            }

            if ( ! $this->should_emit( $thread_id, 'call_started' ) ) {
                return;
            }

            if ( isset( Better_Messages()->chats ) && Better_Messages()->chats->drop_in_type_of_thread( $thread_id ) !== '' ) {
                return;
            }

            $call_type = ( $type === 'video' ) ? 'video' : 'audio';

            $alert = $this->call_alert_allowed( $thread_id, $user_id );

            $debounce_window = (int) apply_filters( 'better_messages_call_started_debounce_seconds', 300, $thread_id );
            if ( $debounce_window > 0 ) {
                $debounced = Better_Messages()->functions->with_lock( 'call_started|' . $thread_id . '|' . $call_type, function () use ( $thread_id, $call_type, $alert, $debounce_window ) {
                    wp_cache_delete( $thread_id, 'bm_thread_meta' );

                    $last_emit = (int) Better_Messages()->functions->get_thread_meta( $thread_id, '_bm_call_started_emit_' . $call_type );
                    if ( ! $alert && $last_emit && ( time() - $last_emit ) < $debounce_window ) {
                        return true;
                    }
                    Better_Messages()->functions->update_thread_meta( $thread_id, '_bm_call_started_emit_' . $call_type, time() );

                    return false;
                } );

                if ( $debounced ) {
                    return;
                }
            }

            $data = array(
                'user_id'   => $user_id,
                'user_name' => $user_id !== 0 ? Better_Messages()->functions->get_name( $user_id ) : '',
                'call_type' => $call_type,
            );

            $overrides = array();

            if ( $alert ) {
                $name  = Better_Messages()->functions->get_plain_name( $user_id );
                $title = $call_type === 'audio'
                    ? sprintf( __( '%s started an audio call', 'bp-better-messages' ), $name )
                    : sprintf( __( '%s started a video call', 'bp-better-messages' ), $name );

                $overrides = array(
                    'count_unread'    => true,
                    'show_on_site'    => true,
                    'send_push'       => true,
                    'mobile_push'     => true,
                    'notification'    => array(
                        'title' => $title,
                        'body'  => wp_strip_all_tags( html_entity_decode( Better_Messages()->functions->get_thread_title( $thread_id ) ) ),
                        'call'  => array(
                            'user_id' => $user_id,
                            'holds'   => 'name',
                            'plain'   => $call_type === 'audio'
                                ? _x( 'A group audio call has started', 'Push notification', 'bp-better-messages' )
                                : _x( 'A group video call has started', 'Push notification', 'bp-better-messages' ),
                        ),
                    ),
                    'notify_everyone' => true,
                    'notify_exclude'  => array( $user_id ),
                    'unread_exclude'  => array( $user_id ),
                    'meta_data'       => array( 'broadcast_alert' => $user_id ),
                );

                $this->record_call_alert( $thread_id, $user_id );
            }

            Better_Messages()->functions->send_system_message( $thread_id, 'call_started', $data, $overrides + array( 'is_call' => true ) );
        }

        public function call_alert_allowed( $thread_id, $user_id )
        {
            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;

            $allowed = $user_id > 0 && ! Better_Messages()->functions->is_ai_bot_user( $user_id );

            if ( $allowed ) {
                $room = Better_Messages()->functions->get_thread_meta( $thread_id, 'call_alerts' );

                if ( $room === 'off' ) {
                    $allowed = false;
                } else if ( $room !== 'on' ) {
                    $allowed = ( Better_Messages()->settings['groupCallAlerts'] ?? '1' ) === '1';
                }
            }

            if ( $allowed && Better_Messages()->notification_levels->is_thread_locked( $thread_id ) ) {
                $allowed = false;
            }

            if ( $allowed ) {
                $minutes  = isset( Better_Messages()->settings['groupCallAlertsCooldown'] ) ? max( 0, (int) Better_Messages()->settings['groupCallAlertsCooldown'] ) : 30;
                $cooldown = (int) apply_filters( 'better_messages_call_alert_cooldown_seconds', $minutes * MINUTE_IN_SECONDS, $thread_id );
                $last     = (int) Better_Messages()->functions->get_thread_meta( $thread_id, '_bm_call_alert_sent' );

                if ( $cooldown > 0 && $last > 0 && ( time() - $last ) < $cooldown ) {
                    $allowed = false;
                }
            }

            if ( $allowed ) {
                $per_hour = isset( Better_Messages()->settings['groupCallAlertsUserLimit'] ) ? max( 0, (int) Better_Messages()->settings['groupCallAlertsUserLimit'] ) : 3;
                $limit    = (int) apply_filters( 'better_messages_call_alert_user_limit', $per_hour, $user_id );

                if ( $limit > 0 && count( $this->recent_call_alerts( $user_id ) ) >= $limit ) {
                    $allowed = false;
                }
            }

            return (bool) apply_filters( 'better_messages_group_call_alert_allowed', $allowed, $thread_id, $user_id );
        }

        private function recent_call_alerts( $user_id )
        {
            $sent = Better_Messages()->functions->get_user_meta( $user_id, 'bm_call_alerts_sent', true );

            if ( ! is_array( $sent ) ) {
                return array();
            }

            $since = time() - HOUR_IN_SECONDS;

            return array_values( array_filter( array_map( 'intval', $sent ), function ( $time ) use ( $since ) {
                return $time > $since;
            } ) );
        }

        private function record_call_alert( $thread_id, $user_id )
        {
            Better_Messages()->functions->update_thread_meta( $thread_id, '_bm_call_alert_sent', time() );

            $sent   = $this->recent_call_alerts( $user_id );
            $sent[] = time();

            Better_Messages()->functions->update_user_meta( $user_id, 'bm_call_alerts_sent', $sent );
        }
    }

endif;

function Better_Messages_System_Messages()
{
    return Better_Messages_System_Messages::instance();
}
