<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'Better_Messages_AI_Failures' ) ) {
    class Better_Messages_AI_Failures
    {
        const KEEP_DAYS = 30;

        const KINDS = array( 'key', 'quota', 'rate', 'down', 'model', 'request', 'refused', 'empty', 'cap' );

        const AREAS = array( 'reply', 'group_reply', 'summary', 'digest', 'transcription', 'moderation', 'translation', 'endpoint', 'tool', 'knowledge' );

        const AT_ONCE = array( 'key', 'quota', 'model', 'cap' );

        const AFTER = array(
            'rate'    => array( 5, 900 ),
            'down'    => array( 5, 900 ),
            'empty'   => array( 5, 900 ),
            'request' => array( 3, 86400 ),
        );

        const SILENCE = 86400;

        const NOTICE_GAP = 600;

        const STATE_META = '_bm_ai_trouble';

        const STATE_OPTION = 'better_messages_ai_trouble';

        const DB_VERSION = 3.07;

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_AI_Failures();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'better_messages_ai_response_completed', array( $this, 'on_response_completed' ), 5, 5 );
            add_action( 'better_messages_ai_ensure_completion_job', array( $this, 'prune' ) );
            add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
        }

        public function kind_of( $error, $kind = '' )
        {
            $kind = (string) $kind;

            if ( in_array( $kind, self::KINDS, true ) ) {
                return $kind;
            }

            if ( $error instanceof WP_Error ) {
                $data = $error->get_error_data();

                if ( is_array( $data ) && isset( $data['kind'] ) && in_array( $data['kind'], self::KINDS, true ) ) {
                    return $data['kind'];
                }

                $message = $error->get_error_message();
                $status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
            } else {
                $message = (string) $error;
                $status  = 0;
            }

            if ( class_exists( 'WordPlus_SDK_AI_Http' ) ) {
                return WordPlus_SDK_AI_Http::kind( $status, $message );
            }

            return 'request';
        }

        public function ready()
        {
            return (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION;
        }

        public function record( array $failure )
        {
            global $wpdb;

            $error = isset( $failure['error'] ) ? $failure['error'] : '';
            $words = $error instanceof WP_Error ? $error->get_error_message() : (string) $error;
            $area  = isset( $failure['area'] ) && in_array( $failure['area'], self::AREAS, true ) ? $failure['area'] : 'reply';

            $row = array(
                'bot_id'     => isset( $failure['bot_id'] ) ? (int) $failure['bot_id'] : 0,
                'area'       => $area,
                'kind'       => $this->kind_of( $error, isset( $failure['kind'] ) ? $failure['kind'] : '' ),
                'provider'   => isset( $failure['provider'] ) ? substr( sanitize_key( $failure['provider'] ), 0, 60 ) : '',
                'model'      => isset( $failure['model'] ) ? substr( sanitize_text_field( (string) $failure['model'] ), 0, 190 ) : '',
                'thread_id'  => isset( $failure['thread_id'] ) ? (int) $failure['thread_id'] : 0,
                'message_id' => isset( $failure['message_id'] ) ? (int) $failure['message_id'] : 0,
                'user_id'    => isset( $failure['user_id'] ) ? (int) $failure['user_id'] : 0,
                'error'      => function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( $words ), 0, 2000 ) : substr( wp_strip_all_tags( $words ), 0, 2000 ),
                'created_at' => time(),
            );

            if ( $row['bot_id'] > 0 && ( '' === $row['provider'] || '' === $row['model'] ) && isset( Better_Messages()->ai ) ) {
                $settings = Better_Messages()->ai->get_bot_settings( $row['bot_id'] );

                if ( '' === $row['provider'] && ! empty( $settings['provider'] ) ) {
                    $row['provider'] = substr( sanitize_key( $settings['provider'] ), 0, 60 );
                }

                if ( '' === $row['model'] && ! empty( $settings['model'] ) && in_array( $area, array( 'reply', 'group_reply' ), true ) ) {
                    $row['model'] = substr( sanitize_text_field( (string) $settings['model'] ), 0, 190 );
                }
            }

            $inserted = $this->ready() && $wpdb->insert( bm_get_table( 'ai_failures' ), $row, array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d' ) );

            $row['id'] = $inserted ? (int) $wpdb->insert_id : 0;

            if ( 'refused' !== $row['kind'] ) {
                $this->note_trouble( $row );
            }

            do_action( 'better_messages_ai_failure', $row );

            return $row['id'];
        }

        private function state( $bot_id )
        {
            $state = $bot_id > 0 ? get_post_meta( $bot_id, self::STATE_META, true ) : get_option( self::STATE_OPTION, array() );

            return is_array( $state ) ? $state : array();
        }

        private function save_state( $bot_id, array $state )
        {
            if ( $bot_id > 0 ) {
                if ( empty( $state ) ) {
                    delete_post_meta( $bot_id, self::STATE_META );
                } else {
                    update_post_meta( $bot_id, self::STATE_META, $state );
                }
            } else if ( empty( $state ) ) {
                delete_option( self::STATE_OPTION );
            } else {
                update_option( self::STATE_OPTION, $state, false );
            }
        }

        private function mail_lock( $bot_id, $kind )
        {
            return 'bm_ai_failure_mail_' . (int) $bot_id . '_' . $kind;
        }

        private function note_trouble( array $row )
        {
            $bot_id = (int) $row['bot_id'];
            $kind   = $row['kind'];
            $now    = (int) $row['created_at'];
            $state  = $this->state( $bot_id );

            foreach ( $state as $key => $entry ) {
                if ( ! is_array( $entry ) || empty( $entry['last'] ) || $now - (int) $entry['last'] > self::SILENCE ) {
                    unset( $state[ $key ] );
                }
            }

            $entry = isset( $state[ $kind ] ) ? $state[ $kind ] : array( 'since' => $now, 'count' => 0, 'recent' => array(), 'open' => false );

            $window = isset( self::AFTER[ $kind ] ) ? self::AFTER[ $kind ][1] : self::SILENCE;
            $recent = array();

            foreach ( (array) $entry['recent'] as $time ) {
                if ( $now - (int) $time <= $window ) {
                    $recent[] = (int) $time;
                }
            }

            $recent[] = $now;

            $entry['recent']   = array_slice( $recent, -20 );
            $entry['count']    = (int) $entry['count'] + 1;
            $entry['last']     = $now;
            $entry['error']    = $row['error'];
            $entry['provider'] = $row['provider'];
            $entry['model']    = $row['model'];
            $entry['area']     = $row['area'];

            if ( in_array( $kind, self::AT_ONCE, true ) || ( isset( self::AFTER[ $kind ] ) && count( $entry['recent'] ) >= self::AFTER[ $kind ][0] ) ) {
                $entry['open'] = true;
            }

            $state[ $kind ] = $entry;

            $this->save_state( $bot_id, $state );

            if ( $entry['open'] ) {
                $this->maybe_email( $row, $entry );
            }
        }

        public function on_response_completed( $ai_message_id, $message_id, $cost_data, $bot_id, $user_id )
        {
            $this->answered( (int) $bot_id );
        }

        public function answered( $bot_id )
        {
            $bot_id = (int) $bot_id;

            if ( $bot_id <= 0 ) {
                return;
            }

            $state = $this->state( $bot_id );

            if ( empty( $state ) ) {
                return;
            }

            foreach ( array_keys( $state ) as $kind ) {
                delete_transient( $this->mail_lock( $bot_id, $kind ) );
            }

            $this->save_state( $bot_id, array() );
        }

        public function trouble( $bot_id )
        {
            $found = null;

            foreach ( $this->state( (int) $bot_id ) as $kind => $entry ) {
                if ( ! is_array( $entry ) || empty( $entry['open'] ) || time() - (int) $entry['last'] > self::SILENCE ) {
                    continue;
                }

                if ( null === $found || (int) $entry['last'] > $found['last'] ) {
                    $found = array(
                        'kind'   => $kind,
                        'label'  => $this->kind_label( $kind ),
                        'error'  => isset( $entry['error'] ) ? (string) $entry['error'] : '',
                        'since'  => (int) $entry['since'],
                        'last'   => (int) $entry['last'],
                        'count'  => (int) $entry['count'],
                    );
                }
            }

            return $found;
        }

        public function kind_label( $kind )
        {
            switch ( (string) $kind ) {
                case 'key':
                    return _x( 'The provider refused the API key', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'quota':
                    return _x( 'No credit or quota left at the provider', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'model':
                    return _x( 'The model is not available', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'rate':
                    return _x( 'The provider limits the requests', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'down':
                    return _x( 'The provider does not answer', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'refused':
                    return _x( 'Refused by the content rules of the provider', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'empty':
                    return _x( 'The provider answered with nothing', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'cap':
                    return _x( 'The monthly spending limit is reached', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            }

            return _x( 'The provider refused the request', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
        }

        public function kind_name( $kind )
        {
            switch ( (string) $kind ) {
                case 'key':
                    return _x( 'API key', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'quota':
                    return _x( 'No credit', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'model':
                    return _x( 'Model', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'rate':
                    return _x( 'Rate limit', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'down':
                    return _x( 'No answer', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'refused':
                    return _x( 'Content rules', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'empty':
                    return _x( 'Empty answer', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'cap':
                    return _x( 'Spending limit', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            }

            return _x( 'Request', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
        }

        public function area_label( $area )
        {
            switch ( (string) $area ) {
                case 'group_reply':
                    return _x( 'Answer in a group', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'summary':
                    return _x( 'Summary', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'digest':
                    return _x( 'Digest', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'transcription':
                    return _x( 'Voice transcription', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'moderation':
                    return _x( 'Moderation', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'translation':
                    return _x( 'Translation', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'endpoint':
                    return _x( 'Provider check', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'tool':
                    return _x( 'Tool', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
                case 'knowledge':
                    return _x( 'Knowledge source', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            }

            return _x( 'Answer', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
        }

        public function emails()
        {
            $settings = Better_Messages()->settings;

            if ( ! isset( $settings['aiFailureEmails'] ) || '1' !== $settings['aiFailureEmails'] ) {
                return array();
            }

            $raw    = isset( $settings['aiFailureEmailsTo'] ) ? (string) $settings['aiFailureEmailsTo'] : '';
            $emails = array_filter( array_map( 'trim', explode( "\n", $raw ) ), 'is_email' );

            if ( empty( $emails ) ) {
                $admin = get_option( 'admin_email' );

                if ( is_email( $admin ) ) {
                    $emails = array( $admin );
                }
            }

            return array_values( array_unique( (array) apply_filters( 'better_messages_ai_failure_emails', $emails ) ) );
        }

        private function provider_name( $provider )
        {
            $names = array( 'openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Google Gemini', 'bm' => 'Better Messages Cloud AI' );

            if ( isset( $names[ $provider ] ) ) {
                return $names[ $provider ];
            }

            if ( '' !== $provider && class_exists( 'Better_Messages_AI_Provider_Factory' ) ) {
                foreach ( (array) Better_Messages_AI_Provider_Factory::get_providers_info() as $info ) {
                    if ( isset( $info['id'], $info['name'] ) && $info['id'] === $provider ) {
                        return (string) $info['name'];
                    }
                }
            }

            return $provider;
        }

        private function billing_url( $provider )
        {
            $urls = array(
                'openai'    => 'https://platform.openai.com/settings/organization/billing/overview',
                'anthropic' => 'https://console.anthropic.com/settings/billing',
                'gemini'    => 'https://aistudio.google.com/usage',
            );

            return isset( $urls[ $provider ] ) ? $urls[ $provider ] : '';
        }

        private function maybe_email( array $row, array $entry )
        {
            $emails = $this->emails();

            if ( empty( $emails ) ) {
                return;
            }

            $cap_month = 'cap' === $row['kind'] ? '_' . wp_date( 'Y-m' ) : '';
            $site_cap  = false;
            $account   = null;

            if ( '' !== $cap_month && ! empty( Better_Messages()->ai->caps ) ) {
                $reached  = Better_Messages()->ai->caps->reached( (int) $row['bot_id'] );
                $site_cap = is_array( $reached ) && 'site' === $reached['scope'];
                $account  = is_array( $reached ) && 'account' === $reached['scope'] ? $reached : null;
            }

            $lock = $site_cap || $account ? $this->mail_lock( 0, $row['kind'] ) : $this->mail_lock( $row['bot_id'], $row['kind'] );

            if ( $account ) {
                $lock .= '_' . md5( $account['account'] );
            }

            if ( ! Better_Messages()->functions->claim_transient( $lock . $cap_month, '' !== $cap_month ? 32 * DAY_IN_SECONDS : self::SILENCE ) ) {
                return;
            }

            $bot_id   = $site_cap || $account ? 0 : (int) $row['bot_id'];
            $bot_name = $bot_id > 0 ? get_the_title( $bot_id ) : '';
            $site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
            $what     = $this->kind_label( $row['kind'] );
            $provider = $this->provider_name( $row['provider'] );

            if ( '' !== $bot_name ) {
                $subject = sprintf( _x( '[%1$s] The AI chat bot "%2$s" cannot answer', 'AI failure email', 'bp-better-messages' ), $site, $bot_name );
                $lines   = array( sprintf( _x( 'The AI chat bot "%s" could not answer.', 'AI failure email', 'bp-better-messages' ), $bot_name ) );
            } elseif ( $account ) {
                $subject = sprintf( _x( '[%1$s] The AI chat bots reached the monthly spending limit of the account %2$s', 'AI failure email', 'bp-better-messages' ), $site, $account['name'] );
                $lines   = array( sprintf( _x( 'The AI chat bots on the account %s stopped answering until the end of the month, or until you raise its limit.', 'AI failure email', 'bp-better-messages' ), $account['name'] ) );
            } elseif ( $site_cap ) {
                $subject = sprintf( _x( '[%s] The AI chat bots reached the monthly spending limit', 'AI failure email', 'bp-better-messages' ), $site );
                $lines   = array( _x( 'The AI chat bots of the site stopped answering until the end of the month, or until you raise the limit.', 'AI failure email', 'bp-better-messages' ) );
            } else {
                $subject = sprintf( _x( '[%1$s] AI is failing: %2$s', 'AI failure email', 'bp-better-messages' ), $site, $this->area_label( $row['area'] ) );
                $lines   = array( sprintf( _x( 'An AI request of the site failed: %s.', 'AI failure email', 'bp-better-messages' ), $this->area_label( $row['area'] ) ) );
            }

            $lines[] = '';
            $lines[] = sprintf( _x( 'Reason: %s', 'AI failure email', 'bp-better-messages' ), $what );

            if ( '' !== $provider ) {
                $lines[] = sprintf( _x( 'Provider: %s', 'AI failure email', 'bp-better-messages' ), $provider );
            }

            if ( '' !== $row['model'] ) {
                $lines[] = sprintf( _x( 'Model: %s', 'AI failure email', 'bp-better-messages' ), $row['model'] );
            }

            if ( '' !== $row['error'] ) {
                $lines[] = 'cap' === $row['kind']
                    ? $row['error']
                    : sprintf( _x( 'The provider said: %s', 'AI failure email', 'bp-better-messages' ), $row['error'] );
            }

            if ( (int) $entry['count'] > 1 ) {
                $lines[] = sprintf( _x( 'Failed requests so far: %d', 'AI failure email', 'bp-better-messages' ), (int) $entry['count'] );
            }

            $lines[] = '';

            if ( $bot_id > 0 ) {
                $lines[] = sprintf( _x( 'Error log of the bot: %s', 'AI failure email', 'bp-better-messages' ), admin_url( 'admin.php?page=better-messages-ai#bot-' . $bot_id ) );
            } else {
                $lines[] = sprintf( _x( 'Error log: %s', 'AI failure email', 'bp-better-messages' ), admin_url( 'admin.php?page=better-messages-ai' ) );
            }

            if ( 'key' === $row['kind'] ) {
                $lines[] = sprintf( _x( 'API keys: %s', 'AI failure email', 'bp-better-messages' ), admin_url( 'admin.php?page=better-messages#/integrations/openai' ) );
            }

            if ( 'quota' === $row['kind'] && '' !== $this->billing_url( $row['provider'] ) ) {
                $lines[] = sprintf( _x( 'Billing at the provider: %s', 'AI failure email', 'bp-better-messages' ), $this->billing_url( $row['provider'] ) );
            }

            if ( 'cap' === $row['kind'] ) {
                $lines[] = sprintf( _x( 'Spending limits: %s', 'AI failure email', 'bp-better-messages' ), admin_url( 'admin.php?page=better-messages#/integrations/openai' ) );
            }

            $lines[] = '';
            $lines[] = 'cap' === $row['kind']
                ? _x( 'No more emails are sent about this limit this month.', 'AI failure email', 'bp-better-messages' )
                : _x( 'No more emails are sent about this until the bot answers again, or for 24 hours.', 'AI failure email', 'bp-better-messages' );

            $subject = apply_filters( 'better_messages_ai_failure_email_subject', $subject, $row );
            $body    = apply_filters( 'better_messages_ai_failure_email_body', implode( "\n", $lines ), $row );

            if ( isset( Better_Messages()->moderation ) && method_exists( Better_Messages()->moderation, 'send_plain_email' ) ) {
                Better_Messages()->moderation->send_plain_email( $emails, $subject, $body );
            } else {
                foreach ( $emails as $email ) {
                    wp_mail( $email, $subject, $body );
                }
            }
        }

        public function group_notice( $bot_id, $bot_user_id, $thread_id, $message_id, $friendly, $raw )
        {
            $settings = Better_Messages()->settings;

            if ( isset( $settings['aiFailureGroupNotice'] ) && '1' !== $settings['aiFailureGroupNotice'] ) {
                return 0;
            }

            if ( ! Better_Messages()->functions->claim_transient( 'bm_ai_failure_notice_' . (int) $bot_id . '_' . (int) $thread_id, self::NOTICE_GAP ) ) {
                return 0;
            }

            $notice_id = Better_Messages()->functions->new_message( array(
                'sender_id'       => (int) $bot_user_id,
                'thread_id'       => (int) $thread_id,
                'content'         => '<!-- BM-AI -->' . $friendly,
                'count_unread'    => false,
                'send_push'       => false,
                'mobile_push'     => false,
                'return'          => 'message_id',
                'error_type'      => 'wp_error',
                'skip_moderation' => true,
                'meta_data'       => array(
                    'ai_response_for'    => (int) $message_id,
                    'ai_response_error'  => (string) $raw,
                    'ai_response_status' => 'failed',
                    'ai_failure_notice'  => 1,
                ),
            ) );

            if ( is_wp_error( $notice_id ) || ! $notice_id ) {
                return 0;
            }

            return (int) $notice_id;
        }

        public function prune()
        {
            global $wpdb;

            if ( ! $this->ready() || get_transient( 'bm_ai_failures_pruned' ) ) {
                return;
            }

            set_transient( 'bm_ai_failures_pruned', 1, DAY_IN_SECONDS );

            $days = (int) apply_filters( 'better_messages_ai_failures_keep_days', self::KEEP_DAYS );

            $wpdb->query( $wpdb->prepare( "DELETE FROM `" . bm_get_table( 'ai_failures' ) . "` WHERE `created_at` < %d", time() - max( 1, $days ) * DAY_IN_SECONDS ) );
        }

        public function forget_bot( $bot_id )
        {
            global $wpdb;

            $wpdb->delete( bm_get_table( 'ai_failures' ), array( 'bot_id' => (int) $bot_id ), array( '%d' ) );
        }

        public function rest_api_init()
        {
            register_rest_route( 'better-messages/v1/admin/ai', '/failures', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_list' ),
                'permission_callback' => array( Better_Messages()->ai, 'user_is_admin' ),
            ) );
        }

        public function rest_list( WP_REST_Request $request )
        {
            global $wpdb;

            $table    = bm_get_table( 'ai_failures' );
            $page     = max( 1, (int) $request->get_param( 'page' ) );
            $per_page = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?: 20 ) ) );
            $bot_id   = (int) $request->get_param( 'bot' );
            $kind     = sanitize_key( (string) $request->get_param( 'kind' ) );

            $where = array( '1=1' );
            $args  = array();

            if ( $bot_id > 0 ) {
                $where[] = '`bot_id` = %d';
                $args[]  = $bot_id;
            }

            if ( in_array( $kind, self::KINDS, true ) ) {
                $where[] = '`kind` = %s';
                $args[]  = $kind;
            }

            $where_sql = implode( ' AND ', $where );

            $count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
            $total     = (int) ( empty( $args ) ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) );

            $rows_args   = $args;
            $rows_args[] = $per_page;
            $rows_args[] = ( $page - 1 ) * $per_page;

            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY `created_at` DESC, `id` DESC LIMIT %d OFFSET %d", $rows_args ) );

            $items = array();
            $names = array();

            foreach ( (array) $rows as $row ) {
                $row_bot = (int) $row->bot_id;

                if ( $row_bot > 0 && ! isset( $names[ $row_bot ] ) ) {
                    $names[ $row_bot ] = (string) get_the_title( $row_bot );
                }

                $items[] = array(
                    'id'        => (int) $row->id,
                    'time'      => (int) $row->created_at,
                    'botId'     => $row_bot,
                    'botName'   => $row_bot > 0 ? $names[ $row_bot ] : '',
                    'area'      => (string) $row->area,
                    'areaLabel' => $this->area_label( $row->area ),
                    'kind'      => (string) $row->kind,
                    'kindName'  => $this->kind_name( $row->kind ),
                    'kindLabel' => $this->kind_label( $row->kind ),
                    'provider'  => $this->provider_name( (string) $row->provider ),
                    'model'     => (string) $row->model,
                    'threadId'  => (int) $row->thread_id,
                    'messageId' => (int) $row->message_id,
                    'error'     => (string) $row->error,
                );
            }

            $kinds = array();

            foreach ( self::KINDS as $known ) {
                $kinds[] = array( 'id' => $known, 'name' => $this->kind_name( $known ) );
            }

            $bots = array();

            if ( $bot_id <= 0 || ! $request->get_param( 'bot' ) ) {
                foreach ( (array) $wpdb->get_col( "SELECT DISTINCT `bot_id` FROM `{$table}` WHERE `bot_id` > 0 LIMIT 200" ) as $listed ) {
                    $bots[] = array( 'id' => (int) $listed, 'name' => (string) get_the_title( (int) $listed ) );
                }
            }

            return array(
                'bots'     => $bots,
                'items'    => $items,
                'total'    => $total,
                'page'     => $page,
                'perPage'  => $per_page,
                'kinds'    => $kinds,
                'keepDays' => self::KEEP_DAYS,
            );
        }
    }
}
