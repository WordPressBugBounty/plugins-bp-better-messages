<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Cards' ) ) {
    final class WordPlus_SDK_Joins_Cards
    {
        const WHY = 'disowned';

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        private function pay()
        {
            $pay = $this->joins->payments();

            return $pay && method_exists( $pay, 'saved' ) && method_exists( $pay->store(), 'sure_rows' ) && method_exists( $pay->store(), 'terms' ) ? $pay : null;
        }

        private function rows( $pay, $id, array $where )
        {
            $version = WordPlus_SDK::known_option( WordPlus_SDK_Payments_Store::SCHEMA_OPTION, 0 );

            if ( is_wp_error( $version ) || ! $pay->store()->terms() || ( method_exists( $pay, 'closed_for' ) && $pay->closed_for( $id ) ) ) {
                return is_wp_error( $version ) ? $version : array();
            }

            return $pay->store()->sure_rows( 'agreements', array( 'user_id' => (int) $id, 'origin' => WordPlus_SDK_Payments_Store::origin() ) + $where, 'id ASC', 500 );
        }

        public function agreed( $id )
        {
            $pay  = $this->pay();
            $rows = $pay ? $this->rows( $pay, $id, array( 'status' => 'active' ) ) : array();

            return is_wp_error( $rows ) ? null : array_column( $rows, null, 'id' );
        }

        public function end( $id )
        {
            $pay  = $this->pay();
            $open = array( 'status' => array( 'asked', 'card', 'active' ) );
            $rows = $pay ? $this->rows( $pay, $id, $open ) : array();

            if ( ! $rows || is_wp_error( $rows ) ) {
                return array() === $rows;
            }

            foreach ( $rows as $row ) {
                try {
                    $pay->saved()->end( $row, self::WHY );
                } catch ( \Throwable $e ) {
                    unset( $e );
                }

                $pay->store()->change( 'agreements', array( 'id' => $row['id'], 'status' => 'ended', 'drop_at >' => 0 ), array( 'drop_at' => time() + DAY_IN_SECONDS ) );
            }

            return array() === $this->rows( $pay, $id, $open );
        }

        public function forget( $id, $until )
        {
            $pay  = $this->pay();
            $rows = $pay ? $this->rows( $pay, $id, array( 'status' => 'ended', 'drop_at >' => 0, 'drop_at <=' => time() + DAY_IN_SECONDS ) ) : array();
            $done = ! is_wp_error( $rows );

            foreach ( $done ? $rows : array() as $row ) {
                if ( time() >= $until ) {
                    return false;
                }

                $row  = $this->with_card( $pay, $row );
                $said = is_wp_error( $row ) ? $row : $pay->saved()->drop_card( $row );
                $done = $done && ! is_wp_error( $said );

                if ( 'used' === $said && '' !== $row['method_ref'] ) {
                    $this->after_its_plans( $pay, $id, $row );
                }
            }

            return $done;
        }

        private function with_card( $pay, array $row )
        {
            if ( '' !== $row['method_ref'] || '' === $row['session_ref'] ) {
                return $row;
            }

            try {
                $company = $pay->provider( $row['provider'] );
                $saved   = $company && $pay->provider_ready( $row['provider'], $row['mode'] ) ? $company->saved_method( $row, $pay->provider_settings( $row['provider'], $row['mode'] ) ) : WordPlus_SDK_Joins_Limits::busy();
            } catch ( \Throwable $e ) {
                $saved = WordPlus_SDK_Joins_Limits::busy();
            }

            if ( is_wp_error( $saved ) ) {
                return 'payments_ended' === $saved->get_error_code() ? $row : $saved;
            }

            $card = array( 'method_ref' => (string) ( $saved['method'] ?? '' ), 'customer_ref' => (string) ( $saved['customer'] ?? '' ) );
            $pay->store()->change( 'agreements', array( 'id' => $row['id'], 'status' => 'ended', 'method_ref' => '' ), $card );

            return $card + $row;
        }

        private function after_its_plans( $pay, $id, array $row )
        {
            $plans = $this->joins->plans()->running( $pay, $id );
            $plans = is_wp_error( $plans ) ? array( array( 'period_end' => 0 ) ) : array_filter( $plans, static function ( $sub ) use ( $row ) {
                return $sub['provider'] === $row['provider'] && $sub['mode'] === $row['mode'];
            } );

            if ( $plans ) {
                $pay->store()->change( 'agreements', array( 'id' => $row['id'], 'status' => 'ended' ), array(
                    'drop_at'      => max( time(), ...array_map( 'intval', array_column( $plans, 'period_end' ) ) ) + DAY_IN_SECONDS,
                    'method_ref'   => $row['method_ref'],
                    'customer_ref' => $row['customer_ref'],
                ) );
            }
        }
    }
}
