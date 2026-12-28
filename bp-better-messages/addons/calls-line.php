<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Call_Line' ) ):

    class Better_Messages_Call_Line {

        const DB_VERSION = 3.19;

        const OPEN = 'better_messages_call_line_open';
        const TASK = 'better_messages_call_line_job';

        const TURN_S       = 2 * MINUTE_IN_SECONDS;
        const AGAIN_S      = 30 * MINUTE_IN_SECONDS;
        const HERE_S       = 10 * MINUTE_IN_SECONDS;
        const ELSEWHERE_S  = 5 * MINUTE_IN_SECONDS;
        const UNANSWERED_S = 15 * MINUTE_IN_SECONDS;
        const BREAK_S      = 3 * HOUR_IN_SECONDS;

        public $clock = 0;

        private $claimed = array();

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Call_Line();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'better_messages_register_call_usage', array( $this, 'beat' ), 20, 2 );
            add_action( 'better_messages_call_settled', array( $this, 'settled' ), 20, 3 );
            add_action( 'better_messages_private_call_over', array( $this, 'over_there' ), 20 );
            add_action( 'better_messages_call_created', array( $this, 'placed' ), 20, 3 );
            add_action( 'better_messages_on_deleted_user', array( $this, 'forget' ) );
            add_filter( 'better_messages_system_message_text', array( $this, 'line_text' ), 10, 3 );
            add_filter( 'better_messages_admin_system_message', array( $this, 'admin_line_text' ), 10, 3 );
            add_action( self::TASK, array( $this, 'check' ) );
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ) );
        }

        private function now() {
            return $this->clock > 0 ? (int) $this->clock : time();
        }

        private function table() {
            return bm_get_table( 'call_line' );
        }

        public function on() {
            return has_filter( 'better_messages_call_line' ) && ! empty( Better_Messages()->websocket )
                && (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION;
        }

        public function rule( $person, $member = 0, $for = 'call' ) {
            if ( ! $this->on() || ! $person || $person === $member ) {
                return null;
            }

            $failed = Better_Messages()->functions->failed_reads();

            $rule = apply_filters( 'better_messages_call_line', null, (int) $person, (int) $member, $for );

            if ( ! is_array( $rule ) ) {
                return is_wp_error( $rule ) || $this->failed_since( $failed ) ? false : null;
            }

            return empty( $rule['keeps'] ) ? null : array(
                'keeps' => max( MINUTE_IN_SECONDS, (int) $rule['keeps'] ),
                'topup' => min( HOUR_IN_SECONDS, max( 0, (int) ( $rule['topup'] ?? 0 ) ) ),
                'shows' => ! empty( $rule['shows'] ),
            );
        }

        private function failed_since( $before ) {
            return Better_Messages()->functions->failed_reads() > $before;
        }

        private function failed() {
            return new WP_Error( 'call_line_failed', _x( 'This didn’t work. Please try again.', 'Paid chat', 'bp-better-messages' ), array( 'status' => 503 ) );
        }

        public function other( $thread_id, $user_id ) {
            $functions = Better_Messages()->functions;

            if ( $thread_id < 1 || ! $user_id || 'thread' !== $functions->get_thread_type( $thread_id ) || ! $functions->is_thread_participant( $user_id, $thread_id ) ) {
                return 0;
            }

            $others = array_values( array_diff( array_map( 'intval', (array) $functions->get_recipients_ids( $thread_id ) ), array( (int) $user_id ) ) );

            return 1 === count( $others ) ? $others[0] : 0;
        }

        private function may_call( $thread_id, $member, $person ) {
            $calls = Better_Messages()->calls;

            if ( ! $calls || $this->other( $thread_id, $member ) !== $person ) {
                return false;
            }

            return $this->as_member( $member, static function () use ( $calls, $thread_id, $member ) {
                $check = Better_Messages()->functions->can_reply_in_conversation( $member, $thread_id, 'call' );

                return 'not_allowed' !== ( $check['result'] ?? '' ) && ( $calls->can_audio_call_in_thread( $thread_id, $member ) || $calls->can_video_call_in_thread( $thread_id, $member ) );
            } );
        }

        private function as_member( $member, callable $asks ) {
            $was = get_current_user_id();

            if ( (int) Better_Messages()->functions->get_current_user_id() === $member ) {
                return $asks();
            }

            $is = static function () use ( $member ) { return $member; };
            add_filter( 'better_messages_forced_current_user_id', $is, PHP_INT_MAX );
            wp_set_current_user( max( 0, $member ) );

            try {
                return $asks();
            } finally {
                remove_filter( 'better_messages_forced_current_user_id', $is, PHP_INT_MAX );
                wp_set_current_user( $was );
            }
        }

        private function may_wait( array $place ) {
            $chat = 'chat' === $place['type'];
            $rule = $this->rule( $place['person'], $place['member'], $chat ? 'chat' : 'call' );

            if ( ! $rule ) {
                return false === $rule ? null : false;
            }

            if ( $chat ) {
                $chats = $this->chats( $place );

                return 0 === $chats ? false : $chats;
            }

            $failed = Better_Messages()->functions->failed_reads();

            return $this->may_call( $place['thread_id'], $place['member'], $place['person'] ) ? 0 : ( $this->failed_since( $failed ) ? null : false );
        }

        private function chats( array $place ) {
            if ( 'chat' !== $place['type'] ) {
                return 0;
            }

            $failed = Better_Messages()->functions->failed_reads();
            $chats  = $this->other( $place['thread_id'], $place['member'] ) !== $place['person'] ? 0 : $this->as_member( $place['member'], static function () use ( $place ) {
                $rule = Better_Messages_Chat_Minutes()->rule( $place['person'], $place['member'], $place['thread_id'] );

                if ( ! $rule ) {
                    return false === $rule ? null : 0;
                }

                return 'not_allowed' !== ( Better_Messages()->functions->can_reply_in_conversation( $place['member'], $place['thread_id'] )['result'] ?? '' ) ? $rule['chats'] : 0;
            } );

            return 0 === $chats && $this->failed_since( $failed ) ? null : $chats;
        }

        public function alone( $person, callable $work ) {
            return Better_Messages()->functions->with_lock( 'call_line|' . get_current_blog_id() . '|' . (int) $person, $work, 5 );
        }

        private static function read( array $rows ) {
            foreach ( $rows as $i => $row ) {
                foreach ( array( 'id', 'person', 'member', 'thread_id', 'message_id', 'since', 'until', 'turn' ) as $number ) {
                    $rows[ $i ][ $number ] = (int) $row[ $number ];
                }
            }

            return $rows;
        }

        private static function found( $sql ) {
            global $wpdb;

            $rows = $wpdb->get_results( $sql, ARRAY_A );

            return '' !== (string) $wpdb->last_error || ! is_array( $rows ) ? null : self::read( $rows );
        }

        private function rows( $person, $has = true ) {
            global $wpdb;

            $chats = Better_Messages_Chat_Minutes()->rows( $person );
            $rows  = ! $has ? array() : self::found( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `person` = %d AND `blog_id` = %d AND `until` > %d ORDER BY `since` ASC, `id` ASC",
                $person, get_current_blog_id(), $this->now()
            ) );

            return array_merge( $rows ?? array( Better_Messages_Chat_Minutes::unread( $person ) ), $chats );
        }

        private static function of( array $rows, $kind ) {
            return array_values( array_filter( $rows, static function ( $row ) use ( $kind ) { return $kind === $row['kind']; } ) );
        }

        private static function whose( array $rows, $kind, $member ) {
            foreach ( $rows as $row ) {
                if ( $kind === $row['kind'] && $member === $row['member'] ) {
                    return $row;
                }
            }

            return null;
        }

        private function put( $kind, $person, $member, $until, array $more = array() ) {
            global $wpdb;

            $row = $more + array( 'thread_id' => 0, 'type' => '', 'message_id' => 0, 'since' => $this->now(), 'turn' => 0 );

            return false !== $wpdb->query( $wpdb->prepare(
                "INSERT INTO `{$this->table()}` (`blog_id`, `person`, `member`, `kind`, `thread_id`, `type`, `message_id`, `since`, `until`, `turn`)
                 VALUES (%d, %d, %d, %s, %d, %s, %d, %d, %d, %d)
                 ON DUPLICATE KEY UPDATE `thread_id` = VALUES(`thread_id`), `type` = VALUES(`type`), `message_id` = VALUES(`message_id`),
                    `since` = VALUES(`since`), `until` = VALUES(`until`), `turn` = VALUES(`turn`)",
                get_current_blog_id(), $person, $member, $kind, $row['thread_id'], $row['type'], $row['message_id'], $row['since'], $until, $row['turn']
            ) );
        }

        private function change( $id, array $set ) {
            global $wpdb;

            return $wpdb->update( $this->table(), $set, array( 'id' => $id ) );
        }

        private function drop( array $row ) {
            global $wpdb;

            return 1 === $wpdb->delete( $this->table(), array( 'id' => $row['id'] ) );
        }

        private function drop_kind( $person, $kind, $member = 0 ) {
            global $wpdb;

            $wpdb->delete( $this->table(), array( 'blog_id' => get_current_blog_id(), 'person' => $person, 'member' => $member, 'kind' => $kind ) );
        }

        private function change_kind( $person, $kind, $member, array $set ) {
            global $wpdb;

            $wpdb->update( $this->table(), $set, array( 'blog_id' => get_current_blog_id(), 'person' => $person, 'member' => $member, 'kind' => $kind ) );
        }

        private function after_ring( $person, $kind, $member, $message_id, $set = '' ) {
            global $wpdb;

            $does = $set ? "UPDATE `{$this->table()}` SET $set" : "DELETE FROM `{$this->table()}`";

            return (bool) $wpdb->query( $wpdb->prepare(
                "$does WHERE `blog_id` = %d AND `person` = %d AND `member` = %d AND `kind` = %s AND `message_id` = %d AND `until` > %d",
                get_current_blog_id(), $person, $member, $kind, $message_id, $this->now()
            ) );
        }

        private function midnight() {
            return ( new DateTimeImmutable( '@' . $this->now() ) )->setTimezone( wp_timezone() )->modify( 'tomorrow' )->getTimestamp();
        }

        private function evening() {
            return max( $this->midnight(), $this->now() + self::BREAK_S );
        }

        private function has_turn( array $place, array $rows ) {
            if ( $place['turn'] < 1 ) {
                return false;
            }

            return $place['turn'] > $this->now() || ( $place['message_id'] && self::whose( $rows, 'ring', $place['member'] ) ) || self::whose( $rows, 'chat', $place['member'] );
        }

        private function turn_of( array $rows ) {
            foreach ( self::of( $rows, 'line' ) as $place ) {
                if ( $this->has_turn( $place, $rows ) ) {
                    return $place;
                }
            }

            return null;
        }

        private function idle( array $rows, $chats = 0 ) {
            foreach ( array( 'unread', 'call', 'elsewhere', 'ring', 'topup' ) as $kind ) {
                if ( self::of( $rows, $kind ) ) {
                    return false;
                }
            }

            return ! self::chatting( $rows, $chats ) && ! $this->turn_of( $rows );
        }

        private static function chatting( array $rows, $chats, $but = 0 ) {
            $taken = array_filter( self::of( $rows, 'chat' ), static function ( $row ) use ( $chats, $but ) { return $row['member'] !== $but && ( ! $chats || 'person' === $row['type'] ); } );

            return count( $taken ) >= max( 1, $chats );
        }

        private function busy( array $rows, $member, $chats = 0, $on = false ) {
            if ( self::of( $rows, 'elsewhere' ) ) {
                return 'call';
            }

            if ( self::of( $rows, 'unread' ) ) {
                return 'busy';
            }

            foreach ( array( 'call' => 'call', 'ring' => 'busy' ) as $kind => $says ) {
                $rows_of = self::of( $rows, $kind );

                if ( $rows_of ) {
                    return self::whose( $rows_of, $kind, $member ) ? '' : $says;
                }
            }

            if ( self::chatting( $rows, $chats, $member ) ) {
                return 'chat';
            }

            if ( self::of( $rows, 'topup' ) ) {
                return self::whose( $rows, 'topup', $member ) ? '' : 'busy';
            }

            $turn = $this->turn_of( $rows );

            if ( $turn ) {
                return $turn['member'] === $member ? '' : 'busy';
            }

            if ( $on ) {
                return '';
            }

            if ( self::of( $rows, 'pause' ) ) {
                return 'pause';
            }

            $places = self::of( $rows, 'line' );

            return $places && $places[0]['member'] !== $member ? 'busy' : '';
        }

        public function wait( $person, $member, $chats = 0 ) {
            $has = $this->rule( $person );

            return $this->say_wait( $person, $member, $has, $this->rows( $person, null !== $has ), $chats );
        }

        public function turn( $person, $member ) {
            $rows  = null !== $this->rule( $person ) ? $this->rows( $person ) : array();
            $place = $this->turn_of( $rows );

            return $place && $place['member'] === $member ? max( 0, $place['turn'] - $this->now() ) : 0;
        }

        public function has_time( $person, $member, $chats, $has, $on = false ) {
            $rows = $this->rows( $person, $has );

            return self::of( $rows, 'unread' ) ? null : '' === $this->busy( $rows, $member, $chats, $on );
        }

        private function say_wait( $person, $member, $has, array $rows, $chats = 0 ) {
            $busy = $this->busy( $rows, $member, $chats );

            if ( '' === $busy ) {
                return null;
            }

            $places = self::of( $rows, 'line' );
            $before = 0;
            $mine   = null;

            foreach ( $places as $place ) {
                if ( $place['member'] === $member ) {
                    $mine = $place;
                    break;
                }

                ++$before;
            }

            $closed = (bool) self::of( $rows, 'closed' );

            return array(
                'reason'  => $busy,
                'text'    => $this->busy_text( $person, $busy, null !== $mine, count( self::of( $rows, 'chat' ) ) ),
                'minutes' => empty( $has['shows'] ) ? null : ( 'call' === $busy ? $this->minutes( $rows, $member ) : ( 'chat' === $busy ? self::paid_minutes( $rows, $member ) : null ) ),
                'before'  => $before,
                'since'   => $mine ? $mine['since'] : 0,
                'until'   => $mine ? $mine['until'] : 0,
                'type'    => $mine ? $mine['type'] : '',
                'open'    => $has && ! $closed && ! self::of( $rows, 'unread' ) && $this->rule( $person, $member, $chats ? 'chat' : 'call' ),
                'closed'  => $closed,
            );
        }

        private function minutes( array $rows, $member ) {
            foreach ( self::of( $rows, 'call' ) as $row ) {
                if ( $row['member'] === $member ) {
                    continue;
                }

                $seconds = apply_filters( 'better_messages_call_longest', null, $row['message_id'] );

                return is_numeric( $seconds ) ? 5 * max( 1, (int) ceil( $seconds / ( 5 * MINUTE_IN_SECONDS ) ) ) : null;
            }

            return null;
        }

        private static function paid_minutes( array $rows, $member ) {
            $left = array_column( array_filter( self::of( $rows, 'chat' ), static function ( $row ) use ( $member ) { return $row['member'] !== $member; } ), 'left' );

            return $left ? 5 * max( 1, (int) ceil( min( $left ) / ( 5 * MINUTE_IN_SECONDS * 1000 ) ) ) : null;
        }

        private function busy_text( $person, $busy, $waits, $chats = 0 ) {
            $name = Better_Messages()->functions->get_plain_name( $person );

            if ( 'pause' === $busy ) {
                /* translators: %s: a person's name */
                return sprintf( _x( '%s is on a break.', 'Waiting in line', 'bp-better-messages' ), $name );
            }

            if ( $waits ) {
                /* translators: %s: a person's name */
                return sprintf( 'chat' === $busy ? _x( '%s is still in a paid chat.', 'Waiting in line', 'bp-better-messages' ) : _x( '%s is still in a call or busy.', 'Waiting in line', 'bp-better-messages' ), $name );
            }

            if ( 'call' === $busy ) {
                /* translators: %s: a person's name */
                return sprintf( _x( '%s is in a call.', 'Waiting in line', 'bp-better-messages' ), $name );
            }

            if ( 'chat' === $busy ) {
                /* translators: 1: a person's name, 2: number of paid chats that they are in */
                return 1 === $chats ? sprintf( _x( '%s is in a paid chat.', 'Waiting in line', 'bp-better-messages' ), $name ) : sprintf( _x( '%1$s is in %2$s paid chats.', 'Waiting in line', 'bp-better-messages' ), $name, number_format_i18n( $chats ) );
            }

            /* translators: %s: a person's name */
            return sprintf( _x( '%s is busy.', 'Waiting in line', 'bp-better-messages' ), $name );
        }

        public function claim( $person, $member, $thread_id, $type ) {
            global $wpdb;

            $has  = $this->rule( $person );
            $keep = null !== $has;

            if ( ! $keep ) {
                $wait = $this->say_wait( $person, $member, null, $this->rows( $person, false ) );

                if ( $wait || null === $this->rule( $member ) ) {
                    return $wait;
                }
            }

            $wpdb->query( $wpdb->prepare( "DELETE FROM `{$this->table()}` WHERE `until` < %d AND `kind` IN ('ring','call') LIMIT 50", $this->now() - DAY_IN_SECONDS ) );

            $until = $this->now() + $this->ring_time();
            $about = array( 'thread_id' => $thread_id, 'type' => $type );
            $rows  = ! $keep ? null : $this->alone( $person, function () use ( $person, $member, $until, $about ) {
                $rows = $this->rows( $person );

                if ( '' !== $this->busy( $rows, $member ) ) {
                    return $rows;
                }

                return $this->put( 'ring', $person, $member, $until, $about ) ? null : array( Better_Messages_Chat_Minutes::unread( $person ) );
            } );

            if ( $rows ) {
                return $this->say_wait( $person, $member, $has, $rows );
            }

            if ( $keep ) {
                $this->claimed[] = array( $person, $member );
            }

            if ( null !== $this->rule( $member ) ) {
                $this->put( 'ring', $member, $person, $until, $about );
                $this->claimed[] = array( $member, $person );
            }

            add_filter( 'rest_request_after_callbacks', array( $this, 'not_placed' ) );

            return null;
        }

        private function ring_time() {
            $limit = (int) ( Better_Messages()->settings['callRequestTimeLimit'] ?? 30 );

            return ( $limit > 0 ? min( 5 * MINUTE_IN_SECONDS, $limit ) : 2 * MINUTE_IN_SECONDS ) + 15;
        }

        public function not_placed( $response = null ) {
            foreach ( $this->claimed as list( $person, $member ) ) {
                $this->drop_kind( $person, 'ring', $member );
            }

            $this->claimed = array();

            return $response;
        }

        public function placed( $message_id, $thread_id, $caller ) {
            foreach ( $this->claimed as list( $person, $member ) ) {
                $this->alone( $person, function () use ( $person, $member, $message_id, $caller ) {
                    foreach ( $member === (int) $caller ? array( 'ring', 'line' ) : array( 'ring' ) as $kind ) {
                        $this->change_kind( $person, $kind, $member, array( 'message_id' => $message_id ) );
                    }
                } );
            }

            $this->claimed = array();
        }

        private function people( $message_id, $thread_id ) {
            $caller = (int) Better_Messages()->functions->get_message_meta( $message_id, 'caller_id', true );
            $callee = $caller ? $this->other( (int) $thread_id, $caller ) : 0;

            return $callee ? array( $callee, $caller ) : null;
        }

        public function beat( $message_id, $thread_id ) {
            global $wpdb;

            if ( ! $this->on() ) {
                return;
            }

            $functions = Better_Messages()->functions;

            if ( $functions->get_message_meta( $message_id, 'call_finalized', true ) ) {
                if ( ! $functions->get_message_meta( $message_id, 'call_funded', true ) ) {
                    $this->over( $message_id, $thread_id );
                }

                return;
            }

            $until = $this->now() + (int) apply_filters( 'better_messages_call_usage_grace', 90 );

            if ( $wpdb->query( $wpdb->prepare( "UPDATE `{$this->table()}` SET `until` = %d WHERE `kind` = 'call' AND `message_id` = %d AND `blog_id` = %d", $until, $message_id, get_current_blog_id() ) ) ) {
                return;
            }

            $people = $this->people( $message_id, $thread_id );

            foreach ( $people ? array( $people, array_reverse( $people ) ) : array() as list( $person, $member ) ) {
                if ( null === $this->rule( $person ) ) {
                    continue;
                }

                $this->alone( $person, function () use ( $person, $member, $thread_id, $message_id, $until ) {
                    $this->put( 'call', $person, $member, $until, array( 'thread_id' => $thread_id, 'message_id' => $message_id ) );
                    $this->drop_kind( $person, 'ring', $member );
                    $this->drop_kind( $person, 'line', $member );
                    $this->change_kind( $person, 'topup', $member, array( 'until' => $this->now() ) );
                    $this->drop_kind( $person, 'away' );
                } );
            }
        }

        public function settled( $message_id, $thread_id, $seconds = 0 ) {
            if ( null === $seconds ) {
                $this->unanswered( $message_id, $thread_id, 'cancelled' );
            } else {
                $this->over( $message_id, $thread_id, (int) $seconds );
            }
        }

        public function over_there( $event ) {
            global $wpdb;

            $call = is_array( $event ) && is_scalar( $event['call_id'] ?? null ) ? (int) $event['call_id'] : 0;

            if ( $call < 1 || ! $this->on() ) {
                return;
            }

            $row = $wpdb->get_row( $wpdb->prepare( "SELECT `kind`, `thread_id` FROM `{$this->table()}` WHERE `message_id` = %d AND `blog_id` = %d AND `kind` IN ('call','ring') ORDER BY `kind` ASC LIMIT 1", $call, get_current_blog_id() ) );

            if ( $row ) {
                $this->settled( $call, (int) $row->thread_id, 'call' === $row->kind ? 0 : null );
            }
        }

        private function over( $message_id, $thread_id, $seconds = 0 ) {
            $people = $this->on() ? $this->people( $message_id, $thread_id ) : null;

            if ( ! $people ) {
                return;
            }

            list( $callee, $caller ) = $people;

            foreach ( $people as $person ) {
                if ( null === $this->rule( $person ) ) {
                    continue;
                }

                $keep = null;

                if ( $person === $callee && Better_Messages()->functions->get_message_meta( $message_id, 'call_funded', true ) ) {
                    $rule = $this->rule( $callee, $caller );

                    if ( $rule && $rule['topup'] && true === apply_filters( 'better_messages_call_time_used_up', false, (int) $message_id, (int) $seconds ) ) {
                        $keep = array( 'member' => $caller, 'thread_id' => (int) $thread_id, 'seconds' => $rule['topup'] );
                    }
                }

                $this->next( $person, true, (int) $message_id, $keep );
            }
        }

        public function unanswered( $message_id, $thread_id, $reason ) {
            $people = $this->on() ? $this->people( $message_id, $thread_id ) : null;

            if ( ! $people ) {
                return;
            }

            list( $person, $member ) = $people;

            if ( null !== $this->rule( $person ) ) {
                $this->alone( $person, function () use ( $person, $member, $message_id, $reason ) {
                    $rows   = $this->rows( $person );
                    $places = self::of( $rows, 'line' );
                    $rang   = $this->after_ring( $person, 'ring', $member, $message_id );
                    $kept   = array( 'busy' => '`message_id` = 0, `turn` = 0', 'cancelled' => '`message_id` = 0' );
                    $this->after_ring( $person, 'line', $member, $message_id, $kept[ $reason ] ?? '' );

                    if ( ! $rang ) {
                        return;
                    }

                    if ( 'busy' === $reason ) {
                        $this->put( 'elsewhere', $person, 0, $this->now() + self::ELSEWHERE_S );
                    } elseif ( $places && ! in_array( $reason, array( 'declined', 'cancelled' ), true ) ) {
                        $this->no_answer( $person, $rows );
                    }
                } );

                $this->next( $person, 'declined' === $reason );
            }

            if ( null !== $this->rule( $member ) ) {
                $this->next( $member, true, (int) $message_id );
            }
        }

        private function no_answer( $person, array $rows ) {
            $away = self::whose( $rows, 'away', 0 );
            $this->put( 'away', $person, 0, $away ? $away['until'] : $this->evening(), array( 'turn' => $this->now() + self::UNANSWERED_S ) );
            $this->drop_kind( $person, 'here' );
        }

        private function next( $person, $here = false, $ends = 0, $keep = null ) {
            $gone  = array();
            $asked = 0;
            $chats = 0;

            $rows = $this->rows( $person );

            foreach ( self::of( $rows, 'line' ) as $place ) {
                if ( $place['turn'] > 0 && ! $this->has_turn( $place, $rows ) ) {
                    continue;
                }

                $may = $this->may_wait( $place );

                if ( false === $may ) {
                    $gone[] = $place['id'];
                    continue;
                }

                if ( null !== $may ) {
                    $asked = $place['id'];
                    $chats = $may;
                }

                break;
            }

            $done = $this->alone( $person, function () use ( $person, $here, $ends, $keep, $gone, $asked, $chats ) {
                $done = array( 'passed' => array(), 'turn' => null, 'kept' => 0 );
                $rows = $this->rows( $person );

                if ( $ends ) {
                    $just = false;

                    foreach ( $rows as $row ) {
                        if ( $row['message_id'] === $ends && in_array( $row['kind'], array( 'call', 'ring' ), true ) ) {
                            $just = $this->drop( $row ) || $just;
                        }
                    }

                    $here = $here && $just;
                    $keep = $just ? $keep : null;
                    $rows = $this->rows( $person );
                }

                $places = array();

                foreach ( self::of( $rows, 'line' ) as $place ) {
                    if ( in_array( $place['id'], $gone, true ) ) {
                        $this->drop( $place );
                    } elseif ( $place['turn'] > 0 && ! $this->has_turn( $place, $rows ) ) {
                        if ( $this->drop( $place ) ) {
                            $done['passed'][] = $place;
                        }
                    } else {
                        $places[] = $place;
                    }
                }

                if ( $keep && $this->idle( $rows, $keep['chats'] ?? 0 ) ) {
                    $done['kept'] = $this->keep( $person, $keep, $rows );
                }

                if ( $places && $here ) {
                    $this->put( 'here', $person, 0, $this->now() + self::HERE_S );
                    $this->drop_kind( $person, 'away' );
                }

                if ( $done['kept'] || ! $places || ! ( $here || self::of( $rows, 'here' ) ) || self::of( $rows, 'pause' ) || ! $this->idle( $rows, $chats ) ) {
                    return $done;
                }

                if ( $places[0]['id'] === $asked ) {
                    $done['turn'] = $this->give_turn( $places[0] );
                }

                return $done;
            } );

            foreach ( $done['passed'] as $place ) {
                $this->say( 'call_passed', $place, $place['member'] );
            }

            if ( $done['turn'] ) {
                $this->say( 'call_turn', $done['turn'], $done['turn']['member'], $done['turn']['turn'] );
            }

            if ( $done['kept'] ) {
                $this->say( 'call_kept', $keep + array( 'person' => $person ), $person, $done['kept'] );
            }
        }

        public function chat_changed( array $was, array $chat ) {
            $person = $chat['person'];
            $member = $chat['member'];

            if ( ! $this->on() || $was['state'] === $chat['state'] ) {
                return;
            }

            $rule = $this->rule( $person );
            $line = null !== $rule;

            if ( $line ) {
                $this->alone( $person, function () use ( $person, $member, $chat ) {
                    $rows = $this->rows( $person );
                    $runs = 'runs' === $chat['state'];

                    if ( $runs || in_array( $chat['why'], array( 'declined', 'unanswered' ), true ) ) {
                        $this->drop_kind( $person, 'line', $member );
                    }

                    if ( $runs || 'ended' === $chat['state'] ) {
                        $this->change_kind( $person, 'topup', $member, array( 'until' => $this->now() ) );
                    }

                    if ( $runs ) {
                        $this->drop_kind( $person, 'away' );
                    }

                    if ( 'unanswered' === $chat['why'] && self::of( $rows, 'line' ) ) {
                        $this->no_answer( $person, $rows );
                    }
                } );
            }

            if ( ! in_array( $chat['state'], array( 'paused', 'ended' ), true ) ) {
                return;
            }

            $there = $chat['now'] - $chat['person_at'] < Better_Messages_Chat_Clock::GONE;
            $keep  = null;

            if ( $rule && 'paused' === $chat['state'] && 'limit' === $chat['why'] ) {
                $theirs = $this->rule( $person, $member, 'chat' );
                $place  = array( 'person' => $person, 'member' => $member, 'thread_id' => $chat['thread_id'], 'type' => 'chat' );
                $chats  = $theirs && $theirs['topup'] ? $this->chats( $place ) : 0;
                $keep   = $chats ? $place + array( 'seconds' => $theirs['topup'], 'chats' => $chats ) : null;
            }

            if ( $line ) {
                $this->next( $person, $there && ! in_array( $chat['why'], array( 'answer', 'unanswered' ), true ), 0, $keep );
            }

            if ( null !== $this->rule( $member ) ) {
                $this->next( $member, $chat['now'] - $chat['member_at'] < Better_Messages_Chat_Clock::GONE );
            }
        }

        private function give_turn( array $place ) {
            $place['turn'] = $this->now() + self::TURN_S;

            return $this->change( $place['id'], array( 'turn' => $place['turn'], 'message_id' => 0 ) ) ? $place : null;
        }

        private function keep( $person, array $keep, array $rows ) {
            global $wpdb;

            $last = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT `since` FROM `{$this->table()}` WHERE `person` = %d AND `member` = %d AND `kind` = 'topup' AND `blog_id` = %d",
                $person, $keep['member'], get_current_blog_id()
            ) );

            if ( '' !== (string) $wpdb->last_error || $this->now() - $last < self::AGAIN_S ) {
                return 0;
            }

            $until = $this->now() + $keep['seconds'];
            $place = self::whose( $rows, 'line', $keep['member'] );

            if ( ! $this->put( 'topup', $person, $keep['member'], $until, array( 'thread_id' => $keep['thread_id'] ) ) ) {
                return 0;
            }

            if ( $place && $place['turn'] > 0 ) {
                $this->change( $place['id'], array( 'turn' => max( $place['turn'], $until ) ) );
            }

            $this->open();

            return $until;
        }

        public function keep_free( $thread_id, $member, $type = '' ) {
            $person = $this->other( $thread_id, $member );
            $keep   = array( 'person' => $person, 'member' => $member, 'thread_id' => $thread_id, 'type' => 'chat' === $type ? 'chat' : '' );
            $rule   = $person ? $this->rule( $person, $member, $keep['type'] ? 'chat' : 'call' ) : null;

            $chats  = $rule && $rule['topup'] ? $this->may_wait( $keep ) : false;

            if ( ! is_int( $chats ) ) {
                return false;
            }

            $keep += array( 'seconds' => $rule['topup'] );
            $until = $this->alone( $person, function () use ( $person, $member, $keep, $chats ) {
                $rows = $this->rows( $person );

                return '' === $this->busy( $rows, $member, $chats ) ? $this->keep( $person, $keep, $rows ) : 0;
            } );

            if ( $until ) {
                $this->say( 'call_kept', $keep, $person, $until );
            }

            return $until > 0;
        }

        public function join( $thread_id, $member, $type ) {
            $person = $this->other( $thread_id, $member );
            $place  = array( 'person' => $person, 'member' => $member, 'thread_id' => $thread_id, 'type' => in_array( $type, array( 'video', 'chat' ), true ) ? $type : 'audio' );
            $rule   = $person ? $this->rule( $person, $member, 'chat' === $type ? 'chat' : 'call' ) : null;
            $chats  = $rule ? $this->may_wait( $place ) : ( false === $rule ? null : false );

            if ( null === $chats ) {
                return $this->failed();
            }

            if ( false === $chats ) {
                return new WP_Error( 'call_line_unavailable', _x( 'You can’t wait in line here.', 'Waiting in line', 'bp-better-messages' ), array( 'status' => 409 ) );
            }

            $tells = $this->alone( $person, function () use ( $person, $member, $thread_id, $place, $rule, $chats ) {
                $rows = $this->rows( $person );

                if ( self::of( $rows, 'unread' ) ) {
                    return $this->failed();
                }

                if ( '' === $this->busy( $rows, $member, $chats ) || self::whose( $rows, 'line', $member ) ) {
                    return false;
                }

                if ( self::of( $rows, 'closed' ) ) {
                    /* translators: %s: a person's name */
                    return new WP_Error( 'call_line_closed', sprintf( _x( '%s takes nobody in line today any more.', 'Waiting in line', 'bp-better-messages' ), Better_Messages()->functions->get_plain_name( $person ) ), array( 'status' => 409 ) );
                }

                if ( ! $this->put( 'line', $person, $member, $this->now() + $rule['keeps'], array( 'thread_id' => $thread_id, 'type' => $place['type'] ) ) ) {
                    return $this->failed();
                }

                $this->open();

                return ! self::whose( $rows, 'told', $member ) && $this->put( 'told', $person, $member, $this->now() + self::AGAIN_S );
            } );

            if ( true === $tells ) {
                $this->say( 'call_waits', $place, $person );
            }

            return is_wp_error( $tells ) ? $tells : true;
        }

        public function leave( $person, $member, $here = false ) {
            $this->alone( $person, function () use ( $person, $member ) {
                $this->drop_kind( $person, 'line', $member );
            } );

            $this->next( $person, $here );
        }

        public function call_back( $person, $member ) {
            $rows  = $this->rows( $person );
            $place = self::whose( $rows, 'line', $member );
            $gone  = new WP_Error( 'call_line_gone', _x( 'This person isn’t in line any more.', 'Waiting in line', 'bp-better-messages' ), array( 'status' => 409 ) );
            $chats = $place ? $this->may_wait( $place ) : ( self::of( $rows, 'unread' ) ? null : false );

            if ( null === $chats ) {
                return $this->failed();
            }

            if ( false === $chats ) {
                return $gone;
            }

            $asked = $this->alone( $person, function () use ( $person, $member, $place, $gone, $chats ) {
                $rows = $this->rows( $person );
                $now  = self::whose( $rows, 'line', $member );

                if ( self::of( $rows, 'unread' ) ) {
                    return $this->failed();
                }

                if ( ! $now || $now['id'] !== $place['id'] ) {
                    return $gone;
                }

                if ( ! $this->idle( $rows, $chats ) ) {
                    return new WP_Error( 'call_line_busy', _x( 'You can do this once you are free.', 'Waiting in line', 'bp-better-messages' ), array( 'status' => 409 ) );
                }

                return $this->give_turn( $now ) ?? $this->failed();
            } );

            if ( is_array( $asked ) ) {
                $this->say( 'call_turn', $asked, $member, $asked['turn'] );
            }

            return is_wp_error( $asked ) ? $asked : true;
        }

        public function hold( $person, $kind, $on ) {
            $this->alone( $person, function () use ( $person, $kind, $on ) {
                if ( $on ) {
                    $this->put( $kind, $person, 0, 'closed' === $kind ? $this->midnight() : $this->evening() );
                } else {
                    $this->drop_kind( $person, $kind );
                }
            } );

            $this->next( $person, true );
        }

        public function end_keeping( $person, $member ) {
            $this->alone( $person, function () use ( $person, $member ) {
                $rows = $this->rows( $person );
                $row  = self::whose( $rows, 'topup', $member );

                if ( $row ) {
                    $this->change( $row['id'], array( 'until' => $this->now() ) );
                }

                $place = $row ? self::whose( $rows, 'line', $member ) : null;

                if ( $place && $place['turn'] > 0 ) {
                    $this->drop( $place );
                }
            } );

            $this->next( $person, true );
        }

        private function open() {
            if ( ! get_option( self::OPEN ) ) {
                update_option( self::OPEN, 1, true );
                $this->register_task();
            }
        }

        public function register_task() {
            if ( isset( wp_load_alloptions()[ self::OPEN ] ) && function_exists( 'Better_Messages_Worker' ) && (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION ) {
                Better_Messages_Worker()->add_task( self::TASK, $this->on() ? MINUTE_IN_SECONDS : DAY_IN_SECONDS );
            }
        }

        public function check() {
            global $wpdb;

            $table = $this->table();
            $blog  = get_current_blog_id();
            $now   = $this->now();

            if ( ! $this->on() ) {
                $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `blog_id` = %d AND GREATEST( `until`, `turn` ) < %d", $blog, $now - DAY_IN_SECONDS ) );

                if ( '0' === $wpdb->get_var( $wpdb->prepare( "SELECT EXISTS( SELECT 1 FROM `$table` WHERE `blog_id` = %d )", $blog ) ) ) {
                    delete_option( self::OPEN );
                }

                return;
            }

            $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `blog_id` = %d AND `until` <= %d AND `kind` NOT IN ('line','away','topup')", $blog, $now ) );
            $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE `blog_id` = %d AND `until` <= %d AND `kind` = 'topup' AND `since` <= %d", $blog, $now, $now - self::AGAIN_S ) );

            $waited = array();
            $places = self::found( $wpdb->prepare( "SELECT * FROM `$table` WHERE `blog_id` = %d AND `kind` = 'line' ORDER BY `since` ASC, `id` ASC", $blog ) );

            if ( null === $places ) {
                return;
            }

            foreach ( $places as $place ) {
                if ( $place['until'] > $now || $place['turn'] > $now ) {
                    $waited[ $place['person'] ] = true;
                } else {
                    $this->end_place( $place );
                }
            }

            $ends = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT `person` FROM `$table` WHERE `blog_id` = %d AND `kind` = 'away' AND `until` <= %d", $blog, $now ) ) );
            $free = array();
            $unsure = array();

            foreach ( array_keys( $waited ) as $person ) {
                $this->next( $person );
                $rows  = $this->rows( $person );
                $first = self::of( $rows, 'line' )[0] ?? null;
                $chats = $first ? $this->chats( $first ) : 0;

                if ( null === $chats || self::of( $rows, 'unread' ) ) {
                    $unsure[] = $person;
                } elseif ( $first && $this->idle( $rows, $chats ) && ! self::of( $rows, 'here' ) && ! self::of( $rows, 'pause' ) ) {
                    $free[ $person ] = self::whose( $rows, 'away', 0 );
                }
            }

            $answered = false;
            $online   = $free ? Better_Messages()->websocket->get_online_users( $answered ) : array();

            foreach ( $answered ? $free : array() as $person => $away ) {
                $quiet = $away && $away['turn'] > $now;

                if ( isset( $online[ $person ] ) && ! $quiet && null !== $this->rule( $person ) ) {
                    $this->next( $person, true );
                } elseif ( in_array( $person, $ends, true ) ) {
                    $this->end_line( $person );
                } elseif ( ! $away ) {
                    $this->put( 'away', $person, 0, $this->evening() );
                }
            }

            foreach ( array_diff( $ends, array_keys( $free ), $unsure ) as $person ) {
                $this->drop_kind( $person, 'away' );
            }

            if ( '0' === $wpdb->get_var( $wpdb->prepare( "SELECT EXISTS( SELECT 1 FROM `$table` WHERE `blog_id` = %d AND `kind` IN ('line','topup') )", $blog ) ) ) {
                delete_option( self::OPEN );
            }
        }

        private function end_line( $person ) {
            $rows = $this->rows( $person );
            $over = ! self::of( $rows, 'unread' );

            foreach ( self::of( $rows, 'line' ) as $place ) {
                $over = $this->end_place( $place ) && $over;
            }

            if ( $over ) {
                $this->drop_kind( $person, 'away' );
            }
        }

        private function end_place( array $place ) {
            $may = $this->may_wait( $place );

            if ( null === $may && max( $place['until'], $place['turn'] ) > $this->now() - HOUR_IN_SECONDS ) {
                return false;
            }

            if ( $this->drop( $place ) && is_int( $may ) ) {
                $this->say( 'call_line_ended', $place, $place['member'] );
            }

            return true;
        }

        public function forget( $user_id ) {
            global $wpdb;

            if ( (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION ) {
                $wpdb->query( $wpdb->prepare( "DELETE FROM `{$this->table()}` WHERE `person` = %d OR `member` = %d", $user_id, $user_id ) );
            }
        }

        const LINES = array( 'call_waits', 'call_turn', 'call_kept', 'call_passed', 'call_line_ended' );

        private function say( $type, array $place, $told, $until = 0 ) {
            $functions = Better_Messages()->functions;
            $other     = $told === $place['person'] ? $place['member'] : $place['person'];
            $quiet     = Better_Messages()->notification_levels->is_thread_locked( $place['thread_id'] );
            $loud      = in_array( $type, array( 'call_waits', 'call_turn', 'call_kept' ), true );
            $chat      = 'chat' === ( $place['type'] ?? '' );
            $data      = array(
                'person'      => $place['person'],
                'person_name' => $functions->get_name( $place['person'] ),
                'member'      => $place['member'],
                'member_name' => $functions->get_name( $place['member'] ),
                'until'       => $until,
                'type'        => $place['type'] ?? '',
            );

            $functions->send_system_message( $place['thread_id'], $type, $data, $quiet ? array() : array(
                'count_unread'   => true,
                'unread_exclude' => array( $other ),
            ) + ( ! $loud ? array() : array(
                'show_on_site'   => true,
                'send_push'      => true,
                'mobile_push'    => true,
                'notification'   => array(
                    'title' => wp_strip_all_tags( html_entity_decode( $functions->get_name( $other ) ) ),
                    'body'  => $this->notice( $type, $functions->get_plain_name( $other ), $chat ),
                ),
                'notify_exclude' => array( $other ),
            ) ) );
        }

        private function notice( $type, $name, $chat ) {
            if ( 'call_waits' === $type ) {
                /* translators: %s: a person's name */
                return sprintf( $chat ? _x( '%s waits in line for a paid chat with you', 'Waiting in line', 'bp-better-messages' ) : _x( '%s waits in line to call you', 'Waiting in line', 'bp-better-messages' ), $name );
            }

            if ( 'call_kept' === $type ) {
                return sprintf( $chat
                    /* translators: %s: a person's name */
                    ? _x( '%s gets more to chat with you. You are kept free for a moment.', 'Waiting in line', 'bp-better-messages' )
                    /* translators: %s: a person's name */
                    : _x( '%s gets more to call you with. You are kept free for a moment.', 'Waiting in line', 'bp-better-messages' ), $name );
            }

            return sprintf( $chat
                /* translators: %s: a person's name */
                ? _x( '%s is free. Ask for your chat within 2 minutes to keep your place.', 'Waiting in line', 'bp-better-messages' )
                /* translators: %s: a person's name */
                : _x( '%s is free. Call within 2 minutes to keep your place.', 'Waiting in line', 'bp-better-messages' ), $name );
        }

        public function line_text( $text, $type, $data ) {
            if ( ! is_array( $data ) || ! in_array( $type, self::LINES, true ) ) {
                return $text;
            }

            $person = wp_strip_all_tags( (string) ( $data['person_name'] ?? '' ) );
            $member = wp_strip_all_tags( (string) ( $data['member_name'] ?? '' ) );
            $chat   = 'chat' === ( $data['type'] ?? '' );

            switch ( $type ) {
                case 'call_waits':
                    return sprintf( $chat
                        /* translators: 1: a person's name, 2: the name of whoever they want to chat with */
                        ? _x( '%1$s got in line for a paid chat with %2$s', 'Waiting in line', 'bp-better-messages' )
                        /* translators: 1: a person's name, 2: the name of whoever they want to call */
                        : _x( '%1$s got in line to call %2$s', 'Waiting in line', 'bp-better-messages' ), $member, $person );
                case 'call_turn':
                    /* translators: %s: a person's name */
                    return sprintf( $chat ? _x( 'It was %s’s turn to chat', 'Waiting in line', 'bp-better-messages' ) : _x( 'It was %s’s turn to call', 'Waiting in line', 'bp-better-messages' ), $member );
                case 'call_passed':
                    /* translators: %s: a person's name */
                    return sprintf( $chat ? _x( '%s’s turn to chat has passed', 'Waiting in line', 'bp-better-messages' ) : _x( '%s’s turn to call has passed', 'Waiting in line', 'bp-better-messages' ), $member );
                case 'call_line_ended':
                    /* translators: 1: a person's name, 2: the name of whoever they wanted to call */
                    return sprintf( _x( '%1$s isn’t in line for %2$s any more. The line has ended.', 'Waiting in line', 'bp-better-messages' ), $member, $person );
                default:
                    /* translators: 1: a person's name, 2: the name of whoever wants to call them */
                    return sprintf( _x( '%1$s was kept free for %2$s', 'Waiting in line', 'bp-better-messages' ), $person, $member );
            }
        }

        public function admin_line_text( $html, $type, $message ) {
            $text = in_array( $type, self::LINES, true ) ? $this->line_text( '', $type, Better_Messages()->functions->get_message_meta( (int) $message['id'], 'system_data', true ) ) : '';

            return '' === $text ? $html : '<em>' . esc_html( $text ) . '</em>';
        }

        public function routes() {
            $thread = array( 'thread_id' => array( 'default' => 0, 'sanitize_callback' => 'absint' ) );

            $type   = array( 'type' => array( 'type' => 'string', 'enum' => array( 'audio', 'video', 'chat' ), 'default' => 'audio' ) );

            register_rest_route( 'better-messages/v1', '/callLine', array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'rest_look' ),
                    'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' ),
                    'args'                => $thread + $type,
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'rest_do' ),
                    'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' ),
                    'args'                => $thread + $type + array(
                        'do'     => array( 'required' => true, 'type' => 'string', 'enum' => array( 'join', 'leave', 'topup', 'call_back', 'remove', 'end', 'pause', 'resume', 'close', 'reopen', 'free' ) ),
                        'member' => array( 'sanitize_callback' => static function ( $id ) { return (int) $id; }, 'default' => 0 ),
                    ),
                ),
            ) );
        }

        public function script_vars( $vars ) {
            if ( $this->on() ) {
                $vars['callLine'] = null !== $this->rule( (int) Better_Messages()->functions->get_current_user_id() ) ? 'mine' : 'site';
            }

            return $vars;
        }

        private function look( $thread_id, $user_id, $type ) {
            $failed = Better_Messages()->functions->failed_reads();
            $other  = $this->on() ? $this->other( $thread_id, $user_id ) : 0;
            $mine   = $this->on() && ( $other || ! $thread_id ) ? $this->mine( $user_id ) : null;

            if ( false === $mine || ( ! $other && ! $mine && $this->failed_since( $failed ) ) ) {
                return $this->failed();
            }

            if ( ! $other && ! $mine ) {
                return new WP_Error( 'call_line_unavailable', _x( 'There is no line here.', 'Waiting in line', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            if ( $other && 'chat' === $type ) {
                $chats = $this->chats( array( 'person' => $other, 'member' => $user_id, 'thread_id' => $thread_id, 'type' => $type ) );
                $may   = $chats > 0;
            } else {
                $failed = Better_Messages()->functions->failed_reads();
                $may    = $other && $this->may_call( $thread_id, $user_id, $other );
                $chats  = $may || ! $this->failed_since( $failed ) ? 0 : null;
            }

            $rows = $may && null !== $this->rule( $other ) ? $this->rows( $other ) : array();

            if ( null === $chats || self::of( $rows, 'unread' ) ) {
                return $this->failed();
            }

            $kept  = self::whose( $rows, 'topup', $user_id );
            $place = self::whose( $rows, 'line', $user_id );

            return array(
                'wait' => $may ? $this->wait( $other, $user_id, $chats ) : null,
                'kept' => $kept ? $kept['until'] : 0,
                'turn' => $place && $this->has_turn( $place, $rows ) ? max( $place['turn'], $this->now() ) : 0,
                'mine' => $mine,
                'now'  => $this->now(),
            );
        }

        private function mine( $person ) {
            $rule = $this->rule( $person );
            $rows = $rule ? $this->rows( $person ) : array();

            if ( ! $rule || self::of( $rows, 'unread' ) ) {
                return null === $rule ? null : false;
            }

            $pause     = self::whose( $rows, 'pause', 0 );
            $kept      = self::of( $rows, 'topup' );
            $functions = Better_Messages()->functions;

            return array(
                'paused' => $pause ? $pause['until'] : 0,
                'closed' => (bool) self::of( $rows, 'closed' ),
                'kept'   => $kept ? array( 'member' => $kept[0]['member'], 'name' => $functions->get_plain_name( $kept[0]['member'] ), 'until' => $kept[0]['until'] ) : null,
                'places' => array_map( function ( $place ) use ( $functions, $rows ) {
                    return array(
                        'member'    => $place['member'],
                        'name'      => $functions->get_plain_name( $place['member'] ),
                        'thread_id' => $place['thread_id'],
                        'type'      => $place['type'],
                        'since'     => $place['since'],
                        'turn'      => $this->has_turn( $place, $rows ) ? max( $place['turn'], $this->now() ) : 0,
                    );
                }, self::of( $rows, 'line' ) ),
            );
        }

        public function rest_look( WP_REST_Request $request ) {
            return $this->look( (int) $request->get_param( 'thread_id' ), (int) Better_Messages()->functions->get_current_user_id(), $request->get_param( 'type' ) );
        }

        public function rest_do( WP_REST_Request $request ) {
            $thread_id = (int) $request->get_param( 'thread_id' );
            $member    = (int) $request->get_param( 'member' );
            $me        = (int) Better_Messages()->functions->get_current_user_id();
            $other     = $this->on() ? $this->other( $thread_id, $me ) : 0;
            $does      = $request->get_param( 'do' );
            $type      = $request->get_param( 'type' );
            $calls     = in_array( $does, array( 'join', 'leave', 'topup' ), true );

            if ( ! $this->on() || ( ! $other && ( $calls || $thread_id ) ) || ( ! $calls && ! $this->rule( $me ) ) ) {
                return $this->look( $thread_id, $me, $type );
            }

            $done = true;

            switch ( $does ) {
                case 'join':
                    $done = $this->join( $thread_id, $me, $type );
                    break;
                case 'leave':
                    $this->leave( $other, $me );
                    break;
                case 'topup':
                    $this->keep_free( $thread_id, $me, $type );
                    break;
                case 'call_back':
                    $done = $this->call_back( $me, $member );
                    break;
                case 'remove':
                    $this->leave( $me, $member, true );
                    break;
                case 'end':
                    $this->end_keeping( $me, $member ? $member : $other );
                    break;
                case 'pause':
                case 'resume':
                    $this->hold( $me, 'pause', 'pause' === $does );
                    break;
                case 'close':
                case 'reopen':
                    $this->hold( $me, 'closed', 'close' === $does );
                    break;
                default:
                    $this->drop_kind( $me, 'elsewhere' );
                    $this->next( $me, true );
            }

            return is_wp_error( $done ) ? $done : $this->look( $thread_id, $me, $type );
        }
    }

    function Better_Messages_Call_Line() {
        return Better_Messages_Call_Line::instance();
    }

endif;
