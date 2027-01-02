<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Hooks' ) ):

    class Better_Messages_Hooks
    {

        private $held_word = '';

        private $refused_word = null;

        public static function instance()
        {

            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Hooks();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'admin_init',     array( $this, 'update_db_if_needed' ) );
            add_action( 'upgrader_process_complete', array( $this, 'after_plugin_update' ), 10, 2 );

            add_filter( 'cron_schedules', array( $this, 'cron_intervals' ) );

            add_action('pre_get_posts', array($this, 'exclude_attachments_global'), PHP_INT_MAX );

            add_filter('rest_attachment_query', array($this, 'exclude_attachments_rest'));

            if( Better_Messages()->settings['attachmentsHide'] === '1' ) {
                add_action('ajax_query_attachments_args', array($this, 'exclude_attachments'), PHP_INT_MAX );
            }

            add_action( 'wp_head', array( $this, 'themes_adaptation' ) );

            if( Better_Messages()->settings['chatPage'] !== '0' || (int) Better_Messages()->settings['guestChatPage'] > 0 ){
                add_filter( 'the_content', array( $this, 'chat_page' ), 12 );
                add_action( 'awb_remove_third_party_the_content_changes', array( $this, 'pause_chat_page_for_avada_section' ) );
                add_action( 'awb_readd_third_party_the_content_changes', array( $this, 'resume_chat_page_after_avada_section' ) );
            }

            add_action( 'admin_notices', array( $this, 'admin_notice') );
            add_action( 'in_admin_header', array( $this, 'hide_admin_notices_on_bm_pages' ) );

            add_action( 'template_redirect', array($this, 'catch_fast_thread'), 0 );

            if( Better_Messages()->settings['friendsMode'] == '1' && function_exists('friends_check_friendship') ) {
                add_filter( 'better_messages_can_send_message', array( $this, 'disable_non_friends_reply' ), 10, 3);
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_start_thread_for_non_friends' ), 10, 2 );
            }

            if( Better_Messages()->settings['allowUsersRestictNewThreads'] === '1' ){
                add_filter( 'better_messages_before_new_thread', array( $this, 'disable_start_thread_if_user_restricted' ), 9, 2);
            }

            add_filter( 'better_messages_can_send_message', array( $this, 'disable_archived_reply' ), 10, 3);

            if( Better_Messages()->functions->role_list_active( 'restrictNewReplies' ) ) {
                add_filter( 'better_messages_can_send_message', array( $this, 'disable_message_for_blocked_restricted_role' ), 10, 3);
            }

            if( Better_Messages()->functions->role_list_active( 'restrictNewThreads' ) ) {
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_thread_for_blocked_restricted_role' ), 10, 2);

                if( Better_Messages()->settings['restrictNewThreadsRemoveNewThreadButton'] === '1' ){
                    add_filter('bp_better_messages_script_variable', array( $this, 'disable_new_thread_button_if_needed' ), 10, 1 );
                }
            }

            if( Better_Messages()->functions->role_list_active( 'restrictViewMessages' ) ) {
                add_filter( 'bp_better_messages_after_format_message', array( $this, 'hide_message_for_restricted_role' ), 10, 4 );
                add_filter( 'better_messages_rest_message_meta', array( $this, 'hide_text_meta_for_restricted_role' ), 100, 4 );
                add_filter( 'bp_better_messages_fast', array( $this, 'disable_fast_mode' ), 10, 1 );
            }

            if( Better_Messages()->functions->role_list_active( 'restrictVoiceMessages' ) || Better_Messages()->functions->role_list_active( 'restrictVideoMessages' ) ) {
                add_action( 'better_messages_before_message_send', array( $this, 'disable_restricted_voice_video_messages' ), 10, 2 );
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_restricted_voice_video_messages' ), 10, 2 );
                add_filter( 'bp_better_messages_script_variable', array( $this, 'restricted_voice_video_script_variables' ), 10, 1 );
            }

            if(
                Better_Messages()->settings['restrictRoleType'] === 'allow' &&
                isset(Better_Messages()->settings['restrictRoleBlock'])
                && is_array(Better_Messages()->settings['restrictRoleBlock'])
                && count(Better_Messages()->settings['restrictRoleBlock']) > 0
            ) {
                add_filter( 'better_messages_can_send_message',          array( $this, 'disable_replied_role_to_role_block' ), 10, 3 );
                add_filter( 'better_messages_before_new_thread',         array( $this, 'disable_start_thread_role_to_role_block' ), 10, 2 );
                add_filter( 'better_messages_search_user_sql_condition', array( $this, 'role_to_role_block_search_user_sql_condition'), 10, 4 );
            }


            if(  Better_Messages()->settings['restrictRoleType'] === 'disallow' ){
                add_filter( 'better_messages_can_send_message',          array( $this, 'disable_replied_role_to_role_allow' ), 10, 3 );
                add_filter( 'better_messages_before_new_thread',         array( $this, 'disable_start_thread_role_to_role_allow' ), 10, 2 );
                add_filter( 'better_messages_search_user_sql_condition', array( $this, 'role_to_role_allow_search_user_sql_condition'), 10, 4 );

                if( Better_Messages()->settings['restrictNewThreadsRemoveNewThreadButton'] === '1' ){
                    $this->disable_new_thread_button_if_disallowed();
                }
            }

            if( Better_Messages()->settings['singleThreadMode'] == '1' ) {
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_start_thread_if_thread_exist' ), 10, 2 );
            }

            if( Better_Messages()->settings['disableGroupThreads'] == '1' ) {
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_group_threads' ), 10, 2 );
            }

            if( (int) Better_Messages()->settings['maxParticipants'] > 0 ) {
                add_action( 'better_messages_before_new_thread', array( $this, 'limit_new_thread_participants' ), 10, 2 );
            }

            if( Better_Messages()->settings['mechanism'] == 'websocket' && Better_Messages()->settings['messagesStatus'] == '0'){
                add_action( 'wp_head', array( $this, 'disableStatuses'), 1 );
                add_action( 'bm_app_head', array( $this, 'disableStatuses' ) );
            }

            add_action( 'template_redirect', array( $this, 'update_last_activity' ) );

            add_action('wp_enqueue_scripts', array( $this, 'inbox_counter_javascript' ) );
            add_filter('messages_thread_get_inbox_count', array( $this, 'replace_unread_count' ), 10, 2 );

            add_action( 'wp_footer', array( $this, 'mobile_popup_button') );
            add_action( 'fluent_community/portal_footer', array( $this, 'mobile_popup_button') );

            add_action('wp_head', array( $this, 'beehive_theme_integration' ), 100 );
            add_action('wp_head', array( $this, 'max_height_css' ), 100 );
            add_filter( 'update_user_metadata', array( $this, 'override_last_activity' ), 1, 5 );

            if( defined('PMPROBP_DIR') && function_exists('pmpro_bp_user_can') ){
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_thread_for_pmpro_restricted_role' ), 10, 2);
                add_filter( 'better_messages_can_send_message', array( $this, 'disable_messages_for_pmpro_restricted_role' ), 10, 3);
            }


            add_action('admin_head', array($this, 'hide_admin_counter' ) );

            add_filter( 'bp_messages_allowed_tags', array($this, 'allow_additional_tags'), 10, 1 );

            add_filter( 'better_messages_can_send_message', array( $this, 'disable_message_to_deleted_users' ), 10, 3);

            if( class_exists('AsgarosForum') ){
                add_action('asgarosforum_custom_profile_menu',        array( $this, 'asragaros_profile_link'));
                if( apply_filters('asgarosforum_filter_show_header', true) ){
                    add_action('asgarosforum_content_header', array( $this, 'asragaros_profile_messages'));
                } else {
                    add_action('asgarosforum_profile_custom_content_top', array( $this, 'asragaros_profile_messages'));
                }

                add_action('asgarosforum_after_post_author', array( $this, 'asragaros_thread_view'), 10, 2);
            }

            if( class_exists('bbPress') ){
                if( Better_Messages()->settings['bbPressAuthorDetailsLink'] === '1' ) {
                    add_action('bbp_theme_after_reply_author_details', array($this, 'pm_link_bbpress'));
                }
            }

            if( Better_Messages()->settings['allowMuteThreads'] === '1' ) {
                add_filter('bp_email_validate', array($this, 'mute_thread_remove_standard_email'), 10, 2);
                add_action('bp_notification_after_save', array( $this, 'mute_thread_delete_notification'), 10, 1 );
            }

            if( Better_Messages()->settings['rateLimitNewThread'] > 0 ){
                add_action( 'better_messages_before_new_thread',  array( $this, 'new_thread_rate_limit' ), 10, 2 );
                add_action( 'bp_better_messages_new_thread_created', array( $this, 'new_thread_record_last_thread_time' ), 10, 2 );
            }

            add_action( 'better_messages_before_message_send',  array( $this, 'new_replies_rate_limit' ), 10, 2 );
            add_filter( 'better_messages_can_send_message', array( $this, 'disable_message_for_new_replies_rate_limited' ), 10, 3 );
            add_action( 'better_messages_message_sent', array( $this, 'release_rate_limit_locks' ), 1 );
            add_action( 'better_messages_message_pending', array( $this, 'release_rate_limit_locks' ), 1 );

            if( Better_Messages()->settings['enableReplies'] === '1' ) {
                add_filter('bp_better_messages_after_format_message', array($this, 'reply_message_formatting'), 101, 4);
            }

            if( $this->bad_words_enabled() ){
                add_action( 'better_messages_before_new_thread',  array( $this, 'disable_new_thread_with_bad_word' ), 10, 2 );
                add_action( 'better_messages_before_message_send', array( $this, 'disable_reply_with_bad_word' ), 10, 2 );
                add_action( 'better_messages_before_message_edit', array( $this, 'disable_edit_with_bad_word' ), 10, 2 );
                add_action( 'better_messages_before_subject_change', array( $this, 'disable_subject_with_bad_word' ), 10, 2 );
                add_action( 'better_messages_message_pending', array( $this, 'mark_held_word' ), 6, 1 );
            }

            if( class_exists('WooCommerce') && Better_Messages()->settings['chatPage'] === 'woocommerce' ) {
                add_action( 'init', array( $this, 'woocommerce_add_messages_endpoint' ) );
                add_filter( 'query_vars', array( $this, 'woocommerce_messages_query_vars' ), 0 );

                $slug = Better_Messages()->settings['wooCommerceMessagesSlug'];
                add_filter( 'woocommerce_account_menu_items', array( $this, 'woocommerce_add_messages_link_my_account' ) );
                add_action( 'woocommerce_account_' . $slug . '_endpoint', array( $this, 'woocommerce_messages_content' ) );
            }

            if( defined('ultimatemember_version') ){
                require_once Better_Messages()->path . 'addons/ultimate-member.php';
                Better_Messages_Ultimate_Member::instance();
            }

            if( Better_Messages()->settings['allowUsersBlock'] === '1' ) {
                require_once Better_Messages()->path . 'addons/users-block.php';
                Better_Messages_Block_Users::instance();
            }

            if( Better_Messages()->settings['allowReports'] === '1' ) {
                require_once Better_Messages()->path . 'addons/user-reports/user-reports.php';
                Better_Messages_User_Reports::instance();
            }

            if( Better_Messages()->settings['enableReactions'] === '1' ) {
                Better_Messages_Reactions::instance();
            }

            if( Better_Messages()->settings['pinnedThreads'] === '1' ) {
                require_once Better_Messages()->path . 'addons/pinned-conversations.php';
                Better_Messages_Pinned_Conversations::instance();
            }


            require_once Better_Messages()->path . 'addons/points/points.php';
            Better_Messages_Points();

            if( defined( 'WORDPLUS_PAYMENTS_PLUGIN_FILE' ) ) {
                require_once Better_Messages()->path . 'addons/points/wallet-facts.php';
                Better_Messages_Wallet_Facts::instance();
                require_once Better_Messages()->path . 'addons/points/wallet-rewards.php';
                Better_Messages_Wallet_Rewards::instance();
            }

            if( Better_Messages()->settings['pinnedMessages'] === '1' ) {
                require_once Better_Messages()->path . 'addons/pinned-message.php';
                Better_Messages_Pinned_Message::instance();
            }

            if( class_exists( 'PeepSo' ) ) {
                require_once Better_Messages()->path . 'addons/peepso.php';
                Better_Messages_Peepso::instance();
            }

            if( class_exists( 'BP_Toolkit' ) || class_exists( 'BPTK_Block' ) ) {
                require_once Better_Messages()->path . 'addons/bp-toolkit.php';
                Better_Messages_BP_Toolkit::instance();
            }

            if( class_exists('WP_User_Manager') ){
                require_once Better_Messages()->path . 'addons/wp-user-manager.php';
                Better_Messages_WP_User_Manager::instance();
            }

            if( class_exists('WP_Job_Manager') ){
                require_once Better_Messages()->path . 'addons/wp-job-manager.php';
                Better_Messages_WP_Job_Manager::instance();
            }

            if( defined('PROGRID_PLUGIN_VERSION') ){
                require_once Better_Messages()->path . 'addons/profile-grid.php';
                Better_Messages_Profile_Grid::instance();

                require_once Better_Messages()->path . 'addons/profile-grid-groups.php';
                Better_Messages_Profile_Grid_Groups::instance();

                require_once Better_Messages()->path . 'addons/profile-grid-friends.php';
                Better_Messages_Profile_Grid_Friends::instance();
            }

            if( defined('USERSWP_VERSION') ){
                require_once Better_Messages()->path . 'addons/userswp.php';
                Better_Messages_UsersWP::instance();
            }

            if( defined('WPFORO_VERSION') ){
                require_once Better_Messages()->path . 'addons/wpforo.php';
                Better_Messages_wpForo::instance();
            }

            if( defined('WEGLOT_VERSION') ){
                require_once Better_Messages()->path . 'addons/weglot.php';
                Better_Messages_Weglot::instance();
            }

            if( defined('GTRANSLATE_VERSION') ){
                require_once Better_Messages()->path . 'addons/gtranslate.php';
                Better_Messages_GTranslate::instance();
            }

            if( class_exists( 'WooCommerce' ) ){
                require_once Better_Messages()->path . 'addons/woocommerce.php';
                Better_Messages_WooCommerce::instance();
            }

            if( class_exists( 'WooCommerce' ) && class_exists('WeDevs_Dokan') ){
                require_once Better_Messages()->path . 'addons/dokan.php';
                Better_Messages_Dokan::instance();
            }

            if( defined('MULTIVENDORX_PLUGIN_VERSION') && version_compare( MULTIVENDORX_PLUGIN_VERSION, '5.0.0', '>=' ) ){
                require_once Better_Messages()->path . 'addons/multi-vendor-x-v5/multi-vendor-x-v5.php';
                Better_Messages_MultiVendorX_V5::instance();
            } elseif( defined('MVX_PLUGIN_VERSION') ){
                require_once Better_Messages()->path . 'addons/multi-vendor-x.php';
                Better_Messages_MultiVendorX::instance();
            }

            if( class_exists( 'WooCommerce' ) && function_exists('wcvendors_run') ){
                require_once Better_Messages()->path . 'addons/wc-vendors.php';
                Better_Messages_WC_Vendors::instance();
            }

            if( class_exists( 'WooCommerce' ) && class_exists('WCFM') ){
                require_once Better_Messages()->path . 'addons/wcfm.php';
                Better_Messages_WCFM::instance();
            }

            if( function_exists('hivepress') ){
                require_once Better_Messages()->path . 'addons/hivepress.php';
                Better_Messages_HivePress::instance();
            }

            if( defined('ATBDP_VERSION') ){
                require_once Better_Messages()->path . 'addons/directorist.php';
                Better_Messages_Directorist::instance();
            }

            if( defined('RTCL_VERSION') || function_exists('rtcl') ){
                require_once Better_Messages()->path . 'addons/classified-listing.php';
                Better_Messages_Classified_Listing::instance();
            }

            if( defined('GEODIRECTORY_VERSION') ){
                require_once Better_Messages()->path . 'addons/geodirectory.php';
                Better_Messages_GeoDirectory::instance();
            }

            if( defined('STM_LISTINGS_V') ){
                require_once Better_Messages()->path . 'addons/motors/motors.php';
                Better_Messages_Motors::instance();
            }

            add_action( 'after_setup_theme', array( $this, 'load_houzez_addon' ), 20 );
            add_action( 'after_setup_theme', array( $this, 'load_realhomes_addon' ), 20 );

            if( class_exists('LearnPress') ){
                require_once Better_Messages()->path . 'addons/learnpress.php';
                Better_Messages_LearnPress::instance();
            }

            if( defined('TUTOR_VERSION') ){
                require_once Better_Messages()->path . 'addons/tutorlms.php';
                Better_Messages_TutorLMS::instance();
            }

            if( defined('AMELIA_VERSION') || defined('LATEPOINT_VERSION') || defined('FLUENT_BOOKING_VERSION') || defined('SSA_PLUGIN_BASENAME') || has_filter('wordplus_booking_sources') ){
                require_once Better_Messages()->path . 'addons/bookings.php';
                Better_Messages_Bookings::instance();

                if( Better_Messages()->settings['bookingsWordPlus'] === '1' && Better_Messages()->settings['bookingsWordPlusBook'] === '1' ){
                    require_once Better_Messages()->path . 'addons/bookings-button.php';
                    Better_Messages_Bookings_Button::instance();
                }
            }

            if( defined('LEARNDASH_VERSION') ){
                require_once Better_Messages()->path . 'addons/learndash.php';
                Better_Messages_LearnDash::instance();
            }

            if( defined('STM_LMS_VERSION') ){
                require_once Better_Messages()->path . 'addons/masterstudy.php';
                Better_Messages_MasterStudy::instance();
            }

            add_action('init', array( $this, 'flush_rewrite_rules' ), PHP_INT_MAX );

            add_action( 'better_messages_thread_updated', array( $this, 'thread_updated' ), 10, 1 );

            if( function_exists('buddypress') && apply_filters( 'better_messages_replace_buddypress', true ) ) {
                require_once Better_Messages()->path . 'addons/buddypress.php';
                Better_Messages_BuddyPress::instance();
            }

            if( defined('BP_PLATFORM_VERSION') && apply_filters( 'better_messages_replace_buddyboss', true ) ) {
                require_once Better_Messages()->path . 'addons/buddyboss.php';
                Better_Messages_BuddyBoss::instance();
            }

            if( defined('ONESIGNAL_PLUGIN_URL') && apply_filters( 'better_messages_onesignal_integration', true ) ) {
                require_once Better_Messages()->path . 'addons/onesignal.php';
                Better_Messages_OneSignal::instance();
            }

            if( defined('FLUENT_NOTIFY_PLUGIN_VERSION') && apply_filters( 'better_messages_fluent_notify_integration', true ) ) {
                require_once Better_Messages()->path . 'addons/fluent-notify.php';
                Better_Messages_Fluent_Notify::instance();
            }

            if( defined('FLUENT_COMMUNITY_PLUGIN_VERSION') ){
                require_once Better_Messages()->path . 'addons/fluent-community/fluent-community.php';
                Better_Messages_Fluent_Community::instance();
            }

            if( function_exists('Poly_Community') ){
                require_once Better_Messages()->path . 'addons/poly-community/poly-community.php';
                Better_Messages_Poly_Community::instance();
            }

            if( defined('SUREDASHBOARD_VER') ){
                require_once Better_Messages()->path . 'addons/suredash.php';
                Better_Messages_SureDash::instance();
            }

            if( class_exists('DaftPlug\Progressify\Plugin') || defined('PROGRESSIFY_VERSION') ){
                require_once Better_Messages()->path . 'addons/progressify.php';
                Better_Messages_Progressify::instance();
            }

            add_action('template_redirect', array( $this, 'redirect_to_messages'), 0 );

            if( Better_Messages()->settings['redirectUnlogged'] === '1' ){
                add_filter( 'template_redirect', array( $this, 'redirect_unlogged') );
            }

            if( Better_Messages()->settings['enableReplies'] === '1' ){
                add_filter( 'better_messages_rest_message_meta', array( $this, 'reply_message_meta'), 10, 4 );
            }

            if( Better_Messages()->settings['enableForwardMessages'] === '1' ){
                add_filter( 'better_messages_rest_message_meta', array( $this, 'forward_message_meta'), 10, 4 );
            }

            if( function_exists('jet_engine') ){
                require_once Better_Messages()->path . 'addons/jet-engine.php';
                Better_Messages_Jet_Engine::instance();
            }

            add_filter('bp_better_messages_script_variable', array( $this, 'script_variables'), 10, 1 );

            add_filter( 'better_messages_message_content_before_save', [ Better_Messages()->functions, 'messages_filter_kses' ], 1 );

            add_action( 'deleted_user', array( $this, 'wp_on_deleted_user' ), 10, 3 );
            add_action( 'better_messages_on_deleted_user', array( $this, 'bm_on_deleted_user'), 10, 1 );
            add_action( 'admin_init', array( $this, 'schedule_deleted_senders_unread' ) );
            add_action( 'better_messages_deleted_senders_unread', array( $this, 'clear_unread_of_deleted_senders' ) );

            add_filter('bp_better_messages_after_format_message', array($this, 'system_message_formatting'), 101, 4);
            add_filter('better_messages_rest_message_meta', array($this, 'system_message_meta'), 10, 4);
        }

        public function load_houzez_addon()
        {
            if( ! defined('HOUZEZ_THEME_VERSION') ) return;
            require_once Better_Messages()->path . 'addons/houzez.php';
            if( class_exists('Better_Messages_Houzez') ){
                Better_Messages_Houzez::instance();
            }
        }

        public function load_realhomes_addon()
        {
            if( ! defined('RH_TEXT_DOMAIN') ) return;
            require_once Better_Messages()->path . 'addons/realhomes.php';
            if( class_exists('Better_Messages_RealHomes') ){
                Better_Messages_RealHomes::instance();
            }
        }

        public function system_message_formatting( $message, $message_id, $context, $user_id )
        {
            if ( ! is_string($message) || strpos($message, '<!-- BM-SYSTEM-MESSAGE:') !== 0 ) return $message;

            if ( $context === 'stack' ) return $message;

            preg_match('/<!-- BM-SYSTEM-MESSAGE:(\w+)/', $message, $matches);
            $type = isset($matches[1]) ? $matches[1] : '';

            switch ( $type ) {
                case 'e2e_pending':
                    return __('Encrypted conversation created', 'bp-better-messages');
                case 'user_joined':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $name = is_array($data) && isset($data['user_name']) ? $data['user_name'] : __('A user', 'bp-better-messages');
                    return Better_Messages_System_Messages::is_presence_line( $data )
                        ? sprintf(__('%s entered the room', 'bp-better-messages'), $name)
                        : sprintf(__('%s joined the conversation', 'bp-better-messages'), $name);
                case 'user_left':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $name = is_array($data) && isset($data['user_name']) ? $data['user_name'] : __('A user', 'bp-better-messages');
                    return Better_Messages_System_Messages::is_presence_line( $data )
                        ? sprintf(__('%s left the room', 'bp-better-messages'), $name)
                        : sprintf(__('%s left the conversation', 'bp-better-messages'), $name);
                case 'subject_changed':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $name = is_array($data) && isset($data['user_name']) && $data['user_name'] !== '' ? $data['user_name'] : __('A user', 'bp-better-messages');
                    $subject = is_array($data) && isset($data['new_subject']) ? $data['new_subject'] : '';
                    return sprintf(__('%1$s changed the subject to "%2$s"', 'bp-better-messages'), $name, $subject);
                case 'image_changed':
                    return __('Conversation image was changed', 'bp-better-messages');
                case 'call_started':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $name = is_array($data) && ! empty($data['user_name']) ? $data['user_name'] : __('A user', 'bp-better-messages');
                    $call_type = is_array($data) && isset($data['call_type']) ? $data['call_type'] : 'video';
                    return $call_type === 'audio'
                        ? sprintf(__('%s started an audio call', 'bp-better-messages'), $name)
                        : sprintf(__('%s started a video call', 'bp-better-messages'), $name);
                case 'call_recording':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $title   = is_array($data) && isset($data['type']) && 'audio' === $data['type'] ? _x('Audio call recording', 'Call recording', 'bp-better-messages') : _x('Video call recording', 'Call recording', 'bp-better-messages');
                    $seconds = is_array($data) && isset($data['seconds']) ? max( 0, (int) $data['seconds'] ) : 0;
                    if ( $seconds === 0 ) {
                        return $title;
                    }
                    $length = $seconds >= 3600 ? sprintf( '%d:%02d:%02d', intdiv( $seconds, 3600 ), intdiv( $seconds % 3600, 60 ), $seconds % 60 ) : sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
                    return $title . ' · ' . $length;
                case 'call_recording_started':
                case 'call_recording_stopped':
                    $data = Better_Messages()->functions->get_message_meta($message_id, 'system_data', true);
                    $name = is_array($data) && ! empty($data['user_name']) ? wp_strip_all_tags($data['user_name']) : '';
                    if ( $type === 'call_recording_started' ) {
                        return sprintf(_x('%s started recording', 'Call recording', 'bp-better-messages'), $name !== '' ? $name : __('A user', 'bp-better-messages'));
                    }
                    return $name !== '' ? sprintf(_x('%s stopped recording', 'Call recording', 'bp-better-messages'), $name) : _x('Recording stopped', 'Call recording', 'bp-better-messages');
                case 'user_kicked':
                case 'user_muted':
                case 'user_banned':
                    return Better_Messages()->system_messages->moderation_text($type, Better_Messages()->functions->get_message_meta($message_id, 'system_data', true));
                default:
                    return (string) apply_filters( 'better_messages_system_message_text', '', $type, Better_Messages()->functions->get_message_meta($message_id, 'system_data', true) );
            }
        }

        public function system_message_meta( $meta, $message_id, $thread_id, $message_content )
        {
            if ( ! is_string($message_content) || strpos($message_content, '<!-- BM-SYSTEM-MESSAGE:') !== 0 ) return $meta;

            if ( preg_match( '/<!-- BM-SYSTEM-MESSAGE:(\w+)/', $message_content, $matches ) ) {
                $meta['systemType'] = $matches[1];
            }

            $system_data = Better_Messages()->functions->get_message_meta( $message_id, 'system_data', true );
            if ( $system_data && is_array($system_data) ) {
                $meta['systemData'] = $system_data;
            }

            $broadcast_alert = (int) Better_Messages()->functions->get_message_meta( $message_id, 'broadcast_alert', true );
            if ( $broadcast_alert !== 0 ) {
                $meta['broadcastAlert'] = $broadcast_alert;
            }

            return $meta;
        }

        public function wp_on_deleted_user( $user_id, $reassign = null, $user = null ){
            if( ! wp_get_scheduled_event( 'better_messages_on_deleted_user', [ $user_id ] ) ){
                wp_schedule_single_event( time(), 'better_messages_on_deleted_user', [ $user_id ] );
            }
        }

        public function clear_unread_of_sender( $sender_id ){
            global $wpdb;

            $sender_id = (int) $sender_id;
            if( $sender_id === 0 ) return 0;

            $rows = $wpdb->get_results( $wpdb->prepare( "
                SELECT `recipients`.`thread_id`, `recipients`.`user_id`, `recipients`.`unread_count`, COUNT(`messages`.`id`) as `unread_from_sender`
                FROM `" . bm_get_table('recipients') . "` `recipients`
                INNER JOIN `" . bm_get_table('messages') . "` `messages`
                    ON `messages`.`thread_id` = `recipients`.`thread_id`
                    AND `messages`.`sender_id` = %d
                    AND `messages`.`date_sent` > `recipients`.`last_read`
                    AND `messages`.`is_pending` = 0
                WHERE `recipients`.`unread_count` > 0
                AND `recipients`.`user_id` != %d
                GROUP BY `recipients`.`thread_id`, `recipients`.`user_id`, `recipients`.`unread_count`", $sender_id, $sender_id ) );

            $by_thread = [];

            foreach( $rows as $row ){
                $by_thread[ (int) $row->thread_id ][ (int) $row->user_id ] = max( 0, (int) $row->unread_count - (int) $row->unread_from_sender );
            }

            foreach( $by_thread as $thread_id => $counts ){
                if( count( $counts ) <= 100 ){
                    foreach( $counts as $user_id => $unread ){
                        Better_Messages()->functions->set_user_unread_count_for_thread( $user_id, $thread_id, $unread );
                    }
                    continue;
                }

                foreach( array_chunk( $counts, 500, true ) as $chunk ){
                    $cases = '';
                    foreach( $chunk as $user_id => $unread ){
                        $cases .= $wpdb->prepare( ' WHEN %d THEN %d', $user_id, $unread );
                    }

                    $wpdb->query( $wpdb->prepare( "UPDATE `" . bm_get_table('recipients') . "`
                        SET `unread_count` = CASE `user_id`{$cases} ELSE `unread_count` END
                        WHERE `thread_id` = %d
                        AND `user_id` IN (" . implode( ',', array_map( 'intval', array_keys( $chunk ) ) ) . ")", $thread_id ) );
                }

                do_action( 'better_messages_thread_updated', $thread_id );
            }

            return count( $rows );
        }

        public function schedule_deleted_senders_unread(){
            if( get_option( 'better_messages_deleted_senders_unread' ) ) return;
            if( wp_get_scheduled_event( 'better_messages_deleted_senders_unread' ) ) return;
            wp_schedule_single_event( time(), 'better_messages_deleted_senders_unread' );
        }

        public function clear_unread_of_deleted_senders(){
            global $wpdb;
            ignore_user_abort(true);
            set_time_limit(0);

            if( get_option( 'better_messages_deleted_senders_unread' ) ) return;

            $sender_ids = $wpdb->get_col( "
                SELECT `senders`.`sender_id`
                FROM ( SELECT DISTINCT `sender_id` FROM `" . bm_get_table('messages') . "` WHERE `sender_id` > 0 ) `senders`
                LEFT JOIN `{$wpdb->users}` `users` ON `users`.`ID` = `senders`.`sender_id`
                WHERE `users`.`ID` IS NULL" );

            if( ! empty( $wpdb->last_error ) ) return;

            update_option( 'better_messages_deleted_senders_unread', time(), false );

            foreach( $sender_ids as $sender_id ){
                $this->clear_unread_of_sender( (int) $sender_id );
            }
        }

        public function bm_on_deleted_user( $user_id ){
            global $wpdb;
            ignore_user_abort(true);
            set_time_limit(0);

            if( get_userdata( $user_id ) ) return;

            $this->clear_unread_of_sender( $user_id );

            if( Better_Messages()->settings['deleteMessagesOnUserDelete'] !== '1' ) return;

            $messages = $wpdb->get_results( $wpdb->prepare("SELECT id, thread_id FROM `" . bm_get_table('messages') . "` WHERE `sender_id` = %d", $user_id) );

            $thread_ids = [];

            if( count( $messages ) > 0 ) {
                foreach ($messages as $message) {
                    $method = Better_Messages()->moderation->waits_for_review( (int) $message->id ) ? 'delete' : 'replace';
                    Better_Messages()->functions->delete_message($message->id, $message->thread_id, false, $method);
                    $thread_ids[] = $message->thread_id;
                }

                $thread_ids = array_unique($thread_ids);

                foreach ($thread_ids as $thread_id) {
                    do_action('better_messages_thread_updated', $thread_id);
                }
            }
        }

        public function update_db_if_needed(){
            if( current_user_can('manage_options') ) {
                Better_Messages_Rest_Api_DB_Migrate()->install_tables();
                Better_Messages_Rest_Api_DB_Migrate()->migrations();
            }
        }

        public function after_plugin_update( $upgrader, $hook_extra ){
            if( ! is_array( $hook_extra ) ) return;
            if( ! isset( $hook_extra['type'] ) || $hook_extra['type'] !== 'plugin' ) return;

            $plugins = array();

            if( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ){
                $plugins = $hook_extra['plugins'];
            }

            if( isset( $hook_extra['plugin'] ) ){
                $plugins[] = $hook_extra['plugin'];
            }

            if( ! in_array( plugin_basename( Better_Messages()->path . 'bp-better-messages.php' ), $plugins, true ) ) return;

            if( is_object( Better_Messages()->websocket ) && method_exists( Better_Messages()->websocket, 'install_push_workers_script' ) ){
                Better_Messages()->websocket->install_push_workers_script( Better_Messages()->settings );
            }

            $this->flush_third_party_caches();
        }

        public function flush_third_party_caches(){
            if( function_exists( 'rocket_clean_domain' ) ) rocket_clean_domain();
            if( function_exists( 'w3tc_flush_all' ) ) w3tc_flush_all();
            if( function_exists( 'wp_cache_clear_cache' ) ) wp_cache_clear_cache();
            if( function_exists( 'wpfc_clear_all_cache' ) ) wpfc_clear_all_cache( true );
            if( function_exists( 'sg_cachepress_purge_cache' ) ) sg_cachepress_purge_cache();
            if( function_exists( 'breeze_clear_all_cache' ) ) breeze_clear_all_cache();

            if( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ){
                autoptimizeCache::clearall();
            }

            if( class_exists( 'WP_Optimize_Minify_Cache_Functions' ) && method_exists( 'WP_Optimize_Minify_Cache_Functions', 'purge' ) ){
                WP_Optimize_Minify_Cache_Functions::purge();
            }

            if( has_action( 'litespeed_purge_all' ) ) do_action( 'litespeed_purge_all' );

            do_action( 'better_messages_flush_caches' );
        }

        public function get_mobile_popup_bottom(){
            $bottom = Better_Messages_Design::instance()->get_design_var_int( '--bm-mobile-button-bottom' );

            return $bottom > 0 ? $bottom : 20;
        }

        public function css_customizations(){
            $rules = [];

            $rules = apply_filters( 'better_messages_css_customizations', $rules );

            ob_start();

            if( count( $rules ) > 0 ) {
                echo implode('', $rules);
            }

            return ob_get_clean();
        }

        public function script_variables( $script_variables ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            $restrict_map = array(
                array( 'miniMessages',      'restrictViewMiniThreads' ),
                array( 'miniFriends',       'restrictViewMiniFriends' ),
                array( 'miniGroups',        'restrictViewMiniGroups' ),
                array( 'miniAIBots',        'restrictViewMiniAIBots' ),
                array( 'miniChatRooms',     'restrictViewMiniChatRooms' ),
                array( 'miniUsers',         'restrictViewMiniUsers' ),
                array( 'combinedFriends',   'restrictViewSideFriends' ),
                array( 'combinedGroups',    'restrictViewSideGroups' ),
                array( 'combinedAIBots',    'restrictViewSideAIBots' ),
                array( 'combinedChatRooms', 'restrictViewSideChatRooms' ),
                array( 'combinedUsers',     'restrictViewSideUsers' ),
                array( 'mobileFriends',     'restrictViewMobileFriends' ),
                array( 'mobileGroups',      'restrictViewMobileGroups' ),
                array( 'mobileAIBots',      'restrictViewMobileAIBots' ),
                array( 'mobileChatRooms',   'restrictViewMobileChatRooms' ),
                array( 'mobileUsers',       'restrictViewMobileUsers' ),
                array( 'miniCourses',       'restrictViewMiniCourses' ),
                array( 'combinedCourses',   'restrictViewSideCourses' ),
                array( 'mobileCourses',     'restrictViewMobileCourses' ),
            );

            foreach ( $restrict_map as $pair ) {
                list( $var_key, $setting_key ) = $pair;

                if ( ! isset( $script_variables[ $var_key ] ) || $script_variables[ $var_key ] !== '1' ) {
                    continue;
                }

                if ( Better_Messages()->functions->role_list_restricts( $setting_key, $user_id ) ) {
                    $script_variables[ $var_key ] = '0';
                }
            }

            $empty_hide_map = array(
                array(
                    'widgetFriendsHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_friends' ),
                    array( 'miniFriends', 'combinedFriends', 'mobileFriends' ),
                ),
                array(
                    'widgetGroupsHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_groups' ),
                    array( 'miniGroups', 'combinedGroups', 'mobileGroups' ),
                ),
                array(
                    'widgetAIBotsHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_ai_bots' ),
                    array( 'miniAIBots', 'combinedAIBots', 'mobileAIBots' ),
                ),
                array(
                    'widgetChatRoomsHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_chat_rooms' ),
                    array( 'miniChatRooms', 'combinedChatRooms', 'mobileChatRooms' ),
                ),
                array(
                    'widgetUsersHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_users' ),
                    array( 'miniUsers', 'combinedUsers', 'mobileUsers' ),
                ),
                array(
                    'widgetCoursesHideWhenEmpty',
                    array( Better_Messages()->functions, 'user_has_courses' ),
                    array( 'miniCourses', 'combinedCourses', 'mobileCourses' ),
                ),
            );

            foreach ( $empty_hide_map as $entry ) {
                list( $hide_setting_key, $has_any_fn, $affected_vars ) = $entry;

                if ( ! isset( Better_Messages()->settings[ $hide_setting_key ] )
                  || Better_Messages()->settings[ $hide_setting_key ] !== '1' ) {
                    continue;
                }

                $any_var_on = false;
                foreach ( $affected_vars as $v ) {
                    if ( isset( $script_variables[ $v ] ) && $script_variables[ $v ] === '1' ) {
                        $any_var_on = true;
                        break;
                    }
                }
                if ( ! $any_var_on ) continue;

                if ( ! call_user_func( $has_any_fn, $user_id ) ) {
                    foreach ( $affected_vars as $v ) {
                        if ( isset( $script_variables[ $v ] ) ) {
                            $script_variables[ $v ] = '0';
                        }
                    }
                }
            }

            $specific_empty_map = array(
                array(
                    'widgetAIBotsDisplayMode',
                    array( 'specific' => 'widgetAIBotsIds' ),
                    array( 'miniAIBots', 'combinedAIBots', 'mobileAIBots' ),
                ),
                array(
                    'widgetChatRoomsDisplayMode',
                    array( 'specific' => 'widgetChatRoomsIds' ),
                    array( 'miniChatRooms', 'combinedChatRooms', 'mobileChatRooms' ),
                ),
                array(
                    'widgetUsersDisplayMode',
                    array(
                        'roles'    => 'widgetUsersRoles',
                        'specific' => 'widgetUsersIds',
                    ),
                    array( 'miniUsers', 'combinedUsers', 'mobileUsers' ),
                ),
            );

            foreach ( $specific_empty_map as $entry ) {
                list( $mode_key, $mode_to_list_key, $affected_vars ) = $entry;

                $mode = isset( Better_Messages()->settings[ $mode_key ] )
                    ? Better_Messages()->settings[ $mode_key ]
                    : 'all';
                if ( ! isset( $mode_to_list_key[ $mode ] ) ) continue;

                $list_key = $mode_to_list_key[ $mode ];
                $list = isset( Better_Messages()->settings[ $list_key ] ) && is_array( Better_Messages()->settings[ $list_key ] )
                    ? Better_Messages()->settings[ $list_key ]
                    : array();
                if ( ! empty( $list ) ) continue;

                foreach ( $affected_vars as $v ) {
                    if ( isset( $script_variables[ $v ] ) ) {
                        $script_variables[ $v ] = '0';
                    }
                }
            }

            $post_count_map = array(
                array(
                    'bm-ai-chat-bot',
                    array( 'miniAIBots', 'combinedAIBots', 'mobileAIBots' ),
                ),
                array(
                    'bpbm-chat',
                    array( 'miniChatRooms', 'combinedChatRooms', 'mobileChatRooms' ),
                ),
            );

            foreach ( $post_count_map as $entry ) {
                list( $post_type, $affected_vars ) = $entry;

                $any_var_on = false;
                foreach ( $affected_vars as $v ) {
                    if ( isset( $script_variables[ $v ] ) && $script_variables[ $v ] === '1' ) {
                        $any_var_on = true;
                        break;
                    }
                }
                if ( ! $any_var_on ) continue;

                if ( ! post_type_exists( $post_type ) ) {
                    foreach ( $affected_vars as $v ) {
                        if ( isset( $script_variables[ $v ] ) ) {
                            $script_variables[ $v ] = '0';
                        }
                    }
                    continue;
                }

                $any_post = get_posts( array(
                    'post_type'        => $post_type,
                    'post_status'      => 'publish',
                    'posts_per_page'   => 1,
                    'fields'           => 'ids',
                    'no_found_rows'    => true,
                    'suppress_filters' => true,
                ) );

                if ( empty( $any_post ) ) {
                    foreach ( $affected_vars as $v ) {
                        if ( isset( $script_variables[ $v ] ) ) {
                            $script_variables[ $v ] = '0';
                        }
                    }
                }
            }

            return $script_variables;
        }

        public function reply_message_meta( $meta, $message_id, $thread_id, $content ){
            $reply_to = Better_Messages()->functions->get_message_meta( $message_id, 'reply_to', true );

            if( $reply_to ){
                $meta['replyTo'] = (int) $reply_to;
            }

            return $meta;
        }

        public function forward_message_meta( $meta, $message_id, $thread_id, $content ){
            $forwarded_from_message = Better_Messages()->functions->get_message_meta( $message_id, 'forwarded_from_message', true );

            if( $forwarded_from_message ){
                $meta['forwardedFrom'] = (int) $forwarded_from_message;

                $forwarded_from_user = Better_Messages()->functions->get_message_meta( $message_id, 'forwarded_from_user', true );
                if( $forwarded_from_user ){
                    $meta['forwardedFromUser'] = (int) $forwarded_from_user;
                }
            }

            return $meta;
        }

        public function redirect_to_messages(){
            if( isset( $_GET['bm-redirect-to-messages'] ) ) {

                $redirect_url = Better_Messages()->functions->get_user_messages_url(get_current_user_id());

                if ( isset( $_GET['thread-id'] ) ) {
                    $redirect_url = Better_Messages()->functions->member_thread_url( get_current_user_id(), intval($_GET['thread-id']), array( 'scrollToContainer' => '' ), false );
                }

                if ( $redirect_url === '' ) {
                    $redirect_url = home_url( '/' );
                }

                wp_redirect($redirect_url);

                exit;
            }
        }

        public function redirect_unlogged()
        {
            if( Better_Messages()->guests->page_access() ) return;

            $page_id = Better_Messages()->settings['chatPage'];

            if( is_numeric( $page_id ) && (int) $page_id > 0 ) {
                if ( ! is_user_logged_in() && is_page( $page_id ) ) {
                    $link = add_query_arg('redirect', urlencode( get_permalink($page_id) ), apply_filters( 'better_messages_login_url', wp_login_url( add_query_arg([]) ) ) );
                    wp_redirect( $link );
                    exit;
                }
            }
        }

        public function thread_updated( $thread_id ){
            global $wpdb;

            $wpdb->update( bm_get_table('recipients'),
                [ 'last_update' => Better_Messages()->functions->get_microtime() ],
                [ 'thread_id' => $thread_id ],
                ['%d'], ['%d']
            );

            Better_Messages()->hooks->clean_thread_cache( $thread_id );
        }

        public function flush_rewrite_rules(){
            if( ! is_admin() ) return false;

            $is_updated = get_option( 'bp-better-chat-settings-updated', false );

            if( $is_updated ) {
                flush_rewrite_rules( false );
                delete_option( 'bp-better-chat-settings-updated' );
            }
        }

        public function role_to_role_allow_search_user_sql_condition( $sql_array, $user_ids, $search, $user_id )
        {
            if( user_can($user_id, 'manage_options') ){
                return $sql_array;
            }

            global $wpdb;

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( $user_id );

            if( count( $restrict_to ) > 0 ){
                $roles = array_keys( $restrict_to );

                $arguments = [];

                foreach( $roles as $role ){
                    $arguments[] = $wpdb->prepare('%s', $role );
                }

                $sql = "AND `ID` IN(SELECT DISTINCT(user_id) FROM `" . bm_get_table('roles')  . "` WHERE role IN (". implode(',', $arguments ) .") )";

                $sql_array[] = $sql;
            } else {
                $sql_array[] = "AND `ID` IS NULL";
            }

            return $sql_array;
        }

        public function role_to_role_block_search_user_sql_condition( $sql_array, $user_ids, $search, $user_id ){
            if( user_can($user_id, 'manage_options') ){
                return $sql_array;
            }

            global $wpdb;

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( $user_id );

            if( count( $restrict_to ) > 0 ){
                $roles = array_keys( $restrict_to );

                $arguments = [];

                foreach( $roles as $role ){
                    $arguments[] = $wpdb->prepare('%s', $role );
                }

                $sql = "AND `ID` NOT IN(SELECT DISTINCT(user_id) FROM `" . bm_get_table('roles')  . "` WHERE role IN (". implode(',', $arguments ) .") )";

                $sql_array[] = $sql;
            }

            return $sql_array;
        }

        public function disable_start_thread_role_to_role_allow(&$args, &$errors){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( user_can($user_id, 'manage_options') ){
                return null;
            }

            $recipients = $args['recipients'];
            if( ! is_array( $recipients ) ) return false;
            if( count($recipients) === 0 ) return false;

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( Better_Messages()->functions->get_current_user_id() );

            $is_restricted = true;
            $restricted_message = Better_Messages()->settings['restrictRoleMessage'];

            if( count( $restrict_to ) > 0 ) {
                foreach ($recipients as $recipient) {
                    $recipient_roles = Better_Messages()->functions->get_user_roles( $recipient );

                    foreach( $recipient_roles as $recipient_role ){
                        if( isset( $restrict_to[$recipient_role] ) ){
                            $is_restricted = false;
                            $restricted_message = $restrict_to[$recipient_role];
                        }
                    }
                }
            }

            if( $is_restricted ) {
                $errors[] = $restricted_message;
            }

        }

        public function disable_start_thread_role_to_role_block(&$args, &$errors){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( user_can($user_id, 'manage_options') ){
                return null;
            }

            $recipients = $args['recipients'];
            if( ! is_array( $recipients ) ) return false;
            if( count($recipients) === 0 ) return false;

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( Better_Messages()->functions->get_current_user_id() );

            $is_restricted = false;
            $restricted_message = false;

            if( count( $restrict_to ) > 0 ) {
                foreach ($recipients as $recipient) {
                    $recipient_roles = Better_Messages()->functions->get_user_roles( $recipient );

                    foreach( $recipient_roles as $recipient_role ){
                        if( isset( $restrict_to[$recipient_role] ) ){
                            $is_restricted = true;
                            $restricted_message = $restrict_to[$recipient_role];
                        }
                    }
                }
            }

            if( $is_restricted ) {
                $errors[] = $restricted_message;
            }

        }

        public function disable_replied_role_to_role_block( $allowed, $user_id, $thread_id ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( user_can($user_id, 'manage_options') ){
                return $allowed;
            }

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( $user_id );

            $is_restricted = false;
            $restricted_message = false;

            if( count( $restrict_to ) > 0 ){
                $type = Better_Messages()->functions->get_thread_type( $thread_id );

                if( $type !== 'thread' ) return $allowed;

                $recipients = Better_Messages()->functions->get_recipients( $thread_id );

                if( count( $recipients ) > 2 ){
                    return $allowed;
                }

                foreach( $recipients as $recipient ){
                    if( $recipient->user_id === $user_id ) continue;

                    if( ! Better_Messages()->functions->is_valid_user_id( $recipient->user_id ) ) continue;

                    $recipient_roles = Better_Messages()->functions->get_user_roles( $recipient->user_id );

                    foreach( $recipient_roles as $recipient_role ){
                        if( isset( $restrict_to[$recipient_role] ) ){
                            $is_restricted = true;
                            $restricted_message = $restrict_to[$recipient_role];
                        }
                    }

                }
            }

            if( $is_restricted ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['role_block_restricted'] = $restricted_message;
            }

            return $allowed;
        }

        public function disable_replied_role_to_role_allow( $allowed, $user_id, $thread_id ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( user_can($user_id, 'manage_options') ){
                return $allowed;
            }

            $restrict_to = Better_Messages()->functions->get_restrict_to_roles( $user_id );

            $is_restricted = true;
            $restricted_message = Better_Messages()->settings['restrictRoleMessage'];

            $type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $type !== 'thread' ) return $allowed;

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if( count( $recipients ) > 2 ){
                return $allowed;
            }

            if( count( $restrict_to ) > 0 ){

                foreach( $recipients as $recipient ){
                    if( $recipient->user_id === $user_id ) continue;

                    if( ! Better_Messages()->functions->is_valid_user_id( $recipient->user_id ) ) continue;

                    $recipient_roles = Better_Messages()->functions->get_user_roles( $recipient->user_id );

                    foreach( $recipient_roles as $recipient_role ){
                        if( isset( $restrict_to[$recipient_role] ) ){
                            $is_restricted = false;
                        }
                    }

                }
            }

            if( $is_restricted ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['role_block_restricted'] = $restricted_message;
            }

            return $allowed;
        }

        public function clean_thread_cache( $thread_id ){
            wp_cache_delete('thread_' . $thread_id, 'bm_messages');
            wp_cache_delete(Better_Messages()->functions->thread_type_key( $thread_id ), 'bm_messages');
            wp_cache_delete('bm_thread_recipients_' . $thread_id, 'bm_messages');
        }

        public function woocommerce_add_messages_endpoint(){
            $page = get_option('woocommerce_myaccount_page_id');
            $page = get_post($page);

            $slug = Better_Messages()->settings['wooCommerceMessagesSlug'];

            if( !! $page ) {
                add_rewrite_endpoint($slug, EP_PAGES);
            }
        }

        public function woocommerce_messages_query_vars( $vars ){
            $slug = Better_Messages()->settings['wooCommerceMessagesSlug'];
            $vars[] = $slug;
            return $vars;
        }

        public function woocommerce_add_messages_link_my_account( $items ){
            $slug = Better_Messages()->settings['wooCommerceMessagesSlug'];
            $label = __('Messages', 'bp-better-messages');

            if( isset( $items['customer-logout']) ) {
                $items = Better_Messages()->functions->array_insert_before('customer-logout', $items, $slug, $label);
            } else {
                $items[ $slug ] = $label;
            }

            return $items;
        }

        public function woocommerce_messages_content(){
            echo Better_Messages()->functions->get_page();
        }

        public function reply_message_formatting( $message, $message_id, $context, $user_id ){
            if( $context !== 'stack' ) return $message;
            $is_reply = strpos( $message, '<!-- BPBM REPLY -->' ) !== false;
            if( ! $is_reply ) return $message;

            $reply_message_id = (int) Better_Messages()->functions->get_message_meta( $message_id, 'reply_to_message_id', true );

            if( ! $reply_message_id ) return $message;

            global $wpdb;
            $reply_message = Better_Messages()->encryption->open_row( $wpdb->get_row($wpdb->prepare("SELECT sender_id, thread_id, message FROM " . bm_get_table('messages') . " WHERE `id` = %d", $reply_message_id)) );
            if( ! $reply_message ) return $message;

            $sender_id       = $reply_message->sender_id;
            $message_content = str_replace('<!-- BPBM REPLY -->', '', $reply_message->message);

            $message_content = Better_Messages()->functions->format_message($message_content, $reply_message_id, 'stack', $user_id);

            $sender = get_userdata( $sender_id );
            if( ! $sender ) {
                $display_name = __('Deleted User', 'bp-better-messages');
            } else {
                $display_name = esc_attr( $sender->display_name );
            }

            $newMessage  = '<span class="bm-replied-message" data-reply-message-id="' . $reply_message_id . '">';
            $newMessage .= '<span class="bm-replied-message-name">' . $display_name . '</span>';
            $newMessage .= '<span class="bm-replied-message-text">' . $message_content . '</span>';
            $newMessage .= '</span>';
            $newMessage .= '<span class="bm-replied-message-reply">' . $message . '</span>';

            return $newMessage;
        }

        public function new_thread_record_last_thread_time($sent, $bpbm_last_message_id){
            $user_id = Better_Messages()->functions->get_current_user_id();
            Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_last_thread_created', time() );
            Better_Messages()->functions->release_lock( 'new_thread_rate_limit|' . (int) $user_id );
        }

        public function release_rate_limit_locks( $message ){
            if ( ! is_object( $message ) || empty( $message->sender_id ) ) {
                return;
            }

            Better_Messages()->functions->release_lock( 'reply_rate_limit|' . (int) $message->sender_id );
            Better_Messages()->functions->release_lock( 'new_thread_rate_limit|' . (int) $message->sender_id );
        }

        public function new_replies_rate_limit( &$args, &$errors ){
            global $wpdb;
            $sender_id = (isset($args['sender_id'])) ? $args['sender_id'] : Better_Messages()->functions->get_current_user_id();
            $rate_limit_reply = (array) Better_Messages()->settings['rateLimitReply'];

            $user_roles = Better_Messages()->functions->get_user_roles( $sender_id );

            if( count( $user_roles ) === 0 ){
                return;
            }

            $limited = false;

            foreach( $user_roles as $user_role ){
                if( isset( $rate_limit_reply[ $user_role ] ) && (int) $rate_limit_reply[ $user_role ]['value'] > 0 ){
                    $limited = true;
                    break;
                }
            }

            if( ! $limited ){
                return;
            }

            if( Better_Messages()->functions->hold_lock( 'reply_rate_limit|' . (int) $sender_id ) === false ){
                $errors['restrictRateLimitReply'] = _x( 'Please try again in a moment.', 'Rest API Error', 'bp-better-messages' );
                return;
            }

            foreach( $user_roles as $user_role ){

                if( isset($rate_limit_reply[$user_role]) ) {
                    $value = (int) $rate_limit_reply[$user_role]['value'];
                    if( $value === 0 ) continue;

                    $type  = $rate_limit_reply[$user_role]['type'];

                    $timeAgo = 0;
                    switch ( $type ){
                        case 'hour':
                            $timeAgo = 3600;
                            break;
                        case 'day':
                            $timeAgo = 3600 * 24;
                            break;
                    }

                    $since = Better_Messages()->functions->get_microtime() - $timeAgo * 10000;

                    $count = $wpdb->get_var($wpdb->prepare( "
                        SELECT COUNT(*)
                        FROM " . bm_get_table('messages') . "
                        WHERE `sender_id`  = %d
                        AND   `created_at`  > %d
                    ", $sender_id, $since ));

                    if( $count >= $value ){
                        $errors['restrictRateLimitReply'] = Better_Messages()->settings['rateLimitReplyMessage'];
                        break;
                    }
                }
            }

        }

        public function bad_words_enabled(){
            return trim( Better_Messages()->settings['badWordsList'] . Better_Messages()->settings['badWordsHoldList'] ) !== '';
        }

        public function disable_new_thread_with_bad_word( &$args, &$errors ){
            $this->held_word    = '';
            $this->refused_word = null;

            if( $this->skips_bad_words() ){
                return;
            }

            $content = $this->bad_words_text( isset( $args['content'] ) ? $args['content'] : '' );
            $subject = $this->bad_words_text( isset( $args['subject'] ) ? $args['subject'] : '' );
            $words   = $this->find_bad_words( $content );

            if( ! empty( $words ) ) {
                $this->refuse_bad_word( $errors, $words[0], 'message', $content );
                return;
            }

            $words = $this->find_bad_words( $subject );

            if( empty( $words ) ){
                $words = $this->find_bad_words( $subject, Better_Messages()->settings['badWordsHoldList'] );
            }

            if( ! empty( $words ) ) {
                $this->refuse_bad_word( $errors, $words[0], 'name', $subject );
                return;
            }

            $this->hold_bad_word( $args, $content );
        }

        public function disable_reply_with_bad_word( &$args, &$errors ){
            $this->held_word    = '';
            $this->refused_word = null;

            if( $this->skips_bad_words() ){
                return;
            }

            $content = $this->bad_words_text( isset( $args['content'] ) ? $args['content'] : '' );
            $words   = $this->find_bad_words( $content );

            if( ! empty( $words ) ) {
                $this->refuse_bad_word( $errors, $words[0], 'message', $content );
                return;
            }

            $this->hold_bad_word( $args, $content );
        }

        public function disable_edit_with_bad_word( &$args, &$errors ){
            $this->refused_word = null;

            if( $this->skips_bad_words() ){
                return;
            }

            $content = $this->bad_words_text( isset( $args['content'] ) ? $args['content'] : '' );
            $words   = $this->find_bad_words( $content );

            if( empty( $words ) ){
                $words = $this->find_bad_words( $content, Better_Messages()->settings['badWordsHoldList'] );

                if( ! empty( $words ) && ! empty( $args['message_id'] ) ){
                    $message = Better_Messages()->functions->get_message( (int) $args['message_id'] );

                    if( $message ){
                        $words = array_values( array_diff( $words, $this->find_bad_words( $this->bad_words_text( $message->message ), Better_Messages()->settings['badWordsHoldList'] ) ) );
                    }
                }
            }

            if( ! empty( $words ) ) {
                $this->refuse_bad_word( $errors, $words[0], 'edit', $content );
            }
        }

        public function disable_subject_with_bad_word( &$args, &$errors ){
            $this->refused_word = null;

            if( $this->skips_bad_words() || ! isset( $args['subject'] ) ){
                return;
            }

            $subject = $this->bad_words_text( $args['subject'] );
            $words   = array_merge( $this->find_bad_words( $subject ), $this->find_bad_words( $subject, Better_Messages()->settings['badWordsHoldList'] ) );

            if( ! empty( $words ) ) {
                $this->refuse_bad_word( $errors, $words[0], 'name', $subject );
            }
        }

        private function refuse_bad_word( &$errors, $word, $kind, $text ){
            $errors['restrictBadWord'] = $this->bad_word_refusal( Better_Messages_Bad_Words::shown( $word, $text ) );
            $this->refused_word        = array( 'word' => $word, 'kind' => $kind, 'text' => $text );
        }

        public function take_refused_word(){
            $refused            = $this->refused_word;
            $this->refused_word = null;

            return $refused;
        }

        private function hold_bad_word( &$args, $content ){
            $words = $this->find_bad_words( $content, Better_Messages()->settings['badWordsHoldList'] );

            if( ! empty( $words ) ){
                $args['is_pending'] = 1;
                $this->held_word    = $words[0];
            }
        }

        public function mark_held_word( $message ){
            if( $this->held_word === '' || ! is_object( $message ) || empty( $message->id ) || (int) $message->sender_id !== (int) Better_Messages()->functions->get_current_user_id() ){
                return;
            }

            $mark  = Better_Messages()->functions->get_message_meta( (int) $message->id, 'bm_spam', true );
            $mark  = is_array( $mark ) ? $mark : array();
            $rules = array_values( array_unique( array_merge( isset( $mark['rules'] ) ? (array) $mark['rules'] : array(), array( 'held_words' ) ) ) );

            Better_Messages()->functions->update_message_meta( (int) $message->id, 'bm_spam', wp_slash( array(
                'outcome' => 'hold',
                'rules'   => $rules,
                'word'    => $this->held_word,
                'at'      => time(),
            ) ) );

            $this->held_word = '';

            if( ! isset( $mark['outcome'] ) || $mark['outcome'] !== 'hold' ){
                do_action( 'better_messages_message_held', $message, $rules );
            }
        }

        public function skips_bad_words(){
            if( Better_Messages()->settings['badWordsSkipAdmins'] === '1' && current_user_can('manage_options') ){
                return true;
            }

            $roles = (array) Better_Messages()->settings['badWordsSkipRoles'];

            return ! empty( $roles ) && array_intersect( $roles, Better_Messages()->functions->get_user_roles( Better_Messages()->functions->get_current_user_id() ) ) !== array();
        }

        private function bad_word_refusal( $word ){
            return trim( Better_Messages()->settings['restrictBadWordsList'] . ( $word === '' ? '' : ' (“' . esc_html( $word ) . '”)' ) );
        }

        private function bad_words_text( $content ){
            $content = (string) $content;

            if( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_valid_e2e_ciphertext( $content ) ){
                return '';
            }

            $lines = preg_replace( '/<(?:br|\/?(?:p|div|li|ul|ol|blockquote|pre|h[1-6]))\b[^>]*>/i', "\n$0", $content );

            $text = html_entity_decode( wp_strip_all_tags( is_string( $lines ) ? $lines : $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            $plain = preg_replace( '/<\/?[a-z][^>]*>/i', '', $text );

            return html_entity_decode( is_string( $plain ) ? $plain : $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        }

        public function contains_bad_word( $text ){
            return ! empty( $this->find_bad_words( $text ) );
        }

        public function find_bad_words( $text, $list = null ){
            return Better_Messages_Bad_Words::find( $text, $list === null ? Better_Messages()->settings['badWordsList'] : $list );
        }

        public function disable_message_for_new_replies_rate_limited( $allowed, $user_id, $thread_id ){
            global $wpdb;

            if( ! Better_Messages()->functions->is_valid_user_id($user_id) ) {
                return $allowed;
            }

            $rate_limit_reply = (array) Better_Messages()->settings['rateLimitReply'];

            $user_roles       = Better_Messages()->functions->get_user_roles( $user_id );

            $is_restricted = false;
            foreach( $user_roles as $user_role ){

                if( isset($rate_limit_reply[$user_role]) ) {
                    $value = (int) $rate_limit_reply[$user_role]['value'];
                    if( $value === 0 ) continue;

                    $type  = $rate_limit_reply[$user_role]['type'];

                    $timeAgo = 0;
                    switch ( $type ){
                        case 'hour':
                            $timeAgo = 3600;
                            break;
                        case 'day':
                            $timeAgo = 3600 * 24;
                            break;
                    }

                    $since = Better_Messages()->functions->get_microtime() - $timeAgo * 10000;

                    $count = $wpdb->get_var($wpdb->prepare( "
                        SELECT COUNT(*)
                        FROM " . bm_get_table('messages') . "
                        WHERE `sender_id`  = %d
                        AND   `created_at`  > %d
                    ", $user_id, $since ));

                    if( $count >= $value ){
                        $is_restricted = true;
                        break;
                    }
                }
            }

            if( $is_restricted ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['restrictRateLimitReply'] = Better_Messages()->settings['rateLimitReplyMessage'];
            }
            return $allowed;
        }

        public function new_thread_rate_limit( &$args, &$errors ){
            if( current_user_can('manage_options' ) ) return false;

            $user_id = Better_Messages()->functions->get_current_user_id();
            $probe   = isset( $args['action'] ) && $args['action'] === 'probe';

            if( ! $probe && (int) $user_id !== 0 && Better_Messages()->functions->hold_lock( 'new_thread_rate_limit|' . (int) $user_id ) === false ){
                $errors['restrictNewThreadsRateLimit'] = _x( 'Please try again in a moment.', 'Rest API Error', 'bp-better-messages' );
                return;
            }

            if( $user_id > 0 ){
                wp_cache_delete( $user_id, 'user_meta' );
            }

            $last_thread_created = (int) Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_last_thread_created', true );

            if( $last_thread_created !== 0 ){
                $rateLimit = Better_Messages()->settings['rateLimitNewThread'];
                $last_thread_created_ago = time() - $last_thread_created;

                if( $last_thread_created_ago < $rateLimit ){
                    $remaining = human_time_diff( time(), $last_thread_created + $rateLimit );

                    $message = Better_Messages()->settings['rateLimitNewThreadMessage'];

                    if( trim( $message ) === '' ){
                        $message = __('You cannot start a new conversation yet. Please try again in %s.', 'bp-better-messages');
                    }

                    $errors['restrictNewThreadsRateLimit'] = str_replace( '%s', $remaining, $message );
                }
            }
        }

        public function mute_thread_delete_notification( $notification ){
            if( $notification->component_name !== 'messages') return false;
            if( $notification->component_action !== 'new_message') return false;
            if( ! isset( $_REQUEST['thread_id'] ) ) return false;

            $thread_id = intval($_REQUEST['thread_id']);
            $user_id   = $notification->user_id;

            $muted_threads = Better_Messages()->functions->get_user_muted_threads( $user_id );

            if( isset( $muted_threads[ $thread_id ] ) ){
                BP_Notifications_Notification::delete( array( 'id' => $notification->id ) );
            }

            return true;
        }

        public function mute_thread_remove_standard_email($retval, $email){
            if($email->get('type') !== 'messages-unread') return $retval;
            if( ! isset( $_REQUEST['thread_id'] ) ) return $retval;

            $user_id = $email->get_to()[0]->get_user()->ID;
            $thread_id = intval($_REQUEST['thread_id']);
            $muted_threads = Better_Messages()->functions->get_user_muted_threads( $user_id );

            if( isset( $muted_threads[ $thread_id ] ) ){
                $error_code = 'messages_user_muted_thread';
                $feedback   =  'Your message was not sent. User muted this thread.';
                return new WP_Error( $error_code, $feedback );
            }

            return $retval;
        }

        public function pm_link_bbpress(){
            if( ! is_user_logged_in() ) return false;
            $reply_id = bbp_get_reply_id();
            if ( bbp_is_reply_anonymous( $reply_id ) ) return false;

            $user_id = bbp_get_reply_author_id( $reply_id );

            if( Better_Messages()->functions->get_current_user_id() === $user_id ) return false;
            $user = get_userdata($user_id);
            if( ! $user ) return false;

            $link = Better_Messages()->functions->create_conversation_link( $user->ID, '', '', Better_Messages()->settings['fastStart'] === '1' );

            echo '<a href="' . $link . '" class="bm-private-message-link-buddypress">' . __('Private Message', 'bp-better-messages') . '</a>';
        }

        public function asragaros_thread_view($author_id, $author_posts){
            if( ! is_user_logged_in() ) return false;
            if( Better_Messages()->functions->get_current_user_id() === intval($author_id) ) return false;

            $view_user = get_userdata( $author_id );

            if ( ! $view_user ) return;

            $link = Better_Messages()->functions->add_hash_arg('new-conversation', [
                'to' => $view_user->ID
            ], Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));

            echo '<a href="' . $link .'" class="bm-asragaros-messages-link">' . __('Private Message', 'bp-better-messages') . ' </a>';
        }

        public function asragaros_profile_messages(){
            if( ! is_user_logged_in() ) return false;
            $url_parts = explode('/', $_SERVER['REQUEST_URI']);
            if( ! in_array('profile', $url_parts) || ! in_array('messages', $url_parts) ) return false;

            global $asgarosforum;

            $asgarosforum->current_view = 'messages';
            $asgarosforum->error        = 'No error';

            echo '<style type="text/css">#af-wrapper .error{display:none}</style>';
            $user_id = $asgarosforum->current_element;
            $userData = get_user_by('id', $user_id);

            if ($userData) {
                if ($asgarosforum->profile->hideProfileLink()) {
                    _e('You need to login to have access to profiles.', 'asgaros-forum');
                } else {
                    $asgarosforum->profile->show_profile_header($userData);
                    $asgarosforum->profile->show_profile_navigation($userData);

                    echo '<div id="profile-content" style="padding: 0">';
                    echo Better_Messages()->functions->get_page();
                    echo '</div>';
                }
            } else {
                _e('This user does not exist.', 'asgaros-forum');
            }
        }

        public function asragaros_profile_link(){
            if( ! is_user_logged_in() ) return false;

            global $asgarosforum;
            $user_id = Better_Messages()->functions->get_current_user_id();
            $view_id = $asgarosforum->current_element;

            if( $user_id !== $view_id ) {
                $view_user = get_userdata( $view_id );

                $link = Better_Messages()->functions->add_hash_arg('new-conversation', [
                    'to' => $view_user->ID
                ], Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ));

                echo '<a href="' . $link .'">' . __('Private Message', 'bp-better-messages') . ' </a>';
            } else {
                $messages_total = Better_Messages()->functions->get_total_threads_for_user( $user_id,  'unread' );
                $class = 'bm-menu-unread';
                $class .= ( 0 === $messages_total ) ? ' no-count' : ' count';

                $title = sprintf( _x( 'Messages <span class="%s">%s</span>', 'Messages list sub nav', 'bp-better-messages' ), esc_attr( $class ), bp_core_number_format( $messages_total ) );

                $link = $asgarosforum->get_link('profile', $user_id) . 'messages/';

                if( $asgarosforum->current_view === 'messages' ) {
                    echo '<a class="active" href="' . $link .'">' . $title . ' </a>';
                } else {
                    echo '<a href="' . $link .'">' . $title . ' </a>';
                }
            }
        }

        public function disable_message_to_deleted_users( $allowed, $user_id, $thread_id ){
            $type = Better_Messages()->functions->get_thread_type( $thread_id );
            if( $type !== 'thread' ) return $allowed;

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );
            unset( $recipients[$user_id] );

            if( count( $recipients ) === 1 ){
                $user_id = array_keys($recipients)[0];

                if( ! Better_Messages()->functions->is_valid_user_id( $user_id ) ) return false;
            } else if ( count( $recipients ) === 0 ){
                return false;
            }

            return $allowed;
        }

        public function allow_additional_tags( $tags ){
            $tags['u'] = [];
            $tags['sub'] = [];
            $tags['sup'] = [];

            return $tags;
        }

        public function hide_admin_counter(){
            echo '<style type="text/css">.no-count.bm-menu-unread{display:none!important}</style>';
        }

        public function disable_thread_for_pmpro_restricted_role( &$args, &$errors ){
            if( ! pmpro_bp_user_can( 'private_messaging', Better_Messages()->functions->get_current_user_id() ) ) {
                $errors['pmpro_restricted'] = __('Your membership does not allow to use messages', 'bp-better-messages');
            }
        }

        public function disable_messages_for_pmpro_restricted_role( $allowed, $user_id, $thread_id ){
            if( ! pmpro_bp_user_can( 'private_messaging', $user_id ) ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['pmpro_restricted'] = __('Your membership does not allow to use messages', 'bp-better-messages');
            }

            return $allowed;
        }

        public function override_last_activity($null, $object_id, $meta_key, $meta_value, $prev_value){
            if( $meta_key === 'last_activity' ) {
                Better_Messages()->users->update_last_activity( $object_id, $meta_value );
            }

            return $null;
        }

        public function max_height_css(){
            if( ! is_user_logged_in() ) return false;
            $max_height = Better_Messages()->functions->initial_container_height();

            echo '<style type="text/css">.bm-threads-wrapper{height:' . $max_height . '}</style>';
        }

        public function beehive_theme_integration(){
            if( ! class_exists('Beehive') ) return false;

            $options = get_option('beehive_opts', [
                'primary' => '#21759b'
            ]);

            if( is_array($options) && isset($options['primary'] ) ) {
                ?><style type="text/css">
                    body.bm-mobile header{
                        display: none;
                    }
                </style>
                <script type="text/javascript">
                    wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                        var private_messages = document.getElementById('nav_private_messages');
                        if( ! private_messages ) return;

                        if( unread > 0 ){
                            var count = private_messages.querySelector('span.count');
                            if( ! count ){
                                count = document.createElement('span');
                                count.className = 'count';
                                private_messages.appendChild(count);
                            }
                            count.textContent = unread;
                        } else {
                            var count = private_messages.querySelector('span.count');
                            if( count ) count.remove();
                        }
                    });
                </script>
                <?php
            }
        }

        public function update_last_activity(){
            $user_id = Better_Messages()->functions->get_current_user_id();
            if( is_user_logged_in() ) {
                Better_Messages()->users->update_last_activity( $user_id );

                if( function_exists('bp_update_user_last_activity') && apply_filters( 'better_messages_update_last_activity', true, (int) $user_id ) ) {
                    bp_update_user_last_activity($user_id);
                }
            }
        }

        public function mobile_popup_button(){
            if( ! is_user_logged_in() && ! Better_Messages()->guests->guest_access_enabled() ) return '';

            echo '<div id="bm-mini-chats-wrap-mobile-container"></div>';

            $preview = class_exists( 'Better_Messages_Design' ) && Better_Messages_Design::instance()->is_preview_mode();

            if( ! $preview && Better_Messages()->settings['mobilePopup'] == '0' ) return '';

            $user_id = Better_Messages()->functions->get_current_user_id();
            if( ! $preview && Better_Messages()->functions->role_list_restricts( 'restrictMobilePopup', $user_id ) ) {
                return '';
            }


            if( Better_Messages()->settings['mechanism'] === 'websocket') {
                $count = 0;
            } else {
                $count = Better_Messages()->functions->get_total_threads_for_user( $user_id,  'unread' );
            }

            $count = max( 0, (int) apply_filters( 'better_messages_total_unread', (int) $count, $user_id ) );

            $class = ($count === 0) ? 'no-count' : '';

            $positionClass = ( Better_Messages()->settings['mobilePopupLocation'] === 'left' ) ? ' bm-mobile-open-left' : '';

            if ( Better_Messages()->settings['mobilePopup'] == '0' ) {
                $positionClass .= ' bm-mobile-button-off';
            }

            echo '<div id="bm-mini-mobile-open" class="' . $positionClass . '">';
            echo '<span class="bm-mini-mobile-open-icon"></span>';
            echo '<span class="count ' . $class . ' bm-menu-unread">' . $count . '</span></div>';
        }

        public function heartbeat_unread_notifications( $response = array() ){
            if( Better_Messages()->settings['mechanism'] === 'websocket') {
                if (isset($response['total_unread_messages'])) {
                    unset($response['total_unread_messages']);
                }
            }

            return $response;
        }

        public function replace_unread_count( $unread_count, $user_id ){
            if( class_exists('BuddyBoss_Theme') || function_exists( 'buddyboss_theme_register_required_plugins' ) ) {
                return 0;
            }

            if( Better_Messages()->settings['mechanism'] === 'websocket'){
                if( defined('BUDDYX_MINIMUM_WP_VERSION') ){
                    return 0;
                }

                if( defined('BUDDYXPRO_MINIMUM_WP_VERSION') ){
                    return 0;
                }

                if( defined('GRIMLOCK_BUDDYPRESS_VERSION')){
                    return 0;
                }
            }

            return Better_Messages()->functions->get_total_threads_for_user( $user_id,  'unread' );
        }

        public function inbox_counter_javascript(){
            if( ! is_user_logged_in() ) return false;
            ob_start();

            if(class_exists('WooCommerce')){ ?>
                wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                    var element = document.querySelector('.woocommerce-MyAccount-navigation-link--bp-messages a .bm-menu-unread');

                    if ( ! element ) {
                        var newElement = document.createElement('span');
                        newElement.className = 'bm-menu-unread bpbmuc bpbmuc-preserve-space bpbmuc-hide-when-null';
                        newElement.dataset.count = unread;
                        newElement.textContent = unread;

                        var parentElement = document.querySelector('.woocommerce-MyAccount-navigation-link--bp-messages a');

                        if( parentElement ) {
                            parentElement.appendChild(newElement);
                        }
                    }
                });
            <?php
            }

            if( class_exists('BuddyBoss_Theme') ){ ?>
                    wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                        document.querySelectorAll('.header-notifications.user-messages span').forEach(function( messages_count ){
                            messages_count.textContent = unread;
                            messages_count.className = unread > 0 ? 'count' : 'no-alert';
                        });
                    });
            <?php } else if( function_exists( 'buddyboss_theme_register_required_plugins' ) ){  ?>
                    wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                        var iconSelector = '.bb-icon-inbox-small';

                        if( document.body.classList.contains('bb-template-v2') || document.body.classList.contains('bb-template-v1') ){
                            iconSelector = '.bb-icon-inbox';
                        }

                        document.querySelectorAll('.notification-wrap.messages-wrap').forEach(function( messagesWrap ){
                            var messages_count = messagesWrap.querySelector('.count');
                            if( unread > 0 ){
                                if( ! messages_count ){
                                    var iconEl = messagesWrap.querySelector(iconSelector);
                                    if( iconEl && iconEl.parentElement ){
                                        messages_count = document.createElement('span');
                                        messages_count.className = 'count';
                                        iconEl.parentElement.appendChild(messages_count);
                                    }
                                }
                                if( messages_count ){
                                    messages_count.textContent = unread;
                                    messages_count.style.display = '';
                                }
                            } else {
                                if( messages_count ){
                                    messages_count.textContent = unread;
                                    messages_count.style.display = 'none';
                                }
                            }
                        });

                        document.querySelectorAll('.buddypanel-menu .bp-messages-nav > a').forEach(function( buddypanel ){
                            var bp_count = buddypanel.querySelector('.count');
                            if( unread > 0 ){
                                if( ! bp_count ){
                                    bp_count = document.createElement('span');
                                    bp_count.className = 'count';
                                    buddypanel.appendChild(bp_count);
                                }
                                bp_count.textContent = unread;
                                bp_count.style.display = '';
                            } else {
                                if( bp_count ){
                                    bp_count.textContent = unread;
                                    bp_count.style.display = 'none';
                                }
                            }
                        });
                    });
            <?php } else if( defined('BUDDYX_MINIMUM_WP_VERSION') || defined('BUDDYXPRO_MINIMUM_WP_VERSION') ){ ?>
                    wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                        document.querySelectorAll('.buddypress-icons-wrapper .bp-msg .bp-icon-wrap').forEach(function( wrap ){
                            var sup = wrap.querySelector('sup');
                            if( unread === 0 ){
                                if( sup ) sup.style.display = 'none';
                            } else {
                                if( ! sup ){
                                    sup = document.createElement('sup');
                                    wrap.appendChild(sup);
                                }
                                sup.textContent = unread;
                                sup.style.display = '';
                            }
                        });
                    });
                <?php
            } else if( defined('GRIMLOCK_BUDDYPRESS_VERSION') ){ ?>
                    wp.hooks.addAction('better_messages_update_unread', 'better_messages', function( unread ) {
                        document.querySelectorAll('.menu-item--messages').forEach(function( container ){
                            var bubbleSpan = container.querySelector('.bubble-count');

                            if( unread > 0 ){
                                if( bubbleSpan ){
                                    bubbleSpan.textContent = unread;
                                } else {
                                    bubbleSpan = document.createElement('span');
                                    bubbleSpan.className = 'bubble-count messages-count';
                                    bubbleSpan.textContent = unread;
                                    container.insertBefore(bubbleSpan, container.firstChild);
                                }
                            } else {
                                if( bubbleSpan ) bubbleSpan.remove();
                            }
                        });

                        if( document.body.classList.contains('my-account') ) {
                            var grimlock_counter = document.querySelector('#profile-content__nav ul.settings-nav #user-bp_better_messages_tab');
                            if( grimlock_counter ){
                                var count = grimlock_counter.querySelector('span.count');

                                if (unread > 0) {
                                    if ( count ) {
                                        count.textContent = unread;
                                    } else {
                                        count = document.createElement('span');
                                        count.className = 'count';
                                        count.textContent = unread;
                                        grimlock_counter.appendChild(count);
                                    }
                                } else {
                                    if( count ) count.remove();
                                }
                            }
                        }
                    });
                <?php
            }

            $js = ob_get_clean();
            if( trim( $js ) !== '' ){
                wp_add_inline_script( 'better-messages', Better_Messages()->functions->minify_js( $js ), 'before' );
            }
        }

        public function themes_adaptation(){
            $theme = wp_get_theme();
            $theme_name = $theme->get_template();

            switch ($theme_name){
                case 'boss':
                    echo '<style type="text/css">';
                    echo 'body.bm-mobile #mobile-header{display:none}';
                    echo 'body.bm-mobile #inner-wrap{margin-top:0}';
                    echo 'body.bm-mobile .site{min-height:auto}';
                    echo '</style>';
                    break;
            }
        }

        public function disableStatuses(){
            ?><style type="text/css">.bm-wrap .list .messages-stack .content .messages-list li .status{display: none !important;}.bm-wrap .list .messages-stack .content .messages-list li .favorite{right: 5px !important;}</style><?php
        }

        public function disable_group_threads(&$args, &$errors){
            if( ! is_array($args['recipients']) ) return false;
            $recipients = $args['recipients'];
            if(count($recipients) > 1) {
                $message = _x('You can start conversation only with 1 user per time', 'Error message when group threads are disabled', 'bp-better-messages');
                $errors[] = $message;
            }
        }

        public function limit_new_thread_participants( &$args, &$errors ){
            $sender_id = isset( $args['sender_id'] ) ? (int) $args['sender_id'] : (int) Better_Messages()->functions->get_current_user_id();
            $limit     = Better_Messages()->functions->get_max_participants( $sender_id );

            if( $limit === 0 ){
                return;
            }

            $count = count( Better_Messages()->functions->new_participant_ids( isset( $args['recipients'] ) ? $args['recipients'] : array(), array( $sender_id ) ) ) + 1;

            if( $count > $limit ){
                $errors['maxParticipants'] = sprintf(
                    _x( 'A conversation can have up to %s participants, including you.', 'Error message when a new conversation has too many participants', 'bp-better-messages' ),
                    number_format_i18n( $limit )
                );
            }
        }

        public function disable_message_for_blocked_restricted_role( $allowed, $user_id, $thread_id ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( Better_Messages()->functions->role_list_restricts( 'restrictNewReplies', $user_id ) ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['role_reply_restricted'] = Better_Messages()->settings['restrictNewRepliesMessage'];
            }

            return $allowed;
        }

        public function disable_fast_mode( $enabled ){
            return '0';
        }

        public function hide_message_for_restricted_role( $message, $message_id, $context, $user_id ){
            if( $this->is_view_restricted( $user_id ) ){
                return Better_Messages()->settings['restrictViewMessagesMessage'];
            }

            return $message;
        }

        public function is_view_restricted( $user_id ){
            if( ! Better_Messages()->functions->role_list_active( 'restrictViewMessages' ) || ! Better_Messages()->functions->is_valid_user_id( $user_id ) ){
                return false;
            }

            return Better_Messages()->functions->role_list_restricts( 'restrictViewMessages', $user_id );
        }

        public function hide_text_meta( $meta ){
            $meta = (array) $meta;

            foreach( array( 'translation', 'translations', 'translationSkipped', 'translationsSkipped', 'translationPending', 'translationsPending', 'transcription', 'transcribing', 'voiceUnreadable', 'poll', 'replyQuote', 'e2eReplyQuote', 'files', 'e2eFileKeys', 'location', 'e2eLocation', 'aiSources', 'locked' ) as $key ){
                unset( $meta[ $key ] );
            }

            if( isset( $meta['canTranscribe'] ) ){
                $meta['canTranscribe'] = false;
            }

            if( isset( $meta['systemType'], $meta['systemData'] ) && $meta['systemType'] === 'poll_ended' ){
                $meta['systemData'] = array_intersect_key( (array) $meta['systemData'], array( 'message_id' => 1, 'quiz' => 1, 'voters' => 1 ) ) + array( 'e2e' => true );
            }

            return $meta;
        }

        public function whole( $make ){
            $before = $this->whole;
            $this->whole = true;

            try {
                return $make();
            } finally {
                $this->whole = $before;
            }
        }

        private $whole = false;

        public function is_whole(){
            return $this->whole;
        }

        public function hide_text_meta_for_restricted_role( $meta, $message_id, $thread_id, $content ){
            if( ! is_array( $meta ) || $this->whole || ! $this->is_view_restricted( Better_Messages()->functions->get_current_user_id() ) ){
                return $meta;
            }

            return $this->hide_text_meta( $meta );
        }

        public function disable_new_thread_button_if_needed( $vars ){
            $user_id          = Better_Messages()->functions->get_current_user_id();

            if( $user_id > 0 && user_can( $user_id, 'manage_options' ) ) return $vars;

            if( Better_Messages()->functions->role_list_restricts( 'restrictNewThreads', $user_id ) ) {
                $vars['newThread'] = '0';
            }

            return $vars;
        }

        public function disable_new_thread_button_if_disallowed(){
            $user_id          = Better_Messages()->functions->get_current_user_id();
            $roles = Better_Messages()->functions->get_restrict_to_roles( $user_id );

            $is_restricted = count( $roles ) === 0;

            if( $is_restricted ) {
                Better_Messages()->settings['disableNewThread'] = '1';
            }
        }

        public function disable_thread_for_blocked_restricted_role( &$args, &$errors ){
            $user_id          = Better_Messages()->functions->get_current_user_id();

            if( Better_Messages()->functions->role_list_restricts( 'restrictNewThreads', $user_id ) ) {
                $errors['restrictNewThreadsMessage'] = Better_Messages()->settings['restrictNewThreadsMessage'];
            }
        }

        public function disable_restricted_voice_video_messages( &$args, &$errors ){
            if( empty( $args['meta_data'] ) || ! is_array( $args['meta_data'] ) || isset( $args['meta_data']['forwarded_from_message'] ) ) return;

            $user_id = isset( $args['sender_id'] ) ? (int) $args['sender_id'] : Better_Messages()->functions->get_current_user_id();

            if( ! empty( $args['meta_data']['bpbm_voice_messages'] ) && Better_Messages()->functions->role_list_restricts( 'restrictVoiceMessages', $user_id ) ) {
                $errors['restrictVoiceMessages'] = _x( 'Sorry, you are not allowed to send voice messages', 'Rest API Error', 'bp-better-messages' );
            }

            if( ! empty( $args['meta_data']['bpbm_video_messages'] ) && Better_Messages()->functions->role_list_restricts( 'restrictVideoMessages', $user_id ) ) {
                $errors['restrictVideoMessages'] = _x( 'Sorry, you are not allowed to send video messages', 'Rest API Error', 'bp-better-messages' );
            }
        }

        public function restricted_voice_video_script_variables( $vars ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            if( Better_Messages()->functions->role_list_restricts( 'restrictVoiceMessages', $user_id ) ) {
                $vars['preventVoiceMessages'] = '1';
            }

            if( Better_Messages()->functions->role_list_restricts( 'restrictVideoMessages', $user_id ) ) {
                $vars['preventVideoMessages'] = '1';
            }

            return $vars;
        }

        public function disable_archived_reply($allowed, $user_id, $thread_id){
            $participants = Better_Messages()->functions->get_recipients($thread_id);

            if( isset( $participants[$user_id] ) ){
                if( (int) $participants[$user_id]->is_deleted === 1 ){
                    global $bp_better_messages_restrict_send_message;
                    $bp_better_messages_restrict_send_message['thread_archived_1'] = __("This conversation is deleted.", 'bp-better-messages');
                    $bp_better_messages_restrict_send_message['thread_archived'] = __("You need to recover this conversation to continue.", 'bp-better-messages');

                    return false;
                }
            }

            return $allowed;
        }

        public function disable_non_friends_reply( $allowed, $user_id, $thread_id ){
            $type = Better_Messages()->functions->get_thread_type( $thread_id );
            if( $type !== 'thread' ) return $allowed;

            $participants = Better_Messages()->functions->get_participants($thread_id);
            if( count($participants['recipients']) !== 1) return $allowed;
            reset($participants['recipients']);


            $friend_id = key($participants['recipients']);

            if( current_user_can('manage_options') || user_can( $friend_id, 'manage_options' ) || $friend_id < 0 ) {
                return $allowed;
            }

            $allowed = Better_Messages()->functions->is_friends($user_id, $friend_id);

            if( ! $allowed ){
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['friendship_needed'] = __('You must become friends to send messages', 'bp-better-messages');
            }

            return $allowed;
        }

        public function disable_start_thread_if_thread_exist(&$args, &$errors){
            $recipients = $args['recipients'];
            if( ! is_array( $recipients ) ) return false;
            if(count($recipients) > 1) return false;
            $threadExists = array();


            foreach( $recipients as $user_id ){
                $from = Better_Messages()->functions->get_current_user_id();
                $user = Better_Messages()->functions->rest_user_item( $user_id );
                $threads = Better_Messages()->functions->find_existing_threads($from, $user_id);

                if( count($threads) > 0) {
                    $threadExists[] = $user['name'];
                }
            }

            if(count($threadExists) > 0){
                $message = sprintf(__('You already have conversations with %s', 'bp-better-messages'), implode(', ', $threadExists));
                $errors[] = $message;
            }
        }

        public function disable_start_thread_if_user_restricted(&$args, &$errors){
            if( current_user_can('manage_options' ) ) {
                return null;
            }

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $recipients = $args['recipients'];
            if( ! is_array( $recipients ) ) $recipients = [ $recipients ];

            foreach($recipients as $recipient){
                if( $recipient < 0 ) continue;

                $user = get_userdata($recipient);

                $who_can_start = Better_Messages_User_Config()->get_who_can_start_value( $user->ID );

                if( in_array( 'everyone', $who_can_start ) ) {
                    continue;
                }

                if( in_array('nobody', $who_can_start) ){
                    $errors[] = sprintf(__('%s not allow to message him', 'bp-better-messages'), Better_Messages()->functions->get_name($user->ID) );
                    continue;
                }

                $friends_allowed = in_array('only_friends', $who_can_start);
                $followers_allowed = in_array('only_followers', $who_can_start);

                if( $friends_allowed && $followers_allowed ){
                    if( ! Better_Messages()->functions->is_friends( $current_user_id, $user->ID) ){
                        $errors['not_friends'] = sprintf( __('<strong>%s</strong> allows only friends to message him', 'bp-better-messages'), Better_Messages()->functions->get_name($user->ID) );
                    } else if( ! Better_Messages()->functions->is_followers( $current_user_id, $user->ID) ){
                        $errors['not_friends'] = sprintf(_x('<strong>%s</strong> allows only followers to message him', 'Ultimate Member User Restriction', 'bp-better-messages'), Better_Messages()->functions->get_name($user->ID));
                    }
                } else if( $friends_allowed ){
                    if( ! Better_Messages()->functions->is_friends( $current_user_id, $user->ID) ){
                        $errors['not_friends'] = sprintf( __('<strong>%s</strong> allows only friends to message him', 'bp-better-messages'), Better_Messages()->functions->get_name($user->ID) );
                    }
                } else if( $followers_allowed ){
                    if( ! Better_Messages()->functions->is_friends( $current_user_id, $user->ID) ){
                        $errors['not_friends'] = sprintf( __('<strong>%s</strong> allows only friends to message him', 'bp-better-messages'), Better_Messages()->functions->get_name($user->ID) );
                    }
                }
            }
        }

        public function disable_start_thread_for_non_friends(&$args, &$errors){
            if( current_user_can('manage_options' ) ) {
                return null;
            }

            $recipients = $args['recipients'];
            if( ! is_array( $recipients ) ) $recipients = [ $recipients ];

            $notFriends = array();

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            foreach( $recipients as $recipient ){
                if( $recipient > 0 && intval( $recipient ) !== $current_user_id && ! friends_check_friendship( $current_user_id, $recipient ) ) {
                    $notFriends[] = Better_Messages()->functions->get_name($recipient);
                }
            }

            if(count($notFriends) > 0){
                $message = sprintf(__('You must become friends with <strong>%s</strong> to start conversation', 'bp-better-messages'), implode(', ', $notFriends));
                $errors['not_friends'] = $message;
            }
        }

        public function catch_fast_thread(){
            if( ! is_user_logged_in() ) return;
            if( ! isset($_SERVER['QUERY_STRING']) ) return;

            if(
                isset($_GET['bm-fast-start'])
                && isset($_GET['to'])
                && ! empty($_GET['bm-fast-start'])
                && ! empty($_GET['to'])
            ){
                $getTo = sanitize_text_field($_GET['to']);

                $to = false;

                if( is_numeric($getTo) ){
                    $to = get_userdata( $getTo );
                }

                if( ! $to ) {
                    $to = get_user_by('slug', $getTo );
                }

                if( ! $to ) return false;

                if( Better_Messages()->settings['singleThreadMode'] == '1' ) {
                    $threads = Better_Messages()->functions->find_existing_threads(Better_Messages()->functions->get_current_user_id(), $to->ID);
                    if( count($threads) > 0) {
                        $url = Better_Messages()->functions->get_link();
                        $url = Better_Messages()->functions->add_hash_arg('conversation/' . $threads[0], ['scrollToContainer' => '' ], $url );

                        wp_redirect($url);
                        exit;
                    }
                }


                $in_messenger = apply_filters( 'better_messages_start_in_messenger', false, (int) $to->ID, Better_Messages()->functions->get_current_user_id() );

                $result = Better_Messages()->functions->get_pm_thread_id( $to->ID, null, ! $in_messenger );

                if( $result['result'] === 'new_thread' ){
                    wp_redirect( Better_Messages()->functions->create_conversation_link( (int) $to->ID ) );
                    exit;
                }

                $url = Better_Messages()->functions->get_link( Better_Messages()->functions->get_current_user_id() ) ;

                if( isset($result['errors']) ){
                    $url = Better_Messages()->functions->add_hash_arg('', ['bmErrors' => urlencode( json_encode( $result['errors'] ) ) . 'end' ], $url );
                    wp_redirect($url);
                    exit;
                }

                $url = Better_Messages()->functions->get_link();
                $url = Better_Messages()->functions->add_hash_arg('conversation/' . $result['thread_id'], ['scrollToContainer' => '' ], $url );

                wp_redirect($url);
                exit;
            }
        }

        public function hide_admin_notices_on_bm_pages(){
            $screen = get_current_screen();
            if( ! $screen || strpos( $screen->id, 'better-messages' ) === false ){
                return;
            }

            remove_all_actions( 'admin_notices' );
            remove_all_actions( 'all_admin_notices' );
        }

        public function admin_notice(){
            $screen = get_current_screen();
            if( $screen && strpos( $screen->id, 'better-messages' ) !== false ){
                return;
            }

            if( Better_Messages()->functions->has_voice_messages_addon() && ! Better_Messages()->functions->voice_messages_addon_supported() ){
                echo '<div class="notice notice-warning">';
                echo '<p><b>Better Messages</b> ' . esc_html( Better_Messages()->version ) . ' ' . esc_html_x( 'needs Voice and Video Messages 2.0 or newer. Until the add-on is updated, voice and video messages cannot be recorded or played.', 'Admin notice', 'bp-better-messages' ) . '</p>';
                echo '</div>';
            }

            if( current_user_can( 'manage_options' ) && Better_Messages_Get_Started()->messages_page_missing() ){
                $this->messages_page_notice();
            }

            if( class_exists('BuddyPress') || defined('ultimatemember_version') ){
                if( ! bm_bp_is_active('messages') && ! defined('ultimatemember_version') ) {
                    $url = admin_url('options-general.php?page=bp-components');
                    if( defined('BP_PLATFORM_VERSION') ){
                        $url = admin_url('admin.php?page=bp-components');
                    }
                    echo '<div class="notice notice-error">';
                    echo '<p><b>Better Messages</b> require <b>BuddyPress</b> <b>Messages Component</b> to be active. <a href="'.$url.'">Activate</a></p>';
                    echo '</div>';
                }
            }
        }

        private function messages_page_notice(){
            $config = array(
                'url'        => esc_url_raw( rest_url( 'better-messages/v1/admin/settings/createPage' ) ),
                'nonce'      => wp_create_nonce( 'wp_rest' ),
                'getStarted' => admin_url( 'admin.php?page=better-messages#/get-started' ),
                'label'      => _x( 'Create the Messages page', 'Admin notice', 'bp-better-messages' ),
                'busy'       => _x( 'Creating the page...', 'Admin notice', 'bp-better-messages' ),
                'done'       => _x( 'The Messages page is ready. Members read and answer their messages there.', 'Admin notice', 'bp-better-messages' ),
                'view'       => _x( 'View the page', 'Admin notice', 'bp-better-messages' ),
                'next'       => _x( 'Get started', 'Admin notice', 'bp-better-messages' ),
                'failed'     => _x( 'The page could not be created. Choose a page in the settings instead.', 'Admin notice', 'bp-better-messages' ),
            );

            echo '<div class="notice notice-warning" id="bm-messages-page-notice">';
            echo '<p><strong>Better Messages</strong> ' . esc_html_x( 'needs a page where members read and answer their messages.', 'Admin notice', 'bp-better-messages' ) . '</p>';
            echo '<p class="wordplus-notice-actions"><button type="button" class="button button-primary bm-create-messages-page">' . esc_html( $config['label'] ) . '</button> ';
            echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=better-messages#/general' ) ) . '">' . esc_html_x( 'Choose an existing page', 'Admin notice', 'bp-better-messages' ) . '</a></p>';
            echo '</div>';

            wp_print_inline_script_tag( '(function(d,c){'
                . 'var n=d.getElementById("bm-messages-page-notice");if(!n)return;'
                . 'var b=n.querySelector(".bm-create-messages-page"),p=n.getElementsByTagName("p");'
                . 'var link=function(href,text,primary){var a=d.createElement("a");a.className="button"+(primary?" button-primary":"");a.href=href;a.textContent=text;return a;};'
                . 'b.addEventListener("click",function(){'
                . 'b.disabled=true;b.textContent=c.busy;'
                . 'fetch(c.url,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":c.nonce},body:JSON.stringify({target:"chatPage"})})'
                . '.then(function(r){return r.json().then(function(j){if(!r.ok||!j.pageUrl)throw j;return j;});})'
                . '.then(function(j){n.className="notice notice-success";p[0].textContent=c.done;p[1].textContent="";p[1].appendChild(link(j.pageUrl,c.view,true));p[1].appendChild(d.createTextNode(" "));p[1].appendChild(link(c.getStarted,c.next,false));})'
                . '.catch(function(){b.disabled=false;b.textContent=c.label;p[0].textContent=c.failed;});'
                . '});'
                . '})(document,' . wp_json_encode( $config ) . ');' );
        }

        public function chat_page($content){
            $page_id = (int) get_the_ID();
            $chat_page_id = Better_Messages()->settings['chatPage'];
            $guest_chat_page_id = Better_Messages()->guests->guest_chat_page_id();

            $candidate_ids = array();
            if( is_numeric( $chat_page_id ) && (int) $chat_page_id > 0 ){
                $candidate_ids[] = (int) $chat_page_id;
            }
            if( $guest_chat_page_id ){
                $candidate_ids[] = $guest_chat_page_id;
            }

            if( empty( $candidate_ids ) ) return $content;

            if( defined('ICL_LANGUAGE_CODE') ){
                foreach( $candidate_ids as $i => $cid ){
                    $candidate_ids[ $i ] = (int) apply_filters( 'wpml_object_id', $cid, 'page', true, ICL_LANGUAGE_CODE );
                }
            }

            if( ! in_array( $page_id, $candidate_ids, true ) ) return $content;

            if( ! is_user_logged_in() && ! Better_Messages()->guests->page_access() ){
                $messages_content = Better_Messages()->functions->render_login_form();

                if( strpos($content, '[bp-better-messages]') !== FALSE ){
                    return str_replace( '[bp-better-messages]', $messages_content, $content );
                } else {
                    return $messages_content;
                }
            }

            if( function_exists('pmpro_has_membership_access') ) {
                $hasaccess = pmpro_has_membership_access(NULL, NULL, false);

                if( ! $hasaccess ) return $content;
            }

            $messages_content = Better_Messages()->guests->embedded_for_visitors( Better_Messages()->functions->get_page() );

            if( strpos($content, '[bp-better-messages]') !== FALSE || strpos($content, 'wp-block-better-messages-user-inbox') !== FALSE ){
                $content = str_replace( '[bp-better-messages]', $messages_content, $content );
            } else {
                $content = $messages_content;
            }

            return $content;
        }

        public function pause_chat_page_for_avada_section(){
            if( ! function_exists( 'Fusion_Template_Builder' ) ) return;

            $builder = Fusion_Template_Builder();

            if( ! method_exists( $builder, 'get_current_override_name' ) || $builder->get_current_override_name() === 'content' ) return;

            remove_filter( 'the_content', array( $this, 'chat_page' ), 12 );
        }

        public function resume_chat_page_after_avada_section(){
            add_filter( 'the_content', array( $this, 'chat_page' ), 12 );
        }

        public function exclude_attachments_global( $query ){

            if( Better_Messages()->settings['attachmentsHide'] === '1' ) {
                if( is_admin() && $query->is_main_query()  && ( isset( $query->query['post_type'] )  && $query->query['post_type'] === 'attachment' ) ) {
                    $meta_query = $query->get('meta_query');
                    if( ! is_array($meta_query) ) $meta_query = array();

                    $meta_query[] = array(
                        'key'     => 'bp-better-messages-attachment',
                        'value'   => '1',
                        'compare' => 'NOT EXISTS'
                    );

                    $query->set('meta_query', $meta_query);
                }
            }

            if( ! is_admin() && $query->is_main_query() && isset( $query->query['pagename'] ) ){
                $meta_query = $query->get('meta_query');
                if( ! is_array($meta_query) ) $meta_query = array();

                $meta_query[] = array(
                    'key'     => 'bp-better-messages-attachment',
                    'value'   => '1',
                    'compare' => 'NOT EXISTS'
                );

                $query->set('meta_query', $meta_query);
            }

        }

        public function exclude_attachments_rest( $args ){
            if( current_user_can( 'manage_options' ) ) return $args;

            $meta_query = isset( $args['meta_query'] ) ? $args['meta_query'] : array();

            if( ! is_array( $meta_query ) ) $meta_query = array();

            $meta_query[] = array(
                'key'     => 'bp-better-messages-attachment',
                'value'   => '1',
                'compare' => 'NOT EXISTS'
            );

            $args['meta_query'] = $meta_query;

            return $args;
        }

        function exclude_attachments($query){
            if( isset( $query['meta_query'] ) ) {
                $meta_query = $query['meta_query'];
            } else {
                $meta_query = array();
            }

            if( ! is_array($meta_query) ) $meta_query = array();

            $meta_query[] = array(
                'key'     => 'bp-better-messages-attachment',
                'value'   => '1',
                'compare' => 'NOT EXISTS'
            );

            $query['meta_query'] = $meta_query;

            return $query;
        }

        function cron_intervals( $schedules )
        {
            $schedules[ 'fifteen_minutes' ] = array(
                'interval' => 60 * 15,
                'display'  => 'Every Fifteen Minutes',
            );

            $schedules[ 'one_minute' ] = array(
                'interval' => 60,
                'display'  => 'Every Minute' ,
            );

            $schedules[ 'ba_every_five_minutes' ] = array(
                'interval' => 60 * 5,
                'display'  => 'Every Five Minutes',
            );

            $notifications_interval = (int) Better_Messages()->settings['notificationsInterval'];
            if( $notifications_interval < 1 ) $notifications_interval = 1;

            $schedules['bp_better_messages_notifications'] = array(
                'interval' => 60 * $notifications_interval,
                'display' => 'Better Messages Notifications Interval',
            );

            $schedules['better_messages_cleaner_job'] = array(
                'interval' => 60 * 5,
                'display' => 'Better Messages Cleaner Job Interval',
            );

            $schedules['better_messages_ai_ensure_completion_job'] = array(
                'interval' => 60 * 5,
                'display' => 'Better Messages AI Bots Ensure Completion Interval',
            );

            return $schedules;
        }

    }

    if( ! class_exists('BP_Better_Messages_Hooks') ){
        class BP_Better_Messages_Hooks extends Better_Messages_Hooks {}
    }
endif;

function Better_Messages_Hooks()
{
    return Better_Messages_Hooks::instance();
}

if( ! function_exists('BP_Better_Messages_Hooks') ) {
    function BP_Better_Messages_Hooks()
    {
        return Better_Messages_Hooks();
    }
}
