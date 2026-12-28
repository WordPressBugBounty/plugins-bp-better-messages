<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Poly_Community_Spaces' ) ) {

    class Better_Messages_Poly_Community_Spaces
    {

        const THREAD_META = 'poly_community_space_id';

        const GROUP_TYPE = 'poly-community';

        private $viewer_chats = array();

        private static $instance = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new Better_Messages_Poly_Community_Spaces();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_filter( 'poly_community_space_tabs', array( $this, 'space_tabs' ), 30, 2 );
            add_filter( 'poly_community_space_tab_markup', array( $this, 'space_tab_markup' ), 10, 3 );
            add_filter( 'better_messages_is_valid_group', array( $this, 'is_valid_group' ), 10, 2 );
            add_filter( 'better_messages_payments_context', array( $this, 'payment_context' ), 10, 3 );
            add_filter( 'better_messages_has_access_to_group_chat', array( $this, 'has_access_to_group_chat' ), 10, 3 );
            add_filter( 'better_messages_groups_active', array( $this, 'groups_active' ) );
            add_filter( 'better_messages_get_groups', array( $this, 'get_groups' ), 10, 2 );
            add_filter( 'better_messages_user_has_groups', array( $this, 'user_has_groups' ), 10, 2 );
            add_filter( 'better_messages_thread_title', array( $this, 'thread_title' ), 10, 2 );
            add_filter( 'better_messages_thread_image', array( $this, 'thread_image' ), 10, 2 );
            add_filter( 'better_messages_thread_url', array( $this, 'thread_url' ), 10, 2 );
            add_filter( 'better_messages_bulk_get_all_groups', array( $this, 'bulk_groups' ) );
            add_filter( 'better_messages_bulk_get_group_members', array( $this, 'bulk_group_members' ), 10, 3 );
            add_filter( 'bp_better_messages_overwrite_email', array( $this, 'skip_space_chat_email' ), 10, 3 );
            add_filter( 'poly_community_space_settings_sections', array( $this, 'chat_section' ), 10, 2 );
            add_action( 'poly_community_space_members_changed', array( $this, 'members_changed' ) );
            add_action( 'poly_community_space_updated', array( $this, 'space_updated' ) );
            add_action( 'poly_community_space_deleted', array( $this, 'space_deleted' ) );
            add_action( 'poly_community_space_trashed', array( $this, 'space_updated' ) );
            add_action( 'poly_community_space_restored', array( $this, 'space_updated' ) );
            add_action( 'poly_community_member_suspended', array( $this, 'member_standing_changed' ) );
            add_action( 'poly_community_member_restored', array( $this, 'member_standing_changed' ) );
            add_action( 'poly_community_register_jobs', array( $this, 'register_jobs' ) );

            add_filter( 'poly_community_messaging_space_chats', array( $this, 'space_chats' ) );
            add_filter( 'poly_community_messaging_space_chat', array( $this, 'seam_space_chat' ), 10, 2 );
            add_filter( 'poly_community_messaging_space_chat_template', array( $this, 'seam_space_chat_template' ) );
            add_filter( 'poly_community_messaging_space_chat_button', array( $this, 'seam_space_chat_button' ), 10, 3 );
            add_filter( 'poly_community_messaging_space_of_thread', array( $this, 'seam_space_of_thread' ), 10, 2 );
            add_filter( 'poly_community_messaging_space_thread_id', array( $this, 'seam_space_thread_id' ), 10, 3 );
            add_filter( 'poly_community_messaging_in_space', array( $this, 'seam_in_space' ), 10, 3 );
            add_filter( 'poly_community_messaging_space_user_ids', array( $this, 'seam_space_user_ids' ), 10, 2 );
            add_filter( 'poly_community_messaging_group_call_kind', array( $this, 'group_call_kind' ) );
            add_filter( 'poly_community_messaging_group_call_running', array( $this, 'seam_group_call_running' ), 10, 2 );
            add_action( 'poly_community_messaging_members_changed', array( $this, 'members_changed' ) );
            add_action( 'poly_community_messaging_member_standing_changed', array( $this, 'member_standing_changed' ) );
            add_action( 'poly_community_messaging_resync_chats', array( $this, 'resync_chats' ) );

            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            add_action( 'better_messages_group_call_joined', array( $this, 'call_joined' ), 10, 4 );
            add_action( 'better_messages_group_call_ended', array( $this, 'call_ended' ), 10, 2 );
            // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        }

        private function active()
        {
            return Better_Messages_Poly_Community::instance()->active();
        }

        public function can_send_in_space( $allowed, $user_id, $thread_id )
        {
            $space = $this->space_of_thread( $thread_id );

            return $space ? $this->in_space( $space->id, $user_id ) : $allowed;
        }

        public function payment_context( $context, $thread_id, $user_id )
        {
            if ( is_wp_error( $context ) || ! Better_Messages()->functions->get_thread_meta( $thread_id, self::THREAD_META ) ) {
                return $context;
            }
            $answer = apply_filters( 'poly_community_messaging_payment_context', $context, $thread_id, $user_id );
            if ( is_wp_error( $answer ) || 'space' === ( $answer['kind'] ?? '' ) ) {
                return $answer;
            }
            return new WP_Error( 'message_space', __( 'The space could not confirm access to this chat.', 'bp-better-messages' ) );
        }

        public function seam_space_chat( $default, $space )
        {
            return $this->space_chat_html( $space );
        }

        public function seam_space_chat_template( $default )
        {
            if ( ! $this->space_chats() ) {
                return $default;
            }

            ob_start();
            Better_Messages()->functions->messages_classes( 0, 'group' );
            $classes = trim( str_replace( 'bm-not-logged-in', '', (string) ob_get_clean() ) );

            return '<div class="bm-wrap-group bm-group-thread ' . esc_attr( $classes ) . '" data-thread-id="{{thread}}">'
                . Better_Messages()->functions->container_placeholder( false, 'group' )
                . '</div>';
        }

        public function seam_space_chat_button( $default, $space, $size = '' )
        {
            return $this->space_chat_button_html( $space, $size );
        }

        public function seam_space_of_thread( $default, $thread_id )
        {
            return $this->space_of_thread( $thread_id );
        }

        public function seam_space_thread_id( $default, $space_id, $create = true )
        {
            return $this->space_thread_id( $space_id, $create );
        }

        public function seam_in_space( $default, $space_id, $user_id )
        {
            return $this->in_space( $space_id, $user_id );
        }

        public function seam_space_user_ids( $default, $space_id )
        {
            return $this->space_user_ids( $space_id );
        }

        public function seam_group_call_running( $default, $thread_id )
        {
            return $this->group_call_running( $thread_id );
        }

        public function call_joined( $thread_id, $type = 'video', $user_id = 0, $first = false )
        {
            do_action( 'poly_community_messaging_call_joined', $thread_id, $type, $user_id, $first );
        }

        public function call_ended( $thread_id )
        {
            do_action( 'poly_community_messaging_call_ended', $thread_id );
        }

        public function resync_chats()
        {
            global $wpdb;

            if ( ! $this->active() || ! function_exists( 'bm_get_table' ) ) {
                return;
            }

            $spaces = Poly_Community()->functions->read( $wpdb->prepare(
                'SELECT `meta_value` FROM %i WHERE `meta_key` = %s LIMIT 2000',
                bm_get_table( 'threadsmeta' ), self::THREAD_META
            ) );

            foreach ( is_wp_error( $spaces ) ? array() : $spaces as $row ) {
                $this->members_changed( (int) $row->meta_value );
            }
        }

        public function space_chats()
        {
            return $this->active() && 'on' === Poly_Community()->settings['bmSpaceChats'] && Poly_Community()->spaces->enabled();
        }

        public function space_user_ids( $space_id )

        {
            $ids = $this->members_of( $space_id );

            return is_wp_error( $ids ) ? array() : Poly_Community()->messaging->chatters( $space_id, $ids );
        }

        public function space_chat_for_viewer( $space )
        {
            if ( ! $space || ! $this->space_chats() || ! is_user_logged_in() || ! $this->in_space( $space->id, get_current_user_id() ) ) {
                return 0;
            }

            $id = (int) $space->id;

            if ( ! isset( $this->viewer_chats[ $id ] ) ) {
                $this->viewer_chats[ $id ] = (int) $this->space_thread_id( $id );
            }

            return $this->viewer_chats[ $id ];
        }

        public function space_tabs( $tabs, $space )

        {
            $thread_id = $this->space_chat_for_viewer( $space );

            if ( ! $thread_id ) {
                return $tabs;
            }

            $unread = $this->thread_unread( $thread_id, get_current_user_id() );
            $tabs[] = array( 'messages', _x( 'Messages', 'Space tab', 'poly-community' ), Poly_Community()->messaging->space_chat_url( $space ), $unread > 0 ? poly_format_count( $unread ) : '', 'bm-thread:' . $thread_id . ':unread' );

            return $tabs;
        }

        public function space_tab_markup( $markup, $tab, $space )

        {
            if ( 'messages' !== $tab || '' !== $markup || ! $this->space_chat_for_viewer( $space ) ) {
                return $markup;
            }

            return '<!-- wp:poly-community/space-chat /-->';
        }

        public function thread_unread( $thread_id, $user_id )
        {
            global $wpdb;

            if ( ! $this->active() || ! $thread_id || ! $user_id ) {
                return 0;
            }

            return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT `unread_count` FROM %i WHERE `user_id` = %d AND `thread_id` = %d AND `is_deleted` = 0', bm_get_table( 'recipients' ), $user_id, $thread_id ) );
        }

        public function space_chat_html( $space )
        {
            $thread_id = $this->space_chat_for_viewer( $space );

            if ( ! $thread_id ) {
                return '';
            }

            ob_start();
            Better_Messages()->functions->messages_classes( $thread_id, 'group' );
            $classes = (string) ob_get_clean();

            return '<div class="poly-space-chat" data-wp-ignore data-poly-cache="no" data-poly-space-chat="' . (int) $thread_id . '" data-wp-key="poly-space-chat-' . esc_attr( Poly_Community()->functions->random_key( 10 ) ) . '">'
                . '<div class="bm-wrap-group bm-group-thread ' . esc_attr( $classes ) . '" data-thread-id="' . (int) $thread_id . '">'
                . Better_Messages()->functions->container_placeholder( false, 'group' )
                . '</div></div>';
        }

        public function group_call_kind()
        {
            $kind = '';

            if ( $this->space_chats() && method_exists( Better_Messages()->functions, 'can_use_premium_code' ) && Better_Messages()->functions->can_use_premium_code() ) {
                $settings = Better_Messages()->settings;
                $kind     = '1' === (string) ( $settings['groupCallsGroups'] ?? '0' ) ? 'video' : ( '1' === (string) ( $settings['groupAudioCallsGroups'] ?? '0' ) ? 'audio' : '' );
            }

            $kind = (string) apply_filters( 'poly_community_bm_group_call', $kind );

            return in_array( $kind, array( 'video', 'audio' ), true ) ? $kind : '';
        }

        public function group_call_running( $thread_id )
        {
            global $wpdb;

            $running = null;

            if ( class_exists( 'Better_Messages_Group_Calls_Log' ) && Better_Messages_Group_Calls_Log::instance()->ready() ) {
                $running = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE `thread_id` = %d AND `ended_at` = 0 LIMIT 1', bm_get_table( 'group_calls' ), $thread_id ) );
            }

            return (bool) apply_filters( 'poly_community_bm_group_call_running', $running, (int) $thread_id );
        }

        public function space_of_thread( $thread_id )

        {
            if ( ! $this->space_chats() ) {
                return null;
            }

            $space_id = (int) Better_Messages()->functions->get_thread_meta( (int) $thread_id, self::THREAD_META );
            $space    = $space_id ? Poly_Community()->spaces->get( $space_id ) : null;

            return $space && 1 === (int) $space->status && Poly_Community()->messaging->has_chat( $space ) ? $space : null;
        }

        public function chat_section( $sections, $space )
        {
            if ( ! $this->space_chats() || ! Poly_Community()->messaging->has_chat( $space ) ) {
                return $sections;
            }

            $sections[ Poly_Community_Messaging::CHAT_SECTION ] = array(
                'tab'    => '',
                'title'  => _x( 'Chat', 'Space settings', 'poly-community' ),
                'render' => function ( $space ) {
                    ?>
                    <div class="poly-switches">
                        <label class="poly-switch-row">
                            <span class="poly-switch-text">
                                <strong><?php echo esc_html_x( 'Space chat', 'Space settings', 'poly-community' ); ?></strong>
                                <span class="poly-switch-help"><?php echo esc_html_x( 'Members talk together on the space’s Messages tab. Switched off, the tab and its Chat button go, and the conversation is kept as it is until it is switched on again.', 'Space settings', 'poly-community' ); ?></span>
                            </span>
                            <input type="checkbox" role="switch" class="poly-switch" name="on" <?php checked( Poly_Community()->messaging->chat_on( $space ) ); ?>>
                        </label>
                    </div>
                    <?php
                },
                'clean'  => function ( $values ) {
                    return rest_sanitize_boolean( ( (array) $values )['on'] ?? false ) ? array() : array( 'on' => false );
                },
            );

            return $sections;
        }

        private function chat_type_ids()
        {
            return Poly_Community()->functions->id_list( array_map( function ( $type ) {
                return (int) Poly_Community()->functions->registry_id( 'space_type', $type );
            }, Poly_Community()->messaging->chat_types() ) );
        }

        public function in_space( $space_id, $user_id )

        {
            $user_id = (int) $user_id;

            if ( $user_id <= 0 || Poly_Community()->moderation->is_suspended( $user_id ) || ! Poly_Community()->messaging->chat_on( Poly_Community()->spaces->get( (int) $space_id ) ) ) {
                return false;
            }

            $profile = Poly_Community()->profiles->get_primary_for_user( $user_id );

            if ( ! $profile || Poly_Community_Profiles::STATUS_ACTIVE !== (int) $profile->status ) {
                return false;
            }

            $membership = Poly_Community()->spaces->membership( (int) $space_id, (int) $profile->id );

            return $membership && Poly_Community_Spaces::MEMBER_ACTIVE === (int) $membership->status && ! (int) $membership->is_hidden && in_array( $user_id, Poly_Community()->messaging->chatters( $space_id, array( $user_id ) ), true );
        }

        private function members_of( $space_id )
        {
            global $wpdb;

            $rows = Poly_Community()->functions->read( $wpdb->prepare(
                "SELECT p.`wp_user_id` FROM `{$wpdb->poly_space_members}` m
                 INNER JOIN `{$wpdb->poly_profiles}` p ON p.`id` = m.`profile_id`
                 WHERE m.`space_id` = %d AND m.`status` = %d AND m.`is_hidden` = 0 AND p.`status` = %d AND p.`wp_user_id` > 0",
                $space_id, Poly_Community_Spaces::MEMBER_ACTIVE, Poly_Community_Profiles::STATUS_ACTIVE
            ) );

            if ( is_wp_error( $rows ) ) {
                return $rows;
            }

            $suspended = Poly_Community()->moderation->suspended_users();

            return array_values( array_diff( array_map( 'intval', wp_list_pluck( $rows, 'wp_user_id' ) ), array_map( 'intval', $suspended ) ) );
        }

        private function user_spaces( $user_id )

        {
            global $wpdb;

            $profile = (int) $user_id > 0 ? Poly_Community()->profiles->get_primary_for_user( (int) $user_id ) : null;

            if ( ! $profile || Poly_Community()->moderation->is_suspended( (int) $user_id ) ) {
                return array();
            }

            $types = $this->chat_type_ids();
            $ids   = $wpdb->get_col( $wpdb->prepare(
                "SELECT s.`id` FROM `{$wpdb->poly_space_members}` m
                 INNER JOIN `{$wpdb->poly_spaces}` s ON s.`id` = m.`space_id`
                 WHERE m.`profile_id` = %d AND m.`status` = %d AND m.`is_hidden` = 0 AND s.`status` = 1 AND s.`type_id` IN (" . implode( ',', array_fill( 0, count( $types ), '%d' ) ) . ')
                 ORDER BY s.`name`',
                array_merge( array( $profile->id, Poly_Community_Spaces::MEMBER_ACTIVE ), $types )
            ) );

            $ids = array_filter( array_map( 'intval', $ids ), function ( $id ) use ( $user_id ) {
                return in_array( (int) $user_id, Poly_Community()->messaging->chatters( $id, array( (int) $user_id ) ), true );
            } );

            return array_filter( array_map( array( Poly_Community()->spaces, 'get' ), $ids ), array( Poly_Community()->messaging, 'chat_on' ) );
        }

        public function space_thread_id( $space_id, $create = true )

        {
            global $wpdb;

            if ( ! $this->space_chats() ) {
                return 0;
            }

            $meta    = bm_get_table( 'threadsmeta' );
            $threads = bm_get_table( 'threads' );

            $found = Poly_Community()->functions->read( $wpdb->prepare(
                'SELECT m.`bm_thread_id` FROM %i m INNER JOIN %i t ON t.`id` = m.`bm_thread_id` WHERE m.`meta_key` = %s AND m.`meta_value` = %s LIMIT 1',
                $meta, $threads, self::THREAD_META, (string) (int) $space_id
            ) );

            if ( is_wp_error( $found ) ) {
                return 0;
            }

            $thread_id = $found ? (int) $found[0]->bm_thread_id : 0;

            if ( $thread_id || ! $create ) {
                return $thread_id;
            }

            $space = Poly_Community()->spaces->get( (int) $space_id );

            if ( ! $space || 1 !== (int) $space->status || ! Poly_Community()->messaging->has_chat( $space ) ) {
                return 0;
            }

            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `meta_key` = %s AND `meta_value` = %s', $meta, self::THREAD_META, (string) (int) $space_id ) );

            $wpdb->insert( $threads, array( 'subject' => $space->name, 'type' => 'group' ) );
            $thread_id = (int) $wpdb->insert_id;

            if ( ! $thread_id ) {
                return 0;
            }

            Better_Messages()->functions->update_thread_meta( $thread_id, self::THREAD_META, (int) $space_id );
            $this->sync_members( $thread_id, (int) $space_id );

            return $thread_id;
        }

        public function sync_members( $thread_id, $space_id )

        {
            global $wpdb;

            wp_cache_delete( 'thread_recipients_' . $thread_id, 'bp_messages' );
            wp_cache_delete( 'bm_thread_recipients_' . $thread_id, 'bm_messages' );

            $members = $this->members_of( $space_id );

            if ( is_wp_error( $members ) ) {
                return $members;
            }

            $recipients = (array) Better_Messages()->functions->get_recipients( $thread_id );
            $table      = bm_get_table( 'recipients' );
            $added      = array();
            $removed    = array();

            if ( ! $members && array_filter( array_keys( $recipients ) ) ) {
                return new WP_Error( 'poly_read_failed', 'No member of the space could be read.' );
            }

            $members = Poly_Community()->messaging->chatters( $space_id, $members );

            foreach ( $members as $user_id ) {
                if ( isset( $recipients[ $user_id ] ) ) {
                    unset( $recipients[ $user_id ] );
                    continue;
                }

                $wpdb->insert( $table, array( 'user_id' => $user_id, 'thread_id' => $thread_id, 'unread_count' => 0, 'is_deleted' => 0 ), array( '%d', '%d', '%d', '%d' ) );
                $added[] = $user_id;
            }

            foreach ( array_keys( $recipients ) as $user_id ) {
                if ( (int) $user_id <= 0 ) {
                    continue;
                }

                $wpdb->delete( $table, array( 'thread_id' => $thread_id, 'user_id' => (int) $user_id ), array( '%d', '%d' ) );
                $removed[] = (int) $user_id;
            }

            Better_Messages()->hooks->clean_thread_cache( $thread_id );

            if ( $added || $removed ) {
                // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action( 'better_messages_thread_updated', $thread_id );
                do_action( 'better_messages_info_changed', $thread_id );
                do_action( 'better_messages_participants_added', $thread_id, $added );
                do_action( 'better_messages_participants_removed', $thread_id, $removed );
                // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            }

            return array( 'added' => $added, 'removed' => $removed );
        }

        public function register_jobs( $queue )

        {
            $queue->register( 'better_messages.space_chat', array( $this, 'job_space_chat' ), array( 'queue' => 'notifications', 'priority' => 2 ) );
            $queue->register( 'better_messages.space_erase', array( $this, 'job_space_erase' ), array( 'queue' => 'maintenance', 'priority' => 5 ) );
        }

        public function space_updated( $space_id )
        {
            $space = Poly_Community()->spaces->get( (int) $space_id );

            if ( $space && ! Poly_Community()->messaging->has_chat( $space ) ) {
                $this->space_deleted( $space_id );
                return;
            }

            $thread_id = $this->space_thread_id( $space_id, false );

            if ( $thread_id ) {
                Better_Messages()->hooks->clean_thread_cache( $thread_id );
                // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action( 'better_messages_info_changed', $thread_id );
                // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            }
        }

        public function space_deleted( $space_id )
        {
            $thread_id = $this->active() ? $this->chat_of( $space_id ) : 0;

            if ( $thread_id ) {
                Poly_Community()->queue->push( 'better_messages.space_erase', array( 'thread' => $thread_id ), array( 'unique' => 'better_messages.space_erase:' . $thread_id ) );
            }
        }

        public function job_space_erase( $payload )

        {
            $thread_id = isset( $payload['thread'] ) ? (int) $payload['thread'] : 0;

            if ( $thread_id && $this->active() ) {
                Better_Messages()->functions->erase_thread( $thread_id );
            }
        }

        private function chat_of( $space_id )
        {
            global $wpdb;

            return (int) $wpdb->get_var( $wpdb->prepare(
                'SELECT `bm_thread_id` FROM %i WHERE `meta_key` = %s AND `meta_value` = %s LIMIT 1',
                bm_get_table( 'threadsmeta' ), self::THREAD_META, (string) (int) $space_id
            ) );
        }

        public function members_changed( $space_id )

        {
            if ( ! $this->space_chats() || ! $this->space_thread_id( $space_id, false ) ) {
                return;
            }

            Poly_Community()->queue->push( 'better_messages.space_chat', array( 'space' => (int) $space_id ), array( 'unique' => 'better_messages.space_chat:' . (int) $space_id ) );
        }

        public function member_standing_changed( $profile_id )

        {
            global $wpdb;

            if ( ! $this->space_chats() ) {
                return;
            }

            $spaces = $wpdb->get_col( $wpdb->prepare(
                "SELECT `space_id` FROM `{$wpdb->poly_space_members}` WHERE `profile_id` = %d AND `status` = %d",
                $profile_id, Poly_Community_Spaces::MEMBER_ACTIVE
            ) );

            foreach ( $spaces as $space_id ) {
                $this->members_changed( (int) $space_id );
            }
        }

        public function job_space_chat( $payload )

        {
            $space_id  = isset( $payload['space'] ) ? (int) $payload['space'] : 0;
            $thread_id = $space_id && $this->active() ? $this->space_thread_id( $space_id, false ) : 0;

            $synced = $thread_id ? $this->sync_members( $thread_id, $space_id ) : null;

            return is_wp_error( $synced ) ? $synced : null;
        }

        public function space_chat_button_html( $space, $size = '' )

        {
            if ( ! $this->space_chat_for_viewer( $space ) ) {
                return '';
            }

            $url = Poly_Community()->messaging->space_chat_url( $space );

            return '<a class="poly-btn poly-btn-secondary' . ( 'sm' === $size ? ' poly-btn-sm' : '' ) . ' poly-space-chat-button" href="' . esc_url( $url ) . '" data-wp-on--click="actions.navigate">'
                . poly_icon( 'messages', 16 ) . esc_html_x( 'Chat', 'Button', 'poly-community' ) . '</a>';
        }

        private function space_image( $space )

        {
            $key = Poly_Community()->spaces->picture_key( $space );

            if ( '' !== $key ) {
                return Poly_Community()->media->url( $key, 'thumb' );
            }

            return 'html:<span class="poly-bm-space-initials" style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;border-radius:inherit;font-weight:600;color:#fff;background:hsl(' . (int) poly_hue( $space->slug ) . ' 55% 45%)">' . esc_html( poly_initials( $space->name ) ) . '</span>';
        }

        public function is_valid_group( $valid, $thread_id )

        {
            return $this->space_of_thread( $thread_id ) ? true : $valid;
        }

        public function has_access_to_group_chat( $has_access, $thread_id, $user_id )

        {
            $space = $this->space_of_thread( $thread_id );

            return $space && $this->in_space( $space->id, $user_id ) ? true : $has_access;
        }

        public function groups_active( $active )

        {
            return $this->space_chats() ? true : $active;
        }

        public function get_groups( $groups, $user_id )

        {
            if ( ! $this->space_chats() ) {
                return $groups;
            }

            $groups = is_array( $groups ) ? $groups : array();

            foreach ( $this->user_spaces( $user_id ) as $space ) {
                $thread_id = $this->space_thread_id( $space->id );

                if ( ! $thread_id ) {
                    continue;
                }

                $groups[] = array(
                    'group_id'  => (int) $space->id,
                    'name'      => html_entity_decode( esc_attr( $space->name ), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ),
                    'messages'  => 1,
                    'thread_id' => $thread_id,
                    'image'     => $this->space_image( $space ),
                    'url'       => Poly_Community()->routes->space_url( $space ),
                );
            }

            return $groups;
        }

        public function user_has_groups( $has, $user_id )

        {
            return $has || ( $this->space_chats() && count( $this->user_spaces( $user_id ) ) > 0 );
        }

        public function thread_title( $title, $thread_id )

        {
            $space = $this->space_of_thread( $thread_id );
            return $space ? $space->name : $title;
        }

        public function thread_image( $image, $thread_id )

        {
            $space = $this->space_of_thread( $thread_id );
            return $space ? $this->space_image( $space ) : $image;
        }

        public function thread_url( $url, $thread_id )

        {
            $space = $this->space_of_thread( $thread_id );
            return $space ? Poly_Community()->messaging->space_chat_url( $space ) : $url;
        }

        public function bulk_groups( $groups )

        {
            global $wpdb;

            if ( ! $this->space_chats() ) {
                return $groups;
            }

            $types = $this->chat_type_ids();
            $rows  = $wpdb->get_results( $wpdb->prepare(
                "SELECT `id`, `name` FROM `{$wpdb->poly_spaces}` WHERE `status` = 1 AND `type_id` IN (" . implode( ',', array_fill( 0, count( $types ), '%d' ) ) . ') ORDER BY `name`',
                $types
            ) );

            foreach ( (array) $rows as $row ) {
                $groups[] = array(
                    'id'         => (int) $row->id,
                    'name'       => esc_attr( $row->name ),
                    'type'       => self::GROUP_TYPE,
                    'type_label' => _x( 'Poly Community', 'Better Messages group type', 'poly-community' ),
                );
            }

            return $groups;
        }

        public function bulk_group_members( $user_ids, $group_type, $group_id )

        {
            if ( self::GROUP_TYPE !== $group_type ) {
                return $user_ids;
            }

            if ( ! Poly_Community()->messaging->has_chat( Poly_Community()->spaces->get( (int) $group_id ) ) ) {
                return $user_ids;
            }

            return array_merge( (array) $user_ids, $this->space_user_ids( (int) $group_id ) );
        }

        public function skip_space_chat_email( $overwritten, $user_id, $thread_id )

        {
            if ( $overwritten || 'on' === Poly_Community()->settings['bmSpaceChatEmails'] ) {
                return $overwritten;
            }

            return $this->space_of_thread( $thread_id ) ? true : $overwritten;
        }
    }
}
