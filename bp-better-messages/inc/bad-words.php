<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Bad_Words' ) ) :

    class Better_Messages_Bad_Words {

        const RULE = '2';

        const STAR = "\u{FDD0}";
        const ANY  = "\u{FDD1}";

        const LETTER      = '[\p{L}\p{N}_]';
        const UNSPACED    = '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u';
        const PUNCTUATION = '\s.,;:!?¡¿…\'"‘’‚“”„«»\-‐-―。、';

        const REGEX_LINE = '~^\s*/(.*[^\s/].*)/i?\s*$~u';

        const BACKTRACKS = 1000000;

        private static $compiled = array();

        public static function find( $text, $list ) {
            $text  = self::normalize( (string) $text );
            $found = array();

            if ( $text === '' ) {
                return $found;
            }

            foreach ( self::compile( (string) $list ) as $group ) {
                $patterns = array_column( $group, 'pattern' );
                $any      = ! empty( $patterns ) && preg_match( '/' . implode( '|', $patterns ) . '/iu', $text ) !== 0;

                foreach ( $group as $entry ) {
                    if ( isset( $entry['regex'] ) ? self::run( $entry['regex'], $text ) === 1 : $any && preg_match( '/' . $entry['pattern'] . '/iu', $text ) === 1 ) {
                        $found[] = $entry['word'];
                    }
                }
            }

            return $found;
        }

        public static function shown( $line, $text ) {
            $entry = self::parse( $line );

            if ( isset( $entry['regex'] ) ) {
                $match = '';
                self::run( $entry['regex'], self::normalize( (string) $text ), $match );
                $match = trim( $match );

                return mb_strlen( $match ) > 60 ? mb_substr( $match, 0, 60 ) . '…' : $match;
            }

            return preg_replace( '/\\\\([*?])/', '$1', self::without_slash_escape( trim( $line ) ) );
        }

        public static function is_regex( $line ) {
            return preg_match( self::REGEX_LINE, (string) $line ) === 1;
        }

        public static function has_regex( $list ) {
            return strpos( $list, '/' ) !== false && count( array_filter( explode( "\n", $list ), array( __CLASS__, 'is_regex' ) ) ) > 0;
        }

        public static function left_out( $list ) {
            $left = array( 'broken' => array(), 'everything' => array() );

            foreach ( explode( "\n", (string) $list ) as $line ) {
                $entry   = self::is_regex( $line ) ? self::parse( $line ) : null;
                $problem = $entry === null ? '' : self::problem( $entry['regex'] );

                if ( $problem !== '' ) {
                    $left[ $problem ][] = trim( $line );
                }
            }

            return $left;
        }

        public static function upgrade_settings( $settings ) {
            if ( ! is_array( $settings ) || isset( $settings['badWordsRule'] ) ) {
                return $settings;
            }

            foreach ( array( 'badWordsList', 'badWordsHoldList' ) as $key ) {
                if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
                    $settings[ $key ] = self::as_signs( $settings[ $key ] );
                }
            }

            $settings['badWordsRule'] = self::RULE;

            return $settings;
        }

        private static function as_signs( $list ) {
            if ( strpbrk( $list, '*?/' ) === false ) {
                return $list;
            }

            $lines = explode( "\n", $list );

            foreach ( $lines as $i => $line ) {
                if ( strpbrk( $line, '*?/' ) === false ) {
                    continue;
                }

                if ( self::is_regex( $line ) || self::without_slash_escape( $line ) !== $line ) {
                    $line = '\\' . ltrim( $line );
                }

                $entry = self::parse( $line );

                if ( $entry !== null && ( $entry['wild'] || preg_match( '/\\\\[*?]/', $line ) === 1 ) ) {
                    $line = preg_replace( '/[*?]/', '\\\\$0', $line );
                }

                $lines[ $i ] = $line;
            }

            return implode( "\n", $lines );
        }

        public static function clean( $list ) {
            $list = wp_check_invalid_utf8( str_replace( array( "\r\n", "\r" ), "\n", (string) $list ) );

            return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $list ) );
        }

        private static function normalize( $text ) {
            if ( class_exists( 'Normalizer' ) ) {
                $normalized = Normalizer::normalize( $text, Normalizer::FORM_KC );

                if ( is_string( $normalized ) ) {
                    $text = $normalized;
                }
            }

            $text      = self::without_hidden( $text );
            $collapsed = preg_replace( '/\s+/u', ' ', $text );

            return trim( is_string( $collapsed ) ? $collapsed : $text );
        }

        private static function without_hidden( $text ) {
            $stripped = preg_replace( '/[\x{00AD}\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}]/u', '', $text );

            return is_string( $stripped ) ? $stripped : $text;
        }

        private static function without_slash_escape( $line ) {
            $plain = preg_replace( '~^(\s*)\\\\(?=\\\\*/.*[^\s/].*/i?\s*$)~u', '$1', $line );

            return is_string( $plain ) ? $plain : $line;
        }

        private static function is_letter( $char ) {
            return preg_match( '/^[\p{L}\p{N}]$/u', $char ) === 1;
        }

        private static function has_edge( $char ) {
            return preg_match( '/^' . self::LETTER . '$/u', $char ) === 1 && preg_match( self::UNSPACED, $char ) !== 1;
        }

        private static function parse( $line ) {
            $line = (string) $line;

            if ( preg_match( self::REGEX_LINE, $line, $parts ) === 1 ) {
                return array( 'regex' => self::without_hidden( $parts[1] ), 'wild' => false );
            }

            $text = self::normalize( preg_replace_callback( '/\\\\([*?])|[*?]/', function ( $match ) {
                return isset( $match[1] ) ? $match[1] : ( $match[0] === '*' ? self::STAR : self::ANY );
            }, self::without_slash_escape( $line ) ) );

            if ( strpos( $text, self::STAR ) !== false || strpos( $text, self::ANY ) !== false ) {
                $text = self::wildcards( $text );
            }

            if ( $text === '' || preg_match( '/^[' . self::PUNCTUATION . ']+$/u', $text ) === 1 ) {
                return null;
            }

            return array( 'text' => $text, 'wild' => strpos( $text, self::STAR ) !== false || strpos( $text, self::ANY ) !== false );
        }

        private static function wildcards( $text ) {
            $chars  = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
            $chars  = is_array( $chars ) ? $chars : array();
            $enough = preg_match_all( '/[\p{L}\p{N}]/u', $text ) >= 3 || preg_match( self::UNSPACED, $text ) === 1;
            $count  = count( $chars );
            $out    = '';

            for ( $i = 0; $i < $count; $i++ ) {
                $before = $i > 0 ? $chars[ $i - 1 ] : '';

                if ( $chars[ $i ] === self::STAR ) {
                    $after = $i + 1 < $count ? $chars[ $i + 1 ] : '';
                    $run   = $before === self::STAR || $after === self::STAR;
                    $loose = ( $before === '' && $after === ' ' ) || ( $before === ' ' && $after === '' );
                    $out  .= $enough && ! $run && ! $loose ? self::STAR : '*';
                } elseif ( $chars[ $i ] === self::ANY ) {
                    $end = $i;

                    while ( $end + 1 < $count && $chars[ $end + 1 ] === self::ANY ) {
                        $end++;
                    }

                    $wild = self::is_letter( $before ) && $end + 1 < $count && self::is_letter( $chars[ $end + 1 ] );
                    $out .= str_repeat( $wild ? self::ANY : '?', $end - $i + 1 );
                    $i    = $end;
                } else {
                    $out .= $chars[ $i ];
                }
            }

            return $out;
        }

        private static function pattern( $text ) {
            $star   = strlen( self::STAR );
            $before = strpos( $text, self::STAR ) === 0;
            $text   = $before ? substr( $text, $star ) : $text;
            $after  = substr( $text, -$star ) === self::STAR;
            $text   = $after ? substr( $text, 0, -$star ) : $text;

            $pattern = ! $before && self::has_edge( mb_substr( $text, 0, 1, 'UTF-8' ) ) ? '(?<!' . self::LETTER . ')' : '';
            $end     = ! $after && self::has_edge( mb_substr( $text, -1, 1, 'UTF-8' ) ) ? '(?!' . self::LETTER . ')' : '';
            $pieces  = explode( self::STAR, $text );
            $last    = count( $pieces ) - 1;

            foreach ( $pieces as $i => $piece ) {
                $quoted = implode( '\S', array_map( function ( $part ) {
                    return preg_quote( $part, '/' );
                }, explode( self::ANY, $piece ) ) ) . ( $i === $last ? $end : '' );

                if ( $i === 0 ) {
                    $pattern .= $quoted;
                } else {
                    $word     = substr( $pieces[ $i - 1 ], -1 ) === ' ' && substr( $piece, 0, 1 ) === ' ';
                    $pattern .= '(?>' . ( $word ? '\S{1,50}?' : '[^\/' . self::PUNCTUATION . ']{0,50}?' ) . $quoted . ')';
                }
            }

            return $pattern;
        }

        private static function compile( $list ) {
            $key = md5( $list );

            if ( isset( self::$compiled[ $key ] ) ) {
                return self::$compiled[ $key ];
            }

            $entries = array();

            foreach ( explode( "\n", $list ) as $line ) {
                $entry = self::parse( $line );

                if ( $entry === null ) {
                    continue;
                }

                if ( isset( $entry['regex'] ) ) {
                    if ( self::problem( $entry['regex'] ) === '' ) {
                        $entries[] = array( 'word' => trim( $line ), 'regex' => $entry['regex'] );
                    }
                } else {
                    $entries[] = array( 'word' => trim( $line ), 'pattern' => self::pattern( $entry['text'] ) );
                }
            }

            if ( count( self::$compiled ) > 1 ) {
                array_shift( self::$compiled );
            }

            self::$compiled[ $key ] = array_chunk( $entries, 200 );

            return self::$compiled[ $key ];
        }

        private static function problem( $regex ) {
            $result = self::run( $regex, '' );

            return $result === false ? 'broken' : ( $result === 1 ? 'everything' : '' );
        }

        private static function run( $regex, $text, &$match = null ) {
            $limit = (int) ini_get( 'pcre.backtrack_limit' );
            $lower = $limit > self::BACKTRACKS && function_exists( 'ini_set' );

            if ( $lower ) {
                ini_set( 'pcre.backtrack_limit', (string) self::BACKTRACKS );
            }

            $result = @preg_match( "\x01" . $regex . "\x01iu", $text, $found );

            if ( $lower ) {
                ini_set( 'pcre.backtrack_limit', (string) $limit );
            }

            $match = $result === 1 ? (string) $found[0] : '';

            return $result;
        }
    }

endif;
