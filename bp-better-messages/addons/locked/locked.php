<?php
defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'Better_Messages_Locked_Wallet', false ) ) :

    interface Better_Messages_Locked_Wallet {

        public function sells();

        public function seller( $member );

        public function shows();

        public function offer( array $sale );

        public function ticket( array $sale );

        public function take( array $sale, callable $open );

        public function look( $ticket );

        public function stands( $ticket );

        public function back( $ticket );

        public function quiet();

        public function many( $member );

        public function payers( $member, $days );

        public function takes( $member, array $people );

        public function reaches( $member, $person );
    }

endif;

if ( ! interface_exists( 'Better_Messages_Locked_Payments', false ) ) :

    interface Better_Messages_Locked_Payments {

        public function money( $seller, array $coins );

        public function begin( array $sale, $way, array $sent );

        public function payment( $ticket );

        public function waiting( array $tickets );
    }

endif;

if ( ! class_exists( 'Better_Messages_Locked' ) ) :

    class Better_Messages_Locked {

        const DB_VERSION = 3.21;
        const META       = 'locked_id';
        const TEASER     = 200;
        const HIDDEN     = 10000;
        const FILES      = 20;
        const RECENT = 30;
        const TASK   = 'better_messages_locked_job';
        const AGAIN = 'again';
        const USED = 'better_messages_locked_used';
        const PAID = 'better_messages_locked_money';
        const NO_ORDER = 'pay:';
        const BACK = 'bm_paid';

        private $sending = null;

        private $known = array();

        private $sellers = array();

        private $to_many = array();

        private $money = array();

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Locked();
            }

            return $instance;
        }

        public function __construct() {
            add_filter( 'better_messages_rest_message_meta', array( $this, 'message_meta' ), 10, 4 );
            add_filter( 'better_messages_rest_message_user_fields', array( $this, 'message_user_fields' ), 10, 5 );
            add_filter( 'better_messages_rest_thread_item', array( $this, 'thread_item' ), 30, 5 );
            add_filter( 'bp_better_messages_script_variable', array( $this, 'script_vars' ) );
            add_filter( 'bp_better_messages_pre_format_message', array( $this, 'notice_text' ), 6, 3 );
            add_action( 'better_messages_before_message_edit', array( $this, 'before_message_edit' ), 5, 2 );
            add_filter( 'better_messages_can_forward_message', array( $this, 'can_forward' ), 10, 2 );
            add_action( 'better_messages_message_pending', array( $this, 'mark_held' ), 7, 1 );
            add_action( 'better_messages_before_message_delete', array( $this, 'message_deleted' ), 10, 1 );
            add_action( 'deleted_user', array( $this, 'member_deleted' ) );
            add_action( 'init', array( $this, 'register_task' ) );
            add_action( self::TASK, array( $this, 'work' ) );
            add_action( 'rest_api_init', array( $this, 'routes' ) );
            add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporter' ) );
            add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'eraser' ) );
        }

        public function installed() {
            return (float) get_option( 'better_messages_2_db_version', 0 ) >= self::DB_VERSION;
        }

        public function wallet() {
            $wallet = apply_filters( 'better_messages_locked_wallet', null );

            return $wallet instanceof Better_Messages_Locked_Wallet ? $wallet : null;
        }

        public function payments() {
            $wallet = $this->wallet();

            return $wallet instanceof Better_Messages_Locked_Payments ? $wallet : null;
        }

        public function files() {
            return Better_Messages_Locked_Files::instance();
        }

        private static function no( $code, $text, $status = 409, array $more = array() ) {
            return new WP_Error( $code, $text, array( 'status' => $status ) + $more );
        }

        private static function sign_in() {
            return self::no( 'locked_sign_in', _x( 'Log in to open this.', 'Locked messages', 'bp-better-messages' ), 401,
                array( 'actions' => array( array( 'do' => 'sign_in', 'text' => _x( 'Log in', 'Paid calls', 'bp-better-messages' ), 'url' => wp_login_url() ) ) ) );
        }

        public static function unsure() {
            return self::no( 'locked_unsure', _x( 'This can’t be opened right now. Nothing was charged. Try again in a moment.', 'Locked messages', 'bp-better-messages' ), 503 );
        }

        public static function gone() {
            return self::no( 'locked_gone', _x( 'This is no longer offered.', 'Locked messages', 'bp-better-messages' ), 410 );
        }

        private static function rows( $sql, ...$values ) {
            global $wpdb;

            $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ) );

            return '' === (string) $wpdb->last_error && is_array( $rows ) ? $rows : null;
        }

        private static function with_item() {
            return 'SELECT s.*,i.state,i.why,i.hidden,i.buyer,i.request FROM ' . bm_get_table( 'locked_sends' ) . ' s JOIN ' . bm_get_table( 'locked_items' ) . ' i ON i.id=s.item';
        }

        public function forget() {
            $this->known   = array();
            $this->sellers = array();
            $this->to_many = array();
            $this->money   = array();
            $this->files()->forget();
        }

        public function send_of( $message_id ) {
            return (int) $message_id > 0 ? (int) Better_Messages()->functions->get_message_meta( (int) $message_id, self::META, true ) : 0;
        }

        public function is_locked( $message_id ) {
            return (int) $message_id ? 0 < $this->send_of( $message_id ) : null !== $this->sending;
        }

        public function sent( $send_id ) {
            $send_id = (int) $send_id;

            if ( $send_id < 1 || ! $this->installed() ) {
                return null;
            }

            if ( ! array_key_exists( 's' . $send_id, $this->known ) ) {
                $rows = self::rows( self::with_item() . ' WHERE s.id=%d', $send_id );

                if ( null === $rows ) {
                    return false;
                }

                $this->known[ 's' . $send_id ] = $rows ? $this->typed( $rows[0] ) : null;
            }

            return $this->known[ 's' . $send_id ];
        }

        public function ahead( array $message_ids, $reader ) {
            $sends = array_unique( array_filter( array_map( array( $this, 'send_of' ), $message_ids ) ) );
            $new   = array_filter( $sends, function ( $send ) { return ! array_key_exists( 's' . $send, $this->known ); } );

            if ( count( $sends ) < 2 || ! $this->installed() ) {
                return;
            }

            $rows = $new ? self::rows( self::with_item() . ' WHERE s.id IN (' . implode( ',', array_fill( 0, count( $new ), '%d' ) ) . ')', ...array_values( $new ) ) : array();

            if ( null === $rows ) {
                return;
            }

            $this->known += array_fill_keys( array_map( static function ( $send ) { return 's' . $send; }, $new ), null );

            foreach ( $rows as $row ) {
                $this->known[ 's' . $row->id ] = $this->typed( $row );
            }

            $of    = array_filter( array_map( function ( $send ) { return $this->known[ 's' . $send ]; }, $sends ) );
            $items = array_values( array_unique( array_column( $of, 'item' ) ) );
            $this->files()->ahead( $items );
            $this->money_ahead( $of );

            $asked = array();

            foreach ( $of as $send ) {
                foreach ( array( $send->seller !== (int) $reader ? (int) $reader : 0, $this->other_there( $send ) ) as $member ) {
                    $key = 'm' . $send->item . ':' . $member;

                    if ( $member > 0 && ! isset( $this->known[ $key ] ) ) {
                        $asked[ $key ] = array( $send->item, $member );
                    }
                }
            }

            if ( $asked ) {
                $of_these = array_values( array_unique( array_column( $asked, 0 ) ) );
                $members  = array_values( array_unique( array_column( $asked, 1 ) ) );
                $rows     = self::rows( 'SELECT * FROM ' . bm_get_table( 'locked_opened' ) . ' WHERE item IN (' . implode( ',', array_fill( 0, count( $of_these ), '%d' ) ) . ') AND member IN ('
                    . implode( ',', array_fill( 0, count( $members ), '%d' ) ) . ')', ...$of_these, ...$members );

                if ( null === $rows ) {
                    return;
                }

                $this->known += array_fill_keys( array_keys( $asked ), array() );

                foreach ( $rows as $row ) {
                    $row = $this->typed( $row );
                    $this->known[ 'm' . $row->item . ':' . $row->member ][ $row->file ] = $row;
                }
            }

            $whole = array_filter( $of, function ( $send ) { return ! isset( $this->known[ 'o' . $send->item ] ) && $this->written( $send, $this->other_there( $send ) )['all']; } );
            $whole = array_values( array_unique( array_column( $whole, 'item' ) ) );
            $rows  = $whole ? self::rows( 'SELECT item FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE item IN (' . implode( ',', array_fill( 0, count( $whole ), '%d' ) ) . ') GROUP BY item HAVING MIN(id)<>MAX(id)', ...$whole ) : null;

            if ( null !== $rows ) {
                $more = array_map( 'intval', array_column( $rows, 'item' ) );

                foreach ( $whole as $item ) {
                    $this->known[ 'o' . $item ] = ! in_array( $item, $more, true );
                }
            }
        }

        private function typed( $row ) {
            foreach ( array( 'id', 'item', 'blog_id', 'seller', 'buyer', 'request', 'thread_id', 'message_id', 'many', 'price', 'created_at', 'member', 'file', 'send', 'try', 'whole', 'asked_at', 'opened_at', 'closed_at' ) as $key ) {
                if ( isset( $row->$key ) ) {
                    $row->$key = (int) $row->$key;
                }
            }

            if ( isset( $row->prices ) ) {
                $prices      = json_decode( (string) $row->prices, true );
                $row->prices = array_map( 'intval', is_array( $prices ) ? $prices : array() );
            }

            return $row;
        }

        public function mine( $item, $member ) {
            $key = 'm' . (int) $item . ':' . (int) $member;

            if ( ! isset( $this->known[ $key ] ) ) {
                $rows = self::rows( 'SELECT * FROM ' . bm_get_table( 'locked_opened' ) . ' WHERE item=%d AND member=%d', $item, $member );

                if ( null === $rows ) {
                    return null;
                }

                $this->known[ $key ] = array();

                foreach ( $rows as $row ) {
                    $row = $this->typed( $row );
                    $this->known[ $key ][ $row->file ] = $row;
                }
            }

            return $this->known[ $key ];
        }

        private function standing( $item, $member ) {
            $rows   = $this->mine( $item, $member );
            $open   = $rows;
            $wallet = $this->wallet();

            if ( null === $rows ) {
                return null;
            }

            foreach ( $rows as $file => $row ) {
                $asks   = $wallet && 'open' === $row->state && ! $row->request && get_current_blog_id() === $row->blog_id && ( ! self::is_money( $row->ticket ) || $this->payments() );
                $stands = $asks ? $wallet->stands( $row->ticket ) : 'open' === $row->state;

                if ( null === $stands ) {
                    return null;
                }

                if ( ! $stands ) {
                    unset( $open[ $file ] );
                }
            }

            return self::held( $rows, $open );
        }

        public function item( $item ) {
            $rows = $this->installed() ? self::rows( 'SELECT id AS item,blog_id,seller,state FROM ' . bm_get_table( 'locked_items' ) . ' WHERE id=%d', $item ) : array();

            return null === $rows ? false : ( $rows ? $this->typed( $rows[0] ) : null );
        }

        private static function held( array $rows, array $open ) {
            $all     = $open[0] ?? null;
            $without = array();

            foreach ( $all && $all->price < $all->whole ? array_diff_key( $rows, $open ) : array() as $file => $row ) {
                if ( 'open' === $row->state || ( 'returned' === $row->why ? $row->closed_at : $row->asked_at ) >= $all->opened_at ) {
                    $without[] = $file;
                }
            }

            $whole = $all || ( $open && array_sum( array_column( $open, 'price' ) ) >= min( array_column( $open, 'whole' ) ) );

            return array( 'all' => $whole && ! $without, 'open' => $open, 'without' => $without );
        }

        public static function got( array $has, $file ) {
            return $has['all'] || isset( $has['open'][ $file ] ) || ( isset( $has['open'][0] ) && ! in_array( $file, $has['without'], true ) );
        }

        private static function left( $send, array $has ) {
            if ( $has['without'] ) {
                return array_sum( array_intersect_key( $send->prices, array_flip( $has['without'] ) ) );
            }

            $open  = $has['open'];
            $whole = $open ? min( $send->price, min( array_column( $open, 'whole' ) ) ) : $send->price;

            return max( 0, $whole - array_sum( array_column( $open, 'price' ) ) );
        }

        private function readable( $message, $member ) {
            $functions = Better_Messages()->functions;

            return $message && 0 === (int) $message->is_pending && $functions->is_thread_participant( $member, (int) $message->thread_id )
                && $functions->check_access( (int) $message->thread_id, $member ) && $functions->can_read_chat_messages( (int) $message->thread_id, $member )
                && ! Better_Messages()->hooks->is_view_restricted( $member );
        }

        public function card( $send ) {
            $files  = $this->files()->shown( $send );
            $wallet = $this->wallet();
            $priced = ! $wallet || $wallet->shows();
            $money  = $priced ? $this->card_money( $send ) : array();
            $whole  = Better_Messages()->hooks->is_whole();

            if ( ! $whole && self::in_app() ) {
                $priced = $priced && empty( $money['only'] );
                $money  = array();
            } elseif ( ! empty( $money['only'] ) ) {
                $files = array_map( static function ( $file ) use ( $money ) { return isset( $money['money'][ $file['id'] ] ) ? $file : array( 'price' => 0 ) + $file; }, $files );
            }

            if ( $whole && ( $money || ( self::took_money() && ! $send->request ) ) ) {
                $money = array( 'money' => true ) + $money;
            } elseif ( isset( $money['money'] ) ) {
                $money['money'] = (object) $money['money'];
            }

            return array(
                'send'  => $send->id,
                'state' => 'offered' === $send->state ? 'offered' : 'gone',
                'price' => $priced ? $send->price : 0,
                'text'  => '' !== (string) $send->hidden,
                'files' => $priced ? $files : array_map( static function ( $file ) { return array( 'price' => 0 ) + $file; }, $files ),
            ) + $money
              + ( $send->many ? array( 'many' => true ) : array() )
              + ( $send->request ? array( 'request' => true ) : array() )
              + $this->opened_there( $send );
        }

        private static function in_app() {
            return isset( Better_Messages()->mobile_app->auth ) && Better_Messages()->mobile_app->auth->is_mobile_app();
        }

        private function monies( $seller, array $coins ) {
            $payments = $this->payments();
            $known    = $this->money[ $seller ] ?? array( 'only' => false );
            $new      = $payments ? array_values( array_unique( array_diff( array_filter( $coins ), array_keys( $known ) ) ) ) : array();

            if ( $new ) {
                $said  = $payments->money( $seller, $new );
                $said  = is_array( $said ) ? $said : array();
                $known = array( 'only' => ! empty( $said['only'] ) ) + $known + array_map( 'strval', array_intersect_key( $said, array_flip( $new ) ) ) + array_fill_keys( $new, '' );

                $this->money[ $seller ] = $known;
            }

            return array_filter( array_intersect_key( $known, array_flip( $coins ) ), 'strlen' );
        }

        private function money_only( $seller, $coins ) {
            $this->monies( $seller, array( $coins ) );

            return ! empty( $this->money[ $seller ]['only'] );
        }

        public function earns( $seller, array $coins ) {
            $payments = self::in_app() ? null : $this->payments();

            return ! $payments || ! $this->monies( $seller, $coins ) ? null : ( is_callable( array( $payments, 'earns' ) ) ? (string) $payments->earns( $seller ) : '' );
        }

        private static function prices_of( $send ) {
            return array_merge( array( $send->price ), array_values( $send->prices ), array_map( static function ( $price ) use ( $send ) { return max( 0, $send->price - $price ); }, array_values( $send->prices ) ) );
        }

        private function money_ahead( array $sends ) {
            $coins = array();

            foreach ( $this->payments() ? $sends : array() as $send ) {
                if ( 'offered' === $send->state && ! $send->request ) {
                    $coins[ $send->seller ] = array_merge( $coins[ $send->seller ] ?? array(), self::prices_of( $send ) );
                }
            }

            foreach ( $coins as $seller => $prices ) {
                $this->monies( $seller, $prices );
            }
        }

        private function card_money( $send ) {
            if ( 'offered' !== $send->state || $send->request || ! $this->payments() ) {
                return array();
            }

            $texts = $this->monies( $send->seller, self::prices_of( $send ) );
            $only  = $this->money_only( $send->seller, $send->price );
            $money = array();

            foreach ( array( 0 => $send->price ) + $send->prices as $file => $price ) {
                $rest = $send->price - $price;

                if ( isset( $texts[ $price ] ) && ( ! $only || ! $file || $rest < 1 || isset( $texts[ $rest ] ) ) ) {
                    $money[ $file ] = $texts[ $price ];
                }
            }

            return ( $money ? array( 'money' => $money ) : array() ) + ( $only ? array( 'only' => true ) : array() );
        }

        public function card_of( $member, $send_id ) {
            $send = $this->sent( $send_id );

            if ( ! $send || ! $this->readable( Better_Messages()->functions->get_message( $send->message_id ), $member ) || $this->send_of( $send->message_id ) !== $send->id ) {
                return false === $send ? self::unsure() : self::gone();
            }

            return array( 'card' => $this->card( $send ), 'me' => $this->state_of( $send, $member ) );
        }

        private function opened_there( $send ) {
            $has = $this->written( $send, $this->other_there( $send ) );

            if ( ! $has['all'] ) {
                return $has['open'] ? array( 'opened' => 'part' ) : array();
            }

            $alone = $this->known[ 'o' . $send->item ] ?? array() === self::rows( 'SELECT id FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE item=%d AND id<>%d LIMIT 1', $send->item, $send->id );

            return array( 'opened' => 'all' ) + ( $alone ? array( 'over' => true ) : array() );
        }

        private function other_there( $send ) {
            $functions = Better_Messages()->functions;

            if ( $send->request || 'removed' === $send->state || 'thread' !== $functions->get_thread_type( $send->thread_id ) ) {
                return 0;
            }

            $others = array_values( array_diff( array_map( 'intval', $functions->get_recipients_ids( $send->thread_id ) ), array( $send->seller ) ) );

            return 1 === count( $others ) ? $others[0] : 0;
        }

        public function message_meta( $meta, $message_id, $thread_id = 0, $content = '' ) {
            $send_id = $this->send_of( $message_id );

            if ( ! $send_id || '<!-- BM-DELETED-MESSAGE -->' === $content ) {
                return $meta;
            }

            $send = $this->sent( $send_id );
            $meta = (array) $meta;

            $meta['locked'] = $send ? $this->card( $send ) : array( 'send' => $send_id, 'state' => 'gone', 'price' => 0, 'text' => false, 'files' => array() );

            return $meta;
        }

        private function written( $send, $member ) {
            $rows = $member > 0 ? (array) $this->mine( $send->item, $member ) : array();

            return self::held( $rows, array_filter( $rows, static function ( $row ) { return 'open' === $row->state; } ) );
        }

        public function message_user_fields( $fields, $message_id, $thread_id, $user_id, $meta = array() ) {
            $send_id = (int) $user_id !== 0 && isset( ( (array) $meta )['locked'] ) ? $this->send_of( $message_id ) : 0;

            if ( $send_id ) {
                $fields['lockedMe'] = $this->state_of( $this->sent( $send_id ), (int) $user_id );
            }

            return $fields;
        }

        public function state_of( $send, $member ) {
            $team = $send && $send->seller !== $member && $this->team_decides( $send, $member ) ? array( 'team' => true ) : array();

            if ( ! $send || 'removed' === $send->state ) {
                return array( 'all' => false, 'files' => array(), 'left' => 0, 'here' => false ) + $team;
            }

            $has    = $this->written( $send, $send->seller !== $member ? $member : 0 );
            $wallet = $this->wallet();

            $here  = $wallet && $wallet->sells() && $wallet->shows();
            $left  = $here ? self::left( $send, $has ) : 0;
            $sells = $left && 'offered' === $send->state && $send->seller !== $member;
            $money = $sells && ! self::in_app() ? $this->monies( $send->seller, array( $left ) ) : array();

            if ( $sells && ! $money && ! $has['without'] && $this->money_only( $send->seller, $left ) ) {
                $here = false;
                $left = 0;
            }

            return array(
                'all'   => $send->seller === $member || $has['all'],
                'files' => $has['without'] ? $this->files_of( $send, $has ) : array_values( array_filter( array_keys( $has['open'] ) ) ),
                'left'  => $left,
                'here'  => $here,
            ) + $team + ( $money && $left !== $send->price ? array( 'money' => $money[ $left ] ) : array() )
              + ( $has['without'] ? array( 'without' => $has['without'] ) : array() )
              + ( $here && $send->seller === $member && ! $send->many && Better_Messages_Locked_Many()->can( $send ) ? array( 'many' => true ) : array() )
              + ( self::AGAIN === $send->why && $send->seller === $member ? array( 'again' => true ) : array() );
        }

        public function script_vars( $vars ) {
            $wallet = $this->wallet();

            if ( $wallet && $wallet->sells() && $wallet->shows() ) {
                $vars['lockedOpen'] = '1';
            }

            return $vars;
        }

        public function thread_item( $thread_item, $thread_id, $thread_type, $personal_data, $user_id ) {
            if ( ! isset( $thread_item['permissions'] ) || ! is_array( $thread_item['permissions'] ) ) {
                return $thread_item;
            }

            if ( ! empty( $thread_item['permissions']['canReply'] ) && true === $this->can_lock( (int) $thread_id, (int) $user_id ) && $this->wallet()->shows() ) {
                $thread_item['permissions']['canLock'] = true;
            }

            return $thread_item;
        }

        public function can_lock( $thread_id, $member ) {
            $wallet = $member > 0 ? $this->wallet() : null;

            if ( ! $wallet || ! $this->installed() || ! $wallet->sells() ) {
                return self::no( 'locked_off', _x( 'You can’t lock messages here.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            $rules = $this->seller( $member );

            if ( is_wp_error( $rules ) ) {
                return $rules;
            }

            return $this->kind_allowed( $thread_id, $member ) ? true :
                self::no( 'locked_here', _x( 'Messages can’t be locked in this conversation.', 'Locked messages', 'bp-better-messages' ), 403 );
        }

        private function seller( $member ) {
            if ( ! isset( $this->sellers[ $member ] ) ) {
                $wallet                   = $this->wallet();
                $this->sellers[ $member ] = $wallet ? $wallet->seller( $member ) : self::unsure();
            }

            return $this->sellers[ $member ];
        }

        public function sends_to_many( $seller ) {
            if ( ! isset( $this->to_many[ $seller ] ) ) {
                $wallet = $this->wallet();
                $rules  = $wallet && $wallet->shows() ? $wallet->many( $seller ) : null;

                if ( is_wp_error( $rules ) ) {
                    return false;
                }

                $this->to_many[ $seller ] = (bool) $rules;
            }

            return $this->to_many[ $seller ];
        }

        private function kind_allowed( $thread_id, $member ) {
            $functions = Better_Messages()->functions;

            if ( $thread_id < 1 || 'thread' !== $functions->get_thread_type( $thread_id ) || ! $functions->is_thread_participant( $member, $thread_id ) ||
                $functions->is_encrypted_thread( $thread_id ) ) {
                return false;
            }

            $others = array_diff( array_map( 'intval', array_keys( $functions->get_recipients( $thread_id ) ) ), array( $member ) );
            $guests = array_filter( $others, static function ( $id ) use ( $functions ) { return $id < 0 && ! $functions->is_ai_bot_user( $id ); } );

            return count( array_filter( $others, static function ( $id ) { return $id > 0; } ) ) > 0 || ( $guests && Better_Messages_Guest_Joins()->pays() );
        }

        public function send( $thread_id, $member, array $asked ) {
            $can = $this->can_lock( $thread_id, $member );

            if ( is_wp_error( $can ) ) {
                return $can;
            }

            $intent = is_string( $asked['intent'] ?? null ) ? $asked['intent'] : '';

            if ( ! preg_match( '/^[A-Za-z0-9-]{16,64}$/D', $intent ) ) {
                return self::no( 'locked_intent', _x( 'Load the page again and send it once more.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            $lock = Better_Messages()->functions->lock( 'locked_send:' . $member . ':' . $intent );

            if ( false === $lock ) {
                return self::failed();
            }

            try {
                return $this->send_once( $thread_id, $member, $intent, $asked );
            } finally {
                $this->sending = null;
                Better_Messages()->functions->unlock( $lock );
            }
        }

        private static function failed() {
            return self::no( 'locked_failed', _x( 'This couldn’t be sent. Try again.', 'Locked messages', 'bp-better-messages' ), 503 );
        }

        private function send_once( $thread_id, $member, $intent, array $asked ) {
            global $wpdb;

            $before = self::rows( self::with_item() . ' WHERE s.seller=%d AND s.intent=%s', $member, $intent );

            if ( null === $before ) {
                return self::failed();
            }

            if ( $before ) {
                $send = $this->typed( $before[0] );
                $done = $this->again( $send, $thread_id );

                if ( null !== $done ) {
                    return is_wp_error( $done ) ? $done : $this->as_sent( $send, $asked, $done );
                }

                $this->undo( $send->id );
            }

            $new = $this->checked( $member, $asked );

            if ( is_wp_error( $new ) ) {
                return $new;
            }

            $args = array(
                'sender_id'  => $member,
                'thread_id'  => $thread_id,
                'content'    => Better_Messages()->functions->filter_message_content( htmlspecialchars( $new['teaser'], ENT_NOQUOTES, 'UTF-8' ) ),
                'is_pending' => (int) Better_Messages()->moderation->is_moderation_enabled( $member, $thread_id, false ),
                'return'     => 'message_id',
                'error_type' => 'wp_error',
            );

            $held   = $this->hold_word( $new['hidden'] );
            $errors = array();

            if ( is_wp_error( $held ) ) {
                return $held;
            }

            $this->sending = array( 'text' => $new['hidden'], 'files' => $new['files'], 'held' => $held );

            Better_Messages()->functions->before_message_send_filter( $args, $errors );

            if ( $errors ) {
                $error = reset( $errors );

                return self::no( 'locked_refused', is_scalar( $error ) ? wp_strip_all_tags( (string) $error ) : _x( 'This couldn’t be sent.', 'Locked messages', 'bp-better-messages' ), 403 );
            }

            if ( $held ) {
                $args['is_pending'] = 1;
            }

            $args['points_member'] = false;
            $args['is_call']       = true;

            $send_id = $this->store( $thread_id, $member, $intent, $new );

            if ( ! $send_id ) {
                return self::failed();
            }

            $args['meta_data'] = array( self::META => $send_id );
            $args['temp_id']   = self::row_mark( self::META, $send_id );
            $message_id        = Better_Messages()->functions->new_message( $args );

            if ( is_wp_error( $message_id ) || ! $message_id ) {
                $this->undo( $send_id );

                return is_wp_error( $message_id ) ? $message_id : self::failed();
            }

            $wpdb->update( bm_get_table( 'locked_sends' ), array( 'message_id' => $message_id ), array( 'id' => $send_id ), array( '%d' ), array( '%d' ) );
            $this->forget();

            return array( 'message_id' => (int) $message_id, 'pending' => (bool) $args['is_pending'] );
        }

        private function again( $send, $thread_id ) {
            if ( $send->thread_id !== $thread_id ) {
                return self::no( 'locked_intent', _x( 'Load the page again and send it once more.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            $id = $send->message_id;

            if ( ! $id ) {
                $id = self::message_of( $send->id, $send->thread_id, $send->seller );

                if ( null === $id ) {
                    return self::failed();
                }

                $id && $this->finish( $send, $id );
            }

            $message = $id ? Better_Messages()->functions->get_message( $id ) : null;

            return $id ? array( 'message_id' => $id, 'pending' => $message && 1 === (int) $message->is_pending ) : null;
        }

        private function as_sent( $send, array $asked, array $done ) {
            $same = $this->stands_as( $send, $asked );

            if ( null === $same ) {
                return self::failed();
            }

            return $same ? $done : self::no( 'locked_sent', _x( 'It was sent before you changed it.', 'Locked messages', 'bp-better-messages' ), 409,
                array( 'price' => $send->price, 'files' => array_values( array_intersect( self::numbers( $asked ), $this->files()->of( $send->item ) ) ) ) );
        }

        public function stands_as( $send, array $asked ) {
            $files  = self::numbers( $asked );
            $prices = count( $files ) > 1 && is_array( $asked['prices'] ?? null ) ? array_filter( $asked['prices'], static function ( $one ) { return null !== $one; } ) : array();
            $there  = $this->files()->are( $send->item, $files, false !== ( $asked['blurred'] ?? true ) );

            return null === $there ? null : $there && $send->price === ( $asked['price'] ?? null ) && $send->prices == $prices &&
                self::plain( $asked['hidden'] ?? '' ) === $this->hidden( $send ) && self::plain( $asked['teaser'] ?? '' ) === Better_Messages()->encryption->open_locked( $send->teaser, $send->seller );
        }

        private static function numbers( array $asked ) {
            return is_array( $asked['files'] ?? null ) ? array_values( array_unique( array_map( 'intval', $asked['files'] ) ) ) : array();
        }

        public static function row_mark( $name, $number ) {
            return $name . '_' . (int) $number;
        }

        public static function mark( $message_id, array $meta ) {
            foreach ( $meta as $name => $value ) {
                if ( '' === (string) Better_Messages()->functions->get_message_meta( (int) $message_id, $name, true ) ) {
                    Better_Messages()->functions->update_message_meta( (int) $message_id, $name, $value );
                }
            }
        }

        public static function message_of( $send_id, $thread_id, $seller ) {
            $rows = self::rows( 'SELECT bm_message_id AS id FROM ' . bm_get_table( 'meta' ) . ' WHERE meta_key=%s AND meta_value=%s LIMIT 1', self::META, (string) $send_id );

            if ( $rows || null === $rows ) {
                return $rows ? (int) $rows[0]->id : null;
            }

            $rows = self::rows( 'SELECT id FROM ' . bm_get_table( 'messages' ) . " WHERE thread_id=%d AND sender_id=%d AND temp_id=%s AND message<>'<!-- BM-DELETED-MESSAGE -->' LIMIT 1",
                $thread_id, $seller, self::row_mark( self::META, $send_id ) );

            if ( ! $rows ) {
                return null === $rows ? null : 0;
            }

            self::mark( (int) $rows[0]->id, array( self::META => (int) $send_id ) );

            return (int) $rows[0]->id;
        }

        private function finish( $send, $message_id ) {
            global $wpdb;

            $wpdb->update( bm_get_table( 'locked_sends' ), array( 'message_id' => $message_id ), array( 'id' => $send->id ), array( '%d' ), array( '%d' ) );
            $this->forget();
            $this->changed( $send->item );
        }

        private function checked( $member, array $asked ) {
            $rules  = $this->seller( $member );
            $teaser = self::plain( $asked['teaser'] ?? '' );
            $hidden = self::plain( $asked['hidden'] ?? '' );
            $price  = $asked['price'] ?? null;
            $files  = self::numbers( $asked );
            $no     = static function ( $field, $text ) { return self::no( 'locked_field', $text, 400, array( 'field' => $field ) ); };

            if ( null === $teaser || '' === $teaser ) {
                return $no( 'teaser', _x( 'Write what everyone sees.', 'Locked messages', 'bp-better-messages' ) );
            }

            if ( mb_strlen( $teaser ) > self::TEASER ) {
                /* translators: %s: a number of characters. */
                return $no( 'teaser', sprintf( _x( 'What everyone sees can have up to %s characters.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( self::TEASER ) ) );
            }

            if ( null === $hidden || mb_strlen( $hidden ) > self::HIDDEN ) {
                /* translators: %s: a number of characters. */
                return $no( 'hidden', sprintf( _x( 'The hidden text can have up to %s characters.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( self::HIDDEN ) ) );
            }

            if ( '' === $hidden && ! $files ) {
                return $no( 'hidden', _x( 'Add a hidden text or a file.', 'Locked messages', 'bp-better-messages' ) );
            }

            if ( ! is_int( $price ) || $price < $rules['least'] || $price > $rules['most'] ) {
                return $no( 'price', sprintf(
                    /* translators: 1: the lowest price, 2: the highest price, both numbers. */
                    _x( 'Enter a price from %1$s to %2$s.', 'Locked messages', 'bp-better-messages' ), number_format_i18n( $rules['least'] ), number_format_i18n( $rules['most'] ) ) );
            }

            $prices  = $this->files()->prices( $member, $files, $asked['prices'] ?? array(), $price, $rules );
            $blurred = false !== ( $asked['blurred'] ?? true );

            return is_wp_error( $prices ) ? $prices : compact( 'teaser', 'hidden', 'price', 'files', 'prices', 'blurred' );
        }

        private static function plain( $text ) {
            if ( ! is_string( $text ) || 1 !== preg_match( '//u', $text ) ) {
                return null;
            }

            $text = str_replace( array( "\r\n", "\r" ), "\n", $text );

            return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
        }

        private function hold_word( $text ) {
            $hooks = Better_Messages()->hooks;

            if ( '' === $text || $hooks->skips_bad_words() ) {
                return false;
            }

            $words = $hooks->find_bad_words( $text );

            if ( $words ) {
                $word = Better_Messages_Bad_Words::shown( $words[0], $text );

                return self::no( 'locked_word', trim( wp_strip_all_tags( (string) Better_Messages()->settings['restrictBadWordsList'] ) . ( '' === $word ? '' : ' (“' . $word . '”)' ) ), 403, array( 'field' => 'hidden' ) );
            }

            return ! empty( $hooks->find_bad_words( $text, Better_Messages()->settings['badWordsHoldList'] ) );
        }

        public function mark_held( $message ) {
            if ( empty( $this->sending['held'] ) || ! is_object( $message ) || empty( $message->id ) ) {
                return;
            }

            $functions = Better_Messages()->functions;
            $mark      = $functions->get_message_meta( (int) $message->id, 'bm_spam', true );
            $mark      = is_array( $mark ) ? $mark : array();
            $rules     = array_values( array_unique( array_merge( (array) ( $mark['rules'] ?? array() ), array( 'locked_words' ) ) ) );

            $functions->update_message_meta( (int) $message->id, 'bm_spam', wp_slash( array( 'outcome' => 'hold', 'rules' => $rules, 'at' => time() ) + $mark ) );

            if ( ( $mark['outcome'] ?? '' ) !== 'hold' ) {
                do_action( 'better_messages_message_held', $message, $rules );
            }
        }

        public function store_for( array $two, $thread_id, $intent, $text, $files ) {
            $text  = self::plain( $text );
            $files = is_array( $files ) ? array_values( array_unique( array_map( 'intval', $files ) ) ) : array();

            if ( null === $text || mb_strlen( $text ) > self::HIDDEN ) {
                /* translators: %s: a number of characters. */
                return self::no( 'locked_field', sprintf( _x( 'The text can have up to %s characters.', 'Requests', 'bp-better-messages' ), number_format_i18n( self::HIDDEN ) ), 400, array( 'field' => 'text' ) );
            }

            if ( '' === $text && ! $files ) {
                return self::no( 'locked_field', _x( 'Write something or add a file.', 'Requests', 'bp-better-messages' ), 400, array( 'field' => 'text' ) );
            }

            $prices = $this->files()->prices( $two['maker'], $files, array(), 0, array( 'files' => self::FILES, 'least' => 0 ) );
            $words  = is_wp_error( $prices ) ? $prices : $this->hold_word( $text );

            if ( is_wp_error( $words ) ) {
                return 'locked_word' === $words->get_error_code() ? self::no( 'locked_word', $words->get_error_message(), 403, array( 'field' => 'text' ) ) : $words;
            }

            $args   = array( 'sender_id' => $two['maker'], 'thread_id' => $thread_id, 'content' => '', 'is_pending' => (int) Better_Messages()->moderation->is_moderation_enabled( $two['maker'], $thread_id ? $thread_id : null, false ) );
            $errors = array();

            if ( $this->ai_checks() ) {
                $this->sending = array( 'text' => $text, 'files' => $files, 'held' => $words );

                try {
                    Better_Messages()->ai->moderate_message_content( $args, $errors );
                } finally {
                    $this->sending = null;
                }
            }

            $why  = $words ? 'held_words' : ( empty( $args['is_pending'] ) ? '' : 'held' );
            $send = $this->store( $thread_id, $two['maker'], $intent, array( 'hidden' => $text, 'teaser' => '', 'price' => 0, 'files' => $files, 'prices' => array(), 'blurred' => false ),
                array( 'buyer' => $two['asker'], 'request' => $two['id'], 'why' => $why ) );

            return $send ? $send : self::no( 'locked_failed', _x( 'This couldn’t be stored. Try again.', 'Requests', 'bp-better-messages' ), 503 );
        }

        private function ai_checks() {
            return false !== has_action( 'better_messages_before_message_send', array( Better_Messages()->ai, 'moderate_message_content' ) );
        }

        public function checked_later() {
            return $this->ai_checks() && 'flag' === Better_Messages()->settings['aiModerationAction'];
        }

        public function holding( $words, callable $write ) {
            $this->sending = $words ? array( 'text' => '', 'files' => array(), 'held' => true ) : null;

            try {
                return $write();
            } finally {
                $this->sending = null;
            }
        }

        public function ready( $send, $file = 0 ) {
            return null !== $this->hidden( $send ) && $this->files()->ready( $send->item, $file );
        }

        private function store( $thread_id, $member, $intent, array $new, array $for = array() ) {
            global $wpdb;

            $now  = time();
            $blog = get_current_blog_id();
            $made = $wpdb->insert( bm_get_table( 'locked_items' ), $for + array(
                'blog_id' => $blog, 'seller' => $member, 'hidden' => Better_Messages()->encryption->seal_locked( $new['hidden'], $member ),
                'state' => 'offered', 'looks' => '', 'created_at' => $now, 'updated_at' => $now,
            ) );
            $item = $made ? (int) $wpdb->insert_id : 0;
            $made = $item && $wpdb->insert( bm_get_table( 'locked_sends' ), array(
                'item' => $item, 'blog_id' => $blog, 'seller' => $member, 'thread_id' => $thread_id,
                'teaser' => Better_Messages()->encryption->seal_locked( $new['teaser'], $member ), 'price' => $new['price'],
                'prices' => $new['prices'] ? wp_json_encode( $new['prices'] ) : '', 'intent' => $intent, 'created_at' => $now,
            ), array( '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%d' ) );
            $send = $made ? (int) $wpdb->insert_id : 0;

            if ( ! $send || ! $this->files()->take( $member, $new['files'], $item, $new['blurred'] ) ) {
                $this->drop_item( $item );

                return 0;
            }

            return $send;
        }

        public function undo( $send_id ) {
            $send = $this->sent( $send_id );

            if ( $send ) {
                $this->files()->release( $send->item );
                $this->drop_item( $send->item );
            }
        }

        private function drop_item( $item ) {
            global $wpdb;

            if ( $item ) {
                $wpdb->delete( bm_get_table( 'locked_opened' ), array( 'item' => $item ), array( '%d' ) );
                $wpdb->delete( bm_get_table( 'locked_sends' ), array( 'item' => $item ), array( '%d' ) );
                $wpdb->delete( bm_get_table( 'locked_items' ), array( 'id' => $item ), array( '%d' ) );
                Better_Messages_Locked_Many()->forget_item( $item );
                $this->forget();
            }
        }

        public function ai_part( $message_id = 0 ) {
            if ( '1' !== ( Better_Messages()->settings['aiModerationLocked'] ?? '1' ) ) {
                return null;
            }

            if ( ! $message_id ) {
                return $this->sending ? array( 'text' => $this->sending['text'], 'files' => $this->sending['files'] ) : null;
            }

            $send = $this->sent( $this->send_of( $message_id ) );

            return $send ? array( 'text' => $this->hidden( $send ), 'files' => $this->files()->of( $send->item ) ) : null;
        }

        private function hidden( $send ) {
            return Better_Messages()->encryption->open_locked( $send->hidden, $send->seller );
        }

        public function quote( $member, $send_id, $file = 0 ) {
            $send = $this->sent( $send_id );

            if ( false === $send ) {
                return self::unsure();
            }

            if ( ! $send || 'offered' !== $send->state || $send->seller === $member || $send->request ) {
                return self::gone();
            }

            $message = Better_Messages()->functions->get_message( $send->message_id );

            if ( $member < 1 || ! $this->readable( $message, $member ) || $this->send_of( $send->message_id ) !== $send->id ) {
                return self::gone();
            }

            $has = $this->standing( $send->item, $member );

            if ( null === $has ) {
                return self::unsure();
            }

            if ( self::got( $has, $file ) ) {
                return self::no( 'locked_have', _x( 'You already have this.', 'Locked messages', 'bp-better-messages' ) );
            }

            $lowest = $this->lowest( $send, $member );

            if ( null === $lowest ) {
                return self::unsure();
            }

            $send        = clone $send;
            $send->price = $lowest;
            $left        = self::left( $send, $has );

            if ( $file && ( ! isset( $send->prices[ $file ] ) || ! in_array( $file, $this->files()->of( $send->item ), true ) ) ) {
                return self::gone();
            }

            if ( ! $this->ready( $send, $file ) ) {
                return self::unsure();
            }

            return array(
                'send' => $send->id, 'item' => $send->item, 'file' => $file, 'member' => $member, 'seller' => $send->seller,
                'price' => $file ? min( $send->prices[ $file ], $left ) : $left, 'whole' => $left + array_sum( array_column( $has['open'], 'price' ) ), 'kind' => $this->files()->kind_of( $send, $file ),
            );
        }

        public function opens_to( $guest, $send_id, $file = 0 ) {
            $send    = $this->sent( $send_id );
            $message = $send ? Better_Messages()->functions->get_message( $send->message_id ) : null;

            if ( false === $send ) {
                return self::unsure();
            }

            if ( ! $send || 'offered' !== $send->state || $send->request || ! $this->readable( $message, $guest ) || $this->send_of( $send->message_id ) !== $send->id ||
                ( $file && ! isset( $send->prices[ $file ] ) ) ) {
                return self::gone();
            }

            return $this->wallet() && $this->ready( $send, $file ) ? true : self::unsure();
        }

        private function lowest( $send, $member ) {
            $rows = self::rows( 'SELECT MIN(s.price) AS price FROM ' . bm_get_table( 'locked_sends' ) . ' s JOIN ' . bm_get_table( 'recipients' ) . ' r ON r.thread_id=s.thread_id AND r.user_id=%d AND r.is_deleted=0
                WHERE s.item=%d AND s.message_id>0', $member, $send->item );

            return $rows ? min( $send->price, (int) ( $rows[0]->price ?? $send->price ) ) : null;
        }

        public function open( $member, $send_id, $file, $price ) {
            $wallet = $this->wallet();
            $send   = $this->sent( $send_id );

            if ( ! $send ) {
                return false === $send ? self::unsure() : self::gone();
            }

            $lock = Better_Messages()->functions->lock( 'locked_open:' . $send->item . ':' . $member );

            try {
                $this->forget();
                $sale = $this->quote( $member, $send_id, $file );

                if ( is_wp_error( $sale ) ) {
                    return 'locked_have' === $sale->get_error_code() ? true : $sale;
                }

                if ( ! $wallet ) {
                    return self::no( 'locked_off', _x( 'This can’t be opened now, as the site has turned its wallet off.', 'Locked messages', 'bp-better-messages' ) );
                }

                if ( $sale['price'] > $price ) {
                    return self::dearer( $sale );
                }

                $paid = $this->arrived( $sale, true );

                if ( null !== $paid ) {
                    return $paid;
                }

                $done = $this->buy( $wallet, $sale );
            } finally {
                $this->forget();
                Better_Messages()->functions->unlock( $lock );
            }

            if ( true === $done && $this->opened_there( $send ) ) {
                $this->look_again( $send->thread_id, $send->message_id );
            }

            return $done;
        }

        private function buy( Better_Messages_Locked_Wallet $wallet, array $sale ) {
            $sale = $this->ask( $wallet, $sale );

            if ( is_wp_error( $sale ) ) {
                return $sale;
            }

            $done = $wallet->take( $sale, function () use ( $sale ) {
                return $this->let_out( $sale );
            } );

            if ( true === $done ) {
                return true;
            }

            $this->forget();
            $has = $this->standing( $sale['item'], $sale['member'] );

            if ( $has && self::got( $has, $sale['file'] ) ) {
                self::took_money() && $wallet->look( $sale['ticket'] );

                return true;
            }

            $this->close_try( $sale, 'refused' );
            $wallet->look( $sale['ticket'] );
            $send = $this->sent( $sale['send'] );

            return $send && 'offered' !== $send->state ? self::gone() : $done;
        }

        private function ask( Better_Messages_Locked_Wallet $wallet, array $sale ) {
            global $wpdb;

            $table = bm_get_table( 'locked_opened' );
            $key   = array( $sale['item'], $sale['member'], $sale['file'] );
            $now   = time();
            $made  = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (item,member,file,blog_id,send,message_id,try,state,price,whole,ticket,asked_at)
                VALUES (%d,%d,%d,%d,%d,%d,1,'asked',%d,%d,%s,%d)", array_merge( $key, array( get_current_blog_id(), $sale['send'], $this->sent( $sale['send'] )->message_id,
                $sale['price'], $sale['whole'], $wallet->ticket( array( 'try' => 1 ) + $sale ), $now ) ) ) );
            $rows = false === $made ? null : self::rows( "SELECT * FROM $table WHERE item=%d AND member=%d AND file=%d", ...$key );

            if ( ! $rows ) {
                return self::unsure();
            }

            $row = $this->typed( $rows[0] );

            if ( ! $made ) {
                $try  = $row->try + 1;
                $next = $wpdb->query( $wpdb->prepare( "UPDATE $table SET try=%d,state='asked',price=%d,whole=%d,send=%d,message_id=%d,ticket=%s,why='',asked_at=%d,opened_at=0,closed_at=0
                    WHERE id=%d AND try=%d AND state=%s", $try, $sale['price'], $sale['whole'], $sale['send'], $this->sent( $sale['send'] )->message_id,
                    $wallet->ticket( array( 'try' => $try ) + $sale ), $now, $row->id, $row->try, $row->state ) );

                if ( ! $next ) {
                    return self::unsure();
                }

                if ( 'asked' === $row->state && self::NO_ORDER !== $row->ticket && ( ! self::is_money( $row->ticket ) || $this->payments() ) ) {
                    $wallet->look( $row->ticket );
                }

                $row->try = $try;
            }

            return array( 'row' => $row->id, 'try' => $row->try, 'ticket' => $wallet->ticket( array( 'try' => $row->try ) + $sale ) ) + $sale;
        }

        private static function dearer( array $sale ) {
            return self::no( 'price_changed', _x( 'The price has changed. Look at it again. Nothing was charged.', 'Locked messages', 'bp-better-messages' ), 409, array( 'coins' => $sale['price'] ) );
        }

        private function let_out( array $sale ) {
            global $wpdb;

            return $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='open',opened_at=%d WHERE id=%d AND try=%d AND state='asked'
                AND EXISTS (SELECT 1 FROM " . bm_get_table( 'locked_items' ) . " i WHERE i.id=%d AND i.state='offered')", time(), $sale['row'], $sale['try'], $sale['item'] ) );
        }

        private function close_try( array $sale, $why ) {
            global $wpdb;

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='closed',why=%s,closed_at=%d WHERE id=%d AND try=%d AND state='asked'", $why, time(), $sale['row'], $sale['try'] ) );
        }

        public function delivery( $member, $item, $file, $try ) {
            $rows = self::rows( 'SELECT state,try FROM ' . bm_get_table( 'locked_opened' ) . ' WHERE item=%d AND member=%d AND file=%d', $item, $member, $file );

            return null === $rows ? null : ( $rows && (int) $rows[0]->try === (int) $try ? $rows[0]->state : 'closed' );
        }

        public function paid_back( $member, $item, $file, $try, $ticket = '' ) {
            global $wpdb;

            if ( self::took_money() ) {
                $row = ( (array) $this->row( $member, $item, $file ) )[0] ?? null;

                if ( $row && self::is_money( $row->ticket ) ) {
                    $stands = '' !== $ticket ? $ticket !== $row->ticket : ( $this->payments() ? $this->wallet()->stands( $row->ticket ) : null );

                    if ( null === $stands ? $row->try !== (int) $try : $stands ) {
                        return;
                    }

                    $try = $row->try;
                }
            }

            $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='closed',why=IF((SELECT i.state FROM " . bm_get_table( 'locked_items' ) . " i WHERE i.id=%d)='removed','removed','returned'),
                closed_at=%d WHERE item=%d AND member=%d AND file=%d AND try=%d AND (state='open' OR why='team')", $item, time(), $item, $member, $file, $try ) );
            $this->forget();

            if ( $done ) {
                $this->changed( $item );
            }
        }

        public function changed( $item ) {
            foreach ( (array) self::rows( 'SELECT thread_id,message_id FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE item=%d AND message_id>0 ORDER BY id DESC LIMIT 50', $item ) as $row ) {
                $this->look_again( (int) $row->thread_id, (int) $row->message_id );
            }
        }

        private function look_again( $thread_id, $message_id ) {
            Better_Messages()->functions->update_message_update_time( $message_id );
            do_action( 'better_messages_message_meta_updated', $thread_id, $message_id, 'locked', null );
        }

        private static function took_money() {
            return isset( wp_load_alloptions()[ self::PAID ] );
        }

        private static function is_money( $ticket ) {
            return false !== strpos( (string) $ticket, '|pay:' );
        }

        private static function unread() {
            return self::no( 'locked_payment', _x( 'Your payment can’t be looked up right now. You can’t be charged twice. It opens by itself once the payment has arrived.', 'Locked messages', 'bp-better-messages' ), 503 );
        }

        private function row( $member, $item, $file ) {
            $rows = self::rows( 'SELECT * FROM ' . bm_get_table( 'locked_opened' ) . ' WHERE item=%d AND member=%d AND file=%d', $item, $member, $file );

            return null === $rows ? null : array_map( array( $this, 'typed' ), $rows );
        }

        private function holds( array $sale ) {
            $this->forget();
            $has = $this->standing( $sale['item'], $sale['member'] );

            return $has && self::got( $has, $sale['file'] );
        }

        public function pay( $member, $send_id, $file, $price, $way, array $sent ) {
            $send = $this->sent( $send_id );

            if ( ! $send ) {
                return false === $send ? self::unsure() : self::gone();
            }

            if ( ! $this->payments() || self::in_app() ) {
                return self::no( 'locked_way', _x( 'This can’t be paid for that way now. Nothing was charged.', 'Locked messages', 'bp-better-messages' ) );
            }

            $lock = Better_Messages()->functions->lock( 'locked_open:' . $send->item . ':' . $member );

            if ( false === $lock ) {
                return self::unsure();
            }

            try {
                $this->forget();
                $sale = $this->quote( $member, $send_id, $file );

                if ( is_wp_error( $sale ) ) {
                    return 'locked_have' === $sale->get_error_code() ? true : $sale;
                }

                if ( $sale['price'] > $price ) {
                    return self::dearer( $sale );
                }

                $paid = $this->arrived( $sale, false );

                if ( null !== $paid ) {
                    return $paid;
                }

                $sale = $this->ask_to_pay( $sale );

                return is_wp_error( $sale ) ? $sale : $this->begun( $sale, $this->payments()->begin( $sale, $way, $sent ) );
            } finally {
                $this->forget();
                Better_Messages()->functions->unlock( $lock );
            }
        }

        private function ask_to_pay( array $sale ) {
            global $wpdb;

            self::took_money() || add_option( self::PAID, 1, '', true );

            $table   = bm_get_table( 'locked_opened' );
            $key     = array( $sale['item'], $sale['member'], $sale['file'] );
            $now     = time();
            $message = $this->sent( $sale['send'] )->message_id;
            $made    = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (item,member,file,blog_id,send,message_id,try,state,price,whole,ticket,asked_at)
                VALUES (%d,%d,%d,%d,%d,%d,1,'asked',%d,%d,%s,%d)", array_merge( $key, array( get_current_blog_id(), $sale['send'], $message, $sale['price'], $sale['whole'], self::NO_ORDER, $now ) ) ) );
            $rows    = false === $made ? null : $this->row( $sale['member'], $sale['item'], $sale['file'] );

            if ( ! $rows ) {
                return self::unsure();
            }

            $row    = $rows[0];
            $same   = 'asked' === $row->state && ( self::NO_ORDER === $row->ticket || self::is_money( $row->ticket ) );
            $try    = $same ? $row->try : $row->try + 1;
            $ticket = $same ? $row->ticket : self::NO_ORDER;

            if ( ! $made ) {
                $next = $wpdb->query( $wpdb->prepare( "UPDATE $table SET try=%d,state='asked',price=%d,whole=%d,send=%d,message_id=%d,ticket=%s,why='',asked_at=%d,opened_at=0,closed_at=0
                    WHERE id=%d AND try=%d AND state=%s AND ticket=%s", $try, $sale['price'], $sale['whole'], $sale['send'], $message, $ticket, $now, $row->id, $row->try, $row->state, $row->ticket ) );

                $is = $next ? null : $this->row( $sale['member'], $sale['item'], $sale['file'] );

                if ( ! $next && ! ( $is && 'asked' === $is[0]->state && $is[0]->try === $try && $is[0]->ticket === $ticket ) ) {
                    return self::unsure();
                }

                if ( 'asked' === $row->state && ! $same ) {
                    $this->wallet()->look( $row->ticket );
                }
            }

            return array( 'row' => $row->id, 'try' => $try, 'ticket' => self::is_money( $ticket ) ? $ticket : $this->wallet()->ticket( array( 'try' => $try ) + $sale ) ) + $sale;
        }

        private function begun( array $sale, $begun ) {
            global $wpdb;

            $ticket = is_array( $begun ) && is_string( $begun['ticket'] ?? null ) ? $begun['ticket'] : '';

            if ( ! self::is_money( $ticket ) || strlen( $ticket ) > 190 ) {
                self::is_money( $sale['ticket'] ) || $this->close_try( $sale, 'refused' );

                return is_wp_error( $begun ) ? $begun : self::unsure();
            }

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET ticket=%s,state='asked',why='',closed_at=0 WHERE id=%d AND try=%d AND state<>'open' AND opened_at=0 AND why<>'team'",
                $ticket, $sale['row'], $sale['try'] ) );

            if ( $this->holds( $sale ) ) {
                return true;
            }

            if ( ! empty( $begun['open'] ) ) {
                return $this->became( (object) ( array( 'ticket' => $ticket ) + $sale ) );
            }

            return array( 'url' => (string) ( $begun['url'] ?? '' ), 'step' => ! empty( $begun['step'] ), 'order' => $begun['order'] ?? '' ) +
                ( isset( $begun['crypto'] ) ? array( 'crypto' => $begun['crypto'] ) : array() );
        }

        private function arrived( array $sale, $coins ) {
            foreach ( $this->begun_for( $sale['item'], $sale['member'], $sale['file'] ) as $row ) {
                $part = $row->file !== $sale['file'];

                if ( ! $part && ! $coins ) {
                    continue;
                }

                $is = $this->became( $row );

                if ( is_wp_error( $is ) || ( true === $is && ! $part ) ) {
                    return $is;
                }

                if ( true === $is ) {
                    $this->forget();
                    $now = $this->quote( $sale['member'], $sale['send'], $sale['file'] );

                    return ! is_wp_error( $now ) ? self::dearer( $now ) : ( 'locked_have' === $now->get_error_code() ? true : $now );
                }

                if ( 'waits' === $is['state'] && empty( $is['hand'] ) ) {
                    return self::no( 'locked_waits', $part ? self::part_on_its_way( $row->file ) : ( '' !== $is['said'] ? $is['said'] : self::on_its_way() ) );
                }

                if ( $part && $coins && in_array( $is['state'], array( 'waits', 'open' ), true ) && is_callable( array( $this->payments(), 'end' ) ) ) {
                    $ended = $this->payments()->end( $row->ticket );

                    if ( true !== $ended ) {
                        return is_wp_error( $ended ) ? $ended : self::unsure();
                    }
                }
            }

            return null;
        }

        private function begun_for( $item, $member, $file ) {
            $rows = self::took_money() && $this->payments() ? (array) $this->mine( $item, $member ) : array();
            $rows = array_filter( $rows, static function ( $row ) use ( $file ) {
                return 'asked' === $row->state && self::is_money( $row->ticket ) && ( $row->file === $file || ! $row->file || ! $file );
            } );

            usort( $rows, static function ( $a, $b ) use ( $file ) {
                return array( $b->file === $file, $b->asked_at, $b->id ) <=> array( $a->file === $file, $a->asked_at, $a->id );
            } );

            return $rows;
        }

        private static function on_its_way() {
            return _x( 'Your payment is on its way. It opens by itself.', 'Locked messages', 'bp-better-messages' );
        }

        private static function part_on_its_way( $file ) {
            return $file ? _x( 'Your payment for a part of this is on its way. Once it is here, you pay only for the rest, so you pay nothing twice.', 'Locked messages', 'bp-better-messages' )
                : _x( 'Your payment for everything here is on its way, and this is in it. It opens by itself, so you pay nothing twice.', 'Locked messages', 'bp-better-messages' );
        }

        private function became( $row ) {
            $payments = $this->payments();
            $is       = $payments ? $payments->payment( $row->ticket ) : null;
            $state    = is_array( $is ) ? $is['state'] ?? '' : '';
            $said     = is_array( $is ) && is_string( $is['said'] ?? null ) ? $is['said'] : '';

            if ( 'paid' === $state ) {
                $to = $this->paid_for( array( 'item' => $row->item, 'member' => $row->member, 'file' => $row->file, 'try' => $row->try, 'send' => $row->send ), $row->ticket );

                if ( null === $to ) {
                    return self::unread();
                }

                if ( 'gone' !== $to ) {
                    return true;
                }

                $state = 'team';
                $said  = _x( 'Your payment arrived, but this can’t be opened any more. The team has been told.', 'Locked messages', 'bp-better-messages' );
            }

            if ( ! in_array( $state, array( 'waits', 'open', 'ended', 'team' ), true ) ) {
                return self::unread();
            }

            $hand = 'waits' === $state && is_array( $is['hand'] ?? null ) ? array_filter( array_intersect_key( $is['hand'], array( 'text' => 1, 'page' => 1 ) ), 'is_string' ) : array();

            return array( 'state' => $state, 'said' => 'waits' === $state && '' === $said ? self::on_its_way() : $said ) + ( $hand ? array( 'hand' => $hand ) : array() );
        }

        public function payment( $member, $send_id, $file ) {
            $this->forget();
            $send = $this->sent( $send_id );

            if ( ! $send ) {
                return false === $send ? self::unread() : self::gone();
            }

            $rows = $this->mine( $send->item, $member );
            $has  = null === $rows ? null : $this->standing( $send->item, $member );
            $row  = null === $rows ? null : $rows[ $file ] ?? null;

            if ( null === $has ) {
                return self::unread();
            }

            if ( 'removed' !== $send->state && self::got( $has, $file ) ) {
                return true;
            }

            if ( $row && 'open' === $row->state && 'removed' === $send->state && self::is_money( $row->ticket ) ) {
                return array( 'state' => 'team', 'said' => _x( 'The team decides about your payment.', 'Locked messages', 'bp-better-messages' ) );
            }

            if ( ! $row || 'asked' !== $row->state ) {
                $unread = null;

                foreach ( $this->begun_for( $send->item, $member, $file ) as $other ) {
                    $is = $this->became( $other );

                    if ( true === $is && $this->holds( array( 'item' => $send->item, 'member' => $member, 'file' => $file ) ) ) {
                        return true;
                    }

                    if ( is_array( $is ) && 'waits' === $is['state'] ) {
                        return empty( $is['hand'] ) ? array( 'said' => self::part_on_its_way( $other->file ) ) + $is : $is;
                    }

                    $unread = $unread ?? ( is_wp_error( $is ) ? $is : null );
                }

                if ( $unread && ! $row ) {
                    return $unread;
                }
            }

            if ( ! $row ) {
                return $rows ? array( 'state' => 'ended', 'said' => '' ) : self::gone();
            }

            return self::is_money( $row->ticket ) ? $this->became( $row ) : array( 'state' => 'asked' === $row->state && self::NO_ORDER === $row->ticket ? 'open' : 'ended', 'said' => '' );
        }

        public function paid_for( array $row, $ticket ) {
            global $wpdb;

            list( $item, $member, $file ) = array( (int) ( $row['item'] ?? 0 ), (int) ( $row['member'] ?? 0 ), (int) ( $row['file'] ?? 0 ) );

            if ( ! $this->installed() || ! self::is_money( $ticket ) || strlen( $ticket ) > 190 ) {
                return null;
            }

            self::took_money() || add_option( self::PAID, 1, '', true );

            for ( $look = 0; $look < 3; ++$look ) {
                $this->forget();
                $is    = self::rows( "SELECT state,hidden<>'' AS text FROM " . bm_get_table( 'locked_items' ) . ' WHERE id=%d', $item );
                $rows  = $this->mine( $item, $member );
                $files = $this->files()->has( $item, $file );

                if ( null === $is || null === $rows || null === $files ) {
                    return null;
                }

                $old = $rows[ $file ] ?? null;

                if ( $old && 'open' === $old->state && $old->ticket === $ticket ) {
                    $paid = array( (int) ( $row['coins'] ?? $old->price ), (int) ( $row['whole'] ?? $old->whole ) );

                    if ( array( $old->price, $old->whole ) !== $paid ) {
                        $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET price=%d,whole=%d WHERE id=%d AND state='open' AND ticket=%s", $paid[0], $paid[1], $old->id, $ticket ) );
                        $this->forget();

                        if ( false === $done ) {
                            return null;
                        }

                        $this->changed( $item );
                    }

                    return 'open';
                }

                $there = $is && 'removed' !== $is[0]->state && ( $files || ( ! $file && (int) $is[0]->text ) );

                if ( ! $there || ! $old || ( 'closed' === $old->state && $old->opened_at > 0 && $old->ticket !== $ticket ) ) {
                    return $this->never_opens( $old, $ticket ) ? 'gone' : null;
                }

                $has = $this->standing( $item, $member );

                if ( null === $has ) {
                    return null;
                }

                if ( self::got( $has, $file ) ) {
                    return 'has';
                }

                $try  = self::NO_ORDER === $old->ticket || self::is_money( $old->ticket ) ? $old->try : $old->try + 1;
                $now  = max( array_merge( array( time() ), array_map( static function ( $one ) { return self::since( $one ) + 1; }, array_values( array_diff_key( $has['open'], array( $file => 1 ) ) ) ) ) );
                $day  = $old->ticket === $ticket ? $old->opened_at : 0;
                $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='open',try=%d,ticket=%s,price=%d,whole=%d,why='',opened_at=%d,closed_at=%d WHERE id=%d AND try=%d AND state=%s AND ticket=%s
                    AND EXISTS (SELECT 1 FROM " . bm_get_table( 'locked_items' ) . " i WHERE i.id=%d AND i.state<>'removed')",
                    $try, $ticket, (int) ( $row['coins'] ?? $old->price ), (int) ( $row['whole'] ?? $old->whole ), $day ?: $now, $day ? $now : 0, $old->id, $old->try, $old->state, $old->ticket, $item ) );
                $this->forget();

                if ( false === $done ) {
                    return null;
                }

                if ( $done ) {
                    $this->changed( $item );

                    return 'open';
                }
            }

            return null;
        }

        private static function since( $row ) {
            return '' === $row->why ? max( $row->opened_at, $row->closed_at ) : $row->opened_at;
        }

        public function twice( array $row, $ticket ) {
            $this->forget();
            $rows = $this->mine( (int) ( $row['item'] ?? 0 ), (int) ( $row['member'] ?? 0 ) );
            $mine = null === $rows ? null : $rows[ (int) ( $row['file'] ?? 0 ) ] ?? null;

            if ( ! $mine || 'open' !== $mine->state || $mine->ticket !== $ticket ) {
                return null === $rows ? null : 0;
            }

            $before = array_filter( $rows, static function ( $one ) use ( $mine ) { return 'open' === $one->state && self::since( $one ) < self::since( $mine ); } );

            return $before ? max( 0, $mine->price - max( 0, $mine->whole - array_sum( array_column( $before, 'price' ) ) ) ) : 0;
        }

        private function never_opens( $row, $ticket ) {
            global $wpdb;

            if ( ! $row || 'open' === $row->state || ( $row->opened_at > 0 && $row->ticket !== $ticket ) || ( $row->ticket === $ticket && in_array( $row->why, array( 'team', 'removed', 'decided' ), true ) ) ) {
                return true;
            }

            $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='closed',why='team',ticket=%s,closed_at=%d WHERE id=%d AND try=%d AND state=%s AND ticket=%s",
                $ticket, time(), $row->id, $row->try, $row->state, $row->ticket ) );
            $this->forget();

            if ( $done ) {
                $this->changed( $row->item );
            }

            return (bool) $done;
        }

        public function not_paid( array $row, $ticket ) {
            global $wpdb;

            $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET state='closed',why='unpaid',ticket=%s,closed_at=%d WHERE item=%d AND member=%d AND file=%d AND state='asked'
                AND (ticket=%s OR (try=%d AND ticket=%s))", $ticket, time(), $row['item'] ?? 0, $row['member'] ?? 0, $row['file'] ?? 0, $ticket, $row['try'] ?? 0, self::NO_ORDER ) );
            $this->forget();

            return false === $done ? null : true;
        }

        private function team_decides( $send, $member ) {
            $rows = $member > 0 && self::took_money() ? (array) $this->mine( $send->item, $member ) : array();

            return (bool) array_filter( $rows, static function ( $row ) use ( $send ) {
                return self::is_money( $row->ticket ) && ( 'team' === $row->why || ( 'removed' === $send->state && 'open' === $row->state ) );
            } );
        }

        private function decided() {
            global $wpdb;

            $rows = self::took_money() && $this->payments() ? (array) self::rows( 'SELECT * FROM ' . bm_get_table( 'locked_opened' ) . " WHERE state='closed' AND why='team' AND blog_id=%d AND closed_at<%d ORDER BY closed_at,id LIMIT 25",
                get_current_blog_id(), time() - HOUR_IN_SECONDS ) : array();

            foreach ( $rows as $row ) {
                $waits = is_wp_error( $this->wallet()->back( $row->ticket ) );

                $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_opened' ) . " SET why=%s,closed_at=%d WHERE id=%d AND state='closed' AND why='team'", $waits ? 'team' : 'decided', time(), $row->id ) );
                $waits || $this->changed( (int) $row->item );
            }
        }

        private function still_paid_for( array $items ) {
            $items = array_map( 'intval', array_column( array_filter( $items, static function ( $item ) { return 'withdrawn' === $item->state; } ), 'id' ) );

            if ( ! $items || ! self::took_money() ) {
                return array();
            }

            $rows = self::rows( 'SELECT item,ticket FROM ' . bm_get_table( 'locked_opened' ) . " WHERE state<>'open' AND LOCATE('|pay:',ticket)>0 AND item IN (" . implode( ',', array_fill( 0, count( $items ), '%d' ) ) . ')', ...$items );

            if ( null === $rows ) {
                return $items;
            }

            $payments = $rows ? $this->payments() : null;
            $waiting  = $payments ? $payments->waiting( array_values( array_unique( array_column( $rows, 'ticket' ) ) ) ) : null;

            return array_values( array_unique( array_map( 'intval', array_column( array_filter( $rows, static function ( $row ) use ( $waiting ) {
                return ! is_array( $waiting ) || in_array( $row->ticket, $waiting, true );
            } ), 'item' ) ) ) );
        }

        public function content( $member, $send_id ) {
            $send = $this->sent( $send_id );

            if ( ! $send || $member < 1 ) {
                return false === $send ? self::unsure() : self::gone();
            }

            $has = $this->has( $send, $member );

            if ( is_wp_error( $has ) ) {
                return $has;
            }

            $text = $has['all'] || isset( $has['open'][0] ) ? $this->hidden( $send ) : '';

            if ( null === $text ) {
                return self::unsure();
            }

            $money = array_filter( $has['open'], static function ( $row ) { return self::is_money( $row->ticket ); } );

            return array(
                'send'    => $send->id,
                'all'     => $has['all'],
                'text'    => $text,
                'files'   => $this->files()->opened( $send, $member, $has['all'] ? null : $this->files_of( $send, $has ) ),
                'paid'    => $money ? 0 : array_sum( array_column( $has['open'], 'price' ) ),
                'without' => $has['without'],
            ) + ( $money ? array( 'money' => true ) : array() );
        }

        private function files_of( $send, array $has ) {
            return array_values( array_filter( $this->files()->of( $send->item ), static function ( $file ) use ( $has ) { return self::got( $has, $file ); } ) );
        }

        public function has( $send, $member ) {
            if ( 'removed' === $send->state ) {
                return self::gone();
            }

            if ( $send->seller === $member ) {
                return array( 'all' => true, 'open' => array(), 'without' => array() );
            }

            $has = $this->standing( $send->item, $member );

            if ( null === $has ) {
                return self::unsure();
            }

            return $has['open'] ? $has : self::no( 'locked_closed', _x( 'This is locked.', 'Locked messages', 'bp-better-messages' ), 403 );
        }

        public function look( $member, $send_id, $why, $case = 0 ) {
            global $wpdb;

            $send = $this->sent( $send_id );
            $why  = self::plain( $why );

            if ( ! $send ) {
                return false === $send ? self::unsure() : self::gone();
            }

            if ( null === $why || mb_strlen( $why ) < 3 ) {
                return self::no( 'locked_reason', _x( 'Say why you look at it. The reason is kept.', 'Locked messages', 'bp-better-messages' ), 400, array( 'field' => 'why' ) );
            }

            $rows  = self::rows( 'SELECT looks FROM ' . bm_get_table( 'locked_items' ) . ' WHERE id=%d', $send->item );
            $looks = $rows ? json_decode( (string) $rows[0]->looks, true ) : array();
            $looks = array_slice( is_array( $looks ) ? $looks : array(), -99 );
            $looks[] = array( 'by' => $member, 'at' => time(), 'why' => mb_substr( $why, 0, 300 ) ) + ( $case > 0 ? array( 'case' => (int) $case ) : array() );

            if ( ! $rows || 1 !== $wpdb->update( bm_get_table( 'locked_items' ), array( 'looks' => wp_json_encode( $looks ) ), array( 'id' => $send->item ), array( '%s' ), array( '%d' ) ) ) {
                return self::unsure();
            }

            $text = $this->hidden( $send );

            if ( null === $text ) {
                return self::unsure();
            }

            return array( 'send' => $send->id, 'all' => true, 'text' => $text, 'files' => $this->files()->opened( $send, $member, null, true ), 'paid' => 0, 'looks' => array_map( static function ( $look ) {
                return array(
                    'name' => html_entity_decode( wp_strip_all_tags( (string) Better_Messages()->functions->get_name( (int) $look['by'] ) ), ENT_QUOTES ),
                    'time' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $look['at'] ),
                    'why'  => (string) $look['why'],
                ) + ( empty( $look['case'] ) ? array() : array( 'case' => (int) $look['case'] ) );
            }, array_reverse( array_slice( $looks, -20 ) ) ) );
        }

        public function for_team( $message_id ) {
            $send = $this->sent( $this->send_of( $message_id ) );

            if ( ! $send ) {
                return null;
            }

            $rows = self::rows( 'SELECT COUNT(DISTINCT member) AS n FROM ' . bm_get_table( 'locked_opened' ) . " WHERE item=%d AND state='open'", $send->item );

            return array( 'send' => $send->id, 'price' => $send->price, 'state' => $send->state, 'request' => $send->request > 0, 'text' => '' !== $send->hidden, 'files' => count( (array) $this->files()->of( $send->item ) ), 'opened' => $rows ? (int) $rows[0]->n : null );
        }

        public function withdraw( $member, $send_id ) {
            $send = $this->sent( $send_id );

            if ( ! $send || $send->seller !== $member || $send->request ) {
                return false === $send ? self::unsure() : self::gone();
            }

            return $this->set_state( $send->item, 'withdrawn', 'seller' );
        }

        public function remove( $send_id, $why = 'site' ) {
            $send = $this->sent( $send_id );

            return $send ? $this->set_state( $send->item, 'removed', $why ) : ( false === $send ? self::unsure() : self::gone() );
        }

        private function set_state( $item, $state, $why ) {
            global $wpdb;

            $done = $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_items' ) . " SET state=%s,why=%s,updated_at=%d WHERE id=%d AND state<>'removed'", $state, $why, time(), $item ) );
            $this->forget();

            if ( false === $done ) {
                return self::unsure();
            }

            if ( $done && 'removed' === $state ) {
                Better_Messages_Worker()->run_soon( self::TASK );
            }

            if ( $done ) {
                $this->changed( $item );
            }

            return true;
        }

        public function message_deleted( $message_id ) {
            $send = $this->sent( $this->send_of( $message_id ) );

            if ( ! $send ) {
                return;
            }

            $user = (int) Better_Messages()->functions->get_current_user_id();
            $team = $user > 0 && $user !== $send->seller && user_can( $user, 'bm_can_administrate' );

            if ( $team ) {
                $this->remove( $send->id, 'moderator' );
            } else {
                $rows = self::rows( 'SELECT COUNT(*) AS n FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE item=%d AND id<>%d AND message_id>0', $send->item, $send->id );

                if ( ! $rows || ! (int) $rows[0]->n ) {
                    $this->set_state( $send->item, 'withdrawn', $user === $send->seller ? 'seller' : 'deleted' );
                }
            }

            if ( $send->request ) {
                Better_Messages_Locked_Requests()->never_opened( $send, $team );
            }

            if ( ! Better_Messages()->moderation->review_copy( (int) $message_id ) ) {
                Better_Messages()->functions->delete_message_meta( (int) $message_id, self::META );
            }
        }

        public function member_deleted( $member ) {
            global $wpdb;

            if ( ! $this->installed() || (int) $member < 1 ) {
                return;
            }

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_items' ) . " SET state='withdrawn',why='gone',updated_at=%d WHERE seller=%d AND state='offered'", time(), $member ) );
            $wpdb->delete( bm_get_table( 'locked_opened' ), array( 'member' => $member ), array( '%d' ) );
        }

        public function register_task() {
            $used = isset( wp_load_alloptions()[ self::USED ] );

            if ( ! $used && $this->wallet() ) {
                add_option( self::USED, 1, '', true );
                $used = true;
            }

            if ( $used ) {
                Better_Messages_Worker()->add_task( self::TASK, HOUR_IN_SECONDS );
            }
        }

        public function work() {
            global $wpdb;

            if ( ! $this->installed() ) {
                return;
            }

            $opened = bm_get_table( 'locked_opened' );
            $items  = bm_get_table( 'locked_items' );
            $wallet = $this->wallet();
            $rows = (array) self::rows( "SELECT o.* FROM $opened o JOIN $items i ON i.id=o.item WHERE i.state='removed' AND o.state='open' AND o.blog_id=%d AND o.closed_at<%d ORDER BY o.closed_at,o.id LIMIT 25",
                get_current_blog_id(), time() - 10 * MINUTE_IN_SECONDS );

            foreach ( $rows as $row ) {
                $row    = $this->typed( $row );
                $recent = $row->opened_at >= $this->removed_at( $row->item ) - self::RECENT * DAY_IN_SECONDS;

                if ( $row->request ) {
                    $recent = true;
                    $back   = Better_Messages_Locked_Requests()->taken_down( $row->item );
                } else {
                    $asks = $wallet && ( ! self::is_money( $row->ticket ) || $this->payments() );
                    $back = $recent ? ( $asks ? $wallet->back( $row->ticket ) : self::unsure() ) : true;
                }

                $state  = is_wp_error( $back ) ? 'open' : 'closed';

                $wpdb->query( $wpdb->prepare( "UPDATE $opened SET state=%s,why=%s,closed_at=%d WHERE id=%d AND try=%d AND state='open'", $state,
                    'open' === $state ? 'waits' : ( $recent ? 'removed' : 'old' ), time(), $row->id, $row->try ) );
            }

            $this->decided();
            $this->forget();
            Better_Messages_Locked_Requests()->work();
            $more = $this->unfinished();
            $more = $this->clean() || $more;

            if ( $this->files()->clean() || $more || 25 === count( $rows ) ) {
                Better_Messages_Worker()->run_soon( self::TASK );
            }
        }

        private function unfinished() {
            $rows = (array) self::rows( self::with_item() . ' WHERE s.message_id=0 AND s.many=0 AND i.request=0 AND s.blog_id=%d AND s.created_at<%d ORDER BY s.id LIMIT 25', get_current_blog_id(), time() - HOUR_IN_SECONDS );
            $done = 0;

            foreach ( $rows as $row ) {
                $send = $this->typed( $row );
                $done += (int) Better_Messages()->functions->with_lock( 'locked_send:' . $send->seller . ':' . $send->intent, function () use ( $send ) {
                    $id = self::message_of( $send->id, $send->thread_id, $send->seller );

                    if ( $id ) {
                        $this->finish( $send, $id );
                        'offered' === $send->state && $this->repeated( $send ) && $this->set_state( $send->item, 'withdrawn', self::AGAIN );
                    } elseif ( 0 === $id && $send->created_at < time() - DAY_IN_SECONDS ) {
                        $this->undo( $send->id );
                    } else {
                        return false;
                    }

                    return true;
                } );
            }

            return 25 === count( $rows ) && $done;
        }

        private function repeated( $send ) {
            $what = function ( $send ) {
                $files = array_column( $this->files()->shown( $send ), 'size' );
                sort( $files );

                return array( $send->price, Better_Messages()->encryption->open_locked( $send->teaser, $send->seller ), $this->hidden( $send ), $files );
            };

            foreach ( (array) self::rows( self::with_item() . " WHERE s.seller=%d AND s.id>%d AND s.thread_id=%d AND s.message_id>0 AND s.many=0 AND i.request=0 AND i.state='offered' ORDER BY s.id LIMIT 20", $send->seller, $send->id, $send->thread_id ) as $row ) {
                if ( $what( $this->typed( $row ) ) === $what( $send ) ) {
                    return true;
                }
            }

            return false;
        }

        private function removed_at( $item ) {
            $rows = self::rows( 'SELECT updated_at AS at FROM ' . bm_get_table( 'locked_items' ) . ' WHERE id=%d', $item );

            return $rows ? (int) $rows[0]->at : time();
        }

        private function clean() {
            global $wpdb;

            $opened = bm_get_table( 'locked_opened' );
            $items  = bm_get_table( 'locked_items' );
            $files  = bm_get_table( 'locked_files' );
            $after  = 0;

            for ( $page = 0; $page < 10; ++$page ) {
                $rows = (array) self::rows( "SELECT i.id,i.state,EXISTS(SELECT 1 FROM $opened p WHERE p.item=i.id AND (p.opened_at>0 OR p.why='team')) AS bought FROM $items i
                    WHERE i.blog_id=%d AND ((i.state='withdrawn' AND i.updated_at<%d) OR (i.state='removed' AND i.updated_at<%d) OR (i.state<>'offered' AND i.why IN ('gone','erased')))
                    AND NOT EXISTS(SELECT 1 FROM $opened o WHERE o.item=i.id AND ((o.state='open' AND NOT (i.state='removed' AND LOCATE('|pay:',o.ticket)>0)) OR (o.state='asked' AND o.asked_at>%d)))
                    AND (i.hidden<>'' OR EXISTS(SELECT 1 FROM $files f WHERE f.item=i.id)) AND i.id>%d ORDER BY i.id LIMIT 50",
                    get_current_blog_id(), time() - Better_Messages_Locked_Files::UNSENT * DAY_IN_SECONDS, time() - self::RECENT * DAY_IN_SECONDS, time() - DAY_IN_SECONDS, $after );
                $wait = $this->still_paid_for( $rows );

                foreach ( $rows as $row ) {
                    $after = (int) $row->id;

                    if ( in_array( $after, $wait, true ) ) {
                        continue;
                    }

                    $this->files()->clear( $after );
                    $wpdb->update( $items, array( 'hidden' => '' ), array( 'id' => $after ), array( '%s' ), array( '%d' ) );

                    if ( ! (int) $row->bought && ! $this->files()->of( $after ) ) {
                        $this->drop_item( $after );
                    }
                }

                if ( 50 > count( $rows ) || count( $wait ) < count( $rows ) ) {
                    return 50 === count( $rows );
                }
            }

            return false;
        }

        public function bought( $member ) {
            return $member > 0 && $this->installed() &&
                (bool) self::rows( 'SELECT id FROM ' . bm_get_table( 'locked_opened' ) . ' WHERE member=%d AND blog_id=%d AND opened_at>0 LIMIT 1', $member, get_current_blog_id() );
        }

        public function purchase( $member, $id ) {
            $rows = $id > 0 ? $this->purchases( $member, $id + 1, 1 ) : array();

            return is_wp_error( $rows ) ? $rows : ( $rows && $rows[0]->id === $id ? $rows[0] : null );
        }

        public function purchases( $member, $before = 0, $count = 20 ) {
            if ( ! $this->installed() ) {
                return array();
            }

            $rows = self::rows( 'SELECT o.id,o.send,o.file,o.price,o.ticket,o.request,o.state,o.why,o.opened_at,s.teaser,s.seller,s.thread_id,s.message_id FROM ' . bm_get_table( 'locked_opened' ) . ' o
                JOIN ' . bm_get_table( 'locked_sends' ) . ' s ON s.id=o.send
                WHERE o.member=%d AND o.blog_id=%d AND o.opened_at>0 AND (%d=0 OR o.id<%d) ORDER BY o.id DESC LIMIT %d', $member, get_current_blog_id(), $before, $before, $count );

            if ( null === $rows ) {
                return self::unsure();
            }

            return array_map( function ( $row ) {
                $row         = $this->typed( $row );
                $row->teaser = Better_Messages()->encryption->open_locked( $row->teaser, $row->seller );

                return $row;
            }, $rows );
        }

        public function notice_text( $message, $message_id, $context = 'stack' ) {
            if ( ! in_array( $context, array( 'mobile_app', 'email', 'site' ), true ) || ! $this->send_of( $message_id ) ) {
                return $message;
            }

            $wallet = $this->wallet();

            return $wallet && $wallet->quiet() ? __( 'New message', 'bp-better-messages' ) : "\u{1F512} " . $message;
        }

        public function before_message_edit( &$args, &$errors ) {
            if ( $this->send_of( (int) ( $args['message_id'] ?? 0 ) ) ) {
                $errors['locked'] = _x( 'A locked message can’t be edited.', 'Locked messages', 'bp-better-messages' );
            }
        }

        public function can_forward( $error, $message ) {
            return null === $error && is_object( $message ) && $this->send_of( (int) $message->id ) ?
                self::no( 'locked_forward', _x( 'A locked message can’t be forwarded.', 'Locked messages', 'bp-better-messages' ), 403 ) : $error;
        }

        public function routes() {
            $member = static function ( $request ) {
                return true === Better_Messages_Rest_Api()->is_user_authorized( $request ) && Better_Messages()->functions->get_current_user_id() > 0;
            };
            $buyer  = static function ( $request ) use ( $member ) {
                return $member( $request ) ? true : ( is_user_logged_in() ? false : self::sign_in() );
            };
            $reader = static function ( $request ) {
                return true === Better_Messages_Rest_Api()->is_user_authorized( $request ) && 0 !== (int) Better_Messages()->functions->get_current_user_id();
            };
            $team   = static function () {
                return current_user_can( 'bm_can_administrate' );
            };
            $route  = function ( $path, $methods, $may, $callback ) {
                register_rest_route( 'better-messages/v1', $path, array( 'methods' => $methods, 'permission_callback' => $may, 'callback' => function ( $request ) use ( $callback ) {
                    return $this->answer( $callback( $request, (int) Better_Messages()->functions->get_current_user_id() ) );
                } ) );
            };

            $route( '/locked/form', 'GET', $member, function ( $request, $user ) {
                return $this->form( (int) $request->get_param( 'thread' ), $user );
            } );
            $route( '/thread/(?P<id>\d+)/locked', 'POST', array( Better_Messages_Rest_Api(), 'can_reply' ), function ( $request, $user ) {
                return $this->rest_send( $request, $user );
            } );
            $route( '/locked/(?P<send>\d+)/offer', 'GET', $buyer, function ( $request, $user ) {
                return $this->offer( $user, (int) $request['send'], (int) $request->get_param( 'file' ) );
            } );
            $route( '/locked/(?P<send>\d+)/open', 'POST', $buyer, function ( $request, $user ) {
                return $this->rest_open( $request, $user );
            } );
            $route( '/locked/(?P<send>\d+)/pay', 'POST', $buyer, function ( $request, $user ) {
                return $this->rest_pay( $request, $user );
            } );
            $route( '/locked/(?P<send>\d+)/payment', 'GET', $buyer, function ( $request, $user ) {
                return $this->rest_payment( $user, (int) $request['send'], (int) $request->get_param( 'file' ) );
            } );
            $route( '/locked/(?P<send>\d+)/card', 'GET', $reader, function ( $request, $user ) {
                return $this->card_of( $user, (int) $request['send'] );
            } );
            $route( '/locked/money', 'GET', $member, function ( $request, $user ) {
                return $this->rest_money( $user, $request->get_param( 'coins' ) );
            } );
            $route( '/locked/(?P<send>\d+)/content', 'GET', $member, function ( $request, $user ) {
                return $this->content( $user, (int) $request['send'] );
            } );
            $route( '/locked/(?P<send>\d+)/withdraw', 'POST', $member, function ( $request, $user ) {
                $done = $this->withdraw( $user, (int) $request['send'] );

                return is_wp_error( $done ) ? $done : array( 'done' => true );
            } );
            $route( '/locked/(?P<send>\d+)/look', 'POST', $team, function ( $request, $user ) {
                return $this->look( $user, (int) $request['send'], $request->get_param( 'why' ) );
            } );
            $route( '/locked/(?P<send>\d+)/remove', 'POST', $team, function ( $request ) {
                $done = $this->remove( (int) $request['send'] );

                return is_wp_error( $done ) ? $done : array( 'done' => true );
            } );

            $this->files()->routes( $route, $member );
            Better_Messages_Locked_Many()->routes( $route, $member );
            Better_Messages_Locked_Requests()->routes( $route, $member );
        }

        private function answer( $answer ) {
            $data = is_wp_error( $answer ) ? $answer->get_error_data() : null;

            if ( is_wp_error( $answer ) && empty( $data['status'] ) ) {
                $answer->add_data( array( 'status' => 403 ) + ( is_array( $data ) ? $data : array() ) );
            }

            $response = is_wp_error( $answer ) ? rest_convert_error_to_response( $answer ) : rest_ensure_response( $answer );
            $response->header( 'Cache-Control', 'no-store, private' );
            $response->header( 'Referrer-Policy', 'no-referrer' );

            return $response;
        }

        public function form( $thread_id, $member ) {
            $can = $this->can_lock( $thread_id, $member );

            if ( is_wp_error( $can ) ) {
                return $can;
            }

            $rules = $this->seller( $member );
            $earns = $this->earns( $member, array( $rules['least'], $rules['most'] ) );

            return array( 'teaser' => self::TEASER, 'hidden' => self::HIDDEN ) + $this->files()->form( $thread_id, $member, $rules ) + $rules
                + ( null === $earns ? array() : array( 'money' => true, 'only' => $this->money_only( $member, $rules['most'] ), 'earns' => $earns ) );
        }

        private function rest_send( $request, $member ) {
            $asked = array();

            foreach ( array( 'teaser', 'hidden', 'files', 'price', 'prices', 'blurred', 'intent' ) as $name ) {
                $asked[ $name ] = $request->get_param( $name );
            }

            $thread_id = (int) $request['id'];
            $sent      = $this->send( $thread_id, $member, array_filter( $asked, static function ( $value ) { return null !== $value; } ) );

            if ( is_wp_error( $sent ) ) {
                return $sent;
            }

            Better_Messages()->functions->messages_mark_thread_read( $thread_id );

            return $sent + array( 'thread_id' => $thread_id, 'update' => Better_Messages_Rest_Api()->get_message_update( $thread_id, $sent['message_id'] ) );
        }

        public function offer( $member, $send_id, $file ) {
            $sale   = $this->quote( $member, $send_id, $file );
            $wallet = $this->wallet();

            if ( is_wp_error( $sale ) ) {
                return $sale;
            }

            if ( ! $wallet ) {
                return self::no( 'locked_off', _x( 'This can’t be opened now, as the site has turned its wallet off.', 'Locked messages', 'bp-better-messages' ) );
            }

            $offer = $wallet->offer( $sale );

            return is_array( $offer ) && self::in_app() ? array_diff_key( $offer, array_flip( array( 'ways', 'money', 'agree', 'first', 'goes', 'waits' ) ) ) : $offer;
        }

        private function rest_money( $member, $coins ) {
            $coins = is_string( $coins ) && preg_match( '/^\d{1,9}(,\d{1,9}){0,59}$/D', $coins ) ? array_map( 'intval', explode( ',', $coins ) ) : array();
            $rules = $coins && ! self::in_app() ? $this->seller( $member ) : array();

            if ( is_wp_error( $rules ) ) {
                return $rules;
            }

            return array( 'money' => (object) ( $rules ? $this->monies( $member, $coins ) : array() ) );
        }

        private function rest_pay( $request, $member ) {
            $asked = array();

            foreach ( array( 'file', 'price', 'way', 'amount', 'currency', 'agreed', 'return' ) as $name ) {
                $asked[ $name ] = $request->get_param( $name );
            }

            $agreed = null === $asked['agreed'] ? array() : $asked['agreed'];
            $right  = is_int( $asked['price'] ) && $asked['price'] > 0 && ( null === $asked['file'] || ( is_int( $asked['file'] ) && $asked['file'] >= 0 ) ) && is_int( $asked['amount'] ) && $asked['amount'] > 0
                && is_string( $asked['way'] ) && preg_match( '/^[\w:.-]{1,64}$/D', $asked['way'] ) && 'coins' !== $asked['way']
                && is_string( $asked['currency'] ) && preg_match( '/^[A-Za-z]{3,10}$/D', $asked['currency'] )
                && is_array( $agreed ) && count( $agreed ) < 20 && $agreed === array_filter( $agreed, 'is_string' );

            if ( ! $right ) {
                return self::no( 'locked_price', _x( 'Look at the price again.', 'Locked messages', 'bp-better-messages' ), 400 );
            }

            $done = $this->pay( $member, (int) $request['send'], (int) $asked['file'], $asked['price'], $asked['way'], array(
                'amount'   => $asked['amount'],
                'currency' => $asked['currency'],
                'agreed'   => array_values( $agreed ),
                'return'   => $this->way_back( $member, (int) $request['send'], (int) $asked['file'], $asked['return'] ),
            ) );

            return true === $done ? $this->opened( $member, (int) $request['send'] ) : $done;
        }

        private function rest_payment( $member, $send_id, $file ) {
            $is   = $this->payment( $member, $send_id, $file );
            $send = $this->sent( $send_id );
            $more = true === $is ? $this->opened( $member, $send_id ) : array();

            if ( is_wp_error( $is ) || is_wp_error( $more ) ) {
                return is_wp_error( $is ) ? $is : $more;
            }

            return ( true === $is ? array( 'state' => 'paid', 'said' => $this->said_of( $send->item, $member, $file ) ) : $is ) + array( 'thread' => $send->thread_id, 'message' => $send->message_id ) + $more;
        }

        private function said_of( $item, $member, $file ) {
            $row = ( (array) $this->mine( $item, $member ) )[ $file ] ?? null;
            $is  = $row && 'open' === $row->state && self::is_money( $row->ticket ) && $this->payments() ? $this->payments()->payment( $row->ticket ) : null;

            return 'paid' === ( $is['state'] ?? '' ) && is_string( $is['said'] ?? null ) ? $is['said'] : '';
        }

        private function way_back( $member, $send_id, $file, $url ) {
            $url  = is_string( $url ) && strlen( $url ) <= 1000 ? wp_validate_redirect( esc_url_raw( $url ), '' ) : '';
            $send = '' === $url ? $this->sent( $send_id ) : null;

            if ( $send ) {
                $url = Better_Messages()->functions->get_user_messages_url( $member, $send->thread_id );
            }

            return add_query_arg( self::BACK, $send_id . '.' . $file, '' === $url ? home_url( '/' ) : $url );
        }

        private function rest_open( $request, $member ) {
            $price = $request->get_param( 'price' );
            $file  = $request->get_param( 'file' );
            $done  = is_int( $price ) && $price > 0 && ( null === $file || is_int( $file ) ) ? $this->open( $member, (int) $request['send'], (int) $file, $price ) :
                self::no( 'locked_price', _x( 'Look at the price again.', 'Locked messages', 'bp-better-messages' ), 400 );

            return is_wp_error( $done ) ? $done : $this->opened( $member, (int) $request['send'] );
        }

        private function opened( $member, $send_id ) {
            $content = $this->content( $member, $send_id );

            return is_wp_error( $content ) ? $content : array( 'me' => $this->state_of( $this->sent( $send_id ), $member ) ) + $content;
        }

        public function exporter( $exporters ) {
            $exporters['better-messages-locked'] = array(
                'exporter_friendly_name' => _x( 'Locked messages', 'Locked messages', 'bp-better-messages' ),
                'callback'               => array( $this, 'export' ),
            );

            return $exporters;
        }

        public function eraser( $erasers ) {
            $erasers['better-messages-locked'] = array(
                'eraser_friendly_name' => _x( 'Locked messages', 'Locked messages', 'bp-better-messages' ),
                'callback'             => array( $this, 'erase' ),
            );

            return $erasers;
        }

        public function export( $email, $page = 1 ) {
            $user = get_user_by( 'email', $email );
            $data = array();
            $size = 50;

            if ( ! $user || ! $this->installed() ) {
                return array( 'data' => $data, 'done' => true );
            }

            $sends = (array) self::rows( 'SELECT DISTINCT s.id FROM ' . bm_get_table( 'locked_sends' ) . ' s LEFT JOIN ' . bm_get_table( 'locked_opened' ) . " o ON o.item=s.item AND o.send=s.id AND o.member=%d AND o.state='open'
                WHERE (s.seller=%d AND s.many=0) OR o.id IS NOT NULL ORDER BY s.id LIMIT %d OFFSET %d", $user->ID, $user->ID, $size, ( max( 1, (int) $page ) - 1 ) * $size );

            foreach ( $sends as $row ) {
                $send    = $this->sent( (int) $row->id );
                $content = $send ? $this->content( $user->ID, (int) $row->id ) : null;

                if ( ! $content || is_wp_error( $content ) ) {
                    continue;
                }

                $item = array(
                    array( 'name' => _x( 'What everyone sees', 'Locked messages', 'bp-better-messages' ), 'value' => esc_html( Better_Messages()->encryption->open_locked( $send->teaser, $send->seller ) ) ),
                    array( 'name' => _x( 'Sent', 'Locked messages', 'bp-better-messages' ), 'value' => gmdate( 'Y-m-d H:i:s', $send->created_at ) ),
                    array( 'name' => _x( 'Hidden text', 'Locked messages', 'bp-better-messages' ), 'value' => esc_html( $content['text'] ) ),
                );

                foreach ( $content['files'] as $file ) {
                    $item[] = array( 'name' => _x( 'Hidden file', 'Locked messages', 'bp-better-messages' ), 'value' => esc_html( $file['name'] ) );
                }

                $data[] = array(
                    'group_id'    => 'better-messages-locked',
                    'group_label' => _x( 'Locked messages', 'Locked messages', 'bp-better-messages' ),
                    'item_id'     => 'locked-' . $send->id . ( $send->seller === (int) $user->ID ? '' : '-opened' ),
                    'data'        => array_values( array_filter( $item, static function ( $line ) { return '' !== $line['value']; } ) ),
                );
            }

            return array( 'data' => $data, 'done' => count( $sends ) < $size );
        }

        public function erase( $email, $page = 1 ) {
            $user   = get_user_by( 'email', $email );
            $answer = array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );

            if ( ! $user || ! $this->installed() ) {
                return $answer;
            }

            $rows = (array) self::rows( 'SELECT id FROM ' . bm_get_table( 'locked_items' ) . " WHERE seller=%d AND state<>'removed' ORDER BY id LIMIT 100", $user->ID );

            foreach ( $rows as $row ) {
                $this->set_state( (int) $row->id, 'removed', 'erased' );
            }

            $answer['items_removed'] = (bool) $rows;
            $answer['done']          = count( $rows ) < 100;

            return $answer;
        }
    }

    function Better_Messages_Locked() {
        return Better_Messages_Locked::instance();
    }

endif;
