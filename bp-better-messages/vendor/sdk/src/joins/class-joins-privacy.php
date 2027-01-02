<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Privacy' ) ) {
    final class WordPlus_SDK_Joins_Privacy
    {
        const ID = 'wordplus-joins';

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function exporters( $exporters )
        {
            $exporters             = (array) $exporters;
            $exporters[ self::ID ] = array(
                'exporter_friendly_name' => __( 'Accounts made while paying', 'wordplus-sdk' ),
                'callback'               => array( $this, 'export' ),
            );

            return $exporters;
        }

        public function erasers( $erasers )
        {
            $erasers             = (array) $erasers;
            $erasers[ self::ID ] = array(
                'eraser_friendly_name' => __( 'Accounts made while paying', 'wordplus-sdk' ),
                'callback'             => array( $this, 'erase' ),
            );

            return $erasers;
        }

        public function export( $email, $page = 1 )
        {
            unset( $page );
            $user   = $this->joins->accounts()->find( trim( (string) $email ) );
            $closed = $this->closed( $email );

            if ( is_wp_error( $user ) || null === $closed ) {
                return WordPlus_SDK_Joins_Limits::busy();
            }

            $data = array();

            if ( $user && $this->joins->made_here( $user ) ) {
                $id     = (int) $user->ID;
                $data[] = $this->item( $id, array(
                    __( 'Made', 'wordplus-sdk' )              => self::when( get_user_meta( $id, WordPlus_SDK_Joins::MADE, true ) ),
                    __( 'Browser', 'wordplus-sdk' )           => $this->joins->accounts()->made_with( $user ),
                    __( 'Address confirmed', 'wordplus-sdk' ) => $this->joins->confirmed( $user ) ? __( 'Yes', 'wordplus-sdk' ) : __( 'No', 'wordplus-sdk' ),
                    __( 'Asked which plans are theirs', 'wordplus-sdk' ) => self::when( $this->joins->question()->asked( $id ) ),
                ) );
            }

            foreach ( $closed as $id ) {
                $data[] = $this->item( $id, array(
                    __( 'Made', 'wordplus-sdk' )   => self::when( get_user_meta( $id, WordPlus_SDK_Joins::MADE, true ) ),
                    __( 'Closed', 'wordplus-sdk' ) => self::when( $this->joins->disowned( $id ) ),
                ) );
            }

            return array( 'data' => $data, 'done' => true );
        }

        public function erase( $email, $page = 1 )
        {
            unset( $page );
            $owner   = $this->joins->owner();
            $user    = $this->joins->accounts()->find( trim( (string) $email ) );
            $closed  = $this->closed( $email );
            $unread  = is_wp_error( $user ) || null === $closed;
            $removed = false;

            if ( ! is_wp_error( $user ) && $user ) {
                $removed = delete_user_meta( (int) $user->ID, WordPlus_SDK_Joins_Accounts::WITH );
            }

            foreach ( (array) $closed as $id ) {
                $removed = delete_user_meta( $id, WordPlus_SDK_Joins_Owner::WAS ) || $removed;
            }

            if ( ! $unread && $owner->asks_first( $email ) ) {
                $removed = delete_site_transient( WordPlus_SDK_Joins_Owner::ASK_FIRST . $owner->address_key( $email ) ) || $removed;
            }

            return array(
                'items_removed'  => $removed,
                'items_retained' => $unread,
                'messages'       => $unread ? array( __( 'What is kept of an account made while paying couldn’t be read. Erase again in a moment.', 'wordplus-sdk' ) ) : array(),
                'done'           => true,
            );
        }

        private function closed( $email )
        {
            global $wpdb;

            $key  = $this->joins->owner()->address_key( $email );
            $rows = WordPlus_SDK::read( fn () => $wpdb->query( $wpdb->prepare( "SELECT user_id AS id FROM %i WHERE meta_key = %s AND meta_value = %s ORDER BY user_id LIMIT 100", $wpdb->usermeta, WordPlus_SDK_Joins_Owner::WAS, $key ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value

            return is_wp_error( $rows ) ? null : array_map( static function ( $row ) {
                return (int) $row->id;
            }, $rows );
        }

        private function item( $id, array $values )
        {
            $data = array();

            foreach ( $values as $name => $value ) {
                if ( '' !== (string) $value ) {
                    $data[] = array( 'name' => (string) $name, 'value' => (string) $value );
                }
            }

            return array(
                'group_id'    => self::ID,
                'group_label' => __( 'Account made while paying', 'wordplus-sdk' ),
                'item_id'     => 'wordplus-join-' . (int) $id,
                'data'        => $data,
            );
        }

        private static function when( $time )
        {
            return (int) $time > 0 ? gmdate( 'Y-m-d H:i:s', (int) $time ) . ' UTC' : '';
        }
    }
}
