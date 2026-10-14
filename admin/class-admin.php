<?php
/**
 * Admin menu, assets and notices.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard\Admin;

use TransientHeartbeatGuard\Capabilities;
use TransientHeartbeatGuard\Cleanup_Manager;
use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin experience.
 */
class Admin {

	/**
	 * Screen slug => method on Admin_Pages.
	 *
	 * @return array<string, string>
	 */
	public static function screens() {
		return array(
			'thg-overview'    => __( 'Overview', 'transient-heartbeat-guard' ),
			'thg-scanner'     => __( 'Transient Scanner', 'transient-heartbeat-guard' ),
			'thg-cleanup'     => __( 'Cleanup Center', 'transient-heartbeat-guard' ),
			'thg-heartbeat'   => __( 'Heartbeat Control', 'transient-heartbeat-guard' ),
			'thg-logs'        => __( 'Activity Logs', 'transient-heartbeat-guard' ),
			'thg-settings'    => __( 'Settings', 'transient-heartbeat-guard' ),
			'thg-diagnostics' => __( 'Diagnostics', 'transient-heartbeat-guard' ),
		);
	}

	/**
	 * Hook suffixes of plugin screens.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'dashboard_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( THGUARD_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Registers the top-level menu and the seven screens.
	 *
	 * @return void
	 */
	public function register_menu() {
		$cap   = Capabilities::required();
		$pages = new Admin_Pages();

		$this->hooks[] = add_menu_page(
			__( 'Transient & Heartbeat Guard', 'transient-heartbeat-guard' ),
			__( 'T&H Guard', 'transient-heartbeat-guard' ),
			$cap,
			'thg-overview',
			array( $pages, 'render' ),
			'dashicons-shield',
			80
		);

		$badge = self::cleanup_badge_count();
		foreach ( self::screens() as $slug => $label ) {
			$menu_label = $label;
			if ( 'thg-cleanup' === $slug && $badge > 0 ) {
				$menu_label .= sprintf( ' <span class="awaiting-mod"><span class="pending-count">%s</span></span>', esc_html( number_format_i18n( $badge ) ) );
			}
			$this->hooks[] = add_submenu_page( 'thg-overview', $label, $menu_label, $cap, $slug, array( $pages, 'render' ) );
		}
	}

	/**
	 * Eligible count from the latest non-outdated scan.
	 *
	 * @return int
	 */
	public static function cleanup_badge_count() {
		$scan   = Transient_Scanner::get_state();
		$status = Transient_Scanner::status( $scan );
		if ( ! $scan || ! in_array( $status, array( 'completed', 'partial' ), true ) ) {
			return 0;
		}
		return (int) $scan['counts']['eligible'] + (int) $scan['counts']['orphan_eligible'];
	}

	/**
	 * Enqueues assets on plugin screens only.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'thg-admin', THGUARD_URL . 'admin/css/admin.css', array(), THGUARD_VERSION );
		wp_enqueue_script( 'thg-admin', THGUARD_URL . 'admin/js/admin.js', array( 'wp-i18n' ), THGUARD_VERSION, true );
		wp_set_script_translations( 'thg-admin', 'transient-heartbeat-guard', THGUARD_DIR . 'languages' );
		wp_localize_script(
			'thg-admin',
			'thgAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( Admin_Actions::AJAX_NONCE ),
				'scannerUrl' => admin_url( 'admin.php?page=thg-scanner' ),
				'cleanupUrl' => admin_url( 'admin.php?page=thg-cleanup' ),
				'autoScan'   => (bool) Settings::get( 'auto_scan' ),
			)
		);
	}

	/**
	 * Shows an optional notice on the WordPress Dashboard.
	 *
	 * @return void
	 */
	public function dashboard_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || ! Settings::get( 'admin_notices' ) || ! Settings::features_enabled() || ! Capabilities::current_user_can_manage() ) {
			return;
		}
		$job = Cleanup_Manager::get_job();
		if ( $job && 'interrupted' === $job['status'] ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Transient & Heartbeat Guard: the last cleanup was interrupted. Re-running expired-only cleanup is safe.', 'transient-heartbeat-guard' ),
				esc_url( admin_url( 'admin.php?page=thg-cleanup' ) ),
				esc_html__( 'Open Cleanup Center', 'transient-heartbeat-guard' )
			);
			return;
		}
		$count = self::cleanup_badge_count();
		if ( $count > 0 ) {
			printf(
				'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of entries. */
						_n( 'Transient & Heartbeat Guard: %d verified-expired transient entry is ready for review.', 'Transient & Heartbeat Guard: %d verified-expired transient entries are ready for review.', $count, 'transient-heartbeat-guard' ),
						$count
					)
				),
				esc_url( admin_url( 'admin.php?page=thg-cleanup' ) ),
				esc_html__( 'Review cleanup', 'transient-heartbeat-guard' )
			);
		}
	}

	/**
	 * Adds a link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=thg-overview' ) ), esc_html__( 'Open', 'transient-heartbeat-guard' ) )
		);
		return $links;
	}
}
