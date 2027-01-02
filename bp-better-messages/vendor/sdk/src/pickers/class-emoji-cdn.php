<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Emoji_CDN' ) ) {
    final class WordPlus_SDK_Emoji_CDN
    {
        const SHEET = 'https://cdn.jsdelivr.net/npm/emoji-datasource-%1$s@14.0.0/img/%1$s/sheets-256/64.png';

        const IMAGES = 'https://cdn.jsdelivr.net/npm/emoji-datasource-%1$s@14.0.0/img/%1$s/64/';

        public static function sheet( $set )
        {
            return sprintf( self::SHEET, $set );
        }

        public static function images( $set )
        {
            return sprintf( self::IMAGES, $set );
        }

        public static function words()
        {
            return array(
                'label'   => _x( 'jsDelivr', 'Settings page', 'wordplus-sdk' ),
                'about'   => _x( 'They load from jsDelivr (cdn.jsdelivr.net), which sees the addresses of your visitors. Nothing to download.', 'Settings page', 'wordplus-sdk' ),
                'waiting' => _x( 'Until it is downloaded, the pickers load the pictures from jsDelivr and texts show the emoji of each device.', 'Settings page', 'wordplus-sdk' ),
                'invalid' => __( 'The emoji pictures come from jsDelivr or from the site.', 'wordplus-sdk' ),
            );
        }
    }
}
