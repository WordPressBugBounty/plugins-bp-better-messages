<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Poly_Community' ) ) {

    class Better_Messages_Poly_Community
    {

        private static $instance = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new Better_Messages_Poly_Community();
            }

            return self::$instance;
        }

        public static function stands_down()
        {
            return class_exists( 'Poly_Community_Better_Messages', false ) || ! function_exists( 'Poly_Community' ) || ! isset( Poly_Community()->messaging );
        }

        public function __construct()
        {
            add_filter( 'better_messages_rest_user_item', array( $this, 'rest_user_item' ), 20, 3 );
            add_filter( 'bp_better_messages_display_name', array( $this, 'display_name' ), 10, 2 );

            if ( self::stands_down() ) {
                return;
            }

            $this->carry_space_chats_mini();

            add_filter( 'better_messages_rest_user_item', array( $this, 'user_item' ), 30, 2 );
            add_filter( 'better_messages_is_verified', array( $this, 'is_verified' ), 10, 2 );
            add_action( 'poly_community_verified_changed', array( $this, 'verified_changed' ), 10, 2 );
            add_action( 'poly_community_profile_updated', array( $this, 'profile_changed' ), 10, 2 );

            add_filter( 'poly_community_home_views', array( $this, 'home_views' ) );
            add_filter( 'poly_community_layout_views', array( $this, 'layout_views' ) );
            add_filter( 'poly_community_nav_items', array( $this, 'nav_item' ), 10, 2 );
            add_action( 'template_redirect', array( $this, 'own_profile_messages' ), 5 );
            add_filter( 'poly_community_messages_unread', array( $this, 'unread' ), 10, 2 );
            add_filter( 'bp_better_messages_page', array( $this, 'messages_page_url' ), 10, 2 );
            add_filter( 'better_messages_login_url', array( $this, 'login_url' ), 5 );
            add_filter( 'better_messages_profile_location', array( $this, 'profile_location' ) );
            add_action( 'admin_init', array( $this, 'admin_init' ) );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_variables' ) );
            add_filter( 'better_messages_rest_thread_item', array( $this, 'thread_item' ), 20 );
            add_filter( 'better_messages_design_overrides', array( $this, 'design_overrides' ) );
            add_filter( 'better_messages_design_dark_mode', array( $this, 'dark_mode' ) );
            add_filter( 'better_messages_auto_away_minutes', array( $this, 'auto_away_minutes' ) );
            add_filter( 'better_messages_auto_away_members', array( $this, 'auto_away_members' ) );

            add_filter( 'better_messages_can_send_message', array( $this, 'can_send_message' ), 10, 3 );
            add_action( 'better_messages_before_new_thread', array( $this, 'before_new_thread' ), 10, 2 );
            add_action( 'better_messages_before_message_send', array( $this, 'message_words' ), 10, 2 );
            add_action( 'better_messages_before_message_edit', array( $this, 'message_edit_words' ), 10, 2 );
            add_filter( 'better_messages_can_add_participant', array( $this, 'can_add_participant' ), 10, 3 );
            add_filter( 'better_messages_can_invite', array( $this, 'can_invite' ), 10, 2 );
            add_filter( 'better_messages_call_create_custom_error', array( $this, 'call_error' ), 10, 3 );
            add_filter( 'better_messages_private_call_allowed_error', array( $this, 'private_call_error' ), 10, 4 );
            add_filter( 'better_messages_search_user_sql_condition', array( $this, 'search_sql' ), 10, 4 );
            add_filter( 'better_messages_search_user_results', array( $this, 'search_results' ), 10, 3 );
            add_filter( 'better_messages_predefined_suggestions_user_ids', array( $this, 'suggestions' ), 10 );
            add_filter( 'better_messages_message_targets', array( $this, 'message_targets' ), 10, 2 );
            add_filter( 'better_messages_notification_recipients', array( $this, 'notification_recipients' ), 10, 2 );
            add_action( 'poly_community_blocked', array( $this, 'block_changed' ), 10, 2 );
            add_action( 'poly_community_unblocked', array( $this, 'block_changed' ), 10, 2 );

            add_filter( 'better_messages_friends_active', array( $this, 'friends_active' ) );
            add_filter( 'better_messages_get_friends', array( $this, 'get_friends' ), 10, 2 );
            add_filter( 'better_messages_user_has_friends', array( $this, 'user_has_friends' ), 10, 2 );
            add_filter( 'better_messages_is_friends', array( $this, 'is_friends' ), 10, 3 );
            add_filter( 'better_messages_search_friends', array( $this, 'search_friends' ), 10, 3 );
            add_filter( 'better_messages_followers_active', array( $this, 'followers_active' ) );
            add_filter( 'better_messages_is_followers', array( $this, 'is_followers' ), 10, 3 );
            add_filter( 'better_messages_friends_labels', array( $this, 'friends_labels' ) );

            add_filter( 'poly_community_messaging_active', array( $this, 'active' ) );
            add_filter( 'poly_community_messaging_messages_here', array( $this, 'messages_here' ) );
            add_filter( 'poly_community_messaging_users_lists_on', array( $this, 'users_lists_on' ) );
            add_filter( 'poly_community_messaging_widgets_url', array( $this, 'widgets_url' ) );
            add_filter( 'poly_community_messaging_messages_url', array( $this, 'seam_messages_url' ), 10, 2 );
            add_filter( 'poly_community_messaging_message_url', array( $this, 'seam_message_url' ), 10, 2 );
            add_filter( 'poly_community_messaging_start_url', array( $this, 'seam_start_url' ), 10, 2 );
            add_filter( 'poly_community_messaging_message_button', array( $this, 'seam_message_button' ), 10, 3 );
            add_filter( 'poly_community_messaging_call_urls', array( $this, 'seam_call_urls' ), 10, 2 );
            add_filter( 'poly_community_messaging_call_button', array( $this, 'seam_call_button' ), 10, 4 );
            add_filter( 'poly_community_messaging_may_call', array( $this, 'seam_may_call' ), 10, 3 );
            add_filter( 'poly_community_messaging_messenger', array( $this, 'messenger_html' ), 10, 2 );
            add_filter( 'poly_community_messaging_messenger_in_file', array( $this, 'messenger_in_file' ) );
            add_filter( 'poly_community_messaging_conversations', array( $this, 'conversations_html' ) );
            add_filter( 'poly_community_messaging_private_conversations', array( $this, 'seam_private_conversations' ), 10, 3 );
            add_filter( 'poly_community_json_move_key', array( $this, 'move_key' ) );

            require_once __DIR__ . '/poly-community-spaces.php';
            require_once __DIR__ . '/poly-community-kits.php';
            require_once __DIR__ . '/poly-community-statuses.php';
            require_once __DIR__ . '/poly-community-stories.php';

            Better_Messages_Poly_Community_Spaces::instance();
            Better_Messages_Poly_Community_Kits::instance();
            Better_Messages_Poly_Community_Statuses::instance();
            Better_Messages_Poly_Community_Stories::instance();
        }

        public function profile( $user_id )
        {
            $user_id = (int) $user_id;

            if ( $user_id <= 0 || ! function_exists( 'Poly_Community' ) || ! class_exists( 'Poly_Community_Profiles' ) ) {
                return null;
            }

            $profiles = Poly_Community()->profiles ?? null;

            if ( ! $profiles || ! method_exists( $profiles, 'get_primary_for_user' ) ) {
                return null;
            }

            $profile = $profiles->get_primary_for_user( $user_id );

            if ( ! $profile || Poly_Community_Profiles::STATUS_ACTIVE !== (int) $profile->status ) {
                return null;
            }

            return $profile;
        }

        public function profile_name( $user_id )
        {
            $profile = $this->profile( $user_id );

            return $profile ? trim( (string) $profile->display_name ) : '';
        }

        public function rest_user_item( $item, $user_id, $include_personal = false )
        {
            $name = $this->profile_name( $user_id );

            if ( '' !== $name ) {
                $item['name'] = Better_Messages()->functions->sanitize_display_name( $name );
            }

            return $item;
        }

        public function display_name( $name, $user_id )
        {
            $profile_name = $this->profile_name( $user_id );

            return '' !== $profile_name ? $profile_name : $name;
        }

        public function friends_active( $active )
        {
            return $active || Poly_Community()->relationships->friends_on();
        }

        public static function widget_sources()
        {
            if ( self::stands_down() ) {
                return null;
            }

            $addon  = self::instance();
            $labels = $addon->friends_labels( array() );

            return array(
                'friends'      => isset( Poly_Community()->relationships ) && Poly_Community()->relationships->friends_on(),
                'spaces'       => $addon->space_chats(),
                'friendsLabel' => isset( $labels['tab'] ) ? (string) $labels['tab'] : '',
            );
        }

        public static function auto_away()
        {
            if ( self::stands_down() || ! isset( Poly_Community()->settings['awayAfter'] ) ) {
                return null;
            }

            $settings = Poly_Community()->settings;

            return array(
                'minutes' => max( 0, min( 240, (int) $settings['awayAfter'] ) ),
                'members' => isset( $settings['awayAfterMembers'] ) && in_array( (string) $settings['awayAfterMembers'], array( '1', 'on' ), true ),
            );
        }

        public function auto_away_minutes( $minutes )
        {
            $poly = self::auto_away();

            return null === $poly ? $minutes : $poly['minutes'];
        }

        public function auto_away_members( $on )
        {
            $poly = self::auto_away();

            return null === $poly ? $on : $poly['members'];
        }

        public function widgets_url()
        {
            return admin_url( 'admin.php?page=better-messages#/appearance/widgets' );
        }

        public function carry_space_chats_mini()
        {
            $settings = isset( Poly_Community()->settings ) && is_array( Poly_Community()->settings ) ? Poly_Community()->settings : array();

            if ( ! isset( $settings['bmSpaceChatsMini'] ) ) {
                return;
            }

            $keys   = array( 'POLYminiGroupsEnable', 'POLYcombinedGroupsEnable', 'POLYmobileGroupsEnable' );
            $loaded = get_option( 'bp-better-chat-settings', false );

            if ( ! is_array( $loaded ) || array_intersect_key( $loaded, array_flip( $keys ) ) ) {
                return;
            }

            $stored = method_exists( 'WordPlus_SDK', 'stored_option' ) ? WordPlus_SDK::stored_option( 'bp-better-chat-settings', null ) : $loaded;

            if ( is_wp_error( $stored ) || ! is_array( $stored ) || array_intersect_key( $stored, array_flip( $keys ) ) ) {
                return;
            }

            $take = array_fill_keys( $keys, 'on' === $settings['bmSpaceChatsMini'] ? '1' : '0' );

            update_option( 'bp-better-chat-settings', array_merge( $stored, $take ) );

            if ( isset( Better_Messages()->settings ) && is_array( Better_Messages()->settings ) ) {
                Better_Messages()->settings = array_merge( Better_Messages()->settings, $take );
            }

            if ( function_exists( 'Better_Messages_Options' ) && is_array( Better_Messages_Options()->settings ) ) {
                Better_Messages_Options()->settings = array_merge( Better_Messages_Options()->settings, $take );
            }
        }

        public function friends_labels( $labels )

        {
            if ( ! Poly_Community()->relationships->friends_on() || ! Poly_Community_Wording()->connections() ) {
                return $labels;
            }

            return array_merge( (array) $labels, array(
                'tab'      => _x( 'Connections', 'Better Messages friends tab', 'poly-community' ),
                'search'   => _x( 'Search connections…', 'Better Messages friends list', 'poly-community' ),
                'empty'    => _x( 'No connections yet', 'Better Messages friends list', 'poly-community' ),
                'notFound' => _x( 'No connections found', 'Better Messages friends list', 'poly-community' ),
            ) );
        }

        public function followers_active( $active )

        {
            return $active || Poly_Community()->relationships->follows_on();
        }

        public function get_friends( $friends, $user_id )

        {
            $profile = Poly_Community()->profiles->get_primary_for_user( (int) $user_id );

            if ( ! $profile || ! Poly_Community()->relationships->friends_on() ) {
                return $friends;
            }

            $ids = Poly_Community()->relationships->friend_ids( $profile->id, 500 );
            Poly_Community()->profiles->load( $ids );

            foreach ( $ids as $id ) {
                $friend = Poly_Community()->profiles->get( $id );
                if ( $friend && $friend->wp_user_id && Poly_Community_Profiles::STATUS_ACTIVE === (int) $friend->status ) {
                    $friends[] = Better_Messages()->functions->rest_user_item( (int) $friend->wp_user_id );
                }
            }

            return $friends;
        }

        public function user_has_friends( $has, $user_id )

        {
            if ( $has || ! Poly_Community()->relationships->friends_on() ) {
                return $has;
            }

            $profile = Poly_Community()->profiles->get_primary_for_user( (int) $user_id );

            return $profile && $profile->connection_count > 0;
        }

        public function is_friends( $friends, $user_id_1, $user_id_2 )

        {
            if ( $friends ) {
                return $friends;
            }

            $one = Poly_Community()->profiles->get_primary_for_user( (int) $user_id_1 );
            $two = Poly_Community()->profiles->get_primary_for_user( (int) $user_id_2 );

            return $one && $two && Poly_Community_Relationships::FRIENDS === Poly_Community()->relationships->friendship( $one->id, $two->id );
        }

        public function is_followers( $follows, $user_id_1, $user_id_2 )

        {
            if ( $follows ) {
                return $follows;
            }

            $one = Poly_Community()->profiles->get_primary_for_user( (int) $user_id_1 );
            $two = Poly_Community()->profiles->get_primary_for_user( (int) $user_id_2 );

            return $one && $two && Poly_Community()->relationships->is_following( $one->id, $two->id );
        }

        public function search_friends( $result, $search, $user_id )

        {
            global $wpdb;

            $profile = Poly_Community()->profiles->get_primary_for_user( (int) $user_id );

            if ( ! $profile || ! Poly_Community()->relationships->friends_on() || '' === trim( (string) $search ) ) {
                return $result;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT `p`.`wp_user_id` FROM `{$wpdb->poly_relationships}` `r`
                 JOIN `{$wpdb->poly_profiles}` `p` ON `p`.`id` = `r`.`to_profile_id` AND `p`.`status` = 1
                 WHERE `r`.`from_profile_id` = %d AND `r`.`type_id` = %d AND `r`.`status` = 2 AND `p`.`wp_user_id` IS NOT NULL
                   AND ( `p`.`display_name` LIKE %s OR `p`.`handle` LIKE %s )
                 LIMIT 10",
                $profile->id,
                Poly_Community()->functions->registry_id( 'relationship_type', 'friend' ),
                '%' . $wpdb->esc_like( $search ) . '%',
                $wpdb->esc_like( $search ) . '%'
            ) );

            return array_values( array_unique( array_merge( (array) $result, array_map( 'intval', $ids ) ) ) );
        }

        public function home_views( $views )

        {
            if ( $this->messages_here() ) {
                $views[] = 'messages';
            }
            return $views;
        }

        public function layout_views( $views )

        {
            if ( $this->messages_here() ) {
                $views['messages'] = array( _x( 'Messages', 'Template', 'poly-community' ), _x( 'Better Messages’ messenger, at /messages/ under the community.', 'Template', 'poly-community' ) );
            }
            return $views;
        }

        public function messages_url( $thread_id = 0 )

        {
            if ( ! $this->active() || ! is_user_logged_in() ) {
                return '';
            }

            if ( ! $thread_id && $this->messages_here() ) {
                return Poly_Community()->routes->view_url( 'messages' );
            }

            return (string) Better_Messages()->functions->get_user_messages_url( get_current_user_id(), $thread_id ? (int) $thread_id : null );
        }

        public function messages_page_url( $url, $user_id = 0 )

        {
            if ( null !== $url || ! $this->messages_here() ) {
                return $url;
            }

            if ( Better_Messages()->notifications->is_sending_notifications() ) {
                return Better_Messages()->functions->redirect_to_messages_link( Better_Messages()->notifications->get_sending_thread_id() );
            }

            return Poly_Community()->routes->view_url( 'messages' );
        }

        public function login_url( $url )

        {
            return $this->messages_here() ? wp_login_url( Poly_Community()->routes->view_url( 'messages' ) ) : $url;
        }

        public function profile_location( $location )
        {
            if ( '' !== $location || ! apply_filters( 'poly_community_messages_in_community', true ) ) {
                return $location;
            }

            return _x( 'Poly Community', 'Better Messages group type', 'poly-community' );
        }

        public function admin_init()

        {
            if ( $this->messages_here() && isset( Better_Messages()->hooks ) ) {
                remove_action( 'admin_notices', array( Better_Messages()->hooks, 'admin_notice' ) );
            }
        }

        public function nav_item( $items, $route )

        {
            $url = $this->messages_url();

            if ( '' === $url ) {
                return $items;
            }

            $item = array(
                'id'     => 'messages',
                'label'  => _x( 'Messages', 'Navigation', 'poly-community' ),
                'icon'   => 'messages',
                'url'    => $url,
                'active' => 'messages' === $route['view'],
                'badge'  => 'messages',
            );

            $at = count( $items );
            foreach ( $items as $i => $existing ) {
                if ( isset( $existing['id'] ) && 'spaces' === $existing['id'] ) {
                    $at = $i + 1;
                }
            }
            array_splice( $items, $at, 0, array( $item ) );

            return $items;
        }

        public function own_profile_messages()

        {
            if ( ! $this->active() || ! is_user_logged_in() ) {
                return;
            }

            $route   = Poly_Community()->routes->current();
            $profile = $route['profile'] ?? null;

            if ( 'messages' !== ( $route['tab'] ?? '' ) || ! $profile || (int) $profile->wp_user_id !== get_current_user_id() ) {
                return;
            }

            $url = $this->messages_url();

            if ( '' !== $url ) {
                wp_safe_redirect( $url );
                exit;
            }
        }

        public function unread( $count, $user_id )

        {
            global $wpdb;

            if ( ! $this->active() || ! $user_id ) {
                return $count;
            }

            if ( 'conversations' === Better_Messages()->settings['unreadCounter'] ) {
                return (int) Better_Messages()->functions->get_total_threads_for_user( (int) $user_id, 'unread' );
            }

            return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE( SUM( `unread_count` ), 0 ) FROM %i WHERE `user_id` = %d AND `is_deleted` = 0', bm_get_table( 'recipients' ), $user_id ) );
        }

        public function messenger_html( $html = '', $in_file = false )

        {
            if ( ! $this->active() || ! is_user_logged_in() ) {
                return '';
            }

            $shell = $this->on_messages() ? ' data-poly-shell' : '';
            $key   = $in_file ? 'poly-messenger' : 'poly-messenger-' . Poly_Community()->functions->random_key( 10 );

            return '<div class="poly-messenger" data-wp-ignore data-poly-cache="no"' . $shell . ' data-wp-key="' . esc_attr( $key ) . '">'
                . Better_Messages()->functions->get_page( array( 'host_sized' => true ) )
                . '</div>';
        }

        public function messenger_in_file( $in_file )
        {
            return $this->messages_here() ? true : $in_file;
        }

        private function on_messages()
        {
            $route = Poly_Community()->routes->current();

            return $this->messages_here() && 'messages' === ( $route['view'] ?? '' ) && empty( $route['profile'] ) && empty( $route['space'] );
        }

        public function conversations_html()
        {
            if ( ! $this->active() || ! is_user_logged_in() || ! method_exists( Better_Messages()->functions, 'get_conversations_layout' ) ) {
                return '';
            }

            return (string) Better_Messages()->functions->get_conversations_layout( 420 );
        }

        private function private_others( $thread_id, $user_id )
        {
            if ( 'thread' !== Better_Messages()->functions->get_thread_type( (int) $thread_id ) ) {
                return array();
            }

            return array_values( array_diff( array_map( 'intval', (array) Better_Messages()->functions->get_recipients_ids( (int) $thread_id ) ), array( (int) $user_id ) ) );
        }

        public function before_new_thread( &$args, &$errors )
        {
            $why = Poly_Community()->messaging->closed_between( (int) Better_Messages()->functions->get_current_user_id(), isset( $args['recipients'] ) ? (array) $args['recipients'] : array() );

            if ( '' !== $why ) {
                $errors['poly_community'] = $why;
            }

            $this->message_words( $args, $errors );
        }

        public function message_words( &$args, &$errors )
        {
            $sender = isset( $args['sender_id'] ) ? (int) $args['sender_id'] : (int) Better_Messages()->functions->get_current_user_id();
            $text   = preg_replace( '/<!--.*?-->/s', '', (string) ( $args['content'] ?? '' ) );
            $words  = Poly_Community()->moderation->words_in( array( (string) ( $args['subject'] ?? '' ), (string) $text ), $sender );

            if ( $words['refused'] ) {
                $errors['poly_community_words'] = Poly_Community()->moderation->refused( $words['refused'] )->get_error_message();
            } elseif ( $words['held'] && array_key_exists( 'is_pending', $args ) ) {
                $args['is_pending'] = 1;
            }
        }

        public function message_edit_words( &$args, &$errors )
        {
            $words = Poly_Community()->moderation->words_in( array( (string) ( $args['content'] ?? '' ) ), (int) ( $args['sender_id'] ?? 0 ) );

            if ( $words['refused'] ) {
                $errors['poly_community_words'] = Poly_Community()->moderation->refused( $words['refused'] )->get_error_message();
            }
        }

        public function can_add_participant( $can, $thread_id, $user_id )
        {
            return $can && '' === Poly_Community()->messaging->closed_between( (int) $user_id, $this->private_others( $thread_id, $user_id ) );
        }

        public function can_invite( $can, $user_id )
        {
            return $can && ! Poly_Community()->moderation->is_suspended( (int) $user_id );
        }

        public function call_error( $error, $thread_id, $user_id )
        {
            return '' !== (string) $error ? $error : Poly_Community()->messaging->closed_between( (int) $user_id, $this->private_others( $thread_id, $user_id ) );
        }

        public function private_call_error( $error, $thread_id, $user_id, $target )
        {
            return '' !== (string) $error ? $error : Poly_Community()->messaging->closed_between( (int) $user_id, array( (int) $target ) );
        }

        public function search_sql( $sql, $ids, $search, $user_id )
        {
            $hidden = Poly_Community()->messaging->hidden_of( $user_id );

            if ( $hidden ) {
                $sql   = (array) $sql;
                $sql[] = 'AND `ID` NOT IN (' . implode( ',', $hidden ) . ')';
            }

            return $sql;
        }

        public function search_results( $ids, $search, $user_id )

        {
            return array_values( array_diff( array_map( 'intval', (array) $ids ), Poly_Community()->messaging->hidden_of( $user_id ) ) );
        }

        public function suggestions( $ids )

        {
            if ( ! is_array( $ids ) || ! $ids ) {
                return $ids;
            }

            return array_values( array_diff( array_map( 'intval', $ids ), Poly_Community()->messaging->hidden_of( Better_Messages()->functions->get_current_user_id() ) ) );
        }

        public function message_targets( $targets, $message )
        {
            $hidden = is_object( $message ) && isset( $message->sender_id ) ? Poly_Community()->messaging->hidden_of( $message->sender_id ) : array();

            if ( ! $hidden || ! is_array( $targets ) ) {
                return $targets;
            }

            foreach ( array( 'personal', 'mentioned' ) as $key ) {
                if ( isset( $targets[ $key ] ) ) {
                    $targets[ $key ] = array_values( array_diff( array_map( 'intval', (array) $targets[ $key ] ), $hidden ) );
                }
            }

            if ( ! empty( $targets['reply'] ) && in_array( (int) $targets['reply'], $hidden, true ) ) {
                $targets['reply'] = 0;
            }

            return $targets;
        }

        public function notification_recipients( $ids, $message )
        {
            $hidden = is_object( $message ) && isset( $message->sender_id ) ? Poly_Community()->messaging->hidden_of( $message->sender_id ) : array();

            return $hidden ? array_values( array_diff( array_map( 'intval', (array) $ids ), $hidden ) ) : $ids;
        }

        public function block_changed( $user_id, $other )
        {
            if ( ! $this->active() ) {
                return;
            }

            foreach ( (array) Better_Messages()->functions->find_existing_threads( (int) $user_id, (int) $other ) as $thread_id ) {
                // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                do_action( 'better_messages_thread_updated', (int) $thread_id );
                do_action( 'better_messages_info_changed', (int) $thread_id );
                // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            }
        }

        public function message_button_html( $profile, $size = '' )

        {
            $url = $this->message_url( $profile );

            if ( '' === $url ) {
                return '';
            }

            $user_id = (int) $profile->wp_user_id;

            return '<a class="poly-btn poly-btn-secondary' . ( 'sm' === $size ? ' poly-btn-sm' : '' ) . ' poly-message-button bm-lc-button bm-no-loader bm-lc-user-' . $user_id . '" href="' . esc_url( $url ) . '">'
                . poly_icon( 'messages', 16 ) . esc_html_x( 'Message', 'Button', 'poly-community' ) . '</a>';
        }

        public function calls_enabled( $kind )

        {
            if ( ! $this->active() ) {
                return false;
            }

            $on = method_exists( Better_Messages()->functions, 'can_use_premium_code' ) && Better_Messages()->functions->can_use_premium_code()
                && '1' === (string) Better_Messages()->settings[ 'audio' === $kind ? 'audioCalls' : 'videoCalls' ];

            return (bool) apply_filters( 'poly_community_bm_calls', $on, 'audio' === $kind ? 'audio' : 'video' );
        }

        public function may_call( $from, $to )
        {
            $functions = Better_Messages()->functions;

            if ( $functions->role_list_active( 'restrictCalls' ) && $functions->role_list_restricts( 'restrictCalls', (int) $from ) ) {
                return false;
            }

            return ! $functions->is_calls_only_friends()
                || user_can( (int) $from, 'manage_options' )
                || user_can( (int) $to, 'manage_options' )
                || (bool) $functions->is_friends( (int) $from, (int) $to );
        }

        private function draws_for_all()
        {
            return is_callable( array( 'Poly_Community_Json_Moves', 'for_all' ) ) && Poly_Community_Json_Moves::for_all();
        }

        public function call_url( $user_id, $kind )
        {
            return add_query_arg( array( 'fast-call' => '', 'to' => (int) $user_id, 'type' => 'audio' === $kind ? 'audio' : 'video' ), home_url( '/' ) );
        }

        public function call_urls( $profile )
        {
            $out = array();

            if ( ! $profile || empty( $profile->wp_user_id ) || ! is_user_logged_in() || (int) $profile->wp_user_id === get_current_user_id() ) {
                return $out;
            }

            foreach ( array( 'video', 'audio' ) as $kind ) {
                if ( $this->calls_enabled( $kind ) ) {
                    $out[ $kind ] = $this->call_url( (int) $profile->wp_user_id, $kind );
                }
            }

            return $out && Poly_Community()->messaging->may_message( get_current_user_id(), (int) $profile->wp_user_id ) && $this->may_call( get_current_user_id(), (int) $profile->wp_user_id ) ? $out : array();
        }

        public function call_button_html( $profile, $kind, $size = '' )

        {
            if ( ! $this->calls_enabled( $kind ) || ! is_user_logged_in() || empty( $profile->wp_user_id ) || (int) $profile->wp_user_id === get_current_user_id() || ! Poly_Community()->messaging->may_message( get_current_user_id(), (int) $profile->wp_user_id ) ) {
                return '';
            }

            if ( ! $this->draws_for_all() && ! $this->may_call( get_current_user_id(), (int) $profile->wp_user_id ) ) {
                return '';
            }

            $user_id = (int) $profile->wp_user_id;
            $url     = $this->call_url( $user_id, $kind );
            $label   = 'audio' === $kind ? _x( 'Audio call', 'Button', 'poly-community' ) : _x( 'Video call', 'Button', 'poly-community' );

            return '<a class="poly-btn poly-btn-secondary poly-btn-icon' . ( 'sm' === $size ? ' poly-btn-sm' : '' ) . ' poly-call-button bm-pm-button bm-no-loader bm-no-style ' . ( 'audio' === $kind ? 'audio-call' : 'video-call' ) . ' bm-user-' . $user_id . '"'
                . ' href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '" data-poly-tooltip="' . esc_attr( $label ) . '">'
                . poly_icon( 'audio' === $kind ? 'phone' : 'video', 18 ) . '</a>';
        }

        public function script_variables( $vars )

        {
            if ( ! is_array( $vars ) ) {
                return $vars;
            }

            if ( $this->messages_here() && Poly_Community()->routes->is_community_request() ) {
                $vars['autoFullScreen'] = '1';
                $vars['hPBE']           = '0';
            }

            $messaging = Poly_Community()->messaging;
            if ( $this->messages_here() && ! is_admin() && method_exists( $messaging, 'own_screen' ) ) {
                $vars['ownScreen'] = $messaging->own_screen();
            }

            if ( $this->in_theme() && ! is_admin() ) {
                $vars['fullScreen']     = '0';
                $vars['maximizeToPage'] = '1';
            }

            if ( Poly_Community()->relationships->friends_on() ) {
                $vars = $this->tab_switches( $vars, 'Friends' );
            }

            if ( ! $this->space_chats() ) {
                return $vars;
            }

            $vars['groupsLabel'] = _x( 'Spaces', 'Better Messages groups', 'poly-community' );

            return $this->tab_switches( $vars, 'Groups' );
        }

        private function tab_switches( $vars, $tab )
        {
            foreach ( array( 'mini', 'combined', 'mobile' ) as $bar ) {
                if ( '1' === (string) ( Better_Messages()->settings[ 'POLY' . $bar . $tab . 'Enable' ] ?? '0' ) ) {
                    $vars[ $bar . $tab ] = '1';
                }
            }

            return $vars;
        }

        public function thread_item( $item )
        {
            if ( is_array( $item ) && isset( $item['permissions'] ) && is_array( $item['permissions'] ) && $this->in_theme() ) {
                $item['permissions']['canMinimize'] = false;
            }

            return $item;
        }

        private function in_theme()
        {
            return isset( Poly_Community()->site_look ) && Poly_Community()->site_look->on();
        }

        public function dark_mode( $mode )
        {
            if ( 'community' !== Poly_Community()->settings['bmColors'] || is_admin() || ! Poly_Community()->site_look->on() ) {
                return $mode;
            }

            $scheme = Poly_Community()->design->scheme();

            if ( 'auto' === $scheme ) {
                return defined( 'REST_REQUEST' ) && REST_REQUEST ? $mode : 'auto';
            }

            return 'dark' === $scheme ? 'always' : 'never';
        }

    

        private $palette = null;

        public function design_overrides( $overrides )

        {
            if ( 'community' !== Poly_Community()->settings['bmColors'] || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
                return $overrides;
            }

            if ( class_exists( 'Better_Messages_Design' ) && Better_Messages_Design::instance()->is_preview_mode() ) {
                return $overrides;
            }

            if ( null === $this->palette ) {
                $this->palette = array();

                $schemes = array(
                    'light' => Poly_Community()->design->resolve( 'light' ),
                    'dark'  => Poly_Community()->design->resolve( 'dark' ),
                );

                foreach ( $schemes as $scope => $ours ) {
                    $pick = function ( $name, $from = null ) use ( $ours, $schemes ) {
                        $set = $from ? $schemes[ $from ] : $ours;
                        return isset( $set[ '--poly-color-' . $name ] ) ? (string) $set[ '--poly-color-' . $name ] : '';
                    };

                    $self = 'dark' === $scope ? 'light' : null;

                    $this->palette[ $scope ] = array_filter( array(
                        '--bm-color-accent'            => $pick( 'accent' ),
                        '--bm-color-bg'                => $pick( 'surface' ),
                        '--bm-color-inbox-bg'          => $pick( 'surface' ),
                        '--bm-color-text-primary'      => $pick( 'text' ),
                        '--bm-color-border'            => $pick( 'border' ),
                        '--bm-color-border-subtle'     => $pick( 'border' ),
                        '--bm-color-bg-hover'          => $pick( 'hover' ),
                        '--bm-color-bubble-self-bg'    => $pick( 'accent', $self ),
                        '--bm-color-bubble-self-text'  => $pick( 'text-on-accent', $self ),
                        '--bm-color-bubble-other-bg'   => $pick( 'hover' ),
                        '--bm-color-bubble-other-text' => $pick( 'text' ),
                        '--bm-color-toast-bg'          => $pick( 'toast-bg' ),
                        '--bm-color-toast-text'        => $pick( 'toast-text' ),
                        '--bm-color-toast-border'      => $pick( 'dark' === $scope ? 'border' : 'toast-bg' ),
                    ) );
                }
            }

            $overrides = is_array( $overrides ) ? $overrides : array();

            foreach ( $this->palette as $scope => $colors ) {
                $overrides[ $scope ] = array_merge( isset( $overrides[ $scope ] ) && is_array( $overrides[ $scope ] ) ? $overrides[ $scope ] : array(), $colors );
            }

            return $overrides;
        }

        public function user_item( $item, $user_id )

        {
            $profile = (int) $user_id > 0 ? Poly_Community()->profiles->get_primary_for_user( (int) $user_id ) : null;

            if ( ! $profile || Poly_Community_Profiles::STATUS_ACTIVE !== (int) $profile->status ) {
                return $item;
            }

            $item['url'] = Poly_Community()->profiles->url( $profile );

            if ( ! empty( $profile->avatar_key ) ) {
                $item['avatar'] = Poly_Community()->profiles->avatar_url( $profile, 's' );
            } elseif ( 'initials' === Poly_Community()->settings['avatarFallback'] ) {
                $item['avatar'] = Poly_Community()->profiles->placeholder_url( $profile );
            }

            return $item;
        }

        public function is_verified( $verified, $user_id )
        {
            if ( $verified || (int) $user_id <= 0 ) {
                return $verified;
            }

            $profile = Poly_Community()->profiles->get_primary_for_user( (int) $user_id );

            return $profile && Poly_Community_Profiles::STATUS_ACTIVE === (int) $profile->status && ( (int) $profile->flags & Poly_Community_Profiles::FLAG_VERIFIED ) > 0;
        }

        public function verified_changed( $profile_id, $user_id )
        {
            if ( (int) $user_id > 0 ) {
                do_action( 'better_messages_user_updated', (int) $user_id );
            }
        }

        public function profile_changed( $profile_id, $changes = array() )
        {
            if ( ! array_intersect_key( (array) $changes, array( 'display_name' => 1, 'avatar_key' => 1 ) ) ) {
                return;
            }

            $profile = Poly_Community()->profiles->get( (int) $profile_id );

            if ( $profile && (int) $profile->wp_user_id > 0 ) {
                do_action( 'better_messages_user_updated', (int) $profile->wp_user_id );
            }
        }

        public function active()
        {
            return function_exists( 'Better_Messages' ) && isset( Better_Messages()->functions, Better_Messages()->settings );
        }

        public function messages_here()
        {
            $here = $this->active() && '0' === (string) Better_Messages()->settings['chatPage'];

            return (bool) apply_filters( 'poly_community_messages_in_community', $here );
        }

        private function space_chats()
        {
            return Poly_Community()->messaging->space_chats();
        }

        public function users_lists_on()
        {
            if ( ! $this->active() ) {
                return false;
            }

            foreach ( array( 'miniUsersEnable', 'combinedUsersEnable', 'mobileUsersEnable' ) as $key ) {
                if ( '1' === (string) ( Better_Messages()->settings[ $key ] ?? '0' ) ) {
                    return true;
                }
            }

            return false;
        }

        public function message_url( $profile )
        {
            if ( ! $this->active() || ! is_user_logged_in() || empty( $profile->wp_user_id ) || (int) $profile->wp_user_id === get_current_user_id() || ! Poly_Community()->messaging->may_message( get_current_user_id(), (int) $profile->wp_user_id ) ) {
                return '';
            }

            return $this->start_url( $profile );
        }

        public function start_url( $profile )
        {
            if ( ! $this->active() || ! $profile || empty( $profile->wp_user_id ) ) {
                return '';
            }

            $user_id = (int) $profile->wp_user_id;

            if ( '1' === (string) Better_Messages()->settings['fastStart'] ) {
                return add_query_arg( array( 'to' => $user_id, 'scrollToContainer' => '', 'bm-fast-start' => 1 ), home_url( '/' ) );
            }

            return (string) Better_Messages()->functions->private_message_link( $user_id );
        }

        public function can_send_message( $allowed, $user_id, $thread_id )
        {
            global $bp_better_messages_restrict_send_message;

            if ( $allowed && Poly_Community()->access->missing( (int) $user_id, 'message' ) ) {
                $held = (int) $user_id === get_current_user_id() ? Poly_Community()->access->requirement_check( 'message' ) : true;
                if ( is_wp_error( $held ) ) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    $bp_better_messages_restrict_send_message['poly_community'] = $held->get_error_message();
                }
                return false;
            }

            $type = Better_Messages()->functions->get_thread_type( $thread_id );

            if ( $allowed ) {
                $why = Poly_Community()->messaging->closed_between( (int) $user_id, 'thread' === $type ? (array) Better_Messages()->functions->get_recipients_ids( (int) $thread_id ) : array() );

                if ( '' !== $why ) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    $bp_better_messages_restrict_send_message['poly_community'] = $why;
                    return false;
                }
            }

            if ( 'group' !== $type ) {
                return $allowed;
            }

            return Better_Messages_Poly_Community_Spaces::instance()->can_send_in_space( $allowed, $user_id, $thread_id );
        }


        public function seam_messages_url( $default, $thread_id = 0 )
        {
            return $this->messages_url( (int) $thread_id );
        }

        public function seam_message_url( $default, $profile )
        {
            return $this->message_url( $profile );
        }

        public function seam_start_url( $default, $profile )
        {
            return $this->start_url( $profile );
        }

        public function seam_message_button( $default, $profile, $size = '' )
        {
            return $this->message_button_html( $profile, $size );
        }

        public function seam_call_urls( $default, $profile )
        {
            return $this->call_urls( $profile );
        }

        public function seam_call_button( $default, $profile, $kind = 'video', $size = '' )
        {
            return $this->call_button_html( $profile, $kind, $size );
        }

        public function seam_may_call( $may, $from, $to )
        {
            return $may && $this->may_call( $from, $to );
        }

        public function move_key( $key )
        {
            if ( ! $this->active() ) {
                return $key;
            }

            $settings = array();
            foreach ( (array) Better_Messages()->settings as $name => $value ) {
                if ( ! preg_match( '/key|secret|token|password/i', (string) $name ) ) {
                    $settings[ $name ] = $value;
                }
            }
            ksort( $settings );

            $licensed = method_exists( Better_Messages()->functions, 'can_use_premium_code' ) && Better_Messages()->functions->can_use_premium_code();

            return $key . '|better-messages:' . md5( (string) wp_json_encode( array( $settings, $licensed ) ) );
        }

        public function seam_private_conversations( $default, $user_id, $limit = 20 )
        {
            global $wpdb;

            if ( ! $this->active() || ! function_exists( 'bm_get_table' ) ) {
                return $default;
            }

            $recipients = bm_get_table( 'recipients' );
            $threads    = bm_get_table( 'threads' );
            $messages   = bm_get_table( 'messages' );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = Poly_Community()->functions->read( $wpdb->prepare(
                "SELECT `r`.`thread_id`, COUNT( `m`.`id` ) AS `n`, MAX( `m`.`date_sent` ) AS `last_at`
                 FROM `{$recipients}` `r` JOIN `{$threads}` `t` ON `t`.`id` = `r`.`thread_id` AND `t`.`type` = 'thread'
                 LEFT JOIN `{$messages}` `m` ON `m`.`thread_id` = `r`.`thread_id`
                 WHERE `r`.`user_id` = %d
                 GROUP BY `r`.`thread_id` ORDER BY `last_at` DESC LIMIT %d",
                (int) $user_id, (int) $limit
            ) );

            if ( is_wp_error( $rows ) ) {
                return array();
            }

            $ids    = array_map( 'intval', wp_list_pluck( $rows, 'thread_id' ) );
            $people = $ids ? Poly_Community()->functions->read( $wpdb->prepare(
                "SELECT `thread_id`, `user_id` FROM `{$recipients}` WHERE `thread_id` IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND `user_id` <> %d',
                array_merge( $ids, array( (int) $user_id ) )
            ) ) : array();
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            $with = array();

            foreach ( is_wp_error( $people ) ? array() : $people as $row ) {
                $with[ (int) $row->thread_id ][] = (int) $row->user_id;
            }

            $out = array();

            foreach ( $rows as $row ) {
                $out[] = array(
                    'users'   => $with[ (int) $row->thread_id ] ?? array(),
                    'count'   => (int) $row->n,
                    'last_at' => (string) $row->last_at,
                );
            }

            return $out;
        }
    }
}
