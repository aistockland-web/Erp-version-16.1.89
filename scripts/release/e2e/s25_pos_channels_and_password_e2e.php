<?php
/**
 * POS intake channels (API push, WiFi, Bluetooth) and password management, asserted end to end in-process.
 * Disposable site only. API intake must stage through the same validation as a file upload and never post.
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
$ok_s = static function ( $res ) { return in_array( $res[0], array( 200, 201 ), true ); };
$run  = strtoupper( substr( md5( (string) microtime( true ) ), 0, 5 ) );
$SKU  = 'POS.API-' . $run;
$branch = 4; // Mexico
$bm4 = mkuser( 'brmgr4', 'subscriber', 'branch_manager', $branch );
$se4 = mkuser( 'sales4', 'subscriber', 'sales_employee', $branch );
( new WP_User( $bm4 ) )->set_role( Stockland_Roles::ROLE_BRANCH_MANAGER );
( new WP_User( $se4 ) )->set_role( Stockland_Roles::ROLE_SALES_EMPLOYEE );
Stockland_Roles::sync_roles();

$mk = call( 'POST', '/products', array( 'sku' => $SKU, 'product_name' => 'API Intake Shirt', 'category' => 'Tops', 'unit' => 'PCS', 'purchase_cost' => '200.00', 'retail_price' => '350.00', 'wholesale_price' => '300.00' ), $u['mg'] );
$check( 'A1 test product exists', $ok_s( $mk ), (string) $mk[0] );

// Opening stock at the branch (a real ledger movement) so the released sale has stock to relieve.
$seed = Stockland_Ledger::record( $branch, $SKU, 'ADJUSTMENT', 10, 'E2E_SEED', 'S25-' . $run, $today, $u['mg'], 'S25-' . $run . '-1' );
$check( 'A2 opening stock of 10 recorded at the branch', false !== $seed && 10.0 === (float) qv( "SELECT COALESCE(SUM(physical_qty),0) FROM {$p}balances WHERE sku='$SKU' AND location_id=$branch" ) );

// ---------- registry: new patterns ----------
$cat   = call( 'GET', '/pos-integrations/adapters', array(), $bm4 );
$codes = array_column( (array) ( $cat[1]['connection_patterns'] ?? array() ), 'code' );
$check( 'B1 adapter catalogue lists API_PUSH, WIFI and BLUETOOTH', 3 === count( array_intersect( array( 'API_PUSH', 'WIFI', 'BLUETOOTH' ), $codes ) ), implode( ',', $codes ) );
$dev = array();
foreach ( array( 'API_PUSH', 'WIFI', 'BLUETOOTH' ) as $t ) {
	$r = call( 'POST', '/pos-integrations/devices', array( 'device_name' => 'Till ' . $t . ' ' . $run, 'vendor' => 'TestVendor', 'model' => 'T1', 'connection_type' => $t, 'branch_location_id' => $branch ), $bm4 );
	$d = $r[1]['device'] ?? array();
	$check( 'B2 ' . $t . ' device registers as NOT_CONNECTED with framework available', $ok_s( $r ) && 'NOT_CONNECTED' === ( $d['connection_status'] ?? '' ) && $t === ( $d['connection_type'] ?? '' ), $r[0] . ' ' . wp_json_encode( $r[1] ) );
	$dev[ $t ] = (string) ( $d['device_id'] ?? '' );
}
$bad = call( 'POST', '/pos-integrations/devices', array( 'device_name' => 'x', 'vendor' => 'x', 'connection_type' => 'ZIGBEE', 'branch_location_id' => $branch ), $bm4 );
$check( 'B3 an unknown transport is refused', 400 === $bad[0] );
$sec = call( 'POST', '/pos-integrations/devices', array( 'device_name' => 'x', 'vendor' => 'x', 'connection_type' => 'WIFI', 'branch_location_id' => $branch, 'api_key' => 'abc' ), $bm4 );
$check( 'B4 credentials in registration are refused', 400 === $sec[0] );

// ---------- API intake ----------
$payload = array(
	'pos_device_id'      => $dev['API_PUSH'],
	'branch_location_id' => $branch,
	'business_date'      => $today,
	'lines'              => array(
		array( 'receipt_no' => 'R-' . $run . '-1', 'sku' => $SKU, 'qty' => 2, 'unit_price' => 350, 'line_total' => 700, 'vat_amount' => 91.30 ),
		array( 'receipt_no' => 'R-' . $run . '-2', 'sku' => $SKU, 'qty' => 1, 'unit_price' => 350, 'line_total' => 350, 'vat_amount' => 45.65 ),
	),
);
$stock0 = (float) qv( "SELECT COALESCE(SUM(physical_qty),0) FROM {$p}balances WHERE sku='$SKU'" );  // 10
$jobs0  = (int) qv( "SELECT COUNT(*) FROM {$p}import_jobs WHERE import_type='DAILY_SALES'" );
$api    = call( 'POST', '/import/daily-sales/api', $payload, $se4 );
$job    = (int) ( $api[1]['job_id'] ?? 0 );
$check( 'C1 Sales Employee API push stages a job', $ok_s( $api ) && $job > 0 && 'API' === ( $api[1]['intake_channel'] ?? '' ), $api[0] . ' ' . substr( wp_json_encode( $api[1] ), 0, 300 ) );
$st = (string) qv( "SELECT status FROM {$p}import_jobs WHERE id=$job" );
$check( 'C2 the staged job is not posted and not in error', ! in_array( $st, array( 'POSTED', 'ERROR', 'CANCELLED' ), true ), $st );
$check( 'C3 both lines were staged', 2 === (int) qv( "SELECT COUNT(*) FROM {$p}import_rows WHERE job_id=$job" ), (string) qv( "SELECT COUNT(*) FROM {$p}import_rows WHERE job_id=$job" ) );
$check( 'C4 API intake changed no stock and posted no sale', $stock0 === (float) qv( "SELECT COALESCE(SUM(physical_qty),0) FROM {$p}balances WHERE sku='$SKU'" ) && 0 === (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'R-$run-%'" ) );
$again = call( 'POST', '/import/daily-sales/api', $payload, $se4 );
$check( 'C5 replaying the identical payload returns the existing job, no duplicate', $ok_s( $again ) && ! empty( $again[1]['existing_job'] ) && $jobs0 + 1 === (int) qv( "SELECT COUNT(*) FROM {$p}import_jobs WHERE import_type='DAILY_SALES'" ) );
$aud = (int) qv( "SELECT COUNT(*) FROM {$p}audit_logs WHERE action='DAILY_POS_INTAKE' AND reference='IMPORT-$job'" );
$check( 'C6 the intake channel is in the audit chain', $aud >= 1, (string) $aud );
$rel = call( 'POST', '/import/daily-sales/commit', array( 'job_id' => $job ), $se4 );
$check( 'C7 a Sales Employee cannot release the API-staged job', ! $ok_s( $rel ), 'HTTP ' . $rel[0] );

// ---------- server-side commit (WP-CLI worker, no HTTP time limit) ----------
$wp  = 'wp --allow-root --path=' . escapeshellarg( ABSPATH );
$cli = static function ( $cmd ) use ( $wp ) { $out = array(); exec( $wp . ' ' . $cmd . ' 2>&1', $out, $code ); return array( $code, implode( "\n", $out ) ); };
$deny_cli = $cli( 'stockland import-commit ' . $job . ' --type=daily' );
$check( 'G1 the CLI refuses to release without an acting ERP user', 0 !== $deny_cli[0] && false !== stripos( $deny_cli[1], '--user' ), $deny_cli[1] );
$se_cli = $cli( 'stockland import-commit ' . $job . ' --type=daily --user=' . $se4 );
$check( 'G2 a Sales Employee cannot release through the CLI either (same authority rules)', 0 !== $se_cli[0] && 'POSTED' !== qv( "SELECT status FROM {$p}import_jobs WHERE id=$job" ), substr( $se_cli[1], 0, 200 ) );
$bm_cli = $cli( 'stockland import-commit ' . $job . ' --type=daily --user=' . $bm4 );
$jst    = (string) qv( "SELECT status FROM {$p}import_jobs WHERE id=$job" );
$check( 'G3 the Branch Manager releases the API-staged job through the server-side worker', 0 === $bm_cli[0] && 'POSTED' === $jst, $jst . ' ' . substr( $bm_cli[1], -260 ) );
$check( 'G4 the sale lines exist and stock moved by 3 units', 2 <= (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'R-$run-%'" ) && abs( (float) qv( "SELECT COALESCE(SUM(physical_qty),0) FROM {$p}balances WHERE sku='$SKU'" ) - ( $stock0 - 3 ) ) < 0.005, (string) qv( "SELECT COALESCE(SUM(physical_qty),0) FROM {$p}balances WHERE sku='$SKU'" ) );
$again_cli = $cli( 'stockland import-commit ' . $job . ' --type=daily --user=' . $bm4 );
$check( 'G5 re-running the worker on a posted job is a safe no-op', 0 === $again_cli[0] && 2 <= (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'R-$run-%'" ) && 2 === (int) qv( "SELECT COUNT(*) FROM {$p}sales WHERE external_receipt_no LIKE 'R-$run-%'" ), substr( $again_cli[1], -200 ) );
$h = $cli( 'stockland health' );
$check( 'G6 wp stockland health verifies the audit chain', false !== strpos( $h[1], 'Audit chain: OK' ), substr( $h[1], 0, 200 ) );

// ---------- API refusals ----------
$neg = static function ( $label, $mut, $uid, $codes_ok = array( 400, 403, 409, 413 ) ) use ( $payload, $check ) {
	$b = $mut( $payload );
	$r = call( 'POST', '/import/daily-sales/api', $b, $uid );
	$check( $label, in_array( $r[0], $codes_ok, true ), 'HTTP ' . $r[0] . ' ' . substr( wp_json_encode( $r[1] ), 0, 160 ) );
};
$neg( 'D1 missing device is refused', function ( $b ) { unset( $b['pos_device_id'] ); return $b; }, $se4 );
$neg( 'D2 bad business date is refused', function ( $b ) { $b['business_date'] = '28/11/2026'; return $b; }, $se4 );
$neg( 'D3 empty lines are refused', function ( $b ) { $b['lines'] = array(); return $b; }, $se4 );
$neg( 'D4 a line without sku is refused', function ( $b ) { unset( $b['lines'][0]['sku'] ); return $b; }, $se4 );
$neg( 'D5 non-numeric qty is refused', function ( $b ) { $b['lines'][0]['qty'] = 'two'; return $b; }, $se4 );
$neg( 'D6 credentials inside the payload are refused', function ( $b ) { $b['api_key'] = 'k'; return $b; }, $se4 );
$neg( 'D7 another branch is refused for a branch-scoped employee', function ( $b ) { $b['branch_location_id'] = 3; return $b; }, $se4 );
$neg( 'D8 a Warehouse Manager may not use Daily POS intake', function ( $b ) { return $b; }, $u['wm'] );
$ukn = $payload; $ukn['lines'][0]['sku'] = 'NO.SUCH-' . $run; $ukn['lines'][1]['receipt_no'] = 'R-' . $run . '-9';
$unk = call( 'POST', '/import/daily-sales/api', $ukn, $se4 );
$ukjob = (int) ( $unk[1]['job_id'] ?? 0 );
$check( 'D9 an unknown SKU is staged for correction, never posted', 0 === $ukjob || ! in_array( (string) qv( "SELECT status FROM {$p}import_jobs WHERE id=$ukjob" ), array( 'POSTED' ), true ), 'HTTP ' . $unk[0] );
if ( $ukjob > 0 ) { call( 'POST', "/import/jobs/$ukjob/cancel", array(), $se4 ); }

// ---------- manual-file channels ----------
$ch = call( 'POST', '/import/daily-sales/preview', array(), $se4, array( 'intake_channel' => 'ZIGBEE' ) );
$check( 'E1 an unknown intake channel is refused', 400 === $ch[0] && 'intake_channel_invalid' === ( $ch[1]['code'] ?? '' ), 'HTTP ' . $ch[0] );
foreach ( array( 'BLUETOOTH_TRANSFER', 'WIFI_TRANSFER' ) as $c ) {
	$r = call( 'POST', '/import/daily-sales/preview', array(), $se4, array( 'intake_channel' => $c ) );
	$check( 'E2 channel ' . $c . ' is accepted (then asks for the file)', 'intake_channel_invalid' !== ( $r[1]['code'] ?? '' ) );
}

// ---------- password management ----------
$pw_user = mkuser( 'pwuser' . $run, 'subscriber', 'sales_employee', $branch );
( new WP_User( $pw_user ) )->set_role( Stockland_Roles::ROLE_SALES_EMPLOYEE );
Stockland_Roles::sync_roles();
$old_hash = (string) get_userdata( $pw_user )->user_pass;
$short = call( 'POST', "/app/users/$pw_user", array( 'role' => 'stockland_sales_employee', 'branch_location_id' => $branch, 'location_ids' => array( $branch ), 'password' => 'short' ), $u['mg'] );
$check( 'F1 a too-short admin reset is refused and nothing changes', 400 === $short[0] && $old_hash === (string) get_userdata( $pw_user )->user_pass, 'HTTP ' . $short[0] );
$set = call( 'POST', "/app/users/$pw_user", array( 'role' => 'stockland_sales_employee', 'branch_location_id' => $branch, 'location_ids' => array( $branch ), 'password' => 'New-Reset-Pass-' . $run ), $u['mg'] );
clean_user_cache( $pw_user );
$check( 'F2 admin reset really changes the password (was silently ignored before)', $ok_s( $set ) && ! empty( $set[1]['password_changed'] ) && wp_check_password( 'New-Reset-Pass-' . $run, get_userdata( $pw_user )->user_pass, $pw_user ), 'HTTP ' . $set[0] );
$check( 'F3 the old password no longer works', ! wp_check_password( 'Pw!pwuser' . $run . '12345', get_userdata( $pw_user )->user_pass, $pw_user ) );
$check( 'F4 the reset is audited without the secret', 1 <= (int) qv( "SELECT COUNT(*) FROM {$p}audit_logs WHERE action='USER_PASSWORD_RESET' AND reference='USER-$pw_user'" ) && 0 === (int) qv( "SELECT COUNT(*) FROM {$p}audit_logs WHERE CONCAT_WS(' ',reason,old_value,new_value) LIKE '%New-Reset-Pass-$run%'" ) );
$keep = call( 'POST', "/app/users/$pw_user", array( 'role' => 'stockland_sales_employee', 'branch_location_id' => $branch, 'location_ids' => array( $branch ), 'password' => '' ), $u['mg'] );
clean_user_cache( $pw_user );
$check( 'F5 an empty password field leaves the password unchanged', $ok_s( $keep ) && wp_check_password( 'New-Reset-Pass-' . $run, get_userdata( $pw_user )->user_pass, $pw_user ) );
$deny = call( 'POST', "/app/users/$pw_user", array( 'role' => 'stockland_sales_employee', 'password' => 'Hijack-Pass-12345' ), $se4 );
$check( 'F6 a Sales Employee cannot reset anyone\'s password', ! $ok_s( $deny ) );
$wrong = call( 'POST', '/app/me/password', array( 'current_password' => 'wrong-current', 'new_password' => 'Another-New-Pass-1' ), $pw_user );
$check( 'F7 self-service change needs the correct current password', 403 === $wrong[0] );
$weak = call( 'POST', '/app/me/password', array( 'current_password' => 'New-Reset-Pass-' . $run, 'new_password' => 'tiny' ), $pw_user );
$check( 'F8 self-service change enforces the length rule', 400 === $weak[0] );
$same = call( 'POST', '/app/me/password', array( 'current_password' => 'New-Reset-Pass-' . $run, 'new_password' => 'New-Reset-Pass-' . $run ), $pw_user );
$check( 'F9 self-service change refuses re-using the same password', 400 === $same[0] );
$own = call( 'POST', '/app/me/password', array( 'current_password' => 'New-Reset-Pass-' . $run, 'new_password' => 'Own-Chosen-Pass-' . $run ), $pw_user );
clean_user_cache( $pw_user );
$check( 'F10 self-service change succeeds and takes effect', $ok_s( $own ) && wp_check_password( 'Own-Chosen-Pass-' . $run, get_userdata( $pw_user )->user_pass, $pw_user ), 'HTTP ' . $own[0] );
$check( 'F11 the change is audited', 1 <= (int) qv( "SELECT COUNT(*) FROM {$p}audit_logs WHERE action='USER_PASSWORD_CHANGED' AND reference='USER-$pw_user'" ) );
wp_set_current_user( 0 );
$anon = rest_do_request( new WP_REST_Request( 'POST', '/stockland/v16/app/me/password' ) );
$check( 'F12 anonymous callers cannot change a password', in_array( $anon->get_status(), array( 401, 403 ), true ), 'HTTP ' . $anon->get_status() );
// role change through the same editor still works
$role = call( 'POST', "/app/users/$pw_user", array( 'role' => 'stockland_branch_manager', 'branch_location_id' => $branch, 'location_ids' => array( $branch ) ), $u['mg'] );
$check( 'F13 the Edit User role change applies to ERP profile and WordPress role', $ok_s( $role ) && 'branch_manager' === qv( "SELECT role FROM {$p}users WHERE wp_user_id=$pw_user" ) && in_array( Stockland_Roles::ROLE_BRANCH_MANAGER, (array) get_userdata( $pw_user )->roles, true ), 'HTTP ' . $role[0] );

$v = Stockland_Audit::verify_chain();
$check( 'Z1 audit chain still verifies', ! empty( $v['ok'] ) );
echo $failed ? "RESULT FAIL ($failed)\n" : "RESULT PASS\n";
exit( $failed ? 1 : 0 );
