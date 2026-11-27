<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Secrets' ) ) {
    final class WordPlus_SDK_Secrets
    {
        const OPTION = 'wordplus_secrets';

        const LABEL = 'wordplus-sdk-secrets';

        const MAX = 4096;

        private $all = null;

        private function all()
        {
            if ( null === $this->all ) {
                $all       = get_option( self::OPTION, array() );
                $all       = is_array( $all ) ? $all : array();
                $this->all = array_merge( array( 'owners' => array() ), $all );
                $this->all['owners'] = is_array( $this->all['owners'] ) ? $this->all['owners'] : array();
            }

            return $this->all;
        }

        private function put( array $all )
        {
            $this->all = $all;
            update_option( self::OPTION, $all, false );
        }

        public function forget()
        {
            $this->all = null;
        }

        public static function valid_owner( $owner )
        {
            return is_string( $owner ) && 1 === preg_match( '/^[a-z0-9][a-z0-9_\-]{1,40}$/', $owner );
        }

        public static function valid_name( $name )
        {
            return is_string( $name ) && 1 === preg_match( '/^[a-z0-9][a-z0-9_\-.]{0,60}$/', $name );
        }

        private function entry( $owner, $name )
        {
            $all = $this->all();

            return isset( $all['owners'][ $owner ][ $name ]['value'] ) && is_array( $all['owners'][ $owner ][ $name ] ) ? $all['owners'][ $owner ][ $name ] : null;
        }

        public function get( $owner, $name )
        {
            if ( ! self::valid_owner( $owner ) || ! self::valid_name( $name ) ) {
                return '';
            }

            $entry = $this->entry( $owner, $name );

            return null === $entry ? '' : self::open( (string) $entry['value'], $owner );
        }

        public function has( $owner, $name )
        {
            return '' !== $this->get( $owner, $name );
        }

        public function set( $owner, $name, $value, $by = '' )
        {
            if ( ! self::valid_owner( $owner ) || ! self::valid_name( $name ) ) {
                return false;
            }

            $value = (string) $value;

            if ( '' === $value ) {
                $this->remove( $owner, $name );

                return true;
            }

            if ( strlen( $value ) > self::MAX ) {
                return false;
            }

            $sealed = self::seal( $value, $owner );

            if ( '' === $sealed ) {
                return false;
            }

            $all                               = $this->all();
            $all['owners'][ $owner ][ $name ] = array(
                'value' => $sealed,
                'end'   => self::end( $value ),
                'by'    => (string) $by,
                'saved' => time(),
            );
            $this->put( $all );

            return true;
        }

        public function remove( $owner, $name )
        {
            $all = $this->all();

            if ( ! isset( $all['owners'][ $owner ][ $name ] ) ) {
                return;
            }

            unset( $all['owners'][ $owner ][ $name ] );

            if ( empty( $all['owners'][ $owner ] ) ) {
                unset( $all['owners'][ $owner ] );
            }

            $this->put( $all );
        }

        public function forget_owner( $owner )
        {
            $all = $this->all();

            if ( isset( $all['owners'][ $owner ] ) ) {
                unset( $all['owners'][ $owner ] );
                $this->put( $all );
            }
        }

        public function names( $owner )
        {
            $all = $this->all();

            return isset( $all['owners'][ $owner ] ) && is_array( $all['owners'][ $owner ] ) ? array_map( 'strval', array_keys( $all['owners'][ $owner ] ) ) : array();
        }

        public function present( $owner, $name )
        {
            $entry = self::valid_owner( $owner ) && self::valid_name( $name ) ? $this->entry( $owner, $name ) : null;

            if ( null === $entry || '' === self::open( (string) $entry['value'], $owner ) ) {
                return array( 'set' => false, 'end' => '', 'saved' => 0 );
            }

            return array( 'set' => true, 'end' => (string) $entry['end'], 'saved' => (int) $entry['saved'] );
        }

        public function adopt( $owner, $name, $plain, $by = '' )
        {
            if ( '' === (string) $plain ) {
                return false;
            }

            if ( null !== $this->entry( $owner, $name ) && $this->has( $owner, $name ) ) {
                return true;
            }

            return $this->set( $owner, $name, $plain, $by );
        }

        public static function end( $value )
        {
            return strlen( (string) $value ) > 8 ? substr( (string) $value, -4 ) : '';
        }

        private static function key( $owner )
        {
            return hash_hmac( 'sha256', self::LABEL . '|' . (string) $owner, wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' ), true );
        }

        public static function seal( $plain, $owner )
        {
            if ( method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing() && class_exists( 'WordPlus_SDK_Seal' ) ) {
                return WordPlus_SDK_Seal::seal( $plain, self::LABEL . '|' . (string) $owner );
            }

            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce = random_bytes( 24 );

                return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, self::key( $owner ) ) );
            }

            $iv     = random_bytes( 12 );
            $tag    = '';
            $cipher = openssl_encrypt( (string) $plain, 'aes-256-gcm', self::key( $owner ), OPENSSL_RAW_DATA, $iv, $tag );

            return 'o1:' . base64_encode( $iv . $tag . (string) $cipher );
        }

        public static function open( $sealed, $owner )
        {
            $sealed = (string) $sealed;

            if ( method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing() && class_exists( 'WordPlus_SDK_Seal' ) ) {
                return WordPlus_SDK_Seal::open( $sealed, self::LABEL . '|' . (string) $owner, self::key( $owner ) );
            }

            $raw = base64_decode( (string) substr( $sealed, 3 ), true );

            if ( false === $raw ) {
                return '';
            }

            if ( 0 === strpos( $sealed, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > 24 ) {
                try {
                    $plain = sodium_crypto_secretbox_open( (string) substr( $raw, 24 ), (string) substr( $raw, 0, 24 ), self::key( $owner ) );
                } catch ( \Exception $e ) {
                    $plain = false;
                }

                return false === $plain ? '' : (string) $plain;
            }

            if ( 0 === strpos( $sealed, 'o1:' ) && strlen( $raw ) > 28 ) {
                $plain = openssl_decrypt( (string) substr( $raw, 28 ), 'aes-256-gcm', self::key( $owner ), OPENSSL_RAW_DATA, (string) substr( $raw, 0, 12 ), (string) substr( $raw, 12, 16 ) );

                return false === $plain ? '' : (string) $plain;
            }

            return '';
        }
    }
}
