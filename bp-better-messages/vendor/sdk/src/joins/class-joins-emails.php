<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Joins_Emails' ) ) {
    final class WordPlus_SDK_Joins_Emails
    {
        const EVENT = 'wordplus_join_email';

        const SENT = 'wordplus_join_mailed';

        const AFTER = 600;

        const TRIES = 6;

        private $joins;

        private $waiting = array();

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function later( $id )
        {
            wp_schedule_single_event( time() + self::AFTER, self::EVENT, array( (int) $id ) );
        }

        public function paid( $id )
        {
            $id = (int) $id;

            if ( ! $this->joins->made_here( $id ) || get_user_meta( $id, self::SENT, true ) || in_array( $id, $this->waiting, true ) ) {
                return;
            }

            $this->waiting[] = $id;

            if ( 1 === count( $this->waiting ) ) {
                add_action( 'shutdown', array( $this, 'send_waiting' ), 1000 );
            }
        }

        public function send_waiting()
        {
            $waiting       = $this->waiting;
            $this->waiting = array();

            if ( ! $waiting ) {
                return;
            }

            if ( function_exists( 'fastcgi_finish_request' ) ) {
                fastcgi_finish_request();
            } elseif ( function_exists( 'litespeed_finish_request' ) ) {
                litespeed_finish_request();
            }

            ignore_user_abort( true );

            foreach ( $waiting as $id ) {
                $this->send( $id );
            }
        }

        public function send( $id )
        {
            $id     = (int) $id;
            $limits = $this->joins->limits();
            $lock   = $limits->lock( 'mail:' . $id );

            if ( false === $lock ) {
                return $this->again( $id );
            }

            try {
                wp_cache_delete( $id, 'user_meta' );
                $user = get_user_by( 'id', $id );

                if ( ! $user || ! $this->joins->made_here( $user ) || get_user_meta( $id, self::SENT, true ) || $this->joins->owner()->disowned( $user ) || ! is_email( $user->user_email ) ) {
                    return false;
                }

                $confirm  = $this->joins->owner()->waits( $user );
                $password = (bool) get_user_meta( $id, WordPlus_SDK_Joins::NO_PASSWORD, true );

                if ( ! $confirm && ! $password ) {
                    return false;
                }

                update_user_meta( $id, self::SENT, time() );
            } finally {
                $limits->unlock( $lock );
            }

            if ( ! get_user_meta( $id, self::SENT, true ) ) {
                return $this->again( $id );
            }

            if ( $this->mail( $user, $confirm, $password ) ) {
                wp_clear_scheduled_hook( self::EVENT, array( $id ) );
                delete_user_meta( $id, self::SENT . '_tries' );

                return true;
            }

            delete_user_meta( $id, self::SENT );

            return $this->again( $id );
        }

        private function again( $id )
        {
            $tries = 1 + (int) get_user_meta( $id, self::SENT . '_tries', true );

            if ( $tries < self::TRIES && ! wp_next_scheduled( self::EVENT, array( $id ) ) ) {
                update_user_meta( $id, self::SENT . '_tries', $tries );
                wp_schedule_single_event( time() + self::AFTER * $tries, self::EVENT, array( $id ) );
            }

            return false;
        }

        private function mail( $user, $confirm, $password )
        {
            $switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( (int) $user->ID );

            try {
                $this->joins->sdk()->load_text_domain();

                $site  = self::site();
                $key   = $password ? get_password_reset_key( $user ) : '';
                $reset = is_string( $key ) && '' !== $key ? network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( (string) $user->user_login ), 'login' ) : '';
                $link  = $confirm ? $this->joins->pages()->link( $user ) : '';

                if ( '' === $reset && '' === $link ) {
                    return true;
                }

                /* translators: %s: the site's name */
                $subject = sprintf( __( 'Your account on %s', 'wordplus-sdk' ), $site );
                /* translators: 1: the site's name, 2: an email address */
                $text    = sprintf( __( 'What you buy on %1$s is kept in an account with the address %2$s.', 'wordplus-sdk' ), $site, $user->user_email );
                $ask     = __( 'Please confirm that this was you. If it wasn’t, you can close the account there.', 'wordplus-sdk' );
                $choose  = __( 'Choose a password to log in on other devices too. The link works for a day. After that, press “Lost your password?” where you log in.', 'wordplus-sdk' );
                $blocks  = array( array( 'type' => 'text', 'text' => $text ) );
                $lines   = array( $text );
                $button  = array();

                if ( '' !== $link ) {
                    $blocks[] = array( 'type' => 'text', 'text' => $ask );
                    $button   = array( 'label' => __( 'Confirm that this was you', 'wordplus-sdk' ), 'url' => $link );
                    array_push( $lines, $ask, $link );
                }

                if ( '' !== $reset ) {
                    $label = __( 'Choose a password', 'wordplus-sdk' );

                    if ( $button ) {
                        $blocks[] = array( 'type' => 'buttons', 'items' => array( $button ) );
                        $blocks[] = array( 'type' => 'note', 'text' => $choose );
                        $blocks[] = array( 'type' => 'quiet', 'text' => '{link}', 'label' => $label, 'url' => $reset );
                        $button   = array();
                    } else {
                        $blocks[] = array( 'type' => 'text', 'text' => $choose );
                        $button   = array( 'label' => $label, 'url' => $reset );
                    }

                    array_push( $lines, $choose, $reset );
                }

                return WordPlus_SDK::for_who_asked( function () use ( $user, $subject, $blocks, $button, $lines ) {
                    return $this->joins->codes()->mail( (string) $user->user_email, $subject, $blocks, $button, $lines, $subject );
                } );
            } finally {
                if ( $switched ) {
                    restore_previous_locale();
                }
            }
        }

        public function tell_owner( $id, $email, $ends = false )
        {
            $to   = (string) get_option( 'admin_email' );
            $user = get_user_by( 'id', (int) $id );

            if ( ! $user || ! is_email( $to ) ) {
                return;
            }

            $site = self::site();
            $made = (int) get_user_meta( (int) $id, WordPlus_SDK_Joins::MADE, true );
            /* translators: %s: the site's name */
            $subject = sprintf( __( 'Somebody else’s address was used on %s', 'wordplus-sdk' ), $site );
            $text    = __( 'A guest used an address that isn’t theirs. Its owner told us, so the account is closed and nobody can log in to it.', 'wordplus-sdk' );
            $stays   = $ends
                ? __( 'If something was paid with it, its payments and orders stay as they are. A plan ends with the time that is paid, and nothing is refunded unless you do it.', 'wordplus-sdk' )
                : __( 'If something was paid with it, its payments, plans and orders stay as they are. A plan goes on renewing until you end it, and nothing is refunded unless you do it.', 'wordplus-sdk' );
            $rows    = array(
                array( 'label' => __( 'Address', 'wordplus-sdk' ), 'value' => $email ),
                array( 'label' => __( 'Name', 'wordplus-sdk' ), 'value' => (string) $user->display_name ),
                array( 'label' => __( 'Account', 'wordplus-sdk' ), 'value' => (string) $user->user_login ),
                array( 'label' => __( 'Made', 'wordplus-sdk' ), 'value' => (string) wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'H:i' ), $made ) ),
            );
            $url     = admin_url( 'user-edit.php?user_id=' . (int) $id );
            $lines   = array( $text );

            foreach ( $rows as $row ) {
                $lines[] = $row['label'] . ': ' . $row['value'];
            }

            array_push( $lines, $stays, $url );

            $this->joins->codes()->mail( $to, $subject, array(
                array( 'type' => 'text', 'text' => $text ),
                array( 'type' => 'fields', 'rows' => $rows ),
                array( 'type' => 'text', 'text' => $stays ),
            ), array( 'label' => __( 'Open the account', 'wordplus-sdk' ), 'url' => $url ), $lines, $subject );
        }

        public function ask( $user, array $items )
        {
            $switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( (int) $user->ID );

            try {
                $this->joins->sdk()->load_text_domain();

                $question = $this->joins->question();
                $site     = self::site();
                $open     = array_values( array_filter( $items, static fn( $item ) => '' === $item['say'] ) );
                $url      = $this->joins->pages()->question_link( $user );
                /* translators: %s: the site's name */
                $subject = sprintf( __( 'Is this yours on %s?', 'wordplus-sdk' ), $site );
                /* translators: 1: the site's name, 2: an email address */
                $text   = sprintf( __( 'You confirmed your address %2$s on %1$s in another browser than the one that paid. Please say whether this is yours, as it is charged again and again.', 'wordplus-sdk' ), $site, $user->user_email );
                $rows   = array();
                $format = get_option( 'date_format', 'F j, Y' );

                foreach ( $items as $item ) {
                    $say = $question->words( $item );

                    if ( '' === $say && $item['next'] > 0 ) {
                        $day = (string) wp_date( $format, $item['next'] );
                        /* translators: %s: a date */
                        $say = $item['first'] ? sprintf( __( 'First payment on %s.', 'wordplus-sdk' ), $day ) : sprintf( __( 'Next payment on %s.', 'wordplus-sdk' ), $day );
                    }

                    $rows[] = array( 'label' => (string) $item['name'], 'value' => implode( '. ', array_filter( array( (string) $item['costs'], $say ), 'strlen' ) ) );
                }

                $unless = implode( ' ', $question->unless( $open ) );
                $blocks = array( array( 'type' => 'text', 'text' => $text ), array( 'type' => 'fields', 'rows' => $rows ) );
                $lines  = array( $text );

                foreach ( $rows as $row ) {
                    $lines[] = $row['label'] . ': ' . $row['value'];
                }

                if ( '' !== $unless ) {
                    $blocks[] = array( 'type' => 'text', 'text' => $unless );
                    $lines[]  = $unless;
                }

                $lines[] = $url;

                return WordPlus_SDK::for_who_asked( function () use ( $user, $subject, $blocks, $url, $lines ) {
                    return $this->joins->codes()->mail( (string) $user->user_email, $subject, $blocks, array( 'label' => __( 'Say what is yours', 'wordplus-sdk' ), 'url' => $url ), $lines, $subject );
                } );
            } finally {
                if ( $switched ) {
                    restore_previous_locale();
                }
            }
        }

        public function tell_unanswered( $id, array $plans )
        {
            $to   = (string) get_option( 'admin_email' );
            $user = get_user_by( 'id', (int) $id );

            if ( ! $user || ! is_email( $to ) ) {
                return true;
            }

            $this->joins->sdk()->load_text_domain();

            $rows   = array();
            $goes   = false;
            $format = get_option( 'date_format', 'F j, Y' );

            foreach ( $plans as $plan ) {
                $day  = $plan['ends'] > 0 ? (string) wp_date( $format, (int) $plan['ends'] ) : '';
                $goes = $goes || $plan['goes'];
                /* translators: %s: a date */
                $what   = $plan['goes'] ? ( '' !== $day ? sprintf( __( 'goes on, next payment on %s', 'wordplus-sdk' ), $day ) : __( 'goes on', 'wordplus-sdk' ) ) : ( '' !== $day ? sprintf( __( 'ends on %s', 'wordplus-sdk' ), $day ) : __( 'has ended', 'wordplus-sdk' ) );
                $rows[] = array(
                    'label' => (string) $plan['name'],
                    /* translators: 1: an order's number, 2: what became of a plan, as "ends on 3 January 2027" */
                    'value' => $plan['order'] > 0 ? sprintf( __( 'Order %1$d, %2$s', 'wordplus-sdk' ), $plan['order'], $what ) : $what,
                );
            }

            /* translators: %s: the site's name */
            $subject = sprintf( _n( 'Nobody said whose a plan is on %s', 'Nobody said whose some plans are on %s', count( $plans ), 'wordplus-sdk' ), self::site() );
            $text    = __( 'A guest paid and got an account. Later its address was confirmed in another browser, so we asked there whether this is theirs. Nobody answered in time.', 'wordplus-sdk' );
            $then    = $goes
                ? __( 'Somebody may go on paying for an account that isn’t theirs. Ask the member, or end the plan yourself.', 'wordplus-sdk' )
                : __( 'Nothing more is charged for it. What was paid stays as it is, and nothing is refunded unless you do it.', 'wordplus-sdk' );
            $rows[]  = array( 'label' => __( 'Name', 'wordplus-sdk' ), 'value' => (string) $user->display_name );
            $rows[]  = array( 'label' => __( 'Address', 'wordplus-sdk' ), 'value' => (string) $user->user_email );
            $url     = admin_url( 'user-edit.php?user_id=' . (int) $id );
            $lines   = array( $text );

            foreach ( $rows as $row ) {
                $lines[] = $row['label'] . ': ' . $row['value'];
            }

            array_push( $lines, $then, $url );

            return $this->joins->codes()->mail( $to, $subject, array(
                array( 'type' => 'text', 'text' => $text ),
                array( 'type' => 'fields', 'rows' => $rows ),
                array( 'type' => 'text', 'text' => $then ),
            ), array( 'label' => __( 'Open the account', 'wordplus-sdk' ), 'url' => $url ), $lines, $subject );
        }

        public function tell_left( $id, array $plans, $asked = false )
        {
            $to   = (string) get_option( 'admin_email' );
            $user = get_user_by( 'id', (int) $id );

            if ( ! $user || ! is_email( $to ) ) {
                return true;
            }

            $this->joins->sdk()->load_text_domain();

            $many = count( $plans );
            /* translators: %s: the site's name */
            $subject = sprintf( _n( 'Please end a plan yourself on %s', 'Please end some plans yourself on %s', $many, 'wordplus-sdk' ), self::site() );
            $text    = _n( 'An account was closed because somebody had used another person’s address. Its plan should end with the time that is paid, but the payment company couldn’t be told. Until you end the plan, it goes on charging.', 'An account was closed because somebody had used another person’s address. Its plans should end with the time that is paid, but the payment company couldn’t be told about these. Until you end them, they go on charging.', $many, 'wordplus-sdk' );
            $text    = $asked ? _n( 'A plan should end, as its member said so or nobody said that it is theirs, but the payment company couldn’t be told. Until you end the plan, it goes on charging.', 'Some plans should end, as their member said so or nobody said that they are theirs, but the payment company couldn’t be told. Until you end them, they go on charging.', $many, 'wordplus-sdk' ) : $text;
            $rows    = array();
            $why     = array();

            foreach ( $plans as $plan ) {
                $rows[] = array(
                    'label' => (string) $plan['name'],
                    /* translators: 1: a payment company, as PayPal, 2: a date */
                    'value' => $plan['next'] > time() ? sprintf( __( '%1$s, next payment on %2$s', 'wordplus-sdk' ), $plan['company'], (string) wp_date( get_option( 'date_format', 'F j, Y' ), (int) $plan['next'] ) ) : (string) $plan['company'],
                );
                $why[]  = (string) $plan['why'];
            }

            $rows[] = array( 'label' => __( 'Name', 'wordplus-sdk' ), 'value' => (string) $user->display_name );
            $rows[] = array( 'label' => __( 'Account', 'wordplus-sdk' ), 'value' => (string) $user->user_login );
            $why    = array_values( array_unique( array_filter( $why ) ) );
            $url    = admin_url( 'user-edit.php?user_id=' . (int) $id );
            $lines  = array( $text );
            $blocks = array( array( 'type' => 'text', 'text' => $text ), array( 'type' => 'fields', 'rows' => $rows ) );

            foreach ( $rows as $row ) {
                $lines[] = $row['label'] . ': ' . $row['value'];
            }

            foreach ( $why as $one ) {
                $blocks[] = array( 'type' => 'text', 'text' => $one );
                $lines[]  = $one;
            }

            $lines[] = $url;

            return $this->joins->codes()->mail( $to, $subject, $blocks, array( 'label' => __( 'Open the account', 'wordplus-sdk' ), 'url' => $url ), $lines, $subject );
        }

        public function tell_full( $most )
        {
            $to     = (string) get_option( 'admin_email' );
            $limits = $this->joins->limits();

            if ( ! is_email( $to ) || 0 !== $limits->take( 'site:told', 1, DAY_IN_SECONDS ) ) {
                return false;
            }

            $this->joins->sdk()->load_text_domain();

            /* translators: %s: the site's name */
            $subject = sprintf( __( 'Many guests got accounts on %s', 'wordplus-sdk' ), self::site() );
            /* translators: %s: a number */
            $text = sprintf( _n( '%s guest paid or began to pay in the last hour and got an account. That is the most you allow, so the next one has to wait until the hour is over.', '%s guests paid or began to pay in the last hour and got an account each. That is the most you allow, so the next ones have to wait until the hour is over.', $most, 'wordplus-sdk' ), number_format_i18n( $most ) );
            $then = __( 'If your site sells well right now, allow more in the settings for guests. If you don’t know these guests, look at your new members first.', 'wordplus-sdk' );
            $url  = admin_url( 'users.php?orderby=registered&order=desc' );
            $sent = $this->joins->codes()->mail( $to, $subject, array(
                array( 'type' => 'text', 'text' => $text ),
                array( 'type' => 'text', 'text' => $then ),
            ), array( 'label' => __( 'See new members', 'wordplus-sdk' ), 'url' => $url ), array( $text, $then, $url ), $subject );

            if ( ! $sent ) {
                $limits->give_back( 'site:told' );
            }

            return $sent;
        }

        private static function site()
        {
            return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        }
    }
}
