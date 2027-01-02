<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Antispam_Provider' ) ) {
    abstract class WordPlus_SDK_Antispam_Provider
    {
        abstract public function id();

        abstract public function label();

        public function about()
        {
            return '';
        }

        public function privacy()
        {
            return '';
        }

        public function fields()
        {
            return array();
        }

        public function ready( $settings )
        {
            return true;
        }

        public function client( $settings, $situation )
        {
            return array();
        }

        abstract public function verify( $token, $settings, $situation, $ip );
    }
}
