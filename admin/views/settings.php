<?php
/**
 * Settings screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Settings;

defined( 'ABSPATH' ) || exit;

$thguard_s        = $data['settings'];
$thguard_sections = array(
	__( 'General', 'transient-heartbeat-guard' )           => array(
		array( 'features_enabled', 'toggle', __( 'Enable plugin features', 'transient-heartbeat-guard' ), __( 'Master switch for scanning, cleanup and Heartbeat management', 'transient-heartbeat-guard' ) ),
		array( 'admin_notices', 'toggle', __( 'Show admin notices', 'transient-heartbeat-guard' ), __( 'Show a notice on the WordPress Dashboard when cleanup candidates or interrupted jobs exist', 'transient-heartbeat-guard' ) ),
		array( 'auto_scan', 'toggle', __( 'Auto-scan on overview load', 'transient-heartbeat-guard' ), __( 'Starts a scan when the Overview opens and results are missing or outdated. Off by default to avoid unnecessary queries', 'transient-heartbeat-guard' ) ),
	),
	__( 'Transient Cleanup', 'transient-heartbeat-guard' ) => array(
		array( 'batch_size', 'number', __( 'Cleanup batch size', 'transient-heartbeat-guard' ), __( 'Entries processed per request (50–1000), bounded to avoid timeouts', 'transient-heartbeat-guard' ) ),
		array( 'scan_limit', 'number', __( 'Scan row limit', 'transient-heartbeat-guard' ), __( 'Maximum transient rows inspected per scan (500–50000)', 'transient-heartbeat-guard' ) ),
		array( 'uncertain_handling', 'select', __( 'Uncertain-entry handling', 'transient-heartbeat-guard' ), __( 'Expired entries that look like locks, queues or sessions are never bulk-deleted', 'transient-heartbeat-guard' ) ),
		array( 'retention_days', 'number', __( 'Log retention (days)', 'transient-heartbeat-guard' ), __( 'Older activity entries are pruned automatically (7–365)', 'transient-heartbeat-guard' ) ),
	),
	__( 'Heartbeat', 'transient-heartbeat-guard' )         => array(
		array( 'manage_heartbeat', 'toggle', __( 'Manage Heartbeat policy', 'transient-heartbeat-guard' ), __( 'Allow this plugin to apply the Heartbeat policy', 'transient-heartbeat-guard' ) ),
	),
	__( 'Diagnostics', 'transient-heartbeat-guard' )       => array(
		array( 'debug_logging', 'toggle', __( 'Debug logging', 'transient-heartbeat-guard' ), __( 'Also log scan starts and every cleanup batch (sanitized)', 'transient-heartbeat-guard' ) ),
		array( 'object_cache_detect', 'toggle', __( 'Object-cache detection', 'transient-heartbeat-guard' ), __( 'Detect a persistent cache and warn that database scans may be incomplete', 'transient-heartbeat-guard' ) ),
	),
);
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="thg-settings">
	<input type="hidden" name="action" value="thguard_save_settings">
	<?php wp_nonce_field( 'thguard_save_settings' ); ?>
	<?php foreach ( $thguard_sections as $thguard_title => $thguard_rows ) : ?>
		<div class="thg-card">
			<div class="thg-card__head"><h2><?php echo esc_html( $thguard_title ); ?></h2></div>
			<div class="thg-card__body">
				<?php foreach ( $thguard_rows as $thguard_row ) : ?>
					<?php
					list( $thguard_key, $thguard_type, $thguard_label, $thguard_hint ) = $thguard_row;
					$thguard_id = 'thg-setting-' . $thguard_key;
					?>
					<div class="thg-row">
						<div><label for="<?php echo esc_attr( $thguard_id ); ?>"><strong><?php echo esc_html( $thguard_label ); ?></strong></label><p class="thg-muted" id="<?php echo esc_attr( $thguard_id ); ?>-hint"><?php echo esc_html( $thguard_hint ); ?></p></div>
						<?php if ( 'toggle' === $thguard_type ) : ?>
							<label class="thg-toggle"><input type="checkbox" id="<?php echo esc_attr( $thguard_id ); ?>" name="thguard_settings[<?php echo esc_attr( $thguard_key ); ?>]" value="1" aria-describedby="<?php echo esc_attr( $thguard_id ); ?>-hint" <?php checked( $thguard_s[ $thguard_key ] ); ?>><span class="thg-toggle__track" aria-hidden="true"></span></label>
						<?php elseif ( 'number' === $thguard_type ) : ?>
							<input type="number" class="small-text" id="<?php echo esc_attr( $thguard_id ); ?>" name="thguard_settings[<?php echo esc_attr( $thguard_key ); ?>]" value="<?php echo esc_attr( $thguard_s[ $thguard_key ] ); ?>" min="<?php echo esc_attr( Settings::BOUNDS[ $thguard_key ][0] ); ?>" max="<?php echo esc_attr( Settings::BOUNDS[ $thguard_key ][1] ); ?>" aria-describedby="<?php echo esc_attr( $thguard_id ); ?>-hint">
						<?php else : ?>
							<select id="<?php echo esc_attr( $thguard_id ); ?>" name="thguard_settings[<?php echo esc_attr( $thguard_key ); ?>]" aria-describedby="<?php echo esc_attr( $thguard_id ); ?>-hint">
								<option value="exclude" <?php selected( $thguard_s[ $thguard_key ], 'exclude' ); ?>><?php esc_html_e( 'Always exclude (safe)', 'transient-heartbeat-guard' ); ?></option>
								<option value="flag" <?php selected( $thguard_s[ $thguard_key ], 'flag' ); ?>><?php esc_html_e( 'Flag for manual review (allow explicit selection)', 'transient-heartbeat-guard' ); ?></option>
							</select>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endforeach; ?>
	<p class="thg-actions">
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'transient-heartbeat-guard' ); ?></button>
		<button type="submit" class="button" form="thg-settings-reset" data-thg-confirm-submit="<?php esc_attr_e( 'Restore all settings to their defaults?', 'transient-heartbeat-guard' ); ?>"><?php esc_html_e( 'Restore defaults', 'transient-heartbeat-guard' ); ?></button>
	</p>
</form>
<form id="thg-settings-reset" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="thguard_reset_settings">
	<?php wp_nonce_field( 'thguard_reset_settings' ); ?>
</form>
