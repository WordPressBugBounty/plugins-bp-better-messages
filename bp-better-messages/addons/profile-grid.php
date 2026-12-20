<?php
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Better_Messages_Profile_Grid' ) ){

    class Better_Messages_Profile_Grid
    {

        public static function instance()
        {

            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Profile_Grid();
            }

            return $instance;
        }

        public function __construct()
        {
            add_filter('pm_profile_tabs', array( $this, 'profile_tab') );

            add_action('profile_magic_profile_tab_link', array( $this, 'profile_tab_link' ), 10, 5 );
            add_action('profile_magic_profile_tab_content', array( $this, 'profile_tab_content'), 10, 2 );

            if( Better_Messages()->settings['chatPage'] === '0' ) {
                add_filter('bp_better_messages_page', array($this, 'message_page_url'), 10, 2);
            }

            add_filter('better_messages_rest_user_item', array( $this, 'custom_user_meta' ), 20, 3 );

            if( Better_Messages()->settings['PGuserListButton'] === '1' ) {
                add_action( 'pm_additional_message_button_html', array( $this, 'member_card_button' ), 10, 1 );
            }

            add_action( 'added_user_meta', array( $this, 'on_status_changed' ), 10, 4 );
            add_action( 'updated_user_meta', array( $this, 'on_status_changed' ), 10, 4 );
            add_filter( 'better_messages_user_can_connect', array( $this, 'can_connect' ), 10, 2 );

            add_action('admin_init', array( $this, 'admin_init' ) );
        }

        public static function has_own_messages(){
            if( ! class_exists( 'PM_DBhandler' ) ) return false;

            return (string) ( new PM_DBhandler() )->get_global_option_value( 'pm_enable_private_messaging', '1' ) === '1';
        }

        public function can_connect( $can_connect, $user_id ){
            if( ! $can_connect || (int) $user_id <= 0 ) return $can_connect;

            if( (string) get_user_meta( (int) $user_id, 'rm_user_status', true ) === '1' ) return false;

            return $can_connect;
        }

        public function on_status_changed( $meta_id, $user_id, $meta_key, $status ){
            if( $meta_key !== 'rm_user_status' ) return;
            if( ! isset( Better_Messages()->websocket ) || ! Better_Messages()->websocket ) return;

            $user_id = (int) $user_id;

            if( (string) $status === '1' ) {
                Better_Messages()->websocket->revoke_user( $user_id, 'profile-grid' );
            } else {
                Better_Messages()->websocket->restore_user( $user_id, 'profile-grid' );
                Better_Messages()->websocket->check_user_access( $user_id );
            }
        }

        private function message_link( $user_id, $attributes = '' ){
            $user_id = (int) $user_id;

            if( Better_Messages()->settings['PGforceMiniChat'] === '1' && is_user_logged_in() ) {
                $attributes .= ' class="bm-pm-button open-mini-chat bm-no-style bm-no-loader" data-user-id="' . $user_id . '"';
            }

            return '<a' . $attributes . ' href="' . esc_url( Better_Messages()->functions->private_message_link( $user_id ) ) . '">'
                . esc_html_x( 'Message', 'ProfileGrid Integration', 'bp-better-messages' ) . '</a>';
        }

        public function member_card_button( $user_id ){
            if( ! is_user_logged_in() || (int) $user_id === Better_Messages()->functions->get_current_user_id() ) return;

            echo '<div class="pm-user-card-title pm-dbfl pm-pad10 bm-pg-card-message">' . $this->message_link( $user_id ) . '</div>';
        }

        public function get_user_profile_url( $user_id ){
            $pmrequests = new PM_request;
            $url = $pmrequests->pm_get_user_profile_url( $user_id );
            return $url;
        }
        function custom_user_meta( $item, $user_id, $include_personal ){
            $user = get_userdata( $user_id );
            if( ! $user ) return $item;

            $pmrequests = new PM_request;

            $item['url'] = $this->get_user_profile_url( $user_id );

            $avatarid = $pmrequests->profile_magic_get_user_field_value( $user_id, 'pm_user_avatar' );

            if ( isset( $avatarid ) && $avatarid != '' ) {
                $pm_avatar = wp_get_attachment_image_src( $avatarid);
                if ( ! empty( $pm_avatar ) ) {
                    $item['avatar'] = $pm_avatar[0];
                }
            }

            return $item;
        }

        public function admin_init(){
            remove_action( 'admin_notices', array( Better_Messages()->hooks, 'admin_notice') );
        }

        public function message_page_url( $url, $user_id ){
            $pmrequests = new PM_request;
            return $pmrequests->pm_get_user_profile_url( $user_id );
        }

        public function profile_tab_content( $uid, $primary_gid ){
            if(  (int) $uid === Better_Messages()->functions->get_current_user_id() ) {
                echo '<div id="bm-pg-messages" class="pm-dbfl pg-profile-tab-content bm-pg-messages-tab" style="display: none">';
                echo Better_Messages()->functions->get_page();
                ?>
                <script type="text/javascript">
                    var button = document.getElementById('bm-pg-messages-link');

                    button.addEventListener('click', function(){
                        let clickToOpen = document.querySelector('#bm-pg-messages .bm-mobile-tap')
                        if( clickToOpen ) clickToOpen.click()
                    });

                    document.addEventListener('better-messages-autoscroll', function(){
                        var button = document.getElementById('bm-pg-messages-link')
                        if( button ) button.click();
                    })
                </script>
                <?php
                echo '</div>';
            }
        }

        public function profile_tab_link( $id, $tab, $uid, $gid, $primary_gid ){
            if( $id === 'bm-messages' && (int) $uid === Better_Messages()->functions->get_current_user_id()  ){
                echo '<li class="pm-profile-tab pm-pad10 bm-message-tab"><a class="pm-dbfl" id="bm-pg-messages-link" href="#bm-pg-messages">'
                    . _x('Messages', 'ProfileGrid Integration', 'bp-better-messages') .
                    " " . do_shortcode('[better_messages_unread_counter hide_when_no_messages="1" preserve_space="0"]') .
                    '</a><div class="pm-border-slide"></div></li>';
            } else if( $id === 'bm-messages' && Better_Messages()->settings['PGprofilePMButton'] === '1' ) {
                echo '<div class="pm-difr pm-pad20">' . $this->message_link( $uid, ' id="message_user"' ) . '</div>';
            }
            return $id;
        }

        public function profile_tab( $tabs ){
            $item = [
                'id'     => 'bm-messages',
                'title'  => _x('Messages', 'ProfileGrid Integration', 'bp-better-messages'),
                'status' => '1',
                'class'  => 'bm-message-tab'
            ];

            if( isset( $tabs['pg-groups'] ) ) {
                $tabs = Better_Messages()->functions->array_insert_after('pg-groups', $tabs, 'bm-messages', $item);
            } else {
                $tabs['bm-messages'] = $item;
            }

            return $tabs;
        }
    }
}

