<?php
defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'Better_Messages_Requests_Wallet', false ) ) :

    interface Better_Messages_Requests_Wallet {

        public function request( $id );

        public function act( $id, $act, $revision, array $data );

        public function released( $item );

        public function refused( $item, $words );

        public function removed( $item );
    }

endif;

if ( ! class_exists( 'Better_Messages_Locked_Requests' ) ) :

    class Better_Messages_Locked_Requests {

        const META = 'request_id';
        const AT   = 'request_at';
        const HERE = array( 'accept', 'decline', 'stop', 'cancel', 'agree', 'refuse', 'good', 'missing' );

        private $approving = 0;

        public static function instance() {
            static $instance = null;

            if ( null === $instance ) {
                $instance = new Better_Messages_Locked_Requests();
            }

            return $instance;
        }

        public function __construct() {
            add_action( 'wordplus_payments_request_changed', array( $this, 'changed' ), 10, 4 );
            add_filter( 'wordplus_payments_request_item', array( $this, 'item' ), 10, 3 );
            add_filter( 'wordplus_payments_request_open', array( $this, 'open' ), 10, 3 );
            add_filter( 'wordplus_payments_request_shut', array( $this, 'shut' ), 10, 3 );
            add_filter( 'better_messages_rest_message_meta', array( $this, 'message_meta' ), 10, 4 );
            add_filter( 'better_messages_approve_message', array( $this, 'approving' ), 1, 2 );
            add_action( 'better_messages_thread_updated', array( $this, 'approved' ) );
            add_action( 'better_messages_before_message_edit', array( $this, 'before_message_edit' ), 5, 2 );
            add_filter( 'better_messages_can_forward_message', array( $this, 'can_forward' ), 10, 2 );
        }

        private static function locked() {
            return Better_Messages_Locked::instance();
        }

        private static function no( $code, $text, $status = 409, array $more = array() ) {
            return new WP_Error( $code, $text, array( 'status' => $status ) + $more );
        }

        private static function moved() {
            return self::no( 'request_moved', _x( 'This request has changed. Look at it again.', 'Requests', 'bp-better-messages' ) );
        }

        private static function failed() {
            return self::no( 'request_failed', _x( 'This couldn’t be delivered. Try again. It is delivered only once.', 'Requests', 'bp-better-messages' ), 503 );
        }

        public function wallet() {
            $wallet = apply_filters( 'better_messages_requests_wallet', null );

            return $wallet instanceof Better_Messages_Requests_Wallet && self::locked()->installed() ? $wallet : null;
        }

        private static function rows( $sql, ...$values ) {
            global $wpdb;

            $rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ) );

            return '' === (string) $wpdb->last_error && is_array( $rows ) ? $rows : null;
        }

        private static function two( $request ) {
            $two = array();

            foreach ( array( 'id', 'asker', 'maker' ) as $name ) {
                $two[ $name ] = is_array( $request ) ? (int) ( $request[ $name ] ?? 0 ) : 0;
            }

            return $two['id'] > 0 && $two['asker'] > 0 && $two['maker'] > 0 && $two['asker'] !== $two['maker'] ? $two : null;
        }

        private function thread( array $two ) {
            $functions = Better_Messages()->functions;

            if ( $this->apart( $two ) ) {
                return 0;
            }

            foreach ( (array) $functions->find_existing_threads( $two['asker'], $two['maker'] ) as $thread ) {
                if ( ! $functions->is_encrypted_thread( $thread ) ) {
                    return (int) $thread;
                }
            }

            $new = (int) $functions->get_current_user_id() === $two['asker'] ? $functions->get_pm_thread_id( $two['maker'], $two['asker'] ) : array();
            $new = (int) ( $new['thread_id'] ?? 0 );

            return $functions->is_encrypted_thread( $new ) ? 0 : $new;
        }

        private function apart( array $two ) {
            if ( ! class_exists( 'Better_Messages_Block_Users' ) || '1' !== ( Better_Messages()->settings['allowUsersBlock'] ?? '0' ) ) {
                return false;
            }

            $blocks = Better_Messages_Block_Users::instance();

            return $blocks->is_user_blocked( $two['asker'], $two['maker'] ) || $blocks->is_user_blocked( $two['maker'], $two['asker'] );
        }

        private function write( $thread, $sender, $text, array $meta, array $more = array() ) {
            $id = Better_Messages()->functions->new_message( $more + array(
                'sender_id' => $sender, 'thread_id' => $thread, 'content' => $text, 'meta_data' => $meta, 'skip_moderation' => true, 'is_pending' => 0,
                'send_push' => false, 'mobile_push' => false, 'count_unread' => false, 'points_member' => false, 'is_call' => true, 'process_mentions' => false,
                'return' => 'message_id', 'error_type' => 'wp_error', 'temp_id' => Better_Messages_Locked::row_mark( key( $meta ), reset( $meta ) ),
            ) );

            if ( is_wp_error( $id ) || ! $id ) {
                return 0;
            }

            Better_Messages_Locked::mark( $id, $meta );

            return (int) $id;
        }

        private static function message_of( $name, $number ) {
            $rows = self::rows( 'SELECT bm_message_id AS id FROM ' . bm_get_table( 'meta' ) . ' WHERE meta_key=%s AND meta_value=%s ORDER BY bm_message_id LIMIT 1', $name, (string) $number );

            return null === $rows ? null : ( $rows ? (int) $rows[0]->id : 0 );
        }

        public function changed( $id, $state, $before, $request ) {
            $two = self::two( $request );

            if ( ! $two || $two['id'] !== (int) $id || ! self::locked()->installed() ) {
                return;
            }

            Better_Messages()->functions->with_lock( 'locked_request:' . $two['id'], function () use ( $two, $state ) {
                $card = self::message_of( self::META, $two['id'] );

                if ( 'asked' === $state && 0 === $card ) {
                    $thread = $this->thread( $two );
                    $card   = $thread ? $this->write( $thread, $two['asker'], _x( 'A request', 'Requests', 'bp-better-messages' ), array( self::META => $two['id'], self::AT => time() ) ) : 0;
                } elseif ( $card ) {
                    $this->touch( $card );
                }

                if ( in_array( $state, array( 'checking', 'delivered', 'case', 'done' ), true ) ) {
                    $this->place( $two );
                }

                if ( in_array( $state, array( 'ended', 'done' ), true ) ) {
                    $this->let_go( $two );
                }
            } );
        }

        private function touch( $message_id ) {
            $functions = Better_Messages()->functions;
            $message   = $functions->get_message( $message_id );

            if ( $message ) {
                $functions->update_message_meta( $message_id, self::AT, (string) $functions->get_microtime() );
                $functions->update_message_update_time( $message_id );
                do_action( 'better_messages_message_meta_updated', (int) $message->thread_id, (int) $message_id, 'request', null );
            }
        }

        private function place( array $two ) {
            global $wpdb;

            $sends  = bm_get_table( 'locked_sends' );
            $opened = bm_get_table( 'locked_opened' );
            $rows   = (array) self::rows( 'SELECT i.id AS item,i.why,s.id AS send FROM ' . bm_get_table( 'locked_items' ) . " i JOIN $sends s ON s.item=i.id AND s.message_id=0
                WHERE i.seller=%d AND i.request=%d AND i.buyer=%d AND i.state='offered' AND (i.why LIKE 'held%%' OR EXISTS(SELECT 1 FROM $opened o WHERE o.item=i.id AND o.member=i.buyer AND o.state='open')) ORDER BY i.id",
                $two['maker'], $two['id'], $two['asker'] );

            foreach ( $rows as $row ) {
                $held    = 0 === strpos( $row->why, 'held' );
                $message = self::message_of( Better_Messages_Locked::META, (int) $row->send );

                if ( 0 === $message ) {
                    $thread  = $this->thread( $two );
                    $message = $thread ? self::locked()->holding( 'held_words' === $row->why, function () use ( $thread, $two, $row, $held ) {
                        return $this->write( $thread, $two['maker'], _x( 'Delivered for your request', 'Requests', 'bp-better-messages' ), array( Better_Messages_Locked::META => (int) $row->send ), array(
                            'is_pending' => $held ? 1 : 0, 'ai_moderation_deferred' => ! $held && self::locked()->checked_later(),
                        ) );
                    } ) : 0;
                }

                if ( $message ) {
                    $wpdb->query( $wpdb->prepare( "UPDATE $sends SET message_id=%d,thread_id=(SELECT m.thread_id FROM " . bm_get_table( 'messages' ) . ' m WHERE m.id=%d) WHERE id=%d', $message, $message, $row->send ) );
                    $wpdb->update( $opened, array( 'message_id' => $message ), array( 'item' => (int) $row->item ), array( '%d' ), array( '%d' ) );
                }
            }

            $rows && self::locked()->forget();
        }

        private function let_go( array $two ) {
            global $wpdb;

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_items' ) . " SET state='withdrawn',why='request',updated_at=%d WHERE seller=%d AND request=%d AND state='offered'
                AND NOT EXISTS(SELECT 1 FROM " . bm_get_table( 'locked_opened' ) . ' o WHERE o.item=' . bm_get_table( 'locked_items' ) . '.id AND o.opened_at>0)', time(), $two['maker'], $two['id'] ) );
            self::locked()->forget();
        }

        private function of( $item, array $two ) {
            $rows = $item > 0 && self::locked()->installed() ? self::rows( 'SELECT id FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE item=%d ORDER BY id LIMIT 1', $item ) : array();
            $send = $rows ? self::locked()->sent( (int) $rows[0]->id ) : null;

            if ( null === $rows || false === $send ) {
                return false;
            }

            return $send && $send->seller === $two['maker'] && $send->buyer === $two['asker'] && $send->request === $two['id'] && 0 === $send->price ? $send : null;
        }

        public function item( $answer, $item, $request ) {
            $two = self::two( $request );

            if ( null !== $answer || ! $two || (int) $item < 1 ) {
                return $answer;
            }

            self::locked()->forget();
            $send = $this->of( (int) $item, $two );
            $rows = $send ? self::locked()->mine( $send->item, $two['asker'] ) : array();

            if ( false === $send || null === $rows ) {
                return self::failed();
            }

            if ( ! $send || 'offered' !== $send->state || $rows ) {
                return self::no( 'request_item', _x( 'This was delivered before, or is no longer there. Add it again.', 'Requests', 'bp-better-messages' ) );
            }

            if ( ! self::locked()->ready( $send ) ) {
                return self::failed();
            }

            return 0 === strpos( $send->why, 'held' ) ? 'checking' : true;
        }

        public function open( $answer, $item, $request ) {
            global $wpdb;

            $two  = self::two( $request );
            $send = $two ? $this->of( (int) $item, $two ) : null;

            if ( ! $send ) {
                return $answer;
            }

            $table = bm_get_table( 'locked_opened' );
            $now   = time();
            $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (item,member,file,blog_id,send,message_id,try,state,price,whole,ticket,request,asked_at,opened_at)
                SELECT i.id,i.buyer,0,i.blog_id,%d,%d,1,'open',0,0,'',i.request,%d,%d FROM " . bm_get_table( 'locked_items' ) . " i WHERE i.id=%d AND i.state='offered'", $send->id, $send->message_id, $now, $now, $send->item ) );
            $rows = self::rows( "SELECT state FROM $table WHERE item=%d AND member=%d AND file=0", $send->item, $two['asker'] );
            self::locked()->forget();

            if ( ! $rows || 'open' !== $rows[0]->state ) {
                return false;
            }

            if ( $send->message_id ) {
                self::locked()->changed( $send->item );
            } else {
                Better_Messages()->functions->with_lock( 'locked_request:' . $two['id'], function () use ( $two ) { $this->place( $two ); } );
            }

            return true;
        }

        public function shut( $answer, $item, $request ) {
            global $wpdb;

            $two = self::two( $request );

            if ( ! $two || ! self::locked()->installed() ) {
                return $answer;
            }

            $table = bm_get_table( 'locked_opened' );
            $items = self::rows( "SELECT item FROM $table WHERE member=%d AND request=%d AND state='open'", $two['asker'], $two['id'] );
            $done  = null === $items ? false : $wpdb->query( $wpdb->prepare( "UPDATE $table SET state='closed',why=IF((SELECT i.state FROM " . bm_get_table( 'locked_items' ) . " i WHERE i.id=$table.item)='removed','removed','returned'),
                closed_at=%d WHERE member=%d AND request=%d AND state='open'", time(), $two['asker'], $two['id'] ) );
            self::locked()->forget();

            foreach ( $done ? $items : array() as $row ) {
                self::locked()->changed( (int) $row->item );
            }

            return false !== $done;
        }

        public function approving( $done, $message ) {
            $this->approving = (int) ( $message->id ?? 0 );

            return $done;
        }

        public function approved() {
            $id              = $this->approving;
            $this->approving = 0;
            $send            = $id ? self::locked()->sent( self::locked()->send_of( $id ) ) : null;

            if ( $send && $send->request ) {
                $this->release( $send );
            }
        }

        private function release( $send ) {
            global $wpdb;

            $message = Better_Messages()->functions->get_message( $send->message_id );
            $wallet  = $this->wallet();

            if ( 0 !== strpos( $send->why, 'held' ) || ! $message || (int) $message->is_pending || ! $wallet || true !== $wallet->released( $send->item ) ) {
                return;
            }

            $wpdb->query( $wpdb->prepare( 'UPDATE ' . bm_get_table( 'locked_items' ) . " SET why='' WHERE id=%d AND state='offered'", $send->item ) );
            self::locked()->forget();
            self::locked()->changed( $send->item );
        }

        public function never_opened( $send, $team ) {
            $wallet = 0 === strpos( $send->why, 'held' ) ? $this->wallet() : null;

            if ( $wallet ) {
                $wallet->refused( $send->item, $team ? _x( 'The site didn’t let this through.', 'Requests', 'bp-better-messages' ) :
                    _x( 'This was deleted before the site had looked at it.', 'Requests', 'bp-better-messages' ) );
            }
        }

        public function taken_down( $item ) {
            $wallet = $this->wallet();

            return $wallet ? $wallet->removed( $item ) : Better_Messages_Locked::unsure();
        }

        public function work() {
            $rows = $this->wallet() ? (array) self::rows( 'SELECT s.id FROM ' . bm_get_table( 'locked_items' ) . ' i JOIN ' . bm_get_table( 'locked_sends' ) . ' s ON s.item=i.id JOIN ' . bm_get_table( 'messages' ) . " m ON m.id=s.message_id AND m.is_pending=0
                WHERE i.state='offered' AND i.updated_at>%d AND i.blog_id=%d AND i.request>0 AND i.why LIKE 'held%%' LIMIT 50", time() - 30 * DAY_IN_SECONDS, get_current_blog_id() ) : array();

            foreach ( $rows as $row ) {
                $send = self::locked()->sent( (int) $row->id );

                if ( $send ) {
                    $this->release( $send );
                }
            }
        }

        public function message_meta( $meta, $message_id, $thread_id = 0, $content = '' ) {
            $functions = Better_Messages()->functions;
            $id        = '<!-- BM-DELETED-MESSAGE -->' === $content ? 0 : (int) $functions->get_message_meta( (int) $message_id, self::META, true );

            if ( $id ) {
                $meta            = (array) $meta;
                $meta['request'] = array( 'id' => $id, 'at' => (int) $functions->get_message_meta( (int) $message_id, self::AT, true ) );
            }

            return $meta;
        }

        public function before_message_edit( &$args, &$errors ) {
            if ( Better_Messages()->functions->get_message_meta( (int) ( $args['message_id'] ?? 0 ), self::META, true ) ) {
                $errors['request'] = _x( 'A request can’t be edited here.', 'Requests', 'bp-better-messages' );
            }
        }

        public function can_forward( $error, $message ) {
            return null === $error && is_object( $message ) && Better_Messages()->functions->get_message_meta( (int) $message->id, self::META, true ) ?
                self::no( 'request_forward', _x( 'A request can’t be forwarded.', 'Requests', 'bp-better-messages' ), 403 ) : $error;
        }

        private function answer( $request ) {
            if ( is_wp_error( $request ) ) {
                return $request;
            }

            $shows = self::locked()->wallet();
            $shows = $shows && $shows->shows();
            $here  = array();
            $url   = (string) ( $request['url'] ?? '' );

            foreach ( (array) ( $request['acts'] ?? array() ) as $act ) {
                $name = (string) ( $act['name'] ?? '' );
                $mine = in_array( $name, self::HERE, true ) || ( 'deliver' === $name && self::locked()->wallet() );

                if ( $mine || '' !== $url ) {
                    $here[] = array( 'name' => $name, 'label' => (string) ( $act['label'] ?? '' ), 'asks' => ! empty( $act['asks'] ), 'sure' => (string) ( $act['sure'] ?? '' ), 'here' => $mine );
                }
            }

            return array(
                'id' => (int) $request['id'], 'revision' => (int) $request['revision'], 'you' => (string) $request['you'], 'title' => (string) $request['title'], 'words' => (string) ( $request['words'] ?? '' ),
                'price' => $shows ? (int) ( $request['price'] ?? 0 ) : 0, 'state' => (string) $request['state'], 'turn' => (string) ( $request['turn'] ?? '' ), 'until' => (int) ( $request['until'] ?? 0 ),
                'says' => (string) ( $request['says'] ?? '' ), 'acts' => $here, 'url' => $url, 'over' => '' === $url ? '' : (string) ( $request['over'] ?? '' ),
            );
        }

        public function read( $id ) {
            $wallet = $this->wallet();

            return $wallet ? $this->answer( $wallet->request( $id ) ) : self::no( 'request_off', _x( 'Requests can’t be read now.', 'Requests', 'bp-better-messages' ), 404 );
        }

        public function act( $id, $act, $revision, $words ) {
            $wallet = $this->wallet();

            if ( ! $wallet || ! in_array( $act, self::HERE, true ) || ! is_int( $revision ) || ( null !== $words && ! is_string( $words ) ) ) {
                return self::moved();
            }

            return $this->answer( $wallet->act( $id, $act, $revision, null === $words ? array() : array( 'words' => $words ) ) );
        }

        public function delivering( $member, $id ) {
            $wallet  = $this->wallet();
            $request = $wallet ? $wallet->request( $id ) : self::moved();

            if ( is_wp_error( $request ) ) {
                return $request;
            }

            return $member > 0 && 'maker' === $request['you'] && $member === (int) $request['maker'] && self::two( $request ) &&
                in_array( 'deliver', array_column( (array) $request['acts'], 'name' ), true ) ? $request : self::moved();
        }

        public function form( $member, $id ) {
            $request = $this->delivering( $member, $id );

            if ( is_wp_error( $request ) ) {
                return $request;
            }

            return array( 'hidden' => Better_Messages_Locked::HIDDEN, 'files' => Better_Messages_Locked::FILES ) + self::locked()->files()->form( $this->thread( self::two( $request ) ), $member );
        }

        public function deliver( $member, $id, array $asked ) {
            $intent = is_string( $asked['intent'] ?? null ) ? $asked['intent'] : '';

            if ( ! preg_match( '/^[A-Za-z0-9-]{16,64}$/D', $intent ) || ! is_int( $asked['revision'] ?? null ) ) {
                return self::moved();
            }

            $lock = Better_Messages()->functions->lock( 'locked_send:' . $member . ':' . $intent );

            if ( false === $lock ) {
                return self::failed();
            }

            try {
                return $this->deliver_once( $member, (int) $id, $intent, $asked );
            } finally {
                self::locked()->forget();
                Better_Messages()->functions->unlock( $lock );
            }
        }

        private function deliver_once( $member, $id, $intent, array $asked ) {
            $wallet = $this->wallet();
            $now    = $wallet ? $wallet->request( $id ) : self::moved();
            $before = self::rows( 'SELECT id FROM ' . bm_get_table( 'locked_sends' ) . ' WHERE seller=%d AND intent=%s', $member, $intent );

            if ( is_wp_error( $now ) || null === $before ) {
                return is_wp_error( $now ) ? $now : self::failed();
            }

            $send = $before ? self::locked()->sent( (int) $before[0]->id ) : null;

            if ( $send && $send->request === $id && self::has( $now, $send->item ) ) {
                $same = self::locked()->stands_as( $send, array( 'hidden' => $asked['text'] ?? '', 'files' => $asked['files'] ?? array(), 'price' => 0 ) );

                return $same ? $this->answer( $now ) : ( null === $same ? self::failed() : self::no( 'request_sent', _x( 'It was delivered before you changed it.', 'Requests', 'bp-better-messages' ) ) );
            }

            $request = $this->delivering( $member, $id );

            if ( is_wp_error( $request ) ) {
                return $request;
            }

            if ( $before && ( ! $send || $send->request !== $id || 'offered' !== $send->state ) ) {
                return self::failed();
            }

            $send && self::locked()->undo( $send->id );

            $stored = self::locked()->store_for( self::two( $request ), $this->thread( self::two( $request ) ), $intent, $asked['text'] ?? '', $asked['files'] ?? array() );

            if ( is_wp_error( $stored ) ) {
                return $stored;
            }

            $send = self::locked()->sent( $stored );

            if ( ! $send ) {
                return self::failed();
            }

            $done = $wallet->act( $id, 'deliver', $asked['revision'], array( 'item' => $send->item ) );

            if ( ! is_wp_error( $done ) ) {
                return $this->answer( $done );
            }

            $now = $wallet->request( $id );

            if ( ! is_wp_error( $now ) ) {
                if ( self::has( $now, $send->item ) ) {
                    return $this->answer( $now );
                }

                self::locked()->undo( $send->id );
            }

            return $done;
        }

        private static function has( $request, $item ) {
            return $item > 0 && (int) ( $request['delivery']['item'] ?? 0 ) === $item;
        }

        public function routes( callable $route, callable $member ) {
            $route( '/request/(?P<id>\d+)', 'GET', $member, function ( $request ) {
                return $this->read( (int) $request['id'] );
            } );
            $route( '/request/(?P<id>\d+)/form', 'GET', $member, function ( $request, $user ) {
                return $this->form( $user, (int) $request['id'] );
            } );
            $route( '/request/(?P<id>\d+)/deliver', 'POST', $member, function ( $request, $user ) {
                $asked = array();

                foreach ( array( 'text', 'files', 'revision', 'intent' ) as $name ) {
                    $asked[ $name ] = $request->get_param( $name );
                }

                return $this->deliver( $user, (int) $request['id'], $asked );
            } );
            $route( '/request/(?P<id>\d+)/(?P<act>accept|decline|stop|cancel|agree|refuse|good|missing)', 'POST', $member, function ( $request ) {
                return $this->act( (int) $request['id'], (string) $request['act'], $request->get_param( 'revision' ), $request->get_param( 'words' ) );
            } );
        }
    }

    function Better_Messages_Locked_Requests() {
        return Better_Messages_Locked_Requests::instance();
    }

endif;
