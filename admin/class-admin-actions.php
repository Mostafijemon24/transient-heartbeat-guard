<?php
/**
 * Request handlers (AJAX and admin-post).
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard\Admin;

use TransientHeartbeatGuard\Activity_Log;
use TransientHeartbeatGuard\Capabilities;
use TransientHeartbeatGuard\Cleanup_Manager;
use TransientHeartbeatGuard\Diagnostics;
use TransientHeartbeatGuard\Heartbeat_Policy;
use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Classifier;
use TransientHeartbeatGuard\Transient_Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Every handler verifies a nonce and the required capability before doing anything.
 */
class Admin_Actions {

	const AJAX_NONCE = 'thguard_ajax';

	/**
	 * Registers handlers.
	 *
	 * @return void
	 */
	public function register_hooks() {
		$ajax = array( 'scan_start', 'scan_step', 'scan_cancel', 'cleanup_start', 'cleanup_step', 'cleanup_cancel' );
		foreach ( $ajax as $action ) {
			add_action( 'wp_ajax_thguard_' . $action, array( $this, 'ajax_' . $action ) );
		}
		$posts = array( 'save_settings', 'reset_settings', 'save_heartbeat', 'reset_heartbeat', 'export_scan', 'export_diagnostics', 'run_diagnostics' );
		foreach ( $posts as $action ) {
			add_action( 'admin_post_thguard_' . $action, array( $this, 'post_' . $action ) );
		}
	}

	/**
	 * Verifies AJAX nonce and capability; sends a JSON error and exits on failure.
	 *
	 * @return void
	 */
	private function verify_ajax() {
		if ( ! check_ajax_referer( self::AJAX_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page and try again.', 'transient-heartbeat-guard' ) ), 403 );
		}
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'transient-heartbeat-guard' ) ), 403 );
		}
	}

	/**
	 * Verifies admin-post nonce and capability; dies on failure.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function verify_post( $action ) {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'transient-heartbeat-guard' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Sends a WP_Error or result as JSON.
	 *
	 * @param mixed    $result   Result.
	 * @param callable $summary  Summarizer.
	 * @return void
	 */
	private function respond( $result, $summary ) {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
				409
			);
		}
		wp_send_json_success( call_user_func( $summary, $result ) );
	}

	/**
	 * Reads a POST string.
	 *
	 * @param string $key     Key.
	 * @param string $fallback Default.
	 * @return string
	 */
	private function post_string( $key, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce first.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $fallback;
	}

	/** AJAX: start scan. */
	public function ajax_scan_start() {
		$this->verify_ajax();
		$this->respond( ( new Transient_Scanner() )->start( $this->post_string( 'scope', 'all' ) ), array( Transient_Scanner::class, 'summarize' ) );
	}

	/** AJAX: scan step. */
	public function ajax_scan_step() {
		$this->verify_ajax();
		$this->respond( ( new Transient_Scanner() )->step(), array( Transient_Scanner::class, 'summarize' ) );
	}

	/** AJAX: cancel scan. */
	public function ajax_scan_cancel() {
		$this->verify_ajax();
		$this->respond( ( new Transient_Scanner() )->cancel(), array( Transient_Scanner::class, 'summarize' ) );
	}

	/** AJAX: start cleanup. Requires an explicit confirmation flag. */
	public function ajax_cleanup_start() {
		$this->verify_ajax();
		if ( '1' !== $this->post_string( 'confirm' ) ) {
			wp_send_json_error( array( 'message' => __( 'Cleanup requires explicit confirmation.', 'transient-heartbeat-guard' ) ), 400 );
		}
		$mode  = 'selected' === $this->post_string( 'mode' ) ? 'selected' : 'expired';
		$names = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in verify_ajax().
		if ( 'selected' === $mode && isset( $_POST['names'] ) && is_array( $_POST['names'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Names are validated strictly in Cleanup_Manager::validate_names().
			$names = array_map( 'strval', wp_unslash( $_POST['names'] ) );
		}
		$scan  = Transient_Scanner::get_state();
		$scope = $scan ? $scan['scope'] : 'all';
		$this->respond(
			( new Cleanup_Manager() )->start(
				array(
					'mode'  => $mode,
					'scope' => $scope,
					'names' => $names,
				)
			),
			array( Cleanup_Manager::class, 'summarize' )
		);
	}

	/** AJAX: cleanup step. */
	public function ajax_cleanup_step() {
		$this->verify_ajax();
		$this->respond( ( new Cleanup_Manager() )->step( $this->post_string( 'job' ) ), array( Cleanup_Manager::class, 'summarize' ) );
	}

	/** AJAX: cancel cleanup. */
	public function ajax_cleanup_cancel() {
		$this->verify_ajax();
		$this->respond( ( new Cleanup_Manager() )->cancel( $this->post_string( 'job' ) ), array( Cleanup_Manager::class, 'summarize' ) );
	}

	/**
	 * Redirects back to a plugin screen with a notice code.
	 *
	 * @param string $page   Screen slug.
	 * @param string $notice Notice code.
	 * @return void
	 */
	private function redirect( $page, $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => $page,
					'thguard_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/** Admin-post: save settings. */
	public function post_save_settings() {
		$this->verify_post( 'thguard_save_settings' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in verify_post(); sanitized field by field in Settings::sanitize().
		$input                    = isset( $_POST['thguard_settings'] ) && is_array( $_POST['thguard_settings'] ) ? wp_unslash( $_POST['thguard_settings'] ) : array();
		list( $clean, $adjusted ) = Settings::sanitize( $input );
		$before                   = Settings::all();
		Settings::save( $clean );

		$changed = array_keys( array_diff_assoc( array_map( 'strval', $clean ), array_map( 'strval', $before ) ) );
		Activity_Log::add( 'settings_changed', 'info', $changed ? 'Changed: ' . implode( ', ', $changed ) . '.' : 'Saved without changes.' );
		$this->redirect( 'thg-settings', $adjusted ? 'settings_adjusted' : 'settings_saved' );
	}

	/** Admin-post: reset settings. */
	public function post_reset_settings() {
		$this->verify_post( 'thguard_reset_settings' );
		Settings::reset();
		Activity_Log::add( 'settings_reset', 'info', 'Settings restored to defaults.' );
		$this->redirect( 'thg-settings', 'settings_reset' );
	}

	/** Admin-post: save Heartbeat policy. */
	public function post_save_heartbeat() {
		$this->verify_post( 'thguard_save_heartbeat' );
		$input  = array(
			'enabled'   => $this->post_string( 'enabled' ),
			'preset'    => $this->post_string( 'preset', 'custom' ),
			'dashboard' => $this->post_string( 'dashboard' ),
			'editor'    => $this->post_string( 'editor' ),
			'frontend'  => $this->post_string( 'frontend' ),
		);
		$result = Heartbeat_Policy::save( $input );
		if ( is_wp_error( $result ) ) {
			$this->redirect( 'thg-heartbeat', 'heartbeat_invalid' );
		}
		$labels = Heartbeat_Policy::preset_labels();
		Activity_Log::add(
			'heartbeat_updated',
			'info',
			sprintf(
				'%1$s · %2$s · dashboard %3$s · editor %4$s · frontend %5$s.',
				$result['enabled'] ? 'Enabled' : 'Disabled',
				$labels[ $result['preset'] ],
				$result['dashboard'],
				$result['editor'],
				$result['frontend']
			)
		);
		$this->redirect( 'thg-heartbeat', 'heartbeat_saved' );
	}

	/** Admin-post: reset Heartbeat policy. */
	public function post_reset_heartbeat() {
		$this->verify_post( 'thguard_reset_heartbeat' );
		Heartbeat_Policy::reset();
		Activity_Log::add( 'heartbeat_reset', 'info', 'Heartbeat policy reset; WordPress default behavior restored.' );
		$page = 'thg-overview' === $this->post_string( 'return' ) ? 'thg-overview' : 'thg-heartbeat';
		$this->redirect( $page, 'heartbeat_reset' );
	}

	/** Admin-post: run diagnostics. */
	public function post_run_diagnostics() {
		$this->verify_post( 'thguard_run_diagnostics' );
		$checks   = Diagnostics::run();
		$warnings = count(
			array_filter(
				$checks,
				static function ( $c ) {
					return in_array( $c['status'], array( 'warning', 'failed' ), true );
				}
			)
		);
		Activity_Log::add( 'diagnostics_run', $warnings ? 'warning' : 'info', sprintf( '%1$d checks run · %2$d warnings or failures.', count( $checks ), $warnings ) );
		$this->redirect( 'thg-diagnostics', 'diagnostics_run' );
	}

	/** Admin-post: download sanitized diagnostics report. */
	public function post_export_diagnostics() {
		$this->verify_post( 'thguard_export_diagnostics' );
		Activity_Log::add( 'export', 'info', 'Sanitized diagnostics report exported.' );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="thg-diagnostics-' . gmdate( 'Ymd-His' ) . '.txt"' );
		echo Diagnostics::report(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text download.
		exit;
	}

	/** Admin-post: export last scan records as CSV (names and metadata only, no payloads). */
	public function post_export_scan() {
		$this->verify_post( 'thguard_export_scan' );
		$scan = Transient_Scanner::get_state();
		if ( ! $scan ) {
			$this->redirect( 'thg-scanner', 'no_scan' );
		}
		Activity_Log::add( 'export', 'info', sprintf( 'Scan inventory exported (%d records).', count( $scan['records'] ) ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="thg-transients-' . gmdate( 'Ymd-His' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'row_name', 'type', 'store', 'eligibility', 'reason', 'expires_utc', 'bytes' ) );
		foreach ( $scan['records'] as $record ) {
			fputcsv(
				$out,
				array(
					self::csv_safe( $record['n'] ),
					$record['y'],
					$record['s'],
					$record['k'],
					$record['r'],
					$record['e'] ? gmdate( 'Y-m-d H:i:s', (int) $record['e'] ) : '',
					(int) $record['b'],
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Neutralizes spreadsheet formula injection.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}
