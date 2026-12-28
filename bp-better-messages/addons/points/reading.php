<?php
defined( 'ABSPATH' ) || exit;

final class Better_Messages_Points_Reading
{
    const TYPES = [ 'thread' => 'private', 'group' => 'group' ];
    const NOTES = [ '<!-- BM-SYSTEM-MESSAGE', '<!-- BM-DELETED-MESSAGE -->', '<!-- BM-PRIVACY-REMOVED -->', '<!-- BBPM START THREAD -->', '<!-- BM-VOICE-MESSAGE-EXPIRED -->', '<!-- BM-VIDEO-MESSAGE-EXPIRED -->' ];
    const NOTE = 'read_costs';
    const AT_ONCE = 100;
    const MOST = 2000;

    private static $known = [];
    private static $readers = [];
    private static $threads = [];
    private static $facts = [];

    public static function register()
    {
        add_filter( 'bp_better_messages_after_format_message', [ self::class, 'hide' ], 1000, 4 );
        add_filter( 'better_messages_rest_message_meta', [ self::class, 'meta' ], 1000, 3 );
        add_filter( 'better_messages_can_forward_message', [ self::class, 'forward' ], 10, 3 );
        add_filter( 'better_messages_rest_thread_item', [ self::class, 'thread_item' ], 41, 5 );
        add_action( 'better_messages_points_selection_updated', [ self::class, 'forget' ] );
    }

    public static function on()
    {
        return ! empty( self::policy()['kinds'] ) && Better_Messages_Points_Agreements::active();
    }

    private static function policy()
    {
        if ( Better_Messages_Points_Agreements::lost() ) {
            return self::provider( 'closed_messages' ) ? [ 'kinds' => array_values( self::TYPES ) ] : [];
        }
        return Better_Messages()->settings['pointsAgreementPolicy']['read'] ?? [];
    }

    public static function forget()
    {
        self::$known = [];
        self::$readers = [];
        self::$threads = [];
        self::$facts = [];
    }

    public static function sentence()
    {
        return _x( 'Open this message to read it.', 'Paying to read', 'bp-better-messages' );
    }

    public static function mark( $message )
    {
        $functions = Better_Messages()->functions;
        $id = (int) ( $message->id ?? 0 );
        $sender = (int) ( $message->sender_id ?? 0 );
        $thread = (int) ( $message->thread_id ?? 0 );
        if ( ! $id || ! $sender || ! empty( $message->is_call ) || ! self::covers( $thread ) || ( $sender < 0 && $functions->is_ai_bot_user( $sender ) ) ) {
            return;
        }
        $people = 'private' === self::thread( $thread )['kind'] ? array_diff( $functions->get_recipients_ids( $thread, false ), [ $sender ] ) : [];
        $two = 1 === count( $people );
        $provider = self::provider( 'free_to_read' );
        $free = $provider ? $provider->free_to_read( [ 'id' => $id, 'thread' => $thread, 'sender' => $sender, 'two' => $two ] ) : null;
        if ( true === $free || ( ! is_array( $free ) && self::never_pays( $sender ) ) ) {
            return;
        }
        $guests = array_filter( $people, static function ( $one ) use ( $functions ) { return $one < 0 && ! $functions->is_ai_bot_user( $one ); } );
        $functions->update_message_meta( $id, self::NOTE, is_array( $free ) ? [ 'free' => array_values( array_unique( array_merge( array_map( 'intval', $free ), $guests ) ) ) ] : [ 'free' => [], 'unsure' => 1 ] );
        $site = get_current_blog_id();
        unset( self::$facts[ $site ][ $id ], self::$known[ $site ][ $id ] );
    }

    private static function never_pays( $user )
    {
        $never = (array) ( Better_Messages()->settings['pointsAgreementPolicy']['never'] ?? [] );
        return $user > 0 && array_intersect( $never, (array) Better_Messages()->functions->get_user_roles( $user ) );
    }

    public static function closed_to( $message_id, $reader, $fresh = false )
    {
        if ( $fresh ) {
            self::forget();
        }
        return ! empty( self::closed( [ $message_id ], [ $reader ] ) );
    }

    public static function readable( array $message_ids, $reader )
    {
        $closed = self::closed( $message_ids, [ $reader ] );
        return $closed ? array_values( array_filter( $message_ids, static function ( $id ) use ( $closed ) { return empty( $closed[ (int) $id ] ); } ) ) : $message_ids;
    }

    public static function open_to_all( array $rows, $thread, $always = 0 )
    {
        if ( ! $rows || ! self::covers( $thread ) ) {
            return $rows;
        }
        $left = array_diff( array_map( static function ( $row ) { return (int) $row->id; }, $rows ), [ (int) $always ] );
        $people = Better_Messages()->functions->get_recipients_ids( (int) $thread, false );
        $closed = [];
        if ( ! $people || count( $people ) > self::MOST ) {
            $facts = $left ? self::facts( $left ) : [];
            $closed = null === $facts ? $left : array_keys( array_filter( $facts ) );
            $people = [];
        }
        foreach ( array_chunk( $people, self::AT_ONCE ) as $some ) {
            $shut = array_keys( self::closed( $left, $some ) );
            $closed = array_merge( $closed, $shut );
            $left = array_diff( $left, $shut );
        }
        return array_filter( $rows, static function ( $row ) use ( $closed ) { return ! in_array( (int) $row->id, $closed, true ); } );
    }

    public static function ahead( $rows, array $readers )
    {
        if ( $rows && self::on() ) {
            $rows = array_map( static function ( $row ) { return (object) $row; }, (array) $rows );
            self::look( $rows );
            self::closed( array_map( static function ( $row ) { return (int) ( $row->message_id ?? $row->id ); }, $rows ), $readers );
        }
    }

    public static function closed( array $message_ids, array $readers )
    {
        $readers = $message_ids && self::on() ? array_values( array_unique( array_filter( array_map( 'intval', $readers ), [ self::class, 'pays' ] ) ) ) : [];
        if ( ! $readers ) {
            return [];
        }
        $site = get_current_blog_id();
        $message_ids = array_unique( array_map( 'intval', $message_ids ) );
        $facts = self::facts( $message_ids );
        $closed = null === $facts ? array_fill_keys( $message_ids, $readers ) : [];
        $facts = array_filter( (array) $facts );
        $asked = [];
        foreach ( $facts as $id => $message ) {
            foreach ( $readers as $reader ) {
                if ( ! isset( self::$known[ $site ][ $id ][ $reader ] ) ) {
                    $pays = $reader !== $message['sender'] && $reader !== $message['chat_reader'] && ! in_array( $reader, $message['free'], true );
                    self::$known[ $site ][ $id ][ $reader ] = $pays;
                    if ( $pays ) {
                        $asked[ $reader ][ $id ] = true;
                    }
                }
            }
        }
        if ( $asked ) {
            $says = self::ask( array_values( array_intersect_key( $facts, array_replace( ...array_values( $asked ) ) ) ), array_keys( $asked ) );
            foreach ( $asked as $reader => $ids ) {
                foreach ( $ids as $id => $one ) {
                    self::$known[ $site ][ $id ][ $reader ] = in_array( $reader, $says[ $id ] ?? [], true );
                }
            }
        }
        foreach ( $facts as $id => $message ) {
            $closed[ $id ] = array_values( array_filter( $readers, static function ( $reader ) use ( $site, $id ) { return self::$known[ $site ][ $id ][ $reader ]; } ) );
        }
        return array_filter( $closed );
    }

    private static function pays( $reader )
    {
        $site = get_current_blog_id();
        if ( ! isset( self::$readers[ $site ][ $reader ] ) ) {
            self::$readers[ $site ][ $reader ] = $reader > 0 && ! user_can( $reader, 'bm_can_administrate' ) && ! Better_Messages()->hooks->is_view_restricted( $reader );
        }
        return self::$readers[ $site ][ $reader ];
    }

    private static function provider( $question )
    {
        $provider = Better_Messages_Points_Agreements::selected();
        return $provider && method_exists( $provider, $question ) && $provider->is_available() ? $provider : null;
    }

    private static function ask( array $messages, array $readers )
    {
        $provider = self::provider( 'closed_messages' );
        $closed = $provider ? $provider->closed_messages( $messages, $readers ) : null;
        if ( is_array( $closed ) ) {
            return array_diff_key( $closed, array_filter( array_column( $messages, 'unsure', 'id' ) ) );
        }
        $since = (int) ( self::policy()['since'] ?? 0 );
        $pay = array_values( array_filter( $readers, static function ( $reader ) { return ! self::never_pays( $reader ); } ) );
        $closed = [];
        foreach ( $messages as $message ) {
            if ( $message['created'] > $since ) {
                $closed[ $message['id'] ] = $pay;
            }
        }
        return $closed;
    }

    public static function quotable( $message_id, $thread )
    {
        if ( ! self::covers( $thread ) ) {
            return true;
        }
        $id = (int) $message_id;
        $facts = self::facts( [ $id ] );
        if ( null === $facts ) {
            return false;
        }
        return empty( $facts[ $id ] ) || ( 2 === count( Better_Messages()->functions->get_recipients_ids( (int) $thread, false ) ) && self::open_to_all( [ (object) [ 'id' => $id ] ], (int) $thread ) );
    }

    public static function fact( $message_id )
    {
        $facts = self::on() ? self::facts( [ (int) $message_id ] ) : [];
        return $facts[ (int) $message_id ] ?? false ? $facts[ (int) $message_id ] : null;
    }

    private static function facts( array $ids )
    {
        global $wpdb;
        $site = get_current_blog_id();
        $new = array_diff( $ids, array_keys( self::$facts[ $site ] ?? [] ) );
        if ( $new ) {
            $rows = $wpdb->get_results( 'SELECT id,thread_id,sender_id,message,created_at FROM ' . bm_get_table( 'messages' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', $new ) ) . ')' );
            if ( '' !== $wpdb->last_error ) {
                return null;
            }
            if ( ! self::look( Better_Messages()->encryption->open_rows( $rows ) ) ) {
                return null;
            }
        }
        return array_intersect_key( self::$facts[ $site ] ?? [], array_flip( $ids ) );
    }

    private static function look( array $rows )
    {
        global $wpdb;
        $site = get_current_blog_id();
        $can = [];
        foreach ( $rows as $row ) {
            $id = (int) ( $row->message_id ?? $row->id );
            if ( isset( self::$facts[ $site ][ $id ] ) ) {
                continue;
            }
            self::$facts[ $site ][ $id ] = false;
            $sender = (int) $row->sender_id;
            $text = ltrim( (string) $row->message );
            foreach ( self::NOTES as $note ) {
                $sender = 0 === strpos( $text, $note ) ? 0 : $sender;
            }
            if ( ! $sender || ( $sender < 0 && Better_Messages()->functions->is_ai_bot_user( $sender ) ) ) {
                continue;
            }
            $thread = self::thread( (int) $row->thread_id );
            if ( $thread ) {
                $can[ $id ] = [ 'id' => $id, 'thread' => (int) $row->thread_id, 'sender' => $sender, 'created' => intdiv( (int) $row->created_at, 10000 ), 'chat_reader' => 0, 'free' => null, 'unsure' => false ] + $thread;
            }
        }
        if ( $can ) {
            $notes = $wpdb->get_results( 'SELECT bm_message_id AS id,meta_key AS name,meta_value AS value FROM ' . bm_get_table( 'meta' ) . ' WHERE bm_message_id IN (' . implode( ',', array_keys( $can ) ) .
                ") AND meta_key IN ('bpbm_call','bm_cart_snapshot','locked_id','request_id','" . self::NOTE . "','chat_minutes_reader')" );
            if ( '' !== $wpdb->last_error ) {
                self::$facts[ $site ] = array_diff_key( self::$facts[ $site ], $can );
                return false;
            }
            foreach ( $notes as $note ) {
                $id = (int) $note->id;
                if ( ! isset( $can[ $id ] ) ) {
                    continue;
                }
                if ( 'chat_minutes_reader' === $note->name ) {
                    $can[ $id ]['chat_reader'] = (int) $note->value;
                } elseif ( self::NOTE === $note->name ) {
                    $kept = maybe_unserialize( $note->value );
                    $can[ $id ]['free'] = array_map( 'intval', (array) ( $kept['free'] ?? [] ) );
                    $can[ $id ]['unsure'] = ! empty( $kept['unsure'] );
                } else {
                    unset( $can[ $id ] );
                }
            }
            self::$facts[ $site ] = array_filter( $can, static function ( $message ) { return null !== $message['free']; } ) + self::$facts[ $site ];
        }
        return true;
    }

    private static function thread( $thread )
    {
        $site = get_current_blog_id();
        if ( ! isset( self::$threads[ $site ][ $thread ] ) ) {
            $functions = Better_Messages()->functions;
            $kinds = (array) self::policy()['kinds'];
            $type = $functions->get_thread_type( $thread, true );
            $kind = '' === $type ? reset( $kinds ) : ( self::TYPES[ $type ] ?? '' );
            $can = in_array( $kind, $kinds, true ) && ! $functions->get_thread_meta( $thread, 'chat_id' ) && ! $functions->get_thread_meta( $thread, 'ai_bot_thread' ) &&
                ! Better_Messages_Points_Agreements::mark( $thread ) &&
                ! ( class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread ) );
            $found = $can ? [ 'kind' => $kind ] : false;
            if ( '' === $type ) {
                return $found;
            }
            self::$threads[ $site ][ $thread ] = $found;
        }
        return self::$threads[ $site ][ $thread ];
    }

    public static function covers( $thread )
    {
        return self::on() && (bool) self::thread( (int) $thread );
    }

    public static function hide( $message, $message_id, $context, $user_id )
    {
        return $user_id && $message_id && self::closed_to( $message_id, $user_id ) ? self::sentence() : $message;
    }

    public static function without( $meta )
    {
        return [ 'closed' => 1 ] + Better_Messages()->hooks->hide_text_meta( $meta );
    }

    public static function meta( $meta, $message_id, $thread_id )
    {
        return is_array( $meta ) && self::on() && ! Better_Messages()->hooks->is_whole() && self::closed_to( $message_id, Better_Messages()->functions->get_current_user_id() ) ?
            self::without( $meta ) : $meta;
    }

    public static function forward( $error, $message, $user_id )
    {
        return null === $error && self::closed_to( $message->id ?? $message->message_id, $user_id ) ? new WP_Error( 'rest_forbidden', self::sentence(), [ 'status' => 403 ] ) : $error;
    }

    public static function thread_item( $item, $thread, $type, $personal, $user )
    {
        if ( ! $personal || ! is_array( $item ) || ! self::on() ) {
            return $item;
        }
        $about = self::thread( (int) $thread );
        if ( $about && isset( $item['permissions'] ) ) {
            $item['permissions']['canSendFast'] = false;
        }
        if ( (int) $user > 0 && (int) $user === (int) Better_Messages()->functions->get_current_user_id() ) {
            $provider = $about && self::pays( (int) $user ) ? self::provider( 'reading_offer' ) : null;
            $offer = $provider ? $provider->reading_offer( (int) $thread, $about['kind'] ) : null;
            $item['reading'] = is_array( $offer ) ? $offer : null;
        }
        return $item;
    }

    public static function reads( $message_id, $user_id )
    {
        $functions = Better_Messages()->functions;
        $message = $functions->get_message( $message_id );
        return $message && 1 !== (int) $message->is_pending && $functions->check_access( (int) $message->thread_id, $user_id ) &&
            $functions->can_read_chat_messages( (int) $message->thread_id, $user_id ) && ! Better_Messages()->hooks->is_view_restricted( $user_id );
    }

    public static function answer( $message_id )
    {
        self::forget();
        return [ 'message' => (int) $message_id, 'update' => Better_Messages_Rest_Api()->get_messages( null, [ (int) $message_id ] ) ];
    }
}
