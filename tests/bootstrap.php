<?php
/**
 * PHPUnit bootstrap: loads the WordPress test library and the plugin.
 *
 * @package TransientHeartbeatGuard
 */

$thguard_root = dirname( __DIR__ );
require_once $thguard_root . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

if ( ! getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
}

$thguard_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : $thguard_root . '/vendor/wp-phpunit/wp-phpunit';

require_once $thguard_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $thguard_root ) {
		require $thguard_root . '/transient-heartbeat-guard.php';
	}
);

require $thguard_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/class-thguard-testcase.php';
