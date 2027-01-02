<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Bookings_Button' ) ) :

    class Better_Messages_Bookings_Button
    {
        const PLACES = array(
            'header' => 'bookingsWordPlusBookHeader',
            'panel'  => 'bookingsWordPlusBookPanel',
            'mini'   => 'bookingsWordPlusBookMini',
        );

        private $pages = array();

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Bookings_Button();
            }

            return $instance;
        }

        public function __construct()
        {
            if ( $this->places() ) {
                add_filter( 'bp_better_messages_script_variable', array( $this, 'script_variable' ), 10, 1 );
                add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
            }

            if ( $this->is_on( 'bookingsWordPlusBookProfile' ) ) {
                $this->hook_profiles();
            }
        }

        private function is_on( $setting )
        {
            return '1' === ( Better_Messages()->settings[ $setting ] ?? '1' );
        }

        private function places()
        {
            return array_keys( array_filter( self::PLACES, array( $this, 'is_on' ) ) );
        }

        private function is_shown_to( $viewer_id )
        {
            return (int) $viewer_id > 0 || $this->is_on( 'bookingsWordPlusBookVisitors' );
        }

        private function bookings()
        {
            $plugin = function_exists( 'wordplus_bookings_plugin' ) ? wordplus_bookings_plugin() : null;
            $api    = is_object( $plugin ) && method_exists( $plugin, 'api' ) ? $plugin->api() : null;

            return is_object( $api ) && method_exists( $api, 'bookable_with' ) ? $api : null;
        }

        public function book_page( $user_id, $viewer_id )
        {
            $user_id   = (int) $user_id;
            $viewer_id = (int) $viewer_id;
            $key       = $user_id . '|' . $viewer_id;

            if ( isset( $this->pages[ $key ] ) ) {
                return $this->pages[ $key ];
            }

            $url = '';

            if ( $user_id > 0 && $user_id !== $viewer_id && $this->is_shown_to( $viewer_id ) && ! $this->blocked( $user_id, $viewer_id ) ) {
                $api   = $this->bookings();
                $found = null === $api ? null : $api->bookable_with( $user_id, max( 0, $viewer_id ) );

                if ( is_array( $found ) && (int) ( $found['count'] ?? 0 ) > 0 && is_string( $found['url'] ?? null ) ) {
                    $url = esc_url_raw( $found['url'] );
                }
            }

            $this->pages[ $key ] = (string) apply_filters( 'better_messages_book_page', $url, $user_id, $viewer_id );

            return $this->pages[ $key ];
        }

        private function blocked( $user_id, $viewer_id )
        {
            if ( 0 === $viewer_id || ! class_exists( 'Better_Messages_Block_Users' ) ) {
                return false;
            }

            $blocks = Better_Messages_Block_Users::instance();

            return $blocks->is_user_blocked( $user_id, $viewer_id ) || $blocks->is_user_blocked( $viewer_id, $user_id );
        }

        public function script_variable( $variables )
        {
            if ( $this->is_shown_to( get_current_user_id() ) && null !== $this->bookings() ) {
                $variables['bookButton'] = $this->places();
            }

            return $variables;
        }

        public function rest_api_init()
        {
            register_rest_route( 'better-messages/v1', '/bookings/page', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_book_page' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'is_user_authorized' ),
            ) );
        }

        public function rest_book_page( WP_REST_Request $request )
        {
            $functions = Better_Messages()->functions;
            $viewer_id = (int) $functions->get_current_user_id();
            $thread_id = (int) $request->get_param( 'thread_id' );

            if ( $thread_id < 1 || 'thread' !== $functions->get_thread_type( $thread_id ) || ! $functions->is_thread_participant( $viewer_id, $thread_id ) ) {
                return array( 'url' => '' );
            }

            $others = array_values( array_diff( array_map( 'intval', $functions->get_recipients_ids( $thread_id ) ), array( $viewer_id ) ) );

            return array( 'url' => 1 === count( $others ) ? $this->book_page( $others[0], $viewer_id ) : '' );
        }

        private function hook_profiles()
        {
            if ( defined( 'GRIMLOCK_BUDDYPRESS_VERSION' ) ) {
                add_action( 'bp_member_header_actions', array( $this, 'grimlock_button' ), 22 );
            } elseif ( function_exists( 'bp_get_theme_package_id' ) && 'nouveau' === bp_get_theme_package_id() ) {
                add_filter( 'bp_nouveau_get_members_buttons', array( $this, 'nouveau_button' ), 21, 3 );
            } else {
                add_action( 'bp_member_header_actions', array( $this, 'legacy_button' ), 22 );
            }

            add_filter( 'bp_nouveau_customizer_user_profile_actions', array( $this, 'nouveau_customizer' ), 21, 1 );

            add_action( 'youzify_social_buttons', array( $this, 'youzify_button' ), 21, 1 );
            add_filter( 'peepso_profile_actions', array( $this, 'peepso_button' ), 100, 2 );
            add_action( 'um_profile_navbar', array( $this, 'ultimate_member_button' ), 6 );
            add_filter( 'fluent_community/profile_view_data', array( $this, 'fluent_community_button' ), 11, 2 );
            add_action( 'better_messages_suredash_profile_actions', array( $this, 'suredash_button' ), 10, 1 );
            add_action( 'uwp_user_actions', array( $this, 'userswp_button' ), 11, 1 );
            add_action( 'wpforo_profile_head_right', array( $this, 'wpforo_button' ), 10, 1 );
        }

        private function profile_page( $user_id )
        {
            return $this->book_page( $user_id, Better_Messages()->functions->get_current_user_id() );
        }

        private function label()
        {
            return _x( 'Book', 'Bookings (button on a profile and in a conversation)', 'bp-better-messages' );
        }

        private function name_of_button( $user_id )
        {
            $name = trim( html_entity_decode( wp_strip_all_tags( (string) Better_Messages()->functions->get_name( (int) $user_id ) ), ENT_QUOTES, 'UTF-8' ) );

            return '' !== $name
                ? sprintf( _x( 'Book with %s', 'Bookings (button on a profile and in a conversation)', 'bp-better-messages' ), $name )
                : $this->label();
        }

        private function link( $user_id, $classes, $icon = '' )
        {
            $url = $this->profile_page( $user_id );

            return '' === $url ? '' : '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $this->name_of_button( $user_id ) ) . '">' . $icon . esc_html( $this->label() ) . '</a>';
        }

        private function buddypress_args( $user_id, $url )
        {
            return array(
                'id'                => 'bpbm_book',
                'component'         => 'members',
                'must_be_logged_in' => false,
                'block_self'        => true,
                'wrapper_id'        => 'bm-book',
                'link_href'         => $url,
                'link_text'         => $this->label(),
                'link_class'        => 'bm-book',
                'button_attr'       => array( 'aria-label' => $this->name_of_button( $user_id ) ),
            );
        }

        public function nouveau_button( $buttons, $user_id, $type )
        {
            $url = 'profile' === $type ? $this->profile_page( $user_id ) : '';

            if ( '' !== $url ) {
                $buttons['bm_book'] = array( 'parent_element' => defined( 'BP_PLATFORM_VERSION' ) ? 'div' : 'li' ) + $this->buddypress_args( $user_id, $url );
            }

            return $buttons;
        }

        public function nouveau_customizer( $buttons )
        {
            $buttons['bpbm_book'] = $this->label();

            return $buttons;
        }

        public function legacy_button()
        {
            $user_id = (int) bp_displayed_user_id();
            $url     = $this->profile_page( $user_id );

            if ( '' !== $url ) {
                echo bp_get_button( $this->buddypress_args( $user_id, $url ) );
            }
        }

        public function grimlock_button()
        {
            $link = $this->link( (int) bp_displayed_user_id(), 'grimlock-btn bm-book' );

            if ( '' !== $link ) {
                echo '<div class="generic-button" id="bm-book">' . $link . '</div>';
            }
        }

        public function youzify_button( $user_id )
        {
            $displayed = function_exists( 'bp_displayed_user_id' ) ? (int) bp_displayed_user_id() : 0;

            if ( $displayed < 1 || ( (int) $user_id > 0 && (int) $user_id !== $displayed ) ) {
                return;
            }

            $link = $this->link( $displayed, 'bm-book', '<i class="fas fa-calendar-plus" aria-hidden="true"></i>' );

            if ( '' !== $link ) {
                echo '<div class="bm-youzify-btn generic-button" id="bm-book">' . $link . '</div>';
            }
        }

        public function peepso_button( $actions, $user_id )
        {
            $url = $this->profile_page( $user_id );

            if ( '' !== $url ) {
                $actions['bm_book'] = array(
                    'icon'    => 'gci gci-calendar-plus',
                    'class'   => 'ps-focus__cover-action bm-book',
                    'title'   => $this->name_of_button( $user_id ),
                    'click'   => 'window.location="' . esc_url_raw( $url ) . '"; return false;',
                    'loading' => false,
                );
            }

            return $actions;
        }

        public function ultimate_member_button()
        {
            $link = function_exists( 'um_profile_id' ) ? $this->link( (int) um_profile_id(), 'bm-book' ) : '';

            if ( '' !== $link ) {
                echo '<div class="um-messaging-btn bm-um-book">' . $link . '</div>';
            }
        }

        public function fluent_community_button( $data, $xprofile )
        {
            $user_id = is_object( $xprofile ) && isset( $xprofile->user_id ) ? (int) $xprofile->user_id : 0;
            $url     = $this->profile_page( $user_id );

            if ( '' !== $url ) {
                $data['profile_nav_actions'][] = array(
                    'css_class' => 'fcom_bm_book_button el-button fcom_primary_button',
                    'title'     => $this->label(),
                    'svg_icon'  => $this->svg( 16 ),
                    'url'       => $url,
                );
            }

            return $data;
        }

        public function suredash_button( $user_id )
        {
            $url = $this->profile_page( $user_id );

            if ( '' !== $url ) {
                echo '<a href="' . esc_url( $url ) . '" class="bm-suredash-book-button portal-button button-secondary" aria-label="' . esc_attr( $this->name_of_button( $user_id ) ) . '" style="display:inline-flex;align-items:center;gap:6px;text-decoration:none;">' . $this->svg( 16 ) . '<span>' . esc_html( $this->label() ) . '</span></a>';
            }
        }

        public function userswp_button( $user )
        {
            if ( ! function_exists( 'is_uwp_profile_page' ) || ! is_uwp_profile_page() || ! is_object( $user ) || empty( $user->ID ) ) {
                return;
            }

            echo ' ' . $this->link( (int) $user->ID, 'bm-userswp-pm-link bm-book' );
        }

        public function wpforo_button( $user )
        {
            echo ' ' . $this->link( is_array( $user ) ? (int) ( $user['userid'] ?? 0 ) : 0, 'bm-wpforo-btn bm-book' );
        }

        private function svg( $size )
        {
            return '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"></path><path d="M16 2v4"></path><path d="M21 13V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h8"></path><path d="M3 10h18"></path><path d="M16 19h6"></path><path d="M19 16v6"></path></svg>';
        }
    }

endif;
