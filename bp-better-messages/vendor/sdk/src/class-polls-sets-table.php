<?php
defined( 'ABSPATH' ) || exit;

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

        const OPERATORS = array( '<', '<=', '>', '>=', '<>' );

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
                "CREATE TABLE {$this->table( 'sets' )} (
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
) {$collate};",
                "CREATE TABLE {$this->table( 'questions' )} (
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
) {$collate};",
                "CREATE TABLE {$this->table( 'attempts' )} (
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
) {$collate};",
                "CREATE TABLE {$this->table( 'answers' )} (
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
) {$collate};",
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
                $wpdb->query( "DROP TABLE IF EXISTS {$this->table( $name )}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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

            $wpdb->query( is_wp_error( $result ) ? 'ROLLBACK' : 'COMMIT' );

            return $result;
        }

        public function rows( $table, array $where, $order = 'id', $limit = 0, $lock = false )
        {
            if ( ! $this->exists() ) {
                return array();
            }

            list( $sql, $values ) = $this->where( $table, $where );

            $query = 'SELECT * FROM ' . $this->table( $table ) . $sql . ' ORDER BY ' . $this->order( $table, $order );

            if ( $limit > 0 ) {
                $query   .= ' LIMIT %d';
                $values[] = (int) $limit;
            }

            if ( $lock ) {
                $query .= ' FOR UPDATE';
            }

            $rows = $this->read( $this->prepare( $query, $values ) );

            if ( is_wp_error( $rows ) ) {
                return $rows;
            }

            return array_map( function ( $row ) use ( $table ) {
                return $this->typed( $table, (array) $row );
            }, $rows );
        }

        public function count( $table, array $where )
        {
            if ( ! $this->exists() ) {
                return 0;
            }

            list( $sql, $values ) = $this->where( $table, $where );

            $rows = $this->read( $this->prepare( 'SELECT COUNT(*) AS n FROM ' . $this->table( $table ) . $sql, $values ) );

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

            $sets   = array();
            $values = array();

            foreach ( $this->stored( $table, $fields ) as $column => $value ) {
                if ( null === $value ) {
                    $sets[] = $column . ' = NULL';
                } else {
                    $sets[]   = $column . ' = ' . ( is_int( $value ) ? '%d' : '%s' );
                    $values[] = $value;
                }
            }

            if ( empty( $sets ) ) {
                return 0;
            }

            list( $sql, $more ) = $this->where( $table, $where );

            $done = $wpdb->query( $this->prepare( 'UPDATE ' . $this->table( $table ) . ' SET ' . implode( ', ', $sets ) . $sql, array_merge( $values, $more ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

            return false === $done ? false : (int) $done;
        }

        public function delete( $table, array $where )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return 0;
            }

            list( $sql, $values ) = $this->where( $table, $where );

            if ( '' === $sql ) {
                return false;
            }

            $done = $wpdb->query( $this->prepare( 'DELETE FROM ' . $this->table( $table ) . $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

            return false === $done ? false : (int) $done;
        }

        private function where( $table, array $where )
        {
            $columns = self::COLUMNS[ $table ];
            $parts   = array();
            $values  = array();

            foreach ( $where as $key => $value ) {
                $key      = trim( (string) $key );
                $operator = '=';

                if ( preg_match( '/^(\w+)\s*(<>|<=|>=|<|>)$/', $key, $m ) ) {
                    $key      = $m[1];
                    $operator = $m[2];
                }

                if ( ! isset( $columns[ $key ] ) ) {
                    throw new InvalidArgumentException( 'Not a column of ' . esc_html( (string) $table ) . ': ' . esc_html( (string) $key ) );
                }

                if ( null === $value ) {
                    $parts[] = $key . ( '<>' === $operator ? ' IS NOT NULL' : ' IS NULL' );
                } elseif ( is_array( $value ) ) {
                    $value = array_values( $value );

                    if ( empty( $value ) ) {
                        $parts[] = '<>' === $operator ? '1 = 1' : '1 = 0';
                        continue;
                    }

                    $parts[] = $key . ( '<>' === $operator ? ' NOT IN (' : ' IN (' ) . implode( ',', array_fill( 0, count( $value ), 'i' === $columns[ $key ] ? '%d' : '%s' ) ) . ')';
                    $values  = array_merge( $values, 'i' === $columns[ $key ] ? array_map( 'intval', $value ) : array_map( 'strval', $value ) );
                } else {
                    $parts[]  = $key . ' ' . $operator . ' ' . ( 'i' === $columns[ $key ] ? '%d' : '%s' );
                    $values[] = 'i' === $columns[ $key ] ? (int) $value : (string) $value;
                }
            }

            return array( empty( $parts ) ? '' : ' WHERE ' . implode( ' AND ', $parts ), $values );
        }

        private function order( $table, $order )
        {
            $out = array();

            foreach ( explode( ',', (string) $order ) as $part ) {
                $bits = preg_split( '/\s+/', trim( $part ) );

                if ( ! isset( self::COLUMNS[ $table ][ $bits[0] ] ) ) {
                    throw new InvalidArgumentException( 'Not a column of ' . esc_html( (string) $table ) . ': ' . esc_html( (string) $bits[0] ) );
                }

                $out[] = $bits[0] . ( isset( $bits[1] ) && 'DESC' === strtoupper( $bits[1] ) ? ' DESC' : '' );
            }

            return implode( ', ', $out );
        }

        private function prepare( $query, array $values )
        {
            global $wpdb;

            return empty( $values ) ? $query : $wpdb->prepare( $query, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }

        private function read( $sql )
        {
            global $wpdb;

            if ( method_exists( 'WordPlus_SDK', 'read' ) ) {
                $rows = WordPlus_SDK::read( $sql );
            } else {
                $rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $rows = '' !== (string) $wpdb->last_error ? new WP_Error( 'wordplus_read_failed', (string) $wpdb->last_error ) : (array) $rows;
            }

            return $rows;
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
