<?php
/**
 * Plugin Name:       Transient & Heartbeat Guard
 * Plugin URI:        https://github.com/Mostafijemon24/transient-heartbeat-guard
 * Description:       Local transient cleanup, database diagnostics and Heartbeat optimization. Previews before deleting, removes only verified-expired transients, and tunes Heartbeat frequency per context.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mostafij Emon
 * Author URI:        https://mostafijemon.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       transient-heartbeat-guard
 * Domain Path:       /languages
 *
 * @package TransientHeartbeatGuard
 */

defined( 'ABSPATH' ) || exit;

define( 'THGUARD_VERSION', '1.0.0' );
define( 'THGUARD_FILE', __FILE__ );
define( 'THGUARD_DIR', plugin_dir_path( __FILE__ ) );
define( 'THGUARD_URL', plugin_dir_url( __FILE__ ) );

require_once THGUARD_DIR . 'includes/class-autoloader.php';
TransientHeartbeatGuard\Autoloader::register();

register_activation_hook( __FILE__, array( 'TransientHeartbeatGuard\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TransientHeartbeatGuard\\Deactivator', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'TransientHeartbeatGuard\\Plugin', 'instance' ) );
