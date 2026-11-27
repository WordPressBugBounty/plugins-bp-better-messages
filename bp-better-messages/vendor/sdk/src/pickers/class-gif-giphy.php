<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Gif_Giphy' ) ) {
    class WordPlus_SDK_Gif_Giphy extends WordPlus_SDK_Gif_Provider
    {
        public $content_rating = 'g';
        public $lang           = 'en';

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new WordPlus_SDK_Gif_Giphy();
            }

            return $instance;
        }

        public function __construct()
        {
            $settings = WordPlus_SDK::instance()->pickers()->settings();

            $this->api_key        = isset( $settings['giphyApiKey'] )        ? $settings['giphyApiKey']        : '';
            $this->content_rating = isset( $settings['giphyContentRating'] ) ? $settings['giphyContentRating'] : 'g';
            $this->lang           = isset( $settings['giphyLanguage'] )      ? $settings['giphyLanguage']      : 'en';
        }

        public function get_provider_id()
        {
            return 'giphy';
        }

        public function get_provider_name()
        {
            return 'GIPHY';
        }

        public function get_supported_features()
        {
            return array( 'trending', 'search', 'rating', 'language' );
        }

        public function get_trending( $user_id, $page = 1 )
        {
            $page      = max( 1, intval( $page ) );
            $cache_key = 'wplus_gifs_giphy_trending_' . $page . '_' . sanitize_key( $this->content_rating );

            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) && ! empty( $cached['gifs'] ) ) {
                return $cached;
            }

            $random_id = $this->get_random_id( $user_id );
            $offset    = $page <= 1 ? 0 : ( $page * 20 ) - 20;

            $endpoint = self::with_query( array(
                'api_key'   => $this->api_key,
                'limit'     => 20,
                'rating'    => $this->content_rating,
                'random_id' => $random_id,
                'offset'    => $offset,
            ), 'https://api.giphy.com/v1/gifs/trending' );

            $result = $this->fetch_and_format( $endpoint );

            if ( ! empty( $result['gifs'] ) ) {
                set_transient( $cache_key, $result, 30 * MINUTE_IN_SECONDS );
            }

            return $result;
        }

        public function search( $user_id, $query, $page = 1 )
        {
            $page      = max( 1, intval( $page ) );
            $cache_key = 'wplus_gifs_giphy_search_' . md5( $query . '|' . $this->content_rating . '|' . $this->lang ) . '_' . $page;

            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) && ! empty( $cached['gifs'] ) ) {
                return $cached;
            }

            $random_id = $this->get_random_id( $user_id );
            $offset    = $page <= 1 ? 0 : ( $page * 20 ) - 20;

            $endpoint = self::with_query( array(
                'api_key'   => $this->api_key,
                'q'         => $query,
                'limit'     => 20,
                'rating'    => $this->content_rating,
                'random_id' => $random_id,
                'offset'    => $offset,
                'lang'      => $this->lang,
            ), 'https://api.giphy.com/v1/gifs/search' );

            $result = $this->fetch_and_format( $endpoint );

            if ( ! empty( $result['gifs'] ) ) {
                set_transient( $cache_key, $result, 15 * MINUTE_IN_SECONDS );
            }

            return $result;
        }

        public function get_by_id( $gif_id, $user_id )
        {
            $random_id = $this->get_random_id( $user_id );

            $endpoint = self::with_query( array(
                'api_key'   => $this->api_key,
                'gif_id'    => $gif_id,
                'random_id' => $random_id,
            ), 'https://api.giphy.com/v1/gifs/' . rawurlencode( $gif_id ) );

            $request = $this->fetch( $endpoint, 2 );

            if ( is_wp_error( $request ) ) {
                return false;
            }

            $response = json_decode( wp_remote_retrieve_body( $request ) );

            if ( ! isset( $response->data->id ) ) {
                return false;
            }

            $gif = $response->data;

            $result = array(
                'id' => $gif->id,
            );

            if ( isset( $gif->images->original_mp4->mp4 ) ) {
                $result['mp4'] = $gif->images->original_mp4->mp4;
            }
            if ( isset( $gif->images->{'480w_still'}->url ) ) {
                $result['poster'] = $gif->images->{'480w_still'}->url;
            }

            return $result;
        }

        public function check_api_key()
        {
            if ( empty( $this->api_key ) ) {
                delete_option( WordPlus_SDK_Pickers::GIPHY_ERROR );
                return;
            }

            $endpoint = self::with_query( array(
                'api_key' => $this->api_key,
                'limit'   => 20,
                'rating'  => $this->content_rating,
                'offset'  => 0,
            ), 'https://api.giphy.com/v1/gifs/trending' );

            $request = $this->fetch( $endpoint, 2 );

            if ( is_wp_error( $request ) ) {
                update_option(
                    WordPlus_SDK_Pickers::GIPHY_ERROR,
                    'GIPHY Error: ' . $request->get_error_message(),
                    false
                );
                return;
            }

            $code = wp_remote_retrieve_response_code( $request );

            if ( $code !== 200 ) {
                $response = json_decode( wp_remote_retrieve_body( $request ) );
                $message  = isset( $response->message ) ? $response->message : ( 'HTTP ' . $code );
                update_option( WordPlus_SDK_Pickers::GIPHY_ERROR, $message, false );
                return;
            }

            delete_option( WordPlus_SDK_Pickers::GIPHY_ERROR );
        }

        protected function fetch_and_format( $endpoint )
        {
            $request = $this->fetch( $endpoint, 2 );

            if ( is_wp_error( $request ) ) {
                return $this->empty_response( $request->get_error_message() );
            }

            $response = json_decode( wp_remote_retrieve_body( $request ) );

            if ( ! isset( $response->data ) ) {
                return $this->empty_response();
            }

            $result = array(
                'pagination' => isset( $response->pagination ) ? $response->pagination : (object) array(),
                'gifs'       => array(),
            );

            foreach ( $response->data as $gif ) {
                $item = array(
                    'id'     => $gif->id,
                    'url'    => isset( $gif->images->fixed_width->url ) ? $gif->images->fixed_width->url : '',
                    'width'  => isset( $gif->images->fixed_width->width ) ? (int) $gif->images->fixed_width->width : 0,
                    'height' => isset( $gif->images->fixed_width->height ) ? (int) $gif->images->fixed_width->height : 0,
                    'title'  => isset( $gif->title ) && is_string( $gif->title ) ? trim( $gif->title ) : '',
                );

                if ( isset( $gif->images->original_mp4->mp4 ) ) {
                    $item['mp4'] = $gif->images->original_mp4->mp4;
                }
                if ( isset( $gif->images->{'480w_still'}->url ) ) {
                    $item['poster'] = $gif->images->{'480w_still'}->url;
                }

                $result['gifs'][] = $item;
            }

            return $result;
        }

        protected function get_random_id( $user_id )
        {
            $random_id = WordPlus_SDK::instance()->pickers()->user_meta( $user_id, 'bpbm_giphy_random_id', true );
            if ( ! empty( $random_id ) ) {
                return $random_id;
            }

            $endpoint = self::with_query( array(
                'api_key' => $this->api_key,
            ), 'https://api.giphy.com/v1/randomid' );

            $request = $this->fetch( $endpoint, 2 );

            if ( is_wp_error( $request ) ) {
                return '';
            }

            $response = json_decode( wp_remote_retrieve_body( $request ) );

            if ( ! isset( $response->data->random_id ) ) {
                return '';
            }

            $unique_id = $response->data->random_id;

            WordPlus_SDK::instance()->pickers()->set_user_meta( $user_id, 'bpbm_giphy_random_id', $unique_id );

            return $unique_id;
        }
    }
}
