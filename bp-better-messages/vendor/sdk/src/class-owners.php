<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Owners' ) ) {
    final class WordPlus_SDK_Owners
    {
        const VERSIONS = array(
            'pwa'         => '0.8.2',
            'progressify' => '1.6.1',
            'superpwa'    => '2.2.50',
            'pwa-for-wp'  => '1.7.88.2',
            'onesignal'   => '3.9.4',
        );

        private static $found = null;

        public static function detect()
        {
            if ( null !== self::$found ) {
                return self::$found;
            }

            $found = array( 'manifest' => null, 'worker' => null, 'push' => '', 'beside' => array() );

            if ( class_exists( 'WP_Web_App_Manifest' ) || function_exists( 'wp_register_service_worker_script' ) ) {
                $found['manifest'] = class_exists( 'WP_Web_App_Manifest' ) ? array( 'id' => 'pwa', 'name' => 'PWA', 'filter' => 'web_app_manifest' ) : null;
                $found['worker']   = function_exists( 'wp_register_service_worker_script' ) ? array( 'id' => 'pwa', 'name' => 'PWA', 'script' => 'wp.serviceworker', 'joins' => true ) : null;
                $found['push']     = null !== $found['worker'] ? 'hosted' : '';
            } elseif ( defined( 'PROGRESSIFY_VERSION' ) || class_exists( 'DaftPlug\Progressify\Plugin' ) ) {
                $found['manifest'] = array( 'id' => 'progressify', 'name' => 'Progressify', 'filter' => 'progressify_manifest' );
                $found['worker']   = array( 'id' => 'progressify', 'name' => 'Progressify', 'script' => 'progressify_serviceworker', 'joins' => false );
                $found['push']     = 'managed';
            } elseif ( defined( 'SUPERPWA_VERSION' ) ) {
                $found['manifest'] = array( 'id' => 'superpwa', 'name' => 'SuperPWA', 'filter' => 'superpwa_manifest' );
                $found['worker']   = array( 'id' => 'superpwa', 'name' => 'SuperPWA', 'script' => 'superpwa-sw', 'joins' => true );
                $found['push']     = 'hosted';
            } elseif ( defined( 'PWAFORWP_PLUGIN_VERSION' ) ) {
                $settings = get_option( 'pwaforwp_settings', array() );
                $firebase = is_array( $settings ) && ! empty( $settings['notification_feature'] ) && isset( $settings['notification_options'] ) && 'fcm_push' === $settings['notification_options'];

                $found['manifest'] = array( 'id' => 'pwa-for-wp', 'name' => 'PWA for WP', 'filter' => 'pwaforwp_manifest' );
                $found['worker']   = array( 'id' => 'pwa-for-wp', 'name' => 'PWA for WP', 'script' => 'pwa-sw', 'joins' => ! $firebase );
                $found['push']     = $firebase ? 'blocked' : 'hosted';
            }

            if ( defined( 'ONESIGNAL_PLUGIN_URL' ) ) {
                $found['beside'][] = 'OneSignal';
            }

            $filtered = apply_filters( 'wordplus_sdk_owners', $found );

            self::$found = self::clean( is_array( $filtered ) ? $filtered : $found );

            return self::$found;
        }

        public static function reset()
        {
            self::$found = null;
        }

        private static function clean( array $found )
        {
            $manifest = isset( $found['manifest'] ) && is_array( $found['manifest'] ) && ! empty( $found['manifest']['name'] ) ? $found['manifest'] : null;
            $worker   = isset( $found['worker'] ) && is_array( $found['worker'] ) && ! empty( $found['worker']['name'] ) ? $found['worker'] : null;
            $push     = isset( $found['push'] ) && in_array( $found['push'], array( 'hosted', 'managed', 'blocked' ), true ) ? $found['push'] : '';

            if ( null !== $manifest ) {
                $manifest = array(
                    'id'     => isset( $manifest['id'] ) ? sanitize_key( (string) $manifest['id'] ) : 'site',
                    'name'   => (string) $manifest['name'],
                    'filter' => isset( $manifest['filter'] ) ? (string) $manifest['filter'] : '',
                );
            }

            if ( null !== $worker ) {
                $worker = array(
                    'id'     => isset( $worker['id'] ) ? sanitize_key( (string) $worker['id'] ) : 'site',
                    'name'   => (string) $worker['name'],
                    'script' => isset( $worker['script'] ) ? (string) $worker['script'] : '',
                    'joins'  => ! empty( $worker['joins'] ),
                );
            }

            if ( null !== $worker && '' === $push ) {
                $push = $worker['joins'] ? 'hosted' : 'blocked';
            }

            return array(
                'manifest' => $manifest,
                'worker'   => $worker,
                'push'     => $push,
                'beside'   => isset( $found['beside'] ) ? array_values( array_filter( (array) $found['beside'], 'is_string' ) ) : array(),
            );
        }
    }
}
