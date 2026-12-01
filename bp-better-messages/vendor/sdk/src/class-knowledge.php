<?php
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/knowledge/class-knowledge-text.php';
require_once __DIR__ . '/knowledge/class-knowledge-owner.php';
require_once __DIR__ . '/knowledge/class-knowledge-passages.php';
require_once __DIR__ . '/knowledge/class-knowledge-files.php';
require_once __DIR__ . '/knowledge/class-knowledge-websites.php';

if ( ! class_exists( 'WordPlus_SDK_Knowledge' ) ) {
    final class WordPlus_SDK_Knowledge
    {
        const API = 2;

        const INIT = 'wordplus_knowledge_init';

        private $sdk;

        private $owners = array();

        private $asked = false;

        public function __construct( WordPlus_SDK $sdk )
        {
            $this->sdk = $sdk;
        }

        public function api()
        {
            return self::API;
        }

        public function register( $owner, array $args = array() )
        {
            $owner = sanitize_key( (string) $owner );
            if ( '' === $owner ) {
                return null;
            }

            $this->owners[ $owner ] = new WordPlus_SDK_Knowledge_Owner( $owner, $args );

            return $this->owners[ $owner ];
        }

        public function owner( $owner )
        {
            $owner = sanitize_key( (string) $owner );

            if ( ! isset( $this->owners[ $owner ] ) && ! $this->asked ) {
                $this->asked = true;
                do_action( self::INIT, $this );
            }

            return isset( $this->owners[ $owner ] ) ? $this->owners[ $owner ] : null;
        }

        public function passages( $owner )
        {
            $owner = $this->owner( $owner );

            return $owner ? $owner->passages() : null;
        }

        public function files( $owner )
        {
            $owner = $this->owner( $owner );

            return $owner ? $owner->files() : null;
        }

        public function websites( $owner )
        {
            $owner = $this->owner( $owner );

            return $owner ? $owner->websites() : null;
        }
    }
}
