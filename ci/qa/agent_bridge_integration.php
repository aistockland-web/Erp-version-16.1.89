<?php
/**
 * Signed Stockland agent bridge integration test.
 *
 * Runs only inside the disposable WordPress site created by the master-installer
 * verification workflow. Uses synthetic QA rows and removes them on exit.
 *
 * @package Stockland_ERP_QA
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'DB_NAME' ) || ! defined( 'DB_HOST' ) ) {
	throw new RuntimeException( 'WordPress is not bootstrapped.' );
}
if ( 'yes' !== getenv( 'STOCKLAND_DISPOSABLE_SITE' ) || 'wp' !== DB_NAME || '127.0.0.1' !== DB_HOST ) {
	throw new RuntimeException( 'Refusing to run the agent bridge integration test outside the guarded disposable wp database.' );
}
if ( ! class_exists( 'Stockland_REST_App' ) || ! class_exists( 'Stockland_Authority' ) || ! class_exists( 'Stockland_DB' ) ) {
	throw new RuntimeException( 'The installed Stockland ERP runtime is not loaded.' );
}

global $wpdb;

$profile_table  = Stockland_DB::table( 'users' );
$location_table = Stockland_DB::table( 'locations' );
$sales_table    = Stockland_DB::table( 'sales' );
$user_scope_table = Stockland_DB::table( 'user_locations' );
$required_tables = array( $profile_table, $location_table, $sales_table, $user_scope_table );
foreach ( $required_tables as $required_table ) {
	if ( ! Stockland_DB::table_exists( $required_table ) ) {
		throw new RuntimeException( 'Required Stockland QA table is missing: ' . $required_table );
	}
}

function stockland_agent_bridge_qa_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function stockland_agent_bridge_qa_create_user( $branch_id, $active, $grant_capability, &$created_users, $profile_table, $user_scope_table ) {
	global $wpdb;

	$token = strtolower( wp_generate_password( 12, false, false ) );
	$user_id = wp_insert_user(
		array(
			'user_login'   => 'qa-agent-' . $token,
			'user_pass'    => wp_generate_password( 32, true, true ),
			'user_email'   => 'qa-agent-' . $token . '@example.invalid',
			'display_name' => 'Disposable QA Agent',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		throw new RuntimeException( 'Could not create synthetic WordPress QA user: ' . $user_id->get_error_message() );
	}
	$created_users[] = (int) $user_id;

	if ( $grant_capability ) {
		$user = new WP_User( $user_id );
		$user->add_cap( 'stockland_use_agent_bridge' );
	}

	$inserted = $wpdb->insert(
		$profile_table,
		array(
			'wp_user_id'        => (int) $user_id,
			'role'              => 'branch_manager',
			'branch_location_id'=> (int) $branch_id,
			'is_active'         => (int) $active,
		),
		array( '%d', '%s', '%d', '%d' )
	);
	if ( false === $inserted ) {
		throw new RuntimeException( 'Could not create synthetic Stockland ERP profile: ' . $wpdb->last_error );
	}

	if ( $active ) {
		$scope_inserted = $wpdb->insert(
			$user_scope_table,
			array(
				'wp_user_id' => (int) $user_id,
				'location_id'=> (int) $branch_id,
				'is_primary' => 1,
				'is_active'  => 1,
				'effective_from' => null,
				'effective_to'   => null,
				'created_by'     => null,
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%d' )
		);
		if ( false === $scope_inserted ) {
			throw new RuntimeException( 'Could not create synthetic location scope: ' . $wpdb->last_error );
		}
	}

	return (int) $user_id;
}

function stockland_agent_bridge_qa_insert_sale( $sale_id, $branch_id, $amount, $sales_table ) {
	global $wpdb;

	$now = current_time( 'mysql' );
	$inserted = $wpdb->insert(
		$sales_table,
		array(
			'sale_id'              => $sale_id,
			'sale_date'            => current_time( 'Y-m-d' ),
			'branch_location_id'   => (int) $branch_id,
			'sku'                  => 'QA-AGENT-SYNTHETIC',
			'variant_id'           => null,
			'quantity_sold'        => '1.00',
			'size'                 => 'QA',
			'color'                => 'QA',
			'barcode'              => null,
			'master_price_at_sale' => number_format( $amount, 2, '.', '' ),
			'selling_price'        => number_format( $amount, 2, '.', '' ),
			'price_overridden'     => 0,
			'vat_mode'             => 'NONE',
			'vat_rate_used'        => '0.0000',
			'sales_total'          => number_format( $amount, 2, '.', '' ),
			'vat_amount'           => '0.00',
			'net_sales_excl_vat'   => number_format( $amount, 2, '.', '' ),
			'cogs'                 => '0.00',
			'gross_profit'         => number_format( $amount, 2, '.', '' ),
			'posting_status'       => 'CLOSED',
			'staff_user_id'        => null,
			'created_at'           => $now,
			'closed_at'            => $now,
			'closed_by'            => null,
			'external_receipt_no'  => null,
			'source_job_id'        => null,
			'source_row_number'    => null,
			'source_sale_group'    => null,
		)
	);
	if ( false === $inserted ) {
		throw new RuntimeException( 'Could not insert synthetic QA sale row: ' . $wpdb->last_error );
	}
}

function stockland_agent_bridge_qa_headers( array $query, $secret, $nonce = null, $timestamp = null, $idempotency = null, $signature_override = null ) {
	$nonce       = $nonce ? $nonce : bin2hex( random_bytes( 16 ) );
	$timestamp   = null === $timestamp ? (string) time() : (string) $timestamp;
	$idempotency = $idempotency ? $idempotency : 'qa-agent-' . bin2hex( random_bytes( 8 ) );
	$sorted_query = $query;
	ksort( $sorted_query, SORT_STRING );
	$query_string = http_build_query( $sorted_query, '', '&', PHP_QUERY_RFC3986 );
	$canonical = implode(
		"\n",
		array(
			'GET',
			'/wp-json/stockland/v16/agent/insights',
			$query_string,
			$timestamp,
			$nonce,
			$idempotency,
			hash( 'sha256', '' ),
		)
	);
	$signature = null === $signature_override ? hash_hmac( 'sha256', $canonical, $secret ) : $signature_override;

	return array(
		'x-stockland-timestamp'       => $timestamp,
		'x-stockland-nonce'           => $nonce,
		'x-stockland-idempotency-key' => $idempotency,
		'x-stockland-signature'       => $signature,
	);
}

function stockland_agent_bridge_qa_request( $user_id, array $query, array $headers ) {
	$request = new WP_REST_Request( 'GET', '/stockland/v16/agent/insights' );
	$request->set_query_params( $query );
	foreach ( $headers as $name => $value ) {
		$request->set_header( $name, $value );
	}
	ksort( $query, SORT_STRING );
	$query_string = http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	$_SERVER['REQUEST_URI'] = '/wp-json/stockland/v16/agent/insights' . ( '' !== $query_string ? '?' . $query_string : '' );
	wp_set_current_user( (int) $user_id );
	return rest_do_request( $request );
}

function stockland_agent_bridge_qa_status( $response ) {
	if ( $response instanceof WP_REST_Response ) {
		return (int) $response->get_status();
	}
	if ( is_wp_error( $response ) ) {
		$data = $response->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
	}
	return 0;
}

function stockland_agent_bridge_qa_assert_no_private_keys( $value, $path = '' ) {
	$forbidden = '/(^|_)(recent_sales|sale_id|customer|employee|staff|email|phone|payroll|supplier|personal|user_id)(_|$)/i';
	if ( ! is_array( $value ) ) {
		return;
	}
	foreach ( $value as $key => $child ) {
		$key_string = (string) $key;
		stockland_agent_bridge_qa_assert(
			! preg_match( $forbidden, $key_string ),
			'Aggregate response exposed a forbidden field at ' . $path . $key_string
		);
		stockland_agent_bridge_qa_assert_no_private_keys( $child, $path . $key_string . '.' );
	}
}

$qa_user_ids = array();
$qa_sale_ids = array( 'QAAGENT0001', 'QAAGENT0002' );
$nonce_prefix = 'stockland_agent_nonce_';
$test_option_prefix = $nonce_prefix . 'qa_expired_';
$secret = 'stockland-disposable-bridge-secret-32-characters';
putenv( 'STOCKLAND_AGENT_BRIDGE_SECRET=' . $secret );

try {
	$roles = wp_roles()->roles;
	foreach ( $roles as $role_name => $role_data ) {
		$role_caps = isset( $role_data['capabilities'] ) && is_array( $role_data['capabilities'] ) ? $role_data['capabilities'] : array();
		stockland_agent_bridge_qa_assert(
			empty( $role_caps['stockland_use_agent_bridge'] ),
			'The dedicated bridge capability was unexpectedly granted to the existing WordPress role: ' . $role_name
		);
	}

	$branches = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT id FROM %i WHERE location_type=%s AND is_active=1 ORDER BY id LIMIT 2',
			$location_table,
			'Branch'
		)
	);
	stockland_agent_bridge_qa_assert( is_array( $branches ) && count( $branches ) >= 2, 'The disposable ERP site must contain at least two active branch fixtures.' );
	$branch_one = (int) $branches[0];
	$branch_two = (int) $branches[1];

	// Remove only this disposable site's old bridge nonce options before the bounded cleanup test.
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( $nonce_prefix ) . '%'
		)
	);

	$service_user = stockland_agent_bridge_qa_create_user( $branch_one, 1, true, $qa_user_ids, $profile_table, $user_scope_table );
	$no_cap_user  = stockland_agent_bridge_qa_create_user( $branch_one, 1, false, $qa_user_ids, $profile_table, $user_scope_table );
	$inactive_user = stockland_agent_bridge_qa_create_user( $branch_one, 0, true, $qa_user_ids, $profile_table, $user_scope_table );

	stockland_agent_bridge_qa_insert_sale( $qa_sale_ids[0], $branch_one, 10.00, $sales_table );
	stockland_agent_bridge_qa_insert_sale( $qa_sale_ids[1], $branch_two, 99.00, $sales_table );

	$routes = rest_get_server()->get_routes();
	stockland_agent_bridge_qa_assert( isset( $routes['/stockland/v16/agent/insights'] ), 'The signed read-only agent insights route was not registered.' );
	stockland_agent_bridge_qa_assert( user_can( $service_user, 'stockland_use_agent_bridge' ), 'The dedicated service user did not receive its individual bridge capability.' );
	stockland_agent_bridge_qa_assert( ! user_can( $no_cap_user, 'stockland_use_agent_bridge' ), 'The ordinary QA user unexpectedly inherited the bridge capability.' );

	// Known vector is shared with the Worker test to prove PHP/JavaScript canonical HMAC parity.
	$vector_secret = 'stockland-cross-language-bridge-secret-32chars';
	$vector_canonical = implode(
		"\n",
		array(
			'GET',
			'/wp-json/stockland/v16/agent/insights',
			'location_id=42&period=7d',
			'1795910400',
			'0123456789abcdef0123456789abcdef',
			'report-0123456789abcdef',
			hash( 'sha256', '' ),
		)
	);
	stockland_agent_bridge_qa_assert(
		'786baf551eca25de58634f215618cef2d730565d1d7cd663dd176ed47bce1633' === hash_hmac( 'sha256', $vector_canonical, $vector_secret ),
		'PHP canonical HMAC vector differs from the Worker canonical HMAC vector.'
	);

	// The nonce cleanup is deliberately bounded to 100 options per request.
	for ( $index = 0; $index < 102; $index++ ) {
		$option_name = $test_option_prefix . hash( 'sha256', 'expired-' . $index );
		stockland_agent_bridge_qa_assert( add_option( $option_name, (string) ( time() - 10 ), '', false ), 'Could not create an expired synthetic nonce option.' );
	}

	$query = array( 'period' => '7d' );
	$valid_headers = stockland_agent_bridge_qa_headers( $query, $secret );
	$valid_nonce = $valid_headers['x-stockland-nonce'];
	$valid_response = stockland_agent_bridge_qa_request( $service_user, $query, $valid_headers );
	stockland_agent_bridge_qa_assert( 200 === stockland_agent_bridge_qa_status( $valid_response ), 'A valid signed service-account request did not return HTTP 200.' );

	$expired_count = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d',
			$wpdb->options,
			$wpdb->esc_like( $test_option_prefix ) . '%',
			time()
		)
	);
	stockland_agent_bridge_qa_assert( 2 === $expired_count, 'The WordPress nonce cleanup did not remove exactly one bounded batch of 100 expired options.' );

	$body = $valid_response instanceof WP_REST_Response ? $valid_response->get_data() : array();
	stockland_agent_bridge_qa_assert( is_array( $body ), 'The valid agent response was not an aggregate object.' );
	stockland_agent_bridge_qa_assert( ! array_key_exists( 'recent_sales', $body ), 'The agent response exposed individual recent sales.' );
	stockland_agent_bridge_qa_assert(
		isset( $body['agent_contract']['mode'] ) && 'READ_ONLY_AGGREGATES' === $body['agent_contract']['mode'],
		'The agent response did not declare its read-only aggregate contract.'
	);
	stockland_agent_bridge_qa_assert( isset( $body['branches'] ) && is_array( $body['branches'] ), 'The agent response omitted its branch aggregate.' );
	$visible_branch_ids = array_map(
		static function ( $row ) {
			return (int) ( $row['location_id'] ?? 0 );
		},
		$body['branches']
	);
	stockland_agent_bridge_qa_assert( array( $branch_one ) === $visible_branch_ids, 'The service account received data outside its assigned branch scope.' );
	stockland_agent_bridge_qa_assert(
		abs( 10.0 - array_sum( array_map( static function ( $row ) { return (float) ( $row['sales'] ?? 0 ); }, (array) $body['trend'] ) ) ) < 0.001,
		'The branch-scoped trend aggregate did not match the synthetic authorized fixture.'
	);
	stockland_agent_bridge_qa_assert_no_private_keys( $body );

	$replay_response = stockland_agent_bridge_qa_request(
		$service_user,
		$query,
		stockland_agent_bridge_qa_headers(
			$query,
			$secret,
			$valid_nonce,
			$valid_headers['x-stockland-timestamp'],
			$valid_headers['x-stockland-idempotency-key'],
			$valid_headers['x-stockland-signature']
		)
	);
	stockland_agent_bridge_qa_assert( 409 === stockland_agent_bridge_qa_status( $replay_response ), 'A replayed nonce was not rejected with HTTP 409.' );
	$expired_count_after_replay = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d',
			$wpdb->options,
			$wpdb->esc_like( $test_option_prefix ) . '%',
			time()
		)
	);
	stockland_agent_bridge_qa_assert( 0 === $expired_count_after_replay, 'The next bounded nonce cleanup request did not remove the remaining expired options.' );

	$missing_signature = stockland_agent_bridge_qa_request( $service_user, $query, array() );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $missing_signature ), 'A request without a signature was not rejected.' );

	$expired_headers = stockland_agent_bridge_qa_headers( $query, $secret, null, time() - 301 );
	$expired_response = stockland_agent_bridge_qa_request( $service_user, $query, $expired_headers );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $expired_response ), 'An expired signature was not rejected.' );

	$invalid_headers = stockland_agent_bridge_qa_headers( $query, $secret, null, null, null, str_repeat( '0', 64 ) );
	$invalid_response = stockland_agent_bridge_qa_request( $service_user, $query, $invalid_headers );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $invalid_response ), 'An invalid HMAC signature was not rejected.' );

	$no_cap_headers = stockland_agent_bridge_qa_headers( $query, $secret );
	$no_cap_response = stockland_agent_bridge_qa_request( $no_cap_user, $query, $no_cap_headers );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $no_cap_response ), 'A user without the dedicated bridge capability was not rejected.' );

	$inactive_headers = stockland_agent_bridge_qa_headers( $query, $secret );
	$inactive_response = stockland_agent_bridge_qa_request( $inactive_user, $query, $inactive_headers );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $inactive_response ), 'A user without an active ERP profile was not rejected.' );

	$out_of_scope_query = array(
		'period'      => '7d',
		'location_id' => (string) $branch_two,
	);
	$out_of_scope_headers = stockland_agent_bridge_qa_headers( $out_of_scope_query, $secret );
	$out_of_scope_response = stockland_agent_bridge_qa_request( $service_user, $out_of_scope_query, $out_of_scope_headers );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $out_of_scope_response ), 'An out-of-scope location request was not rejected.' );

	WP_CLI::log( 'PASS valid HMAC, expiry, missing/invalid signature, replay, dedicated capability, active profile, location scope and aggregate-only response.' );
	WP_CLI::log( 'PASS bounded WordPress wp_options nonce cleanup (100 expired entries per request).' );
	WP_CLI::log( 'PASS PHP/Worker canonical HMAC test vector.' );
} finally {
	$wpdb->delete( $sales_table, array( 'sale_id' => $qa_sale_ids[0] ), array( '%s' ) );
	$wpdb->delete( $sales_table, array( 'sale_id' => $qa_sale_ids[1] ), array( '%s' ) );
	foreach ( $qa_user_ids as $qa_user_id ) {
		$wpdb->delete( $profile_table, array( 'wp_user_id' => (int) $qa_user_id ), array( '%d' ) );
		$wpdb->delete( $user_scope_table, array( 'wp_user_id' => (int) $qa_user_id ), array( '%d' ) );
	}
	if ( ! empty( $qa_user_ids ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $qa_user_ids as $qa_user_id ) {
			wp_delete_user( (int) $qa_user_id );
		}
	}
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( $nonce_prefix ) . '%'
		)
	);
}
