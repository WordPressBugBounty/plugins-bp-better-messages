<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Site' ) ) {
    final class WordPlus_SDK_Site
    {
        const ANSWERS = array( 'staging', 'move', 'separate' );

        const READS_WITH_LIVE_KEYS = array( 'storage' );

        private $sdk;

        private $hooked = false;

        private $noticed = false;

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function stored()
        {
            if ( ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
                return new WP_Error( 'wordplus_read_failed', 'No database.' );
            }

            $stored = WordPlus_SDK::stored_option( WordPlus_SDK::SITE_OPTION, null );

            return is_wp_error( $stored ) || is_array( $stored ) ? $stored : null;
        }

        public function ensure()
        {
            $stored = $this->stored();

            if ( is_wp_error( $stored ) ) {
                return null;
            }

            $here = WordPlus_SDK::here();

            if ( is_array( $stored ) ) {
                return $this->adopt( $stored, $here );
            }

            if ( '' === $here['home'] ) {
                return null;
            }

            $home        = $here['home'];
            $source      = $this->licence_source();
            $provisional = '' !== WordPlus_SDK::site_signal() || WordPlus_SDK::temporary_address( $home );

            if ( '' !== $source && $source !== $home ) {
                $home        = $source;
                $provisional = false;
            }

            $addresses = array( $home => array( 'at' => time(), 'how' => 'made' ) );

            if ( $home === $here['home'] && '' !== $here['siteurl'] ) {
                $addresses[ $here['siteurl'] ] = array( 'at' => time(), 'how' => 'made' );
            }

            $identity = array(
                'id'          => wp_generate_uuid4(),
                'home'        => $home,
                'seal'        => $home,
                'addresses'   => $addresses,
                'made'        => time(),
                'copies'      => array(),
                'moving'      => array(),
                'provisional' => $provisional,
            );

            if ( ! $provisional && $home === $here['home'] ) {
                $found = $this->history();

                if ( $found ) {
                    $identity['history'] = array( 'at' => time(), 'found' => $found );
                }
            }

            $added = $this->add( $identity );

            if ( true !== $added ) {
                $stored = $this->stored();

                return is_array( $stored ) ? $stored : null;
            }

            WordPlus_SDK::forget_site_state();

            return $identity;
        }

        private function adopt( array $identity, array $here )
        {
            if ( empty( $identity['provisional'] ) || '' !== WordPlus_SDK::site_signal() || '' === $here['home'] || WordPlus_SDK::temporary_address( $here['home'] ) ) {
                return $identity;
            }

            $from = isset( $identity['home'] ) ? (string) $identity['home'] : '';
            $own  = isset( $identity['addresses'] ) && is_array( $identity['addresses'] ) ? $identity['addresses'] : array();

            if ( ! isset( $own[ $here['home'] ] ) ) {
                foreach ( array_keys( $own ) as $address ) {
                    $identity['former'][ $address ] = time();
                }

                $identity['addresses'] = array( $here['home'] => array( 'at' => time(), 'how' => 'adopted', 'from' => $from ) );

                if ( '' !== $here['siteurl'] && $here['siteurl'] !== $here['home'] ) {
                    $identity['addresses'][ $here['siteurl'] ] = array( 'at' => time(), 'how' => 'adopted', 'from' => $from );
                }

                $identity['home'] = $here['home'];
            }

            $identity['provisional'] = false;
            $identity['adopted_at']  = time();

            unset( $identity['copies'][ $here['home'] ], $identity['moving'][ $here['home'] ] );

            $this->save( $identity );

            do_action( 'wordplus_site_adopted', $from );

            return $identity;
        }

        private function history()
        {
            global $wpdb;

            $found = array();
            $users = isset( $wpdb->users ) ? WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT ID FROM %i ORDER BY ID LIMIT 1 OFFSET 1", $wpdb->users ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

            if ( is_wp_error( $users ) || ! empty( $users ) ) {
                $found[] = 'members';
            }

            $payments = get_option( 'wordplus_payments', array() );

            if ( is_array( $payments ) && array() !== array_filter( (array) ( $payments['providers'] ?? array() ) ) ) {
                $found[] = 'payments';
            }

            $storage = get_option( 'wordplus_storage', array() );

            if ( is_array( $storage ) && array() !== array_filter( (array) ( $storage['locations'] ?? array() ) ) ) {
                $found[] = 'storage';
            }

            $found = apply_filters( 'wordplus_site_history', $found );

            return array_values( array_unique( array_filter( array_map( 'strval', is_array( $found ) ? $found : array() ) ) ) );
        }

        public function unconfirmed()
        {
            $identity = WordPlus_SDK::site_state()['made'] ? get_option( WordPlus_SDK::SITE_OPTION, null ) : null;

            return is_array( $identity ) && ! empty( $identity['history']['found'] ) && empty( $identity['history']['answered'] )
                && 'live' === WordPlus_SDK::site_state()['state'];
        }

        const SEALED_OPTIONS = array(
            'wordplus_payments'     => 'wordplus-sdk-payments',
            'wordplus_antispam'     => 'wordplus-sdk-antispam',
            'wordplus_sms'          => 'wordplus-sdk-sms',
            'wordplus_verification' => 'wordplus-sdk-verification',
            'wordplus_ai_keys'      => 'wordplus-sdk-ai-keys',
        );

        public function reseal_once()
        {
            $state = WordPlus_SDK::site_state();

            $loaded = get_option( WordPlus_SDK::SITE_OPTION, null );

            if ( 'live' !== $state['state'] || '' !== $state['why'] || $state['moved'] || ( is_array( $loaded ) && ! empty( $loaded['resealed'] ) ) ) {
                return;
            }

            $identity = $this->stored();

            if ( ! is_array( $identity ) || empty( $identity['id'] ) || ! empty( $identity['resealed'] ) ) {
                return;
            }

            WordPlus_SDK::sealing();

            foreach ( self::SEALED_OPTIONS as $option => $label ) {
                WordPlus_SDK_Seal::reseal_option( $option, $label );
            }

            $identity['resealed'] = time();
            $this->save( $identity );
        }

        private function licence_source()
        {
            foreach ( $this->sdk->products() as $product ) {
                $source = $product->licence()->copy_source();

                if ( null !== $source && ! empty( $source['url'] ) ) {
                    return WordPlus_SDK::address( $source['url'] );
                }
            }

            return '';
        }

        private function add( array $identity )
        {
            global $wpdb;

            $added = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", $wpdb->options, WordPlus_SDK::SITE_OPTION, maybe_serialize( $identity ) ) );

            if ( false === $added ) {
                return false;
            }

            $this->forget_caches();

            return 1 === (int) $added;
        }

        private function save( array $identity )
        {
            update_option( WordPlus_SDK::SITE_OPTION, $identity, true );
            $this->forget_caches();
            WordPlus_SDK::forget_site_state();
        }

        private function forget_caches()
        {
            wp_cache_delete( WordPlus_SDK::SITE_OPTION, 'options' );
            wp_cache_delete( 'alloptions', 'options' );

            $notoptions = wp_cache_get( 'notoptions', 'options' );

            if ( is_array( $notoptions ) && isset( $notoptions[ WordPlus_SDK::SITE_OPTION ] ) ) {
                unset( $notoptions[ WordPlus_SDK::SITE_OPTION ] );
                wp_cache_set( 'notoptions', $notoptions, 'options' );
            }
        }

        public function carry( $old, $new )
        {
            $from = WordPlus_SDK::address( $old );
            $to   = WordPlus_SDK::address( $new );

            if ( '' === $from || '' === $to || $from === $to || '' !== WordPlus_SDK::site_signal() ) {
                return;
            }

            $identity = $this->stored();

            if ( ! is_array( $identity ) || empty( $identity['id'] ) ) {
                return;
            }

            $own = WordPlus_SDK::own_addresses( $identity );

            if ( ! isset( $own[ $from ] ) || isset( $own[ $to ] ) ) {
                WordPlus_SDK::forget_site_state();

                return;
            }

            $identity['addresses'][ $to ] = array( 'at' => time(), 'how' => 'carried', 'from' => $from );

            if ( isset( $identity['home'] ) && $identity['home'] === $from ) {
                $identity['home'] = $to;
            }

            unset( $identity['copies'][ $to ], $identity['moving'][ $to ] );

            $this->save( $identity );
        }

        public function answer( $answer, $user_id = 0 )
        {
            $answer = (string) $answer;
            $state  = WordPlus_SDK::site_state( true );

            if ( 'live' === $state['state'] && '' === $state['why'] && $this->unconfirmed() && in_array( $answer, array( 'staging', 'live' ), true ) ) {
                $identity = $this->stored();

                if ( ! is_array( $identity ) ) {
                    return WordPlus_SDK::unread_error();
                }

                $identity['history']['answered'] = array( 'answer' => $answer, 'at' => time(), 'by' => (int) $user_id );

                if ( 'staging' === $answer ) {
                    $identity['staged'][ $state['here'] ]  = time();
                    $identity['copies'][ $state['here'] ] = array( 'answer' => 'staging', 'at' => time(), 'by' => (int) $user_id );
                }

                $this->save( $identity );

                $told = 'staging' === $answer ? $this->tell_licences( 'staging' ) : true;

                do_action( 'wordplus_site_answered', $answer, $state );

                return is_wp_error( $told ) ? $told : WordPlus_SDK::site_state( true );
            }

            if ( 'live' === $answer && $this->staged_here( $state ) ) {
                $identity = $this->stored();

                if ( ! is_array( $identity ) ) {
                    return WordPlus_SDK::unread_error();
                }

                unset( $identity['staged'][ $state['here'] ], $identity['copies'][ $state['here'] ] );

                foreach ( array( 'staged', 'copies' ) as $key ) {
                    if ( empty( $identity[ $key ] ) ) {
                        unset( $identity[ $key ] );
                    }
                }

                $identity['history']['answered'] = array( 'answer' => 'live', 'at' => time(), 'by' => (int) $user_id );
                $this->save( $identity );

                do_action( 'wordplus_site_answered', $answer, $state );

                return WordPlus_SDK::site_state( true );
            }

            if ( ! in_array( $answer, self::ANSWERS, true ) ) {
                return new WP_Error( 'wordplus_site_answer', __( 'That is not an answer this question takes.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            if ( 'live' === $state['state'] ) {
                if ( null === $this->licence_question() ) {
                    return new WP_Error( 'wordplus_site_live', __( 'This is the live site, so there is nothing to answer.', 'wordplus-sdk' ), array( 'status' => 409 ) );
                }

                $told = $this->tell_licences( $answer );

                return is_wp_error( $told ) ? $told : $state;
            }

            if ( 'unreadable' === $state['why'] ) {
                return WordPlus_SDK::unread_error();
            }

            if ( 'address' !== $state['why'] ) {
                return 'staging' === $answer ? $state : new WP_Error( 'wordplus_site_signal', __( 'This server says it runs a staging copy, so it stays one. To make it the live site, change that in wp-config.php first.', 'wordplus-sdk' ), array( 'status' => 409 ) );
            }

            $identity = $this->stored();

            if ( ! is_array( $identity ) ) {
                return WordPlus_SDK::unread_error();
            }

            $here = $state['here'];

            if ( 'staging' === $answer ) {
                unset( $identity['moving'][ $here ] );
                $identity['copies'][ $here ] = array( 'answer' => 'staging', 'at' => time(), 'by' => (int) $user_id );
            } else {
                $identity['moving'][ $here ] = array( 'answer' => $answer, 'at' => time(), 'by' => (int) $user_id, 'from' => $state['of'] );
            }

            $this->save( $identity );

            $told = 'staging' === $answer ? $this->tell_licences( 'staging' ) : true;

            do_action( 'wordplus_site_answered', $answer, $state );

            return is_wp_error( $told ) ? $told : WordPlus_SDK::site_state( true );
        }

        public function staged_here( $state = null )
        {
            $state = is_array( $state ) ? $state : WordPlus_SDK::site_state();

            if ( 'copy' !== $state['state'] || 'address' !== $state['why'] || '' === $state['here'] || $state['here'] !== $state['of'] ) {
                return false;
            }

            $identity = $this->stored();

            return is_array( $identity ) && ! empty( $identity['staged'][ $state['here'] ] );
        }

        private function tell_licences( $answer )
        {
            $told  = array();
            $error = true;

            foreach ( $this->sdk->products() as $product ) {
                $licence = $product->licence();
                $store   = $product->licence_store();

                if ( isset( $told[ $store ] ) || null === $licence->copy_state() ) {
                    continue;
                }

                $told[ $store ] = true;
                $answered       = $licence->answer_copy( $answer );

                if ( is_wp_error( $answered ) && true === $error ) {
                    $error = $product->admin() ? $product->admin()->error( $answered ) : $answered;
                }
            }

            return $error;
        }

        public function proofs()
        {
            $proofs = array();
            $of     = (string) WordPlus_SDK::site_state()['of'];

            if ( '' !== $of ) {
                $proofs['address'] = array(
                    /* translators: %s: the address the site was at */
                    'label'  => sprintf( __( 'Ask %s whether it still runs this site', 'wordplus-sdk' ), $of ),
                    'secret' => false,
                    'check'  => array( $this, 'old_address_gone' ),
                );
            }

            foreach ( array( $this->sdk->payments(), $this->sdk->storage() ) as $part ) {
                if ( $part && method_exists( $part, 'move_proof' ) ) {
                    $proof = $part->move_proof();

                    if ( is_array( $proof ) && ! empty( $proof['id'] ) ) {
                        $proofs[ (string) $proof['id'] ] = $proof;
                    }
                }
            }

            $proofs = apply_filters( 'wordplus_site_proofs', $proofs );

            return array_filter( is_array( $proofs ) ? $proofs : array(), function ( $proof ) {
                return is_array( $proof ) && isset( $proof['label'], $proof['check'] ) && is_callable( $proof['check'] );
            } );
        }

        public function prove( $proof, $secret )
        {
            $state = WordPlus_SDK::site_state( true );

            if ( 'copy' !== $state['state'] || ! in_array( $state['answer'], array( 'move', 'separate' ), true ) ) {
                return new WP_Error( 'wordplus_site_not_moving', __( 'Say first that this site moved here.', 'wordplus-sdk' ), array( 'status' => 409 ) );
            }

            $proofs = $this->proofs();
            $secret = trim( (string) $secret );

            if ( ! isset( $proofs[ $proof ] ) || ( '' === $secret && false !== ( $proofs[ $proof ]['secret'] ?? true ) ) ) {
                return new WP_Error( 'wordplus_site_proof', __( 'Enter one of the live site’s keys to finish the move.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            try {
                $checked = call_user_func( $proofs[ $proof ]['check'], $secret );
            } catch ( \Throwable $e ) {
                $checked = new WP_Error( 'wordplus_site_proof', '' );
            }

            if ( true !== $checked ) {
                return new WP_Error( 'wordplus_site_proof_refused', is_wp_error( $checked ) && '' !== $checked->get_error_message() ? $checked->get_error_message() : __( 'The provider didn’t accept that key, so this site stays a copy.', 'wordplus-sdk' ), array( 'status' => 403 ) );
            }

            return $this->moved( (string) $proof );
        }

        const OLD_ADDRESS_HOPS = 4;

        const OLD_ADDRESS_WAIT = 5;

        public function old_address_gone()
        {
            $state = WordPlus_SDK::site_state( true );
            $of    = (string) $state['of'];

            if ( '' === $of || '' === $state['id'] ) {
                return new WP_Error( 'wordplus_site_proof', __( 'This site doesn’t know which address it was at.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $said = array( 'why' => 'none', 'code' => 0 );

            foreach ( array( 'https', 'http' ) as $scheme ) {
                $said = $this->ask_old_address( $scheme . '://' . $of . '/?rest_route=/wordplus/v1/site/is&id=' . hash( 'sha256', $state['id'] ), $of );

                if ( ! is_array( $said ) ) {
                    return $said;
                }

                if ( 'none' !== $said['why'] ) {
                    break;
                }
            }

            switch ( $said['why'] ) {
                case 'blocked':
                    /* translators: %s: the address the site was at */
                    $words = sprintf( __( 'This site doesn’t send requests to other sites, so it can’t ask %s whether the site still runs there.', 'wordplus-sdk' ), $of );
                    break;
                case 'elsewhere':
                    /* translators: %s: the address the site was at */
                    $words = sprintf( __( '%s sends visitors elsewhere, so it can’t be told whether the site still runs there.', 'wordplus-sdk' ), $of );
                    break;
                case 'answer':
                    $words = 200 === $said['code']
                        /* translators: %s: the address the site was at */
                        ? sprintf( __( '%s answered, but not as a site of its own, so it can’t be told whether the site still runs there.', 'wordplus-sdk' ), $of )
                        /* translators: 1: the address the site was at, 2: an HTTP status code */
                        : sprintf( __( '%1$s answered with HTTP %2$d, so it can’t be told whether the site still runs there.', 'wordplus-sdk' ), $of, $said['code'] );
                    break;
                default:
                    /* translators: %s: the address the site was at */
                    $words = sprintf( __( '%s didn’t answer, so it can’t be told whether the site still runs there.', 'wordplus-sdk' ), $of );
            }

            return new WP_Error( 'wordplus_site_cant_tell', $words . ' ' . __( 'To finish the move, enter one of the live site’s keys, add this address to WORDPLUS_SITE_ADDRESSES in wp-config.php, or run wp wordplus site declare move.', 'wordplus-sdk' ), array( 'status' => 409 ) );
        }

        private function ask_old_address( $url, $of )
        {
            $ask  = array( 'part' => 'site', 'service' => 'the-old-address', 'credentials' => 'none', 'does' => 'read' );
            $args = array(
                'timeout'     => self::OLD_ADDRESS_WAIT,
                'redirection' => 0,
                'user-agent'  => 'WordPlus',
                'cookies'     => array(),
                'headers'     => array( 'Accept' => 'application/json' ),
            );

            for ( $hop = 0; $hop < self::OLD_ADDRESS_HOPS; $hop++ ) {
                $answer = WordPlus_SDK::remote( 'GET', $url, $args, $hop > 0 ? array_merge( $ask, array( 'safe' => true ) ) : $ask );

                if ( is_wp_error( $answer ) ) {
                    return array( 'why' => 'http_request_not_executed' === $answer->get_error_code() ? 'blocked' : 'none', 'code' => 0 );
                }

                $code = (int) wp_remote_retrieve_response_code( $answer );

                if ( $code >= 300 && $code < 400 ) {
                    $next = self::absolute( (string) wp_remote_retrieve_header( $answer, 'location' ), $url );

                    if ( '' !== $next && self::own_target( $next ) ) {
                        return true;
                    }

                    if ( '' === $next || ! $this->reachable( $next ) ) {
                        return array( 'why' => 'elsewhere', 'code' => $code );
                    }

                    $url = $next;
                    continue;
                }

                $body = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
                $ours = 200 === $code && is_array( $body ) && isset( $body['here'], $body['site'] ) && is_bool( $body['here'] ) && is_bool( $body['site'] );

                if ( $ours && $body['here'] ) {
                    /* translators: %s: the address the site was at */
                    return new WP_Error( 'wordplus_site_still_there', sprintf( __( 'The site is still running at %s: this is a copy of it.', 'wordplus-sdk' ), $of ), array( 'status' => 409 ) );
                }

                if ( $ours && $body['site'] && WordPlus_SDK::address( $url ) === $of ) {
                    return true;
                }

                return array( 'why' => $ours ? 'elsewhere' : 'answer', 'code' => $code );
            }

            return array( 'why' => 'elsewhere', 'code' => 0 );
        }

        private static function absolute( $location, $base )
        {
            $location = trim( (string) $location );
            $parts    = wp_parse_url( (string) $base );

            if ( '' === $location || preg_match( '#^https?://#i', $location ) ) {
                return $location;
            }

            if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return '';
            }

            if ( 0 === strpos( $location, '//' ) ) {
                return $parts['scheme'] . ':' . $location;
            }

            return '/' === $location[0] ? $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $location : '';
        }

        private static function own_target( $url )
        {
            $address = WordPlus_SDK::address( $url );
            $here    = WordPlus_SDK::here();

            foreach ( array_filter( array( $here['home'], $here['siteurl'] ) ) as $own ) {
                if ( '' !== $address && ( $address === $own || 0 === strpos( $address, $own . '/' ) ) ) {
                    return true;
                }
            }

            return false;
        }

        private function reachable( $url )
        {
            if ( ! class_exists( 'WordPlus_SDK_Link_Previews_Address' ) ) {
                $file = $this->sdk->path( 'src/link-previews/class-link-previews-address.php' );

                if ( is_readable( $file ) ) {
                    require_once $file;
                }
            }

            $guard = class_exists( 'WordPlus_SDK_Link_Previews_Address' );

            if ( $guard ) {
                $parsed = WordPlus_SDK_Link_Previews_Address::parse( $url );

                if ( is_wp_error( $parsed ) ) {
                    return false;
                }

                $ips = '' !== $parsed['literal'] ? array( $parsed['literal'] ) : self::resolve( $parsed['host'] );
            } else {
                $scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
                $host   = trim( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), '[]' );

                if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || 'localhost' === $host || ( false === strpos( $host, '.' ) && false === strpos( $host, ':' ) ) ) {
                    return false;
                }

                $ips = false !== filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : self::resolve( $host );
            }

            foreach ( $ips as $ip ) {
                $public = $guard ? WordPlus_SDK_Link_Previews_Address::is_public( $ip ) : false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );

                if ( ! $public ) {
                    return false;
                }
            }

            return array() !== $ips;
        }

        private static function resolve( $host )
        {
            $given = apply_filters( 'wordplus_site_resolve', null, (string) $host );

            if ( is_array( $given ) ) {
                return array_values( array_filter( array_map( 'strval', $given ) ) );
            }

            $found = gethostbynamel( (string) $host );

            if ( is_array( $found ) && $found ) {
                return array_values( array_unique( $found ) );
            }

            $v6 = function_exists( 'dns_get_record' ) ? @dns_get_record( (string) $host, DNS_AAAA ) : array();

            return is_array( $v6 ) ? array_values( array_filter( array_map( function ( $record ) {
                return isset( $record['ipv6'] ) ? (string) $record['ipv6'] : '';
            }, $v6 ) ) ) : array();
        }

        public function rest_is( WP_REST_Request $request )
        {
            $asked    = strtolower( (string) $request->get_param( 'id' ) );
            $identity = $this->stored();

            if ( is_wp_error( $identity ) ) {
                return new WP_Error( 'wordplus_read_failed', __( 'This site can’t tell now. Try again in a while.', 'wordplus-sdk' ), array( 'status' => 503 ) );
            }

            $site = is_array( $identity ) && ! empty( $identity['id'] );
            $here = $site && preg_match( '/^[0-9a-f]{64}$/', $asked ) && hash_equals( hash( 'sha256', (string) $identity['id'] ), $asked );

            return array( 'here' => (bool) $here, 'site' => $site );
        }

        public function moved( $how )
        {
            $state    = WordPlus_SDK::site_state( true );
            $identity = $this->stored();

            if ( is_wp_error( $identity ) ) {
                return WordPlus_SDK::unread_error();
            }

            $identity = is_array( $identity ) && ! empty( $identity['id'] ) ? $identity : array( 'id' => wp_generate_uuid4(), 'made' => time() );
            $here     = WordPlus_SDK::here();
            $answer   = isset( $identity['moving'][ $here['home'] ]['answer'] ) ? (string) $identity['moving'][ $here['home'] ]['answer'] : 'move';
            $former   = isset( $identity['addresses'] ) && is_array( $identity['addresses'] ) ? $identity['addresses'] : array();

            foreach ( $former as $address => $entry ) {
                $identity['former'][ $address ] = time();
            }

            $identity['addresses'] = array( $here['home'] => array( 'at' => time(), 'how' => 'moved', 'from' => $state['of'], 'proof' => (string) $how ) );

            if ( '' !== $here['siteurl'] && $here['siteurl'] !== $here['home'] ) {
                $identity['addresses'][ $here['siteurl'] ] = array( 'at' => time(), 'how' => 'moved', 'from' => $state['of'], 'proof' => (string) $how );
            }

            $identity['home']     = $here['home'];
            $identity['seal']     = $here['home'];
            $identity['moved_at'] = time();

            unset( $identity['moving'][ $here['home'] ], $identity['copies'][ $here['home'] ] );

            $this->save( $identity );
            $this->tell_licences( 'separate' === $answer ? 'separate' : 'move' );

            $storage = false !== get_option( 'wordplus_storage_copy_' . substr( md5( $here['home'] ), 0, 12 ), false ) ? $this->sdk->storage() : null;

            if ( $storage && method_exists( $storage, 'take_copys_own' ) ) {
                $storage->take_copys_own( $here['home'] );
            }

            do_action( 'wordplus_site_moved', $state['of'], (string) $how );

            return WordPlus_SDK::site_state( true );
        }

        public function gate( array $ask )
        {
            $ask = array_merge( array( 'service' => '', 'part' => '', 'credentials' => 'live', 'does' => 'change', 'asked' => false, 'cleared' => false ), $ask );

            $state = WordPlus_SDK::site_state();

            if ( 'live' === $state['state'] && 'unmade' === $state['why'] ) {
                $this->ensure();
                $state = WordPlus_SDK::site_state( true );

                if ( 'unmade' === $state['why'] ) {
                    $state = array_merge( $state, array( 'state' => 'copy', 'why' => 'unreadable' ) );
                }
            }

            if ( 'live' === $state['state'] ) {
                return true;
            }

            if ( 'licence' === $ask['part'] ) {
                return true;
            }

            $does        = (string) $ask['does'];
            $credentials = (string) $ask['credentials'];

            if ( 'read' === $does && ( 'none' === $credentials || 'own' === $credentials || ( 'live' === $credentials && in_array( $ask['part'], self::READS_WITH_LIVE_KEYS, true ) ) ) ) {
                return true;
            }

            if ( 'own' === $credentials && 'person' !== $does && 'unreadable' !== $state['why'] ) {
                return true;
            }

            if ( 'person' === $does && ( ! empty( $ask['asked'] ) || ! empty( $ask['cleared'] ) ) && 'live' !== $credentials ) {
                return true;
            }

            if ( 'read' === $does && WordPlus_SDK::typing() && 'unreadable' !== $state['why'] ) {
                return true;
            }

            do_action( 'wordplus_site_refused', $ask, $state );

            return self::refusal( (string) $ask['part'], (string) $ask['service'], self::untold( $state ) );
        }

        private static function untold( array $state )
        {
            return in_array( $state['why'], array( 'unreadable', 'unmade' ), true );
        }

        public static function refusal( $part = '', $service = '', $unread = false )
        {
            return new WP_Error( 'wordplus_staging_copy', self::words( $part ), array( 'status' => 409, 'copy' => true, 'part' => (string) $part, 'service' => (string) $service ) + ( $unread ? array( 'unread' => true ) : array() ) );
        }

        public static function words( $part )
        {
            switch ( (string) $part ) {
                case 'payments':
                    return __( 'Off on this staging copy, so the live site’s payments are safe.', 'wordplus-sdk' );
                case 'storage':
                    return __( 'Off on this staging copy, so the live site’s files are safe.', 'wordplus-sdk' );
                case 'people':
                case 'email':
                case 'push':
                case 'sms':
                    return __( 'Off on this staging copy, so no member of the live site is contacted.', 'wordplus-sdk' );
                case 'realtime':
                    return __( 'Off on this staging copy, so the live site’s rooms are safe.', 'wordplus-sdk' );
                default:
                    return __( 'Off on this staging copy, so the live site’s accounts are safe.', 'wordplus-sdk' );
            }
        }

        const HELD_OPTION = 'wordplus_site_held';

        private $held = array();

        public function may_contact( $user_id, $why = '' )
        {
            $state = WordPlus_SDK::site_state();

            if ( 'live' === $state['state'] && 'unmade' === $state['why'] ) {
                $this->ensure();
                $state = WordPlus_SDK::site_state( true );
            }

            if ( 'live' === $state['state'] && 'unmade' !== $state['why'] ) {
                return true;
            }

            if ( WordPlus_SDK::asked() || ( (int) $user_id > 0 && function_exists( 'user_can' ) && user_can( (int) $user_id, 'manage_options' ) ) ) {
                return true;
            }

            $why = '' !== (string) $why ? substr( sanitize_key( (string) $why ), 0, 40 ) : 'other';

            if ( array() === $this->held ) {
                add_action( 'shutdown', array( $this, 'keep_held' ) );
            }

            $this->held[ $why ] = ( isset( $this->held[ $why ] ) ? $this->held[ $why ] : 0 ) + 1;

            $refusal = self::refusal( 'people', 'a-person', self::untold( $state ) );

            return new WP_Error( $refusal->get_error_code(), $refusal->get_error_message(), array_merge( (array) $refusal->get_error_data(), array( 'held' => true, 'instead' => $this->instead() ) ) );
        }

        public function keep_held()
        {
            if ( array() === $this->held ) {
                return;
            }

            $all  = get_option( self::HELD_OPTION, array() );
            $all  = is_array( $all ) ? $all : array();
            $here = (string) WordPlus_SDK::site_state()['here'];
            $mine = isset( $all[ $here ] ) && is_array( $all[ $here ] ) ? $all[ $here ] : array( 'count' => 0, 'by' => array(), 'since' => time(), 'instead' => 0 );

            foreach ( $this->held as $why => $count ) {
                $mine['count']      += $count;
                $mine['by'][ $why ] = ( isset( $mine['by'][ $why ] ) ? (int) $mine['by'][ $why ] : 0 ) + $count;
            }

            $all[ $here ] = $mine;
            $this->held   = array();

            update_option( self::HELD_OPTION, $all, false );
        }

        public function held()
        {
            $all  = get_option( self::HELD_OPTION, array() );
            $here = (string) WordPlus_SDK::site_state()['here'];
            $mine = is_array( $all ) && isset( $all[ $here ] ) && is_array( $all[ $here ] ) ? $all[ $here ] : array();
            $kept = array_merge( array( 'count' => 0, 'by' => array(), 'since' => 0, 'instead' => 0 ), $mine );

            foreach ( $this->held as $count ) {
                $kept['count'] += $count;
            }

            return $kept;
        }

        public function instead()
        {
            $user = (int) $this->held()['instead'];

            return $user > 0 && function_exists( 'user_can' ) && user_can( $user, 'manage_options' ) ? $user : 0;
        }

        public function send_instead( $user_id )
        {
            $all  = get_option( self::HELD_OPTION, array() );
            $all  = is_array( $all ) ? $all : array();
            $here = (string) WordPlus_SDK::site_state()['here'];

            $all[ $here ]            = array_merge( array( 'count' => 0, 'by' => array(), 'since' => time() ), isset( $all[ $here ] ) && is_array( $all[ $here ] ) ? $all[ $here ] : array() );
            $all[ $here ]['instead'] = (int) $user_id;

            update_option( self::HELD_OPTION, $all, false );
        }

        public function rest_instead()
        {
            if ( ! current_user_can( 'manage_options' ) || ! WordPlus_SDK::is_copy() ) {
                wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wordplus-sdk' ), '', array( 'response' => 403 ) );
            }

            check_admin_referer( 'wordplus_site_instead' );

            $this->send_instead( empty( $_GET['stop'] ) ? get_current_user_id() : 0 );

            wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
            exit;
        }

        public function summary()
        {
            $state = WordPlus_SDK::site_state( true );

            return array_merge( $state, array(
                'question' => 'copy' === $state['state'] && '' === $state['answer'],
                'live'     => $this->unconfirmed(),
                'unstage'  => $this->staged_here( $state ),
                'moving'   => 'copy' === $state['state'] && in_array( $state['answer'], array( 'move', 'separate' ), true ),
                'proofs'   => array_values( array_map( function ( $id, $proof ) {
                    return array( 'id' => (string) $id, 'label' => (string) $proof['label'], 'typed' => false !== ( $proof['secret'] ?? true ) );
                }, array_keys( $this->proofs() ), $this->proofs() ) ),
            ) );
        }

        public function can_administer()
        {
            return current_user_can( 'manage_options' );
        }

        public function routes()
        {
            register_rest_route( 'wordplus/v1', '/site', array(
                'methods'             => 'GET',
                'callback'            => function () {
                    return $this->summary();
                },
                'permission_callback' => array( $this, 'can_administer' ),
            ) );

            register_rest_route( 'wordplus/v1', '/site/answer', array(
                'methods'             => 'POST',
                'callback'            => function ( WP_REST_Request $request ) {
                    $result = $this->answer( (string) $request->get_param( 'answer' ), get_current_user_id() );

                    return is_wp_error( $result ) ? $result : $this->summary();
                },
                'permission_callback' => array( $this, 'can_administer' ),
                'args'                => array( 'answer' => array( 'required' => true, 'type' => 'string', 'enum' => array_merge( self::ANSWERS, array( 'live' ) ) ) ),
            ) );

            register_rest_route( 'wordplus/v1', '/site/is', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_is' ),
                'permission_callback' => '__return_true',
                'args'                => array( 'id' => array( 'required' => true, 'type' => 'string' ) ),
            ) );

            register_rest_route( 'wordplus/v1', '/site/prove', array(
                'methods'             => 'POST',
                'callback'            => function ( WP_REST_Request $request ) {
                    $result = $this->prove( (string) $request->get_param( 'proof' ), (string) $request->get_param( 'secret' ) );

                    return is_wp_error( $result ) ? $result : $this->summary();
                },
                'permission_callback' => array( $this, 'can_administer' ),
                'args'                => array(
                    'proof'  => array( 'required' => true, 'type' => 'string' ),
                    'secret' => array( 'required' => true, 'type' => 'string' ),
                ),
            ) );
        }

        public function admin_hooks()
        {
            if ( $this->hooked ) {
                return;
            }

            $this->hooked = true;

            add_action( 'admin_notices', array( $this, 'notice' ) );
            add_action( 'network_admin_notices', array( $this, 'notice' ) );
            add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 100 );
            add_action( 'admin_post_wordplus_site_instead', array( $this, 'rest_instead' ) );
            add_action( 'admin_post_wordplus_site_live', array( $this, 'rest_live' ) );
            add_filter( 'site_status_tests', array( $this, 'site_health_tests' ) );
            add_filter( 'debug_information', array( $this, 'site_health_info' ) );
        }

        private function wordplus_screen()
        {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            $id     = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';

            if ( in_array( $id, array( 'dashboard', 'dashboard-network' ), true ) ) {
                return true;
            }

            foreach ( $this->sdk->products() as $product ) {
                $parent = (string) $product->get( 'menu.parent' );

                if ( '' !== $parent && '' !== $id && false !== strpos( $id, $parent ) ) {
                    return true;
                }
            }

            return false;
        }

        public function notice()
        {
            if ( $this->noticed || ! current_user_can( 'manage_options' ) || empty( $this->sdk->products() ) ) {
                return;
            }

            $state   = WordPlus_SDK::site_state();
            $licence = $this->licence_question();
            $waiting = 'copy' === $state['state'] && ( '' === $state['answer'] || in_array( $state['answer'], array( 'move', 'separate' ), true ) );

            if ( null === $licence && $this->unconfirmed() && $this->wordplus_screen() ) {
                $this->noticed = true;
                $this->live_question( $state );

                return;
            }


            if ( ! ( $waiting && $this->wordplus_screen() ) && null === $licence ) {
                return;
            }

            $this->noticed = true;
            $summary       = $this->summary();
            $own           = '' === $state['of'] || $state['of'] === $state['here'];
            $of            = $own && null !== $licence && '' !== $licence['of'] ? $licence['of'] : $state['of'];
            $id            = 'wordplus-site-copy';
            $signal        = in_array( $state['why'], array( 'constant', 'environment', 'host' ), true );
            ?>
            <div class="notice notice-warning" id="<?php echo esc_attr( $id ); ?>">
                <?php if ( $summary['moving'] ) : ?>
                    <p><strong><?php esc_html_e( 'Finish the move: prove this site holds the live site’s accounts', 'wordplus-sdk' ); ?></strong></p>
                    <p><?php esc_html_e( 'Until then this site works as a staging copy. Enter one of the live site’s keys, and its provider is asked whether it works, or ask the old address: it proves the move only when it sends visitors here or another site answers there. Every part then asks for its own keys again on this address.', 'wordplus-sdk' ); ?></p>
                    <?php
                    $typed = array_filter( $summary['proofs'], function ( $proof ) {
                        return $proof['typed'];
                    } );
                    ?>
                    <?php if ( ! empty( $typed ) ) : ?>
                        <p class="wordplus-notice-actions">
                            <select data-proof>
                                <?php foreach ( $typed as $proof ) : ?>
                                    <option value="<?php echo esc_attr( $proof['id'] ); ?>"><?php echo esc_html( $proof['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="password" data-secret autocomplete="new-password" data-1p-ignore="true" data-lpignore="true" data-bwignore="true" data-form-type="other" spellcheck="false" class="regular-text" aria-label="<?php esc_attr_e( 'The key', 'wordplus-sdk' ); ?>">
                            <button type="button" class="button button-primary" data-prove><?php esc_html_e( 'Finish the move', 'wordplus-sdk' ); ?></button>
                        </p>
                    <?php endif; ?>
                    <?php foreach ( $summary['proofs'] as $proof ) : ?>
                        <?php if ( ! $proof['typed'] ) : ?>
                            <p class="wordplus-notice-actions"><button type="button" class="button" data-prove-without="<?php echo esc_attr( $proof['id'] ); ?>"><?php echo esc_html( $proof['label'] ); ?></button></p>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <p class="description"><?php esc_html_e( 'The move can also be finished with this address in WORDPLUS_SITE_ADDRESSES in wp-config.php, or with wp wordplus site declare move.', 'wordplus-sdk' ); ?></p>
                    <p class="wordplus-notice-actions"><button type="button" class="button" data-answer="staging"><?php esc_html_e( 'It is a staging copy after all', 'wordplus-sdk' ); ?></button></p>
                <?php else : ?>
                    <p><strong><?php
                    if ( '' !== $of ) {
                        /* translators: 1: this site's address, 2: the live site's address */
                        echo esc_html( sprintf( __( '%1$s looks like a copy of %2$s. What is it?', 'wordplus-sdk' ), $state['here'], $of ) );
                    } else {
                        /* translators: %s: this site's address */
                        echo esc_html( sprintf( __( 'This server says %s is a staging copy.', 'wordplus-sdk' ), $state['here'] ) );
                    }
                    ?></strong></p>
                    <p><?php
                    echo esc_html( null !== $licence && '' !== $licence['refused']
                        ? __( 'Until you answer, it works as a staging copy: no payment, file or member of the live site is touched, and the licence can’t keep it as a staging copy now, so the cloud is off here.', 'wordplus-sdk' )
                        : __( 'Until you answer, it works as a staging copy: no payment, file or member of the live site is touched from here.', 'wordplus-sdk' ) );
                    ?></p>
                    <p class="wordplus-notice-actions">
                        <button type="button" class="button button-primary" data-answer="staging"><?php esc_html_e( 'A staging copy', 'wordplus-sdk' ); ?></button>
                        <?php if ( ! $signal ) : ?>
                            <button type="button" class="button" data-answer="move"><?php esc_html_e( 'The site moved here', 'wordplus-sdk' ); ?></button>
                            <button type="button" class="button" data-answer="separate"><?php esc_html_e( 'A separate site', 'wordplus-sdk' ); ?></button>
                        <?php endif; ?>
                    </p>
                    <p class="description"><?php
                    echo esc_html( $signal
                        ? __( 'This server says so itself (WordPress’s environment type, the host, or wp-config.php), so it stays a staging copy here.', 'wordplus-sdk' )
                        : __( 'A staging copy shows the live site’s payments and files and changes none of them. A move or a separate site asks for one of the live site’s keys before it takes over.', 'wordplus-sdk' ) );
                    ?></p>
                <?php endif; ?>
            </div>
            <?php
            wp_register_script( $id, false, array(), null, true );
            wp_enqueue_script( $id );
            wp_add_inline_script( $id, self::NOTICE_SCRIPT . '( ' . wp_json_encode( array(
                'id'     => $id,
                'answer' => rest_url( 'wordplus/v1/site/answer' ),
                'prove'  => rest_url( 'wordplus/v1/site/prove' ),
                'nonce'  => wp_create_nonce( 'wp_rest' ),
                'failed' => __( 'That didn’t go through. Please try again in a minute.', 'wordplus-sdk' ),
            ) ) . ' );' );
        }

        private function live_question( array $state )
        {
            $id = 'wordplus-site-copy';
            ?>
            <div class="notice notice-info" id="<?php echo esc_attr( $id ); ?>">
                <p><strong><?php esc_html_e( 'WordPlus plugins now keep staging copies apart from the live site', 'wordplus-sdk' ); ?></strong></p>
                <p><?php
                /* translators: %s: this site's address */
                echo esc_html( sprintf( __( 'This site was recorded as the live site at %s. If it is a staging copy, say so: then no payment, file or member of the live site is touched from here.', 'wordplus-sdk' ), $state['here'] ) );
                ?></p>
                <p class="wordplus-notice-actions">
                    <button type="button" class="button button-primary" data-answer="live"><?php esc_html_e( 'It is the live site', 'wordplus-sdk' ); ?></button>
                    <button type="button" class="button" data-answer="staging"><?php esc_html_e( 'This is a staging copy', 'wordplus-sdk' ); ?></button>
                </p>
            </div>
            <?php
            wp_register_script( $id, false, array(), null, true );
            wp_enqueue_script( $id );
            wp_add_inline_script( $id, self::NOTICE_SCRIPT . '( ' . wp_json_encode( array(
                'id'     => $id,
                'answer' => rest_url( 'wordplus/v1/site/answer' ),
                'prove'  => rest_url( 'wordplus/v1/site/prove' ),
                'nonce'  => wp_create_nonce( 'wp_rest' ),
                'failed' => __( 'That didn’t go through. Please try again in a minute.', 'wordplus-sdk' ),
            ) ) . ' );' );
        }

        private function licence_question()
        {
            foreach ( $this->sdk->products() as $product ) {
                $licence = $product->licence();

                if ( $licence->lead() === $product && $product->admin() && $product->admin()->can_change_license() ) {
                    $copy = $licence->copy_state();

                    if ( null !== $copy ) {
                        return $copy;
                    }
                }
            }

            return null;
        }

        const NOTICE_SCRIPT = '( function ( config ) {
            var box = document.getElementById( config.id );
            if ( ! box ) {
                return;
            }
            function send( url, body ) {
                box.querySelectorAll( "button" ).forEach( function ( each ) { each.disabled = true; } );
                window.fetch( url, {
                    method: "POST",
                    credentials: "same-origin",
                    headers: { "Content-Type": "application/json", "X-WP-Nonce": config.nonce },
                    body: JSON.stringify( body )
                } ).then( function ( response ) {
                    return response.json().then( function ( answer ) { return { ok: response.ok, body: answer }; } );
                } ).then( function ( result ) {
                    if ( result.ok ) {
                        window.location.reload();
                        return;
                    }
                    var note = box.querySelector( "[data-said]" ) || document.createElement( "p" );
                    note.setAttribute( "data-said", "" );
                    note.setAttribute( "role", "alert" );
                    note.textContent = result.body && result.body.message ? result.body.message : config.failed;
                    box.appendChild( note );
                    box.querySelectorAll( "button" ).forEach( function ( each ) { each.disabled = false; } );
                } );
            }
            box.querySelectorAll( "button[data-answer]" ).forEach( function ( button ) {
                button.addEventListener( "click", function () {
                    send( config.answer, { answer: button.getAttribute( "data-answer" ) } );
                } );
            } );
            var prove = box.querySelector( "button[data-prove]" );
            if ( prove ) {
                prove.addEventListener( "click", function () {
                    send( config.prove, { proof: box.querySelector( "[data-proof]" ).value, secret: box.querySelector( "[data-secret]" ).value } );
                } );
            }
            box.querySelectorAll( "button[data-prove-without]" ).forEach( function ( button ) {
                button.addEventListener( "click", function () {
                    send( config.prove, { proof: button.getAttribute( "data-prove-without" ), secret: "" } );
                } );
            } );
        } )';

        public function admin_bar( $bar )
        {
            $state = WordPlus_SDK::site_state();

            if ( 'copy' !== $state['state'] || 'staging' !== $state['answer'] || ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || ! current_user_can( 'manage_options' ) || ! $this->wordplus_screen() ) {
                return;
            }

            $bar->add_node( array(
                'id'    => 'wordplus-staging-copy',
                'title' => esc_html__( 'Staging copy', 'wordplus-sdk' ),
                'meta'  => array( 'title' => self::words( '' ) ),
            ) );

            $held    = $this->held();
            $instead = $this->instead();

            $bar->add_node( array(
                'id'     => 'wordplus-staging-held',
                'parent' => 'wordplus-staging-copy',
                /* translators: %d: how many messages */
                'title'  => esc_html( sprintf( _n( '%d message to a member held here', '%d messages to members held here', (int) $held['count'], 'wordplus-sdk' ), (int) $held['count'] ) ),
            ) );

            $bar->add_node( array(
                'id'     => 'wordplus-staging-instead',
                'parent' => 'wordplus-staging-copy',
                'title'  => get_current_user_id() === $instead ? esc_html__( 'Stop sending them to me', 'wordplus-sdk' ) : esc_html__( 'Send them to me instead', 'wordplus-sdk' ),
                'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=wordplus_site_instead' . ( get_current_user_id() === $instead ? '&stop=1' : '' ) ), 'wordplus_site_instead' ),
            ) );

            if ( $this->staged_here( $state ) ) {
                $bar->add_node( array(
                    'id'     => 'wordplus-staging-live',
                    'parent' => 'wordplus-staging-copy',
                    'title'  => esc_html__( 'It is the live site', 'wordplus-sdk' ),
                    'href'   => wp_nonce_url( admin_url( 'admin-post.php?action=wordplus_site_live' ), 'wordplus_site_live' ),
                    'meta'   => array( 'title' => __( 'This site was said to be a staging copy at its own address, so WordPlus Cloud, payments, files and messages to members are off here. Say it is the live site to turn them on again.', 'wordplus-sdk' ) ),
                ) );
            }
        }

        public function rest_live()
        {
            if ( ! current_user_can( 'manage_options' ) || ! $this->staged_here() ) {
                wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wordplus-sdk' ), '', array( 'response' => 403 ) );
            }

            check_admin_referer( 'wordplus_site_live' );

            $this->answer( 'live', get_current_user_id() );

            wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
            exit;
        }

        public function site_health_tests( $tests )
        {
            $tests = is_array( $tests ) ? $tests : array();

            $tests['direct']['wordplus_site'] = array(
                'label' => __( 'The live site or a staging copy', 'wordplus-sdk' ),
                'test'  => array( $this, 'site_health_result' ),
            );

            return $tests;
        }

        public function site_health_result()
        {
            $state = WordPlus_SDK::site_state( true );
            $copy  = 'copy' === $state['state'];

            if ( $this->unconfirmed() ) {
                return array(
                    /* translators: %s: this site's address */
                    'label'       => sprintf( __( 'Is %s the live site?', 'wordplus-sdk' ), $state['here'] ),
                    'status'      => 'recommended',
                    'badge'       => array( 'label' => __( 'Security', 'wordplus-sdk' ), 'color' => 'blue' ),
                    'description' => '<p>' . esc_html__( 'WordPlus plugins recorded this site as the live site. If it is a staging copy, say so on the Dashboard: then no payment, file or member of the live site is touched from here.', 'wordplus-sdk' ) . '</p>',
                    'test'        => 'wordplus_site',
                );
            }

            return array(
                'label'       => $copy
                    /* translators: %s: this site's address */
                    ? sprintf( __( '%s is a staging copy', 'wordplus-sdk' ), $state['here'] )
                    : __( 'WordPlus plugins know this is the live site', 'wordplus-sdk' ),
                'status'      => $copy ? 'recommended' : 'good',
                'badge'       => array( 'label' => __( 'Security', 'wordplus-sdk' ), 'color' => 'blue' ),
                'description' => '<p>' . esc_html( $copy
                    ? __( 'Its payments take test payments only, the live site’s files are read only, and no member of the live site is contacted from here.', 'wordplus-sdk' )
                    : __( 'Payments, storage and messages to members work as usual. A copy of this site made by a host works as a staging copy by itself.', 'wordplus-sdk' ) ) . '</p>',
                'test'        => 'wordplus_site',
            );
        }

        public function site_health_info( $info )
        {
            $state = WordPlus_SDK::site_state( true );
            $info  = is_array( $info ) ? $info : array();

            $info['wordplus-site'] = array(
                'label'  => __( 'WordPlus: the live site or a copy', 'wordplus-sdk' ),
                'fields' => array(
                    'state'  => array( 'label' => __( 'This site', 'wordplus-sdk' ), 'value' => $state['state'] . ( '' !== $state['why'] ? ' (' . $state['why'] . ')' : '' ) ),
                    'here'   => array( 'label' => __( 'Its address', 'wordplus-sdk' ), 'value' => $state['here'] ),
                    'of'     => array( 'label' => __( 'The live site', 'wordplus-sdk' ), 'value' => $state['of'] ),
                    'answer' => array( 'label' => __( 'The owner’s answer', 'wordplus-sdk' ), 'value' => $state['answer'] ),
                ),
            );

            return $info;
        }

        public function cli( array $args, array $assoc )
        {
            $command = isset( $args[0] ) ? (string) $args[0] : 'status';

            if ( 'declare' === $command ) {
                $answer = isset( $args[1] ) ? (string) $args[1] : '';
                $result = $this->answer( $answer );

                if ( ! is_wp_error( $result ) && ! in_array( $answer, array( 'staging', 'live' ), true ) ) {
                    $result = $this->moved( 'cli' );
                }

                if ( is_wp_error( $result ) ) {
                    WP_CLI::error( $result->get_error_message() );
                }
            }

            $state = WordPlus_SDK::site_state( true );

            WP_CLI::line( 'state: ' . $state['state'] . ( '' !== $state['why'] ? ' (' . $state['why'] . ')' : '' ) );
            WP_CLI::line( 'here: ' . $state['here'] );
            WP_CLI::line( 'live site: ' . $state['of'] );
            WP_CLI::line( 'answer: ' . $state['answer'] );
        }
    }
}
