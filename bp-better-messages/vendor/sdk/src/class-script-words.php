<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Script_Words' ) ) {
    final class WordPlus_SDK_Script_Words
    {
        private $domain;

        private $maps;

        private $function;

        private $scripts;

        private $folder;

        private $version;

        private $languages;

        private $words = array();

        private $loaded = false;

        public function __construct( array $args )
        {
            $this->domain    = (string) $args['domain'];
            $this->maps      = isset( $args['maps'] ) ? trailingslashit( (string) $args['maps'] ) : '';
            $this->function  = isset( $args['function'] ) ? (string) $args['function'] : '';
            $this->scripts   = isset( $args['scripts'] ) ? array_map( 'strval', (array) $args['scripts'] ) : array();
            $this->folder    = isset( $args['folder'] ) && '' !== (string) $args['folder'] ? trim( (string) $args['folder'], '/' ) : $this->domain . '/i18n';
            $this->version   = isset( $args['version'] ) ? (string) $args['version'] : '';
            $this->languages = isset( $args['languages'] ) && '' !== (string) $args['languages'] ? $this->languages_folder( (string) $args['languages'] ) : false;
        }

        private function languages_folder( $folder )
        {
            if ( path_is_absolute( $folder ) ) {
                return trailingslashit( $folder );
            }

            $folder = trailingslashit( ltrim( $folder, '/' ) );
            $at     = strrpos( $this->maps, '/' . strtok( $folder, '/' ) . '/' );

            return false === $at ? false : substr( $this->maps, 0, $at + 1 ) . $folder;
        }

        public function domain()
        {
            return $this->domain;
        }

        public function folder()
        {
            return $this->folder;
        }

        public function add_scripts( array $scripts )
        {
            $this->scripts = array_merge( $this->scripts, array_map( 'strval', $scripts ) );
        }

        public function hook()
        {
            if ( ! has_filter( 'script_loader_tag', array( $this, 'with_words' ) ) ) {
                add_filter( 'script_loader_tag', array( $this, 'with_words' ), 10, 2 );
            }
        }

        public function with_words( $tag, $handle )
        {
            if ( ! is_string( $tag ) || ! is_string( $handle ) || ! isset( $this->scripts[ $handle ] ) ) {
                return $tag;
            }

            $data = $this->locale_data( $this->scripts[ $handle ] );

            if ( null === $data ) {
                return $tag;
            }

            $code = 'wp.i18n.setLocaleData(' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ',"' . $this->domain . '");';
            $url  = $this->cached( $handle, $code );

            $words = null === $url
                ? wp_get_inline_script_tag( $code, array( 'id' => $handle . '-i18n-js' ) )
                : wp_get_script_tag( array( 'src' => $url, 'id' => $handle . '-i18n-js' ) );

            return $words . $tag;
        }

        public function words_url( $map, $global )
        {
            $data = $this->locale_data( $map );

            if ( null === $data || ! preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/', (string) $global ) ) {
                return '';
            }

            $code = 'window.' . $global . '=' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';';

            return (string) $this->cached( $this->domain . '-' . $map, $code );
        }

        public function locale_data( $map )
        {
            $words = $this->words( (string) $map );

            if ( empty( $words ) ) {
                return null;
            }

            $this->load_domain();
            $plural_forms = $this->plural_forms();
            $samples      = self::plural_samples( $plural_forms );
            $data         = array();

            // phpcs:disable WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralContext, WordPress.WP.I18n.NonSingularStringLiteralDomain, WordPress.WP.I18n.NonSingularStringLiteralPlural, WordPress.WP.I18n.NonSingularStringLiteralSingle, WordPress.WP.I18n.NonSingularStringLiteralText
            foreach ( $words as $word ) {
                if ( ! is_array( $word ) || ! isset( $word[0], $word[1] ) ) {
                    continue;
                }

                $fn   = $word[0];
                $text = (string) $word[1];

                if ( '__' === $fn ) {
                    $translated = translate( $text, $this->domain );

                    if ( $translated !== $text ) {
                        $data[ $text ] = array( $translated );
                    }
                } elseif ( '_x' === $fn && isset( $word[2] ) ) {
                    $translated = translate_with_gettext_context( $text, (string) $word[2], $this->domain );

                    if ( $translated !== $text ) {
                        $data[ $word[2] . "\4" . $text ] = array( $translated );
                    }
                } elseif ( ( '_n' === $fn || '_nx' === $fn ) && isset( $word[2] ) ) {
                    $plural  = (string) $word[2];
                    $context = '_nx' === $fn ? ( isset( $word[3] ) ? (string) $word[3] : '' ) : null;
                    $forms   = array();
                    $changed = false;

                    foreach ( $samples as $n ) {
                        $form    = null === $context ? _n( $text, $plural, $n, $this->domain ) : _nx( $text, $plural, $n, $context, $this->domain );
                        $changed = $changed || ( 1 === $n ? $text : $plural ) !== $form;
                        $forms[] = $form;
                    }

                    if ( $changed ) {
                        $data[ ( null === $context ? '' : $context . "\4" ) . $text ] = $forms;
                    }
                }
            }
            // phpcs:enable WordPress.WP.I18n

            if ( empty( $data ) ) {
                return null;
            }

            $data[''] = array( 'domain' => $this->domain, 'lang' => determine_locale() );

            if ( $plural_forms ) {
                $data['']['plural-forms'] = $plural_forms;
            }

            return $data;
        }

        private function words( $map )
        {
            if ( isset( $this->words[ $map ] ) ) {
                return $this->words[ $map ];
            }

            $this->words[ $map ] = array();

            if ( ! preg_match( '/^[a-z0-9-]+$/', $map ) ) {
                return array();
            }

            $function = '' !== $this->function ? $this->function . str_replace( '-', '_', $map ) : '';

            if ( '' !== $function && function_exists( $function ) ) {
                $this->words[ $map ] = (array) call_user_func( $function );

                return $this->words[ $map ];
            }

            $file = $this->maps . $map . '.php';

            if ( '' === $this->maps || ! is_readable( $file ) ) {
                return array();
            }

            $returned = include $file;

            if ( '' !== $function && function_exists( $function ) ) {
                $this->words[ $map ] = (array) call_user_func( $function );
            } elseif ( is_array( $returned ) ) {
                $this->words[ $map ] = $returned;
            }

            return $this->words[ $map ];
        }

        private function load_domain()
        {
            if ( ! $this->loaded ) {
                $this->loaded = true;

                if ( false !== $this->languages ) {
                    get_translations_for_domain( $this->domain );

                    $locale = determine_locale();
                    $file   = $this->languages . $this->domain . '-' . $locale . '.mo';
                    if ( is_readable( $file ) ) {
                        load_textdomain( $this->domain, $file, $locale );
                    }
                }
            }
        }

        private function plural_forms()
        {
            $translations = get_translations_for_domain( $this->domain );

            if ( method_exists( $translations, 'get_header' ) ) {
                $header = $translations->get_header( 'Plural-Forms' );

                if ( $header ) {
                    return $header;
                }
            }

            $headers = property_exists( $translations, 'headers' ) || method_exists( $translations, '__get' ) ? $translations->headers : null;

            if ( is_array( $headers ) ) {
                if ( isset( $headers['Plural-Forms'] ) ) {
                    return $headers['Plural-Forms'];
                }

                return isset( $headers['plural-forms'] ) ? $headers['plural-forms'] : false;
            }

            return false;
        }

        public static function plural_samples( $plural_forms )
        {
            $count      = 2;
            $expression = 'n != 1';

            if ( $plural_forms && preg_match( '/^\s*nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*(.+?)\s*;?\s*$/', (string) $plural_forms, $m ) ) {
                $count      = max( 1, (int) $m[1] );
                $expression = $m[2];
            }

            $samples = array();

            try {
                if ( ! class_exists( 'Plural_Forms' ) ) {
                    throw new Exception( 'No reader of plural rules' );
                }

                $forms = new Plural_Forms( $expression );

                for ( $n = 0; $n <= 1000 && count( $samples ) < $count; $n++ ) {
                    $index = (int) $forms->get( $n );

                    if ( ! isset( $samples[ $index ] ) ) {
                        $samples[ $index ] = $n;
                    }
                }
            } catch ( Exception $e ) {
                $samples = array();
            }

            if ( empty( $samples ) ) {
                $samples = array( 0 => 1, 1 => 2 );
            }

            ksort( $samples );

            return array_values( $samples );
        }

        private function cached( $handle, $code )
        {
            $uploads = wp_upload_dir( null, false );

            if ( ! empty( $uploads['error'] ) ) {
                return null;
            }

            $dir  = trailingslashit( $uploads['basedir'] ) . $this->folder . '/';
            $base = $handle . '-' . sanitize_file_name( determine_locale() ) . '-';
            $name = $base . substr( md5( $this->version . $code ), 0, 10 ) . '.js';
            $url  = trailingslashit( $uploads['baseurl'] ) . $this->folder . '/' . $name;

            if ( is_readable( $dir . $name ) ) {
                return $url;
            }

            if ( ! wp_mkdir_p( $dir ) || false === @file_put_contents( $dir . $name, $code ) ) {
                return null;
            }

            foreach ( (array) glob( $dir . $base . '*.js' ) as $old ) {
                if ( $old !== $dir . $name && preg_match( '/^' . preg_quote( $base, '/' ) . '[0-9a-f]{10}\.js$/', basename( (string) $old ) ) ) {
                    wp_delete_file( $old );
                }
            }

            return $url;
        }

        public function forget()
        {
            $uploads = wp_upload_dir( null, false );
            $dir     = trailingslashit( $uploads['basedir'] ) . $this->folder;

            foreach ( (array) glob( $dir . '/*.js' ) as $file ) {
                wp_delete_file( $file );
            }

            foreach ( array( $dir, dirname( $dir ) ) as $folder ) {
                if ( is_dir( $folder ) && $folder !== untrailingslashit( $uploads['basedir'] ) && method_exists( 'WordPlus_SDK', 'files' ) ) {
                    WordPlus_SDK::files()->rmdir( $folder );
                }
            }
        }
    }
}
