<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Text' ) ) {
    final class WordPlus_SDK_Knowledge_Text
    {
        const PASSAGE = 1200;

        const STOPWORDS = array( 'a', 'about', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'com', 'de', 'did', 'do', 'does', 'en', 'for', 'from', 'has', 'have', 'how', 'i', 'in', 'is', 'it', 'la', 'me', 'my', 'of', 'on', 'or', 'our', 'that', 'the', 'this', 'to', 'und', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'www', 'you', 'your' );

        public static function sections_of_html( string $html ): array {
            if ( function_exists( 'has_blocks' ) && has_blocks( $html ) ) {
                $html = do_blocks( $html );
            }

            return self::sections_of_markup( strip_shortcodes( $html ) );
        }

        public static function sections_of_markup( string $html ): array {
            $html = (string) preg_replace( '#<(script|style|noscript|template|svg)\b[^>]*>.*?</\1>#is', ' ', $html );
            $html = (string) preg_replace_callback(
                '#<img\b[^>]*>#i',
                static function ( $image ) {
                    return preg_match( '#\balt\s*=\s*(?:"([^"]*)"|\'([^\']*)\')#i', $image[0], $alt ) ? "\n" . ( '' !== $alt[1] ? $alt[1] : ( $alt[2] ?? '' ) ) . "\n" : ' ';
                },
                $html
            );

            $parts    = (array) preg_split( '#<h([1-6])\b[^>]*>(.*?)</h\1>#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
            $sections = array(
                array(
                    'heading' => '',
                    'lines'   => self::lines( (string) $parts[0] ),
                ),
            );

            for ( $i = 1, $count = count( $parts ); $i < $count; $i += 3 ) {
                $sections[] = array(
                    'heading' => self::plain( (string) ( $parts[ $i + 1 ] ?? '' ) ),
                    'lines'   => self::lines( (string) ( $parts[ $i + 2 ] ?? '' ) ),
                );
            }

            return array_values(
                array_filter(
                    $sections,
                    static function ( $section ) {
                        return '' !== $section['heading'] || ! empty( $section['lines'] );
                    }
                )
            );
        }

        public static function text_of_html( string $html ): string {
            $out = array();

            foreach ( self::sections_of_html( $html ) as $section ) {
                if ( '' !== $section['heading'] ) {
                    $out[] = $section['heading'];
                }
                foreach ( $section['lines'] as $line ) {
                    $out[] = $line;
                }
            }

            return implode( "\n", $out );
        }

        public static function lines( string $html ): array {
            $html = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $html );
            $html = (string) preg_replace( '#<br\s*/?>|</(p|div|li|ul|ol|dl|dd|dt|blockquote|figure|figcaption|pre|tr|table|section|article|header|footer|aside|details|summary)>#i', "\n", $html );
            $html = (string) preg_replace( '#</t[dh]>#i', ' ', $html );

            $lines = array();
            foreach ( explode( "\n", html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) as $line ) {
                $line = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $line ) );
                if ( '' !== $line && '-' !== $line ) {
                    $lines[] = $line;
                }
            }

            return $lines;
        }

        private static function plain( string $html ): string {
            return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
        }

        public static function cut( array $sections ): array {
            $units = array();

            foreach ( $sections as $section ) {
                $heading = (string) ( $section['heading'] ?? '' );
                $lines   = (array) ( $section['lines'] ?? array() );
                $whole   = trim( ( '' !== $heading ? $heading . "\n" : '' ) . implode( "\n", $lines ) );

                if ( '' === $whole ) {
                    continue;
                }

                if ( mb_strlen( $whole ) <= self::PASSAGE ) {
                    $units[] = $whole;
                    continue;
                }

                $room  = max( 200, self::PASSAGE - mb_strlen( $heading ) - 1 );
                $piece = '';
                foreach ( $lines as $line ) {
                    foreach ( self::pieces( (string) $line, $room ) as $part ) {
                        if ( '' !== $piece && mb_strlen( $piece ) + 1 + mb_strlen( $part ) > $room ) {
                            $units[] = trim( ( '' !== $heading ? $heading . "\n" : '' ) . $piece );
                            $piece   = '';
                        }
                        $piece = '' === $piece ? $part : $piece . "\n" . $part;
                    }
                }
                if ( '' !== $piece ) {
                    $units[] = trim( ( '' !== $heading ? $heading . "\n" : '' ) . $piece );
                }
            }

            $passages = array();
            $current  = '';
            foreach ( $units as $unit ) {
                if ( '' === $current ) {
                    $current = $unit;
                } elseif ( mb_strlen( $current ) + 1 + mb_strlen( $unit ) <= self::PASSAGE ) {
                    $current .= "\n" . $unit;
                } else {
                    $passages[] = $current;
                    $current    = $unit;
                }
            }
            if ( '' !== $current ) {
                $passages[] = $current;
            }

            return $passages;
        }

        private static function pieces( string $line, int $room ): array {
            if ( mb_strlen( $line ) <= $room ) {
                return array( $line );
            }

            $pieces = array();
            $piece  = '';
            foreach ( (array) preg_split( '/(?<=[.!?。])\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $sentence ) {
                $sentence = (string) $sentence;
                if ( mb_strlen( $sentence ) > $room ) {
                    if ( '' !== $piece ) {
                        $pieces[] = $piece;
                        $piece    = '';
                    }
                    for ( $at = 0, $length = mb_strlen( $sentence ); $at < $length; $at += $room ) {
                        $pieces[] = mb_substr( $sentence, $at, $room );
                    }
                    continue;
                }
                if ( '' !== $piece && mb_strlen( $piece ) + 1 + mb_strlen( $sentence ) > $room ) {
                    $pieces[] = $piece;
                    $piece    = '';
                }
                $piece = '' === $piece ? $sentence : $piece . ' ' . $sentence;
            }
            if ( '' !== $piece ) {
                $pieces[] = $piece;
            }

            return $pieces;
        }

        public static function words( string $query ): array {
            $query = mb_strtolower( wp_strip_all_tags( $query ), 'UTF-8' );
            $query = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $query );
            $words = array();

            foreach ( (array) preg_split( '/\s+/u', trim( $query ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
                $word = (string) $word;
                if ( mb_strlen( $word ) <= 40 && ! in_array( $word, $words, true ) ) {
                    $words[] = $word;
                }
            }

            return array_slice( $words, 0, 12 );
        }
    }
}
