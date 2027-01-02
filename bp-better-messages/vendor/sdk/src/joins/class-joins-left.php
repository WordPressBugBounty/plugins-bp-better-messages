<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Left' ) ) {
    final class WordPlus_SDK_Joins_Left
    {
        const EVENT = 'wordplus_join_left';

        const AGAIN = array( 300, 1800, 7200, 21600 );

        const LEFT = 'wordplus_join_left';

        const WISHES = array( '_new_email', 'pending_email_change' );

        const TABLES = array(
            'wordplus_passkeys'           => 'user_id',
            'wordplus_phones'             => 'user_id',
            'wordplus_app_devices'        => 'user_id',
            'wordplus_mcp_connections'    => 'user_id',
            'wordplus_mcp_tokens'         => 'user_id',
            'wordplus_push_subscriptions' => 'user_id',
            'wordplus_sched_feeds'        => 'user_id',
            'wordplus_sched_connections'  => 'user_id',
            'wordplus_pay_payees'         => 'seller_id',
            'wordplus_pay_payouts'        => 'seller_id',
            'wordplus_pay_sellers'        => 'user_id',
        );

        private $joins;

        private $seen = array();

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function end_ways_in( $user, array $seen = array() )
        {
            $id  = (int) $user->ID;
            $sdk = $this->joins->sdk();

            if ( ! $seen ) {
                if ( class_exists( 'WP_Application_Passwords' ) ) {
                    WP_Application_Passwords::delete_all_application_passwords( $id );
                }

                foreach ( self::WISHES as $wish ) {
                    delete_user_meta( $id, $wish );
                }

                $this->unlink( $id );
            }

            $this->seen = $this->sites( $id, $sure );

            foreach ( array_diff( $this->seen, $seen ) as $site ) {
                $this->at( $site, function () use ( $sdk, $user, $id ) {
                    $sdk->passkeys_deleted_user( $id );
                    $sdk->mcp_server_deleted_user( $id );
                    $sdk->app_password_reset( $user );
                    $sdk->scheduling_taken_over( $id );
                } );
            }

            return $sure;
        }

        public function seen()
        {
            return $this->seen;
        }

        private function unlink( $id )
        {
            $sso = $this->joins->sdk()->sso();

            if ( $sso && method_exists( $sso, 'forget_links' ) ) {
                $sso->forget_links( $id );

                return;
            }

            global $wpdb;

            foreach ( array_keys( (array) get_user_meta( $id ) ) as $key ) {
                if ( WordPlus_SDK_Joins::NO_PASSWORD !== $key && preg_match( '/^(?:' . preg_quote( (string) $wpdb->base_prefix, '/' ) . '(?:\d+_)?)?wordplus_sso_(.+)$/', (string) $key, $link ) ) {
                    delete_user_meta( $id, $key );

                    do_action( 'wordplus_sso_disconnected', $id, $link[1] );
                }
            }
        }

        public function end_rest( $user, $since, $keeps = false, array $seen = array() )
        {
            $id  = (int) $user->ID;
            $sdk = $this->joins->sdk();

            if ( ! $seen ) {
                $this->end_everywhere( $user );
            }

            $done       = true;
            $this->seen = $this->sites( $id, $sure );

            foreach ( $this->seen as $site ) {
                $this->at( $site, static function () use ( $sdk, $id, $site, $since, $keeps, $seen, &$done ) {
                    in_array( $site, $seen, true ) || $sdk->push_taken_over( $id );
                    $done = ( $keeps || $sdk->payments_taken_over( $id, $since ) ) && $done;
                } );
            }

            return $done && $sure;
        }

        private function end_everywhere( $user )
        {
            $id = (int) $user->ID;

            if ( function_exists( 'wordplus_realtime' ) && is_callable( array( wordplus_realtime(), 'keys' ) ) && is_callable( array( wordplus_realtime()->keys(), 'rotate_user' ) ) ) {
                wordplus_realtime()->keys()->rotate_user( $id );
            }

            $orders = strtolower( trim( (string) get_user_meta( $id, 'billing_email', true ) ) );

            if ( '' !== $orders && $orders !== strtolower( trim( (string) $user->user_email ) ) ) {
                delete_user_meta( $id, 'billing_email' );
            }
        }

        public function later( $id, array $left, $try = 0 )
        {
            update_user_meta( (int) $id, self::LEFT, array( 'seen' => $this->seen ) + $left );
            wp_schedule_single_event( time() + self::AGAIN[ min( (int) $try, count( self::AGAIN ) - 1 ) ], self::EVENT, array( (int) $id, (int) $try + 1 ) );
        }

        public function forget( $id )
        {
            delete_user_meta( (int) $id, self::LEFT );
        }

        public function run( $id, $try )
        {
            $left = get_user_meta( (int) $id, self::LEFT, true );
            $user = is_array( $left ) ? get_user_by( 'id', (int) $id ) : false;

            if ( ! $user ) {
                return;
            }

            $seen       = array_map( 'intval', (array) ( $left['seen'] ?? array() ) );
            $this->seen = $seen;

            if ( ! empty( $left['ways'] ) && $this->end_ways_in( $user, $seen ) ) {
                unset( $left['ways'] );
            }

            if ( ! empty( $left['rest'] ) && $this->end_rest( $user, (int) ( $left['since'] ?? 0 ), ! empty( $left['keeps'] ), $seen ) ) {
                unset( $left['rest'] );
            }

            if ( ! empty( $left['address'] ) && $this->joins->owner()->let_go( $user ) ) {
                unset( $left['address'] );
            }

            if ( array_filter( array_intersect_key( $left, array( 'ways' => 1, 'rest' => 1, 'address' => 1 ) ) ) ) {
                $this->later( $id, $left, $try );
            } else {
                $this->forget( $id );
            }
        }

        private function at( $site, callable $do )
        {
            $away = is_multisite() && (int) $site !== (int) get_current_blog_id();

            if ( $away ) {
                switch_to_blog( (int) $site );
            }

            try {
                $do();
            } finally {
                if ( $away ) {
                    restore_current_blog();
                }
            }
        }

        private function sites( $id, &$sure = true )
        {
            global $wpdb;

            $sure = true;
            $here = (int) get_current_blog_id();

            if ( ! is_multisite() ) {
                return array( $here );
            }

            $sites = array_merge( array( $here ), array_map( 'intval', array_keys( (array) get_blogs_of_user( $id, true ) ) ), array_map( 'intval', (array) $this->joins->plans()->sites( $id ) ) );

            $wpdb->last_error = '';
            $tables           = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( (string) $wpdb->base_prefix ) . '%' . $wpdb->esc_like( 'wordplus_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $sure             = '' === (string) $wpdb->last_error;

            foreach ( (array) $tables as $table ) {
                if ( ! preg_match( '/^' . preg_quote( (string) $wpdb->base_prefix, '/' ) . '(?:(\d+)_)?(wordplus_[a-z_]+)$/', (string) $table, $parts ) || ! isset( self::TABLES[ $parts[2] ] ) ) {
                    continue;
                }

                $site = '' !== $parts[1] ? (int) $parts[1] : (int) get_main_site_id();

                if ( in_array( $site, $sites, true ) ) {
                    continue;
                }

                $wpdb->last_error = '';
                $row              = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE %i = %d LIMIT 1', $table, self::TABLES[ $parts[2] ], (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

                if ( $row ) {
                    $sites[] = $site;
                } elseif ( '' !== (string) $wpdb->last_error ) {
                    $sure = false;
                }
            }

            return array_values( array_unique( $sites ) );
        }
    }
}
