<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Knowledge_Owner' ) ) {
    final class WordPlus_SDK_Knowledge_Owner
    {
        private $id;

        private $args;

        private $passages = null;

        private $files = null;

        private $websites = null;

        public function __construct( $id, array $args )
        {
            $this->id   = (string) $id;
            $this->args = $args + self::defaults( $this->id );
        }

        public static function defaults( $id = '' )
        {
            global $wpdb;

            $name = str_replace( '-', '_', sanitize_key( (string) $id ) );

            return array(
                'table'             => $wpdb->prefix . 'wordplus_knowledge_' . $name,
                'fulltext_option'   => 'wordplus_knowledge_fulltext_' . $name,
                'fulltext_filter'   => '',
                'files_folder'      => 'wordplus/knowledge/' . sanitize_key( (string) $id ),
                'website_state'     => 'wordplus_knowledge_website_' . $name . '_',
                'sources_option'    => '',
                'daily_hook'        => '',
                'link_hosts_filter' => '',
                'max_pages_filter'  => '',
                'error_prefix'      => 'wordplus_knowledge',
                'now'               => null,
                'groups_of'         => null,
                'sources'           => null,
                'find_source'       => null,
                'present_source'    => null,
                'schedule'          => null,
                'seal_context'      => null,
                'seal_passage'      => null,
                'open_passage'      => null,
                'index_passages'    => null,
                'unindex_passages'  => null,
                'seal_engine'       => null,
                'seal_searching'    => null,
                'find_passages'     => null,
            );
        }

        public function id()
        {
            return $this->id;
        }

        public function arg( $name )
        {
            return isset( $this->args[ $name ] ) ? $this->args[ $name ] : null;
        }

        public function has( $name )
        {
            return isset( $this->args[ $name ] ) && is_callable( $this->args[ $name ] );
        }

        public function call( $name, array $args = array(), $default = null )
        {
            return $this->has( $name ) ? call_user_func_array( $this->args[ $name ], $args ) : $default;
        }

        public function code( $name )
        {
            return (string) $this->arg( 'error_prefix' ) . '_' . $name;
        }

        public function now()
        {
            return (string) $this->call( 'now', array(), gmdate( 'Y-m-d H:i:s' ) );
        }

        public function passages()
        {
            if ( null === $this->passages ) {
                $this->passages = new WordPlus_SDK_Knowledge_Passages( $this );
            }

            return $this->passages;
        }

        public function files()
        {
            if ( null === $this->files ) {
                $this->files = new WordPlus_SDK_Knowledge_Files( $this );
            }

            return $this->files;
        }

        public function websites()
        {
            if ( null === $this->websites ) {
                $this->websites = new WordPlus_SDK_Knowledge_Websites( $this );
            }

            return $this->websites;
        }
    }
}
