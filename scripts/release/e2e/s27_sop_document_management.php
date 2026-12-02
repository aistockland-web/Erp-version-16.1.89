<?php
/**
 * Owner-approved ERP SOP document management: Amharic editor, server-side DOCX and revision history.
 *
 * SYNTHETIC / DISPOSABLE SITE ONLY. Uses the existing encrypted HR vault with a temporary key
 * and removes its SOP rows/files after assertions. The append-only audit events are retained.
 * Run after s16_payroll_cycle.php and s18_hr_library_edit.php.
 */
if ( 'yes' !== getenv( 'STOCKLAND_DISPOSABLE_SITE' ) ) {
	fwrite( STDERR, "Refusing to run: set STOCKLAND_DISPOSABLE_SITE=yes\n" );
	exit( 2 );
}
$home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
if ( ! in_array( DB_HOST, array( '127.0.0.1', 'localhost', '::1', '127.0.0.1:3306', 'localhost:3306' ), true )
	|| ! in_array( $home_host, array( '127.0.0.1', 'localhost', '::1' ), true ) ) {
	fwrite( STDERR, "Refusing to run: WordPress home and DB must be loopback/disposable.\n" );
	exit( 2 );
}
require_once __DIR__ . '/lib.php';
if ( ! class_exists( 'Stockland_REST_SOP_Library' ) || ! Stockland_HR::is_schema_ready() ) {
	fwrite( STDERR, "Run s16_payroll_cycle.php first; the HR resource schema must be ready.\n" );
	exit( 2 );
}
$vault_dir = rtrim( sys_get_temp_dir(), '/' ) . '/stockland-s27-sop-vault-' . bin2hex( random_bytes( 6 ) );
if ( ! defined( 'STOCKLAND_PRIVATE_VAULT_KEY' ) ) {
	define( 'STOCKLAND_PRIVATE_VAULT_KEY', bin2hex( random_bytes( 32 ) ) );
}
if ( ! defined( 'STOCKLAND_PRIVATE_VAULT_DIR' ) ) {
	define( 'STOCKLAND_PRIVATE_VAULT_DIR', $vault_dir );
}
$mg = get_user_by( 'login', 'pay-mgmt' );
$mg = $mg ? (int) $mg->ID : (int) mkuser( 'pay-mgmt', 'subscriber', 'management' );
$clerk = get_user_by( 'login', 's27-clerk' );
$clerk = $clerk ? (int) $clerk->ID : (int) mkuser( 's27-clerk', 'subscriber', 'sales_employee' );
global $wpdb;
$table = Stockland_DB::table( 'hr_resources' );
$fail = 0;
$pass = 0;
$cleanup = function () use ( $table, $vault_dir ) {
	global $wpdb;
	$rows = Stockland_DB::read_results(
		$wpdb->prepare( "SELECT id,private_file_ref FROM %i WHERE resource_type='SOP'", $table ),
		ARRAY_A
	);
	foreach ( (array) $rows as $row ) {
		if ( ! empty( $row['private_file_ref'] ) ) {
			Stockland_HR_Private_Vault::delete( (string) $row['private_file_ref'] );
		}
		Stockland_DB::delete_record( $table, array( 'id' => (int) $row['id'] ) );
	}
	if ( is_dir( $vault_dir ) && false !== strpos( $vault_dir, '/stockland-s27-sop-vault-' ) ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $vault_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $entry ) {
			$entry->isDir() ? @rmdir( $entry->getPathname() ) : @unlink( $entry->getPathname() );
		}
		@rmdir( $vault_dir );
	}
};
register_shutdown_function( $cleanup );
$ok = function ( $label, $condition, $detail = '' ) use ( &$fail, &$pass ) {
	if ( $condition ) {
		++$pass;
		echo "PASS $label\n";
	} else {
		++$fail;
		echo "FAIL $label" . ( '' !== $detail ? ' :: ' . $detail : '' ) . "\n";
	}
	return (bool) $condition;
};

$manifest_path = STOCKLAND_PLUGIN_DIR . 'resources/erp-sops/manifest.json';
$manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
$expected = is_array( $manifest['documents'] ?? null ) ? count( $manifest['documents'] ) : 0;
$ok( 'owner-approved manifest contains 24 procedures', 24 === $expected, 'count=' . $expected );
$ok( 'manifest approval state is explicit', 'APPROVED' === ( $manifest['status'] ?? '' ) && 'APPROVED' === ( $manifest['owner_approval']['status'] ?? '' ) );

$listed = call( 'GET', '/hr/sops', array(), $mg );
$items = is_array( $listed[1]['items'] ?? null ) ? $listed[1]['items'] : array();
$ok( 'HR SOP library imports all 24 approved documents', 200 === $listed[0] && $expected === count( $items ), wp_json_encode( $listed[1] ) );
$ok( 'the catalogue no longer labels Owner-approved SOPs as drafts', 24 === count( array_filter( $items, static function ( $item ) { return 'APPROVED' === ( $item['status'] ?? '' ); } ) ) );
$first = null;
foreach ( $items as $item ) {
	if ( 'STK-ERP-SOP-001' === ( $item['id'] ?? '' ) ) {
		$first = $item;
		break;
	}
}
$ok( 'SOP list exposes edit and server-download actions to HR managers', is_array( $first ) && ! empty( $first['editable'] ) && ! empty( $first['downloadable'] ) );

$opened = call( 'GET', '/hr/sops/STK-ERP-SOP-001/content', array(), $mg );
$text = (string) ( $opened[1]['text'] ?? '' );
$ok( 'Amharic SOP opens as editable Unicode text', 200 === $opened[0] && ! empty( $opened[1]['editable'] ) && 1 === preg_match( '/[\x{1200}-\x{137F}]/u', $text ), substr( $text, 0, 100 ) );
$ok( 'the original Word version remains identified', 'docx' === ( $opened[1]['format'] ?? '' ) && 'APPROVED' === ( $opened[1]['status'] ?? '' ) );

$edited = $text . "\n\n## S27 Revision\nየሰነድ ማሻሻያ ሙከራ።\n**Amharic and English formatting**\n\n| ርዕስ | መግለጫ |\n| --- | --- |\n| ሁኔታ | ተፈትሿል |";
$revision = call(
	'POST',
	'/hr/sops/STK-ERP-SOP-001/revise',
	array(
		'title'        => (string) ( $opened[1]['title'] ?? 'SOP 001' ),
		'version_label'=> '1.1',
		'content'      => $edited,
	),
	$mg
);
$ok( 'HR manager publishes the next approved SOP version without another approval step', 200 === $revision[0] && 'APPROVED' === ( $revision[1]['status'] ?? '' ) && '1.1' === ( $revision[1]['version_label'] ?? '' ), wp_json_encode( $revision[1] ) );
$new_id = (int) ( $revision[1]['id'] ?? 0 );
$base = Stockland_DB::read_row( $wpdb->prepare( "SELECT * FROM %i WHERE resource_type='SOP' AND resource_code=%s", $table, 'STK-ERP-SOP-001' ), ARRAY_A );
$new = $new_id ? Stockland_DB::read_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $table, $new_id ), ARRAY_A ) : null;
$ok( 'previous approved version is retained as SUPERSEDED', is_array( $base ) && 'SUPERSEDED' === $base['status'] && is_array( $new ) && (int) $new['supersedes_resource_id'] === (int) $base['id'] );
$ok( 'revision document is stored encrypted in the HR private vault', is_array( $new ) && ! is_wp_error( Stockland_HR_Private_Vault::resolve( $new['private_file_ref'], $new['file_sha256'] ) ) );

$history = call( 'GET', '/hr/sops/STK-ERP-SOP-001/history', array(), $mg );
$versions = is_array( $history[1]['items'] ?? null ) ? $history[1]['items'] : array();
$ok( 'version history contains both the original and new version', 200 === $history[0] && 2 === count( $versions ), wp_json_encode( $history[1] ) );
$latest = call( 'GET', '/hr/sops/STK-ERP-SOP-001/content', array(), $mg );
$latest_text = (string) ( $latest[1]['text'] ?? '' );
$ok( 'the latest approved revision round-trips Amharic and English', 200 === $latest[0] && false !== strpos( $latest_text, 'Amharic and English formatting' ) && 1 === preg_match( '/[\x{1200}-\x{137F}]/u', $latest_text ) );
$ok( 'DOCX revision preserves a Word table and Unicode content', false !== strpos( $latest_text, '| ርዕስ | መግለጫ |' ) && false !== strpos( $latest_text, 'የሰነድ ማሻሻያ' ) );

$resolved = is_array( $new ) ? Stockland_HR_Private_Vault::resolve( $new['private_file_ref'], $new['file_sha256'] ) : null;
$zip = new ZipArchive();
$word_ok = false;
if ( ! is_wp_error( $resolved ) && is_array( $resolved ) ) {
	$word_ok = true === $zip->open( $resolved['path'] );
	if ( $word_ok ) {
		$word_ok = false !== $zip->locateName( 'word/document.xml' );
		$zip->close();
	}
}
$ok( 'server-generated revision is a real DOCX package', $word_ok );

$unauthorized = call( 'POST', '/hr/sops/STK-ERP-SOP-001/revise', array( 'version_label' => '1.2', 'content' => 'Unauthorized change' ), $clerk );
$ok( 'non-HR employee cannot publish SOP revisions', in_array( $unauthorized[0], array( 401, 403 ), true ), wp_json_encode( $unauthorized[1] ) );
$duplicate = call( 'POST', '/hr/sops/STK-ERP-SOP-001/revise', array( 'version_label' => '1.1', 'content' => $edited . "\nchanged" ), $mg );
$ok( 'an already-used version label cannot be reused', 400 === $duplicate[0], wp_json_encode( $duplicate[1] ) );

$event_count = (int) Stockland_DB::read_var( $wpdb->prepare(
	"SELECT COUNT(*) FROM %i WHERE action IN ('ERP_SOP_REVISION_PUBLISHED','ERP_SOP_VERSION_SUPERSEDED') AND reference LIKE %s",
	Stockland_DB::table( 'audit_logs' ),
	$wpdb->esc_like( 'STK-ERP-SOP-001' ) . '%'
) );
$ok( 'SOP publication and supersession are audit-recorded', $event_count >= 2, 'events=' . $event_count );

$cleanup();
echo ( $fail ? "RESULT FAIL ($fail failed, $pass passed)\n" : "RESULT PASS ($pass assertions)\n" );
exit( $fail ? 1 : 0 );
