<?php
/*
    @wordpress-plugin
    Plugin Name: Better Messages
    Plugin URI: https://www.wordplus.org
    Description: Realtime private messaging system for WordPress
    Version: 3.3.9
    Author: WordPlus
    Author URI: https://www.wordplus.org
    Requires PHP: 7.4
    Requires at least: 6.2
    License: GPLv3
    Text Domain: bp-better-messages
    Domain Path: /languages/
*/
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages' ) ) {
    class Better_Messages
    {
        public  $version = '3.3.9';

        public  $db_version = '3.0.0';

        public  $realtime;

        public  $path;

        public  $url;

        public  $settings;

        public  $options;

        public  $functions;

        public  $shortcodes;

        public $api;
        public  $stickers;

        public  $mentions;

        public  $giphy;

        public  $urls ;

        public  $files ;


        public $mini_list;

        public $navigation;

        public $emoji;

        public  $chats ;

        public  $notifications ;

        public  $notification_levels ;

        public  $push_content ;

        public  $tab ;

        public  $hooks ;

        public $groups;

        public $user_config;

        public $moderation;

        public $anti_spam;

        public $requests;

        public $users;

        public $guests;

        public $encryption;

        public $network;

        public $cleaner;

        public $system_messages;

        public $bulk_sender;

        public $capabilities;

        public  $websocket = false ;

        public $calls = false;

        public $group_calls = false;

        public $ai = false;

        public $e2e = false;

        public $blocks = false;
        public $privacy = false;

        public $storage = false;

        public $worker = false;

        public $abilities = false;

        public $mobile_app = false;

        public $script_variables;

        public static function instance()
        {
            static  $instance = null ;

            if ( null === $instance ) {
                $instance = new Better_Messages();
                $instance->setup_vars();
                $instance->setup_actions();
                $instance->setup_classes();
            }

            return $instance;
        }

        public function setup_vars()
        {
            global  $wpdb ;
            $wpdb->__set( 'bm_threadmeta', bm_get_table('threadsmeta') );
            $wpdb->__set( 'bm_messagemeta', bm_get_table('meta') );
            $this->realtime = false;
            $this->path = plugin_dir_path( __FILE__ );
            $this->url  = plugin_dir_url( __FILE__ );
        }

        private $removed_members = array();

        private $removed_member_advice = array(
            'customize' => 'Colors and sizes are set in the Appearance tab.'
        );

        public function __get( $name )
        {
            if ( ! isset( $this->removed_member_advice[ $name ] ) ) {
                return null;
            }

            if ( ! isset( $this->removed_members[ $name ] ) ) {
                require_once __DIR__ . '/inc/classes/removed-member.php';

                $this->removed_members[ $name ] = new Better_Messages_Removed_Member(
                    'Better_Messages()->' . $name,
                    $this->removed_member_advice[ $name ]
                );
            }

            return $this->removed_members[ $name ];
        }

        public function __isset( $name )
        {
            return isset( $this->removed_member_advice[ $name ] );
        }

        public function setup_actions()
        {
            $this->require_files();

            add_action( 'wp_enqueue_scripts', array( $this, 'load_scripts' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'load_admin_scripts' ) );
            add_action( 'init', array( $this, 'load_text_domain' ) );

            Better_Messages_Asset_Versions();
        }

        public function require_files()
        {
            require_once __DIR__ . '/inc/classes/message.php';
            require_once __DIR__ . '/inc/classes/thread.php';
            require_once __DIR__ . '/inc/functions-global.php';
            require_once __DIR__ . '/inc/html-tag-processor.php';
            require_once __DIR__ . '/inc/worker.php';
            require_once __DIR__ . '/inc/asset-versions.php';
            require_once __DIR__ . '/inc/functions.php';
            require_once __DIR__ . '/inc/network.php';
            require_once __DIR__ . '/inc/encryption.php';
            require_once __DIR__ . '/inc/encryption-files.php';
            if ( class_exists( 'BP_Component' ) ) {
                require_once __DIR__ . '/inc/component.php';
            }

            require_once __DIR__ . '/inc/bad-words.php';
            require_once __DIR__ . '/inc/hooks.php';
            require_once __DIR__ . '/inc/users.php';
            require_once __DIR__ . '/inc/options.php';
            require_once __DIR__ . '/inc/notifications.php';
            require_once __DIR__ . '/inc/notification-levels.php';
            require_once __DIR__ . '/inc/push-content.php';
            require_once __DIR__ . '/inc/chats.php';
            require_once __DIR__ . '/inc/chat-room-previews.php';
            require_once __DIR__ . '/inc/mini-list.php';
            require_once __DIR__ . '/inc/navigation.php';
            require_once __DIR__ . '/inc/offers.php';
            require_once __DIR__ . '/inc/user-config.php';
            require_once __DIR__ . '/inc/shortcodes.php';
            require_once __DIR__ . '/inc/rest-api.php';
            require_once __DIR__ . '/inc/capabilities.php';
            require_once __DIR__ . '/inc/translations/translations.php';
            require_once __DIR__ . '/inc/cleaner.php';
            require_once __DIR__ . '/inc/system-messages.php';
            require_once __DIR__ . '/inc/bulk-sender.php';
            require_once __DIR__ . '/inc/scheduled-messages.php';
            require_once __DIR__ . '/inc/refused-messages.php';
            require_once __DIR__ . '/inc/message-addresses.php';
            require_once __DIR__ . '/inc/message-quotes.php';
            require_once __DIR__ . '/inc/transcripts.php';
            require_once __DIR__ . '/inc/group-calls-log.php';
            require_once __DIR__ . '/inc/moderation.php';
            require_once __DIR__ . '/inc/anti-spam.php';
            require_once __DIR__ . '/inc/anti-spam-admin.php';
            require_once __DIR__ . '/inc/message-requests.php';
            require_once __DIR__ . '/inc/guests.php';
            require_once __DIR__ . '/inc/profiles.php';
            require_once __DIR__ . '/inc/guest-joins.php';
            require_once __DIR__ . '/inc/design.php';
            require_once __DIR__ . '/inc/assistant.php';
            require_once __DIR__ . '/inc/get-started.php';
            require_once __DIR__ . '/addons/urls.php';
            require_once __DIR__ . '/addons/files.php';
            require_once __DIR__ . '/addons/locked/files.php';
            require_once __DIR__ . '/addons/locked/many.php';
            require_once __DIR__ . '/addons/locked/requests.php';
            require_once __DIR__ . '/addons/locked/locked.php';
            require_once __DIR__ . '/inc/storage/storage.php';
            require_once __DIR__ . '/inc/storage/admin.php';
            require_once __DIR__ . '/inc/storage/direct-upload.php';
            require_once __DIR__ . '/inc/storage/library.php';
            require_once __DIR__ . '/addons/pickers.php';
            require_once __DIR__ . '/addons/sdk-front.php';
            require_once __DIR__ . '/addons/emojis.php';
            require_once __DIR__ . '/addons/mentions.php';
            require_once __DIR__ . '/addons/stickers/stickers.php';
            require_once __DIR__ . '/addons/stickers/stipop.php';
            require_once __DIR__ . '/addons/giphy.php';
            require_once __DIR__ . '/addons/reactions.php';
            require_once __DIR__ . '/addons/location.php';
            require_once __DIR__ . '/addons/privacy.php';

            require_once __DIR__ . '/addons/ai/ai.php';
            require_once __DIR__ . '/inc/blocks/blocks.php';

            if ( class_exists( 'WP_Ability' ) ) {
                require_once __DIR__ . '/inc/abilities/abilities.php';
            }

            require_once Better_Messages()->path . 'vendor/AES256.php';
            require_once Better_Messages()->path . 'vendor/randomizer/randomizer-start.php';
            require_once Better_Messages()->path . 'vendor/random-name-generator/random-name-generator.php';
        }


        public function setup_classes()
        {
            $this->worker = Better_Messages_Worker();
            $this->functions = Better_Messages_Functions();
            $this->network = Better_Messages_Network();
            $this->encryption = Better_Messages_Encryption();
            Better_Messages_Encryption_Files::instance();
            $this->options = Better_Messages_Options();
            $this->load_options();
            $this->prime_options();
            $this->hooks = Better_Messages_Hooks();
            $this->users  = Better_Messages_Users();
            $this->guests = Better_Messages_Guests();
            Better_Messages_Profiles();
            Better_Messages_Guest_Joins();

            $this->notifications = Better_Messages_Notifications();
            $this->notification_levels = Better_Messages_Notification_Levels();
            $this->push_content = Better_Messages_Push_Content();
            $this->chats = Better_Messages_Chats();
            $this->mini_list = Better_Messages_Mini_List();
            $this->navigation = Better_Messages_Navigation();
            $this->files = Better_Messages_Files();
            $this->storage = Better_Messages_Storage();
            Better_Messages_Storage_Admin();
            Better_Messages_Storage_Direct_Upload();
            Better_Messages_Storage_Library();

            if ( $this->settings['searchAllUsers'] === '1' && !defined( 'BP_MESSAGES_AUTOCOMPLETE_ALL' ) ) {
                define( 'BP_MESSAGES_AUTOCOMPLETE_ALL', true );
            }

            $this->capabilities = Better_Messages_Capabilities();
            $this->urls         = Better_Messages_Urls();
            $this->emoji        = Better_Messages_Emojis();
            $this->mentions     = Better_Messages_Mentions();
            $this->stickers     = Better_Messages_Stickers();
            $this->giphy        = Better_Messages_Giphy();
            $this->user_config  = Better_Messages_User_Config();
            $this->shortcodes   = Better_Messages_Shortcodes();
            $this->api          = Better_Messages_Rest_Api();
            $this->cleaner      = Better_Messages_Cleaner();
            $this->system_messages = Better_Messages_System_Messages();
            $this->bulk_sender  = Better_Messages_Bulk_Sender();
            Better_Messages_Scheduled_Messages();
            Better_Messages_Refused_Messages();
            Better_Messages_Message_Addresses();
            Better_Messages_Message_Quotes();
            Better_Messages_Chat_Room_Previews();
            Better_Messages_Transcripts();
            Better_Messages_Group_Calls_Log();
            $this->moderation   = Better_Messages_Moderation();
            $this->anti_spam    = Better_Messages_Anti_Spam();
            $this->requests     = Better_Messages_Message_Requests();
            Better_Messages_Anti_Spam_Admin();
            $this->ai           = Better_Messages_AI();
            $this->blocks       = Better_Messages_Blocks();
            $this->privacy      = Better_Messages_Privacy();
            Better_Messages_Get_Started();
            Better_Messages_Offers();

            if ( function_exists( 'Better_Messages_Abilities' ) ) {
                $this->abilities = Better_Messages_Abilities();
            }

            if ( file_exists($this->path . 'addons/e2e-encryption.php') && Better_Messages()->functions->is_websocket_build() ) {
                require_once $this->path . 'addons/e2e-encryption.php';
            }

            if ( function_exists( 'Better_Messages_E2E_Encryption' ) ) {
                $this->e2e = Better_Messages_E2E_Encryption();
            }

            if ( bm_bp_is_active( 'groups' ) ) {
                require_once __DIR__ . '/inc/component-group.php';
                $this->groups = Better_Messages_Group();
            }

            if ( file_exists($this->path . 'addons/calls.php') && Better_Messages()->functions->can_use_premium_code_premium_only() ) {
                require_once $this->path . 'addons/calls.php';
                Better_Messages_Calls::agreed_calls();
            }

            if ( file_exists($this->path . 'addons/calls-group.php') && Better_Messages()->functions->can_use_premium_code_premium_only() ) {
                require_once $this->path . 'addons/calls-group.php';
            }

            if ( function_exists( 'Better_Messages_Calls' ) ) {
                if ( $this->settings['videoCalls'] === '1' || $this->settings['audioCalls'] === '1' || $this->settings['groupCallsGroups'] === '1' || $this->settings['groupCallsThreads'] === '1' || $this->settings['groupCallsChats'] === '1' || ( $this->settings['groupCallsBookings'] ?? '0' ) === '1' ) {
                    $this->calls = Better_Messages_Calls();
                }
            }

            if ( function_exists( 'Better_Messages_Calls_Group' ) ) {
                if (
                    $this->settings['groupAudioCallsChats'] === '1' ||
                    $this->settings['groupAudioCallsThreads'] === '1' ||
                    $this->settings['groupAudioCallsGroups'] === '1' ||
                    $this->settings['groupCallsGroups'] === '1' ||
                    $this->settings['groupCallsThreads'] === '1' ||
                    $this->settings['groupCallsChats'] === '1' ||
                    ( $this->settings['groupCallsBookings'] ?? '0' ) === '1' ||
                    ( $this->settings['groupAudioCallsBookings'] ?? '0' ) === '1'
                ) {
                    $this->group_calls = Better_Messages_Calls_Group();
                }
            }

            if ( function_exists( 'Better_Messages_Calls_Group' ) && file_exists( $this->path . 'addons/calls-recording.php' ) ) {
                require_once $this->path . 'addons/calls-recording.php';
                Better_Messages_Calls_Recording();
            }

            if ( function_exists( 'Better_Messages_Calls_Group' ) && file_exists( $this->path . 'addons/calls-limits.php' ) ) {
                require_once $this->path . 'addons/calls-limits.php';
                Better_Messages_Calls_Limits();
            }

            if ( function_exists( 'Better_Messages_Calls_Group' ) && file_exists( $this->path . 'addons/calls-planned.php' ) ) {
                require_once $this->path . 'addons/calls-planned.php';
                Better_Messages_Planned_Calls();
            }

            if ( function_exists( 'Better_Messages_Calls_Group' ) && file_exists( $this->path . 'addons/calls-counted.php' ) ) {
                require_once $this->path . 'addons/calls-counted.php';
                Better_Messages_Counted_Calls();
            }

            if ( function_exists( 'Better_Messages_Counted_Calls' ) && function_exists( 'Better_Messages_Planned_Calls' ) && file_exists( $this->path . 'addons/calls-places.php' ) ) {
                require_once $this->path . 'addons/calls-places.php';
                Better_Messages_Call_Places();
            }

            if ( file_exists( $this->path . 'addons/calls-line.php' ) ) {
                require_once $this->path . 'addons/calls-line.php';
                Better_Messages_Call_Line();
            }

            if ( function_exists( 'Better_Messages_Call_Line' ) && file_exists( $this->path . 'addons/chat-minutes.php' ) ) {
                require_once $this->path . 'addons/chat-clock.php';
                require_once $this->path . 'addons/chat-minutes.php';
                Better_Messages_Chat_Minutes();
            }

            if ( $this->calls && file_exists( $this->path . 'addons/calls-offers.php' ) ) {
                require_once $this->path . 'addons/calls-offers.php';
                Better_Messages_Call_Offers();
            }

            if ( file_exists($this->path . 'inc/mobile-app/mobile-app.php') ) {
                require_once __DIR__ . '/inc/mobile-app/mobile-app.php';
                $this->mobile_app = Better_Messages_Mobile_App();
            }

            if ( $this->settings['pollsEnable'] === '1' && function_exists( 'wordplus_polls' ) && null !== wordplus_polls() ) {
                require_once __DIR__ . '/addons/polls.php';
                Better_Messages_Polls::instance();
            }

            Better_Messages_Locked_Many();
            Better_Messages_Locked_Requests();
            Better_Messages_Locked();
        }

        public function load_options()
        {
            $this->settings = $this->options->settings;

            $this->settings = apply_filters('bp_better_messages_overwrite_settings', $this->settings);

            if ( better_messages_is_websocket_build() ) {
                if ( $this->settings['mechanism'] == 'websocket' ) {
                    require_once __DIR__ . '/inc/websocket.php';
                    $this->websocket = Better_Messages_WebSocket();

                    require_once __DIR__ . '/inc/invisible.php';
                    Better_Messages_Invisible();

                    require_once __DIR__ . '/inc/auto-away.php';
                    Better_Messages_Auto_Away();

                    $this->realtime = true;

                    if ( $this->settings['miniChatsEnable'] === '1' ) {
                        require_once __DIR__ . '/inc/mini.php';
                        Better_Messages_Mini();
                    }
                }
            }
        }

        private function prime_options()
        {
            if ( ! function_exists( 'wp_prime_option_caches' ) ) {
                return;
            }

            $options = array(
                'bm-emoji-set-2',
                'bm_local_db_generation',
                Better_Messages_Worker::MIGRATED,
                Better_Messages_Storage::OPTION,
                Better_Messages_Design::OPTION_DARK_MODE,
                Better_Messages_Translations::FILES_OPTION,
            );

            if ( class_exists( 'WordPlus_SDK' ) && method_exists( 'WordPlus_SDK', 'page_options' ) ) {
                $parts = array( 'pickers', 'storage' );

                if ( $this->realtime && $this->settings['enablePushNotifications'] === '1' ) {
                    $parts[] = 'push';
                }

                if ( $this->realtime ) {
                    $parts[] = 'video-effects';
                    $parts[] = 'recording';
                }

                $options = array_merge( $options, WordPlus_SDK::instance()->page_options( $parts ) );
            }

            if ( function_exists( 'wordplus_ai_status' ) && version_compare( PHP_VERSION, '8.1', '>=' )
                && ( $this->settings['aiModerationEnabled'] === '1' || $this->settings['voiceTranscriptionProvider'] === 'openai' ) ) {
                $options[] = 'wordplus_ai_keys';
            }

            wp_prime_option_caches( $options );
        }

        public function load_text_domain()
        {
            load_plugin_textdomain( 'bp-better-messages', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
        }

        public function load_admin_scripts()
        {
            $this->enqueue_admin_js();
            $this->enqueue_admin_css();

            return true;
        }

        public function load_scripts()
        {
            if ( ! is_user_logged_in() && ! Better_Messages()->guests->guest_access_enabled() && ! ( Better_Messages()->guests->page_access() && Better_Messages()->guests->on_messages_page() ) ) {
                return false;
            }

            $this->enqueue_js();
            $this->enqueue_css();

            return true;
        }

        public function enqueue_admin_css(){
            $current_screen = get_current_screen();

            $admin_css_file = 'assets/admin/admin.min.css';

            $version = $this->version;

            if( ( defined( 'BM_DEV' ) || defined( 'BM_DEV_ADMIN' ) ) && file_exists( $this->path . 'assets/admin/admin.css' ) ) {
                $admin_css_file = 'assets/admin/admin.css';
            }

            if( file_exists( $this->path . $admin_css_file ) ) {
                $version .= '-' . filemtime( $this->path . $admin_css_file );
            }

            $include_css = false;

            if ( $current_screen->id === 'toplevel_page_better-messages' && $this->storage ) {
                Better_Messages_Storage_Admin()->enqueue_panel();
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && class_exists( 'Better_Messages_Stickers_Manager' ) ) {
                Better_Messages_Stickers_Manager::instance()->enqueue_panel();
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && function_exists( 'wordplus_video_effects' ) && wordplus_video_effects() ) {
                wordplus_video_effects()->enqueue();
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && function_exists( 'wordplus_captcha' ) && wordplus_captcha() ) {
                wordplus_captcha()->enqueue_admin();
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && function_exists( 'wordplus_geo' ) && wordplus_geo() ) {
                wordplus_geo()->enqueue_admin();
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && $this->encryption && $this->encryption->engine() ) {
                $this->encryption->engine()->admin()->enqueue( Better_Messages_Encryption::OWNER );
            }

            if ( $current_screen->id === 'toplevel_page_better-messages' && function_exists( 'Better_Messages_Calls_Recording' ) && Better_Messages_Calls_Recording::available() ) {
                Better_Messages_Calls_Recording()->register();
                wordplus_recording()->enqueue();
            }

            switch ( $current_screen->id ){
                case 'toplevel_page_better-messages':
                case 'edit-bpbm-chat':
                case 'bm-ai-chat-bot':
                case 'bpbm-chat':
                case 'user-edit':
                case 'profile':
                case 'product':
                    $include_css = true;
                    break;

                default:
                    if( str_ends_with( $current_screen->id, 'better-messages-viewer' ) ){
                        $include_css = true;
                    } else if( str_ends_with( $current_screen->id, 'better-messages-mobile-app' ) ){
                        $include_css = true;
                    } else if( str_ends_with( $current_screen->id, '_page_better-messages-ai' ) ){
                        $include_css = true;
                    } else if( str_ends_with( $current_screen->id, '_page_better-messages-chat-rooms' ) ){
                        $include_css = true;
                    }
            }



            if( $include_css ) {
                $deps = array();

                if ( class_exists( 'WordPlus_SDK_UI' ) ) {
                    WordPlus_SDK_UI::register();
                    wp_enqueue_style( WordPlus_SDK_UI::UI );
                    $deps[] = WordPlus_SDK_UI::UI;
                }

                wp_enqueue_style(
                    'better-messages-admin',
                    plugins_url( $admin_css_file, __FILE__ ),
                    $deps,
                    $version
                );
            }
        }

        public function enqueue_admin_js(){
            $current_screen = get_current_screen();

            $include_js = false;

            switch ( $current_screen->id ){
                case 'toplevel_page_better-messages':
                case 'edit-bpbm-chat':
                case 'bm-ai-chat-bot':
                case 'bpbm-chat':
                case 'user-edit':
                case 'profile':
                case 'product':
                $include_js = true;
                break;

                default:
                    if( str_ends_with( $current_screen->id, 'better-messages-viewer' ) ){
                        $include_js = true;
                        wp_enqueue_editor();
                    } else if( str_ends_with( $current_screen->id, '_page_better-messages-ai' ) ){
                        $include_js = true;
                    } else if( str_ends_with( $current_screen->id, '_page_better-messages-chat-rooms' ) ){
                        $include_js = true;
                    } else if( class_exists( 'Better_Messages_Assistant' ) && Better_Messages_Assistant::instance()->on_page ){
                        $include_js = true;
                    }

            }

            if( ! $include_js ) return;

            $file_name = 'admin.min.js';

            $is_dev = defined( 'BM_DEV' ) || defined( 'BM_DEV_ADMIN' );
            $version = $this->version;

            if( $is_dev && file_exists( $this->path . 'assets/admin/admin.js' ) ) {
                $file_name = 'admin.js';
            }

            if( file_exists( $this->path . 'assets/admin/' . $file_name ) ) {
                $version .= '-' . filemtime( $this->path . 'assets/admin/' . $file_name );
            }

            $dependencies = array(
                'jquery',
            );

            if ( class_exists( 'WordPlus_SDK_UI' ) ) {
                WordPlus_SDK_UI::register();

                if ( wp_script_is( WordPlus_SDK_UI::UI . '-i18n', 'registered' ) ) {
                    $dependencies[] = WordPlus_SDK_UI::UI . '-i18n';
                }
            }

            wp_register_script(
                'better-messages-admin',
                plugins_url( 'assets/admin/' . $file_name, __FILE__ ),
                $dependencies,
                $version
            );

            if ( $current_screen->id === 'toplevel_page_better-messages' && $this->websocket && $this->websocket->sdk_push() ) {
                wp_scripts()->registered['better-messages-admin']->deps[] = $this->websocket->sdk_push()->script();
            }

            $i18n_url = Better_Messages_Translations()->get_php_translation_file_url( 'better-messages-admin' );
            if ( $i18n_url ) {
                wp_register_script( 'better-messages-admin-i18n', $i18n_url, array(), Better_Messages_Translations()->get_translation_file_version( 'better-messages-admin' ), false );
                wp_scripts()->registered['better-messages-admin']->deps[] = 'better-messages-admin-i18n';
            }

            $inline_i18n = Better_Messages_Translations()->get_inline_translations( 'better-messages-admin' );
            if ( $inline_i18n ) {
                wp_register_script( 'better-messages-admin-i18n-inline', false, array(), null, false );
                wp_add_inline_script( 'better-messages-admin-i18n-inline', 'window.Better_Messages_i18n=' . wp_json_encode( $inline_i18n, JSON_UNESCAPED_UNICODE ) . ';' );
                wp_scripts()->registered['better-messages-admin']->deps[] = 'better-messages-admin-i18n-inline';
            }

            $script_variables = [
                'restUrl'               => $this->functions->get_rest_api_url(),
                'nonce'                 => wp_create_nonce( 'wp_rest' ),
                'adminUrl'              => admin_url(),
                'canEditUsers'          => current_user_can( 'edit_users' ),
                'premoderationEnabled'  => $this->settings['messagesPremoderation'] === '1',
                'underReviewHolds'      => $this->settings['messagesPremoderation'] === '1' || ( function_exists( 'Better_Messages_Anti_Spam' ) && Better_Messages_Anti_Spam()->level() !== 'monitor' && Better_Messages_Anti_Spam()->enforcing() ),
                'hasWebSocketClass'     => class_exists('Better_Messages_WebSocket'),
                'assistantLink'         => function_exists( 'better_messages_assistant_link' ) ? better_messages_assistant_link() : null,
            ];

            wp_localize_script( 'better-messages-admin', 'Better_Messages_Admin', $script_variables );

            wp_enqueue_script('better-messages-admin');
        }

        public $css_loaded = false;

        public function enqueue_css( $force = false ){
            if( ! $force && $this->css_loaded ) return;

            $css_base = 'better-messages';

            $css_file = 'assets/css/' . $css_base . '.min.css';

            $version = $this->version;

            if( defined( 'BM_DEV' ) && file_exists( $this->path . 'assets/css/' . $css_base . '.css' ) ) {
                $css_file = 'assets/css/' . $css_base . '.css';
                $version .= filemtime( $this->path . $css_file );
            } elseif ( defined( 'BM_DEV_ASSETS' ) && file_exists( $this->path . $css_file ) ) {
                $version .= filemtime( $this->path . $css_file );
            }

            $dependencies = apply_filters('better_messages_style_dependencies', array());

            wp_register_style('better-messages', plugins_url( $css_file, __FILE__ ),
                $dependencies,
                $version
            );

            wp_add_inline_style('better-messages', Better_Messages()->hooks->css_customizations() );
            wp_add_inline_style( 'better-messages', Better_Messages_Design::instance()->render_css() );

            wp_enqueue_style( 'better-messages' );

            $this->css_loaded = true;
        }

        public $js_loaded = false;

        public function enqueue_js(){
            if( $this->js_loaded ) return;

            do_action('better_messages_register_script_dependencies');

            $modules_dir = 'modules';
            $bundle_base = 'better-messages';

            $react_file = defined( 'BM_DEV' )
                ? 'assets/js/' . $modules_dir . '/react.js'
                : 'assets/js/' . $modules_dir . '/react.min.js';

            wp_register_script(
                'better-messages-react',
                plugins_url( $react_file, __FILE__ ),
                array(),
                $this->get_module_version( 'react' ),
                false
            );

            $deps_file = defined( 'BM_DEV' )
                ? 'assets/js/' . $modules_dir . '/deps.js'
                : 'assets/js/' . $modules_dir . '/deps.min.js';
            $deps_version = $this->get_module_version( 'deps' );

            wp_register_script(
                'better-messages-deps',
                plugins_url( $deps_file, __FILE__ ),
                array( 'better-messages-react' ),
                $deps_version,
                false
            );

            $file_name = $bundle_base . '.min.js';

            if ( better_messages_is_websocket_build() ) {
                $file_name = $bundle_base . '-ws.min.js';
            }

            if( defined( 'BM_DEV' ) && file_exists( $this->path . 'assets/js/' . $bundle_base . '.js' ) ) {
                $file_name = $bundle_base . '.js';
            }

            $version = $this->version;

            if( defined( 'BM_DEV' ) && file_exists( $this->path . 'assets/js/' . $file_name ) ) {
                $version .= filemtime( $this->path . 'assets/js/' . $file_name );
            } elseif ( defined( 'BM_DEV_ASSETS' ) && file_exists( $this->path . 'assets/js/' . $file_name ) ) {
                $version .= filemtime( $this->path . 'assets/js/' . $file_name );
            }

            $dependencies = apply_filters('better_messages_script_dependencies', array(
                'wp-hooks', 'better-messages-deps'
            ));

            wp_register_script(
                'better-messages',
                plugins_url( 'assets/js/' . $file_name, __FILE__ ),
                $dependencies,
                $version,
                false
            );

            $i18n_url = Better_Messages_Translations()->get_php_translation_file_url( 'better-messages' );
            if ( $i18n_url ) {
                wp_register_script( 'better-messages-i18n', $i18n_url, array(), Better_Messages_Translations()->get_translation_file_version( 'better-messages' ), false );
                wp_scripts()->registered['better-messages']->deps[] = 'better-messages-i18n';
            }

            $inline_i18n = Better_Messages_Translations()->get_inline_translations( 'better-messages' );
            if ( $inline_i18n ) {
                wp_register_script( 'better-messages-i18n-inline', false, array(), null, false );
                wp_add_inline_script( 'better-messages-i18n-inline', 'window.Better_Messages_i18n=' . wp_json_encode( $inline_i18n, JSON_UNESCAPED_UNICODE ) . ';' );
                wp_scripts()->registered['better-messages']->deps[] = 'better-messages-i18n-inline';
            }

            $script_variables = apply_filters( 'bp_better_messages_script_variables', $this->get_script_variables() );

            if ( ! empty( $script_variables['PNsdk'] ) && is_object( $this->websocket ) && $this->websocket->sdk_push() ) {
                wp_scripts()->registered['better-messages']->deps[] = $this->websocket->sdk_push()->script();
            }

            if ( ! empty( $script_variables['callReactions']['any'] ) ) {
                $pickers = function_exists( 'wordplus_pickers' ) ? wordplus_pickers() : null;
                if ( is_object( $pickers ) && method_exists( $pickers, 'enqueue' ) ) {
                    $pickers->enqueue( array(
                        'cdn'  => ( $this->settings['emojiSpriteDelivery'] ?? 'cdn' ) === 'cdn',
                        'gifs' => false,
                    ) );
                }
            }

            $worker_boot = $this->shared_worker_boot_js( $script_variables );
            if ( $worker_boot !== '' ) {
                wp_register_script( 'better-messages-worker-boot', false, array(), null, false );
                wp_add_inline_script( 'better-messages-worker-boot', $worker_boot );
                wp_scripts()->registered['better-messages-react']->deps[] = 'better-messages-worker-boot';
            }

            wp_localize_script( 'better-messages', 'Better_Messages', $script_variables );

            wp_enqueue_script( 'better-messages' );

            Better_Messages_Guest_Joins()->enqueue();

            $this->js_loaded = true;
        }

        private function shared_worker_boot_js( array $vars ) {
            if ( ! empty( $vars['designPreview'] ) || ! empty( $vars['assistantMode'] ) || ! empty( $vars['watchCall'] ) ) {
                return '';
            }

            if ( empty( $vars['assets'] ) || empty( $vars['workerVersion'] ) ) {
                return '';
            }

            $encrypted = ( isset( $vars['le'] ) && $vars['le'] === '1' ) ? '-encrypted' : '';
            $base      = $vars['assets'] . 'js/workers/bmdb' . $encrypted;
            $suffix    = '.worker.js?v=' . $vars['workerVersion'];

            $site_scope = ( ! empty( $vars['blogId'] ) ? '_b' . $vars['blogId'] : '' );
            $name       = 'bmdb_' . ( $vars['user_id'] ?? 0 ) . $site_scope . '_v' . $vars['workerVersion'];

            $js = '(function(w){try{'
                . 'if(new URLSearchParams(w.location.search).has("noSharedWorker"))return;'
                . 'var sw=typeof w.SharedWorker!=="undefined";'
                . 'var ua=w.navigator.userAgent||"";if(/Android|iP(hone|ad|od)/.test(ua)||(/Macintosh|Linux/.test(ua)&&w.navigator.maxTouchPoints>1))sw=false;'
                . 'try{var h=JSON.parse(w.localStorage.getItem("bm-shared-worker-unavailable")||"null");if(h&&h.until>Date.now())sw=false;}catch(e){}'
                . 'var r=function(u){try{var x=new URL(u,w.location.href);if(x.origin===w.location.origin||!/^https?:$/.test(w.location.protocol))return u;return w.location.origin+x.pathname+x.search+x.hash;}catch(e){return u;}};'
                . 'if(sw){'
                . 'var s={url:r(%s),name:%s,worker:null,messages:[],error:null};'
                . 's.worker=new w.SharedWorker(s.url,{name:s.name});'
                . 's.worker.onerror=function(e){s.error=e;};'
                . 's.worker.port.onmessage=function(e){s.messages.push(e.data);};'
                . 's.worker.port.start();'
                . 'w.__bmSharedWorkerBoot=s;'
                . '}else if(typeof w.Worker!=="undefined"){'
                . 'var d={url:r(%s),worker:null,messages:[],error:null};'
                . 'd.worker=new w.Worker(d.url);'
                . 'd.worker.onerror=function(e){d.error=e;};'
                . 'd.worker.onmessage=function(e){d.messages.push(e.data);};'
                . 'w.__bmWorkerBoot=d;'
                . '}}catch(e){}})(window);';

            return sprintf(
                $js,
                wp_json_encode( $base . '-shared' . $suffix ),
                wp_json_encode( $name ),
                wp_json_encode( $base . $suffix )
            );
        }

        private $module_versions = array();

        public function get_module_version( $name ) {
            $modules_dir = 'modules';

            if ( ! isset( $this->module_versions[ $modules_dir ] ) ) {
                $manifest_file = $this->path . 'assets/js/' . $modules_dir . '/versions.php';
                $loaded = file_exists( $manifest_file ) ? include $manifest_file : array();
                $this->module_versions[ $modules_dir ] = is_array( $loaded ) ? $loaded : array();
            }

            if ( isset( $this->module_versions[ $modules_dir ][ $name ] ) ) {
                return $this->module_versions[ $modules_dir ][ $name ];
            }

            return $this->version;
        }

        private $worker_versions = null;

        private function get_worker_version() {
            if ( $this->worker_versions === null ) {
                $manifest_file = $this->path . 'assets/js/workers/versions.php';
                if ( file_exists( $manifest_file ) ) {
                    $this->worker_versions = include $manifest_file;
                }
                if ( ! is_array( $this->worker_versions ) ) {
                    $this->worker_versions = array();
                }
            }

            if ( isset( $this->worker_versions['bmdb-shared'] ) ) {
                return $this->worker_versions['bmdb-shared'];
            }

            if ( defined( 'BM_DEV' ) ) {
                $worker_file = $this->path . 'assets/js/workers/bmdb-shared.worker.js';
                if ( file_exists( $worker_file ) ) {
                    return $this->version . '-' . filemtime( $worker_file );
                }
            }

            return $this->version;
        }

        private function get_worker_built() {
            $this->get_worker_version();

            if ( isset( $this->worker_versions['_built'] ) ) {
                return intval( $this->worker_versions['_built'] );
            }

            $worker_file = $this->path . 'assets/js/workers/bmdb-shared.worker.js';
            if ( file_exists( $worker_file ) ) {
                return intval( filemtime( $worker_file ) );
            }

            return 0;
        }

        public function get_script_variables(){
            $vars = $this->_compute_script_variables_inner();
            $vars = $this->_filter_default_equal_entries( $vars );

            $this->script_variables = apply_filters( 'bp_better_messages_script_variable', $vars );

            return $this->script_variables;
        }

        private static $_always_send_keys = array(
            'dbGeneration', 'dbAccess', 'dbEncryption', 'localDb', 'user_id', 'version', 'workerVersion', 'workerBuilt', 'blogId',
            'ajaxUrl', 'restUrl', 'nonce', 'authToken',
            'url', 'threadUrl', 'baseUrl',
            'assets', 'sounds', 'soundLevels',
            'notificationSoundUrl', 'sentSoundUrl', 'callSoundUrl', 'dialingSoundUrl', 'groupCallSoundUrl',
            'sprite', 'emojiDataUrl', 'emojiHash',
            'loginUrl', 'registerUrl', 'adminUrl',
            'total_unread', 'enableSound', 'enableSentSound', 'onSiteNotification', 'tabNotifications', 'disableEnter', 'callJoinNotice', 'callRecordingNotice', 'hidePresenceLines',
            'realtime', 'friends', 'groups', 'courses', 'guests',
            'friendsLabels',
            'me', 'ukey',
            'translationLanguage',
            'presenceAll',
            'isAdmin', 'canBulk',
            'pointsBalance', 'pointsBalanceUrl',
            'pointsBalanceHeader', 'pointsBalanceThreadsList', 'pointsBalanceThreadsListBottom',
            'pointsBalanceUserMenu', 'pointsBalanceUserMenuPopup', 'pointsBalanceReplyForm',
            'reactions',
            'userStatuses',
            'suggestedConversations',
            'voiceMaxDuration',
            'unreadCounter',
            'ws', 'socket_server', 'api_server', 'realtimeWorker', 'rtcClient', 'rtcWorker', 'realtimeEffects', 'realtimeNoise', 'callBackgrounds', 'callBuiltInBackgrounds', 'callOwnBackgrounds', 'callNoiseDefault', 'callReactions', 'recordingPlayer', 'recordingHls', 'recordingStrings', 'callRecordingTranscripts', 'turn_server', 'video_server', 'site_id', 'secret_key',
            'callRequestTimeLimit', 'callsAskTwice', 'fast', 'le', 'encryption', 'rkeys',
            'vapidPublicKey', 'PNworker', 'PNsdk',
            'badWords',
            'fileSigningKey',
            'mobile',
            'miniWidgetsOrder', 'sidePanelTabsOrder', 'mobileTabsOrder',
            'color', 'darkColor', 'locale', 'widgetsPosition',
            'datePosition', 'timeFormat', 'timeZone', 'siteTimeZone', 'avatars', 'avatarsSelf', 'subName',
            'typingPosition',
            'formattingButtons', 'mobileFormattingButtons', 'miniFormattingButtons', 'formattingButtonsList', 'largerMessageField',
            'bubbleFill', 'messagesLayout', 'dateEnabled', 'dateSticky', 'showAvatarGroup', 'messengerFill',
            'threadMenuButton', 'mobileThreadMenuButton', 'miniChatsMessageButtons', 'mobileMessageButtons',
            'miniChatsAvatars',
            'miniChatsPrivateMessages',
            'favoritesButton',
        );

        private function _filter_default_equal_entries( array $vars ) {
            static $defaults_snapshot = null;

            if ( $defaults_snapshot === null ) {
                $real = $this->settings;
                $this->settings = $this->options->defaults;
                $defaults_snapshot = $this->_compute_script_variables_inner();
                $this->settings = $real;
            }

            foreach ( $defaults_snapshot as $key => $default_value ) {
                if ( in_array( $key, self::$_always_send_keys, true ) ) continue;
                if ( array_key_exists( $key, $vars ) && $vars[ $key ] === $default_value ) {
                    unset( $vars[ $key ] );
                }
            }

            return $vars;
        }

        private function _compute_script_variables_inner(){
            $enableSound = '1';
            $enableSentSound = '1';

            if( Better_Messages()->settings['allowSoundDisable'] === '1' ){
                $disabled = ( Better_Messages()->functions->get_user_meta( get_current_user_id(), 'bpbm_disable_sound_notification', true ) === 'yes');
                if( $disabled ){
                    $enableSound = '0';
                }

                $sentDisabled = ( Better_Messages()->functions->get_user_meta( get_current_user_id(), 'bm_disable_sent_sound', true ) === 'yes');
                if( $sentDisabled ){
                    $enableSentSound = '0';
                }
            }

            static $unread_counts = array();

            $unread_count = 0;

            if( is_user_logged_in() ) {
                $unread_for = get_current_user_id();

                if( ! isset( $unread_counts[ $unread_for ] ) ) {
                    $unread_counts[ $unread_for ] = Better_Messages()->functions->get_total_threads_for_user( $unread_for, 'unread' );
                }

                $unread_count = $unread_counts[ $unread_for ];
            }

            $ukey = Better_Messages()->functions->get_user_secret_key( get_current_user_id() );

            $locale = sanitize_file_name( strtolower( get_locale() ) );
            $locale = str_replace( '_', '-', $locale );
            $locale = apply_filters( 'bp_better_messages_time_locale', $locale );

            $friends = Better_Messages()->functions->is_friends_active();
            $groups  = Better_Messages()->functions->is_groups_active();
            $courses = Better_Messages()->functions->is_courses_active();

            $localEncryption = ( $this->settings['encryptionLocal'] === '1' );

            $db_roles  = $this->functions->get_user_roles( get_current_user_id() );
            $db_access = serialize( $db_roles );

            $db_reads  = ! $this->hooks->is_view_restricted( $this->functions->get_current_user_id() );

            if ( ! $db_reads ) {
                $db_access .= ':restrictViewMessages:files';
            }

            $script_variables = array(
                'dbGeneration'           => (int) get_option( 'bm_local_db_generation', 1 ),
                'dbAccess'               => md5( $db_access ),
                'dbEncryption'           => ( $localEncryption ? md5( $ukey ) : '' ),
                'localDb'                => apply_filters( 'better_messages_local_db_policy', array(
                    'limitWeb'             => 150 * 1024 * 1024,
                    'limitApp'             => 1024 * 1024 * 1024,
                    'messagesPerThreadWeb' => 200,
                    'messagesPerThreadApp' => 500,
                    'threadsKeep'          => 200,
                    'threadsMaxAgeDays'    => 90,
                ) ),
                'user_id'                => get_current_user_id(),
                'version'                => $this->version,
                'workerVersion'          => $this->get_worker_version(),
                'workerBuilt'            => $this->get_worker_built(),
                'blogId'                 => ( is_multisite() ? get_current_blog_id() : '' ),
                'ajaxUrl'                => admin_url('admin-ajax.php'),
                'restUrl'                => esc_url_raw(get_rest_url(null, '/better-messages/v1/')),
                'nonce'                  => wp_create_nonce( 'wp_rest' ),
                'siteRefresh'            => ( isset( $this->settings['site_interval'] ) ? intval( $this->settings['site_interval'] ) * 1000 : 10000 ),
                'threadRefresh'          => ( isset( $this->settings['thread_interval'] ) ? intval( $this->settings['thread_interval'] ) * 1000 : 3000 ),
                'url'                    => $this->functions->get_link(),
                'threadUrl'              => $this->functions->get_link( get_current_user_id() ) . '#/conversation/',
                'baseUrl'                => $this->functions->get_link( get_current_user_id() ),
                'assets'                 => plugin_dir_url( __FILE__ ) . 'assets/',
                'sounds'                 => apply_filters( 'bp_better_messages_sounds_assets', plugin_dir_url( __FILE__ ) . 'assets/sounds/' ),
                'soundLevels' => array(
                    'notification'  => $this->settings['notificationSound'] / 100,
                    'sent'          => $this->settings['sentSound'] / 100,
                    'calling'       => $this->settings['callSound'] / 100,
                    'dialing'       => $this->settings['dialingSound'] / 100,
                    'groupCall'     => ( isset( $this->settings['groupCallSound'] ) ? (int) $this->settings['groupCallSound'] : 100 ) / 100,
                ),
                'color'                 => Better_Messages_Design::instance()->get_accent_color_hex( 'light' ),
                'darkColor'             => Better_Messages_Design::instance()->get_accent_color_hex( 'dark' ),
                'locale'                => $locale,
                'stickers'              => '0',
                'stickersProvider'      => 'disabled',
                'stickerManifestUrl'    => '',
                'stickerSuggestions'    => '0',
                'gifs'                  => '0',
                'realtime'              => ( $this->realtime ? '1' : '0' ),
                'minHeight'             => Better_Messages_Design::instance()->get_design_var_int( '--bm-min-height' ),
                'maxHeight'             => (int) apply_filters( 'bp_better_messages_max_height', Better_Messages_Design::instance()->get_design_var_int( '--bm-max-height' ) ),
                'headerHeight'          => Better_Messages_Design::instance()->get_design_var_int( '--bm-viewport-offset' ),
                'sideWidth'             => (int) $this->settings['sideThreadsWidth'],
                'sidebarCompactMode'    => $this->settings['sidebarCompactMode'],
                'sidebarUserToggle'     => $this->settings['sidebarUserToggle'],
                'rememberLastTab'       => ( $this->settings['rememberLastTab'] == '1' ? '1' : '0' ),
                'sidebarCompactBreakpoint' => (int) $this->settings['sidebarCompactBreakpoint'],
                'sidebarHideBreakpoint' => (int) $this->settings['sidebarHideBreakpoint'],
                'favorite'              => ( $this->settings['disableFavoriteMessages'] == '1' ? '0' : '1' ),
                'unreadFilter'          => ( $this->settings['enableUnreadFilter'] == '1' ? '1' : '0' ),
                'markUnread'            => ( $this->settings['markUnread'] == '1' ? '1' : '0' ),
                'fullScreen'            => ( $this->settings['desktopFullScreen'] == '1' ? '1' : '0' ),
                'accountRow'            => ( $this->settings['accountRow'] == '1' ? '1' : '0' ),
                'myProfile'             => ( $this->settings['myProfileButton'] == '1' ? '1' : '0' ),
                'replies'               => ( $this->settings['enableReplies'] == '1' ? '1' : '0' ),
                'selfReplies'           => ( $this->settings['enableSelfReplies'] == '1' ? '1' : '0' ),
                'selfQuotes'            => ( $this->settings['enableSelfQuotes'] == '1' ? '1' : '0' ),
                'privateReplies'        => ( $this->settings['privateReplies'] == '1' ? '1' : '0' ),
                'forwardMessages'       => ( $this->settings['enableForwardMessages'] == '1' && $db_reads ? '1' : '0' ),
                'systemMessagesShowActor' => ( ( $this->settings['systemMessagesShowActor'] ?? '0' ) === '1' ? '1' : '0' ),
                'editMessageTimeLimit'  => (int) $this->settings['editMessageTimeLimit'],
                'deleteMethod'          => ( $this->settings['deleteMethod'] === 'replace' ? 'replace' : 'delete' ),
                'maximumMessageLength'  => (int) $this->settings['maximumMessageLength'],
                'maxParticipants'       => $this->functions->get_max_participants( $this->functions->get_current_user_id() ),
                'template'              => $this->settings['template'],
                'layout'                => $this->settings['modernLayout'],
                'singleThread'          => ( $this->settings['singleThreadMode'] == '1' ? '1' : '0' ),
                'forceThread'           => ( $this->settings['newThreadMode'] == '1' ? '1' : '0' ),
                'groupThreads'          => ( $this->settings['disableGroupThreads'] == '1' ? '0': '1'),
                'subjects'              => ( $this->settings['disableSubject'] == '1' ? '0' : '1' ),
                'suggestions'           => ( $this->settings['enableUsersSuggestions'] == '1' ? '1' : '0' ),
                'friends'               => ( $friends ? '1' : '0' ),
                'groups'                => ( $groups ? '1' : '0' ),
                'courses'               => ( $courses ? '1' : '0' ),
                'newThread'             => ( ( $this->settings['disableNewThread'] == '1' && ! current_user_can('manage_options') ) ? '0' : '1' ),
                'mobileFullScreen'      => ( $this->settings['mobileFullScreen'] == '1' ? '1' : '0' ),
                'mobileSwipeBack'       => ( $this->settings['mobileSwipeBack'] == '1' ? '1' : '0' ),
                'autoFullScreen'        => ( $this->settings['autoFullScreen'] == '1' ? '1' : '0' ),
                'tapToOpen'             => ( $this->settings['tapToOpenMsg'] == '1' ? '1' : '0' ),
                'emojiSet'              => $this->settings['emojiSet'],
                'smileToEmoji'          => ( $this->settings['smileToEmoji'] === '1' ? '1' : '0' ),
                'emojiPicker'           => ( $this->settings['emojiPicker'] === '1' ? '1' : '0' ),
                'sprite'                => Better_Messages_Emojis()->getSpriteUrl(),
                'search'                => ( $this->settings['disableSearch'] == '1' ? '0' : '1' ),
                'datePosition'          =>  Better_Messages_Design::instance()->get_design_option( 'datePosition', 'message' ),
                'timeFormat'            =>  Better_Messages_Design::instance()->get_design_option( 'timeFormat', '24' ),
                'timeZone'              =>  Better_Messages_Design::instance()->get_design_option( 'timeZone', 'device' ),
                'siteTimeZone'          => array(
                    'name'   => (string) get_option( 'timezone_string' ),
                    'offset' => (int) ( wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) ) / 60 ),
                ),
                'avatars'               =>  Better_Messages_Design::instance()->get_design_option( 'avatarsList', 'show' ),
                'avatarsSelf'           => ( Better_Messages_Design::instance()->get_design_option( 'showAvatarSelf', true ) ? '1' : '0' ),
                'miniChatsAvatars'      => ( Better_Messages_Design::instance()->get_design_option( 'miniChatsAvatars', true ) ? '1' : '0' ),
                'miniChatsPrivateMessages' => ( Better_Messages_Design::instance()->get_design_option( 'miniChatsPrivateMessages', false ) ? '1' : '0' ),
                'subName'               =>  Better_Messages_Design::instance()->get_design_option( 'privateSubName', 'online' ),
                'typingPosition'        =>  Better_Messages_Design::instance()->get_design_option( 'typingPosition', 'header' ),
                'favoritesButton'       => (string) Better_Messages_Design::instance()->get_design_option( 'favoritesButton', 'list' ),
                'formattingButtons'       => (string) Better_Messages_Design::instance()->get_design_option( 'formattingButtons', 'selection' ),
                'mobileFormattingButtons' => (string) Better_Messages_Design::instance()->get_design_option( 'mobileFormattingButtons', 'hidden' ),
                'miniFormattingButtons'   => (string) Better_Messages_Design::instance()->get_design_option( 'miniFormattingButtons', 'selection' ),
                'formattingButtonsList'   => (string) Better_Messages_Design::instance()->get_design_option( 'formattingButtonsList', 'bold,italic,underline,strike,bulleted,numbered,heading1,heading2,heading3,link' ),
                'largerMessageField'      => (string) Better_Messages_Design::instance()->get_design_option( 'largerMessageField', 'long' ),
                'bubbleFill'              => (string) Better_Messages_Design::instance()->get_design_option( 'bubbleFill', 'filled' ),
                'messagesLayout'          => (string) Better_Messages_Design::instance()->get_design_option( 'messagesLayout', 'default' ),
                'dateEnabled'             => ( Better_Messages_Design::instance()->get_design_option( 'dateEnabled', true ) ? '1' : '0' ),
                'dateSticky'              => ( Better_Messages_Design::instance()->get_design_option( 'dateSticky', true ) ? '1' : '0' ),
                'showAvatarGroup'         => ( Better_Messages_Design::instance()->get_design_option( 'showAvatarGroup', true ) ? '1' : '0' ),
                'messengerFill'           => ( Better_Messages_Design::instance()->get_design_option( 'messengerFill', false ) ? '1' : '0' ),
                'threadMenuButton'        => ( Better_Messages_Design::instance()->get_design_option( 'threadMenuButton', true ) ? '1' : '0' ),
                'mobileThreadMenuButton'  => ( Better_Messages_Design::instance()->get_design_option( 'mobileThreadMenuButton', true ) ? '1' : '0' ),
                'miniChatsMessageButtons' => (string) Better_Messages_Design::instance()->get_design_option( 'miniChatsMessageButtons', 'all' ),
                'mobileMessageButtons'    => (string) Better_Messages_Design::instance()->get_design_option( 'mobileMessageButtons', 'all' ),
                'touchEnter'            => ( $this->settings['disableEnterForTouch'] == '1' ? '0' : '1' ),
                'loginUrl'              => apply_filters( 'better_messages_login_url', wp_login_url( remove_query_arg( array( Better_Messages_Guests::LINK_RESULT_VAR, Better_Messages_Guests::HANDOVER_VAR ) ) ) ),
                'loginRedirect'         => Better_Messages()->guests->login_redirect(),
                'total_unread'           => (int) $unread_count,
                'disableEnter'           => ( $this->functions->is_enter_to_send_enabled( get_current_user_id() ) ? '0' : '1' ),
                'miniClose'              => ( $this->settings['enableMiniCloseButton'] ? '1' : '0' ),
                'miniMaximize'           => ( $this->settings['enableMiniMaximizeButton'] == '1' ? '1' : '0' ),
                'miniChats'              => ( $this->realtime && $this->settings['miniChatsEnable'] ? '1' : '0' ),
                'miniMessages'           => ( $this->realtime && $this->settings['miniThreadsEnable'] ? '1' : '0' ),
                'miniAIBots'             => ( $this->settings['miniAIBotsEnable'] == '1' ? '1' : '0' ),
                'miniChatRooms'          => ( $this->settings['miniChatRoomsEnable'] == '1' ? '1' : '0' ),
                'miniUsers'              => ( $this->settings['miniUsersEnable'] == '1' ? '1' : '0' ),
                'combinedAIBots'         => ( $this->settings['combinedAIBotsEnable'] == '1' ? '1' : '0' ),
                'combinedChatRooms'      => ( $this->settings['combinedChatRoomsEnable'] == '1' ? '1' : '0' ),
                'combinedUsers'          => ( $this->settings['combinedUsersEnable'] == '1' ? '1' : '0' ),
                'mobileAIBots'           => ( $this->settings['mobileAIBotsEnable'] == '1' ? '1' : '0' ),
                'mobileChatRooms'        => ( $this->settings['mobileChatRoomsEnable'] == '1' ? '1' : '0' ),
                'mobileUsers'            => ( $this->settings['mobileUsersEnable'] == '1' ? '1' : '0' ),
                'miniWidgetsIconsOnly'   => ( $this->settings['miniWidgetsIconsOnly'] == '1' ? '1' : '0' ),
                'sidePanelIconsOnly'     => ( $this->settings['sidePanelIconsOnly'] == '1' ? '1' : '0' ),
                'mobileTabsIconsOnly'    => ( $this->settings['mobileTabsIconsOnly'] == '1' ? '1' : '0' ),
                'mobileButtonIcon'       => (string) ( $this->settings['mobileButtonIcon'] ?? '' ),
                'widgetIconMessages'     => (string) ( $this->settings['widgetIconMessages'] ?? '' ),
                'widgetMessagesShowUnreadCount' => ( ( $this->settings['widgetMessagesShowUnreadCount'] ?? '1' ) === '1' ? '1' : '0' ),
                'widgetIconFriends'      => (string) ( $this->settings['widgetIconFriends'] ?? '' ),
                'widgetIconGroups'       => (string) ( $this->settings['widgetIconGroups'] ?? '' ),
                'widgetIconCourses'      => (string) ( $this->settings['widgetIconCourses'] ?? '' ),
                'widgetIconAIBots'       => (string) ( $this->settings['widgetIconAIBots'] ?? '' ),
                'widgetIconChatRooms'    => (string) ( $this->settings['widgetIconChatRooms'] ?? '' ),
                'widgetIconUsers'        => (string) ( $this->settings['widgetIconUsers'] ?? '' ),
                'widgetFriendsHideWhenEmpty'   => ( ( $this->settings['widgetFriendsHideWhenEmpty']  ?? '0' ) === '1' ? '1' : '0' ),
                'widgetGroupsHideWhenEmpty'    => ( ( $this->settings['widgetGroupsHideWhenEmpty']   ?? '0' ) === '1' ? '1' : '0' ),
                'widgetAIBotsHideWhenEmpty'    => ( ( $this->settings['widgetAIBotsHideWhenEmpty']   ?? '0' ) === '1' ? '1' : '0' ),
                'widgetChatRoomsHideWhenEmpty' => ( ( $this->settings['widgetChatRoomsHideWhenEmpty'] ?? '0' ) === '1' ? '1' : '0' ),
                'widgetUsersHideWhenEmpty'     => ( ( $this->settings['widgetUsersHideWhenEmpty']    ?? '0' ) === '1' ? '1' : '0' ),
                'widgetUsersOnlineOnly'  => ( ( $this->settings['widgetUsersOnlineOnly']  ?? '0' ) === '1' ? '1' : '0' ),
                'widgetUsersOnlineFirst' => ( ( $this->settings['widgetUsersOnlineFirst'] ?? '0' ) === '1' ? '1' : '0' ),
                'widgetUsersShowOnlineCount' => ( ( $this->settings['widgetUsersShowOnlineCount'] ?? '0' ) === '1' ? '1' : '0' ),
                'widgetUsersSortBy'      => ( in_array( ( $this->settings['widgetUsersSortBy'] ?? '' ), array( 'last_active', 'display_name', 'newest' ), true ) ? $this->settings['widgetUsersSortBy'] : 'last_active' ),
                'widgetUsersDisplayMode' => ( in_array( ( $this->settings['widgetUsersDisplayMode'] ?? '' ), array( 'all', 'roles', 'specific' ), true ) ? $this->settings['widgetUsersDisplayMode'] : 'all' ),
                'widgetUsersIds'         => ( is_array( $this->settings['widgetUsersIds'] ?? null )
                    ? array_values( array_filter( array_map( 'intval', $this->settings['widgetUsersIds'] ), function( $id ){ return $id > 0; } ) )
                    : array() ),
                'widgetUsersRoleHashes'  => Better_Messages()->functions->hash_role_slugs(
                    is_array( $this->settings['widgetUsersRoles'] ?? null ) ? $this->settings['widgetUsersRoles'] : array()
                ),
                'participantsSortBy'      => ( ( $this->settings['participantsSortBy'] ?? 'join' ) === 'display_name' ? 'display_name' : 'join' ),
                'participantsOnlineFirst' => ( ( $this->settings['participantsOnlineFirst'] ?? '1' ) === '1' ? '1' : '0' ),
                'widgetFriendsShowSearch'   => ( ( $this->settings['widgetFriendsShowSearch']   ?? '1' ) === '1' ? '1' : '0' ),
                'widgetGroupsShowSearch'    => ( ( $this->settings['widgetGroupsShowSearch']    ?? '1' ) === '1' ? '1' : '0' ),
                'widgetCoursesShowSearch'   => ( ( $this->settings['widgetCoursesShowSearch']   ?? '1' ) === '1' ? '1' : '0' ),
                'widgetAIBotsShowSearch'    => ( ( $this->settings['widgetAIBotsShowSearch']    ?? '1' ) === '1' ? '1' : '0' ),
                'widgetChatRoomsShowSearch' => ( ( $this->settings['widgetChatRoomsShowSearch'] ?? '1' ) === '1' ? '1' : '0' ),
                'widgetUsersShowSearch'     => ( ( $this->settings['widgetUsersShowSearch']     ?? '1' ) === '1' ? '1' : '0' ),
                'chatRoomsJoinOnClick'      => ( ( $this->settings['chatRoomsJoinOnClick']      ?? '1' ) === '1' ? '1' : '0' ),
                'chatRoomsShowLastMessage'  => ( ( $this->settings['chatRoomsShowLastMessage']  ?? '0' ) === '1' ? '1' : '0' ),
                'combinedChats'          => ( $this->realtime && $this->settings['combinedChatsEnable'] == '1' ? '1' : '0' ),
                'miniWidgetsStyle'       => ( $this->settings['miniWidgetsStyle'] ?? 'classic' ),
                'widgetsPosition'        => Better_Messages_Design::instance()->get_design_option( 'widgetsPosition', 'right' ),
                'miniWidgetsAnimation'   => ( $this->settings['miniWidgetsAnimation'] ?? '1' ),
                'bubbleChatHeads'        => ( $this->settings['bubbleChatHeads'] ?? '0' ),
                'bubbleChatHeadsLimit'   => intval( $this->settings['bubbleChatHeadsLimit'] ?? 5 ),
                'bubbleIcon'             => ( $this->settings['bubbleIcon'] ?? 'comment' ),
                'bubbleCloseOnOutside'   => ( $this->settings['bubbleCloseOnOutside'] ?? '0' ),
                'miniAudio'              => ( $this->realtime && $this->settings['miniChatAudioCall'] ? '1' : '0' ),
                'miniVideo'              => ( $this->realtime && $this->settings['miniChatVideoCall'] ? '1' : '0' ),
                'miniGroupAudio'         => ( $this->realtime && $this->settings['miniChatGroupAudioCall'] ? '1' : '0' ),
                'miniGroupVideo'         => ( $this->realtime && $this->settings['miniChatGroupVideoCall'] ? '1' : '0' ),
                'miniChatMaximize'       => ( $this->realtime && $this->settings['miniChatMaximize'] == '1' ? '1' : '0' ),
                'messagesStatus'         => ( $this->realtime && $this->settings['messagesStatus'] ? '1' : '0' ),
                'listStatus'             => ( $this->realtime && $this->settings['messagesStatusList'] ? '1' : '0' ),
                'statusDetails'          => ( $this->realtime && $this->settings['messagesStatusDetailed'] ? '1' : '0' ),
                'combinedView'           => ( $this->settings['combinedView'] == '1' ? '1' : '0' ),
                'onSiteNotification'     => ( $this->functions->is_onsite_notification_enabled( get_current_user_id() ) ? '1' : '0' ),
                'onsitePosition'         => ( $this->settings['onsitePosition'] === 'right' ? 'right': 'left' ),
                'titleNotifications'     => ( $this->settings['titleNotifications'] == '1' ? '1' : '0' ),
                'tabNotifications'       => ( $this->functions->is_tab_notification_enabled( $this->functions->get_current_user_id() ) ? '1' : '0' ),
                'tabTitleSymbol'         => (string) $this->settings['tabTitleSymbol'],
                'tabTitleBlink'          => ( $this->settings['tabTitleBlink'] == '1' ? '1' : '0' ),
                'tabFavicon'             => ( $this->settings['tabFavicon'] == '1' ? '1' : '0' ),
                'tabFaviconType'         => ( $this->settings['tabFaviconType'] === 'dot' ? 'dot' : 'count' ),
                'tabFaviconShape'        => ( $this->settings['tabFaviconShape'] === 'square' ? 'square' : 'round' ),
                'tabFaviconColor'        => (string) $this->settings['tabFaviconColor'],
                'tabFaviconTextColor'    => (string) $this->settings['tabFaviconTextColor'],
                'tabFaviconPosition'     => (string) $this->settings['tabFaviconPosition'],
                'hPBE'                   => ( $this->settings['hidePossibleBreakingElements'] == '1' ? '1' : '0' ),
                'userSettings'           => ( $this->settings['disableUserSettings'] == '1' ? '0' : '1'),
                'miniSync'               => ( $this->settings['miniChatDisableSync'] != '1' ? '1' : '0' ),
                'pinning'                => ( $this->settings['pinnedThreads'] == '1' ? '1' : '0' ),
                'drafts'                 => ( $this->settings['enableDrafts'] == '1' ? '1' : '0' ),
                'mobileOnsite'           => ( in_array($this->settings['mobileOnsiteLocation'], ['top', 'bottom'] ) ? $this->settings['mobileOnsiteLocation'] : 'auto' ),
                'enableSound'            => $enableSound,
                'enableSentSound'        => $enableSentSound,
                'hidePresenceLines'      => ( get_current_user_id() > 0 && get_user_meta( get_current_user_id(), 'bm_hide_presence_lines', true ) === 'yes' ) ? '1' : '0',
                'forceMentions'          => ( $this->settings['mentionsForceNotifications'] == '1' ? '1' : '0' ),
                'muteDurations'          => Better_Messages_Notification_Levels::snooze_durations(),
                'guests'                 => ( Better_Messages()->guests->guest_access_enabled() ? '1' : '0' ),
                'reports'                => ( $this->settings['allowReports'] == '1' ? '1' : '0' ),
                'translationLanguage'    => apply_filters( 'better_messages_translation_language', ( $this->settings['aiTranslationEnabled'] === '1' && is_user_logged_in()
                    ? Better_Messages()->functions->get_user_meta( get_current_user_id(), 'bpbm_translation_language', true )
                    : '' ), get_current_user_id() ),
            );

            $sounds_keys = [
                'notificationSound',
                'sentSound',
                'callSound',
                'dialingSound',
                'groupCallSound'
            ];

            foreach ( $sounds_keys as $key ) {
                $setting_key = $key . 'Url';
                if( ! empty( $this->settings[$setting_key] ) ){
                    $script_variables[$setting_key] = $this->settings[$setting_key];
                }
            }

            $suggested_conversations = apply_filters('better_messages_suggested_conversations', $this->settings['suggestedConversations'], get_current_user_id() );

            if( ! empty( $suggested_conversations ) ){
                $script_variables['suggestedConversations'] = $suggested_conversations;
            }

            if( ! is_user_logged_in() && get_option( 'users_can_register' ) ){
                $script_variables['registerUrl'] = apply_filters( 'better_messages_registration_url', wp_registration_url() );
            }

            if( current_user_can('manage_options') ){
                $script_variables['isAdmin'] = '1';
            }

            $balanceKeys = [
                'pointsBalanceHeader',
                'pointsBalanceThreadsList',
                'pointsBalanceThreadsListBottom',
                'pointsBalanceUserMenu',
                'pointsBalanceUserMenuPopup',
                'pointsBalanceReplyForm',
            ];
            $hasBalance = false;
            foreach ( $balanceKeys as $key ) {
                if ( ( $this->settings[ $key ] ?? '0' ) === '1' ) {
                    $script_variables[ $key ] = '1';
                    $hasBalance = true;
                }
            }
            if ( $hasBalance && is_user_logged_in() && class_exists( 'Better_Messages_Points' ) ) {
                $provider = Better_Messages_Points()->get_provider();
                $balance = $provider ? $provider->get_user_balance( get_current_user_id() ) : null;
                if ( null !== $balance ) {
                    $script_variables['pointsBalance'] = (float) $balance;
                }
                if ( ! empty( $this->settings['pointsBalanceUrl'] ) ) {
                    $script_variables['pointsBalanceUrl'] = $this->settings['pointsBalanceUrl'];
                }
            }

            if( Better_Messages_Rest_Api_Bulk_Message()->has_access() ){
                $script_variables['canBulk'] = '1';
                $script_variables['adminUrl'] = admin_url();
            }

            if( $this->settings['enableReactions'] == '1' ){
                $script_variables['reactions']     = apply_filters( 'bp_better_messages_reactions_list', $this->settings['reactionsEmojies'] );
                $script_variables['reactionsList'] = ( $this->settings['enableReactionsPopup'] == '1' ? '1' : '0' );
            }

            if( $friends ){
                $script_variables['combinedFriends'] = ( $this->settings['combinedFriendsEnable'] == '1' ? '1' : '0' );
                $script_variables['miniFriends']     = ( $this->settings['miniFriendsEnable'] == '1' ? '1' : '0' );
                $script_variables['mobileFriends']   = ( $this->settings['mobileFriendsEnable'] == '1' ? '1' : '0' );

                $friends_labels = array_filter( array_map( 'strval', array_intersect_key(
                    (array) apply_filters( 'better_messages_friends_labels', array() ),
                    array_flip( array( 'tab', 'search', 'empty', 'notFound' ) )
                ) ), 'strlen' );
                if( ! empty( $friends_labels ) ){
                    $script_variables['friendsLabels'] = $friends_labels;
                }
            }

            if( $groups ){
                $script_variables['combinedGroups'] = ( ($this->settings['combinedGroupsEnable'] == '1') ? '1' : '0' );
                $script_variables['miniGroups']     = ( $this->settings['enableMiniGroups'] == '1' ? '1' : '0' );
                $script_variables['mobileGroups']   = ( $this->settings['mobileGroupsEnable'] == '1' ? '1' : '0' );
            }

            if( $courses ){
                $mini_courses = (
                    $this->settings['TLminiCoursesEnable'] == '1' ||
                    $this->settings['LPminiCoursesEnable'] == '1' ||
                    $this->settings['LDminiCoursesEnable'] == '1' ||
                    $this->settings['MSminiCoursesEnable'] == '1' ||
                    $this->settings['FCminiCoursesEnable'] == '1'
                );
                $combined_courses = (
                    $this->settings['TLcombinedCoursesEnable'] == '1' ||
                    $this->settings['LPcombinedCoursesEnable'] == '1' ||
                    $this->settings['LDcombinedCoursesEnable'] == '1' ||
                    $this->settings['MScombinedCoursesEnable'] == '1' ||
                    $this->settings['FCcombinedCoursesEnable'] == '1'
                );
                $mobile_courses = (
                    $this->settings['TLmobileCoursesEnable'] == '1' ||
                    $this->settings['LPmobileCoursesEnable'] == '1' ||
                    $this->settings['LDmobileCoursesEnable'] == '1' ||
                    $this->settings['MSmobileCoursesEnable'] == '1' ||
                    $this->settings['FCmobileCoursesEnable'] == '1'
                );
                $script_variables['miniCourses']     = $mini_courses ? '1' : '0';
                $script_variables['combinedCourses'] = $combined_courses ? '1' : '0';
                $script_variables['mobileCourses']   = $mobile_courses ? '1' : '0';
            }

            $order_map = [
                'bp-friends' => 'friends', 'um-friends' => 'friends', 'ps-friends' => 'friends', 'poly-friends' => 'friends',
                'bp-groups'  => 'groups',  'um-groups'  => 'groups',  'ps-groups'  => 'groups',  'fc-groups' => 'groups', 'poly-groups' => 'groups',
                'tl-courses' => 'courses', 'lp-courses' => 'courses', 'ld-courses' => 'courses', 'ms-courses' => 'courses', 'fc-courses' => 'courses',
            ];

            foreach ( ['miniWidgetsOrder', 'sidePanelTabsOrder', 'mobileTabsOrder'] as $order_key ) {
                $raw = isset( $this->settings[$order_key] ) ? $this->settings[$order_key] : [];
                if ( ! empty( $raw ) && is_array( $raw ) ) {
                    $resolved = [];
                    foreach ( $raw as $id ) {
                        $mapped = isset( $order_map[$id] ) ? $order_map[$id] : $id;
                        if ( ! in_array( $mapped, $resolved, true ) ) {
                            $resolved[] = $mapped;
                        }
                    }
                    $script_variables[$order_key] = $resolved;
                }
            }

            if( $this->realtime && $this->settings['userStatuses'] ){
                $script_variables['userStatuses'] = $this->websocket->get_all_statuses();
            }

            if( $this->settings['unreadCounter'] === 'conversations' ){
                $script_variables['unreadCounter'] = 'conversations';
            }

            if( is_user_logged_in() ) {
                $user_data = $this->functions->rest_user_item( get_current_user_id(), false );

                $script_variables['me'] = [
                    'user_id'  => get_current_user_id(),
                    'name'     => base64_encode( $user_data['name'] ),
                    'url'      => base64_encode( $user_data['url'] ?? '' ),
                    'avatar'   => base64_encode( $user_data['avatar'] ),
                    'verified' => (int) ( $user_data['verified'] ?? 0 ),
                ];

                if ( isset( $user_data['status'] ) ) {
                    $script_variables['me']['status'] = $user_data['status'];
                }

                if ( $this->realtime ) {
                    $profile = $this->functions->build_ws_profile( get_current_user_id(), $user_data );
                    $script_variables['me']['pd']  = $profile['pd'];
                    $script_variables['me']['pdh'] = $profile['pdh'];
                    $script_variables['me']['pds'] = $profile['pds'];
                    $script_variables['me']['role_hashes']     = $profile['role_hashes'];
                    $script_variables['me']['role_hashes_sig'] = $profile['role_hashes_sig'];
                }
            }

            $script_variables['ukey'] = $ukey;

            if ( get_current_user_id() > 0 && Better_Messages_Files()->addresses_are_signed() ) {
                $script_variables['fileSigningKey'] = Better_Messages_Files()->signing_key( get_current_user_id() );
            }

            if ( better_messages_is_websocket_build() ) {
                $script_variables['ws'] = '1';

                if ( $this->realtime ) {
                    $socket_server = Better_Messages_WebSocket()->server();
                    $turn_server   = apply_filters( 'better_messages_turn_server', 'turn.rtc.wordplus.cloud' );
                    $video_server   = apply_filters( 'better_messages_video_server', 'video.rtc.wordplus.cloud' );

                    $script_variables['socket_server'] = $socket_server;
                    $script_variables['api_server']    = Better_Messages_WebSocket()->api_server();
                    $script_variables['realtimeWorker'] = function_exists( 'wordplus_realtime_worker_url' ) ? wordplus_realtime_worker_url() : '';
                    $script_variables['rtcClient']      = function_exists( 'wordplus_realtime_rooms_url' ) ? wordplus_realtime_rooms_url() : '';
                    $script_variables['rtcWorker']      = function_exists( 'wordplus_realtime_rooms_worker_url' ) ? wordplus_realtime_rooms_worker_url() : '';
                    $video_effects = function_exists( 'wordplus_video_effects' ) && wordplus_video_effects() ? wordplus_video_effects()->page_data() : null;
                    $script_variables['realtimeEffects'] = $video_effects ? $video_effects['url'] : '';
                    $script_variables['realtimeNoise'] = $video_effects && ! empty( $video_effects['noiseUrl'] ) ? $video_effects['noiseUrl'] : '';
                    if ( $script_variables['realtimeEffects'] !== '' ) {
                        $script_variables['callBackgrounds']        = $video_effects['pictures'];
                        $script_variables['callBuiltInBackgrounds'] = $video_effects['builtIn'];
                        $script_variables['callOwnBackgrounds']     = ! empty( $video_effects['ownPictures'] ) ? '1' : '0';
                    }
                    if ( $script_variables['realtimeNoise'] !== '' && isset( $video_effects['noiseDefault'] ) && $video_effects['noiseDefault'] === 'auto' ) {
                        $script_variables['callNoiseDefault'] = 'auto';
                    }
                    if ( function_exists( 'Better_Messages_Calls_Recording' ) && Better_Messages_Calls_Recording::available() ) {
                        $recording = wordplus_recording()->page_data();
                        $script_variables['recordingPlayer'] = $recording['playerUrl'];
                        $script_variables['recordingHls']    = $recording['hlsUrl'];
                        if ( ! empty( $recording['strings'] ) ) {
                            $script_variables['recordingStrings'] = $recording['strings'];
                        }
                        if ( Better_Messages_Calls_Recording::makes_transcripts() ) {
                            $script_variables['callRecordingTranscripts'] = '1';
                        }
                    }
                    if ( apply_filters( 'better_messages_presence_all', false ) ) {
                        $script_variables['presenceAll'] = '1';
                    }
                    $script_variables['turn_server']   = $turn_server;
                    $script_variables['video_server']  = $video_server;
                    $script_variables['site_id']       = Better_Messages_WebSocket()->site_id;
                    $script_variables['secret_key']    = Better_Messages_WebSocket()->user_socket_key( get_current_user_id() );

                    if ( apply_filters( 'better_messages_3rd_party_push_active', false ) ) {
                        $this->settings['enablePushNotifications'] = '0';
                    }

                    $script_variables['callRequestTimeLimit'] = $this->settings['callRequestTimeLimit'];
                    $script_variables['callsAskTwice']        = '1';
                    $script_variables['callsRevertIcons']     = ( $this->settings['callsRevertIcons'] === '1' ? '0' : '1' );
                    $script_variables['callsMutedHint']       = ( ( $this->settings['callsMutedHint'] ?? '1' ) === '1' ? '1' : '0' );
                    $script_variables['callsEnabled']         = ( $this->settings['audioCalls'] === '1' || $this->settings['videoCalls'] === '1' ? '1' : '0' );
                    $script_variables['groupCallsEncryption'] = ( ( $this->settings['groupCallsEncryption'] ?? '0' ) === '1' ? '1' : '0' );
                    $script_variables['groupCallsPreJoin']    = ( ( $this->settings['groupCallsPreJoin'] ?? '1' ) === '1' ? '1' : '0' );
                    $script_variables['callJoinNotice']       = ( get_current_user_id() > 0 && get_user_meta( get_current_user_id(), 'bm_call_join_notice', true ) === 'no' ) ? '0' : '1';
                    $script_variables['callRecordingNotice']  = ( get_current_user_id() > 0 && get_user_meta( get_current_user_id(), 'bm_call_recording_notice', true ) === 'no' ) ? '0' : '1';
                    $script_variables['groupCallsMutedHint']  = ( ( $this->settings['groupCallsMutedHint'] ?? '1' ) === '1' ? '1' : '0' );
                    $script_variables['groupCallsAutoPip']    = ( ( $this->settings['groupCallsAutoPip'] ?? '0' ) === '1' ? '1' : '0' );
                    $script_variables['groupCallsHandsForAll'] = ( ( $this->settings['groupCallsHandsForAll'] ?? '0' ) === '1' ? '1' : '0' );
                    $script_variables['callsLocalRecord']     = ( ( $this->settings['callsLocalRecord'] ?? '1' ) === '1' ? '1' : '0' );
                    $script_variables['callsLocalScreenshot'] = ( ( $this->settings['callsLocalScreenshot'] ?? '1' ) === '1' ? '1' : '0' );
                    foreach ( array( 'groupCallsLocalRecord', 'groupCallsLocalScreenshot', 'groupAudioCallsLocalRecord', 'groupAudioCallsLocalScreenshot' ) as $local_key ) {
                        $local_who = $this->settings[ $local_key ] ?? 'moderators';
                        $script_variables[ $local_key ] = in_array( $local_who, array( 'nobody', 'moderators', 'everyone' ), true ) ? $local_who : 'moderators';
                    }
                    $local_tell = $this->settings['callsLocalCaptureTell'] ?? 'recording';
                    $script_variables['callsLocalCaptureTell'] = in_array( $local_tell, array( 'none', 'recording', 'all', 'ask' ), true ) ? $local_tell : 'recording';
                    $script_variables['callsMissingBackground'] = ( $this->settings['callsMissingBackground'] ?? 'hold' ) === 'tell' ? 'tell' : 'hold';
                    $call_reactions = Better_Messages_Options::call_reactions( $this->settings );
                    if ( $call_reactions !== null ) {
                        $script_variables['callReactions'] = $call_reactions;
                    }
                    $script_variables['fast']                 = apply_filters('bp_better_messages_fast', '1');

                    if ( $this->settings['enablePushNotifications'] === '1' ) {
                        $script_variables['PNworker'] = site_url('/');

                        if ( Better_Messages()->websocket->sdk_push() ) {
                            $script_variables['PNsdk'] = '1';
                        } else {
                            $vapid_keys = Better_Messages()->websocket->get_vapid_keys();
                            $script_variables['vapidPublicKey'] = $vapid_keys['publicKey'];
                        }
                    }

                    $script_variables['le'] = $localEncryption ? '1' : '0' ;

                    $script_variables['encryption'] = '0';

                    if ( Better_Messages_WebSocket()->relay_encryption_enabled() ) {
                        $script_variables['encryption'] = '1';
                        $script_variables['rkeys'] = Better_Messages_Relay_Keys()->page_entries( get_current_user_id() );
                    }

                    if( Better_Messages()->hooks->bad_words_enabled() && ! Better_Messages()->hooks->skips_bad_words() ){
                        $script_variables['badWords'] = md5( Better_Messages()->settings['badWordsList'] . "\0" . Better_Messages()->settings['badWordsHoldList'] );

                        if( Better_Messages_Bad_Words::has_regex( Better_Messages()->settings['badWordsList'] . "\n" . Better_Messages()->settings['badWordsHoldList'] ) ){
                            $script_variables['fast'] = '0';
                        }
                    }
                }
            }

            $voice_max_duration = (int) $this->settings['voiceMessagesMaxDuration'];
            if ( $voice_max_duration > 0 ) {
                $script_variables['voiceMaxDuration'] = $voice_max_duration;
            }

            return $script_variables;
        }
    }


    if( ! class_exists('BP_Better_Messages') ){
        class BP_Better_Messages extends Better_Messages {}
    }

    if( ! function_exists('BP_Better_Messages') ) {
        function BP_Better_Messages()
        {
            return Better_Messages();
        }
    }

    function Better_Messages()
    {
        return Better_Messages::instance();
    }

    function bm_bp_is_active( $component = '', $feature = '' ){
        if( function_exists('bp_is_active') ) {
            return bp_is_active( $component, $feature );
        } else {
            return false;
        }
    }

    function bm_get_table( $table ){
        global  $wpdb;
        $bp_prefix = apply_filters( 'bp_core_get_table_prefix', $wpdb->base_prefix );

        if( function_exists( 'buddypress' ) && bm_bp_is_active('messages') ){
            switch ( $table ){
                case 'threads' :
                    return $bp_prefix . 'bm_threads';
                case 'messages' :
                    return $bp_prefix . 'bm_message_messages';
                    break;
                case 'meta' :
                    return $bp_prefix . 'bm_message_meta';
                    break;
                case 'recipients' :
                    return $bp_prefix . 'bm_message_recipients';
                    break;
                case 'notifications' :
                    if( isset(buddypress()->notifications) ) {
                        return buddypress()->notifications->table_name;
                    } else {
                        return false;
                    }
                    break;
                case 'threadsmeta' :
                    return $bp_prefix . 'bm_thread_meta';
                    break;
                case 'mentions' :
                    return $bp_prefix . 'bm_mentions';
                    break;
                case 'moderation' :
                    return $bp_prefix . 'bm_moderation';
                    break;
                case 'guests' :
                    return $bp_prefix . 'bm_guests';
                case 'users' :
                    return $bp_prefix . 'bm_user_index';
                case 'roles' :
                    return $bp_prefix . 'bm_user_roles_index';
                    break;
                case 'bulk_jobs' :
                    return $bp_prefix . 'bm_bulk_jobs';
                case 'bulk_job_threads' :
                    return $bp_prefix . 'bm_bulk_job_threads';
                case 'ai_usage' :
                    return $bp_prefix . 'bm_ai_usage';
                case 'ai_failures' :
                    return $bp_prefix . 'bm_ai_failures';
                case 'files' :
                    return $bp_prefix . 'bm_files';
                case 'scheduled' :
                    return $bp_prefix . 'bm_scheduled_messages';
                case 'refused' :
                    return $bp_prefix . 'bm_refused_messages';
                case 'group_calls' :
                    return $bp_prefix . 'bm_group_calls';
                case 'planned_calls' :
                    return $bp_prefix . 'bm_planned_calls';
                case 'chat_minutes' :
                    return $bp_prefix . 'bm_chat_minutes';
                case 'call_line' :
                    return $bp_prefix . 'bm_call_line';
                case 'e2e_thread_keys' :
                    return $bp_prefix . 'bm_e2e_thread_keys';
                case 'locked_items' :
                    return $bp_prefix . 'bm_locked_items';
                case 'locked_files' :
                    return $bp_prefix . 'bm_locked_files';
                case 'locked_sends' :
                    return $bp_prefix . 'bm_locked_sends';
                case 'locked_many' :
                    return $bp_prefix . 'bm_locked_many';
                case 'locked_opened' :
                    return $bp_prefix . 'bm_locked_opened';
            }
        } else {
            switch ( $table ){
                case 'threads' :
                    return $bp_prefix . 'bm_threads';
                case 'messages' :
                    return $bp_prefix . 'bm_message_messages';
                    break;
                case 'meta' :
                    return $bp_prefix . 'bm_message_meta';
                    break;
                case 'recipients' :
                    return $bp_prefix . 'bm_message_recipients';
                    break;
                case 'threadsmeta' :
                    return $bp_prefix . 'bm_thread_meta';
                    break;
                case 'mentions' :
                    return $bp_prefix . 'bm_mentions';
                    break;
                case 'moderation' :
                    return $bp_prefix . 'bm_moderation';
                    break;
                case 'notifications' :
                    return false;
                    break;
                case 'guests' :
                    return $bp_prefix . 'bm_guests';
                case 'users' :
                    return $bp_prefix . 'bm_user_index';
                    break;
                case 'roles' :
                    return $bp_prefix . 'bm_user_roles_index';
                    break;
                case 'bulk_jobs' :
                    return $bp_prefix . 'bm_bulk_jobs';
                case 'bulk_job_threads' :
                    return $bp_prefix . 'bm_bulk_job_threads';
                case 'ai_usage' :
                    return $bp_prefix . 'bm_ai_usage';
                case 'ai_failures' :
                    return $bp_prefix . 'bm_ai_failures';
                case 'files' :
                    return $bp_prefix . 'bm_files';
                case 'scheduled' :
                    return $bp_prefix . 'bm_scheduled_messages';
                case 'refused' :
                    return $bp_prefix . 'bm_refused_messages';
                case 'group_calls' :
                    return $bp_prefix . 'bm_group_calls';
                case 'planned_calls' :
                    return $bp_prefix . 'bm_planned_calls';
                case 'chat_minutes' :
                    return $bp_prefix . 'bm_chat_minutes';
                case 'call_line' :
                    return $bp_prefix . 'bm_call_line';
                case 'e2e_thread_keys' :
                    return $bp_prefix . 'bm_e2e_thread_keys';
                case 'locked_items' :
                    return $bp_prefix . 'bm_locked_items';
                case 'locked_files' :
                    return $bp_prefix . 'bm_locked_files';
                case 'locked_sends' :
                    return $bp_prefix . 'bm_locked_sends';
                case 'locked_many' :
                    return $bp_prefix . 'bm_locked_many';
                case 'locked_opened' :
                    return $bp_prefix . 'bm_locked_opened';
            }
        }

        return false;
    }

    function Better_Messages_Incompatible_PHP(){
        echo '<div class="notice notice-error">';
        echo '<p><b>Better Messages</b> require at least <b>PHP 7.1</b>, currently running PHP <b>' . PHP_VERSION . '</b>.</p>';
        echo '<p>Please upgrade your website PHP version to use Better Messages.</p>';
        echo '<p class="button-container"><a class="button button-primary" href="https://wordpress.org/support/update-php/" target="_blank" rel="noopener">Learn more about updating PHP <span class="screen-reader-text">(opens in a new tab)</span><span aria-hidden="true" class="dashicons dashicons-external"></span></a></p>';
        echo '</div>';
    }


    function bm_is_activating_buddypress()
    {
        $is_loader = function ( $plugin ) {
            return is_string( $plugin ) && strpos( $plugin, 'bp-loader.php' ) !== false;
        };

        $action = isset( $_GET['action'] ) ? $_GET['action'] : '';

        if ( isset( $_GET['plugin'] ) && $is_loader( $_GET['plugin'] ) && in_array( $action, array( 'activate', 'activate-plugin' ), true ) ) {
            return true;
        }

        if ( isset( $_GET['plugins'] ) && $is_loader( $_GET['plugins'] ) && $action === 'update-selected' ) {
            return true;
        }

        $bulk = array( isset( $_POST['action'] ) ? $_POST['action'] : '', isset( $_POST['action2'] ) ? $_POST['action2'] : '' );
        if ( in_array( 'activate-selected', $bulk, true ) && isset( $_POST['checked'] ) && is_array( $_POST['checked'] ) && count( array_filter( $_POST['checked'], $is_loader ) ) > 0 ) {
            return true;
        }

        if ( defined( 'WP_CLI' ) && WP_CLI && isset( $GLOBALS['argv'] ) && is_array( $GLOBALS['argv'] ) ) {
            $args = $GLOBALS['argv'];
            if ( in_array( 'plugin', $args, true ) && ( in_array( 'activate', $args, true ) || ( in_array( 'install', $args, true ) && in_array( '--activate', $args, true ) ) ) ) {
                foreach ( $args as $arg ) {
                    if ( $arg === '--all' || $arg === 'buddypress' || $is_loader( $arg ) || ( is_string( $arg ) && preg_match( '#(^|/)buddypress(\.[\d.]+)?\.zip$#', $arg ) ) ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    function Better_Messages_Init()
    {
        if( version_compare(PHP_VERSION, '7.1') < 0 ){
            add_action( 'admin_notices', 'Better_Messages_Incompatible_PHP' );
            return;
        }
        if ( class_exists( 'BuddyPress' ) && bm_bp_is_active( 'messages' ) ) {
            Better_Messages();
        } else {
            if ( ! bm_is_activating_buddypress() ) {
                require_once __DIR__ . '/vendor/buddypress/functions.php';
            }

            Better_Messages();
        }
    }

    require_once trailingslashit(dirname(__FILE__)) . 'addons/uncanny/uncanny-automator-better-messages.php';
    require_once trailingslashit(dirname(__FILE__))     . 'addons/automatorwp/automatorwp.php';

    function better_messages_translation_file_opened( $file, $domain = '', $locale = '' )
    {
        if ( 'bp-better-messages' === $domain && is_string( $file ) && '' !== $file ) {
            $GLOBALS['better_messages_translation_files'][ (string) $locale ][ $file ] = true;
        }

        return $file;
    }

    add_filter( 'load_translation_file', 'better_messages_translation_file_opened', PHP_INT_MAX, 3 );

    add_action( 'plugins_loaded', 'Better_Messages_Init', 20 );

    require_once trailingslashit( dirname(__FILE__) ) . 'inc/admin-error-display.php';
    require_once trailingslashit( dirname(__FILE__) ) . 'inc/install.php';
    register_activation_hook( __FILE__, 'better_messages_activation' );
    register_deactivation_hook( __FILE__, 'better_messages_deactivation' );

    require_once trailingslashit( dirname(__FILE__) ) . 'inc/licensing/licensing.php';

}
