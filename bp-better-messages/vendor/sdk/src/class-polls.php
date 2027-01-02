<?php
defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'WordPlus_SDK_Polls_Store' ) ) {
    interface WordPlus_SDK_Polls_Store
    {
        public function install();

        public function uninstall();

        public function insert( array $poll );

        public function find( $context, $object_id );

        public function find_many( $context, array $object_ids, $user_id = null );

        public function transaction( callable $run );

        public function lock( $poll_id );

        public function picks( $poll_id, $user_id );

        public function replace( $poll_id, $user_id, array $option_ids, $now );

        public function results( array $poll );

        public function update( $poll_id, array $fields );

        public function redefine( $poll_id, array $definition, array $results );

        public function voters( $poll_id, $option_id, $offset, $limit );

        public function due( $context, $now, $limit );

        public function remove( $context, array $object_ids );

        public function remove_scope( $context, $scope_id );

        public function voted( $user_id );

        public function user_votes( $user_id, $context, $offset, $limit );
    }
}

if ( ! class_exists( 'WordPlus_SDK_Polls' ) ) {
    final class WordPlus_SDK_Polls
    {
        const API = 6;

        const LOADER = 'wordplus-polls-loader';

        const FORM = 'wordplus-polls-form';

        const FORM_DEPS = array( 'react', 'react-dom', 'wp-i18n' );

        const QUIZ = 'wordplus-polls-quiz';

        const QUIZ_TOOLS = 'wordplus-polls-quiz-tools';

        const QUIZ_DEPS = array( 'wp-i18n' );

        const QUESTION = 255;

        const OPTION = 100;

        const EXPLANATION = 200;

        const MIN_OPTIONS = 2;

        const MAX_OPTIONS = 255;

        const RECENT = 3;

        const SOONEST = 60;

        const FURTHEST = 31622400;

        private $sdk;

        private $store = null;

        private $read = array();

        private $picks = array();

        private $enqueued = false;

        private $quiz_loads = false;

        private $sets = null;

        public function __construct( $sdk = null )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return self::API;
        }

        public function sets()
        {
            if ( null === $this->sets ) {
                require_once __DIR__ . '/class-polls-sets.php';
                $this->sets = new WordPlus_SDK_Poll_Sets( $this );
            }

            return $this->sets;
        }

        private function has_sets()
        {
            $version = (int) get_option( 'wordplus_polls_db', 0 );

            return $version >= 4 || 2 === $version;
        }

        public function script()
        {
            if ( ! $this->enqueued && $this->sdk ) {
                $this->enqueued = true;

                wp_register_script( self::FORM, $this->sdk->url( 'polls/polls-form.min.js' ), self::FORM_DEPS, $this->sdk->asset_version( 'polls/polls-form.min.js' ), true );
                wp_register_script( self::LOADER, $this->sdk->url( 'polls/polls-loader.min.js' ), array(), $this->sdk->asset_version( 'polls/polls-loader.min.js' ), true );
                wp_add_inline_script( self::LOADER, 'window.wordplusPollsConfig = ' . wp_json_encode( $this->page_config() ) . ';', 'before' );
            }

            return self::LOADER;
        }

        public function enqueue()
        {
            wp_enqueue_script( $this->script() );
        }

        public function page_config()
        {
            return array(
                'app'     => $this->sdk->asset_url( 'polls/polls-form.min.js' ),
                'style'   => $this->sdk->asset_url( 'polls/polls-form.min.css' ),
                'scripts' => $this->sdk->script_chain( self::FORM_DEPS ),
                'lang'    => str_replace( '_', '-', (string) determine_locale() ),
                'rtl'     => (bool) is_rtl(),
            );
        }

        public function enqueue_quiz( array $what = array( 'take' => true ) )
        {
            if ( ! $this->sdk ) {
                return array();
            }

            $handles = array();

            foreach ( array( 'take' => self::QUIZ, 'tools' => self::QUIZ_TOOLS ) as $key => $handle ) {
                if ( ! empty( $what[ $key ] ) ) {
                    wp_enqueue_script( $this->quiz_script( $handle ) );
                    $handles[] = $handle;
                }
            }

            if ( ! empty( $what['load'] ) ) {
                $loader = $this->script();

                if ( ! $this->quiz_loads ) {
                    $this->quiz_loads = true;
                    wp_add_inline_script( $loader, 'window.wordplusQuizConfig = window.wordplusQuizConfig || ' . wp_json_encode( $this->quiz_config() ) . ';', 'before' );
                }

                wp_enqueue_script( $loader );
                $handles[] = self::LOADER;
            }

            return $handles;
        }

        private function quiz_script( $handle )
        {
            if ( ! wp_script_is( $handle, 'registered' ) ) {
                $file = self::QUIZ === $handle ? 'polls/polls-quiz.min.js' : 'polls/polls-quiz-tools.min.js';
                $deps = self::QUIZ === $handle ? $this->sdk->i18n()->deps( self::QUIZ, self::QUIZ_DEPS ) : $this->sdk->i18n()->deps( self::QUIZ_TOOLS, self::QUIZ_DEPS );

                wp_register_script( $handle, $this->sdk->url( $file ), $deps, $this->sdk->asset_version( $file ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
                wp_add_inline_script( $handle, 'window.wordplusQuizConfig = window.wordplusQuizConfig || ' . wp_json_encode( $this->quiz_config() ) . ';', 'before' );
            }

            return $handle;
        }

        public function quiz_config()
        {
            $i18n = $this->sdk->i18n();

            return array(
                'style'      => $this->sdk->asset_url( 'polls/polls-quiz.min.css' ),
                'toolsStyle' => $this->sdk->asset_url( 'polls/polls-quiz-tools.min.css' ),
                'nonce'      => wp_create_nonce( 'wp_rest' ),
                'rtl'        => (bool) is_rtl(),
                'load'       => array(
                    'take'  => array_merge( $this->sdk->script_chain( $i18n->deps( self::QUIZ, self::QUIZ_DEPS ) ), array( array( 'handle' => self::QUIZ, 'src' => $this->sdk->asset_url( 'polls/polls-quiz.min.js' ) ) ) ),
                    'tools' => array_merge( $this->sdk->script_chain( $i18n->deps( self::QUIZ_TOOLS, self::QUIZ_DEPS ) ), array( array( 'handle' => self::QUIZ_TOOLS, 'src' => $this->sdk->asset_url( 'polls/polls-quiz-tools.min.js' ) ) ) ),
                ),
            );
        }

        public function store()
        {
            if ( null === $this->store ) {
                require_once __DIR__ . '/class-polls-table.php';

                $store       = new WordPlus_SDK_Polls_Table();
                $filtered    = apply_filters( 'wordplus_polls_store', $store );
                $this->store = $filtered instanceof WordPlus_SDK_Polls_Store ? $filtered : $store;
            }

            return $this->store;
        }

        public function use_store( WordPlus_SDK_Polls_Store $store )
        {
            $this->store = $store;
            $this->read  = array();
            $this->picks = array();
        }

        public function install()
        {
            return $this->store()->install();
        }

        public function uninstall()
        {
            $this->sets()->store()->uninstall();
            $this->store()->uninstall();
            $this->read  = array();
            $this->picks = array();
        }

        public function check( $definition, $now = null )
        {
            $checked = self::check_definition( $definition, self::now( $now ) );

            if ( ! $checked['ok'] ) {
                $first = $checked['errors'][0];

                return new WP_Error( 'wordplus_poll_invalid', __( 'The poll is not complete', 'wordplus-sdk' ), array_merge(
                    array( 'status' => 400, 'field' => $first['field'] ),
                    isset( $first['index'] ) ? array( 'index' => $first['index'] ) : array(),
                    array( 'errors' => $checked['errors'] )
                ) );
            }

            return $checked['value'];
        }

        public function create( $context, $object_id, $scope_id, $creator_id, $definition, $now = null )
        {
            $now        = self::now( $now );
            $definition = $this->check( $definition, $now );

            if ( is_wp_error( $definition ) ) {
                return $definition;
            }

            if ( null !== $this->get( $context, $object_id ) ) {
                return new WP_Error( 'wordplus_poll_exists', __( 'There is a poll here already', 'wordplus-sdk' ), array( 'status' => 409 ) );
            }

            if ( ! $this->store()->install() ) {
                return new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $poll = array_merge( array(
                'id'         => 0,
                'context'    => (string) $context,
                'object_id'  => (int) $object_id,
                'scope_id'   => (int) $scope_id,
                'creator_id' => (int) $creator_id,
                'created_at' => $now,
                'closed_by'  => null,
            ), $definition, array(
                'closedAt' => null,
            ) );

            $poll['results'] = self::count_votes( $poll, array() );
            $poll['id']      = (int) $this->store()->insert( $poll );

            if ( $poll['id'] <= 0 ) {
                return new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $this->read[ self::key( $context, $object_id ) ] = $poll;

            return $poll;
        }

        public function get( $context, $object_id )
        {
            $key = self::key( $context, $object_id );

            if ( ! array_key_exists( $key, $this->read ) ) {
                $this->read[ $key ] = $this->store()->find( (string) $context, (int) $object_id );
            }

            return $this->read[ $key ];
        }

        public function prime( $context, array $object_ids, $user_id = null )
        {
            $context = (string) $context;
            $user_id = null === $user_id ? null : (int) $user_id;
            $wanted  = array();
            $found   = array();

            foreach ( array_unique( array_map( 'intval', $object_ids ) ) as $object_id ) {
                $key = self::key( $context, $object_id );

                if ( $object_id <= 0 ) {
                    continue;
                }

                if ( ! array_key_exists( $key, $this->read ) ) {
                    $wanted[] = $object_id;
                } elseif ( is_array( $this->read[ $key ] ) ) {
                    if ( null !== $user_id && ! isset( $this->picks[ self::picks_key( $this->read[ $key ]['id'], $user_id ) ] ) ) {
                        $wanted[] = $object_id;
                    } else {
                        $found[ $object_id ] = $this->read[ $key ];
                    }
                }
            }

            if ( empty( $wanted ) ) {
                return $found;
            }

            foreach ( $wanted as $object_id ) {
                $this->read[ self::key( $context, $object_id ) ] = null;
            }

            foreach ( $this->store()->find_many( $context, $wanted, $user_id ) as $poll ) {
                if ( null !== $user_id ) {
                    $picks = isset( $poll['picks'] ) && is_array( $poll['picks'] ) ? array_map( 'intval', $poll['picks'] ) : array();
                    sort( $picks );
                    $this->picks[ self::picks_key( $poll['id'], $user_id ) ] = $picks;
                }

                unset( $poll['picks'] );

                $this->read[ self::key( $context, $poll['object_id'] ) ] = $poll;
                $found[ (int) $poll['object_id'] ]                       = $poll;
            }

            return $found;
        }

        public function state( array $poll, $now = null )
        {
            $results = isset( $poll['results'] ) && is_array( $poll['results'] ) ? $poll['results'] : $this->store()->results( $poll );

            return self::state_of( $poll, $results, self::now( $now ) );
        }

        public function member( array $poll, $user_id )
        {
            $key = self::picks_key( $poll['id'], $user_id );

            if ( ! isset( $this->picks[ $key ] ) ) {
                $this->picks[ $key ] = $this->store()->picks( (int) $poll['id'], (int) $user_id );
            }

            return self::member_of( $poll, $this->picks[ $key ] );
        }

        public function vote( array $poll, $user_id, $option_ids, $now = null )
        {
            $now     = self::now( $now );
            $user_id = (int) $user_id;
            $store   = $this->store();
            $changed = false;

            $result = $store->transaction( function () use ( $store, $poll, $user_id, $option_ids, $now, &$changed ) {
                $changed = false;
                $locked  = $store->lock( (int) $poll['id'] );

                if ( null === $locked ) {
                    return self::missing();
                }

                $before  = $store->picks( $locked['id'], $user_id );
                $checked = self::check_vote( $locked, $before, $option_ids, $now );

                if ( ! $checked['ok'] ) {
                    return 'too_many' === $checked['error'] ? self::past_limit( (int) $locked['maxPicks'] ) : self::refusal( $checked['error'] );
                }

                if ( $before === $checked['value'] ) {
                    return $locked;
                }

                $store->replace( $locked['id'], $user_id, $checked['value'], $now );
                $locked['results'] = $this->moved( $locked, $before, $checked['value'] );
                $store->update( $locked['id'], array( 'results' => $locked['results'] ) );
                $changed = true;

                return $locked;
            } );

            unset( $this->picks[ self::picks_key( $poll['id'], $user_id ) ] );

            return $this->settled( $result, $changed, array( 'type' => 'vote', 'user_id' => $user_id ) );
        }

        private function moved( array $poll, array $before, array $after )
        {
            $kept = isset( $poll['results'] ) && is_array( $poll['results'] ) ? $poll['results'] : null;

            if ( null === $kept || ! isset( $kept['counts'], $kept['voters'] ) || ! is_array( $kept['counts'] ) ) {
                return $this->store()->results( $poll );
            }

            $counts = array();

            foreach ( $poll['options'] as $option ) {
                $id            = (int) $option['id'];
                $counts[ $id ] = isset( $kept['counts'][ $id ] ) ? max( 0, (int) $kept['counts'][ $id ] ) : 0;
            }

            foreach ( array_diff( $before, $after ) as $id ) {
                $counts[ (int) $id ] = max( 0, $counts[ (int) $id ] - 1 );
            }

            foreach ( array_diff( $after, $before ) as $id ) {
                $counts[ (int) $id ]++;
            }

            $voters  = (int) $kept['voters'] + ( empty( $before ) ? 1 : 0 ) - ( empty( $after ) ? 1 : 0 );
            $results = array( 'counts' => $counts, 'voters' => max( 0, $voters ) );

            if ( ! empty( $poll['anonymous'] ) ) {
                return $results;
            }

            $touched = array_map( 'intval', array_merge( $before, $after ) );
            $recent  = array();

            foreach ( array_keys( $counts ) as $id ) {
                if ( in_array( $id, $touched, true ) || ! isset( $kept['recent'][ $id ] ) || ! is_array( $kept['recent'][ $id ] ) ) {
                    $recent[ $id ] = $counts[ $id ] > 0 ? $this->store()->voters( (int) $poll['id'], $id, 0, self::RECENT ) : array();
                } else {
                    $recent[ $id ] = $kept['recent'][ $id ];
                }
            }

            $results['recent'] = $recent;

            return $results;
        }

        public function replace( array $poll, $definition, $now = null )
        {
            $now        = self::now( $now );
            $definition = $this->check( $definition, $now );

            if ( is_wp_error( $definition ) ) {
                return $definition;
            }

            $store = $this->store();

            if ( ! $store->install() ) {
                return new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $result = $store->transaction( function () use ( $store, $poll, $definition ) {
                $locked = $store->lock( (int) $poll['id'] );

                if ( null === $locked ) {
                    return self::missing();
                }

                $results = isset( $locked['results']['voters'] ) ? $locked['results'] : $store->results( $locked );

                if ( (int) $results['voters'] > 0 ) {
                    return new WP_Error( 'wordplus_poll_voted', __( 'People have voted in this poll', 'wordplus-sdk' ), array( 'status' => 409 ) );
                }

                $locked = array_merge( $locked, $definition, array( 'closedAt' => null, 'closed_by' => null ) );

                if ( ! isset( $definition['maxPicks'] ) ) {
                    unset( $locked['maxPicks'] );
                }

                $locked['results'] = self::count_votes( $locked, array() );
                $store->redefine( $locked['id'], $definition, $locked['results'] );

                return $locked;
            } );

            if ( is_wp_error( $result ) || ! is_array( $result ) ) {
                return is_wp_error( $result ) ? $result : self::missing();
            }

            $this->read[ self::key( $result['context'], $result['object_id'] ) ] = $result;

            do_action( 'wordplus_poll_replaced', $result['context'], $result['object_id'], $result );

            return $result;
        }

        public function reword( array $poll, $user_id, $wording, $now = null )
        {
            $now     = self::now( $now );
            $store   = $this->store();
            $changed = false;

            if ( ! $store->install() ) {
                return new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $result = $store->transaction( function () use ( $store, $poll, $wording, $now, &$changed ) {
                $locked = $store->lock( (int) $poll['id'] );

                if ( null === $locked ) {
                    return self::missing();
                }

                $checked = self::check_wording( $locked, $wording, $now );

                if ( ! $checked['ok'] ) {
                    $first = $checked['errors'][0];

                    return new WP_Error( 'wordplus_poll_invalid', __( 'The poll is not complete', 'wordplus-sdk' ), array_merge(
                        array( 'status' => 400, 'field' => $first['field'] ),
                        isset( $first['index'] ) ? array( 'index' => $first['index'] ) : array(),
                        array( 'errors' => $checked['errors'] )
                    ) );
                }

                $next = $checked['value'];

                if ( $next['question'] === $locked['question'] && $next['options'] === $locked['options'] && $next['quiz'] === $locked['quiz'] ) {
                    return $locked;
                }

                if ( ! isset( $locked['results']['voters'] ) ) {
                    $next['results'] = $store->results( $locked );
                }

                $definition = array(
                    'question'    => $next['question'],
                    'options'     => $next['options'],
                    'multiple'    => ! empty( $next['multiple'] ),
                    'anonymous'   => ! empty( $next['anonymous'] ),
                    'quiz'        => $next['quiz'],
                    'closesAt'    => isset( $next['closesAt'] ) ? (int) $next['closesAt'] : null,
                    'addOptions'  => ! empty( $next['addOptions'] ),
                    'hideResults' => ! empty( $next['hideResults'] ),
                );

                if ( ! empty( $next['multiple'] ) && ! empty( $next['maxPicks'] ) ) {
                    $definition['maxPicks'] = (int) $next['maxPicks'];
                }

                $store->redefine( $locked['id'], $definition, $next['results'] );

                if ( isset( $locked['closedAt'] ) && null !== $locked['closedAt'] ) {
                    $store->update( $locked['id'], array( 'closed_at' => $locked['closedAt'], 'closed_by' => $locked['closed_by'] ) );
                }

                $changed = true;

                return $next;
            } );

            return $this->settled( $result, $changed, array( 'type' => 'reword', 'user_id' => (int) $user_id ) );
        }

        private static function check_wording( array $poll, $wording, $now )
        {
            $raw   = is_object( $wording ) ? get_object_vars( $wording ) : ( is_array( $wording ) ? $wording : array() );
            $given = isset( $raw['options'] ) && self::is_list( $raw['options'] ) ? $raw['options'] : array();

            if ( count( $given ) !== count( $poll['options'] ) ) {
                return array( 'ok' => false, 'errors' => array( array( 'field' => 'options', 'code' => 'changed' ) ) );
            }

            $quiz = null;

            if ( ! empty( $poll['quiz'] ) ) {
                $q    = isset( $raw['quiz'] ) ? ( is_object( $raw['quiz'] ) ? get_object_vars( $raw['quiz'] ) : $raw['quiz'] ) : null;
                $quiz = array(
                    'answer'      => (int) $poll['quiz']['answer'],
                    'explanation' => is_array( $q ) && array_key_exists( 'explanation', $q ) ? $q['explanation'] : $poll['quiz']['explanation'],
                );
            }

            $checked = self::check_definition( array(
                'question' => isset( $raw['question'] ) ? $raw['question'] : null,
                'options'  => $given,
                'quiz'     => $quiz,
            ), $now );

            if ( ! $checked['ok'] ) {
                return $checked;
            }

            $next             = $poll;
            $next['question'] = $checked['value']['question'];

            foreach ( array_values( $poll['options'] ) as $i => $option ) {
                $next['options'][ $i ]['text'] = $checked['value']['options'][ $i ]['text'];
            }

            $next['options'] = array_values( $next['options'] );

            if ( null !== $quiz ) {
                $next['quiz'] = array( 'answer' => (int) $poll['quiz']['answer'], 'explanation' => $checked['value']['quiz']['explanation'] );
            }

            return array( 'ok' => true, 'value' => $next );
        }

        public static function same_definition( array $a, array $b )
        {
            $plain = function ( array $poll ) {
                return array(
                    (string) $poll['question'],
                    array_map( 'strval', array_column( $poll['options'], 'text' ) ),
                    ! empty( $poll['multiple'] ),
                    ! empty( $poll['anonymous'] ),
                    empty( $poll['quiz'] ) ? null : array( (int) $poll['quiz']['answer'], (string) $poll['quiz']['explanation'] ),
                    isset( $poll['closesAt'] ) ? (int) $poll['closesAt'] : null,
                    ! empty( $poll['addOptions'] ),
                    ! empty( $poll['hideResults'] ),
                    ! empty( $poll['multiple'] ) && ! empty( $poll['maxPicks'] ) ? (int) $poll['maxPicks'] : null,
                );
            };

            return $plain( $a ) === $plain( $b );
        }

        public static function definition_of( array $poll )
        {
            $options = array();

            foreach ( $poll['options'] as $option ) {
                $options[] = array( 'id' => (int) $option['id'], 'text' => (string) $option['text'] );
            }

            $definition = array(
                'question'    => (string) $poll['question'],
                'options'     => $options,
                'multiple'    => ! empty( $poll['multiple'] ),
                'anonymous'   => ! empty( $poll['anonymous'] ),
                'quiz'        => empty( $poll['quiz'] ) ? null : array( 'answer' => (int) $poll['quiz']['answer'], 'explanation' => (string) $poll['quiz']['explanation'] ),
                'closesAt'    => isset( $poll['closesAt'] ) ? (int) $poll['closesAt'] : null,
                'addOptions'  => ! empty( $poll['addOptions'] ) && empty( $poll['quiz'] ),
                'hideResults' => ! empty( $poll['hideResults'] ),
            );

            if ( ! empty( $poll['multiple'] ) && ! empty( $poll['maxPicks'] ) ) {
                $definition['maxPicks'] = (int) $poll['maxPicks'];
            }

            return $definition;
        }

        public function add_option( array $poll, $user_id, $text, $now = null )
        {
            $now     = self::now( $now );
            $user_id = (int) $user_id;
            $store   = $this->store();
            $changed = false;

            if ( ! $store->install() ) {
                return new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) );
            }

            $result = $store->transaction( function () use ( $store, $poll, $user_id, $text, $now, &$changed ) {
                $locked = $store->lock( (int) $poll['id'] );

                if ( null === $locked ) {
                    return self::missing();
                }

                $checked = self::check_option( $locked, $text, $user_id, $now );

                if ( ! $checked['ok'] ) {
                    return self::refusal( $checked['error'] );
                }

                $locked['options'][] = $checked['value'];
                $locked['results']   = $store->results( $locked );
                $store->update( $locked['id'], array( 'options' => $locked['options'], 'results' => $locked['results'] ) );
                $changed = true;

                return $locked;
            } );

            return $this->settled( $result, $changed, array( 'type' => 'option', 'user_id' => $user_id ) );
        }

        public function end( array $poll, $user_id, $now = null )
        {
            $now     = self::now( $now );
            $store   = $this->store();
            $changed = false;

            $result = $store->transaction( function () use ( $store, $poll, $user_id, $now, &$changed ) {
                $locked = $store->lock( (int) $poll['id'] );

                if ( null === $locked ) {
                    return self::missing();
                }

                if ( ! self::is_open( $locked, $now ) ) {
                    return self::refusal( 'closed' );
                }

                $store->update( $locked['id'], array( 'closed_at' => $now, 'closed_by' => (int) $user_id ) );
                $locked['closedAt']  = $now;
                $locked['closed_by'] = (int) $user_id;
                $changed             = true;

                return $locked;
            } );

            return $this->settled( $result, $changed, array( 'type' => 'end', 'user_id' => (int) $user_id ) );
        }

        public function voters( array $poll, $option_id, $page = 1, $per_page = 50 )
        {
            if ( ! empty( $poll['anonymous'] ) ) {
                return new WP_Error( 'wordplus_poll_anonymous', __( 'Votes in this poll are anonymous', 'wordplus-sdk' ), array( 'status' => 403 ) );
            }

            if ( ! empty( $poll['hideResults'] ) && self::is_open( $poll, time() ) ) {
                return new WP_Error( 'wordplus_poll_hidden', __( 'The results of this poll show when it ends', 'wordplus-sdk' ), array( 'status' => 403 ) );
            }

            $option_id = self::whole_number( $option_id );

            if ( null === $option_id || ! in_array( $option_id, array_column( $poll['options'], 'id' ), true ) ) {
                return self::refusal( 'unknown_option' );
            }

            $page     = max( 1, (int) $page );
            $per_page = min( 100, max( 1, (int) $per_page ) );
            $results  = isset( $poll['results']['counts'] ) ? $poll['results'] : $this->store()->results( $poll );

            return array(
                'users'   => $this->store()->voters( (int) $poll['id'], $option_id, ( $page - 1 ) * $per_page, $per_page ),
                'total'   => isset( $results['counts'][ $option_id ] ) ? (int) $results['counts'][ $option_id ] : 0,
                'page'    => $page,
                'perPage' => $per_page,
            );
        }

        public function end_due( $context, $limit = 100, $now = null )
        {
            $now   = self::now( $now );
            $store = $this->store();
            $ended = array();

            foreach ( $store->due( (string) $context, $now, max( 1, (int) $limit ) ) as $due ) {
                $changed = false;
                $result  = $store->transaction( function () use ( $store, $due, $now, &$changed ) {
                    $changed = false;
                    $locked  = $store->lock( (int) $due['id'] );

                    if ( null === $locked || null !== $locked['closedAt'] || null === $locked['closesAt'] || $locked['closesAt'] > $now ) {
                        return $locked;
                    }

                    $store->update( $locked['id'], array( 'closed_at' => $locked['closesAt'], 'closed_by' => null ) );
                    $locked['closedAt'] = $locked['closesAt'];
                    $changed            = true;

                    return $locked;
                } );

                $result = $this->settled( $result, $changed, array( 'type' => 'end', 'user_id' => 0 ) );

                if ( $changed && is_array( $result ) ) {
                    $ended[] = $result;
                }
            }

            return $ended;
        }

        public function delete( $context, $object_ids )
        {
            $object_ids = array_values( array_unique( array_map( 'intval', (array) $object_ids ) ) );

            foreach ( $object_ids as $object_id ) {
                unset( $this->read[ self::key( $context, $object_id ) ] );
            }

            $this->picks = array();

            return empty( $object_ids ) ? 0 : $this->store()->remove( (string) $context, $object_ids );
        }

        public function delete_scope( $context, $scope_id )
        {
            $this->read  = array();
            $this->picks = array();

            return $this->store()->remove_scope( (string) $context, (int) $scope_id );
        }

        public function votes_of( $user_id, $context = null, $page = 1, $per_page = 100 )
        {
            $page     = max( 1, (int) $page );
            $per_page = min( 500, max( 1, (int) $per_page ) );

            return $this->store()->user_votes( (int) $user_id, null === $context ? null : (string) $context, ( $page - 1 ) * $per_page, $per_page );
        }

        public function erase_user( $user_id )
        {
            $user_id = (int) $user_id;
            $store   = $this->store();
            $attempt = $this->has_sets() ? $this->sets()->erase_user( $user_id ) : null;
            $lost    = is_wp_error( $attempt ) ? $attempt : null;
            $erased  = 0;
            $polls   = self::surely( function () use ( $store, $user_id ) {
                return $store->voted( $user_id );
            } );

            if ( is_wp_error( $polls ) ) {
                return $polls;
            }

            $this->picks = array();

            foreach ( $polls as $poll_id ) {
                $result = $store->transaction( function () use ( $store, $poll_id, $user_id ) {
                    return self::surely( function () use ( $store, $poll_id, $user_id ) {
                        $locked = $store->lock( (int) $poll_id );
                        $store->replace( (int) $poll_id, $user_id, array(), 0 );

                        if ( null === $locked ) {
                            return array();
                        }

                        $locked['results'] = $store->results( $locked );
                        $store->update( $locked['id'], array( 'results' => $locked['results'] ) );

                        return $locked;
                    } );
                } );

                if ( is_wp_error( $result ) ) {
                    $lost = $result;
                    continue;
                }

                $erased++;

                if ( $result ) {
                    $this->settled( $result, true, array( 'type' => 'erase', 'user_id' => $user_id ) );
                }
            }

            return null === $lost ? $erased : $lost;
        }

        private static function surely( callable $run )
        {
            $failed = count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ) );
            $answer = $run();

            return count( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ) ) > $failed
                ? new WP_Error( 'wordplus_poll_table', __( 'The poll could not be saved', 'wordplus-sdk' ), array( 'status' => 500 ) )
                : $answer;
        }

        public function routes( $namespace, $context, array $callbacks = array() )
        {
            require_once __DIR__ . '/class-polls-rest.php';

            $rest = new WordPlus_SDK_Polls_Rest( $this, (string) $namespace, (string) $context, $callbacks );
            $rest->register();

            return $rest;
        }

        public static function label( $question )
        {
            return "\u{1F4CA} " . $question;
        }

        private function settled( $result, $changed, array $change = array() )
        {
            if ( is_wp_error( $result ) || ! is_array( $result ) ) {
                return is_array( $result ) || is_wp_error( $result ) ? $result : self::missing();
            }

            $this->read[ self::key( $result['context'], $result['object_id'] ) ] = $result;

            if ( $changed ) {
                do_action( 'wordplus_poll_changed', $result['context'], $result['object_id'], $result, $change );
            }

            return $result;
        }

        private static function key( $context, $object_id )
        {
            return (string) $context . '|' . (int) $object_id;
        }

        private static function picks_key( $poll_id, $user_id )
        {
            return (int) $poll_id . '|' . (int) $user_id;
        }

        private static function now( $now )
        {
            return null === $now ? time() : (int) $now;
        }

        private static function missing()
        {
            return new WP_Error( 'wordplus_poll_not_found', __( 'This poll is not there any more', 'wordplus-sdk' ), array( 'status' => 404 ) );
        }

        private static function refusal( $code )
        {
            $messages = array(
                'closed'         => array( __( 'This poll has ended', 'wordplus-sdk' ), 409 ),
                'unknown_option' => array( __( 'That option is not in this poll', 'wordplus-sdk' ), 400 ),
                'one_only'       => array( __( 'This poll takes one answer', 'wordplus-sdk' ), 400 ),
                'answered'       => array( __( 'A quiz answer cannot be changed', 'wordplus-sdk' ), 409 ),
                'invalid'        => array( __( 'The vote is not valid', 'wordplus-sdk' ), 400 ),
                'not_allowed'    => array( __( 'This poll takes no new options', 'wordplus-sdk' ), 403 ),
                'too_many'       => array( __( 'This poll has as many options as it can take', 'wordplus-sdk' ), 409 ),
                'empty'          => array( __( 'Write the option first', 'wordplus-sdk' ), 400 ),
                'too_long'       => array( __( 'The option is too long', 'wordplus-sdk' ), 400 ),
                'duplicate'      => array( __( 'This option is there already', 'wordplus-sdk' ), 409 ),
            );
            $message  = isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['invalid'];

            return new WP_Error( 'wordplus_poll_' . $code, $message[0], array( 'status' => $message[1] ) );
        }

        private static function past_limit( $most )
        {
            /* translators: %d: how many options one person may choose in the poll */
            $message = sprintf( _n( 'You can choose up to %d option in this poll', 'You can choose up to %d options in this poll', $most, 'wordplus-sdk' ), $most );

            return new WP_Error( 'wordplus_poll_too_many_picks', $message, array( 'status' => 400, 'most' => $most ) );
        }

        public static function length( $text )
        {
            return mb_strlen( (string) $text, 'UTF-8' );
        }

        public static function valid_utf8( $value )
        {
            if ( ! is_string( $value ) ) {
                return false;
            }

            if ( function_exists( 'mb_check_encoding' ) ) {
                return mb_check_encoding( $value, 'UTF-8' );
            }

            return 1 === preg_match( '//u', $value );
        }

        public static function lower( $text, $multibyte = null )
        {
            $text = (string) $text;

            if ( null === $multibyte ) {
                $multibyte = function_exists( 'mb_strtolower' );
            }

            return $multibyte ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
        }

        public static function clean( $value )
        {
            if ( ! self::valid_utf8( $value ) ) {
                return '';
            }

            $value = (string) preg_replace( '/[\t\n\r\f\x{0B}]+/u', ' ', $value );
            $value = (string) preg_replace( '/[\x{00}-\x{1F}\x{7F}\x{200B}\x{2060}\x{FEFF}]/u', '', $value );
            $value = (string) preg_replace( '/ {2,}/', ' ', $value );

            return (string) preg_replace( '/^[\s\p{Zs}\x{2028}\x{2029}\x{FEFF}]+|[\s\p{Zs}\x{2028}\x{2029}\x{FEFF}]+$/u', '', $value );
        }

        public static function whole_number( $value )
        {
            if ( is_string( $value ) && preg_match( '/^-?\d+$/', trim( $value ) ) ) {
                $value = trim( $value );

                return abs( (float) $value ) <= 9007199254740991 ? (int) $value : null;
            }

            if ( is_int( $value ) ) {
                return abs( $value ) <= 9007199254740991 ? $value : null;
            }

            if ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value && abs( $value ) <= 9007199254740991 ) {
                return (int) $value;
            }

            return null;
        }

        private static function truthy( $value, $otherwise )
        {
            if ( null === $value ) {
                return $otherwise;
            }

            return true === $value || 1 === $value || '1' === $value || 'true' === $value;
        }

        private static function is_list( $value )
        {
            return is_array( $value ) && array_values( $value ) === $value;
        }

        public static function check_definition( $input, $now )
        {
            $errors = array();
            $raw    = is_object( $input ) ? get_object_vars( $input ) : ( is_array( $input ) ? $input : array() );

            $question = self::clean( isset( $raw['question'] ) ? $raw['question'] : null );

            if ( '' === $question ) {
                $errors[] = array( 'field' => 'question', 'code' => 'empty' );
            } elseif ( self::length( $question ) > self::QUESTION ) {
                $errors[] = array( 'field' => 'question', 'code' => 'too_long' );
            }

            $given   = isset( $raw['options'] ) && self::is_list( $raw['options'] ) ? $raw['options'] : array();
            $options = array();
            $seen    = array();

            if ( count( $given ) < self::MIN_OPTIONS ) {
                $errors[] = array( 'field' => 'options', 'code' => 'too_few' );
            } elseif ( count( $given ) > self::MAX_OPTIONS ) {
                $errors[] = array( 'field' => 'options', 'code' => 'too_many' );
            } else {
                foreach ( $given as $i => $option ) {
                    $option = is_object( $option ) ? get_object_vars( $option ) : $option;
                    $text   = self::clean( is_array( $option ) ? ( isset( $option['text'] ) ? $option['text'] : null ) : $option );
                    $index  = $i + 1;
                    $folded = self::lower( $text );

                    if ( '' === $text ) {
                        $errors[] = array( 'field' => 'option', 'code' => 'empty', 'index' => $index );
                    } elseif ( self::length( $text ) > self::OPTION ) {
                        $errors[] = array( 'field' => 'option', 'code' => 'too_long', 'index' => $index );
                    } elseif ( isset( $seen[ $folded ] ) ) {
                        $errors[] = array( 'field' => 'option', 'code' => 'duplicate', 'index' => $index );
                    }

                    $seen[ $folded ] = true;
                    $options[]       = array( 'id' => $index, 'text' => $text );
                }
            }

            $quiz = null;

            if ( array_key_exists( 'quiz', $raw ) && null !== $raw['quiz'] && false !== $raw['quiz'] ) {
                $q           = is_object( $raw['quiz'] ) ? get_object_vars( $raw['quiz'] ) : ( is_array( $raw['quiz'] ) ? $raw['quiz'] : array() );
                $answer      = self::whole_number( isset( $q['answer'] ) ? $q['answer'] : null );
                $explanation = self::clean( isset( $q['explanation'] ) ? $q['explanation'] : null );

                if ( ! empty( $options ) && ( null === $answer || $answer < 1 || $answer > count( $options ) ) ) {
                    $errors[] = array( 'field' => 'quiz', 'code' => 'unknown_answer' );
                }

                if ( self::length( $explanation ) > self::EXPLANATION ) {
                    $errors[] = array( 'field' => 'explanation', 'code' => 'too_long' );
                }

                $quiz = array( 'answer' => null === $answer ? 0 : $answer, 'explanation' => $explanation );
            }

            $closes_at = null;
            $given_at  = array_key_exists( 'closesAt', $raw ) ? $raw['closesAt'] : null;

            if ( null !== $given_at && '' !== $given_at && 0 !== $given_at && 0.0 !== $given_at ) {
                $closes_at = self::whole_number( $given_at );

                if ( null === $closes_at ) {
                    $errors[] = array( 'field' => 'closesAt', 'code' => 'invalid' );
                } elseif ( $closes_at < $now + self::SOONEST ) {
                    $errors[] = array( 'field' => 'closesAt', 'code' => 'past' );
                } elseif ( $closes_at > $now + self::FURTHEST ) {
                    $errors[] = array( 'field' => 'closesAt', 'code' => 'too_far' );
                }
            }

            $multiple    = null === $quiz ? self::truthy( isset( $raw['multiple'] ) ? $raw['multiple'] : null, false ) : false;
            $add_options = null === $quiz ? self::truthy( isset( $raw['addOptions'] ) ? $raw['addOptions'] : null, false ) : false;

            $max_picks = null;
            $given_max = array_key_exists( 'maxPicks', $raw ) ? $raw['maxPicks'] : null;

            if ( $multiple && ! in_array( $given_max, array( null, '', 0, '0', false ), true ) && 0.0 !== $given_max ) {
                $max_picks = self::whole_number( $given_max );

                if ( null === $max_picks || $max_picks < 2 ) {
                    $errors[] = array( 'field' => 'maxPicks', 'code' => 'invalid' );
                } elseif ( $max_picks >= ( $add_options ? self::MAX_OPTIONS : count( $options ) ) ) {
                    $max_picks = null;
                }
            }

            if ( ! empty( $errors ) ) {
                return array( 'ok' => false, 'errors' => $errors );
            }

            $value = array(
                'question'    => $question,
                'options'     => $options,
                'multiple'    => $multiple,
                'anonymous'   => self::truthy( isset( $raw['anonymous'] ) ? $raw['anonymous'] : null, true ),
                'quiz'        => $quiz,
                'closesAt'    => $closes_at,
                'addOptions'  => $add_options,
                'hideResults' => self::truthy( isset( $raw['hideResults'] ) ? $raw['hideResults'] : null, false ),
            );

            if ( null !== $max_picks ) {
                $value['maxPicks'] = $max_picks;
            }

            return array( 'ok' => true, 'value' => $value );
        }

        public static function check_option( array $poll, $text, $user, $now )
        {
            if ( ! self::is_open( $poll, $now ) ) {
                return array( 'ok' => false, 'error' => 'closed' );
            }

            if ( empty( $poll['addOptions'] ) || ! empty( $poll['quiz'] ) ) {
                return array( 'ok' => false, 'error' => 'not_allowed' );
            }

            if ( count( $poll['options'] ) >= self::MAX_OPTIONS ) {
                return array( 'ok' => false, 'error' => 'too_many' );
            }

            $text = self::clean( $text );

            if ( '' === $text ) {
                return array( 'ok' => false, 'error' => 'empty' );
            }

            if ( self::length( $text ) > self::OPTION ) {
                return array( 'ok' => false, 'error' => 'too_long' );
            }

            $folded = self::lower( $text );
            $last   = 0;

            foreach ( $poll['options'] as $option ) {
                if ( self::lower( $option['text'] ) === $folded ) {
                    return array( 'ok' => false, 'error' => 'duplicate' );
                }

                $last = max( $last, (int) $option['id'] );
            }

            return array( 'ok' => true, 'value' => array( 'id' => $last + 1, 'text' => $text, 'by' => $user ) );
        }

        public static function winners( array $state )
        {
            if ( ! empty( $state['hidden'] ) || empty( $state['voters'] ) ) {
                return array();
            }

            $most = 0;

            foreach ( $state['options'] as $option ) {
                $most = max( $most, isset( $state['counts'][ $option['id'] ] ) ? (int) $state['counts'][ $option['id'] ] : 0 );
            }

            if ( 0 === $most ) {
                return array();
            }

            $ids = array();

            foreach ( $state['options'] as $option ) {
                if ( ( isset( $state['counts'][ $option['id'] ] ) ? (int) $state['counts'][ $option['id'] ] : 0 ) === $most ) {
                    $ids[] = (int) $option['id'];
                }
            }

            sort( $ids );

            return $ids;
        }

        public static function is_open( array $poll, $now )
        {
            if ( ! empty( $poll['closed'] ) || ( isset( $poll['closedAt'] ) && null !== $poll['closedAt'] ) ) {
                return false;
            }

            return ! isset( $poll['closesAt'] ) || null === $poll['closesAt'] || $now < $poll['closesAt'];
        }

        public static function picks_of( array $votes, $user )
        {
            $picks = array();

            foreach ( $votes as $vote ) {
                if ( (string) $vote['user'] === (string) $user ) {
                    $picks[] = (int) $vote['option'];
                }
            }

            sort( $picks );

            return $picks;
        }

        public static function check_vote( array $poll, array $before, $picks, $now )
        {
            if ( ! self::is_list( $picks ) ) {
                return array( 'ok' => false, 'error' => 'invalid' );
            }

            if ( ! self::is_open( $poll, $now ) ) {
                return array( 'ok' => false, 'error' => 'closed' );
            }

            $known = array_map( 'intval', array_column( $poll['options'], 'id' ) );
            $ids   = array();

            foreach ( $picks as $pick ) {
                $id = self::whole_number( $pick );

                if ( null === $id ) {
                    return array( 'ok' => false, 'error' => 'invalid' );
                }

                if ( ! in_array( $id, $known, true ) ) {
                    return array( 'ok' => false, 'error' => 'unknown_option' );
                }

                if ( ! in_array( $id, $ids, true ) ) {
                    $ids[] = $id;
                }
            }

            sort( $ids );

            if ( count( $ids ) > 1 && empty( $poll['multiple'] ) ) {
                return array( 'ok' => false, 'error' => 'one_only' );
            }

            if ( ! empty( $poll['multiple'] ) && ! empty( $poll['maxPicks'] ) && count( $ids ) > (int) $poll['maxPicks'] ) {
                return array( 'ok' => false, 'error' => 'too_many' );
            }

            sort( $before );

            if ( ! empty( $poll['quiz'] ) && ! empty( $before ) && array_values( $before ) !== $ids ) {
                return array( 'ok' => false, 'error' => 'answered' );
            }

            return array( 'ok' => true, 'value' => $ids );
        }

        public static function apply_vote( array $poll, array $votes, $user, $picks, $now )
        {
            $before  = self::picks_of( $votes, $user );
            $checked = self::check_vote( $poll, $before, $picks, $now );

            if ( ! $checked['ok'] ) {
                return $checked;
            }

            if ( $before === $checked['value'] ) {
                return array( 'ok' => true, 'value' => array_values( $votes ) );
            }

            $after = array();

            foreach ( $votes as $vote ) {
                if ( (string) $vote['user'] !== (string) $user ) {
                    $after[] = $vote;
                }
            }

            foreach ( $checked['value'] as $option ) {
                $after[] = array( 'user' => $user, 'option' => $option, 'at' => $now );
            }

            return array( 'ok' => true, 'value' => $after );
        }

        public static function count_votes( array $poll, array $votes )
        {
            $counts = array();

            foreach ( $poll['options'] as $option ) {
                $counts[ (int) $option['id'] ] = 0;
            }

            $people = array();

            foreach ( $votes as $vote ) {
                if ( ! isset( $counts[ (int) $vote['option'] ] ) ) {
                    continue;
                }

                $counts[ (int) $vote['option'] ]++;
                $people[ (string) $vote['user'] ] = true;
            }

            if ( ! empty( $poll['anonymous'] ) ) {
                return array( 'counts' => $counts, 'voters' => count( $people ) );
            }

            $newest = array();

            foreach ( array_values( $votes ) as $i => $vote ) {
                $newest[] = array( 'vote' => $vote, 'i' => $i );
            }

            usort( $newest, function ( $a, $b ) {
                return ( $b['vote']['at'] <=> $a['vote']['at'] ) ?: ( $b['i'] <=> $a['i'] );
            } );

            $recent = array();

            foreach ( $poll['options'] as $option ) {
                $id            = (int) $option['id'];
                $recent[ $id ] = array();

                foreach ( $newest as $entry ) {
                    if ( (int) $entry['vote']['option'] === $id && count( $recent[ $id ] ) < self::RECENT ) {
                        $recent[ $id ][] = $entry['vote']['user'];
                    }
                }
            }

            return array( 'counts' => $counts, 'voters' => count( $people ), 'recent' => $recent );
        }

        public static function state_of( array $poll, array $results, $now )
        {
            $closed  = ! self::is_open( $poll, $now );
            $hidden  = ! empty( $poll['hideResults'] ) && ! $closed;
            $options = array();

            foreach ( $poll['options'] as $option ) {
                $entry = array( 'id' => (int) $option['id'], 'text' => (string) $option['text'] );

                if ( isset( $option['by'] ) ) {
                    $entry['by'] = $option['by'];
                }

                $options[] = $entry;
            }

            $counts = isset( $results['counts'] ) ? $results['counts'] : array();

            if ( $hidden ) {
                foreach ( array_keys( $counts ) as $id ) {
                    $counts[ $id ] = 0;
                }
            }

            $state = array(
                'question'   => (string) $poll['question'],
                'options'    => $options,
                'multiple'   => (bool) $poll['multiple'],
                'anonymous'  => (bool) $poll['anonymous'],
                'quiz'       => ! empty( $poll['quiz'] ),
                'closesAt'   => isset( $poll['closesAt'] ) ? $poll['closesAt'] : null,
                'closedAt'   => isset( $poll['closedAt'] ) ? $poll['closedAt'] : null,
                'closed'     => $closed,
                'addOptions' => ! empty( $poll['addOptions'] ) && empty( $poll['quiz'] ),
                'hidden'     => $hidden,
                'counts'     => $counts,
                'voters'     => isset( $results['voters'] ) ? (int) $results['voters'] : 0,
            );

            if ( ! $hidden && empty( $poll['anonymous'] ) && isset( $results['recent'] ) ) {
                $state['recent'] = $results['recent'];
            }

            if ( ! empty( $poll['multiple'] ) && ! empty( $poll['maxPicks'] ) ) {
                $state['maxPicks'] = (int) $poll['maxPicks'];
            }

            if ( $closed && ! empty( $poll['quiz'] ) ) {
                $state['answer']      = (int) $poll['quiz']['answer'];
                $state['explanation'] = (string) $poll['quiz']['explanation'];
            }

            return $state;
        }

        public static function percentages( array $state )
        {
            $out   = array();
            $total = isset( $state['voters'] ) ? (int) $state['voters'] : 0;
            $exact = array();

            foreach ( $state['options'] as $i => $option ) {
                $id        = (int) $option['id'];
                $out[ $id ] = 0;

                if ( $total > 0 ) {
                    $value   = ( ( isset( $state['counts'][ $id ] ) ? (int) $state['counts'][ $id ] : 0 ) * 100 ) / $total;
                    $exact[] = array( 'id' => $id, 'i' => $i, 'value' => $value, 'rest' => $value - floor( $value ) );
                }
            }

            if ( 0 === $total ) {
                return $out;
            }

            if ( ! empty( $state['multiple'] ) ) {
                foreach ( $exact as $e ) {
                    $out[ $e['id'] ] = (int) floor( $e['value'] + 0.5 );
                }

                return $out;
            }

            $left = 100;

            foreach ( $exact as $e ) {
                $out[ $e['id'] ] = (int) floor( $e['value'] );
                $left           -= $out[ $e['id'] ];
            }

            $order = array_values( array_filter( $exact, function ( $e ) {
                return $e['rest'] > 0;
            } ) );

            usort( $order, function ( $a, $b ) {
                return ( $b['rest'] <=> $a['rest'] ) ?: ( $a['i'] <=> $b['i'] );
            } );

            foreach ( $order as $e ) {
                if ( $left <= 0 ) {
                    break;
                }

                $out[ $e['id'] ]++;
                $left--;
            }

            return $out;
        }

        public static function member_of( array $poll, array $picks )
        {
            sort( $picks );
            $member = array( 'votes' => array_values( array_map( 'intval', $picks ) ) );

            if ( ! empty( $poll['quiz'] ) && ! empty( $member['votes'] ) ) {
                $member['answer']      = (int) $poll['quiz']['answer'];
                $member['explanation'] = (string) $poll['quiz']['explanation'];
            }

            return $member;
        }
    }
}
