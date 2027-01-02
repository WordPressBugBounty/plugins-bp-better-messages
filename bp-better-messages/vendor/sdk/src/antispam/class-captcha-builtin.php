<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Antispam_Builtin' ) ) {
    final class WordPlus_SDK_Antispam_Builtin extends WordPlus_SDK_Antispam_Provider
    {
        const TTL = 1200;

        private $antispam;

        public function __construct( WordPlus_SDK_Antispam $antispam )
        {
            $this->antispam = $antispam;
        }

        public function id()
        {
            return 'builtin';
        }

        public function label()
        {
            return __( 'Built-in check', 'wordplus-sdk' );
        }

        public function about()
        {
            return __( 'The visitor’s browser solves a small puzzle while they fill in the form. Nothing to click, no outside service, no cookies.', 'wordplus-sdk' );
        }

        public function challenge( $situation )
        {
            $max     = $this->antispam->difficulty();
            $number  = random_int( 0, $max );
            $expires = time() + self::TTL;
            $salt    = bin2hex( random_bytes( 12 ) ) . '?expires=' . $expires . '&situation=' . rawurlencode( (string) $situation );
            $hash    = hash( 'sha256', $salt . $number );

            return array(
                'algorithm' => 'SHA-256',
                'challenge' => $hash,
                'maxnumber' => $max,
                'salt'      => $salt,
                'signature' => hash_hmac( 'sha256', $hash, $this->antispam->signing_key() ),
            );
        }

        public function verify( $token, $settings, $situation, $ip )
        {
            $proof = json_decode( (string) base64_decode( (string) $token, true ), true );

            if ( ! is_array( $proof ) || ! isset( $proof['challenge'], $proof['salt'], $proof['signature'], $proof['number'] ) ) {
                return new WP_Error( 'captcha_missing', 'No proof was sent.' );
            }

            $hash = (string) $proof['challenge'];
            $salt = (string) $proof['salt'];

            if ( ! hash_equals( hash_hmac( 'sha256', $hash, $this->antispam->signing_key() ), (string) $proof['signature'] ) ) {
                return new WP_Error( 'captcha_forged', 'The challenge wasn’t this site’s.' );
            }

            if ( ! hash_equals( $hash, hash( 'sha256', $salt . (int) $proof['number'] ) ) ) {
                return new WP_Error( 'captcha_wrong', 'The number doesn’t solve the challenge.' );
            }

            parse_str( (string) wp_parse_url( 'https://x/' . $salt, PHP_URL_QUERY ), $params );

            if ( (int) ( $params['expires'] ?? 0 ) < time() ) {
                return new WP_Error( 'captcha_expired', 'The challenge expired.' );
            }

            if ( (string) ( $params['situation'] ?? '' ) !== (string) $situation ) {
                return new WP_Error( 'captcha_elsewhere', 'The challenge was for another form.' );
            }

            $used = 'wordplus_antispam_used_' . substr( $hash, 0, 32 );

            if ( get_transient( $used ) ) {
                return new WP_Error( 'captcha_used', 'The challenge was used already.' );
            }

            set_transient( $used, 1, self::TTL );

            return true;
        }
    }
}
