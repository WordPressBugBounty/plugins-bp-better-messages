<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Poly_Community_Kits' ) ) {

    class Better_Messages_Poly_Community_Kits
    {

        private $kits = array();

        private static $instance = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new Better_Messages_Poly_Community_Kits();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_action( 'poly_community_kits_changed', array( $this, 'forget' ) );
            add_action( 'poly_community_flush_runtime', array( $this, 'forget' ) );

            add_action( 'better_messages_before_new_thread', array( $this, 'matching_before_new_thread' ), 30, 2 );
            add_filter( 'better_messages_can_send_message', array( $this, 'matching_can_send_message' ), 30, 3 );

            add_action( 'better_messages_before_new_thread', array( $this, 'minors_before_new_thread' ), 40, 2 );
            add_filter( 'better_messages_can_send_message', array( $this, 'minors_can_send_message' ), 40, 3 );
            add_filter( 'better_messages_can_add_participant', array( $this, 'minors_can_add_participant' ), 40, 3 );
            add_filter( 'better_messages_call_create_custom_error', array( $this, 'minors_call_error' ), 40, 3 );
            add_filter( 'better_messages_private_call_allowed_error', array( $this, 'minors_private_call_error' ), 40, 4 );
            add_filter( 'better_messages_search_user_results', array( $this, 'minors_search_results' ), 40, 3 );
            add_filter( 'better_messages_get_friends', array( $this, 'minors_friends' ), 40, 2 );
            add_filter( 'better_messages_predefined_suggestions_user_ids', array( $this, 'minors_suggestions' ), 40 );
            add_filter( 'better_messages_rest_user_item', array( $this, 'minors_user_item' ), 40, 2 );
        }

        public function forget()
        {
            $this->kits = array();
        }

        private function kit( $slug )
        {
            if ( ! array_key_exists( $slug, $this->kits ) ) {
                $this->kits[ $slug ] = Poly_Community()->kits->on( $slug ) ? Poly_Community()->kits->get( $slug ) : null;
            }

            return $this->kits[ $slug ];
        }

        private function matching()
        {
            $kit = $this->kit( 'matching' );

            return $kit && $kit->messages_kept() ? $kit : null;
        }

        public function matching_before_new_thread( &$args, &$errors )
        {
            $kit = $this->matching();

            if ( ! $kit ) {
                return;
            }

            $sender     = (int) Better_Messages()->functions->get_current_user_id();
            $recipients = isset( $args['recipients'] ) ? (array) $args['recipients'] : array();

            foreach ( $recipients as $recipient ) {
                $recipient = (int) $recipient;

                if ( $recipient > 0 && $recipient !== $sender && ! $kit->may_message( $sender, $recipient ) ) {
                    $errors['poly_matching'] = $kit->refusal_for( $recipient );
                    return;
                }
            }
        }

        public function matching_can_send_message( $allowed, $user_id, $thread_id )
        {
            global $bp_better_messages_restrict_send_message;

            $kit = $this->matching();

            if ( ! $kit || ! $allowed || 'thread' !== Better_Messages()->functions->get_thread_type( (int) $thread_id ) || $kit->is_staff( (int) $user_id ) ) {
                return $allowed;
            }

            $others = array_diff( array_map( 'intval', (array) Better_Messages()->functions->get_recipients_ids( (int) $thread_id ) ), array( (int) $user_id ) );

            foreach ( $others as $other ) {
                if ( $kit->is_staff( $other ) ) {
                    return $allowed;
                }
            }

            foreach ( $others as $other ) {
                if ( $other > 0 && ! $kit->may_message( (int) $user_id, $other ) ) {
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                    $bp_better_messages_restrict_send_message['poly_matching'] = $kit->refusal_for( $other );
                    return false;
                }
            }

            return $allowed;
        }

        private function minors()
        {
            return $this->kit( 'minors' );
        }

        private function private_thread( $thread_id )
        {
            return 'thread' === Better_Messages()->functions->get_thread_type( (int) $thread_id );
        }

        private function others_in( $thread_id, $user_id )
        {
            return array_values( array_diff( array_map( 'intval', (array) Better_Messages()->functions->get_recipients_ids( (int) $thread_id ) ), array( (int) $user_id ) ) );
        }

        public function minors_before_new_thread( &$args, &$errors )
        {
            $kit = $this->minors();

            if ( ! $kit ) {
                return;
            }

            $sender = (int) Better_Messages()->functions->get_current_user_id();
            $people = array_values( array_unique( array_merge( array( $sender ), array_map( 'intval', isset( $args['recipients'] ) ? (array) $args['recipients'] : array() ) ) ) );

            foreach ( $people as $i => $one ) {
                foreach ( array_slice( $people, $i + 1 ) as $two ) {
                    if ( ! $kit->may_meet( $one, $two, $people ) ) {
                        $errors['poly_minors'] = $kit->refusal();
                        return;
                    }
                }
            }
        }

        public function minors_can_send_message( $allowed, $user_id, $thread_id )
        {
            global $bp_better_messages_restrict_send_message;

            $kit = $this->minors();

            if ( ! $kit || ! $allowed || ! $this->private_thread( $thread_id ) ) {
                return $allowed;
            }

            if ( ! $kit->may_join( (int) $user_id, $this->others_in( $thread_id, $user_id ) ) ) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
                $bp_better_messages_restrict_send_message['poly_minors'] = $kit->refusal();
                return false;
            }

            return $allowed;
        }

        public function minors_can_add_participant( $can, $thread_id, $user_id )
        {
            $kit = $this->minors();

            if ( ! $kit || ! $can || ! $this->private_thread( $thread_id ) ) {
                return $can;
            }

            return $kit->may_join( (int) $user_id, $this->others_in( $thread_id, $user_id ) );
        }

        public function minors_call_error( $error, $thread_id, $user_id )
        {
            $kit = $this->minors();

            if ( ! $kit || '' !== (string) $error || ! $this->private_thread( $thread_id ) ) {
                return $error;
            }

            return $kit->may_join( (int) $user_id, $this->others_in( $thread_id, $user_id ) ) ? $error : $kit->refusal();
        }

        public function minors_private_call_error( $error, $thread_id, $user_id, $target )
        {
            $kit = $this->minors();

            if ( ! $kit || '' !== (string) $error ) {
                return $error;
            }

            return $kit->may_contact( (int) $user_id, (int) $target ) ? $error : $kit->refusal();
        }

        public function minors_search_results( $ids, $search, $user_id )
        {
            $kit = $this->minors();

            if ( ! $kit ) {
                return $ids;
            }

            $ids = array_map( 'intval', (array) $ids );
            $kit->ages->wait_for( array_merge( $ids, array( (int) $user_id ) ) );

            return array_values( array_filter( $ids, function ( $id ) use ( $kit, $user_id ) {
                return $kit->may_contact( (int) $user_id, $id );
            } ) );
        }

        public function minors_friends( $friends, $user_id )
        {
            $kit = $this->minors();

            if ( ! $kit ) {
                return $friends;
            }

            $ids = array();
            foreach ( (array) $friends as $friend ) {
                $ids[] = (int) ( is_array( $friend ) ? ( $friend['id'] ?? 0 ) : ( is_object( $friend ) ? ( $friend->id ?? 0 ) : $friend ) );
            }
            $kit->ages->wait_for( array_merge( $ids, array( (int) $user_id ) ) );

            return array_values( array_filter( (array) $friends, function ( $friend ) use ( $kit, $user_id ) {
                $id = (int) ( is_array( $friend ) ? ( $friend['id'] ?? 0 ) : ( is_object( $friend ) ? ( $friend->id ?? 0 ) : $friend ) );
                return $kit->may_contact( (int) $user_id, $id );
            } ) );
        }

        public function minors_suggestions( $ids )
        {
            $kit = $this->minors();

            if ( ! $kit ) {
                return $ids;
            }

            if ( is_array( $ids ) && $ids ) {
                return array_values( array_filter( array_map( 'intval', $ids ), function ( $id ) use ( $kit ) {
                    return $kit->may_contact( (int) Better_Messages()->functions->get_current_user_id(), $id );
                } ) ) ?: array( 0 );
            }

            $user_id = (int) Better_Messages()->functions->get_current_user_id();
            $found   = array_map( 'intval', array_keys( (array) Better_Messages()->functions->get_friends_sorted( $user_id, 12 ) ) );

            if ( count( $found ) < 12 && ( '1' === (string) Better_Messages()->settings['searchAllUsers'] || ! Better_Messages()->functions->is_friends_active() ) && ! Better_Messages()->functions->is_only_friends_mode() ) {
                $found = array_merge( $found, array_map( 'intval', array_keys( (array) Better_Messages()->functions->get_users_sorted( $user_id, $found, 40 ) ) ) );
            }

            $kit->ages->wait_for( array_merge( $found, array( $user_id ) ) );

            $allowed = array_slice( array_values( array_filter( $found, function ( $id ) use ( $kit, $user_id ) {
                return $kit->may_contact( $user_id, $id );
            } ) ), 0, 12 );

            return $allowed ? $allowed : array( 0 );
        }

        public function minors_user_item( $item, $user_id )
        {
            $kit = $this->minors();

            if ( $kit && is_array( $item ) && isset( $item['lastActive'] ) && $kit->ages->is_protected( (int) $user_id ) ) {
                $item['lastActive'] = gmdate( 'Y-m-d H:i:s', 0 );
            }

            return $item;
        }
    }
}
