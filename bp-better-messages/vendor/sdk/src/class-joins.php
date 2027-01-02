<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins' ) ) {
    final class WordPlus_SDK_Joins
    {
        const OPTION = 'wordplus_joins';

        const HANDLE = 'wordplus-join';

        const SCRIPT = 'joins/join.min.js';

        const STYLE = 'joins/join.min.css';

        const MADE = 'wordplus_join_made';

        const CONFIRMED = 'wordplus_address_confirmed';

        const NO_PASSWORD = 'wordplus_sso_no_password';

        const WHAT = array( 'coins', 'plan', 'ticket', 'tip', 'message', 'call', 'other' );

        const KEEP = 30;

        const ACCOUNTS = 20;

        const SITE = 1000;

        const BOUNDS = array( 'remove' => array( 7, 365 ), 'accounts' => array( 5, 500 ), 'site' => array( 20, 20000 ) );

        private $sdk;

        private $limits = null;

        private $accounts = null;

        private $codes = null;

        private $logins = null;

        private $owner = null;

        private $left = null;

        private $pages = null;

        private $emails = null;

        private $cleaner = null;

        private $plans = null;

        private $cards = null;

        private $question = null;

        private $rest = null;

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return 4;
        }

        public function sdk()
        {
            return $this->sdk;
        }

        public function limits()
        {
            if ( null === $this->limits ) {
                if ( ! class_exists( 'WordPlus_SDK_Client' ) ) {
                    require_once $this->sdk->path( 'src/class-client.php' );
                }

                require_once $this->sdk->path( 'src/joins/class-joins-limits.php' );
                $this->limits = new WordPlus_SDK_Joins_Limits( $this );
            }

            return $this->limits;
        }

        public function accounts()
        {
            if ( null === $this->accounts ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-accounts.php' );
                $this->accounts = new WordPlus_SDK_Joins_Accounts( $this );
            }

            return $this->accounts;
        }

        public function codes()
        {
            if ( null === $this->codes ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-codes.php' );
                $this->codes = new WordPlus_SDK_Joins_Codes( $this );
            }

            return $this->codes;
        }

        public function logins()
        {
            if ( null === $this->logins ) {
                require_once $this->sdk->path( 'src/joins/class-joins-logins.php' );
                $this->logins = new WordPlus_SDK_Joins_Logins( $this );
            }

            return $this->logins;
        }

        public function owner()
        {
            if ( null === $this->owner ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-owner.php' );
                $this->owner = new WordPlus_SDK_Joins_Owner( $this );
            }

            return $this->owner;
        }

        public function left()
        {
            if ( null === $this->left ) {
                require_once $this->sdk->path( 'src/joins/class-joins-left.php' );
                $this->left = new WordPlus_SDK_Joins_Left( $this );
            }

            return $this->left;
        }

        public function payments()
        {
            return $this->sdk->has_part( 'payments' ) && (int) get_option( 'wordplus_payments_db', 0 ) >= 1 ? $this->sdk->payments() : null;
        }

        public function pages()
        {
            if ( null === $this->pages ) {
                require_once $this->sdk->path( 'src/joins/class-joins-pages.php' );
                $this->pages = new WordPlus_SDK_Joins_Pages( $this );
            }

            return $this->pages;
        }

        public function emails()
        {
            if ( null === $this->emails ) {
                require_once $this->sdk->path( 'src/joins/class-joins-emails.php' );
                $this->emails = new WordPlus_SDK_Joins_Emails( $this );
            }

            return $this->emails;
        }

        public function privacy()
        {
            $this->limits();
            require_once $this->sdk->path( 'src/joins/class-joins-privacy.php' );

            return new WordPlus_SDK_Joins_Privacy( $this );
        }

        public function cleaner()
        {
            if ( null === $this->cleaner ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-cleaner.php' );
                $this->cleaner = new WordPlus_SDK_Joins_Cleaner( $this );
            }

            return $this->cleaner;
        }

        public function plans()
        {
            if ( null === $this->plans ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-plans.php' );
                $this->plans = new WordPlus_SDK_Joins_Plans( $this );
            }

            return $this->plans;
        }

        public function cards()
        {
            if ( null === $this->cards ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-cards.php' );
                $this->cards = new WordPlus_SDK_Joins_Cards( $this );
            }

            return $this->cards;
        }

        public function question()
        {
            if ( null === $this->question ) {
                $this->limits();
                require_once $this->sdk->path( 'src/joins/class-joins-question.php' );
                $this->question = new WordPlus_SDK_Joins_Question( $this );
            }

            return $this->question;
        }

        public function rest()
        {
            if ( null === $this->rest ) {
                require_once $this->sdk->path( 'src/joins/class-joins-rest.php' );
                $this->rest = new WordPlus_SDK_Joins_Rest( $this );
            }

            return $this->rest;
        }

        public function settings( $sure = false )
        {
            if ( $sure ) {
                $kept = WordPlus_SDK::known_option( self::OPTION, array() );

                if ( is_wp_error( $kept ) ) {
                    return $kept;
                }
            } else {
                $loaded = wp_load_alloptions();
                $kept   = isset( $loaded[ self::OPTION ] ) ? maybe_unserialize( $loaded[ self::OPTION ] ) : array();
            }

            $kept = is_array( $kept ) ? $kept : array();

            return array(
                'on'         => ! empty( $kept['on'] ),
                'confirm'    => 'before' === ( $kept['confirm'] ?? '' ) ? 'before' : 'after',
                'remove'     => isset( $kept['remove'] ) && 0 === (int) $kept['remove'] ? 0 : self::within( 'remove', $kept['remove'] ?? null, self::KEEP ),
                'unanswered' => 'go_on' === ( $kept['unanswered'] ?? '' ) ? 'go_on' : 'end',
                'name'       => 'optional' === ( $kept['name'] ?? '' ) ? 'optional' : 'required',
                'accounts'   => self::within( 'accounts', $kept['accounts'] ?? null, self::ACCOUNTS ),
                'site'       => isset( $kept['site'] ) && 0 === (int) $kept['site'] ? 0 : self::within( 'site', $kept['site'] ?? null, self::SITE ),
                'check'      => 'skip' === ( $kept['check'] ?? '' ) ? 'skip' : 'show',
                'codes'      => 'ways' === ( $kept['codes'] ?? '' ) ? 'ways' : 'always',
            );
        }

        private static function within( $name, $value, $start )
        {
            return is_numeric( $value ) && (int) $value >= self::BOUNDS[ $name ][0] && (int) $value <= self::BOUNDS[ $name ][1] ? (int) $value : $start;
        }

        public function panel()
        {
            $settings = $this->settings( true );

            if ( is_wp_error( $settings ) ) {
                return WordPlus_SDK::unread_error( true );
            }

            $kept  = WordPlus_SDK::known_option( self::OPTION, array() );
            $role  = $this->accounts()->role();
            $site  = (string) get_option( 'default_role' );
            $names = wp_roles()->get_names();
            $name  = static function ( $id ) use ( $names ) {
                return isset( $names[ $id ] ) ? translate_user_role( $names[ $id ] ) : '';
            };

            return array(
                'settings' => $settings,
                'bounds'   => self::BOUNDS,
                'chosen'   => is_array( $kept ) && isset( $kept['on'] ),
                'open'     => (bool) get_option( 'users_can_register' ),
                'ready'    => $this->ready(),
                'silent'   => $this->cleaner()->silent(),
                'role'     => array( 'id' => $role, 'name' => $name( $role ), 'site' => $name( $site ), 'lowered' => $role !== $site ),
            );
        }

        public function save( array $changes )
        {
            $can = array(
                'on'         => array( true, false, null ),
                'confirm'    => array( 'after', 'before' ),
                'remove'     => array_merge( array( 0 ), range( ...self::BOUNDS['remove'] ) ),
                'unanswered' => array( 'end', 'go_on' ),
                'name'       => array( 'required', 'optional' ),
                'accounts'   => range( ...self::BOUNDS['accounts'] ),
                'site'       => array_merge( array( 0 ), range( ...self::BOUNDS['site'] ) ),
                'check'      => array( 'show', 'skip' ),
                'codes'      => array( 'always', 'ways' ),
            );

            foreach ( $changes as $name => $value ) {
                if ( ! isset( $can[ $name ] ) || ! in_array( $value, $can[ $name ], true ) ) {
                    return new WP_Error( 'join_setting', __( 'That can’t be saved. Reload the page and try again.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => (string) $name ) );
                }
            }

            $lock = $this->limits()->lock( 'settings' );

            if ( false === $lock ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            try {
                $kept = WordPlus_SDK::stored_option( self::OPTION, array() );

                if ( is_wp_error( $kept ) ) {
                    return WordPlus_SDK::unread_error();
                }

                $kept = array_intersect_key( array_merge( is_array( $kept ) ? $kept : array(), $changes ), $can );

                if ( array_key_exists( 'on', $kept ) && null === $kept['on'] ) {
                    unset( $kept['on'] );
                }

                update_option( self::OPTION, $kept, true );
                $now = WordPlus_SDK::stored_option( self::OPTION, array() );

                if ( is_wp_error( $now ) || $now !== $kept ) {
                    return new WP_Error( 'join_unsaved', __( 'Your changes couldn’t be saved. Try again.', 'wordplus-sdk' ), array( 'status' => 503 ) );
                }
            } finally {
                $this->limits()->unlock( $lock );
            }

            $this->cleaner()->plan();

            return $this->panel();
        }

        public function may( array $for = array(), $sure = false )
        {
            $settings = $this->settings( $sure );

            if ( is_wp_error( $settings ) ) {
                return WordPlus_SDK::unread_error( true );
            }

            if ( ! $settings['on'] || ! $this->ready() ) {
                return self::closed();
            }

            $for = self::purpose( $for );

            $may = apply_filters( 'wordplus_join_may', true, $for );

            if ( true === $may ) {
                return true;
            }

            if ( ! is_wp_error( $may ) ) {
                return self::closed();
            }

            $data = $may->get_error_data();

            return new WP_Error( $may->get_error_code(), $may->get_error_message(), array_merge( array( 'status' => 403 ), is_array( $data ) ? $data : array() ) );
        }

        private function ready()
        {
            return $this->sdk->has_part( 'verification' ) && is_readable( $this->sdk->path( 'src/profiles/class-visitor-move.php' ) );
        }

        public function made_here( $user )
        {
            $marks = $this->marks( $user );

            return null !== $marks && $marks['made'] > 0;
        }

        public function confirmed( $user )
        {
            $marks = $this->marks( $user );

            if ( null === $marks ) {
                return false;
            }

            if ( $marks['made'] <= 0 ) {
                return true;
            }

            $account = is_object( $user ) && isset( $user->user_email ) ? $user : get_user_by( 'id', self::id( $user ) );
            $email   = $account ? strtolower( trim( (string) $account->user_email ) ) : '';

            return '' !== $email && $email === $marks['confirmed'];
        }

        public function disowned( $user )
        {
            return $this->made_here( $user ) ? $this->owner()->disowned( $user ) : 0;
        }

        public function let_back( $user )
        {
            if ( ! $this->disowned( $user ) ) {
                return array( 'on' => array(), 'ends' => array() );
            }

            $plans = $this->plans()->go_on( self::id( $user ) );

            if ( ! is_wp_error( $plans ) ) {
                $this->owner()->let_back( $user );
                $this->plans()->forget( self::id( $user ) );
            }

            return $plans;
        }

        public function confirm_url( $to = '' )
        {
            return $this->pages()->code_url( $to );
        }

        public function paid( $user )
        {
            if ( $this->made_here( $user ) ) {
                $this->cleaner()->keep( self::id( $user ) );
                $this->plans()->paid_here( self::id( $user ) );
                $this->emails()->paid( self::id( $user ) );
            }
        }

        public function enqueue()
        {
            if ( is_user_logged_in() || true !== $this->may() ) {
                return false;
            }

            if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
                $this->sdk->load_text_domain();

                wp_register_script( self::HANDLE, $this->sdk->url( self::SCRIPT ), array( $this->sdk->visitors()->script() ), $this->sdk->asset_version( self::SCRIPT ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
                wp_add_inline_script( self::HANDLE, 'window.wordplusJoinConfig = ' . wp_json_encode( $this->client() ) . ';', 'before' );
            }

            wp_enqueue_script( self::HANDLE );

            return true;
        }

        private function client()
        {
            $antispam = $this->sdk->antispam();
            $settings = $this->settings();
            $named    = 'required' === $settings['name'];

            return array(
                'rest'    => esc_url_raw( rest_url( 'wordplus/v1/join' ) ),
                'styles'  => esc_url_raw( add_query_arg( 'ver', $this->sdk->asset_version( self::STYLE ), $this->sdk->url( self::STYLE ) ) ),
                'login'   => esc_url_raw( wp_login_url() ),
                'privacy' => function_exists( 'get_privacy_policy_url' ) ? esc_url_raw( get_privacy_policy_url() ) : '',
                'captcha' => $antispam ? $antispam->field_html( self::SITUATION ) : '',
                'named'   => $named,
                'check'   => 'show' === $settings['check'],
                'strings' => ( $named ? array() : array( 'name' => __( 'Your name (optional)', 'wordplus-sdk' ) ) ) + self::words(),
            );
        }

        const SITUATION = 'wordplus/payments';

        private static function words()
        {
            return array(
                'title'    => __( 'Continue with your email', 'wordplus-sdk' ),
                'email'    => __( 'Your email', 'wordplus-sdk' ),
                'name'     => __( 'Your name', 'wordplus-sdk' ),
                'go'       => __( 'Continue', 'wordplus-sdk' ),
                'why'      => __( 'You get an account with this address, so you keep what you buy.', 'wordplus-sdk' ),
                'privacy'  => __( 'Privacy policy', 'wordplus-sdk' ),
                'have'     => __( 'Have an account?', 'wordplus-sdk' ),
                'login'    => __( 'Log in', 'wordplus-sdk' ),
                'code'     => __( 'Your code', 'wordplus-sdk' ),
                /* translators: %s: an email address */
                'sent'     => __( 'We sent a code to %s.', 'wordplus-sdk' ),
                'again'    => __( 'Send a new code', 'wordplus-sdk' ),
                'other'    => __( 'Use another address', 'wordplus-sdk' ),
                'close'    => __( 'Close', 'wordplus-sdk' ),
                'sure'     => __( 'Is this address right?', 'wordplus-sdk' ),
                'sure_why' => __( 'Your receipt goes there, and whoever reads its emails has what you buy.', 'wordplus-sdk' ),
                'sure_go'  => __( 'Yes, continue', 'wordplus-sdk' ),
                'change'   => __( 'Change', 'wordplus-sdk' ),
                'no_email' => __( 'Enter your email address.', 'wordplus-sdk' ),
                'no_name'  => __( 'Enter your name.', 'wordplus-sdk' ),
                'no_code'  => __( 'Enter the six digits from the email.', 'wordplus-sdk' ),
                'error'    => __( 'Something went wrong. Please try again.', 'wordplus-sdk' ),
            );
        }

        public function routes()
        {
            $this->rest()->routes();
        }

        public static function closed()
        {
            return new WP_Error( 'join_closed', __( 'Log in to go on.', 'wordplus-sdk' ), array( 'status' => 403 ) );
        }

        public static function purpose( $for )
        {
            $for     = is_array( $for ) ? $for : array();
            $plugin  = isset( $for['plugin'] ) && is_string( $for['plugin'] ) ? substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( $for['plugin'] ) ), 0, 64 ) : '';
            $what    = isset( $for['what'] ) && is_string( $for['what'] ) ? $for['what'] : '';
            $context = self::plain( isset( $for['context'] ) ? $for['context'] : array() );

            return array(
                'plugin'  => $plugin,
                'what'    => in_array( $what, self::WHAT, true ) ? $what : ( '' === $what && '' === $plugin ? '' : 'other' ),
                'context' => is_array( $context ) && strlen( (string) wp_json_encode( $context ) ) <= 4096 ? $context : array(),
            );
        }

        private static function plain( $value, $deep = 3 )
        {
            if ( is_int( $value ) || is_bool( $value ) || is_float( $value ) ) {
                return $value;
            }

            if ( is_string( $value ) ) {
                return sanitize_text_field( $value );
            }

            if ( ! is_array( $value ) || $deep <= 0 ) {
                return null;
            }

            $plain = array();

            foreach ( $value as $key => $one ) {
                $plain[ is_int( $key ) ? $key : sanitize_text_field( $key ) ] = self::plain( $one, $deep - 1 );
            }

            return $plain;
        }

        public static function id( $user )
        {
            return is_object( $user ) ? (int) ( $user->ID ?? 0 ) : ( is_scalar( $user ) ? (int) $user : 0 );
        }

        private function marks( $user )
        {
            $id = self::id( $user );

            if ( $id <= 0 ) {
                return null;
            }

            $made      = get_user_meta( $id, self::MADE, true );
            $confirmed = get_user_meta( $id, self::CONFIRMED, true );

            if ( '' === (string) $made && ! get_user_meta( $id ) ) {
                global $wpdb;

                $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT meta_key AS name, meta_value AS value FROM %i WHERE user_id = %d AND meta_key IN (%s, %s)", $wpdb->usermeta, $id, self::MADE, self::CONFIRMED ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

                if ( is_wp_error( $rows ) ) {
                    return null;
                }

                foreach ( $rows as $row ) {
                    if ( self::MADE === $row->name ) {
                        $made = $row->value;
                    } elseif ( self::CONFIRMED === $row->name ) {
                        $confirmed = $row->value;
                    }
                }
            }

            return array( 'made' => (int) $made, 'confirmed' => strtolower( trim( (string) $confirmed ) ) );
        }
    }
}
