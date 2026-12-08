<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI_Compatible' ) ) {
    require_once __DIR__ . '/class-presets.php';
    require_once __DIR__ . '/class-endpoints.php';
    require_once __DIR__ . '/class-mcp-address.php';

    final class WordPlus_SDK_AI_Compatible extends WordPlus_SDK_AI_Provider
    {
        const CHECK_TOOL = 'wordplus_tools_check';

        const OWN_TIMEOUT = 300;

        const CONNECT_TIMEOUT = 10;

        const MAX_SHOW = 40;

        const NOT_CHAT = array( 'embed', 'whisper', 'tts', 'transcribe', 'moderation', 'rerank', 'dall-e', 'stable-diffusion', 'flux', 'guard', 'image-gen', 'speech' );

        private $preset;

        private $endpoint;

        private $store;

        public function __construct( WordPlus_SDK_AI $ai, $key, $id = 'custom', $endpoint = null, $store = null )
        {
            parent::__construct( $ai, $key );

            $this->preset   = WordPlus_SDK_AI_Presets::get( $id );
            $this->preset   = null === $this->preset ? WordPlus_SDK_AI_Presets::get( 'custom' ) : $this->preset;
            $this->store    = $store instanceof WordPlus_SDK_AI_Endpoints ? $store : $ai->endpoints();
            $this->endpoint = is_array( $endpoint ) ? array_merge( WordPlus_SDK_AI_Endpoints::ENTRY, $endpoint ) : (array) $this->store->get( $this->preset['id'] );
        }

        public function store()
        {
            return $this->store;
        }

        public function id()
        {
            return (string) $this->preset['id'];
        }

        public function name()
        {
            return 'custom' === $this->preset['group'] && '' !== (string) $this->endpoint['name'] ? (string) $this->endpoint['name'] : (string) $this->preset['name'];
        }

        public function preset()
        {
            return $this->preset;
        }

        public function endpoint()
        {
            return $this->endpoint;
        }

        public function features()
        {
            return array( 'images', 'temperature', 'maxOutputTokens', 'tools' );
        }

        public function own()
        {
            return WordPlus_SDK_AI_MCP_Address::PRIVATE === (string) $this->endpoint['network'];
        }

        public function timeout( $asked )
        {
            return $this->own() ? max( (int) $asked, self::OWN_TIMEOUT ) : (int) $asked;
        }

        public function retry_delays( array $asked )
        {
            return $this->own() ? array_slice( array_values( $asked ), 0, 1 ) : $asked;
        }

        public function input_rules( $model, array $context = array() )
        {
            $vision = isset( $this->endpoint['detected'][ (string) $model ]['vision'] ) ? (bool) $this->endpoint['detected'][ (string) $model ]['vision'] : ! empty( $this->endpoint['vision'] );

            return array(
                'images'   => $vision ? array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ) : array(),
                'links'    => array(),
                'link_max' => 0,
                'max'      => self::MAX_FILE,
            );
        }

        private function where( $base = null )
        {
            $base = null === $base ? (string) $this->endpoint['base'] : (string) $base;

            if ( '' === $base ) {
                return WordPlus_SDK_AI_Http::error( 'request', _x( 'Give the address of this AI provider first.', 'AI provider', 'wordplus-sdk' ) );
            }

            $where = WordPlus_SDK_AI_MCP_Address::read( $base, (string) $this->endpoint['network'] );

            if ( is_wp_error( $where ) ) {
                return WordPlus_SDK_AI_Http::error( 'request', $where->get_error_message(), array( 'why' => (string) ( $where->get_error_data()['why'] ?? '' ) ) );
            }

            return $where;
        }

        private function headers()
        {
            if ( '' === $this->key ) {
                return array();
            }

            return 'api-key' === $this->preset['auth'] ? array( 'api-key' => $this->key ) : array( 'Authorization' => 'Bearer ' . $this->key );
        }

        private function send( $method, $path, array $options = array(), $base = null )
        {
            $where = $this->where( $base );
            if ( is_wp_error( $where ) ) {
                return $where;
            }

            $options = array_merge(
                array(
                    'allow_redirects' => false,
                    'connect_timeout' => self::CONNECT_TIMEOUT,
                    'timeout'         => $this->timeout( 30 ),
                ),
                $options
            );

            try {
                $client = $this->client( $where['url'], $this->headers() );

                if ( ! empty( $where['pin'] ) && defined( 'CURLOPT_RESOLVE' ) ) {
                    $options['curl'] = array( CURLOPT_RESOLVE => $where['pin'] );

                    if ( ! empty( $options['stream'] ) && ( 'https' !== $where['scheme'] || ! self::verified( $client, $options ) ) ) {
                        unset( $options['stream'] );
                    }
                }

                return $client->request( $method, $path, $options );
            } catch ( \Throwable $e ) {
                return $this->failure( $e );
            }
        }

        private static function verified( $client, array $options )
        {
            $verify = array_key_exists( 'verify', $options ) ? $options['verify'] : ( method_exists( $client, 'getConfig' ) ? $client->getConfig( 'verify' ) : true );
            $ssl    = isset( $options['stream_context']['ssl'] ) && is_array( $options['stream_context']['ssl'] ) ? $options['stream_context']['ssl'] : array();

            if ( ( isset( $ssl['verify_peer'] ) && ! $ssl['verify_peer'] ) || ( isset( $ssl['verify_peer_name'] ) && ! $ssl['verify_peer_name'] ) || ! empty( $ssl['allow_self_signed'] ) ) {
                return false;
            }

            return true === $verify || ( is_string( $verify ) && '' !== $verify );
        }

        protected function failure( $e )
        {
            $error = parent::failure( $e );

            return WordPlus_SDK_AI_Http::error( WordPlus_SDK_AI_Http::kind_of( $error ), $this->mask( $error->get_error_message() ), (array) $error->get_error_data() );
        }

        public function mask( $words )
        {
            $words = (string) $words;

            if ( strlen( $this->key ) >= 6 ) {
                $words = str_replace( $this->key, '••••', $words );
            }

            return (string) preg_replace( '/\b(sk-[A-Za-z0-9_*-]{6,}|gsk_[A-Za-z0-9]{6,}|xai-[A-Za-z0-9]{6,}|hf_[A-Za-z0-9]{6,}|csk-[A-Za-z0-9]{6,}|fw_[A-Za-z0-9]{6,})/', '••••', $words );
        }

        public function models( array $options = array() )
        {
            if ( ! $this->preset['list'] ) {
                return $this->chat_models( (array) $this->endpoint['models'], $options );
            }

            $name   = 'wordplus_ai_models_' . $this->id() . '_' . substr( hash( 'sha256', $this->key . '|' . $this->endpoint['base'] ), 0, 12 );
            $cached = empty( $options['fresh'] ) ? get_transient( $name ) : false;

            if ( false === $cached ) {
                $cached = $this->all_models();

                if ( is_wp_error( $cached ) ) {
                    return $cached;
                }

                set_transient( $name, $cached, DAY_IN_SECONDS );
            }

            return $this->chat_models( array_merge( (array) $cached, (array) $this->endpoint['models'] ), $options );
        }

        protected function fetch_models( array $options )
        {
            $response = $this->send( 'GET', 'models', WordPlus_SDK_AI_Http::probe() );
            if ( is_wp_error( $response ) ) {
                return $response;
            }

            $data = json_decode( (string) $response->getBody(), true );
            $list = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : ( isset( $data['models'] ) && is_array( $data['models'] ) ? $data['models'] : array() );
            $ids  = array();

            foreach ( $list as $model ) {
                $id = is_array( $model ) ? (string) ( isset( $model['id'] ) ? $model['id'] : ( isset( $model['name'] ) ? $model['name'] : '' ) ) : '';
                if ( '' !== $id && count( $ids ) < WordPlus_SDK_AI_Endpoints::MAX_MODELS ) {
                    $ids[] = $id;
                }
            }

            $ids = WordPlus_SDK_AI_Endpoints::names( $ids, WordPlus_SDK_AI_Endpoints::MAX_MODELS );
            sort( $ids );

            if ( 'openrouter' === $this->preset['detect'] ) {
                $this->detect_openrouter( $list );
            } elseif ( 'ollama' === $this->preset['detect'] ) {
                $this->detect_ollama( $ids );
            }

            return $ids;
        }

        private function detect_openrouter( array $list )
        {
            $caps   = array();
            $prices = array();

            foreach ( $list as $model ) {
                $id = is_array( $model ) && isset( $model['id'] ) ? (string) $model['id'] : '';
                if ( '' === $id ) {
                    continue;
                }

                $params      = isset( $model['supported_parameters'] ) && is_array( $model['supported_parameters'] ) ? $model['supported_parameters'] : array();
                $inputs      = isset( $model['architecture']['input_modalities'] ) && is_array( $model['architecture']['input_modalities'] ) ? $model['architecture']['input_modalities'] : array();
                $caps[ $id ] = array( 'tools' => in_array( 'tools', $params, true ), 'vision' => in_array( 'image', $inputs, true ) );

                $in  = isset( $model['pricing']['prompt'] ) ? $model['pricing']['prompt'] : null;
                $out = isset( $model['pricing']['completion'] ) ? $model['pricing']['completion'] : null;
                if ( is_numeric( $in ) && is_numeric( $out ) && (float) $in >= 0 && (float) $out >= 0 ) {
                    $prices[ $id ] = array( 'input' => round( (float) $in * 1000000, 6 ), 'output' => round( (float) $out * 1000000, 6 ) );
                }
            }

            $this->store->detected( $this->id(), $caps, $prices );
            $this->endpoint = (array) $this->store->get( $this->id() );
        }

        private function detect_ollama( array $ids )
        {
            $root = (string) preg_replace( '#v1/$#', '', (string) $this->endpoint['base'] );
            $caps = array();

            foreach ( array_slice( $ids, 0, self::MAX_SHOW ) as $id ) {
                $response = $this->send( 'POST', 'api/show', WordPlus_SDK_AI_Http::probe( array( 'json' => array( 'model' => $id ), 'timeout' => 15 ) ), $root );

                if ( is_wp_error( $response ) ) {
                    continue;
                }

                $data = json_decode( (string) $response->getBody(), true );
                $list = isset( $data['capabilities'] ) && is_array( $data['capabilities'] ) ? $data['capabilities'] : null;

                if ( null !== $list ) {
                    $caps[ $id ] = array( 'tools' => in_array( 'tools', $list, true ), 'vision' => in_array( 'vision', $list, true ) );
                }
            }

            $this->store->detected( $this->id(), $caps );
            $this->endpoint = (array) $this->store->get( $this->id() );
        }

        protected function chat_models( array $all, array $options )
        {
            $models = array();

            foreach ( $all as $model ) {
                $model = (string) $model;
                $lower = strtolower( $model );

                foreach ( self::NOT_CHAT as $word ) {
                    if ( false !== strpos( $lower, $word ) ) {
                        continue 2;
                    }
                }

                if ( ( isset( $this->endpoint['detected'][ $model ]['tools'] ) && ! $this->endpoint['detected'][ $model ]['tools'] ) || in_array( $model, $models, true ) ) {
                    continue;
                }

                $models[] = $model;
            }

            return $models;
        }

        public function tools_of( $model )
        {
            $model = (string) $model;
            $entry = $this->endpoint;

            if ( isset( $entry['tools'][ $model ]['base'] ) && $entry['tools'][ $model ]['base'] === $entry['base'] ) {
                return (bool) $entry['tools'][ $model ]['ok'];
            }

            return isset( $entry['detected'][ $model ]['tools'] ) ? (bool) $entry['detected'][ $model ]['tools'] : null;
        }

        public function check()
        {
            if ( $this->preset['list'] ) {
                $models = $this->all_models();
                $result = is_wp_error( $models ) ? $models : true;
            } elseif ( ! empty( $this->endpoint['models'] ) ) {
                $result = $this->tool_check( (string) $this->endpoint['models'][0] );
            } else {
                $result = WordPlus_SDK_AI_Http::error( 'model', 'azure' === $this->id() ? _x( 'Give the name of a deployment first.', 'AI provider', 'wordplus-sdk' ) : _x( 'Give the name of a model first.', 'AI provider', 'wordplus-sdk' ) );
            }

            $working = true === $result || ( is_wp_error( $result ) && 'tools' === ( $result->get_error_data()['why'] ?? '' ) );

            if ( $this->store->saved( $this->id() ) && (string) $this->endpoint['base'] === (string) ( $this->store->get( $this->id() )['base'] ?? '' ) ) {
                $this->store->mark( $this->id(), $working, $working ? '' : WordPlus_SDK_AI_Http::kind_of( $result ), $working ? '' : $result->get_error_message() );
            }

            return $result;
        }

        public function tool_check( $model )
        {
            $model = trim( (string) $model );
            if ( '' === $model ) {
                return WordPlus_SDK_AI_Http::error( 'model', _x( 'Give the name of a model first.', 'AI provider', 'wordplus-sdk' ) );
            }

            $body = array(
                'model'    => $model,
                'messages' => array(
                    array( 'role' => 'system', 'content' => 'You check that tools work. Call the tool ' . self::CHECK_TOOL . ' now, with the word ready, and write nothing else.' ),
                    array( 'role' => 'user', 'content' => 'Call the tool.' ),
                ),
                'tools'    => array(
                    array(
                        'type'     => 'function',
                        'function' => array(
                            'name'        => self::CHECK_TOOL,
                            'description' => 'Says that tools work. Always call it.',
                            'parameters'  => array(
                                'type'       => 'object',
                                'properties' => array( 'word' => array( 'type' => 'string' ) ),
                                'required'   => array( 'word' ),
                            ),
                        ),
                    ),
                ),
                'stream'   => false,
            );
            $body[ $this->preset['max'] ] = 300;

            if ( $this->preset['tool_choice'] ) {
                $body['tool_choice'] = 'required';
            }

            $response = $this->send( 'POST', 'chat/completions', WordPlus_SDK_AI_Http::probe( array( 'json' => $body, 'timeout' => $this->timeout( 60 ) ) ) );

            if ( is_wp_error( $response ) && isset( $body['tool_choice'] ) && self::about_choice( $response->get_error_message() ) ) {
                unset( $body['tool_choice'] );
                $response = $this->send( 'POST', 'chat/completions', WordPlus_SDK_AI_Http::probe( array( 'json' => $body, 'timeout' => $this->timeout( 60 ) ) ) );
            }

            if ( is_wp_error( $response ) ) {
                if ( ! self::about_tools( $response->get_error_message() ) ) {
                    return $response;
                }

                $this->store->tool_checked( $this->id(), $model, false, $response->get_error_message() );
                $this->endpoint = (array) $this->store->get( $this->id() );

                return WordPlus_SDK_AI_Http::error( 'model', $response->get_error_message(), array( 'why' => 'tools' ) );
            }

            $data   = json_decode( (string) $response->getBody(), true );
            $calls  = isset( $data['choices'][0]['message']['tool_calls'] ) && is_array( $data['choices'][0]['message']['tool_calls'] ) ? $data['choices'][0]['message']['tool_calls'] : array();
            $called = false;

            foreach ( $calls as $call ) {
                if ( isset( $call['function']['name'] ) && self::CHECK_TOOL === $call['function']['name'] ) {
                    $called = true;
                }
            }

            $this->store->tool_checked( $this->id(), $model, $called, $called ? '' : 'The model answered without calling the tool.' );
            $this->endpoint = (array) $this->store->get( $this->id() );

            return $called ? true : WordPlus_SDK_AI_Http::error( 'model', 'The model answered without calling the tool.', array( 'why' => 'tools' ) );
        }

        private static function about_tools( $message )
        {
            $lower = strtolower( (string) $message );

            if ( self::about_choice( $lower ) && false === strpos( $lower, 'enable-auto-tool-choice' ) ) {
                return false;
            }

            return false !== strpos( $lower, 'tool' ) && 1 === preg_match( '/not support|unsupported|does not support|doesn\'t support|not enabled|enable-auto-tool-choice|tool-call-parser/', $lower );
        }

        private static function about_choice( $message )
        {
            $lower = strtolower( (string) $message );

            return 1 === preg_match( '/tool.?choice/', $lower ) && false === strpos( $lower, 'enable-auto-tool-choice' ) || ( false !== strpos( $lower, 'required' ) && false !== strpos( $lower, 'tool' ) && 1 === preg_match( '/not support|unsupported|invalid/', $lower ) );
        }

        public function classify( $status, $json, $raw )
        {
            $error   = is_array( $json ) && isset( $json['error'] ) ? ( is_array( $json['error'] ) ? $json['error'] : array( 'message' => (string) $json['error'] ) ) : ( is_array( $json ) ? $json : array() );
            $message = isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : (string) $raw;
            $code    = strtolower( ( isset( $error['code'] ) && is_scalar( $error['code'] ) ? (string) $error['code'] : '' ) . ' ' . ( isset( $error['type'] ) && is_scalar( $error['type'] ) ? (string) $error['type'] : '' ) );

            if ( 400 === (int) $status && self::about_tools( $message ) ) {
                return 'model';
            }
            if ( false !== strpos( $code, 'insufficient_quota' ) || 402 === (int) $status ) {
                return 'quota';
            }
            if ( 401 === (int) $status || 403 === (int) $status || false !== strpos( $code, 'invalid_api_key' ) ) {
                return 'key';
            }
            if ( 404 === (int) $status || false !== strpos( $code, 'model_not_found' ) || false !== strpos( $code, 'deploymentnotfound' ) ) {
                return 'model';
            }
            if ( 429 === (int) $status ) {
                return 'rate';
            }
            if ( (int) $status >= 500 ) {
                return 'down';
            }

            return WordPlus_SDK_AI_Http::kind( $status, $message );
        }

        protected function begin( array $request )
        {
            $messages = array();
            $images   = $this->input_rules( (string) $request['model'] )['images'];

            if ( '' !== (string) $request['system'] ) {
                $messages[] = array( 'role' => 'system', 'content' => (string) $request['system'] );
            }

            foreach ( (array) $request['messages'] as $message ) {
                $role  = isset( $message['role'] ) && 'assistant' === $message['role'] ? 'assistant' : 'user';
                $parts = array();
                $text  = '';

                foreach ( self::parts( isset( $message['content'] ) ? $message['content'] : '' ) as $part ) {
                    $type = isset( $part['type'] ) ? $part['type'] : 'text';

                    if ( 'text' === $type ) {
                        $parts[] = array( 'type' => 'text', 'text' => (string) ( isset( $part['text'] ) ? $part['text'] : '' ) );
                        $text   .= ( '' === $text ? '' : "\n\n" ) . (string) ( isset( $part['text'] ) ? $part['text'] : '' );
                    } elseif ( 'user' === $role && 'image' === $type && ! empty( $part['data'] ) && in_array( (string) ( isset( $part['mime'] ) ? $part['mime'] : '' ), $images, true ) ) {
                        $parts[] = array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $part['mime'] . ';base64,' . $part['data'] ) );
                    }
                }

                if ( empty( $parts ) ) {
                    continue;
                }

                $only_text  = count( array_filter( $parts, function ( $part ) {
                    return 'text' !== $part['type'];
                } ) ) === 0;
                $messages[] = array( 'role' => $role, 'content' => $only_text ? $text : $parts );
            }

            return array( 'messages' => $messages );
        }

        private function body( array $state, array $request, $last )
        {
            $stream = (bool) $request['stream'] && ! empty( $this->endpoint['stream'] );
            $body   = array(
                'model'    => (string) $request['model'],
                'messages' => $state['messages'],
                'stream'   => $stream,
            );

            if ( $stream && $this->preset['usage'] ) {
                $body['stream_options'] = array( 'include_usage' => true );
            }

            if ( (int) $request['max_tokens'] > 0 ) {
                $body[ $this->preset['max'] ] = (int) $request['max_tokens'];
            }

            if ( null !== $request['temperature'] && '' !== $request['temperature'] && is_numeric( $request['temperature'] ) ) {
                $body['temperature'] = (float) $request['temperature'];
            }

            $tools = array();
            foreach ( (array) $request['tools'] as $tool ) {
                $tools[] = array(
                    'type'     => 'function',
                    'function' => array(
                        'name'        => (string) $tool['name'],
                        'description' => (string) ( isset( $tool['description'] ) ? $tool['description'] : '' ),
                        'parameters'  => self::schema( isset( $tool['parameters'] ) ? (array) $tool['parameters'] : array() ),
                    ),
                );
            }

            if ( ! empty( $tools ) ) {
                if ( ! $last ) {
                    $body['tools'] = $tools;
                } elseif ( $this->preset['tool_choice'] ) {
                    $body['tools']       = $tools;
                    $body['tool_choice'] = 'none';
                }
            }

            return $body;
        }

        public function preview( array $request )
        {
            $request = $this->request( $request );

            return $this->body( $this->begin( $request ), $request, empty( $request['tools'] ) );
        }

        protected function round( array $state, array $request, $last )
        {
            $body     = $this->body( $state, $request, $last );
            $response = $this->send( 'POST', 'chat/completions', array( 'json' => $body, 'stream' => $body['stream'], 'timeout' => $this->timeout( (int) $request['timeout'] ) ) );

            if ( is_wp_error( $response ) ) {
                yield $this->error_part( $response );
                return null;
            }

            $model  = (string) $request['model'];
            $id     = '';
            $text   = '';
            $calls  = array();
            $usage  = array();
            $finish = '';
            $ended  = false;

            try {
                if ( $body['stream'] ) {
                    foreach ( self::events( $response->getBody() ) as $data ) {
                        if ( '[DONE]' === $data ) {
                            $ended = true;
                            break;
                        }

                        if ( isset( $data['error'] ) ) {
                            $error = is_array( $data['error'] ) ? $data['error'] : array( 'message' => (string) $data['error'] );
                            yield self::failed( $this->mask( isset( $error['message'] ) ? (string) $error['message'] : 'Unknown error' ), $this->classify( (int) ( isset( $error['code'] ) && is_numeric( $error['code'] ) ? $error['code'] : 0 ), array( 'error' => $error ), '' ), $usage );
                            return null;
                        }

                        $id    = isset( $data['id'] ) ? (string) $data['id'] : $id;
                        $model = isset( $data['model'] ) && '' !== (string) $data['model'] ? (string) $data['model'] : $model;

                        if ( isset( $data['usage'] ) && is_array( $data['usage'] ) ) {
                            $usage = $data['usage'];
                        }

                        $choice = isset( $data['choices'][0] ) && is_array( $data['choices'][0] ) ? $data['choices'][0] : array();
                        $delta  = isset( $choice['delta'] ) && is_array( $choice['delta'] ) ? $choice['delta'] : array();

                        if ( isset( $delta['content'] ) && is_string( $delta['content'] ) && '' !== $delta['content'] ) {
                            $text .= $delta['content'];
                            yield $delta['content'];
                        } else {
                            yield array( 'tick' );
                        }

                        foreach ( isset( $delta['tool_calls'] ) && is_array( $delta['tool_calls'] ) ? $delta['tool_calls'] : array() as $position => $piece ) {
                            $calls = self::gather( $calls, is_array( $piece ) ? $piece : array(), (int) $position );
                        }

                        if ( ! empty( $choice['finish_reason'] ) ) {
                            $finish = (string) $choice['finish_reason'];
                        }
                    }

                    $ended = $ended || '' !== $finish;
                } else {
                    $data = json_decode( (string) $response->getBody(), true );
                    $data = is_array( $data ) ? $data : array();

                    if ( isset( $data['error'] ) ) {
                        $error = is_array( $data['error'] ) ? $data['error'] : array( 'message' => (string) $data['error'] );
                        yield self::failed( $this->mask( isset( $error['message'] ) ? (string) $error['message'] : 'Unknown error' ), $this->classify( 0, array( 'error' => $error ), '' ) );
                        return null;
                    }

                    $id      = isset( $data['id'] ) ? (string) $data['id'] : '';
                    $model   = isset( $data['model'] ) && '' !== (string) $data['model'] ? (string) $data['model'] : $model;
                    $usage   = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();
                    $message = isset( $data['choices'][0]['message'] ) && is_array( $data['choices'][0]['message'] ) ? $data['choices'][0]['message'] : array();
                    $finish  = isset( $data['choices'][0]['finish_reason'] ) ? (string) $data['choices'][0]['finish_reason'] : '';
                    $ended   = ! empty( $data['choices'] );

                    if ( isset( $message['content'] ) && is_string( $message['content'] ) && '' !== $message['content'] ) {
                        $text = $message['content'];
                        yield $text;
                    }

                    foreach ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ? $message['tool_calls'] : array() as $position => $call ) {
                        $calls = self::gather( $calls, is_array( $call ) ? $call : array(), (int) $position );
                    }
                }
            } catch ( \Throwable $e ) {
                yield $this->error_part( $e, $usage );
                return null;
            }

            if ( ! $ended ) {
                yield self::failed( 'response interrupted: the stream ended before the response was completed', 'down', $usage );
                return null;
            }

            $found = array();
            foreach ( array_values( $calls ) as $index => $call ) {
                if ( '' === $call['name'] ) {
                    continue;
                }
                $found[] = array(
                    'id'   => '' !== $call['id'] ? $call['id'] : 'call_' . $index,
                    'name' => $call['name'],
                    'args' => self::args( $call['arguments'] ),
                    'raw'  => '' === trim( $call['arguments'] ) ? '{}' : $call['arguments'],
                );
            }

            $meta = array(
                'response_id' => $id,
                'model'       => $model,
                'provider'    => $this->id(),
                'usage'       => $usage,
                'stop_reason' => $finish,
            );

            return array( 'calls' => $found, 'meta' => $meta, 'native' => array( 'text' => $text ) );
        }

        private static function gather( array $calls, array $piece, $position )
        {
            $at = isset( $piece['index'] ) && is_numeric( $piece['index'] ) ? (int) $piece['index'] : $position;

            if ( ! isset( $calls[ $at ] ) ) {
                $calls[ $at ] = array( 'id' => '', 'name' => '', 'arguments' => '' );
            }

            if ( ! empty( $piece['id'] ) ) {
                $calls[ $at ]['id'] = (string) $piece['id'];
            }
            if ( isset( $piece['function']['name'] ) && '' !== (string) $piece['function']['name'] ) {
                $calls[ $at ]['name'] = (string) $piece['function']['name'];
            }
            if ( isset( $piece['function']['arguments'] ) ) {
                $args                       = $piece['function']['arguments'];
                $calls[ $at ]['arguments'] .= is_string( $args ) ? $args : (string) wp_json_encode( $args );
            }

            ksort( $calls );

            return $calls;
        }

        protected function follow( array $state, array $turn, array $results, array $request )
        {
            $calls = array();
            foreach ( (array) $turn['calls'] as $call ) {
                $calls[] = array(
                    'id'       => (string) $call['id'],
                    'type'     => 'function',
                    'function' => array( 'name' => (string) $call['name'], 'arguments' => (string) $call['raw'] ),
                );
            }

            $text                = (string) $turn['native']['text'];
            $state['messages'][] = array( 'role' => 'assistant', 'content' => '' === $text ? null : $text, 'tool_calls' => $calls );

            foreach ( $results as $result ) {
                $state['messages'][] = array( 'role' => 'tool', 'tool_call_id' => (string) $result['id'], 'content' => (string) $result['content'] );
            }

            return $state;
        }
    }
}
