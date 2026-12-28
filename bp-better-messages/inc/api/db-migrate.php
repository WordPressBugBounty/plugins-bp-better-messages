<?php
if ( !class_exists( 'Better_Messages_Rest_Api_DB_Migrate' ) ):

    class Better_Messages_Rest_Api_DB_Migrate
    {

        private $db_version = 3.22;

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Rest_Api_DB_Migrate();
            }

            return $instance;
        }

        public function __construct(){
            add_action( 'wp_ajax_bp_messages_admin_import_options', array( $this, 'import_admin_options' ) );
            add_action( 'wp_ajax_bp_messages_admin_export_options', array( $this, 'export_admin_options' ) );
            add_action( 'wp_ajax_better_messages_admin_reset_database', array( $this, 'reset_database' ) );
            add_action( 'wp_ajax_better_messages_admin_sync_users', array( $this, 'sync_users' ) );
        }

        public function sync_users(){
            $nonce    = $_POST['nonce'];
            if ( ! wp_verify_nonce($nonce, 'bm-sync-users') ){
                exit;
            }

            if( ! current_user_can('manage_options') ){
                exit;
            }

            Better_Messages()->users->sync_all_users();

            wp_send_json("User synchronization is finished");
        }

        public function reset_database(){
            $nonce    = $_POST['nonce'];
            if ( ! wp_verify_nonce($nonce, 'bm-reset-database') ){
                exit;
            }

            if( ! current_user_can('manage_options') ){
                exit;
            }

            $this->drop_tables();
            $this->delete_bulk_reports();
            $this->first_install();

            $settings = get_option( 'bp-better-chat-settings', array() );
            $settings['updateTime'] = time();
            update_option( 'bp-better-chat-settings', $settings );

            do_action('better_messages_reset_database');

            wp_send_json("Database was reset");
        }

        public function export_admin_options(){

            $nonce    = $_POST['nonce'];
            if ( ! wp_verify_nonce($nonce, 'bm-import-options') ){
                exit;
            }

            if( ! current_user_can('manage_options') ){
                exit;
            }

            $options = get_option( 'bp-better-chat-settings', array() );
            wp_send_json(base64_encode(json_encode($options)));
        }

        public function import_admin_options(){

            $nonce    = $_POST['nonce'];
            if ( ! wp_verify_nonce($nonce, 'bm-import-options') ){
                exit;
            }

            if( ! current_user_can('manage_options') ){
                exit;
            }

            $settings = sanitize_text_field($_POST['settings']);

            $options  = base64_decode( $settings );
            $options  = json_decode( $options, true );

            if( is_null( $options ) ){
                wp_send_json_error('Error to decode data');
            } else {
                update_option( 'bp-better-chat-settings', $options );
                wp_send_json_success('Succesfully imported');
            }
        }

        public function get_tables(){
            return [
                bm_get_table('threads'),
                bm_get_table('threadsmeta'),
                bm_get_table('mentions'),
                bm_get_table('messages'),
                bm_get_table('meta'),
                bm_get_table('recipients'),
                bm_get_table('moderation'),
                bm_get_table('guests'),
                bm_get_table('users'),
                bm_get_table('roles'),
                bm_get_table('bulk_jobs'),
                bm_get_table('bulk_job_threads'),
                bm_get_table('ai_usage'),
                bm_get_table('ai_failures'),
                bm_get_table('files'),
                bm_get_table('scheduled'),
                bm_get_table('refused'),
                bm_get_table('group_calls'),
                bm_get_table('planned_calls'),
                bm_get_table('call_line'),
                bm_get_table('chat_minutes'),
                bm_get_table('e2e_thread_keys'),
                bm_get_table('locked_items'),
                bm_get_table('locked_files'),
                bm_get_table('locked_sends'),
                bm_get_table('locked_many'),
                bm_get_table('locked_opened'),
            ];
        }

        public function locked_items_table_sql(){
            return "CREATE TABLE `" . bm_get_table('locked_items') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `seller` bigint(20) NOT NULL,
                    `buyer` bigint(20) NOT NULL DEFAULT 0,
                    `request` bigint(20) NOT NULL DEFAULT 0,
                    `hidden` longtext NOT NULL,
                    `state` varchar(20) NOT NULL DEFAULT 'offered',
                    `why` varchar(40) NOT NULL DEFAULT '',
                    `looks` longtext NOT NULL,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `updated_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `seller_state` (`seller`, `state`),
                    KEY `state_updated` (`state`, `updated_at`)
                ) ENGINE=InnoDB;";
        }

        public function locked_files_table_sql(){
            return "CREATE TABLE `" . bm_get_table('locked_files') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `item` bigint(20) NOT NULL DEFAULT 0,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `seller` bigint(20) NOT NULL,
                    `path` varchar(190) NOT NULL,
                    `file_key` varchar(255) NOT NULL,
                    `name` text NOT NULL,
                    `mime` varchar(100) NOT NULL DEFAULT '',
                    `kind` varchar(10) NOT NULL DEFAULT 'file',
                    `size` bigint(20) NOT NULL DEFAULT 0,
                    `seconds` int(11) NOT NULL DEFAULT 0,
                    `width` int(11) NOT NULL DEFAULT 0,
                    `height` int(11) NOT NULL DEFAULT 0,
                    `preview` text NOT NULL,
                    `place` int(11) NOT NULL DEFAULT 0,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `item_place` (`item`, `place`),
                    KEY `seller_item` (`seller`, `item`, `created_at`)
                ) ENGINE=InnoDB;";
        }

        public function locked_sends_table_sql(){
            return "CREATE TABLE `" . bm_get_table('locked_sends') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `item` bigint(20) NOT NULL,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `seller` bigint(20) NOT NULL,
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `many` bigint(20) NOT NULL DEFAULT 0,
                    `teaser` text NOT NULL,
                    `price` bigint(20) NOT NULL,
                    `prices` text NOT NULL,
                    `intent` varchar(64) NOT NULL DEFAULT '',
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `seller_intent` (`seller`, `intent`),
                    KEY `item_index` (`item`),
                    KEY `message_index` (`message_id`)
                ) ENGINE=InnoDB;";
        }

        public function locked_many_table_sql(){
            return "CREATE TABLE `" . bm_get_table('locked_many') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `item` bigint(20) NOT NULL,
                    `send` bigint(20) NOT NULL,
                    `seller` bigint(20) NOT NULL,
                    `price` bigint(20) NOT NULL,
                    `who` text NOT NULL,
                    `people` longtext NOT NULL,
                    `total` int(11) NOT NULL DEFAULT 0,
                    `place` int(11) NOT NULL DEFAULT 0,
                    `sent` int(11) NOT NULL DEFAULT 0,
                    `late` int(11) NOT NULL DEFAULT 0,
                    `missed` text NOT NULL,
                    `state` varchar(20) NOT NULL DEFAULT 'waiting',
                    `why` varchar(40) NOT NULL DEFAULT '',
                    `intent` varchar(64) NOT NULL DEFAULT '',
                    `start_at` bigint(20) NOT NULL DEFAULT 0,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `updated_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `seller_intent` (`seller`, `intent`),
                    KEY `state_start` (`blog_id`, `state`, `start_at`),
                    KEY `item_index` (`item`)
                ) ENGINE=InnoDB;";
        }

        public function locked_opened_table_sql(){
            return "CREATE TABLE `" . bm_get_table('locked_opened') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `item` bigint(20) NOT NULL,
                    `member` bigint(20) NOT NULL,
                    `file` bigint(20) NOT NULL DEFAULT 0,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `send` bigint(20) NOT NULL DEFAULT 0,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `try` int(11) NOT NULL DEFAULT 1,
                    `state` varchar(10) NOT NULL DEFAULT 'asked',
                    `price` bigint(20) NOT NULL DEFAULT 0,
                    `whole` bigint(20) NOT NULL DEFAULT 0,
                    `ticket` varchar(190) NOT NULL DEFAULT '',
                    `request` bigint(20) NOT NULL DEFAULT 0,
                    `why` varchar(40) NOT NULL DEFAULT '',
                    `asked_at` bigint(20) NOT NULL DEFAULT 0,
                    `opened_at` bigint(20) NOT NULL DEFAULT 0,
                    `closed_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `item_member_file` (`item`, `member`, `file`),
                    KEY `member_opened` (`member`, `state`, `opened_at`)
                ) ENGINE=InnoDB;";
        }

        public function e2e_thread_keys_table_sql(){
            return "CREATE TABLE `" . bm_get_table('e2e_thread_keys') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `thread_id` bigint(20) NOT NULL,
                    `key_number` int(11) NOT NULL,
                    `user_id` bigint(20) NOT NULL,
                    `locked_key` text NOT NULL,
                    `made_for` varchar(64) NOT NULL DEFAULT '',
                    `sender_id` bigint(20) NOT NULL,
                    `sender_key` varchar(255) NOT NULL DEFAULT '',
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `opened_at` bigint(20) NOT NULL DEFAULT 0,
                    `reported_at` bigint(20) NOT NULL DEFAULT 0,
                    `reports` int(11) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `thread_key_user` (`thread_id`, `key_number`, `user_id`),
                    KEY `user_id_index` (`user_id`)
                ) ENGINE=InnoDB;";
        }

        public function group_calls_table_sql(){
            return "CREATE TABLE `" . bm_get_table('group_calls') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `thread_id` bigint(20) NOT NULL,
                    `type` varchar(10) NOT NULL DEFAULT 'video',
                    `started_by` bigint(20) NOT NULL DEFAULT 0,
                    `started_at` bigint(20) NOT NULL DEFAULT 0,
                    `ended_at` bigint(20) NOT NULL DEFAULT 0,
                    `joined` int(11) NOT NULL DEFAULT 0,
                    `peak` int(11) NOT NULL DEFAULT 0,
                    `people` longtext NOT NULL,
                    `recording_id` bigint(20) NOT NULL DEFAULT 0,
                    `credits` decimal(14,4) NOT NULL DEFAULT 0,
                    `sampled_at` bigint(20) NOT NULL DEFAULT 0,
                    `call_id` varchar(32) DEFAULT NULL,
                    `counted` tinyint(1) NOT NULL DEFAULT 0,
                    `planned` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `call_id` (`call_id`),
                    KEY `blog_ended` (`blog_id`, `ended_at`),
                    KEY `thread_type` (`thread_id`, `type`, `ended_at`)
                ) ENGINE=InnoDB;";
        }

        public function call_line_table_sql(){
            return "CREATE TABLE `" . bm_get_table('call_line') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `person` bigint(20) NOT NULL,
                    `member` bigint(20) NOT NULL DEFAULT 0,
                    `kind` varchar(10) NOT NULL,
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `type` varchar(10) NOT NULL DEFAULT '',
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `since` bigint(20) NOT NULL DEFAULT 0,
                    `until` bigint(20) NOT NULL DEFAULT 0,
                    `turn` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `one` (`person`, `member`, `kind`, `blog_id`),
                    KEY `member` (`member`),
                    KEY `message_id` (`message_id`),
                    KEY `blog_kind` (`blog_id`, `kind`, `until`)
                ) ENGINE=InnoDB;";
        }

        public function chat_minutes_table_sql(){
            return "CREATE TABLE `" . bm_get_table('chat_minutes') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `thread_id` bigint(20) NOT NULL,
                    `member` bigint(20) NOT NULL,
                    `person` bigint(20) NOT NULL,
                    `open` tinyint(1) DEFAULT NULL,
                    `rev` bigint(20) NOT NULL DEFAULT 0,
                    `state` varchar(10) NOT NULL DEFAULT 'asked',
                    `why` varchar(12) NOT NULL DEFAULT '',
                    `since` bigint(20) NOT NULL DEFAULT 0,
                    `counted` bigint(20) NOT NULL DEFAULT 0,
                    `upto` bigint(20) NOT NULL DEFAULT 0,
                    `free` bigint(20) NOT NULL DEFAULT 0,
                    `funded` bigint(20) NOT NULL DEFAULT 0,
                    `member_at` bigint(20) NOT NULL DEFAULT 0,
                    `person_at` bigint(20) NOT NULL DEFAULT 0,
                    `member_ran` bigint(20) NOT NULL DEFAULT 0,
                    `person_ran` bigint(20) NOT NULL DEFAULT 0,
                    `owed` bigint(20) NOT NULL DEFAULT 0,
                    `typed` bigint(20) NOT NULL DEFAULT 0,
                    `quiet` bigint(20) NOT NULL DEFAULT 0,
                    `times` text NOT NULL,
                    `agreement` varchar(64) NOT NULL DEFAULT '',
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `one` (`member`, `open`, `blog_id`),
                    KEY `person` (`person`, `open`),
                    KEY `thread_id` (`thread_id`, `open`),
                    KEY `blog_open` (`blog_id`, `open`, `since`)
                ) ENGINE=InnoDB;";
        }

        public function planned_calls_table_sql(){
            return "CREATE TABLE `" . bm_get_table('planned_calls') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `thread_id` bigint(20) NOT NULL,
                    `type` varchar(10) NOT NULL DEFAULT 'video',
                    `title` text NOT NULL,
                    `starts_at` bigint(20) NOT NULL DEFAULT 0,
                    `ends_at` bigint(20) NOT NULL DEFAULT 0,
                    `host` bigint(20) NOT NULL DEFAULT 0,
                    `places` int(11) NOT NULL DEFAULT 0,
                    `state` varchar(20) NOT NULL DEFAULT 'planned',
                    `call_id` varchar(32) NOT NULL DEFAULT '',
                    `rules` text NOT NULL,
                    `created_by` bigint(20) NOT NULL DEFAULT 0,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `updated_at` bigint(20) NOT NULL DEFAULT 0,
                    `revision` int(11) NOT NULL DEFAULT 0,
                    `reminded_at` bigint(20) NOT NULL DEFAULT 0,
                    `started_at` bigint(20) NOT NULL DEFAULT 0,
                    `ended_at` bigint(20) NOT NULL DEFAULT 0,
                    `seconds` bigint(20) NOT NULL DEFAULT 0,
                    `seen_at` bigint(20) NOT NULL DEFAULT 0,
                    `run_id` varchar(32) NOT NULL DEFAULT '',
                    `counted` tinyint(1) NOT NULL DEFAULT 0,
                    `reserve` tinyint(1) NOT NULL DEFAULT 0,
                    `places_rev` int(11) NOT NULL DEFAULT 0,
                    `places_at` bigint(20) NOT NULL DEFAULT 0,
                    `places_said` text NULL,
                    PRIMARY KEY (`id`),
                    KEY `blog_state` (`blog_id`, `state`, `starts_at`),
                    KEY `thread_state` (`thread_id`, `state`, `starts_at`),
                    KEY `host_state` (`host`, `state`),
                    KEY `call_id` (`call_id`),
                    KEY `run_id` (`run_id`)
                ) ENGINE=InnoDB;";
        }

        public function ai_failures_table_sql(){
            return "CREATE TABLE `" . bm_get_table('ai_failures') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `bot_id` bigint(20) NOT NULL DEFAULT 0,
                    `area` varchar(20) NOT NULL DEFAULT '',
                    `kind` varchar(20) NOT NULL DEFAULT '',
                    `provider` varchar(60) NOT NULL DEFAULT '',
                    `model` varchar(190) NOT NULL DEFAULT '',
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `user_id` bigint(20) NOT NULL DEFAULT 0,
                    `error` text NOT NULL,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `bot_id_created_at` (`bot_id`, `created_at`),
                    KEY `created_at_index` (`created_at`)
                ) ENGINE=InnoDB;";
        }

        public function refused_table_sql(){
            return "CREATE TABLE `" . bm_get_table('refused') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `sender_id` bigint(20) NOT NULL,
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `kind` varchar(20) NOT NULL DEFAULT 'message',
                    `word` varchar(190) NOT NULL DEFAULT '',
                    `message` longtext NOT NULL,
                    `same` varchar(64) NOT NULL DEFAULT '',
                    `times` int(11) NOT NULL DEFAULT 1,
                    `first_at` bigint(20) NOT NULL DEFAULT 0,
                    `last_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `blog_last` (`blog_id`, `last_at`),
                    KEY `sender_last` (`sender_id`, `last_at`),
                    KEY `thread_id_index` (`thread_id`)
                ) ENGINE=InnoDB;";
        }

        public function scheduled_table_sql(){
            return "CREATE TABLE `" . bm_get_table('scheduled') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `thread_id` bigint(20) NOT NULL,
                    `sender_id` bigint(20) NOT NULL,
                    `message` longtext NOT NULL,
                    `meta` longtext NOT NULL,
                    `attachments` text NOT NULL,
                    `send_at` bigint(20) NOT NULL DEFAULT 0,
                    `next_try` bigint(20) NOT NULL DEFAULT 0,
                    `status` varchar(20) NOT NULL DEFAULT 'scheduled',
                    `attempts` int(11) NOT NULL DEFAULT 0,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `error` varchar(64) NOT NULL DEFAULT '',
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `updated_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `status_next_try` (`blog_id`, `status`, `next_try`),
                    KEY `sender_status` (`sender_id`, `status`),
                    KEY `thread_sender` (`thread_id`, `sender_id`)
                ) ENGINE=InnoDB;";
        }

        public function files_table_sql(){
            return "CREATE TABLE `" . bm_get_table('files') . "` (
                    `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                    `blog_id` bigint(20) NOT NULL DEFAULT 1,
                    `attachment_id` bigint(20) DEFAULT NULL,
                    `object_id` bigint(20) unsigned NOT NULL DEFAULT 0,
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `uploader_id` bigint(20) NOT NULL DEFAULT 0,
                    `name` varchar(1024) NOT NULL DEFAULT '',
                    `mime` varchar(100) NOT NULL DEFAULT '',
                    `size` bigint(20) unsigned NOT NULL DEFAULT 0,
                    `kind` varchar(10) NOT NULL DEFAULT 'file',
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    `updated_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `blog_attachment` (`blog_id`, `attachment_id`),
                    KEY `object_id` (`object_id`),
                    KEY `blog_thread_created` (`blog_id`, `thread_id`, `created_at`),
                    KEY `blog_uploader` (`blog_id`, `uploader_id`),
                    KEY `blog_created` (`blog_id`, `created_at`)
                ) ENGINE=InnoDB;";
        }

        public function move_storage_to_sdk(){
            global $wpdb;

            $files_table = bm_get_table('files');

            if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $files_table ) ) !== $files_table ){
                return;
            }

            if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'object_id'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$files_table}` ADD COLUMN `object_id` bigint(20) unsigned NOT NULL DEFAULT 0 AFTER `attachment_id`, ADD INDEX `object_id` (`object_id`)" );
            }

            $storage = Better_Messages_Storage();
            $sdk     = $storage->sdk();

            if( ! $sdk ){
                return;
            }

            $sdk->get_settings();

            $has_old_columns = ! empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'location'" ) );

            if( $has_old_columns && $sdk->install() ){
                $blog_id = get_current_blog_id();
                $base    = trailingslashit( $storage->base_dir_name() );
                $objects = $sdk->table();
                $last    = 0;

                do {
                    $rows = $wpdb->get_results( $wpdb->prepare(
                        "SELECT * FROM `{$files_table}` WHERE `blog_id` = %d AND `id` > %d ORDER BY `id` ASC LIMIT 500",
                        $blog_id, $last
                    ) );

                    foreach( $rows as $row ){
                        $last = (int) $row->id;

                        if( $row->attachment_id === null ){
                            if( in_array( $row->state, array( 'deleting', 'removing', 'delete_failed' ), true ) && $row->object_key !== '' ){
                                $wpdb->insert( $objects, array(
                                    'blog_id'         => $blog_id,
                                    'location'        => (string) $row->location,
                                    'object_key'      => (string) $row->object_key,
                                    'state'           => 'deleting',
                                    'attempts'        => (int) $row->attempts,
                                    'next_attempt_at' => (int) $row->next_attempt_at,
                                    'error'           => $row->error,
                                    'created_at'      => (int) $row->created_at,
                                    'updated_at'      => time(),
                                ) );
                            } else if( $row->state === 'uploading' && $row->object_key !== '' && $row->location !== '' ){
                                $wpdb->insert( $objects, array(
                                    'blog_id'         => $blog_id,
                                    'location'        => (string) $row->location,
                                    'object_key'      => (string) $row->object_key,
                                    'state'           => 'deleting',
                                    'next_attempt_at' => time(),
                                    'created_at'      => (int) $row->created_at,
                                    'updated_at'      => time(),
                                ) );
                            }

                            $wpdb->delete( $files_table, array( 'id' => (int) $row->id ) );
                            continue;
                        }

                        $attachment_id = (int) $row->attachment_id;
                        $file          = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
                        $location      = (string) $row->location;
                        $object_key    = (string) $row->object_key;

                        if( $location === '' ){
                            $location   = (string) get_post_meta( $attachment_id, Better_Messages_Storage::META_LOCATION, true );
                            $object_key = (string) get_post_meta( $attachment_id, Better_Messages_Storage::META_KEY, true );
                        }

                        $state = (string) $row->state;

                        if( $state === 'moving' ){
                            $state = $object_key !== '' && $location !== '' ? 'stored' : ( $location !== '' ? 'pending_move' : 'local' );
                        }

                        if( ! in_array( $state, array( 'local', 'pending_move', 'stored', 'failed', 'deleting', 'removing', 'delete_failed' ), true ) ){
                            $state = $location !== '' && $object_key !== '' ? 'stored' : 'local';
                        }

                        if( in_array( $state, array( 'local', 'failed' ), true ) && $location !== '' && $object_key !== '' ){
                            $state = 'stored';
                        }

                        $deleting = in_array( $state, array( 'deleting', 'removing', 'delete_failed' ), true );
                        $existing = $sdk->get( Better_Messages_Storage::PLUGIN, $attachment_id, '', true );

                        if( $existing ){
                            $object_id = (int) $existing->id;
                        } else {
                            $wpdb->insert( $objects, array(
                                'blog_id'         => $blog_id,
                                'plugin'          => Better_Messages_Storage::PLUGIN,
                                'ref'             => $deleting && ! get_post( $attachment_id ) ? null : $attachment_id,
                                'variant'         => '',
                                'path'            => $file,
                                'item_key'        => strpos( $file, $base ) === 0 ? substr( $file, strlen( $base ) ) : ltrim( $file, '/' ),
                                'name'            => mb_substr( (string) $row->name, 0, 255 ),
                                'mime'            => $row->kind === 'e2e' ? 'application/octet-stream' : Better_Messages_Storage::stored_type( (string) $row->mime ),
                                'size'            => (int) $row->size,
                                'user_id'         => (int) $row->uploader_id,
                                'location'        => in_array( $state, array( 'local', 'failed' ), true ) ? '' : $location,
                                'target'          => $row->target === null ? null : (string) $row->target,
                                'object_key'      => in_array( $state, array( 'local', 'failed', 'pending_move' ), true ) ? '' : $object_key,
                                'state'           => $state === 'removing' ? 'deleting' : $state,
                                'attempts'        => (int) $row->attempts,
                                'next_attempt_at' => (int) $row->next_attempt_at,
                                'error'           => $row->error,
                                'created_at'      => (int) $row->created_at,
                                'updated_at'      => time(),
                            ) );

                            $object_id = (int) $wpdb->insert_id;
                        }

                        if( $object_id > 0 ){
                            $wpdb->update( $files_table, array( 'object_id' => $object_id ), array( 'id' => (int) $row->id ) );
                        }
                    }
                } while( count( $rows ) === 500 );

                $missing = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->postmeta} m LEFT JOIN `{$objects}` o ON o.`blog_id` = %d AND o.`plugin` = %s AND o.`ref` = m.`post_id` AND o.`variant` = '' AND o.`state` = 'stored'
                     WHERE m.`meta_key` = %s AND o.`id` IS NULL",
                    $blog_id, Better_Messages_Storage::PLUGIN, Better_Messages_Storage::META_LOCATION
                ) );

                if( $missing === 0 ){
                    $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE `meta_key` IN ('bm-storage-location','bm-storage-key','bm-storage-size','bm-storage-etag')" );
                }
            }

            $stored = get_option( Better_Messages_Storage::OPTION, false );

            if( is_array( $stored ) && $sdk->has_locations() ){
                update_option( Better_Messages_Storage::OPTION, array( 'groups' => isset( $stored['groups'] ) && is_array( $stored['groups'] ) ? $stored['groups'] : array() ), false );
                delete_option( Better_Messages_Storage::SITE_OPTION );
            }

            foreach( array( 'better_messages_storage_migration', 'better_messages_storage_sweeps', 'better_messages_storage_fallbacks' ) as $option ){
                delete_option( $option );
            }

            $storage->reset_caches();
            $storage->schedule_job();
        }

        public function update_collate(){
            global $wpdb;

            $charset   = $wpdb->charset ? $wpdb->charset : 'utf8mb4';
            $collation = $wpdb->collate ? $wpdb->collate : 'utf8mb4_unicode_ci';

            $tables = [
                bm_get_table('mentions'),
                bm_get_table('messages'),
                bm_get_table('meta'),
                bm_get_table('recipients'),
                bm_get_table('threadsmeta'),
                bm_get_table('threads'),
                bm_get_table('moderation'),
                bm_get_table('guests'),
                bm_get_table('users'),
                bm_get_table('roles'),
                bm_get_table('bulk_jobs'),
                bm_get_table('bulk_job_threads'),
                bm_get_table('ai_usage'),
                bm_get_table('ai_failures'),
                bm_get_table('files'),
                bm_get_table('scheduled'),
                bm_get_table('refused'),
                bm_get_table('group_calls'),
                bm_get_table('planned_calls'),
                bm_get_table('call_line'),
                bm_get_table('chat_minutes'),
                bm_get_table('e2e_thread_keys'),
                bm_get_table('locked_items'),
                bm_get_table('locked_files'),
                bm_get_table('locked_sends'),
                bm_get_table('locked_many'),
                bm_get_table('locked_opened'),
            ];

            if ( class_exists( 'Better_Messages_AI_Knowledge' ) && '1' === get_option( Better_Messages_AI_Knowledge::INSTALLED ) ) {
                $tables[] = Better_Messages_AI_Knowledge::table();
            }

            foreach( $tables as $table ){
                $wpdb->query( "ALTER TABLE `{$table}` CONVERT TO CHARACTER SET {$charset} COLLATE {$collation};" );
            }

            return null;
        }

        public function delete_bulk_reports(){
            global $wpdb;

            $reports = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE `post_type` = 'bpbm-bulk-report'");

            if( count($reports) > 0 ){
                foreach ( $reports as $report ){
                    wp_delete_post( $report, true );
                }
            }
        }

        public function drop_tables(){
            global $wpdb;
            $drop_tables = $this->get_tables();

            foreach ( $drop_tables as $table ){
                $wpdb->query("DROP TABLE IF EXISTS {$table}");
            }

            delete_option('better_messages_2_db_version');
        }

        public function first_install(){
            set_time_limit(0);
            ignore_user_abort(true);
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

            $sql = [
                "CREATE TABLE `" . bm_get_table('mentions') ."` (
                       `id` bigint(20) NOT NULL AUTO_INCREMENT,
                       `thread_id` bigint(20) NOT NULL,
                       `message_id` bigint(20) NOT NULL,
                       `user_id` bigint(20) NOT NULL,
                       `type` enum('mention','reply','reaction','everyone') NOT NULL,
                       PRIMARY KEY (`id`),
                       KEY `user_thread_index` (`user_id`, `thread_id`),
                       KEY `message_id_index` (`message_id`)
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('messages') ."` (
                      `id` bigint(20) NOT NULL AUTO_INCREMENT,
                      `thread_id` bigint(20) NOT NULL,
                      `sender_id` bigint(20) NOT NULL,
                      `message` longtext NOT NULL,
                      `date_sent` datetime NOT NULL,
                      `created_at` bigint(20) NOT NULL DEFAULT '0',
                      `updated_at` bigint(20) NOT NULL DEFAULT '0',
                      `temp_id` varchar(50) DEFAULT NULL,
                      `is_pending` tinyint(1) NOT NULL DEFAULT '0',
                      PRIMARY KEY (`id`),
                      KEY `sender_id` (`sender_id`),
                      KEY `thread_id` (`thread_id`),
                      KEY `created_at` (`created_at`),
                      KEY `updated_at` (`updated_at`),
                      KEY `temp_id` (`temp_id`),
                      KEY `thread_id_created_at` (`thread_id`, `created_at`),
                      KEY `is_pending_index` (`is_pending`)
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('meta') ."` (
                      `meta_id` bigint(20) NOT NULL AUTO_INCREMENT,
                      `bm_message_id` bigint(20) NOT NULL,
                      `meta_key` varchar(255) DEFAULT NULL,
                      `meta_value` longtext,
                      PRIMARY KEY (`meta_id`),
                      KEY `bm_message_id` (`bm_message_id`),
                      KEY `meta_key` (`meta_key`(191))
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('recipients') ."` (
                      `id` bigint(20) NOT NULL AUTO_INCREMENT,
                      `user_id` bigint(20) NOT NULL,
                      `thread_id` bigint(20) NOT NULL,
                      `unread_count` int(10) NOT NULL DEFAULT '0',
                      `last_read` datetime NOT NULL DEFAULT '1970-01-01',
                      `last_delivered` datetime NOT NULL DEFAULT '1970-01-01',
                      `last_email` datetime NOT NULL DEFAULT '1970-01-01',
                      `is_muted` tinyint(1) NOT NULL DEFAULT '0',
                      `is_pinned` tinyint(1) NOT NULL DEFAULT '0',
                      `is_translated` tinyint(1) NOT NULL DEFAULT '0',
                      `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
                      `last_update` bigint(20) NOT NULL DEFAULT '0',
                      `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                      PRIMARY KEY (`id`),
                      UNIQUE KEY `user_thread` (`user_id`,`thread_id`),
                      KEY `user_id` (`user_id`),
                      KEY `thread_id` (`thread_id`),
                      KEY `is_deleted` (`is_deleted`),
                      KEY `unread_count` (`unread_count`),
                      KEY `is_pinned` (`is_pinned`),
                      KEY `unread_count_index` (`user_id`, `is_deleted`, `unread_count`),
                      KEY `created_at_index` (`created_at`)
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('threadsmeta') ."` (
                      `meta_id` bigint(20) NOT NULL AUTO_INCREMENT,
                      `bm_thread_id` bigint(20) NOT NULL,
                      `meta_key` varchar(255) DEFAULT NULL,
                      `meta_value` longtext,
                      PRIMARY KEY (`meta_id`),
                      KEY `meta_key` (`meta_key`(191)),
                      KEY `thread_id` (`bm_thread_id`)
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('threads') ."` (
                      `id` bigint(20) NOT NULL AUTO_INCREMENT,
                      `subject` varchar(1024) NOT NULL,
                      `type` enum('thread','group','chat-room','course','booking') NOT NULL DEFAULT 'thread',
                      PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('moderation') ."` (
                  `id` bigint(20) NOT NULL AUTO_INCREMENT,
                  `user_id` bigint(20) NOT NULL,
                  `thread_id` bigint(20) NOT NULL,
                  `type` enum('ban','mute','bypass_moderation','force_moderation','call_ban','suspend') NOT NULL,
                  `expiration` datetime NULL DEFAULT NULL,
                  `admin_id` bigint(20) NOT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                   PRIMARY KEY (`id`),
                   UNIQUE KEY `user_thread_type` (`user_id`,`thread_id`,`type`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('guests') . "` (
                 `id` bigint(20) NOT NULL AUTO_INCREMENT,
                 `secret` varchar(60) NOT NULL,
                 `name` varchar(255) NOT NULL,
                 `email` varchar(512) DEFAULT NULL,
                 `email_hash` char(32) DEFAULT NULL,
                 `ip` varchar(255) NOT NULL,
                 `ip_hash` char(32) DEFAULT NULL,
                 `bot_id` bigint(20) NOT NULL DEFAULT 0,
                 `blog_id` bigint(20) NOT NULL DEFAULT 0,
                 `meta` longtext NOT NULL,
                 `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                 `deleted_at` datetime DEFAULT NULL,
                 PRIMARY KEY (`id`),
                 KEY `bot_id_index` (`bot_id`),
                 KEY `email_index` (`email`(100)),
                 KEY `email_hash_index` (`email_hash`),
                 KEY `ip_hash_index` (`ip_hash`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('roles') . "` (
                    `user_id` bigint(20) NOT NULL,
                    `role` varchar(50) NOT NULL,
                    UNIQUE KEY `user_role_unique` (`user_id`,`role`),
                    KEY `roles_index` (`user_id`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('users') . "` (
                    `ID` bigint(20) NOT NULL,
                    `user_nicename` varchar(50) NOT NULL DEFAULT '',
                    `display_name` varchar(250) NOT NULL DEFAULT '',
                    `nickname` varchar(255) DEFAULT NULL,
                    `first_name` varchar(255) DEFAULT NULL,
                    `last_name` varchar(255) DEFAULT NULL,
                    `last_activity` datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
                    `last_changed` bigint(20) DEFAULT NULL,
                     PRIMARY KEY (`ID`),
                    KEY `last_activity_index` (`last_activity`),
                    KEY `last_changed_index` (`last_changed`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('bulk_jobs') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `sender_id` bigint(20) NOT NULL,
                    `subject` varchar(1024) NOT NULL DEFAULT '',
                    `message` longtext NOT NULL,
                    `selectors` longtext NOT NULL,
                    `attachment_ids` text NOT NULL DEFAULT '',
                    `status` varchar(20) NOT NULL DEFAULT 'pending',
                    `disable_reply` tinyint(1) NOT NULL DEFAULT 0,
                    `use_existing_thread` tinyint(1) NOT NULL DEFAULT 0,
                    `hide_thread` tinyint(1) NOT NULL DEFAULT 0,
                    `single_thread` tinyint(1) NOT NULL DEFAULT 0,
                    `parent_job_id` bigint(20) NOT NULL DEFAULT 0,
                    `total_users` int(11) NOT NULL DEFAULT 0,
                    `processed_count` int(11) NOT NULL DEFAULT 0,
                    `error_count` int(11) NOT NULL DEFAULT 0,
                    `current_page` int(11) NOT NULL DEFAULT 1,
                    `scheduled_at` datetime DEFAULT NULL,
                    `batch_size` int(11) NOT NULL DEFAULT 0,
                    `error_log` longtext DEFAULT NULL,
                    `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `started_at` datetime DEFAULT NULL,
                    `completed_at` datetime DEFAULT NULL,
                    PRIMARY KEY (`id`),
                    KEY `status_index` (`status`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('bulk_job_threads') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `job_id` bigint(20) NOT NULL,
                    `thread_id` bigint(20) NOT NULL,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `user_id` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `job_id_index` (`job_id`),
                    KEY `thread_id_index` (`thread_id`)
                ) ENGINE=InnoDB;",

                "CREATE TABLE `" . bm_get_table('ai_usage') . "` (
                    `id` bigint(20) NOT NULL AUTO_INCREMENT,
                    `bot_id` bigint(20) NOT NULL,
                    `message_id` bigint(20) NOT NULL DEFAULT 0,
                    `thread_id` bigint(20) NOT NULL DEFAULT 0,
                    `user_id` bigint(20) NOT NULL DEFAULT 0,
                    `is_summary` tinyint(1) NOT NULL DEFAULT 0,
                    `points_charged` int(11) NOT NULL DEFAULT 0,
                    `cost_data` longtext NOT NULL,
                    `provider` varchar(60) NOT NULL DEFAULT '',
                    `account` varchar(40) NOT NULL DEFAULT '',
                    `cost` double DEFAULT NULL,
                    `created_at` bigint(20) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    KEY `bot_id_index` (`bot_id`),
                    KEY `bot_id_created_at` (`bot_id`, `created_at`),
                    KEY `created_at_index` (`created_at`),
                    KEY `message_id_index` (`message_id`)
                ) ENGINE=InnoDB;",

                $this->files_table_sql(),

                $this->scheduled_table_sql(),

                $this->refused_table_sql(),

                $this->group_calls_table_sql(),

                $this->planned_calls_table_sql(),

                $this->call_line_table_sql(),

                $this->chat_minutes_table_sql(),

                $this->e2e_thread_keys_table_sql(),

                $this->locked_items_table_sql(),

                $this->locked_files_table_sql(),

                $this->locked_sends_table_sql(),

                $this->locked_many_table_sql(),

                $this->locked_opened_table_sql(),

                $this->ai_failures_table_sql()
            ];

            dbDelta($sql);

            if( ! $this->tables_made( $sql ) ){
                set_transient( self::STEP_FAILED, (string) $this->db_version, 10 * MINUTE_IN_SECONDS );

                return;
            }

            delete_transient( self::STEP_FAILED );

            $this->update_collate();

            $this->floor_guests_counter();

            Better_Messages_Users()->schedule_sync_all_users();
            Better_Messages_Capabilities()->register_capabilities();

            $this->keep_new_defaults_off();
            $this->seed_spam_level();
            $this->decide_post_quantum();

            update_option( 'better_messages_2_db_version', $this->db_version, false );
        }

        public function decide_post_quantum(){
            global $wpdb;

            $settings = get_option( 'bp-better-chat-settings', array() );
            $used     = ( is_array( $settings ) && ( $settings['e2eEncryption'] ?? '0' ) === '1' ) || null !== $wpdb->get_var(
                "SELECT `meta_id` FROM `" . bm_get_table('threadsmeta') . "` WHERE `meta_key` = 'bm_e2e' LIMIT 1"
            );

            add_option( 'better_messages_e2e_post_quantum', $used ? 'old' : 'new' );
        }

        public function keep_new_defaults_off(){
            $settings = get_option( 'bp-better-chat-settings', false );

            if( false === $settings ){
                return false;
            }

            $changed = false;

            if( is_array( $settings ) ){
                foreach( array( 'profileName', 'profilePhoto' ) as $key ){
                    if( ! isset( $settings[ $key ] ) ){
                        $settings[ $key ] = '0';
                        Better_Messages()->settings[ $key ] = '0';
                        $changed = true;
                    }
                }

                if( $changed ){
                    update_option( 'bp-better-chat-settings', $settings );
                }
            }

            if( function_exists( 'wordplus_geo' ) && wordplus_geo() && method_exists( wordplus_geo(), 'settle' ) && wordplus_geo()->settle( array( 'keep' => false ) ) ){
                $changed = true;
            }

            return $changed;
        }

        public function keep_held_emails_per_message(){
            $settings = get_option( 'bp-better-chat-settings', false );

            if( ! is_array( $settings ) || isset( $settings['spamDigestHours'] ) ){
                return false;
            }

            $settings['spamDigestHours'] = 0;
            update_option( 'bp-better-chat-settings', $settings );
            Better_Messages()->settings['spamDigestHours'] = 0;

            return true;
        }

        public function seed_spam_level(){
            if( false !== get_option( 'bp-better-chat-settings', false ) ){
                return false;
            }

            update_option( 'bp-better-chat-settings', array( 'spamLevel' => 'balanced', 'profileName' => '1', 'profilePhoto' => '1' ) );
            Better_Messages()->settings['spamLevel'] = 'balanced';
            Better_Messages()->settings['profileName'] = '1';
            Better_Messages()->settings['profilePhoto'] = '1';

            if( function_exists( 'wordplus_geo' ) && wordplus_geo() && method_exists( wordplus_geo(), 'settle' ) ){
                wordplus_geo()->settle( array( 'keep' => true, 'days' => 90 ) );
            }

            return true;
        }

        public function upgrade( $current_version ){
            set_time_limit(0);
            ignore_user_abort(true);

            global $wpdb;

            $sqls = [
                '0.2' => [
                    "ALTER TABLE `" . bm_get_table('recipients') . "` ADD `is_pinned` TINYINT(1) NOT NULL DEFAULT '0' AFTER `is_muted`;",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` ADD INDEX `is_pinned` (`is_pinned`);",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` DROP INDEX `last_delivered`;",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` DROP INDEX `last_read`;",
                ],
                '0.3' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta(["CREATE TABLE `" . bm_get_table('moderation') ."` (
                          `id` bigint(20) NOT NULL AUTO_INCREMENT,
                          `user_id` bigint(20) NOT NULL,
                          `thread_id` bigint(20) NOT NULL,
                          `type` enum('ban','mute') NOT NULL,
                          `expiration` datetime NULL DEFAULT NULL,
                          `admin_id` bigint(20) NOT NULL,
                          `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                          `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                           PRIMARY KEY (`id`),
                           UNIQUE KEY `user_thread_type` (`user_id`,`thread_id`,`type`)
                        ) ENGINE=InnoDB;"]);
                    }
                ],
                '0.4' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        global $wpdb;
                        dbDelta(["CREATE TABLE `" . bm_get_table('guests') . "` (
                         `id` bigint(20) NOT NULL AUTO_INCREMENT,
                         `secret` varchar(30) NOT NULL,
                         `name` varchar(255) NOT NULL,
                         `email` varchar(100) DEFAULT NULL,
                         `ip` varchar(40) NOT NULL,
                         `meta` longtext NOT NULL,
                         `last_active` datetime DEFAULT NULL,
                         `last_changed` bigint(20) DEFAULT NULL,
                         `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                         `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                         PRIMARY KEY (`id`)
                        ) ENGINE=InnoDB;"]);
                    }
                ],
                '0.5' => [
                    function(){
                        Better_Messages_Rest_Api_DB_Migrate()->update_collate();
                    }
                ],
                '0.6' => [
                    "ALTER TABLE `" . bm_get_table('guests') . "` ADD `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`;"
                ],
                '0.7' =>[
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        dbDelta([
                            "CREATE TABLE `" . bm_get_table('roles') . "` (
                              `user_id` bigint(20) NOT NULL,
                              `role` varchar(50) NOT NULL,
                              UNIQUE KEY `user_role_unique` (`user_id`,`role`),
                              KEY `roles_index` (`user_id`)
                            ) ENGINE=InnoDB;",
                            "CREATE TABLE `" . bm_get_table('users') . "` (
                              `ID` bigint(20) NOT NULL,
                              `user_nicename` varchar(50) NOT NULL DEFAULT '',
                              `display_name` varchar(250) NOT NULL DEFAULT '',
                              `nickname` varchar(255) DEFAULT NULL,
                              `first_name` varchar(255) DEFAULT NULL,
                              `last_name` varchar(255) DEFAULT NULL,
                              `last_activity` datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
                              `last_changed` bigint(20) DEFAULT NULL,
                              PRIMARY KEY (`ID`)
                            ) ENGINE=InnoDB;"
                        ]);
                        global $wpdb;

                        $wpdb->query("ALTER TABLE `" . bm_get_table('recipients') . "` ADD `last_email` DATETIME NULL DEFAULT NULL AFTER `last_delivered`;");

                        Better_Messages_Users()->schedule_sync_all_users();

                        $wpdb->query("
                        INSERT INTO `" . bm_get_table('users') . "` (ID, last_activity)
                        SELECT `user_id` as `ID`, `meta_value` as `last_activity`
                        FROM  `{$wpdb->usermeta}`
                        WHERE `meta_key` = 'bpbm_last_activity'
                        ON DUPLICATE KEY UPDATE last_activity=last_activity;");

                        $wpdb->query("
                        INSERT INTO `" . bm_get_table('users') . "` ( ID,  last_activity )
                            SELECT (-1 * id) as ID, 
                            last_active as last_activity
                        FROM `" . bm_get_table('guests') . "` `guests`
                            WHERE `deleted_at` IS NULL
                        ON DUPLICATE KEY 
                        UPDATE last_activity = `guests`.`last_active`");

                        $wpdb->query("DELETE FROM  `{$wpdb->usermeta}` WHERE `meta_key` = 'bpbm_last_activity'");
                        $wpdb->query("ALTER TABLE `" . bm_get_table('guests') . "` DROP `last_active`;");
                    }
                ],
                '0.8' => [
                    "ALTER TABLE `" . bm_get_table('users') . "` ADD INDEX `last_activity_index` (`last_activity`);",
                    "ALTER TABLE `" . bm_get_table('users') . "` ADD INDEX `last_changed_index` (`last_changed`);",
                ],
                '0.9' => [
                    "DELETE FROM `" . bm_get_table('mentions') . "`;",
                    "UPDATE `" . bm_get_table('recipients') . "` SET last_delivered = '1970-01-01' WHERE last_delivered IS NULL;",
                    "UPDATE `" . bm_get_table('recipients') . "` SET last_read = '1970-01-01' WHERE last_read IS NULL;",
                    "UPDATE `" . bm_get_table('recipients') . "` SET last_email = '1970-01-01' WHERE last_email IS NULL;",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` MODIFY last_delivered DATETIME DEFAULT '1970-01-01' NOT NULL;",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` MODIFY last_read DATETIME DEFAULT '1970-01-01' NOT NULL;",
                    "ALTER TABLE `" . bm_get_table('recipients') . "` MODIFY last_email DATETIME DEFAULT '1970-01-01' NOT NULL;",
                ],
                '1.0' => [
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD `created_at` BIGINT NOT NULL DEFAULT '0' AFTER `date_sent`;",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD `updated_at` BIGINT NOT NULL DEFAULT '0' AFTER `created_at`;",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD `temp_id` VARCHAR(50) NULL AFTER `updated_at`;",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD INDEX `created_at` (`created_at`);",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD INDEX `updated_at` (`updated_at`);",
                    "UPDATE `" . bm_get_table('messages') ."` `messages`
                     INNER JOIN (
                        SELECT bm_message_id as message_id, meta_value as last_update
                        FROM `" . bm_get_table('meta') ."`
                        WHERE `meta_key` = 'bm_last_update'
                     ) AS meta_table ON `messages`.`id` = `meta_table`.`message_id`
                     SET `messages`.`updated_at` = `meta_table`.last_update;",
                    "UPDATE `" . bm_get_table('messages') ."` `messages`
                     INNER JOIN (
                        SELECT bm_message_id as message_id, meta_value as created_time
                        FROM `" . bm_get_table('meta') ."`
                        WHERE `meta_key` = 'bm_created_time'
                     ) AS meta_table ON `messages`.`id` = `meta_table`.`message_id`
                     SET `messages`.`created_at` = `meta_table`.created_time;",
                    "DELETE FROM `" . bm_get_table('meta') ."` WHERE `meta_key` = 'bm_last_update';",
                    "DELETE FROM `" . bm_get_table('meta') ."` WHERE `meta_key` = 'bm_created_time';",
                    "DELETE FROM `" . bm_get_table('meta') ."` WHERE `meta_key` = 'bm_tmp_id';",
                    "UPDATE `" . bm_get_table('messages') ."`
                    SET `created_at` = (
                        SELECT CONCAT(TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', date_sent), '0000')
                        FROM (SELECT * FROM `" . bm_get_table('messages') ."`) AS sub
                        WHERE sub.`id` = `" . bm_get_table('messages') ."`.`id` AND date_sent > '1970-01-01'
                    )
                    WHERE `created_at` = 0;",
                    "UPDATE `" . bm_get_table('messages') ."`
                    SET `updated_at` = `created_at`
                    WHERE `updated_at` = 0 AND `created_at` > 0;"
                ],
                '1.1' => [
                    "ALTER TABLE `" . bm_get_table('messages') ."` CHANGE `temp_id` `temp_id` VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL;"
                ],
                '1.2' => [
                    "UPDATE `" . bm_get_table('messages') ."`
                    SET `created_at` = (
                        SELECT CONCAT(TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', date_sent), '0000')
                        FROM (SELECT * FROM `" . bm_get_table('messages') ."`) AS sub
                        WHERE sub.`id` = `" . bm_get_table('messages') ."`.`id` AND date_sent > '1970-01-01'
                    )
                    WHERE `created_at` = 0;",
                    "UPDATE `" . bm_get_table('messages') ."`
                    SET `updated_at` = `created_at`
                    WHERE `updated_at` = 0 AND `created_at` > 0;"
                ],
                '1.3' => [
                    "ALTER TABLE `" . bm_get_table('recipients') ."` ADD INDEX `unread_count_index` (`user_id`, `is_deleted`, `unread_count`);"
                ],
                '1.4' => [
                    function (){
                        if( Better_Messages()->files ) {
                            Better_Messages_Files()->create_index_file();
                        }
                    }
                ],
                '1.5' => [
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD INDEX `temp_id` (`temp_id`);",
                ],
                '1.6' => [
                    function () {
                        Better_Messages_Capabilities()->register_capabilities();
                    }
                ],
                '1.7' => [
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD INDEX `thread_id_created_at` (`thread_id`, `created_at`);",
                ],
                '1.8' => [
                    "ALTER TABLE `" . bm_get_table('moderation') ."` MODIFY COLUMN `type` enum('ban','mute','bypass_moderation','force_moderation') NOT NULL;",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD COLUMN `is_pending` tinyint(1) NOT NULL DEFAULT '0';",
                    "ALTER TABLE `" . bm_get_table('messages') ."` ADD INDEX `is_pending_index` (`is_pending`);",
                ],
                '1.9' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        global $wpdb;

                        dbDelta([
                            "CREATE TABLE `" . bm_get_table('bulk_jobs') . "` (
                                `id` bigint(20) NOT NULL AUTO_INCREMENT,
                                `sender_id` bigint(20) NOT NULL,
                                `subject` varchar(255) NOT NULL DEFAULT '',
                                `message` longtext NOT NULL,
                                `selectors` longtext NOT NULL,
                                `attachment_ids` text NOT NULL DEFAULT '',
                                `status` varchar(20) NOT NULL DEFAULT 'pending',
                                `disable_reply` tinyint(1) NOT NULL DEFAULT 0,
                                `use_existing_thread` tinyint(1) NOT NULL DEFAULT 0,
                                `hide_thread` tinyint(1) NOT NULL DEFAULT 0,
                                `single_thread` tinyint(1) NOT NULL DEFAULT 0,
                                `parent_job_id` bigint(20) NOT NULL DEFAULT 0,
                                `total_users` int(11) NOT NULL DEFAULT 0,
                                `processed_count` int(11) NOT NULL DEFAULT 0,
                                `error_count` int(11) NOT NULL DEFAULT 0,
                                `current_page` int(11) NOT NULL DEFAULT 1,
                                `scheduled_at` datetime DEFAULT NULL,
                                `batch_size` int(11) NOT NULL DEFAULT 0,
                                `error_log` longtext DEFAULT NULL,
                                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                `started_at` datetime DEFAULT NULL,
                                `completed_at` datetime DEFAULT NULL,
                                PRIMARY KEY (`id`),
                                KEY `status_index` (`status`)
                            ) ENGINE=InnoDB;",
                            "CREATE TABLE `" . bm_get_table('bulk_job_threads') . "` (
                                `id` bigint(20) NOT NULL AUTO_INCREMENT,
                                `job_id` bigint(20) NOT NULL,
                                `thread_id` bigint(20) NOT NULL,
                                `message_id` bigint(20) NOT NULL DEFAULT 0,
                                `user_id` bigint(20) NOT NULL DEFAULT 0,
                                PRIMARY KEY (`id`),
                                KEY `job_id_index` (`job_id`),
                                KEY `thread_id_index` (`thread_id`)
                            ) ENGINE=InnoDB;"
                        ]);

                        $reports = get_posts([
                            'post_type'      => 'bpbm-bulk-report',
                            'post_status'    => 'any',
                            'posts_per_page' => -1
                        ]);

                        if ( count( $reports ) > 0 ) {
                            $bulk_jobs_table = bm_get_table('bulk_jobs');
                            $bulk_job_threads_table = bm_get_table('bulk_job_threads');

                            foreach ( $reports as $report ) {
                                $selectors = get_post_meta( $report->ID, 'selectors', true );
                                $message   = get_post_meta( $report->ID, 'message', true );
                                $subject   = get_post_meta( $report->ID, 'subject', true );
                                $disable_reply = get_post_meta( $report->ID, 'disableReply', true ) === '1' ? 1 : 0;
                                $use_existing  = get_post_meta( $report->ID, 'useExistingThread', true ) === '1' ? 1 : 0;
                                $hide_thread   = get_post_meta( $report->ID, 'hideThread', true ) === '1' ? 1 : 0;

                                $thread_ids  = get_post_meta( $report->ID, 'thread_ids' );
                                $message_ids = get_post_meta( $report->ID, 'message_ids' );

                                $total = count( $thread_ids );

                                $wpdb->insert( $bulk_jobs_table, [
                                    'sender_id'            => (int) $report->post_author,
                                    'subject'              => $subject ?: '',
                                    'message'              => $message ?: '',
                                    'selectors'            => is_array( $selectors ) ? wp_json_encode( $selectors ) : '{}',
                                    'attachment_ids'       => '[]',
                                    'status'               => 'completed',
                                    'disable_reply'        => $disable_reply,
                                    'use_existing_thread'  => $use_existing,
                                    'hide_thread'          => $hide_thread,
                                    'single_thread'        => 0,
                                    'total_users'          => $total,
                                    'processed_count'      => $total,
                                    'error_count'          => 0,
                                    'current_page'         => 1,
                                    'created_at'           => $report->post_date,
                                    'started_at'           => $report->post_date,
                                    'completed_at'         => $report->post_date,
                                ]);

                                $job_id = $wpdb->insert_id;

                                if ( $job_id && count( $thread_ids ) > 0 ) {
                                    foreach ( $thread_ids as $i => $thread_id ) {
                                        if ( ! is_numeric( $thread_id ) ) continue;
                                        $msg_id = isset( $message_ids[ $i ] ) && is_numeric( $message_ids[ $i ] ) ? (int) $message_ids[ $i ] : 0;
                                        $wpdb->insert( $bulk_job_threads_table, [
                                            'job_id'     => $job_id,
                                            'thread_id'  => (int) $thread_id,
                                            'message_id' => $msg_id,
                                            'user_id'    => 0,
                                        ]);
                                    }
                                }

                                wp_delete_post( $report->ID, true );
                            }
                        }
                    },
                    function (){
                        global $wpdb;
                        $table = bm_get_table('bulk_jobs');
                        $column_exists = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'parent_job_id'" );
                        if ( empty( $column_exists ) ) {
                            $wpdb->query( "ALTER TABLE `{$table}` ADD `parent_job_id` bigint(20) NOT NULL DEFAULT 0 AFTER `single_thread`" );
                        }
                    },
                    function (){
                        global $wpdb;
                        $table = bm_get_table('bulk_jobs');
                        $col = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'scheduled_at'" );
                        if ( empty( $col ) ) {
                            $wpdb->query( "ALTER TABLE `{$table}` ADD `scheduled_at` datetime DEFAULT NULL AFTER `current_page`" );
                            $wpdb->query( "ALTER TABLE `{$table}` ADD `batch_size` int(11) NOT NULL DEFAULT 0 AFTER `scheduled_at`" );
                        }
                    }
                ],
                '2.0' => [
                    function () {
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta(["CREATE TABLE `" . bm_get_table('ai_usage') . "` (
                            `id` bigint(20) NOT NULL AUTO_INCREMENT,
                            `bot_id` bigint(20) NOT NULL,
                            `message_id` bigint(20) NOT NULL DEFAULT 0,
                            `thread_id` bigint(20) NOT NULL DEFAULT 0,
                            `user_id` bigint(20) NOT NULL DEFAULT 0,
                            `is_summary` tinyint(1) NOT NULL DEFAULT 0,
                            `points_charged` int(11) NOT NULL DEFAULT 0,
                            `cost_data` longtext NOT NULL,
                            `created_at` bigint(20) NOT NULL DEFAULT 0,
                            PRIMARY KEY (`id`),
                            KEY `bot_id_index` (`bot_id`),
                            KEY `bot_id_created_at` (`bot_id`, `created_at`),
                            KEY `message_id_index` (`message_id`)
                        ) ENGINE=InnoDB;"]);
                    },
                    function () {
                        $stored = get_option( 'bp-better-chat-settings', [] );
                        $current = $stored['pointsSystem'] ?? 'none';
                        if ( $current !== 'none' ) return;

                        $detected = 'none';
                        $prefixes = [
                            'mycred'    => 'myCred',
                            'gamipress' => 'GamiPress',
                        ];
                        $classes = [
                            'mycred'    => 'myCRED_Core',
                            'gamipress' => 'GamiPress',
                        ];

                        foreach ( $prefixes as $provider_id => $prefix ) {
                            if ( ! class_exists( $classes[ $provider_id ] ) ) continue;

                            foreach ( [ 'NewMessageCharge', 'NewThreadCharge', 'CallPricing' ] as $key ) {
                                $values = $stored[ $prefix . $key ] ?? [];
                                if ( is_array( $values ) ) {
                                    foreach ( $values as $role_data ) {
                                        if ( isset( $role_data['value'] ) && $role_data['value'] > 0 ) {
                                            $detected = $provider_id;
                                            break 3;
                                        }
                                    }
                                }
                            }
                        }

                        if ( $detected !== 'none' ) {
                            $stored['pointsSystem'] = $detected;
                            update_option( 'bp-better-chat-settings', $stored );
                            Better_Messages()->settings['pointsSystem'] = $detected;
                        }
                    }
                ],
                '2.1' => [
                    function () {
                        global $wpdb;
                        $threads_table     = bm_get_table('threads');
                        $threadsmeta_table = bm_get_table('threadsmeta');

                        $wpdb->query( "ALTER TABLE `{$threads_table}` MODIFY `type` ENUM('thread','group','chat-room','course') NOT NULL DEFAULT 'thread'" );

                        $course_meta_keys = "'learnpress_course_id', 'tutorlms_course_id', 'learndash_course_id', 'learndash_group_id', 'fluentcommunity_course_id'";
                        $wpdb->query( "
                            UPDATE `{$threads_table}` t
                            INNER JOIN `{$threadsmeta_table}` tm ON tm.bm_thread_id = t.id
                            SET t.type = 'course'
                            WHERE t.type IN ('group', '')
                              AND tm.meta_key IN ({$course_meta_keys})
                        " );
                    },
                    function () {
                        global $wpdb;
                        $guests_table = bm_get_table('guests');
                        $col = $wpdb->get_results( "SHOW COLUMNS FROM `{$guests_table}` LIKE 'last_changed'" );
                        if ( ! empty( $col ) ) {
                            $wpdb->query( "ALTER TABLE `{$guests_table}` DROP COLUMN `last_changed`" );
                        }
                    }
                ],
                '2.2' => [
                    function () {
                        global $wpdb;
                        $recipients_table = bm_get_table('recipients');
                        $col = $wpdb->get_results( "SHOW COLUMNS FROM `{$recipients_table}` LIKE 'created_at'" );
                        if ( empty( $col ) ) {
                            $wpdb->query( "ALTER TABLE `{$recipients_table}` ADD COLUMN `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP" );
                            $wpdb->query( "ALTER TABLE `{$recipients_table}` ADD KEY `created_at_index` (`created_at`)" );
                        }
                    }
                ],
                '2.3' => [
                    function () {
                        global $wpdb;

                        if ( ! function_exists( 'buddypress' ) ) return;

                        $bp = buddypress();

                        if ( empty( $bp->members ) || empty( $bp->members->table_name_last_activity ) ) return;

                        $table = $bp->members->table_name_last_activity;

                        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) return;

                        $deleted = $wpdb->query( $wpdb->prepare(
                            "DELETE FROM `{$table}` WHERE `component` = %s AND `type` = 'last_activity' AND `user_id` < 0",
                            $bp->members->id
                        ) );

                        if ( $deleted ) {
                            delete_transient( 'bp_active_member_count' );

                            if ( function_exists( 'wp_cache_flush_group' ) ) {
                                wp_cache_flush_group( 'bp_last_activity' );
                            }
                        }
                    }
                ],
                '2.4' => [
                    function (){
                        global $wpdb;

                        $dir_name = apply_filters( 'bp_better_messages_upload_dir_name', 'bp-better-messages' );
                        $path_like = $wpdb->esc_like( trailingslashit( $dir_name ) ) . '%';

                        do {
                            $ids = $wpdb->get_col( $wpdb->prepare(
                                "SELECT `posts`.`ID`
                                 FROM `{$wpdb->posts}` `posts`
                                 LEFT JOIN `{$wpdb->postmeta}` `marker`
                                     ON `posts`.`ID` = `marker`.`post_id`
                                     AND `marker`.`meta_key` = 'bp-better-messages-attachment'
                                 LEFT JOIN `{$wpdb->postmeta}` `file`
                                     ON `posts`.`ID` = `file`.`post_id`
                                     AND `file`.`meta_key` = '_wp_attached_file'
                                 WHERE `posts`.`post_type` = 'attachment'
                                 AND `posts`.`post_status` = 'inherit'
                                 AND ( `marker`.`meta_value` = '1' OR `file`.`meta_value` LIKE %s )
                                 GROUP BY `posts`.`ID`
                                 LIMIT 1000",
                                $path_like
                            ) );

                            if( empty( $ids ) ) break;

                            $wpdb->query(
                                "UPDATE `{$wpdb->posts}` SET `post_status` = 'private'
                                 WHERE `ID` IN (" . implode( ',', array_map( 'intval', $ids ) ) . ")"
                            );

                            foreach( $ids as $id ){
                                clean_post_cache( (int) $id );
                            }
                        } while( count( $ids ) === 1000 );
                    }
                ],
                '2.5' => [
                    [ $this, 'migrate_translation_columns' ]
                ],
                '2.6' => [
                    [ $this, 'migrate_translation_columns' ],
                    function (){
                        global $wpdb;

                        $guests_table = bm_get_table('guests');
                        $has_column = $wpdb->get_var( "SHOW COLUMNS FROM `{$guests_table}` LIKE 'bot_id'" );

                        if( empty( $has_column ) ){
                            $wpdb->query( "ALTER TABLE `{$guests_table}` ADD `bot_id` bigint(20) NOT NULL DEFAULT 0 AFTER `ip`, ADD KEY `bot_id_index` (`bot_id`)" );
                        }

                        $bot_rows = $wpdb->get_results( "SELECT `id`, `ip` FROM `{$guests_table}` WHERE `ip` LIKE 'ai-chat-bot-%' AND `secret` = '' AND `bot_id` = 0" );

                        foreach( $bot_rows as $row ){
                            $bot_id = (int) substr( $row->ip, strlen( 'ai-chat-bot-' ) );
                            if( $bot_id <= 0 ) continue;

                            $wpdb->update( $guests_table, [ 'bot_id' => $bot_id ], [ 'id' => (int) $row->id ], [ '%d' ], [ '%d' ] );
                            wp_cache_delete( 'guest_user_' . (int) $row->id, 'bm_messages' );
                            wp_cache_delete( 'bot_user_' . $bot_id, 'bm_messages' );
                        }

                        $spoofed = $wpdb->get_col( "SELECT `id` FROM `{$guests_table}` WHERE `ip` LIKE 'ai-chat-bot-%' AND `secret` != '' AND `deleted_at` IS NULL" );

                        foreach( $spoofed as $guest_id ){
                            Better_Messages()->guests->delete_guest_user( (int) $guest_id );
                        }
                    }
                ],
                '2.8' => [
                    function (){
                        global $wpdb;

                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        $files_table = bm_get_table('files');

                        if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $files_table ) ) === $files_table ){
                            $has_blog_id = $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'blog_id'" );

                            if( empty( $has_blog_id ) ){
                                $wpdb->query( "DROP TABLE `{$files_table}`" );
                            }
                        }

                        dbDelta( [ $this->files_table_sql() ] );
                    }
                ],
                '2.9' => [
                    function (){
                        global $wpdb;

                        $files_table = bm_get_table('files');

                        if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $files_table ) ) === $files_table && ! empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'upload_id'" ) ) ){
                            $wpdb->query( "ALTER TABLE `{$files_table}` MODIFY `upload_id` varchar(1024) NOT NULL DEFAULT ''" );
                        }
                    }
                ],
                '2.91' => [
                    function (){
                        global $wpdb;

                        $files_table = bm_get_table('files');

                        if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $files_table ) ) !== $files_table || empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'location'" ) ) ){
                            return;
                        }

                        if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'target'" ) ) ){
                            $wpdb->query( "ALTER TABLE `{$files_table}` ADD COLUMN `target` varchar(32) DEFAULT NULL AFTER `location`" );
                        }

                        if( empty( $wpdb->get_var( "SHOW INDEX FROM `{$files_table}` WHERE Key_name = 'blog_target'" ) ) ){
                            $wpdb->query( "ALTER TABLE `{$files_table}` ADD INDEX `blog_target` (`blog_id`, `target`)" );
                        }
                    }
                ],
                '2.92' => [
                    function (){
                        global $wpdb;

                        $files_table = bm_get_table('files');

                        if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $files_table ) ) !== $files_table || empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$files_table}` LIKE 'object_key'" ) ) ){
                            return;
                        }

                        if( empty( $wpdb->get_var( "SHOW INDEX FROM `{$files_table}` WHERE Key_name = 'object_key'" ) ) ){
                            $wpdb->query( "ALTER TABLE `{$files_table}` ADD INDEX `object_key` (`object_key`(191))" );
                        }
                    }
                ],
                '2.93' => [
                    function (){
                        $this->move_storage_to_sdk();
                    }
                ],
                '2.94' => [
                    function (){
                        $this->migrate_mentions_table();
                    }
                ],
                '2.95' => [
                    "ALTER TABLE `" . bm_get_table('moderation') ."` MODIFY COLUMN `type` enum('ban','mute','bypass_moderation','force_moderation','call_ban') NOT NULL;",
                ],
                '2.96' => [
                    function (){
                        $this->move_guests_to_registry();
                    }
                ],
                '2.97' => [
                    function (){
                        $this->move_ai_keys_to_keychain();
                    }
                ],
                '2.98' => [
                    function (){
                        $this->refresh_ai_bots();
                    }
                ],
                '2.99' => [
                    "ALTER TABLE `" . bm_get_table('threads') . "` MODIFY `type` enum('thread','group','chat-room','course','booking') NOT NULL DEFAULT 'thread';"
                ],
                '3.0' => [
                    function (){
                        $this->guests_blog_and_email();
                    }
                ],
                '3.01' => [
                    function (){
                        $this->widen_for_encryption();
                    }
                ],
                '3.02' => [
                    "ALTER TABLE `" . bm_get_table('moderation') ."` MODIFY COLUMN `type` enum('ban','mute','bypass_moderation','force_moderation','call_ban','suspend') NOT NULL;",
                    array( $this, 'keep_held_emails_per_message' )
                ],
                '3.03' => [
                    array( $this, 'keep_new_defaults_off' )
                ],
                '3.04' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        dbDelta( [ $this->scheduled_table_sql() ] );
                    }
                ],
                '3.05' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        dbDelta( [ $this->group_calls_table_sql() ] );
                    }
                ],
                '3.06' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        dbDelta( [ $this->group_calls_table_sql() ] );
                    }
                ],
                '3.07' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
                        dbDelta( [ $this->ai_failures_table_sql() ] );

                        if( ! get_option( 'better_messages_ai_failures_since' ) ){
                            update_option( 'better_messages_ai_failures_since', time(), false );
                        }
                    }
                ],
                '3.08' => [
                    function (){
                        $this->ai_usage_costs();
                    }
                ],
                '3.09' => [
                    array( $this, 'relabel_polls' )
                ],
                '3.11' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->refused_table_sql() ] );
                    }
                ],
                '3.13' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->group_calls_table_sql(), $this->planned_calls_table_sql() ] );
                    }
                ],
                '3.15' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->e2e_thread_keys_table_sql() ] );
                    }
                ],
                '3.16' => [
                    function (){
                        $this->decide_post_quantum();
                    }
                ],
                '3.17' => [
                    function (){
                        global $wpdb;

                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->planned_calls_table_sql(), $this->group_calls_table_sql() ] );

                        $wpdb->query( "UPDATE `" . bm_get_table('planned_calls') . "` SET `run_id` = MD5( CONCAT( UUID(), RAND(), `id` ) ) WHERE `run_id` = ''" );
                    }
                ],
                '3.18' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->planned_calls_table_sql() ] );
                    }
                ],
                '3.19' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->call_line_table_sql() ] );
                    }
                ],
                '3.21' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->locked_items_table_sql(), $this->locked_files_table_sql(), $this->locked_sends_table_sql(), $this->locked_many_table_sql(), $this->locked_opened_table_sql() ] );
                    }
                ],
                '3.22' => [
                    function (){
                        require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                        dbDelta( [ $this->chat_minutes_table_sql() ] );
                    }
                ]
            ];

            $reached = $current_version;
            $failed  = false;
            $ran     = false;

            foreach ($sqls as $version => $queries) {
                if ($version > $current_version) {
                    foreach ($queries as $query) {
                        $ran = true;

                        if( is_string( $query ) ) {
                            $wpdb->query($query);
                        }
                        if( is_callable( $query) ) {
                            $query();
                        }
                    }

                    if( ! $this->step_done( (string) $version ) ){
                        $failed = true;
                        break;
                    }

                    $reached = $version;
                }
            }

            if( $ran ){
                $this->update_collate();
            }

            if( $failed ){
                set_transient( self::STEP_FAILED, (string) $this->db_version, 10 * MINUTE_IN_SECONDS );
                update_option( 'better_messages_2_db_version', $reached, false );

                return;
            }

            delete_transient( self::STEP_FAILED );
            update_option( 'better_messages_2_db_version', $this->db_version, false );
        }

        public function relabel_polls(){
            global $wpdb;

            $ids = $wpdb->get_col( "SELECT DISTINCT `bm_message_id` FROM `" . bm_get_table( 'meta' ) . "` WHERE `meta_key` = 'poll_id'" );

            if( empty( $ids ) ){
                return;
            }

            $functions = Better_Messages()->functions;
            $polls     = function_exists( 'wordplus_polls' ) && class_exists( 'WordPlus_SDK_Polls' ) ? wordplus_polls() : null;

            foreach( $ids as $message_id ){
                $message_id = (int) $message_id;
                $row        = $wpdb->get_row( $wpdb->prepare( "SELECT `thread_id`, `message` FROM `" . bm_get_table( 'messages' ) . "` WHERE `id` = %d", $message_id ) );

                if( ! $row ){
                    continue;
                }

                $thread_id = (int) $row->thread_id;
                $text      = Better_Messages()->encryption->open_or_null( (string) $row->message, $thread_id );

                if( null === $text || 0 === strpos( $text, '<!--' ) ){
                    continue;
                }

                if( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_valid_e2e_ciphertext( $text ) ){
                    continue;
                }

                $poll = null !== $polls ? $polls->get( 'better-messages', $message_id ) : null;

                if( is_array( $poll ) && isset( $poll['question'] ) ){
                    $label = WordPlus_SDK_Polls::label( (string) $poll['question'] );
                } else if( false !== strpos( $text, '<' ) || false !== stripos( $text, '&lt;' ) ){
                    $label = strtr( $text, array( '&amp;' => '&', '&quot;' => '"', '&#039;' => "'", '&#39;' => "'", '&gt;' => '>' ) );
                    $label = preg_replace_callback( '/&#x[0-9a-f]+;/i', function( $match ){
                        return html_entity_decode( $match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                    }, $label );
                } else {
                    continue;
                }

                $label = $functions->messages_filter_kses( $functions->filter_message_content( $label ) );

                if( ! $wpdb->has_cap( 'utf8mb4' ) ){
                    $label = wp_encode_emoji( $label );
                }

                if( '' === trim( $label ) || $label === $text ){
                    continue;
                }

                $wpdb->update( bm_get_table( 'messages' ), array(
                    'message' => Better_Messages()->encryption->seal_message( $label, $thread_id )
                ), array( 'id' => $message_id ), array( '%s' ), array( '%d' ) );

                Better_Messages()->encryption->index_edited_message( $message_id, $thread_id );
                $functions->update_message_update_time( $message_id );
            }
        }

        public function ai_usage_costs(){
            global $wpdb;

            $table = bm_get_table('ai_usage');

            if( empty( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) ) ){
                return;
            }

            if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'provider'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD `provider` varchar(60) NOT NULL DEFAULT '' AFTER `cost_data`" );
            }

            if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'account'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD `account` varchar(40) NOT NULL DEFAULT '' AFTER `provider`" );
            }

            if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'cost'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD `cost` double DEFAULT NULL AFTER `account`" );
            }

            if( empty( $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'created_at_index'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `created_at_index` (`created_at`)" );
            }

            $last = 0;

            do {
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT `id`, `cost_data` FROM `{$table}` WHERE `id` > %d AND `provider` = '' ORDER BY `id` ASC LIMIT 2000", $last ) );

                foreach ( $rows as $row ) {
                    $last = (int) $row->id;
                    $data = json_decode( (string) $row->cost_data, true );

                    if( ! is_array( $data ) ){
                        continue;
                    }

                    $wpdb->update( $table, array(
                        'provider' => substr( sanitize_key( isset( $data['provider'] ) ? (string) $data['provider'] : '' ), 0, 60 ),
                        'cost'     => isset( $data['totalCost'] ) && is_numeric( $data['totalCost'] ) ? (float) $data['totalCost'] : null,
                    ), array( 'id' => $last ), array( '%s', '%f' ), array( '%d' ) );
                }
            } while ( count( $rows ) === 2000 );
        }

        public function guests_blog_and_email(){
            global $wpdb;

            $table = bm_get_table('guests');

            if( empty( $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'blog_id'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD `blog_id` bigint(20) NOT NULL DEFAULT 0 AFTER `bot_id`" );
            }

            if( empty( $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'email_index'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `email_index` (`email`(100))" );
            }

            $ip = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'ip'" );

            if( $ip && preg_match( '/varchar\((\d+)\)/i', (string) $ip->Type, $width ) && (int) $width[1] < 45 ){
                $wpdb->query( "ALTER TABLE `{$table}` MODIFY `ip` varchar(45) NOT NULL" );
            }
        }

        public function widen_for_encryption(){
            global $wpdb;

            $guests = bm_get_table( 'guests' );
            $have   = array_map( 'strtolower', (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$guests}`" ) );

            $wpdb->query( "ALTER TABLE `" . bm_get_table( 'threads' ) . "` MODIFY COLUMN `subject` varchar(1024) NOT NULL" );
            $wpdb->query( "ALTER TABLE `" . bm_get_table( 'files' ) . "` MODIFY COLUMN `name` varchar(1024) NOT NULL DEFAULT ''" );
            $wpdb->query( "ALTER TABLE `" . bm_get_table( 'bulk_jobs' ) . "` MODIFY COLUMN `subject` varchar(1024) NOT NULL DEFAULT ''" );

            $changes = array(
                "MODIFY COLUMN `email` varchar(512) DEFAULT NULL",
                "MODIFY COLUMN `ip` varchar(255) NOT NULL",
            );

            $email_index = $wpdb->get_row( "SHOW INDEX FROM `{$guests}` WHERE Key_name = 'email_index'" );

            if ( $email_index && null === $email_index->Sub_part ) {
                array_unshift( $changes, "DROP INDEX `email_index`" );
                $changes[] = "ADD KEY `email_index` (`email`(100))";
            }

            if ( ! in_array( 'email_hash', $have, true ) ) {
                $changes[] = "ADD COLUMN `email_hash` char(32) DEFAULT NULL AFTER `email`";
                $changes[] = "ADD KEY `email_hash_index` (`email_hash`)";
            }

            if ( ! in_array( 'ip_hash', $have, true ) ) {
                $changes[] = "ADD COLUMN `ip_hash` char(32) DEFAULT NULL AFTER `ip`";
                $changes[] = "ADD KEY `ip_hash_index` (`ip_hash`)";
            }

            $wpdb->query( "ALTER TABLE `{$guests}` " . implode( ', ', $changes ) );
        }

        public function move_ai_keys_to_keychain(){
            if ( class_exists( 'Better_Messages_AI' ) && method_exists( 'Better_Messages_AI', 'seal_typed_keys' ) ) {
                Better_Messages_AI::seal_typed_keys();
            }
        }

        public function refresh_ai_bots(){
            if ( ! function_exists( 'Better_Messages_AI' ) || ! method_exists( 'Better_Messages_AI', 'bot_user_changed' ) ) {
                return;
            }

            $ai = Better_Messages_AI();

            foreach ( $ai->bot_users( true ) as $user_id => $bot_id ) {
                $ai->bot_user_changed( $user_id, $bot_id );
            }
        }

        public function move_guests_to_registry(){
            global $wpdb;

            $table  = bm_get_table('guests');
            $column = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'secret'" );

            if( $column && preg_match( '/varchar\((\d+)\)/i', (string) $column->Type, $width ) && (int) $width[1] < 60 ){
                $wpdb->query( "ALTER TABLE `{$table}` MODIFY `secret` varchar(60) NOT NULL" );
            }

            $this->floor_guests_counter();

            delete_option( Better_Messages_Guests::REGISTRY_OPTION );

            if( function_exists( 'Better_Messages_Worker' ) ){
                Better_Messages_Worker()->run_soon( 'better_messages_guests_registry_job' );
            }
        }

        public function floor_guests_counter(){
            global $wpdb;

            $table = bm_get_table('guests');
            $floor = (int) Better_Messages_Guests::COUNTER_FLOOR;

            $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO `{$table}` (`id`, `secret`, `name`, `email`, `ip`, `bot_id`, `meta`, `deleted_at`) VALUES (%d, '', '', '', '', 0, '', %s)",
                $floor - 1,
                current_time( 'mysql', true )
            ) );

            $wpdb->query( "ALTER TABLE `{$table}` AUTO_INCREMENT = {$floor}" );
        }

        public function migrate_mentions_table(){
            global $wpdb;

            $table = bm_get_table('mentions');

            if( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ){
                return;
            }

            $type = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'type'" );

            if( $type && strpos( (string) $type->Type, "'everyone'" ) === false ){
                $wpdb->query( "ALTER TABLE `{$table}` MODIFY `type` enum('mention','reply','reaction','everyone') NOT NULL" );
            }

            if( empty( $wpdb->get_var( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'user_thread_index'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `user_thread_index` (`user_id`, `thread_id`)" );
            }

            if( empty( $wpdb->get_var( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'message_id_index'" ) ) ){
                $wpdb->query( "ALTER TABLE `{$table}` ADD INDEX `message_id_index` (`message_id`)" );
            }

            $recipients = bm_get_table('recipients');

            do {
                $ids = $wpdb->get_col( "SELECT `m`.`id`
                    FROM `{$table}` `m`
                    LEFT JOIN `{$recipients}` `r` ON `r`.`thread_id` = `m`.`thread_id` AND `r`.`user_id` = `m`.`user_id`
                    WHERE `m`.`type` IN ('mention','reply')
                    AND ( `r`.`id` IS NULL OR `r`.`unread_count` = 0 )
                    LIMIT 5000" );

                if( empty( $ids ) ){
                    break;
                }

                $wpdb->query( "DELETE FROM `{$table}` WHERE `id` IN (" . implode( ',', array_map( 'intval', $ids ) ) . ")" );
            } while( count( $ids ) === 5000 );
        }

        public function migrate_translation_columns(){
            global $wpdb;

            $recipients = bm_get_table( 'recipients' );
            $has_column = $wpdb->get_var( "SHOW COLUMNS FROM `{$recipients}` LIKE 'is_translated'" );

            if( empty( $has_column ) ){
                $wpdb->query( "ALTER TABLE `{$recipients}` ADD `is_translated` TINYINT(1) NOT NULL DEFAULT '0' AFTER `is_pinned`" );
            }

            $meta     = bm_get_table( 'meta' );
            $messages = bm_get_table( 'messages' );

            $wpdb->query(
                "DELETE `meta` FROM `{$meta}` `meta`
                 INNER JOIN `{$messages}` `messages` ON `messages`.`id` = `meta`.`bm_message_id`
                 WHERE `meta`.`meta_key` IN ( 'bm_translations', 'bm_translations_pending' )
                 AND `messages`.`message` LIKE '%<span class=\"bpbm-call %'"
            );
        }

        public function get_target_db_version(){
            return (string) $this->db_version;
        }

        public function get_installed_db_version(){
            return (string) get_option( 'better_messages_2_db_version', '0' );
        }

        public function install_tables(){
            $db_2_version = get_option( 'better_messages_2_db_version', 0 );

            if( $db_2_version == $this->db_version || (string) get_transient( self::STEP_FAILED ) === (string) $this->db_version ){
                return;
            }

            if( $db_2_version === 0 ){
                $this->first_install();
            } else {
                $this->upgrade( $db_2_version );
            }
        }

        private function tables_made( array $statements ){
            global $wpdb;

            foreach( $statements as $statement ){
                if( preg_match( '/^\s*CREATE TABLE `([^`]+)`/', $statement, $found )
                    && ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $found[1] ) ) ) ){
                    return false;
                }
            }

            return true;
        }

        const STEP_FAILED = 'better_messages_db_step_failed';

        private function step_done( $version ){
            global $wpdb;

            $needs = [
                '3.13' => [ 'group_calls' => 'call_id', 'planned_calls' => 'revision' ],
                '3.15' => [ 'e2e_thread_keys' => 'locked_key' ],
                '3.17' => [ 'group_calls' => [ 'counted', 'planned' ], 'planned_calls' => [ 'run_id', 'counted' ] ],
                '3.18' => [ 'planned_calls' => [ 'reserve', 'places_rev', 'places_at', 'places_said' ] ],
                '3.19' => [ 'call_line' => 'turn' ],
                '3.21' => [ 'locked_items' => 'request', 'locked_files' => 'preview', 'locked_sends' => 'many', 'locked_many' => 'missed', 'locked_opened' => 'request' ],
                '3.22' => [ 'chat_minutes' => 'agreement' ],
            ];

            foreach( isset( $needs[ $version ] ) ? $needs[ $version ] : [] as $table => $columns ){
                $quiet = $wpdb->suppress_errors();
                $found = $wpdb->get_col( 'SHOW COLUMNS FROM `' . bm_get_table( $table ) . '`' );
                $wpdb->suppress_errors( $quiet );

                if( array_diff( (array) $columns, (array) $found ) ){
                    return false;
                }
            }

            return true;
        }

        public function migrations(){
            global $wpdb;

            $db_migrated = get_option('better_messages_db_migrated', false);

            if( ! $db_migrated ) {
                set_time_limit(0);
                require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

                $time = Better_Messages()->functions->get_microtime();

                $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . bm_get_table('messages') );

                if( $count === 0 ){
                    $exists = $wpdb->get_var("SHOW TABLES LIKE '" . $wpdb->prefix . "bp_messages_recipients';");

                    if( $exists ) {
                        $wpdb->query("TRUNCATE " . bm_get_table('threads') . ";");
                        $wpdb->query("TRUNCATE " . bm_get_table('recipients') . ";");
                        $wpdb->query("TRUNCATE " . bm_get_table('messages') . ";");
                        $wpdb->query("TRUNCATE " . bm_get_table('threadsmeta') . ";");
                        $wpdb->query("TRUNCATE " . bm_get_table('meta') . ";");


                        $thread_ids = array_map('intval', $wpdb->get_col("SELECT thread_id
                        FROM " . $wpdb->prefix . "bp_messages_recipients recipients
                        GROUP BY thread_id"));

                        foreach ($thread_ids as $thread_id) {
                            $type = $this->get_thread_type($thread_id);
                            $subject = Better_Messages()->functions->remove_re($wpdb->get_var($wpdb->prepare("SELECT subject
                            FROM {$wpdb->prefix}bp_messages_messages
                            WHERE thread_id = %d
                            ORDER BY date_sent DESC
                            LIMIT 0, 1", $thread_id)));

                            $wpdb->insert(bm_get_table('threads'), [
                                'id' => $thread_id,
                                'subject' => $subject,
                                'type' => $type
                            ]);
                        }

                        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO " . bm_get_table('recipients') . "
                        (user_id,thread_id,unread_count,is_deleted, last_update, is_muted)
                        SELECT user_id, thread_id, unread_count, is_deleted, %d, 0
                        FROM " . $wpdb->prefix . "bp_messages_recipients", $time));

                        $wpdb->query("INSERT IGNORE INTO " . bm_get_table('messages') . "
                        (id,thread_id,sender_id,message,date_sent)
                        SELECT id,thread_id,sender_id,message,date_sent
                        FROM " . $wpdb->prefix . "bp_messages_messages
                        WHERE date_sent != '0000-00-00 00:00:00'");

                        $wpdb->query("INSERT IGNORE INTO " . bm_get_table('threadsmeta') . "
                        (bm_thread_id, meta_key, meta_value)
                        SELECT bpbm_threads_id, meta_key, meta_value
                        FROM " . $wpdb->prefix . "bpbm_threadsmeta");

                        $wpdb->query("INSERT IGNORE INTO " . bm_get_table('meta') . "
                        (bm_message_id, meta_key, meta_value)
                        SELECT message_id, meta_key, meta_value
                        FROM " . $wpdb->prefix . "bp_messages_meta");

                        $wpdb->query("UPDATE `" . bm_get_table('messages') ."`
                        SET `created_at` = (
                            SELECT CONCAT(TIMESTAMPDIFF(SECOND, '1970-01-01 00:00:00', date_sent), '0000')
                            FROM (SELECT * FROM `" . bm_get_table('messages') ."`) AS sub
                            WHERE sub.`id` = `" . bm_get_table('messages') ."`.`id` AND date_sent > '1970-01-01'
                        )
                        WHERE `created_at` = 0;");

                        $wpdb->query("UPDATE `" . bm_get_table('messages') ."`
                        SET `updated_at` = `created_at`
                        WHERE `updated_at` = 0 AND `created_at` > 0;");
                    }
                }

                update_option( 'better_messages_db_migrated', true, false );
            }
        }

        public function get_schemas(){
            $schemas = [
                'mentions' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'message_id' => "bigint(20) NOT NULL",
                        'user_id'    => "bigint(20) NOT NULL",
                        'type'       => "enum('mention','reply','reaction','everyone') NOT NULL",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'user_thread_index' => 'user_id, thread_id',
                        'message_id_index'  => 'message_id',
                    ],
                ],
                'messages' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'sender_id'  => "bigint(20) NOT NULL",
                        'message'    => "longtext NOT NULL",
                        'date_sent'  => "datetime NOT NULL",
                        'created_at' => "bigint(20) NOT NULL DEFAULT '0'",
                        'updated_at' => "bigint(20) NOT NULL DEFAULT '0'",
                        'temp_id'    => "varchar(50) DEFAULT NULL",
                        'is_pending' => "tinyint(1) NOT NULL DEFAULT '0'",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'sender_id'            => 'sender_id',
                        'thread_id'            => 'thread_id',
                        'created_at'           => 'created_at',
                        'updated_at'           => 'updated_at',
                        'temp_id'              => 'temp_id',
                        'thread_id_created_at' => 'thread_id, created_at',
                        'is_pending_index'     => 'is_pending',
                    ],
                ],
                'meta' => [
                    'columns' => [
                        'meta_id'       => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'bm_message_id' => "bigint(20) NOT NULL",
                        'meta_key'      => "varchar(255) DEFAULT NULL",
                        'meta_value'    => "longtext",
                    ],
                    'primary_key' => 'meta_id',
                    'keys' => [
                        'bm_message_id' => 'bm_message_id',
                        'meta_key'      => 'meta_key(191)',
                    ],
                ],
                'recipients' => [
                    'columns' => [
                        'id'             => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'user_id'        => "bigint(20) NOT NULL",
                        'thread_id'      => "bigint(20) NOT NULL",
                        'unread_count'   => "int(10) NOT NULL DEFAULT '0'",
                        'last_read'      => "datetime NOT NULL DEFAULT '1970-01-01'",
                        'last_delivered' => "datetime NOT NULL DEFAULT '1970-01-01'",
                        'last_email'     => "datetime NOT NULL DEFAULT '1970-01-01'",
                        'is_muted'       => "tinyint(1) NOT NULL DEFAULT '0'",
                        'is_pinned'      => "tinyint(1) NOT NULL DEFAULT '0'",
                        'is_translated'  => "tinyint(1) NOT NULL DEFAULT '0'",
                        'is_deleted'     => "tinyint(1) NOT NULL DEFAULT '0'",
                        'last_update'    => "bigint(20) NOT NULL DEFAULT '0'",
                        'created_at'     => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'user_thread' => 'user_id, thread_id',
                    ],
                    'keys' => [
                        'user_id'            => 'user_id',
                        'thread_id'          => 'thread_id',
                        'is_deleted'         => 'is_deleted',
                        'unread_count'       => 'unread_count',
                        'is_pinned'          => 'is_pinned',
                        'unread_count_index' => 'user_id, is_deleted, unread_count',
                        'created_at_index'   => 'created_at',
                    ],
                ],
                'threadsmeta' => [
                    'columns' => [
                        'meta_id'      => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'bm_thread_id' => "bigint(20) NOT NULL",
                        'meta_key'     => "varchar(255) DEFAULT NULL",
                        'meta_value'   => "longtext",
                    ],
                    'primary_key' => 'meta_id',
                    'keys' => [
                        'meta_key'  => 'meta_key(191)',
                        'thread_id' => 'bm_thread_id',
                    ],
                ],
                'threads' => [
                    'columns' => [
                        'id'      => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'subject' => "varchar(1024) NOT NULL",
                        'type'    => "enum('thread','group','chat-room','course','booking') NOT NULL DEFAULT 'thread'",
                    ],
                    'primary_key' => 'id',
                ],
                'moderation' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'user_id'    => "bigint(20) NOT NULL",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'type'       => "enum('ban','mute','bypass_moderation','force_moderation','call_ban','suspend') NOT NULL",
                        'expiration' => "datetime NULL DEFAULT NULL",
                        'admin_id'   => "bigint(20) NOT NULL",
                        'created_at' => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP",
                        'updated_at' => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'user_thread_type' => 'user_id, thread_id, type',
                    ],
                ],
                'guests' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'secret'     => "varchar(60) NOT NULL",
                        'name'       => "varchar(255) NOT NULL",
                        'email'      => "varchar(512) DEFAULT NULL",
                        'email_hash' => "char(32) DEFAULT NULL",
                        'ip'         => "varchar(255) NOT NULL",
                        'ip_hash'    => "char(32) DEFAULT NULL",
                        'bot_id'     => "bigint(20) NOT NULL DEFAULT 0",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 0",
                        'meta'       => "longtext NOT NULL",
                        'created_at' => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP",
                        'updated_at' => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
                        'deleted_at' => "datetime DEFAULT NULL",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'bot_id_index'     => 'bot_id',
                        'email_index'      => 'email(100)',
                        'email_hash_index' => 'email_hash',
                        'ip_hash_index'    => 'ip_hash',
                    ],
                ],
                'roles' => [
                    'columns' => [
                        'user_id' => "bigint(20) NOT NULL",
                        'role'    => "varchar(50) NOT NULL",
                    ],
                    'primary_key' => null,
                    'unique_keys' => [
                        'user_role_unique' => 'user_id, role',
                    ],
                    'keys' => [
                        'roles_index' => 'user_id',
                    ],
                ],
                'users' => [
                    'columns' => [
                        'ID'            => "bigint(20) NOT NULL",
                        'user_nicename' => "varchar(50) NOT NULL DEFAULT ''",
                        'display_name'  => "varchar(250) NOT NULL DEFAULT ''",
                        'nickname'      => "varchar(255) DEFAULT NULL",
                        'first_name'    => "varchar(255) DEFAULT NULL",
                        'last_name'     => "varchar(255) DEFAULT NULL",
                        'last_activity' => "datetime NOT NULL DEFAULT '1970-01-01 00:00:00'",
                        'last_changed'  => "bigint(20) DEFAULT NULL",
                    ],
                    'primary_key' => 'ID',
                    'keys' => [
                        'last_activity_index' => 'last_activity',
                        'last_changed_index'  => 'last_changed',
                    ],
                ],
                'bulk_jobs' => [
                    'columns' => [
                        'id'                  => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'sender_id'           => "bigint(20) NOT NULL",
                        'subject'             => "varchar(1024) NOT NULL DEFAULT ''",
                        'message'             => "longtext NOT NULL",
                        'selectors'           => "longtext NOT NULL",
                        'attachment_ids'      => "text NOT NULL DEFAULT ''",
                        'status'              => "varchar(20) NOT NULL DEFAULT 'pending'",
                        'disable_reply'       => "tinyint(1) NOT NULL DEFAULT 0",
                        'use_existing_thread' => "tinyint(1) NOT NULL DEFAULT 0",
                        'hide_thread'         => "tinyint(1) NOT NULL DEFAULT 0",
                        'single_thread'       => "tinyint(1) NOT NULL DEFAULT 0",
                        'parent_job_id'       => "bigint(20) NOT NULL DEFAULT 0",
                        'total_users'         => "int(11) NOT NULL DEFAULT 0",
                        'processed_count'     => "int(11) NOT NULL DEFAULT 0",
                        'error_count'         => "int(11) NOT NULL DEFAULT 0",
                        'current_page'        => "int(11) NOT NULL DEFAULT 1",
                        'scheduled_at'        => "datetime DEFAULT NULL",
                        'batch_size'          => "int(11) NOT NULL DEFAULT 0",
                        'error_log'           => "longtext DEFAULT NULL",
                        'created_at'          => "datetime NOT NULL DEFAULT CURRENT_TIMESTAMP",
                        'started_at'          => "datetime DEFAULT NULL",
                        'completed_at'        => "datetime DEFAULT NULL",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'status_index' => 'status',
                    ],
                ],
                'bulk_job_threads' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'job_id'     => "bigint(20) NOT NULL",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'message_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'user_id'    => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'job_id_index'    => 'job_id',
                        'thread_id_index' => 'thread_id',
                    ],
                ],
                'ai_usage' => [
                    'columns' => [
                        'id'             => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'bot_id'         => "bigint(20) NOT NULL",
                        'message_id'     => "bigint(20) NOT NULL DEFAULT 0",
                        'thread_id'      => "bigint(20) NOT NULL DEFAULT 0",
                        'user_id'        => "bigint(20) NOT NULL DEFAULT 0",
                        'is_summary'     => "tinyint(1) NOT NULL DEFAULT 0",
                        'points_charged' => "int(11) NOT NULL DEFAULT 0",
                        'cost_data'      => "longtext NOT NULL",
                        'provider'       => "varchar(60) NOT NULL DEFAULT ''",
                        'account'        => "varchar(40) NOT NULL DEFAULT ''",
                        'cost'           => "double DEFAULT NULL",
                        'created_at'     => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'bot_id_index'      => 'bot_id',
                        'bot_id_created_at' => 'bot_id, created_at',
                        'created_at_index'  => 'created_at',
                        'message_id_index'  => 'message_id',
                    ],
                ],
                'ai_failures' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'bot_id'     => "bigint(20) NOT NULL DEFAULT 0",
                        'area'       => "varchar(20) NOT NULL DEFAULT ''",
                        'kind'       => "varchar(20) NOT NULL DEFAULT ''",
                        'provider'   => "varchar(60) NOT NULL DEFAULT ''",
                        'model'      => "varchar(190) NOT NULL DEFAULT ''",
                        'thread_id'  => "bigint(20) NOT NULL DEFAULT 0",
                        'message_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'user_id'    => "bigint(20) NOT NULL DEFAULT 0",
                        'error'      => "text NOT NULL",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'bot_id_created_at' => 'bot_id, created_at',
                        'created_at_index'  => 'created_at',
                    ],
                ],
                'files' => [
                    'columns' => [
                        'id'            => "bigint(20) unsigned NOT NULL AUTO_INCREMENT",
                        'blog_id'       => "bigint(20) NOT NULL DEFAULT 1",
                        'attachment_id' => "bigint(20) DEFAULT NULL",
                        'object_id'     => "bigint(20) unsigned NOT NULL DEFAULT 0",
                        'thread_id'     => "bigint(20) NOT NULL DEFAULT 0",
                        'message_id'    => "bigint(20) NOT NULL DEFAULT 0",
                        'uploader_id'   => "bigint(20) NOT NULL DEFAULT 0",
                        'name'          => "varchar(1024) NOT NULL DEFAULT ''",
                        'mime'          => "varchar(100) NOT NULL DEFAULT ''",
                        'size'          => "bigint(20) unsigned NOT NULL DEFAULT 0",
                        'kind'          => "varchar(10) NOT NULL DEFAULT 'file'",
                        'created_at'    => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at'    => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'blog_attachment' => 'blog_id, attachment_id',
                    ],
                    'keys' => [
                        'object_id'           => 'object_id',
                        'blog_thread_created' => 'blog_id, thread_id, created_at',
                        'blog_uploader'       => 'blog_id, uploader_id',
                        'blog_created'        => 'blog_id, created_at',
                    ],
                ],
                'group_calls' => [
                    'columns' => [
                        'id'           => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'      => "bigint(20) NOT NULL DEFAULT 1",
                        'thread_id'    => "bigint(20) NOT NULL",
                        'type'         => "varchar(10) NOT NULL DEFAULT 'video'",
                        'started_by'   => "bigint(20) NOT NULL DEFAULT 0",
                        'started_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'ended_at'     => "bigint(20) NOT NULL DEFAULT 0",
                        'joined'       => "int(11) NOT NULL DEFAULT 0",
                        'peak'         => "int(11) NOT NULL DEFAULT 0",
                        'people'       => "longtext NOT NULL",
                        'recording_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'credits'      => "decimal(14,4) NOT NULL DEFAULT 0",
                        'sampled_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'call_id'      => "varchar(32) DEFAULT NULL",
                        'counted'      => "tinyint(1) NOT NULL DEFAULT 0",
                        'planned'      => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'call_id' => 'call_id',
                    ],
                    'keys' => [
                        'blog_ended'  => 'blog_id, ended_at',
                        'thread_type' => 'thread_id, type, ended_at',
                    ],
                ],
                'locked_items' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'seller'     => "bigint(20) NOT NULL",
                        'buyer'      => "bigint(20) NOT NULL DEFAULT 0",
                        'request'    => "bigint(20) NOT NULL DEFAULT 0",
                        'hidden'     => "longtext NOT NULL",
                        'state'      => "varchar(20) NOT NULL DEFAULT 'offered'",
                        'why'        => "varchar(40) NOT NULL DEFAULT ''",
                        'looks'      => "longtext NOT NULL",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at' => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'seller_state'  => 'seller, state',
                        'state_updated' => 'state, updated_at',
                    ],
                ],
                'locked_files' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'item'       => "bigint(20) NOT NULL DEFAULT 0",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'seller'     => "bigint(20) NOT NULL",
                        'path'       => "varchar(190) NOT NULL",
                        'file_key'   => "varchar(255) NOT NULL",
                        'name'       => "text NOT NULL",
                        'mime'       => "varchar(100) NOT NULL DEFAULT ''",
                        'kind'       => "varchar(10) NOT NULL DEFAULT 'file'",
                        'size'       => "bigint(20) NOT NULL DEFAULT 0",
                        'seconds'    => "int(11) NOT NULL DEFAULT 0",
                        'width'      => "int(11) NOT NULL DEFAULT 0",
                        'height'     => "int(11) NOT NULL DEFAULT 0",
                        'preview'    => "text NOT NULL",
                        'place'      => "int(11) NOT NULL DEFAULT 0",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'item_place'  => 'item, place',
                        'seller_item' => 'seller, item, created_at',
                    ],
                ],
                'locked_sends' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'item'       => "bigint(20) NOT NULL",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'seller'     => "bigint(20) NOT NULL",
                        'thread_id'  => "bigint(20) NOT NULL DEFAULT 0",
                        'message_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'many'       => "bigint(20) NOT NULL DEFAULT 0",
                        'teaser'     => "text NOT NULL",
                        'price'      => "bigint(20) NOT NULL",
                        'prices'     => "text NOT NULL",
                        'intent'     => "varchar(64) NOT NULL DEFAULT ''",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'seller_intent' => 'seller, intent',
                    ],
                    'keys' => [
                        'item_index'    => 'item',
                        'message_index' => 'message_id',
                    ],
                ],
                'locked_many' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'item'       => "bigint(20) NOT NULL",
                        'send'       => "bigint(20) NOT NULL",
                        'seller'     => "bigint(20) NOT NULL",
                        'price'      => "bigint(20) NOT NULL",
                        'who'        => "text NOT NULL",
                        'people'     => "longtext NOT NULL",
                        'total'      => "int(11) NOT NULL DEFAULT 0",
                        'place'      => "int(11) NOT NULL DEFAULT 0",
                        'sent'       => "int(11) NOT NULL DEFAULT 0",
                        'late'       => "int(11) NOT NULL DEFAULT 0",
                        'missed'     => "text NOT NULL",
                        'state'      => "varchar(20) NOT NULL DEFAULT 'waiting'",
                        'why'        => "varchar(40) NOT NULL DEFAULT ''",
                        'intent'     => "varchar(64) NOT NULL DEFAULT ''",
                        'start_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at' => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'seller_intent' => 'seller, intent',
                    ],
                    'keys' => [
                        'state_start' => 'blog_id, state, start_at',
                        'item_index'  => 'item',
                    ],
                ],
                'locked_opened' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'item'       => "bigint(20) NOT NULL",
                        'member'     => "bigint(20) NOT NULL",
                        'file'       => "bigint(20) NOT NULL DEFAULT 0",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'send'       => "bigint(20) NOT NULL DEFAULT 0",
                        'message_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'try'        => "int(11) NOT NULL DEFAULT 1",
                        'state'      => "varchar(10) NOT NULL DEFAULT 'asked'",
                        'price'      => "bigint(20) NOT NULL DEFAULT 0",
                        'whole'      => "bigint(20) NOT NULL DEFAULT 0",
                        'ticket'     => "varchar(190) NOT NULL DEFAULT ''",
                        'request'    => "bigint(20) NOT NULL DEFAULT 0",
                        'why'        => "varchar(40) NOT NULL DEFAULT ''",
                        'asked_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'opened_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'closed_at'  => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'item_member_file' => 'item, member, file',
                    ],
                    'keys' => [
                        'member_opened' => 'member, state, opened_at',
                    ],
                ],
                'e2e_thread_keys' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'key_number' => "int(11) NOT NULL",
                        'user_id'    => "bigint(20) NOT NULL",
                        'locked_key' => "text NOT NULL",
                        'made_for'   => "varchar(64) NOT NULL DEFAULT ''",
                        'sender_id'  => "bigint(20) NOT NULL",
                        'sender_key' => "varchar(255) NOT NULL DEFAULT ''",
                        'created_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'opened_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'reported_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'reports'    => "int(11) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'thread_key_user' => 'thread_id, key_number, user_id',
                    ],
                    'keys' => [
                        'user_id_index' => 'user_id',
                    ],
                ],
                'call_line' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'person'     => "bigint(20) NOT NULL",
                        'member'     => "bigint(20) NOT NULL DEFAULT 0",
                        'kind'       => "varchar(10) NOT NULL",
                        'thread_id'  => "bigint(20) NOT NULL DEFAULT 0",
                        'type'       => "varchar(10) NOT NULL DEFAULT ''",
                        'message_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'since'      => "bigint(20) NOT NULL DEFAULT 0",
                        'until'      => "bigint(20) NOT NULL DEFAULT 0",
                        'turn'       => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'one' => 'person, member, kind, blog_id',
                    ],
                    'keys' => [
                        'member'     => 'member',
                        'message_id' => 'message_id',
                        'blog_kind'  => 'blog_id, kind, until',
                    ],
                ],
                'chat_minutes' => [
                    'columns' => [
                        'id'         => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'    => "bigint(20) NOT NULL DEFAULT 1",
                        'thread_id'  => "bigint(20) NOT NULL",
                        'member'     => "bigint(20) NOT NULL",
                        'person'     => "bigint(20) NOT NULL",
                        'open'       => "tinyint(1) DEFAULT NULL",
                        'rev'        => "bigint(20) NOT NULL DEFAULT 0",
                        'state'      => "varchar(10) NOT NULL DEFAULT 'asked'",
                        'why'        => "varchar(12) NOT NULL DEFAULT ''",
                        'since'      => "bigint(20) NOT NULL DEFAULT 0",
                        'counted'    => "bigint(20) NOT NULL DEFAULT 0",
                        'upto'       => "bigint(20) NOT NULL DEFAULT 0",
                        'free'       => "bigint(20) NOT NULL DEFAULT 0",
                        'funded'     => "bigint(20) NOT NULL DEFAULT 0",
                        'member_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'person_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'member_ran' => "bigint(20) NOT NULL DEFAULT 0",
                        'person_ran' => "bigint(20) NOT NULL DEFAULT 0",
                        'owed'       => "bigint(20) NOT NULL DEFAULT 0",
                        'typed'      => "bigint(20) NOT NULL DEFAULT 0",
                        'quiet'      => "bigint(20) NOT NULL DEFAULT 0",
                        'times'      => "text NOT NULL",
                        'agreement'  => "varchar(64) NOT NULL DEFAULT ''",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'one' => 'member, open, blog_id',
                    ],
                    'keys' => [
                        'person'    => 'person, open',
                        'thread_id' => 'thread_id, open',
                        'blog_open' => 'blog_id, open, since',
                    ],
                ],
                'planned_calls' => [
                    'columns' => [
                        'id'          => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'     => "bigint(20) NOT NULL DEFAULT 1",
                        'thread_id'   => "bigint(20) NOT NULL",
                        'type'        => "varchar(10) NOT NULL DEFAULT 'video'",
                        'title'       => "text NOT NULL",
                        'starts_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'ends_at'     => "bigint(20) NOT NULL DEFAULT 0",
                        'host'        => "bigint(20) NOT NULL DEFAULT 0",
                        'places'      => "int(11) NOT NULL DEFAULT 0",
                        'state'       => "varchar(20) NOT NULL DEFAULT 'planned'",
                        'call_id'     => "varchar(32) NOT NULL DEFAULT ''",
                        'rules'       => "text NOT NULL",
                        'created_by'  => "bigint(20) NOT NULL DEFAULT 0",
                        'created_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'revision'    => "int(11) NOT NULL DEFAULT 0",
                        'reminded_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'started_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'ended_at'    => "bigint(20) NOT NULL DEFAULT 0",
                        'seconds'     => "bigint(20) NOT NULL DEFAULT 0",
                        'seen_at'     => "bigint(20) NOT NULL DEFAULT 0",
                        'run_id'      => "varchar(32) NOT NULL DEFAULT ''",
                        'counted'     => "tinyint(1) NOT NULL DEFAULT 0",
                        'reserve'     => "tinyint(1) NOT NULL DEFAULT 0",
                        'places_rev'  => "int(11) NOT NULL DEFAULT 0",
                        'places_at'   => "bigint(20) NOT NULL DEFAULT 0",
                        'places_said' => "text NULL",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'blog_state'   => 'blog_id, state, starts_at',
                        'thread_state' => 'thread_id, state, starts_at',
                        'host_state'   => 'host, state',
                        'call_id'      => 'call_id',
                        'run_id'       => 'run_id',
                    ],
                ],
                'refused' => [
                    'columns' => [
                        'id'        => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'   => "bigint(20) NOT NULL DEFAULT 1",
                        'sender_id' => "bigint(20) NOT NULL",
                        'thread_id' => "bigint(20) NOT NULL DEFAULT 0",
                        'kind'      => "varchar(20) NOT NULL DEFAULT 'message'",
                        'word'      => "varchar(190) NOT NULL DEFAULT ''",
                        'message'   => "longtext NOT NULL",
                        'same'      => "varchar(64) NOT NULL DEFAULT ''",
                        'times'     => "int(11) NOT NULL DEFAULT 1",
                        'first_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'last_at'   => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'blog_last'       => 'blog_id, last_at',
                        'sender_last'     => 'sender_id, last_at',
                        'thread_id_index' => 'thread_id',
                    ],
                ],
                'scheduled' => [
                    'columns' => [
                        'id'          => "bigint(20) NOT NULL AUTO_INCREMENT",
                        'blog_id'     => "bigint(20) NOT NULL DEFAULT 1",
                        'thread_id'   => "bigint(20) NOT NULL",
                        'sender_id'   => "bigint(20) NOT NULL",
                        'message'     => "longtext NOT NULL",
                        'meta'        => "longtext NOT NULL",
                        'attachments' => "text NOT NULL",
                        'send_at'     => "bigint(20) NOT NULL DEFAULT 0",
                        'next_try'    => "bigint(20) NOT NULL DEFAULT 0",
                        'status'      => "varchar(20) NOT NULL DEFAULT 'scheduled'",
                        'attempts'    => "int(11) NOT NULL DEFAULT 0",
                        'message_id'  => "bigint(20) NOT NULL DEFAULT 0",
                        'error'       => "varchar(64) NOT NULL DEFAULT ''",
                        'created_at'  => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at'  => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'keys' => [
                        'status_next_try' => 'blog_id, status, next_try',
                        'sender_status'   => 'sender_id, status',
                        'thread_sender'   => 'thread_id, sender_id',
                    ],
                ],
            ];

            $schemas = array_merge( $schemas, $this->sdk_schemas() );

            return apply_filters( 'better_messages_db_schemas', $schemas );
        }

        private function sdk_schemas(){
            global $wpdb;

            $schemas = [];

            if ( (int) get_site_option( 'wordplus_storage_db', 0 ) > 0 ) {
                $schemas['storage_objects'] = [
                    'shared'      => true,
                    'table_name'  => isset( $wpdb->wordplus_storage_objects ) ? $wpdb->wordplus_storage_objects : $wpdb->base_prefix . 'wordplus_storage_objects',
                    'columns'     => [
                        'id'              => "bigint(20) unsigned NOT NULL AUTO_INCREMENT",
                        'blog_id'         => "bigint(20) NOT NULL DEFAULT 1",
                        'plugin'          => "varchar(64) NOT NULL DEFAULT ''",
                        'ref'             => "bigint(20) DEFAULT NULL",
                        'variant'         => "varchar(32) NOT NULL DEFAULT ''",
                        'path'            => "varchar(1024) NOT NULL DEFAULT ''",
                        'item_key'        => "varchar(1024) NOT NULL DEFAULT ''",
                        'name'            => "varchar(255) NOT NULL DEFAULT ''",
                        'mime'            => "varchar(100) NOT NULL DEFAULT ''",
                        'size'            => "bigint(20) unsigned NOT NULL DEFAULT 0",
                        'user_id'         => "bigint(20) NOT NULL DEFAULT 0",
                        'location'        => "varchar(32) NOT NULL DEFAULT ''",
                        'target'          => "varchar(32) DEFAULT NULL",
                        'object_key'      => "varchar(1024) NOT NULL DEFAULT ''",
                        'upload_id'       => "varchar(1024) NOT NULL DEFAULT ''",
                        'state'           => "varchar(20) NOT NULL DEFAULT 'local'",
                        'attempts'        => "smallint(5) unsigned NOT NULL DEFAULT 0",
                        'next_attempt_at' => "bigint(20) NOT NULL DEFAULT 0",
                        'error'           => "text NULL",
                        'created_at'      => "bigint(20) NOT NULL DEFAULT 0",
                        'updated_at'      => "bigint(20) NOT NULL DEFAULT 0",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'item' => 'blog_id, plugin, ref, variant',
                    ],
                    'keys'        => [
                        'queue'      => 'blog_id, state, next_attempt_at',
                        'place'      => 'blog_id, location',
                        'target'     => 'blog_id, target',
                        'uploads'    => 'blog_id, plugin, user_id, state',
                        'object_key' => 'object_key(191)',
                    ],
                ];
            }

            if ( (int) get_option( 'wordplus_push_db', 0 ) > 0 ) {
                $schemas['push_subscriptions'] = [
                    'shared'      => true,
                    'table_name'  => isset( $wpdb->wordplus_push_subscriptions ) ? $wpdb->wordplus_push_subscriptions : $wpdb->prefix . 'wordplus_push_subscriptions',
                    'columns'     => [
                        'id'            => "bigint(20) unsigned NOT NULL AUTO_INCREMENT",
                        'user_id'       => "bigint(20) unsigned NOT NULL",
                        'endpoint_hash' => "char(64) NOT NULL",
                        'endpoint'      => "text NOT NULL",
                        'p256dh'        => "varchar(200) NOT NULL",
                        'auth'          => "varchar(100) NOT NULL",
                        'device'        => "varchar(100) NOT NULL DEFAULT ''",
                        'created_at'    => "datetime NOT NULL",
                        'updated_at'    => "datetime NOT NULL",
                    ],
                    'primary_key' => 'id',
                    'unique_keys' => [
                        'endpoint_hash' => 'endpoint_hash',
                    ],
                    'keys'        => [
                        'user_id' => 'user_id',
                    ],
                ];
            }

            return $schemas;
        }

        public function build_create_sql( $table_name, $schema ){
            $lines = [];

            foreach ( $schema['columns'] as $col_name => $col_def ) {
                $lines[] = "{$col_name} {$col_def}";
            }

            $pk = isset( $schema['primary_key'] ) ? $schema['primary_key'] : null;
            if ( ! empty( $pk ) ) {
                if ( is_array( $pk ) ) {
                    $lines[] = 'PRIMARY KEY (' . implode( ', ', $pk ) . ')';
                } else {
                    $lines[] = "PRIMARY KEY ({$pk})";
                }
            }

            if ( ! empty( $schema['unique_keys'] ) ) {
                foreach ( $schema['unique_keys'] as $key_name => $key_cols ) {
                    $lines[] = "UNIQUE KEY {$key_name} ({$key_cols})";
                }
            }

            if ( ! empty( $schema['keys'] ) ) {
                foreach ( $schema['keys'] as $key_name => $key_cols ) {
                    $lines[] = "KEY {$key_name} ({$key_cols})";
                }
            }

            $body = implode( ",\n  ", $lines );

            return "CREATE TABLE {$table_name} (\n  {$body}\n) ENGINE=InnoDB";
        }

        public function resolve_table_name( $logical, $schema = null ){
            if ( $schema === null ) {
                $schemas = $this->get_schemas();
                $schema  = isset( $schemas[ $logical ] ) ? $schemas[ $logical ] : null;
            }
            if ( is_array( $schema ) && ! empty( $schema['table_name'] ) ) {
                return $schema['table_name'];
            }
            return bm_get_table( $logical );
        }

        private function get_logical_to_table_map(){
            $schemas = $this->get_schemas();
            $map = [];
            foreach ( $schemas as $logical => $schema ) {
                $map[ $logical ] = $this->resolve_table_name( $logical, $schema );
            }
            return $map;
        }

        public function get_actual_schema(){
            global $wpdb;

            $logical_to_table = $this->get_logical_to_table_map();
            $table_names      = array_values( $logical_to_table );

            if ( empty( $table_names ) ) {
                return [];
            }

            $placeholders = implode( ', ', array_fill( 0, count( $table_names ), '%s' ) );

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders}) ORDER BY TABLE_NAME, ORDINAL_POSITION",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $table_to_logical = array_flip( $logical_to_table );
            $result = [];

            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    if ( isset( $table_to_logical[ $row->TABLE_NAME ] ) ) {
                        $logical = $table_to_logical[ $row->TABLE_NAME ];
                        if ( ! isset( $result[ $logical ] ) ) {
                            $result[ $logical ] = [];
                        }
                        $result[ $logical ][] = $row->COLUMN_NAME;
                    }
                }
            }

            return $result;
        }

        public function compare_schemas(){
            $expected         = $this->get_schemas();
            $actual           = $this->get_actual_schema();
            $actual_enums     = $this->get_actual_enum_types();
            $actual_indexes   = $this->get_actual_indexes();
            $result           = [];

            foreach ( $expected as $logical => $schema ) {
                $expected_cols = array_keys( $schema['columns'] );
                $actual_cols   = isset( $actual[ $logical ] ) ? $actual[ $logical ] : [];

                if ( empty( $actual_cols ) ) {
                    $result[ $logical ] = [
                        'exists'           => false,
                        'status'           => 'missing',
                        'expected_columns' => $expected_cols,
                        'actual_columns'   => [],
                        'missing_columns'  => $expected_cols,
                        'extra_columns'    => [],
                        'enum_mismatches'  => [],
                        'missing_indexes'  => [],
                        'extra_indexes'    => [],
                    ];
                    continue;
                }

                $missing = array_values( array_diff( $expected_cols, $actual_cols ) );
                $extra   = array_values( array_diff( $actual_cols, $expected_cols ) );

                $enum_mismatches = [];
                foreach ( $schema['columns'] as $col_name => $col_def ) {
                    $expected_values = self::parse_enum_values( $col_def );
                    if ( $expected_values === null ) {
                        continue;
                    }
                    $actual_type   = isset( $actual_enums[ $logical ][ $col_name ] ) ? $actual_enums[ $logical ][ $col_name ] : null;
                    $actual_values = $actual_type !== null ? self::parse_enum_values( $actual_type ) : [];
                    if ( ! is_array( $actual_values ) ) {
                        $actual_values = [];
                    }
                    $miss_v = array_values( array_diff( $expected_values, $actual_values ) );
                    $extra_v = array_values( array_diff( $actual_values, $expected_values ) );
                    if ( ! empty( $miss_v ) || ! empty( $extra_v ) ) {
                        $enum_mismatches[] = [
                            'column'          => $col_name,
                            'expected_values' => $expected_values,
                            'actual_values'   => $actual_values,
                            'missing_values'  => $miss_v,
                            'extra_values'    => $extra_v,
                        ];
                    }
                }

                $expected_indexes = [];
                if ( ! empty( $schema['primary_key'] ) ) {
                    $pk_cols = is_array( $schema['primary_key'] ) ? $schema['primary_key'] : [ $schema['primary_key'] ];
                    $expected_indexes['PRIMARY'] = [
                        'unique'  => true,
                        'columns' => self::normalize_index_columns( $pk_cols ),
                    ];
                }
                if ( ! empty( $schema['unique_keys'] ) ) {
                    foreach ( $schema['unique_keys'] as $key_name => $cols ) {
                        $expected_indexes[ $key_name ] = [
                            'unique'  => true,
                            'columns' => self::normalize_index_columns( $cols ),
                        ];
                    }
                }
                if ( ! empty( $schema['keys'] ) ) {
                    foreach ( $schema['keys'] as $key_name => $cols ) {
                        $expected_indexes[ $key_name ] = [
                            'unique'  => false,
                            'columns' => self::normalize_index_columns( $cols ),
                        ];
                    }
                }

                $actual_idx_normalized = [];
                if ( isset( $actual_indexes[ $logical ] ) ) {
                    foreach ( $actual_indexes[ $logical ] as $idx_name => $info ) {
                        $actual_idx_normalized[ $idx_name ] = [
                            'unique'  => $info['unique'],
                            'columns' => self::normalize_index_columns( $info['columns'] ),
                        ];
                    }
                }

                $shared          = ! empty( $schema['shared'] );
                $missing_indexes = [];
                $extra_indexes   = [];
                foreach ( $expected_indexes as $name => $exp ) {
                    if ( ! isset( $actual_idx_normalized[ $name ] )
                         || ( ! $shared && $actual_idx_normalized[ $name ]['columns'] !== $exp['columns'] )
                         || ( ! $shared && $actual_idx_normalized[ $name ]['unique'] !== $exp['unique'] ) ) {
                        $missing_indexes[] = [
                            'name'    => $name,
                            'unique'  => $exp['unique'],
                            'columns' => $exp['columns'],
                        ];
                    }
                }
                foreach ( $actual_idx_normalized as $name => $act ) {
                    if ( ! isset( $expected_indexes[ $name ] ) ) {
                        $extra_indexes[] = [
                            'name'    => $name,
                            'unique'  => $act['unique'],
                            'columns' => $act['columns'],
                        ];
                    }
                }

                if ( $shared ) {
                    $extra         = [];
                    $extra_indexes = [];
                }

                $status = ( empty( $missing ) && empty( $extra ) && empty( $enum_mismatches ) && empty( $missing_indexes ) && empty( $extra_indexes ) ) ? 'ok' : 'mismatch';

                $result[ $logical ] = [
                    'exists'           => true,
                    'status'           => $status,
                    'expected_columns' => $expected_cols,
                    'actual_columns'   => $actual_cols,
                    'missing_columns'  => $missing,
                    'extra_columns'    => $extra,
                    'enum_mismatches'  => $enum_mismatches,
                    'missing_indexes'  => $missing_indexes,
                    'extra_indexes'    => $extra_indexes,
                ];
            }

            return $result;
        }

        public static function parse_enum_values( $col_def ){
            if ( ! preg_match( '/^\s*enum\s*\(([^)]+)\)/i', $col_def, $m ) ) {
                return null;
            }
            $parts  = explode( ',', $m[1] );
            $values = [];
            foreach ( $parts as $p ) {
                $values[] = trim( $p, " '\"" );
            }
            return $values;
        }

        public function get_actual_indexes(){
            global $wpdb;

            $logical_to_table = $this->get_logical_to_table_map();
            $table_names      = array_values( $logical_to_table );

            if ( empty( $table_names ) ) {
                return [];
            }

            $placeholders = implode( ', ', array_fill( 0, count( $table_names ), '%s' ) );

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX, NON_UNIQUE, SUB_PART FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders}) ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $table_to_logical = array_flip( $logical_to_table );
            $result = [];

            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    if ( ! isset( $table_to_logical[ $row->TABLE_NAME ] ) ) {
                        continue;
                    }
                    $logical = $table_to_logical[ $row->TABLE_NAME ];
                    $index   = $row->INDEX_NAME;
                    if ( ! isset( $result[ $logical ][ $index ] ) ) {
                        $result[ $logical ][ $index ] = [
                            'unique'  => (int) $row->NON_UNIQUE === 0,
                            'columns' => [],
                        ];
                    }
                    $col = $row->COLUMN_NAME;
                    if ( $row->SUB_PART !== null ) {
                        $col .= '(' . (int) $row->SUB_PART . ')';
                    }
                    $result[ $logical ][ $index ]['columns'][] = $col;
                }
            }

            return $result;
        }

        public static function normalize_index_columns( $cols ){
            $parts = is_array( $cols ) ? $cols : explode( ',', (string) $cols );
            $out   = [];
            foreach ( $parts as $p ) {
                $out[] = strtolower( trim( $p ) );
            }
            return implode( ',', $out );
        }

        public function get_actual_enum_types(){
            global $wpdb;

            $logical_to_table = $this->get_logical_to_table_map();
            $table_names      = array_values( $logical_to_table );

            if ( empty( $table_names ) ) {
                return [];
            }

            $placeholders = implode( ', ', array_fill( 0, count( $table_names ), '%s' ) );

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders}) AND DATA_TYPE = 'enum'",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $table_to_logical = array_flip( $logical_to_table );
            $result = [];

            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    if ( isset( $table_to_logical[ $row->TABLE_NAME ] ) ) {
                        $logical = $table_to_logical[ $row->TABLE_NAME ];
                        if ( ! isset( $result[ $logical ] ) ) {
                            $result[ $logical ] = [];
                        }
                        $result[ $logical ][ $row->COLUMN_NAME ] = $row->COLUMN_TYPE;
                    }
                }
            }

            return $result;
        }

        public function get_row_counts(){
            global $wpdb;

            $logical_to_table = $this->get_logical_to_table_map();
            $table_names      = array_values( $logical_to_table );

            $result = [];
            foreach ( array_keys( $logical_to_table ) as $logical ) {
                $result[ $logical ] = 0;
            }

            if ( empty( $table_names ) ) {
                return $result;
            }

            $placeholders = implode( ', ', array_fill( 0, count( $table_names ), '%s' ) );

            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, TABLE_ROWS FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders})",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $table_to_logical = array_flip( $logical_to_table );
            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    if ( isset( $table_to_logical[ $row->TABLE_NAME ] ) ) {
                        $logical = $table_to_logical[ $row->TABLE_NAME ];
                        $result[ $logical ] = (int) $row->TABLE_ROWS;
                    }
                }
            }

            return $result;
        }

        public function get_collation_info(){
            global $wpdb;

            $expected_collation = $wpdb->collate ? $wpdb->collate : 'utf8mb4_unicode_ci';
            $expected_charset   = $wpdb->charset ? $wpdb->charset : 'utf8mb4';

            $logical_to_table = $this->get_logical_to_table_map();
            $table_names      = array_values( $logical_to_table );

            $tables_result = [];
            foreach ( array_keys( $logical_to_table ) as $logical ) {
                $tables_result[ $logical ] = [
                    'table_collation'    => null,
                    'collation_mismatch' => false,
                    'mismatched_columns' => [],
                ];
            }

            if ( empty( $table_names ) ) {
                return [
                    'expected_collation' => $expected_collation,
                    'expected_charset'   => $expected_charset,
                    'tables'             => $tables_result,
                ];
            }

            $placeholders = implode( ', ', array_fill( 0, count( $table_names ), '%s' ) );

            $table_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, TABLE_COLLATION FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders})",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $col_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT TABLE_NAME, COLUMN_NAME, COLLATION_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME IN ({$placeholders}) AND COLLATION_NAME IS NOT NULL ORDER BY TABLE_NAME, ORDINAL_POSITION",
                    array_merge( [ DB_NAME ], $table_names )
                )
            );

            $table_to_logical = array_flip( $logical_to_table );

            $table_collations = [];
            if ( is_array( $table_rows ) ) {
                foreach ( $table_rows as $row ) {
                    if ( isset( $table_to_logical[ $row->TABLE_NAME ] ) ) {
                        $table_collations[ $table_to_logical[ $row->TABLE_NAME ] ] = $row->TABLE_COLLATION;
                    }
                }
            }

            $col_mismatches = [];
            if ( is_array( $col_rows ) ) {
                foreach ( $col_rows as $row ) {
                    if ( isset( $table_to_logical[ $row->TABLE_NAME ] ) && $row->COLLATION_NAME !== $expected_collation ) {
                        $logical = $table_to_logical[ $row->TABLE_NAME ];
                        if ( ! isset( $col_mismatches[ $logical ] ) ) {
                            $col_mismatches[ $logical ] = [];
                        }
                        $col_mismatches[ $logical ][] = [
                            'column'    => $row->COLUMN_NAME,
                            'collation' => $row->COLLATION_NAME,
                        ];
                    }
                }
            }

            foreach ( array_keys( $logical_to_table ) as $logical ) {
                $table_collation     = isset( $table_collations[ $logical ] ) ? $table_collations[ $logical ] : null;
                $mismatched_cols     = isset( $col_mismatches[ $logical ] ) ? $col_mismatches[ $logical ] : [];
                $table_level_mismatch = ( $table_collation !== null && $table_collation !== $expected_collation );

                $tables_result[ $logical ] = [
                    'table_collation'    => $table_collation,
                    'collation_mismatch' => $table_level_mismatch || ! empty( $mismatched_cols ),
                    'mismatched_columns' => $mismatched_cols,
                ];
            }

            return [
                'expected_collation' => $expected_collation,
                'expected_charset'   => $expected_charset,
                'tables'             => $tables_result,
            ];
        }

        public function repair_table( $logical ){
            global $wpdb;

            $schemas = $this->get_schemas();
            if ( ! isset( $schemas[ $logical ] ) ) {
                return false;
            }

            set_time_limit( 0 );
            ignore_user_abort( true );
            require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

            $table_name      = $this->resolve_table_name( $logical, $schemas[ $logical ] );
            $charset_collate = $wpdb->get_charset_collate();

            $cmp = $this->compare_schemas();
            if ( isset( $cmp[ $logical ]['missing_indexes'] ) && ! empty( $cmp[ $logical ]['missing_indexes'] ) ) {
                $actual_indexes = $this->get_actual_indexes();
                foreach ( $cmp[ $logical ]['missing_indexes'] as $mi ) {
                    $name = $mi['name'];
                    if ( $name === 'PRIMARY' ) {
                        continue;
                    }
                    if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $name ) ) {
                        continue;
                    }
                    if ( isset( $actual_indexes[ $logical ][ $name ] ) ) {
                        $wpdb->query( "ALTER TABLE `{$table_name}` DROP INDEX `{$name}`" );
                    }
                }
            }

            $sql = $this->build_create_sql( $table_name, $schemas[ $logical ] ) . " {$charset_collate};";

            dbDelta( $sql );

            return $wpdb->last_error === '';
        }

        public function fix_collation( $logical ){
            global $wpdb;

            $schemas = $this->get_schemas();
            if ( ! isset( $schemas[ $logical ] ) ) {
                return false;
            }

            $charset    = $wpdb->charset ? $wpdb->charset : 'utf8mb4';
            $collation  = $wpdb->collate ? $wpdb->collate : 'utf8mb4_unicode_ci';
            $table_name = $this->resolve_table_name( $logical, $schemas[ $logical ] );

            $wpdb->query( "ALTER TABLE `{$table_name}` CONVERT TO CHARACTER SET {$charset} COLLATE {$collation}" );

            return $wpdb->last_error === '';
        }

        public function drop_indexes( $logical, $indexes ){
            global $wpdb;

            $schemas = $this->get_schemas();
            if ( ! isset( $schemas[ $logical ] ) ) {
                return [ 'dropped' => [], 'errors' => [ "Unknown table: {$logical}" ] ];
            }

            if ( ! empty( $schemas[ $logical ]['shared'] ) ) {
                return [ 'dropped' => [], 'errors' => [ "{$logical} is shared with other WordPlus plugins, so nothing is dropped from it." ] ];
            }

            $expected_index_names = [ 'PRIMARY' ];
            if ( ! empty( $schemas[ $logical ]['unique_keys'] ) ) {
                $expected_index_names = array_merge( $expected_index_names, array_keys( $schemas[ $logical ]['unique_keys'] ) );
            }
            if ( ! empty( $schemas[ $logical ]['keys'] ) ) {
                $expected_index_names = array_merge( $expected_index_names, array_keys( $schemas[ $logical ]['keys'] ) );
            }

            $table_name = $this->resolve_table_name( $logical, $schemas[ $logical ] );
            $dropped    = [];
            $errors     = [];

            foreach ( $indexes as $idx ) {
                if ( ! is_string( $idx ) || ! preg_match( '/^[a-zA-Z0-9_]+$/', $idx ) ) {
                    $errors[] = "Invalid index name: '{$idx}'";
                    continue;
                }

                if ( in_array( $idx, $expected_index_names, true ) ) {
                    $errors[] = "Index '{$idx}' is part of the expected schema and cannot be dropped.";
                    continue;
                }

                $wpdb->query( "ALTER TABLE `{$table_name}` DROP INDEX `{$idx}`" );

                if ( $wpdb->last_error ) {
                    $errors[] = "Failed to drop index '{$idx}': " . $wpdb->last_error;
                } else {
                    $dropped[] = $idx;
                }
            }

            return [ 'dropped' => $dropped, 'errors' => $errors ];
        }

        public function drop_columns( $logical, $columns ){
            global $wpdb;

            $schemas = $this->get_schemas();
            if ( ! isset( $schemas[ $logical ] ) ) {
                return [ 'dropped' => [], 'errors' => [ "Unknown table: {$logical}" ] ];
            }

            if ( ! empty( $schemas[ $logical ]['shared'] ) ) {
                return [ 'dropped' => [], 'errors' => [ "{$logical} is shared with other WordPlus plugins, so nothing is dropped from it." ] ];
            }

            $expected_cols = array_keys( $schemas[ $logical ]['columns'] );
            $table_name    = $this->resolve_table_name( $logical, $schemas[ $logical ] );
            $dropped       = [];
            $errors        = [];

            foreach ( $columns as $col ) {
                if ( ! is_string( $col ) || ! preg_match( '/^[a-zA-Z0-9_]+$/', $col ) ) {
                    $errors[] = "Invalid column name: '{$col}'";
                    continue;
                }

                if ( in_array( $col, $expected_cols, true ) ) {
                    $errors[] = "Column '{$col}' is part of the expected schema and cannot be dropped.";
                    continue;
                }

                $wpdb->query( "ALTER TABLE `{$table_name}` DROP COLUMN `{$col}`" );

                if ( $wpdb->last_error ) {
                    $errors[] = "Failed to drop '{$col}': " . $wpdb->last_error;
                } else {
                    $dropped[] = $col;
                }
            }

            return [ 'dropped' => $dropped, 'errors' => $errors ];
        }

        public function repair_all(){
            set_time_limit( 0 );
            ignore_user_abort( true );

            $compare   = $this->compare_schemas();
            $collation = $this->get_collation_info();

            $repaired = [];
            foreach ( $compare as $logical => $info ) {
                if ( $info['status'] !== 'ok' ) {
                    $this->repair_table( $logical );
                    $repaired[] = $logical;
                }
            }

            $collation_fixed = [];
            foreach ( $collation['tables'] as $logical => $info ) {
                if ( $info['collation_mismatch'] ) {
                    $this->fix_collation( $logical );
                    $collation_fixed[] = $logical;
                }
            }

            return [
                'repaired'        => $repaired,
                'collation_fixed' => $collation_fixed,
            ];
        }

        public function get_full_inspect(){
            $schemas   = $this->get_schemas();
            $compare   = $this->compare_schemas();
            $row_counts = $this->get_row_counts();
            $coll      = $this->get_collation_info();

            $tables = [];
            $totals = [ 'ok' => 0, 'mismatch' => 0, 'missing' => 0, 'collation_mismatch' => 0 ];

            foreach ( $schemas as $logical => $schema ) {
                $cmp = isset( $compare[ $logical ] ) ? $compare[ $logical ] : null;
                $col = isset( $coll['tables'][ $logical ] ) ? $coll['tables'][ $logical ] : [
                    'table_collation'    => null,
                    'collation_mismatch' => false,
                    'mismatched_columns' => [],
                ];

                $expected_cols = array_keys( $schema['columns'] );

                $tables[] = [
                    'name'               => $logical,
                    'table_name'         => $this->resolve_table_name( $logical, $schema ),
                    'status'             => $cmp ? $cmp['status'] : 'missing',
                    'exists'             => $cmp ? $cmp['exists'] : false,
                    'expected_columns'   => $expected_cols,
                    'actual_columns'     => $cmp ? $cmp['actual_columns'] : [],
                    'missing_columns'    => $cmp ? $cmp['missing_columns'] : $expected_cols,
                    'extra_columns'      => $cmp ? $cmp['extra_columns'] : [],
                    'enum_mismatches'    => $cmp ? $cmp['enum_mismatches'] : [],
                    'missing_indexes'    => $cmp ? $cmp['missing_indexes'] : [],
                    'extra_indexes'      => $cmp ? $cmp['extra_indexes'] : [],
                    'row_count'          => isset( $row_counts[ $logical ] ) ? $row_counts[ $logical ] : 0,
                    'table_collation'    => $col['table_collation'],
                    'collation_mismatch' => $col['collation_mismatch'],
                    'mismatched_columns' => $col['mismatched_columns'],
                ];

                $status = $cmp ? $cmp['status'] : 'missing';
                if ( isset( $totals[ $status ] ) ) {
                    $totals[ $status ]++;
                }
                if ( $col['collation_mismatch'] ) {
                    $totals['collation_mismatch']++;
                }
            }

            return [
                'tables'               => $tables,
                'expected_collation'   => $coll['expected_collation'],
                'expected_charset'     => $coll['expected_charset'],
                'db_version'           => (string) $this->db_version,
                'installed_db_version' => (string) get_option( 'better_messages_2_db_version', '0' ),
                'totals'               => $totals,
                'utf8mb4_supported'    => $this->is_utf8mb4_supported(),
                'connection'           => $this->get_connection_charset(),
            ];
        }

        private function is_utf8mb4_supported(){
            global $wpdb;
            return $wpdb->has_cap( 'utf8mb4' );
        }

        public function get_connection_charset(){
            global $wpdb;

            $row = $wpdb->get_row( 'SELECT @@character_set_client AS cs_client, @@character_set_connection AS cs_connection, @@character_set_results AS cs_results' );

            if ( ! $row ) {
                return [
                    'client'     => '',
                    'connection' => '',
                    'results'    => '',
                    'expected'   => (string) $wpdb->charset,
                    'ok'         => null,
                ];
            }

            $client     = (string) $row->cs_client;
            $connection = (string) $row->cs_connection;
            $results    = $row->cs_results === null ? '' : (string) $row->cs_results;

            return [
                'client'     => $client,
                'connection' => $connection,
                'results'    => $results,
                'expected'   => (string) $wpdb->charset,
                'ok'         => $client === 'utf8mb4' && $connection === 'utf8mb4' && in_array( $results, [ 'utf8mb4', 'binary', '' ], true ),
            ];
        }

        public function get_thread_type( $thread_id ){
            global $wpdb;

            if( Better_Messages()->settings['enableGroups'] === '1' ) {
                $group_id = $wpdb->get_var( $wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}bpbm_threadsmeta WHERE `bpbm_threads_id` = %d AND `meta_key` = 'group_id'", $thread_id ) );
                if ( !! $group_id && bm_bp_is_active('groups') ) {
                    if (Better_Messages()->groups->is_group_messages_enabled($group_id) === 'enabled') {
                        return 'group';
                    }
                }
            }

            if( Better_Messages()->settings['PSenableGroups'] === '1' ) {
                $group_id = $wpdb->get_var( $wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}bpbm_threadsmeta WHERE `bpbm_threads_id` = %d AND `meta_key` = 'peepso_group_id'", $thread_id ) );

                if ( !! $group_id ){
                    return 'group';
                }
            }

            if( function_exists('UM') && Better_Messages()->settings['UMenableGroups'] === '1' ) {
                $group_id = $wpdb->get_var( $wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}bpbm_threadsmeta WHERE `bpbm_threads_id` = %d AND `meta_key` = 'um_group_id'", $thread_id ) );


                if ( !! $group_id ){
                    return 'group';
                }
            }

            $chat_id = $wpdb->get_var( $wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}bpbm_threadsmeta WHERE `bpbm_threads_id` = %d AND `meta_key` = 'chat_id'", $thread_id ) );

            if( ! empty( $chat_id ) ) {
                return 'chat-room';
            }

            return 'thread';
        }
    }


    function Better_Messages_Rest_Api_DB_Migrate(){
        return Better_Messages_Rest_Api_DB_Migrate::instance();
    }
endif;
