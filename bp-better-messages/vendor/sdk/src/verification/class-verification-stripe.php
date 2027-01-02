<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Verification_Stripe' ) ) {
    final class WordPlus_SDK_Verification_Stripe extends WordPlus_SDK_Verification_Provider
    {
        const API = 'https://api.stripe.com/v1/identity/verification_sessions';

        const FILE_LINKS = 'https://api.stripe.com/v1/file_links';

        const STATES = array(
            'verified'       => 'passed',
            'requires_input' => 'failed',
            'canceled'       => 'failed',
            'processing'     => 'pending',
        );

        public function label()
        {
            return 'Stripe Identity';
        }

        public function about()
        {
            return __( 'Checks a document and a selfie on your Stripe account. In Stripe, add a webhook with the address below, so this site hears when each check ends.', 'wordplus-sdk' );
        }

        public function test_about()
        {
            return __( 'Your Stripe account’s test mode keys, which check for free, and a webhook added in test mode to the test address below.', 'wordplus-sdk' );
        }

        public function privacy()
        {
            return 'https://stripe.com/privacy';
        }

        public function embed( array $check, array $settings )
        {
            $key    = (string) ( $settings['publishable_key'] ?? '' );
            $secret = (string) ( $check['client_secret'] ?? '' );

            if ( 0 !== strpos( $key, 'pk_' ) ) {
                return null;
            }

            if ( '' === $secret && '' !== (string) ( $check['reference'] ?? '' ) ) {
                $answer = $this->request( 'GET', self::API . '/' . rawurlencode( (string) $check['reference'] ), $this->headers( $settings ) );
                $secret = is_wp_error( $answer ) ? '' : (string) ( $answer['client_secret'] ?? '' );
            }

            return '' === $secret ? null : array( 'type' => 'stripe', 'key' => $key, 'secret' => $secret );
        }

        public function kinds()
        {
            return array( 'identity', 'age' );
        }

        public function fields()
        {
            return array(
                'secret_key'      => array( 'label' => __( 'Secret key', 'wordplus-sdk' ), 'type' => 'secret' ),
                'webhook_secret'  => array( 'label' => __( 'Webhook signing secret', 'wordplus-sdk' ), 'type' => 'secret' ),
                'publishable_key' => array( 'label' => __( 'Publishable key', 'wordplus-sdk' ), 'type' => 'text', 'help' => __( 'Optional. With it the check opens in a window over your page, without leaving it', 'wordplus-sdk' ) ),
            );
        }

        public function ready( array $settings, $kind = '' )
        {
            return '' !== (string) ( $settings['secret_key'] ?? '' ) && '' !== (string) ( $settings['webhook_secret'] ?? '' );
        }

        private function headers( array $settings )
        {
            return array(
                'Authorization' => 'Bearer ' . (string) $settings['secret_key'],
                'Content-Type'  => 'application/x-www-form-urlencoded',
                'Accept'        => 'application/json',
            );
        }

        public function start( $kind, array $check, $return_url, array $settings, $age )
        {
            $answer = $this->request( 'POST', self::API, $this->headers( $settings ), http_build_query( array(
                'type'                => 'document',
                'return_url'          => $return_url,
                'client_reference_id' => (string) $check['id'],
                'metadata'            => array( 'wordplus_check' => (string) $check['id'] ),
                'options'             => array(
                    'document' => array(
                        'require_matching_selfie' => 'true',
                        'require_live_capture'    => 'true',
                    ),
                ),
            ), '', '&' ) );

            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            if ( empty( $answer['id'] ) || empty( $answer['url'] ) ) {
                return new WP_Error( 'verification_refused', __( 'Stripe didn’t start the check.', 'wordplus-sdk' ), array( 'status' => 502 ) );
            }

            return array(
                'reference' => (string) $answer['id'],
                'url'       => (string) $answer['url'],
                'embed'     => $this->embed( array( 'client_secret' => (string) ( $answer['client_secret'] ?? '' ) ), $settings ),
            );
        }

        public function verify_webhook( WP_REST_Request $request, array $settings )
        {
            $secret = (string) ( $settings['webhook_secret'] ?? '' );
            $header = (string) $request->get_header( 'stripe_signature' );
            $parts  = array();

            foreach ( explode( ',', $header ) as $pair ) {
                $pair = explode( '=', trim( $pair ), 2 );
                if ( 2 === count( $pair ) ) {
                    $parts[ $pair[0] ][] = $pair[1];
                }
            }

            $time = (int) ( $parts['t'][0] ?? 0 );

            if ( '' === $secret || ! $time || abs( time() - $time ) > 300 ) {
                return new WP_Error( 'verification_signature', 'Not signed.', array( 'status' => 401 ) );
            }

            $expected = hash_hmac( 'sha256', $time . '.' . (string) $request->get_body(), $secret );

            foreach ( (array) ( $parts['v1'] ?? array() ) as $signature ) {
                if ( hash_equals( $expected, (string) $signature ) ) {
                    return true;
                }
            }

            return new WP_Error( 'verification_signature', 'Not signed.', array( 'status' => 401 ) );
        }

        private function session_of( WP_REST_Request $request )
        {
            $event = json_decode( (string) $request->get_body(), true );
            $type  = is_array( $event ) ? (string) ( $event['type'] ?? '' ) : '';

            if ( 0 !== strpos( $type, 'identity.verification_session.' ) || ! isset( $event['data']['object'] ) || ! is_array( $event['data']['object'] ) ) {
                return null;
            }

            return $event['data']['object'];
        }

        public function webhook_reference( WP_REST_Request $request )
        {
            $session = $this->session_of( $request );

            return $session ? (string) ( $session['id'] ?? '' ) : '';
        }

        public function webhook_decision( WP_REST_Request $request, $kind, array $settings, $age )
        {
            $session = $this->session_of( $request );
            $state   = $session ? ( self::STATES[ (string) ( $session['status'] ?? '' ) ] ?? 'pending' ) : 'pending';

            if ( 'pending' === $state ) {
                return null;
            }

            if ( 'passed' === $state && 'age' === $kind ) {
                $result = $this->result( (string) $session['id'], $kind, $settings, $age );
                return is_wp_error( $result ) ? null : $result;
            }

            return array( 'state' => $state, 'passed' => 'passed' === $state );
        }

        public function result( $reference, $kind, array $settings, $age )
        {
            $url    = self::API . '/' . rawurlencode( (string) $reference ) . ( 'age' === $kind ? '?expand%5B%5D=verified_outputs.dob' : '' );
            $answer = $this->request( 'GET', $url, $this->headers( $settings ) );

            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            $state = self::STATES[ (string) ( $answer['status'] ?? '' ) ] ?? 'pending';

            if ( 'passed' === $state && 'age' === $kind && $age > 0 ) {
                $dob   = (array) ( $answer['verified_outputs']['dob'] ?? array() );
                $years = self::age_from( $dob['year'] ?? 0, $dob['month'] ?? 0, $dob['day'] ?? 0 );
                $state = $years >= $age ? 'passed' : 'failed';
            }

            return array( 'state' => $state, 'passed' => 'passed' === $state );
        }

        public function details( $reference, $kind, array $settings, array $fields = array() )
        {
            $wants     = function ( $field ) use ( $fields ) {
                return ! $fields || in_array( $field, $fields, true );
            };
            $plain     = array( 'verified_outputs', 'last_verification_report' );
            $sensitive = array_merge(
                $wants( 'born' ) ? array( 'verified_outputs.dob', 'last_verification_report.document.dob' ) : array(),
                $wants( 'number' ) ? array( 'last_verification_report.document.number' ) : array(),
                $wants( 'document' ) ? array( 'last_verification_report.document.expiration_date' ) : array()
            );
            $limited   = 0 !== strpos( (string) $settings['secret_key'], 'sk_' );
            $lacking   = ! $limited && ( $sensitive || $wants( 'pictures' ) );
            $answer    = $this->session( $reference, $settings, $limited ? array_merge( $plain, $sensitive ) : $plain );

            if ( is_wp_error( $answer ) && $limited && $sensitive && in_array( (int) ( $answer->get_error_data()['http'] ?? 0 ), array( 400, 403 ), true ) ) {
                $answer  = $this->session( $reference, $settings, $plain );
                $lacking = true;
            }

            if ( is_wp_error( $answer ) ) {
                return $this->details_error( $answer );
            }

            if ( ! empty( $answer['redaction'] ) ) {
                return $this->details_error( new WP_Error( 'verification_gone', '', array( 'http' => 410 ) ) );
            }

            $report   = (array) ( $answer['last_verification_report'] ?? array() );
            $paper    = (array) ( $report['document'] ?? array() );
            $selfie   = (array) ( $report['selfie'] ?? array() );
            $person   = array_filter( (array) ( $answer['verified_outputs'] ?? array() ) ) + $paper;
            $address  = (array) ( $person['address'] ?? array() );
            $reasons  = array();
            $pictures = array();

            if ( 'verified' !== ( $answer['status'] ?? '' ) ) {
                foreach ( array( $answer['last_error'] ?? null, $paper['error'] ?? null, $selfie['error'] ?? null ) as $error ) {
                    if ( is_array( $error ) ) {
                        $reasons[] = array( 'code' => $error['code'] ?? '', 'text' => $error['reason'] ?? '' );
                    }
                }
            }

            if ( $limited && $wants( 'pictures' ) ) {
                $files = array_merge( array_slice( array_values( (array) ( $paper['files'] ?? array() ) ), 0, 2 ), array( $selfie['selfie'] ?? '' ) );

                foreach ( $files as $at => $file ) {
                    $link = is_string( $file ) && '' !== $file ? $this->picture( $file, $settings ) : '';

                    if ( is_wp_error( $link ) ) {
                        $lacking = true;
                        break;
                    }

                    $pictures[] = array( 'kind' => count( $files ) - 1 === $at ? 'selfie' : ( $at ? 'back' : 'front' ), 'url' => $link );
                }
            }

            return array(
                'state'      => self::STATES[ (string) ( $answer['status'] ?? '' ) ] ?? 'pending',
                'number'     => (string) $reference,
                'reasons'    => $reasons,
                'first_name' => $person['first_name'] ?? '',
                'last_name'  => $person['last_name'] ?? '',
                'born'       => self::date_of( $person['dob'] ?? '' ),
                'country'    => $paper['issuing_country'] ?? '',
                'address'    => implode( ', ', array_filter( array_map( function ( $part ) use ( $address ) {
                    return is_string( $address[ $part ] ?? null ) ? trim( $address[ $part ] ) : '';
                }, array( 'line1', 'line2', 'postal_code', 'city', 'state', 'country' ) ) ) ),
                'document'   => array(
                    'type'    => $paper['type'] ?? '',
                    'number'  => $paper['number'] ?? '',
                    'expires' => self::date_of( $paper['expiration_date'] ?? '' ),
                ),
                'pictures'   => $pictures,
                'notes'      => $lacking ? array( array(
                    'code' => 'restricted_key',
                    'text' => __( 'Stripe gives the date of birth, the number and expiry date of the document and the pictures only to a restricted key with access to detailed Identity results and to files, and only for 48 hours unless the key is limited to the address of your server. Make one in Stripe and use it as the secret key here.', 'wordplus-sdk' ),
                ) ) : array(),
            );
        }

        private function session( $reference, array $settings, array $expand )
        {
            $query = implode( '&', array_map( function ( $field ) {
                return 'expand%5B%5D=' . rawurlencode( $field );
            }, $expand ) );

            return $this->request( 'GET', self::API . '/' . rawurlencode( (string) $reference ) . '?' . $query, $this->headers( $settings ) );
        }

        private function picture( $file, array $settings )
        {
            $answer = $this->request( 'POST', self::FILE_LINKS, $this->headers( $settings ), http_build_query( array( 'file' => $file, 'expires_at' => time() + 30 ), '', '&' ) );

            return is_wp_error( $answer ) ? $answer : (string) ( $answer['url'] ?? '' );
        }

        public function erase( array $check, array $settings )
        {
            $answer = $this->request( 'POST', self::API . '/' . rawurlencode( (string) $check['reference'] ) . '/redact', $this->headers( $settings ), '' );

            return is_wp_error( $answer ) ? $answer : true;
        }
    }
}
