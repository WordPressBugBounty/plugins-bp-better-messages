<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_AI_Embeddings', false ) ) {

    class WordPlus_SDK_AI_Embeddings
    {
        const MODELS = array(
            'openai' => 'text-embedding-3-small',
            'gemini' => 'text-embedding-004',
        );

        const BATCH = 64;

        public static function providers()
        {
            return array_keys( self::MODELS );
        }

        public static function embed( array $texts, $provider, $key, $model = '' )
        {
            $provider = (string) $provider;
            $model    = '' !== (string) $model ? (string) $model : ( self::MODELS[ $provider ] ?? '' );
            $texts    = array_values( array_map( function ( $text ) {
                return mb_substr( trim( wp_strip_all_tags( (string) $text ) ), 0, 8000 );
            }, $texts ) );

            if ( '' === $model || '' === (string) $key ) {
                return new WP_Error( 'ai_embeddings_provider', __( 'Semantic search needs an OpenAI or Gemini key in the AI settings.', 'wordplus-sdk' ) );
            }

            if ( ! $texts ) {
                return array( 'vectors' => array(), 'usage' => array( 'inputTokens' => 0, 'outputTokens' => 0 ), 'model' => $model );
            }

            if ( ! class_exists( '\WordPlusSDK\GuzzleHttp\Client' ) && is_readable( dirname( __DIR__, 2 ) . '/ai/dependencies/autoload.php' ) ) {
                require_once dirname( __DIR__, 2 ) . '/ai/dependencies/autoload.php';
            }

            $vectors = array();
            $tokens  = 0;

            foreach ( array_chunk( $texts, self::BATCH ) as $batch ) {
                try {
                    if ( 'openai' === $provider ) {
                        $client = WordPlus_SDK_AI_HTTP::client( 'https://api.openai.com/v1/', array( 'Authorization' => 'Bearer ' . $key ), 'openai' );
                        $answer = json_decode( (string) $client->post( 'embeddings', array( 'json' => array( 'model' => $model, 'input' => $batch ) ) )->getBody(), true );
                        foreach ( (array) ( $answer['data'] ?? array() ) as $row ) {
                            $vectors[] = array_map( 'floatval', (array) ( $row['embedding'] ?? array() ) );
                        }
                        $tokens += (int) ( $answer['usage']['prompt_tokens'] ?? 0 );
                    } else {
                        $client  = WordPlus_SDK_AI_HTTP::client( 'https://generativelanguage.googleapis.com/v1beta/', array( 'x-goog-api-key' => $key ), 'gemini' );
                        $request = array_map( function ( $text ) use ( $model ) {
                            return array( 'model' => 'models/' . $model, 'content' => array( 'parts' => array( array( 'text' => $text ) ) ) );
                        }, $batch );
                        $answer  = json_decode( (string) $client->post( 'models/' . rawurlencode( $model ) . ':batchEmbedContents', array( 'json' => array( 'requests' => $request ) ) )->getBody(), true );
                        foreach ( (array) ( $answer['embeddings'] ?? array() ) as $row ) {
                            $vectors[] = array_map( 'floatval', (array) ( $row['values'] ?? array() ) );
                        }
                        $tokens += (int) ceil( array_sum( array_map( 'mb_strlen', $batch ) ) / 4 );
                    }
                } catch ( \Throwable $e ) {
                    return new WP_Error( 'ai_embeddings_failed', WordPlus_SDK_AI_HTTP::message( $e ) );
                }
            }

            if ( count( $vectors ) !== count( $texts ) ) {
                return new WP_Error( 'ai_embeddings_failed', __( 'The provider answered with fewer vectors than texts.', 'wordplus-sdk' ) );
            }

            return array( 'vectors' => $vectors, 'usage' => array( 'inputTokens' => $tokens, 'outputTokens' => 0 ), 'model' => $model );
        }

        public static function pack( array $vector )
        {
            return pack( 'g*', ...array_map( 'floatval', $vector ) );
        }

        public static function unpack( $bytes )
        {
            return '' === (string) $bytes ? array() : array_values( unpack( 'g*', (string) $bytes ) );
        }

        public static function cosine( array $a, array $b )
        {
            $n = count( $a );

            if ( ! $n || count( $b ) !== $n ) {
                return 0.0;
            }

            $dot = 0.0;
            $na  = 0.0;
            $nb  = 0.0;

            for ( $i = 0; $i < $n; $i++ ) {
                $dot += $a[ $i ] * $b[ $i ];
                $na  += $a[ $i ] * $a[ $i ];
                $nb  += $b[ $i ] * $b[ $i ];
            }

            return $na > 0 && $nb > 0 ? $dot / ( sqrt( $na ) * sqrt( $nb ) ) : 0.0;
        }
    }
}
