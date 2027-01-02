<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Network' ) ):

    class Better_Messages_Network
    {
        const THREAD_SITE = 'bm_site';

        const NOBODYS = -1;

        const OWN_PEOPLE = 'bm_site_people_only';

        const STEPS = 'bm_site_steps';

        const RECORD = 'bm_site_record';

        const TAG_SITE = 'bm_tag_site';

        const FILES_SITE = 'bm_files_site';

        const FILES_LEFT = 'bm_files_left';

        const SETTLED  = 'better_messages_thread_sites';
        const REVISION = 1;

        const RELOADED = 'better_messages_thread_sites_reloaded';

        const BATCH         = 'better_messages_thread_sites_batch';
        const BATCH_SIZE    = 500;
        const BATCH_SECONDS = 20;
        const BATCH_TRIES   = 3;

        const NEVER = 9;

        const PACK_PEOPLE = 5000;

        const ROOM_PEOPLE = 20000;

        const ONE_MOVED = 15;

        const USER_SIZE       = 50;
        const REQUEST_SECONDS = 5;

        const LINKS = array(
            'fluentcommunity_group_id'  => 'space',
            'fluentcommunity_course_id' => 'course',
            'chat_id'                   => 'room',
        );

        const FILES = array( 'attachments', 'bpbm_voice_messages', 'bpbm_video_messages' );

        const JOB_SITES = 'better_messages_bulk_sites';

        private $active;
        private $home        = 0;
        private $files_sites = array();
        private $settings    = array();
        private $settling    = false;
        private $asked       = array();
        private $waiting     = array();
        private $has_left_out = false;
        private $held        = array();
        private $sites       = null;
        private $tables      = array();
        private $communities = array();
        private $running     = array();
        private $spent       = 0;
        private $batch       = null;
        private $began       = array();
        private $tries       = null;

        public static function instance()
        {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Network();
            }

            return $instance;
        }

        public function __construct()
        {
            $this->active = is_multisite();

            if ( ! $this->active ) {
                return;
            }

            $this->home = get_current_blog_id();

            wp_cache_add_global_groups( array( 'bm_thread_meta', 'bm_message_meta', 'bm_messages' ) );

            add_action( 'init', array( $this, 'settle' ), 99 );
            add_action( self::BATCH, array( $this, 'settle_batch' ) );

            add_action( 'added_bm_message_meta', array( $this, 'files_added' ), 10, 3 );
            add_action( 'updated_bm_message_meta', array( $this, 'files_added' ), 10, 3 );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'drop_unsure_files' ), 20, 2 );
            add_filter( 'bp_better_messages_after_format_message', array( $this, 'address_of_recording' ), 11, 2 );
            add_action( 'switch_blog', array( $this, 'forget_storages' ), 10, 2 );
        }

        public function is_active(): bool
        {
            return $this->active;
        }

        public function home(): int
        {
            return $this->home;
        }

        public function run( $site, callable $work )
        {
            $site = (int) $site;

            if ( ! $this->active || $site <= 0 || $site === get_current_blog_id() || ! get_site( $site ) ) {
                return $work();
            }

            switch_to_blog( $site );

            try {
                return $work();
            } finally {
                restore_current_blog();
            }
        }

        public function of_thread( $thread_id, callable $work )
        {
            return $this->active ? $this->run( $this->thread_site( $thread_id ), $work ) : $work();
        }

        public function thread_site( $thread_id ): int
        {
            $thread_id = (int) $thread_id;

            if ( ! $this->active || $thread_id <= 0 ) {
                return 0;
            }

            $site = (int) Better_Messages()->functions->get_thread_meta( $thread_id, self::THREAD_SITE );

            if ( 0 !== $site ) {
                $steps = Better_Messages()->functions->get_thread_meta( $thread_id, self::STEPS );

                if ( is_array( $steps ) && (int) ( $steps['at'] ?? 0 ) <= time() - MINUTE_IN_SECONDS && ! isset( $this->waiting[ $thread_id ] ) ) {
                    $this->settle_threads( array( $thread_id ), $this->request_until() );
                }

                return $site > 0 && ( ! get_site( $site ) || ! $this->has_community( $site, $thread_id ) ) ? self::NOBODYS : $site;
            }

            if ( $this->settling || isset( $this->waiting[ $thread_id ] ) || ! $this->is_linked( $thread_id ) ) {
                return 0;
            }

            if ( in_array( $thread_id, $this->late(), true ) ) {
                return 0;
            }

            $this->settle_threads( array( $thread_id ), $this->request_until() );

            return (int) Better_Messages()->functions->get_thread_meta( $thread_id, self::THREAD_SITE );
        }

        private function has_community( $site, $thread_id ): bool
        {
            global $wpdb;

            $functions = Better_Messages()->functions;

            if ( $site === get_current_blog_id()
                || ( ! $functions->get_thread_meta( $thread_id, 'fluentcommunity_group_id' ) && ! $functions->get_thread_meta( $thread_id, 'fluentcommunity_course_id' ) ) ) {
                return true;
            }

            if ( ! isset( $this->communities[ $site ] ) ) {
                $rows = $this->read( 'SELECT 1 FROM `' . $wpdb->get_blog_prefix( $site ) . 'fcom_spaces` LIMIT 1' );

                $this->communities[ $site ] = null !== $rows || ! $wpdb->dbh instanceof \mysqli || 1146 !== mysqli_errno( $wpdb->dbh );
            }

            return $this->communities[ $site ];
        }

        public function waits( $thread_id ): bool
        {
            return $this->active && 0 === $this->thread_site( $thread_id ) && $this->is_linked( (int) $thread_id );
        }

        public function waits_for( $meta_key, $id ): bool
        {
            return $this->active && isset( $this->held[ get_current_blog_id() . '|' . $meta_key . '|' . (int) $id ] );
        }

        public function without_waiting( $rows )
        {
            if ( ! $this->active || empty( $rows ) || $this->is_settled() ) {
                return $rows;
            }

            $left = array_values( array_filter( (array) $rows, function ( $row ) {
                return ! $this->waits( (int) ( (array) $row )['thread_id'] );
            } ) );

            $this->has_left_out = $this->has_left_out || count( $left ) < count( (array) $rows );

            return $left;
        }

        public function has_left_out(): bool
        {
            return $this->has_left_out;
        }

        public function is_still_in( $user_id, $thread_id ): bool
        {
            return ! $this->active || $this->is_settled()
                || ( ! $this->waits( $thread_id ) && Better_Messages()->functions->is_user_participant( (int) $thread_id, (int) $user_id ) );
        }

        public function busy(): WP_Error
        {
            return new WP_Error( 'bm_busy', __( 'Something went wrong. Please try again.', 'bp-better-messages' ), array( 'status' => 503 ) );
        }

        public function elsewhere( $thread_id ): int
        {
            $site = $this->thread_site( $thread_id );

            return $site > 0 && $site !== get_current_blog_id() ? $site : 0;
        }

        public function linked_id( $thread_id, $meta_key ): int
        {
            $id = (int) Better_Messages()->functions->get_thread_meta( (int) $thread_id, $meta_key );

            if ( $id === 0 || ! $this->active ) {
                return $id;
            }

            return $this->thread_site( $thread_id ) === get_current_blog_id() ? $id : 0;
        }

        private function is_linked( $thread_id ): bool
        {
            foreach ( array_keys( self::LINKS ) as $meta_key ) {
                if ( Better_Messages()->functions->get_thread_meta( $thread_id, $meta_key ) ) {
                    return true;
                }
            }

            return false;
        }

        public function thread_settings( $thread_id ): array
        {
            return $this->settings_of( $this->thread_site( $thread_id ) );
        }

        public function own_settings(): array
        {
            return $this->active ? $this->settings_of( get_current_blog_id() ) : (array) Better_Messages()->settings;
        }

        public function settings_of( $site ): array
        {
            $site = (int) $site;

            if ( ! $this->active || $site <= 0 || $site === $this->home || ! get_site( $site ) || ! isset( Better_Messages()->options ) ) {
                return (array) Better_Messages()->settings;
            }

            if ( ! isset( $this->settings[ $site ] ) ) {
                $this->settings[ $site ] = $this->run( $site, function () {
                    return Better_Messages()->options->get_stored_settings();
                } );
            }

            return $this->settings[ $site ];
        }

        public function keep_thread_site( $thread_id )
        {
            if ( $this->active ) {
                Better_Messages()->functions->update_thread_meta( (int) $thread_id, self::THREAD_SITE, get_current_blog_id() );
            }
        }

        public function find_thread( $meta_key, $id ): int
        {
            global $wpdb;

            $links = bm_get_table( 'threadsmeta' );

            if ( ! $this->active ) {
                return (int) $wpdb->get_var( $wpdb->prepare( "
                SELECT bm_thread_id
                FROM `{$links}`
                WHERE `meta_key` = %s
                AND   `meta_value` = %s
                ", $meta_key, $id ) );
            }

            $id   = (int) $id;
            $held = get_current_blog_id() . '|' . $meta_key . '|' . $id;
            $open = array();

            unset( $this->held[ $held ] );

            $found = $this->own_threads_of( $meta_key, array( $id ), $open );

            if ( empty( $found ) && ( null === $found || ! empty( $open ) ) ) {
                $this->held[ $held ] = true;

                foreach ( self::LINKS[ $meta_key ] !== 'room' ? $open : array() as $thread_id ) {
                    if ( ! Better_Messages()->functions->get_thread_meta( $thread_id, self::STEPS ) ) {
                        Better_Messages()->functions->update_thread_meta( $thread_id, self::STEPS, array( 'waited' => true ) );
                    }
                }
            }

            return (int) ( $found[ $id ] ?? 0 );
        }

        private function own_threads_of( $meta_key, array $ids, array &$open )
        {
            global $wpdb;

            for ( $turn = 0; $turn < 2; $turn++ ) {
                $links = bm_get_table( 'threadsmeta' );
                $rows  = $this->read( $wpdb->prepare( "
                SELECT `links`.`meta_value` AS `id`, `links`.`bm_thread_id` AS `thread_id`, `sites`.`meta_value` AS `site`
                FROM `{$links}` `links`
                INNER JOIN `" . bm_get_table( 'threads' ) . "` `threads` ON `threads`.`id` = `links`.`bm_thread_id`
                LEFT JOIN `{$links}` `sites`
                    ON `sites`.`bm_thread_id` = `links`.`bm_thread_id`
                    AND `sites`.`meta_key` = %s
                WHERE `links`.`meta_key` = %s
                AND   `links`.`meta_value` IN ('" . implode( "','", array_map( 'intval', $ids ) ) . "')
                ORDER BY `links`.`bm_thread_id` ASC
                ", self::THREAD_SITE, $meta_key ) );

                if ( null === $rows ) {
                    return null;
                }

                $found = array();
                $open  = array();

                foreach ( $rows as $row ) {
                    if ( null === $row->site ) {
                        $open[ (int) $row->id ][] = (int) $row->thread_id;
                    } elseif ( (int) $row->site === get_current_blog_id() ) {
                        $found += array( (int) $row->id => (int) $row->thread_id );
                    }
                }

                $open = array_merge( array(), ...array_values( array_diff_key( $open, $found ) ) );

                if ( empty( $open ) || $turn > 0 || empty( array_diff( $open, array_keys( $this->waiting ) ) ) ) {
                    break;
                }

                $this->settle_threads( $open, $this->request_until() );
            }

            return $found;
        }

        public function find_threads( $meta_key, array $ids ): array
        {
            global $wpdb;

            $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

            if ( empty( $ids ) ) {
                return array();
            }

            if ( $this->active ) {
                $open = array();

                return (array) $this->own_threads_of( $meta_key, $ids, $open );
            }

            $links  = bm_get_table( 'threadsmeta' );
            $in     = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
            $values = array_merge( array( $meta_key ), array_map( 'strval', $ids ) );

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `links`.`meta_value` AS `id`, `links`.`bm_thread_id` AS `thread_id`
                 FROM `{$links}` `links`
                 INNER JOIN `" . bm_get_table( 'threads' ) . "` `threads`
                     ON `threads`.`id` = `links`.`bm_thread_id`
                 WHERE `links`.`meta_key` = %s
                 AND `links`.`meta_value` IN ({$in})",
                $values
            ) );

            $found = array();

            foreach ( (array) $rows as $row ) {
                $found[ (int) $row->id ] = (int) $row->thread_id;
            }

            return $found;
        }

        public function forget_links( $meta_key, $id )
        {
            global $wpdb;

            $links = bm_get_table( 'threadsmeta' );

            if ( ! $this->active ) {
                $wpdb->query( $wpdb->prepare( "
                DELETE
                FROM `{$links}`
                WHERE `meta_key` = %s
                AND   `meta_value` = %s
                ", $meta_key, $id ) );

                return;
            }

            $wpdb->query( $wpdb->prepare( "
            DELETE `links`
            FROM `{$links}` `links`
            LEFT JOIN `" . bm_get_table( 'threads' ) . "` `threads` ON `threads`.`id` = `links`.`bm_thread_id`
            WHERE `links`.`meta_key` = %s
            AND   `links`.`meta_value` = %s
            AND   `threads`.`id` IS NULL
            ", $meta_key, $id ) );
        }

        public function keep_tag_site( $thread_id, $unique_key )
        {
            if ( $this->active && $this->course_of_tag( $unique_key . '|' ) > 0 ) {
                Better_Messages()->functions->update_thread_meta( (int) $thread_id, self::TAG_SITE, get_current_blog_id() );
            }
        }

        private function course_of_tag( $unique_tag ): int
        {
            return preg_match( '/^fluentcommunity_course_chat_(\d+)\|/', (string) $unique_tag, $match ) ? (int) $match[1] : 0;
        }

        public function tag_site( $thread_id ): int
        {
            if ( ! $this->active ) {
                return 0;
            }

            $kept = (int) Better_Messages()->functions->get_thread_meta( (int) $thread_id, self::TAG_SITE );

            if ( $kept !== 0 ) {
                return $kept > 0 && get_site( $kept ) ? $kept : self::NOBODYS;
            }

            $tag    = (string) Better_Messages()->functions->get_thread_meta( (int) $thread_id, 'unique_tag' );
            $course = $this->course_of_tag( $tag );

            if ( $course === 0 ) {
                return 0;
            }

            if ( null === $this->sites() ) {
                return self::NOBODYS;
            }

            $unread = array();
            $made   = array();
            $people = array_filter( array_map( 'intval', array_slice( explode( '|', $tag ), 1 ) ) );

            foreach ( $this->read_sites( 'fcom_spaces', array_keys( (array) $this->sites() ), function ( $table, $site ) use ( $course ) {
                return "SELECT {$site} AS `site`, `created_by` FROM `{$table}` WHERE `id` = {$course} AND `type` = 'course'";
            }, $unread ) as $row ) {
                $made[ (int) $row->site ] = (int) $row->created_by;
            }

            $sites = array_keys( array_intersect( $made, $people ) );
            $sites = empty( $sites ) && count( $made ) === 1 ? array_keys( $made ) : $sites;

            if ( count( $sites ) > 1 ) {
                $members = $this->members_of_spaces( $sites, array( $course ), array_diff( $people, $made ), $unread );
                $sites   = array_keys( array_replace( array(), ...array_values( $members[ $course ] ?? array() ) ) );
            }

            if ( ! empty( $unread ) ) {
                return self::NOBODYS;
            }

            $site = count( $sites ) === 1 ? (int) $sites[0] : self::NOBODYS;

            Better_Messages()->functions->update_thread_meta( (int) $thread_id, self::TAG_SITE, $site );

            return $site;
        }

        public function own_tags_sql( $unique_key, array $user_ids, $column ): string
        {
            global $wpdb;

            if ( ! $this->active || $this->course_of_tag( $unique_key . '|' ) === 0 ) {
                return '';
            }

            $where = array( $wpdb->prepare( '`meta_key` = %s AND `meta_value` LIKE %s', 'unique_tag', $wpdb->esc_like( $unique_key . '|' ) . '%' ) );

            foreach ( $user_ids as $user_id ) {
                $where[] = $wpdb->prepare( '`meta_value` LIKE %s', '%|' . (int) $user_id . '|%' );
            }

            foreach ( $wpdb->get_col( 'SELECT `bm_thread_id` FROM `' . bm_get_table( 'threadsmeta' ) . '` WHERE ' . implode( ' AND ', $where ) ) as $thread_id ) {
                $this->tag_site( $thread_id );
            }

            return " AND EXISTS ( SELECT 1 FROM `" . bm_get_table( 'threadsmeta' ) . "` `own_tag`
                WHERE `own_tag`.`bm_thread_id` = {$column} AND `own_tag`.`meta_key` = '" . self::TAG_SITE . "' AND `own_tag`.`meta_value` = '" . get_current_blog_id() . "' )";
        }

        public function own_threads_sql( $column ): string
        {
            if ( ! $this->active ) {
                return '';
            }

            if ( ! preg_match( '/^`?\w+`?\.`?\w+`?$/', trim( (string) $column ) ) ) {
                _doing_it_wrong( __METHOD__, 'The column has to be named with its table.', '3.3.9' );

                return ' AND 1 = 0';
            }

            return " AND EXISTS ( SELECT 1 FROM `" . bm_get_table( 'threadsmeta' ) . "` `own_site`
                WHERE `own_site`.`bm_thread_id` = {$column} AND `own_site`.`meta_key` = '" . self::THREAD_SITE . "' AND `own_site`.`meta_value` = '" . get_current_blog_id() . "' )";
        }

        public function own_files_sql( $column ): string
        {
            if ( ! $this->active ) {
                return '';
            }

            return "NOT EXISTS ( SELECT 1 FROM `" . bm_get_table( 'meta' ) . "` `files_site`
                WHERE `files_site`.`bm_message_id` = {$column} AND `files_site`.`meta_key` = '" . self::FILES_SITE . "' AND `files_site`.`meta_value` != '" . get_current_blog_id() . "' )";
        }

        public function own_people_sql( $thread_id, $column ): string
        {
            global $wpdb;

            if ( ! $this->active || ! Better_Messages()->functions->get_thread_meta( (int) $thread_id, self::OWN_PEOPLE ) ) {
                return '';
            }

            return " AND ( {$column} IN ( SELECT `user_id` FROM `{$wpdb->usermeta}` WHERE `meta_key` = '" . esc_sql( $wpdb->get_blog_prefix() . 'capabilities' ) . "' )
                OR {$column} IN ( SELECT -1 * `id` FROM `" . bm_get_table( 'guests' ) . "` WHERE `blog_id` IN ( 0, " . get_current_blog_id() . " ) ) )";
        }

        public function settle()
        {
            if ( ! $this->active || wp_installing() || (int) get_option( self::SETTLED, 0 ) >= self::REVISION ) {
                return;
            }

            try {
                if ( (int) get_option( self::RELOADED, 0 ) < self::REVISION && update_option( self::RELOADED, self::REVISION, true ) ) {
                    update_option( 'bm_local_db_generation', (int) get_option( 'bm_local_db_generation', 1 ) + 1, false );
                }

                if ( ! $this->is_settled() ) {
                    if ( ! wp_next_scheduled( self::BATCH ) ) {
                        $kept = get_site_option( self::BATCH, array() );

                        wp_schedule_single_event( max( time(), (int) ( is_array( $kept ) ? $kept['next'] ?? 0 : 0 ) ), self::BATCH );
                    }

                    return;
                }

                update_option( self::SETTLED, self::REVISION, true );
            } catch ( \Throwable $e ) {
                $this->log( $e->getMessage() );
            }
        }

        private function is_settled(): bool
        {
            return (int) get_option( self::SETTLED, 0 ) >= self::REVISION || (int) get_site_option( self::SETTLED, 0 ) >= self::REVISION;
        }

        public function settle_batch()
        {
            if ( ! $this->active || $this->is_settled() ) {
                return;
            }

            $lock = Better_Messages()->functions->lock( 'thread_sites', 0 );

            if ( false === $lock ) {
                return;
            }

            $wait = 5 * MINUTE_IN_SECONDS;

            try {
                $this->allow_time();

                $until = microtime( true ) + self::BATCH_SECONDS;
                $kept  = get_site_option( self::BATCH, array() );
                $kept  = is_array( $kept ) ? $kept : array();
                $after = (int) ( $kept['after'] ?? 0 );
                $tries = (array) ( $kept['tries'] ?? array() );

                foreach ( (array) ( $kept['began'] ?? array() ) as $thread_id ) {
                    $tries[ $thread_id ] = (int) ( $tries[ $thread_id ] ?? 0 ) + 1;

                    if ( self::BATCH_TRIES === $tries[ $thread_id ] ) {
                        $this->log( "Conversation {$thread_id} takes longer to sort than this server lets WP-Cron run. It comes after the others." );
                    }
                }

                $this->tries = $tries;
                $this->batch = array( 'after' => $after, 'next' => time() + $wait );

                do {
                    $late    = $this->late();
                    $threads = $this->unsettled( $after, self::BATCH_SIZE, 0, $late );

                    if ( empty( $threads ) ) {
                        $after = 0;

                        if ( array() === $threads && ! empty( $late ) ) {
                            $this->settle_threads( array( $late[ array_rand( $late ) ] ), $until );
                        }

                        if ( array() === $threads && array() === $this->unsettled( 0, 1 ) ) {
                            update_site_option( self::SETTLED, self::REVISION );
                            delete_site_option( self::BATCH );

                            return;
                        }

                        break;
                    }

                    $this->settle_threads( $threads, $until );

                    if ( microtime( true ) < $until ) {
                        $after = max( $threads );
                    }
                } while ( microtime( true ) < $until );

                $wait        = $after > 0 || microtime( true ) >= $until ? 1 : $wait;
                $this->batch = array( 'after' => $after, 'next' => time() + $wait );

                $this->started( array() );
            } catch ( \Throwable $e ) {
                $this->log( $e->getMessage() );
            } finally {
                $this->batch = null;
                Better_Messages()->functions->unlock( $lock );
            }

            if ( ! wp_next_scheduled( self::BATCH ) ) {
                wp_schedule_single_event( time() + $wait, self::BATCH );
            }
        }

        private function started( array $threads )
        {
            if ( null === $this->batch ) {
                return;
            }

            foreach ( $this->began as $thread_id ) {
                unset( $this->tries[ $thread_id ] );
            }

            $this->began = $threads;

            update_site_option( self::BATCH, $this->batch + array_filter( array( 'began' => $threads, 'tries' => $this->tries ) ) );
        }

        private function late(): array
        {
            if ( null === $this->tries ) {
                $kept = $this->is_settled() ? array() : get_site_option( self::BATCH, array() );

                $this->tries = is_array( $kept ) ? (array) ( $kept['tries'] ?? array() ) : array();
            }

            return array_keys( array_filter( $this->tries, function ( $tries ) {
                return $tries >= self::BATCH_TRIES;
            } ) );
        }

        private function allow_time()
        {
            if ( function_exists( 'set_time_limit' ) ) {
                @set_time_limit( 0 );
            }

            if ( function_exists( 'ignore_user_abort' ) ) {
                ignore_user_abort( true );
            }
        }

        private function log( $message )
        {
            error_log( 'Better Messages: ' . $message );
        }

        public function settle_of_user( $user_id )
        {
            if ( ! $this->active || (int) $user_id === 0 || isset( $this->asked[ (int) $user_id ] ) || $this->is_settled() ) {
                return;
            }

            $this->asked[ (int) $user_id ] = true;

            $after = 0;

            do {
                $threads = (array) $this->unsettled( $after, self::USER_SIZE, (int) $user_id, $this->late() );
                $after   = empty( $threads ) ? 0 : max( $threads );

                $this->settle_threads( array_diff( $threads, array_keys( $this->waiting ) ), $this->request_until() );
            } while ( count( $threads ) === self::USER_SIZE && microtime( true ) < $this->request_until() );
        }

        private function unsettled( $after, $limit, $user_id = 0, array $but = array() )
        {
            $links  = bm_get_table( 'threadsmeta' );
            $theirs = $user_id === 0 ? '' : 'INNER JOIN `' . bm_get_table( 'recipients' ) . '` `recipients`
                ON `recipients`.`thread_id` = `links`.`bm_thread_id` AND `recipients`.`user_id` = ' . (int) $user_id;

            $rows = $this->read( "
            SELECT DISTINCT `links`.`bm_thread_id` AS `id`
            FROM `{$links}` `links`
            INNER JOIN `" . bm_get_table( 'threads' ) . "` `threads` ON `threads`.`id` = `links`.`bm_thread_id`
            {$theirs}
            LEFT JOIN `{$links}` `sites`
                ON `sites`.`bm_thread_id` = `links`.`bm_thread_id`
                AND `sites`.`meta_key` = '" . self::THREAD_SITE . "'
            LEFT JOIN `{$links}` `steps`
                ON `steps`.`bm_thread_id` = `links`.`bm_thread_id`
                AND `steps`.`meta_key` = '" . self::STEPS . "'
            WHERE `links`.`meta_key` IN ('" . implode( "','", array_keys( self::LINKS ) ) . "')
            AND `links`.`meta_value` NOT IN ( '', '0' )
            AND `links`.`bm_thread_id` > " . (int) $after . ( empty( $but ) ? '' : '
            AND `links`.`bm_thread_id` NOT IN ( ' . implode( ',', array_map( 'intval', $but ) ) . ' )' ) . "
            AND ( `sites`.`meta_id` IS NULL OR `steps`.`meta_id` IS NOT NULL )
            ORDER BY `id` ASC
            LIMIT " . (int) $limit );

            return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
        }

        private function settle_threads( array $threads, float $until )
        {
            $threads = array_values( array_unique( array_filter( array_map( 'intval', $threads ) ) ) );

            if ( empty( $threads ) || $this->settling ) {
                return;
            }

            $this->settling = true;

            $started = microtime( true );
            $waiting = array_fill_keys( $threads, true );

            try {
                if ( $started < $until ) {
                    foreach ( $this->decide( (array) $this->links_of( $threads ) ) as $some => $decided ) {
                        $this->settle_some( $some, $decided, $waiting, $until );

                        if ( microtime( true ) >= $until ) {
                            break;
                        }
                    }
                }
            } catch ( \Throwable $e ) {
                $this->log( $e->getMessage() );
            } finally {
                $this->settling = false;
            }

            $this->spent   += microtime( true ) - $started;
            $this->waiting += $waiting;
        }

        private function settle_some( array $threads, array $decided, array &$waiting, float $until )
        {
            if ( empty( $threads ) ) {
                return;
            }

            $tell = array();
            $wait = null !== $this->batch ? 10 : max( 0, (int) floor( $until - microtime( true ) ) );

            Better_Messages()->functions->with_lock( 'thread_sites_write', function () use ( $threads, $decided, &$waiting, &$tell ) {
                $this->write( $threads, $decided, $waiting, $tell );
            }, $wait, true );

            foreach ( $tell as $thread_id => $steps ) {
                $this->tell( $thread_id, $steps );
            }
        }

        private function request_until(): float
        {
            return microtime( true ) + self::REQUEST_SECONDS - $this->spent;
        }

        private function links_of( array $threads )
        {
            $rows = $this->read( 'SELECT `links`.`bm_thread_id` AS `thread_id`, `links`.`meta_key`, `links`.`meta_value`
                FROM `' . bm_get_table( 'threadsmeta' ) . '` `links`
                INNER JOIN `' . bm_get_table( 'threads' ) . '` `threads` ON `threads`.`id` = `links`.`bm_thread_id`
                WHERE `links`.`bm_thread_id` IN (' . implode( ',', $threads ) . ")
                AND `links`.`meta_key` IN ('" . implode( "','", array_merge( array_keys( self::LINKS ), array( self::THREAD_SITE, self::STEPS ) ) ) . "')
                ORDER BY `links`.`meta_id` ASC" );

            if ( null === $rows ) {
                return null;
            }

            $metas = array();
            $links = array();

            foreach ( $rows as $row ) {
                $metas[ (int) $row->thread_id ] = ( $metas[ (int) $row->thread_id ] ?? array() ) + array( $row->meta_key => $row->meta_value );
            }

            foreach ( $threads as $thread_id ) {
                $meta = $metas[ $thread_id ] ?? array();
                $link = array( 'kind' => '', 'id' => 0, 'site' => (int) ( $meta[ self::THREAD_SITE ] ?? 0 ), 'steps' => null );

                foreach ( self::LINKS as $meta_key => $kind ) {
                    if ( (int) ( $meta[ $meta_key ] ?? 0 ) > 0 ) {
                        $link['kind'] = $kind;
                        $link['id']   = (int) $meta[ $meta_key ];
                        break;
                    }
                }

                if ( isset( $meta[ self::STEPS ] ) ) {
                    $steps         = maybe_unserialize( $meta[ self::STEPS ] );
                    $link['steps'] = is_array( $steps ) ? $steps : array();
                }

                $links[ $thread_id ] = $link;
            }

            return $links;
        }

        private function decide( array $links ): \Generator
        {
            $undecided = array_filter( $links, function ( $link ) {
                return $link['kind'] !== '' && $link['site'] === 0 && ! isset( $link['steps']['owner'] );
            } );

            yield array_keys( array_diff_key( $links, $undecided ) ) => array();

            $links = $undecided;

            if ( empty( $links ) ) {
                return;
            }

            $in      = implode( ',', array_keys( $links ) );
            $sites   = $this->sites();
            $threads = $this->read( 'SELECT `id`, `subject` FROM `' . bm_get_table( 'threads' ) . "` WHERE `id` IN ({$in})" );
            $counts  = $this->read( 'SELECT `thread_id`, COUNT(*) AS `people` FROM `' . bm_get_table( 'recipients' ) . "` WHERE `thread_id` IN ({$in}) GROUP BY `thread_id`" );

            if ( null === $sites || null === $threads || null === $counts ) {
                return;
            }

            $decided = array();
            $unread  = array();
            $found   = $this->objects_of_sites( $links, $sites, $unread );
            $counts  = array_column( $counts, 'people', 'thread_id' );
            $packs   = array( array() );
            $size    = 0;

            foreach ( $threads as $thread ) {
                $thread_id  = (int) $thread->id;
                $link       = $links[ $thread_id ];
                $subject    = $this->plain_subject( $thread_id, $thread->subject );
                $candidates = array_filter( $found[ $link['kind'] ][ $link['id'] ] ?? array(), function ( $candidate ) use ( $subject ) {
                    return $candidate->is_room || $this->is_same_name( $subject, $candidate->title );
                } );

                if ( empty( $unread[ $link['kind'] ] ) ) {
                    if ( empty( $candidates ) ) {
                        $decided[ $thread_id ] = array( 'owner' => self::NOBODYS );
                        continue;
                    }

                    if ( 'room' === $link['kind'] && count( $candidates ) === 1 && (int) ( $counts[ $thread_id ] ?? 0 ) > self::ROOM_PEOPLE && $this->is_same_name( $subject, reset( $candidates )->title ) ) {
                        $steps = $this->decide_crowd( $thread_id, $link, $candidates );

                        if ( ! empty( $steps ) ) {
                            $decided[ $thread_id ] = $steps;
                        }

                        continue;
                    }
                }

                $people = 1 + (int) ( $counts[ $thread_id ] ?? 0 );

                if ( $size > 0 && ( $size + $people > self::PACK_PEOPLE || isset( $this->tries[ $thread_id ] ) ) ) {
                    $packs[] = array();
                    $size    = 0;
                }

                $size += isset( $this->tries[ $thread_id ] ) ? self::PACK_PEOPLE : $people;

                $packs[ count( $packs ) - 1 ][ $thread_id ] = $link + array( 'subject' => $subject, 'candidates' => $candidates );
            }

            yield array_keys( $decided ) => $decided;

            foreach ( array_filter( $packs ) as $pack ) {
                $this->started( array_keys( $pack ) );

                yield array_keys( $pack ) => $this->decide_by_people( $pack, $unread );
            }
        }

        private function decide_crowd( $thread_id, array $link, array $candidates ): array
        {
            $site = (int) key( $candidates );
            $with = $this->with_messages( array( $thread_id ) );

            if ( null === $with ) {
                return array();
            }

            $doubt = ! empty( $with ) && 'strict' === $this->doubtful_go_to( $thread_id, $link, $site ) ? $site : 0;
            $owner = $this->filter_owner( $thread_id, $link, $doubt > 0 ? self::NOBODYS : $site, $candidates, $doubt );

            return array( 'owner' => $owner ) + ( 0 === $doubt ? array() : array( 'doubt' => $doubt, 'others' => array_values( array_diff( array_keys( $candidates ), array( $owner ) ) ) ) );
        }

        private function with_messages( array $threads )
        {
            $rows = $this->read( 'SELECT DISTINCT `thread_id` AS `id` FROM `' . bm_get_table( 'messages' ) . '` WHERE `thread_id` IN (' . implode( ',', array_map( 'intval', $threads ) ) . ')' );

            return null === $rows ? null : array_fill_keys( array_map( 'intval', array_column( $rows, 'id' ) ), 1 );
        }

        private function sites()
        {
            global $wpdb;

            if ( null === $this->sites ) {
                $rows = $this->read( "SELECT `blog_id`, `archived`, `spam`, `deleted` FROM `{$wpdb->blogs}` ORDER BY `blog_id` ASC" );

                if ( null === $rows ) {
                    return null;
                }

                $this->sites = array( (int) get_main_site_id() => true );

                foreach ( $rows as $row ) {
                    $this->sites += array( (int) $row->blog_id => ! ( (int) $row->archived || (int) $row->spam || (int) $row->deleted ) );
                }
            }

            return $this->sites;
        }

        private function objects_of_sites( array $links, array $sites, array &$unread ): array
        {
            $wanted = array();
            $found  = array();
            $rows   = array();
            $off    = array();

            foreach ( $links as $link ) {
                $wanted[ $link['kind'] === 'room' ? 'room' : 'space' ][ $link['id'] ] = $link['id'];
            }

            if ( ! empty( $wanted['room'] ) ) {
                $ids            = implode( ',', $wanted['room'] );
                $unread['room'] = array();

                $rows = $this->read_sites( 'posts', array_keys( $sites ), function ( $table, $site ) use ( $ids ) {
                    return "SELECT {$site} AS `site`, 'room' AS `kind`, `ID` AS `id`, CONVERT( `post_title` USING utf8mb4 ) AS `title`, `post_status` = 'trash' AS `is_dead`, 0 AS `is_public`, 0 AS `made_by`, `post_date` AS `since`, `post_type` AS `type`
                        FROM `{$table}` WHERE `ID` IN ({$ids}) AND `post_type` NOT IN ( 'revision', 'attachment', 'nav_menu_item' ) AND `post_status` != 'auto-draft'";
                }, $unread['room'] );
            }

            if ( ! empty( $wanted['space'] ) ) {
                $ids             = implode( ',', $wanted['space'] );
                $unread['space'] = array();

                $rows = array_merge( $rows, $this->read_sites( 'fcom_spaces', array_keys( $sites ), function ( $table, $site ) use ( $ids ) {
                    return "SELECT {$site} AS `site`, IF( `type` = 'course', 'course', 'space' ) AS `kind`, `id`, CONVERT( `title` USING utf8mb4 ) AS `title`, `status` = 'archived' AS `is_dead`, `privacy` = 'public' AS `is_public`, IF( `type` = 'course', `created_by`, 0 ) AS `made_by`, `created_at` AS `since`, '' AS `type`
                        FROM `{$table}` WHERE `id` IN ({$ids}) AND `type` IN ( 'community', 'course' )";
                }, $unread['space'] ) );

                $off = $this->spaces_switched_off( array_keys( $sites ), $ids, $unread['space'] );

                $unread['course'] = $unread['space'];
            }

            $used_on = $this->what_runs_on( array_unique( array_map( 'intval', array_column( $rows, 'site' ) ) ), $unread );

            foreach ( $rows as $row ) {
                $site = (int) $row->site;
                $id   = (int) $row->id;

                if ( ! isset( $used_on[ $site ] ) ) {
                    continue;
                }

                $since  = $this->time_of( $row->since );
                $until  = $off[ $site ][ $id ][ $row->kind ] ?? null;
                $is_off = ! $used_on[ $site ][ $row->kind ] || 0 === $until || ( null === $until && 'room' !== $row->kind && ! $this->is_on_by_default( $row->kind, $site, $id ) );

                $found[ $row->kind ][ $id ][ $site ] = (object) array(
                    'title'    => (string) $row->title,
                    'is_dead'  => (int) $row->is_dead === 1 || ! $sites[ $site ] || $is_off || ! empty( $until ),
                    'is_off'   => $is_off,
                    'is_never' => ! $used_on[ $site ]['ever'] || ( ! empty( $until ) && $since > 0 && $until <= $since + HOUR_IN_SECONDS ),
                    'is_public' => (int) $row->is_public === 1,
                    'made_by'  => (int) $row->made_by,
                    'since'    => $since,
                    'until'    => (int) $until,
                    'is_room'  => 'room' !== $row->kind || $this->is_room_post( $site, $id, $row->type ),
                );
            }

            foreach ( $found as $kind => $of_kind ) {
                foreach ( $of_kind as $id => $candidates ) {
                    $found[ $kind ][ $id ] = array_replace( array_intersect_key( $sites, $candidates ), $candidates );
                }
            }

            return $found;
        }

        private function is_room_post( $site, $id, $type ): bool
        {
            $hook = 'better_messages_chat_room_post_types';

            if ( 'bpbm-chat' === $type || ! has_filter( $hook ) || ( $site !== $this->home && ! $this->is_of_network( $hook ) ) ) {
                return 'bpbm-chat' === $type;
            }

            return $this->run( $site, function () use ( $hook, $id, $type ) {
                return in_array( $type, (array) apply_filters( $hook, array( 'bpbm-chat' ), get_post( $id ) ), true );
            } );
        }

        private function spaces_switched_off( array $sites, string $ids, array &$unread ): array
        {
            $off = array();

            foreach ( $this->read_sites( 'fcom_meta', $sites, function ( $table, $site ) use ( $ids ) {
                return "SELECT {$site} AS `site`, `object_id` AS `id`, IF( `meta_key` = 'better_messages_course_settings', 'course', 'space' ) AS `kind`, CONVERT( `value` USING utf8mb4 ) AS `value`, `updated_at` AS `at`
                    FROM `{$table}` WHERE `object_type` = 'space' AND `object_id` IN ({$ids}) AND `meta_key` IN ( 'better_messages_space_settings', 'better_messages_course_settings' )";
            }, $unread ) as $row ) {
                $settings = maybe_unserialize( $row->value );
                $is_on    = is_array( $settings ) && 'yes' === ( $settings['enabled'] ?? '' );

                $off[ (int) $row->site ][ (int) $row->id ][ $row->kind ] = $is_on ? false : $this->time_of( $row->at );
            }

            return $off;
        }

        private function what_runs_on( array $sites, array &$unread ): array
        {
            $asked = array_diff( $sites, array_keys( $this->running ) );

            if ( ! empty( $asked ) ) {
                $options = array();
                $missing = array();

                foreach ( $this->read_sites( 'options', $asked, function ( $table, $site ) {
                    return "SELECT {$site} AS `site`, `option_name` AS `name`, CONVERT( `option_value` USING utf8mb4 ) AS `value` FROM `{$table}` WHERE `option_name` IN ( 'active_plugins', 'bp-better-chat-settings', 'better_messages_2_db_version' )";
                }, $missing ) as $row ) {
                    $options[ (int) $row->site ][ $row->name ] = maybe_unserialize( $row->value );
                }

                $everywhere = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
                $here       = array_merge( $everywhere, (array) get_blog_option( $this->home, 'active_plugins', array() ) );

                foreach ( $asked as $site ) {
                    if ( isset( $missing[ $site ] ) ) {
                        foreach ( array_keys( $unread ) as $kind ) {
                            $unread[ $kind ][ $site ] = true;
                        }

                        continue;
                    }

                    $of_site  = $options[ $site ]['active_plugins'] ?? array();
                    $settings = $options[ $site ]['bp-better-chat-settings'] ?? array();
                    $settings = is_array( $settings ) ? $settings : array();
                    $active   = array_merge( $everywhere, is_array( $of_site ) ? $of_site : array() );

                    $is_active = function ( $file ) use ( $active, $here ) {
                        return in_array( $file, array_map( 'basename', $active ), true ) || ! in_array( $file, array_map( 'basename', $here ), true );
                    };

                    $messages  = $is_active( 'bp-better-messages.php' );
                    $community = $messages && $is_active( 'fluent-community.php' );

                    $this->running[ $site ] = array(
                        'ever'   => $messages || isset( $options[ $site ]['better_messages_2_db_version'] ) || ! empty( $settings ),
                        'room'   => $messages,
                        'space'  => $community && '1' === (string) ( $settings['FCenableGroups'] ?? '1' ),
                        'course' => $community && '1' === (string) ( $settings['FCenableCourses'] ?? '1' ),
                    );
                }
            }

            return array_intersect_key( $this->running, array_flip( $sites ) );
        }

        private function is_on_by_default( $kind, $site, $id ): bool
        {
            $hook = 'course' === $kind ? 'better_messages_fluent_community_course_chat_enabled' : 'better_messages_fluent_community_group_chat_enabled';

            if ( ! has_filter( $hook ) || ( $site !== $this->home && ! $this->is_of_network( $hook ) ) ) {
                return true;
            }

            return 'yes' === $this->run( $site, function () use ( $hook, $id ) {
                return apply_filters( $hook, 'yes', $id );
            } );
        }

        private function is_of_network( $hook ): bool
        {
            global $wp_filter;

            $folders = array( WPMU_PLUGIN_DIR . '/' );

            foreach ( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) as $plugin ) {
                $folders[] = WP_PLUGIN_DIR . '/' . ( strpos( $plugin, '/' ) ? dirname( $plugin ) . '/' : $plugin );
            }

            foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
                foreach ( $callbacks as $callback ) {
                    $file = wp_normalize_path( (string) ( new \ReflectionFunction( \Closure::fromCallable( $callback['function'] ) ) )->getFileName() );

                    if ( empty( array_filter( $folders, function ( $folder ) use ( $file ) {
                        return strpos( $file, wp_normalize_path( $folder ) ) === 0 || strpos( $file, wp_normalize_path( (string) realpath( $folder ) ) . '/' ) === 0;
                    } ) ) ) {
                        return false;
                    }
                }
            }

            return true;
        }

        private function time_of( $date ): int
        {
            return empty( $date ) ? 0 : max( 0, (int) strtotime( $date . ' UTC' ) );
        }

        private function decide_by_people( array $links, array $unread ): array
        {
            $in    = implode( ',', array_keys( $links ) );
            $lists = array(
                'recipients' => $this->read( 'SELECT `thread_id`, `user_id`, 0 AS `wrote` FROM `' . bm_get_table( 'recipients' ) . "` WHERE `thread_id` IN ({$in})" ),
                'writers'    => $this->read( 'SELECT `thread_id`, `sender_id` AS `user_id`, FLOOR( MAX( `created_at` ) / 10000 ) AS `wrote`, FLOOR( MIN( `created_at` ) / 10000 ) AS `first` FROM `' . bm_get_table( 'messages' ) . "` WHERE `thread_id` IN ({$in}) AND `sender_id` != 0 GROUP BY `thread_id`, `sender_id`" ),
            );

            $written = $this->with_messages( array_keys( $links ) );

            if ( null === $lists['recipients'] || null === $lists['writers'] || null === $written ) {
                return array();
            }

            $begun  = array();
            $people = array();
            $sites  = array( 'room' => array(), 'space' => array() );
            $ids    = $sites;
            $unsure = $sites;

            foreach ( $lists as $list => $rows ) {
                foreach ( $rows as $row ) {
                    $links[ (int) $row->thread_id ][ $list ][ (int) $row->user_id ] = (int) $row->wrote;
                    $people[ (int) $row->user_id ]                                  = (int) $row->user_id;

                    if ( isset( $row->first ) ) {
                        $begun[ (int) $row->thread_id ] = min( $begun[ (int) $row->thread_id ] ?? PHP_INT_MAX, (int) $row->first );
                    }
                }
            }

            foreach ( $links as $link ) {
                $table = $link['kind'] === 'room' ? 'room' : 'space';

                $ids[ $table ][ $link['id'] ] = $link['id'];
                $sites[ $table ]             += $link['candidates'];
            }

            $everywhere = $this->people_of_every_site( $people );
            $roles      = $this->roles_of( $people );

            if ( null === $everywhere || null === $roles ) {
                return array();
            }

            $settings = $this->settings_of_rooms( array_keys( $sites['room'] ), $ids['room'], $unsure['room'] );
            $members  = $this->members_of_spaces( array_keys( $sites['space'] ), $ids['space'], $people, $unsure['space'] );
            $decided  = array();

            foreach ( $links as $thread_id => $link ) {
                $is_room    = $link['kind'] === 'room';
                $candidates = $link['candidates'];
                $recipients = array_diff_key( $link['recipients'] ?? array(), array_flip( $everywhere ) );
                $writers    = array_diff_key( $link['writers'] ?? array(), array_flip( $everywhere ) );
                $in_it      = array();

                if ( array_intersect_key( $unsure[ $is_room ? 'room' : 'space' ], $candidates ) ) {
                    continue;
                }

                foreach ( $candidates as $site => $candidate ) {
                    $candidate->is_first = $this->is_before( $candidate->since, $begun[ $thread_id ] ?? 0 );
                    $candidate->is_named = $this->is_same_name( $link['subject'], $candidate->title ) && ( $is_room || $candidate->is_first );
                    $candidate->room     = $settings[ $site ][ $link['id'] ] ?? array();
                    $candidate->is_open  = $is_room && in_array( $candidate->room['access_mode'] ?? '', array( 'members', 'everyone' ), true );
                }

                foreach ( $writers + $recipients as $user_id => $wrote ) {
                    if ( array_intersect_key( $unread[ $link['kind'] ] ?? array(), $roles[ $user_id ] ?? array() ) ) {
                        continue 2;
                    }

                    $in_it[ $user_id ] = $is_room
                        ? $this->person_of_room( $user_id, $wrote, $candidates, $roles[ $user_id ] ?? null )
                        : $this->person_of_space( $user_id, $wrote, $candidates, $roles[ $user_id ] ?? null, $members[ $link['id'] ][ $user_id ] ?? array() );
                }

                $link['has_messages'] = isset( $written[ $thread_id ] );

                $decided[ $thread_id ] = $this->decide_one( $thread_id, $link, $candidates, $in_it, array_keys( $recipients ) );
            }

            return $decided;
        }

        private function person_of_space( $user_id, $wrote, array $candidates, $roles, array $member_since )
        {
            $person = $this->person( $wrote, $roles, $candidates );

            foreach ( $candidates as $site => $candidate ) {
                $since = $user_id > 0 && $candidate->made_by === $user_id ? $candidate->since : $member_since[ $site ] ?? null;

                if ( null !== $since ) {
                    $person->in[ $site ] = $site;
                }

                if ( $this->could_write( $candidate, $wrote ) ) {
                    $person->at[ $site ] = null !== $since && $this->is_before( $since, $wrote ) ? 0 : 1;
                }
            }

            return $person;
        }

        private function person_of_room( $user_id, $wrote, array $candidates, $roles )
        {
            if ( $user_id < 0 && ! empty( $roles ) && ! $this->is_before( reset( $roles ), $wrote ) ) {
                $roles = null;
            }

            $person = $this->person( $wrote, $roles, $candidates );
            $all    = $user_id < 0 ? array() : array_merge( array(), ...array_values( (array) $roles ) );

            if ( $user_id < 0 ) {
                $person->at_none = null === $roles ? 0 : self::NEVER * $person->at_none;
            }

            foreach ( $candidates as $site => $candidate ) {
                if ( ! $this->could_write( $candidate, $wrote ) ) {
                    continue;
                }

                if ( $user_id < 0 ) {
                    if ( null === $roles || isset( $roles[ $site ] ) ) {
                        $person->at[ $site ] = 0;
                    }

                    continue;
                }

                $takes = ( isset( $roles[ $site ] ) && $this->takes_role( $candidate, $roles[ $site ] ) )
                    || ! empty( array_intersect( (array) ( $candidate->room['auto_add'] ?? array() ), $all ) );

                $person->at[ $site ] = $takes ? 0 : 1;

                if ( $candidate->is_open ) {
                    $person->open[ $site ] = $site;
                }
            }

            return $person;
        }

        private function person( $wrote, $roles, array $candidates )
        {
            return (object) array(
                'wrote'   => (int) $wrote,
                'at'      => array(),
                'at_none' => null === $roles || array_intersect_key( $roles, $candidates ) ? 1 : 0,
                'in'      => array(),
                'open'    => array(),
                'roles'   => (array) $roles,
                'exists'  => null !== $roles,
            );
        }

        private function could_write( $candidate, $wrote ): bool
        {
            if ( $candidate->is_never ) {
                return false;
            }

            return $wrote <= 0 || ( $this->is_before( $candidate->since, $wrote ) && ( empty( $candidate->until ) || $this->is_before( $wrote, $candidate->until ) ) );
        }

        private function is_before( $one, $other ): bool
        {
            return (int) $one <= 0 || (int) $other <= 0 || (int) $one <= (int) $other + DAY_IN_SECONDS;
        }

        private function takes_role( $candidate, array $roles ): bool
        {
            $room   = $candidate->room;
            $listed = array_merge( (array) ( $room['can_join'] ?? array() ), (array) ( $room['can_reply'] ?? array() ) );
            $mode   = $room['access_mode'] ?? '';

            if ( $candidate->is_open || 'invite' === $mode || empty( $listed ) || in_array( 'administrator', $roles, true ) ) {
                return true;
            }

            $has = ! empty( array_intersect( $roles, $listed ) );

            return ( $room['roles_mode'] ?? '' ) === 'restrict' ? ! $has : $has;
        }

        private function decide_one( $thread_id, array $link, array $candidates, array $people, array $recipients ): array
        {
            $given   = $link['given_to'] ?? 0;
            $is_room = $link['kind'] === 'room';
            $used    = $this->used_by( $candidates, $people, $is_room );
            $lists   = $this->in_lists_of( $candidates, array_intersect_key( $people, array_flip( $recipients ) ), $used, $is_room );
            $live    = array_filter( $candidates, function ( $candidate ) {
                return ! $candidate->is_dead;
            } );

            $owner = self::NOBODYS;

            foreach ( array( array_intersect_key( $live, $used ), isset( $used[ self::NOBODYS ] ) ? array() : array_intersect_key( $live, $lists ), array_intersect_key( $candidates, $used ) ) as $sites ) {
                if ( ! empty( $sites ) ) {
                    $owner = (int) key( $sites );
                    break;
                }
            }

            $to    = $given === 0 && $owner > 0 && $link['has_messages'] ? $this->doubtful_go_to( $thread_id, $link, $owner ) : '';
            $doubt = '' !== $to && $this->is_doubtful( $owner, $used, $candidates, $people, $recipients, $is_room, 'strict' === $to ) ? $owner : 0;

            $shared = array_filter( array_intersect_key( $candidates, $used + $lists ), function ( $candidate ) {
                return ! $candidate->is_off;
            } );

            if ( $doubt > 0 && 'likeliest' !== $to ) {
                $is_new = $this->loses_somebody( $owner, $shared, $people, $recipients, $is_room )
                    ? true : $this->has_new_readers( $thread_id, $link, $owner, $candidates[ $owner ] );

                if ( null === $is_new ) {
                    return array();
                }

                $owner = $is_new ? self::NOBODYS : $owner;
            }

            $owner = $given > 0 ? $given : $this->filter_owner( $thread_id, $link, $owner, $candidates, $doubt );
            $steps = array( 'owner' => $owner );

            if ( $doubt > 0 ) {
                $steps['doubt'] = $doubt;
            }

            if ( $doubt > 0 || count( $candidates ) > 1 ) {
                $steps['others'] = array_values( array_diff( array_keys( $candidates ), array( $owner ) ) );
            }

            if ( $owner <= 0 ) {
                return $steps;
            }

            $theirs = array_diff_key( $shared, array( $owner => 1 ) );
            $out    = $this->put_out( $owner, $shared, $people, $recipients, $is_room );

            if ( ! empty( $out ) ) {
                $steps['out'] = $out;
            }

            if ( ! empty( $theirs ) ) {
                $steps[ $is_room ? 'people_only' : 'sync' ] = true;
            }

            if ( $given > 0 ) {
                $steps['given'] = true;
                $steps         += $is_room ? array() : array( 'sync' => true );
            }

            if ( ! $candidates[ $owner ]->is_named && ! empty( $this->named( $candidates ) ) ) {
                $steps['subject'] = $this->plain( $candidates[ $owner ]->title );
            }

            return $steps;
        }

        private function used_by( array $candidates, array $people, bool $is_room ): array
        {
            $writers = array_filter( $people, function ( $person ) {
                return $person->wrote > 0;
            } );
            $is_written = ! empty( $writers );
            $writers    = $is_written ? $writers : $people;
            $named      = $this->named( $candidates );
            $scores     = array();

            foreach ( $candidates as $site => $candidate ) {
                $roles = 0;
                $ways  = 0;

                foreach ( $people as $person ) {
                    $ways  += 0 === ( $person->at[ $site ] ?? 1 ) ? 1 : 0;
                    $roles += isset( $person->roles[ $site ] ) || isset( $person->open[ $site ] ) ? 1 : 0;
                }

                $unnamed = empty( $named ) || ( ! $is_room && ! $candidate->is_named ) ? 1 : 0;
                $events  = $this->events( $writers, $site ) + $this->is_switched_off( $candidate ) + $unnamed;

                $scores[ $site ] = array( $events, $candidate->is_off ? 3 : (int) ( $candidate->is_dead || 0 === $ways ), $unnamed, -1 * $ways, -1 * $roles );
            }

            $scores[ self::NOBODYS ] = array( 1 + $this->events( $writers, self::NOBODYS ) + ( empty( $named ) || ( $is_room && $is_written ) ? 0 : 1 ), 1, 0, 0, 0 );

            $used = array();
            $site = (int) array_search( min( $scores ), $scores, true );
            $left = array_fill_keys( array_keys( $people ), self::NEVER );

            while ( 0 !== $site ) {
                $used[ $site ] = $site;
                $best          = array( 0, 0 );

                foreach ( $left as $user_id => $events ) {
                    $left[ $user_id ] = min( $events, $this->event( $people[ $user_id ], $site ) );
                }

                $site = 0;

                foreach ( array_diff_key( $candidates, $used ) as $other => $candidate ) {
                    $gain = $this->gain( $other, $candidates, $used, $left, $people, $writers, $is_room );

                    if ( $gain[0] > 0 && $gain > $best ) {
                        $best = $gain;
                        $site = $other;
                    }
                }
            }

            $left_by = array();

            foreach ( count( $used ) > 1 ? $used : array() as $site ) {
                $others = array_diff_key( $used, array( $site => 1 ) );
                $left   = array();

                foreach ( $people as $user_id => $person ) {
                    $events = $left_by[ $user_id ] ?? ( $left_by[ $user_id ] = $this->two_fewest( $person, $used ) );

                    $left[ $user_id ] = $events[ $events[2] === $site ? 1 : 0 ];
                }

                if ( ! empty( $others ) && $this->gain( $site, $candidates, $others, $left, $people, $writers, $is_room )[0] <= 0 ) {
                    unset( $used[ $site ] );
                    $left_by = array();
                }
            }

            return $used;
        }

        private function two_fewest( $person, array $sites ): array
        {
            $events = array();

            foreach ( $sites as $site ) {
                $events[ $site ] = $this->event( $person, $site );
            }

            asort( $events );

            return array( (int) reset( $events ), count( $events ) > 1 ? (int) next( $events ) : self::NEVER, (int) array_key_first( $events ) );
        }

        private function gain( $site, array $candidates, array $others, array $left, array $people, array $writers, bool $is_room ): array
        {
            $gain  = self::NOBODYS === $site ? -1 : -1 * $this->is_switched_off( $candidates[ $site ] );
            $by    = array();
            $could = false;

            foreach ( $left as $user_id => $events ) {
                $event = self::NOBODYS === $site ? $people[ $user_id ]->at_none : $people[ $user_id ]->at[ $site ] ?? self::NEVER;

                if ( $event < $events ) {
                    $by[]  = $user_id;
                    $gain += isset( $writers[ $user_id ] ) ? $events - $event : 0;
                }

                $could = $could || ( $event <= $events && isset( $writers[ $user_id ] ) );
            }

            if ( $is_room && count( $by ) === 1 && $by[0] > 0 ) {
                $gain--;
            }

            $gain -= (int) floor( count( $writers ) / self::ONE_MOVED );

            if ( ! $is_room && $could && count( $writers ) > count( $others ) && isset( $candidates[ $site ] ) && $candidates[ $site ]->is_named && empty( $this->named( array_intersect_key( $candidates, $others ) ) ) ) {
                $gain++;
            }

            return array( $gain, count( $by ) );
        }

        private function events( array $people, $site ): int
        {
            $events = 0;

            foreach ( $people as $person ) {
                $events += $this->event( $person, $site );
            }

            return $events;
        }

        private function event( $person, $site ): int
        {
            return self::NOBODYS === $site ? $person->at_none : $person->at[ $site ] ?? self::NEVER;
        }

        private function is_doubtful( int $owner, array $used, array $candidates, array $people, array $recipients, bool $is_room, bool $is_strict ): bool
        {
            $elsewhere = array_filter( $people, function ( $person ) {
                return $person->wrote > 0 && $person->exists && 0 === $person->at_none;
            } );

            if ( isset( $used[ self::NOBODYS ] ) || $this->have_moved( $used, $people ) || ( $is_strict && ( count( $candidates ) > 1 || ! empty( $elsewhere ) ) ) ) {
                return true;
            }

            $recipients = array_flip( $recipients );
            $others     = array_diff_key( $candidates, array( $owner => 1 ) );

            return $this->fewest_events( $others, $this->used_by( $others, $people, $is_room ), $candidates, $people, $recipients, $is_room )
                <= $this->fewest_events( $candidates, $used, $candidates, $people, $recipients, $is_room );
        }

        private function have_moved( array $used, array $people ): bool
        {
            $writers = array_filter( $people, function ( $person ) {
                return $person->wrote > 0;
            } );
            $moved   = array_filter( $writers, function ( $person ) use ( $used ) {
                return in_array( 0, $person->at, true ) && $this->two_fewest( $person, $used )[0] > 0;
            } );

            return count( $writers ) >= self::ONE_MOVED && 5 * count( $moved ) > count( $writers );
        }

        private function fewest_events( array $sites, array $used, array $candidates, array $people, array $recipients, bool $is_room ): int
        {
            $writers = array_filter( $people, function ( $person ) {
                return $person->wrote > 0;
            } );
            $readers = array_intersect_key( $people, $recipients );
            $wrote   = array();
            $listed  = array();

            foreach ( array_merge( array_keys( $sites ), array( self::NOBODYS ) ) as $site ) {
                $off = self::NOBODYS === $site ? 1 : $this->is_switched_off( $candidates[ $site ] );

                $wrote[ $site ]  = $off + $this->events( $writers, $site );
                $listed[ $site ] = $off;

                foreach ( $readers as $person ) {
                    $listed[ $site ] += $this->event_of_reader( $person, $site, $candidates, $is_room );
                }
            }

            asort( $wrote );
            asort( $listed );

            $histories   = array_chunk( array_slice( array_keys( empty( $writers ) ? $listed : $wrote ), 0, 3 ), 1 );
            $histories[] = array_values( $used );
            $fewest      = PHP_INT_MAX;

            foreach ( $histories as $used ) {
                $histories[] = array_merge( $used, array( self::NOBODYS ) );
            }

            foreach ( $histories as $used ) {
                $used  = array_combine( $used, $used );
                $lists = array( $used );

                if ( $is_room ) {
                    $lists[] = $used + $this->in_lists_of( $sites, $readers, $used, true );
                } else {
                    foreach ( array_slice( array_keys( $listed ), 0, 3 ) as $site ) {
                        $lists[] = array( $site => $site );
                    }
                }

                foreach ( $lists as $list ) {
                    $fewest = min( $fewest, $this->events_of( $used, $list, $sites, $candidates, $people, $readers, $is_room ) );
                }
            }

            return $fewest;
        }

        private function events_of( array $used, array $list, array $had, array $candidates, array $people, array $readers, bool $is_room ): int
        {
            $sites  = $used + $list;
            $named  = $this->named( $candidates );
            $alone  = array();
            $events = 0;

            foreach ( $sites as $site ) {
                $events += self::NOBODYS === $site ? 1 : $this->is_switched_off( $candidates[ $site ] );
            }

            if ( ! isset( $used[ self::NOBODYS ] ) && ! in_array( true, array_column( array_intersect_key( $candidates, $used ), 'is_first' ), true ) ) {
                $events += self::NEVER;
            }

            if ( empty( $named ) ) {
                $events += isset( $sites[ self::NOBODYS ] ) ? 0 : 1;
            } elseif ( ! $is_room && empty( array_intersect_key( $named, $used ) ) ) {
                $events += (int) empty( array_filter( array_intersect_key( $named, $had ), function ( $candidate ) {
                    return ! $this->is_switched_off( $candidate );
                } ) );
            }

            foreach ( $people as $user_id => $person ) {
                $wrote = $person->wrote > 0 ? self::NEVER : 0;
                $reads = isset( $readers[ $user_id ] ) ? self::NEVER : 0;

                foreach ( $wrote > 0 ? $used : array() as $site ) {
                    $wrote = min( $wrote, $this->event( $person, $site ) );
                }

                foreach ( $reads > 0 ? $list : array() as $site ) {
                    $reads = min( $reads, $this->event_of_reader( $person, $site, $candidates, $is_room ) );
                }

                $events += max( $wrote, $reads );

                $by = $is_room && count( $sites ) > 1 ? array_filter( $sites, function ( $site ) use ( $person ) {
                    return 0 === $this->event( $person, $site );
                } ) : array();

                if ( count( $by ) === 1 ) {
                    $alone[ reset( $by ) ][] = $user_id;
                }
            }

            foreach ( $alone as $site => $by ) {
                $events += self::NOBODYS !== $site && count( $by ) === 1 && $by[0] > 0 ? 1 : 0;
            }

            return $events;
        }

        private function event_of_reader( $person, $site, array $candidates, bool $is_room ): int
        {
            if ( $is_room || self::NOBODYS === $site ) {
                return $this->event( $person, $site );
            }

            return $candidates[ $site ]->is_never ? self::NEVER : (int) ! isset( $person->in[ $site ] );
        }

        private function not_by( array $people, $site ): array
        {
            return array_filter( $people, function ( $person ) use ( $site ) {
                return 0 !== $this->event( $person, $site );
            } );
        }

        private function is_switched_off( $candidate ): int
        {
            return $candidate->is_off || $candidate->until > 0 ? 1 : 0;
        }

        private function named( array $candidates ): array
        {
            return array_filter( $candidates, function ( $candidate ) {
                return $candidate->is_named;
            } );
        }

        private function in_lists_of( array $candidates, array $people, array $used, bool $is_room ): array
        {
            $sites = array_diff_key( array_combine( array_keys( $candidates ), array_keys( $candidates ) ), $used );

            if ( $is_room ) {
                foreach ( array_intersect_key( $candidates, $used ) as $site => $candidate ) {
                    $people = $this->not_by( $people, $site );
                }
            }

            $theirs = count( array_filter( $people, function ( $person ) use ( $used ) {
                return ! empty( array_intersect_key( $person->in, $used ) );
            } ) );

            return array_filter( $sites, function ( $site ) use ( $candidates, $people, $is_room, $theirs ) {
                if ( $candidates[ $site ]->is_off || $candidates[ $site ]->is_never ) {
                    return false;
                }

                $own = count( array_filter( $people, function ( $person ) use ( $site, $is_room ) {
                    return $is_room ? 0 === $this->event( $person, $site ) : isset( $person->in[ $site ] );
                } ) );

                return $own >= ( $is_room ? 2 : max( 1, $theirs ) );
            } );
        }

        private function put_out( int $owner, array $shared, array $people, array $recipients, bool $is_room ): array
        {
            $theirs = array_diff_key( $shared, array( $owner => 1 ) );

            return array_values( array_filter( $recipients, function ( $user_id ) use ( $people, $owner, $is_room, $theirs ) {
                return $this->is_out( $people[ $user_id ], $owner, $theirs, $is_room );
            } ) );
        }

        private function loses_somebody( int $owner, array $shared, array $people, array $recipients, bool $is_room ): bool
        {
            return ! empty( array_filter( $recipients, function ( $user_id ) use ( $people, $owner, $is_room ) {
                return $is_room ? $user_id < 0 && ! isset( $people[ $user_id ]->roles[ $owner ] )
                    : $people[ $user_id ]->exists && ! isset( $people[ $user_id ]->in[ $owner ] );
            } ) ) || ! empty( $this->put_out( $owner, $shared, $people, $recipients, $is_room ) );
        }

        private function is_out( $person, $owner, array $theirs, bool $is_room ): bool
        {
            if ( $is_room ) {
                return ! isset( $person->roles[ $owner ] ) && ! isset( $person->open[ $owner ] ) && 0 !== $this->event( $person, $owner )
                    && ! empty( array_intersect_key( $theirs, array_filter( $person->at, function ( $events ) {
                        return 0 === $events;
                    } ) ) );
            }

            if ( isset( $person->in[ $owner ] ) ) {
                return false;
            }

            return ! empty( array_intersect_key( $person->in, $theirs ) ) || ( ! isset( $person->roles[ $owner ] ) && ! empty( array_intersect_key( $person->roles, $theirs ) ) );
        }

        private function doubtful_go_to( $thread_id, array $link, int $site ): string
        {
            $to = apply_filters( 'better_messages_network_doubtful_conversation', 'participants', (int) $thread_id, $site, $link['kind'], $link['id'] );

            return in_array( $to, array( 'likeliest', 'strict' ), true ) ? $to : 'participants';
        }

        private function has_new_readers( $thread_id, array $link, int $site, $candidate )
        {
            global $wpdb;

            $prefix = $wpdb->get_blog_prefix( $site );
            $is_out = 'NOT IN ( SELECT `user_id` FROM `' . bm_get_table( 'recipients' ) . '` WHERE `thread_id` = ' . (int) $thread_id . ' )';

            if ( $candidate->is_public ) {
                return true;
            }

            if ( 'room' !== $link['kind'] ) {
                $rows = $this->read( "SELECT `user_id` FROM `{$prefix}fcom_space_user` WHERE `space_id` = " . (int) $link['id'] . " AND `user_id` {$is_out} LIMIT 1" );

                if ( empty( $rows ) && null !== $rows && $candidate->made_by > 0 ) {
                    $rows = $this->read( "SELECT `ID` FROM `{$wpdb->users}` WHERE `ID` = " . (int) $candidate->made_by . " AND `ID` {$is_out}" );
                }

                if ( empty( $rows ) && null !== $rows ) {
                    $rows = $this->read( "SELECT `object_id` FROM `{$prefix}fcom_meta` WHERE `object_type` = 'user' AND `meta_key` = '_user_community_roles' AND ( `value` LIKE '%\"admin\"%' OR `value` LIKE '%\"moderator\"%' ) AND `object_id` {$is_out} LIMIT 1" );
                }

                return null === $rows ? null : ! empty( $rows );
            }

            $failed = Better_Messages()->functions->failed_reads();
            $room   = $this->run( $site, function () use ( $link ) {
                return Better_Messages()->chats->get_chat_settings( $link['id'] ) + array( 'is_ephemeral' => Better_Messages()->chats->is_ephemeral_chat( $link['id'] ) );
            } );

            if ( Better_Messages()->functions->failed_reads() > $failed ) {
                return null;
            }

            $roles = array_merge( (array) $room['can_join'], (array) $room['can_reply'] );

            if ( '1' !== $room['only_joined_can_read'] && ! $room['is_ephemeral'] ) {
                return true;
            }

            if ( $candidate->is_open || ( '1' === $room['allow_guests'] && in_array( 'bm-guest', $roles, true ) ) ) {
                return true;
            }

            $added = array_map( 'esc_sql', (array) $room['auto_add'] );
            $rows  = empty( $added ) ? array() : $this->read( 'SELECT `user_id` FROM `' . bm_get_table( 'roles' ) . "` WHERE `role` IN ('" . implode( "','", $added ) . "') AND `user_id` {$is_out} LIMIT 1" );

            $has_role = array_map( function ( $role ) use ( $wpdb ) {
                return $wpdb->prepare( '`meta_value` LIKE %s', '%"' . $wpdb->esc_like( $role ) . '"%' );
            }, array_diff( array_unique( $roles ), array( 'administrator', 'bm-guest' ) ) );

            if ( empty( $rows ) && null !== $rows && ! empty( $has_role ) ) {
                $rows = $this->read( "SELECT `user_id` FROM `{$wpdb->usermeta}` WHERE `meta_key` = '" . esc_sql( $prefix . 'capabilities' ) . "' AND ( " . implode( ' OR ', $has_role ) . " ) AND `user_id` {$is_out} LIMIT 1" );
            }

            return null === $rows ? null : ! empty( $rows );
        }

        private function filter_owner( $thread_id, array $link, int $owner, array $candidates, int $doubt = 0 ): int
        {
            $chosen = (int) apply_filters( 'better_messages_network_conversation_site', $owner, (int) $thread_id, array_keys( $candidates ), $link['kind'], $link['id'], $doubt );

            return isset( $candidates[ $chosen ] ) || self::NOBODYS === $chosen ? $chosen : $owner;
        }

        private function people_of_every_site( array $people )
        {
            global $wpdb;

            $logins = array_map( 'esc_sql', array_map( 'strval', (array) get_super_admins() ) );
            $guests = $this->ids_of_guests( $people );
            $admins = empty( $logins ) ? array() : $this->read( "SELECT `ID` AS `id` FROM `{$wpdb->users}` WHERE `user_login` IN ('" . implode( "','", $logins ) . "')" );
            $bots   = empty( $guests ) ? array() : $this->read( 'SELECT -1 * `id` AS `id` FROM `' . bm_get_table( 'guests' ) . '` WHERE `bot_id` > 0 AND `id` IN (' . implode( ',', $guests ) . ')' );

            return null === $admins || null === $bots ? null : array_map( 'intval', array_merge( array_column( $admins, 'id' ), array_column( $bots, 'id' ) ) );
        }

        private function ids_of_guests( array $people ): array
        {
            return array_map( 'abs', array_filter( $people, function ( $user_id ) {
                return $user_id < 0;
            } ) );
        }

        private function roles_of( array $people )
        {
            global $wpdb;

            $roles = array();
            $keys  = '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '(?:(\d+)_)?capabilities$/';

            foreach ( array_chunk( array_filter( $people, function ( $user_id ) {
                return $user_id > 0;
            } ), 1000 ) as $chunk ) {
                $rows = $this->read( $wpdb->prepare( "SELECT `users`.`ID` AS `user_id`, `roles`.`meta_key`, `roles`.`meta_value` FROM `{$wpdb->users}` `users`
                    LEFT JOIN `{$wpdb->usermeta}` `roles` ON `roles`.`user_id` = `users`.`ID` AND `roles`.`meta_key` LIKE %s
                    WHERE `users`.`ID` IN (" . implode( ',', $chunk ) . ')', $wpdb->esc_like( $wpdb->base_prefix ) . '%capabilities' ) );

                if ( null === $rows ) {
                    return null;
                }

                foreach ( $rows as $row ) {
                    $roles += array( (int) $row->user_id => array() );

                    $has = preg_match( $keys, (string) $row->meta_key, $key ) ? maybe_unserialize( $row->meta_value ) : array();
                    $has = is_array( $has ) ? array_map( 'strval', array_keys( array_filter( $has ) ) ) : array();

                    if ( ! empty( $has ) ) {
                        $roles[ (int) $row->user_id ][ (int) ( $key[1] ?? 1 ) ] = $has;
                    }
                }
            }

            foreach ( array_chunk( $this->ids_of_guests( $people ), 1000 ) as $chunk ) {
                $rows = $this->read( 'SELECT `id`, `blog_id`, `created_at` FROM `' . bm_get_table( 'guests' ) . '` WHERE `id` IN (' . implode( ',', $chunk ) . ') AND `blog_id` > 0' );

                if ( null === $rows ) {
                    return null;
                }

                foreach ( $rows as $row ) {
                    $roles[ -1 * (int) $row->id ][ (int) $row->blog_id ] = $this->time_of( $row->created_at );
                }
            }

            return $roles;
        }

        private function settings_of_rooms( array $sites, array $ids, array &$unread ): array
        {
            $settings = array();

            if ( empty( $sites ) ) {
                return $settings;
            }

            $ids = implode( ',', $ids );

            foreach ( $this->read_sites( 'postmeta', $sites, function ( $table, $site ) use ( $ids ) {
                return "SELECT {$site} AS `site`, `post_id` AS `id`, CONVERT( `meta_value` USING utf8mb4 ) AS `settings` FROM `{$table}` WHERE `post_id` IN ({$ids}) AND `meta_key` = 'bpbm-chat-settings'";
            }, $unread ) as $row ) {
                $of_room = maybe_unserialize( $row->settings );

                $settings[ (int) $row->site ][ (int) $row->id ] = is_array( $of_room ) ? $of_room : array();
            }

            return $settings;
        }

        private function members_of_spaces( array $sites, array $ids, array $people, array &$unread ): array
        {
            $members = array();
            $ids     = implode( ',', $ids );

            foreach ( empty( $sites ) ? array() : array_chunk( array_filter( $people, function ( $user_id ) {
                return $user_id > 0;
            } ), 500 ) as $chunk ) {
                $in = implode( ',', $chunk );

                foreach ( $this->read_sites( 'fcom_space_user', $sites, function ( $table, $site ) use ( $ids, $in ) {
                    return "SELECT {$site} AS `site`, `space_id` AS `id`, `user_id`, `created_at` FROM `{$table}` WHERE `space_id` IN ({$ids}) AND `status` = 'active' AND `user_id` IN ({$in})";
                }, $unread ) as $row ) {
                    $members[ (int) $row->id ][ (int) $row->user_id ][ (int) $row->site ] = $this->time_of( $row->created_at );
                }
            }

            return $members;
        }

        private function read( $sql )
        {
            global $wpdb;

            $failed = Better_Messages()->functions->failed_reads();
            $quiet  = $wpdb->suppress_errors( true );
            $rows   = $wpdb->get_results( $sql );
            $wrong  = '' !== (string) $wpdb->last_error || ! is_array( $rows );

            $wpdb->suppress_errors( $quiet );

            if ( $wrong && isset( $GLOBALS['EZSQL_ERROR'] ) ) {
                $GLOBALS['EZSQL_ERROR'] = array_slice( (array) $GLOBALS['EZSQL_ERROR'], 0, $failed );
            }

            return $wrong ? null : $rows;
        }

        private function read_sites( $name, array $sites, callable $select, array &$unread ): array
        {
            global $wpdb;

            $tables  = $this->tables( $name, $sites );
            $selects = array();
            $rows    = array();

            foreach ( $sites as $site ) {
                if ( ! isset( $tables[ $site ] ) ) {
                    continue;
                }

                if ( false === $tables[ $site ] ) {
                    $unread[ $site ] = true;
                } else {
                    $selects[ $site ] = $select( $tables[ $site ], (int) $site );
                }
            }

            foreach ( array_chunk( $selects, method_exists( $wpdb, 'add_database' ) ? 1 : 50, true ) as $some ) {
                $found = $this->read( implode( ' UNION ALL ', $some ) );

                foreach ( null === $found ? $some : array() as $site => $one ) {
                    $of_site = $this->read( $one );

                    if ( null === $of_site ) {
                        $unread[ $site ]                = true;
                        $this->tables[ $name ][ $site ] = false;
                    } else {
                        $rows[] = $of_site;
                    }
                }

                $rows[] = (array) $found;
            }

            return array_merge( array(), ...$rows );
        }

        private function tables( $name, array $sites ): array
        {
            global $wpdb;

            if ( isset( $this->tables[ $name ] ) ) {
                return $this->tables[ $name ];
            }

            $tables = array();
            $listed = array();
            $asked  = $wpdb->esc_like( $wpdb->base_prefix ) . '%' . $wpdb->esc_like( $name );

            if ( ! method_exists( $wpdb, 'add_database' ) ) {
                $rows = $this->read( $wpdb->prepare( 'SHOW TABLES LIKE %s', $asked ) );

                foreach ( (array) $rows as $row ) {
                    $listed[ strtolower( (string) current( (array) $row ) ) ] = true;
                }
            }

            foreach ( array_keys( (array) $this->sites() ) as $site ) {
                $table = $wpdb->get_blog_prefix( $site ) . $name;

                if ( method_exists( $wpdb, 'add_database' ) ) {
                    $rows   = $this->read( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
                    $listed = empty( $rows ) ? array() : array( strtolower( $table ) => true );
                }

                if ( null === $rows || isset( $listed[ strtolower( $table ) ] ) ) {
                    $tables[ $site ] = null === $rows ? false : $table;
                }
            }

            return $this->tables[ $name ] = $tables;
        }

        private function write( array $threads, array $decided, array &$waiting, array &$tell )
        {
            global $wpdb;

            $links = $this->links_of( $threads );
            $plain = array();

            foreach ( (array) $links as $thread_id => $link ) {
                try {
                    if ( $link['kind'] === '' || ( $link['site'] !== 0 && null === $link['steps'] ) ) {
                        wp_cache_delete( $thread_id, 'bm_thread_meta' );
                        unset( $waiting[ $thread_id ] );
                        continue;
                    }

                    $steps = isset( $link['steps']['owner'] ) ? $link['steps'] : $decided[ $thread_id ] ?? array();

                    if ( $link['site'] === 0 ) {
                        if ( ! isset( $steps['owner'] ) ) {
                            continue;
                        }

                        if ( null === $link['steps'] && empty( array_diff_key( $steps, array( 'owner' => 1, 'others' => 1, 'doubt' => 1 ) ) ) ) {
                            $plain[ $thread_id ] = $steps;
                            continue;
                        }

                        $steps['sync'] = ! empty( $steps['sync'] ) || ( ! empty( $link['steps']['waited'] ) && $steps['owner'] > 0 );

                        if ( ! $this->keep( $thread_id, self::STEPS, $steps ) || ! $this->take_steps( $thread_id, $steps ) ) {
                            continue;
                        }
                    }

                    unset( $waiting[ $thread_id ] );

                    if ( (int) ( $steps['at'] ?? 0 ) > time() - MINUTE_IN_SECONDS ) {
                        continue;
                    }

                    $steps['at']    = time();
                    $steps['tries'] = (int) ( $steps['tries'] ?? 0 ) + 1;

                    if ( ! isset( $steps['owner'] ) || $steps['tries'] > 3 ) {
                        Better_Messages()->functions->delete_thread_meta( $thread_id, self::STEPS );
                    } elseif ( $this->keep( $thread_id, self::STEPS, $steps ) ) {
                        $tell[ $thread_id ] = $steps;
                    }
                } catch ( \Throwable $e ) {
                    $this->log( $e->getMessage() );
                }
            }

            if ( empty( $plain ) ) {
                return;
            }

            $values = array();

            foreach ( $plain as $thread_id => $steps ) {
                $values[] = "( {$thread_id}, '" . self::THREAD_SITE . "', '" . (int) $steps['owner'] . "' )";

                if ( ! empty( $steps['others'] ) || ! empty( $steps['doubt'] ) ) {
                    $values[] = "( {$thread_id}, '" . self::RECORD . "', '" . esc_sql( serialize( $this->record_of( $steps ) ) ) . "' )";
                }
            }

            if ( false === $wpdb->query( 'INSERT INTO `' . bm_get_table( 'threadsmeta' ) . '` ( `bm_thread_id`, `meta_key`, `meta_value` ) VALUES ' . implode( ', ', $values ) ) ) {
                return;
            }

            foreach ( array_keys( $plain ) as $thread_id ) {
                wp_cache_delete( $thread_id, 'bm_thread_meta' );
                unset( $waiting[ $thread_id ] );
            }
        }

        public function give( $thread_id, $site )
        {
            $thread_id = (int) $thread_id;
            $site      = (int) $site;
            $had       = $this->thread_site( $thread_id );

            if ( ! $this->active || ! $this->is_linked( $thread_id ) ) {
                return new WP_Error( 'bm_not_linked', 'This is not the conversation of a space, a course or a chat room of a network.' );
            }

            $links  = $this->links_of( array( $thread_id ) );
            $sites  = $this->sites();
            $unread = array();

            if ( 0 === $had || empty( $links ) || null === $sites || null !== $links[ $thread_id ]['steps'] ) {
                return $this->busy();
            }

            $link  = $links[ $thread_id ];
            $found = $this->objects_of_sites( $links, $sites, $unread )[ $link['kind'] ][ $link['id'] ] ?? array();

            if ( empty( $found[ $site ]->is_room ) ) {
                return ! empty( $unread[ $link['kind'] ][ $site ] ) ? $this->busy()
                    : new WP_Error( 'bm_nothing_there', "Subsite {$site} has no {$link['kind']} {$link['id']}." );
            }

            if ( $had === $site ) {
                return true;
            }

            $links[ $thread_id ] = $link + array( 'subject' => $this->plain_subject( $thread_id, Better_Messages()->functions->get_thread( $thread_id )->subject ?? '' ), 'candidates' => $found, 'given_to' => $site );

            $steps = $this->decide_by_people( $links, $unread )[ $thread_id ] ?? array();
            $done  = empty( $steps ) ? $this->busy() : Better_Messages()->functions->with_lock( 'thread_sites_write', function () use ( $thread_id, $link, $site, $steps, $had ) {
                $new = $this->make_room( $link, $site );

                if ( is_wp_error( $new ) ) {
                    return $new;
                }

                $record = (array) Better_Messages()->functions->get_thread_meta( $thread_id, self::RECORD );
                $record = array( 'was' => $had, 'out' => array_values( array_unique( array_merge( $steps['out'] ?? array(), (array) ( $record['out'] ?? array() ) ) ) ) ) + $this->record_of( $steps );

                return $this->keep( $thread_id, self::RECORD, $record ) && $this->keep( $thread_id, self::STEPS, $steps )
                    && Better_Messages()->functions->delete_thread_meta( $thread_id, self::THREAD_SITE ) ? true : $this->busy();
            }, 10, true );

            if ( is_wp_error( $done ) ) {
                return $done;
            }

            $this->settle_threads( array( $thread_id ), $this->request_until() );

            return $this->thread_site( $thread_id ) === $site ? true : $this->busy();
        }

        private function make_room( array $link, int $site )
        {
            global $wpdb;

            return $this->run( $site, function () use ( $wpdb, $link, $site ) {
                $open  = array();
                $found = $this->own_threads_of( (string) array_search( $link['kind'], self::LINKS, true ), array( $link['id'] ), $open );

                if ( null === $found || ! empty( $open ) ) {
                    return $this->busy();
                }

                $new = (int) ( $found[ $link['id'] ] ?? 0 );

                if ( $new === 0 ) {
                    return true;
                }

                $with = $this->with_messages( array( $new ) );

                if ( null === $with ) {
                    return $this->busy();
                }

                if ( ! empty( $with ) ) {
                    return new WP_Error( 'bm_has_new_one', "The {$link['kind']} {$link['id']} of subsite {$site} has begun a new conversation since: {$new}.", array( 'thread_id' => $new ) );
                }

                Better_Messages()->functions->erase_thread( $new );
                Better_Messages()->chats->flush_chat_thread_id_cache();

                return true;
            } );
        }

        private function record_of( array $steps ): array
        {
            return array(
                'site'   => (int) $steps['owner'],
                'others' => array_map( 'intval', $steps['others'] ?? array() ),
                'out'    => array_map( 'intval', $steps['out'] ?? array() ),
                'at'     => time(),
            ) + ( empty( $steps['doubt'] ) ? array() : array( 'doubt' => (int) $steps['doubt'] ) );
        }

        private function keep( $thread_id, $meta_key, $value ): bool
        {
            return false !== Better_Messages()->functions->update_thread_meta( $thread_id, $meta_key, wp_slash( $value ) )
                || Better_Messages()->functions->get_thread_meta( $thread_id, $meta_key ) == $value;
        }

        private function take_steps( $thread_id, array $steps ): bool
        {
            global $wpdb;

            if ( ( ! empty( $steps['others'] ) || ! empty( $steps['out'] ) || ! empty( $steps['doubt'] ) ) && ! Better_Messages()->functions->get_thread_meta( $thread_id, self::RECORD ) && ! $this->keep( $thread_id, self::RECORD, $this->record_of( $steps ) ) ) {
                return false;
            }

            if ( ! empty( $steps['people_only'] ) && ! $this->keep( $thread_id, self::OWN_PEOPLE, '1' ) ) {
                return false;
            }

            foreach ( array_chunk( array_map( 'intval', $steps['out'] ?? array() ), 1000 ) as $out ) {
                if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM `' . bm_get_table( 'recipients' ) . '` WHERE `thread_id` = %d AND `user_id` IN (' . implode( ',', $out ) . ')', $thread_id ) ) ) {
                    return false;
                }
            }

            if ( isset( $steps['subject'] ) && false === $wpdb->update( bm_get_table( 'threads' ), array( 'subject' => $steps['subject'] ), array( 'id' => $thread_id ), array( '%s' ), array( '%d' ) ) ) {
                return false;
            }

            if ( ! $this->keep( $thread_id, self::THREAD_SITE, (string) $steps['owner'] ) ) {
                return false;
            }

            wp_cache_delete( 'thread_recipients_' . $thread_id, 'bp_messages' );
            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            return true;
        }

        private function tell( $thread_id, array $steps )
        {
            try {
                if ( ! empty( $steps['out'] ) || ! empty( $steps['given'] ) ) {
                    do_action( 'better_messages_thread_updated', $thread_id );
                    do_action( 'better_messages_info_changed', $thread_id );
                }

                if ( ! empty( $steps['out'] ) ) {
                    do_action( 'better_messages_participants_removed', $thread_id, $steps['out'] );
                }

                $done = empty( $steps['sync'] ) || $this->run( $steps['owner'], function () use ( $thread_id ) {
                    return wp_next_scheduled( 'better_messages_sync_space_members', array( $thread_id ) )
                        || wp_schedule_single_event( time(), 'better_messages_sync_space_members', array( $thread_id ) );
                } );

                if ( $done ) {
                    Better_Messages()->functions->delete_thread_meta( $thread_id, self::STEPS );
                }
            } catch ( \Throwable $e ) {
                $this->log( $e->getMessage() );
            }
        }

        private function plain_subject( $thread_id, $subject ): string
        {
            return $this->plain( Better_Messages()->encryption->open_subject( (string) $subject, $thread_id ) );
        }

        private function plain( $title ): string
        {
            return trim( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        }

        private function is_same_name( $one, $other ): bool
        {
            $names = array_map( function ( $title ) {
                $title = $this->plain( $title );
                $bare  = (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $title );

                return $bare === '' ? $title : $bare;
            }, array( $one, $other ) );

            return $names[0] !== '' && $names[0] === $names[1];
        }

        public function of_files( $message_id, callable $work )
        {
            return $this->active ? $this->run( $this->files_site( $message_id ), $work ) : $work();
        }

        public function message_meta( $message_id, $thread_id, $content, array $meta = array() )
        {
            return $this->of_files( $message_id, function () use ( $message_id, $thread_id, $content, $meta ) {
                $meta = apply_filters( 'better_messages_rest_message_meta', $meta, (int) $message_id, (int) $thread_id, $content );

                if ( $this->active && is_array( $meta ) && ! empty( $meta['files'] ) && is_array( $meta['files'] ) ) {
                    $meta['files'] = array_map( array( $this, 'name_site_of_file' ), $meta['files'] );
                }

                return $meta;
            } );
        }

        public function name_site_of_file( $file )
        {
            return $this->active && is_array( $file ) && ! empty( $file['id'] ) ? $file + array( 'site' => get_current_blog_id() ) : $file;
        }

        public function drop_unsure_files( $meta, $message_id )
        {
            if ( is_array( $meta ) && ! empty( $meta['files'] ) && $this->files_site( $message_id ) === 0 ) {
                unset( $meta['files'] );
            }

            return $meta;
        }

        public function address_of_recording( $message, $message_id )
        {
            if ( ! is_string( $message ) || (int) $message_id <= 0 || strpos( $message, '<div class="bpbm-voice-message"' ) === false ) {
                return $message;
            }

            $attachment_id = (int) Better_Messages()->functions->get_message_meta( $message_id, 'bpbm_voice_messages' );

            if ( $attachment_id <= 0 || $this->has_files_here( $message_id ) ) {
                return $message;
            }

            $url = $this->of_files( $message_id, function () use ( $attachment_id, $message_id ) {
                return $this->has_files_here( $message_id )
                    ? (string) apply_filters( 'better_messages_attachment_url', wp_get_attachment_url( $attachment_id ), $attachment_id, (int) $message_id, 0 )
                    : '';
            } );

            return (string) preg_replace_callback( '#(<div class="bpbm-voice-message" data-message=")[^"]*#', function ( $match ) use ( $url ) {
                return $match[1] . esc_url( $url );
            }, $message, 1 );
        }

        public function forget_storages( $site, $previous )
        {
            if ( (int) $site !== (int) $previous && Better_Messages()->storage ) {
                Better_Messages()->storage->reset_caches();
            }
        }

        public function files_added( $meta_id, $message_id, $meta_key )
        {
            if ( in_array( $meta_key, self::FILES, true ) && (int) Better_Messages()->functions->get_message_meta( $message_id, self::FILES_SITE ) <= 0 ) {
                Better_Messages()->functions->update_message_meta( $message_id, self::FILES_SITE, get_current_blog_id() );
            }

            unset( $this->files_sites[ (int) $message_id ] );
        }

        public function files_site( $message_id ): int
        {
            $message_id = (int) $message_id;

            if ( ! $this->active || $message_id <= 0 ) {
                return 0;
            }

            if ( isset( $this->files_sites[ $message_id ] ) ) {
                return $this->files_sites[ $message_id ];
            }

            $kept = (int) Better_Messages()->functions->get_message_meta( $message_id, self::FILES_SITE );

            if ( $kept > 0 ) {
                $site = get_site( $kept ) ? $kept : 0;
            } elseif ( empty( $this->files_of( $message_id ) ) ) {
                $site = 0;
            } else {
                $failed = Better_Messages()->functions->failed_reads();
                $unread = array();
                $site   = $kept === self::NOBODYS ? $this->files_site_among( $message_id, array( get_current_blog_id() ) ) : $this->find_files_site( $message_id, $unread );
                $found  = $site > 0 ? $site : self::NOBODYS;

                if ( $found !== $kept && empty( $unread ) && Better_Messages()->functions->failed_reads() === $failed ) {
                    Better_Messages()->functions->update_message_meta( $message_id, self::FILES_SITE, $found );
                }
            }

            if ( count( $this->files_sites ) > 1000 ) {
                $this->files_sites = array();
            }

            return $this->files_sites[ $message_id ] = $site;
        }

        public function has_files_here( $message_id ): bool
        {
            return ! $this->active || $this->files_site( $message_id ) === get_current_blog_id();
        }

        public function knows_files_site( $message_id ): bool
        {
            if ( ! $this->active || $this->files_site( $message_id ) > 0 || (int) Better_Messages()->functions->get_message_meta( $message_id, self::FILES_SITE ) > 0 ) {
                return true;
            }

            $files  = array_keys( $this->files_of( $message_id ) );
            $unread = array();

            if ( empty( $files ) ) {
                return true;
            }

            $ids   = implode( ',', array_map( 'intval', $files ) );
            $maybe = $this->read_sites( 'postmeta', array_keys( (array) $this->sites() ), function ( $table, $site ) use ( $ids ) {
                return "SELECT {$site} AS `site` FROM `{$table}` `marked` WHERE `marked`.`post_id` IN ({$ids}) AND `marked`.`meta_key` = 'bp-better-messages-attachment'
                    AND NOT EXISTS ( SELECT 1 FROM `{$table}` `named` WHERE `named`.`post_id` = `marked`.`post_id` AND `named`.`meta_key` = 'bp-better-messages-message-id' )";
            }, $unread );

            return empty( $maybe ) && empty( $unread );
        }

        public function keep_files_left( $message_id )
        {
            Better_Messages()->functions->update_message_meta( (int) $message_id, self::FILES_LEFT, wp_slash( $this->files_of( $message_id ) ) );
        }

        public function delete_files_left( $user_id ): bool
        {
            global $wpdb;

            if ( ! $this->active ) {
                return false;
            }

            $left = false;

            foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `left`.`bm_message_id` FROM `' . bm_get_table( 'meta' ) . '` `left`
                INNER JOIN `' . bm_get_table( 'messages' ) . '` `messages` ON `messages`.`id` = `left`.`bm_message_id`
                WHERE `left`.`meta_key` = %s AND `messages`.`sender_id` = %d', self::FILES_LEFT, $user_id ) ) as $message_id ) {
                if ( ! $this->knows_files_site( $message_id ) ) {
                    $left = true;
                    continue;
                }

                $files = $this->files_of( $message_id );

                $this->of_files( $message_id, function () use ( $files, $message_id ) {
                    foreach ( $files as $attachment_id => $url ) {
                        if ( $this->is_file_of( $attachment_id, $message_id, $url ) ) {
                            wp_delete_attachment( $attachment_id, true );
                        }
                    }
                } );

                Better_Messages()->functions->delete_message_meta( (int) $message_id, self::FILES_LEFT );
            }

            return $left;
        }

        private function find_files_site( $message_id, array &$unread ): int
        {
            $message = Better_Messages()->functions->get_message( $message_id );
            $thread  = $message ? $this->thread_site( (int) $message->thread_id ) : 0;
            $sites   = array();

            foreach ( $this->files_of( $message_id ) as $url ) {
                $sites[] = $this->site_of_url( $url );
            }

            $site = $this->files_site_among( $message_id, array_merge( $sites, array( $thread, get_current_blog_id(), (int) get_main_site_id() ) ) );

            if ( $site > 0 ) {
                return $site;
            }

            $ids = implode( ',', array_map( 'intval', array_keys( $this->files_of( $message_id ) ) ) );

            $named = $this->read_sites( 'postmeta', array_keys( (array) $this->sites() ), function ( $table, $site ) use ( $ids, $message_id ) {
                return "SELECT {$site} AS `site` FROM `{$table}` WHERE `post_id` IN ({$ids}) AND `meta_key` = 'bp-better-messages-message-id' AND `meta_value` = '" . (int) $message_id . "'";
            }, $unread );

            return $this->files_site_among( $message_id, array_map( 'intval', array_column( $named, 'site' ) ) );
        }

        private function files_site_among( $message_id, array $sites ): int
        {
            $files = $this->files_of( $message_id );

            foreach ( array_unique( $sites ) as $site ) {
                if ( $site <= 0 || ! get_site( $site ) ) {
                    continue;
                }

                $sure = $this->run( $site, function () use ( $files, $message_id ) {
                    foreach ( $files as $attachment_id => $url ) {
                        if ( $this->is_file_of( $attachment_id, $message_id, $url ) ) {
                            return true;
                        }
                    }

                    return false;
                } );

                if ( $sure ) {
                    return $site;
                }
            }

            return 0;
        }

        public function files_of( $message_id ): array
        {
            $files  = array();
            $listed = Better_Messages()->functions->get_message_meta( $message_id, 'attachments' );

            foreach ( is_array( $listed ) ? $listed : array() as $attachment_id => $url ) {
                $files[ (int) $attachment_id ] = is_string( $url ) ? $url : '';
            }

            foreach ( array( 'bpbm_voice_messages', 'bpbm_video_messages' ) as $meta_key ) {
                $attachment_id = Better_Messages()->functions->get_message_meta( $message_id, $meta_key );

                if ( is_numeric( $attachment_id ) && ! isset( $files[ (int) $attachment_id ] ) ) {
                    $files[ (int) $attachment_id ] = '';
                }
            }

            $left   = Better_Messages()->functions->get_message_meta( $message_id, self::FILES_LEFT );
            $files += is_array( $left ) ? $left : array();
            $files += array_fill_keys( isset( Better_Messages()->moderation ) ? Better_Messages()->moderation->review_copy_files( (int) $message_id ) : array(), '' );

            unset( $files[0] );

            return $files;
        }

        public function is_file_of( $attachment_id, $message_id, $url = '' ): bool
        {
            if ( ! $this->active ) {
                return true;
            }

            $attachment_id = (int) $attachment_id;

            if ( get_post_type( $attachment_id ) !== 'attachment' ) {
                return false;
            }

            if ( get_post_meta( $attachment_id, 'bp-better-messages-attachment', true )
                && in_array( (int) $message_id, array_map( 'intval', get_post_meta( $attachment_id, 'bp-better-messages-message-id' ) ), true ) ) {
                return true;
            }

            $path = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
            $kept = rawurldecode( (string) strtok( (string) $url, '?#' ) );

            return $path !== '' && $kept !== '' && in_array( $this->site_of_url( $url ), array( 0, get_current_blog_id() ), true )
                && substr( $kept, -strlen( '/' . $path ) ) === '/' . $path;
        }

        public function origins(): array
        {
            $origins = array();

            foreach ( $this->active ? get_sites( array( 'number' => 100, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) : array() as $site ) {
                $origins[] = 'https://' . $site->domain;
            }

            return array_values( array_unique( $origins ) );
        }

        public function keep_job_site( $job_id )
        {
            if ( ! $this->active || (int) $job_id <= 0 ) {
                return;
            }

            $sites = get_site_option( self::JOB_SITES, array() );
            $sites = is_array( $sites ) ? $sites : array();

            $sites[ (int) $job_id ] = get_current_blog_id();
            krsort( $sites );

            update_site_option( self::JOB_SITES, array_slice( $sites, 0, 300, true ) );
        }

        public function job_site( $job_id, array $attachment_ids ): int
        {
            if ( ! $this->active ) {
                return 0;
            }

            $kept = $this->kept_job_site( $job_id );

            if ( $kept > 0 ) {
                return $kept;
            }

            $sites = empty( $attachment_ids ) ? array() : array_keys( (array) $this->sites() );

            if ( empty( $sites ) ) {
                return 0;
            }

            $ids    = implode( ',', array_map( 'intval', $attachment_ids ) );
            $unread = array();
            $found  = array_map( 'intval', array_column( $this->read_sites( 'postmeta', $sites, function ( $table, $site ) use ( $ids, $job_id ) {
                return "SELECT {$site} AS `site` FROM `{$table}` WHERE `post_id` IN ({$ids}) AND `meta_key` = 'bp-better-messages-bulk-job-id' AND `meta_value` = '" . (int) $job_id . "'";
            }, $unread ), 'site' ) );

            return (int) current( array_intersect( $sites, $found ) );
        }

        private function kept_job_site( $job_id ): int
        {
            $sites = get_site_option( self::JOB_SITES, array() );

            return is_array( $sites ) ? (int) ( $sites[ (int) $job_id ] ?? 0 ) : 0;
        }

        public function files_of_job( $job_id, array $attachment_ids ): array
        {
            if ( ! $this->active || $this->kept_job_site( $job_id ) === get_current_blog_id() ) {
                return $attachment_ids;
            }

            return array_values( array_filter( $attachment_ids, function ( $attachment_id ) use ( $job_id ) {
                return (int) get_post_meta( $attachment_id, 'bp-better-messages-bulk-job-id', true ) === (int) $job_id;
            } ) );
        }

        private function site_of_url( $url ): int
        {
            $url = (string) $url;

            if ( preg_match( '#/(?:uploads/sites|blogs\.dir)/(\d+)/#', $url, $match ) ) {
                return (int) $match[1];
            }

            $host = wp_parse_url( $url, PHP_URL_HOST );

            if ( ! $host ) {
                return 0;
            }

            if ( strpos( $url, '/wp-content/uploads/' ) !== false && get_site_by_path( $host, '/' ) ) {
                return (int) get_main_site_id();
            }

            $path = (string) wp_parse_url( $url, PHP_URL_PATH );
            $rest = strpos( $path, '/' . rest_get_url_prefix() . '/' );
            $site = $rest !== false ? get_site_by_path( $host, substr( $path, 0, $rest + 1 ) ) : false;

            return $site ? (int) $site->blog_id : 0;
        }
    }

    function Better_Messages_Network()
    {
        return Better_Messages_Network::instance();
    }

endif;
