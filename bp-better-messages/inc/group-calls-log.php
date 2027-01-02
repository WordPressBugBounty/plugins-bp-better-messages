<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Group_Calls_Log' ) ) :

    class Better_Messages_Group_Calls_Log {

        const TASK     = 'better_messages_group_calls_log_job';
        const PER_PAGE = 20;
        const PEOPLE   = 1000;

        const CHECKED       = 'bm_group_calls_checked';
        const CHECK_EVERY_S = 30;

        const CONNECTING_S = 60;

        public $clock = 0;

        private $columns = null;
        private $rooms = array();

        private $read = array();

        private $counted = array();

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Group_Calls_Log();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'better_messages_group_call_joined', array( $this, 'joined' ), 10, 5 );
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( self::TASK, array( $this, 'close_ended' ) );
            add_action( 'better_messages_cleaner_job', array( $this, 'clean' ) );
            add_action( 'better_messages_thread_erased', array( $this, 'thread_erased' ) );
            add_action( 'deleted_user', array( $this, 'forget_user' ) );
            add_action( 'better_messages_guest_deleted', array( $this, 'forget_guest' ) );
            add_action( 'rest_api_init', array( $this, 'routes' ) );
        }

        public function table() {
            return bm_get_table( 'group_calls' );
        }

        public function now() {
            return $this->clock > 0 ? (int) $this->clock : time();
        }

        private function has( $column ) {
            if ( null === $this->columns ) {
                global $wpdb;

                $table  = $this->table();
                $silent = $wpdb->suppress_errors( true );

                $this->columns = $table ? (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$table}` WHERE `Field` IN ('id', 'credits', 'call_id', 'planned')" ) : array();

                $wpdb->suppress_errors( $silent );
            }

            return in_array( $column, $this->columns, true );
        }

        public function ready() {
            return $this->has( 'id' );
        }

        public function has_ids() {
            return $this->has( 'call_id' );
        }

        public function keeps_counted() {
            return $this->has( 'planned' );
        }

        public function keep_days() {
            return max( 0, (int) apply_filters( 'better_messages_group_calls_keep_days', 0 ) );
        }

        private function calls() {
            return function_exists( 'Better_Messages_Calls_Group' ) ? Better_Messages_Calls_Group() : null;
        }

        public function register_task() {
            if ( function_exists( 'Better_Messages_Worker' ) && Better_Messages()->websocket ) {
                Better_Messages_Worker()->add_task( self::TASK, MINUTE_IN_SECONDS );
            }
        }

        private function open_row( $thread_id, $type ) {
            global $wpdb;

            return $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `thread_id` = %d AND `type` = %s AND `ended_at` = 0 AND `blog_id` = %d ORDER BY `id` DESC LIMIT 1",
                (int) $thread_id, $type, (int) get_current_blog_id()
            ) );
        }

        private function people_of( $row ) {
            $people = json_decode( (string) $row->people, true );

            return is_array( $people ) ? array_values( array_unique( array_map( 'intval', $people ) ) ) : array();
        }

        private function limits() {
            $limits = function_exists( 'Better_Messages_Calls_Limits' ) ? Better_Messages_Calls_Limits() : null;

            return $limits && $limits->active() ? $limits : null;
        }

        private function next_id( $thread_id, $type, $last ) {
            $after = $last ? (int) $last->id . ':' . (int) $last->started_at : gmdate( 'Ymd', $this->now() );

            return $this->hash_id( array( 'next', (int) get_current_blog_id(), (int) $thread_id, $type, $after ) );
        }

        public function id_of( $row ) {
            return ! empty( $row->call_id ) ? (string) $row->call_id : $this->hash_id( array( 'row', (int) $row->id, (int) $row->started_at ) );
        }

        private function hash_id( array $of ) {
            return substr( hash_hmac( 'sha256', 'bm-group-call|' . implode( '|', $of ), wp_salt( 'auth' ) ), 0, 32 );
        }

        private function planned() {
            $planned = function_exists( 'Better_Messages_Planned_Calls' ) ? Better_Messages_Planned_Calls() : null;

            return $planned && $planned->active() ? $planned : null;
        }

        public function ids( $thread_id, $type ) {
            if ( ! $this->has_ids() ) {
                return array();
            }

            $thread_id = (int) $thread_id;
            $type      = 'audio' === $type ? 'audio' : 'video';
            $row       = $this->last( $thread_id, $type );
            $next      = $this->next_id( $thread_id, $type, $row );

            $this->read[ $thread_id . '|' . $type ] = $row;

            if ( ! $row ) {
                return array( 'call_id' => $next, 'new_call_id' => $next );
            }

            $id      = $this->id_of( $row );
            $planned = $this->planned();

            if ( $planned && $planned->goes_on( $id, $thread_id, $type ) ) {
                return array( 'call_id' => $id, 'new_call_id' => $id );
            }

            if ( (int) $row->ended_at > 0 ) {
                return array( 'call_id' => $next, 'new_call_id' => $next );
            }

            return array( 'call_id' => $id, 'new_call_id' => (int) $row->started_at > $this->now() - self::CONNECTING_S ? $id : $next );
        }

        public function last_read( $thread_id, $type ) {
            $key = (int) $thread_id . '|' . $type;

            return isset( $this->read[ $key ] ) ? $this->read[ $key ] : null;
        }

        public function id_after( $call_id, $thread_id, $type ) {
            $row = $this->call( $call_id );

            return $row ? $this->next_id( (int) $thread_id, $type, $row ) : $this->hash_id( array( 'after', (string) $call_id ) );
        }

        public function count_call( $call_id, $planned_id ) {
            $this->counted[ (string) $call_id ] = (int) $planned_id;
        }

        public function last_of_plan( array $planned ) {
            global $wpdb;

            return $this->keeps_counted() ? $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `thread_id` = %d AND `type` = %s AND `planned` = %d AND `blog_id` = %d ORDER BY `id` DESC LIMIT 1",
                (int) $planned['thread_id'], $planned['type'], (int) $planned['id'], (int) get_current_blog_id()
            ) ) : null;
        }

        public function has_counted() {
            global $wpdb;

            return $this->keeps_counted() && (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM `{$this->table()}` WHERE `counted` = 1 AND ( `ended_at` = 0 OR `ended_at` > %d ) AND `blog_id` = %d LIMIT 1",
                $this->now() - 15 * MINUTE_IN_SECONDS, (int) get_current_blog_id()
            ) );
        }

        public function call( $call_id ) {
            global $wpdb;

            if ( '' === (string) $call_id || ! $this->has_ids() ) {
                return null;
            }

            return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `call_id` = %s", (string) $call_id ) );
        }

        public function joined( $thread_id, $type, $user_id, $first = false, $call_id = '' ) {
            if ( ! $this->ready() ) {
                return;
            }

            $thread_id = (int) $thread_id;
            $user_id   = (int) $user_id;
            $type      = $type === 'audio' ? 'audio' : 'video';
            $call_id   = $this->has_ids() ? (string) $call_id : '';
            $limits    = $this->limits();
            $key       = $thread_id . '|' . $type;

            if ( ! $limits || ! $limits->limited( $thread_id ) ) {
                $read = '' !== $call_id && array_key_exists( $key, $this->read );
                $row  = $read ? $this->read[ $key ] : $this->written( $thread_id, $type, $call_id );

                $this->write_joined( $thread_id, $type, $user_id, $call_id, $row );
            } else {
                Better_Messages()->functions->with_lock( $limits->lock_key( $thread_id, $type ), function () use ( $limits, $thread_id, $type, $user_id, $call_id ) {
                    $this->write_joined( $thread_id, $type, $user_id, $call_id, $this->written( $thread_id, $type, $call_id ), $limits );
                }, 3 );
            }

            unset( $this->read[ $key ] );
        }

        private function written( $thread_id, $type, $call_id ) {
            if ( '' === $call_id ) {
                return $this->open_row( $thread_id, $type );
            }

            $row = $this->call( $call_id );

            return $row ? $row : $this->last( $thread_id, $type );
        }

        private function write_joined( $thread_id, $type, $user_id, $call_id, $row, $limits = null ) {
            for ( $try = 0; $try < 5; $try++ ) {
                $same = $row && ( '' === $call_id ? 0 === (int) $row->ended_at : $this->id_of( $row ) === $call_id );

                if ( $same ) {
                    $done = $this->add_person( $row, $user_id );
                } else {
                    if ( $row && 0 === (int) $row->ended_at ) {
                        $this->close( $row );
                    }

                    $done = $this->add_call( $thread_id, $type, $user_id, $call_id, $limits );
                }

                if ( $done ) {
                    return;
                }

                $row = $this->written( $thread_id, $type, $call_id );
            }
        }

        private function add_call( $thread_id, $type, $user_id, $call_id, $limits ) {
            global $wpdb;

            $new = array(
                'blog_id'    => (int) get_current_blog_id(),
                'thread_id'  => $thread_id,
                'type'       => $type,
                'started_by' => $limits ? $limits->starter( $thread_id, $type, $user_id ) : $user_id,
                'started_at' => $this->now(),
                'ended_at'   => 0,
                'joined'     => 1,
                'peak'       => 1,
                'people'     => wp_json_encode( array( $user_id ) ),
            );

            if ( '' === $call_id ) {
                $added = $wpdb->insert( $this->table(), $new );
            } else if ( isset( $this->counted[ $call_id ] ) ) {
                $new += array( 'call_id' => $call_id, 'counted' => 1, 'planned' => $this->counted[ $call_id ] );

                $added = $wpdb->query( $wpdb->prepare(
                    "INSERT IGNORE INTO `{$this->table()}` (`blog_id`, `thread_id`, `type`, `started_by`, `started_at`, `ended_at`, `joined`, `peak`, `people`, `call_id`, `counted`, `planned`) VALUES (%d, %d, %s, %d, %d, %d, %d, %d, %s, %s, %d, %d)",
                    array_values( $new )
                ) );
            } else {
                $new['call_id'] = $call_id;

                $added = $wpdb->query( $wpdb->prepare(
                    "INSERT IGNORE INTO `{$this->table()}` (`blog_id`, `thread_id`, `type`, `started_by`, `started_at`, `ended_at`, `joined`, `peak`, `people`, `call_id`) VALUES (%d, %d, %s, %d, %d, %d, %d, %d, %s, %s)",
                    array_values( $new )
                ) );
            }

            if ( ! $added ) {
                return false;
            }

            if ( $limits ) {
                $limits->started( (object) array_merge( $new, array( 'id' => (int) $wpdb->insert_id ) ) );
            }

            return true;
        }

        private function add_person( $row, $user_id ) {
            global $wpdb;

            $people = $this->people_of( $row );

            if ( ! in_array( $user_id, $people, true ) && count( $people ) < self::PEOPLE ) {
                $people[] = $user_id;
            }

            $new = array(
                'joined' => max( (int) $row->joined, count( $people ) ),
                'peak'   => max( (int) $row->peak, 2 ),
                'people' => wp_json_encode( $people ),
            );

            if ( $this->has_ids() && empty( $row->call_id ) ) {
                $new['call_id'] = $this->id_of( $row );
            }

            if ( (int) $row->ended_at > 0 ) {
                $new['ended_at'] = 0;

                if ( $this->counts_credits() ) {
                    $new['sampled_at'] = $this->now();
                }
            }

            $changes = false;

            foreach ( $new as $field => $value ) {
                $changes = $changes || ! isset( $row->$field ) || (string) $row->$field !== (string) $value;
            }

            if ( ! $changes ) {
                return true;
            }

            return (bool) $wpdb->update( $this->table(), $new, array( 'id' => (int) $row->id, 'people' => (string) $row->people, 'ended_at' => (int) $row->ended_at ) );
        }

        public function close_ended() {
            global $wpdb;

            $calls = $this->calls();

            if ( ! $this->ready() || ! $calls || ! method_exists( $calls, 'room_state' ) ) {
                return;
            }

            $limits = $this->limits();

            $order = $limits && $this->counts_credits() ? '`sampled_at` ASC, `id` ASC' : '`id` ASC';
            $rows  = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `ended_at` = 0 AND `blog_id` = %d ORDER BY {$order} LIMIT 50",
                (int) get_current_blog_id()
            ) );

            $open    = array();
            $counted = $this->counted_among( (array) $rows );

            foreach ( (array) $rows as $row ) {
                if ( $counted && ! empty( $row->counted ) && ! $counted->follow( $row ) ) {
                    continue;
                }

                $state = $calls->room_state( (int) $row->thread_id, (string) $row->type );

                if ( $state === null ) {
                    continue;
                }

                $this->rooms[ (int) $row->id ] = $state;
                $count = (int) $state['count'];

                $arriving = $limits && $limits->limited( (int) $row->thread_id )
                    ? $limits->still_arriving( $row )
                    : (int) $row->started_at > $this->now() - self::CONNECTING_S;

                if ( $count === 0 && ( $arriving || ( $counted && ! empty( $row->counted ) && $counted->goes_on( $row ) ) ) ) {
                    continue;
                }

                if ( $count === 0 ) {
                    $wpdb->update( $this->table(), array( 'ended_at' => $this->now() ), array( 'id' => (int) $row->id ) );
                } else {
                    $open[] = array( 'row' => $row, 'count' => $count, 'people' => is_array( $state['people'] ) ? $state['people'] : $this->people_of( $row ) );

                    if ( $count > (int) $row->peak ) {
                        $wpdb->update( $this->table(), array( 'peak' => $count ), array( 'id' => (int) $row->id ) );
                    }
                }
            }

            $seconds = $this->count_credits( $open );

            set_transient( self::CHECKED, time(), self::CHECK_EVERY_S );

            do_action( 'better_messages_group_calls_checked', $open, $seconds );
        }

        private function counted_among( array $rows ) {
            $ids = array();

            foreach ( $rows as $row ) {
                if ( ! empty( $row->counted ) ) {
                    $ids[] = $this->id_of( $row );
                }
            }

            if ( ! $ids || ! function_exists( 'Better_Messages_Counted_Calls' ) ) {
                return null;
            }

            Better_Messages_Counted_Calls()->look( $ids );

            return Better_Messages_Counted_Calls();
        }

        public function running( $thread_id, $type ) {
            return $this->ready() ? $this->open_row( $thread_id, 'audio' === $type ? 'audio' : 'video' ) : null;
        }

        public function last( $thread_id, $type, $before = 0 ) {
            global $wpdb;

            if ( ! $this->ready() ) {
                return null;
            }

            return $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM `{$this->table()}` WHERE `thread_id` = %d AND `type` = %s AND `blog_id` = %d AND `id` < %d ORDER BY `id` DESC LIMIT 1",
                (int) $thread_id, 'audio' === $type ? 'audio' : 'video', (int) get_current_blog_id(), $before > 0 ? (int) $before : PHP_INT_MAX
            ) );
        }

        public function close( $row, $at = 0 ) {
            global $wpdb;

            $wpdb->update( $this->table(), array( 'ended_at' => $at > 0 ? (int) $at : $this->now() ), array( 'id' => (int) $row->id, 'ended_at' => 0 ) );
        }

        public function close_ended_soon() {
            if ( false === get_transient( self::CHECKED ) ) {
                $this->close_ended();
            }
        }

        public function running_count() {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$this->table()}` WHERE `ended_at` = 0 AND `blog_id` = %d", (int) get_current_blog_id() ) );
        }

        private function counts_credits() {
            return $this->has( 'credits' );
        }

        private function unmetered() {
            $credits = function_exists( 'wordplus_credits' ) ? wordplus_credits() : null;
            $usage   = $credits ? $credits->usage() : null;

            return is_array( $usage ) && isset( $usage['calls'] ) && is_array( $usage['calls'] ) && (int) $usage['calls']['unmetered'] > 0 ? (int) $usage['calls']['unmetered'] : null;
        }

        private function count_credits( array $open ) {
            global $wpdb;

            $seconds = array();

            if ( empty( $open ) || ! $this->counts_credits() ) {
                return $seconds;
            }

            $now   = $this->now();
            $free  = $this->unmetered();
            $video = 0;
            $audio = 0;

            foreach ( $open as $call ) {
                if ( $call['row']->type === 'audio' ) {
                    $audio += $call['count'];
                } else {
                    $video += $call['count'];
                }
            }

            $above_video = 0;
            $above_audio = 0;

            if ( null !== $free ) {
                $above_video = max( 0, $video - $free );
                $above_audio = max( 0, $audio - max( 0, $free - $video ) * 25 / 16 ) / 2;
            }

            foreach ( $open as $call ) {
                $row     = $call['row'];
                $since   = (int) $row->sampled_at > 0 ? (int) $row->sampled_at : (int) $row->started_at;
                $minutes = max( 0, min( 120, $now - $since ) ) / 60;
                $rate    = $row->type === 'audio'
                    ? ( $audio > 0 ? $above_audio * $call['count'] / $audio : 0 )
                    : ( $video > 0 ? $above_video * $call['count'] / $video : 0 );

                $taken = $wpdb->query( $wpdb->prepare(
                    "UPDATE `{$this->table()}` SET `credits` = `credits` + %f, `sampled_at` = %d WHERE `id` = %d AND `sampled_at` = %d",
                    $rate * $minutes, $now, (int) $row->id, (int) $row->sampled_at
                ) );

                if ( $taken ) {
                    $seconds[ (int) $row->id ] = max( 0, $now - $since );
                }
            }

            return $seconds;
        }

        public function clean() {
            global $wpdb;

            $days = $this->keep_days();

            if ( ! $this->ready() || $days <= 0 ) {
                return;
            }

            $wpdb->query( $wpdb->prepare(
                "DELETE FROM `{$this->table()}` WHERE `ended_at` > 0 AND `ended_at` < %d LIMIT 1000",
                $this->now() - $days * DAY_IN_SECONDS
            ) );
        }

        public function thread_erased( $thread_id ) {
            global $wpdb;

            if ( $this->ready() ) {
                if ( function_exists( 'Better_Messages_Counted_Calls' ) ) {
                    foreach ( array( 'video', 'audio' ) as $type ) {
                        Better_Messages_Counted_Calls()->end_here( (int) $thread_id, $type );
                    }
                }

                $wpdb->delete( $this->table(), array( 'thread_id' => (int) $thread_id ) );
            }
        }

        public function forget_user( $user_id ) {
            global $wpdb;

            if ( ! $this->ready() ) {
                return;
            }

            $user_id = (int) $user_id;

            $wpdb->update( $this->table(), array( 'started_by' => 0 ), array( 'started_by' => $user_id ) );

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `id`, `people` FROM `{$this->table()}` WHERE `people` LIKE %s LIMIT 5000",
                '%' . $wpdb->esc_like( (string) $user_id ) . '%'
            ) );

            foreach ( (array) $rows as $row ) {
                $people = $this->people_of( $row );

                if ( in_array( $user_id, $people, true ) ) {
                    $wpdb->update( $this->table(), array( 'people' => wp_json_encode( array_values( array_diff( $people, array( $user_id ) ) ) ) ), array( 'id' => (int) $row->id ) );
                }
            }
        }

        public function forget_guest( $guest_id ) {
            $this->forget_user( -1 * abs( (int) $guest_id ) );
        }

        public function can_view() {
            return current_user_can( 'bm_can_administrate' );
        }

        public function routes() {
            register_rest_route( 'better-messages/v1/admin', '/groupCalls', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_list' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( 'better-messages/v1/admin', '/groupCalls/running', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_running' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( 'better-messages/v1/admin', '/groupCalls/count', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_count' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( 'better-messages/v1/admin', '/groupCalls/(?P<id>\d+)', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_one' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );

            register_rest_route( 'better-messages/v1/admin', '/groupCalls/(?P<id>\d+)/end', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_end' ),
                'permission_callback' => array( $this, 'can_view' ),
            ) );
        }

        private function person( $user_id ) {
            if ( (int) $user_id === 0 ) {
                return null;
            }

            $item = Better_Messages()->functions->rest_user_item( (int) $user_id );

            return array(
                'id'     => (int) $user_id,
                'name'   => isset( $item['name'] ) ? wp_strip_all_tags( (string) $item['name'] ) : '',
                'avatar' => isset( $item['avatar'] ) ? (string) $item['avatar'] : '',
                'url'    => isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '',
            );
        }

        public function title_of( $thread_id ) {
            $room = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                $chat_id = Better_Messages()->network->linked_id( (int) $thread_id, 'chat_id' );

                return $chat_id > 0 && get_post_type( $chat_id ) === 'bpbm-chat' ? html_entity_decode( get_the_title( $chat_id ), ENT_QUOTES ) : null;
            } );

            if ( $room !== null ) {
                return $room;
            }

            $thread = Better_Messages()->functions->get_thread( (int) $thread_id );

            if ( ! $thread ) {
                return sprintf( _x( 'Conversation %s', 'WP Admin', 'bp-better-messages' ), (int) $thread_id );
            }

            $subject = trim( html_entity_decode( (string) Better_Messages()->encryption->open_subject( (string) $thread->subject, (int) $thread_id ), ENT_QUOTES ) );

            return $subject !== '' ? $subject : sprintf( _x( 'Conversation %s', 'WP Admin', 'bp-better-messages' ), (int) $thread_id );
        }

        private function rest_row( $row, $with_people = false ) {
            $joined = $this->people_of( $row );
            $people = $with_people ? array_values( array_filter( array_map( array( $this, 'person' ), array_slice( $joined, 0, 200 ) ) ) ) : array();
            $now    = null;
            $count  = null;

            if ( $with_people && (int) $row->ended_at === 0 ) {
                $calls = $this->calls();

                if ( ! isset( $this->rooms[ (int) $row->id ] ) && $calls && method_exists( $calls, 'room_state' ) ) {
                    $this->rooms[ (int) $row->id ] = $calls->room_state( (int) $row->thread_id, (string) $row->type );
                }

                $state = isset( $this->rooms[ (int) $row->id ] ) ? $this->rooms[ (int) $row->id ] : null;
                $ids   = is_array( $state ) ? $state['people'] : null;
                $count = is_array( $state ) ? (int) $state['count'] : null;

                if ( is_array( $ids ) ) {
                    $now = array_values( array_filter( array_map( array( $this, 'person' ), array_slice( $ids, 0, 200 ) ) ) );
                }
            }

            return array(
                'id'        => (int) $row->id,
                'threadId'  => (int) $row->thread_id,
                'viewLink'  => (string) Better_Messages()->functions->add_hash_arg( 'conversation/' . (int) $row->thread_id, array( 'scrollToContainer' => '' ), Better_Messages()->functions->get_link() ),
                'title'     => $this->title_of( (int) $row->thread_id ),
                'video'     => $row->type === 'video',
                'startedBy' => $this->person( (int) $row->started_by ),
                'startedAt' => (int) $row->started_at,
                'endedAt'   => (int) $row->ended_at,
                'joined'    => (int) $row->joined,
                'peak'      => (int) $row->peak,
                'people'    => $people,
                'inCall'    => $now,
                'inCallNow' => $count,
                'credits'   => isset( $row->credits ) && null !== $this->unmetered() ? round( (float) $row->credits, 2 ) : null,
                'recording' => (int) $row->recording_id > 0,
                'watchLink' => (int) $row->ended_at === 0 && function_exists( 'Better_Messages_Calls_Group' ) ? Better_Messages_Calls_Group()->watch_screen_url( (int) $row->thread_id, (string) $row->type ) : '',
            );
        }

        public function rest_list( WP_REST_Request $request ) {
            global $wpdb;

            $empty = array( 'total' => 0, 'page' => 1, 'pages' => 0, 'running' => array(), 'calls' => array(), 'keptDays' => $this->keep_days(), 'included' => $this->unmetered() );

            if ( ! $this->ready() ) {
                return $empty;
            }

            $with_running = ! in_array( (string) $request->get_param( 'running' ), array( '0', 'false' ), true );

            if ( $with_running ) {
                $this->close_ended();
            } else {
                $this->close_ended_soon();
            }

            $blog    = (int) get_current_blog_id();
            $page    = max( 1, (int) $request->get_param( 'page' ) );
            $total   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$this->table()}` WHERE `ended_at` > 0 AND `blog_id` = %d", $blog ) );
            $rows    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `ended_at` > 0 AND `blog_id` = %d ORDER BY `id` DESC LIMIT %d, %d", $blog, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) );

            $out = $empty;
            $out['total'] = $total;
            $out['page']  = $page;
            $out['pages'] = (int) ceil( $total / self::PER_PAGE );

            if ( $with_running ) {
                $out['running'] = $this->running_rows();
            }

            foreach ( (array) $rows as $row ) {
                $out['calls'][] = $this->rest_row( $row );
            }

            return $out;
        }

        private function running_rows() {
            global $wpdb;

            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `ended_at` = 0 AND `blog_id` = %d ORDER BY `id` DESC LIMIT 50", (int) get_current_blog_id() ) );
            $out  = array();

            foreach ( (array) $rows as $row ) {
                $out[] = $this->rest_row( $row, true );
            }

            return $out;
        }

        public function rest_running( WP_REST_Request $request ) {
            if ( ! $this->ready() ) {
                return array( 'running' => array() );
            }

            $this->close_ended();

            return array( 'running' => $this->running_rows() );
        }

        public function rest_count( WP_REST_Request $request ) {
            $this->close_ended_soon();

            return array( 'running' => $this->running_count() );
        }

        public function rest_one( WP_REST_Request $request ) {
            global $wpdb;

            $row = $this->ready() ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `id` = %d AND `blog_id` = %d", (int) $request->get_param( 'id' ), (int) get_current_blog_id() ) ) : null;

            if ( ! $row ) {
                return new WP_Error( 'rest_not_found', _x( 'This group call was not found', 'WP Admin', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            return array( 'call' => $this->rest_row( $row, true ) );
        }

        public function rest_end( WP_REST_Request $request ) {
            global $wpdb;

            $calls = $this->calls();
            $row   = $this->ready() ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$this->table()}` WHERE `id` = %d AND `blog_id` = %d", (int) $request->get_param( 'id' ), (int) get_current_blog_id() ) ) : null;

            if ( ! $row || (int) $row->ended_at > 0 || ! $calls || ! method_exists( $calls, 'end_room' ) ) {
                return new WP_Error( 'rest_not_found', _x( 'This group call is not running', 'WP Admin', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            if ( false === $calls->end_room( (int) $row->thread_id, (string) $row->type, $this->people_of( $row ) ) ) {
                return new WP_Error( 'call_server_refused', __( 'The call server could not do this. Please try again.', 'bp-better-messages' ), array( 'status' => 502 ) );
            }

            $wpdb->update( $this->table(), array( 'ended_at' => $this->now() ), array( 'id' => (int) $row->id ) );

            do_action( 'better_messages_group_call_ended_for_everyone', (int) $row->thread_id, (string) $row->type );

            return array( 'result' => true );
        }
    }

endif;

function Better_Messages_Group_Calls_Log() {
    return Better_Messages_Group_Calls_Log::instance();
}
