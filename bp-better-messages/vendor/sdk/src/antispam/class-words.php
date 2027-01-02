<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Antispam_Words' ) ) {
    final class WordPlus_SDK_Antispam_Words
    {
        const ENTRY_MOST = 100;

        const LIST_MOST = 1000;

        const STAND_INS = array(
            'a' => '4@',
            'e' => '3',
            'i' => '1',
            'l' => '1',
            'o' => '0',
            's' => '5$',
            't' => '7',
        );

        const LOOK_ALIKES = array(
            'а' => 'a', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'с' => 'c', 'у' => 'y', 'х' => 'x', 'і' => 'i', 'ј' => 'j',
            'ѕ' => 's', 'ԁ' => 'd', 'к' => 'k', 'α' => 'a', 'ε' => 'e', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o',
            'ρ' => 'p', 'τ' => 't', 'υ' => 'u', 'χ' => 'x',
        );

        const LETTERS = array(
            'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th', 'ı' => 'i',
            'ŀ' => 'l', 'ё' => 'е',
        );

        const IN_WORD = '[\p{L}\p{N}\p{M}]';

        const UNSPACED = '/^[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]$/u';

        const SPACER = '[ \t.\-_*+~·•|\/\\\\:]{1,3}';

        private static $patterns = array();

        public static function find( $text, $list, $limit = 0 )
        {
            $text = self::fold( implode( "\n", array_map( 'strval', (array) $text ) ) );

            if ( '' === $text ) {
                return array();
            }

            $found = array();

            foreach ( self::patterns( $list ) as $entry ) {
                if ( ! preg_match_all( $entry[1], $text, $matches ) ) {
                    continue;
                }

                foreach ( $matches[0] as $match ) {
                    if ( 1 === preg_match( '/\p{L}/u', $match ) ) {
                        $found[] = $entry[0];
                        break;
                    }
                }

                if ( $limit > 0 && count( $found ) >= $limit ) {
                    break;
                }
            }

            return $found;
        }

        public static function clean( $raw, $most = self::LIST_MOST )
        {
            $lines = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw );
            $out   = array();

            foreach ( (array) $lines as $line ) {
                if ( ! is_scalar( $line ) ) {
                    continue;
                }

                $line = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $line ) ) );
                $line = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, self::ENTRY_MOST, 'UTF-8' ) : substr( $line, 0, self::ENTRY_MOST );
                $key  = self::fold( trim( $line, '* ' ) );

                if ( '' === $key || isset( $out[ $key ] ) ) {
                    continue;
                }

                $out[ $key ] = $line;

                if ( count( $out ) >= max( 1, (int) $most ) ) {
                    break;
                }
            }

            return array_values( $out );
        }

        public static function fold( $text )
        {
            $text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            if ( class_exists( 'Normalizer' ) ) {
                $normal = Normalizer::normalize( $text, Normalizer::FORM_KC );
                $text   = is_string( $normal ) ? $normal : $text;
            }

            $text = (string) preg_replace( '/[\x{00AD}\x{034F}\x{180E}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', '', $text );
            $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );

            if ( class_exists( 'Normalizer' ) ) {
                $apart = Normalizer::normalize( $text, Normalizer::FORM_D );

                if ( is_string( $apart ) ) {
                    $bare   = preg_replace( '/(?<=[\p{Latin}\p{Greek}])\p{Mn}+/u', '', $apart );
                    $joined = is_string( $bare ) ? Normalizer::normalize( $bare, Normalizer::FORM_C ) : false;
                    $text   = is_string( $joined ) ? $joined : $text;
                }
            } elseif ( function_exists( 'remove_accents' ) ) {
                $bare = preg_replace_callback( '/[\p{Latin}\p{M}]+/u', function ( $word ) {
                    return remove_accents( $word[0] );
                }, $text );
                $text = is_string( $bare ) ? $bare : $text;
            }

            $text = strtr( $text, self::LETTERS );

            $mixed = preg_replace_callback( '/[\p{L}\p{N}\p{M}]+/u', function ( $word ) {
                return 1 === preg_match( '/\p{Latin}/u', $word[0] ) && 1 === preg_match( '/[\p{Cyrillic}\p{Greek}]/u', $word[0] )
                    ? strtr( $word[0], self::LOOK_ALIKES )
                    : $word[0];
            }, $text );
            $text  = is_string( $mixed ) ? $mixed : $text;

            return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
        }

        private static function patterns( $list )
        {
            $lines = self::clean( $list );
            $key   = md5( implode( "\n", $lines ) );

            if ( isset( self::$patterns[ $key ] ) ) {
                return self::$patterns[ $key ];
            }

            $patterns = array();

            foreach ( $lines as $line ) {
                $pattern = self::pattern( $line );

                if ( '' !== $pattern ) {
                    $patterns[] = array( $line, $pattern );
                }
            }

            if ( count( self::$patterns ) > 8 ) {
                self::$patterns = array();
            }

            return self::$patterns[ $key ] = $patterns;
        }

        private static function pattern( $entry )
        {
            $starts = '*' === substr( $entry, 0, 1 );
            $ends   = '*' === substr( $entry, -1 );
            $word   = self::fold( trim( $entry, '* ' ) );

            if ( '' === $word ) {
                return '';
            }

            $chars = preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY );
            $solid = '';
            $count = count( $chars );

            for ( $i = 0; $i < $count; $i += $run ) {
                $run = 1;
                while ( $i + $run < $count && $chars[ $i + $run ] === $chars[ $i ] ) {
                    $run++;
                }

                if ( ' ' === $chars[ $i ] ) {
                    $solid .= '[^\p{L}\p{N}]+';
                    continue;
                }

                $solid .= '(?:' . self::char( $chars[ $i ] ) . ')' . ( 1 === $run ? '+' : '{' . $run . ',}' );
            }

            $body = $solid;

            if ( ! $starts && ! $ends && $count >= 3 && 1 === preg_match( '/^\p{L}+$/u', $word ) && 1 !== preg_match( self::UNSPACED, $chars[0] ) ) {
                $body = '(?:' . $solid . '|' . implode( self::SPACER, array_map( array( __CLASS__, 'char' ), $chars ) ) . ')';
            }

            $first = $chars[0];
            $last  = $chars[ $count - 1 ];
            $edge  = function ( $char ) {
                return 1 === preg_match( '/^' . self::IN_WORD . '$/u', $char ) && 1 !== preg_match( self::UNSPACED, $char );
            };

            $pattern = ( $starts ? self::IN_WORD . '*' : '' ) . $body . ( $ends ? self::IN_WORD . '*' : '' );

            if ( $starts || $edge( $first ) ) {
                $pattern = '(?<!' . self::IN_WORD . ')' . $pattern;
            }

            if ( $ends || $edge( $last ) ) {
                $pattern .= '(?!' . self::IN_WORD . ')';
            }

            return '/' . $pattern . '/u';
        }

        private static function char( $char )
        {
            return isset( self::STAND_INS[ $char ] )
                ? '[' . preg_quote( $char . self::STAND_INS[ $char ], '/' ) . ']'
                : preg_quote( $char, '/' );
        }
    }
}
