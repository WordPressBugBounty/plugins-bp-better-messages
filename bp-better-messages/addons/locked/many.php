<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Locked_Many' ) ) :

    class Better_Messages_Locked_Many {

        const TASK   = 'better_messages_locked_many_job';
        const NEXT   = 'better_messages_locked_many';
        const QUIET  = 'bm_no_offers';
        const BATCH  = 25;
        const BUDGET = 20;
        const AHEAD  = 90;
        const NAMED  = 100;
        const LISTED = 20;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Locked_Many();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( self::TASK, array( $this, 'work' ) );
        }

        private static function table() {
            return bm_get_table( 'locked_many' );
        }

        private static function locked() {
            return Better_Messages_Locked::instance();
        }

        private static function no( $code, $text, $status = 409, array $more = array() ) {
            return new WP_Error( $code, $text, array( 'status' => $status ) + $more );
        }

        private static function failed() {
            return self::no( 'locked_failed', _x( 'This couldn’t be sent. Try again.', 'Locked messages', 'bp-better-messages' ), 503 );
        }

        private static function rows( $sql, ...$values ) {
            global $wpdb;

            $rows = $wpdb->get_results( $values ? $wpdb->prepare( $sql, ...$values ) : $sql );

            return '' === (string) $wpdb->last_error && is_array( $rows ) ? $rows : null;
        }

        private static function in( array $ids ) {
            return implode( ',', array_map( 'intval', $ids ) ) ?: '0';
        }

        public function routes( callable $route, $member ) {
            $asked = static function ( $request ) { return array_diff_key( $request->get_params(), array( 'send' => 1 ) ); };

            $route( '/locked/(?P<send>\d+)/many', 'GET', $member, function ( $request, $user ) use ( $asked ) {
                return $this->look( $user, (int) $request['send'], $asked( $request ) );
            } );
            $route( '/locked/(?P<send>\d+)/many', 'POST', $member, function ( $request, $user ) use ( $asked ) {
                return $this->start( $user, (int) $request['send'], $asked( $request ) );
            } );
            $route( '/locked/(?P<send>\d+)/many/people', 'GET', $member, function ( $request, $user ) {
                return $this->named( $user, (int) $request['send'], $request->get_param( 'search' ) );
            } );
            $route( '/locked/many/(?P<id>\d+)/stop', 'POST', $member, function ( $request, $user ) {
                return $this->stop( $user, (int) $request['id'] );
            } );
            $route( '/locked/(?P<send>\d+)/offers', 'GET', $member, function ( $request, $user ) {
                return $this->offers( $user, (int) $request['send'] );
            } );
            $route( '/locked/(?P<send>\d+)/offers', 'POST', $member, function ( $request, $user ) {
                return $this->want( $user, (int) $request['send'], $request->get_param( 'from' ) );
            } );
        }

        public function people( $send, $price, array $who, $most ) {
            $wallet = self::locked()->wallet();
            $all    = $wallet ? $this->threads( $send->seller ) : null;
            $paid   = $wallet && $who['paid'] > 0 ? $wallet->payers( $send->seller, $who['paid'] ) : array();

            if ( null === $all || ! is_array( $paid ) ) {
                return null;
            }

            $paid   = array_fill_keys( $paid, true );
            $named  = isset( $who['chosen'] ) ? array_fill_keys( (array) $who['chosen'], true ) : null;
            $chosen = null !== $named ? array_intersect_key( $all, $named ) :
                array_filter( $all, static function ( $one, $member ) use ( $paid, $who ) { return isset( $paid[ $member ] ) || ( $who['wrote'] && $one['wrote'] ); }, ARRAY_FILTER_USE_BOTH );
            $missed = array( 'has' => 0, 'got' => 0, 'quiet' => 0, 'away' => 0, 'cant' => 0, 'over' => 0 );
            $left   = array_keys( $chosen );
            $seen   = array();

            foreach ( array_chunk( $left, 1000 ) as $some ) {
                $rows = self::rows( "SELECT ID AS id,TIMESTAMPDIFF(SECOND,'1970-01-01 00:00:00',last_activity) AS at FROM " . bm_get_table( 'users' ) . ' WHERE ID IN (' . self::in( $some ) . ')' );

                if ( null === $rows ) {
                    return null;
                }

                foreach ( $rows as $row ) {
                    $seen[ (int) $row->id ] = (int) $row->at;
                }
            }

            foreach ( array( 'has', 'got', 'quiet' ) as $why ) {
                $out = $this->$why( $send, $price, $left );

                if ( null === $out ) {
                    return null;
                }

                $missed[ $why ] = count( $out );
                $left           = array_values( array_diff( $left, $out ) );
            }

            if ( $who['away'] > 0 ) {
                $here           = array_values( array_filter( $left, static function ( $member ) use ( $seen, $who ) { return ( $seen[ $member ] ?? 0 ) >= time() - $who['away'] * DAY_IN_SECONDS; } ) );
                $missed['away'] = count( $left ) - count( $here );
                $left           = $here;
            }

            usort( $left, static function ( $one, $two ) use ( $seen ) { return array( $seen[ $two ] ?? 0, $two ) <=> array( $seen[ $one ] ?? 0, $one ); } );

            $may = array();

            while ( $left && count( $may ) < $most ) {
                $some            = array_splice( $left, 0, 200 );
                $good            = $wallet->takes( $send->seller, $some );
                $missed['cant'] += count( $some ) - count( $good );
                $may             = array_merge( $may, $good );
            }

            $missed['over'] = count( $left ) + max( 0, count( $may ) - $most );

            if ( null !== $named ) {
                $missed['cant'] += $missed['quiet'] + count( $named ) - count( $chosen );
                $missed['quiet'] = 0;
            }

            $people         = array();

            foreach ( array_slice( $may, 0, $most ) as $member ) {
                $people[ $member ] = $chosen[ $member ]['thread'];
            }

            return array( 'people' => $people, 'chosen' => count( null !== $named ? $named : $chosen ), 'missed' => $missed );
        }

        private function threads( $seller ) {
            $mine  = bm_get_table( 'recipients' );
            $rows  = self::rows( "SELECT o.user_id AS member,o.thread_id AS thread FROM $mine r JOIN " . bm_get_table( 'threads' ) . " t ON t.id=r.thread_id AND t.type='thread'
                JOIN $mine o ON o.thread_id=r.thread_id AND o.user_id>0 AND o.user_id<>r.user_id AND o.is_deleted=0
                WHERE r.user_id=%d AND r.is_deleted=0 AND NOT EXISTS(SELECT 1 FROM $mine x WHERE x.thread_id=r.thread_id AND x.user_id NOT IN (r.user_id,o.user_id))
                AND NOT EXISTS(SELECT 1 FROM " . bm_get_table( 'threadsmeta' ) . " e WHERE e.bm_thread_id=r.thread_id AND e.meta_key IN ('bm_e2e','unique_tag')) ORDER BY o.thread_id", $seller );
            $all   = array();
            $first = array();

            foreach ( null === $rows ? array() : array_chunk( array_column( $rows, 'thread' ), 1000 ) as $some ) {
                $begun = self::rows( 'SELECT m.thread_id AS thread,m.sender_id AS sender FROM ' . bm_get_table( 'messages' ) . ' m JOIN (SELECT MIN(id) AS id FROM ' . bm_get_table( 'messages' ) .
                    ' WHERE thread_id IN (' . self::in( $some ) . ') AND sender_id<>0 GROUP BY thread_id) f ON f.id=m.id' );

                if ( null === $begun ) {
                    return null;
                }

                $first += array_column( $begun, 'sender', 'thread' );
            }

            foreach ( (array) $rows as $row ) {
                $member         = (int) $row->member;
                $all[ $member ] = array( 'thread' => (int) $row->thread, 'wrote' => ! empty( $all[ $member ]['wrote'] ) || (int) ( $first[ $row->thread ] ?? 0 ) === $member );
            }

            return null === $rows ? null : $all;
        }

        private function has( $send, $price, array $people ) {
            $rows = self::rows( 'SELECT DISTINCT member FROM ' . bm_get_table( 'locked_opened' ) . " WHERE item=%d AND state='open' AND member IN (" . self::in( $people ) . ')', $send->item );

            return null === $rows ? null : array_map( 'intval', array_column( $rows, 'member' ) );
        }

        private function got( $send, $price, array $people ) {
            $rows = self::rows( 'SELECT DISTINCT r.user_id AS member FROM ' . bm_get_table( 'locked_sends' ) . ' s JOIN ' . bm_get_table( 'recipients' ) . ' r ON r.thread_id=s.thread_id
                WHERE s.item=%d AND s.message_id>0 AND s.price<=%d AND r.user_id IN (' . self::in( $people ) . ')', $send->item, $price );

            return null === $rows ? null : array_map( 'intval', array_column( $rows, 'member' ) );
        }

        private function quiet( $send, $price, array $people ) {
            global $wpdb;

            $rows = self::rows( "SELECT DISTINCT user_id AS member FROM $wpdb->usermeta WHERE meta_key=%s AND meta_value IN ('0',%s) AND user_id IN (" . self::in( $people ) . ')', self::QUIET, (string) $send->seller );

            return null === $rows ? null : array_map( 'intval', array_column( $rows, 'member' ) );
        }

        public function wants( $member, $seller ) {
            $said = array_map( 'intval', (array) get_user_meta( $member, self::QUIET, false ) );

            return in_array( 0, $said, true ) ? 'all' : ( in_array( (int) $seller, $said, true ) ? 'seller' : '' );
        }

        private function mine( $member, $send_id ) {
            $send = self::locked()->sent( $send_id );

            return $send && $send->many && $send->seller !== $member && Better_Messages()->functions->is_thread_participant( $member, $send->thread_id ) ? $send :
                ( false === $send ? Better_Messages_Locked::unsure() : Better_Messages_Locked::gone() );
        }

        public function offers( $member, $send_id ) {
            $send = $this->mine( $member, $send_id );

            return is_wp_error( $send ) ? $send : array( 'from' => $this->wants( $member, $send->seller ) );
        }

        public function want( $member, $send_id, $from ) {
            $send = $this->mine( $member, $send_id );

            if ( is_wp_error( $send ) || ! in_array( $from, array( '', 'seller', 'all' ), true ) ) {
                return is_wp_error( $send ) ? $send : self::no( 'locked_field', _x( 'Choose from whom.', 'Locked messages', 'bp-better-messages' ), 400, array( 'field' => 'from' ) );
            }

            delete_user_meta( $member, self::QUIET, '0' );

            if ( 'all' === $from ) {
                add_user_meta( $member, self::QUIET, '0' );
            } else {
                delete_user_meta( $member, self::QUIET, (string) $send->seller );
                'seller' === $from && add_user_meta( $member, self::QUIET, (string) $send->seller );
            }

            return array( 'from' => $this->wants( $member, $send->seller ) );
        }

        private function may( $member, $send_id ) {
            $send   = self::locked()->sent( $send_id );
            $wallet = self::locked()->wallet();

            if ( ! $send || $send->seller !== $member || $send->buyer || $send->request ) {
                return false === $send ? Better_Messages_Locked::unsure() : Better_Messages_Locked::gone();
            }

            $rules   = $wallet ? $wallet->many( $member ) : null;
            $message = 'offered' === $send->state ? Better_Messages()->functions->get_message( $send->message_id ) : null;

            if ( ! $rules ) {
                return self::no( 'locked_many_off', _x( 'You can’t send this to many here.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            if ( is_wp_error( $rules ) || ! $message ) {
                return is_wp_error( $rules ) ? $rules : Better_Messages_Locked::gone();
            }

            return (int) $message->is_pending ? self::no( 'locked_many_held', _x( 'Somebody of the site has to look at this message first.', 'Locked messages', 'bp-better-messages' ) ) : compact( 'send', 'rules' );
        }

        public function can( $send ) {
            return 'offered' === $send->state && ! $send->buyer && ! $send->request && self::locked()->sends_to_many( $send->seller );
        }

        private static function who( array $asked ) {
            if ( isset( $asked['chosen'] ) ) {
                $chosen = array_values( array_unique( array_filter( array_map( 'intval', is_array( $asked['chosen'] ) ? $asked['chosen'] : explode( ',', (string) $asked['chosen'] ) ), static function ( $id ) { return $id > 0; } ) ) );
                sort( $chosen );

                if ( ! $chosen || count( $chosen ) > self::NAMED ) {
                    return self::no( 'locked_field', $chosen ?
                        /* translators: %s: a number of people. */
                        sprintf( _x( 'Choose up to %s people.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( self::NAMED ) ) :
                        _x( 'Choose who gets it.', 'Locked messages', 'bp-better-messages' ), 400, array( 'field' => 'to' ) );
                }

                return array( 'paid' => 0, 'away' => 0, 'wrote' => false, 'chosen' => $chosen );
            }

            if ( array_intersect_key( $asked, array( 'people' => 1, 'members' => 1, 'users' => 1, 'list' => 1 ) ) ) {
                return self::no( 'locked_many_people', _x( 'People can’t be named here. Choose from those who paid you or wrote to you.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            $who = array();

            foreach ( array( 'paid' => 90, 'away' => 60 ) as $name => $usual ) {
                $days = $asked[ $name ] ?? $usual;

                if ( ! is_numeric( $days ) || (int) $days != $days || $days < 0 || $days > 3650 ) {
                    return self::no( 'locked_field', _x( 'Enter days from 0 to 3,650.', 'Locked messages', 'bp-better-messages' ), 400, array( 'field' => $name ) );
                }

                $who[ $name ] = (int) $days;
            }

            $who['wrote'] = ! empty( $asked['wrote'] );

            return $who['paid'] || $who['wrote'] ? $who : self::no( 'locked_field', _x( 'Choose who gets it.', 'Locked messages', 'bp-better-messages' ), 400, array( 'field' => 'to' ) );
        }

        private static function price( $send, $price, $seller ) {
            $rules = self::locked()->wallet()->seller( $seller );

            if ( is_wp_error( $rules ) ) {
                return $rules;
            }

            if ( ! is_int( $price ) || $price < $rules['least'] || $price > $rules['most'] ) {
                return self::no( 'locked_field', sprintf(
                    /* translators: 1: the lowest price, 2: the highest price, both numbers. */
                    _x( 'Enter a price from %1$s to %2$s.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( $rules['least'] ), number_format_i18n( $rules['most'] ) ), 400, array( 'field' => 'price' ) );
            }

            return $send->prices && $price > array_sum( $send->prices ) ? self::no( 'locked_field', sprintf(
                /* translators: %s: a number of Coins. */
                _x( 'All files one by one cost %s. The price for everything can’t be higher.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( array_sum( $send->prices ) ) ), 400, array( 'field' => 'price' ) ) : $price;
        }

        public function named( $member, $send_id, $search ) {
            global $wpdb;

            $may = $this->may( $member, $send_id );

            if ( is_wp_error( $may ) ) {
                return $may;
            }

            $search = is_string( $search ) ? trim( sanitize_text_field( $search ) ) : '';
            $like   = '%' . $wpdb->esc_like( $search ) . '%';
            $all    = $this->threads( $member );
            $found  = array();

            foreach ( null === $all ? array() : array_chunk( array_keys( $all ), 1000 ) as $some ) {
                $sql  = 'SELECT ID AS id FROM ' . bm_get_table( 'users' ) . ' WHERE ID IN (' . self::in( $some ) . ')';
                $rows = '' === $search ? self::rows( $sql ) :
                    self::rows( $sql . " AND (display_name LIKE %s OR nickname LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT(first_name,' ',last_name) LIKE %s)", $like, $like, $like, $like, $like );

                if ( null === $rows ) {
                    $all = null;
                    break;
                }

                $found = array_merge( $found, array_map( 'intval', array_column( $rows, 'id' ) ) );
            }

            if ( null === $all ) {
                return self::no( 'locked_unsure', _x( 'Your conversations can’t be read right now. Try again in a moment.', 'Locked messages', 'bp-better-messages' ), 503 );
            }

            usort( $found, static function ( $one, $two ) use ( $all ) { return $all[ $two ]['thread'] <=> $all[ $one ]['thread']; } );

            return array(
                'people' => array_map( array( Better_Messages()->functions, 'rest_user_item' ), array_slice( $found, 0, self::LISTED ) ),
                'most'   => min( self::NAMED, $may['rules']['people'] ),
            );
        }

        public function look( $member, $send_id, array $asked ) {
            $may = $this->may( $member, $send_id );
            $who = is_wp_error( $may ) ? $may : self::who( $asked );

            if ( is_wp_error( $who ) ) {
                return $who;
            }

            $price = isset( $asked['price'] ) ? self::price( $may['send'], is_numeric( $asked['price'] ) ? (int) $asked['price'] : null, $member ) : $may['send']->price;

            if ( is_wp_error( $price ) ) {
                return $price;
            }

            $people = $this->people( $may['send'], $price, $who, $may['rules']['people'] );
            $sent   = $this->results( $may['send']->item );

            if ( null === $people || null === $sent ) {
                return self::no( 'locked_unsure', _x( 'This can’t be counted right now. Try again in a moment.', 'Locked messages', 'bp-better-messages' ), 503 );
            }

            $earns = self::locked()->earns( $member, array( $price ) );

            return array(
                'price' => $may['send']->price, 'chosen' => $people['chosen'], 'missed' => $people['missed'], 'count' => count( $people['people'] ),
                'next'  => $this->next_day( $member, time(), $may['rules']['days'] ), 'most' => $may['rules']['people'], 'days' => $may['rules']['days'], 'sent' => $sent,
            ) + ( null === $earns ? array() : array( 'earns' => $earns ) );
        }

        private function next_day( $member, $at, $days ) {
            $span = $days * DAY_IN_SECONDS;
            $rows = $days ? self::rows( 'SELECT start_at FROM ' . self::table() . " WHERE seller=%d AND blog_id=%d AND start_at>%d AND start_at<%d AND (state<>'stopped' OR sent>0) ORDER BY start_at DESC LIMIT 1",
                $member, get_current_blog_id(), $at - $span, $at + $span ) : array();

            return null === $rows ? $at + HOUR_IN_SECONDS : ( $rows ? (int) $rows[0]->start_at + $span : 0 );
        }

        public function start( $member, $send_id, array $asked ) {
            global $wpdb;

            $may = $this->may( $member, $send_id );
            $who = is_wp_error( $may ) ? $may : self::who( $asked );

            if ( is_wp_error( $who ) ) {
                return $who;
            }

            $send   = $may['send'];
            $price  = self::price( $send, $asked['price'] ?? null, $member );
            $intent = is_string( $asked['intent'] ?? null ) ? $asked['intent'] : '';
            $now    = time();
            $at     = $asked['at'] ?? null;

            if ( is_wp_error( $price ) ) {
                return $price;
            }

            if ( ! preg_match( '/^[A-Za-z0-9-]{16,64}$/D', $intent ) ) {
                return self::no( 'locked_intent', _x( 'Load the page again and send it once more.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            if ( null !== $at && ( ! is_int( $at ) || $at < $now - MINUTE_IN_SECONDS || $at > $now + self::AHEAD * DAY_IN_SECONDS ) ) {
                /* translators: %s: a number of days. */
                return self::no( 'locked_field', sprintf( _x( 'Choose a time within the next %s days.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( self::AHEAD ) ), 400, array( 'field' => 'at' ) );
            }

            $at   = max( $now, (int) $at );
            $lock = Better_Messages()->functions->lock( 'locked_many:' . $member );

            if ( false === $lock ) {
                return self::failed();
            }

            try {
                $before =self::rows( 'SELECT price,who,start_at,created_at FROM ' . self::table() . ' WHERE seller=%d AND intent=%s', $member, $intent );
                $next   = $before ? 0 : $this->next_day( $member, $at, $may['rules']['days'] );

                if ( null === $before || $next ) {
                    return null === $before ? self::failed() : self::no( 'locked_many_soon', sprintf(
                        /* translators: 1: a number of days, 2: a date with a time. */
                        _nx( 'You can send to many once a day. The next one can go out on %2$s.', 'You can send to many once in %1$s days. The next one can go out on %2$s.', $may['rules']['days'], 'Locked messages', 'bp-better-messages' ),
                        number_format_i18n( $may['rules']['days'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ), 409, array( 'field' => 'at', 'next' => $next ) );
                }

                if ( ! $before ) {
                    $people = $this->people( $send, $price, $who, $may['rules']['people'] );

                    if ( ! $people || ! $people['people'] ) {
                        return $people ? self::no( 'locked_field', _x( 'Nobody is left who would get it. Choose others.', 'Locked messages', 'bp-better-messages' ), 409, array( 'field' => 'to' ) ) : self::failed();
                    }

                    $made = $wpdb->insert( self::table(), array(
                        'blog_id' => get_current_blog_id(), 'item' => $send->item, 'send' => $send->id, 'seller' => $member, 'price' => $price, 'who' => wp_json_encode( $who ),
                        'people' => '', 'total' => count( $people['people'] ), 'missed' => '', 'state' => 'waiting', 'intent' => $intent, 'start_at' => $at, 'created_at' => $now, 'updated_at' => $now,
                    ), array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d' ) );

                    if ( ! $made ) {
                        return self::failed();
                    }
                }
            } finally {
                Better_Messages()->functions->unlock( $lock );
            }

            $this->plan();

            $sent = array( 'sent' => (array) $this->results( $send->item ) );

            return ! $before || ( (int) $before[0]->price === $price && $before[0]->who === wp_json_encode( $who ) && (int) $before[0]->start_at === max( (int) $before[0]->created_at, (int) ( $asked['at'] ?? 0 ) ) ) ? $sent :
                self::no( 'locked_sent', _x( 'It was sent before you changed it.', 'Locked messages', 'bp-better-messages' ), 409, array( 'price' => (int) $before[0]->price ) + $sent );
        }

        public function stop( $member, $id ) {
            global $wpdb;

            $rows = self::rows( 'SELECT item FROM ' . self::table() . ' WHERE id=%d AND seller=%d', $id, $member );

            if ( ! $rows ) {
                return null === $rows ? self::failed() : Better_Messages_Locked::gone();
            }

            if ( false === $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET state='stopped',why='seller',people='',updated_at=%d WHERE id=%d AND state IN ('waiting','sending')", time(), $id ) ) ) {
                return self::failed();
            }

            $this->plan();

            return array( 'sent' => (array) $this->results( (int) $rows[0]->item ) );
        }

        public function results( $item ) {
            $rows = self::rows( 'SELECT id,state,why,price,total,sent,missed,start_at FROM ' . self::table() . ' WHERE item=%d ORDER BY id DESC LIMIT 20', $item );

            if ( ! $rows ) {
                return $rows;
            }

            $ids    = self::in( array_column( $rows, 'id' ) );
            $sends  = bm_get_table( 'locked_sends' );
            $seen   = self::rows( "SELECT s.many,COUNT(*) AS n FROM $sends s JOIN " . bm_get_table( 'messages' ) . ' m ON m.id=s.message_id JOIN ' . bm_get_table( 'recipients' ) .
                " r ON r.thread_id=s.thread_id AND r.user_id<>s.seller AND r.last_read>=m.date_sent WHERE s.item=%d AND s.many IN ($ids) GROUP BY s.many", $item );
            $opened = self::rows( "SELECT s.many,COUNT(DISTINCT o.member) AS n,SUM(o.price) AS coins FROM $sends s JOIN " . bm_get_table( 'locked_opened' ) . " o ON o.item=s.item AND o.send=s.id AND o.state='open'
                WHERE s.item=%d AND s.many IN ($ids) GROUP BY s.many", $item );

            if ( null === $seen || null === $opened ) {
                return null;
            }

            $seen   = array_column( $seen, 'n', 'many' );
            $coins  = array_column( $opened, 'coins', 'many' );
            $opened = array_column( $opened, 'n', 'many' );

            return array_map( static function ( $row ) use ( $seen, $opened, $coins ) {
                $missed = json_decode( (string) $row->missed, true );

                return array(
                    'id' => (int) $row->id, 'state' => $row->state, 'why' => $row->why, 'price' => (int) $row->price, 'total' => (int) $row->total, 'sent' => (int) $row->sent, 'start' => (int) $row->start_at,
                    'missed' => is_array( $missed ) ? array_sum( $missed ) : 0, 'seen' => (int) ( $seen[ $row->id ] ?? 0 ), 'opened' => (int) ( $opened[ $row->id ] ?? 0 ), 'coins' => (int) ( $coins[ $row->id ] ?? 0 ),
                );
            }, $rows );
        }

        public function register_task() {
            if ( isset( wp_load_alloptions()[ self::NEXT ] ) ) {
                Better_Messages_Worker()->add_task( self::TASK, MINUTE_IN_SECONDS );
            }
        }

        private function plan() {
            $rows = self::rows( 'SELECT MIN(start_at) AS at FROM ' . self::table() . " WHERE blog_id=%d AND state IN ('waiting','sending')", get_current_blog_id() );
            $next = null === $rows ? time() : (int) $rows[0]->at;

            if ( ! $next ) {
                delete_option( self::NEXT );

                return;
            }

            update_option( self::NEXT, $next, true );

            if ( $next <= time() ) {
                Better_Messages_Worker()->add_task( self::TASK, MINUTE_IN_SECONDS );
                Better_Messages_Worker()->run_soon( self::TASK );
            }
        }

        public function work() {
            if ( ! self::locked()->installed() || (int) ( wp_load_alloptions()[ self::NEXT ] ?? PHP_INT_MAX ) > time() ) {
                return;
            }

            $lock = Better_Messages()->functions->lock( 'locked_many_work:' . get_current_blog_id(), 0 );

            if ( false === $lock ) {
                return;
            }

            try {
                $this->turns( microtime( true ) + self::BUDGET );
            } finally {
                Better_Messages()->functions->unlock( $lock );
            }

            $this->plan();
        }

        private function turns( $until ) {
            do {
                $jobs = (array) self::rows( 'SELECT * FROM ' . self::table() . " WHERE blog_id=%d AND state IN ('waiting','sending') AND start_at<=%d ORDER BY updated_at,id LIMIT 200", get_current_blog_id(), time() );
                $went = 0;

                foreach ( $jobs as $job ) {
                    if ( microtime( true ) >= $until ) {
                        break;
                    }

                    $went += $this->turn( $job ) ? 1 : 0;
                }
            } while ( $went && microtime( true ) < $until );
        }

        private function turn( $job ) {
            global $wpdb;

            foreach ( array( 'id', 'item', 'send', 'seller', 'price', 'place' ) as $key ) {
                $job->$key = (int) $job->$key;
            }

            self::locked()->forget();
            $may = $this->may( $job->seller, $job->send );

            if ( is_wp_error( $may ) ) {
                return 503 !== ( $may->get_error_data()['status'] ?? 0 ) && $this->over( $job, 'stopped', $may->get_error_code() );
            }

            if ( 'waiting' === $job->state ) {
                $people = $this->people( $may['send'], $job->price, (array) json_decode( (string) $job->who, true ) + array( 'paid' => 0, 'wrote' => false, 'away' => 0 ), $may['rules']['people'] );

                $list   = array();

                if ( ! $people ) {
                    return false;
                }

                foreach ( $people['people'] as $member => $thread ) {
                    $list[] = array( $member, $thread );
                }

                return (bool) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET state='sending',people=%s,total=%d,missed=%s,updated_at=%d WHERE id=%d AND state='waiting'",
                    wp_json_encode( $list ), count( $list ), wp_json_encode( $people['missed'] ), time(), $job->id ) );
            }

            $list = json_decode( (string) $job->people, true );
            $some = array_slice( is_array( $list ) ? $list : array(), $job->place, self::BATCH );

            foreach ( $some as list( $member, $thread ) ) {
                $sent = $this->copy( $job, $may['send'], (int) $member, (int) $thread );

                if ( null === $sent ) {
                    return false;
                }

                $went = $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET place=place+1,sent=sent+%d,late=late+%d,updated_at=%d WHERE id=%d AND place=%d AND state='sending'",
                    $sent ? 1 : 0, $sent ? 0 : 1, time(), $job->id, $job->place ) );

                if ( ! $went ) {
                    return false;
                }

                ++$job->place;
            }

            return $job->place < count( (array) $list ) || $this->over( $job, 'sent', '' );
        }

        private function over( $job, $state, $why ) {
            global $wpdb;

            return (bool) $wpdb->query($wpdb->prepare( 'UPDATE ' . self::table() . " SET state=%s,why=%s,people='',updated_at=%d WHERE id=%d AND state IN ('waiting','sending')", $state, $why, time(), $job->id ) );
        }

        private function copy( $job, $send, $member, $thread ) {
            global $wpdb;

            $sends  = bm_get_table( 'locked_sends' );
            $intent = 'many:' . $job->id . ':' . $member;
            $before = self::rows( "SELECT * FROM $sends WHERE seller=%d AND intent=%s", $job->seller, $intent );
            $id     = $before ? (int) $before[0]->id : 0;

            if ( null === $before ) {
                return null;
            }

            if ( $id ) {
                $sent = (int) $before[0]->message_id;

                if ( ! $sent ) {
                    $sent = Better_Messages_Locked::message_of( $id, $thread, $job->seller );

                    if ( null === $sent ) {
                        return null;
                    }

                    if ( $sent ) {
                        $wpdb->update( $sends, array( 'message_id' => $sent ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
                        $this->no_email( $sent, $member, $thread );
                    }
                }

                if ( $sent ) {
                    return true;
                }
            }

            $out = $this->out( $send, $job->price, $member, $thread );

            if ( null === $out ) {
                return null;
            }

            if ( $out ) {
                $id && $wpdb->delete( $sends, array( 'id' => $id ), array( '%d' ) );

                return false;
            }

            if ( ! $id ) {
                $made = $wpdb->insert( $sends, array(
                    'item' => $send->item, 'blog_id' => get_current_blog_id(), 'seller' => $job->seller, 'thread_id' => $thread, 'many' => $job->id, 'teaser' => $send->teaser, 'price' => $job->price,
                    'prices' => $send->prices ? wp_json_encode( $send->prices ) : '', 'intent' => $intent, 'created_at' => time(),
                ), array( '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%d' ) );
                $id   = $made ? (int) $wpdb->insert_id : 0;

                if ( ! $id ) {
                    return null;
                }
            }

            $functions = Better_Messages()->functions;
            $teaser    = Better_Messages()->encryption->open_locked( $send->teaser, $send->seller );
            $message   = null === $teaser ? null : $functions->new_message( array(
                'sender_id'       => $job->seller,
                'thread_id'       => $thread,
                'content'         => $functions->filter_message_content( htmlspecialchars( $teaser, ENT_NOQUOTES, 'UTF-8' ) ),
                'is_pending'      => 0,
                'skip_moderation' => true,
                'points_member'   => false,
                'is_call'         => true,
                'send_push'       => false,
                'mobile_push'     => false,
                'bulk_hide'       => true,
                'meta_data'       => array( Better_Messages_Locked::META => $id ),
                'temp_id'         => Better_Messages_Locked::row_mark( Better_Messages_Locked::META, $id ),
                'return'          => 'message_id',
                'error_type'      => 'wp_error',
            ) );

            if ( ! $message || is_wp_error( $message ) ) {
                $wpdb->delete( $sends, array( 'id' => $id ), array( '%d' ) );

                return false;
            }

            $wpdb->update( $sends, array( 'message_id' => (int) $message ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );

            $this->no_email( (int) $message, $member, $thread );

            return true;
        }

        private function no_email( $message, $member, $thread ) {
            global $wpdb;

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'recipients' ) . ' SET last_email=(SELECT date_sent FROM ' . bm_get_table( 'messages' ) . ' WHERE id=%d) WHERE user_id=%d AND thread_id=%d AND unread_count<=1', $message, $member, $thread ) );
        }

        private function out( $send, $price, $member, $thread ) {
            foreach ( array( 'has', 'got', 'quiet' ) as $why ) {
                $found = $this->$why( $send, $price, array( $member ) );

                if ( $found || null === $found ) {
                    return null === $found ? null : true;
                }
            }

            $rows = self::rows( 'SELECT user_id,is_deleted FROM ' . bm_get_table( 'recipients' ) . ' WHERE thread_id=%d', $thread );

            if ( null === $rows ) {
                return null;
            }

            $in = array_column( $rows, 'is_deleted', 'user_id' );

            if ( 2 !== count( $in ) || '0' !== (string) ( $in[ $member ] ?? 1 ) || ! isset( $in[ $send->seller ] ) ) {
                return true;
            }

            $access = Better_Messages()->functions->check_access( $thread, $send->seller, 'reply' );

            return ! $access || Better_Messages_Rest_Api()->get_send_policy_errors( $thread, $send->seller, $access ) || ! self::locked()->wallet()->reaches( $send->seller, $member );
        }

        public function forget_item( $item ) {
            global $wpdb;

            $wpdb->delete( self::table(), array( 'item' => $item ), array( '%d' ) );
        }
    }

    function Better_Messages_Locked_Many() {
        return Better_Messages_Locked_Many::instance();
    }

endif;
