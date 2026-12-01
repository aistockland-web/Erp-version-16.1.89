<?php
/**
 * Capacity limits: the compact defaults are floors, a capacity profile may raise them, and a large Daily POS
 * batch (6,000 lines, above the compact 5,000 cap) stages through the same validation. Disposable site only.
 */
require __DIR__ . '/lib.php';
global $wpdb;
$u      = get_option( 'e2e_users', array() );
$p      = $wpdb->prefix . 'stock_';
$today  = current_time( 'Y-m-d' );
$failed = 0;
$check  = static function ( $label, $ok, $detail = '' ) use ( &$failed ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $detail ? ' — ' . $detail : '' ) . PHP_EOL;
	if ( ! $ok ) { ++$failed; }
};
$run    = strtoupper( substr( md5( (string) microtime( true ) ), 0, 5 ) );
$branch = 4;
$bm4    = mkuser( 'brmgr4c', 'subscriber', 'branch_manager', $branch );
( new WP_User( $bm4 ) )->set_role( Stockland_Roles::ROLE_BRANCH_MANAGER );
Stockland_Roles::sync_roles();

// Limits: with no capacity profile loaded the compact floors apply; with the overlay the active profile decides.
$prof   = class_exists( 'Stockland_Capacity' );
$rows_expect = $prof ? (int) Stockland_Capacity::value( 'max_import_rows' ) : 5000;
$mb_expect   = $prof ? (int) Stockland_Capacity::value( 'max_file_bytes' ) : 8 * 1024 * 1024;
$check( 'L1 import row ceiling follows the active profile (5,000 floor without one)', $rows_expect === Stockland_REST_Import_V16::max_import_rows() );
$check( 'L2 file ceiling follows the active profile (8 MB / 15,050 rows without one)', $mb_expect === Stockland_XLSX::max_file_bytes() && ( $prof || 15050 === Stockland_CSV::max_physical_rows() ) );
$lower = static function () { return 1; };
add_filter( 'stockland_import_max_rows', $lower );
$check( 'L3 a filter can never lower the floor', 5000 <= Stockland_REST_Import_V16::max_import_rows() );
remove_filter( 'stockland_import_max_rows', $lower );

// Product and device for the large batch.
$SKU = 'CAP-' . $run;
$mk  = call( 'POST', '/products', array( 'sku' => $SKU, 'product_name' => 'Capacity Item', 'category' => 'Tops', 'unit' => 'PCS', 'purchase_cost' => '10.00', 'retail_price' => '20.00', 'wholesale_price' => '15.00' ), $u['mg'] );
$r   = call( 'POST', '/pos-integrations/devices', array( 'device_name' => 'Till CAP ' . $run, 'vendor' => 'T', 'model' => 'T1', 'connection_type' => 'API_PUSH', 'branch_location_id' => $branch ), $bm4 );
$dev = (string) ( $r[1]['device']['device_id'] ?? '' );
$mk_lines = static function ( $n ) use ( $SKU, $run ) {
	$lines = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$lines[] = array( 'receipt_no' => 'C-' . $run . '-' . $i, 'sku' => $SKU, 'qty' => 1, 'unit_price' => 20, 'line_total' => 20, 'vat_amount' => 2.61 );
	}
	return $lines;
};
$body = array( 'pos_device_id' => $dev, 'branch_location_id' => $branch, 'business_date' => $today, 'lines' => $mk_lines( 6000 ) );
$deny = call( 'POST', '/import/daily-sales/api', $body, $bm4 );
$check( 'L4 6,000 lines are refused only when the ceiling is below them', $rows_expect < 6000 ? 413 === $deny[0] : in_array( $deny[0], array( 200, 201 ), true ), 'HTTP ' . $deny[0] );

// Full profile values, as registered by the overlay's Stockland_Capacity.
$raise = static function () { return 100000; };
add_filter( 'stockland_import_max_rows', $raise );
$ok = in_array( $deny[0], array( 200, 201 ), true ) ? $deny : call( 'POST', '/import/daily-sales/api', $body, $bm4 );
$job = (int) ( $ok[1]['job_id'] ?? $ok[1]['job']['id'] ?? 0 );
$check( 'L5 the raised ceiling stages 6,000 lines', in_array( $ok[0], array( 200, 201 ), true ) && $job > 0, 'HTTP ' . $ok[0] . ' ' . substr( wp_json_encode( $ok[1] ), 0, 160 ) );
$rows = (int) qv( "SELECT COUNT(*) FROM {$p}import_rows WHERE job_id=$job" );
$check( 'L6 all 6,000 rows are staged, none posted', 6000 === $rows && 0 === (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'C-$run-%'" ), (string) $rows );
$check( 'L7 audit chain still verifies', ! empty( Stockland_Audit::verify_chain()['ok'] ) );
remove_filter( 'stockland_import_max_rows', $raise );
echo $failed ? "RESULT: FAIL ($failed)\n" : "RESULT: PASS\n";
exit( $failed ? 1 : 0 );
