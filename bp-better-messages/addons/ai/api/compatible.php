<?php

if( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'Better_Messages_Compatible_API' ) ) {
    class Better_Messages_Compatible_API extends Better_Messages_AI_Provider
    {
        private $preset_id;

        public function __construct( $preset_id = 'custom' )
        {
            $this->preset_id = (string) $preset_id;
        }

        public function get_provider_id()
        {
            return $this->preset_id;
        }

        public function get_provider_name()
        {
            $presets = Better_Messages_AI_Provider_Factory::presets();

            return isset( $presets[ $this->preset_id ]['name'] ) && '' !== $presets[ $this->preset_id ]['name'] ? (string) $presets[ $this->preset_id ]['name'] : $this->preset_id;
        }

        public function get_models()
        {
            if ( null === $this->api_key && ! Better_Messages_AI_Provider_Factory::has_key( $this->preset_id, $this->bot_id ) ) {
                return array();
            }

            return parent::get_models();
        }

        protected function build_request( $bot_id, $bot_user, $message, $ai_message_id, $stream )
        {
            $bot_settings = Better_Messages()->ai->get_bot_settings( $bot_id );
            $conversation = $this->conversation( $bot_id, $bot_user, $message, $bot_settings );
            $messages     = $this->request_messages( $conversation, $message, $bot_settings );

            if ( empty( $messages ) ) {
                return new \WP_Error( 'no_messages', 'No messages to process' );
            }

            $request = array_merge( array(
                'model'    => $bot_settings['model'],
                'system'   => $conversation['system'],
                'messages' => $messages,
                'stream'   => (bool) $stream,
            ), $this->sampling_request( $bot_settings ) );

            if ( $ai_message_id > 0 ) {
                Better_Messages()->functions->update_message_meta( $ai_message_id, 'ai_response_status', 'in_progress' );
            }

            return $request;
        }
    }
}
