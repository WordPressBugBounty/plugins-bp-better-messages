<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_AI_Caps' ) ) {
    class Better_Messages_AI_Caps
    {
        const KIND = 'cap';

        const TRANSCRIPTION = 2;

        private static $instance = null;

        private $spent = array();

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
        }

        public function site_cap()
        {
            $settings = Better_Messages()->settings;

            return isset( $settings['aiMonthlyCap'] ) && is_numeric( $settings['aiMonthlyCap'] ) ? max( 0.0, (float) $settings['aiMonthlyCap'] ) : 0.0;
        }

        public function bot_cap( $bot_id )
        {
            $settings = Better_Messages()->ai->get_bot_settings( (int) $bot_id );

            return isset( $settings['monthlyCap'] ) && is_numeric( $settings['monthlyCap'] ) ? max( 0.0, (float) $settings['monthlyCap'] ) : 0.0;
        }

        public static function account_id_valid( $id )
        {
            return is_string( $id ) && (bool) preg_match( '/^site:[a-z0-9_\-]{1,20}$/', $id );
        }

        public function account_caps()
        {
            $settings = Better_Messages()->settings;
            $given    = isset( $settings['aiAccountCaps'] ) && is_array( $settings['aiAccountCaps'] ) ? $settings['aiAccountCaps'] : array();
            $caps     = array();

            foreach ( $given as $id => $amount ) {
                if ( self::account_id_valid( (string) $id ) && is_numeric( $amount ) && (float) $amount > 0 ) {
                    $caps[ (string) $id ] = (float) $amount;
                }
            }

            return $caps;
        }

        public function account_cap( $id )
        {
            $caps = $this->account_caps();

            return isset( $caps[ (string) $id ] ) ? $caps[ (string) $id ] : 0.0;
        }

        public function bot_account( $bot_id )
        {
            $settings = Better_Messages()->ai->get_bot_settings( (int) $bot_id );
            $provider = isset( $settings['provider'] ) ? (string) $settings['provider'] : '';

            if ( '' === $provider ) {
                return null;
            }

            $on = Better_Messages()->ai->answered_on( (int) $bot_id, $provider );

            if ( 'own' === $on ) {
                return null;
            }

            return array(
                'id'       => '' === $on ? 'site:' . $provider : $on,
                'provider' => $provider,
                'account'  => $on,
            );
        }

        public function account_name( $id, $provider )
        {
            return $this->provider_name( $provider );
        }

        private function provider_name( $provider )
        {
            $names   = array( 'openai' => 'OpenAI', 'anthropic' => 'Anthropic', 'gemini' => 'Google Gemini' );
            $presets = class_exists( 'Better_Messages_AI_Provider_Factory' ) ? Better_Messages_AI_Provider_Factory::presets() : array();

            if ( isset( $names[ $provider ] ) ) {
                return $names[ $provider ];
            }

            return isset( $presets[ $provider ]['name'] ) ? (string) $presets[ $provider ]['name'] : (string) $provider;
        }

        public function month_start()
        {
            $now   = new DateTime( 'now', wp_timezone() );
            $start = new DateTime( $now->format( 'Y-m-01 00:00:00' ), wp_timezone() );

            return (int) $start->getTimestamp() * 10000;
        }

        public function month_name()
        {
            return wp_date( 'F Y' );
        }

        public function spent( $bot_id = 0 )
        {
            global $wpdb;

            $bot_id = (int) $bot_id;

            if ( isset( $this->spent[ $bot_id ] ) ) {
                return $this->spent[ $bot_id ];
            }

            if ( ! Better_Messages()->ai->usage_has_costs() ) {
                return $this->spent[ $bot_id ] = 0.0;
            }

            $table = bm_get_table( 'ai_usage' );
            $where = $bot_id > 0
                ? $wpdb->prepare( '`bot_id` = %d AND `created_at` >= %d', $bot_id, $this->month_start() )
                : $wpdb->prepare( '`created_at` >= %d', $this->month_start() );

            return $this->spent[ $bot_id ] = (float) $wpdb->get_var( "SELECT COALESCE(SUM(`cost`), 0) FROM `{$table}` WHERE {$where}" );
        }

        public function spent_on_account( $provider, $account )
        {
            global $wpdb;

            if ( ! Better_Messages()->ai->usage_has_costs() ) {
                return 0.0;
            }

            $table = bm_get_table( 'ai_usage' );
            $key   = (string) $provider . '|' . (string) $account;

            if ( isset( $this->spent[ $key ] ) ) {
                return $this->spent[ $key ];
            }

            return $this->spent[ $key ] = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(`cost`), 0) FROM `{$table}` WHERE `provider` = %s AND `account` = %s AND `created_at` >= %d",
                (string) $provider,
                (string) $account,
                $this->month_start()
            ) );
        }

        public function forget()
        {
            $this->spent = array();
        }

        public function reached( $bot_id )
        {
            $cap = $this->bot_cap( $bot_id );

            if ( $cap > 0 && $this->spent( $bot_id ) >= $cap ) {
                return array( 'scope' => 'bot', 'cap' => $cap, 'spent' => $this->spent( $bot_id ) );
            }

            $account = $this->bot_account( $bot_id );
            $cap     = $account ? $this->account_cap( $account['id'] ) : 0.0;

            if ( $cap > 0 ) {
                $spent = $this->spent_on_account( $account['provider'], $account['account'] );

                if ( $spent >= $cap ) {
                    return array( 'scope' => 'account', 'cap' => $cap, 'spent' => $spent, 'account' => $account['id'], 'name' => $this->account_name( $account['id'], $account['provider'] ) );
                }
            }

            $cap = $this->site_cap();

            if ( $cap > 0 && $this->spent() >= $cap ) {
                return array( 'scope' => 'site', 'cap' => $cap, 'spent' => $this->spent() );
            }

            return null;
        }

        public function warning_at()
        {
            $at = (float) apply_filters( 'better_messages_ai_spending_warning_at', 0.8 );

            return $at > 0 && $at < 1 ? $at : 0.8;
        }

        public function maybe_warn( $bot_id, $provider, $account )
        {
            $failures = isset( Better_Messages()->ai->failures ) ? Better_Messages()->ai->failures : null;

            if ( ! $failures || empty( $failures->emails() ) ) {
                return;
            }

            $bot_id = (int) $bot_id;
            $limits = array();

            if ( $bot_id > 0 && $this->bot_cap( $bot_id ) > 0 ) {
                $limits[] = array( 'key' => 'bot-' . $bot_id, 'cap' => $this->bot_cap( $bot_id ), 'spent' => $this->spent( $bot_id ), 'what' => sprintf( _x( 'the AI chat bot "%s"', 'AI spending email', 'bp-better-messages' ), get_the_title( $bot_id ) ) );
            }

            if ( 'own' !== (string) $account && '' !== (string) $provider ) {
                $id  = '' === (string) $account ? 'site:' . $provider : (string) $account;
                $cap = $this->account_cap( $id );

                if ( $cap > 0 ) {
                    $limits[] = array( 'key' => 'account-' . $id, 'cap' => $cap, 'spent' => $this->spent_on_account( $provider, (string) $account ), 'what' => sprintf( _x( 'the API key %s', 'AI spending email', 'bp-better-messages' ), $this->account_name( $id, $provider ) ) );
                }
            }

            if ( $this->site_cap() > 0 ) {
                $limits[] = array( 'key' => 'site', 'cap' => $this->site_cap(), 'spent' => $this->spent(), 'what' => _x( 'all AI chat bots of the site', 'AI spending email', 'bp-better-messages' ) );
            }

            foreach ( $limits as $limit ) {
                if ( $limit['spent'] < $limit['cap'] * $this->warning_at() || $limit['spent'] >= $limit['cap'] ) {
                    continue;
                }

                if ( ! Better_Messages()->functions->claim_transient( 'bm_ai_spend_warn_' . md5( $limit['key'] ) . '_' . wp_date( 'Y-m' ), 32 * DAY_IN_SECONDS ) ) {
                    continue;
                }

                $this->send_warning( $failures->emails(), $limit );
            }
        }

        private function send_warning( array $emails, array $limit )
        {
            $site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
            $percent = (int) floor( $limit['spent'] / $limit['cap'] * 100 );
            $subject = sprintf( _x( '[%1$s] AI spending is at %2$d%% of a monthly limit', 'AI spending email', 'bp-better-messages' ), $site, $percent );

            $lines = array(
                sprintf( _x( 'The AI spending of %1$s this month is %2$s of its limit of %3$s.', 'AI spending email', 'bp-better-messages' ), $limit['what'], $this->dollars( $limit['spent'] ), $this->dollars( $limit['cap'] ) ),
                _x( 'Once the limit is reached, what it covers stops until the end of the month, or until you raise the limit.', 'AI spending email', 'bp-better-messages' ),
                '',
                sprintf( _x( 'Spending limits: %s', 'AI failure email', 'bp-better-messages' ), admin_url( 'admin.php?page=better-messages#/integrations/openai' ) ),
                '',
                _x( 'No more emails are sent about this limit this month until it is reached.', 'AI spending email', 'bp-better-messages' ),
            );

            $subject = apply_filters( 'better_messages_ai_spending_warning_subject', $subject, $limit );
            $body    = apply_filters( 'better_messages_ai_spending_warning_body', implode( "\n", $lines ), $limit );

            if ( isset( Better_Messages()->moderation ) && method_exists( Better_Messages()->moderation, 'send_plain_email' ) ) {
                Better_Messages()->moderation->send_plain_email( $emails, $subject, $body );
            } else {
                foreach ( $emails as $email ) {
                    wp_mail( $email, $subject, $body );
                }
            }
        }

        public function transcription_reached( $bot_id = 0 )
        {
            $bot_id = (int) $bot_id;
            $cap    = $bot_id > 0 ? $this->bot_cap( $bot_id ) : 0.0;

            if ( $cap > 0 && $this->spent( $bot_id ) >= $cap ) {
                return array( 'scope' => 'bot', 'cap' => $cap, 'spent' => $this->spent( $bot_id ) );
            }

            $cap = $this->account_cap( 'site:openai' );

            if ( $cap > 0 ) {
                $spent = $this->spent_on_account( 'openai', '' );

                if ( $spent >= $cap ) {
                    return array( 'scope' => 'account', 'cap' => $cap, 'spent' => $spent, 'account' => 'site:openai', 'name' => $this->account_name( 'site:openai', 'openai' ) );
                }
            }

            $cap = $this->site_cap();

            if ( $cap > 0 && $this->spent() >= $cap ) {
                return array( 'scope' => 'site', 'cap' => $cap, 'spent' => $this->spent() );
            }

            return null;
        }

        public function transcription_refusal( $bot_id = 0 )
        {
            $reached = $this->transcription_reached( $bot_id );

            if ( ! $reached ) {
                return null;
            }

            return new WP_Error( 'bm_ai_cap_reached', _x( 'The voice message cannot be transcribed right now: the monthly AI spending limit is reached.', 'Rest API Error', 'bp-better-messages' ), array( 'status' => 429, 'kind' => self::KIND, 'reason' => $this->reason( $reached ) ) );
        }

        public function refusal( $bot_id )
        {
            $reached = $this->reached( $bot_id );

            if ( ! $reached ) {
                return null;
            }

            return new WP_Error( 'bm_ai_cap_reached', $this->words(), array( 'status' => 429, 'kind' => self::KIND, 'reason' => $this->reason( $reached ) ) );
        }

        public function words()
        {
            return _x( 'This bot cannot answer right now: it has reached its limit for this month.', 'AI answer', 'bp-better-messages' );
        }

        public function reason( array $reached )
        {
            if ( 'account' === $reached['scope'] ) {
                return sprintf( _x( 'The bots spent %1$s of the limit of %2$s of the account %3$s this month', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), $this->dollars( $reached['spent'] ), $this->dollars( $reached['cap'] ), $reached['name'] );
            }

            return 'bot' === $reached['scope']
                ? sprintf( _x( 'The bot spent %1$s of its limit of %2$s this month', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), $this->dollars( $reached['spent'] ), $this->dollars( $reached['cap'] ) )
                : sprintf( _x( 'The bots spent %1$s of the site limit of %2$s this month', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), $this->dollars( $reached['spent'] ), $this->dollars( $reached['cap'] ) );
        }

        public function dollars( $amount )
        {
            $amount = (float) $amount;

            if ( $amount >= 0.01 || 0.0 === $amount ) {
                return '$' . number_format( $amount, 2 );
            }

            return '$' . rtrim( rtrim( number_format( $amount, 6 ), '0' ), '.' );
        }

        public function by_provider()
        {
            global $wpdb;

            if ( ! Better_Messages()->ai->usage_has_costs() ) {
                return array();
            }

            $table = bm_get_table( 'ai_usage' );
            $rows  = $wpdb->get_results( $wpdb->prepare(
                "SELECT `provider`, SUM(CASE WHEN `is_summary` = " . self::TRANSCRIPTION . " THEN 0 ELSE 1 END) AS `answers`, SUM(CASE WHEN `is_summary` = " . self::TRANSCRIPTION . " THEN 1 ELSE 0 END) AS `transcriptions`, COALESCE(SUM(`cost`), 0) AS `cost`, SUM(CASE WHEN `cost` IS NULL THEN 1 ELSE 0 END) AS `unpriced` FROM `{$table}` WHERE `created_at` >= %d GROUP BY `provider` ORDER BY `cost` DESC, `answers` DESC",
                $this->month_start()
            ) );

            $out     = array();
            $ai      = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;
            $presets = class_exists( 'Better_Messages_AI_Provider_Factory' ) ? Better_Messages_AI_Provider_Factory::presets() : array();
            $names   = array( 'openai' => 'OpenAI', 'anthropic' => 'Anthropic (Claude)', 'gemini' => 'Google Gemini' );

            foreach ( (array) $rows as $row ) {
                $id = (string) $row->provider;

                $out[] = array(
                    'name'     => isset( $names[ $id ] ) ? $names[ $id ] : ( isset( $presets[ $id ]['name'] ) ? (string) $presets[ $id ]['name'] : $id ),
                    'logo'     => $ai && method_exists( $ai, 'logo' ) && '' !== $id ? (string) $ai->logo( $id ) : '',
                    'provider' => (string) $row->provider,
                    'answers'  => (int) $row->answers,
                    'voice'    => (int) $row->transcriptions,
                    'cost'     => round( (float) $row->cost, 6 ),
                    'unpriced' => (int) $row->unpriced,
                );
            }

            return $out;
        }

        public function account_limits()
        {
            $ai = function_exists( 'wordplus_ai' ) ? wordplus_ai() : null;

            if ( ! $ai ) {
                return array();
            }

            $providers = (array) $ai->keys()->providers();
            if ( method_exists( $ai, 'endpoints' ) ) {
                $providers = array_merge( $providers, (array) $ai->endpoints()->ready() );
            }

            $out = array();

            foreach ( array_values( array_unique( array_map( 'strval', $providers ) ) ) as $provider ) {
                $out[] = array(
                    'id'       => 'site:' . $provider,
                    'provider' => $provider,
                    'name'     => $this->provider_name( $provider ),
                    'logo'     => method_exists( $ai, 'logo' ) ? (string) $ai->logo( $provider ) : '',
                    'spent'    => round( $this->spent_on_account( $provider, '' ), 6 ),
                    'cap'      => $this->account_cap( 'site:' . $provider ),
                );
            }

            return $out;
        }

        public function bot_state( $bot_id )
        {
            return array(
                'month' => $this->month_name(),
                'spent' => round( $this->spent( $bot_id ), 6 ),
                'cap'   => $this->bot_cap( $bot_id ),
            );
        }

        public function state()
        {
            return array(
                'month'      => $this->month_name(),
                'siteCap'    => $this->site_cap(),
                'siteSpent'  => round( $this->spent(), 6 ),
                'byProvider' => $this->by_provider(),
                'accounts'   => $this->account_limits(),
                'counted'    => Better_Messages()->ai->usage_has_costs(),
            );
        }

        public function rest_api_init()
        {
            register_rest_route( 'better-messages/v1/admin/ai', '/spending', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_state' ),
                'permission_callback' => array( Better_Messages()->ai, 'user_is_admin' ),
                'args'                => array(
                    'bot' => array( 'type' => 'integer', 'default' => 0 ),
                ),
            ) );
        }

        public function rest_state( WP_REST_Request $request )
        {
            $bot_id = (int) $request->get_param( 'bot' );

            $state = $this->state();

            if ( $bot_id > 0 ) {
                $state['bot'] = $this->bot_state( $bot_id );
            }

            return $state;
        }
    }
}
