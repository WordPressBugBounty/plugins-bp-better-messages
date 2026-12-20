<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_No_Licence' ) ) {

    final class WordPlus_SDK_No_Licence
    {
        private $store;

        public function __construct( $store = '', $sdk = null )
        {
            $this->store = (string) $store;
        }

        private static function refusal()
        {
            return new WP_Error( 'no_licensing', 'no_licensing', array( 'status' => 404 ) );
        }

        public function event( $kind )
        {
            return 'wordplus_sdk_' . sanitize_key( (string) $kind ) . '_none';
        }

        public function option()
        {
            return '';
        }

        public function lead()
        {
            return null;
        }

        public function on_init()
        {
        }

        public function maybe_refresh_stale()
        {
        }

        public function check_due()
        {
            return false;
        }

        public function maybe_check_in_plugins()
        {
        }

        public function server()
        {
            return WordPlus_SDK::instance()->server();
        }

        public function get()
        {
            return array();
        }

        public function is_network()
        {
            return false;
        }

        public function per_site_addresses()
        {
            return false;
        }

        public function url()
        {
            return site_url();
        }

        public function get_key()
        {
            return '';
        }

        public function is_forced()
        {
            return false;
        }

        public function is_active()
        {
            return false;
        }

        public function get_activation_id()
        {
            return 0;
        }

        public function site_credentials()
        {
            return null;
        }

        public function copy_source()
        {
            return null;
        }

        public function copy_state()
        {
            return null;
        }

        public function answer_copy( $answer )
        {
            return self::refusal();
        }

        public function realtime_credentials()
        {
            return null;
        }

        public function builder_only()
        {
            return false;
        }

        public function activate( $key, $plugin = null, $copy = null, $replace = '' )
        {
            return self::refusal();
        }

        public function rotate_secret( $end_previous = false )
        {
            return self::refusal();
        }

        public function recover()
        {
            return false;
        }

        public function signed_request( $path, $body )
        {
            return self::refusal();
        }

        public function freemius_site_install( $key )
        {
            return self::refusal();
        }

        public function waiting_gone( array $answer, $slug, $url )
        {
            return null;
        }

        public function store_purchase( $answer, $plugin = null )
        {
            return false;
        }

        public function deactivate()
        {
            return self::refusal();
        }

        public function refresh()
        {
            return self::refusal();
        }

        public function refused( $slug )
        {
            return null;
        }

        public function sites()
        {
            return self::refusal();
        }

        public function maybe_migrate()
        {
        }

        public function maybe_migrate_site()
        {
        }

        public function verify_migration()
        {
        }

        public function read_freemius()
        {
            return null;
        }

        public function uid()
        {
            return '';
        }

        public function request( $path, $body, $sign = false, $credentials = null )
        {
            return self::refusal();
        }
    }
}

if ( ! class_exists( 'WordPlus_SDK_No_Trial' ) ) {

    final class WordPlus_SDK_No_Trial
    {
        public function __construct( $product = null )
        {
        }

        public function admin_hooks()
        {
        }

        public function previewing()
        {
            return false;
        }

        public function offer()
        {
            return null;
        }

        public function in_menu()
        {
            return false;
        }

        public function used()
        {
            return false;
        }

        public function remember( $pricing )
        {
        }

        public function notice()
        {
        }

        public function handle_link()
        {
        }
    }
}
