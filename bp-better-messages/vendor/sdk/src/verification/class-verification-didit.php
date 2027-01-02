<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Verification_Didit' ) ) {
    final class WordPlus_SDK_Verification_Didit extends WordPlus_SDK_Verification_Provider
    {
        const API = 'https://verification.didit.me/v3';

        const STATES = array(
            'Approved'  => 'passed',
            'Declined'  => 'failed',
            'In Review' => 'review',
            'Abandoned' => 'failed',
            'Expired'   => 'failed',
        );

        public function label()
        {
            return 'Didit';
        }

        public function about()
        {
            return __( 'About $0.33 an identity check and $0.10 an age check, with $10 of free checks every month and no minimum. Make a workflow for each kind in Didit’s console, and a webhook to the address below.', 'wordplus-sdk' );
        }

        public function test_about()
        {
            return __( 'From the Sandbox application in Didit’s console, which checks for free: its own API key, workflows and a webhook to the test address below.', 'wordplus-sdk' );
        }

        public function privacy()
        {
            return 'https://didit.me/terms/privacy-policy/';
        }

        public function embed( array $check, array $settings )
        {
            $url = (string) ( $check['url'] ?? '' );

            return 0 === strpos( $url, 'https://' ) ? array( 'type' => 'didit', 'url' => $url ) : null;
        }

        public function kinds()
        {
            return array( 'identity', 'age' );
        }

        public function fields()
        {
            return array(
                'api_key'           => array( 'label' => __( 'API key', 'wordplus-sdk' ), 'type' => 'secret' ),
                'webhook_secret'    => array( 'label' => __( 'Webhook secret', 'wordplus-sdk' ), 'type' => 'secret' ),
                'identity_workflow' => array( 'label' => __( 'Identity workflow ID', 'wordplus-sdk' ), 'type' => 'text' ),
                'age_workflow'      => array( 'label' => __( 'Age workflow ID', 'wordplus-sdk' ), 'type' => 'text' ),
            );
        }

        public function ready( array $settings, $kind = '' )
        {
            if ( '' === (string) ( $settings['api_key'] ?? '' ) || '' === (string) ( $settings['webhook_secret'] ?? '' ) ) {
                return false;
            }

            return '' === $kind || '' !== (string) ( $settings[ $kind . '_workflow' ] ?? '' );
        }

        private function headers( array $settings )
        {
            return array(
                'x-api-key'    => (string) $settings['api_key'],
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            );
        }

        public function start( $kind, array $check, $return_url, array $settings, $age )
        {
            $answer = $this->request( 'POST', self::API . '/session/', $this->headers( $settings ), wp_json_encode( array(
                'workflow_id' => (string) $settings[ $kind . '_workflow' ],
                'vendor_data' => (string) $check['id'],
                'callback'    => $return_url,
                'language'    => substr( (string) determine_locale(), 0, 2 ),
            ) ) );

            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            if ( empty( $answer['session_id'] ) || empty( $answer['url'] ) ) {
                return new WP_Error( 'verification_refused', __( 'Didit didn’t start the check.', 'wordplus-sdk' ), array( 'status' => 502 ) );
            }

            return array(
                'reference' => (string) $answer['session_id'],
                'url'       => (string) $answer['url'],
                'extra'     => array( 'number' => (string) ( $answer['session_number'] ?? '' ) ),
                'embed'     => $this->embed( array( 'url' => (string) $answer['url'] ), $settings ),
            );
        }

        public function erase( array $check, array $settings )
        {
            $number = preg_replace( '/\D/', '', (string) ( $check['extra']['number'] ?? '' ) );

            if ( '' === $number ) {
                return true;
            }

            $answer = $this->request( 'POST', self::API . '/sessions/delete/', $this->headers( $settings ), wp_json_encode( array(
                'session_numbers'      => array( $number ),
                'deletion_instruction' => 'privacy_erasure',
            ) ) );

            return is_wp_error( $answer ) ? $answer : true;
        }

        private static function canonical( $value )
        {
            if ( $value instanceof stdClass ) {
                $props = get_object_vars( $value );
                ksort( $props, SORT_STRING );
                $out = new stdClass();
                foreach ( $props as $key => $item ) {
                    $out->{$key} = self::canonical( $item );
                }
                return $out;
            }

            return is_array( $value ) ? array_map( array( __CLASS__, 'canonical' ), $value ) : $value;
        }

        public function verify_webhook( WP_REST_Request $request, array $settings )
        {
            $secret    = (string) ( $settings['webhook_secret'] ?? '' );
            $timestamp = (string) $request->get_header( 'x_timestamp' );
            $raw       = (string) $request->get_body();

            if ( '' === $secret || ! ctype_digit( $timestamp ) || abs( time() - (int) $timestamp ) > 300 ) {
                return new WP_Error( 'verification_signature', 'Not signed.', array( 'status' => 401 ) );
            }

            $decoded  = json_decode( $raw, false );
            $expected = array(
                'x_signature_v2' => null === $decoded ? '' : hash_hmac( 'sha256', (string) wp_json_encode( self::canonical( $decoded ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $secret ),
                'x_signature'    => hash_hmac( 'sha256', $raw, $secret ),
            );

            foreach ( $expected as $header => $signature ) {
                $given = (string) $request->get_header( $header );
                if ( '' !== $given && '' !== $signature && hash_equals( $signature, $given ) ) {
                    return true;
                }
            }

            return new WP_Error( 'verification_signature', 'Not signed.', array( 'status' => 401 ) );
        }

        private function read( array $session, $kind, $age )
        {
            $state  = self::STATES[ (string) ( $session['status'] ?? '' ) ] ?? 'pending';
            $passed = 'passed' === $state;

            if ( $passed && 'age' === $kind && $age > 0 ) {
                $decision = isset( $session['decision'] ) && is_array( $session['decision'] ) ? $session['decision'] : $session;
                $years    = -1;

                foreach ( (array) ( $decision['id_verifications'] ?? array() ) as $document ) {
                    if ( isset( $document['age'] ) && is_numeric( $document['age'] ) ) {
                        $years = (int) $document['age'];
                    } elseif ( ! empty( $document['date_of_birth'] ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', (string) $document['date_of_birth'], $m ) ) {
                        $years = self::age_from( $m[1], $m[2], $m[3] );
                    }
                }

                if ( $years < 0 ) {
                    foreach ( (array) ( $decision['liveness_checks'] ?? array() ) as $liveness ) {
                        if ( isset( $liveness['age_estimation'] ) && is_numeric( $liveness['age_estimation'] ) ) {
                            $years = (int) floor( (float) $liveness['age_estimation'] );
                        }
                    }
                }

                $passed = $years < 0 || $years >= $age;
                $state  = $passed ? 'passed' : 'failed';
            }

            return array( 'state' => $state, 'passed' => $passed );
        }

        public function webhook_reference( WP_REST_Request $request )
        {
            $event = json_decode( (string) $request->get_body(), true );

            return is_array( $event ) ? (string) ( $event['session_id'] ?? '' ) : '';
        }

        public function webhook_decision( WP_REST_Request $request, $kind, array $settings, $age )
        {
            $event  = json_decode( (string) $request->get_body(), true );
            $result = is_array( $event ) ? $this->read( $event, $kind, $age ) : null;

            return $result && 'pending' !== $result['state'] ? $result : null;
        }

        public function result( $reference, $kind, array $settings, $age )
        {
            $answer = $this->request( 'GET', self::API . '/session/' . rawurlencode( (string) $reference ) . '/decision/', $this->headers( $settings ) );

            return is_wp_error( $answer ) ? $answer : $this->read( $answer, $kind, $age );
        }

        public function details( $reference, $kind, array $settings, array $fields = array() )
        {
            $answer = $this->request( 'GET', self::API . '/session/' . rawurlencode( (string) $reference ) . '/decision/', $this->headers( $settings ) );

            if ( is_wp_error( $answer ) ) {
                return $this->details_error( $answer );
            }

            $decision = isset( $answer['decision'] ) && is_array( $answer['decision'] ) ? $answer['decision'] + $answer : $answer;
            $list     = function ( $name ) use ( $decision ) {
                return array_values( array_filter( (array) ( $decision[ $name ] ?? array() ), 'is_array' ) );
            };
            $papers   = $list( 'id_verifications' );
            $paper    = $papers ? $papers[0] : array();
            $live     = $list( 'liveness_checks' );
            $reasons  = array();

            foreach ( $papers as $one ) {
                if ( 'Approved' === ( $one['status'] ?? '' ) ) {
                    $paper = $one;
                    break;
                }
            }

            foreach ( array_merge( $papers, $live, $list( 'face_matches' ) ) as $one ) {
                foreach ( (array) ( $one['warnings'] ?? array() ) as $warning ) {
                    if ( is_array( $warning ) && 'information' !== ( $warning['log_type'] ?? '' ) ) {
                        $reasons[] = array( 'code' => $warning['risk'] ?? '', 'text' => $warning['short_description'] ?? '' );
                    }
                }
            }

            return array(
                'state'       => self::STATES[ (string) ( $answer['status'] ?? '' ) ] ?? 'pending',
                'number'      => $answer['session_number'] ?? '',
                'reasons'     => $reasons,
                'name'        => $paper['full_name'] ?? '',
                'first_name'  => $paper['first_name'] ?? '',
                'last_name'   => $paper['last_name'] ?? '',
                'born'        => self::date_of( $paper['date_of_birth'] ?? '' ),
                'nationality' => $paper['nationality'] ?? '',
                'country'     => $paper['issuing_state'] ?? '',
                'address'     => ( $paper['formatted_address'] ?? '' ) ?: ( $paper['address'] ?? '' ),
                'document'    => array(
                    'type'    => $paper['document_type'] ?? '',
                    'number'  => $paper['document_number'] ?? '',
                    'expires' => self::date_of( $paper['expiration_date'] ?? '' ),
                ),
                'pictures'    => array(
                    array( 'kind' => 'front', 'url' => $paper['front_image'] ?? '' ),
                    array( 'kind' => 'back', 'url' => $paper['back_image'] ?? '' ),
                    array( 'kind' => 'portrait', 'url' => $paper['portrait_image'] ?? '' ),
                    array( 'kind' => 'selfie', 'url' => $live[0]['reference_image'] ?? '' ),
                ),
            );
        }
    }
}
