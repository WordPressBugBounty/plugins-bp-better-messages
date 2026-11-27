<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Passages' ) ) {
    final class WordPlus_SDK_Knowledge_Passages
    {
        const MOST = 200;

        const READABLE = " AND LEFT(text, 5) <> 'wpe1.'";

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

            return "CREATE TABLE {$table} (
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
) {$charset};";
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
            $has   = (bool) $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", 'search' ) );

            if ( ! $has ) {
                $suppress = $wpdb->suppress_errors();
                $wpdb->query( "ALTER TABLE {$table} ADD FULLTEXT KEY search (title,text)" );
                $wpdb->suppress_errors( $suppress );
                $has = (bool) $wpdb->get_row( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", 'search' ) );
            }

            update_option( (string) $this->owner->arg( 'fulltext_option' ), $has ? '1' : '0', true );
        }

        public function has_fulltext()
        {
            $has    = '1' === get_option( (string) $this->owner->arg( 'fulltext_option' ) );
            $filter = (string) $this->owner->arg( 'fulltext_filter' );

            return (bool) ( '' !== $filter ? apply_filters( $filter, $has ) : $has );
        }

        public function drop( $where )
        {
            global $wpdb;

            $table = $this->table();
            if ( $this->owner->call( 'seal_engine', array(), false ) ) {
                $this->owner->call( 'unindex_passages', array( array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE {$where}" ) ) ) );
            }
            $wpdb->query( "DELETE FROM {$table} WHERE {$where}" );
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
            global $wpdb;

            $this->drop( $wpdb->prepare( 'source = %s AND source_id = %d', (string) $source, (int) $source_id ) );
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
            global $wpdb;

            $key = mb_substr( (string) $key, 0, 100 );
            $this->drop( $wpdb->prepare( 'source = %s AND source_id = %d AND source_key = %s', (string) $source, (int) $source_id, $key ) );
            $this->put( (string) $source, (int) $source_id, $key, (string) $title, (string) $url, false, WordPlus_SDK_Knowledge_Text::cut( $sections ) );
        }

        public function remove_key( $source, $key )
        {
            global $wpdb;

            $this->drop( $wpdb->prepare( 'source = %s AND source_key = %s', (string) $source, (string) $key ) );
        }

        public function remove_keyed( $source, $source_id, $key )
        {
            global $wpdb;

            $this->drop( $wpdb->prepare( 'source = %s AND source_id = %d AND source_key = %s', (string) $source, (int) $source_id, mb_substr( (string) $key, 0, 100 ) ) );
        }

        public function keys( $source, $source_id )
        {
            global $wpdb;

            $table = $this->table();

            return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT source_key FROM {$table} WHERE source = %s AND source_id = %d", (string) $source, (int) $source_id ) ) );
        }

        public function has_key( $source, $source_id, $key )
        {
            global $wpdb;

            $table = $this->table();

            return null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE source = %s AND source_key = %s AND source_id = %d LIMIT 1", (string) $source, mb_substr( (string) $key, 0, 100 ), (int) $source_id ) );
        }

        public function count( $source, $source_id )
        {
            global $wpdb;

            $table = $this->table();

            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE source = %s AND source_id = %d", (string) $source, (int) $source_id ) );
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

            $only = isset( $args['only'] ) ? (string) $args['only'] : '';
            if ( null !== $groups ) {
                $clauses = array();
                foreach ( $groups as $group ) {
                    $clauses[] = "FIND_IN_SET('" . (int) $group . "', bases) > 0";
                }
                $only .= ' AND (' . implode( ' OR ', $clauses ) . ')';
            }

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

        private function find( $db, array $words, $only, $match, $fulltext )
        {
            $table  = $this->table();
            $strong = $this->strong( $words );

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
                $rows  = $db->get_results( $db->prepare( "SELECT id, source, source_id, source_key, title, url, text, bases, MATCH(title, text) AGAINST (%s IN NATURAL LANGUAGE MODE) AS relevance FROM {$table} WHERE MATCH(title, text) AGAINST (%s IN BOOLEAN MODE){$only}" . self::READABLE . ' ORDER BY relevance DESC, id ASC LIMIT 200', implode( ' ', $strong ), $terms ), ARRAY_A );
            } else {
                $clauses = array();
                $values  = array();
                foreach ( empty( $strong ) ? $words : $strong as $word ) {
                    $like      = '%' . $db->esc_like( $word ) . '%';
                    $clauses[] = '(title LIKE %s OR text LIKE %s)';
                    $values[]  = $like;
                    $values[]  = $like;
                }
                $where = implode( 'all' === $match ? ' AND ' : ' OR ', $clauses );
                $rows  = $db->get_results( $db->prepare( "SELECT id, source, source_id, source_key, title, url, text, bases, 0 AS relevance FROM {$table} WHERE ({$where}){$only}" . self::READABLE . ' ORDER BY id ASC LIMIT 300', $values ), ARRAY_A );
            }

            $out = array();
            foreach ( (array) $rows as $row ) {
                $out[ (int) $row['id'] ] = $this->found( $row );
            }

            foreach ( $this->find_sealed( $db, empty( $strong ) ? $words : $strong, $only, $match ) as $id => $row ) {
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

        private function find_sealed( $db, array $words, $only, $match )
        {
            if ( ! class_exists( 'WordPlus_SDK_Encryption_Index' ) || ! $this->owner->call( 'seal_searching', array(), false ) ) {
                return array();
            }

            $ids = null;
            foreach ( $words as $word ) {
                $some = (array) $this->owner->call( 'find_passages', array( preg_match( '/' . WordPlus_SDK_Encryption_Index::SPACELESS . '/u', (string) $word ) ? (string) $word : mb_substr( (string) $word, 0, 5 ) ), array() );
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

            $table = $this->table();
            $out   = array();
            foreach ( array_chunk( $ids, 500 ) as $chunk ) {
                $rows = (array) $db->get_results( "SELECT id, source, source_id, source_key, title, url, text, bases, 0 AS relevance FROM {$table} WHERE id IN (" . implode( ',', $chunk ) . "){$only} AND LEFT(text, 5) = 'wpe1.' ORDER BY id ASC", ARRAY_A );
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
                $has  = '' !== $word && false !== strpos( $text, preg_match( '/^' . WordPlus_SDK_Encryption_Index::SPACELESS . '/u', $word ) ? $word : ' ' . $word );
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
            $text = WordPlus_SDK_Encryption_Index::canonical( $text );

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
