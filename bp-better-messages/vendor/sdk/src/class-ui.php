<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_UI' ) ) {
    final class WordPlus_SDK_UI
    {
        const UI = 'wordplus-ui';

        const PAGES = 'wordplus-sdk-pages';

        const SURVEY = 'wordplus-sdk-survey';

        const OPTIN = 'wordplus-sdk-optin';

        const UPGRADE = 'wordplus-sdk-upgrade';

        const UPGRADE_TRIAL = 'wordplus-sdk-upgrade-trial';

        const SUPPORT = 'wordplus-sdk-support';
        const SUPPORT_ASSISTANT = 'wordplus-sdk-support-assistant';

        const PARTS = array(
            'data'    => false,
            'ai'      => false,
            'builder' => false,
            'start'   => false,
            'icons'   => false,
            'people'  => false,
            'secret'  => false,
            'files'   => false,
            'week'    => false,
            'status'  => false,
        );

        const SCHEMES = array(
            'fresh'     => array( '#2271b1', '#135e96', '#0a4b78' ),
            'light'     => array( '#007cba', '#006ba1', '#005a87' ),
            'modern'    => array( '#3858e9', '#2145e6', '#183ad6' ),
            'blue'      => array( '#437aa8', '#3c6d96', '#346084' ),
            'coffee'    => array( '#916745', '#805b3d', '#6e4e35' ),
            'ectoplasm' => array( '#646c3e', '#555c35', '#464c2b' ),
            'midnight'  => array( '#cf4339', '#c0382f', '#ab322a' ),
            'ocean'     => array( '#567958', '#4b6a4d', '#415b42' ),
            'sunrise'   => array( '#ad631e', '#97571a', '#824a16' ),
        );

        private static $page = null;

        public static function register_hooks()
        {
            if ( ! has_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ) ) ) {
                add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 0 );
            }
        }

        public static function asset_version( $relative )
        {
            return WordPlus_SDK::instance()->asset_version( $relative );
        }

        public static function register()
        {
            if ( wp_script_is( self::UI, 'registered' ) ) {
                return;
            }

            $sdk  = WordPlus_SDK::instance();
            $i18n = $sdk->i18n();

            wp_register_script( self::UI, $sdk->url( 'ui/ui.min.js' ), $i18n->deps( self::UI, array( 'wp-element', 'wp-i18n' ) ), self::asset_version( 'ui/ui.min.js' ), true );
            wp_register_style( self::UI, $sdk->url( 'ui/ui.min.css' ), array(), self::asset_version( 'ui/ui.min.css' ) );

            wp_add_inline_script( self::UI, 'window.wordplusUiRest = ' . wp_json_encode( array(
                'users' => esc_url_raw( rest_url( 'wordplus/v1/users' ) ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
            ) ) . ';', 'before' );

            wp_add_inline_script( self::UI, 'window.wordplusUiTimeFormat = ' . wp_json_encode( (string) get_option( 'time_format' ) ) . ';', 'before' );

            wp_add_inline_script( self::UI, 'window.wordplusUiCopy = ' . wp_json_encode( self::copy() ) . ';', 'before' );

            $scheme = self::scheme_css();

            if ( '' !== $scheme ) {
                wp_add_inline_style( self::UI, $scheme );
            }

            $sdk->assets();
            $parts = array();

            foreach ( self::PARTS as $part => $style ) {
                $parts[ $part ] = array( 'js' => 'ai' === $part ? self::ai_script( $sdk ) : $sdk->asset_url( 'ui/ui-' . $part . '.min.js' ) );

                if ( $style ) {
                    $parts[ $part ]['css'] = $sdk->asset_url( 'ui/ui-' . $part . '.min.css' );
                }
            }

            wp_add_inline_script( self::UI, 'window.wordplusUiParts = ' . wp_json_encode( $parts ) . ';', 'before' );

            if ( $sdk->has_part( 'ai' ) ) {
                require_once $sdk->path( 'src/class-ai.php' );

                if ( method_exists( 'WordPlus_SDK_AI_Loader', 'search_words' ) ) {
                    wp_add_inline_script( self::UI, 'window.wordplusUiWords = ' . wp_json_encode( array( 'ai' => WordPlus_SDK_AI_Loader::search_words() ) ) . ';', 'before' );
                }
            }

            wp_register_script( self::PAGES, $sdk->url( 'pages/pages.min.js' ), $i18n->deps( self::PAGES, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'pages/pages.min.js' ), true );
            wp_register_style( self::PAGES, $sdk->url( 'pages/pages.min.css' ), array( self::UI ), self::asset_version( 'pages/pages.min.css' ) );

            wp_register_script( self::SURVEY, $sdk->url( 'tracking/survey.min.js' ), $i18n->deps( self::SURVEY, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'tracking/survey.min.js' ), true );
            wp_register_style( self::SURVEY, $sdk->url( 'tracking/survey.min.css' ), array( self::UI ), self::asset_version( 'tracking/survey.min.css' ) );

            wp_register_script( self::OPTIN, $sdk->url( 'tracking/optin.min.js' ), $i18n->deps( self::OPTIN, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'tracking/optin.min.js' ), true );
            wp_register_style( self::OPTIN, $sdk->url( 'tracking/optin.min.css' ), array( self::UI ), self::asset_version( 'tracking/optin.min.css' ) );

            if ( $sdk->has_part( 'upgrade' ) ) {
                wp_register_script( self::UPGRADE, $sdk->url( 'upgrade/upgrade.min.js' ), $i18n->deps( self::UPGRADE, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'upgrade/upgrade.min.js' ), true );
                wp_register_style( self::UPGRADE, $sdk->url( 'upgrade/upgrade.min.css' ), array( self::UI ), self::asset_version( 'upgrade/upgrade.min.css' ) );
            }

            if ( $sdk->has_part( 'upgrade' ) && $sdk->has_part( 'upgrade-trial' ) ) {
                wp_register_script( self::UPGRADE_TRIAL, $sdk->url( 'upgrade/upgrade-trial.min.js' ), $i18n->deps( self::UPGRADE_TRIAL, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'upgrade/upgrade-trial.min.js' ), true );
            }

            if ( $sdk->has_part( 'support' ) && $sdk->has_part( 'support-assistant' ) ) {
                wp_register_script( self::SUPPORT_ASSISTANT, $sdk->url( 'support/support-assistant.min.js' ), $i18n->deps( self::SUPPORT_ASSISTANT, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'support/support-assistant.min.js' ), true );
            }

            if ( $sdk->has_part( 'support' ) ) {
                wp_register_script( self::SUPPORT, $sdk->url( 'support/support.min.js' ), $i18n->deps( self::SUPPORT, array( self::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), self::asset_version( 'support/support.min.js' ), true );
                wp_register_style( self::SUPPORT, $sdk->url( 'support/support.min.css' ), array( self::UI ), self::asset_version( 'support/support.min.css' ) );
            }
        }

        private static function ai_script( $sdk )
        {
            $file = 'ui/ui-ai.min.js';
            $copy = $sdk->has_part( 'ai' ) ? $sdk->part_copy( 'ai' ) : '';

            if ( '' === $copy || file_exists( $sdk->path( $file ) ) || ! file_exists( $copy . '/' . $file ) ) {
                return $sdk->asset_url( $file );
            }

            return WordPlus_SDK_Assets::versioned( plugins_url( $file, $copy . '/start.php' ), (string) filemtime( $copy . '/' . $file ) );
        }

        public static function copy()
        {
            $sdk    = WordPlus_SDK::instance();
            $folder = rtrim( $sdk->path(), '/' );
            $stamps = isset( $GLOBALS['wordplus_sdk_stamps'] ) && is_array( $GLOBALS['wordplus_sdk_stamps'] ) ? $GLOBALS['wordplus_sdk_stamps'] : array();
            $from   = function_exists( 'wordplus_sdk_lacking' ) ? wordplus_sdk_lacking( $folder ) : array();

            return array(
                'plugin'  => isset( $from['plugin'] ) ? (string) $from['plugin'] : '',
                'version' => $sdk->version(),
                'stamp'   => isset( $stamps[ $folder ] ) && is_numeric( $stamps[ $folder ] ) ? (int) $stamps[ $folder ] : 0,
            );
        }

        public static function scheme_css( $scheme = null )
        {
            $styles = wp_styles();

            if ( isset( $styles->registered['wp-admin'] ) && in_array( 'wp-base-styles', (array) $styles->registered['wp-admin']->deps, true ) ) {
                return '';
            }

            $scheme = null === $scheme ? (string) get_user_option( 'admin_color' ) : (string) $scheme;

            if ( ! isset( self::SCHEMES[ $scheme ] ) ) {
                return '';
            }

            $names = array( '--wp-admin-theme-color', '--wp-admin-theme-color-darker-10', '--wp-admin-theme-color-darker-20' );
            $css   = '';

            foreach ( self::SCHEMES[ $scheme ] as $index => $color ) {
                $rgb  = implode( ', ', array_map( 'hexdec', str_split( substr( $color, 1 ), 2 ) ) );
                $css .= $names[ $index ] . ':' . $color . ';' . $names[ $index ] . '--rgb:' . $rgb . ';';
            }

            return ':where(body.admin-color-' . $scheme . '){' . $css . '}';
        }

        public static function enqueue_optin( array $data )
        {
            add_action( 'admin_enqueue_scripts', function () use ( $data ) {
                self::register();
                wp_enqueue_script( self::OPTIN );
                wp_enqueue_style( self::OPTIN );
                wp_add_inline_script( self::OPTIN, 'window.wordplusSdkOptin = ' . wp_json_encode( $data ) . ';', 'before' );
            } );

            add_filter( 'admin_body_class', function ( $classes ) {
                return $classes . ' wplus-screen';
            } );
        }

        public static function enqueue_upgrade( array $data, $trial = false )
        {
            add_action( 'admin_enqueue_scripts', function () use ( $data, $trial ) {
                self::register();
                $script = $trial && wp_script_is( self::UPGRADE_TRIAL, 'registered' ) ? self::UPGRADE_TRIAL : self::UPGRADE;
                wp_enqueue_script( $script );
                wp_enqueue_style( self::UPGRADE );
                wp_add_inline_script( $script, 'window.wordplusSdkUpgrade = ' . wp_json_encode( $data ) . ';', 'before' );
            } );

            add_filter( 'admin_body_class', function ( $classes ) {
                return $classes . ' wplus-screen';
            } );
        }

        public static function enqueue_support( array $data, $assistant = false )
        {
            add_action( 'admin_enqueue_scripts', function () use ( $data, $assistant ) {
                self::register();
                $script = $assistant && wp_script_is( self::SUPPORT_ASSISTANT, 'registered' ) ? self::SUPPORT_ASSISTANT : self::SUPPORT;
                wp_enqueue_script( $script );
                wp_enqueue_style( self::SUPPORT );
                wp_add_inline_script( $script, 'window.wordplusSdkSupport = ' . wp_json_encode( $data ) . ';', 'before' );
            } );

            add_filter( 'admin_body_class', function ( $classes ) {
                return $classes . ' wplus-screen';
            } );
        }

        public static function enqueue_survey( array $data )
        {
            self::register();
            wp_enqueue_script( self::SURVEY );
            wp_enqueue_style( self::SURVEY );
            wp_add_inline_script( self::SURVEY, 'window.wordplusSdkSurvey = ' . wp_json_encode( $data ) . ';', 'before' );
        }

        public static function enqueue()
        {
            self::register();
            wp_enqueue_script( self::UI );
            wp_enqueue_style( self::UI );
        }

        public static function enqueue_page( array $data )
        {
            self::$page = $data;

            add_action( 'admin_enqueue_scripts', function () {
                self::register();
                wp_enqueue_script( self::PAGES );
                wp_enqueue_style( self::PAGES );
                wp_add_inline_script( self::PAGES, 'window.wordplusSdkPage = ' . wp_json_encode( self::$page ) . ';', 'before' );
            } );

            add_filter( 'admin_body_class', function ( $classes ) {
                return $classes . ' wplus-screen';
            } );
        }
    }
}
