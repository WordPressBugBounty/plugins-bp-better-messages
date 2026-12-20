<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Profile_Grid_Groups' ) ){

    class Better_Messages_Profile_Grid_Groups
    {
        const THREAD_META = 'pg_group_id';

        const GROUP_OPTION = 'better_messages_chat';

        private $groups = [];

        private $changed_users = [];

        private $changed_groups = [];

        private $was_enabled = false;

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Profile_Grid_Groups();
            }

            return $instance;
        }

        public function __construct(){
            $this->was_enabled = Better_Messages()->settings['PGenableGroups'] === '1';

            add_filter( 'better_messages_bulk_get_all_groups', array( $this, 'bulk_get_all_groups' ) );
            add_filter( 'better_messages_bulk_get_group_members', array( $this, 'bulk_get_group_members' ), 10, 3 );
            add_filter( 'better_messages_is_valid_group', array( $this, 'is_valid_group' ), 10, 2 );
            add_action( 'bp_better_chat_settings_updated', array( $this, 'settings_updated' ) );

            if( ! $this->was_enabled ) return;

            add_filter( 'better_messages_groups_active', array( $this, 'enabled' ) );
            add_filter( 'better_messages_has_access_to_group_chat', array( $this, 'has_access_to_group_chat' ), 10, 3 );
            add_filter( 'better_messages_user_has_groups', array( $this, 'user_has_groups' ), 10, 2 );
            add_filter( 'better_messages_get_groups', array( $this, 'get_groups' ), 10, 2 );
            add_filter( 'better_messages_thread_title', array( $this, 'group_thread_title' ), 10, 3 );
            add_filter( 'better_messages_thread_image', array( $this, 'group_thread_image' ), 10, 3 );
            add_filter( 'better_messages_thread_url', array( $this, 'group_thread_url' ), 10, 3 );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_variables' ) );

            if( Better_Messages()->settings['PGenableGroupsFiles'] === '0' ){
                add_filter( 'bp_better_messages_user_can_upload_files', array( $this, 'disable_upload_files' ), 10, 3 );
            }

            add_action( 'profile_magic_group_photos_tab', array( $this, 'group_tab' ), 10, 2 );
            add_action( 'profile_magic_group_photos_tab_content', array( $this, 'group_tab_content' ), 10, 2 );

            add_action( 'profile_magic_group_core_option', array( $this, 'group_option' ), 10, 2 );

            add_action( 'added_user_meta', array( $this, 'user_meta_changed' ), 10, 3 );
            add_action( 'updated_user_meta', array( $this, 'user_meta_changed' ), 10, 3 );
            add_action( 'deleted_user_meta', array( $this, 'user_meta_changed' ), 10, 3 );
            add_action( 'pm_assign_group_manager_privilege', array( $this, 'leader_changed' ), 10, 2 );
            add_action( 'pm_unassign_group_manager_privilege', array( $this, 'leader_changed' ), 10, 2 );

            add_action( 'profilegrid_group_update', array( $this, 'group_updated' ), 10, 3 );
            add_action( 'profilegrid_group_delete', array( $this, 'group_deleted' ) );
        }

        public function enabled( $val ){
            return true;
        }

        private function table( $identifier ){
            static $tables = [];

            if( ! isset( $tables[ $identifier ] ) ){
                $tables[ $identifier ] = ( new Profile_Magic_Activator() )->get_db_table_name( $identifier );
            }

            return $tables[ $identifier ];
        }

        public function get_group( $group_id ){
            global $wpdb;

            $group_id = (int) $group_id;

            if( $group_id <= 0 ) return null;

            if( ! array_key_exists( $group_id, $this->groups ) ){
                $this->groups[ $group_id ] = $wpdb->get_row( $wpdb->prepare(
                    "SELECT `id`, `group_name`, `group_icon`, `group_options` FROM `{$this->table('GROUPS')}` WHERE `id` = %d",
                    $group_id
                ) );
            }

            return $this->groups[ $group_id ];
        }

        private function group_options( $group ){
            if( function_exists( 'pg_safe_unserialize_group_options' ) ){
                $options = pg_safe_unserialize_group_options( $group->group_options );
            } else {
                $options = maybe_unserialize( $group->group_options );
            }

            return is_array( $options ) ? $options : [];
        }

        public function is_group_messages_enabled( $group_id ){
            if( Better_Messages()->settings['PGenableGroups'] !== '1' ) return 'disabled';

            $group = $this->get_group( $group_id );

            if( ! $group ) return 'disabled';

            $options = $this->group_options( $group );

            return isset( $options[ self::GROUP_OPTION ] ) && $options[ self::GROUP_OPTION ] === 'disabled' ? 'disabled' : 'enabled';
        }

        public function get_group_avatar( $group_id ){
            $group = $this->get_group( $group_id );

            if( $group && (int) $group->group_icon > 0 ){
                $image = wp_get_attachment_image_src( (int) $group->group_icon, 'thumbnail' );

                if( is_array( $image ) && ! empty( $image[0] ) ) return $image[0];
            }

            return 'html:<span style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;background:rgba(var(--bm-color-text-primary,0,0,0),0.05);color:rgba(var(--bm-color-text-primary,0,0,0),0.45);border-radius:var(--bm-radius-avatar,2px);aspect-ratio:1/1;box-sizing:border-box"><svg style="width:60%;height:60%;max-width:36px;max-height:36px" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg></span>';
        }

        public function get_group_url( $group_id ){
            return (string) ( new PM_request() )->profile_magic_get_frontend_url( 'pm_group_page', '', (int) $group_id );
        }

        private function parse_group_ids( $value ){
            $ids = [];

            foreach( is_array( $value ) ? $value : [ $value ] as $id ){
                if( is_numeric( $id ) && (int) $id > 0 ){
                    $ids[ (int) $id ] = (int) $id;
                }
            }

            return array_values( $ids );
        }

        private function is_suspended( $user_id ){
            return (string) get_user_meta( (int) $user_id, 'rm_user_status', true ) === '1';
        }

        public function get_leaders( $group_id ){
            $leaders = ( new PM_request() )->pg_get_group_leaders( (int) $group_id );

            return array_values( array_unique( array_filter( array_map( 'intval', is_array( $leaders ) ? $leaders : [] ) ) ) );
        }

        public function user_can_moderate( $group_id, $user_id ){
            return (int) $user_id > 0 && ! $this->is_suspended( $user_id ) && in_array( (int) $user_id, $this->get_leaders( $group_id ), true );
        }

        public function is_joined( $group_id, $user_id ){
            $group_id = (int) $group_id;
            $user_id  = (int) $user_id;

            if( $user_id <= 0 || ! $this->get_group( $group_id ) || $this->is_suspended( $user_id ) ) return false;

            if( in_array( $group_id, $this->parse_group_ids( get_user_meta( $user_id, 'pm_group', true ) ), true ) ) return true;

            return in_array( $user_id, $this->get_leaders( $group_id ), true );
        }

        public function get_user_group_ids( $user_id ){
            global $wpdb;

            $user_id = (int) $user_id;

            if( $user_id <= 0 || $this->is_suspended( $user_id ) ) return [];

            $group_ids = array_values( array_filter( $this->parse_group_ids( get_user_meta( $user_id, 'pm_group', true ) ), array( $this, 'get_group' ) ) );

            $leads = $wpdb->get_col( $wpdb->prepare(
                "SELECT `id` FROM `{$this->table('GROUPS')}` WHERE `is_group_leader` != 0 AND ( `group_leaders` LIKE %s OR `group_leaders` LIKE %s OR `group_leaders` = %s )",
                '%"' . $user_id . '"%', '%i:' . $user_id . ';%', (string) $user_id
            ) );

            foreach( $leads as $group_id ){
                if( ! in_array( (int) $group_id, $group_ids, true ) && in_array( $user_id, $this->get_leaders( $group_id ), true ) ){
                    $group_ids[] = (int) $group_id;
                }
            }

            return $group_ids;
        }

        public function get_group_members( $group_id ){
            global $wpdb;

            $group_id = (int) $group_id;

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT `groups`.`user_id`, `groups`.`meta_value`
                FROM `{$wpdb->usermeta}` `groups`
                INNER JOIN `{$wpdb->users}` `users` ON `users`.`ID` = `groups`.`user_id`
                WHERE `groups`.`meta_key` = 'pm_group'
                AND ( `groups`.`meta_value` LIKE %s OR `groups`.`meta_value` LIKE %s OR `groups`.`meta_value` = %s )",
                '%"' . $group_id . '"%', '%i:' . $group_id . ';%', (string) $group_id
            ) );

            if( $wpdb->last_error ) return null;

            $members = [];

            foreach( $rows as $row ){
                if( in_array( $group_id, $this->parse_group_ids( maybe_unserialize( $row->meta_value ) ), true ) ){
                    $members[] = (int) $row->user_id;
                }
            }

            foreach( $this->get_leaders( $group_id ) as $leader ){
                if( ! in_array( $leader, $members, true ) && get_userdata( $leader ) ) $members[] = $leader;
            }

            if( count( $members ) === 0 ) return [];

            $suspended = $wpdb->get_col( "SELECT `user_id` FROM `{$wpdb->usermeta}` WHERE `meta_key` = 'rm_user_status' AND `meta_value` = '1'" );

            if( $wpdb->last_error ) return null;

            return array_values( array_diff( array_unique( $members ), array_map( 'intval', $suspended ) ) );
        }

        public function find_group_thread( $group_id ){
            global $wpdb;

            return (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT `meta`.`bm_thread_id`
                FROM `" . bm_get_table('threadsmeta') . "` `meta`
                INNER JOIN `" . bm_get_table('threads') . "` `threads` ON `threads`.`id` = `meta`.`bm_thread_id`
                WHERE `meta`.`meta_key` = %s AND `meta`.`meta_value` = %s
                LIMIT 1",
                self::THREAD_META, (string) (int) $group_id
            ) );
        }

        public function get_group_thread_id( $group_id ){
            $thread_id = $this->find_group_thread( $group_id );

            if( $thread_id || $this->is_group_messages_enabled( $group_id ) !== 'enabled' ) return $thread_id;

            return Better_Messages()->functions->with_lock( 'pg_group_thread|' . (int) $group_id, function () use ( $group_id ) {
                return $this->find_group_thread( $group_id ) ?: $this->create_group_thread( $group_id );
            } );
        }

        private function create_group_thread( $group_id ){
            global $wpdb;

            $group = $this->get_group( $group_id );

            if( ! $group ) return 0;

            $created = $wpdb->insert( bm_get_table('threads'), [
                'subject' => esc_html( $group->group_name ),
                'type'    => 'group'
            ] );

            if( ! $created ) return 0;

            $thread_id = (int) $wpdb->insert_id;

            Better_Messages()->functions->update_thread_meta( $thread_id, 'pg_group_thread', true );
            Better_Messages()->functions->update_thread_meta( $thread_id, self::THREAD_META, (int) $group_id );

            $this->sync_thread_members( $thread_id );

            return $thread_id;
        }

        private function thread_group_id( $thread_id ){
            return (int) Better_Messages()->functions->get_thread_meta( $thread_id, self::THREAD_META );
        }

        public function sync_thread_members( $thread_id ){
            global $wpdb;

            $thread_id = (int) $thread_id;
            $group_id  = $this->thread_group_id( $thread_id );

            if( ! $group_id ) return false;

            $members = $this->is_group_messages_enabled( $group_id ) === 'enabled' ? $this->get_group_members( $group_id ) : [];

            if( is_null( $members ) ) return false;

            $members    = array_map( 'intval', Better_Messages()->moderation->without_banned( $thread_id, $members ) );
            $recipients = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT `user_id` FROM `" . bm_get_table('recipients') . "` WHERE `thread_id` = %d AND `user_id` > 0", $thread_id
            ) ) );

            if( $wpdb->last_error ) return false;

            $this->change_thread_members( $thread_id, array_diff( $members, $recipients ), array_diff( $recipients, $members ) );

            return true;
        }

        public function sync_users( $user_ids ){
            global $wpdb;

            $user_ids = array_filter( array_unique( array_map( 'intval', $user_ids ) ), function( $user_id ){ return $user_id > 0; } );

            if( count( $user_ids ) === 0 ) return;

            $threads = [];

            foreach( $wpdb->get_results( $wpdb->prepare(
                "SELECT `meta_value`, `bm_thread_id` FROM `" . bm_get_table('threadsmeta') . "` WHERE `meta_key` = %s", self::THREAD_META
            ) ) as $row ){
                $threads[ (int) $row->meta_value ] = (int) $row->bm_thread_id;
            }

            $created = [];
            $add     = [];
            $remove  = [];

            foreach( array_chunk( $user_ids, 500 ) as $chunk ){
                $current = [];

                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `recipients`.`user_id`, `recipients`.`thread_id`
                    FROM `" . bm_get_table('recipients') . "` `recipients`
                    INNER JOIN `" . bm_get_table('threadsmeta') . "` `meta`
                        ON `meta`.`bm_thread_id` = `recipients`.`thread_id` AND `meta`.`meta_key` = %s
                    WHERE `recipients`.`user_id` IN (" . implode( ',', $chunk ) . ")", self::THREAD_META
                ) );

                if( $wpdb->last_error ) return;

                foreach( $rows as $row ) $current[ (int) $row->user_id ][] = (int) $row->thread_id;

                foreach( $chunk as $user_id ){
                    $is = isset( $current[ $user_id ] ) ? $current[ $user_id ] : [];
                    $should = [];

                    foreach( $this->get_user_group_ids( $user_id ) as $group_id ){
                        if( isset( $created[ $group_id ] ) || $this->is_group_messages_enabled( $group_id ) !== 'enabled' ) continue;

                        if( isset( $threads[ $group_id ] ) ){
                            $should[] = $threads[ $group_id ];
                        } else {
                            $created[ $group_id ] = $this->get_group_thread_id( $group_id );
                        }
                    }

                    foreach( array_diff( $should, $is ) as $thread_id ) $add[ $thread_id ][] = $user_id;
                    foreach( array_diff( $is, $should ) as $thread_id ) $remove[ $thread_id ][] = $user_id;
                }
            }

            foreach( array_unique( array_merge( array_keys( $add ), array_keys( $remove ) ) ) as $thread_id ){
                $this->change_thread_members(
                    $thread_id,
                    isset( $add[ $thread_id ] ) ? Better_Messages()->moderation->without_banned( $thread_id, $add[ $thread_id ] ) : [],
                    isset( $remove[ $thread_id ] ) ? $remove[ $thread_id ] : []
                );
            }
        }

        private function change_thread_members( $thread_id, $add, $remove ){
            global $wpdb;

            $add    = array_values( array_map( 'intval', $add ) );
            $remove = array_values( array_map( 'intval', $remove ) );

            if( count( $add ) === 0 && count( $remove ) === 0 ) return;

            $table = bm_get_table('recipients');

            foreach( array_chunk( $add, 500 ) as $chunk ){
                $values = array_map( function( $user_id ) use ( $wpdb, $thread_id ){
                    return $wpdb->prepare( '(%d, %d, 0, 0)', $user_id, $thread_id );
                }, $chunk );

                $wpdb->query( "INSERT IGNORE INTO `{$table}` (`user_id`, `thread_id`, `unread_count`, `is_deleted`) VALUES " . implode( ',', $values ) );
            }

            foreach( array_chunk( $remove, 500 ) as $chunk ){
                $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE `thread_id` = %d AND `user_id` IN (" . implode( ',', $chunk ) . ")", $thread_id ) );
            }

            wp_cache_delete( 'thread_recipients_' . $thread_id, 'bp_messages' );
            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_info_changed', $thread_id, [], [ 'added' => $add, 'removed' => $remove ] );
            if( count( $add ) > 0 ) do_action( 'better_messages_participants_added', $thread_id, $add );
            if( count( $remove ) > 0 ) do_action( 'better_messages_participants_removed', $thread_id, $remove );
        }

        public function user_meta_changed( $meta_id, $user_id, $meta_key ){
            if( $meta_key !== 'pm_group' && $meta_key !== 'rm_user_status' ) return;

            $this->changed_users[ (int) $user_id ] = (int) $user_id;
            $this->sync_at_shutdown();
        }

        public function leader_changed( $group_id, $user_id ){
            $this->changed_users[ (int) $user_id ] = (int) $user_id;
            $this->sync_at_shutdown();
        }

        private function sync_at_shutdown(){
            if( ! has_action( 'shutdown', array( $this, 'sync_changes' ) ) ){
                add_action( 'shutdown', array( $this, 'sync_changes' ), 5 );
            }
        }

        public function sync_changes(){
            $groups = $this->changed_groups;
            $users  = $this->changed_users;

            $this->changed_groups = [];
            $this->changed_users  = [];
            $this->groups         = [];

            foreach( $groups as $group_id ){
                $thread_id = $this->find_group_thread( $group_id );

                if( $thread_id ){
                    $this->sync_thread_members( $thread_id );
                } else {
                    $this->get_group_thread_id( $group_id );
                }
            }

            $this->sync_users( $users );
        }

        public function group_updated( $data, $row, $group_id ){
            unset( $this->groups[ (int) $group_id ] );

            $this->changed_groups[ (int) $group_id ] = (int) $group_id;
            $this->sync_at_shutdown();

            $thread_id = $this->find_group_thread( $group_id );

            if( ! $thread_id ) return;

            Better_Messages()->hooks->clean_thread_cache( $thread_id );
            do_action( 'better_messages_info_changed', $thread_id );
        }

        public function group_deleted( $group_id ){
            global $wpdb;

            $thread_id = $this->find_group_thread( $group_id );

            if( ! $thread_id ) return;

            $group = $this->get_group( $group_id );

            if( $group ){
                $wpdb->update( bm_get_table('threads'),
                    [ 'subject' => Better_Messages()->encryption->seal_subject( esc_html( $group->group_name ), $thread_id ) ],
                    [ 'id' => $thread_id ], [ '%s' ], [ '%d' ]
                );
            }

            Better_Messages()->functions->delete_thread_meta( $thread_id, self::THREAD_META );
            Better_Messages()->functions->delete_thread_meta( $thread_id, 'pg_group_thread' );

            unset( $this->groups[ (int) $group_id ], $this->changed_groups[ (int) $group_id ] );

            Better_Messages()->hooks->clean_thread_cache( $thread_id );
            do_action( 'better_messages_thread_updated', $thread_id );
            do_action( 'better_messages_info_changed', $thread_id );
        }

        public function settings_updated( $settings ){
            global $wpdb;

            $is_enabled = isset( $settings['PGenableGroups'] ) && $settings['PGenableGroups'] === '1';

            if( $is_enabled === $this->was_enabled ) return;

            $this->was_enabled = $is_enabled;

            foreach( $wpdb->get_results( $wpdb->prepare(
                "SELECT `bm_thread_id`, `meta_value` FROM `" . bm_get_table('threadsmeta') . "` WHERE `meta_key` = %s", self::THREAD_META
            ) ) as $row ){
                Better_Messages()->hooks->clean_thread_cache( (int) $row->bm_thread_id );

                if( $is_enabled ) $this->changed_groups[ (int) $row->meta_value ] = (int) $row->meta_value;
            }

            if( $is_enabled ) $this->sync_at_shutdown();
        }

        public function is_valid_group( $is_valid_group, $thread_id ){
            $group_id = $this->thread_group_id( $thread_id );

            if( $group_id && $this->is_group_messages_enabled( $group_id ) === 'enabled' ) return true;

            return $is_valid_group;
        }

        public function has_access_to_group_chat( $has_access, $thread_id, $user_id ){
            $group_id = $this->thread_group_id( $thread_id );

            return $group_id ? $this->user_has_access( $group_id, $user_id ) : $has_access;
        }

        public function user_has_access( $group_id, $user_id ){
            return $this->is_group_messages_enabled( $group_id ) === 'enabled' && $this->is_joined( $group_id, $user_id );
        }

        public function group_thread_title( $title, $thread_id, $thread ){
            $group = $this->get_group( $this->group_of_thread( $thread_id ) );

            return $group ? $group->group_name : $title;
        }

        public function group_thread_image( $image, $thread_id, $thread ){
            $group_id = $this->group_of_thread( $thread_id );

            return $group_id ? $this->get_group_avatar( $group_id ) : $image;
        }

        public function group_thread_url( $url, $thread_id, $thread ){
            $group_id = $this->group_of_thread( $thread_id );

            return $group_id ? $this->get_group_url( $group_id ) : $url;
        }

        private function group_of_thread( $thread_id ){
            if( Better_Messages()->functions->get_thread_type( $thread_id ) !== 'group' ) return 0;

            return $this->thread_group_id( $thread_id );
        }

        public function disable_upload_files( $can_upload, $user_id, $thread_id ){
            return $this->group_of_thread( $thread_id ) ? false : $can_upload;
        }

        public function user_has_groups( $has, $user_id ){
            return $has || count( $this->get_user_group_ids( $user_id ) ) > 0;
        }

        public function get_groups( $groups, $user_id ){
            foreach( $this->get_user_group_ids( $user_id ) as $group_id ){
                $enabled = $this->is_group_messages_enabled( $group_id ) === 'enabled';

                $groups[] = [
                    'group_id'  => $group_id,
                    'name'      => html_entity_decode( esc_html( $this->get_group( $group_id )->group_name ) ),
                    'messages'  => (int) $enabled,
                    'thread_id' => $enabled ? $this->get_group_thread_id( $group_id ) : 0,
                    'image'     => $this->get_group_avatar( $group_id ),
                    'url'       => $this->get_group_url( $group_id )
                ];
            }

            return $groups;
        }

        public function script_variables( $script_variables ){
            $widgets = [
                'PGminiGroupsEnable'     => 'miniGroups',
                'PGcombinedGroupsEnable' => 'combinedGroups',
                'PGmobileGroupsEnable'   => 'mobileGroups'
            ];

            foreach( $widgets as $setting => $variable ){
                if( Better_Messages()->settings[ $setting ] === '1' ) $script_variables[ $variable ] = '1';
            }

            return $script_variables;
        }

        public function bulk_get_all_groups( $groups ){
            global $wpdb;

            foreach( $wpdb->get_results( "SELECT `id`, `group_name` FROM `{$this->table('GROUPS')}` ORDER BY `group_name`" ) as $group ){
                $groups[] = [
                    'id'         => (int) $group->id,
                    'name'       => esc_attr( $group->group_name ),
                    'type'       => 'profilegrid',
                    'type_label' => 'ProfileGrid',
                ];
            }

            return $groups;
        }

        public function bulk_get_group_members( $user_ids, $group_type, $group_id ){
            if( $group_type !== 'profilegrid' ) return $user_ids;

            return array_merge( $user_ids, (array) $this->get_group_members( $group_id ) );
        }

        public function group_tab( $user_id, $group_id ){
            if( ! $this->user_has_access( $group_id, Better_Messages()->functions->get_current_user_id() ) ) return;

            echo '<li class="pm-profile-tab pm-pad10 bm-pg-group-messages-tab"><a class="pm-dbfl" href="#bm-pg-group-messages">'
                . esc_html_x( 'Messages', 'ProfileGrid Integration', 'bp-better-messages' ) . '</a></li>';
        }

        public function group_tab_content( $user_id, $group_id ){
            if( ! $this->user_has_access( $group_id, Better_Messages()->functions->get_current_user_id() ) ) return;

            echo '<div id="bm-pg-group-messages" class="pm-dbfl pg-profile-tab-content" style="display:none">';
            echo $this->get_group_page( $group_id );
            echo '</div>';
        }

        public function get_group_page( $group_id ){
            $thread_id = $this->get_group_thread_id( $group_id );

            if( ! $thread_id ) return '';

            $user_id = Better_Messages()->functions->get_current_user_id();

            if( ! isset( Better_Messages()->functions->get_recipients( $thread_id )[ $user_id ] ) ) $this->sync_users( [ $user_id ] );

            $path     = apply_filters( 'bp_better_messages_views_path', Better_Messages()->path . '/views/' );
            $template = 'layout-pg-group.php';
            $template = apply_filters( 'bp_better_messages_current_template', $path . $template, $template );

            ob_start();

            if( $template !== false ) include( $template );

            return ob_get_clean();
        }

        public function group_option( $group_id, $group_options ){
            $value = is_array( $group_options ) && isset( $group_options[ self::GROUP_OPTION ] ) ? $group_options[ self::GROUP_OPTION ] : 'enabled';
            ?>
            <div class="uimrow">
                <div class="uimfield"><?php echo esc_html_x( 'Group Chat', 'ProfileGrid Integration', 'bp-better-messages' ); ?></div>
                <div class="uiminput">
                    <select name="group_options[<?php echo esc_attr( self::GROUP_OPTION ); ?>]" id="bm-pg-group-chat">
                        <option value="enabled" <?php selected( $value !== 'disabled' ); ?>><?php esc_html_e( 'Enabled', 'bp-better-messages' ); ?></option>
                        <option value="disabled" <?php selected( $value, 'disabled' ); ?>><?php esc_html_e( 'Disabled', 'bp-better-messages' ); ?></option>
                    </select>
                    <div class="errortext"></div>
                </div>
                <div class="uimnote"><?php echo esc_html_x( 'A chat for the members of this group, on the Messages tab of its page. Members are added and removed as they join and leave the group', 'ProfileGrid Integration', 'bp-better-messages' ); ?></div>
            </div>
            <?php
        }
    }
}
