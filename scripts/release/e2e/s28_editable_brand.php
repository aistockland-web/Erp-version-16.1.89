<?php
/**
 * Company identity is editable from Settings: name, short name, tagline and an uploaded logo replace the defaults
 * everywhere the ERP shows its identity; a non-owner cannot change them; bad logos are refused. Disposable site only.
 */
require __DIR__ . '/lib.php';
$u      = get_option( 'e2e_users', array() );
$failed = 0;
$check  = static function ( $label, $ok, $detail = '' ) use ( &$failed ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( $detail ? ' — ' . $detail : '' ) . PHP_EOL;
	if ( ! $ok ) { ++$failed; }
};
$owner = (int) ( $u['ow2'] ?? 1 );

$check( 'B1 default identity is available before any edit', '' !== Stockland_Brand::name() && '' !== Stockland_Brand::logo_url() );
list( $s ) = call( 'POST', '/app/settings', array( 'business_name' => 'Acme Trading PLC', 'brand_short_name' => 'Acme', 'tagline' => 'Quality you can count' ), $owner );
$check( 'B2 owner saves company name, short name and tagline', 200 === $s, 'HTTP ' . $s );
$check( 'B3 brand resolves to the saved values', 'Acme Trading PLC' === Stockland_Brand::name() && 'Acme' === Stockland_Brand::short_name() && 'Acme Trading PLC ERP' === Stockland_Brand::product_name() );
$check( 'B4 brand payload reaches the browser configuration', 'Acme Trading PLC' === ( Stockland_Brand::payload()['name'] ?? '' ) );
$other = mkuser( 'brandbr1', 'subscriber', 'branch_manager', 4 );
( new WP_User( $other ) )->set_role( Stockland_Roles::ROLE_BRANCH_MANAGER );
list( $s ) = call( 'POST', '/app/settings', array( 'business_name' => 'Hijack' ), $other );
$check( 'B5 a branch manager cannot change the company identity', in_array( $s, array( 401, 403 ), true ) && 'Acme Trading PLC' === Stockland_Brand::name(), 'HTTP ' . $s );

// Logo: a real PNG is accepted; a text file renamed to .png is refused.
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
$tmp = wp_tempnam( 'logo.png' );
file_put_contents( $tmp, $png );
$req = new WP_REST_Request( 'POST', '/stockland/v16/app/brand/logo' );
$req->set_file_params( array( 'logo' => array( 'name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $png ) ) ) );
wp_set_current_user( $owner );
$res = rest_do_request( $req );
$check( 'B6 owner uploads a PNG logo', 200 === $res->get_status(), 'HTTP ' . $res->get_status() );
$check( 'B7 the uploaded logo replaces the bundled default', Stockland_Brand::has_custom_logo() && false === strpos( Stockland_Brand::logo_url(), 'stockland-logo.jpg' ) );

$bad = wp_tempnam( 'fake.png' );
file_put_contents( $bad, 'not an image' );
$req = new WP_REST_Request( 'POST', '/stockland/v16/app/brand/logo' );
$req->set_file_params( array( 'logo' => array( 'name' => 'fake.png', 'type' => 'image/png', 'tmp_name' => $bad, 'error' => 0, 'size' => 12 ) ) );
$res = rest_do_request( $req );
$check( 'B8 a non-image renamed to .png is refused', 400 === $res->get_status(), 'HTTP ' . $res->get_status() );

 // The server must measure the temporary file rather than trusting multipart metadata.
$oversized       = wp_tempnam( 'oversized.png' );
$oversized_bytes = Stockland_Brand::MAX_LOGO_BYTES + 1;
$written         = is_string( $oversized ) ? file_put_contents( $oversized, str_repeat( 'x', $oversized_bytes ) ) : false;
$check( 'B8a oversized-logo test fixture is prepared', $oversized_bytes === $written );
if ( $oversized_bytes === $written ) {
	$req = new WP_REST_Request( 'POST', '/stockland/v16/app/brand/logo' );
	$req->set_file_params( array( 'logo' => array( 'name' => 'oversized.png', 'type' => 'image/png', 'tmp_name' => $oversized, 'error' => 0, 'size' => 12 ) ) );
	$res = rest_do_request( $req );
	$check( 'B8b oversized logo is refused using measured bytes despite a forged small size', 400 === $res->get_status(), 'HTTP ' . $res->get_status() );
}
if ( is_string( $oversized ) && is_file( $oversized ) ) {
	wp_delete_file( $oversized );
}
$svg = wp_tempnam( 'x.svg' );
file_put_contents( $svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>' );
$req = new WP_REST_Request( 'POST', '/stockland/v16/app/brand/logo' );
$req->set_file_params( array( 'logo' => array( 'name' => 'x.svg', 'type' => 'image/svg+xml', 'tmp_name' => $svg, 'error' => 0, 'size' => 60 ) ) );
$res = rest_do_request( $req );
$check( 'B9 SVG (script-capable) logos are refused', 400 === $res->get_status(), 'HTTP ' . $res->get_status() );

$req = new WP_REST_Request( 'DELETE', '/stockland/v16/app/brand/logo' );
$res = rest_do_request( $req );
$check( 'B10 owner restores the default logo', 200 === $res->get_status() && ! Stockland_Brand::has_custom_logo() );
$audit = (int) qv( "SELECT COUNT(*) FROM {$wpdb->prefix}stock_audit_logs WHERE reason LIKE 'Company logo%'" );
$check( 'B11 logo replace and reset are both audited', $audit >= 2, 'rows=' . $audit );

call( 'POST', '/app/settings', array( 'business_name' => Stockland_Brand::DEFAULT_NAME, 'brand_short_name' => '', 'tagline' => Stockland_Brand::DEFAULT_TAGLINE ), $owner );
echo $failed ? "FAILED: $failed" . PHP_EOL : 'ALL PASS' . PHP_EOL;
exit( $failed ? 1 : 0 );
