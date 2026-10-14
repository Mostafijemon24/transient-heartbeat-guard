<?php
/**
 * Cleanup Center screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Admin\Admin_Pages;
use TransientHeartbeatGuard\Diagnostics;
use TransientHeartbeatGuard\Transient_Classifier;

defined( 'ABSPATH' ) || exit;

$thguard_scan    = $data['scan'];
$thguard_status  = $data['status'];
$thguard_job     = $data['job'];
$thguard_running = $data['running'] && $thguard_job && 'running' === $thguard_job['status'];
$thguard_has     = $thguard_scan && in_array( $thguard_status, array( 'completed', 'partial', 'outdated' ), true );
$thguard_limit   = 200;
?>
<div class="thg-card" data-thg-cleanup-panel data-thg-running-job="<?php echo $thguard_running ? esc_attr( $thguard_job['id'] ) : ''; ?>">
	<div class="thg-progress-wrap" data-thg-cleanup-progress <?php echo $thguard_running ? '' : 'hidden'; ?>>
		<div class="thg-progress-head"><strong><?php esc_html_e( 'Removing expired transients in batches…', 'transient-heartbeat-guard' ); ?></strong><span data-thg-progress-pct>0%</span></div>
		<div class="thg-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="thg-progress__bar"></div></div>
		<p class="thg-muted" data-thg-progress-text>
			<?php
			/* translators: %d: batch size. */
			echo esc_html( sprintf( __( 'Batch size %d · re-verifying expiration before each delete', 'transient-heartbeat-guard' ), $data['settings']['batch_size'] ) );
			?>
		</p>
		<button type="button" class="button" data-thg-cleanup-cancel><?php esc_html_e( 'Cancel cleanup', 'transient-heartbeat-guard' ); ?></button>
	</div>
</div>

<?php if ( $thguard_job && ! $thguard_running && 'running' !== $thguard_job['status'] ) : ?>
	<?php
	$thguard_ok    = 'completed' === $thguard_job['status'];
	$thguard_class = $thguard_ok ? 'success' : ( in_array( $thguard_job['status'], array( 'failed' ), true ) ? 'error' : 'warning' );
	?>
	<div class="thg-card thg-result thg-result--<?php echo esc_attr( $thguard_class ); ?>">
		<div class="thg-card__body">
			<h2 class="thg-h2">
				<?php
				/* translators: 1: status, 2: date. */
				echo esc_html( sprintf( __( 'Last cleanup: %1$s · %2$s', 'transient-heartbeat-guard' ), Diagnostics::status_label( $thguard_job['status'] ), Admin_Pages::datetime( $thguard_job['finished_at'] ) ) );
				?>
			</h2>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: removed, 2: orphan timeouts removed, 3: skipped, 4: failed, 5: size. */
						__( 'Removed %1$d expired transients and %2$d orphaned timeouts · %3$d skipped · %4$d failed · ~%5$s freed. Expiration was re-verified at deletion time for each record.', 'transient-heartbeat-guard' ),
						$thguard_job['removed'],
						$thguard_job['orphan_removed'],
						$thguard_job['skipped'],
						$thguard_job['failed'],
						size_format( $thguard_job['bytes_freed'] )
					)
				);
				?>
			</p>
			<?php
			foreach ( array(
				'skipped' => __( 'Skipped entries', 'transient-heartbeat-guard' ),
				'failed'  => __( 'Failed entries', 'transient-heartbeat-guard' ),
			) as $thguard_type => $thguard_title ) :
				?>
				<?php if ( ! empty( $thguard_job[ $thguard_type . '_items' ] ) ) : ?>
					<details class="thg-details">
						<summary><?php echo esc_html( $thguard_title . ' (' . $thguard_job[ $thguard_type ] . ')' ); ?></summary>
						<ul>
							<?php foreach ( $thguard_job[ $thguard_type . '_items' ] as $thguard_item ) : ?>
								<li><code><?php echo esc_html( $thguard_item['n'] ); ?></code> — <?php echo esc_html( 'db_error' === $thguard_item['r'] ? __( 'Database error', 'transient-heartbeat-guard' ) : ( 'value_delete_failed' === $thguard_item['r'] ? __( 'Value row could not be deleted', 'transient-heartbeat-guard' ) : Transient_Classifier::reason_label( $thguard_item['r'] ) ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
			<?php endforeach; ?>
			<p class="thg-actions">
				<a class="button" href="<?php echo esc_url( add_query_arg( 'thguard_autostart', '1', admin_url( 'admin.php?page=thg-scanner' ) ) ); ?>"><?php esc_html_e( 'Re-scan', 'transient-heartbeat-guard' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-logs' ) ); ?>"><?php esc_html_e( 'View in logs', 'transient-heartbeat-guard' ); ?></a>
			</p>
		</div>
	</div>
<?php endif; ?>

<?php if ( ! $thguard_has ) : ?>
	<div class="thg-card thg-empty">
		<span class="dashicons dashicons-trash" aria-hidden="true"></span>
		<h2><?php esc_html_e( 'No cleanup candidates', 'transient-heartbeat-guard' ); ?></h2>
		<p><?php esc_html_e( 'Run a transient scan first to identify expired entries that are safe to remove.', 'transient-heartbeat-guard' ); ?></p>
		<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'thguard_autostart', '1', admin_url( 'admin.php?page=thg-scanner' ) ) ); ?>"><?php esc_html_e( 'Scan transients', 'transient-heartbeat-guard' ); ?></a>
	</div>
	<?php return; ?>
<?php endif; ?>

<?php
$thguard_counts     = $thguard_scan['counts'];
$thguard_ready      = $thguard_counts['eligible'] + $thguard_counts['orphan_eligible'];
$thguard_candidates = array();
$thguard_flagged    = array();
foreach ( $thguard_scan['records'] as $thguard_r ) {
	if ( Transient_Classifier::ELIGIBLE === $thguard_r['k'] ) {
		$thguard_candidates[] = $thguard_r;
	} elseif ( 'protected' === $thguard_r['r'] ) {
		$thguard_flagged[] = $thguard_r;
	}
}
$thguard_allow_flag = 'flag' === $data['settings']['uncertain_handling'];
?>

<?php if ( 'outdated' === $thguard_status ) : ?>
	<div class="thg-callout thg-callout--warning"><?php esc_html_e( 'Scan results are outdated. Cleanup still re-verifies every entry at delete time, but re-scan for an accurate preview.', 'transient-heartbeat-guard' ); ?></div>
<?php endif; ?>

<div class="thg-metrics">
	<div class="thg-metric"><div class="thg-metric__label"><?php esc_html_e( 'Verified candidates', 'transient-heartbeat-guard' ); ?></div><div class="thg-metric__value thg-text-green"><?php echo esc_html( number_format_i18n( $thguard_ready ) ); ?></div><div class="thg-metric__sub"><?php esc_html_e( 'expired & safe to remove', 'transient-heartbeat-guard' ); ?></div></div>
	<div class="thg-metric"><div class="thg-metric__label"><?php esc_html_e( 'Excluded (uncertain)', 'transient-heartbeat-guard' ); ?></div><div class="thg-metric__value thg-text-amber"><?php echo esc_html( number_format_i18n( $thguard_counts['uncertain'] ) ); ?></div><div class="thg-metric__sub"><?php esc_html_e( 'kept — never bulk-deleted', 'transient-heartbeat-guard' ); ?></div></div>
	<div class="thg-metric"><div class="thg-metric__label"><?php esc_html_e( 'Est. rows affected', 'transient-heartbeat-guard' ); ?></div><div class="thg-metric__value"><?php echo esc_html( number_format_i18n( $thguard_scan['rows_eligible'] ) ); ?></div><div class="thg-metric__sub"><?php esc_html_e( 'value + timeout rows', 'transient-heartbeat-guard' ); ?></div></div>
	<div class="thg-metric"><div class="thg-metric__label"><?php esc_html_e( 'Est. storage freed', 'transient-heartbeat-guard' ); ?></div><div class="thg-metric__value"><?php echo esc_html( '~' . size_format( $thguard_scan['bytes']['eligible'] ) ); ?></div><div class="thg-metric__sub"><?php esc_html_e( 'approximate', 'transient-heartbeat-guard' ); ?></div></div>
</div>

<div class="thg-callout thg-callout--error">
	<strong><?php esc_html_e( 'Destructive action.', 'transient-heartbeat-guard' ); ?></strong>
	<?php
	/* translators: %d: uncertain count. */
	echo esc_html( sprintf( __( 'Deleted transient data cannot be restored — WordPress or plugins may regenerate it on demand. Only verified-expired entries are removed; the %d uncertain entries are excluded automatically.', 'transient-heartbeat-guard' ), $thguard_counts['uncertain'] ) );
	?>
</div>

<div class="thg-card">
	<div class="thg-card__head">
		<h2>
			<?php
			/* translators: %d: count. */
			echo esc_html( sprintf( __( 'Cleanup candidates (%d)', 'transient-heartbeat-guard' ), $thguard_ready ) );
			?>
		</h2>
	</div>
	<div class="thg-table-wrap">
		<table class="thg-table" data-thg-select-table>
			<thead><tr>
				<td class="thg-check"><input type="checkbox" data-thg-select-all aria-label="<?php esc_attr_e( 'Select all candidates', 'transient-heartbeat-guard' ); ?>"></td>
				<th scope="col"><?php esc_html_e( 'Logical transient', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Expired', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col" class="thg-num"><?php esc_html_e( 'Size', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Owner (hint)', 'transient-heartbeat-guard' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( ! $thguard_candidates ) : ?>
					<tr><td colspan="5" class="thg-muted"><?php esc_html_e( 'No verified-expired entries in the last scan.', 'transient-heartbeat-guard' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( array_slice( $thguard_candidates, 0, $thguard_limit ) as $thguard_r ) : ?>
					<tr>
						<td class="thg-check">
							<?php if ( 'orphan' !== $thguard_r['y'] ) : ?>
								<input type="checkbox" name="thguard_names[]" value="<?php echo esc_attr( $thguard_r['n'] ); ?>" aria-label="<?php echo esc_attr( Admin_Pages::record_key( $thguard_r ) ); ?>">
							<?php endif; ?>
						</td>
						<td><code class="thg-name"><?php echo esc_html( Admin_Pages::record_key( $thguard_r ) ); ?></code> <span class="thg-muted"><?php echo esc_html( Admin_Pages::type_label( $thguard_r ) ); ?></span></td>
						<td><?php echo esc_html( Admin_Pages::expiry_label( $thguard_r['e'], $thguard_r['r'] ) ); ?></td>
						<td class="thg-num"><?php echo esc_html( size_format( max( 1, $thguard_r['b'] ) ) ); ?></td>
						<td><?php echo esc_html( Transient_Classifier::owner_hint( Admin_Pages::record_key( $thguard_r ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<div class="thg-card__foot">
		<span class="thg-muted">
			<?php
			if ( count( $thguard_candidates ) > $thguard_limit ) {
				/* translators: 1: shown, 2: total. */
				echo esc_html( sprintf( __( 'Showing a sample of %1$d of %2$d candidates. Bulk cleanup processes all verified candidates.', 'transient-heartbeat-guard' ), $thguard_limit, $thguard_ready ) );
			} else {
				esc_html_e( 'Bulk cleanup processes every verified-expired entry, including ones created after this scan.', 'transient-heartbeat-guard' );
			}
			?>
		</span>
		<span class="thg-actions">
			<button type="button" class="button" data-thg-cleanup="selected" disabled><?php esc_html_e( 'Clean selected…', 'transient-heartbeat-guard' ); ?></button>
			<button type="button" class="button button-primary thg-button-danger" data-thg-cleanup="expired" data-thg-count="<?php echo esc_attr( $thguard_ready ); ?>" <?php disabled( $thguard_running || 0 === $thguard_ready || empty( $data['settings']['features_enabled'] ) ); ?>>
				<?php
				/* translators: %d: count. */
				echo esc_html( sprintf( __( 'Clean %d expired transients…', 'transient-heartbeat-guard' ), $thguard_ready ) );
				?>
			</button>
		</span>
	</div>
</div>

<?php if ( $thguard_flagged ) : ?>
	<div class="thg-card">
		<div class="thg-card__head"><h2><?php esc_html_e( 'Excluded: possible operational use', 'transient-heartbeat-guard' ); ?></h2></div>
		<div class="thg-card__body">
			<p class="thg-muted">
				<?php
				echo $thguard_allow_flag
					? esc_html__( 'These expired entries match lock/queue/session patterns and are never bulk-deleted. "Flag for manual review" is enabled, so you may select them explicitly above with "Clean selected".', 'transient-heartbeat-guard' )
					: esc_html__( 'These expired entries match lock/queue/session patterns and are excluded from cleanup. Enable "Flag for manual review" in Settings to allow explicit selection.', 'transient-heartbeat-guard' );
				?>
			</p>
			<table class="thg-table">
				<tbody>
					<?php foreach ( array_slice( $thguard_flagged, 0, $thguard_limit ) as $thguard_r ) : ?>
						<tr>
							<td class="thg-check">
								<?php if ( $thguard_allow_flag ) : ?>
									<input type="checkbox" name="thguard_names[]" value="<?php echo esc_attr( $thguard_r['n'] ); ?>" aria-label="<?php echo esc_attr( Admin_Pages::record_key( $thguard_r ) ); ?>">
								<?php endif; ?>
							</td>
							<td><code class="thg-name"><?php echo esc_html( Admin_Pages::record_key( $thguard_r ) ); ?></code></td>
							<td><?php echo esc_html( Admin_Pages::expiry_label( $thguard_r['e'], $thguard_r['r'] ) ); ?></td>
							<td><span class="thg-badge thg-badge--uncertain"><?php esc_html_e( 'Excluded', 'transient-heartbeat-guard' ); ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
<?php endif; ?>
