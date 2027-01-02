<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Plans' ) ) {
    final class WordPlus_SDK_Joins_Plans
    {
        const EVENT = 'wordplus_join_end_plans';

        const KEPT = 'wordplus_join_plans';

        const ASKED = 'asked';

        const ENDS = 'ends';

        const LEFT = 'left';

        const THEIRS = 'theirs';

        const AGAIN = array( 300, 1800, 7200, 21600 );

        const MAILS = 5;

        const BUSY = 300;

        const SECONDS = 20;

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function can()
        {
            return null !== $this->pay();
        }

        private function pay()
        {
            $pay = $this->joins->payments();

            return $pay && method_exists( $pay, 'cancel' ) && method_exists( $pay->store(), 'sure_rows' ) ? $pay : null;
        }

        private function key()
        {
            return is_multisite() ? self::KEPT . '_' . get_current_blog_id() : self::KEPT;
        }

        private function kept( $id )
        {
            $kept = get_user_meta( (int) $id, $this->key(), true );
            $kept = is_array( $kept ) ? $kept : array();

            return array(
                'since' => (int) ( $kept['since'] ?? 0 ),
                'tries' => (int) ( $kept['tries'] ?? 0 ),
                'busy'  => (int) ( $kept['busy'] ?? 0 ),
                'plans' => isset( $kept['plans'] ) && is_array( $kept['plans'] ) ? $kept['plans'] : array(),
            );
        }

        private function keep( $id, array $kept )
        {
            return update_user_meta( (int) $id, $this->key(), $kept ) || $kept === get_user_meta( (int) $id, $this->key(), true );
        }

        public function forget( $id )
        {
            wp_clear_scheduled_hook( self::EVENT, array( (int) $id ) );
            delete_user_meta( (int) $id, $this->key() );
        }

        public function paid_here( $id )
        {
            if ( is_multisite() && '' === get_user_meta( (int) $id, $this->key(), true ) ) {
                $this->keep( $id, $this->kept( $id ) );
            }
        }

        public function later( $id )
        {
            $id = (int) $id;

            if ( ! is_multisite() ) {
                return $this->begin( $id );
            }

            $done = false;

            foreach ( $this->sites( $id ) as $site ) {
                switch_to_blog( $site );
                $done = $this->begin( $id ) || $done;
                restore_current_blog();
            }

            return $done;
        }

        public function sites( $id )
        {
            $sites = array( (int) get_current_blog_id() );

            foreach ( is_multisite() ? array_keys( (array) get_user_meta( (int) $id ) ) : array() as $key ) {
                if ( preg_match( '/^' . self::KEPT . '_(\d+)$/', (string) $key, $found ) && get_site( (int) $found[1] ) ) {
                    $sites[] = (int) $found[1];
                }
            }

            return array_values( array_unique( $sites ) );
        }

        private function begin( $id )
        {
            $kept = $this->kept( $id );

            if ( ! $this->can() || ( ! $kept['since'] && ! $this->keep( $id, array( 'since' => time() ) + $kept ) ) ) {
                return false;
            }

            if ( $this->plan( $id, 0 ) ) {
                return true;
            }

            $kept['since'] || $this->keep( $id, $kept );

            return false;
        }

        private function plan( $id, $in )
        {
            wp_clear_scheduled_hook( self::EVENT, array( (int) $id ) );

            return false !== wp_schedule_single_event( time() + (int) $in, self::EVENT, array( (int) $id ) );
        }

        public function heard( $id, $plan )
        {
            if ( (int) $plan > 0 && ! isset( $this->kept( $id )['plans'][ (int) $plan ] ) && $this->joins->disowned( $id ) ) {
                $this->later( $id );
            }
        }

        public function ends( $user )
        {
            $kept = $this->kept( WordPlus_SDK_Joins::id( $user ) );

            return $kept['since'] > 0 && ! in_array( self::LEFT, $kept['plans'], true );
        }

        public function run( $id )
        {
            $id     = (int) $id;
            $closed = $this->closed( $id );

            if ( false === $closed ) {
                return;
            }

            $kept = $closed ? $this->claim( $id ) : null;

            if ( null === $kept ) {
                wp_next_scheduled( self::EVENT, array( $id ) ) || $this->plan( $id, self::BUSY );

                return;
            }

            $this->plan( $id, self::BUSY + 60 );

            $open = ! $this->joins->cards()->end( $id );
            $pay  = $this->pay();
            $rows = $pay ? $this->running( $pay, $id ) : null;

            if ( ! is_array( $rows ) ) {
                --$kept['tries'];
                $this->done( $id, $kept, self::AGAIN[ $pay ? 0 : count( self::AGAIN ) - 1 ] );

                return;
            }

            $until = time() + self::SECONDS;
            $last  = $kept['tries'] > count( self::AGAIN );
            $ended = 0;
            $wait  = 0;
            $late  = array();

            foreach ( array_diff_key( $rows, $kept['plans'] ) + $rows as $plan => $sub ) {
                $word = $kept['plans'][ $plan ] ?? '';

                if ( ! in_array( $word, array( '', self::ASKED ), true ) ) {
                    continue;
                }

                if ( $sub['cancel_at_period_end'] ) {
                    $kept['plans'][ $plan ] = self::ASKED === $word ? self::ENDS : self::THEIRS;

                    continue;
                }

                $said = null;

                if ( time() >= $until ) {
                    ++$wait;
                } elseif ( '' === (string) $sub['provider_ref'] || 0 === strpos( (string) $sub['provider_ref'], 'pending:' ) ) {
                    $said = null;
                } elseif ( '' === $word || $kept['tries'] <= count( self::AGAIN ) + 1 ) {
                    $kept['plans'][ $plan ] = self::ASKED;
                    $this->keep( $id, $kept );
                    $said = $this->end( $pay, $plan );

                    if ( true === $said ) {
                        $kept['plans'][ $plan ] = self::ENDS;
                        $this->keep( $id, $kept );
                        ++$ended;

                        continue;
                    }
                }

                $late[ $plan ] = array( 'plan' => $sub, 'why' => $said );
            }

            if ( $wait && $ended ) {
                $kept['tries'] = 0;
                $this->done( $id, $kept, 0 );

                return;
            }

            foreach ( $kept['plans'] as $plan => $word ) {
                if ( self::ASKED === $word && ! isset( $rows[ $plan ] ) ) {
                    $kept['plans'][ $plan ] = self::ENDS;
                }
            }

            $tell = array_filter( $late, static function ( $one ) use ( $last ) {
                return $last || ( is_wp_error( $one['why'] ) && ! empty( $one['why']->get_error_data()['gone'] ) );
            } );

            if ( $tell && ( $this->tell( $pay, $id, $tell ) || $kept['tries'] >= count( self::AGAIN ) + self::MAILS ) ) {
                foreach ( array_keys( $tell ) as $plan ) {
                    $kept['plans'][ $plan ] = self::LEFT;
                }

                $late = array_diff_key( $late, $tell );
            }

            $cards = $kept['tries'] > count( self::AGAIN ) + 1 || $this->joins->cards()->forget( $id, $until );
            $again = $late || $open || ( ! $cards && ! $last );

            $this->done( $id, $kept, $again ? self::AGAIN[ min( $kept['tries'], count( self::AGAIN ) ) - 1 ] : -1 );

            $rows = $again ? array() : $this->running( $pay, $id );

            if ( is_array( $rows ) && array_diff_key( $rows, $kept['plans'] ) ) {
                $this->plan( $id, 0 );
            }
        }

        private function closed( $id )
        {
            global $wpdb;

            wp_cache_delete( $id, 'user_meta' );

            if ( $this->joins->owner()->disowned( $id ) ) {
                return true;
            }

            $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT meta_value AS value FROM %i WHERE user_id = %d AND meta_key = %s LIMIT 1", $wpdb->usermeta, $id, WordPlus_SDK_Joins_Owner::DISOWNED ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

            return is_wp_error( $rows ) ? null : array() !== $rows;
        }

        private function claim( $id )
        {
            $limits = $this->joins->limits();
            $lock   = $limits->lock( 'plans:' . get_current_blog_id() . ':' . $id );

            if ( false === $lock ) {
                return null;
            }

            try {
                wp_cache_delete( $id, 'user_meta' );
                $kept = $this->kept( $id );

                if ( $kept['busy'] > time() ) {
                    return null;
                }

                $kept['busy'] = time() + self::BUSY;
                ++$kept['tries'];

                return $this->keep( $id, $kept ) ? $kept : null;
            } finally {
                $limits->unlock( $lock );
            }
        }

        private function done( $id, array $kept, $next )
        {
            $kept['busy']  = 0;
            $kept['tries'] = $next < 0 ? 0 : $kept['tries'];
            $this->keep( $id, $kept );

            if ( $next < 0 ) {
                wp_clear_scheduled_hook( self::EVENT, array( $id ) );
            } else {
                $this->plan( $id, $next );
            }
        }

        public function running( $pay, $id )
        {
            if ( method_exists( $pay, 'closed_for' ) && $pay->closed_for( $id ) ) {
                return array();
            }

            $rows = $this->all( $pay, $id );

            return is_wp_error( $rows ) ? $rows : array_filter( $rows, function ( $sub ) {
                return 'incomplete' !== $sub['status'] && $this->runs( $sub ) && WordPlus_SDK_Payments_Store::ours( $sub );
            } );
        }

        private function all( $pay, $id )
        {
            global $wpdb;

            $store = $pay->store();
            $rows  = $store->sure_rows( 'subscriptions', array( 'user_id' => $id ), 'id ASC', 500 );

            if ( is_wp_error( $rows ) && $store->exists() ) {
                $there = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT id FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT 500", $store->table( 'subscriptions' ), $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

                if ( ! is_wp_error( $there ) ) {
                    $plain = $there ? $store->rows( 'subscriptions', array( 'user_id' => $id ), 'id ASC', 500 ) : array();
                    $rows  = count( $plain ) >= count( $there ) ? $plain : $rows;
                }
            }

            return is_wp_error( $rows ) ? $rows : array_column( $rows, null, 'id' );
        }

        public function end( $pay, $plan )
        {
            try {
                $after = $pay->cancel( $plan, true );
            } catch ( \Throwable $e ) {
                $after = WordPlus_SDK_Joins_Limits::busy();
            }

            if ( is_wp_error( $after ) ) {
                return $after;
            }

            return is_array( $after ) && ( ! empty( $after['cancel_at_period_end'] ) || ! $this->runs( $after ) ) ? true : WordPlus_SDK_Joins_Limits::busy();
        }

        public function runs( array $sub )
        {
            return in_array( $sub['status'], array( 'trialing', 'active', 'past_due', 'unpaid', 'paused', 'incomplete' ), true );
        }

        public function tell( $pay, $id, array $left, $asked = false )
        {
            $lines = array();

            foreach ( $left as $one ) {
                $why     = is_wp_error( $one['why'] ) && method_exists( $pay, 'owner_error' ) && ! empty( $one['why']->get_error_data()['gone'] ) ? $pay->owner_error( $one['why'] ) : null;
                $lines[] = array(
                    'name'    => $this->name( $pay, $one['plan'] ),
                    'company' => $this->company( $pay, (string) $one['plan']['provider'] ),
                    'next'    => (int) $one['plan']['period_end'],
                    'why'     => $why && 'payments_provider_gone' === $why->get_error_code() ? $why->get_error_message() : '',
                );
            }

            return $this->joins->emails()->tell_left( $id, $lines, $asked );
        }

        public function name( $pay, array $sub )
        {
            $product = $pay->products()->get( (int) $sub['product_id'] );
            $said    = $product && method_exists( $pay, 'describe' ) ? $pay->describe( $product ) : array();
            $name    = (string) ( $said['title'] ?? $product['name'] ?? '' );

            return '' !== $name ? $name : '#' . (int) $sub['id'];
        }

        private function company( $pay, $id )
        {
            $company = method_exists( $pay, 'provider' ) ? $pay->provider( $id ) : null;

            return $company ? (string) $company->label() : $id;
        }

        public function go_on( $id )
        {
            $id   = (int) $id;
            $said = array( 'on' => array(), 'ends' => array() );

            if ( '' === get_user_meta( $id, $this->key(), true ) ) {
                return $said;
            }

            $kept = $this->claim( $id );

            if ( null === $kept ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            $pay   = $this->pay();
            $plans = array_keys( array_intersect( $kept['plans'], array( self::ASKED, self::ENDS ) ) );
            $rows  = $pay && $plans ? $this->all( $pay, $id ) : array();

            if ( is_wp_error( $rows ) ) {
                $this->done( $id, $kept, self::BUSY );

                return WordPlus_SDK_Joins_Limits::busy();
            }

            if ( ! $pay ) {
                $said['ends'] = array_map( static function ( $plan ) {
                    return '#' . $plan;
                }, $plans );
            }

            foreach ( array_intersect_key( $rows, array_flip( $plans ) ) as $sub ) {
                if ( $this->runs( $sub ) && ! $sub['cancel_at_period_end'] ) {
                    continue;
                }

                try {
                    $after = $this->runs( $sub ) && method_exists( $pay, 'undo_cancel' ) ? $pay->undo_cancel( (int) $sub['id'] ) : null;
                } catch ( \Throwable $e ) {
                    $after = null;
                }

                $said[ is_array( $after ) && $this->runs( $after ) && empty( $after['cancel_at_period_end'] ) ? 'on' : 'ends' ][] = $this->name( $pay, $sub );
            }

            return $said;
        }
    }
}
