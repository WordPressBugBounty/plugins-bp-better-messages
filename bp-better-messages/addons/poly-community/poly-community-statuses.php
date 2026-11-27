<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Poly_Community_Statuses' ) ) {

    class Better_Messages_Poly_Community_Statuses
    {

        const BM_META = 'bpbm_online_status';

        const BM_INVISIBLE = 'bm_invisible';

        private static $instance = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new Better_Messages_Poly_Community_Statuses();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_filter( 'poly_community_messaging_statuses_on', array( $this, 'on' ) );
            add_filter( 'poly_community_messaging_statuses', array( $this, 'statuses' ) );
            add_filter( 'poly_community_messaging_status_of', array( $this, 'status_of' ), 10, 2 );
            add_filter( 'poly_community_messaging_set_status', array( $this, 'set_status' ), 10, 3 );
            add_filter( 'poly_community_messaging_hiding_on', array( $this, 'hiding_on' ) );
            add_filter( 'poly_community_messaging_can_hide', array( $this, 'can_hide' ), 10, 2 );
            add_filter( 'poly_community_messaging_is_hidden', array( $this, 'is_hidden' ), 10, 2 );
            add_filter( 'poly_community_messaging_set_hidden', array( $this, 'set_hidden' ), 10, 3 );
            add_action( 'added_user_meta', array( $this, 'meta_changed' ), 10, 3 );
            add_action( 'updated_user_meta', array( $this, 'meta_changed' ), 10, 3 );
            add_action( 'deleted_user_meta', array( $this, 'meta_changed' ), 10, 3 );
        }

        public function on()
        {
            if ( ! function_exists( 'Better_Messages' ) ) {
                return false;
            }

            $bm = Better_Messages();

            return is_object( $bm->websocket ?? null ) && method_exists( $bm->websocket, 'get_user_status' ) && '1' === (string) ( $bm->settings['userStatuses'] ?? '0' );
        }

        public function statuses( $default )
        {
            return $this->on() ? (array) Better_Messages()->websocket->get_all_statuses() : $default;
        }

        public function status_of( $default, $user_id )
        {
            return $this->on() ? Better_Messages()->websocket->get_user_status( (int) $user_id ) : $default;
        }

        public function set_status( $default, $user_id, $slug )
        {
            if ( ! $this->on() ) {
                return $default;
            }

            Better_Messages()->functions->update_user_meta( (int) $user_id, self::BM_META, $slug );
            Better_Messages()->users->update_last_changed( (int) $user_id );

            return Better_Messages()->websocket->get_user_status( (int) $user_id ) === $slug;
        }

        public function hiding_on()
        {
            return class_exists( 'Better_Messages_Invisible' ) && function_exists( 'Better_Messages_Invisible' );
        }

        public function can_hide( $default, $user_id )
        {
            return $this->hiding_on() ? Better_Messages_Invisible()->can_use( (int) $user_id ) : $default;
        }

        public function is_hidden( $default, $user_id )
        {
            return $this->hiding_on() ? Better_Messages_Invisible()->is_invisible( (int) $user_id ) : $default;
        }

        public function set_hidden( $default, $user_id, $on )
        {
            if ( ! $this->hiding_on() ) {
                return $default;
            }

            return Better_Messages_Invisible()->set( (int) $user_id, $on ) && Better_Messages_Invisible()->is_invisible( (int) $user_id ) === (bool) $on;
        }

        public function meta_changed( $meta_id, $user_id, $meta_key )
        {
            if ( self::BM_META === $meta_key && $this->on() ) {
                Poly_Community()->statuses->tell( (int) $user_id );
            } elseif ( self::BM_INVISIBLE === $meta_key && $this->hiding_on() ) {
                Poly_Community()->statuses->tell( (int) $user_id, true );
            }
        }
    }
}
