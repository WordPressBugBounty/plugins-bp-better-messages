<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Service_Log' ) ) {
    final class WordPlus_SDK_Service_Log
    {
        const MOST = 20;

        private $option;

        public function __construct( $option )
        {
            $this->option = (string) $option;
        }

        public function option()
        {
            return $this->option;
        }

        public function get()
        {
            $log = $this->stored();

            return array(
                'last_ok'       => $log['last_ok'],
                'failing_since' => $log['failing_since'],
                'failures'      => $log['failures'],
            );
        }

        public function spells()
        {
            return $this->stored()['spells'];
        }

        private function stored()
        {
            $log    = get_option( $this->option, array() );
            $log    = is_array( $log ) ? $log : array();
            $spells = array();

            foreach ( (array) ( $log['spells'] ?? array() ) as $key => $spell ) {
                if ( is_array( $spell ) && (int) ( $spell['since'] ?? 0 ) > 0 ) {
                    $spells[ (string) $key ] = array(
                        'since' => (int) $spell['since'],
                        'count' => max( 1, (int) ( $spell['count'] ?? 1 ) ),
                        'last'  => (int) ( $spell['last'] ?? $spell['since'] ),
                    );
                }
            }

            $since = (int) ( $log['failing_since'] ?? 0 );

            if ( $since > 0 && ! $spells ) {
                $spells[''] = array( 'since' => $since, 'count' => 1, 'last' => $since );
            }

            return array(
                'last_ok'       => (int) ( $log['last_ok'] ?? 0 ),
                'failing_since' => $since,
                'failures'      => array_values( array_filter( (array) ( $log['failures'] ?? array() ), 'is_array' ) ),
                'spells'        => $spells,
            );
        }

        private static function masked( $text )
        {
            $text = (string) preg_replace( '/[A-Z0-9._%+\-]+@([A-Z0-9\-]+(?:\.[A-Z0-9\-]+)*\.[A-Z]{2,})/i', '…@$1', (string) $text );
            $text = (string) preg_replace_callback( '/\+\d[\d\s().\-]{5,}\d/', function ( $found ) {
                $digits = (string) preg_replace( '/\D/', '', $found[0] );

                return strlen( $digits ) >= 7 ? '…' . substr( $digits, -4 ) : $found[0];
            }, $text );

            return (string) preg_replace_callback( '/[A-Za-z0-9_\-.]{24,}/', function ( $found ) {
                return preg_match( '/\d/', $found[0] ) && preg_match( '/[A-Za-z]/', $found[0] ) ? '…' . substr( $found[0], -4 ) : $found[0];
            }, $text );
        }

        private static function key_of( array $more )
        {
            return (string) ( $more['provider'] ?? $more['part'] ?? '' );
        }

        private static function since_of( array $spells )
        {
            return $spells ? min( array_column( $spells, 'since' ) ) : 0;
        }

        public function ok( $which = null )
        {
            $log   = $this->stored();
            $ended = null === $which ? $log['spells'] : array_intersect_key( $log['spells'], array( (string) $which => true ) );

            if ( ! $ended && $log['last_ok'] >= time() - MINUTE_IN_SECONDS ) {
                return;
            }

            $spells               = array_diff_key( $log['spells'], $ended );
            $log['last_ok']       = time();
            $log['spells']        = $spells;
            $log['failing_since'] = self::since_of( $spells );
            update_option( $this->option, $log, false );

            $alerts = self::alerts();

            if ( $alerts ) {
                $alerts->working( $this->option, null === $which ? null : (string) $which, $log );
            }
        }

        public function forget( $which )
        {
            $log   = $this->stored();
            $which = (string) $which;

            if ( isset( $log['spells'][ $which ] ) ) {
                unset( $log['spells'][ $which ] );
                $log['failing_since'] = self::since_of( $log['spells'] );
                update_option( $this->option, $log, false );
            }

            $alerts = self::alerts();

            if ( $alerts ) {
                $alerts->working( $this->option, $which, $log, false );
            }
        }

        public function failed( $code, $text, array $more = array() )
        {
            $log   = $this->stored();
            $key   = self::key_of( $more );
            $spell = $log['spells'][ $key ] ?? array( 'since' => time(), 'count' => 0, 'last' => 0 );

            $spell['count']++;
            $spell['last']          = time();
            $log['spells'][ $key ]  = $spell;
            $log['failing_since']   = self::since_of( $log['spells'] );
            $failure                = array_merge( $more, array(
                'at'   => time(),
                'code' => (string) $code,
                'text' => self::masked( wp_strip_all_tags( (string) $text ) ),
            ) );
            array_unshift( $log['failures'], $failure );
            $log['failures'] = array_slice( $log['failures'], 0, self::MOST );

            update_option( $this->option, $log, false );

            $alerts = self::alerts();

            if ( $alerts ) {
                $alerts->failing( $this->option, $key, $spell, $failure );
            }
        }

        public function heard( $response, $text = '', array $more = array() )
        {
            list( $verdict, $kind, $status ) = self::verdict( $response );

            if ( isset( $more['verdict'] ) ) {
                $verdict = (string) $more['verdict'];
                $kind    = (string) ( $more['kind'] ?? ( '' === $kind ? 'down' : $kind ) );
            }

            unset( $more['verdict'], $more['kind'] );

            if ( 'ok' === $verdict ) {
                $key = self::key_of( $more );
                $this->ok( '' === $key ? null : $key );
            } elseif ( 'failed' === $verdict ) {
                $code = (string) ( $more['code'] ?? ( is_wp_error( $response ) ? $response->get_error_code() : 'http_' . $status ) );
                $text = '' !== (string) $text ? (string) $text : ( is_wp_error( $response ) ? $response->get_error_message() : sprintf( 'HTTP %d', $status ) );

                unset( $more['code'] );
                $this->failed( $code, $text, array_merge( $more, array( 'kind' => $kind, 'status' => $status ) ) );
            }

            return $response;
        }

        public static function verdict( $response )
        {
            if ( is_wp_error( $response ) ) {
                $data = $response->get_error_data();

                if ( 'wordplus_staging_copy' === $response->get_error_code() ) {
                    return array( '', '', 0 );
                }

                if ( is_array( $data ) && ! empty( $data['http'] ) ) {
                    return self::by_status( (int) $data['http'] );
                }

                return array( 'failed', 'unreachable', 0 );
            }

            return self::by_status( is_array( $response ) ? (int) wp_remote_retrieve_response_code( $response ) : 0 );
        }

        const KINDS = array( 'unreachable', 'down', 'keys', 'account', 'limit', 'setup' );

        private static function by_status( $status )
        {
            if ( $status >= 200 && $status < 400 ) {
                return array( 'ok', '', $status );
            }

            if ( 401 === $status || 403 === $status ) {
                return array( 'failed', 'keys', $status );
            }

            if ( 402 === $status ) {
                return array( 'failed', 'account', $status );
            }

            if ( 429 === $status ) {
                return array( 'failed', 'limit', $status );
            }

            if ( $status >= 500 || 408 === $status ) {
                return array( 'failed', 'down', $status );
            }

            if ( $status < 100 ) {
                return array( 'failed', 'unreachable', 0 );
            }

            return array( '', '', $status );
        }

        public function status( $set_up )
        {
            if ( ! $set_up ) {
                return 'off';
            }

            return $this->get()['failing_since'] > 0 ? 'failing' : 'working';
        }

        public function present( $set_up )
        {
            return array( 'status' => $this->status( $set_up ), 'log' => $this->get() );
        }

        private static function alerts()
        {
            return class_exists( 'WordPlus_SDK' ) && method_exists( 'WordPlus_SDK', 'service_alerts' ) ? WordPlus_SDK::service_alerts() : null;
        }
    }
}
