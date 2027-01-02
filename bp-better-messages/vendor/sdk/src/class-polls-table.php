<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Polls_Table' ) ) {
    final class WordPlus_SDK_Polls_Table implements WordPlus_SDK_Polls_Store
    {
        const SCHEMA = 3;

        const SCHEMA_OPTION = 'wordplus_polls_db';

        const COLUMNS = 1;

        const COLUMNS_OPTION = 'wordplus_polls_columns';

        const CHUNK = 500;

        public function __construct()
        {
            global $wpdb;

            WordPlus_SDK::name_table( 'wordplus_polls', $wpdb->prefix . 'wordplus_polls' );
            WordPlus_SDK::name_table( 'wordplus_poll_votes', $wpdb->prefix . 'wordplus_poll_votes' );
        }

        private function exists()
        {
            return (int) get_option( self::SCHEMA_OPTION, 0 ) >= 1;
        }

        public function install()
        {
            global $wpdb;

            $version = (int) get_option( self::SCHEMA_OPTION, 0 );

            if ( $version >= self::SCHEMA && (int) get_option( self::COLUMNS_OPTION, 0 ) >= self::COLUMNS ) {
                return true;
            }

            if ( ! function_exists( 'dbDelta' ) ) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }

            $polls   = $wpdb->wordplus_polls;
            $votes   = $wpdb->wordplus_poll_votes;
            $collate = $wpdb->get_charset_collate();

            dbDelta( $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  context varchar(64) NOT NULL,
  object_id bigint(20) unsigned NOT NULL,
  scope_id bigint(20) unsigned NOT NULL DEFAULT 0,
  creator_id bigint(20) NOT NULL,
  question text NOT NULL,
  options longtext NOT NULL,
  multiple tinyint(1) NOT NULL DEFAULT 0,
  anonymous tinyint(1) NOT NULL DEFAULT 1,
  add_options tinyint(1) NOT NULL DEFAULT 0,
  hide_results tinyint(1) NOT NULL DEFAULT 0,
  max_picks tinyint(3) unsigned NULL,
  quiz_answer tinyint(3) unsigned NULL,
  explanation text NULL,
  closes_at bigint(20) NULL,
  closed_at bigint(20) NULL,
  closed_by bigint(20) NULL,
  results longtext NULL,
  created_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY context_object (context,object_id),
  KEY context_scope (context,scope_id),
  KEY open_deadline (closed_at,closes_at)
) ", $polls ) . $collate . ';' );

            dbDelta( $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  poll_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) NOT NULL,
  option_id tinyint(3) unsigned NOT NULL,
  created_at bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY vote (poll_id,user_id,option_id),
  KEY option_voters (poll_id,option_id,created_at),
  KEY user_id (user_id)
) ", $votes ) . $collate . ';' );

            foreach ( array( $polls, $votes ) as $table ) {
                if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                    return false;
                }
            }

            if ( 'max_picks' !== $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM %i LIKE %s", $wpdb->wordplus_polls, 'max_picks' ) ) ) {
                return false;
            }

            update_option( self::COLUMNS_OPTION, self::COLUMNS, false );

            if ( 2 === $version ) {
                require_once __DIR__ . '/class-polls-sets-table.php';

                $sets = new WordPlus_SDK_Poll_Sets_Table();

                return $sets->make();
            }

            if ( $version < self::SCHEMA ) {
                update_option( self::SCHEMA_OPTION, self::SCHEMA, false );
            }

            return true;
        }

        public function uninstall()
        {
            global $wpdb;

            $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->wordplus_poll_votes ) );
            $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->wordplus_polls ) );
            delete_option( self::SCHEMA_OPTION );
            delete_option( self::COLUMNS_OPTION );
        }

        public function insert( array $poll )
        {
            global $wpdb;

            if ( ! $this->install() ) {
                return 0;
            }

            $row = array(
                'context'     => (string) $poll['context'],
                'object_id'   => (int) $poll['object_id'],
                'scope_id'    => (int) $poll['scope_id'],
                'creator_id'  => (int) $poll['creator_id'],
                'question'    => (string) $poll['question'],
                'options'     => wp_json_encode( array_values( $poll['options'] ) ),
                'multiple'    => $poll['multiple'] ? 1 : 0,
                'anonymous'    => $poll['anonymous'] ? 1 : 0,
                'add_options'  => empty( $poll['addOptions'] ) ? 0 : 1,
                'hide_results' => empty( $poll['hideResults'] ) ? 0 : 1,
                'max_picks'    => empty( $poll['maxPicks'] ) ? null : (int) $poll['maxPicks'],
                'quiz_answer'  => empty( $poll['quiz'] ) ? null : (int) $poll['quiz']['answer'],
                'explanation' => empty( $poll['quiz'] ) ? null : (string) $poll['quiz']['explanation'],
                'closes_at'   => null === $poll['closesAt'] ? null : (int) $poll['closesAt'],
                'results'     => wp_json_encode( $poll['results'] ),
                'created_at'  => (int) $poll['created_at'],
            );

            $row = array_filter( $row, function ( $value ) {
                return null !== $value;
            } );

            $formats = array();

            foreach ( array_keys( $row ) as $column ) {
                $formats[] = in_array( $column, array( 'context', 'question', 'options', 'explanation', 'results' ), true ) ? '%s' : '%d';
            }

            return false === $wpdb->insert( $wpdb->wordplus_polls, $row, $formats ) ? 0 : (int) $wpdb->insert_id;
        }

        public function find( $context, $object_id )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return null;
            }

            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE context = %s AND object_id = %d", $wpdb->wordplus_polls, (string) $context, (int) $object_id ), ARRAY_A );

            return is_array( $row ) ? self::poll( $row ) : null;
        }

        public function find_many( $context, array $object_ids, $user_id = null )
        {
            global $wpdb;

            $object_ids = array_values( array_unique( array_map( 'intval', $object_ids ) ) );

            if ( empty( $object_ids ) || ! $this->exists() ) {
                return array();
            }

            if ( null === $user_id ) {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.* FROM %i p WHERE p.context = %s AND p.object_id IN (" . implode( ',', array_fill( 0, count( $object_ids ), '%d' ) ) . ')',
                    array_merge( array( $wpdb->wordplus_polls, (string) $context ), $object_ids )
                ), ARRAY_A );
            } else {
                $rows = $wpdb->get_results( $wpdb->prepare(
                    "SELECT p.*, ( SELECT GROUP_CONCAT( v.option_id ) FROM %i v WHERE v.poll_id = p.id AND v.user_id = %d ) AS picks FROM %i p WHERE p.context = %s AND p.object_id IN (" . implode( ',', array_fill( 0, count( $object_ids ), '%d' ) ) . ')',
                    array_merge( array( $wpdb->wordplus_poll_votes, (int) $user_id, $wpdb->wordplus_polls, (string) $context ), $object_ids )
                ), ARRAY_A );
            }

            $polls = array();

            foreach ( (array) $rows as $row ) {
                $poll = self::poll( $row );

                if ( null !== $user_id ) {
                    $picks = isset( $row['picks'] ) && '' !== (string) $row['picks'] ? array_map( 'intval', explode( ',', (string) $row['picks'] ) ) : array();
                    sort( $picks );
                    $poll['picks'] = $picks;
                }

                $polls[] = $poll;
            }

            return $polls;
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

        public function lock( $poll_id )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return null;
            }

            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d FOR UPDATE", $wpdb->wordplus_polls, (int) $poll_id ), ARRAY_A );

            return is_array( $row ) ? self::poll( $row ) : null;
        }

        public function picks( $poll_id, $user_id )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            $picks = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_id FROM %i WHERE poll_id = %d AND user_id = %d", $wpdb->wordplus_poll_votes, (int) $poll_id, (int) $user_id ) ) );
            sort( $picks );

            return $picks;
        }

        public function replace( $poll_id, $user_id, array $option_ids, $now )
        {
            global $wpdb;

            $wpdb->delete( $wpdb->wordplus_poll_votes, array( 'poll_id' => (int) $poll_id, 'user_id' => (int) $user_id ), array( '%d', '%d' ) );

            foreach ( $option_ids as $option_id ) {
                $wpdb->insert( $wpdb->wordplus_poll_votes, array(
                    'poll_id'    => (int) $poll_id,
                    'user_id'    => (int) $user_id,
                    'option_id'  => (int) $option_id,
                    'created_at' => (int) $now,
                ), array( '%d', '%d', '%d', '%d' ) );
            }
        }

        public function results( array $poll )
        {
            global $wpdb;

            $counts = array();

            foreach ( $poll['options'] as $option ) {
                $counts[ (int) $option['id'] ] = 0;
            }

            if ( ! $this->exists() ) {
                return empty( $poll['anonymous'] )
                    ? array( 'counts' => $counts, 'voters' => 0, 'recent' => array_fill_keys( array_keys( $counts ), array() ) )
                    : array( 'counts' => $counts, 'voters' => 0 );
            }

            $known = array_keys( $counts );
            $rows  = $wpdb->get_results( $wpdb->prepare(
                "SELECT option_id, COUNT(*) AS picks FROM %i WHERE poll_id = %d AND option_id IN (" . implode( ',', array_fill( 0, count( $known ), '%d' ) ) . ') GROUP BY option_id',
                array_merge( array( $wpdb->wordplus_poll_votes, (int) $poll['id'] ), $known )
            ), ARRAY_A );

            foreach ( (array) $rows as $row ) {
                $counts[ (int) $row['option_id'] ] = (int) $row['picks'];
            }

            $voters = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT user_id) FROM %i WHERE poll_id = %d AND option_id IN (" . implode( ',', array_fill( 0, count( $known ), '%d' ) ) . ')',
                array_merge( array( $wpdb->wordplus_poll_votes, (int) $poll['id'] ), $known )
            ) );

            if ( ! empty( $poll['anonymous'] ) ) {
                return array( 'counts' => $counts, 'voters' => $voters );
            }

            $recent = array();

            foreach ( $known as $option_id ) {
                $recent[ $option_id ] = $counts[ $option_id ] > 0 ? $this->voters( (int) $poll['id'], $option_id, 0, WordPlus_SDK_Polls::RECENT ) : array();
            }

            return array( 'counts' => $counts, 'voters' => $voters, 'recent' => $recent );
        }

        public function update( $poll_id, array $fields )
        {
            global $wpdb;

            $row     = array();
            $formats = array();

            foreach ( array( 'results', 'options', 'closed_at', 'closed_by' ) as $column ) {
                if ( ! array_key_exists( $column, $fields ) ) {
                    continue;
                }

                if ( null === $fields[ $column ] ) {
                    $row[ $column ] = null;
                    $formats[]      = '%s';
                } elseif ( 'results' === $column || 'options' === $column ) {
                    $row[ $column ] = wp_json_encode( 'options' === $column ? array_values( $fields[ $column ] ) : $fields[ $column ] );
                    $formats[]      = '%s';
                } else {
                    $row[ $column ] = (int) $fields[ $column ];
                    $formats[]      = '%d';
                }
            }

            if ( empty( $row ) ) {
                return true;
            }

            return false !== $wpdb->update( $wpdb->wordplus_polls, $row, array( 'id' => (int) $poll_id ), $formats, array( '%d' ) );
        }

        public function redefine( $poll_id, array $definition, array $results )
        {
            global $wpdb;

            $quiz = empty( $definition['quiz'] ) ? null : $definition['quiz'];

            $row = array(
                'question'     => (string) $definition['question'],
                'options'      => wp_json_encode( array_values( $definition['options'] ) ),
                'multiple'     => $definition['multiple'] ? 1 : 0,
                'anonymous'    => $definition['anonymous'] ? 1 : 0,
                'results'      => wp_json_encode( $results ),
                'closed_at'    => null,
                'closed_by'    => null,
                'quiz_answer'  => null === $quiz ? null : (int) $quiz['answer'],
                'explanation'  => null === $quiz ? null : (string) $quiz['explanation'],
                'closes_at'    => null === $definition['closesAt'] ? null : (int) $definition['closesAt'],
                'add_options'  => empty( $definition['addOptions'] ) ? 0 : 1,
                'hide_results' => empty( $definition['hideResults'] ) ? 0 : 1,
                'max_picks'    => empty( $definition['maxPicks'] ) ? null : (int) $definition['maxPicks'],
            );

            return false !== $wpdb->update( $wpdb->wordplus_polls, $row, array( 'id' => (int) $poll_id ), array( '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%d' ), array( '%d' ) );
        }

        public function voters( $poll_id, $option_id, $offset, $limit )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT user_id FROM %i WHERE poll_id = %d AND option_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $wpdb->wordplus_poll_votes, (int) $poll_id,
                (int) $option_id,
                max( 1, (int) $limit ),
                max( 0, (int) $offset )
            ) ) );
        }

        public function due( $context, $now, $limit )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM %i WHERE closed_at IS NULL AND closes_at IS NOT NULL AND closes_at <= %d AND context = %s ORDER BY closes_at LIMIT %d",
                $wpdb->wordplus_polls, (int) $now,
                (string) $context,
                max( 1, (int) $limit )
            ), ARRAY_A );

            return array_map( array( __CLASS__, 'poll' ), (array) $rows );
        }

        public function remove( $context, array $object_ids )
        {
            global $wpdb;

            $removed = 0;

            if ( ! $this->exists() ) {
                return $removed;
            }

            foreach ( array_chunk( array_values( array_unique( array_map( 'intval', $object_ids ) ) ), self::CHUNK ) as $chunk ) {
                $ids      = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE context = %s AND object_id IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', array_merge( array( $wpdb->wordplus_polls, (string) $context ), $chunk ) ) ) );
                $removed += $this->remove_ids( $ids );
            }

            return $removed;
        }

        public function remove_scope( $context, $scope_id )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return 0;
            }

            $ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE context = %s AND scope_id = %d", $wpdb->wordplus_polls, (string) $context, (int) $scope_id ) ) );

            $removed = 0;

            foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
                $removed += $this->remove_ids( $chunk );
            }

            return $removed;
        }

        private function remove_ids( array $ids )
        {
            global $wpdb;

            if ( empty( $ids ) ) {
                return 0;
            }

            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE poll_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->wordplus_poll_votes ), $ids ) ) );

            return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->wordplus_polls ), $ids ) ) );
        }

        public function voted( $user_id )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT poll_id FROM %i WHERE user_id = %d", $wpdb->wordplus_poll_votes, (int) $user_id ) ) );
        }

        public function user_votes( $user_id, $context, $offset, $limit )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            $limit  = max( 1, (int) $limit );
            $offset = max( 0, (int) $offset );

            if ( null === $context ) {
                $voted = $wpdb->get_results( $wpdb->prepare(
                    "SELECT v.poll_id, GROUP_CONCAT( v.option_id ) AS picks, MAX( v.created_at ) AS voted_at FROM %i v WHERE v.user_id = %d GROUP BY v.poll_id ORDER BY voted_at DESC, v.poll_id DESC LIMIT %d OFFSET %d",
                    $wpdb->wordplus_poll_votes, (int) $user_id,
                    $limit,
                    $offset
                ), ARRAY_A );
            } else {
                $voted = $wpdb->get_results( $wpdb->prepare(
                    "SELECT v.poll_id, GROUP_CONCAT( v.option_id ) AS picks, MAX( v.created_at ) AS voted_at FROM %i v INNER JOIN %i p ON p.id = v.poll_id WHERE v.user_id = %d AND p.context = %s GROUP BY v.poll_id ORDER BY voted_at DESC, v.poll_id DESC LIMIT %d OFFSET %d",
                    $wpdb->wordplus_poll_votes, $wpdb->wordplus_polls, (int) $user_id,
                    (string) $context,
                    $limit,
                    $offset
                ), ARRAY_A );
            }

            if ( empty( $voted ) ) {
                return array();
            }

            $ids   = array_map( 'intval', array_column( $voted, 'poll_id' ) );
            $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $wpdb->wordplus_polls ), $ids ) ), ARRAY_A );
            $polls = array();

            foreach ( (array) $rows as $row ) {
                $polls[ (int) $row['id'] ] = self::poll( $row );
            }

            $votes = array();

            foreach ( $voted as $vote ) {
                if ( ! isset( $polls[ (int) $vote['poll_id'] ] ) ) {
                    continue;
                }

                $picks = array_map( 'intval', explode( ',', (string) $vote['picks'] ) );
                sort( $picks );

                $votes[] = array( 'poll' => $polls[ (int) $vote['poll_id'] ], 'options' => $picks, 'at' => (int) $vote['voted_at'] );
            }

            return $votes;
        }

        public static function poll( array $row )
        {
            $options = json_decode( (string) $row['options'], true );
            $results = null === $row['results'] ? null : json_decode( (string) $row['results'], true );

            $poll = array(
                'id'         => (int) $row['id'],
                'context'    => (string) $row['context'],
                'object_id'  => (int) $row['object_id'],
                'scope_id'   => (int) $row['scope_id'],
                'creator_id' => (int) $row['creator_id'],
                'created_at' => (int) $row['created_at'],
                'closed_by'  => null === $row['closed_by'] ? null : (int) $row['closed_by'],
                'question'   => (string) $row['question'],
                'options'    => is_array( $options ) ? $options : array(),
                'multiple'   => (bool) (int) $row['multiple'],
                'anonymous'  => (bool) (int) $row['anonymous'],
                'quiz'       => null === $row['quiz_answer'] ? null : array( 'answer' => (int) $row['quiz_answer'], 'explanation' => (string) $row['explanation'] ),
                'closesAt'   => null === $row['closes_at'] ? null : (int) $row['closes_at'],
                'closedAt'   => null === $row['closed_at'] ? null : (int) $row['closed_at'],
                'addOptions'  => ! empty( $row['add_options'] ),
                'hideResults' => ! empty( $row['hide_results'] ),
                'results'    => is_array( $results ) ? $results : null,
            );

            if ( ! empty( $row['max_picks'] ) ) {
                $poll['maxPicks'] = (int) $row['max_picks'];
            }

            return $poll;
        }
    }
}
