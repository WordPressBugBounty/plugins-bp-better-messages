<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Points_External_Provider' ) ) {
    abstract class Better_Messages_Points_External_Provider extends Better_Messages_Points_Provider
    {
        public function get_settings_prefix() {
            return 'points';
        }

        public function get_meta_prefix() {
            return 'bm_points_' . sanitize_key( (string) $this->get_provider_id() );
        }
    }
}
