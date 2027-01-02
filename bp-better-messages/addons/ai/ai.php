<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_AI' ) ) {
    class Better_Messages_AI
    {
        const AUDIO_MODEL = 'gpt-audio-1.5';

        const STOPPING_AUDIO_MODELS = '/^gpt-(audio(-mini)?|4o(-mini)?-audio(-preview)?)(-\d{4}-\d{2}-\d{2})?$/';

        public $api;
        public $failures = null;
        public $tools = null;
        public $knowledge = null;
        public $retry = null;
        public $caps = null;
        public $accounts = null;
        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_AI();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'init',      array( $this, 'register_post_type' ) );
            add_filter( 'better_messages_rest_thread_item', array( $this, 'rest_thread_item'), 20, 5 );
            add_filter('better_messages_get_user_roles', array($this, 'get_user_roles'), 10, 2 );
            add_filter( 'bp_better_messages_pre_format_message', array( $this, 'strip_ai_marker' ), 1, 4 );
            add_filter( 'better_messages_get_chat_rooms', array( $this, 'chat_rooms_bots' ), 10, 2 );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'disclosure_script_variables' ) );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'disclosure_message_meta' ), 13, 4 );
            add_filter( 'better_messages_email_author_name', array( $this, 'disclosure_email_author' ), 10, 3 );

            if ( self::available() ) {
                require_once "api/provider-interface.php";
                require_once "api/provider-factory.php";
                if ( file_exists( __DIR__ . '/api/cloud-ai.php' ) ) {
                    require_once "api/cloud-ai.php";
                }
                require_once "api/open-ai.php";
                require_once "api/anthropic.php";
                require_once "api/gemini.php";
                require_once __DIR__ . '/api/compatible.php';
                require_once "summarization.php";
                require_once __DIR__ . '/failures.php';
                require_once __DIR__ . '/tools.php';
                require_once __DIR__ . '/knowledge.php';
                require_once __DIR__ . '/retry.php';
                require_once __DIR__ . '/caps.php';

                $this->failures = Better_Messages_AI_Failures::instance();
                $this->tools    = Better_Messages_AI_Tools::instance();
                $this->knowledge = Better_Messages_AI_Knowledge::instance();
                $this->retry     = Better_Messages_AI_Retry::instance();
                $this->caps      = Better_Messages_AI_Caps::instance();
                $this->api = Better_Messages_OpenAI_API::instance();
                Better_Messages_AI_Summarization::instance();

                add_action( 'init', array( $this, 'register_event' ) );
                add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
                add_action( 'save_post', array( $this, 'save_post' ), 1, 2 );

                add_action( 'better_messages_message_sent', array( $this, 'on_message_sent'), 10, 1 );
                add_action( 'better_messages_message_reply', array( $this, 'on_message_reply'), 10, 2 );
                add_action( 'better_messages_before_message_delete', array( $this, 'before_delete_message' ), 10 , 3 );

                add_action( 'bp_better_messages_new_thread_created', array( $this, 'on_new_thread_created'), 10, 2 );
                add_filter( 'better_messages_ai_bot_instruction', array( $this, 'apply_placeholders_to_instruction' ), 10, 3 );
                add_filter( 'better_messages_can_send_message', array( $this, 'block_reply_if_needed' ), 20, 3 );
                add_filter( 'better_messages_can_send_message', array( $this, 'check_ai_bot_balance' ), 21, 3 );
                add_action( 'better_messages_before_new_thread',  array( $this, 'restrict_new_thread_if_needed'), 10, 2 );
                add_action( 'better_messages_before_new_thread',  array( $this, 'check_ai_bot_new_thread_balance'), 11, 2 );
                add_action( 'better_messages_ai_response_completed', array( $this, 'charge_for_ai_response' ), 10, 5 );

                add_filter( 'better_messages_search_user_results', array( $this, 'add_bots_to_search_results' ), 10, 3 );
                add_action('better_messages_ai_bot_ensure_completion', array( $this, 'ai_bot_ensure_completion'), 10, 2 );
                add_action('better_messages_ai_ensure_completion_job', array( $this->api, 'ensureResponseCompletionJob' ) );

                add_action( 'admin_init', array( $this, 'adopt_typed_keys' ) );

                $moderationProvider = Better_Messages()->settings['aiModerationProvider'] ?? 'openai';
                $moderationEnabled  = Better_Messages()->settings['aiModerationEnabled'] === '1';
                $moderationAvailable = $moderationEnabled && ( ( $moderationProvider === 'bm' && Better_Messages()->functions->can_use_premium_code() )
                    || ( $moderationProvider === 'openai' && Better_Messages_AI_Provider_Factory::has_key( 'openai' ) ) );

                if( $moderationEnabled && $moderationAvailable ) {
                    add_action( 'better_messages_before_message_send', array( $this, 'moderate_message_content' ), 15, 2 );
                    add_action( 'better_messages_before_new_thread', array( $this, 'moderate_message_content' ), 15, 2 );
                    add_action( 'better_messages_message_sent', array( $this, 'schedule_background_moderation' ), 10, 1 );
                    add_action( 'better_messages_message_pending', array( $this, 'schedule_background_moderation' ), 10, 1 );
                    add_action( 'better_messages_ai_moderate_message', array( $this, 'run_background_moderation' ), 10, 1 );

                    if ( $moderationProvider === 'bm' ) {
                        add_action( 'better_messages_ai_ensure_completion_job', array( $this, 'retry_pending_moderation' ) );
                    }
                }

                list( $transcriptionProvider, $transcriptionAvailable ) = class_exists( 'BP_Better_Messages_Voice_Messages' ) ? $this->is_transcription_available() : array( '', false );

                if ( $transcriptionAvailable && class_exists( 'BP_Better_Messages_Voice_Messages' ) ) {
                    add_filter( 'better_messages_rest_message_meta', array( $this, 'voice_transcription_meta' ), 12, 4 );
                    add_action( 'better_messages_message_sent', array( $this, 'mark_voice_transcription_pending' ), 5, 1 );

                    if ( $transcriptionProvider === 'bm' ) {
                        add_action( 'better_messages_ai_ensure_completion_job', array( $this, 'retry_pending_transcriptions' ) );
                    }
                }

                if ( Better_Messages()->settings['aiTranslationEnabled'] === '1' && $this->is_translation_available() ) {
                    add_filter( 'better_messages_rest_message_meta', array( $this, 'translation_message_meta' ), 13, 4 );
                    add_filter( 'better_messages_user_config', array( $this, 'translation_user_config' ), 10, 2 );
                    add_action( 'better_messages_user_setting_saved', array( $this, 'translation_user_setting_saved' ), 10, 3 );
                    add_action( 'better_messages_cloud_ai_translate_result', array( $this, 'handle_translate_callback' ), 10, 2 );
                    add_action( 'better_messages_message_edited', array( $this, 'retranslate_on_edit' ), 10, 2 );
                    add_action( 'better_messages_message_sent', array( $this, 'translate_on_send_mark' ), 5, 1 );
                    add_action( 'better_messages_message_sent', array( $this, 'translate_on_send_dispatch' ), 20, 1 );
                    add_action( 'better_messages_ai_ensure_completion_job', array( $this, 'retry_pending_translations' ) );
                    add_filter( 'better_messages_can_translate_thread', array( $this, 'can_translate_thread' ), 10, 3 );
                    add_filter( 'better_messages_thread_is_translated', array( $this, 'thread_is_translated' ), 10, 4 );
                    add_filter( 'better_messages_translation_language', array( $this, 'filter_translation_language' ), 10, 2 );
                    add_filter( 'bp_better_messages_script_variable', array( $this, 'translation_script_vars' ), 10, 1 );
                }
            }
        }

        public function register_event()
        {
            Better_Messages_Worker()->add_task( 'better_messages_ai_ensure_completion_job', 5 * MINUTE_IN_SECONDS );
        }

        const KEY_SETTINGS = array(
            'openAiApiKey'    => 'openai',
            'anthropicApiKey' => 'anthropic',
            'geminiApiKey'    => 'gemini',
        );

        public static function available()
        {
            if ( ! function_exists( 'wordplus_ai_status' ) ) {
                return false;
            }

            $status = wordplus_ai_status();

            return ! empty( $status['available'] );
        }

        public static function status()
        {
            if ( function_exists( 'wordplus_ai_status' ) ) {
                return wordplus_ai_status();
            }

            return array( 'available' => false, 'reason' => 'missing', 'php' => PHP_VERSION, 'needs' => '', 'message' => '' );
        }

        public static function seal_typed_keys()
        {
            $ai = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;

            if ( ! $ai ) {
                return null;
            }

            $sealed = array( 'site' => array(), 'bots' => array() );
            $stored = get_option( 'bp-better-chat-settings', array() );

            if ( is_array( $stored ) ) {
                $changed = false;

                foreach ( self::KEY_SETTINGS as $setting => $provider ) {
                    $typed = isset( $stored[ $setting ] ) ? trim( (string) $stored[ $setting ] ) : '';

                    if ( $typed === '' ) {
                        continue;
                    }

                    if ( $ai->keys()->adopt( $provider, $typed, '', 'better-messages' ) ) {
                        $stored[ $setting ] = '';
                        $sealed['site'][]   = $provider;
                        $changed            = true;
                    }
                }

                if ( $changed ) {
                    update_option( 'bp-better-chat-settings', $stored );

                    foreach ( array_keys( self::KEY_SETTINGS ) as $setting ) {
                        if ( isset( Better_Messages()->settings[ $setting ] ) ) {
                            Better_Messages()->settings[ $setting ] = '';
                        }
                    }
                }
            }

            $bots = get_posts( array(
                'post_type'        => 'bm-ai-chat-bot',
                'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
                'numberposts'      => -1,
                'fields'           => 'ids',
                'suppress_filters' => true,
            ) );

            foreach ( $bots as $bot_id ) {
                if ( self::seal_bot_key( (int) $bot_id ) ) {
                    $sealed['bots'][] = (int) $bot_id;
                }
            }

            return $sealed;
        }

        public static function seal_bot_key( $bot_id )
        {
            $ai       = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;
            $settings = get_post_meta( $bot_id, 'bm-ai-chat-bot-settings', true );

            if ( ! $ai || ! is_array( $settings ) || empty( $settings['apiKey'] ) || trim( (string) $settings['apiKey'] ) === '' ) {
                return false;
            }

            $provider = ! empty( $settings['provider'] ) ? (string) $settings['provider'] : 'openai';

            if ( ! $ai->keys()->adopt( $provider, $settings['apiKey'], Better_Messages_AI_Provider::owner( $bot_id ), 'better-messages' ) ) {
                return false;
            }

            $settings['apiKey'] = '';
            update_post_meta( $bot_id, 'bm-ai-chat-bot-settings', $settings );

            return true;
        }

        public function adopt_typed_keys()
        {
            foreach ( array_keys( self::KEY_SETTINGS ) as $setting ) {
                if ( ! empty( Better_Messages()->settings[ $setting ] ) ) {
                    self::seal_typed_keys();
                    return;
                }
            }
        }

        public function get_user_roles( $roles, $user_id )
        {
            if( $user_id < 0 ){
                $bot_id = Better_Messages()->guests->get_bot_id( $user_id );

                if( $bot_id > 0 && $this->bot_exists( $bot_id ) ){
                    $roles = ['bm-bot'];
                }
            }

            return $roles;
        }

        public function strip_ai_marker( $message, $message_id, $context, $user_id )
        {
            if ( $context === 'stack' || ! is_string( $message ) ) {
                return $message;
            }

            if ( strpos( $message, '<!-- BM-AI -->' ) !== 0 ) {
                return $message;
            }

            return substr( $message, strlen( '<!-- BM-AI -->' ) );
        }

        public function disclosure( $bot_id = 0, $thread_id = 0 )
        {
            $settings = Better_Messages()->settings;

            $line = isset( $settings['aiDisclosureLine'] ) && '1' === (string) $settings['aiDisclosureLine'] ? 'message' : 'off';
            $text = isset( $settings['aiDisclosureText'] ) ? trim( (string) $settings['aiDisclosureText'] ) : '';

            if ( '' === $text ) {
                $text = _x( 'Generated by AI', 'AI disclosure', 'bp-better-messages' );
            }

            return array(
                'badge' => isset( $settings['aiBadge'] ) && '1' === (string) $settings['aiBadge'] ? '1' : '0',
                'line'  => $line,
                'text'  => (string) apply_filters( 'better_messages_ai_disclosure_text', $text, (int) $bot_id, (int) $thread_id ),
                'label' => _x( 'AI', 'AI disclosure: the badge beside the name of a bot', 'bp-better-messages' ),
                'title' => _x( 'AI chat bot', 'AI disclosure: what the badge beside the name of a bot stands for', 'bp-better-messages' ),
            );
        }

        public function disclosure_script_variables( $vars )
        {
            $vars['aiDisclosure'] = $this->disclosure();

            return $vars;
        }

        public function disclosure_message_meta( $meta, $message_id, $thread_id, $content )
        {
            if ( ! is_string( $content ) || 0 !== strpos( $content, '<!-- BM-AI -->' ) ) {
                return $meta;
            }

            $stored = Better_Messages()->functions->get_message( $message_id );

            if ( ! $stored || (int) $stored->sender_id >= 0 || ! Better_Messages()->functions->is_ai_bot_user( (int) $stored->sender_id ) ) {
                return $meta;
            }

            if ( ! empty( Better_Messages()->functions->get_message_meta( $message_id, 'ai_response_error' ) ) ) {
                $meta['aiError'] = 1;
            } else {
                $meta['aiGenerated'] = 1;
            }

            return $meta;
        }

        public function disclosure_email_author( $name, $message, $user_id )
        {
            $sender = isset( $message->sender_id ) ? (int) $message->sender_id : 0;

            if ( $sender >= 0 || ! Better_Messages()->functions->is_ai_bot_user( $sender ) ) {
                return $name;
            }

            $disclosure = $this->disclosure( (int) Better_Messages()->guests->get_bot_id( $sender ), isset( $message->thread_id ) ? (int) $message->thread_id : 0 );

            if ( '1' !== $disclosure['badge'] && 'off' === $disclosure['line'] ) {
                return $name;
            }

            return $name . ' (' . ( 'off' === $disclosure['line'] ? $disclosure['title'] : $disclosure['text'] ) . ')';
        }

        public function add_bots_to_search_results( $users, $search, $user_id )
        {
            global $wpdb;

            $search_like = '%' . $wpdb->esc_like( $search ) . '%';

            $bot_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT `ID` FROM `" . bm_get_table('users') . "`
                WHERE `ID` < 0
                AND `ID` IN (SELECT `user_id` FROM `" . bm_get_table('roles') . "` WHERE `role` = 'bm-bot')
                AND `display_name` LIKE %s
                LIMIT 10",
                $search_like
            ) );

            foreach ( $bot_ids as $bot_user_id ) {
                $bot_user_id = intval( $bot_user_id );
                if ( ! in_array( $bot_user_id, $users ) ) {
                    $users[] = $bot_user_id;
                }
            }

            return $users;
        }

        public function restrict_new_thread_if_needed( &$args, &$errors ){
            $recipients = $args['recipients'];

            if( $recipients && count( $recipients ) === 1 ){
                $recipient_id = reset( $recipients );

                if( $recipient_id < 0 ){
                    $bot_id = Better_Messages()->guests->get_bot_id( $recipient_id );

                    if( $bot_id > 0 ){
                        if( $this->bot_exists( $bot_id ) ){
                            $bot_settings = $this->get_bot_settings( $bot_id );

                            $provider_id = ! empty( $bot_settings['provider'] ) ? $bot_settings['provider'] : 'openai';
                            $has_api_key = ! empty( $bot_settings['apiKey'] ) || Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id );

                            if( $bot_settings['enabled'] !== '1' || empty( $bot_settings['model'] ) || ! $has_api_key ){
                                $errors['bot_disabled'] = _x('The bot is currently disabled', 'AI Chat Bots', 'bp-better-messages');
                            }
                        }
                    }
                }
            }
        }

        public function on_new_thread_created( $thread_id, $message_id = null )
        {
            $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $thread_type !== 'thread'){
                return;
            }

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if( count( $recipients ) !== 2 ) {
                return;
            }

            $bot_id = 0;
            $other_user_id = 0;

            foreach ( $recipients as $user ) {
                $user_id = (int) $user->user_id;
                $candidate_bot_id = $user_id < 0 ? $this->get_bot_id_from_user( $user_id ) : false;

                if ( $candidate_bot_id && $this->bot_exists( $candidate_bot_id ) ) {
                    Better_Messages()->functions->update_thread_meta( $thread_id, 'ai_bot_thread', $candidate_bot_id );
                    $bot_id = $candidate_bot_id;
                } else {
                    $other_user_id = $user_id;
                }
            }

            if ( $bot_id > 0 && $other_user_id !== 0 ) {
                $this->maybe_send_welcome_message( $thread_id, $bot_id, $other_user_id, $message_id );
            }
        }

        public function maybe_send_welcome_message( $thread_id, $bot_id, $user_id, $message_id = null )
        {
            $settings = $this->get_bot_settings( $bot_id );
            $template = isset( $settings['welcomeMessage'] ) ? (string) $settings['welcomeMessage'] : '';

            if ( trim( $template ) === '' ) {
                return;
            }

            $text = $this->resolve_placeholders( $template, $user_id, $bot_id );
            $text = apply_filters( 'better_messages_ai_welcome_message', $text, $bot_id, $user_id, $thread_id );

            if ( trim( (string) $text ) === '' ) {
                return;
            }

            $bot_user = $this->get_bot_user( $bot_id );
            if ( ! $bot_user || empty( $bot_user->id ) ) {
                return;
            }
            $bot_user_id = -1 * (int) $bot_user->id;

            $created_at = Better_Messages()->functions->get_microtime();
            if ( $message_id ) {
                $first_message = Better_Messages()->functions->get_message( (int) $message_id );
                if ( $first_message && isset( $first_message->created_at ) ) {
                    $created_at = (int) $first_message->created_at - 10;
                }
            }

            Better_Messages()->functions->new_message( array(
                'sender_id'    => $bot_user_id,
                'thread_id'    => $thread_id,
                'content'      => '<!-- BM-AI -->' . $text,
                'count_unread' => false,
                'send_push'    => false,
                'mobile_push'  => false,
                'send_global'  => false,
                'created_at'   => $created_at,
                'updated_at'   => $created_at,
                'meta_data'    => array(
                    'ai_bot_id'          => $bot_id,
                    'ai_welcome_message' => '1',
                    'ai_response_status' => 'completed',
                ),
                'skip_moderation' => true,
            ) );
        }

        public function apply_placeholders_to_instruction( $instruction, $bot_id = 0, $sender_id = 0 )
        {
            return $this->resolve_placeholders( $instruction, (int) $sender_id, (int) $bot_id );
        }

        public function resolve_placeholders( $template, $user_id = 0, $bot_id = 0 )
        {
            $template = (string) $template;

            if ( $template === '' || strpos( $template, '{' ) === false ) {
                return $template;
            }

            $user_id = (int) $user_id;
            $bot_id  = (int) $bot_id;

            $name        = $user_id !== 0 ? (string) Better_Messages()->functions->get_name( $user_id ) : '';
            $first_name  = '';
            $last_name   = '';
            $email       = '';
            $user_roles  = array();

            if ( $user_id > 0 ) {
                $first_name = (string) get_user_meta( $user_id, 'first_name', true );
                $last_name  = (string) get_user_meta( $user_id, 'last_name', true );

                $user = get_userdata( $user_id );
                if ( $user ) {
                    if ( $email === '' ) $email = (string) $user->user_email;
                    if ( is_array( $user->roles ) ) {
                        $user_roles = array_map( 'strval', $user->roles );
                    }
                }
            } elseif ( $user_id < 0 ) {
                $guest = Better_Messages()->guests->get_guest_user( abs( $user_id ) );
                if ( $guest ) {
                    $email = isset( $guest->email ) ? (string) $guest->email : '';
                }
                $user_roles = array( 'guest' );
            }

            $user_role = ! empty( $user_roles ) ? $user_roles[0] : '';

            if ( $first_name === '' ) {
                $first_name = $name;
            }

            $hour_int = (int) wp_date( 'G' );
            if ( $hour_int >= 5 && $hour_int <= 11 ) {
                $time_of_day = 'morning';
            } elseif ( $hour_int >= 12 && $hour_int <= 17 ) {
                $time_of_day = 'afternoon';
            } elseif ( $hour_int >= 18 && $hour_int <= 21 ) {
                $time_of_day = 'evening';
            } else {
                $time_of_day = 'night';
            }

            $is_guest_bool = $user_id < 0;
            $is_user_bool  = $user_id > 0;

            $template = preg_replace_callback(
                '/\{if_guest\}(.*?)\{\/if_guest\}/s',
                function( $m ) use ( $is_guest_bool ) { return $is_guest_bool ? $m[1] : ''; },
                $template
            );
            $template = preg_replace_callback(
                '/\{if_user\}(.*?)\{\/if_user\}/s',
                function( $m ) use ( $is_user_bool ) { return $is_user_bool ? $m[1] : ''; },
                $template
            );
            $template = preg_replace_callback(
                '/\{if_role:([a-zA-Z0-9_\-]+)\}(.*?)\{\/if_role:\1\}/s',
                function( $m ) use ( $user_roles ) {
                    return in_array( $m[1], $user_roles, true ) ? $m[2] : '';
                },
                $template
            );
            foreach ( array( 'morning', 'afternoon', 'evening', 'night' ) as $period ) {
                $matches_period = ( $time_of_day === $period );
                $template = preg_replace_callback(
                    '/\{if_' . $period . '\}(.*?)\{\/if_' . $period . '\}/s',
                    function( $m ) use ( $matches_period ) { return $matches_period ? $m[1] : ''; },
                    $template
                );
            }

            $replacements = array(
                '{name}'              => esc_html( $name ),
                '{display_name}'      => esc_html( $name ),
                '{first_name}'        => esc_html( $first_name ),
                '{last_name}'         => esc_html( $last_name ),
                '{email}'             => esc_html( $email ),
                '{user_id}'           => (string) $user_id,
                '{user_role}'         => esc_html( $user_role ),
                '{site_name}'         => esc_html( get_bloginfo( 'name' ) ),
                '{site_url}'          => esc_url( home_url() ),
                '{site_description}'  => esc_html( get_bloginfo( 'description' ) ),
                '{current_date}'      => esc_html( wp_date( get_option( 'date_format' ) ) ),
                '{current_time}'      => esc_html( wp_date( get_option( 'time_format' ) ) ),
                '{current_datetime}'  => esc_html( wp_date( 'c' ) ),
                '{current_year}'      => esc_html( wp_date( 'Y' ) ),
                '{day_of_week}'       => esc_html( wp_date( 'l' ) ),
                '{time_of_day}'       => $time_of_day,
            );

            if ( $bot_id > 0 ) {
                $replacements['{bot_name}'] = esc_html( get_the_title( $bot_id ) );
                $replacements['{bot_id}']   = (string) $bot_id;
            }

            return strtr( $template, $replacements );
        }

        public function answered_on( $bot_id, $provider )
        {
            $owner = Better_Messages_AI_Provider::key_owner( $bot_id, $provider );

            if ( '' === $owner || ! function_exists( 'wordplus_ai' ) || ! wordplus_ai() ) {
                return '';
            }

            return '' !== wordplus_ai()->keys()->own( (string) $provider, $owner ) ? 'own' : '';
        }

        public function bot_exists( $bot_id )
        {
            $post = get_post( $bot_id );

            if( $post && $post->post_type === 'bm-ai-chat-bot' && $post->post_status !== 'trash' ){
                return true;
            }

            return false;
        }

        public function bot_can_answer( $bot_id )
        {
            $bot_id = (int) $bot_id;

            if ( $bot_id <= 0 || ! $this->bot_exists( $bot_id ) ) {
                return false;
            }

            $answers = false;

            if ( self::available() && class_exists( 'Better_Messages_AI_Provider_Factory' ) ) {
                $settings = $this->get_bot_settings( $bot_id );

                if ( (string) $settings['enabled'] === '1' && ! empty( $settings['model'] ) ) {
                    $provider_id = ! empty( $settings['provider'] ) ? $settings['provider'] : 'openai';

                    $answers = ! empty( $settings['apiKey'] ) || Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id );
                }
            }

            return (bool) apply_filters( 'better_messages_ai_bot_online', $answers, $bot_id );
        }

        private $bot_users = null;

        public function bot_users( $fresh = false )
        {
            if ( $fresh || null === $this->bot_users ) {
                global $wpdb;

                $rows = $wpdb->get_results( "SELECT `id`, `bot_id` FROM `" . bm_get_table( 'guests' ) . "` WHERE `bot_id` > 0 AND `deleted_at` IS NULL" );

                $this->bot_users = array();

                foreach ( (array) $rows as $row ) {
                    $this->bot_users[ -1 * absint( $row->id ) ] = (int) $row->bot_id;
                }
            }

            return $this->bot_users;
        }

        public function chat_rooms_bots( $rooms, $user_id = 0 )
        {
            if ( ! is_array( $rooms ) ) {
                return $rooms;
            }

            $bot_user_ids = null;
            $presence     = array();

            foreach ( $rooms as $room ) {
                if ( is_array( $room ) && ! empty( $room['ephemeral'] ) && ! empty( $room['showOnline'] ) && ! empty( $room['thread_id'] ) ) {
                    $presence[] = (int) $room['thread_id'];
                }
            }

            $presence_bots = array();

            if ( ! empty( $presence ) ) {
                $bot_user_ids = array_keys( $this->bot_users() );

                if ( ! empty( $bot_user_ids ) ) {
                    global $wpdb;

                    $threads = implode( ',', array_map( 'intval', $presence ) );
                    $bots    = implode( ',', array_map( 'intval', $bot_user_ids ) );

                    $rows = $wpdb->get_results(
                        "SELECT `thread_id`, `user_id` FROM `" . bm_get_table( 'recipients' ) . "`
                         WHERE `thread_id` IN ({$threads}) AND `user_id` IN ({$bots})"
                    );

                    foreach ( $rows as $row ) {
                        $presence_bots[ (int) $row->thread_id ][] = (int) $row->user_id;
                    }
                }
            }

            foreach ( $rooms as &$room ) {
                if ( ! is_array( $room ) ) {
                    continue;
                }

                $room['bots'] = array();

                if ( ! empty( $room['ephemeral'] ) ) {
                    $thread_id = isset( $room['thread_id'] ) ? (int) $room['thread_id'] : 0;

                    if ( isset( $presence_bots[ $thread_id ] ) ) {
                        $room['bots'] = array_values( array_unique( $presence_bots[ $thread_id ] ) );
                    }

                    continue;
                }

                if ( empty( $room['participants'] ) || ! is_array( $room['participants'] ) ) {
                    continue;
                }

                if ( null === $bot_user_ids ) {
                    $bot_user_ids = array_keys( $this->bot_users() );
                }

                foreach ( $bot_user_ids as $bot_user_id ) {
                    $bot_user_id = (int) $bot_user_id;

                    foreach ( $room['participants'] as $entry ) {
                        $in = is_array( $entry )
                            ? ( count( $entry ) === 2 && $bot_user_id >= (int) $entry[0] && $bot_user_id <= (int) $entry[1] )
                            : ( (int) $entry === $bot_user_id );

                        if ( $in ) {
                            $room['bots'][] = $bot_user_id;
                            break;
                        }
                    }
                }
            }
            unset( $room );

            return $rooms;
        }

        private function bots_answering()
        {
            $answering = array();

            foreach ( $this->bot_users( true ) as $user_id => $bot_id ) {
                $answering[ $user_id ] = $this->bot_can_answer( $bot_id );
            }

            return $answering;
        }

        private function bots_answering_changed( array $before )
        {
            foreach ( $this->bots_answering() as $user_id => $answers ) {
                if ( ! isset( $before[ $user_id ] ) || $before[ $user_id ] !== $answers ) {
                    $this->bot_user_changed( $user_id );
                }
            }
        }

        public function bot_user_changed( $user_id, $bot_id = null )
        {
            $user_id = (int) $user_id;

            if ( $user_id >= 0 ) {
                return;
            }

            if ( null === $bot_id ) {
                $bot_users = $this->bot_users( true );
                $bot_id    = isset( $bot_users[ $user_id ] ) ? $bot_users[ $user_id ] : 0;
            }

            $this->forget_bot_user_cache( $bot_id, $user_id );

            Better_Messages()->users->update_last_changed( $user_id );
            do_action( 'better_messages_user_updated', $user_id );
        }

        public function forget_bot_user_cache( $bot_id, $guest_id = 0 )
        {
            if ( (int) $bot_id > 0 ) {
                wp_cache_delete( 'bot_user_' . (int) $bot_id, 'bm_messages' );
            }

            if ( (int) $guest_id !== 0 ) {
                wp_cache_delete( 'guest_user_' . absint( $guest_id ), 'bm_messages' );
            }
        }

        public function is_bot_conversation( $bot_id, $thread_id )
        {
            $bot_thread_id = Better_Messages()->functions->get_thread_meta( $thread_id, 'ai_bot_thread' );

            if( empty( $bot_thread_id) ) return false;

            return (int) $bot_thread_id === (int) $bot_id;
        }

        public function block_reply_if_needed( $allowed, $user_id, $thread_id )
        {
            $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

            if( $thread_type !== 'thread'){
                return $allowed;
            }

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if( count( $recipients ) === 2 ) {
                foreach ($recipients as $user) {
                    $recipient_user_id = $user->user_id;
                    if ($recipient_user_id < 0) {
                        $bot_id = Better_Messages()->guests->get_bot_id( $recipient_user_id );

                        if ( $bot_id > 0 ) {
                            if( $this->bot_exists( $bot_id ) && $this->is_bot_conversation( $bot_id, $thread_id ) ){
                                $bot_settings = $this->get_bot_settings($bot_id);

                                $provider_id = ! empty( $bot_settings['provider'] ) ? $bot_settings['provider'] : 'openai';
                                $has_api_key = ! empty( $bot_settings['apiKey'] ) || Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id );

                                if ( $bot_settings['enabled'] !== '1' || empty( $bot_settings['model'] ) || ! $has_api_key ) {
                                    $allowed = false;
                                    global $bp_better_messages_restrict_send_message;
                                    $bp_better_messages_restrict_send_message['bot_is_disabled'] = _x('The bot is currently disabled', 'AI Chat Bots', 'bp-better-messages');
                                } else {
                                    $is_waiting_for_response = Better_Messages()->functions->get_thread_meta( $thread_id, 'ai_waiting_for_response' );

                                    if ($is_waiting_for_response) {
                                        $time_ago = time() - $is_waiting_for_response;
                                        $time_limit = 60 * 5;

                                        if ($time_ago < $time_limit) {
                                            $allowed = false;
                                            global $bp_better_messages_restrict_send_message;
                                            $bp_better_messages_restrict_send_message['waiting_for_ai_response'] = _x('Please wait until response is completed', 'AI Chat Bots', 'bp-better-messages');
                                        } else {
                                            Better_Messages()->functions->delete_thread_meta( $thread_id, 'ai_waiting_for_response' );
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            return $allowed;
        }

        public function is_user_exempt_from_pricing( $user_id, $bot_settings )
        {
            $exempt_roles = $bot_settings['userPricingExemptRoles'] ?? array( 'administrator' );
            $all_except   = ( $bot_settings['userPricingExemptRolesMode'] ?? 'allow' ) === 'restrict';

            if ( empty( $exempt_roles ) && ! $all_except ) return false;

            $user = get_userdata( $user_id );
            if ( ! $user ) return false;

            $listed = ! empty( array_intersect( $user->roles, (array) $exempt_roles ) );

            return $all_except ? ! $listed : $listed;
        }

        public function check_ai_bot_balance( $allowed, $user_id, $thread_id )
        {
            if ( ! $allowed ) return $allowed;
            if ( $user_id <= 0 ) return $allowed;

            $bot_id = Better_Messages()->functions->get_thread_meta( $thread_id, 'ai_bot_thread' );
            if ( empty( $bot_id ) ) return $allowed;

            $bot_settings = $this->get_bot_settings( $bot_id );
            $mode = $bot_settings['userPricingMode'] ?? 'disabled';
            if ( $mode === 'disabled' ) return $allowed;

            if ( $this->is_user_exempt_from_pricing( $user_id, $bot_settings ) ) return $allowed;

            if ( ! class_exists( 'Better_Messages_Points' ) ) return $allowed;
            $provider = Better_Messages_Points()->get_provider();
            if ( ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider ) return $allowed;

            $balance = $provider->get_user_balance( $user_id );
            $required = 0;

            if ( $mode === 'fixed' ) {
                $required = intval( $bot_settings['userPricingFixedAmount'] ?? 0 );
            } else if ( $mode === 'cost_based' ) {
                $required = intval( $bot_settings['userPricingMinimumBalance'] ?? 0 );
            }

            if ( $balance < $required ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $message = $bot_settings['userPricingInsufficientMessage'] ?? '';
                if ( empty( $message ) ) {
                    $message = _x( 'Insufficient points balance to use this bot', 'AI Chat Bots', 'bp-better-messages' );
                }
                $bp_better_messages_restrict_send_message['ai_bot_insufficient_balance'] = $message;
            }

            return $allowed;
        }

        public function check_ai_bot_new_thread_balance( &$args, &$errors )
        {
            $recipients = $args['recipients'];
            if ( ! is_array( $recipients ) || count( $recipients ) !== 1 ) return;

            $recipient_id = reset( $recipients );
            if ( $recipient_id >= 0 ) return;

            $bot_id = $this->get_bot_id_from_user( $recipient_id );
            if ( ! $bot_id ) return;

            $bot_settings = $this->get_bot_settings( $bot_id );
            $mode = $bot_settings['userPricingMode'] ?? 'disabled';
            if ( $mode === 'disabled' ) return;

            $user_id = Better_Messages()->functions->get_current_user_id();
            if ( $user_id <= 0 ) return;

            if ( $this->is_user_exempt_from_pricing( $user_id, $bot_settings ) ) return;

            if ( ! class_exists( 'Better_Messages_Points' ) ) return;
            $provider = Better_Messages_Points()->get_provider();
            if ( ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider ) return;

            $balance  = $provider->get_user_balance( $user_id );
            $required = 0;

            if ( $mode === 'fixed' ) {
                $required = intval( $bot_settings['userPricingFixedAmount'] ?? 0 );
            } else if ( $mode === 'cost_based' ) {
                $required = intval( $bot_settings['userPricingMinimumBalance'] ?? 0 );
            }

            if ( $required > 0 && $balance < $required ) {
                $message = $bot_settings['userPricingInsufficientMessage'] ?? '';
                if ( empty( $message ) ) {
                    $message = _x( 'Insufficient points balance to use this bot', 'AI Chat Bots', 'bp-better-messages' );
                }
                $errors['ai_bot_insufficient_balance'] = $message;
            }
        }

        private function check_group_mention_balance( $user_id, $bot_settings )
        {
            if ( ( $bot_settings['userPricingChargeGroupMentions'] ?? '0' ) !== '1' ) {
                return true;
            }

            $mode = $bot_settings['userPricingMode'] ?? 'disabled';
            if ( $mode === 'disabled' ) return true;

            if ( $user_id <= 0 ) return true;

            if ( $this->is_user_exempt_from_pricing( $user_id, $bot_settings ) ) return true;

            if ( ! class_exists( 'Better_Messages_Points' ) ) return true;
            $provider = Better_Messages_Points()->get_provider();
            if ( ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider ) return true;

            $balance  = $provider->get_user_balance( $user_id );
            $required = 0;

            if ( $mode === 'fixed' ) {
                $required = intval( $bot_settings['userPricingFixedAmount'] ?? 0 );
            } else if ( $mode === 'cost_based' ) {
                $required = intval( $bot_settings['userPricingMinimumBalance'] ?? 0 );
            }

            return $balance >= $required;
        }

        public function charge_for_ai_response( $ai_message_id, $user_message_id, $cost_data, $bot_id, $user_id )
        {
            if ( $user_id <= 0 ) return;

            $bot_settings = $this->get_bot_settings( $bot_id );
            $mode = $bot_settings['userPricingMode'] ?? 'disabled';
            if ( $mode === 'disabled' ) return;

            if ( ( $bot_settings['userPricingChargeGroupMentions'] ?? '0' ) !== '1' ) {
                $ai_message = Better_Messages()->functions->get_message( $ai_message_id );
                if ( $ai_message ) {
                    $recipients = Better_Messages()->functions->get_recipients( $ai_message->thread_id );
                    if ( count( $recipients ) > 2 ) {
                        return;
                    }
                }
            }

            if ( $this->is_user_exempt_from_pricing( $user_id, $bot_settings ) ) return;

            if ( ! class_exists( 'Better_Messages_Points' ) ) return;
            $provider = Better_Messages_Points()->get_provider();
            if ( ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider ) return;

            if ( Better_Messages()->functions->get_message_meta( $user_message_id, 'points_provider' ) ) return;

            $charge_amount = 0;

            if ( $mode === 'fixed' ) {
                $charge_amount = intval( $bot_settings['userPricingFixedAmount'] ?? 0 );
            } else if ( $mode === 'cost_based' ) {
                $rate = intval( $bot_settings['userPricingCostRate'] ?? 0 );
                $total_cost = isset( $cost_data['totalCost'] ) ? floatval( $cost_data['totalCost'] ) : 0;
                $charge_amount = (int) ceil( $total_cost * $rate );
            }

            if ( $charge_amount <= 0 ) return;

            $log_template = $bot_settings['userPricingLogEntry'] ?? 'Better Messages for AI bot response #{id}';
            $log_entry = str_replace( '{id}', $ai_message_id, $log_template );

            $taken = $provider->deduct_points(
                $user_id,
                $charge_amount,
                'better_messages_ai_response_' . $ai_message_id,
                $log_entry
            );

            if ( false !== $taken ) {
                Better_Messages_Points_AI_Replies::charged( $ai_message_id, $charge_amount );
            }
        }

        public function check_if_api_key_valid()
        {
            delete_transient( 'bm_openai_models' );
            delete_transient( 'bm_anthropic_models' );
            delete_transient( 'bm_gemini_models' );

            foreach ( Better_Messages_AI_Provider_Factory::PROVIDERS as $provider_id ) {
                $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );

                if ( Better_Messages_AI_Provider_Factory::has_key( $provider_id ) ) {
                    $provider->check_api_key();
                } else {
                    delete_option( 'better_messages_' . $provider_id . '_error' );
                }
            }
        }

        public function rest_api_init()
        {
            register_rest_route('better-messages/v1/ai', '/createResponse', array(
                'methods' => 'GET',
                'callback' => array( $this, 'handle_create_response'),
                'permission_callback' => function( WP_REST_Request $request ) {
                    $provided = $request->get_param('secret');
                    if( $this->verify_ai_request_secret( $provided ) ){
                        return true;
                    }
                    return false;
                },
            ));

            register_rest_route('better-messages/v1/ai', '/cancelResponse/(?P<id>\d+)', array(
                'methods' => 'POST',
                'callback' => array( $this, 'handle_cancel_response'),
                'permission_callback' => array( Better_Messages()->api, 'check_thread_access' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param, $request, $key) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/ai', '/bots/(?P<bot_user_id>-?\d+)/welcomeMessage', array(
                'methods' => 'GET',
                'callback' => array( $this, 'handle_get_welcome_message' ),
                'permission_callback' => array( Better_Messages()->api, 'is_user_authorized' ),
                'args' => array(
                    'bot_user_id' => array(
                        'validate_callback' => function( $param ) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            list( , $transcriptionAvailable ) = $this->is_transcription_available();

            if ( Better_Messages()->settings['voiceTranscription'] === '1' && $transcriptionAvailable ) {
                register_rest_route('better-messages/v1/ai', '/transcribeVoiceBackground', array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'handle_background_transcription' ),
                    'permission_callback' => function( WP_REST_Request $request ) {
                        $provided = $request->get_param('secret');
                        if( $this->verify_ai_request_secret( $provided ) ){
                            return true;
                        }
                        return false;
                    },
                ));

                register_rest_route('better-messages/v1/ai', '/transcribeVoice/(?P<id>\d+)/(?P<message_id>\d+)', array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'transcribe_voice_message' ),
                    'permission_callback' => array( Better_Messages()->api, 'check_thread_access' ),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function( $param ) {
                                return is_numeric( $param );
                            }
                        ),
                        'message_id' => array(
                            'validate_callback' => function( $param ) {
                                return is_numeric( $param );
                            }
                        ),
                    ),
                ));
            }

            if ( Better_Messages()->settings['aiTranslationEnabled'] === '1' && $this->is_translation_available() ) {
                register_rest_route('better-messages/v1/ai', '/translateMessages/(?P<id>\d+)', array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'translate_messages' ),
                    'permission_callback' => array( Better_Messages()->api, 'check_thread_access' ),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function( $param ) {
                                return is_numeric( $param );
                            }
                        ),
                    ),
                ));

                register_rest_route('better-messages/v1', '/thread/(?P<id>\d+)/translation', array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'set_thread_translation' ),
                    'permission_callback' => array( Better_Messages()->api, 'check_thread_access' ),
                    'args' => array(
                        'id' => array(
                            'validate_callback' => function( $param ) {
                                return is_numeric( $param );
                            }
                        ),
                    ),
                ));
            }

            register_rest_route('better-messages/v1', '/getAIBots', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_get_user_facing_bots' ),
                'permission_callback' => '__return_true',
            ));

            register_rest_route('better-messages/v1/admin/ai', '/getModels', array(
                'methods' => 'GET',
                'callback' => array( $this, 'handle_get_models'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/getTranscriptionModels', array(
                'methods' => 'GET',
                'callback' => array( $this, 'handle_get_transcription_models'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/getProviders', array(
                'methods' => 'GET',
                'callback' => array( $this, 'handle_get_providers'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots', array(
                'methods' => 'GET',
                'callback' => array( $this, 'rest_get_bots'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_create_bot'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_update_bot'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)', array(
                'methods' => 'DELETE',
                'callback' => array( $this, 'rest_delete_bot'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/cleanup', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_cleanup_bot_data'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/conversations', array(
                'methods' => 'GET',
                'callback' => array( $this, 'rest_get_bot_conversations'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/conversations', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_add_bot_to_conversation'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/previewPlaceholders', array(
                'methods' => 'POST',
                'callback' => array( $this, 'handle_preview_placeholders' ),
                'permission_callback' => array( $this, 'user_is_admin' ),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function( $param ) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/conversations/(?P<thread_id>\d+)', array(
                'methods' => 'DELETE',
                'callback' => array( $this, 'rest_remove_bot_from_conversation'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                    'thread_id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/testApiKey', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_test_api_key'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/testCallback', array(
                'methods' => 'POST',
                'callback' => array( $this, 'rest_test_callback'),
                'permission_callback' => array($this, 'user_is_admin'),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/keys', array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'rest_get_keys' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'rest_save_key' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/keys/remove', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_remove_key' ),
                'permission_callback' => array( $this, 'user_is_admin' ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/prices', array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'rest_get_prices' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'rest_check_prices' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/usage', array(
                'methods' => 'GET',
                'callback' => array( $this, 'rest_get_bot_usage'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/endpoint', array(
                array(
                    'methods' => 'GET',
                    'callback' => array( $this, 'rest_get_bot_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods' => 'POST',
                    'callback' => array( $this, 'rest_save_bot_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods' => 'DELETE',
                    'callback' => array( $this, 'rest_remove_bot_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/endpoint', array(
                array(
                    'methods' => 'GET',
                    'callback' => array( $this, 'rest_get_site_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods' => 'POST',
                    'callback' => array( $this, 'rest_save_site_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
                array(
                    'methods' => 'DELETE',
                    'callback' => array( $this, 'rest_remove_site_endpoint' ),
                    'permission_callback' => array( $this, 'user_is_admin' ),
                ),
            ));

            register_rest_route('better-messages/v1/admin/ai', '/bots/(?P<id>\d+)/errors', array(
                'methods' => 'GET',
                'callback' => array( $this, 'rest_get_bot_errors'),
                'permission_callback' => array($this, 'user_is_admin'),
                'args' => array(
                    'id' => array(
                        'validate_callback' => function($param) {
                            return is_numeric( $param );
                        }
                    ),
                ),
            ));

            register_rest_route('better-messages/v1/ai', '/moderateMessage', array(
                'methods' => 'GET',
                'callback' => array( $this, 'rest_moderate_message'),
                'permission_callback' => function( WP_REST_Request $request ) {
                    $provided = $request->get_param('secret');
                    if( $this->verify_ai_request_secret( $provided ) ){
                        return true;
                    }
                    return false;
                },
            ));

            register_rest_route('better-messages/v1/ai', '/task-result', array(
                'methods' => 'POST',
                'callback' => array( $this, 'handle_cloud_ai_task_result'),
                'permission_callback' => function( WP_REST_Request $request ) {
                    $body = $request->get_json_params();
                    $provided = isset( $body['secret'] ) ? $body['secret'] : '';
                    return $this->verify_ai_request_secret( $provided );
                },
            ));

        }

        public function get_bot_provider( $bot_id )
        {
            $settings    = $this->get_bot_settings( $bot_id );
            $provider_id = ! empty( $settings['provider'] ) ? $settings['provider'] : 'openai';

            $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );

            if ( ! $provider ) {
                $provider = Better_Messages_AI_Provider_Factory::create( 'openai' );
            }

            $provider->set_bot( $bot_id );

            if ( ! empty( $settings['apiKey'] ) ) {
                $provider->set_bot_api_key( $settings['apiKey'] );
            } else if ( ! $provider->is_sdk_provider() ) {
                $provider->set_api_key( $provider->get_api_key() );
            }

            return $provider;
        }

        public function rest_get_keys( WP_REST_Request $request )
        {
            $bot_id = (int) $request->get_param( 'botId' );

            if ( $bot_id > 0 && ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'not_found', 'Bot not found', array( 'status' => 404 ) );
            }

            return array(
                'keys'   => (object) Better_Messages_AI_Provider_Factory::present_keys( $bot_id ),
                'status' => self::status(),
            );
        }

        public function rest_save_key( WP_REST_Request $request )
        {
            $provider_id = sanitize_text_field( (string) $request->get_param( 'provider' ) );
            $key         = trim( sanitize_text_field( (string) $request->get_param( 'key' ) ) );
            $bot_id      = (int) $request->get_param( 'botId' );
            $ai          = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            if ( ! Better_Messages_AI_Provider_Factory::is_sdk( $provider_id ) ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            if ( $key === '' ) {
                return new WP_Error( 'no_api_key', _x( 'Please enter an API key first', 'Settings page', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            if ( $bot_id > 0 && ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'not_found', 'Bot not found', array( 'status' => 404 ) );
            }

            $owner = $bot_id > 0 ? Better_Messages_AI_Provider::owner( $bot_id ) : '';

            $answering = $this->bots_answering();

            $ai->keys()->save( $provider_id, $key, $owner, array( 'by' => 'better-messages' ) );

            if ( $owner === '' ) {
                delete_transient( 'bm_' . $provider_id . '_models' );
            }

            $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );
            $provider->set_bot( $bot_id );
            $provider->check_api_key();

            $this->bots_answering_changed( $answering );

            return array(
                'keys'   => (object) Better_Messages_AI_Provider_Factory::present_keys( $bot_id ),
                'status' => self::status(),
            );
        }

        public function rest_remove_key( WP_REST_Request $request )
        {
            $provider_id = sanitize_text_field( (string) $request->get_param( 'provider' ) );
            $bot_id      = (int) $request->get_param( 'botId' );
            $ai          = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            if ( ! Better_Messages_AI_Provider_Factory::is_sdk( $provider_id ) ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            if ( $bot_id > 0 && ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'not_found', 'Bot not found', array( 'status' => 404 ) );
            }

            $answering = $this->bots_answering();

            $ai->keys()->remove( $provider_id, $bot_id > 0 ? Better_Messages_AI_Provider::owner( $bot_id ) : '' );

            if ( $bot_id <= 0 ) {
                delete_option( 'better_messages_' . $provider_id . '_error' );
            }

            $this->bots_answering_changed( $answering );

            return array(
                'keys'   => (object) Better_Messages_AI_Provider_Factory::present_keys( $bot_id ),
                'status' => self::status(),
            );
        }

        private function bot_endpoint_request( WP_REST_Request $request )
        {
            $bot_id      = (int) $request->get_param( 'id' );
            $provider_id = sanitize_key( (string) $request->get_param( 'provider' ) );
            $ai          = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'not_found', 'Bot not found', array( 'status' => 404 ) );
            }

            if ( ! Better_Messages_AI_Provider_Factory::is_preset( $provider_id ) ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            return array( $bot_id, $provider_id, $ai );
        }

        private function bot_endpoint_answer( $bot_id, $provider_id, $check = null )
        {
            $answer = array(
                'endpoint' => Better_Messages_AI_Provider_Factory::present_endpoint( $provider_id, $bot_id ),
                'keys'     => (object) Better_Messages_AI_Provider_Factory::present_keys( $bot_id ),
                'ready'    => Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id ),
            );

            if ( null !== $check ) {
                $answer['check'] = is_wp_error( $check )
                    ? array( 'ok' => false, 'error' => $check->get_error_message() )
                    : array( 'ok' => true );
            }

            return $answer;
        }

        public function rest_get_bot_endpoint( WP_REST_Request $request )
        {
            $asked = $this->bot_endpoint_request( $request );

            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            return $this->bot_endpoint_answer( $asked[0], $asked[1] );
        }

        public function rest_save_bot_endpoint( WP_REST_Request $request )
        {
            $asked = $this->bot_endpoint_request( $request );

            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            list( $bot_id, $provider_id, $ai ) = $asked;

            if ( ! Better_Messages_AI_Provider_Factory::own_endpoints() ) {
                return new WP_Error( 'not_supported', 'A bot cannot keep an address of its own on this version', array( 'status' => 400 ) );
            }

            $given = array();

            foreach ( array( 'address' => 'string', 'local' => 'bool', 'stream' => 'bool', 'vision' => 'bool', 'models' => 'list', 'name' => 'string' ) as $field => $type ) {
                if ( ! $request->has_param( $field ) ) {
                    continue;
                }

                $value = $request->get_param( $field );

                if ( 'bool' === $type ) {
                    $given[ $field ] = ! empty( $value ) && 'false' !== $value && '0' !== $value;
                } else if ( 'list' === $type ) {
                    $given[ $field ] = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) $value ) ) ) );
                } else {
                    $given[ $field ] = trim( sanitize_text_field( (string) $value ) );
                }
            }

            $answering = $this->bots_answering();
            $owner     = Better_Messages_AI_Provider::owner( $bot_id );
            $saved     = $ai->endpoints( $owner )->save( $provider_id, $given );

            if ( is_wp_error( $saved ) ) {
                return new WP_Error( $saved->get_error_code(), $saved->get_error_message(), array( 'status' => 400 ) );
            }

            $check = null;

            if ( Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id ) ) {
                $sdk   = $ai->provider( $provider_id, null, $owner );
                $check = $sdk ? $sdk->check() : null;

                if ( is_wp_error( $check ) && $this->failures ) {
                    $data = $check->get_error_data();

                    if ( ! is_array( $data ) || ! isset( $data['why'] ) || 'tools' !== $data['why'] ) {
                        $this->failures->record( array( 'bot_id' => $bot_id, 'area' => 'endpoint', 'error' => $check, 'provider' => $provider_id ) );
                    } else {
                        $check = true;
                    }
                }
            }

            $this->bots_answering_changed( $answering );

            return $this->bot_endpoint_answer( $bot_id, $provider_id, $check );
        }

        private function endpoint_fields( WP_REST_Request $request )
        {
            $given = array();

            foreach ( array( 'address' => 'string', 'local' => 'bool', 'stream' => 'bool', 'vision' => 'bool', 'models' => 'list', 'name' => 'string' ) as $field => $type ) {
                if ( ! $request->has_param( $field ) ) {
                    continue;
                }

                $value = $request->get_param( $field );

                if ( 'bool' === $type ) {
                    $given[ $field ] = ! empty( $value ) && 'false' !== $value && '0' !== $value;
                } else if ( 'list' === $type ) {
                    $given[ $field ] = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) $value ) ) ) );
                } else {
                    $given[ $field ] = trim( sanitize_text_field( (string) $value ) );
                }
            }

            return $given;
        }

        private function site_endpoint_request( WP_REST_Request $request )
        {
            $provider_id = sanitize_key( (string) $request->get_param( 'provider' ) );
            $ai          = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            if ( ! Better_Messages_AI_Provider_Factory::is_preset( $provider_id ) ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            return array( $provider_id, $ai );
        }

        private function site_endpoint_answer( $provider_id, $check = null )
        {
            $answer = array(
                'endpoint' => Better_Messages_AI_Provider_Factory::present_endpoint( $provider_id ),
                'keys'     => (object) Better_Messages_AI_Provider_Factory::present_keys(),
                'ready'    => Better_Messages_AI_Provider_Factory::has_key( $provider_id ),
            );

            if ( null !== $check ) {
                $answer['check'] = is_wp_error( $check )
                    ? array( 'ok' => false, 'error' => $check->get_error_message() )
                    : array( 'ok' => true );
            }

            return $answer;
        }

        public function rest_get_site_endpoint( WP_REST_Request $request )
        {
            $asked = $this->site_endpoint_request( $request );

            return is_wp_error( $asked ) ? $asked : $this->site_endpoint_answer( $asked[0] );
        }

        public function rest_save_site_endpoint( WP_REST_Request $request )
        {
            $asked = $this->site_endpoint_request( $request );

            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            list( $provider_id, $ai ) = $asked;

            $answering = $this->bots_answering();
            $saved     = $ai->endpoints()->save( $provider_id, $this->endpoint_fields( $request ) );

            if ( is_wp_error( $saved ) ) {
                return new WP_Error( $saved->get_error_code(), $saved->get_error_message(), array( 'status' => 400 ) );
            }

            $check = null;

            if ( Better_Messages_AI_Provider_Factory::has_key( $provider_id ) ) {
                $sdk   = $ai->provider( $provider_id );
                $check = $sdk ? $sdk->check() : null;

                if ( is_wp_error( $check ) ) {
                    $data = $check->get_error_data();

                    if ( is_array( $data ) && isset( $data['why'] ) && 'tools' === $data['why'] ) {
                        $check = true;
                    } else if ( $this->failures ) {
                        $this->failures->record( array( 'area' => 'endpoint', 'error' => $check, 'provider' => $provider_id ) );
                    }
                }
            }

            $this->bots_answering_changed( $answering );

            return $this->site_endpoint_answer( $provider_id, $check );
        }

        public function rest_remove_site_endpoint( WP_REST_Request $request )
        {
            $asked = $this->site_endpoint_request( $request );

            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            list( $provider_id, $ai ) = $asked;

            $answering = $this->bots_answering();
            $ai->endpoints()->remove( $provider_id );
            $this->bots_answering_changed( $answering );

            return $this->site_endpoint_answer( $provider_id );
        }

        public function rest_remove_bot_endpoint( WP_REST_Request $request )
        {
            $asked = $this->bot_endpoint_request( $request );

            if ( is_wp_error( $asked ) ) {
                return $asked;
            }

            list( $bot_id, $provider_id, $ai ) = $asked;

            if ( Better_Messages_AI_Provider_Factory::own_endpoints() ) {
                $answering = $this->bots_answering();
                $ai->endpoints( Better_Messages_AI_Provider::owner( $bot_id ) )->remove( $provider_id );
                $this->bots_answering_changed( $answering );
            }

            return $this->bot_endpoint_answer( $bot_id, $provider_id );
        }

        public function rest_get_prices( WP_REST_Request $request )
        {
            $ai = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            return $ai->prices()->state();
        }

        public function rest_check_prices( WP_REST_Request $request )
        {
            $ai = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return new WP_Error( 'ai_unavailable', self::status()['message'], array( 'status' => 400 ) );
            }

            return $ai->prices()->check();
        }

        public function handle_create_response( WP_REST_Request $request )
        {
            Better_Messages()->functions->end_browser_output();

            $bot_id     = (int) $request->get_param( 'bot_id' );
            $message_id = (int) $request->get_param( 'message_id' );

            if ( ! empty( $bot_id ) && ! empty( $message_id ) ) {
                $provider = $this->get_bot_provider( $bot_id );
                $provider->process_reply( $bot_id, $message_id );
            }
        }

        public function handle_cancel_response( WP_REST_Request $request )
        {
            global $wpdb;

            $functions = Better_Messages()->functions;
            $user_id   = $functions->get_current_user_id();
            $thread_id = (int) $request->get_param( 'id' );
            $question  = null;

            if ( $functions->get_thread_meta( $thread_id, 'ai_waiting_for_response' ) ) {
                $question = $wpdb->get_row( $wpdb->prepare( "SELECT m.id, m.sender_id FROM %i m JOIN %i w ON w.bm_message_id = m.id AND w.meta_key = 'ai_waiting_for_response'
                    WHERE m.thread_id = %d ORDER BY m.id DESC LIMIT 1", bm_get_table( 'messages' ), bm_get_table( 'meta' ), $thread_id ) );
            }

            if ( $question && (int) $question->sender_id !== (int) $user_id ) {
                return new WP_Error( 'bm_ai_stop_refused', _x( 'Only who asked can stop the answer', 'AI answer', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            if ( $question ) {
                $this->stop_answers( (int) $question->id, $thread_id );
                $functions->delete_message_meta( (int) $question->id, 'ai_waiting_for_response' );
            }

            $functions->delete_thread_meta( $thread_id, 'ai_waiting_for_response' );
            do_action( 'better_messages_thread_self_update', $thread_id, $user_id );
            do_action( 'better_messages_thread_updated', $thread_id, $user_id );

            return Better_Messages()->api->get_threads( [ $thread_id ], false, false );
        }

        private function stop_answers( $message_id, $thread_id )
        {
            global $wpdb;

            $functions = Better_Messages()->functions;
            $bots      = Better_Messages_Points_AI_Replies::waiting( $message_id );
            $only      = (int) $functions->get_message_meta( $message_id, 'ai_bot_id' );

            if ( empty( $bots ) && $only > 0 && Better_Messages_Points_AI_Replies::status( $message_id, $only ) === '' ) {
                $bots = array( $only );
            }

            foreach ( $bots as $bot_id ) {
                if ( ! Better_Messages_Points_AI_Replies::stop( $message_id, $bot_id ) ) {
                    continue;
                }

                wp_clear_scheduled_hook( 'better_messages_ai_bot_ensure_completion', array( $bot_id, $message_id ) );
                wp_clear_scheduled_hook( Better_Messages_AI_Retry::LATE, array( $bot_id, $message_id ) );

                $answer_id = (int) $functions->get_message_meta( $message_id, 'ai_response_id' );
                $answer    = $answer_id > 0 ? $functions->get_message( $answer_id ) : null;
                $bot_user  = $this->get_bot_user( $bot_id );

                if ( ! $answer || ! $bot_user || (int) $answer->sender_id !== -1 * absint( $bot_user->id ) ) {
                    continue;
                }

                $provider_id = $functions->get_message_meta( $answer_id, 'ai_provider' );

                if ( empty( $provider_id ) || $provider_id === 'openai' ) {
                    $functions->add_message_meta( $answer_id, 'ai_waiting_for_cancel', time() );
                    $response_id = $functions->get_message_meta( $answer_id, 'openai_response_id' );

                    for ( $waited = 0; ! $response_id && $waited < 20 && $functions->get_message( $answer_id ); $waited++ ) {
                        sleep( 1 );
                        $response_id = $wpdb->get_var( $wpdb->prepare( "SELECT `meta_value` FROM %i WHERE `bm_message_id` = %d AND `meta_key` = 'openai_response_id'", bm_get_table( 'meta' ), $answer_id ) );
                    }

                    try {
                        if ( $response_id ) {
                            $this->get_bot_provider( $bot_id )->cancel_response_api( $response_id );
                        }
                    } catch ( \Throwable $e ) {
                    }
                }

                $functions->delete_message( $answer_id, $thread_id );
            }
        }

        public function handle_get_welcome_message( WP_REST_Request $request )
        {
            $bot_user_id = (int) $request->get_param( 'bot_user_id' );
            $bot_id      = $bot_user_id < 0 ? $this->get_bot_id_from_user( $bot_user_id ) : false;

            if ( ! $bot_id || ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'bot_not_found', __( 'Bot not found.', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $settings = $this->get_bot_settings( $bot_id );
            $template = isset( $settings['welcomeMessage'] ) ? (string) $settings['welcomeMessage'] : '';

            if ( trim( $template ) === '' ) {
                return array( 'welcomeMessage' => '' );
            }

            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            return array(
                'welcomeMessage' => (string) Better_Messages()->functions->messages_filter_kses(
                    $this->resolve_placeholders( $template, $user_id, $bot_id )
                ),
            );
        }

        public function handle_preview_placeholders( WP_REST_Request $request )
        {
            $bot_id = (int) $request->get_param( 'id' );

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error( 'bot_not_found', __( 'Bot not found.', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $template = (string) $request->get_param( 'template' );
            $user_id  = (int) Better_Messages()->functions->get_current_user_id();

            return array(
                'preview' => (string) Better_Messages()->functions->messages_filter_kses(
                    $this->resolve_placeholders( $template, $user_id, $bot_id )
                ),
            );
        }

        private function get_bot_provider_by_message( $message_id, $provider_id )
        {
            $bot_id = Better_Messages()->functions->get_message_meta( $message_id, 'ai_bot_id' );

            if ( $bot_id ) {
                return $this->get_bot_provider( $bot_id );
            }

            return Better_Messages_AI_Provider_Factory::create( $provider_id );
        }

        public function handle_get_models( WP_REST_Request $request )
        {
            $provider_id = $request->get_param( 'provider' ) ?: 'openai';
            $api_key     = $request->get_param( 'apiKey' ) ?: '';
            $bot_id      = (int) $request->get_param( 'botId' );

            $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );

            if ( ! $provider ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            if ( $bot_id > 0 && $this->bot_exists( $bot_id ) ) {
                $provider->set_bot( $bot_id );
            }

            if ( ! empty( $api_key ) ) {
                $provider->set_bot_api_key( sanitize_text_field( $api_key ) );
            }

            $models = $provider->get_models();

            if ( empty( $request->get_param( 'choices' ) ) || is_wp_error( $models ) ) {
                return $models;
            }

            $models  = array_values( array_filter( array_map( 'strval', is_array( $models ) ? $models : array() ), 'strlen' ) );
            $ai      = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;
            $choices = array();

            if ( $ai && method_exists( $ai, 'catalogue' ) && method_exists( $ai->catalogue(), 'choices' ) ) {
                $choices = $ai->catalogue()->choices( $provider_id, $models );

                if ( Better_Messages_AI_Provider_Factory::is_preset( $provider_id ) && method_exists( $ai, 'endpoints' ) ) {
                    $stores = array( $ai->endpoints() );

                    if ( $bot_id > 0 && (int) $ai->api() >= 5 ) {
                        array_unshift( $stores, $ai->endpoints( Better_Messages_AI_Provider::owner( $bot_id ) ) );
                    }

                    foreach ( $choices as $i => $choice ) {
                        if ( null !== $choice['price'] ) {
                            continue;
                        }

                        foreach ( $stores as $store ) {
                            $listed = method_exists( $store, 'price' ) ? $store->price( $provider_id, $choice['value'] ) : null;

                            if ( is_array( $listed ) && isset( $listed['input'], $listed['output'] ) ) {
                                $choices[ $i ]['price'] = array(
                                    'input'      => (float) $listed['input'],
                                    'output'     => (float) $listed['output'],
                                    'cacheRead'  => (float) $listed['input'],
                                    'cacheWrite' => (float) $listed['input'],
                                );
                                break;
                            }
                        }
                    }
                }
            } else {
                foreach ( $models as $model ) {
                    $choices[] = array( 'value' => $model, 'label' => $model, 'tier' => '', 'price' => null, 'long' => null, 'next' => null );
                }
            }

            return array( 'models' => $models, 'choices' => $choices );
        }

        public function handle_get_transcription_models( WP_REST_Request $request )
        {
            $provider_id = $request->get_param( 'provider' ) ?: 'openai';

            $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );

            if ( ! $provider ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            return $provider->get_transcription_models();
        }

        public function handle_get_providers( WP_REST_Request $request )
        {
            return Better_Messages_AI_Provider_Factory::get_providers_info();
        }

        public function rest_get_user_facing_bots( WP_REST_Request $request )
        {
            global $wpdb;

            $current_user_id = Better_Messages()->functions->get_current_user_id();

            $display_mode  = isset( Better_Messages()->settings['widgetAIBotsDisplayMode'] )
                ? Better_Messages()->settings['widgetAIBotsDisplayMode']
                : 'all';
            $allowed_ids   = isset( Better_Messages()->settings['widgetAIBotsIds'] ) && is_array( Better_Messages()->settings['widgetAIBotsIds'] )
                ? array_map( 'intval', Better_Messages()->settings['widgetAIBotsIds'] )
                : array();
            $filter_active = ( $display_mode === 'specific' );

            $query_args = array(
                'post_type'      => 'bm-ai-chat-bot',
                'post_status'    => 'publish',
                'posts_per_page' => 200,
                'orderby'        => 'title',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            );

            if ( $filter_active ) {
                if ( empty( $allowed_ids ) ) {
                    return apply_filters( 'better_messages_get_ai_bots', array(), $current_user_id );
                }
                $query_args['post__in'] = $allowed_ids;
                $query_args['orderby']  = 'post__in';
            }

            $query = new WP_Query( $query_args );

            $bots = array();
            $bot_user_ids_list = array();

            foreach ( $query->posts as $post ) {
                $settings = $this->get_bot_settings( $post->ID );
                if ( ! isset( $settings['enabled'] ) || $settings['enabled'] !== '1' ) {
                    continue;
                }

                $bot_user = $this->get_bot_user( $post->ID );
                if ( ! $bot_user ) {
                    continue;
                }

                $bot_user_id = absint( $bot_user->id ) * -1;
                $user_item   = Better_Messages()->functions->rest_user_item( $bot_user_id );

                $bots[] = array(
                    'bot_user_id' => $bot_user_id,
                    'name'        => isset( $user_item['name'] ) ? $user_item['name'] : $post->post_title,
                    'avatar'      => isset( $user_item['avatar'] ) ? $user_item['avatar'] : '',
                    'url'         => isset( $user_item['url'] ) ? $user_item['url'] : '',
                    'thread_id'   => 0,
                );
                $bot_user_ids_list[] = $bot_user_id;
            }

            if ( $current_user_id !== 0 && ! empty( $bot_user_ids_list ) ) {
                $recipients = bm_get_table( 'recipients' );
                $placeholders = implode( ',', array_fill( 0, count( $bot_user_ids_list ), '%d' ) );

                $params = array_merge( array( $current_user_id ), $bot_user_ids_list );

                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT r2.user_id AS bot_user_id, MAX(r1.thread_id) AS thread_id
                     FROM `{$recipients}` r1
                     INNER JOIN `{$recipients}` r2
                         ON r2.thread_id = r1.thread_id AND r2.user_id <> r1.user_id
                     WHERE r1.user_id = %d
                       AND r2.user_id IN ({$placeholders})
                       AND (
                           SELECT COUNT(*) FROM `{$recipients}` r3 WHERE r3.thread_id = r1.thread_id
                       ) = 2
                     GROUP BY r2.user_id",
                    $params
                ) );

                if ( ! empty( $rows ) ) {
                    $map = array();
                    foreach ( $rows as $row ) {
                        $map[ (int) $row->bot_user_id ] = (int) $row->thread_id;
                    }
                    foreach ( $bots as &$bot ) {
                        if ( isset( $map[ $bot['bot_user_id'] ] ) ) {
                            $bot['thread_id'] = $map[ $bot['bot_user_id'] ];
                        }
                    }
                    unset( $bot );
                }
            }

            return apply_filters( 'better_messages_get_ai_bots', $bots, $current_user_id );
        }

        public function rest_get_bots( WP_REST_Request $request )
        {
            $page     = max( 1, (int) ( $request->get_param('page') ?: 1 ) );
            $per_page = max( 1, min( 100, (int) ( $request->get_param('per_page') ?: 20 ) ) );
            $search   = sanitize_text_field( $request->get_param('search') ?: '' );

            $query_args = array(
                'post_type'      => 'bm-ai-chat-bot',
                'post_status'    => array('publish', 'draft'),
                'posts_per_page' => $per_page,
                'paged'          => $page,
                'orderby'        => 'date',
                'order'          => 'ASC',
            );

            if ( ! empty( $search ) ) {
                $query_args['s'] = $search;
            }

            $include = $request->get_param('include');
            if ( ! empty( $include ) ) {
                $query_args['post__in'] = array_map( 'intval', (array) $include );
                $query_args['posts_per_page'] = count( $query_args['post__in'] );
                unset( $query_args['paged'] );
            }

            $query = new WP_Query( $query_args );

            $bots = array();
            foreach ( $query->posts as $post ) {
                $bots[] = $this->format_bot_for_rest( $post );
            }

            return array(
                'items'   => $bots,
                'total'   => (int) $query->found_posts,
                'page'    => $page,
                'perPage' => $per_page,
                'pages'   => (int) $query->max_num_pages,
            );
        }

        public function rest_create_bot( WP_REST_Request $request )
        {
            $name = sanitize_text_field( $request->get_param('name') ?: '' );

            if ( empty( $name ) ) {
                return new WP_Error('missing_name', _x('Bot name is required', 'AI Chat Bots (WP Admin)', 'bp-better-messages'), array('status' => 400));
            }

            $post_id = wp_insert_post(array(
                'post_type'   => 'bm-ai-chat-bot',
                'post_title'  => $name,
                'post_status' => 'publish',
            ));

            if ( is_wp_error( $post_id ) ) {
                return $post_id;
            }

            $defaults = $this->get_default_settings();
            update_post_meta( $post_id, 'bm-ai-chat-bot-settings', $defaults );
            $this->create_or_update_bot_user( $post_id, $name );

            $post = get_post( $post_id );
            return $this->format_bot_for_rest( $post );
        }

        private function refuse_pricing( array $settings )
        {
            $mode = $settings['userPricingMode'] ?? 'disabled';

            if ( ! in_array( $mode, array( 'fixed', 'cost_based' ), true ) || ! class_exists( 'Better_Messages_Points_Agreements', false ) || ! Better_Messages_Points_Agreements::active() ) {
                return null;
            }

            $words = null;

            if ( $mode === 'fixed' && (int) ( $settings['userPricingFixedAmount'] ?? 0 ) <= 0 ) {
                $words = _x( 'Set how many Coins a reply costs', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            } else if ( $mode === 'cost_based' && (int) ( $settings['userPricingCostRate'] ?? 0 ) <= 0 ) {
                $words = _x( 'Set how many Coins a dollar of the cost is', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            } else if ( $mode === 'cost_based' && (int) ( $settings['userPricingMinimumBalance'] ?? 0 ) <= 0 ) {
                $words = _x( 'Set the highest price of a reply. It is held before the bot is asked, and no reply costs more', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            }

            return $words ? new WP_Error( 'bm_ai_price_refused', $words, array( 'status' => 400 ) ) : null;
        }

        public function rest_update_bot( WP_REST_Request $request )
        {
            $bot_id = (int) $request->get_param('id');
            $post = get_post( $bot_id );

            if ( ! $post || $post->post_type !== 'bm-ai-chat-bot' ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $params = $request->get_json_params();

            if ( isset( $params['settings'] ) && is_array( $params['settings'] ) ) {
                $refused = $this->refuse_pricing( $params['settings'] + Better_Messages_Points_AI_Replies::shown( $this->get_bot_settings( $bot_id ) ) );

                if ( $refused ) {
                    return $refused;
                }
            }

            if ( isset( $params['name'] ) ) {
                $name = sanitize_text_field( $params['name'] );
                if ( ! empty( $name ) ) {
                    wp_update_post(array(
                        'ID'         => $bot_id,
                        'post_title' => $name,
                    ));
                    $this->create_or_update_bot_user( $bot_id, $name );
                }
            }

            if ( isset( $params['avatarId'] ) ) {
                $avatar_id = (int) $params['avatarId'];
                if ( $avatar_id > 0 ) {
                    set_post_thumbnail( $bot_id, $avatar_id );
                } else {
                    delete_post_thumbnail( $bot_id );
                }
            }

            if ( isset( $params['settings'] ) && is_array( $params['settings'] ) ) {
                $new_settings = $params['settings'];
                $old_settings = $this->get_bot_settings( $bot_id );

                foreach ( $new_settings as $key => $value ) {
                    if ( is_string( $value ) ) {
                        if ( $key === 'instruction' || $key === 'summarizationPrompt' || $key === 'welcomeMessage' ) {
                            $new_settings[$key] = sanitize_textarea_field( $value );
                        } else {
                            $new_settings[$key] = sanitize_text_field( $value );
                        }
                    }
                }

                if ( ! empty( $new_settings['fileSearchVectorIds'] ) && is_string( $new_settings['fileSearchVectorIds'] ) ) {
                    $lines = explode( "\n", $new_settings['fileSearchVectorIds'] );
                    $vector_ids = array();
                    $added = 0;
                    foreach ( $lines as $line ) {
                        $line = trim( $line );
                        if ( ! empty( $line ) ) {
                            $vector_ids[] = $line;
                            $added++;
                        }
                        if ( $added >= 2 ) break;
                    }
                    $new_settings['fileSearchVectorIds'] = array_unique( $vector_ids );
                } else if ( isset( $new_settings['fileSearchVectorIds'] ) && is_array( $new_settings['fileSearchVectorIds'] ) ) {
                } else {
                    $new_settings['fileSearchVectorIds'] = $old_settings['fileSearchVectorIds'];
                }

                foreach ( array( 'tools', 'knowledgeTypes', 'knowledgeSources' ) as $list ) {
                    if ( ! isset( $new_settings[ $list ] ) || ! is_array( $new_settings[ $list ] ) ) {
                        $new_settings[ $list ] = isset( $old_settings[ $list ] ) && is_array( $old_settings[ $list ] ) ? $old_settings[ $list ] : array();
                    }
                }

                if ( $this->tools ) {
                    $new_settings = $this->tools->sanitize_bot_settings( $new_settings );
                }

                if ( isset( $new_settings['account'] ) ) {
                    $new_settings['account'] = '';
                }

                if ( isset( $new_settings['monthlyCap'] ) ) {
                    $new_settings['monthlyCap'] = is_numeric( $new_settings['monthlyCap'] ) && (float) $new_settings['monthlyCap'] > 0 ? (string) round( (float) $new_settings['monthlyCap'], 2 ) : '';
                }

                if ( isset( $new_settings['userPricingExemptRoles'] ) && is_array( $new_settings['userPricingExemptRoles'] ) ) {
                    $new_settings['userPricingExemptRoles'] = array_map( 'sanitize_text_field', $new_settings['userPricingExemptRoles'] );
                } else {
                    $new_settings['userPricingExemptRoles'] = $old_settings['userPricingExemptRoles'] ?? array( 'administrator' );
                }

                if ( isset( $new_settings['userPricingExemptRolesMode'] ) ) {
                    $new_settings['userPricingExemptRolesMode'] = $new_settings['userPricingExemptRolesMode'] === 'restrict' ? 'restrict' : 'allow';
                }

                foreach ( array( 'userPricingUnknownAmount' => 0, 'userPricingFreeReplies' => Better_Messages_Points_AI_Replies::MOST_FREE ) as $key => $most ) {
                    if ( isset( $new_settings[ $key ] ) ) {
                        $number = is_scalar( $new_settings[ $key ] ) ? max( 0, (int) $new_settings[ $key ] ) : 0;
                        $new_settings[ $key ] = $number ? (string) ( $most ? min( $most, $number ) : $number ) : '';
                    }
                }

                if ( isset( $new_settings['userPricingFreePer'] ) && ! in_array( $new_settings['userPricingFreePer'], array( 'day', 'week', 'month' ), true ) ) {
                    $new_settings['userPricingFreePer'] = 'day';
                }

                $defaults = $this->get_default_settings();
                $merged = wp_parse_args( $new_settings, $old_settings );
                $merged = wp_parse_args( $merged, $defaults );
                $merged = Better_Messages_Points_AI_Replies::typed( $merged, $new_settings, $old_settings );

                $merged = $this->seal_typed_bot_key( $bot_id, $merged );

                update_post_meta( $bot_id, 'bm-ai-chat-bot-settings', $merged );
            }

            $bot_user = $this->get_bot_user( $bot_id );

            if ( $bot_user ) {
                $this->bot_user_changed( -1 * absint( $bot_user->id ) );
            }

            $post = get_post( $bot_id );
            return $this->format_bot_for_rest( $post );
        }

        private function seal_typed_bot_key( $bot_id, array $settings )
        {
            $ai  = Better_Messages_AI_Provider::ai();
            $key = isset( $settings['apiKey'] ) ? trim( (string) $settings['apiKey'] ) : '';

            if ( ! $ai || $key === '' ) {
                return $settings;
            }

            $provider_id = ! empty( $settings['provider'] ) ? (string) $settings['provider'] : 'openai';

            if ( $ai->keys()->save( $provider_id, $key, Better_Messages_AI_Provider::owner( $bot_id ), array( 'by' => 'better-messages' ) ) ) {
                $settings['apiKey'] = '';
            }

            return $settings;
        }

        public function rest_delete_bot( WP_REST_Request $request )
        {
            $bot_id = (int) $request->get_param('id');
            $post = get_post( $bot_id );

            if ( ! $post || $post->post_type !== 'bm-ai-chat-bot' ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $bot_user = $this->get_bot_user( $bot_id );

            if ( $bot_user ) {
                global $wpdb;
                $wpdb->delete( bm_get_table('guests'), array( 'id' => $bot_user->id ) );
                wp_cache_delete( 'bot_user_' . $bot_id, 'bm_messages' );
                wp_cache_delete( 'guest_user_' . $bot_user->id, 'bm_messages' );
            }

            wp_delete_post( $bot_id, true );

            if ( $this->failures ) {
                $this->failures->forget_bot( $bot_id );
            }

            $ai = Better_Messages_AI_Provider::ai();
            if ( $ai ) {
                if ( method_exists( $ai, 'forget_owner' ) ) {
                    $ai->forget_owner( Better_Messages_AI_Provider::owner( $bot_id ) );
                } else {
                    $ai->keys()->forget_owner( Better_Messages_AI_Provider::owner( $bot_id ) );
                }
            }

            if ( $bot_user ) {
                $this->bot_user_changed( -1 * absint( $bot_user->id ) );
            }

            return array( 'success' => true );
        }

        public function rest_cleanup_bot_data( WP_REST_Request $request )
        {
            global $wpdb;

            $bot_id = (int) $request->get_param('id');
            $post = get_post( $bot_id );

            if ( ! $post || $post->post_type !== 'bm-ai-chat-bot' ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $params = $request->get_json_params();
            $delete_messages        = ! empty( $params['deleteMessages'] );
            $delete_private_threads = ! empty( $params['deletePrivateThreads'] );
            $batch_size             = 10;

            $bot_user = $this->get_bot_user( $bot_id );
            if ( ! $bot_user ) {
                return array( 'done' => true, 'deleted' => 0, 'remaining' => 0 );
            }

            $bot_user_id = absint( $bot_user->id ) * -1;

            $thread_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT thread_id FROM " . bm_get_table('recipients') . " WHERE user_id = %d LIMIT %d",
                $bot_user_id, $batch_size
            ) );

            if ( empty( $thread_ids ) ) {
                return array( 'done' => true, 'deleted' => 0, 'remaining' => 0 );
            }

            $deleted = 0;

            foreach ( $thread_ids as $thread_id ) {
                $thread_type = Better_Messages()->functions->get_thread_type( $thread_id );

                if ( $delete_private_threads && $thread_type === 'thread' ) {
                    $recipients = Better_Messages()->functions->get_recipients( $thread_id );
                    if ( count( $recipients ) <= 2 ) {
                        Better_Messages()->functions->erase_thread( $thread_id );
                        $deleted++;
                        continue;
                    }
                }

                if ( $delete_messages ) {
                    $message_ids = $wpdb->get_col( $wpdb->prepare(
                        "SELECT id FROM " . bm_get_table('messages') . " WHERE thread_id = %d AND sender_id = %d",
                        $thread_id, $bot_user_id
                    ) );

                    foreach ( $message_ids as $message_id ) {
                        Better_Messages()->functions->delete_message( $message_id, $thread_id, false, 'delete' );
                    }

                    if ( ! empty( $message_ids ) ) {
                        do_action( 'better_messages_thread_updated', $thread_id );
                    }
                }

                $wpdb->delete( bm_get_table('recipients'), array(
                    'thread_id' => $thread_id,
                    'user_id'   => $bot_user_id,
                ) );

                $deleted++;
            }

            $remaining = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM " . bm_get_table('recipients') . " WHERE user_id = %d",
                $bot_user_id
            ) );

            return array(
                'done'      => $remaining === 0,
                'deleted'   => $deleted,
                'remaining' => $remaining,
            );
        }

        public function rest_get_bot_conversations( WP_REST_Request $request )
        {
            global $wpdb;

            $bot_id   = (int) $request->get_param('id');
            $page     = max( 1, (int) $request->get_param('page') ?: 1 );
            $per_page = 20;

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $bot_user = $this->get_bot_user( $bot_id );

            if ( ! $bot_user ) {
                return array( 'items' => array(), 'total' => 0, 'page' => 1, 'perPage' => $per_page );
            }

            $bot_user_id = absint( $bot_user->id ) * -1;

            $total = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM " . bm_get_table('recipients') . " WHERE user_id = %d",
                $bot_user_id
            ) );

            if ( $total === 0 ) {
                return array( 'items' => array(), 'total' => 0, 'page' => 1, 'perPage' => $per_page );
            }

            $offset = ( $page - 1 ) * $per_page;
            $thread_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT thread_id FROM " . bm_get_table('recipients') . " WHERE user_id = %d ORDER BY thread_id DESC LIMIT %d OFFSET %d",
                $bot_user_id, $per_page, $offset
            ) );

            if ( empty( $thread_ids ) ) {
                return array( 'items' => array(), 'total' => $total, 'page' => $page, 'perPage' => $per_page );
            }

            $thread_ids = array_map( 'intval', $thread_ids );
            $placeholders = implode( ',', array_fill( 0, count( $thread_ids ), '%d' ) );

            $thread_types = array();
            foreach ( $thread_ids as $tid ) {
                $thread_types[ $tid ] = Better_Messages()->functions->get_thread_type( $tid );
            }

            $count_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT thread_id, COUNT(*) as cnt FROM " . bm_get_table('recipients') . "
                 WHERE thread_id IN ($placeholders) GROUP BY thread_id",
                ...$thread_ids
            ) );
            $thread_recipient_counts = array();
            foreach ( $count_rows as $r ) {
                $thread_recipient_counts[ (int) $r->thread_id ] = (int) $r->cnt;
            }

            $recip_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT thread_id, user_id FROM " . bm_get_table('recipients') . "
                 WHERE thread_id IN ($placeholders) AND user_id != %d
                 ORDER BY thread_id, user_id LIMIT 1000",
                ...array_merge( $thread_ids, array( $bot_user_id ) )
            ) );
            $thread_sample_users = array();
            $all_user_ids = array();
            $all_guest_ids = array();
            foreach ( $recip_rows as $r ) {
                $tid = (int) $r->thread_id;
                $uid = (int) $r->user_id;
                if ( ! isset( $thread_sample_users[ $tid ] ) ) {
                    $thread_sample_users[ $tid ] = array();
                }
                if ( count( $thread_sample_users[ $tid ] ) < 5 ) {
                    $thread_sample_users[ $tid ][] = $uid;
                    if ( $uid > 0 ) {
                        $all_user_ids[] = $uid;
                    } else {
                        $all_guest_ids[] = absint( $uid );
                    }
                }
            }

            $user_names = array();
            if ( ! empty( $all_user_ids ) ) {
                $all_user_ids = array_unique( $all_user_ids );
                $user_placeholders = implode( ',', array_fill( 0, count( $all_user_ids ), '%d' ) );
                $user_rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT ID, display_name FROM {$wpdb->users} WHERE ID IN ($user_placeholders)",
                    ...$all_user_ids
                ) );
                foreach ( $user_rows as $r ) {
                    $user_names[ (int) $r->ID ] = $r->display_name;
                }
            }

            $guest_names = array();
            if ( ! empty( $all_guest_ids ) && isset( Better_Messages()->guests ) ) {
                foreach ( array_unique( $all_guest_ids ) as $gid ) {
                    $guest = Better_Messages()->guests->get_guest_user( $gid );
                    if ( $guest ) {
                        $guest_names[ $gid ] = $guest->name;
                    }
                }
            }

            $last_msg_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT thread_id, MAX(created_at) as last_date FROM " . bm_get_table('messages') . "
                 WHERE thread_id IN ($placeholders) GROUP BY thread_id",
                ...$thread_ids
            ) );
            $last_messages = array();
            foreach ( $last_msg_rows as $r ) {
                $last_messages[ (int) $r->thread_id ] = $r->last_date;
            }

            $chat_room_ids = array();
            foreach ( $thread_ids as $tid ) {
                if ( isset( $thread_types[ $tid ] ) && $thread_types[ $tid ] === 'chat-room' ) {
                    $chat_room_ids[] = $tid;
                }
            }
            $chat_labels = array();
            if ( ! empty( $chat_room_ids ) ) {
                update_meta_cache( 'bm_thread', $chat_room_ids );

                foreach ( $chat_room_ids as $tid ) {
                    Better_Messages()->network->of_thread( $tid, function () use ( $tid, &$chat_labels ) {
                        $chat_post = get_post( Better_Messages()->network->linked_id( $tid, 'chat_id' ) ?: -1 );
                        if ( $chat_post ) {
                            $chat_labels[ $tid ] = $chat_post->post_title;
                        }
                    } );
                }
            }

            $settings_key = 'ai_bot_settings_' . $bot_id;
            $settings_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT bm_thread_id, meta_value FROM " . bm_get_table('threadsmeta') . "
                 WHERE bm_thread_id IN ($placeholders) AND meta_key = %s",
                ...array_merge( $thread_ids, array( $settings_key ) )
            ) );
            $conv_settings_map = array();
            foreach ( $settings_rows as $r ) {
                $val = maybe_unserialize( $r->meta_value );
                if ( ! empty( $val ) ) {
                    $conv_settings_map[ (int) $r->bm_thread_id ] = $val;
                }
            }

            $conversations = array();
            foreach ( $thread_ids as $thread_id ) {
                $thread_type = isset( $thread_types[ $thread_id ] ) ? $thread_types[ $thread_id ] : 'thread';
                $recipient_count = isset( $thread_recipient_counts[ $thread_id ] ) ? $thread_recipient_counts[ $thread_id ] : 0;
                $sample_users = isset( $thread_sample_users[ $thread_id ] ) ? $thread_sample_users[ $thread_id ] : array();

                $label = '';
                if ( $thread_type === 'chat-room' && isset( $chat_labels[ $thread_id ] ) ) {
                    $label = $chat_labels[ $thread_id ];
                } else if ( $thread_type === 'group' || $thread_type === 'course' || $thread_type === 'booking' ) {
                    $label = Better_Messages()->functions->get_thread_title( $thread_id );
                }

                if ( empty( $label ) ) {
                    $participant_names = array();
                    foreach ( $sample_users as $uid ) {
                        if ( $uid > 0 ) {
                            $participant_names[] = isset( $user_names[ $uid ] ) ? $user_names[ $uid ] : sprintf( 'User #%d', $uid );
                        } else {
                            $gid = absint( $uid );
                            $participant_names[] = isset( $guest_names[ $gid ] ) ? $guest_names[ $gid ] : sprintf( 'Guest #%d', $gid );
                        }
                    }
                    $others = $recipient_count - 1 - count( $participant_names );
                    $label = implode( ', ', $participant_names );
                    if ( $others > 0 ) {
                        $label .= sprintf( ' +%d', $others );
                    }
                }

                $conversations[] = array(
                    'threadId'         => $thread_id,
                    'type'             => $thread_type,
                    'label'            => $label,
                    'participantCount' => $recipient_count,
                    'lastMessageDate'  => isset( $last_messages[ $thread_id ] ) ? $last_messages[ $thread_id ] : '',
                    'settings'         => isset( $conv_settings_map[ $thread_id ] ) ? $conv_settings_map[ $thread_id ] : new \stdClass(),
                );
            }

            return array(
                'items'   => $conversations,
                'total'   => $total,
                'page'    => $page,
                'perPage' => $per_page,
            );
        }

        public function rest_add_bot_to_conversation( WP_REST_Request $request )
        {
            $bot_id    = (int) $request->get_param('id');
            $params    = $request->get_json_params();
            $thread_id = isset( $params['threadId'] ) ? (int) $params['threadId'] : 0;

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            if ( $thread_id <= 0 ) {
                return new WP_Error('invalid_thread', 'Thread ID is required', array('status' => 400));
            }

            $thread = Better_Messages()->functions->get_thread( $thread_id );

            if ( ! $thread ) {
                return new WP_Error('thread_not_found', 'Thread not found', array('status' => 404));
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id ) ) {
                return new WP_Error('e2ee_thread', 'Bots cannot be added to end-to-end encrypted conversations', array('status' => 400));
            }

            $bot_user = $this->get_bot_user( $bot_id );

            if ( ! $bot_user ) {
                return new WP_Error('bot_user_not_found', 'Bot user not found', array('status' => 404));
            }

            $bot_user_id = absint( $bot_user->id ) * -1;

            $result = Better_Messages()->functions->add_participant_to_thread( $thread_id, $bot_user_id );

            if ( ! $result ) {
                return new WP_Error('add_failed', 'Failed to add bot to conversation', array('status' => 500));
            }

            return array( 'success' => true );
        }

        public function rest_remove_bot_from_conversation( WP_REST_Request $request )
        {
            $bot_id    = (int) $request->get_param('id');
            $thread_id = (int) $request->get_param('thread_id');

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $bot_user = $this->get_bot_user( $bot_id );

            if ( ! $bot_user ) {
                return new WP_Error('bot_user_not_found', 'Bot user not found', array('status' => 404));
            }

            $bot_user_id = absint( $bot_user->id ) * -1;

            Better_Messages()->functions->remove_participant_from_thread( $thread_id, $bot_user_id );

            return array( 'success' => true );
        }

        public function rest_test_api_key( WP_REST_Request $request )
        {
            $provider_id = sanitize_text_field( $request->get_param('provider') );
            $api_key     = sanitize_text_field( $request->get_param('apiKey') );
            $bot_id      = (int) $request->get_param( 'botId' );

            if ( empty( $provider_id ) ) {
                return new WP_Error( 'missing_provider', 'Provider is required', array( 'status' => 400 ) );
            }

            $provider = Better_Messages_AI_Provider_Factory::create( $provider_id );

            if ( ! $provider ) {
                return new WP_Error( 'invalid_provider', 'Unknown provider', array( 'status' => 400 ) );
            }

            if ( ! empty( $api_key ) ) {
                $provider->set_api_key( $api_key );
            } else {
                if ( $bot_id > 0 && $this->bot_exists( $bot_id ) ) {
                    $provider->set_bot( $bot_id );
                }

                if ( ! Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id ) ) {
                    return new WP_Error( 'no_api_key', 'No API key configured', array( 'status' => 400 ) );
                }
            }

            $models = $provider->get_models_fresh();

            if ( empty( $api_key ) && Better_Messages_AI_Provider::ai() ) {
                $owner = $bot_id > 0 && $this->bot_exists( $bot_id ) ? Better_Messages_AI_Provider::key_owner( $bot_id, $provider_id ) : '';

                if ( is_wp_error( $models ) ) {
                    Better_Messages_AI_Provider::ai()->keys()->mark( $provider_id, false, WordPlus_SDK_AI_Http::kind_of( $models ), $models->get_error_message(), $owner );
                } else {
                    Better_Messages_AI_Provider::ai()->keys()->mark( $provider_id, true, '', '', $owner );
                }
            }

            if ( is_wp_error( $models ) ) {
                return new WP_REST_Response( array(
                    'success' => false,
                    'error'   => $models->get_error_message(),
                ), 200 );
            }

            return new WP_REST_Response( array(
                'success'     => true,
                'modelsCount' => count( $models ),
            ), 200 );
        }

        public function rest_test_callback( WP_REST_Request $request ) {
            $cloud = Better_Messages_Cloud_AI::instance();
            $simulate_blocked = ! empty( $request->get_param('simulateBlocked') );
            $result = $cloud->ping( $simulate_blocked );

            if ( is_wp_error( $result ) ) {
                return new WP_REST_Response( array(
                    'success' => false,
                    'error'   => $result->get_error_message(),
                ), 200 );
            }

            if ( ! empty( $result['success'] ) ) {
                return new WP_REST_Response( array(
                    'success'      => true,
                    'callbackUrl'  => rest_url( 'better-messages/v1/ai/task-result' ),
                ), 200 );
            }

            $error = $result['error'] ?? 'unknown';
            $details = $result['details'] ?? '';
            $status = $result['callback_status'] ?? '';

            return new WP_REST_Response( array(
                'success'        => false,
                'error'          => $error,
                'callbackUrl'    => rest_url( 'better-messages/v1/ai/task-result' ),
                'callbackStatus' => $status,
                'details'        => $details,
            ), 200 );
        }

        public function rest_get_bot_usage( WP_REST_Request $request )
        {
            global $wpdb;

            $bot_id   = (int) $request->get_param('id');
            $page     = max( 1, (int) $request->get_param('page') ?: 1 );
            $per_page = 50;

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $empty = array( 'items' => array(), 'total' => 0, 'page' => 1, 'perPage' => 50, 'totals' => array( 'inputTokens' => 0, 'outputTokens' => 0, 'thinkingTokens' => 0, 'cacheReadTokens' => 0, 'cacheWriteTokens' => 0, 'imagesCount' => 0, 'imageCost' => 0 ) );

            $ai_usage_table = bm_get_table('ai_usage');
            if ( ! $ai_usage_table ) {
                return $empty;
            }

            $total = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$ai_usage_table} WHERE bot_id = %d",
                $bot_id
            ) );

            if ( $total === 0 ) {
                return $empty;
            }

            $offset = ( $page - 1 ) * $per_page;
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, message_id, thread_id, user_id, is_summary, points_charged, cost_data, created_at
                 FROM {$ai_usage_table}
                 WHERE bot_id = %d
                 ORDER BY created_at DESC
                 LIMIT %d OFFSET %d",
                $bot_id, $per_page, $offset
            ) );

            $items = array();

            foreach ( $rows as $row ) {
                $cost = json_decode( $row->cost_data, true );
                if ( ! is_array( $cost ) ) continue;

                $item = array(
                    'id'                => (int) $row->id,
                    'messageId'         => (int) $row->message_id,
                    'threadId'          => (int) $row->thread_id,
                    'date'              => $row->created_at,
                    'model'             => isset( $cost['model'] ) ? $cost['model'] : '',
                    'provider'          => isset( $cost['provider'] ) ? $cost['provider'] : '',
                    'inputTokens'       => (int) ( $cost['inputTokens'] ?? 0 ),
                    'outputTokens'      => (int) ( $cost['outputTokens'] ?? 0 ),
                    'thinkingTokens'    => (int) ( $cost['thinkingTokens'] ?? 0 ),
                    'cacheReadTokens'   => (int) ( $cost['cacheReadTokens'] ?? 0 ),
                    'cacheWriteTokens'  => (int) ( $cost['cacheWriteTokens'] ?? 0 ),
                    'imagesCount'       => (int) ( $cost['imagesCount'] ?? 0 ),
                    'imageCost'         => (float) ( $cost['imageCost'] ?? 0 ),
                    'totalCost'         => isset( $cost['totalCost'] ) ? (float) $cost['totalCost'] : null,
                    'userId'            => (int) $row->user_id,
                );

                if ( Better_Messages_AI_Caps::TRANSCRIPTION === (int) $row->is_summary ) {
                    $item['isTranscription'] = true;
                } elseif ( $row->is_summary ) {
                    $item['isSummary'] = true;
                }

                if ( (int) $row->points_charged > 0 ) {
                    $item['pointsCharged'] = (int) $row->points_charged;
                } elseif ( ! empty( $cost['notCharged'] ) ) {
                    $item['notCharged'] = true;
                }

                $items[] = $item;
            }

            $all_cost_rows = $wpdb->get_col( $wpdb->prepare(
                "SELECT cost_data FROM {$ai_usage_table} WHERE bot_id = %d",
                $bot_id
            ) );

            $ai     = Better_Messages_AI_Provider::ai();
            $totals = $ai ? $ai->totals( $all_cost_rows ) : $empty['totals'];

            $grand_points = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(points_charged), 0) FROM {$ai_usage_table} WHERE bot_id = %d",
                $bot_id
            ) );
            if ( $grand_points > 0 ) {
                $totals['totalPointsCharged'] = $grand_points;
            }

            $not_charged = count( array_filter( $all_cost_rows, function ( $cost ) {
                return strpos( (string) $cost, '"notCharged":1' ) !== false;
            } ) );
            if ( $not_charged > 0 ) {
                $totals['notCharged'] = $not_charged;
            }

            $user_ids = array_unique( array_filter( array_column( $items, 'userId' ) ) );
            $users = array();
            foreach ( $user_ids as $uid ) {
                $user = get_userdata( $uid );
                if ( $user ) {
                    $users[ $uid ] = $user->display_name;
                }
            }

            return array(
                'items'   => $items,
                'total'   => $total,
                'page'    => $page,
                'perPage' => $per_page,
                'totals'  => $totals,
                'users'   => (object) $users,
            );
        }

        public function rest_get_bot_errors( WP_REST_Request $request )
        {
            global $wpdb;

            $bot_id = (int) $request->get_param('id');

            if ( ! $this->bot_exists( $bot_id ) ) {
                return new WP_Error('not_found', 'Bot not found', array('status' => 404));
            }

            $items = array();

            $bot_user = $this->get_bot_user( $bot_id );

            $since = (int) get_option( 'better_messages_ai_failures_since', 0 );

            if ( $since <= 0 ) {
                return array( 'items' => array() );
            }

            if ( $bot_user ) {
                $bot_user_id    = absint( $bot_user->id ) * -1;
                $messages_table = bm_get_table('messages');
                $meta_table     = bm_get_table('meta');

                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT m.id, m.thread_id, m.created_at, em.meta_value as error
                     FROM {$messages_table} m
                     INNER JOIN {$meta_table} em ON em.bm_message_id = m.id AND em.meta_key = 'ai_response_error'
                     WHERE m.sender_id = %d AND m.created_at < %d
                     ORDER BY m.created_at DESC
                     LIMIT 20",
                    $bot_user_id,
                    $since * 10000
                ) );

                foreach ( $rows as $row ) {
                    $items[] = array(
                        'messageId' => (int) $row->id,
                        'threadId'  => (int) $row->thread_id,
                        'date'      => $row->created_at,
                        'error'     => $row->error,
                    );
                }
            }

            $post_meta_errors = get_post_meta( $bot_id, '_bm_ai_errors', true );
            if ( is_array( $post_meta_errors ) ) {
                foreach ( $post_meta_errors as $entry ) {
                    $timestamp = strtotime( get_gmt_from_date( $entry['date'] ) . ' UTC' );

                    if ( $timestamp >= $since ) {
                        continue;
                    }
                    $items[] = array(
                        'messageId' => 0,
                        'threadId'  => (int) $entry['thread_id'],
                        'date'      => $timestamp * 1000 * 10,
                        'error'     => '[' . ucfirst( $entry['type'] ) . '] ' . $entry['error'],
                    );
                }

                usort( $items, function( $a, $b ) {
                    return $b['date'] <=> $a['date'];
                } );
                $items = array_slice( $items, 0, 20 );
            }

            return array( 'items' => $items );
        }

        private function parse_usage_tokens( $usage, $provider = '' )
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->usage( $usage, $provider ) : array(
                'inputTokens'       => 0,
                'outputTokens'      => 0,
                'thinkingTokens'    => 0,
                'cacheReadTokens'   => 0,
                'cacheWriteTokens'  => 0,
                'audioInputTokens'  => 0,
                'audioOutputTokens' => 0,
            );
        }

        public function get_tool_pricing()
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->catalogue()->tool_pricing() : array();
        }

        public function get_web_search_usage( $meta )
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->costs()->web_search( $meta ) : array( 'calls' => 0, 'cost' => 0 );
        }

        private function calc_image_cost( $images )
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->costs()->images( $images ) : 0;
        }

        public function get_image_token_pricing()
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->catalogue()->image_tokens() : array();
        }

        private function calc_image_token_cost( $generation )
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->costs()->image_tokens( $generation ) : null;
        }

        public function get_model_pricing_rules()
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->catalogue()->pricing_rules() : array( 'anthropic' => array(), 'openai' => array(), 'gemini' => array() );
        }

        private function get_pricing_rules_raw()
        {
            $raw = array();

            foreach ( $this->get_model_pricing_rules() as $provider => $provider_rules ) {
                $raw[ $provider ] = array();

                foreach ( $provider_rules as $rule ) {
                    $raw[ $provider ][] = array( '/' . str_replace( '/', '\\/', $rule[0] ) . '/', $rule[1] );
                }
            }

            return $raw;
        }

        public function get_model_pricing( $model_id, $provider )
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->catalogue()->price( (string) $provider, (string) $model_id ) : null;
        }

        public function get_image_pricing()
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai ? $ai->catalogue()->images() : array();
        }

        public function calculate_and_store_cost( $ai_message_id, $meta, $bot_id, $user_id = 0, $thread_id = 0, $is_summary = false )
        {
            $ai = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return null;
            }

            $bot_settings = $this->get_bot_settings( $bot_id );

            $cost_data = $ai->cost( is_array( $meta ) ? $meta : array(), array(
                'owner'  => Better_Messages_AI_Provider::owner( $bot_id ),
                'prices' => array(
                    'input'      => floatval( $bot_settings['inputTokenPrice'] ),
                    'output'     => floatval( $bot_settings['outputTokenPrice'] ),
                    'cacheRead'  => floatval( $bot_settings['cacheReadTokenPrice'] ),
                    'cacheWrite' => floatval( $bot_settings['cacheWriteTokenPrice'] ),
                ),
            ) );

            $cost_data['userId'] = (int) $user_id;

            Better_Messages()->functions->update_message_meta( $ai_message_id, 'ai_cost', json_encode( $cost_data ) );

            global $wpdb;
            $ai_usage_table = bm_get_table('ai_usage');

            if ( $ai_usage_table ) {
                $created_at = 0;

                if ( $ai_message_id > 0 ) {
                    $messages_table = bm_get_table('messages');
                    $msg = $wpdb->get_row( $wpdb->prepare(
                        "SELECT thread_id, created_at FROM {$messages_table} WHERE id = %d",
                        $ai_message_id
                    ) );
                    if ( $msg ) {
                        if ( $thread_id <= 0 ) {
                            $thread_id = (int) $msg->thread_id;
                        }
                        $created_at = (int) $msg->created_at;
                    }
                }

                if ( $created_at <= 0 ) {
                    $created_at = (int) ( microtime( true ) * 1000 ) * 10;
                }

                $row = array(
                    'bot_id'     => (int) $bot_id,
                    'message_id' => (int) $ai_message_id,
                    'thread_id'  => (int) $thread_id,
                    'user_id'    => (int) $user_id,
                    'is_summary' => $is_summary ? 1 : 0,
                    'cost_data'  => json_encode( $cost_data ),
                    'created_at' => $created_at,
                );

                if ( $this->usage_has_costs() ) {
                    $row['provider'] = substr( sanitize_key( isset( $cost_data['provider'] ) ? (string) $cost_data['provider'] : (string) $bot_settings['provider'] ), 0, 60 );
                    $row['account']  = $this->answered_on( (int) $bot_id, $row['provider'] );
                    $row['cost']     = isset( $cost_data['totalCost'] ) && is_numeric( $cost_data['totalCost'] ) ? (float) $cost_data['totalCost'] : null;
                }

                $wpdb->insert( $ai_usage_table, $row );

                if ( $this->caps ) {
                    $this->caps->forget();

                    if ( isset( $row['cost'] ) && null !== $row['cost'] ) {
                        $this->caps->maybe_warn( (int) $bot_id, $row['provider'], $row['account'] );
                    }
                }
            }

            return $cost_data;
        }

        public function usage_has_costs()
        {
            static $has = null;

            if ( null === $has ) {
                $has = version_compare( (string) get_option( 'better_messages_2_db_version', '0' ), '3.08', '>=' );
            }

            return $has;
        }

        private function format_bot_for_rest( $post )
        {
            $settings = Better_Messages_Points_AI_Replies::shown( $this->get_bot_settings( $post->ID ) );
            $bot_user = $this->get_bot_user( $post->ID );
            $bot_user_id = $bot_user ? absint( $bot_user->id ) * -1 : 0;

            $avatar_id  = get_post_thumbnail_id( $post->ID );
            $avatar_url = $avatar_id ? wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';

            $settings['apiKey'] = '';

            return array(
                'id'         => $post->ID,
                'name'       => $post->post_title,
                'botUserId'  => $bot_user_id,
                'avatarId'   => (int) $avatar_id,
                'avatarUrl'  => $avatar_url ?: '',
                'settings'   => $settings,
                'ownKeys'    => (object) Better_Messages_AI_Provider_Factory::present_keys( $post->ID ),
                'trouble'    => $this->failures ? $this->failures->trouble( $post->ID ) : null,
            );
        }

        public function handle_cloud_ai_task_result( WP_REST_Request $request ) {
            $body = $request->get_json_params();

            $task_id    = isset( $body['task_id'] ) ? sanitize_text_field( $body['task_id'] ) : '';
            $request_id = isset( $body['request_id'] ) ? sanitize_text_field( $body['request_id'] ) : '';
            $success    = ! empty( $body['success'] );

            if ( ! $success ) {
                $error = isset( $body['error'] ) ? $body['error'] : 'Unknown error';
                if ( defined( 'BM_DEBUG' ) && BM_DEBUG ) {
                    error_log( 'Better Messages Cloud AI task failed: ' . $error );
                }

                if ( $error === 'unreadable_audio' && isset( $body['type'] ) && $body['type'] === 'transcribe' ) {
                    $original      = isset( $body['original'] ) ? $body['original'] : array();
                    $message_id    = isset( $original['message_id'] ) ? intval( $original['message_id'] ) : 0;
                    $attachment_id = isset( $original['attachment_id'] ) ? intval( $original['attachment_id'] ) : 0;

                    if ( $message_id > 0 && $attachment_id > 0 ) {
                        $this->mark_voice_unreadable( $message_id, $attachment_id );
                    }
                }

                return new WP_REST_Response( array( 'status' => 'error', 'message' => $error ), 200 );
            }

            if ( isset( $body['moderate'] ) ) {
                $moderate   = $body['moderate'];
                $original   = isset( $body['original'] ) ? $body['original'] : array();
                $message_id = 0;

                if ( isset( $original['message_id'] ) ) {
                    $message_id = intval( $original['message_id'] );
                }

                if ( $message_id > 0 ) {
                    $this->process_cloud_moderation_result( $message_id, $moderate );
                }
            }

            if ( isset( $body['transcribe'] ) ) {
                $transcribe = $body['transcribe'];
                $original   = isset( $body['original'] ) ? $body['original'] : array();

                $message_id    = isset( $original['message_id'] ) ? intval( $original['message_id'] ) : 0;
                $attachment_id = isset( $original['attachment_id'] ) ? intval( $original['attachment_id'] ) : 0;

                if ( $message_id > 0 && $attachment_id > 0 ) {
                    $this->process_cloud_transcription_result( $message_id, $attachment_id, $transcribe );
                }
            }

            if ( isset( $body['translate'] ) ) {
                do_action( 'better_messages_cloud_ai_translate_result', $body['translate'], $request_id );
            }

            return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
        }

        private function process_cloud_moderation_result( $message_id, $result ) {
            global $wpdb;

            $is_flagged = ! empty( $result['flagged'] );
            $category   = isset( $result['category'] ) ? $result['category'] : '';
            $reason     = isset( $result['reason'] ) && ! ( function_exists( 'Better_Messages_Locked' ) && Better_Messages_Locked()->send_of( $message_id ) ) ? $result['reason'] : '';

            $flagged_categories = array();
            if ( $is_flagged && ! empty( $category ) && $category !== 'safe' ) {
                $flagged_categories[] = $category;
            }

            $normalized_result = array(
                'flagged'            => $is_flagged,
                'category'           => $category,
                'reason'             => $reason,
                'flagged_categories' => $flagged_categories,
            );

            $message = Better_Messages()->functions->get_message( $message_id );
            if ( ! $message ) {
                return;
            }

            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_moderation_pending' );

            $already_flagged = Better_Messages()->functions->get_message_meta( $message_id, 'ai_moderation_flagged' );
            if ( ! empty( $already_flagged ) ) {
                return;
            }

            $was_waiting = ( (int) $message->is_pending === 2 );

            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_flagged', $is_flagged ? '1' : '0' );
            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_categories', wp_json_encode( $flagged_categories ) );
            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_result', wp_json_encode( $normalized_result ) );
            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_provider', 'bm' );

            if ( $is_flagged ) {
                if ( $was_waiting ) {
                    $table = bm_get_table( 'messages' );
                    $wpdb->query( $wpdb->prepare( "UPDATE $table SET is_pending = 1 WHERE id = %d", $message_id ) );
                }

                $message->ai_moderation_result = $normalized_result;
                $this->notify_ai_moderation( $message );
            } else {
                if ( $was_waiting ) {
                    $this->release_ai_pending_message( $message );
                }
            }
        }

        private function process_cloud_transcription_result( $message_id, $attachment_id, $result ) {
            $text = isset( $result['text'] ) ? $result['text'] : '';

            if ( metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                return;
            }

            update_post_meta( $attachment_id, 'bm_voice_transcription', $text );
            delete_transient( 'bm_transcribing_' . $attachment_id );
            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );

            $message = Better_Messages()->functions->get_message( $message_id );
            if ( $message ) {
                Better_Messages()->functions->update_message_update_time( $message_id );
                do_action( 'better_messages_message_meta_updated', (int) $message->thread_id, $message_id, 'bm_voice_transcription', $text );
            }
        }

        private function release_ai_pending_message( $message ) {
            global $wpdb;

            $table = bm_get_table( 'messages' );

            $wpdb->query( $wpdb->prepare(
                "UPDATE $table SET is_pending = 0 WHERE id = %d",
                $message->id
            ) );

            $saved_message = Better_Messages()->functions->get_message_meta( $message->id, 'pending_args' );
            Better_Messages()->functions->delete_message_meta( $message->id, 'pending_args' );

            if ( is_a( $saved_message, 'BM_Messages_Message' ) ) {
                $this->send_deferred_push_notifications( $saved_message );
            }
        }

        private function send_deferred_push_notifications( $message ) {
            if ( ! Better_Messages()->websocket ) {
                return;
            }

            $sender_id = (int) $message->sender_id;
            $thread_id = (int) $message->thread_id;

            $message->push_deferred = false;
            $message->is_pending    = 0;
            $message->is_update     = false;
            $message->send_push     = isset( $message->push_intent ) ? (bool) $message->push_intent : true;
            $message->mobile_push   = isset( $message->mobile_push_intent ) ? (bool) $message->mobile_push_intent : true;

            if ( $message->mobile_push ) {
                $mobile = apply_filters( 'better_messages_realtime_server_send_data', array(), $message );

                if ( ! empty( $mobile['mobile_pushs'] ) ) {
                    Better_Messages()->websocket->send_mobile_pushs( $mobile['mobile_pushs'] );
                }
            }

            $recipient_ids = Better_Messages()->notification_levels->get_notify_recipients( $message, 'push' );
            $urls          = Better_Messages()->functions->member_thread_urls( $recipient_ids, $thread_id );

            foreach ( $recipient_ids as $recipient_id ) {
                if ( $recipient_id === 0 || $recipient_id === $sender_id ) {
                    continue;
                }

                if ( ! Better_Messages()->notifications->user_web_push_enabled( $recipient_id ) ) {
                    continue;
                }

                $notification = Better_Messages()->push_content->for_message( $message, $recipient_id, $urls[ (int) $recipient_id ] ?? '' );

                Better_Messages()->websocket->send_push_notification( $recipient_id, $notification, 'new_message', $thread_id, $message->id, $sender_id );
            }
        }

        public function retry_pending_moderation() {
            global $wpdb;

            $meta_table = bm_get_table( 'meta' );
            $table      = bm_get_table( 'messages' );
            $now        = time();

            $rows = $wpdb->get_results(
                "SELECT meta.bm_message_id as id, meta.meta_value as pending_since
                 FROM $meta_table meta
                 WHERE meta.meta_key = 'bm_moderation_pending'
                 ORDER BY meta.bm_message_id ASC
                 LIMIT 10"
            );

            if ( empty( $rows ) ) {
                return;
            }

            foreach ( $rows as $row ) {
                $message_id   = (int) $row->id;
                $pending_since = (int) $row->pending_since;
                $age = $now - $pending_since;

                if ( $age < 30 ) {
                    continue;
                }

                if ( $age > 1800 ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_moderation_pending' );

                    $message_obj = Better_Messages()->functions->get_message( $message_id );
                    if ( $message_obj && (int) $message_obj->is_pending === 2 ) {
                        $this->release_ai_pending_message( $message_obj );
                    }
                    continue;
                }

                $message = Better_Messages()->functions->get_message( $message_id );
                if ( ! $message ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_moderation_pending' );
                    continue;
                }

                $content = strip_tags( $message->message );
                if ( empty( trim( $content ) ) ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_moderation_pending' );
                    if ( (int) $message->is_pending === 2 ) {
                        $this->release_ai_pending_message( $message );
                    }
                    continue;
                }

                $moderate = $this->build_bm_moderate_payload( $message_id, $content, $message->thread_id, $message->sender_id );

                $result = Better_Messages_Cloud_AI::instance()->send_task(
                    'moderate',
                    array( 'moderate' => $moderate ),
                    true,
                    15
                );

                if ( is_wp_error( $result ) ) {
                    continue;
                }

                $moderate_result = isset( $result['moderate'] ) ? $result['moderate'] : null;
                if ( $moderate_result ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_moderation_pending' );
                    $this->process_cloud_moderation_result( $message_id, $moderate_result );
                }
            }
        }

        public function retry_pending_transcriptions() {
            global $wpdb;

            $meta_table = bm_get_table( 'meta' );
            $now        = time();

            $own_sql = Better_Messages()->network->own_files_sql( '`meta`.`bm_message_id`' );

            if ( $own_sql !== '' ) {
                $own_sql = " AND ( {$own_sql} OR CAST( `meta`.`meta_value` AS UNSIGNED ) < " . ( $now - 1800 ) . ' )';
            }

            $rows = $wpdb->get_results(
                "SELECT meta.bm_message_id as id, meta.meta_value as pending_since
                 FROM $meta_table meta
                 WHERE meta.meta_key = 'bm_transcription_pending'{$own_sql}
                 ORDER BY meta.bm_message_id ASC
                 LIMIT 10"
            );

            if ( empty( $rows ) ) {
                return;
            }

            foreach ( $rows as $row ) {
                $message_id    = (int) $row->id;
                $pending_since = (int) $row->pending_since;
                $age           = $now - $pending_since;

                if ( $age < 30 ) {
                    continue;
                }

                if ( $age > 1800 ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                    $attachment_id = $this->get_voice_attachment_id( $message_id );
                    if ( $attachment_id ) {
                        delete_transient( 'bm_transcribing_' . $attachment_id );
                    }
                    continue;
                }

                if ( ! Better_Messages()->network->has_files_here( $message_id ) ) {
                    continue;
                }

                $attachment_id = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages', true );
                if ( ! $attachment_id ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                    continue;
                }

                if ( metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) || $this->is_voice_unreadable( $attachment_id ) ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                    delete_transient( 'bm_transcribing_' . $attachment_id );
                    continue;
                }

                if ( ! Better_Messages()->functions->claim_transient( 'bm_transcribing_' . $attachment_id, 2 * MINUTE_IN_SECONDS ) ) {
                    continue;
                }

                $result = Better_Messages_Cloud_AI::instance()->transcribe( $attachment_id, $message_id );

                if ( is_wp_error( $result ) ) {
                    if ( $result->get_error_code() === 'unreadable_audio' ) {
                        $this->mark_voice_unreadable( $message_id, $attachment_id );
                    } elseif ( ! in_array( $result->get_error_code(), array( 'cloud_ai_timeout', 'cloud_ai_unavailable' ), true ) ) {
                        delete_transient( 'bm_transcribing_' . $attachment_id );
                    }
                    continue;
                }

                $text = isset( $result['text'] ) ? $result['text'] : '';
                $this->process_cloud_transcription_result( $message_id, $attachment_id, array( 'text' => $text ) );
            }
        }

        public function is_transcription_available() {
            $provider = Better_Messages()->settings['voiceTranscriptionProvider'] ?? 'openai';
            $available = ( $provider === 'bm' && Better_Messages()->functions->can_use_premium_code() )
                || ( $provider === 'openai' && class_exists( 'Better_Messages_AI_Provider_Factory' ) && Better_Messages_AI_Provider_Factory::has_key( 'openai' ) );
            return array( $provider, $available );
        }

        public function is_transcription_configured() {
            if ( ! class_exists( 'BP_Better_Messages_Voice_Messages' ) || ! $this->api ) {
                return false;
            }

            list( , $available ) = $this->is_transcription_available();

            return $available;
        }

        public function is_transcription_enabled() {
            return $this->is_transcription_configured() && Better_Messages()->settings['voiceTranscription'] === '1';
        }

        public function bot_accepts_voice_input( $bot_settings ) {
            if ( ! $this->is_transcription_configured() ) {
                return false;
            }

            $enabled = isset( $bot_settings['voiceInput'] ) ? $bot_settings['voiceInput'] : '1';

            return $enabled === '1';
        }

        public function get_voice_attachment_id( $message_id ) {
            if ( ! Better_Messages()->network->has_files_here( $message_id ) ) {
                return 0;
            }

            $attachment_id = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages', true );

            return $attachment_id ? (int) $attachment_id : 0;
        }

        public function is_voice_unreadable( $attachment_id ) {
            return metadata_exists( 'post', (int) $attachment_id, 'bm_voice_unreadable' );
        }

        public function unreadable_voice_error() {
            return new WP_Error(
                'unreadable_audio',
                _x( 'This recording is damaged and can\'t be transcribed', 'Rest API Error', 'bp-better-messages' ),
                array( 'status' => 422 )
            );
        }

        private function mark_voice_unreadable( $message_id, $attachment_id ) {
            if ( ! metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                update_post_meta( $attachment_id, 'bm_voice_unreadable', time() );
            }

            delete_transient( 'bm_transcribing_' . $attachment_id );
            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );

            $message = Better_Messages()->functions->get_message( $message_id );

            if ( $message ) {
                Better_Messages()->functions->update_message_update_time( $message_id );
                do_action( 'better_messages_message_meta_updated', (int) $message->thread_id, $message_id, 'bm_voice_unreadable', true );
            }
        }

        public function get_audio_copy( $attachment_id ) {
            $copy = Better_Messages_Storage()->get_local_copy( (int) $attachment_id, 25 * 1024 * 1024 );

            if ( ! is_wp_error( $copy ) ) {
                return $copy;
            }

            if ( $copy->get_error_code() === 'bm_storage_too_large' ) {
                return new WP_Error( 'file_too_large', 'Audio file exceeds 25MB limit' );
            }

            if ( $copy->get_error_code() === 'bm_storage_missing' ) {
                return new WP_Error( 'file_not_found', 'Audio file not found' );
            }

            return $copy;
        }

        public function get_voice_transcript( $message_id, $transcribe = false ) {
            return Better_Messages()->network->of_files( $message_id, function () use ( $message_id, $transcribe ) {
                return $this->read_voice_transcript( $message_id, $transcribe );
            } );
        }

        private function read_voice_transcript( $message_id, $transcribe ) {
            $attachment_id = $this->get_voice_attachment_id( $message_id );

            if ( ! $attachment_id ) {
                return null;
            }

            if ( metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                $stored = get_post_meta( $attachment_id, 'bm_voice_transcription', true );

                return is_string( $stored ) ? $stored : '';
            }

            if ( ! $transcribe || ! $this->is_transcription_configured() ) {
                return null;
            }

            $text = $this->transcribe_voice_attachment( $message_id, $attachment_id );

            if ( is_wp_error( $text ) ) {
                if ( in_array( $text->get_error_code(), array( 'already_processing', 'cloud_ai_timeout' ), true ) ) {
                    return $this->wait_for_voice_transcript( $attachment_id );
                }

                return null;
            }

            return $text;
        }

        private function wait_for_voice_transcript( $attachment_id, $timeout = 30 ) {
            $waited = 0;

            while ( $waited < $timeout ) {
                sleep( 2 );
                $waited += 2;

                wp_cache_delete( $attachment_id, 'post_meta' );

                if ( metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                    $stored = get_post_meta( $attachment_id, 'bm_voice_transcription', true );

                    return is_string( $stored ) ? $stored : '';
                }

                if ( $this->is_voice_unreadable( $attachment_id ) ) {
                    return null;
                }
            }

            return null;
        }

        public function mark_voice_transcription_pending( $message ) {
            $message_id    = (int) $message->id;
            $attachment_id = $this->get_voice_attachment_id( $message_id );

            if ( ! $attachment_id || metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) || $this->is_voice_unreadable( $attachment_id ) ) {
                return;
            }

            $bot_will_transcribe = $this->thread_bot_accepts_voice_input( (int) $message->thread_id, (int) $message->sender_id );
            $auto_transcribe     = $this->is_transcription_enabled() && Better_Messages()->settings['voiceTranscriptionAuto'] === '1';

            if ( ! $bot_will_transcribe && ! $auto_transcribe ) {
                return;
            }

            Better_Messages()->functions->update_message_meta( $message_id, 'bm_transcription_pending', time() );

            if ( $bot_will_transcribe ) {
                return;
            }

            $url = add_query_arg( array(
                'message_id' => $message_id,
                'secret'     => $this->get_ai_request_secret(),
            ), Better_Messages()->functions->get_rest_api_url() . 'ai/transcribeVoiceBackground' );

            wp_remote_get( $url, array(
                'blocking' => false,
                'timeout'  => 0,
            ) );
        }

        private function thread_bot_accepts_voice_input( $thread_id, $sender_id ) {
            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if ( count( $recipients ) !== 2 ) {
                return false;
            }

            foreach ( $recipients as $recipient ) {
                $user_id = (int) $recipient->user_id;

                if ( $user_id === $sender_id || $user_id >= 0 ) {
                    continue;
                }

                $bot_id = $this->get_bot_id_from_user( $user_id );

                if ( ! $bot_id || ! $this->bot_exists( $bot_id ) ) {
                    continue;
                }

                $settings = $this->get_bot_settings( $bot_id );

                if ( str_contains( $settings['model'], '-audio-' ) ) {
                    continue;
                }

                if ( $this->bot_accepts_voice_input( $settings ) ) {
                    return true;
                }
            }

            return false;
        }

        public function handle_background_transcription( WP_REST_Request $request ) {
            Better_Messages()->functions->end_browser_output();

            $message_id    = (int) $request->get_param( 'message_id' );
            $attachment_id = $this->get_voice_attachment_id( $message_id );

            if ( ! $attachment_id || metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );

                return new WP_REST_Response( array( 'status' => 'skipped' ), 200 );
            }

            $this->transcribe_voice_attachment( $message_id, $attachment_id );

            return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
        }

        public function record_transcription( $message_id, $bot_id = 0 ) {
            global $wpdb;

            if ( ! is_object( $this->api ) || ! property_exists( $this->api, 'last_transcription' ) ) {
                return;
            }

            $done = $this->api->last_transcription;
            $this->api->last_transcription = null;

            if ( ! is_array( $done ) || ! $this->usage_has_costs() ) {
                return;
            }

            $message = Better_Messages()->functions->get_message( $message_id );
            $usage   = isset( $done['usage'] ) && is_array( $done['usage'] ) ? $done['usage'] : array();
            $cost    = isset( $done['cost'] ) && is_numeric( $done['cost'] ) ? (float) $done['cost'] : null;

            $wpdb->insert( bm_get_table( 'ai_usage' ), array(
                'bot_id'     => (int) $bot_id,
                'message_id' => (int) $message_id,
                'thread_id'  => $message ? (int) $message->thread_id : 0,
                'user_id'    => $message ? (int) $message->sender_id : 0,
                'is_summary' => Better_Messages_AI_Caps::TRANSCRIPTION,
                'cost_data'  => wp_json_encode( array(
                    'provider'      => 'openai',
                    'model'         => isset( $done['model'] ) ? (string) $done['model'] : '',
                    'inputTokens'   => isset( $usage['input'] ) ? (int) $usage['input'] : 0,
                    'outputTokens'  => isset( $usage['output'] ) ? (int) $usage['output'] : 0,
                    'seconds'       => isset( $usage['seconds'] ) ? (float) $usage['seconds'] : 0,
                    'transcription' => true,
                    'totalCost'     => $cost,
                ) ),
                'created_at' => (int) ( microtime( true ) * 1000 ) * 10,
                'provider'   => 'openai',
                'account'    => '',
                'cost'       => $cost,
            ) );

            if ( $this->caps ) {
                $this->caps->forget();

                if ( null !== $cost ) {
                    $this->caps->maybe_warn( (int) $bot_id, 'openai', '' );
                }
            }
        }

        public function transcribe_voice_attachment( $message_id, $attachment_id ) {
            if ( $this->is_voice_unreadable( $attachment_id ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                return $this->unreadable_voice_error();
            }

            $lock_key = 'bm_transcribing_' . $attachment_id;

            if ( ! Better_Messages()->functions->claim_transient( $lock_key, 2 * MINUTE_IN_SECONDS ) ) {
                return new WP_Error(
                    'already_processing',
                    _x( 'Transcription is already in progress', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 409 )
                );
            }

            $provider = Better_Messages()->settings['voiceTranscriptionProvider'] ?? 'openai';

            if ( $provider === 'bm' ) {
                $result = Better_Messages_Cloud_AI::instance()->transcribe( $attachment_id, $message_id );

                if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'cloud_ai_timeout', 'cloud_ai_unavailable' ), true ) ) {
                    Better_Messages()->functions->update_message_meta( $message_id, 'bm_transcription_pending', time() );
                    return $result;
                }

                if ( is_wp_error( $result ) && $result->get_error_code() === 'unreadable_audio' ) {
                    $this->mark_voice_unreadable( $message_id, $attachment_id );
                    return $result;
                }

                if ( is_wp_error( $result ) ) {
                    delete_transient( $lock_key );
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                    $this->site_failure( 'transcription', $result, 'bm', '', $message_id );
                    return $result;
                }

                $text = isset( $result['text'] ) ? $result['text'] : '';
            } else {
                $bot_id = (int) Better_Messages()->functions->get_message_meta( $message_id, 'ai_bot_id' );
                $result = $this->caps ? $this->caps->transcription_refusal( $bot_id ) : null;

                if ( null === $result ) {
                    $result = $this->api->transcribe_audio( $attachment_id );

                    if ( ! is_wp_error( $result ) ) {
                        $this->record_transcription( $message_id, $bot_id );
                    }
                }

                if ( is_wp_error( $result ) ) {
                    delete_transient( $lock_key );
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );
                    $this->site_failure( 'transcription', $result, $this->api->get_provider_id(), (string) ( Better_Messages()->settings['voiceTranscriptionModel'] ?? '' ), $message_id );
                    return $result;
                }

                $text = $result;
            }

            if ( ! is_string( $text ) ) {
                $text = '';
            }

            update_post_meta( $attachment_id, 'bm_voice_transcription', $text );
            delete_transient( $lock_key );
            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_transcription_pending' );

            $message = Better_Messages()->functions->get_message( $message_id );

            if ( $message ) {
                Better_Messages()->functions->update_message_update_time( $message_id );
                do_action( 'better_messages_message_meta_updated', (int) $message->thread_id, $message_id, 'bm_voice_transcription', $text );
            }

            return $text;
        }

        private function get_language_names() {
            return array(
                'af' => 'Afrikaans', 'ar' => 'Arabic', 'az' => 'Azerbaijani', 'be' => 'Belarusian',
                'bg' => 'Bulgarian', 'bn' => 'Bengali', 'bs' => 'Bosnian', 'ca' => 'Catalan',
                'cs' => 'Czech', 'cy' => 'Welsh', 'da' => 'Danish', 'de' => 'German',
                'el' => 'Greek', 'en' => 'English', 'es' => 'Spanish', 'et' => 'Estonian',
                'eu' => 'Basque', 'fa' => 'Persian', 'fi' => 'Finnish', 'fr' => 'French',
                'ga' => 'Irish', 'gl' => 'Galician', 'gu' => 'Gujarati', 'he' => 'Hebrew',
                'hi' => 'Hindi', 'hr' => 'Croatian', 'hu' => 'Hungarian', 'hy' => 'Armenian',
                'id' => 'Indonesian', 'is' => 'Icelandic', 'it' => 'Italian', 'ja' => 'Japanese',
                'ka' => 'Georgian', 'kk' => 'Kazakh', 'km' => 'Khmer', 'kn' => 'Kannada',
                'ko' => 'Korean', 'lo' => 'Lao', 'lt' => 'Lithuanian', 'lv' => 'Latvian',
                'mk' => 'Macedonian', 'ml' => 'Malayalam', 'mr' => 'Marathi', 'ms' => 'Malay',
                'my' => 'Burmese', 'ne' => 'Nepali', 'nl' => 'Dutch', 'no' => 'Norwegian',
                'pa' => 'Punjabi', 'pl' => 'Polish', 'pt' => 'Portuguese', 'ro' => 'Romanian',
                'ru' => 'Russian', 'si' => 'Sinhala', 'sk' => 'Slovak', 'sl' => 'Slovenian',
                'sr' => 'Serbian', 'sv' => 'Swedish', 'sw' => 'Swahili', 'ta' => 'Tamil',
                'te' => 'Telugu', 'th' => 'Thai', 'tl' => 'Tagalog', 'tr' => 'Turkish',
                'uk' => 'Ukrainian', 'ur' => 'Urdu', 'uz' => 'Uzbek', 'vi' => 'Vietnamese',
                'zh' => 'Chinese',
            );
        }

        public function get_all_translation_languages() {
            $names = $this->get_language_names();
            $native = array(
                'af' => 'Afrikaans', 'ar' => 'العربية', 'az' => 'Azərbaycan', 'be' => 'Беларуская',
                'bg' => 'Български', 'bn' => 'বাংলা', 'bs' => 'Bosanski', 'ca' => 'Català',
                'cs' => 'Čeština', 'cy' => 'Cymraeg', 'da' => 'Dansk', 'de' => 'Deutsch',
                'el' => 'Ελληνικά', 'en' => 'English', 'es' => 'Español', 'et' => 'Eesti',
                'eu' => 'Euskara', 'fa' => 'فارسی', 'fi' => 'Suomi', 'fr' => 'Français',
                'ga' => 'Gaeilge', 'gl' => 'Galego', 'gu' => 'ગુજરાતી', 'he' => 'עברית',
                'hi' => 'हिन्दी', 'hr' => 'Hrvatski', 'hu' => 'Magyar', 'hy' => 'Հայերեն',
                'id' => 'Bahasa Indonesia', 'is' => 'Íslenska', 'it' => 'Italiano', 'ja' => '日本語',
                'ka' => 'ქართული', 'kk' => 'Қазақша', 'km' => 'ខ្មែរ', 'kn' => 'ಕನ್ನಡ',
                'ko' => '한국어', 'lo' => 'ລາວ', 'lt' => 'Lietuvių', 'lv' => 'Latviešu',
                'mk' => 'Македонски', 'ml' => 'മലയാളം', 'mr' => 'मराठी', 'ms' => 'Bahasa Melayu',
                'my' => 'မြန်မာ', 'ne' => 'नेपाली', 'nl' => 'Nederlands', 'no' => 'Norsk',
                'pa' => 'ਪੰਜਾਬੀ', 'pl' => 'Polski', 'pt' => 'Português', 'ro' => 'Română',
                'ru' => 'Русский', 'si' => 'සිංහල', 'sk' => 'Slovenčina', 'sl' => 'Slovenščina',
                'sr' => 'Српски', 'sv' => 'Svenska', 'sw' => 'Kiswahili', 'ta' => 'தமிழ்',
                'te' => 'తెలుగు', 'th' => 'ไทย', 'tl' => 'Tagalog', 'tr' => 'Türkçe',
                'uk' => 'Українська', 'ur' => 'اردو', 'uz' => 'Oʻzbek', 'vi' => 'Tiếng Việt',
                'zh' => '中文',
            );

            $result = array();
            foreach ( $names as $code => $english ) {
                $n = isset( $native[ $code ] ) ? $native[ $code ] : $english;
                $label = ( $n !== $english ) ? $n . ' (' . $english . ')' : $english;
                $result[] = array( 'id' => $code, 'label' => $label );
            }
            return $result;
        }

        private function is_translation_available() {
            return Better_Messages()->functions->can_use_premium_code();
        }

        public function translate_messages( WP_REST_Request $request ) {
            $thread_id   = intval( $request->get_param( 'id' ) );
            $body        = $request->get_json_params();
            $message_ids = isset( $body['message_ids'] ) ? array_map( 'intval', (array) $body['message_ids'] ) : array();
            $message_ids = array_slice( array_values( array_unique( $message_ids ) ), 0, 25 );
            $user_id     = Better_Messages()->functions->get_current_user_id();
            $target_lang = Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_translation_language', true );

            if ( empty( $target_lang ) ) {
                return new WP_Error( 'no_language', 'No translation language set', array( 'status' => 400 ) );
            }

            if ( ! $this->user_translates_thread( $user_id, $thread_id ) ) {
                return new WP_REST_Response( array( 'status' => 'skipped' ), 200 );
            }

            $message_ids = Better_Messages_Points_Reading::readable( $message_ids, $user_id );

            $texts = array();

            $lock = Better_Messages()->functions->lock( 'translate|' . $thread_id . '|' . $target_lang );

            foreach ( $message_ids as $msg_id ) {
                $message = Better_Messages()->functions->get_message( $msg_id );
                if ( ! $message || (int) $message->thread_id !== $thread_id ) continue;

                wp_cache_delete( $msg_id, 'bm_message_meta' );

                $all = $this->get_translations( $msg_id );
                if ( array_key_exists( $target_lang, $all ) ) continue;

                $pending = $this->get_translations_pending( $msg_id );
                if ( isset( $pending[ $target_lang ] ) && ( time() - (int) $pending[ $target_lang ] ) < 120 ) continue;

                if ( ! $this->is_translatable_content( $message->message ) ) continue;
                if ( $this->is_location_message( $msg_id ) ) continue;

                $sender_id = (int) $message->sender_id;
                $plain     = wp_strip_all_tags( $message->message );
                $skip      = $sender_id === 0
                    || $sender_id === $user_id
                    || ! preg_match( '/\pL/u', $plain );

                if ( $skip ) {
                    $all[ $target_lang ] = '';
                    $this->save_translations( $msg_id, $all );
                    continue;
                }

                $text = $this->prepare_translation_text( $message->message );
                $texts[] = array(
                    'key'  => (string) $msg_id,
                    'text' => $text,
                );

                $pending[ $target_lang ] = time();
                $this->save_translations_pending( $msg_id, $pending );
            }

            Better_Messages()->functions->unlock( $lock );

            if ( empty( $texts ) ) {
                return new WP_REST_Response( array( 'status' => 'nothing_to_translate' ), 200 );
            }

            $result = Better_Messages_Cloud_AI::instance()->translate( $texts, $target_lang );

            if ( is_wp_error( $result ) ) {
                $this->clear_pending_for_texts( $texts, $target_lang );
                return $result;
            }

            if ( isset( $result['request_id'] ) ) {
                set_transient( 'bm_translate_req_' . $result['request_id'], array(
                    'target_lang' => $target_lang,
                    'thread_id'   => $thread_id,
                ), 30 * MINUTE_IN_SECONDS );
            }

            return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
        }

        private function translation_default_on() {
            return Better_Messages()->settings['aiTranslationDefaultOn'] === '1';
        }

        private function translation_flag_on( $flag ) {
            $flag = (int) $flag;

            return $flag === 1 || ( $flag === 0 && $this->translation_default_on() );
        }

        public function user_can_translate( $user_id ) {
            $user_id = (int) $user_id;
            if ( $user_id <= 0 ) return false;
            if ( Better_Messages()->hooks->is_view_restricted( $user_id ) ) return false;

            if ( user_can( $user_id, 'manage_options' ) ) return true;

            return Better_Messages()->functions->role_list_allows( 'aiTranslationRoles', $user_id );
        }

        public function thread_translation_allowed( $thread_id ) {
            $thread_id = (int) $thread_id;
            $settings  = Better_Messages()->settings;
            $type      = Better_Messages()->functions->get_thread_type( $thread_id );

            if ( $type === 'chat-room' ) return $settings['aiTranslationChatRooms'] === '1';
            if ( $type === 'group' || $type === 'course' || $type === 'booking' ) return $settings['aiTranslationGroups'] === '1';

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            return count( $recipients ) > 2
                ? $settings['aiTranslationGroups'] === '1'
                : $settings['aiTranslationPrivate'] === '1';
        }

        public function can_translate_thread( $can, $user_id, $thread_id ) {
            $user_id   = (int) $user_id;
            $thread_id = (int) $thread_id;

            if ( $user_id <= 0 || $thread_id <= 0 ) return false;
            if ( ! $this->user_can_translate( $user_id ) ) return false;

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread_id ) ) return false;

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if ( ! isset( $recipients[ $user_id ] ) ) return false;

            if ( count( $recipients ) === 2 ) {
                foreach ( $recipients as $recipient ) {
                    if ( Better_Messages()->functions->is_ai_bot_user( (int) $recipient->user_id ) ) return false;
                }
            }

            return $this->thread_translation_allowed( $thread_id );
        }

        public function thread_is_translated( $is_translated, $flag, $user_id, $thread_id ) {
            return $this->translation_flag_on( $flag ) && $this->can_translate_thread( false, $user_id, $thread_id );
        }

        public function filter_translation_language( $language, $user_id ) {
            return $this->user_can_translate( $user_id ) ? $language : '';
        }

        public function translation_script_vars( $vars ) {
            $vars['translation'] = array(
                'bots'      => Better_Messages()->settings['aiTranslationBots'] === '1',
                'defaultOn' => $this->translation_default_on(),
            );

            return $vars;
        }

        private $user_translates_memo = array();

        public function user_translates_thread( $user_id, $thread_id ) {
            $user_id   = (int) $user_id;
            $thread_id = (int) $thread_id;
            if ( $user_id <= 0 ) return false;

            $memo_key = $user_id . ':' . $thread_id;
            if ( array_key_exists( $memo_key, $this->user_translates_memo ) ) {
                return $this->user_translates_memo[ $memo_key ];
            }

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            $result = isset( $recipients[ $user_id ] )
                && $this->translation_flag_on( $recipients[ $user_id ]->is_translated )
                && $this->can_translate_thread( false, $user_id, $thread_id );

            $this->user_translates_memo[ $memo_key ] = $result;

            return $result;
        }

        private function is_location_message( $message_id ) {
            $location = Better_Messages()->functions->get_message_meta( (int) $message_id, 'location', true );

            return ! empty( $location );
        }

        public function get_location_context( $message_id ) {
            $message_id = (int) $message_id;
            $location   = Better_Messages()->functions->get_message_meta( $message_id, 'location', true );

            if ( empty( $location ) || ! is_array( $location ) ) {
                return '';
            }

            if ( ! isset( $location['lat'] ) || ! isset( $location['lng'] ) ) {
                return '';
            }

            if ( ! is_numeric( $location['lat'] ) || ! is_numeric( $location['lng'] ) ) {
                return '';
            }

            $name    = isset( $location['name'] ) ? trim( (string) $location['name'] ) : '';
            $address = isset( $location['address'] ) ? trim( (string) $location['address'] ) : '';

            $parts = array();

            if ( $address === '' ) {
                if ( $name !== '' ) {
                    $parts[] = $name;
                }
            } elseif ( $name === '' || stripos( $address, $name ) === 0 ) {
                $parts[] = $address;
            } else {
                $parts[] = $name;
                $parts[] = $address;
            }

            $parts[] = 'lat ' . $this->format_location_coordinate( $location['lat'] );
            $parts[] = 'lng ' . $this->format_location_coordinate( $location['lng'] );

            $context = implode( ', ', $parts );

            return (string) apply_filters( 'better_messages_ai_location_context', $context, $message_id, $location );
        }

        private function format_location_coordinate( $value ) {
            return rtrim( rtrim( sprintf( '%.6F', (float) $value ), '0' ), '.' );
        }

        public function set_thread_translation( WP_REST_Request $request ) {
            global $wpdb;

            $thread_id = intval( $request->get_param( 'id' ) );
            $user_id   = Better_Messages()->functions->get_current_user_id();
            $enabled   = filter_var( $request->get_param( 'enabled' ), FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;

            if ( $enabled && ! apply_filters( 'better_messages_can_translate_thread', false, $user_id, $thread_id, Better_Messages()->functions->get_thread_type( $thread_id ) ) ) {
                return new WP_Error( 'translation_unavailable', _x( 'Translation is not available in this conversation', 'Message translation', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            $current = $wpdb->get_var( $wpdb->prepare(
                "SELECT `is_translated` FROM " . bm_get_table( 'recipients' ) . " WHERE `user_id` = %d AND `thread_id` = %d",
                $user_id, $thread_id
            ) );

            if ( is_null( $current ) ) {
                return new WP_Error( 'rest_thread_forbidden', _x( 'Sorry, you are not allowed to access this conversation', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 403 ) );
            }

            if ( $this->translation_flag_on( $current ) !== (bool) $enabled ) {
                $wpdb->query( $wpdb->prepare(
                    "UPDATE " . bm_get_table( 'recipients' ) . " SET `is_translated` = %d, `last_update` = %d WHERE `user_id` = %d AND `thread_id` = %d",
                    $enabled ? 1 : 2, Better_Messages()->functions->get_microtime(), $user_id, $thread_id
                ) );

                Better_Messages()->hooks->clean_thread_cache( $thread_id );
                $this->user_translates_memo = array();

                do_action( 'better_messages_thread_self_update', $thread_id, $user_id );
            }

            return new WP_REST_Response( array( 'isTranslated' => (bool) $enabled ), 200 );
        }

        private function get_translation_languages( $message ) {
            global $wpdb;

            $sender_id = (int) $message->sender_id;
            $thread_id = (int) $message->thread_id;
            if ( $sender_id === 0 ) return array();
            if ( ! $this->is_translatable_content( $message->message ) ) return array();
            if ( $this->is_location_message( (int) $message->id ) ) return array();
            if ( ! $this->thread_translation_allowed( $thread_id ) ) return array();

            $plain = wp_strip_all_tags( $message->message );
            if ( ! preg_match( '/\pL/u', $plain ) ) return array();

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `recipients`.`user_id`, `usermeta`.`meta_value` AS `lang`
                 FROM " . bm_get_table( 'recipients' ) . " `recipients`
                 INNER JOIN `{$wpdb->usermeta}` `usermeta`
                     ON `usermeta`.`user_id` = `recipients`.`user_id`
                     AND `usermeta`.`meta_key` = 'bpbm_translation_language'
                 WHERE `recipients`.`thread_id` = %d
                 AND `recipients`.`user_id` > 0
                 AND `recipients`.`user_id` != %d
                 AND `usermeta`.`meta_value` != ''
                 AND ( `recipients`.`is_translated` = 1 OR ( `recipients`.`is_translated` = 0 AND %d = 1 ) )",
                $thread_id, $sender_id, $this->translation_default_on() ? 1 : 0
            ) );

            $languages = array();
            foreach ( (array) $rows as $row ) {
                if ( ! $this->user_can_translate( (int) $row->user_id ) ) continue;
                $languages[ $row->lang ] = $row->lang;
            }

            return array_values( $languages );
        }

        public function translate_on_send_mark( $message ) {
            $languages = $this->get_translation_languages( $message );
            if ( empty( $languages ) ) return;

            $msg_id  = (int) $message->id;
            $pending = $this->get_translations_pending( $msg_id );
            foreach ( $languages as $target_lang ) {
                $pending[ $target_lang ] = time();
            }
            $this->save_translations_pending( $msg_id, $pending );
        }

        public function translate_on_send_dispatch( $message ) {
            $languages = $this->get_translation_languages( $message );
            if ( empty( $languages ) ) return;

            $msg_id    = (int) $message->id;
            $thread_id = (int) $message->thread_id;
            $text      = $this->prepare_translation_text( $message->message );

            foreach ( $languages as $target_lang ) {
                $all = $this->get_translations( $msg_id );
                if ( array_key_exists( $target_lang, $all ) ) continue;

                $texts = array( array( 'key' => (string) $msg_id, 'text' => $text ) );
                $result = Better_Messages_Cloud_AI::instance()->translate( $texts, $target_lang, false, false );

                if ( isset( $result['request_id'] ) ) {
                    set_transient( 'bm_translate_req_' . $result['request_id'], array(
                        'target_lang' => $target_lang,
                        'thread_id'   => $thread_id,
                    ), 30 * MINUTE_IN_SECONDS );
                }
            }
        }

        public function handle_translate_callback( $translate_data, $request_id ) {
            $req_info = get_transient( 'bm_translate_req_' . $request_id );
            if ( ! $req_info ) return;

            delete_transient( 'bm_translate_req_' . $request_id );

            $target_lang  = $req_info['target_lang'];
            $thread_id    = $req_info['thread_id'];
            $translations = isset( $translate_data['translations'] ) ? $translate_data['translations'] : array();

            if ( isset( $translate_data['tokens'] ) ) {
                $this->track_translation_cost( 'bm', $translate_data['tokens'], '' );
            }

            $this->store_translations( $translations, $target_lang, $thread_id );
        }

        private function get_translations( $message_id ) {
            $raw = Better_Messages()->functions->get_message_meta( $message_id, 'bm_translations', true );
            return ( is_array( $raw ) ) ? $raw : ( ! empty( $raw ) ? json_decode( $raw, true ) : array() );
        }

        private function save_translations( $message_id, $data ) {
            Better_Messages()->functions->update_message_meta( $message_id, 'bm_translations', wp_slash( wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) ) );
        }

        private function get_translations_pending( $message_id ) {
            $raw = Better_Messages()->functions->get_message_meta( $message_id, 'bm_translations_pending', true );
            return ( is_array( $raw ) ) ? $raw : ( ! empty( $raw ) ? json_decode( $raw, true ) : array() );
        }

        private function save_translations_pending( $message_id, $data ) {
            if ( empty( $data ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'bm_translations_pending' );
            } else {
                Better_Messages()->functions->update_message_meta( $message_id, 'bm_translations_pending', wp_json_encode( $data ) );
            }
        }

        private function clear_pending_for_texts( $texts, $target_lang ) {
            foreach ( $texts as $t ) {
                $msg_id = (int) $t['key'];
                $pending = $this->get_translations_pending( $msg_id );
                unset( $pending[ $target_lang ] );
                $this->save_translations_pending( $msg_id, $pending );
            }
        }

        private function store_translations( $translations, $target_lang, $thread_id ) {
            foreach ( $translations as $item ) {
                $message_id = (int) $item['key'];
                $translated = isset( $item['translated'] ) ? $item['translated'] : '';

                if ( $message_id <= 0 ) continue;

                if ( ! empty( $translated ) ) {
                    $translated = wp_kses( $translated, array(
                        'b' => array(), 'i' => array(), 'u' => array(), 's' => array(),
                        'strong' => array(), 'em' => array(), 'br' => array(),
                    ) );

                    $translated = Better_Messages()->functions->format_message( $translated, $message_id, 'stack' );

                    $message  = Better_Messages()->functions->get_message( $message_id );
                    $original = $message ? wp_strip_all_tags( $message->message ) : '';
                    if ( mb_strtolower( trim( wp_strip_all_tags( $translated ) ) ) === mb_strtolower( trim( $original ) ) ) {
                        $translated = '';
                    }
                }

                $all = $this->get_translations( $message_id );
                $all[ $target_lang ] = $translated;
                $this->save_translations( $message_id, $all );

                $pending = $this->get_translations_pending( $message_id );
                unset( $pending[ $target_lang ] );
                $this->save_translations_pending( $message_id, $pending );

                Better_Messages()->functions->update_message_update_time( $message_id );
                do_action( 'better_messages_message_meta_updated', $thread_id, $message_id, 'bm_translations', '' );
            }
        }

        public function translation_message_meta( $meta, $message_id, $thread_id, $content ) {
            if ( ! $this->is_translatable_content( $content ) ) return $meta;

            $all           = $this->get_translations( $message_id );
            $pending_langs = $this->get_translations_pending( $message_id );

            $translations = array();
            $skipped      = array();

            foreach ( $all as $lang => $value ) {
                if ( ! empty( $value ) ) {
                    $translations[ $lang ] = $value;
                } else {
                    $skipped[] = $lang;
                }
            }

            $meta['translations']        = ! empty( $translations ) ? $translations : (object) [];
            $meta['translationsSkipped'] = $skipped;
            $meta['translationsPending'] = ! empty( $pending_langs ) ? $pending_langs : (object) [];
            $meta['translationPending']  = false;

            $user_id = Better_Messages()->functions->get_current_user_id();
            if ( $user_id <= 0 ) return $meta;

            $target_lang = Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_translation_language', true );
            if ( empty( $target_lang ) ) return $meta;
            if ( ! $this->user_translates_thread( $user_id, $thread_id ) ) return $meta;

            if ( isset( $translations[ $target_lang ] ) ) {
                $meta['translation'] = $translations[ $target_lang ];
            } elseif ( in_array( $target_lang, $skipped, true ) ) {
                $meta['translationSkipped'] = true;
            } elseif ( isset( $pending_langs[ $target_lang ] ) ) {
                $meta['translationPending'] = (int) $pending_langs[ $target_lang ];
            }

            return $meta;
        }

        private function track_translation_cost( $provider_id, $usage, $model ) {
            $parsed = $this->parse_usage_tokens( $usage, $provider_id );

            $stats = get_option( 'bm_translation_usage', array() );
            if ( ! is_array( $stats ) ) {
                $stats = array();
            }

            $stats['total_input_tokens']  = ( $stats['total_input_tokens'] ?? 0 ) + $parsed['inputTokens'];
            $stats['total_output_tokens'] = ( $stats['total_output_tokens'] ?? 0 ) + $parsed['outputTokens'];
            $stats['total_requests']      = ( $stats['total_requests'] ?? 0 ) + 1;

            update_option( 'bm_translation_usage', $stats, false );
        }

        public function retranslate_on_edit( $message_id, $thread_id ) {
            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_translations' );
            Better_Messages()->functions->delete_message_meta( $message_id, 'bm_translations_pending' );

            $message = Better_Messages()->functions->get_message( $message_id );
            if ( ! $message ) return;

            $this->translate_on_send_mark( $message );
            $this->translate_on_send_dispatch( $message );
        }

        public function translation_user_config( $settings, $user_id ) {
            if ( ! $this->user_can_translate( $user_id ) ) return $settings;

            $translation_lang = Better_Messages()->functions->get_user_meta( $user_id, 'bpbm_translation_language', true );
            $all_languages = $this->get_all_translation_languages();
            $allowed = (array) ( Better_Messages()->settings['aiTranslationLanguages'] ?? [] );

            if ( ! empty( $allowed ) ) {
                $lang_options = array_values( array_filter( $all_languages, function( $lang ) use ( $allowed ) {
                    return in_array( $lang['id'], $allowed, true );
                } ) );
            } else {
                $lang_options = $all_languages;
            }

            $settings[] = [
                'id'      => 'translation',
                'title'   => _x( 'Message Translation', 'User settings', 'bp-better-messages' ),
                'type'    => 'settings_group',
                'options' => [
                    [
                        'id'      => 'translation_language',
                        'type'    => 'select',
                        'label'   => _x( 'Translate messages to', 'User settings', 'bp-better-messages' ),
                        'value'   => $translation_lang ?: '',
                        'options' => $lang_options,
                        'desc'    => _x( 'Turn translation on in a conversation to see its incoming messages in this language', 'User settings', 'bp-better-messages' ),
                    ],
                ],
            ];

            return $settings;
        }

        public function translation_user_setting_saved( $option, $value, $user_id ) {
            if ( $option !== 'translation_language' ) return;

            $lang = strtolower( trim( $value ) );
            if ( empty( $lang ) || preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
                Better_Messages()->functions->update_user_meta( $user_id, 'bpbm_translation_language', $lang );
            }
        }

        public function retry_pending_translations() {
            global $wpdb;

            $meta_table = bm_get_table( 'meta' );
            $cutoff     = time() - 120;
            $max_age    = time() - 1800;

            $rows = $wpdb->get_results(
                "SELECT bm_message_id, meta_value FROM {$meta_table}
                 WHERE meta_key = 'bm_translations_pending'
                 LIMIT 100"
            );

            if ( empty( $rows ) ) return;

            foreach ( $rows as $row ) {
                $message_id = (int) $row->bm_message_id;
                $pending = json_decode( $row->meta_value, true );
                if ( ! is_array( $pending ) || empty( $pending ) ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_translations_pending' );
                    continue;
                }

                $message = Better_Messages()->functions->get_message( $message_id );
                if ( ! $message ) {
                    Better_Messages()->functions->delete_message_meta( $message_id, 'bm_translations_pending' );
                    continue;
                }

                $all   = $this->get_translations( $message_id );
                $text  = $this->prepare_translation_text( $message->message );
                $plain = wp_strip_all_tags( $message->message );
                $too_short = ! preg_match( '/\pL/u', $plain );

                foreach ( $pending as $target_lang => $timestamp ) {
                    $ts = (int) $timestamp;
                    if ( $ts > $cutoff ) continue;

                    if ( $ts < $max_age || array_key_exists( $target_lang, $all ) || $too_short ) {
                        unset( $pending[ $target_lang ] );
                        continue;
                    }

                    $texts = array( array( 'key' => (string) $message_id, 'text' => $text ) );
                    $result = Better_Messages_Cloud_AI::instance()->translate( $texts, $target_lang, true );

                    if ( is_wp_error( $result ) ) {
                        if ( $result->get_error_code() === 'cloud_ai_auth_error' ) {
                            unset( $pending[ $target_lang ] );
                        }
                        continue;
                    }

                    if ( ! empty( $result['success'] ) && ! empty( $result['translate']['translations'] ) ) {
                        $this->store_translations( $result['translate']['translations'], $target_lang, (int) $message->thread_id );

                        if ( isset( $result['tokens'] ) ) {
                            $this->track_translation_cost( 'bm', $result['tokens'], '' );
                        }

                        unset( $pending[ $target_lang ] );
                    }
                }

                $this->save_translations_pending( $message_id, $pending );
            }
        }

        public function site_failure( $area, $error, $provider = '', $model = '', $message_id = 0 )
        {
            if ( ! $this->failures ) {
                return 0;
            }

            if ( is_wp_error( $error ) && in_array( $error->get_error_code(), array( 'not_supported', 'already_processing', 'cloud_ai_timeout', 'cloud_ai_unavailable' ), true ) ) {
                return 0;
            }

            return $this->failures->record( array(
                'area'       => $area,
                'error'      => $error,
                'provider'   => $provider,
                'model'      => $model,
                'message_id' => (int) $message_id,
            ) );
        }

        public function user_is_admin(){
            return current_user_can('manage_options');
        }

        public function get_ai_request_secret(){
            $data = $this->load_ai_request_secret_data();
            $now  = time();

            if ( ( $now - $data['issued_at'] ) < 1800 ) {
                return $data['current'];
            }

            $next = array(
                'current'   => wp_generate_password( 32, false ),
                'issued_at' => $now,
                'prev'      => $data['current'],
                'prev_at'   => $data['issued_at'],
            );
            update_option( 'better_messages_ai_request_secret', $next, false );
            return $next['current'];
        }

        public function verify_ai_request_secret( $provided ) {
            if ( empty( $provided ) || ! is_string( $provided ) ) {
                return false;
            }

            $data = $this->load_ai_request_secret_data();

            if ( hash_equals( $data['current'], $provided ) ) {
                return true;
            }

            if ( $data['prev'] !== '' && ( time() - $data['prev_at'] ) < 3600 ) {
                return hash_equals( $data['prev'], $provided );
            }

            return false;
        }

        private function load_ai_request_secret_data() {
            $data = get_option( 'better_messages_ai_request_secret', null );
            if ( is_array( $data ) && ! empty( $data['current'] ) && is_string( $data['current'] ) ) {
                return array(
                    'current'   => $data['current'],
                    'issued_at' => isset( $data['issued_at'] ) ? intval( $data['issued_at'] ) : 0,
                    'prev'      => ( ! empty( $data['prev'] ) && is_string( $data['prev'] ) ) ? $data['prev'] : '',
                    'prev_at'   => isset( $data['prev_at'] ) ? intval( $data['prev_at'] ) : 0,
                );
            }

            $now            = time();
            $legacy_current = get_transient( 'better_messages_ai_request_secret' );
            $legacy_prev    = get_transient( 'better_messages_ai_request_secret_prev' );
            $has_legacy_prev = ! empty( $legacy_prev ) && is_string( $legacy_prev );

            $fresh = array(
                'current'   => ( ! empty( $legacy_current ) && is_string( $legacy_current ) ) ? $legacy_current : wp_generate_password( 32, false ),
                'issued_at' => $now,
                'prev'      => $has_legacy_prev ? $legacy_prev : '',
                'prev_at'   => $has_legacy_prev ? $now : 0,
            );

            update_option( 'better_messages_ai_request_secret', $fresh, false );
            delete_transient( 'better_messages_ai_request_secret' );
            delete_transient( 'better_messages_ai_request_secret_prev' );
            return $fresh;
        }

        public function register_post_type(){
            $args = array(
                'public'               => false,
                'labels'               => [
                    'name'          => _x( 'AI Chat Bots', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'singular_name' => _x( 'AI Chat Bot', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'add_new'       => _x( 'Create new AI Chat Bot', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'add_new_item'  => _x( 'Create new AI Chat Bot', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'edit_item'     => _x( 'Edit AI Chat Bot', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'new_item'      => _x( 'New AI Chat Bot', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'featured_image'        => _x( 'AI Chat Bot Avatar', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'set_featured_image'    => _x( 'Set AI Chat Bot avatar', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'remove_featured_image' => _x( 'Remove AI Chat Bot avatar', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    'use_featured_image'    => _x( 'Use as AI Chat Bot avatar', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                ],
                'publicly_queryable'   => false,
                'show_ui'              => true,
                'show_in_menu'         => false,
                'menu_position'        => 1,
                'query_var'            => false,
                'capability_type'      => 'page',
                'has_archive'          => false,
                'hierarchical'         => false,
                'show_in_admin_bar'    => false,
                'show_in_nav_menus'    => false,
                'supports'             => array( 'title', 'thumbnail' ),
                'register_meta_box_cb' => array( $this, 'register_meta_box' )

            );

            register_post_type( 'bm-ai-chat-bot', $args );
        }

        public function register_meta_box()
        {
            add_meta_box(
                'bm-ai-chat-bot-settings',
                _x( 'Settings', 'Chat rooms settings page', 'bp-better-messages' ),
                array( $this, 'bot_settings' ),
                null,
                'advanced'
            );
        }

        public function bot_settings( $post )
        {
            $roles = get_editable_roles();
            if(isset($roles['administrator'])) unset( $roles['administrator'] );

            $roles['bm-guest'] = [
                'name' => _x('Guests', 'Settings page', 'bp-better-messages' )
            ];

            $settings = $this->get_bot_settings( $post->ID );

            wp_nonce_field( 'bm-save-ai-chat-bot-settings-' . $post->ID, 'bm_save_ai_chat_bot_nonce' );

            $bot = $this->get_bot_user( $post->ID );
            $voices = $this->get_voices();
            $bot_user_id = $bot ? absint($bot->id) * -1 : 0;

            $available = self::available();
            $status    = self::status();

            $any_key_exists = false;

            if ( $available ) {
                foreach ( Better_Messages_AI_Provider_Factory::PROVIDERS as $provider_id ) {
                    $any_key_exists = $any_key_exists || Better_Messages_AI_Provider_Factory::has_key( $provider_id );
                }
            }

            $settings['apiKey'] = '';

            $providers = $available ? Better_Messages_AI_Provider_Factory::get_providers_info() : [];

            $voice_messages_banner = '';
            if( ! class_exists('BP_Better_Messages_Voice_Messages') ){
                $voice_messages_banner = '<div class="bp-better-messages-banner bm-error">';
                $voice_messages_banner .= sprintf(_x('<a href="%s" target="_blank">Voice and Video Messages</a> add-on is required to use audio models.', 'Settings page', 'bp-better-messages'), esc_url( class_exists( 'Better_Messages_License_Admin' ) ? Better_Messages_License_Admin::instance()->voice_addon_url() : 'https://www.better-messages.com/docs/addons/voice-messages/' ) );
                $voice_messages_banner .= '</div>';
            }

            if ( ! $available ) { ?>
            <div class="bm-admin-error" style="font-size: 150%;margin: 10px 0">
                <?php echo esc_html( $status['message'] ); ?>
            </div>
            <?php } else if ( ! $any_key_exists ){ ?>
                <div class="bm-admin-error" style="font-size: 150%;margin: 10px 0">
                    <?php echo sprintf(_x('Website must have at least one valid API Key configured. Setup keys at <a href="%s">settings page</a>.', 'Settings page', 'bp-better-messages'), add_query_arg( 'page', 'better-messages', admin_url('admin.php') ) . '#integrations_openai' ); ?>
                </div>
            <?php } else  { ?>
            <div class="bm-ai-chat-bot-settings"
                 data-bot-id="<?php echo esc_attr($post->ID); ?>"
                 data-bot-user-id="<?php echo $bot_user_id; ?>"
                 data-settings="<?php echo Better_Messages()->functions->json_attribute( $settings, true ); ?>"
                 data-roles="<?php echo Better_Messages()->functions->json_attribute( $roles, true ); ?>"
                 data-voices="<?php echo Better_Messages()->functions->json_attribute( $voices, true ); ?>"
                 data-providers="<?php echo Better_Messages()->functions->json_attribute( $providers, true ); ?>"
                 data-voice-messages-banner="<?php echo esc_attr($voice_messages_banner); ?>">
                <p style="text-align: center"><?php _ex( 'Loading',  'WP Admin', 'bp-better-messages' ); ?></p>
            </div>
            <?php
            }
        }

        public function get_default_settings()
        {
            $voices = $this->get_voices();

            $defaults = array(
                "enabled" => "0",
                "provider" => "openai",
                "apiKey" => "",
                "images"  => "0",
                "imagesGeneration" => "0",
                "imagesGenerationModel" => "gpt-image-1-mini",
                "imagesGenerationQuality" => "auto",
                "imagesGenerationSize" => "auto",
                "maxImagesPerResponse" => "",
                "maxWebSearchCalls" => "",
                "maxFileSearchCalls" => "",
                "files" => "0",
                "voiceInput" => "1",
                "webSearch" => "0",
                "webSearchContextSize" => "medium",
                "fileSearch" => "0",
                "fileSearchVectorIds" => [],
                "tools" => [],
                "knowledgeTypes" => [],
                "knowledgeSources" => [],
                "monthlyCap" => "",
                "account" => "",
                "serviceTier" => "auto",
                "temperature" => "",
                "maxOutputTokens" => "",
                "contextMessages" => "",
                "respondToMentions" => "0",
                "groupContextMessages" => "",
                "reasoningEffort" => "",
                "extendedThinking" => "0",
                "thinkingBudget" => "",
                "model"   => "",
                "instruction" => _x( 'You are a helpful assistant', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                "welcomeMessage" => "",
                "welcomeMessageInContext" => "1",
                "voice" => $voices[0],
                "inputTokenPrice" => "",
                "outputTokenPrice" => "",
                "cacheReadTokenPrice" => "",
                "cacheWriteTokenPrice" => "",
                "summarizationEnabled" => "0",
                "summarizationModel" => "",
                "summarizationPrompt" => "",
                "summarizationStyle" => "narrative",
                "summarizationLength" => "brief",
                "summarizationMaxTokens" => "",
                "summarizationLanguage" => "",
                "useSummaryContext" => "0",
                "digestEnabled" => "0",
                "digestModel" => "",
                "digestPrompt" => "",
                "digestMaxTokens" => "",
                "digestLanguage" => "",
                "digestContextDigests" => "1",
                "userPricingMode" => "disabled",
                "userPricingFixedAmount" => "",
                "userPricingCostRate" => "",
                "userPricingMinimumBalance" => "",
                "userPricingInsufficientMessage" => "",
                "userPricingExemptRoles" => array( "administrator" ),
                "userPricingExemptRolesMode" => "allow",
                "userPricingChargeGroupMentions" => "0",
                "userPricingLogEntry" => "Better Messages for AI bot response #{id}",
                "userPricingUnknownAmount" => "",
                "userPricingFreeReplies" => "",
                "userPricingFreePer" => "day",
                "userPricingAgreedAmount" => "",
                "userPricingAgreedRate" => "",
                "userPricingAgreedLimit" => "",
            );

            return $defaults;
        }

        public function get_voices()
        {
            return [
                'alloy',
                'ash',
                'ballad',
                'coral',
                'echo',
                'sage',
                'shimmer',
                'verse'
            ];
        }

        public function get_bot_settings( $bot_id )
        {
            $defaults = $this->get_default_settings();

            $args = get_post_meta( $bot_id, 'bm-ai-chat-bot-settings', true );

            if( empty( $args ) || ! is_array( $args ) ){
                $args = array();
            }

            if ( ! empty( $args['apiKey'] ) && self::seal_bot_key( (int) $bot_id ) ) {
                $args['apiKey'] = '';
            }

            if( ! isset( $args['images'] ) && ! empty($args['model'] )  ){
                $args['images'] = str_contains($args['model'], 'gpt-4-turbo') || str_contains($args['model'], 'gpt-4o') ? '1' : '0';
            }

            if( isset( $args['voice'] ) ){
                $voices = $this->get_voices();

                if( ! in_array( $args['voice'], $voices ) ){
                    $args['voice'] = $defaults['voice'];
                }
            }

            $result = wp_parse_args( $args, $defaults );

            if ( $result['provider'] === 'openai' && self::audio_model_stops( $result['model'] ) ) {
                $result['model'] = self::AUDIO_MODEL;
            }

            return $result;
        }

        public static function audio_model_stops( $model )
        {
            return is_string( $model ) && preg_match( self::STOPPING_AUDIO_MODELS, $model ) === 1;
        }

        public function save_post( $post_id, $post ){
            if( ! isset($_POST['bm_save_ai_chat_bot_nonce']) ){
                return $post->ID;
            }

            if ( ! wp_verify_nonce($_POST['bm_save_ai_chat_bot_nonce'], 'bm-save-ai-chat-bot-settings-' . $post->ID ) ) {
                return $post->ID;
            }

            if ( ! current_user_can( 'manage_options' ) ) {
                return $post->ID;
            }

            if( isset( $_POST['bm'] ) && is_array($_POST['bm']) ){
                $old_settings = $this->get_bot_settings( $post->ID );

                $settings = (array) $_POST['bm'];

                foreach( $settings as $key => $value ){
                    if( is_string($value) ){
                        if( $key === 'instruction' || $key === 'summarizationPrompt' || $key === 'welcomeMessage' ){
                            $settings[$key] = sanitize_textarea_field( $value );
                        } else {
                            $settings[$key] = sanitize_text_field( $value );
                        }
                    }
                }

                if( ! $settings['model'] ){
                    $settings['model'] = $old_settings['model'];
                }

                if( ! empty( $settings['fileSearchVectorIds'] ) ){
                    $lines = explode( "\n", $settings['fileSearchVectorIds']);

                    $vector_ids = [];

                    $added_lines = 0;
                    foreach( $lines as $line ){
                        $line = trim( $line );
                        if( ! empty( $line ) ){
                            $vector_ids[] = $line;
                            $added_lines++;
                        }

                        if( $added_lines == 2 ){
                            break;
                        }
                    }

                    $settings['fileSearchVectorIds'] = array_unique( $vector_ids );
                } else {
                    $settings['fileSearchVectorIds'] = [];
                }

                $defaults = $this->get_default_settings();

                $settings = wp_parse_args( $settings, $defaults );

                $settings = $this->seal_typed_bot_key( $post->ID, $settings );

                update_post_meta( $post->ID, 'bm-ai-chat-bot-settings', $settings );

                $this->create_or_update_bot_user( $post->ID, $post->post_title );

                $bot_user = $this->get_bot_user( $post->ID );

                if ( $bot_user ) {
                    $this->bot_user_changed( -1 * absint( $bot_user->id ) );
                }
            }
        }

        public function get_bot_user( $bot_id )
        {
            $bot_user = wp_cache_get( 'bot_user_' . $bot_id, 'bm_messages' );

            if( $bot_user ){
                return $bot_user;
            }

            global $wpdb;

            $query = $wpdb->prepare( "SELECT * FROM `" . bm_get_table('guests') . "` WHERE `bot_id` = %d AND `deleted_at` IS NULL ORDER BY `id` ASC LIMIT 1", (int) $bot_id );

            $guest_user = $wpdb->get_row( $query );

            if( $guest_user ){
                wp_cache_set( 'bot_user_' . $bot_id, $guest_user, 'bm_messages' );

                return $guest_user;
            } else {
                return false;
            }
        }

        public function create_or_update_bot_user( $bot_id, $name )
        {
            $this->forget_bot_user_cache( $bot_id );

            $bot = $this->get_bot_user( $bot_id );

            if( $bot ){
                if( $bot->name != $name ){
                    global $wpdb;

                    $wpdb->update( bm_get_table('guests'), ['name' => $name], ['id' => $bot->id] );
                    $this->forget_bot_user_cache( $bot_id, $bot->id );
                    Better_Messages()->users->update_last_changed( absint($bot->id) * -1 );
                    do_action( 'better_messages_guest_updated', absint($bot->id) * -1 );
                    do_action( 'better_messages_user_updated', absint($bot->id) * -1 );
                }
            } else {
                global $wpdb;

                $row = [
                    'ip'     => "ai-chat-bot-" . $bot_id,
                    'bot_id' => (int) $bot_id,
                    'name'   => $name,
                    'secret' => ''
                ];

                if( Better_Messages()->guests->takes_registry_ids() ) {
                    $row['id'] = Better_Messages()->guests->registry_bot_id();

                    if( ! $row['id'] ) {
                        return;
                    }
                }

                $result = $wpdb->insert( bm_get_table('guests'), $row );

                if( $result ) {
                    $bot_id = isset( $row['id'] ) ? (int) $row['id'] : $wpdb->insert_id;
                    do_action('better_messages_guest_updated', absint($bot_id) * -1);
                    do_action('better_messages_user_updated', absint($bot_id) * -1);
                }
            }
        }

        public function rest_thread_item( $thread_item, $thread_id, $thread_type, $include_personal, $current_user_id ){
            if( $thread_type === 'chat-room' ){
                if( isset( $thread_item['chatRoom'] ) && is_array( $thread_item['chatRoom'] ) ){
                    $bots = array();

                    if( ! empty( $thread_item['participants'] ) && is_array( $thread_item['participants'] ) ){
                        foreach( array_keys( $this->bot_users() ) as $bot_user_id ){
                            if( in_array( (int) $bot_user_id, $thread_item['participants'], true ) ){
                                $bots[] = (int) $bot_user_id;
                            }
                        }
                    }

                    $thread_item['chatRoom']['bots'] = $bots;
                }

                return $thread_item;
            }

            if( $thread_type !== 'thread'){
                return $thread_item;
            }

            $recipients = $thread_item['participants'];
            if( count( $recipients ) === 2 ){
                foreach( $recipients as $recipient_id ){
                    if( $recipient_id < 0 ) {
                        $bot_id = Better_Messages()->guests->get_bot_id( $recipient_id );

                        if ( $bot_id > 0 ) {
                            if ( $this->is_bot_conversation($bot_id, $thread_id) ) {
                                $settings = $this->get_bot_settings($bot_id);

                                $thread_item['botId'] = (int) $bot_id;
                                $thread_item['permissions']['canAudioCall'] = false;
                                $thread_item['permissions']['canVideoCall'] = false;
                                $thread_item['permissions']['canEditOwnMessages'] = false;
                                $thread_item['permissions']['canDeleteOwnMessages'] = false;
                                $thread_item['permissions']['canDeleteAllMessages'] = false;
                                $thread_item['permissions']['canInvite'] = false;
                                $thread_item['permissions']['preventReplies'] = true;

                                $accepts_voice = str_contains($settings['model'], '-audio-') || $this->bot_accepts_voice_input( $settings );
                                $voice_restricted = ! empty( $thread_item['permissions']['preventVoiceMessages'] );

                                $thread_item['permissions']['preventVoiceMessages'] = ( $voice_restricted || ! $accepts_voice || ! class_exists('BP_Better_Messages_Voice_Messages') );
                                $thread_item['permissions']['preventVideoMessages'] = true;

                                if (isset($thread_item['permissions']['canUpload'])) {
                                    $support_images = $settings['images'];
                                    $support_files = true;

                                    $thread_item['permissions']['canUpload'] = (bool) $support_images;

                                    $formats = [];

                                    if ( $support_images ) {
                                        $formats[] = '.png';
                                        $formats[] = '.jpg';
                                        $formats[] = '.jpeg';
                                        $formats[] = '.gif';
                                        $formats[] = '.webp';
                                    }

                                    if( $support_files ) {
                                        $formats[] = '.pdf';
                                    }

                                    if( count($formats) > 0 ){
                                        $thread_item['permissions']['canUploadExtensions'] = $formats;
                                        $thread_item['permissions']['canUploadMaxSize'] = 20;
                                        $thread_item['permissions']['totalMaxUploadSize'] = 50;
                                    }
                                }

                                if ( $include_personal && class_exists( 'Better_Messages_Points_Agreements', false ) && Better_Messages_Points_Agreements::active() ) {
                                    $thread_item['messageCharge'] = 0;
                                } else if ( $include_personal ) {
                                    $pricing_mode = $settings['userPricingMode'] ?? 'disabled';
                                    $is_exempt = $this->is_user_exempt_from_pricing( $current_user_id, $settings );

                                    if ( $pricing_mode !== 'disabled' && ! $is_exempt && class_exists( 'Better_Messages_Points' ) && Better_Messages_Points()->get_provider() ) {
                                        if ( $pricing_mode === 'fixed' ) {
                                            $charge = intval( $settings['userPricingFixedAmount'] ?? 0 );
                                            if ( $charge > 0 ) {
                                                $thread_item['messageCharge'] = $charge;
                                            }
                                        } else if ( $pricing_mode === 'cost_based' ) {
                                            $thread_item['messageCharge'] = -1;
                                        }
                                    } else {
                                        $thread_item['messageCharge'] = 0;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            return $thread_item;
        }

        public function before_delete_message( $message_id, $thread_id, $deleteMethod )
        {
            try {
                $message = Better_Messages()->functions->get_message($message_id);

                if ( $message ) {
                    if (str_starts_with($message->message, '<!-- BM-AI -->')) {
                        $provider_id = Better_Messages()->functions->get_message_meta( $message_id, 'ai_provider' );

                        if ( empty( $provider_id ) ) {
                            $provider_id = 'openai';
                        }

                        $provider = $this->get_bot_provider_by_message( $message_id, $provider_id );
                        $provider->on_message_deleted( $message_id, $thread_id, $message );
                    }
                }
            } catch (Throwable $e) {
            }
        }

        public function on_message_sent( $message )
        {
            $sender_id = (int) $message->sender_id;

            if ( $sender_id < 0 && $this->get_bot_id_from_user( $sender_id ) ) {
                return;
            }

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( (int) $message->thread_id ) ) {
                return;
            }

            $new_thread = $message->new_thread;
            $recipients = Better_Messages()->functions->get_recipients( (int) $message->thread_id );

            if( count( $recipients ) === 2 ){
                foreach ($recipients as $recipient){
                    $user_id = (int) $recipient->user_id;

                    if( $sender_id !== $user_id && $user_id < 0 ){
                        $bot_id = $this->get_bot_id_from_user( $user_id );

                        if( $bot_id && $this->bot_exists( $bot_id ) && ( $this->is_bot_conversation( $bot_id, $message->thread_id ) || $new_thread ) ){
                            $this->trigger_bot_response( $bot_id, $message, $sender_id );
                        }
                    }
                }
                return;
            }

            $this->check_mention_trigger( $message, $sender_id );
        }

        public function get_bot_id_from_user( $user_id )
        {
            $bot_id = Better_Messages()->guests->get_bot_id( $user_id );

            return $bot_id > 0 ? $bot_id : false;
        }

        private function check_mention_trigger( $message, $sender_id )
        {
            $tokens = Better_Messages()->mentions->parse_tokens( $message->message );

            foreach ( $tokens['ids'] as $mentioned_user_id ) {
                if ( $mentioned_user_id >= 0 ) {
                    continue;
                }

                $bot_id = $this->get_bot_id_from_user( $mentioned_user_id );

                if ( ! $bot_id || ! $this->bot_exists( $bot_id ) ) {
                    continue;
                }

                if ( ! Better_Messages()->functions->is_thread_participant( $mentioned_user_id, (int) $message->thread_id, true ) ) {
                    continue;
                }

                $bot_settings = $this->get_bot_settings( $bot_id );

                if ( $bot_settings['enabled'] !== '1' || $bot_settings['respondToMentions'] !== '1' ) {
                    continue;
                }

                if ( ! $this->check_group_mention_balance( $sender_id, $bot_settings ) ) {
                    continue;
                }

                $this->trigger_bot_response( $bot_id, $message, $sender_id );
            }
        }

        public function on_message_reply( $message, $replied_to_message )
        {
            $sender_id = (int) $message->sender_id;
            $replied_sender_id = (int) $replied_to_message->sender_id;

            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( (int) $message->thread_id ) ) {
                return;
            }

            if ( $replied_sender_id >= 0 ) {
                return;
            }

            if ( $sender_id < 0 && $this->get_bot_id_from_user( $sender_id ) ) {
                return;
            }

            $recipients = Better_Messages()->functions->get_recipients( (int) $message->thread_id );
            if ( count( $recipients ) <= 2 ) {
                return;
            }

            $bot_id = $this->get_bot_id_from_user( $replied_sender_id );

            if ( ! $bot_id || ! $this->bot_exists( $bot_id ) ) {
                return;
            }

            if ( (int) $replied_to_message->thread_id !== (int) $message->thread_id
                || ! Better_Messages()->functions->is_thread_participant( $replied_sender_id, (int) $message->thread_id, true ) ) {
                return;
            }

            $bot_settings = $this->get_bot_settings( $bot_id );

            if ( $bot_settings['enabled'] !== '1' || $bot_settings['respondToMentions'] !== '1' ) {
                return;
            }

            if ( ! $this->check_group_mention_balance( $sender_id, $bot_settings ) ) {
                return;
            }

            $tokens = Better_Messages()->mentions->parse_tokens( $message->message );

            if ( in_array( $replied_sender_id, $tokens['ids'] ) ) {
                return;
            }

            $this->trigger_bot_response( $bot_id, $message, $sender_id );
        }

        private function trigger_bot_response( $bot_id, $message, $sender_id )
        {
            global $wpdb;

            $bot_settings = $this->get_bot_settings( $bot_id );

            if ( ! Better_Messages_Points_AI_Replies::asks( $message->id, $bot_id ) ) {
                return;
            }

            Better_Messages()->functions->update_message_meta( $message->id, 'ai_bot_id', $bot_id );
            Better_Messages()->functions->update_message_meta( $message->id, 'ai_waiting_for_response', time() );
            Better_Messages()->functions->update_thread_meta( $message->thread_id, 'ai_waiting_for_response', time() );

            do_action( 'better_messages_thread_self_update', $message->thread_id, $sender_id );
            do_action( 'better_messages_thread_updated', $message->thread_id, $sender_id );

            $table  = bm_get_table('messages');
            $stored = $wpdb->get_row( $wpdb->prepare( "SELECT `thread_id`, `message` FROM `{$table}` WHERE `id` = %d", $message->id ) );

            if ( $stored && ( Better_Messages()->encryption->on() || Better_Messages_Encryption::is_sealed( $stored->message ) ) ) {
                $opened = Better_Messages()->encryption->open_or_null( $stored->message, $stored->thread_id );

                if ( null !== $opened ) {
                    $wpdb->update( $table, [ 'message' => Better_Messages()->encryption->seal_message( '<!-- BM-AI -->' . $opened, $stored->thread_id ) ], [ 'id' => (int) $message->id ], [ '%s' ], [ '%d' ] );
                }
            } else {
                $wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET `message` = CONCAT(%s, `message`) WHERE `id` = %d;", '<!-- BM-AI -->', $message->id ) );
            }

            $message->message = '<!-- BM-AI -->' . $message->message;

            $provider_id = ! empty( $bot_settings['provider'] ) ? $bot_settings['provider'] : 'openai';
            $has_key = ! empty( $bot_settings['apiKey'] ) || Better_Messages_AI_Provider_Factory::has_key( $provider_id, $bot_id );

            if ( $has_key && ! empty( $bot_settings['model'] ) ) {
                if ( ! wp_get_scheduled_event( 'better_messages_ai_bot_ensure_completion', [ $bot_id, $message->id ] ) ) {
                    wp_schedule_single_event( time() + 15, 'better_messages_ai_bot_ensure_completion', [ $bot_id, $message->id ] );
                }

                $url = add_query_arg([
                    'bot_id'     => $bot_id,
                    'message_id' => $message->id,
                    'secret'     => $this->get_ai_request_secret()
                ], Better_Messages()->functions->get_rest_api_url() . 'ai/createResponse');

                wp_remote_get( $url, [
                    'blocking' => false,
                    'timeout'  => 0
                ] );
            } else {
                Better_Messages_Points_AI_Replies::over( $message->id, $bot_id );
            }
        }

        public function ai_bot_ensure_completion( $bot_id, $message_id )
        {
            $provider = $this->get_bot_provider( $bot_id );
            $provider->process_reply( $bot_id, $message_id );
        }

        private function is_background_moderation()
        {
            return Better_Messages()->settings['aiModerationAction'] === 'flag';
        }

        private function prepare_translation_text( $content ) {
            $content = preg_replace( '/<span class="(?:bm|bpbm)-gif">.*?<\/span>/s', '', $content );
            $content = preg_replace( '/<span class="(?:bm|bpbm)-sticker">.*?<\/span>/s', '', $content );
            $content = preg_replace( '/<span class="(?:bm|bpbm)-replied-message"[^>]*>.*?<\/span>/s', '', $content );
            $content = preg_replace( '/<!--.*?-->/s', '', $content );

            return trim( strip_tags( $content, '<b><i><u><s><strong><em><br>' ) );
        }

        public function is_translatable_content( $content ) {
            if ( strpos( $content, '<!-- BM-AI -->' ) === 0 ) {
                if ( Better_Messages()->settings['aiTranslationBots'] !== '1' ) return false;

                return $this->is_ai_processable_content( substr( $content, strlen( '<!-- BM-AI -->' ) ) );
            }

            return $this->is_ai_processable_content( $content );
        }

        public function is_ai_processable_content( $content ) {
            if ( empty( $content ) ) return false;
            if ( $content === '<!-- BM-DELETED-MESSAGE -->' || $content === '<!-- BM-VOICE-MESSAGE-EXPIRED -->' || $content === '<!-- BM-VIDEO-MESSAGE-EXPIRED -->' ) return false;
            if ( $content === '<!-- BM-PRIVACY-REMOVED -->' ) return false;
            if ( strpos( $content, '<!-- BM-AI -->' ) === 0 ) return false;
            if ( strpos( $content, '<!-- BM-SYSTEM-MESSAGE:' ) === 0 ) return false;
            if ( strpos( $content, '<div class="bpbm-voice-message"' ) === 0 ) return false;
            if ( strpos( $content, '<!-- BPBM-VOICE-MESSAGE -->' ) !== false || strpos( $content, '<!-- BPBM-VIDEO-MESSAGE -->' ) !== false ) return false;
            if ( strpos( $content, '<span class="bm-call ' ) !== false || strpos( $content, '<span class="bpbm-call ' ) !== false ) return false;
            if ( strpos( $content, '<!-- BM-ONLY-FILES -->' ) !== false ) return false;
            if ( strpos( $content, '<span class="bm-sticker">' ) === 0 || strpos( $content, '<span class="bpbm-sticker">' ) === 0 ) return false;
            if ( strpos( $content, '<span class="bm-gif">' ) === 0 || strpos( $content, '<span class="bpbm-gif">' ) === 0 ) return false;
            if ( class_exists( 'Better_Messages_E2E_Encryption' ) && strpos( $content, Better_Messages_E2E_Encryption::E2E_PREFIX ) === 0 ) return false;
            $plain = wp_strip_all_tags( $content );
            $letters = preg_replace( '/[^\pL]/u', '', mb_strtolower( $plain ) );
            if ( $letters !== '' && mb_strlen( $letters ) > 1 && count( array_unique( mb_str_split( $letters ) ) ) === 1 ) return false;
            if ( preg_match( '/^\s*(?:[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE00}-\x{FE0F}\x{200D}\x{20E3}\x{E0020}-\x{E007F}\x{2702}-\x{27B0}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2194}-\x{2199}\x{231A}-\x{231B}\x{23E9}-\x{23F3}\x{23F8}-\x{23FA}\x{25AA}-\x{25AB}\x{25B6}\x{25C0}\x{25FB}-\x{25FE}\x{2614}-\x{2615}\x{2648}-\x{2653}\x{267F}\x{2693}\x{26A1}\x{26AA}-\x{26AB}\x{26BD}-\x{26BE}\x{26C4}-\x{26C5}\x{26CE}\x{26D4}\x{26EA}\x{26F2}-\x{26F3}\x{26F5}\x{26FA}\x{26FD}\x{2702}\x{2705}\x{2708}-\x{270D}\x{270F}]\s*)+$/u', $plain ) ) return false;
            return true;
        }

        private function sender_bypasses_moderation( $sender_id, $thread_id )
        {
            $settings = Better_Messages()->settings;

            if( $sender_id > 0 && user_can( $sender_id, 'bm_can_administrate' ) ) {
                return true;
            }

            $bypass_roles = (array) $settings['aiModerationBypassRoles'];
            if( ! empty( $bypass_roles ) && $sender_id > 0 ) {
                $user_roles = Better_Messages()->functions->get_user_roles( $sender_id );
                if( ! empty( $user_roles ) ) {
                    foreach( $user_roles as $role ) {
                        if( in_array( $role, $bypass_roles ) ) {
                            return true;
                        }
                    }
                }
            }

            if( $sender_id !== 0 && $thread_id > 0 ) {
                if( Better_Messages()->moderation->is_user_whitelisted( $sender_id, $thread_id ) ) {
                    return true;
                }
            } else if( $sender_id !== 0 ) {
                if( Better_Messages()->moderation->is_user_whitelisted( $sender_id ) ) {
                    return true;
                }
            }

            return false;
        }

        private function get_image_data_uris_from_attachments( $attachment_ids )
        {
            $image_data_uris = [];

            if( empty( $attachment_ids ) || ! is_array( $attachment_ids ) ) {
                return $image_data_uris;
            }

            foreach( $attachment_ids as $attachment_id ) {
                $data_uri = $this->get_attachment_base64_data_uri( (int) $attachment_id );
                if( $data_uri ) {
                    $image_data_uris[] = $data_uri;
                }
            }

            return $image_data_uris;
        }

        private function get_attachment_base64_data_uri( $attachment_id )
        {
            $mime_type = get_post_mime_type( $attachment_id );
            if( ! $mime_type || strpos( $mime_type, 'image/' ) !== 0 ) {
                return false;
            }

            $copy = Better_Messages_Storage()->get_local_copy( $attachment_id, 20 * 1024 * 1024 );
            if( is_wp_error( $copy ) ) {
                return false;
            }

            $contents = file_get_contents( $copy['path'] );
            call_user_func( $copy['cleanup'] );

            if( $contents === false ) {
                return false;
            }

            return 'data:' . $mime_type . ';base64,' . base64_encode( $contents );
        }

        public function moderate_message_content( &$args, &$errors )
        {
            if( ! empty( $errors ) ) {
                return;
            }

            $sender_id = isset( $args['sender_id'] ) ? (int) $args['sender_id'] : (int) Better_Messages()->functions->get_current_user_id();
            $thread_id = isset( $args['thread_id'] ) ? (int) $args['thread_id'] : 0;

            if( $this->sender_bypasses_moderation( $sender_id, $thread_id ) ) {
                return;
            }

            $content = isset( $args['content'] ) ? $args['content'] : '';
            $locked  = $this->locked_part();
            if ( ! $locked && ! $this->is_ai_processable_content( $content ) ) {
                return;
            }

            $content = $this->with_locked_text( strip_tags( $content ), $locked );
            $has_text = ! empty( trim( $content ) );

            $settings = Better_Messages()->settings;
            $image_data_uris = [];
            if( $settings['aiModerationImages'] === '1' && ! empty( $args['attachments'] ) ) {
                $image_data_uris = $this->get_image_data_uris_from_attachments( $args['attachments'] );
            }
            if( $settings['aiModerationImages'] === '1' && $locked ) {
                $image_data_uris = array_merge( $image_data_uris, Better_Messages_Locked()->files()->pictures( $locked['files'] ) );
            }

            $has_images = ! empty( $image_data_uris );

            if( ! $has_text && ! $has_images ) {
                return;
            }

            $provider = $settings['aiModerationProvider'] ?? 'openai';

            if ( $this->is_background_moderation() ) {
                $args['ai_moderation_deferred'] = true;
                return;
            }

            if ( $provider === 'bm' ) {
                $bm_categories = (array) ( $settings['aiModerationCategories'] ?? [] );
                $result = Better_Messages_Cloud_AI::instance()->moderate( $content, $bm_categories, $image_data_uris, $thread_id, $sender_id );

                if ( is_wp_error( $result ) ) {
                    $error_code = $result->get_error_code();
                    if ( in_array( $error_code, [ 'cloud_ai_timeout', 'cloud_ai_unavailable', 'http_request_failed' ] ) ) {
                        if ( (int) ( $args['is_pending'] ?? 0 ) !== 1 ) {
                            $args['is_pending'] = 2;
                        }
                        $args['ai_moderation_deferred'] = true;
                        $args['ai_moderation_provider'] = 'bm';
                    }
                    return;
                }
            } else {
                $result = $this->api->moderate( $content, $image_data_uris );

                if( is_wp_error( $result ) ) {
                    $this->site_failure( 'moderation', $result, $this->api->get_provider_id() );
                    return;
                }
            }

            if( empty( $result['flagged'] ) ) {
                return;
            }

            if ( $provider === 'bm' ) {
                $category = isset( $result['category'] ) ? $result['category'] : '';
                if ( empty( $category ) || $category === 'safe' ) {
                    return;
                }

                $args['ai_moderation_result'] = [
                    'flagged'            => true,
                    'category'           => $category,
                    'reason'             => isset( $result['reason'] ) && ! $locked ? $result['reason'] : '',
                    'flagged_categories' => [ $category ],
                ];
                $args['ai_moderation_provider'] = 'bm';
            } else {
                $flagged_categories = $this->get_flagged_categories( $result );

                if( empty( $flagged_categories ) ) {
                    return;
                }

                $args['ai_moderation_result'] = [
                    'flagged'                      => true,
                    'categories'                   => $result['categories'],
                    'category_scores'              => $result['category_scores'],
                    'category_applied_input_types'  => isset( $result['category_applied_input_types'] ) ? $result['category_applied_input_types'] : [],
                    'flagged_categories'           => array_keys( $flagged_categories )
                ];
            }

            $args['is_pending'] = 1;
        }

        private function locked_part( $message_id = 0 ) {
            return function_exists( 'Better_Messages_Locked' ) ? Better_Messages_Locked()->ai_part( (int) $message_id ) : null;
        }

        private function with_locked_text( $content, $locked ) {
            return $locked ? trim( $content . "\n\n" . $locked['text'] ) : $content;
        }

        private function get_image_data_uris_of_message( $message_id, $attachment_ids ) {
            return Better_Messages()->network->of_files( $message_id, function () use ( $message_id, $attachment_ids ) {
                return Better_Messages()->network->has_files_here( $message_id ) ? $this->get_image_data_uris_from_attachments( $attachment_ids ) : array();
            } );
        }

        private function build_bm_moderate_payload( $message_id, $content, $thread_id = 0, $sender_id = 0 ) {
            $settings = Better_Messages()->settings;
            $locked   = $this->locked_part( $message_id );

            $moderate = array(
                'text'       => $this->with_locked_text( $content, $locked ),
                'categories' => array_values( (array) ( $settings['aiModerationCategories'] ?? [] ) ),
                'message_id' => $message_id,
            );

            if ( $settings['aiModerationImages'] === '1' ) {
                $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );
                if ( is_array( $attachments ) && ! empty( $attachments ) ) {
                    $image_data_uris = $this->get_image_data_uris_of_message( $message_id, array_keys( $attachments ) );
                    if ( ! empty( $image_data_uris ) ) {
                        $moderate['images'] = $image_data_uris;
                    }
                }

                $locked_images = $locked ? Better_Messages_Locked()->files()->pictures( $locked['files'] ) : array();
                if ( ! empty( $locked_images ) ) {
                    $moderate['images'] = $locked_images;
                }
            }

            $site_context = isset( $settings['aiModerationSiteContext'] ) ? trim( $settings['aiModerationSiteContext'] ) : '';
            if ( ! empty( $site_context ) ) {
                $moderate['site_context'] = mb_substr( $site_context, 0, 1000 );
            }

            $custom_rules_raw = isset( $settings['aiModerationCustomRules'] ) ? trim( $settings['aiModerationCustomRules'] ) : '';
            if ( ! empty( $custom_rules_raw ) ) {
                $moderate['custom_rules'] = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', $custom_rules_raw ) ) ) );
            }

            $context_count = intval( $settings['aiModerationContextMessages'] ?? 0 );
            if ( $context_count > 0 && $thread_id > 0 ) {
                $context_data = Better_Messages_Cloud_AI::instance()->get_context_data( $thread_id, $sender_id, $context_count );
                if ( ! empty( $context_data['messages'] ) ) {
                    $moderate['context'] = $context_data['messages'];
                    $moderate['sender'] = $context_data['sender_alias'];
                }
            }

            return $moderate;
        }

        private function get_flagged_categories( $result )
        {
            $settings = Better_Messages()->settings;
            $enabled_categories = (array) $settings['aiModerationCategories'];
            $threshold = (float) $settings['aiModerationThreshold'];
            $flagged_categories = [];

            if( isset( $result['categories'] ) && is_array( $result['categories'] ) ) {
                foreach( $result['categories'] as $category => $is_flagged ) {
                    if( ! $is_flagged ) continue;

                    $base_category = explode( '/', $category )[0];
                    if( ! in_array( $base_category, $enabled_categories ) && ! in_array( $category, $enabled_categories ) ) {
                        continue;
                    }

                    $score = isset( $result['category_scores'][ $category ] ) ? (float) $result['category_scores'][ $category ] : 0;
                    if( $score >= $threshold ) {
                        $flagged_categories[ $category ] = $score;
                    }
                }
            }

            return $flagged_categories;
        }

        public function schedule_background_moderation( &$message )
        {
            if( ! empty( $message->ai_moderation_result ) ) {
                $result = $message->ai_moderation_result;

                Better_Messages()->functions->update_message_meta( $message->id, 'ai_moderation_flagged', '1' );
                Better_Messages()->functions->update_message_meta( $message->id, 'ai_moderation_categories', json_encode( $result['flagged_categories'] ) );
                Better_Messages()->functions->update_message_meta( $message->id, 'ai_moderation_result', json_encode( $result ) );

                if ( ! empty( $message->ai_moderation_provider ) ) {
                    Better_Messages()->functions->update_message_meta( $message->id, 'ai_moderation_provider', $message->ai_moderation_provider );
                }

                if( empty( $message->is_pending ) ){
                    $this->notify_ai_moderation( $message );
                }
                return;
            }

            if( empty( $message->ai_moderation_deferred ) ) {
                return;
            }

            $message_id = $message->id;

            if ( ! empty( $message->ai_moderation_provider ) && $message->ai_moderation_provider === 'bm' ) {
                Better_Messages()->functions->update_message_meta( $message_id, 'bm_moderation_pending', time() );
            }

            if( ! wp_get_scheduled_event( 'better_messages_ai_moderate_message', [ $message_id ] ) ){
                wp_schedule_single_event( time() + 15, 'better_messages_ai_moderate_message', [ $message_id ] );
            }

            $url = add_query_arg([
                'message_id' => $message_id,
                'secret'     => $this->get_ai_request_secret()
            ], Better_Messages()->functions->get_rest_api_url() . 'ai/moderateMessage');

            wp_remote_get( $url, [
                'blocking' => false,
                'timeout'  => 0
            ] );
        }

        public function rest_moderate_message( WP_REST_Request $request )
        {
            $message_id = (int) $request->get_param('message_id');

            if( ! empty( $message_id ) ){
                $this->run_background_moderation( $message_id );
            }
        }

        public function run_background_moderation( $message_id )
        {
            $message = Better_Messages()->functions->get_message( $message_id );

            if( ! $message ) {
                return;
            }

            $already_checked = Better_Messages()->functions->get_message_meta( $message_id, 'ai_moderation_checked' );
            if( ! empty( $already_checked ) ) {
                return;
            }

            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_checked', '1' );

            if ( is_string( $message->message ) && class_exists( 'Better_Messages_E2E_Encryption' ) && strpos( $message->message, Better_Messages_E2E_Encryption::E2E_PREFIX ) === 0 ) {
                return;
            }

            $content = strip_tags( $message->message );
            $has_text = ! empty( trim( $content ) );

            $settings = Better_Messages()->settings;
            $image_data_uris = [];
            if( $settings['aiModerationImages'] === '1' ) {
                $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );
                if( is_array( $attachments ) && ! empty( $attachments ) ) {
                    $attachment_ids = array_keys( $attachments );
                    $image_data_uris = $this->get_image_data_uris_of_message( $message_id, $attachment_ids );
                }
            }

            $has_images = ! empty( $image_data_uris );

            if( ! $has_text && ! $has_images ) {
                return;
            }

            $provider = $settings['aiModerationProvider'] ?? 'openai';

            if ( $provider === 'bm' ) {
                $moderate = $this->build_bm_moderate_payload( $message_id, $has_text ? $content : '', $message->thread_id, $message->sender_id );

                Better_Messages()->functions->update_message_meta( $message_id, 'bm_moderation_pending', time() );

                $task_result = Better_Messages_Cloud_AI::instance()->send_task( 'moderate', array( 'moderate' => $moderate ) );

                if ( is_wp_error( $task_result ) && defined( 'BM_DEBUG' ) && BM_DEBUG ) {
                    error_log( 'Better Messages Cloud AI moderation failed: ' . $task_result->get_error_message() );
                }

                return;
            }

            $locked = $this->locked_part( $message_id );
            if( $locked && $settings['aiModerationImages'] === '1' ) {
                $image_data_uris = array_merge( $image_data_uris, Better_Messages_Locked()->files()->pictures( $locked['files'] ) );
            }

            $result = $this->api->moderate( $this->with_locked_text( $has_text ? $content : '', $locked ), $image_data_uris );

            if( is_wp_error( $result ) ) {
                $this->site_failure( 'moderation', $result, $this->api->get_provider_id(), '', $message_id );
                return;
            }

            if( empty( $result['flagged'] ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'ai_moderation_checked' );
                return;
            }

            $flagged_categories = $this->get_flagged_categories( $result );

            if( empty( $flagged_categories ) ) {
                Better_Messages()->functions->delete_message_meta( $message_id, 'ai_moderation_checked' );
                return;
            }

            $moderation_result = [
                'flagged'                      => true,
                'categories'                   => $result['categories'],
                'category_scores'              => $result['category_scores'],
                'category_applied_input_types'  => isset( $result['category_applied_input_types'] ) ? $result['category_applied_input_types'] : [],
                'flagged_categories'           => array_keys( $flagged_categories )
            ];

            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_flagged', '1' );
            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_categories', json_encode( $moderation_result['flagged_categories'] ) );
            Better_Messages()->functions->update_message_meta( $message_id, 'ai_moderation_result', json_encode( $moderation_result ) );

            $message->ai_moderation_result = $moderation_result;
            $this->notify_ai_moderation( $message );
        }

        private function notify_ai_moderation( $message )
        {
            $emails = Better_Messages()->settings['messagesModerationNotificationEmails'];

            if( empty( trim( $emails ) ) ) {
                return;
            }

            $email_list = array_filter( array_map( 'trim', preg_split( '/[\n,]+/', $emails ) ) );

            if( empty( $email_list ) ) {
                return;
            }

            $result = $message->ai_moderation_result;
            $sender_id = $message->sender_id;
            $sender_name = Better_Messages()->functions->get_plain_name( $sender_id );
            $thread_id = $message->thread_id;

            $input_types = isset( $result['category_applied_input_types'] ) ? $result['category_applied_input_types'] : [];
            $category_parts = [];
            if( isset( $result['flagged_categories'] ) ) {
                foreach( $result['flagged_categories'] as $cat ) {
                    $types = isset( $input_types[ $cat ] ) ? $input_types[ $cat ] : [];
                    if( ! empty( $types ) ) {
                        $category_parts[] = $cat . ' (' . implode( ', ', $types ) . ')';
                    } else {
                        $category_parts[] = $cat;
                    }
                }
            }
            $categories = implode( ', ', $category_parts );

            $subject = sprintf(
                _x( '[%s] AI Flagged Message', 'AI Moderation', 'bp-better-messages' ),
                get_bloginfo( 'name' )
            );

            $admin_url = admin_url( 'admin.php?page=better-messages-viewer' );
            if ( is_string( $message->message ) && class_exists( 'Better_Messages_E2E_Encryption' ) && strpos( $message->message, Better_Messages_E2E_Encryption::E2E_PREFIX ) === 0 ) {
                $message_preview = _x( 'Encrypted message', 'AI Moderation', 'bp-better-messages' );
            } else {
                $message_preview = wp_trim_words( strip_tags( Better_Messages_Mentions::mentions_as_names( $message->message ) ), 50 );
            }

            $body  = sprintf( _x( 'Sender: %s (ID: %d)', 'AI Moderation', 'bp-better-messages' ), $sender_name, $sender_id ) . "\n";
            $body .= sprintf( _x( 'Conversation: #%d', 'AI Moderation', 'bp-better-messages' ), $thread_id ) . "\n";
            $body .= sprintf( _x( 'Flagged Categories: %s', 'AI Moderation', 'bp-better-messages' ), $categories ) . "\n";
            if ( ! empty( $result['reason'] ) ) {
                $body .= sprintf( _x( 'Reason: %s', 'AI Moderation', 'bp-better-messages' ), $result['reason'] ) . "\n";
            }
            $body .= "\n" . sprintf( _x( 'Message: %s', 'AI Moderation', 'bp-better-messages' ), $message_preview ) . "\n";

            $attachments = Better_Messages()->functions->get_message_meta( $message->id, 'attachments', true );
            if ( is_array( $attachments ) && ! empty( $attachments ) ) {
                $body .= _x( 'Attachments:', 'AI Moderation', 'bp-better-messages' ) . "\n";
                foreach ( Better_Messages()->moderation->lines_of_files( (int) $message->id, array_keys( $attachments ) ) as $line ) {
                    $body .= '  - ' . $line . "\n";
                }
            }

            $body .= "\n" . _x( 'Note: This message was sent to the recipient but flagged for review.', 'AI Moderation', 'bp-better-messages' ) . "\n\n";
            $body .= sprintf( _x( 'Review in moderation panel: %s', 'AI Moderation', 'bp-better-messages' ), $admin_url );

            Better_Messages()->moderation->send_plain_email( array_filter( $email_list, 'is_email' ), $subject, $body );
        }

        public function transcribe_voice_message( WP_REST_Request $request )
        {
            $thread_id     = intval( $request->get_param( 'id' ) );
            $message_id    = intval( $request->get_param( 'message_id' ) );
            $user_id       = Better_Messages()->functions->get_current_user_id();

            if ( Better_Messages()->hooks->is_view_restricted( $user_id ) ) {
                return new WP_Error( 'rest_forbidden', Better_Messages()->settings['restrictViewMessagesMessage'], array( 'status' => 403 ) );
            }

            $message = Better_Messages()->functions->get_message( $message_id );

            $hidden = ! $message
                || (int) $message->thread_id !== $thread_id
                || ! Better_Messages()->functions->can_read_chat_messages( $thread_id, $user_id )
                || ( (int) $message->is_pending === 1 && (int) $message->sender_id !== (int) $user_id && ! ( $user_id > 0 && user_can( $user_id, 'bm_can_administrate' ) ) );

            if ( $hidden ) {
                return new WP_Error(
                    'rest_not_found',
                    _x( 'Message not found', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 404 )
                );
            }

            if ( Better_Messages_Points_Reading::closed_to( $message_id, $user_id ) ) {
                return new WP_Error( 'rest_forbidden', Better_Messages_Points_Reading::sentence(), array( 'status' => 403 ) );
            }

            $attachment_id = Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages', true );

            if ( ! $attachment_id ) {
                return new WP_Error(
                    'not_voice_message',
                    _x( 'This message is not a voice message', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 400 )
                );
            }

            $result = Better_Messages()->network->of_files( $message_id, function () use ( $message_id, $attachment_id ) {
                if ( metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) || ! Better_Messages()->network->has_files_here( $message_id ) ) {
                    return '';
                }

                return $this->transcribe_voice_attachment( $message_id, $attachment_id );
            } );

            if ( is_wp_error( $result ) && ! in_array( $result->get_error_code(), array( 'cloud_ai_timeout', 'cloud_ai_unavailable', 'unreadable_audio' ), true ) ) {
                return $result;
            }

            return Better_Messages_Rest_Api()->get_messages( (int) $message->thread_id, [ $message_id ] );
        }

        public function voice_transcription_meta( $meta, $message_id, $thread_id, $content )
        {
            $is_voice_message = strpos( $content, '<!-- BPBM-VOICE-MESSAGE -->' ) !== false;

            if ( ! $is_voice_message ) {
                return $meta;
            }

            $meta['canTranscribe'] = $this->is_transcription_enabled();
            $meta['transcribing']  = false;

            $attachment_id = $this->get_voice_attachment_id( $message_id );
            if ( $attachment_id && metadata_exists( 'post', $attachment_id, 'bm_voice_transcription' ) ) {
                $meta['canTranscribe'] = false;
                $stored = get_post_meta( $attachment_id, 'bm_voice_transcription', true );
                if ( is_string( $stored ) && trim( $stored ) !== '' ) {
                    $meta['transcription'] = $stored;
                }

                return $meta;
            }

            if ( $attachment_id && $this->is_voice_unreadable( $attachment_id ) ) {
                $meta['voiceUnreadable'] = $meta['canTranscribe'];
                $meta['canTranscribe']   = false;

                return $meta;
            }

            $pending = (int) Better_Messages()->functions->get_message_meta( $message_id, 'bm_transcription_pending' );

            if ( $pending > 0 && ( time() - $pending ) < 2 * MINUTE_IN_SECONDS ) {
                $meta['canTranscribe'] = false;
                $meta['transcribing']  = true;
            }

            return $meta;
        }
    }

    function Better_Messages_AI(){
        return Better_Messages_AI::instance();
    }
}
