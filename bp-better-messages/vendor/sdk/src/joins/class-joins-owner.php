<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-joins-asked.php';

if ( ! class_exists( 'WordPlus_SDK_Joins_Owner' ) ) {
    final class WordPlus_SDK_Joins_Owner
    {
        const HELD = 'wordplus_join_held';

        const DISOWNED = 'wordplus_join_disowned';

        const WAS = 'wordplus_join_was';

        const MAKER = 'wordplus_join_maker';

        const HOLD = 43200;

        const ASK_FIRST = 'wordplus_join_no_';

        const ASK_FIRST_FOR = 7776000;

        const STEPS = 'wordplus_join_steps';

        const STEPS_AGAIN = array( 300, 1800, 7200, 21600 );

        private $joins;

        private $moving = false;

        private $undo = null;

        private $renew = null;

        private $proving = 0;

        private $wished = 0;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function settle( $user, $token = '', $chosen = false, $tell = true )
        {
            $id    = (int) $user->ID;
            $token = (string) $token;

            if ( ! $this->strange( $user ) ) {
                $this->proved( $user, $tell );

                return;
            }

            if ( '' === $token || ! $this->made_in( $id, $token ) ) {
                $before = $this->proved_before( $id );
                $since  = time();

                $this->held( $user ) || $this->joins->question()->arise( $id );
                $this->end_ways_in( $user, $chosen, $token, array( 'since' => $since, 'keeps' => false ) );
                $this->tell_taken_over( $id, $before );
            } else {
                WP_Session_Tokens::get_instance( $id )->destroy_others( $token );
            }

            delete_user_meta( $id, self::HELD );
            $this->joins->cleaner()->keep( $id );
            $this->proved( $user, $tell );
        }

        private function proved_before( $id )
        {
            return '' !== (string) get_user_meta( (int) $id, WordPlus_SDK_Joins::CONFIRMED, true );
        }

        private function tell_taken_over( $id, $before )
        {
            do_action( 'wordplus_join_taken_over', (int) $id, (bool) $before );
        }

        public function proved( $user, $tell = true )
        {
            update_user_meta( (int) $user->ID, WordPlus_SDK_Joins::CONFIRMED, strtolower( trim( (string) $user->user_email ) ) );

            if ( $tell ) {
                do_action( 'wordplus_address_confirmed', (int) $user->ID, (string) $user->user_email );
            }
        }

        private function made_in( $id, $token )
        {
            $session = WP_Session_Tokens::get_instance( $id )->get( $token );

            return is_array( $session ) && ! empty( $session[ self::MAKER ] );
        }

        private function end_ways_in( $user, $chosen, $token, array $rest )
        {
            $id = (int) $user->ID;

            if ( '' === $token ) {
                WP_Session_Tokens::get_instance( $id )->destroy_all();
            } else {
                WP_Session_Tokens::get_instance( $id )->destroy_others( $token );
            }

            wp_set_password( wp_generate_password( 32, true, true ), $id );

            if ( ! $chosen ) {
                update_user_meta( $id, WordPlus_SDK_Joins::NO_PASSWORD, 1 );

                if ( '' !== $token && ! headers_sent() ) {
                    wp_set_auth_cookie( $id, true, '', $token );
                }
            }

            $this->end_second_steps( $user );
            $this->end_left( $user, $rest );
        }

        private function end_left( $user, $rest = null )
        {
            $left = $this->joins->left();
            $wait = array();

            if ( ! $left->end_ways_in( $user ) ) {
                $wait['ways'] = true;
            }

            if ( null !== $rest && ! $left->end_rest( $user, $rest['since'], $rest['keeps'] ) ) {
                $wait['rest'] = true;
            }

            if ( $wait ) {
                $left->later( (int) $user->ID, $wait + (array) $rest );
            } elseif ( null !== $rest ) {
                $left->forget( (int) $user->ID );
            }
        }

        public function proving( $user, callable $do )
        {
            wp_set_password( wp_generate_password( 32, true, true ), (int) $user->ID );
            update_user_meta( (int) $user->ID, WordPlus_SDK_Joins::NO_PASSWORD, 1 );
            $this->end_second_steps( $user );
            $this->proving = (int) $user->ID;

            try {
                return $do();
            } finally {
                $this->proving = 0;
            }
        }

        private function end_second_steps( $user )
        {
            $id = (int) $user->ID;

            foreach ( array_keys( (array) get_user_meta( $id ) ) as $key ) {
                if ( 0 === strpos( (string) $key, '_two_factor_' ) || 0 === strpos( (string) $key, 'wp_2fa_' ) || 0 === strpos( (string) $key, 'itsec_two_factor_' ) ) {
                    delete_user_meta( $id, $key );
                }
            }

            if ( is_callable( array( '\WordfenceLS\Controller_Users', 'shared' ) ) ) {
                $wordfence = \WordfenceLS\Controller_Users::shared();

                if ( is_object( $wordfence ) && method_exists( $wordfence, 'deactivate_2fa' ) ) {
                    $wordfence->deactivate_2fa( $user );
                }
            }

            $this->end_two_factor( $user, 0 );
        }

        private function two_factor()
        {
            $sign_in = $this->joins->sdk()->sign_in();
            $steps   = $sign_in && method_exists( $sign_in, 'two_factor' ) ? $sign_in->two_factor() : null;

            return is_object( $steps ) && method_exists( $steps, 'turn_off' ) ? $steps : null;
        }

        private function end_two_factor( $user, $try )
        {
            $id    = (int) $user->ID;
            $steps = $this->two_factor();

            if ( ! $steps ) {
                return;
            }

            if ( ! is_wp_error( $steps->turn_off( $user, 'address' ) ) ) {
                delete_user_meta( $id, self::STEPS );

                return;
            }

            get_user_meta( $id, self::STEPS, true ) || update_user_meta( $id, self::STEPS, time() );

            if ( null !== $try ) {
                wp_schedule_single_event( time() + self::STEPS_AGAIN[ min( (int) $try, count( self::STEPS_AGAIN ) - 1 ) ], 'wordplus_join_steps', array( $id, (int) $try + 1 ) );
            }
        }

        public function steps_again( $user, $try = null )
        {
            $since = (int) get_user_meta( (int) $user->ID, self::STEPS, true );
            $steps = $since > 0 ? $this->two_factor() : null;

            if ( ! $steps ) {
                return;
            }

            $state = $steps->state( $user );

            if ( is_array( $state ) && max( (int) ( $state['on'] ?? 0 ), (int) ( $state['app']['added'] ?? 0 ) ) > $since ) {
                delete_user_meta( (int) $user->ID, self::STEPS );

                return;
            }

            $this->end_two_factor( $user, $try );
        }

        public function waits( $user )
        {
            return $this->joins->made_here( $user ) && ! $this->joins->confirmed( $user ) && ! $this->disowned( $user );
        }

        public function strange( $user )
        {
            return $this->waits( $user ) && ( $this->held( $user ) > 0 || '' === (string) get_user_meta( (int) $user->ID, WordPlus_SDK_Joins::CONFIRMED, true ) );
        }

        public function address_confirmed( $id, $email )
        {
            $user = get_user_by( 'id', (int) $id );

            if ( ! $user || strtolower( trim( (string) $email ) ) !== strtolower( trim( (string) $user->user_email ) ) || ! $this->waits( $user ) ) {
                return;
            }

            $this->settle( $user, (int) get_current_user_id() === (int) $id ? (string) wp_get_session_token() : '', false, false );
        }

        public function password_reset( $user )
        {
            $this->undo  = null;
            $this->renew = null;

            if ( ! is_object( $user ) ) {
                return;
            }

            delete_user_meta( (int) $user->ID, WordPlus_SDK_Joins::NO_PASSWORD );

            if ( ! $this->waits( $user ) ) {
                return;
            }

            $id = (int) $user->ID;
            $me = (int) get_current_user_id();

            if ( $me > 0 && ! $this->by_link( $user ) ) {
                $this->undo = array( 'user' => $id, 'was' => (string) get_user_meta( $id, WordPlus_SDK_Joins::CONFIRMED, true ) );

                return;
            }

            $token = $me === $id ? (string) wp_get_session_token() : '';

            if ( '' !== $token ) {
                $this->renew = array( 'user' => $id, 'token' => $token );
            }

            $this->settle( $user, $token, true );
        }

        public function password_reset_done( $user )
        {
            if ( null === $this->undo || ! is_object( $user ) || (int) $user->ID !== $this->undo['user'] ) {
                return;
            }

            if ( '' === $this->undo['was'] ) {
                delete_user_meta( $this->undo['user'], WordPlus_SDK_Joins::CONFIRMED );
            } else {
                update_user_meta( $this->undo['user'], WordPlus_SDK_Joins::CONFIRMED, $this->undo['was'] );
            }

            $this->undo = null;
        }

        public function password_is_new( $user )
        {
            if ( null !== $this->renew && is_object( $user ) && (int) $user->ID === $this->renew['user'] && ! headers_sent() ) {
                wp_set_auth_cookie( $this->renew['user'], true, '', $this->renew['token'] );
            }

            $this->renew = null;
        }

        private function by_link( $user )
        {
            $keys = array();

            foreach ( array( 'rp_key', 'reset_key', 'key' ) as $name ) {
                $keys[] = WordPlus_SDK_Joins_Asked::given( $name );
            }

            foreach ( $_COOKIE as $name => $value ) {
                if ( 0 === strpos( (string) $name, 'wp-resetpass-' ) && is_string( $value ) && false !== strpos( $value, ':' ) ) {
                    $keys[] = substr( strrchr( sanitize_text_field( wp_unslash( $value ) ), ':' ), 1 );
                }
            }

            foreach ( array_filter( $keys ) as $key ) {
                $found = check_password_reset_key( $key, (string) $user->user_login );

                if ( $found instanceof WP_User && (int) $found->ID === (int) $user->ID ) {
                    return true;
                }
            }

            return false;
        }

        private function keeps_address( $user, $email )
        {
            $id = (int) $user->ID;

            if ( $this->moving || strtolower( trim( (string) $email ) ) === strtolower( trim( (string) $user->user_email ) ) || ( ! $this->strange( $user ) && ! $this->disowned( $user ) ) ) {
                return false;
            }

            $me = (int) get_current_user_id();

            return ! ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || ( $me > 0 && $me !== $id && current_user_can( 'edit_user', $id ) ) );
        }

        public function user_data( $data, $id )
        {
            $user = get_user_by( 'id', (int) $id );

            if ( $user && is_array( $data ) && isset( $data['user_email'] ) && $this->keeps_address( $user, $data['user_email'] ) ) {
                $data['user_email'] = (string) $user->user_email;
            }

            return $data;
        }

        public function wished( $user )
        {
            // phpcs:disable WordPress.Security.NonceVerification.Missing
            $email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : null;

            if ( null !== $email && $this->keeps_address( $user, $email ) ) {
                $this->wished   = (int) $user->ID;
                $_POST['email'] = wp_slash( (string) $user->user_email );
            }
            // phpcs:enable

            return $this->wished === (int) $user->ID;
        }

        public function takes_no_wish( $user, $wish )
        {
            $email = is_array( $wish ) ? ( $wish['newemail'] ?? null ) : $wish;

            return is_string( $email ) && $this->keeps_address( $user, $email );
        }

        public static function address_stays()
        {
            return __( 'Confirm your address first, then you can change it.', 'wordplus-sdk' );
        }

        public function tells_change( $tells, $old, $new )
        {
            $user = get_user_by( 'id', (int) ( $old['ID'] ?? 0 ) );

            return $this->moving || ( $user && $this->keeps_address( $user, $new['user_email'] ?? '' ) ) ? false : $tells;
        }

        public function profile_errors( $errors, $update, $changed )
        {
            $user = $update && is_object( $changed ) ? get_user_by( 'id', (int) ( $changed->ID ?? 0 ) ) : false;

            if ( $user && is_wp_error( $errors ) && ( $this->wished === (int) $user->ID || ( isset( $changed->user_email ) && $this->keeps_address( $user, $changed->user_email ) ) ) ) {
                $errors->add( 'join_address', self::address_stays(), array( 'form-field' => 'email' ) );
            }
        }

        public function held( $user )
        {
            return (int) get_user_meta( WordPlus_SDK_Joins::id( $user ), self::HELD, true );
        }

        public function hold( $user )
        {
            if ( ! $this->held( $user ) ) {
                update_user_meta( (int) $user->ID, self::HELD, time() );
            }

            $this->end_left( $user );
        }

        public function asks( $user )
        {
            return $this->held( $user ) > 0 && $this->waits( $user );
        }

        public function current( $id )
        {
            $user = get_user_by( 'id', (int) $id );

            if ( ! $user ) {
                return (int) $id;
            }

            if ( $this->disowned( $user ) ) {
                return 0;
            }

            if ( $this->held( $user ) > 0 && $this->held( $user ) < time() - self::HOLD && $this->waits( $user ) ) {
                WP_Session_Tokens::get_instance( (int) $id )->destroy_all();

                return 0;
            }

            return (int) $id;
        }

        public function authenticate( $user )
        {
            if ( $this->disowned( $user ) ) {
                return new WP_Error( 'join_disowned', __( 'This account is closed.', 'wordplus-sdk' ) );
            }

            if ( $this->proving === (int) $user->ID ) {
                return $user;
            }

            if ( $this->asks( $user ) ) {
                return new WP_Error( 'join_held', __( 'Choose a password by email first: press “Lost your password?”.', 'wordplus-sdk' ) );
            }

            $this->steps_again( $user );

            return $user;
        }

        public function disowned( $user )
        {
            return (int) get_user_meta( WordPlus_SDK_Joins::id( $user ), self::DISOWNED, true );
        }

        public function disown( $user )
        {
            $id     = (int) $user->ID;
            $limits = $this->joins->limits();
            $lock   = $limits->lock( 'own:' . $id );

            if ( false === $lock ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            try {
                clean_user_cache( $id );
                wp_cache_delete( $id, 'user_meta' );
                $user = get_user_by( 'id', $id );

                if ( $user && $this->has_address_left( $user ) ) {
                    return $this->let_go( $user ) ? true : WordPlus_SDK_Joins_Limits::busy();
                }

                if ( ! $user || ! $this->waits( $user ) ) {
                    return false;
                }

                $email  = strtolower( trim( (string) $user->user_email ) );
                $before = $this->proved_before( $id );

                update_user_meta( $id, self::WAS, $this->address_key( $email ) );
                update_user_meta( $id, self::DISOWNED, time() );

                if ( ! $this->disowned( $user ) ) {
                    return WordPlus_SDK_Joins_Limits::busy();
                }

                $rest = array( 'since' => time(), 'keeps' => $before );

                $this->end_ways_in( $user, false, '', $rest );
                delete_user_meta( $id, self::HELD );
                $this->joins->question()->forget( $id );
                set_site_transient( self::ASK_FIRST . $this->address_key( $email ), 1, self::ASK_FIRST_FOR );

                $free = $this->let_go( $user );

                if ( ! $free ) {
                    $left = get_user_meta( $id, WordPlus_SDK_Joins_Left::LEFT, true );
                    $this->joins->left()->later( $id, array( 'address' => true ) + ( is_array( $left ) ? $left : $rest ) );
                }
            } finally {
                $limits->unlock( $lock );
            }

            $ends = $this->joins->plans()->later( $id );
            $this->joins->cards()->end( $id );
            $this->tell_taken_over( $id, $before );

            do_action( 'wordplus_join_disowned', $id, $before );

            $this->joins->emails()->tell_owner( $id, $email, $ends );

            return $free ? true : WordPlus_SDK_Joins_Limits::busy();
        }

        public function has_address_left( $user )
        {
            $email = trim( (string) $user->user_email );

            return '' !== $email && $this->disowned( $user ) > 0 && hash_equals( $this->was( $user ), $this->address_key( $email ) );
        }

        public function let_go( $user )
        {
            global $wpdb;

            $id = (int) $user->ID;

            if ( ! $this->has_address_left( $user ) ) {
                return true;
            }

            $this->moving = true;

            try {
                wp_update_user( array( 'ID' => $id, 'user_email' => '' ) );
            } finally {
                $this->moving = false;
            }

            clean_user_cache( $id );
            $user = get_user_by( 'id', $id );

            if ( $user && $this->has_address_left( $user ) ) {
                $wpdb->update( $wpdb->users, array( 'user_email' => '' ), array( 'ID' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                clean_user_cache( $user );
                $user = get_user_by( 'id', $id );
            }

            return ! $user || ! $this->has_address_left( $user );
        }

        public function let_back( $user )
        {
            delete_user_meta( WordPlus_SDK_Joins::id( $user ), self::DISOWNED );
            delete_user_meta( WordPlus_SDK_Joins::id( $user ), self::WAS );
            $this->joins->left()->forget( WordPlus_SDK_Joins::id( $user ) );
        }

        public function was( $user )
        {
            return (string) get_user_meta( WordPlus_SDK_Joins::id( $user ), self::WAS, true );
        }

        public function asks_first( $email )
        {
            return (bool) get_site_transient( self::ASK_FIRST . $this->address_key( $email ) );
        }

        public function address_key( $email )
        {
            return substr( hash_hmac( 'sha256', strtolower( trim( (string) $email ) ), wp_salt( 'nonce' ) ), 0, 32 );
        }
    }
}
