<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Cleaner' ) ) {
    final class WordPlus_SDK_Joins_Cleaner
    {
        const EVENT = 'wordplus_join_clean';

        const STOPPED = 'wordplus_join_clean_at';

        const KEPT = 'wordplus_join_kept';

        const BATCH = 100;

        const SECONDS = 20;

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function keep( $id )
        {
            if ( ! get_user_meta( (int) $id, self::KEPT, true ) ) {
                update_user_meta( (int) $id, self::KEPT, time() );
            }
        }

        public function plan( $made = false )
        {
            $settings = $this->joins->settings();

            if ( 0 === $settings['remove'] ) {
                wp_clear_scheduled_hook( self::EVENT );
            } elseif ( ! wp_next_scheduled( self::EVENT ) && ( $made || $this->next( 0, 1 ) ) ) {
                wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::EVENT );
            }
        }

        public function run()
        {
            $settings = $this->joins->settings( true );

            if ( is_wp_error( $settings ) ) {
                return 0;
            }

            if ( 0 === $settings['remove'] ) {
                wp_clear_scheduled_hook( self::EVENT );

                return 0;
            }

            $removed = 0;
            $after   = (int) get_option( self::STOPPED, 0 );
            $until   = time() + self::SECONDS;
            $ids     = $this->next( time() - $settings['remove'] * DAY_IN_SECONDS, self::BATCH, $after );

            if ( null === $ids ) {
                return 0;
            }

            foreach ( $ids as $id ) {
                $removed += $this->remove( $id ) ? 1 : 0;
                $after    = $id;

                if ( time() >= $until ) {
                    break;
                }
            }

            $ended = ! $ids || ( end( $ids ) === $after && count( $ids ) < self::BATCH );
            update_option( self::STOPPED, $ended ? 0 : $after, false );

            if ( ! $ids && 0 === $after && array() === $this->next( 0, 1 ) ) {
                wp_clear_scheduled_hook( self::EVENT );
            }

            return $removed;
        }

        private function next( $before, $most, $after = 0 )
        {
            global $wpdb;

            $before = $before > 0 ? $before : time() + 365 * DAY_IN_SECONDS;
            $rows   = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                "SELECT m.user_id AS id FROM %i m LEFT JOIN %i k ON k.user_id = m.user_id AND k.meta_key = %s WHERE m.meta_key = %s AND CAST(m.meta_value AS UNSIGNED) < %d AND m.user_id > %d AND k.umeta_id IS NULL ORDER BY m.user_id LIMIT %d",
                $wpdb->usermeta,
                $wpdb->usermeta,
                self::KEPT,
                WordPlus_SDK_Joins::MADE,
                $before,
                $after,
                $most
            ) ) );

            return is_wp_error( $rows ) ? null : array_map( static function ( $row ) {
                return (int) $row->id;
            }, $rows );
        }

        private function remove( $id )
        {
            $limits = $this->joins->limits();
            $lock   = $limits->lock( 'clean:' . $id );

            if ( ! is_string( $lock ) ) {
                return false;
            }

            try {
                $holds = $this->holds( $id );

                if ( true === $holds ) {
                    $this->keep( $id );
                }

                if ( false !== $holds || false !== $this->in_use( $id ) ) {
                    return false;
                }

                if ( ! function_exists( 'wp_delete_user' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/user.php';
                }

                if ( is_multisite() ) {
                    if ( ! function_exists( 'wpmu_delete_user' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/ms.php';
                    }

                    return (bool) wpmu_delete_user( $id );
                }

                return (bool) wp_delete_user( $id );
            } finally {
                $limits->unlock( $lock );
            }
        }

        public function holds( $id )
        {
            foreach ( array( 'in_use', 'set_up', 'elsewhere', 'written', 'bought', 'in_plugins' ) as $look ) {
                $holds = $this->$look( $id );

                if ( false !== $holds ) {
                    return $holds;
                }
            }

            return false;
        }

        private function in_use( $id )
        {
            clean_user_cache( $id );
            wp_cache_delete( $id, 'user_meta' );

            if ( ! $this->joins->made_here( $id ) ) {
                return null;
            }

            if ( get_user_meta( $id, self::KEPT, true ) || ! get_user_meta( $id, WordPlus_SDK_Joins::NO_PASSWORD, true ) ) {
                return true;
            }

            return WP_Session_Tokens::get_instance( $id )->get_all() ? null : false;
        }

        private function set_up( $id )
        {
            if ( class_exists( 'WP_Application_Passwords' ) && WP_Application_Passwords::get_user_application_passwords( $id ) ) {
                return true;
            }

            foreach ( (array) get_user_meta( $id ) as $key => $value ) {
                if ( 0 === strpos( (string) $key, 'wordplus_sso_' ) && WordPlus_SDK_Joins::NO_PASSWORD !== $key ) {
                    return true;
                }
            }

            return $this->joins->sdk()->has_passkey( $id );
        }

        private function elsewhere( $id )
        {
            $user = get_user_by( 'id', $id );

            if ( ! $user ) {
                return null;
            }

            if ( $this->joins->accounts()->staff( $user ) ) {
                return true;
            }

            if ( ! is_multisite() ) {
                return false;
            }

            $sites = array_keys( get_blogs_of_user( $id, true ) );

            return array( (int) get_current_blog_id() ) === array_map( 'intval', $sites ) ? false : null;
        }

        private function written( $id )
        {
            global $wpdb;

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $posts    = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT ID AS id FROM %i WHERE post_author = %d LIMIT 1", $wpdb->posts, $id ) ) );
            $comments = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT comment_ID AS id FROM %i WHERE user_id = %d LIMIT 1", $wpdb->comments, $id ) ) );
            // phpcs:enable

            return $posts && ! is_wp_error( $posts ) || $comments && ! is_wp_error( $comments ) ? true : ( is_wp_error( $posts ) || is_wp_error( $comments ) ? null : false );
        }

        private function bought( $id )
        {
            global $wpdb;

            if ( function_exists( 'wc_get_orders' ) ) {
                if ( wc_get_orders( array( 'customer_id' => $id, 'limit' => 1, 'return' => 'ids' ) ) ) {
                    return true;
                }

                if ( '' !== (string) $wpdb->last_error ) {
                    return null;
                }
            } elseif ( get_option( 'woocommerce_db_version' ) ) {
                return null;
            }

            $version = WordPlus_SDK::known_option( 'wordplus_payments_db', 0 );

            if ( is_wp_error( $version ) ) {
                return null;
            }

            if ( (int) $version < 1 ) {
                return false;
            }

            $pay = $this->joins->payments();

            if ( ! $pay || ! method_exists( $pay->store(), 'sure_count' ) ) {
                return null;
            }

            $counts = array(
                $pay->store()->sure_count( 'orders', array( 'user_id' => $id ) ),
                $pay->store()->sure_count( 'orders', array( 'user_id' => $id, 'status' => array( 'expired', 'failed' ) ) ),
            );

            foreach ( array( 'subscriptions', 'entitlements', 'charges', 'sellers' ) as $table ) {
                $counts[] = $pay->store()->sure_count( $table, array( 'user_id' => $id ) );
            }

            foreach ( $counts as $count ) {
                if ( is_wp_error( $count ) ) {
                    return null;
                }
            }

            return (int) $counts[0] !== (int) $counts[1] || array_sum( array_slice( $counts, 2 ) ) > 0;
        }

        private function in_plugins( $id )
        {
            $answers = $this->answers( $id );

            if ( in_array( true, $answers, true ) ) {
                return true;
            }

            foreach ( $answers as $answer ) {
                if ( false !== $answer ) {
                    return null;
                }
            }

            return $this->silent( $answers ) ? null : false;
        }

        private function answers( $id )
        {
            $answers = apply_filters( 'wordplus_join_holds', array(), $id );

            return is_array( $answers ) ? $answers : array( '' => null );
        }

        public function silent( $answers = null )
        {
            $answers = is_array( $answers ) ? $answers : $this->answers( 0 );
            $silent  = array();

            foreach ( $this->joins->sdk()->products() as $slug => $product ) {
                if ( ! array_key_exists( $slug, $answers ) ) {
                    $silent[] = $product->name();
                }
            }

            return $silent;
        }
    }
}
