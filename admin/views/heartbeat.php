<?php
/**
 * Heartbeat Control screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Heartbeat_Policy;

defined( 'ABSPATH' ) || exit;

$thguard_policy   = $data['policy'];
$thguard_active   = Heartbeat_Policy::is_active( $thguard_policy );
$thguard_labels   = Heartbeat_Policy::preset_labels();
$thguard_presets  = Heartbeat_Policy::presets();
$thguard_option   = static function ( $value ) {
	if ( 'off' === $value ) {
		return __( 'Disabled (unless a script requires it)', 'transient-heartbeat-guard' );
	}
	return Heartbeat_Policy::format( $value );
};
$thguard_contexts = array(
	'dashboard' => array( __( 'WordPress admin / Dashboard', 'transient-heartbeat-guard' ), __( 'Notifications and admin Heartbeat (core default 60s)', 'transient-heartbeat-guard' ), Heartbeat_Policy::DASHBOARD_VALUES ),
	'editor'    => array( __( 'Post & page editor', 'transient-heartbeat-guard' ), __( 'Powers post locking and classic-editor autosave. Capped at 120s (post locks expire after 150s).', 'transient-heartbeat-guard' ), Heartbeat_Policy::EDITOR_VALUES ),
	'frontend'  => array( __( 'Frontend', 'transient-heartbeat-guard' ), __( 'Only loaded when a theme or plugin enqueues it', 'transient-heartbeat-guard' ), Heartbeat_Policy::FRONTEND_VALUES ),
);
?>
<div class="thg-callout thg-callout--info">
	<?php esc_html_e( 'The WordPress Heartbeat API runs periodic admin-ajax requests that power autosave, post locking and live notifications. Slowing it reduces request frequency, but this is a configuration change, not a measured speed improvement. Autosave and post locking stay enabled.', 'transient-heartbeat-guard' ); ?>
</div>

<?php if ( empty( $data['settings']['manage_heartbeat'] ) ) : ?>
	<div class="thg-callout thg-callout--warning"><?php esc_html_e( 'Heartbeat management is turned off in Settings. You can edit the policy, but it is not applied until "Manage Heartbeat policy" is enabled.', 'transient-heartbeat-guard' ); ?></div>
<?php endif; ?>

<div class="thg-grid-2 thg-grid-2--wide">
	<form class="thg-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-thg-heartbeat-form data-thg-presets="<?php echo esc_attr( wp_json_encode( $thguard_presets ) ); ?>">
		<input type="hidden" name="action" value="thguard_save_heartbeat">
		<input type="hidden" name="preset" value="<?php echo esc_attr( $thguard_policy['preset'] ); ?>" data-thg-preset-input>
		<?php wp_nonce_field( 'thguard_save_heartbeat' ); ?>
		<div class="thg-card__head"><h2><?php esc_html_e( 'Policy configuration', 'transient-heartbeat-guard' ); ?></h2><span class="thg-dirty" data-thg-dirty hidden><?php esc_html_e( 'Unsaved changes', 'transient-heartbeat-guard' ); ?></span></div>
		<div class="thg-card__body">
			<div class="thg-row">
				<div><label for="thg-hb-enabled"><strong><?php esc_html_e( 'Enabled', 'transient-heartbeat-guard' ); ?></strong></label><p class="thg-muted"><?php esc_html_e( 'When off, WordPress default Heartbeat behavior applies.', 'transient-heartbeat-guard' ); ?></p></div>
				<label class="thg-toggle"><input type="checkbox" id="thg-hb-enabled" name="enabled" value="1" <?php checked( $thguard_policy['enabled'] ); ?>><span class="thg-toggle__track" aria-hidden="true"></span></label>
			</div>
			<div class="thg-row thg-row--stack">
				<strong id="thg-presets-label"><?php esc_html_e( 'Presets', 'transient-heartbeat-guard' ); ?></strong>
				<div class="thg-segmented" role="group" aria-labelledby="thg-presets-label">
					<?php foreach ( array_keys( $thguard_presets ) as $thguard_key ) : ?>
						<button type="button" class="thg-segment<?php echo $thguard_key === $thguard_policy['preset'] ? ' is-active' : ''; ?>" data-thg-preset="<?php echo esc_attr( $thguard_key ); ?>" aria-pressed="<?php echo $thguard_key === $thguard_policy['preset'] ? 'true' : 'false'; ?>"><?php echo esc_html( $thguard_labels[ $thguard_key ] ); ?></button>
					<?php endforeach; ?>
					<span class="thg-segment thg-segment--static<?php echo 'custom' === $thguard_policy['preset'] ? ' is-active' : ''; ?>" data-thg-custom-indicator><?php echo esc_html( $thguard_labels['custom'] ); ?></span>
				</div>
				<p class="thg-muted"><?php esc_html_e( '"WordPress default" applies no changes. Choosing a frequency below switches to Custom.', 'transient-heartbeat-guard' ); ?></p>
			</div>
			<?php foreach ( $thguard_contexts as $thguard_ctx => $thguard_def ) : ?>
				<div class="thg-row">
					<div><label for="thg-hb-<?php echo esc_attr( $thguard_ctx ); ?>"><strong><?php echo esc_html( $thguard_def[0] ); ?></strong></label><p class="thg-muted"><?php echo esc_html( $thguard_def[1] ); ?></p></div>
					<select id="thg-hb-<?php echo esc_attr( $thguard_ctx ); ?>" name="<?php echo esc_attr( $thguard_ctx ); ?>" data-thg-context="<?php echo esc_attr( $thguard_ctx ); ?>">
						<?php foreach ( $thguard_def[2] as $thguard_value ) : ?>
							<option value="<?php echo esc_attr( $thguard_value ); ?>" <?php selected( (string) $thguard_policy[ $thguard_ctx ], (string) $thguard_value ); ?>><?php echo esc_html( $thguard_option( $thguard_value ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php endforeach; ?>
			<div class="thg-callout thg-callout--warning" data-thg-editor-warning <?php echo (int) $thguard_policy['editor'] >= Heartbeat_Policy::EDITOR_WARNING_THRESHOLD ? '' : 'hidden'; ?>>
				<strong><?php esc_html_e( 'Editor interval ≥ 60s.', 'transient-heartbeat-guard' ); ?></strong>
				<?php esc_html_e( 'Post-lock refresh and classic-editor autosave will be noticeably slower. Still functional, but not recommended for multi-author sites.', 'transient-heartbeat-guard' ); ?>
			</div>
		</div>
		<div class="thg-card__foot">
			<span class="thg-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save policy', 'transient-heartbeat-guard' ); ?></button>
				<button type="submit" class="button" form="thg-hb-reset" data-thg-confirm-submit="<?php esc_attr_e( 'Reset Heartbeat to WordPress default behavior?', 'transient-heartbeat-guard' ); ?>"><?php esc_html_e( 'Reset to WordPress default', 'transient-heartbeat-guard' ); ?></button>
			</span>
		</div>
	</form>

	<div class="thg-card">
		<div class="thg-card__head"><h2><?php esc_html_e( 'Active policy', 'transient-heartbeat-guard' ); ?></h2></div>
		<div class="thg-card__body">
			<dl class="thg-kv">
				<div><dt><?php esc_html_e( 'Status', 'transient-heartbeat-guard' ); ?></dt><dd class="<?php echo $thguard_active ? 'thg-text-green' : 'thg-muted'; ?>"><strong><?php echo $thguard_active ? esc_html__( 'Optimization active', 'transient-heartbeat-guard' ) : esc_html__( 'Not applied — WordPress defaults', 'transient-heartbeat-guard' ); ?></strong></dd></div>
				<div><dt><?php esc_html_e( 'Preset', 'transient-heartbeat-guard' ); ?></dt><dd><strong><?php echo esc_html( $thguard_labels[ $thguard_policy['preset'] ] ); ?></strong></dd></div>
				<div><dt><?php esc_html_e( 'Dashboard', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['dashboard'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Post editor', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['editor'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Frontend', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['frontend'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Autosave / post-lock', 'transient-heartbeat-guard' ); ?></dt><dd class="thg-text-green"><strong><?php esc_html_e( 'Preserved', 'transient-heartbeat-guard' ); ?></strong></dd></div>
			</dl>
			<p class="thg-muted"><?php esc_html_e( 'Applied via the documented heartbeat_settings filter and the wp.heartbeat.interval() API. Heartbeat is never deregistered. Reflects configuration only — not measured network traffic.', 'transient-heartbeat-guard' ); ?></p>
		</div>
	</div>
</div>
<form id="thg-hb-reset" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="thguard_reset_heartbeat">
	<?php wp_nonce_field( 'thguard_reset_heartbeat' ); ?>
</form>
