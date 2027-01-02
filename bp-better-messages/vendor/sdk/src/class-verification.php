<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Verification' ) ) {
    final class WordPlus_SDK_Verification
    {
        const API = 5;

        const DETAILS = array( 'name', 'born', 'nationality', 'country', 'address', 'document', 'number', 'pictures' );

        const DOCUMENTS = array(
            'passport'              => 'passport',
            'identity card'         => 'id_card',
            'id card'               => 'id_card',
            'driver license'        => 'driving_license',
            'drivers license'       => 'driving_license',
            'driving license'       => 'driving_license',
            'residence permit'      => 'residence_permit',
            'health insurance card' => 'health_card',
            'visa'                  => 'visa',
        );

        const TEST_MODES = array( 'off', 'admins', 'everyone' );

        const FRONT = 'wordplus-verification';

        const CODE_TTL = 1800;

        const CODE_TRIES = 5;

        const RESEND_AFTER = 60;

        const KINDS = array( 'identity', 'age' );

        const OPTION = 'wordplus_verification';

        const MONTH_OPTION = 'wordplus_verification_month';

        const LOG_OPTION = 'wordplus_verification_log';

        const CHECK_TTL = WEEK_IN_SECONDS;

        const REUSE_FOR = HOUR_IN_SECONDS;

        const PER_ADDRESS = 10;

        const LABEL = 'wordplus-sdk-verification';

        const ADMIN = 'wordplus-verification-admin';

        private $sdk;

        private $settings = null;

        private $providers = null;

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return self::API;
        }

        private function key( $subject )
        {
            return 'wordplus_verify_' . md5( (string) $subject );
        }

        private function hash( $subject, $code )
        {
            return hash_hmac( 'sha256', $subject . '|' . preg_replace( '/\D/', '', (string) $code ), wp_salt( 'nonce' ) );
        }

        public function code( $subject, $digits = 6, $ttl = 0 )
        {
            $digits = max( 4, min( 10, (int) $digits ) );
            $ttl    = (int) $ttl > 0 ? min( DAY_IN_SECONDS, (int) $ttl ) : self::CODE_TTL;
            $code   = str_pad( (string) random_int( 0, (int) pow( 10, $digits ) - 1 ), $digits, '0', STR_PAD_LEFT );

            set_transient( $this->key( $subject ), array(
                'hash'    => $this->hash( $subject, $code ),
                'tries'   => 0,
                'at'      => time(),
                'expires' => time() + $ttl,
            ), $ttl );

            return $code;
        }

        public function check_code( $subject, $code, $tries = 0 )
        {
            $saved = get_transient( $this->key( $subject ) );
            $most  = (int) $tries > 0 ? (int) $tries : self::CODE_TRIES;

            if ( ! is_array( $saved ) || (int) $saved['expires'] < time() ) {
                return new WP_Error( 'code_none', __( 'That code has expired. Ask for a new one.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( (int) $saved['tries'] >= $most ) {
                return new WP_Error( 'code_spent', __( 'Too many wrong codes. Ask for a new one.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( ! hash_equals( (string) $saved['hash'], $this->hash( $subject, $code ) ) ) {
                $saved['tries'] = (int) $saved['tries'] + 1;
                set_transient( $this->key( $subject ), $saved, max( 1, (int) $saved['expires'] - time() ) );

                return new WP_Error( 'code_wrong', __( 'That code isn’t right. Check the email and try again.', 'wordplus-sdk' ), array( 'status' => 400, 'left' => $most - (int) $saved['tries'] ) );
            }

            $this->forget_code( $subject );

            return true;
        }

        public function code_sent_at( $subject )
        {
            $saved = get_transient( $this->key( $subject ) );

            return is_array( $saved ) ? (int) $saved['at'] : 0;
        }

        public function can_resend( $subject )
        {
            return time() - $this->code_sent_at( $subject ) >= self::RESEND_AFTER;
        }

        public function forget_code( $subject )
        {
            delete_transient( $this->key( $subject ) );
        }

        public function providers()
        {
            if ( null === $this->providers ) {
                require_once __DIR__ . '/verification/class-verification-provider.php';
                require_once __DIR__ . '/verification/class-verification-didit.php';
                require_once __DIR__ . '/verification/class-verification-stripe.php';

                $providers = (array) apply_filters( 'wordplus_verification_providers', array(
                    'didit'  => new WordPlus_SDK_Verification_Didit(),
                    'stripe' => new WordPlus_SDK_Verification_Stripe(),
                ) );

                $this->providers = array();
                foreach ( $providers as $id => $provider ) {
                    if ( $provider instanceof WordPlus_SDK_Verification_Provider && preg_match( '/^[a-z0-9_-]{1,40}$/', (string) $id ) ) {
                        $this->providers[ (string) $id ] = $provider;
                    }
                }
            }

            return $this->providers;
        }

        private function stored()
        {
            $saved = get_option( self::OPTION, array() );
            return is_array( $saved ) ? $saved : array();
        }

        private function stored_for_save()
        {
            $saved = method_exists( 'WordPlus_SDK', 'stored_option' ) ? WordPlus_SDK::stored_option( self::OPTION, array() ) : get_option( self::OPTION, array() );

            return is_wp_error( $saved ) || is_array( $saved ) ? $saved : array();
        }

        public function settings()
        {
            if ( null === $this->settings ) {
                $this->settings = self::shape( $this->stored() );
            }

            return $this->settings;
        }

        private static function shape( array $saved )
        {
            $test = (string) ( $saved['test'] ?? 'off' );

            return array(
                'providers' => (array) ( $saved['providers'] ?? array() ),
                'kinds'     => array_merge( array_fill_keys( self::KINDS, 'off' ), (array) ( $saved['kinds'] ?? array() ) ),
                'test'      => in_array( $test, self::TEST_MODES, true ) ? $test : 'off',
                'age'       => max( 1, (int) ( $saved['age'] ?? 18 ) ),
                'cap'       => max( 0, (int) ( $saved['cap'] ?? 0 ) ),
                'tries'     => max( 1, (int) ( $saved['tries'] ?? 3 ) ),
            );
        }

        public function panel_state()
        {
            $saved = $this->stored_for_save();

            if ( is_wp_error( $saved ) ) {
                return WordPlus_SDK::unread_error( true );
            }

            $this->settings = self::shape( $saved );

            return $this->present();
        }

        private function provider_settings( $id, $test = false )
        {
            $live     = (array) ( $this->settings()['providers'][ $id ] ?? array() );
            $values   = $test ? (array) ( $live['test'] ?? array() ) : array_diff_key( $live, array( 'test' => true ) );
            $provider = $this->providers()[ $id ] ?? null;

            if ( $provider ) {
                foreach ( $provider->fields() as $name => $field ) {
                    if ( 'secret' === ( $field['type'] ?? '' ) && '' !== (string) ( $values[ $name ] ?? '' ) ) {
                        $values[ $name ] = self::open( (string) $values[ $name ] );
                    }
                }
            }

            return $values;
        }

        public function test_mode()
        {
            return (string) $this->settings()['test'];
        }

        public function testing()
        {
            $mode = $this->test_mode();

            return 'everyone' === $mode || ( 'admins' === $mode && current_user_can( 'manage_options' ) );
        }

        public function provider_for( $kind, $test = null )
        {
            $test     = null === $test ? $this->testing() : (bool) $test;
            $id       = (string) ( $this->settings()['kinds'][ $kind ] ?? 'off' );
            $provider = $this->providers()[ $id ] ?? null;

            return $provider && in_array( $kind, $provider->kinds(), true ) && $provider->ready( $this->provider_settings( $id, $test ), $kind ) ? array( $id, $provider ) : null;
        }

        public function available( $kind )
        {
            return null !== $this->provider_for( $kind );
        }

        public function age()
        {
            return (int) $this->settings()['age'];
        }

        public function in_use()
        {
            $used = array();

            foreach ( self::KINDS as $kind ) {
                $found = $this->provider_for( $kind, false ) ?: ( 'off' !== $this->test_mode() ? $this->provider_for( $kind, true ) : null );
                if ( $found ) {
                    $used[ $found[0] ] = array( 'label' => $found[1]->label(), 'privacy' => $found[1]->privacy() );
                }
            }

            return $used;
        }

        public function webhook_url( $id, $test = false )
        {
            return rest_url( 'wordplus/v1/verification/' . $id . ( $test ? '/test' : '' ) );
        }

        private function present_fields( $id, WordPlus_SDK_Verification_Provider $provider, $test )
        {
            $stored = (array) ( $this->settings()['providers'][ $id ] ?? array() );
            $stored = $test ? (array) ( $stored['test'] ?? array() ) : $stored;
            $values = $this->provider_settings( $id, $test );
            $fields = array();

            foreach ( $provider->fields() as $name => $field ) {
                $value = (string) ( $values[ $name ] ?? '' );
                if ( 'secret' === ( $field['type'] ?? '' ) ) {
                    $value = method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing()
                        ? WordPlus_SDK_Seal::mask( (string) ( $stored[ $name ] ?? '' ), $value )
                        : ( '' === $value ? '' : '••••' . ( strlen( $value ) > 8 ? substr( $value, -4 ) : '' ) );
                }
                $fields[] = array_merge( $field, array( 'name' => $name, 'value' => $value ) );
            }

            return $fields;
        }

        public function present()
        {
            $settings  = $this->settings();
            $providers = array();

            foreach ( $this->providers() as $id => $provider ) {
                $providers[] = array(
                    'id'           => $id,
                    'label'        => $provider->label(),
                    'about'        => $provider->about(),
                    'test_about'   => $provider->test_about(),
                    'privacy'      => $provider->privacy(),
                    'kinds'        => $provider->kinds(),
                    'fields'       => $this->present_fields( $id, $provider, false ),
                    'ready'        => $provider->ready( $this->provider_settings( $id ) ),
                    'webhook'      => $this->webhook_url( $id ),
                    'test_fields'  => $this->present_fields( $id, $provider, true ),
                    'test_ready'   => $provider->ready( $this->provider_settings( $id, true ) ),
                    'test_webhook' => $this->webhook_url( $id, true ),
                );
            }

            $month = $this->month();

            return array(
                'providers' => $providers,
                'kinds'     => (object) $settings['kinds'],
                'test'      => $settings['test'],
                'age'       => $settings['age'],
                'cap'       => $settings['cap'],
                'tries'     => $settings['tries'],
                'month'     => array( 'count' => (int) $month['count'], 'capped' => $settings['cap'] > 0 && $month['count'] >= $settings['cap'] ),
            ) + WordPlus_SDK::service_log( self::LOG_OPTION )->present( (bool) array_filter( $providers, function ( $provider ) {
                return $provider['ready'];
            } ) );
        }

        private static function merge_fields( WordPlus_SDK_Verification_Provider $provider, array $stored, array $values )
        {
            foreach ( $provider->fields() as $name => $field ) {
                if ( ! array_key_exists( $name, $values ) ) {
                    continue;
                }
                $value = sanitize_text_field( (string) $values[ $name ] );
                if ( 'secret' === ( $field['type'] ?? '' ) ) {
                    if ( ( '' === $value && empty( $values[ $name . '_clear' ] ) ) || 0 === strpos( $value, '••••' ) ) {
                        continue;
                    }
                    $sealed = '' === $value ? '' : self::seal( $value );

                    if ( '' !== $value && '' === $sealed ) {
                        return WordPlus_SDK::unread_error();
                    }

                    $value = $sealed;
                }
                $stored[ $name ] = $value;
            }

            return $stored;
        }

        public function save( $changes )
        {
            $saved = $this->stored_for_save();

            if ( is_wp_error( $saved ) ) {
                return WordPlus_SDK::unread_error();
            }

            foreach ( array( 'providers' => false, 'test_providers' => true ) as $key => $test ) {
                foreach ( (array) ( $changes[ $key ] ?? array() ) as $id => $values ) {
                    $provider = $this->providers()[ $id ] ?? null;
                    if ( ! $provider || ! is_array( $values ) ) {
                        continue;
                    }

                    $live   = (array) ( $saved['providers'][ $id ] ?? array() );
                    $merged = self::merge_fields( $provider, $test ? (array) ( $live['test'] ?? array() ) : $live, $values );

                    if ( is_wp_error( $merged ) ) {
                        return $merged;
                    }

                    if ( $test ) {
                        $live['test'] = $merged;
                        $merged       = $live;
                    }

                    $saved['providers'][ $id ] = $merged;
                }
            }

            if ( isset( $changes['test'] ) && in_array( $changes['test'], self::TEST_MODES, true ) ) {
                $saved['test'] = (string) $changes['test'];
            }

            foreach ( (array) ( $changes['kinds'] ?? array() ) as $kind => $choice ) {
                if ( in_array( $kind, self::KINDS, true ) && ( 'off' === $choice || isset( $this->providers()[ $choice ] ) ) ) {
                    $saved['kinds'][ $kind ] = (string) $choice;
                }
            }

            $used = array_values( array_merge( array_fill_keys( self::KINDS, 'off' ), (array) ( $saved['kinds'] ?? array() ) ) );

            foreach ( (array) ( $changes['clear_kept'] ?? array() ) as $clear ) {
                $clear = sanitize_key( (string) $clear );

                if ( '' !== $clear && ! in_array( $clear, $used, true ) ) {
                    unset( $saved['providers'][ $clear ] );
                }
            }

            foreach ( array( 'age' => array( 13, 99 ), 'cap' => array( 0, 1000000 ), 'tries' => array( 1, 10 ) ) as $key => $range ) {
                if ( isset( $changes[ $key ] ) ) {
                    $saved[ $key ] = max( $range[0], min( $range[1], (int) $changes[ $key ] ) );
                }
            }

            update_option( self::OPTION, $saved, false );
            $this->settings = null;

            return $this->present();
        }

        private function check_key( $id )
        {
            return 'wordplus_verify_check_' . $id;
        }

        private function open_key( $plugin, $subject, $kind, $test = false )
        {
            return 'wordplus_verify_open_' . md5( $plugin . '|' . $subject . '|' . $kind . ( $test ? '|test' : '' ) );
        }

        private function reference_key( $provider, $reference )
        {
            return 'wordplus_verify_ref_' . md5( $provider . '|' . $reference );
        }

        private function month( $sure = false )
        {
            $month = $sure && method_exists( 'WordPlus_SDK', 'known_option' ) ? WordPlus_SDK::known_option( self::MONTH_OPTION, array() ) : get_option( self::MONTH_OPTION, array() );
            $now   = gmdate( 'Y-m' );

            if ( is_wp_error( $month ) ) {
                return $month;
            }

            return is_array( $month ) && ( $month['month'] ?? '' ) === $now ? $month + array( 'count' => 0, 'told' => 0 ) : array( 'month' => $now, 'count' => 0, 'told' => 0 );
        }

        private function count_started()
        {
            $month = $this->month( true );

            if ( is_wp_error( $month ) ) {
                return;
            }

            ++$month['count'];
            $cap = (int) $this->settings()['cap'];

            if ( $cap > 0 && $month['count'] >= $cap && ! $month['told'] ) {
                $month['told'] = 1;
                wp_mail(
                    (string) get_option( 'admin_email' ),
                    /* translators: %s: the site's name */
                    sprintf( __( '[%s] Identity checks stopped for this month', 'wordplus-sdk' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
                    /* translators: %d: the monthly number of checks */
                    sprintf( __( 'Your site started its %d identity and age checks for this month, the cap you set, so no more start until next month. Change the cap in the verification settings.', 'wordplus-sdk' ), $cap )
                );
            }

            update_option( self::MONTH_OPTION, $month, false );
        }

        private function address()
        {
            return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        }

        public function start( $plugin, $subject, $kind, $return_url )
        {
            $plugin  = (string) $plugin;
            $subject = (string) $subject;
            $test    = $this->testing();
            $found   = $this->provider_for( $kind, $test );

            if ( ! $found ) {
                return new WP_Error( 'verification_off', __( 'This check isn’t set up on this site.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $open = $this->open_check( $plugin, $subject, $kind, false, $test );

            if ( $open && 'pending' === $open['state'] && time() - (int) $open['created'] < self::REUSE_FOR && '' !== (string) ( $open['url'] ?? '' ) && $open['provider'] === $found[0] ) {
                return $this->started( $open, $found[1]->embed( $open, $this->provider_settings( $open['provider'], $test ) ) );
            }

            $settings  = $this->settings();
            $tries_key = 'wordplus_verify_tries_' . md5( $plugin . '|' . $subject . '|' . $kind );
            $tries     = (int) get_transient( $tries_key );
            $by_ip     = 'wordplus_verify_ip_' . md5( $this->address() );
            $from_ip   = (int) get_transient( $by_ip );

            if ( ! $test && ( $tries >= (int) $settings['tries'] || $from_ip >= (int) apply_filters( 'wordplus_verification_per_address', self::PER_ADDRESS ) ) ) {
                return new WP_Error( 'verification_tries', __( 'That’s enough tries for today. Try again tomorrow.', 'wordplus-sdk' ), array( 'status' => 429 ) );
            }

            $month = ! $test && $settings['cap'] > 0 ? $this->month( true ) : null;

            if ( null !== $month && ( is_wp_error( $month ) || $month['count'] >= $settings['cap'] ) ) {
                return new WP_Error( 'verification_cap', __( 'Checks can’t start right now. Try again later.', 'wordplus-sdk' ), array( 'status' => 503 ) );
            }

            list( $provider_id, $provider ) = $found;

            $check = array(
                'id'       => strtolower( wp_generate_password( 20, false ) ),
                'plugin'   => $plugin,
                'subject'  => $subject,
                'kind'     => $kind,
                'provider' => $provider_id,
                'state'    => 'pending',
                'passed'   => false,
                'test'     => $test,
                'created'  => time(),
                'asked'    => time(),
            );

            $started = $provider->start( $kind, $check, $return_url, $this->provider_settings( $provider_id, $test ), $this->age() );

            $log = WordPlus_SDK::service_log( self::LOG_OPTION );

            if ( is_wp_error( $started ) ) {
                if ( ! method_exists( $log, 'heard' ) ) {
                    $log->failed( $started->get_error_code(), $started->get_error_message(), array( 'provider' => (string) $provider_id ) );
                } elseif ( in_array( $started->get_error_code(), array( 'verification_unreachable', 'verification_refused' ), true ) ) {
                    $log->heard( $started, $started->get_error_message(), array( 'provider' => (string) $provider_id ) );
                }

                return $started;
            }

            $log->ok( (string) $provider_id );

            $check['reference'] = (string) $started['reference'];
            $check['url']       = (string) $started['url'];
            $check['extra']     = (array) ( $started['extra'] ?? array() );

            set_transient( $this->check_key( $check['id'] ), $check, self::CHECK_TTL );
            set_transient( $this->open_key( $plugin, $subject, $kind, $test ), $check['id'], self::CHECK_TTL );
            set_transient( $this->reference_key( $provider_id, $check['reference'] ), $check['id'], self::CHECK_TTL );

            if ( ! $test ) {
                set_transient( $tries_key, $tries + 1, DAY_IN_SECONDS );
                set_transient( $by_ip, $from_ip + 1, DAY_IN_SECONDS );
                $this->count_started();
            }

            return $this->started( $check, $started['embed'] ?? null );
        }

        private function started( array $check, $embed )
        {
            $answer = array( 'url' => (string) $check['url'], 'check' => (string) $check['id'], 'test' => ! empty( $check['test'] ) );

            $embed = apply_filters( 'wordplus_verification_embed', $embed, $check );

            if ( is_array( $embed ) && ! empty( $embed['type'] ) ) {
                $answer['embed'] = $embed;
            }

            return $answer;
        }

        public function open_check( $plugin, $subject, $kind, $ask = true, $test = false )
        {
            $id    = get_transient( $this->open_key( (string) $plugin, (string) $subject, $kind, (bool) $test ) );
            $check = $id ? get_transient( $this->check_key( $id ) ) : null;

            if ( ! is_array( $check ) || ! empty( $check['test'] ) !== (bool) $test ) {
                return null;
            }

            if ( $ask && 'pending' === $check['state'] && time() - (int) $check['asked'] >= 20 ) {
                $provider       = $this->providers()[ $check['provider'] ] ?? null;
                $check['asked'] = time();
                set_transient( $this->check_key( $check['id'] ), $check, self::CHECK_TTL );

                if ( $provider ) {
                    $result = $provider->result( $check['reference'], $check['kind'], $this->provider_settings( $check['provider'], ! empty( $check['test'] ) ), $this->age() );
                    if ( ! is_wp_error( $result ) && 'pending' !== $result['state'] ) {
                        $check = $this->decide( $check, $result );
                    }
                }
            }

            return $check;
        }

        private function decide( array $check, array $result )
        {
            if ( $check['state'] === $result['state'] ) {
                return $check;
            }

            $check['state']   = (string) $result['state'];
            $check['passed']  = ! empty( $result['passed'] );
            $check['decided'] = time();

            set_transient( $this->check_key( $check['id'] ), $check, self::CHECK_TTL );

            do_action( empty( $check['test'] ) ? 'wordplus_verification_result' : 'wordplus_verification_test_result', $check['plugin'], $check['subject'], $check );

            return $check;
        }

        public function erase_check( array $check )
        {
            $provider = $this->providers()[ (string) ( $check['provider'] ?? '' ) ] ?? null;

            if ( ! $provider || '' === (string) ( $check['reference'] ?? '' ) ) {
                return true;
            }

            delete_transient( $this->reference_key( $check['provider'], $check['reference'] ) );
            if ( ! empty( $check['id'] ) ) {
                delete_transient( $this->check_key( $check['id'] ) );
            }

            return $provider->erase( $check + array( 'extra' => array() ), $this->provider_settings( $check['provider'], ! empty( $check['test'] ) ) );
        }

        public function details( array $check, array $fields = array() )
        {
            $id        = (string) ( $check['provider'] ?? '' );
            $kind      = (string) ( $check['kind'] ?? 'identity' );
            $reference = (string) ( $check['reference'] ?? '' );
            $provider  = $this->providers()[ $id ] ?? null;
            $fields    = $fields ? array_values( array_intersect( self::DETAILS, $fields ) ) : self::DETAILS;

            if ( ! $provider || '' === $reference ) {
                return new WP_Error( 'verification_no_details', __( 'The service this check was made with isn’t on this site any more.', 'wordplus-sdk' ), array( 'status' => 404 ) );
            }

            $settings = $this->provider_settings( $id, ! empty( $check['test'] ) );

            if ( ! $provider->ready( $settings ) ) {
                /* translators: %s: a verification service's name */
                return new WP_Error( 'verification_key', sprintf( __( 'This check was made with %s, whose keys aren’t set on this site any more.', 'wordplus-sdk' ), $provider->label() ), array( 'status' => 400 ) );
            }

            $given = $provider->details( $reference, $kind, $settings, $fields );

            return is_wp_error( $given ) ? $given : self::details_shape( (array) $given, $fields );
        }

        private static function details_shape( array $given, array $fields )
        {
            $text  = function ( $value ) {
                return is_scalar( $value ) ? trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $value ) ) ) : '';
            };
            $date  = function ( $value ) {
                return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
            };
            $lines = function ( $list ) use ( $text ) {
                $out = array();
                foreach ( (array) $list as $one ) {
                    $code = $text( is_array( $one ) ? ( $one['code'] ?? '' ) : '' );
                    $line = $text( is_array( $one ) ? ( $one['text'] ?? '' ) : '' );
                    if ( '' !== $code . $line ) {
                        $out[ $code . '|' . $line ] = array( 'code' => $code, 'text' => $line );
                    }
                }
                return array_values( $out );
            };
            $wants = array_flip( $fields );
            $state = (string) ( $given['state'] ?? '' );
            $out   = array(
                'state'   => in_array( $state, array( 'passed', 'failed', 'review' ), true ) ? $state : 'pending',
                'number'  => $text( $given['number'] ?? '' ),
                'reasons' => $lines( $given['reasons'] ?? array() ),
                'notes'   => $lines( $given['notes'] ?? array() ),
            );

            if ( isset( $wants['name'] ) ) {
                $out['first_name'] = $text( $given['first_name'] ?? '' );
                $out['last_name']  = $text( $given['last_name'] ?? '' );
                $out['name']       = $text( $given['name'] ?? '' ) ?: trim( $out['first_name'] . ' ' . $out['last_name'] );
            }

            if ( isset( $wants['born'] ) ) {
                $out['born'] = $date( $given['born'] ?? '' );
            }

            foreach ( array( 'nationality', 'country' ) as $field ) {
                $code = strtoupper( $text( $given[ $field ] ?? '' ) );
                if ( isset( $wants[ $field ] ) && preg_match( '/^[A-Z]{2,3}$/', $code ) ) {
                    $out[ $field ] = $code;
                }
            }

            if ( isset( $wants['address'] ) ) {
                $out['address'] = $text( $given['address'] ?? '' );
            }

            $paper = (array) ( $given['document'] ?? array() );
            $type  = $text( $paper['type'] ?? '' );
            $known = trim( preg_replace( '/[\s_-]+/', ' ', preg_replace( '/[^a-z\s_-]/', '', strtolower( $type ) ) ) );
            $paper = array_filter( array(
                'type'    => isset( $wants['document'] ) ? ( self::DOCUMENTS[ $known ] ?? $type ) : '',
                'expires' => isset( $wants['document'] ) ? $date( $paper['expires'] ?? '' ) : '',
                'number'  => isset( $wants['number'] ) ? $text( $paper['number'] ?? '' ) : '',
            ) );

            if ( $paper ) {
                $out['document'] = $paper;
            }

            foreach ( isset( $wants['pictures'] ) ? (array) ( $given['pictures'] ?? array() ) : array() as $picture ) {
                $url  = is_array( $picture ) && is_string( $picture['url'] ?? null ) ? esc_url_raw( $picture['url'], array( 'https' ) ) : '';
                $what = is_array( $picture ) ? (string) ( $picture['kind'] ?? '' ) : '';
                if ( 0 === strpos( $url, 'https://' ) && in_array( $what, array( 'front', 'back', 'portrait', 'selfie' ), true ) ) {
                    $out['pictures'][] = array( 'kind' => $what, 'url' => $url );
                }
            }

            return array_filter( $out, function ( $value, $key ) {
                return in_array( $key, array( 'state', 'number', 'reasons', 'notes' ), true ) || '' !== $value;
            }, ARRAY_FILTER_USE_BOTH );
        }

        public function routes()
        {
            register_rest_route( 'wordplus/v1', '/verification/(?P<provider>[a-z0-9_-]+)', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_webhook' ),
                'permission_callback' => array( $this, 'is_signed' ),
            ) );

            register_rest_route( 'wordplus/v1', '/verification/(?P<provider>[a-z0-9_-]+)/test', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_test_webhook' ),
                'permission_callback' => array( $this, 'is_test_signed' ),
            ) );

            register_rest_route( 'wordplus/v1', '/verification', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_settings' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( 'wordplus/v1', '/verification', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_save' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );
        }

        public function is_signed( $request )
        {
            return $this->signed( $request, false );
        }

        public function is_test_signed( $request )
        {
            return $this->signed( $request, true );
        }

        private function signed( $request, $test )
        {
            $id       = (string) $request->get_param( 'provider' );
            $provider = $this->providers()[ $id ] ?? null;

            if ( ! $provider ) {
                return new WP_Error( 'rest_no_route', 'No such service.', array( 'status' => 404 ) );
            }

            return $provider->verify_webhook( $request, $this->provider_settings( $id, $test ) );
        }

        public function rest_webhook( $request )
        {
            return $this->webhook( $request, false );
        }

        public function rest_test_webhook( $request )
        {
            return $this->webhook( $request, true );
        }

        private function webhook( $request, $test )
        {
            $id        = (string) $request->get_param( 'provider' );
            $provider  = $this->providers()[ $id ];
            $reference = $provider->webhook_reference( $request );
            $check_id  = '' !== $reference ? get_transient( $this->reference_key( $id, $reference ) ) : '';
            $check     = $check_id ? get_transient( $this->check_key( $check_id ) ) : null;

            if ( is_array( $check ) && ! empty( $check['test'] ) === $test ) {
                $result = $provider->webhook_decision( $request, $check['kind'], $this->provider_settings( $id, $test ), $this->age() );
                if ( $result ) {
                    $this->decide( $check, $result );
                }
            }

            return rest_ensure_response( array( 'received' => true ) );
        }

        public function can_manage()
        {
            return current_user_can( 'manage_options' );
        }

        public function rest_settings()
        {
            return rest_ensure_response( $this->panel_state() );
        }

        public function rest_save( $request )
        {
            $changes = $request->get_json_params();

            return rest_ensure_response( $this->save( is_array( $changes ) ? $changes : array() ) );
        }

        public function enqueue_admin()
        {
            $handle = self::ADMIN;
            $ui     = function_exists( 'wordplus_sdk_ui_enqueue' ) ? wordplus_sdk_ui_enqueue() : '';

            wp_enqueue_script( $handle, $this->sdk->url( 'verification/verification-admin.min.js' ), $this->sdk->i18n()->deps( self::ADMIN, array_values( array_filter( array( 'wp-element', 'wp-i18n', is_string( $ui ) ? $ui : '' ) ) ) ), $this->sdk->asset_version( 'verification/verification-admin.min.js' ), true );
            wp_enqueue_style( $handle, $this->sdk->url( 'verification/verification-admin.min.css' ), array(), $this->sdk->asset_version( 'verification/verification-admin.min.css' ) );
            $state = $this->panel_state();

            wp_add_inline_script( $handle, 'window.wordplusVerificationData = ' . wp_json_encode( array(
                'rest'  => esc_url_raw( rest_url( 'wordplus/v1/verification' ) ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'state' => is_wp_error( $state ) ? null : $state,
                'error' => is_wp_error( $state ) ? $state->get_error_message() : '',
            ) ) . ';', 'before' );
        }

        public function script()
        {
            if ( ! wp_script_is( self::FRONT, 'registered' ) ) {
                wp_register_script( self::FRONT, $this->sdk->url( 'verification/verification.min.js' ), array(), $this->sdk->asset_version( 'verification/verification.min.js' ), true );
            }

            if ( ! wp_style_is( self::FRONT, 'registered' ) ) {
                wp_register_style( self::FRONT, $this->sdk->url( 'verification/verification.min.css' ), array(), $this->sdk->asset_version( 'verification/verification.min.css' ) );
            }

            return self::FRONT;
        }

        public function enqueue()
        {
            wp_enqueue_script( $this->script() );
            wp_enqueue_style( self::FRONT );
        }

        private static function secret()
        {
            return hash_hmac( 'sha256', self::LABEL, wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' ), true );
        }

        public static function seal( $plain )
        {
            if ( method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing() ) {
                return WordPlus_SDK_Seal::seal( $plain, self::LABEL );
            }

            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce = random_bytes( 24 );

                return 's1:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, self::secret() ) );
            }

            $iv     = random_bytes( 12 );
            $tag    = '';
            $cipher = openssl_encrypt( (string) $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );

            return 'o1:' . base64_encode( $iv . $tag . (string) $cipher );
        }

        public static function open( $sealed )
        {
            if ( method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing() ) {
                return WordPlus_SDK_Seal::open( $sealed, self::LABEL, self::secret() );
            }

            $sealed = (string) $sealed;
            $raw    = base64_decode( (string) substr( $sealed, 3 ), true );

            if ( false === $raw ) {
                return '';
            }

            if ( 0 === strpos( $sealed, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > 24 ) {
                try {
                    $plain = sodium_crypto_secretbox_open( (string) substr( $raw, 24 ), (string) substr( $raw, 0, 24 ), self::secret() );
                } catch ( \Exception $e ) {
                    $plain = false;
                }

                return false === $plain ? '' : (string) $plain;
            }

            if ( 0 === strpos( $sealed, 'o1:' ) && strlen( $raw ) > 28 ) {
                $plain = openssl_decrypt( (string) substr( $raw, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, (string) substr( $raw, 0, 12 ), (string) substr( $raw, 12, 16 ) );

                return false === $plain ? '' : (string) $plain;
            }

            return '';
        }
    }
}
