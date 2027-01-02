<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Logins' ) ) {
    final class WordPlus_SDK_Joins_Logins
    {
        const PRIORITY = 19;

        const SWITCHES = 99;

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public static function log_in()
        {
            return new WP_Error( 'join_log_in', __( 'Log in to go on.', 'wordplus-sdk' ), array( 'status' => 403 ) );
        }

        public function let_in( $user, $code )
        {
            return $this->heard( function () use ( $user, $code ) {
                $id   = (int) $user->ID;
                $said = null;
                $got  = $this->asked( $user, (string) $code, $said );

                if ( is_wp_error( $said ) && '' !== $said->get_error_message() ) {
                    return self::refused( $said );
                }

                if ( ! $said instanceof WP_User || ! $got instanceof WP_User || (int) $got->ID !== $id || $this->held_back( $id ) ) {
                    return self::log_in();
                }

                $out = did_action( 'clear_auth_cookie' );

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action( 'wp_login', (string) $user->user_login, $got );

                return $this->held_back( $id ) || did_action( 'clear_auth_cookie' ) > $out ? self::log_in() : true;
            } );
        }

        private function asked( $user, $password, &$said )
        {
            $login = (string) $user->user_login;
            $ours  = function ( $before ) use ( $user, $password, &$said ) {
                if ( is_wp_error( $before ) ) {
                    return $before;
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                $said = apply_filters( 'wp_authenticate_user', $user, $password );

                return $said instanceof WP_User || is_wp_error( $said ) ? $said : self::log_in();
            };

            $off = $this->claim( $user );
            add_filter( 'authenticate', $ours, self::PRIORITY );

            try {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action_ref_array( 'wp_authenticate', array( &$login, &$password ) );

                return wp_authenticate( $login, $password );
            } finally {
                remove_filter( 'authenticate', $ours, self::PRIORITY );
                $off();
            }
        }

        public function blocked( $user, $code = '' )
        {
            return $this->joins->owner()->proving( $user, function () use ( $user, $code ) {
                return $this->heard( function () use ( $user, $code ) {
                    $user = get_user_by( 'id', (int) $user->ID );
                    $said = null;
                    $got  = $this->asked( $user, (string) $code, $said );

                    if ( is_wp_error( $said ) && '' !== $said->get_error_message() ) {
                        return self::refused( $said );
                    }

                    if ( $said instanceof WP_User && $got instanceof WP_User && (int) $got->ID === (int) $user->ID ) {
                        return true;
                    }

                    if ( is_wp_error( $got ) && $this->is_spammer( (int) $user->ID ) ) {
                        return self::refused( $got );
                    }

                    if ( is_wp_error( $said ) ) {
                        return self::log_in();
                    }

                    if ( apply_filters( 'wordplus_join_blocks', true, is_wp_error( $got ) ? $got : self::log_in(), $user ) ) {
                        return self::by_password();
                    }

                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                    $said = $said instanceof WP_User ? $said : apply_filters( 'wp_authenticate_user', $user, (string) $code );

                    return $said instanceof WP_User ? true : ( is_wp_error( $said ) && '' !== $said->get_error_message() ? self::refused( $said ) : self::log_in() );
                } );
            } );
        }

        private function is_spammer( $id )
        {
            return ( function_exists( 'is_user_spammy' ) && is_user_spammy( get_user_by( 'id', $id ) ) ) || ( function_exists( 'bp_is_user_spammer' ) && bp_is_user_spammer( $id ) );
        }

        private static function by_password()
        {
            return new WP_Error( 'join_log_in', __( 'Choose a password by email to go on: press “Lost your password?” where you log in.', 'wordplus-sdk' ), array( 'status' => 403 ) );
        }

        private static function refused( WP_Error $why )
        {
            return new WP_Error( 'join_refused', wp_strip_all_tags( $why->get_error_message() ), array( 'status' => 403 ) );
        }

        public function failed( $email, WP_Error $error )
        {
            $this->heard( function () use ( $email, $error ) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action( 'wp_login_failed', $email, $error );

                return true;
            } );
        }

        public function held_back( $id )
        {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            return false === apply_filters( 'send_auth_cookies', true, 0, 0, (int) $id, 'logged_in', '' );
        }

        private function claim( $user )
        {
            $sign_in = $this->joins->sdk()->sign_in();

            if ( $sign_in && $this->joins->made_here( $user ) && ! $this->joins->accounts()->by_the_ways( $user ) ) {
                $switches = array( $this->joins->sdk(), 'sign_in_authenticate' );

                if ( remove_filter( 'authenticate', $switches, self::SWITCHES ) ) {
                    return function () use ( $switches ) {
                        add_filter( 'authenticate', $switches, self::SWITCHES, 3 );
                    };
                }
            } elseif ( $sign_in && $sign_in->email_code()->may_use( $user ) ) {
                $sign_in->claim( WordPlus_SDK_Sign_In_Email_Code::ID, $user );
            }

            return function () {
            };
        }

        private function heard( callable $act )
        {
            $over  = false;
            $said  = self::log_in();
            $json  = (string) wp_json_encode( array( 'code' => $said->get_error_code(), 'message' => $said->get_error_message(), 'data' => $said->get_error_data() ) );
            $level = ob_get_level();

            ob_start( function ( $printed, $phase = PHP_OUTPUT_HANDLER_FINAL ) use ( &$over, $json ) {
                if ( $over || ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) ) {
                    return '';
                }

                if ( ! headers_sent() ) {
                    header_remove( 'Location' );
                    http_response_code( 403 );
                    header( 'Content-Type: application/json; charset=UTF-8' );
                    header( 'Cache-Control: no-store, private' );
                }

                return $json;
            } );

            try {
                $answer = $act();
            } catch ( Throwable $broken ) {
                unset( $broken );
                $answer = $said;
            }

            $over = true;

            while ( ob_get_level() > $level && ob_end_clean() ) {
                continue;
            }

            return $answer;
        }
    }
}
