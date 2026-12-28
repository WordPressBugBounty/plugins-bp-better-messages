<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Held_Connection' ) ) {
    final class WordPlus_SDK_Held_Connection
    {
        const WORDS = 'The connection to the database was lost.';

        const GONE = array( 2006, 2013 );

        const REFUSED = array(
            1213 => 'Deadlock found when trying to get lock; try restarting transaction',
            1205 => 'Lock wait timeout exceeded; try restarting transaction',
            1020 => 'Record has changed since last read',
        );

        const HANDLERS = array( 'wp_die_handler', 'wp_die_ajax_handler', 'wp_die_json_handler', 'wp_die_jsonp_handler', 'wp_die_xmlrpc_handler', 'wp_die_xml_handler' );

        private $dbh = null;

        private $name = null;

        private $retries = null;

        private $reporting = null;

        private $lost = false;

        private $unsure = false;

        private $thrown = null;

        public function hold()
        {
            global $wpdb;

            if ( null !== $this->name ) {
                unset( $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] );
            }

            if ( null !== $this->dbh || ! isset( $wpdb->dbh ) || ! $wpdb->dbh instanceof \mysqli ) {
                return;
            }

            $this->dbh       = $wpdb->dbh;
            $this->reporting = error_reporting(); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting

            if ( isset( $wpdb->dbhs ) && is_array( $wpdb->dbhs ) ) {
                $name       = array_search( $this->dbh, $wpdb->dbhs, true );
                $this->name = false === $name ? null : $name;

                if ( null !== $this->name ) {
                    unset( $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] );
                }
            }

            if ( isset( $wpdb->reconnect_retries ) ) {
                $this->retries           = $wpdb->reconnect_retries;
                $wpdb->reconnect_retries = 0;
            }

            foreach ( self::HANDLERS as $asked ) {
                add_filter( $asked, array( $this, 'handler' ), PHP_INT_MAX );
            }
        }

        public function let_go()
        {
            global $wpdb;

            if ( null === $this->dbh ) {
                return;
            }

            $this->dbh = null;

            foreach ( self::HANDLERS as $asked ) {
                remove_filter( $asked, array( $this, 'handler' ), PHP_INT_MAX );
            }

            if ( null !== $this->retries ) {
                $wpdb->reconnect_retries = $this->retries;
            }

            if ( $this->lost ) {
                error_reporting( $this->reporting ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
            }
        }

        public function lost()
        {
            global $wpdb;

            if ( null === $this->dbh || $this->lost ) {
                return $this->lost;
            }

            $said = isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '';

            if ( null !== $this->name ) {
                $now          = isset( $wpdb->dbhs[ $this->name ] ) ? $wpdb->dbhs[ $this->name ] : null;
                $why          = isset( $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] ) ? (int) $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] : 0;
                $this->unsure = null !== $now && $now !== $this->dbh;
                $this->lost   = $now !== $this->dbh || in_array( $why, self::GONE, true ) || (bool) preg_match( '/server has gone away|lost connection|connection was killed|session was killed/i', $said );

                if ( ! $this->lost && isset( $wpdb->dbhname_heartbeats[ $this->name ]['last_used'] ) ) {
                    $wpdb->dbhname_heartbeats[ $this->name ]['last_used'] = microtime( true );
                }
            } else {
                $this->unsure = $wpdb->dbh !== $this->dbh;
                $this->lost   = $this->unsure || ( ( '' !== $said || ( isset( $wpdb->result ) && false === $wpdb->result ) ) && ! $wpdb->check_connection( false ) );
            }

            return $this->lost;
        }

        public function refused()
        {
            global $wpdb;

            $why = null !== $this->name && isset( $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] ) ? (int) $wpdb->dbhname_heartbeats[ $this->name ]['last_errno'] : 0;

            return isset( self::REFUSED[ $why ] ) ? self::REFUSED[ $why ] : '';
        }

        public function unsure()
        {
            return $this->unsure;
        }

        public function query( $sql )
        {
            global $wpdb;

            if ( $this->lost && null === $this->name && null !== $this->dbh && $wpdb->dbh === $this->dbh ) {
                return false;
            }

            try {
                $done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            } catch ( \Throwable $e ) {
                if ( $e !== $this->thrown ) {
                    throw $e;
                }

                $done = false;
            }

            if ( 'COMMIT' === $sql && $this->lost() ) {
                $this->unsure = true;
                $done         = false;
            }

            return $done;
        }

        public function handler( $handler )
        {
            global $wpdb;

            if ( ! $this->lost && $wpdb->check_connection( false ) ) {
                return $handler;
            }

            $this->lost = true;

            return array( $this, 'thrown' );
        }

        public function thrown()
        {
            $this->thrown = new \RuntimeException( self::WORDS );

            throw $this->thrown;
        }
    }
}
