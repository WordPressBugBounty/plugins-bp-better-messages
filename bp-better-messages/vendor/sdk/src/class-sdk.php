<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK' ) ) {
    final class WordPlus_SDK
    {
        const CLOUD = 'cloud';

        const SERVER = 'https://api.wordplus.cloud/';

        private static $instance = null;

        private $path = '';

        private $version = '';

        private $products = array();

        private $themes = array();

        private $licences = array();

        private $admin_loaded = false;

        const PUSH_QUERY_VAR = 'wordplus-sw';

        private $push = null;

        private $pwa = null;

        private $app = null;

        private $phones = null;

        private $pickers = null;

        const STORAGE_JOB = 'wordplus_storage_job';

        const ENCRYPTION_JOB = 'wordplus_encryption_job';

        const VIDEO_EFFECTS_UPDATE = 'wordplus_video_effects_update';

        const RECORDING_SYNC = 'wordplus_recording_sync';

        const RECORDING_SWEEP = 'wordplus_recording_sweep';

        const MEDIA_QUERY_VAR = 'wordplus-media';
        const MEDIA_LINK_VARS = array( 'f', 'u', 'e', 't' );

        const MEDIA_JOB   = 'wordplus_media_job';
        const MEDIA_SWEEP = 'wordplus_media_sweep';

        private $media = null;

        const LINK_PREVIEWS_TRIM = 'wordplus_link_previews_trim';

        private $link_previews = null;

        const PAYMENTS_RECONCILE = 'wordplus_payments_reconcile';

        const PAYMENTS_PLAN = 'pay_plan';

        const PAYMENTS_SWITCH = 'pay_switch';

        const PAYMENTS_AGREE = 'pay_agree';

        const POLLS_ATTEMPTS = 'wordplus_polls_attempts';

        private $payments = null;

        private $recording = null;

        private $encryption = null;

        const EMOJI_CUT = 'wordplus_pickers_cut_emoji';

        const PICKERS_MEET = 'wordplus_pickers_meet';

        const NOTICE_ACTIONS = 'wordplus-notice-actions';

        private $storage = null;

        private $antispam = null;

        private $verification = null;

        private $cropper = null;

        private $image_editor = null;

        private $formatting = null;

        private $calendar = null;

        private $sms = null;

        private $toasts = null;

        private $tooltips = null;

        private $menus = null;

        const CREDITS_CHECK = 'wordplus_credits_check';

        private $credits = null;

        private $lightbox = null;

        private $emoji_guard = null;

        private $polls = null;

        private $places = null;

        private $data = null;

        private $capture = null;

        private $passes = null;

        private $sso = null;

        private $sign_in = null;

        private $mailer = null;

        private $delivery = null;

        private $scheduling = null;

        const SCHEDULING_HOLDS = 'wordplus_scheduling_holds';

        const SCHEDULING_FEEDS = 'wordplus_scheduling_feeds';

        const SCHEDULING_CALENDARS = 'wordplus_scheduling_calendars';

        const SCHEDULING_BACK = 'wordplus_calendar';

        private $video_effects = null;

        private $joins = null;

        private $assets = null;

        private $asset_hashes = array();

        const PARTS = array(
            'licensing'   => array( 'src/class-licence.php', 'src/class-trial.php', 'src/class-admin.php', 'src/class-assistant.php', 'pages' ),
            'install'     => array( 'src/class-install.php' ),
            'upgrade'     => array( 'src/class-upgrade.php', 'upgrade' ),
            'upgrade-trial' => array( 'upgrade/upgrade-trial.min.js' ),
            'support'     => array( 'src/class-support.php', 'support' ),
            'support-assistant' => array( 'support/support-assistant.min.js', 'src/class-assistant.php' ),
            'updater'     => array( 'src/class-updater.php' ),
            'theme-updater' => array( 'src/class-theme-updater.php' ),
            'credits'     => array( 'src/class-credits.php' ),
            'push'        => array( 'src/class-push.php', 'src/class-push-table.php', 'src/class-push-progressify.php', 'push' ),
            'pwa'         => array( 'src/class-pwa.php', 'src/class-pwa-icons.php', 'pwa' ),
            'app'         => array( 'src/class-app.php', 'src/class-app-devices.php' ),
            'phones'      => array( 'src/class-phones.php', 'src/class-phones-table.php', 'src/class-phones-signin.php', 'src/class-phones-links.php', 'src/class-phones-login.php', 'src/class-phones-key.php' ),
            'app-builder' => array( 'src/class-app-builder.php', 'src/class-app-builder-android.php', 'app-builder' ),
            'storage'     => array( 'src/class-storage.php', 'src/class-storage-admin.php', 'src/class-storage-cloud.php', 'src/class-storage-direct.php', 'src/class-storage-queue.php', 'src/class-storage-s3.php', 'src/class-storage-sweeper.php', 'storage' ),
            'pickers'     => array( 'src/class-pickers.php', 'src/pickers', 'pickers', 'stickers' ),
            'emoji-cdn'   => array( 'src/pickers/class-emoji-cdn.php' ),
            'toasts'      => array( 'src/class-toasts.php', 'toasts' ),
            'tooltips'    => array( 'src/class-tooltips.php', 'tooltips' ),
            'menus'       => array( 'src/class-menus.php', 'menus' ),
            'lightbox'    => array( 'src/class-lightbox.php', 'lightbox' ),
            'emoji-guard' => array( 'src/class-emoji-guard.php', 'emoji-guard' ),
            'video-effects' => array( 'src/class-video-effects.php', 'video-effects' ),
            'recording'   => array( 'src/class-recording.php', 'src/class-recording-store.php', 'src/class-recording-cloud.php', 'src/class-recording-sync.php', 'src/class-recording-rest.php', 'src/class-recording-files.php', 'recording' ),
            'websites'    => array( 'src/class-websites.php' ),
            'bookings'    => array( 'src/class-bookings.php', 'src/bookings' ),
            'ai'          => array( 'src/class-ai.php', 'src/ai', 'ai' ),
            'antispam'    => array( 'src/class-antispam.php', 'src/antispam', 'antispam' ),
            'verification' => array( 'src/class-verification.php', 'src/verification', 'verification' ),
            'cropper'     => array( 'src/class-cropper.php', 'cropper' ),
            'image-editor' => array( 'src/class-image-editor.php', 'image-editor' ),
            'sms'         => array( 'src/class-sms.php', 'src/sms', 'sms', 'geo/flags' ),
            'formatting'  => array( 'src/class-formatting.php', 'src/formatting', 'formatting' ),
            'calendar'    => array( 'src/class-calendar.php', 'src/calendar', 'calendar' ),
            'media'       => array( 'src/class-media.php', 'src/class-media-store.php', 'src/class-media-rest.php', 'src/class-media-files.php', 'src/class-media-hls.php', 'src/class-media-runner.php', 'src/class-media-html.php', 'src/class-media-templates.php', 'media' ),
            'payments'    => array( 'src/class-payments.php', 'src/class-payments-store.php', 'src/class-payments-sql.php', 'src/class-payments-asked.php', 'src/class-payments-tables.php', 'src/class-payments-seats.php', 'src/class-payments-gifts.php', 'src/class-payments-access.php', 'src/class-payments-products.php', 'src/class-payments-prices.php', 'src/class-payments-changes.php', 'src/class-payments-closed.php', 'src/class-payments-amounts.php', 'src/class-payments-coins-paid.php', 'src/class-payments-number.php', 'src/class-payments-crypto.php', 'src/class-payments-live.php', 'src/class-payments-transfers.php', 'src/class-payments-halves.php', 'src/class-payments-runner.php', 'src/class-payments-rest.php', 'src/class-payments-privacy.php', 'src/class-payments-admin.php', 'src/class-payments-billing.php', 'src/class-payments-words.php', 'src/class-payments-sellers.php', 'src/class-payments-earnings.php', 'src/class-payments-payouts.php', 'src/class-payments-payees.php', 'src/class-payments-guards.php', 'src/class-payments-data.php', 'src/class-payments-lines.php', 'src/class-payments-documents.php', 'src/class-payments-rates.php', 'src/class-payments-tax.php', 'src/class-payments-tax-file.php', 'src/class-payments-companies.php', 'src/class-payments-coupons.php', 'src/class-payments-tries.php', 'src/class-payments-invoices.php', 'src/class-payments-reminders.php', 'src/class-payments-installments.php', 'src/class-payments-switches.php', 'src/class-payments-moves.php', 'src/class-payments-postponed.php', 'src/class-payments-takeover.php', 'src/class-payments-stay.php', 'src/class-payments-ends.php', 'src/class-payments-costs.php', 'src/class-payments-saved.php', 'src/class-payments-agree.php', 'src/class-payments-refunds.php', 'src/class-payments-periods.php', 'src/class-payments-pdf.php', 'src/class-payments-former.php', 'src/class-payments-former-sales.php', 'src/class-payments-former-before.php', 'src/class-payments-former-numbers.php', 'src/class-payments-accounts.php', 'src/payments', 'payments' ),
            'polls'       => array( 'src/class-polls.php', 'src/class-polls-table.php', 'src/class-polls-rest.php', 'src/class-polls-sets.php', 'src/class-polls-sets-table.php', 'src/class-polls-sets-rest.php', 'polls' ),
            'places'      => array( 'src/class-places.php', 'src/places', 'places' ),
            'link-previews' => array( 'src/class-link-previews.php', 'src/link-previews', 'link-previews' ),
            'capture'     => array( 'src/class-capture.php', 'src/capture', 'capture' ),
            'delivery'    => array( 'src/class-delivery.php', 'src/class-delivery-table.php' ),
            'scheduling'  => array( 'src/class-scheduling.php', 'src/class-scheduling-store.php', 'src/class-scheduling-rules.php', 'src/class-scheduling-slots.php', 'src/class-scheduling-holds.php', 'src/class-scheduling-privacy.php', 'src/class-scheduling-display.php', 'src/class-scheduling-elements.php', 'src/class-scheduling-feeds.php', 'src/class-scheduling-ics.php', 'src/class-scheduling-calendars.php', 'src/class-scheduling-calendar.php', 'src/class-scheduling-calendar-google.php', 'src/class-scheduling-calendar-microsoft.php', 'src/class-scheduling-hours.php', 'scheduling' ),
            'scheduling-calendars' => array( 'src/class-scheduling-calendars.php', 'src/class-scheduling-calendar.php', 'src/class-scheduling-calendar-google.php', 'src/class-scheduling-calendar-microsoft.php' ),
            'captcha'     => array( 'src/class-captcha.php', 'src/captcha', 'captcha' ),
            'geo'         => array( 'src/class-geo.php', 'src/class-addresses.php', 'src/geo', 'geo/flags', 'geo/geo-admin.min.js' ),
            'profiles'    => array( 'src/class-profiles.php', 'src/profiles', 'src/profiles/class-visitor-move.php', 'profiles' ),
            'encryption'  => array( 'src/class-encryption-config.php', 'src/class-encryption.php', 'src/class-encryption-index.php', 'src/class-encryption-job.php', 'src/class-encryption-admin.php', 'src/class-encryption-files.php', 'src/class-encryption-stores.php', 'src/class-encryption-addresses.php', 'encryption' ),
            'encryption-read' => array( 'src/class-encryption.php', 'src/class-encryption-index.php', 'src/class-encryption-job.php', 'src/class-encryption-admin.php', 'src/class-encryption-files.php', 'src/class-encryption-stores.php', 'src/class-encryption-addresses.php', 'encryption' ),
            'spam'        => array( 'src/class-spam.php', 'src/class-spam-table.php', 'src/class-spam-limits.php', 'src/class-spam-counters.php' ),
            'data'        => array( 'src/class-data.php', 'src/class-data-kinds.php', 'src/class-data-log.php' ),
            'passes'      => array( 'src/class-passes.php' ),
            'sso'         => array( 'src/class-sso.php', 'src/class-sso-providers.php', 'src/class-scim.php', 'src/sso' ),
            'sign-in'     => array( 'src/class-sign-in.php', 'src/class-sign-in-email-code.php', 'src/class-passkeys.php', 'src/class-webauthn.php', 'sign-in' ),
            'mailer'      => array( 'src/class-mailer.php' ),
            'mcp-server'  => array( 'src/class-mcp-server.php', 'src/mcp-server', 'mcp-server' ),
            'mail'        => array( 'src/class-mail.php', 'src/mail', 'mail' ),
            'assistants'  => array( 'src/class-assistants.php', 'src/assistants' ),
            'browsing'    => array( 'src/class-browsing.php', 'browsing' ),
            'forms'       => array( 'src/class-forms.php', 'src/forms', 'forms' ),
            'knowledge'   => array( 'src/class-knowledge.php', 'src/knowledge' ),
            'app-stores'  => array( 'src/class-app-stores.php', 'src/app-stores' ),
            'joins'       => array( 'src/class-joins.php', 'src/joins', 'joins', 'src/profiles/class-visitor-move.php' ),
        );

        const GEO_DAILY = 'wordplus_geo_daily';

        private $part_copies = array();

        const OWN_SEALING = 'src/class-encryption-stores.php';

        private $own_sealing = null;

        const PAGE_OPTIONS = array(
            'pickers' => array( 'wordplus_pickers' ),
            'storage' => array( 'wordplus_storage' ),
            'push'    => array( 'wordplus_push_keys', 'bp_better_messages_vapid_keys' ),
            'pwa'     => array( 'wordplus_pwa' ),
            'video-effects' => array( 'wordplus_video_effects' ),
            'recording'   => array( 'wordplus_recording' ),
            'antispam'    => array( 'wordplus_antispam' ),
            'verification' => array( 'wordplus_verification' ),
            'sms'         => array( 'wordplus_sms' ),
            'media'       => array( 'wordplus_media', 'wordplus_media_db' ),
            'payments'    => array( 'wordplus_payments', 'wordplus_payments_db' ),
            'polls'       => array( 'wordplus_polls_db' ),
            'places'      => array( 'wordplus_places' ),
            'scheduling'  => array( 'wordplus_scheduling_db' ),
        );

        const TRACKING_SYNC = 'wordplus_sdk_tracking_sync';

        const TRACKING_SOON = 'wordplus_sdk_tracking_soon';

        const WAITING_EVENT = 'wordplus_sdk_check_waiting';

        private $tracking = null;

        private $i18n = null;

        private $on_request = array();

        private $plugin_data = array();

        private $visitors = null;

        private $visitor_emails = null;

        private $email = null;

        private $web_reader = null;

        private $web_search = null;

        private $site_icons = null;

        private $secrets = null;

        private $cors = null;

        private $users = null;

        private $websites = null;

        private $bookings = null;

        private $captcha = null;

        private $mcp_server = null;

        private $assistants = null;

        private $knowledge = null;

        private $app_stores = null;

        private $geo = null;

        private $addresses = null;

        private $profiles = null;

        private $spam = null;

        private $forms = null;

        private $mail = null;

        private $visitor_move = null;

        const WEBSITES_SYNC = 'wordplus_sdk_websites_sync';

        const WEBSITES_SOON = 'wordplus_sdk_websites_soon';

        private $ai = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public static function boot( $path, $version, array $products )
        {
            $sdk          = self::instance();
            $sdk->path    = rtrim( (string) $path, '/' );
            $sdk->version = (string) $version;

            foreach ( $products as $product ) {
                $sdk->register( $product );
            }

            foreach ( isset( $GLOBALS['wordplus_sdk_themes'] ) && is_array( $GLOBALS['wordplus_sdk_themes'] ) ? $GLOBALS['wordplus_sdk_themes'] : array() as $theme ) {
                $sdk->register_theme( (array) $theme );
            }

            add_action( 'rest_api_init', array( $sdk, 'rest_api_init' ), 0 );
            add_action( 'wordplus_sdk_on_request_fetched', array( $sdk, 'on_request_fetched' ), 10, 3 );

            add_action( 'admin_init', array( __CLASS__, 'make_site_identity' ), 0 );
            add_action( 'rest_api_init', array( __CLASS__, 'make_site_identity' ), -1 );
            add_action( 'update_option_home', array( __CLASS__, 'site_address_changed' ), 10, 2 );
            add_action( 'update_option_siteurl', array( __CLASS__, 'site_address_changed' ), 10, 2 );

            if ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
                add_action( 'init', array( __CLASS__, 'make_site_identity' ), 0 );
            }

            add_filter( 'query_vars', array( $sdk, 'push_query_var' ) );
            add_action( 'parse_request', array( $sdk, 'maybe_serve_push_worker' ) );

            add_action( 'deleted_user', array( $sdk, 'push_deleted_user' ) );

            add_filter( 'authenticate', array( $sdk, 'sign_in_authenticate' ), 99, 3 );
            add_filter( 'authenticate', array( $sdk, 'sign_in_email_code' ), 40, 3 );
            add_action( 'login_init', array( $sdk, 'sign_in_login_init' ) );

            add_filter( 'authenticate', array( $sdk, 'passkeys_authenticate' ), 40, 3 );
            add_action( 'login_form', array( $sdk, 'passkeys_login_form' ) );
            add_action( 'wp_login', array( $sdk, 'passkeys_logged_in' ), 10, 2 );
            add_action( 'show_user_profile', array( $sdk, 'passkeys_profile_card' ) );
            add_action( 'admin_notices', array( $sdk, 'passkeys_admin_offer' ) );
            add_action( 'deleted_user', array( $sdk, 'passkeys_deleted_user' ) );

            add_filter( 'superpwa_sw_template', array( $sdk, 'push_join_worker' ) );
            add_filter( 'pwaforwp_sw_js_template', array( $sdk, 'push_join_worker' ) );
            add_action( 'wp_front_service_worker', array( $sdk, 'push_join_service_worker' ) );
            add_filter( 'site_status_tests', array( $sdk, 'site_status_tests' ) );
            add_action( 'admin_init', array( $sdk, 'push_refresh_host_file' ) );

            add_filter( 'determine_current_user', array( $sdk, 'app_user' ), 30 );
            add_filter( 'query_vars', array( $sdk, 'app_query_vars' ) );
            add_action( 'parse_request', array( $sdk, 'maybe_serve_app' ) );
            add_action( 'after_password_reset', array( $sdk, 'app_password_reset' ) );
            add_action( 'profile_update', array( $sdk, 'app_profile_update' ), 10, 2 );

            add_action( 'wp_logout', array( $sdk, 'phones_logged_out' ) );
            add_action( 'wordplus_phones_clean', array( $sdk, 'run_phones_clean' ) );
            add_action( 'wp_set_password', array( $sdk, 'phones_password_set' ), 10, 3 );
            add_filter( 'auth_cookie_expiration', array( $sdk, 'phones_cookie_life' ), 10, 3 );
            add_filter( 'query_vars', array( $sdk, 'phones_query_vars' ) );
            add_action( 'parse_request', array( $sdk, 'phones_maybe_signin' ) );
            add_action( 'init', array( $sdk, 'phones_association' ), 1 );

            add_action( self::TRACKING_SYNC, array( $sdk, 'run_tracking_sync' ) );
            add_action( self::TRACKING_SOON, array( $sdk, 'run_tracking_sync' ) );

            add_action( self::WAITING_EVENT, array( $sdk, 'check_waiting' ), 10, 2 );

            add_action( self::WEBSITES_SYNC, array( $sdk, 'run_websites_sync' ) );
            add_action( self::WEBSITES_SOON, array( $sdk, 'run_websites_sync' ) );
            add_action( 'wordplus_sdk_licence_activated', array( $sdk, 'websites_activated' ) );

            add_action( 'wordplus_site_icons_fetch', array( $sdk, 'run_site_icon_fetch' ), 10, 3 );

            add_action( self::CREDITS_CHECK, array( $sdk, 'run_credits_check' ) );
            add_action( 'admin_notices', array( $sdk, 'credits_notice' ) );

            add_action( 'admin_notices', array( $sdk, 'service_alerts_notice' ) );
            add_action( 'admin_post_wordplus_service_alert_hide', array( $sdk, 'service_alert_hide' ) );

            add_action( self::STORAGE_JOB, array( $sdk, 'run_storage_job' ) );

            add_action( 'wordplus_spam_prune', array( $sdk, 'run_spam_prune' ) );

            add_action( 'rest_api_init', array( $sdk, 'forms_routes' ) );
            add_action( 'admin_init', array( $sdk, 'forms_privacy' ) );
            add_action( 'wordplus_forms_prune', array( $sdk, 'run_forms_prune' ) );

            add_action( 'rest_api_init', array( $sdk, 'mail_routes' ) );
            add_action( 'wordplus_mail_check', array( $sdk, 'run_mail_check' ) );
            add_action( 'wordplus_mail_queue', array( $sdk, 'run_mail_queue' ) );
            add_filter( 'cron_schedules', array( $sdk, 'mail_schedules' ) );
            add_action( 'admin_init', array( $sdk, 'mail_schedule' ) );
            add_action( 'admin_post_wordplus_mail_spawn', array( $sdk, 'run_mail_spawn' ) );
            add_action( 'admin_post_nopriv_wordplus_mail_spawn', array( $sdk, 'run_mail_spawn' ) );

            add_action( self::ENCRYPTION_JOB, array( $sdk, 'run_encryption_job' ) );
            add_action( 'admin_notices', array( $sdk, 'encryption_notice' ) );
            add_action( 'network_admin_notices', array( $sdk, 'encryption_notice' ) );
            add_filter( 'site_status_tests', array( $sdk, 'encryption_health' ) );

            add_action( self::EMOJI_CUT, array( $sdk, 'run_emoji_cut' ) );

            add_action( 'activated_plugin', array( $sdk, 'schedule_pickers_meet' ) );
            add_action( 'upgrader_process_complete', array( $sdk, 'schedule_pickers_meet' ) );
            add_action( self::PICKERS_MEET, array( $sdk, 'run_pickers_meet' ) );

            add_action( self::VIDEO_EFFECTS_UPDATE, array( $sdk, 'run_video_effects_update' ) );

            add_action( self::RECORDING_SYNC, array( $sdk, 'run_recording_sync' ) );
            add_action( self::RECORDING_SWEEP, array( $sdk, 'run_recording_sweep' ) );
            add_action( 'wordplus_storage_cloud_finished', array( $sdk, 'recording_files_stored' ), 10, 4 );

            add_filter( 'query_vars', array( $sdk, 'media_query_var' ) );
            add_action( 'parse_request', array( $sdk, 'maybe_serve_media' ) );
            add_action( self::MEDIA_JOB, array( $sdk, 'run_media_job' ) );
            add_action( self::MEDIA_SWEEP, array( $sdk, 'run_media_sweep' ) );

            add_action( self::PAYMENTS_RECONCILE, array( $sdk, 'run_payments_reconcile' ) );
            add_action( 'delete_user', array( $sdk, 'payments_delete_user' ) );
            add_action( 'wpmu_delete_user', array( $sdk, 'payments_delete_network_user' ) );
            add_action( 'user_register', array( $sdk, 'payments_user_registered' ), -1000 );
            add_filter( 'wp_pre_insert_user_data', array( $sdk, 'note_user_row' ), PHP_INT_MAX, 2 );
            add_filter( 'insert_user_meta', array( $sdk, 'note_user_written' ), PHP_INT_MAX, 3 );
            add_action( 'init', array( $sdk, 'payments_settle_member' ), 0 );
            add_action( 'parse_request', array( $sdk, 'payments_step' ), 1 );

            add_action( 'password_reset', array( $sdk, 'joins_password_reset' ), 1 );
            add_action( 'password_reset', array( $sdk, 'joins_password_reset_done' ), 1000 );
            add_action( 'after_password_reset', array( $sdk, 'joins_password_is_new' ), 1000 );
            add_action( 'wordplus_address_confirmed', array( $sdk, 'joins_address_confirmed' ), 1, 2 );
            add_filter( 'wp_pre_insert_user_data', array( $sdk, 'joins_user_data' ), 1000, 3 );
            add_filter( 'send_email_change_email', array( $sdk, 'joins_tells_change' ), 1000, 3 );
            add_action( 'user_profile_update_errors', array( $sdk, 'joins_profile_errors' ), 10, 3 );
            add_action( 'personal_options_update', array( $sdk, 'joins_address_wished' ), 9 );
            add_action( 'bp_actions', array( $sdk, 'joins_buddypress_settings' ), 9 );
            add_action( 'woocommerce_save_account_details_errors', array( $sdk, 'joins_woocommerce_details' ), 10, 2 );
            add_filter( 'add_user_metadata', array( $sdk, 'joins_keeps_wish' ), 1000, 4 );
            add_filter( 'update_user_metadata', array( $sdk, 'joins_keeps_wish' ), 1000, 4 );
            add_filter( 'determine_current_user', array( $sdk, 'joins_current_user' ), 1000 );
            add_filter( 'authenticate', array( $sdk, 'joins_authenticate' ), 1000 );
            add_action( 'parse_request', array( $sdk, 'joins_page' ), 0 );
            add_action( 'admin_init', array( $sdk, 'joins_admin_page' ), 0 );
            add_action( 'wordplus_payments_paid', array( $sdk, 'joins_paid' ) );
            add_action( 'wordplus_join_email', array( $sdk, 'joins_email' ) );
            add_action( 'wordplus_join_end_plans', array( $sdk, 'joins_end_plans' ) );
            add_action( 'wordplus_join_question', array( $sdk, 'joins_question' ) );
            add_action( 'wordplus_join_steps', array( $sdk, 'joins_steps' ), 10, 2 );
            add_action( 'wordplus_join_left', array( $sdk, 'joins_left' ), 10, 2 );
            add_action( 'wordplus_payments_subscription_changed', array( $sdk, 'joins_plan_changed' ) );
            add_action( 'wordplus_payments_agreed', array( $sdk, 'joins_agreed' ), 10, 2 );
            add_filter( 'wordplus_payments_can_checkout', array( $sdk, 'joins_may_charge' ), 1000, 5 );
            add_action( 'wp_login', array( $sdk, 'joins_logged_in' ), 10, 2 );
            add_action( 'wordplus_join_clean', array( $sdk, 'joins_clean' ) );

            add_action( self::POLLS_ATTEMPTS, array( $sdk, 'run_polls_attempts' ) );

            add_action( 'deleted_user', array( $sdk, 'scheduling_deleted_user' ) );
            add_action( self::SCHEDULING_HOLDS, array( $sdk, 'run_scheduling_holds' ) );
            add_action( self::SCHEDULING_FEEDS, array( $sdk, 'run_scheduling_feeds' ) );
            add_action( self::SCHEDULING_CALENDARS, array( $sdk, 'run_scheduling_calendars' ) );
            add_action( 'parse_request', array( $sdk, 'scheduling_calendar_back' ), 1 );

            add_action( self::LINK_PREVIEWS_TRIM, array( $sdk, 'run_link_previews_trim' ) );

            if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
                WP_CLI::add_command( 'wordplus site', function ( $args, $assoc ) use ( $sdk ) {
                    $sdk->site()->cli( (array) $args, (array) $assoc );
                }, array( 'shortdesc' => 'Says whether this site is the live site or a staging copy (status), or says what a copy is (declare staging|move|separate, or live for a site marked a staging copy of itself).' ) );
                WP_CLI::add_command( 'wordplus media work', array( $sdk, 'cli_media_work' ), array( 'shortdesc' => 'Runs the videos\' runner: starts queued videos and asks each way about those it has.' ) );
                WP_CLI::add_command( 'wordplus media check', array( $sdk, 'cli_media_check' ), array( 'shortdesc' => 'Checks whether this server can convert videos.' ) );
                WP_CLI::add_command( 'wordplus payments check', array( $sdk, 'cli_payments_check' ), array( 'shortdesc' => 'Checks a payment provider against the payments part\'s contract, as far as a site can without a sale. Writes nothing.' ) );
                WP_CLI::add_command( 'wordplus payments former', array( $sdk, 'cli_payments_former' ), array( 'shortdesc' => 'Lists former members whose number another account got, or answers whose their payments and sales are (same <number>, other <number>, same --all).' ) );
            }

            add_action( 'parse_request', array( $sdk, 'mcp_server_discovery' ), 0 );
            add_action( 'wordplus_mcp_server_prune', array( $sdk, 'mcp_server_prune' ) );
            add_action( 'deleted_user', array( $sdk, 'mcp_server_deleted_user' ) );
            add_filter( 'application_password_is_api_request', array( $sdk, 'mcp_server_basic' ) );
            if ( is_admin() ) {
                add_action( 'admin_menu', array( $sdk, 'mcp_server_menu' ) );
            }

            add_action( 'wordplus_sdk_check_' . self::CLOUD, array( $sdk, 'run_ai_prices' ), 20 );
            add_action( 'upgrader_process_complete', array( $sdk, 'video_effects_after_update' ) );

            add_action( self::GEO_DAILY, array( $sdk, 'run_geo_daily' ) );
            add_filter( 'rest_request_before_callbacks', array( $sdk, 'addresses_rest' ), 10, 1 );
            add_action( 'wp_login', array( $sdk, 'addresses_login' ), 10, 2 );
            add_action( 'deleted_user', array( $sdk, 'addresses_deleted_user' ) );
            add_action( 'wordplus_visitor_seen', array( $sdk, 'addresses_visitor_seen' ) );

            add_filter( 'pre_get_avatar_data', array( $sdk, 'profile_avatar_data' ), 20, 2 );
            add_action( 'delete_user', array( $sdk, 'profile_deleted_user' ) );
            add_action( 'wpmu_delete_user', array( $sdk, 'profile_deleted_network_user' ) );

            if ( is_admin() ) {
                add_filter( 'wp_privacy_personal_data_exporters', array( $sdk, 'visitor_exporters' ) );
                add_filter( 'wp_privacy_personal_data_erasers', array( $sdk, 'visitor_erasers' ) );
                add_filter( 'user_profile_picture_description', array( $sdk, 'profile_picture_description' ), 10, 2 );
                add_action( 'admin_post_wordplus_profile_remove_photo', array( $sdk, 'profile_admin_remove_photo' ) );
                add_filter( 'manage_users_columns', array( $sdk, 'addresses_users_columns' ) );
                add_filter( 'manage_users_custom_column', array( $sdk, 'addresses_users_column' ), 10, 3 );
                add_action( 'personal_options', array( $sdk, 'addresses_profile_summary' ) );
                add_action( 'show_user_profile', array( $sdk, 'addresses_profile_box' ), 1 );
                add_action( 'edit_user_profile', array( $sdk, 'addresses_profile_box' ), 1 );
            }

            if ( is_multisite() ) {
                add_action( 'wp_uninitialize_site', array( $sdk, 'retire_storage_site' ), 1 );
                add_filter( 'wpmu_drop_tables', array( $sdk, 'mcp_server_drop_tables' ), 10, 2 );
            }

            if ( is_admin() ) {
                add_action( 'admin_enqueue_scripts', array( $sdk, 'notice_actions_style' ) );
                add_action( 'init', array( $sdk, 'load_text_domain' ), 0 );
                add_action( 'admin_init', array( $sdk, 'take_hand_overs' ) );
                add_action( 'pre_uninstall_plugin', array( $sdk, 'tracking_uninstalling' ) );
                add_filter( 'wp_privacy_personal_data_exporters', array( $sdk, 'payments_exporters' ) );
                add_filter( 'wp_privacy_personal_data_erasers', array( $sdk, 'payments_erasers' ) );
                add_filter( 'wp_privacy_personal_data_exporters', array( $sdk, 'joins_exporters' ) );
                add_filter( 'wp_privacy_personal_data_erasers', array( $sdk, 'joins_erasers' ) );
                add_filter( 'wp_privacy_personal_data_exporters', array( $sdk, 'scheduling_exporters' ) );
                add_filter( 'wp_privacy_personal_data_erasers', array( $sdk, 'scheduling_erasers' ) );
                add_filter( 'wp_privacy_personal_data_exporters', array( $sdk, 'phones_exporters' ) );
                add_filter( 'wp_privacy_personal_data_erasers', array( $sdk, 'phones_erasers' ) );
                add_action( 'admin_post_wordplus_payments_export', array( $sdk, 'payments_export' ) );
                add_action( 'admin_post_wordplus_payments_data_export', array( $sdk, 'payments_data' ), 1 );
                add_action( 'admin_post_wordplus_payments_payouts', array( $sdk, 'payments_payouts' ) );
                add_action( 'admin_post_wordplus_payments_statement', array( $sdk, 'payments_statement' ) );
                add_action( 'admin_post_wordplus_payments_document', array( $sdk, 'payments_document' ) );
                add_action( 'admin_post_wordplus_payments_documents', array( $sdk, 'payments_documents' ) );
                add_action( 'admin_post_wordplus_payments_pay', array( $sdk, 'payments_pay' ) );
                add_action( 'admin_post_nopriv_wordplus_payments_pay', array( $sdk, 'payments_pay' ) );
                add_action( 'admin_post_wordplus_payments_method', array( $sdk, 'payments_method' ) );
                add_action( 'admin_post_wordplus_payments_seller', array( $sdk, 'payments_seller' ) );
                add_action( 'admin_post_nopriv_wordplus_payments_seller', array( $sdk, 'payments_seller' ) );
                $sdk->load_admin();
            }

            if ( $sdk->wants_updaters() ) {
                $sdk->load_updaters();
            }
        }

        public function register( array $config )
        {
            $product = new WordPlus_SDK_Product( $config );

            $this->products[ $product->slug() ] = $product;

            $this->licence( $product );

            if ( '' !== $product->file() && ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
                add_action( 'activate_' . $product->basename(), function ( $network_wide = false ) use ( $product ) {
                    $this->tracking()->activated( $product, (bool) $network_wide );
                    if ( $product->admin() ) {
                        $product->admin()->activated();
                    }
                } );
                add_action( 'deactivate_' . $product->basename(), function ( $network_wide = false ) use ( $product ) {
                    $this->tracking()->deactivated( $product, (bool) $network_wide );
                } );
            }

            if ( $this->admin_loaded ) {
                $product->admin();
                if ( $product->upgrade() ) {
                    $product->upgrade()->admin_hooks();
                }
                if ( $product->support() ) {
                    $product->support()->admin_hooks();
                }
                $this->tracking()->admin_hooks();
            }

            if ( '' !== $this->path && $this->wants_updaters() ) {
                $product->updater();
            }

            if ( did_action( 'init' ) ) {
                $this->take_hand_over( $product );
            }
        }

        const HAND_OVER_TTL = 2592000;

        private function hand_over_option( $slug )
        {
            return 'wordplus_sdk_handover_' . str_replace( '-', '_', (string) $slug );
        }

        public function hand_over( $slug, array $answer, $url )
        {
            $product = $this->product( $slug );

            if ( null !== $product ) {
                $product->licence()->store_purchase( $answer, $slug );

                return;
            }

            update_site_option( $this->hand_over_option( $slug ), array( 'answer' => $answer, 'url' => (string) $url, 'time' => time(), 'checked' => time() ) );
        }

        const WAITING_CHECK = 43200;

        public function waiting( $slug, $url )
        {
            $waiting = $this->waiting_record( $slug, $url );

            if ( null === $waiting ) {
                return false;
            }

            $args = array( (string) $slug, (string) $url );

            if ( ( ! isset( $waiting['checked'] ) || (int) $waiting['checked'] < time() - self::WAITING_CHECK ) && ! wp_next_scheduled( self::WAITING_EVENT, $args ) ) {
                wp_schedule_single_event( time(), self::WAITING_EVENT, $args );
            }

            return true;
        }

        private function waiting_record( $slug, $url )
        {
            $waiting = get_site_option( $this->hand_over_option( $slug ), null );

            if ( ! is_array( $waiting ) || empty( $waiting['answer'] ) || ! is_array( $waiting['answer'] )
                || (int) $waiting['time'] < time() - self::HAND_OVER_TTL || (string) $waiting['url'] !== (string) $url ) {
                return null;
            }

            return $waiting;
        }

        public function check_waiting( $slug, $url )
        {
            $option  = $this->hand_over_option( (string) $slug );
            $waiting = $this->waiting_record( $slug, $url );

            if ( null === $waiting ) {
                return;
            }

            $licence = null;

            foreach ( $this->products as $product ) {
                $licence = $product->licence();
                break;
            }

            $gone = null !== $licence && method_exists( $licence, 'waiting_gone' ) ? $licence->waiting_gone( $waiting['answer'], (string) $slug, (string) $url ) : null;

            if ( null === $gone ) {
                return;
            }

            if ( $gone ) {
                delete_site_option( $option );

                return;
            }

            $waiting['checked'] = time();
            update_site_option( $option, $waiting );
        }

        public function dismiss_waiting( $slug )
        {
            delete_site_option( $this->hand_over_option( $slug ) );
        }

        public function take_hand_overs()
        {
            foreach ( $this->products as $product ) {
                $this->take_hand_over( $product );
            }
        }

        private function take_hand_over( WordPlus_SDK_Product $product )
        {
            $option  = $this->hand_over_option( $product->slug() );
            $waiting = get_site_option( $option, null );

            if ( ! is_array( $waiting ) || empty( $waiting['answer'] ) || ! is_array( $waiting['answer'] ) ) {
                return;
            }

            if ( (int) $waiting['time'] < time() - self::HAND_OVER_TTL ) {
                delete_site_option( $option );

                return;
            }

            if ( $waiting['url'] !== $product->licence()->url() ) {
                return;
            }

            $product->licence()->store_purchase( $waiting['answer'], $product->slug() );
            delete_site_option( $option );
        }

        private function wants_updaters()
        {
            return is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
        }

        public function product( $slug )
        {
            return isset( $this->products[ $slug ] ) ? $this->products[ $slug ] : null;
        }

        public function products()
        {
            return $this->products;
        }

        public function register_theme( array $config )
        {
            if ( empty( $config['slug'] ) ) {
                return null;
            }

            $config['type'] = 'theme';

            if ( empty( $config['version'] ) && function_exists( 'wp_get_theme' ) ) {
                $config['version'] = (string) wp_get_theme( ! empty( $config['stylesheet'] ) ? (string) $config['stylesheet'] : (string) $config['slug'] )->get( 'Version' );
            }

            $theme = new WordPlus_SDK_Product( $config );

            $this->themes[ $theme->slug() ] = $theme;

            if ( '' !== $this->path && $this->wants_updaters() ) {
                $theme->updater();
            }

            return $theme;
        }

        public function theme( $slug )
        {
            return isset( $this->themes[ $slug ] ) ? $this->themes[ $slug ] : null;
        }

        public function themes()
        {
            return $this->themes;
        }

        public function host( $slug )
        {
            $addon = $this->product( $slug );

            foreach ( $this->products as $product ) {
                if ( $product->slug() !== $slug && '' !== $product->addon( $slug )
                    && ( null === $addon || $addon->licence()->is_network() === $product->licence()->is_network() ) ) {
                    return $product;
                }
            }

            return null;
        }

        public function licence( WordPlus_SDK_Product $product )
        {
            $store = $product->licence_store();

            if ( ! isset( $this->licences[ $store ] ) ) {
                $this->licences[ $store ] = '' !== $store && $this->load_licensing() ? new WordPlus_SDK_Licence( $store, $this ) : new WordPlus_SDK_No_Licence( $store, $this );
            }

            return $this->licences[ $store ];
        }

        public function load_licensing( $relative = 'src/class-licence.php', $class = 'WordPlus_SDK_Licence' )
        {
            if ( class_exists( $class, false ) ) {
                return true;
            }

            if ( ! $this->has_part( 'licensing' ) ) {
                return false;
            }

            $file = $this->path( $relative );
            if ( ! is_readable( $file ) ) {
                return false;
            }

            require_once $file;

            return class_exists( $class, false );
        }

        public function load_install()
        {
            if ( class_exists( 'WordPlus_SDK_Install', false ) ) {
                return true;
            }

            if ( ! $this->has_part( 'install' ) ) {
                return false;
            }

            $file = $this->path( 'src/class-install.php' );
            if ( ! is_readable( $file ) ) {
                return false;
            }

            require_once $file;

            return class_exists( 'WordPlus_SDK_Install', false );
        }

        public function load_support()
        {
            if ( class_exists( 'WordPlus_SDK_Support', false ) ) {
                return true;
            }

            if ( ! $this->has_part( 'support' ) ) {
                return false;
            }

            $file = $this->path( 'src/class-support.php' );
            if ( ! is_readable( $file ) ) {
                return false;
            }

            require_once $file;

            return class_exists( 'WordPlus_SDK_Support', false );
        }

        public function load_upgrade()
        {
            if ( class_exists( 'WordPlus_SDK_Upgrade', false ) ) {
                return true;
            }

            if ( ! $this->has_part( 'upgrade' ) ) {
                return false;
            }

            $file = $this->path( 'src/class-upgrade.php' );
            if ( ! is_readable( $file ) ) {
                return false;
            }

            require_once $file;

            return class_exists( 'WordPlus_SDK_Upgrade', false );
        }

        public function products_on( $store )
        {
            return array_values( array_filter( $this->products, function ( WordPlus_SDK_Product $product ) use ( $store ) {
                return $product->licence_store() === $store;
            } ) );
        }

        public function server()
        {
            return trailingslashit( (string) apply_filters( 'wordplus_sdk_server', self::SERVER ) );
        }

        public function path( $relative = '' )
        {
            return $this->copy_for( (string) $relative ) . ( '' === $relative ? '' : '/' . ltrim( $relative, '/' ) );
        }

        public function url( $relative = '' )
        {
            return plugins_url( ltrim( $relative, '/' ), $this->copy_for( (string) $relative ) . '/start.php' );
        }

        public static function part_of( $relative )
        {
            $relative = trim( (string) $relative, '/' );

            foreach ( self::PARTS as $part => $paths ) {
                foreach ( $paths as $path ) {
                    if ( $relative === $path || 0 === strpos( $relative, $path . '/' ) ) {
                        return $part;
                    }
                }
            }

            return null;
        }

        public function part_copy( $part )
        {
            if ( ! isset( self::PARTS[ $part ] ) ) {
                return '';
            }

            if ( ! isset( $this->part_copies[ $part ] ) ) {
                $marker = self::PARTS[ $part ][0];
                $found  = is_readable( $this->path . '/' . $marker ) ? $this->path . '/' . $marker : $this->locate( $marker );

                $this->part_copies[ $part ] = null === $found ? '' : substr( $found, 0, - strlen( '/' . $marker ) );
            }

            return $this->part_copies[ $part ];
        }

        public function has_part( $part )
        {
            return '' !== $this->part_copy( $part );
        }

        private function copy_for( $relative )
        {
            $copies = array();

            foreach ( array_keys( self::PARTS ) as $part ) {
                $copy = self::in_part( $part, $relative ) ? $this->part_copy( $part ) : '';

                if ( '' !== $copy ) {
                    $copies[] = $copy;
                }
            }

            if ( count( $copies ) > 1 ) {
                foreach ( $copies as $copy ) {
                    if ( file_exists( $copy . '/' . trim( (string) $relative, '/' ) ) ) {
                        return $copy;
                    }
                }
            }

            return array() === $copies ? $this->path : $copies[0];
        }

        private static function in_part( $part, $relative )
        {
            $relative = trim( (string) $relative, '/' );

            foreach ( isset( self::PARTS[ $part ] ) ? self::PARTS[ $part ] : array() as $path ) {
                if ( $relative === $path || 0 === strpos( $relative, $path . '/' ) ) {
                    return true;
                }
            }

            return false;
        }

        public function version()
        {
            return $this->version;
        }

        public static function name_table( $property, $table )
        {
            global $wpdb;

            if ( ! is_object( $wpdb ) ) {
                return;
            }

            if ( isset( $GLOBALS['wp_version'] ) && version_compare( (string) $GLOBALS['wp_version'], '6.1', '<' ) ) {
                @$wpdb->$property = $table;
            } else {
                $wpdb->$property = $table;
            }
        }

        public static function files()
        {
            static $files = null;

            if ( null === $files ) {
                if ( ! class_exists( 'WP_Filesystem_Direct', false ) ) {
                    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
                    require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
                }

                $files = new WP_Filesystem_Direct( null );
            }

            return $files;
        }

        public static function no_page_cache( $reason, $headers = true )
        {
            add_filter( 'cache_enabler_bypass_cache', '__return_true', PHP_INT_MAX );
            add_filter( 'w3tc_can_cache', '__return_false', PHP_INT_MAX );
            add_filter( 'wpo_can_cache_page', '__return_false', PHP_INT_MAX );
            add_filter( 'do_rocket_generate_caching_files', '__return_false', PHP_INT_MAX );
            add_filter( 'wphb_should_cache_exit', '__return_true', PHP_INT_MAX );
            add_filter( 'wp_cache_eof_tags', array( __CLASS__, 'no_page_end' ), PHP_INT_MAX );
            do_action( 'litespeed_control_set_nocache', (string) $reason );

            if ( function_exists( 'wpfc_exclude_current_page' ) ) {
                wpfc_exclude_current_page();
            }

            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                define( 'DONOTCACHEPAGE', true );
            }

            if ( $headers && ! headers_sent() ) {
                nocache_headers();
            }
        }

        public static function no_page_end()
        {
            return '/(?!)/';
        }

        public static function several_activated()
        {
            return did_action( 'activated_plugin' ) > 1;
        }

        private static $snapshot = null;

        private static $transactions = 0;

        private static $committed = array();

        public static function transaction( callable $run, $code = 'wordplus_transaction_failed', $tries = 3 )
        {
            if ( self::$transactions > 0 ) {
                return $run();
            }

            try {
                $result = self::transact( $run, $code, $tries );
                $told   = is_wp_error( $result ) ? array() : self::$committed;
            } finally {
                self::$committed = array();
            }

            foreach ( $told as $tell ) {
                try {
                    $tell();
                } catch ( \Throwable $e ) {
                    unset( $e );
                }
            }

            return $result;
        }

        public static function after_commit( callable $tell )
        {
            if ( self::$transactions > 0 ) {
                self::$committed[] = $tell;
            } else {
                $tell();
            }
        }

        private static function transact( callable $run, $code, $tries )
        {
            global $wpdb;

            require_once __DIR__ . '/class-held-connection.php';

            self::$transactions++;
            $snapshot = self::snapshot_isolation();
            $held     = new WordPlus_SDK_Held_Connection();

            if ( $snapshot ) {
                $wpdb->query( 'SET SESSION innodb_snapshot_isolation = OFF' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            }

            try {
                for ( $try = 1; ; $try++ ) {
                    if ( false === $held->query( 'START TRANSACTION' ) ) {
                        return new WP_Error( 'wordplus_read_failed', self::last_error() );
                    }

                    $held->hold();
                    self::$committed = array();

                    $lost  = '';
                    $watch = function ( $sql ) use ( &$lost, $wpdb, $held ) {
                        if ( '' === $lost && self::rolled_back() ) {
                            $lost = self::last_error();
                        } elseif ( '' === $lost ) {
                            $lost = $held->lost() ? WordPlus_SDK_Held_Connection::WORDS : $held->refused();
                        }

                        if ( '' === $lost ) {
                            return $sql;
                        }

                        $wpdb->flush();
                        $wpdb->last_error = $lost;

                        return '';
                    };

                    add_filter( 'query', $watch, PHP_INT_MAX );

                    try {
                        $result = $run();
                    } catch ( \Throwable $e ) {
                        if ( ! $held->lost() ) {
                            remove_filter( 'query', $watch, PHP_INT_MAX );
                            $held->query( 'ROLLBACK' );
                            throw $e;
                        }

                        $result = null;
                    }

                    remove_filter( 'query', $watch, PHP_INT_MAX );

                    if ( '' === $lost && self::rolled_back() ) {
                        $lost = self::last_error();
                    }

                    if ( '' === $lost && ! $held->lost() && ! is_wp_error( $result ) ) {
                        if ( false !== $held->query( 'COMMIT' ) ) {
                            return $result;
                        }

                        $lost   = self::rolled_back() ? self::last_error() : '';
                        $result = new WP_Error( $code, self::last_error() );
                    }

                    if ( $held->lost() ) {
                        $held->query( 'ROLLBACK' );

                        return new WP_Error( $code, WordPlus_SDK_Held_Connection::WORDS, array( 'unsure' => $held->unsure() ) );
                    }

                    if ( '' === $lost && is_wp_error( $result ) && self::rolled_back( (string) $result->get_error_message() ) ) {
                        $lost = (string) $result->get_error_message();
                    }

                    $held->query( 'ROLLBACK' );

                    if ( '' === $lost ) {
                        return $result;
                    }

                    if ( $try >= $tries ) {
                        return is_wp_error( $result ) ? $result : new WP_Error( $code, $lost );
                    }

                    usleep( wp_rand( 5, 20 ) * 1000 * $try );
                }
            } finally {
                $lost = $held->lost();
                $held->let_go();

                if ( $lost ) {
                    self::$snapshot = null;
                } elseif ( $snapshot ) {
                    $wpdb->query( 'SET SESSION innodb_snapshot_isolation = ON' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                }

                self::$transactions--;
            }
        }

        public static function in_transaction()
        {
            return self::$transactions > 0;
        }

        public static function rolled_back( $error = null )
        {
            if ( null === $error ) {
                $error = self::last_error();
            }

            return (bool) preg_match( '/Deadlock found|Lock wait timeout|Record has changed since last read/i', (string) $error );
        }

        private static function last_error()
        {
            global $wpdb;

            return isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '';
        }

        private static function snapshot_isolation()
        {
            global $wpdb;

            if ( null === self::$snapshot ) {
                self::$snapshot = '';

                if ( method_exists( $wpdb, 'db_server_info' ) && false !== stripos( (string) $wpdb->db_server_info(), 'mariadb' ) && version_compare( (string) $wpdb->db_version(), '11.6', '>=' ) ) {
                    $quiet          = $wpdb->suppress_errors( true );
                    self::$snapshot = (string) $wpdb->get_var( 'SELECT @@SESSION.innodb_snapshot_isolation' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->suppress_errors( $quiet );
                }
            }

            return '1' === self::$snapshot;
        }

        public static function read( $query )
        {
            global $wpdb;

            if ( is_string( $query ) || ! is_callable( $query ) ) {
                return new WP_Error( 'wordplus_read_failed', 'The read was not given as a call.' );
            }

            $quiet  = $wpdb->suppress_errors( true );
            $result = $query();
            $wpdb->suppress_errors( $quiet );

            if ( false === $result ) {
                return new WP_Error( 'wordplus_read_failed', '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : 'The database did not answer.' );
            }

            return (array) $wpdb->last_result;
        }

        public static function stored_option( $name, $default = false )
        {
            global $wpdb;

            return self::stored_rows( fn () => $wpdb->query( $wpdb->prepare( "SELECT option_name AS name, option_value AS value FROM %i WHERE option_name IN ('siteurl', %s)", $wpdb->options, (string) $name ) ), $name, $default ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        public static function stored_site_option( $name, $default = false )
        {
            global $wpdb;

            if ( ! is_multisite() ) {
                return self::stored_option( $name, $default );
            }

            return self::stored_rows( fn () => $wpdb->query( $wpdb->prepare( "SELECT meta_key AS name, meta_value AS value FROM %i WHERE site_id = %d AND meta_key IN ('siteurl', %s)", $wpdb->sitemeta, get_current_network_id(), (string) $name ) ), $name, $default ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        private static function stored_rows( callable $query, $name, $default )
        {
            $rows = self::read( $query );

            if ( is_wp_error( $rows ) ) {
                return $rows;
            }

            $values = array();

            foreach ( $rows as $row ) {
                $values[ (string) $row->name ] = $row->value;
            }

            if ( ! isset( $values['siteurl'] ) ) {
                return new WP_Error( 'wordplus_read_failed', 'The options were read without the site’s own.' );
            }

            return array_key_exists( (string) $name, $values ) ? maybe_unserialize( $values[ (string) $name ] ) : $default;
        }

        public static function known_option( $name, $default = false )
        {
            $missing = new stdClass();
            $value   = get_option( $name, $missing );

            return $value !== $missing ? $value : self::stored_option( $name, $default );
        }

        public static function known_site_option( $name, $default = false )
        {
            $missing = new stdClass();
            $value   = get_site_option( $name, $missing );

            return $value !== $missing ? $value : self::stored_site_option( $name, $default );
        }

        public static function add_option_once( $name, $value )
        {
            global $wpdb;

            $added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, (string) $name, maybe_serialize( $value ) ) );

            if ( false === $added ) {
                return new WP_Error( 'wordplus_write_failed', '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : 'The database did not answer.' );
            }

            $notoptions = wp_cache_get( 'notoptions', 'options' );

            if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
                unset( $notoptions[ $name ] );
                wp_cache_set( 'notoptions', $notoptions, 'options' );
            }

            wp_cache_delete( $name, 'options' );

            return 1 === (int) $added;
        }

        public static function unread_error( $loading = false )
        {
            return new WP_Error( 'wordplus_unread', $loading
                ? __( 'The settings couldn’t be read just now. Try again in a moment.', 'wordplus-sdk' )
                : __( 'The settings couldn’t be read just now, so nothing was changed. Try again in a moment.', 'wordplus-sdk' ), array( 'status' => 503 ) );
        }

        const SITE_OPTION = 'wordplus_site';

        private $site_cache = array();

        public static function address( $url )
        {
            $parts = wp_parse_url( trim( (string) $url ) );

            if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
                return '';
            }

            $host = (string) preg_replace( '/^www\./', '', strtolower( rtrim( (string) $parts['host'], '.' ) ) );

            if ( ! empty( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ) {
                $host .= ':' . (int) $parts['port'];
            }

            $path = trim( isset( $parts['path'] ) ? (string) $parts['path'] : '', '/' );

            return '' !== $path ? $host . '/' . $path : $host;
        }

        public static function here()
        {
            $home    = self::loaded_option( 'home' );
            $siteurl = self::loaded_option( 'siteurl' );

            return array(
                'home'    => self::address( '' !== $home ? $home : home_url() ),
                'siteurl' => self::address( $siteurl ),
            );
        }

        private static function loaded_option( $name )
        {
            if ( 'home' === $name && defined( 'WP_HOME' ) && '' !== (string) WP_HOME ) {
                return (string) WP_HOME;
            }

            if ( 'siteurl' === $name && defined( 'WP_SITEURL' ) && '' !== (string) WP_SITEURL ) {
                return (string) WP_SITEURL;
            }

            if ( function_exists( 'wp_load_alloptions' ) ) {
                $all = wp_load_alloptions();

                return isset( $all[ $name ] ) && is_scalar( $all[ $name ] ) ? (string) $all[ $name ] : '';
            }

            return (string) get_option( $name );
        }

        public static function site_signal()
        {
            if ( defined( 'WORDPLUS_STAGING' ) ) {
                return WORDPLUS_STAGING ? 'constant' : '';
            }

            if ( function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'staging', 'development', 'local' ), true ) ) {
                return 'environment';
            }

            $pantheon = getenv( 'PANTHEON_ENVIRONMENT' );

            if ( ( is_string( $pantheon ) && '' !== $pantheon && 'live' !== $pantheon ) || 'true' === getenv( 'IS_DDEV_PROJECT' ) || ! empty( $_SERVER['IS_WPE_SNAPSHOT'] ) || ( function_exists( 'is_wpe_snapshot' ) && is_wpe_snapshot() ) ) {
                return 'host';
            }

            $host = (string) preg_replace( '#[:/].*$#', '', self::here()['home'] );

            if ( 'localhost' === $host || preg_match( '/\.(test|local|localhost|example|invalid)$|\.(ddev|lndo)\.site$|\.instawp\.xyz$/', $host ) ) {
                return 'host';
            }

            return '';
        }

        public static function site_state( $sure = false )
        {
            $sdk  = self::instance();
            $blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

            if ( ! $sure && isset( $sdk->site_cache[ $blog ] ) ) {
                return $sdk->site_cache[ $blog ];
            }

            $raw  = $sure ? self::stored_option( self::SITE_OPTION, null ) : self::autoloaded_identity();
            $here = self::here();

            $state = self::state_of( null === $raw || is_array( $raw ) ? $raw : new WP_Error( 'wordplus_read_failed', 'The site’s identity could not be read.' ), $here, self::site_signal(), self::temporary_address( $here['home'] ) );

            if ( 'unreadable' !== $state['why'] ) {
                $sdk->site_cache[ $blog ] = $state;
            }

            return $state;
        }

        public static function known_site_state()
        {
            $state = self::site_state();

            if ( ! in_array( $state['why'], array( 'unmade', 'unreadable' ), true ) ) {
                return $state;
            }

            $state = self::site_state( true );

            return 'unreadable' === $state['why'] ? self::unread_error( true ) : $state;
        }

        private static function autoloaded_identity()
        {
            if ( function_exists( 'wp_load_alloptions' ) ) {
                $all = wp_load_alloptions();

                return isset( $all[ self::SITE_OPTION ] ) ? maybe_unserialize( $all[ self::SITE_OPTION ] ) : null;
            }

            return get_option( self::SITE_OPTION, null );
        }

        public static function temporary_address( $address )
        {
            $host = (string) preg_replace( '#[:/].*$#', '', (string) $address );

            return (bool) preg_match( '/\.(wpengine\.com|wpenginepowered\.com|kinsta\.cloud|cloudwaysapps\.com|pantheonsite\.io|wpcomstaging\.com|flywheelsites\.com|flywheelstaging\.com|sg-host\.com|myftpupload\.com|hostingersite\.com)$/', $host );
        }

        public static function state_of( $identity, array $here, $signal, $temporary = false )
        {
            $state = array(
                'state'       => 'live',
                'why'         => '',
                'here'        => $here['home'],
                'of'          => '',
                'answer'      => '',
                'id'          => '',
                'seal'        => $here['home'],
                'moved'       => false,
                'origin'      => '',
                'made'        => is_array( $identity ),
                'provisional' => false,
            );

            if ( is_wp_error( $identity ) || ( null !== $identity && ( ! is_array( $identity ) || empty( $identity['id'] ) ) ) ) {
                return array_merge( $state, array( 'state' => 'copy', 'why' => 'unreadable', 'origin' => $here['home'] ) );
            }

            if ( null === $identity ) {
                return '' === $signal ? array_merge( $state, array( 'why' => 'unmade' ) ) : array_merge( $state, array( 'state' => 'copy', 'why' => $signal, 'answer' => 'staging', 'origin' => $here['home'] ) );
            }

            $own = self::own_addresses( $identity );

            $state['id']          = (string) $identity['id'];
            $state['of']          = isset( $identity['home'] ) ? (string) $identity['home'] : '';
            $state['moved']       = ! empty( $identity['moved_at'] );
            $state['provisional'] = ! empty( $identity['provisional'] );

            $at_own = '' !== $here['home'] && isset( $own[ $here['home'] ] ) && ( '' === $here['siteurl'] || isset( $own[ $here['siteurl'] ] ) ) && empty( $identity['staged'][ $here['home'] ] );
            $sealed = isset( $identity['seal'] ) ? (string) $identity['seal'] : $state['of'];

            if ( '' === $signal && $at_own ) {
                $state['seal'] = $sealed;

                return $state;
            }

            if ( $state['provisional'] ) {
                if ( '' !== $signal && $at_own ) {
                    return array_merge( $state, array( 'state' => 'copy', 'why' => $signal, 'answer' => 'staging', 'seal' => $sealed ) );
                }

                if ( '' === $signal && ! $temporary ) {
                    return array_merge( $state, array( 'why' => 'unmade' ) );
                }
            }

            $answer = isset( $identity['copies'][ $here['home'] ]['answer'] ) ? (string) $identity['copies'][ $here['home'] ]['answer'] : '';

            if ( isset( $identity['moving'][ $here['home'] ]['answer'] ) ) {
                $answer = (string) $identity['moving'][ $here['home'] ]['answer'];
            }

            return array_merge( $state, array(
                'state'  => 'copy',
                'why'    => '' !== $signal ? $signal : 'address',
                'answer' => '' !== $signal ? 'staging' : $answer,
                'origin' => $here['home'],
            ) );
        }

        public static function own_addresses( array $identity )
        {
            $own = isset( $identity['addresses'] ) && is_array( $identity['addresses'] ) ? $identity['addresses'] : array();

            if ( defined( 'WORDPLUS_SITE_ADDRESSES' ) ) {
                foreach ( preg_split( '/[\s,]+/', (string) WORDPLUS_SITE_ADDRESSES ) as $listed ) {
                    $address = self::address( false === strpos( $listed, '://' ) ? 'https://' . $listed : $listed );

                    if ( '' !== $address && ! isset( $own[ $address ] ) ) {
                        $own[ $address ] = array( 'how' => 'constant' );
                    }
                }
            }

            return $own;
        }

        public static function is_copy()
        {
            return 'copy' === self::site_state()['state'];
        }

        public static function forget_site_state()
        {
            self::instance()->site_cache = array();
        }

        public static function own_mark( $mark )
        {
            $state = self::site_state();

            return (string) $mark === $state['seal'] || ( '' === (string) $mark && '' === $state['origin'] && 'unreadable' !== $state['why'] && ! $state['moved'] );
        }

        public static function gate( array $ask )
        {
            if ( ( isset( $ask['does'], $ask['credentials'] ) && 'read' === $ask['does'] && 'none' === $ask['credentials'] ) || ( isset( $ask['part'] ) && 'licence' === $ask['part'] ) ) {
                return true;
            }

            $state = self::site_state();

            if ( 'live' === $state['state'] && 'unmade' !== $state['why'] ) {
                return true;
            }

            return self::instance()->site()->gate( $ask );
        }

        public static function download( $url, $timeout, array $ask )
        {
            $allowed = self::gate( $ask );

            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }

            if ( ! function_exists( 'download_url' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            return download_url( $url, $timeout );
        }

        public static function remote( $method, $url, array $args, array $ask )
        {
            $allowed = self::gate( $ask );

            if ( is_wp_error( $allowed ) ) {
                return $allowed;
            }

            $safe = ! empty( $ask['safe'] );

            switch ( strtoupper( (string) $method ) ) {
                case 'GET':
                    return $safe ? wp_safe_remote_get( $url, $args ) : wp_remote_get( $url, $args );
                case 'POST':
                    return $safe ? wp_safe_remote_post( $url, $args ) : wp_remote_post( $url, $args );
                case 'HEAD':
                    return $safe ? wp_safe_remote_head( $url, $args ) : wp_remote_head( $url, $args );
                default:
                    return $safe ? wp_safe_remote_request( $url, $args ) : wp_remote_request( $url, $args );
            }
        }

        public static function credentials( $opened )
        {
            return self::is_copy() && '' !== (string) $opened ? 'own' : 'live';
        }

        public static function refused_on_copy( $part )
        {
            self::instance()->site();

            return WordPlus_SDK_Site::refusal( (string) $part );
        }

        public static function may_contact( $user_id, $why = '' )
        {
            $state = self::site_state();

            if ( 'live' === $state['state'] && 'unmade' !== $state['why'] ) {
                return true;
            }

            return self::instance()->site()->may_contact( (int) $user_id, (string) $why );
        }

        public static function own_constants()
        {
            return '' === (string) self::site_state()['origin'] || ( defined( 'WORDPLUS_OWN_KEYS' ) && WORDPLUS_OWN_KEYS );
        }

        private $asked = 0;

        public static function for_who_asked( $send )
        {
            $sdk = self::instance();
            $sdk->asked++;

            try {
                return call_user_func( $send );
            } finally {
                $sdk->asked--;
            }
        }

        public static function asked()
        {
            return self::instance()->asked > 0;
        }

        private $typed = 0;

        public static function typed( $read )
        {
            $sdk = self::instance();
            $sdk->typed++;

            try {
                return call_user_func( $read );
            } finally {
                $sdk->typed--;
            }
        }

        public static function typing()
        {
            return self::instance()->typed > 0;
        }

        private $site = null;

        public function site()
        {
            if ( null === $this->site ) {
                require_once __DIR__ . '/class-site.php';
                $this->site = new WordPlus_SDK_Site( $this );
            }

            return $this->site;
        }

        public static function service_log( $option )
        {
            require_once __DIR__ . '/class-service-log.php';

            return new WordPlus_SDK_Service_Log( $option );
        }

        private static $service_alerts = null;

        public static function service_alerts()
        {
            if ( null === self::$service_alerts ) {
                require_once __DIR__ . '/class-service-alerts.php';
                self::$service_alerts = new WordPlus_SDK_Service_Alerts();
            }

            return self::$service_alerts;
        }

        public function service_alerts_notice()
        {
            if ( current_user_can( 'manage_options' ) ) {
                self::service_alerts()->notice();
            }
        }

        public function service_alert_hide()
        {
            self::service_alerts()->hide_request();
        }

        public static function sealing()
        {
            require_once __DIR__ . '/class-seal.php';

            return true;
        }

        public static function site_address_changed( $old, $new )
        {
            self::instance()->site()->carry( (string) $old, (string) $new );
        }

        public static function make_site_identity()
        {
            $state = self::site_state();

            if ( ! $state['made'] || 'unmade' === $state['why'] ) {
                self::instance()->site()->ensure();
            }

            if ( ! self::is_copy() && ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
                self::instance()->site()->reseal_once();
            }
        }

        public function locate( $relative )
        {
            $found   = null;
            $version = '0';
            $best    = array();
            $copies  = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();

            $copies[ $this->path ] = $this->version;

            foreach ( $copies as $path => $copy_version ) {
                $than = version_compare( (string) $copy_version, $version );
                $rank = self::rank_of( $path );

                if ( $than > 0 || ( 0 === $than && ( null === $found || $rank > $best ) ) ) {
                    if ( is_readable( $path . '/' . $relative ) ) {
                        $found   = $path . '/' . $relative;
                        $version = (string) $copy_version;
                        $best    = $rank;
                    }
                }
            }

            return $found;
        }

        private static function rank_of( $path )
        {
            $knows = isset( $GLOBALS['wordplus_sdk_knows'][ $path ] ) && is_array( $GLOBALS['wordplus_sdk_knows'][ $path ] ) ? $GLOBALS['wordplus_sdk_knows'][ $path ] : array();
            $stamp = isset( $GLOBALS['wordplus_sdk_stamps'][ $path ] ) && is_numeric( $GLOBALS['wordplus_sdk_stamps'][ $path ] ) ? (int) $GLOBALS['wordplus_sdk_stamps'][ $path ] : 0;

            return array( count( $knows ), $stamp );
        }

        public function load_text_domain()
        {
            static $none = array();

            $locale = determine_locale();

            if ( ! is_textdomain_loaded( 'wordplus-sdk' ) && ! isset( $none[ $locale ] ) ) {
                $file = $this->data_path( 'languages/wordplus-sdk-' . $locale . '.mo' );

                if ( '' === $file ) {
                    $none[ $locale ] = true;
                } else {
                    load_textdomain( 'wordplus-sdk', $file );
                }
            }
        }

        public function data_path( $relative )
        {
            $found = $this->data_find( $relative );

            return null === $found ? '' : $found['path'];
        }

        public function data_url( $relative )
        {
            $found = $this->data_find( $relative );

            return null === $found ? '' : $found['url'];
        }

        private function data_find( $relative )
        {
            $relative = trim( (string) $relative, '/' );
            $copy     = $this->copy_for( $relative );
            $data     = $this->on_request( $copy );

            if ( null !== $data->item_of( $relative ) ) {
                return $data->find( $relative );
            }

            return file_exists( $copy . '/' . $relative ) ? array( 'path' => $copy . '/' . $relative, 'url' => plugins_url( $relative, $copy . '/start.php' ) ) : null;
        }

        public function on_request( $folder = null, $name = 'sdk' )
        {
            $folder = untrailingslashit( null === $folder ? $this->path : (string) $folder );

            if ( ! isset( $this->on_request[ $folder ] ) ) {
                require_once __DIR__ . '/class-on-request.php';
                $this->on_request[ $folder ] = new WordPlus_SDK_On_Request( $name, $folder, 'sdk' === $name ? array( $this, 'locate' ) : null );
            }

            return $this->on_request[ $folder ];
        }

        public function plugin_on_request( $slug, $folder )
        {
            $slug = sanitize_key( (string) $slug );

            $this->plugin_data[ $slug ] = untrailingslashit( (string) $folder );

            return $this->on_request( $folder, $slug );
        }

        public function on_request_routes()
        {
            register_rest_route( 'wordplus/v1', '/on-request/(?P<name>[a-z0-9_-]+)', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_on_request' ),
                'permission_callback' => array( $this, 'can_fetch_data' ),
            ) );

            register_rest_route( 'wordplus/v1', '/on-request/(?P<name>[a-z0-9_-]+)', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_on_request' ),
                'permission_callback' => array( $this, 'can_fetch_data' ),
                'args'                => array(
                    'item' => array(
                        'type'     => 'string',
                        'required' => true,
                        'pattern'  => '^[A-Za-z0-9][A-Za-z0-9_-]*$',
                    ),
                ),
            ) );
        }

        public function can_fetch_data()
        {
            return current_user_can( 'manage_options' );
        }

        public function rest_on_request( WP_REST_Request $request )
        {
            $name = (string) $request->get_param( 'name' );

            if ( 'sdk' !== $name && ! isset( $this->plugin_data[ $name ] ) ) {
                return new WP_Error( 'rest_not_found', __( 'There is nothing to download by that name.', 'wordplus-sdk' ), array( 'status' => 404 ) );
            }

            $data = 'sdk' === $name ? $this->on_request() : $this->on_request( $this->plugin_data[ $name ], $name );

            return 'POST' === $request->get_method() ? $data->rest_fetch( $request ) : $data->rest_status();
        }

        public function on_request_fetched( $name, $item, $paths )
        {
            if ( 'sdk' !== $name ) {
                return;
            }

            foreach ( (array) $paths as $path ) {
                if ( preg_match( '#^languages/wordplus-sdk-([A-Za-z0-9_@-]+)\.mo$#', (string) $path, $locale ) ) {
                    $this->i18n()->forget( $locale[1] );
                }
            }
        }

        public function tracking()
        {
            if ( null === $this->tracking ) {
                require_once __DIR__ . '/class-tracking.php';
                $this->tracking = new WordPlus_SDK_Tracking( $this );
            }

            return $this->tracking;
        }

        public function i18n()
        {
            if ( null === $this->i18n ) {
                require_once __DIR__ . '/class-i18n.php';
                $this->i18n = new WordPlus_SDK_I18n( $this );
            }

            return $this->i18n;
        }

        private $script_words = array();

        public function script_words( $domain, $args = null )
        {
            $domain = (string) $domain;

            if ( ! isset( $this->script_words[ $domain ] ) ) {
                if ( ! is_array( $args ) || '' === $domain ) {
                    return null;
                }

                require_once __DIR__ . '/class-script-words.php';
                $this->script_words[ $domain ] = new WordPlus_SDK_Script_Words( array( 'domain' => $domain ) + $args );
                $this->script_words[ $domain ]->hook();
            } elseif ( is_array( $args ) && isset( $args['scripts'] ) ) {
                $this->script_words[ $domain ]->add_scripts( (array) $args['scripts'] );
            }

            return $this->script_words[ $domain ];
        }

        public function run_tracking_sync()
        {
            $this->tracking()->run_sync();
        }

        public function tracking_uninstalling( $basename )
        {
            $this->tracking()->uninstalling( (string) $basename );
        }

        public function load_admin()
        {
            $this->admin_loaded = true;

            require_once __DIR__ . '/class-ui.php';
            WordPlus_SDK_UI::register_hooks();

            foreach ( $this->products as $product ) {
                $product->admin();
                if ( $product->upgrade() ) {
                    $product->upgrade()->admin_hooks();
                }
                if ( $product->support() ) {
                    $product->support()->admin_hooks();
                }
            }

            if ( ! empty( $this->products ) ) {
                $this->tracking()->admin_hooks();
                $this->site()->admin_hooks();
            }
        }

        public function rest_api_init()
        {
            $this->load_text_domain();

            if ( ! empty( $this->products ) ) {
                $this->site()->routes();
            }

            foreach ( $this->products as $product ) {
                if ( $product->admin() ) {
                    $product->admin()->routes();
                }
                if ( $product->upgrade() ) {
                    $product->upgrade()->routes();
                }
                if ( $product->support() ) {
                    $product->support()->routes();
                }
                $this->tracking()->routes( $product );

                if ( $product->install() ) {
                    $product->install()->routes();
                }
            }

            if ( ! empty( $this->products ) ) {
                self::service_alerts()->routes();
                $this->on_request_routes();

                if ( $this->push() ) {
                    $this->push()->routes();
                }

                if ( $this->pwa() ) {
                    $this->pwa()->routes();
                }

                if ( $this->app_serves() ) {
                    $this->app()->routes();
                }

                if ( $this->phones() && $this->phones()->offered() ) {
                    $this->phones()->routes();
                }

                if ( $this->pickers() ) {
                    $this->pickers()->routes();
                }

                if ( $this->storage() ) {
                    $this->storage()->admin()->routes();

                    if ( method_exists( $this->storage(), 'cloud' ) ) {
                        $this->storage()->cloud()->routes();
                    }
                }

                if ( $this->video_effects() ) {
                    $this->video_effects()->routes();
                }

                if ( $this->antispam() ) {
                    $this->antispam()->routes();
                }

                if ( $this->verification() && method_exists( $this->verification(), 'routes' ) ) {
                    $this->verification()->routes();
                }

                if ( $this->sms() ) {
                    $this->sms()->routes();
                }

                if ( $this->sign_in() ) {
                    $this->sign_in()->routes();
                }

                if ( $this->joins() ) {
                    $this->joins()->routes();
                }

                if ( $this->recording() ) {
                    $this->recording()->routes();
                }

                if ( $this->media() ) {
                    $this->media()->routes();
                }

                if ( $this->payments() ) {
                    $this->payments()->routes();
                }

                if ( $this->places() ) {
                    $this->places()->routes();
                }

                if ( $this->has_part( 'scheduling' ) && $this->has_part( 'calendar' ) && is_readable( $this->path( 'src/class-scheduling-feeds.php' ) ) ) {
                    require_once $this->path( 'src/class-scheduling-feeds.php' );
                    WordPlus_SDK_Scheduling_Feeds::routes();

                    if ( $this->has_part( 'scheduling-calendars' ) && ( $this->part_copy( 'scheduling-calendars' ) === $this->part_copy( 'scheduling' ) || $this->scheduling_calendars() ) ) {
                        require_once $this->path( 'src/class-scheduling-calendars.php' );
                        WordPlus_SDK_Scheduling_Calendars::routes();
                    }
                }

                if ( $this->browsing() ) {
                    $this->browsing()->routes();
                }

                if ( $this->app_stores() ) {
                    $this->app_stores()->routes();
                }

                if ( $this->captcha() ) {
                    $this->captcha()->routes();
                }

                if ( $this->geo() ) {
                    $this->geo()->routes();
                    $this->addresses()->routes();
                }

                if ( $this->profiles() ) {
                    $this->profiles()->routes();
                }

                if ( $this->visitor_move() ) {
                    $this->visitor_move()->routes();
                }

                if ( $this->encryption() ) {
                    $this->encryption()->admin()->routes();
                }

                if ( $this->mcp_server() ) {
                    $this->mcp_server()->routes();
                }

                if ( $this->has_part( 'ai' ) ) {
                    require_once $this->path( 'src/class-ai.php' );
                    WordPlus_SDK_AI_Loader::routes( $this );
                }

                if ( $this->pages_make_visitors() ) {
                    $this->visitors()->routes();
                }

                $this->users()->routes();

                $this->cors()->hook();
            }
        }

        public function cors()
        {
            if ( null === $this->cors ) {
                require_once __DIR__ . '/class-cors.php';
                $this->cors = new WordPlus_SDK_Cors( $this );
            }

            return $this->cors;
        }

        public function websites()
        {
            if ( null === $this->websites && $this->has_part( 'websites' ) ) {
                require_once $this->path( 'src/class-websites.php' );
                $this->websites = new WordPlus_SDK_Websites( $this );
            }

            return $this->websites;
        }

        public function run_websites_sync()
        {
            if ( $this->websites() ) {
                $this->websites()->run();
            }
        }

        public function websites_activated()
        {
            if ( $this->websites() ) {
                $this->websites()->activated();
            }
        }

        public function users()
        {
            if ( null === $this->users ) {
                require_once __DIR__ . '/class-users.php';
                $this->users = new WordPlus_SDK_Users();
            }

            return $this->users;
        }

        private $get_started = array();

        public function get_started( array $args )
        {
            $option = isset( $args['option'] ) ? (string) $args['option'] : '';

            if ( ! isset( $this->get_started[ $option ] ) ) {
                require_once __DIR__ . '/class-get-started.php';
                $this->get_started[ $option ] = new WordPlus_SDK_Get_Started( $args );
            }

            return $this->get_started[ $option ];
        }

        public function pages_make_visitors()
        {
            foreach ( $this->products as $product ) {
                if ( $product->get( 'visitors' ) ) {
                    return true;
                }
            }

            return false;
        }

        public function visitors()
        {
            if ( null === $this->visitors ) {
                require_once __DIR__ . '/class-visitors.php';
                $this->visitors = new WordPlus_SDK_Visitors( $this );
            }

            return $this->visitors;
        }

        public function visitor_emails()
        {
            if ( null === $this->visitor_emails ) {
                $this->own_store( 'src/class-visitor-emails.php' );
                $this->visitor_emails = new WordPlus_SDK_Visitor_Emails( $this );
            }

            return $this->visitor_emails;
        }

        public function visitor_exporters( $exporters )
        {
            require_once __DIR__ . '/class-visitors-privacy.php';

            return WordPlus_SDK_Visitors_Privacy::exporters( $exporters );
        }

        public function visitor_erasers( $erasers )
        {
            require_once __DIR__ . '/class-visitors-privacy.php';

            return WordPlus_SDK_Visitors_Privacy::erasers( $erasers );
        }

        public function web_reader()
        {
            if ( null === $this->web_reader ) {
                require_once __DIR__ . '/class-web-reader.php';
                $this->web_reader = new WordPlus_SDK_Web_Reader();
            }

            return $this->web_reader;
        }

        public function site_icons()
        {
            if ( null === $this->site_icons ) {
                require_once __DIR__ . '/class-site-icons.php';
                $this->site_icons = new WordPlus_SDK_Site_Icons( $this->web_reader() );
            }

            return $this->site_icons;
        }

        public function run_site_icon_fetch( $plugin = '', $key = '', $address = '' )
        {
            $this->site_icons()->run( (string) $plugin, (string) $key, (string) $address );
        }

        public function web_search()
        {
            if ( null === $this->web_search ) {
                require_once __DIR__ . '/class-web-search.php';
                $this->web_search = new WordPlus_SDK_Web_Search( $this->web_reader() );
            }

            return $this->web_search;
        }

        public function email()
        {
            if ( null === $this->email ) {
                require_once __DIR__ . '/class-email.php';
                $this->email = new WordPlus_SDK_Email();
            }

            return $this->email;
        }

        public function secrets()
        {
            if ( null === $this->secrets ) {
                require_once __DIR__ . '/class-secrets.php';
                $this->secrets = new WordPlus_SDK_Secrets();
            }

            return $this->secrets;
        }

        public function bookings()
        {
            if ( null === $this->bookings && $this->has_part( 'bookings' ) ) {
                require_once $this->path( 'src/class-bookings.php' );
                $this->bookings = new WordPlus_SDK_Bookings( $this );
            }

            return $this->bookings;
        }

        public function mcp_server()
        {
            if ( null === $this->mcp_server && $this->has_part( 'mcp-server' ) ) {
                require_once $this->path( 'src/class-mcp-server.php' );
                $this->mcp_server = new WordPlus_SDK_MCP_Server( $this );
            }

            return $this->mcp_server;
        }

        public function mcp_server_discovery( $wp = null )
        {
            $uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            if ( false === strpos( $uri, '/.well-known/o' ) || ! $this->mcp_server() ) {
                return;
            }

            $query = array();
            parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $query );
            $doc = $this->mcp_server()->discovery( (string) wp_parse_url( $uri, PHP_URL_PATH ), $query );
            if ( null === $doc ) {
                return;
            }

            if ( ! headers_sent() ) {
                status_header( (int) $doc['status'] );
                header( 'Content-Type: application/json; charset=utf-8' );
                header( 'Access-Control-Allow-Origin: *' );
                header( 'Cache-Control: public, max-age=3600' );
            }
            echo wp_json_encode( $doc['body'], JSON_UNESCAPED_SLASHES );
            exit;
        }

        public function mcp_server_menu()
        {
            global $plugin_page;

            if ( 'wordplus-mcp-authorize' === (string) $plugin_page && $this->mcp_server() ) {
                $this->mcp_server()->consent()->menu();
            }
        }

        public function mcp_server_drop_tables( $tables, $site_id = 0 )
        {
            global $wpdb;

            $prefix = $wpdb->get_blog_prefix( (int) $site_id ) . 'wordplus_mcp_';
            $ours   = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

            return array_values( array_unique( array_merge( (array) $tables, array_map( 'strval', (array) $ours ) ) ) );
        }

        public function mcp_server_prune()
        {
            if ( $this->mcp_server() ) {
                $this->mcp_server()->prune();
            }
        }

        public function mcp_server_deleted_user( $user_id )
        {
            if ( (int) get_option( 'wordplus_mcp_server_db', 0 ) > 0 && $this->mcp_server() ) {
                $this->mcp_server()->deleted_user( (int) $user_id );
            }
        }

        public function mcp_server_basic( $api )
        {
            $uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $query );
            $route = isset( $query['rest_route'] ) && is_string( $query['rest_route'] ) ? sanitize_text_field( $query['rest_route'] ) : '';

            if ( preg_match( '#/wordplus/v1/oauth/(token|revoke)/?$#', (string) wp_parse_url( $uri, PHP_URL_PATH ) ) || preg_match( '#^/wordplus/v1/oauth/(token|revoke)/?$#', $route ) ) {
                return false;
            }

            return $api;
        }

        public function captcha()
        {
            if ( null === $this->captcha && $this->has_part( 'captcha' ) ) {
                require_once $this->path( 'src/class-captcha.php' );
                $this->captcha = new WordPlus_SDK_Captcha( $this );
            }

            return $this->captcha;
        }

        public function geo()
        {
            if ( null === $this->geo && $this->has_part( 'geo' ) ) {
                require_once $this->path( 'src/class-geo.php' );
                $this->geo = new WordPlus_SDK_Geo( $this );
            }

            return $this->geo;
        }

        private $hours = null;

        public function hours()
        {
            if ( null === $this->hours && $this->has_part( 'scheduling' ) ) {
                require_once $this->path( 'src/class-scheduling-rules.php' );
                require_once $this->path( 'src/class-scheduling-hours.php' );
                $this->hours = new WordPlus_SDK_Scheduling_Hours();
            }

            return $this->hours;
        }

        private $browsing = null;

        public function browsing()
        {
            if ( null === $this->browsing && $this->has_part( 'browsing' ) ) {
                require_once $this->path( 'src/class-browsing.php' );
                $this->browsing = new WordPlus_SDK_Browsing( $this );
            }

            return $this->browsing;
        }

        public function addresses()
        {
            if ( null === $this->addresses && $this->has_part( 'geo' ) ) {
                require_once $this->path( 'src/class-geo.php' );
                $this->own_store( 'src/class-addresses.php' );
                $this->addresses = new WordPlus_SDK_Addresses( $this );
            }

            return $this->addresses;
        }

        public function profiles()
        {
            if ( null === $this->profiles && $this->has_part( 'profiles' ) ) {
                require_once $this->path( 'src/class-profiles.php' );
                $this->profiles = new WordPlus_SDK_Profiles( $this );
            }

            return $this->profiles;
        }

        public function spam()
        {
            if ( null === $this->spam && $this->has_part( 'spam' ) ) {
                require_once $this->path( 'src/class-spam.php' );
                $this->spam = new WordPlus_SDK_Spam( $this );
            }

            return $this->spam;
        }

        public function forms()
        {
            if ( null === $this->forms && $this->has_part( 'forms' ) ) {
                require_once $this->path( 'src/class-forms.php' );
                $this->forms = new WordPlus_SDK_Forms( $this );
            }

            return $this->forms;
        }

        private function forms_registered()
        {
            return has_filter( 'wordplus_forms_owners' ) && $this->forms();
        }

        public function forms_routes()
        {
            if ( $this->forms_registered() ) {
                $this->forms()->routes();
            }
        }

        public function forms_privacy()
        {
            if ( $this->forms_registered() ) {
                $this->forms()->privacy();

                if ( method_exists( $this->forms(), 'words_screen' ) ) {
                    $this->forms()->words_screen();
                }
            }
        }

        public function run_forms_prune()
        {
            if ( $this->forms() ) {
                $this->forms()->prune();
            }
        }

        public function run_spam_prune()
        {
            if ( $this->spam() ) {
                $this->spam()->prune();
            }
        }

        public function mail()
        {
            if ( null === $this->mail && $this->has_part( 'mail' ) ) {
                require_once $this->path( 'src/class-mail.php' );
                $this->mail = new WordPlus_SDK_Mail( $this );
            }

            return $this->mail;
        }

        private function mail_registered()
        {
            return has_filter( 'wordplus_mail_accounts' ) && $this->mail();
        }

        public function mail_routes()
        {
            if ( $this->mail_registered() ) {
                $this->mail()->routes();
            }
        }

        public function run_mail_check( $plugin = '' )
        {
            if ( $this->mail() ) {
                $this->mail()->run_check( $plugin );
            }
        }

        public function run_mail_queue( $plugin = '' )
        {
            $mail = $this->mail();
            if ( $mail && method_exists( $mail, 'run_queue' ) ) {
                $mail->run_queue( $plugin );
            }
        }

        public function mail_schedules( $schedules )
        {
            if ( ! has_filter( 'wordplus_mail_accounts' ) ) {
                return $schedules;
            }

            $schedules = (array) $schedules;
            if ( ! isset( $schedules['wordplus_mail_minute'] ) ) {
                $schedules['wordplus_mail_minute'] = array(
                    'interval' => 60,
                    'display'  => 'Once a minute',
                );
            }

            return $schedules;
        }

        public function mail_schedule()
        {
            if ( $this->mail_registered() ) {
                $this->mail()->schedule_all();
            }
        }

        public function run_mail_spawn()
        {
            if ( $this->mail_registered() ) {
                $this->mail()->run_spawned();
            }
            exit;
        }

        public function visitor_move()
        {
            if ( null === $this->visitor_move && ( $this->has_part( 'profiles' ) || $this->has_part( 'joins' ) ) ) {
                $file = $this->path( 'src/profiles/class-visitor-move.php' );

                if ( ! is_readable( $file ) ) {
                    return null;
                }

                require_once $file;
                $this->visitor_move = new WordPlus_SDK_Visitor_Move( $this );
            }

            return $this->visitor_move;
        }

        public function profile_avatar_data( $args, $id_or_email = null )
        {
            $loaded = function_exists( 'wp_load_alloptions' ) ? wp_load_alloptions() : array();

            if ( empty( $loaded['wordplus_profiles_photos'] ) || empty( $this->products ) || ! $this->profiles() ) {
                return $args;
            }

            return $this->profiles()->avatar_data( $args, $id_or_email );
        }

        public function profile_deleted_user( $user_id )
        {
            if ( ! is_multisite() && $this->profiles() ) {
                $this->profiles()->forget( (int) $user_id );
            }
        }

        public function profile_deleted_network_user( $user_id )
        {
            if ( $this->profiles() ) {
                $this->profiles()->forget( (int) $user_id );
            }
        }

        public function profile_picture_description( $description, $user = null )
        {
            return $this->profiles() ? $this->profiles()->picture_description( $description, $user ) : $description;
        }

        public function profile_admin_remove_photo()
        {
            if ( $this->profiles() ) {
                $this->profiles()->admin_remove_photo();
            }
        }

        public function run_geo_daily()
        {
            if ( $this->geo() ) {
                $this->geo()->daily();
            }
        }

        public function addresses_rest( $response = null )
        {
            if ( empty( $this->products ) || get_current_user_id() <= 0 || ! $this->addresses() ) {
                return $response;
            }

            return $this->addresses()->rest_request( $response );
        }

        public function addresses_login( $login, $user = null )
        {
            if ( ! empty( $this->products ) && $this->addresses() ) {
                $this->addresses()->signed_in( $login, $user );
            }
        }

        public function addresses_deleted_user( $user_id )
        {
            if ( $this->addresses() ) {
                $this->addresses()->forget( (int) $user_id );
            }
        }

        public function addresses_visitor_seen( $visitor_id )
        {
            if ( ! empty( $this->products ) && $this->addresses() ) {
                $this->addresses()->seen( (int) $visitor_id );
            }
        }

        public function addresses_users_columns( $columns )
        {
            return $this->addresses() ? $this->addresses()->users_columns( $columns ) : $columns;
        }

        public function addresses_users_column( $output, $column, $user_id )
        {
            return $this->addresses() ? $this->addresses()->users_column( $output, $column, $user_id ) : $output;
        }

        public function addresses_profile_box( $user )
        {
            if ( $this->addresses() ) {
                $this->addresses()->profile_box( $user );
            }
        }

        public function addresses_profile_summary( $user )
        {
            if ( $this->addresses() ) {
                $this->addresses()->profile_summary( $user );
            }
        }

        public function page_options( array $parts )
        {
            $options = array();

            foreach ( $parts as $part ) {
                if ( isset( self::PAGE_OPTIONS[ $part ] ) ) {
                    $options = array_merge( $options, self::PAGE_OPTIONS[ $part ] );
                }
            }

            return array_values( array_unique( $options ) );
        }

        public function pickers()
        {
            if ( null === $this->pickers && $this->has_part( 'pickers' ) ) {
                require_once $this->path( 'src/class-pickers.php' );
                $this->pickers = new WordPlus_SDK_Pickers( $this );
            }

            return $this->pickers;
        }

        public function storage()
        {
            if ( null === $this->storage && $this->has_part( 'storage' ) ) {
                require_once $this->path( 'src/class-storage.php' );
                $this->storage = new WordPlus_SDK_Storage( $this );
            }

            return $this->storage;
        }

        public function antispam()
        {
            if ( null === $this->antispam && $this->has_part( 'antispam' ) ) {
                require_once $this->path( 'src/class-antispam.php' );
                $this->antispam = new WordPlus_SDK_Antispam( $this );
            }

            return $this->antispam;
        }

        public function verification()
        {
            if ( null === $this->verification && $this->has_part( 'verification' ) ) {
                require_once $this->path( 'src/class-verification.php' );
                $this->verification = new WordPlus_SDK_Verification( $this );
            }

            return $this->verification;
        }

        public function cropper()
        {
            if ( null === $this->cropper && $this->has_part( 'cropper' ) ) {
                require_once $this->path( 'src/class-cropper.php' );
                $this->cropper = new WordPlus_SDK_Cropper( $this );
            }

            return $this->cropper;
        }

        public function image_editor()
        {
            if ( null === $this->image_editor && $this->has_part( 'image-editor' ) ) {
                require_once $this->path( 'src/class-image-editor.php' );
                $this->image_editor = new WordPlus_SDK_Image_Editor( $this );
            }

            return $this->image_editor;
        }

        public function formatting()
        {
            if ( null === $this->formatting && $this->has_part( 'formatting' ) ) {
                require_once $this->path( 'src/class-formatting.php' );
                $this->formatting = new WordPlus_SDK_Formatting( $this );
            }

            return $this->formatting;
        }

        public function calendar()
        {
            if ( null === $this->calendar && $this->has_part( 'calendar' ) ) {
                require_once $this->path( 'src/class-calendar.php' );
                $this->calendar = new WordPlus_SDK_Calendar( $this );
            }

            return $this->calendar;
        }

        public function sms()
        {
            if ( null === $this->sms && $this->has_part( 'sms' ) ) {
                require_once $this->path( 'src/class-sms.php' );
                $this->sms = new WordPlus_SDK_Sms( $this );
            }

            return $this->sms;
        }

        public function video_effects()
        {
            if ( null === $this->video_effects && $this->has_part( 'video-effects' ) ) {
                require_once $this->path( 'src/class-video-effects.php' );
                $this->video_effects = new WordPlus_SDK_Video_Effects( $this );
            }

            return $this->video_effects;
        }

        public function run_video_effects_update()
        {
            if ( $this->video_effects() ) {
                $this->video_effects()->update();
            }
        }

        public function recording()
        {
            if ( null === $this->recording && $this->has_part( 'recording' ) ) {
                require_once $this->path( 'src/class-recording.php' );
                $this->recording = new WordPlus_SDK_Recording( $this );
            }

            return $this->recording;
        }

        public function encryption()
        {
            if ( null === $this->encryption && ( $this->has_part( 'encryption' ) || $this->has_part( 'encryption-read' ) ) ) {
                require_once $this->path( 'src/class-encryption.php' );
                $this->encryption = new WordPlus_SDK_Encryption( $this );

                if ( ! $this->own_sealing_loaded() ) {
                    add_filter( 'wordplus_encryption_shared_collections', array( $this, 'older_own_collections' ) );
                    add_action( 'wordplus_encryption_turned_on', array( $this, 'older_own_turned_on' ) );
                }
            }

            return $this->encryption;
        }

        public function own_sealing( $store, $inner = null )
        {
            $encryption = $this->encryption();

            if ( ! $encryption || ! $this->own_sealing_loaded() ) {
                return null;
            }

            return WordPlus_SDK_Encryption_Stores::of( (string) $store, $encryption, $inner );
        }

        private function own_sealing_loaded()
        {
            if ( null === $this->own_sealing ) {
                $file              = $this->path( self::OWN_SEALING );
                $this->own_sealing = ( $this->has_part( 'encryption' ) || $this->has_part( 'encryption-read' ) ) && is_readable( $file );

                if ( $this->own_sealing ) {
                    require_once $file;
                    WordPlus_SDK_Encryption_Stores::hook( $this );
                }
            }

            return $this->own_sealing;
        }

        private function older_sealing_copy()
        {
            foreach ( array( 'encryption', 'encryption-read' ) as $part ) {
                $copy = $this->part_copy( $part );

                if ( '' !== $copy ) {
                    return is_readable( $this->path( self::OWN_SEALING ) ) ? '' : $copy;
                }
            }

            return '';
        }

        private function own_store( $relative )
        {
            $older = $this->older_sealing_copy();

            if ( '' !== $older && is_readable( $older . '/' . $relative ) ) {
                require_once $older . '/' . $relative;
            }

            require_once $this->path( $relative );
        }

        public function older_own_collections( $collections )
        {
            $collections = is_array( $collections ) ? $collections : array();

            foreach ( array( 'addresses' => $this->addresses(), 'visitor_emails' => $this->visitor_emails() ) as $name => $store ) {
                $own = $store && method_exists( $store, 'encryption_collection' ) ? $store->encryption_collection() : null;

                if ( null !== $own ) {
                    $collections[ $name ] = $own;
                }
            }

            return $collections;
        }

        public function older_own_turned_on()
        {
            if ( $this->addresses() ) {
                $this->addresses()->forget_marks();
            }
        }

        public function run_encryption_job()
        {
            if ( $this->encryption() ) {
                $this->encryption()->job()->run();
            }
        }

        public function encryption_in_use()
        {
            $state = get_site_option( 'wordplus_encryption', array() );

            return is_array( $state ) && ! empty( $state['keys'] );
        }

        public function encryption_notice()
        {
            if ( ! $this->encryption_in_use() ) {
                return;
            }

            if ( $this->encryption() ) {
                $this->encryption()->admin()->notice();

                return;
            }

            if ( current_user_can( is_multisite() ? 'manage_network_options' : 'manage_options' ) ) {
                printf(
                    '<div class="notice notice-error"><p><strong>%1$s</strong></p><p>%2$s</p></div>',
                    esc_html( _x( 'Encrypted data on this site cannot be read', 'Encryption', 'wordplus-sdk' ) ),
                    esc_html( _x( 'Data on this site was encrypted with the WordPlus encryption key, but none of the active plugins here can read it. It shows as unreadable until the plugin that encrypted it is active again.', 'Encryption', 'wordplus-sdk' ) )
                );
            }
        }

        public function encryption_health( $tests )
        {
            if ( ! is_array( $tests ) || ! $this->encryption_in_use() ) {
                return $tests;
            }

            if ( $this->encryption() ) {
                return $this->encryption()->admin()->health_tests( $tests );
            }

            $tests['direct']['wordplus_encryption_key'] = array(
                'label' => _x( 'WordPlus encryption key', 'Encryption', 'wordplus-sdk' ),
                'test'  => function () {
                    return array(
                        'test'        => 'wordplus_encryption_key',
                        'status'      => 'critical',
                        'badge'       => array( 'label' => _x( 'Security', 'Encryption', 'wordplus-sdk' ), 'color' => 'red' ),
                        'label'       => _x( 'Encrypted data on this site cannot be read', 'Encryption', 'wordplus-sdk' ),
                        'description' => '<p>' . esc_html( _x( 'Data on this site was encrypted with the WordPlus encryption key, but none of the active plugins here can read it. It shows as unreadable until the plugin that encrypted it is active again.', 'Encryption', 'wordplus-sdk' ) ) . '</p>',
                        'actions'     => '',
                    );
                },
            );

            return $tests;
        }

        public function ai()
        {
            if ( null === $this->ai ) {
                $this->ai = false;

                if ( $this->has_part( 'ai' ) ) {
                    require_once $this->path( 'src/class-ai.php' );
                    $this->ai = WordPlus_SDK_AI_Loader::load( $this );
                    $this->ai = $this->ai ? $this->ai : false;
                }
            }

            return $this->ai ? $this->ai : null;
        }

        public function assistants()
        {
            if ( null === $this->assistants ) {
                $this->assistants = false;

                if ( $this->has_part( 'assistants' ) && $this->ai() ) {
                    require_once $this->path( 'src/class-assistants.php' );
                    $this->assistants = new WordPlus_SDK_Assistants( $this );
                }
            }

            return $this->assistants ? $this->assistants : null;
        }

        public function knowledge()
        {
            if ( null === $this->knowledge && $this->has_part( 'knowledge' ) ) {
                require_once $this->path( 'src/class-knowledge.php' );
                $this->knowledge = new WordPlus_SDK_Knowledge( $this );
            }

            return $this->knowledge;
        }

        public function app_stores()
        {
            if ( null === $this->app_stores && $this->has_part( 'app-stores' ) ) {
                require_once $this->path( 'src/class-app-stores.php' );
                $this->app_stores = new WordPlus_SDK_App_Stores( $this );
            }

            return $this->app_stores;
        }

        public function ai_status()
        {
            if ( ! $this->has_part( 'ai' ) ) {
                return array(
                    'available' => false,
                    'reason'    => 'missing',
                    'php'       => PHP_VERSION,
                    'needs'     => '',
                    'message'   => _x( 'AI features are not part of this build of the plugin.', 'AI', 'wordplus-sdk' ),
                );
            }

            require_once $this->path( 'src/class-ai.php' );

            return WordPlus_SDK_AI_Loader::status();
        }

        public function run_ai_prices()
        {
            if ( ! $this->ai() || ! $this->load_licensing() || ! $this->ai()->prices()->due() || ! WordPlus_SDK_Licence::wants_prices( $this ) ) {
                return null;
            }

            return $this->ai()->prices()->check();
        }

        public function media()
        {
            if ( null === $this->media && $this->has_part( 'media' ) && $this->has_part( 'storage' ) ) {
                require_once $this->path( 'src/class-media.php' );
                $this->media = new WordPlus_SDK_Media( $this );
            }

            return $this->media;
        }

        public function media_query_var( $vars )
        {
            return array_merge( (array) $vars, array( self::MEDIA_QUERY_VAR ), self::MEDIA_LINK_VARS );
        }

        public function maybe_serve_media( $wp )
        {
            if ( is_object( $wp ) && isset( $wp->query_vars[ self::MEDIA_QUERY_VAR ] ) && '' !== (string) $wp->query_vars[ self::MEDIA_QUERY_VAR ] && ! empty( $this->products ) && $this->media() ) {
                $this->media()->serve( $wp );
            }
        }

        public function run_media_job()
        {
            if ( $this->media() ) {
                $this->media()->runner()->run();
            }
        }

        public function run_media_sweep()
        {
            if ( $this->media() ) {
                $this->media()->runner()->sweep();
            }
        }

        public function cli_media_work( $args = array(), $assoc = array() )
        {
            if ( ! $this->media() ) {
                WP_CLI::error( 'No copy of the SDK on this site carries videos.' );
            }

            $busy = $this->media()->work( isset( $assoc['seconds'] ) ? max( 1, (int) $assoc['seconds'] ) : 55 );

            WP_CLI::success( $busy ? 'Videos are still on their way.' : 'No video waits.' );
        }

        public function cli_media_check()
        {
            if ( ! $this->media() ) {
                WP_CLI::error( 'No copy of the SDK on this site carries videos.' );
            }

            $check = $this->media()->check( true );

            for ( $waited = 0; isset( $check['state'] ) && 'running' === $check['state'] && $waited < 60; $waited += 2 ) {
                sleep( 2 );
                $check = $this->media()->check( false );
            }

            WP_CLI::log( wp_json_encode( $check, JSON_PRETTY_PRINT ) );

            if ( isset( $check['state'] ) && 'passed' === $check['state'] ) {
                WP_CLI::success( 'This server can convert videos.' );
            } else {
                WP_CLI::error( 'This server cannot convert videos.', false );
            }
        }

        public function cli_payments_check( $args )
        {
            $id = sanitize_key( (string) ( $args[0] ?? '' ) );

            if ( '' === $id ) {
                WP_CLI::error( 'Name the provider: wp wordplus payments check <id>.' );
            }

            if ( ! $this->payments() ) {
                WP_CLI::error( 'No copy of the SDK on this site carries payments.' );
            }

            $failed = 0;

            foreach ( $this->payments()->conformance( $id ) as $row ) {
                $mark    = null === $row['ok'] ? '-' : ( $row['ok'] ? 'ok' : 'FAIL' );
                $failed += false === $row['ok'] ? 1 : 0;
                WP_CLI::log( str_pad( $mark, 5 ) . $row['label'] . ( '' !== $row['detail'] ? ': ' . $row['detail'] : '' ) );
            }

            if ( $failed > 0 ) {
                WP_CLI::error( $failed . ' of the checks failed. The conformance suite (docs/payment-providers.md) runs the rest.' );
            }

            WP_CLI::success( 'Everything a site can check without a sale holds. The conformance suite runs the rest.' );
        }

        public function cli_payments_former( $args, $assoc = array() )
        {
            if ( ! $this->payments() || ! $this->payments()->store()->exists() ) {
                WP_CLI::error( 'This site has no payments.' );
            }

            $former = $this->payments()->former();
            $say    = (string) ( $args[0] ?? '' );
            $id     = (int) ( $args[1] ?? 0 );

            if ( 'same' === $say && ! empty( $assoc['all'] ) ) {
                $former->all_same();
                WP_CLI::success( 'Every account from before the update has what is under its number. None of them is asked about again.' );

                return;
            }

            if ( in_array( $say, array( 'same', 'other' ), true ) ) {
                if ( $id <= 0 ) {
                    WP_CLI::error( 'Name the number, as the list has it: wp wordplus payments former ' . $say . ' <number>.' );
                }

                if ( 'other' === $say ) {
                    WP_CLI::confirm( 'What this former member still pays for ends, and what others pay them for. Go on?', $assoc );
                }

                $done = 'same' === $say ? $former->same( $id, true ) : $former->other( $id );

                if ( is_wp_error( $done ) ) {
                    WP_CLI::error( $done->get_error_message() );
                }

                WP_CLI::success( 'same' === $say ? 'Everything is the account\'s again.' : 'It stays apart from the account. What is left of the former member ends with the next run.' );

                return;
            }

            if ( '' !== $say ) {
                WP_CLI::error( 'Say same or other, or nothing for the list.' );
            }

            $rows = $former->waiting( empty( $assoc['all'] ) ? WordPlus_SDK_Payments_Former::MOST : 10000 );

            foreach ( $rows as $one ) {
                WP_CLI::log( $one['id'] . "\t" . $former->line( $one ) );
            }

            foreach ( empty( $assoc['all'] ) ? array() : $former->answered() as $one ) {
                WP_CLI::log( $one['id'] . "\t" . $former->line( $one ) . ' (somebody else)' );
            }

            WP_CLI::success( $rows ? count( $rows ) . ' to answer: same <number> or other <number>.' : 'Nothing waits for an answer.' );
        }

        public function polls()
        {
            if ( null === $this->polls && $this->has_part( 'polls' ) ) {
                require_once $this->path( 'src/class-polls.php' );
                $this->polls = new WordPlus_SDK_Polls( $this );
            }

            return $this->polls;
        }

        public function places()
        {
            if ( null === $this->places && $this->has_part( 'places' ) ) {
                require_once $this->path( 'src/class-places.php' );
                $this->places = new WordPlus_SDK_Places( $this );
            }

            return $this->places;
        }

        public function data()
        {
            if ( null === $this->data && $this->has_part( 'data' ) ) {
                require_once $this->path( 'src/class-data.php' );
                $this->data = new WordPlus_SDK_Data( $this );
            }

            return $this->data;
        }

        public function capture()
        {
            if ( null === $this->capture && $this->has_part( 'capture' ) ) {
                require_once $this->path( 'src/class-capture.php' );
                $this->capture = new WordPlus_SDK_Capture( $this );
            }

            return $this->capture;
        }

        public function delivery()
        {
            if ( null === $this->delivery && $this->has_part( 'delivery' ) ) {
                require_once $this->path( 'src/class-delivery.php' );
                $this->delivery = new WordPlus_SDK_Delivery( $this );
            }

            return $this->delivery;
        }

        public function passes()
        {
            if ( null === $this->passes && $this->has_part( 'passes' ) ) {
                require_once $this->path( 'src/class-passes.php' );
                $this->passes = new WordPlus_SDK_Passes( $this );
            }

            return $this->passes;
        }

        public function sso()
        {
            if ( null === $this->sso && $this->has_part( 'sso' ) ) {
                require_once $this->path( 'src/class-sso.php' );

                if ( file_exists( $this->path( 'src/class-scim.php' ) ) ) {
                    require_once $this->path( 'src/class-scim.php' );
                }

                $this->sso = new WordPlus_SDK_SSO( $this );
            }

            return $this->sso;
        }

        public function sign_in()
        {
            if ( null === $this->sign_in && $this->has_part( 'sign-in' ) ) {
                require_once $this->path( 'src/class-sign-in.php' );
                $this->sign_in = new WordPlus_SDK_Sign_In( $this );
                $this->sign_in->email_code()->register();
            }

            return $this->sign_in;
        }

        public function joins()
        {
            if ( null === $this->joins && $this->has_part( 'joins' ) ) {
                require_once $this->path( 'src/class-joins.php' );
                $this->joins = new WordPlus_SDK_Joins( $this );
            }

            return $this->joins;
        }

        private function joins_owner( $user_id )
        {
            return (int) $user_id > 0 && get_user_meta( (int) $user_id, 'wordplus_join_made', true ) && $this->joins() ? $this->joins()->owner() : null;
        }

        private function joins_kept_out( $user_id )
        {
            return (int) $user_id > 0 && ( get_user_meta( (int) $user_id, 'wordplus_join_held', true ) || get_user_meta( (int) $user_id, 'wordplus_join_disowned', true ) ) ? $this->joins_owner( $user_id ) : null;
        }

        private function joins_asked( $user_id )
        {
            return (int) $user_id > 0 && get_user_meta( (int) $user_id, 'wordplus_join_asked' . ( is_multisite() ? '_' . get_current_blog_id() : '' ), true ) && $this->joins() && method_exists( $this->joins(), 'question' ) ? $this->joins()->question() : null;
        }

        public function joins_password_reset( $user )
        {
            $owner = is_object( $user ) ? $this->joins_owner( $user->ID ?? 0 ) : null;

            if ( $owner ) {
                $owner->password_reset( $user );
            }
        }

        public function joins_password_reset_done( $user )
        {
            $owner = is_object( $user ) ? $this->joins_owner( $user->ID ?? 0 ) : null;

            if ( $owner ) {
                $owner->password_reset_done( $user );
            }
        }

        public function joins_password_is_new( $user )
        {
            $owner = is_object( $user ) ? $this->joins_owner( $user->ID ?? 0 ) : null;

            if ( $owner ) {
                $owner->password_is_new( $user );
            }
        }

        public function joins_address_confirmed( $user_id, $email = '' )
        {
            $owner = $this->joins_owner( $user_id );

            if ( $owner ) {
                $owner->address_confirmed( (int) $user_id, (string) $email );
            }
        }

        public function joins_user_data( $data, $update = false, $user_id = 0 )
        {
            $owner = $update ? $this->joins_owner( $user_id ) : null;

            return $owner ? $owner->user_data( $data, (int) $user_id ) : $data;
        }

        public function joins_tells_change( $tells, $old = array(), $new = array() )
        {
            $owner = is_array( $old ) ? $this->joins_owner( $old['ID'] ?? 0 ) : null;

            return $owner ? $owner->tells_change( $tells, $old, (array) $new ) : $tells;
        }

        public function joins_profile_errors( $errors, $update = false, $user = null )
        {
            $owner = $update && is_object( $user ) ? $this->joins_owner( $user->ID ?? 0 ) : null;

            if ( $owner ) {
                $owner->profile_errors( $errors, $update, $user );
            }
        }

        public function joins_address_wished( $user_id = 0 )
        {
            $owner = $this->joins_owner( $user_id );
            $user  = $owner && method_exists( $owner, 'wished' ) ? get_user_by( 'id', (int) $user_id ) : false;

            return $user && $owner->wished( $user );
        }

        public function joins_buddypress_settings()
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( ! isset( $_POST['submit'], $_POST['email'] ) || ! function_exists( 'bp_is_settings_component' ) || ! bp_is_settings_component() || ! function_exists( 'bp_is_current_action' ) || ! bp_is_current_action( 'general' ) || ! function_exists( 'bp_displayed_user_id' ) ) {
                return;
            }

            if ( $this->joins_address_wished( bp_displayed_user_id() ) && function_exists( 'bp_core_add_message' ) && function_exists( 'bp_core_redirect' ) ) {
                bp_core_add_message( WordPlus_SDK_Joins_Owner::address_stays(), 'error' );
                bp_core_redirect( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
            }
        }

        public function joins_woocommerce_details( $errors, $user = null )
        {
            $this->joins_profile_errors( $errors, true, $user );
        }

        public function joins_keeps_wish( $kept, $user_id = 0, $key = '', $value = null )
        {
            if ( '_new_email' !== $key && 'pending_email_change' !== $key ) {
                return $kept;
            }

            $owner = $this->joins_owner( $user_id );
            $user  = $owner && method_exists( $owner, 'takes_no_wish' ) ? get_user_by( 'id', (int) $user_id ) : false;

            return $user && $owner->takes_no_wish( $user, $value ) ? false : $kept;
        }

        public function joins_current_user( $user_id )
        {
            $owner = is_numeric( $user_id ) ? $this->joins_kept_out( $user_id ) : null;

            return $owner ? $owner->current( (int) $user_id ) : $user_id;
        }

        private function address_names( $name )
        {
            require_once $this->path( 'src/class-asked.php' );

            return WordPlus_SDK_Asked::named( $name );
        }

        public function joins_page()
        {
            if ( ( $this->address_names( 'wordplus_join' ) || $this->joins_kept_out( get_current_user_id() ) || $this->joins_asked( get_current_user_id() ) ) && $this->joins() && $this->joins()->pages()->serve() && ! defined( 'WORDPLUS_SDK_TESTING' ) ) {
                exit;
            }
        }

        public function joins_admin_page()
        {
            if ( $this->joins_kept_out( get_current_user_id() ) && $this->joins()->pages()->send_to_code() && ! defined( 'WORDPLUS_SDK_TESTING' ) ) {
                exit;
            }
        }

        public function joins_paid( $order )
        {
            $user = is_array( $order ) ? (int) ( $order['user_id'] ?? 0 ) : 0;

            if ( $this->joins_owner( $user ) ) {
                $this->joins()->paid( $user );
                $this->joins_plan( $user, $order['subscription_id'] ?? 0 );
            }
        }

        private function joins_plan( $user_id, $plan )
        {
            if ( (int) $plan > 0 && $this->joins_kept_out( $user_id ) ) {
                $this->joins()->plans()->heard( (int) $user_id, (int) $plan );
            }

            $question = (int) $plan > 0 ? $this->joins_asked( $user_id ) : null;
            $question && $question->heard( (int) $user_id, (int) $plan );
        }

        public function joins_plan_changed( $plan )
        {
            if ( is_array( $plan ) && empty( $plan['cancel_at_period_end'] ) && in_array( $plan['status'] ?? '', array( 'trialing', 'active', 'past_due' ), true ) ) {
                $this->joins_plan( $plan['user_id'] ?? 0, $plan['id'] ?? 0 );
            }
        }

        public function joins_agreed( $agreement, $user_id = 0 )
        {
            unset( $agreement );

            if ( $this->joins_owner( $user_id ) ) {
                $this->joins()->plans()->paid_here( (int) $user_id );
            }

            $question = $this->joins_asked( $user_id );
            $question && $question->agreed( (int) $user_id );
        }

        public function joins_may_charge( $may, $user_id = 0, $product = null, $price = null, $args = array() )
        {
            unset( $price );

            $saved = is_array( $args ) && ! empty( $args['saved'] ) ? (string) $args['saved'] : '';
            $owner = '' !== $saved ? $this->joins_kept_out( $user_id ) : null;

            if ( $owner && $owner->disowned( (int) $user_id ) ) {
                return false;
            }

            $question = '' !== $saved && true === $may && empty( $args['asks'] ) ? $this->joins_asked( $user_id ) : null;

            return $question && $question->waits( (int) $user_id, is_array( $product ) ? (string) ( $product['plugin'] ?? '' ) : '', $saved ) ? $question->refusal() : $may;
        }

        public function joins_end_plans( $user_id = 0 )
        {
            if ( (int) $user_id > 0 && $this->joins() ) {
                $this->joins()->plans()->run( (int) $user_id );
            }
        }

        public function joins_question( $user_id = 0 )
        {
            if ( (int) $user_id > 0 && $this->joins() && method_exists( $this->joins(), 'question' ) ) {
                $this->joins()->question()->run( (int) $user_id );
            }
        }

        public function joins_email( $user_id = 0 )
        {
            if ( $this->joins_owner( $user_id ) ) {
                $this->joins()->emails()->send( (int) $user_id );
            }
        }

        public function joins_logged_in( $login, $user = null )
        {
            unset( $login );

            if ( is_object( $user ) && $this->joins_owner( $user->ID ?? 0 ) ) {
                $this->joins()->cleaner()->keep( (int) $user->ID );

                if ( method_exists( $this->joins()->codes(), 'know' ) ) {
                    $this->joins()->codes()->know( $user );
                }
            }
        }

        public function joins_exporters( $exporters )
        {
            return $this->joins() ? $this->joins()->privacy()->exporters( $exporters ) : $exporters;
        }

        public function joins_erasers( $erasers )
        {
            return $this->joins() ? $this->joins()->privacy()->erasers( $erasers ) : $erasers;
        }

        public function joins_clean()
        {
            if ( $this->joins() ) {
                $this->joins()->cleaner()->run();
            }
        }

        public function joins_steps( $user_id = 0, $try = 0 )
        {
            $owner = $this->joins_owner( $user_id );
            $user  = $owner ? get_user_by( 'id', (int) $user_id ) : null;

            if ( $user ) {
                $owner->steps_again( $user, (int) $try );
            }
        }

        public function joins_left( $user_id = 0, $try = 0 )
        {
            if ( $this->joins_owner( $user_id ) && method_exists( $this->joins(), 'left' ) ) {
                $this->joins()->left()->run( (int) $user_id, (int) $try );
            }
        }

        public function joins_authenticate( $user )
        {
            $owner = $user instanceof WP_User ? $this->joins_kept_out( $user->ID ) : null;

            if ( ! $owner && $user instanceof WP_User && get_user_meta( (int) $user->ID, 'wordplus_join_steps', true ) ) {
                $owner = $this->joins_owner( $user->ID );
            }

            return $owner ? $owner->authenticate( $user ) : $user;
        }

        public function sign_in_email_code( $user, $username = '', $password = '' )
        {
            if ( ! filter_has_var( INPUT_POST, 'wordplus_email_code' ) ) {
                return $user;
            }

            $sign_in = $this->sign_in();

            return $sign_in ? $sign_in->email_code()->authenticate( $user, $username, $password ) : $user;
        }

        public function sign_in_login_init()
        {
            $sign_in = $this->sign_in();

            if ( $sign_in ) {
                $sign_in->email_code()->login_init();
            }
        }

        public function sign_in_authenticate( $user, $username = '', $password = '' )
        {
            if ( '' === (string) $password && ! filter_input_array( INPUT_POST, FILTER_SANITIZE_SPECIAL_CHARS ) ) {
                return $user;
            }

            $sign_in = $this->sign_in();

            return $sign_in ? $sign_in->authenticate( $user, $username, $password ) : $user;
        }

        private function passkeys()
        {
            $sign_in = $this->sign_in();

            return $sign_in && method_exists( $sign_in, 'passkeys' ) ? $sign_in->passkeys() : null;
        }

        public function passkeys_authenticate( $user, $username = '', $password = '' )
        {
            if ( ! filter_has_var( INPUT_POST, 'wordplus_passkey' ) ) {
                return $user;
            }

            $passkeys = $this->passkeys();

            return $passkeys ? $passkeys->authenticate( $user, $username, $password ) : $user;
        }

        public function passkeys_login_form()
        {
            if ( did_action( 'login_init' ) && $this->passkeys() ) {
                $this->passkeys()->login_form();
            }
        }

        public function passkeys_logged_in( $login, $user = null )
        {
            if ( $this->passkeys() ) {
                $this->passkeys()->logged_in( $login, $user );
            }
        }

        public function passkeys_profile_card( $user )
        {
            if ( $this->passkeys() ) {
                $this->passkeys()->profile_card( $user );
            }
        }

        public function passkeys_admin_offer()
        {
            if ( isset( $_COOKIE['wordplus_passkey_offer'] ) && $this->passkeys() ) {
                $this->passkeys()->admin_offer();
            }
        }

        public function has_passkey( $user_id )
        {
            $made = self::known_option( 'wordplus_passkeys_db', 0 );

            if ( ! $made ) {
                return false;
            }

            return ! is_wp_error( $made ) && $this->passkeys() ? $this->passkeys()->has( (int) $user_id ) : null;
        }

        public function passkeys_deleted_user( $user_id )
        {
            if ( get_option( 'wordplus_passkeys_db' ) && $this->passkeys() ) {
                $this->passkeys()->remove_user( (int) $user_id );
            }
        }

        public function mailer()
        {
            if ( null === $this->mailer && $this->has_part( 'mailer' ) ) {
                require_once $this->path( 'src/class-mailer.php' );
                $this->mailer = new WordPlus_SDK_Mailer( $this );
            }

            return $this->mailer;
        }

        public function scheduling()
        {
            if ( null === $this->scheduling && $this->has_part( 'scheduling' ) && $this->calendar() ) {
                require_once $this->path( 'src/class-scheduling.php' );
                $this->scheduling = new WordPlus_SDK_Scheduling( $this );
            }

            return $this->scheduling;
        }

        private function scheduling_in_use()
        {
            return $this->has_part( 'scheduling' ) && (int) get_option( 'wordplus_scheduling_db', 0 ) >= 1;
        }

        public function scheduling_deleted_user( $user_id )
        {
            if ( $this->scheduling_in_use() && $this->scheduling() ) {
                $this->scheduling()->privacy()->erase_user( (int) $user_id );
            }
        }

        public function scheduling_taken_over( $user_id )
        {
            if ( ! $this->scheduling_in_use() || ! $this->scheduling() ) {
                return;
            }

            $feeds = $this->scheduling()->store()->person_feeds( (int) $user_id );

            foreach ( is_array( $feeds ) ? $feeds : array() as $feed ) {
                $this->scheduling()->feeds()->remove( (int) $user_id, (int) $feed['id'] );
            }

            if ( $this->scheduling_calendars() ) {
                $this->scheduling_calendars()->leave_person( (int) $user_id );
            } elseif ( method_exists( $this->scheduling()->privacy(), 'forget_connections' ) ) {
                $this->scheduling()->privacy()->forget_connections( (int) $user_id );
            }
        }

        public function run_scheduling_holds()
        {
            if ( $this->scheduling_in_use() && $this->scheduling() && method_exists( $this->scheduling(), 'expire_holds' ) ) {
                $this->scheduling()->expire_holds();
            }
        }

        public function run_scheduling_feeds()
        {
            if ( $this->scheduling_in_use() && $this->scheduling() && method_exists( $this->scheduling(), 'read_feeds' ) ) {
                $this->scheduling()->read_feeds();
            }
        }

        private function scheduling_calendars()
        {
            return $this->scheduling() && method_exists( $this->scheduling(), 'calendars' ) ? $this->scheduling()->calendars() : null;
        }

        public function run_scheduling_calendars()
        {
            if ( $this->scheduling_in_use() && $this->scheduling() && method_exists( $this->scheduling(), 'run_calendars' ) ) {
                $this->scheduling()->run_calendars();
            }
        }

        public function scheduling_calendar_back()
        {
            if ( ! $this->address_names( self::SCHEDULING_BACK ) || ! $this->has_part( 'scheduling-calendars' ) || ! $this->scheduling_calendars() ) {
                return;
            }

            $this->scheduling_calendars()->arrive();
        }

        public function scheduling_exporters( $exporters )
        {
            return $this->scheduling_in_use() && $this->scheduling() ? $this->scheduling()->privacy()->exporters( $exporters ) : $exporters;
        }

        public function scheduling_erasers( $erasers )
        {
            return $this->scheduling_in_use() && $this->scheduling() ? $this->scheduling()->privacy()->erasers( $erasers ) : $erasers;
        }

        public function link_previews()
        {
            if ( null === $this->link_previews && $this->has_part( 'link-previews' ) ) {
                require_once $this->path( 'src/class-link-previews.php' );
                $this->link_previews = new WordPlus_SDK_Link_Previews( $this );
            }

            return $this->link_previews;
        }

        public function run_link_previews_trim()
        {
            if ( $this->link_previews() ) {
                $this->link_previews()->trim();
            }
        }

        public function payments()
        {
            if ( null === $this->payments && $this->has_part( 'payments' ) ) {
                require_once $this->path( 'src/class-payments.php' );
                $this->payments = new WordPlus_SDK_Payments( $this );
            }

            return $this->payments;
        }

        private function payments_in_use()
        {
            return $this->has_part( 'payments' ) && (int) get_option( 'wordplus_payments_db', 0 ) >= 1;
        }

        public function payments_taken_over( $user_id, $since )
        {
            $made = $this->has_part( 'payments' ) ? self::known_option( 'wordplus_payments_db', 0 ) : 0;

            if ( is_wp_error( $made ) ) {
                return false;
            }

            if ( (int) $made < 1 || ! $this->payments() || ! method_exists( $this->payments(), 'taken_over' ) ) {
                return true;
            }

            return (bool) $this->payments()->taken_over( (int) $user_id, (int) $since );
        }

        public function run_payments_reconcile()
        {
            if ( $this->payments_in_use() && $this->payments() ) {
                $this->payments()->work( 50 );
            } elseif ( $this->has_part( 'payments' ) && is_wp_error( self::known_option( 'wordplus_payments_db', 0 ) ) && ! wp_next_scheduled( self::PAYMENTS_RECONCILE ) ) {
                wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::PAYMENTS_RECONCILE );
            }
        }

        public function run_polls_attempts()
        {
            $polls_db = (int) get_option( 'wordplus_polls_db', 0 );

            if ( $this->has_part( 'polls' ) && ( $polls_db >= 4 || 2 === $polls_db ) && $this->polls() && method_exists( $this->polls(), 'sets' ) ) {
                $this->polls()->sets()->close_due( 100 );
            }
        }

        public function payments_delete_user( $user_id )
        {
            if ( $this->payments_in_use() && $this->payments() ) {
                if ( method_exists( $this->payments(), 'former' ) && method_exists( $this->payments()->former(), 'parting' ) ) {
                    try {
                        $this->payments()->former()->parting( (int) $user_id );
                    } catch ( \Throwable $e ) {
                        unset( $e );
                    }
                }

                $this->payments()->privacy()->erase_user( (int) $user_id, true );

                if ( method_exists( $this->payments()->runner(), 'seller_gone' ) ) {
                    $this->payments()->runner()->seller_gone( (int) $user_id );
                }
            }
        }

        public function payments_delete_network_user( $user_id )
        {
            if ( is_multisite() && is_array( get_site_option( 'wordplus_payments_left', false ) ) && $this->payments() && method_exists( $this->payments(), 'former' ) ) {
                $this->payments()->former()->left( (int) $user_id );
            }

            $this->payments_delete_user( $user_id );
        }

        private $user_unnumbered = false;

        private $user_numbered = 0;

        public function note_user_row( $data, $update = false )
        {
            $this->user_unnumbered = ! $update && is_array( $data ) && ! array_key_exists( 'id', array_change_key_case( $data ) );

            if ( $this->user_unnumbered ) {
                $this->payments_number_ahead();
            }

            return $data;
        }

        private function payments_number_ahead()
        {
            if ( ! $this->payments_in_use() && ! has_filter( 'wordplus_payments_numbered' ) && ! ( is_multisite() && is_array( get_site_option( 'wordplus_payments_left', false ) ) ) ) {
                return;
            }

            try {
                if ( $this->payments() && method_exists( $this->payments(), 'former' ) && method_exists( $this->payments()->former(), 'next_number' ) ) {
                    $this->payments()->former()->next_number()->ahead();
                }
            } catch ( \Throwable $e ) {
                unset( $e );
            }
        }

        public function note_user_written( $meta, $user = null, $update = false )
        {
            global $wpdb;

            if ( ! $update ) {
                $this->user_numbered   = $this->user_unnumbered && is_object( $user ) && (int) $user->ID > 0 && (int) $wpdb->insert_id === (int) $user->ID ? (int) $user->ID : 0;
                $this->user_unnumbered = false;
            }

            return $meta;
        }

        public function user_numbered( $user_id )
        {
            return (int) $user_id > 0 && (int) $user_id === $this->user_numbered;
        }

        public function payments_user_registered( $user_id )
        {
            if ( ! $this->payments_in_use() && ! ( is_multisite() && is_array( get_site_option( 'wordplus_payments_left', false ) ) ) ) {
                return;
            }

            try {
                if ( $this->payments() && method_exists( $this->payments(), 'former' ) ) {
                    $this->payments()->former()->registered( (int) $user_id, $this->user_numbered( $user_id ) );
                }
            } catch ( \Throwable $e ) {
                unset( $e );
            }
        }

        public function payments_settle_member()
        {
            global $wpdb;

            $user_id = (int) get_current_user_id();

            if ( $user_id <= 0 || (int) get_user_meta( $user_id, 'wordplus_payments_given', true ) <= 0 || ( is_multisite() && get_user_meta( $user_id, $wpdb->prefix . 'wordplus_payments_given_ok', true ) ) || ! $this->payments_in_use() ) {
                return;
            }

            try {
                if ( $this->payments() && method_exists( $this->payments(), 'former' ) ) {
                    $this->payments()->former()->settle( $user_id );
                }
            } catch ( \Throwable $e ) {
                unset( $e );
            }
        }

        public function payments_exporters( $exporters )
        {
            return $this->payments_in_use() && $this->payments() ? $this->payments()->privacy()->exporters( $exporters ) : $exporters;
        }

        public function payments_erasers( $erasers )
        {
            return $this->payments_in_use() && $this->payments() ? $this->payments()->privacy()->erasers( $erasers ) : $erasers;
        }

        public function payments_pay()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments()->billing(), 'choice_page' ) && ! $this->payments_moved( 'order' ) ) {
                $this->payments()->billing()->choice_page();
            }
        }

        public function payments_method()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments()->billing(), 'method_page' ) && ! $this->payments_moved( 'subscription' ) ) {
                $this->payments()->billing()->method_page();
            }
        }

        public function payments_step()
        {
            if ( $this->payments_step_drawn() ) {
                exit;
            }
        }

        public function payments_step_drawn()
        {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            $nonce  = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( (string) $_GET['_wpnonce'] ) ) : null;
            $order  = isset( $_GET['pay'] ) ? sanitize_key( wp_unslash( (string) $_GET['pay'] ) ) : '';
            $card   = isset( $_GET['pay_card'] ) ? absint( wp_unslash( (string) $_GET['pay_card'] ) ) : 0;
            $plan   = isset( $_GET[ self::PAYMENTS_PLAN ] ) && is_scalar( $_GET[ self::PAYMENTS_PLAN ] ) ? absint( wp_unslash( (string) $_GET[ self::PAYMENTS_PLAN ] ) ) : 0;
            $switch = isset( $_GET[ self::PAYMENTS_SWITCH ] ) && is_scalar( $_GET[ self::PAYMENTS_SWITCH ] ) ? absint( wp_unslash( (string) $_GET[ self::PAYMENTS_SWITCH ] ) ) : 0;
            $agree  = isset( $_GET[ self::PAYMENTS_AGREE ] ) && is_scalar( $_GET[ self::PAYMENTS_AGREE ] ) && 1 === preg_match( '/^[a-z0-9]{22}$/', sanitize_key( wp_unslash( (string) $_GET[ self::PAYMENTS_AGREE ] ) ) );
            // phpcs:enable

            if ( ( null === $nonce || ( 1 !== preg_match( '/^[a-z0-9]{22}$/', $order ) && $card <= 0 && $switch <= 0 ) ) && $plan <= 0 && ! $agree ) {
                return false;
            }

            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'step_drawn' ) ) {
                return $this->payments()->step_drawn();
            }

            if ( ! $this->payments_in_use() || ! $this->payments() || ! defined( 'WordPlus_SDK_Payments::STEP' ) || ( $plan > 0 && ! method_exists( $this->payments()->billing(), 'plan_page' ) ) || ( $switch > 0 && ! method_exists( $this->payments()->billing(), 'switch_page' ) ) || ( $agree && ! method_exists( $this->payments()->billing(), 'agree_page' ) ) ) {
                return false;
            }

            self::no_page_cache( 'payment step' );

            $billing = $this->payments()->billing();
            $own     = $card > 0 ? wp_verify_nonce( (string) $nonce, 'wordplus_payments_method_' . $card ) : ( '' === $order || wp_verify_nonce( (string) $nonce, 'wordplus_payments_pay_' . $order ) );

            if ( $agree ) {
                $billing->agree_page();
            } elseif ( $plan > 0 ) {
                $billing->plan_page();
            } elseif ( ! $own && method_exists( $billing, 'not_here' ) ) {
                $billing->not_here( $card > 0, isset( $_REQUEST['format'] ) && 'json' === sanitize_key( wp_unslash( (string) $_REQUEST['format'] ) ) );
            } elseif ( $card > 0 ) {
                $billing->method_page();
            } elseif ( $switch > 0 ) {
                $billing->switch_page();
            } else {
                $billing->choice_page();
            }

            return true;
        }

        private function payments_moved( $key )
        {
            $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

            if ( 'GET' !== $method || ! defined( 'WordPlus_SDK_Payments::STEP' ) ) {
                return false;
            }

            $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';

            if ( 'order' === $key ) {
                $id  = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( (string) $_GET['order'] ) ) : '';
                $own = '' !== $id && wp_verify_nonce( $nonce, 'wordplus_payments_pay_' . $id );
            } else {
                $id  = isset( $_GET['subscription'] ) ? absint( wp_unslash( (string) $_GET['subscription'] ) ) : 0;
                $own = $id > 0 && wp_verify_nonce( $nonce, 'wordplus_payments_method_' . $id );
            }

            if ( ! $own ) {
                return false;
            }

            $args = array_filter( array(
                'order' === $key ? 'pay' : 'pay_card' => (string) $id,
                'return'                              => isset( $_GET['return'] ) ? rawurlencode( esc_url_raw( wp_unslash( (string) $_GET['return'] ) ) ) : '',
                'done'                                => isset( $_GET['done'] ) ? '1' : '',
                '_wpnonce'                            => $nonce,
            ), 'strlen' );

            nocache_headers();

            if ( wp_safe_redirect( add_query_arg( $args, home_url( '/' ) ), 302 ) ) {
                exit;
            }

            return false;
        }

        public function payments_seller()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'sellers' ) ) {
                $this->payments()->sellers()->link_page();
            }
        }

        public function payments_export()
        {
            if ( $this->payments() && method_exists( $this->payments(), 'admin' ) ) {
                $this->payments()->admin()->export();
            }
        }

        public function payments_data()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'data' ) && $this->payments()->data() ) {
                $this->payments()->data()->kinds();
            }
        }

        public function payments_payouts()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'payouts' ) ) {
                $this->payments()->payouts()->csv_page();
            }
        }

        public function payments_statement()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'payouts' ) ) {
                $this->payments()->payouts()->statement_page();
            }
        }

        public function payments_document()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'invoices' ) ) {
                $this->payments()->invoices()->document_page();
            }
        }

        public function payments_documents()
        {
            if ( $this->payments_in_use() && $this->payments() && method_exists( $this->payments(), 'invoices' ) ) {
                $this->payments()->invoices()->export_page();
            }
        }

        public function run_recording_sync()
        {
            if ( $this->recording() ) {
                $this->recording()->sync()->run();
            }
        }

        public function run_recording_sweep()
        {
            if ( $this->recording() ) {
                $this->recording()->sync()->sweep();
            }
        }

        public function recording_files_stored( $plugin, $ref, $files, $grant )
        {
            if ( is_array( $grant ) && isset( $grant['path'] ) && 0 === strpos( (string) $grant['path'], 'recordings/' ) && $this->recording() ) {
                $this->recording()->files_stored( (string) $plugin, (int) $ref, is_array( $files ) ? $files : array(), $grant );
            }
        }

        public function video_effects_after_update()
        {
            if ( $this->video_effects() ) {
                $this->video_effects()->maybe_update();
            }
        }

        public function toasts()
        {
            if ( null === $this->toasts && $this->has_part( 'toasts' ) ) {
                require_once $this->path( 'src/class-toasts.php' );
                $this->toasts = new WordPlus_SDK_Toasts( $this );
            }

            return $this->toasts;
        }

        public function tooltips()
        {
            if ( null === $this->tooltips && $this->has_part( 'tooltips' ) ) {
                require_once $this->path( 'src/class-tooltips.php' );
                $this->tooltips = new WordPlus_SDK_Tooltips( $this );
            }

            return $this->tooltips;
        }

        public function emoji_guard()
        {
            if ( null === $this->emoji_guard && $this->has_part( 'emoji-guard' ) ) {
                require_once $this->path( 'src/class-emoji-guard.php' );
                $this->emoji_guard = new WordPlus_SDK_Emoji_Guard( $this );
            }

            return $this->emoji_guard;
        }

        public function menus()
        {
            if ( null === $this->menus && $this->has_part( 'menus' ) ) {
                require_once $this->path( 'src/class-menus.php' );
                $this->menus = new WordPlus_SDK_Menus( $this );
            }

            return $this->menus;
        }

        public function lightbox()
        {
            if ( null === $this->lightbox && $this->has_part( 'lightbox' ) ) {
                require_once $this->path( 'src/class-lightbox.php' );
                $this->lightbox = new WordPlus_SDK_Lightbox( $this );
            }

            return $this->lightbox;
        }

        public function credits()
        {
            if ( null === $this->credits && $this->has_part( 'credits' ) ) {
                require_once $this->path( 'src/class-credits.php' );
                $this->credits = new WordPlus_SDK_Credits( $this );
            }

            return $this->credits;
        }

        public function run_credits_check()
        {
            if ( $this->credits() ) {
                $this->credits()->check();
            }
        }

        public function notice_actions_style()
        {
            wp_add_inline_style( 'common', '.' . self::NOTICE_ACTIONS . '{display:flex;flex-wrap:wrap;align-items:center;gap:8px}' );
        }

        public function credits_notice()
        {
            if ( $this->has_part( 'credits' ) && get_option( 'wordplus_credits_spent' ) && $this->credits() ) {
                $this->credits()->notice();
            }
        }

        public function script_chain( array $handles )
        {
            $scripts = wp_scripts();
            $list    = array();
            $seen    = array();

            $walk = function ( $handle ) use ( &$walk, &$list, &$seen, $scripts ) {
                if ( isset( $seen[ $handle ] ) || empty( $scripts->registered[ $handle ] ) ) {
                    return;
                }

                $seen[ $handle ] = true;
                $script          = $scripts->registered[ $handle ];

                foreach ( (array) $script->deps as $dep ) {
                    $walk( $dep );
                }

                if ( ! $script->src ) {
                    return;
                }

                $src = preg_match( '#^(https?:)?//#', $script->src ) ? $script->src : $scripts->base_url . $script->src;
                $ver = false === $script->ver ? $scripts->default_version : $script->ver;

                $list[] = array(
                    'handle' => $handle,
                    'src'    => $ver ? add_query_arg( 'ver', $ver, $src ) : $src,
                );
            };

            foreach ( $handles as $handle ) {
                $walk( $handle );
            }

            return $list;
        }

        public function asset_version( $file )
        {
            $this->assets()->hook();

            $copy    = $this->copy_for( (string) $file );
            $copies  = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();
            $version = $copy !== $this->path && isset( $copies[ $copy ] ) ? (string) $copies[ $copy ] : $this->version();
            $hashes  = $this->asset_hashes( $copy );

            if ( isset( $hashes[ $file ] ) ) {
                return $version . '.' . $hashes[ $file ];
            }

            $path = $this->path( $file );

            return $version . ( file_exists( $path ) ? '.' . filemtime( $path ) : '' );
        }

        public function asset_url( $file )
        {
            $version = $this->asset_version( $file );

            return WordPlus_SDK_Assets::versioned( $this->url( $file ), $version );
        }

        public function assets()
        {
            if ( null === $this->assets ) {
                require_once __DIR__ . '/class-assets.php';
                $this->assets = new WordPlus_SDK_Assets( $this );
            }

            return $this->assets;
        }

        private function asset_hashes( $copy )
        {
            if ( ! isset( $this->asset_hashes[ $copy ] ) ) {
                $file   = $copy === $this->path ? __DIR__ . '/asset-hashes.php' : $copy . '/src/asset-hashes.php';
                $hashes = file_exists( $file ) ? include $file : array();

                $this->asset_hashes[ $copy ] = is_array( $hashes ) ? $hashes : array();
            }

            return $this->asset_hashes[ $copy ];
        }

        public function run_storage_job()
        {
            if ( $this->storage() ) {
                $this->storage()->queue()->run();
            }
        }

        public function run_emoji_cut( $set )
        {
            if ( $this->pickers() ) {
                $this->pickers()->emoji()->cut_images( (string) $set );
            }
        }

        public function schedule_pickers_meet()
        {
            if ( ! wp_next_scheduled( self::PICKERS_MEET ) ) {
                wp_schedule_single_event( time(), self::PICKERS_MEET );
            }
        }

        public function run_pickers_meet()
        {
            if ( $this->pickers() && method_exists( $this->pickers(), 'meet' ) ) {
                $this->pickers()->meet();
            }
        }

        public function retire_storage_site( $site )
        {
            if ( $this->storage() ) {
                $this->storage()->queue()->retire_site( $site );
            }
        }

        public function push()
        {
            if ( null === $this->push && $this->has_part( 'push' ) ) {
                require_once $this->path( 'src/class-push.php' );
                $this->push = new WordPlus_SDK_Push( $this );
            }

            return $this->push;
        }

        public function push_query_var( $vars )
        {
            $vars[] = self::PUSH_QUERY_VAR;

            return $vars;
        }

        public function maybe_serve_push_worker( $wp )
        {
            if ( is_object( $wp ) && ! empty( $wp->query_vars[ self::PUSH_QUERY_VAR ] ) ) {
                $this->serve_push_worker();
            }
        }

        public function serve_push_worker()
        {
            if ( ! empty( $this->products ) && $this->push() ) {
                $this->push()->serve_worker();
            }
        }

        public function pwa()
        {
            if ( null === $this->pwa && $this->has_part( 'pwa' ) ) {
                require_once $this->path( 'src/class-pwa.php' );
                $this->pwa = new WordPlus_SDK_Pwa( $this );
            }

            return $this->pwa;
        }

        public function push_join_worker( $source )
        {
            $push = ! empty( $this->products ) ? $this->push() : null;

            return $push && method_exists( $push, 'join_worker' ) ? $push->join_worker( $source ) : $source;
        }

        public function push_refresh_host_file()
        {
            $superpwa = defined( 'SUPERPWA_VERSION' ) && function_exists( 'superpwa_get_settings' );
            $pwaforwp = defined( 'PWAFORWP_PLUGIN_VERSION' ) && class_exists( 'PWAFORWP_File_Creation_Init' );

            if ( ( ! $superpwa && ! $pwaforwp ) || empty( $this->products ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
                return;
            }

            if ( ! $pwaforwp ) {
                $settings = superpwa_get_settings();

                if ( ! is_array( $settings ) || empty( $settings['is_static_sw'] ) ) {
                    return;
                }
            }

            $push = $this->push();

            if ( $push && method_exists( $push, 'refresh_host_file' ) ) {
                $push->refresh_host_file();
            }
        }

        public function push_join_service_worker( $scripts )
        {
            $push = ! empty( $this->products ) ? $this->push() : null;

            if ( $push && method_exists( $push, 'join_service_worker' ) ) {
                $push->join_service_worker( $scripts );
            }
        }

        public function site_status_tests( $tests )
        {
            if ( empty( $this->products ) ) {
                return $tests;
            }

            if ( $this->payments_in_use() && get_option( 'wordplus_payments_update' ) && $this->payments() && method_exists( $this->payments()->store(), 'tables' ) ) {
                $tests = $this->payments()->store()->tables()->health_tests( $tests );
            }

            $pwa = $this->pwa();

            return $pwa && method_exists( $pwa, 'site_status_tests' ) ? $pwa->site_status_tests( $tests ) : $tests;
        }

        public function push_deleted_user( $user_id )
        {
            if ( $this->push() ) {
                $this->push()->store()->remove_user( (int) $user_id );
            }

            if ( $this->app() ) {
                $this->app()->sign_out_user( (int) $user_id, 'user' );
            }

            if ( $this->phones_in_use() ) {
                $this->phones()->remove_user( (int) $user_id );
            }
        }

        public function push_taken_over( $user_id )
        {
            if ( ! $this->push() ) {
                return;
            }

            $store = $this->push()->store();
            $store->remove_user( (int) $user_id );

            if ( '' !== (string) $store->managed_by() ) {
                require_once $this->path( 'src/class-push-table.php' );
                ( new WordPlus_SDK_Push_Table() )->remove_user( (int) $user_id );
            }
        }

        public static function code_mark( $user_id, $code )
        {
            $user  = get_userdata( (int) $user_id );
            $token = (int) get_current_user_id() === (int) $user_id ? (string) wp_get_session_token() : '';

            return array(
                'pass'    => $user ? self::password_mark( $user->ID, $user->user_pass ) : '',
                'session' => '' === $token ? '' : base64_encode( self::code_pad( $token, $code ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
            );
        }

        public static function code_holds( $kept, $user_id, $code, $now = false )
        {
            $user = is_array( $kept ) && is_string( $kept['pass'] ?? null ) && '' !== $kept['pass'] && is_string( $kept['session'] ?? null ) ? get_userdata( (int) $user_id ) : false;

            if ( ! $user || ! hash_equals( self::password_mark( $user->ID, $now ? self::password_now( $user->ID ) : $user->user_pass ), $kept['pass'] ) ) {
                return false;
            }

            if ( '' === $kept['session'] ) {
                return true;
            }

            $token = self::code_pad( (string) base64_decode( $kept['session'], true ), $code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

            $now && wp_cache_delete( (int) $user->ID, 'user_meta' );

            return '' !== $token && WP_Session_Tokens::get_instance( (int) $user->ID )->verify( $token );
        }

        public static function signed_in_now()
        {
            $user     = wp_get_current_user();
            $id       = (int) $user->ID;
            $token    = (string) wp_get_session_token();
            $sessions = '' === $token ? null : WP_Session_Tokens::get_instance( $id );

            $had = $sessions && $sessions->verify( $token );

            if ( self::password_now( $id ) !== (string) $user->user_pass ) {
                return false;
            }

            if ( ! $had ) {
                return true;
            }

            wp_cache_delete( $id, 'user_meta' );

            return $sessions->verify( $token );
        }

        private static function password_now( $user_id )
        {
            global $wpdb;

            return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT user_pass FROM %i WHERE ID = %d', $wpdb->users, (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        private static function password_mark( $user_id, $password )
        {
            return substr( hash_hmac( 'sha256', 'wordplus-code|' . (int) $user_id . '|' . $password, wp_salt( 'auth' ) ), 0, 32 );
        }

        private static function code_pad( $text, $code )
        {
            return $text ^ hash( 'sha512', 'wordplus-code|' . $code, true );
        }

        public function app_builder( $product = '' )
        {
            if ( ! $this->has_part( 'app-builder' ) ) {
                return null;
            }
            require_once $this->path( 'src/class-app-builder.php' );
            return method_exists( 'WordPlus_SDK_App_Builder', 'of' ) ? WordPlus_SDK_App_Builder::of( $this, $product ) : new WordPlus_SDK_App_Builder( $this );
        }

        public function phones()
        {
            if ( null === $this->phones && $this->has_part( 'phones' ) ) {
                require_once $this->path( 'src/class-phones.php' );
                $this->phones = new WordPlus_SDK_Phones( $this );
            }

            return $this->phones;
        }

        private function phones_in_use()
        {
            return (int) get_option( 'wordplus_phones_db', 0 ) >= 1 && null !== $this->phones();
        }

        public function phones_logged_out( $user_id = 0 )
        {
            if ( isset( $_COOKIE['wordplus_phone'] ) && $this->phones() ) {
                $this->phones()->logged_out( (int) $user_id );
            }
        }

        public function phones_query_vars( $vars )
        {
            $vars[] = 'wordplus-phone-signin';

            return $vars;
        }

        public function phones_maybe_signin( $wp )
        {
            $vars = is_object( $wp ) ? (array) $wp->query_vars : array();

            if ( ( ! empty( $vars['wordplus-phone-signin'] ) || isset( $_COOKIE['wordplus_phone_signin'] ) ) && $this->phones() && $this->phones()->offered() ) {
                $this->phones()->signin()->maybe_serve( $wp );
            }
        }

        public function phones_association()
        {
            $uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

            if ( ! preg_match( '#apple-app-site-association|/\.well-known/assetlinks\.json#', $uri ) || ! $this->phones() || ! $this->phones()->offered() ) {
                return;
            }

            require_once $this->path( 'src/class-phones-signin.php' );
            require_once $this->path( 'src/class-phones-links.php' );

            if ( WordPlus_SDK_Phones_Links::asked() ) {
                $this->phones()->links()->serve();
            }
        }

        public function run_phones_clean()
        {
            if ( $this->phones_in_use() ) {
                $this->phones()->clean_up();
            }
        }

        public function phones_exporters( $exporters )
        {
            return $this->phones_in_use() ? $this->phones()->exporters( $exporters ) : $exporters;
        }

        public function phones_erasers( $erasers )
        {
            return $this->phones_in_use() ? $this->phones()->erasers( $erasers ) : $erasers;
        }

        public function app()
        {
            if ( null === $this->app && $this->has_part( 'app' ) ) {
                require_once $this->path( 'src/class-app.php' );
                $this->app = new WordPlus_SDK_App( $this );
            }

            return $this->app;
        }

        public function app_serves( $slug = '' )
        {
            $app = $this->app();

            return null !== $app && ( ! method_exists( $app, 'serves' ) || $app->serves( $slug ) );
        }

        public function app_user( $user_id )
        {
            if ( ! isset( $_SERVER['HTTP_X_WORDPLUS_APP'] ) || ! $this->app() ) {
                return $user_id;
            }

            return $this->app()->user( $user_id );
        }

        public function app_query_vars( $vars )
        {
            $vars[] = 'wordplus-app-signin';
            $vars[] = 'wordplus-app-session';

            return $vars;
        }

        public function maybe_serve_app( $wp )
        {
            $vars = is_object( $wp ) ? (array) $wp->query_vars : array();

            if ( ( ! empty( $vars['wordplus-app-signin'] ) || ! empty( $vars['wordplus-app-session'] ) || isset( $_COOKIE['wordplus_app_signin'] ) ) && $this->app_serves() ) {
                $this->app()->maybe_serve( $wp );
            }
        }

        public function app_password_reset( $user )
        {
            if ( is_object( $user ) && $this->app() ) {
                $this->app()->sign_out_user( (int) $user->ID, 'password' );
            }

            if ( is_object( $user ) && $this->phones_in_use() ) {
                $this->phones()->password_changed( (int) $user->ID );
            }
        }

        public function app_profile_update( $user_id, $old = null )
        {
            $user    = is_object( $old ) ? get_userdata( (int) $user_id ) : false;
            $changed = $user && (string) ( $old->user_pass ?? '' ) !== (string) ( $user->user_pass ?? '' );

            if ( $changed && $this->app() ) {
                $this->app()->sign_out_user( (int) $user_id, 'password' );
            }

            if ( $changed && $this->phones_in_use() ) {
                $this->phones()->password_changed( (int) $user_id );
            }
        }

        public function phones_password_set( $password, $user_id = 0, $old = null )
        {
            if ( (int) $user_id <= 0 || ! $this->phones_in_use() ) {
                return;
            }

            if ( is_object( $old ) && ! empty( $old->user_pass ) && function_exists( 'wp_check_password' ) && wp_check_password( (string) $password, (string) $old->user_pass, (int) $user_id ) ) {
                return;
            }

            $this->phones()->password_changed( (int) $user_id );
        }

        public function phones_cookie_life( $life, $user_id = 0, $remember = false )
        {
            if ( ! $remember || ! $this->phones_in_use() ) {
                return $life;
            }

            require_once $this->path( 'src/class-phones-login.php' );

            return WordPlus_SDK_Phones_Login::cookie_life( $life, $user_id, $remember );
        }

        public function load_updaters()
        {
            foreach ( $this->products as $product ) {
                $product->updater();
            }
        }
    }
}
