<?php
/**
 * Owner-approved ERP SOP catalogue, revision history and server-side Word delivery.
 *
 * General SOP revisions are Owner-published directly. They do not use the separate
 * legal-evidence or employee-document maker/checker workflows. WordPress revisions
 * retain every prior version; every publication and download is ERP-audited.
 *
 * @package Stockland_ERP
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Stockland_REST_SOP_Library extends Stockland_REST_Base {
	const POST_TYPE = 'stockland_sop_doc';
	const META_CODE = '_stockland_sop_code';
	const META_VERSION = '_stockland_sop_version';

	public function __construct() {
		add_action( 'init', array( $this, 'register_document_type' ), 12 );
		add_action( 'stockland_register_rest_routes', array( $this, 'register_routes' ) );
	}

	/** Registers private revision-enabled content storage without a WordPress admin editor. */
	public function register_document_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => 'Stockland ERP controlled documents',
					'singular_name' => 'Stockland ERP controlled document',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'query_var'           => false,
				'rewrite'             => false,
				'has_archive'         => false,
				'supports'            => array( 'title', 'editor', 'revisions', 'author' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/** Registers controlled SOP routes. */
	public function register_routes() {
		register_rest_route( self::NAMESPACE_V1, '/hr/sops', array(
			'methods' => 'GET', 'callback' => array( $this, 'list_sops' ), 'permission_callback' => array( $this, 'can_view_sops' ),
		) );
		register_rest_route( self::NAMESPACE_V1, '/hr/sops/(?P<code>STK-ERP-SOP-[0-9]{3})/content', array(
			'methods' => 'GET', 'callback' => array( $this, 'get_content' ), 'permission_callback' => array( $this, 'can_view_sops' ),
		) );
		register_rest_route( self::NAMESPACE_V1, '/hr/sops/(?P<code>STK-ERP-SOP-[0-9]{3})/revise', array(
			'methods' => 'POST', 'callback' => array( $this, 'revise' ), 'permission_callback' => array( $this, 'can_edit_sops' ),
		) );
		register_rest_route( self::NAMESPACE_V1, '/hr/sops/(?P<code>STK-ERP-SOP-[0-9]{3})/history', array(
			'methods' => 'GET', 'callback' => array( $this, 'history' ), 'permission_callback' => array( $this, 'can_view_sops' ),
		) );
		register_rest_route( self::NAMESPACE_V1, '/hr/sops/(?P<code>STK-ERP-SOP-[0-9]{3})/restore', array(
			'methods' => 'POST', 'callback' => array( $this, 'restore' ), 'permission_callback' => array( $this, 'can_edit_sops' ),
		) );
		register_rest_route( self::NAMESPACE_V1, '/hr/sops/(?P<code>STK-ERP-SOP-[0-9]{3})/download', array(
			'methods' => 'GET', 'callback' => array( $this, 'download_sop' ), 'permission_callback' => array( $this, 'can_view_sops' ),
		) );
	}

	/** HR/Payroll roles can read controlled procedures. */
	public function can_view_sops() {
		if ( current_user_can( 'manage_options' ) || Stockland_Authority::can_view_hr() || Stockland_Authority::can_view_payroll() ) {
			return true;
		}
		return new WP_Error( 'stockland_sop_forbidden', 'HR or Payroll viewing permission is required.', array( 'status' => 403 ) );
	}

	/** Only the active Stockland Owner can publish a new SOP revision. */
	public function can_edit_sops() {
		if ( Stockland_Authority::is_owner() && Stockland_Authority::can_manage_hr() ) {
			return true;
		}
		return new WP_Error( 'stockland_sop_owner_required', 'The active Stockland Owner profile is required to revise and publish an approved SOP.', array( 'status' => 403 ) );
	}

	/** Loads the bundled SOP manifest. */
	private function manifest() {
		$path = trailingslashit( STOCKLAND_PLUGIN_DIR ) . 'resources/erp-sops/manifest.json';
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'stockland_sop_manifest_unavailable', 'The ERP SOP catalogue is not installed.', array( 'status' => 503 ) );
		}
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bundled, read-only plugin manifest.
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || empty( $data['documents'] ) || ! is_array( $data['documents'] ) ) {
			return new WP_Error( 'stockland_sop_manifest_invalid', 'The ERP SOP catalogue manifest could not be verified.', array( 'status' => 503 ) );
		}
		return $data;
	}

	/** Returns a manifest entry by exact SOP code. */
	private function document_definition( $code ) {
		$data = $this->manifest();
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		foreach ( $data['documents'] as $doc ) {
			if ( is_array( $doc ) && isset( $doc['id'] ) && hash_equals( (string) $doc['id'], (string) $code ) ) {
				return $doc;
			}
		}
		return null;
	}

	/** Verifies and decodes one PHP-guarded DOCX payload. */
	private function resolve_document_file( $doc ) {
		if ( ! is_array( $doc ) || empty( $doc['file'] ) || empty( $doc['sha256'] ) || empty( $doc['download_filename'] ) ) {
			return new WP_Error( 'stockland_sop_entry_invalid', 'The SOP catalogue entry is incomplete.', array( 'status' => 503 ) );
		}
		$payload_name = (string) $doc['file'];
		$download_name = (string) $doc['download_filename'];
		if ( ! preg_match( '/\Apayloads\/STK_ERP_SOP_[0-9]{3}(?:_[A-Za-z0-9_-]+)?\.php\z/i', $payload_name ) ||
			! preg_match( '/\ASTK_ERP_SOP_[0-9]{3}(?:_[A-Za-z0-9_-]+)?\.docx\z/i', $download_name ) ||
			! preg_match( '/\A[a-f0-9]{64}\z/i', (string) $doc['sha256'] ) ) {
			return new WP_Error( 'stockland_sop_entry_invalid', 'The SOP payload or integrity reference is invalid.', array( 'status' => 503 ) );
		}
		$root = realpath( trailingslashit( STOCKLAND_PLUGIN_DIR ) . 'resources/erp-sops' );
		$file = $root ? realpath( $root . DIRECTORY_SEPARATOR . $payload_name ) : false;
		if ( ! $root || ! $file || 0 !== strpos( $file, $root . DIRECTORY_SEPARATOR ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return new WP_Error( 'stockland_sop_file_missing', 'The controlled SOP payload is not available.', array( 'status' => 404 ) );
		}
		$encoded = include $file;
		$contents = is_string( $encoded ) ? base64_decode( $encoded, true ) : false;
		if ( ! is_string( $contents ) || '' === $contents ) {
			return new WP_Error( 'stockland_sop_payload_invalid', 'The SOP document could not be decoded.', array( 'status' => 503 ) );
		}
		$actual = hash( 'sha256', $contents );
		if ( ! is_string( $actual ) || ! hash_equals( strtolower( (string) $doc['sha256'] ), strtolower( $actual ) ) ||
			( isset( $doc['bytes'] ) && (int) $doc['bytes'] !== strlen( $contents ) ) ) {
			return new WP_Error( 'stockland_sop_hash_mismatch', 'The SOP document failed its integrity check; download blocked.', array( 'status' => 409 ) );
		}
		return array( 'contents' => $contents, 'filename' => $download_name, 'sha256' => $actual, 'bytes' => strlen( $contents ) );
	}

	/** Finds a hidden WordPress document by SOP code. */
	private function find_document_post( $code ) {
		$posts = get_posts( array(
			'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 1,
			'meta_key' => self::META_CODE, 'meta_value' => $code, 'orderby' => 'ID', 'order' => 'ASC',
			'suppress_filters' => true, 'no_found_rows' => true, 'update_post_meta_cache' => true,
		) );
		return $posts ? $posts[0] : null;
	}

	/** Converts source DOCX text into safe editable HTML. */
	private function text_to_html( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$out = '';
		$table = array();
		$flush_table = static function () use ( &$table, &$out ) {
			if ( ! $table ) { return; }
			$out .= '<table><tbody>';
			foreach ( $table as $row ) {
				$out .= '<tr>';
				foreach ( $row as $cell ) { $out .= '<td>' . esc_html( $cell ) . '</td>'; }
				$out .= '</tr>';
			}
			$out .= '</tbody></table>';
			$table = array();
		};
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) { $flush_table(); continue; }
			if ( '|' === substr( $line, 0, 1 ) && '|' === substr( $line, -1 ) ) {
				$cells = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
				if ( ! preg_match( '/^\s*:?-{3,}/', (string) reset( $cells ) ) ) { $table[] = $cells; }
				continue;
			}
			$flush_table();
			if ( 0 === strpos( $line, '# ' ) ) { $out .= '<h1>' . esc_html( substr( $line, 2 ) ) . '</h1>'; }
			elseif ( 0 === strpos( $line, '## ' ) ) { $out .= '<h2>' . esc_html( substr( $line, 3 ) ) . '</h2>'; }
			elseif ( preg_match( '/^(?:[-*•])\s+(.+)$/u', $line, $match ) ) { $out .= '<ul><li>' . esc_html( $match[1] ) . '</li></ul>'; }
			else { $out .= '<p>' . esc_html( $line ) . '</p>'; }
		}
		$flush_table();
		return $out;
	}

	/** Seeds one Owner-approved bundled SOP into the revision-enabled ERP store. */
	private function seed_document( $doc ) {
		$code = sanitize_text_field( (string) ( $doc['id'] ?? '' ) );
		$existing = $this->find_document_post( $code );
		if ( $existing ) { return (int) $existing->ID; }
		$file = $this->resolve_document_file( $doc );
		if ( is_wp_error( $file ) ) { return $file; }
		if ( ! class_exists( 'Stockland_HR_Document_Text' ) || ! Stockland_HR_Document_Text::docx_supported() ) {
			return new WP_Error( 'stockland_sop_editor_unavailable', 'The server needs PHP ZipArchive and DOM support to initialise editable Word SOPs.', array( 'status' => 503 ) );
		}
		$temp = wp_tempnam( $file['filename'] );
		if ( ! $temp ) { return new WP_Error( 'stockland_sop_temp_failed', 'A temporary file could not be created to read the bundled SOP.', array( 'status' => 503 ) ); }
		$written = file_put_contents( $temp, $file['contents'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary source DOCX is removed immediately after extraction.
		$extracted = false !== $written ? Stockland_HR_Document_Text::extract( $temp, 'docx' ) : array( 'editable' => false, 'text' => '' );
		@unlink( $temp );
		if ( empty( $extracted['editable'] ) || ! isset( $extracted['text'] ) ) {
			return new WP_Error( 'stockland_sop_extract_failed', 'The source Word document could not be converted into editable Amharic/Unicode text.', array( 'status' => 503 ) );
		}
		$now = current_time( 'mysql' );
		$post_id = wp_insert_post( wp_slash( array(
			'post_type' => self::POST_TYPE, 'post_status' => 'publish',
			'post_title' => sanitize_text_field( (string) ( $doc['title'] ?? $code ) ),
			'post_name' => sanitize_title( $code ), 'post_content' => $this->text_to_html( $extracted['text'] ),
			'post_author' => get_current_user_id(), 'post_date' => $now,
		) ), true );
		if ( is_wp_error( $post_id ) || (int) $post_id < 1 ) {
			return is_wp_error( $post_id ) ? $post_id : new WP_Error( 'stockland_sop_seed_failed', 'The approved SOP could not be added to the ERP document library.', array( 'status' => 500 ) );
		}
		update_post_meta( $post_id, self::META_CODE, $code );
		update_post_meta( $post_id, self::META_VERSION, '1.0' );
		update_post_meta( $post_id, '_stockland_sop_owner', sanitize_text_field( (string) ( $doc['owner'] ?? 'Stockland Owner' ) ) );
		update_post_meta( $post_id, '_stockland_sop_language', 'am-ET' );
		update_post_meta( $post_id, '_stockland_sop_approved_by', get_current_user_id() );
		update_post_meta( $post_id, '_stockland_sop_approved_at', $now );
		$audit_ok = class_exists( 'Stockland_Audit' ) && Stockland_Audit::log(
			get_current_user_id(), null, 'ERP_SOP_INITIALISED', $code, 1, null, '1.0',
			'Owner-approved SOP added to the ERP document editor and revision history.', $code, null
		);
		if ( ! $audit_ok ) {
			wp_delete_post( (int) $post_id, true );
			return new WP_Error( 'stockland_sop_seed_audit_failed', 'The SOP was not initialised because its ERP audit event could not be recorded.', array( 'status' => 503 ) );
		}
		return (int) $post_id;
	}

	/** Ensures all bundled SOPs have an editable copy on the Owner's first visit. */
	private function ensure_seeded_documents( $data ) {
		$errors = array();
		foreach ( $data['documents'] as $doc ) {
			if ( ! is_array( $doc ) || empty( $doc['id'] ) ) { continue; }
			$result = $this->seed_document( $doc );
			if ( is_wp_error( $result ) ) { $errors[] = array( 'code' => (string) $doc['id'], 'message' => $result->get_error_message() ); }
		}
		return $errors;
	}

	/** Maps SOP identifiers to filter groups. */
	private function category_for_code( $code ) {
		preg_match( '/(\d{3})$/', (string) $code, $m );
		$n = isset( $m[1] ) ? (int) $m[1] : 0;
		if ( $n <= 4 ) { return 'Governance & data'; }
		if ( $n <= 9 ) { return 'Warehouse & inventory'; }
		if ( $n <= 12 ) { return 'Retail & wholesale'; }
		if ( $n <= 16 ) { return 'Procurement & finance'; }
		if ( $n <= 20 ) { return 'Management & reporting'; }
		if ( $n <= 23 ) { return 'HR & payroll'; }
		return 'Audit & security';
	}

	/** Lists Owner-approved procedures and initialises editable records on the Owner's first visit. */
	public function list_sops() {
		$data = $this->manifest();
		if ( is_wp_error( $data ) ) { return $data; }
		$seed_errors = Stockland_Authority::is_owner() ? $this->ensure_seeded_documents( $data ) : array();
		$items = array();
		$seen = array();
		foreach ( $data['documents'] as $doc ) {
			if ( ! is_array( $doc ) || empty( $doc['id'] ) || ! preg_match( '/\ASTK-ERP-SOP-[0-9]{3}\z/', (string) $doc['id'] ) || isset( $seen[ $doc['id'] ] ) ) { continue; }
			$seen[ $doc['id'] ] = true;
			$post = $this->find_document_post( (string) $doc['id'] );
			$items[] = array(
				'id' => sanitize_text_field( $doc['id'] ),
				'title' => sanitize_text_field( $post ? $post->post_title : ( $doc['title'] ?? $doc['id'] ) ),
				'owner' => sanitize_text_field( $doc['owner'] ?? 'Stockland process owner' ),
				'approver' => 'Stockland Owner',
				'version' => $post ? (string) get_post_meta( $post->ID, self::META_VERSION, true ) : '1.0',
				'status' => 'APPROVED', 'language' => 'am-ET',
				'category' => $this->category_for_code( (string) $doc['id'] ),
				'summary' => sanitize_text_field( $doc['summary'] ?? '' ),
				'downloadable' => true,
				'editable' => Stockland_Authority::is_owner() && (bool) $post,
				'history_count' => $post ? count( wp_get_post_revisions( $post->ID ) ) : 0,
			);
		}
		return rest_ensure_response( array(
			'items' => $items, 'count' => count( $items ), 'status' => 'APPROVED', 'seed_errors' => $seed_errors,
			'note' => 'Owner-approved ERP policies and SOPs. The Owner publishes revisions directly; each saved version is retained and audited. Employee contracts and confidential personnel files remain in the separate private HR document library.',
		) );
	}

	/** Sanitises the editor to a small document-safe HTML vocabulary. */
	private function sanitise_document_html( $html ) {
		$allowed = array(
			'p' => array(), 'br' => array(), 'h1' => array(), 'h2' => array(), 'h3' => array(),
			'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'u' => array(),
			'ul' => array(), 'ol' => array(), 'li' => array(), 'blockquote' => array(), 'hr' => array(),
			'div' => array(), 'table' => array(), 'thead' => array(), 'tbody' => array(), 'tr' => array(),
			'th' => array(), 'td' => array( 'colspan' => true, 'rowspan' => true ),
		);
		return trim( wp_kses( (string) $html, $allowed ) );
	}

	/** Converts safe editor HTML to Unicode text for the server-side DOCX generator. */
	private function document_html_to_text( $html ) {
		$text = (string) $html;
		$text = preg_replace( '~</h1>~i', "\n", $text );
		$text = preg_replace( '~</h2>~i', "\n", $text );
		$text = preg_replace( '~<h1[^>]*>~i', '# ', $text );
		$text = preg_replace( '~<h2[^>]*>~i', '## ', $text );
		$text = preg_replace( '~<li[^>]*>~i', '• ', $text );
		$text = preg_replace( '~</li>~i', "\n", $text );
		$text = preg_replace( '~</t[dh]>~i', "\t", $text );
		$text = preg_replace( '~</tr>~i', "\n", $text );
		$text = preg_replace( '~<br\s*/?>~i', "\n", $text );
		$text = preg_replace( '~</(p|div|blockquote|table|ul|ol)>~i', "\n", $text );
		$text = wp_strip_all_tags( $text, false );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/u", "\n", $text );
		$text = preg_replace( "/\n{3,}/u", "\n\n", $text );
		return Stockland_HR_Document_Text::normalise( $text );
	}

	/** Reads current content, or the immutable bundled v1.0 source before Owner initialisation. */
	public function get_content( $request ) {
		$code = sanitize_text_field( (string) $request['code'] );
		$doc = $this->document_definition( $code );
		if ( is_wp_error( $doc ) ) { return $doc; }
		if ( ! $doc ) { return new WP_Error( 'stockland_sop_not_found', 'The requested ERP SOP was not found.', array( 'status' => 404 ) ); }
		$post = $this->find_document_post( $code );
		if ( $post ) {
			return rest_ensure_response( array(
				'id' => $code, 'title' => $post->post_title,
				'content_html' => $this->sanitise_document_html( $post->post_content ),
				'version' => (string) get_post_meta( $post->ID, self::META_VERSION, true ),
				'status' => 'APPROVED', 'language' => (string) get_post_meta( $post->ID, '_stockland_sop_language', true ),
				'editable' => Stockland_Authority::is_owner(),
				'message' => 'This is the current Owner-approved revision. Saving a new version publishes it immediately and preserves the previous version in history.',
			) );
		}
		$file = $this->resolve_document_file( $doc );
		if ( is_wp_error( $file ) ) { return $file; }
		$temp = wp_tempnam( $file['filename'] );
		if ( ! $temp ) { return new WP_Error( 'stockland_sop_temp_failed', 'The SOP source file could not be opened for reading.', array( 'status' => 503 ) ); }
		$written = file_put_contents( $temp, $file['contents'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary source DOCX is removed immediately after extraction.
		$extracted = $written !== false && class_exists( 'Stockland_HR_Document_Text' ) ? Stockland_HR_Document_Text::extract( $temp, 'docx' ) : array( 'editable' => false );
		@unlink( $temp );
		if ( empty( $extracted['editable'] ) ) { return new WP_Error( 'stockland_sop_extract_failed', 'The Amharic Word document could not be read on this server.', array( 'status' => 503 ) ); }
		return rest_ensure_response( array(
			'id' => $code, 'title' => sanitize_text_field( $doc['title'] ?? $code ),
			'content_html' => $this->text_to_html( $extracted['text'] ), 'version' => '1.0',
			'status' => 'APPROVED', 'language' => 'am-ET', 'editable' => false,
			'message' => 'The approved source Word document is readable. The Owner opens the ERP library once to initialise its editable, version-controlled record.',
		) );
	}

	/** Saves the next Owner-published version with optimistic locking and an audit-chain event. */
	private function save_revision( $post, $html, $expected_version, $note ) {
		$code = (string) get_post_meta( $post->ID, self::META_CODE, true );
		$current_version = (string) get_post_meta( $post->ID, self::META_VERSION, true );
		if ( '' === $current_version ) { $current_version = '1.0'; }
		if ( '' === $expected_version || ! hash_equals( $current_version, $expected_version ) ) {
			return new WP_Error( 'stockland_sop_version_conflict', 'This SOP has changed since it was opened. Refresh it before saving.', array( 'status' => 409 ) );
		}
		$html = $this->sanitise_document_html( $html );
		if ( '' === $html || '' === trim( $this->document_html_to_text( $html ) ) ) {
			return new WP_Error( 'stockland_sop_empty', 'A document revision cannot be empty.', array( 'status' => 400 ) );
		}
		$text = $this->document_html_to_text( $html );
		if ( strlen( $html ) > 1000000 || strlen( $text ) > Stockland_HR_Document_Text::MAX_CHARS ) {
			return new WP_Error( 'stockland_sop_too_large', 'The document exceeds the supported editor size.', array( 'status' => 400 ) );
		}
		if ( hash_equals( hash( 'sha256', $this->document_html_to_text( $post->post_content ) ), hash( 'sha256', $text ) ) ) {
			return new WP_Error( 'stockland_sop_no_changes', 'No document changes were detected.', array( 'status' => 409 ) );
		}
		$new_version = preg_match( '/^(\d+)\.(\d+)$/', $current_version, $m ) ? ( (int) $m[1] . '.' . ( (int) $m[2] + 1 ) ) : '1.1';
		$note = sanitize_textarea_field( (string) $note );
		if ( false === Stockland_DB::execute_query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'stockland_sop_transaction_failed', 'The document revision transaction could not start.', array( 'status' => 500 ) );
		}
		$updated = wp_update_post( wp_slash( array(
			'ID' => (int) $post->ID, 'post_content' => $html, 'post_status' => 'publish',
		) ), true );
		if ( is_wp_error( $updated ) || (int) $updated !== (int) $post->ID ) {
			Stockland_DB::execute_query( 'ROLLBACK' );
			clean_post_cache( $post->ID );
			return is_wp_error( $updated ) ? $updated : new WP_Error( 'stockland_sop_revision_failed', 'The new SOP revision could not be saved.', array( 'status' => 500 ) );
		}
		$now = current_time( 'mysql' );
		update_post_meta( $post->ID, self::META_VERSION, $new_version );
		update_post_meta( $post->ID, '_stockland_sop_approved_by', get_current_user_id() );
		update_post_meta( $post->ID, '_stockland_sop_approved_at', $now );
		update_post_meta( $post->ID, '_stockland_sop_last_revision_note', $note );
		$revisions = wp_get_post_revisions( $post->ID, array( 'order' => 'DESC' ) );
		if ( $revisions ) {
			$latest = reset( $revisions );
			if ( $latest instanceof WP_Post ) { update_post_meta( $latest->ID, self::META_VERSION, $current_version ); }
		}
		$audit_ok = class_exists( 'Stockland_Audit' ) && Stockland_Audit::log(
			get_current_user_id(), null, 'ERP_SOP_REVISED', $code, 1, $current_version, $new_version,
			'' !== $note ? $note : 'Owner published an approved ERP SOP revision.', $code, null
		);
		if ( ! $audit_ok || false === Stockland_DB::execute_query( 'COMMIT' ) ) {
			Stockland_DB::execute_query( 'ROLLBACK' );
			clean_post_cache( $post->ID );
			return new WP_Error( 'stockland_sop_audit_failed', 'The new version was not published because its audit record could not be committed.', array( 'status' => 503 ) );
		}
		clean_post_cache( $post->ID );
		return array( 'id' => $code, 'post_id' => (int) $post->ID, 'version' => $new_version, 'status' => 'APPROVED', 'message' => 'The new Owner-approved SOP version is published. Previous versions remain in document history.' );
	}

	/** Publishes an edited SOP immediately as the next approved version. */
	public function revise( $request ) {
		$code = sanitize_text_field( (string) $request['code'] );
		$doc = $this->document_definition( $code );
		if ( is_wp_error( $doc ) ) { return $doc; }
		if ( ! $doc ) { return new WP_Error( 'stockland_sop_not_found', 'The requested ERP SOP was not found.', array( 'status' => 404 ) ); }
		$post = $this->find_document_post( $code );
		if ( ! $post ) {
			$seeded = $this->seed_document( $doc );
			if ( is_wp_error( $seeded ) ) { return $seeded; }
			$post = get_post( (int) $seeded );
		}
		$payload = $request->get_json_params();
		$payload = is_array( $payload ) ? $payload : array();
		$result = $this->save_revision( $post, (string) ( $payload['content_html'] ?? '' ), sanitize_text_field( (string) ( $payload['expected_version'] ?? '' ) ), (string) ( $payload['revision_note'] ?? '' ) );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** Lists the current version and retained superseded revisions. */
	public function history( $request ) {
		$code = sanitize_text_field( (string) $request['code'] );
		$post = $this->find_document_post( $code );
		if ( ! $post ) { return rest_ensure_response( array( 'id' => $code, 'items' => array( array( 'version' => '1.0', 'status' => 'APPROVED', 'current' => true ) ) ) ); }
		$items = array( array(
			'version' => (string) get_post_meta( $post->ID, self::META_VERSION, true ),
			'date' => get_post_modified_time( 'c', true, $post ),
			'author' => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'status' => 'APPROVED', 'current' => true, 'revision_id' => 0,
		) );
		foreach ( wp_get_post_revisions( $post->ID, array( 'order' => 'DESC' ) ) as $revision ) {
			$items[] = array(
				'version' => (string) ( get_post_meta( $revision->ID, self::META_VERSION, true ) ?: 'Previous revision' ),
				'date' => get_post_modified_time( 'c', true, $revision ),
				'author' => get_the_author_meta( 'display_name', (int) $revision->post_author ),
				'status' => 'SUPERSEDED', 'current' => false, 'revision_id' => (int) $revision->ID,
			);
		}
		return rest_ensure_response( array( 'id' => $code, 'items' => array_slice( $items, 0, 30 ) ) );
	}

	/** Restores an earlier snapshot by publishing its content as a new version. */
	public function restore( $request ) {
		$code = sanitize_text_field( (string) $request['code'] );
		$post = $this->find_document_post( $code );
		if ( ! $post ) { return new WP_Error( 'stockland_sop_not_found', 'The SOP has no saved revision history yet.', array( 'status' => 404 ) ); }
		$payload = $request->get_json_params();
		$revision_id = is_array( $payload ) ? absint( $payload['revision_id'] ?? 0 ) : 0;
		$revision = $revision_id ? wp_get_post_revision( $revision_id ) : false;
		if ( ! $revision || (int) $revision->post_parent !== (int) $post->ID ) {
			return new WP_Error( 'stockland_sop_revision_invalid', 'The selected version does not belong to this SOP.', array( 'status' => 400 ) );
		}
		$expected = sanitize_text_field( (string) ( $payload['expected_version'] ?? '' ) );
		$note = 'Owner restored revision ' . sanitize_text_field( (string) get_post_meta( $revision_id, self::META_VERSION, true ) );
		$result = $this->save_revision( $post, (string) $revision->post_content, $expected, $note );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/** Streams a server-generated DOCX for revisions or the original integrity-checked DOCX at v1.0. */
	public function download_sop( $request ) {
		$code = sanitize_text_field( (string) $request['code'] );
		$doc = $this->document_definition( $code );
		if ( is_wp_error( $doc ) ) { return $doc; }
		if ( ! $doc ) { return new WP_Error( 'stockland_sop_not_found', 'The requested ERP SOP was not found.', array( 'status' => 404 ) ); }
		$post = $this->find_document_post( $code );
		$version = $post ? (string) get_post_meta( $post->ID, self::META_VERSION, true ) : '1.0';
		if ( ! $post || '1.0' === $version ) {
			$file = $this->resolve_document_file( $doc );
			if ( is_wp_error( $file ) ) { return $file; }
			$contents = $file['contents'];
			$filename = $file['filename'];
			$sha256 = $file['sha256'];
		} else {
			if ( ! class_exists( 'Stockland_HR_Document_Text' ) ) {
				return new WP_Error( 'stockland_sop_docx_unavailable', 'The server-side Word document generator is unavailable.', array( 'status' => 503 ) );
			}
			$contents = Stockland_HR_Document_Text::build_docx( $this->document_html_to_text( $post->post_content ) );
			if ( is_wp_error( $contents ) ) { return $contents; }
			$filename = sanitize_file_name( pathinfo( (string) $doc['download_filename'], PATHINFO_FILENAME ) . '_v' . $version . '.docx' );
			$sha256 = hash( 'sha256', $contents );
		}
		if ( headers_sent() ) { return new WP_Error( 'stockland_sop_headers_sent', 'The document response could not be prepared.', array( 'status' => 500 ) ); }
		if ( ! class_exists( 'Stockland_Audit' ) || ! Stockland_DB::table_exists( Stockland_DB::table( 'audit_logs' ) ) ) {
			return new WP_Error( 'stockland_sop_audit_unavailable', 'The ERP audit log is unavailable; the document was not served.', array( 'status' => 503 ) );
		}
		$logged = Stockland_Audit::log( get_current_user_id(), null, 'ERP_SOP_DOWNLOAD', $code, 1, null, $sha256, 'Owner-approved ERP SOP downloaded (' . $version . ').', $code, null );
		if ( ! $logged ) { return new WP_Error( 'stockland_sop_audit_failed', 'The download event could not be recorded; the document was not served.', array( 'status' => 503 ) ); }
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $contents ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary DOCX response.
		exit;
	}
}
