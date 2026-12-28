<?php

defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Mobile_App' ) ):

    class Better_Messages_Mobile_App
    {
        public $database;

        public $settings;

        public $admin;

        public $hooks;

        public $functions;

        public $auth;

        public $jwt;

        public $ios;

        public $android;

        public $pushs;

        public $builds;

        public $devices;

        public $screenshots;

        public $scripts;

        public $builder;

        public $bootstrap;

        public $web_signin;

        public $sessions;

        public $links;

        public $account;

        public $poly_app;

        public $wallet;

        public $path;

        public $devices_table;

        public $builds_table;

        public $cache_group = 'bm_messages_mobile';

        public $is_active = false;

        public $can_build = false;

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Mobile_App();
            }

            return $instance;
        }

        public function __construct(){

            global $wpdb;

            $prefix = apply_filters( 'bp_core_get_table_prefix', $wpdb->base_prefix );

            $this->path = trailingslashit(dirname(__FILE__)) ;

            $this->devices_table = $prefix . 'bm_app_devices';

            $this->builds_table = $prefix . 'bm_app_builds';

            $this->can_build = Better_Messages()->functions->can_use_premium_code_premium_only()
                && file_exists( $this->path . 'inc/pushs.php' );

            $this->is_active = $this->can_build;

            require_once($this->path . 'inc/database.php');
            $this->database = Better_Messages_Mobile_App_Database::instance();

            require_once($this->path . 'inc/options.php');
            $this->settings = Better_Messages_Mobile_App_Options();

            require_once($this->path . 'admin/admin.php');
            $this->admin = Better_Messages_Mobile_App_Admin();

            require_once($this->path . 'inc/jwt.php');
            $this->jwt = Better_Messages_Mobile_App_JWT();

            require_once($this->path . 'inc/ios.php');
            $this->ios = Better_Messages_Mobile_App_IOS();

            require_once($this->path . 'inc/android.php');
            $this->android = Better_Messages_Mobile_App_Android::instance();

            require_once($this->path . 'inc/builds.php');
            $this->builds = Better_Messages_Mobile_App_Builds::instance();

            require_once($this->path . 'inc/devices.php');
            $this->devices = Better_Messages_Mobile_App_Devices::instance();

            require_once($this->path . 'inc/screenshots.php');
            $this->screenshots = Better_Messages_Mobile_App_Screenshots::instance();

            require_once($this->path . 'inc/builder.php');
            $this->builder = Better_Messages_Mobile_App_Builder::instance();

            if( ! $this->can_build ) return;

            require_once($this->path . 'inc/hooks.php');
            $this->hooks = Better_Messages_Mobile_App_Hooks();

            require_once($this->path . 'inc/functions.php');
            $this->functions = Better_Messages_Mobile_App_Functions();

            require_once ($this->path . 'inc/scripts.php');
            $this->scripts = Better_Messages_Mobile_App_Scripts();

            require_once($this->path . 'inc/bootstrap.php');
            $this->bootstrap = Better_Messages_Mobile_App_Bootstrap::instance();

            require_once($this->path . 'inc/auth.php');
            $this->auth = Better_Messages_Mobile_App_Auth();

            require_once($this->path . 'inc/web-signin.php');
            $this->web_signin = Better_Messages_Mobile_App_Web_Signin::instance();

            require_once($this->path . 'inc/sessions.php');
            $this->sessions = Better_Messages_Mobile_App_Sessions::instance();

            require_once($this->path . 'inc/links.php');
            $this->links = Better_Messages_Mobile_App_Links::instance();

            require_once($this->path . 'inc/account.php');
            $this->account = Better_Messages_Mobile_App_Account::instance();

            require_once ($this->path . 'inc/pushs.php');
            $this->pushs = Better_Messages_Mobile_App_Pushs();

            require_once ($this->path . 'inc/poly-app.php');
            $this->poly_app = Better_Messages_Mobile_App_Poly_App();

            require_once ($this->path . 'inc/wallet.php');
            $this->wallet = Better_Messages_Mobile_App_Wallet::instance();
        }
    }

endif;

function Better_Messages_Mobile_App()
{
    return Better_Messages_Mobile_App::instance();
}
