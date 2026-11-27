<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI_Usage', false ) ) {

    class WordPlus_SDK_AI_Usage
    {
        const SCHEMA        = 1;
        const SCHEMA_OPTION = 'wordplus_ai_usage_db';

        private static function table()
        {
            global $wpdb;

            return $wpdb->prefix . 'wordplus_ai_usage';
        }

        public static function install()
        {
            global $wpdb;

            if ( (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA ) {
                return true;
            }

            $made = $wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  plugin varchar(64) NOT NULL DEFAULT '',
  feature varchar(32) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  provider varchar(32) NOT NULL DEFAULT '',
  model varchar(96) NOT NULL DEFAULT '',
  input_tokens int(10) unsigned NOT NULL DEFAULT 0,
  output_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cost bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at bigint(20) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY feature (plugin,feature,created_at),
  KEY member (user_id,plugin,feature,created_at)
) " . $wpdb->get_charset_collate() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

            if ( false === $made ) {
                return false;
            }

            update_option( self::SCHEMA_OPTION, self::SCHEMA, false );

            return true;
        }

        public static function record( $plugin, $feature, $user_id, $provider, $model, array $usage, $cost )
        {
            global $wpdb;

            if ( ! self::install() ) {
                return false;
            }

            $done = $wpdb->insert( self::table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                'plugin'        => substr( (string) $plugin, 0, 64 ),
                'feature'       => substr( sanitize_key( (string) $feature ), 0, 32 ),
                'user_id'       => max( 0, (int) $user_id ),
                'provider'      => substr( sanitize_key( (string) $provider ), 0, 32 ),
                'model'         => substr( (string) $model, 0, 96 ),
                'input_tokens'  => max( 0, (int) ( $usage['inputTokens'] ?? 0 ) ),
                'output_tokens' => max( 0, (int) ( $usage['outputTokens'] ?? 0 ) ),
                'cost'          => max( 0, (int) round( (float) $cost * 1000000 ) ),
                'created_at'    => time(),
            ) );

            return $done ? (int) $wpdb->insert_id : false;
        }

        public static function spent( $plugin, $feature = '', $user_id = null, $since = 0 )
        {
            global $wpdb;

            if ( ! self::install() ) {
                return new WP_Error( 'ai_usage_unread', 'The usage could not be read.' );
            }

            $where = array( 'plugin = %s', 'created_at >= %d' );
            $args  = array( (string) $plugin, (int) $since );

            if ( '' !== (string) $feature ) {
                $where[] = 'feature = %s';
                $args[]  = sanitize_key( (string) $feature );
            }
            if ( null !== $user_id ) {
                $where[] = 'user_id = %d';
                $args[]  = (int) $user_id;
            }

            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS requests, COALESCE(SUM(input_tokens), 0) AS input, COALESCE(SUM(output_tokens), 0) AS output, COALESCE(SUM(cost), 0) AS cost FROM ' . self::table() . ' WHERE ' . implode( ' AND ', $where ), $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

            if ( null === $row ) {
                return new WP_Error( 'ai_usage_unread', 'The usage could not be read.' );
            }

            return array( 'requests' => (int) $row->requests, 'input' => (int) $row->input, 'output' => (int) $row->output, 'cost' => (int) $row->cost / 1000000 );
        }

        public static function by_feature( $plugin, $since = 0 )
        {
            global $wpdb;

            if ( ! self::install() ) {
                return array();
            }

            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT feature, COUNT(*) AS requests, COALESCE(SUM(input_tokens), 0) AS input, COALESCE(SUM(output_tokens), 0) AS output, COALESCE(SUM(cost), 0) AS cost FROM ' . self::table() . ' WHERE plugin = %s AND created_at >= %d GROUP BY feature ORDER BY feature', (string) $plugin, (int) $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
            $out  = array();

            foreach ( (array) $rows as $row ) {
                $out[ (string) $row->feature ] = array( 'requests' => (int) $row->requests, 'input' => (int) $row->input, 'output' => (int) $row->output, 'cost' => (int) $row->cost / 1000000 );
            }

            return $out;
        }

        public static function allowed( $plugin, $feature, $user_id, array $limits )
        {
            $day = time() - DAY_IN_SECONDS;

            if ( (int) ( $limits['member_day'] ?? 0 ) > 0 && (int) $user_id > 0 ) {
                $mine = self::spent( $plugin, $feature, (int) $user_id, $day );
                if ( is_wp_error( $mine ) ) {
                    return $mine;
                }
                if ( $mine['requests'] >= (int) $limits['member_day'] ) {
                    return new WP_Error( 'ai_limit', __( 'You’ve used this as much as today allows. Try again tomorrow.', 'wordplus-sdk' ), array( 'status' => 429, 'which' => 'member_day' ) );
                }
            }

            if ( (int) ( $limits['site_day'] ?? 0 ) > 0 ) {
                $all = self::spent( $plugin, $feature, null, $day );
                if ( is_wp_error( $all ) ) {
                    return $all;
                }
                if ( $all['requests'] >= (int) $limits['site_day'] ) {
                    return new WP_Error( 'ai_limit', __( 'This is used as much as the site allows today. Try again tomorrow.', 'wordplus-sdk' ), array( 'status' => 429, 'which' => 'site_day' ) );
                }
            }

            return true;
        }
    }
}
