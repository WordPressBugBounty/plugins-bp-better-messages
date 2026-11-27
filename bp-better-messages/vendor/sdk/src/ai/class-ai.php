<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI' ) ) {
    require_once __DIR__ . '/class-catalogue.php';
    require_once __DIR__ . '/class-cost.php';
    require_once __DIR__ . '/class-keys.php';
    require_once __DIR__ . '/class-http.php';
    require_once __DIR__ . '/class-prices.php';
    require_once __DIR__ . '/class-usage.php';
    require_once __DIR__ . '/class-embeddings.php';

    final class WordPlus_SDK_AI
    {
        const API = 7;

        const OWN_PRICES = 'wordplus_ai_own_prices';

        const PROVIDERS = array(
            'openai'    => 'WordPlus_SDK_AI_OpenAI',
            'anthropic' => 'WordPlus_SDK_AI_Anthropic',
            'gemini'    => 'WordPlus_SDK_AI_Gemini',
        );

        const LOGOS = array( 'openai', 'anthropic', 'gemini', 'openrouter', 'mistral', 'groq', 'deepseek', 'xai', 'azure', 'together', 'fireworks', 'cerebras', 'huggingface', 'ollama', 'lmstudio', 'vllm', 'localai', 'custom' );

        private $sdk;

        private $shipped = null;

        private $catalogue = null;

        private $keys = null;

        private $prices = null;

        private $endpoints = null;

        private $owned = array();

        private $libraries = false;

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return self::API;
        }

        public function libraries()
        {
            if ( ! $this->libraries ) {
                require_once $this->sdk->path( 'ai/dependencies/autoload.php' );
                require_once __DIR__ . '/class-provider.php';
                require_once __DIR__ . '/class-openai.php';
                require_once __DIR__ . '/class-anthropic.php';
                require_once __DIR__ . '/class-gemini.php';
                require_once __DIR__ . '/class-compatible.php';
                require_once __DIR__ . '/class-stream.php';
                $this->libraries = true;
            }
        }

        public function providers()
        {
            $this->libraries();
            $list = array();

            foreach ( self::PROVIDERS as $id => $class ) {
                $provider = new $class( $this, '' );
                $list[]   = array( 'id' => $id, 'name' => $provider->name(), 'features' => $provider->features(), 'hasKey' => $this->keys()->has( $id ) );
            }

            return (array) apply_filters( 'wordplus_ai_providers', $list );
        }

        public function provider( $id, $key = null, $owner = '' )
        {
            $this->libraries();

            if ( ! isset( self::PROVIDERS[ $id ] ) && WordPlus_SDK_AI_Presets::has( $id ) ) {
                $store    = $this->endpoints_for( (string) $id, (string) $owner );
                $opened   = '' !== $store->owner() ? $this->keys()->own( (string) $id, (string) $owner ) : $this->keys()->get( (string) $id, (string) $owner );
                $own      = '' !== $opened && ( null === $key || (string) $key === $opened );
                $key      = null === $key ? $opened : (string) $key;
                $provider = new WordPlus_SDK_AI_Compatible( $this, (string) $key, (string) $id, null, $store );

                $provider->credentials( $own && method_exists( 'WordPlus_SDK', 'is_copy' ) && WordPlus_SDK::is_copy() ? 'own' : 'live' );

                return $provider;
            }

            $opened = $this->keys()->get( (string) $id, (string) $owner );
            $own    = '' !== $opened && ( null === $key || (string) $key === $opened );
            $key    = null === $key ? $opened : (string) $key;

            if ( isset( self::PROVIDERS[ $id ] ) ) {
                $class    = self::PROVIDERS[ $id ];
                $provider = new $class( $this, $key );

                $provider->credentials( $own && method_exists( 'WordPlus_SDK', 'is_copy' ) && WordPlus_SDK::is_copy() ? 'own' : 'live' );

                return $provider;
            }

            $other = apply_filters( 'wordplus_ai_provider', null, (string) $id, $key, $this );

            return $other instanceof WordPlus_SDK_AI_Provider ? $other : null;
        }

        public function endpoints( $owner = '' )
        {
            require_once __DIR__ . '/class-endpoints.php';

            if ( '' !== (string) $owner ) {
                if ( ! isset( $this->owned[ (string) $owner ] ) ) {
                    $this->owned[ (string) $owner ] = new WordPlus_SDK_AI_Endpoints( (string) $owner );
                }

                return $this->owned[ (string) $owner ];
            }

            if ( null === $this->endpoints ) {
                $this->endpoints = new WordPlus_SDK_AI_Endpoints();
            }

            return $this->endpoints;
        }

        public function endpoints_for( $id, $owner = '' )
        {
            $own = '' !== (string) $owner ? $this->endpoints( (string) $owner ) : null;

            return null !== $own && $own->saved( (string) $id ) ? $own : $this->endpoints();
        }

        public function forget_owner( $owner )
        {
            if ( '' === (string) $owner ) {
                return;
            }

            $this->keys()->forget_owner( (string) $owner );
            require_once __DIR__ . '/class-endpoints.php';
            WordPlus_SDK_AI_Endpoints::forget_owner( (string) $owner );
            unset( $this->owned[ (string) $owner ] );
        }

        public function logo( $id )
        {
            return in_array( (string) $id, self::LOGOS, true ) ? $this->sdk->url( 'ai/logos.svg' ) . '?ver=' . rawurlencode( (string) $this->sdk->version() ) . '#wplus-ai-' . $id : '';
        }

        public function presets()
        {
            require_once __DIR__ . '/class-presets.php';

            return WordPlus_SDK_AI_Presets::all();
        }

        public function offered()
        {
            return array_merge( array_keys( self::PROVIDERS ), array_keys( $this->presets() ) );
        }

        private function mcp_classes()
        {
            $this->libraries();
            require_once __DIR__ . '/class-mcp-address.php';
            require_once __DIR__ . '/class-mcp-sink.php';
            require_once __DIR__ . '/class-mcp.php';
            require_once __DIR__ . '/class-mcp-oauth.php';
        }

        public function mcp( $url, array $auth = array() )
        {
            $this->mcp_classes();

            return new WordPlus_SDK_AI_MCP( $this, $url, $auth );
        }

        public function mcp_oauth( $url, $owner, $network = '' )
        {
            $this->mcp_classes();

            return new WordPlus_SDK_AI_MCP_OAuth( $this, $url, $owner, $network );
        }

        public function mcp_address( $url, $network = '' )
        {
            $this->mcp_classes();

            return WordPlus_SDK_AI_MCP_Address::read( $url, $network );
        }

        public function shipped()
        {
            if ( null === $this->shipped ) {
                $this->shipped = WordPlus_SDK_AI_Catalogue::from_file( $this->sdk->path( 'ai/catalogue.json' ) );

                if ( null === $this->shipped ) {
                    $this->shipped = new WordPlus_SDK_AI_Catalogue( array( 'schema' => 1, 'updated' => '2000-01-01', 'providers' => array(), 'tools' => array(), 'images' => array(), 'imageTokens' => array() ) );
                }
            }

            return $this->shipped;
        }

        public function catalogue()
        {
            if ( null === $this->catalogue ) {
                $this->catalogue = WordPlus_SDK_AI_Catalogue::newest( $this->shipped(), $this->prices()->fetched() );
            }

            return $this->catalogue;
        }

        public function forget_catalogue()
        {
            $this->catalogue = null;
        }

        public function prices()
        {
            if ( null === $this->prices ) {
                $this->prices = new WordPlus_SDK_AI_Prices( $this );
            }

            return $this->prices;
        }

        public function own_prices()
        {
            $all = get_option( self::OWN_PRICES, array() );

            return is_array( $all ) ? $all : array();
        }

        public function own_price( $provider, $model )
        {
            $provider = strtolower( (string) $provider );
            $model    = (string) $model;
            $all      = '' === $provider || '' === $model ? array() : $this->own_prices();

            return isset( $all[ $provider ][ $model ] ) && is_array( $all[ $provider ][ $model ] ) ? $all[ $provider ][ $model ] : null;
        }

        public function set_own_price( $provider, $model, $prices )
        {
            $provider = strtolower( (string) $provider );
            $model    = trim( (string) $model );

            if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $provider ) || '' === $model || strlen( $model ) > 200 || preg_match( '/[\x00-\x1f<>"]/', $model ) ) {
                return new WP_Error( 'wordplus_ai_own_price', __( 'Not a provider and a model.', 'wordplus-sdk' ) );
            }

            $all = $this->own_prices();

            if ( null === $prices ) {
                unset( $all[ $provider ][ $model ] );
                if ( empty( $all[ $provider ] ) ) {
                    unset( $all[ $provider ] );
                }
                update_option( self::OWN_PRICES, $all, false );

                return null;
            }

            $kept = array();
            foreach ( array( 'input', 'output', 'cacheRead', 'cacheWrite' ) as $field ) {
                $value = isset( $prices[ $field ] ) && '' !== $prices[ $field ] ? $prices[ $field ] : 0;
                if ( ! is_numeric( $value ) || (float) $value < 0 || (float) $value > 100000 ) {
                    return new WP_Error( 'wordplus_ai_own_price', __( 'A price is a number from 0 to 100000 a million tokens.', 'wordplus-sdk' ) );
                }
                $kept[ $field ] = round( (float) $value, 6 );
            }
            foreach ( array( 'cacheRead', 'cacheWrite' ) as $field ) {
                if ( $kept[ $field ] <= 0 ) {
                    $kept[ $field ] = $kept['input'];
                }
            }
            $kept['set'] = time();

            if ( ! isset( $all[ $provider ] ) || ! is_array( $all[ $provider ] ) ) {
                $all[ $provider ] = array();
            }
            $all[ $provider ][ $model ] = $kept;
            update_option( self::OWN_PRICES, $all, false );

            return $kept;
        }

        public function cost( $meta, array $options = array() )
        {
            $given  = isset( $options['prices'] ) && is_array( $options['prices'] ) ? $options['prices'] : array();
            $manual = (float) ( isset( $given['input'] ) ? $given['input'] : 0 ) > 0 || (float) ( isset( $given['output'] ) ? $given['output'] : 0 ) > 0
                ? null
                : $this->own_price( is_array( $meta ) && isset( $meta['provider'] ) ? (string) $meta['provider'] : '', is_array( $meta ) && isset( $meta['model'] ) ? (string) $meta['model'] : '' );

            if ( null !== $manual ) {
                $prices = array_intersect_key( $manual, array_flip( array( 'input', 'output', 'cacheRead', 'cacheWrite' ) ) );
                $free   = $prices['input'] <= 0 && $prices['output'] <= 0;
                $cost   = ( new WordPlus_SDK_AI_Cost( $this->catalogue() ) )->cost( $meta, array_merge( $options, array( 'prices' => $free ? array() : $prices ) ) );

                if ( $free ) {
                    $cost = array_merge( $cost, array( 'inputCost' => 0.0, 'outputCost' => 0.0, 'cacheSavings' => 0.0, 'prices' => $prices ) );
                    $cost['totalCost'] = round( ( isset( $cost['imageCost'] ) ? (float) $cost['imageCost'] : 0.0 ) + ( isset( $cost['toolCost'] ) ? (float) $cost['toolCost'] : 0.0 ), 6 );
                }
                $cost['pricesFrom'] = 'yours';

                return $cost;
            }

            $listed = $this->listed_prices( $meta, $options );
            $cost   = ( new WordPlus_SDK_AI_Cost( $this->catalogue() ) )->cost( $meta, null === $listed || ! empty( $listed['free'] ) ? $options : array_merge( $options, array( 'prices' => $listed ) ) );

            if ( null !== $listed ) {
                if ( ! empty( $listed['free'] ) ) {
                    $cost = array_merge( $cost, array( 'inputCost' => 0.0, 'outputCost' => 0.0, 'toolCost' => 0.0, 'cacheSavings' => 0.0, 'totalCost' => 0.0 ) );
                }
                $cost['pricesFrom'] = 'listed';
            }

            return $cost;
        }

        private function listed_prices( $meta, array $options )
        {
            $own      = isset( $options['prices'] ) && is_array( $options['prices'] ) ? $options['prices'] : array();
            $provider = is_array( $meta ) && isset( $meta['provider'] ) ? (string) $meta['provider'] : '';
            $model    = is_array( $meta ) && isset( $meta['model'] ) ? (string) $meta['model'] : '';

            if ( (float) ( isset( $own['input'] ) ? $own['input'] : 0 ) > 0 || (float) ( isset( $own['output'] ) ? $own['output'] : 0 ) > 0 || isset( self::PROVIDERS[ $provider ] ) ) {
                return null;
            }

            require_once __DIR__ . '/class-presets.php';
            if ( ! WordPlus_SDK_AI_Presets::has( $provider ) || null !== $this->catalogue()->price( $provider, $model ) ) {
                return null;
            }

            $listed = $this->endpoints_for( $provider, isset( $options['owner'] ) ? (string) $options['owner'] : '' )->price( $provider, $model );
            if ( null === $listed ) {
                return null;
            }

            return array(
                'input'  => (float) $listed['input'],
                'output' => (float) $listed['output'],
                'free'   => (float) $listed['input'] <= 0 && (float) $listed['output'] <= 0,
            );
        }

        public function usage( $usage, $provider = '' )
        {
            return WordPlus_SDK_AI_Cost::usage( $usage, $provider );
        }

        public function totals( $costs )
        {
            return WordPlus_SDK_AI_Cost::totals( $costs );
        }

        public function transcription_cost( $model, array $usage = array(), $seconds = 0 )
        {
            $price = $this->catalogue()->transcription_price( $model );

            if ( null === $price ) {
                return null;
            }

            $input  = isset( $usage['input'] ) ? (int) $usage['input'] : 0;
            $output = isset( $usage['output'] ) ? (int) $usage['output'] : 0;

            if ( isset( $price['input'] ) && ( $input > 0 || $output > 0 ) ) {
                return round( ( $input * $price['input'] + $output * ( isset( $price['output'] ) ? $price['output'] : 0.0 ) ) / 1000000, 6 );
            }

            $length = isset( $usage['seconds'] ) && (float) $usage['seconds'] > 0 ? (float) $usage['seconds'] : (float) $seconds;

            if ( isset( $price['perMinute'] ) && $length > 0 ) {
                return round( $length / 60 * $price['perMinute'], 6 );
            }

            return null;
        }

        public function costs()
        {
            return new WordPlus_SDK_AI_Cost( $this->catalogue() );
        }

        public function keys()
        {
            if ( null === $this->keys ) {
                $this->keys = new WordPlus_SDK_AI_Keys();
            }

            return $this->keys;
        }

        public function stream( $answer, array $options = array() )
        {
            $this->libraries();

            return WordPlus_SDK_AI_Stream::pump( $answer, $options );
        }

        public function friendly( $message, $kind = '' )
        {
            return WordPlus_SDK_AI_Http::friendly( $message, $kind );
        }

        public function transient( $message )
        {
            return WordPlus_SDK_AI_Http::transient( $message );
        }

        public function retryable( $kind )
        {
            return WordPlus_SDK_AI_Http::retryable( $kind );
        }

        public function http( $base, array $headers = array(), $id = '' )
        {
            $this->libraries();

            return WordPlus_SDK_AI_Http::client( $base, $headers, $id );
        }
    }
}
