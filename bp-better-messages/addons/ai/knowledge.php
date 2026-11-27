<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Better_Messages_AI_Knowledge' ) ) {
    class Better_Messages_AI_Knowledge
    {
        const OWNER = 'better-messages';

        const OPTION = 'better_messages_ai_knowledge_sources';

        const INSTALLED = 'better_messages_ai_knowledge_installed';

        const SYNC = 'better_messages_ai_knowledge_sync';

        const DAILY = 'better_messages_ai_knowledge_daily';

        const MAX_SOURCES = 50;

        const READ_AT_ONCE = 2097152;

        const RESULTS = 5;

        const PASSAGE = 1500;

        private static $instance = null;

        private $owner = null;

        public static function instance()
        {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        public function __construct()
        {
            add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
            add_action( self::SYNC, array( $this, 'sync' ) );
            add_action( self::DAILY, array( $this, 'daily' ) );
        }

        public static function available()
        {
            return function_exists( 'wordplus_knowledge' ) && null !== wordplus_knowledge();
        }

        public static function table()
        {
            return preg_replace( '/bm_ai_failures$/', 'bm_ai_knowledge', bm_get_table( 'ai_failures' ) );
        }

        private function owner()
        {
            if ( null === $this->owner ) {
                $this->owner = wordplus_knowledge()->register( self::OWNER, array(
                    'table'            => self::table(),
                    'fulltext_option'  => 'better_messages_ai_knowledge_fulltext',
                    'fulltext_filter'  => 'better_messages_ai_knowledge_fulltext',
                    'files_folder'     => 'better-messages/ai-knowledge',
                    'website_state'    => 'better_messages_ai_knowledge_website_',
                    'sources_option'   => self::OPTION,
                    'max_pages_filter' => 'better_messages_ai_knowledge_website_max_pages',
                    'error_prefix'     => 'better_messages_ai_knowledge',
                    'sources'          => array( $this, 'stored' ),
                    'find_source'      => array( $this, 'find' ),
                    'present_source'   => array( $this, 'present' ),
                    'schedule'         => array( $this, 'schedule' ),
                ) );

                if ( '1' !== get_option( self::INSTALLED ) ) {
                    $this->owner->passages()->install();
                    update_option( self::INSTALLED, '1', false );
                }
            }

            return $this->owner;
        }

        public function stored()
        {
            $list = get_option( self::OPTION, array() );

            return is_array( $list ) ? array_values( $list ) : array();
        }

        private function save( array $list )
        {
            update_option( self::OPTION, array_values( $list ), false );

            $has_website = false;

            foreach ( $list as $source ) {
                $has_website = $has_website || 'website' === $source['kind'];
            }

            if ( $has_website && ! wp_next_scheduled( self::DAILY ) ) {
                wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::DAILY );
            } else if ( ! $has_website && wp_next_scheduled( self::DAILY ) ) {
                wp_clear_scheduled_hook( self::DAILY );
            }
        }

        public function find( $id )
        {
            foreach ( $this->stored() as $source ) {
                if ( (string) $id === (string) $source['id'] ) {
                    return $source;
                }
            }

            return null;
        }

        private function next_number()
        {
            $number = (int) get_option( 'better_messages_ai_knowledge_number', 0 ) + 1;

            update_option( 'better_messages_ai_knowledge_number', $number, false );

            return $number;
        }

        private function full()
        {
            return count( $this->stored() ) >= (int) apply_filters( 'better_messages_ai_knowledge_max_sources', self::MAX_SOURCES )
                ? new WP_Error( 'better_messages_ai_knowledge_full', _x( 'No more sources can be added. Remove one first', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), array( 'status' => 400 ) )
                : null;
        }

        public function add_file( array $upload )
        {
            if ( $full = $this->full() ) {
                return $full;
            }

            $stored = $this->owner()->files()->store( $upload );

            if ( is_wp_error( $stored ) ) {
                return $stored;
            }

            $number = $this->next_number();
            $source = array(
                'id'     => 'file-' . $number,
                'kind'   => 'file',
                'number' => $number,
                'name'   => (string) $stored['name'],
                'path'   => (string) $stored['path'],
                'mime'   => (string) $stored['mime'],
                'size'   => (int) $stored['size'],
                'pages'  => 0,
                'state'  => 'reading',
                'error'  => '',
            );

            $list   = $this->stored();
            $list[] = $source;
            $this->save( $list );

            if ( $source['size'] <= self::READ_AT_ONCE ) {
                $this->read_file( $source['id'] );
            } else {
                $this->schedule();
            }

            return $this->present( $this->find( $source['id'] ) );
        }

        public function read_file( $id )
        {
            $owner = $this->owner();
            $list  = $this->stored();

            foreach ( $list as $index => $source ) {
                if ( (string) $source['id'] !== (string) $id || 'file' !== $source['kind'] ) {
                    continue;
                }

                $text = $owner->files()->text( (string) $source['path'], (string) $source['mime'] );

                if ( is_wp_error( $text ) ) {
                    $list[ $index ]['state'] = 'failed';
                    $list[ $index ]['error'] = $text->get_error_message();
                    $owner->passages()->remove( 'file', (int) $source['number'] );
                } else {
                    $sections = array();

                    foreach ( preg_split( "/\f/", (string) $text['text'] ) as $page ) {
                        $sections[] = array(
                            'heading' => '',
                            'lines'   => array_values( array_filter( array_map( 'trim', explode( "\n", (string) $page ) ), 'strlen' ) ),
                        );
                    }

                    $owner->passages()->replace( 'file', (int) $source['number'], (string) $source['name'], '', false, WordPlus_SDK_Knowledge_Text::cut( $sections ) );

                    $list[ $index ]['state'] = 'ok';
                    $list[ $index ]['error'] = '';
                    $list[ $index ]['pages'] = (int) $text['pages'];
                }
            }

            $this->save( $list );
        }

        public function add_website( array $args )
        {
            if ( $full = $this->full() ) {
                return $full;
            }

            $websites = $this->owner()->websites();
            $settings = $websites->settings( $args );

            if ( is_wp_error( $settings ) ) {
                return $settings;
            }

            foreach ( $this->stored() as $kept ) {
                if ( 'website' === $kept['kind'] && (string) $kept['url'] === (string) $settings['url'] ) {
                    return new WP_Error( 'better_messages_ai_knowledge_same', _x( 'This address is a source already', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), array( 'status' => 400 ) );
                }
            }

            $number = $this->next_number();
            $source = $websites->source( $settings, $number );

            $list   = $this->stored();
            $list[] = $source;
            $this->save( $list );

            return $this->present( $source );
        }

        public function refresh( $id )
        {
            $source = $this->find( $id );

            if ( ! $source ) {
                return $this->missing();
            }

            if ( 'website' === $source['kind'] ) {
                return $this->owner()->websites()->refresh( (string) $source['id'] );
            }

            $this->read_file( $source['id'] );

            return $this->present( $this->find( $source['id'] ) );
        }

        public function remove( $id )
        {
            $source = $this->find( $id );

            if ( ! $source ) {
                return $this->missing();
            }

            $owner = $this->owner();

            if ( 'file' === $source['kind'] ) {
                $owner->files()->delete( (string) $source['path'] );
                $owner->passages()->remove( 'file', (int) $source['number'] );
            } else {
                $owner->websites()->forget( (int) $source['number'] );
            }

            $list = array();

            foreach ( $this->stored() as $kept ) {
                if ( (string) $kept['id'] !== (string) $id ) {
                    $list[] = $kept;
                }
            }

            $this->save( $list );

            return true;
        }

        private function missing()
        {
            return new WP_Error( 'better_messages_ai_knowledge_missing', _x( 'This source does not exist', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), array( 'status' => 404 ) );
        }

        public function schedule()
        {
            if ( ! wp_next_scheduled( self::SYNC ) ) {
                wp_schedule_single_event( time(), self::SYNC );
            }
        }

        public function sync()
        {
            if ( ! self::available() ) {
                return;
            }

            $more = false;
            $read = 0;

            foreach ( $this->stored() as $source ) {
                if ( 'file' !== $source['kind'] || 'reading' !== $source['state'] ) {
                    continue;
                }

                if ( ++$read > 2 ) {
                    $more = true;
                    break;
                }

                $this->read_file( $source['id'] );
            }

            $more = $this->owner()->websites()->read() || $more;

            if ( $more ) {
                wp_schedule_single_event( time() + 5, self::SYNC );
            }
        }

        public function daily()
        {
            if ( self::available() ) {
                $this->owner()->websites()->daily();
            }
        }

        public function present( $source )
        {
            $source = (array) $source;

            if ( 'website' === $source['kind'] ) {
                $shown = $this->owner()->websites()->present( $source );

                return array(
                    'id'     => (string) $source['id'],
                    'kind'   => 'website',
                    'title'  => (string) $shown['title'],
                    'detail' => str_replace( array( 'The assistant answers', 'the assistant answers' ), array( 'Bots answer', 'bots answer' ), (string) $shown['detail'] ),
                    'status' => (string) $shown['status'],
                    'done'   => $shown['done'],
                    'total'  => $shown['total'],
                    'url'    => (string) $source['url'],
                );
            }

            $state = (string) $source['state'];

            if ( 'failed' === $state ) {
                $detail = (string) $source['error'];
            } else if ( 'reading' === $state ) {
                $detail = _x( 'Waiting to be read', 'AI Chat Bots (WP Admin)', 'bp-better-messages' );
            } else {
                $passages = $this->owner()->passages()->count( 'file', (int) $source['number'] );
                $detail   = sprintf(
                    /* translators: 1: a file size, as 2 MB, 2: how many passages */
                    _nx( '%1$s, %2$d passage', '%1$s, %2$d passages', $passages, 'AI Chat Bots (WP Admin)', 'bp-better-messages' ),
                    size_format( (int) $source['size'] ),
                    $passages
                );
            }

            return array(
                'id'     => (string) $source['id'],
                'kind'   => 'file',
                'title'  => (string) $source['name'],
                'detail' => $detail,
                'status' => $state,
                'done'   => null,
                'total'  => null,
                'url'    => '',
            );
        }

        public function offered()
        {
            if ( ! self::available() ) {
                return array();
            }

            $offered = array();

            foreach ( $this->stored() as $source ) {
                $shown     = $this->present( $source );
                $offered[] = array( 'id' => $shown['id'], 'kind' => $shown['kind'], 'label' => $shown['title'] );
            }

            return $offered;
        }

        public function sanitize_ids( $given )
        {
            $ids   = array();
            $known = array();

            foreach ( $this->stored() as $source ) {
                $known[ (string) $source['id'] ] = true;
            }

            foreach ( is_array( $given ) ? $given : array() as $id ) {
                $id = (string) $id;

                if ( 1 === preg_match( '/^(file|website)-\d{1,9}$/', $id ) && isset( $known[ $id ] ) ) {
                    $ids[] = $id;
                }
            }

            return array_values( array_unique( $ids ) );
        }

        public function chosen( array $settings )
        {
            if ( ! self::available() ) {
                return array();
            }

            return $this->sanitize_ids( isset( $settings['knowledgeSources'] ) ? $settings['knowledgeSources'] : array() );
        }

        public function search( $query, array $ids )
        {
            global $wpdb;

            $found = array( 'text' => '', 'sources' => array(), 'passages' => array() );
            $query = trim( wp_strip_all_tags( (string) $query ) );
            $ids   = $this->sanitize_ids( $ids );

            if ( '' === $query || empty( $ids ) || ! self::available() ) {
                return $found;
            }

            $clauses = array();

            foreach ( $ids as $id ) {
                list( $kind, $number ) = explode( '-', $id, 2 );

                $clauses[] = $wpdb->prepare( '(source = %s AND source_id = %d)', $kind, (int) $number );
            }

            $limit    = max( 1, min( 10, (int) apply_filters( 'better_messages_ai_knowledge_results', self::RESULTS, $query, $ids ) ) );
            $passages = $this->owner()->passages()->search( mb_substr( $query, 0, 200 ), $limit, array( 'only' => ' AND (' . implode( ' OR ', $clauses ) . ')' ) );
            $pieces   = array();

            foreach ( $passages as $passage ) {
                $title = wp_strip_all_tags( (string) $passage['title'] );
                $url   = (string) $passage['url'];
                $text  = trim( wp_strip_all_tags( (string) $passage['text'] ) );

                if ( mb_strlen( $text ) > self::PASSAGE ) {
                    $text = mb_substr( $text, 0, self::PASSAGE ) . ' …';
                }

                $pieces[] = 'Title: ' . $title . ( '' !== $url ? "\nAddress: " . $url : "\nFrom a file of the website's owner, which has no address to link." ) . "\n" . $text;

                $found['passages'][] = array( 'label' => $title, 'url' => $url, 'text' => $text );

                if ( '' !== $url ) {
                    $found['sources'][] = array( 'label' => $title, 'url' => $url );
                }
            }

            $found['text'] = implode( "\n\n", $pieces );

            return $found;
        }

        public function state()
        {
            if ( ! self::available() ) {
                return array( 'available' => false, 'sources' => array(), 'kinds' => array(), 'maxSize' => 0 );
            }

            $owner = $this->owner();

            return array(
                'available' => true,
                'sources'   => array_map( array( $this, 'present' ), $this->stored() ),
                'kinds'     => WordPlus_SDK_Knowledge_Files::KINDS,
                'maxSize'   => WordPlus_SDK_Knowledge_Files::MAX,
                'reading'   => (bool) wp_next_scheduled( self::SYNC ),
            );
        }

        public function forget_all()
        {
            if ( ! self::available() ) {
                return;
            }

            foreach ( $this->stored() as $source ) {
                $this->remove( $source['id'] );
            }
        }

        public function rest_api_init()
        {
            $admin = array( Better_Messages()->ai, 'user_is_admin' );
            $base  = 'better-messages/v1/admin/ai';

            register_rest_route( $base, '/knowledge', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'rest_state' ),
                'permission_callback' => $admin,
            ) );

            register_rest_route( $base, '/knowledge/file', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_add_file' ),
                'permission_callback' => $admin,
            ) );

            register_rest_route( $base, '/knowledge/website', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_add_website' ),
                'permission_callback' => $admin,
            ) );

            register_rest_route( $base, '/knowledge/website/detect', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_detect' ),
                'permission_callback' => $admin,
            ) );

            register_rest_route( $base, '/knowledge/(?P<source>(?:file|website)-\d+)', array(
                'methods'             => 'DELETE',
                'callback'            => array( $this, 'rest_remove' ),
                'permission_callback' => $admin,
            ) );

            register_rest_route( $base, '/knowledge/(?P<source>(?:file|website)-\d+)/refresh', array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'rest_refresh' ),
                'permission_callback' => $admin,
            ) );
        }

        private function unavailable()
        {
            return new WP_Error( 'better_messages_ai_knowledge_unavailable', _x( 'Files and websites are not available on this site', 'AI Chat Bots (WP Admin)', 'bp-better-messages' ), array( 'status' => 400 ) );
        }

        private function answer( $result )
        {
            return is_wp_error( $result ) ? $result : $this->state();
        }

        public function rest_state( WP_REST_Request $request )
        {
            return $this->state();
        }

        public function rest_add_file( WP_REST_Request $request )
        {
            if ( ! self::available() ) {
                return $this->unavailable();
            }

            $files = $request->get_file_params();

            return $this->answer( $this->add_file( isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array() ) );
        }

        private function website_args( WP_REST_Request $request )
        {
            return array(
                'url'      => (string) $request->get_param( 'url' ),
                'include'  => $request->get_param( 'include' ),
                'skip'     => $request->get_param( 'skip' ),
                'optional' => ! empty( $request->get_param( 'optional' ) ),
            );
        }

        public function rest_add_website( WP_REST_Request $request )
        {
            if ( ! self::available() ) {
                return $this->unavailable();
            }

            return $this->answer( $this->add_website( $this->website_args( $request ) ) );
        }

        public function rest_detect( WP_REST_Request $request )
        {
            if ( ! self::available() ) {
                return $this->unavailable();
            }

            return $this->owner()->websites()->detect( $this->website_args( $request ) );
        }

        public function rest_remove( WP_REST_Request $request )
        {
            if ( ! self::available() ) {
                return $this->unavailable();
            }

            return $this->answer( $this->remove( (string) $request->get_param( 'source' ) ) );
        }

        public function rest_refresh( WP_REST_Request $request )
        {
            if ( ! self::available() ) {
                return $this->unavailable();
            }

            return $this->answer( $this->refresh( (string) $request->get_param( 'source' ) ) );
        }
    }
}
