<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Points_GamiPress' ) ) {
    class Better_Messages_Points_GamiPress extends Better_Messages_Points_Provider
    {
        public function get_provider_id() {
            return 'gamipress';
        }

        public function get_provider_name() {
            return 'GamiPress';
        }

        public function is_available() {
            return class_exists( 'GamiPress' ) && function_exists( 'gamipress_get_user_points' );
        }

        public function get_settings_prefix() {
            return 'GamiPress';
        }

        public function get_meta_prefix() {
            return 'gamipress';
        }

        public function get_user_balance( $user_id ) {
            $point_type = Better_Messages()->settings['GamiPressPointType'];
            return gamipress_get_user_points( $user_id, $point_type );
        }

        public function deduct_points( $user_id, $amount, $reference, $log_entry ) {
            return $this->take_points( $user_id, $amount, $reference, $log_entry ) > 0;
        }

        public function take_points( $user_id, $amount, $reference, $log_entry ) {
            if ( (int) $user_id <= 0 || $amount <= 0 ) return 0.0;

            $point_type = Better_Messages()->settings['GamiPressPointType'];
            $before     = (float) gamipress_get_user_points( (int) $user_id, $point_type );

            $after = gamipress_deduct_points_to_user( (int) $user_id, $amount, $point_type, [
                'reason' => $log_entry
            ] );

            $after = is_numeric( $after ) ? (float) $after : (float) gamipress_get_user_points( (int) $user_id, $point_type );

            return max( 0.0, min( (float) $amount, $before - $after ) );
        }
    }
}
