<?php
defined( 'ABSPATH' ) || exit;

final class Better_Messages_Points_AI_Replies
{
    const META = 'ai_reply_';
    const MOST_FREE = 10000;
    const OWN = [ 'userPricingFixedAmount' => 'userPricingAgreedAmount', 'userPricingCostRate' => 'userPricingAgreedRate', 'userPricingMinimumBalance' => 'userPricingAgreedLimit' ];

    public static function register()
    {
        add_action( 'better_messages_ai_response_completed', [ self::class, 'completed' ], 5, 5 );
        add_action( 'better_messages_ai_failure', [ self::class, 'failed' ], 5 );
    }

    private static function ai()
    {
        return class_exists( 'Better_Messages_AI', false ) && isset( Better_Messages()->ai ) ? Better_Messages()->ai : null;
    }

    public static function settings( array $settings )
    {
        $provider = Better_Messages_Points_Agreements::agreeing();
        foreach ( self::OWN as $points => $own ) {
            $amount = (int) ( $settings[ $points ] ?? 0 );
            if ( (int) ( $settings[ $own ] ?? 0 ) > 0 ) {
                $settings[ $points ] = (string) (int) $settings[ $own ];
            } elseif ( $amount > 0 && is_callable( [ $provider, 'agreement_amount' ] ) ) {
                $settings[ $points ] = (string) (int) $provider->agreement_amount( $amount );
            }
        }
        return $settings;
    }

    public static function shown( array $settings )
    {
        return Better_Messages_Points_Agreements::active() ? self::settings( $settings ) : $settings;
    }

    public static function typed( array $new, array $typed, array $old )
    {
        $here = Better_Messages_Points_Agreements::active() ? self::settings( $old ) : null;
        foreach ( self::OWN as $points => $own ) {
            $new[ $own ] = $old[ $own ] ?? '';
            if ( ! isset( $typed[ $points ] ) || ! is_scalar( $typed[ $points ] ) ) {
                $new[ $points ] = $old[ $points ] ?? '';
                continue;
            }
            $amount = max( 0, (int) $typed[ $points ] );
            if ( ! $here ) {
                $new[ $own ] = $amount === (int) ( $old[ $points ] ?? 0 ) ? $new[ $own ] : '';
                continue;
            }
            if ( $amount !== (int) ( $here[ $points ] ?? 0 ) ) {
                $new[ $own ] = $amount ? (string) $amount : '';
            }
            $new[ $points ] = (int) ( $old[ $points ] ?? 0 ) > 0 ? $old[ $points ] : ( $amount ? (string) $amount : '' );
        }
        return $new;
    }

    public static function price( $bot_id, $member, $group )
    {
        $ai = self::ai();
        if ( ! $ai || ! $bot_id ) {
            return null;
        }
        $settings = self::settings( $ai->get_bot_settings( $bot_id ) );
        $mode = $settings['userPricingMode'] ?? 'disabled';
        if ( ! in_array( $mode, [ 'fixed', 'cost_based' ], true ) || ( $group && '1' !== (string) ( $settings['userPricingChargeGroupMentions'] ?? '0' ) ) ||
            $ai->is_user_exempt_from_pricing( $member, $settings ) ) {
            return null;
        }
        $variable = 'cost_based' === $mode;
        $amount = max( 0, (int) $settings[ $variable ? 'userPricingMinimumBalance' : 'userPricingFixedAmount' ] );
        if ( $variable ? (int) ( $settings['userPricingCostRate'] ?? 0 ) <= 0 : ! $amount ) {
            return null;
        }
        $free = min( self::MOST_FREE, max( 0, (int) ( $settings['userPricingFreeReplies'] ?? 0 ) ) );
        $per = $settings['userPricingFreePer'] ?? 'day';
        return [ 'bot' => (int) $bot_id, 'name' => get_the_title( $bot_id ), 'amount' => $amount, 'variable' => $variable,
            'free' => $free ? [ 'of' => $free, 'per' => in_array( $per, [ 'day', 'week', 'month' ], true ) ? $per : 'day' ] : null,
            'few' => trim( (string) ( $settings['userPricingInsufficientMessage'] ?? '' ) ) ];
    }

    public static function bot_of( $thread, $recipients )
    {
        if ( ! self::ai() ) {
            return 0;
        }
        if ( $thread ) {
            return (int) Better_Messages()->functions->get_thread_meta( $thread, 'ai_bot_thread' );
        }
        $recipients = array_values( (array) $recipients );
        return 1 === count( $recipients ) && (int) $recipients[0] < 0 ? (int) self::ai()->get_bot_id_from_user( (int) $recipients[0] ) : 0;
    }

    public static function expected( $thread, $recipients, $member, $asked = null )
    {
        $ai = self::ai();
        if ( ! $ai || ( $thread && class_exists( 'Better_Messages_E2E_Encryption' ) && Better_Messages_E2E_Encryption::is_e2e_thread( $thread ) ) ) {
            return [];
        }
        $bot = self::bot_of( $thread, $recipients );
        if ( $bot ) {
            $price = $ai->bot_exists( $bot ) ? self::price( $bot, $member, false ) : null;
            return $price ? [ $price + [ 'user' => 0 ] ] : [];
        }
        $people = array_map( 'intval', $thread ? Better_Messages()->functions->get_recipients_ids( $thread, false ) : (array) $recipients );
        $users = array_filter( array_unique( null === $asked ? $people : array_intersect( array_map( 'intval', (array) $asked ), $people ) ), static function ( $id ) {
            return $id < 0;
        } );
        sort( $users, SORT_NUMERIC );
        $priced = [];
        foreach ( $users as $user ) {
            $bot = (int) $ai->get_bot_id_from_user( $user );
            if ( ! $bot || ! $ai->bot_exists( $bot ) ) {
                continue;
            }
            $settings = $ai->get_bot_settings( $bot );
            if ( '1' !== (string) $settings['enabled'] || '1' !== (string) $settings['respondToMentions'] ) {
                continue;
            }
            $price = self::price( $bot, $member, true );
            if ( $price ) {
                $priced[] = $price + [ 'user' => $user ];
            }
        }
        return $priced;
    }

    public static function asked( $content, $reply_to, $thread )
    {
        if ( ! self::ai() || ! isset( Better_Messages()->mentions ) ) {
            return [];
        }
        $ids = Better_Messages()->mentions->parse_tokens( (string) $content )['ids'];
        if ( $reply_to ) {
            $origin = Better_Messages()->functions->get_message( (int) $reply_to );
            if ( $origin && (int) $origin->thread_id === (int) $thread ) {
                $ids[] = (int) $origin->sender_id;
            }
        }
        return array_values( array_unique( array_map( 'intval', $ids ) ) );
    }

    private static function read( $message_id, $bot_id )
    {
        wp_cache_delete( (int) $message_id, 'bm_message_meta' );
        $record = Better_Messages()->functions->get_message_meta( (int) $message_id, self::META . (int) $bot_id );
        return is_array( $record ) && isset( $record['status'] ) ? $record : null;
    }

    private static function change( $message_id, $bot_id, callable $next )
    {
        $key = self::META . (int) $bot_id;
        for ( $try = 0; $try < 5; ++$try ) {
            $was = self::read( $message_id, $bot_id );
            $now = $next( $was );
            if ( ! $now || $now === $was ) {
                return (bool) $now;
            }
            if ( $was ? update_metadata( 'bm_message', (int) $message_id, $key, $now, $was ) : add_metadata( 'bm_message', (int) $message_id, $key, $now, true ) ) {
                return true;
            }
        }
        return false;
    }

    private static function closed( $record )
    {
        return in_array( $record['status'] ?? '', [ 'completed', 'stopped' ], true );
    }

    public static function asks( $message_id, $bot_id )
    {
        return self::change( $message_id, $bot_id, static function ( $was ) {
            return self::closed( $was ) ? null : [ 'status' => 'asked', 'since' => time() ];
        } );
    }

    public static function status( $message_id, $bot_id )
    {
        return self::read( $message_id, $bot_id )['status'] ?? '';
    }

    public static function since( $message_id, $bot_id )
    {
        return (int) ( self::read( $message_id, $bot_id )['since'] ?? 0 );
    }

    public static function waiting( $message_id )
    {
        wp_cache_delete( (int) $message_id, 'bm_message_meta' );
        $bots = [];
        foreach ( (array) get_metadata( 'bm_message', (int) $message_id ) as $key => $values ) {
            $record = 0 === strpos( $key, self::META ) ? maybe_unserialize( $values[0] ) : null;
            if ( in_array( $record['status'] ?? '', [ 'asked', 'later' ], true ) ) {
                $bots[] = (int) substr( $key, strlen( self::META ) );
            }
        }
        return $bots;
    }

    public static function completed( $ai_message_id, $message_id, $cost, $bot_id, $user_id )
    {
        self::change( $message_id, $bot_id, static function ( $was ) use ( $ai_message_id, $cost ) {
            return self::closed( $was ) ? null : [ 'status' => 'completed', 'message' => (int) $ai_message_id ] + self::worth( $cost );
        } );
    }

    public static function failed( $row )
    {
        if ( ! in_array( $row['area'] ?? '', [ 'reply', 'group_reply' ], true ) || empty( $row['message_id'] ) || empty( $row['bot_id'] ) ) {
            return;
        }
        $asked = (int) Better_Messages()->functions->get_message_meta( (int) $row['message_id'], 'ai_response_for' );
        $id = $asked ?: (int) $row['message_id'];
        $bot = (int) $row['bot_id'];
        $later = class_exists( 'Better_Messages_AI_Retry', false ) && wp_next_scheduled( Better_Messages_AI_Retry::LATE, [ $bot, $id ] );
        self::ends( $id, $bot, $later ? 'later' : 'failed' );
    }

    public static function over( $message_id, $bot_id, $was = 'asked' )
    {
        self::ends( (int) $message_id, (int) $bot_id, 'failed', $was );
    }

    public static function stop( $message_id, $bot_id )
    {
        return self::ends( (int) $message_id, (int) $bot_id, 'stopped' );
    }

    private static function ends( $id, $bot, $status, $only = '' )
    {
        $ended = self::change( $id, $bot, static function ( $was ) use ( $status, $only ) {
            return self::closed( $was ) || ( $only && $only !== ( $was['status'] ?? '' ) ) ? null : [ 'status' => $status, 'since' => time() ];
        } );
        if ( $ended && 'later' !== $status ) {
            do_action( 'better_messages_ai_reply_failed', $id, $bot );
        }
        return $ended;
    }

    public static function state( $message_id, $bot_id )
    {
        $record = self::read( $message_id, $bot_id );
        return $record && ! in_array( $record['status'], [ 'asked', 'later' ], true ) ? $record : self::found( (int) $message_id, (int) $bot_id );
    }

    public static function work( $message_id, $bot_id )
    {
        return 'ai_reply|' . (int) $message_id . '|' . (int) $bot_id;
    }

    private static function found( $message_id, $bot_id )
    {
        global $wpdb;
        $functions = Better_Messages()->functions;
        $question = self::ai() ? $functions->get_message( $message_id ) : null;
        $bot = $question ? self::ai()->get_bot_user( $bot_id ) : null;
        if ( ! $bot ) {
            return null;
        }
        $answer = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.id FROM %i m JOIN %i q ON q.bm_message_id=m.id AND q.meta_key='ai_response_for' AND q.meta_value=%s
            JOIN %i s ON s.bm_message_id=m.id AND s.meta_key='ai_response_status' AND s.meta_value='completed'
            WHERE m.thread_id=%d AND m.sender_id=%d AND m.id>%d ORDER BY m.id LIMIT 1", bm_get_table( 'messages' ), bm_get_table( 'meta' ), (string) $message_id,
            bm_get_table( 'meta' ), (int) $question->thread_id, -1 * absint( $bot->id ), $message_id ) );
        if ( ! $answer ) {
            return null;
        }
        $lock = $functions->lock( self::work( $message_id, $bot_id ), 0 );
        if ( false === $lock || ( null === $lock && time() - (int) $functions->get_message_meta( $answer, 'ai_response_finish' ) < 5 * MINUTE_IN_SECONDS ) ) {
            return null;
        }
        try {
            $table = bm_get_table( 'ai_usage' );
            $kept = $table ? $wpdb->get_var( $wpdb->prepare( 'SELECT cost_data FROM %i WHERE message_id=%d ORDER BY id LIMIT 1', $table, $answer ) ) : null;
            $said = $kept ? null : json_decode( (string) $functions->get_message_meta( $answer, 'ai_provider_meta' ), true );
            $cost = $kept ? json_decode( $kept, true ) : ( is_array( $said ) ?
                self::ai()->calculate_and_store_cost( $answer, $said, $bot_id, (int) $question->sender_id, (int) $question->thread_id ) : null );
            self::completed( $answer, $message_id, $cost, $bot_id, (int) $question->sender_id );
        } finally {
            $functions->unlock( $lock );
        }
        $record = self::read( $message_id, $bot_id );
        return self::closed( $record ) ? $record : null;
    }

    public static function worth( $cost )
    {
        $cost = is_array( $cost ) ? $cost : [];
        $has = static function ( ...$keys ) use ( $cost ) {
            return array_sum( array_map( static function ( $key ) use ( $cost ) { return (float) ( $cost[ $key ] ?? 0 ); }, $keys ) ) > 0;
        };
        $tokens = $has( 'inputTokens', 'outputTokens', 'cacheReadTokens', 'cacheWriteTokens', 'audioInputTokens', 'audioOutputTokens' );
        $total = is_numeric( $cost['totalCost'] ?? null ) ? max( 0.0, (float) $cost['totalCost'] ) : 0.0;
        $unknown = ( $tokens && empty( $cost['prices'] ) && 'listed' !== ( $cost['pricesFrom'] ?? '' ) ) || ( $has( 'imagesCount' ) && ! $has( 'imageCost' ) ) ||
            ( $has( 'webSearchCalls' ) && ! $has( 'webSearchCost' ) ) || ( $has( 'fileSearchCalls' ) && ! $has( 'fileSearchCost' ) ) ||
            ( ! $tokens && ! $total );
        return [ 'cost' => $total ] + ( $unknown ? [ 'unknown' => true ] : [] );
    }

    public static function cost( $bot_id, $state )
    {
        $settings = self::ai() ? self::settings( self::ai()->get_bot_settings( $bot_id ) ) : [];
        $amount = (int) ceil( round( (float) ( $state['cost'] ?? 0 ) * max( 0, (int) ( $settings['userPricingCostRate'] ?? 0 ) ), 6 ) );
        return empty( $state['unknown'] ) ? $amount : max( $amount, (int) ( $settings['userPricingUnknownAmount'] ?? 0 ) );
    }

    public static function charged( $ai_message_id, $amount )
    {
        self::note( $ai_message_id, $amount );
        Better_Messages()->functions->update_message_meta( (int) $ai_message_id, 'ai_user_charge', (int) $amount );
    }

    public static function note( $ai_message_id, $amount )
    {
        global $wpdb;
        $table = bm_get_table( 'ai_usage' );
        $row = $table ? $wpdb->get_row( $wpdb->prepare( 'SELECT id,points_charged,cost_data FROM %i WHERE message_id=%d ORDER BY id LIMIT 1', $table, (int) $ai_message_id ) ) : null;
        if ( ! $row ) {
            return;
        }
        $data = [ 'points_charged' => (int) $amount ];
        $cost = json_decode( (string) $row->cost_data, true );
        if ( ! $amount && ! (int) $row->points_charged && is_array( $cost ) && ! empty( self::worth( $cost )['unknown'] ) ) {
            $data['cost_data'] = json_encode( [ 'notCharged' => 1 ] + $cost );
        }
        $wpdb->update( $table, $data, [ 'id' => (int) $row->id ] );
    }
}
