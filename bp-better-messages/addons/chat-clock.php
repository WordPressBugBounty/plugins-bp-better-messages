<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_Chat_Clock' ) ):

    final class Better_Messages_Chat_Clock {

        const GONE = 30000;

        const CALL = 330000;

        const TIMES = array( 'asked' => 120, 'answer' => 60, 'typing' => 180, 'stands' => 180, 'quiet' => 180, 'paused' => 600 );

        const WHO = array( 'member', 'person' );

        public static function ask( $now, $free, $funded ) {
            return array(
                'state' => 'asked', 'why' => '', 'since' => $now, 'counted' => 0, 'upto' => 0, 'free' => $free, 'funded' => $funded,
                'member_at' => $now, 'person_at' => 0, 'member_ran' => 0, 'person_ran' => 0, 'owed' => 0, 'typed' => 0, 'quiet' => 0, 'still' => 0,
            );
        }

        public static function proven( array $row ) {
            return $row['counted'] - max( $row['member_ran'], $row['person_ran'] );
        }

        public static function paid( array $row ) {
            return max( 0, self::proven( $row ) - $row['free'] );
        }

        public static function at( array $row, $now, array $times = array() ) {
            $times += self::TIMES;

            while ( 'ended' !== $row['state'] || $row['member_ran'] || $row['person_ran'] ) {
                $next = self::next( $row, $times );

                if ( ! $next || $next[0] > $now ) {
                    break;
                }

                list( $when, $state, $why, $gone ) = $next;
                $row = self::run( $row, $when );

                if ( $gone ) {
                    $lost            = $row[ $gone . '_ran' ];
                    $row['counted'] -= $lost;
                    $row['still']   += $lost;

                    foreach ( self::WHO as $who ) {
                        $row[ $who . '_ran' ] = max( 0, $row[ $who . '_ran' ] - $lost );
                    }
                }

                $row = $state ? self::turn( $row, $state, $why, $when ) : $row;
            }

            return self::run( $row, $now );
        }

        private static function next( array $row, array $times ) {
            $all   = array();
            $live  = 'runs' === $row['state'] || ( 'stands' === $row['state'] && 'answer' === $row['why'] );
            $after = static function ( $from, $name ) use ( $times ) {
                return $from + 1000 * $times[ $name ];
            };

            foreach ( self::WHO as $who ) {
                if ( $live || $row[ $who . '_ran' ] ) {
                    $all[] = array( $row[ $who . '_at' ] + self::GONE, $live ? 'paused' : '', 'page', $who );
                }
            }

            if ( 'runs' === $row['state'] ) {
                $all[] = array( $row['upto'] + $row['free'] + $row['funded'] - $row['counted'], 'paused', 'limit', '' );
                $all[] = array( $after( $row['quiet'], 'quiet' ), 'paused', 'quiet', '' );

                if ( $row['owed'] ) {
                    $all[] = array( $row['typed'] ? $after( $row['typed'], 'typing' ) : $after( $row['owed'], 'answer' ), 'stands', 'answer', '' );
                }
            } elseif ( $live ) {
                $all[] = array( $after( $row['since'], 'stands' ), 'paused', 'answer', '' );
            } elseif ( 'stands' === $row['state'] ) {
                $all[] = array( $row['since'] + self::CALL, 'paused', 'call', '' );
            } elseif ( in_array( $row['state'], array( 'asked', 'paused' ), true ) ) {
                $all[] = array( $after( $row['since'], $row['state'] ), 'ended', 'asked' === $row['state'] ? 'unanswered' : 'paused', '' );
            }

            return array_reduce( $all, static function ( $first, $one ) {
                return $first && $first[0] <= $one[0] ? $first : $one;
            } );
        }

        private static function run( array $row, $when ) {
            if ( 'runs' !== $row['state'] || $when <= $row['upto'] ) {
                return $row;
            }

            foreach ( array( 'counted', 'member_ran', 'person_ran' ) as $name ) {
                $row[ $name ] += $when - $row['upto'];
            }

            $row['upto'] = $when;

            return $row;
        }

        private static function turn( array $row, $state, $why, $when ) {
            if ( $row['upto'] && in_array( $state, array( 'runs', 'ended' ), true ) ) {
                $row['still'] += max( $when, $row['since'] ) - $row['upto'];
            }

            if ( 'runs' === $state ) {
                $row['quiet'] = 'stands' === $row['state'] ? $when - max( 0, $row['since'] - $row['quiet'] ) : $when;
                $row['upto']  = $when;
            }

            return array( 'state' => $state, 'why' => $why, 'since' => max( $when, $row['since'] ) ) + $row;
        }

        public static function does( array $row, $who, $what, $now, array $times = array() ) {
            $row = self::at( $row, $now, $times );

            if ( 'ended' === $row['state'] ) {
                return 'end' === $what || 'sign' === $what || 'call_over' === $what ? $row : 'state';
            }

            if ( $who ) {
                $row[ $who . '_at' ]  = $now;
                $row[ $who . '_ran' ] = 0;
            }

            $paused  = 'paused' === $row['state'];
            $answers = 'person' === $who && 'stands' === $row['state'] && 'answer' === $row['why'];

            switch ( $what ) {
                case 'message':
                case 'typing':
                case 'here':
                    if ( 'member' === $who ) {
                        $row['quiet'] = $now;
                        $row['owed']  = 'message' === $what && ! $row['owed'] ? $now : $row['owed'];
                    } elseif ( 'message' === $what ) {
                        $row = $answers ? self::turn( $row, 'runs', '', $now ) : $row;

                        $row['owed']  = 0;
                        $row['typed'] = 0;
                    } elseif ( 'typing' === $what && $row['owed'] && ! $row['typed'] ) {
                        $row = $answers ? self::turn( $row, 'runs', '', $now ) : $row;

                        $row['typed'] = $now;
                    }

                    return $row;

                case 'accept':
                case 'go_on':
                    if ( 'accept' === $what ? 'person' !== $who || 'asked' !== $row['state'] : 'member' !== $who || ! $paused ) {
                        return 'state';
                    }

                    if ( $now - min( $row['member_at'], $row['person_at'] ) >= self::GONE ) {
                        return 'away';
                    }

                    if ( $row['counted'] >= $row['free'] + $row['funded'] ) {
                        return 'limit';
                    }

                    $row = self::turn( $row, 'runs', '', $now );

                    return array( 'owed' => $row['owed'] ? $now : 0, 'typed' => 0 ) + $row;

                case 'pause':
                    return in_array( $row['state'], array( 'runs', 'stands' ), true ) && 'call' !== $row['why'] ? self::turn( $row, 'paused', 'pressed', $now ) : 'state';

                case 'call':
                    return in_array( $row['state'], array( 'runs', 'stands' ), true ) ? self::turn( $row, 'stands', 'call', $now ) : $row;

                case 'call_over':
                    return 'stands' === $row['state'] && 'call' === $row['why'] ? self::turn( $row, 'paused', 'call', $now ) : $row;

                case 'decline':
                    return 'person' === $who && 'asked' === $row['state'] ? self::turn( $row, 'ended', 'declined', $now ) : 'state';

                case 'end':
                    $row['counted']    = self::proven( $row );
                    $row['member_ran'] = 0;
                    $row['person_ran'] = 0;

                    return self::turn( $row, 'ended', $who, $now );
            }

            return $row;
        }

        public static function add( array $row, $more ) {
            return array( 'funded' => $row['funded'] + $more ) + $row;
        }
    }

endif;
