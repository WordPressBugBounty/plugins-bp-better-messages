<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Login_Tries' ) ) {
    final class WordPlus_SDK_Login_Tries
    {
        const LIMITS = array(
            'account'       => 5,
            'address'       => 30,
            'window'        => 900,
            'member'        => 50,
            'member_window' => 86400,
        );

        const KNOWN = 5184000;

        const WAIT = 5;

        private $form;

        private $limits;

        public function __construct( $form, array $limits = array() )
        {
            $this->form   = (string) $form;
            $this->limits = array_map( 'absint', array_merge( self::LIMITS, array_intersect_key( $limits, self::LIMITS ) ) );
        }

        public static function account( $typed, $user = null )
        {
            $name = sanitize_user( (string) $typed );

            if ( ! $user && '' !== $name ) {
                $user = get_user_by( 'login', $name );
                $user = $user ? $user : get_user_by( 'email', $name );
            }

            $user = is_numeric( $user ) ? get_user_by( 'id', (int) $user ) : $user;

            if ( is_object( $user ) && ! empty( $user->ID ) ) {
                return array(
                    'id'   => (int) $user->ID,
                    'name' => 'member:' . (int) $user->ID . '|' . (string) ( $user->user_pass ?? '' ),
                );
            }

            $name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );

            if ( preg_match( '/^[\d\s()+.\/-]{6,}$/', $name ) ) {
                $name = ltrim( (string) preg_replace( '/\D/', '', $name ), '0' );
            }

            return array(
                'id'   => 0,
                'name' => 'typed:' . $name,
            );
        }

        public function take( array $account, $ip )
        {
            $lock = $this->lock();

            if ( false === $lock ) {
                return array(
                    'wait' => self::WAIT,
                    'over' => 'busy',
                );
            }

            try {
                $counts = $this->counts( $account, $ip );
                $refuse = null;

                foreach ( $counts as $kind => $count ) {
                    $kept = $this->read( $count['key'], $count['window'] );
                    $wait = $kept['since'] + $count['window'] - time();

                    if ( $kept['count'] >= $count['limit'] && ( null === $refuse || $wait > $refuse['wait'] ) ) {
                        $refuse = array(
                            'wait' => max( 1, $wait ),
                            'over' => $kind,
                        );
                    }

                    $counts[ $kind ]['kept'] = $kept;
                }

                if ( null !== $refuse ) {
                    return $refuse;
                }

                foreach ( $counts as $count ) {
                    $this->write( $count, $count['kept']['count'] + 1, $count['kept']['since'] );
                }

                return null;
            } finally {
                $this->unlock( $lock );
            }
        }

        public function passed( array $account, $ip, $in = true )
        {
            $lock = $this->lock();

            try {
                foreach ( $this->counts( $account, $ip ) as $kind => $count ) {
                    $kept = $this->read( $count['key'], $count['window'] );

                    if ( $in && 'account' === $kind ) {
                        delete_transient( $count['key'] );
                    } elseif ( $kept['count'] > 0 ) {
                        $this->write( $count, $kept['count'] - 1, $kept['since'] );
                    }
                }

                if ( $in && $account['id'] > 0 && '' !== (string) $ip ) {
                    set_transient( $this->known_key( $account, $ip ), 1, self::KNOWN );
                }
            } finally {
                $this->unlock( $lock );
            }
        }

        public function knows( array $account, $ip )
        {
            return $account['id'] > 0 && '' !== (string) $ip && false !== get_transient( $this->known_key( $account, $ip ) );
        }

        public static function network( $ip )
        {
            $packed = false === strpos( (string) $ip, ':' ) ? false : @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

            return false === $packed || 16 !== strlen( $packed ) ? (string) $ip : bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
        }

        private function counts( array $account, $ip )
        {
            $net    = self::network( $ip );
            $who    = $account['id'] > 0 ? 'member:' . $account['id'] : $account['name'];
            $counts = array(
                'account' => array(
                    'key'    => $this->key( 'a', $who . '|' . $net ),
                    'limit'  => max( 1, $this->limits['account'] ),
                    'window' => max( 60, $this->limits['window'] ),
                ),
            );

            if ( '' !== $net ) {
                $counts['address'] = array(
                    'key'    => $this->key( 'i', $net ),
                    'limit'  => max( 1, $this->limits['address'] ),
                    'window' => max( 60, $this->limits['window'] ),
                );
            }

            if ( ! $this->knows( $account, $ip ) ) {
                $counts['member'] = array(
                    'key'    => $this->key( 'm', $account['name'] ),
                    'limit'  => max( 1, $this->limits['member'] ),
                    'window' => max( 60, $this->limits['member_window'] ),
                );
            }

            return $counts;
        }

        private function known_key( array $account, $ip )
        {
            return $this->key( 'k', 'member:' . $account['id'] . '|' . self::network( $ip ) );
        }

        private function key( $kind, $of )
        {
            return 'wordplus_tries_' . $this->form . '_' . $kind . '_' . substr( hash_hmac( 'sha256', $of, wp_salt( 'nonce' ) ), 0, 40 );
        }

        private function read( $key, $window )
        {
            if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
                $kept = wp_cache_get( $key, 'transient', true );
            } else {
                wp_cache_delete( '_transient_' . $key, 'options' );
                wp_cache_delete( '_transient_timeout_' . $key, 'options' );
                wp_cache_delete( 'notoptions', 'options' );
                $kept = get_transient( $key );
            }

            return is_array( $kept ) && isset( $kept['count'], $kept['since'] ) && (int) $kept['since'] + $window > time()
                ? array(
                    'count' => (int) $kept['count'],
                    'since' => (int) $kept['since'],
                )
                : array(
                    'count' => 0,
                    'since' => time(),
                );
        }

        private function write( array $count, $number, $since )
        {
            set_transient(
                $count['key'],
                array(
                    'count' => (int) $number,
                    'since' => (int) $since,
                ),
                max( 1, (int) $since + $count['window'] - time() )
            );
        }

        private function lock()
        {
            global $wpdb;

            if ( ! is_object( $wpdb ) ) {
                return null;
            }

            $name = 'wplus_lt_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix . '|' . $this->form );
            $got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT ) );

            return null === $got ? null : ( 1 === (int) $got ? $name : false );
        }

        private function unlock( $lock )
        {
            global $wpdb;

            if ( is_string( $lock ) ) {
                $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
            }
        }
    }
}
