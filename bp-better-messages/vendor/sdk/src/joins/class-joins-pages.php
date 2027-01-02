<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-joins-asked.php';

if ( ! class_exists( 'WordPlus_SDK_Joins_Pages' ) ) {
    final class WordPlus_SDK_Joins_Pages
    {
        const ARG = 'wordplus_join';

        const CODE = 'code';

        const PLANS = 'plans';

        const QUIET = 'quiet';

        const NOT_BEFORE = array( 'pay', 'pay_card', WordPlus_SDK::PAYMENTS_PLAN, WordPlus_SDK::PAYMENTS_SWITCH, WordPlus_SDK::PAYMENTS_AGREE, 'wordplus_calendar' );

        const MARKUP = array(
            'a'       => array( 'class' => true, 'href' => true ),
            'button'  => array( 'aria-label' => true, 'class' => true, 'name' => true, 'type' => true, 'value' => true ),
            'dd'      => array(),
            'div'     => array( 'class' => true ),
            'dl'      => array( 'class' => true ),
            'dt'      => array(),
            'form'    => array( 'action' => true, 'class' => true, 'method' => true ),
            'h2'      => array( 'class' => true ),
            'input'   => array( 'aria-describedby' => true, 'aria-invalid' => true, 'autocomplete' => true, 'autofocus' => true, 'class' => true, 'dir' => true, 'id' => true, 'inputmode' => true, 'maxlength' => true, 'name' => true, 'required' => true, 'type' => true, 'value' => true ),
            'label'   => array( 'for' => true ),
            'p'       => array( 'class' => true, 'id' => true, 'role' => true ),
            'section' => array( 'class' => true ),
        );

        const LASTS = 2592000;

        const NONCE = 'wordplus_join_page';

        private $joins;

        public function __construct( WordPlus_SDK_Joins $joins )
        {
            $this->joins = $joins;
        }

        public function link( $user )
        {
            $ends = time() + self::LASTS;

            return add_query_arg( self::ARG, (int) $user->ID . '.' . $ends . '.' . $this->sign( (int) $user->ID, $ends, $this->joins->owner()->address_key( $user->user_email ) ), home_url( '/' ) );
        }

        public function code_url( $to = '' )
        {
            $url = add_query_arg( self::ARG, self::CODE, home_url( '/' ) );

            return '' === (string) $to ? $url : add_query_arg( 'to', rawurlencode( (string) $to ), $url );
        }

        public function question_url( $to = '' )
        {
            $url = add_query_arg( self::ARG, self::PLANS, home_url( '/' ) );

            return '' === (string) $to ? $url : add_query_arg( 'to', rawurlencode( (string) $to ), $url );
        }

        public function question_link( $user )
        {
            $ends = time() + self::LASTS;

            return add_query_arg( self::ARG, self::PLANS . '.' . (int) $user->ID . '.' . $ends . '.' . $this->sign( (int) $user->ID, $ends, $this->joins->owner()->address_key( $user->user_email ), self::PLANS ), home_url( '/' ) );
        }

        public function quiet_link( $email )
        {
            $ends = time() + self::LASTS;
            $key  = $this->joins->owner()->address_key( $email );

            return add_query_arg( self::ARG, self::QUIET . '.' . $key . '.' . $ends . '.' . self::sign_quiet( $key, $ends ), home_url( '/' ) );
        }

        private static function sign_quiet( $key, $ends )
        {
            return substr( hash_hmac( 'sha256', self::QUIET . '|' . $key . '|' . $ends, wp_salt( 'auth' ) ), 0, 40 );
        }

        private function sign( $id, $ends, $address, $for = 'confirm' )
        {
            return substr( hash_hmac( 'sha256', $for . '|' . $id . '|' . $ends . '|' . (int) get_user_meta( $id, WordPlus_SDK_Joins::MADE, true ) . '|' . $address, wp_salt( 'auth' ) ), 0, 40 );
        }

        private function read( $link, $for = 'confirm' )
        {
            if ( ! preg_match( '/^(\d{1,19})\.(\d{10})\.([a-f0-9]{40})$/', $link, $parts ) || (int) $parts[2] < time() ) {
                return null;
            }

            $user = get_user_by( 'id', (int) $parts[1] );

            if ( ! $user || ! $this->joins->made_here( $user ) ) {
                return null;
            }

            $owner   = $this->joins->owner();
            $address = $owner->disowned( $user ) ? $owner->was( $user ) : $owner->address_key( $user->user_email );

            return hash_equals( $this->sign( (int) $user->ID, (int) $parts[2], $address, $for ), $parts[3] ) ? $user : null;
        }

        public function serve()
        {
            $asked = WordPlus_SDK_Joins_Asked::text( self::ARG );

            if ( '' === $asked ) {
                return $this->send_to_code() || $this->send_to_question();
            }

            $this->private_page();

            if ( self::CODE === $asked ) {
                $this->code_page();
            } elseif ( self::PLANS === $asked ) {
                $this->question_page( get_user_by( 'id', get_current_user_id() ), true );
            } elseif ( 0 === strpos( $asked, self::PLANS . '.' ) ) {
                $this->question_page( $this->read( substr( $asked, strlen( self::PLANS ) + 1 ), self::PLANS ), false );
            } elseif ( 0 === strpos( $asked, self::QUIET . '.' ) ) {
                $this->quiet_page( substr( $asked, strlen( self::QUIET ) + 1 ) );
            } else {
                $this->confirm_page( $this->read( $asked ), $asked );
            }

            return true;
        }

        public function send_to_code()
        {
            $user = get_user_by( 'id', get_current_user_id() );

            if ( ! $user || ! $this->opens_a_page() || ! $this->joins->owner()->asks( $user ) ) {
                return false;
            }

            WordPlus_SDK::no_page_cache( 'a guest’s account' );
            wp_safe_redirect( $this->code_url( $this->here() ) );

            return true;
        }

        private function send_to_question()
        {
            $id = get_current_user_id();

            if ( $id <= 0 || ! $this->opens_a_page() || WordPlus_SDK_Joins_Asked::any( self::NOT_BEFORE ) || ! $this->joins->question()->comes( $id ) ) {
                return false;
            }

            if ( ! apply_filters( 'wordplus_join_question_comes', true, $id ) || ! $this->joins->question()->seen( $id ) ) {
                return false;
            }

            WordPlus_SDK::no_page_cache( 'a guest’s account' );
            wp_safe_redirect( $this->question_url( $this->here() ) );

            return true;
        }

        private function here()
        {
            $home = wp_parse_url( home_url( '/' ) );
            $here = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

            return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/' . ltrim( $here, '/' );
        }

        private static function goes_to()
        {
            $to = wp_validate_redirect( WordPlus_SDK_Joins_Asked::url( 'to' ), home_url( '/' ) );

            return false !== strpos( $to, self::ARG . '=' ) ? home_url( '/' ) : $to;
        }

        private function opens_a_page()
        {
            if ( 'GET' !== self::method() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
                return false;
            }

            $for = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';

            if ( '' !== $for ) {
                return 'document' === $for;
            }

            return isset( $_SERVER['HTTP_ACCEPT'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ), 'text/html' );
        }

        private function confirm_page( $user, $link )
        {
            if ( ! $user ) {
                $this->draw( 404, __( 'This link doesn’t work anymore', 'wordplus-sdk' ), self::lead( __( 'To get into your account, press “Lost your password?” where you log in.', 'wordplus-sdk' ) ) . self::go_to( wp_login_url(), __( 'Log in', 'wordplus-sdk' ) ) );

                return;
            }

            $error  = '';
            $answer = '';

            if ( 'POST' === self::method() ) {
                if ( wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::confirm_nonce( $user ) ) ) {
                    $answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';
                } else {
                    $error = self::error( __( 'Something went wrong. Please try again.', 'wordplus-sdk' ) );
                }
            }

            if ( 'yes' === $answer || 'no' === $answer ) {
                $done = 'yes' === $answer ? $this->yes( $user ) : $this->joins->owner()->disown( $user );

                if ( is_wp_error( $done ) ) {
                    $this->draw( 503, __( 'Confirm that this was you', 'wordplus-sdk' ), self::error( $done->get_error_message() ) . $this->question( $user, ! $this->joins->disowned( $user ) ) );

                    return;
                }

                wp_safe_redirect( add_query_arg( self::ARG, $link, home_url( '/' ) ), 303 );

                return;
            }

            $owner = $this->joins->owner();
            $site  = self::site();
            $home  = self::go_to( home_url( '/' ), sprintf( /* translators: %s: the site's name */ __( 'Go to %s', 'wordplus-sdk' ), $site ) );

            if ( $owner->disowned( $user ) ) {
                $closed = $this->joins->plans()->ends( $user )
                    /* translators: %s: the site's name */
                    ? __( 'Nobody can use it anymore, and every browser is signed out of it. If it has a plan, that ends with the time that is paid. We told %s.', 'wordplus-sdk' )
                    /* translators: %s: the site's name */
                    : __( 'Nobody can use it anymore, and every browser is signed out of it. We told %s.', 'wordplus-sdk' );
                $left = get_user_by( 'id', (int) $user->ID );
                $left = $left && $owner->has_address_left( $left );

                $this->draw( 200, __( 'This account is closed', 'wordplus-sdk' ), $error . self::lead( sprintf( $closed, $site ) )
                    . ( $left ? self::lead( __( 'Your address isn’t free yet. We try again by ourselves, or press No once more.', 'wordplus-sdk' ) ) . $this->question( $user, false ) : $home ) );
            } elseif ( ! $owner->waits( $user ) ) {
                $this->draw( 200, __( 'Your address is confirmed', 'wordplus-sdk' ), self::lead( __( 'There is nothing more to do.', 'wordplus-sdk' ) ) . $home );
            } elseif ( $owner->held( $user ) ) {
                $this->draw( 200, __( 'Thank you', 'wordplus-sdk' ), $error . self::lead( __( 'The browser that paid asks once for a code from your email, the next time a page opens in it.', 'wordplus-sdk' ) ) . $home
                    . '<p class="wplus-join__why">' . esc_html__( 'Pressed it by mistake?', 'wordplus-sdk' ) . '</p>' . $this->question( $user, false ) );
            } else {
                $this->draw( 200, __( 'Confirm that this was you', 'wordplus-sdk' ), $error . $this->facts( $user ) . $this->question( $user, true ) );
            }
        }

        private function yes( $user )
        {
            $owner = $this->joins->owner();

            if ( ! $owner->waits( $user ) ) {
                return true;
            }

            if ( (int) get_current_user_id() === (int) $user->ID ) {
                $owner->settle( $user, (string) wp_get_session_token() );
            } else {
                $owner->hold( $user );
            }

            return true;
        }

        private static function confirm_nonce( $user )
        {
            return 'wordplus_join_confirm_' . (int) $user->ID;
        }

        private function question( $user, $both )
        {
            $no = $this->joins->plans()->can()
                ? __( 'If you press No, the account is closed, every browser is signed out of it, and a plan in it isn’t renewed.', 'wordplus-sdk' )
                : __( 'If you press No, the account is closed and every browser is signed out of it.', 'wordplus-sdk' );

            return '<form method="post" action="" class="wplus-join__form"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::confirm_nonce( $user ) ) ) . '">'
                . ( $both ? '<button type="submit" name="answer" value="yes" class="wplus-join__go">' . esc_html__( 'Yes, that was me', 'wordplus-sdk' ) . '</button>' : '' )
                . '<button type="submit" name="answer" value="no" class="wplus-join__go wplus-join__go--quiet">' . esc_html__( 'No, that wasn’t me', 'wordplus-sdk' ) . '</button></form>'
                . '<p class="wplus-join__why">' . esc_html( $no ) . '</p>';
        }

        private function facts( $user )
        {
            $site   = self::site();
            $bought = $this->bought( $user );
            $made   = (int) get_user_meta( (int) $user->ID, WordPlus_SDK_Joins::MADE, true );
            $rows   = array();

            if ( $bought ) {
                /* translators: 1: the site's name, 2: an email address */
                $lead                                       = sprintf( __( 'Somebody paid on %1$s with the address %2$s.', 'wordplus-sdk' ), $site, $user->user_email );
                $rows[ __( 'Paid for', 'wordplus-sdk' ) ] = $bought['title'] . ( '' !== $bought['amount'] ? ' · ' . $bought['amount'] : '' );
                $rows[ __( 'When', 'wordplus-sdk' ) ]     = self::when( $bought['at'] );
            } else {
                /* translators: 1: the site's name, 2: an email address */
                $lead                                   = sprintf( __( 'Somebody got an account on %1$s with the address %2$s.', 'wordplus-sdk' ), $site, $user->user_email );
                $rows[ __( 'When', 'wordplus-sdk' ) ] = self::when( $made );
            }

            $rows[ __( 'Name', 'wordplus-sdk' ) ]    = (string) $user->display_name;
            $rows[ __( 'Browser', 'wordplus-sdk' ) ] = $this->joins->accounts()->made_with( $user );

            $list = '';

            foreach ( array_filter( $rows, 'strlen' ) as $label => $value ) {
                $list .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
            }

            return self::lead( $lead ) . '<dl class="wplus-join__facts">' . $list . '</dl>';
        }

        private function bought( $user )
        {
            $first = null;
            $pay   = $this->joins->payments();

            if ( $pay && $pay->store()->exists() ) {
                $paid = $pay->orders( array( 'user' => (int) $user->ID, 'status' => array( 'paid', 'partly_refunded', 'refunded' ), 'limit' => 200 ) );
                $paid = is_array( $paid ) && $paid ? $pay->view( end( $paid ) ) : null;

                if ( $paid ) {
                    $first = array( 'title' => (string) ( $paid['product']['title'] ?? __( 'Payment', 'wordplus-sdk' ) ), 'amount' => (string) $paid['formatted'], 'at' => (int) ( $paid['paid_at'] ? $paid['paid_at'] : $paid['created_at'] ) );
                }
            }

            $first = apply_filters( 'wordplus_join_bought', $first, (int) $user->ID );

            return is_array( $first ) && ! empty( $first['title'] ) ? array( 'title' => (string) $first['title'], 'amount' => (string) ( $first['amount'] ?? '' ), 'at' => (int) ( $first['at'] ?? 0 ) ) : null;
        }

        private function code_page()
        {
            $user = get_user_by( 'id', get_current_user_id() );
            $to   = self::goes_to();

            if ( ! $user || ! $this->joins->owner()->waits( $user ) ) {
                wp_safe_redirect( $to );

                return;
            }

            $codes = $this->joins->codes();
            $sent  = false;
            $error = '';
            $do    = '';

            if ( 'POST' === self::method() ) {
                if ( wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '', self::NONCE ) ) {
                    $do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
                } else {
                    $error = __( 'Something went wrong. Please try again.', 'wordplus-sdk' );
                }
            }

            if ( 'out' === $do ) {
                wp_logout();
                wp_safe_redirect( home_url( '/' ) );

                return;
            }

            $email = strtolower( trim( (string) $user->user_email ) );

            if ( 'code' === $do ) {
                $code    = isset( $_POST['code'] ) && is_string( $_POST['code'] ) ? (string) preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
                $checked = 6 === strlen( $code ) ? $codes->check( $email, $code ) : new WP_Error( 'join_code', __( 'Enter the six digits from the email.', 'wordplus-sdk' ) );

                if ( true === $checked ) {
                    $this->joins->owner()->settle( $user, (string) wp_get_session_token() );
                    $codes->know( $user );
                    wp_safe_redirect( $to );

                    return;
                }

                $sent  = true;
                $error = $checked->get_error_message();
            } elseif ( 'send' === $do ) {
                $done  = $codes->send( $email, $user, (string) $user->display_name, true );
                $sent  = true === $done;
                $error = $sent ? '' : $done->get_error_message();
            }

            /* translators: %s: an email address */
            $lead  = $sent ? sprintf( __( 'We sent a code to %s.', 'wordplus-sdk' ), $user->user_email ) : sprintf( __( 'We send a code to %s. Type it here and go on.', 'wordplus-sdk' ), $user->user_email );
            $nonce = '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '">';
            $form  = $sent
                ? '<div class="wplus-join__field"><label for="wplus-join-code">' . esc_html__( 'Your code', 'wordplus-sdk' ) . '</label><input id="wplus-join-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" dir="ltr" required autofocus' . ( '' !== $error ? ' aria-invalid="true" aria-describedby="wplus-join-error"' : '' ) . '></div>'
                    . '<button type="submit" name="do" value="code" class="wplus-join__go">' . esc_html__( 'Continue', 'wordplus-sdk' ) . '</button>'
                : '<button type="submit" name="do" value="send" class="wplus-join__go">' . esc_html__( 'Send the code', 'wordplus-sdk' ) . '</button>';

            $this->draw( 200, __( 'Confirm your address', 'wordplus-sdk' ), self::lead( $lead ) . ( '' !== $error ? self::error( $error ) : '' )
                . '<form method="post" action="" class="wplus-join__form">' . $nonce . $form . '</form>'
                . '<form method="post" action="" class="wplus-join__have">' . $nonce
                . ( $sent ? '<button type="submit" name="do" value="send" class="wplus-join__link">' . esc_html__( 'Send a new code', 'wordplus-sdk' ) . '</button>' : '' )
                . '<button type="submit" name="do" value="out" class="wplus-join__link">' . esc_html__( 'Log out', 'wordplus-sdk' ) . '</button></form>' );
        }

        private function question_page( $user, $in )
        {
            if ( ! $user || ! $this->joins->question()->asked( $user->ID ) || $this->joins->disowned( $user ) ) {
                if ( $in && $user ) {
                    wp_safe_redirect( self::goes_to() );

                    return;
                }

                $this->draw( $in ? 200 : 404, $in ? __( 'Log in', 'wordplus-sdk' ) : __( 'This link doesn’t work anymore', 'wordplus-sdk' ), self::lead( __( 'Log in to see what is paid from your account.', 'wordplus-sdk' ) ) . self::go_to( wp_login_url( $this->question_url() ), __( 'Log in', 'wordplus-sdk' ) ) );

                return;
            }

            $id       = (int) $user->ID;
            $question = $this->joins->question();
            $error    = '';
            $status   = 200;
            $nonce    = 'wordplus_join_question_' . $id;

            if ( 'POST' === self::method() ) {
                if ( ! wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '', $nonce ) ) {
                    $error = __( 'Something went wrong. Please try again.', 'wordplus-sdk' );
                } elseif ( preg_match( '/^(keep|end)-(all|[pc]\d{1,19}|m[a-z0-9_]{1,60})$/', isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '', $said ) ) {
                    $done = $question->answer( $id, $said[1], $said[2] );

                    if ( true === $done ) {
                        wp_safe_redirect( $this->here(), 303 );

                        return;
                    }

                    $error  = $done->get_error_message();
                    $status = (int) ( ( (array) $done->get_error_data() )['status'] ?? 503 );
                }
            } elseif ( $in && $question->comes( $id ) ) {
                $question->seen( $id );
            }

            $items = $question->shown( $id );
            $to    = self::goes_to();
            $on    = $in ? self::go_to( $to, __( 'Continue', 'wordplus-sdk' ) ) : self::go_to( home_url( '/' ), sprintf( /* translators: %s: the site's name */ __( 'Go to %s', 'wordplus-sdk' ), self::site() ) );
            $error = '' === $error ? '' : self::error( $error );

            if ( null === $items ) {
                $this->draw( 503, __( 'Is this yours?', 'wordplus-sdk' ), self::error( WordPlus_SDK_Joins_Limits::busy()->get_error_message() ) . $on );

                return;
            }

            $open   = array_values( array_filter( $items, static fn( $item ) => '' === $item['say'] ) );
            $prices = $question->shows_prices( $id );
            $list   = '';

            foreach ( $items as $item ) {
                $list .= $this->question_item( $item, $prices, '' === $item['say'] && 1 === count( $open ) );
            }

            $many = count( $open );
            $form = '<form method="post" action=""><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '">' . $list;

            if ( ! $open ) {
                $left = array_filter( $items, static fn( $item ) => $item['keep'] || $item['end'] );
                $said = array_filter( $items, static fn( $item ) => in_array( $item['say'], array( WordPlus_SDK_Joins_Question::KEEP, WordPlus_SDK_Joins_Question::END ), true ) );

                $this->draw( $status, ( $said || ! $items ) && ! $left ? __( 'Thank you', 'wordplus-sdk' ) : __( 'Is this yours?', 'wordplus-sdk' ), $error . ( $left ? '' : self::lead( __( 'There is nothing more to do.', 'wordplus-sdk' ) ) ) . $form . '</form>' . $on );

                return;
            }

            /* translators: %s: the site's name */
            $lead = sprintf( _n( 'Somebody paid for this on %s in another browser, before you confirmed your address. Please say whether it is yours.', 'Somebody paid for these on %s in another browser, before you confirmed your address. Please say which are yours.', count( $items ), 'wordplus-sdk' ), self::site() );
            $none = __( 'End all', 'wordplus-sdk' );

            if ( array_filter( $items, array( WordPlus_SDK_Joins_Question::class, 'is_more' ) ) ) {
                /* translators: %s: the site's name */
                $lead = sprintf( __( 'Somebody used this account on %s in another browser, before you confirmed your address. Please say what in it is yours.', 'wordplus-sdk' ), self::site() );
                $none = __( 'Nothing is mine', 'wordplus-sdk' );
            }

            $all = $many > 1
                ? '<div class="wplus-join__pair"><button type="submit" name="answer" value="keep-all" class="wplus-join__go">' . esc_html__( 'Keep all', 'wordplus-sdk' ) . '</button>'
                    . '<button type="submit" name="answer" value="end-all" class="wplus-join__go wplus-join__go--quiet">' . esc_html( $none ) . '</button></div>'
                : '';
            $later = $in ? '<p class="wplus-join__have"><a class="wplus-join__link" href="' . esc_url( $to ) . '">' . esc_html__( 'Answer later', 'wordplus-sdk' ) . '</a></p>' : '';

            $this->draw( $status, __( 'Is this yours?', 'wordplus-sdk' ), $error . self::lead( $lead ) . $form . $all . '</form>'
                . '<p class="wplus-join__why">' . esc_html( implode( ' ', $question->unless( $open ) ) ) . '</p>' . $later );
        }

        private function question_item( array $item, $prices, $alone )
        {
            $rows = $prices && '' !== $item['costs'] ? array( __( 'Price', 'wordplus-sdk' ) => $item['costs'] ) : array();

            if ( '' === $item['say'] && $item['next'] > 0 ) {
                $rows[ $item['first'] ? __( 'First payment', 'wordplus-sdk' ) : __( 'Next payment', 'wordplus-sdk' ) ] = self::day( $item['next'] );
            }

            $list = '';

            foreach ( $rows as $label => $value ) {
                $list .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
            }

            $said    = $this->joins->question()->words( $item );
            $more    = $item['more'] ?? array();
            $said    = '' === $said ? (string) ( $more['about'] ?? '' ) : $said;
            $buttons = '';

            foreach ( array( 'keep' => $more['mine'] ?? __( 'Keep', 'wordplus-sdk' ), 'end' => $more['not_mine'] ?? __( 'End', 'wordplus-sdk' ) ) as $say => $label ) {
                $buttons .= $item[ $say ] ? '<button type="submit" name="answer" value="' . esc_attr( $say . '-' . $item['key'] ) . '" class="wplus-join__go' . ( $alone && 'keep' === $say ? '' : ' wplus-join__go--quiet' ) . '" aria-label="' . esc_attr( $label . ': ' . $item['name'] ) . '">' . esc_html( $label ) . '</button>' : '';
            }

            return '<section class="wplus-join__thing"><h2 class="wplus-join__name">' . esc_html( $item['name'] ) . '</h2>'
                . ( '' !== $list ? '<dl class="wplus-join__facts">' . $list . '</dl>' : '' )
                . ( '' !== $said ? '<p class="wplus-join__said">' . esc_html( $said ) . '</p>' : '' )
                . ( '' !== $buttons ? '<div class="wplus-join__pair">' . $buttons . '</div>' : '' ) . '</section>';
        }

        private function quiet_page( $link )
        {
            if ( ! preg_match( '/^([a-f0-9]{32})\.(\d{10})\.([a-f0-9]{40})$/', $link, $parts ) || (int) $parts[2] < time() || ! hash_equals( self::sign_quiet( $parts[1], $parts[2] ), $parts[3] ) ) {
                $this->draw( 404, __( 'This link doesn’t work anymore', 'wordplus-sdk' ), self::lead( __( 'Each email with a code has a new one.', 'wordplus-sdk' ) ) );

                return;
            }

            $codes = $this->joins->codes();
            $nonce = 'wordplus_join_quiet_' . $parts[1];
            $error = '';

            if ( 'POST' === self::method() ) {
                $good = wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '', $nonce );
                $on   = $good && isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';

                if ( in_array( $on, array( 'stop', 'send' ), true ) && ( $codes->quiet( $parts[1], 'stop' === $on ) || ( 'stop' === $on ) === $codes->is_quiet_key( $parts[1] ) ) ) {
                    wp_safe_redirect( $this->here(), 303 );

                    return;
                }

                $error = self::error( __( 'Something went wrong. Please try again.', 'wordplus-sdk' ) );
            }

            $quiet  = $codes->is_quiet_key( $parts[1] );
            $button = $quiet ? __( 'Send me codes again', 'wordplus-sdk' ) : __( 'Send me no more codes', 'wordplus-sdk' );
            $lead   = $quiet
                /* translators: %s: the site's name */
                ? __( 'Nobody can ask for a code with your address on %s. To log in, use your password, or choose one with “Lost your password?”.', 'wordplus-sdk' )
                /* translators: %s: the site's name */
                : __( 'Somebody typed your address on %s to pay there. If you want no more codes, press the button. You can still log in with a password.', 'wordplus-sdk' );

            $this->draw( 200, $quiet ? __( 'You get no more codes', 'wordplus-sdk' ) : __( 'No more codes?', 'wordplus-sdk' ), $error . self::lead( sprintf( $lead, self::site() ) )
                . '<form method="post" action="" class="wplus-join__form"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '">'
                . '<button type="submit" name="answer" value="' . ( $quiet ? 'send' : 'stop' ) . '" class="wplus-join__go' . ( $quiet ? ' wplus-join__go--quiet' : '' ) . '">' . esc_html( $button ) . '</button></form>' );
        }

        private static function method()
        {
            return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        }

        private function private_page()
        {
            WordPlus_SDK::no_page_cache( 'a guest’s account' );

            if ( ! headers_sent() ) {
                header( 'Content-Type: text/html; charset=UTF-8' );
                header( 'X-Robots-Tag: noindex, nofollow' );
                header( 'Referrer-Policy: no-referrer' );
                header( "Content-Security-Policy: frame-ancestors 'none'" );
            }

            $this->joins->sdk()->load_text_domain();
        }

        private function draw( $status, $heading, $body )
        {
            $sdk  = $this->joins->sdk();
            $site = self::site();
            $icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64 ) : '';

            status_header( (int) $status );

            // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
            echo '<!DOCTYPE html><html ';
            language_attributes();
            echo '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">'
                . '<title>' . esc_html( $heading . ' · ' . $site ) . '</title>'
                . '<link rel="stylesheet" href="' . esc_url( add_query_arg( 'ver', $sdk->asset_version( WordPlus_SDK_Joins::STYLE ), $sdk->url( WordPlus_SDK_Joins::STYLE ) ) ) . '">'
                . '</head><body class="wplus-join-page"><header class="wplus-join-page__top"><a href="' . esc_url( home_url( '/' ) ) . '">'
                . ( '' !== $icon ? '<img src="' . esc_url( $icon ) . '" alt="" width="32" height="32">' : '' ) . '<span>' . esc_html( $site ) . '</span></a></header>'
                . '<main class="wplus-join"><h1 class="wplus-join__heading">' . esc_html( $heading ) . '</h1>' . wp_kses( $body, self::MARKUP ) . '</main></body></html>';
            // phpcs:enable
        }

        private static function lead( $text )
        {
            return '<p class="wplus-join__lead">' . esc_html( $text ) . '</p>';
        }

        private static function error( $text )
        {
            return '<p class="wplus-join__lead wplus-join__error" id="wplus-join-error" role="alert">' . esc_html( $text ) . '</p>';
        }

        private static function go_to( $url, $label )
        {
            return '<a class="wplus-join__go" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
        }

        private static function day( $time )
        {
            return (string) wp_date( get_option( 'date_format', 'F j, Y' ), (int) $time );
        }

        private static function when( $time )
        {
            return $time > 0 ? (string) wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'H:i' ), $time ) : '';
        }

        private static function site()
        {
            return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        }
    }
}
