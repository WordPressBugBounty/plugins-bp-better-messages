<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Codes' ) ) {
    final class WordPlus_SDK_Joins_Codes
    {
        const COOKIE = 'wordplus_join';

        const NAMES = 'wordplus_join_as_';

        const KNOWN = 'wordplus_join_known';

        const KNOWN_FOR = 15552000;

        const QUIET = 'wordplus_join_quiet_';

        const QUIET_FOR = 31536000;

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function send( $email, $user, $name, $in = false )
        {
            $verification = $this->joins->sdk()->verification();
            $limits       = $this->joins->limits();

            if ( ! $verification ) {
                return WordPlus_SDK_Joins::closed();
            }

            $subject = self::subject( $email, $this->mark( true ) );

            if ( ! $verification->can_resend( $subject ) ) {
                return true;
            }

            $known = $user && $this->knows( $user );

            if ( ! $known && $this->is_quiet( $email ) ) {
                return new WP_Error( 'join_quiet', __( 'Whoever has this address wants no codes by email. Log in with a password, or use another address.', 'wordplus-sdk' ), array( 'status' => 403, 'field' => 'email' ) );
            }

            $counted = $this->count( $email, $known );

            if ( true !== $counted ) {
                return $counted;
            }

            $minutes = $limits->most( 'minutes' );
            $code    = $verification->api() >= 3 ? $verification->code( $subject, 6, $minutes * MINUTE_IN_SECONDS ) : $verification->code( $subject );

            set_transient( self::names( $subject ), $name, $minutes * MINUTE_IN_SECONDS );

            $by_code  = $in || ! $user || $this->joins->accounts()->by_code( $user );
            $switched = $user && function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( (int) $user->ID );

            try {
                $sent = WordPlus_SDK::for_who_asked( function () use ( $email, $code, $minutes, $by_code ) {
                    return $by_code ? $this->mail_code( $email, $code, $minutes ) : $this->mail_log_in( $email );
                } );
            } finally {
                if ( $switched ) {
                    restore_previous_locale();
                }
            }

            if ( true !== $sent ) {
                $verification->forget_code( $subject );

                return new WP_Error( 'join_mail', __( 'The email couldn’t be sent. Try again in a moment.', 'wordplus-sdk' ), array( 'status' => 503, 'field' => 'email' ) );
            }

            return true;
        }

        private function count( $email, $known )
        {
            $limits  = $this->joins->limits();
            $network = WordPlus_SDK_Joins_Limits::network();
            $counts  = array( array( 'codes:' . $network, 'codes_from', HOUR_IN_SECONDS ) );
            $taken   = array();

            if ( $known ) {
                array_push( $counts, array( 'code:known:' . $email, 'codes', HOUR_IN_SECONDS ), array( 'day:known:' . $email, 'codes_day', DAY_IN_SECONDS ) );
            } else {
                array_push(
                    $counts,
                    array( 'code:' . $email . '|' . $network, 'codes_each', HOUR_IN_SECONDS ),
                    array( 'day:' . $email . '|' . $network, 'codes_each_day', DAY_IN_SECONDS ),
                    array( 'code:' . $email, 'codes', HOUR_IN_SECONDS ),
                    array( 'day:' . $email, 'codes_day', DAY_IN_SECONDS )
                );
            }

            foreach ( $counts as $count ) {
                $wait = $limits->take( $count[0], $limits->most( $count[1] ), $count[2] );

                if ( 0 === $wait ) {
                    $taken[] = $count[0];

                    continue;
                }

                foreach ( $taken as $key ) {
                    $limits->give_back( $key );
                }

                return is_wp_error( $wait ) ? $wait : WordPlus_SDK_Joins_Limits::wait( 'join_codes', $wait );
            }

            return true;
        }

        public function check( $email, $code )
        {
            $verification = $this->joins->sdk()->verification();
            $limits       = $this->joins->limits();

            if ( ! $verification ) {
                return WordPlus_SDK_Joins::closed();
            }

            $mark = $this->mark( false );

            if ( '' === $mark ) {
                return new WP_Error( 'code_none', __( 'That code has expired. Ask for a new one.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'code' ) );
            }

            $lock = $limits->lock( 'code:' . $email );

            if ( false === $lock ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            try {
                $subject = self::subject( $email, $mark );
                $checked = $verification->api() >= 3 ? $verification->check_code( $subject, $code, $limits->most( 'tries' ) ) : $verification->check_code( $subject, $code );
            } finally {
                $limits->unlock( $lock );
            }

            if ( true === $checked ) {
                return true;
            }

            $data = $checked->get_error_data();

            return new WP_Error( $checked->get_error_code(), $checked->get_error_message(), array_merge( is_array( $data ) ? $data : array(), array( 'status' => 400, 'field' => 'code' ) ) );
        }

        public function name( $email )
        {
            $key  = self::names( self::subject( $email, $this->mark( false ) ) );
            $name = get_transient( $key );
            delete_transient( $key );

            return is_string( $name ) ? $name : '';
        }

        private function mark( $make )
        {
            $kept = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

            if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $kept ) ) {
                if ( ! $make ) {
                    return '';
                }

                $kept                    = wp_generate_password( 32, false );
                $_COOKIE[ self::COOKIE ] = $kept;

                if ( ! headers_sent() ) {
                    self::set_cookie( self::COOKIE, $kept, 0 );
                }
            }

            return substr( hash_hmac( 'sha256', 'join|' . $kept, wp_salt( 'nonce' ) ), 0, 32 );
        }

        private function knows( $user )
        {
            $kept = isset( $_COOKIE[ self::KNOWN ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::KNOWN ] ) ) : '';

            return '' !== $kept && $this->joins->confirmed( $user ) && hash_equals( self::known_mark( $user ), $kept );
        }

        public function know( $user )
        {
            $user = $this->joins->confirmed( $user ) ? get_user_by( 'id', (int) $user->ID ) : false;

            if ( ! $user || headers_sent() ) {
                return;
            }

            $mark                   = self::known_mark( $user );
            $_COOKIE[ self::KNOWN ] = $mark;
            self::set_cookie( self::KNOWN, $mark, time() + self::KNOWN_FOR );
        }

        private static function known_mark( $user )
        {
            return substr( hash_hmac( 'sha256', 'join-known|' . (int) $user->ID . '|' . $user->user_pass, wp_salt( 'auth' ) ), 0, 40 );
        }

        public function is_quiet( $email )
        {
            return $this->is_quiet_key( $this->joins->owner()->address_key( $email ) );
        }

        public function is_quiet_key( $key )
        {
            return (bool) get_site_transient( self::QUIET . $key );
        }

        public function quiet( $key, $on )
        {
            return (bool) ( $on ? set_site_transient( self::QUIET . $key, time(), self::QUIET_FOR ) : delete_site_transient( self::QUIET . $key ) );
        }

        private static function set_cookie( $name, $value, $expires )
        {
            setcookie( $name, $value, array(
                'expires'  => $expires,
                'path'     => defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
                'domain'   => defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '',
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ) );
        }

        private static function subject( $email, $mark )
        {
            return 'wordplus/join:' . $email . ':' . $mark;
        }

        private static function names( $subject )
        {
            return self::NAMES . substr( hash_hmac( 'sha256', $subject, wp_salt( 'nonce' ) ), 0, 32 );
        }

        private function mail_code( $to, $code, $minutes )
        {
            $site = self::site();
            /* translators: 1: a six-digit code, 2: the site's name */
            $subject = sprintf( __( '%1$s is your code for %2$s', 'wordplus-sdk' ), $code, $site );
            /* translators: %d: minutes */
            $lasts  = sprintf( _n( 'Type it where you were asked for it. It works for %d minute, once.', 'Type it where you were asked for it. It works for %d minutes, once.', $minutes, 'wordplus-sdk' ), $minutes );
            $ignore = __( 'If you didn’t ask for it, you can ignore this email: nobody gets in without the code.', 'wordplus-sdk' );
            list( $quiet, $stop ) = $this->no_more( $to );

            return $this->mail( $to, $subject, array(
                array( 'type' => 'stats', 'items' => array( array( 'value' => $code, 'label' => __( 'Your code', 'wordplus-sdk' ) ) ) ),
                array( 'type' => 'text', 'text' => $lasts ),
                array( 'type' => 'note', 'text' => $ignore ),
                $quiet,
            ), array(), array( sprintf( '%s: %s', __( 'Your code', 'wordplus-sdk' ), $code ), $lasts, $ignore, $stop ) );
        }

        private function no_more( $to )
        {
            $url  = $this->joins->pages()->quiet_link( $to );
            $text = __( 'Somebody else keeps asking for codes with your address?', 'wordplus-sdk' );
            $link = __( 'Get no more of these emails', 'wordplus-sdk' );

            return array(
                array( 'type' => 'quiet', 'text' => $text . ' {link}', 'label' => $link, 'url' => $url ),
                $text . ' ' . $link . ': ' . $url,
            );
        }

        private function mail_log_in( $to )
        {
            $site = self::site();
            /* translators: %s: the site's name */
            $subject = sprintf( __( 'Log in to %s first', 'wordplus-sdk' ), $site );
            /* translators: %s: the site's name */
            $text   = sprintf( __( 'Somebody wanted to go on with this address on %s. Your account doesn’t work with codes by email, so log in on the site and try again.', 'wordplus-sdk' ), $site );
            $ignore = __( 'If that wasn’t you, you can ignore this email: nobody got in.', 'wordplus-sdk' );
            list( $quiet, $stop ) = $this->no_more( $to );

            return $this->mail( $to, $subject, array(
                array( 'type' => 'text', 'text' => $text ),
                array( 'type' => 'note', 'text' => $ignore ),
                $quiet,
            ), array( 'label' => __( 'Log in', 'wordplus-sdk' ), 'url' => wp_login_url() ), array( $text, wp_login_url(), $ignore, $stop ) );
        }

        public function mail( $to, $subject, array $blocks, array $button, array $lines, $heading = '' )
        {
            $site  = self::site();
            $email = function_exists( 'wordplus_email' ) ? wordplus_email() : null;

            if ( ! $email ) {
                return (bool) wp_mail( $to, $subject, implode( "\n\n", $lines ) );
            }

            $drawn = $email->render( array(
                'title'     => $subject,
                'preheader' => $subject,
                'brand'     => array( 'name' => $site, 'url' => home_url( '/' ) ),
                'heading'   => '' !== $heading ? $heading : ( $button ? $subject : __( 'Your code', 'wordplus-sdk' ) ),
                'blocks'    => $blocks,
                'button'    => $button,
                'footer'    => array(),
            ) );

            return (bool) wp_mail( $to, $subject, $drawn['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
        }

        private static function site()
        {
            return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        }
    }
}
