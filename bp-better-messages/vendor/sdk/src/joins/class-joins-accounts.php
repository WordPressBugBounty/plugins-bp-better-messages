<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Accounts' ) ) {
    final class WordPlus_SDK_Joins_Accounts
    {
        const STAFF = array(
            'edit_posts', 'edit_pages', 'edit_others_posts', 'publish_posts', 'moderate_comments', 'manage_categories', 'manage_options', 'manage_woocommerce',
            'list_users', 'create_users', 'edit_users', 'promote_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'edit_themes',
            'edit_theme_options', 'edit_files', 'import', 'export', 'unfiltered_html', 'manage_network',
        );

        const SITES = 50;

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function find( $email )
        {
            global $wpdb;

            $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT ID AS id FROM %i WHERE user_email = %s ORDER BY ID LIMIT 1", $wpdb->users, $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

            if ( is_wp_error( $rows ) ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            if ( ! $rows ) {
                return null;
            }

            $user = get_user_by( 'id', (int) $rows[0]->id );

            if ( ! $user ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            if ( $this->joins->owner()->has_address_left( $user ) ) {
                return $this->joins->owner()->let_go( $user ) ? null : WordPlus_SDK_Joins_Limits::busy();
            }

            return $user;
        }

        public function by_code( $user )
        {
            $may = ! $this->staff( $user ) && ( $this->joins->owner()->strange( $user ) || ( ! $this->second_step( $user ) && $this->way_in( $user ) ) );

            return (bool) apply_filters( 'wordplus_join_by_code', $may, $user ) && $may;
        }

        public function staff( $user )
        {
            $id = (int) $user->ID;

            if ( $this->edits( $id ) || ( is_multisite() && is_super_admin( $id ) ) ) {
                return true;
            }

            if ( ! is_multisite() ) {
                return false;
            }

            $sites = get_blogs_of_user( $id, true );

            if ( count( $sites ) > self::SITES ) {
                return true;
            }

            foreach ( $sites as $site ) {
                if ( (int) $site->userblog_id === (int) get_current_blog_id() ) {
                    continue;
                }

                switch_to_blog( (int) $site->userblog_id );

                try {
                    if ( $this->edits( $id ) ) {
                        return true;
                    }
                } finally {
                    restore_current_blog();
                }
            }

            return false;
        }

        private function edits( $id )
        {
            foreach ( self::STAFF as $capability ) {
                if ( user_can( $id, $capability ) ) {
                    return true;
                }
            }

            return false;
        }

        private function second_step( $user )
        {
            return class_exists( 'Two_Factor_Core' ) && method_exists( 'Two_Factor_Core', 'is_user_using_two_factor' ) && Two_Factor_Core::is_user_using_two_factor( (int) $user->ID );
        }

        private function way_in( $user )
        {
            $sign_in = $this->joins->sdk()->sign_in();

            if ( ! $sign_in ) {
                return true;
            }

            if ( $this->joins->made_here( $user ) ) {
                return ! $this->by_the_ways( $user ) || $sign_in->email_code()->may_use( $user );
            }

            return $sign_in->on_for( WordPlus_SDK_Sign_In::PASSWORD, $user ) || $sign_in->email_code()->may_use( $user );
        }

        public function by_the_ways( $user )
        {
            return 'ways' === $this->joins->settings()['codes'] && $this->joins->made_here( $user ) && ! get_user_meta( (int) $user->ID, WordPlus_SDK_Joins::NO_PASSWORD, true ) && ! $this->joins->owner()->strange( $user );
        }

        public function make( $email, $name, array $for )
        {
            $login = '';

            for ( $try = 0; $try < 5; $try++ ) {
                $login = 'guest-' . strtolower( wp_generate_password( 10, false ) );

                if ( ! username_exists( $login ) ) {
                    break;
                }
            }

            $name = '' !== (string) $name ? (string) $name : self::unnamed();
            $role = $this->role();
            $ours = array(
                'user_login' => $login,
                'user_email' => $email,
                'user_pass'  => wp_generate_password( 32, true, true ),
            );
            $args = array_merge( $ours, array(
                'user_nicename' => $login,
                'display_name'  => $name,
                'nickname'      => $name,
                'role'          => $role,
            ) );

            $given = apply_filters( 'wordplus_join_account', $args, $for );
            $args  = array_merge( $args, is_array( $given ) ? $given : array(), $ours );
            unset( $args['ID'], $args['user_registered'], $args['user_activation_key'] );

            $args['role']       = $this->no_more_than( isset( $args['role'] ) && is_string( $args['role'] ) ? $args['role'] : $role, $role );
            $args['meta_input'] = array_merge( isset( $args['meta_input'] ) && is_array( $args['meta_input'] ) ? $args['meta_input'] : array(), array(
                WordPlus_SDK_Joins::MADE        => time(),
                WordPlus_SDK_Joins::NO_PASSWORD => 1,
                self::WITH                      => self::browser(),
            ) );
            unset( $args['meta_input'][ WordPlus_SDK_Joins::CONFIRMED ] );

            $role = $args['role'];

            if ( is_multisite() ) {
                if ( function_exists( 'is_email_address_unsafe' ) && is_email_address_unsafe( $email ) ) {
                    return new WP_Error( 'join_email', __( 'Addresses at that domain can’t be used here.', 'wordplus-sdk' ), array( 'status' => 400, 'field' => 'email' ) );
                }

                unset( $args['role'] );
            }

            $id = wp_insert_user( $args );

            if ( is_wp_error( $id ) ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            $id = (int) $id;

            if ( ! $this->joins->made_here( $id ) ) {
                update_user_meta( $id, WordPlus_SDK_Joins::MADE, time() );
                update_user_meta( $id, WordPlus_SDK_Joins::NO_PASSWORD, 1 );

                if ( ! $this->joins->made_here( $id ) ) {
                    return WordPlus_SDK_Joins_Limits::busy();
                }
            }

            if ( is_multisite() ) {
                add_user_to_blog( get_current_blog_id(), $id, $role );
            }

            $this->joins->emails()->later( $id );
            $this->joins->cleaner()->plan( true );

            $user = get_user_by( 'id', $id );

            return $user ? $user : WordPlus_SDK_Joins_Limits::busy();
        }

        private static function unnamed()
        {
            /* translators: %s: four digits, so that two guests can be told apart */
            return sprintf( __( 'Guest %s', 'wordplus-sdk' ), wp_rand( 1000, 9999 ) );
        }

        const WITH = 'wordplus_join_with';

        public function made_with( $user )
        {
            $with    = get_user_meta( (int) $user->ID, self::WITH, true );
            $browser = is_array( $with ) ? (string) ( $with['browser'] ?? '' ) : '';
            $system  = is_array( $with ) ? (string) ( $with['system'] ?? '' ) : '';

            if ( '' === $browser || '' === $system ) {
                return $browser . $system;
            }

            /* translators: 1: a browser, as Chrome, 2: what it runs on, as Windows or iPhone */
            return sprintf( __( '%1$s on %2$s', 'wordplus-sdk' ), $browser, $system );
        }

        private static function browser()
        {
            $agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
            $found = array( 'browser' => '', 'system' => '' );
            $known = array(
                'browser' => array( 'Edge' => 'Edg[AiOS]*/', 'Opera' => 'OPR/', 'Samsung Internet' => 'SamsungBrowser/', 'Firefox' => 'Firefox/|FxiOS/', 'Chrome' => 'Chrome/|CriOS/', 'Safari' => 'Safari/' ),
                'system'  => array( 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac' => 'Macintosh', 'ChromeOS' => 'CrOS', 'Linux' => 'Linux' ),
            );

            foreach ( $known as $what => $names ) {
                foreach ( $names as $name => $sign ) {
                    if ( preg_match( '#' . $sign . '#', $agent ) ) {
                        $found[ $what ] = $name;
                        break;
                    }
                }
            }

            return $found;
        }

        public function role()
        {
            $role = (string) get_option( 'default_role' );

            if ( '' !== $role && $this->plain_role( $role ) ) {
                return $role;
            }

            return $this->plain_role( 'subscriber' ) ? 'subscriber' : '';
        }

        private function plain_role( $name )
        {
            $role = get_role( $name );

            return $role && ! array_intersect( self::STAFF, array_keys( array_filter( (array) $role->capabilities ) ) );
        }

        private function no_more_than( $asked, $ours )
        {
            if ( $asked === $ours || '' === $asked ) {
                return $asked;
            }

            $role = get_role( $asked );
            $mine = get_role( $ours );
            $can  = $role ? array_keys( array_filter( (array) $role->capabilities ) ) : array();
            $may  = array_merge( array( 'read' ), $mine ? array_keys( array_filter( (array) $mine->capabilities ) ) : array() );

            return $role && $this->plain_role( $asked ) && ! array_diff( $can, $may ) ? $asked : $ours;
        }

        public function enter( $user, $new, array $for )
        {
            $id = (int) $user->ID;

            wp_set_current_user( $id );

            $nonce = $this->sign_in( $user, $new );

            if ( is_wp_error( $nonce ) ) {
                $new && do_action( 'wordplus_joined', $id, 0, $for );

                return $nonce;
            }

            $this->joins->codes()->know( $user );

            $guest = $this->guest( $id );

            if ( $new ) {
                do_action( 'wordplus_joined', $id, $guest, $for );

                if ( $guest < 0 ) {
                    $this->joins->sdk()->visitor_move()->move( $guest, $id );
                }
            } else {
                do_action( 'wordplus_join_signed_in', $id, $guest, $for );
            }

            return $this->answer( $user, $nonce );
        }

        public function answer( $user, $nonce )
        {
            return array(
                'state' => 'in',
                'user'  => (int) $user->ID,
                'name'  => (string) $user->display_name,
                'nonce' => (string) $nonce,
            );
        }

        private function guest( $id )
        {
            $store = $this->joins->sdk()->visitors()->store();
            $guest = (int) $this->joins->sdk()->visitor_move()->visitor();

            if ( $guest >= 0 ) {
                return 0;
            }

            $row = $store->find( - $guest );

            if ( ! is_array( $row ) || (int) $row['user_id'] === $id ) {
                return $guest;
            }

            if ( ! $store->link( - $guest, $id ) ) {
                return 0;
            }

            do_action( 'wordplus_visitor_signed_in', $guest, $id );

            return $guest;
        }

        private function sign_in( $user, $new )
        {
            $cookie = '';
            $catch  = function ( $value ) use ( &$cookie ) {
                $cookie = (string) $value;
            };
            $mark = function ( $session ) {
                return array( WordPlus_SDK_Joins_Owner::MAKER => 1 ) + (array) $session;
            };

            if ( $new ) {
                add_filter( 'attach_session_information', $mark );
            }

            add_action( 'set_logged_in_cookie', $catch );
            wp_set_auth_cookie( (int) $user->ID, true );
            remove_action( 'set_logged_in_cookie', $catch );
            remove_filter( 'attach_session_information', $mark );

            if ( '' === $cookie || $this->joins->logins()->held_back( (int) $user->ID ) ) {
                wp_set_current_user( 0 );

                return '' === $cookie ? WordPlus_SDK_Joins_Limits::busy() : WordPlus_SDK_Joins_Logins::log_in();
            }

            $_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;

            return (string) wp_create_nonce( 'wp_rest' );
        }
    }
}
