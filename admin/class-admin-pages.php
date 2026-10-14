<?php
/**
 * Screen rendering.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard\Admin;

use TransientHeartbeatGuard\Capabilities;
use TransientHeartbeatGuard\Cleanup_Manager;
use TransientHeartbeatGuard\Heartbeat_Policy;
use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Classifier;
use TransientHeartbeatGuard\Transient_Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the plugin screens from templates in admin/views/.
 */
class Admin_Pages {

	const PER_PAGE = 25;

	/**
	 * Screen subtitles.
	 *
	 * @return array<string, string>
	 */
	private function subtitles() {
		return array(
			'thg-overview'    => __( 'Inspect transient storage, clean expired data safely, and tune Heartbeat request frequency.', 'transient-heartbeat-guard' ),
			'thg-scanner'     => __( 'Bounded, read-only inspection of transient storage. Nothing is deleted on this screen.', 'transient-heartbeat-guard' ),
			'thg-cleanup'     => __( 'Review verified-expired candidates and remove them in safe, re-verified batches.', 'transient-heartbeat-guard' ),
			'thg-heartbeat'   => __( 'Configure Heartbeat request frequency per context using supported WordPress hooks.', 'transient-heartbeat-guard' ),
			'thg-logs'        => __( 'Sanitized history of scans, cleanups and configuration changes.', 'transient-heartbeat-guard' ),
			'thg-settings'    => __( 'Plugin behavior, cleanup policy, Heartbeat management and diagnostics options.', 'transient-heartbeat-guard' ),
			'thg-diagnostics' => __( 'Live environment checks for safe operation and compatibility.', 'transient-heartbeat-guard' ),
		);
	}

	/**
	 * Renders the current screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'transient-heartbeat-guard' ) );
		}
		$screens = Admin::screens();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'thg-overview';
		if ( ! isset( $screens[ $page ] ) ) {
			$page = 'thg-overview';
		}

		$data = array(
			'page'     => $page,
			'title'    => 'thg-overview' === $page ? __( 'Transient & Heartbeat Guard', 'transient-heartbeat-guard' ) : $screens[ $page ],
			'subtitle' => $this->subtitles()[ $page ],
			'scan'     => Transient_Scanner::get_state(),
			'status'   => Transient_Scanner::status(),
			'job'      => Cleanup_Manager::get_job(),
			'running'  => Cleanup_Manager::is_running(),
			'policy'   => Heartbeat_Policy::get(),
			'settings' => Settings::all(),
			'notice'   => $this->notice(),
		);

		echo '<div class="wrap thg-wrap">';
		$this->view( 'header', $data );
		$this->view( substr( $page, 4 ), $data );
		$this->view( 'modal', $data );
		echo '</div>';
	}

	/**
	 * Includes a view template.
	 *
	 * @param string $name View name.
	 * @param array  $data Variables made available as $data.
	 * @return void
	 */
	private function view( $name, array $data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $data is used by the included template.
		$file = THGUARD_DIR . 'admin/views/' . sanitize_file_name( $name ) . '.php';
		if ( is_readable( $file ) ) {
			include $file;
		}
	}

	/**
	 * Resolves the redirect notice.
	 *
	 * @return array{type: string, text: string}|null
	 */
	private function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$code    = isset( $_GET['thguard_notice'] ) ? sanitize_key( wp_unslash( $_GET['thguard_notice'] ) ) : '';
		$notices = array(
			'settings_saved'    => array( 'success', __( 'Settings saved.', 'transient-heartbeat-guard' ) ),
			'settings_adjusted' => array( 'warning', __( 'Settings saved. Some values were outside the allowed range and were adjusted.', 'transient-heartbeat-guard' ) ),
			'settings_reset'    => array( 'success', __( 'Settings restored to defaults.', 'transient-heartbeat-guard' ) ),
			'heartbeat_saved'   => array( 'success', __( 'Heartbeat policy saved.', 'transient-heartbeat-guard' ) ),
			'heartbeat_invalid' => array( 'error', __( 'Heartbeat policy rejected: one or more frequencies are invalid. Nothing was changed.', 'transient-heartbeat-guard' ) ),
			'heartbeat_reset'   => array( 'success', __( 'Heartbeat reset. WordPress default behavior restored.', 'transient-heartbeat-guard' ) ),
			'diagnostics_run'   => array( 'success', __( 'Diagnostics completed.', 'transient-heartbeat-guard' ) ),
			'no_scan'           => array( 'warning', __( 'Run a scan first.', 'transient-heartbeat-guard' ) ),
		);
		if ( ! isset( $notices[ $code ] ) ) {
			return null;
		}
		return array(
			'type' => $notices[ $code ][0],
			'text' => $notices[ $code ][1],
		);
	}

	/**
	 * Formats a timestamp in site time.
	 *
	 * @param int $timestamp Timestamp.
	 * @return string
	 */
	public static function datetime( $timestamp ) {
		return $timestamp ? wp_date( 'M j, H:i', (int) $timestamp ) : '—';
	}

	/**
	 * Relative expiry label.
	 *
	 * @param int|null $expires Expiry timestamp.
	 * @param string   $reason  Reason code.
	 * @return string
	 */
	public static function expiry_label( $expires, $reason ) {
		if ( 'no_expiration' === $reason ) {
			return __( 'No expiration recorded', 'transient-heartbeat-guard' );
		}
		if ( null === $expires ) {
			return __( 'Malformed timeout', 'transient-heartbeat-guard' );
		}
		$diff = human_time_diff( (int) $expires, time() );
		if ( $expires < time() ) {
			/* translators: %s: human time difference. */
			return sprintf( __( 'Expired %s ago', 'transient-heartbeat-guard' ), $diff );
		}
		/* translators: %s: human time difference. */
		return sprintf( __( 'Valid · %s left', 'transient-heartbeat-guard' ), $diff );
	}

	/**
	 * Type label for a record.
	 *
	 * @param array $record Record.
	 * @return string
	 */
	public static function type_label( array $record ) {
		if ( 'orphan' === $record['y'] ) {
			return __( 'Orphaned timeout', 'transient-heartbeat-guard' );
		}
		$type = 'site_transient' === $record['y'] ? __( 'Site', 'transient-heartbeat-guard' ) : __( 'Transient', 'transient-heartbeat-guard' );
		return $type . ' · ' . ( 'sitemeta' === $record['s'] ? __( 'Network', 'transient-heartbeat-guard' ) : 'DB' );
	}

	/**
	 * Eligibility label.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function kind_label( $kind ) {
		$labels = array(
			Transient_Classifier::ELIGIBLE  => __( 'Eligible', 'transient-heartbeat-guard' ),
			Transient_Classifier::PRESERVED => __( 'Preserved', 'transient-heartbeat-guard' ),
			Transient_Classifier::UNCERTAIN => __( 'Excluded', 'transient-heartbeat-guard' ),
		);
		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
	}

	/**
	 * Logical key of a record (without storage prefix).
	 *
	 * @param array $record Record.
	 * @return string
	 */
	public static function record_key( array $record ) {
		$parsed = \TransientHeartbeatGuard\Transient_Repository::parse_name( $record['n'] );
		return $parsed ? $parsed['key'] : $record['n'];
	}

	/**
	 * Prints a pagination control.
	 *
	 * @param int   $total   Total items.
	 * @param int   $current Current page.
	 * @param array $args    Extra query args.
	 * @return void
	 */
	public static function pagination( $total, $current, array $args ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		echo '<div class="thg-pagination">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			$url = add_query_arg( array_merge( $args, array( 'paged' => $i ) ), admin_url( 'admin.php' ) );
			printf(
				'<a class="thg-page%s" href="%s"%s>%d</a>',
				$i === $current ? ' is-current' : '',
				esc_url( $url ),
				$i === $current ? ' aria-current="page"' : '',
				(int) $i
			);
		}
		echo '</div>';
	}
}
