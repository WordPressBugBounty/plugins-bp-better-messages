<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Service_Alerts' ) ) {
    final class WordPlus_SDK_Service_Alerts
    {
        const STATE = 'wordplus_service_alerting';

        const SETTINGS = 'wordplus_service_alerts';

        const HIDDEN = 'wordplus_service_alerts_hidden';

        const ALERT_AFTER = 15 * MINUTE_IN_SECONDS;

        const ALERT_FAILURES = 10;

        const ALERT_SOONEST = 2 * MINUTE_IN_SECONDS;

        const REMIND_AFTER = DAY_IN_SECONDS;

        const STALE = 3 * DAY_IN_SECONDS;

        const MOST_ADDRESSES = 20;

        const ADMIN = 'wordplus-service-alerts-admin';

        const HIDE_ACTION = 'wordplus_service_alert_hide';

        private $sending = false;

        public static function services()
        {
            $services = array(
                'sms'          => array( 'log' => 'wordplus_sms_log', 'name' => __( 'Text messages', 'wordplus-sdk' ) ),
                'mailer'       => array( 'log' => 'wordplus_mailer_log', 'name' => __( 'Email delivery', 'wordplus-sdk' ), 'mail' => true ),
                'mail'         => array( 'log' => 'wordplus_mail_log', 'name' => __( 'Email services', 'wordplus-sdk' ), 'mail' => true ),
                'payments'     => array( 'log' => 'wordplus_payments_log', 'name' => __( 'Payments', 'wordplus-sdk' ) ),
                'push'         => array( 'log' => 'wordplus_push_log', 'name' => __( 'Push notifications', 'wordplus-sdk' ) ),
                'storage'      => array( 'log' => 'wordplus_storage_log', 'name' => __( 'Storage', 'wordplus-sdk' ) ),
                'verification' => array( 'log' => 'wordplus_verification_log', 'name' => __( 'Identity and age checks', 'wordplus-sdk' ) ),
                'places'       => array( 'log' => 'wordplus_places_log', 'name' => __( 'Maps and places', 'wordplus-sdk' ) ),
                'pickers'      => array( 'log' => 'wordplus_pickers_log', 'name' => __( 'GIFs and stickers', 'wordplus-sdk' ) ),
                'antispam'     => array( 'log' => 'wordplus_antispam_log', 'name' => __( 'Spam protection', 'wordplus-sdk' ) ),
                'sso'          => array( 'log' => 'wordplus_sso_log', 'name' => __( 'Single sign-on', 'wordplus-sdk' ) ),
                'ai'           => array( 'log' => 'wordplus_ai_log', 'name' => __( 'AI', 'wordplus-sdk' ) ),
                'web-search'   => array( 'log' => 'wordplus_web_search_log', 'name' => __( 'Web search', 'wordplus-sdk' ) ),
                'recording'    => array( 'log' => 'wordplus_recording_log', 'name' => __( 'Recordings', 'wordplus-sdk' ) ),
                'media'        => array( 'log' => 'wordplus_media_log', 'name' => __( 'Video processing', 'wordplus-sdk' ) ),
                'app-stores'   => array( 'log' => 'wordplus_app_stores_log', 'name' => __( 'Sales in the mobile apps', 'wordplus-sdk' ) ),
            );

            $services = apply_filters( 'wordplus_services', $services );

            return is_array( $services ) ? array_filter( $services, function ( $service ) {
                return is_array( $service ) && '' !== (string) ( $service['log'] ?? '' );
            } ) : array();
        }

        public static function service_of( $option )
        {
            foreach ( self::services() as $id => $service ) {
                if ( (string) $service['log'] === (string) $option ) {
                    return (string) $id;
                }
            }

            return '';
        }

        public static function id( $service, $which )
        {
            return '' === (string) $which ? (string) $service : $service . '/' . $which;
        }

        public function due( $service, array $spell )
        {
            $count = (int) ( $spell['count'] ?? 0 );
            $age   = time() - (int) ( $spell['since'] ?? time() );

            if ( $count < 2 ) {
                return false;
            }

            $after   = (int) apply_filters( 'wordplus_service_alert_after', self::ALERT_AFTER, $service );
            $many    = (int) apply_filters( 'wordplus_service_alert_failures', self::ALERT_FAILURES, $service );
            $soonest = (int) apply_filters( 'wordplus_service_alert_soonest', self::ALERT_SOONEST, $service );

            return $age >= $after || ( $count >= max( 2, $many ) && $age >= $soonest );
        }

        public function failing( $option, $which, array $spell, array $failure )
        {
            $service = self::service_of( $option );

            if ( '' === $service || ! $this->due( $service, $spell ) ) {
                return;
            }

            $id     = self::id( $service, $which );
            $now    = time();
            $remind = (int) apply_filters( 'wordplus_service_alert_remind', self::REMIND_AFTER, $service );
            $known  = $this->alerting();

            if ( isset( $known[ $id ] ) && $now - (int) $known[ $id ]['sent'] < $remind ) {
                return;
            }

            $what    = '';
            $entry   = array();
            $changed = $this->change( function ( array $alerts ) use ( $id, $service, $which, $option, $spell, $now, $remind, &$what, &$entry ) {
                $over = (int) ( $alerts[ $id ]['over'] ?? 0 );

                if ( $over > 0 && (int) $spell['since'] < $over ) {
                    return null;
                }

                if ( ! isset( $alerts[ $id ] ) || $over > 0 ) {
                    $what           = 'failing';
                    $entry          = array( 'service' => $service, 'which' => (string) $which, 'log' => (string) $option, 'since' => (int) $spell['since'], 'at' => $now, 'sent' => $now );
                    $alerts[ $id ] = $entry;

                    return $alerts;
                }

                if ( $now - (int) $alerts[ $id ]['sent'] < $remind ) {
                    return null;
                }

                $what                    = 'reminder';
                $alerts[ $id ]['sent'] = $now;
                $entry                   = $alerts[ $id ];

                return $alerts;
            } );

            if ( true === $changed ) {
                $this->tell( $what, $id, $entry, $failure, (int) ( $spell['count'] ?? 0 ) );
            }
        }

        public function working( $option, $which, array $log, $tell = true )
        {
            $service = self::service_of( $option );

            if ( '' === $service ) {
                return;
            }

            $spells = (array) ( $log['spells'] ?? array() );

            foreach ( $this->alerting() as $id => $alert ) {
                if ( (string) $alert['log'] !== (string) $option || isset( $spells[ (string) $alert['which'] ] ) ) {
                    continue;
                }

                $entry   = array();
                $changed = $this->change( function ( array $alerts ) use ( $id, &$entry ) {
                    if ( ! isset( $alerts[ $id ] ) || ! empty( $alerts[ $id ]['over'] ) ) {
                        return null;
                    }

                    $entry                   = $alerts[ $id ];
                    $alerts[ $id ]['over'] = time();

                    return array_filter( $alerts, function ( $alert ) {
                        return empty( $alert['over'] ) || (int) $alert['over'] > time() - DAY_IN_SECONDS;
                    } );
                } );

                if ( true === $changed && $tell ) {
                    $this->tell( 'recovered', (string) $id, $entry, self::last_failure( $log, (string) $entry['which'] ), 0 );
                }
            }
        }

        private static function last_failure( array $log, $which )
        {
            foreach ( (array) ( $log['failures'] ?? array() ) as $failure ) {
                if ( is_array( $failure ) && (string) ( $failure['provider'] ?? $failure['part'] ?? '' ) === (string) $which ) {
                    return $failure;
                }
            }

            return array();
        }

        public function alerting()
        {
            return array_filter( self::entries( get_option( self::STATE, array() ) ), function ( $alert ) {
                return 0 === $alert['over'];
            } );
        }

        private static function entries( $state )
        {
            $out = array();

            foreach ( is_array( $state ) ? (array) ( $state['alerts'] ?? array() ) : array() as $id => $alert ) {
                if ( is_array( $alert ) && '' !== (string) ( $alert['log'] ?? '' ) ) {
                    $out[ (string) $id ] = array(
                        'service' => (string) ( $alert['service'] ?? '' ),
                        'which'   => (string) ( $alert['which'] ?? '' ),
                        'log'     => (string) $alert['log'],
                        'since'   => (int) ( $alert['since'] ?? 0 ),
                        'at'      => (int) ( $alert['at'] ?? 0 ),
                        'sent'    => (int) ( $alert['sent'] ?? 0 ),
                        'over'    => (int) ( $alert['over'] ?? 0 ),
                    );
                }
            }

            return $out;
        }

        public function change( callable $change )
        {
            global $wpdb;

            for ( $try = 0; $try < 8; $try++ ) {
                $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT option_name AS name, option_value AS value FROM %i WHERE option_name IN ('siteurl', %s)", $wpdb->options, self::STATE ) ) );

                if ( is_wp_error( $rows ) ) {
                    return $rows;
                }

                $raw  = null;
                $site = false;

                foreach ( $rows as $row ) {
                    if ( self::STATE === (string) $row->name ) {
                        $raw = (string) $row->value;
                    } elseif ( 'siteurl' === (string) $row->name ) {
                        $site = true;
                    }
                }

                if ( ! $site ) {
                    return new WP_Error( 'wordplus_read_failed', 'The options were read without the site’s own.' );
                }

                $state = null === $raw ? array() : maybe_unserialize( $raw );
                $state = is_array( $state ) ? $state : array();
                $next  = call_user_func( $change, self::entries( $state ) );

                if ( null === $next ) {
                    return false;
                }

                $value = array( 'rev' => (int) ( $state['rev'] ?? 0 ) + 1, 'alerts' => $next );

                if ( null === $raw ) {
                    $added = WordPlus_SDK::add_option_once( self::STATE, $value );

                    if ( is_wp_error( $added ) || true === $added ) {
                        return $added;
                    }

                    continue;
                }

                $done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s", $wpdb->options, maybe_serialize( $value ), self::STATE, $raw ) );

                if ( false === $done ) {
                    return new WP_Error( 'wordplus_write_failed', '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : 'The database did not answer.' );
                }

                if ( (int) $done > 0 ) {
                    wp_cache_delete( self::STATE, 'options' );

                    return true;
                }
            }

            return false;
        }

        const PROVIDERS = array(
            'stripe' => 'Stripe', 'paypal' => 'PayPal', 'mollie' => 'Mollie', 'ccbill' => 'CCBill', 'btcpay' => 'BTCPay Server', 'ecb' => 'ECB', 'frankfurter' => 'Frankfurter', 'vies' => 'VIES',
            'tron' => 'Tron', 'base' => 'Base', 'polygon' => 'Polygon', 'ethereum' => 'Ethereum',
            'postmark' => 'Postmark', 'sendgrid' => 'SendGrid', 'mailgun' => 'Mailgun', 'ses' => 'Amazon SES', 'smtp' => 'SMTP',
            'giphy' => 'GIPHY', 'klipy' => 'KLIPY', 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'reCAPTCHA',
            'friendly' => 'Friendly Captcha', 'didit' => 'Didit',
            'google' => 'Google', 'microsoft' => 'Microsoft', 'apple' => 'Apple', 'facebook' => 'Facebook', 'github' => 'GitHub',
        );

        private static function about( $service, $which )
        {
            $services = self::services();
            $name     = isset( $services[ $service ] ) ? (string) $services[ $service ]['name'] : (string) $service;

            if ( '' !== (string) $which ) {
                $parts = array( 'search' => __( 'place search', 'wordplus-sdk' ), 'tiles' => __( 'map tiles', 'wordplus-sdk' ), 'stickers' => __( 'stickers', 'wordplus-sdk' ) );
                $known = self::PROVIDERS + $parts;

                if ( 0 === strpos( (string) $which, 'payouts:' ) ) {
                    $product         = class_exists( 'WordPlus_SDK' ) ? WordPlus_SDK::instance()->product( substr( (string) $which, 8 ) ) : null;
                    /* translators: %s: a plugin's name */
                    $known[ $which ] = sprintf( __( 'payouts, as %s cannot say whether they may be made', 'wordplus-sdk' ), $product ? (string) $product->get( 'name' ) : substr( (string) $which, 8 ) );
                }

                $said  = $known[ $which ] ?? $known[ explode( ':', (string) $which )[0] ] ?? self::ai_name( (string) $which );
                $of    = (string) apply_filters( 'wordplus_service_provider_name', '' !== $said ? $said : (string) $which, (string) $service, (string) $which );
                /* translators: 1: a service's name, 2: its provider's name */
                $name = sprintf( __( '%1$s (%2$s)', 'wordplus-sdk' ), $name, $of );
            }

            return array(
                'name'   => $name,
                'mail'   => ! empty( $services[ $service ]['mail'] ),
                'screen' => (string) apply_filters( 'wordplus_service_screen', '', (string) $service, (string) $which ),
            );
        }

        private static function ai_name( $id )
        {
            $sdk = WordPlus_SDK::instance();

            if ( ! $sdk->has_part( 'ai' ) ) {
                return '';
            }

            require_once $sdk->path( 'src/class-ai.php' );

            if ( method_exists( 'WordPlus_SDK_AI_Loader', 'name' ) ) {
                return WordPlus_SDK_AI_Loader::name( $id );
            }

            $provider = $sdk->ai() ? $sdk->ai()->provider( $id ) : null;

            return $provider ? (string) $provider->name() : '';
        }

        private static function error_of( array $failure )
        {
            return array_intersect_key( $failure, array_flip( array( 'at', 'code', 'text', 'own', 'kind', 'status', 'provider', 'part' ) ) );
        }

        private function tell( $what, $id, array $entry, array $failure, $count )
        {
            if ( ! $this->settings()['on'] ) {
                return;
            }

            $about   = self::about( $entry['service'], $entry['which'] );
            $error   = self::error_of( $failure );
            $details = array(
                'name'     => $about['name'],
                'screen'   => $about['screen'],
                'provider' => $entry['which'],
                'reminder' => 'reminder' === $what,
                'until'    => 'recovered' === $what ? time() : 0,
                'count'    => (int) $count,
            );

            if ( 'recovered' === $what ) {
                do_action( 'wordplus_service_recovered', $id, (int) $entry['since'], $error, $details );
            } else {
                do_action( 'wordplus_service_failing', $id, (int) $entry['since'], $error, $details );
            }

            if ( $about['mail'] && 'recovered' !== $what ) {
                return;
            }

            $this->email( $what, $entry, $about, $error, (int) $count );
        }

        private static function when( $time )
        {
            $format = trim( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ) );

            return function_exists( 'wp_date' ) ? (string) wp_date( '' !== $format ? $format : 'Y-m-d H:i', (int) $time ) : gmdate( 'Y-m-d H:i', (int) $time );
        }

        public static function words( array $error )
        {
            $kinds = array(
                'unreachable' => __( 'The service didn’t answer.', 'wordplus-sdk' ),
                'down'        => __( 'The service answered with an error of its own.', 'wordplus-sdk' ),
                'keys'        => __( 'The service refused the site’s keys.', 'wordplus-sdk' ),
                'account'     => __( 'The service refused for the account’s balance or plan.', 'wordplus-sdk' ),
                'limit'       => __( 'The service refused for too many requests.', 'wordplus-sdk' ),
                'setup'       => __( 'The service refused the site’s settings with it.', 'wordplus-sdk' ),
            );
            $kind  = (string) ( $error['kind'] ?? '' );
            $text  = trim( (string) ( $error['text'] ?? '' ) );
            $text  = preg_match( '/^HTTP \d+$/', $text ) && isset( $kinds[ $kind ] ) ? '' : $text;
            $said  = '' !== $text
                /* translators: %s: what a service answered, in its own words */
                ? sprintf( __( 'It said: “%s”', 'wordplus-sdk' ), $text )
                : '';
            $said  = empty( $error['own'] ) ? $said : $text;

            return trim( ( $kinds[ $kind ] ?? '' ) . ' ' . $said );
        }

        private function email( $what, array $entry, array $about, array $error, $count )
        {
            if ( $this->sending ) {
                return;
            }

            $site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
            $name  = $about['name'];
            $since = self::when( $entry['since'] );
            $lines = array();

            if ( 'recovered' === $what ) {
                /* translators: 1: the site's name, 2: a service's name */
                $subject = sprintf( __( '[%1$s] Working again: %2$s', 'wordplus-sdk' ), $site, $name );
                /* translators: 1: a service's name, 2: the site's name, 3: when it began failing, 4: when it worked again */
                $lines[] = sprintf( __( '%1$s works again on %2$s. It failed from %3$s until %4$s.', 'wordplus-sdk' ), $name, $site, $since, self::when( time() ) );
            } else {
                $subject = 'reminder' === $what
                    /* translators: 1: the site's name, 2: a service's name */
                    ? sprintf( __( '[%1$s] Still failing: %2$s', 'wordplus-sdk' ), $site, $name )
                    /* translators: 1: the site's name, 2: a service's name */
                    : sprintf( __( '[%1$s] A service is failing: %2$s', 'wordplus-sdk' ), $site, $name );
                /* translators: 1: the site's name, 2: a service's name, 3: when it began failing */
                $lines[] = sprintf( __( 'A service %1$s relies on is failing: %2$s, since %3$s.', 'wordplus-sdk' ), $site, $name, $since );

                if ( $count > 1 ) {
                    /* translators: %d: how many times a service failed */
                    $lines[] = sprintf( _n( 'It failed %d time with no success between.', 'It failed %d times with no success between.', $count, 'wordplus-sdk' ), $count );
                }

                $words = self::words( $error );

                if ( '' !== $words ) {
                    /* translators: 1: when, 2: the failure in words */
                    $lines[] = sprintf( __( 'The last failure, at %1$s: %2$s', 'wordplus-sdk' ), self::when( (int) ( $error['at'] ?? time() ) ), $words );
                }

                if ( 'reminder' === $what ) {
                    $lines[] = __( 'You get one reminder a day while it fails, and an email once it works again.', 'wordplus-sdk' );
                }
            }

            if ( '' !== $about['screen'] ) {
                /* translators: %s: an address in wp-admin */
                $lines[] = sprintf( __( 'Open its settings: %s', 'wordplus-sdk' ), $about['screen'] );
            }

            $settings = (string) apply_filters( 'wordplus_service_alerts_settings_url', '' );
            $lines[]  = '' !== $settings
                /* translators: %s: an address in wp-admin */
                ? sprintf( __( 'Choose who gets these emails, or turn them off: %s', 'wordplus-sdk' ), $settings )
                : __( 'Who gets these emails is chosen with the alerts of services, in the site’s settings.', 'wordplus-sdk' );

            $body          = implode( "\n\n", $lines );
            $this->sending = true;

            try {
                foreach ( $this->recipients() as $recipient ) {
                    if ( method_exists( 'WordPlus_SDK', 'may_contact' ) && is_wp_error( WordPlus_SDK::may_contact( $recipient['user'], 'service_alert' ) ) ) {
                        continue;
                    }

                    wp_mail( $recipient['email'], $subject, $body );
                }
            } finally {
                $this->sending = false;
            }
        }

        public function recipients()
        {
            $settings = $this->settings();
            $emails   = array();

            if ( 'administrators' === $settings['to'] ) {
                foreach ( (array) get_users( array( 'role__in' => array( 'administrator' ), 'fields' => array( 'ID', 'user_email' ), 'number' => self::MOST_ADDRESSES ) ) as $user ) {
                    $emails[] = (string) ( is_object( $user ) ? $user->user_email : '' );
                }
            } elseif ( 'addresses' === $settings['to'] ) {
                $emails = $settings['addresses'];
            }

            if ( ! $emails ) {
                $emails = array( (string) get_option( 'admin_email' ) );
            }

            $out = array();

            foreach ( array_unique( array_filter( array_map( 'sanitize_email', $emails ), 'is_email' ) ) as $email ) {
                $user  = get_user_by( 'email', $email );
                $out[] = array( 'email' => $email, 'user' => $user ? (int) $user->ID : 0 );
            }

            return $out;
        }

        private static function shape( $saved )
        {
            $saved     = is_array( $saved ) ? $saved : array();
            $addresses = array();

            foreach ( (array) ( $saved['addresses'] ?? array() ) as $address ) {
                $address = sanitize_email( (string) $address );

                if ( is_email( $address ) ) {
                    $addresses[] = $address;
                }
            }

            return array(
                'on'        => ! array_key_exists( 'on', $saved ) || (bool) $saved['on'],
                'to'        => in_array( $saved['to'] ?? '', array( 'admin', 'administrators', 'addresses' ), true ) ? (string) $saved['to'] : 'admin',
                'addresses' => array_slice( array_values( array_unique( $addresses ) ), 0, self::MOST_ADDRESSES ),
                'revision'  => (int) ( $saved['revision'] ?? 0 ),
            );
        }

        public function settings()
        {
            return self::shape( get_option( self::SETTINGS, array() ) );
        }

        public function panel_state( $sure = false )
        {
            if ( $sure ) {
                $saved = WordPlus_SDK::stored_option( self::SETTINGS, array() );

                if ( is_wp_error( $saved ) ) {
                    return $saved;
                }

                $settings = self::shape( $saved );
            } else {
                $settings = $this->settings();
            }

            $alerting = array();

            foreach ( $this->shown() as $id => $alert ) {
                $alerting[] = array( 'id' => $id, 'name' => $alert['name'], 'since' => $alert['since'], 'screen' => $alert['screen'] );
            }

            $administrators = get_users( array( 'role__in' => array( 'administrator' ), 'fields' => 'ID', 'number' => self::MOST_ADDRESSES ) );

            return array_merge( $settings, array(
                'adminEmail'     => (string) get_option( 'admin_email' ),
                'administrators' => is_array( $administrators ) ? count( $administrators ) : 0,
                'alerting'       => $alerting,
            ) );
        }

        public function save( array $changes )
        {
            $saved = WordPlus_SDK::stored_option( self::SETTINGS, array() );

            if ( is_wp_error( $saved ) ) {
                return WordPlus_SDK::unread_error();
            }

            $saved = self::shape( $saved );

            if ( isset( $changes['revision'] ) && (int) $changes['revision'] !== $saved['revision'] ) {
                return new WP_Error( 'service_alerts_changed', __( 'Someone else changed these settings since you opened them. Load the page again to see their changes, then make yours.', 'wordplus-sdk' ), array( 'status' => 409 ) );
            }

            $next = $saved;

            if ( array_key_exists( 'on', $changes ) ) {
                $next['on'] = (bool) $changes['on'] && 'false' !== $changes['on'];
            }

            if ( isset( $changes['to'] ) ) {
                if ( ! in_array( $changes['to'], array( 'admin', 'administrators', 'addresses' ), true ) ) {
                    return new WP_Error( 'service_alerts_to', __( 'Choose who gets the emails.', 'wordplus-sdk' ), array( 'status' => 400 ) );
                }

                $next['to'] = (string) $changes['to'];
            }

            if ( array_key_exists( 'addresses', $changes ) ) {
                $given = is_array( $changes['addresses'] ) ? $changes['addresses'] : preg_split( '/[\s,;]+/', (string) $changes['addresses'] );
                $list  = array();

                foreach ( array_filter( array_map( 'trim', (array) $given ), 'strlen' ) as $address ) {
                    if ( ! is_email( sanitize_email( $address ) ) ) {
                        /* translators: %s: what was typed as an email address */
                        return new WP_Error( 'service_alerts_address', sprintf( __( '%s isn’t an email address.', 'wordplus-sdk' ), sanitize_text_field( $address ) ), array( 'status' => 400 ) );
                    }

                    $list[] = sanitize_email( $address );
                }

                $next['addresses'] = array_slice( array_values( array_unique( $list ) ), 0, self::MOST_ADDRESSES );
            }

            if ( 'addresses' === $next['to'] && ! $next['addresses'] ) {
                return new WP_Error( 'service_alerts_none', __( 'Add an address to send the emails to.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $next['revision'] = $saved['revision'] + 1;
            update_option( self::SETTINGS, $next, false );

            return $this->panel_state();
        }

        public function routes()
        {
            register_rest_route( 'wordplus/v1', '/service-alerts', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_state' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( 'wordplus/v1', '/service-alerts', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_save' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );
        }

        public function can_manage()
        {
            return current_user_can( 'manage_options' );
        }

        public function rest_state()
        {
            $state = $this->panel_state( true );

            return is_wp_error( $state ) ? WordPlus_SDK::unread_error( true ) : rest_ensure_response( $state );
        }

        public function rest_save( $request )
        {
            $changes = $request->get_json_params();
            $saved   = $this->save( is_array( $changes ) ? $changes : array() );

            return is_wp_error( $saved ) ? $saved : rest_ensure_response( $saved );
        }

        public function enqueue_admin()
        {
            $sdk    = WordPlus_SDK::instance();
            $ui     = function_exists( 'wordplus_sdk_ui_enqueue' ) ? wordplus_sdk_ui_enqueue() : '';
            $deps   = array_values( array_filter( array( 'wp-element', 'wp-i18n', is_string( $ui ) ? $ui : '' ) ) );
            $script = 'service-alerts/service-alerts-admin.min.js';

            wp_enqueue_script( self::ADMIN, $sdk->url( $script ), $sdk->i18n()->deps( self::ADMIN, $deps ), $sdk->asset_version( $script ), true );
            wp_enqueue_style( self::ADMIN, $sdk->url( 'service-alerts/service-alerts-admin.min.css' ), array(), $sdk->asset_version( 'service-alerts/service-alerts-admin.min.css' ) );
            $state = $this->panel_state( true );

            wp_add_inline_script( self::ADMIN, 'window.wordplusServiceAlertsData = ' . wp_json_encode( array(
                'rest'  => esc_url_raw( rest_url( 'wordplus/v1/service-alerts' ) ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'state' => is_wp_error( $state ) ? null : $state,
                'error' => is_wp_error( $state ) ? WordPlus_SDK::unread_error( true )->get_error_message() : '',
            ) ) . ';', 'before' );
        }

        public function shown()
        {
            $stale = (int) apply_filters( 'wordplus_service_alert_stale', self::STALE );
            $out   = array();
            $logs  = array();

            foreach ( $this->alerting() as $id => $alert ) {
                if ( 'ai' === $alert['service'] && ! WordPlus_SDK::instance()->has_part( 'ai' ) ) {
                    continue;
                }

                if ( ! isset( $logs[ $alert['log'] ] ) ) {
                    $logs[ $alert['log'] ] = WordPlus_SDK::service_log( $alert['log'] );
                }

                $log    = $logs[ $alert['log'] ];
                $spells = $log->spells();
                $spell  = $spells[ $alert['which'] ] ?? null;

                if ( ! $spell || $spell['last'] < time() - $stale ) {
                    continue;
                }

                $about      = self::about( $alert['service'], $alert['which'] );
                $out[ $id ] = array(
                    'name'   => $about['name'],
                    'screen' => $about['screen'],
                    'since'  => $alert['since'],
                    'last'   => $spell['last'],
                    'error'  => self::error_of( self::last_failure( $log->get(), $alert['which'] ) ),
                );
            }

            return $out;
        }

        public function notice()
        {
            if ( ! current_user_can( 'manage_options' ) ) {
                return;
            }

            $shown = $this->shown();

            if ( ! $shown || ! $this->settings()['on'] ) {
                return;
            }

            $hidden = get_user_meta( get_current_user_id(), self::HIDDEN, true );
            $hidden = is_array( $hidden ) ? $hidden : array();

            foreach ( $shown as $id => $alert ) {
                $hid = $hidden[ $id ] ?? null;

                if ( is_array( $hid ) && (int) ( $hid['since'] ?? 0 ) === (int) $alert['since'] && (int) ( $hid['until'] ?? 0 ) > time() ) {
                    continue;
                }

                $hide = wp_nonce_url( add_query_arg( array( 'action' => self::HIDE_ACTION, 'service' => rawurlencode( $id ), 'since' => (int) $alert['since'] ), admin_url( 'admin-post.php' ) ), self::HIDE_ACTION );
                $said = self::words( $alert['error'] );

                echo '<div class="notice notice-error wplus-service-alert" data-service="' . esc_attr( $id ) . '"><p><strong>';
                /* translators: 1: a service's name, 2: when it began failing */
                echo esc_html( sprintf( __( 'A service is failing: %1$s, since %2$s.', 'wordplus-sdk' ), $alert['name'], self::when( $alert['since'] ) ) );
                echo '</strong>';

                if ( '' !== $said ) {
                    echo ' ' . esc_html( $said );
                }

                echo '</p><p class="wordplus-notice-actions">';

                if ( '' !== $alert['screen'] ) {
                    /* translators: %s: a service's name */
                    echo '<a class="button button-primary" href="' . esc_url( $alert['screen'] ) . '">' . esc_html( sprintf( __( 'Open %s', 'wordplus-sdk' ), $alert['name'] ) ) . '</a> ';
                }

                echo '<a class="button" href="' . esc_url( $hide ) . '">' . esc_html__( 'Hide for a day', 'wordplus-sdk' ) . '</a></p></div>';
            }
        }

        public function hide( $id, $since )
        {
            $user   = get_current_user_id();
            $hidden = get_user_meta( $user, self::HIDDEN, true );
            $hidden = is_array( $hidden ) ? $hidden : array();

            foreach ( $hidden as $key => $hid ) {
                if ( ! is_array( $hid ) || (int) ( $hid['until'] ?? 0 ) <= time() ) {
                    unset( $hidden[ $key ] );
                }
            }

            $hidden[ substr( sanitize_text_field( (string) $id ), 0, 120 ) ] = array( 'since' => (int) $since, 'until' => time() + DAY_IN_SECONDS );
            update_user_meta( $user, self::HIDDEN, $hidden );
        }

        public function hide_request()
        {
            $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

            if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::HIDE_ACTION ) ) {
                wp_die( esc_html__( 'That link has expired. Go back and try again.', 'wordplus-sdk' ), '', array( 'response' => 403 ) );
            }

            $id    = isset( $_GET['service'] ) ? sanitize_text_field( wp_unslash( $_GET['service'] ) ) : '';
            $since = isset( $_GET['since'] ) ? absint( wp_unslash( $_GET['since'] ) ) : 0;

            if ( '' !== $id ) {
                $this->hide( $id, $since );
            }

            $back = wp_get_referer();
            wp_safe_redirect( $back ? $back : admin_url() );
            exit;
        }
    }
}
