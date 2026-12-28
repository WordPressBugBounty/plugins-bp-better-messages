<?php
defined( 'ABSPATH' ) || exit;

final class Better_Messages_Wallet_Rewards
{
    const NAME = 'better-messages/conversation';

    const DONE = 'bm_first_conversation';

    public static function instance()
    {
        static $instance = null;
        if ( null === $instance ) {
            $instance = new self();
        }
        return $instance;
    }

    private function __construct()
    {
        add_filter( 'wordplus_payments_reward_events', [ $this, 'register' ] );
        add_action( 'better_messages_message_sent', [ $this, 'message_sent' ], 20 );
    }

    public function message_sent( $message )
    {
        if ( ! function_exists( 'wordplus_payments_rewards' ) || ! wordplus_payments_rewards( self::NAME ) ) {
            return;
        }
        $to = array_values( (array) ( $message->recipients ?? [] ) );
        $member = 1 === count( $to ) ? (int) ( $to[0]->user_id ?? 0 ) : 0;
        $sender = (int) ( $message->sender_id ?? 0 );
        if ( $member > 0 && $sender > 0 && $member !== $sender && empty( $message->new_thread ) && ! $this->had( $member ) ) {
            do_action( 'wordplus_payments_reward_event', self::NAME, (string) $member );
        }
    }

    private function had( $member )
    {
        return (bool) Better_Messages()->functions->get_user_meta( $member, self::DONE, true );
    }

    public function register( $events )
    {
        if ( is_array( $events ) ) {
            $events[] = new class( $this ) implements \WordPlus\Payments\RewardEvent {
                private $rewards;

                public function __construct( $rewards )
                {
                    $this->rewards = $rewards;
                }

                public function manifest(): array
                {
                    return $this->rewards->manifest();
                }

                public function event( string $reference )
                {
                    return $this->rewards->event( $reference );
                }
            };
        }
        return $events;
    }

    public function manifest()
    {
        $name = _x( 'First conversation', 'Rewards: the owner', 'bp-better-messages' );
        $page = Better_Messages()->settings['chatPage'] ?? 0;
        return [
            'api'          => 1,
            'id'           => self::NAME,
            'name'         => $name,
            'receipt'      => $name,
            'maintainer'   => 'WordPlus',
            'support'      => 'https://www.better-messages.com/',
            'php'          => '7.4',
            'hosts'        => [],
            'capabilities' => [],
            'settings'     => [],
            'reward'       => [
                'group'        => 'Better Messages',
                'name'         => $name,
                'todo'         => _x( 'Have your first conversation', 'Rewards: a member', 'bp-better-messages' ),
                'about'        => [
                    _x( 'Write to another member. It counts once, when they answer', 'Rewards: a member', 'bp-better-messages' ),
                    _x( 'Group conversations and chat rooms don’t count', 'Rewards: a member', 'bp-better-messages' ),
                ],
                'guard'        => _x( 'It counts once for a member, when the other person answers. Somebody with two accounts can answer themselves, so begin with few.', 'Rewards: the owner', 'bp-better-messages' ),
                'url'          => is_numeric( $page ) && $page > 0 ? (string) get_permalink( (int) $page ) : '',
                'amount'       => 5,
                'times'        => 1,
                'times_per'    => 'ever',
                'review_hours' => 72,
                'age'          => 0,
            ],
        ];
    }

    public function event( $reference )
    {
        global $wpdb;
        $member = preg_match( '/^[1-9]\d{0,18}$/D', $reference ) ? (int) $reference : 0;
        if ( ! $member ) {
            return [ 'stands' => false ];
        }
        $messages = bm_get_table( 'messages' );
        $answer = $wpdb->get_row( $wpdb->prepare(
            "SELECT `answer`.`sender_id`, `answer`.`date_sent`
            FROM ( SELECT `thread_id`, MIN(`id`) AS `id` FROM `{$messages}` WHERE `sender_id` = %d AND `is_pending` = 0 GROUP BY `thread_id` ) `first`
            INNER JOIN `" . bm_get_table( 'threads' ) . "` `threads` ON `threads`.`id` = `first`.`thread_id` AND `threads`.`type` = 'thread'
            INNER JOIN `{$messages}` `answer` ON `answer`.`thread_id` = `first`.`thread_id` AND `answer`.`id` > `first`.`id`
                AND `answer`.`sender_id` > 0 AND `answer`.`sender_id` <> %d AND `answer`.`is_pending` = 0
            WHERE ( SELECT COUNT(*) FROM `" . bm_get_table( 'recipients' ) . "` `people` WHERE `people`.`thread_id` = `first`.`thread_id` ) = 2
            AND NOT EXISTS ( SELECT 1 FROM `" . bm_get_table( 'threadsmeta' ) . "` `room` WHERE `room`.`bm_thread_id` = `first`.`thread_id` AND `room`.`meta_key` = 'chat_id' AND `room`.`meta_value` <> '' )
            ORDER BY `answer`.`id` LIMIT 1",
            $member, $member
        ) );
        if ( ! $answer ) {
            if ( $wpdb->last_error ) {
                return null;
            }
            return $this->had( $member ) ? [ 'member' => $member, 'stands' => true ] : [ 'stands' => false ];
        }
        if ( ! $this->had( $member ) ) {
            Better_Messages()->functions->update_user_meta( $member, self::DONE, 1 );
        }
        return [ 'member' => $member, 'at' => (int) strtotime( $answer->date_sent . ' UTC' ), 'stands' => true, 'other' => (int) $answer->sender_id ];
    }
}
