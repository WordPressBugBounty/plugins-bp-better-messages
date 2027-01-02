<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Passages' ) ) {
    final class WordPlus_SDK_Knowledge_Passages
    {
        const MOST = 200;

        const SPACELESS = '[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]';

        private $owner;

        public function __construct( WordPlus_SDK_Knowledge_Owner $owner )
        {
            $this->owner = $owner;
        }

        public function table()
        {
            return (string) $this->owner->arg( 'table' );
        }

        public function schema()
        {
            global $wpdb;

            $table   = $this->table();
            $charset = $wpdb->get_charset_collate();

            return $wpdb->prepare( "CREATE TABLE %i (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(60) NOT NULL DEFAULT '',
  source_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_key varchar(100) NOT NULL DEFAULT '',
  part smallint(5) unsigned NOT NULL DEFAULT 0,
  public tinyint(1) unsigned NOT NULL DEFAULT 0,
  title varchar(1500) NOT NULL DEFAULT '',
  url varchar(500) NOT NULL DEFAULT '',
  text text NOT NULL,
  bases varchar(190) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY source (source,source_id),
  KEY source_key (source,source_key),
  KEY public (public)
) ", $table ) . $charset . ';';
        }

        public function install()
        {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            dbDelta( $this->schema() );
            $this->make_fulltext();
        }

        public function make_fulltext()
        {
            global $wpdb;

            $table = $this->table();
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $has = (bool) $wpdb->get_row( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'search' ) );

            if ( ! $has ) {
                $suppress = $wpdb->suppress_errors();
                $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD FULLTEXT KEY search (title,text)', $table ) );
                $wpdb->suppress_errors( $suppress );
                $has = (bool) $wpdb->get_row( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'search' ) );
            }
            // phpcs:enable

            update_option( (string) $this->owner->arg( 'fulltext_option' ), $has ? '1' : '0', true );
        }

        public function has_fulltext()
        {
            $has    = '1' === get_option( (string) $this->owner->arg( 'fulltext_option' ) );
            $filter = (string) $this->owner->arg( 'fulltext_filter' );

            return (bool) ( '' !== $filter ? apply_filters( $filter, $has ) : $has );
        }

        public function drop( $which )
        {
            global $wpdb;

            if ( ! is_array( $which ) ) {
                return;
            }

            $sources = array_values( array_filter( array_map( 'strval', (array) ( isset( $which['sources'] ) ? $which['sources'] : array() ) ), 'strlen' ) );
            if ( empty( $sources ) ) {
                return;
            }

            $args = array_merge(
                array( $this->table() ),
                $sources,
                array(
                    array_key_exists( 'source_id', $which ) ? 1 : 0,
                    (int) ( isset( $which['source_id'] ) ? $which['source_id'] : 0 ),
                    array_key_exists( 'key', $which ) ? 1 : 0,
                    mb_substr( (string) ( isset( $which['key'] ) ? $which['key'] : '' ), 0, 100 ),
                    array_key_exists( 'before', $which ) ? 1 : 0,
                    (string) ( ! empty( $which['before'] ) ? $which['before'] : '0000-00-00 00:00:00' ),
                )
            );

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $this->owner->call( 'seal_engine', array(), false ) ) {
                $this->owner->call( 'unindex_passages', array( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE source IN (' . implode( ',', array_fill( 0, count( $sources ), '%s' ) ) . ') AND ( %d = 0 OR source_id = %d ) AND ( %d = 0 OR source_key = %s ) AND ( %d = 0 OR updated_at < %s )', $args ) ) ) ) );
            }
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE source IN (' . implode( ',', array_fill( 0, count( $sources ), '%s' ) ) . ') AND ( %d = 0 OR source_id = %d ) AND ( %d = 0 OR source_key = %s ) AND ( %d = 0 OR updated_at < %s )', $args ) );
            // phpcs:enable
        }

        private function put( $source, $source_id, $key, $title, $url, $public, array $passages )
        {
            global $wpdb;

            $now     = $this->owner->now();
            $groups  = (string) $this->owner->call( 'groups_of', array( $source, $source_id ), '' );
            $title   = mb_substr( (string) $title, 0, 255 );
            $context = (string) $this->owner->call( 'seal_context', array( $source, $source_id, $key ), '' );
            $put     = array();

            foreach ( array_slice( array_values( $passages ), 0, self::MOST ) as $part => $text ) {
                list( $stored_title, $stored_text ) = (array) $this->owner->call( 'seal_passage', array( $title, (string) $text, $context ), array( $title, (string) $text ) );

                $row = array(
                    'source'     => $source,
                    'source_id'  => $source_id,
                    'part'       => $part,
                    'public'     => $public ? 1 : 0,
                    'title'      => $stored_title,
                    'url'        => mb_substr( (string) $url, 0, 500 ),
                    'text'       => $stored_text,
                    'bases'      => $groups,
                    'updated_at' => $now,
                );
                if ( '' !== $key ) {
                    $row['source_key'] = $key;
                }

                $wpdb->insert( $this->table(), $row );
                $put[] = array(
                    'id'        => (int) $wpdb->insert_id,
                    'source_id' => $source_id,
                    'title'     => $title,
                    'text'      => (string) $text,
                );
            }

            $this->owner->call( 'index_passages', array( $put ) );
        }

        public function replace( $source, $source_id, $title, $url, $public, array $passages )
        {
            $this->remove( (string) $source, (int) $source_id );
            $this->put( (string) $source, (int) $source_id, '', (string) $title, (string) $url, (bool) $public, $passages );
        }

        public function remove( $source, $source_id )
        {
            $this->drop(
                array(
                    'sources'   => array( (string) $source ),
                    'source_id' => (int) $source_id,
                )
            );
        }

        public function put_document( $source, array $document )
        {
            $key = mb_substr( (string) ( isset( $document['key'] ) ? $document['key'] : '' ), 0, 100 );
            if ( '' === $key ) {
                return;
            }

            $this->remove_key( (string) $source, $key );

            $lines = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( isset( $document['text'] ) ? $document['text'] : '' ) ) ), 'strlen' ) );
            $this->put_keyed(
                mb_substr( (string) $source, 0, 60 ),
                0,
                $key,
                (string) ( isset( $document['title'] ) ? $document['title'] : '' ),
                (string) ( isset( $document['url'] ) ? $document['url'] : '' ),
                array(
                    array(
                        'heading' => '',
                        'lines'   => $lines,
                    ),
                )
            );
        }

        public function put_keyed( $source, $source_id, $key, $title, $url, array $sections )
        {
            $key = mb_substr( (string) $key, 0, 100 );
            $this->drop(
                array(
                    'sources'   => array( (string) $source ),
                    'source_id' => (int) $source_id,
                    'key'       => $key,
                )
            );
            $this->put( (string) $source, (int) $source_id, $key, (string) $title, (string) $url, false, WordPlus_SDK_Knowledge_Text::cut( $sections ) );
        }

        public function remove_key( $source, $key )
        {
            $this->drop(
                array(
                    'sources' => array( (string) $source ),
                    'key'     => (string) $key,
                )
            );
        }

        public function remove_keyed( $source, $source_id, $key )
        {
            $this->drop(
                array(
                    'sources'   => array( (string) $source ),
                    'source_id' => (int) $source_id,
                    'key'       => (string) $key,
                )
            );
        }

        public function keys( $source, $source_id )
        {
            global $wpdb;

            return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_key FROM %i WHERE source = %s AND source_id = %d', $this->table(), (string) $source, (int) $source_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        public function has_key( $source, $source_id, $key )
        {
            global $wpdb;

            return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source = %s AND source_key = %s AND source_id = %d LIMIT 1', $this->table(), (string) $source, mb_substr( (string) $key, 0, 100 ), (int) $source_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        public function count( $source, $source_id )
        {
            global $wpdb;

            return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s AND source_id = %d', $this->table(), (string) $source, (int) $source_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        public function search( $query, $limit = 5, array $args = array() )
        {
            global $wpdb;

            $db       = isset( $args['db'] ) ? $args['db'] : $wpdb;
            $match    = isset( $args['match'] ) ? (string) $args['match'] : 'auto';
            $groups   = array_key_exists( 'groups', $args ) && null !== $args['groups'] ? array_map( 'intval', (array) $args['groups'] ) : null;
            $fulltext = isset( $args['fulltext'] ) ? (bool) $args['fulltext'] : $this->has_fulltext();
            $limit    = max( 1, min( 50, (int) $limit ) );
            $words    = WordPlus_SDK_Knowledge_Text::words( (string) $query );

            if ( empty( $words ) || ( null !== $groups && empty( $groups ) ) ) {
                return array();
            }

            $only = isset( $args['only'] ) ? $args['only'] : array();
            if ( is_string( $only ) ) {
                $only = self::only_of_clause( $only );
            }
            if ( ! is_array( $only ) ) {
                return array();
            }
            $only = self::only( $only, $groups );

            $fulltext = $fulltext && ! preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', (string) $query );
            $found    = $this->find( $db, $words, $only, 'all', $fulltext );

            if ( 'auto' === $match && count( $words ) > 1 && count( $found ) < $limit ) {
                foreach ( $this->find( $db, $words, $only, 'any', $fulltext ) as $id => $row ) {
                    if ( ! isset( $found[ $id ] ) ) {
                        $row['tier']  = 1;
                        $found[ $id ] = $row;
                    }
                }
            }

            $counted = $this->strong( $words );
            $counted = empty( $counted ) ? $words : $counted;
            $phrase  = implode( ' ', $words );
            foreach ( $found as $id => $row ) {
                $found[ $id ]['score'] = $this->score( $row, $counted, $phrase );
            }

            uasort(
                $found,
                static function ( $a, $b ) {
                    if ( $a['tier'] !== $b['tier'] ) {
                        return $a['tier'] - $b['tier'];
                    }
                    if ( $a['score'] !== $b['score'] ) {
                        return $b['score'] < $a['score'] ? -1 : 1;
                    }
                    return $a['id'] - $b['id'];
                }
            );

            $out  = array();
            $from = array();
            foreach ( $found as $row ) {
                $key          = $row['source'] . ':' . $row['source_id'] . ':' . $row['key'];
                $from[ $key ] = ( isset( $from[ $key ] ) ? $from[ $key ] : 0 ) + 1;
                if ( $from[ $key ] > 2 ) {
                    continue;
                }
                $out[] = array(
                    'id'        => $row['id'],
                    'source'    => $row['source'],
                    'source_id' => $row['source_id'],
                    'title'     => $row['title'],
                    'url'       => $row['url'],
                    'text'      => $row['text'],
                    'bases'     => $row['bases'],
                    'score'     => round( $row['score'], 4 ),
                    'key'       => $row['key'],
                );
                if ( count( $out ) >= $limit ) {
                    break;
                }
            }

            return $out;
        }

        private function strong( array $words )
        {
            return array_values(
                array_filter(
                    $words,
                    static function ( $word ) {
                        return mb_strlen( $word ) >= 3 && ! in_array( $word, WordPlus_SDK_Knowledge_Text::STOPWORDS, true );
                    }
                )
            );
        }

        private static function only( array $only, $groups )
        {
            $sources = array_values( array_filter( array_map( 'strval', (array) ( isset( $only['sources'] ) ? $only['sources'] : array() ) ), 'strlen' ) );
            $items   = array();
            foreach ( (array) ( isset( $only['items'] ) ? $only['items'] : array() ) as $item ) {
                if ( is_array( $item ) && isset( $item[0], $item[1] ) && '' !== (string) $item[0] ) {
                    $items[] = (string) $item[0] . ':' . (int) $item[1];
                }
            }

            return array(
                'public'    => empty( $only['public'] ) ? 0 : 1,
                'by_source' => empty( $sources ) ? 0 : 1,
                'sources'   => empty( $sources ) ? array( '' ) : $sources,
                'linked'    => empty( $only['linked'] ) ? 0 : 1,
                'grouped'   => empty( $only['grouped'] ) ? 0 : 1,
                'by_bases'  => null === $groups ? 0 : 1,
                'bases'     => null === $groups ? '.*' : '(^|,)(' . implode( '|', array_map( 'intval', $groups ) ) . ')(,|$)',
                'by_items'  => array_key_exists( 'items', $only ) ? 1 : 0,
                'items'     => empty( $items ) ? array( '' ) : array_values( array_unique( $items ) ),
            );
        }

        private static function filters( array $only )
        {
            return array_merge( array( $only['public'], $only['by_source'] ), $only['sources'], array( $only['linked'], $only['grouped'], $only['by_bases'], $only['bases'], $only['by_items'] ), $only['items'] );
        }

        private static function only_of_clause( $clause )
        {
            $clause = trim( (string) $clause );
            if ( '' === $clause ) {
                return array();
            }

            $item = "\\(source = '([a-z0-9_-]+)' AND source_id = ([0-9]+)\\)";
            if ( ! preg_match( '/^AND \\(' . $item . '(?: OR ' . $item . ')*\\)$/', $clause ) ) {
                return null;
            }

            preg_match_all( '/' . $item . '/', $clause, $found, PREG_SET_ORDER );

            return array(
                'items' => array_map(
                    static function ( $match ) {
                        return array( $match[1], (int) $match[2] );
                    },
                    $found
                ),
            );
        }

        private function find( $wpdb, array $words, array $only, $match, $fulltext )
        {
            $strong = $this->strong( $words );

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $fulltext && ! empty( $strong ) ) {
                $terms = implode(
                    ' ',
                    array_map(
                        static function ( $word ) use ( $match ) {
                            return ( 'all' === $match ? '+' : '' ) . $word . '*';
                        },
                        $strong
                    )
                );
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, source_id, source_key, title, url, text, bases, MATCH(title, text) AGAINST (%s IN NATURAL LANGUAGE MODE) AS relevance FROM %i WHERE MATCH(title, text) AGAINST (%s IN BOOLEAN MODE) AND ( %d = 0 OR public = 1 ) AND ( %d = 0 OR source IN (" . implode( ',', array_fill( 0, count( $only['sources'] ), '%s' ) ) . ") ) AND ( %d = 0 OR url <> '' ) AND ( %d = 0 OR bases <> '' ) AND ( %d = 0 OR bases REGEXP %s ) AND ( %d = 0 OR CONCAT( source, ':', source_id ) IN (" . implode( ',', array_fill( 0, count( $only['items'] ), '%s' ) ) . ") ) AND LEFT(text, 5) <> 'wpe1.' ORDER BY relevance DESC, id ASC LIMIT 200", array_merge( array( implode( ' ', $strong ), $this->table(), $terms ), self::filters( $only ) ) ), ARRAY_A );
            } else {
                $slots = array();
                foreach ( array_slice( array_pad( empty( $strong ) ? $words : $strong, 12, null ), 0, 12 ) as $word ) {
                    $like = null === $word ? '' : '%' . $wpdb->esc_like( $word ) . '%';
                    array_push( $slots, null === $word ? 0 : 1, $like, $like );
                }
                $args = array_merge( array( $this->table() ), $slots, self::filters( $only ) );

                if ( 'all' === $match ) {
                    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, source_id, source_key, title, url, text, bases, 0 AS relevance FROM %i WHERE ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR title LIKE %s OR text LIKE %s ) AND ( %d = 0 OR public = 1 ) AND ( %d = 0 OR source IN (' . implode( ',', array_fill( 0, count( $only['sources'] ), '%s' ) ) . ") ) AND ( %d = 0 OR url <> '' ) AND ( %d = 0 OR bases <> '' ) AND ( %d = 0 OR bases REGEXP %s ) AND ( %d = 0 OR CONCAT( source, ':', source_id ) IN (" . implode( ',', array_fill( 0, count( $only['items'] ), '%s' ) ) . ") ) AND LEFT(text, 5) <> 'wpe1.' ORDER BY id ASC LIMIT 300", $args ), ARRAY_A );
                } else {
                    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, source_id, source_key, title, url, text, bases, 0 AS relevance FROM %i WHERE ( ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) OR ( %d = 1 AND ( title LIKE %s OR text LIKE %s ) ) ) AND ( %d = 0 OR public = 1 ) AND ( %d = 0 OR source IN (' . implode( ',', array_fill( 0, count( $only['sources'] ), '%s' ) ) . ") ) AND ( %d = 0 OR url <> '' ) AND ( %d = 0 OR bases <> '' ) AND ( %d = 0 OR bases REGEXP %s ) AND ( %d = 0 OR CONCAT( source, ':', source_id ) IN (" . implode( ',', array_fill( 0, count( $only['items'] ), '%s' ) ) . ") ) AND LEFT(text, 5) <> 'wpe1.' ORDER BY id ASC LIMIT 300", $args ), ARRAY_A );
                }
            }
            // phpcs:enable

            $out = array();
            foreach ( (array) $rows as $row ) {
                $out[ (int) $row['id'] ] = $this->found( $row );
            }

            foreach ( $this->find_sealed( $wpdb, empty( $strong ) ? $words : $strong, $only, $match ) as $id => $row ) {
                $out[ $id ] = $row;
            }

            return $out;
        }

        private function found( array $row )
        {
            return array(
                'id'        => (int) $row['id'],
                'source'    => (string) $row['source'],
                'source_id' => (int) $row['source_id'],
                'key'       => (string) $row['source_key'],
                'title'     => (string) $row['title'],
                'url'       => (string) $row['url'],
                'text'      => (string) $row['text'],
                'bases'     => (string) ( isset( $row['bases'] ) ? $row['bases'] : '' ),
                'relevance' => (float) $row['relevance'],
                'tier'      => 0,
            );
        }

        private function find_sealed( $wpdb, array $words, array $only, $match )
        {
            if ( ! $this->owner->call( 'seal_searching', array(), false ) ) {
                return array();
            }

            $ids = null;
            foreach ( $words as $word ) {
                $some = (array) $this->owner->call( 'find_passages', array( preg_match( '/' . self::SPACELESS . '/u', (string) $word ) ? (string) $word : mb_substr( (string) $word, 0, 5 ) ), array() );
                if ( 'all' === $match ) {
                    $ids = null === $ids ? $some : array_values( array_intersect( $ids, $some ) );
                    if ( empty( $ids ) ) {
                        return array();
                    }
                } else {
                    $ids = array_merge( (array) $ids, $some );
                }
            }

            $ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
            sort( $ids );

            $out = array();
            foreach ( array_chunk( $ids, 500 ) as $chunk ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, source_id, source_key, title, url, text, bases, 0 AS relevance FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') AND ( %d = 0 OR public = 1 ) AND ( %d = 0 OR source IN (' . implode( ',', array_fill( 0, count( $only['sources'] ), '%s' ) ) . ") ) AND ( %d = 0 OR url <> '' ) AND ( %d = 0 OR bases <> '' ) AND ( %d = 0 OR bases REGEXP %s ) AND ( %d = 0 OR CONCAT( source, ':', source_id ) IN (" . implode( ',', array_fill( 0, count( $only['items'] ), '%s' ) ) . ") ) AND LEFT(text, 5) = 'wpe1.' ORDER BY id ASC", array_merge( array( $this->table() ), $chunk, self::filters( $only ) ) ), ARRAY_A );
                foreach ( $rows as $row ) {
                    $row = (array) $this->owner->call( 'open_passage', array( $row ), $row );
                    if ( $this->holds( $row['title'] . "\n" . $row['text'], $words, $match ) ) {
                        $out[ (int) $row['id'] ] = $this->found( $row );
                    }
                    if ( count( $out ) >= 300 ) {
                        return $out;
                    }
                }
            }

            return $out;
        }

        private function holds( $text, array $words, $match )
        {
            $text = ' ' . $this->folded( (string) $text );

            foreach ( $words as $word ) {
                $word = $this->folded( (string) $word );
                $has  = '' !== $word && false !== strpos( $text, preg_match( '/^' . self::SPACELESS . '/u', $word ) ? $word : ' ' . $word );
                if ( 'all' === $match && ! $has ) {
                    return false;
                }
                if ( 'any' === $match && $has ) {
                    return true;
                }
            }

            return 'all' === $match;
        }

        private function folded( $text )
        {
            $text = (string) $text;
            $text = (string) preg_replace( '/<!--.*?-->/s', ' ', $text );
            $text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
            $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

            if ( class_exists( 'Normalizer' ) ) {
                $normal = Normalizer::normalize( $text, Normalizer::FORM_KC );
                $text   = false === $normal || null === $normal ? $text : $normal;
            }

            $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
            $text = trim( (string) preg_replace( '/[^\p{L}\p{N}\p{M}]+/u', ' ', $text ) );

            if ( class_exists( 'Normalizer' ) ) {
                $apart = Normalizer::normalize( $text, Normalizer::FORM_D );
                $text  = is_string( $apart ) ? (string) preg_replace( '/\p{Mn}+/u', '', $apart ) : $text;
            }

            return $text;
        }

        private function score( array $row, array $words, $phrase )
        {
            $title = mb_strtolower( $row['title'], 'UTF-8' );
            $text  = mb_strtolower( $row['text'], 'UTF-8' );
            $score = (float) $row['relevance'];

            foreach ( $words as $word ) {
                if ( preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $word, '/' ) . '/u', $title ) ) {
                    $score += 2;
                }
                $score += min( 5, substr_count( $text, $word ) ) * 0.2;
            }

            if ( count( $words ) > 1 && false !== mb_strpos( $title, $phrase ) ) {
                $score += 3;
            }

            return $score;
        }
    }
}
