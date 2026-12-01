<?php
/**
 * Server-aware import regression: upload allowance follows runtime configuration, and multi-thousand-line
 * Daily POS intake is staged for reconciliation without a fixed application row ceiling or automatic posting.
 * Disposable site only; Branch Manager release remains the sole final business approval.
 */
require __DIR__ . '/lib.php';
global $wpdb;
$u = get_option( 'e2e_users', array() );
$p = $wpdb->prefix . 'stock_';
$today = current_time( 'Y-m-d' );
$failed = 0;
$check = static function ( $label, $ok, $detail = '' ) use ( &$failed ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $detail ? ' — ' . $detail : '' ) . PHP_EOL;
	if ( ! $ok ) { ++$failed; }
};
$run = strtoupper( substr( md5( (string) microtime( true ) ), 0, 5 ) );
$branch = 4;
$bm = mkuser( 'brmgr4r', 'subscriber', 'branch_manager', $branch );
( new WP_User( $bm ) )->set_role( Stockland_Roles::ROLE_BRANCH_MANAGER );
Stockland_Roles::sync_roles();

$runtime_upload_limit = (int) wp_max_upload_size();
$check( 'I1 XLSX upload allowance reflects WordPress/PHP runtime settings', $runtime_upload_limit === Stockland_XLSX::max_file_bytes(), (string) $runtime_upload_limit );
$check( 'I2 CSV upload allowance reflects WordPress/PHP runtime settings', $runtime_upload_limit === Stockland_CSV::max_file_bytes(), (string) $runtime_upload_limit );

$sku = 'CAP-' . $run;
$mk = call( 'POST', '/products', array( 'sku' => $sku, 'product_name' => 'Import Runtime Item', 'category' => 'Tops', 'unit' => 'PCS', 'purchase_cost' => '10.00', 'retail_price' => '20.00', 'wholesale_price' => '15.00' ), $u['mg'] );
$r = call( 'POST', '/pos-integrations/devices', array( 'device_name' => 'Till SR ' . $run, 'vendor' => 'T', 'model' => 'T1', 'connection_type' => 'API_PUSH', 'branch_location_id' => $branch ), $bm );
$device = (string) ( $r[1]['device']['device_id'] ?? '' );
$check( 'I3 test product and registered POS device were created', in_array( $mk[0], array( 200, 201 ), true ) && '' !== $device, 'product HTTP ' . $mk[0] . '; device HTTP ' . $r[0] );

$lines = array();
for ( $i = 1; $i <= 6000; $i++ ) {
	$lines[] = array( 'receipt_no' => 'SR-' . $run . '-' . $i, 'sku' => $sku, 'qty' => 1, 'unit_price' => 20, 'line_total' => 20, 'vat_amount' => 2.61 );
}
$body = array( 'pos_device_id' => $device, 'branch_location_id' => $branch, 'business_date' => $today, 'lines' => $lines );
$intake = call( 'POST', '/import/daily-sales/api', $body, $bm );
$job_id = (int) ( $intake[1]['job_id'] ?? $intake[1]['job']['id'] ?? 0 );
$check( 'I4 multi-thousand-line Daily POS intake is accepted by runtime capacity', in_array( $intake[0], array( 200, 201 ), true ) && $job_id > 0, 'HTTP ' . $intake[0] . ' ' . substr( wp_json_encode( $intake[1] ), 0, 180 ) );

if ( $job_id > 0 ) {
	$staged = (int) qv( "SELECT COUNT(*) FROM {$p}import_rows WHERE job_id={$job_id}" );
	$sales = (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'SR-{$run}-%'" );
	$status = (string) qv( "SELECT status FROM {$p}import_jobs WHERE id={$job_id}" );
	$check( 'I5 all source rows are staged and none are auto-posted', 6000 === $staged && 0 === $sales && in_array( $status, array( 'READY', 'PARTIAL' ), true ), "staged={$staged}; sales={$sales}; status={$status}" );
}
$check( 'I6 audit chain verifies after intake', ! empty( Stockland_Audit::verify_chain()['ok'] ) );
echo $failed ? "RESULT: FAIL ({$failed})\n" : "RESULT: PASS\n";
exit( $failed ? 1 : 0 );
