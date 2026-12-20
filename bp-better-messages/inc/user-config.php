<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_User_Config' ) ):

    class Better_Messages_User_Config
    {
        public static function instance()
        {
            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_User_Config();
            }

            return $instance;
        }

        public function __construct(){
            add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
        }

        public function rest_api_init(){
            register_rest_route( 'better-messages/v1', '/userSettings', array(
                'methods' => 'GET',
                'callback' => array( $this, 'user_settings' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' )
            ) );

            register_rest_route( 'better-messages/v1', '/userSettings/save', array(
                'methods' => 'POST',
                'callback' => array( $this, 'user_settings_save' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' )
            ) );
        }

        public function user_settings( WP_REST_Request $request ){
            return $this->get_user_settings();
        }

        public function has_presence_lines( $user_id ){
            if( (int) $user_id === 0 || ! Better_Messages()->realtime || ! isset( Better_Messages()->websocket ) ) {
                return false;
            }

            if( get_option( 'better_messages_presence_hook_rooms', '0' ) !== '1' ) {
                return false;
            }

            $chats = Better_Messages_Chats();

            foreach( Better_Messages()->websocket->presence_hook_rooms() as $thread_id ) {
                $chat_id = (int) Better_Messages()->functions->get_thread_meta( $thread_id, 'chat_id' );

                if( $chat_id > 0 && ! $chats->is_guest_kept_out( $user_id, $chat_id ) && $chats->user_can_read( $user_id, $chat_id ) ) {
                    return true;
                }
            }

            return false;
        }

        public function has_call_join_notice(){
            if( ! function_exists( 'Better_Messages_Calls_Group' ) ) {
                return false;
            }

            $settings = Better_Messages()->settings;

            if( ( $settings['groupCallsPreJoin'] ?? '1' ) !== '1' ) {
                return false;
            }

            return $this->has_group_calls();
        }

        public function has_call_recording_notice(){
            if( ! function_exists( 'Better_Messages_Calls_Group' ) || ! function_exists( 'wordplus_recording' ) ) {
                return false;
            }

            $recording = wordplus_recording()->settings();

            if( empty( $recording['enabled'] ) || ( $recording['tell'] ?? '' ) !== 'notice' ) {
                return false;
            }

            return $this->has_group_calls();
        }

        private function tab_indicators_on(){
            $settings = Better_Messages()->settings;

            return $settings['titleNotifications'] === '1'
                || $settings['tabFavicon'] === '1'
                || $settings['tabTitleBlink'] === '1'
                || trim( (string) $settings['tabTitleSymbol'] ) !== '';
        }

        private function has_group_calls(){
            $settings = Better_Messages()->settings;

            return ( $settings['groupCallsThreads'] ?? '0' ) === '1'
                || ( $settings['groupAudioCallsThreads'] ?? '0' ) === '1'
                || ( $settings['groupCallsChats'] ?? '0' ) === '1'
                || ( $settings['groupAudioCallsChats'] ?? '0' ) === '1'
                || ( $settings['groupCallsGroups'] ?? '0' ) === '1'
                || ( $settings['groupAudioCallsGroups'] ?? '0' ) === '1';
        }

        public function get_who_can_start_options(){
            $options = [
                'everyone' => _x('Everyone', 'User settings', 'bp-better-messages'),
            ];

            $friends_active   = Better_Messages()->functions->is_friends_active();
            $followers_active = Better_Messages()->functions->is_followers_active();

            $only_friends     = Better_Messages()->functions->is_only_friends_mode();
            $only_followers   = Better_Messages()->functions->is_only_followers_mode();

            if( $followers_active ) {
                if( $only_followers ){
                    $options = [];
                }

                $options['only_followers'] = _x('Allow Followers', 'User settings', 'bp-better-messages');
            }

            if( $friends_active && ! $only_followers ) {
                if ( $only_friends ) {
                    $options = [];
                }

                $options['only_friends'] = _x('Allow Friends', 'User settings', 'bp-better-messages');
            }

            $options['nobody'] = _x('Nobody', 'User settings', 'bp-better-messages');

            return $options;
        }

        public function get_who_can_start_value( $user_id ){
            $options = $this->get_who_can_start_options();

            $default = 'everyone';

            $friends_active   = Better_Messages()->functions->is_friends_active();
            $followers_active = Better_Messages()->functions->is_followers_active();

            if( Better_Messages()->functions->is_only_friends_mode() ){
                $default = 'only_friends';
            } else if( Better_Messages()->functions->is_only_followers_mode()  ){
                $default = 'only_followers';
            }

            $current = Better_Messages()->functions->get_user_meta($user_id, 'bpbm_who_can_start_conversations', true);


            if( ! empty( $current ) ){
                $current = explode( ',', $current );
            } else {
                $current = explode(',', $default );
            }

            foreach( $current as $i => $item ){
                if( ! isset( $options[$item] ) ){
                    unset( $current[ $i ] );
                }
            }

            if( empty( $current ) ){
                $current = [ $default ];
            }

            return $current;
        }

        public function get_user_settings(){
            $user_id  = Better_Messages()->functions->get_current_user_id();

            $settings = [];

            if( $user_id > 0 && Better_Messages()->settings['allowUsersRestictNewThreads'] === '1' ) {
                $options = $this->get_who_can_start_options();
                $current = $this->get_who_can_start_value( Better_Messages()->functions->get_current_user_id() );

                $setting_option = [];
                foreach( $options as $key => $value ){
                    $setting_option[] = [
                        'id' => $key,
                        'label' => $value,
                        'value' => $key,
                        'checked' => in_array($key, $current),
                        'desc' => ''
                    ];
                }

                $settings[] = [
                    'id' => 'who_can_start_conversations',
                    'title' => _x('Who can start private conversations with you?', 'User settings', 'bp-better-messages'),
                    'type' => 'checkboxes_radio',
                    'options' => $setting_option
                ];
            }

            if( $user_id !== 0 && Better_Messages()->settings['allowEnterToSendControl'] === '1' ) {
                $enter_to_send = Better_Messages()->functions->is_enter_to_send_enabled( $user_id );

                $settings[] = [
                    'id' => 'enter_to_send',
                    'title' => _x('How do you want to send messages on desktop?', 'User settings', 'bp-better-messages'),
                    'type' => 'radio',
                    'options' => [
                        [
                            'id' => 'enter',
                            'label' => _x('Send with Enter', 'User settings', 'bp-better-messages'),
                            'value' => 'enter',
                            'checked' => $enter_to_send,
                            'desc' => _x('Shift+Enter starts a new line. Best for quick back and forth chatting.', 'User settings', 'bp-better-messages')
                        ],
                        [
                            'id' => 'shift_enter',
                            'label' => _x('Send with Shift+Enter', 'User settings', 'bp-better-messages'),
                            'value' => 'shift_enter',
                            'checked' => ! $enter_to_send,
                            'desc' => _x('Enter starts a new line. Best if you often write longer messages over several lines.', 'User settings', 'bp-better-messages')
                        ]
                    ]
                ];
            }

            if( $user_id !== 0 && Better_Messages()->requests->members_choose() ) {
                $requests_choice = Better_Messages()->requests->member_choice( $user_id );

                $settings[] = [
                    'id'      => 'message_requests',
                    'title'   => _x('Messages from people you have not talked to', 'User settings', 'bp-better-messages'),
                    'type'    => 'radio',
                    'options' => [
                        [
                            'id'      => 'message_requests_requests',
                            'label'   => _x('Keep them in Message requests', 'User settings', 'bp-better-messages'),
                            'value'   => 'requests',
                            'checked' => $requests_choice === 'requests',
                            'desc'    => _x('No notification until you accept them, and they do not know you saw them', 'User settings', 'bp-better-messages')
                        ],
                        [
                            'id'      => 'message_requests_deliver',
                            'label'   => _x('Deliver them as usual', 'User settings', 'bp-better-messages'),
                            'value'   => 'deliver',
                            'checked' => $requests_choice === 'deliver',
                            'desc'    => _x('They notify you like any other conversation', 'User settings', 'bp-better-messages')
                        ]
                    ]
                ];
            }

            $notifications_options = [];

            $notifications_interval = (int) Better_Messages()->settings['notificationsInterval'];
            if( $user_id > 0 && $notifications_interval > 0 ) {
                $email_scope  = Better_Messages()->notification_levels->get_user_email_scope( $user_id );
                $offer_direct = Better_Messages()->notification_levels->can_have_group_conversations( $user_id );

                $email_options = [
                    [
                        'id'      => 'email_scope_all',
                        'label'   => _x('All my notifications', 'User settings', 'bp-better-messages'),
                        'value'   => 'all',
                        'checked' => $email_scope === 'all' || ( $email_scope === 'direct' && ! $offer_direct ),
                        'desc'    => _x('An email about the unread messages of every conversation that notifies you, while you are offline.', 'User settings', 'bp-better-messages')
                    ]
                ];

                if( $offer_direct ) {
                    $email_options[] = [
                        'id'      => 'email_scope_direct',
                        'label'   => _x('Only one-to-one conversations, mentions and replies', 'User settings', 'bp-better-messages'),
                        'value'   => 'direct',
                        'checked' => $email_scope === 'direct',
                        'desc'    => _x('Group conversations and chat rooms email you only when someone mentions you or replies to your message.', 'User settings', 'bp-better-messages')
                    ];
                }

                $email_options[] = [
                    'id'      => 'email_scope_off',
                    'label'   => _x('Off', 'User settings', 'bp-better-messages'),
                    'value'   => 'off',
                    'checked' => $email_scope === 'off',
                    'desc'    => _x('No emails about new messages.', 'User settings', 'bp-better-messages')
                ];

                $settings[] = [
                    'id'      => 'email_scope',
                    'title'   => _x('Email notifications', 'User settings', 'bp-better-messages'),
                    'type'    => 'radio',
                    'options' => $email_options
                ];
            }

            if( $user_id < 0 && Better_Messages()->guests->email_mailable( Better_Messages()->guests->get_guest_user( $user_id ) ) ) {
                $settings[] = [
                    'id'      => 'guest_email',
                    'title'   => _x('Email notifications', 'User settings', 'bp-better-messages'),
                    'type'    => 'checkboxes',
                    'options' => [
                        [
                            'id'      => 'email_unread',
                            'label'   => _x('Email me about unread messages', 'Profile dialog', 'bp-better-messages'),
                            'value'   => 'yes',
                            'checked' => Better_Messages()->functions->get_user_meta( $user_id, 'bm_email_unread', true ) !== 'no',
                            'desc'    => _x('Get an email about unread messages while you are away.', 'User settings', 'bp-better-messages')
                        ]
                    ]
                ];
            }

            if( $user_id !== 0 && Better_Messages()->settings['allowOnSiteNotificationControl'] === '1' ) {
                $notifications_options[] = [
                    'id' => 'onsite_notifications',
                    'label' => _x('Show a popup when a new message arrives', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => Better_Messages()->functions->is_onsite_notification_enabled( $user_id ),
                    'desc' => _x('When enabled, a notification popup appears on the page when you receive a new message and the conversation is not open.', 'User settings', 'bp-better-messages')
                ];
            }

            if( $user_id !== 0 && Better_Messages()->settings['allowTabNotificationControl'] === '1' && $this->tab_indicators_on() ) {
                $notifications_options[] = [
                    'id' => 'tab_notifications',
                    'label' => _x('Show unread messages in the browser tab', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => Better_Messages()->functions->is_tab_notification_enabled( $user_id ),
                    'desc' => _x('When enabled, the browser tab of the site shows the number of unread messages in its title or on its icon.', 'User settings', 'bp-better-messages')
                ];
            }

            if( $user_id !== 0 && Better_Messages()->settings['allowSoundDisable'] === '1' && (int) Better_Messages()->settings['notificationSound'] > 0 ) {
                $notifications_options[] = [
                    'id' => 'sound_notifications',
                    'label' => _x('Disable new message sound notification', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => (Better_Messages()->functions->get_user_meta($user_id, 'bpbm_disable_sound_notification', true) === 'yes'),
                    'desc' => _x('When enabled, you will not hear a sound when a new message is received.', 'User settings', 'bp-better-messages'),
                    'positive' => [
                        'label' => _x('Play a sound when a new message arrives', 'User settings', 'bp-better-messages'),
                        'desc'  => ''
                    ]
                ];
            }

            if( $user_id !== 0 && Better_Messages()->settings['allowSoundDisable'] === '1' && (int) Better_Messages()->settings['sentSound'] > 0 ) {
                $notifications_options[] = [
                    'id' => 'sent_sound_notifications',
                    'label' => _x('Disable sound when sending a message', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => (Better_Messages()->functions->get_user_meta($user_id, 'bm_disable_sent_sound', true) === 'yes'),
                    'desc' => _x('When enabled, you will not hear a sound when you send a message.', 'User settings', 'bp-better-messages'),
                    'positive' => [
                        'label' => _x('Play a sound when you send a message', 'User settings', 'bp-better-messages'),
                        'desc'  => ''
                    ]
                ];
            }

            if( $user_id > 0 && Better_Messages()->settings['enablePushNotifications'] === '1' && ! apply_filters( 'better_messages_3rd_party_push_active', false ) ){
                $notifications_options[] = [
                    'id'    => 'push_notifications',
                    'label' => _x('Browser push notifications', 'User settings', 'bp-better-messages'),
                    'desc'  => _x('Get notified about new messages even when the site is not open in your browser.', 'User settings', 'bp-better-messages')
                ];
            }

            if( count($notifications_options) > 0 ) {
                $settings[] = [
                    'id' => 'notifications',
                    'title' => _x('Notifications', 'User settings', 'bp-better-messages'),
                    'type' => 'checkboxes',
                    'options' => $notifications_options
                ];
            }

            if( $this->has_presence_lines( $user_id ) ) {
                $settings[] = [
                    'id'      => 'chat_rooms',
                    'title'   => _x('Chat rooms', 'User settings', 'bp-better-messages'),
                    'type'    => 'checkboxes',
                    'options' => [
                        [
                            'id'      => 'hide_presence_lines',
                            'label'   => _x('Hide who entered and left the room', 'User settings', 'bp-better-messages'),
                            'value'   => 'yes',
                            'checked' => Better_Messages()->functions->get_user_meta( $user_id, 'bm_hide_presence_lines', true ) === 'yes',
                            'desc'    => _x('In presence-based chat rooms you will not see the messages that someone entered or left the room.', 'User settings', 'bp-better-messages')
                        ]
                    ]
                ];
            }

            $calls_options = [];

            if( $user_id !== 0 && $this->has_call_join_notice() ) {
                $calls_options[] = [
                    'id' => 'call_join_notice',
                    'label' => _x('Show the reminder when joining a call with the microphone and camera off', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => Better_Messages()->functions->get_user_meta( $user_id, 'bm_call_join_notice', true ) !== 'no',
                    'desc' => _x('A note over the call controls says they are off and how to turn them on.', 'User settings', 'bp-better-messages')
                ];
            }

            if( $user_id !== 0 && $this->has_call_recording_notice() ) {
                $calls_options[] = [
                    'id' => 'call_recording_notice',
                    'label' => _x('Show a notice when a call I am in is recorded', 'User settings', 'bp-better-messages'),
                    'value' => 'yes',
                    'checked' => Better_Messages()->functions->get_user_meta( $user_id, 'bm_call_recording_notice', true ) !== 'no',
                    'desc' => _x('Off, the REC mark beside the call controls still shows while a call is recorded.', 'User settings', 'bp-better-messages')
                ];
            }

            if( count( $calls_options ) > 0 ) {
                $settings[] = [
                    'id' => 'calls',
                    'title' => _x('Calls', 'User settings', 'bp-better-messages'),
                    'type' => 'checkboxes',
                    'options' => $calls_options
                ];
            }

            return apply_filters('better_messages_user_config', $settings, $user_id);
        }

        public function user_settings_save( WP_REST_Request $request ){
            $user_id = Better_Messages()->functions->get_current_user_id();

            $option  = sanitize_text_field( $request->get_param('option') );
            $value   = sanitize_text_field( $request->get_param('value') );

            $message = _x('Saved successfully', 'User settings', 'bp-better-messages');

            switch( $option ){
                case 'email_notifications':
                    $new_value = ( $value === 'false' ) ? 'no' : 'yes';
                    Better_Messages()->notifications->user_emails_enabled_update( $user_id, $new_value );

                    if( $new_value === 'no' ){
                        Better_Messages()->functions->delete_user_meta( $user_id, 'bm_email_scope' );
                    }
                    break;
                case 'email_scope':
                    if( $user_id > 0 && in_array( $value, array( 'all', 'direct', 'off' ), true ) ){
                        Better_Messages()->notification_levels->set_user_email_scope( $user_id, $value );
                    }
                    break;
                case 'email_unread':
                    if( $user_id < 0 && Better_Messages()->guests->email_mailable( Better_Messages()->guests->get_guest_user( $user_id ) ) ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_email_unread', ( $value === 'false' ) ? 'no' : 'yes' );
                    }
                    break;
                case 'message_requests':
                    if( $user_id !== 0 && Better_Messages()->requests->members_choose() ){
                        Better_Messages()->requests->set_member_choice( $user_id, (string) $value );
                    }
                    break;
                case 'who_can_start_conversations':
                    Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_who_can_start_conversations', $value );
                    break;
                case 'onsite_notifications':
                    $new_value = ( $value === 'false' ) ? 'no' : 'yes';
                    Better_Messages()->functions->update_user_meta( $user_id, 'bm_onsite_notification', $new_value );
                    break;
                case 'tab_notifications':
                    if( Better_Messages()->settings['allowTabNotificationControl'] === '1' ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_tab_notifications', ( $value === 'false' ) ? 'no' : 'yes' );
                    }
                    break;
                case 'enter_to_send':
                    if( $value === 'enter' || $value === 'shift_enter' ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_enter_to_send', ( $value === 'enter' ) ? 'yes' : 'no' );
                    }
                    break;
                case 'sent_sound_notifications':
                    $new_value = ( $value === 'false' ) ? 'no' : 'yes';
                    Better_Messages()->functions->update_user_meta( $user_id, 'bm_disable_sent_sound', $new_value );
                    break;
                case 'sound_notifications':
                    $new_value = ( $value === 'false' ) ? 'no' : 'yes';
                    Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_disable_sound_notification', $new_value );
                    break;
                case 'call_join_notice':
                    if( $user_id !== 0 ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_call_join_notice', ( $value === 'false' ) ? 'no' : 'yes' );
                    }
                    break;
                case 'hide_presence_lines':
                    if( $user_id !== 0 ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_hide_presence_lines', ( $value === 'false' ) ? 'no' : 'yes' );
                    }
                    break;
                case 'call_recording_notice':
                    if( $user_id !== 0 ){
                        Better_Messages()->functions->update_user_meta( $user_id, 'bm_call_recording_notice', ( $value === 'false' ) ? 'no' : 'yes' );
                    }
                    break;
                case 'online_status':
                    Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_online_status', $value );
                    Better_Messages()->users->update_last_changed( $user_id );
                    if( class_exists('Better_Messages_WebSocket') ){
                        $message = Better_Messages()->functions->rest_user_item( $user_id );
                    }
                    break;
                case 'invisible':
                    if( ! class_exists( 'Better_Messages_Invisible' ) || ! Better_Messages_Invisible()->can_use( $user_id ) ){
                        return new WP_Error( 'better_messages_invisible_not_allowed', _x( 'You cannot appear offline on this site', 'Invisible mode', 'bp-better-messages' ), [ 'status' => 403 ] );
                    }

                    $on = $value !== 'false' && $value !== '0' && $value !== '';

                    if( ! Better_Messages_Invisible()->set( $user_id, $on ) ){
                        return new WP_Error( 'better_messages_invisible_failed', _x( 'Your online status could not be changed. Please try again later.', 'Invisible mode', 'bp-better-messages' ), [ 'status' => 503 ] );
                    }

                    $message = $on
                        ? _x( 'You appear offline now', 'Invisible mode', 'bp-better-messages' )
                        : _x( 'You appear online again', 'Invisible mode', 'bp-better-messages' );
                    break;
                case 'auto_away':
                    if( ! class_exists( 'Better_Messages_Auto_Away' ) ){
                        return new WP_Error( 'better_messages_auto_away_not_allowed', _x( 'You cannot change when you are shown as away on this site', 'User settings', 'bp-better-messages' ), [ 'status' => 403 ] );
                    }

                    $saved = Better_Messages_Auto_Away()->save( $user_id, $value );

                    if( is_wp_error( $saved ) ){
                        return $saved;
                    }
                    break;
            }

            do_action( 'better_messages_user_setting_saved', $option, $value, $user_id );

            return [
                'message' => $message,
                'quiet'   => $message === _x('Saved successfully', 'User settings', 'bp-better-messages')
            ];
        }
    }

    function Better_Messages_User_Config(){
        return Better_Messages_User_Config::instance();
    }

endif;
