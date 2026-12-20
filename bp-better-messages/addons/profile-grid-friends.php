<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Profile_Grid_Friends' ) ){

    class Better_Messages_Profile_Grid_Friends
    {
        const FRIENDS = 2;

        private $friends = [];

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Profile_Grid_Friends();
            }

            return $instance;
        }

        public static function is_available(){
            return defined( 'PROGRID_PLUGIN_VERSION' ) && (string) get_option( 'pm_friends_panel', '0' ) === '1';
        }

        public function __construct(){
            if( Better_Messages()->settings['PGenableFriends'] !== '1' || ! self::is_available() ) return;

            add_filter( 'better_messages_friends_active', array( $this, 'enabled' ) );
            add_filter( 'better_messages_get_friends', array( $this, 'get_friends' ), 10, 2 );
            add_filter( 'better_messages_user_has_friends', array( $this, 'user_has_friends' ), 10, 2 );
            add_filter( 'better_messages_is_friends', array( $this, 'is_friends' ), 10, 3 );
            add_filter( 'better_messages_search_friends', array( $this, 'search_friends' ), 10, 3 );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_variables' ) );

            if( Better_Messages()->settings['PGonlyFriendsMode'] === '1' ){
                add_filter( 'better_messages_only_friends_mode', array( $this, 'enabled' ) );
                add_filter( 'better_messages_can_send_message', array( $this, 'disable_non_friends_reply' ), 10, 3 );
                add_action( 'better_messages_before_new_thread', array( $this, 'disable_start_thread_for_non_friends' ), 15, 2 );
            }
        }

        public function enabled( $val ){
            return true;
        }

        private function table(){
            static $table = null;

            if( is_null( $table ) ) $table = ( new Profile_Magic_Activator() )->get_db_table_name( 'FRIENDS' );

            return $table;
        }

        public function get_friends_ids( $user_id ){
            global $wpdb;

            $user_id = (int) $user_id;

            if( $user_id <= 0 ) return [];

            if( ! isset( $this->friends[ $user_id ] ) ){
                $this->friends[ $user_id ] = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT `users`.`ID`
                    FROM `{$this->table()}` `friends`
                    INNER JOIN `{$wpdb->users}` `users` ON `users`.`ID` = IF( `friends`.`user1` = %d, `friends`.`user2`, `friends`.`user1` )
                    LEFT JOIN `{$wpdb->usermeta}` `status` ON `status`.`user_id` = `users`.`ID` AND `status`.`meta_key` = 'rm_user_status'
                    WHERE `friends`.`status` = %d
                    AND ( `friends`.`user1` = %d OR `friends`.`user2` = %d )
                    AND `users`.`ID` != %d
                    AND ( `status`.`meta_value` IS NULL OR `status`.`meta_value` != '1' )
                    ORDER BY `users`.`display_name`",
                    $user_id, self::FRIENDS, $user_id, $user_id, $user_id
                ) ) );
            }

            return $this->friends[ $user_id ];
        }

        public function is_friends( $is_friends, $user_id_1, $user_id_2 ){
            global $wpdb;

            $user_id_1 = (int) $user_id_1;
            $user_id_2 = (int) $user_id_2;

            if( $is_friends || $user_id_1 <= 0 || $user_id_2 <= 0 ) return $is_friends;

            return (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT `id` FROM `{$this->table()}`
                WHERE `status` = %d AND ( ( `user1` = %d AND `user2` = %d ) OR ( `user1` = %d AND `user2` = %d ) )
                LIMIT 1",
                self::FRIENDS, $user_id_1, $user_id_2, $user_id_2, $user_id_1
            ) );
        }

        public function get_friends( $friends, $user_id ){
            foreach( $this->get_friends_ids( $user_id ) as $friend_id ){
                $friends[] = Better_Messages()->functions->rest_user_item( $friend_id );
            }

            return $friends;
        }

        public function user_has_friends( $has, $user_id ){
            return $has || count( $this->get_friends_ids( $user_id ) ) > 0;
        }

        public function search_friends( $result, $search, $user_id ){
            global $wpdb;

            $friends = $this->get_friends_ids( $user_id );

            if( count( $friends ) === 0 ) return $result;

            $like = '%' . $wpdb->esc_like( $search ) . '%';

            $found = $wpdb->get_col( $wpdb->prepare(
                "SELECT `ID` FROM `{$wpdb->users}`
                WHERE ( `user_nicename` LIKE %s OR `display_name` LIKE %s )
                AND `ID` IN (" . implode( ',', $friends ) . ")
                LIMIT 0, 10",
                $like, $like
            ) );

            return array_merge( $result, array_map( 'intval', $found ) );
        }

        public function script_variables( $script_variables ){
            $widgets = [
                'PGminiFriendsEnable'     => 'miniFriends',
                'PGcombinedFriendsEnable' => 'combinedFriends',
                'PGmobileFriendsEnable'   => 'mobileFriends'
            ];

            foreach( $widgets as $setting => $variable ){
                if( Better_Messages()->settings[ $setting ] === '1' ) $script_variables[ $variable ] = '1';
            }

            return $script_variables;
        }

        public function disable_start_thread_for_non_friends( &$args, &$errors ){
            if( current_user_can( 'manage_options' ) ) return;

            if( ! is_array( $errors ) ) $errors = [];

            if( count( $errors ) > 0 ) return;

            $current_user_id = Better_Messages()->functions->get_current_user_id();
            $not_friends     = [];

            foreach( (array) $args['recipients'] as $recipient ){
                $recipient = (int) $recipient;

                if( $recipient <= 0 || $recipient === $current_user_id || ! get_userdata( $recipient ) ) continue;

                if( ! $this->is_friends( false, $current_user_id, $recipient ) ){
                    $not_friends[] = Better_Messages()->functions->get_name( $recipient );
                }
            }

            if( count( $not_friends ) > 0 ){
                $errors[] = sprintf( __( '%s not on your friends list', 'bp-better-messages' ), implode( ', ', $not_friends ) );
            }
        }

        public function disable_non_friends_reply( $allowed, $user_id, $thread_id ){
            if( ! $allowed || Better_Messages()->functions->get_thread_type( $thread_id ) !== 'thread' ) return $allowed;

            $others = Better_Messages()->functions->get_recipients( $thread_id );

            unset( $others[ $user_id ] );

            if( count( $others ) !== 1 ) return $allowed;

            $friend_id = (int) key( $others );

            if( $friend_id < 0 || user_can( $user_id, 'manage_options' ) || user_can( $friend_id, 'manage_options' ) ) return $allowed;

            if( $this->is_friends( false, $user_id, $friend_id ) ) return $allowed;

            global $bp_better_messages_restrict_send_message;
            $bp_better_messages_restrict_send_message['friendship_needed'] = __( 'You must become friends to send messages', 'bp-better-messages' );

            return false;
        }
    }
}
