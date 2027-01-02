<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Off' ) ) {
    final class WordPlus_SDK_Joins_Off
    {
        public function api()
        {
            return 0;
        }

        public function may( array $for = array() )
        {
            unset( $for );

            return new WP_Error( 'join_closed', __( 'Log in to go on.', 'wordplus-sdk' ), array( 'status' => 403 ) );
        }

        public function enqueue()
        {
            return false;
        }

        public function made_here( $user )
        {
            return (int) get_user_meta( self::id( $user ), 'wordplus_join_made', true ) > 0;
        }

        public function confirmed( $user )
        {
            $id = self::id( $user );

            if ( $id <= 0 || ( ! $this->made_here( $id ) && ! get_user_meta( $id ) ) ) {
                return false;
            }

            if ( ! $this->made_here( $id ) ) {
                return true;
            }

            $account = get_user_by( 'id', $id );
            $email   = $account ? strtolower( trim( (string) $account->user_email ) ) : '';

            return '' !== $email && strtolower( trim( (string) get_user_meta( $id, 'wordplus_address_confirmed', true ) ) ) === $email;
        }

        public function disowned( $user )
        {
            return $this->made_here( $user ) ? (int) get_user_meta( self::id( $user ), 'wordplus_join_disowned', true ) : 0;
        }

        public function confirm_url( $to = '' )
        {
            unset( $to );

            return '';
        }

        public function let_back( $user )
        {
            unset( $user );

            return array( 'on' => array(), 'ends' => array() );
        }

        public function paid( $user )
        {
            unset( $user );
        }

        public function panel()
        {
            return new WP_Error( 'join_none', __( 'Update your WordPlus plugins to let guests pay with an email address.', 'wordplus-sdk' ), array( 'status' => 409 ) );
        }

        public function save( array $changes )
        {
            unset( $changes );

            return $this->panel();
        }

        private static function id( $user )
        {
            return is_object( $user ) ? (int) ( $user->ID ?? 0 ) : ( is_scalar( $user ) ? (int) $user : 0 );
        }
    }
}
