<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI_Presets' ) ) {
    final class WordPlus_SDK_AI_Presets
    {
        const CHECKED = '2026-11-17';

        const GROUPS = array( 'cloud', 'own', 'custom' );

        const DEFAULTS = array(
            'name'        => '',
            'group'       => 'cloud',
            'base'        => '',
            'address'     => 'fixed',
            'auth'        => 'bearer',
            'key'         => 'required',
            'list'        => true,
            'detect'      => '',
            'tool_choice' => true,
            'usage'       => true,
            'max'         => 'max_tokens',
            'vision'      => false,
            'terms'       => '',
            'privacy'     => '',
            'docs'        => '',
            'note'        => '',
        );

        const LIST = array(
            'openrouter'  => array(
                'name'    => 'OpenRouter',
                'base'    => 'https://openrouter.ai/api/v1/',
                'detect'  => 'openrouter',
                'terms'   => 'https://openrouter.ai/terms',
                'privacy' => 'https://openrouter.ai/privacy',
                'docs'    => 'https://openrouter.ai/docs/api-reference/overview',
            ),
            'mistral'     => array(
                'name'    => 'Mistral AI',
                'base'    => 'https://api.mistral.ai/v1/',
                'usage'   => false,
                'terms'   => 'https://legal.mistral.ai/terms',
                'privacy' => 'https://legal.mistral.ai/terms/privacy-policy',
                'docs'    => 'https://docs.mistral.ai/api/',
            ),
            'groq'        => array(
                'name'    => 'Groq',
                'base'    => 'https://api.groq.com/openai/v1/',
                'terms'   => 'https://groq.com/terms-of-use',
                'privacy' => 'https://groq.com/privacy-policy',
                'docs'    => 'https://console.groq.com/docs/openai',
            ),
            'deepseek'    => array(
                'name'    => 'DeepSeek',
                'base'    => 'https://api.deepseek.com/',
                'terms'   => 'https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html',
                'privacy' => 'https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html',
                'docs'    => 'https://api-docs.deepseek.com/api/create-chat-completion',
            ),
            'xai'         => array(
                'name'    => 'xAI',
                'base'    => 'https://api.x.ai/v1/',
                'terms'   => 'https://x.ai/legal/terms-of-service-enterprise',
                'privacy' => 'https://x.ai/legal/privacy-policy',
                'docs'    => 'https://docs.x.ai/docs/api-reference',
                'note'    => 'legacy',
            ),
            'azure'       => array(
                'name'    => 'Azure OpenAI',
                'base'    => '',
                'address' => 'resource',
                'auth'    => 'api-key',
                'list'    => false,
                'max'     => 'max_completion_tokens',
                'terms'   => 'https://www.microsoft.com/licensing/terms/productoffering/MicrosoftAzure',
                'privacy' => 'https://learn.microsoft.com/en-us/azure/foundry/responsible-ai/openai/data-privacy',
                'docs'    => 'https://learn.microsoft.com/en-us/azure/foundry/openai/api-version-lifecycle',
            ),
            'together'    => array(
                'name'    => 'Together AI',
                'base'    => 'https://api.together.ai/v1/',
                'terms'   => 'https://www.together.ai/terms-of-service',
                'privacy' => 'https://www.together.ai/privacy',
                'docs'    => 'https://docs.together.ai/docs/openai-api-compatibility',
            ),
            'fireworks'   => array(
                'name'    => 'Fireworks AI',
                'base'    => 'https://api.fireworks.ai/inference/v1/',
                'list'    => false,
                'usage'   => false,
                'terms'   => 'https://fireworks.ai/terms-of-service',
                'privacy' => 'https://fireworks.ai/privacy-policy',
                'docs'    => 'https://docs.fireworks.ai/tools-sdks/openai-compatibility',
            ),
            'cerebras'    => array(
                'name'    => 'Cerebras',
                'base'    => 'https://api.cerebras.ai/v1/',
                'terms'   => 'https://www.cerebras.ai/terms-of-service',
                'privacy' => 'https://www.cerebras.ai/privacy-policy',
                'docs'    => 'https://inference-docs.cerebras.ai/resources/openai',
            ),
            'huggingface' => array(
                'name'    => 'Hugging Face',
                'base'    => 'https://router.huggingface.co/v1/',
                'terms'   => 'https://huggingface.co/terms-of-service',
                'privacy' => 'https://huggingface.co/privacy',
                'docs'    => 'https://huggingface.co/docs/inference-providers/index',
            ),
            'ollama'      => array(
                'name'        => 'Ollama',
                'group'       => 'own',
                'base'        => 'http://localhost:11434/v1/',
                'address'     => 'url',
                'key'         => 'optional',
                'detect'      => 'ollama',
                'tool_choice' => false,
                'docs'        => 'https://docs.ollama.com/api/openai-compatibility',
            ),
            'lmstudio'    => array(
                'name'    => 'LM Studio',
                'group'   => 'own',
                'base'    => 'http://localhost:1234/v1/',
                'address' => 'url',
                'key'     => 'optional',
                'usage'   => false,
                'docs'    => 'https://lmstudio.ai/docs/developer/openai-compat',
            ),
            'vllm'        => array(
                'name'    => 'vLLM',
                'group'   => 'own',
                'base'    => 'http://localhost:8000/v1/',
                'address' => 'url',
                'key'     => 'optional',
                'docs'    => 'https://docs.vllm.ai/en/latest/serving/online_serving/openai_compatible_server/',
            ),
            'localai'     => array(
                'name'    => 'LocalAI',
                'group'   => 'own',
                'base'    => 'http://localhost:8080/v1/',
                'address' => 'url',
                'key'     => 'optional',
                'usage'   => false,
                'docs'    => 'https://localai.io/docs/features/openai-functions/',
            ),
            'custom'      => array(
                'name'    => '',
                'group'   => 'custom',
                'base'    => '',
                'address' => 'url',
                'key'     => 'optional',
                'usage'   => false,
            ),
        );

        public static function has( $id )
        {
            return is_string( $id ) && isset( self::LIST[ $id ] );
        }

        public static function get( $id )
        {
            if ( ! self::has( $id ) ) {
                return null;
            }

            $preset       = array_merge( self::DEFAULTS, self::LIST[ $id ] );
            $preset['id'] = (string) $id;

            if ( '' === $preset['name'] ) {
                $preset['name'] = _x( 'Another OpenAI-compatible service', 'AI provider', 'wordplus-sdk' );
            }

            return $preset;
        }

        public static function all()
        {
            $all = array();

            foreach ( self::GROUPS as $group ) {
                foreach ( array_keys( self::LIST ) as $id ) {
                    $preset = self::get( $id );
                    if ( $group === $preset['group'] ) {
                        $all[ $id ] = $preset;
                    }
                }
            }

            return $all;
        }

        public static function base( array $preset, $typed = '' )
        {
            $typed = trim( (string) $typed );

            if ( 'fixed' === $preset['address'] ) {
                return (string) $preset['base'];
            }

            if ( '' === $typed ) {
                return 'resource' === $preset['address'] ? '' : (string) $preset['base'];
            }

            if ( 'resource' === $preset['address'] ) {
                $parts = wp_parse_url( $typed );

                return is_array( $parts ) && ! empty( $parts['host'] ) ? 'https://' . strtolower( (string) $parts['host'] ) . '/openai/v1/' : '';
            }

            return rtrim( $typed, '/' ) . '/';
        }

        public static function azure_host( $host )
        {
            return 1 === preg_match( '/^[a-z0-9][a-z0-9-]{0,62}\.(openai\.azure\.com|services\.ai\.azure\.com|cognitiveservices\.azure\.com)$/', strtolower( (string) $host ) );
        }
    }
}
