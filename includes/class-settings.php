<?php
/**
 * Plugin settings storage and validation.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and persists general plugin settings.
 */
class Settings {

	const OPTION = 'thguard_settings';

	/**
	 * Numeric setting bounds: key => array( min, max ).
	 *
	 * @var array<string, int[]>
	 */
	const BOUNDS = array(
		'batch_size'     => array( 50, 1000 ),
		'scan_limit'     => array( 500, 50000 ),
		'retention_days' => array( 7, 365 ),
	);

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'features_enabled'    => true,
			'admin_notices'       => true,
			'auto_scan'           => false,
			'batch_size'          => 200,
			'scan_limit'          => 5000,
			'uncertain_handling'  => 'exclude',
			'retention_days'      => 30,
			'manage_heartbeat'    => true,
			'debug_logging'       => false,
			'object_cache_detect' => true,
		);
	}

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), array_intersect_key( $stored, self::defaults() ) );
	}

	/**
	 * Returns a single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Validates raw input into a complete settings array.
	 *
	 * Missing booleans are treated as false (unchecked checkboxes). Out-of-range
	 * numbers are clamped and reported.
	 *
	 * @param array $input Raw input.
	 * @return array{0: array<string, mixed>, 1: string[]} Sanitized settings and list of adjusted keys.
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();
		$adjusted = array();

		foreach ( $defaults as $key => $default ) {
			if ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
				continue;
			}

			if ( isset( self::BOUNDS[ $key ] ) ) {
				list( $min, $max ) = self::BOUNDS[ $key ];
				$raw               = isset( $input[ $key ] ) ? $input[ $key ] : $default;
				if ( ! is_numeric( $raw ) ) {
					$clean[ $key ] = $default;
					$adjusted[]    = $key;
					continue;
				}
				$value = (int) $raw;
				if ( $value < $min || $value > $max ) {
					$adjusted[] = $key;
				}
				$clean[ $key ] = max( $min, min( $max, $value ) );
				continue;
			}

			if ( 'uncertain_handling' === $key ) {
				$raw           = isset( $input[ $key ] ) ? (string) $input[ $key ] : $default;
				$clean[ $key ] = in_array( $raw, array( 'exclude', 'flag' ), true ) ? $raw : $default;
				if ( $clean[ $key ] !== $raw ) {
					$adjusted[] = $key;
				}
			}
		}//end foreach

		return array( $clean, $adjusted );
	}

	/**
	 * Persists sanitized settings.
	 *
	 * @param array $settings Sanitized settings.
	 * @return void
	 */
	public static function save( array $settings ) {
		update_option( self::OPTION, $settings, false );
	}

	/**
	 * Restores default settings.
	 *
	 * @return void
	 */
	public static function reset() {
		update_option( self::OPTION, self::defaults(), false );
	}

	/**
	 * Whether the plugin's active features are enabled.
	 *
	 * @return bool
	 */
	public static function features_enabled() {
		return (bool) self::get( 'features_enabled' );
	}
}
