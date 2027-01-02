<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Asked' ) ) {

    final class WordPlus_SDK_Asked
    {
        public static function named( $name )
        {
            return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) && '' !== sanitize_text_field( wp_unslash( $_GET[ $name ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
    }
}
