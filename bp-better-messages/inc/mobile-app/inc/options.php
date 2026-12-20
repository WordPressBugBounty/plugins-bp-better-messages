<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Mobile_App_Options' ) ):

    class Better_Messages_Mobile_App_Options
    {
        public $settings;
        public $defaults;

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Mobile_App_Options();
            }

            return $instance;
        }

        public function __construct(){
        }

        public function user_is_admin(): bool
        {
            return current_user_can('manage_options');
        }

        public function init(): void
        {

            $this->defaults = array(
                'iosAppName'                => 'My Messenger',
                'iosAppNameDev'             => 'My Messenger Dev',
                'androidAppNameDev'         => 'My Messenger Dev',
                'androidAppNameProd'        => 'My Messenger',
                'androidFirebaseDevAppId'   => '',
                'androidFirebaseProdAppId'  => '',
                'androidFirebaseServiceDev' => '',
                'androidPlaySigningFingerprint' => '',

                'iosAppTeamId'       => '',
                'termsAndConditions' => '',

                'appIcon'            => '',
                'appSplash'          => '',
                'appSplashColor'    => '',

                'androidNotificationIcon' => '',
                'loginLogo'          => '',
                'loginLogoDark'      => '',
                'loginLogoHeight' => '100',
                'loginMethods'    => 'both',
                'loginBackground'    => 'plain',
                'loginGlowColor'     => '',
                'loginGlowColorDark' => '',
                'loginGlowStrength'  => '20',
                'loginGlowSpread'    => '100',
                'loginGlowPosition'  => 'both',
                'signOutOnPasswordChange' => '1',
                'appLock'         => 'choice',
                'appLockAfter'    => '300',
                'accountDeletion' => 'delete',
                'screenshotOptions' => array(),

                'iosCertificateDev'  => '',
                'iosCertificateProd' => '',

                'iosBundleDev'        => '',
                'iosBundleServiceDev' => '',
                'iosBundleProd'       => '',
                'iosBundleService'    => '',

                'iosBundleBroadcast'    => '',
                'iosBundleBroadcastDev' => '',

                'iosProfileDev'      => '',
                'iosProfileServiceDev'  => '',
                'iosProfileProd'     => '',
                'iosProfileService'  => '',
            );

            $args  = get_option( 'better-messages-app-settings', array() );
            $iosApi = get_option('better-messages-app-ios-auth', false);
            $iosPush = get_option('better-messages-app-ios-push-cert', false);
            $androidApi = get_option('better-messages-app-android-auth', false);

            if( $iosApi ){
                if( $iosApi['apiKey'] ) {
                    unset($iosApi['apiKey']);
                }

                $args['iosApi'] = $iosApi;
            } else {
                $args['iosApi'] = (object) [];
            }

            if( $androidApi ){
                if( $androidApi['apiKey'] ) {
                    unset($androidApi['apiKey']);
                }

                $args['androidApi'] = $androidApi;
            } else {
                $args['androidApi'] = (object) [];
            }

            if( $iosPush ){
                $args['iosPush'] = true;
            } else {
                $args['iosPush'] = false;
            }

            $androidKeyStore = get_option('better-messages-app-android-keystore', false);

            if( $androidKeyStore ){
                $args['androidKeyStore'] = $androidKeyStore['info'];
            } else {
                $args['androidKeyStore'] = false;
            }

            $args['androidUploadFingerprint'] = Better_Messages_Mobile_App_Android::instance()->get_upload_key_fingerprint();

            $androidFirebaseDev = get_option('better-messages-app-android-firebase-dev', false);

            if( $androidFirebaseDev ){
                $data = json_decode( $androidFirebaseDev, true );

                $availableProjects = [];

                if( isset( $data['client'] ) && is_array( $data['client'] ) && count( $data['client'] ) > 0 ){
                    foreach ( $data['client'] as $client ){
                        if( isset( $client['client_info']['android_client_info']['package_name'] ) && ! empty( $client['client_info']['android_client_info']['package_name'] ) ){
                            $app_id = $client['client_info']['mobilesdk_app_id'];
                            $package_name = $client['client_info']['android_client_info']['package_name'];
                            $availableProjects[] = [ 'app_id' => $app_id, 'package_name' => $package_name ];
                        }
                    }
                }

                if ( count( $availableProjects ) > 0 ) {
                    $args['androidFirebaseDev'] = [
                        'project_info' => $data['project_info'],
                        'packages'     => $availableProjects
                    ];
                } else {
                    $args['androidFirebaseDev'] = false;
                    $args['androidFirebaseDevAppId'] = '';
                }
            } else {
                $args['androidFirebaseDev'] = false;
            }

            $androidFirebaseProd = get_option('better-messages-app-android-firebase-prod', false);

            if( $androidFirebaseProd ){
                $data = json_decode( $androidFirebaseProd, true );

                $availableProjects = [];

                if( isset( $data['client'] ) && is_array( $data['client'] ) && count( $data['client'] ) > 0 ){
                    foreach ( $data['client'] as $client ){
                        if( isset( $client['client_info']['android_client_info']['package_name'] ) && ! empty( $client['client_info']['android_client_info']['package_name'] ) ){
                            $app_id = $client['client_info']['mobilesdk_app_id'];
                            $package_name = $client['client_info']['android_client_info']['package_name'];
                            $availableProjects[] = [ 'app_id' => $app_id, 'package_name' => $package_name ];
                        }
                    }
                }

                if ( count( $availableProjects ) > 0 ) {
                    $args['androidFirebaseProd'] = [
                        'project_info' => $data['project_info'],
                        'packages'     => $availableProjects
                    ];
                } else {
                    $args['androidFirebaseProd'] = false;
                    $args['androidFirebaseProdAppId'] = '';
                }
            } else {
                $args['androidFirebaseProd'] = false;
            }

            $androidFirebaseServiceDev = get_option('better-messages-app-android-firebase-service-dev', false);

            if( $androidFirebaseServiceDev ){
                $args['androidFirebaseServiceDev'] = true;
            } else {
                $args['androidFirebaseServiceDev'] = false;
            }

            $androidFirebaseServiceProd = get_option('better-messages-app-android-firebase-service-prod', false);
            if( $androidFirebaseServiceProd ){
                $args['androidFirebaseServiceProd'] = true;
            } else {
                $args['androidFirebaseServiceProd'] = false;
            }

            $files = [
                'appIcon',
                'appSplash',
                'loginLogo',
                'loginLogoDark',
                'androidNotificationIcon'
            ];

            foreach ( $files as $file ){
                $args[$file] = get_option('better-messages-app-settings-file-' . $file, '');
                $args[$file . 'Extension'] = get_option('better-messages-app-settings-file-' . $file . '-extension', '');
            }


            $this->settings = wp_parse_args( $args, $this->defaults );
            $this->settings = array_merge( $this->settings, $this->sanitize_login_background( $this->settings ) );
            $this->settings['screenshotOptions'] = (object) $this->sanitize_screenshot_options( $this->settings['screenshotOptions'] );
        }

        public function get_settings( ?WP_REST_Request $request = null ): array
        {
            $this->init();
            return $this->settings;
        }

        public function app_values(): array
        {
            $builder = Better_Messages_Mobile_App_Builder::adopted_builder();
            $values  = $builder && method_exists( $builder, 'app_settings' ) && ! Better_Messages_Mobile_App_Builder::was_refused( 'app' ) ? $builder->app_settings() : null;

            if ( ! is_array( $values ) ) {
                $settings = get_option( 'better-messages-app-settings', array() );

                return is_array( $settings ) ? $settings : array();
            }

            unset( $values['loginLogo'], $values['loginLogoDark'] );

            foreach ( $values as $key => $value ) {
                if ( is_bool( $value ) ) {
                    $values[ $key ] = $value ? '1' : '0';
                } elseif ( is_int( $value ) || is_float( $value ) ) {
                    $values[ $key ] = (string) $value;
                }
            }

            return $values;
        }

        public function login_logo( string $key ): array
        {
            $builder = Better_Messages_Mobile_App_Builder::adopted_builder();

            if ( $builder && method_exists( $builder, 'picture' ) ) {
                $picture = $builder->picture( 'loginLogoDark' === $key ? 'login_logo_dark' : 'login_logo' );

                if ( is_array( $picture ) && ! empty( $picture['data'] ) ) {
                    return $this->inline_logo( (string) $picture['data'], strtolower( (string) ( $picture['type'] ?? '' ) ) );
                }

                if ( ! Better_Messages_Mobile_App_Builder::was_refused( 'loginLogoDark' === $key ? 'login_logo_dark' : 'login_logo' ) ) {
                    return array( 'data' => '', 'extension' => '' );
                }
            }

            return array(
                'data'      => (string) get_option( 'better-messages-app-settings-file-' . $key, '' ),
                'extension' => (string) get_option( 'better-messages-app-settings-file-' . $key . '-extension', '' ),
            );
        }

        private function inline_logo( string $data, string $type ): array
        {
            if ( in_array( $type, array( 'png', 'svg' ), true ) ) {
                return array( 'data' => $data, 'extension' => $type );
            }

            $cache = 'bm_app_login_logo_' . md5( $data );
            $png   = get_transient( $cache );

            if ( is_string( $png ) ) {
                return array( 'data' => $png, 'extension' => '' === $png ? '' : 'png' );
            }

            $png    = '';
            $bytes  = base64_decode( $data, true );
            $source = is_string( $bytes ) && '' !== $bytes ? tempnam( get_temp_dir(), 'bm-app-logo' ) : '';

            if ( $source && false !== file_put_contents( $source, $bytes ) ) {
                $editor = wp_get_image_editor( $source );

                if ( ! is_wp_error( $editor ) ) {
                    $saved = $editor->save( $source . '.png', 'image/png' );

                    if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && is_readable( $saved['path'] ) ) {
                        $png = base64_encode( (string) file_get_contents( $saved['path'] ) );
                        unlink( $saved['path'] );
                    }
                }

                unlink( $source );
            }

            set_transient( $cache, $png, DAY_IN_SECONDS );

            return array( 'data' => $png, 'extension' => '' === $png ? '' : 'png' );
        }

        public function login_logo_height(): int
        {
            $settings = $this->app_values();

            return isset( $settings['loginLogoHeight'] ) && is_numeric( $settings['loginLogoHeight'] ) ? (int) $settings['loginLogoHeight'] : 100;
        }

        public function terms_and_conditions(): string
        {
            $settings = $this->app_values();

            return isset( $settings['termsAndConditions'] ) ? (string) $settings['termsAndConditions'] : '';
        }

        public function get_login_methods(): string
        {
            $settings = $this->app_values();
            $methods  = isset( $settings['loginMethods'] ) ? (string) $settings['loginMethods'] : 'both';
            $methods  = (string) apply_filters( 'better_messages_mobile_app_login_methods', $methods );

            return in_array( $methods, array( 'both', 'website', 'password' ), true ) ? $methods : 'both';
        }

        public function sign_out_on_password_change(): bool
        {
            $settings = $this->app_values();
            $enabled  = ! isset( $settings['signOutOnPasswordChange'] ) || (string) $settings['signOutOnPasswordChange'] !== '0';

            return (bool) apply_filters( 'better_messages_mobile_app_sign_out_on_password_change', $enabled );
        }


        public function get_app_lock(): array
        {
            $settings = $this->app_values();

            $lock = apply_filters( 'better_messages_mobile_app_lock', array(
                'mode'  => isset( $settings['appLock'] ) ? (string) $settings['appLock'] : 'choice',
                'after' => isset( $settings['appLockAfter'] ) ? (int) $settings['appLockAfter'] : 300,
            ) );

            $mode  = is_array( $lock ) && isset( $lock['mode'] ) ? (string) $lock['mode'] : 'choice';
            $after = is_array( $lock ) && isset( $lock['after'] ) ? (int) $lock['after'] : 300;

            return array(
                'mode'  => in_array( $mode, array( 'off', 'choice', 'required' ), true ) ? $mode : 'choice',
                'after' => max( 0, min( DAY_IN_SECONDS, $after ) ),
            );
        }

        public function get_account_deletion(): string
        {
            $settings = $this->app_values();
            $mode     = isset( $settings['accountDeletion'] ) ? (string) $settings['accountDeletion'] : 'delete';

            if ( $this->account_deletion_off_in_buddypress() ) {
                $mode = 'off';
            }

            $mode = (string) apply_filters( 'better_messages_mobile_app_account_deletion', $mode );

            return in_array( $mode, array( 'delete', 'request', 'off' ), true ) ? $mode : 'delete';
        }

        public function account_deletion_off_in_buddypress(): bool
        {
            return function_exists( 'bp_disable_account_deletion' ) && bp_disable_account_deletion();
        }

        public function sanitize_login_background( array $settings ): array
        {
            $mode     = isset( $settings['loginBackground'] ) ? (string) $settings['loginBackground'] : 'plain';
            $position = isset( $settings['loginGlowPosition'] ) ? (string) $settings['loginGlowPosition'] : 'both';

            return array(
                'loginBackground'    => in_array( $mode, array( 'plain', 'glow' ), true ) ? $mode : 'plain',
                'loginGlowColor'     => $this->sanitize_login_color( isset( $settings['loginGlowColor'] ) ? $settings['loginGlowColor'] : '' ),
                'loginGlowColorDark' => $this->sanitize_login_color( isset( $settings['loginGlowColorDark'] ) ? $settings['loginGlowColorDark'] : '' ),
                'loginGlowStrength'  => (string) $this->sanitize_login_range( isset( $settings['loginGlowStrength'] ) ? $settings['loginGlowStrength'] : 20, 5, 60, 20 ),
                'loginGlowSpread'    => (string) $this->sanitize_login_range( isset( $settings['loginGlowSpread'] ) ? $settings['loginGlowSpread'] : 100, 50, 200, 100 ),
                'loginGlowPosition'  => in_array( $position, array( 'logo', 'top', 'both' ), true ) ? $position : 'both',
            );
        }

        public function sanitize_screenshot_options( $options ): array
        {
            $options = is_array( $options ) ? $options : array();
            $clean   = array();

            $ids = function ( $list ) {
                $out = array();

                foreach ( is_array( $list ) ? $list : array() as $id ) {
                    if ( is_string( $id ) && preg_match( '/^[a-z0-9-]{1,40}$/', $id ) && ! in_array( $id, $out, true ) ) {
                        $out[] = $id;
                    }
                }

                return array_slice( $out, 0, 20 );
            };

            if ( isset( $options['presets'] ) ) {
                $clean['presets'] = $ids( $options['presets'] );
            }

            if ( isset( $options['scenes'] ) ) {
                $clean['scenes'] = $ids( $options['scenes'] );
            }

            if ( isset( $options['variants'] ) ) {
                $clean['variants'] = array_values( array_intersect( array( 'raw', 'framed' ), is_array( $options['variants'] ) ? $options['variants'] : array() ) );
            }

            if ( isset( $options['headlines'] ) && is_array( $options['headlines'] ) ) {
                $clean['headlines'] = array();

                foreach ( $options['headlines'] as $scene => $headline ) {
                    if ( is_string( $scene ) && preg_match( '/^[a-z0-9-]{1,40}$/', $scene ) && is_string( $headline ) ) {
                        $clean['headlines'][ $scene ] = mb_substr( sanitize_text_field( $headline ), 0, 200 );
                    }
                }

                $clean['headlines'] = array_slice( $clean['headlines'], 0, 20, true );
            }

            if ( isset( $options['frame'] ) && is_array( $options['frame'] ) ) {
                $frame = array();

                foreach ( array( 'background', 'backgroundEnd', 'headlineColor' ) as $key ) {
                    if ( isset( $options['frame'][ $key ] ) ) {
                        $color = $this->sanitize_login_color( $options['frame'][ $key ] );

                        if ( $color !== '' ) {
                            $frame[ $key ] = $color;
                        }
                    }
                }

                if ( isset( $options['frame']['device'] ) ) {
                    $frame['device'] = ! in_array( $options['frame']['device'], array( false, 0, '0', 'false', '' ), true );
                }

                $clean['frame'] = $frame;
            }

            return $clean;
        }

        private function sanitize_login_color( $color ): string
        {
            $color = is_string( $color ) ? strtolower( trim( $color ) ) : '';

            return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ? $color : '';
        }

        private function sanitize_login_range( $value, int $min, int $max, int $fallback ): int
        {
            if ( ! is_numeric( $value ) ) {
                return $fallback;
            }

            return max( $min, min( $max, (int) round( (float) $value ) ) );
        }

        public function get_login_background(): array
        {
            $settings = $this->app_values();
            $settings = $this->sanitize_login_background( is_array( $settings ) ? $settings : array() );
            $settings = apply_filters( 'better_messages_mobile_app_login_background', $settings );
            $settings = $this->sanitize_login_background( is_array( $settings ) ? $settings : array() );

            return array(
                'mode'      => $settings['loginBackground'],
                'color'     => $settings['loginGlowColor'],
                'colorDark' => $settings['loginGlowColorDark'],
                'strength'  => (int) $settings['loginGlowStrength'],
                'spread'    => (int) $settings['loginGlowSpread'],
                'position'  => $settings['loginGlowPosition'],
            );
        }

        public function get_app_preview_data(): array
        {
            $design = Better_Messages_Design::instance();
            $file   = 'assets/css/app-preview.min.css';

            if ( defined( 'BM_DEV' ) && file_exists( Better_Messages()->path . 'assets/css/app-preview.css' ) ) {
                $file = 'assets/css/app-preview.css';
            }

            $version = Better_Messages()->version;

            if ( file_exists( Better_Messages()->path . $file ) ) {
                $version .= '.' . filemtime( Better_Messages()->path . $file );
            }

            return array(
                'css'         => add_query_arg( 'ver', rawurlencode( $version ), Better_Messages()->url . $file ),
                'tokens'      => $design->resolve_effective_vars( 'light' ),
                'tokensDark'  => $design->resolve_effective_vars( 'dark' ),
                'siteName'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
                'siteIcon'    => (string) get_site_icon_url( 192 ),
                'canRegister' => (bool) get_option( 'users_can_register' ),
            );
        }

        public function get_page_data(): array
        {
            $settings = $this->get_settings();

            $ios_connected     = ! empty( get_option( 'better-messages-app-ios-auth', false ) );
            $android_connected = ! empty( $settings['androidFirebaseDev'] ) || ! empty( $settings['androidFirebaseProd'] );

            $websocket = function_exists( 'Better_Messages_WebSocket' ) && Better_Messages()->functions->can_use_premium_code_premium_only();

            $site_id = class_exists( 'Better_Messages_WebSocket' ) ? Better_Messages_WebSocket()->site_id : '';

            $can_build = Better_Messages()->mobile_app && Better_Messages()->mobile_app->can_build;

            $is_premium      = better_messages_is_websocket_build();
            $can_use_premium = Better_Messages()->functions->can_use_premium_code();

            $download_url = ( $can_use_premium && ! $is_premium ) ? Better_Messages_License::ACCOUNT_URL : '';

            return array(
                'settings'      => $settings,
                'pluginVersion' => Better_Messages()->version,
                'pluginUrl'     => Better_Messages()->url,
                'adminUrl'      => admin_url(),
                'siteId'        => $site_id,
                'domain'        => Better_Messages()->functions->get_site_domain(),
                'apiUrl'        => get_rest_url(),
                'hasWebSocket'  => $websocket,
                'canBuild'         => $can_build,
                'licenseUrl'       => Better_Messages_License_Admin::instance()->can_change_license() ? admin_url( 'admin.php?page=better-messages-pricing' ) : 'https://www.better-messages.com/pricing/',
                'downloadUrl'      => $download_url,
                'canUsePremiumCode' => $can_use_premium,
                'iosConnected'     => $ios_connected,
                'androidConnected' => $android_connected,
                'nativeCallsAvailable' => $this->native_calls_available(),
                'accountDeletionOffInBuddyPress' => $this->account_deletion_off_in_buddypress(),
                'appPreview' => $this->get_app_preview_data(),
                'requiredCapabilities' => array(
                    'app'       => array( 'PUSH_NOTIFICATIONS', 'USERNOTIFICATIONS_COMMUNICATION', 'USERNOTIFICATIONS_TIMESENSITIVE', 'ASSOCIATED_DOMAINS' ),
                    'broadcast' => array( 'APP_GROUPS' ),
                ),
                'appGroupHint'  => 'group.{bundle}',
                'docsIosUrl'     => 'https://www.better-messages.com/docs/mobile-app/ios-application/',
                'docsAndroidUrl' => 'https://www.better-messages.com/docs/mobile-app/android-application/',
                'portalUrl'     => 'https://developer.apple.com/account/resources/identifiers/list',
                'contactUrl'    => admin_url( 'admin.php?page=better-messages-contact' ),
            );
        }

        public function native_calls_available(): bool
        {
            return (bool) apply_filters( 'better_messages_app_native_calls', true );
        }

        public function save_settings( WP_REST_Request $request ){
            $settings = (array) $request->get_param('settings');

            if( count( $settings ) > 0 ){
                $_settings = get_option('better-messages-app-settings', []);

                foreach( $settings as $key => $value ){
                    $_settings[$key] = $value;
                }

                if ( isset( $_settings['androidPlaySigningFingerprint'] ) ) {
                    $_settings['androidPlaySigningFingerprint'] = Better_Messages_Mobile_App_Android::normalize_fingerprint( (string) $_settings['androidPlaySigningFingerprint'] );
                }

                unset( $_settings['androidUploadFingerprint'] );

                $_settings = array_merge( $_settings, array_intersect_key( $this->sanitize_login_background( $_settings ), $_settings ) );

                if ( array_key_exists( 'screenshotOptions', $_settings ) ) {
                    $_settings['screenshotOptions'] = $this->sanitize_screenshot_options( $_settings['screenshotOptions'] );
                }

                $this->update_settings( $_settings );
            }
        }

        public function upload_file( WP_REST_Request $request ){
            $key  = $request->get_param('key');
            $files = $request->get_file_params();

            if( ! isset( $files['file'] ) ) {
                return new WP_Error(
                    'rest_error',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 406 )
                );
            }

            $file = $files['file'];

            $path = $file['tmp_name'];

            $extension = pathinfo( $file['name'], PATHINFO_EXTENSION );

            switch ( $key ){
                case 'appIcon' :
                    $size = getimagesize( $path );
                    if( ! $size ){
                        return new WP_Error(
                            'rest_error',
                            _x( 'Not possible to determine image size', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 406 )
                        );
                    }

                    $width  = $size[0];
                    $height = $size[1];

                    if( $width < 1024 || $height < 1024 || ( $width !== $height ) ){
                        return new WP_Error(
                            'rest_error',
                            sprintf(_x( 'Image must be equal height and at least %s', 'Rest API Error', 'bp-better-messages' ), '1024x1024px'),
                            array( 'status' => 406 )
                        );
                    }
                    break;
                case 'appSplash' :
                    $size = getimagesize( $path );
                    if( ! $size ){
                        return new WP_Error(
                            'rest_error',
                            _x( 'Not possible to determine image size', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 406 )
                        );
                    }

                    $width  = $size[0];
                    $height = $size[1];

                    if( $width < 2732 || $height < 2732 || ( $width !== $height ) ){
                        return new WP_Error(
                            'rest_error',
                            sprintf(_x( 'Image must be equal height and at least %s', 'Rest API Error', 'bp-better-messages' ), '2732x2732px'),
                            array( 'status' => 406 )
                        );
                    }
                    break;
                case 'androidNotificationIcon':
                    $size = getimagesize( $path );
                    if( ! $size ){
                        return new WP_Error(
                            'rest_error',
                            _x( 'Not possible to determine image size', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 406 )
                        );
                    }

                    $width  = $size[0];
                    $height = $size[1];

                    if( $width != 96 || $height != 96 ) {
                        return new WP_Error(
                            'rest_error',
                            sprintf(_x('Image must be exactly %s', 'Rest API Error', 'bp-better-messages'), '96x96px'),
                            array('status' => 406)
                        );
                    }

                    if( ! function_exists('imagecreatefrompng') || ! function_exists('imagesx') || ! function_exists('imagesy') || ! function_exists('imagecolorat') || ! function_exists('imagecolorsforindex') ){
                        return new WP_Error(
                            'rest_error',
                            'GD library is not available in your PHP installation',
                            array( 'status' => 406 )
                        );
                    }

                    $img = imagecreatefrompng($path);

                    if( ! $img ){
                        return new WP_Error(
                            'rest_error',
                            _x( 'Image must be PNG', 'Rest API Error', 'bp-better-messages' ),
                            array( 'status' => 406 )
                        );
                    }

                    $width = imagesx($img);
                    $height = imagesy($img);

                    for ($y = 0; $y < $height; $y++) {
                        for ($x = 0; $x < $width; $x++) {
                            $rgba = imagecolorat($img, $x, $y);
                            $colors = imagecolorsforindex($img, $rgba);

                            if ($colors['alpha'] === 127) {
                                continue;
                            }

                            if ($colors['red'] !== 255 || $colors['green'] !== 255 || $colors['blue'] !== 255) {
                                return new WP_Error(
                                    'rest_error',
                                    _x( 'Image must have only white and transparent pixels', 'Rest API Error', 'bp-better-messages' ),
                                    array( 'status' => 406 )
                                );
                            }
                        }
                    }
                    break;
            }

            $file_content = base64_encode(file_get_contents($path));

            update_option('better-messages-app-settings-file-' . $key, $file_content, false );
            update_option('better-messages-app-settings-file-' . $key . '-extension', $extension, false );

            return $file_content;
        }

        public function delete_file( WP_REST_Request $request ){
            $key  = $request->get_param('key');
            delete_option('better-messages-app-settings-file-' . $key);
            delete_option('better-messages-app-settings-file-' . $key . '-extension');
            return true;
        }

        public function update_settings( $_settings ){
            update_option('better-messages-app-settings', $_settings, false);
        }
    }

endif;

function Better_Messages_Mobile_App_Options()
{
    return Better_Messages_Mobile_App_Options::instance();
}
