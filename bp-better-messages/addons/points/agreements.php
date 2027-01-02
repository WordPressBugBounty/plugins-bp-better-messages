<?php
defined( 'ABSPATH' ) || exit;

interface Better_Messages_Points_Agreement_Provider
{
    public function authorize_message( $message, $consent );
    public function message_offer( $thread_id, $recipient_ids );
    public function review_message( $thread_id, $recipient_ids, $consent, $asked = [], $files = false );
}

final class Better_Messages_Points_Agreements
{
    const API = 4;
    const OPTION = 'bp-better-chat-settings';
    const STARTED = 'points_started';

    private static $requests = [];

    public static function register()
    {
        add_filter( 'rest_request_before_callbacks', [ self::class, 'enter' ], 10, 3 );
        add_filter( 'rest_request_after_callbacks', [ self::class, 'leave' ], 1000 );
        add_action( 'better_messages_before_message_send', [ self::class, 'member' ], 1000 );
        add_action( 'better_messages_before_new_thread', [ self::class, 'member' ], 1000 );
        add_filter( 'better_messages_rest_thread_item', [ self::class, 'thread_item' ], 40, 5 );
        add_filter( 'better_messages_user_config', [ self::class, 'user_config' ], 14, 2 );
        add_filter( 'bp_better_messages_script_variable', [ self::class, 'page' ] );
        foreach ( [ 'better_messages_before_message_delete', 'better_messages_points_message_removing' ] as $hook ) {
            add_action( $hook, [ self::class, 'removing' ], 5 );
        }
        add_action( 'better_messages_authorized_message_saved', [ self::class, 'keep_provider' ], 5, 2 );
    }

    public static function keep_provider( $ticket, $message )
    {
        Better_Messages()->functions->update_message_meta( (int) $message->id, 'points_provider', $message->points_provider );
    }

    public static function enter( $response, $handler, $request )
    {
        $consent = $request instanceof WP_REST_Request ? $request->get_param( 'points_consent' ) : '';
        self::$requests[] = [ 'consent' => is_string( $consent ) ? $consent : '', 'points' => null ];
        return $response;
    }

    public static function leave( $response )
    {
        $request = array_pop( self::$requests );
        $points = $request ? $request['points'] : null;
        if ( ! $points ) {
            return $response;
        }
        list( $target, $member, $outcome ) = $points;
        $refused = is_wp_error( $outcome );
        $details = $refused ? $outcome->get_error_data() : null;
        if ( $target instanceof BM_Messages_Message ) {
            $target = $refused && is_array( $target->points_reviewed ) ? $target->points_reviewed :
                [ 'thread' => (int) $target->thread_id, 'recipients' => wp_list_pluck( (array) $target->recipients, 'user_id' ) ];
        }
        $points = [
            'thread' => (int) $target['thread'],
            'code' => $refused ? $outcome->get_error_code() : '',
            'coins' => is_array( $details ) ? (int) ( $details['coins'] ?? 0 ) : 0,
        ] + self::short( $details ) + self::terms( (int) $target['thread'], $target['thread'] ? [] : $target['recipients'], $member );
        if ( is_wp_error( $response ) ) {
            $data = $response->get_error_data();
            $response->add_data( [ 'points' => $points ] + ( is_array( $data ) ? $data : [] ) );
            return $response;
        }
        $answer = rest_ensure_response( $response );
        $data = $answer->get_data();
        if ( is_object( $data ) ) {
            $data = get_object_vars( $data );
        }
        if ( is_array( $data ) && $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) {
            $answer->set_data( $data + [ 'points' => $points ] );
        }
        return $answer;
    }

    private static function short( $details )
    {
        $missing = is_array( $details ) ? $details['missing'] ?? 0 : 0;
        return is_int( $missing ) && $missing > 0 ? [ 'short' => array_intersect_key( $details, [ 'missing' => 1, 'bought' => 1, 'mode' => 1 ] ) ] : [];
    }

    private static function note( $target, $member, $consent, $outcome )
    {
        if ( self::$requests && ( $outcome || '' !== (string) $consent ) ) {
            self::$requests[ count( self::$requests ) - 1 ]['points'] = [ $target, (int) $member, $outcome ];
        }
        return $outcome;
    }

    public static function page( $data )
    {
        return self::active() ? [ 'pointsAgreement' => 1 ] + $data : $data;
    }

    private static function terms( $thread, $recipients, $member )
    {
        $free = [ 'agreement' => false, 'price' => null ];
        if ( ! self::active() || ! self::priced( $thread, $recipients, $member ) ) {
            return $free;
        }
        $provider = self::provider( Better_Messages()->settings['pointsSystem'] );
        if ( $provider && $provider->is_available() ) {
            $price = $provider->message_offer( (int) $thread, $recipients );
        } elseif ( self::priced( $thread, $recipients, $member, [] ) ) {
            $price = self::unavailable();
        } else {
            return [ 'agreement' => true, 'price' => null ];
        }
        if ( is_wp_error( $price ) ) {
            $data = $price->get_error_data();
            $price = [ 'refuse' => [ 'code' => $price->get_error_code(), 'text' => $price->get_error_message(),
                'actions' => is_array( $data ) && is_array( $data['actions'] ?? null ) ? $data['actions'] : [], 'until' => is_array( $data ) ? $data['until'] ?? null : null ] ];
        }
        return null === $price ? $free : [ 'agreement' => true, 'price' => $price ];
    }

    public static function consent()
    {
        return self::$requests ? end( self::$requests )['consent'] : '';
    }

    public static function member( &$args )
    {
        if ( is_array( $args ) ) {
            $args['points_member'] = true;
            if ( ! isset( $args['points_consent'] ) || ! is_string( $args['points_consent'] ) ) {
                $args['points_consent'] = self::consent();
            }
        }
    }

    public static function describe( $message, $args )
    {
        $message->points_consent = is_string( $args['points_consent'] ?? null ) ? $args['points_consent'] : '';
        $message->points_member = ! empty( $args['points_member'] );
        $message->points_agreed = is_int( $args['points_agreed'] ?? null ) ? $args['points_agreed'] : null;
        $message->points_scheduled = null !== $message->points_agreed ? (int) ( $args['meta_data']['scheduled_id'] ?? 0 ) : 0;
        $message->points_reviewed = is_array( $args['points_reviewed'] ?? null ) ? $args['points_reviewed'] : null;
        $message->points_reply_to = is_array( $args['meta_data'] ?? null ) ? (int) ( $args['meta_data']['reply_to'] ?? 0 ) : 0;
        $message->points_files = ! empty( $args['attachments'] ) || ! empty( $args['points_files'] );
    }

    private static function provider( $selected )
    {
        $provider = Better_Messages_Points()->get_provider();
        if ( ! $provider || $provider->get_provider_id() !== $selected ) {
            $provider = Better_Messages_Points::providers()[ $selected ] ?? null;
        }
        return $provider;
    }

    public static function selected()
    {
        return self::provider( Better_Messages()->settings['pointsSystem'] ?? 'none' );
    }

    public static function active()
    {
        $selected = Better_Messages()->settings['pointsSystem'] ?? 'none';
        if ( 'none' === $selected ) {
            return false;
        }
        $provider = self::provider( $selected );
        return $provider ? $provider instanceof Better_Messages_Points_Agreement_Provider :
            $selected === ( Better_Messages()->settings['pointsAgreementPolicy']['provider'] ?? null ) || self::lost();
    }

    public static function lost()
    {
        $settings = Better_Messages()->settings;
        $policy = $settings['pointsAgreementPolicy'] ?? [];
        $selected = $settings['pointsSystem'] ?? 'none';
        if ( ! $policy || 'none' === $selected || ( is_array( $policy ) && isset( $policy['provider'] ) ) ) {
            return false;
        }
        $provider = self::provider( $selected );
        return ! $provider || $provider instanceof Better_Messages_Points_Agreement_Provider;
    }

    public static function agreeing()
    {
        $agrees = static function ( $provider ) { return $provider instanceof Better_Messages_Points_Agreement_Provider; };
        $selected = self::provider( Better_Messages()->settings['pointsSystem'] ?? 'none' );
        return $agrees( $selected ) ? $selected : ( array_values( array_filter( Better_Messages_Points::providers(), $agrees ) )[0] ?? null );
    }

    public static function mark( $thread )
    {
        if ( ! $thread ) {
            return null;
        }
        $functions = Better_Messages()->functions;
        $space = (int) $functions->get_thread_meta( $thread, 'poly_community_space_id' );
        if ( $space ) {
            return [ 'kind' => 'space', 'id' => $space ];
        }
        return Better_Messages()->network->of_thread( $thread, static function () use ( $thread ) {
            $room = Better_Messages()->network->linked_id( $thread, 'chat_id' );
            if ( ! $room ) {
                return null;
            }
            $rooms = get_option( 'wordplus_stream_rooms', [] );
            $stream = is_array( $rooms ) ? (int) ( $rooms[ $room ] ?? 0 ) : 0;
            return $stream || '' !== (string) get_post_meta( $room, '_wordplus_stream_made', true ) ? [ 'kind' => 'stream', 'id' => $stream ] : null;
        } );
    }

    public static function owner( $thread, $member )
    {
        $owner = [ 'kind' => 'direct', 'id' => (int) $thread, 'version' => '1' ];
        return $thread ? apply_filters( 'better_messages_payments_context', $owner, (int) $thread, (int) $member ) : $owner;
    }

    public static function kind( $thread, $member )
    {
        $mark = self::mark( $thread );
        $owner = $mark ? $mark : self::owner( $thread, $member );
        return is_array( $owner ) && in_array( $owner['kind'] ?? '', [ 'direct', 'space', 'stream' ], true ) ? $owner['kind'] : 'direct';
    }

    public static function unopened( $thread )
    {
        global $wpdb;
        $thread = (int) $thread;
        $functions = Better_Messages()->functions;
        if ( ! $thread ) {
            return true;
        }
        $failed = $functions->failed_reads();
        $type = $functions->get_thread_type( $thread, true );
        if ( '' === $type ) {
            return null;
        }
        if ( 'thread' !== $type || $functions->get_thread_meta( $thread, 'chat_id' ) ||
            $functions->get_thread_meta( $thread, 'ai_bot_thread' ) || self::mark( $thread ) ||
            '' !== (string) $functions->get_thread_meta( $thread, self::STARTED ) ||
            '' !== (string) $functions->get_thread_meta( $thread, 'auto_emptied_at' ) ) {
            return false;
        }
        $last = 0;
        do {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,message FROM ' . bm_get_table( 'messages' ) .
                ' WHERE thread_id=%d AND sender_id<>0 AND id>%d ORDER BY id LIMIT 20', $thread, $last ) );
            if ( $wpdb->last_error ) {
                return null;
            }
            foreach ( $rows as $row ) {
                $last = (int) $row->id;
                if ( '<!-- BBPM START THREAD -->' === trim( (string) Better_Messages()->encryption->open_message( $row->message, $thread ) ) ||
                    $functions->get_message_meta( $last, 'bpbm_call' ) || $functions->get_message_meta( $last, 'bm_cart_snapshot' ) ) {
                    continue;
                }
                return false;
            }
        } while ( 20 === count( $rows ) );
        return $functions->failed_reads() === $failed ? true : null;
    }

    public static function removing( $message_id )
    {
        if ( ! self::active() ) {
            return;
        }
        $functions = Better_Messages()->functions;
        $message = $functions->get_message( (int) $message_id );
        $thread = $message ? (int) $message->thread_id : 0;
        if ( $thread && 0 !== (int) $message->sender_id && '' === (string) $functions->get_thread_meta( $thread, self::STARTED ) &&
            'thread' === $functions->get_thread_type( $thread ) && ! self::unopened( $thread ) ) {
            $functions->update_thread_meta( $thread, self::STARTED, '1' );
        }
    }

    public static function priced( $thread, $recipients, $member, $asked = null )
    {
        $functions = Better_Messages()->functions;
        $failed = $functions->failed_reads();
        return self::by_rules( $thread, $recipients, $member, $asked ) || $functions->failed_reads() > $failed;
    }

    private static function by_rules( $thread, $recipients, $member, $asked )
    {
        $policy = Better_Messages()->settings['pointsAgreementPolicy'] ?? [];
        $functions = Better_Messages()->functions;
        $roles = $member > 0 ? (array) $functions->get_user_roles( $member ) : [];
        if ( $member > 0 && ! $roles ) {
            wp_cache_delete( $member, 'user_meta' );
            $roles = (array) $functions->get_user_roles( $member );
        }
        if ( is_array( $policy ) && array_intersect( (array) ( $policy['never'] ?? [] ), $roles ) ) {
            return false;
        }
        if ( Better_Messages_Points_AI_Replies::expected( $thread, $recipients, $member, $asked ) ) {
            return true;
        }
        if ( Better_Messages_Points_AI_Replies::bot_of( $thread, $recipients ) ) {
            return false;
        }
        return self::applies( $policy, $thread, $member, $roles );
    }

    private static function costs( $thread, $user )
    {
        $functions = Better_Messages()->functions;
        $failed = $functions->failed_reads();
        $costs = ! Better_Messages_Points_AI_Replies::bot_of( $thread, [] ) && self::applies( Better_Messages()->settings['pointsAgreementPolicy'] ?? [], $thread, $user, null );
        return $costs || $functions->failed_reads() > $failed;
    }

    private static function applies( $policy, $thread, $member, $roles )
    {
        $on = static function ( $key ) use ( $policy ) {
            return ! is_array( $policy ) || ! empty( $policy[ $key ] ?? true );
        };
        $kind = self::kind( $thread, $member );
        if ( 'direct' !== $kind ) {
            return $on( $kind );
        }
        $type = $thread ? Better_Messages()->functions->get_thread_type( (int) $thread ) : 'thread';
        $own = is_array( $policy ) ? $policy['kinds'][ $type ] ?? null : null;
        return ( $on( 'direct' ) && ( null === $own ? self::pays( $policy, 'direct', $type, $roles, $member ) : $own ) ) ||
            ( false !== $own && $on( 'start' ) && self::pays( $policy, 'start', $type, $roles, $member ) && self::unopened( $thread ) );
    }

    private static function pays( $policy, $price, $type, $roles, $member )
    {
        $rates = is_array( $policy ) ? $policy['roles'][ $price ] ?? null : null;
        if ( ! is_array( $rates ) || ( null !== $roles && $member < 1 ) || ( 'thread' === $type && ! empty( $policy['to'] ) ) ) {
            return true;
        }
        if ( null === $roles ) {
            $roles = array_diff( array_merge( [ '*' ], array_keys( $rates ) ), (array) ( $policy['never'] ?? [] ) );
        }
        foreach ( $roles ? $roles : [ '*' ] as $role ) {
            if ( $rates[ $role ] ?? $rates['*'] ?? true ) {
                return true;
            }
        }
        return false;
    }

    public static function ahead( $threads, $user )
    {
        if ( ! $threads || ! self::active() || (int) $user !== (int) Better_Messages()->functions->get_current_user_id() ) {
            return;
        }
        $provider = self::provider( Better_Messages()->settings['pointsSystem'] );
        if ( $provider && method_exists( $provider, 'offers_ahead' ) && $provider->is_available() ) {
            $provider->offers_ahead( array_map( 'intval', $threads ) );
        }
    }

    public static function user_config( $settings, $user )
    {
        if ( ! is_array( $settings ) || (int) $user < 1 || (int) $user !== (int) Better_Messages()->functions->get_current_user_id() || ! self::active() ) {
            return $settings;
        }
        $provider = self::provider( Better_Messages()->settings['pointsSystem'] );
        $prices = $provider && method_exists( $provider, 'member_prices' ) && $provider->is_available() ? $provider->member_prices() : null;
        if ( is_array( $prices ) && is_array( $prices['prices'] ?? null ) ) {
            $keys = array_column( $prices['prices'], 'key' );
            $settings[] = [ 'id' => 'member_prices', 'title' => '', 'type' => 'member_prices', 'prices' => $prices,
                'section' => $keys && ! in_array( 'message', $keys, true ) ? 'calls' : 'messages' ];
        }
        return $settings;
    }

    public static function give_back( $message )
    {
        if ( ! self::active() ) {
            return true;
        }
        $provider = self::provider( Better_Messages()->settings['pointsSystem'] );
        if ( ! $provider || ! $provider->is_available() ) {
            return self::unavailable();
        }
        $done = method_exists( $provider, 'return_paid' ) ? $provider->return_paid( (int) $message ) : true;
        return is_wp_error( $done ) ? $done : true;
    }

    public static function thread_item( $item, $thread, $type, $personal, $user )
    {
        if ( $personal && is_array( $item ) && self::active() ) {
            $functions = Better_Messages()->functions;
            $own = (int) $user === (int) $functions->get_current_user_id() && $functions->check_access( (int) $thread, (int) $user );
            $item = ( $own ? self::terms( (int) $thread, [], (int) $user ) :
                [ 'agreement' => self::priced( (int) $thread, [], (int) $user ) ] ) + $item;
            if ( isset( $item['permissions'] ) && self::costs( (int) $thread, (int) $user ) ) {
                $item['permissions']['earlyCopy'] = false;
            }
        }
        return $item;
    }

    public static function review( $thread, $recipients, $consent, $asked = [], $files = false )
    {
        if ( ! self::active() ) {
            return 0;
        }
        $provider = self::provider( Better_Messages()->settings['pointsSystem'] );
        if ( $provider && $provider->is_available() ) {
            return self::note( compact( 'thread', 'recipients' ), Better_Messages()->functions->get_current_user_id(), $consent,
                $provider->review_message( (int) $thread, $recipients, (string) $consent, $asked, (bool) $files ) );
        }
        return self::priced( $thread, $recipients, Better_Messages()->functions->get_current_user_id(), $asked ) ? self::unavailable() : 0;
    }

    public static function editor( $provider )
    {
        return $provider instanceof Better_Messages_Points_Agreement_Provider && is_callable( [ $provider, 'agreement_settings_url' ] )
            ? esc_url_raw( $provider->agreement_settings_url() ) : '';
    }

    public static function needs_review( $selection )
    {
        $current = Better_Messages()->settings['pointsSystem'] ?? 'none';
        if ( $current === $selection ) {
            return false;
        }
        $providers = Better_Messages_Points::providers();
        return ! is_string( $selection ) || self::editor( $providers[ $current ] ?? null ) ||
            self::editor( $providers[ $selection ] ?? null ) ||
            $selection === ( Better_Messages()->settings['pointsAgreementPolicy']['provider'] ?? null );
    }

    public static function selection( $settings = null )
    {
        if ( null === $settings ) {
            $settings = Better_Messages()->settings;
        }
        $prefixes = [ 'mycred' => 'myCred', 'gamipress' => 'GamiPress', 'external' => 'points' ];
        $providers = [];
        foreach ( $prefixes as $id => $prefix ) {
            $providers[ $id ] = [
                'type' => (string) ( $settings[ $prefix . 'PointType' ] ?? '' ),
                'messages' => $settings[ $prefix . 'NewMessageCharge' ] ?? [],
                'threads' => $settings[ $prefix . 'NewThreadCharge' ] ?? [],
                'calls' => $settings[ $prefix . 'CallPricing' ] ?? [],
                'message_types' => $settings[ $prefix . 'NewMessageChargeTypes' ] ?? [],
                'thread_types' => $settings[ $prefix . 'NewThreadChargeTypes' ] ?? [],
            ];
        }
        $selected = (string) ( $settings['pointsSystem'] ?? 'none' );
        $policy = $settings['pointsAgreementPolicy'] ?? [];
        $revision = hash( 'sha256', wp_json_encode( [ $selected, $providers, $policy ] ) );
        return compact( 'selected', 'revision', 'providers' );
    }

    public static function store( $expected, $provider, $type, $policy )
    {
        global $wpdb;
        if ( ! current_user_can( 'manage_options' ) || ! is_string( $provider ) || ! is_array( $policy ) ) {
            return new WP_Error( 'points_permission', __( 'Only administrators can select the chat balance.', 'bp-better-messages' ) );
        }
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", self::OPTION ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'points_unavailable', __( 'Could not read the chat settings.', 'bp-better-messages' ) );
        }
        $raw = $row ? maybe_unserialize( $row->option_value ) : [];
        $current = is_array( $raw ) ? self::selection( $raw + Better_Messages()->options->defaults ) : [];
        if ( ! $current || $current['revision'] !== $expected ) {
            return new WP_Error( 'points_stale', __( 'The chat rates changed. Review the new rates before saving.', 'bp-better-messages' ) );
        }
        $next = $raw;
        $next['pointsSystem'] = $provider;
        if ( 'mycred' === $provider || 'gamipress' === $provider ) {
            $next[ 'mycred' === $provider ? 'myCredPointType' : 'GamiPressPointType' ] = $type;
        }
        if ( $policy ) {
            $next['pointsAgreementPolicy'] = self::dated( $policy, $raw['pointsAgreementPolicy'] ?? [] );
        }
        return $next === $raw ? true : self::write( $row, $next );
    }

    public static function restore( $provider, array $policy )
    {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE", self::OPTION ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'points_unavailable', __( 'Could not read the chat settings.', 'bp-better-messages' ) );
        }
        $raw = $row ? maybe_unserialize( $row->option_value ) : [];
        if ( ! is_array( $raw ) || $provider !== ( $raw['pointsSystem'] ?? 'none' ) || $provider !== ( $policy['provider'] ?? null ) ) {
            return false;
        }
        $next = $raw;
        $next['pointsAgreementPolicy'] = self::dated( $policy, $raw['pointsAgreementPolicy'] ?? [] );
        return $next === $raw ? false : self::write( $row, $next );
    }

    private static function dated( array $policy, $before )
    {
        if ( ! empty( $policy['read']['kinds'] ) ) {
            $had = is_array( $before ) && is_array( $before['read'] ?? null ) && ! empty( $before['read']['kinds'] ) ? $before['read'] : $policy['read'];
            $policy['read']['since'] = (int) ( $had['since'] ?? time() );
        }
        return $policy;
    }

    private static function write( $row, array $next )
    {
        global $wpdb;
        $saved = $row
            ? $wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $next ) ], [ 'option_name' => self::OPTION ] )
            : $wpdb->insert( $wpdb->options, [ 'option_name' => self::OPTION, 'option_value' => maybe_serialize( $next ), 'autoload' => 'auto' ] );
        if ( 1 !== $saved ) {
            return new WP_Error( 'points_save', __( 'Could not save the chat settings.', 'bp-better-messages' ) );
        }
        return true;
    }

    public static function refresh()
    {
        foreach ( [ 'alloptions', 'notoptions', self::OPTION ] as $key ) {
            wp_cache_delete( $key, 'options' );
        }
        $saved = get_option( self::OPTION, [] );
        foreach ( [ 'pointsSystem', 'pointsAgreementPolicy', 'myCredPointType', 'GamiPressPointType' ] as $key ) {
            if ( array_key_exists( $key, $saved ) ) {
                Better_Messages()->settings[ $key ] = $saved[ $key ];
                Better_Messages()->options->settings[ $key ] = $saved[ $key ];
            }
        }
        do_action( 'better_messages_points_selection_updated', self::selection() );
    }

    public static function delivery( $member, $thread, $intent )
    {
        global $wpdb;
        $table = bm_get_table( 'messages' );
        $meta = bm_get_table( 'meta' );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id,is_pending=1 AND NOT EXISTS (SELECT 1 FROM $meta WHERE bm_message_id=$table.id AND meta_key=%s) AS waits
             FROM $table WHERE sender_id=%d AND (%d=0 OR thread_id=%d) AND temp_id=%s LIMIT 2",
            Better_Messages_Anti_Spam::HIDDEN_META, $member, $thread, $thread, $intent
        ) );
        if ( $wpdb->last_error || count( $rows ) > 1 ) {
            return self::unavailable();
        }
        return $rows ? [ 'id' => (int) $rows[0]->id, 'pending' => (bool) $rows[0]->waits ] : null;
    }

    public static function sending( $member, $intent )
    {
        return 'points_send_' . $member . '_' . $intent;
    }

    public static function unsent( $member, $intent )
    {
        $functions = Better_Messages()->functions;
        $lock = $functions->lock( self::sending( $member, $intent ), 0 );
        if ( false === $lock ) {
            return false;
        }
        $row = self::delivery( $member, 0, $intent );
        $functions->unlock( $lock );
        return null === $row;
    }

    public static function unavailable()
    {
        return new WP_Error( 'points_unavailable', __( 'The chat balance is unavailable. Keep your draft and try again later.', 'bp-better-messages' ) );
    }

    public static function authorize( $message )
    {
        $selected = Better_Messages()->settings['pointsSystem'] ?? 'none';
        if ( ! self::active() ) {
            return self::note( $message, $message->sender_id, $message->points_consent,
                '' === (string) $message->points_consent || 'none' === $selected ? null : self::unavailable() );
        }
        $message->points_provider = $selected;
        $sender = (int) $message->sender_id;
        if ( ! $message->points_member || 0 === $sender || $message->is_update ||
             $sender !== (int) Better_Messages()->functions->get_current_user_id() ||
             '<!-- BBPM START THREAD -->' === trim( (string) $message->message ) ) {
            return null;
        }
        $provider = self::provider( $selected );
        if ( $provider && $provider->is_available() ) {
            return self::note( $message, $sender, $message->points_consent, $provider->authorize_message( $message, $message->points_consent ) );
        }
        return self::priced( (int) $message->thread_id, wp_list_pluck( (array) $message->recipients, 'user_id' ), $sender,
            Better_Messages_Points_AI_Replies::asked( $message->message, $message->points_reply_to, $message->thread_id ) ) ? self::unavailable() : null;
    }
}
