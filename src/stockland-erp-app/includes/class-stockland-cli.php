<?php
/**
 * Server-side operations for hosts with a real shell and cron (VM, container, VPS).
 *
 * Nothing here posts on its own: every command runs as an explicit ERP user (--user=ID) so Branch Manager
 * release authority, branch scope, locks and the audit chain apply exactly as they do through the web UI.
 * On shared hosting without WP-CLI these commands are simply not registered and the browser path is unchanged.
 *
 * @package Stockland_ERP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Stockland server-side operations.
	 */
	class Stockland_CLI_Commands {

		/**
		 * Commits a staged import job to completion without browser or HTTP time limits.
		 *
		 * ## OPTIONS
		 *
		 * <job_id>
		 * : Staged import job id.
		 *
		 * --user=<id>
		 * : ERP user acting as the releasing authority (Branch Manager for Daily POS, Management for Product Master).
		 *
		 * [--type=<type>]
		 * : daily or product.
		 * ---
		 * default: daily
		 * options:
		 *   - daily
		 *   - product
		 * ---
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc Associative arguments.
		 * @return void
		 */
		public function import_commit( $args, $assoc ) {
			$job_id = (int) ( $args[0] ?? 0 );
			$type   = (string) ( $assoc['type'] ?? 'daily' );
			if ( $job_id < 1 || ! in_array( $type, array( 'daily', 'product' ), true ) ) {
				WP_CLI::error( 'Usage: wp stockland import-commit <job_id> --user=<id> [--type=daily|product]' );
			}
			if ( get_current_user_id() < 1 ) {
				WP_CLI::error( 'Pass --user=<id>: the release is made under that user\'s authority.' );
			}
			$route    = 'daily' === $type ? '/stockland/v16/import/daily-sales/commit' : '/stockland/v16/import/products/commit';
			$stalled  = 0;
			$last     = -1;
			$max_loop = 100000;
			for ( $i = 0; $i < $max_loop; $i++ ) {
				$request = new WP_REST_Request( 'POST', $route );
				$request->set_header( 'content-type', 'application/json' );
				$request->set_body( wp_json_encode( array( 'job_id' => $job_id ) ) );
				$request->set_param( 'job_id', $job_id );
				$response = rest_do_request( $request );
				$data     = (array) $response->get_data();
				if ( $response->is_error() ) {
					WP_CLI::error( 'Commit stopped: ' . (string) ( $data['message'] ?? 'unknown error' ) . ' (HTTP ' . $response->get_status() . '). Already-committed chunks stay committed and the job can be resumed.' );
				}
				$status    = (string) ( $data['status'] ?? ( $data['job']['status'] ?? '' ) );
				$processed = (int) ( $data['processed_rows'] ?? ( $data['job']['processed_rows'] ?? 0 ) );
				WP_CLI::log( sprintf( 'job %d: %s, processed %d, remaining %s', $job_id, $status, $processed, isset( $data['remaining'] ) ? (string) (int) $data['remaining'] : '-' ) );
				if ( 'POSTED' === $status ) {
					WP_CLI::success( 'Job ' . $job_id . ' is POSTED.' );
					return;
				}
				$stalled = $processed === $last ? $stalled + 1 : 0;
				$last    = $processed;
				if ( $stalled >= 3 ) {
					WP_CLI::error( 'No progress after 3 attempts (status ' . $status . '). Check the job in the Daily POS queue; nothing was force-posted.' );
				}
			}
			WP_CLI::error( 'Loop limit reached; run the command again to resume.' );
		}

		/**
		 * Verifies the audit hash chain and reports stuck import jobs. Exit code 1 when anything needs attention.
		 *
		 * ## EXAMPLES
		 *
		 *     wp stockland health
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc Associative arguments.
		 * @return void
		 */
		public function health( $args, $assoc ) {
			global $wpdb;
			$bad   = 0;
			$chain = Stockland_Audit::verify_chain();
			if ( empty( $chain['ok'] ) ) {
				WP_CLI::warning( 'Audit chain verification FAILED.' );
				++$bad;
			} else {
				WP_CLI::log( 'Audit chain: OK' );
			}
			$jobs  = Stockland_DB::table( 'import_jobs' );
			$stuck = (int) Stockland_DB::read_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('PARTIAL','READY') AND updated_at < (NOW() - INTERVAL 1 DAY)", $jobs ) );
			WP_CLI::log( 'Import jobs waiting more than 24h: ' . $stuck );
			$pending = (int) Stockland_DB::read_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('PARTIAL')", $jobs ) );
			if ( $pending > 0 ) {
				WP_CLI::warning( $pending . ' partially committed job(s): resume with wp stockland import-commit.' );
				++$bad;
			}
			if ( $bad ) {
				WP_CLI::halt( 1 );
			}
			WP_CLI::success( 'Healthy.' );
		}
	}

	WP_CLI::add_command( 'stockland import-commit', array( 'Stockland_CLI_Commands', 'import_commit' ) );
	WP_CLI::add_command( 'stockland health', array( 'Stockland_CLI_Commands', 'health' ) );
}
