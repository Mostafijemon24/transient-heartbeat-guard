<?php
/**
 * Heartbeat frequency policy.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Applies per-context Heartbeat intervals through the documented `heartbeat_settings`
 * filter and the `wp.heartbeat.interval()` JavaScript API.
 *
 * Heartbeat is never deregistered. The editor interval is capped below the 150-second
 * post-lock expiry so post locking and classic-editor autosave keep working.
 */
class Heartbeat_Policy {

	const OPTION = 'thguard_heartbeat';

	const DASHBOARD_VALUES = array( 15, 30, 60, 120, 300 );
	const EDITOR_VALUES    = array( 15, 30, 60, 120 );
	const FRONTEND_VALUES  = array( 15, 30, 60, 120, 300, 'off' );

	/**
	 * Editor intervals at or above this value trigger a usability warning.
	 */
	const EDITOR_WARNING_THRESHOLD = 60;

	/**
	 * Preset definitions. The 'default' preset applies no changes.
	 *
	 * @return array<string, array<string, int|string>>
	 */
	public static function presets() {
		return array(
			'default'      => array(
				'dashboard' => 60,
				'editor'    => 15,
				'frontend'  => 60,
			),
			'conservative' => array(
				'dashboard' => 60,
				'editor'    => 30,
				'frontend'  => 'off',
			),
			'balanced'     => array(
				'dashboard' => 120,
				'editor'    => 30,
				'frontend'  => 'off',
			),
			'aggressive'   => array(
				'dashboard' => 300,
				'editor'    => 60,
				'frontend'  => 'off',
			),
		);
	}

	/**
	 * Preset labels.
	 *
	 * @return array<string, string>
	 */
	public static function preset_labels() {
		return array(
			'default'      => __( 'WordPress default', 'transient-heartbeat-guard' ),
			'conservative' => __( 'Conservative', 'transient-heartbeat-guard' ),
			'balanced'     => __( 'Balanced', 'transient-heartbeat-guard' ),
			'aggressive'   => __( 'Aggressive', 'transient-heartbeat-guard' ),
			'custom'       => __( 'Custom', 'transient-heartbeat-guard' ),
		);
	}

	/**
	 * Default policy: no changes to WordPress behavior.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		$preset = self::presets()['default'];
		return array(
			'enabled'   => false,
			'preset'    => 'default',
			'dashboard' => $preset['dashboard'],
			'editor'    => $preset['editor'],
			'frontend'  => $preset['frontend'],
		);
	}

	/**
	 * Stored policy merged with defaults and re-validated.
	 *
	 * @return array<string, mixed>
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		$result = self::validate( is_array( $stored ) ? array_merge( self::defaults(), $stored ) : self::defaults() );
		return is_wp_error( $result ) ? self::defaults() : $result;
	}

	/**
	 * Normalizes a frequency value from user input.
	 *
	 * @param mixed $value Raw value.
	 * @return int|string|null Integer seconds, 'off', or null when invalid.
	 */
	private static function normalize_value( $value ) {
		if ( 'off' === $value ) {
			return 'off';
		}
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * Validates a policy. Invalid frequencies are rejected, not silently adjusted.
	 *
	 * @param array $input Raw policy input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function validate( $input ) {
		if ( ! is_array( $input ) ) {
			return new \WP_Error( 'thguard_invalid_policy', __( 'Invalid Heartbeat policy.', 'transient-heartbeat-guard' ) );
		}

		$preset = isset( $input['preset'] ) ? sanitize_key( $input['preset'] ) : 'custom';
		if ( ! array_key_exists( $preset, self::preset_labels() ) ) {
			return new \WP_Error( 'thguard_invalid_preset', __( 'Unknown Heartbeat preset.', 'transient-heartbeat-guard' ) );
		}

		$policy = array(
			'enabled' => ! empty( $input['enabled'] ),
			'preset'  => $preset,
		);

		if ( 'custom' !== $preset ) {
			$policy = array_merge( $policy, self::presets()[ $preset ] );
			return $policy;
		}

		$allowed = array(
			'dashboard' => self::DASHBOARD_VALUES,
			'editor'    => self::EDITOR_VALUES,
			'frontend'  => self::FRONTEND_VALUES,
		);

		foreach ( $allowed as $context => $values ) {
			$value = isset( $input[ $context ] ) ? self::normalize_value( $input[ $context ] ) : null;
			if ( null === $value || ! in_array( $value, $values, true ) ) {
				return new \WP_Error(
					'thguard_invalid_frequency',
					sprintf(
						/* translators: %s: Heartbeat context name. */
						__( 'Invalid Heartbeat frequency for the %s context.', 'transient-heartbeat-guard' ),
						$context
					)
				);
			}
			$policy[ $context ] = $value;
		}

		return $policy;
	}

	/**
	 * Saves a validated policy.
	 *
	 * @param array $input Raw input.
	 * @return array|\WP_Error Saved policy or error (nothing saved).
	 */
	public static function save( $input ) {
		$policy = self::validate( $input );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}
		update_option( self::OPTION, $policy, false );
		return $policy;
	}

	/**
	 * Restores WordPress-default Heartbeat behavior.
	 *
	 * @return array
	 */
	public static function reset() {
		update_option( self::OPTION, self::defaults(), false );
		return self::defaults();
	}

	/**
	 * Whether the policy should modify Heartbeat on this request.
	 *
	 * @param array|null $policy Policy, defaults to the stored policy.
	 * @return bool
	 */
	public static function is_active( $policy = null ) {
		$policy = null === $policy ? self::get() : $policy;
		return Settings::features_enabled()
			&& Settings::get( 'manage_heartbeat' )
			&& ! empty( $policy['enabled'] )
			&& 'default' !== $policy['preset'];
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_filter( 'heartbeat_settings', array( __CLASS__, 'filter_settings' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_interval' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_dequeue_frontend' ), 9999 );
	}

	/**
	 * Determines the Heartbeat context for the current request.
	 *
	 * @return string 'editor', 'dashboard' or 'frontend'.
	 */
	public static function current_context() {
		if ( ! is_admin() ) {
			return 'frontend';
		}
		global $pagenow;
		if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			return 'editor';
		}
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
				return 'editor';
			}
		}
		return 'dashboard';
	}

	/**
	 * Returns the configured interval for a context, or null for "no change".
	 *
	 * @param string     $context Context.
	 * @param array|null $policy  Policy.
	 * @return int|string|null
	 */
	public static function interval_for( $context, $policy = null ) {
		$policy = null === $policy ? self::get() : $policy;
		if ( ! self::is_active( $policy ) || ! isset( $policy[ $context ] ) ) {
			return null;
		}
		return $policy[ $context ];
	}

	/**
	 * Filters Heartbeat settings to apply the context interval.
	 *
	 * @param array $settings Heartbeat settings.
	 * @return array
	 */
	public static function filter_settings( $settings ) {
		$interval = self::interval_for( self::current_context() );
		if ( is_int( $interval ) ) {
			$settings['interval'] = $interval;
		}
		return $settings;
	}

	/**
	 * Core admin scripts set a 10-second interval after DOM ready on some screens
	 * (post.js for post-lock dialogs, inline-edit-post.js for list lock indicators).
	 * Re-apply the configured interval once the page has fully loaded so the saved
	 * policy is what actually runs. Core's temporary "fast" bursts still work, and the
	 * editor value is capped below the 150-second post-lock expiry.
	 *
	 * @return void
	 */
	public static function enqueue_admin_interval() {
		$interval = self::interval_for( self::current_context() );
		if ( ! is_int( $interval ) || ! wp_script_is( 'heartbeat', 'registered' ) ) {
			return;
		}
		wp_add_inline_script( 'heartbeat', self::interval_script( $interval ) );
	}

	/**
	 * Inline script that applies an interval after window load.
	 *
	 * @param int $interval Seconds.
	 * @return string
	 */
	public static function interval_script( $interval ) {
		return sprintf(
			'jQuery( window ).on( "load", function() { setTimeout( function() { if ( window.wp && wp.heartbeat ) { wp.heartbeat.interval( %d ); } }, 0 ); } );',
			(int) $interval
		);
	}

	/**
	 * Removes Heartbeat from the frontend queue when the frontend policy is "off".
	 *
	 * Uses dequeue, not deregister: scripts that declare Heartbeat as a dependency
	 * still load it, so nothing that requires it breaks.
	 *
	 * @return void
	 */
	public static function maybe_dequeue_frontend() {
		if ( 'off' === self::interval_for( 'frontend' ) ) {
			wp_dequeue_script( 'heartbeat' );
		}
	}

	/**
	 * Formats a frequency for display.
	 *
	 * @param int|string $value Value.
	 * @return string
	 */
	public static function format( $value ) {
		if ( 'off' === $value ) {
			return __( 'Disabled', 'transient-heartbeat-guard' );
		}
		/* translators: %d: seconds. */
		return sprintf( __( '%ds', 'transient-heartbeat-guard' ), (int) $value );
	}
}
