<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Emoji_Admin' ) ) {
    final class WordPlus_SDK_Emoji_Admin
    {
        const SCRIPT = 'wordplus-emoji-admin';

        const DELIVERIES = array( 'cdn', 'self-hosted' );

        private $pickers;

        private $sdk;

        public function __construct( WordPlus_SDK_Pickers $pickers, WordPlus_SDK $sdk )
        {
            $this->pickers = $pickers;
            $this->sdk     = $sdk;
        }

        public function enqueue()
        {
            require_once $this->sdk->path( 'src/class-ui.php' );
            WordPlus_SDK_UI::enqueue();

            wp_register_script( self::SCRIPT, $this->sdk->url( 'pickers/emoji-admin.min.js' ), $this->sdk->i18n()->deps( self::SCRIPT, array( WordPlus_SDK_UI::UI, 'wp-element', 'wp-i18n', 'wp-api-fetch' ) ), WordPlus_SDK_UI::asset_version( 'pickers/emoji-admin.min.js' ), true );
            wp_register_style( self::SCRIPT, $this->sdk->url( 'pickers/emoji-admin.min.css' ), array( WordPlus_SDK_UI::UI ), WordPlus_SDK_UI::asset_version( 'pickers/emoji-admin.min.css' ) );

            wp_enqueue_script( self::SCRIPT );
            wp_enqueue_style( self::SCRIPT );
        }

        public function routes()
        {
            $namespace = WordPlus_SDK_Pickers::REST_NAMESPACE;

            register_rest_route( $namespace, '/pickers/emoji/settings', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_state' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( $namespace, '/pickers/emoji/settings', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_save' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( $namespace, '/pickers/emoji/sheets/(?P<set>[a-z]+)', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_download' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );

            register_rest_route( $namespace, '/pickers/emoji/sheets/(?P<set>[a-z]+)', array(
                'methods'             => 'DELETE',
                'callback'            => array( $this, 'rest_delete' ),
                'permission_callback' => array( $this, 'can_manage' ),
            ) );
        }

        public function can_manage()
        {
            return current_user_can( (string) apply_filters( 'wordplus_pickers_capability', 'manage_options' ) );
        }

        public function state()
        {
            $settings = $this->pickers->settings();
            $held     = $this->pickers->held_by();
            $sets     = array( array( 'value' => 'native', 'label' => _x( 'Native', 'Settings page: the device\'s own emoji', 'wordplus-sdk' ) ) );

            foreach ( WordPlus_SDK_Emoji::SETS as $set => $label ) {
                $sets[] = array( 'value' => $set, 'label' => $label );
            }

            $set = (string) $settings['emojiSet'];
            $cdn = $this->pickers->emoji()->cdn_offered();

            return array(
                'set'      => 'native' === $set || array_key_exists( $set, WordPlus_SDK_Emoji::SETS ) ? $set : 'native',
                'cdn'      => $cdn ? WordPlus_SDK_Emoji_CDN::words() : null,
                'delivery' => $cdn && 'self-hosted' !== $settings['emojiSpriteDelivery'] ? 'cdn' : 'self-hosted',
                'sets'     => $sets,
                'sheets'   => $this->pickers->emoji()->sprite_status(),
                'heldBy'   => $held ? array( 'name' => $held['name'], 'url' => $held['url'] ) : null,
            );
        }

        public function rest_state()
        {
            return rest_ensure_response( $this->state() );
        }

        public function rest_save( $request )
        {
            $held = $this->held();

            if ( $held ) {
                return $held;
            }

            $values = array();
            $set    = $request->get_param( 'set' );
            $way    = $request->get_param( 'delivery' );

            if ( null !== $set ) {
                if ( 'native' !== $set && ! array_key_exists( (string) $set, WordPlus_SDK_Emoji::SETS ) ) {
                    return new WP_Error( 'invalid_set', __( 'There is no such emoji set.', 'wordplus-sdk' ), array( 'status' => 400 ) );
                }

                $values['emojiSet'] = (string) $set;
            }

            if ( null !== $way ) {
                if ( 'self-hosted' !== $way && ! $this->pickers->emoji()->cdn_offered() ) {
                    return new WP_Error( 'invalid_delivery', __( 'The emoji pictures come from the site.', 'wordplus-sdk' ), array( 'status' => 400 ) );
                }

                if ( ! in_array( (string) $way, self::DELIVERIES, true ) ) {
                    return new WP_Error( 'invalid_delivery', WordPlus_SDK_Emoji_CDN::words()['invalid'], array( 'status' => 400 ) );
                }

                $values['emojiSpriteDelivery'] = (string) $way;
            }

            $saved = $values ? $this->pickers->update_settings( $values ) : null;

            if ( is_wp_error( $saved ) ) {
                return $saved;
            }

            return rest_ensure_response( $this->state() );
        }

        public function rest_download( $request )
        {
            $held = $this->held();

            if ( $held ) {
                return $held;
            }

            $done = $this->pickers->emoji()->download_sprite( (string) $request->get_param( 'set' ) );

            if ( is_wp_error( $done ) ) {
                $done->add_data( array( 'status' => 'invalid_set' === $done->get_error_code() ? 400 : 502 ) );

                return $done;
            }

            return rest_ensure_response( $this->state() );
        }

        public function rest_delete( $request )
        {
            $held = $this->held();

            if ( $held ) {
                return $held;
            }

            $set = (string) $request->get_param( 'set' );

            if ( ! array_key_exists( $set, WordPlus_SDK_Emoji::SETS ) ) {
                return new WP_Error( 'invalid_set', __( 'There is no such emoji set.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $this->pickers->emoji()->delete_sprite( $set );

            return rest_ensure_response( $this->state() );
        }

        private function held()
        {
            $held = $this->pickers->held_by();

            if ( ! $held ) {
                return null;
            }

            /* translators: %s: a plugin's name, "Better Messages" */
            return new WP_Error( 'emoji_held', sprintf( __( 'The emoji are set in %s on this site.', 'wordplus-sdk' ), $held['name'] ), array( 'status' => 409 ) );
        }
    }
}
