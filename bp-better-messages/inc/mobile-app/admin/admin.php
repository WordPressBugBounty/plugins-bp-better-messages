<?php

defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Mobile_App_Admin' ) ):

    class Better_Messages_Mobile_App_Admin
    {

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Mobile_App_Admin();
            }

            return $instance;
        }

        public function __construct(){
            add_action( 'admin_menu', array( $this, 'settings_page' ), 20 );
            add_action( 'admin_notices', array( $this, 'core_notice' ) );
            add_action( 'admin_init', array( $this, 'dismiss_core_notice' ) );
        }

        public function dismiss_core_notice(){
            if( ! isset( $_GET['bm_dismiss_app_core'] ) || ! current_user_can( 'manage_options' ) ){
                return;
            }

            check_admin_referer( 'bm_dismiss_app_core' );

            update_user_meta( get_current_user_id(), 'bm_app_core_notice_dismissed', absint( $_GET['bm_dismiss_app_core'] ) );

            wp_safe_redirect( remove_query_arg( array( 'bm_dismiss_app_core', '_wpnonce' ) ) );
            exit;
        }

        public function core_notice(){
            if( ! current_user_can( 'manage_options' ) ){
                return;
            }

            if( ! Better_Messages_Mobile_App()->can_build ){
                return;
            }

            $screen = get_current_screen();

            if( $screen && strpos( $screen->id, 'better-messages-mobile-app' ) !== false ){
                return;
            }

            $state = Better_Messages_Mobile_App_Builder::adopted_builder()
                ? get_option( Better_Messages_Mobile_App_Builder::OUTDATED, false )
                : get_option( 'better-messages-app-outdated-builds', false );

            if( ! is_array( $state ) || empty( $state['builds'] ) || empty( $state['revision'] ) ){
                return;
            }

            if( (int) get_user_meta( get_current_user_id(), 'bm_app_core_notice_dismissed', true ) >= (int) $state['revision'] ){
                return;
            }

            $labels = array();

            foreach( $state['builds'] as $build ){
                $labels[] = ( $build['platform'] === 'ios' ? 'iOS' : 'Android' ) . ' ' . ( $build['type'] === 'production'
                    ? _x( 'production', 'Admin notice', 'bp-better-messages' )
                    : _x( 'development', 'Admin notice', 'bp-better-messages' ) );
            }

            $page_url    = admin_url( 'admin.php?page=better-messages-mobile-app#/overview' );
            $dismiss_url = wp_nonce_url( add_query_arg( 'bm_dismiss_app_core', (int) $state['revision'] ), 'bm_dismiss_app_core' );

            echo '<div class="notice notice-warning"><p><b>Better Messages</b> ';
            echo sprintf(
                esc_html_x( 'A newer version of the mobile app is available (app revision %1$d). Your %2$s builds carry an older one — build again and submit the new build to the stores.', 'Admin notice', 'bp-better-messages' ),
                (int) $state['revision'],
                esc_html( implode( ', ', $labels ) )
            );

            if( ! empty( $state['notes'] ) ){
                echo ' <i>' . esc_html( $state['notes'] ) . '</i>';
            }

            echo '</p><p class="wordplus-notice-actions"><a class="button button-primary" href="' . esc_url( $page_url ) . '">' . esc_html_x( 'Open the Mobile App page', 'Admin notice', 'bp-better-messages' ) . '</a>';
            echo ' <a class="button" href="' . esc_url( $dismiss_url ) . '">' . esc_html_x( 'Dismiss for this version', 'Admin notice', 'bp-better-messages' ) . '</a>';
            echo '</p></div>';
        }

        public function settings_page(){
            $host    = Better_Messages_Mobile_App_Builder::instance();
            $builder = Better_Messages_Mobile_App_Builder::builder();
            $title   = _x('Mobile App', 'Admin Menu', 'bp-better-messages');

            if( ! $builder ){
                add_submenu_page( 'better-messages', $title, $title, 'manage_options', Better_Messages_Mobile_App_Builder::PAGE, array( $host, 'fallback_page' ), 5 );
                return;
            }

            $hook = add_submenu_page( 'better-messages', $title, $title, 'manage_options', Better_Messages_Mobile_App_Builder::PAGE, array( $builder, 'screen' ), 5 );

            if( $hook ){
                add_action( 'load-' . $hook, array( $host, 'page_load' ) );
                add_action( 'load-' . $hook, array( $builder, 'submit' ) );
            }
        }
    }

endif;

function Better_Messages_Mobile_App_Admin()
{
    return Better_Messages_Mobile_App_Admin::instance();
}
