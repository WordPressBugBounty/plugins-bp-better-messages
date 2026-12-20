<?php
defined('ABSPATH') || exit;

if ( ! class_exists('Better_Messages_Mobile_App_Builds') ) {
    class Better_Messages_Mobile_App_Builds
    {
        public $settings;

        public $defaults;

        public static function instance(): ?Better_Messages_Mobile_App_Builds
        {
            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Mobile_App_Builds();
            }

            return $instance;
        }

        public function __construct(){
            add_action('init', array( $this, 'builds_checker' ) );
            add_action('ba_check_build_statuses', array( $this, 'check_build_statuses' ) );
            add_action('better_messages_app_refresh_core_version', array( $this, 'refresh_core_version' ) );
        }

        public function builds_checker()
        {
            Better_Messages_Worker()->add_task( 'ba_check_build_statuses', 5 * MINUTE_IN_SECONDS );

            if ( Better_Messages_Mobile_App()->can_build ) {
                Better_Messages_Worker()->add_task( 'better_messages_app_refresh_core_version', 12 * HOUR_IN_SECONDS, HOUR_IN_SECONDS );
            }
        }

        public function refresh_core_version()
        {
            $this->get_core_version( true );
        }

        public function apply_build_status( array $build, array $response )
        {
            global $wpdb;

            $table = Better_Messages_Mobile_App()->builds_table;

            if( ! isset( $response['status'] ) ){
                return;
            }

            $update = array();

            if( $response['status'] !== $build['status'] ){
                $update['status'] = $response['status'];
            }

            $finished = in_array( $response['status'], array( 'built', 'failed' ), true );
            $failed   = $response['status'] === 'failed';
            $revision = $finished && isset( $response['core_revision'] ) && (int) $response['core_revision'] > 0;

            if( $revision || $failed ){
                $row = $wpdb->get_row( $wpdb->prepare( "SELECT build_info FROM $table WHERE `id` = %d", $build['id'] ), ARRAY_A );
                $build_info = $row ? json_decode( $row['build_info'], true ) : null;

                if( is_array( $build_info ) ){
                    if( $revision ){
                        $build_info['core_revision'] = (int) $response['core_revision'];

                        if( isset( $response['channel'] ) && $response['channel'] !== null && $response['channel'] !== '' ){
                            $build_info['core_channel'] = (string) $response['channel'];
                        }
                    }

                    if( $failed ){
                        $build_info['build_error'] = $this->sanitize_build_error( $response['error'] ?? null );
                    }

                    $update['build_info'] = wp_json_encode( $build_info );
                }
            }

            if( count( $update ) > 0 ){
                $wpdb->update( $table, $update, array( 'id' => $build['id'] ) );
            }

            if( $finished && $response['status'] === 'built' ){
                $this->refresh_outdated_builds();
            }
        }

        public function sanitize_build_error( $error ): ?array
        {
            if( ! is_array( $error ) || empty( $error['code'] ) || ! is_string( $error['code'] ) ){
                return null;
            }

            $lines = array();

            if( isset( $error['lines'] ) && is_array( $error['lines'] ) ){
                foreach( array_slice( $error['lines'], 0, 10 ) as $line ){
                    if( ! is_string( $line ) ){
                        continue;
                    }

                    $line = trim( wp_strip_all_tags( $line ) );

                    if( $line !== '' ){
                        $lines[] = mb_substr( $line, 0, 500 );
                    }
                }
            }

            $sanitized = array(
                'code'  => sanitize_key( $error['code'] ),
                'lines' => $lines,
            );

            if( ! empty( $error['url'] ) && is_string( $error['url'] ) ){
                $sanitized['url'] = esc_url_raw( $error['url'], array( 'http', 'https' ) );
            }

            if( ! empty( $error['http_status'] ) ){
                $sanitized['http_status'] = (int) $error['http_status'];
            }

            if( ! empty( $error['handle'] ) && is_string( $error['handle'] ) ){
                $sanitized['handle'] = sanitize_text_field( $error['handle'] );
            }

            if( ! empty( $error['bundles'] ) && is_array( $error['bundles'] ) ){
                $bundles = array_values( array_filter( array_map( function( $bundle ){
                    return is_string( $bundle ) && preg_match( '/^[A-Za-z0-9.\-]{1,155}$/', $bundle ) ? $bundle : null;
                }, array_slice( $error['bundles'], 0, 5 ) ) ) );

                if( count( $bundles ) > 0 ){
                    $sanitized['bundles'] = $bundles;
                }
            }

            if( ! empty( $error['app_group'] ) && is_string( $error['app_group'] ) && preg_match( '/^group\.[A-Za-z0-9.\-]{1,155}$/', $error['app_group'] ) ){
                $sanitized['app_group'] = $error['app_group'];
            }

            return $sanitized;
        }

        public function request_build_status( array $build, int $timeout = 30 )
        {
            $builder_server = apply_filters('better_messages_mobile_app_builder_server', 'https://builder.better-messages.com');

            $request = wp_remote_get(add_query_arg( [
                'id' => $build['id'],
                'site_id' => $build['site_id'],
                'secret' => $build['secret'],
            ], $builder_server . '/api/getBuildStatus'), array(
                'timeout' => $timeout
            ));

            $good = Better_Messages()->functions->is_response_good( $request );

            if( $good !== true ){
                return $good;
            }

            if ( wp_remote_retrieve_response_code($request) != 200 ) {
                return new WP_Error('request_failed', 'The network request failed.');
            }

            $response = json_decode( wp_remote_retrieve_body( $request ), true );

            if( ! is_array( $response ) || ! isset( $response['status'] ) ){
                return new WP_Error('request_failed', 'The network request failed.');
            }

            return $response;
        }

        public function build_currency( array $build_info, array $core ): string
        {
            if( empty( $core['revision'] ) || (int) $core['revision'] <= 0 ){
                return 'unverifiable';
            }

            $shipped = isset( $build_info['core_revision'] ) ? (int) $build_info['core_revision'] : 0;

            if( $shipped > 0 ){
                return $shipped >= (int) $core['revision'] ? 'current' : 'outdated';
            }

            $built_at    = isset( $build_info['created_at'] ) ? (int) $build_info['created_at'] : 0;
            $released_at = ! empty( $core['released_at'] ) ? strtotime( $core['released_at'] . ' 23:59:59 UTC' ) : false;

            if( ! $built_at || ! $released_at ){
                return 'unrecorded';
            }

            return $built_at > $released_at ? 'current' : 'outdated';
        }

        public static function known_core( string $platform ): array
        {
            $core = get_option( 'better-messages-app-core-version', false );
            $core = is_array( $core ) ? $core : array();

            return 'android' === $platform && isset( $core['android'] ) && is_array( $core['android'] ) ? array_merge( $core, $core['android'] ) : $core;
        }

        public static function core_news( array $platforms, array $newest = array() ): array
        {
            $news = array( 'revision' => 0, 'released_at' => '', 'notes' => array() );

            foreach( array_unique( $platforms ) as $platform ){
                $core     = self::known_core( $platform );
                $known    = (int) ( $core['revision'] ?? 0 );
                $revision = $newest ? (int) ( $newest[ $platform ] ?? 0 ) : $known;

                if( $revision > $news['revision'] ){
                    $news['revision']    = $revision;
                    $news['released_at'] = $revision === $known ? (string) ( $core['released_at'] ?? '' ) : '';
                }

                if( $revision === $known && ! empty( $core['notes'] ) ){
                    $news['notes'][] = (string) $core['notes'];
                }
            }

            $news['notes'] = implode( ' ', array_unique( $news['notes'] ) );

            return $news;
        }

        public function refresh_outdated_builds()
        {
            $core = self::known_core( 'ios' );

            if( empty( $core['revision'] ) ){
                delete_option( 'better-messages-app-outdated-builds' );
                return;
            }

            global $wpdb;

            $table = Better_Messages_Mobile_App()->builds_table;

            $outdated = array();

            foreach( array( 'ios', 'android' ) as $platform ){
                foreach( array( 'production', 'development' ) as $type ){
                    $row = $wpdb->get_row( $wpdb->prepare(
                        "SELECT id, build_info FROM $table WHERE status = 'built' AND platform = %s AND type = %s ORDER BY id DESC LIMIT 1",
                        $platform,
                        $type
                    ), ARRAY_A );

                    if( ! $row ){
                        continue;
                    }

                    $build_info = json_decode( $row['build_info'], true );

                    if( ! is_array( $build_info ) ){
                        continue;
                    }

                    if( $this->build_currency( $build_info, self::known_core( $platform ) ) === 'outdated' ){
                        $outdated[] = array(
                            'id'       => (int) $row['id'],
                            'platform' => $platform,
                            'type'     => $type,
                        );
                    }
                }
            }

            update_option( 'better-messages-app-outdated-builds', self::core_news( $outdated ? wp_list_pluck( $outdated, 'platform' ) : array( 'ios' ) ) + array(
                'builds'     => $outdated,
                'checked_at' => time(),
            ), false );
        }

        public function check_build_statuses()
        {
            global $wpdb;

            $table = Better_Messages_Mobile_App()->builds_table;

            $builds = $wpdb->get_results( "SELECT id, status, site_id, secret FROM $table WHERE status = 'in-queue' OR status = 'building'", ARRAY_A );

            if( count( $builds ) > 0 ) {
                foreach ($builds as $build) {
                    $response = $this->request_build_status( $build );

                    if( is_wp_error( $response ) ){
                        continue;
                    }

                    $this->apply_build_status( $build, $response );
                }
            }
        }

        public function get_core_version( bool $force = false )
        {
            $transient = 'better_messages_app_core_version';
            $backoff   = 'better_messages_app_core_version_backoff';

            if( ! $force ){
                $cached = get_transient( $transient );

                if( is_array( $cached ) ){
                    return $cached;
                }

                if( get_transient( $backoff ) ){
                    return $this->last_known_core_version();
                }
            }

            $core = $this->ask_core( 'ios' );

            if( $core === false ){
                set_transient( $backoff, 1, 15 * MINUTE_IN_SECONDS );

                return $this->last_known_core_version();
            }

            delete_transient( $backoff );

            $previous = get_option( 'better-messages-app-core-version', false );
            $android  = $this->ask_core( 'android' );

            if( $android === false && isset( $previous['android'] ) && is_array( $previous['android'] ) ){
                $android = $previous['android'];
            }

            if( $android && (int) $android['revision'] > $core['revision'] ){
                $core['android'] = array_intersect_key( $android, array_flip( array( 'revision', 'released_at', 'notes', 'channel', 'requires' ) ) );
            }

            set_transient( $transient, $core, 6 * HOUR_IN_SECONDS );
            update_option( 'better-messages-app-core-version', $core, false );

            if( ! is_array( $previous ) || (int) $previous['revision'] !== $core['revision'] || (int) ( $previous['android']['revision'] ?? 0 ) !== (int) ( $core['android']['revision'] ?? 0 ) ){
                $this->refresh_outdated_builds();
            }

            return $core;
        }

        private function ask_core( string $platform )
        {
            $builder_server = apply_filters('better_messages_mobile_app_builder_server', 'https://builder.better-messages.com');

            $request = wp_remote_get( add_query_arg( array( 'plugin_version' => Better_Messages()->version, 'platform' => $platform ), $builder_server . '/api/getCoreVersion' ), array( 'timeout' => 8 ) );

            if( is_wp_error( $request ) || wp_remote_retrieve_response_code( $request ) !== 200 ){
                return false;
            }

            $decoded = json_decode( wp_remote_retrieve_body( $request ), true );

            if( ! is_array( $decoded ) || ! isset( $decoded['revision'] ) ){
                return false;
            }

            return array(
                'revision'    => (int) $decoded['revision'],
                'released_at' => isset( $decoded['released_at'] ) ? (string) $decoded['released_at'] : '',
                'notes'       => isset( $decoded['notes'] ) ? (string) $decoded['notes'] : '',
                'channel'     => isset( $decoded['channel'] ) ? (string) $decoded['channel'] : '',
                'requires'    => isset( $decoded['requires'] ) && is_array( $decoded['requires'] ) ? array_values( array_filter( $decoded['requires'], 'is_string' ) ) : array(),
                'retention_days' => isset( $decoded['retention_days'] ) ? max( 0, (int) $decoded['retention_days'] ) : 0,
                'stale'       => false
            );
        }

        private function last_known_core_version()
        {
            $last_known = get_option( 'better-messages-app-core-version', false );

            if( is_array( $last_known ) ){
                $last_known['stale'] = true;
                return $last_known;
            }

            return new WP_Error( 'core_version_unavailable', 'The build server could not be reached', array( 'status' => 503 ) );
        }

        public function get_links_host(): string
        {
            return strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
        }

        public function get_links_prefix(): string
        {
            $path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

            return trailingslashit( '/' . ltrim( $path, '/' ) ) . 'bm/open/';
        }

        public function check_link_files( string $platform ): array
        {
            $links = Better_Messages()->mobile_app->links;
            $file  = $platform === 'ios' ? '/.well-known/apple-app-site-association' : '/.well-known/assetlinks.json';
            $host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
            $url   = 'https://' . $host . $file;

            $result = array( 'url' => $url, 'ok' => false, 'message' => '' );

            if ( ! $links ) {
                return $result;
            }

            if ( $links->get_home_path() !== '/' ) {
                $result['message'] = sprintf( _x( 'The site is not at the root of %s, so the app links file has to be served at %s by whatever answers there. Until it is, links open in the browser and website sign-in asks the member to continue.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $host, $url );
                return $result;
            }

            $ours = $platform === 'ios' ? $links->get_apple_app_ids() : $links->get_android_statements();

            if ( empty( $ours ) ) {
                $result['message'] = $platform === 'ios'
                    ? _x( 'The Team ID and the App IDs are needed before the site can name the app in its app links file.', 'WP Admin (Mobile App)', 'bp-better-messages' )
                    : _x( 'The signing keystore and the Firebase app are needed before the site can name the app in its app links file.', 'WP Admin (Mobile App)', 'bp-better-messages' );
                return $result;
            }

            $response = wp_remote_get( $url, array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ) ) );

            if ( is_wp_error( $response ) ) {
                $result['message'] = sprintf( _x( 'The site could not fetch %1$s to check it: %2$s', 'WP Admin (Mobile App)', 'bp-better-messages' ), $url, $response->get_error_message() );
                return $result;
            }

            $code = (int) wp_remote_retrieve_response_code( $response );
            $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

            $how = _x( 'The web server answers this address itself instead of passing it to WordPress. Ask the host to let requests for /.well-known/apple-app-site-association and /.well-known/assetlinks.json reach WordPress (on nginx, a location for /.well-known that falls through to index.php), and remove any file with that name from the .well-known folder.', 'WP Admin (Mobile App)', 'bp-better-messages' );

            if ( $code >= 300 && $code < 400 ) {
                $result['message'] = sprintf( _x( '%s redirects to another address, which Apple and Google do not follow.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $url ) . ' ' . $how;
                return $result;
            }

            if ( $code !== 200 || ! is_array( $data ) ) {
                $result['message'] = sprintf( _x( '%1$s answers %2$s instead of the app links file of this site.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $url, $code ) . ' ' . $how;
                return $result;
            }

            $served = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
            $found  = true;

            if ( $platform === 'ios' ) {
                foreach ( $ours as $app_id ) {
                    if ( strpos( $served, '"' . $app_id . '"' ) === false ) {
                        $found = false;
                    }
                }
            } else {
                foreach ( $ours as $statement ) {
                    if ( ! isset( $statement['target']['package_name'], $statement['target']['sha256_cert_fingerprints'] ) ) {
                        continue;
                    }

                    if ( strpos( $served, '"' . $statement['target']['package_name'] . '"' ) === false ) {
                        $found = false;
                    }

                    foreach ( $statement['target']['sha256_cert_fingerprints'] as $fingerprint ) {
                        if ( strpos( $served, '"' . $fingerprint . '"' ) === false ) {
                            $found = false;
                        }
                    }
                }
            }

            if ( ! $found ) {
                $result['message'] = sprintf( _x( '%s is served, but not with this app in it.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $url ) . ' ' . $how;
                return $result;
            }

            $result['ok']      = true;
            $result['message'] = sprintf( _x( '%s names this app.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $url );

            return $result;
        }

        public function ios_marketing_version( array $release ): string
        {
            $closed_states = Better_Messages()->mobile_app->ios->store_version_closed_states();

            $version = isset( $release['versionString'] ) ? (string) $release['versionString'] : '';

            if( $version === '' ){
                return '1.0';
            }

            $states = array(
                isset( $release['appVersionState'] ) ? (string) $release['appVersionState'] : '',
                isset( $release['appStoreState'] ) ? (string) $release['appStoreState'] : '',
            );

            if( count( array_intersect( $states, $closed_states ) ) > 0 ){
                return $this->incrementMinorVersion( $version );
            }

            return $version;
        }

        public function incrementMinorVersion($version) {
            list($major, $minor) = explode('.', $version);

            $minor++;

            return $major . '.' . $minor;
        }

    }


}

