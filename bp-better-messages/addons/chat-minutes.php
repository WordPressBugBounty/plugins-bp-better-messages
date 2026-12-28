<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Chat_Minutes' ) ):

    class Better_Messages_Chat_Minutes {

        const DB_VERSION = 3.22;

        const OPEN = 'better_messages_chat_minutes_open';
        const TASK = 'better_messages_chat_minutes_job';

        const TIMES = array( 'since', 'counted', 'upto', 'free', 'funded', 'member_at', 'person_at', 'member_ran', 'person_ran', 'owed', 'typed', 'quiet' );

        const BESIDE = array( 'still', 'rated' );

        const READER = 'chat_minutes_reader';

        const MORE = 5;
        const KEPT = 90 * DAY_IN_SECONDS * 1000;

        public $clock = 0;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Chat_Minutes();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'better_messages_before_message_send', array( $this, 'before_writing' ), 10, 2 );
            add_action( 'better_messages_message_sent', array( $this, 'written' ), 20 );
            add_action( 'better_messages_user_blocked', array( $this, 'blocked' ), 10, 2 );
            add_action( 'better_messages_on_deleted_user', array( $this, 'forget' ) );
            add_filter( 'better_messages_private_call_allowed_error', array( $this, 'before_call' ), 10, 2 );
            add_action( 'better_messages_call_created', array( $this, 'call' ), 20, 2 );
            add_action( 'better_messages_register_call_usage', array( $this, 'call' ), 20, 2 );
            add_action( 'better_messages_call_settled', array( $this, 'call_over' ), 20, 2 );
            add_action( 'better_messages_private_call_over', array( $this, 'over_there' ), 20 );
            add_action( self::TASK, array( $this, 'check' ) );
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ) );
            add_filter( 'better_messages_rest_api_update_data', array( $this, 'update_data' ), 10, 2 );
            add_filter( 'better_messages_system_message_text', array( $this, 'line_text' ), 10, 3 );
            add_filter( 'better_messages_admin_system_message', array( $this, 'admin_line_text' ), 10, 3 );
            add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
            add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
        }

        private function table() {
            return bm_get_table( 'chat_minutes' );
        }

        public function on() {
            return has_filter( 'better_messages_chat_minutes' ) && $this->there();
        }

        private function there() {
            return (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION;
        }

        private function any() {
            return $this->on() && 1 === (int) get_option( self::OPEN );
        }

        public function rule( $person, $member, $thread_id, ?array $chat = null ) {
            if ( ! $this->on() || $person < 1 || $member < 1 || $person === $member ) {
                return null;
            }

            $rule = apply_filters( 'better_messages_chat_minutes', null, (int) $person, (int) $member, (int) $thread_id, $chat );

            if ( ! is_array( $rule ) ) {
                return is_wp_error( $rule ) ? false : null;
            }

            $times = array_map(
                static function ( $seconds ) { return min( HOUR_IN_SECONDS, max( 30, (int) $seconds ) ); },
                array_intersect_key( (array) ( $rule['times'] ?? array() ), Better_Messages_Chat_Clock::TIMES )
            );

            return array( 'chats' => min( 5, max( 1, (int) ( $rule['chats'] ?? 1 ) ) ), 'times' => $times + Better_Messages_Chat_Clock::TIMES );
        }

        private function now() {
            return $this->clock > 0 ? (string) (int) $this->clock : "( TIMESTAMPDIFF( MICROSECOND, '1970-01-01 00:00:00', UTC_TIMESTAMP(3) ) DIV 1000 )";
        }

        private function read( $where, array $values, $more = '' ) {
            global $wpdb;

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT *, {$this->now()} AS `now` FROM `{$this->table()}` WHERE $where AND `blog_id` = %d $more", array_merge( $values, array( get_current_blog_id() ) )
            ), ARRAY_A );

            if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
                return null;
            }

            foreach ( $rows as $i => $row ) {
                foreach ( array_merge( array( 'id', 'thread_id', 'member', 'person', 'rev', 'now' ), self::TIMES ) as $name ) {
                    $rows[ $i ][ $name ] = (int) $row[ $name ];
                }

                $times = (array) json_decode( $row['times'], true );

                foreach ( self::BESIDE as $name ) {
                    $rows[ $i ][ $name ] = (int) ( $times[ $name ] ?? 0 );
                }

                $rows[ $i ]['times'] = array_diff_key( $times, array_flip( self::BESIDE ) );
            }

            return $rows;
        }

        private function one( $where, $value ) {
            $rows = $this->read( $where, array( (int) $value ), 'LIMIT 1' );

            return null === $rows ? false : $rows[0] ?? null;
        }

        public function get( $id ) {
            return $this->there() ? $this->one( '`id` = %d', $id ) : null;
        }

        public function open_in( $thread_id ) {
            return $this->any() ? $this->one( '`thread_id` = %d AND `open` = 1', $thread_id ) : null;
        }

        public static function unread( $user_id ) {
            return array( 'id' => 0, 'kind' => 'unread', 'person' => (int) $user_id, 'member' => 0, 'thread_id' => 0, 'type' => '', 'message_id' => 0, 'since' => 0, 'until' => 0, 'turn' => 0 );
        }

        public function rows( $user_id ) {
            $rows = array();
            $none = self::unread( $user_id );
            $open = $this->any() ? $this->read( '( `person` = %d OR `member` = %d ) AND `open` = 1', array( $user_id, $user_id ) ) : array();

            if ( null === $open ) {
                return array( $none );
            }

            foreach ( $open as $row ) {
                $row = self::by_now( $row );

                if ( ! in_array( $row['state'], array( 'paused', 'ended' ), true ) ) {
                    $paid   = $row['person'] === (int) $user_id;
                    $rows[] = array(
                        'kind' => 'chat', 'member' => $paid ? $row['member'] : $row['person'], 'thread_id' => $row['thread_id'], 'type' => $paid ? 'person' : 'member',
                        'left' => max( 0, $row['free'] + $row['funded'] - $row['counted'] ),
                    ) + $none;
                }
            }

            return $rows;
        }

        private static function by_now( array $row ) {
            return Better_Messages_Chat_Clock::at( $row, self::moment( $row ), $row['times'] );
        }

        private static function moment( array $row ) {
            return max( $row['now'], $row['upto'], $row['since'], $row['member_at'], $row['person_at'] );
        }

        private function change( $id, callable $does ) {
            global $wpdb;

            for ( $try = 0; $try < self::MORE; $try++ ) {
                $was = $this->get( $id );
                $row = $was ? $does( $was ) : null;

                if ( ! is_array( $row ) ) {
                    return $row;
                }

                $set = array_diff_assoc( array_intersect_key( $row, array_flip( array_merge( array( 'state', 'why', 'agreement' ), self::TIMES ) ) ), array_diff_key( $was, array( 'times' => 1 ) ) );
                $beside = array_intersect_key( $row, array_flip( self::BESIDE ) );

                if ( array_diff_assoc( $beside, array_intersect_key( $was, $beside ) ) ) {
                    $set['times'] = wp_json_encode( array_filter( $beside ) + $row['times'] );
                }

                if ( ! $set ) {
                    return $row;
                }

                $set['rev'] = $was['rev'] + 1;

                if ( 'ended' === $row['state'] ) {
                    $set['open'] = null;
                }

                if ( $wpdb->update( $this->table(), $set, array( 'id' => $was['id'], 'rev' => $was['rev'] ) ) ) {
                    $row['rev'] = $set['rev'];
                    $this->changed( $was, $row );

                    return $row;
                }
            }

            return null;
        }

        private function changed( array $was, array $row ) {
            $minutes = static function ( array $of ) { return intdiv( Better_Messages_Chat_Clock::paid( $of ), MINUTE_IN_SECONDS * 1000 ); };

            if ( 'ended' === $row['state'] || $minutes( $row ) > $minutes( $was ) ) {
                do_action( 'better_messages_chat_minutes_counted', $row );
            }

            if ( $row['state'] !== $was['state'] || $row['why'] !== $was['why'] || $row['free'] + $row['funded'] !== $was['free'] + $was['funded'] ) {
                $this->tell( $row );
            }

            $counted = intdiv( Better_Messages_Chat_Clock::proven( $row ), 1000 );

            if ( 'ended' === $row['state'] && 'ended' !== $was['state'] && $counted ) {
                $this->say( 'chat_over', $row, array( 'seconds' => $counted ) + ( Better_Messages_Chat_Clock::paid( $row ) ? array( 'chat' => $row['id'] ) : array() ) );
            }

            Better_Messages_Call_Line()->chat_changed( $was, $row );
        }

        private function over( $id ) {
            $chat = $this->get( $id );

            if ( $chat && 'ended' === $chat['state'] ) {
                do_action( 'better_messages_chat_minutes_counted', $chat );
            }
        }

        private function tell( array $row ) {
            $socket = Better_Messages()->websocket;

            if ( ! empty( $socket ) && method_exists( $socket, 'send_realtime_event' ) ) {
                $socket->send_realtime_event( array( $row['member'], $row['person'] ), array( 'type' => 'chat_minutes', 'thread_id' => $row['thread_id'] ) );
            }
        }

        public function does( $id, $who, $what ) {
            return $this->change( $id, static function ( array $row ) use ( $who, $what ) {
                return Better_Messages_Chat_Clock::does( $row, $who, $what, self::moment( $row ), $row['times'] );
            } );
        }

        public function rated( $id ) {
            return $this->change( $id, static function ( array $row ) { return array( 'rated' => 1 ) + $row; } );
        }

        public function look( $id ) {
            return $this->change( $id, static function ( array $row ) { return self::by_now( $row ); } );
        }

        private function no( $code, array $more = array() ) {
            $says = array(
                'state'     => _x( 'This chat has changed meanwhile. Please try again.', 'Paid chat', 'bp-better-messages' ),
                'away'      => _x( 'You both have to be here for that. The clock starts only then.', 'Paid chat', 'bp-better-messages' ),
                'limit'     => _x( 'The approved time is used up. Add time to go on.', 'Paid chat', 'bp-better-messages' ),
                'chat_open' => _x( 'You have another paid chat that isn’t over.', 'Paid chat', 'bp-better-messages' ),
                'chat_busy' => _x( 'They can’t take another paid chat now.', 'Paid chat', 'bp-better-messages' ),
                'none'      => _x( 'There is no paid chat here.', 'Paid chat', 'bp-better-messages' ),
                'failed'    => _x( 'This didn’t work. Please try again.', 'Paid chat', 'bp-better-messages' ),
            );

            return new WP_Error( 'chat_minutes_' . str_replace( 'chat_', '', $code ), $says[ $code ], $more + array( 'status' => 'none' === $code ? 404 : 409 ) );
        }

        public function ask( $thread_id, $member, $minutes, $consent, $ends = 0 ) {
            global $wpdb;

            $line   = Better_Messages_Call_Line();
            $person = $line->other( $thread_id, $member );
            $rule   = $person ? $this->rule( $person, $member, $thread_id ) : null;

            if ( ! $rule || 'not_allowed' === ( Better_Messages()->functions->can_reply_in_conversation( $member, $thread_id )['result'] ?? '' ) ) {
                return $this->no( false === $rule ? 'failed' : 'none' );
            }

            $rows = $this->read( '( `member` = %d OR `thread_id` = %d ) AND `open` = 1', array( $member, $thread_id ) );

            if ( null === $rows ) {
                return $this->no( 'failed' );
            }

            foreach ( $rows as $row ) {
                $other = $this->look( $row['id'] );

                if ( is_array( $other ) && 'paused' === $other['state'] && $other['id'] === $ends && $other['member'] === $member ) {
                    $other = $this->does( $ends, 'member', 'end' );
                }

                if ( ! is_array( $other ) || 'ended' !== $other['state'] ) {
                    return $this->no( 'chat_open', array( 'chat' => $this->view( is_array( $other ) ? $other : $row, $member ) ) );
                }
            }

            $has = null !== $line->rule( $person );
            $id  = $line->alone( $person, function () use ( $wpdb, $line, $has, $thread_id, $member, $person, $rule ) {
                $time = $line->has_time( $person, $member, $rule['chats'], $has );

                if ( ! $time ) {
                    return null === $time ? false : 0;
                }

                $now = (int) $wpdb->get_var( "SELECT {$this->now()}" );

                $quiet = $wpdb->suppress_errors();
                $made  = $wpdb->insert( $this->table(), array(
                    'blog_id' => get_current_blog_id(), 'thread_id' => $thread_id, 'member' => $member, 'person' => $person, 'open' => 1, 'times' => wp_json_encode( $rule['times'] ),
                ) + array_diff_key( Better_Messages_Chat_Clock::ask( $now, 0, 0 ), array_flip( self::BESIDE ) ) );
                $wpdb->suppress_errors( $quiet );
                $id = $made ? (int) $wpdb->insert_id : null;

                $others = $id ? $this->read( '`thread_id` = %d AND `open` = 1 AND `id` <> %d', array( $thread_id, $id ) ) : array();

                if ( $others || null === $others ) {
                    $wpdb->delete( $this->table(), array( 'id' => $id ) );

                    return $others ? null : false;
                }

                return $id;
            } );

            if ( false === $id ) {
                return $this->no( 'failed' );
            }

            if ( ! $id ) {
                return null === $id ? $this->no( 'chat_open', array( 'chat' => null ) ) : $this->no( 'chat_busy', array( 'wait' => $line->wait( $person, $member, $rule['chats'] ) ) );
            }

            $this->open();

            $terms = apply_filters( 'better_messages_chat_minutes_take', null, array( 'chat' => $id, 'thread_id' => $thread_id, 'member' => $member, 'person' => $person, 'minutes' => $minutes, 'consent' => $consent ) );
            $chat  = ! is_array( $terms ) || $terms['free'] + $terms['funded'] < 1 ? null : $this->change( $id, static function ( array $row ) use ( $terms ) {
                return 'asked' !== $row['state'] ? 'state' : array( 'agreement' => (string) $terms['agreement'], 'free' => (int) $terms['free'], 'funded' => (int) $terms['funded'], 'since' => self::moment( $row ), 'member_at' => self::moment( $row ) ) + $row;
            } );

            if ( ! is_array( $chat ) ) {
                if ( 'state' === $chat ) {
                    $this->over( $id );
                } else {
                    $this->does( $id, '', 'end' );
                }

                return is_wp_error( $terms ) ? $terms : $this->no( 'failed' );
            }

            $this->say( 'chat_asked', $chat );

            return $chat;
        }

        public function add( $id, $minutes, $consent ) {
            $was = $this->look( $id );

            if ( ! is_array( $was ) || in_array( $was['state'], array( 'asked', 'ended' ), true ) ) {
                return $this->no( 'state' );
            }

            if ( 'paused' === $was['state'] && 'limit' === $was['why'] && true !== ( $can = $this->can_go_on( $was ) ) ) {
                return $this->answer( $can );
            }

            $terms = apply_filters( 'better_messages_chat_minutes_add', null, array( 'chat' => $id, 'minutes' => $minutes, 'consent' => $consent ) + $was );

            if ( ! is_array( $terms ) ) {
                return is_wp_error( $terms ) ? $terms : $this->no( 'failed' );
            }

            $chat = $this->change( $id, static function ( array $row ) use ( $terms ) {
                return 'ended' === $row['state'] ? 'state' : array( 'funded' => max( $row['funded'], (int) $terms['funded'] ) ) + $row;
            } );

            if ( 'state' === $chat ) {
                $this->over( $id );
            }

            if ( is_array( $chat ) && 'paused' === $chat['state'] && 'limit' === $chat['why'] ) {
                $goes = $this->go_on( $chat );
                $chat = is_array( $goes ) ? $goes : $chat;
            }

            return $this->answer( $chat );
        }

        private function can_go_on( array $chat, ?callable $does = null ) {
            $rule = $this->rule( $chat['person'], $chat['member'], $chat['thread_id'], $chat );
            $line = Better_Messages_Call_Line();

            if ( ! $rule ) {
                return false === $rule ? 'failed' : 'none';
            }

            $has = null !== $line->rule( $chat['person'] );

            return $line->alone( $chat['person'], function () use ( $chat, $rule, $line, $has, $does ) {
                $time = $line->has_time( $chat['person'], $chat['member'], $rule['chats'], $has, true );

                if ( ! $time ) {
                    return null === $time ? 'failed' : $this->taken( $chat );
                }

                return $does ? $does() : true;
            } );
        }

        private function go_on( array $chat ) {
            return $this->can_go_on( $chat, function () use ( $chat ) { return $this->does( $chat['id'], 'member', 'go_on' ); } );
        }

        private function taken( array $chat ) {
            $left = self::by_now( $chat );
            $left = 'paused' === $left['state'] ? (int) ceil( max( 1, $left['since'] + 1000 * ( $chat['times']['paused'] ?? Better_Messages_Chat_Clock::TIMES['paused'] ) - $chat['now'] ) / 60000 ) : 0;

            return ! $left ? 'state' : new WP_Error( 'chat_minutes_busy', sprintf(
                /* translators: %s: number of minutes. */
                _nx( 'Somebody else has their time now. You can go on as soon as that is over. If it takes longer than %s minute, your chat ends, and what you haven’t used comes back.',
                    'Somebody else has their time now. You can go on as soon as that is over. If it takes longer than %s minutes, your chat ends, and what you haven’t used comes back.', $left, 'Paid chat', 'bp-better-messages' ),
                number_format_i18n( $left ) ), array( 'status' => 409 ) );
        }

        private function answer( $chat ) {
            return is_array( $chat ) || is_wp_error( $chat ) ? $chat : $this->no( $chat ? $chat : 'failed' );
        }

        private static function role( array $chat, $user_id ) {
            return $chat['member'] === $user_id ? 'member' : ( $chat['person'] === $user_id ? 'person' : '' );
        }

        public function before_writing( &$args, &$errors ) {
            $thread_id = (int) ( $args['thread_id'] ?? 0 );
            $sender    = (int) ( $args['sender_id'] ?? 0 );
            $chat      = $this->open_in( $thread_id );

            if ( false === $chat && Better_Messages_Call_Line()->other( $thread_id, $sender ) ) {
                $errors['chat_minutes_unread'] = $this->no( 'failed' )->get_error_message();
            } elseif ( $chat && $chat['member'] === $sender && 'paused' === self::by_now( $chat )['state'] ) {
                $errors['chat_minutes'] = _x( 'Your paid chat is paused. Go on with it or end it, and then write.', 'Paid chat', 'bp-better-messages' );
            }
        }

        public function written( $message ) {
            $sender = (int) ( $message->sender_id ?? 0 );
            $chat   = $sender > 0 && $sender === (int) Better_Messages()->functions->get_current_user_id() && false === strpos( (string) $message->message, 'BM-SYSTEM-MESSAGE' ) ? $this->open_in( $message->thread_id ) : null;
            $who    = $chat ? self::role( $chat, $sender ) : '';

            if ( $who ) {
                $this->does( $chat['id'], $who, self::is_beside( (int) $message->id, 'member' === $who ? $chat['person'] : $chat['member'] ) ? 'sign' : 'message' );
            }
        }

        private static function is_beside( $message_id, $reader ) {
            if ( Better_Messages()->functions->get_message_meta( $message_id, 'request_id', true ) ) {
                return true;
            }

            $locked = class_exists( 'Better_Messages_Locked', false ) && function_exists( 'Better_Messages_Locked' ) ? Better_Messages_Locked() : null;

            if ( ! $locked || ! $locked->is_locked( $message_id ) ) {
                return false;
            }

            $send = $locked->sent( $locked->send_of( $message_id ) );

            return ! $send || is_wp_error( $locked->has( $send, $reader ) );
        }

        public function before_call( $error, $thread_id ) {
            return ! $error && false === $this->open_in( $thread_id ) ? $this->no( 'failed' )->get_error_message() : $error;
        }

        public function call( $message_id, $thread_id ) {
            $chat = $this->open_in( $thread_id );

            if ( $chat ) {
                $this->does( $chat['id'], '', Better_Messages()->functions->get_message_meta( $message_id, 'call_finalized', true ) ? 'call_over' : 'call' );
            }
        }

        public function call_over( $message_id, $thread_id ) {
            $chat = $this->open_in( $thread_id );

            if ( $chat ) {
                $this->does( $chat['id'], '', 'call_over' );
            }
        }

        public function over_there( $event ) {
            $call = is_array( $event ) && is_scalar( $event['call_id'] ?? null ) && $this->any() ? Better_Messages()->functions->get_message( (int) $event['call_id'] ) : null;

            if ( $call ) {
                $this->call_over( (int) $call->id, (int) $call->thread_id );
            }
        }

        public function blocked( $user_id, $blocked_id ) {
            $this->end_of( (int) $user_id, (int) $blocked_id );
        }

        public function forget( $user_id ) {
            $this->end_of( (int) $user_id );
        }

        public function end_of( $user_id, $with = 0 ) {
            foreach ( $this->any() ? (array) $this->read( '( `member` = %d OR `person` = %d ) AND `open` = 1', array( $user_id, $user_id ) ) : array() as $chat ) {
                if ( ! $with || self::role( $chat, $with ) ) {
                    $this->does( $chat['id'], '', 'end' );
                }
            }
        }

        public function is_proven( $id ) {
            $chat = $this->get( $id );

            if ( ! $chat ) {
                return array( 'status' => 'pending', 'ms' => 0 );
            }

            $chat = self::by_now( $chat );
            $ms   = Better_Messages_Chat_Clock::paid( $chat );

            if ( 'ended' === $chat['state'] ) {
                return array( 'status' => $ms ? 'delivered' : 'rejected', 'ms' => $ms );
            }

            return array( 'status' => 'asked' === $chat['state'] ? 'pending' : 'running', 'ms' => $ms );
        }

        public function runs_in( $thread_id ) {
            $chat = $this->open_in( $thread_id );

            return false === $chat ? null : self::is_paid_for( $chat );
        }

        private static function is_paid_for( $chat ) {
            return $chat && in_array( self::by_now( $chat )['state'], array( 'runs', 'stands' ), true );
        }

        public function mark( $message ) {
            if ( ! (int) ( $message->sender_id ?? 0 ) && 0 === strpos( (string) ( $message->message ?? '' ), '<!-- BM-SYSTEM-MESSAGE:chat_over ' ) ) {
                Better_Messages()->functions->update_message_update_time( (int) $message->id );
                return;
            }

            $sender = (int) ( $message->sender_id ?? 0 );
            $chat   = $this->open_in( (int) ( $message->thread_id ?? 0 ) );
            $who    = $chat ? self::role( $chat, $sender ) : '';
            $reader = 0;

            if ( false === $chat && $sender > 0 ) {
                $reader = Better_Messages_Call_Line()->other( (int) $message->thread_id, $sender );
            } elseif ( $who && self::is_paid_for( $chat ) ) {
                $reader = 'member' === $who ? $chat['person'] : $chat['member'];
            }

            if ( $reader ) {
                Better_Messages()->functions->update_message_meta( (int) $message->id, self::READER, $reader );
            }
        }

        private function open() {
            foreach ( array( 'alloptions', 'notoptions', self::OPEN ) as $known ) {
                wp_cache_delete( $known, 'options' );
            }

            if ( 1 !== (int) get_option( self::OPEN ) ) {
                update_option( self::OPEN, 1, true );
            }

            $this->register_task();
        }

        public function register_task() {
            $open = (int) ( wp_load_alloptions()[ self::OPEN ] ?? 0 );

            if ( $open && $this->there() && function_exists( 'Better_Messages_Worker' ) ) {
                Better_Messages_Worker()->add_task( self::TASK, 1 === $open ? MINUTE_IN_SECONDS : DAY_IN_SECONDS );
            }
        }

        private function left() {
            global $wpdb;

            $blog = get_current_blog_id();
            $left = $wpdb->get_var( $wpdb->prepare( "SELECT IF( EXISTS( SELECT 1 FROM `{$this->table()}` WHERE `blog_id` = %d AND `open` = 1 ), 1, IF( EXISTS( SELECT 1 FROM `{$this->table()}` WHERE `blog_id` = %d ), 2, 0 ) )", $blog, $blog ) );

            return null === $left ? null : (int) $left;
        }

        public function check() {
            global $wpdb;

            if ( ! $this->there() ) {
                return;
            }

            $table = $this->table();
            $blog  = get_current_blog_id();
            $on    = $this->on();

            foreach ( $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `$table` WHERE `blog_id` = %d AND `open` = 1 AND ( LEAST( `member_at`, `person_at` ) <= {$this->now()} - %d OR %d ) ORDER BY `since` LIMIT 500", $blog, Better_Messages_Chat_Clock::GONE, $on ? 0 : 1
            ) ) as $id ) {
                $on ? $this->look( (int) $id ) : $this->does( (int) $id, '', 'end' );
            }

            $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `blog_id` = %d AND `open` IS NULL AND `since` < {$this->now()} - %d LIMIT 500", $blog, self::KEPT ) );

            foreach ( array( 'first', 'again' ) as $look ) {
                $left = $this->left();

                if ( $left ) {
                    update_option( self::OPEN, $left, true );
                } elseif ( 0 === $left ) {
                    delete_option( self::OPEN );
                }
            }
        }

        public function register_exporter( $exporters ) {
            return $exporters + array( 'better-messages-chat-minutes' => array(
                'exporter_friendly_name' => _x( 'Better Messages: paid chats', 'Paid chat', 'bp-better-messages' ), 'callback' => array( $this, 'export' ),
            ) );
        }

        public function register_eraser( $erasers ) {
            return $erasers + array( 'better-messages-chat-minutes' => array(
                'eraser_friendly_name' => _x( 'Better Messages: paid chats', 'Paid chat', 'bp-better-messages' ), 'callback' => array( $this, 'erase' ),
            ) );
        }

        public function export( $email, $page = 1 ) {
            $user  = $this->there() ? get_user_by( 'email', $email ) : false;
            $rows  = $user ? $this->read( '( `member` = %d OR `person` = %d )', array( $user->ID, $user->ID ), 'ORDER BY `id` LIMIT ' . ( 100 * max( 0, (int) $page - 1 ) ) . ', 100' ) : array();
            $items = array();

            if ( null === $rows ) {
                return $this->no( 'failed' );
            }

            foreach ( $rows as $row ) {
                $items[] = array(
                    'group_id'    => 'better-messages-chat-minutes',
                    'group_label' => _x( 'Paid chats', 'Paid chat', 'bp-better-messages' ),
                    'item_id'     => 'chat-minutes-' . $row['id'],
                    'data'        => array(
                        array( 'name' => _x( 'With', 'Paid chat', 'bp-better-messages' ), 'value' => Better_Messages()->functions->get_plain_name( $row['member'] === $user->ID ? $row['person'] : $row['member'] ) ),
                        array( 'name' => _x( 'Last change', 'Paid chat', 'bp-better-messages' ), 'value' => gmdate( 'Y-m-d H:i:s', intdiv( $row['since'], 1000 ) ) . ' UTC' ),
                        array( 'name' => _x( 'Time counted', 'Paid chat', 'bp-better-messages' ), 'value' => gmdate( 'H:i:s', intdiv( Better_Messages_Chat_Clock::proven( self::by_now( $row ) ), 1000 ) ) ),
                    ),
                );
            }

            return array( 'data' => $items, 'done' => count( $rows ) < 100 );
        }

        public function erase( $email ) {
            global $wpdb;

            $user = $this->there() ? get_user_by( 'email', $email ) : false;
            $gone = 0;
            $kept = 0;

            if ( $user ) {
                $this->end_of( $user->ID );
                $theirs = $wpdb->prepare( '`blog_id` = %d AND ( `member` = %d OR `person` = %d )', get_current_blog_id(), $user->ID, $user->ID );
                $gone   = (int) $wpdb->query( "DELETE FROM `{$this->table()}` WHERE $theirs" . ( $this->on() ? " AND `open` IS NULL AND `since` < {$this->now()} - " . DAY_IN_SECONDS * 1000 : '' ) );
                $kept   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$this->table()}` WHERE $theirs" );
            }

            return array(
                'items_removed'  => $gone > 0,
                'items_retained' => $kept > 0,
                'messages'       => $kept ? array( _x( 'A paid chat that ended within the last day is kept until it is charged. Run this again tomorrow.', 'Paid chat', 'bp-better-messages' ) ) : array(),
                'done'           => true,
            );
        }

        const LINES = array( 'chat_asked', 'chat_over' );

        private function say( $type, array $chat, array $more = array() ) {
            $functions = Better_Messages()->functions;

            if ( ! get_userdata( $chat['member'] ) || ! get_userdata( $chat['person'] ) ) {
                return;
            }

            $loud  = 'chat_asked' === $type && ! Better_Messages()->notification_levels->is_thread_locked( $chat['thread_id'] );
            $until = (int) ceil( ( $chat['times']['asked'] ?? Better_Messages_Chat_Clock::TIMES['asked'] ) / MINUTE_IN_SECONDS );

            $functions->send_system_message( $chat['thread_id'], $type, $more + array(
                'member'      => $chat['member'],
                'member_name' => $functions->get_name( $chat['member'] ),
                'person'      => $chat['person'],
                'person_name' => $functions->get_name( $chat['person'] ),
            ), ! $loud ? array() : array(
                'count_unread'   => true,
                'unread_exclude' => array( $chat['member'] ),
                'show_on_site'   => true,
                'send_push'      => true,
                'mobile_push'    => true,
                'notification'   => array(
                    'title' => wp_strip_all_tags( html_entity_decode( $functions->get_name( $chat['member'] ) ) ),
                    'body'  => sprintf(
                        /* translators: %s: number of minutes. */
                        _nx( 'Asks for a paid chat with you. You can accept for %s minute.', 'Asks for a paid chat with you. You can accept for %s minutes.', $until, 'Paid chat', 'bp-better-messages' ),
                        number_format_i18n( $until )
                    ),
                ),
                'notify_exclude' => array( $chat['member'] ),
            ) );
        }

        public function line_text( $text, $type, $data ) {
            if ( ! is_array( $data ) || ! in_array( $type, self::LINES, true ) ) {
                return $text;
            }

            if ( 'chat_asked' === $type ) {
                /* translators: %s: a person's name. */
                return sprintf( _x( '%s asked for a paid chat', 'Paid chat', 'bp-better-messages' ), wp_strip_all_tags( (string) ( $data['member_name'] ?? '' ) ) );
            }

            $seconds = max( 0, (int) ( $data['seconds'] ?? 0 ) );

            /* translators: %s: how long it was, such as "11:20". */
            return sprintf( _x( 'Paid chat, %s', 'Paid chat', 'bp-better-messages' ), $seconds < HOUR_IN_SECONDS
                ? sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 )
                : sprintf( '%d:%02d:%02d', intdiv( $seconds, HOUR_IN_SECONDS ), intdiv( $seconds, 60 ) % 60, $seconds % 60 ) );
        }

        public function admin_line_text( $html, $type, $message ) {
            $text = in_array( $type, self::LINES, true ) ? $this->line_text( '', $type, Better_Messages()->functions->get_message_meta( (int) $message['id'], 'system_data', true ) ) : '';

            return '' === $text ? $html : '<em>' . esc_html( $text ) . '</em>';
        }

        private function open_of( $user_id ) {
            $open = array();
            $rows = $user_id > 0 && $this->any() ? $this->read( '( `member` = %d OR `person` = %d ) AND `open` = 1', array( $user_id, $user_id ) ) : array();

            if ( null === $rows ) {
                return null;
            }

            foreach ( $rows as $row ) {
                if ( $row['free'] + $row['funded'] && 'ended' !== self::by_now( $row )['state'] ) {
                    $open[] = $row['thread_id'];
                }
            }

            return $open;
        }

        public function script_vars( $vars ) {
            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            if ( $user_id < 1 || ! $this->on() ) {
                return $vars;
            }

            $open = $this->open_of( $user_id );

            if ( $open || null === $open || apply_filters( 'better_messages_chat_minutes_sold', false ) ) {
                $vars['chatMinutes'] = array( 'open' => (array) $open );
            }

            return $vars;
        }

        public function update_data( $data, $user_id ) {
            $open = $this->any() && (int) $user_id > 0 ? $this->open_of( (int) $user_id ) : null;

            return null === $open ? $data : $data + array( 'chatMinutes' => $open );
        }

        private function view( array $chat, $user_id ) {
            $runs = 'runs' === $chat['state'];
            $view = array(
                'id'        => $chat['id'],
                'thread_id' => $chat['thread_id'],
                'role'      => self::role( $chat, $user_id ),
                'state'     => $chat['state'],
                'why'       => $chat['why'],
                'since'     => max( 0, $chat['now'] - $chat['since'] ),
                'until'     => 1000 * ( $chat['times'][ $chat['state'] ] ?? 0 ),
                'counted'   => $chat['counted'],
                'free'      => $chat['free'],
                'left'      => max( 0, $chat['free'] + $chat['funded'] - $chat['counted'] ),
                'still'     => $chat['still'],
                'asks'      => $runs && $chat['now'] - $chat['quiet'] >= 1000 * max( 15, $chat['times']['quiet'] - MINUTE_IN_SECONDS ),
            );

            return apply_filters( 'better_messages_chat_minutes_view', $view, $chat, $user_id );
        }

        public function routes() {
            $thread = array( 'thread_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ) );
            $number = array( 'sanitize_callback' => 'absint', 'default' => 0 );

            register_rest_route( 'better-messages/v1', '/chatMinutes', array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'rest_look' ),
                    'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' ),
                    'args'                => $thread + array( 'minutes' => $number ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'rest_do' ),
                    'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' ),
                    'args'                => $thread + array(
                        'do'      => array( 'required' => true, 'type' => 'string', 'enum' => array( 'ask', 'accept', 'decline', 'sign', 'typing', 'here', 'go_on', 'pause', 'add', 'end' ) ),
                        'chat'    => $number,
                        'ends'    => $number,
                        'minutes' => $number,
                        'consent' => array( 'type' => 'string', 'default' => '' ),
                    ),
                ),
            ) );
        }

        public function rest_look( WP_REST_Request $request ) {
            $thread_id = (int) $request->get_param( 'thread_id' );
            $me        = (int) Better_Messages()->functions->get_current_user_id();
            $person    = $this->on() ? Better_Messages_Call_Line()->other( $thread_id, $me ) : 0;

            if ( ! $person ) {
                return $this->no( 'none' );
            }

            $chat = $this->open_in( $thread_id );

            if ( false === $chat ) {
                return $this->no( 'failed' );
            }

            $chat = $chat ? self::by_now( $chat ) : null;
            $chat = $chat && 'ended' !== $chat['state'] && $chat['free'] + $chat['funded'] ? $chat : null;
            $rule = $chat ? null : $this->rule( $person, $me, $thread_id );
            $may  = $chat ? 'member' === self::role( $chat, $me ) && 'asked' !== $chat['state'] : null !== $rule;

            return array(
                'chat'  => $chat ? $this->view( $chat, $me ) : null,
                'offer' => $may ? apply_filters( 'better_messages_chat_minutes_offer', null, array(
                    'thread_id' => $thread_id, 'person' => $person, 'member' => $me, 'minutes' => (int) $request->get_param( 'minutes' ), 'chat' => $chat,
                ) ) : null,
                'wait'  => $rule ? Better_Messages_Call_Line()->wait( $person, $me, $rule['chats'] ) : null,
                'turn'  => $rule ? Better_Messages_Call_Line()->turn( $person, $me ) : 0,
            );
        }

        public function rest_do( WP_REST_Request $request ) {
            $thread_id = (int) $request->get_param( 'thread_id' );
            $me        = (int) Better_Messages()->functions->get_current_user_id();
            $does      = $request->get_param( 'do' );
            $minutes   = (int) $request->get_param( 'minutes' );
            $consent   = $request->get_param( 'consent' );

            if ( 'ask' === $does ) {
                $done = $this->ask( $thread_id, $me, $minutes, $consent, (int) $request->get_param( 'ends' ) );
            } else {
                $chat = $this->on() ? $this->get( (int) $request->get_param( 'chat' ) ) : null;
                $who  = $chat && $chat['thread_id'] === $thread_id ? self::role( $chat, $me ) : '';

                if ( ! $who ) {
                    return $this->no( false === $chat ? 'failed' : 'none' );
                }

                if ( 'member' !== $who && in_array( $does, array( 'add', 'go_on', 'here' ), true ) ) {
                    $done = $this->no( 'state' );
                } elseif ( 'add' === $does ) {
                    $done = $this->add( $chat['id'], $minutes, $consent );
                } else {
                    $done = $this->answer( 'go_on' === $does ? $this->go_on( $chat ) : $this->does( $chat['id'], $who, $does ) );
                }
            }

            if ( is_wp_error( $done ) ) {
                $data = is_array( $done->get_error_data() ) ? $done->get_error_data() : array();

                if ( empty( $data['status'] ) ) {
                    $done->add_data( array( 'status' => 409 ) + $data );
                }

                return $done;
            }

            return array( 'chat' => $this->view( $done, $me ) );
        }
    }

    function Better_Messages_Chat_Minutes() {
        return Better_Messages_Chat_Minutes::instance();
    }

endif;
