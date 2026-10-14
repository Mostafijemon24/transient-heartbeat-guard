<?php
/**
 * Overview screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Activity_Log;
use TransientHeartbeatGuard\Admin\Admin_Pages;
use TransientHeartbeatGuard\Diagnostics;
use TransientHeartbeatGuard\Heartbeat_Policy;

defined( 'ABSPATH' ) || exit;

$thguard_scan    = $data['scan'];
$thguard_status  = $data['status'];
$thguard_policy  = $data['policy'];
$thguard_active  = Heartbeat_Policy::is_active( $thguard_policy );
$thguard_labels  = Heartbeat_Policy::preset_labels();
$thguard_ext     = wp_using_ext_object_cache();
$thguard_has     = $thguard_scan && in_array( $thguard_status, array( 'completed', 'partial', 'outdated' ), true );
$thguard_counts  = $thguard_has ? $thguard_scan['counts'] : null;
$thguard_expired = $thguard_has ? $thguard_counts['eligible'] + $thguard_counts['protected'] + $thguard_counts['orphan_eligible'] : 0;
$thguard_ready   = $thguard_has ? $thguard_counts['eligible'] + $thguard_counts['orphan_eligible'] : 0;
$thguard_job     = $data['job'];
$thguard_scanurl = add_query_arg( 'thguard_autostart', '1', admin_url( 'admin.php?page=thg-scanner' ) );
$thguard_auto    = ! empty( $data['settings']['auto_scan'] ) && ! empty( $data['settings']['features_enabled'] ) && in_array( $thguard_status, array( 'not_scanned', 'outdated' ), true );

$thguard_attention = array();
if ( $thguard_ext ) {
	$thguard_attention[] = array( 'warning', __( 'Persistent object cache detected', 'transient-heartbeat-guard' ), __( 'Transients may live in the cache; scans only see database rows.', 'transient-heartbeat-guard' ), 'thg-diagnostics', __( 'Diagnostics', 'transient-heartbeat-guard' ) );
}
if ( $thguard_ready > 0 && 'outdated' !== $thguard_status ) {
	/* translators: %d: count. */
	$thguard_attention[] = array( 'info', sprintf( _n( '%d verified cleanup candidate', '%d verified cleanup candidates', $thguard_ready, 'transient-heartbeat-guard' ), $thguard_ready ), __( 'Expired entries are ready to review and remove.', 'transient-heartbeat-guard' ), 'thg-cleanup', __( 'Cleanup', 'transient-heartbeat-guard' ) );
}
if ( in_array( $thguard_status, array( 'failed', 'cancelled', 'outdated', 'partial' ), true ) ) {
	/* translators: %s: status label. */
	$thguard_attention[] = array( 'failed' === $thguard_status ? 'error' : 'warning', sprintf( __( 'Last scan: %s', 'transient-heartbeat-guard' ), Diagnostics::status_label( $thguard_status ) ), __( 'Re-run the scan for current results.', 'transient-heartbeat-guard' ), 'thg-scanner', __( 'Scanner', 'transient-heartbeat-guard' ) );
}
if ( $thguard_job && in_array( $thguard_job['status'], array( 'interrupted', 'failed', 'partial' ), true ) ) {
	/* translators: %s: status label. */
	$thguard_attention[] = array( 'warning', sprintf( __( 'Last cleanup: %s', 'transient-heartbeat-guard' ), Diagnostics::status_label( $thguard_job['status'] ) ), __( 'Expired-only cleanup is safe to retry.', 'transient-heartbeat-guard' ), 'thg-logs', __( 'Logs', 'transient-heartbeat-guard' ) );
}
?>
<div data-thg-autoscan="<?php echo $thguard_auto ? esc_url( $thguard_scanurl ) : ''; ?>"></div>

<?php if ( 'not_scanned' === $thguard_status ) : ?>
	<div class="thg-card thg-welcome">
		<div class="thg-welcome__icon" aria-hidden="true"><span class="dashicons dashicons-shield"></span></div>
		<div>
			<h2><?php esc_html_e( 'Welcome to Transient & Heartbeat Guard', 'transient-heartbeat-guard' ); ?></h2>
			<p><?php esc_html_e( 'No scan has run yet. Start by inspecting your transient storage — nothing is deleted until you review and confirm.', 'transient-heartbeat-guard' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $thguard_scanurl ); ?>"><?php esc_html_e( 'Scan transients', 'transient-heartbeat-guard' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-heartbeat' ) ); ?>"><?php esc_html_e( 'Configure Heartbeat', 'transient-heartbeat-guard' ); ?></a>
			</p>
		</div>
	</div>
<?php else : ?>
	<p class="thg-actions">
		<a class="button button-primary" href="<?php echo esc_url( $thguard_scanurl ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Scan transients', 'transient-heartbeat-guard' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-heartbeat' ) ); ?>"><?php esc_html_e( 'Configure Heartbeat', 'transient-heartbeat-guard' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-cleanup' ) ); ?>"><?php esc_html_e( 'Open Cleanup Center', 'transient-heartbeat-guard' ); ?></a>
	</p>
<?php endif; ?>

<div class="thg-metrics">
	<div class="thg-metric">
		<div class="thg-metric__label"><?php esc_html_e( 'Expired candidates', 'transient-heartbeat-guard' ); ?></div>
		<div class="thg-metric__value thg-text-red"><?php echo $thguard_has ? esc_html( number_format_i18n( $thguard_expired ) ) : '—'; ?></div>
		<div class="thg-metric__sub"><?php echo $thguard_has ? esc_html__( 'expired entries in last scan, incl. excluded', 'transient-heartbeat-guard' ) : esc_html__( 'run a scan to measure', 'transient-heartbeat-guard' ); ?></div>
	</div>
	<div class="thg-metric">
		<div class="thg-metric__label"><?php esc_html_e( 'Verified for cleanup', 'transient-heartbeat-guard' ); ?></div>
		<div class="thg-metric__value thg-text-green"><?php echo $thguard_has ? esc_html( number_format_i18n( $thguard_ready ) ) : '—'; ?></div>
		<div class="thg-metric__sub">
			<?php
			if ( $thguard_has ) {
				/* translators: %d: count. */
				echo esc_html( sprintf( __( '%d excluded as uncertain', 'transient-heartbeat-guard' ), $thguard_counts['uncertain'] ) );
			} else {
				esc_html_e( 'nothing measured yet', 'transient-heartbeat-guard' );
			}
			?>
		</div>
	</div>
	<div class="thg-metric">
		<div class="thg-metric__label"><?php esc_html_e( 'Heartbeat policy', 'transient-heartbeat-guard' ); ?></div>
		<div class="thg-metric__value thg-metric__value--text"><?php echo esc_html( $thguard_active ? $thguard_labels[ $thguard_policy['preset'] ] : __( 'WordPress default', 'transient-heartbeat-guard' ) ); ?></div>
		<div class="thg-metric__sub">
			<?php
			if ( $thguard_active ) {
				/* translators: 1: editor interval, 2: frontend interval. */
				echo esc_html( sprintf( __( 'editor %1$s · frontend %2$s', 'transient-heartbeat-guard' ), Heartbeat_Policy::format( $thguard_policy['editor'] ), Heartbeat_Policy::format( $thguard_policy['frontend'] ) ) );
			} else {
				esc_html_e( 'no changes applied', 'transient-heartbeat-guard' );
			}
			?>
		</div>
	</div>
	<div class="thg-metric">
		<div class="thg-metric__label"><?php esc_html_e( 'Object cache', 'transient-heartbeat-guard' ); ?></div>
		<div class="thg-metric__value thg-metric__value--text <?php echo $thguard_ext ? 'thg-text-amber' : ''; ?>"><?php echo $thguard_ext ? esc_html__( 'Detected', 'transient-heartbeat-guard' ) : esc_html__( 'None', 'transient-heartbeat-guard' ); ?></div>
		<div class="thg-metric__sub"><?php echo $thguard_ext ? esc_html__( 'DB may not show all transients', 'transient-heartbeat-guard' ) : esc_html__( 'DB shows full set', 'transient-heartbeat-guard' ); ?></div>
	</div>
</div>

<div class="thg-grid-2">
	<div class="thg-card">
		<div class="thg-card__head"><h2><span class="dashicons dashicons-database" aria-hidden="true"></span> <?php esc_html_e( 'Database hygiene', 'transient-heartbeat-guard' ); ?></h2></div>
		<div class="thg-card__body">
			<dl class="thg-kv">
				<div><dt><?php esc_html_e( 'Last scan', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_scan ? Admin_Pages::datetime( $thguard_scan['finished_at'] ? $thguard_scan['finished_at'] : $thguard_scan['started_at'] ) : __( 'Never', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Scan status', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( Diagnostics::status_label( $thguard_status ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Expired candidates', 'transient-heartbeat-guard' ); ?></dt><dd class="thg-text-red"><?php echo $thguard_has ? esc_html( number_format_i18n( $thguard_expired ) ) : '—'; ?></dd></div>
				<div><dt><?php esc_html_e( 'Verified for cleanup', 'transient-heartbeat-guard' ); ?></dt><dd class="thg-text-green"><?php echo $thguard_has ? esc_html( number_format_i18n( $thguard_ready ) ) : '—'; ?></dd></div>
				<div><dt><?php esc_html_e( 'Est. reclaimable storage', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo $thguard_has ? esc_html( '~' . size_format( $thguard_scan['bytes']['eligible'] ) ) : '—'; ?></dd></div>
				<div><dt><?php esc_html_e( 'Object cache', 'transient-heartbeat-guard' ); ?></dt><dd class="<?php echo $thguard_ext ? 'thg-text-amber' : ''; ?>"><?php echo $thguard_ext ? esc_html__( 'Detected', 'transient-heartbeat-guard' ) : esc_html__( 'Not detected', 'transient-heartbeat-guard' ); ?></dd></div>
			</dl>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-cleanup' ) ); ?>"><?php esc_html_e( 'Review cleanup candidates →', 'transient-heartbeat-guard' ); ?></a>
		</div>
	</div>
	<div class="thg-card">
		<div class="thg-card__head"><h2><span class="dashicons dashicons-heart" aria-hidden="true"></span> <?php esc_html_e( 'Heartbeat policy', 'transient-heartbeat-guard' ); ?></h2></div>
		<div class="thg-card__body">
			<dl class="thg-kv">
				<div><dt><?php esc_html_e( 'Current policy', 'transient-heartbeat-guard' ); ?></dt><dd><strong><?php echo esc_html( $thguard_active ? $thguard_labels[ $thguard_policy['preset'] ] : __( 'WordPress default', 'transient-heartbeat-guard' ) ); ?></strong></dd></div>
				<div><dt><?php esc_html_e( 'Dashboard', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['dashboard'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Post editor', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['editor'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Frontend', 'transient-heartbeat-guard' ); ?></dt><dd><?php echo esc_html( $thguard_active ? Heartbeat_Policy::format( $thguard_policy['frontend'] ) : __( 'Core default', 'transient-heartbeat-guard' ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Autosave / post-lock', 'transient-heartbeat-guard' ); ?></dt><dd class="thg-text-green"><strong><?php esc_html_e( 'Preserved', 'transient-heartbeat-guard' ); ?></strong></dd></div>
			</dl>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="thg-inline-form">
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-heartbeat' ) ); ?>"><?php esc_html_e( 'Adjust policy →', 'transient-heartbeat-guard' ); ?></a>
				<input type="hidden" name="action" value="thguard_reset_heartbeat">
				<input type="hidden" name="return" value="thg-overview">
				<?php wp_nonce_field( 'thguard_reset_heartbeat' ); ?>
				<button type="submit" class="button button-secondary" <?php disabled( ! $thguard_active ); ?> data-thg-confirm-submit="<?php esc_attr_e( 'Reset Heartbeat to WordPress default behavior?', 'transient-heartbeat-guard' ); ?>"><?php esc_html_e( 'Reset to default', 'transient-heartbeat-guard' ); ?></button>
			</form>
		</div>
	</div>
</div>

<div class="thg-grid-2">
	<div class="thg-card">
		<div class="thg-card__head"><h2><?php esc_html_e( 'Attention required', 'transient-heartbeat-guard' ); ?></h2></div>
		<div class="thg-card__body">
			<?php if ( ! $thguard_attention ) : ?>
				<p class="thg-muted"><?php esc_html_e( 'Nothing needs attention right now.', 'transient-heartbeat-guard' ); ?></p>
			<?php else : ?>
				<ul class="thg-list">
					<?php foreach ( $thguard_attention as $thguard_item ) : ?>
						<li>
							<span class="thg-dot thg-dot--<?php echo esc_attr( $thguard_item[0] ); ?>" aria-hidden="true"></span>
							<div class="thg-list__main"><strong><?php echo esc_html( $thguard_item[1] ); ?></strong><span><?php echo esc_html( $thguard_item[2] ); ?></span></div>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $thguard_item[3] ) ); ?>"><?php echo esc_html( $thguard_item[4] ); ?> →</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
	<div class="thg-card">
		<div class="thg-card__head"><h2><?php esc_html_e( 'Recent activity', 'transient-heartbeat-guard' ); ?></h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=thg-logs' ) ); ?>"><?php esc_html_e( 'View all →', 'transient-heartbeat-guard' ); ?></a></div>
		<div class="thg-card__body">
			<?php $thguard_recent = Activity_Log::query( array( 'limit' => 5 ) ); ?>
			<?php if ( ! $thguard_recent ) : ?>
				<p class="thg-muted"><?php esc_html_e( 'No activity recorded yet.', 'transient-heartbeat-guard' ); ?></p>
			<?php else : ?>
				<ul class="thg-list">
					<?php foreach ( $thguard_recent as $thguard_entry ) : ?>
						<li>
							<span class="thg-dot thg-dot--<?php echo esc_attr( $thguard_entry['severity'] ); ?>" aria-hidden="true"></span>
							<div class="thg-list__main"><strong><?php echo esc_html( $thguard_entry['label'] ); ?></strong></div>
							<time class="thg-muted"><?php echo esc_html( Admin_Pages::datetime( $thguard_entry['time'] ) ); ?></time>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</div>
