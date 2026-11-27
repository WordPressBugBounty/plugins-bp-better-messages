<?php

if( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'Better_Messages_AI_Provider_Factory' ) ) {
    class Better_Messages_AI_Provider_Factory
    {
        const PROVIDERS = array( 'openai', 'anthropic', 'gemini' );

        public static function create( $provider_id )
        {
            switch ( $provider_id ) {
                case 'openai':
                    return new Better_Messages_OpenAI_API();
                case 'anthropic':
                    return new Better_Messages_Anthropic_API();
                case 'gemini':
                    return new Better_Messages_Gemini_API();
                default:
                    if ( self::is_preset( $provider_id ) ) {
                        return new Better_Messages_Compatible_API( $provider_id );
                    }

                    return apply_filters( 'better_messages_ai_provider_create', null, $provider_id );
            }
        }

        public static function presets()
        {
            static $presets = null;

            if ( null === $presets ) {
                $ai      = Better_Messages_AI_Provider::ai();
                $presets = $ai && method_exists( $ai, 'api' ) && $ai->api() >= 3 && method_exists( $ai, 'presets' ) ? (array) $ai->presets() : array();
            }

            return $presets;
        }

        public static function is_preset( $provider_id )
        {
            return is_string( $provider_id ) && '' !== $provider_id && isset( self::presets()[ $provider_id ] ) && ! self::claimed( $provider_id );
        }

        private static function claimed( $provider_id )
        {
            static $claimed = array();

            if ( ! isset( $claimed[ $provider_id ] ) ) {
                $claimed[ $provider_id ] = null !== apply_filters( 'better_messages_ai_provider_create', null, $provider_id );
            }

            return $claimed[ $provider_id ];
        }

        public static function is_sdk( $provider_id )
        {
            return in_array( $provider_id, self::PROVIDERS, true ) || self::is_preset( $provider_id );
        }

        public static function own_endpoints()
        {
            $ai = Better_Messages_AI_Provider::ai();

            return $ai && method_exists( $ai, 'api' ) && $ai->api() >= 5;
        }

        public static function present_endpoint( $provider_id, $bot_id = 0 )
        {
            $ai = Better_Messages_AI_Provider::ai();

            if ( ! $ai || ! self::is_preset( $provider_id ) ) {
                return null;
            }

            $owner = $bot_id > 0 && self::own_endpoints() ? Better_Messages_AI_Provider::owner( $bot_id ) : '';
            $store = '' !== $owner ? $ai->endpoints_for( $provider_id, $owner ) : $ai->endpoints();
            $shown = $store->present( $provider_id );

            if ( ! is_array( $shown ) ) {
                return null;
            }

            $shown['own']     = '' !== $owner && '' !== $store->owner();
            $shown['canOwn']  = self::own_endpoints();
            $shown['logo']    = method_exists( $ai, 'logo' ) ? (string) $ai->logo( $provider_id ) : '';

            return $shown;
        }

        public static function get_providers_info()
        {
            $providers = [
                [
                    'id'       => 'openai',
                    'name'     => 'OpenAI',
                    'features' => [
                        'images', 'files', 'imagesGeneration', 'webSearch',
                        'fileSearch', 'audio', 'moderation', 'transcription',
                        'reasoningEffort', 'serviceTier', 'temperature', 'maxOutputTokens', 'tools'
                    ],
                    'hasGlobalKey' => self::has_key( 'openai' ),
                ],
                [
                    'id'       => 'anthropic',
                    'name'     => 'Anthropic',
                    'features' => [
                        'images', 'files', 'webSearch', 'temperature', 'maxOutputTokens',
                        'extendedThinking', 'tools'
                    ],
                    'hasGlobalKey' => self::has_key( 'anthropic' ),
                ],
                [
                    'id'       => 'gemini',
                    'name'     => 'Google Gemini',
                    'features' => [
                        'images', 'files', 'imagesGeneration', 'webSearch',
                        'extendedThinking', 'temperature', 'maxOutputTokens', 'tools'
                    ],
                    'hasGlobalKey' => self::has_key( 'gemini' ),
                ],
            ];

            $ai = Better_Messages_AI_Provider::ai();

            foreach ( self::presets() as $preset_id => $preset ) {
                if ( ! self::is_preset( $preset_id ) ) {
                    continue;
                }

                $providers[] = [
                    'id'           => (string) $preset_id,
                    'name'         => (string) $preset['name'],
                    'features'     => [ 'images', 'temperature', 'maxOutputTokens', 'tools' ],
                    'hasGlobalKey' => self::has_key( $preset_id ),
                    'compatible'   => true,
                    'group'        => (string) $preset['group'],
                    'address'      => (string) $preset['address'],
                    'keyRequired'  => 'required' === $preset['key'],
                    'list'         => (bool) $preset['list'],
                    'terms'        => (string) $preset['terms'],
                    'privacy'      => (string) $preset['privacy'],
                    'docs'         => (string) $preset['docs'],
                    'logo'         => $ai && method_exists( $ai, 'logo' ) ? (string) $ai->logo( $preset_id ) : '',
                ];
            }

            if ( $ai && method_exists( $ai, 'logo' ) ) {
                foreach ( $providers as $at => $provider ) {
                    if ( empty( $provider['logo'] ) && in_array( $provider['id'], array( 'openai', 'anthropic', 'gemini' ), true ) ) {
                        $providers[ $at ]['logo'] = (string) $ai->logo( $provider['id'] );
                    }
                }
            }

            return apply_filters( 'better_messages_ai_providers_info', $providers );
        }

        public static function get_global_api_key( $provider_id )
        {
            if ( self::is_sdk( $provider_id ) ) {
                $ai = Better_Messages_AI_Provider::ai();

                return $ai ? $ai->keys()->get( $provider_id ) : '';
            }

            return apply_filters( 'better_messages_ai_provider_global_key', '', $provider_id );
        }

        public static function has_key( $provider_id, $bot_id = 0 )
        {
            $ai  = Better_Messages_AI_Provider::ai();

            if ( $ai && self::is_preset( $provider_id ) ) {
                $sdk = $ai->provider( $provider_id, null, $bot_id > 0 ? Better_Messages_AI_Provider::owner( $bot_id ) : '' );

                if ( ! $sdk || ! method_exists( $sdk, 'endpoint' ) ) {
                    return false;
                }

                $endpoint = (array) $sdk->endpoint();

                if ( empty( $endpoint['base'] ) ) {
                    return false;
                }

                return 'required' !== self::presets()[ $provider_id ]['key'] || '' !== (string) $sdk->key();
            }

            $has = $ai ? $ai->keys()->has( $provider_id, Better_Messages_AI_Provider::key_owner( $bot_id, $provider_id ) ) : false;

            if ( ! $has && ! self::is_sdk( $provider_id ) ) {
                return '' !== (string) self::get_global_api_key( $provider_id );
            }

            return $has;
        }

        public static function present_keys( $bot_id = 0 )
        {
            $ai = Better_Messages_AI_Provider::ai();

            if ( ! $ai ) {
                return array();
            }

            $owner = $bot_id > 0 ? Better_Messages_AI_Provider::owner( $bot_id ) : '';
            $keys  = array();

            foreach ( array_merge( self::PROVIDERS, array_keys( self::presets() ) ) as $provider_id ) {
                if ( ! self::is_sdk( $provider_id ) ) {
                    continue;
                }

                $keys[ $provider_id ] = $ai->keys()->present( $provider_id, $owner );
            }

            return $keys;
        }
    }
}
