<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Get_Started' ) ) {
    final class WordPlus_SDK_Get_Started
    {
        const SHOW = 'show';

        const FINISHED = 'finished';

        private $args;

        private $registered = false;

        public function __construct( array $args )
        {
            $option = isset( $args['option'] ) ? (string) $args['option'] : '';

            $this->args = array_merge(
                array(
                    'option'           => $option,
                    'dismissed_option' => $option . '_dismissed',
                    'cards'            => array(),
                    'required'         => array(),
                    'done'             => null,
                    'capability'       => 'manage_options',
                    'usage'            => 'onboarding',
                ),
                $args
            );

            $this->args['cards']    = array_values( array_filter( array_map( 'strval', (array) $this->args['cards'] ) ) );
            $this->args['required'] = array_values( array_filter( array_map( 'strval', (array) $this->args['required'] ) ) );
        }

        public function option()
        {
            return (string) $this->args['option'];
        }

        public function dismissed_option()
        {
            return (string) $this->args['dismissed_option'];
        }

        public function cards()
        {
            return $this->args['cards'];
        }

        public function first_install()
        {
            add_option( $this->option(), self::SHOW, '', false );
        }

        public function state()
        {
            $state = get_option( $this->option(), '' );

            return in_array( $state, array( self::SHOW, self::FINISHED ), true ) ? $state : '';
        }

        public function pending()
        {
            return self::SHOW === $this->state();
        }

        public function finish()
        {
            update_option( $this->option(), self::FINISHED, false );
        }

        public function dismissed()
        {
            $saved = get_option( $this->dismissed_option(), array() );

            return array_values( array_intersect( $this->cards(), is_array( $saved ) ? array_map( 'strval', $saved ) : array() ) );
        }

        public function dismiss( $card, $dismissed = true )
        {
            $card = (string) $card;

            if ( ! in_array( $card, $this->cards(), true ) ) {
                return false;
            }

            $list = array_values( array_diff( $this->dismissed(), array( $card ) ) );

            if ( $dismissed ) {
                $list[] = $card;
            }

            update_option( $this->dismissed_option(), array_values( array_intersect( $this->cards(), $list ) ), false );

            return $this->dismissed();
        }

        public function data()
        {
            return array(
                'state'     => $this->state(),
                'show'      => $this->pending(),
                'dismissed' => $this->dismissed(),
            );
        }

        public function done()
        {
            $done  = is_callable( $this->args['done'] ) ? call_user_func( $this->args['done'] ) : array();
            $done  = is_array( $done ) ? $done : array();
            $cards = array();

            foreach ( array_merge( $this->args['required'], $this->cards() ) as $card ) {
                $cards[ $card ] = array_key_exists( $card, $done ) ? ( null === $done[ $card ] ? null : (bool) $done[ $card ] ) : false;
            }

            return $cards;
        }

        public function usage()
        {
            $prefix    = (string) $this->args['usage'];
            $state     = $this->state();
            $dismissed = $this->dismissed();
            $usage     = array(
                $prefix . '.state' => self::SHOW === $state ? 'open' : ( self::FINISHED === $state ? 'finished' : 'before' ),
            );

            foreach ( $this->done() as $card => $done ) {
                if ( in_array( $card, $dismissed, true ) ) {
                    $usage[ $prefix . '.card.' . $card ] = 'dismissed';
                } elseif ( null === $done ) {
                    $usage[ $prefix . '.card.' . $card ] = 'shown';
                } else {
                    $usage[ $prefix . '.card.' . $card ] = $done ? 'done' : 'todo';
                }
            }

            return $usage;
        }

        public function forget()
        {
            delete_option( $this->option() );
            delete_option( $this->dismissed_option() );
        }

        public function routes( $namespace, $base = 'get-started' )
        {
            if ( $this->registered ) {
                return;
            }

            $this->registered = true;
            $base             = '/' . trim( (string) $base, '/' );

            register_rest_route( $namespace, $base . '/dismiss', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_dismiss' ),
                'permission_callback' => array( $this, 'can' ),
                'args'                => array(
                    'card'      => array( 'required' => true, 'type' => 'string', 'enum' => $this->cards() ),
                    'dismissed' => array( 'type' => 'boolean', 'default' => true ),
                ),
            ) );

            register_rest_route( $namespace, $base . '/finish', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_finish' ),
                'permission_callback' => array( $this, 'can' ),
            ) );
        }

        public function can()
        {
            return is_user_logged_in() && current_user_can( (string) $this->args['capability'] );
        }

        public function rest_dismiss( $request )
        {
            $dismissed = $this->dismiss( (string) $request->get_param( 'card' ), (bool) $request->get_param( 'dismissed' ) );

            if ( false === $dismissed ) {
                return new WP_Error( 'wordplus_get_started_card', __( 'This card cannot be dismissed.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            return rest_ensure_response( array( 'dismissed' => $dismissed ) );
        }

        public function rest_finish()
        {
            $this->finish();

            return rest_ensure_response( array( 'finished' => true ) );
        }
    }
}
