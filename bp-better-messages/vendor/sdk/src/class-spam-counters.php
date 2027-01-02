<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Spam_Counters_Table' ) ) {
    final class WordPlus_SDK_Spam_Counters_Table implements WordPlus_SDK_Spam_Counters
    {
        const SCHEMA = 1;

        const SCHEMA_OPTION = 'wordplus_spam_counters_db';

        const PRUNE = 'wordplus_spam_prune';

        private $prune_checked = false;

        private function table()
        {
            global $wpdb;

            return $wpdb->prefix . 'wordplus_spam_counters';
        }

        private function ready()
        {
            global $wpdb;

            return is_object( $wpdb ) && method_exists( $wpdb, 'query' );
        }

        public function install()
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return false;
            }

            $table = $this->table();

            if ( (int) get_option( self::SCHEMA_OPTION, 0 ) < self::SCHEMA || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';

                dbDelta( $wpdb->prepare( "CREATE TABLE %i (
  plugin varchar(40) NOT NULL,
  name char(32) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  ends bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (plugin,name),
  KEY ends (ends)
) {$wpdb->get_charset_collate()};", $table ) );

                if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                    return false;
                }

                update_option( self::SCHEMA_OPTION, self::SCHEMA, false );
            }

            $this->schedule_prune();

            return true;
        }

        private function schedule_prune()
        {
            if ( $this->prune_checked ) {
                return;
            }

            $this->prune_checked = true;

            if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::PRUNE ) ) {
                wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::PRUNE );
            }
        }

        public function uninstall()
        {
            global $wpdb;

            if ( $this->ready() ) {
                $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->prefix . 'wordplus_spam_counters' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            }

            delete_option( self::SCHEMA_OPTION );
        }

        private function run( callable $query )
        {
            global $wpdb;

            $quiet = $wpdb->suppress_errors( true );
            $done  = $query();

            if ( false === $done && $this->install() ) {
                $done = $query();
            }

            $wpdb->suppress_errors( $quiet );

            return $done;
        }

        public function hit( $plugin, $name, $window, $now )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $plugin = substr( (string) $plugin, 0, 40 );
            $now    = (int) $now;
            $ends   = $now + max( 1, (int) $window );

            $this->schedule_prune();

            $done = $this->run( fn () => $wpdb->query( $wpdb->prepare( "INSERT INTO %i (plugin, name, hits, ends) VALUES (%s, %s, LAST_INSERT_ID(1), %d) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID( IF( ends <= %d, 1, hits + 1 ) ), ends = IF( ends <= %d, %d, ends )", $wpdb->prefix . 'wordplus_spam_counters', $plugin, (string) $name, $ends, $now, $now, $ends ) ) );

            if ( false === $done ) {
                return 0;
            }

            $hits = (int) $wpdb->insert_id;

            return $hits > 0 ? $hits : $this->hits( $plugin, $name, $now );
        }

        public function hits( $plugin, $name, $now )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $quiet = $wpdb->suppress_errors( true );
            $hits  = $wpdb->get_var( $wpdb->prepare( "SELECT hits FROM %i WHERE plugin = %s AND name = %s AND ends > %d", $wpdb->prefix . 'wordplus_spam_counters', substr( (string) $plugin, 0, 40 ), (string) $name, (int) $now ) );
            $wpdb->suppress_errors( $quiet );

            return (int) $hits;
        }

        public function ends( $plugin, $name )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $quiet = $wpdb->suppress_errors( true );
            $ends  = $wpdb->get_var( $wpdb->prepare( "SELECT ends FROM %i WHERE plugin = %s AND name = %s", $wpdb->prefix . 'wordplus_spam_counters', substr( (string) $plugin, 0, 40 ), (string) $name ) );
            $wpdb->suppress_errors( $quiet );

            return (int) $ends;
        }

        public function import( $plugin, array $rows )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $plugin = substr( (string) $plugin, 0, 40 );
            $taken  = 0;

            foreach ( $rows as $row ) {
                $name = isset( $row['name'] ) ? (string) $row['name'] : '';

                if ( 1 !== preg_match( '/^[0-9a-f]{32}$/', $name ) || (int) ( $row['ends'] ?? 0 ) <= 0 ) {
                    continue;
                }

                $hits = max( 0, (int) ( $row['hits'] ?? 0 ) );
                $ends = (int) $row['ends'];
                $done = $this->run( fn () => $wpdb->query( $wpdb->prepare( "INSERT INTO %i (plugin, name, hits, ends) VALUES (%s, %s, %d, %d) ON DUPLICATE KEY UPDATE hits = GREATEST( hits, VALUES( hits ) ), ends = GREATEST( ends, VALUES( ends ) )", $wpdb->prefix . 'wordplus_spam_counters', $plugin, $name, $hits, $ends ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

                if ( false !== $done ) {
                    ++$taken;
                }
            }

            return $taken;
        }

        public function clear( $plugin )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $quiet = $wpdb->suppress_errors( true );
            $done  = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE plugin = %s", $wpdb->prefix . 'wordplus_spam_counters', substr( (string) $plugin, 0, 40 ) ) );
            $wpdb->suppress_errors( $quiet );

            return (int) $done;
        }

        public function prune( $now )
        {
            global $wpdb;

            if ( ! $this->ready() ) {
                return 0;
            }

            $quiet = $wpdb->suppress_errors( true );
            $done  = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE ends <= %d", $wpdb->prefix . 'wordplus_spam_counters', (int) $now ) );
            $wpdb->suppress_errors( $quiet );

            return (int) $done;
        }
    }
}
