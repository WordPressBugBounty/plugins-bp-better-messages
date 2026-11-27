<?php
defined('ABSPATH') || exit;

if (!class_exists('Better_Messages_Mobile_App_IOS')):

    class Better_Messages_Mobile_App_IOS
    {
        public $push_endpoint = 'https://api.development.push.apple.com';

        public static function instance(): ?Better_Messages_Mobile_App_IOS
        {
            static $instance = null;

            if (null === $instance) {
                $instance = new Better_Messages_Mobile_App_IOS();
            }

            return $instance;
        }

        public function __construct()
        {
            add_action( 'rest_api_init',  array( $this, 'rest_api_init' ) );
        }

        public function rest_api_init(){
            register_rest_route( 'better-messages/v1/admin/app', '/ios/connectToAppStore', array(
                'methods' => 'POST',
                'callback' => array( $this, 'connect_to_app_store' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                }
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/disconnectFromAppStore', array(
                'methods' => 'POST',
                'callback' => array( $this, 'disconnect_from_app_store' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                }
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/checkConnection', array(
                'methods' => 'POST',
                'callback' => array( $this, 'check_connection_to_app_store' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                }
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/createBundle', array(
                'methods' => 'POST',
                'callback' => array( $this, 'create_bundle' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/getBundles', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_bundles' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/uploadPushCertificate', array(
                'methods' => 'POST',
                'callback' => array( $this, 'upload_push_certificate' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/getCertificates', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_certificates' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );


            register_rest_route( 'better-messages/v1/admin/app', '/ios/checkCertificate', array(
                'methods' => 'POST',
                'callback' => array( $this, 'check_certificate' ),
                'permission_callback' => function () {
                    return current_user_can( 'manage_options' );
                }
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/createCertificate', array(
                'methods' => 'POST',
                'callback' => array( $this, 'create_certificate' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/uploadCertificate', array(
                'methods' => 'POST',
                'callback' => array( $this, 'upload_certificate' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/deleteCertificate', array(
                'methods' => 'POST',
                'callback' => array( $this, 'delete_certificate' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/getProfiles', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_profiles' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

            register_rest_route( 'better-messages/v1/admin/app', '/ios/getMatchedProfiles', array(
                'methods' => 'GET',
                'callback' => array( $this, 'get_matched_profiles' ),
                'permission_callback' => array( $this, 'ensure_api_access' )
            ) );

        }

        public function ensure_api_access(){
            $access = get_option('better-messages-app-ios-auth', false);

            if( ! $access ){
                return new WP_Error(
                    'rest_error',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 406 )
                );
            }

            return current_user_can( 'manage_options' );
        }

        public function get_settings(): array
        {
            $defaults = [
                'bundleDev'  => '',
                'bundleProd' => '',
            ];

            $settings = get_option('better-messages-ios-settings', $defaults);

            return wp_parse_args( $settings, $defaults );
        }

        public function generate_jwt_token( string $issuerID, string $keyID, string $apiKey, int $expiration = 15 ) : string {
            $claims = [
                'iss' => $issuerID,
                'iat' => time(),
                'exp' => time() + 60 * $expiration,
                'aud' => 'appstoreconnect-v1',
            ];

            $head = [
                "alg" => "ES256",
                "kid" => $keyID,
                "typ" => "JWT"
            ];

            return \BetterMessages\Firebase\JWT\JWT::encode($claims, $apiKey, 'ES256', null, $head);
        }

        public function get_jwt(){
            $access = get_option('better-messages-app-ios-auth', false);
            if( ! $access ) return "";

            return $this->generate_jwt_token( $access['issuerID'], $access['keyID'], $access['apiKey'] );
        }

        public function get_push_jwt(){
            $token = get_transient("better-messages-app-ios-push-token");

            if( $token ) return $token;

            $access = get_option('better-messages-app-ios-push-cert', false);
            if( ! $access ) return "";

            $claims = array(
                "iss" => $access['team_id'],
                "iat" => time(),
            );

            $token = \BetterMessages\Firebase\JWT\JWT::encode($claims, $access['certificate'], 'ES256', $access['key_id']);

            $expiration = 60 * 45;

            set_transient("better-messages-app-ios-push-token", $token, $expiration);

            return $token;
        }

        public function hasApiErrors($response) {
            $wpError = new WP_Error();

            if (property_exists($response, 'errors')) {
                foreach ($response->errors as $error) {
                    $wpError->add($error->code, $error->detail);
                }
            }

            return $wpError;
        }

        public function api_error( $response )
        {
            if ( is_wp_error( $response ) ) {
                return new WP_Error( 'request_failed', sprintf( _x( 'The site could not reach Apple: %s', 'WP Admin (Mobile App)', 'bp-better-messages' ), $response->get_error_message() ) );
            }

            $status = (int) wp_remote_retrieve_response_code( $response );

            if ( $status >= 200 && $status < 300 ) {
                return false;
            }

            $body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            $error = is_array( $body ) && isset( $body['errors'][0] ) && is_array( $body['errors'][0] ) ? $body['errors'][0] : array();

            $reason = array();

            foreach ( array( 'title', 'detail' ) as $key ) {
                if ( isset( $error[ $key ] ) && is_string( $error[ $key ] ) && trim( $error[ $key ] ) !== '' ) {
                    $reason[] = rtrim( trim( $error[ $key ] ), '.' ) . '.';
                }
            }

            $reason = implode( ' ', array_unique( $reason ) );
            $code   = isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : '';

            if ( preg_match( '/agreement/i', $code . ' ' . $reason ) ) {
                return new WP_Error( 'apple_agreement', _x( 'Apple refuses this request until the account holder accepts an updated agreement. Sign in to developer.apple.com/account and to App Store Connect as the account holder, accept the agreements shown there, then try again.', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            if ( $status === 401 ) {
                return new WP_Error( 'unauthorized', _x( 'Apple did not accept the App Store Connect API key. Check that the Issuer ID and the Key ID belong to that key and that it is still active in App Store Connect, under Users and Access → Integrations → Team Keys.', 'WP Admin (Mobile App)', 'bp-better-messages' ) );
            }

            if ( $reason === '' ) {
                return new WP_Error( 'apple_error', sprintf( _x( 'Apple answered HTTP %d without a reason.', 'WP Admin (Mobile App)', 'bp-better-messages' ), $status ) );
            }

            return new WP_Error( 'apple_error', sprintf( _x( 'Apple answered HTTP %1$d: %2$s', 'WP Admin (Mobile App)', 'bp-better-messages' ), $status, $reason ) );
        }

        public function get_app_id_from_bundle( $bundleId )
        {
            $jwt = $this->get_jwt();

            $url = "https://api.appstoreconnect.apple.com/v1/apps?filter[bundleId]={$bundleId}";

            $response = wp_remote_get($url, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body'], true);

            $appId = false;

            if( $response['data'] && count( $response['data'] ) > 0 ){
                foreach ( $response['data'] as $app ){
                    if( $app['attributes']['bundleId'] === $bundleId ){
                        $appId = $app['id'];
                        break;
                    }
                }
            }

            if( ! $appId ){
                return new WP_Error('app_not_found', sprintf( 'The requested app was not found. Make sure that you have created an application for the %s Bundle ID in the Apple App Store.', $bundleId ));
            }

            return $appId;
        }

        public function get_last_build( $appId )
        {
            $jwt = $this->get_jwt();

            $url = "https://api.appstoreconnect.apple.com/v1/builds?filter[app]={$appId}&sort=-version&limit=1";

            $response = wp_remote_get($url, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body'], true);

            if( $response['data'] ){
                $build = $response['data'][0];

                return [
                    'id' => $build['id'],
                    'version' => $build['attributes']['version'],
                    'uploadedDate' => $build['attributes']['uploadedDate'],
                    'expirationDate' => $build['attributes']['expirationDate'],
                    'expired' => $build['attributes']['expired'],
                    'processingState' => $build['attributes']['processingState'],
                ];
            } else {
                return new WP_Error('build_not_found', 'The last build for application was not found.');
            }

        }

        public function get_last_version( $appId )
        {
            $jwt = $this->get_jwt();

            $url = "https://api.appstoreconnect.apple.com/v1/apps/{$appId}/appStoreVersions?filter[platform]=IOS";

            $response = wp_remote_get($url, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body'], true);

            $versions = $response['data'];

            $latest_version = $versions[0];

            if( $latest_version ){
                return [
                    'id' => $latest_version['id'],
                    'platform' => $latest_version['attributes']['platform'],
                    'versionString' => $latest_version['attributes']['versionString'],
                    'appStoreState' => $latest_version['attributes']['appStoreState'],
                    'appVersionState' => $latest_version['attributes']['appVersionState'],
                    'copyright' => $latest_version['attributes']['copyright'],
                    'reviewType' => $latest_version['attributes']['reviewType'],
                    'releaseType' => $latest_version['attributes']['releaseType'],
                    'createdDate' => $latest_version['attributes']['createdDate'],
                ];
            } else {
                return new WP_Error('version_not_found', 'The last version for application was not found.');
            }
        }

        public function store_version_closed_states(): array
        {
            return array(
                'ACCEPTED',
                'PENDING_APPLE_RELEASE',
                'PENDING_DEVELOPER_RELEASE',
                'PROCESSING_FOR_DISTRIBUTION',
                'PROCESSING_FOR_APP_STORE',
                'READY_FOR_DISTRIBUTION',
                'READY_FOR_SALE',
                'REPLACED_WITH_NEW_VERSION',
                'REMOVED_FROM_SALE',
                'DEVELOPER_REMOVED_FROM_SALE',
            );
        }

        public function store_version_editable_states(): array
        {
            return array(
                'PREPARE_FOR_SUBMISSION',
                'DEVELOPER_REJECTED',
                'REJECTED',
                'METADATA_REJECTED',
                'INVALID_BINARY',
            );
        }

        private function store_version_state( array $version ): string
        {
            $attributes = isset( $version['attributes'] ) && is_array( $version['attributes'] ) ? $version['attributes'] : array();

            if( ! empty( $attributes['appVersionState'] ) ){
                return (string) $attributes['appVersionState'];
            }

            return isset( $attributes['appStoreState'] ) ? (string) $attributes['appStoreState'] : '';
        }

        private function store_request( string $method, string $path, $body = null )
        {
            $args = array(
                'method'  => $method,
                'timeout' => 30,
                'headers' => array(
                    'Authorization' => 'Bearer ' . $this->get_jwt(),
                    'Content-Type'  => 'application/json',
                ),
            );

            if( $body !== null ){
                $args['body'] = wp_json_encode( $body );
            }

            $response = wp_remote_request( 'https://api.appstoreconnect.apple.com' . $path, $args );

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

            return is_array( $decoded ) ? $decoded : array();
        }

        public function store_version_url( string $app_id ): string
        {
            return 'https://appstoreconnect.apple.com/apps/' . rawurlencode( $app_id ) . '/distribution/ios/version/inflight';
        }

        public function prepare_store_version( string $bundle_identifier, string $marketing_version, string $build_number ): array
        {
            $result = array(
                'state'   => 'error',
                'version' => $marketing_version,
            );

            if( $bundle_identifier === '' || $marketing_version === '' || $build_number === '' ){
                $result['message'] = _x( 'The build does not say which app and version it is.', 'WP Admin (Mobile App)', 'bp-better-messages' );
                return $result;
            }

            $app_id = $this->get_app_id_from_bundle( $bundle_identifier );

            if( is_wp_error( $app_id ) ){
                $result['message'] = $app_id->get_error_message();
                return $result;
            }

            $result['app_id'] = (string) $app_id;
            $result['url']    = $this->store_version_url( (string) $app_id );

            $versions = $this->store_request( 'GET', '/v1/apps/' . rawurlencode( $app_id ) . '/appStoreVersions?filter[platform]=IOS&limit=50' );

            if( is_wp_error( $versions ) ){
                $result['message'] = $versions->get_error_message();
                return $result;
            }

            $closed = $this->store_version_closed_states();
            $target = null;
            $other  = null;

            foreach( isset( $versions['data'] ) && is_array( $versions['data'] ) ? $versions['data'] : array() as $version ){
                $string = isset( $version['attributes']['versionString'] ) ? (string) $version['attributes']['versionString'] : '';

                if( $string === $marketing_version ){
                    $target = $version;
                } else if( $other === null && ! in_array( $this->store_version_state( $version ), $closed, true ) ){
                    $other = $version;
                }
            }

            if( $target === null && $other !== null ){
                $result['state'] = 'other_open';
                $result['other'] = (string) $other['attributes']['versionString'];
                return $result;
            }

            if( $target === null ){
                $created = $this->store_request( 'POST', '/v1/appStoreVersions', array(
                    'data' => array(
                        'type'          => 'appStoreVersions',
                        'attributes'    => array(
                            'platform'      => 'IOS',
                            'versionString' => $marketing_version,
                        ),
                        'relationships' => array(
                            'app' => array(
                                'data' => array( 'type' => 'apps', 'id' => (string) $app_id ),
                            ),
                        ),
                    ),
                ) );

                if( is_wp_error( $created ) ){
                    $result['message'] = $created->get_error_message();
                    return $result;
                }

                if( empty( $created['data']['id'] ) ){
                    $result['message'] = _x( 'Apple did not create the version.', 'WP Admin (Mobile App)', 'bp-better-messages' );
                    return $result;
                }

                $target = $created['data'];
                $result['created'] = true;
            }

            $state = $this->store_version_state( $target );

            if( ! in_array( $state, $this->store_version_editable_states(), true ) ){
                $result['state']        = in_array( $state, $closed, true ) ? 'closed' : 'locked';
                $result['store_state'] = $state;
                return $result;
            }

            $builds = $this->store_request( 'GET', '/v1/builds?filter[app]=' . rawurlencode( $app_id ) . '&filter[version]=' . rawurlencode( $build_number ) . '&filter[preReleaseVersion.version]=' . rawurlencode( $marketing_version ) . '&limit=1' );

            if( is_wp_error( $builds ) ){
                $result['message'] = $builds->get_error_message();
                return $result;
            }

            $build = isset( $builds['data'][0] ) && is_array( $builds['data'][0] ) ? $builds['data'][0] : null;
            $processing = $build && isset( $build['attributes']['processingState'] ) ? (string) $build['attributes']['processingState'] : '';

            if( ! $build || $processing === 'PROCESSING' ){
                $result['state'] = 'processing';
                return $result;
            }

            if( $processing !== 'VALID' ){
                $result['state']       = 'build_invalid';
                $result['store_state'] = $processing;
                return $result;
            }

            $attached = $this->store_request( 'PATCH', '/v1/appStoreVersions/' . rawurlencode( $target['id'] ) . '/relationships/build', array(
                'data' => array( 'type' => 'builds', 'id' => (string) $build['id'] ),
            ) );

            if( is_wp_error( $attached ) ){
                $result['message'] = $attached->get_error_message();
                return $result;
            }

            $result['state'] = 'ready';

            return $result;
        }

        public function get_certificate( string $certificateId )
        {
            $jwt = $this->get_jwt();

            $url = 'https://api.appstoreconnect.apple.com/v1/certificates';

            $url_with_args = add_query_arg([
                'filter' => [ 'id' => $certificateId ]
            ], $url);

            $response = wp_remote_get($url_with_args, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode( $response['body'], true );

            if( $response['data'] ){
                $certificateData = $response['data'][0];

                return [
                    'id' => $certificateData['id'],
                    'serialNumber' => $certificateData['attributes']['serialNumber'],
                    'certificateContent' => $certificateData['attributes']['certificateContent'],
                    'displayName' => $certificateData['attributes']['displayName'],
                    'name' => $certificateData['attributes']['name'],
                    'expirationDate' => $certificateData['attributes']['expirationDate'],
                    'certificateType' => $certificateData['attributes']['certificateType'],
                ];
            } else {
                return new WP_Error('certificate_not_found', 'The requested certificate was not found.');
            }
        }

        public function get_bundle( string $bundleId )
        {
            $jwt = $this->get_jwt();

            $url = 'https://api.appstoreconnect.apple.com/v1/bundleIds';

            $url_with_args = add_query_arg([
                'filter' => [ 'id' => $bundleId ]
            ], $url);

            $response = wp_remote_get($url_with_args, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode( $response['body'], true );

            if( is_array( $response ) && ! empty( $response['data'][0] ) ){
                $bundleData = $response['data'][0];

                $capabilitiesUrl = 'https://api.appstoreconnect.apple.com/v1/bundleIds/' . $bundleData['id'] . '/bundleIdCapabilities';
                $capabilitiesResponse = wp_remote_get($capabilitiesUrl, [
                    'headers'     => array(
                        'Authorization' => 'Bearer ' . $jwt,
                    ),
                ]);

                $apple_error = $this->api_error( $capabilitiesResponse );

                if( $apple_error ){
                    return $apple_error;
                }

                $capabilitiesResponse = json_decode( $capabilitiesResponse['body'], true );

                $capabilities = array_map(function($capability) {
                    return $capability['attributes']['capabilityType'];
                }, is_array( $capabilitiesResponse ) && isset( $capabilitiesResponse['data'] ) && is_array( $capabilitiesResponse['data'] ) ? $capabilitiesResponse['data'] : array());

                return [
                    'id' => $bundleData['id'],
                    'identifier' => $bundleData['attributes']['identifier'],
                    'name' => $bundleData['attributes']['name'],
                    'platform' => $bundleData['attributes']['platform'],
                    'capabilities' => $capabilities,
                ];
            } else {
                return new WP_Error('bundle_not_found', _x( 'An App ID selected in the iOS tab is not in the Apple Developer account any more. Choose the App IDs again in the iOS tab, then try again.', 'WP Admin (Mobile App)', 'bp-better-messages' ));
            }
        }

        public function get_provisioning_profile( string $profileId )
        {
            $jwt = $this->get_jwt();

            $url = 'https://api.appstoreconnect.apple.com/v1/profiles';

            $url_with_args = add_query_arg([
                'filter' => [ 'id' => $profileId ],
                'include' => 'devices,certificates'
            ], $url);

            $response = wp_remote_get($url_with_args, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode( $response['body'], true );

            if( $response['data'] ){
                $profileData = $response['data'][0];

                $devices = [];
                $certificates = [];
                if (isset($response['included'])) {
                    foreach ($response['included'] as $included) {
                        if ($included['type'] === 'devices') {
                            $devices[] = [
                                'id' => $included['id'],
                                'name' => $included['attributes']['name'],
                                'udid' => $included['attributes']['udid'],
                                'platform' => $included['attributes']['platform'],
                            ];
                        }
                        if ($included['type'] === 'certificates') {
                            $certificates[] = [
                                'id' => $included['id'],
                                'serialNumber' => $included['attributes']['serialNumber'],
                                'certificateContent' => $included['attributes']['certificateContent'],
                                'displayName' => $included['attributes']['displayName'],
                                'name' => $included['attributes']['name'],
                                'expirationDate' => $included['attributes']['expirationDate'],
                                'certificateType' => $included['attributes']['certificateType'],
                            ];
                        }
                    }
                }

                return [
                    'id' => $profileData['id'],
                    'profileState' => $profileData['attributes']['profileState'],
                    'createdDate' => $profileData['attributes']['createdDate'],
                    'profileType' => $profileData['attributes']['profileType'],
                    'name' => $profileData['attributes']['name'],
                    'profileContent' => $profileData['attributes']['profileContent'],
                    'uuid' => $profileData['attributes']['uuid'],
                    'platform' => $profileData['attributes']['platform'],
                    'expirationDate' => $profileData['attributes']['expirationDate'],
                    'devices' => $devices,
                    'certificates' => $certificates,
                ];
            } else {
                return new WP_Error('profile_not_found', 'The requested provisioning profile was not found.');
            }
        }

        public function create_bundle( WP_REST_Request $request ){
            $jwt = $this->get_jwt();

            $bundleIdentifier = $request->get_param('bundleIdentifier');
            $bundleName = $request->get_param('bundleName');

            $data = [
                'data' => [
                    'type' => 'bundleIds',
                    'attributes' => [
                        'identifier' => $bundleIdentifier,
                        'name' => $bundleName,
                        'platform' => 'IOS'
                    ]
                ]
            ];

            $response = wp_remote_post('https://api.appstoreconnect.apple.com/v1/bundleIds', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                ],
                'body' => json_encode($data)
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body'], true);

            if ( isset( $response['data'] ) ) {
                return $response['data'];
            } else {
                return new WP_Error('bundle_creation_failed', 'The bundle was not created successfully.');
            }
        }

        public function get_bundles( WP_REST_Request $request ){
            $jwt = $this->get_jwt();

            $response = wp_remote_get('https://api.appstoreconnect.apple.com/v1/bundleIds?limit=200&include=bundleIdCapabilities', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body'], true);
            $data = isset( $response['data'] ) ? $response['data'] : [];

            $capability_types = [];

            if( isset( $response['included'] ) && is_array( $response['included'] ) ){
                foreach( $response['included'] as $included ){
                    if( isset( $included['id'], $included['attributes']['capabilityType'] ) ){
                        $capability_types[ $included['id'] ] = $included['attributes']['capabilityType'];
                    }
                }
            }

            $result = [];

            foreach( $data as $item ){
                $capabilities = [];

                if( isset( $item['relationships']['bundleIdCapabilities']['data'] ) ){
                    foreach( $item['relationships']['bundleIdCapabilities']['data'] as $reference ){
                        if( isset( $reference['id'], $capability_types[ $reference['id'] ] ) ){
                            $capabilities[] = $capability_types[ $reference['id'] ];
                        }
                    }
                }

                $result[] = [
                    'id'           => $item['id'],
                    'identifier'   => $item['attributes']['identifier'],
                    'name'         => $item['attributes']['name'],
                    'capabilities' => array_values( array_unique( $capabilities ) )
                ];
            }

            return $result;
        }

        public function check_certificate(WP_REST_Request $request)
        {
            $type = $request->get_param('type');


            if( $type === 'DEVELOPMENT' ){
                $settings_key = 'iosCertificateDev';
                $allowed_cert_types = [
                    'DEVELOPMENT',
                    'IOS_DEVELOPMENT'
                ];
            } elseif ( $type === 'DISTRIBUTION' ) {
                $settings_key = 'iosCertificateProd';
                $allowed_cert_types = [
                    'DISTRIBUTION',
                    'IOS_DISTRIBUTION'
                ];
            } else {
                return new WP_Error('certificate_type_error', 'The certificate type is not valid.');
            }

            $settings = Better_Messages()->mobile_app->settings->get_settings();

            if( ! isset( $settings[$settings_key] ) || empty( $settings[$settings_key] ) ){
                return new WP_Error('certificate_not_found', 'The certificate was not found.');
            }

            $db_certificate = get_option('better-messages-app-ios-certificate-' . $type, false);
            if( ! $db_certificate ){
                return new WP_Error('certificate_not_found', 'The certificate was not found.');
            }

            $certificate_id = $settings[$settings_key];

            $certificate = $this->get_certificate( $certificate_id );
            if( is_wp_error( $certificate ) ) return $certificate;

            if( ! in_array( $certificate['certificateType'], $allowed_cert_types )   ){
                return new WP_Error('certificate_type_error', 'The certificate type is not valid.');
            }

            return [
                'id' => $certificate['id'],
                'serialNumber' => $certificate['serialNumber'],
                'certificateType' => $certificate['certificateType'],
                'expirationDate' => $certificate['expirationDate'],
                'displayName' => $certificate['displayName'],
                'name' => $certificate['name'],
            ];
        }

        public function upload_push_certificate( WP_REST_Request $request )
        {
            if ( ! isset($_FILES['file']) ) {
                return new WP_Error('no_file_uploaded', 'No file was uploaded.');
            }

            $file = $request->get_file_params()['file'];

            $team_id = $request->get_param('team_id');

            if( ! $team_id ){
                return new WP_Error('team_id_missing', 'The team ID is missing.');
            }

            $key_id = $request->get_param('key_id');

            if( ! $key_id ){
                return new WP_Error('key_id_missing', 'The key ID is missing.');
            }

            $certificate = file_get_contents($file['tmp_name']);

            $payload = [
                'iss' => $team_id,
                'iat' => time(),
            ];

            try {
                \BetterMessages\Firebase\JWT\JWT::encode($payload, $certificate, 'ES256', $key_id);

                update_option( 'better-messages-app-ios-push-cert', [
                    'team_id' => $team_id,
                    'key_id' => $key_id,
                    'certificate' => $certificate
                ], false );

                delete_transient('better-messages-app-ios-push-token');
                return true;
            } catch (Exception $e) {
                return new WP_Error('certificate_error', 'The certificate is not valid.');
            }

        }

        public function get_certificates( WP_REST_Request $request ){
            $jwt = $this->get_jwt();

            $response = wp_remote_get('https://api.appstoreconnect.apple.com/v1/certificates?limit=200', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);
            $data = $response->data;

            $result = [];

            if( count( $data ) > 0 ) {
                foreach ($data as $item) {
                    $id = $item->id;
                    $serialNumber = $item->attributes->serialNumber;
                    $certificateContent = $item->attributes->certificateContent;
                    $displayName = $item->attributes->displayName;
                    $name = $item->attributes->name;
                    $expirationDate = $item->attributes->expirationDate;
                    $certificateType = $item->attributes->certificateType;

                    $result[] = [
                        'id' => $id,
                        'serialNumber' => $serialNumber,
                        'certificateContent' => $certificateContent,
                        'displayName' => $displayName,
                        'name' => $name,
                        'expirationDate' => $expirationDate,
                        'certificateType' => $certificateType,
                    ];
                }
            }

            return $result;
        }

        public function get_matched_profiles( WP_REST_Request $request ){
            $bundleId      = $request->get_param('bundleId');
            $certificateId = $request->get_param( 'certificateId' );
            $type          = $request->get_param( 'type' );

            if( ! $bundleId || ! $certificateId || ! $type ){
                return new WP_Error('missing_params', 'The required parameters are missing.');
            }

            if( $type !== 'IOS_APP_DEVELOPMENT' && $type !== 'IOS_APP_STORE' ){
                return new WP_Error('profile_type_error', 'The profile type is not valid.');
            }

            $jwt = $this->get_jwt();

            $url = add_query_arg([
                'include' => 'bundleId,certificates',
                'filter' => [
                    'profileState' => 'ACTIVE',
                    'profileType' => $type
                ],
                'limit' => 200
            ], 'https://api.appstoreconnect.apple.com/v1/profiles');

            $response = wp_remote_get($url, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                )
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);
            $data = $response->data;

            $result = [];

            if( count( $data ) > 0 ){
                foreach ( $data as $item ){
                    $itemBundleId = $item->relationships->bundleId->data->id;
                    if( $itemBundleId !== $bundleId ) continue;
                    $certificates = $item->relationships->certificates->data;

                    $has_certificate = false;
                    foreach ( $certificates as $certificate ){
                        if( $certificate->id === $certificateId ) $has_certificate = true;
                    }

                    if( $has_certificate ){
                        $result[] = [
                            'id' => $item->id,
                            'profileState' => $item->attributes->profileState,
                            'createdDate' => $item->attributes->createdDate,
                            'profileType' => $item->attributes->profileType,
                            'name' => $item->attributes->name,
                            'profileContent' => $item->attributes->profileContent,
                            'uuid' => $item->attributes->uuid,
                            'platform' => $item->attributes->IOS,
                            'expirationDate' => $item->attributes->expirationDate,
                        ];
                    }
                }
            }

            return $result;
        }

        public function get_devices(){
            $jwt = $this->get_jwt();

            $url = add_query_arg([
                'limit' => 200
            ], 'https://api.appstoreconnect.apple.com/v1/devices');

            $response = wp_remote_get($url, [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                )
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);
            $data = $response->data;

            $result = [];

            if( count( $data ) > 0 ) {
                foreach ($data as $item) {
                    $id = $item->id;
                    $status = $item->attributes->status;

                    if( $status === 'ENABLED' ) {
                        $result[] = [
                            'id' => $id,
                            'addedDate' => $item->attributes->addedDate,
                            'name' => $item->attributes->name,
                            'deviceClass' => $item->attributes->deviceClass,
                            'model' => $item->attributes->model,
                            'udid' => $item->attributes->udid,
                            'platform' => $item->attributes->platform,
                            'status' => $item->attributes->status
                        ];
                    }
                }
            }

            return $result;
        }

        public function get_profiles( WP_REST_Request $request ){
            $jwt = $this->get_jwt();

            $response = wp_remote_get('https://api.appstoreconnect.apple.com/v1/profiles?limit=200', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                )
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);
            $data = $response->data;

            $result = [];

            if( count( $data ) > 0 ) {
                foreach ($data as $item) {
                    $id = $item->id;

                    $result[] = [
                        'id' => $id,
                        'profileState' => $item->attributes->profileState,
                        'createdDate' => $item->attributes->createdDate,
                        'profileType' => $item->attributes->profileType,
                        'name' => $item->attributes->name,
                        'profileContent' => $item->attributes->profileContent,
                        'uuid' => $item->attributes->uuid,
                        'platform' => $item->attributes->IOS,
                        'expirationDate' => $item->attributes->expirationDate,
                    ];
                }
            }

            return $result;
        }

        public function generate_csr(){
            $dn = array(
                "countryName" => "UA",
                "stateOrProvinceName" => "Odesska",
                "localityName" => "Odessa",
                "organizationName" => "WordPlus",
                "organizationalUnitName" => "Company",
                "commonName" => "WordPlus",
                "emailAddress" => "csr@wordplus.org"
            );

            $password = Better_Messages()->functions->generateRandomString(10);

            $privkey = openssl_pkey_new(array(
                "private_key_bits" => 2048,
                "private_key_type" => OPENSSL_KEYTYPE_RSA,
            ));

            openssl_pkey_export( $privkey, $pk, $password );

            $csr = openssl_csr_new($dn, $privkey, array('digest_alg' => 'sha256'));
            openssl_csr_export($csr, $csrString);

            return [
                'pass'  => $password,
                'pkcs8' => trim( $pk ),
                'csr'   => trim( $csrString )
            ];
        }


        public function create_certificate( WP_REST_Request $request ){
            $jwt  = $this->get_jwt();

            $certificateType = $request->get_param('type');

            if( $certificateType === 'DEVELOPMENT' ){
                $settings_key = 'iosCertificateDev';
                $target_type = 'IOS_DEVELOPMENT';
            } elseif ( $certificateType === 'DISTRIBUTION' ) {
                $settings_key = 'iosCertificateProd';
                $target_type = 'IOS_DISTRIBUTION';
            } else {
                return new WP_Error('certificate_type_error', 'The certificate type is not valid.');
            }
            $cert = $this->generate_csr();

            $response = wp_remote_post('https://api.appstoreconnect.apple.com/v1/certificates', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                ),
                'body'        => json_encode([
                    'data' => [
                        'attributes' => [
                            'certificateType' => $target_type,
                            'csrContent' => $cert['csr']
                        ],
                        'type' => 'certificates'
                    ]
                ]),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);

            $api_errors = $this->hasApiErrors($response);

            if( $api_errors->has_errors() ){
                return $api_errors;
            }

            $data = $response->data;

            $certificate = [
                'id' => $data->id,
                'serialNumber' => $data->attributes->serialNumber,
                'certificateContent' => $data->attributes->certificateContent,
                'displayName' => $data->attributes->displayName,
                'name' => $data->attributes->name
            ];

            $cert['certificate'] = $certificate;

            $developmentCer = base64_decode($cert['certificate']['certificateContent']);

            $x509_cert = openssl_x509_read( $this->makeX509Cert( $developmentCer ) );
            $pk = $cert['pkcs8'];
            $password = $cert['pass'];

            $private_key = openssl_get_privatekey( $pk, $password );
            openssl_pkcs12_export( $x509_cert, $p12, $private_key, $password );

            $cert['p12'] = base64_encode($p12);

            $key = 'better-messages-app-ios-certificate-' . $certificateType;
            update_option( $key, $cert, false );

            $settings = Better_Messages()->mobile_app->settings->get_settings();

            $settings[$settings_key] = $data->id;

            Better_Messages()->mobile_app->settings->update_settings( $settings );

            return $settings;
        }

        public function upload_certificate( WP_REST_Request $request )
        {
            if (!isset($_FILES['file'])) {
                return new WP_Error('no_file_uploaded', 'No file was uploaded.');
            }

            $file = $request->get_file_params()['file'];

            $certificate_id = $request->get_param('certificate');


            $password = $request->get_param('password');
            $certificateType = $request->get_param('type');

            if( $certificateType === 'DEVELOPMENT' ){
                $settings_key = 'iosCertificateDev';
                $allowed_cert_types = [
                    'DEVELOPMENT',
                    'IOS_DEVELOPMENT'
                ];
            } elseif ( $certificateType === 'DISTRIBUTION' ) {
                $settings_key = 'iosCertificateProd';
                $allowed_cert_types = [
                    'DISTRIBUTION',
                    'IOS_DISTRIBUTION'
                ];
            } else {
                return new WP_Error('certificate_type_error', 'The certificate type is not valid.');
            }

            $certificate = $this->get_certificate( $certificate_id );

            if( is_wp_error($certificate) ){
                return $certificate;
            }

            if( ! in_array($certificate['certificateType'], $allowed_cert_types) ){
                return new WP_Error('certificate_type_mismatch', 'The certificate type does not allowed here.');
            }

            $p12_file_content = file_get_contents($file['tmp_name']);

            $result = openssl_pkcs12_read($p12_file_content, $certs, $password);

            if( ! $result ){
                return new WP_Error('p12_password_error', 'The .p12 file is not valid or the password is incorrect.');
            } else {
                $p12_cert = trim(str_replace(['-----BEGIN CERTIFICATE-----', '-----END CERTIFICATE-----', "\n"], '', $certs['cert']));

                if( $p12_cert !== $certificate['certificateContent'] ){
                    return new WP_Error('p12_cert_error', 'The .p12 file is not matching the selected certificate.');
                }

                $cert = [
                    'id'  => 'manual',
                    'p12' => base64_encode($p12_file_content),
                    'pass' => $password
                ];

                $key = 'better-messages-app-ios-certificate-' . $certificateType;
                update_option( $key, $cert, false );

                $settings = Better_Messages()->mobile_app->settings->get_settings();

                $settings[$settings_key] = $certificate['id'];

                Better_Messages()->mobile_app->settings->update_settings( $settings );

                return $settings;
            }
        }

        public function delete_certificate( WP_REST_Request $request )
        {
            $certificateType = $request->get_param('type');

            if( $certificateType === 'DEVELOPMENT' ){
                $settings_key = 'iosCertificateDev';
            } elseif ( $certificateType === 'DISTRIBUTION' ) {
                $settings_key = 'iosCertificateProd';
            } else {
                return new WP_Error('certificate_type_error', 'The certificate type is not valid.');
            }

            $key = 'better-messages-app-ios-certificate-' . $certificateType;

            delete_option( $key );

            $settings = Better_Messages()->mobile_app->settings->get_settings();
            $settings[$settings_key] = '';
            Better_Messages()->mobile_app->settings->update_settings( $settings );

            return $settings;
        }

        public function makeX509Cert($bindata) {
            $beginpem = "-----BEGIN CERTIFICATE-----\n";
            $endpem = "-----END CERTIFICATE-----\n";

            $pem = $beginpem;
            $cbenc = base64_encode($bindata);
            for($i = 0; $i < strlen($cbenc); $i++) {
                $pem .= $cbenc[$i];
                if (($i + 1) % 64 == 0)
                    $pem .= "\n";
            }
            $pem .= "\n".$endpem;

            return $pem;
        }

        public function create_profile( WP_REST_Request $request ){
            $settings = Better_Messages()->mobile_app->settings->get_settings();

            $jwt = $this->get_jwt();

            $type = 'IOS_APP_DEVELOPMENT';

            $bundleId      = $request->get_param('bundleId');
            $certificateId = $request->get_param('certificateId');
            $key           = $request->get_param('key');

            switch ($key){
                case 'iosProfileDev':
                    $profileFor = 'dev-application';
                    break;
                case 'iosProfileServiceDev':
                    $profileFor = 'dev-service';
                    break;

                default:
                    return new WP_Error(
                        'rest_forbidden',
                        _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                        array( 'status' => 401 )
                    );
            }

            $devices = (array) $settings['iosDevices'];

            if( count( $devices ) === 0 ) {
                return new WP_Error(
                    'rest_forbidden',
                    'Development profile cant be created without selected devices',
                    array( 'status' => 401 )
                );
            }

            $devices_args = [];
            foreach ( $devices as $device ){
                $devices_args[] = [
                    'id'   => $device,
                    'type' => 'devices'
                ];
            }

            $args = [
                'data' => [
                    'attributes' => [
                        'name'        => 'Better Messages Dev Profile (BundleId ' . $bundleId . ')',
                        'profileType' => $type
                    ],
                    'relationships' => [
                        'bundleId' => [
                            'data' => [
                                'id' => $bundleId,
                                'type' => 'bundleIds'
                            ]
                        ],
                        'certificates' => [
                            'data' => [
                                [
                                    'id' => $certificateId,
                                    'type' => 'certificates'
                                ]
                            ]
                        ],
                        'devices' => [
                            'data' => $devices_args
                        ]
                    ],
                    'type' => 'profiles'
                ]
            ];

            $response = wp_remote_post('https://api.appstoreconnect.apple.com/v1/profiles', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                    'Content-Type' => 'application/json'
                ),
                'body'        => json_encode($args),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            $response = json_decode($response['body']);
            $item = $response->data;
            $profile = [
                'id' => $item->id,
                'profileState' => $item->attributes->profileState,
                'createdDate' => $item->attributes->createdDate,
                'profileType' => $item->attributes->profileType,
                'name' => $item->attributes->name,
                'profileContent' => $item->attributes->profileContent,
                'uuid' => $item->attributes->uuid,
                'platform' => $item->attributes->IOS,
                'expirationDate' => $item->attributes->expirationDate,
            ];

            update_option( 'better-messages-ios-profile-' . $profileFor, $profile, false );
        }

        public function connect_to_app_store( WP_REST_Request $request ){
            $keyID    = $request->get_param('keyID');
            $issuerID = $request->get_param('issuerID');
            $files    = $request->get_file_params();

            if( ! isset( $files['apiKey'] ) ) {
                return new WP_Error(
                    'rest_error',
                    _x( 'Sorry, you are not allowed to do that', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 406 )
                );
            }

            $apiKey = file_get_contents($files['apiKey']['tmp_name']);

            $jwt = $this->generate_jwt_token($issuerID, $keyID, $apiKey);

            $response = wp_remote_get('https://api.appstoreconnect.apple.com/v1/apps', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            if( $response['response'] ){
                $code = $response['response']['code'];
                if( $code === 200 ){
                    update_option( 'better-messages-app-ios-auth', [
                        'keyID'    => $keyID,
                        'issuerID' => $issuerID,
                        'apiKey'   => $apiKey
                    ], false );

                    return [
                        'result'  => 'success'
                    ];
                } else {
                    return new WP_Error(
                        'rest_error',
                        _x( 'Connection to Apple Developer Account was not successful', 'WP Admin', 'bp-better-messages' ),
                        array( 'status' => $code )
                    );
                }
            }
        }

        public function check_connection_to_app_store()
        {
            $credentials = get_option('better-messages-app-ios-auth', false);

            if ( ! $credentials ) {
                return new WP_Error(
                    'rest_error',
                    _x( 'Credentials not found', 'Rest API Error', 'bp-better-messages' ),
                    array( 'status' => 406 )
                );
            }

            $keyID    = $credentials['keyID'];
            $issuerID = $credentials['issuerID'];
            $apiKey   = $credentials['apiKey'];

            $jwt = $this->generate_jwt_token($issuerID, $keyID, $apiKey);

            $response = wp_remote_get('https://api.appstoreconnect.apple.com/v1/apps', [
                'headers'     => array(
                    'Authorization' => 'Bearer ' . $jwt,
                ),
            ]);

            $apple_error = $this->api_error( $response );

            if( $apple_error ){
                return $apple_error;
            }

            if( $response['response'] ){
                $code = $response['response']['code'];
                if( $code === 200 ){
                    return [
                        'result'  => 'success'
                    ];
                } else {
                    return new WP_Error(
                        'rest_error',
                        _x( 'Connection to Apple Developer Account was not successful', 'WP Admin', 'bp-better-messages' ),
                        array( 'status' => $code )
                    );
                }
            }
        }

        public function disconnect_from_app_store()
        {
            delete_option('better-messages-app-ios-auth');
            return true;
        }


    }

endif;

function Better_Messages_Mobile_App_IOS()
{
    return Better_Messages_Mobile_App_IOS::instance();
}
