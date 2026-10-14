<?php
/**
 * Sanitized activity log.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Stores a bounded, sanitized history of plugin operations in a non-autoloaded option.
 *
 * Entries never contain transient payloads, credentials, request data or file paths.
 */
class Activity_Log {

	const OPTION      = 'thguard_activity_log';
	const MAX_ENTRIES = 500;
	const SEVERITIES  = array( 'info', 'success', 'warning', 'error' );

	/**
	 * Human-readable labels for event codes.
	 *
	 * @return array<string, string>
	 */
	public static function event_labels() {
		return array(
			'scan_started'        => __( 'Scan started', 'transient-heartbeat-guard' ),
			'scan_completed'      => __( 'Scan completed', 'transient-heartbeat-guard' ),
			'scan_partial'        => __( 'Scan completed (partial)', 'transient-heartbeat-guard' ),
			'scan_cancelled'      => __( 'Scan cancelled', 'transient-heartbeat-guard' ),
			'scan_failed'         => __( 'Scan failed', 'transient-heartbeat-guard' ),
			'cleanup_started'     => __( 'Cleanup started', 'transient-heartbeat-guard' ),
			'cleanup_completed'   => __( 'Cleanup completed', 'transient-heartbeat-guard' ),
			'cleanup_partial'     => __( 'Cleanup partially completed', 'transient-heartbeat-guard' ),
			'cleanup_cancelled'   => __( 'Cleanup cancelled', 'transient-heartbeat-guard' ),
			'cleanup_failed'      => __( 'Cleanup failed', 'transient-heartbeat-guard' ),
			'cleanup_batch'       => __( 'Cleanup batch', 'transient-heartbeat-guard' ),
			'cleanup_interrupted' => __( 'Cleanup interrupted', 'transient-heartbeat-guard' ),
			'heartbeat_updated'   => __( 'Heartbeat policy updated', 'transient-heartbeat-guard' ),
			'heartbeat_reset'     => __( 'Heartbeat policy reset', 'transient-heartbeat-guard' ),
			'settings_changed'    => __( 'Settings changed', 'transient-heartbeat-guard' ),
			'settings_reset'      => __( 'Settings restored', 'transient-heartbeat-guard' ),
			'diagnostics_run'     => __( 'Diagnostics executed', 'transient-heartbeat-guard' ),
			'export'              => __( 'Export generated', 'transient-heartbeat-guard' ),
		);
	}

	/**
	 * Adds a log entry.
	 *
	 * @param string $event    Event code.
	 * @param string $severity One of self::SEVERITIES.
	 * @param string $message  Plain-text message. HTML is stripped.
	 * @return void
	 */
	public static function add( $event, $severity, $message ) {
		$entries = self::raw();

		$entries[] = array(
			't' => time(),
			'e' => sanitize_key( $event ),
			's' => in_array( $severity, self::SEVERITIES, true ) ? $severity : 'info',
			'm' => self::sanitize_message( $message ),
			'u' => get_current_user_id(),
		);

		$entries = self::prune( $entries );
		update_option( self::OPTION, $entries, false );
	}

	/**
	 * Adds an entry only when debug logging is enabled.
	 *
	 * @param string $event   Event code.
	 * @param string $message Message.
	 * @return void
	 */
	public static function debug( $event, $message ) {
		if ( Settings::get( 'debug_logging' ) ) {
			self::add( $event, 'info', $message );
		}
	}

	/**
	 * Strips markup, control characters and limits length.
	 *
	 * @param string $message Raw message.
	 * @return string
	 */
	public static function sanitize_message( $message ) {
		$message = wp_strip_all_tags( (string) $message );
		$message = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $message );
		$message = trim( (string) $message );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $message, 0, 300 );
		}
		return substr( $message, 0, 300 );
	}

	/**
	 * Applies retention and size limits.
	 *
	 * @param array $entries Entries, oldest first.
	 * @return array
	 */
	public static function prune( array $entries ) {
		$cutoff  = time() - ( (int) Settings::get( 'retention_days' ) * DAY_IN_SECONDS );
		$entries = array_values(
			array_filter(
				$entries,
				static function ( $entry ) use ( $cutoff ) {
					return is_array( $entry ) && isset( $entry['t'] ) && (int) $entry['t'] >= $cutoff;
				}
			)
		);
		if ( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, -self::MAX_ENTRIES );
		}
		return $entries;
	}

	/**
	 * Runs retention pruning (scheduled daily).
	 *
	 * @return void
	 */
	public static function prune_stored() {
		$entries = self::raw();
		$pruned  = self::prune( $entries );
		if ( count( $pruned ) !== count( $entries ) ) {
			update_option( self::OPTION, $pruned, false );
		}
	}

	/**
	 * Stored entries, oldest first.
	 *
	 * @return array
	 */
	public static function raw() {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? $entries : array();
	}

	/**
	 * Queries entries, newest first.
	 *
	 * @param array $args {
	 *     Optional filters.
	 *
	 *     @type string $severity Severity filter or 'all'.
	 *     @type string $search   Case-insensitive search in event label and message.
	 *     @type int    $limit    Max entries.
	 * }
	 * @return array[]
	 */
	public static function query( array $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'severity' => 'all',
				'search'   => '',
				'limit'    => 0,
			)
		);
		$labels  = self::event_labels();
		$entries = array_reverse( self::raw() );
		$out     = array();

		foreach ( $entries as $entry ) {
			$label = isset( $labels[ $entry['e'] ] ) ? $labels[ $entry['e'] ] : $entry['e'];
			if ( 'all' !== $args['severity'] && $entry['s'] !== $args['severity'] ) {
				continue;
			}
			if ( '' !== $args['search'] && false === stripos( $label . ' ' . $entry['m'], $args['search'] ) ) {
				continue;
			}
			$out[] = array(
				'time'     => (int) $entry['t'],
				'event'    => $entry['e'],
				'label'    => $label,
				'severity' => $entry['s'],
				'message'  => $entry['m'],
			);
			if ( $args['limit'] > 0 && count( $out ) >= $args['limit'] ) {
				break;
			}
		}
		return $out;
	}
}
