<?php
/**
 * Disposable QA for same-host encrypted HR vault backup and recovery.
 *
 * @package Stockland_ERP
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) {
	exit( 'This recovery test must run through WP-CLI in a disposable WordPress installation.' );
}
if ( 'yes' !== getenv( 'STOCKLAND_DISPOSABLE_SITE' ) ) {
	WP_CLI::error( 'Refusing private-vault recovery QA outside an explicitly disposable WordPress site.' );
}
if ( ! class_exists( 'Stockland_HR_Private_Vault' ) ) {
	WP_CLI::error( 'The native Stockland private HR vault class is not loaded.' );
}

$mode          = (string) getenv( 'STOCKLAND_QA_VAULT_MODE' );
$manifest_path = (string) getenv( 'STOCKLAND_QA_VAULT_MANIFEST' );
$fixture       = 'Stockland ERP 16.2.18 private vault recovery QA fixture. Synthetic data only.';
$fixture_hash  = hash( 'sha256', $fixture );

$fail = static function ( $message ) {
	WP_CLI::error( $message );
};

$read_manifest = static function ( $path ) use ( $fail, $fixture_hash ) {
	if ( '' === $path || is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
		$fail( 'The private-vault QA manifest is missing or unsafe.' );
	}
	$data = json_decode( (string) file_get_contents( $path ), true );
	if (
		! is_array( $data )
		|| ! isset( $data['private_file_ref'], $data['sha256'] )
		|| ! is_string( $data['private_file_ref'] )
		|| ! preg_match( '/^hrv_[a-f0-9]{48}$/D', $data['private_file_ref'] )
		|| ! is_string( $data['sha256'] )
		|| ! hash_equals( $fixture_hash, $data['sha256'] )
	) {
		$fail( 'The private-vault QA manifest does not contain the expected synthetic reference and SHA-256.' );
	}
	return $data;
};

if ( ! defined( 'STOCKLAND_PRIVATE_VAULT_DIR' ) || ! is_string( STOCKLAND_PRIVATE_VAULT_DIR ) ) {
	$fail( 'The disposable native private-vault directory is not configured.' );
}

switch ( $mode ) {
	case 'create':
		$vault_path = (string) STOCKLAND_PRIVATE_VAULT_DIR;
		if ( ! str_starts_with( $vault_path, DIRECTORY_SEPARATOR ) || file_exists( $vault_path ) || is_link( $vault_path ) ) {
			$fail( 'The disposable private-vault root must be an unused absolute path before fixture creation.' );
		}
		$manifest_directory = realpath( dirname( $manifest_path ) );
		$web_root = realpath( ABSPATH );
		if (
			'' === $manifest_path
			|| is_link( $manifest_path )
			|| file_exists( $manifest_path )
			|| false === $manifest_directory
			|| ( false !== $web_root && ( $manifest_directory === $web_root || str_starts_with( $manifest_directory . DIRECTORY_SEPARATOR, rtrim( $web_root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) )
		) {
			$fail( 'The private-vault QA manifest must be a new file outside the public web root.' );
		}
		$stored = Stockland_HR_Private_Vault::store_content( $fixture, 'stockland-vault-recovery-qa.txt' );
		if ( is_wp_error( $stored ) ) {
			$fail( 'Native private-vault fixture creation failed: ' . $stored->get_error_code() );
		}
		$reference  = (string) ( $stored['private_file_ref'] ?? '' );
		$stored_hash = (string) ( $stored['file_sha256'] ?? '' );
		if ( ! preg_match( '/^hrv_[a-f0-9]{48}$/D', $reference ) || ! hash_equals( $fixture_hash, $stored_hash ) ) {
			$fail( 'The native private-vault fixture returned an invalid reference or hash.' );
		}
		$resolved = Stockland_HR_Private_Vault::resolve( $reference, $fixture_hash );
		if ( is_wp_error( $resolved ) ) {
			$fail( 'The freshly stored private-vault fixture could not be decrypted.' );
		}
		$plaintext = file_get_contents( $resolved['path'] );
		@unlink( $resolved['path'] );
		if (
			! is_string( $plaintext )
			|| ! hash_equals( $fixture_hash, hash( 'sha256', $plaintext ) )
			|| $plaintext !== $fixture
			|| empty( $resolved['encrypted_at_rest'] )
			|| 'AES-256-GCM-v2' !== ( $resolved['encryption_version'] ?? '' )
		) {
			$fail( 'The native private-vault fixture did not round-trip with AES-256-GCM and its expected hash.' );
		}
		$manifest = wp_json_encode(
			array(
				'private_file_ref' => $reference,
				'sha256'           => $fixture_hash,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		if ( ! is_string( $manifest ) || false === file_put_contents( $manifest_path, $manifest . PHP_EOL, LOCK_EX ) || ! @chmod( $manifest_path, 0600 ) ) {
			$fail( 'The synthetic private-vault recovery manifest could not be stored safely.' );
		}
		WP_CLI::log( 'PASS disposable native private-vault fixture stored as AES-256-GCM-v2 and SHA-256 verified.' );
		break;

	case 'expect-missing-key':
		$data = $read_manifest( $manifest_path );
		$resolved = Stockland_HR_Private_Vault::resolve( $data['private_file_ref'], $data['sha256'] );
		if ( ! is_wp_error( $resolved ) || 'hr_private_vault_key_missing' !== $resolved->get_error_code() ) {
			$fail( 'The private HR vault did not fail closed when its separate key backup was unavailable.' );
		}
		WP_CLI::log( 'PASS private-vault decryption failed closed when the matching key was removed.' );
		break;

	case 'verify':
		$data = $read_manifest( $manifest_path );
		$resolved = Stockland_HR_Private_Vault::resolve( $data['private_file_ref'], $data['sha256'] );
		if ( is_wp_error( $resolved ) ) {
			$fail( 'The restored private-vault fixture could not be decrypted with the recovered key.' );
		}
		$plaintext = file_get_contents( $resolved['path'] );
		$actual_hash = is_string( $plaintext ) ? hash( 'sha256', $plaintext ) : '';
		@unlink( $resolved['path'] );
		if (
			! is_string( $plaintext )
			|| $fixture !== $plaintext
			|| ! hash_equals( $data['sha256'], $actual_hash )
			|| empty( $resolved['encrypted_at_rest'] )
			|| 'AES-256-GCM-v2' !== ( $resolved['encryption_version'] ?? '' )
		) {
			$fail( 'The restored private-vault document failed plaintext, encryption-version or SHA-256 verification.' );
		}
		if ( true !== Stockland_HR_Private_Vault::delete( $data['private_file_ref'] ) ) {
			$fail( 'The synthetic disposable private-vault fixture could not be removed after verification.' );
		}
		WP_CLI::log( 'PASS restored private-vault ciphertext decrypted with the separately recovered key and matched the original SHA-256.' );
		break;

	default:
		$fail( 'Set STOCKLAND_QA_VAULT_MODE to create, expect-missing-key or verify.' );
}
