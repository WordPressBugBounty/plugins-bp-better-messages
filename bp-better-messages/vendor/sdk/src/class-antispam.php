<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Antispam' ) ) {
    final class WordPlus_SDK_Antispam
    {
        const API = 3;

        const MAKERS = array(
            'turnstile'           => array( 'Cloudflare', 'cloudflare-turnstile' ),
            'recaptcha'           => array( 'Google', 'google-recaptcha' ),
            'recaptcha-invisible' => array( 'Google', 'google-recaptcha' ),
            'recaptcha-v3'        => array( 'Google', 'google-recaptcha' ),
            'hcaptcha'            => array( 'hCaptcha', 'hcaptcha' ),
            'friendly'            => array( 'Friendly Captcha', 'friendly-captcha' ),
        );

        const OPTION = 'wordplus_antispam';

        const LOG_OPTION = 'wordplus_antispam_log';

        const NEVER_OPTION = 'wordplus_antispam_never';

        const HANDLE = 'wordplus-antispam';

        const FIELD = 'wplus_captcha';

        const PROOF = 'wplus_captcha_proof';

        const LABEL = 'wordplus-sdk-antispam';

        const ADMIN = 'wordplus-antispam-admin';

        const DIFFICULTY = 50000;

        const MAX_DIFFICULTY = 1000000;

        private $sdk;

        private $providers = null;

        private $settings = null;

        private $verified = array();

        private $wp_login = array();

        private $moved = false;

        const MOVED = array( 'recaptcha' => 'recaptcha-v3', 'turnstile' => 'turnstile', 'hcaptcha' => 'hcaptcha' );

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return self::API;
        }

        public function providers()
        {
            if ( null === $this->providers ) {
                require_once __DIR__ . '/antispam/class-captcha-provider.php';
                require_once __DIR__ . '/antispam/class-captcha-builtin.php';
                require_once __DIR__ . '/antispam/class-captcha-site.php';

                $all = array( new WordPlus_SDK_Antispam_Builtin( $this ), new WordPlus_SDK_Antispam_Site() );

                $all = (array) apply_filters( 'wordplus_antispam_providers', $all, $this );

                $this->providers = array();
                foreach ( $all as $provider ) {
                    if ( $provider instanceof WordPlus_SDK_Antispam_Provider && '' !== $provider->id() ) {
                        $this->providers[ $provider->id() ] = $provider;
                    }
                }

                if ( ! isset( $this->providers['builtin'] ) ) {
                    $this->providers = array( 'builtin' => new WordPlus_SDK_Antispam_Builtin( $this ) ) + $this->providers;
                }
            }

            return $this->providers;
        }

        public function builtin()
        {
            return $this->providers()['builtin'];
        }

        public function provider_for( $situation, $default = 'builtin' )
        {
            $this->move_to_captcha();
            $chosen = $this->settings()['situations'][ $situation ] ?? $default;

            if ( 'off' === $chosen ) {
                return 'off';
            }

            if ( isset( self::MOVED[ $chosen ] ) ) {
                $chosen = 'site';
            }

            return isset( $this->providers()[ $chosen ] ) ? $chosen : 'builtin';
        }

        public function move_to_captcha()
        {
            if ( $this->moved ) {
                return;
            }

            $this->moved = true;
            $this->providers();
            $saved       = $this->stored_for_save();
            $part        = WordPlus_SDK_Antispam_Site::part();

            if ( is_wp_error( $saved ) || ! empty( $saved['moved'] ) || ! $part || ! method_exists( $part, 'adopt' ) ) {
                return;
            }

            $services   = array();
            $first      = '';
            $used       = '';
            $situations = array_map( 'strval', (array) ( $saved['situations'] ?? array() ) );

            foreach ( (array) ( $saved['providers'] ?? array() ) as $id => $values ) {
                if ( ! isset( self::MOVED[ $id ] ) || ! is_array( $values ) ) {
                    continue;
                }

                $secret = isset( $values['secret'] ) ? self::open( (string) $values['secret'] ) : '';

                if ( '' === $secret || '' === trim( (string) ( $values['site_key'] ?? '' ) ) ) {
                    continue;
                }

                $target = self::MOVED[ $id ];

                if ( 'recaptcha' === $id ) {
                    $versions = array( 'v3' => 'recaptcha-v3', 'v2' => 'recaptcha', 'v2-invisible' => 'recaptcha-invisible' );
                    $target   = $versions[ (string) ( $values['version'] ?? 'v3' ) ] ?? 'recaptcha-v3';
                }

                $services[ $target ] = array( 'site_key' => (string) $values['site_key'], 'secret' => $secret, 'score' => $values['threshold'] ?? null );
                $first               = '' === $first ? $target : $first;

                if ( '' === $used && in_array( (string) $id, $situations, true ) ) {
                    $used = $target;
                }
            }

            if ( $services ) {
                $part->adopt( $services, '' !== $used ? $used : $first, 'wordplus-antispam' );
            }

            foreach ( $situations as $situation => $choice ) {
                if ( isset( self::MOVED[ $choice ] ) ) {
                    $saved['situations'][ $situation ] = 'site';
                }
            }

            foreach ( array_keys( self::MOVED ) as $id ) {
                unset( $saved['providers'][ $id ] );
            }

            $saved['moved'] = true;
            update_option( self::OPTION, $saved, false );
            $this->settings = null;
        }

        public function provider_settings( $id )
        {
            $saved = (array) ( $this->settings()['providers'][ $id ] ?? array() );
            $provider = $this->providers()[ $id ] ?? null;

            if ( $provider ) {
                foreach ( $provider->fields() as $name => $field ) {
                    if ( 'secret' === ( $field['type'] ?? '' ) && isset( $saved[ $name ] ) ) {
                        $saved[ $name ] = self::open( $saved[ $name ] );
                    }
                    if ( ! isset( $saved[ $name ] ) && isset( $field['default'] ) ) {
                        $saved[ $name ] = $field['default'];
                    }
                }
            }

            return $saved;
        }

        public function field_html( $situation, $default = 'builtin' )
        {
            $id = $this->provider_for( $situation, $default );

            if ( 'off' === $id ) {
                return '';
            }

            $this->enqueue();

            $provider = $this->providers()[ $id ];
            $settings = $this->provider_settings( $id );
            $client   = 'builtin' !== $id && $provider->ready( $settings ) ? $provider->client( $settings, $situation ) : array();
            $consent  = $client ? $this->consent( $situation, $default ) : null;
            $config   = array(
                'situation' => (string) $situation,
                'challenge' => rest_url( 'wordplus/v1/antispam/challenge' ),
                'provider'  => $client ? array_merge( $client, array( 'id' => $id ), $consent ? array( 'consent' => $consent ) : array() ) : array( 'id' => 'builtin' ),
                'messages'  => array(
                    'failed' => __( 'The spam check didn’t load. Reload the page and try again.', 'wordplus-sdk' ),
                    'tick'   => __( 'Tick the box first, to show you’re not a robot.', 'wordplus-sdk' ),
                    'wait'   => __( 'One moment…', 'wordplus-sdk' ),
                ),
            );

            return '<div class="wplus-captcha" data-wplus-captcha="' . esc_attr( wp_json_encode( $config, JSON_HEX_AMP ) ) . '">'
                . '<input type="hidden" name="' . esc_attr( self::FIELD ) . '" value="">'
                . '<input type="hidden" name="' . esc_attr( self::PROOF ) . '" value="">'
                . '<div class="wplus-captcha-box"></div>'
                . '<p class="wplus-captcha-error" role="alert" hidden></p>'
                . '</div>';
        }

        public function consent( $situation, $default = 'builtin' )
        {
            $id = $this->provider_for( $situation, $default );

            if ( 'off' === $id || 'builtin' === $id || ! isset( $this->providers()[ $id ] ) ) {
                return null;
            }

            $provider = $this->providers()[ $id ];

            if ( method_exists( $provider, 'self_hosted' ) && $provider->self_hosted() ) {
                return null;
            }

            $answer = apply_filters( 'wordplus_antispam_consent', '', (string) $situation, $id );
            $mode   = is_array( $answer ) ? (string) ( $answer['mode'] ?? '' ) : (string) $answer;
            $kept   = is_array( $answer ) ? (string) ( $answer['kept'] ?? '' ) : '';

            if ( ! in_array( $mode, array( 'auto', 'ask' ), true ) ) {
                return null;
            }

            $maker   = (string) $provider->label();
            $service = (string) $id;

            if ( 'site' === $id ) {
                $part  = WordPlus_SDK_Antispam_Site::part();
                $inner = $part ? $part->provider() : null;
                $key   = $inner ? (string) $inner->id() : '';

                if ( isset( self::MAKERS[ $key ] ) ) {
                    list( $maker, $service ) = self::MAKERS[ $key ];
                } elseif ( '' !== $key ) {
                    $maker   = (string) $inner->name();
                    $service = $key;
                }
            }

            return array(
                'mode'     => $mode,
                'service'  => $service,
                'category' => 'marketing',
                'kept'     => preg_match( '/^[A-Za-z0-9_.:-]{1,64}$/', $kept ) ? $kept : '',
                'words'    => array(
                    /* translators: %s: who runs the spam check, such as Cloudflare or Google */
                    'note'  => sprintf( __( 'This form uses a spam check from %s, which loads only once you allow it.', 'wordplus-sdk' ), $maker ),
                    'allow' => __( 'Load the spam check', 'wordplus-sdk' ),
                    'first' => __( 'Load the spam check first, to send this form.', 'wordplus-sdk' ),
                ),
            );
        }

        public function field( $situation, $default = 'builtin' )
        {
            echo wp_kses( $this->field_html( $situation, $default ), array(
                'div'   => array( 'class' => true, 'data-wplus-captcha' => true ),
                'input' => array( 'type' => true, 'name' => true, 'value' => true ),
                'p'     => array( 'class' => true, 'role' => true, 'hidden' => true ),
            ) );
        }

        public function enqueue()
        {
            if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
                wp_register_script( self::HANDLE, $this->sdk->url( 'antispam/captcha.min.js' ), array(), $this->sdk->asset_version( 'antispam/captcha.min.js' ), true );
                wp_register_style( self::HANDLE, $this->sdk->url( 'antispam/captcha.min.css' ), array(), $this->sdk->asset_version( 'antispam/captcha.min.css' ) );
            }

            wp_enqueue_script( self::HANDLE );
            wp_enqueue_style( self::HANDLE );
        }

        public function verify( $situation, $default = 'builtin', $token = null, $proof = null )
        {
            $id = $this->provider_for( $situation, $default );

            if ( 'off' === $id ) {
                return true;
            }

            $token = null === $token ? $this->posted( self::FIELD ) : (string) $token;
            $proof = null === $proof ? $this->posted( self::PROOF ) : (string) $proof;
            $key   = md5( $situation . '|' . $token . '|' . $proof );

            if ( isset( $this->verified[ $key ] ) ) {
                return $this->verified[ $key ];
            }

            $provider = $this->providers()[ $id ];
            $settings = $this->provider_settings( $id );

            if ( 'builtin' === $id || ! $provider->ready( $settings ) ) {
                $result = $this->builtin()->verify( $proof, array(), $situation, $this->ip() );
            } else {
                $result = $provider->verify( $token, $settings, $situation, $this->ip() );

                if ( is_wp_error( $result ) && 'captcha_unreachable' === $result->get_error_code() ) {
                    $this->note_failure( $id, $result->get_error_message() );
                    WordPlus_SDK::service_log( self::LOG_OPTION )->failed( 'captcha_unreachable', $result->get_error_message(), array( 'provider' => (string) $id ) );
                    $result = $this->builtin()->verify( $proof, array(), $situation, $this->ip() );
                } else {
                    WordPlus_SDK::service_log( self::LOG_OPTION )->ok( (string) $id );
                }
            }

            if ( is_wp_error( $result ) ) {
                $this->limit( 'captcha_failures', PHP_INT_MAX, HOUR_IN_SECONDS );
                $result = new WP_Error( 'wplus_captcha', __( 'The spam check didn’t pass. Try again.', 'wordplus-sdk' ), array( 'status' => 400, 'reason' => $result->get_error_code() ) );
            }

            $result = apply_filters( 'wordplus_captcha_verified', $result, $situation, $id );

            $this->verified[ $key ] = $result;

            return $result;
        }

        public function difficulty()
        {
            $failures = $this->counted( 'captcha_failures' );

            return (int) min( self::MAX_DIFFICULTY, self::DIFFICULTY * pow( 2, min( 5, $failures ? $failures['hits'] : 0 ) ) );
        }

        private function note_failure( $id, $reason )
        {
            $settings = $this->stored_for_save();

            if ( is_wp_error( $settings ) ) {
                return;
            }

            $settings['failure'] = array( 'provider' => (string) $id, 'reason' => (string) $reason, 'at' => time() );
            update_option( self::OPTION, $settings, false );
            $this->settings = null;
        }

        private function posted( $name )
        {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
        }

        public function protect_wp_login( $forms )
        {
            foreach ( (array) $forms as $form => $situation ) {
                if ( in_array( $form, array( 'login', 'register', 'lostpassword' ), true ) && is_array( $situation ) ) {
                    $this->wp_login[ $form ] = array( (string) ( $situation[0] ?? '' ), (string) ( $situation[1] ?? 'builtin' ) );
                }
            }

            if ( isset( $this->wp_login['login'] ) && ! has_action( 'login_form', array( $this, 'login_field' ) ) ) {
                add_action( 'login_form', array( $this, 'login_field' ) );
                add_filter( 'authenticate', array( $this, 'check_login' ), 30, 3 );
            }

            if ( isset( $this->wp_login['register'] ) && ! has_action( 'register_form', array( $this, 'register_field' ) ) ) {
                add_action( 'register_form', array( $this, 'register_field' ) );
                add_filter( 'registration_errors', array( $this, 'check_register' ), 30 );
            }

            if ( isset( $this->wp_login['lostpassword'] ) && ! has_action( 'lostpassword_form', array( $this, 'lostpassword_field' ) ) ) {
                add_action( 'lostpassword_form', array( $this, 'lostpassword_field' ) );
                add_action( 'lostpassword_post', array( $this, 'check_lostpassword' ), 30 );
            }
        }

        public function login_field()
        {
            $this->field( ...$this->wp_login['login'] );
        }

        public function register_field()
        {
            $this->field( ...$this->wp_login['register'] );
        }

        public function lostpassword_field()
        {
            $this->field( ...$this->wp_login['lostpassword'] );
        }

        public function check_login( $user, $username = '', $password = '' )
        {
            if ( ! did_action( 'login_form_login' ) || '' === (string) $username ) {
                return $user;
            }

            $passed = $this->verify( ...$this->wp_login['login'] );

            return true === $passed ? $user : $passed;
        }

        public function check_register( $errors )
        {
            $passed = $this->verify( ...$this->wp_login['register'] );

            if ( true !== $passed && $errors instanceof WP_Error ) {
                $errors->add( $passed->get_error_code(), $passed->get_error_message() );
            }

            return $errors;
        }

        public function check_lostpassword( $errors )
        {
            $passed = $this->verify( ...$this->wp_login['lostpassword'] );

            if ( true !== $passed && $errors instanceof WP_Error ) {
                $errors->add( $passed->get_error_code(), $passed->get_error_message() );
            }
        }

        public function check_email( $email )
        {
            $email  = strtolower( trim( (string) $email ) );
            $domain = (string) substr( strrchr( $email, '@' ), 1 );
            $checks = $this->settings()['email'];

            if ( '' === $domain || ! is_email( $email ) ) {
                return new WP_Error( 'email_invalid', __( 'Enter a valid email address.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $allow = self::domains( $checks['allow'] );

            if ( $allow && ! self::listed( $domain, $allow ) ) {
                return new WP_Error( 'email_not_allowed', __( 'Addresses at that domain can’t be used here.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( self::listed( $domain, self::domains( $checks['deny'] ) ) ) {
                return new WP_Error( 'email_denied', __( 'Addresses at that domain can’t be used here.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( $checks['throwaway'] && ! $allow && self::listed( $domain, $this->throwaway_domains() ) ) {
                return new WP_Error( 'email_throwaway', __( 'Use an address you keep: that one is a throwaway address.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( $checks['mx'] && ! $this->takes_mail( $domain ) ) {
                return new WP_Error( 'email_no_mail', __( 'That address’s domain doesn’t take email. Check it for a typo.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            return true;
        }

        public function takes_mail( $domain )
        {
            $key    = 'wordplus_antispam_mx_' . md5( $domain );
            $cached = get_transient( $key );

            if ( false !== $cached ) {
                return 'yes' === $cached;
            }

            $found = apply_filters( 'wordplus_antispam_takes_mail', null, $domain );

            if ( null === $found ) {
                $found = function_exists( 'checkdnsrr' ) ? ( checkdnsrr( $domain . '.', 'MX' ) || checkdnsrr( $domain . '.', 'A' ) ) : true;
            }

            $found = (bool) $found;
            set_transient( $key, $found ? 'yes' : 'no', DAY_IN_SECONDS );

            return $found;
        }

        public function throwaway_domains()
        {
            static $domains = null;

            if ( null === $domains ) {
                $file    = $this->sdk->path( 'antispam/throwaway-domains.txt' );
                $lines   = is_readable( $file ) ? (array) file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : array();
                $domains = array_fill_keys( array_map( 'strtolower', array_map( 'trim', $lines ) ), true );
                $domains = (array) apply_filters( 'wordplus_antispam_throwaway_domains', $domains );
            }

            return $domains;
        }

        private static function listed( $domain, $list )
        {
            $parts = explode( '.', $domain );

            while ( count( $parts ) >= 2 ) {
                if ( isset( $list[ implode( '.', $parts ) ] ) ) {
                    return true;
                }
                array_shift( $parts );
            }

            return false;
        }

        private static function domains( $text )
        {
            $out = array();

            foreach ( preg_split( '/[\s,]+/', strtolower( (string) $text ) ) as $domain ) {
                $domain = ltrim( trim( $domain ), '@*.' );
                if ( '' !== $domain && false !== strpos( $domain, '.' ) ) {
                    $out[ $domain ] = true;
                }
            }

            return $out;
        }

        public function ip()
        {
            $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

            return (string) apply_filters( 'wordplus_antispam_ip', $ip );
        }

        public function limit( $what, $max, $seconds, $count = true )
        {
            $counted = $this->counted( $what );

            if ( $counted && $counted['hits'] >= $max ) {
                return false;
            }

            if ( $count ) {
                $ends = $counted ? $counted['ends'] : time() + (int) $seconds;

                set_transient( $this->limit_key( $what ), array( 'hits' => ( $counted ? $counted['hits'] : 0 ) + 1, 'ends' => $ends ), max( 1, $ends - time() ) );
            }

            return true;
        }

        private function counted( $what )
        {
            $kept = get_transient( $this->limit_key( $what ) );

            return is_array( $kept ) && isset( $kept['hits'], $kept['ends'] ) && (int) $kept['ends'] > time()
                ? array( 'hits' => (int) $kept['hits'], 'ends' => (int) $kept['ends'] )
                : null;
        }

        private function limit_key( $what )
        {
            return 'wordplus_antispam_' . substr( md5( $what . '|' . $this->ip() ), 0, 20 );
        }

        public function find_words( $text, $list, $limit = 0 )
        {
            require_once __DIR__ . '/antispam/class-words.php';

            return WordPlus_SDK_Antispam_Words::find( $text, $list, (int) $limit );
        }

        public function word_list( $raw, $most = 1000 )
        {
            require_once __DIR__ . '/antispam/class-words.php';

            return WordPlus_SDK_Antispam_Words::clean( $raw, (int) $most );
        }

        private static function address_hash( $address )
        {
            return substr( hash_hmac( 'sha256', strtolower( trim( (string) $address ) ), wp_salt( 'nonce' ) ), 0, 32 );
        }

        public function never_email( $address )
        {
            $list = self::known( self::NEVER_OPTION );

            if ( is_wp_error( $list ) ) {
                return $list;
            }

            $list = is_array( $list ) ? $list : array();

            $list[ self::address_hash( $address ) ] = time();
            update_option( self::NEVER_OPTION, $list, false );

            return true;
        }

        public function may_email( $address )
        {
            $list = self::known( self::NEVER_OPTION );

            return ! is_wp_error( $list ) && ! ( is_array( $list ) && isset( $list[ self::address_hash( $address ) ] ) );
        }

        private static function known( $name )
        {
            return method_exists( 'WordPlus_SDK', 'known_option' ) ? WordPlus_SDK::known_option( $name, array() ) : get_option( $name, array() );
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

        public function panel_state()
        {
            $saved = $this->stored_for_save();

            if ( is_wp_error( $saved ) ) {
                return WordPlus_SDK::unread_error( true );
            }

            $this->settings = self::shape( $saved );

            return $this->present();
        }

        private static function is_mask( $value )
        {
            return 0 === strpos( (string) $value, '••••' );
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
            return array(
                'providers'  => (array) ( $saved['providers'] ?? array() ),
                'situations' => (array) ( $saved['situations'] ?? array() ),
                'email'      => array_merge( array( 'mx' => true, 'throwaway' => true, 'allow' => '', 'deny' => '' ), (array) ( $saved['email'] ?? array() ) ),
                'failure'    => (array) ( $saved['failure'] ?? array() ),
            );
        }

        public function present()
        {
            $settings  = $this->settings();
            $providers = array();

            foreach ( $this->providers() as $id => $provider ) {
                $values = $this->provider_settings( $id );
                $fields = array();

                foreach ( $provider->fields() as $name => $field ) {
                    $value = $values[ $name ] ?? '';
                    if ( 'secret' === ( $field['type'] ?? '' ) ) {
                        $value = method_exists( 'WordPlus_SDK', 'sealing' ) && WordPlus_SDK::sealing()
                            ? WordPlus_SDK_Seal::mask( (string) ( $settings['providers'][ $id ][ $name ] ?? '' ), (string) $value )
                            : ( '' === (string) $value ? '' : '••••' . ( strlen( (string) $value ) > 8 ? substr( (string) $value, -4 ) : '' ) );
                    }
                    $fields[] = array_merge( $field, array( 'name' => $name, 'value' => $value ) );
                }

                $providers[] = array(
                    'id'      => $id,
                    'label'   => $provider->label(),
                    'about'   => $provider->about(),
                    'privacy' => $provider->privacy(),
                    'fields'  => $fields,
                    'ready'   => $provider->ready( $values ),
                );
            }

            return array(
                'providers'  => $providers,
                'situations' => (object) $settings['situations'],
                'email'      => $settings['email'],
                'failure'    => $settings['failure'] ? $settings['failure'] : null,
            ) + WordPlus_SDK::service_log( self::LOG_OPTION )->present( true );
        }

        public function save( $changes )
        {
            $this->move_to_captcha();
            $saved = $this->stored_for_save();

            if ( is_wp_error( $saved ) ) {
                return WordPlus_SDK::unread_error();
            }

            foreach ( (array) ( $changes['providers'] ?? array() ) as $id => $values ) {
                $provider = $this->providers()[ $id ] ?? null;
                if ( ! $provider || ! is_array( $values ) ) {
                    continue;
                }
                foreach ( $provider->fields() as $name => $field ) {
                    if ( ! array_key_exists( $name, $values ) ) {
                        continue;
                    }
                    $value = sanitize_text_field( (string) $values[ $name ] );
                    if ( 'secret' === ( $field['type'] ?? '' ) ) {
                        if ( ( '' === $value && empty( $values[ $name . '_clear' ] ) ) || self::is_mask( $value ) ) {
                            continue;
                        }
                        $sealed = '' === $value ? '' : self::seal( $value );

                        if ( '' !== $value && '' === $sealed ) {
                            return WordPlus_SDK::unread_error();
                        }

                        $value = $sealed;
                    } elseif ( 'select' === ( $field['type'] ?? '' ) && ! isset( $field['options'][ $value ] ) ) {
                        continue;
                    } elseif ( 'number' === ( $field['type'] ?? '' ) ) {
                        $value = (string) max( (float) ( $field['min'] ?? 0 ), min( (float) ( $field['max'] ?? 1 ), (float) $value ) );
                    }
                    $saved['providers'][ $id ][ $name ] = $value;
                }
            }

            foreach ( (array) ( $changes['situations'] ?? array() ) as $situation => $choice ) {
                $situation = (string) $situation;
                if ( preg_match( '~^[a-z0-9_\-]+/[a-z0-9_\-]+$~', $situation ) && ( 'off' === $choice || isset( $this->providers()[ $choice ] ) ) ) {
                    $saved['situations'][ $situation ] = (string) $choice;
                }
            }

            if ( isset( $changes['email'] ) && is_array( $changes['email'] ) ) {
                $email = $changes['email'];
                $kept  = self::shape( $saved )['email'];

                $saved['email'] = array(
                    'mx'        => array_key_exists( 'mx', $email ) ? ! empty( $email['mx'] ) : (bool) $kept['mx'],
                    'throwaway' => array_key_exists( 'throwaway', $email ) ? ! empty( $email['throwaway'] ) : (bool) $kept['throwaway'],
                    'allow'     => array_key_exists( 'allow', $email ) ? implode( "\n", array_keys( self::domains( $email['allow'] ) ) ) : (string) $kept['allow'],
                    'deny'      => array_key_exists( 'deny', $email ) ? implode( "\n", array_keys( self::domains( $email['deny'] ) ) ) : (string) $kept['deny'],
                );
            }

            if ( ! empty( $changes['clearFailure'] ) ) {
                unset( $saved['failure'] );
            }

            update_option( self::OPTION, $saved, false );
            $this->settings = null;

            return $this->present();
        }

        public function routes()
        {
            register_rest_route( 'wordplus/v1', '/antispam/challenge', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_challenge' ),
                'permission_callback' => array( $this, 'can_ask_challenge' ),
            ) );

            register_rest_route( 'wordplus/v1', '/antispam', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_settings' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( 'wordplus/v1', '/antispam', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_save' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );
        }

        public function can_ask_challenge()
        {
            return $this->challenge_left( false );
        }

        private function challenge_left( $count )
        {
            return $this->limit( 'challenge', 60, MINUTE_IN_SECONDS, $count )
                ? true
                : new WP_Error( 'too_many', __( 'Too many tries. Wait a minute and try again.', 'wordplus-sdk' ), array( 'status' => 429 ) );
        }

        public function can_manage()
        {
            return current_user_can( 'manage_options' );
        }

        public function rest_challenge( $request )
        {
            $left = $this->challenge_left( true );

            if ( is_wp_error( $left ) ) {
                return $left;
            }

            $situation = sanitize_text_field( (string) $request->get_param( 'situation' ) );

            return rest_ensure_response( $this->builtin()->challenge( $situation ) );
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
            $this->move_to_captcha();

            $part = WordPlus_SDK_Antispam_Site::part();
            $deps = array( 'wp-element', 'wp-i18n', is_string( $ui ) ? $ui : '' );

            if ( $part ) {
                $part->enqueue_admin();
                $deps[] = WordPlus_SDK_Captcha::ADMIN;
            }

            wp_enqueue_script( $handle, $this->sdk->url( 'antispam/antispam-admin.min.js' ), $this->sdk->i18n()->deps( self::ADMIN, array_values( array_filter( $deps ) ) ), $this->sdk->asset_version( 'antispam/antispam-admin.min.js' ), true );
            wp_enqueue_style( $handle, $this->sdk->url( 'antispam/antispam-admin.min.css' ), array(), $this->sdk->asset_version( 'antispam/antispam-admin.min.css' ) );
            $state = $this->panel_state();

            wp_add_inline_script( $handle, 'window.wordplusAntispamData = ' . wp_json_encode( array(
                'rest'  => esc_url_raw( rest_url( 'wordplus/v1/antispam' ) ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'state' => is_wp_error( $state ) ? null : $state,
                'error' => is_wp_error( $state ) ? $state->get_error_message() : '',
            ) ) . ';', 'before' );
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

        public function signing_key()
        {
            return hash_hmac( 'sha256', self::LABEL . ' challenge', wp_salt( 'nonce' ), true );
        }
    }
}
