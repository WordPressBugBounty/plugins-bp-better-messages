<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Visitors_Privacy' ) ) {
    final class WordPlus_SDK_Visitors_Privacy
    {
        const ID = 'wordplus-guest-accounts';

        const MOST = 200;

        public static function exporters( $exporters )
        {
            $exporters             = (array) $exporters;
            $exporters[ self::ID ] = array(
                'exporter_friendly_name' => __( 'Guest accounts', 'wordplus-sdk' ),
                'callback'               => array( __CLASS__, 'export' ),
            );

            return $exporters;
        }

        public static function erasers( $erasers )
        {
            $erasers             = (array) $erasers;
            $erasers[ self::ID ] = array(
                'eraser_friendly_name' => __( 'Guest accounts', 'wordplus-sdk' ),
                'callback'             => array( __CLASS__, 'erase' ),
            );

            return $erasers;
        }

        private static function guests( $email )
        {
            $emails = wordplus_visitor_emails();

            return $emails && is_email( trim( (string) $email ) ) ? $emails->visitors_of( (string) $email ) : array();
        }

        public static function export( $email, $page = 1 )
        {
            $guests = self::guests( $email );
            $page   = max( 1, (int) $page );

            if ( ! isset( $guests[ $page - 1 ] ) ) {
                return array( 'data' => array(), 'done' => true );
            }

            $visitor = (int) $guests[ $page - 1 ];
            $data    = array();
            $account = self::account_item( $visitor );

            if ( null !== $account ) {
                $data[] = $account;
            }

            foreach ( (array) apply_filters( 'wordplus_visitor_export', array(), $visitor, (string) $email ) as $item ) {
                if ( is_array( $item ) && ! empty( $item['group_id'] ) && ! empty( $item['item_id'] ) ) {
                    $data[] = $item;
                }
            }

            return array( 'data' => $data, 'done' => $page >= count( $guests ) );
        }

        private static function account_item( $visitor )
        {
            $account = wordplus_visitors()->account( $visitor );

            if ( null === $account ) {
                return null;
            }

            $states = array(
                'typed'     => __( 'Not confirmed', 'wordplus-sdk' ),
                'confirmed' => __( 'Confirmed', 'wordplus-sdk' ),
                'booking'   => __( 'From a booking', 'wordplus-sdk' ),
            );
            $row    = wordplus_visitors()->store()->find( -1 * $visitor );
            $values = array(
                __( 'Name', 'wordplus-sdk' )        => $account['name'],
                __( 'Photo', 'wordplus-sdk' )       => is_array( $account['photo'] ) ? (string) $account['photo']['large'] : '',
                __( 'Email', 'wordplus-sdk' )       => $account['email'],
                __( 'Email status', 'wordplus-sdk' ) => isset( $states[ $account['emailState'] ] ) ? $states[ $account['emailState'] ] : '',
                __( 'Email returned', 'wordplus-sdk' ) => $account['bounced'] ? __( 'Yes', 'wordplus-sdk' ) : '',
                __( 'Last seen', 'wordplus-sdk' )   => is_array( $row ) && ! empty( $row['seen_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $row['seen_at'] ) . ' UTC' : '',
            );
            $data   = array();

            foreach ( $values as $name => $value ) {
                if ( '' !== (string) $value ) {
                    $data[] = array( 'name' => (string) $name, 'value' => (string) $value );
                }
            }

            return array(
                'group_id'    => self::ID,
                'group_label' => __( 'Guest account', 'wordplus-sdk' ),
                'item_id'     => 'wordplus-guest-' . abs( (int) $visitor ),
                'data'        => $data,
            );
        }

        public static function erase( $email, $page = 1 )
        {
            $guests = self::guests( $email );

            if ( empty( $guests ) ) {
                return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
            }

            $visitor  = (int) $guests[0];
            $removed  = wordplus_visitors()->erase( $visitor, (string) $email );
            $retained = null !== wordplus_visitor_emails()->get( $visitor ) || in_array( $visitor, self::guests( $email ), true );

            return array(
                'items_removed'  => $removed,
                'items_retained' => $retained,
                'messages'       => $retained ? array( __( 'A guest account could not be erased.', 'wordplus-sdk' ) ) : array(),
                'done'           => $retained || count( $guests ) <= 1 || (int) $page >= self::MOST,
            );
        }
    }
}
