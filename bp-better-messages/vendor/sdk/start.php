<?php
defined( 'ABSPATH' ) || exit;

if ( ! isset( $GLOBALS['wordplus_sdk_copies'] ) || ! is_array( $GLOBALS['wordplus_sdk_copies'] ) ) {
    $GLOBALS['wordplus_sdk_copies'] = array();
}

$GLOBALS['wordplus_sdk_copies'][ __DIR__ ] = '1.6.6';

if ( ! isset( $GLOBALS['wordplus_sdk_stamps'] ) || ! is_array( $GLOBALS['wordplus_sdk_stamps'] ) ) {
    $GLOBALS['wordplus_sdk_stamps'] = array();
}

$GLOBALS['wordplus_sdk_stamps'][ __DIR__ ] = 1798822604;

if ( ! isset( $GLOBALS['wordplus_sdk_knows'] ) || ! is_array( $GLOBALS['wordplus_sdk_knows'] ) ) {
    $GLOBALS['wordplus_sdk_knows'] = array();
}

$GLOBALS['wordplus_sdk_knows'][ __DIR__ ] = array(
    'licensing'     => 'src/class-licence.php',
    'install'       => 'src/class-install.php',
    'upgrade'       => 'src/class-upgrade.php',
    'upgrade-trial' => 'upgrade/upgrade-trial.min.js',
    'support'       => 'src/class-support.php',
    'support-assistant' => 'support/support-assistant.min.js',
    'updater'       => 'src/class-updater.php',
    'theme-updater' => 'src/class-theme-updater.php',
    'credits'       => 'src/class-credits.php',
    'push'          => 'src/class-push.php',
    'pwa'           => 'src/class-pwa.php',
    'app'           => 'src/class-app.php',
    'phones'        => 'src/class-phones.php',
    'app-builder'   => 'src/class-app-builder.php',
    'storage'     => 'src/class-storage.php',
    'pickers'       => 'src/class-pickers.php',
    'emoji-cdn'     => 'src/pickers/class-emoji-cdn.php',
    'toasts'        => 'src/class-toasts.php',
    'tooltips'      => 'src/class-tooltips.php',
    'menus'         => 'src/class-menus.php',
    'lightbox'      => 'src/class-lightbox.php',
    'emoji-guard'   => 'src/class-emoji-guard.php',
    'video-effects' => 'src/class-video-effects.php',
    'recording'     => 'src/class-recording.php',
    'websites'      => 'src/class-websites.php',
    'bookings'      => 'src/class-bookings.php',
    'ai'            => 'src/class-ai.php',
    'antispam'      => 'src/class-antispam.php',
    'verification'  => 'src/class-verification.php',
    'cropper'       => 'src/class-cropper.php',
    'image-editor'  => 'src/class-image-editor.php',
    'sms'           => 'src/class-sms.php',
    'formatting'    => 'src/class-formatting.php',
    'calendar'      => 'src/class-calendar.php',
    'media'         => 'src/class-media.php',
    'payments'      => 'src/class-payments.php',
    'polls'         => 'src/class-polls.php',
    'places'        => 'src/class-places.php',
    'link-previews' => 'src/class-link-previews.php',
    'capture'       => 'src/class-capture.php',
    'delivery'      => 'src/class-delivery.php',
    'scheduling'    => 'src/class-scheduling.php',
    'scheduling-calendars' => 'src/class-scheduling-calendars.php',
    'captcha'       => 'src/class-captcha.php',
    'geo'           => 'src/class-geo.php',
    'profiles'      => 'src/class-profiles.php',
    'encryption'    => 'src/class-encryption-config.php',
    'encryption-read' => 'src/class-encryption.php',
    'spam'          => 'src/class-spam.php',
    'data'          => 'src/class-data.php',
    'passes'        => 'src/class-passes.php',
    'sso'           => 'src/class-sso.php',
    'sign-in'       => 'src/class-sign-in.php',
    'mailer'        => 'src/class-mailer.php',
    'mcp-server'    => 'src/class-mcp-server.php',
    'mail'          => 'src/class-mail.php',
    'assistants'    => 'src/class-assistants.php',
    'browsing'      => 'src/class-browsing.php',
    'forms'         => 'src/class-forms.php',
    'knowledge'     => 'src/class-knowledge.php',
    'app-stores'    => 'src/class-app-stores.php',
    'joins'         => 'src/class-joins.php',
);

if ( ! function_exists( 'wordplus_sdk_order_copies' ) ) {
    function wordplus_sdk_order_copies() {
        static $done = null;

        $copies = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();

        if ( count( $copies ) < 2 ) {
            return;
        }

        $knows  = isset( $GLOBALS['wordplus_sdk_knows'] ) && is_array( $GLOBALS['wordplus_sdk_knows'] ) ? $GLOBALS['wordplus_sdk_knows'] : array();
        $count  = function ( $path ) use ( $knows ) {
            return isset( $knows[ $path ] ) && is_array( $knows[ $path ] ) ? count( $knows[ $path ] ) : 0;
        };
        $state  = function ( array $copies ) use ( $count ) {
            return serialize( array_map( null, array_keys( $copies ), $copies, array_map( $count, array_keys( $copies ) ) ) );
        };

        if ( $state( $copies ) === $done ) {
            return;
        }

        $paths = array_keys( $copies );
        $best  = array();

        foreach ( $paths as $i => $path ) {
            $place = $i;

            foreach ( array_keys( $best ) as $held ) {
                if ( 0 === version_compare( (string) $copies[ $paths[ $held ] ], (string) $copies[ $path ] ) ) {
                    $place = $held;
                    break;
                }
            }

            if ( $place === $i ) {
                $best[ $i ] = $i;
            } elseif ( $count( $path ) > $count( $paths[ $best[ $place ] ] ) ) {
                $best[ $place ] = $i;
            }
        }

        $ordered = array();

        foreach ( $paths as $i => $path ) {
            if ( isset( $best[ $i ] ) ) {
                $ordered[ $paths[ $best[ $i ] ] ] = $copies[ $paths[ $best[ $i ] ] ];
            }

            if ( ! isset( $ordered[ $path ] ) ) {
                $ordered[ $path ] = $copies[ $path ];
            }
        }

        $GLOBALS['wordplus_sdk_copies'] = $ordered;
        $done                           = $state( $ordered );
    }

    add_action( 'mu_plugin_loaded', 'wordplus_sdk_order_copies', 10, 0 );
    add_action( 'network_plugin_loaded', 'wordplus_sdk_order_copies', 10, 0 );
    add_action( 'plugin_loaded', 'wordplus_sdk_order_copies', 10, 0 );
}

if ( ! function_exists( 'wordplus_sdk_order_builds' ) ) {
    function wordplus_sdk_order_builds() {
        static $done = null;

        $copies = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();

        if ( count( $copies ) < 2 ) {
            return;
        }

        $knows  = isset( $GLOBALS['wordplus_sdk_knows'] ) && is_array( $GLOBALS['wordplus_sdk_knows'] ) ? $GLOBALS['wordplus_sdk_knows'] : array();
        $stamps = isset( $GLOBALS['wordplus_sdk_stamps'] ) && is_array( $GLOBALS['wordplus_sdk_stamps'] ) ? $GLOBALS['wordplus_sdk_stamps'] : array();
        $rank   = function ( $path ) use ( $knows, $stamps ) {
            return array(
                isset( $knows[ $path ] ) && is_array( $knows[ $path ] ) ? count( $knows[ $path ] ) : 0,
                isset( $stamps[ $path ] ) && is_numeric( $stamps[ $path ] ) ? (int) $stamps[ $path ] : 0,
            );
        };
        $state  = function ( array $copies ) use ( $rank ) {
            return serialize( array_map( null, array_keys( $copies ), $copies, array_map( $rank, array_keys( $copies ) ) ) );
        };

        if ( $state( $copies ) === $done ) {
            return;
        }

        $paths = array_keys( $copies );
        $best  = array();

        foreach ( $paths as $i => $path ) {
            $place = $i;

            foreach ( array_keys( $best ) as $held ) {
                if ( 0 === version_compare( (string) $copies[ $paths[ $held ] ], (string) $copies[ $path ] ) ) {
                    $place = $held;
                    break;
                }
            }

            if ( $place === $i ) {
                $best[ $i ] = $i;
            } elseif ( $rank( $path ) > $rank( $paths[ $best[ $place ] ] ) ) {
                $best[ $place ] = $i;
            }
        }

        $ordered = array();

        foreach ( $paths as $i => $path ) {
            if ( isset( $best[ $i ] ) ) {
                $ordered[ $paths[ $best[ $i ] ] ] = $copies[ $paths[ $best[ $i ] ] ];
            }

            if ( ! isset( $ordered[ $path ] ) ) {
                $ordered[ $path ] = $copies[ $path ];
            }
        }

        $GLOBALS['wordplus_sdk_copies'] = $ordered;
        $done                           = $state( $ordered );
    }

    add_action( 'mu_plugin_loaded', 'wordplus_sdk_order_builds', 11, 0 );
    add_action( 'network_plugin_loaded', 'wordplus_sdk_order_builds', 11, 0 );
    add_action( 'plugin_loaded', 'wordplus_sdk_order_builds', 11, 0 );
}

if ( is_readable( __DIR__ . '/realtime/realtime.php' ) ) {
    require_once __DIR__ . '/realtime/realtime.php';
}

if ( is_readable( __DIR__ . '/realtime/channels/realtime.php' ) ) {
    require_once __DIR__ . '/realtime/channels/realtime.php';
}

if ( ! function_exists( 'wordplus_sdk_register' ) ) {
    function wordplus_sdk_register( array $product ) {
        if ( empty( $product['slug'] ) ) {
            return;
        }

        if ( ! isset( $GLOBALS['wordplus_sdk_products'] ) || ! is_array( $GLOBALS['wordplus_sdk_products'] ) ) {
            $GLOBALS['wordplus_sdk_products'] = array();
        }

        $GLOBALS['wordplus_sdk_products'][ (string) $product['slug'] ] = $product;

        if ( class_exists( 'WordPlus_SDK' ) ) {
            WordPlus_SDK::instance()->register( $product );
        } elseif ( did_action( 'plugins_loaded' ) && function_exists( 'wordplus_sdk_boot' ) && ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
            wordplus_sdk_boot();
        }
    }

    function wordplus_sdk( $slug ) {
        return class_exists( 'WordPlus_SDK' ) ? WordPlus_SDK::instance()->product( (string) $slug ) : null;
    }

    function wordplus_sdk_ui_enqueue() {
        if ( class_exists( 'WordPlus_SDK_UI' ) ) {
            WordPlus_SDK_UI::enqueue();
        }
    }

    function wordplus_sdk_newest_copy( array $copies ) {
        $newest  = null;
        $version = '0';

        foreach ( $copies as $path => $copy_version ) {
            if ( version_compare( (string) $copy_version, $version, '>' ) && is_readable( $path . '/src/loader.php' ) ) {
                $newest  = (string) $path;
                $version = (string) $copy_version;
            }
        }

        return null === $newest ? null : array( $newest, $version );
    }

    function wordplus_sdk_boot() {
        if ( class_exists( 'WordPlus_SDK' ) ) {
            return;
        }

        if ( function_exists( 'wordplus_sdk_order_copies' ) ) {
            wordplus_sdk_order_copies();
        }

        if ( function_exists( 'wordplus_sdk_order_builds' ) ) {
            wordplus_sdk_order_builds();
        }

        $newest = wordplus_sdk_newest_copy( (array) $GLOBALS['wordplus_sdk_copies'] );

        if ( null === $newest ) {
            return;
        }

        require_once $newest[0] . '/src/loader.php';

        WordPlus_SDK::boot( $newest[0], $newest[1], isset( $GLOBALS['wordplus_sdk_products'] ) ? (array) $GLOBALS['wordplus_sdk_products'] : array() );
    }

    add_action( 'plugins_loaded', 'wordplus_sdk_boot', PHP_INT_MIN );
}

if ( ! function_exists( 'wordplus_sdk_lacking' ) ) {
    function wordplus_sdk_lacking( $folder ) {
        $lacking = array( 'parts' => array(), 'copy' => '', 'plugin' => '' );

        if ( ! class_exists( 'WordPlus_SDK' ) || '' === WordPlus_SDK::instance()->path() ) {
            return $lacking;
        }

        $loaded            = rtrim( WordPlus_SDK::instance()->path(), '/' );
        $folder            = rtrim( (string) $folder, '/' );
        $lacking['copy']   = $loaded;
        $products          = isset( $GLOBALS['wordplus_sdk_products'] ) && is_array( $GLOBALS['wordplus_sdk_products'] ) ? $GLOBALS['wordplus_sdk_products'] : array();
        $longest           = 0;

        foreach ( $products as $product ) {
            $plugin = empty( $product['file'] ) ? '' : rtrim( dirname( (string) $product['file'] ), '/' ) . '/';

            if ( '' !== $plugin && strlen( $plugin ) > $longest && 0 === strpos( $loaded . '/', $plugin ) ) {
                $longest           = strlen( $plugin );
                $lacking['plugin'] = (string) ( isset( $product['name'] ) ? $product['name'] : $product['slug'] );
            }
        }

        $knows = isset( $GLOBALS['wordplus_sdk_knows'][ $folder ] ) && is_array( $GLOBALS['wordplus_sdk_knows'][ $folder ] ) ? $GLOBALS['wordplus_sdk_knows'][ $folder ] : array();
        $known = defined( 'WordPlus_SDK::PARTS' ) ? array_keys( (array) WordPlus_SDK::PARTS ) : array();

        if ( $folder === $loaded ) {
            return $lacking;
        }

        foreach ( $knows as $part => $marker ) {
            if ( ! in_array( (string) $part, $known, true ) && is_readable( $folder . '/' . $marker ) ) {
                $lacking['parts'][] = (string) $part;
            }
        }

        return $lacking;
    }
}

if ( ! function_exists( 'wordplus_sdk_copy_of' ) ) {
    function wordplus_sdk_copy_of( $part = 'WordPlus_SDK' ) {
        $out  = array( 'folder' => '', 'version' => '', 'slug' => '', 'name' => '' );
        $file = '';

        if ( is_object( $part ) || class_exists( (string) $part, false ) ) {
            $class = new ReflectionClass( $part );
            $file  = (string) $class->getFileName();
        }

        if ( '' === $file ) {
            return $out;
        }

        $within = function ( $folder ) use ( $file ) {
            return '' !== $folder && 0 === strpos( str_replace( '\\', '/', $file ), rtrim( str_replace( '\\', '/', $folder ), '/' ) . '/' );
        };

        foreach ( isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array() as $folder => $version ) {
            if ( $within( (string) $folder ) && strlen( (string) $folder ) > strlen( $out['folder'] ) ) {
                $out['folder']  = (string) $folder;
                $out['version'] = (string) $version;
            }
        }

        $longest = 0;

        foreach ( isset( $GLOBALS['wordplus_sdk_products'] ) && is_array( $GLOBALS['wordplus_sdk_products'] ) ? $GLOBALS['wordplus_sdk_products'] : array() as $product ) {
            $folder = empty( $product['file'] ) ? '' : dirname( (string) $product['file'] );

            if ( $within( $folder ) && strlen( $folder ) > $longest ) {
                $longest     = strlen( $folder );
                $out['slug'] = (string) ( isset( $product['slug'] ) ? $product['slug'] : '' );
                $out['name'] = (string) ( isset( $product['name'] ) ? $product['name'] : $out['slug'] );
            }
        }

        return $out;
    }
}

if ( ! function_exists( 'wordplus_sdk_register_theme' ) ) {
    function wordplus_sdk_register_theme( array $theme ) {
        if ( empty( $theme['slug'] ) ) {
            return;
        }

        if ( ! isset( $GLOBALS['wordplus_sdk_themes'] ) || ! is_array( $GLOBALS['wordplus_sdk_themes'] ) ) {
            $GLOBALS['wordplus_sdk_themes'] = array();
        }

        $GLOBALS['wordplus_sdk_themes'][ (string) $theme['slug'] ] = $theme;

        if ( class_exists( 'WordPlus_SDK' ) && method_exists( 'WordPlus_SDK', 'register_theme' ) && '' !== WordPlus_SDK::instance()->path() ) {
            WordPlus_SDK::instance()->register_theme( $theme );

            return;
        }

        wordplus_sdk_theme_updater( $theme );
    }

    function wordplus_sdk_theme( $slug ) {
        return class_exists( 'WordPlus_SDK' ) && method_exists( 'WordPlus_SDK', 'theme' ) ? WordPlus_SDK::instance()->theme( (string) $slug ) : null;
    }

    function wordplus_sdk_theme_updater( array $theme ) {
        if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return null;
        }

        $file    = null;
        $version = '0';
        $best    = array();
        $copies  = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();

        foreach ( $copies as $path => $copy_version ) {
            $than  = version_compare( (string) $copy_version, $version );
            $knows = isset( $GLOBALS['wordplus_sdk_knows'][ $path ] ) && is_array( $GLOBALS['wordplus_sdk_knows'][ $path ] ) ? $GLOBALS['wordplus_sdk_knows'][ $path ] : array();
            $stamp = isset( $GLOBALS['wordplus_sdk_stamps'][ $path ] ) && is_numeric( $GLOBALS['wordplus_sdk_stamps'][ $path ] ) ? (int) $GLOBALS['wordplus_sdk_stamps'][ $path ] : 0;
            $rank  = array( count( $knows ), $stamp );

            if ( $than > 0 || ( 0 === $than && ( null === $file || $rank > $best ) ) ) {
                if ( is_readable( $path . '/src/class-theme-updater.php' ) ) {
                    $file    = $path . '/src/class-theme-updater.php';
                    $version = (string) $copy_version;
                    $best    = $rank;
                }
            }
        }

        if ( null === $file ) {
            return null;
        }

        require_once $file;

        return WordPlus_SDK_Theme_Updater::start( $theme );
    }
}

if ( ! function_exists( 'wordplus_app' ) ) {
    function wordplus_app() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'app' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->app();
    }
}

if ( ! function_exists( 'wordplus_phones' ) ) {
    function wordplus_phones() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'phones' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->phones();
    }
}

if ( ! function_exists( 'wordplus_push' ) ) {
    function wordplus_push() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'push' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->push();
    }
}

if ( ! function_exists( 'wordplus_push_host' ) ) {
    function wordplus_push_host( $script ) {
        if ( ! isset( $GLOBALS['wordplus_push_hosts'] ) || ! is_array( $GLOBALS['wordplus_push_hosts'] ) ) {
            $GLOBALS['wordplus_push_hosts'] = array();
        }

        $GLOBALS['wordplus_push_hosts'][] = (string) $script;
    }
}

if ( ! function_exists( 'wordplus_pwa' ) ) {
    function wordplus_pwa() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'pwa' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->pwa();
    }
}

if ( ! function_exists( 'wordplus_pickers' ) ) {
    function wordplus_pickers() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'pickers' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->pickers();
    }
}

if ( ! function_exists( 'wordplus_storage' ) ) {
    function wordplus_storage() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'storage' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->storage();
    }
}

if ( ! function_exists( 'wordplus_antispam' ) ) {
    function wordplus_antispam() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'antispam' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->antispam();
    }
}

if ( ! function_exists( 'wordplus_verification' ) ) {
    function wordplus_verification() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'verification' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->verification();
    }
}

if ( ! function_exists( 'wordplus_cropper' ) ) {
    function wordplus_cropper() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'cropper' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->cropper();
    }
}

if ( ! function_exists( 'wordplus_image_editor' ) ) {
    function wordplus_image_editor() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'image_editor' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->image_editor();
    }
}

if ( ! function_exists( 'wordplus_formatting' ) ) {
    function wordplus_formatting() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'formatting' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->formatting();
    }
}

if ( ! function_exists( 'wordplus_calendar' ) ) {
    function wordplus_calendar() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'calendar' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->calendar();
    }
}

if ( ! function_exists( 'wordplus_sms' ) ) {
    function wordplus_sms() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'sms' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->sms();
    }
}

if ( ! function_exists( 'wordplus_visitors' ) ) {
    function wordplus_visitors() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'visitors' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->visitors();
    }
}

if ( ! function_exists( 'wordplus_visitor_emails' ) ) {
    function wordplus_visitor_emails() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'visitor_emails' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->visitor_emails();
    }
}

if ( ! function_exists( 'wordplus_email' ) ) {
    function wordplus_email() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'email' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->email();
    }
}

if ( ! function_exists( 'wordplus_web_reader' ) ) {
    function wordplus_web_reader() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'web_reader' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->web_reader();
    }
}

if ( ! function_exists( 'wordplus_site_icons' ) ) {
    function wordplus_site_icons() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'site_icons' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->site_icons();
    }
}

if ( ! function_exists( 'wordplus_web_search' ) ) {
    function wordplus_web_search() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'web_search' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->web_search();
    }
}

if ( ! function_exists( 'wordplus_secrets' ) ) {
    function wordplus_secrets() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'secrets' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->secrets();
    }
}

if ( ! function_exists( 'wordplus_toasts' ) ) {
    function wordplus_toasts() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'toasts' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->toasts();
    }
}

if ( ! function_exists( 'wordplus_credits' ) ) {
    function wordplus_credits() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'credits' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->credits();
    }
}

if ( ! function_exists( 'wordplus_tooltips' ) ) {
    function wordplus_tooltips() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'tooltips' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->tooltips();
    }
}

if ( ! function_exists( 'wordplus_emoji_guard' ) ) {
    function wordplus_emoji_guard() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'emoji_guard' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->emoji_guard();
    }
}

if ( ! function_exists( 'wordplus_menus' ) ) {
    function wordplus_menus() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'menus' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->menus();
    }
}

if ( ! function_exists( 'wordplus_assistants' ) ) {
    function wordplus_assistants() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'assistants' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->assistants();
    }
}

if ( ! function_exists( 'wordplus_knowledge' ) ) {
    function wordplus_knowledge() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'knowledge' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->knowledge();
    }
}

if ( ! function_exists( 'wordplus_app_stores' ) ) {
    function wordplus_app_stores() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'app_stores' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->app_stores();
    }
}

if ( ! function_exists( 'wordplus_mcp_server' ) ) {
    function wordplus_mcp_server() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'mcp_server' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->mcp_server();
    }
}

if ( ! function_exists( 'wordplus_captcha' ) ) {
    function wordplus_captcha() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'captcha' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->captcha();
    }
}

if ( ! function_exists( 'wordplus_geo' ) ) {
    function wordplus_geo() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'geo' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->geo();
    }
}

if ( ! function_exists( 'wordplus_addresses' ) ) {
    function wordplus_addresses() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'addresses' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->addresses();
    }
}

if ( ! function_exists( 'wordplus_profiles' ) ) {
    function wordplus_profiles() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'profiles' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->profiles();
    }
}

if ( ! function_exists( 'wordplus_visitor_move' ) ) {
    function wordplus_visitor_move() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'visitor_move' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->visitor_move();
    }
}

if ( ! function_exists( 'wordplus_bookings' ) ) {
    function wordplus_bookings() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'bookings' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->bookings();
    }
}

if ( ! function_exists( 'wordplus_lightbox' ) ) {
    function wordplus_lightbox() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'lightbox' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->lightbox();
    }
}

if ( ! function_exists( 'wordplus_video_effects' ) ) {
    function wordplus_video_effects() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'video_effects' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->video_effects();
    }
}

if ( ! function_exists( 'wordplus_recording' ) ) {
    function wordplus_recording() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'recording' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->recording();
    }
}

if ( ! function_exists( 'wordplus_media' ) ) {
    function wordplus_media() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'media' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->media();
    }
}

if ( ! function_exists( 'wordplus_payments' ) ) {
    function wordplus_payments() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'payments' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->payments();
    }
}

if ( ! function_exists( 'wordplus_sdk_order_parts' ) ) {
    function wordplus_sdk_order_parts() {
        if ( ! class_exists( 'WordPlus_SDK' ) || method_exists( 'WordPlus_SDK', 'rank_of' ) ) {
            return;
        }

        $copies = isset( $GLOBALS['wordplus_sdk_copies'] ) && is_array( $GLOBALS['wordplus_sdk_copies'] ) ? $GLOBALS['wordplus_sdk_copies'] : array();
        $knows  = isset( $GLOBALS['wordplus_sdk_knows'] ) && is_array( $GLOBALS['wordplus_sdk_knows'] ) ? $GLOBALS['wordplus_sdk_knows'] : array();
        $stamps = isset( $GLOBALS['wordplus_sdk_stamps'] ) && is_array( $GLOBALS['wordplus_sdk_stamps'] ) ? $GLOBALS['wordplus_sdk_stamps'] : array();
        $places = array_flip( array_keys( $copies ) );
        $rank   = function ( $path ) use ( $knows, $stamps, $places ) {
            return array(
                isset( $knows[ $path ] ) && is_array( $knows[ $path ] ) ? count( $knows[ $path ] ) : 0,
                isset( $stamps[ $path ] ) && is_numeric( $stamps[ $path ] ) ? (int) $stamps[ $path ] : 0,
                - $places[ $path ],
            );
        };

        uksort( $copies, function ( $a, $b ) use ( $rank ) {
            return $rank( $a ) <=> $rank( $b );
        } );

        $GLOBALS['wordplus_sdk_copies'] = $copies;
    }

    if ( did_action( 'plugins_loaded' ) ) {
        wordplus_sdk_order_parts();
    } else {
        add_action( 'plugins_loaded', 'wordplus_sdk_order_parts', PHP_INT_MIN );
    }
}

if ( ! function_exists( 'wordplus_sdk_payments_pages' ) ) {
    function wordplus_sdk_payments_pages() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! ( isset( $_GET['pay'] ) || isset( $_GET['pay_card'] ) || isset( $_GET['pay_switch'] ) || isset( $_GET['pay_plan'] ) || isset( $_GET['pay_agree'] ) ) || (int) get_option( 'wordplus_payments_db', 0 ) < 1 ) {
            return;
        }

        $payments = wordplus_payments();

        if ( $payments && method_exists( $payments, 'step_page' ) ) {
            $payments->step_page();
        }
    }

    add_action( 'parse_request', 'wordplus_sdk_payments_pages', 0 );
}

if ( ! function_exists( 'wordplus_sdk_payments_accounts' ) ) {
    function wordplus_sdk_payments_accounts() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'part_copy' ) || method_exists( 'WordPlus_SDK', 'payments_settle_member' ) ) {
            return;
        }

        $copy = WordPlus_SDK::instance()->part_copy( 'payments' );

        if ( '' !== $copy && is_readable( $copy . '/src/class-payments-accounts.php' ) ) {
            require_once $copy . '/src/class-payments-accounts.php';
            WordPlus_SDK_Payments_Accounts::listen( WordPlus_SDK::instance() );
        }
    }

    if ( did_action( 'plugins_loaded' ) ) {
        wordplus_sdk_payments_accounts();
    } else {
        add_action( 'plugins_loaded', 'wordplus_sdk_payments_accounts', PHP_INT_MIN + 1 );
    }
}

if ( ! function_exists( 'wordplus_polls' ) ) {
    function wordplus_polls() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'polls' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->polls();
    }
}

if ( ! function_exists( 'wordplus_places' ) ) {
    function wordplus_places() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'places' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->places();
    }
}

if ( ! function_exists( 'wordplus_link_previews' ) ) {
    function wordplus_link_previews() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'link_previews' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->link_previews();
    }
}

if ( ! function_exists( 'wordplus_capture' ) ) {
    function wordplus_capture() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'capture' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->capture();
    }
}

if ( ! function_exists( 'wordplus_delivery' ) ) {
    function wordplus_delivery() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'delivery' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->delivery();
    }
}

if ( ! function_exists( 'wordplus_scheduling' ) ) {
    function wordplus_scheduling() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'scheduling' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->scheduling();
    }
}

if ( ! function_exists( 'wordplus_cors' ) ) {
    function wordplus_cors() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'cors' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->cors();
    }
}

if ( ! function_exists( 'wordplus_websites' ) ) {
    function wordplus_websites() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'websites' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->websites();
    }
}

if ( ! function_exists( 'wordplus_ai' ) ) {
    function wordplus_ai() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'ai' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->ai();
    }
}

if ( ! function_exists( 'wordplus_ai_status' ) ) {
    function wordplus_ai_status() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'ai_status' ) || '' === WordPlus_SDK::instance()->path() ) {
            return array(
                'available' => false,
                'reason'    => 'missing',
                'php'       => PHP_VERSION,
                'needs'     => '',
                'message'   => '',
            );
        }

        return WordPlus_SDK::instance()->ai_status();
    }
}

if ( ! function_exists( 'wordplus_encryption' ) ) {
    function wordplus_encryption() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'encryption' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->encryption();
    }
}

if ( ! function_exists( 'wordplus_mail' ) ) {
    function wordplus_mail() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'mail' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->mail();
    }
}

if ( ! function_exists( 'wordplus_forms' ) ) {
    function wordplus_forms() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'forms' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->forms();
    }
}

if ( ! function_exists( 'wordplus_spam' ) ) {
    function wordplus_spam() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'spam' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->spam();
    }
}

if ( ! function_exists( 'wordplus_data' ) ) {
    function wordplus_data( $plugin = '', $args = array() ) {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'data' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        $data = WordPlus_SDK::instance()->data();

        if ( ! $data || '' === (string) $plugin ) {
            return $data;
        }

        return $data->of( $plugin, (array) $args );
    }
}

if ( ! function_exists( 'wordplus_passes' ) ) {
    function wordplus_passes() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'passes' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->passes();
    }
}

if ( ! function_exists( 'wordplus_sso' ) ) {
    function wordplus_sso() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'sso' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->sso();
    }
}

if ( ! function_exists( 'wordplus_sign_in' ) ) {
    function wordplus_sign_in() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'sign_in' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->sign_in();
    }
}

if ( ! function_exists( 'wordplus_mailer' ) ) {
    function wordplus_mailer() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'mailer' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->mailer();
    }
}

if ( ! function_exists( 'wordplus_script_words' ) ) {
    function wordplus_script_words( $domain, $args = null ) {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'script_words' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->script_words( $domain, $args );
    }
}

if ( ! function_exists( 'wordplus_hours' ) ) {
    function wordplus_hours() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'hours' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->hours();
    }
}

if ( ! function_exists( 'wordplus_browsing' ) ) {
    function wordplus_browsing() {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'browsing' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->browsing();
    }
}

if ( ! function_exists( 'wordplus_joins' ) ) {
    function wordplus_joins() {
        static $off = null;

        $joins = class_exists( 'WordPlus_SDK' ) && method_exists( 'WordPlus_SDK', 'joins' ) && '' !== WordPlus_SDK::instance()->path() ? WordPlus_SDK::instance()->joins() : null;

        if ( $joins ) {
            return $joins;
        }

        if ( null === $off ) {
            require_once __DIR__ . '/src/class-joins-off.php';
            $off = new WordPlus_SDK_Joins_Off();
        }

        return $off;
    }
}

if ( ! function_exists( 'wordplus_get_started' ) ) {
    function wordplus_get_started( array $args ) {
        if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'get_started' ) || '' === WordPlus_SDK::instance()->path() ) {
            return null;
        }

        return WordPlus_SDK::instance()->get_started( $args );
    }
}
