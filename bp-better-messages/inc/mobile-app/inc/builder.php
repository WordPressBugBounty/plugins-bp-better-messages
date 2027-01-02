<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Mobile_App_Builder' ) ):

    class Better_Messages_Mobile_App_Builder
    {
        const PRODUCT    = 'better-messages';
        const PAGE       = 'better-messages-mobile-app';
        const PREFIX     = 'wordplus_bm';
        const SECRETS    = 'wordplus-app-builder-bm';
        const SCRIPT     = 'better-messages-app-builder';
        const SERVER     = 'https://builder.better-messages.com';
        const ADOPTED    = 'better_messages_app_builder_adopted';
        const ASKED      = 'better_messages_app_builder_ids_asked';
        const RETRIED    = 'better_messages_app_builder_retried';
        const OUTDATED   = 'better_messages_app_builder_outdated';
        const DOWNLOAD   = 'better_messages_app_old_build';
        const KEYSTORE   = 'better_messages_app_old_keystore';
        const LATER      = 'better_messages_app_builder_ios';
        const PER_PAGE   = 50;
        const IOS_IDS    = 'better-messages-app-ios-identifiers';
        const IDENTIFIER = '/^[A-Za-z0-9.\-]{1,155}$/D';

        const IOS_FIELDS = array(
            'identifier'                  => 'iosBundleProd',
            'dev_identifier'              => 'iosBundleDev',
            'notification_identifier'     => 'iosBundleService',
            'dev_notification_identifier' => 'iosBundleServiceDev',
            'broadcast_identifier'        => 'iosBundleBroadcast',
            'dev_broadcast_identifier'    => 'iosBundleBroadcastDev',
        );

        private static $forced = false;

        private static $part = '';

        private static $websocket = null;

        private static $listing = false;

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Mobile_App_Builder();
            }

            return $instance;
        }

        public function __construct()
        {
            add_filter( 'wordplus_app_builder_hosts', array( $this, 'register' ) );
            add_action( 'admin_init', array( $this, 'maybe_adopt' ) );
            add_action( 'admin_post_' . self::DOWNLOAD, array( $this, 'download_old_build' ) );
            add_action( 'admin_post_' . self::KEYSTORE, array( $this, 'download_old_keystore' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'register_script' ), 5 );
            add_action( 'ba_check_build_statuses', array( $this, 'refresh' ) );
            add_action( self::LATER, array( $this, 'adopt_ios' ) );
        }

        public static function websocket(): bool
        {
            return null !== self::$websocket ? self::$websocket : better_messages_is_websocket_build();
        }

        public function refresh()
        {
            $builder = self::adopted_builder();

            if ( ! $builder ) {
                return;
            }

            if ( method_exists( $builder, 'refresh' ) ) {
                $builder->refresh();
            }

            if ( method_exists( $builder, 'builds' ) ) {
                $this->remember_outdated( (array) $builder->builds() );
            }
        }

        public function remember_outdated( array $builds )
        {
            $seen     = array();
            $outdated = array();
            $latest   = array();

            foreach ( $builds as $build ) {
                if ( ! is_array( $build ) || ( isset( $build['status'] ) && 'built' !== $build['status'] ) ) {
                    continue;
                }

                $platform = (string) ( $build['platform'] ?? '' );
                $type     = (string) ( $build['type'] ?? '' );

                $latest[ $platform ] = max( $latest[ $platform ] ?? 0, (int) ( $build['core']['latest'] ?? 0 ), (int) ( $build['core']['revision'] ?? 0 ) );

                if ( '' === $platform || isset( $seen[ $platform . $type ] ) ) {
                    continue;
                }

                $seen[ $platform . $type ] = true;

                if ( ! empty( $build['outdated'] ) ) {
                    $outdated[] = array( 'id' => (int) ( $build['id'] ?? 0 ), 'platform' => $platform, 'type' => $type );
                }
            }

            $news = Better_Messages_Mobile_App_Builds::core_news( $outdated ? wp_list_pluck( $outdated, 'platform' ) : array_keys( $latest ), $latest );

            update_option( self::OUTDATED, array(
                'revision'   => $news['revision'],
                'notes'      => $news['notes'],
                'builds'     => $outdated,
                'checked_at' => time(),
            ), false );
        }

        public static function builder()
        {
            if ( false !== self::$forced ) {
                return self::$forced;
            }

            if ( ! class_exists( 'WordPlus_SDK' ) || ! method_exists( 'WordPlus_SDK', 'app_builder' ) ) {
                return null;
            }

            $builder = WordPlus_SDK::instance()->app_builder( self::PRODUCT );

            return is_object( $builder ) && method_exists( $builder, 'host' ) && self::PRODUCT === $builder->host() ? $builder : null;
        }

        public static function adopted_builder()
        {
            return self::is_adopted() ? self::builder() : null;
        }

        public static function is_adopted(): bool
        {
            $state = get_option( self::ADOPTED, false );

            return is_array( $state ) && ! empty( $state['at'] );
        }

        public static function was_refused( string $name ): bool
        {
            $state = get_option( self::ADOPTED, false );

            return is_array( $state ) && isset( $state['refused'] ) && is_array( $state['refused'] ) && array_key_exists( $name, $state['refused'] );
        }

        public static function carries_part(): bool
        {
            return file_exists( '' !== self::$part ? self::$part : Better_Messages()->path . 'vendor/sdk/src/class-app-builder.php' );
        }

        public function register( $hosts )
        {
            $hosts = is_array( $hosts ) ? $hosts : array();

            $hosts[ self::PRODUCT ] = array(
                'licence'           => 'better-messages',
                'page'              => self::PAGE,
                'capability'        => 'manage_options',
                'storage'           => array( 'prefix' => self::PREFIX, 'secrets' => self::SECRETS ),
                'header'            => array( $this, 'header' ),
                'core_version'      => array( $this, 'core_version' ),
                'sections'          => array( 'login', 'lock', 'account_deletion', 'splash_color', 'screenshots', 'lock_preview' ),
                'fixed'             => array( $this, 'fixed' ),
                'can_build'         => array( $this, 'can_build' ),
                'ios_capabilities'  => array(
                    'app'       => array( 'PUSH_NOTIFICATIONS', 'ASSOCIATED_DOMAINS', 'USERNOTIFICATIONS_COMMUNICATION', 'USERNOTIFICATIONS_TIMESENSITIVE', 'APP_GROUPS' ),
                    'broadcast' => array( 'APP_GROUPS' ),
                ),
                'build_info'        => array( $this, 'build_info' ),
                'bundle'            => array( $this, 'bundle' ),
                'readiness'         => array( $this, 'readiness' ),
                'locked'            => array( $this, 'locked' ),
                'devices'           => array(
                    'list'     => array( $this, 'devices' ),
                    'sign_out' => array( $this, 'sign_out_device' ),
                    'search'   => true,
                ),
                'old_builds'        => array(
                    'list'    => array( $this, 'old_builds' ),
                    'status'  => array( $this, 'old_build_status' ),
                    'delete'  => array( $this, 'delete_old_build' ),
                    'release' => array( $this, 'release_old_build' ),
                    'upload'  => array( $this, 'old_build_upload' ),
                ),
                'keystore_fallback' => array( $this, 'keystore_fallback' ),
                'script'            => self::SCRIPT,
            );

            return $hosts;
        }

        public function header(): array
        {
            return array(
                'plugin'   => 'better-messages',
                'subtitle' => 'Better Messages',
                'icon'     => Better_Messages()->url . 'assets/images/icon.svg',
                'version'  => Better_Messages()->version,
                'links'    => array(
                    array( 'href' => 'https://www.better-messages.com/docs/mobile-app/', 'label' => _x( 'Documentation', 'WP Admin (Mobile App)', 'bp-better-messages' ), 'icon' => 'docs' ),
                    array( 'href' => admin_url( 'admin.php?page=better-messages-contact' ), 'label' => _x( 'Contact us', 'WP Admin (Mobile App)', 'bp-better-messages' ), 'icon' => 'support' ),
                ),
            );
        }

        public function core_version(): string
        {
            return (string) Better_Messages()->version;
        }

        public function fixed(): array
        {
            if ( ! Better_Messages()->mobile_app || ! Better_Messages()->mobile_app->settings->account_deletion_off_in_buddypress() ) {
                return array();
            }

            return array(
                'accountDeletion' => array(
                    'value'  => 'off',
                    'reason' => _x( 'BuddyPress has account deletion turned off, so the app offers none.', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                ),
            );
        }

        public function build_info( $info = array(), $platform = '', $type = '' ): array
        {
            $builds = Better_Messages_Mobile_App_Builds::instance();

            $build = array(
                'domain'       => Better_Messages()->functions->get_site_domain(),
                'api_url'      => esc_url_raw( get_rest_url( null, '/better-messages/v1/' ) ),
                'links_host'   => $builds->get_links_host(),
                'links_prefix' => $builds->get_links_prefix(),
            );

            if ( 'android' === $platform ) {
                $build['android_location'] = self::android_location();
            }

            return $build;
        }

        public static function android_location(): string
        {
            $settings = Better_Messages()->settings;

            if ( '1' !== (string) ( $settings['locationEnable'] ?? '0' ) || '1' !== (string) ( $settings['locationAllowGeolocate'] ?? '1' ) ) {
                return 'none';
            }

            return '1' === (string) ( $settings['locationHighAccuracy'] ?? '1' ) ? 'precise' : 'approximate';
        }

        public function bundle( $platform = '', $type = '' ): string
        {
            $scripts = Better_Messages()->mobile_app ? Better_Messages()->mobile_app->scripts : null;

            if ( ! $scripts || ! method_exists( $scripts, 'get_build_bundle' ) ) {
                return '';
            }

            $bundle = $scripts->get_build_bundle();
            $bytes  = is_string( $bundle ) ? base64_decode( $bundle, true ) : false;

            if ( ! is_string( $bytes ) || '' === $bytes ) {
                return '';
            }

            $file = tempnam( get_temp_dir(), 'bm-app-bundle' );

            if ( ! $file || false === file_put_contents( $file, $bytes ) ) {
                return '';
            }

            register_shutdown_function( static function () use ( $file ) {
                if ( file_exists( $file ) ) {
                    unlink( $file );
                }
            } );

            return $file;
        }

        public function readiness( $platform = '', $type = '' ): array
        {
            $needs = array();
            $state = get_option( self::ADOPTED, array() );
            $state = is_array( $state ) ? $state : array();

            if ( 'ios' === $platform && ! empty( $state['pending'] ) ) {
                $needs[] = array(
                    'id'     => 'bm_ios_identifiers',
                    'label'  => _x( 'The App IDs chosen before', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'state'  => 'missing',
                    'detail' => _x( 'The site could not read every App ID it built with before. Connect App Store Connect on the iOS tab and open this page again, or check the App IDs on the iOS tab, so the new builds keep the same App IDs.', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'to'     => '#/ios',
                );
            }

            if ( 'android' === $platform && isset( $state['keystore'] ) && 'refused' === $state['keystore'] ) {
                $needs[] = array(
                    'id'     => 'bm_android_key',
                    'label'  => _x( 'The signing key used before', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'state'  => 'missing',
                    'detail' => _x( 'The signing key this site built with before could not be moved to this page. Apps in Google Play can only be updated with it, so builds wait until it is uploaded on the Android tab. Open this to download it with its passwords.', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'to'     => $this->keystore_url(),
                );
            }

            if ( in_array( $platform, array( 'ios', 'android' ), true ) && Better_Messages()->mobile_app && Better_Messages()->mobile_app->links ) {
                $check   = Better_Messages_Mobile_App_Builds::instance()->check_link_files( $platform );
                $needs[] = array(
                    'id'     => 'bm_link_file',
                    'label'  => 'ios' === $platform ? _x( 'The app links file of iPhone', 'WP Admin (Mobile App)', 'bp-better-messages' ) : _x( 'The app links file of Android', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'state'  => ! empty( $check['ok'] ) ? 'ready' : 'warning',
                    'detail' => (string) $check['message'],
                    'to'     => '',
                );
            }

            return $needs;
        }

        public function can_build(): bool
        {
            return (bool) Better_Messages_Mobile_App()->can_build;
        }

        public function locked()
        {
            if ( Better_Messages_Mobile_App()->can_build ) {
                return null;
            }

            $text = _x( 'Building the app needs the WebSocket version with an active licence. Everything else on this page is yours to set up now, and your settings are kept.', 'WP Admin (Mobile App)', 'bp-better-messages' );

            if ( ! self::websocket() && Better_Messages()->functions->can_use_premium_code() && class_exists( 'Better_Messages_License' ) ) {
                return array(
                    'text'   => $text,
                    'button' => _x( 'Download and install WebSocket version', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                    'url'    => Better_Messages_License::ACCOUNT_URL,
                );
            }

            $can_change = class_exists( 'Better_Messages_License_Admin' ) && Better_Messages_License_Admin::instance()->can_change_license();

            return array(
                'text'   => $text,
                'button' => _x( 'Get WebSocket License', 'WP Admin (Mobile App)', 'bp-better-messages' ),
                'url'    => $can_change ? admin_url( 'admin.php?page=better-messages-pricing' ) : 'https://www.better-messages.com/pricing/',
            );
        }

        public function devices( $args = array() ): array
        {
            global $wpdb;

            $args   = is_array( $args ) ? $args : array();
            $page   = max( 1, (int) ( $args['page'] ?? 1 ) );
            $search = trim( (string) ( $args['search'] ?? '' ) );
            $table  = Better_Messages_Mobile_App()->devices_table;
            $where  = '';
            $values = array();

            if ( '' !== $search ) {
                $like   = '%' . $wpdb->esc_like( $search ) . '%';
                $where  = "`users`.`display_name` LIKE %s OR `users`.`user_login` LIKE %s OR `users`.`user_email` LIKE %s OR `devices`.`name` LIKE %s OR `devices`.`model` LIKE %s OR `devices`.`app_id` LIKE %s OR `devices`.`app_name` LIKE %s";
                $values = array_fill( 0, 7, $like );

                $platforms = array_keys( array_filter( array( 'ios' => 'iOS iPhone', 'android' => 'Android' ), static function ( $words ) use ( $search ) {
                    return false !== stripos( $words, $search );
                } ) );
                if ( $platforms ) {
                    $where .= ' OR `devices`.`platform` IN (' . implode( ',', array_fill( 0, count( $platforms ), '%s' ) ) . ')';
                    $values = array_merge( $values, $platforms );
                }
                $where = "WHERE ( {$where} )";
            }

            $from  = "FROM `{$table}` AS `devices` LEFT JOIN `{$wpdb->users}` AS `users` ON `users`.`ID` = `devices`.`user_id` {$where}";
            $count = "SELECT COUNT(*) {$from}";
            $total = (int) $wpdb->get_var( $values ? $wpdb->prepare( $count, $values ) : $count );
            $pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
            $page  = min( $page, $pages );

            $select = "SELECT `devices`.* {$from} ORDER BY COALESCE( `devices`.`last_active`, `devices`.`last_login`, `devices`.`created_at` ) DESC, `devices`.`id` DESC LIMIT %d OFFSET %d";
            $rows   = (array) $wpdb->get_results( $wpdb->prepare( $select, array_merge( $values, array( self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) ) ), ARRAY_A );

            return array(
                'rows'  => array_map( array( $this, 'device_row' ), $rows ),
                'total' => $total,
                'page'  => $page,
                'pages' => $pages,
            );
        }

        private function device_row( array $row ): array
        {
            $user_id  = (int) $row['user_id'];
            $user     = $user_id > 0 ? Better_Messages()->functions->rest_user_item( $user_id ) : array();
            $used     = '';
            $revision = (int) ( $row['core_revision'] ?? 0 );
            $core     = Better_Messages_Mobile_App_Builds::known_core( (string) $row['platform'] );

            foreach ( array( 'last_active', 'last_login', 'created_at' ) as $column ) {
                if ( ! empty( $row[ $column ] ) ) {
                    $used = (string) $row[ $column ];
                    break;
                }
            }

            $calls = '' !== (string) $row['push_token_voip'] || ( 'android' === $row['platform'] && '' !== (string) $row['push_token'] );

            return array(
                'device'    => (string) $row['id'],
                'name'      => isset( $user['name'] ) ? (string) $user['name'] : '',
                'avatar'    => isset( $user['avatar'] ) ? (string) $user['avatar'] : '',
                'url'       => $user_id > 0 ? get_edit_user_link( $user_id ) : '',
                'app'       => '' !== (string) $row['app_name'] ? (string) $row['app_name'] : (string) $row['app_id'],
                'platform'  => (string) $row['platform'],
                'model'     => trim( (string) $row['name'] . ' ' . (string) $row['model'] ),
                'user'      => $user_id,
                'os'        => (string) ( $row['osVersion'] ?? '' ),
                'simulator' => '1' === (string) ( $row['isVirtual'] ?? '' ),
                'version'   => (string) ( $row['app_version'] ?? '' ),
                'push'      => '' !== (string) $row['push_token'] || '' !== (string) $row['push_token_voip'],
                'calls'     => $calls,
                'used'      => '' !== $used ? (int) strtotime( $used . ' UTC' ) : 0,
                'revision'  => $revision,
                'outdated'  => $revision > 0 && $revision < (int) ( $core['revision'] ?? 0 ),
            );
        }

        public function sign_out_device( $device )
        {
            $id = absint( $device );

            if ( $id <= 0 || 0 === Better_Messages_Mobile_App_Devices::instance()->sign_out_devices( array( 'id' => $id ), 'admin' ) ) {
                return new WP_Error( 'bm_app_device_not_found', _x( 'This device is not signed in any more', 'Mobile App', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            return true;
        }

        private function server(): string
        {
            return untrailingslashit( (string) apply_filters( 'better_messages_mobile_app_builder_server', self::SERVER ) );
        }

        private function part_build_ids(): array
        {
            $builder = self::builder();

            if ( self::$listing || ! $builder || ! method_exists( $builder, 'builds' ) ) {
                return array();
            }

            self::$listing = true;

            try {
                $builds = (array) $builder->builds();
            } finally {
                self::$listing = false;
            }

            $ids = array();

            foreach ( $builds as $build ) {
                if ( is_array( $build ) && empty( $build['old'] ) && ! empty( $build['id'] ) ) {
                    $ids[ (int) $build['id'] ] = true;
                }
            }

            return $ids;
        }

        private function old_row( int $id ): ?array
        {
            global $wpdb;

            if ( $id <= 0 || isset( $this->part_build_ids()[ $id ] ) ) {
                return null;
            }

            $table = Better_Messages_Mobile_App()->builds_table;
            $row   = $wpdb->get_row( $wpdb->prepare( "SELECT `id`, `site_id`, `platform`, `type`, `status`, `secret`, `build_info`, `created_at` FROM `{$table}` WHERE `id` = %d AND `secret` IS NOT NULL AND `secret` != ''", $id ), ARRAY_A );

            return is_array( $row ) ? $row : null;
        }

        private static function info( array $row ): array
        {
            $info = json_decode( (string) $row['build_info'], true );

            return is_array( $info ) ? $info : array();
        }

        public function old_builds(): array
        {
            global $wpdb;

            if ( self::$listing ) {
                return array();
            }

            $table = Better_Messages_Mobile_App()->builds_table;
            $rows  = (array) $wpdb->get_results( "SELECT `id`, `platform`, `type`, `status`, `build_info`, `created_at` FROM `{$table}` WHERE `secret` IS NOT NULL AND `secret` != '' ORDER BY `id` DESC", ARRAY_A );
            $part  = $rows ? $this->part_build_ids() : array();
            $rows  = array_filter( $rows, static function ( $row ) use ( $part ) {
                return ! isset( $part[ (int) $row['id'] ] );
            } );

            return array_map( array( $this, 'old_build_item' ), array_values( $rows ) );
        }

        private function old_build_item( array $row ): array
        {
            $info       = self::info( $row );
            $identifier = 'ios' === $row['platform'] ? (string) ( $info['bundle']['identifier'] ?? '' ) : (string) ( $info['package_name'] ?? '' );
            $at         = isset( $info['created_at'] ) ? (int) $info['created_at'] : (int) strtotime( (string) $row['created_at'] . ' UTC' );
            $channel    = (string) ( $info['core_channel'] ?? '' );
            $known      = Better_Messages_Mobile_App_Builds::known_core( (string) $row['platform'] );
            $core       = array(
                'channel'  => $channel,
                'revision' => (int) ( $info['core_revision'] ?? 0 ),
            );

            if ( ! empty( $known['revision'] ) && ( '' === $channel || '' === (string) ( $known['channel'] ?? '' ) || (string) $known['channel'] === $channel ) ) {
                $core['latest'] = (int) $known['revision'];
            }

            $days = (int) ( $known['retention_days'] ?? 0 );

            return array(
                'id'          => (int) $row['id'],
                'platform'    => (string) $row['platform'],
                'type'        => (string) $row['type'],
                'status'      => (string) $row['status'],
                'at'          => $at,
                'app_name'    => (string) ( $info['app_name'] ?? '' ),
                'identifier'  => $identifier,
                'version'     => isset( $info['version'] ) ? (string) $info['version'] : '',
                'mkt_version' => isset( $info['mkt_version'] ) ? (string) $info['mkt_version'] : '',
                'core'        => $core,
                'upload'      => 'ios' === $row['platform'] && 'production' === $row['type'] && 'built' === $row['status'],
                'icon'        => is_string( $info['app_icon'] ?? null ) ? $info['app_icon'] : '',
                'devices'     => 'development' === $row['type'] && is_array( $info['devices'] ?? null ) ? $info['devices'] : array(),
            ) + ( $days > 0 && $at > 0 ? array( 'kept_until' => $at + $days * DAY_IN_SECONDS ) : array() );
        }

        public function old_build_status( $id )
        {
            $row = $this->old_row( (int) $id );

            if ( ! $row ) {
                return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            $builds = Better_Messages_Mobile_App_Builds::instance();
            $info   = self::info( $row );
            $stale  = ! in_array( $row['status'], array( 'built', 'failed' ), true ) || ( 'failed' === $row['status'] && ! array_key_exists( 'build_error', $info ) );

            if ( $stale ) {
                $response = $builds->request_build_status( $row, 10 );

                if ( is_wp_error( $response ) ) {
                    return $response;
                }

                $builds->apply_build_status( $row, $response );
                $row = $this->old_row( (int) $id );

                if ( ! $row ) {
                    return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
                }

                $info = self::info( $row );
            }

            $error = isset( $info['build_error'] ) && is_array( $info['build_error'] ) ? $info['build_error'] : null;
            $kept  = 'built' === $row['status'] && $this->old_file_kept( $row );

            return array(
                'status'   => (string) $row['status'],
                'failure'  => 'failed' === $row['status'] && $error ? (string) $error['code'] : '',
                'error'    => 'failed' === $row['status'] ? $error : null,
                'core'     => array(
                    'channel'  => (string) ( $info['core_channel'] ?? '' ),
                    'revision' => (int) ( $info['core_revision'] ?? 0 ),
                ),
                'download' => $kept ? $this->download_url( (int) $row['id'] ) : '',
                'install'  => $kept ? $this->old_install_url( $row ) : '',
            );
        }

        private function old_file_kept( array $row ): bool
        {
            $url      = preg_replace( '#/\?#', '?', $this->old_file_url( $row ), 1 );
            $response = wp_remote_head( $url, array( 'timeout' => 10, 'redirection' => 0 ) );

            return is_wp_error( $response ) || 404 !== (int) wp_remote_retrieve_response_code( $response );
        }

        private function old_install_url( array $row ): string
        {
            if ( 'android' === $row['platform'] ) {
                return 'production' === $row['type'] ? '' : $this->old_file_url( $row );
            }

            if ( 'development' !== $row['type'] ) {
                return '';
            }

            $manifest = add_query_arg( array(
                'id'      => (int) $row['id'],
                'site_id' => $row['site_id'],
                'secret'  => $row['secret'],
            ), $this->server() . '/api/getDevelopmentManifest' );

            return 'itms-services://?action=download-manifest&url=' . rawurlencode( $manifest );
        }

        public function download_url( int $id ): string
        {
            return add_query_arg( array(
                'action'   => self::DOWNLOAD,
                'id'       => $id,
                '_wpnonce' => wp_create_nonce( self::DOWNLOAD . '_' . $id ),
            ), admin_url( 'admin-post.php' ) );
        }

        public function old_file_url( array $row ): string
        {
            $endpoint = 'getIpa';

            if ( 'android' === $row['platform'] ) {
                $endpoint = 'production' === $row['type'] ? 'getAab' : 'getApk';
            }

            return add_query_arg( array(
                'id'      => (int) $row['id'],
                'site_id' => $row['site_id'],
                'secret'  => $row['secret'],
            ), $this->server() . '/api/' . $endpoint . '/' );
        }

        public function old_file_name( array $row ): string
        {
            $info      = self::info( $row );
            $name      = sanitize_file_name( (string) ( $info['app_name'] ?? '' ) );
            $extension = 'ios' === $row['platform'] ? 'ipa' : ( 'production' === $row['type'] ? 'aab' : 'apk' );

            return ( '' !== $name ? $name : 'app' ) . '-' . (int) $row['id'] . '.' . $extension;
        }

        public function fetch_old_build( int $id )
        {
            $row = $this->old_row( $id );

            if ( ! $row || 'built' !== $row['status'] ) {
                return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $file     = tempnam( get_temp_dir(), 'bm-app-build' );
            $response = wp_remote_get( $this->old_file_url( $row ), array(
                'timeout'  => 300,
                'stream'   => true,
                'filename' => $file,
            ) );

            if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_readable( $file ) || 0 === (int) filesize( $file ) ) {
                if ( file_exists( $file ) ) {
                    unlink( $file );
                }

                return new WP_Error( 'download_failed', _x( 'The build server did not give the file. It may be past the time builds are kept.', 'WP Admin (Mobile App)', 'bp-better-messages' ), array( 'status' => 502 ) );
            }

            return array( 'path' => $file, 'name' => $this->old_file_name( $row ) );
        }

        public function download_old_build()
        {
            $id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html_x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ), '', array( 'response' => 403 ) );
            }

            check_admin_referer( self::DOWNLOAD . '_' . $id );

            $file = $this->fetch_old_build( $id );

            if ( is_wp_error( $file ) ) {
                wp_die( esc_html( $file->get_error_message() ), '', array( 'response' => (int) ( $file->get_error_data()['status'] ?? 500 ) ) );
            }

            nocache_headers();
            header( 'Content-Type: application/octet-stream' );
            header( 'Content-Disposition: attachment; filename="' . $file['name'] . '"' );
            header( 'Content-Length: ' . filesize( $file['path'] ) );
            header( 'X-Content-Type-Options: nosniff' );
            readfile( $file['path'] );
            unlink( $file['path'] );
            exit;
        }

        public function keystore_url(): string
        {
            return add_query_arg( array(
                'action'   => self::KEYSTORE,
                '_wpnonce' => wp_create_nonce( self::KEYSTORE ),
            ), admin_url( 'admin-post.php' ) );
        }

        public function old_keystore_copy()
        {
            $state = get_option( self::ADOPTED, array() );
            $key   = is_array( $state ) && 'refused' === ( $state['keystore'] ?? '' ) ? $this->keystore_fallback() : null;

            if ( ! $key ) {
                return new WP_Error( 'no_keystore', _x( 'There is no signing key from before to download.', 'WP Admin (Mobile App)', 'bp-better-messages' ), array( 'status' => 404 ) );
            }

            $text = implode( "\r\n", array(
                'Keystore password: ' . $key['store_password'],
                'Key alias: ' . $key['alias'],
                'Key password: ' . $key['key_password'],
                'SHA-256: ' . $key['fingerprint'],
                '',
            ) );

            return self::zip( array( 0 === strpos( $key['bytes'], "\x30" ) ? 'keystore.p12' : 'keystore.jks' => $key['bytes'], 'keystore.txt' => $text ) );
        }

        public function download_old_keystore()
        {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( esc_html_x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ), '', array( 'response' => 403 ) );
            }

            check_admin_referer( self::KEYSTORE );

            $zip = $this->old_keystore_copy();

            if ( is_wp_error( $zip ) ) {
                wp_die( esc_html( $zip->get_error_message() ), '', array( 'response' => 404 ) );
            }

            nocache_headers();
            header( 'Content-Type: application/zip' );
            header( 'Content-Disposition: attachment; filename="android-signing-key.zip"' );
            header( 'Content-Length: ' . strlen( $zip ) );
            header( 'X-Content-Type-Options: nosniff' );
            file_put_contents( 'php://output', $zip );
            exit;
        }

        private static function zip( array $files ): string
        {
            $body  = '';
            $index = '';

            foreach ( $files as $name => $bytes ) {
                $size   = strlen( $bytes );
                $fields = pack( 'vvvvvVVVvv', 20, 0, 0, 0, 33, crc32( $bytes ), $size, $size, strlen( $name ), 0 );
                $index .= "PK\x01\x02" . pack( 'v', 20 ) . $fields . pack( 'vvvVV', 0, 0, 0, 0, strlen( $body ) ) . $name;
                $body  .= "PK\x03\x04" . $fields . $name . $bytes;
            }

            return $body . $index . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, count( $files ), count( $files ), strlen( $index ), strlen( $body ), 0 );
        }

        public function delete_old_build( $id )
        {
            global $wpdb;

            $row = $this->old_row( (int) $id );

            if ( ! $row ) {
                return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            $request = wp_remote_request( $this->server() . '/api/deleteBuild', array(
                'method'  => 'DELETE',
                'timeout' => 30,
                'body'    => array(
                    'id'      => (int) $row['id'],
                    'site_id' => $row['site_id'],
                    'secret'  => $row['secret'],
                ),
            ) );

            $good = Better_Messages()->functions->is_response_good( $request );

            if ( true !== $good ) {
                return $good;
            }

            $response = json_decode( (string) wp_remote_retrieve_body( $request ), true );

            if ( 200 !== (int) wp_remote_retrieve_response_code( $request ) ) {
                return new WP_Error( 'request_failed', is_array( $response ) && isset( $response['error'] ) ? (string) $response['error'] : 'The network request failed.' );
            }

            if ( 'deleted' === $response ) {
                $wpdb->delete( Better_Messages_Mobile_App()->builds_table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
            }

            return true;
        }

        public function release_old_build( $id, $retry = false )
        {
            $row = $this->old_row( (int) $id );

            if ( ! $row ) {
                return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            if ( 'ios' !== $row['platform'] || 'production' !== $row['type'] || 'built' !== $row['status'] ) {
                return new WP_Error( 'invalid_build', _x( 'Only a finished iPhone build for the App Store can be uploaded to TestFlight.', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            $data = array(
                'id'          => (int) $row['id'],
                'site_id'     => $row['site_id'],
                'secret'      => $row['secret'],
                'credentials' => get_option( 'better-messages-app-ios-auth', false ),
            );

            if ( $retry ) {
                $data['retry'] = true;
            }

            $request = wp_remote_post( $this->server() . '/api/releaseBuild', array(
                'body'    => $data,
                'timeout' => 30,
            ) );

            $good = Better_Messages()->functions->is_response_good( $request );

            if ( true !== $good ) {
                return $good;
            }

            $result = json_decode( (string) wp_remote_retrieve_body( $request ), true );

            if ( 200 !== (int) wp_remote_retrieve_response_code( $request ) ) {
                return new WP_Error( 'request_failed', is_array( $result ) && isset( $result['error'] ) && is_string( $result['error'] ) ? sanitize_text_field( $result['error'] ) : 'The network request failed.' );
            }

            return array(
                'status' => 'in-queue',
                'result' => is_array( $result ) && isset( $result['message'] ) && is_string( $result['message'] ) ? sanitize_text_field( $result['message'] ) : '',
            );
        }

        public function old_build_upload( $id )
        {
            $row = $this->old_row( (int) $id );

            if ( ! $row || 'built' !== $row['status'] ) {
                return new WP_Error( 'invalid_build', _x( 'The build does not exist', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            $request = wp_remote_get( add_query_arg( array(
                'build_id' => (int) $row['id'],
                'site_id'  => $row['site_id'],
                'secret'   => $row['secret'],
            ), $this->server() . '/api/getUploadStatus' ), array( 'timeout' => 30 ) );

            if ( 404 === (int) wp_remote_retrieve_response_code( $request ) && false !== strpos( (string) wp_remote_retrieve_body( $request ), 'not-started' ) ) {
                return array( 'status' => 'not-started', 'result' => '' );
            }

            $good = Better_Messages()->functions->is_response_good( $request );

            if ( true !== $good ) {
                return $good;
            }

            $answer = json_decode( (string) wp_remote_retrieve_body( $request ), true );

            if ( 200 !== (int) wp_remote_retrieve_response_code( $request ) ) {
                return new WP_Error( 'request_failed', is_array( $answer ) && isset( $answer['error'] ) && is_string( $answer['error'] ) ? sanitize_text_field( $answer['error'] ) : 'The network request failed.' );
            }

            $status = is_array( $answer ) && isset( $answer['status'] ) && is_string( $answer['status'] ) ? $answer['status'] : 'not-started';
            $errors = is_array( $answer ) && isset( $answer['errors'] ) && is_array( $answer['errors'] ) ? array_filter( $answer['errors'], 'is_string' ) : array();

            return array( 'status' => $status, 'result' => implode( ' ', array_map( 'sanitize_text_field', $errors ) ) );
        }

        public function keystore_fallback()
        {
            $stored = get_option( 'better-messages-app-android-keystore', false );

            if ( ! is_array( $stored ) || empty( $stored['keystore'] ) ) {
                return null;
            }

            $bytes = base64_decode( (string) $stored['keystore'], true );

            if ( ! is_string( $bytes ) || '' === $bytes ) {
                return null;
            }

            $info  = isset( $stored['info'] ) && is_array( $stored['info'] ) ? $stored['info'] : array();
            $store = (string) ( $info['keyStorePassword'] ?? '' );

            return array(
                'bytes'          => $bytes,
                'alias'          => (string) ( $info['keyAlias'] ?? '' ),
                'store_password' => $store,
                'key_password'   => isset( $info['keyPassword'] ) && '' !== (string) $info['keyPassword'] ? (string) $info['keyPassword'] : $store,
                'fingerprint'    => Better_Messages_Mobile_App_Android::instance()->keystore_fingerprint( $stored ),
            );
        }

        public function known_identifiers(): array
        {
            global $wpdb;

            $map      = array();
            $known    = get_option( self::IOS_IDS, array() );
            $state    = get_option( self::ADOPTED, array() );
            $resolved = is_array( $state ) && isset( $state['resolved'] ) && is_array( $state['resolved'] ) ? $state['resolved'] : array();

            foreach ( ( is_array( $known ) ? $known : array() ) + $resolved as $resource => $identifier ) {
                if ( is_string( $identifier ) && preg_match( self::IDENTIFIER, $identifier ) ) {
                    $map[ (string) $resource ] = $identifier;
                }
            }

            $table = Better_Messages_Mobile_App()->builds_table;
            $rows  = (array) $wpdb->get_col( "SELECT `build_info` FROM `{$table}` WHERE `platform` = 'ios' ORDER BY `id` DESC LIMIT 50" );

            foreach ( $rows as $raw ) {
                $info = json_decode( (string) $raw, true );

                if ( ! is_array( $info ) ) {
                    continue;
                }

                foreach ( array( 'bundle', 'notification_bundle', 'broadcast_bundle' ) as $key ) {
                    $bundle = isset( $info[ $key ] ) && is_array( $info[ $key ] ) ? $info[ $key ] : null;

                    if ( $bundle && isset( $bundle['id'], $bundle['identifier'] ) && is_string( $bundle['identifier'] ) && preg_match( self::IDENTIFIER, $bundle['identifier'] ) && ! isset( $map[ (string) $bundle['id'] ] ) ) {
                        $map[ (string) $bundle['id'] ] = $bundle['identifier'];
                    }
                }
            }

            return $map;
        }

        private function newest_info( string $platform, string $type ): array
        {
            global $wpdb;

            $table = Better_Messages_Mobile_App()->builds_table;
            $raw   = $wpdb->get_var( $wpdb->prepare( "SELECT `build_info` FROM `{$table}` WHERE `platform` = %s AND `type` = %s ORDER BY `id` DESC LIMIT 1", $platform, $type ) );
            $info  = is_string( $raw ) ? json_decode( $raw, true ) : null;

            return is_array( $info ) ? $info : array();
        }

        public function adoption( bool $apple = false ): array
        {
            $option   = get_option( 'better-messages-app-settings', false );
            $settings = is_array( $option ) ? $option : array();
            $data     = array();
            $pending  = array();
            $later    = false;

            if ( is_array( $option ) ) {
                $ios     = $this->adopted_ios( $settings, $pending, $apple );
                $android = $this->adopted_android( $settings );
                $app     = $this->adopted_app( $settings );
                $later   = ! $apple && isset( $ios['identifier'] ) && ! isset( $pending['dev_identifier'] ) && $this->has_apple_key();

                if ( $ios && ! $later && ! isset( $pending['identifier'] ) && ! isset( $pending['dev_identifier'] ) ) {
                    $data['ios'] = $ios;
                }

                if ( $android ) {
                    $data['android'] = $android;
                }

                if ( $app ) {
                    $data['app'] = $app;
                }

                if ( ! empty( $settings['screenshotOptions'] ) && Better_Messages()->mobile_app ) {
                    $screenshots = Better_Messages()->mobile_app->settings->sanitize_screenshot_options( $settings['screenshotOptions'] );

                    if ( $screenshots ) {
                        $data['screenshots'] = $screenshots;
                    }
                }
            }

            foreach ( array( 'app_icon' => array( 'appIcon', 1024 ), 'app_splash' => array( 'appSplash', 2732 ), 'notification_icon' => array( 'androidNotificationIcon', 0 ) ) as $name => $source ) {
                $bytes = $this->picture_bytes( $source[0], $source[1] );

                if ( '' !== $bytes ) {
                    $data[ $name ] = $bytes;
                }
            }

            foreach ( array( 'login_logo' => 'loginLogo', 'login_logo_dark' => 'loginLogoDark' ) as $name => $key ) {
                $bytes = $this->picture_bytes( $key, 0 );

                if ( '' !== $bytes ) {
                    $type = strtolower( (string) get_option( 'better-messages-app-settings-file-' . $key . '-extension', '' ) );

                    $data[ $name ] = array(
                        'type'  => 'jpg' === $type ? 'jpeg' : $type,
                        'bytes' => $bytes,
                    );
                }
            }

            $auth = get_option( 'better-messages-app-ios-auth', false );

            if ( is_array( $auth ) && ! empty( $auth['keyID'] ) && ! empty( $auth['issuerID'] ) && ! empty( $auth['apiKey'] ) ) {
                $data['app_store_connect'] = array(
                    'key_id'    => (string) $auth['keyID'],
                    'issuer_id' => (string) $auth['issuerID'],
                    'pem'       => (string) $auth['apiKey'],
                );
            }

            $push = get_option( 'better-messages-app-ios-push-cert', false );

            if ( is_array( $push ) && ! empty( $push['key_id'] ) && ! empty( $push['certificate'] ) ) {
                $data['apns'] = array(
                    'key_id' => (string) $push['key_id'],
                    'pem'    => (string) $push['certificate'],
                );
            }

            $keystore = $this->keystore_fallback();

            if ( $keystore ) {
                $data['keystore'] = $keystore;
            }

            $firebase     = $this->firebase_file( 'prod', (string) ( $settings['androidFirebaseProdAppId'] ?? '' ) );
            $firebase_dev = $this->firebase_file( 'dev', (string) ( $settings['androidFirebaseDevAppId'] ?? '' ) );

            if ( '' !== $firebase ) {
                $data['firebase'] = $firebase;
            }

            if ( '' !== $firebase_dev && $firebase_dev !== $firebase ) {
                $data['firebase_dev'] = $firebase_dev;
            }

            $service     = get_option( 'better-messages-app-android-firebase-service-prod', '' );
            $service_dev = get_option( 'better-messages-app-android-firebase-service-dev', '' );

            if ( is_string( $service ) && '' !== $service ) {
                $data['service'] = $service;
            }

            if ( is_string( $service_dev ) && '' !== $service_dev && $service_dev !== $service ) {
                $data['service_dev'] = $service_dev;
            }

            return array( 'data' => $data, 'pending' => $pending, 'later' => $later );
        }

        private function has_apple_key(): bool
        {
            $auth = get_option( 'better-messages-app-ios-auth', false );

            return is_array( $auth ) && ! empty( $auth['apiKey'] );
        }

        private function adopted_ios( array $settings, array &$pending, bool $apple ): array
        {
            $known = $this->known_identifiers();
            $ios   = array(
                'app_name'     => isset( $settings['iosAppName'] ) ? (string) $settings['iosAppName'] : 'My Messenger',
                'dev_app_name' => isset( $settings['iosAppNameDev'] ) ? (string) $settings['iosAppNameDev'] : 'My Messenger Dev',
            );

            foreach ( self::IOS_FIELDS as $field => $key ) {
                $resource = isset( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';

                if ( '' === $resource ) {
                    continue;
                }

                if ( isset( $known[ $resource ] ) ) {
                    $ios[ $field ] = $known[ $resource ];
                } else {
                    $pending[ $field ] = $resource;
                }
            }

            foreach ( array( '' => 'identifier', 'dev_' => 'dev_identifier' ) as $prefix => $app ) {
                foreach ( array( 'notification', 'broadcast' ) as $kind ) {
                    $field = $prefix . $kind . '_identifier';

                    if ( isset( $ios[ $field ] ) && ( ! isset( $ios[ $app ] ) || 0 !== stripos( $ios[ $field ], $ios[ $app ] . '.' ) ) ) {
                        unset( $ios[ $field ] );
                    }
                }
            }

            $team = isset( $settings['iosAppTeamId'] ) ? strtoupper( trim( (string) $settings['iosAppTeamId'] ) ) : '';

            if ( '' === $team ) {
                $push = get_option( 'better-messages-app-ios-push-cert', false );
                $team = is_array( $push ) && isset( $push['team_id'] ) ? strtoupper( trim( (string) $push['team_id'] ) ) : '';
            }

            if ( '' !== $team ) {
                $ios['team_id'] = $team;
            }

            $last = $this->newest_info( 'ios', 'production' );

            if ( ! empty( $last['mkt_version'] ) ) {
                $ios['mkt_version'] = (string) $last['mkt_version'];
            }

            if ( isset( $last['version'] ) && is_numeric( $last['version'] ) ) {
                $ios['version'] = (string) ( (int) $last['version'] + 1 );
            }

            $apple = $apple && isset( $ios['identifier'] ) && ! isset( $pending['dev_identifier'] ) ? $this->apple_versions( $ios['identifier'] ) : array();

            if ( $apple ) {
                $ios['mkt_version'] = $apple['mkt_version'];
                $ios['version']     = (string) max( (int) ( $ios['version'] ?? 0 ), $apple['version'] );
            }

            return $ios;
        }

        private function apple_versions( string $identifier ): array
        {
            $auth = get_option( 'better-messages-app-ios-auth', false );

            if ( ! is_array( $auth ) || empty( $auth['apiKey'] ) || ! Better_Messages()->mobile_app || ! Better_Messages()->mobile_app->ios || ! Better_Messages()->mobile_app->builds ) {
                return array();
            }

            $ios = Better_Messages()->mobile_app->ios;
            $app = $ios->get_app_id_from_bundle( $identifier );

            if ( is_wp_error( $app ) || ! is_scalar( $app ) || '' === (string) $app ) {
                return array();
            }

            $build   = $ios->get_last_build( $app );
            $release = $ios->get_last_version( $app );

            if ( ( is_wp_error( $build ) && 'build_not_found' !== $build->get_error_code() ) || ( is_wp_error( $release ) && 'version_not_found' !== $release->get_error_code() ) ) {
                return array();
            }

            return array(
                'version'     => ( is_wp_error( $build ) ? 0 : (int) $build['version'] ) + 1,
                'mkt_version' => is_wp_error( $release ) ? '1.0' : Better_Messages()->mobile_app->builds->ios_marketing_version( $release ),
            );
        }

        private function adopted_android( array $settings ): array
        {
            $android = array(
                'app_name'     => isset( $settings['androidAppNameProd'] ) ? (string) $settings['androidAppNameProd'] : 'My Messenger',
                'dev_app_name' => isset( $settings['androidAppNameDev'] ) ? (string) $settings['androidAppNameDev'] : 'My Messenger Dev',
            );

            $package     = $this->firebase_package( 'prod', (string) ( $settings['androidFirebaseProdAppId'] ?? '' ) );
            $dev_package = $this->firebase_package( 'dev', (string) ( $settings['androidFirebaseDevAppId'] ?? '' ) );

            if ( '' !== $package ) {
                $android['package_name'] = $package;
            }

            if ( '' !== $dev_package ) {
                $android['dev_package_name'] = $dev_package;
            }

            $marketing = get_option( 'better-messages-app-android-marketing-version', false );

            if ( is_string( $marketing ) && '' !== $marketing ) {
                $android['mkt_version'] = $marketing;
            }

            $last = get_option( 'better-messages-app-android-last-release-version', false );

            if ( false !== $last && is_numeric( $last ) ) {
                $android['version'] = (string) ( (int) $last + 1 );
            }

            $play = isset( $settings['androidPlaySigningFingerprint'] ) ? Better_Messages_Mobile_App_Android::normalize_fingerprint( (string) $settings['androidPlaySigningFingerprint'] ) : '';

            if ( '' !== $play ) {
                $android['play_fingerprint'] = $play;
            }

            return $android;
        }

        private function adopted_app( array $settings ): array
        {
            $pick = function ( string $key, array $allowed, string $default ) use ( $settings ): string {
                $value = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : $default;

                return in_array( $value, $allowed, true ) ? $value : $default;
            };

            $after      = isset( $settings['appLockAfter'] ) && is_numeric( $settings['appLockAfter'] ) ? (int) $settings['appLockAfter'] : 300;
            $height     = isset( $settings['loginLogoHeight'] ) && is_numeric( $settings['loginLogoHeight'] ) ? (int) $settings['loginLogoHeight'] : 100;
            $background = Better_Messages()->mobile_app->settings->sanitize_login_background( $settings );

            return array(
                'loginMethods'            => $pick( 'loginMethods', array( 'both', 'website', 'password' ), 'both' ),
                'termsAndConditions'      => isset( $settings['termsAndConditions'] ) && is_string( $settings['termsAndConditions'] ) ? trim( $settings['termsAndConditions'] ) : '',
                'signOutOnPasswordChange' => ! isset( $settings['signOutOnPasswordChange'] ) || '0' !== (string) $settings['signOutOnPasswordChange'],
                'appLock'                 => $pick( 'appLock', array( 'off', 'choice', 'required' ), 'choice' ),
                'appLockAfter'            => self::nearest( $after, array( 0, 60, 300, 900, 3600 ) ),
                'accountDeletion'         => $pick( 'accountDeletion', array( 'delete', 'request', 'off' ), 'delete' ),
                'loginLogoHeight'         => $height > 0 ? max( 20, min( 1000, $height ) ) : 100,
                'loginBackground'         => $background['loginBackground'],
                'loginGlowColor'          => self::long_color( $background['loginGlowColor'] ),
                'loginGlowColorDark'      => self::long_color( $background['loginGlowColorDark'] ),
                'loginGlowStrength'       => (int) $background['loginGlowStrength'],
                'loginGlowSpread'         => (int) $background['loginGlowSpread'],
                'loginGlowPosition'       => $background['loginGlowPosition'],
                'appSplashColor'          => self::long_color( isset( $settings['appSplashColor'] ) && is_string( $settings['appSplashColor'] ) ? $settings['appSplashColor'] : '' ),
            );
        }

        public static function long_color( string $color ): string
        {
            $color = strtolower( trim( $color ) );

            if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $short ) ) {
                return '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
            }

            return preg_match( '/^#[0-9a-f]{6}$/', $color ) ? $color : '';
        }

        private static function nearest( int $value, array $allowed ): int
        {
            $best = $allowed[0];

            foreach ( $allowed as $option ) {
                if ( abs( $option - $value ) < abs( $best - $value ) ) {
                    $best = $option;
                }
            }

            return $best;
        }

        private function firebase_client( string $type, string $selected ): ?array
        {
            $raw  = get_option( 'better-messages-app-android-firebase-' . $type, '' );
            $file = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;

            if ( '' === $selected || ! is_array( $file ) || empty( $file['client'] ) || ! is_array( $file['client'] ) ) {
                return null;
            }

            foreach ( $file['client'] as $client ) {
                if ( isset( $client['client_info']['mobilesdk_app_id'] ) && $client['client_info']['mobilesdk_app_id'] === $selected ) {
                    $file['client'] = array( $client );

                    return $file;
                }
            }

            return null;
        }

        private function firebase_file( string $type, string $selected ): string
        {
            $file = $this->firebase_client( $type, $selected );

            return $file ? (string) wp_json_encode( $file ) : '';
        }

        private function firebase_package( string $type, string $selected ): string
        {
            $file = $this->firebase_client( $type, $selected );

            return $file && isset( $file['client'][0]['client_info']['android_client_info']['package_name'] ) ? (string) $file['client'][0]['client_info']['android_client_info']['package_name'] : '';
        }

        private function picture_bytes( string $key, int $size ): string
        {
            $base64 = get_option( 'better-messages-app-settings-file-' . $key, '' );
            $bytes  = is_string( $base64 ) && '' !== $base64 ? base64_decode( $base64, true ) : false;

            if ( ! is_string( $bytes ) || '' === $bytes ) {
                return '';
            }

            return $size > 0 ? $this->exact_square( $bytes, $size ) : $bytes;
        }

        private function exact_square( string $bytes, int $size ): string
        {
            $image = @getimagesizefromstring( $bytes );

            if ( ! $image || ( $image[0] === $size && $image[1] === $size && IMAGETYPE_PNG === $image[2] ) || $image[0] !== $image[1] || $image[0] < $size ) {
                return $bytes;
            }

            $source = tempnam( get_temp_dir(), 'bm-app-picture' );
            file_put_contents( $source, $bytes );

            $editor = wp_get_image_editor( $source );
            $result = $bytes;

            if ( ! is_wp_error( $editor ) && ( $image[0] === $size || ! is_wp_error( $editor->resize( $size, $size, true ) ) ) ) {
                $saved = $editor->save( $source . '.png', 'image/png' );

                if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && is_readable( $saved['path'] ) ) {
                    $result = (string) file_get_contents( $saved['path'] );
                    unlink( $saved['path'] );
                }
            }

            unlink( $source );

            return $result;
        }

        public function maybe_adopt()
        {
            if ( wp_doing_ajax() || self::is_adopted() ) {
                return;
            }

            $builder = self::builder();

            if ( $builder && method_exists( $builder, 'adopt' ) ) {
                $this->adopt( $builder );
            }
        }

        public function adopt( $builder ): array
        {
            $adoption = $this->adoption( false );
            $result   = $builder->adopt( $adoption['data'] );

            if ( ! is_array( $result ) ) {
                return array();
            }

            $adopted = isset( $result['adopted'] ) && is_array( $result['adopted'] ) ? array_values( $result['adopted'] ) : array();
            $kept    = isset( $result['kept'] ) && is_array( $result['kept'] ) ? array_values( $result['kept'] ) : array();
            $refused = isset( $result['refused'] ) && is_array( $result['refused'] ) ? $result['refused'] : array();

            $keystore = 'none';

            if ( isset( $adoption['data']['keystore'] ) ) {
                $keystore = isset( $refused['keystore'] ) ? 'refused' : ( in_array( 'keystore', $kept, true ) ? 'kept' : 'adopted' );
            }

            $state = array(
                'at'       => time(),
                'version'  => (string) Better_Messages()->version,
                'adopted'  => $adopted,
                'kept'     => $kept,
                'refused'  => array_map( 'strval', $refused ),
                'pending'  => $adoption['pending'],
                'keystore' => $keystore,
            );

            if ( $adoption['later'] ) {
                $state['later'] = true;

                if ( ! wp_next_scheduled( self::LATER ) ) {
                    wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::LATER );
                }
            }

            update_option( self::ADOPTED, $state, false );

            return $state;
        }

        public function adopt_ios(): bool
        {
            $state   = get_option( self::ADOPTED, false );
            $builder = self::builder();

            if ( ! is_array( $state ) || empty( $state['later'] ) || ! $builder || ! method_exists( $builder, 'adopt' ) ) {
                return false;
            }

            unset( $state['later'] );
            update_option( self::ADOPTED, $state, false );

            $moved    = in_array( 'ios', array_merge( (array) ( $state['adopted'] ?? array() ), (array) ( $state['kept'] ?? array() ) ), true );
            $adoption = $moved ? array() : $this->adoption( true );

            if ( isset( $adoption['data']['ios'] ) ) {
                $this->settle_ios( $state, $builder->adopt( array( 'ios' => $adoption['data']['ios'] ) ) );
                update_option( self::ADOPTED, $state, false );
            }

            return true;
        }

        private function settle_ios( array &$state, $result )
        {
            if ( ! is_array( $result ) || isset( $result['refused']['ios'] ) ) {
                $state['refused']['ios'] = is_array( $result ) ? (string) $result['refused']['ios'] : '';
            } else {
                $state[ in_array( 'ios', (array) ( $result['kept'] ?? array() ), true ) ? 'kept' : 'adopted' ][] = 'ios';
            }
        }

        public function page_load()
        {
            $this->adopt_ios();
            $this->retry_refused();
            $this->resolve_identifiers();
        }

        public function retry_refused(): bool
        {
            $state   = get_option( self::ADOPTED, false );
            $builder = self::builder();

            if ( ! is_array( $state ) || empty( $state['refused'] ) || ! is_array( $state['refused'] ) || ! $builder || ! method_exists( $builder, 'adopt' ) || get_transient( self::RETRIED ) ) {
                return false;
            }

            set_transient( self::RETRIED, 1, 10 * MINUTE_IN_SECONDS );

            $data = array_intersect_key( $this->adoption( isset( $state['refused']['ios'] ) )['data'], $state['refused'] );

            if ( ! $data ) {
                return false;
            }

            $result = $builder->adopt( $data );

            if ( ! is_array( $result ) ) {
                return false;
            }

            $settled = array_merge( (array) ( $result['adopted'] ?? array() ), (array) ( $result['kept'] ?? array() ) );

            foreach ( $settled as $name ) {
                unset( $state['refused'][ $name ] );
            }

            foreach ( (array) ( $result['refused'] ?? array() ) as $name => $reason ) {
                $state['refused'][ $name ] = (string) $reason;
            }

            if ( isset( $data['keystore'] ) ) {
                $state['keystore'] = isset( $state['refused']['keystore'] ) ? 'refused' : ( in_array( 'keystore', (array) ( $result['kept'] ?? array() ), true ) ? 'kept' : 'adopted' );
            }

            update_option( self::ADOPTED, $state, false );

            return count( $settled ) > 0;
        }

        public function resolve_identifiers(): bool
        {
            $state = get_option( self::ADOPTED, false );

            if ( ! is_array( $state ) || empty( $state['pending'] ) || get_transient( self::ASKED ) ) {
                return false;
            }

            $builder = self::builder();

            if ( ! $builder || ! method_exists( $builder, 'apple_identifiers' ) ) {
                return false;
            }

            set_transient( self::ASKED, 1, 10 * MINUTE_IN_SECONDS );

            $found = $builder->apple_identifiers( array_values( array_unique( array_map( 'strval', $state['pending'] ) ) ) );

            if ( ! is_array( $found ) ) {
                return false;
            }

            $resolved = isset( $state['resolved'] ) && is_array( $state['resolved'] ) ? $state['resolved'] : array();
            $before   = count( $resolved );

            foreach ( $state['pending'] as $resource ) {
                if ( isset( $found[ $resource ] ) && is_string( $found[ $resource ] ) && preg_match( self::IDENTIFIER, $found[ $resource ] ) ) {
                    $resolved[ (string) $resource ] = $found[ $resource ];
                }
            }

            if ( count( $resolved ) === $before ) {
                return false;
            }

            $state['resolved'] = $resolved;
            update_option( self::ADOPTED, $state, false );

            $moved            = in_array( 'ios', array_merge( (array) ( $state['adopted'] ?? array() ), (array) ( $state['kept'] ?? array() ) ), true );
            $adoption         = $this->adoption( ! $moved );
            $state['pending'] = $adoption['pending'];

            if ( isset( $adoption['data']['ios'] ) && ! $moved ) {
                unset( $state['later'] );
                $this->settle_ios( $state, $builder->adopt( array( 'ios' => $adoption['data']['ios'] ) ) );
            }

            update_option( self::ADOPTED, $state, false );

            return true;
        }

        public function register_script( $hook = '' )
        {
            if ( false === strpos( (string) $hook, self::PAGE ) ) {
                return;
            }

            $file = 'assets/admin/app-builder-host.min.js';

            if ( ( defined( 'BM_DEV' ) || defined( 'BM_DEV_ADMIN' ) ) && file_exists( Better_Messages()->path . 'assets/admin/app-builder-host.js' ) ) {
                $file = 'assets/admin/app-builder-host.js';
            }

            if ( ! file_exists( Better_Messages()->path . $file ) ) {
                return;
            }

            $version = Better_Messages()->version . '.' . filemtime( Better_Messages()->path . $file );
            $deps    = array( 'react', 'react-dom', 'wp-element' );

            if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
                $deps[] = 'react-jsx-runtime';
            }

            $i18n_url = Better_Messages_Translations()->get_php_translation_file_url( 'better-messages-admin' );

            if ( $i18n_url ) {
                wp_register_script( 'better-messages-admin-i18n', $i18n_url, array(), Better_Messages_Translations()->get_translation_file_version( 'better-messages-admin' ), false );
                $deps[] = 'better-messages-admin-i18n';
            } else {
                $inline = Better_Messages_Translations()->get_inline_translations( 'better-messages-admin' );

                if ( $inline ) {
                    wp_register_script( 'better-messages-admin-i18n-inline', false, array(), null, false );
                    wp_add_inline_script( 'better-messages-admin-i18n-inline', 'window.Better_Messages_i18n=' . wp_json_encode( $inline, JSON_UNESCAPED_UNICODE ) . ';' );
                    $deps[] = 'better-messages-admin-i18n-inline';
                }
            }

            wp_register_script( self::SCRIPT, Better_Messages()->url . $file, $deps, $version, true );
            wp_add_inline_script( self::SCRIPT, 'window.BM_AppBuilderHost = ' . wp_json_encode( $this->script_data() ) . ';', 'before' );
        }

        public function script_data(): array
        {
            $settings = Better_Messages()->mobile_app ? Better_Messages()->mobile_app->settings : null;

            return array(
                'product'      => self::PRODUCT,
                'appPreview'   => $settings ? $settings->get_app_preview_data() : null,
                'screenshots'  => esc_url_raw( get_rest_url( null, '/better-messages/v1/admin/app/screenshotManifest' ) ),
                'nonce'        => wp_create_nonce( 'wp_rest' ),
                'nativeCalls'  => $settings ? $settings->native_calls_available() : true,
                'pluginUrl'    => Better_Messages()->url,
                'premium'      => (bool) Better_Messages()->functions->can_use_premium_code(),
            );
        }

        public function fallback_page()
        {
            $free = ! self::websocket() || ! self::carries_part();

            echo '<div class="wrap bm-app-builder-fallback">';
            echo '<h1>' . esc_html_x( 'Mobile App', 'Admin Menu', 'bp-better-messages' ) . '</h1>';

            if ( $free ) {
                $this->free_page();
            } else {
                echo '<p>' . esc_html( $this->update_message() ) . '</p>';
            }

            echo '</div>';
        }

        public function update_message(): string
        {
            $lacking = function_exists( 'wordplus_sdk_lacking' ) ? wordplus_sdk_lacking( Better_Messages()->path . 'vendor/sdk' ) : array();
            $plugin  = is_array( $lacking ) ? (string) ( $lacking['plugin'] ?? '' ) : '';

            if ( '' === $plugin || 'Better Messages' === $plugin ) {
                return _x( 'To set up your app, update Better Messages and the other WordPlus plugins on this site to their newest versions.', 'WP Admin (Mobile App)', 'bp-better-messages' );
            }

            return sprintf( _x( 'To set up your app, update %s and Better Messages to their newest versions.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $plugin );
        }

        private function free_page()
        {
            $can_use  = Better_Messages()->functions->can_use_premium_code();
            $download = $can_use && class_exists( 'Better_Messages_License' ) ? Better_Messages_License::ACCOUNT_URL : '';
            $pricing  = class_exists( 'Better_Messages_License_Admin' ) && Better_Messages_License_Admin::instance()->can_change_license() ? admin_url( 'admin.php?page=better-messages-pricing' ) : 'https://www.better-messages.com/pricing/';
            ?>
            <div class="bm-build-lock">
                <p class="bm-build-lock-title"><?php echo esc_html_x( 'Your own mobile app is in the WebSocket version', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></p>
                <p class="bm-build-lock-desc"><?php echo esc_html_x( 'With the WebSocket version this page sets up an app for iPhone and Android with your name, icon and colours. It is built on our build server and comes back signed and ready for the App Store and Google Play.', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></p>
                <p class="bm-build-lock-desc"><?php echo esc_html_x( 'Building it needs an Apple developer account for iPhone, a Google Play developer account for Android, and an active WebSocket licence on this site.', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></p>
                <p>
                    <?php if ( '' !== $download ) : ?>
                        <a class="bm-settings-license-link" href="<?php echo esc_url( $download ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html_x( 'Download and install WebSocket version', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></a>
                    <?php else : ?>
                        <a class="bm-settings-license-link" href="<?php echo esc_url( $pricing ); ?>"><?php echo esc_html_x( 'Get WebSocket License', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></a>
                    <?php endif; ?>
                    <a href="https://www.better-messages.com/docs/mobile-app/" target="_blank" rel="noopener noreferrer"><?php echo esc_html_x( 'Read about the mobile app', 'WP Admin (Mobile App)', 'bp-better-messages' ); ?></a>
                </p>
            </div>
            <?php
        }
    }

endif;

if ( ! function_exists( 'better_messages_app_builder' ) ) {
    function better_messages_app_builder()
    {
        return Better_Messages_Mobile_App_Builder::builder();
    }
}
