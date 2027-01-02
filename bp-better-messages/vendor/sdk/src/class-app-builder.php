<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-app-builder-android.php';

if ( ! class_exists( 'WordPlus_SDK_App_Builder' ) ) {
    final class WordPlus_SDK_App_Builder
    {
        const ADMIN   = 'wordplus-app-builder';
        const OPTION  = 'wordplus_poly_ios';
        const LAST    = 'wordplus_poly_ios_build';
        const HISTORY = 'wordplus_poly_ios_builds';
        const ARTWORK = array( 'app_icon' => 1024, 'app_splash' => 2732 );

        const APP = array(
            'startScreen'             => array( 'start_screen', 'login' ),
            'loginMethods'            => array( 'login', 'both' ),
            'termsAndConditions'      => array( 'login', '' ),
            'signOutOnPasswordChange' => array( 'login', true ),
            'loginLogo'               => array( 'login', '' ),
            'loginLogoDark'           => array( 'login', '' ),
            'loginLogoHeight'         => array( 'login', 100 ),
            'loginBackground'         => array( 'login', 'plain' ),
            'loginGlowColor'          => array( 'login', '' ),
            'loginGlowColorDark'      => array( 'login', '' ),
            'loginGlowStrength'       => array( 'login', 20 ),
            'loginGlowSpread'         => array( 'login', 100 ),
            'loginGlowPosition'       => array( 'login', 'both' ),
            'appLock'                 => array( 'lock', 'choice' ),
            'appLockAfter'            => array( 'lock', 300 ),
            'accountDeletion'         => array( 'account_deletion', 'delete' ),
            'appSplashColor'          => array( 'splash_color', '' ),
        );

        const SECTIONS = array( 'login' => '', 'start_screen' => 'login', 'lock' => '', 'lock_preview' => 'lock', 'account_deletion' => '', 'splash_color' => '', 'screenshots' => '' );

        const LOGOS = array( 'login_logo' => 'loginLogo', 'login_logo_dark' => 'loginLogoDark' );

        const SECRETS = 'wordplus-app-builder';

        const APPLE = 'wordplus_poly_ios_apple';

        const PUSH_TOKEN = 'wordplus_poly_ios_push_token';

        const PUSH_REFUSED = 'wordplus_poly_ios_push_refused';

        const TOKEN_LIFE = 2700;

        const APPLE_API = 'https://api.appstoreconnect.apple.com/v1/';

        const APPLE_HOST = 'https://api.appstoreconnect.apple.com/';

        const STORE_CALLS = array(
            'GET'    => array( 'v1/apps', 'v1/territories', 'v1/apps/{id}/inAppPurchasesV2', 'v2/inAppPurchases/{id}/(?:versions|pricePoints|inAppPurchaseAvailability|appStoreReviewScreenshot)',
                'v1/inAppPurchaseVersions/{id}/localizations', 'v1/inAppPurchasePriceSchedules/{id}/(?:manualPrices|baseTerritory)' ),
            'POST'   => array( 'v2/inAppPurchases', 'v1/inAppPurchaseVersions', 'v2/inAppPurchaseLocalizations', 'v1/inAppPurchaseAvailabilities', 'v1/inAppPurchasePriceSchedules', 'v1/inAppPurchaseAppStoreReviewScreenshots' ),
            'PATCH'  => array( 'v1/apps/{id}', 'v1/inAppPurchaseAppStoreReviewScreenshots/{id}' ),
            'DELETE' => array( 'v1/inAppPurchaseAppStoreReviewScreenshots/{id}' ),
        );

        const STORE_NOTICES = array( 'subscriptionStatusUrl', 'subscriptionStatusUrlVersion', 'subscriptionStatusUrlForSandbox', 'subscriptionStatusUrlVersionForSandbox' );

        const STORE_CLOSED = array( 'ACCEPTED', 'PENDING_APPLE_RELEASE', 'PENDING_DEVELOPER_RELEASE', 'PROCESSING_FOR_DISTRIBUTION', 'PROCESSING_FOR_APP_STORE', 'READY_FOR_DISTRIBUTION', 'READY_FOR_SALE', 'REPLACED_WITH_NEW_VERSION', 'REMOVED_FROM_SALE', 'DEVELOPER_REMOVED_FROM_SALE' );

        const STORE_EDITABLE = array( 'PREPARE_FOR_SUBMISSION', 'DEVELOPER_REJECTED', 'REJECTED', 'METADATA_REJECTED', 'INVALID_BINARY' );

        const EXTENSIONS = array( 'notifications', 'broadcast' );

        const PHONES = 50;

        const CONNECTOR = 'wordplus-cloud';
        const DOWNLOAD  = 'https://www.wordplus.cloud/download/wordplus-cloud';

        const UDID = '/^(?:[A-F0-9]{8}-[A-F0-9]{16}|[A-F0-9]{40})$/iD';

        const KEY_ID = '/^[A-Z0-9]{10}$/D';
        const ISSUER = '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD';

        const UPLOADS = array( 'not-started', 'in-queue', 'uploading', 'uploaded', 'failed' );

        const FILES = array( 'app_bundle', 'app_icon', 'app_splash', 'notification_icon', 'login_logo', 'login_logo_dark' );

        const INLINE = 'wordplus_app_builder_inline';

        const REFRESH = 10;

        const POLY = 'poly-app';

        const API = 2;

        const PRODUCT = '/^[a-z0-9-]{2,40}$/D';

        const PREFIX = '/^wordplus_[a-z0-9]+(?:_[a-z0-9]+)*$/D';
        const OWNER  = '/^wordplus-app-builder-[a-z0-9]+(?:-[a-z0-9]+)*$/D';

        private $sdk;

        private $android;

        private $host;

        private $names;

        public function __construct( $sdk, ?array $host = null )
        {
            $this->sdk     = $sdk;
            $this->host    = $host ?: self::hosts()[ self::POLY ];
            $this->names   = self::names( $this->host['prefix'], $this->host['secrets'] );
            $this->android = new WordPlus_SDK_App_Builder_Android( $sdk, WordPlus_SDK_App_Builder_Android::names( $this->host['prefix'], $this->host['secrets'] ), $this->host['product'] );
        }

        public static function of( $sdk, $product = '' )
        {
            $product = '' === (string) $product ? self::POLY : (string) $product;
            $hosts   = self::hosts();
            return isset( $hosts[ $product ] ) ? new self( $sdk, $hosts[ $product ] ) : null;
        }

        public static function hosts()
        {
            $asked = apply_filters( 'wordplus_app_builder_hosts', array() );
            $asked = is_array( $asked ) ? $asked : array();
            $poly  = is_array( $asked[ self::POLY ] ?? null ) ? $asked[ self::POLY ] : array();
            $fixed = array( 'licence' => '', 'page' => 'poly-community-mobile-app', 'simulator_id' => 'org.example.poly.preview' );
            $hosts = array( self::POLY => self::entry( self::POLY, $poly + $fixed, 'wordplus_poly', self::SECRETS ) ?: self::entry( self::POLY, $fixed, 'wordplus_poly', self::SECRETS ) );

            $wanted = array();
            foreach ( $asked as $product => $entry ) {
                $storage = is_array( $entry['storage'] ?? null ) ? $entry['storage'] : array();
                $prefix  = is_string( $storage['prefix'] ?? null ) ? $storage['prefix'] : '';
                $owner   = is_string( $storage['secrets'] ?? null ) ? $storage['secrets'] : '';
                if ( self::POLY === $product || ! is_string( $product ) || ! preg_match( self::PRODUCT, $product ) || ! is_array( $entry )
                    || strlen( $prefix ) > 40 || ! preg_match( self::PREFIX, $prefix ) || ! preg_match( self::OWNER, $owner ) ) {
                    continue;
                }
                $host = self::entry( $product, $entry, $prefix, $owner );
                if ( $host ) {
                    $wanted[ $product ] = $host;
                }
            }
            foreach ( $wanted as $product => $host ) {
                foreach ( $hosts + $wanted as $other => $them ) {
                    $nested = 0 === strpos( $host['prefix'] . '_', $them['prefix'] . '_' ) || 0 === strpos( $them['prefix'] . '_', $host['prefix'] . '_' );
                    if ( $other !== $product && ( $nested || $host['secrets'] === $them['secrets'] ) ) {
                        continue 2;
                    }
                }
                $hosts[ $product ] = $host;
            }
            return $hosts;
        }

        private static function entry( $product, array $entry, $prefix, $owner )
        {
            $page = is_string( $entry['page'] ?? null ) ? $entry['page'] : '';
            if ( ! preg_match( '/^[a-z0-9_-]{1,100}$/D', $page ) ) {
                return null;
            }
            return array(
                'product'    => $product,
                'prefix'     => $prefix,
                'secrets'    => $owner,
                'page'       => $page,
                'licence'    => is_string( $entry['licence'] ?? null ) ? sanitize_key( $entry['licence'] ) : '',
                'capability' => is_string( $entry['capability'] ?? null ) && '' !== $entry['capability'] ? $entry['capability'] : 'manage_options',
            ) + $entry;
        }

        public function host()
        {
            return $this->host['product'];
        }

        public function api()
        {
            return self::API;
        }

        private function call( $field, array $args = array(), $default = null )
        {
            $callable = $this->host[ $field ] ?? null;
            return is_callable( $callable ) ? call_user_func_array( $callable, $args ) : $default;
        }

        private static function names( $prefix, $owner )
        {
            return array(
                'ios'          => $prefix . '_ios',
                'last'         => $prefix . '_ios_build',
                'history'      => $prefix . '_ios_builds',
                'apple'        => $prefix . '_ios_apple',
                'push_token'   => $prefix . '_ios_push_token',
                'push_refused' => $prefix . '_ios_push_refused',
                'secrets'      => $owner,
                'nonce'        => $prefix . '_ios',
                'app'          => $prefix . '_app',
                'screenshots'  => $prefix . '_screenshots',
            );
        }

        private static function poly()
        {
            return new self( null );
        }

        private function can()
        {
            return current_user_can( $this->host['capability'] );
        }

        private function product()
        {
            if ( WordPlus_SDK::is_copy() ) {
                return null;
            }

            foreach ( $this->sdk->products() as $product ) {
                if ( ( '' === $this->host['licence'] || $this->host['licence'] === $product->slug() )
                    && WordPlus_SDK::CLOUD === $product->licence_store() && null !== $product->licence()->site_credentials() ) {
                    return $product;
                }
            }

            return null;
        }

        private function connection()
        {
            $product = $this->product();
            return $product ? $product->licence() : null;
        }

        public function can_build()
        {
            $product = $this->product();
            if ( null === $product ) {
                return false;
            }
            return (bool) $this->call( 'can_build', array(), $product->has_access() && in_array( 'apps', $product->features(), true ) );
        }

        public function connect_notice()
        {
            if ( null !== $this->connection() ) {
                return null;
            }
            if ( WordPlus_SDK::is_copy() ) {
                return array( 'text' => __( 'This is a copy of your site. Build the app on the live site.', 'wordplus-sdk' ), 'button' => '', 'url' => '' );
            }
            $plugin = $this->sdk->product( '' !== $this->host['licence'] ? $this->host['licence'] : self::CONNECTOR );
            $url    = $plugin ? (string) $plugin->page_url( 'account' ) : '';
            return array(
                'text'   => __( 'To build your app, connect this site to WordPlus Cloud with a plan or a trial. Everything else on this page is yours to set up now.', 'wordplus-sdk' ),
                'button' => $plugin ? __( 'Connect WordPlus Cloud', 'wordplus-sdk' ) : __( 'Get WordPlus Cloud', 'wordplus-sdk' ),
                'url'    => esc_url_raw( '' !== $url ? $url : self::DOWNLOAD ),
            );
        }

        private function lock()
        {
            $locked = $this->call( 'locked' );
            if ( ! is_array( $locked ) || '' === (string) ( $locked['text'] ?? '' ) ) {
                return $this->connect_notice();
            }
            return array(
                'text'   => sanitize_text_field( (string) $locked['text'] ),
                'button' => sanitize_text_field( (string) ( $locked['button'] ?? '' ) ),
                'url'    => esc_url_raw( (string) ( $locked['url'] ?? '' ) ),
                'create' => true,
            );
        }

        private function header( $icon, $version )
        {
            $given = (array) $this->call( 'header', array(), array() );
            $poly  = self::POLY === $this->host['product'];
            $links = array();
            foreach ( array_slice( (array) ( $given['links'] ?? array() ), 0, 5 ) as $link ) {
                $href = is_array( $link ) ? esc_url_raw( (string) ( $link['href'] ?? '' ), array( 'https', 'http' ) ) : '';
                if ( preg_match( '#^https?://#i', $href ) && '' !== (string) ( $link['label'] ?? '' ) ) {
                    $name    = is_string( $link['icon'] ?? null ) && preg_match( '/^[a-z0-9-]{1,40}$/D', $link['icon'] ) ? $link['icon'] : '';
                    $links[] = array( 'href' => $href, 'label' => sanitize_text_field( (string) $link['label'] ) ) + ( '' !== $name ? array( 'icon' => $name ) : array() );
                }
            }
            $product = $this->sdk ? $this->sdk->product( '' !== $this->host['licence'] ? $this->host['licence'] : $this->host['product'] ) : null;
            return array(
                'plugin'   => sanitize_key( (string) ( $given['plugin'] ?? ( $poly ? 'poly-community' : $this->host['product'] ) ) ),
                'subtitle' => sanitize_text_field( (string) ( $given['subtitle'] ?? ( $poly ? 'Poly Community' : ( $product ? $product->name() : '' ) ) ) ),
                'icon'     => esc_url_raw( (string) ( $given['icon'] ?? $icon ) ),
                'version'  => sanitize_text_field( (string) ( $given['version'] ?? $version ) ),
                'links'    => $links,
            );
        }

        public static function paid_notice()
        {
            return __( 'Building the app needs a WordPlus Cloud plan or a trial. Everything else on this page is yours to set up now.', 'wordplus-sdk' );
        }

        private static function problem( $text )
        {
            return new WP_Error( 'app_builder', $text );
        }

        private static function refusal( WP_Error $error, $fallback )
        {
            $data = $error->get_error_data();
            if ( in_array( $error->get_error_code(), array( 'http_402', 'payment_required' ), true ) || ( is_array( $data ) && 402 === (int) ( $data['http_status'] ?? 0 ) ) ) {
                return self::problem( self::paid_notice() );
            }
            $said = is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) ? sanitize_text_field( $data['error'] ) : '';
            if ( 0 === strpos( $said, 'Unfinished build' ) ) {
                return self::problem( __( 'A build of this kind is already on its way. Wait until it is finished.', 'wordplus-sdk' ) );
            }
            return self::problem( false !== strpos( $said, ' ' ) ? $said : $fallback );
        }

        public static function signed( $licence, $path, array $body )
        {
            $path   = 'api/v1/builder/' . $path;
            $longer = static function ( $args, $url ) use ( $path ) {
                return false === strpos( (string) $url, $path ) ? $args : array( 'timeout' => 40 ) + (array) $args;
            };
            add_filter( 'http_request_args', $longer, 10, 2 );
            $answer = $licence->signed_request( $path, $body );
            remove_filter( 'http_request_args', $longer, 10 );
            return $answer;
        }

        public static function ask_for_build( $licence, $platform, $type, array $info, $product = self::POLY )
        {
            $result   = self::signed( $licence, 'requestBuild', array(
                'product'    => $product,
                'platform'   => $platform,
                'type'       => $type,
                'build_info' => $info,
            ) );
            $fallback = __( 'The builder did not accept the request. Check your connection and any pending build.', 'wordplus-sdk' );
            if ( is_wp_error( $result ) ) {
                return self::refusal( $result, $fallback );
            }
            return empty( $result['build']['id'] ) ? self::problem( $fallback ) : (int) $result['build']['id'];
        }

        private function put_file( $licence, $name, $bytes )
        {
            if ( get_transient( self::INLINE ) ) {
                return base64_encode( $bytes );
            }
            $place = self::signed( $licence, 'uploadUrl', array(
                'product' => $this->host['product'],
                'name'    => $name,
                'size'    => strlen( $bytes ),
                'sha256'  => hash( 'sha256', $bytes ),
            ) );
            $failed = __( 'The files of the app could not be sent to WordPlus Cloud. Try again in a moment.', 'wordplus-sdk' );
            if ( is_wp_error( $place ) ) {
                if ( in_array( (int) ( ( (array) $place->get_error_data() )['http_status'] ?? 0 ), array( 404, 409 ), true ) ) {
                    set_transient( self::INLINE, 1, HOUR_IN_SECONDS );
                    return base64_encode( $bytes );
                }
                return self::refusal( $place, $failed );
            }
            $url    = is_string( $place['url'] ?? null ) ? $place['url'] : '';
            $object = is_string( $place['object'] ?? null ) ? $place['object'] : '';
            if ( 0 !== strpos( $url, 'https://' ) || '' === $object ) {
                return self::problem( $failed );
            }
            $headers = array();
            foreach ( (array) ( $place['headers'] ?? array() ) as $header => $value ) {
                if ( is_string( $header ) && is_scalar( $value ) && preg_match( '/^[A-Za-z0-9-]{1,64}$/D', $header ) ) {
                    $headers[ $header ] = (string) $value;
                }
            }
            $sent = WordPlus_SDK::remote( 'REQUEST', $url, array( 'method' => 'PUT', 'timeout' => 120, 'headers' => $headers, 'body' => $bytes ), array( 'service' => 'wordplus-cloud', 'part' => 'app-builder', 'credentials' => 'live', 'does' => 'change' ) );
            $code = is_wp_error( $sent ) ? 0 : (int) wp_remote_retrieve_response_code( $sent );
            return $code >= 200 && $code < 300 ? array( 'object' => $object ) : self::problem( $failed );
        }

        private function ask( $licence, $platform, $type, array $info, array $files )
        {
            $bundle = (string) $this->call( 'bundle', array( $platform, $type ), '' );
            if ( '' !== $bundle && is_readable( $bundle ) ) {
                $files['app_bundle'] = (string) file_get_contents( $bundle );
            }
            foreach ( $this->listed( 'login' ) ? array_keys( self::LOGOS ) : array() as $name ) {
                $picture        = $this->picture( $name );
                $files[ $name ] = $picture ? (string) base64_decode( $picture['data'], true ) : '';
            }
            $colour = $this->listed( 'splash_color' ) ? $this->app_saved()['appSplashColor'] : '';
            if ( '' !== $colour ) {
                $info['app_splash_color'] = $colour;
            }
            foreach ( self::FILES as $name ) {
                if ( '' === (string) ( $files[ $name ] ?? '' ) ) {
                    continue;
                }
                $field = $this->put_file( $licence, $name, (string) $files[ $name ] );
                if ( is_wp_error( $field ) ) {
                    return $field;
                }
                $info[ $name ] = $field;
            }
            $version = $this->core_version();
            if ( '' !== $version ) {
                $info['plugin_version'] = $version;
            }
            $extra = $this->call( 'build_info', array( array_diff_key( $info, array( 'credentials' => 1, 'keystore' => 1 ) ), $platform, $type ), array() );
            $info += is_array( $extra ) ? $extra : array();

            $result   = self::signed( $licence, 'requestBuild', array(
                'product'    => $this->host['product'],
                'platform'   => $platform,
                'type'       => $type,
                'build_info' => $info,
            ) );
            $fallback = __( 'The builder did not accept the request. Check your connection and any pending build.', 'wordplus-sdk' );
            if ( is_wp_error( $result ) ) {
                return self::refusal( $result, $fallback );
            }
            if ( empty( $result['build']['id'] ) ) {
                return self::problem( $fallback );
            }
            $kept = array();
            $core = self::core_of( $result['core'] ?? null );
            if ( $core ) {
                $kept['core'] = $core;
                $days         = (int) ( $result['core']['retention_days'] ?? 0 );
                if ( $days > 0 ) {
                    $kept['kept_until'] = time() + $days * DAY_IN_SECONDS;
                }
            }
            return array( 'id' => (int) $result['build']['id'] ) + $kept;
        }

        private static function core_of( $core )
        {
            if ( ! is_array( $core ) || ! isset( $core['revision'] ) ) {
                return null;
            }
            $kept = array(
                'channel'  => sanitize_key( (string) ( $core['channel'] ?? '' ) ),
                'revision' => (int) $core['revision'],
            );
            if ( isset( $core['latest'] ) ) {
                $kept['latest'] = (int) $core['latest'];
            }
            return $kept;
        }

        private static function error_of( $error )
        {
            if ( ! is_array( $error ) || '' === sanitize_key( (string) ( $error['code'] ?? '' ) ) ) {
                return null;
            }
            $texts = static function ( $list, $most ) {
                return array_values( array_filter( array_map( static function ( $text ) {
                    return is_scalar( $text ) ? sanitize_text_field( substr( (string) $text, 0, 500 ) ) : '';
                }, array_slice( is_array( $list ) ? $list : array(), 0, $most ) ), 'strlen' ) );
            };
            return array_filter( array(
                'code'        => sanitize_key( (string) $error['code'] ),
                'lines'       => $texts( $error['lines'] ?? array(), 30 ),
                'url'         => esc_url_raw( (string) ( $error['url'] ?? '' ), array( 'http', 'https' ) ),
                'http_status' => (int) ( $error['http_status'] ?? 0 ),
                'handle'      => sanitize_text_field( (string) ( $error['handle'] ?? '' ) ),
                'bundles'     => $texts( $error['bundles'] ?? array(), 10 ),
                'app_group'   => sanitize_text_field( (string) ( $error['app_group'] ?? '' ) ),
            ), static function ( $value ) {
                return array() !== $value && '' !== $value && 0 !== $value;
            } ) + array( 'lines' => array() );
        }

        private function secrets()
        {
            return $this->sdk->secrets();
        }

        private function apple()
        {
            $saved = get_option( $this->names['apple'], array() );
            $saved = is_array( $saved ) ? $saved : array();
            return array(
                'asc'  => array_map( 'strval', array_intersect_key( (array) ( $saved['asc'] ?? array() ), array( 'key_id' => 1, 'issuer_id' => 1 ) ) + array( 'key_id' => '', 'issuer_id' => '' ) ),
                'apns' => array_map( 'strval', array_intersect_key( (array) ( $saved['apns'] ?? array() ), array( 'key_id' => 1 ) ) + array( 'key_id' => '' ) ),
            );
        }

        private static function b64url( $bytes )
        {
            return rtrim( strtr( base64_encode( (string) $bytes ), '+/', '-_' ), '=' );
        }

        public static function jwt( $pem, $key_id, array $claims )
        {
            $key     = '' !== trim( (string) $pem ) ? openssl_pkey_get_private( (string) $pem ) : false;
            $details = $key ? openssl_pkey_get_details( $key ) : false;
            if ( ! $details || 'prime256v1' !== ( $details['ec']['curve_name'] ?? '' ) ) {
                return '';
            }
            $data = self::b64url( wp_json_encode( array( 'alg' => 'ES256', 'kid' => (string) $key_id, 'typ' => 'JWT' ) ) ) . '.' . self::b64url( wp_json_encode( $claims ) );
            $der  = '';
            if ( ! openssl_sign( $data, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
                return '';
            }
            $raw = self::raw_signature( $der );
            return '' === $raw ? '' : $data . '.' . self::b64url( $raw );
        }

        private static function raw_signature( $der )
        {
            $der = (string) $der;
            if ( strlen( $der ) < 8 || "\x30" !== $der[0] ) {
                return '';
            }
            $at  = 2;
            $raw = '';
            for ( $i = 0; $i < 2; $i++ ) {
                if ( ! isset( $der[ $at + 1 ] ) || "\x02" !== $der[ $at ] ) {
                    return '';
                }
                $length = ord( $der[ $at + 1 ] );
                $part   = ltrim( (string) substr( $der, $at + 2, $length ), "\0" );
                if ( strlen( $part ) > 32 ) {
                    return '';
                }
                $raw .= str_pad( $part, 32, "\0", STR_PAD_LEFT );
                $at  += 2 + $length;
            }
            return $raw;
        }

        public function credentials()
        {
            $ids = $this->apple()['asc'];
            $pem = '' !== $ids['key_id'] ? $this->secrets()->get( $this->names['secrets'], 'app-store-connect' ) : '';
            return '' === $pem ? null : array( 'keyID' => $ids['key_id'], 'issuerID' => $ids['issuer_id'], 'apiKey' => $pem );
        }

        public function keys()
        {
            $ids     = $this->apple();
            $problem = (string) ( get_option( $this->names['apple'], array() )['asc']['problem'] ?? '' );
            return array(
                'apple' => array( 'connected' => '' !== $ids['asc']['key_id'] && $this->secrets()->has( $this->names['secrets'], 'app-store-connect' ) ) + $ids['asc']
                    + ( '' === $problem ? array() : array( 'problem' => $problem ) ),
                'push'  => array(
                    'connected' => '' !== $ids['apns']['key_id'] && $this->secrets()->has( $this->names['secrets'], 'apns' ),
                    'refused'   => array_values( (array) ( get_option( $this->names['push_refused'], array() )['reasons'] ?? array() ) ),
                ) + $ids['apns'],
            );
        }

        private function save_ids( $which, array $ids )
        {
            $all           = get_option( $this->names['apple'], array() );
            $all           = is_array( $all ) ? $all : array();
            $all[ $which ] = $ids;
            if ( ! array_filter( $ids ) ) {
                unset( $all[ $which ] );
            }
            update_option( $this->names['apple'], $all, false );
        }

        private static function store_token( $pem, $key_id, $issuer_id )
        {
            $now = time();
            return self::jwt( $pem, $key_id, array( 'iss' => (string) $issuer_id, 'iat' => $now, 'exp' => $now + 15 * MINUTE_IN_SECONDS, 'aud' => 'appstoreconnect-v1' ) );
        }

        private static function ask_apple( $path, $jwt, $add = null )
        {
            $args = array(
                'timeout' => 15,
                'headers' => array( 'Authorization' => 'Bearer ' . $jwt ),
            );
            if ( null !== $add ) {
                $args['headers']['Content-Type'] = 'application/json';
                $args['body']                    = wp_json_encode( array( 'data' => $add ) );
            }
            $response = WordPlus_SDK::remote( null === $add ? 'GET' : 'POST', self::APPLE_API . $path, $args, array( 'service' => 'apple', 'part' => 'app-builder', 'credentials' => 'live', 'does' => null === $add ? 'read' : 'change' ) );
            if ( is_wp_error( $response ) ) {
                return new WP_Error( 'apple_unreachable', __( 'The site could not reach Apple. Try again in a moment.', 'wordplus-sdk' ) );
            }
            $code  = (int) wp_remote_retrieve_response_code( $response );
            $error = $code >= 400 ? json_decode( (string) wp_remote_retrieve_body( $response ), true )['errors'][0] ?? array() : array();
            if ( false !== strpos( (string) ( $error['code'] ?? '' ), 'AGREEMENT' ) ) {
                return self::problem( __( 'Apple waits for an agreement. The Account Holder of your team has to accept it at developer.apple.com and in App Store Connect, under Business.', 'wordplus-sdk' ) );
            }
            if ( 403 === $code && null !== $add ) {
                return self::problem( __( 'This App Store Connect key may not add devices. Connect a key with Admin access.', 'wordplus-sdk' ) );
            }
            if ( 401 === $code || 403 === $code ) {
                return new WP_Error( 'apple_refused', __( 'Apple did not accept this key. Check the Key ID, the Issuer ID and the key file.', 'wordplus-sdk' ) );
            }
            if ( null !== $add && in_array( $code, array( 400, 409, 422 ), true ) ) {
                $said = sanitize_text_field( is_string( $error['detail'] ?? null ) ? $error['detail'] : '' );
                /* translators: %s: the reason Apple gave, in English */
                return self::problem( '' === $said ? __( 'Apple did not add this device. Check the UDID.', 'wordplus-sdk' ) : sprintf( __( 'Apple did not add this device: %s', 'wordplus-sdk' ), $said ) );
            }
            if ( 200 !== $code && 201 !== $code ) {
                /* translators: %d: the HTTP status Apple answered with */
                return self::problem( sprintf( __( 'Apple answered with an error (%d). Try again later.', 'wordplus-sdk' ), $code ) );
            }
            $answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            return is_array( $answer ) ? $answer : array();
        }

        public function check_ids()
        {
            $key = $this->can() ? $this->credentials() : null;
            if ( null === $key ) {
                return self::problem( __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) );
            }
            $saved = $this->saved();
            $ids   = array_values( array_unique( array_filter( array( $saved['dev_identifier'], $saved['identifier'] ) ) ) );
            if ( ! $ids ) {
                return array( 'ids' => array(), 'store' => null );
            }
            $jwt        = self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] );
            $all        = $ids;
            $extensions = array();
            foreach ( $ids as $id ) {
                $extensions[ $id ] = self::extension_ids( $id, $saved, $id === $saved['dev_identifier'] && $id !== $saved['identifier'] );
                $all               = array_merge( $all, array_values( $extensions[ $id ] ) );
            }
            $answer = self::ask_apple( 'bundleIds?limit=200&include=bundleIdCapabilities&limit%5BbundleIdCapabilities%5D=50&filter%5Bidentifier%5D=' . rawurlencode( implode( ',', $all ) ), $jwt );
            if ( is_wp_error( $answer ) ) {
                return $answer;
            }
            $capabilities = array();
            foreach ( (array) ( $answer['included'] ?? array() ) as $item ) {
                if ( 'bundleIdCapabilities' === ( $item['type'] ?? '' ) ) {
                    $capabilities[ (string) ( $item['id'] ?? '' ) ] = (string) ( $item['attributes']['capabilityType'] ?? '' );
                }
            }
            $registered = array();
            foreach ( (array) ( $answer['data'] ?? array() ) as $item ) {
                $has = array();
                foreach ( (array) ( $item['relationships']['bundleIdCapabilities']['data'] ?? array() ) as $reference ) {
                    $has[] = $capabilities[ (string) ( $reference['id'] ?? '' ) ] ?? '';
                }
                $registered[ strtolower( (string) ( $item['attributes']['identifier'] ?? '' ) ) ] = array(
                    'name' => sanitize_text_field( (string) ( $item['attributes']['name'] ?? '' ) ),
                    'has'  => $has,
                );
            }
            $out   = array();
            $needs = $this->capabilities();
            foreach ( $ids as $id ) {
                $found      = $registered[ strtolower( $id ) ] ?? null;
                $out[ $id ] = array(
                    'registered' => null !== $found,
                    'name'       => $found['name'] ?? '',
                    'push'       => in_array( 'PUSH_NOTIFICATIONS', $found['has'] ?? array(), true ),
                    'links'      => in_array( 'ASSOCIATED_DOMAINS', $found['has'] ?? array(), true ),
                    'needs'      => $needs['app'],
                );
                foreach ( self::EXTENSIONS as $extension ) {
                    $out[ $id ][ $extension ] = isset( $registered[ strtolower( $extensions[ $id ][ $extension ] ) ] );
                }
                $missing = array();
                foreach ( $needs as $kind => $types ) {
                    $of   = 'app' === $kind ? $id : $extensions[ $id ][ $kind ];
                    $has  = $registered[ strtolower( $of ) ]['has'] ?? null;
                    $lack = null === $has ? array() : array_values( array_diff( $types, $has ) );
                    if ( $lack ) {
                        $missing[ $kind ] = $lack;
                    }
                }
                if ( $missing ) {
                    $out[ $id ]['missing'] = $missing;
                }
                if ( $extensions[ $id ] !== self::extension_ids( $id, array(), false ) ) {
                    $out[ $id ]['extensions'] = $extensions[ $id ];
                }
            }
            $store = null;
            if ( '' !== $saved['identifier'] ) {
                $apps = self::ask_apple( 'apps?limit=20&fields%5Bapps%5D=name,bundleId&filter%5BbundleId%5D=' . rawurlencode( $saved['identifier'] ), $jwt );
                if ( is_wp_error( $apps ) ) {
                    return $apps;
                }
                foreach ( (array) ( $apps['data'] ?? array() ) as $app ) {
                    if ( strtolower( $saved['identifier'] ) === strtolower( (string) ( $app['attributes']['bundleId'] ?? '' ) ) ) {
                        $store = array( 'id' => preg_replace( '/\D/', '', (string) ( $app['id'] ?? '' ) ), 'name' => sanitize_text_field( (string) ( $app['attributes']['name'] ?? '' ) ) );
                    }
                }
            }
            return array( 'ids' => $out, 'store' => $store );
        }

        public function apple_identifiers( array $resource_ids )
        {
            $key = $this->can() ? $this->credentials() : null;
            if ( null === $key ) {
                return self::problem( __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) );
            }
            $ids = array_slice( array_values( array_unique( preg_grep( '/^[A-Za-z0-9]{1,40}$/D', array_map( 'strval', array_filter( $resource_ids, 'is_scalar' ) ) ) ) ), 0, 50 );
            if ( ! $ids ) {
                return array();
            }
            $answer = self::ask_apple( 'bundleIds?limit=200&fields%5BbundleIds%5D=identifier&filter%5Bid%5D=' . rawurlencode( implode( ',', $ids ) ), self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] ) );
            if ( is_wp_error( $answer ) ) {
                return $answer;
            }
            $out = array();
            foreach ( (array) ( $answer['data'] ?? array() ) as $item ) {
                $id         = (string) ( $item['id'] ?? '' );
                $identifier = (string) ( $item['attributes']['identifier'] ?? '' );
                if ( in_array( $id, $ids, true ) && preg_match( '/^[A-Za-z0-9.*-]{1,155}$/D', $identifier ) ) {
                    $out[ $id ] = $identifier;
                }
            }
            return $out;
        }

        public function adopt( array $data )
        {
            $answer = array( 'adopted' => array(), 'kept' => array(), 'refused' => array() );
            $names = array( 'ios', 'android', 'app', 'app_icon', 'app_splash', 'notification_icon', 'login_logo', 'login_logo_dark', 'app_store_connect', 'apns', 'keystore', 'firebase', 'service', 'firebase_dev', 'service_dev', 'screenshots' );
            foreach ( array_merge( array_intersect( $names, array_keys( $data ) ), array_diff( array_keys( $data ), $names ) ) as $name ) {
                $kept = 'ios' === $name ? get_option( $this->names['ios'] ) : null;
                if ( $kept && is_array( $kept ) ) {
                    $filled = false;
                    $given  = is_array( $data['ios'] ) ? array_filter( $data['ios'], 'is_scalar' ) : array();
                    foreach ( array_intersect_key( $given, array( 'identifier' => 1, 'dev_identifier' => 1 ) ) + $given as $key => $value ) {
                        if ( '' === (string) $value || '' !== (string) ( $kept[ $key ] ?? '' ) ) {
                            continue;
                        }
                        $next = $this->draft( array( $key => (string) $value ) + $kept );
                        if ( is_wp_error( $next ) || '' === (string) ( $next[ $key ] ?? '' ) ) {
                            $answer['refused'][ 'ios.' . $key ] = is_wp_error( $next ) ? $next->get_error_message() : __( 'The app does not take this value.', 'wordplus-sdk' );
                            continue;
                        }
                        $kept   = $next;
                        $filled = true;
                    }
                    if ( $filled ) {
                        update_option( $this->names['ios'], $kept, false );
                        $answer['adopted'][] = 'ios';
                    } else {
                        $answer['kept'][] = 'ios';
                    }
                    continue;
                }
                if ( 'app' === $name ) {
                    $taken = get_option( $this->names['app'] ) ? array() : array_intersect_key( (array) $data['app'], self::APP );
                    foreach ( array_diff_key( (array) $data['app'], self::APP ) + $taken as $key => $value ) {
                        $value = isset( self::APP[ $key ] ) && ! in_array( $key, self::LOGOS, true ) ? self::app_value( $key, $value ) : null;
                        if ( null === $value ) {
                            unset( $taken[ $key ] );
                            $answer['refused'][ 'app.' . $key ] = __( 'The app does not take this value.', 'wordplus-sdk' );
                        } else {
                            $taken[ $key ] = $value;
                        }
                    }
                    if ( get_option( $this->names['app'] ) ) {
                        $answer['kept'][] = 'app';
                    } elseif ( $taken ) {
                        update_option( $this->names['app'], $taken, false );
                        $answer['adopted'][] = 'app';
                    }
                    continue;
                }
                $done = in_array( $name, $names, true ) ? $this->adopt_one( $name, $data[ $name ] ) : self::problem( __( 'This is not something the app builder keeps.', 'wordplus-sdk' ) );
                if ( true === $done ) {
                    $answer['adopted'][] = $name;
                } elseif ( 'kept' === $done ) {
                    $answer['kept'][] = $name;
                } else {
                    $answer['refused'][ $name ] = is_wp_error( $done ) ? $done->get_error_message() : __( 'This could not be saved.', 'wordplus-sdk' );
                }
            }
            return $answer;
        }

        private function adopt_one( $name, $value )
        {
            $fields = is_array( $value ) ? array_map( 'strval', array_filter( $value, 'is_scalar' ) ) : array();
            switch ( $name ) {
                case 'ios':
                    if ( get_option( $this->names['ios'] ) ) {
                        return 'kept';
                    }
                    $draft = $this->draft( $fields );
                    if ( is_wp_error( $draft ) ) {
                        return $draft;
                    }
                    update_option( $this->names['ios'], $draft, false );
                    return true;
                case 'app_icon':
                case 'app_splash':
                    if ( '' !== $this->artwork_of( $name ) ) {
                        return 'kept';
                    }
                    $image = is_string( $value ) && '' !== $value && strlen( $value ) <= 8 * MB_IN_BYTES ? getimagesizefromstring( $value ) : false;
                    $size  = self::ARTWORK[ $name ];
                    if ( ! $image || IMAGETYPE_PNG !== $image[2] || $size !== $image[0] || $size !== $image[1] ) {
                        return self::problem( __( 'Check the PNG dimensions and file size. Each image can be up to 8 MB.', 'wordplus-sdk' ) );
                    }
                    update_option( $this->names['ios'] . '_' . $name, base64_encode( $value ), false );
                    return true;
                case 'login_logo':
                case 'login_logo_dark':
                    return $this->picture( $name ) ? 'kept' : $this->keep_logo( $name, is_array( $value ) ? (string) ( $value['bytes'] ?? '' ) : '' );
                case 'screenshots':
                    if ( get_option( $this->names['screenshots'] ) ) {
                        return 'kept';
                    }
                    $clean = self::screenshot_choices( $value );
                    if ( ! $clean ) {
                        return self::problem( __( 'These screenshot choices cannot be used.', 'wordplus-sdk' ) );
                    }
                    update_option( $this->names['screenshots'], $clean, false );
                    return true;
                case 'app_store_connect':
                    if ( null !== $this->credentials() ) {
                        return 'kept';
                    }
                    $key_id = $fields['key_id'] ?? '';
                    $issuer = strtolower( $fields['issuer_id'] ?? '' );
                    $pem    = $fields['pem'] ?? '';
                    if ( ! preg_match( self::KEY_ID, $key_id ) || ! preg_match( self::ISSUER, $issuer ) || '' === self::store_token( $pem, $key_id, $issuer ) ) {
                        return self::problem( __( 'This App Store Connect key cannot be used. Connect it again on the iOS tab.', 'wordplus-sdk' ) );
                    }
                    if ( ! $this->secrets()->set( $this->names['secrets'], 'app-store-connect', $pem, 'app-builder' ) ) {
                        return self::problem( __( 'The key could not be saved.', 'wordplus-sdk' ) );
                    }
                    $this->save_ids( 'asc', array( 'key_id' => $key_id, 'issuer_id' => $issuer, 'unchecked' => '1' ) );
                    return true;
                case 'apns':
                    if ( '' !== $this->apple()['apns']['key_id'] && $this->secrets()->has( $this->names['secrets'], 'apns' ) ) {
                        return 'kept';
                    }
                    $key_id = $fields['key_id'] ?? '';
                    $pem    = $fields['pem'] ?? '';
                    if ( ! preg_match( self::KEY_ID, $key_id ) || '' === self::jwt( $pem, $key_id, array( 'iss' => 'AAAAAAAAAA', 'iat' => time() ) ) ) {
                        return self::problem( __( 'This push notification key cannot be used. Add it again on the iOS tab.', 'wordplus-sdk' ) );
                    }
                    if ( ! $this->secrets()->set( $this->names['secrets'], 'apns', $pem, 'app-builder' ) ) {
                        return self::problem( __( 'The key could not be saved.', 'wordplus-sdk' ) );
                    }
                    $this->save_ids( 'apns', array( 'key_id' => $key_id ) );
                    delete_transient( $this->names['push_token'] );
                    return true;
            }
            return $this->android->adopt( $name, $value );
        }

        private function check_adopted_apple()
        {
            $all = get_option( $this->names['apple'], array() );
            $key = is_array( $all ) && ! empty( $all['asc']['unchecked'] ) ? $this->credentials() : null;
            if ( null === $key ) {
                return;
            }
            $answer = self::ask_apple( 'apps?limit=1', self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] ) );
            if ( is_wp_error( $answer ) && 'apple_refused' !== $answer->get_error_code() ) {
                return;
            }
            unset( $all['asc']['unchecked'] );
            if ( is_wp_error( $answer ) ) {
                $all['asc']['problem'] = $answer->get_error_message();
            }
            update_option( $this->names['apple'], $all, false );
        }

        public function iphones()
        {
            $key = $this->can() ? $this->credentials() : null;
            if ( null === $key ) {
                return self::problem( __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) );
            }
            $answer = self::ask_apple( 'devices?limit=200&sort=name&filter%5Bplatform%5D=IOS&fields%5Bdevices%5D=name,udid,model,deviceClass,status', self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] ) );
            if ( is_wp_error( $answer ) ) {
                return $answer;
            }
            $rows = array();
            foreach ( (array) ( $answer['data'] ?? array() ) as $item ) {
                $phone = array_map( 'sanitize_text_field', array_filter( (array) ( $item['attributes'] ?? array() ), 'is_string' ) ) + array( 'name' => '', 'udid' => '', 'model' => '', 'deviceClass' => '', 'status' => '' );
                if ( in_array( $phone['deviceClass'], array( 'IPHONE', 'IPAD', 'IPOD' ), true ) ) {
                    $rows[] = array( 'name' => $phone['name'], 'udid' => $phone['udid'], 'model' => $phone['model'], 'status' => strtolower( $phone['status'] ) );
                }
            }
            return $rows;
        }

        public function add_iphone( $name, $udid )
        {
            $key = $this->can() ? $this->credentials() : null;
            if ( null === $key ) {
                return self::problem( __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) );
            }
            $name = trim( (string) $name );
            $udid = strtoupper( trim( (string) $udid ) );
            if ( '' === $name || mb_strlen( $name ) > 50 ) {
                return self::problem( __( 'Enter a name for the device.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( self::UDID, $udid ) ) {
                return self::problem( __( 'This is not a UDID. It looks like 00008110-001A2B3C4D5E6F7A, or 40 letters and digits on an older iPhone or iPad.', 'wordplus-sdk' ) );
            }
            $added = self::ask_apple( 'devices', self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] ), array(
                'type'       => 'devices',
                'attributes' => array( 'name' => $name, 'platform' => 'IOS', 'udid' => 40 === strlen( $udid ) ? strtolower( $udid ) : $udid ),
            ) );
            return is_wp_error( $added ) ? $added : $this->iphones();
        }

        private function devices()
        {
            $given = $this->host['devices'] ?? null;
            if ( is_array( $given ) && is_callable( $given['list'] ?? null ) && is_callable( $given['sign_out'] ?? null ) ) {
                return array( 'list' => $given['list'], 'sign_out' => $given['sign_out'], 'search' => ! empty( $given['search'] ) );
            }
            return self::POLY === $this->host['product'] && $this->sdk && null !== $this->sdk->phones() ? array( 'list' => null, 'sign_out' => null, 'search' => true ) : null;
        }

        private static function device_page( $answer )
        {
            $answer = is_array( $answer ) ? $answer : array();
            $rows   = array();
            foreach ( array_slice( (array) ( $answer['rows'] ?? array() ), 0, 100 ) as $row ) {
                if ( ! is_array( $row ) || ! is_scalar( $row['device'] ?? null ) || '' === (string) $row['device'] ) {
                    continue;
                }
                $rows[] = array(
                    'device'    => sanitize_text_field( (string) $row['device'] ),
                    'name'      => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
                    'avatar'    => esc_url_raw( (string) ( $row['avatar'] ?? '' ) ),
                    'url'       => esc_url_raw( (string) ( $row['url'] ?? '' ) ),
                    'app'       => sanitize_text_field( (string) ( $row['app'] ?? '' ) ),
                    'platform'  => 'android' === ( $row['platform'] ?? '' ) ? 'android' : 'ios',
                    'model'     => sanitize_text_field( (string) ( $row['model'] ?? '' ) ),
                    'user'      => max( 0, (int) ( $row['user'] ?? 0 ) ),
                    'os'        => sanitize_text_field( (string) ( $row['os'] ?? '' ) ),
                    'simulator' => ! empty( $row['simulator'] ),
                    'version'   => sanitize_text_field( (string) ( $row['version'] ?? '' ) ),
                    'push'      => ! empty( $row['push'] ),
                    'calls'     => ! empty( $row['calls'] ),
                    'used'      => max( 0, (int) ( $row['used'] ?? 0 ) ),
                    'revision'  => max( 0, (int) ( $row['revision'] ?? 0 ) ),
                    'outdated'  => ! empty( $row['outdated'] ),
                );
            }
            $pages = max( 1, (int) ( $answer['pages'] ?? 1 ) );
            return array(
                'rows'  => $rows,
                'total' => max( count( $rows ), (int) ( $answer['total'] ?? 0 ) ),
                'page'  => min( $pages, max( 1, (int) ( $answer['page'] ?? 1 ) ) ),
                'pages' => $pages,
            );
        }

        public function phones( $page = 1, $search = '' )
        {
            $devices = $this->can() ? $this->devices() : null;
            if ( $devices && $devices['list'] ) {
                return self::device_page( call_user_func( $devices['list'], array(
                    'page'   => max( 1, (int) $page ),
                    'search' => $devices['search'] ? sanitize_text_field( (string) $search ) : '',
                ) ) );
            }
            $phones = $devices ? $this->sdk->phones() : null;
            $search = sanitize_text_field( (string) $search );
            $total  = $phones ? $phones->table()->count( $search ) : 0;
            $pages  = max( 1, (int) ceil( $total / self::PHONES ) );
            $page   = max( 1, min( (int) $page, $pages ) );
            $rows   = array();
            foreach ( $total ? $phones->table()->recent( self::PHONES, ( $page - 1 ) * self::PHONES, $search ) : array() as $row ) {
                $user   = get_userdata( $row['user_id'] );
                $rows[] = array(
                    'device'   => $row['device'],
                    'name'     => $user ? wp_specialchars_decode( $user->display_name, ENT_QUOTES ) : '',
                    'avatar'   => $user ? (string) get_avatar_url( $row['user_id'], array( 'size' => 40 ) ) : '',
                    'url'      => $user ? (string) get_edit_user_link( $row['user_id'] ) : '',
                    'app'      => $row['app'],
                    'platform' => $row['platform'],
                    'user'     => (int) $row['user_id'],
                    'push'     => '' !== $row['push_token'],
                    'calls'    => '' !== $row['voip_token'],
                    'used'     => (int) strtotime( $row['used'] . ' UTC' ),
                );
            }
            return array( 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages );
        }

        public function sign_out_phone( $device )
        {
            $devices = $this->can() ? $this->devices() : null;
            if ( $devices && $devices['sign_out'] ) {
                $done = call_user_func( $devices['sign_out'], (string) $device );
                return true === $done || is_wp_error( $done ) ? $done : self::problem( __( 'This phone is not signed in any more. Refresh the page.', 'wordplus-sdk' ) );
            }
            $phones = $devices ? $this->sdk->phones() : null;
            if ( ! $phones || ! $phones->sign_out( $device ) ) {
                return self::problem( __( 'This phone is not signed in any more. Refresh the page.', 'wordplus-sdk' ) );
            }
            return true;
        }

        public function connect( $key_id, $issuer_id, $pem )
        {
            if ( ! $this->can() ) {
                return self::problem( __( 'You cannot change the App Store Connect key.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( self::KEY_ID, (string) $key_id ) ) {
                return self::problem( __( 'Enter the ten characters of your App Store Connect Key ID.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( self::ISSUER, (string) $issuer_id ) ) {
                return self::problem( __( 'Check the Issuer ID from App Store Connect.', 'wordplus-sdk' ) );
            }
            $jwt = self::store_token( $pem, $key_id, $issuer_id );
            if ( '' === $jwt ) {
                return self::problem( __( 'Choose the .p8 key file you downloaded from App Store Connect.', 'wordplus-sdk' ) );
            }
            $answer = self::ask_apple( 'apps?limit=1', $jwt );
            if ( is_wp_error( $answer ) ) {
                return $answer;
            }
            if ( ! $this->secrets()->set( $this->names['secrets'], 'app-store-connect', (string) $pem, 'app-builder' ) ) {
                return self::problem( __( 'The key could not be saved.', 'wordplus-sdk' ) );
            }
            $this->save_ids( 'asc', array( 'key_id' => (string) $key_id, 'issuer_id' => strtolower( (string) $issuer_id ) ) );
            return $this->keys();
        }

        public function disconnect()
        {
            if ( ! $this->can() ) {
                return self::problem( __( 'You cannot change the App Store Connect key.', 'wordplus-sdk' ) );
            }
            $this->secrets()->remove( $this->names['secrets'], 'app-store-connect' );
            $this->save_ids( 'asc', array() );
            return $this->keys();
        }

        public function save_push_key( $key_id, $pem )
        {
            if ( ! $this->can() ) {
                return self::problem( __( 'You cannot change the push notification key.', 'wordplus-sdk' ) );
            }
            $team = $this->team();
            if ( '' === $team ) {
                return self::problem( __( 'Save your Team ID first.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( self::KEY_ID, (string) $key_id ) ) {
                return self::problem( __( 'Enter the ten characters of the push notification Key ID.', 'wordplus-sdk' ) );
            }
            if ( '' === self::jwt( $pem, $key_id, array( 'iss' => $team, 'iat' => time() ) ) ) {
                return self::problem( __( 'Choose the .p8 key file you downloaded for Apple Push Notifications.', 'wordplus-sdk' ) );
            }
            if ( ! $this->secrets()->set( $this->names['secrets'], 'apns', (string) $pem, 'app-builder' ) ) {
                return self::problem( __( 'The key could not be saved.', 'wordplus-sdk' ) );
            }
            $this->save_ids( 'apns', array( 'key_id' => (string) $key_id ) );
            delete_transient( $this->names['push_token'] );
            delete_option( $this->names['push_refused'] );
            return $this->keys();
        }

        public function fcm( $package = '' )
        {
            return $this->android->fcm( $package );
        }

        public static function push_refused( array $reasons, $platform = 'ios' )
        {
            self::poly()->push_refusal( $reasons, $platform );
        }

        public function push_refusal( array $reasons, $platform = 'ios', $package = '' )
        {
            if ( 'android' === $platform ) {
                $this->android->refused( $reasons, $package );
                return;
            }
            $reasons = array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_filter( $reasons, 'is_string' ) ) ) ) ), 0, 5 );
            if ( $reasons ) {
                update_option( $this->names['push_refused'], array( 'reasons' => $reasons, 'at' => time() ), false );
            }
        }

        public function remove_push_key()
        {
            if ( ! $this->can() ) {
                return self::problem( __( 'You cannot change the push notification key.', 'wordplus-sdk' ) );
            }
            $this->secrets()->remove( $this->names['secrets'], 'apns' );
            $this->save_ids( 'apns', array() );
            delete_transient( $this->names['push_token'] );
            delete_option( $this->names['push_refused'] );
            return $this->keys();
        }

        private function team()
        {
            $saved = get_option( $this->names['ios'], array() );
            $team  = is_array( $saved ) && is_string( $saved['team_id'] ?? null ) ? $saved['team_id'] : '';
            return preg_match( '/^[A-Z0-9]{10}$/D', $team ) ? $team : '';
        }

        public function push_token()
        {
            $key_id = $this->apple()['apns']['key_id'];
            $team   = $this->team();
            if ( '' === $key_id || '' === $team ) {
                return '';
            }
            $for  = hash( 'sha256', $key_id . '|' . $team );
            $kept = get_transient( $this->names['push_token'] );
            if ( is_array( $kept ) && ( $kept['for'] ?? '' ) === $for && (int) ( $kept['at'] ?? 0 ) > time() - self::TOKEN_LIFE && is_string( $kept['jwt'] ?? null ) ) {
                return $kept['jwt'];
            }
            $pem = $this->secrets()->get( $this->names['secrets'], 'apns' );
            $now = time();
            $jwt = '' === $pem ? '' : self::jwt( $pem, $key_id, array( 'iss' => $team, 'iat' => $now ) );
            if ( '' !== $jwt ) {
                set_transient( $this->names['push_token'], array( 'for' => $for, 'at' => $now, 'jwt' => $jwt ), self::TOKEN_LIFE );
            }
            return $jwt;
        }

        public function settings( array $fields, $partial = false )
        {
            $defaults = array( 'app_name' => '', 'identifier' => '', 'team_id' => '', 'mkt_version' => '1.0', 'version' => '1' );
            $values   = array_map( 'sanitize_text_field', array_intersect_key( $fields, $defaults ) + $defaults );
            if ( ( ! $partial && '' === $values['app_name'] ) || strlen( $values['app_name'] ) > 60 || false !== strpos( $values['app_name'], '$' ) ) {
                return self::problem( __( 'Enter a short name for the app.', 'wordplus-sdk' ) );
            }
            if ( ( ! $partial || '' !== $values['identifier'] ) && ( ! preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD', $values['identifier'] )
                || 'cloud.wordplus.community' === strtolower( $values['identifier'] ) ) ) {
                return self::problem( __( 'Enter your own bundle ID, such as org.example.community.', 'wordplus-sdk' ) );
            }
            if ( strlen( $values['identifier'] ) > 50 ) {
                return self::problem( __( 'Use a bundle ID of at most 50 characters.', 'wordplus-sdk' ) );
            }
            if ( ( ! $partial || '' !== $values['team_id'] ) && ! preg_match( '/^[A-Z0-9]{10}$/D', $values['team_id'] ) ) {
                return self::problem( __( 'Enter the ten characters of your Apple Team ID.', 'wordplus-sdk' ) );
            }
            if ( ! preg_match( '/^\d{1,4}(\.\d{1,3}){1,2}$/D', $values['mkt_version'] ) || ! preg_match( '/^[1-9]\d{0,8}$/D', $values['version'] ) ) {
                return self::problem( __( 'Enter a version such as 1.0 and a positive build number.', 'wordplus-sdk' ) );
            }

            return $values;
        }

        public function draft( array $fields )
        {
            $values = $this->settings( $fields, true );
            if ( is_wp_error( $values ) ) {
                return $values;
            }
            $dev = $this->settings( array(
                'identifier' => $fields['dev_identifier'] ?? '',
                'app_name'   => $fields['dev_app_name'] ?? '',
            ), true );
            if ( is_wp_error( $dev ) ) {
                return $dev;
            }
            $values += array(
                'dev_identifier' => $dev['identifier'],
                'dev_app_name'   => $dev['app_name'],
            );
            foreach ( array( '' => 'identifier', 'dev_' => 'dev_identifier' ) as $prefix => $app ) {
                foreach ( array( 'notification', 'broadcast' ) as $kind ) {
                    $field = sanitize_text_field( (string) ( $fields[ $prefix . $kind . '_identifier' ] ?? '' ) );
                    if ( '' !== $field && ( '' === $values[ $app ] || strlen( $field ) > 155 || ! preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD', $field ) || 0 !== stripos( $field, $values[ $app ] . '.' ) ) ) {
                        return self::problem( __( 'The App ID of an extension starts with the App ID of its app and a dot, such as org.example.community.notifications.', 'wordplus-sdk' ) );
                    }
                    if ( '' !== $field || isset( $fields[ $prefix . $kind . '_identifier' ] ) ) {
                        $values[ $prefix . $kind . '_identifier' ] = $field;
                    }
                }
            }
            return $values;
        }

        private function saved()
        {
            $old = get_option( $this->names['ios'], array() );
            $defaults = array(
                'app_name'                    => get_bloginfo( 'name' ),
                'identifier'                  => '',
                'team_id'                     => '',
                'dev_app_name'                => $old['app_name'] ?? get_bloginfo( 'name' ),
                'dev_identifier'              => $old['identifier'] ?? '',
                'mkt_version'                 => '1.0',
                'version'                     => '1',
                'notification_identifier'     => '',
                'broadcast_identifier'        => '',
                'dev_notification_identifier' => '',
                'dev_broadcast_identifier'    => '',
            );
            $values = array_intersect_key( $old, $defaults ) + $defaults;
            foreach ( array( 'app_name', 'dev_app_name' ) as $name ) {
                $values[ $name ] = wp_specialchars_decode( (string) $values[ $name ], ENT_QUOTES );
            }
            return $values;
        }

        private static function extension_ids( $app, array $values, $dev )
        {
            $ids = array();
            foreach ( array( 'notifications' => 'notification', 'broadcast' => 'broadcast' ) as $extension => $kind ) {
                $typed               = (string) ( $values[ ( $dev ? 'dev_' : '' ) . $kind . '_identifier' ] ?? '' );
                $ids[ $extension ] = '' !== $typed && 0 === stripos( $typed, $app . '.' ) ? $typed : $app . '.' . $extension;
            }
            return $ids;
        }

        private function capabilities()
        {
            $listed = $this->host['ios_capabilities'] ?? null;
            $listed = is_array( $listed ) ? $listed : array( 'app' => array( 'PUSH_NOTIFICATIONS', 'ASSOCIATED_DOMAINS' ) );
            $out    = array();
            foreach ( array( 'app', 'notifications', 'broadcast' ) as $kind ) {
                if ( isset( $listed[ $kind ] ) ) {
                    $out[ $kind ] = array_values( preg_grep( '/^[A-Z][A-Z0-9_]{2,60}$/D', array_filter( (array) $listed[ $kind ], 'is_string' ) ) );
                }
            }
            return $out + array( 'app' => array() );
        }

        public function request( array $fields, $type, array $credentials, $icon, $splash )
        {
            $values = $this->settings( $fields );
            if ( is_wp_error( $values ) ) {
                return $values;
            }
            $licence = $this->connection();
            if ( ! $this->can() || ! $licence ) {
                return self::problem( __( 'Connect this site to WordPlus Cloud before building an app.', 'wordplus-sdk' ) );
            }
            if ( ! $this->can_build() ) {
                return self::problem( self::paid_notice() );
            }
            if ( ! in_array( $type, array( 'development', 'production' ), true ) || ! $icon || ! $splash
                || ! preg_match( self::KEY_ID, $credentials['keyID'] ?? '' )
                || ! preg_match( self::ISSUER, $credentials['issuerID'] ?? '' )
                || empty( $credentials['apiKey'] ) ) {
                return self::problem( __( 'Check the App Store Connect details, API key and both images.', 'wordplus-sdk' ) );
            }

            $blocked = $this->blocked( 'ios', $type );
            if ( '' !== $blocked ) {
                return self::problem( $blocked );
            }
            if ( 'production' === $type ) {
                $values = $this->store_numbers( $values );
            }

            $id         = $values['identifier'];
            $extensions = self::extension_ids( $id, $fields, false );
            unset( $values['identifier'] );
            $info = $values + array(
                'bundle'              => array( 'identifier' => $id, 'name' => $values['app_name'] ),
                'notification_bundle' => array( 'identifier' => $extensions['notifications'] ),
            );
            if ( isset( $this->capabilities()['broadcast'] ) ) {
                $info['broadcast_bundle'] = array( 'identifier' => $extensions['broadcast'] );
            }
            $asked = $this->ask( $licence, 'ios', $type, $info + array(
                'credentials' => $credentials,
                'app_icon'    => '',
                'app_splash'  => '',
            ), array( 'app_icon' => $icon, 'app_splash' => $splash ) );
            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            $number  = $asked['id'];
            $build   = array( 'id' => $number, 'type' => $type, 'identifier' => $id );
            $history = $this->ios_history();
            array_unshift( $history, $build + array_intersect_key( $values, array_flip( array( 'app_name', 'version', 'mkt_version' ) ) ) + array( 'at' => time() ) + $asked );
            update_option( $this->names['history'], array_slice( $history, 0, 25 ), false );
            update_option( $this->names['last'], $build, false );
            return $number;
        }

        private function next_version( $used )
        {
            $saved = $this->saved();
            $next  = min( 999999999, max( (int) $saved['version'], (int) $used + 1 ) );
            $saved['version'] = (string) $next;
            update_option( $this->names['ios'], $saved, false );
            return $saved['version'];
        }

        private function ios_history()
        {
            $last    = get_option( $this->names['last'], array() );
            $history = get_option( $this->names['history'], empty( $last['id'] ) ? array() : array( $last ) );
            return array_values( array_filter( (array) $history, 'is_array' ) );
        }

        private function history()
        {
            $builds = array();
            foreach ( $this->ios_history() as $build ) {
                $builds[] = $build + array( 'platform' => 'ios' );
            }
            foreach ( $this->android->builds() as $build ) {
                $builds[] = $build + array( 'platform' => 'android' );
            }
            usort( $builds, static function ( $one, $two ) {
                return (int) ( $two['id'] ?? 0 ) <=> (int) ( $one['id'] ?? 0 );
            } );
            return $builds;
        }

        private function build( $id )
        {
            foreach ( array_merge( $this->history(), $this->old_builds() ) as $build ) {
                if ( (int) $id === (int) ( $build['id'] ?? 0 ) ) {
                    return $build;
                }
            }
            return null;
        }

        private function old( $what, array $args, $default = null )
        {
            $callable = $this->host['old_builds'][ $what ] ?? null;
            return is_array( $this->host['old_builds'] ?? null ) && is_callable( $callable ) ? call_user_func_array( $callable, $args ) : $default;
        }

        private function old_builds()
        {
            $rows = array();
            foreach ( (array) $this->old( 'list', array(), array() ) as $row ) {
                $id = is_array( $row ) ? (int) ( $row['id'] ?? 0 ) : 0;
                if ( $id <= 0 ) {
                    continue;
                }
                $build = array(
                    'id'          => $id,
                    'platform'    => 'android' === ( $row['platform'] ?? '' ) ? 'android' : 'ios',
                    'type'        => in_array( $row['type'] ?? '', array( 'development', 'production' ), true ) ? $row['type'] : 'development',
                    'identifier'  => sanitize_text_field( (string) ( $row['identifier'] ?? '' ) ),
                    'app_name'    => sanitize_text_field( (string) ( $row['app_name'] ?? '' ) ),
                    'version'     => sanitize_text_field( (string) ( $row['version'] ?? '' ) ),
                    'mkt_version' => sanitize_text_field( (string) ( $row['mkt_version'] ?? '' ) ),
                    'at'          => (int) ( $row['at'] ?? 0 ),
                    'old'         => true,
                );
                $icon = $this->build_icon( $row['icon'] ?? '' );
                if ( '' !== $icon ) {
                    $build['icon'] = $icon;
                }
                $status = sanitize_key( (string) ( $row['status'] ?? '' ) );
                if ( '' !== $status ) {
                    $build['status'] = $status;
                }
                $core = self::core_of( $row['core'] ?? null );
                if ( $core ) {
                    $build['core'] = $core;
                }
                $devices = 'ios' === $build['platform'] && 'development' === $build['type'] ? self::devices_of( $row['devices'] ?? null ) : array();
                if ( $devices ) {
                    $build['devices'] = $devices;
                }
                if ( 'ios' === $build['platform'] && 'production' === $build['type'] && 'built' === ( $build['status'] ?? '' ) ) {
                    $build = $this->old_upload_known( $build, $row['upload'] ?? null );
                }
                $rows[] = $build;
            }
            return $rows;
        }

        public function builds()
        {
            $builds = array_merge( $this->history(), $this->old_builds() );
            usort( $builds, static function ( $one, $two ) {
                return (int) ( $two['id'] ?? 0 ) <=> (int) ( $one['id'] ?? 0 );
            } );
            $latest = array();
            foreach ( $builds as $build ) {
                $core = $build['core'] ?? null;
                if ( is_array( $core ) && empty( $build['old'] ) ) {
                    $at            = $build['platform'] . ':' . $core['channel'];
                    $latest[ $at ] = max( $latest[ $at ] ?? 0, (int) ( $core['latest'] ?? 0 ), (int) $core['revision'] );
                }
            }
            $sent = array();
            foreach ( $builds as $index => $build ) {
                $core   = is_array( $build['core'] ?? null ) ? $build['core'] : null;
                $newest = null === $core ? 0 : max( (int) ( $core['latest'] ?? 0 ), empty( $build['old'] ) ? ( $latest[ $build['platform'] . ':' . $core['channel'] ] ?? 0 ) : 0 );
                $builds[ $index ]['core']     = $core;
                $builds[ $index ]['outdated'] = null !== $core && $core['revision'] > 0 && $core['revision'] < $newest;
                $app = strtolower( (string) ( $build['identifier'] ?? '' ) );
                if ( isset( $sent[ $app ] ) ) {
                    unset( $builds[ $index ]['store'] );
                }
                if ( self::in_testflight( $build ) ) {
                    $sent[ $app ] = true;
                }
            }
            return $builds;
        }

        public function refresh()
        {
            $licence = $this->connection();
            $asked   = 0;
            foreach ( $licence ? $this->history() : array() as $build ) {
                $finished = in_array( $build['status'] ?? '', array( 'built', 'failed' ), true );
                if ( $finished || (int) ( $build['at'] ?? 0 ) < time() - 2 * DAY_IN_SECONDS ) {
                    continue;
                }
                if ( ++$asked > self::REFRESH ) {
                    break;
                }
                $result = $licence->signed_request( 'api/v1/builder/siteBuild', array( 'id' => (int) $build['id'] ) );
                if ( ! is_wp_error( $result ) ) {
                    $this->remember_answer( (int) $build['id'], $result );
                }
            }
            return $this->builds();
        }

        private function remember_answer( $id, array $result )
        {
            $state  = array();
            $status = sanitize_text_field( $result['status'] ?? '' );
            if ( in_array( $status, array( 'built', 'failed' ), true ) ) {
                $state = array( 'status' => $status, 'failure' => sanitize_key( $result['error']['code'] ?? '' ) );
                $error = 'failed' === $status ? self::error_of( $result['error'] ?? null ) : null;
                if ( $error ) {
                    $state['error'] = $error;
                }
            }
            $core = self::core_of( $result['core'] ?? null );
            if ( $core ) {
                $state['core'] = $core;
            }
            if ( $state ) {
                $this->remember( $id, $state );
            }
        }

        public function delete_build( $id )
        {
            $build = $this->can() ? $this->build( $id ) : null;
            if ( null === $build ) {
                return self::problem( __( 'No connected build was found.', 'wordplus-sdk' ) );
            }
            $failed = __( 'The build could not be deleted. Try again in a moment.', 'wordplus-sdk' );
            if ( ! empty( $build['old'] ) ) {
                $done = $this->old( 'delete', array( (int) $id ), null );
                return is_wp_error( $done ) ? $done : ( true === $done ? true : self::problem( $failed ) );
            }
            $licence = $this->connection();
            if ( ! $licence ) {
                return self::problem( __( 'Connect this site to WordPlus Cloud before building an app.', 'wordplus-sdk' ) );
            }
            $result = self::signed( $licence, 'deleteBuild', array( 'id' => (int) $id ) );
            if ( is_wp_error( $result ) ) {
                return self::refusal( $result, $failed );
            }
            if ( empty( $result['deleted'] ) ) {
                return self::problem( $failed );
            }
            $android = 'android' === $build['platform'];
            $option  = $android ? $this->android->history_option() : $this->names['history'];
            wp_cache_delete( $option, 'options' );
            $history = array_values( array_filter( $android ? $this->android->builds() : $this->ios_history(), static function ( $entry ) use ( $id ) {
                return (int) $id !== (int) ( $entry['id'] ?? 0 );
            } ) );
            update_option( $option, $history, false );
            if ( ! $android && (int) $id === (int) ( get_option( $this->names['last'], array() )['id'] ?? 0 ) ) {
                delete_option( $this->names['last'] );
            }
            return true;
        }

        public static function bundle_ids()
        {
            return self::poly()->ios_ids();
        }

        private function ios_ids()
        {
            $saved = get_option( $this->names['ios'], array() );
            $ids   = array_merge( array( $saved['identifier'] ?? '', $saved['dev_identifier'] ?? '' ), array_column( $this->ios_history(), 'identifier' ) );

            return array_values( array_unique( array_filter( array_map( 'strval', $ids ) ) ) );
        }

        public function identity()
        {
            $dev = get_option( $this->names['ios'], array() );
            return array(
                'team_id'      => $this->team_id_of(),
                'ios'          => $this->ios_ids(),
                'android'      => $this->android->package_names(),
                'fingerprints' => $this->android->key_fingerprints(),
                'dev'          => array(
                    'ios'     => (string) ( $dev['dev_identifier'] ?? '' ),
                    'android' => '' !== (string) ( get_option( $this->android->option_name(), array() )['package_name'] ?? '' ) ? $this->android->dev()['package_name'] : '',
                ),
            );
        }

        public static function app_ids()
        {
            $poly = self::poly();
            return array_values( array_unique( array_merge( $poly->ios_ids(), $poly->android->package_names() ) ) );
        }

        public static function team_id()
        {
            return self::poly()->team_id_of();
        }

        private function team_id_of()
        {
            $team = strtoupper( trim( (string) ( $this->saved()['team_id'] ?? '' ) ) );

            return preg_match( '/^[A-Z0-9]{10}$/D', $team ) && 'SIMULATOR1' !== $team ? $team : '';
        }

        public function status( $id = 0 )
        {
            $id      = $id ?: ( $this->history()[0]['id'] ?? 0 );
            $licence = $this->connection();
            if ( ! $this->can() || ! $licence || null === $this->build( $id ) ) {
                return self::problem( __( 'No connected build was found.', 'wordplus-sdk' ) );
            }
            return $licence->signed_request( 'api/v1/builder/siteBuild', array( 'id' => (int) $id ) );
        }

        private function production( $id )
        {
            $build = $this->build( $id );
            return $build && 'ios' === $build['platform'] && 'production' === ( $build['type'] ?? '' ) ? $build : null;
        }

        private static function upload_state( $status )
        {
            return in_array( $status, self::UPLOADS, true ) ? $status : 'not-started';
        }

        private function remember( $id, array $state )
        {
            $android = 'android' === ( $this->build( $id )['platform'] ?? '' );
            $option  = $android ? $this->android->history_option() : $this->names['history'];
            wp_cache_delete( $option, 'options' );
            $history = $before = $android ? $this->android->builds() : $this->ios_history();
            foreach ( $history as $index => $build ) {
                if ( (int) $id === (int) ( $build['id'] ?? 0 ) ) {
                    $history[ $index ] = array_merge( $build, $state );
                }
            }
            if ( $history !== $before ) {
                update_option( $option, $history, false );
            }
        }

        private function remember_icon( $id )
        {
            $icon = $this->build_icon( $this->artwork_of( 'app_icon' ) );
            if ( '' !== $icon ) {
                $this->remember( (int) $id, array( 'icon' => $icon ) );
            }
        }

        private function remember_iphones( $id )
        {
            $phones = $this->iphones();
            if ( is_array( $phones ) ) {
                $phones = array_filter( $phones, static function ( $phone ) {
                    return 'disabled' !== $phone['status'];
                } );
                $this->remember( (int) $id, array( 'devices' => self::devices_of( $phones ) ) );
            }
        }

        private static function devices_of( $list )
        {
            $devices = array();
            foreach ( is_array( $list ) ? $list : array() as $phone ) {
                $udid = is_array( $phone ) ? strtoupper( trim( (string) ( $phone['udid'] ?? '' ) ) ) : '';
                if ( preg_match( self::UDID, $udid ) ) {
                    $devices[] = array(
                        'name'  => sanitize_text_field( (string) ( $phone['name'] ?? '' ) ),
                        'udid'  => $udid,
                        'model' => sanitize_text_field( (string) ( $phone['model'] ?? '' ) ),
                    );
                }
            }
            return array_slice( $devices, 0, 100 );
        }

        private function old_status( $id )
        {
            $result = $this->old( 'status', array( (int) $id ), null );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            if ( ! is_array( $result ) ) {
                return self::problem( __( 'Could not check this build. Check the WordPlus Cloud connection.', 'wordplus-sdk' ) );
            }
            $download = esc_url_raw( (string) ( $result['download'] ?? '' ) );
            return array(
                'status'   => sanitize_key( (string) ( $result['status'] ?? '' ) ),
                'download' => 0 === strpos( $download, admin_url() ) ? $download : '',
                'install'  => self::old_install( $result['install'] ?? '' ),
                'failure'  => sanitize_key( (string) ( $result['failure'] ?? '' ) ),
                'core'     => self::core_of( $result['core'] ?? null ),
            ) + array_filter( array( 'error' => self::error_of( $result['error'] ?? null ) ) );
        }

        private static function old_install( $link ): string
        {
            $link     = is_string( $link ) ? trim( $link ) : '';
            $manifest = 'itms-services://?action=download-manifest&url=';
            $phone    = 0 === strpos( $link, $manifest );
            $url      = $phone ? rawurldecode( substr( $link, strlen( $manifest ) ) ) : $link;
            if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || '' === (string) wp_parse_url( $url, PHP_URL_HOST ) ) {
                return '';
            }
            $url = esc_url_raw( $url, array( 'https' ) );
            return $phone ? $manifest . rawurlencode( $url ) : $url;
        }

        private function old_upload_known( array $build, $listed )
        {
            $kept = get_transient( $this->upload_key( $build['id'] ) );
            $said = in_array( $kept, self::UPLOADS, true ) ? $kept : ( in_array( $listed, self::UPLOADS, true ) ? $listed : '' );
            if ( '' === $said && is_callable( $this->host['old_builds']['upload'] ?? null ) ) {
                $said = 'unknown';
            }
            if ( '' !== $said ) {
                $build['upload'] = $said;
            }
            $store = get_transient( $this->store_key( $build['id'] ) );
            if ( 'uploaded' === $said && is_array( $store ) ) {
                unset( $store['checked_at'] );
                $build['store'] = $store;
            }
            return $build;
        }

        private function old_upload( $what, array $args )
        {
            $result = $this->old( $what, $args, null );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            if ( ! is_array( $result ) ) {
                return self::problem( __( 'Could not check the TestFlight upload. Check the WordPlus Cloud connection.', 'wordplus-sdk' ) );
            }
            $status = self::upload_state( $result['status'] ?? '' );
            set_transient( $this->upload_key( $args[0] ), $status, 30 * DAY_IN_SECONDS );
            return array( 'status' => $status, 'result' => self::upload_text( $result['result'] ?? '' ) );
        }

        private static function upload_text( $result )
        {
            $said = array( $result );
            if ( is_array( $result ) ) {
                $said = array_merge( array_values( array_filter( $result, 'is_int', ARRAY_FILTER_USE_KEY ) ), (array) ( $result['errors'] ?? array() ), array( $result['message'] ?? '' ) );
            }
            $said = array_filter( array_map( 'sanitize_text_field', array_filter( $said, 'is_string' ) ) );
            return mb_substr( implode( ' ', $said ), 0, 2000 );
        }

        public function release( $id, $retry = false )
        {
            $licence = $this->connection();
            $build   = $this->can() ? $this->production( $id ) : null;
            if ( $build && ! empty( $build['old'] ) ) {
                $sent = $this->old_upload( 'release', array( (int) $id, (bool) $retry ) );
                if ( ! is_wp_error( $sent ) || $retry ) {
                    return $sent;
                }
                $upload = $this->upload_status( $id );
                return ! is_wp_error( $upload ) && 'not-started' !== $upload['status'] ? $upload : $sent;
            }
            if ( ! $this->can() || ! $licence || null === $build ) {
                return self::problem( __( 'Only a distribution build of this site can go to TestFlight.', 'wordplus-sdk' ) );
            }
            if ( ! $this->can_build() ) {
                return self::problem( self::paid_notice() );
            }
            $credentials = $this->credentials();
            if ( null === $credentials ) {
                return self::problem( __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) );
            }
            $body = array( 'id' => (int) $id, 'credentials' => $credentials );
            if ( $retry ) {
                $body['retry'] = 1;
            }
            $result = $licence->signed_request( 'api/v1/builder/releaseBuild', $body );
            if ( is_wp_error( $result ) ) {
                return self::refusal( $result, __( 'The upload to TestFlight could not start.', 'wordplus-sdk' ) );
            }
            $status = self::upload_state( $result['upload']['status'] ?? 'in-queue' );
            $this->remember( $id, array( 'upload' => $status ) );
            return array( 'status' => $status, 'result' => '' );
        }

        public function upload_status( $id, $refresh = false )
        {
            $upload = $this->upload_state_of( $id );
            $build  = $this->can() ? $this->production( $id ) : null;
            if ( ! is_wp_error( $upload ) && $build && 'uploaded' === ( $upload['status'] ?? '' ) && ! $this->newer_in_testflight( $build ) ) {
                $store = $this->store_version( $build, (bool) $refresh );
                if ( null !== $store ) {
                    $upload['store'] = $store;
                }
            }
            return $upload;
        }

        private function upload_state_of( $id )
        {
            $licence = $this->connection();
            $build   = $this->can() ? $this->production( $id ) : null;
            if ( $build && ! empty( $build['old'] ) ) {
                return $this->old_upload( 'upload', array( (int) $id ) );
            }
            if ( ! $this->can() || ! $licence || null === $build ) {
                return self::problem( __( 'No connected build was found.', 'wordplus-sdk' ) );
            }
            $result = $licence->signed_request( 'api/v1/builder/siteUpload', array( 'id' => (int) $id ) );
            if ( is_wp_error( $result ) ) {
                return self::problem( __( 'Could not check the TestFlight upload. Check the WordPlus Cloud connection.', 'wordplus-sdk' ) );
            }
            $status = self::upload_state( $result['status'] ?? '' );
            $this->remember( $id, array( 'upload' => $status ) );
            return array( 'status' => $status, 'result' => self::upload_text( $result['result'] ?? '' ) );
        }

        private static function in_testflight( array $build )
        {
            return 'ios' === ( $build['platform'] ?? '' ) && 'production' === ( $build['type'] ?? '' )
                && ! in_array( $build['upload'] ?? 'not-started', array( 'not-started', 'failed' ), true );
        }

        private function newer_in_testflight( array $build )
        {
            foreach ( array_merge( $this->history(), $this->old_builds() ) as $other ) {
                if ( (int) ( $other['id'] ?? 0 ) > (int) $build['id'] && self::in_testflight( $other )
                    && strtolower( (string) ( $other['identifier'] ?? '' ) ) === strtolower( (string) ( $build['identifier'] ?? '' ) ) ) {
                    return true;
                }
            }
            return false;
        }

        private function store_version( array $build, $refresh )
        {
            $id   = (int) $build['id'];
            $kept = ! empty( $build['old'] ) ? get_transient( $this->store_key( $id ) ) : ( $build['store'] ?? null );
            $kept = is_array( $kept ) ? $kept : null;
            if ( $kept && ( 'ready' === ( $kept['state'] ?? '' ) || ( ! $refresh && time() - (int) ( $kept['checked_at'] ?? 0 ) < MINUTE_IN_SECONDS ) ) ) {
                unset( $kept['checked_at'] );
                return $kept;
            }
            if ( null === $this->credentials() ) {
                return null;
            }
            $store = $this->prepare_store_version( (string) ( $build['identifier'] ?? '' ), (string) ( $build['mkt_version'] ?? '' ), (string) ( $build['version'] ?? '' ) );
            if ( $kept && ! empty( $kept['created'] ) ) {
                $store['created'] = true;
            }
            $keep = $store + array( 'checked_at' => time() );
            if ( ! empty( $build['old'] ) ) {
                set_transient( $this->store_key( $id ), $keep, 30 * DAY_IN_SECONDS );
            } else {
                $this->remember( $id, array( 'store' => $keep ) );
            }
            return $store;
        }

        private function store_key( $id )
        {
            return 'wordplus_app_store_' . substr( md5( $this->host['product'] . '|' . (int) $id ), 0, 12 );
        }

        private function upload_key( $id )
        {
            return 'wordplus_app_upload_' . substr( md5( $this->host['product'] . '|' . (int) $id ), 0, 12 );
        }

        public function prepare_store_version( $identifier, $marketing, $number )
        {
            $result = array( 'state' => 'error', 'version' => (string) $marketing );
            $key    = $this->credentials();
            if ( '' === (string) $identifier || '' === (string) $marketing || '' === (string) $number || null === $key ) {
                $result['message'] = null === $key ? __( 'Connect App Store Connect on the iOS tab first.', 'wordplus-sdk' ) : __( 'The build does not say which app and version it is.', 'wordplus-sdk' );
                return $result;
            }
            $jwt = self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] );
            $app = self::store_app( $identifier, $jwt );
            if ( is_wp_error( $app ) ) {
                return $result + array( 'message' => $app->get_error_message() );
            }
            if ( '' === $app ) {
                /* translators: %s: the bundle ID of the app, such as org.example.community */
                return $result + array( 'message' => sprintf( __( 'App Store Connect has no app with the bundle ID %s. Add the app there first.', 'wordplus-sdk' ), $identifier ) );
            }
            $result['url'] = 'https://appstoreconnect.apple.com/apps/' . $app . '/distribution/ios/version/inflight';

            $versions = self::ask_store( 'GET', 'apps/' . $app . '/appStoreVersions?filter%5Bplatform%5D=IOS&limit=50', $jwt );
            if ( is_wp_error( $versions ) ) {
                return $result + array( 'message' => $versions->get_error_message() );
            }
            $target = null;
            $other  = null;
            foreach ( (array) ( $versions['data'] ?? array() ) as $version ) {
                if ( (string) $marketing === (string) ( $version['attributes']['versionString'] ?? '' ) ) {
                    $target = $version;
                } elseif ( null === $other && ! in_array( self::store_state( $version ), self::STORE_CLOSED, true ) ) {
                    $other = $version;
                }
            }
            if ( null === $target && null !== $other ) {
                return array_merge( $result, array( 'state' => 'other_open', 'other' => sanitize_text_field( (string) ( $other['attributes']['versionString'] ?? '' ) ) ) );
            }
            if ( null === $target ) {
                $made = self::ask_store( 'POST', 'appStoreVersions', $jwt, array( 'data' => array(
                    'type'          => 'appStoreVersions',
                    'attributes'    => array( 'platform' => 'IOS', 'versionString' => (string) $marketing ),
                    'relationships' => array( 'app' => array( 'data' => array( 'type' => 'apps', 'id' => $app ) ) ),
                ) ) );
                if ( is_wp_error( $made ) ) {
                    return $result + array( 'message' => $made->get_error_message() );
                }
                if ( empty( $made['data']['id'] ) ) {
                    return $result + array( 'message' => __( 'Apple did not make the version.', 'wordplus-sdk' ) );
                }
                $target            = $made['data'];
                $result['created'] = true;
            }

            $state = self::store_state( $target );
            if ( ! in_array( $state, self::STORE_EDITABLE, true ) ) {
                return array_merge( $result, array( 'state' => in_array( $state, self::STORE_CLOSED, true ) ? 'closed' : 'locked', 'store_state' => $state ) );
            }
            $builds = self::ask_store( 'GET', 'builds?filter%5Bapp%5D=' . $app . '&filter%5Bversion%5D=' . rawurlencode( $number ) . '&filter%5BpreReleaseVersion.version%5D=' . rawurlencode( $marketing ) . '&limit=1', $jwt );
            if ( is_wp_error( $builds ) ) {
                return $result + array( 'message' => $builds->get_error_message() );
            }
            $found      = is_array( $builds['data'][0] ?? null ) ? $builds['data'][0] : null;
            $processing = (string) ( $found['attributes']['processingState'] ?? '' );
            if ( null === $found || 'PROCESSING' === $processing ) {
                return array_merge( $result, array( 'state' => 'processing' ) );
            }
            if ( 'VALID' !== $processing ) {
                return array_merge( $result, array( 'state' => 'build_invalid', 'store_state' => sanitize_text_field( $processing ) ) );
            }
            $chosen = self::ask_store( 'PATCH', 'appStoreVersions/' . rawurlencode( (string) $target['id'] ) . '/relationships/build', $jwt, array( 'data' => array( 'type' => 'builds', 'id' => (string) $found['id'] ) ) );
            if ( is_wp_error( $chosen ) ) {
                return $result + array( 'message' => $chosen->get_error_message() );
            }
            return array_merge( $result, array( 'state' => 'ready' ) );
        }

        private static function store_app( $identifier, $jwt )
        {
            $apps = self::ask_store( 'GET', 'apps?limit=20&fields%5Bapps%5D=bundleId&filter%5BbundleId%5D=' . rawurlencode( $identifier ), $jwt );
            if ( is_wp_error( $apps ) ) {
                return $apps;
            }
            foreach ( (array) ( $apps['data'] ?? array() ) as $item ) {
                $id = (string) ( $item['id'] ?? '' );
                if ( strtolower( (string) $identifier ) === strtolower( (string) ( $item['attributes']['bundleId'] ?? '' ) ) && preg_match( '/^\d{1,20}$/D', $id ) ) {
                    return $id;
                }
            }
            return '';
        }

        public function apple_numbers( $identifier )
        {
            $key = $this->credentials();
            if ( null === $key || '' === (string) $identifier ) {
                return null;
            }
            $jwt = self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] );
            $app = self::store_app( $identifier, $jwt );
            if ( ! is_string( $app ) || '' === $app ) {
                return null;
            }
            $builds   = self::ask_store( 'GET', 'builds?filter%5Bapp%5D=' . $app . '&sort=-version&limit=1&fields%5Bbuilds%5D=version', $jwt );
            $versions = self::ask_store( 'GET', 'apps/' . $app . '/appStoreVersions?filter%5Bplatform%5D=IOS&limit=50', $jwt );
            if ( is_wp_error( $builds ) || is_wp_error( $versions ) ) {
                return null;
            }
            $newest = null;
            foreach ( (array) ( $versions['data'] ?? array() ) as $item ) {
                $string = (string) ( $item['attributes']['versionString'] ?? '' );
                if ( preg_match( '/^\d{1,4}(\.\d{1,4}){0,2}$/D', $string ) && ( null === $newest || version_compare( $string, $newest[0], '>' ) ) ) {
                    $newest = array( $string, self::store_state( $item ) );
                }
            }
            $approved = null !== $newest && in_array( $newest[1], self::STORE_CLOSED, true ) ? $newest[0] : '';
            return array(
                'build'    => (int) ( $builds['data'][0]['attributes']['version'] ?? 0 ) + 1,
                'version'  => '' !== $approved ? self::raise_version( $approved ) : ( $newest[0] ?? '' ),
                'approved' => $approved,
            );
        }

        private static function raise_version( $version )
        {
            $parts = explode( '.', (string) $version );
            $last  = count( $parts ) - 1;
            $parts[ $last ] = (string) ( (int) $parts[ $last ] + 1 );
            return implode( '.', $parts );
        }

        private function store_numbers( array $values )
        {
            $apple = $this->apple_numbers( $values['identifier'] ?? '' );
            if ( null === $apple ) {
                return $values;
            }
            $values['version'] = (string) max( (int) $values['version'], $apple['build'] );
            if ( preg_match( '/^\d{1,4}(\.\d{1,3}){1,2}$/D', $apple['version'] ) && version_compare( (string) $values['mkt_version'], $apple['version'], '<' ) ) {
                $values['mkt_version'] = $apple['version'];
                $saved                 = $this->saved();
                $saved['mkt_version']  = $apple['version'];
                update_option( $this->names['ios'], $saved, false );
            }
            return $values;
        }

        private static function store_state( $version )
        {
            $attributes = is_array( $version['attributes'] ?? null ) ? $version['attributes'] : array();
            return sanitize_text_field( (string) ( $attributes['appVersionState'] ?? $attributes['appStoreState'] ?? '' ) );
        }

        private static function ask_store( $method, $path, $jwt, $body = null )
        {
            $args = array(
                'method'  => $method,
                'timeout' => 30,
                'headers' => array( 'Authorization' => 'Bearer ' . $jwt ),
            );
            if ( null !== $body ) {
                $args['headers']['Content-Type'] = 'application/json';
                $args['body']                    = wp_json_encode( $body );
            }
            $response = WordPlus_SDK::remote( $method, self::APPLE_API . $path, $args, array( 'service' => 'apple', 'part' => 'app-builder', 'credentials' => 'live', 'does' => 'GET' === $method ? 'read' : 'change' ) );
            if ( is_wp_error( $response ) ) {
                return new WP_Error( 'apple_unreachable', __( 'The site could not reach Apple. Try again in a moment.', 'wordplus-sdk' ) );
            }
            $code  = (int) wp_remote_retrieve_response_code( $response );
            $error = $code >= 400 ? json_decode( (string) wp_remote_retrieve_body( $response ), true )['errors'][0] ?? array() : array();
            if ( false !== strpos( (string) ( $error['code'] ?? '' ), 'AGREEMENT' ) ) {
                return self::problem( __( 'Apple waits for an agreement. The Account Holder of your team has to accept it at developer.apple.com and in App Store Connect, under Business.', 'wordplus-sdk' ) );
            }
            if ( 401 === $code ) {
                return new WP_Error( 'apple_refused', __( 'Apple did not accept this key. Check the Key ID, the Issuer ID and the key file.', 'wordplus-sdk' ) );
            }
            if ( $code < 200 || $code > 299 ) {
                $said = sanitize_text_field( is_string( $error['detail'] ?? null ) ? $error['detail'] : ( is_string( $error['title'] ?? null ) ? $error['title'] : '' ) );
                if ( '' !== $said ) {
                    /* translators: 1: the HTTP status Apple answered with, 2: the reason Apple gave, in English */
                    return self::problem( sprintf( __( 'Apple answered with an error (%1$d): %2$s', 'wordplus-sdk' ), $code, $said ) );
                }
                /* translators: %d: the HTTP status Apple answered with */
                return self::problem( sprintf( __( 'Apple answered with an error (%d). Try again later.', 'wordplus-sdk' ), $code ) );
            }
            $answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            return is_array( $answer ) ? $answer : array();
        }

        private static function connect_host( $sdk, $identifier )
        {
            foreach ( '' === (string) $identifier ? array() : self::hosts() as $host ) {
                $builder = new self( $sdk, $host );
                if ( in_array( strtolower( (string) $identifier ), array_map( 'strtolower', $builder->ios_ids() ), true ) && null !== $builder->credentials() ) {
                    return $builder;
                }
            }
            return null;
        }

        public static function has_app_store( $sdk, $identifier )
        {
            return null !== self::connect_host( $sdk, $identifier );
        }

        public static function app_store( $sdk, $identifier, $method, $path, array $with = array() )
        {
            if ( ! self::may_ask_store( $method, $path, $with ) ) {
                return new WP_Error( 'app_builder_request', __( 'That is nothing to ask App Store Connect from here.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }
            $ask     = array( 'service' => 'apple', 'part' => 'app-builder', 'credentials' => 'live', 'does' => 'GET' === $method ? 'read' : 'change' );
            $allowed = WordPlus_SDK::gate( $ask );
            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }
            $builder = current_user_can( 'manage_options' ) ? self::connect_host( $sdk, $identifier ) : null;
            if ( ! current_user_can( 'manage_options' ) || ( $builder && ! $builder->can() ) ) {
                return new WP_Error( 'app_builder_rights', __( 'Only an administrator can do this.', 'wordplus-sdk' ), array( 'status' => 403 ) );
            }
            $key = $builder ? $builder->credentials() : null;
            $jwt = $key ? self::store_token( $key['apiKey'], $key['keyID'], $key['issuerID'] ) : '';
            if ( '' === $jwt ) {
                return new WP_Error( 'app_builder_key', __( 'The app builder has no App Store Connect key for this app.', 'wordplus-sdk' ), array( 'status' => 409 ) );
            }
            $args = array( 'method' => $method, 'timeout' => 15, 'redirection' => 0, 'headers' => array( 'Authorization' => 'Bearer ' . $jwt, 'Accept' => 'application/json' ) );
            if ( 'GET' !== $method && $with ) {
                $args['headers']['Content-Type'] = 'application/json';
                $args['body']                    = (string) wp_json_encode( $with );
            }
            $query    = 'GET' === $method && $with ? '?' . http_build_query( $with, '', '&', PHP_QUERY_RFC3986 ) : '';
            $response = WordPlus_SDK::remote( 'REQUEST', self::APPLE_HOST . $path . $query, $args, $ask );
            if ( is_wp_error( $response ) ) {
                return 'wordplus_staging_copy' === $response->get_error_code() ? $response : new WP_Error( 'apple_unreachable', __( 'The site could not reach Apple. Try again in a moment.', 'wordplus-sdk' ), array( 'status' => 503 ) );
            }
            $said = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            return array( 'status' => (int) wp_remote_retrieve_response_code( $response ), 'said' => is_array( $said ) ? $said : array() );
        }

        private static function may_ask_store( $method, $path, array $with )
        {
            if ( ! is_string( $method ) || ! is_string( $path ) || ! isset( self::STORE_CALLS[ $method ] ) ) {
                return false;
            }
            $id   = '[A-Za-z0-9_-]{1,100}';
            $path = array_filter( self::STORE_CALLS[ $method ], static function ( $allowed ) use ( $path, $id ) {
                return 1 === preg_match( '~^' . str_replace( '{id}', $id, $allowed ) . '$~D', $path );
            } ) ? $path : '';
            if ( '' === $path || 'PATCH' !== $method || 0 !== strpos( $path, 'v1/apps/' ) ) {
                return '' !== $path;
            }
            $data = is_array( $with['data'] ?? null ) ? $with['data'] : array();
            return array( 'data' ) === array_keys( $with ) && ! array_diff_key( $data, array( 'type' => 1, 'id' => 1, 'attributes' => 1 ) ) &&
                'apps' === ( $data['type'] ?? '' ) && 'v1/apps/' . ( is_string( $data['id'] ?? null ) ? $data['id'] : '' ) === $path &&
                is_array( $data['attributes'] ?? null ) && $data['attributes'] && ! array_diff( array_keys( $data['attributes'] ), self::STORE_NOTICES );
        }

        private static function link( $url, $scheme )
        {
            return is_string( $url ) && 0 === strpos( $url, $scheme . '://' ) ? esc_url_raw( $url, array( $scheme ) ) : '';
        }

        private static function field( $name )
        {
            return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
        }

        private static function upload( $name, $key = false )
        {
            if ( ! isset( $_FILES[ $name ]['error'] ) || UPLOAD_ERR_OK !== $_FILES[ $name ]['error'] ) {
                return '';
            }
            $path = $_FILES[ $name ]['tmp_name'];
            if ( ! is_string( $path ) || ! is_uploaded_file( $path ) || filesize( $path ) > ( $key ? 4096 : 8 * MB_IN_BYTES ) ) {
                return '';
            }
            $bytes = (string) file_get_contents( $path );
            if ( $key ) {
                return 0 === strpos( trim( $bytes ), '-----BEGIN PRIVATE KEY-----' ) ? $bytes : '';
            }
            $image = wp_getimagesize( $path );
            $size = self::ARTWORK[ $name ];
            return $image && IMAGETYPE_PNG === $image[2] && $size === $image[0] && $size === $image[1] ? $bytes : '';
        }

        private static function small_file( $name, $most )
        {
            $path = isset( $_FILES[ $name ]['error'] ) && UPLOAD_ERR_OK === $_FILES[ $name ]['error'] ? $_FILES[ $name ]['tmp_name'] : '';
            return is_string( $path ) && is_uploaded_file( $path ) && filesize( $path ) <= $most ? (string) file_get_contents( $path ) : '';
        }

        private static function typed( $name )
        {
            return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
        }

        private function artwork_of( $name )
        {
            return (string) get_option( $this->names['ios'] . '_' . $name, '' );
        }

        private function artwork( $name, $remove )
        {
            if ( ! isset( self::ARTWORK[ $name ] ) || ! current_user_can( 'upload_files' ) ) {
                return self::problem( __( 'You cannot change this image.', 'wordplus-sdk' ) );
            }
            $option = $this->names['ios'] . '_' . $name;
            if ( $remove ) {
                delete_option( $option );
                return '';
            }
            $bytes = self::upload( $name );
            if ( ! $bytes ) {
                return self::problem( __( 'Check the PNG dimensions and file size. Each image can be up to 8 MB.', 'wordplus-sdk' ) );
            }
            $image = base64_encode( $bytes );
            if ( ! update_option( $option, $image, false ) && $image !== get_option( $option ) ) {
                return self::problem( __( 'The image could not be saved. Try a smaller PNG file.', 'wordplus-sdk' ) );
            }
            return $image;
        }

        private function simulator()
        {
            return WordPlus_SDK::is_copy() && '' !== $this->simulator_id() ? apply_filters( 'wordplus_app_builder_simulator', null, $this->host['product'] ) : null;
        }

        private function simulator_id()
        {
            $id = (string) ( $this->host['simulator_id'] ?? '' );
            return preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD', $id ) ? $id : '';
        }

        private function simulate( $action )
        {
            $worker = $this->simulator();
            if ( ! $worker || ! $this->can() ) {
                return self::problem( __( 'This site has no simulator worker.', 'wordplus-sdk' ) );
            }
            if ( 'simulator_build' !== $action ) {
                return $worker->action( $action, (int) self::field( 'id' ) );
            }
            $settings = $this->saved();
            $identity = $this->settings( array(
                'app_name'    => $settings['dev_app_name'],
                'identifier'  => $settings['dev_identifier'] ?: $this->simulator_id(),
                'team_id'     => 'SIMULATOR1',
                'version'     => $settings['version'],
                'mkt_version' => $settings['mkt_version'],
            ) );
            if ( is_wp_error( $identity ) ) {
                return $identity;
            }
            unset( $identity['team_id'] );
            $result = $worker->start( $identity, $this->artwork_of( 'app_icon' ), $this->artwork_of( 'app_splash' ) );
            return is_wp_error( $result ) ? $result : array_merge( $result, $this->history() );
        }

        private function handle_android( $action )
        {
            if ( ! $this->can() ) {
                return self::problem( __( 'You cannot change the Android app.', 'wordplus-sdk' ) );
            }
            switch ( $action ) {
                case 'android_save':
                    $fields = array();
                    foreach ( array_keys( $this->android->values() ) as $name ) {
                        if ( isset( $_POST[ $name ] ) ) {
                            $fields[ $name ] = self::field( $name );
                        }
                    }
                    $done = $this->android->store( $fields );
                    break;
                case 'android_key':
                    $done = $this->android->upload_key( $this->connection(), self::small_file( 'android_key', 24 * KB_IN_BYTES ), self::field( 'key_alias' ), self::typed( 'store_password' ), self::typed( 'key_password' ) );
                    break;
                case 'android_key_remove':
                    $done = $this->android->remove_key();
                    break;
                case 'android_firebase':
                    $done = $this->android->keep_firebase( self::small_file( 'firebase', 256 * KB_IN_BYTES ), '1' === self::field( 'dev' ) );
                    break;
                case 'android_firebase_remove':
                    $done = $this->android->remove_firebase( '1' === self::field( 'dev' ) );
                    break;
                case 'android_service':
                    $done = $this->android->save_service( self::small_file( 'service', 16 * KB_IN_BYTES ), '1' === self::field( 'dev' ) );
                    break;
                case 'android_service_remove':
                    $done = $this->android->remove_service( '1' === self::field( 'dev' ) );
                    break;
                case 'android_icon':
                    $done = $this->android->keep_icon( self::small_file( 'icon', MB_IN_BYTES ) );
                    break;
                case 'android_icon_remove':
                    $done = $this->android->remove_icon();
                    break;
                default:
                    $done = self::problem( __( 'Unknown build action.', 'wordplus-sdk' ) );
            }
            return is_wp_error( $done ) ? $done : $this->android->shown();
        }

        private function build_android()
        {
            $licence = $this->connection();
            if ( ! $this->can() || ! $licence ) {
                return self::problem( __( 'Connect this site to WordPlus Cloud before building an app.', 'wordplus-sdk' ) );
            }
            if ( ! $this->can_build() ) {
                return self::problem( self::paid_notice() );
            }
            $blocked = $this->blocked( 'android', self::field( 'type' ) );
            if ( '' !== $blocked ) {
                return self::problem( $blocked );
            }
            $this->android->recover( $this->host['keystore_fallback'] ?? null );
            $ask = function ( $platform, $type, array $info, array $files ) use ( $licence ) {
                return $this->ask( $licence, $platform, $type, $info, $files );
            };
            $build = $this->android->request( $licence, self::field( 'type' ), $this->artwork_of( 'app_icon' ), $this->artwork_of( 'app_splash' ), $ask );
            if ( is_wp_error( $build ) ) {
                return $build;
            }
            $this->remember_icon( $build['id'] );
            return array( 'builds' => $this->queued( $build['id'] ), 'android' => $this->android->shown() );
        }

        private function queued( $id )
        {
            return array_map( static function ( $build ) use ( $id ) {
                return (int) $id === (int) ( $build['id'] ?? 0 ) ? $build + array( 'result' => array( 'status' => 'in-queue' ) ) : $build;
            }, $this->builds() );
        }

        private function handle( $action )
        {
            if ( 0 === strpos( $action, 'android_' ) ) {
                return $this->handle_android( $action );
            }
            if ( in_array( $action, array( 'simulator_build', 'simulator_status', 'simulator_download', 'simulator_open' ), true ) ) {
                return $this->simulate( $action );
            }
            if ( 'upload' === $action || 'remove' === $action ) {
                return $this->artwork( self::field( 'asset' ), 'remove' === $action );
            }
            switch ( $action ) {
                case 'connect':
                    return $this->connect( self::field( 'key_id' ), self::field( 'issuer_id' ), self::upload( 'apple_key', true ) );
                case 'disconnect':
                    return $this->disconnect();
                case 'push_key':
                    return $this->save_push_key( self::field( 'push_key_id' ), self::upload( 'push_key', true ) );
                case 'push_remove':
                    return $this->remove_push_key();
                case 'check_ids':
                    return $this->check_ids();
                case 'readiness':
                    return $this->readiness( self::field( 'platform' ), self::field( 'type' ) );
                case 'core':
                    return $this->cores( '1' === self::field( 'fresh' ) );
                case 'apple_numbers':
                    return array( 'numbers' => $this->apple_numbers( $this->saved()['identifier'] ) );
                case 'iphones':
                    return $this->iphones();
                case 'iphone_add':
                    return $this->add_iphone( self::field( 'name' ), self::field( 'udid' ) );
                case 'phones':
                    return $this->phones( (int) self::field( 'page' ), self::field( 'search' ) );
                case 'phone_sign_out':
                    $done = $this->sign_out_phone( self::field( 'device' ) );
                    return is_wp_error( $done ) ? $done : $this->phones( (int) self::field( 'page' ), self::field( 'search' ) );
                case 'release':
                    return $this->release( (int) self::field( 'id' ), '1' === self::field( 'retry' ) );
                case 'release_status':
                    return $this->upload_status( (int) self::field( 'id' ), '1' === self::field( 'refresh' ) );
            }
            if ( 'delete' === $action ) {
                $done = $this->delete_build( (int) self::field( 'id' ) );
                return is_wp_error( $done ) ? $done : $this->builds();
            }
            if ( 'app_save' === $action ) {
                $fields = json_decode( wp_unslash( is_string( $_POST['app'] ?? null ) ? $_POST['app'] : '' ), true ); // phpcs:ignore WordPress.Security
                return $this->save_app( is_array( $fields ) ? $fields : array() );
            }
            if ( 'screenshots_save' === $action ) {
                if ( ! $this->listed( 'screenshots' ) ) {
                    return self::problem( __( 'This app has no store screenshots.', 'wordplus-sdk' ) );
                }
                $choices = json_decode( wp_unslash( is_string( $_POST['screenshots'] ?? null ) ? $_POST['screenshots'] : '' ), true ); // phpcs:ignore WordPress.Security
                return $this->save_screenshots( is_array( $choices ) ? $choices : array() );
            }
            if ( 'app_logo' === $action || 'app_logo_remove' === $action ) {
                $name = self::field( 'asset' );
                if ( ! isset( self::LOGOS[ $name ] ) || ! $this->listed( 'login' ) || ! current_user_can( 'upload_files' ) ) {
                    return self::problem( __( 'You cannot change this image.', 'wordplus-sdk' ) );
                }
                if ( 'app_logo_remove' === $action ) {
                    delete_option( $this->names['app'] . '_' . $name );
                    $this->write_logo( $name, null );
                    return $this->app_shown();
                }
                $done = $this->keep_logo( $name, self::small_file( $name, 2 * MB_IN_BYTES ) );
                return is_wp_error( $done ) ? $done : $this->app_shown();
            }
            if ( 'status' === $action ) {
                $id    = (int) self::field( 'id' );
                $build = $this->can() ? $this->build( $id ) : null;
                if ( $build && ! empty( $build['old'] ) ) {
                    return $this->old_status( $id );
                }
                $result = $this->status( $id );
                if ( is_wp_error( $result ) ) {
                    return self::problem( __( 'Could not check this build. Check the WordPlus Cloud connection.', 'wordplus-sdk' ) );
                }
                $this->remember_answer( $id, $result );
                $android = 'android' === ( $result['platform'] ?? $build['platform'] ?? '' );
                $core    = self::core_of( $result['core'] ?? null );
                return array(
                    'status'   => sanitize_text_field( $result['status'] ?? '' ),
                    'download' => esc_url_raw( $result['download'] ?? '', array( 'https' ) ),
                    'install'  => self::link( $result['install'] ?? '', $android ? 'https' : 'itms-services' ),
                    'failure'  => sanitize_key( $result['error']['code'] ?? '' ),
                ) + ( $core ? array( 'core' => $core ) : array() ) + array_filter( array( 'error' => self::error_of( $result['error'] ?? null ) ) );
            }
            $values = $this->saved();
            if ( 'save' === $action ) {
                $fields = array();
                foreach ( $values as $name => $previous ) {
                    $fields[ $name ] = isset( $_POST[ $name ] ) ? self::field( $name ) : $previous;
                }
                $draft = $this->draft( $fields );
                if ( is_wp_error( $draft ) ) {
                    return $draft;
                }
                if ( ! update_option( $this->names['ios'], $draft, false ) && $draft !== get_option( $this->names['ios'] ) ) {
                    return self::problem( __( 'The app settings could not be saved.', 'wordplus-sdk' ) );
                }
                return $draft;
            }
            if ( 'build' !== $action ) {
                return self::problem( __( 'Unknown build action.', 'wordplus-sdk' ) );
            }
            if ( 'android' === self::field( 'platform' ) ) {
                return $this->build_android();
            }
            $type = self::field( 'type' );
            if ( 'development' === $type ) {
                $values['identifier']              = $values['dev_identifier'];
                $values['app_name']                = $values['dev_app_name'];
                $values['notification_identifier'] = $values['dev_notification_identifier'];
                $values['broadcast_identifier']    = $values['dev_broadcast_identifier'];
            }
            $result = $this->request( $values, $type, (array) $this->credentials(), base64_decode( $this->artwork_of( 'app_icon' ), true ), base64_decode( $this->artwork_of( 'app_splash' ), true ) );
            if ( is_wp_error( $result ) ) {
                return $result;
            }
            $this->remember_icon( $result );
            if ( 'development' === $type ) {
                $this->remember_iphones( $result );
            }
            return array( 'builds' => $this->queued( $result ), 'version' => $this->next_version( $this->ios_history()[0]['version'] ?? $values['version'] ), 'mkt_version' => $this->saved()['mkt_version'] );
        }

        private function extras( $platform, $type )
        {
            $states = array( 'ready', 'missing', 'warning', 'todo', 'optional' );
            $needs  = array();
            foreach ( (array) $this->call( 'readiness', array( $platform, $type ), array() ) as $need ) {
                $id = is_array( $need ) ? sanitize_key( (string) ( $need['id'] ?? '' ) ) : '';
                if ( '' === $id || ! in_array( $need['state'] ?? '', $states, true ) ) {
                    continue;
                }
                $to      = (string) ( $need['to'] ?? '' );
                $needs[] = array(
                    'id'     => 'host-' . $id,
                    'label'  => sanitize_text_field( (string) ( $need['label'] ?? '' ) ),
                    'state'  => $need['state'],
                    'detail' => sanitize_text_field( (string) ( $need['detail'] ?? '' ) ),
                    'to'     => preg_match( '/^#\/[a-z0-9\/_-]*$/D', $to ) || 0 === strpos( $to, admin_url() ) ? $to : '',
                );
            }
            return $needs;
        }

        private function blocked( $platform, $type )
        {
            foreach ( $this->extras( $platform, $type ) as $need ) {
                if ( 'missing' === $need['state'] ) {
                    return '' !== $need['detail'] ? $need['label'] . ': ' . $need['detail'] : $need['label'];
                }
            }
            return '';
        }

        public function readiness( $platform, $type )
        {
            $platform = 'android' === $platform ? 'android' : 'ios';
            $type     = 'production' === $type ? 'production' : 'development';
            $needs    = $this->extras( $platform, $type );
            $firebase = 'android' === $platform && 'development' === $type ? $this->android->test_firebase() : null;
            if ( $firebase ) {
                $needs[] = $firebase;
            }
            $link     = $this->link_file( $platform, $type );
            return $link ? array_merge( $needs, array( $link ) ) : $needs;
        }

        private function core_version()
        {
            $version = $this->host['core_version'] ?? '';
            $version = is_callable( $version ) ? call_user_func( $version ) : $version;
            return is_string( $version ) ? $version : '';
        }

        public function core_features()
        {
            return $this->cores()['features'];
        }

        public function cores( $fresh = false )
        {
            $version = $this->core_version();
            $key     = 'wordplus_app_core_' . substr( md5( $this->host['product'] . '|' . $version ), 0, 12 );
            $kept    = $fresh ? false : get_transient( $key );
            if ( is_array( $kept ) && array_key_exists( 'cores', $kept ) ) {
                return array( 'features' => is_array( $kept['features'] ?? null ) ? $kept['features'] : null, 'cores' => (array) $kept['cores'] );
            }
            $features = array();
            $cores    = array();
            foreach ( array( 'ios', 'android' ) as $platform ) {
                $query    = array( 'product' => $this->host['product'], 'platform' => $platform ) + ( '' !== $version ? array( 'plugin_version' => $version ) : array() );
                $response = WordPlus_SDK::remote( 'GET', $this->sdk->server() . 'api/v1/builder/getCoreVersion?' . http_build_query( $query ), array( 'timeout' => 5 ), array( 'service' => 'wordplus-cloud', 'part' => 'app-builder', 'credentials' => 'none', 'does' => 'read' ) );
                $answer   = is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
                if ( ! is_array( $answer ) ) {
                    $features = null;
                    $cores    = array();
                    break;
                }
                $released           = (string) ( $answer['released_at'] ?? '' );
                $cores[ $platform ] = array(
                    'revision' => max( 0, (int) ( $answer['revision'] ?? 0 ) ),
                    'released' => preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $released ) ? $released : '',
                    'notes'    => sanitize_textarea_field( (string) ( $answer['notes'] ?? '' ) ),
                    'channel'  => sanitize_key( (string) ( $answer['channel'] ?? '' ) ),
                    'days'     => max( 0, (int) ( $answer['retention_days'] ?? 0 ) ),
                );
                $features = null !== $features && is_array( $answer['features'] ?? null ) ? array_merge( $features, array_map( 'sanitize_key', array_filter( $answer['features'], 'is_string' ) ) ) : null;
            }
            $features = null === $features ? null : array_values( array_unique( $features ) );
            set_transient( $key, array( 'features' => $features, 'cores' => $cores ), $cores ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
            return array( 'features' => $features, 'cores' => $cores );
        }

        private function link_file( $platform, $type )
        {
            $dev = 'development' === $type;
            if ( 'android' === $platform ) {
                $app     = (string) ( $dev ? $this->android->dev() : $this->android->values() )['package_name'];
                $prints  = $this->android->key_fingerprints();
                $address = home_url( '/.well-known/assetlinks.json' );
            } else {
                $saved   = $this->saved();
                $app     = $saved['team_id'] && ( $dev ? $saved['dev_identifier'] : $saved['identifier'] ) ? $saved['team_id'] . '.' . ( $dev ? $saved['dev_identifier'] : $saved['identifier'] ) : '';
                $prints  = array();
                $address = home_url( '/.well-known/apple-app-site-association' );
            }
            if ( '' === $app || ( 'android' === $platform && ! $prints ) ) {
                return null;
            }
            $response = WordPlus_SDK::remote( 'GET', $address, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ), array( 'part' => 'app-builder', 'service' => 'this-site', 'credentials' => 'none', 'does' => 'read' ) );
            $file     = is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
            $listed   = false;
            if ( is_array( $file ) && 'android' === $platform ) {
                foreach ( $file as $statement ) {
                    $target = is_array( $statement ) ? (array) ( $statement['target'] ?? array() ) : array();
                    $listed = $listed || ( ( $target['package_name'] ?? '' ) === $app && array_intersect( $prints, array_map( array( 'WordPlus_SDK_App_Builder_Android', 'fingerprint' ), array_filter( (array) ( $target['sha256_cert_fingerprints'] ?? array() ), 'is_string' ) ) ) );
                }
            } elseif ( is_array( $file ) ) {
                foreach ( (array) ( $file['applinks']['details'] ?? array() ) as $detail ) {
                    $ids    = array_merge( (array) ( $detail['appIDs'] ?? array() ), isset( $detail['appID'] ) ? array( $detail['appID'] ) : array() );
                    $listed = $listed || in_array( $app, $ids, true );
                }
            }
            return array(
                'id'     => 'links',
                'label'  => 'android' === $platform ? 'assetlinks.json' : 'apple-app-site-association',
                'state'  => $listed ? 'ready' : 'warning',
                'detail' => $listed ? '' : ( null === $file
                    ? __( 'The site did not answer with its link file. Links to the site open in the browser until it does', 'wordplus-sdk' )
                    : __( 'The link file of the site does not list this app yet. Links to the site open in the browser until it does', 'wordplus-sdk' ) ),
                'to'     => '',
            );
        }

        public function sections()
        {
            $listed = array_intersect( array_keys( self::SECTIONS ), array_filter( (array) ( $this->host['sections'] ?? array() ), 'is_string' ) );
            return array_values( array_filter( $listed, static function ( $section ) use ( $listed ) {
                return '' === self::SECTIONS[ $section ] || in_array( self::SECTIONS[ $section ], $listed, true );
            } ) );
        }

        private function listed( $section )
        {
            return in_array( $section, $this->sections(), true );
        }

        private static function app_value( $key, $value )
        {
            $one = array(
                'startScreen'       => array( 'login', 'community', 'members' ),
                'loginMethods'      => array( 'both', 'website', 'password' ),
                'appLock'           => array( 'off', 'choice', 'required' ),
                'accountDeletion'   => array( 'delete', 'request', 'off' ),
                'loginBackground'   => array( 'plain', 'glow' ),
                'loginGlowPosition' => array( 'logo', 'top', 'both' ),
            );
            $range = array( 'loginLogoHeight' => array( 20, 1000 ), 'loginGlowStrength' => array( 5, 60 ), 'loginGlowSpread' => array( 50, 200 ) );
            if ( isset( $one[ $key ] ) ) {
                return in_array( $value, $one[ $key ], true ) ? $value : null;
            }
            if ( isset( $range[ $key ] ) ) {
                $number = is_int( $value ) || ( is_string( $value ) && preg_match( '/^\d{1,4}$/D', $value ) ) ? (int) $value : null;
                return null !== $number && $number >= $range[ $key ][0] && $number <= $range[ $key ][1] ? $number : null;
            }
            switch ( $key ) {
                case 'signOutOnPasswordChange':
                    return is_bool( $value ) ? $value : ( in_array( $value, array( 0, 1, '0', '1' ), true ) ? (bool) (int) $value : null );
                case 'appLockAfter':
                    $seconds = is_int( $value ) || ( is_string( $value ) && preg_match( '/^\d{1,4}$/D', $value ) ) ? (int) $value : -1;
                    return in_array( $seconds, array( 0, 60, 300, 900, 3600 ), true ) ? $seconds : null;
                case 'termsAndConditions':
                    $url = is_string( $value ) ? trim( $value ) : null;
                    return '' === $url || ( null !== $url && strlen( $url ) <= 2000 && preg_match( '#^https?://[^\s<>"]+$#iD', $url ) ) ? $url : null;
                case 'loginGlowColor':
                case 'loginGlowColorDark':
                case 'appSplashColor':
                    return '' === $value ? '' : ( is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/iD', $value ) ? strtolower( $value ) : null );
            }
            return null;
        }

        private function fixed()
        {
            $fixed = $this->call( 'fixed', array(), array() );
            $held  = array();
            foreach ( is_array( $fixed ) ? $fixed : array() as $key => $hold ) {
                $value = isset( self::APP[ $key ] ) && ! in_array( $key, self::LOGOS, true ) && is_array( $hold ) ? self::app_value( $key, $hold['value'] ?? null ) : null;
                if ( null !== $value ) {
                    $held[ $key ] = array( 'value' => $value, 'reason' => sanitize_text_field( (string) ( $hold['reason'] ?? '' ) ) );
                }
            }
            return $held;
        }

        private function app_saved()
        {
            $saved  = get_option( $this->names['app'], array() );
            $saved  = is_array( $saved ) ? $saved : array();
            $listed = $this->sections();
            $values = array();
            foreach ( self::APP as $key => $about ) {
                $value          = in_array( $about[0], $listed, true ) && array_key_exists( $key, $saved ) && ! in_array( $key, self::LOGOS, true ) ? self::app_value( $key, $saved[ $key ] ) : null;
                $values[ $key ] = null === $value ? $about[1] : $value;
            }
            foreach ( $this->fixed() as $key => $hold ) {
                $values[ $key ] = $hold['value'];
            }
            return $values;
        }

        public function app_settings()
        {
            $values = $this->app_saved();
            foreach ( self::LOGOS as $name => $key ) {
                $values[ $key ] = $this->listed( 'login' ) ? $this->picture_url( $name ) : '';
            }
            return apply_filters( 'wordplus_app_builder_app_settings', $values, $this->host['product'] );
        }

        public function screenshots()
        {
            return self::screenshot_choices( get_option( $this->names['screenshots'], array() ) );
        }

        public function shots()
        {
            $given = is_callable( $this->host['shots'] ?? null ) ? call_user_func( $this->host['shots'] ) : array();
            $home  = wp_parse_url( home_url(), PHP_URL_HOST );
            $shots = array();

            foreach ( is_array( $given ) ? $given : array() as $shot ) {
                if ( ! is_array( $shot ) || count( $shots ) >= 20 ) {
                    continue;
                }
                $id  = is_string( $shot['id'] ?? null ) ? $shot['id'] : '';
                $url = is_string( $shot['url'] ?? null ) ? esc_url_raw( $shot['url'] ) : '';
                if ( ! preg_match( '/^[a-z0-9-]{1,40}$/D', $id ) || isset( $shots[ $id ] ) || '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== $home ) {
                    continue;
                }
                $shots[ $id ] = array(
                    'id'       => $id,
                    'label'    => sanitize_text_field( (string) ( $shot['label'] ?? $id ) ),
                    'headline' => mb_substr( sanitize_text_field( (string) ( $shot['headline'] ?? '' ) ), 0, 200 ),
                    'url'      => $url,
                    'wait'     => sanitize_text_field( (string) ( $shot['wait'] ?? '' ) ),
                );
            }

            return array_values( $shots );
        }

        public function save_screenshots( $choices )
        {
            $clean = self::screenshot_choices( $choices );
            update_option( $this->names['screenshots'], $clean, false );
            return $clean;
        }

        private static function screenshot_choices( $choices )
        {
            $choices = is_array( $choices ) ? $choices : array();
            $clean   = array();
            $ids     = static function ( $list ) {
                $out = array();
                foreach ( is_array( $list ) ? $list : array() as $id ) {
                    if ( is_string( $id ) && preg_match( '/^[a-z0-9-]{1,40}$/D', $id ) && ! in_array( $id, $out, true ) ) {
                        $out[] = $id;
                    }
                }
                return array_slice( $out, 0, 20 );
            };
            foreach ( array( 'presets', 'scenes' ) as $key ) {
                if ( isset( $choices[ $key ] ) ) {
                    $clean[ $key ] = $ids( $choices[ $key ] );
                }
            }
            if ( isset( $choices['variants'] ) ) {
                $clean['variants'] = array_values( array_intersect( array( 'raw', 'framed' ), array_filter( (array) $choices['variants'], 'is_string' ) ) );
            }
            if ( isset( $choices['headlines'] ) && is_array( $choices['headlines'] ) ) {
                $clean['headlines'] = array();
                foreach ( $choices['headlines'] as $scene => $headline ) {
                    if ( is_string( $scene ) && preg_match( '/^[a-z0-9-]{1,40}$/D', $scene ) && is_string( $headline ) ) {
                        $clean['headlines'][ $scene ] = mb_substr( sanitize_text_field( $headline ), 0, 200 );
                    }
                }
                $clean['headlines'] = array_slice( $clean['headlines'], 0, 20, true );
            }
            if ( isset( $choices['frame'] ) && is_array( $choices['frame'] ) ) {
                $frame = array();
                foreach ( array( 'background', 'backgroundEnd', 'headlineColor' ) as $key ) {
                    $colour = is_string( $choices['frame'][ $key ] ?? null ) ? strtolower( trim( $choices['frame'][ $key ] ) ) : '';
                    if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/D', $colour ) ) {
                        $frame[ $key ] = $colour;
                    }
                }
                if ( isset( $choices['frame']['device'] ) ) {
                    $frame['device'] = ! in_array( $choices['frame']['device'], array( false, 0, '0', 'false', '' ), true );
                }
                $clean['frame'] = $frame;
            }
            return $clean;
        }

        public function picture( $name )
        {
            $kept = isset( self::LOGOS[ $name ] ) ? get_option( $this->names['app'] . '_' . $name, array() ) : array();
            $type = is_array( $kept ) ? (string) ( $kept['type'] ?? '' ) : '';
            $data = is_array( $kept ) ? (string) ( $kept['data'] ?? '' ) : '';
            return in_array( $type, array( 'png', 'jpg', 'webp', 'svg' ), true ) && '' !== $data ? array( 'type' => $type, 'data' => $data ) : null;
        }

        private static function svg( $bytes )
        {
            $text = trim( (string) $bytes );
            if ( ! preg_match( '/^(?:\xEF\xBB\xBF)?(?:<\?xml[^>]*\?>\s*)?(?:(?:<!--.*?-->|<!DOCTYPE[^\[>]*>)\s*)*<svg[\s>]/is', $text ) || ! preg_match( '#</svg>\s*$#i', $text ) ) {
                return false;
            }
            $unsafe = '/<\s*(?:script|foreignObject|iframe|embed|object|audio|video|handler|listener)\b|<!ENTITY|<!DOCTYPE[^>]*\[|\son[a-z]+\s*=|javascript\s*:|data\s*:\s*(?!image\/(?:png|jpe?g|webp|gif);)|(?:href|src)\s*=\s*["\']?\s*(?!#|data:image\/)[^\s"\'>]|url\s*\(\s*["\']?\s*(?!#|data:image\/)|@import/i';
            return ! preg_match( $unsafe, $text );
        }

        private function picture_file( $name, array $picture )
        {
            return 'wordplus/app-builder/' . $this->host['product'] . '/' . str_replace( '_', '-', $name ) . '-' . substr( hash( 'sha256', $picture['data'] ), 0, 12 ) . '.' . $picture['type'];
        }

        private function picture_url( $name )
        {
            $picture = $this->picture( $name );
            if ( null === $picture ) {
                return '';
            }
            $file    = $this->picture_file( $name, $picture );
            $uploads = wp_upload_dir( null, false );
            if ( 'svg' !== $picture['type'] && empty( $uploads['error'] ) && is_file( trailingslashit( $uploads['basedir'] ) . $file ) ) {
                return set_url_scheme( trailingslashit( $uploads['baseurl'] ) . $file );
            }
            $types = array( 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml' );
            return 'data:' . $types[ $picture['type'] ] . ';base64,' . $picture['data'];
        }

        private function svg_logos()
        {
            return self::POLY !== $this->host['product'];
        }

        public function keep_logo( $name, $bytes )
        {
            $fits  = isset( self::LOGOS[ $name ] ) && '' !== (string) $bytes && strlen( $bytes ) <= 2 * MB_IN_BYTES;
            $svg   = $fits && $this->svg_logos() && self::svg( $bytes );
            $image = $fits && ! $svg ? getimagesizefromstring( (string) $bytes ) : false;
            $types = array( IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp' );
            if ( ! $svg && ( ! $image || ! isset( $types[ $image[2] ] ) ) ) {
                return self::problem( $this->svg_logos()
                    ? __( 'Use a PNG, JPEG, WebP or SVG picture of at most 2 MB, an SVG with no script or link out.', 'wordplus-sdk' )
                    : __( 'Use a PNG, JPEG or WebP picture of at most 2 MB. The app cannot draw an SVG.', 'wordplus-sdk' ) );
            }
            $picture = array( 'type' => $svg ? 'svg' : $types[ $image[2] ], 'data' => base64_encode( (string) $bytes ) );
            update_option( $this->names['app'] . '_' . $name, $picture, false );
            $this->write_logo( $name, $picture );
            return true;
        }

        private function write_logo( $name, $picture )
        {
            $uploads = wp_upload_dir();
            if ( ! empty( $uploads['error'] ) ) {
                return;
            }
            $folder = trailingslashit( $uploads['basedir'] ) . 'wordplus/app-builder/' . $this->host['product'];
            foreach ( (array) glob( $folder . '/' . str_replace( '_', '-', $name ) . '-' . str_repeat( '[0-9a-f]', 12 ) . '.*' ) as $old ) {
                if ( is_string( $old ) ) {
                    wp_delete_file( $old );
                }
            }
            if ( $picture && 'svg' !== $picture['type'] && wp_mkdir_p( $folder ) ) {
                file_put_contents( trailingslashit( $uploads['basedir'] ) . $this->picture_file( $name, $picture ), (string) base64_decode( $picture['data'], true ) );
            }
        }

        const BUILD_ICON = 56;

        private function build_icon( $data )
        {
            if ( ! is_string( $data ) || '' === $data ) {
                return '';
            }
            $uploads = wp_upload_dir();
            if ( ! empty( $uploads['error'] ) ) {
                return '';
            }
            $file = 'wordplus/app-builder/' . $this->host['product'] . '/build-icon-' . substr( hash( 'sha256', $data ), 0, 12 ) . '.png';
            $path = trailingslashit( $uploads['basedir'] ) . $file;
            if ( ! is_file( $path ) ) {
                $small = self::small_icon( (string) base64_decode( $data, true ) );
                if ( '' === $small || ! wp_mkdir_p( dirname( $path ) ) || false === file_put_contents( $path, $small ) ) {
                    return '';
                }
            }
            return trailingslashit( $uploads['baseurl'] ) . $file;
        }

        private static function small_icon( $bytes )
        {
            if ( 0 !== strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 ) || ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagescale' ) ) {
                return '';
            }
            $image = imagecreatefromstring( $bytes );
            $small = $image ? imagescale( $image, self::BUILD_ICON, self::BUILD_ICON, IMG_BICUBIC ) : false;
            if ( ! $small ) {
                return '';
            }
            ob_start();
            imagepng( $small, null, 9 );
            return (string) ob_get_clean();
        }

        public function save_app( array $fields )
        {
            $saved  = get_option( $this->names['app'], array() );
            $saved  = is_array( $saved ) ? $saved : array();
            $listed = $this->sections();
            $fixed  = $this->fixed();
            foreach ( $fields as $key => $value ) {
                if ( ! isset( self::APP[ $key ] ) || in_array( $key, self::LOGOS, true ) || isset( $fixed[ $key ] ) || ! in_array( self::APP[ $key ][0], $listed, true ) ) {
                    continue;
                }
                $value = self::app_value( $key, $value );
                if ( null === $value ) {
                    return self::problem( __( 'A setting of the app has a value it does not take. Check the fields and save again.', 'wordplus-sdk' ) );
                }
                $saved[ $key ] = $value;
            }
            update_option( $this->names['app'], $saved, false );
            return $this->app_shown();
        }

        private function app_shown()
        {
            $values = $this->app_saved();
            foreach ( self::LOGOS as $name => $key ) {
                $picture        = $this->picture( $name );
                $mime           = $picture ? str_replace( array( 'jpg', 'svg' ), array( 'jpeg', 'svg+xml' ), $picture['type'] ) : '';
                $values[ $key ] = $picture ? 'data:image/' . $mime . ';base64,' . $picture['data'] : '';
            }
            return array(
                'values'   => $values,
                'sections' => $this->sections(),
                'fixed'    => array_map( static function ( $hold ) {
                    return $hold['reason'];
                }, $this->fixed() ),
                'svgLogos' => $this->svg_logos(),
            );
        }

        public function submit()
        {
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
            if ( ! $this->can() || ! isset( $_POST['wordplus_build'] ) ) {
                return;
            }
            check_admin_referer( $this->names['nonce'] );
            $action = self::field( 'wordplus_build' );
            if ( 'android_key_copy' === $action ) {
                $this->send_key();
            }
            $result = $this->handle( $action );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( $result->get_error_message() );
            }
            wp_send_json_success( $result );
        }

        private function send_key()
        {
            $file = $this->android->key_copy();
            if ( is_wp_error( $file ) ) {
                wp_send_json_error( $file->get_error_message() );
            }
            $this->android->copied();
            nocache_headers();
            header( 'Content-Type: application/zip' );
            header( 'Content-Disposition: attachment; filename="android-signing-key.zip"' );
            header( 'Content-Length: ' . strlen( $file ) );
            header( 'X-Content-Type-Options: nosniff' );
            echo $file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            exit;
        }

        public function enqueue()
        {
            wordplus_sdk_ui_enqueue();
            $css  = 'app-builder/app-builder.min.css';
            $file = 'app-builder/app-builder.min.js';
            wp_enqueue_style( self::ADMIN, $this->sdk->url( $css ), array( WordPlus_SDK_UI::UI ), $this->sdk->asset_version( $css ) );
            $deps = $this->sdk->i18n()->deps( self::ADMIN, array( WordPlus_SDK_UI::UI, 'wp-element', 'wp-i18n' ) );
            wp_enqueue_script( self::ADMIN, $this->sdk->url( $file ), $deps, $this->sdk->asset_version( $file ), true );
            $script = is_string( $this->host['script'] ?? null ) ? $this->host['script'] : '';
            if ( '' !== $script && self::ADMIN !== $script && wp_script_is( $script, 'registered' ) ) {
                wp_enqueue_script( $script );
            }
        }

        public function screen( $icon = '', $version = '' )
        {
            if ( ! $this->can() ) {
                return;
            }
            $this->android->recover( $this->host['keystore_fallback'] ?? null );
            $this->android->check_adopted( $this->connection() );
            $this->check_adopted_apple();
            $worker  = $this->simulator();
            $header  = $this->header( $icon, $version );
            $devices = $this->devices();
            $data = array(
                'product'       => $this->host['product'],
                'header'        => $header,
                'simulator'     => $worker ? $this->simulator_id() : '',
                'icon'          => $header['icon'],
                'pluginVersion' => $header['version'],
                'nonce'         => wp_create_nonce( $this->names['nonce'] ),
                'settings'      => $this->saved(),
                'app_icon'      => $this->artwork_of( 'app_icon' ),
                'app_splash'    => $this->artwork_of( 'app_splash' ),
                'builds'        => $worker ? array_merge( $worker->history(), $this->builds() ) : $this->builds(),
                'connect'       => $this->lock(),
                'broadcast'     => isset( $this->capabilities()['broadcast'] ),
                'canBuild'      => $this->can_build(),
                'android'       => $this->android->shown(),
                'app'           => $this->app_shown(),
                'phones'        => null !== $devices,
                'devicesSearch' => $devices && $devices['search'],
                'screenshots'   => $this->listed( 'screenshots' ) ? $this->screenshots() : null,
                'shots'         => $this->listed( 'screenshots' ) ? $this->shots() : null,
                'domain'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
                'secure'        => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
            ) + $this->keys();
            ?>
            <div id="wordplus-ios-builder" data-settings="<?php echo esc_attr( wp_json_encode( $data, JSON_HEX_AMP ) ); ?>"></div>
            <?php
        }
    }
}
