<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Antispam_Site' ) ) {
    final class WordPlus_SDK_Antispam_Site extends WordPlus_SDK_Antispam_Provider
    {
        public static function part()
        {
            return function_exists( 'wordplus_captcha' ) ? wordplus_captcha() : null;
        }

        public function id()
        {
            return 'site';
        }

        public function label()
        {
            $part     = self::part();
            $provider = $part ? $part->provider() : null;

            return $provider ? (string) $provider->name() : __( 'The site captcha', 'wordplus-sdk' );
        }

        public function about()
        {
            $part     = self::part();
            $provider = $part ? $part->provider() : null;

            return $provider ? (string) $provider->description() : '';
        }

        const PRIVACY = array(
            'turnstile'           => 'https://www.cloudflare.com/privacypolicy/',
            'recaptcha'           => 'https://policies.google.com/privacy',
            'recaptcha-invisible' => 'https://policies.google.com/privacy',
            'recaptcha-v3'        => 'https://policies.google.com/privacy',
            'hcaptcha'            => 'https://www.hcaptcha.com/privacy',
            'friendly'            => 'https://friendlycaptcha.com/legal/privacy-end-users/',
        );

        public function privacy()
        {
            $part     = self::part();
            $provider = $part ? $part->provider() : null;

            return $provider && isset( self::PRIVACY[ $provider->id() ] ) ? self::PRIVACY[ $provider->id() ] : '';
        }

        public function self_hosted()
        {
            $part     = self::part();
            $provider = $part ? $part->provider() : null;

            return $provider && $provider->self_hosted();
        }

        public function ready( $settings )
        {
            $part = self::part();

            return $part && $part->ready();
        }

        public function client( $settings, $situation )
        {
            $part = self::part();

            return array(
                'site'   => $part ? $part->client( (string) $situation ) : null,
                'labels' => array(
                    'working' => __( 'Checking you’re not a robot…', 'wordplus-sdk' ),
                    'done'    => __( 'Checked', 'wordplus-sdk' ),
                    'failed'  => __( 'The check didn’t finish', 'wordplus-sdk' ),
                    'retry'   => __( 'Try again', 'wordplus-sdk' ),
                ),
            );
        }

        public function verify( $token, $settings, $situation, $ip )
        {
            $part = self::part();

            if ( ! $part ) {
                return new WP_Error( 'captcha_unreachable', 'The site’s captcha isn’t loaded.' );
            }

            $answer = $part->verify( (string) $token, (string) $situation );

            switch ( $answer['result'] ?? '' ) {
                case 'pass':
                    return true;
                case 'fail':
                    return new WP_Error( 'captcha_refused', (string) ( $answer['code'] ?? '' ) );
                case 'off':
                    return new WP_Error( 'captcha_unreachable', __( 'The site captcha is off.', 'wordplus-sdk' ) );
            }

            /* translators: %s: the captcha's reason, such as "secret" */
            return new WP_Error( 'captcha_unreachable', sprintf( __( 'It couldn’t be asked (%s).', 'wordplus-sdk' ), (string) ( $answer['code'] ?? '' ) ) );
        }
    }
}
