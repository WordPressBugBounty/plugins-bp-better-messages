<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Asked' ) ) {

    final class WordPlus_SDK_Joins_Asked
    {
        public static function text( $name )
        {
            return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        public static function url( $name )
        {
            return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? esc_url_raw( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        public static function given( $name )
        {
            return isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        public static function any( array $names )
        {
            return (bool) array_intersect( $names, array_map( 'strval', array_keys( $_GET ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
    }
}
