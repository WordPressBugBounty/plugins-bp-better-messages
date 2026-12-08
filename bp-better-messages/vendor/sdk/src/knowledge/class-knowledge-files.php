<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Files' ) ) {
    final class WordPlus_SDK_Knowledge_Files
    {
        private $owner;

        public function __construct( WordPlus_SDK_Knowledge_Owner $owner )
        {
            $this->owner = $owner;
        }

        public function folder()
        {
            return trim( (string) $this->owner->arg( 'files_folder' ), '/' );
        }

        private function code( $name )
        {
            return $this->owner->code( $name );
        }

        private function clean_name( string $name ): string
        {
            $name = sanitize_file_name( wp_basename( $name ) );
            $name = mb_substr( '' === $name ? 'file' : $name, -120 );

            return '.' === $name[0] ? 'file' . $name : $name;
        }

        private function with_extension( string $name, string $extension ): string
        {
            return '' === $extension || strtolower( substr( $name, -strlen( $extension ) ) ) === strtolower( $extension ) ? $name : $name . $extension;
        }

        private function remove_folder( string $dir ): void
        {
            if ( ! is_dir( $dir ) ) {
                return;
            }

            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

            ( new WP_Filesystem_Direct( null ) )->rmdir( $dir, true );
        }

        const KINDS = array( 'pdf', 'docx', 'odt', 'txt', 'md', 'csv' );

        const MAX = 20971520;

        const MOST = 400000;

        const TYPES = array(
            'pdf'  => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt'  => 'application/vnd.oasis.opendocument.text',
            'txt'  => 'text/plain',
            'md'   => 'text/plain',
            'csv'  => 'text/csv',
        );

        public function store( array $upload ) {
            $local = ! empty( $upload['local'] );
            $tmp   = (string) ( $upload['tmp_name'] ?? '' );
            if ( ! empty( $upload['error'] ) || '' === $tmp || ! is_file( $tmp ) || ( ! $local && ! is_uploaded_file( $tmp ) ) ) {
                return new WP_Error( $this->code( 'upload' ), __( 'The file did not arrive. Try again.', 'wordplus-sdk' ), array( 'status' => 400 ) );
            }

            $name = $this->clean_name( (string) ( $upload['name'] ?? 'file' ) );
            $ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
            $size = (int) filesize( $tmp );

            if ( ! in_array( $ext, self::KINDS, true ) || ! $this->is_kind( $tmp, $name ) ) {
                /* translators: %s: the file's name */
                return new WP_Error( $this->code( 'file_kind' ), sprintf( __( '%s cannot be read. Add a PDF, a Word file or a text file.', 'wordplus-sdk' ), $name ), array( 'status' => 415 ) );
            }
            if ( $size > self::MAX ) {
                /* translators: 1: the file's name, 2: the largest size, such as 20 MB */
                return new WP_Error( $this->code( 'file_size' ), sprintf( __( '%1$s is larger than %2$s.', 'wordplus-sdk' ), $name, size_format( self::MAX ) ), array( 'status' => 413 ) );
            }

            if ( ! function_exists( 'wp_handle_upload' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }

            $secret = wp_generate_password( 24, false, false );
            $folder = function ( $dirs ) {
                $dirs['subdir'] = '/' . $this->folder();
                $dirs['path']   = $dirs['basedir'] . '/' . $this->folder();
                $dirs['url']    = $dirs['baseurl'] . '/' . $this->folder();

                return $dirs;
            };
            $file   = array(
                'name'     => $name,
                'type'     => self::TYPES[ $ext ],
                'tmp_name' => $tmp,
                'error'    => 0,
                'size'     => $size,
            );
            $rules  = array(
                'test_form'                => false,
                'mimes'                    => self::TYPES,
                'unique_filename_callback' => function ( $dir, $base, $extension ) use ( $secret ) {
                    return $secret . '-' . $this->with_extension( (string) $base, (string) $extension );
                },
            );

            add_filter( 'upload_dir', $folder );
            try {
                $moved = $local ? wp_handle_sideload( $file, $rules ) : wp_handle_upload( $file, $rules );
            } finally {
                remove_filter( 'upload_dir', $folder );
            }
            if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
                return new WP_Error( $this->code( 'upload' ), __( 'The file could not be kept. Try again.', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $path   = (string) $moved['file'];
            $stored = wp_basename( $path );
            $this->protect( dirname( $path ) );

            $mimes = array(
                'pdf'  => 'application/pdf',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'odt'  => 'application/vnd.oasis.opendocument.text',
                'csv'  => 'text/csv',
                'md'   => 'text/markdown',
                'txt'  => 'text/plain',
            );

            return array(
                'name' => $name,
                'path' => $this->folder() . '/' . $stored,
                'mime' => $mimes[ $ext ],
                'size' => (int) filesize( $path ),
            );
        }

        private function is_kind( string $path, string $name ): bool {
            $check = wp_check_filetype_and_ext( $path, $name, self::TYPES );

            return ! empty( $check['ext'] ) && ! empty( $check['type'] ) && empty( $check['proper_filename'] );
        }

        private function path( string $relative ): ?string {
            if ( 0 !== strpos( $relative, $this->folder() . '/' ) || false !== strpos( $relative, '..' ) ) {
                return null;
            }

            $uploads = wp_upload_dir( null, false );

            return trailingslashit( $uploads['basedir'] ) . $relative;
        }

        public function delete( string $relative ): void {
            $path = $this->path( $relative );

            if ( null !== $path && is_file( $path ) ) {
                wp_delete_file( $path );
            }
        }

        public function text( string $relative, string $mime ) {
            $path = $this->path( $relative );

            if ( null === $path || ! is_readable( $path ) ) {
                return new WP_Error( $this->code( 'file_gone' ), __( 'The file is no longer on the site.', 'wordplus-sdk' ) );
            }

            switch ( $mime ) {
                case 'application/pdf':
                    $read = $this->pdf( (string) file_get_contents( $path ) );
                    break;
                case 'application/vnd.openxmlformats-officedocument.wordprocessingml.document':
                    $read = $this->docx( $path );
                    break;
                case 'application/vnd.oasis.opendocument.text':
                    $read = $this->odt( $path );
                    break;
                default:
                    $read = array(
                        'text'  => $this->utf8( (string) file_get_contents( $path ) ),
                        'pages' => 0,
                    );
            }

            if ( is_wp_error( $read ) ) {
                return $read;
            }

            $text = trim( (string) preg_replace( "/[ \t\x{00A0}]+/u", ' ', (string) $read['text'] ) );
            if ( '' === trim( str_replace( "\f", '', $text ) ) ) {
                return new WP_Error( $this->code( 'file_empty' ), __( 'No text found in this file. A scanned file holds pictures of its pages, not their words.', 'wordplus-sdk' ) );
            }

            return array(
                'text'  => mb_substr( $text, 0, self::MOST ),
                'pages' => (int) $read['pages'],
            );
        }

        private function utf8( string $text ): string {
            if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
                $text = substr( $text, 3 );
            }

            return mb_check_encoding( $text, 'UTF-8' ) ? $text : (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
        }

        private function docx( string $path ) {
            $xml = $this->zipped( $path, 'word/document.xml' );
            if ( is_wp_error( $xml ) ) {
                return $xml;
            }

            $xml   = (string) preg_replace( array( '#</w:p>#', '#<w:(tab|br|cr)\b[^>]*/>#' ), array( "\n", ' ' ), $xml );
            $app   = $this->zipped( $path, 'docProps/app.xml' );
            $pages = ! is_wp_error( $app ) && preg_match( '#<Pages>(\d+)</Pages>#', $app, $match ) ? (int) $match[1] : 0;

            return array(
                'text'  => html_entity_decode( wp_strip_all_tags( $xml ), ENT_QUOTES | ENT_XML1, 'UTF-8' ),
                'pages' => $pages,
            );
        }

        private function odt( string $path ) {
            $xml = $this->zipped( $path, 'content.xml' );
            if ( is_wp_error( $xml ) ) {
                return $xml;
            }

            $xml = (string) preg_replace( array( '#</text:(p|h)>#', '#<text:(tab|line-break|s)\b[^>]*/>#' ), array( "\n", ' ' ), $xml );

            return array(
                'text'  => html_entity_decode( wp_strip_all_tags( $xml ), ENT_QUOTES | ENT_XML1, 'UTF-8' ),
                'pages' => 0,
            );
        }

        private function zipped( string $path, string $name ) {
            if ( ! class_exists( 'ZipArchive' ) ) {
                return new WP_Error( $this->code( 'no_zip' ), __( 'This site cannot open Word files, as its PHP has no zip. Add the file as a PDF or as text.', 'wordplus-sdk' ) );
            }

            $zip = new ZipArchive();
            if ( true !== $zip->open( $path ) ) {
                return new WP_Error( $this->code( 'file_broken' ), __( 'The file could not be opened. Save it again and add it once more.', 'wordplus-sdk' ) );
            }

            $content = $zip->getFromName( $name );
            $zip->close();

            return false === $content ? new WP_Error( $this->code( 'file_broken' ), __( 'The file could not be opened. Save it again and add it once more.', 'wordplus-sdk' ) ) : (string) $content;
        }

        public function pdf( string $data ) {
            if ( 0 !== strpos( ltrim( substr( $data, 0, 1024 ) ), '%PDF' ) ) {
                return new WP_Error( $this->code( 'file_broken' ), __( 'The file could not be opened. Save it again and add it once more.', 'wordplus-sdk' ) );
            }
            if ( preg_match( '#/Encrypt\s+\d+\s+\d+\s+R#', $data ) ) {
                return new WP_Error( $this->code( 'file_locked' ), __( 'The PDF is locked with a password. Add a copy without one.', 'wordplus-sdk' ) );
            }

            $objects = $this->pdf_objects( $data );
            $fonts   = $this->pdf_fonts( $objects );
            $pages   = $this->pdf_pages( $objects );
            $texts   = array();

            foreach ( $pages as $page ) {
                $resources = $this->pdf_page_fonts( $objects, $page );
                $content   = '';
                foreach ( $this->pdf_refs( $this->pdf_value( $objects[ $page ]['dict'], 'Contents' ) ) as $ref ) {
                    $content .= "\n" . (string) $this->pdf_stream( $objects, $ref );
                }
                $texts[] = $this->pdf_text( $content, $resources, $fonts );
            }

            return array(
                'text'  => implode( "\f", $texts ),
                'pages' => count( $pages ),
            );
        }

        private function pdf_objects( string $data ): array {
            $objects = array();

            if ( ! preg_match_all( '/(?<![0-9])(\d+)\s+(\d+)\s+obj\b/', $data, $heads, PREG_OFFSET_CAPTURE ) ) {
                return $objects;
            }

            $after = 0;
            foreach ( $heads[0] as $i => $head ) {
                $start = (int) $head[1] + strlen( (string) $head[0] );
                $end   = strpos( $data, 'endobj', $start );
                if ( false === $end || (int) $head[1] < $after ) {
                    continue;
                }
                $after = $end;
                $body   = substr( $data, $start, $end - $start );
                $stream = null;
                $at     = strpos( $body, 'stream' );
                if ( false !== $at && preg_match( '/stream\r?\n/A', $body, $match, 0, $at ) ) {
                    $from   = $at + strlen( $match[0] );
                    $until  = strrpos( $body, 'endstream' );
                    $stream = false === $until ? substr( $body, $from ) : substr( $body, $from, $until - $from );
                    $body   = substr( $body, 0, $at );
                }
                $objects[ (int) $heads[1][ $i ][0] ] = array(
                    'dict'   => $body,
                    'stream' => $stream,
                );
            }

            foreach ( $objects as $object ) {
                if ( null === $object['stream'] || ! preg_match( '#/Type\s*/ObjStm\b#', $object['dict'] ) ) {
                    continue;
                }
                $packed = $this->pdf_decode( $object );
                $first  = (int) $this->pdf_value( $object['dict'], 'First' );
                if ( null === $packed || $first <= 0 ) {
                    continue;
                }
                $numbers = preg_split( '/\s+/', trim( substr( $packed, 0, $first ) ) );
                $count   = count( $numbers );
                for ( $i = 0; $i + 1 < $count; $i += 2 ) {
                    $offset = $first + (int) $numbers[ $i + 1 ];
                    $next   = $i + 3 < $count ? $first + (int) $numbers[ $i + 3 ] : strlen( $packed );
                    $number = (int) $numbers[ $i ];
                    if ( ! isset( $objects[ $number ] ) ) {
                        $objects[ $number ] = array(
                            'dict'   => substr( $packed, $offset, $next - $offset ),
                            'stream' => null,
                        );
                    }
                }
            }

            return $objects;
        }

        private function pdf_value( string $dict, string $key ): string {
            if ( ! preg_match( '#/' . preg_quote( $key, '#' ) . '(?![A-Za-z0-9])\s*#', $dict, $match, PREG_OFFSET_CAPTURE ) ) {
                return '';
            }

            $at   = (int) $match[0][1] + strlen( (string) $match[0][0] );
            $rest = substr( $dict, $at );

            if ( preg_match( '/\A\d+\s+\d+\s+R/', $rest, $ref ) ) {
                return $ref[0];
            }
            foreach ( array( '[' => ']', '<<' => '>>' ) as $open => $close ) {
                if ( 0 === strpos( $rest, $open ) ) {
                    $depth = 0;
                    $size  = strlen( $rest );
                    for ( $i = 0; $i < $size; $i++ ) {
                        if ( substr( $rest, $i, strlen( $open ) ) === $open ) {
                            ++$depth;
                            $i += strlen( $open ) - 1;
                        } elseif ( substr( $rest, $i, strlen( $close ) ) === $close ) {
                            --$depth;
                            $i += strlen( $close ) - 1;
                            if ( 0 === $depth ) {
                                return substr( $rest, 0, $i + 1 );
                            }
                        }
                    }
                    return $rest;
                }
            }

            return preg_match( '#\A(/?[^\s/<>\[\]()]+)#', $rest, $plain ) ? $plain[1] : '';
        }

        private function pdf_refs( string $value ): array {
            preg_match_all( '/(\d+)\s+\d+\s+R/', $value, $refs );

            return array_map( 'intval', $refs[1] );
        }

        private function pdf_stream( array $objects, int $number ): ?string {
            return isset( $objects[ $number ] ) ? $this->pdf_decode( $objects[ $number ] ) : null;
        }

        private function pdf_decode( array $object ): ?string {
            if ( null === $object['stream'] ) {
                return null;
            }

            $filter = $this->pdf_value( $object['dict'], 'Filter' );
            if ( '' === $filter ) {
                return $object['stream'];
            }
            if ( ! preg_match( '#^\[?\s*/FlateDecode\s*\]?$#', trim( $filter ) ) ) {
                return null;
            }

            $data = @gzuncompress( $object['stream'] );
            if ( false === $data ) {
                $data = @gzinflate( substr( $object['stream'], 2 ) );
            }

            return false === $data ? null : $data;
        }

        private function pdf_pages( array $objects ): array {
            $root = null;
            foreach ( $objects as $number => $object ) {
                if ( preg_match( '#/Type\s*/Catalog\b#', $object['dict'] ) ) {
                    $root = $this->pdf_refs( $this->pdf_value( $object['dict'], 'Pages' ) )[0] ?? null;
                    break;
                }
            }

            $pages = array();
            $seen  = array();
            $walk  = function ( $number ) use ( &$walk, &$pages, &$seen, $objects ) {
                if ( isset( $seen[ $number ] ) || ! isset( $objects[ $number ] ) || count( $seen ) > 20000 ) {
                    return;
                }
                $seen[ $number ] = true;
                $dict            = $objects[ $number ]['dict'];
                if ( preg_match( '#/Type\s*/Pages\b#', $dict ) ) {
                    foreach ( $this->pdf_refs( $this->pdf_value( $dict, 'Kids' ) ) as $kid ) {
                        $walk( $kid );
                    }
                } elseif ( preg_match( '#/Type\s*/Page\b#', $dict ) ) {
                    $pages[] = $number;
                }
            };

            if ( null !== $root ) {
                $walk( $root );
            }

            if ( empty( $pages ) ) {
                foreach ( $objects as $number => $object ) {
                    if ( preg_match( '#/Type\s*/Page\b#', $object['dict'] ) ) {
                        $pages[] = $number;
                    }
                }
            }

            return $pages;
        }

        private function pdf_page_fonts( array $objects, int $page ): array {
            $number = $page;

            for ( $depth = 0; $depth < 32 && isset( $objects[ $number ] ); $depth++ ) {
                $resources = $this->pdf_value( $objects[ $number ]['dict'], 'Resources' );
                $refs      = $this->pdf_refs( $resources );
                if ( preg_match( '/\A\d+\s+\d+\s+R\z/', trim( $resources ) ) && isset( $objects[ $refs[0] ] ) ) {
                    $resources = $objects[ $refs[0] ]['dict'];
                }
                if ( '' !== $resources ) {
                    $fonts = $this->pdf_value( $resources, 'Font' );
                    $refs  = $this->pdf_refs( $fonts );
                    if ( preg_match( '/\A\d+\s+\d+\s+R\z/', trim( $fonts ) ) && isset( $objects[ $refs[0] ] ) ) {
                        $fonts = $objects[ $refs[0] ]['dict'];
                    }
                    preg_match_all( '#/([^\s/<>\[\]()]+)\s+(\d+)\s+\d+\s+R#', $fonts, $pairs, PREG_SET_ORDER );
                    $named = array();
                    foreach ( $pairs as $pair ) {
                        $named[ $pair[1] ] = (int) $pair[2];
                    }
                    return $named;
                }
                $parent = $this->pdf_refs( $this->pdf_value( $objects[ $number ]['dict'], 'Parent' ) );
                if ( empty( $parent ) ) {
                    break;
                }
                $number = $parent[0];
            }

            return array();
        }

        private function pdf_fonts( array $objects ): array {
            $fonts = array();

            foreach ( $objects as $number => $object ) {
                if ( ! preg_match( '#/Type\s*/Font\b#', $object['dict'] ) ) {
                    continue;
                }
                $refs   = $this->pdf_refs( $this->pdf_value( $object['dict'], 'ToUnicode' ) );
                $cmap   = empty( $refs ) ? null : $this->pdf_stream( $objects, $refs[0] );
                $type0  = (bool) preg_match( '#/Subtype\s*/Type0\b#', $object['dict'] );
                $parsed = null === $cmap ? array(
                    'bytes' => $type0 ? 2 : 1,
                    'map'   => array(),
                ) : $this->pdf_cmap( $cmap );

                $fonts[ $number ] = $parsed + array( 'type0' => $type0 );
            }

            return $fonts;
        }

        private function pdf_cmap( string $cmap ): array {
            $map   = array();
            $bytes = 1;

            if ( preg_match( '#begincodespacerange\s*<([0-9A-Fa-f]+)>#', $cmap, $space ) ) {
                $bytes = max( 1, (int) ( strlen( $space[1] ) / 2 ) );
            }

            preg_match_all( '#beginbfchar(.*?)endbfchar#s', $cmap, $blocks );
            foreach ( $blocks[1] as $block ) {
                preg_match_all( '#<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>#', $block, $pairs, PREG_SET_ORDER );
                foreach ( $pairs as $pair ) {
                    $map[ hexdec( $pair[1] ) ] = $this->utf16( $pair[2] );
                }
            }

            preg_match_all( '#beginbfrange(.*?)endbfrange#s', $cmap, $blocks );
            foreach ( $blocks[1] as $block ) {
                preg_match_all( '#<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]*>|\[[^\]]*\])#', $block, $ranges, PREG_SET_ORDER );
                foreach ( $ranges as $range ) {
                    $from = (int) hexdec( $range[1] );
                    $to   = min( (int) hexdec( $range[2] ), $from + 65535 );
                    if ( '[' === $range[3][0] ) {
                        preg_match_all( '#<([0-9A-Fa-f]*)>#', $range[3], $each );
                        foreach ( $each[1] as $i => $hex ) {
                            $map[ $from + $i ] = $this->utf16( $hex );
                        }
                        continue;
                    }
                    $start = (int) hexdec( trim( $range[3], '<>' ) );
                    for ( $code = $from; $code <= $to; $code++ ) {
                        $map[ $code ] = $this->utf16( str_pad( dechex( $start + $code - $from ), 4, '0', STR_PAD_LEFT ) );
                    }
                }
            }

            return array(
                'bytes' => $bytes,
                'map'   => $map,
            );
        }

        private function utf16( string $hex ): string {
            if ( '' === $hex || strlen( $hex ) % 2 ) {
                return '';
            }

            $bytes = (string) hex2bin( strlen( $hex ) % 4 ? '00' . $hex : $hex );

            return (string) mb_convert_encoding( $bytes, 'UTF-8', 'UTF-16BE' );
        }

        private function pdf_text( string $content, array $resources, array $fonts ): string {
            $out   = '';
            $stack = array();
            $font  = null;
            $size  = strlen( $content );
            $i     = 0;

            $show = function ( string $bytes ) use ( &$font ) {
                return $this->pdf_letters( $bytes, $font );
            };

            $line = null;

            while ( $i < $size ) {
                $char = $content[ $i ];

                if ( false !== strpos( " \t\r\n\f\0", $char ) ) {
                    ++$i;
                    continue;
                }
                if ( '%' === $char ) {
                    $eol = strcspn( $content, "\r\n", $i );
                    $i  += $eol;
                    continue;
                }
                if ( '(' === $char ) {
                    $stack[] = array( 's', $this->pdf_literal( $content, $i ) );
                    continue;
                }
                if ( '<' === $char && '<' !== ( $content[ $i + 1 ] ?? '' ) ) {
                    $end     = strpos( $content, '>', $i );
                    $end     = false === $end ? $size : $end;
                    $hex     = (string) preg_replace( '/[^0-9A-Fa-f]/', '', substr( $content, $i + 1, $end - $i - 1 ) );
                    $stack[] = array( 's', (string) hex2bin( strlen( $hex ) % 2 ? $hex . '0' : $hex ) );
                    $i       = $end + 1;
                    continue;
                }
                if ( '<' === $char || '>' === $char ) {
                    $i += 2;
                    continue;
                }
                if ( '[' === $char || ']' === $char ) {
                    $stack[] = array( $char, '' );
                    ++$i;
                    continue;
                }
                if ( '/' === $char ) {
                    $len     = strcspn( $content, " \t\r\n\f/[]<>()%", $i + 1 );
                    $stack[] = array( 'n', substr( $content, $i + 1, $len ) );
                    $i      += $len + 1;
                    continue;
                }

                $len  = max( 1, strcspn( $content, " \t\r\n\f/[]<>()%", $i ) );
                $word = substr( $content, $i, $len );
                $i   += $len;

                if ( is_numeric( $word ) ) {
                    $stack[] = array( 'd', (float) $word );
                    continue;
                }

                switch ( $word ) {
                    case 'BI':
                        $end = strpos( $content, 'EI', $i );
                        $i   = false === $end ? $size : $end + 2;
                        break;
                    case 'Tf':
                        $name = $stack[ count( $stack ) - 2 ][1] ?? '';
                        $font = isset( $resources[ $name ], $fonts[ $resources[ $name ] ] ) ? $fonts[ $resources[ $name ] ] : null;
                        break;
                    case 'Tj':
                    case "'":
                    case '"':
                        if ( "'" === $word || '"' === $word ) {
                            $out .= "\n";
                        }
                        $last = end( $stack );
                        if ( $last && 's' === $last[0] ) {
                            $out .= $show( (string) $last[1] );
                        }
                        break;
                    case 'TJ':
                        $open = 0;
                        foreach ( $stack as $at => $token ) {
                            if ( '[' === $token[0] ) {
                                $open = $at;
                            }
                        }
                        foreach ( array_slice( $stack, $open + 1 ) as $token ) {
                            if ( 's' === $token[0] ) {
                                $out .= $show( (string) $token[1] );
                            } elseif ( 'd' === $token[0] && $token[1] < -250 ) {
                                $out .= ' ';
                            }
                        }
                        break;
                    case 'Td':
                    case 'TD':
                        $y    = $stack[ count( $stack ) - 1 ][1] ?? 0;
                        $out .= 0.0 !== (float) $y ? "\n" : ' ';
                        break;
                    case 'T*':
                        $out .= "\n";
                        break;
                    case 'Tm':
                        $y    = (float) ( $stack[ count( $stack ) - 1 ][1] ?? 0 );
                        $out .= null === $line || abs( $y - $line ) > 1 ? "\n" : ' ';
                        $line = $y;
                        break;
                    case 'ET':
                        $out .= ' ';
                        break;
                }

                if ( ! is_numeric( $word ) ) {
                    $stack = array();
                }
            }

            $lines = array();
            foreach ( explode( "\n", $out ) as $line ) {
                $line = trim( (string) preg_replace( '/\s+/u', ' ', $line ) );
                if ( '' !== $line ) {
                    $lines[] = $line;
                }
            }

            return implode( "\n", $lines );
        }

        private function pdf_literal( string $content, int &$i ): string {
            $size  = strlen( $content );
            $depth = 0;
            $out   = '';

            for ( ++$i; $i < $size; $i++ ) {
                $char = $content[ $i ];
                if ( '\\' === $char ) {
                    $next = $content[ $i + 1 ] ?? '';
                    $i++;
                    $escapes = array(
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        'b' => "\x08",
                        'f' => "\f",
                    );
                    if ( isset( $escapes[ $next ] ) ) {
                        $out .= $escapes[ $next ];
                    } elseif ( '' !== $next && $next >= '0' && $next <= '7' ) {
                        $octal = $next;
                        while ( strlen( $octal ) < 3 && isset( $content[ $i + 1 ] ) && $content[ $i + 1 ] >= '0' && $content[ $i + 1 ] <= '7' ) {
                            $octal .= $content[ ++$i ];
                        }
                        $out .= chr( octdec( $octal ) & 0xFF );
                    } elseif ( "\r" === $next || "\n" === $next ) {
                        if ( "\r" === $next && "\n" === ( $content[ $i + 1 ] ?? '' ) ) {
                            $i++;
                        }
                    } else {
                        $out .= $next;
                    }
                    continue;
                }
                if ( '(' === $char ) {
                    ++$depth;
                } elseif ( ')' === $char ) {
                    if ( 0 === $depth ) {
                        ++$i;
                        return $out;
                    }
                    --$depth;
                }
                $out .= $char;
            }

            return $out;
        }

        private function pdf_letters( string $bytes, ?array $font ): string {
            if ( 0 === strpos( $bytes, "\xFE\xFF" ) ) {
                return (string) mb_convert_encoding( substr( $bytes, 2 ), 'UTF-8', 'UTF-16BE' );
            }

            if ( null === $font || empty( $font['map'] ) ) {
                return $font && ! empty( $font['type0'] ) ? '' : (string) mb_convert_encoding( $bytes, 'UTF-8', 'Windows-1252' );
            }

            $out  = '';
            $step = max( 1, (int) $font['bytes'] );
            for ( $at = 0, $length = strlen( $bytes ); $at < $length; $at += $step ) {
                $code = 0;
                for ( $b = 0; $b < $step && $at + $b < $length; $b++ ) {
                    $code = ( $code << 8 ) | ord( $bytes[ $at + $b ] );
                }
                $out .= $font['map'][ $code ] ?? '';
            }

            return $out;
        }

        private function protect( string $dir ): void {
            if ( ! is_file( $dir . '/index.php' ) ) {
                file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
            }
            if ( ! is_file( $dir . '/.htaccess' ) ) {
                file_put_contents( $dir . '/.htaccess', "Require all denied\n" );
            }
            if ( ! is_file( $dir . '/web.config' ) ) {
                file_put_contents( $dir . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n<system.webServer>\n<security>\n<authorization>\n<remove users=\"*\" roles=\"\" verbs=\"\" />\n<add accessType=\"Deny\" users=\"*\" />\n</authorization>\n<requestFiltering>\n<fileExtensions allowUnlisted=\"false\" />\n</requestFiltering>\n</security>\n</system.webServer>\n</configuration>\n" );
            }
        }

        public function uninstall(): void {
            $uploads = wp_upload_dir( null, false );

            $this->remove_folder( trailingslashit( $uploads['basedir'] ) . $this->folder() );
        }
    }
}
