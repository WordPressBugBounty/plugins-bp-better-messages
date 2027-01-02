<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Push_Content' ) ):

    class Better_Messages_Push_Content
    {
        const ITEMS = array(
            'name'         => 'pushShowName',
            'photo'        => 'pushShowPhoto',
            'conversation' => 'pushShowConversation',
            'text'         => 'pushShowText',
        );

        const TEXT_LENGTH = 500;

        const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        private $conversation_memo = array();

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Push_Content();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
        }

        public function rest_api_init()
        {
            register_rest_route( 'better-messages/v1/admin', '/push/test', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_test' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                },
            ) );

            register_rest_route( 'better-messages/v1/admin', '/push/encryption', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_encryption' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                },
            ) );
        }

        public function encrypts()
        {
            return (bool) apply_filters( 'better_messages_push_encryption', isset( Better_Messages()->settings['pushEncryption'] ) && Better_Messages()->settings['pushEncryption'] === '1' );
        }

        private function sealer()
        {
            $push = function_exists( 'wordplus_push' ) ? wordplus_push() : null;

            return ( $push && method_exists( $push, 'seal' ) && method_exists( $push, 'can_seal' ) ) ? $push : null;
        }

        public function can_seal()
        {
            $sealer = $this->sealer();

            if ( ! $sealer ) {
                return new WP_Error( 'bm_push_seal_missing', _x( 'The WordPlus SDK on this site cannot encrypt pushes yet. Update Better Messages to turn this on', 'Settings page', 'bp-better-messages' ) );
            }

            $can = $sealer->can_seal();

            if ( is_wp_error( $can ) ) {
                return $can;
            }

            return $can === true ? true : new WP_Error( 'bm_push_seal_unavailable', _x( 'The PHP of this site cannot encrypt pushes: its OpenSSL has no support for the P-256 curve or AES-GCM', 'Settings page', 'bp-better-messages' ) );
        }

        public function rest_encryption()
        {
            $can = $this->can_seal();

            return array(
                'canSeal' => $can === true,
                'reason'  => is_wp_error( $can ) ? $can->get_error_message() : '',
            );
        }

        public function for_provider( $notification )
        {
            return $this->encrypts() && is_array( $notification ) ? $this->stand_in( $notification ) : $notification;
        }

        public function provider_holds_keys()
        {
            return class_exists( 'Better_Messages_Progressify' ) && (bool) apply_filters( 'better_messages_3rd_party_push_active', false );
        }

        public function stand_in( $notification )
        {
            $data = isset( $notification['data'] ) && is_array( $notification['data'] ) ? $notification['data'] : array();
            $kept = array();

            foreach ( array( 'url', 'wordplus', 'app' ) as $key ) {
                if ( isset( $data[ $key ] ) ) {
                    $kept[ $key ] = $data[ $key ];
                }
            }

            if ( isset( $data['wordplus_test'] ) && is_array( $data['wordplus_test'] ) ) {
                $kept['wordplus_test']           = $data['wordplus_test'];
                $kept['wordplus_test']['sealed'] = false;
            }

            $stand_in = array(
                'title' => __( 'New message', 'bp-better-messages' ),
                'body'  => __( 'You have new message', 'bp-better-messages' ),
                'icon'  => $this->site_icon(),
                'data'  => $kept,
            );

            foreach ( array( 'tag', 'url' ) as $key ) {
                if ( isset( $notification[ $key ] ) ) {
                    $stand_in[ $key ] = $notification[ $key ];
                }
            }

            return $stand_in;
        }

        public function seal_subs( array $subs, $notification )
        {
            if ( ! $this->encrypts() || ! is_array( $notification ) ) {
                return array( $subs, $notification );
            }

            $stand_in = $this->stand_in( $notification );

            if ( empty( $subs ) || $this->can_seal() !== true ) {
                return array( $subs, $stand_in );
            }

            if ( isset( $notification['data']['wordplus_test'] ) && is_array( $notification['data']['wordplus_test'] ) ) {
                $notification['data']['wordplus_test']['sealed'] = true;
            }

            $sealer  = $this->sealer();
            $payload = (string) wp_json_encode( $notification, self::JSON_FLAGS );

            foreach ( $subs as $index => $sub ) {
                $sub = (array) $sub;

                if ( empty( $sub['endpoint'] ) || empty( $sub['keys'] ) ) {
                    continue;
                }

                $sub['keys'] = (array) $sub['keys'];
                $sealed      = $sealer->seal( $sub, $payload );

                if ( is_string( $sealed ) && $sealed !== '' ) {
                    $sub['sealed'] = $sealed;
                }

                $subs[ $index ] = $sub;
            }

            return array( $subs, $stand_in );
        }

        public function seal_bulk( $pushs )
        {
            if ( ! $this->encrypts() || ! is_array( $pushs ) || empty( $pushs['pushs'] ) || ! is_array( $pushs['pushs'] ) ) {
                return $pushs;
            }

            foreach ( $pushs['pushs'] as $index => $item ) {
                if ( ! is_array( $item ) || ! isset( $item['subs'], $item['notification'] ) || ! is_array( $item['subs'] ) ) {
                    continue;
                }

                list( $pushs['pushs'][ $index ]['subs'], $pushs['pushs'][ $index ]['notification'] ) = $this->seal_subs( $item['subs'], $item['notification'] );
            }

            return $pushs;
        }

        public function sample( $user_id, $url )
        {
            $name         = $this->shows( 'name' ) ? Better_Messages()->functions->get_plain_name( $user_id ) : '';
            $conversation = $this->shows( 'conversation' ) ? _x( 'Weekend Trip', 'Settings page: the conversation name in the push notification preview', 'bp-better-messages' ) : '';
            $text         = $this->shows( 'text' ) ? _x( 'Are we still meeting at six tomorrow?', 'Settings page: the message in the push notification preview', 'bp-better-messages' ) : '';

            if ( $text !== '' ) {
                $title = $conversation !== '' ? $conversation : ( $name !== '' ? $name : __( 'New message', 'bp-better-messages' ) );
                $body  = $conversation !== '' && $name !== '' ? $name . ': ' . $text : $text;
            } else {
                $title = $conversation !== '' ? $conversation : ( $name !== '' ? sprintf( __( 'New message from %s', 'bp-better-messages' ), $name ) : __( 'New message', 'bp-better-messages' ) );
                $body  = $name !== '' ? sprintf( __( 'You have new message from %s', 'bp-better-messages' ), $name ) : __( 'You have new message', 'bp-better-messages' );
            }

            return array(
                'title' => $title,
                'body'  => $body,
                'icon'  => $this->icon( $user_id ),
                'tag'   => 'bp-better-messages-push-test',
                'url'   => $url,
                'data'  => array( 'url' => $url ),
            );
        }

        public function rest_test( WP_REST_Request $request )
        {
            $push = function_exists( 'wordplus_push' ) ? wordplus_push() : null;

            if ( ! $push || ! Better_Messages()->websocket || ! ( Better_Messages()->websocket->is_bm_push_active() || $this->provider_holds_keys() ) ) {
                return new WP_Error( 'bm_push_test_off', _x( 'Turn on Browser Push Notifications and save the settings first.', 'Settings page', 'bp-better-messages' ), array( 'status' => 400 ) );
            }

            $id      = substr( preg_replace( '/[^a-z0-9-]/i', '', (string) $request->get_param( 'id' ) ), 0, 40 );
            $user_id = get_current_user_id();

            $notification = $this->sample( $user_id, Better_Messages()->functions->member_thread_url( $user_id, 0 ) );
            $notification['data']['wordplus_test'] = array( 'id' => $id, 'sealed' => false );

            $args = array( 'urgency' => 'high', 'ttl' => 60 );

            if ( $this->encrypts() ) {
                if ( $this->can_seal() === true ) {
                    $args['seal']    = true;
                    $args['instead'] = $this->stand_in( $notification );
                } else {
                    $notification = $this->stand_in( $notification );
                }
            }

            $sent = $push->send( 'better-messages', array( $user_id ), $notification, $args );

            if ( is_wp_error( $sent ) ) {
                return new WP_Error( 'bm_push_test_failed', $sent->get_error_message(), array( 'status' => 502 ) );
            }

            $can = $this->can_seal();

            return array(
                'sent'       => (int) $sent,
                'encrypting' => $this->encrypts(),
                'canSeal'    => $can === true,
                'reason'     => is_wp_error( $can ) ? $can->get_error_message() : '',
            );
        }

        public function shows( $item )
        {
            if ( ! isset( self::ITEMS[ $item ] ) ) {
                return false;
            }

            $key   = self::ITEMS[ $item ];
            $value = isset( Better_Messages()->settings[ $key ] ) ? Better_Messages()->settings[ $key ] : Better_Messages()->options->defaults[ $key ];

            return (bool) apply_filters( 'better_messages_push_shows', $value === '1', $item );
        }

        public function for_message( $message, $user_id, $url )
        {
            $thread_id = (int) $message->thread_id;
            $sender_id = (int) $message->sender_id;
            $own       = $this->own_notification( $message );

            if ( $this->is_call_notice( $own ) ) {
                return $this->for_call_notice( $own, $thread_id, $user_id, $url );
            }

            $custom    = ! empty( $own['title'] );
            $icon_user = ( $sender_id === 0 && $custom ) ? Better_Messages()->functions->get_current_user_id() : $sender_id;

            $name         = $this->shows( 'name' ) ? Better_Messages()->functions->get_plain_name( $sender_id ) : '';
            $conversation = $this->shows( 'conversation' ) ? $this->conversation_name( $thread_id ) : '';
            $kept         = (int) $user_id === 0 && ( Better_Messages()->functions->role_list_active( 'restrictViewMessages' ) || Better_Messages_Points_Reading::covers( $thread_id ) );
            $text         = $this->shows( 'text' ) && ! $kept ? $this->message_text( $message, $user_id ) : '';

            if ( $custom && $name !== '' ) {
                $title = $own['title'];
                $body  = ! empty( $own['body'] ) ? $own['body'] : $own['title'];
            } else if ( $text !== '' ) {
                if ( $conversation !== '' ) {
                    $title = $conversation;
                    $body  = $name !== '' ? $name . ': ' . $text : $text;
                } else {
                    $title = $name !== '' ? $name : __( 'New message', 'bp-better-messages' );
                    $body  = $text;
                }
            } else {
                $title = $name !== '' ? sprintf( __( 'New message from %s', 'bp-better-messages' ), $name ) : __( 'New message', 'bp-better-messages' );
                $body  = $name !== '' ? sprintf( __( 'You have new message from %s', 'bp-better-messages' ), $name ) : __( 'You have new message', 'bp-better-messages' );

                if ( $conversation !== '' ) {
                    $title = $conversation;
                }
            }

            return array(
                'title' => $title,
                'body'  => $body,
                'icon'  => $this->icon( $icon_user ),
                'tag'   => 'bp-better-messages-thread-' . $thread_id,
                'data'  => array( 'url' => $url ),
            );
        }

        private function for_call_notice( array $own, $thread_id, $user_id, $url )
        {
            $call         = $own['call'];
            $shown        = $this->shows( $this->call_notice_holds( $call ) ) && $this->may_read_call_notice( $call, $user_id );
            $conversation = $this->shows( 'conversation' ) ? $this->conversation_name( $thread_id ) : '';

            return array(
                'title' => $this->cut( $this->plain_text( $shown || empty( $call['plain'] ) ? $own['title'] : $call['plain'] ), self::TEXT_LENGTH ),
                'body'  => $conversation !== '' ? $conversation : _x( 'Open the conversation to join the call', 'Push notification', 'bp-better-messages' ),
                'icon'  => $this->icon( isset( $call['user_id'] ) ? (int) $call['user_id'] : 0 ),
                'tag'   => 'bp-better-messages-thread-' . (int) $thread_id,
                'data'  => array( 'url' => $url ),
            );
        }

        private function call_notice_holds( array $call )
        {
            return isset( $call['holds'] ) && 'name' === $call['holds'] ? 'name' : 'text';
        }

        private function may_read_call_notice( array $call, $user_id )
        {
            if ( 'text' !== $this->call_notice_holds( $call ) ) {
                return true;
            }

            $functions = Better_Messages()->functions;

            return (int) $user_id === 0 ? ! $functions->role_list_active( 'restrictViewMessages' ) : ! $functions->role_list_restricts( 'restrictViewMessages', (int) $user_id );
        }

        public function is_call_notice( $own )
        {
            return is_array( $own ) && ! empty( $own['title'] ) && ! empty( $own['call'] ) && is_array( $own['call'] );
        }

        public function app_line( $own, $user_id )
        {
            if ( ! is_array( $own ) ) {
                return '';
            }

            if ( $this->is_call_notice( $own ) ) {
                return (string) ( empty( $own['call']['plain'] ) || $this->may_read_call_notice( $own['call'], $user_id ) ? $own['title'] : $own['call']['plain'] );
            }

            return isset( $own['body'] ) ? (string) $own['body'] : '';
        }

        public function for_call( $kind, $call_type, $caller_id, $thread_id, $url )
        {
            $name  = $this->shows( 'name' ) ? Better_Messages()->functions->get_plain_name( $caller_id ) : '';
            $video = $call_type === 'video';

            if ( $kind === 'missed' ) {
                if ( $name !== '' ) {
                    $title = $video
                        ? sprintf( _x( 'Missed video call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name )
                        : sprintf( _x( 'Missed audio call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name );
                    $body  = $video
                        ? sprintf( _x( 'You have missed video call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name )
                        : sprintf( _x( 'You have missed audio call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name );
                } else {
                    $title = $video ? _x( 'Missed video call', 'Call card label', 'bp-better-messages' ) : _x( 'Missed voice call', 'Call card label', 'bp-better-messages' );
                    $body  = $title;
                }
            } else {
                if ( $name !== '' ) {
                    $title = $video
                        ? sprintf( _x( 'Incoming video call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name )
                        : sprintf( _x( 'Incoming audio call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name );
                    $body  = $video
                        ? sprintf( _x( 'You have incoming video call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name )
                        : sprintf( _x( 'You have incoming audio call from %s', 'Private Call - Web Push', 'bp-better-messages' ), $name );
                } else {
                    $title = $video ? _x( 'Incoming video call', 'Private Call - Mobile App Push', 'bp-better-messages' ) : _x( 'Incoming voice call', 'Private Call - Mobile App Push', 'bp-better-messages' );
                    $body  = $video ? _x( 'You have incoming video call', 'Private Call - Mobile App Push', 'bp-better-messages' ) : _x( 'You have incoming voice call', 'Private Call - Mobile App Push', 'bp-better-messages' );
                }
            }

            return array(
                'title' => $title,
                'body'  => $body,
                'icon'  => $this->icon( $caller_id ),
                'tag'   => 'bp-better-messages-thread-' . (int) $thread_id,
                'data'  => array( 'url' => $url ),
            );
        }

        public function icon( $user_id )
        {
            if ( $this->shows( 'photo' ) ) {
                return htmlspecialchars_decode( Better_Messages()->functions->get_rest_avatar( $user_id ) );
            }

            return $this->site_icon();
        }

        public function site_icon()
        {
            return (string) apply_filters( 'better_messages_push_site_icon', (string) get_site_icon_url( 192 ) );
        }

        public function conversation_name( $thread_id )
        {
            $thread_id = (int) $thread_id;

            if ( isset( $this->conversation_memo[ $thread_id ] ) ) {
                return $this->conversation_memo[ $thread_id ];
            }

            $name   = '';
            $thread = Better_Messages()->functions->get_thread( $thread_id );

            if ( $thread ) {
                $named = trim( (string) $thread->subject ) !== ''
                    || Better_Messages()->functions->get_thread_type( $thread_id ) !== 'thread'
                    || (int) Better_Messages()->functions->get_participants( $thread_id )['count'] > 2;

                if ( $named ) {
                    $name = $this->plain_text( Better_Messages()->functions->get_thread_title( $thread_id ) );
                }
            }

            return $this->conversation_memo[ $thread_id ] = $name;
        }

        public function message_text( $message, $user_id )
        {
            $from_message = false;
            $own          = $this->own_notification( $message );

            if ( isset( $message->message ) && is_string( $message->message ) && class_exists( 'Better_Messages_E2E_Encryption' ) && strpos( $message->message, Better_Messages_E2E_Encryption::E2E_PREFIX ) === 0 ) {
                $text = _x( 'Encrypted message', 'Push notification', 'bp-better-messages' );
            } else if ( ! empty( $own['body'] ) ) {
                $text = $own['body'];
            } else {
                $text         = Better_Messages()->functions->format_message( $message->message, (int) $message->id, 'mobile_app', $user_id );
                $from_message = true;
            }

            $text = $this->plain_text( $text );

            if ( $from_message ) {
                $text = trim( Better_Messages()->functions->markdown_to_plain_text( $text ) );
            }

            return $this->cut( $text, self::TEXT_LENGTH );
        }

        private function own_notification( $message )
        {
            return isset( $message->notification ) && is_array( $message->notification ) ? $message->notification : array();
        }

        public function plain_text( $text )
        {
            $text = preg_replace( '/<br\s*\/?>/i', "\n", (string) $text );

            if ( class_exists( 'Better_Messages_Mentions' ) ) {
                $text = Better_Messages_Mentions::mentions_as_names( $text );
            }

            $text = wp_strip_all_tags( $text );
            $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            return trim( $text );
        }

        private function cut( $text, $length )
        {
            if ( function_exists( 'mb_strlen' ) ) {
                return mb_strlen( $text, 'UTF-8' ) > $length ? rtrim( mb_substr( $text, 0, $length - 1, 'UTF-8' ) ) . '…' : $text;
            }

            return strlen( $text ) > $length ? rtrim( substr( $text, 0, $length - 1 ) ) . '…' : $text;
        }
    }

endif;

function Better_Messages_Push_Content()
{
    return Better_Messages_Push_Content::instance();
}
