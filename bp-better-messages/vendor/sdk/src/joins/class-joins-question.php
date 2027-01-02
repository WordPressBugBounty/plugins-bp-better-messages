<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Question' ) ) {
    final class WordPlus_SDK_Joins_Question
    {
        const EVENT = 'wordplus_join_question';

        const KEPT = 'wordplus_join_asked';

        const NAME = '/^[a-z0-9_]{1,60}$/';

        const MORE = 'm';

        const KEEP = 'keep';

        const END = 'end';

        const NONE = 'none';

        const ON = 'on';

        const GONE = 'gone';

        const RULES = array( 'end', 'go_on' );

        const FAIR = 259200;

        const BEFORE = 86400;

        const LEAST = 7200;

        const AFTER = 600;

        const MAILS = 6;

        const AGAIN = array( 300, 1800, 7200, 21600 );

        const BUSY = 300;

        const SECONDS = 20;

        private $joins;

        private $at = 0;

        private $looked = array();

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        private function pay()
        {
            $pay = $this->joins->plans()->can() ? $this->joins->payments() : null;

            return $pay && method_exists( $pay, 'saved' ) ? $pay : null;
        }

        private function times()
        {
            $times = apply_filters( 'wordplus_join_question_times', array( 'answer' => self::FAIR, 'before' => self::BEFORE ) );
            $times = is_array( $times ) ? $times : array();

            return array(
                'answer' => max( HOUR_IN_SECONDS, (int) ( $times['answer'] ?? self::FAIR ) ),
                'before' => max( self::LEAST, (int) ( $times['before'] ?? self::BEFORE ) ),
            );
        }

        public static function key()
        {
            return is_multisite() ? self::KEPT . '_' . get_current_blog_id() : self::KEPT;
        }

        private function kept( $id )
        {
            $kept = get_user_meta( (int) $id, self::key(), true );
            $kept = is_array( $kept ) ? $kept : array();
            $out  = array( 'open' => ! empty( $kept['open'] ), 'asks' => ! empty( $kept['asks'] ) );

            foreach ( array( 'since', 'seen', 'told', 'again', 'mails', 'busy' ) as $name ) {
                $out[ $name ] = (int) ( $kept[ $name ] ?? 0 );
            }

            foreach ( array( 'plans', 'cards', 'more' ) as $name ) {
                $out[ $name ] = isset( $kept[ $name ] ) && is_array( $kept[ $name ] ) ? $kept[ $name ] : array();
            }

            return $out;
        }

        private function change( $id, callable $with )
        {
            $limits = $this->joins->limits();
            $lock   = $limits->lock( 'question:' . get_current_blog_id() . ':' . (int) $id );

            if ( false === $lock ) {
                return null;
            }

            try {
                wp_cache_delete( (int) $id, 'user_meta' );
                $kept = $with( $this->kept( $id ) );

                return is_array( $kept ) && ( update_user_meta( (int) $id, self::key(), $kept ) || $kept === get_user_meta( (int) $id, self::key(), true ) ) ? $kept : null;
            } finally {
                $limits->unlock( $lock );
            }
        }

        private static function one( array $kept, $plan )
        {
            return (array) ( $kept['plans'][ (int) $plan ] ?? array() ) + array( 'say' => '', 'done' => false, 'left' => false, 'held' => '', 'stuck' => false, 'tries' => 0, 'ended' => false, 'owe' => false );
        }

        private function put( $id, $plan, array $now, $was )
        {
            $kept = $this->change( $id, static function ( $kept ) use ( $plan, $now, $was ) {
                $one = self::one( $kept, $plan );

                if ( ! $kept['since'] || $was !== $one['say'] ) {
                    return null;
                }

                $kept['plans'][ (int) $plan ] = $now + $one;

                return $kept;
            } );

            return $kept ? self::one( $kept, $plan ) : null;
        }

        private function plan( $id, $in )
        {
            wp_clear_scheduled_hook( self::EVENT, array( (int) $id ) );

            return false !== wp_schedule_single_event( time() + max( 0, (int) $in ), self::EVENT, array( (int) $id ) );
        }

        public function arise( $id )
        {
            foreach ( $this->joins->plans()->sites( $id ) as $site ) {
                is_multisite() && switch_to_blog( $site );
                $this->pay() && $this->begin( (int) $id );
                is_multisite() && restore_current_blog();
            }
        }

        private function begin( $id )
        {
            $since  = time();
            $things = $this->things( $id, $since );
            $open   = null === $things || $things['plans'] || $things['cards'];
            $asks   = array() !== $this->more( $id, $since );

            $this->change( $id, static function () use ( $since, $open, $asks ) {
                return array( 'since' => $since, 'open' => (bool) $open, 'asks' => $asks );
            } );

            $open && $this->plan( $id, 0 );
        }

        public function heard( $id, $plan )
        {
            $kept = $this->kept( $id );

            if ( ! $kept['since'] || $this->at === (int) $id || '' !== self::one( $kept, $plan )['say'] ) {
                return;
            }

            $pay = $this->pay();
            $sub = $pay ? $pay->store()->get( 'subscriptions', (int) $plan ) : null;

            if ( $sub && (int) $sub['user_id'] === (int) $id && $this->from_before( $pay, $sub, $kept['since'] ) ) {
                $this->reopen( (int) $id );
            }
        }

        public function agreed( $id )
        {
            $kept = $this->kept( $id );

            if ( $kept['since'] ) {
                $things = $this->things( (int) $id, $kept['since'] );

                if ( null === $things || array_diff_key( $things['cards'], $kept['cards'] ) ) {
                    $this->reopen( (int) $id );
                }
            }
        }

        private function reopen( $id )
        {
            $this->change( $id, static function ( $kept ) {
                return $kept['since'] ? array( 'open' => true ) + $kept : null;
            } );
            $this->plan( $id, 0 );
        }

        private function from_before( $pay, array $sub, $since )
        {
            if ( (int) $sub['created_at'] <= $since ) {
                return true;
            }

            $first = $pay->store()->rows( 'orders', array( 'subscription_id' => (int) $sub['id'] ), 'id ASC', 1 );

            return $first && (int) $first[0]['created_at'] <= $since;
        }

        private function charges_again( $pay, array $sub )
        {
            return $this->joins->plans()->runs( $sub ) && 'incomplete' !== $sub['status'] && ! $sub['cancel_at_period_end']
                && ! ( method_exists( $pay, 'installments' ) && $pay->installments()->full( $sub ) );
        }

        private function things( $id, $since )
        {
            $pay   = $this->pay();
            $plans = $pay ? $this->joins->plans()->running( $pay, $id ) : null;
            $cards = $pay ? $this->joins->cards()->agreed( $id ) : null;

            if ( ! is_array( $plans ) || ! is_array( $cards ) ) {
                return null;
            }

            return array(
                'plans' => array_filter( $plans, function ( $sub ) use ( $pay, $since ) {
                    return $this->charges_again( $pay, $sub ) && $this->from_before( $pay, $sub, $since );
                } ),
                'cards' => array_filter( $cards, static function ( $row ) use ( $since ) {
                    return (int) $row['agreed_at'] <= $since;
                } ),
            );
        }

        private function more( $id, $since )
        {
            $given = apply_filters( 'wordplus_join_question_items', array(), (int) $id, (int) $since );
            $out   = array();

            foreach ( is_array( $given ) ? $given : array() as $name => $item ) {
                if ( ! is_array( $item ) || ! preg_match( self::NAME, (string) $name ) || '' === trim( (string) ( $item['title'] ?? '' ) ) ) {
                    continue;
                }

                $text                  = static fn( $key, $else ) => isset( $item[ $key ] ) && is_string( $item[ $key ] ) && '' !== trim( $item[ $key ] ) ? trim( $item[ $key ] ) : $else;
                $out[ (string) $name ] = array(
                    'title'    => trim( (string) $item['title'] ),
                    'about'    => $text( 'about', '' ),
                    'mine'     => $text( 'mine', __( 'Keep', 'wordplus-sdk' ) ),
                    'not_mine' => $text( 'not_mine', __( 'Not mine', 'wordplus-sdk' ) ),
                    'kept'     => $text( 'kept', __( 'You keep it.', 'wordplus-sdk' ) ),
                    'gone'     => $text( 'gone', __( 'It isn’t in your account anymore.', 'wordplus-sdk' ) ),
                );
            }

            return array_slice( $out, 0, 20, true );
        }

        public function waits( $id, $plugin, $name )
        {
            $kept = $this->kept( $id );
            $pay  = $kept['since'] ? $this->pay() : null;

            if ( ! $pay ) {
                return false;
            }

            $agreement = $pay->saved()->active( array( 'user_id' => (int) $id, 'plugin' => (string) $plugin, 'name' => (string) $name, 'mode' => $pay->mode() ) );

            return $agreement ? (int) $agreement['agreed_at'] <= $kept['since'] && self::KEEP !== ( $kept['cards'][ (int) $agreement['id'] ] ?? '' ) : $kept['open'];
        }

        public function refusal()
        {
            return new WP_Error( 'join_question', __( 'This waits until the member says whether it is theirs.', 'wordplus-sdk' ), array( 'status' => 503, 'url' => $this->url() ) );
        }

        public function shows_prices( $id )
        {
            $session = WP_Session_Tokens::get_instance( (int) $id )->get( (string) wp_get_session_token() );

            return (bool) apply_filters( 'wordplus_join_question_prices', ! is_array( $session ) || empty( $session['wordplus_app_opened'] ), (int) $id );
        }

        public function url( $to = '' )
        {
            return $this->joins->pages()->question_url( $to );
        }

        public function open( $id, $to = '' )
        {
            $kept   = $this->kept( $id );
            $things = $kept['since'] && $kept['open'] ? $this->things( (int) $id, $kept['since'] ) : null;

            if ( ! $things ) {
                return null;
            }

            $plans = array_values( array_filter( array_keys( $things['plans'] ), static function ( $plan ) use ( $kept ) {
                return '' === self::one( $kept, $plan )['say'];
            } ) );
            $cards = array_values( array_column( array_diff_key( $things['cards'], $kept['cards'] ), 'uuid' ) );

            return $plans || $cards ? array( 'plans' => $plans, 'agreements' => $cards, 'url' => $this->url( $to ) ) : null;
        }

        public function comes( $id )
        {
            $kept = $this->kept( $id );

            return ( $kept['open'] || $kept['asks'] ) && ! $kept['seen'];
        }

        public function seen( $id )
        {
            return null !== $this->change( $id, static function ( $kept ) {
                return $kept['since'] ? array( 'seen' => time() ) + $kept : null;
            } );
        }

        public function shown( $id )
        {
            $kept   = $this->kept( $id );
            $pay    = $kept['since'] ? $this->pay() : null;
            $things = $pay ? $this->things( (int) $id, $kept['since'] ) : null;

            if ( null === $things ) {
                return $kept['since'] ? null : array();
            }

            $out = array();

            foreach ( array_keys( $things['plans'] + array_diff_key( $kept['plans'], $things['plans'] ) ) as $plan ) {
                $sub = $things['plans'][ $plan ] ?? $pay->store()->get( 'subscriptions', (int) $plan );
                $one = self::one( $kept, $plan );

                if ( ! $sub || (int) $sub['user_id'] !== (int) $id || self::GONE === $one['say'] || ( '' === $one['say'] && ! isset( $things['plans'][ $plan ] ) ) ) {
                    continue;
                }

                $goes  = $this->charges_again( $pay, $sub );
                $out[] = array(
                    'key'   => 'p' . (int) $plan,
                    'say'   => $one['say'],
                    'name'  => $this->joins->plans()->name( $pay, $sub ),
                    'costs' => $this->costs( $pay, $sub ),
                    'next'  => $goes ? $this->next( $sub, 0 ) : 0,
                    'first' => 'trialing' === $sub['status'],
                    'ends'  => $this->joins->plans()->runs( $sub ) ? $this->next( $sub, 0 ) : 0,
                    'keep'  => '' === $one['say'] || ( self::NONE === $one['say'] && true === $this->can( $pay, $sub, 'undo_cancel' ) ),
                    'end'   => '' === $one['say'] || ( self::ON === $one['say'] && $goes ),
                );
            }

            foreach ( array_keys( $things['cards'] + $kept['cards'] ) as $card ) {
                $row = $things['cards'][ $card ] ?? $pay->store()->get( 'agreements', (int) $card );
                $say = (string) ( $kept['cards'][ $card ] ?? '' );

                if ( ! $row || (int) $row['user_id'] !== (int) $id ) {
                    continue;
                }

                /* translators: 1: an amount of money, 2: an amount of money */
                $costs = sprintf( __( '%1$s each time, at most %2$s in a month', 'wordplus-sdk' ), $pay->format( $row['amount'], $row['currency'] ), $pay->format( $row['month_limit'], $row['currency'] ) );
                $out[] = array( 'key' => 'c' . (int) $card, 'say' => $say, 'name' => $pay->agree()->title( $row ), 'costs' => $costs, 'next' => 0, 'first' => false, 'ends' => 0, 'keep' => '' === $say, 'end' => '' === $say );
            }

            foreach ( $this->more( $id, $kept['since'] ) as $name => $words ) {
                $say   = (string) ( $kept['more'][ $name ] ?? '' );
                $out[] = array( 'key' => self::MORE . $name, 'say' => $say, 'name' => $words['title'], 'costs' => '', 'next' => 0, 'first' => false, 'ends' => 0, 'keep' => '' === $say, 'end' => '' === $say, 'more' => $words );
            }

            return $out;
        }

        public static function is_more( array $item )
        {
            return self::MORE === $item['key'][0];
        }

        public function words( array $item )
        {
            if ( self::is_more( $item ) ) {
                return self::KEEP === $item['say'] ? $item['more']['kept'] : ( self::END === $item['say'] ? $item['more']['gone'] : '' );
            }

            $day = $item['ends'] > 0 ? (string) wp_date( get_option( 'date_format', 'F j, Y' ), $item['ends'] ) : '';

            switch ( $item['say'] ) {
                case self::KEEP:
                    return __( 'You keep it.', 'wordplus-sdk' );
                case self::END:
                    /* translators: %s: a date */
                    return '' !== $day ? sprintf( __( 'It ends on %s.', 'wordplus-sdk' ), $day ) : __( 'It has ended.', 'wordplus-sdk' );
                case self::NONE:
                    if ( '' === $day ) {
                        return __( 'Nobody answered in time, so it has ended. You can subscribe again.', 'wordplus-sdk' );
                    }

                    return $item['keep']
                        /* translators: %s: a date */
                        ? sprintf( __( 'Nobody answered in time, so it ends on %s. Press Keep if it is yours.', 'wordplus-sdk' ), $day )
                        /* translators: %s: a date */
                        : sprintf( __( 'Nobody answered in time, so it ends on %s. You can subscribe again after that.', 'wordplus-sdk' ), $day );
                case self::ON:
                    return __( 'Nobody answered in time, so it goes on.', 'wordplus-sdk' );
            }

            return '';
        }

        public function unless( array $open )
        {
            $plans = array_filter( $open, static fn( $item ) => 'p' === $item['key'][0] );
            $cards = array_filter( $open, static fn( $item ) => 'c' === $item['key'][0] );
            $more  = array_filter( $open, static fn( $item ) => self::is_more( $item ) );
            $out   = array();

            if ( $plans ) {
                $out[] = 'go_on' === $this->rule()
                    ? _n( 'Without an answer the plan goes on and is charged again.', 'Without an answer each plan goes on and is charged again.', count( $plans ), 'wordplus-sdk' )
                    : _n( 'Without an answer the plan ends before its next payment. You can subscribe again after that.', 'Without an answer each plan ends before its next payment. You can subscribe again after that.', count( $plans ), 'wordplus-sdk' );
            }

            if ( $cards ) {
                $out[] = __( 'Nothing is taken from the saved card until you answer.', 'wordplus-sdk' );
            }

            if ( $more && ( $plans || $cards ) ) {
                $out[] = __( 'Everything else stays in your account until you answer.', 'wordplus-sdk' );
            } elseif ( $more ) {
                $out[] = __( 'Without an answer it stays in your account.', 'wordplus-sdk' );
            }

            return $out;
        }

        private function costs( $pay, array $sub )
        {
            $price = $pay->prices()->get( (int) $sub['price_id'] );
            $pay->reminders();

            return $price ? (string) WordPlus_SDK_Payments_Words::subscription_price( $pay, $sub, $price ) : '';
        }

        private function can( $pay, array $sub, $what )
        {
            return method_exists( $pay, 'subscription_can' ) ? ( $pay->subscription_can( $sub )[ $what ] ?? false ) : false;
        }

        public function answer( $id, $say, $which )
        {
            $id    = (int) $id;
            $items = $this->shown( $id );
            $said  = true;
            $more  = array();

            if ( null === $items || ! in_array( $say, array( self::KEEP, self::END ), true ) ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            foreach ( $items as $item ) {
                if ( 'all' === $which ? '' !== $item['say'] : $which !== $item['key'] ) {
                    continue;
                }

                if ( self::is_more( $item ) ) {
                    $done = $this->answer_more( $id, $say, $item );
                } else {
                    $number = (int) substr( $item['key'], 1 );
                    $done   = 'c' === $item['key'][0] ? $this->answer_card( $id, $say, $number ) : $this->answer_plan( $id, $say, $number, $item );
                }

                $said   = true === $said ? $done : $said;
                $more[] = $item['key'];
            }

            if ( ! $more ) {
                return true;
            }

            $kept = $this->close( $id );

            if ( $kept && ! $kept['open'] ) {
                wp_clear_scheduled_hook( self::EVENT, array( $id ) );

                do_action( 'wordplus_join_answered', $id );
            } else {
                $this->plan( $id, is_wp_error( $said ) ? self::AGAIN[0] : 0 );
            }

            return $said;
        }

        private function answer_card( $id, $say, $card )
        {
            $row = $this->joins->cards()->agreed( $id );
            $row = is_array( $row ) ? $row[ $card ] ?? null : null;

            if ( ! $row ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            if ( self::END === $say ) {
                try {
                    $this->pay()->saved()->end( $row, 'member' );
                } catch ( \Throwable $e ) {
                    unset( $e );
                }

                $left = $this->joins->cards()->agreed( $id );

                if ( ! is_array( $left ) || isset( $left[ $card ] ) ) {
                    return WordPlus_SDK_Joins_Limits::busy();
                }
            }

            $kept = $this->change( $id, static function ( $kept ) use ( $card, $say ) {
                $kept['cards'][ $card ] = $say;

                return $kept;
            } );

            $kept && self::KEEP === $say && $this->pay()->runner()->run_by( time() );

            return $kept ? true : WordPlus_SDK_Joins_Limits::busy();
        }

        private function answer_more( $id, $say, array $item )
        {
            $name = substr( $item['key'], 1 );

            if ( ! $item[ $say ] ) {
                return true;
            }

            if ( self::END === $say ) {
                try {
                    $done = apply_filters( 'wordplus_join_question_answer', null, $name, $id );
                } catch ( \Throwable $e ) {
                    $done = null;
                }

                if ( true !== $done ) {
                    return is_wp_error( $done ) ? $done : WordPlus_SDK_Joins_Limits::busy();
                }
            }

            $kept = $this->change( $id, static function ( $kept ) use ( $name, $say ) {
                $kept['more'][ $name ] = $say;

                return $kept;
            } );

            return $kept ? true : WordPlus_SDK_Joins_Limits::busy();
        }

        private function answer_plan( $id, $say, $plan, array $item )
        {
            if ( ! $item[ $say ] ) {
                return self::KEEP === $say && in_array( $item['say'], array( self::END, self::NONE ), true ) ? $this->cannot_keep() : true;
            }

            if ( ! $this->put( $id, $plan, array( 'say' => $say, 'done' => false, 'left' => false, 'tries' => 0 ), $item['say'] ) ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            $this->at = $id;

            try {
                $done = $this->bring( $id, $plan );
            } finally {
                $this->at = 0;
            }

            if ( ! is_wp_error( $done ) ) {
                return true;
            }

            if ( self::KEEP === $say && self::NONE === $item['say'] ) {
                $this->put( $id, $plan, array( 'say' => self::NONE, 'done' => true ), self::KEEP );

                return $this->cannot_keep();
            }

            return new WP_Error( 'join_later', __( 'The payment company didn’t answer. We ask it again by ourselves, so you don’t have to do anything.', 'wordplus-sdk' ), array( 'status' => 503 ) );
        }

        private function cannot_keep()
        {
            return new WP_Error( 'join_ends', __( 'This plan can’t go on anymore. Subscribe again once it has ended.', 'wordplus-sdk' ), array( 'status' => 409 ) );
        }

        private function bring( $id, $plan )
        {
            $pay = $this->pay();

            for ( $turn = 0; $pay && $turn < 3; $turn++ ) {
                $one = self::one( $this->kept( $id ), $plan );
                $sub = $pay->store()->get( 'subscriptions', $plan );

                if ( ! $sub && ! $pay->store()->gone( 'subscriptions', $plan ) ) {
                    return WordPlus_SDK_Joins_Limits::busy();
                }

                $ends = in_array( $one['say'], array( self::END, self::NONE ), true );
                $said = ! $sub || ! $this->joins->plans()->runs( $sub ) ? true : ( $ends ? $this->end( $pay, $sub ) : $this->go_on( $pay, $sub, $one ) );

                if ( is_wp_error( $said ) ) {
                    return $said;
                }

                if ( $this->put( $id, $plan, array( 'done' => true, 'left' => false, 'tries' => 0, 'ended' => $ends ), $one['say'] ) ) {
                    return true;
                }

                wp_cache_delete( $id, 'user_meta' );
            }

            return WordPlus_SDK_Joins_Limits::busy();
        }

        private function end( $pay, array $sub )
        {
            return $sub['cancel_at_period_end'] ? true : $this->joins->plans()->end( $pay, $sub['id'] );
        }

        private function go_on( $pay, array $sub, array $one )
        {
            try {
                if ( $sub['cancel_at_period_end'] && $one['ended'] ) {
                    $sub = $pay->undo_cancel( $sub['id'] );
                }

                if ( is_array( $sub ) && 'paused' === $sub['status'] && 'paused' === $one['held'] ) {
                    $sub = $pay->resume( $sub['id'] );
                }
            } catch ( \Throwable $e ) {
                $sub = WordPlus_SDK_Joins_Limits::busy();
            }

            return is_wp_error( $sub ) ? $sub : true;
        }

        public function run( $id )
        {
            $id   = (int) $id;
            $kept = $this->change( $id, static function ( $kept ) {
                return $kept['since'] && $kept['open'] && $kept['busy'] <= time() ? array( 'busy' => time() + self::BUSY ) + $kept : null;
            } );

            if ( null === $kept ) {
                $now = $this->kept( $id );

                if ( false !== $this->there( $id ) && ( ! $now['since'] || $now['open'] ) && ! wp_next_scheduled( self::EVENT, array( $id ) ) ) {
                    $this->plan( $id, self::BUSY );
                }

                return;
            }

            $this->plan( $id, self::BUSY + 60 );
            $this->at = $id;

            try {
                $next = $this->look( $id );
            } finally {
                $this->at = 0;
            }

            $kept = $this->close( $id, true );
            $new  = $kept && $kept['open'] ? $this->things( $id, $kept['since'] ) : null;

            if ( $new && array_diff( array_keys( $new['plans'] ), $this->looked, array_keys( $kept['plans'] ) ) ) {
                $this->plan( $id, 0 );
            } elseif ( $next > 0 && ( ! $kept || $kept['open'] ) ) {
                $this->plan( $id, $next - time() );
            } else {
                wp_clear_scheduled_hook( self::EVENT, array( $id ) );
            }
        }

        private function there( $id )
        {
            global $wpdb;

            $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT user_id AS id FROM %i WHERE user_id = %d AND meta_key = %s LIMIT 1", $wpdb->usermeta, $id, self::key() ) ) );

            return is_wp_error( $rows ) ? null : array() !== $rows;
        }

        private function close( $id, $free = false )
        {
            $since  = $this->kept( $id )['since'];
            $things = $this->things( $id, $since );
            $more   = $since ? $this->more( $id, $since ) : array();

            return $this->change( $id, static function ( $kept ) use ( $things, $more, $free ) {
                $open = null === $things || array_diff_key( $things['cards'], $kept['cards'] );

                foreach ( null === $things ? array() : array_keys( $things['plans'] + $kept['plans'] ) as $plan ) {
                    $one  = self::one( $kept, $plan );
                    $open = $open || $one['owe'] || ( '' === $one['say'] ? isset( $things['plans'][ $plan ] ) : ! $one['done'] );
                    $open = $open || ( ! $kept['told'] && $kept['mails'] < self::MAILS && in_array( $one['say'], array( self::NONE, self::ON ), true ) );
                }

                return array( 'open' => (bool) $open, 'asks' => array() !== array_diff_key( $more, $kept['more'] ), 'busy' => $free ? 0 : $kept['busy'] ) + $kept;
            } );
        }

        private function look( $id )
        {
            $kept   = $this->kept( $id );
            $pay    = $this->pay();
            $things = $pay ? $this->things( $id, $kept['since'] ) : null;

            if ( null === $things ) {
                return time() + ( $pay ? self::AGAIN[0] : self::AGAIN[3] );
            }

            $until        = time() + self::SECONDS;
            $at           = array();
            $this->looked = array_keys( $things['plans'] + $kept['plans'] );

            foreach ( $this->looked as $plan ) {
                if ( time() >= $until ) {
                    $at[] = time();

                    break;
                }

                $at[] = $this->look_at( $pay, $id, $plan, $kept['since'], isset( $things['plans'][ $plan ] ) );
            }

            $at[] = $this->tell_staff( $pay, $id );
            $at[] = $this->mail( $id );
            $at   = array_filter( $at );

            return $at ? max( time(), min( $at ) ) : 0;
        }

        private function look_at( $pay, $id, $plan, $since, $there )
        {
            $one = self::one( $this->kept( $id ), $plan );

            if ( '' === $one['say'] ) {
                $sub = $pay->store()->get( 'subscriptions', $plan );

                if ( ! $there || ! $sub ) {
                    $this->put( $id, $plan, array( 'say' => self::GONE, 'done' => true ), '' );

                    return 0;
                }

                $wait = $this->due( $pay, $id, $sub, $one, $since );

                if ( null !== $wait ) {
                    return $wait;
                }

                $one = $this->nobody( $id, $plan, $one );

                if ( ! $one ) {
                    return time() + self::AGAIN[0];
                }
            }

            if ( $one['done'] ) {
                return 0;
            }

            $said = $this->bring( $id, $plan );

            if ( ! is_wp_error( $said ) ) {
                return 0;
            }

            $gone = ! empty( ( (array) $said->get_error_data() )['gone'] );

            if ( ! $gone && $one['tries'] < count( self::AGAIN ) ) {
                $this->put( $id, $plan, array( 'tries' => $one['tries'] + 1 ), $one['say'] );

                return time() + self::AGAIN[ $one['tries'] ];
            }

            $sub = $pay->store()->get( 'subscriptions', $plan );

            if ( $sub && in_array( $one['say'], array( self::END, self::NONE ), true ) && ! $this->joins->plans()->tell( $pay, $id, array( $plan => array( 'plan' => $sub, 'why' => $said ) ), true ) && $one['tries'] < count( self::AGAIN ) + self::MAILS ) {
                $this->put( $id, $plan, array( 'tries' => $one['tries'] + 1 ), $one['say'] );

                return time() + self::AGAIN[3];
            }

            $this->put( $id, $plan, array( 'done' => true, 'left' => true, 'owe' => false ), $one['say'] );

            return 0;
        }

        private function next( array $sub, $now )
        {
            return in_array( $sub['status'], array( 'past_due', 'unpaid' ), true ) ? (int) $now : ( 'trialing' === $sub['status'] && (int) $sub['trial_end'] > 0 ? (int) $sub['trial_end'] : (int) $sub['period_end'] );
        }

        public function until( array $sub, $since, $held = '' )
        {
            $times = $this->times();

            if ( 'paused' === $held ) {
                return $since + $times['answer'];
            }

            if ( 'paused' === $sub['status'] ) {
                return 0;
            }

            $next = $this->next( $sub, $since );

            return $next > 0 ? $next - max( self::LEAST, min( $times['before'], intdiv( max( 0, $next - $since ), 2 ) ) ) : 0;
        }

        private function due( $pay, $id, array $sub, array $one, $since )
        {
            $times = $this->times();
            $fair  = $since + $times['answer'];
            $until = $this->until( $sub, $since, $one['held'] );
            $next  = $this->next( $sub, $since );
            $runs  = in_array( $sub['status'], array( 'trialing', 'active' ), true );

            if ( 0 === $until || $until > time() ) {
                return $until;
            }

            if ( ( ! $runs || $next <= time() ) && $pay->store()->count( 'orders', array( 'subscription_id' => (int) $sub['id'], 'status' => 'processing' ) ) > 0 ) {
                return time() + DAY_IN_SECONDS;
            }

            if ( time() >= $fair || 'paused' === $one['held'] ) {
                return null;
            }

            if ( time() < $since + self::AFTER && ( ! $runs || $next > $since + self::AFTER + HOUR_IN_SECONDS ) ) {
                return $since + self::AFTER;
            }

            if ( ! $runs ) {
                return null;
            }

            if ( ! $one['stuck'] && method_exists( $pay, 'move_payment' ) ) {
                $said = $pay->move_payment( $sub['id'], $fair + $times['before'], 'join-question:' . (int) $sub['id'] . ':' . $since, array( 'by' => 0 ) );

                if ( 'moved' === $said['state'] ) {
                    $this->put( $id, $sub['id'], array( 'held' => 'moved', 'tries' => 0 ), '' );

                    return $fair;
                }

                if ( 'unclear' === $said['state'] && $one['tries'] < count( self::AGAIN ) && $next - time() > HOUR_IN_SECONDS + 2 * self::AGAIN[0] ) {
                    $this->put( $id, $sub['id'], array( 'tries' => $one['tries'] + 1 ), '' );

                    return time() + self::AGAIN[0];
                }

                $this->put( $id, $sub['id'], array( 'stuck' => true, 'tries' => 0 ), '' );
            }

            if ( true === $this->can( $pay, $sub, 'pause' ) ) {
                try {
                    $done = $pay->pause( $sub['id'] );
                } catch ( \Throwable $e ) {
                    $done = null;
                }

                if ( is_array( $done ) && 'paused' === $done['status'] ) {
                    $this->put( $id, $sub['id'], array( 'held' => 'paused' ), '' );

                    return $fair;
                }
            }

            return null;
        }

        private function rule()
        {
            $settings = $this->joins->settings( true );

            return is_wp_error( $settings ) ? null : $settings['unanswered'];
        }

        private function nobody( $id, $plan, array $one )
        {
            $rule = $this->rule();

            if ( null === $rule ) {
                return null;
            }

            $ends = 'end' === $rule;

            return $this->put( $id, $plan, array( 'say' => $ends ? self::NONE : self::ON, 'done' => ! $ends && 'paused' !== $one['held'], 'tries' => 0, 'owe' => true ), '' );
        }

        private function mail( $id )
        {
            $kept  = $this->kept( $id );
            $items = $this->shown( $id );
            $user  = get_user_by( 'id', $id );

            if ( null === $items ) {
                return time() + self::AGAIN[0];
            }

            $open = array_values( array_filter( $items, static function ( $item ) use ( $kept ) {
                return self::is_more( $item ) ? false : '' === $item['say'] || ( ! $kept['told'] && in_array( $item['say'], array( self::NONE, self::ON ), true ) );
            } ) );

            if ( ! $user || ! $open || ! is_email( $user->user_email ) || $kept['mails'] >= self::MAILS ) {
                return 0;
            }

            if ( ! $kept['told'] ) {
                $waits = in_array( '', array_column( $open, 'say' ), true ) && time() < $kept['since'] + self::AFTER;

                return $waits ? $kept['since'] + self::AFTER : $this->send( $id, $user, 'told', $open );
            }

            $until = array();

            foreach ( $kept['again'] ? array() : $open as $item ) {
                $sub     = 'p' === $item['key'][0] ? $this->pay()->store()->get( 'subscriptions', (int) substr( $item['key'], 1 ) ) : null;
                $until[] = $sub ? $this->until( $sub, $kept['since'], self::one( $kept, $sub['id'] )['held'] ) : 0;
            }

            $until = array_filter( $until );

            if ( ! $until ) {
                return 0;
            }

            $at = max( $kept['told'] + DAY_IN_SECONDS, min( $until ) - 2 * DAY_IN_SECONDS );

            return $at >= min( $until ) ? 0 : ( time() < $at ? $at : $this->send( $id, $user, 'again', $open ) );
        }

        private function send( $id, $user, $which, array $items )
        {
            $kept = $this->change( $id, static function ( $kept ) use ( $which ) {
                return $kept[ $which ] ? null : array( $which => time() ) + $kept;
            } );

            if ( ! $kept ) {
                return time() + self::AGAIN[0];
            }

            if ( $this->joins->emails()->ask( $user, $items ) ) {
                return 'told' === $which ? $this->mail( $id ) : 0;
            }

            $kept = $this->change( $id, static function ( $kept ) use ( $which ) {
                return array( $which => 0, 'mails' => $kept['mails'] + 1 ) + $kept;
            } );

            return time() + self::AFTER * max( 1, $kept ? $kept['mails'] : 1 );
        }

        private function tell_staff( $pay, $id )
        {
            $kept = $this->kept( $id );
            $rows = array();

            foreach ( array_keys( $kept['plans'] ) as $plan ) {
                $one = self::one( $kept, $plan );
                $sub = $one['owe'] && $one['done'] ? $pay->store()->get( 'subscriptions', (int) $plan ) : null;

                if ( $sub ) {
                    $first         = $pay->store()->rows( 'orders', array( 'subscription_id' => (int) $plan ), 'id ASC', 1 );
                    $rows[ $plan ] = array(
                        'name'  => $this->joins->plans()->name( $pay, $sub ),
                        'order' => $first ? (int) $first[0]['id'] : 0,
                        'goes'  => self::NONE !== $one['say'] && self::END !== $one['say'],
                        'ends'  => $this->joins->plans()->runs( $sub ) ? $this->next( $sub, 0 ) : 0,
                    );
                }
            }

            if ( ! $rows ) {
                return 0;
            }

            $sent = $this->joins->emails()->tell_unanswered( $id, array_values( $rows ) );
            $now  = $this->change( $id, static function ( $kept ) use ( $rows, $sent ) {
                foreach ( array_keys( $rows ) as $plan ) {
                    $one                    = self::one( $kept, $plan );
                    $one['tries']           = $sent ? 0 : $one['tries'] + 1;
                    $one['owe']             = ! $sent && $one['tries'] < self::MAILS;
                    $kept['plans'][ $plan ] = $one;
                }

                return $kept;
            } );

            return $sent && $now ? 0 : time() + self::AGAIN[0];
        }

        public function forget( $id )
        {
            wp_clear_scheduled_hook( self::EVENT, array( (int) $id ) );
            delete_user_meta( (int) $id, self::key() );
        }

        public function asked( $id )
        {
            return $this->kept( $id )['since'];
        }
    }
}
