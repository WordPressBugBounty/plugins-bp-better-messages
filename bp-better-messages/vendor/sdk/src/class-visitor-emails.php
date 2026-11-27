<?php

defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'WordPlus_SDK_Visitor_Emails_Store' ) ) {
    interface WordPlus_SDK_Visitor_Emails_Store
    {
        public function find( $number );

        public function find_many( array $numbers );

        public function numbers_of( $email_key );

        public function claimed( $claim );

        public function put( $number, array $row );

        public function delete( $number );
    }
}

if ( ! class_exists( 'WordPlus_SDK_Visitor_Emails' ) ) {
    final class WordPlus_SDK_Visitor_Emails
    {
        const TYPED     = 'typed';
        const CONFIRMED = 'confirmed';
        const BOOKING   = 'booking';

        const STATES = array( self::TYPED, self::CONFIRMED, self::BOOKING );

        const MAX = 254;

        const ACTION_CHANGED = 'wordplus_visitor_email_changed';

        const MEMBER_ADDRESS = 'wordplus_visitor_email_member_address';

        private $sdk;

        private $store = null;

        public function __construct( $sdk = null )
        {
            $this->sdk = $sdk;
        }

        public function store()
        {
            if ( null === $this->store ) {
                $this->store = new WordPlus_SDK_Visitor_Emails_Table();
            }

            return $this->store;
        }

        public function use_store( WordPlus_SDK_Visitor_Emails_Store $store )
        {
            $this->store = $store;
        }

        public function install()
        {
            $store = $this->store();

            return method_exists( $store, 'install' ) ? (bool) $store->install() : true;
        }

        public function get( $visitor )
        {
            $number = abs( (int) $visitor );

            if ( $number < 1 ) {
                return null;
            }

            return $this->shown( $this->store()->find( $number ) );
        }

        public function many( array $visitors )
        {
            $numbers = array_values( array_unique( array_filter( array_map( function ( $visitor ) {
                return abs( (int) $visitor );
            }, $visitors ) ) ) );

            if ( empty( $numbers ) ) {
                return array();
            }

            $found = array();

            foreach ( (array) $this->store()->find_many( $numbers ) as $row ) {
                $shown = $this->shown( $row );

                if ( null !== $shown ) {
                    $found[ -1 * (int) $row['number'] ] = $shown;
                }
            }

            return $found;
        }

        private function shown( $row )
        {
            if ( ! is_array( $row ) ) {
                return null;
            }

            $email = self::open( (string) $row['email'], (int) $row['number'] );

            if ( '' === $email ) {
                return null;
            }

            return array(
                'email'     => $email,
                'state'     => in_array( $row['state'], self::STATES, true ) ? (string) $row['state'] : self::TYPED,
                'confirmed' => self::CONFIRMED === $row['state'],
                'bounced'   => ! empty( $row['bounced_at'] ),
                'source'    => (string) $row['source'],
            );
        }

        public function set( $visitor, $email, $source = '' )
        {
            $number = abs( (int) $visitor );
            $email  = trim( (string) $email );

            if ( '' === $email ) {
                $allowed = $this->writable( $number );

                if ( true !== $allowed ) {
                    return $allowed;
                }

                $this->forget( -1 * $number, $source );

                return true;
            }

            $allowed = $this->allowed( -1 * $number, $email, $source );

            if ( true !== $allowed ) {
                return $allowed;
            }

            return $this->write( $number, $email, $source );
        }

        public function allowed( $visitor, $email, $source = '' )
        {
            $number  = abs( (int) $visitor );
            $allowed = $this->writable( $number );

            if ( true !== $allowed ) {
                return $allowed;
            }

            $email = trim( (string) $email );

            if ( '' === $email || strlen( $email ) > self::MAX || ! is_email( $email ) ) {
                return new WP_Error( 'wordplus_visitor_email_invalid', 'That is not an email address.', array( 'status' => 400 ) );
            }

            if ( email_exists( $email ) ) {
                return new WP_Error(
                    self::MEMBER_ADDRESS,
                    __( 'This email belongs to an account on this site. Sign in to use it.', 'wordplus-sdk' ),
                    array( 'status' => 400, 'login' => wp_login_url() )
                );
            }

            $allowed = apply_filters( 'wordplus_visitor_email_allowed', true, $email, -1 * $number, (string) $source );

            return is_wp_error( $allowed ) ? $allowed : true;
        }

        private function write( $number, $email, $source )
        {
            $key  = $this->key_for( $email );
            $row  = $this->store()->find( $number );
            $same = is_array( $row ) && in_array( (string) $row['email_key'], $this->keys_for( $email ), true );

            if ( is_array( $row ) && self::BOOKING === $row['state'] && ! $same ) {
                return new WP_Error( 'wordplus_visitor_email_booking', 'The email of a booking stays as it was booked.', array( 'status' => 403 ) );
            }

            if ( $same && $key === (string) $row['email_key'] && self::open( (string) $row['email'], $number ) === $email ) {
                return true;
            }

            $now  = time();
            $kept = $this->store()->put( $number, array(
                'email_key'    => $key,
                'words'        => $this->words_for( $email ),
                'claim'        => $same && ! empty( $row['claim'] ) ? substr( (string) $row['claim'], 0, 1 ) . $key : null,
                'email'        => $this->seal_value( $email, $number ),
                'state'        => $same ? (string) $row['state'] : self::TYPED,
                'secret'       => is_array( $row ) ? (string) $row['secret'] : '',
                'source'       => self::source( $source ),
                'confirmed_at' => $same ? (int) $row['confirmed_at'] : 0,
                'bounced_at'   => $same ? (int) $row['bounced_at'] : 0,
                'created_at'   => is_array( $row ) && ! empty( $row['created_at'] ) ? (int) $row['created_at'] : $now,
            ) );

            if ( ! $kept ) {
                return new WP_Error( 'wordplus_visitor_email_not_kept', 'The email could not be kept.', array( 'status' => 500 ) );
            }

            $this->changed( $number, $source );

            return true;
        }

        public function confirm( $visitor, $email, $source = '' )
        {
            $number = abs( (int) $visitor );
            $row    = $number > 0 ? $this->store()->find( $number ) : null;
            $key    = $this->key_for( $email );

            if ( ! is_array( $row ) || '' === $key || ! in_array( (string) $row['email_key'], $this->keys_for( $email ), true ) ) {
                return new WP_Error( 'wordplus_visitor_email_other', 'That is not the email this visitor gave.', array( 'status' => 409 ) );
            }

            if ( self::BOOKING === $row['state'] || self::CONFIRMED === $row['state'] ) {
                return true;
            }

            $held = $this->holder( 'c', $this->keys_for( $email ) );

            if ( $held > 0 && $held !== $number ) {
                return new WP_Error( 'wordplus_visitor_email_confirmed_by_another', 'Another visitor confirmed this email.', array( 'status' => 409 ) );
            }

            $kept_email = self::open( (string) $row['email'], $number );
            $kept_email = '' !== $kept_email ? $kept_email : trim( (string) $email );

            $row['email_key']    = $key;
            $row['words']        = $this->words_for( $kept_email );
            $row['email']        = $this->seal_value( $kept_email, $number );
            $row['claim']        = 'c' . $key;
            $row['state']        = self::CONFIRMED;
            $row['confirmed_at'] = time();
            $row['source']       = self::source( $source );

            if ( ! $this->store()->put( $number, $row ) ) {
                return new WP_Error( 'wordplus_visitor_email_confirmed_by_another', 'Another visitor confirmed this email.', array( 'status' => 409 ) );
            }

            $this->changed( $number, $source );

            return true;
        }

        public function bounced( $visitor, $bounced = true, $source = '' )
        {
            $number = abs( (int) $visitor );
            $row    = $number > 0 ? $this->store()->find( $number ) : null;

            if ( ! is_array( $row ) || (bool) $bounced === ! empty( $row['bounced_at'] ) ) {
                return false;
            }

            $row['bounced_at'] = $bounced ? time() : 0;

            if ( ! $this->store()->put( $number, $row ) ) {
                return false;
            }

            $this->changed( $number, $source );

            return true;
        }

        public function forget( $visitor, $source = '' )
        {
            $number = abs( (int) $visitor );

            if ( $number < 1 || ! $this->store()->delete( $number ) ) {
                return false;
            }

            $this->changed( $number, $source );

            return true;
        }

        private function writable( $number )
        {
            if ( $number < 1 ) {
                return new WP_Error( 'wordplus_visitor_email_nobody', 'No visitor.', array( 'status' => 400 ) );
            }

            $registry = $this->registry();
            $visitor  = $registry ? $registry->store()->find( $number ) : null;

            if ( is_array( $visitor ) && 'visitor' !== $visitor['kind'] ) {
                return new WP_Error( 'wordplus_visitor_email_bot', 'A bot has no email.', array( 'status' => 400 ) );
            }

            if ( is_array( $visitor ) && (int) $visitor['user_id'] > 0 ) {
                return new WP_Error( 'wordplus_visitor_email_member', 'This visitor signed in: their email is their account.', array( 'status' => 403 ) );
            }

            return true;
        }

        private function registry()
        {
            if ( $this->sdk instanceof WordPlus_SDK ) {
                return $this->sdk->visitors();
            }

            return function_exists( 'wordplus_visitors' ) ? wordplus_visitors() : null;
        }

        private function changed( $number, $source )
        {
            do_action( self::ACTION_CHANGED, -1 * (int) $number, self::source( $source ) );
        }

        private static function source( $source )
        {
            return substr( sanitize_key( (string) $source ), 0, 40 );
        }

        public function visitors_of( $email )
        {
            $numbers = array();

            foreach ( $this->keys_for( $email ) as $key ) {
                $numbers = array_merge( $numbers, array_map( 'intval', (array) $this->store()->numbers_of( $key ) ) );
            }

            $numbers = array_values( array_unique( $numbers ) );
            sort( $numbers );

            return array_map( function ( $number ) {
                return -1 * $number;
            }, $numbers );
        }

        public function search( $text )
        {
            $text  = self::canonical( $text );
            $whole = false !== strpos( trim( $text, '@' ), '@' ) ? $this->visitors_of( $text ) : array();
            $part  = trim( $text, '@' );
            $store = $this->store();

            if ( '' === $part || false !== strpos( $part, '@' ) || ! method_exists( $store, 'numbers_with_word' ) ) {
                return $whole;
            }

            $numbers = array();

            foreach ( $this->word_keys( $part ) as $word ) {
                $numbers = array_merge( $numbers, array_map( 'intval', (array) $store->numbers_with_word( $word ) ) );
            }

            $numbers = array_values( array_unique( $numbers ) );
            sort( $numbers );

            return array_values( array_unique( array_merge( $whole, array_map( function ( $number ) {
                return -1 * $number;
            }, $numbers ) ) ) );
        }

        public function confirmed_visitor( $email )
        {
            return -1 * $this->holder( 'c', $this->keys_for( $email ) );
        }

        private function holder( $kind, array $keys )
        {
            foreach ( $keys as $key ) {
                $number = (int) $this->store()->claimed( $kind . $key );

                if ( $number > 0 ) {
                    return $number;
                }
            }

            return 0;
        }

        public function booking( $email_hash )
        {
            $number = $this->holder( 'b', $this->keys_for_hash( $email_hash ) );
            $row    = $number > 0 ? $this->store()->find( $number ) : null;

            if ( ! is_array( $row ) || self::BOOKING !== $row['state'] ) {
                return null;
            }

            $secret = self::open( (string) $row['secret'], $number, 'secret' );

            if ( '' === $secret ) {
                return null;
            }

            $email = self::open( (string) $row['email'], $number );
            $key   = $this->key_for_hash( $email_hash );

            if ( '' !== $key && $key !== (string) $row['email_key'] ) {
                $row['email_key'] = $key;
                $row['claim']     = 'b' . $key;
                $row['secret']    = $this->seal_value( $secret, $number, 'secret' );

                if ( '' !== $email ) {
                    $row['email'] = $this->seal_value( $email, $number );
                    $row['words'] = $this->words_for( $email );
                }

                $this->store()->put( $number, $row );
            }

            return array(
                'number' => $number,
                'secret' => $secret,
                'email'  => $email,
            );
        }

        public function keep_booking( $email_hash, $number, $secret, $email = '' )
        {
            $key    = $this->key_for_hash( $email_hash );
            $number = abs( (int) $number );

            if ( '' === $key || $number < 1 || '' === (string) $secret ) {
                return false;
            }

            if ( '' !== (string) $email && $this->key_for( $email ) !== $key ) {
                return false;
            }

            if ( $this->holder( 'b', $this->keys_for_hash( $email_hash ) ) > 0 || null !== $this->store()->find( $number ) ) {
                return false;
            }

            $now  = time();
            $kept = $this->store()->put( $number, array(
                'email_key'    => $key,
                'words'        => $this->words_for( $email ),
                'claim'        => 'b' . $key,
                'email'        => '' === (string) $email ? '' : $this->seal_value( trim( (string) $email ), $number ),
                'state'        => self::BOOKING,
                'secret'       => $this->seal_value( (string) $secret, $number, 'secret' ),
                'source'       => 'bookings',
                'confirmed_at' => 0,
                'bounced_at'   => 0,
                'created_at'   => $now,
            ) );

            if ( $kept ) {
                $this->changed( $number, 'bookings' );
            }

            return (bool) $kept;
        }

        public function fill_booking_email( $number, $email )
        {
            $number = abs( (int) $number );
            $row    = $number > 0 ? $this->store()->find( $number ) : null;
            $email  = trim( (string) $email );

            if ( ! is_array( $row ) || self::BOOKING !== $row['state'] || '' !== (string) $row['email'] || ! in_array( (string) $row['email_key'], $this->keys_for( $email ), true ) ) {
                return false;
            }

            $key = $this->key_for( $email );

            $row['email']     = $this->seal_value( $email, $number );
            $row['words']     = $this->words_for( $email );
            $row['email_key'] = $key;
            $row['claim']     = 'b' . $key;

            return (bool) $this->store()->put( $number, $row );
        }

        public function forget_booking( $email_hash )
        {
            $number = $this->holder( 'b', $this->keys_for_hash( $email_hash ) );

            return $number > 0 && $this->forget( -1 * $number, 'bookings' );
        }

        public function encryption_collection()
        {
            $store = $this->store();

            if ( ! $store instanceof WordPlus_SDK_Visitor_Emails_Table || ! $store->ready() ) {
                return null;
            }

            return array(
                'label'  => _x( 'Email addresses of guests', 'Encryption', 'wordplus-sdk' ),
                'table'  => $store->table(),
                'key'    => 'number',
                'select' => array( 'email_key', 'words', 'claim', 'email', 'secret', 'state' ),
                'handle' => array( $this, 'encryption_row' ),
            );
        }

        public function encryption_row( $mode, $row )
        {
            $number = (int) ( is_object( $row ) ? $row->number : 0 );
            $stored = $number > 0 ? $this->store()->find( $number ) : null;

            if ( ! is_array( $stored ) ) {
                return 'skipped';
            }

            $encryption = 'seal' === $mode ? $this->keyed() : null;

            if ( 'seal' === $mode && null === $encryption ) {
                return 'failed';
            }

            $email  = self::open( (string) $stored['email'], $number );
            $secret = self::open( (string) $stored['secret'], $number, 'secret' );

            if ( ( '' !== (string) $stored['email'] && '' === $email ) || ( '' !== (string) $stored['secret'] && '' === $secret ) ) {
                return 'failed';
            }

            $next = $stored;

            foreach ( array( 'email' => $email, 'secret' => $secret ) as $column => $plain ) {
                if ( '' === $plain ) {
                    continue;
                }

                $value = (string) $stored[ $column ];
                $here  = null === $encryption
                    ? ! WordPlus_SDK_Encryption::is_sealed( $value )
                    : WordPlus_SDK_Encryption::sealed_with( $value ) === $encryption->key_id();

                if ( ! $here ) {
                    $sealed = null === $encryption ? self::seal( $plain, $number ) : $encryption->seal( WordPlus_SDK_Encryption::SHARED, $plain, 'visitor-' . $column . ':' . $number );

                    if ( ! is_string( $sealed ) || '' === $sealed ) {
                        return 'failed';
                    }

                    $next[ $column ] = $sealed;
                }
            }

            if ( '' !== $email ) {
                $key = self::hash_in( $encryption, hash( 'sha256', self::canonical( $email ) ) );

                if ( '' === $key ) {
                    return 'failed';
                }

                $next['email_key'] = $key;
                $next['words']     = self::words_in( $encryption, $email );
                $next['claim']     = empty( $stored['claim'] ) ? null : substr( (string) $stored['claim'], 0, 1 ) . $key;
            }

            if ( $next == $stored ) { // phpcs:ignore Universal.Operators.StrictComparisons
                return 'skipped';
            }

            return $this->store()->put( $number, $next ) ? 'changed' : 'failed';
        }

        public static function canonical( $email )
        {
            return strtolower( trim( (string) $email ) );
        }

        public static function key_of( $email )
        {
            $email = self::canonical( $email );

            return '' === $email ? '' : self::key_of_hash( hash( 'sha256', $email ) );
        }

        public static function key_of_hash( $email_hash )
        {
            $email_hash = strtolower( (string) $email_hash );

            return 1 === preg_match( '/^[a-f0-9]{64}$/', $email_hash ) ? hash_hmac( 'sha256', $email_hash, self::key( 'index' ) ) : '';
        }

        public static function word_key( $part )
        {
            $part = self::canonical( $part );

            return '' === $part ? '' : substr( hash_hmac( 'sha256', $part, self::key( 'words' ) ), 0, 16 );
        }

        public static function words_of( $email )
        {
            $email = self::canonical( $email );
            $at    = strrpos( $email, '@' );

            if ( false === $at ) {
                return '';
            }

            return trim( self::word_key( substr( $email, 0, $at ) ) . ' ' . self::word_key( substr( $email, $at + 1 ) ) );
        }

        private function encryption()
        {
            if ( $this->sdk instanceof WordPlus_SDK && method_exists( $this->sdk, 'encryption' ) ) {
                return $this->sdk->encryption();
            }

            return function_exists( 'wordplus_encryption' ) ? wordplus_encryption() : null;
        }

        private function sealer()
        {
            $encryption = $this->encryption();

            return $encryption && method_exists( $encryption, 'shares' ) && $encryption->shares() ? $encryption : null;
        }

        private function keyed()
        {
            $encryption = $this->encryption();

            return $encryption && method_exists( $encryption, 'has_key' ) && $encryption->has_key() ? $encryption : null;
        }

        private static function hash_in( $encryption, $email_hash )
        {
            $email_hash = strtolower( (string) $email_hash );

            if ( null === $encryption ) {
                return self::key_of_hash( $email_hash );
            }

            return 1 === preg_match( '/^[a-f0-9]{64}$/', $email_hash ) ? (string) $encryption->exact( WordPlus_SDK_Encryption::SHARED, $email_hash, 'visitor-email' ) : '';
        }

        private static function word_in( $encryption, $part )
        {
            $part = self::canonical( $part );

            if ( null === $encryption || '' === $part ) {
                return self::word_key( $part );
            }

            return substr( (string) $encryption->exact( WordPlus_SDK_Encryption::SHARED, $part, 'visitor-email-word' ), 0, 16 );
        }

        private static function words_in( $encryption, $email )
        {
            $email = self::canonical( $email );
            $at    = strrpos( $email, '@' );

            if ( null === $encryption || false === $at ) {
                return self::words_of( $email );
            }

            return trim( self::word_in( $encryption, substr( $email, 0, $at ) ) . ' ' . self::word_in( $encryption, substr( $email, $at + 1 ) ) );
        }

        private function families()
        {
            $keyed = $this->keyed();

            return $keyed ? array( $keyed, null ) : array( null );
        }

        public function key_for_hash( $email_hash )
        {
            $site = $this->sealer() ? self::hash_in( $this->sealer(), $email_hash ) : '';

            return '' !== $site ? $site : self::key_of_hash( $email_hash );
        }

        private static function exact_every( $encryption, $value, $purpose )
        {
            $all = (array) $encryption->exact_all( WordPlus_SDK_Encryption::SHARED, (string) $value, $purpose );

            return array_values( array_filter( array_map( 'strval', $all ) ) );
        }

        public function keys_for_hash( $email_hash )
        {
            $email_hash = strtolower( (string) $email_hash );
            $keys       = array();

            foreach ( $this->families() as $encryption ) {
                if ( null !== $encryption && 1 === preg_match( '/^[a-f0-9]{64}$/', $email_hash ) ) {
                    $keys = array_merge( $keys, self::exact_every( $encryption, $email_hash, 'visitor-email' ) );
                } else {
                    $keys[] = self::hash_in( $encryption, $email_hash );
                }
            }

            return array_values( array_unique( array_filter( $keys ) ) );
        }

        public function key_for( $email )
        {
            $email = self::canonical( $email );

            return '' === $email ? '' : $this->key_for_hash( hash( 'sha256', $email ) );
        }

        public function keys_for( $email )
        {
            $email = self::canonical( $email );

            return '' === $email ? array() : $this->keys_for_hash( hash( 'sha256', $email ) );
        }

        public function words_for( $email )
        {
            return self::words_in( $this->sealer(), $email );
        }

        private function word_keys( $part )
        {
            $keys = array();

            foreach ( $this->families() as $encryption ) {
                if ( null !== $encryption && '' !== self::canonical( $part ) ) {
                    foreach ( self::exact_every( $encryption, self::canonical( $part ), 'visitor-email-word' ) as $exact ) {
                        $keys[] = substr( $exact, 0, 16 );
                    }
                } else {
                    $keys[] = self::word_in( $encryption, $part );
                }
            }

            return array_values( array_unique( array_filter( $keys ) ) );
        }

        public function seal_value( $plain, $number, $what = 'email' )
        {
            $encryption = $this->sealer();
            $sealed     = $encryption ? $encryption->seal( WordPlus_SDK_Encryption::SHARED, (string) $plain, 'visitor-' . $what . ':' . (int) $number ) : null;

            return is_string( $sealed ) && '' !== $sealed ? $sealed : self::seal( $plain, $number );
        }

        private static function key( $purpose )
        {
            return hash_hmac( 'sha256', 'wordplus-visitor-emails|' . $purpose, wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' ), true );
        }

        public static function seal( $plain, $number )
        {
            $inside = wp_json_encode( array( 'n' => (int) $number, 'v' => (string) $plain ) );

            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce = random_bytes( 24 );

                return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $inside, $nonce, self::key( 'seal' ) ) );
            }

            $iv     = random_bytes( 12 );
            $tag    = '';
            $cipher = openssl_encrypt( (string) $inside, 'aes-256-gcm', self::key( 'seal' ), OPENSSL_RAW_DATA, $iv, $tag );

            return 'o1:' . base64_encode( $iv . $tag . (string) $cipher );
        }

        public static function open( $sealed, $number, $what = 'email' )
        {
            $sealed = (string) $sealed;

            if ( '' === $sealed ) {
                return '';
            }

            if ( 0 === strpos( $sealed, 'wpe1.' ) ) {
                $encryption = function_exists( 'wordplus_encryption' ) ? wordplus_encryption() : null;
                $plain      = $encryption && method_exists( $encryption, 'open' ) ? $encryption->open( WordPlus_SDK_Encryption::SHARED, $sealed, 'visitor-' . $what . ':' . (int) $number ) : null;

                return is_string( $plain ) ? $plain : '';
            }

            $raw    = base64_decode( (string) substr( $sealed, 3 ), true );
            $inside = false;

            if ( false === $raw ) {
                return '';
            }

            if ( 0 === strpos( $sealed, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > 24 ) {
                try {
                    $inside = sodium_crypto_secretbox_open( (string) substr( $raw, 24 ), (string) substr( $raw, 0, 24 ), self::key( 'seal' ) );
                } catch ( \Exception $e ) {
                    $inside = false;
                }
            } else if ( 0 === strpos( $sealed, 'o1:' ) && strlen( $raw ) > 28 ) {
                $inside = openssl_decrypt( (string) substr( $raw, 28 ), 'aes-256-gcm', self::key( 'seal' ), OPENSSL_RAW_DATA, (string) substr( $raw, 0, 12 ), (string) substr( $raw, 12, 16 ) );
            }

            $data = is_string( $inside ) ? json_decode( $inside, true ) : null;

            if ( ! is_array( $data ) || ! isset( $data['n'], $data['v'] ) || (int) $data['n'] !== (int) $number ) {
                return '';
            }

            return (string) $data['v'];
        }
    }
}

if ( ! class_exists( 'WordPlus_SDK_Visitor_Emails_Table' ) ) {
    final class WordPlus_SDK_Visitor_Emails_Table implements WordPlus_SDK_Visitor_Emails_Store
    {
        const SCHEMA = 2;

        const SCHEMA_OPTION = 'wordplus_visitor_emails_db';

        const COLUMNS = 'number, email_key, claim, email, state, secret, source, confirmed_at, bounced_at, created_at, updated_at';

        private function name()
        {
            global $wpdb;

            return $wpdb->prefix . 'wordplus_visitor_emails';
        }

        private function exists()
        {
            global $wpdb;

            return is_object( $wpdb ) && (int) get_option( self::SCHEMA_OPTION, 0 ) >= 1;
        }

        private function columns()
        {
            return self::COLUMNS . ( (int) get_option( self::SCHEMA_OPTION, 0 ) >= 2 ? ', words' : '' );
        }

        public function table()
        {
            return $this->exists() ? $this->name() : '';
        }

        public function ready()
        {
            return $this->exists() && (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA;
        }

        public function install()
        {
            global $wpdb;

            if ( is_object( $wpdb ) && (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA ) {
                return true;
            }

            if ( ! is_object( $wpdb ) ) {
                return false;
            }

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $table = $this->name();

            dbDelta( "CREATE TABLE {$table} (
  number bigint(20) unsigned NOT NULL,
  email_key char(64) NOT NULL DEFAULT '',
  words varchar(40) NOT NULL DEFAULT '',
  claim char(65) DEFAULT NULL,
  email varchar(700) NOT NULL DEFAULT '',
  state varchar(20) NOT NULL DEFAULT 'typed',
  secret varchar(400) NOT NULL DEFAULT '',
  source varchar(40) NOT NULL DEFAULT '',
  confirmed_at datetime DEFAULT NULL,
  bounced_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (number),
  UNIQUE KEY claim (claim),
  KEY email_key (email_key)
) " . $wpdb->get_charset_collate() . ';' );

            if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                return false;
            }

            update_option( self::SCHEMA_OPTION, self::SCHEMA, false );

            return true;
        }

        public function uninstall()
        {
            global $wpdb;

            $wpdb->query( "DROP TABLE IF EXISTS {$this->name()}" );
            delete_option( self::SCHEMA_OPTION );
        }

        private static function row( $row )
        {
            if ( ! is_array( $row ) ) {
                return null;
            }

            $time = function ( $value ) {
                return empty( $value ) ? 0 : (int) strtotime( $value . ' UTC' );
            };

            $kept = array(
                'number'       => (int) $row['number'],
                'email_key'    => (string) $row['email_key'],
                'claim'        => null === $row['claim'] ? null : (string) $row['claim'],
                'email'        => (string) $row['email'],
                'state'        => (string) $row['state'],
                'secret'       => (string) $row['secret'],
                'source'       => (string) $row['source'],
                'confirmed_at' => $time( $row['confirmed_at'] ),
                'bounced_at'   => $time( $row['bounced_at'] ),
                'created_at'   => $time( $row['created_at'] ),
            );

            if ( array_key_exists( 'words', $row ) ) {
                $kept['words'] = (string) $row['words'];
            }

            return $kept;
        }

        public function find( $number )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return null;
            }

            return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT ' . $this->columns() . " FROM {$this->name()} WHERE number = %d", (int) $number ), ARRAY_A ) );
        }

        public function find_many( array $numbers )
        {
            global $wpdb;

            $numbers = array_values( array_filter( array_map( 'intval', $numbers ) ) );

            if ( empty( $numbers ) || ! $this->exists() ) {
                return array();
            }

            $rows = $wpdb->get_results( 'SELECT ' . $this->columns() . " FROM {$this->name()} WHERE number IN (" . implode( ',', $numbers ) . ')', ARRAY_A );

            return array_values( array_filter( array_map( array( __CLASS__, 'row' ), (array) $rows ) ) );
        }

        public function numbers_of( $email_key )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT number FROM {$this->name()} WHERE email_key = %s", (string) $email_key ) ) );
        }

        public function claimed( $claim )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return 0;
            }

            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT number FROM {$this->name()} WHERE claim = %s", (string) $claim ) );
        }

        public function numbers_with_word( $word )
        {
            global $wpdb;

            if ( 1 !== preg_match( '/^[a-f0-9]{16}$/', (string) $word ) || ! $this->exists() || ! $this->install() ) {
                return array();
            }

            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT number FROM {$this->name()} WHERE words LIKE %s", '%' . $wpdb->esc_like( (string) $word ) . '%' ) ) );
        }

        public function put( $number, array $row )
        {
            global $wpdb;

            if ( ! $this->install() ) {
                return false;
            }

            $date = function ( $time ) {
                return empty( $time ) ? null : gmdate( 'Y-m-d H:i:s', (int) $time );
            };
            $data = array(
                'email_key'    => (string) $row['email_key'],
                'claim'        => isset( $row['claim'] ) && '' !== (string) $row['claim'] ? (string) $row['claim'] : null,
                'email'        => (string) $row['email'],
                'state'        => (string) $row['state'],
                'secret'       => (string) $row['secret'],
                'source'       => (string) $row['source'],
                'confirmed_at' => $date( $row['confirmed_at'] ),
                'bounced_at'   => $date( $row['bounced_at'] ),
                'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
            );

            if ( array_key_exists( 'words', $row ) ) {
                $data['words'] = (string) $row['words'];
            }

            $suppressed = $wpdb->suppress_errors( true );

            if ( null !== $this->find( $number ) ) {
                $done = false !== $wpdb->update( $this->name(), $data, array( 'number' => (int) $number ) );
            } else {
                $done = (bool) $wpdb->insert( $this->name(), array( 'number' => (int) $number, 'created_at' => $date( empty( $row['created_at'] ) ? time() : $row['created_at'] ) ) + $data );
            }

            $wpdb->suppress_errors( $suppressed );

            return $done;
        }

        public function delete( $number )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return false;
            }

            return (bool) $wpdb->delete( $this->name(), array( 'number' => (int) $number ) );
        }
    }
}
