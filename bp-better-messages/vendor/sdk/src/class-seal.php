<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Seal' ) ) {
    final class WordPlus_SDK_Seal
    {
        const PREFIX = 'w1:';

        private static function key( $label, array $state )
        {
            return hash_hmac( 'sha256', 'wordplus-seal|' . (string) $label . '|' . $state['id'] . '|' . $state['seal'], wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' ), true );
        }

        private static function where( array $state )
        {
            return substr( hash( 'sha256', 'wordplus-seal-where|' . $state['id'] . '|' . $state['seal'] ), 0, 10 );
        }

        private static function state()
        {
            $state = WordPlus_SDK::site_state();

            if ( 'unmade' === $state['why'] || ( empty( $state['made'] ) && 'unreadable' !== $state['why'] ) ) {
                WordPlus_SDK::instance()->site()->ensure();
                $state = WordPlus_SDK::site_state( true );
            }

            return $state;
        }

        public static function ready()
        {
            $state = self::state();

            return 'unreadable' !== $state['why'] && 'unmade' !== $state['why'] && '' !== $state['seal'];
        }

        public static function seal( $plain, $label )
        {
            $plain = (string) $plain;

            if ( '' === $plain || ! self::ready() ) {
                return '';
            }

            $state = self::state();
            $key   = self::key( $label, $state );

            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce = random_bytes( 24 );
                $box   = 's' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $key ) );
            } else {
                $iv     = random_bytes( 12 );
                $tag    = '';
                $cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
                $box    = 'o' . base64_encode( $iv . $tag . (string) $cipher );
            }

            return self::PREFIX . self::where( $state ) . ':' . $box;
        }

        public static function open( $sealed, $label, $legacy_key = '' )
        {
            $sealed = (string) $sealed;

            if ( '' === $sealed ) {
                return '';
            }

            if ( 0 !== strpos( $sealed, self::PREFIX ) ) {
                return self::legacy_open_here() && '' !== (string) $legacy_key ? self::box_open( $sealed, (string) $legacy_key ) : '';
            }

            if ( 'here' !== self::state_of( $sealed ) ) {
                return '';
            }

            $parts = explode( ':', $sealed, 3 );

            return self::box_open( (string) $parts[2], self::key( $label, self::state() ) );
        }

        private static function legacy_open_here()
        {
            $state = self::state();

            return '' === $state['origin'] && ! in_array( $state['why'], array( 'unmade', 'unreadable' ), true ) && ! $state['moved'];
        }

        public static function state_of( $sealed )
        {
            $sealed = (string) $sealed;

            if ( '' === $sealed ) {
                return '';
            }

            if ( 0 !== strpos( $sealed, self::PREFIX ) ) {
                return self::legacy_open_here() ? 'legacy' : ( WordPlus_SDK::is_copy() ? 'live' : 'elsewhere' );
            }

            $parts = explode( ':', $sealed, 3 );
            $state = self::state();

            if ( count( $parts ) === 3 && 'unreadable' !== $state['why'] && hash_equals( self::where( $state ), (string) $parts[1] ) ) {
                return 'here';
            }

            if ( 'copy' === $state['state'] && '' !== $state['id'] && hash_equals( self::where( array( 'id' => $state['id'], 'seal' => self::live_seal() ) ), (string) $parts[1] ) ) {
                return 'live';
            }

            return 'elsewhere';
        }

        private static function live_seal()
        {
            $identity = WordPlus_SDK::instance()->site()->stored();

            return is_array( $identity ) && isset( $identity['seal'] ) ? (string) $identity['seal'] : '';
        }

        public static function whose( $sealed )
        {
            $where = self::state_of( $sealed );

            if ( '' === $where ) {
                return 'none';
            }

            if ( 'here' === $where || 'legacy' === $where ) {
                return WordPlus_SDK::is_copy() ? 'own' : 'live';
            }

            return 'live';
        }

        public static function reseal( $sealed, $label, $legacy_key = '' )
        {
            $sealed = (string) $sealed;

            if ( '' === $sealed || 0 === strpos( $sealed, self::PREFIX ) ) {
                return $sealed;
            }

            $plain = self::open( $sealed, $label, $legacy_key );

            return '' === $plain ? $sealed : self::seal( $plain, $label );
        }

        public static function mask( $sealed, $opened )
        {
            $opened = (string) $opened;

            if ( '' !== $opened ) {
                return '••••' . ( strlen( $opened ) > 8 ? substr( $opened, -4 ) : '' );
            }

            if ( '' === (string) $sealed ) {
                return '';
            }

            switch ( self::state_of( $sealed ) ) {
                case 'live':
                    return '•••• ' . __( 'set on the live site', 'wordplus-sdk' );
                case 'here':
                case 'legacy':
                    return '•••• ' . __( 'can’t be read any more, enter it again', 'wordplus-sdk' );
            }

            return '•••• ' . __( 'set at another address', 'wordplus-sdk' );
        }

        public static function reseal_option( $option, $label )
        {
            if ( ! self::legacy_open_here() ) {
                return false;
            }

            $stored = WordPlus_SDK::stored_option( (string) $option, null );

            if ( ! is_array( $stored ) ) {
                return false;
            }

            $key     = self::legacy_key( $label );
            $changed = false;
            $walk    = function ( $value ) use ( &$walk, $label, $key, &$changed ) {
                if ( is_array( $value ) ) {
                    return array_map( $walk, $value );
                }

                if ( is_string( $value ) && ( 0 === strpos( $value, 's1:' ) || 0 === strpos( $value, 'o1:' ) ) ) {
                    $again = self::reseal( $value, $label, $key );

                    if ( $again !== $value && '' !== $again ) {
                        $changed = true;

                        return $again;
                    }
                }

                return $value;
            };

            $resealed = $walk( $stored );

            if ( $changed ) {
                update_option( (string) $option, $resealed, false );
            }

            return $changed;
        }

        public static function legacy_key( $label )
        {
            return hash_hmac( 'sha256', (string) $label, wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' ), true );
        }

        private static function box_open( $box, $key )
        {
            $kind = substr( (string) $box, 0, 1 );

            if ( 's1:' === substr( (string) $box, 0, 3 ) || 'o1:' === substr( (string) $box, 0, 3 ) ) {
                $raw  = base64_decode( (string) substr( $box, 3 ), true );
                $kind = substr( $box, 0, 1 );
            } else {
                $raw = base64_decode( (string) substr( $box, 1 ), true );
            }

            if ( false === $raw ) {
                return '';
            }

            if ( 's' === $kind && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > 24 ) {
                try {
                    $plain = sodium_crypto_secretbox_open( (string) substr( $raw, 24 ), (string) substr( $raw, 0, 24 ), $key );
                } catch ( \Exception $e ) {
                    $plain = false;
                }

                return false === $plain ? '' : (string) $plain;
            }

            if ( 'o' === $kind && strlen( $raw ) > 28 ) {
                $plain = openssl_decrypt( (string) substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, (string) substr( $raw, 0, 12 ), (string) substr( $raw, 12, 16 ) );

                return false === $plain ? '' : (string) $plain;
            }

            return '';
        }
    }
}
