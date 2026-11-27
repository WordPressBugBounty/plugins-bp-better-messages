<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WordPlus_SDK_Users' ) ) {
    final class WordPlus_SDK_Users
    {
        const NAMESPACE_V1 = 'wordplus/v1';

        const MAX_PER_PAGE = 50;

        const MAX_IDS = 100;

        const MAX_SEARCH = 100;

        private $registered = false;

        public function routes()
        {
            if ( $this->registered ) {
                return;
            }

            $this->registered = true;

            register_rest_route( self::NAMESPACE_V1, '/users', array(
                'methods'             => 'GET',
                'callback'            => array( $this, 'answer' ),
                'permission_callback' => array( $this, 'can' ),
                'args'                => array(
                    'search'   => array( 'type' => 'string', 'default' => '' ),
                    'include'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'default' => array() ),
                    'exclude'  => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'default' => array() ),
                    'role'     => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'default' => array() ),
                    'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE ),
                ),
            ) );
        }

        public function can( $request = null )
        {
            if ( ! is_user_logged_in() ) {
                return false;
            }

            return (bool) apply_filters( 'wordplus_users_search_can', current_user_can( 'list_users' ), $request );
        }

        public function answer( $request )
        {
            return rest_ensure_response( array(
                'users' => $this->search( array(
                    'search'   => $request->get_param( 'search' ),
                    'include'  => $request->get_param( 'include' ),
                    'exclude'  => $request->get_param( 'exclude' ),
                    'role'     => $request->get_param( 'role' ),
                    'per_page' => $request->get_param( 'per_page' ),
                ) ),
            ) );
        }

        public function search( array $args )
        {
            $search  = isset( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
            $search  = function_exists( 'mb_substr' ) ? mb_substr( $search, 0, self::MAX_SEARCH ) : substr( $search, 0, self::MAX_SEARCH );
            $include = self::ids( isset( $args['include'] ) ? $args['include'] : array() );
            $exclude = self::ids( isset( $args['exclude'] ) ? $args['exclude'] : array() );
            $per     = isset( $args['per_page'] ) ? (int) $args['per_page'] : 10;
            $per     = max( 1, min( $include ? self::MAX_IDS : self::MAX_PER_PAGE, $per ) );
            $roles   = array();

            foreach ( isset( $args['role'] ) ? (array) $args['role'] : array() as $role ) {
                $role = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $role ) );
                if ( '' !== $role ) {
                    $roles[] = $role;
                }
            }

            if ( '' === $search && ! $include ) {
                return array();
            }

            $query = array(
                'number'      => $per,
                'orderby'     => 'display_name',
                'order'       => 'ASC',
                'count_total' => false,
            );

            if ( '' !== $search ) {
                $query['search']         = '*' . str_replace( '*', '', $search ) . '*';
                $columns = current_user_can( 'list_users' ) ? array( 'user_login', 'user_email', 'user_nicename', 'display_name' ) : array( 'user_nicename', 'display_name' );
                $query['search_columns'] = ctype_digit( $search ) ? array_merge( array( 'ID' ), $columns ) : $columns;
            }

            if ( $include ) {
                $query['include'] = $include;
            }

            if ( $exclude ) {
                $query['exclude'] = $exclude;
            }

            if ( $roles ) {
                $query['role__in'] = $roles;
            }

            $private = current_user_can( 'list_users' );
            $out     = array();

            foreach ( (array) get_users( $query ) as $user ) {
                $out[] = $this->present( $user, $private );
            }

            return $out;
        }

        public function present( $user, $private = false )
        {
            $names = wp_roles()->get_names();
            $roles = array();

            foreach ( isset( $user->roles ) ? (array) $user->roles : array() as $role ) {
                if ( isset( $names[ $role ] ) ) {
                    $roles[] = translate_user_role( $names[ $role ] );
                }
            }

            $id   = (int) $user->ID;
            $name = isset( $user->display_name ) && '' !== (string) $user->display_name ? (string) $user->display_name : ( isset( $user->user_login ) ? (string) $user->user_login : '#' . $id );

            $out = array(
                'id'     => $id,
                'name'   => html_entity_decode( wp_strip_all_tags( $name ), ENT_QUOTES, 'UTF-8' ),
                'avatar' => (string) get_avatar_url( $id, array( 'size' => 64 ) ),
                'roles'  => $roles,
            );

            if ( $private ) {
                $out['email'] = isset( $user->user_email ) ? (string) $user->user_email : '';
                $out['login'] = isset( $user->user_login ) ? (string) $user->user_login : '';
            }

            return $out;
        }

        private static function ids( $list )
        {
            $ids = array();

            foreach ( is_array( $list ) ? $list : explode( ',', (string) $list ) as $id ) {
                $id = (int) $id;
                if ( $id > 0 ) {
                    $ids[ $id ] = $id;
                }
            }

            return array_slice( array_values( $ids ), 0, self::MAX_IDS );
        }
    }
}
