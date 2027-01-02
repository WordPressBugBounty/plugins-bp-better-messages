<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Rest' ) ) {
    final class WordPlus_SDK_Joins_Rest
    {
        const HEADER = 'X-WordPlus-Join';

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function routes()
        {
            register_rest_route( 'wordplus/v1', '/join', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_join' ),
                'permission_callback' => array( $this, 'may_ask' ),
            ) );
            register_rest_route( 'wordplus/v1', '/join/code', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_code' ),
                'permission_callback' => array( $this, 'may_ask' ),
            ) );
        }

        public function may_ask( $request )
        {
            $fetch  = strtolower( (string) $request->get_header( 'sec_fetch_site' ) );
            $origin = (string) $request->get_header( 'origin' );

            if ( '1' !== (string) $request->get_header( 'x_wordplus_join' ) || 'cross-site' === $fetch || ( '' !== $origin && ! self::ours( $origin ) ) ) {
                return new WP_Error( 'join_elsewhere', __( 'This works on the site’s own pages alone.', 'wordplus-sdk' ), array( 'status' => 403 ) );
            }

            return true;
        }

        private static function ours( $origin )
        {
            $from = wp_parse_url( strtolower( $origin ) );

            if ( ! is_array( $from ) || empty( $from['host'] ) || empty( $from['scheme'] ) ) {
                return false;
            }

            $home = wp_parse_url( strtolower( home_url() ) );

            if ( 'https' !== $from['scheme'] && 'https' === ( $home['scheme'] ?? '' ) ) {
                return false;
            }

            $host  = $from['host'] . ( isset( $from['port'] ) ? ':' . $from['port'] : '' );
            $hosts = array( isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '' );

            foreach ( array( home_url(), site_url() ) as $url ) {
                $url     = wp_parse_url( strtolower( $url ) );
                $hosts[] = ( $url['host'] ?? '' ) . ( isset( $url['port'] ) ? ':' . $url['port'] : '' );
            }

            return in_array( $host, array_filter( $hosts ), true );
        }

        public function rest_join( $request )
        {
            $for   = WordPlus_SDK_Joins::purpose( $request->get_param( 'for' ) );
            $email = self::email( $request );

            if ( is_wp_error( $email ) ) {
                return $email;
            }

            $already = $this->already( $email );

            if ( null !== $already ) {
                return self::said( $already );
            }

            $settings = $this->joins->settings( true );

            if ( is_wp_error( $settings ) ) {
                return WordPlus_SDK::unread_error( true );
            }

            $name = self::name( $request, 'required' === $settings['name'] );

            if ( is_wp_error( $name ) ) {
                return $name;
            }

            $may = $this->may( $for );

            if ( true !== $may ) {
                return $may;
            }

            $checked = $this->spam( $request );

            if ( true !== $checked ) {
                return $checked;
            }

            $before = 'before' === $settings['confirm'] || $this->joins->owner()->asks_first( $email );

            $taken = $before ? $this->takes( $email ) : true;

            if ( true !== $taken ) {
                return $taken;
            }

            $user = $this->joins->accounts()->find( $email );

            if ( null === $user && ! $before ) {
                $taken = $this->takes( $email );

                if ( true !== $taken ) {
                    return $taken;
                }

                $made = $this->make( $email, $name, $for );

                if ( ! is_array( $made ) ) {
                    return $made;
                }

                if ( $made['new'] ) {
                    return self::said( $this->joins->accounts()->enter( $made['user'], true, $for ) );
                }

                $user = $made['user'];
            }

            if ( is_wp_error( $user ) ) {
                return $user;
            }

            $sent = $this->joins->codes()->send( $email, $user, $name );

            return self::said( true === $sent ? array( 'state' => 'code', 'to' => $email ) : $sent );
        }

        public function rest_code( $request )
        {
            $for   = WordPlus_SDK_Joins::purpose( $request->get_param( 'for' ) );
            $email = self::email( $request );

            if ( is_wp_error( $email ) ) {
                return $email;
            }

            $already = $this->already( $email );

            if ( null !== $already ) {
                return self::said( $already );
            }

            $code = (string) preg_replace( '/\D/', '', is_scalar( $request->get_param( 'code' ) ) ? (string) $request->get_param( 'code' ) : '' );

            if ( 6 !== strlen( $code ) ) {
                return new WP_Error( 'join_code', __( 'Enter the six digits from the email.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'code' ) );
            }

            $may = $this->may( $for );

            if ( true !== $may ) {
                return $may;
            }

            $accounts = $this->joins->accounts();
            $checked  = $this->joins->codes()->check( $email, $code );

            if ( true !== $checked ) {
                if ( 'code_wrong' === $checked->get_error_code() ) {
                    $this->joins->logins()->failed( $email, $checked );
                }

                return $checked;
            }

            $user = $accounts->find( $email );

            if ( is_wp_error( $user ) ) {
                return $user;
            }

            if ( null === $user ) {
                $made = $this->make( $email, $this->joins->codes()->name( $email ), $for );

                if ( ! is_array( $made ) ) {
                    return $made;
                }

                $user = $made['user'];

                if ( $made['new'] ) {
                    $this->joins->owner()->proved( $user );

                    return self::said( $accounts->enter( $user, true, $for ) );
                }
            }

            if ( ! $accounts->by_code( $user ) ) {
                return WordPlus_SDK_Joins_Logins::log_in();
            }

            $strange = $this->joins->owner()->strange( $user );
            $in      = $strange ? $this->joins->logins()->blocked( $user, $code ) : $this->joins->logins()->let_in( $user, $code );

            if ( true !== $in ) {
                return $in;
            }

            if ( is_multisite() && ! is_user_member_of_blog( (int) $user->ID, get_current_blog_id() ) ) {
                $added = add_user_to_blog( get_current_blog_id(), (int) $user->ID, $accounts->role() );

                if ( is_wp_error( $added ) ) {
                    return WordPlus_SDK_Joins_Limits::busy();
                }
            }

            if ( $strange ) {
                $this->joins->owner()->settle( $user );
            } else {
                do_action( 'wordplus_address_confirmed', (int) $user->ID, (string) $user->user_email );
            }

            return self::said( $accounts->enter( $user, false, $for ) );
        }

        private function may( array $for )
        {
            $may = $this->joins->may( $for, true );

            if ( true !== $may ) {
                return $may;
            }

            $pay = $this->joins->payments();

            return $pay && 'test' === $pay->mode() && $pay->ready( 'test' ) && ! $pay->may_test( 0 ) ? WordPlus_SDK_Payments::refusal( 'payments_test_mode', 403 ) : true;
        }

        private function make( $email, $name, array $for )
        {
            $limits = $this->joins->limits();
            $place  = 'accounts:' . WordPlus_SDK_Joins_Limits::network();
            $wait   = $limits->take( $place, $limits->most( 'accounts' ), HOUR_IN_SECONDS );

            if ( is_wp_error( $wait ) ) {
                return $wait;
            }

            if ( $wait > 0 ) {
                return WordPlus_SDK_Joins_Limits::wait( 'join_accounts', $wait );
            }

            $most = $limits->most( 'site' );
            $wait = $most > 0 ? $limits->take( 'site', $most, HOUR_IN_SECONDS ) : 0;

            if ( 0 !== $wait ) {
                $limits->give_back( $place );

                if ( is_wp_error( $wait ) ) {
                    return $wait;
                }

                $this->joins->emails()->tell_full( $most );

                return WordPlus_SDK_Joins_Limits::wait( 'join_accounts', $wait );
            }

            $lock = $limits->lock( 'email:' . $email );
            $made = WordPlus_SDK_Joins_Limits::busy();
            $new  = false;

            if ( false !== $lock ) {
                try {
                    $made = $this->joins->accounts()->find( $email );

                    if ( null === $made ) {
                        $made = $this->joins->accounts()->make( $email, $name, $for );
                        $new  = ! is_wp_error( $made );
                    }
                } finally {
                    $limits->unlock( $lock );
                }
            }

            if ( ! $new ) {
                $limits->give_back( $place );
                $most > 0 && $limits->give_back( 'site' );
            }

            return is_wp_error( $made ) ? $made : array( 'user' => $made, 'new' => $new );
        }

        private function already( $email )
        {
            $id = get_current_user_id();
            $id = $id > 0 ? $id : $this->joins->owner()->current( (int) wp_validate_auth_cookie( '', 'logged_in' ) );

            if ( $id <= 0 ) {
                return null;
            }

            $user = get_user_by( 'id', $id );

            if ( $user && strtolower( (string) $user->user_email ) === $email ) {
                wp_set_current_user( $id );

                return $this->joins->accounts()->answer( $user, (string) wp_create_nonce( 'wp_rest' ) );
            }

            return new WP_Error( 'join_signed_in', __( 'You are logged in already. Load the page again to go on.', 'wordplus-sdk' ), array( 'status' => 409, 'reload' => true ) );
        }

        private function spam( $request )
        {
            $antispam = $this->joins->sdk()->antispam();

            if ( ! $antispam ) {
                return true;
            }

            $passed = $antispam->verify( WordPlus_SDK_Joins::SITUATION, 'builtin', self::text( $request, WordPlus_SDK_Antispam::FIELD ), self::text( $request, WordPlus_SDK_Antispam::PROOF ) );

            return is_wp_error( $passed ) ? new WP_Error( $passed->get_error_code(), $passed->get_error_message(), array( 'status' => 400 ) ) : true;
        }

        private function takes( $email )
        {
            $antispam = $this->joins->sdk()->antispam();
            $taken    = $antispam ? $antispam->check_email( $email ) : true;

            return is_wp_error( $taken ) ? new WP_Error( 'join_email', $taken->get_error_message(), array( 'status' => 400, 'field' => 'email' ) ) : true;
        }

        private static function text( $request, $name )
        {
            $value = $request->get_param( $name );

            return is_scalar( $value ) ? (string) $value : '';
        }

        private static function email( $request )
        {
            $email = strtolower( trim( self::text( $request, 'email' ) ) );

            if ( '' === $email || strlen( $email ) > 100 || ! is_email( $email ) || sanitize_email( $email ) !== $email ) {
                return new WP_Error( 'join_email', __( 'Enter your email address.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'email' ) );
            }

            return $email;
        }

        private static function name( $request, $needed )
        {
            $name = trim( (string) preg_replace( '/\s+/u', ' ', sanitize_text_field( self::text( $request, 'name' ) ) ) );
            $name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );

            if ( '' === $name ) {
                return ! $needed ? '' : new WP_Error( 'join_name', __( 'Enter your name.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'name' ) );
            }

            if ( preg_match( '#://|www\.|@#i', $name ) ) {
                return new WP_Error( 'join_name', __( 'Enter your name without an address or a link.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'name' ) );
            }

            return $name;
        }

        private static function said( $answer )
        {
            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            $response = new WP_REST_Response( $answer );
            $response->header( 'Cache-Control', 'no-store, private' );

            return $response;
        }
    }
}
