<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Poll_Sets' ) ) {
    final class WordPlus_SDK_Poll_Sets
    {
        const KINDS = array( 'one', 'several', 'truefalse', 'short', 'essay' );

        const SHOW = array( 'never', 'after_attempt', 'after_pass', 'after_last' );

        const SCORE = array( 'after_attempt', 'never' );

        const LAYOUTS = array( 'step', 'page' );

        const QUESTION        = 1000;
        const OPTION          = 200;
        const EXPLANATION     = 1000;
        const ACCEPTED_LENGTH = 100;

        const MAX_OPTIONS = 12;
        const SHORT           = 200;
        const ESSAY           = 20000;
        const NOTE            = 2000;

        const ACCEPTED  = 10;
        const QUESTIONS = 200;

        const POINTS   = 100;
        const ATTEMPTS = 100;
        const SHORTEST = 30;
        const LONGEST  = 86400;

        const OPEN      = 1;
        const SUBMITTED = 2;
        const TIMED_OUT = 3;

        const STATES = array( 1 => 'open', 2 => 'submitted', 3 => 'timed_out' );

        const EVENT = 'wordplus_polls_attempts';

        const REF = '/^[A-Za-z0-9_.:\/-]{1,64}$/';

        const LETTERS = array( 'ł' => 'l', 'đ' => 'd', 'ø' => 'o', 'ħ' => 'h', 'ŧ' => 't', 'ŀ' => 'l', 'æ' => 'ae', 'œ' => 'oe', 'ı' => 'i', 'ð' => 'd', 'þ' => 'th' );

        const GREEK = array( 'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ϊ' => 'ι', 'ϋ' => 'υ', 'ΐ' => 'ι', 'ΰ' => 'υ' );

        private $polls;

        private $store = null;

        public function __construct( WordPlus_SDK_Polls $polls )
        {
            $this->polls = $polls;

            require_once __DIR__ . '/class-polls-sets-table.php';
        }

        public function now()
        {
            $now = apply_filters( 'wordplus_polls_now', null );

            return is_numeric( $now ) ? (int) $now : time();
        }

        public function store()
        {
            if ( null === $this->store ) {
                $polls       = $this->polls->store();
                $this->store = $polls instanceof WordPlus_SDK_Poll_Sets_Store ? $polls : new WordPlus_SDK_Poll_Sets_Table();
            }

            return $this->store;
        }

        public function use_store( WordPlus_SDK_Poll_Sets_Store $store )
        {
            $this->store = $store;
        }

        public function install()
        {
            return $this->store()->install();
        }

        public static function origin()
        {
            return method_exists( 'WordPlus_SDK', 'site_state' ) ? (string) WordPlus_SDK::site_state()['origin'] : '';
        }

        private static function seen()
        {
            return array_values( array_unique( array( '', self::origin() ) ) );
        }

        public function create( $plugin, $context, $object_ref, $creator_id, $settings = array(), $questions = array() )
        {
            $errors = array();

            foreach ( array( 'plugin' => $plugin, 'context' => $context, 'object_ref' => $object_ref ) as $field => $value ) {
                if ( ! is_scalar( $value ) || ! preg_match( self::REF, (string) $value ) ) {
                    $errors[] = array( 'field' => $field, 'code' => 'invalid' );
                }
            }

            $checked = $this->checked( $settings, $questions, $errors );

            if ( is_wp_error( $checked ) ) {
                return $checked;
            }

            if ( ! $this->install() ) {
                return self::error( 'not_saved', 500 );
            }

            $store = $this->store();
            $now   = $this->now();
            $id    = $store->transaction( function () use ( $store, $plugin, $context, $object_ref, $creator_id, $checked, $now ) {
                $id = $store->insert( 'sets', array(
                    'plugin'     => (string) $plugin,
                    'context'    => (string) $context,
                    'object_ref' => (string) $object_ref,
                    'creator_id' => (int) $creator_id,
                    'settings'   => $checked['settings'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ) );

                if ( $id <= 0 ) {
                    return self::error( 'not_saved', 500 );
                }

                foreach ( $checked['questions'] as $i => $question ) {
                    if ( $store->insert( 'questions', self::question_row( $id, $i + 1, $question, $now ) ) <= 0 ) {
                        return self::error( 'not_saved', 500 );
                    }
                }

                return $id;
            } );

            return is_wp_error( $id ) ? $id : $this->get( $id, true );
        }

        public function get( $set_id, $with_questions = false )
        {
            $rows = $this->store()->rows( 'sets', array( 'id' => (int) $set_id ), 'id', 1 );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            if ( empty( $rows ) ) {
                return null;
            }

            $set = self::set_of( $rows[0] );

            if ( $with_questions ) {
                $questions = $this->questions( $set['id'] );

                if ( is_wp_error( $questions ) ) {
                    return $questions;
                }

                $set['questions'] = $questions;
            }

            return $set;
        }

        public function of( $context, $object_ref )
        {
            $rows = $this->store()->rows( 'sets', array( 'context' => (string) $context, 'object_ref' => (string) $object_ref ), 'id' );

            return is_wp_error( $rows ) ? self::error( 'unread', 503 ) : array_map( array( __CLASS__, 'set_of' ), $rows );
        }

        public function questions( $set_id )
        {
            $rows = $this->store()->rows( 'questions', array( 'set_id' => (int) $set_id ), 'position, id' );

            return is_wp_error( $rows ) ? self::error( 'unread', 503 ) : array_map( array( __CLASS__, 'question_of' ), $rows );
        }

        public function update( $set_id, $settings )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $errors  = array();
            $checked = $this->checked( array_merge( $set['settings'], self::plain( $settings ) ), array(), $errors, count( $set['questions'] ), $set['settings']['draw'] );

            if ( is_wp_error( $checked ) ) {
                return $checked;
            }

            if ( false === $this->store()->update( 'sets', array( 'id' => $set['id'] ), array( 'settings' => $checked['settings'], 'updated_at' => $this->now() ) ) ) {
                return self::error( 'not_saved', 500 );
            }

            return $this->get( $set['id'] );
        }

        public function save( $set_id, $settings, $questions )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = self::is_list( $questions ) ? $questions : array();
            $known     = array_map( 'intval', array_column( $set['questions'], 'id' ) );
            $ids       = array();

            foreach ( $questions as $question ) {
                $question = self::plain( $question );
                $id       = isset( $question['id'] ) ? WordPlus_SDK_Polls::whole_number( $question['id'] ) : null;

                if ( null !== $id && ( ! in_array( $id, $known, true ) || in_array( $id, $ids, true ) ) ) {
                    return self::missing();
                }

                $ids[] = $id;
            }

            $errors  = array();
            $checked = $this->checked( array_merge( $set['settings'], self::plain( $settings ) ), $questions, $errors, null, $set['settings']['draw'] );

            if ( is_wp_error( $checked ) ) {
                return $checked;
            }

            $store  = $this->store();
            $now    = $this->now();
            $result = $store->transaction( function () use ( $store, $set, $checked, $ids, $known, $now ) {
                if ( false === $store->update( 'sets', array( 'id' => $set['id'] ), array( 'settings' => $checked['settings'], 'updated_at' => $now ) ) ) {
                    return self::error( 'not_saved', 500 );
                }

                foreach ( $checked['questions'] as $i => $question ) {
                    $row = self::question_row( $set['id'], $i + 1, $question, $now );

                    if ( null === $ids[ $i ] ) {
                        $done = $store->insert( 'questions', $row ) > 0;
                    } else {
                        unset( $row['created_at'], $row['set_id'] );
                        $done = false !== $store->update( 'questions', array( 'id' => $ids[ $i ], 'set_id' => $set['id'] ), $row );
                    }

                    if ( ! $done ) {
                        return self::error( 'not_saved', 500 );
                    }
                }

                $gone = array_values( array_diff( $known, array_filter( $ids ) ) );

                if ( ! empty( $gone ) && ( false === $store->delete( 'answers', array( 'question_id' => $gone ) ) || false === $store->delete( 'questions', array( 'id' => $gone, 'set_id' => $set['id'] ) ) ) ) {
                    return self::error( 'not_saved', 500 );
                }

                return true;
            } );

            return is_wp_error( $result ) ? $result : $this->get( $set['id'], true );
        }

        public function add_question( $set_id, $question, $position = null )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = array_map( array( __CLASS__, 'question_input' ), $set['questions'] );
            $at        = null === $position ? count( $questions ) : max( 0, min( count( $questions ), (int) $position - 1 ) );

            array_splice( $questions, $at, 0, array( self::plain( $question ) ) );

            $saved = $this->save( $set['id'], array(), $questions );

            return is_wp_error( $saved ) ? $saved : $saved['questions'][ $at ];
        }

        public function update_question( $set_id, $question_id, $question )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = array_map( array( __CLASS__, 'question_input' ), $set['questions'] );
            $at        = array_search( (int) $question_id, array_map( 'intval', array_column( $questions, 'id' ) ), true );

            if ( false === $at ) {
                return self::missing();
            }

            $questions[ $at ] = array_merge( self::plain( $question ), array( 'id' => (int) $question_id ) );
            $saved            = $this->save( $set['id'], array(), $questions );

            return is_wp_error( $saved ) ? $saved : $saved['questions'][ $at ];
        }

        public function remove_question( $set_id, $question_id )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = array_values( array_filter( array_map( array( __CLASS__, 'question_input' ), $set['questions'] ), function ( $question ) use ( $question_id ) {
                return (int) $question['id'] !== (int) $question_id;
            } ) );

            if ( count( $questions ) === count( $set['questions'] ) ) {
                return self::missing();
            }

            $saved = $this->save( $set['id'], array(), $questions );

            return is_wp_error( $saved ) ? $saved : true;
        }

        public function reorder( $set_id, $question_ids )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $order = array_map( 'intval', (array) $question_ids );
            $known = array_map( 'intval', array_column( $set['questions'], 'id' ) );
            $same  = $order;
            sort( $same );
            sort( $known );

            if ( $same !== $known ) {
                return self::invalid( array( array( 'field' => 'order', 'code' => 'invalid' ) ) );
            }

            $store = $this->store();
            $now   = $this->now();
            $done  = $store->transaction( function () use ( $store, $set, $order, $now ) {
                foreach ( $order as $i => $id ) {
                    if ( false === $store->update( 'questions', array( 'id' => $id, 'set_id' => $set['id'] ), array( 'position' => $i + 1, 'updated_at' => $now ) ) ) {
                        return self::error( 'not_saved', 500 );
                    }
                }

                return true;
            } );

            return is_wp_error( $done ) ? $done : $this->questions( $set['id'] );
        }

        public function copy( $set_id, $plugin, $context, $object_ref, $creator_id )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = array_map( function ( $question ) {
                $input = self::question_input( $question );
                unset( $input['id'] );

                return $input;
            }, $set['questions'] );

            return $this->create( $plugin, $context, $object_ref, $creator_id, $set['settings'], $questions );
        }

        public function delete( $set_id )
        {
            $store = $this->store();
            $set   = $this->get( $set_id );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : false;
            }

            $attempts = $store->rows( 'attempts', array( 'set_id' => $set['id'] ) );

            if ( is_wp_error( $attempts ) ) {
                return self::error( 'unread', 503 );
            }

            $ids = array_column( $attempts, 'id' );

            foreach ( array( array( 'answers', array( 'attempt_id' => $ids ) ), array( 'attempts', array( 'set_id' => $set['id'] ) ), array( 'questions', array( 'set_id' => $set['id'] ) ), array( 'sets', array( 'id' => $set['id'] ) ) ) as $step ) {
                if ( ( 'answers' !== $step[0] || ! empty( $ids ) ) && false === $store->delete( $step[0], $step[1] ) ) {
                    return self::error( 'not_saved', 500 );
                }
            }

            return true;
        }

        public function delete_of( $context, $object_refs )
        {
            $rows = $this->store()->rows( 'sets', array( 'context' => (string) $context, 'object_ref' => array_map( 'strval', (array) $object_refs ) ) );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            $gone = 0;

            foreach ( $rows as $row ) {
                $done = $this->delete( (int) $row['id'] );

                if ( is_wp_error( $done ) ) {
                    return $done;
                }

                $gone += $done ? 1 : 0;
            }

            return $gone;
        }

        private function checked( $settings, $questions, array $errors, $count = null, $draw_was = null )
        {
            $settings = self::check_settings( $settings );

            if ( ! $settings['ok'] ) {
                $errors = array_merge( $errors, $settings['errors'] );
            }

            $questions = self::is_list( $questions ) ? $questions : array();
            $checked   = array();

            if ( count( $questions ) > self::QUESTIONS ) {
                $errors[] = array( 'field' => 'questions', 'code' => 'too_many' );
            } else {
                foreach ( $questions as $i => $question ) {
                    $one = self::check_question( $question );

                    if ( $one['ok'] ) {
                        $checked[] = $one['value'];
                        continue;
                    }

                    foreach ( $one['errors'] as $error ) {
                        $errors[] = $error + array( 'question' => $i + 1 );
                    }
                }
            }

            $count = null === $count ? count( $questions ) : (int) $count;

            if ( $settings['ok'] && $settings['value']['draw'] > $count && $settings['value']['draw'] !== $draw_was ) {
                $errors[] = array( 'field' => 'draw', 'code' => 'too_many' );
            }

            if ( ! empty( $errors ) ) {
                return self::invalid( $errors );
            }

            return array( 'settings' => $settings['value'], 'questions' => $checked );
        }

        public function start_attempt( $set_id, $user_id )
        {
            $user_id = (int) $user_id;
            $set     = $this->get( $set_id );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $questions = $this->questions( $set['id'] );

            if ( is_wp_error( $questions ) ) {
                return $questions;
            }

            if ( empty( $questions ) ) {
                return self::error( 'empty', 409 );
            }

            $settled = $this->attempts_of( $set['id'], $user_id );

            if ( is_wp_error( $settled ) ) {
                return $settled;
            }

            $store  = $this->store();
            $origin = self::origin();
            $now    = $this->now();
            $result = $store->transaction( function () use ( $store, $set, $questions, $user_id, $origin, $now ) {
                $held = $store->rows( 'sets', array( 'id' => $set['id'] ), 'id', 1, true );
                $mine = $store->rows( 'attempts', array( 'set_id' => $set['id'], 'user_id' => $user_id, 'origin' => self::seen() ), 'number', 0, true );

                if ( is_wp_error( $held ) || is_wp_error( $mine ) ) {
                    return self::error( 'unread', 503 );
                }

                if ( empty( $held ) ) {
                    return self::missing();
                }

                $number = 0;

                foreach ( $mine as $row ) {
                    if ( self::OPEN === (int) $row['state'] && $row['origin'] === $origin ) {
                        return (int) $row['id'];
                    }

                    $number = max( $number, (int) $row['number'] );
                }

                if ( $set['settings']['attempts'] > 0 && count( $mine ) >= $set['settings']['attempts'] ) {
                    return self::error( 'attempts_used', 409 );
                }

                $limit = (int) $set['settings']['time_limit'];
                $id    = $store->insert( 'attempts', array(
                    'set_id'     => $set['id'],
                    'user_id'    => $user_id,
                    'number'     => $number + 1,
                    'state'      => self::OPEN,
                    'started_at' => $now,
                    'ends_at'    => $limit > 0 ? $now + $limit : null,
                    'max_score'  => 0,
                    'pending'    => 0,
                    'questions'  => self::draw( $questions, $set['settings'] ),
                    'origin'     => $origin,
                    'updated_at' => $now,
                ) );

                return $id > 0 ? $id : self::error( 'busy', 503 );
            } );

            if ( is_wp_error( $result ) && 'wordplus_quiz_busy' === $result->get_error_code() ) {
                $mine = $this->store()->rows( 'attempts', array( 'set_id' => $set['id'], 'user_id' => $user_id, 'origin' => $origin, 'state' => self::OPEN ), 'number', 1 );
                $result = is_array( $mine ) && ! empty( $mine ) ? (int) $mine[0]['id'] : $result;
            }

            if ( is_wp_error( $result ) ) {
                return $result;
            }

            $attempt = $this->attempt( $result );

            if ( is_array( $attempt ) && null !== $attempt['ends_at'] ) {
                $this->keep_running();
            }

            return null === $attempt ? self::missing() : $attempt;
        }

        public function attempt( $attempt_id )
        {
            $rows = $this->store()->rows( 'attempts', array( 'id' => (int) $attempt_id ), 'id', 1 );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            return empty( $rows ) ? null : $this->settle( $rows[0] );
        }

        public function attempts_of( $set_id, $user_id )
        {
            $rows = $this->store()->rows( 'attempts', array( 'set_id' => (int) $set_id, 'user_id' => (int) $user_id, 'origin' => self::seen() ), 'number' );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            $out = array();

            foreach ( $rows as $row ) {
                $attempt = $this->settle( $row );

                if ( is_wp_error( $attempt ) ) {
                    return $attempt;
                }

                $out[] = $attempt;
            }

            return $out;
        }

        public function best( $set_id, $user_id )
        {
            $attempts = $this->attempts_of( $set_id, $user_id );

            if ( is_wp_error( $attempts ) ) {
                return $attempts;
            }

            $best = null;

            foreach ( $attempts as $attempt ) {
                if ( ! self::scored( $attempt ) ) {
                    continue;
                }

                if ( null === $best || $attempt['score'] * max( 1, $best['max_score'] ) > $best['score'] * max( 1, $attempt['max_score'] ) ) {
                    $best = $attempt;
                }
            }

            return $best;
        }

        public function answer( $attempt_id, $user_id, $question_id, $answer )
        {
            $attempt = $this->attempt( $attempt_id );

            if ( ! is_array( $attempt ) || (int) $attempt['user_id'] !== (int) $user_id ) {
                return is_wp_error( $attempt ) ? $attempt : self::missing();
            }

            if ( 'open' !== $attempt['state'] ) {
                return self::error( 'ended', 409 );
            }

            if ( $attempt['origin'] !== self::origin() ) {
                return self::copy_refusal();
            }

            $question = $this->drawn( $attempt, $question_id );

            if ( ! is_array( $question ) ) {
                return $question;
            }

            $checked = self::check_answer( $question, $answer );

            if ( ! $checked['ok'] ) {
                return self::error( $checked['error'], 400 );
            }

            $store  = $this->store();
            $now    = $this->now();
            $result = $store->transaction( function () use ( $store, $attempt, $question, $checked, $now ) {
                $held = $store->rows( 'attempts', array( 'id' => $attempt['id'] ), 'id', 1, true );

                if ( is_wp_error( $held ) ) {
                    return self::error( 'unread', 503 );
                }

                if ( empty( $held ) || self::OPEN !== (int) $held[0]['state'] || ( null !== $held[0]['ends_at'] && $now >= (int) $held[0]['ends_at'] ) ) {
                    return self::error( 'ended', 409 );
                }

                if ( false === $store->delete( 'answers', array( 'attempt_id' => $attempt['id'], 'question_id' => $question['id'] ) ) ) {
                    return self::error( 'not_saved', 500 );
                }

                if ( null !== $checked['value'] && $store->insert( 'answers', array(
                    'attempt_id'  => $attempt['id'],
                    'question_id' => $question['id'],
                    'user_id'     => $attempt['user_id'],
                    'picks'       => isset( $checked['value']['options'] ) ? $checked['value']['options'] : null,
                    'body'        => isset( $checked['value']['text'] ) ? $checked['value']['text'] : null,
                    'updated_at'  => $now,
                ) ) <= 0 ) {
                    return self::error( 'not_saved', 500 );
                }

                return true;
            } );

            if ( is_wp_error( $result ) ) {
                if ( 'wordplus_quiz_ended' === $result->get_error_code() ) {
                    $this->attempt( $attempt['id'] );
                }

                return $result;
            }

            return $this->attempt( $attempt['id'] );
        }

        public function submit( $attempt_id, $user_id )
        {
            $attempt = $this->attempt( $attempt_id );

            if ( ! is_array( $attempt ) || (int) $attempt['user_id'] !== (int) $user_id ) {
                return is_wp_error( $attempt ) ? $attempt : self::missing();
            }

            if ( 'open' !== $attempt['state'] ) {
                return $attempt;
            }

            if ( $attempt['origin'] !== self::origin() ) {
                return self::copy_refusal();
            }

            return $this->close( $attempt['id'] );
        }

        public function close_due( $limit = 100 )
        {
            $store = $this->store();
            $ended = array();

            if ( ! $store->exists() ) {
                return $ended;
            }

            $due = $store->rows( 'attempts', array( 'state' => self::OPEN, 'ends_at <=' => $this->now(), 'origin' => self::origin() ), 'ends_at', max( 1, (int) $limit ) );

            foreach ( is_wp_error( $due ) ? array() : $due as $row ) {
                $attempt = $this->close( (int) $row['id'] );

                if ( is_array( $attempt ) && 'open' !== $attempt['state'] ) {
                    $ended[] = $attempt;
                }
            }

            $this->keep_running();

            return $ended;
        }

        public function keep_running()
        {
            $store = $this->store();

            if ( ! $store->exists() ) {
                return;
            }

            $next = $store->rows( 'attempts', array( 'state' => self::OPEN, 'ends_at <>' => null, 'origin' => self::origin() ), 'ends_at', 1 );

            if ( is_wp_error( $next ) ) {
                return;
            }

            $scheduled = wp_next_scheduled( self::EVENT );

            if ( empty( $next ) ) {
                if ( $scheduled ) {
                    wp_clear_scheduled_hook( self::EVENT );
                }

                return;
            }

            $at = max( (int) $next[0]['ends_at'], $this->now() );

            if ( $scheduled && $scheduled <= $at ) {
                return;
            }

            if ( $scheduled ) {
                wp_clear_scheduled_hook( self::EVENT );
            }

            wp_schedule_single_event( $at, self::EVENT );
        }

        private function settle( array $row )
        {
            if ( self::OPEN === (int) $row['state'] && null !== $row['ends_at'] && $this->now() >= (int) $row['ends_at'] && $row['origin'] === self::origin() ) {
                return $this->close( (int) $row['id'] );
            }

            return self::attempt_of( $row );
        }

        private function close( $attempt_id )
        {
            $store  = $this->store();
            $origin = self::origin();
            $now    = $this->now();
            $ended  = false;
            $set    = null;

            $row = $store->transaction( function () use ( $store, $attempt_id, $origin, $now, &$ended, &$set ) {
                $ended = false;
                $set   = null;
                $held  = $store->rows( 'attempts', array( 'id' => (int) $attempt_id ), 'id', 1, true );

                if ( is_wp_error( $held ) ) {
                    return self::error( 'unread', 503 );
                }

                if ( empty( $held ) ) {
                    return self::missing();
                }

                $row = $held[0];

                if ( self::OPEN !== (int) $row['state'] || $row['origin'] !== $origin ) {
                    return $row;
                }

                $set = $this->get( $row['set_id'], true );

                if ( ! is_array( $set ) ) {
                    return is_wp_error( $set ) ? $set : self::missing();
                }

                $answers = $store->rows( 'answers', array( 'attempt_id' => $row['id'] ) );

                if ( is_wp_error( $answers ) ) {
                    return self::error( 'unread', 503 );
                }

                $questions = self::by_id( $set['questions'] );

                foreach ( $answers as $answer ) {
                    if ( ! isset( $questions[ (int) $answer['question_id'] ] ) ) {
                        continue;
                    }

                    $scored = self::score_question( $questions[ (int) $answer['question_id'] ], self::given( $answer ), $set['settings']['partial'] );

                    if ( false === $store->update( 'answers', array( 'id' => $answer['id'] ), array( 'points' => $scored['points'], 'updated_at' => $now ) ) ) {
                        return self::error( 'not_saved', 500 );
                    }
                }

                $timed  = null !== $row['ends_at'] && $now >= (int) $row['ends_at'];
                $fields = array_merge( array(
                    'state'      => $timed ? self::TIMED_OUT : self::SUBMITTED,
                    'ended_at'   => $timed ? (int) $row['ends_at'] : $now,
                    'updated_at' => $now,
                ), $this->tally( $row, $set ) );

                if ( is_wp_error( $fields['score'] ) ) {
                    return $fields['score'];
                }

                if ( false === $store->update( 'attempts', array( 'id' => $row['id'], 'state' => self::OPEN ), $fields ) ) {
                    return self::error( 'not_saved', 500 );
                }

                $ended = true;

                return array_merge( $row, $fields );
            } );

            if ( is_wp_error( $row ) ) {
                return $row;
            }

            $attempt = self::attempt_of( $row );

            if ( $ended ) {
                do_action( 'wordplus_poll_attempt_submitted', $attempt, array_diff_key( $set, array( 'questions' => true ) ), array( 'by' => 'timed_out' === $attempt['state'] ? 'time' : 'taker' ) );

                if ( null !== $row['ends_at'] ) {
                    $this->keep_running();
                }
            }

            return $attempt;
        }

        private function tally( array $row, array $set )
        {
            $answers = $this->store()->rows( 'answers', array( 'attempt_id' => (int) $row['id'] ) );

            if ( is_wp_error( $answers ) ) {
                return array( 'score' => self::error( 'unread', 503 ) );
            }

            $answers   = self::by_question( $answers );
            $questions = self::by_id( $set['questions'] );
            $score     = 0;
            $max       = 0;
            $pending   = 0;

            foreach ( (array) $row['questions'] as $drawn ) {
                $id = isset( $drawn['id'] ) ? (int) $drawn['id'] : 0;

                if ( ! isset( $questions[ $id ] ) ) {
                    continue;
                }

                $max += (int) $questions[ $id ]['points'];

                if ( ! isset( $answers[ $id ] ) ) {
                    continue;
                }

                if ( null !== $answers[ $id ]['points'] ) {
                    $score += (int) $answers[ $id ]['points'];
                } elseif ( 'essay' === $questions[ $id ]['kind'] ) {
                    $pending++;
                }
            }

            $passed = 0 === $pending ? ( self::result_of( $score, $max, $set['settings']['pass'] )['passed'] ? 1 : 0 ) : null;

            return array( 'score' => $score, 'max_score' => $max, 'pending' => $pending, 'passed' => $passed );
        }

        public function mark( $attempt_id, $question_id, $points, $note = '', $marker_id = 0 )
        {
            $attempt = $this->attempt( $attempt_id );

            if ( ! is_array( $attempt ) ) {
                return is_wp_error( $attempt ) ? $attempt : self::missing();
            }

            if ( 'open' === $attempt['state'] ) {
                return self::error( 'open', 409 );
            }

            if ( $attempt['origin'] !== self::origin() ) {
                return self::copy_refusal();
            }

            $question = $this->drawn( $attempt, $question_id );

            if ( ! is_array( $question ) ) {
                return $question;
            }

            if ( 'essay' !== $question['kind'] && 'short' !== $question['kind'] ) {
                return self::error( 'cannot_mark', 400 );
            }

            $points = WordPlus_SDK_Polls::whole_number( $points );

            if ( null === $points || $points < 0 || $points > (int) $question['points'] ) {
                return self::error( 'points', 400 );
            }

            $note = self::prose( (string) $note );

            if ( WordPlus_SDK_Polls::length( $note ) > self::NOTE ) {
                return self::error( 'too_long', 400 );
            }

            $store  = $this->store();
            $now    = $this->now();
            $change = null;
            $set    = null;

            $row = $store->transaction( function () use ( $store, $attempt, $question, $points, $note, $marker_id, $now, &$change, &$set ) {
                $change  = null;
                $set     = null;
                $held    = $store->rows( 'attempts', array( 'id' => $attempt['id'] ), 'id', 1, true );
                $answers = $store->rows( 'answers', array( 'attempt_id' => $attempt['id'], 'question_id' => $question['id'] ), 'id', 1, true );

                if ( is_wp_error( $held ) || is_wp_error( $answers ) ) {
                    return self::error( 'unread', 503 );
                }

                if ( empty( $held ) ) {
                    return self::missing();
                }

                if ( empty( $answers ) ) {
                    return self::error( 'cannot_mark', 400 );
                }

                $set = $this->get( $attempt['set_id'], true );

                if ( ! is_array( $set ) ) {
                    return is_wp_error( $set ) ? $set : self::missing();
                }

                $row    = $held[0];
                $answer = $answers[0];
                $before = array( 'score' => $row['score'], 'pending' => (int) $row['pending'], 'passed' => null === $row['passed'] ? null : (bool) $row['passed'] );

                if ( false === $store->update( 'answers', array( 'id' => $answer['id'] ), array( 'points' => $points, 'note' => $note, 'marked_by' => (int) $marker_id, 'marked_at' => $now, 'updated_at' => $now ) ) ) {
                    return self::error( 'not_saved', 500 );
                }

                $fields = $this->tally( $row, $set );

                if ( is_wp_error( $fields['score'] ) ) {
                    return $fields['score'];
                }

                $fields['updated_at'] = $now;

                if ( false === $store->update( 'attempts', array( 'id' => $row['id'] ), $fields ) ) {
                    return self::error( 'not_saved', 500 );
                }

                $after = array( 'score' => $fields['score'], 'pending' => $fields['pending'], 'passed' => null === $fields['passed'] ? null : (bool) $fields['passed'] );
                $first = $before['pending'] > 0 && 0 === $after['pending'];
                $moved = 0 === $before['pending'] && 0 === $after['pending'] && ( $answer['points'] !== $points || null === $answer['marked_at'] );

                if ( $first || $moved ) {
                    $change = array(
                        'first'    => $first,
                        'question' => (int) $question['id'],
                        'points'   => array( null === $answer['marked_at'] && 'essay' === $question['kind'] ? null : $answer['points'], $points ),
                        'score'    => array( $before['score'], $after['score'] ),
                        'passed'   => array( $before['passed'], $after['passed'] ),
                        'by'       => (int) $marker_id,
                    );
                }

                return array_merge( $row, $fields );
            } );

            if ( is_wp_error( $row ) ) {
                return $row;
            }

            $marked = self::attempt_of( $row );

            if ( null !== $change ) {
                do_action( 'wordplus_poll_attempt_marked', $marked, array_diff_key( $set, array( 'questions' => true ) ), $change );
            }

            return $marked;
        }

        public function waiting( $set_id, $page = 1, $per_page = 20 )
        {
            $rows = $this->store()->rows( 'attempts', array( 'set_id' => (int) $set_id, 'state <>' => self::OPEN, 'pending >' => 0, 'origin' => self::seen() ), 'ended_at, id' );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            $per_page = min( 100, max( 1, (int) $per_page ) );

            return array_map( array( __CLASS__, 'attempt_of' ), array_slice( $rows, ( max( 1, (int) $page ) - 1 ) * $per_page, $per_page ) );
        }

        private function drawn( array $attempt, $question_id )
        {
            $id = WordPlus_SDK_Polls::whole_number( $question_id );

            if ( null === $id || ! in_array( $id, array_map( 'intval', array_column( $attempt['questions'], 'id' ) ), true ) ) {
                return self::missing();
            }

            $rows = $this->store()->rows( 'questions', array( 'id' => $id, 'set_id' => (int) $attempt['set_id'] ), 'id', 1 );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            return empty( $rows ) ? self::missing() : self::question_of( $rows[0] );
        }

        public function summary( $set_id, $user_id )
        {
            $set = $this->get( $set_id, true );

            if ( ! is_array( $set ) ) {
                return is_wp_error( $set ) ? $set : self::missing();
            }

            $mine = $this->attempts_of( $set['id'], $user_id );

            if ( is_wp_error( $mine ) ) {
                return $mine;
            }

            $settings = $set['settings'];
            $count    = count( $set['questions'] );
            $tells    = 'after_attempt' === $settings['score'];
            $open     = null;
            $passed   = false;

            foreach ( $mine as $attempt ) {
                $open    = 'open' === $attempt['state'] && $attempt['origin'] === self::origin() ? $attempt['id'] : $open;
                $passed  = $passed || ( self::scored( $attempt ) && $attempt['passed'] );
            }

            $best = $tells ? $this->best( $set['id'], $user_id ) : null;

            return array(
                'set'  => array(
                    'id'         => $set['id'],
                    'questions'  => $settings['draw'] > 0 ? min( $settings['draw'], $count ) : $count,
                    'pass'       => $settings['pass'],
                    'attempts'   => $settings['attempts'],
                    'time_limit' => $settings['time_limit'],
                    'show'       => $settings['show'],
                    'score'      => $settings['score'],
                    'layout'     => $settings['layout'],
                ),
                'mine' => array(
                    'used'   => count( $mine ),
                    'left'   => $settings['attempts'] > 0 ? max( 0, $settings['attempts'] - count( $mine ) ) : null,
                    'open'   => $open,
                    'passed' => $tells ? $passed : null,
                    'best'   => is_array( $best ) ? self::result( $best ) : null,
                ),
                'now'  => $this->now(),
            );
        }

        public function view( $attempt_id, $user_id )
        {
            $attempt = $this->attempt( $attempt_id );

            if ( ! is_array( $attempt ) || (int) $attempt['user_id'] !== (int) $user_id ) {
                return is_wp_error( $attempt ) ? $attempt : self::missing();
            }

            $set     = $this->get( $attempt['set_id'], true );
            $answers = $this->store()->rows( 'answers', array( 'attempt_id' => $attempt['id'] ) );

            if ( ! is_array( $set ) || is_wp_error( $answers ) ) {
                return is_wp_error( $set ) || is_wp_error( $answers ) ? self::error( 'unread', 503 ) : self::missing();
            }

            $answers   = self::by_question( $answers );
            $questions = self::by_id( $set['questions'] );
            $view      = array(
                'id'         => $attempt['id'],
                'set'        => $attempt['set_id'],
                'number'     => $attempt['number'],
                'state'      => $attempt['state'],
                'started_at' => $attempt['started_at'],
                'ends_at'    => $attempt['ends_at'],
                'ended_at'   => $attempt['ended_at'],
                'now'        => $this->now(),
                'questions'  => array(),
                'answers'    => array(),
                'result'     => null,
                'marks'      => array(),
                'review'     => null,
            );

            foreach ( $attempt['questions'] as $drawn ) {
                $id = (int) $drawn['id'];

                if ( ! isset( $questions[ $id ] ) ) {
                    continue;
                }

                $view['questions'][] = self::for_taker( $questions[ $id ], $drawn );

                if ( isset( $answers[ $id ] ) ) {
                    $view['answers'][] = array( 'question' => $id ) + self::given( $answers[ $id ] );
                }
            }

            if ( 'open' === $attempt['state'] || 'after_attempt' !== $set['settings']['score'] ) {
                return $view;
            }

            $view['result'] = self::result( $attempt );

            foreach ( $attempt['questions'] as $drawn ) {
                $id = (int) $drawn['id'];

                if ( isset( $questions[ $id ], $answers[ $id ] ) && null !== $answers[ $id ]['marked_at'] ) {
                    $view['marks'][] = array( 'question' => $id, 'points' => $answers[ $id ]['points'], 'note' => (string) $answers[ $id ]['note'] );
                }
            }

            $mine = $this->attempts_of( $set['id'], $user_id );

            if ( is_wp_error( $mine ) || ! self::shows( $set['settings'], $mine ) ) {
                return $view;
            }

            $view['review'] = array();

            foreach ( $attempt['questions'] as $drawn ) {
                $id = (int) $drawn['id'];

                if ( ! isset( $questions[ $id ] ) ) {
                    continue;
                }

                $question = $questions[ $id ];
                $entry    = array( 'question' => $id, 'points' => isset( $answers[ $id ] ) ? $answers[ $id ]['points'] : 0, 'of' => $question['points'] );

                if ( in_array( $question['kind'], array( 'one', 'several', 'truefalse' ), true ) ) {
                    $entry['right'] = $question['right'];
                } elseif ( 'short' === $question['kind'] ) {
                    $entry['accepted'] = $question['accepted'];
                }

                $entry['explanation'] = $question['explanation'];
                $view['review'][]     = $entry;
            }

            return $view;
        }

        public static function for_taker( array $question, array $drawn )
        {
            return array(
                'id'       => (int) $question['id'],
                'kind'     => $question['kind'],
                'question' => $question['question'],
                'points'   => $question['points'],
                'options'  => self::ordered( $question, $drawn ),
                'multiple' => 'several' === $question['kind'],
            );
        }

        public function listing( $set_id, $user_id )
        {
            $set  = $this->get( $set_id );
            $mine = is_array( $set ) ? $this->attempts_of( $set['id'], $user_id ) : $set;

            if ( ! is_array( $mine ) ) {
                return is_wp_error( $mine ) ? $mine : self::missing();
            }

            return array_map( function ( $attempt ) use ( $set ) {
                return array(
                    'id'         => $attempt['id'],
                    'number'     => $attempt['number'],
                    'state'      => $attempt['state'],
                    'started_at' => $attempt['started_at'],
                    'ends_at'    => $attempt['ends_at'],
                    'ended_at'   => $attempt['ended_at'],
                    'result'     => 'open' !== $attempt['state'] && 'after_attempt' === $set['settings']['score'] ? self::result( $attempt ) : null,
                );
            }, $mine );
        }

        public function marking_view( $attempt_id )
        {
            $attempt = $this->attempt( $attempt_id );

            if ( ! is_array( $attempt ) ) {
                return is_wp_error( $attempt ) ? $attempt : self::missing();
            }

            $set     = $this->get( $attempt['set_id'], true );
            $answers = $this->store()->rows( 'answers', array( 'attempt_id' => $attempt['id'] ) );

            if ( ! is_array( $set ) || is_wp_error( $answers ) ) {
                return is_wp_error( $set ) || is_wp_error( $answers ) ? self::error( 'unread', 503 ) : self::missing();
            }

            $answers   = self::by_question( $answers );
            $questions = self::by_id( $set['questions'] );
            $view      = array_diff_key( $attempt, array( 'questions' => true ) );

            $view['questions'] = array();

            foreach ( $attempt['questions'] as $drawn ) {
                $id = (int) $drawn['id'];

                if ( ! isset( $questions[ $id ] ) ) {
                    continue;
                }

                $question = $questions[ $id ];
                $answer   = isset( $answers[ $id ] ) ? $answers[ $id ] : null;

                $view['questions'][] = array(
                    'id'          => $id,
                    'kind'        => $question['kind'],
                    'question'    => $question['question'],
                    'of'          => $question['points'],
                    'options'     => self::ordered( $question, $drawn ),
                    'right'       => $question['right'],
                    'accepted'    => $question['accepted'],
                    'explanation' => $question['explanation'],
                    'answer'      => null === $answer ? null : self::given( $answer ),
                    'points'      => null === $answer ? ( 'open' === $attempt['state'] ? null : 0 ) : $answer['points'],
                    'note'        => null === $answer ? '' : (string) $answer['note'],
                    'marked_by'   => null === $answer ? null : $answer['marked_by'],
                    'marked_at'   => null === $answer ? null : $answer['marked_at'],
                );
            }

            return $view;
        }

        private static function shows( array $settings, array $mine )
        {
            $passed = false;

            foreach ( $mine as $attempt ) {
                if ( 'open' === $attempt['state'] ) {
                    return false;
                }

                $passed = $passed || ( self::scored( $attempt ) && $attempt['passed'] );
            }

            switch ( $settings['show'] ) {
                case 'after_attempt':
                    return true;
                case 'after_pass':
                    return $passed;
                case 'after_last':
                    return $settings['attempts'] > 0 && count( $mine ) >= $settings['attempts'];
                default:
                    return false;
            }
        }

        public function export_user( $user_id, $page = 1, $per_page = 50 )
        {
            $store = $this->store();
            $rows  = $store->rows( 'attempts', array( 'user_id' => (int) $user_id, 'origin' => self::seen() ), 'id DESC' );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            $per_page = min( 500, max( 1, (int) $per_page ) );
            $out      = array();

            foreach ( array_slice( $rows, ( max( 1, (int) $page ) - 1 ) * $per_page, $per_page ) as $row ) {
                $attempt = self::attempt_of( $row );
                $set     = $this->get( $attempt['set_id'], true );
                $answers = $store->rows( 'answers', array( 'attempt_id' => $attempt['id'] ) );

                if ( is_wp_error( $set ) || is_wp_error( $answers ) ) {
                    return self::error( 'unread', 503 );
                }

                $questions = is_array( $set ) ? self::by_id( $set['questions'] ) : array();
                $answers   = self::by_question( $answers );
                $given     = array();

                foreach ( $attempt['questions'] as $drawn ) {
                    $id = (int) $drawn['id'];

                    if ( ! isset( $answers[ $id ] ) ) {
                        continue;
                    }

                    $question = isset( $questions[ $id ] ) ? $questions[ $id ] : null;
                    $text     = (string) $answers[ $id ]['body'];

                    if ( null !== $answers[ $id ]['picks'] && null !== $question ) {
                        $texts = array_column( $question['options'], 'text', 'id' );
                        $text  = implode( ', ', array_map( function ( $pick ) use ( $texts ) {
                            return isset( $texts[ (int) $pick ] ) ? (string) $texts[ (int) $pick ] : (string) $pick;
                        }, (array) $answers[ $id ]['picks'] ) );
                    }

                    $given[] = array(
                        'question' => null === $question ? '' : $question['question'],
                        'answer'   => $text,
                        'points'   => $answers[ $id ]['points'],
                        'note'     => (string) $answers[ $id ]['note'],
                    );
                }

                $out[] = array(
                    'set'        => is_array( $set ) ? array( 'id' => $set['id'], 'plugin' => $set['plugin'], 'context' => $set['context'], 'object_ref' => $set['object_ref'] ) : array( 'id' => $attempt['set_id'] ),
                    'number'     => $attempt['number'],
                    'state'      => $attempt['state'],
                    'started_at' => $attempt['started_at'],
                    'ended_at'   => $attempt['ended_at'],
                    'score'      => $attempt['score'],
                    'max_score'  => $attempt['max_score'],
                    'passed'     => $attempt['passed'],
                    'answers'    => $given,
                );
            }

            return $out;
        }

        public function erase_user( $user_id )
        {
            $store = $this->store();

            if ( ! $store->exists() ) {
                return array( 'removed' => 0, 'kept' => 0 );
            }

            $rows = $store->rows( 'attempts', array( 'user_id' => (int) $user_id ) );

            if ( is_wp_error( $rows ) ) {
                return self::error( 'unread', 503 );
            }

            $origin = self::origin();
            $own    = array();
            $kept   = 0;

            foreach ( $rows as $row ) {
                if ( $row['origin'] === $origin ) {
                    $own[] = (int) $row['id'];
                } else {
                    $kept++;
                }
            }

            if ( ! empty( $own ) && ( false === $store->delete( 'answers', array( 'attempt_id' => $own ) ) || false === $store->delete( 'attempts', array( 'id' => $own ) ) ) ) {
                return self::error( 'not_saved', 500 );
            }

            $this->keep_running();

            return array( 'removed' => count( $own ), 'kept' => $kept );
        }

        public function routes( $namespace, $context, array $callbacks = array() )
        {
            require_once __DIR__ . '/class-polls-sets-rest.php';

            $rest = new WordPlus_SDK_Poll_Sets_Rest( $this, (string) $namespace, (string) $context, $callbacks );
            $rest->register();

            return $rest;
        }

        private static function set_of( array $row )
        {
            $settings = self::check_settings( is_array( $row['settings'] ) ? $row['settings'] : array() );

            return array(
                'id'         => (int) $row['id'],
                'plugin'     => (string) $row['plugin'],
                'context'    => (string) $row['context'],
                'object_ref' => (string) $row['object_ref'],
                'creator_id' => (int) $row['creator_id'],
                'settings'   => $settings['ok'] ? $settings['value'] : self::check_settings( array() )['value'],
                'created_at' => (int) $row['created_at'],
                'updated_at' => (int) $row['updated_at'],
            );
        }

        private static function question_of( array $row )
        {
            $answer = is_array( $row['answer'] ) ? $row['answer'] : array();

            return array(
                'id'          => (int) $row['id'],
                'set_id'      => (int) $row['set_id'],
                'position'    => (int) $row['position'],
                'kind'        => (string) $row['kind'],
                'question'    => (string) $row['question'],
                'points'      => (int) $row['points'],
                'options'     => is_array( $row['options'] ) ? $row['options'] : array(),
                'right'       => isset( $answer['right'] ) ? array_map( 'intval', (array) $answer['right'] ) : array(),
                'accepted'    => isset( $answer['accepted'] ) ? array_map( 'strval', (array) $answer['accepted'] ) : array(),
                'explanation' => (string) $row['explanation'],
                'created_at'  => (int) $row['created_at'],
                'updated_at'  => (int) $row['updated_at'],
            );
        }

        private static function question_row( $set_id, $position, array $question, $now )
        {
            return array(
                'set_id'      => (int) $set_id,
                'position'    => (int) $position,
                'kind'        => $question['kind'],
                'points'      => $question['points'],
                'question'    => $question['question'],
                'options'     => $question['options'],
                'answer'      => array( 'right' => $question['right'], 'accepted' => $question['accepted'] ),
                'explanation' => $question['explanation'],
                'created_at'  => (int) $now,
                'updated_at'  => (int) $now,
            );
        }

        private static function question_input( array $question )
        {
            return array(
                'id'          => $question['id'],
                'kind'        => $question['kind'],
                'question'    => $question['question'],
                'points'      => $question['points'],
                'options'     => $question['options'],
                'right'       => $question['right'],
                'accepted'    => $question['accepted'],
                'explanation' => $question['explanation'],
            );
        }

        private static function attempt_of( array $row )
        {
            $score = null === $row['score'] ? null : (int) $row['score'];
            $max   = (int) $row['max_score'];

            return array(
                'id'         => (int) $row['id'],
                'set_id'     => (int) $row['set_id'],
                'user_id'    => (int) $row['user_id'],
                'number'     => (int) $row['number'],
                'state'      => isset( self::STATES[ (int) $row['state'] ] ) ? self::STATES[ (int) $row['state'] ] : 'submitted',
                'started_at' => (int) $row['started_at'],
                'ends_at'    => null === $row['ends_at'] ? null : (int) $row['ends_at'],
                'ended_at'   => null === $row['ended_at'] ? null : (int) $row['ended_at'],
                'score'      => $score,
                'max_score'  => $max,
                'percent'    => null === $score ? null : self::result_of( $score, $max, 0 )['percent'],
                'pending'    => (int) $row['pending'],
                'passed'     => null === $row['passed'] ? null : (bool) $row['passed'],
                'questions'  => is_array( $row['questions'] ) ? array_values( $row['questions'] ) : array(),
                'origin'     => (string) $row['origin'],
                'updated_at' => (int) $row['updated_at'],
            );
        }

        private static function result( array $attempt )
        {
            return array(
                'score'   => $attempt['score'],
                'max'     => $attempt['max_score'],
                'percent' => $attempt['percent'],
                'passed'  => $attempt['passed'],
                'pending' => $attempt['pending'],
            );
        }

        private static function scored( array $attempt )
        {
            return 'open' !== $attempt['state'] && 0 === $attempt['pending'] && null !== $attempt['score'];
        }

        private static function given( array $answer )
        {
            if ( null !== $answer['picks'] ) {
                return array( 'options' => array_map( 'intval', (array) $answer['picks'] ) );
            }

            return array( 'text' => (string) $answer['body'] );
        }

        private static function ordered( array $question, array $drawn )
        {
            $options = array();

            foreach ( $question['options'] as $option ) {
                $options[ (int) $option['id'] ] = array( 'id' => (int) $option['id'], 'text' => (string) $option['text'] );
            }

            $out = array();

            foreach ( isset( $drawn['options'] ) ? (array) $drawn['options'] : array() as $id ) {
                if ( isset( $options[ (int) $id ] ) ) {
                    $out[] = $options[ (int) $id ];
                    unset( $options[ (int) $id ] );
                }
            }

            return array_merge( $out, array_values( $options ) );
        }

        private static function by_id( array $questions )
        {
            $out = array();

            foreach ( $questions as $question ) {
                $out[ (int) $question['id'] ] = $question;
            }

            return $out;
        }

        private static function by_question( array $answers )
        {
            $out = array();

            foreach ( $answers as $answer ) {
                $out[ (int) $answer['question_id'] ] = $answer;
            }

            return $out;
        }

        private static function draw( array $questions, array $settings )
        {
            $pool = array_values( $questions );
            $draw = (int) $settings['draw'];

            if ( $draw > 0 && $draw < count( $pool ) ) {
                $picked = array_slice( self::shuffled( array_keys( $pool ) ), 0, $draw );
                sort( $picked );
                $pool = array_map( function ( $i ) use ( $pool ) {
                    return $pool[ $i ];
                }, $picked );
            }

            if ( ! empty( $settings['shuffle'] ) ) {
                $pool = self::shuffled( $pool );
            }

            $out = array();

            foreach ( $pool as $question ) {
                $entry = array( 'id' => (int) $question['id'] );

                if ( 'one' === $question['kind'] || 'several' === $question['kind'] ) {
                    $ids              = array_map( 'intval', array_column( $question['options'], 'id' ) );
                    $entry['options'] = empty( $settings['shuffle_options'] ) ? $ids : self::shuffled( $ids );
                }

                $out[] = $entry;
            }

            return $out;
        }

        private static function shuffled( array $items )
        {
            $items = array_values( $items );

            for ( $i = count( $items ) - 1; $i > 0; $i-- ) {
                $j           = random_int( 0, $i );
                $swap        = $items[ $i ];
                $items[ $i ] = $items[ $j ];
                $items[ $j ] = $swap;
            }

            return $items;
        }

        private static function missing()
        {
            return self::error( 'not_found', 404 );
        }

        private static function invalid( array $errors )
        {
            return self::error( 'invalid', 400, array( 'field' => $errors[0]['field'], 'errors' => $errors ) );
        }

        private static function copy_refusal()
        {
            return new WP_Error( 'wordplus_staging_copy', __( 'This attempt was made on the live site. A staging copy shows it and never changes it.', 'wordplus-sdk' ), array( 'status' => 409, 'copy' => true, 'part' => 'polls' ) );
        }

        private static function error( $code, $status, array $data = array() )
        {
            switch ( $code ) {
                case 'invalid':
                    $words = __( 'The quiz is not complete', 'wordplus-sdk' );
                    break;
                case 'not_found':
                    $words = __( 'This quiz is not there any more', 'wordplus-sdk' );
                    break;
                case 'empty':
                    $words = __( 'This quiz has no questions yet', 'wordplus-sdk' );
                    break;
                case 'attempts_used':
                    $words = __( 'You have used every attempt at this quiz', 'wordplus-sdk' );
                    break;
                case 'ended':
                    $words = __( 'This attempt has ended', 'wordplus-sdk' );
                    break;
                case 'open':
                    $words = __( 'This attempt is still open', 'wordplus-sdk' );
                    break;
                case 'unknown_option':
                    $words = __( 'That option is not in this question', 'wordplus-sdk' );
                    break;
                case 'one_only':
                    $words = __( 'This question takes one answer', 'wordplus-sdk' );
                    break;
                case 'too_long':
                    $words = __( 'The answer is too long', 'wordplus-sdk' );
                    break;
                case 'cannot_mark':
                    $words = __( 'This answer is scored by the quiz, not marked', 'wordplus-sdk' );
                    break;
                case 'points':
                    $words = __( 'Give no more points than the question is worth', 'wordplus-sdk' );
                    break;
                case 'busy':
                    $words = __( 'The quiz is busy. Try again in a moment.', 'wordplus-sdk' );
                    break;
                case 'unread':
                    $words = __( 'The quiz couldn’t be read just now. Try again in a moment.', 'wordplus-sdk' );
                    break;
                case 'not_saved':
                    $words = __( 'The quiz could not be saved', 'wordplus-sdk' );
                    break;
                case 'forbidden':
                    $words = __( 'Sorry, you cannot do that', 'wordplus-sdk' );
                    break;
                default:
                    $words = __( 'The answer is not valid', 'wordplus-sdk' );
            }

            return new WP_Error( 'wordplus_quiz_' . $code, $words, array_merge( array( 'status' => (int) $status ), $data ) );
        }

        public static function forbidden()
        {
            return self::error( 'forbidden', 403 );
        }

        public static function not_found()
        {
            return self::missing();
        }

        public static function unread()
        {
            return self::error( 'unread', 503 );
        }

        private static function plain( $value )
        {
            return is_object( $value ) ? get_object_vars( $value ) : ( is_array( $value ) ? $value : array() );
        }

        private static function is_list( $value )
        {
            return is_array( $value ) && array_values( $value ) === $value;
        }

        private static function flag( $value )
        {
            return true === $value || 1 === $value || '1' === $value || 'true' === $value;
        }

        private static function number( array $raw, $key, $default )
        {
            if ( ! array_key_exists( $key, $raw ) || null === $raw[ $key ] || '' === $raw[ $key ] ) {
                return $default;
            }

            return WordPlus_SDK_Polls::whole_number( $raw[ $key ] );
        }

        private static function word( array $raw, $key, array $words, $default )
        {
            if ( ! array_key_exists( $key, $raw ) || null === $raw[ $key ] || '' === $raw[ $key ] ) {
                return $default;
            }

            return is_string( $raw[ $key ] ) && in_array( $raw[ $key ], $words, true ) ? $raw[ $key ] : null;
        }

        public static function check_settings( $input )
        {
            $raw    = self::plain( $input );
            $errors = array();

            $pass = self::number( $raw, 'pass', 0 );

            if ( null === $pass || $pass < 0 || $pass > 100 ) {
                $errors[] = array( 'field' => 'pass', 'code' => 'invalid' );
            }

            $attempts = self::number( $raw, 'attempts', 0 );

            if ( null === $attempts || $attempts < 0 || $attempts > self::ATTEMPTS ) {
                $errors[] = array( 'field' => 'attempts', 'code' => 'invalid' );
            }

            $time = self::number( $raw, 'time_limit', 0 );

            if ( null === $time || $time < 0 ) {
                $errors[] = array( 'field' => 'time_limit', 'code' => 'invalid' );
            } elseif ( $time > 0 && $time < self::SHORTEST ) {
                $errors[] = array( 'field' => 'time_limit', 'code' => 'too_short' );
            } elseif ( $time > self::LONGEST ) {
                $errors[] = array( 'field' => 'time_limit', 'code' => 'too_long' );
            }

            $draw = self::number( $raw, 'draw', 0 );

            if ( null === $draw || $draw < 0 || $draw > self::QUESTIONS ) {
                $errors[] = array( 'field' => 'draw', 'code' => 'invalid' );
            }

            $words = array( 'show' => array( self::SHOW, 'after_attempt' ), 'score' => array( self::SCORE, 'after_attempt' ), 'layout' => array( self::LAYOUTS, 'step' ) );
            $picks = array();

            foreach ( $words as $key => $known ) {
                $picks[ $key ] = self::word( $raw, $key, $known[0], $known[1] );

                if ( null === $picks[ $key ] ) {
                    $errors[] = array( 'field' => $key, 'code' => 'unknown' );
                }
            }

            if ( ! empty( $errors ) ) {
                return array( 'ok' => false, 'errors' => $errors );
            }

            return array(
                'ok'    => true,
                'value' => array(
                    'pass'            => $pass,
                    'attempts'        => $attempts,
                    'time_limit'      => $time,
                    'shuffle'         => self::flag( isset( $raw['shuffle'] ) ? $raw['shuffle'] : null ),
                    'shuffle_options' => self::flag( isset( $raw['shuffle_options'] ) ? $raw['shuffle_options'] : null ),
                    'draw'            => $draw,
                    'show'            => $picks['show'],
                    'score'           => $picks['score'],
                    'partial'         => self::flag( isset( $raw['partial'] ) ? $raw['partial'] : null ),
                    'layout'          => $picks['layout'],
                ),
            );
        }

        public static function check_question( $input )
        {
            $raw    = self::plain( $input );
            $errors = array();
            $kind   = isset( $raw['kind'] ) && is_string( $raw['kind'] ) && '' !== $raw['kind'] ? $raw['kind'] : ( isset( $raw['kind'] ) && null !== $raw['kind'] ? '' : 'one' );

            if ( ! in_array( $kind, self::KINDS, true ) ) {
                $errors[] = array( 'field' => 'kind', 'code' => 'unknown' );
            }

            $question = WordPlus_SDK_Polls::clean( isset( $raw['question'] ) ? $raw['question'] : null );

            if ( '' === $question ) {
                $errors[] = array( 'field' => 'question', 'code' => 'empty' );
            } elseif ( WordPlus_SDK_Polls::length( $question ) > self::QUESTION ) {
                $errors[] = array( 'field' => 'question', 'code' => 'too_long' );
            }

            $points = self::number( $raw, 'points', 1 );

            if ( null === $points || $points < 1 || $points > self::POINTS ) {
                $errors[] = array( 'field' => 'points', 'code' => 'invalid' );
            }

            $explanation = WordPlus_SDK_Polls::clean( isset( $raw['explanation'] ) ? $raw['explanation'] : null );

            if ( WordPlus_SDK_Polls::length( $explanation ) > self::EXPLANATION ) {
                $errors[] = array( 'field' => 'explanation', 'code' => 'too_long' );
            }

            $options  = array();
            $right    = array();
            $accepted = array();

            if ( 'one' === $kind || 'several' === $kind ) {
                list( $options, $right, $more ) = self::check_options( $kind, $raw );
                $errors                         = array_merge( $errors, $more );
            } elseif ( 'truefalse' === $kind ) {
                $options = array(
                    array( 'id' => 1, 'text' => _x( 'True', 'Quiz answer', 'wordplus-sdk' ) ),
                    array( 'id' => 2, 'text' => _x( 'False', 'Quiz answer', 'wordplus-sdk' ) ),
                );
                $answer  = array_key_exists( 'answer', $raw ) ? $raw['answer'] : null;
                $given   = isset( $raw['right'] ) && self::is_list( $raw['right'] ) && 1 === count( $raw['right'] ) ? WordPlus_SDK_Polls::whole_number( $raw['right'][0] ) : null;

                if ( true === $answer || 1 === $answer || '1' === $answer || 'true' === $answer || ( null === $answer && 1 === $given ) ) {
                    $right = array( 1 );
                } elseif ( false === $answer || 0 === $answer || '0' === $answer || 'false' === $answer || ( null === $answer && 2 === $given ) ) {
                    $right = array( 2 );
                } else {
                    $errors[] = array( 'field' => 'right', 'code' => 'none' );
                }
            } elseif ( 'short' === $kind ) {
                list( $accepted, $more ) = self::check_accepted( $raw );
                $errors                  = array_merge( $errors, $more );
            }

            if ( ! empty( $errors ) ) {
                return array( 'ok' => false, 'errors' => $errors );
            }

            return array(
                'ok'    => true,
                'value' => array(
                    'kind'        => $kind,
                    'question'    => $question,
                    'points'      => $points,
                    'options'     => $options,
                    'right'       => $right,
                    'accepted'    => $accepted,
                    'explanation' => $explanation,
                ),
            );
        }

        private static function check_options( $kind, array $raw )
        {
            $given   = isset( $raw['options'] ) && self::is_list( $raw['options'] ) ? $raw['options'] : array();
            $errors  = array();
            $entries = array();

            if ( count( $given ) < WordPlus_SDK_Polls::MIN_OPTIONS ) {
                return array( array(), array(), array( array( 'field' => 'options', 'code' => 'too_few' ) ) );
            }

            if ( count( $given ) > self::MAX_OPTIONS ) {
                return array( array(), array(), array( array( 'field' => 'options', 'code' => 'too_many' ) ) );
            }

            $seen = array();
            $kept = array();
            $max  = 0;

            foreach ( $given as $i => $option ) {
                $option = is_object( $option ) ? get_object_vars( $option ) : $option;
                $text   = WordPlus_SDK_Polls::clean( is_array( $option ) ? ( isset( $option['text'] ) ? $option['text'] : null ) : $option );
                $folded = mb_strtolower( $text, 'UTF-8' );
                $id     = is_array( $option ) && isset( $option['id'] ) ? WordPlus_SDK_Polls::whole_number( $option['id'] ) : null;

                if ( '' === $text ) {
                    $errors[] = array( 'field' => 'option', 'code' => 'empty', 'index' => $i + 1 );
                } elseif ( WordPlus_SDK_Polls::length( $text ) > self::OPTION ) {
                    $errors[] = array( 'field' => 'option', 'code' => 'too_long', 'index' => $i + 1 );
                } elseif ( isset( $seen[ $folded ] ) ) {
                    $errors[] = array( 'field' => 'option', 'code' => 'duplicate', 'index' => $i + 1 );
                }

                $seen[ $folded ] = true;

                if ( null !== $id && ( $id < 1 || $id > 255 || isset( $kept[ $id ] ) ) ) {
                    $id = null;
                }

                if ( null !== $id ) {
                    $kept[ $id ] = true;
                    $max         = max( $max, $id );
                }

                $entries[] = array( 'id' => $id, 'text' => $text, 'right' => is_array( $option ) && array_key_exists( 'right', $option ) ? self::flag( $option['right'] ) : null );
            }

            $options = array();
            $flagged = false;
            $right   = array();

            foreach ( $entries as $entry ) {
                $id        = null === $entry['id'] ? ++$max : $entry['id'];
                $options[] = array( 'id' => $id, 'text' => $entry['text'] );
                $flagged   = $flagged || null !== $entry['right'];

                if ( true === $entry['right'] ) {
                    $right[] = $id;
                }
            }

            if ( ! $flagged ) {
                $ids = array_column( $options, 'id' );

                foreach ( isset( $raw['right'] ) && self::is_list( $raw['right'] ) ? $raw['right'] : array() as $pick ) {
                    $pick = WordPlus_SDK_Polls::whole_number( $pick );

                    if ( null === $pick || ! in_array( $pick, $ids, true ) ) {
                        $errors[] = array( 'field' => 'right', 'code' => 'unknown' );

                        return array( $options, array(), $errors );
                    }

                    if ( ! in_array( $pick, $right, true ) ) {
                        $right[] = $pick;
                    }
                }
            }

            sort( $right );

            if ( empty( $right ) ) {
                $errors[] = array( 'field' => 'right', 'code' => 'none' );
            } elseif ( 'one' === $kind && count( $right ) > 1 ) {
                $errors[] = array( 'field' => 'right', 'code' => 'one' );
            } elseif ( 'several' === $kind && count( $right ) === count( $options ) ) {
                $errors[] = array( 'field' => 'right', 'code' => 'all' );
            }

            return array( $options, $right, $errors );
        }

        private static function check_accepted( array $raw )
        {
            $given = isset( $raw['accepted'] ) && self::is_list( $raw['accepted'] ) ? $raw['accepted'] : array();

            if ( empty( $given ) ) {
                return array( array(), array( array( 'field' => 'accepted', 'code' => 'too_few' ) ) );
            }

            if ( count( $given ) > self::ACCEPTED ) {
                return array( array(), array( array( 'field' => 'accepted', 'code' => 'too_many' ) ) );
            }

            $accepted = array();
            $errors   = array();
            $seen     = array();

            foreach ( $given as $i => $text ) {
                $text   = WordPlus_SDK_Polls::clean( $text );
                $folded = self::fold( $text );

                if ( '' === $text || '' === $folded ) {
                    $errors[] = array( 'field' => 'accepted', 'code' => 'empty', 'index' => $i + 1 );
                } elseif ( WordPlus_SDK_Polls::length( $text ) > self::ACCEPTED_LENGTH ) {
                    $errors[] = array( 'field' => 'accepted', 'code' => 'too_long', 'index' => $i + 1 );
                } elseif ( ! isset( $seen[ $folded ] ) ) {
                    $seen[ $folded ] = true;
                    $accepted[]      = $text;
                }
            }

            return array( $accepted, $errors );
        }

        public static function check_answer( array $question, $input )
        {
            $raw = self::plain( $input );

            if ( in_array( $question['kind'], array( 'one', 'several', 'truefalse' ), true ) ) {
                if ( array_key_exists( 'text', $raw ) && ! array_key_exists( 'options', $raw ) ) {
                    return array( 'ok' => false, 'error' => 'invalid_answer' );
                }

                $picks = array_key_exists( 'options', $raw ) && null !== $raw['options'] ? $raw['options'] : array();

                if ( ! self::is_list( $picks ) ) {
                    return array( 'ok' => false, 'error' => 'invalid_answer' );
                }

                $known = array_map( 'intval', array_column( $question['options'], 'id' ) );
                $ids   = array();

                foreach ( $picks as $pick ) {
                    $id = WordPlus_SDK_Polls::whole_number( $pick );

                    if ( null === $id ) {
                        return array( 'ok' => false, 'error' => 'invalid_answer' );
                    }

                    if ( ! in_array( $id, $known, true ) ) {
                        return array( 'ok' => false, 'error' => 'unknown_option' );
                    }

                    if ( ! in_array( $id, $ids, true ) ) {
                        $ids[] = $id;
                    }
                }

                sort( $ids );

                if ( count( $ids ) > 1 && 'several' !== $question['kind'] ) {
                    return array( 'ok' => false, 'error' => 'one_only' );
                }

                return array( 'ok' => true, 'value' => empty( $ids ) ? null : array( 'options' => $ids ) );
            }

            if ( array_key_exists( 'options', $raw ) && ! array_key_exists( 'text', $raw ) ) {
                return array( 'ok' => false, 'error' => 'invalid_answer' );
            }

            $given = array_key_exists( 'text', $raw ) ? $raw['text'] : '';

            if ( null !== $given && ! is_string( $given ) ) {
                return array( 'ok' => false, 'error' => 'invalid_answer' );
            }

            $essay = 'essay' === $question['kind'];
            $text  = $essay ? self::prose( (string) $given ) : WordPlus_SDK_Polls::clean( (string) $given );

            if ( WordPlus_SDK_Polls::length( $text ) > ( $essay ? self::ESSAY : self::SHORT ) ) {
                return array( 'ok' => false, 'error' => 'too_long' );
            }

            return array( 'ok' => true, 'value' => '' === $text ? null : array( 'text' => $text ) );
        }

        public static function score_question( array $question, $answer, $partial )
        {
            $of     = (int) $question['points'];
            $answer = self::plain( $answer );
            $zero   = array( 'points' => 0, 'of' => $of, 'pending' => false );

            switch ( $question['kind'] ) {
                case 'one':
                case 'truefalse':
                case 'several':
                    $picks = array_values( array_unique( array_map( 'intval', isset( $answer['options'] ) ? (array) $answer['options'] : array() ) ) );
                    $right = array_values( array_unique( array_map( 'intval', (array) $question['right'] ) ) );
                    $known = array_map( 'intval', array_column( $question['options'], 'id' ) );
                    $picks = array_values( array_intersect( $picks, $known ) );
                    sort( $picks );
                    sort( $right );

                    if ( empty( $picks ) || empty( $right ) ) {
                        return $zero;
                    }

                    if ( $picks === $right ) {
                        return array( 'points' => $of, 'of' => $of, 'pending' => false );
                    }

                    $wrong = count( $known ) - count( $right );

                    if ( 'several' !== $question['kind'] || ! $partial || $wrong <= 0 ) {
                        return $zero;
                    }

                    $hits   = count( array_intersect( $picks, $right ) );
                    $misses = count( $picks ) - $hits;
                    $net    = $hits * $wrong - $misses * count( $right );

                    return $net <= 0 ? $zero : array( 'points' => intdiv( $of * $net, count( $right ) * $wrong ), 'of' => $of, 'pending' => false );

                case 'short':
                    $typed = self::fold( isset( $answer['text'] ) ? $answer['text'] : '' );

                    if ( '' === $typed ) {
                        return $zero;
                    }

                    foreach ( (array) $question['accepted'] as $accepted ) {
                        if ( self::fold( $accepted ) === $typed ) {
                            return array( 'points' => $of, 'of' => $of, 'pending' => false );
                        }
                    }

                    return $zero;

                case 'essay':
                    return '' === self::prose( isset( $answer['text'] ) ? (string) $answer['text'] : '' ) ? $zero : array( 'points' => null, 'of' => $of, 'pending' => true );
            }

            return $zero;
        }

        public static function result_of( $score, $max, $pass )
        {
            $score = (int) $score;
            $max   = (int) $max;

            return array(
                'percent' => $max > 0 ? intdiv( $score * 100, $max ) : 0,
                'passed'  => $score * 100 >= (int) $pass * $max,
            );
        }

        public static function fold( $text )
        {
            $text = WordPlus_SDK_Polls::clean( $text );

            if ( '' === $text ) {
                return '';
            }

            $text = (string) preg_replace_callback( '/[\x{FF01}-\x{FF5E}]/u', function ( $m ) {
                return mb_chr( mb_ord( $m[0], 'UTF-8' ) - 0xFEE0, 'UTF-8' );
            }, $text );
            $text = str_replace( "\u{3000}", ' ', $text );
            $text = mb_convert_case( $text, MB_CASE_FOLD, 'UTF-8' );
            $text = strtr( self::unmarked( $text ), self::LETTERS );
            $text = (string) preg_replace( '/[\x{0027}\x{0060}\x{00B4}\x{02BC}\x{2018}\x{2019}\x{2032}]/u', '', $text );
            $text = (string) preg_replace( '/(?<![\p{L}\p{N}])[\x{002D}\x{2010}-\x{2015}\x{2212}\x{FE63}](?=\p{N})/u', "\u{2212}", $text );
            $text = (string) preg_replace( '/(?<=\p{N})[.,](?=\p{N})/u', "\u{2396}", $text );
            $text = (string) preg_replace( '/[^\P{P}#&@\/]/u', ' ', $text );
            $text = str_replace( "\u{2396}", '.', $text );

            return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
        }

        private static function unmarked( $text )
        {
            $marks = '/(?<=[\p{Latin}\p{Greek}\p{Hebrew}\p{Arabic}])\p{Mn}+/u';

            if ( class_exists( 'Normalizer' ) ) {
                $decomposed = Normalizer::normalize( $text, Normalizer::FORM_D );

                if ( is_string( $decomposed ) ) {
                    $plain    = (string) preg_replace( $marks, '', $decomposed );
                    $composed = Normalizer::normalize( $plain, Normalizer::FORM_C );

                    return is_string( $composed ) ? $composed : $plain;
                }
            }

            if ( function_exists( 'remove_accents' ) ) {
                $text = remove_accents( $text, 'en_US' );
            }

            return (string) preg_replace( $marks, '', strtr( $text, self::GREEK ) );
        }

        private static function prose( $value )
        {
            if ( ! is_string( $value ) || ! mb_check_encoding( $value, 'UTF-8' ) ) {
                return '';
            }

            $value = str_replace( array( "\r\n", "\r" ), "\n", $value );
            $value = (string) preg_replace( '/[\x{00}-\x{08}\x{0B}-\x{1F}\x{7F}\x{200B}\x{2060}\x{FEFF}]/u', '', $value );
            $value = (string) preg_replace( "/\n{3,}/", "\n\n", $value );

            return trim( $value );
        }
    }
}
