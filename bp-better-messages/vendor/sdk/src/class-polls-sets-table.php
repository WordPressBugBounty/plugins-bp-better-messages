<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery

if ( ! interface_exists( 'WordPlus_SDK_Poll_Sets_Store' ) ) {
    interface WordPlus_SDK_Poll_Sets_Store
    {
        public function install();

        public function uninstall();

        public function exists();

        public function transaction( callable $run );

        public function rows( $table, array $where, $order = 'id', $limit = 0, $lock = false );

        public function count( $table, array $where );

        public function insert( $table, array $row );

        public function update( $table, array $where, array $fields );

        public function delete( $table, array $where );
    }
}

if ( ! class_exists( 'WordPlus_SDK_Poll_Sets_Table' ) ) {
    class WordPlus_SDK_Poll_Sets_Table implements WordPlus_SDK_Poll_Sets_Store
    {
        const SCHEMA = 4;

        const SCHEMA_OPTION = 'wordplus_polls_db';

        const COLUMNS = array(
            'sets'      => array( 'id' => 'i', 'plugin' => 's', 'context' => 's', 'object_ref' => 's', 'creator_id' => 'i', 'settings' => 'j', 'created_at' => 'i', 'updated_at' => 'i' ),
            'questions' => array( 'id' => 'i', 'set_id' => 'i', 'position' => 'i', 'kind' => 's', 'points' => 'i', 'question' => 's', 'options' => 'j', 'answer' => 'j', 'explanation' => 's', 'created_at' => 'i', 'updated_at' => 'i' ),
            'attempts'  => array( 'id' => 'i', 'set_id' => 'i', 'user_id' => 'i', 'number' => 'i', 'state' => 'i', 'started_at' => 'i', 'ends_at' => 'i', 'ended_at' => 'i', 'score' => 'i', 'max_score' => 'i', 'pending' => 'i', 'passed' => 'i', 'questions' => 'j', 'origin' => 's', 'updated_at' => 'i' ),
            'answers'   => array( 'id' => 'i', 'attempt_id' => 'i', 'question_id' => 'i', 'user_id' => 'i', 'picks' => 'j', 'body' => 's', 'points' => 'i', 'note' => 's', 'marked_by' => 'i', 'marked_at' => 'i', 'updated_at' => 'i' ),
        );

        const READS = array(
            'sets'      => array( 'id', 'context', 'object_ref' ),
            'questions' => array( 'id', 'set_id' ),
            'attempts'  => array( 'id', 'set_id', 'user_id', 'origin', 'state', 'state <>', 'pending >', 'ends_at <=', 'ends_at <> null' ),
            'answers'   => array( 'id', 'attempt_id', 'question_id' ),
        );

        const ORDERS = array(
            'sets'      => array( 'id' => array( 'id', 'id', 'ASC' ) ),
            'questions' => array( 'id' => array( 'id', 'id', 'ASC' ), 'position, id' => array( 'position', 'id', 'ASC' ) ),
            'attempts'  => array( 'id' => array( 'id', 'id', 'ASC' ), 'number' => array( 'number', 'id', 'ASC' ), 'ends_at' => array( 'ends_at', 'id', 'ASC' ), 'ended_at, id' => array( 'ended_at', 'id', 'ASC' ), 'id DESC' => array( 'id', 'id', 'DESC' ) ),
            'answers'   => array( 'id' => array( 'id', 'id', 'ASC' ) ),
        );

        public function __construct()
        {
            global $wpdb;

            foreach ( array_keys( self::COLUMNS ) as $name ) {
                WordPlus_SDK::name_table( 'wordplus_poll_' . $name, $wpdb->prefix . 'wordplus_poll_' . $name );
            }
        }

        public function table( $name )
        {
            global $wpdb;

            return $wpdb->prefix . 'wordplus_poll_' . $name;
        }

        public function exists()
        {
            $version = (int) get_option( self::SCHEMA_OPTION, 0 );

            return $version >= self::SCHEMA || 2 === $version;
        }

        public function schema()
        {
            global $wpdb;

            $collate = $wpdb->get_charset_collate();

            return array(
                $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  plugin varchar(64) NOT NULL,
  context varchar(64) NOT NULL,
  object_ref varchar(64) NOT NULL DEFAULT '',
  creator_id bigint(20) NOT NULL DEFAULT 0,
  settings longtext NULL,
  created_at bigint(20) NOT NULL,
  updated_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY object (context,object_ref)
) ", $this->table( 'sets' ) ) . $collate . ';',
                $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  set_id bigint(20) unsigned NOT NULL,
  position int(10) unsigned NOT NULL DEFAULT 0,
  kind varchar(16) NOT NULL DEFAULT 'one',
  points smallint(5) unsigned NOT NULL DEFAULT 1,
  question text NOT NULL,
  options longtext NULL,
  answer longtext NULL,
  explanation text NULL,
  created_at bigint(20) NOT NULL,
  updated_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY set_position (set_id,position)
) ", $this->table( 'questions' ) ) . $collate . ';',
                $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  set_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) NOT NULL,
  number int(10) unsigned NOT NULL,
  state tinyint(3) unsigned NOT NULL DEFAULT 1,
  started_at bigint(20) NOT NULL,
  ends_at bigint(20) NULL,
  ended_at bigint(20) NULL,
  score int(10) unsigned NULL,
  max_score int(10) unsigned NOT NULL DEFAULT 0,
  pending smallint(5) unsigned NOT NULL DEFAULT 0,
  passed tinyint(1) NULL,
  questions longtext NOT NULL,
  origin varchar(191) NOT NULL DEFAULT '',
  updated_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY attempt (set_id,user_id,origin,number),
  KEY open_end (state,ends_at),
  KEY user_id (user_id)
) ", $this->table( 'attempts' ) ) . $collate . ';',
                $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  attempt_id bigint(20) unsigned NOT NULL,
  question_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) NOT NULL,
  picks varchar(255) NULL,
  body longtext NULL,
  points int(10) unsigned NULL,
  note text NULL,
  marked_by bigint(20) NULL,
  marked_at bigint(20) NULL,
  updated_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY answer (attempt_id,question_id),
  KEY user_id (user_id)
) ", $this->table( 'answers' ) ) . $collate . ';',
            );
        }

        public function install()
        {
            if ( (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA ) {
                return true;
            }

            require_once __DIR__ . '/class-polls-table.php';

            $polls = new WordPlus_SDK_Polls_Table();

            if ( ! $polls->install() ) {
                return false;
            }

            return (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA || $this->make();
        }

        public function make()
        {
            global $wpdb;

            if ( ! function_exists( 'dbDelta' ) ) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }

            dbDelta( $this->schema() );

            foreach ( array_keys( self::COLUMNS ) as $name ) {
                if ( $this->table( $name ) !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->table( $name ) ) ) ) ) {
                    return false;
                }
            }

            update_option( self::SCHEMA_OPTION, self::SCHEMA, false );

            return true;
        }

        public function uninstall()
        {
            global $wpdb;

            foreach ( array_keys( self::COLUMNS ) as $name ) {
                $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $this->table( $name ) ) );
            }
        }

        public function transaction( callable $run )
        {
            global $wpdb;

            if ( method_exists( 'WordPlus_SDK', 'transaction' ) ) {
                return WordPlus_SDK::transaction( $run );
            }

            $wpdb->query( 'START TRANSACTION' );

            try {
                $result = $run();
            } catch ( \Throwable $e ) {
                $wpdb->query( 'ROLLBACK' );
                throw $e;
            }

            if ( is_wp_error( $result ) ) {
                $wpdb->query( 'ROLLBACK' );
            } else {
                $wpdb->query( 'COMMIT' );
            }

            return $result;
        }

        public function rows( $table, array $where, $order = 'id', $limit = 0, $lock = false )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            $by = self::ORDERS[ $table ][ preg_replace( '/\s+/', ' ', trim( (string) $order ) ) ] ?? null;

            if ( null === $by ) {
                return self::refused( 'an order of ' . $table . ': ' . $order );
            }

            $slots = $this->slots( $table, $where );

            if ( ! is_array( $slots ) ) {
                return null === $slots ? array() : $slots;
            }

            list( $args, $in ) = $slots;
            $args = array_merge( $args, array( $by[0], $by[1], $limit > 0 ? (int) $limit : PHP_INT_MAX ) );

            switch ( $table . ' ' . $by[2] . ( $lock ? ' held' : '' ) ) {
                case 'sets ASC':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `context` IN (' . implode( ',', array_fill( 0, count( $in['context'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `object_ref` IN (' . implode( ',', array_fill( 0, count( $in['object_ref'] ), '%s' ) ) . ') )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_sets' ), $args )
                    ) );
                    break;
                case 'sets ASC held':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `context` IN (' . implode( ',', array_fill( 0, count( $in['context'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `object_ref` IN (' . implode( ',', array_fill( 0, count( $in['object_ref'] ), '%s' ) ) . ') )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d FOR UPDATE',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_sets' ), $args )
                    ) );
                    break;
                case 'questions ASC':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `set_id` IN (' . implode( ',', array_fill( 0, count( $in['set_id'] ), '%d' ) ) . ') )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_questions' ), $args )
                    ) );
                    break;
                case 'attempts ASC':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `set_id` IN (' . implode( ',', array_fill( 0, count( $in['set_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `user_id` IN (' . implode( ',', array_fill( 0, count( $in['user_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `origin` IN (' . implode( ',', array_fill( 0, count( $in['origin'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` IN (' . implode( ',', array_fill( 0, count( $in['state'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` <> %d )'
                        . ' AND ( %d = 0 OR `pending` > %d )'
                        . ' AND ( %d = 0 OR `ends_at` <= %d )'
                        . ' AND ( %d = 0 OR `ends_at` IS NOT NULL )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_attempts' ), $args )
                    ) );
                    break;
                case 'attempts DESC':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `set_id` IN (' . implode( ',', array_fill( 0, count( $in['set_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `user_id` IN (' . implode( ',', array_fill( 0, count( $in['user_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `origin` IN (' . implode( ',', array_fill( 0, count( $in['origin'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` IN (' . implode( ',', array_fill( 0, count( $in['state'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` <> %d )'
                        . ' AND ( %d = 0 OR `pending` > %d )'
                        . ' AND ( %d = 0 OR `ends_at` <= %d )'
                        . ' AND ( %d = 0 OR `ends_at` IS NOT NULL )'
                        . ' ORDER BY %i DESC, %i DESC LIMIT %d',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_attempts' ), $args )
                    ) );
                    break;
                case 'attempts ASC held':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `set_id` IN (' . implode( ',', array_fill( 0, count( $in['set_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `user_id` IN (' . implode( ',', array_fill( 0, count( $in['user_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `origin` IN (' . implode( ',', array_fill( 0, count( $in['origin'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` IN (' . implode( ',', array_fill( 0, count( $in['state'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` <> %d )'
                        . ' AND ( %d = 0 OR `pending` > %d )'
                        . ' AND ( %d = 0 OR `ends_at` <= %d )'
                        . ' AND ( %d = 0 OR `ends_at` IS NOT NULL )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d FOR UPDATE',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_attempts' ), $args )
                    ) );
                    break;
                case 'answers ASC':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `attempt_id` IN (' . implode( ',', array_fill( 0, count( $in['attempt_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `question_id` IN (' . implode( ',', array_fill( 0, count( $in['question_id'] ), '%d' ) ) . ') )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_answers' ), $args )
                    ) );
                    break;
                case 'answers ASC held':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT * FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `attempt_id` IN (' . implode( ',', array_fill( 0, count( $in['attempt_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `question_id` IN (' . implode( ',', array_fill( 0, count( $in['question_id'] ), '%d' ) ) . ') )'
                        . ' ORDER BY %i ASC, %i ASC LIMIT %d FOR UPDATE',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_answers' ), $args )
                    ) );
                    break;
                default:
                    return self::refused( ( $lock ? 'a held read' : 'a read' ) . ' of ' . $table . ', ' . $by[2] );
            }

            $rows = WordPlus_SDK::read( $read );

            if ( is_wp_error( $rows ) ) {
                return $rows;
            }

            return array_map( function ( $row ) use ( $table ) {
                return $this->typed( $table, (array) $row );
            }, $rows );
        }

        public function count( $table, array $where )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return 0;
            }

            $slots = $this->slots( $table, $where );

            if ( ! is_array( $slots ) ) {
                return null === $slots ? 0 : $slots;
            }

            list( $args, $in ) = $slots;

            switch ( $table ) {
                case 'attempts':
                    $read = fn () => $wpdb->query( $wpdb->prepare(
                        "SELECT COUNT(*) AS n FROM %i WHERE ( %d = 0 OR `id` IN (" . implode( ',', array_fill( 0, count( $in['id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `set_id` IN (' . implode( ',', array_fill( 0, count( $in['set_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `user_id` IN (' . implode( ',', array_fill( 0, count( $in['user_id'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `origin` IN (' . implode( ',', array_fill( 0, count( $in['origin'] ), '%s' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` IN (' . implode( ',', array_fill( 0, count( $in['state'] ), '%d' ) ) . ') )'
                        . ' AND ( %d = 0 OR `state` <> %d )'
                        . ' AND ( %d = 0 OR `pending` > %d )'
                        . ' AND ( %d = 0 OR `ends_at` <= %d )'
                        . ' AND ( %d = 0 OR `ends_at` IS NOT NULL )',
                        array_merge( array( $wpdb->prefix . 'wordplus_poll_attempts' ), $args )
                    ) );
                    break;
                default:
                    return self::refused( 'a count of ' . $table );
            }

            $rows = WordPlus_SDK::read( $read );

            return is_wp_error( $rows ) ? $rows : (int) ( isset( $rows[0] ) ? array_values( (array) $rows[0] )[0] : 0 );
        }

        public function insert( $table, array $row )
        {
            global $wpdb;

            $fields  = array();
            $formats = array();

            foreach ( $this->stored( $table, $row ) as $column => $value ) {
                if ( null !== $value ) {
                    $fields[ $column ] = $value;
                    $formats[]         = is_int( $value ) ? '%d' : '%s';
                }
            }

            $quiet = $wpdb->suppress_errors( true );
            $done  = $wpdb->insert( $this->table( $table ), $fields, $formats );
            $wpdb->suppress_errors( $quiet );

            return false === $done ? 0 : (int) $wpdb->insert_id;
        }

        public function update( $table, array $where, array $fields )
        {
            global $wpdb;

            $fields = $this->stored( $table, $fields );

            if ( empty( $fields ) ) {
                return 0;
            }

            $exact = $this->plain( $table, $where );

            if ( ! $exact ) {
                self::refused( 'a change of ' . $table . ' by ' . implode( ', ', array_keys( $where ) ) );

                return false;
            }

            $done = $wpdb->update( $this->table( $table ), $fields, $exact, self::formats( $fields ), self::formats( $exact ) );

            return false === $done ? false : (int) $done;
        }

        public function delete( $table, array $where )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return 0;
            }

            if ( ! $where ) {
                return false;
            }

            $exact = $this->plain( $table, $where );

            if ( $exact ) {
                $done = $wpdb->delete( $this->table( $table ), $exact, self::formats( $exact ) );

                return false === $done ? false : (int) $done;
            }

            $keys = array_map( 'strval', array_keys( $where ) );
            sort( $keys );
            $list = $where[ 'questions' === $table ? 'id' : $keys[0] ] ?? null;
            $ids  = is_array( $list ) ? array_values( array_map( 'intval', $list ) ) : null;

            switch ( null === $ids ? '' : $table . ': ' . implode( ', ', $keys ) ) {
                case 'answers: question_id':
                    $done = $ids ? $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE `question_id` IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->prefix . 'wordplus_poll_answers' ), $ids ) ) ) : 0;
                    break;
                case 'answers: attempt_id':
                    $done = $ids ? $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE `attempt_id` IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->prefix . 'wordplus_poll_answers' ), $ids ) ) ) : 0;
                    break;
                case 'attempts: id':
                    $done = $ids ? $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE `id` IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->prefix . 'wordplus_poll_attempts' ), $ids ) ) ) : 0;
                    break;
                case 'questions: id, set_id':
                    if ( ! is_scalar( $where['set_id'] ) ) {
                        self::refused( 'a delete from questions by a list of sets' );

                        return false;
                    }

                    $done = $ids ? $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE `set_id` = %d AND `id` IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->prefix . 'wordplus_poll_questions', (int) $where['set_id'] ), $ids ) ) ) : 0;
                    break;
                default:
                    self::refused( 'a delete from ' . $table . ' by ' . implode( ', ', $keys ) );

                    return false;
            }

            return false === $done ? false : (int) $done;
        }

        private function slots( $table, array $where )
        {
            $given = array();

            foreach ( $where as $key => $value ) {
                $key = preg_replace( '/^(\w+)\s*(<>|<=|>=|<|>)$/', '$1 $2', trim( (string) $key ) );

                $given[ null === $value ? $key . ' null' : $key ] = $value;
            }

            $keys = self::READS[ $table ] ?? array();
            $odd  = array_diff( array_keys( $given ), $keys );

            if ( $odd ) {
                return self::refused( 'a read of ' . $table . ' by ' . implode( ', ', $odd ) );
            }

            $args = array();
            $in   = array();

            foreach ( $keys as $key ) {
                $bits  = explode( ' ', $key );
                $int   = 'i' === self::COLUMNS[ $table ][ $bits[0] ];
                $on    = array_key_exists( $key, $given );
                $value = $on ? $given[ $key ] : ( $int ? 0 : '' );

                $args[] = $on ? 1 : 0;

                if ( 'null' === end( $bits ) ) {
                    continue;
                }

                if ( isset( $bits[1] ) ) {
                    if ( is_array( $value ) ) {
                        return self::refused( 'a read of ' . $table . ' by ' . $key . ' a list' );
                    }

                    $args[] = $int ? (int) $value : (string) $value;
                    continue;
                }

                $values = array_map( $int ? 'intval' : 'strval', array_values( (array) $value ) );

                if ( ! $values ) {
                    return null;
                }

                $args       = array_merge( $args, $values );
                $in[ $key ] = $values;
            }

            return array( $args, $in );
        }

        private function plain( $table, array $where )
        {
            $exact = array();

            foreach ( $where as $column => $value ) {
                if ( ! isset( self::COLUMNS[ $table ][ $column ] ) || is_array( $value ) ) {
                    return null;
                }

                $exact[ $column ] = null === $value ? null : ( 'i' === self::COLUMNS[ $table ][ $column ] ? (int) $value : (string) $value );
            }

            return $exact;
        }

        private static function formats( array $values )
        {
            return array_values( array_map( function ( $value ) {
                return is_int( $value ) ? '%d' : '%s';
            }, $values ) );
        }

        private static function refused( $what )
        {
            if ( function_exists( '_doing_it_wrong' ) ) {
                _doing_it_wrong( 'WordPlus_SDK_Poll_Sets_Table', esc_html( 'No query is written for ' . $what . '.' ), '' );
            }

            return new WP_Error( 'wordplus_quiz_unwritten', 'No query is written for ' . $what . '.' );
        }

        private function typed( $table, array $row )
        {
            $out = array();

            foreach ( self::COLUMNS[ $table ] as $column => $type ) {
                $value = array_key_exists( $column, $row ) ? $row[ $column ] : null;

                if ( null === $value ) {
                    $out[ $column ] = null;
                } elseif ( 'i' === $type ) {
                    $out[ $column ] = (int) $value;
                } elseif ( 'j' === $type ) {
                    $decoded        = json_decode( (string) $value, true );
                    $out[ $column ] = is_array( $decoded ) ? $decoded : null;
                } else {
                    $out[ $column ] = (string) $value;
                }
            }

            return $out;
        }

        private function stored( $table, array $fields )
        {
            $out = array();

            foreach ( $fields as $column => $value ) {
                if ( ! isset( self::COLUMNS[ $table ][ $column ] ) ) {
                    throw new InvalidArgumentException( 'Not a column of ' . esc_html( (string) $table ) . ': ' . esc_html( (string) $column ) );
                }

                $type = self::COLUMNS[ $table ][ $column ];

                if ( null === $value ) {
                    $out[ $column ] = null;
                } elseif ( 'j' === $type ) {
                    $out[ $column ] = (string) wp_json_encode( $value );
                } elseif ( 'i' === $type ) {
                    $out[ $column ] = is_bool( $value ) ? (int) $value : (int) $value;
                } else {
                    $out[ $column ] = (string) $value;
                }
            }

            return $out;
        }
    }
}
