<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Points' ) ) {
    class Better_Messages_Points
    {
        private $provider = null;

        private $thread_charges = array();

        private $call_costs = false;

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Points();
            }

            return $instance;
        }

        public function __construct()
        {
            require_once __DIR__ . '/provider-interface.php';
            require_once __DIR__ . '/mycred-provider.php';
            require_once __DIR__ . '/gamipress-provider.php';
            require_once __DIR__ . '/external-provider.php';
            require_once __DIR__ . '/ai-replies.php';
            require_once __DIR__ . '/agreements.php';
            require_once __DIR__ . '/reading.php';
            Better_Messages_Points_AI_Replies::register();
            Better_Messages_Points_Agreements::register();
            Better_Messages_Points_Reading::register();

            $this->init_provider();

            if ( $this->provider ) {
                $this->boot();
                return;
            }

            $selected = Better_Messages()->settings['pointsSystem'];
            if ( $selected !== 'none' && ! in_array( $selected, [ 'mycred', 'gamipress' ], true ) && ! did_action( 'init' ) ) {
                add_action( 'init', function () {
                    $this->init_provider();
                    if ( $this->provider ) {
                        $this->boot();
                    }
                }, 0 );
            }
        }

        private function boot()
        {
            $this->balance_hooks();
            add_action( 'better_messages_register_call_usage',      array( $this, 'charge_call_usage' ), 10, 3 );
            if ( $this->provider instanceof Better_Messages_Points_Agreement_Provider ) {
                return;
            }
            add_filter( 'better_messages_can_send_message',       array( $this, 'check_message_balance' ), 10, 4 );
            add_action( 'better_messages_message_sent',           array( $this, 'charge_for_message' ) );
            add_action( 'better_messages_message_sent',           array( $this, 'record_thread_charge' ), 11 );
            add_action( 'bp_better_messages_new_thread_created',  array( $this, 'charge_new_thread_created' ), 10, 2 );
            add_action( 'better_messages_before_new_thread',      array( $this, 'check_new_thread_balance' ), 10, 2 );

            add_filter( 'better_messages_rest_thread_item',       array( $this, 'add_message_charge_to_thread' ), 10, 5 );
            add_filter( 'better_messages_rest_thread_item',       array( $this, 'without_early_copies' ), 10, 3 );

            add_filter( 'better_messages_call_create_custom_error', array( $this, 'check_call_balance' ), 10, 4 );
            add_action( 'better_messages_call_placed',              array( $this, 'keep_call_payer' ) );
        }

        private function balance_hooks()
        {
            add_filter( 'better_messages_thread_self_update_extra',  array( $this, 'add_balance_to_self_update' ), 10, 3 );

            $balanceKeys = [
                'pointsBalanceHeader',
                'pointsBalanceThreadsList',
                'pointsBalanceThreadsListBottom',
                'pointsBalanceUserMenu',
                'pointsBalanceUserMenuPopup',
                'pointsBalanceReplyForm',
            ];
            foreach ( $balanceKeys as $key ) {
                if ( Better_Messages()->settings[ $key ] === '1' ) {
                    add_filter( 'better_messages_rest_response_headers', array( $this, 'add_balance_header' ), 10, 3 );
                    break;
                }
            }
        }

        private function init_provider()
        {
            $selected = Better_Messages()->settings['pointsSystem'];

            if ( $selected === 'none' ) {
                return;
            }

            $providers = self::providers();

            if ( isset( $providers[ $selected ] ) && $providers[ $selected ]->is_available() ) {
                $this->provider = $providers[ $selected ];
            }
        }

        public static function providers()
        {
            $built_in = [
                'mycred'    => new Better_Messages_Points_MyCred(),
                'gamipress' => new Better_Messages_Points_GamiPress(),
            ];

            $added = apply_filters( 'better_messages_points_providers', [] );

            $out = $built_in;
            foreach ( (array) $added as $provider ) {
                if ( ! $provider instanceof Better_Messages_Points_External_Provider ) {
                    continue;
                }
                $id = sanitize_key( (string) $provider->get_provider_id() );
                if ( $id === '' || $id === 'none' || isset( $out[ $id ] ) ) {
                    continue;
                }
                $out[ $id ] = $provider;
            }

            return $out;
        }

        private function auto_detect_provider()
        {
            $mycred_provider = new Better_Messages_Points_MyCred();
            if ( $mycred_provider->is_available() && $this->has_configured_rates( $mycred_provider->get_settings_prefix() ) ) {
                return 'mycred';
            }

            $gamipress_provider = new Better_Messages_Points_GamiPress();
            if ( $gamipress_provider->is_available() && $this->has_configured_rates( $gamipress_provider->get_settings_prefix() ) ) {
                return 'gamipress';
            }

            return 'none';
        }

        private function has_configured_rates( $prefix )
        {
            $keys = [ 'NewMessageCharge', 'NewThreadCharge', 'CallPricing' ];
            foreach ( $keys as $key ) {
                $setting_key = $prefix . $key;
                $values = Better_Messages()->settings[ $setting_key ] ?? [];
                if ( is_array( $values ) ) {
                    foreach ( $values as $role_data ) {
                        if ( isset( $role_data['value'] ) && $role_data['value'] > 0 ) {
                            return true;
                        }
                    }
                }
            }
            return false;
        }

        public function get_provider()
        {
            return $this->provider;
        }

        public function check_message_balance( $allowed, $user_id, $thread_id, $purpose = 'message' )
        {
            if ( ! $this->provider || 'call' === $purpose ) return $allowed;

            if ( $this->is_ai_bot_thread( $thread_id ) ) return $allowed;

            if ( ! $this->is_thread_type_charged( $thread_id, 'NewMessageChargeTypes' ) ) return $allowed;

            $charge_rate = apply_filters(
                'better_messages_points_message_charge_rate',
                $this->provider->get_user_charge_rate( $user_id, $this->provider->setting_key( 'NewMessageCharge' ) ),
                0, $thread_id, $user_id
            );
            $charge_rate = apply_filters( 'better_messages_mycred_message_charge_rate', $charge_rate, 0, $thread_id, $user_id );

            if ( $charge_rate === 0 ) return $allowed;

            $balance = $this->provider->get_user_balance( $user_id );

            if ( $balance < $charge_rate ) {
                $allowed = false;
                global $bp_better_messages_restrict_send_message;
                $bp_better_messages_restrict_send_message['points_restricted'] = Better_Messages()->settings[ $this->provider->setting_key( 'NewMessageChargeMessage' ) ];
            }

            return $allowed;
        }

        public function charge_for_message( $message )
        {
            if ( ! $this->provider ) return;
            if ( isset( $message->points_provider ) && $message->points_provider !== $this->provider->get_provider_id() ) return;

            if ( ! empty( $message->is_call ) ) return;

            if ( trim( $message->message ) === '<!-- BBPM START THREAD -->' ) return;

            if ( $this->is_ai_bot_thread( $message->thread_id ) ) return;

            if ( ! $this->is_thread_type_charged( $message->thread_id, 'NewMessageChargeTypes' ) ) return;

            if ( Better_Messages()->functions->get_message_meta( $message->id, 'points_charged', true ) ) return;

            $user_id = (int) $message->sender_id;

            $charge_rate = apply_filters(
                'better_messages_points_message_charge_rate',
                $this->provider->get_user_charge_rate( $user_id, $this->provider->setting_key( 'NewMessageCharge' ) ),
                $message->id, $message->thread_id, $user_id
            );
            $charge_rate = apply_filters( 'better_messages_mycred_message_charge_rate', $charge_rate, $message->id, $message->thread_id, $user_id );

            if ( $charge_rate === 0 ) return;

            $log_template = Better_Messages()->settings[ $this->provider->setting_key( 'LogNewMessage' ) ];
            $log_entry = str_replace( '{id}', $message->id, $log_template );

            $this->provider->deduct_points( $user_id, $charge_rate, 'better_messages_new_message_' . $message->id, $log_entry );

            Better_Messages()->functions->update_message_meta( $message->id, 'points_charged', (float) $charge_rate );
        }

        public function record_thread_charge( $message )
        {
            $message_id = isset( $message->id ) ? (int) $message->id : 0;

            if ( $message_id > 0 && isset( $this->thread_charges[ $message_id ] ) ) {
                Better_Messages()->functions->update_message_meta( $message_id, 'thread_points_charged', $this->thread_charges[ $message_id ] );
                unset( $this->thread_charges[ $message_id ] );
            }
        }

        public function check_new_thread_balance( &$args, &$errors )
        {
            if ( ! $this->provider ) return;

            $user_id = Better_Messages()->functions->get_current_user_id();

            if ( ! is_array( $args['recipients'] ) ) {
                $args['recipients'] = [ $args['recipients'] ];
            }

            $recipients = Better_Messages()->functions->new_participant_ids( $args['recipients'], [ $user_id ] );
            if ( count( $recipients ) === 1 ) {
                $recipient_id = reset( $recipients );
                if ( $recipient_id < 0 && class_exists( 'Better_Messages_AI' ) && isset( Better_Messages()->ai ) ) {
                    $bot_id = Better_Messages()->ai->get_bot_id_from_user( $recipient_id );
                    if ( $bot_id ) return;
                }
            }

            $thread_rate  = $this->get_new_thread_rate( $user_id );
            $message_rate = empty( $args['content'] ) ? 0 : $this->get_first_message_rate( $user_id );
            if ( $thread_rate <= 0 && $message_rate <= 0 ) return;

            $balance = $this->provider->get_user_balance( $user_id );

            if ( $thread_rate > 0 && $balance < $thread_rate ) {
                $errors['points_restricted'] = Better_Messages()->settings[ $this->provider->setting_key( 'NewThreadChargeMessage' ) ];
            } else if ( $message_rate > 0 && $balance < $thread_rate + $message_rate ) {
                $errors['points_restricted'] = Better_Messages()->settings[ $this->provider->setting_key( 'NewMessageChargeMessage' ) ];
            }
        }

        private function is_new_thread_type_charged( $types_key )
        {
            $allowed_types = Better_Messages()->settings[ $this->provider->setting_key( $types_key ) ] ?? [];
            return in_array( 'thread', $allowed_types, true );
        }

        private function get_new_thread_rate( $user_id )
        {
            if ( ! $this->is_new_thread_type_charged( 'NewThreadChargeTypes' ) ) return 0;

            return $this->provider->get_user_charge_rate( $user_id, $this->provider->setting_key( 'NewThreadCharge' ) );
        }

        private function get_first_message_rate( $user_id )
        {
            if ( ! $this->is_new_thread_type_charged( 'NewMessageChargeTypes' ) ) return 0;

            $charge_rate = apply_filters(
                'better_messages_points_message_charge_rate',
                $this->provider->get_user_charge_rate( $user_id, $this->provider->setting_key( 'NewMessageCharge' ) ),
                0, 0, $user_id
            );
            $charge_rate = apply_filters( 'better_messages_mycred_message_charge_rate', $charge_rate, 0, 0, $user_id );

            return max( 0, (float) $charge_rate );
        }

        public function charge_new_thread_created( $thread_id, $bpbm_last_message_id )
        {
            if ( ! $this->provider ) return;

            if ( $this->is_ai_bot_thread( $thread_id ) ) return;

            if ( ! $this->is_thread_type_charged( $thread_id, 'NewThreadChargeTypes' ) ) return;

            $user_id = Better_Messages()->functions->get_current_user_id();

            $charge_rate = $this->provider->get_user_charge_rate( $user_id, $this->provider->setting_key( 'NewThreadCharge' ) );
            if ( $charge_rate === 0 ) return;

            $log_template = Better_Messages()->settings[ $this->provider->setting_key( 'LogNewThread' ) ];
            $log_entry = str_replace( '{id}', $thread_id, $log_template );

            $this->provider->deduct_points( $user_id, $charge_rate, 'better_messages_new_thread_' . $thread_id, $log_entry );

            if ( (int) $bpbm_last_message_id > 0 ) {
                $this->thread_charges[ (int) $bpbm_last_message_id ] = (float) $charge_rate;
            }
        }

        private function get_call_rate( $provider, $thread_id, $caller_user_id )
        {
            $others = array_diff( Better_Messages()->functions->get_recipients_ids( (int) $thread_id ), [ (int) $caller_user_id ] );
            $target_user_id = count( $others ) === 1 ? (int) reset( $others ) : 0;

            $charge_rate = $provider->get_user_charge_rate( $caller_user_id, $provider->setting_key( 'CallPricing' ) );
            $charge_rate = apply_filters( 'better_messages_points_call_charge_rate', $charge_rate, $thread_id, $caller_user_id, $target_user_id );
            return apply_filters( 'better_messages_mycred_call_charge_rate', $charge_rate, $thread_id, $caller_user_id, $target_user_id );
        }

        private function get_call_payer( $message_id )
        {
            $functions  = Better_Messages()->functions;
            $own        = sanitize_key( (string) $this->provider->get_provider_id() );
            $providers  = [ $own => $this->provider ] + self::providers();
            $point_type = null;
            $counts     = [];

            foreach ( $providers as $id => $provider ) {
                $minutes = (int) $functions->get_message_meta( $message_id, $provider->get_meta_prefix() . '_charged_mins' );
                if ( $minutes > 0 ) $counts[ $id ] = $minutes;
            }

            $paid_minutes = $counts ? max( $counts ) : 0;
            $source       = $functions->get_message_meta( $message_id, 'call_points_source' );

            if ( is_array( $source ) && isset( $source[0], $source[1] ) ) {
                list( $payer, $point_type ) = $source;
            } else if ( ! $counts || isset( $counts[ $own ] ) ) {
                $payer = $own;
            } else {
                $payer = array_search( $paid_minutes, $counts, true );
            }

            $provider = $providers[ $payer ] ?? null;

            if ( ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider || ! $provider->is_available() ) {
                return [ null, $paid_minutes ];
            }

            return [ null === $point_type ? $provider : $provider->for_point_type( $point_type ), $paid_minutes ];
        }

        public function check_call_balance( $error, $thread_id, $caller_user_id, $type )
        {
            $this->call_costs = false;

            if ( ! $this->provider ) return $error;
            if ( ! empty( $error ) ) return $error;

            $charge_rate = $this->get_call_rate( $this->provider, $thread_id, $caller_user_id );

            if ( $charge_rate === 0 ) return $error;

            $balance = $this->provider->get_user_balance( $caller_user_id );

            if ( $balance < $charge_rate ) {
                return Better_Messages()->settings[ $this->provider->setting_key( 'CallPricingStartMessage' ) ];
            }

            $this->call_costs = $charge_rate > 0;

            return $error;
        }

        public function keep_call_payer( $message_id )
        {
            if ( ! $this->provider || ! $this->call_costs ) return;

            $this->call_costs = false;
            Better_Messages()->functions->update_message_meta( $message_id, 'call_points_source', [ sanitize_key( (string) $this->provider->get_provider_id() ), $this->provider->charge_point_type() ] );
        }

        public function charge_call_usage( $message_id, $thread_id, $caller_user_id )
        {
            if ( ! $this->provider ) return;
            if ( $caller_user_id <= 0 || ! Better_Messages()->calls ) return;

            if ( Better_Messages()->functions->get_message_meta( $message_id, 'call_funded' ) ) return;

            $refused = Better_Messages()->functions->with_lock( 'call_charge|' . (int) $message_id, function () use ( $message_id, $thread_id, $caller_user_id ) {
                $reported = function () use ( $message_id ) {
                    wp_cache_delete( (int) $message_id, 'bm_message_meta' );

                    return array( (string) Better_Messages()->functions->get_message_meta( $message_id, 'mins' ), Better_Messages()->calls->call_has_confirmed_traffic( $message_id ) );
                };

                $now = $reported();

                do {
                    $charged = $now;
                    $refused = $this->charge_call_minutes( $message_id, $thread_id, $caller_user_id );
                    $now     = $reported();
                } while ( null === $refused && $now !== $charged );

                return $refused;
            }, 10, true );

            if ( is_array( $refused ) ) {
                rest_send_cors_headers( null );
                wp_send_json( $refused );
            }
        }

        private function charge_call_minutes( $message_id, $thread_id, $caller_user_id )
        {
            list( $provider, $charged_minutes ) = $this->get_call_payer( $message_id );
            if ( ! $provider ) return null;

            $placed_in = (int) Better_Messages()->functions->get_message_meta( $message_id, 'thread_id' );
            if ( $placed_in > 0 ) $thread_id = $placed_in;

            $charge_rate = $this->get_call_rate( $provider, $thread_id, $caller_user_id );
            if ( $charge_rate === 0 ) return null;

            if ( ! Better_Messages()->calls->call_has_confirmed_traffic( $message_id ) ) return null;

            $current_minute = Better_Messages()->functions->get_message_meta( $message_id, 'mins' );
            if ( $current_minute === '' ) return null;

            $current_minute = intval( $current_minute ) + 1;

            if ( $charged_minutes >= $current_minute ) return null;

            $uncharged_minutes = $current_minute - $charged_minutes;
            $to_charge = $charge_rate * $uncharged_minutes;
            $balance = $provider->get_user_balance( $caller_user_id );

            if ( $balance >= $to_charge ) {
                $log_template = Better_Messages()->settings[ $provider->setting_key( 'LogCallUsage' ) ];
                $log_entry = str_replace( '{id}', $message_id, $log_template );

                $taken = (float) $provider->take_points( $caller_user_id, $to_charge, 'better_messages_call_charge_' . $message_id, $log_entry );

                $paid_minutes = $charge_rate > 0 ? (int) floor( $taken / $charge_rate + 1e-9 ) : $uncharged_minutes;

                if ( $taken > 0 ) {
                    Better_Messages()->functions->update_message_meta( $message_id, 'call_points_source', [ sanitize_key( (string) $provider->get_provider_id() ), $provider->charge_point_type() ] );
                    Better_Messages()->functions->update_message_meta( $message_id, $provider->get_meta_prefix() . '_charged_mins', $charged_minutes + min( $paid_minutes, $uncharged_minutes ) );
                    Better_Messages()->functions->update_message_meta( $message_id, 'call_points_charged', (float) Better_Messages()->functions->get_message_meta( $message_id, 'call_points_charged' ) + $taken );
                }

                if ( $paid_minutes >= $uncharged_minutes ) return null;
            }

            return [ 'action' => 'end_call', 'reason' => Better_Messages()->settings[ $provider->setting_key( 'CallPricingEndMessage' ) ] ];
        }

        private function is_thread_type_charged( $thread_id, $types_key )
        {
            $allowed_types = Better_Messages()->settings[ $this->provider->setting_key( $types_key ) ] ?? [];
            $thread_type = Better_Messages()->functions->get_thread_type( (int) $thread_id );
            return in_array( $thread_type, $allowed_types, true );
        }

        private function is_ai_bot_thread( $thread_id )
        {
            $bot_id = Better_Messages()->functions->get_thread_meta( $thread_id, 'ai_bot_thread' );
            return ! empty( $bot_id );
        }

        public function add_balance_header( $headers, $result, $request )
        {
            $user_id = Better_Messages()->functions->get_current_user_id();
            $balance = $user_id > 0 && $this->provider ? $this->provider->get_user_balance( $user_id ) : null;
            if ( null !== $balance ) {
                $headers['X-BM-Points-Balance'] = $balance;
            }
            return $headers;
        }

        public function add_balance_to_self_update( $extra, $thread_id, $user_id )
        {
            $balance = $user_id > 0 && $this->provider ? $this->provider->get_user_balance( $user_id ) : null;
            if ( null !== $balance ) {
                $extra['pointsBalance'] = (int) $balance;
            }
            return $extra;
        }

        public function add_message_charge_to_thread( $thread_item, $thread_id, $type, $personal_data, $current_user_id )
        {
            if ( ! $personal_data || ! $this->provider || $current_user_id <= 0 ) {
                return $thread_item;
            }

            if ( $this->is_ai_bot_thread( $thread_id ) ) return $thread_item;

            $allowed_types = Better_Messages()->settings[ $this->provider->setting_key( 'NewMessageChargeTypes' ) ] ?? [];
            if ( ! in_array( $type, $allowed_types, true ) ) {
                return $thread_item;
            }

            $charge_rate = $this->provider->get_user_charge_rate(
                $current_user_id,
                $this->provider->setting_key( 'NewMessageCharge' )
            );

            $charge_rate = apply_filters( 'better_messages_points_message_charge_rate', $charge_rate, 0, $thread_id, $current_user_id );
            $charge_rate = apply_filters( 'better_messages_mycred_message_charge_rate', $charge_rate, 0, $thread_id, $current_user_id );

            if ( $charge_rate > 0 ) {
                $thread_item['messageCharge'] = $charge_rate;
            }

            return $thread_item;
        }

        public function without_early_copies( $thread_item, $thread_id, $type )
        {
            if ( ! $this->provider || ! isset( $thread_item['permissions'] ) || $this->is_ai_bot_thread( $thread_id ) ) return $thread_item;

            if ( ! in_array( $type, Better_Messages()->settings[ $this->provider->setting_key( 'NewMessageChargeTypes' ) ] ?? [], true ) ) {
                return $thread_item;
            }

            $rates = array_column( (array) ( Better_Messages()->settings[ $this->provider->setting_key( 'NewMessageCharge' ) ] ?? [] ), 'value' );
            if ( max( array_merge( [ 0 ], array_map( 'intval', $rates ) ) ) > 0 || has_filter( 'better_messages_points_message_charge_rate' ) || has_filter( 'better_messages_mycred_message_charge_rate' ) ) {
                $thread_item['permissions']['earlyCopy'] = false;
            }

            return $thread_item;
        }
    }

    function Better_Messages_Points() {
        return Better_Messages_Points::instance();
    }
}
