<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_App_Builder_Android' ) ) {
    final class WordPlus_SDK_App_Builder_Android
    {
        const OPTION  = 'wordplus_poly_android';
        const HISTORY = 'wordplus_poly_android_builds';

        const KEY = 'wordplus_poly_android_key';

        const FIREBASE = 'wordplus_poly_android_firebase';

        const SERVICE = 'wordplus_poly_android_service';

        const ICON = 'wordplus_poly_android_notification_icon';

        const TOKEN = 'wordplus_poly_android_push_token';

        const REFUSED = 'wordplus_poly_android_push_refused';

        const PACKAGE_NAME = '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D';

        const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';
        const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

        const REFUSAL_LIFE = 300;

        private $sdk;

        private $names;

        private $product;

        public function __construct( $sdk, ?array $names = null, $product = 'poly-app' )
        {
            $this->sdk     = $sdk;
            $this->names   = $names ?: self::names( 'wordplus_poly', 'wordplus-app-builder' );
            $this->product = (string) $product;
        }

        public static function names( $prefix, $owner )
        {
            return array(
                'option'   => $prefix . '_android',
                'history'  => $prefix . '_android_builds',
                'key'      => $prefix . '_android_key',
                'firebase' => $prefix . '_android_firebase',
                'service'  => $prefix . '_android_service',
                'icon'     => $prefix . '_android_notification_icon',
                'token'    => $prefix . '_android_push_token',
                'refused'  => $prefix . '_android_push_refused',
                'secrets'  => $owner,
                'firebase_dev' => $prefix . '_android_firebase_dev',
                'service_dev'  => $prefix . '_android_service_dev',
                'token_dev'    => $prefix . '_android_push_token_dev',
                'refused_dev'  => $prefix . '_android_push_refused_dev',
            );
        }

        private function slot( $dev )
        {
            $end = $dev ? '_dev' : '';
            return array(
                'firebase' => $this->names[ 'firebase' . $end ],
                'service'  => $this->names[ 'service' . $end ],
                'token'    => $this->names[ 'token' . $end ],
                'refused'  => $this->names[ 'refused' . $end ],
                'secret'   => $dev ? 'firebase-dev' : 'firebase',
            );
        }

        public function dev()
        {
            $values = $this->values();
            return array(
                'app_name'     => '' !== $values['dev_app_name'] ? $values['dev_app_name'] : $values['app_name'],
                'package_name' => '' !== $values['dev_package_name'] ? $values['dev_package_name'] : substr( $values['package_name'], 0, 136 ) . '.dev',
            );
        }

        private function for_test_app( $package )
        {
            return '' !== (string) $package && $this->dev()['package_name'] === $package && (bool) self::option( $this->names['service_dev'] );
        }

        private static function poly()
        {
            return new self( null );
        }

        private static function problem( $text )
        {
            return new WP_Error( 'app_builder', $text );
        }

        private static function option( $name )
        {
            $saved = get_option( $name, array() );
            return is_array( $saved ) ? $saved : array();
        }

        private function secrets()
        {
            return $this->sdk->secrets();
        }

        public static function suggested_package()
        {
            $host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
            $parts = array();
            foreach ( array_reverse( explode( '.', (string) preg_replace( '/^www\./', '', $host ) ) ) as $part ) {
                $part = trim( (string) preg_replace( '/[^a-z0-9_]+/', '_', $part ), '_' );
                if ( '' !== $part ) {
                    $parts[] = preg_match( '/^[a-z]/', $part ) ? $part : 'site' . $part;
                }
            }
            if ( count( $parts ) < 2 ) {
                $parts = array( 'app', $parts[0] ?? 'community' );
            }
            $name = rtrim( substr( implode( '.', $parts ), 0, 140 ), '._' );
            return preg_match( self::PACKAGE_NAME, $name ) && 'cloud.wordplus.community' !== $name ? $name : 'app.community';
        }

        public static function saved()
        {
            return self::poly()->values();
        }

        public function values()
        {
            $defaults = array(
                'app_name'         => get_bloginfo( 'name' ),
                'package_name'     => self::suggested_package(),
                'mkt_version'      => '1.0',
                'version'          => '1',
                'play_fingerprint' => '',
                'dev_app_name'     => '',
                'dev_package_name' => '',
            );
            $values = array_map( 'strval', array_intersect_key( self::option( $this->names['option'] ), $defaults ) + $defaults );
            foreach ( array( 'app_name', 'dev_app_name' ) as $name ) {
                $values[ $name ] = mb_substr( wp_specialchars_decode( $values[ $name ], ENT_QUOTES ), 0, 60 );
            }
            return $values;
        }

        public static function settings( array $fields )
        {
            return self::poly()->check( $fields );
        }

        public function check( array $fields )
        {
            $saved  = $this->values();
            $values = array_map( 'sanitize_text_field', array_intersect_key( $fields, $saved ) + $saved );
            if ( '' === $values['app_name'] || mb_strlen( $values['app_name'] ) > 60 || preg_match( '/[\x00-\x1f$]/', $values['app_name'] ) ) {
                return self::problem( __( 'Enter a short name for the app.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( self::PACKAGE_NAME, $values['package_name'] ) || strlen( $values['package_name'] ) > 140 || 'cloud.wordplus.community' === $values['package_name'] ) {
                return self::problem( __( 'Enter your own package name, such as org.example.community. Use small letters, digits and the _ sign, with at least one dot, and start each part with a letter.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( '/^\d{1,4}(\.\d{1,3}){1,2}$/D', $values['mkt_version'] ) || ! preg_match( '/^[1-9]\d{0,8}$/D', $values['version'] ) ) {
                return self::problem( __( 'Enter a version such as 1.0 and a positive build number.', 'wordplus-sdk' ) );
            }
            if ( '' !== $values['play_fingerprint'] ) {
                $values['play_fingerprint'] = self::fingerprint( $values['play_fingerprint'] );
                if ( '' === $values['play_fingerprint'] ) {
                    return self::problem( __( 'Paste the SHA-256 fingerprint from Google Play Console. It has 32 pairs of letters and digits.', 'wordplus-sdk' ) );
                }
            }
            if ( mb_strlen( $values['dev_app_name'] ) > 60 || preg_match( '/[\x00-\x1f$]/', $values['dev_app_name'] ) ) {
                return self::problem( __( 'Enter a short name for the development app.', 'wordplus-sdk' ) );
            }
            if ( '' !== $values['dev_package_name'] && ( ! preg_match( self::PACKAGE_NAME, $values['dev_package_name'] ) || strlen( $values['dev_package_name'] ) > 140
                || in_array( $values['dev_package_name'], array( 'cloud.wordplus.community', $values['package_name'] ), true ) ) ) {
                return self::problem( __( 'Enter a package name for the development app that is not the one of the store app, such as org.example.community.dev.', 'wordplus-sdk' ) );
            }
            return $values;
        }

        public static function save( array $fields )
        {
            return self::poly()->store( $fields );
        }

        public function store( array $fields )
        {
            $values = $this->check( $fields );
            if ( ! is_wp_error( $values ) && ! update_option( $this->names['option'], $values, false ) && $values !== get_option( $this->names['option'] ) ) {
                return self::problem( __( 'The app settings could not be saved.', 'wordplus-sdk' ) );
            }
            return $values;
        }

        public static function used_version( array $values )
        {
            return self::poly()->next_version( $values );
        }

        public function next_version( array $values )
        {
            $saved            = $this->values();
            $saved['version'] = (string) min( 999999999, max( (int) $saved['version'], (int) $values['version'] + 1 ) );
            $saved['package_name'] = $values['package_name'];
            update_option( $this->names['option'], $saved, false );
            return $saved['version'];
        }

        public static function history()
        {
            return self::poly()->builds();
        }

        public function builds()
        {
            return array_values( array_filter( self::option( $this->names['history'] ), 'is_array' ) );
        }

        public static function packages()
        {
            return self::poly()->package_names();
        }

        public function package_names()
        {
            $saved = self::option( $this->names['option'] )['package_name'] ?? '';
            $names = array_merge( array( $saved, '' !== $saved ? $this->dev()['package_name'] : '' ), array_column( $this->builds(), 'identifier' ) );
            return array_values( array_unique( array_filter( array_map( 'strval', $names ) ) ) );
        }

        public static function fingerprint( $text )
        {
            $hex = strtoupper( (string) preg_replace( '/^\s*SHA-?256\s*:?|[\s:]/i', '', (string) $text ) );
            return preg_match( '/^[A-F0-9]{64}$/D', $hex ) ? implode( ':', str_split( $hex, 2 ) ) : '';
        }

        public static function fingerprints()
        {
            return self::poly()->key_fingerprints();
        }

        public function key_fingerprints()
        {
            return array_values( array_unique( array_filter( array(
                self::fingerprint( self::option( $this->names['key'] )['fingerprint'] ?? '' ),
                self::fingerprint( self::option( $this->names['option'] )['play_fingerprint'] ?? '' ),
            ) ) ) );
        }

        public function key()
        {
            $secrets = $this->secrets();
            $info    = json_decode( $secrets->get( $this->names['secrets'], 'android-key' ), true );
            if ( ! is_array( $info ) ) {
                return null;
            }
            $file = '';
            for ( $part = 1; $part <= (int) ( $info['parts'] ?? 0 ); $part++ ) {
                $file .= $secrets->get( $this->names['secrets'], 'android-key-' . $part );
            }
            return '' !== $file && hash( 'sha256', $file ) === ( $info['hash'] ?? '' ) ? array( 'keystore' => $file, 'info' => $info['info'] ) : null;
        }

        private function key_lost()
        {
            return (bool) self::option( $this->names['key'] ) && null === $this->key();
        }

        private function signed_with()
        {
            return $this->builds() || ! empty( self::option( $this->names['key'] )['used'] );
        }

        private static function given_key( array $key, $fingerprint )
        {
            $bytes = (string) ( $key['bytes'] ?? '' );
            $alias = trim( (string) ( $key['alias'] ?? '' ) );
            $store = (string) ( $key['store_password'] ?? '' );
            $jks   = 0 === strpos( $bytes, "\xFE\xED\xFE\xED" );
            if ( ! $jks && 0 !== strpos( $bytes, "\x30" ) ) {
                return self::problem( __( 'This is not a keystore file.', 'wordplus-sdk' ) );
            }
            $password = (string) ( $key['key_password'] ?? '' );
            if ( '' === $alias || '' === $store ) {
                return self::problem( __( 'Enter the key alias and the keystore password.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( '/^[^\p{C}@-][^\p{C}]{0,254}$/Du', $alias ) || preg_grep( '/^[\s\p{Z}\p{C}]|[\s\p{Z}\p{C}]$/Du', array( $store, $password ) ) ) {
                return self::problem( __( 'WordPlus Cloud cannot sign with this alias or these passwords.', 'wordplus-sdk' ) );
            }
            $found = self::certificate( $bytes, $alias, $store );
            if ( '' === $found ) {
                return self::problem( __( 'This keystore does not open with this password, or it holds no key with this alias.', 'wordplus-sdk' ) );
            }
            $fingerprint = self::fingerprint( $fingerprint );
            if ( '' !== $fingerprint && $fingerprint !== $found ) {
                return self::problem( __( 'This is not the key the app was signed with.', 'wordplus-sdk' ) );
            }
            return array(
                'bytes'       => $bytes,
                'info'        => array( 'keyAlias' => $alias, 'keyStorePassword' => $store, 'keyPassword' => '' !== $password ? $password : $store ),
                'fingerprint' => $found,
                'jks'         => $jks,
            );
        }

        public function adopt( $name, $value )
        {
            switch ( $name ) {
                case 'android':
                    if ( self::option( $this->names['option'] ) ) {
                        return 'kept';
                    }
                    $done = $this->store( is_array( $value ) ? array_map( 'strval', array_filter( $value, 'is_scalar' ) ) : array() );
                    return is_wp_error( $done ) ? $done : true;
                case 'notification_icon':
                    return '' !== $this->icon() ? 'kept' : $this->keep_icon( (string) $value );
                case 'firebase':
                case 'firebase_dev':
                    $dev = 'firebase_dev' === $name;
                    return '' !== (string) get_option( $this->slot( $dev )['firebase'], '' ) ? 'kept' : $this->keep_firebase( (string) $value, $dev );
                case 'service':
                case 'service_dev':
                    $dev = 'service_dev' === $name;
                    if ( self::option( $this->slot( $dev )['service'] ) ) {
                        return 'kept';
                    }
                    $account = $this->account( (string) $value, $dev );
                    return is_wp_error( $account ) ? $account : $this->keep_service( $account, $dev );
                case 'keystore':
                    if ( self::option( $this->names['key'] ) ) {
                        return 'kept';
                    }
                    $value = is_array( $value ) ? $value : array();
                    $given = self::given_key( $value, (string) ( $value['fingerprint'] ?? '' ) );
                    if ( is_wp_error( $given ) ) {
                        return $given;
                    }
                    $kept = $this->keep_key( $given['bytes'], $given['info'], $given['fingerprint'], true );
                    if ( is_wp_error( $kept ) ) {
                        return $kept;
                    }
                    update_option( $this->names['key'], self::option( $this->names['key'] ) + array_filter( array(
                        'adopted'   => time(),
                        'used'      => ! empty( $value['used'] ),
                        'unchecked' => $given['jks'],
                    ) ), false );
                    return true;
            }
            return self::problem( __( 'Unknown build action.', 'wordplus-sdk' ) );
        }

        public function recover( $fallback )
        {
            $facts = self::option( $this->names['key'] );
            if ( ! is_callable( $fallback ) || ! $this->key_lost() || '' === self::fingerprint( (string) ( $facts['fingerprint'] ?? '' ) ) ) {
                return false;
            }
            $given = call_user_func( $fallback );
            $given = is_array( $given ) ? self::given_key( $given, (string) $facts['fingerprint'] ) : null;
            if ( ! is_array( $given ) ) {
                return false;
            }
            $kept = $this->keep_key( $given['bytes'], $given['info'], $given['fingerprint'], ! empty( $facts['own'] ) );
            if ( is_wp_error( $kept ) ) {
                update_option( $this->names['key'], $facts, false );
                return false;
            }
            update_option( $this->names['key'], array_merge( $facts, self::option( $this->names['key'] ), array( 'recovered' => time() ) ), false );
            return true;
        }

        public function copied()
        {
            $facts = self::option( $this->names['key'] );
            if ( $facts ) {
                update_option( $this->names['key'], array( 'copied' => time() ) + $facts, false );
            }
        }

        public function check_adopted( $licence )
        {
            $facts = self::option( $this->names['key'] );
            $key   = empty( $facts['unchecked'] ) || ! $licence ? null : $this->key();
            if ( null === $key ) {
                return;
            }
            $checked = WordPlus_SDK_App_Builder::signed( $licence, 'validateKeyStore', array( 'keyStore' => $key['keystore'] ) + $key['info'] );
            $data    = is_wp_error( $checked ) ? (array) $checked->get_error_data() : $checked;
            if ( ! isset( $data['valid'] ) ) {
                return;
            }
            unset( $facts['unchecked'] );
            if ( empty( $data['valid'] ) ) {
                $facts['problem'] = 'passwords';
            }
            update_option( $this->names['key'], $facts, false );
        }

        private function keep_key( $bytes, array $info, $fingerprint, $own )
        {
            $secrets = $this->secrets();
            $file    = base64_encode( $bytes );
            $parts   = str_split( $file, WordPlus_SDK_Secrets::MAX );
            $this->drop_key();
            foreach ( $parts as $at => $part ) {
                $secrets->set( $this->names['secrets'], 'android-key-' . ( $at + 1 ), $part, 'app-builder' );
            }
            $secrets->set( $this->names['secrets'], 'android-key', wp_json_encode( array(
                'parts' => count( $parts ),
                'hash'  => hash( 'sha256', $file ),
                'info'  => $info,
            ) ), 'app-builder' );
            $secrets->forget();
            $kept = $this->key();
            if ( null === $kept || $file !== $kept['keystore'] ) {
                $this->drop_key();
                return self::problem( __( 'The signing key could not be saved.', 'wordplus-sdk' ) );
            }
            update_option( $this->names['key'], array( 'fingerprint' => $fingerprint, 'own' => $own, 'at' => time() ), false );
            return $kept;
        }

        private function drop_key()
        {
            $secrets = $this->secrets();
            foreach ( $secrets->names( $this->names['secrets'] ) as $name ) {
                if ( 0 === strpos( $name, 'android-key' ) ) {
                    $secrets->remove( $this->names['secrets'], $name );
                }
            }
            delete_option( $this->names['key'] );
        }

        private function ready_key( $licence, $app_name )
        {
            $key = $this->key();
            if ( null !== $key ) {
                return $key;
            }
            if ( $this->key_lost() ) {
                return self::problem( __( 'This site can no longer read the signing key of the app. Upload your copy of it on the Android tab.', 'wordplus-sdk' ) );
            }
            $host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
            $name     = trim( (string) preg_replace( '/[^A-Za-z0-9 .-]+/', '', remove_accents( $app_name ) ) );
            $password = wp_generate_password( 32, false );
            $info     = array( 'keyAlias' => 'app', 'keyStorePassword' => $password, 'keyPassword' => $password );
            $made     = WordPlus_SDK_App_Builder::signed( $licence, 'generateKeyStore', $info + array(
                'certificateName'         => '' !== $name ? $name : $host,
                'certificateOrganization' => $host,
                'certificateCountry'      => preg_match( '/_([A-Z]{2})/', get_locale(), $country ) ? $country[1] : 'US',
            ) );
            $this->secrets()->forget();
            wp_cache_delete( WordPlus_SDK_Secrets::OPTION, 'options' );
            $key = $this->key();
            if ( null !== $key ) {
                return $key;
            }
            $bytes       = is_wp_error( $made ) ? '' : (string) base64_decode( is_string( $made['keystore'] ?? null ) ? $made['keystore'] : '', true );
            $fingerprint = '' === $bytes ? '' : self::certificate( $bytes, 'app', $password );
            if ( '' === $fingerprint ) {
                return self::problem( __( 'WordPlus Cloud could not make the signing key for the app. Try again in a moment.', 'wordplus-sdk' ) );
            }
            return $this->keep_key( $bytes, $info, $fingerprint, false );
        }

        public function upload_key( $licence, $bytes, $alias, $store_password, $key_password )
        {
            $alias = trim( (string) $alias );
            $facts = self::option( $this->names['key'] );
            $lost = $this->key_lost() || ! empty( $facts['problem'] );
            if ( $this->signed_with() && ! $lost ) {
                return self::problem( __( 'The app is already signed with the saved key. With another key, phones could not update the app.', 'wordplus-sdk' ) );
            }
            if ( ! in_array( substr( (string) $bytes, 0, 4 ), array( "\xFE\xED\xFE\xED" ), true ) && 0 !== strpos( (string) $bytes, "\x30" ) ) {
                return self::problem( __( 'Choose the keystore file of your app. Its name ends in .jks, .keystore or .p12.', 'wordplus-sdk' ) );
            }
            if ( '' === $alias || '' === (string) $store_password ) {
                return self::problem( __( 'Enter the key alias and the keystore password.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( '/^[^\p{C}@-][^\p{C}]{0,254}$/Du', $alias ) ) {
                return self::problem( __( 'An alias that starts with - or @ cannot be used. Rename the key in the keystore and upload it again.', 'wordplus-sdk' ) );
            }
            if ( preg_grep( '/^[\s\p{Z}\p{C}]|[\s\p{Z}\p{C}]$/Du', array( (string) $store_password, (string) $key_password ) ) ) {
                return self::problem( __( 'A password that starts or ends with a space cannot be used. Change it in the keystore and upload the file again.', 'wordplus-sdk' ) );
            }
            $info = array(
                'keyAlias'         => $alias,
                'keyStorePassword' => (string) $store_password,
                'keyPassword'      => '' !== (string) $key_password ? (string) $key_password : (string) $store_password,
            );
            $fingerprint = self::certificate( $bytes, $alias, $info['keyStorePassword'] );
            if ( '' === $fingerprint ) {
                return self::problem( __( 'This keystore does not open with this password, or it holds no key with this alias.', 'wordplus-sdk' ) );
            }
            $before = $facts['fingerprint'] ?? '';
            if ( $lost && $this->signed_with() && $before !== $fingerprint ) {
                return self::problem( __( 'This is not the key the app was signed with. Upload the copy you downloaded from this page.', 'wordplus-sdk' ) );
            }
            if ( ! $licence ) {
                return self::problem( __( 'Connect this site to WordPlus Cloud first, as it checks the key.', 'wordplus-sdk' ) );
            }
            $checked = WordPlus_SDK_App_Builder::signed( $licence, 'validateKeyStore', array( 'keyStore' => base64_encode( $bytes ) ) + $info );
            if ( is_wp_error( $checked ) || empty( $checked['valid'] ) ) {
                $data = is_wp_error( $checked ) ? (array) $checked->get_error_data() : $checked;
                return self::problem( isset( $data['valid'] )
                    ? __( 'The keystore password, the alias or the key password is not right.', 'wordplus-sdk' )
                    : __( 'WordPlus Cloud could not check the key. Try again in a moment.', 'wordplus-sdk' ) );
            }
            $kept = $this->keep_key( $bytes, $info, $fingerprint, true );
            if ( ! is_wp_error( $kept ) && $before === $fingerprint ) {
                update_option( $this->names['key'], self::option( $this->names['key'] ) + array_intersect_key( $facts, array_flip( array( 'adopted', 'used', 'copied' ) ) ), false );
            }
            return $kept;
        }

        public function remove_key()
        {
            if ( $this->signed_with() && ! $this->key_lost() ) {
                return self::problem( __( 'The app is already signed with the saved key. With another key, phones could not update the app.', 'wordplus-sdk' ) );
            }
            $this->drop_key();
            return true;
        }

        public function key_copy()
        {
            $key = $this->key();
            if ( null === $key ) {
                return self::problem( __( 'There is no signing key to download yet.', 'wordplus-sdk' ) );
            }
            $bytes = (string) base64_decode( $key['keystore'], true );
            $text  = implode( "\r\n", array(
                'Keystore password: ' . $key['info']['keyStorePassword'],
                'Key alias: ' . $key['info']['keyAlias'],
                'Key password: ' . $key['info']['keyPassword'],
                'SHA-256: ' . ( self::option( $this->names['key'] )['fingerprint'] ?? '' ),
                '',
            ) );
            return self::zip( array( 0 === strpos( $bytes, "\x30" ) ? 'keystore.p12' : 'keystore.jks' => $bytes, 'keystore.txt' => $text ) );
        }

        private static function zip( array $files )
        {
            $body  = '';
            $index = '';
            foreach ( $files as $name => $bytes ) {
                $size   = strlen( $bytes );
                $fields = pack( 'vvvvvVVVvv', 20, 0, 0, 0, 33, crc32( $bytes ), $size, $size, strlen( $name ), 0 );
                $index .= "PK\x01\x02" . pack( 'v', 20 ) . $fields . pack( 'vvvVV', 0, 0, 0, 0, strlen( $body ) ) . $name;
                $body  .= "PK\x03\x04" . $fields . $name . $bytes;
            }
            return $body . $index . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, count( $files ), count( $files ), strlen( $index ), strlen( $body ), 0 );
        }

        private static function certificate( $bytes, $alias, $password )
        {
            if ( 0 === strpos( (string) $bytes, "\xFE\xED\xFE\xED" ) ) {
                $der = self::jks_certificate( (string) $bytes, $alias );
                return '' === $der ? '' : self::fingerprint( hash( 'sha256', $der ) );
            }
            $read = array();
            $open = openssl_pkcs12_read( (string) $bytes, $read, $password );
            return $open && ! empty( $read['cert'] ) ? self::fingerprint( (string) openssl_x509_fingerprint( $read['cert'], 'sha256' ) ) : '';
        }

        private static function jks_certificate( $data, $alias )
        {
            $at   = 4;
            $take = static function ( $size ) use ( $data, &$at ) {
                $piece = $size >= 0 ? substr( $data, $at, $size ) : '';
                $at   += max( 0, $size );
                return strlen( $piece ) === $size ? $piece : null;
            };
            $number = static function ( $size ) use ( $take ) {
                $piece = $take( $size );
                return null === $piece ? -1 : (int) unpack( 2 === $size ? 'n' : 'N', $piece )[1];
            };
            $version = $number( 4 );
            for ( $left = min( 64, $number( 4 ) ); $left > 0; $left-- ) {
                $tag  = $number( 4 );
                $name = $take( $number( 2 ) );
                $take( 8 );
                if ( null === $name || ! in_array( $tag, array( 1, 2 ), true ) ) {
                    return '';
                }
                if ( 1 === $tag ) {
                    $take( $number( 4 ) );
                }
                $first = '';
                for ( $chain = 1 === $tag ? $number( 4 ) : 1; $chain > 0; $chain-- ) {
                    if ( 2 === $version ) {
                        $take( $number( 2 ) );
                    }
                    $certificate = $take( $number( 4 ) );
                    if ( null === $certificate ) {
                        return '';
                    }
                    $first = '' === $first ? $certificate : $first;
                }
                if ( 1 === $tag && strtolower( $name ) === strtolower( $alias ) ) {
                    return $first;
                }
            }
            return '';
        }

        private static function read_firebase( $json )
        {
            $data     = json_decode( (string) $json, true );
            $packages = array();
            foreach ( is_array( $data ) ? (array) ( $data['client'] ?? array() ) : array() as $client ) {
                $packages[] = (string) ( $client['client_info']['android_client_info']['package_name'] ?? '' );
            }
            return array(
                'project'  => is_array( $data ) && is_string( $data['project_info']['project_id'] ?? null ) ? $data['project_info']['project_id'] : '',
                'packages' => array_values( array_unique( array_filter( $packages ) ) ),
                'service'  => is_array( $data ) && 'service_account' === ( $data['type'] ?? '' ),
            );
        }

        public static function firebase_problem( array $file, $package )
        {
            if ( $file['service'] ) {
                return __( 'This is the service account file. Choose google-services.json here, and use this one for sending notifications.', 'wordplus-sdk' );
            }
            if ( '' === $file['project'] || ! $file['packages'] ) {
                return __( 'This is not google-services.json. Download it in Firebase, in Project settings, under Your apps.', 'wordplus-sdk' );
            }
            if ( ! in_array( $package, $file['packages'], true ) ) {
                /* translators: 1: the package name of the app, 2: the package names in the file */
                return sprintf( __( 'This file is for another app. Add an Android app with the package name %1$s in Firebase and download the file again. It now names %2$s.', 'wordplus-sdk' ), $package, implode( ', ', array_map( 'sanitize_text_field', array_slice( $file['packages'], 0, 3 ) ) ) );
            }
            return '';
        }

        private static function project_problem( $project, $other )
        {
            if ( ! preg_match( '/^[a-z0-9-]{1,64}$/D', $project ) ) {
                /* translators: %s: the ID of a Firebase project */
                return sprintf( __( 'The ID of this Firebase project, %s, cannot be used for sending notifications. Use a project whose ID has only small letters, digits and hyphens.', 'wordplus-sdk' ), sanitize_text_field( $project ) );
            }
            /* translators: 1: the Firebase project of this file, 2: the Firebase project of the file saved before */
            return '' === $other || $project === $other ? '' : sprintf( __( 'This file belongs to the Firebase project %1$s and the other file to %2$s. Both must come from the same project. To change the project, remove the other file first.', 'wordplus-sdk' ), sanitize_text_field( $project ), sanitize_text_field( $other ) );
        }

        public static function save_firebase( $json )
        {
            return self::poly()->keep_firebase( $json );
        }

        public function keep_firebase( $json, $dev = false )
        {
            $slot    = $this->slot( $dev );
            $file    = self::read_firebase( $json );
            $problem = self::firebase_problem( $file, $dev ? $this->dev()['package_name'] : $this->values()['package_name'] );
            $problem = '' !== $problem ? $problem : self::project_problem( $file['project'], (string) ( self::option( $slot['service'] )['project'] ?? '' ) );
            if ( '' !== $problem ) {
                return self::problem( $problem );
            }
            update_option( $slot['firebase'], (string) $json, false );
            return true;
        }

        public function remove_firebase( $dev = false )
        {
            return delete_option( $this->slot( $dev )['firebase'] );
        }

        public function test_firebase()
        {
            $main = (string) get_option( $this->names['firebase'], '' );
            if ( '' === $main || '' !== $this->firebase_for( 'development' ) ) {
                return null;
            }
            return array(
                'id'     => 'test-firebase',
                'label'  => __( 'Notifications in the test app', 'wordplus-sdk' ),
                'state'  => 'warning',
                /* translators: %s: the package name of the test app, such as org.example.community.dev */
                'detail' => sprintf( __( 'google-services.json does not name %s, so the test app gets no notifications. Add the test app to the Firebase project, or give it a Firebase file of its own on the Android tab', 'wordplus-sdk' ), $this->dev()['package_name'] ),
                'to'     => '#/android',
            );
        }

        private function firebase_for( $type )
        {
            $main = (string) get_option( $this->names['firebase'], '' );
            if ( 'development' !== $type ) {
                return $main;
            }
            $own = (string) get_option( $this->names['firebase_dev'], '' );
            if ( '' !== $own ) {
                return $own;
            }
            return '' !== $main && in_array( $this->dev()['package_name'], self::read_firebase( $main )['packages'], true ) ? $main : '';
        }

        private function account( $json, $dev = false )
        {
            $data = json_decode( (string) $json, true );
            $data = is_array( $data ) ? $data : array();
            if ( isset( $data['project_info'] ) ) {
                return self::problem( __( 'This is google-services.json, which goes into the app. For sending, choose the service account file. Make it in Firebase, in Project settings, under Service accounts.', 'wordplus-sdk' ) );
            }
            $account = array();
            foreach ( array( 'project_id', 'client_email', 'private_key_id', 'private_key' ) as $name ) {
                $account[ $name ] = is_string( $data[ $name ] ?? null ) ? trim( $data[ $name ] ) : '';
            }
            if ( 'service_account' !== ( $data['type'] ?? '' ) || in_array( '', $account, true ) || '' === self::assertion( $account ) ) {
                return self::problem( __( 'This is not a service account file. Make it in Firebase, in Project settings, under Service accounts, with Generate new private key.', 'wordplus-sdk' ) );
            }
            $problem = self::project_problem( $account['project_id'], self::read_firebase( get_option( $this->slot( $dev )['firebase'], '' ) )['project'] );
            return '' !== $problem ? self::problem( $problem ) : $account;
        }

        private function keep_service( array $account, $dev = false )
        {
            $slot = $this->slot( $dev );
            if ( ! $this->secrets()->set( $this->names['secrets'], $slot['secret'], wp_json_encode( $account ), 'app-builder' ) ) {
                return self::problem( __( 'The file could not be saved.', 'wordplus-sdk' ) );
            }
            update_option( $slot['service'], array( 'project' => $account['project_id'] ), false );
            delete_option( $slot['refused'] );
            return true;
        }

        public function save_service( $json, $dev = false )
        {
            $account = $this->account( $json, $dev );
            if ( is_wp_error( $account ) ) {
                return $account;
            }
            $token = self::ask_google( $account );
            if ( is_wp_error( $token ) ) {
                return $token;
            }
            $kept = $this->keep_service( $account, $dev );
            if ( true === $kept ) {
                $this->keep_token( $account, $token, $dev );
            }
            return $kept;
        }

        public function remove_service( $dev = false )
        {
            $slot = $this->slot( $dev );
            $this->secrets()->remove( $this->names['secrets'], $slot['secret'] );
            delete_option( $slot['service'] );
            delete_option( $slot['refused'] );
            delete_transient( $slot['token'] );
        }

        private static function b64url( $bytes )
        {
            return rtrim( strtr( base64_encode( (string) $bytes ), '+/', '-_' ), '=' );
        }

        private static function assertion( array $account )
        {
            $key     = openssl_pkey_get_private( $account['private_key'] );
            $details = $key ? openssl_pkey_get_details( $key ) : false;
            if ( ! $details || OPENSSL_KEYTYPE_RSA !== $details['type'] ) {
                return '';
            }
            $now  = time();
            $data = self::b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT', 'kid' => $account['private_key_id'] ) ) ) . '.' . self::b64url( wp_json_encode( array(
                'iss'   => $account['client_email'],
                'scope' => self::GOOGLE_SCOPE,
                'aud'   => self::GOOGLE_TOKEN,
                'iat'   => $now,
                'exp'   => $now + HOUR_IN_SECONDS,
            ) ) );
            $signature = '';
            return openssl_sign( $data, $signature, $key, OPENSSL_ALGO_SHA256 ) ? $data . '.' . self::b64url( $signature ) : '';
        }

        private static function ask_google( array $account )
        {
            $response = WordPlus_SDK::remote( 'POST', self::GOOGLE_TOKEN, array(
                'timeout' => 10,
                'body'    => array( 'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => self::assertion( $account ) ),
            ), array( 'service' => 'google', 'part' => 'app-builder', 'credentials' => 'live', 'does' => 'read' ) );
            if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 500 ) {
                return new WP_Error( 'google_unreachable', __( 'The site could not reach Google. Try again in a moment.', 'wordplus-sdk' ) );
            }
            $answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_string( $answer['access_token'] ?? null ) || '' === $answer['access_token'] ) {
                $said = sanitize_text_field( is_string( $answer['error_description'] ?? null ) ? $answer['error_description'] : ( is_string( $answer['error'] ?? null ) ? $answer['error'] : '' ) );
                /* translators: %s: the reason Google gave, in English */
                return new WP_Error( 'google_refused', '' === $said ? __( 'Google did not accept this file. Make a new key in Firebase.', 'wordplus-sdk' ) : sprintf( __( 'Google did not accept this file (%s). Make a new key in Firebase.', 'wordplus-sdk' ), rtrim( $said, '.' ) ), $said );
            }
            return array( 'token' => $answer['access_token'], 'until' => time() + max( MINUTE_IN_SECONDS, (int) ( $answer['expires_in'] ?? HOUR_IN_SECONDS ) - 5 * MINUTE_IN_SECONDS ) );
        }

        private function keep_token( array $account, array $token, $dev = false )
        {
            set_transient( $this->slot( $dev )['token'], array(
                'for'   => hash( 'sha256', $account['project_id'] . '|' . $account['private_key_id'] ),
                'token' => '' === $token['token'] ? '' : WordPlus_SDK_Secrets::seal( $token['token'], $this->names['secrets'] ),
                'until' => $token['until'],
            ), max( 1, $token['until'] - time() ) );
        }

        public function fcm( $package = '' )
        {
            $dev  = $this->for_test_app( $package );
            $slot = $this->slot( $dev );
            if ( ! self::option( $slot['service'] ) ) {
                return null;
            }
            $account = json_decode( $this->secrets()->get( $this->names['secrets'], $slot['secret'] ), true );
            if ( ! is_array( $account ) ) {
                return null;
            }
            $kept = get_transient( $slot['token'] );
            if ( is_array( $kept ) && ( $kept['until'] ?? 0 ) > time() && hash( 'sha256', $account['project_id'] . '|' . $account['private_key_id'] ) === ( $kept['for'] ?? '' ) ) {
                $token = '' === $kept['token'] ? '' : WordPlus_SDK_Secrets::open( $kept['token'], $this->names['secrets'] );
                return '' === $token ? null : array( 'token' => $token, 'project' => $account['project_id'] );
            }
            $token = self::ask_google( $account );
            if ( is_wp_error( $token ) ) {
                if ( 'google_refused' === $token->get_error_code() ) {
                    $this->refused( array( (string) $token->get_error_data() ?: 'invalid_grant' ), $package );
                }
                $this->keep_token( $account, array( 'token' => '', 'until' => time() + self::REFUSAL_LIFE ), $dev );
                return null;
            }
            $this->keep_token( $account, $token, $dev );
            return array( 'token' => $token['token'], 'project' => $account['project_id'] );
        }

        public static function push_refused( array $reasons )
        {
            self::poly()->refused( $reasons );
        }

        public function refused( array $reasons, $package = '' )
        {
            $reasons = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_filter( $reasons, 'is_string' ) ) ) ) ), 0, 5 );
            if ( $reasons ) {
                update_option( $this->slot( $this->for_test_app( $package ) )['refused'], array( 'reasons' => $reasons, 'at' => time() ), false );
            }
        }

        public static function save_icon( $bytes )
        {
            return self::poly()->keep_icon( $bytes );
        }

        public function keep_icon( $bytes )
        {
            $image = '' === (string) $bytes ? false : getimagesizefromstring( (string) $bytes );
            if ( ! $image || IMAGETYPE_PNG !== $image[2] || $image[0] !== $image[1] || $image[0] < 96 || $image[0] > 1024 ) {
                return self::problem( __( 'Use a square PNG file between 96 and 1024 pixels.', 'wordplus-sdk' ) );
            }
            if ( ! in_array( ord( $bytes[25] ), array( 4, 6 ), true ) && false === strpos( $bytes, 'tRNS' ) ) {
                return self::problem( __( 'This icon has no transparent background. Android would show a plain square. Use a white shape on a transparent background.', 'wordplus-sdk' ) );
            }
            if ( ! self::white_only( $bytes ) ) {
                return self::problem( __( 'This icon has colours other than white. Android asks for notification icons in white only, on a transparent background.', 'wordplus-sdk' ) );
            }
            update_option( $this->names['icon'], base64_encode( $bytes ), false );
            return true;
        }

        private static function white_only( $bytes )
        {
            $image = function_exists( 'imagecreatefromstring' ) ? @imagecreatefromstring( (string) $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( ! $image ) {
                return true;
            }
            if ( ! imageistruecolor( $image ) ) {
                imagepalettetotruecolor( $image );
            }
            $width  = imagesx( $image );
            $height = imagesy( $image );
            for ( $y = 0; $y < $height; $y++ ) {
                for ( $x = 0; $x < $width; $x++ ) {
                    $pixel = imagecolorat( $image, $x, $y );
                    if ( ( ( $pixel >> 24 ) & 0x7F ) < 120 && ( ( ( $pixel >> 16 ) & 0xFF ) < 240 || ( ( $pixel >> 8 ) & 0xFF ) < 240 || ( $pixel & 0xFF ) < 240 ) ) {
                        return false;
                    }
                }
            }
            return true;
        }

        public function remove_icon()
        {
            return delete_option( $this->names['icon'] );
        }

        public function icon()
        {
            return (string) get_option( $this->names['icon'], '' );
        }

        public function request( $licence, $type, $icon, $splash, ?callable $ask = null )
        {
            $values = $this->check( array() );
            if ( is_wp_error( $values ) ) {
                return $values;
            }
            if ( ! in_array( $type, array( 'development', 'production' ), true ) || ! $icon || ! $splash ) {
                return self::problem( __( 'Add the app icon and the launch image first.', 'wordplus-sdk' ) );
            }
            $app      = 'development' === $type ? $this->dev() : $values;
            $firebase = $this->firebase_for( $type );
            $problem  = '' === $firebase ? '' : self::firebase_problem( self::read_firebase( $firebase ), $app['package_name'] );
            if ( '' !== $problem ) {
                return self::problem( __( 'Check google-services.json on the Android tab.', 'wordplus-sdk' ) . ' ' . $problem );
            }
            $key = $this->ready_key( $licence, $values['app_name'] );
            if ( is_wp_error( $key ) ) {
                return $key;
            }
            $info = array_filter( array(
                'app_name'          => $app['app_name'],
                'package_name'      => $values['package_name'],
                'dev_package_name'  => $this->dev()['package_name'],
                'version'           => $values['version'],
                'mkt_version'       => $values['mkt_version'],
                'app_icon'          => $icon,
                'app_splash'        => $splash,
                'notification_icon' => $this->icon(),
                'development' === $type ? 'dev_firebase_json' : 'firebase_json' => $firebase,
                'keystore'          => $key,
            ) );
            if ( $ask ) {
                $files = array_map( static function ( $text ) {
                    return (string) base64_decode( (string) $text, true );
                }, array_intersect_key( $info, array_flip( array( 'app_icon', 'app_splash', 'notification_icon' ) ) ) );
                $asked = $ask( 'android', $type, $info, $files );
            } else {
                $number = WordPlus_SDK_App_Builder::ask_for_build( $licence, 'android', $type, $info, $this->product );
                $asked  = is_wp_error( $number ) ? $number : array( 'id' => $number );
            }
            if ( is_wp_error( $asked ) ) {
                return $asked;
            }
            $build = array( 'id' => $asked['id'], 'type' => $type, 'platform' => 'android', 'identifier' => $app['package_name'], 'app_name' => $app['app_name'] )
                + array_intersect_key( $values, array_flip( array( 'version', 'mkt_version' ) ) ) + array( 'at' => time() ) + $asked;
            update_option( $this->names['history'], array_slice( array_merge( array( $build ), $this->builds() ), 0, 25 ), false );
            $this->next_version( $values );
            return $build;
        }

        public function option_name()
        {
            return $this->names['option'];
        }

        public function history_option()
        {
            return $this->names['history'];
        }

        public function shown()
        {
            $key      = self::option( $this->names['key'] );
            $lost     = $this->key_lost();
            $service  = self::option( $this->names['service'] );
            $firebase = self::read_firebase( get_option( $this->names['firebase'], '' ) );
            return array(
                'settings'          => $this->values(),
                'key'               => array(
                    'saved'       => (bool) $key && ! $lost,
                    'lost'        => $lost,
                    'own'         => ! empty( $key['own'] ),
                    'fingerprint' => (string) ( $key['fingerprint'] ?? '' ),
                    'used'        => $this->signed_with(),
                ) + ( empty( $key['adopted'] ) && empty( $key['recovered'] ) && empty( $key['problem'] ) ? array() : array(
                    'adopted'   => ! empty( $key['adopted'] ),
                    'recovered' => ! empty( $key['recovered'] ),
                    'copied'    => ! empty( $key['copied'] ),
                    'problem'   => (string) ( $key['problem'] ?? '' ),
                ) ),
                'firebase'          => array(
                    'project'  => sanitize_text_field( $firebase['project'] ),
                    'packages' => array_map( 'sanitize_text_field', $firebase['packages'] ),
                ),
                'sending'           => array(
                    'connected' => (bool) $service && $this->secrets()->has( $this->names['secrets'], 'firebase' ),
                    'project'   => sanitize_text_field( $service['project'] ?? '' ),
                    'refused'   => array_values( (array) ( self::option( $this->names['refused'] )['reasons'] ?? array() ) ),
                ),
                'notification_icon' => $this->icon(),
                'dev'               => $this->dev_shown(),
            );
        }

        private function dev_shown()
        {
            $slot     = $this->slot( true );
            $service  = self::option( $slot['service'] );
            $firebase = self::read_firebase( get_option( $slot['firebase'], '' ) );
            return $this->dev() + array(
                'firebase' => '' !== $this->firebase_for( 'development' ),
                'own'      => array(
                    'project'  => sanitize_text_field( $firebase['project'] ),
                    'packages' => array_map( 'sanitize_text_field', $firebase['packages'] ),
                ),
                'sending'  => array(
                    'connected' => (bool) $service && $this->secrets()->has( $this->names['secrets'], $slot['secret'] ),
                    'project'   => sanitize_text_field( $service['project'] ?? '' ),
                    'refused'   => array_values( (array) ( self::option( $slot['refused'] )['reasons'] ?? array() ) ),
                ),
            );
        }
    }
}
