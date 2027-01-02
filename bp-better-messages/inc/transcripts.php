<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Transcripts' ) ) :

    class Better_Messages_Transcripts {

        const FORMATS = array( 'txt', 'html', 'csv' );

        const PARTS = array( 'full', 'head', 'section', 'tail' );

        const KINDS = array( 'private', 'conversation', 'chat-room', 'group' );

        const MIME_TYPES = array(
            'html' => 'text/html',
            'csv'  => 'text/csv',
            'txt'  => 'text/plain',
        );

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Transcripts();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ), 10, 1 );
        }

        public function routes() {
            register_rest_route( 'better-messages/v1', '/thread/(?P<id>\d+)/transcript', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_download' ),
                'permission_callback' => array( Better_Messages_Rest_Api(), 'check_thread_access' ),
            ) );
        }

        public function format_of( $format ) {
            return in_array( $format, self::FORMATS, true ) ? $format : 'txt';
        }

        public function is_e2e( $thread_id ) {
            return class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( (int) $thread_id );
        }

        public function enabled() {
            return Better_Messages()->settings['transcriptDownload'] === '1';
        }

        public function kind_of( $thread_id ) {
            $type = Better_Messages()->functions->get_thread_type( (int) $thread_id );

            if ( $type === 'chat-room' ) {
                return 'chat-room';
            }

            if ( Better_Messages()->functions->is_group_like_thread_type( $type ) ) {
                return 'group';
            }

            return count( Better_Messages()->functions->get_recipients( (int) $thread_id ) ) > 2 ? 'conversation' : 'private';
        }

        public function kind_allowed( $kind ) {
            $kinds = Better_Messages()->settings['transcriptKinds'] ?? array();

            return is_array( $kinds ) && in_array( $kind, $kinds, true );
        }

        public function member_allowed( $user_id ) {
            $user_id = (int) $user_id;

            if ( ! $this->enabled() || $user_id === 0 ) {
                return false;
            }

            if ( Better_Messages()->functions->is_ai_bot_user( $user_id ) ) {
                return false;
            }

            if ( ! Better_Messages()->functions->role_list_allows( 'transcriptRestrictRoles', $user_id ) ) {
                return false;
            }

            return ! Better_Messages()->hooks->is_view_restricted( $user_id );
        }

        public function script_vars( $vars ) {
            $user_id = (int) Better_Messages()->functions->get_current_user_id();

            $allowed = $user_id === 0
                ? $this->enabled() && Better_Messages()->functions->role_list_allows( 'transcriptRestrictRoles', 0 )
                : $this->member_allowed( $user_id );

            if ( $allowed ) {
                $vars['transcriptDownload'] = '1';
            }

            return $vars;
        }

        public function refuses( $user_id, $thread_id ) {
            return $this->member_allowed( $user_id ) && ! $this->can_download( $user_id, $thread_id );
        }

        public function can_download( $user_id, $thread_id ) {
            $user_id   = (int) $user_id;
            $thread_id = (int) $thread_id;

            if ( $thread_id <= 0 || ! $this->member_allowed( $user_id ) ) {
                return false;
            }

            $recipients = Better_Messages()->functions->get_recipients( $thread_id );

            if ( ! isset( $recipients[ $user_id ] ) ) {
                return false;
            }

            if ( ! Better_Messages()->functions->check_access( $thread_id, $user_id ) ) {
                return false;
            }

            if ( ! $this->kind_allowed( $this->kind_of( $thread_id ) ) ) {
                return false;
            }

            if ( $this->is_e2e( $thread_id ) ) {
                return false;
            }

            if ( Better_Messages()->functions->get_thread_type( $thread_id ) === 'chat-room' ) {
                $refused = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                    $chat_id  = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );
                    $settings = $chat_id > 0 ? Better_Messages_Chats()->get_chat_settings( $chat_id ) : array();

                    return isset( $settings['transcript_download'] ) && $settings['transcript_download'] === '0';
                } );

                if ( $refused ) {
                    return false;
                }
            }

            return (bool) apply_filters( 'better_messages_can_download_transcript', true, $user_id, $thread_id );
        }

        public function rest_download( WP_REST_Request $request ) {
            $thread_id = (int) $request->get_param( 'id' );
            $user_id   = (int) Better_Messages()->functions->get_current_user_id();

            if ( ! $this->can_download( $user_id, $thread_id ) ) {
                return new WP_Error(
                    'bm_transcript_forbidden',
                    _x( 'You cannot download this conversation', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 403 )
                );
            }

            $overrides = $this->overrides_for( $thread_id, $user_id );
            $format    = $this->format_of( (string) $request->get_param( 'format' ) );

            $options = array(
                'avatars'   => $request->get_param( 'avatars' ) !== '0',
                'user_ids'  => false,
                'viewer'    => $user_id,
                'overrides' => $overrides,
            );

            $title = $this->title_of( $thread_id, $user_id, $overrides );

            $this->send( $thread_id, $format, 'full', $title, $options );
        }

        private function overrides_for( $thread_id, $user_id ) {
            $result = Better_Messages_Rest_Api()->get_threads( array( $thread_id ), false, false, true, false, $user_id );

            if ( ! is_array( $result ) || empty( $result['threads'] ) ) {
                return array();
            }

            $thread = reset( $result['threads'] );

            if ( ! is_array( $thread ) || empty( $thread['participantOverrides'] ) || ! is_array( $thread['participantOverrides'] ) ) {
                return array();
            }

            $overrides = array();

            foreach ( $thread['participantOverrides'] as $id => $override ) {
                if ( is_array( $override ) ) {
                    $overrides[ (int) $id ] = $override;
                }
            }

            return $overrides;
        }

        public function title_of( $thread_id, $viewer = 0, $overrides = array() ) {
            $thread_id = (int) $thread_id;
            $title     = Better_Messages()->network->of_thread( $thread_id, function () use ( $thread_id ) {
                $chat_id = Better_Messages()->network->linked_id( $thread_id, 'chat_id' );

                return $chat_id > 0 && get_post_type( $chat_id ) === 'bpbm-chat' ? trim( html_entity_decode( get_the_title( $chat_id ), ENT_QUOTES, 'UTF-8' ) ) : '';
            } );

            if ( $title !== '' ) return $title;

            $thread = Better_Messages()->functions->get_thread( $thread_id );

            if ( $thread ) {
                $subject = trim( html_entity_decode( (string) Better_Messages()->encryption->open_subject( (string) $thread->subject, $thread_id ), ENT_QUOTES, 'UTF-8' ) );
                $named   = trim( wp_strip_all_tags( html_entity_decode( (string) apply_filters( 'better_messages_thread_title', $subject, $thread_id, $thread ), ENT_QUOTES, 'UTF-8' ) ) );

                if ( $named !== '' ) {
                    return Better_Messages()->functions->remove_re( $named );
                }
            }

            $names = array();

            foreach ( array_keys( (array) Better_Messages()->functions->get_recipients( $thread_id ) ) as $participant ) {
                $participant = (int) $participant;

                if ( $viewer !== 0 && $participant === (int) $viewer ) continue;

                $names[] = $this->name_of( $participant, $overrides );

                if ( count( $names ) >= 4 ) break;
            }

            $names = array_filter( $names );

            if ( ! empty( $names ) ) {
                return implode( ', ', $names );
            }

            return sprintf( _x( 'Conversation #%s', 'Transcript export', 'bp-better-messages' ), $thread_id );
        }

        private function name_of( $user_id, $overrides ) {
            if ( isset( $overrides[ $user_id ]['name'] ) && is_string( $overrides[ $user_id ]['name'] ) && $overrides[ $user_id ]['name'] !== '' ) {
                return wp_strip_all_tags( $overrides[ $user_id ]['name'] );
            }

            return wp_strip_all_tags( (string) Better_Messages()->functions->get_name( $user_id ) );
        }

        public function send( $thread_id, $format, $part, $title, $options ) {
            $format = $this->format_of( $format );

            nocache_headers();
            header( 'Content-Type: ' . self::MIME_TYPES[ $format ] . '; charset=utf-8' );

            if ( $part === 'full' ) {
                $filename = sanitize_file_name( sprintf( 'transcript-%d-%s.%s', $thread_id, gmdate( 'Y-m-d' ), $format ) );
                header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
            }

            if ( $thread_id > 0 ) {
                header( 'X-BM-Transcript-Title: ' . rawurlencode( $title ) );
            }

            while ( ob_get_level() > 0 ) ob_end_flush();

            $out = fopen( 'php://output', 'w' );

            $this->write( $out, $format, $part, $thread_id, $title, $options );

            fclose( $out );

            exit;
        }

        public function write( $out, $format, $part, $thread_id, $title, $options ) {
            $options = wp_parse_args( $options, array(
                'avatars'   => true,
                'user_ids'  => false,
                'viewer'    => 0,
                'overrides' => array(),
                'count'     => 0,
            ) );

            $format = $this->format_of( $format );
            $part   = in_array( $part, self::PARTS, true ) ? $part : 'full';

            if ( $part === 'head' ) {
                $this->write_head( $out, $format, $title, $options, true );
                return;
            }

            if ( $part === 'tail' ) {
                $this->write_tail( $out, $format );
                return;
            }

            $combined = $part === 'section';
            $total    = $this->count( $thread_id, $options['viewer'] );

            if ( ! $combined ) {
                $this->write_head( $out, $format, $title, $options, false );
            }

            $this->write_section_open( $out, $format, $title, $total, $combined );
            $this->write_rows( $out, $format, $thread_id, $title, $options, $combined );
            $this->write_section_close( $out, $format, $combined );

            if ( ! $combined ) {
                $this->write_tail( $out, $format );
            }
        }

        private function where( $thread_id, $viewer = 0 ) {
            global $wpdb;

            $pending = (int) $viewer !== 0
                ? $wpdb->prepare( '( `is_pending` = 0 OR `sender_id` = %d )', (int) $viewer )
                : '`is_pending` = 0';

            return $wpdb->prepare(
                "`thread_id` = %d AND {$pending} AND `message` NOT LIKE %s",
                $thread_id,
                '%' . $wpdb->esc_like( '<!-- BM-SYSTEM-MESSAGE:' ) . '%'
            );
        }

        public function count( $thread_id, $viewer = 0 ) {
            global $wpdb;

            return (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM `" . bm_get_table( 'messages' ) . "` WHERE " . $this->where( $thread_id, $viewer )
            );
        }

        public function rows( $thread_id, $offset, $limit, &$names, $viewer = 0, $overrides = array() ) {
            global $wpdb;

            $messages = Better_Messages()->encryption->open_thread_rows( $wpdb->get_results( $wpdb->prepare( "
                SELECT `id`, `sender_id`, `message`, `date_sent`
                FROM `" . bm_get_table( 'messages' ) . "`
                WHERE " . $this->where( $thread_id, $viewer ) . "
                ORDER BY `id` ASC
                LIMIT %d OFFSET %d
            ", $limit, $offset ) ), $thread_id );

            $rows   = array();
            $closed = $viewer ? Better_Messages_Points_Reading::closed( wp_list_pluck( $messages, 'id' ), array( $viewer ) ) : array();

            foreach ( $messages as $message ) {
                $user_id = (int) $message->sender_id;

                if ( ! isset( $names[ $user_id ] ) ) {
                    $names[ $user_id ] = $this->name_of( $user_id, $overrides );
                }

                if ( isset( $closed[ (int) $message->id ] ) ) {
                    $rows[] = array(
                        'date_sent'   => $message->date_sent,
                        'user_id'     => $user_id,
                        'name'        => $names[ $user_id ],
                        'content'     => Better_Messages_Points_Reading::sentence(),
                        'attachments' => array(),
                    );

                    continue;
                }

                $rows[] = array(
                    'date_sent'   => $message->date_sent,
                    'user_id'     => $user_id,
                    'name'        => $names[ $user_id ],
                    'content'     => $this->content( $message->message ),
                    'attachments' => $this->attachments( $message->id, $thread_id ),
                );
            }

            return $rows;
        }

        private function content( $content ) {
            if ( strpos( $content, '<!-- BM-DELETED-MESSAGE -->' ) !== false ) {
                return __( 'This message was deleted', 'bp-better-messages' );
            }

            if ( strpos( $content, '<!-- BM-VOICE-MESSAGE-EXPIRED -->' ) !== false ) {
                return __( 'Voice message expired', 'bp-better-messages' );
            }

            return trim( preg_replace( '/<!--.*?-->/s', '', $this->readable_mentions( $content ) ) );
        }

        public function readable_mentions( $content ) {
            $readable = preg_replace(
                '/' . Better_Messages_Mentions::stored_span_pattern( '(-?\d+|all)' ) . '&gt;((?:(?!&lt;).)*?)&lt;\/span&gt;/s',
                '<span class="bm-mention" data-user-id="$1">$2</span>',
                (string) $content
            );

            return $readable === null ? $content : $readable;
        }

        private function attachments( $message_id, $thread_id ) {
            $attachments = Better_Messages()->functions->get_message_meta( $message_id, 'attachments', true );

            if ( ! is_array( $attachments ) || empty( $attachments ) ) return array();

            return Better_Messages()->network->of_files( $message_id, function () use ( $attachments, $message_id ) {
                return Better_Messages()->network->has_files_here( $message_id ) ? $this->name_files( $attachments ) : array_map( function ( $url ) {
                    return array( 'url' => '', 'name' => wp_basename( (string) $url ) );
                }, array_values( $attachments ) );
            } );
        }

        private function name_files( array $attachments ) {
            $is_private = Better_Messages()->network->own_settings()['attachmentsProxy'] === '1';
            $files      = array();

            foreach ( $attachments as $attachment_id => $url ) {
                $name = get_post_meta( $attachment_id, 'bp-better-messages-original-name', true );

                if ( empty( $name ) ) {
                    $original_url = wp_get_attachment_url( $attachment_id );
                    $name         = wp_basename( $original_url ? $original_url : $url );
                }

                $file_url  = $is_private ? '' : $url;
                $cloud_url = Better_Messages_Storage()->get_file_url( $attachment_id );

                if ( $cloud_url ) {
                    $file_url = $cloud_url === Better_Messages_Files()->get_proxy_url( (int) $attachment_id ) ? '' : $cloud_url;
                }

                if ( Better_Messages()->encryption->files()->is_encrypted( $attachment_id ) ) {
                    $file_url = '';
                }

                $files[] = array(
                    'url'  => $file_url,
                    'name' => $name,
                );
            }

            return $files;
        }

        private function plain_text( $content ) {
            $content = str_replace( array( '<br>', '<br/>', '<br />', '</p>' ), "\n", $content );
            $content = wp_strip_all_tags( $content );
            $content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );

            return trim( $content );
        }

        private function csv_cell( $value ) {
            $value = (string) $value;

            if ( $value === '' ) return $value;

            if ( strpos( "=+-@\t\r", substr( $value, 0, 1 ) ) !== false ) {
                return "'" . $value;
            }

            return $value;
        }

        private function exported_at( $format ) {
            return get_date_from_gmt( gmdate( 'Y-m-d H:i:s' ), $format );
        }

        private function date_format() {
            return get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        }

        private function messages_line( $total ) {
            return sprintf( _nx( '%s message', '%s messages', $total, 'Transcript export', 'bp-better-messages' ), number_format_i18n( $total ) );
        }

        private function write_head( $out, $format, $title, $options, $combined ) {
            if ( $format === 'csv' ) {
                fwrite( $out, "\xEF\xBB\xBF" );

                $header = array();

                if ( $combined ) {
                    $header[] = _x( 'Conversation', 'Transcript export', 'bp-better-messages' );
                }

                $header[] = _x( 'Date', 'Transcript export', 'bp-better-messages' );

                if ( $options['user_ids'] ) {
                    $header[] = _x( 'User ID', 'Transcript export', 'bp-better-messages' );
                }

                $header[] = _x( 'Name', 'Transcript export', 'bp-better-messages' );
                $header[] = _x( 'Message', 'Transcript export', 'bp-better-messages' );
                $header[] = _x( 'Attachments', 'Transcript export', 'bp-better-messages' );

                fputcsv( $out, $header, ',', '"', '\\' );
                return;
            }

            if ( $combined ) {
                $title = _x( 'Conversations', 'Transcript export', 'bp-better-messages' );
                $count = (int) $options['count'];
                $line  = sprintf( _nx( '%s conversation', '%s conversations', $count, 'Transcript export', 'bp-better-messages' ), number_format_i18n( $count ) );
            }

            if ( $format === 'txt' ) {
                if ( $combined ) {
                    fwrite( $out, $title . "\n" );
                    fwrite( $out, sprintf( _x( 'Exported %s', 'Transcript export', 'bp-better-messages' ), $this->exported_at( 'Y-m-d H:i' ) ) . "\n" );
                    fwrite( $out, $line . "\n\n" );
                }

                return;
            }

            fwrite( $out, '<!DOCTYPE html>' . "\n" );
            fwrite( $out, '<html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '">' . "\n" );
            fwrite( $out, '<head>' . "\n" );
            fwrite( $out, '<meta charset="utf-8">' . "\n" );
            fwrite( $out, '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n" );
            fwrite( $out, '<title>' . esc_html( $title ) . '</title>' . "\n" );
            fwrite( $out, '<style>' . $this->styles() . '</style>' . "\n" );
            fwrite( $out, '</head>' . "\n" );
            fwrite( $out, '<body>' . "\n" );
            fwrite( $out, '<div class="bm-transcript">' . "\n" );

            if ( $combined ) {
                fwrite( $out, '<header class="bm-transcript-head">' . "\n" );
                fwrite( $out, '<h1>' . esc_html( $title ) . '</h1>' . "\n" );
                fwrite( $out, '<p>' . esc_html( sprintf( _x( 'Exported %s', 'Transcript export', 'bp-better-messages' ), $this->exported_at( $this->date_format() ) ) ) . ' &middot; ' . esc_html( $line ) . '</p>' . "\n" );
                fwrite( $out, '</header>' . "\n" );
            }
        }

        private function write_tail( $out, $format ) {
            if ( $format !== 'html' ) return;

            fwrite( $out, '</div>' . "\n" );
            fwrite( $out, '</body>' . "\n" );
            fwrite( $out, '</html>' );
        }

        private function write_section_open( $out, $format, $title, $total, $combined ) {
            if ( $format === 'csv' ) return;

            if ( $format === 'txt' ) {
                if ( $combined ) {
                    fwrite( $out, str_repeat( '=', 60 ) . "\n" );
                    fwrite( $out, $title . "\n" );
                    fwrite( $out, $this->messages_line( $total ) . "\n\n" );
                } else {
                    fwrite( $out, $title . "\n" );
                    fwrite( $out, sprintf( _x( 'Exported %s', 'Transcript export', 'bp-better-messages' ), $this->exported_at( 'Y-m-d H:i' ) ) . "\n" );
                    fwrite( $out, $this->messages_line( $total ) . "\n\n" );
                }

                return;
            }

            if ( $combined ) {
                fwrite( $out, '<section class="bm-transcript-section">' . "\n" );
                fwrite( $out, '<header class="bm-transcript-section-head">' . "\n" );
                fwrite( $out, '<h2>' . esc_html( $title ) . '</h2>' . "\n" );
                fwrite( $out, '<p>' . esc_html( $this->messages_line( $total ) ) . '</p>' . "\n" );
                fwrite( $out, '</header>' . "\n" );
            } else {
                fwrite( $out, '<header class="bm-transcript-head">' . "\n" );
                fwrite( $out, '<h1>' . esc_html( $title ) . '</h1>' . "\n" );
                fwrite( $out, '<p>' . esc_html( sprintf( _x( 'Exported %s', 'Transcript export', 'bp-better-messages' ), $this->exported_at( $this->date_format() ) ) ) . ' &middot; ' );
                fwrite( $out, esc_html( $this->messages_line( $total ) ) . '</p>' . "\n" );
                fwrite( $out, '</header>' . "\n" );
            }

            if ( $total === 0 ) {
                fwrite( $out, '<p class="bm-transcript-empty">' . esc_html( _x( 'This conversation has no messages', 'Transcript export', 'bp-better-messages' ) ) . '</p>' . "\n" );
            }
        }

        private function write_section_close( $out, $format, $combined ) {
            if ( ! $combined ) return;

            if ( $format === 'txt' ) {
                fwrite( $out, "\n" );
            } else if ( $format === 'html' ) {
                fwrite( $out, '</section>' . "\n" );
            }
        }

        private function write_rows( $out, $format, $thread_id, $title, $options, $combined ) {
            $names  = array();
            $offset = 0;
            $limit  = 500;
            $label  = sprintf( '#%d %s', $thread_id, $title );

            while ( true ) {
                $rows = $this->rows( $thread_id, $offset, $limit, $names, $options['viewer'], $options['overrides'] );

                if ( empty( $rows ) ) break;

                foreach ( $rows as $row ) {
                    if ( $format === 'csv' ) {
                        $this->write_csv_row( $out, $row, $options, $combined ? $label : null );
                    } else if ( $format === 'html' ) {
                        $this->write_html_row( $out, $row, $options );
                    } else {
                        $this->write_text_row( $out, $row, $options );
                    }
                }

                if ( count( $rows ) < $limit ) break;

                $offset += $limit;
                flush();
            }
        }

        private function write_text_row( $out, $row, $options ) {
            $time  = get_date_from_gmt( $row['date_sent'], 'Y-m-d H:i' );
            $parts = explode( "\n", $this->plain_text( $row['content'] ) );
            $first = array_shift( $parts );

            $author = $options['user_ids']
                ? sprintf( '%s (#%d)', $row['name'], $row['user_id'] )
                : $row['name'];

            fwrite( $out, rtrim( sprintf( '[%s] %s: %s', $time, $author, $first ) ) . "\n" );

            foreach ( $parts as $part ) {
                fwrite( $out, '    ' . $part . "\n" );
            }

            foreach ( $row['attachments'] as $attachment ) {
                fwrite( $out, empty( $attachment['url'] )
                    ? '    ' . $attachment['name'] . "\n"
                    : '    ' . $attachment['name'] . ' — ' . $attachment['url'] . "\n" );
            }
        }

        private function write_csv_row( $out, $row, $options, $label ) {
            $files = array();

            foreach ( $row['attachments'] as $attachment ) {
                $files[] = empty( $attachment['url'] )
                    ? $attachment['name']
                    : $attachment['url'];
            }

            $line = array();

            if ( $label !== null ) {
                $line[] = $this->csv_cell( $label );
            }

            $line[] = get_date_from_gmt( $row['date_sent'], 'Y-m-d H:i:s' );

            if ( $options['user_ids'] ) {
                $line[] = $row['user_id'];
            }

            $line[] = $this->csv_cell( $row['name'] );
            $line[] = $this->csv_cell( $this->plain_text( $row['content'] ) );
            $line[] = $this->csv_cell( implode( ' ', $files ) );

            fputcsv( $out, $line, ',', '"', '\\' );
        }

        private function allowed_tags() {
            return array(
                'a'          => array( 'href' => true, 'target' => true, 'rel' => true ),
                'b'          => array(),
                'strong'     => array(),
                'i'          => array(),
                'em'         => array(),
                'u'          => array(),
                'br'         => array(),
                'p'          => array(),
                'span'       => array(),
                'strike'     => array(),
                'del'        => array(),
                'sub'        => array(),
                'sup'        => array(),
                'blockquote' => array(),
                'code'       => array(),
                'pre'        => array(),
            );
        }

        private function avatar_of( $user_id, $overrides ) {
            if ( isset( $overrides[ $user_id ]['avatar'] ) && is_string( $overrides[ $user_id ]['avatar'] ) && $overrides[ $user_id ]['avatar'] !== '' ) {
                return $overrides[ $user_id ]['avatar'];
            }

            return Better_Messages()->functions->get_avatar( $user_id, 100, array( 'html' => false ) );
        }

        private function write_html_row( $out, $row, $options ) {
            $time = get_date_from_gmt( $row['date_sent'], $this->date_format() );

            fwrite( $out, '<article class="bm-message">' . "\n" );

            if ( $options['avatars'] ) {
                $avatar = $this->avatar_of( $row['user_id'], $options['overrides'] );

                if ( ! empty( $avatar ) ) {
                    fwrite( $out, '<img class="bm-message-avatar" src="' . esc_url( $avatar ) . '" alt="" width="40" height="40">' . "\n" );
                } else {
                    fwrite( $out, '<span class="bm-message-avatar bm-message-avatar-empty">' . esc_html( mb_substr( $row['name'], 0, 1 ) ) . '</span>' . "\n" );
                }
            }

            fwrite( $out, '<div class="bm-message-body">' . "\n" );
            fwrite( $out, '<div class="bm-message-head">' );
            fwrite( $out, '<span class="bm-message-name">' . esc_html( $row['name'] ) . '</span>' );

            if ( $options['user_ids'] ) {
                fwrite( $out, '<span class="bm-message-uid">#' . (int) $row['user_id'] . '</span>' );
            }

            fwrite( $out, '<span class="bm-message-time">' . esc_html( $time ) . '</span>' );
            fwrite( $out, '</div>' . "\n" );
            fwrite( $out, '<div class="bm-message-text">' . nl2br( wp_kses( $row['content'], $this->allowed_tags() ) ) . '</div>' . "\n" );

            if ( ! empty( $row['attachments'] ) ) {
                fwrite( $out, '<div class="bm-message-files">' . "\n" );

                foreach ( $row['attachments'] as $attachment ) {
                    if ( empty( $attachment['url'] ) ) {
                        fwrite( $out, '<span class="bm-message-file">' . esc_html( $attachment['name'] ) . '</span>' . "\n" );
                        continue;
                    }

                    $extension = strtolower( pathinfo( $attachment['name'], PATHINFO_EXTENSION ) );

                    if ( in_array( $extension, array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ), true ) ) {
                        fwrite( $out, '<a href="' . esc_url( $attachment['url'] ) . '"><img src="' . esc_url( $attachment['url'] ) . '" alt="' . esc_attr( $attachment['name'] ) . '"></a>' . "\n" );
                    } else {
                        fwrite( $out, '<a href="' . esc_url( $attachment['url'] ) . '">' . esc_html( $attachment['name'] ) . '</a>' . "\n" );
                    }
                }

                fwrite( $out, '</div>' . "\n" );
            }

            fwrite( $out, '</div>' . "\n" );
            fwrite( $out, '</article>' . "\n" );
        }

        private function styles() {
            return '
body { margin: 0; background: #f6f7f9; color: #1d2327; font: 15px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
.bm-transcript { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
.bm-transcript-head { margin-bottom: 28px; padding-bottom: 20px; border-bottom: 1px solid #dcdfe4; }
.bm-transcript-head h1 { margin: 0 0 6px; font-size: 24px; line-height: 1.3; }
.bm-transcript-head p { margin: 0; color: #646970; font-size: 13px; }
.bm-transcript-section { margin-bottom: 40px; }
.bm-transcript-section-head { margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px solid #dcdfe4; }
.bm-transcript-section-head h2 { margin: 0 0 4px; font-size: 19px; line-height: 1.3; }
.bm-transcript-section-head p { margin: 0; color: #646970; font-size: 13px; }
.bm-transcript-empty { color: #646970; }
.bm-message { display: flex; gap: 12px; padding: 12px 0; }
.bm-message-avatar { flex: 0 0 auto; width: 40px; height: 40px; border-radius: 50%; object-fit: cover; background: #dcdfe4; }
.bm-message-avatar-empty { display: flex; align-items: center; justify-content: center; color: #646970; font-size: 16px; font-weight: 600; text-transform: uppercase; }
.bm-message-body { min-width: 0; flex: 1 1 auto; }
.bm-message-head { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
.bm-message-name { font-weight: 600; }
.bm-message-time { color: #8c8f94; font-size: 12px; }
.bm-message-uid { color: #8c8f94; font-size: 12px; font-variant-numeric: tabular-nums; }
.bm-message-text { margin-top: 2px; overflow-wrap: break-word; }
.bm-message-text p { margin: 0 0 8px; }
.bm-message-text p:last-child { margin-bottom: 0; }
.bm-message-files { margin-top: 8px; display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
.bm-message-files img { max-width: 320px; height: auto; border-radius: 8px; display: block; }
.bm-message-file { color: #646970; font-size: 13px; }
@media print { body { background: #fff; } .bm-transcript { max-width: none; padding: 0; } .bm-transcript-section { break-inside: auto; } }
';
        }
    }

endif;

function Better_Messages_Transcripts() {
    return Better_Messages_Transcripts::instance();
}
