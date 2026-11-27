<?php
defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'WordPlus_SDK_Spam_Counters' ) ) {
    interface WordPlus_SDK_Spam_Counters
    {
        public function install();

        public function uninstall();

        public function hit( $plugin, $name, $window, $now );

        public function hits( $plugin, $name, $now );

        public function ends( $plugin, $name );

        public function import( $plugin, array $rows );

        public function clear( $plugin );

        public function prune( $now );
    }
}

if ( ! class_exists( 'WordPlus_SDK_Spam_Limits' ) ) {
    final class WordPlus_SDK_Spam_Limits
    {
        const SDK = 'wordplus';

        const SIGNAL = 'limit';

        private $spam;

        private $store = null;

        public function __construct( $spam = null )
        {
            $this->spam = is_object( $spam ) && method_exists( $spam, 'check' ) ? $spam : null;
        }

        public function use_store( WordPlus_SDK_Spam_Counters $store )
        {
            $this->store = $store;
        }

        public function store()
        {
            if ( null === $this->store ) {
                require_once __DIR__ . '/class-spam-counters.php';
                $this->store = new WordPlus_SDK_Spam_Counters_Table();
            }

            return $this->store;
        }

        public function key( $what, $subject )
        {
            return hash_hmac( 'md5', (string) $what . '|' . (string) $subject, wp_salt( 'nonce' ) );
        }

        public function ip()
        {
            if ( ! class_exists( 'WordPlus_SDK_Client' ) && class_exists( 'WordPlus_SDK' ) && is_readable( WordPlus_SDK::instance()->path( 'src/class-client.php' ) ) ) {
                require_once WordPlus_SDK::instance()->path( 'src/class-client.php' );
            }

            return class_exists( 'WordPlus_SDK_Client' ) ? (string) WordPlus_SDK_Client::ip() : '';
        }

        public function hit( $plugin, $what, $subject, $limit, $window, $now = null )
        {
            $now    = null === $now ? time() : (int) $now;
            $limit  = (int) $limit;
            $window = max( 1, (int) $window );

            if ( $limit <= 0 ) {
                return array( 'over' => false, 'hits' => 0, 'retry' => 0 );
            }

            $name = $this->key( $what, $subject );
            $hits = (int) $this->store()->hit( (string) $plugin, $name, $window, $now );

            if ( $hits <= $limit ) {
                return array( 'over' => false, 'hits' => $hits, 'retry' => 0 );
            }

            $ends = (int) $this->store()->ends( (string) $plugin, $name );

            return array( 'over' => true, 'hits' => $hits, 'retry' => max( 1, ( $ends > 0 ? $ends : $now + $window ) - $now ) );
        }

        public function throttle( array $args )
        {
            $plugin = (string) ( $args['plugin'] ?? '' );
            $action = (string) ( $args['action'] ?? '' );
            $actor  = (int) ( $args['actor'] ?? 0 );
            $now    = isset( $args['now'] ) ? (int) $args['now'] : time();
            $answer = array( 'allowed' => true, 'retry' => 0, 'over' => array(), 'hits' => array() );
            $first  = array();

            if ( '' === $plugin || '' === $action ) {
                return $answer;
            }

            foreach ( (array) ( $args['limits'] ?? array() ) as $scope => $limit ) {
                $limit   = (array) $limit;
                $subject = array_key_exists( 'subject', $limit ) ? $limit['subject'] : '';
                $subject = null === $subject ? $this->ip() : (string) $subject;

                if ( '' === $subject ) {
                    continue;
                }

                $most = (int) ( $limit['limit'] ?? 0 );
                $hit  = $this->hit( $plugin, $action . '|' . $scope, $subject, $most, (int) ( $limit['window'] ?? HOUR_IN_SECONDS ), $now );

                $answer['hits'][ (string) $scope ] = $hit['hits'];

                if ( $hit['over'] ) {
                    $answer['allowed'] = false;
                    $answer['over'][]  = (string) $scope;
                    $answer['retry']   = max( $answer['retry'], $hit['retry'] );

                    if ( $hit['hits'] === $most + 1 ) {
                        $first[] = (string) $scope;
                    }
                }
            }

            if ( $first && 0 !== $actor && $this->spam && ( ! array_key_exists( 'strike', $args ) || $args['strike'] ) ) {
                $signals = array();

                foreach ( $first as $scope ) {
                    $signals[ self::SIGNAL . '_' . $scope ] = 'refuse';
                }

                $this->spam->check( array(
                    'plugin'  => $plugin,
                    'actor'   => $actor,
                    'action'  => $action,
                    'trust'   => 'new',
                    'signals' => $signals,
                    'now'     => $now,
                ), array() );
            }

            return apply_filters( 'wordplus_spam_throttle', $answer, $args );
        }

        public function limit( $what, $max, $seconds, $count = true, $subject = null, $plugin = self::SDK )
        {
            $subject = null === $subject ? $this->ip() : (string) $subject;
            $now     = time();
            $name    = $this->key( $what, $subject );

            if ( (int) $this->store()->hits( (string) $plugin, $name, $now ) >= (int) $max ) {
                return false;
            }

            if ( $count ) {
                $this->store()->hit( (string) $plugin, $name, max( 1, (int) $seconds ), $now );
            }

            return true;
        }

        public function import( $plugin, array $rows )
        {
            return (int) $this->store()->import( (string) $plugin, $rows );
        }

        public function clear( $plugin )
        {
            return (int) $this->store()->clear( (string) $plugin );
        }

        public function prune( $now = null )
        {
            return (int) $this->store()->prune( null === $now ? time() : (int) $now );
        }
    }
}
