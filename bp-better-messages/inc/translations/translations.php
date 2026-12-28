<?php
defined( 'ABSPATH' ) || exit;

class Better_Messages_Translations {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    const FILES_OPTION = 'better_messages_i18n_files';

    const FILES_TTL = 3600;

    const FILES_KEYS = 5;

    const DOMAIN = 'bp-better-messages';

    private $upload_dir;
    private $upload_url;
    private $inline_fallback = array();
    private $file_versions = array();

    public function __construct() {
        $upload = wp_upload_dir();
        $this->upload_dir = $upload['basedir'] . '/better-messages/i18n/';
        $this->upload_url = $upload['baseurl'] . '/better-messages/i18n/';
    }

    private function in_script_locale( $script_handle, $resolver ) {
        if ( ! has_filter( 'better_messages_i18n_locale' ) ) {
            return call_user_func( $resolver, $script_handle );
        }

        $current_locale = determine_locale();
        $locale         = apply_filters( 'better_messages_i18n_locale', $current_locale, $script_handle );
        $switched       = $locale !== $current_locale && switch_to_locale( $locale );

        $result = call_user_func( $resolver, $script_handle );

        if ( $switched ) {
            restore_previous_locale();
        }

        return $result;
    }

    public function get_inline_translations( $script_handle ) {
        return isset( $this->inline_fallback[ $script_handle ] ) ? $this->inline_fallback[ $script_handle ] : false;
    }

    public function get_translation_file_version( $script_handle ) {
        return isset( $this->file_versions[ $script_handle ] ) ? $this->file_versions[ $script_handle ] : null;
    }

    private function cache_translations_js( $script_handle, $translations ) {
        $js_content = '(function(){window.Better_Messages_i18n=' . wp_json_encode( $translations, JSON_UNESCAPED_UNICODE ) . '})();';
        $hash       = substr( md5( Better_Messages()->version . $js_content ), 0, 8 );
        $cache_key  = $this->entry_name( $script_handle );

        $this->file_versions[ $script_handle ] = $hash;
        $file_name  = $this->file_name( $script_handle, $hash );
        $file_path  = $this->upload_dir . $file_name;
        $file_url   = $this->upload_url . $file_name;

        if ( file_exists( $file_path ) ) {
            return $file_url;
        }

        if ( wp_mkdir_p( $this->upload_dir ) && @file_put_contents( $file_path, $js_content ) !== false ) {
            $keep = array( $file_path );
            foreach ( $this->known_keys( $script_handle ) as $entry ) {
                if ( is_array( $entry ) && ! empty( $entry['hash'] ) ) {
                    $keep[] = $this->upload_dir . $this->file_name( $script_handle, (string) $entry['hash'] );
                }
            }

            $old_pattern = $this->upload_dir . 'bm-i18n-' . $cache_key . '-*.js';
            foreach ( (array) glob( $old_pattern ) as $old_file ) {
                if ( ! in_array( $old_file, $keep, true ) ) {
                    @unlink( $old_file );
                }
            }
            return $file_url;
        }

        $this->inline_fallback[ $script_handle ] = $translations;
        return false;
    }

    public function app_strings( $locale ) {
        $switched = $locale !== determine_locale() && switch_to_locale( $locale );
        $strings  = $this->build_translations_from_php( 'better-messages-app' );

        if ( $switched ) {
            restore_previous_locale();
        }

        return $strings;
    }

    public function get_php_translation_file_url( $script_handle ) {
        return $this->in_script_locale( $script_handle, array( $this, 'resolve_php_translation_file_url' ) );
    }

    private function resolve_php_translation_file_url( $script_handle ) {
        $key = $this->inputs_key( $script_handle );

        if ( null !== $key ) {
            $known = $this->known_file( $script_handle, $key );

            if ( null !== $known ) {
                return $known;
            }
        }

        $translations = $this->build_translations_from_php( $script_handle );

        if ( empty( $translations ) ) {
            $this->remember_file( $script_handle, $key, '' );

            return false;
        }

        $url = $this->cache_translations_js( $script_handle, $translations );

        if ( false !== $url ) {
            $this->remember_file( $script_handle, $key, $this->file_versions[ $script_handle ] );
        }

        return $url;
    }

    private function inputs_key( $script_handle ) {
        if ( ! apply_filters( 'better_messages_i18n_cache', ! $this->words_filtered(), $script_handle ) ) {
            return null;
        }

        $map_file = $this->map_file( $script_handle );

        if ( '' === $map_file || ! file_exists( $map_file ) ) {
            return null;
        }

        $this->load_domain();
        get_translations_for_domain( self::DOMAIN );

        $locale = determine_locale();
        $files  = isset( $GLOBALS['better_messages_translation_files'][ $locale ] ) && is_array( $GLOBALS['better_messages_translation_files'][ $locale ] )
            ? array_keys( $GLOBALS['better_messages_translation_files'][ $locale ] )
            : array();

        if ( empty( $files ) && is_textdomain_loaded( self::DOMAIN ) ) {
            return null;
        }

        sort( $files );

        $parts  = array( $script_handle, Better_Messages()->version, $locale, $this->file_stamp( $map_file ) );
        $newest = (int) filemtime( $map_file );

        foreach ( $files as $file ) {
            $parts[] = $file . '=' . $this->file_stamp( $file );

            if ( file_exists( $file ) ) {
                $newest = max( $newest, (int) filemtime( $file ) );
            }
        }

        if ( time() - $newest < $this->settle_seconds() ) {
            return null;
        }

        foreach ( $this->filter_tags() as $tag ) {
            $parts[] = $tag . '=' . $this->filters_signature( $tag );
        }

        return md5( implode( "\n", $parts ) );
    }

    private function filter_tags() {
        $tags = array();

        foreach ( array( 'gettext', 'gettext_with_context', 'ngettext', 'ngettext_with_context' ) as $tag ) {
            $tags[] = $tag;
            $tags[] = $tag . '_' . self::DOMAIN;
        }

        return $tags;
    }

    private function words_filtered() {
        foreach ( $this->filter_tags() as $tag ) {
            if ( has_filter( $tag ) ) {
                return true;
            }
        }

        return false;
    }

    private function settle_seconds() {
        $seconds = 2;

        if ( function_exists( 'ini_get' ) && filter_var( ini_get( 'opcache.validate_timestamps' ), FILTER_VALIDATE_BOOLEAN ) ) {
            $seconds = max( $seconds, (int) ini_get( 'opcache.revalidate_freq' ) );
        }

        return $seconds + 2;
    }

    private function file_stamp( $file ) {
        return file_exists( $file ) ? filemtime( $file ) . ':' . filesize( $file ) : '-';
    }

    private function filters_signature( $tag ) {
        global $wp_filter;

        if ( empty( $wp_filter[ $tag ] ) ) {
            return '';
        }

        $names = array();

        foreach ( $wp_filter[ $tag ]->callbacks as $priority => $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'];

                if ( is_string( $function ) ) {
                    $name = $function;
                } elseif ( is_array( $function ) ) {
                    $name = ( is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0] ) . '::' . $function[1];
                } elseif ( $function instanceof Closure ) {
                    $reflection = new ReflectionFunction( $function );
                    $name       = 'closure:' . $reflection->getFileName() . ':' . $reflection->getStartLine();
                } elseif ( is_object( $function ) ) {
                    $name = get_class( $function );
                } else {
                    $name = '?';
                }

                $names[] = $priority . ':' . $name;
            }
        }

        return implode( ',', $names );
    }

    private function entry_name( $script_handle ) {
        return $script_handle . '-' . determine_locale();
    }

    private function known_keys( $script_handle ) {
        $entries = get_option( self::FILES_OPTION );
        $name    = $this->entry_name( $script_handle );

        return is_array( $entries ) && isset( $entries[ $name ] ) && is_array( $entries[ $name ] ) ? $entries[ $name ] : array();
    }

    private function known_file( $script_handle, $key ) {
        $keys  = $this->known_keys( $script_handle );
        $entry = isset( $keys[ $key ] ) && is_array( $keys[ $key ] ) ? $keys[ $key ] : null;

        if ( null === $entry || time() - (int) ( $entry['time'] ?? 0 ) >= self::FILES_TTL ) {
            return null;
        }

        $hash = (string) ( $entry['hash'] ?? '' );

        if ( '' === $hash ) {
            return false;
        }

        $file_name = $this->file_name( $script_handle, $hash );

        if ( ! file_exists( $this->upload_dir . $file_name ) ) {
            return null;
        }

        $this->file_versions[ $script_handle ] = $hash;

        return $this->upload_url . $file_name;
    }

    private function remember_file( $script_handle, $key, $hash ) {
        if ( null === $key ) {
            return;
        }

        $entries = get_option( self::FILES_OPTION );
        $entries = is_array( $entries ) ? $entries : array();
        $now     = time();
        $name    = $this->entry_name( $script_handle );

        $entries[ $name ] = isset( $entries[ $name ] ) && is_array( $entries[ $name ] ) ? $entries[ $name ] : array();

        if ( ! isset( $entries[ $name ][ $key ] ) ) {
            $trusted = 0;

            foreach ( $entries[ $name ] as $entry ) {
                if ( is_array( $entry ) && $now - (int) ( $entry['time'] ?? 0 ) < self::FILES_TTL ) {
                    $trusted++;
                }
            }

            if ( $trusted >= self::FILES_KEYS ) {
                return;
            }
        }

        $entries[ $name ][ $key ] = array( 'hash' => (string) $hash, 'time' => $now );

        foreach ( $entries as $entry_name => $keys ) {
            $keys = is_array( $keys ) ? $keys : array();

            foreach ( $keys as $entry_key => $entry ) {
                if ( ! is_array( $entry ) || $now - (int) ( $entry['time'] ?? 0 ) > WEEK_IN_SECONDS ) {
                    unset( $keys[ $entry_key ] );
                }
            }

            uasort( $keys, function ( $a, $b ) {
                return (int) $b['time'] <=> (int) $a['time'];
            } );

            $keys = array_slice( $keys, 0, self::FILES_KEYS, true );

            if ( empty( $keys ) ) {
                unset( $entries[ $entry_name ] );
            } else {
                $entries[ $entry_name ] = $keys;
            }
        }

        update_option( self::FILES_OPTION, $entries, false );
    }

    private function file_name( $script_handle, $hash ) {
        return 'bm-i18n-' . $this->entry_name( $script_handle ) . '-' . $hash . '.js';
    }

    private function load_domain() {
        load_plugin_textdomain( self::DOMAIN, false, basename( plugin_dir_path( dirname( __FILE__, 2 ) ) ) . '/languages/' );
    }

    private function map_file( $script_handle ) {
        $maps = array(
            'better-messages-admin' => 'admin-strings.php',
            'better-messages'       => 'frontend-strings.php',
            'better-messages-app'   => 'frontend-strings.php',
        );

        return isset( $maps[ $script_handle ] ) ? __DIR__ . '/' . $maps[ $script_handle ] : '';
    }

    private function translations_map( $script_handle ) {
        $maps = array(
            'better-messages-admin' => array( 'admin-strings.php',    '_bm_admin_translations_map' ),
            'better-messages'       => array( 'frontend-strings.php', '_bm_frontend_translations_map' ),
            'better-messages-app'   => array( 'frontend-strings.php', '_bm_frontend_translations_map' ),
        );

        if ( ! isset( $maps[ $script_handle ] ) ) {
            return array();
        }

        list( $file, $function ) = $maps[ $script_handle ];

        $map_file = __DIR__ . '/' . $file;

        if ( ! file_exists( $map_file ) ) {
            return array();
        }

        require_once $map_file;

        if ( ! function_exists( $function ) ) {
            return array();
        }

        return call_user_func( $function );
    }

    private function build_translations_from_php( $script_handle ) {
        $strings = $this->translations_map( $script_handle );

        if ( empty( $strings ) ) {
            return array();
        }

        $domain = self::DOMAIN;

        $this->load_domain();

        $plural_forms   = $this->get_plural_forms_header( $domain );
        $plural_samples = $this->plural_form_samples( $plural_forms );

        $translations = array();

        foreach ( $strings as $def ) {
            $type = $def[0];

            if ( $type === '__' ) {
                $msgid      = $def[1];
                $translated = __( $msgid, $domain );
                if ( $translated !== $msgid ) {
                    $translations[ $msgid ] = $translated;
                }
            } elseif ( $type === '_x' ) {
                $msgid   = $def[1];
                $context = $def[2];
                $key     = $context . "\x04" . $msgid;

                $translated = _x( $msgid, $context, $domain );
                if ( $translated !== $msgid ) {
                    $translations[ $key ] = $translated;
                }
            } elseif ( $type === '_n' ) {
                $singular = $def[1];
                $plural   = $def[2];

                $forms = $this->get_all_plural_forms( $singular, $plural, null, $domain, $plural_samples );
                if ( $forms !== false ) {
                    $translations[ $singular ] = $forms;
                }
            } elseif ( $type === '_nx' ) {
                $singular = $def[1];
                $plural   = $def[2];
                $context  = $def[3];
                $key      = $context . "\x04" . $singular;

                $forms = $this->get_all_plural_forms( $singular, $plural, $context, $domain, $plural_samples );
                if ( $forms !== false ) {
                    $translations[ $key ] = $forms;
                }
            }
        }

        if ( empty( $translations ) ) {
            return array();
        }

        if ( $plural_forms ) {
            $translations[''] = array( 'plural-forms' => $plural_forms );
        }

        return $translations;
    }

    private function plural_form_samples( $plural_forms ) {
        $nplurals   = 2;
        $expression = 'n != 1';

        if ( $plural_forms && preg_match( '/^\s*nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*(.+?)\s*;?\s*$/', $plural_forms, $matches ) ) {
            $nplurals   = max( 1, (int) $matches[1] );
            $expression = $matches[2];
        }

        $samples = array();

        try {
            $forms = new Plural_Forms( $expression );

            for ( $n = 0; $n <= 1000 && count( $samples ) < $nplurals; $n++ ) {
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

        return $samples;
    }

    private function get_all_plural_forms( $singular, $plural, $context, $domain, $samples ) {
        $forms      = array();
        $translated = false;

        foreach ( $samples as $index => $n ) {
            $text = null === $context ? _n( $singular, $plural, $n, $domain ) : _nx( $singular, $plural, $n, $context, $domain );

            if ( $text !== ( $n === 1 ? $singular : $plural ) ) {
                $translated = true;
            }

            $forms[ $index ] = $text;
        }

        if ( ! $translated ) {
            return false;
        }

        return array_values( $forms );
    }

    private function get_plural_forms_header( $domain ) {
        $mo = get_translations_for_domain( $domain );

        if ( method_exists( $mo, 'get_header' ) ) {
            $header = $mo->get_header( 'Plural-Forms' );
            if ( $header ) {
                return $header;
            }
        }

        $headers = ( property_exists( $mo, 'headers' ) || method_exists( $mo, '__get' ) ) ? $mo->headers : null;

        if ( is_array( $headers ) ) {
            if ( ! empty( $headers['Plural-Forms'] ) ) {
                return $headers['Plural-Forms'];
            }
            if ( ! empty( $headers['plural-forms'] ) ) {
                return $headers['plural-forms'];
            }
        }

        return false;
    }

    public function clear_cache() {
        delete_option( self::FILES_OPTION );

        if ( ! is_dir( $this->upload_dir ) ) {
            return;
        }
        $locale = determine_locale();
        $files = glob( $this->upload_dir . 'bm-i18n-*-' . $locale . '-*.js' );
        if ( $files ) {
            foreach ( $files as $file ) {
                @unlink( $file );
            }
        }
    }
}

function Better_Messages_Translations() {
    return Better_Messages_Translations::instance();
}

Better_Messages_Translations();

if ( file_exists( __DIR__ . '/translation-updates.php' ) ) {
    require_once __DIR__ . '/translation-updates.php';
    Better_Messages_Translation_Updates();
}
