<?php
/**
 * Environment diagnostics.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Live, read-only environment checks relevant to safe operation.
 */
class Diagnostics {

	const MIN_WP  = '6.0';
	const MIN_PHP = '7.4';

	/**
	 * Core callbacks known to hook heartbeat_settings.
	 */
	const KNOWN_HEARTBEAT_CALLBACKS = array(
		'wp_heartbeat_settings',
		'wp_heartbeat_set_suspension',
		'add_customize_screen_to_heartbeat_settings',
		'filter_settings',
	);

	/**
	 * Runs all checks.
	 *
	 * @return array<int, array{id: string, label: string, detail: string, status: string}>
	 */
	public static function run() {
		global $wp_version, $wpdb;

		$checks = array();

		$checks[] = self::check(
			'wp_version',
			__( 'WordPress version', 'transient-heartbeat-guard' ),
			version_compare( $wp_version, self::MIN_WP, '>=' ) ? 'passed' : 'failed',
			version_compare( $wp_version, self::MIN_WP, '>=' )
				/* translators: %s: version. */
				? sprintf( __( '%s — supported', 'transient-heartbeat-guard' ), $wp_version )
				/* translators: 1: version, 2: minimum version. */
				: sprintf( __( '%1$s — requires %2$s or later', 'transient-heartbeat-guard' ), $wp_version, self::MIN_WP )
		);

		$checks[] = self::check(
			'php_version',
			__( 'PHP version', 'transient-heartbeat-guard' ),
			version_compare( PHP_VERSION, self::MIN_PHP, '>=' ) ? 'passed' : 'failed',
			version_compare( PHP_VERSION, self::MIN_PHP, '>=' )
				/* translators: %s: version. */
				? sprintf( __( '%s — supported', 'transient-heartbeat-guard' ), PHP_VERSION )
				/* translators: 1: version, 2: minimum version. */
				: sprintf( __( '%1$s — requires %2$s or later', 'transient-heartbeat-guard' ), PHP_VERSION, self::MIN_PHP )
		);

		$checks[] = self::check( 'plugin_version', __( 'Plugin version', 'transient-heartbeat-guard' ), 'passed', THGUARD_VERSION );

		$server   = method_exists( $wpdb, 'db_server_info' ) ? $wpdb->db_server_info() : $wpdb->db_version();
		$checks[] = self::check(
			'database',
			__( 'Database server', 'transient-heartbeat-guard' ),
			$server ? 'passed' : 'warning',
			$server ? sanitize_text_field( (string) $server ) : __( 'Could not determine database version', 'transient-heartbeat-guard' )
		);

		$ext      = wp_using_ext_object_cache();
		$checks[] = self::check(
			'object_cache',
			__( 'Persistent object cache', 'transient-heartbeat-guard' ),
			$ext ? 'warning' : 'passed',
			$ext
				? __( 'Detected — transients may live in the cache instead of the database; scans only see database rows.', 'transient-heartbeat-guard' )
				: __( 'Not detected — database inspection reflects the full transient set.', 'transient-heartbeat-guard' )
		);

		$checks[] = self::check(
			'multisite',
			__( 'Multisite', 'transient-heartbeat-guard' ),
			is_multisite() ? 'passed' : 'na',
			is_multisite()
				? ( Capabilities::current_user_can_manage_network()
					? __( 'Network installation — network site transients (sitemeta) included in scans.', 'transient-heartbeat-guard' )
					: __( 'Network installation — only this site\'s transients are scanned; network site transients require a network administrator on the main site.', 'transient-heartbeat-guard' ) )
				: __( 'Single-site installation', 'transient-heartbeat-guard' )
		);

		$cron_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$next          = wp_next_scheduled( Plugin::CRON_HOOK );
		$checks[]      = self::check(
			'cron',
			__( 'WP-Cron', 'transient-heartbeat-guard' ),
			$cron_disabled ? 'warning' : ( $next ? 'passed' : 'warning' ),
			$cron_disabled
				? __( 'DISABLE_WP_CRON is set — ensure a system cron triggers wp-cron.php so log pruning and core transient cleanup run.', 'transient-heartbeat-guard' )
				: ( $next
					/* translators: %s: human time difference. */
					? sprintf( __( 'Enabled · log maintenance scheduled in %s', 'transient-heartbeat-guard' ), human_time_diff( time(), $next ) )
					: __( 'Enabled · maintenance event not scheduled (reactivate the plugin to reschedule)', 'transient-heartbeat-guard' ) )
		);

		$autoloaded = ( new Transient_Repository() )->count_autoloaded_transient_rows();
		$checks[]   = self::check(
			'autoload',
			__( 'Autoloaded transient rows', 'transient-heartbeat-guard' ),
			null === $autoloaded ? 'warning' : ( $autoloaded > 100 ? 'warning' : 'passed' ),
			null === $autoloaded
				? __( 'Could not count autoloaded transient rows', 'transient-heartbeat-guard' )
				/* translators: %d: row count. */
				: sprintf( _n( '%d transient row is autoloaded on every request', '%d transient rows are autoloaded on every request', $autoloaded, 'transient-heartbeat-guard' ), $autoloaded )
		);

		$scan        = Transient_Scanner::get_state();
		$scan_status = Transient_Scanner::status( $scan );
		$checks[]    = self::check(
			'last_scan',
			__( 'Last scan', 'transient-heartbeat-guard' ),
			$scan ? ( in_array( $scan_status, array( 'failed', 'cancelled', 'outdated', 'partial' ), true ) ? 'warning' : 'passed' ) : 'na',
			$scan
				/* translators: 1: status, 2: date. */
				? sprintf( __( '%1$s · %2$s', 'transient-heartbeat-guard' ), self::status_label( $scan_status ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $scan['finished_at'] ? $scan['finished_at'] : $scan['started_at'] ) ) )
				: __( 'No scan has run yet', 'transient-heartbeat-guard' )
		);

		$job      = Cleanup_Manager::get_job();
		$checks[] = self::check(
			'last_cleanup',
			__( 'Last cleanup', 'transient-heartbeat-guard' ),
			$job ? ( $job['failed'] > 0 || in_array( $job['status'], array( 'interrupted', 'failed' ), true ) ? 'warning' : 'passed' ) : 'na',
			$job
				/* translators: 1: removed count, 2: failed count, 3: status. */
				? sprintf( __( '%1$d removed · %2$d failed · %3$s', 'transient-heartbeat-guard' ), $job['removed'], $job['failed'], self::status_label( $job['status'] ) )
				: __( 'No cleanup has run yet', 'transient-heartbeat-guard' )
		);

		$policy   = Heartbeat_Policy::get();
		$active   = Heartbeat_Policy::is_active( $policy );
		$labels   = Heartbeat_Policy::preset_labels();
		$checks[] = self::check(
			'heartbeat_policy',
			__( 'Heartbeat policy', 'transient-heartbeat-guard' ),
			'passed',
			$active
				/* translators: %s: preset label. */
				? sprintf( __( 'Active · %s · configuration valid', 'transient-heartbeat-guard' ), $labels[ $policy['preset'] ] )
				: __( 'Inactive · WordPress default Heartbeat behavior', 'transient-heartbeat-guard' )
		);

		$others   = self::foreign_heartbeat_callbacks();
		$checks[] = self::check(
			'conflicts',
			__( 'Configuration conflicts', 'transient-heartbeat-guard' ),
			$others ? 'warning' : 'passed',
			$others
				/* translators: %d: number of callbacks. */
				? sprintf( _n( '%d other callback modifies heartbeat_settings — another plugin may also control Heartbeat.', '%d other callbacks modify heartbeat_settings — another plugin may also control Heartbeat.', $others, 'transient-heartbeat-guard' ), $others )
				: __( 'No other heartbeat_settings callbacks detected', 'transient-heartbeat-guard' )
		);

		return $checks;
	}

	/**
	 * Counts heartbeat_settings callbacks not belonging to core or this plugin.
	 *
	 * @return int
	 */
	public static function foreign_heartbeat_callbacks() {
		global $wp_filter;
		if ( empty( $wp_filter['heartbeat_settings'] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $wp_filter['heartbeat_settings']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$fn   = $callback['function'];
				$name = is_string( $fn ) ? $fn : ( is_array( $fn ) && isset( $fn[1] ) && is_string( $fn[1] ) ? $fn[1] : '' );
				if ( ! in_array( $name, self::KNOWN_HEARTBEAT_CALLBACKS, true ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Builds a check row.
	 *
	 * @param string $id     ID.
	 * @param string $label  Label.
	 * @param string $status passed|warning|failed|na.
	 * @param string $detail Detail.
	 * @return array
	 */
	private static function check( $id, $label, $status, $detail ) {
		return array(
			'id'     => $id,
			'label'  => $label,
			'status' => $status,
			'detail' => $detail,
		);
	}

	/**
	 * Labels for scan and job statuses.
	 *
	 * @param string $status Status code.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'not_scanned' => __( 'Not scanned', 'transient-heartbeat-guard' ),
			'scanning'    => __( 'Scanning', 'transient-heartbeat-guard' ),
			'running'     => __( 'Running', 'transient-heartbeat-guard' ),
			'completed'   => __( 'Completed', 'transient-heartbeat-guard' ),
			'partial'     => __( 'Partial results', 'transient-heartbeat-guard' ),
			'failed'      => __( 'Failed', 'transient-heartbeat-guard' ),
			'cancelled'   => __( 'Cancelled', 'transient-heartbeat-guard' ),
			'outdated'    => __( 'Results outdated', 'transient-heartbeat-guard' ),
			'interrupted' => __( 'Interrupted', 'transient-heartbeat-guard' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Plain-text sanitized report: versions, settings and check results only.
	 * No transient names, payloads, paths, URLs or credentials.
	 *
	 * @return string
	 */
	public static function report() {
		$lines   = array( 'Transient & Heartbeat Guard — diagnostics report', 'Generated: ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC', '' );
		$lines[] = '[Checks]';
		foreach ( self::run() as $check ) {
			$lines[] = sprintf( '- %s: %s — %s', $check['label'], strtoupper( $check['status'] ), $check['detail'] );
		}
		$lines[] = '';
		$lines[] = '[Settings]';
		foreach ( Settings::all() as $key => $value ) {
			$lines[] = sprintf( '- %s: %s', $key, is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value );
		}
		$lines[] = '';
		$lines[] = '[Heartbeat policy]';
		foreach ( Heartbeat_Policy::get() as $key => $value ) {
			$lines[] = sprintf( '- %s: %s', $key, is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value );
		}
		$scan = Transient_Scanner::get_state();
		if ( $scan ) {
			$lines[] = '';
			$lines[] = '[Last scan counts]';
			$lines[] = '- rows_inspected: ' . (int) $scan['rows_inspected'];
			foreach ( $scan['counts'] as $key => $value ) {
				$lines[] = sprintf( '- %s: %d', $key, $value );
			}
		}
		return implode( "\n", $lines ) . "\n";
	}
}
