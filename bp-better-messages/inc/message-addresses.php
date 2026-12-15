<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Message_Addresses' ) ) :

    class Better_Messages_Message_Addresses {

        const META  = 'sent_from';
        const TASK  = 'better_messages_message_addresses_prune';
        const BATCH = 500;

        const CLEARED = 'better_messages_sent_from_cleared';

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Message_Addresses();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( self::TASK, array( $this, 'prune' ) );
            add_action( 'update_option_wordplus_geo', array( $this, 'settings_changed' ), 10, 2 );
            add_action( 'deleted_user', array( $this, 'forget_member' ) );
            add_action( 'better_messages_guest_deleted', array( $this, 'forget_guest' ) );
        }

        private function geo() {
            return function_exists( 'wordplus_geo' ) ? wordplus_geo() : null;
        }

        public function keeps() {
            $geo = $this->geo();

            return $geo && $geo->keeps_addresses();
        }

        public function key() {
            return ( ! is_multisite() || is_main_site( null, get_main_network_id() ) ) ? self::META : self::META . '_' . (int) get_current_blog_id();
        }

        public function register_task() {
            if ( function_exists( 'Better_Messages_Worker' ) ) {
                Better_Messages_Worker()->add_task( self::TASK, DAY_IN_SECONDS, HOUR_IN_SECONDS );
            }
        }

        public function record( $message_id, $sender_id ) {
            $message_id = (int) $message_id;
            $sender_id  = (int) $sender_id;

            if ( $message_id <= 0 || 0 === $sender_id || ! $this->keeps() ) {
                return false;
            }

            if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
                return false;
            }

            if ( $sender_id !== (int) Better_Messages()->functions->get_current_user_id() || Better_Messages()->functions->is_ai_bot_user( $sender_id ) ) {
                return false;
            }

            $ip = (string) Better_Messages()->guests->get_client_ip();

            if ( '' === $ip ) {
                return false;
            }

            $place = $this->geo()->locate( $ip );

            Better_Messages()->functions->update_message_meta( $message_id, $this->key(), array(
                'ip'      => $ip,
                'country' => (string) ( $place['country'] ?? '' ),
                'region'  => (string) ( $place['region'] ?? '' ),
                'city'    => (string) ( $place['city'] ?? '' ),
                'at'      => time(),
            ) );

            return true;
        }

        public function of( $message_id ) {
            if ( ! $this->keeps() ) {
                return null;
            }

            $row = Better_Messages()->functions->get_message_meta( (int) $message_id, $this->key(), true );

            if ( ! is_array( $row ) || empty( $row['ip'] ) ) {
                return null;
            }

            $cleared = $this->cleared();

            if ( $cleared > 0 && (int) ( $row['at'] ?? 0 ) <= $cleared ) {
                return null;
            }

            return array(
                'ip'      => (string) $row['ip'],
                'country' => (string) ( $row['country'] ?? '' ),
                'region'  => (string) ( $row['region'] ?? '' ),
                'city'    => (string) ( $row['city'] ?? '' ),
            );
        }

        public function prune() {
            global $wpdb;

            $meta     = bm_get_table( 'meta' );
            $messages = bm_get_table( 'messages' );

            if ( ! $meta || ! $messages ) {
                return;
            }

            if ( $this->keeps() ) {
                $before = max( time() - $this->geo()->days() * DAY_IN_SECONDS, $this->cleared() + 1 ) * 10000;

                $rows = $wpdb->get_results( $wpdb->prepare( "
                    SELECT `meta`.`meta_id`, `meta`.`bm_message_id`
                    FROM `{$meta}` `meta`
                    INNER JOIN `{$messages}` `messages` ON `messages`.`id` = `meta`.`bm_message_id`
                    WHERE `meta`.`meta_key` = %s
                    AND `messages`.`created_at` < %d
                    LIMIT %d", $this->key(), $before, self::BATCH ) );
            } else {
                $rows = $wpdb->get_results( $wpdb->prepare( "
                    SELECT `meta_id`, `bm_message_id`
                    FROM `{$meta}`
                    WHERE `meta_key` = %s
                    LIMIT %d", $this->key(), self::BATCH ) );
            }

            $this->delete_rows( (array) $rows );

            if ( count( (array) $rows ) >= self::BATCH && function_exists( 'Better_Messages_Worker' ) ) {
                Better_Messages_Worker()->run_soon( self::TASK );
            }
        }

        public function settings_changed( $old, $new ) {
            $was_kept = is_array( $old ) && ! empty( $old['keep'] );
            $kept     = is_array( $new ) && ! empty( $new['keep'] );
            $fewer    = is_array( $old ) && is_array( $new ) && isset( $old['days'], $new['days'] ) && (int) $new['days'] < (int) $old['days'];

            if ( $was_kept && ! $kept ) {
                update_option( self::CLEARED, time(), false );
            }

            if ( ( $was_kept && ! $kept ) || $fewer ) {
                if ( function_exists( 'Better_Messages_Worker' ) ) {
                    Better_Messages_Worker()->run_soon( self::TASK );
                }
            }
        }

        private function cleared() {
            return (int) get_option( self::CLEARED, 0 );
        }

        public function forget_member( $user_id ) {
            $user_id = (int) $user_id;

            if ( is_multisite() && $user_id > 0 && get_userdata( $user_id ) ) {
                $this->forget( $user_id, true );
                return;
            }

            $this->forget( $user_id );
        }

        public function forget_guest( $guest_id ) {
            $this->forget( -1 * abs( (int) $guest_id ) );
        }

        public function forget( $sender_id, $here = false ) {
            global $wpdb;

            $sender_id = (int) $sender_id;
            $meta      = bm_get_table( 'meta' );
            $messages  = bm_get_table( 'messages' );

            if ( 0 === $sender_id || ! $meta || ! $messages ) {
                return 0;
            }

            $removed = 0;

            $keys = $here ? "`meta`.`meta_key` = %s" : "( `meta`.`meta_key` = %s OR `meta`.`meta_key` LIKE %s )";
            $args = $here ? array( $this->key() ) : array( self::META, $wpdb->esc_like( self::META . '_' ) . '%' );

            do {
                $rows = (array) $wpdb->get_results( $wpdb->prepare( "
                    SELECT `meta`.`meta_id`, `meta`.`bm_message_id`
                    FROM `{$meta}` `meta`
                    INNER JOIN `{$messages}` `messages` ON `messages`.`id` = `meta`.`bm_message_id`
                    WHERE {$keys}
                    AND `messages`.`sender_id` = %d
                    LIMIT %d", array_merge( $args, array( $sender_id, self::BATCH ) ) ) );

                $removed += $this->delete_rows( $rows );
            } while ( count( $rows ) >= self::BATCH );

            return $removed;
        }

        private function delete_rows( array $rows ) {
            global $wpdb;

            if ( count( $rows ) === 0 ) {
                return 0;
            }

            $ids = array_map( 'intval', wp_list_pluck( $rows, 'meta_id' ) );

            $wpdb->query( "DELETE FROM `" . bm_get_table( 'meta' ) . "` WHERE `meta_id` IN (" . implode( ',', $ids ) . ")" );

            foreach ( array_unique( array_map( 'intval', wp_list_pluck( $rows, 'bm_message_id' ) ) ) as $message_id ) {
                wp_cache_delete( $message_id, 'bm_message_meta' );
            }

            return count( $ids );
        }
    }

endif;

function Better_Messages_Message_Addresses() {
    return Better_Messages_Message_Addresses::instance();
}
