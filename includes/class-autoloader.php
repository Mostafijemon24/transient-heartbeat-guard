<?php
/**
 * Minimal PSR-4-like autoloader mapping class names to WordPress-style file names.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Loads plugin classes from includes/ and admin/.
 */
class Autoloader {

	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Loads a class file when the class belongs to this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$is_admin = 0 === strpos( $relative, 'Admin\\' );
		if ( $is_admin ) {
			$relative = substr( $relative, strlen( 'Admin\\' ) );
		}

		$file = 'class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
		$path = THGUARD_DIR . ( $is_admin ? 'admin/' : 'includes/' ) . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
