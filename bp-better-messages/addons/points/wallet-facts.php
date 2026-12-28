<?php
defined( 'ABSPATH' ) || exit;

final class Better_Messages_Wallet_Facts
{
    private $file;

    private $site;

    private $ahead = [];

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
        $this->file = plugin_basename( Better_Messages()->path . 'bp-better-messages.php' );
        $this->site = get_current_blog_id();
        add_filter( 'wordplus_payments_member_facts', [ $this, 'member_facts' ], 10, 2 );
        add_filter( 'wordplus_payments_blocked', [ $this, 'blocked' ], 10, 3 );
        add_filter( 'wordplus_payments_tip_places', [ $this, 'tip_places' ] );
        add_action( 'wordplus_payments_members_ahead', [ $this, 'members_ahead' ] );
        add_action( 'better_messages_account_state_changed', [ $this, 'members_ahead' ], 10, 0 );
    }

    public function member_facts( $answers, $member )
    {
        if ( ! is_array( $answers ) || ! $this->here() ) {
            return $answers;
        }
        $site = get_current_blog_id();
        $member = (int) $member;
        $answers[ dirname( $this->file ) ] = $this->ahead[ $site ][ $member ] ?? $this->read( [ $member ] )[ $member ] ?? [];
        unset( $this->ahead[ $site ][ $member ] );
        return $answers;
    }

    public function members_ahead( $members = [] )
    {
        $this->ahead = $members && $this->here() ? [ get_current_blog_id() => $this->read( (array) $members ) ] : [];
    }

    public function blocked( $answers, $member, $other )
    {
        if ( is_array( $answers ) && $this->here() ) {
            $answers[ dirname( $this->file ) ] = $this->between( (int) $member, (int) $other );
        }
        return $answers;
    }

    private function here()
    {
        return get_current_blog_id() === $this->site || isset( get_site_option( 'active_sitewide_plugins', [] )[ $this->file ] ) ||
            in_array( $this->file, (array) get_option( 'active_plugins', [] ), true );
    }

    public function tip_places( $places )
    {
        if ( is_array( $places ) && $this->here() ) {
            /* translators: %s: "Send a tip", as it stands in the menu of a conversation. */
            $places[] = sprintf( _x( 'People find “%s” in the menu of their conversation with you.', 'Tips', 'bp-better-messages' ), _x( 'Send a tip', 'Tips', 'bp-better-messages' ) );
        }
        return $places;
    }

    private function read( $members )
    {
        $members = array_filter( array_map( 'intval', $members ) );
        if ( ! $members ) {
            return [];
        }
        $suspended = $this->column( 'SELECT `user_id` FROM `' . bm_get_table( 'moderation' ) . "` WHERE `thread_id` = 0 AND `type` = 'suspend'
            AND ( `expiration` IS NULL OR `expiration` > NOW() ) AND `user_id` IN (" . implode( ',', $members ) . ')' );
        $guests = array_filter( $members, static function ( $member ) {
            return $member < 0;
        } );
        $bots = $guests ? $this->column( 'SELECT -1 * `id` FROM `' . bm_get_table( 'guests' ) . '` WHERE `bot_id` > 0 AND `id` IN (' .
            implode( ',', array_map( 'abs', $guests ) ) . ')' ) : [];
        $tells = null !== $suspended || Better_Messages()->anti_spam->can_suspend();
        $facts = [];
        foreach ( $members as $member ) {
            $bot = $member > 0 ? false : ( null === $bots ? null : isset( $bots[ $member ] ) );
            $facts[ $member ] = ( $tells ? [ 'suspended' => null === $suspended ? null : isset( $suspended[ $member ] ) ] : [] ) +
                [ 'bot' => $bot, 'guest' => $member > 0 || null === $bot ? $bot : ! $bot ];
        }
        return $facts;
    }

    private function column( $query )
    {
        global $wpdb;
        $ids = $wpdb->get_col( $query );
        return $wpdb->last_error ? null : array_fill_keys( array_map( 'intval', $ids ), true );
    }

    private function between( $one, $two )
    {
        global $wpdb;
        $settings = get_current_blog_id() === $this->site ? Better_Messages()->settings : get_option( 'bp-better-chat-settings', [] );
        if ( $one === $two || '1' !== (string) ( $settings['allowUsersBlock'] ?? '0' ) ) {
            return false;
        }
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT `user_id`, `meta_value` FROM `{$wpdb->usermeta}` WHERE `meta_key` = 'bm_blocked_users' AND `user_id` IN ( %d, %d )", $one, $two
        ) );
        $known = ! $wpdb->last_error;
        $lists = [];
        foreach ( (array) $rows as $row ) {
            $lists[ (int) $row->user_id ] = maybe_unserialize( $row->meta_value );
        }
        $guest = min( $one, $two );
        if ( $guest < 0 ) {
            $lists[ $guest ] = Better_Messages()->guests->get_guest_meta( $guest, 'bm_blocked_users' );
            $known = $known && ! $wpdb->last_error;
        }
        foreach ( $lists as $member => $list ) {
            if ( is_array( $list ) && isset( $list[ $member === $one ? $two : $one ] ) ) {
                return true;
            }
            $known = $known && ( is_array( $list ) || in_array( $list, [ '', null ], true ) );
        }
        return $known ? false : null;
    }
}
