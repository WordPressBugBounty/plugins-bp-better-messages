<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Verification_Provider' ) ) {
    abstract class WordPlus_SDK_Verification_Provider
    {
        abstract public function label();

        public function about()
        {
            return '';
        }

        public function test_about()
        {
            return '';
        }

        public function embed( array $check, array $settings )
        {
            return null;
        }

        public function privacy()
        {
            return '';
        }

        abstract public function kinds();

        abstract public function fields();

        abstract public function ready( array $settings, $kind = '' );

        abstract public function start( $kind, array $check, $return_url, array $settings, $age );

        abstract public function verify_webhook( WP_REST_Request $request, array $settings );

        abstract public function webhook_reference( WP_REST_Request $request );

        abstract public function webhook_decision( WP_REST_Request $request, $kind, array $settings, $age );

        abstract public function result( $reference, $kind, array $settings, $age );

        public function erase( array $check, array $settings )
        {
            return true;
        }

        public function details( $reference, $kind, array $settings, array $fields = array() )
        {
            /* translators: %s: a verification service's name */
            return new WP_Error( 'verification_no_details', sprintf( __( 'Details of a check at %s can’t be read here. Look in its console.', 'wordplus-sdk' ), $this->label() ), array( 'status' => 501 ) );
        }

        protected function details_error( WP_Error $error )
        {
            $http = (int) ( ( (array) $error->get_error_data() )['http'] ?? 0 );

            if ( 404 === $http || 410 === $http ) {
                /* translators: %s: a verification service's name */
                return new WP_Error( 'verification_gone', sprintf( __( '%s no longer has this check. It was deleted, or the time it keeps checks for is over.', 'wordplus-sdk' ), $this->label() ), array( 'status' => 404 ) );
            }

            if ( 401 === $http || 403 === $http ) {
                /* translators: %s: a verification service's name */
                return new WP_Error( 'verification_key', sprintf( __( '%s refused the key of this site. Check in its console that the key works and may read checks.', 'wordplus-sdk' ), $this->label() ), array( 'status' => 502 ) );
            }

            if ( 429 === $http ) {
                /* translators: %s: a verification service's name */
                return new WP_Error( 'verification_busy', sprintf( __( '%s is asked too often right now. Try again in a minute.', 'wordplus-sdk' ), $this->label() ), array( 'status' => 502 ) );
            }

            if ( $http ) {
                /* translators: 1: a verification service's name, 2: an HTTP status */
                return new WP_Error( 'verification_refused', sprintf( __( '%1$s couldn’t give the details (%2$d). Try again later, or look in its console.', 'wordplus-sdk' ), $this->label(), $http ), array( 'status' => 502, 'http' => $http ) );
            }

            return $error;
        }

        protected static function date_of( $value )
        {
            if ( is_array( $value ) ) {
                $value = sprintf( '%04d-%02d-%02d', (int) ( $value['year'] ?? 0 ), (int) ( $value['month'] ?? 0 ), (int) ( $value['day'] ?? 0 ) );
            }

            return is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[0] : '';
        }

        protected function request( $method, $url, array $headers, $body = null )
        {
            $response = WordPlus_SDK::remote( 'REQUEST', $url, array(
                'method'  => $method,
                'headers' => $headers,
                'body'    => $body,
                'timeout' => 15,
            ), array( 'part' => 'verification', 'service' => $this->label(), 'credentials' => WordPlus_SDK::is_copy() ? 'own' : 'live', 'does' => 'GET' === strtoupper( (string) $method ) ? 'read' : 'money' ) );

            if ( is_wp_error( $response ) && 'wordplus_staging_copy' === $response->get_error_code() ) {
                return $response;
            }

            if ( is_wp_error( $response ) ) {
                /* translators: 1: a verification service's name, 2: why */
                return new WP_Error( 'verification_unreachable', sprintf( __( '%1$s couldn’t be reached: %2$s', 'wordplus-sdk' ), $this->label(), $response->get_error_message() ), array( 'status' => 502 ) );
            }

            $code = (int) wp_remote_retrieve_response_code( $response );
            $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

            if ( $code < 200 || $code >= 300 ) {
                $detail = is_array( $data ) ? (string) ( $data['error']['message'] ?? $data['detail'] ?? $data['message'] ?? '' ) : '';
                /* translators: 1: a verification service's name, 2: an HTTP status, 3: its message */
                return new WP_Error( 'verification_refused', trim( sprintf( __( '%1$s refused the request (%2$d). %3$s', 'wordplus-sdk' ), $this->label(), $code, $detail ) ), array( 'status' => 502, 'http' => $code ) );
            }

            return is_array( $data ) ? $data : array();
        }

        protected static function age_from( $year, $month, $day )
        {
            $year  = (int) $year;
            $month = (int) $month;
            $day   = (int) $day;

            if ( $year < 1900 || $month < 1 || $day < 1 ) {
                return -1;
            }

            $age = (int) gmdate( 'Y' ) - $year;

            if ( (int) gmdate( 'n' ) < $month || ( (int) gmdate( 'n' ) === $month && (int) gmdate( 'j' ) < $day ) ) {
                --$age;
            }

            return $age;
        }
    }
}
