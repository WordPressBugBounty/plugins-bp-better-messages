<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Limits' ) ) {
    final class WordPlus_SDK_Joins_Limits
    {
        const CODES_FROM = 30;

        const CODES = 5;

        const CODES_DAY = 15;

        const CODES_EACH = 3;

        const CODES_EACH_DAY = 6;

        const TRIES = 5;

        const MINUTES = 10;

        const WAIT = 10;

        const PREFIX = 'wordplus_join_n_';

        private $joins;

        private $most = null;

        public function __construct( $joins = null )
        {
            $this->joins = $joins;
        }

        public function most( $what )
        {
            if ( null === $this->most ) {
                $settings = $this->joins ? $this->joins->settings() : array();
                $ours     = array(
                    'accounts'       => $settings['accounts'] ?? WordPlus_SDK_Joins::ACCOUNTS,
                    'site'           => $settings['site'] ?? WordPlus_SDK_Joins::SITE,
                    'codes_from'     => self::CODES_FROM,
                    'codes'          => self::CODES,
                    'codes_day'      => self::CODES_DAY,
                    'codes_each'     => self::CODES_EACH,
                    'codes_each_day' => self::CODES_EACH_DAY,
                    'tries'          => self::TRIES,
                    'minutes'        => self::MINUTES,
                );

                $given      = apply_filters( 'wordplus_join_limits', $ours );
                $given      = is_array( $given ) ? $given : array();
                $this->most = array();

                foreach ( $ours as $name => $value ) {
                    $this->most[ $name ] = isset( $given[ $name ] ) && is_numeric( $given[ $name ] ) ? max( 'site' === $name ? 0 : 1, (int) $given[ $name ] ) : $value;
                }

                $this->most['minutes'] = min( 60, $this->most['minutes'] );
            }

            return $this->most[ $what ];
        }

        public function take( $key, $most, $seconds )
        {
            $lock = $this->lock( 'n:' . $key );

            if ( false === $lock ) {
                return self::busy();
            }

            try {
                $name = self::name( $key );
                $kept = get_site_transient( $name );
                $now  = time();
                $kept = is_array( $kept ) && isset( $kept['hits'], $kept['ends'] ) && (int) $kept['ends'] > $now ? $kept : array( 'hits' => 0, 'ends' => $now + (int) $seconds );

                if ( (int) $kept['hits'] >= (int) $most ) {
                    return (int) $kept['ends'] - $now;
                }

                if ( ! set_site_transient( $name, array( 'hits' => (int) $kept['hits'] + 1, 'ends' => (int) $kept['ends'] ), max( 1, (int) $kept['ends'] - $now ) ) ) {
                    return self::busy();
                }

                return 0;
            } finally {
                $this->unlock( $lock );
            }
        }

        public function give_back( $key )
        {
            $lock = $this->lock( 'n:' . $key );

            if ( false === $lock ) {
                return;
            }

            try {
                $name = self::name( $key );
                $kept = get_site_transient( $name );

                if ( is_array( $kept ) && (int) ( $kept['hits'] ?? 0 ) > 0 && (int) $kept['ends'] > time() ) {
                    set_site_transient( $name, array( 'hits' => (int) $kept['hits'] - 1, 'ends' => (int) $kept['ends'] ), max( 1, (int) $kept['ends'] - time() ) );
                }
            } finally {
                $this->unlock( $lock );
            }
        }

        public static function network()
        {
            $address = WordPlus_SDK_Client::ip();

            if ( '' === $address || false === strpos( $address, ':' ) ) {
                return $address;
            }

            return inet_ntop( substr( (string) inet_pton( $address ), 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
        }

        private static function name( $key )
        {
            return self::PREFIX . substr( hash_hmac( 'sha256', $key, wp_salt( 'nonce' ) ), 0, 32 );
        }

        public function lock( $key )
        {
            global $wpdb;

            $name = 'wplus_jn_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->base_prefix . '|' . $key );
            $got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::WAIT ) );

            return null === $got ? null : ( 1 === (int) $got ? $name : false );
        }

        public function unlock( $lock )
        {
            global $wpdb;

            if ( is_string( $lock ) ) {
                $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
            }
        }

        public static function busy()
        {
            return new WP_Error( 'join_busy', __( 'Something went wrong. Try again in a moment.', 'wordplus-sdk' ), array( 'status' => 503 ) );
        }

        public static function wait( $code, $seconds, $field = 'email' )
        {
            $minutes = max( 1, (int) ceil( $seconds / 60 ) );

            if ( $minutes < 60 ) {
                /* translators: %d: minutes */
                $text = sprintf( _n( 'That was asked for too often. Try again in %d minute.', 'That was asked for too often. Try again in %d minutes.', $minutes, 'wordplus-sdk' ), $minutes );
            } else {
                $hours = (int) ceil( $minutes / 60 );
                /* translators: %d: hours */
                $text  = sprintf( _n( 'That was asked for too often. Try again in %d hour.', 'That was asked for too often. Try again in %d hours.', $hours, 'wordplus-sdk' ), $hours );
            }

            return new WP_Error( $code, $text, array( 'status' => 429, 'field' => $field, 'retry_after' => (int) $seconds ) );
        }
    }
}
