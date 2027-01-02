<?php

defined( 'ABSPATH' ) || exit;

if ( ! interface_exists( 'WordPlus_SDK_Booking_Visitors_Store' ) ) {
    interface WordPlus_SDK_Booking_Visitors_Store
    {
        public function find( $email_hash );

        public function insert( $email_hash, $number, $secret );

        public function forget( $email_hash );
    }
}

if ( ! class_exists( 'WordPlus_SDK_Booking_Visitors_Table' ) ) {
    final class WordPlus_SDK_Booking_Visitors_Table implements WordPlus_SDK_Booking_Visitors_Store
    {
        const SCHEMA = 1;

        const SCHEMA_OPTION = 'wordplus_booking_visitors_db';

        public function __construct()
        {
            global $wpdb;

            WordPlus_SDK::name_table( 'wordplus_booking_visitors', $wpdb->prefix . 'wordplus_booking_visitors' );
        }

        private function exists()
        {
            return (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA;
        }

        public function install()
        {
            global $wpdb;

            if ( $this->exists() ) {
                return true;
            }

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $table = $wpdb->wordplus_booking_visitors;

            dbDelta( $wpdb->prepare( "CREATE TABLE %i (
  email_hash char(64) NOT NULL,
  number bigint(20) unsigned NOT NULL,
  secret varchar(128) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (email_hash),
  KEY number (number)
) ", $table ) . $wpdb->get_charset_collate() . ';' );

            if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
                return false;
            }

            update_option( self::SCHEMA_OPTION, self::SCHEMA, false );

            return true;
        }

        public function uninstall()
        {
            global $wpdb;

            $wpdb->query( $wpdb->prepare( "DROP TABLE IF EXISTS %i", $wpdb->wordplus_booking_visitors ) );
            delete_option( self::SCHEMA_OPTION );
        }

        public function find( $email_hash )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return null;
            }

            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT number, secret FROM %i WHERE email_hash = %s",
                $wpdb->wordplus_booking_visitors, (string) $email_hash
            ), ARRAY_A );

            return is_array( $row ) ? array( 'number' => (int) $row['number'], 'secret' => (string) $row['secret'] ) : null;
        }

        public function insert( $email_hash, $number, $secret )
        {
            global $wpdb;

            if ( ! $this->install() ) {
                return false;
            }

            return 1 === (int) $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO %i (email_hash, number, secret, created_at) VALUES (%s, %d, %s, %s)",
                $wpdb->wordplus_booking_visitors, (string) $email_hash,
                (int) $number,
                (string) $secret,
                current_time( 'mysql', true )
            ) );
        }

        public function forget( $email_hash )
        {
            global $wpdb;

            if ( $this->exists() ) {
                $wpdb->delete( $wpdb->wordplus_booking_visitors, array( 'email_hash' => (string) $email_hash ) );
            }
        }

        public function unmoved( $limit = 500 )
        {
            global $wpdb;

            if ( ! $this->exists() ) {
                return array();
            }

            return (array) $wpdb->get_results( $wpdb->prepare( "SELECT email_hash, number, secret FROM %i WHERE secret <> '' LIMIT %d", $wpdb->wordplus_booking_visitors, (int) $limit ), ARRAY_A );
        }

        public function moved( $email_hash )
        {
            global $wpdb;

            $wpdb->update( $wpdb->wordplus_booking_visitors, array( 'secret' => '' ), array( 'email_hash' => (string) $email_hash ) );
        }
    }
}

if ( ! class_exists( 'WordPlus_SDK_Booking_Visitors_Index' ) ) {
    final class WordPlus_SDK_Booking_Visitors_Index implements WordPlus_SDK_Booking_Visitors_Store
    {
        const MOVED_OPTION = 'wordplus_booking_visitors_moved';

        private $emails;

        private $older;

        private $checked = false;

        public function __construct( WordPlus_SDK_Visitor_Emails $emails, $older = null )
        {
            $this->emails = $emails;
            $this->older  = $older;
        }

        public function bring_over()
        {
            if ( $this->checked ) {
                return true;
            }

            $this->checked = true;

            if ( ! $this->older || get_option( self::MOVED_OPTION ) || ! (int) get_option( WordPlus_SDK_Booking_Visitors_Table::SCHEMA_OPTION, 0 ) ) {
                return true;
            }

            $passed = array();

            do {
                $rows = $this->older->unmoved( 500 );
                $more = false;

                foreach ( $rows as $row ) {
                    if ( isset( $passed[ $row['email_hash'] ] ) ) {
                        continue;
                    }

                    $this->emails->keep_booking( (string) $row['email_hash'], (int) $row['number'], (string) $row['secret'] );

                    $kept = $this->emails->booking( (string) $row['email_hash'] );

                    if ( is_array( $kept ) && (int) $kept['number'] === (int) $row['number'] ) {
                        $this->older->moved( (string) $row['email_hash'] );
                        $more = true;
                    } else {
                        $passed[ $row['email_hash'] ] = true;
                    }
                }
            } while ( $more && count( $rows ) >= 500 );

            update_option( self::MOVED_OPTION, 1, false );

            return true;
        }

        public function find( $email_hash )
        {
            $this->bring_over();

            $row = $this->emails->booking( $email_hash );

            return is_array( $row ) ? array( 'number' => (int) $row['number'], 'secret' => (string) $row['secret'] ) : null;
        }

        public function insert( $email_hash, $number, $secret )
        {
            $this->bring_over();
            $this->clear_dead( $email_hash );

            return $this->emails->keep_booking( $email_hash, $number, $secret );
        }

        public function insert_email( $email, $number, $secret )
        {
            $hash = WordPlus_SDK_Bookings::email_hash( $email );

            $this->bring_over();
            $this->clear_dead( $hash );

            return $this->emails->keep_booking( $hash, $number, $secret, $email );
        }

        private function clear_dead( $email_hash )
        {
            if ( null === $this->emails->booking( $email_hash ) ) {
                $this->emails->forget_booking( $email_hash );
            }
        }

        public function remember_email( $email, $number )
        {
            return $this->emails->fill_booking_email( $number, $email );
        }

        public function forget( $email_hash )
        {
            $this->bring_over();
            $this->emails->forget_booking( $email_hash );

            if ( $this->older ) {
                $this->older->forget( $email_hash );
            }
        }
    }
}
