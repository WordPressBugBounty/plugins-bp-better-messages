<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI_Endpoints' ) ) {
    require_once __DIR__ . '/class-presets.php';
    require_once __DIR__ . '/class-mcp-address.php';

    final class WordPlus_SDK_AI_Endpoints
    {
        const OPTION = 'wordplus_ai_endpoints';

        const OWNERS = 'wordplus_ai_owner_endpoints';

        private $owner = '';

        const MAX_MODELS = 500;
        const MAX_TYPED  = 20;

        const ENTRY = array(
            'typed'    => '',
            'base'     => '',
            'network'  => '',
            'local'    => false,
            'stream'   => true,
            'vision'   => null,
            'name'     => '',
            'models'   => array(),
            'tools'    => array(),
            'detected' => array(),
            'prices'   => array(),
            'working'  => false,
            'kind'     => '',
            'said'     => '',
            'checked'  => 0,
        );

        private $all = null;

        public function __construct( $owner = '' )
        {
            $this->owner = (string) $owner;
        }

        public function owner()
        {
            return $this->owner;
        }

        private function all()
        {
            if ( null === $this->all ) {
                if ( '' === $this->owner ) {
                    $all = get_option( self::OPTION, array() );
                } else {
                    $owners = get_option( self::OWNERS, array() );
                    $all    = is_array( $owners ) && isset( $owners[ $this->owner ] ) ? $owners[ $this->owner ] : array();
                }
                $this->all = is_array( $all ) ? $all : array();
            }

            return $this->all;
        }

        private function put( array $all )
        {
            $this->all = $all;

            if ( '' === $this->owner ) {
                update_option( self::OPTION, $all, false );
                return;
            }

            $owners = get_option( self::OWNERS, array() );
            $owners = is_array( $owners ) ? $owners : array();
            if ( empty( $all ) ) {
                unset( $owners[ $this->owner ] );
            } else {
                $owners[ $this->owner ] = $all;
            }
            update_option( self::OWNERS, $owners, false );
        }

        public static function forget_owner( $owner )
        {
            $owners = get_option( self::OWNERS, null );

            if ( '' !== (string) $owner && is_array( $owners ) && isset( $owners[ (string) $owner ] ) ) {
                unset( $owners[ (string) $owner ] );
                update_option( self::OWNERS, $owners, false );
            }
        }

        public function ids()
        {
            return array_values( array_map( 'strval', array_keys( $this->all() ) ) );
        }

        public function forget()
        {
            $this->all = null;
        }

        public function saved( $id )
        {
            $all = $this->all();

            return isset( $all[ $id ] ) && is_array( $all[ $id ] );
        }

        public function get( $id )
        {
            $preset = WordPlus_SDK_AI_Presets::get( $id );
            if ( null === $preset ) {
                return null;
            }

            $all   = $this->all();
            $entry = array_merge( self::ENTRY, isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? array_intersect_key( $all[ $id ], self::ENTRY ) : array() );

            if ( ! $this->saved( $id ) && 'fixed' === $preset['address'] ) {
                $entry['base']    = (string) $preset['base'];
                $entry['network'] = WordPlus_SDK_AI_MCP_Address::PUBLIC;
            }
            if ( null === $entry['vision'] ) {
                $entry['vision'] = (bool) $preset['vision'];
            }

            return $entry;
        }

        public static function address( array $preset, $typed, $local )
        {
            $base = WordPlus_SDK_AI_Presets::base( $preset, $typed );

            if ( '' === $base ) {
                return 'resource' === $preset['address']
                    ? self::refused( 'address', _x( 'Give the address of your Azure OpenAI resource, as https://your-resource.openai.azure.com.', 'AI provider', 'wordplus-sdk' ) )
                    : self::refused( 'address', _x( 'Give the full address of the service, as http://localhost:11434/v1.', 'AI provider', 'wordplus-sdk' ) );
            }

            $parts = wp_parse_url( $base );
            if ( isset( $parts['query'] ) ) {
                return self::refused( 'address', _x( 'Give the address with nothing after a question mark.', 'AI provider', 'wordplus-sdk' ) );
            }

            if ( 'resource' === $preset['address'] && ( empty( $parts['host'] ) || ! WordPlus_SDK_AI_Presets::azure_host( $parts['host'] ) ) ) {
                return self::refused( 'address', _x( 'This is not the address of an Azure OpenAI resource, which ends in openai.azure.com or services.ai.azure.com.', 'AI provider', 'wordplus-sdk' ) );
            }

            $want  = 'cloud' === $preset['group'] ? WordPlus_SDK_AI_MCP_Address::PUBLIC : '';
            $where = WordPlus_SDK_AI_MCP_Address::read( $base, $want );

            if ( is_wp_error( $where ) ) {
                return $where;
            }

            if ( WordPlus_SDK_AI_MCP_Address::PRIVATE === $where['network'] && ! $local ) {
                return self::refused(
                    'local',
                    _x( 'This address is on your own network. Say that you mean it, and the server of this site calls it. Local means a model this server can reach, never the computer of a visitor.', 'AI provider', 'wordplus-sdk' )
                );
            }

            return array( 'base' => $base, 'network' => (string) $where['network'] );
        }

        public function save( $id, array $given )
        {
            $preset = WordPlus_SDK_AI_Presets::get( $id );
            if ( null === $preset ) {
                return self::refused( 'preset', _x( 'This AI provider is not available.', 'AI assistants', 'wordplus-sdk' ) );
            }

            $entry = $this->get( $id );
            $typed = array_key_exists( 'address', $given ) ? trim( (string) $given['address'] ) : (string) $entry['typed'];
            $local = array_key_exists( 'local', $given ) ? (bool) $given['local'] : (bool) $entry['local'];
            $place = self::address( $preset, $typed, $local );

            if ( is_wp_error( $place ) ) {
                return $place;
            }

            if ( $place['base'] !== $entry['base'] ) {
                $entry = array_merge( $entry, array( 'tools' => array(), 'detected' => array(), 'prices' => array(), 'working' => false, 'kind' => '', 'said' => '', 'checked' => 0 ) );
            }

            $entry['typed']   = 'fixed' === $preset['address'] ? '' : $typed;
            $entry['base']    = $place['base'];
            $entry['network'] = $place['network'];
            $entry['local']   = WordPlus_SDK_AI_MCP_Address::PRIVATE === $place['network'];

            foreach ( array( 'stream', 'vision' ) as $flag ) {
                if ( array_key_exists( $flag, $given ) ) {
                    $entry[ $flag ] = (bool) $given[ $flag ];
                }
            }
            if ( array_key_exists( 'name', $given ) && 'custom' === $preset['group'] ) {
                $entry['name'] = mb_substr( sanitize_text_field( (string) $given['name'] ), 0, 60 );
            }
            if ( array_key_exists( 'models', $given ) ) {
                $entry['models'] = self::names( (array) $given['models'], self::MAX_TYPED );
            }

            $all        = $this->all();
            $all[ $id ] = $entry;
            $this->put( $all );

            return $this->get( $id );
        }

        public function remove( $id )
        {
            $all = $this->all();
            unset( $all[ $id ] );
            $this->put( $all );
        }

        private function keep( $id, array $fields )
        {
            if ( ! WordPlus_SDK_AI_Presets::has( $id ) ) {
                return;
            }

            $all        = $this->all();
            $all[ $id ] = array_merge( $this->get( $id ), $fields );
            $this->put( $all );
        }

        public function mark( $id, $working, $kind = '', $said = '' )
        {
            $this->keep(
                $id,
                array(
                    'working' => (bool) $working,
                    'kind'    => $working ? '' : (string) $kind,
                    'said'    => $working ? '' : (string) $said,
                    'checked' => time(),
                )
            );
        }

        public function detected( $id, array $caps, array $prices = array() )
        {
            $caps   = array_slice( $caps, 0, self::MAX_MODELS, true );
            $prices = array_slice( $prices, 0, self::MAX_MODELS, true );

            $this->keep( $id, array( 'detected' => $caps, 'prices' => $prices ) );
        }

        public function tool_checked( $id, $model, $passed, $said = '' )
        {
            $entry                            = $this->get( $id );
            $entry['tools'][ (string) $model ] = array(
                'ok'   => (bool) $passed,
                'base' => (string) $entry['base'],
                'said' => $passed ? '' : mb_substr( (string) $said, 0, 300 ),
                'at'   => time(),
            );

            if ( count( $entry['tools'] ) > self::MAX_MODELS ) {
                $entry['tools'] = array_slice( $entry['tools'], -self::MAX_MODELS, null, true );
            }

            $this->keep( $id, array( 'tools' => $entry['tools'] ) );
        }

        public function tools( $id, $model )
        {
            $entry = $this->get( $id );
            $model = (string) $model;

            if ( null === $entry || '' === $model ) {
                return null;
            }

            if ( isset( $entry['tools'][ $model ]['base'] ) && $entry['tools'][ $model ]['base'] === $entry['base'] ) {
                return (bool) $entry['tools'][ $model ]['ok'];
            }

            if ( isset( $entry['detected'][ $model ]['tools'] ) ) {
                return (bool) $entry['detected'][ $model ]['tools'];
            }

            return null;
        }

        public function vision( $id, $model )
        {
            $entry = $this->get( $id );

            if ( null === $entry ) {
                return false;
            }

            return isset( $entry['detected'][ (string) $model ]['vision'] ) ? (bool) $entry['detected'][ (string) $model ]['vision'] : (bool) $entry['vision'];
        }

        public function price( $id, $model )
        {
            $entry = $this->get( $id );

            return isset( $entry['prices'][ (string) $model ]['input'] ) ? array_map( 'floatval', $entry['prices'][ (string) $model ] ) : null;
        }

        public function ready()
        {
            $ready = array();

            foreach ( array_keys( $this->all() ) as $id ) {
                $entry = $this->get( $id );
                if ( null !== $entry && '' !== $entry['base'] && ! empty( $entry['working'] ) ) {
                    $ready[] = (string) $id;
                }
            }

            return $ready;
        }

        public function present( $id )
        {
            $preset = WordPlus_SDK_AI_Presets::get( $id );
            if ( null === $preset ) {
                return null;
            }

            $entry = $this->get( $id );

            return array(
                'id'       => (string) $id,
                'name'     => 'custom' === $preset['group'] && '' !== $entry['name'] ? $entry['name'] : $preset['name'],
                'group'    => $preset['group'],
                'address'  => $preset['address'],
                'auth'     => $preset['auth'],
                'key'      => $preset['key'],
                'list'     => (bool) $preset['list'],
                'detect'   => $preset['detect'],
                'terms'    => $preset['terms'],
                'privacy'  => $preset['privacy'],
                'docs'     => $preset['docs'],
                'note'     => $preset['note'],
                'default'  => 'url' === $preset['address'] ? untrailingslashit( (string) $preset['base'] ) : '',
                'saved'    => $this->saved( $id ),
                'typed'    => (string) $entry['typed'],
                'base'     => (string) $entry['base'],
                'local'    => (bool) $entry['local'],
                'stream'   => (bool) $entry['stream'],
                'vision'   => (bool) $entry['vision'],
                'models'   => array_values( (array) $entry['models'] ),
                'working'  => (bool) $entry['working'],
                'kind'     => (string) $entry['kind'],
                'said'     => (string) $entry['said'],
                'checked'  => (int) $entry['checked'],
            );
        }

        public static function names( array $given, $max )
        {
            $names = array();

            foreach ( $given as $name ) {
                $name = is_scalar( $name ) ? trim( (string) $name ) : '';
                if ( '' !== $name && 1 === preg_match( '/^[A-Za-z0-9._:\/-]{1,100}$/', $name ) && ! in_array( $name, $names, true ) ) {
                    $names[] = $name;
                }
                if ( count( $names ) >= $max ) {
                    break;
                }
            }

            return $names;
        }

        private static function refused( $why, $message )
        {
            return new WP_Error( 'wordplus_ai_endpoint_' . $why, (string) $message, array( 'status' => 400, 'why' => (string) $why ) );
        }
    }
}
