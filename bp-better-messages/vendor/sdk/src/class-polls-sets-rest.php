<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Poll_Sets_Rest' ) ) {
    final class WordPlus_SDK_Poll_Sets_Rest
    {
        private $sets;

        private $namespace;

        private $context;

        private $callbacks;

        public function __construct( WordPlus_SDK_Poll_Sets $sets, $namespace, $context, array $callbacks = array() )
        {
            $this->sets      = $sets;
            $this->namespace = trim( (string) $namespace, '/' );
            $this->context   = (string) $context;
            $this->callbacks = array_merge( array(
                'authorize' => function () {
                    return is_user_logged_in();
                },
                'user'      => function () {
                    return get_current_user_id();
                },
                'can_view'  => function () {
                    return true;
                },
                'can_take'  => null,
                'can_mark'  => function () {
                    return false;
                },
                'can_edit'  => function () {
                    return false;
                },
                'user_item' => function ( $user ) {
                    return $user;
                },
                'respond'   => function ( $answer ) {
                    return $answer;
                },
            ), array_filter( $callbacks, 'is_callable' ) );

            if ( null === $this->callbacks['can_take'] ) {
                $this->callbacks['can_take'] = $this->callbacks['can_view'];
            }
        }

        public function register()
        {
            $set     = '/quizzes/(?P<set_id>\d+)';
            $attempt = $set . '/attempts/(?P<attempt_id>\d+)';
            $routes  = array(
                $set                  => array( 'GET' => 'summary' ),
                $set . '/attempts'    => array( 'GET' => 'mine', 'POST' => 'start' ),
                $attempt              => array( 'GET' => 'attempt' ),
                $attempt . '/answer'  => array( 'POST' => 'answer' ),
                $attempt . '/submit'  => array( 'POST' => 'submit' ),
                $attempt . '/mark'    => array( 'POST' => 'mark' ),
                $set . '/marking'     => array( 'GET' => 'waiting' ),
                $set . '/edit'        => array( 'GET' => 'edit', 'POST' => 'save' ),
            );

            foreach ( $routes as $route => $methods ) {
                $endpoints = array();

                foreach ( $methods as $method => $callback ) {
                    $endpoints[] = array(
                        'methods'             => $method,
                        'callback'            => array( $this, $callback ),
                        'permission_callback' => array( $this, 'authorize' ),
                    );
                }

                register_rest_route( $this->namespace, $route, 1 === count( $endpoints ) ? $endpoints[0] : $endpoints );
            }
        }

        public function authorize( $request )
        {
            $allowed = call_user_func( $this->callbacks['authorize'], $request );

            return is_wp_error( $allowed ) ? $allowed : true === $allowed;
        }

        public function summary( $request )
        {
            return $this->answer_with( $request, 'can_view', 'summary', function ( $set, $user ) {
                return $this->sets->summary( $set['id'], $user );
            } );
        }

        public function mine( $request )
        {
            return $this->answer_with( $request, 'can_view', 'mine', function ( $set, $user ) {
                return $this->sets->listing( $set['id'], $user );
            } );
        }

        public function start( $request )
        {
            return $this->answer_with( $request, 'can_take', 'start', function ( $set, $user ) {
                $attempt = $this->sets->start_attempt( $set['id'], $user );

                return is_wp_error( $attempt ) ? $attempt : $this->sets->view( $attempt['id'], $user );
            } );
        }

        public function attempt( $request )
        {
            return $this->answer_with( $request, 'can_view', 'attempt', function ( $set, $user, $request ) {
                $attempt = $this->attempt_of( $set, $request );

                if ( is_wp_error( $attempt ) ) {
                    return $attempt;
                }

                if ( (int) $attempt['user_id'] === (int) $user ) {
                    return $this->sets->view( $attempt['id'], $user );
                }

                return true === call_user_func( $this->callbacks['can_mark'], $set, $user, $request ) ? $this->marking( $attempt['id'] ) : WordPlus_SDK_Poll_Sets::not_found();
            } );
        }

        public function answer( $request )
        {
            return $this->answer_with( $request, 'can_take', 'answer', function ( $set, $user, $request ) {
                $attempt = $this->own( $set, $user, $request );

                if ( is_wp_error( $attempt ) ) {
                    return $attempt;
                }

                $given = array();

                foreach ( array( 'options', 'text' ) as $key ) {
                    if ( null !== $request->get_param( $key ) ) {
                        $given[ $key ] = $request->get_param( $key );
                    }
                }

                $saved = $this->sets->answer( $attempt['id'], $user, $request->get_param( 'question' ), $given );

                if ( is_wp_error( $saved ) ) {
                    return $saved;
                }

                $view = $this->sets->view( $saved['id'], $user );

                return is_wp_error( $view ) ? $view : array(
                    'question' => (int) $request->get_param( 'question' ),
                    'answered' => count( $view['answers'] ),
                    'total'    => count( $view['questions'] ),
                    'state'    => $view['state'],
                    'ends_at'  => $view['ends_at'],
                    'now'      => $view['now'],
                );
            } );
        }

        public function submit( $request )
        {
            return $this->answer_with( $request, 'can_take', 'submit', function ( $set, $user, $request ) {
                $attempt = $this->own( $set, $user, $request );

                if ( is_wp_error( $attempt ) ) {
                    return $attempt;
                }

                $ended = $this->sets->submit( $attempt['id'], $user );

                return is_wp_error( $ended ) ? $ended : $this->sets->view( $ended['id'], $user );
            } );
        }

        public function mark( $request )
        {
            return $this->answer_with( $request, 'can_mark', 'mark', function ( $set, $user, $request ) {
                $attempt = $this->attempt_of( $set, $request );

                if ( is_wp_error( $attempt ) ) {
                    return $attempt;
                }

                $marked = $this->sets->mark( $attempt['id'], $request->get_param( 'question' ), $request->get_param( 'points' ), (string) $request->get_param( 'note' ), $user );

                if ( is_wp_error( $marked ) ) {
                    return $marked;
                }

                $view = $this->marking( $marked['id'] );

                return is_wp_error( $view ) ? $view : array( 'attempt' => $view );
            } );
        }

        public function waiting( $request )
        {
            return $this->answer_with( $request, 'can_mark', 'waiting', function ( $set ) use ( $request ) {
                $page     = max( 1, (int) $request->get_param( 'page' ) );
                $attempts = $this->sets->waiting( $set['id'], $page );

                if ( is_wp_error( $attempts ) ) {
                    return $attempts;
                }

                $views = array();

                foreach ( $attempts as $attempt ) {
                    $view = $this->marking( $attempt['id'] );

                    if ( is_wp_error( $view ) ) {
                        return $view;
                    }

                    $views[] = $view;
                }

                return array( 'attempts' => $views, 'page' => $page );
            } );
        }

        public function edit( $request )
        {
            return $this->answer_with( $request, 'can_edit', 'edit', function ( $set ) {
                $whole    = $this->sets->get( $set['id'], true );
                $attempts = is_array( $whole ) ? $this->sets->store()->count( 'attempts', array( 'set_id' => (int) $set['id'] ) ) : null;

                if ( is_wp_error( $attempts ) ) {
                    return WordPlus_SDK_Poll_Sets::unread();
                }

                return is_array( $whole ) ? $whole + array( 'attempts' => (int) $attempts ) : $whole;
            } );
        }

        public function save( $request )
        {
            return $this->answer_with( $request, 'can_edit', 'save', function ( $set, $user, $request ) {
                $settings  = $request->get_param( 'settings' );
                $questions = $request->get_param( 'questions' );

                if ( null === $questions ) {
                    $updated = $this->sets->update( $set['id'], is_array( $settings ) ? $settings : array() );

                    return is_wp_error( $updated ) ? $updated : $this->sets->get( $set['id'], true );
                }

                return $this->sets->save( $set['id'], is_array( $settings ) ? $settings : array(), $questions );
            } );
        }

        private function marking( $attempt_id )
        {
            $view = $this->sets->marking_view( $attempt_id );

            if ( is_array( $view ) ) {
                $view = array( 'user' => call_user_func( $this->callbacks['user_item'], $view['user_id'] ) ) + $view;
            }

            return $view;
        }

        private function attempt_of( array $set, $request )
        {
            $attempt = $this->sets->attempt( (int) $request->get_param( 'attempt_id' ) );

            if ( ! is_array( $attempt ) || (int) $attempt['set_id'] !== (int) $set['id'] ) {
                return is_wp_error( $attempt ) ? $attempt : WordPlus_SDK_Poll_Sets::not_found();
            }

            return $attempt;
        }

        private function own( array $set, $user, $request )
        {
            $attempt = $this->attempt_of( $set, $request );

            return is_array( $attempt ) && (int) $attempt['user_id'] !== (int) $user ? WordPlus_SDK_Poll_Sets::not_found() : $attempt;
        }

        private function answer_with( $request, $may, $route, callable $work )
        {
            $set  = $this->sets->get( (int) $request->get_param( 'set_id' ) );
            $user = call_user_func( $this->callbacks['user'] );

            if ( is_wp_error( $set ) ) {
                return $set;
            }

            if ( null === $set || $set['context'] !== $this->context || true !== call_user_func( $this->callbacks['can_view'], $set, $user ) ) {
                return WordPlus_SDK_Poll_Sets::not_found();
            }

            if ( 'can_view' !== $may ) {
                $allowed = call_user_func( $this->callbacks[ $may ], $set, $user, $request );

                if ( is_wp_error( $allowed ) ) {
                    return $allowed;
                }

                if ( true !== $allowed ) {
                    return WordPlus_SDK_Poll_Sets::forbidden();
                }
            }

            $answer = $work( $set, $user, $request );

            if ( is_wp_error( $answer ) ) {
                return $answer;
            }

            return rest_ensure_response( call_user_func( $this->callbacks['respond'], $answer, $set, $user, $request, $route ) );
        }
    }
}
