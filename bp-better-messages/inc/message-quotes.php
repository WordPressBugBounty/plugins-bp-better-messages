<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Message_Quotes' ) ) :

    class Better_Messages_Message_Quotes {

        const META = 'reply_quote';

        const SEALED = 'e2eReplyQuote';

        const QUOTED = 'bm_quoted';

        const MAX_LENGTH = 1000;

        const SEALED_MAX = 8192;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Message_Quotes();
            }

            return $instance;
        }

        public function __construct() {
            add_filter( 'better_messages_client_message_meta_keys', array( $this, 'client_meta_keys' ) );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'message_meta' ), 11, 4 );
            add_action( 'better_messages_before_message_delete', array( $this, 'forget' ), 10, 1 );
        }

        public function client_meta_keys( $keys ) {
            $keys[] = self::META;
            $keys[] = self::SEALED;

            return $keys;
        }

        public function take( array &$meta, $thread_id, $sender_id, $checked = false ) {
            $quote  = isset( $meta[ self::META ] ) ? $meta[ self::META ] : null;
            $sealed = isset( $meta[ self::SEALED ] ) ? $meta[ self::SEALED ] : null;

            unset( $meta[ self::META ], $meta[ self::SEALED ] );

            if ( ( null === $quote && null === $sealed ) || empty( $meta['reply_to'] ) ) {
                return null;
            }

            $original = $this->original( (int) $meta['reply_to'] );

            if ( ! $original || (int) $original->thread_id !== (int) $thread_id || Better_Messages()->hooks->is_view_restricted( $sender_id ) ) {
                return null;
            }

            if ( class_exists( 'Better_Messages_Points_Reading' ) && ! Better_Messages_Points_Reading::quotable( (int) $original->id, (int) $thread_id ) ) {
                return null;
            }

            if ( Better_Messages()->functions->is_encrypted_thread( $thread_id ) ) {
                return $this->is_sealed( $sealed ) ? array( self::SEALED, $sealed ) : null;
            }

            $quote = $this->clean( $quote );

            if ( null === $quote || ( ! $checked && ! $this->words_of( $original, $quote['text'], $sender_id ) ) ) {
                return null;
            }

            return array( self::META, $quote );
        }

        public function save( $message_id, $reply_to, $kept ) {
            Better_Messages()->functions->update_message_meta( (int) $message_id, $kept[0], wp_slash( $kept[1] ) );
            Better_Messages()->functions->update_message_meta( (int) $reply_to, self::QUOTED, 1 );
        }

        public function clean( $quote ) {
            if ( ! is_array( $quote ) || ! isset( $quote['text'] ) || ! is_string( $quote['text'] ) ) {
                return null;
            }

            $text = str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( $quote['text'] ) );
            $text = preg_replace( '/[^\P{Cc}\n\t]/u', '', $text );
            $text = trim( preg_replace( '/\n{3,}/', "\n\n", (string) $text ) );

            if ( '' === $text ) {
                return null;
            }

            return array(
                'text' => rtrim( mb_substr( $text, 0, self::MAX_LENGTH, 'UTF-8' ) ),
                'at'   => isset( $quote['at'] ) && is_numeric( $quote['at'] ) ? max( 0, (int) $quote['at'] ) : 0,
            );
        }

        private function is_sealed( $value ) {
            return is_string( $value )
                && strlen( $value ) <= self::SEALED_MAX
                && class_exists( 'Better_Messages_E2E_Encryption' )
                && Better_Messages_E2E_Encryption::is_valid_e2e_ciphertext( $value );
        }

        private function original( $message_id ) {
            $original = $message_id > 0 ? Better_Messages()->functions->get_message( $message_id ) : null;

            if ( ! $original || (int) $original->sender_id === 0 || (int) $original->is_pending === 1 ) {
                return null;
            }

            return 1 === preg_match( '/^\s*<!-- BM-(?:DELETED-MESSAGE|PRIVACY-REMOVED|SYSTEM-MESSAGE)/', (string) $original->message ) ? null : $original;
        }

        private function words_of( $original, $words, $user_id ) {
            $words = $this->bare( $words );

            if ( '' === $words ) {
                return false;
            }

            $said = function ( $text ) use ( $words ) {
                foreach ( $this->readings( (string) $text ) as $reading ) {
                    if ( false !== strpos( $this->bare( $reading ), $words ) ) {
                        return true;
                    }
                }

                return false;
            };

            if ( $said( $original->message ) ) {
                return true;
            }

            $translations = Better_Messages()->functions->get_message_meta( (int) $original->id, 'bm_translations', true );
            $translations = is_string( $translations ) ? json_decode( $translations, true ) : $translations;

            foreach ( is_array( $translations ) ? $translations : array() as $translation ) {
                if ( is_string( $translation ) && $said( $translation ) ) {
                    return true;
                }
            }

            return $said( Better_Messages()->functions->format_message( $original->message, (int) $original->id, 'mobile_app', $user_id ) );
        }

        private function readings( $text ) {
            $text = preg_replace( '/<br\s*\/?>|<\/(?:p|div|li)>/i', "\n", $text );
            $now  = preg_replace_callback(
                '/' . Better_Messages_Mentions::stored_span_pattern( '(-?\d+)' ) . '&gt;.*?&lt;\/span&gt;/s',
                function ( $match ) {
                    return esc_html( wp_strip_all_tags( (string) Better_Messages()->functions->get_name( (int) $match[1] ) ) );
                },
                $text
            );

            $readings = array();

            foreach ( array_unique( array( Better_Messages_Mentions::mentions_as_names( $text ), (string) $now ) ) as $reading ) {
                $reading = html_entity_decode( wp_strip_all_tags( $reading ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

                $readings[] = $reading;

                $drawn = preg_replace(
                    array(
                        '/^[ \t]*(?:`{3,}|~{3,})[^`~\n]*$/m',
                        '/^[ \t|:=-]+$/m',
                        '/!?\[((?:\\\\.|[^\\\\\]])*)\]\(\s*<?[^\s)>]*>?(?:\s+"[^"\n]*")?\s*\)/',
                    ),
                    array( '', '', '$1' ),
                    $reading
                );

                $readings[] = (string) $drawn;
                $readings[] = (string) preg_replace( '/^[ \t>]*(?:[-*+]|\d{1,9}[.)])[ \t]+(?:\[[ xX]\][ \t]+)?/m', '', (string) $drawn );
            }

            $formatting = function_exists( 'wordplus_formatting' ) ? wordplus_formatting() : null;

            if ( is_object( $formatting ) && method_exists( $formatting, 'smileys' ) && Better_Messages()->settings['smileToEmoji'] === '1' ) {
                foreach ( $readings as $reading ) {
                    $readings[] = $formatting->smileys( $reading );
                }
            }

            return array_unique( $readings );
        }

        private function bare( $text ) {
            $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            return (string) preg_replace( '/[\s\p{Z}\p{Cc}\p{Cf}\x{FE0E}\x{FE0F}*_~`\\\\#<>|@]+/u', '', $text );
        }

        public function message_meta( $meta, $message_id, $thread_id, $content ) {
            if ( empty( $meta['replyTo'] ) ) {
                return $meta;
            }

            $quote  = Better_Messages()->functions->get_message_meta( $message_id, self::META, true );
            $sealed = Better_Messages()->functions->get_message_meta( $message_id, self::SEALED, true );

            if ( ( ! is_array( $quote ) && ! $this->is_sealed( $sealed ) ) || ! $this->original( (int) $meta['replyTo'] ) ) {
                return $meta;
            }

            if ( $this->is_sealed( $sealed ) ) {
                $meta[ self::SEALED ] = $sealed;
            } elseif ( isset( $quote['text'] ) && is_string( $quote['text'] ) && '' !== $quote['text'] ) {
                $meta['replyQuote'] = array(
                    'text' => $quote['text'],
                    'at'   => isset( $quote['at'] ) ? (int) $quote['at'] : 0,
                );
            }

            return $meta;
        }

        public function forget( $message_id ) {
            $message_id = (int) $message_id;

            if ( $message_id <= 0 || ! Better_Messages()->functions->get_message_meta( $message_id, self::QUOTED, true ) ) {
                return;
            }

            global $wpdb;

            $table   = bm_get_table( 'meta' );
            $replies = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT quotes.bm_message_id
                FROM `{$table}` quotes
                INNER JOIN `{$table}` replies ON replies.bm_message_id = quotes.bm_message_id AND replies.meta_key = 'reply_to'
                WHERE quotes.meta_key IN ( %s, %s ) AND replies.meta_value = %s",
                self::META,
                self::SEALED,
                (string) $message_id
            ) );

            foreach ( $replies as $reply_id ) {
                Better_Messages()->functions->delete_message_meta( (int) $reply_id, self::META );
                Better_Messages()->functions->delete_message_meta( (int) $reply_id, self::SEALED );

                Better_Messages()->functions->update_message_update_time( (int) $reply_id );
            }

            Better_Messages()->functions->delete_message_meta( $message_id, self::QUOTED );
        }

        public function words( $message_id ) {
            $quote = Better_Messages()->functions->get_message_meta( (int) $message_id, self::META, true );

            return is_array( $quote ) && isset( $quote['text'] ) && is_string( $quote['text'] ) ? $quote['text'] : '';
        }
    }

endif;

function Better_Messages_Message_Quotes() {
    return Better_Messages_Message_Quotes::instance();
}
