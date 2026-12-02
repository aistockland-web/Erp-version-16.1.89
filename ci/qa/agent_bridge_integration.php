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
$product_table = Stockland_DB::table( 'products' );
$transaction_table = Stockland_DB::table( 'transactions' );
$stock_reservation_table = Stockland_DB::table( 'reservations' );
$transfer_table = Stockland_DB::table( 'transfers' );
$required_tables = array( $profile_table, $location_table, $sales_table, $user_scope_table, $product_table, $transaction_table, $stock_reservation_table, $transfer_table );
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

function stockland_agent_bridge_qa_create_user( $branch_id, $active, $grant_capability, &$created_users, $profile_table, $user_scope_table, $profile_role = 'branch_manager', $scope_location_ids = null ) {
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

	$company_wide_role = in_array( $profile_role, array( 'owner', 'management', 'auditor' ), true );
	$profile_branch_id = ! $company_wide_role && (int) $branch_id > 0 ? (int) $branch_id : null;
	$inserted = $wpdb->insert(
		$profile_table,
		array(
			'wp_user_id'         => (int) $user_id,
			'role'               => $profile_role,
			'branch_location_id' => $profile_branch_id,
			'is_active'          => (int) $active,
		),
		array( '%d', '%s', '%d', '%d' )
	);
	if ( false === $inserted ) {
		throw new RuntimeException( 'Could not create synthetic Stockland ERP profile: ' . $wpdb->last_error );
	}

	if ( $active ) {
		$scope_ids = null === $scope_location_ids ? array( (int) $branch_id ) : $scope_location_ids;
		$scope_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $scope_ids ) ) ) );
		foreach ( $scope_ids as $scope_location_id ) {
			$scope_inserted = $wpdb->insert(
				$user_scope_table,
				array(
					'wp_user_id'     => (int) $user_id,
					'location_id'    => (int) $scope_location_id,
					'is_primary'     => (int) ( (int) $scope_location_id === (int) $profile_branch_id ),
					'is_active'      => 1,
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

function stockland_agent_bridge_qa_headers( array $query, $secret, $nonce = null, $timestamp = null, $idempotency = null, $signature_override = null, $request_path = '/wp-json/stockland/v16/agent/insights' ) {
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
			$request_path,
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

function stockland_agent_bridge_qa_request( $user_id, array $query, array $headers, $request_path = '/wp-json/stockland/v16/agent/insights' ) {
	$route = preg_replace( '#^/wp-json#', '', (string) $request_path );
	$request = new WP_REST_Request( 'GET', $route );
	$request->set_query_params( $query );
	foreach ( $headers as $name => $value ) {
		$request->set_header( $name, $value );
	}
	ksort( $query, SORT_STRING );
	$query_string = http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	$_SERVER['REQUEST_URI'] = $request_path . ( '' !== $query_string ? '?' . $query_string : '' );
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
	$forbidden = '/(^|_)(recent_sales|sale_id|customer|employee|staff|email|phone|telephone|mobile|payroll|supplier|personal|user_id|user_uuid|user_login|wp_user_id|wp_user_uuid|username|user_name|first_name|last_name|full_name|display_name|contact|contact_name|contact_id|person|person_id|person_identifier|created_by|created_by_user_id|updated_by|updated_by_user_id|modified_by|performed_by|approved_by|approved_by_user_id|approver|approver_id|approver_user_id|actor|actor_id|actor_user_id|reviewed_by|processed_by|posted_by|closed_by|assigned_by|requested_by|personal_address|home_address|billing_address|shipping_address|street_address|postal_address|variant_id|product|transfer)(_|$)|^(sku|name|address)$/i';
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

$privacy_probe_keys = array(
	'first_name',
	'last_name',
	'full_name',
	'display_name',
	'username',
	'user_name',
	'user_login',
	'user_uuid',
	'wp_user_id',
	'wp_user_uuid',
	'contact_name',
	'contact_id',
	'person_id',
	'person_identifier',
	'created_by',
	'created_by_user_id',
	'updated_by',
	'updated_by_user_id',
	'modified_by',
	'performed_by',
	'approved_by',
	'approved_by_user_id',
	'approver_id',
	'approver_user_id',
	'actor_id',
	'actor_user_id',
	'reviewed_by',
	'processed_by',
	'posted_by',
	'closed_by',
	'assigned_by',
	'requested_by',
	'email',
	'email_address',
	'phone',
	'phone_number',
	'telephone',
	'mobile_number',
	'personal_address',
	'street_address',
	'postal_address',
	'name',
	'address',
);
foreach ( $privacy_probe_keys as $privacy_probe_key ) {
	try {
		stockland_agent_bridge_qa_assert_no_private_keys( array( $privacy_probe_key => 'synthetic' ) );
	} catch ( RuntimeException $expected ) {
		continue;
	}
	throw new RuntimeException( 'The aggregate privacy deny-list did not reject synthetic field: ' . $privacy_probe_key );
}

$qa_user_ids = array();
$qa_sale_ids = array( 'QAAGENT0001', 'QAAGENT0002' );
$qa_inventory_sku = '';
$qa_inventory_reference_ids = array();
$qa_inventory_requisition_id = '';
$qa_application_password_user_id = 0;
$qa_application_password_uuid = '';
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
	$no_location_user = stockland_agent_bridge_qa_create_user( 0, 1, true, $qa_user_ids, $profile_table, $user_scope_table, 'branch_manager', array() );
	$scope_mismatch_user = stockland_agent_bridge_qa_create_user( $branch_one, 1, true, $qa_user_ids, $profile_table, $user_scope_table, 'branch_manager', array( $branch_two ) );
	$multi_scope_user = stockland_agent_bridge_qa_create_user( $branch_one, 1, true, $qa_user_ids, $profile_table, $user_scope_table, 'branch_manager', array( $branch_one, $branch_two ) );
	$companywide_users = array();
	foreach ( array( 'owner', 'management', 'auditor' ) as $companywide_role ) {
		$companywide_users[] = stockland_agent_bridge_qa_create_user( 0, 1, true, $qa_user_ids, $profile_table, $user_scope_table, $companywide_role, array( $branch_one ) );
	}

	stockland_agent_bridge_qa_insert_sale( $qa_sale_ids[0], $branch_one, 10.00, $sales_table );
	stockland_agent_bridge_qa_insert_sale( $qa_sale_ids[1], $branch_two, 99.00, $sales_table );

	$routes = rest_get_server()->get_routes();
	stockland_agent_bridge_qa_assert( isset( $routes['/stockland/v16/agent/insights'] ), 'The signed read-only agent insights route was not registered.' );
	stockland_agent_bridge_qa_assert( isset( $routes['/stockland/v16/agent/inventory-insights'] ), 'The signed read-only inventory insights route was not registered.' );

	// The WordPress bridge endpoints remain GET-only; no external adapter receives a write method.
	foreach ( array( '/stockland/v16/agent/insights', '/stockland/v16/agent/inventory-insights' ) as $read_only_route ) {
		$read_only_methods = array();
		foreach ( (array) $routes[ $read_only_route ] as $route_handler ) {
			if ( isset( $route_handler['methods'] ) && is_array( $route_handler['methods'] ) ) {
				$read_only_methods = array_merge( $read_only_methods, array_keys( array_filter( $route_handler['methods'] ) ) );
			}
		}
		$read_only_methods = array_values( array_unique( $read_only_methods ) );
		$write_methods     = array_intersect( array( 'POST', 'PUT', 'PATCH', 'DELETE' ), $read_only_methods );
		stockland_agent_bridge_qa_assert(
			in_array( 'GET', $read_only_methods, true ) && empty( $write_methods ),
			'Agent bridge route must remain GET-only; observed methods: ' . implode( ',', $read_only_methods )
		);
	}
	stockland_agent_bridge_qa_assert( user_can( $service_user, 'stockland_use_agent_bridge' ), 'The dedicated service user did not receive its individual bridge capability.' );
	stockland_agent_bridge_qa_assert( ! user_can( $no_cap_user, 'stockland_use_agent_bridge' ), 'The ordinary QA user unexpectedly inherited the bridge capability.' );

	// Known vectors are shared with Worker tests to prove PHP/JavaScript canonical HMAC parity.
	$vector_secret = 'stockland-cross-language-bridge-secret-32chars';
	$vector_canonical = implode(
		"\n",
		array(
			'GET',
			'/wp-json/stockland/v16/agent/insights/',
			'location_id=42&period=7d',
			'1795910400',
			'0123456789abcdef0123456789abcdef',
			'report-0123456789abcdef',
			hash( 'sha256', '' ),
		)
	);
	stockland_agent_bridge_qa_assert(
		'ee89aee018f7e32cfa6fbd74edc73ca42b4e850104a9a24608183a4a1764be2f' === hash_hmac( 'sha256', $vector_canonical, $vector_secret ),
		'PHP canonical HMAC vector differs from the Worker canonical HMAC vector.'
	);

	$inventory_vector_canonical = implode(
		"\n",
		array(
			'GET',
			'/wp-json/stockland/v16/agent/inventory-insights/',
			'',
			'1795910400',
			'0123456789abcdef0123456789abcdef',
			'inventory-0123456789abcdef',
			hash( 'sha256', '' ),
		)
	);
	stockland_agent_bridge_qa_assert(
		'89a86057eec6b53012035bc62afa8a0f2a80f58f32c51227d3c526a74ee014c2' === hash_hmac( 'sha256', $inventory_vector_canonical, $vector_secret ),
		'PHP inventory canonical HMAC vector differs from the Worker canonical HMAC vector.'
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

	// Inventory intelligence is a separate signed GET contract. Compare before/after
	// totals so this test proves the exact synthetic ledger and reservation deltas.
	$inventory_path = '/wp-json/stockland/v16/agent/inventory-insights';
	$inventory_baseline_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_baseline_response = stockland_agent_bridge_qa_request( $service_user, array(), $inventory_baseline_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 200 === stockland_agent_bridge_qa_status( $inventory_baseline_response ), 'A valid signed inventory-summary request did not return HTTP 200.' );
	$inventory_baseline_replay = stockland_agent_bridge_qa_request( $service_user, array(), $inventory_baseline_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 409 === stockland_agent_bridge_qa_status( $inventory_baseline_replay ), 'A replayed inventory-summary nonce was not rejected with HTTP 409.' );
	$inventory_baseline_body = $inventory_baseline_response instanceof WP_REST_Response ? $inventory_baseline_response->get_data() : array();
	stockland_agent_bridge_qa_assert( isset( $inventory_baseline_body['locations'][0] ), 'The scoped inventory baseline omitted its assigned location.' );
	$inventory_baseline_location = $inventory_baseline_body['locations'][0];
	stockland_agent_bridge_qa_assert( (int) $inventory_baseline_location['location_id'] === $branch_one, 'The inventory baseline included a location outside the service account scope.' );

	$inventory_token = strtoupper( substr( hash( 'sha256', wp_generate_uuid4() ), 0, 8 ) );
	$qa_inventory_sku = 'QA-AGENT-INV-' . $inventory_token;
	$qa_inventory_requisition_id = 'QAAGENTINV' . $inventory_token;
	$qa_inventory_reference_ids = array( 'QA-AGENT-INV-' . $inventory_token . '-A', 'QA-AGENT-INV-' . $inventory_token . '-B' );
	$product_inserted = $wpdb->insert(
		$product_table,
		array(
			'sku'          => $qa_inventory_sku,
			'product_name' => 'Disposable agent inventory aggregate fixture',
			'product_type' => 'SIMPLE',
		),
		array( '%s', '%s', '%s' )
	);
	stockland_agent_bridge_qa_assert( false !== $product_inserted, 'Could not create the synthetic inventory Product Master row: ' . $wpdb->last_error );
	$inventory_variant_id = (int) $wpdb->insert_id;

	$inventory_specs = array(
		array( 'location_id' => $branch_one, 'physical_qty' => '10.00', 'reserved_qty' => '3.00', 'reference_id' => $qa_inventory_reference_ids[0] ),
		array( 'location_id' => $branch_two, 'physical_qty' => '99.00', 'reserved_qty' => '7.00', 'reference_id' => $qa_inventory_reference_ids[1] ),
	);
	foreach ( $inventory_specs as $spec ) {
		$transaction_inserted = $wpdb->insert(
			$transaction_table,
			array(
				'location_id'      => $spec['location_id'],
				'sku'              => $qa_inventory_sku,
				'variant_id'       => $inventory_variant_id,
				'movement_type'    => 'OPENING_BALANCE',
				'quantity_signed'  => $spec['physical_qty'],
				'reference_type'   => 'UPGRADE_FIXTURE',
				'reference_id'     => $spec['reference_id'],
				'source_line_id'   => '1',
				'transaction_date' => current_time( 'Y-m-d' ),
				'created_by'       => 1,
			)
		);
		stockland_agent_bridge_qa_assert( false !== $transaction_inserted, 'Could not seed synthetic stock ledger row: ' . $wpdb->last_error );
		$reservation_inserted = $wpdb->insert(
			$stock_reservation_table,
			array(
				'location_id'       => $spec['location_id'],
				'sku'               => $qa_inventory_sku,
				'variant_id'        => $inventory_variant_id,
				'requisition_id'    => $qa_inventory_requisition_id,
				'quantity_reserved' => $spec['reserved_qty'],
				'status'            => 'Active',
			)
		);
		stockland_agent_bridge_qa_assert( false !== $reservation_inserted, 'Could not seed synthetic active reservation: ' . $wpdb->last_error );
	}

	$inventory_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_response = stockland_agent_bridge_qa_request( $service_user, array(), $inventory_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 200 === stockland_agent_bridge_qa_status( $inventory_response ), 'The signed inventory summary did not return HTTP 200.' );
	$inventory_body = $inventory_response instanceof WP_REST_Response ? $inventory_response->get_data() : array();
	stockland_agent_bridge_qa_assert( isset( $inventory_body['agent_contract']['mode'] ) && 'READ_ONLY_AGGREGATES' === $inventory_body['agent_contract']['mode'], 'Inventory summary omitted its read-only aggregate contract.' );
	stockland_agent_bridge_qa_assert( 'ERP_STOCK_LEDGER_RESERVATIONS_AND_IN_TRANSIT' === ( $inventory_body['source'] ?? '' ), 'Inventory summary reported an unexpected data source.' );
	stockland_agent_bridge_qa_assert( isset( $inventory_body['locations'] ) && is_array( $inventory_body['locations'] ) && 1 === count( $inventory_body['locations'] ), 'Inventory summary did not return exactly the service account location.' );
	$inventory_location = $inventory_body['locations'][0];
	stockland_agent_bridge_qa_assert( (int) $inventory_location['location_id'] === $branch_one, 'Inventory summary exposed an out-of-scope location.' );
	stockland_agent_bridge_qa_assert( abs( (float) $inventory_location['physical_units'] - (float) $inventory_baseline_location['physical_units'] - 10.0 ) < 0.001, 'Inventory physical units did not reconcile to the synthetic ledger delta.' );
	stockland_agent_bridge_qa_assert( abs( (float) $inventory_location['reserved_units'] - (float) $inventory_baseline_location['reserved_units'] - 3.0 ) < 0.001, 'Inventory reserved units did not reconcile to the synthetic reservation delta.' );
	stockland_agent_bridge_qa_assert( abs( (float) $inventory_location['available_units'] - (float) $inventory_baseline_location['available_units'] - 7.0 ) < 0.001, 'Inventory available units did not reconcile to the synthetic ledger/reservation delta.' );
	stockland_agent_bridge_qa_assert( (int) $inventory_location['active_catalog_sku_count'] === (int) $inventory_baseline_location['active_catalog_sku_count'] + 1, 'Inventory catalog count did not include exactly one synthetic SKU.' );
	stockland_agent_bridge_qa_assert_no_private_keys( $inventory_body );

	$multi_inventory_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$multi_inventory_response = stockland_agent_bridge_qa_request( $multi_scope_user, array(), $multi_inventory_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 200 === stockland_agent_bridge_qa_status( $multi_inventory_response ), 'A valid multi-location branch-scoped service account was rejected.' );
	$multi_inventory_body = $multi_inventory_response instanceof WP_REST_Response ? $multi_inventory_response->get_data() : array();
	$multi_inventory_locations = isset( $multi_inventory_body['locations'] ) && is_array( $multi_inventory_body['locations'] ) ? $multi_inventory_body['locations'] : array();
	stockland_agent_bridge_qa_assert( 2 === count( $multi_inventory_locations ), 'The multi-location service account did not receive exactly its two assigned active locations.' );
	$multi_location_ids = array_map( static function ( $row ) { return (int) ( $row['location_id'] ?? 0 ); }, $multi_inventory_locations );
	sort( $multi_location_ids );
	$expected_location_ids = array( $branch_one, $branch_two );
	sort( $expected_location_ids );
	stockland_agent_bridge_qa_assert( $expected_location_ids === $multi_location_ids, 'The multi-location inventory response included an unassigned or omitted location.' );
	$catalog_counts = array_unique( array_map( static function ( $row ) { return (int) ( $row['active_catalog_sku_count'] ?? -1 ); }, $multi_inventory_locations ) );
	stockland_agent_bridge_qa_assert( 1 === count( $catalog_counts ), 'The global Product Master catalog count was not consistent across assigned locations.' );
	$expected_catalog_count = (int) reset( $catalog_counts );
	$catalog_count_sum = array_sum( array_map( static function ( $row ) { return (int) $row['active_catalog_sku_count']; }, $multi_inventory_locations ) );
	stockland_agent_bridge_qa_assert( $expected_catalog_count === (int) $multi_inventory_body['totals']['active_catalog_sku_count'], 'The top-level Product Master catalog total was not counted once.' );
	stockland_agent_bridge_qa_assert( $catalog_count_sum >= $expected_catalog_count, 'The location catalog context was not preserved.' );
	foreach ( array( 'physical_units', 'reserved_units', 'available_units', 'inbound_units', 'over_reserved_sku_count' ) as $metric ) {
		$location_sum = array_sum( array_map( static function ( $row ) use ( $metric ) { return (float) $row[ $metric ]; }, $multi_inventory_locations ) );
		stockland_agent_bridge_qa_assert( abs( $location_sum - (float) $multi_inventory_body['totals'][ $metric ] ) < 0.001, 'The multi-location ' . $metric . ' total did not equal its authorized location rows.' );
	}
	stockland_agent_bridge_qa_assert_no_private_keys( $multi_inventory_body );
	WP_CLI::log( 'PASS signed inventory summary, assigned-location isolation, ledger/reservation deltas, one-time global catalog total and aggregate-only output.' );


	$inventory_missing_signature = stockland_agent_bridge_qa_request( $service_user, array(), array(), $inventory_path );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $inventory_missing_signature ), 'An inventory request without a signature was not rejected.' );

	$inventory_expired_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, time() - 301, null, null, $inventory_path );
	$inventory_expired_response = stockland_agent_bridge_qa_request( $service_user, array(), $inventory_expired_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $inventory_expired_response ), 'An expired inventory signature was not rejected.' );

	$inventory_invalid_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, str_repeat( '0', 64 ), $inventory_path );
	$inventory_invalid_response = stockland_agent_bridge_qa_request( $service_user, array(), $inventory_invalid_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 401 === stockland_agent_bridge_qa_status( $inventory_invalid_response ), 'An invalid inventory HMAC was not rejected.' );

	$inventory_no_cap_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_no_cap_response = stockland_agent_bridge_qa_request( $no_cap_user, array(), $inventory_no_cap_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $inventory_no_cap_response ), 'An inventory request without the dedicated capability was not rejected.' );

	$inventory_inactive_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_inactive_response = stockland_agent_bridge_qa_request( $inactive_user, array(), $inventory_inactive_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $inventory_inactive_response ), 'An inventory request without an active ERP profile was not rejected.' );

	$inventory_no_location_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_no_location_response = stockland_agent_bridge_qa_request( $no_location_user, array(), $inventory_no_location_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $inventory_no_location_response ), 'An inventory service identity without an active assigned location was not rejected.' );

	$inventory_scope_mismatch_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
	$inventory_scope_mismatch_response = stockland_agent_bridge_qa_request( $scope_mismatch_user, array(), $inventory_scope_mismatch_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $inventory_scope_mismatch_response ), 'An inventory service identity whose primary location was outside its assigned scope was not rejected.' );

	foreach ( $companywide_users as $companywide_user ) {
		$companywide_headers = stockland_agent_bridge_qa_headers( array(), $secret, null, null, null, null, $inventory_path );
		$companywide_response = stockland_agent_bridge_qa_request( $companywide_user, array(), $companywide_headers, $inventory_path );
		stockland_agent_bridge_qa_assert( 403 === stockland_agent_bridge_qa_status( $companywide_response ), 'A company-wide Owner/Management/Auditor profile was allowed to use the branch-scoped agent bridge.' );
	}

	$inventory_out_of_scope_query = array( 'location_id' => (string) $branch_two );
	$inventory_out_of_scope_headers = stockland_agent_bridge_qa_headers( $inventory_out_of_scope_query, $secret, null, null, null, null, $inventory_path );
	$inventory_out_of_scope_response = stockland_agent_bridge_qa_request( $service_user, $inventory_out_of_scope_query, $inventory_out_of_scope_headers, $inventory_path );
	stockland_agent_bridge_qa_assert( 400 === stockland_agent_bridge_qa_status( $inventory_out_of_scope_response ), 'An inventory route query filter was not rejected.' );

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

	$unexpected_query = array(
		'period'      => '7d',
		'unexpected'  => '1',
	);
	$unexpected_headers = stockland_agent_bridge_qa_headers( $unexpected_query, $secret );
	$unexpected_response = stockland_agent_bridge_qa_request( $service_user, $unexpected_query, $unexpected_headers );
	stockland_agent_bridge_qa_assert( 400 === stockland_agent_bridge_qa_status( $unexpected_response ), 'A signed request with an unsupported query key was not rejected.' );

	$non_scalar_query = array(
		'period' => array( '7d' ),
	);
	$non_scalar_headers = stockland_agent_bridge_qa_headers( $non_scalar_query, $secret );
	$non_scalar_response = stockland_agent_bridge_qa_request( $service_user, $non_scalar_query, $non_scalar_headers );
	stockland_agent_bridge_qa_assert( 400 === stockland_agent_bridge_qa_status( $non_scalar_response ), 'A signed request with a non-scalar query value was not rejected.' );

	WP_CLI::log( 'PASS valid HMAC, expiry, missing/invalid signature, replay, dedicated capability, active profile, location scope and aggregate-only response.' );
	WP_CLI::log( 'PASS bounded WordPress wp_options nonce cleanup (100 expired entries per request).' );
	WP_CLI::log( 'PASS PHP/Worker retail HMAC vector and WordPress-only inventory route HMAC vector.' );

	$qa_http_base_url = trim( (string) getenv( 'STOCKLAND_QA_HTTP_BASE_URL' ) );
	if ( '' !== $qa_http_base_url ) {
		$http_parts = wp_parse_url( $qa_http_base_url );
		stockland_agent_bridge_qa_assert(
			is_array( $http_parts )
				&& 'http' === ( $http_parts['scheme'] ?? '' )
				&& '127.0.0.1' === ( $http_parts['host'] ?? '' )
				&& 8080 === (int) ( $http_parts['port'] ?? 0 )
				&& empty( $http_parts['user'] )
				&& empty( $http_parts['pass'] )
				&& empty( $http_parts['query'] )
				&& empty( $http_parts['fragment'] ),
			'Application Password HTTP QA must target only the local disposable WordPress server.'
		);
		stockland_agent_bridge_qa_assert(
			function_exists( 'wp_is_application_passwords_supported' )
				&& wp_is_application_passwords_supported()
				&& class_exists( 'WP_Application_Passwords' ),
			'WordPress Application Passwords are not supported in the configured disposable local environment.'
		);
		$application_password_result = WP_Application_Passwords::create_new_application_password(
			$service_user,
			array( 'name' => 'Stockland disposable bridge integration' )
		);
		stockland_agent_bridge_qa_assert(
			is_array( $application_password_result )
				&& isset( $application_password_result[0], $application_password_result[1]['uuid'] ),
			'WordPress did not create a disposable Application Password for the scoped service account.'
		);
		$qa_application_password_user_id = $service_user;
		$qa_application_password_uuid   = (string) $application_password_result[1]['uuid'];
		$service_user_data               = get_userdata( $service_user );
		stockland_agent_bridge_qa_assert( $service_user_data instanceof WP_User, 'The disposable bridge service account could not be loaded.' );

		$http_retail_path = '/wp-json/stockland/v16/agent/insights/';
		$http_query = array( 'period' => '7d' );
		$http_query_string = http_build_query( $http_query, '', '&', PHP_QUERY_RFC3986 );
		$http_headers = stockland_agent_bridge_qa_headers( $http_query, $secret, null, null, null, null, $http_retail_path );
		$http_headers['Authorization'] = 'Basic ' . base64_encode( $service_user_data->user_login . ':' . $application_password_result[0] );
		$http_headers['Accept']        = 'application/json';
		$http_response = wp_remote_get(
			untrailingslashit( $qa_http_base_url ) . $http_retail_path . '?' . $http_query_string,
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'headers'     => $http_headers,
			)
		);
		stockland_agent_bridge_qa_assert(
			! is_wp_error( $http_response ),
			'WordPress Application Password HTTP request failed: ' . ( is_wp_error( $http_response ) ? $http_response->get_error_message() : '' )
		);
		$http_status   = (int) wp_remote_retrieve_response_code( $http_response );
		$http_location = (string) wp_remote_retrieve_header( $http_response, 'location' );
		$redirect_by   = (string) wp_remote_retrieve_header( $http_response, 'x-redirect-by' );
		stockland_agent_bridge_qa_assert(
			200 === $http_status,
			'Application Password Basic authentication did not authorize the signed retail insights route (HTTP ' . $http_status . '; Location: ' . $http_location . '; X-Redirect-By: ' . $redirect_by . ').'
		);
		$http_body = json_decode( wp_remote_retrieve_body( $http_response ), true );
		stockland_agent_bridge_qa_assert(
			is_array( $http_body ),
			'The HTTP Application Password response was not valid JSON (Content-Type: ' . (string) wp_remote_retrieve_header( $http_response, 'content-type' ) . '; body preview: ' . substr( wp_remote_retrieve_body( $http_response ), 0, 400 ) . ').'
		);
		$http_branch_ids = array_map(
			static function ( $row ) {
				return (int) ( $row['location_id'] ?? 0 );
			},
			(array) ( $http_body['branches'] ?? array() )
		);
		stockland_agent_bridge_qa_assert( array( $branch_one ) === $http_branch_ids, 'The HTTP Application Password response escaped the service account location scope.' );
		stockland_agent_bridge_qa_assert( ! array_key_exists( 'recent_sales', $http_body ), 'The HTTP retail insights response exposed recent individual sales.' );
		stockland_agent_bridge_qa_assert(
			isset( $http_body['agent_contract']['mode'] ) && 'READ_ONLY_AGGREGATES' === $http_body['agent_contract']['mode'],
			'The HTTP retail insights response did not declare aggregate-only mode.'
		);
		stockland_agent_bridge_qa_assert_no_private_keys( $http_body );
		WP_CLI::log( 'PASS WordPress Application Password HTTP Basic authentication, signed retail insights HMAC, branch scope and aggregate-only response.' );
	} else {
		WP_CLI::log( 'NOT RUN WordPress Application Password HTTP path: STOCKLAND_QA_HTTP_BASE_URL was not supplied.' );
	}
} finally {
	foreach ( $qa_inventory_reference_ids as $reference_id ) {
		$wpdb->delete( $transaction_table, array( 'reference_type' => 'UPGRADE_FIXTURE', 'reference_id' => $reference_id ), array( '%s', '%s' ) );
	}
	if ( '' !== $qa_inventory_requisition_id ) {
		$wpdb->delete( $stock_reservation_table, array( 'requisition_id' => $qa_inventory_requisition_id ), array( '%s' ) );
	}
	if ( '' !== $qa_inventory_sku ) {
		$wpdb->delete( $product_table, array( 'sku' => $qa_inventory_sku ), array( '%s' ) );
	}
	$wpdb->delete( $sales_table, array( 'sale_id' => $qa_sale_ids[0] ), array( '%s' ) );
	$wpdb->delete( $sales_table, array( 'sale_id' => $qa_sale_ids[1] ), array( '%s' ) );
	foreach ( $qa_user_ids as $qa_user_id ) {
		$wpdb->delete( $profile_table, array( 'wp_user_id' => (int) $qa_user_id ), array( '%d' ) );
		$wpdb->delete( $user_scope_table, array( 'wp_user_id' => (int) $qa_user_id ), array( '%d' ) );
	}
	if ( $qa_application_password_user_id > 0 && '' !== $qa_application_password_uuid && class_exists( 'WP_Application_Passwords' ) ) {
		WP_Application_Passwords::delete_application_password( $qa_application_password_user_id, $qa_application_password_uuid );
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
