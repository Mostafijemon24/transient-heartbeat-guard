<?php
/**
 * Transient Scanner screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Admin\Admin_Pages;
use TransientHeartbeatGuard\Diagnostics;
use TransientHeartbeatGuard\Transient_Classifier;

defined( 'ABSPATH' ) || exit;

$thguard_scan   = $data['scan'];
$thguard_status = $data['status'];
$thguard_scope  = $thguard_scan ? $thguard_scan['scope'] : 'all';
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
$thguard_filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'all';
$thguard_paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$thguard_start  = ! empty( $_GET['thguard_autostart'] );
// phpcs:enable
$thguard_filters = array(
	'all'                           => __( 'All entries', 'transient-heartbeat-guard' ),
	Transient_Classifier::ELIGIBLE  => __( 'Eligible for cleanup', 'transient-heartbeat-guard' ),
	Transient_Classifier::PRESERVED => __( 'Preserved (valid)', 'transient-heartbeat-guard' ),
	Transient_Classifier::UNCERTAIN => __( 'Uncertain / excluded', 'transient-heartbeat-guard' ),
);
if ( ! isset( $thguard_filters[ $thguard_filter ] ) ) {
	$thguard_filter = 'all';
}
$thguard_has = $thguard_scan && 'scanning' !== $thguard_status;
?>
<div class="thg-card" data-thg-scanner data-thg-autostart="<?php echo $thguard_start && 'scanning' !== $thguard_status ? '1' : ''; ?>" data-thg-resume="<?php echo 'scanning' === $thguard_status ? '1' : ''; ?>">
	<div class="thg-card__body thg-scanbar">
		<div>
			<h2 class="thg-h2"><?php esc_html_e( 'Transient scan', 'transient-heartbeat-guard' ); ?></h2>
			<p class="thg-muted">
				<?php
				/* translators: 1: page size, 2: row limit. */
				echo esc_html( sprintf( __( 'Bounded inspection of transient rows in pages of %1$d, up to %2$s rows. Read-only — nothing is deleted here.', 'transient-heartbeat-guard' ), \TransientHeartbeatGuard\Transient_Scanner::PAGE_SIZE, number_format_i18n( $data['settings']['scan_limit'] ) ) );
				?>
			</p>
		</div>
		<div class="thg-scanbar__controls">
			<label class="screen-reader-text" for="thg-scan-scope"><?php esc_html_e( 'Scan scope', 'transient-heartbeat-guard' ); ?></label>
			<select id="thg-scan-scope">
				<option value="all" <?php selected( $thguard_scope, 'all' ); ?>><?php esc_html_e( 'Scope: All transients', 'transient-heartbeat-guard' ); ?></option>
				<option value="transients" <?php selected( $thguard_scope, 'transients' ); ?>><?php esc_html_e( 'Scope: Regular transients', 'transient-heartbeat-guard' ); ?></option>
				<option value="site_transients" <?php selected( $thguard_scope, 'site_transients' ); ?>><?php esc_html_e( 'Scope: Site transients', 'transient-heartbeat-guard' ); ?></option>
			</select>
			<button type="button" class="button button-primary" data-thg-scan <?php disabled( empty( $data['settings']['features_enabled'] ) ); ?>><?php echo $thguard_scan ? esc_html__( 'Re-scan', 'transient-heartbeat-guard' ) : esc_html__( 'Start scan', 'transient-heartbeat-guard' ); ?></button>
			<button type="button" class="button" data-thg-scan-cancel hidden><?php esc_html_e( 'Cancel scan', 'transient-heartbeat-guard' ); ?></button>
		</div>
	</div>
	<div class="thg-progress-wrap" data-thg-scan-progress hidden>
		<div class="thg-progress-head"><strong><?php esc_html_e( 'Scanning transient storage…', 'transient-heartbeat-guard' ); ?></strong><span data-thg-progress-pct>0%</span></div>
		<div class="thg-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="thg-progress__bar"></div></div>
		<p class="thg-muted" data-thg-progress-text></p>
	</div>
</div>

<?php if ( ! $thguard_has ) : ?>
	<?php if ( 'scanning' !== $thguard_status ) : ?>
		<div class="thg-card thg-empty">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<h2><?php esc_html_e( 'No scan results yet', 'transient-heartbeat-guard' ); ?></h2>
			<p><?php esc_html_e( 'Run a scan to inventory transient storage and identify expired entries.', 'transient-heartbeat-guard' ); ?></p>
		</div>
	<?php endif; ?>
	<?php return; ?>
<?php endif; ?>

<?php
$thguard_counts  = $thguard_scan['counts'];
$thguard_records = $thguard_scan['records'];
if ( 'all' !== $thguard_filter ) {
	$thguard_records = array_values(
		array_filter(
			$thguard_records,
			static function ( $r ) use ( $thguard_filter ) {
				return $r['k'] === $thguard_filter;
			}
		)
	);
}
$thguard_total        = count( $thguard_records );
$thguard_visible      = array_slice( $thguard_records, ( $thguard_paged - 1 ) * Admin_Pages::PER_PAGE, Admin_Pages::PER_PAGE );
$thguard_status_class = in_array( $thguard_status, array( 'completed' ), true ) ? 'success' : ( 'failed' === $thguard_status ? 'error' : 'warning' );
?>

<div class="thg-statusline">
	<span class="thg-badge thg-badge--<?php echo esc_attr( $thguard_status_class ); ?>"><?php echo esc_html( Diagnostics::status_label( $thguard_status ) ); ?></span>
	<span class="thg-muted">
		<?php
		/* translators: 1: date, 2: duration in seconds, 3: scope. */
		echo esc_html( sprintf( __( 'Scanned %1$s · %2$ss processing time · scope: %3$s', 'transient-heartbeat-guard' ), Admin_Pages::datetime( $thguard_scan['finished_at'] ? $thguard_scan['finished_at'] : $thguard_scan['started_at'] ), number_format_i18n( (float) $thguard_scan['duration'], 2 ), $thguard_scan['scope'] ) );
		?>
	</span>
</div>

<?php if ( 'failed' === $thguard_status ) : ?>
	<div class="thg-callout thg-callout--error"><?php echo esc_html( $thguard_scan['error'] ? $thguard_scan['error'] : __( 'The scan was interrupted before it finished. Results below are incomplete — run it again.', 'transient-heartbeat-guard' ) ); ?></div>
<?php elseif ( 'cancelled' === $thguard_status ) : ?>
	<div class="thg-callout thg-callout--warning"><?php esc_html_e( 'This scan was cancelled. Counts below are incomplete.', 'transient-heartbeat-guard' ); ?></div>
<?php elseif ( 'outdated' === $thguard_status ) : ?>
	<div class="thg-callout thg-callout--warning"><?php esc_html_e( 'These results are outdated (older than 24 hours or a cleanup ran since). Re-scan for current numbers.', 'transient-heartbeat-guard' ); ?></div>
<?php endif; ?>
<?php if ( in_array( 'row_limit', $thguard_scan['warnings'], true ) ) : ?>
	<div class="thg-callout thg-callout--warning"><?php esc_html_e( 'Partial results: the scan row limit was reached before all transient rows were inspected. Counts are lower bounds. Raise the limit in Settings to scan more.', 'transient-heartbeat-guard' ); ?></div>
<?php endif; ?>
<?php if ( in_array( 'network_skipped', $thguard_scan['warnings'], true ) ) : ?>
	<div class="thg-callout thg-callout--info"><?php esc_html_e( 'Network-wide site transients were not inspected: this requires a network administrator on the main site.', 'transient-heartbeat-guard' ); ?></div>
<?php endif; ?>

<div class="thg-stats">
	<?php
	$thguard_stats = array(
		array( __( 'Rows inspected', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_scan['rows_inspected'] ), '' ),
		array( __( 'Logical transients', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['logical'] ), '' ),
		array( __( 'Eligible (expired)', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['eligible'] ), 'thg-text-red' ),
		array( __( 'Preserved (valid)', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['preserved'] ), 'thg-text-green' ),
		array( __( 'Uncertain / excluded', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['uncertain'] ), 'thg-text-amber' ),
		array( __( 'No expiration recorded', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['no_expiration'] ), '' ),
		array( __( 'Orphaned timeouts', 'transient-heartbeat-guard' ), number_format_i18n( $thguard_counts['orphan_timeouts'] ), '' ),
		array( __( 'Est. reclaimable', 'transient-heartbeat-guard' ), '~' . size_format( $thguard_scan['bytes']['eligible'] ), '' ),
	);
	foreach ( $thguard_stats as $thguard_stat ) :
		?>
		<div class="thg-stat"><div class="thg-stat__label"><?php echo esc_html( $thguard_stat[0] ); ?></div><div class="thg-stat__value <?php echo esc_attr( $thguard_stat[2] ); ?>"><?php echo esc_html( $thguard_stat[1] ); ?></div></div>
	<?php endforeach; ?>
</div>

<div class="thg-callout thg-callout--info">
	<strong><?php esc_html_e( 'Object cache:', 'transient-heartbeat-guard' ); ?></strong>
	<?php
	if ( null === $thguard_scan['object_cache'] ) {
		esc_html_e( 'detection disabled in Settings.', 'transient-heartbeat-guard' );
	} elseif ( $thguard_scan['object_cache'] ) {
		esc_html_e( 'persistent object cache detected — WordPress stores new transients in the cache, so this database inventory may be incomplete. Database rows listed here are leftovers that the cache no longer uses.', 'transient-heartbeat-guard' );
	} else {
		esc_html_e( 'none detected — database inspection reflects the full transient set.', 'transient-heartbeat-guard' );
	}
	?>
	<?php esc_html_e( 'Sizes are approximate (bytes stored in the database). Timeout records are not counted as separate logical transients.', 'transient-heartbeat-guard' ); ?>
</div>

<div class="thg-card">
	<div class="thg-card__head">
		<h2><?php esc_html_e( 'Logical transient inventory', 'transient-heartbeat-guard' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="thguard_export_scan">
			<?php wp_nonce_field( 'thguard_export_scan' ); ?>
			<button type="submit" class="button button-small"><?php esc_html_e( 'Export CSV', 'transient-heartbeat-guard' ); ?></button>
		</form>
	</div>
	<nav class="thg-tabs" aria-label="<?php esc_attr_e( 'Filter records', 'transient-heartbeat-guard' ); ?>">
		<?php foreach ( $thguard_filters as $thguard_key => $thguard_label ) : ?>
			<a class="thg-tab<?php echo $thguard_key === $thguard_filter ? ' is-active' : ''; ?>" href="
			<?php
			echo esc_url(
				add_query_arg(
					array(
						'page'   => 'thg-scanner',
						'filter' => $thguard_key,
					),
					admin_url( 'admin.php' )
				)
			);
			?>
								" <?php echo $thguard_key === $thguard_filter ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $thguard_label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="thg-table-wrap">
		<table class="thg-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Logical transient', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Type', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Expiration', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col" class="thg-num"><?php esc_html_e( 'Size', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ownership (hint)', 'transient-heartbeat-guard' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Eligibility', 'transient-heartbeat-guard' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( ! $thguard_visible ) : ?>
					<tr><td colspan="6" class="thg-muted"><?php esc_html_e( 'No records match this filter.', 'transient-heartbeat-guard' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $thguard_visible as $thguard_r ) : ?>
					<tr>
						<td><code class="thg-name"><?php echo esc_html( Admin_Pages::record_key( $thguard_r ) ); ?></code></td>
						<td><?php echo esc_html( Admin_Pages::type_label( $thguard_r ) ); ?></td>
						<td><span class="thg-badge thg-badge--exp-<?php echo esc_attr( $thguard_r['k'] ); ?>"><?php echo esc_html( Admin_Pages::expiry_label( $thguard_r['e'], $thguard_r['r'] ) ); ?></span></td>
						<td class="thg-num"><?php echo esc_html( size_format( max( 1, $thguard_r['b'] ) ) ); ?></td>
						<td><?php echo esc_html( Transient_Classifier::owner_hint( Admin_Pages::record_key( $thguard_r ) ) ); ?></td>
						<td><span class="thg-badge thg-badge--<?php echo esc_attr( $thguard_r['k'] ); ?>" title="<?php echo esc_attr( Transient_Classifier::reason_label( $thguard_r['r'] ) ); ?>"><?php echo esc_html( Admin_Pages::kind_label( $thguard_r['k'] ) ); ?></span> <span class="thg-reason"><?php echo esc_html( Transient_Classifier::reason_label( $thguard_r['r'] ) ); ?></span></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<div class="thg-card__foot">
		<span class="thg-muted">
			<?php
			/* translators: 1: visible count, 2: total count. */
			echo esc_html( sprintf( __( 'Showing %1$d of %2$d records · payloads are never read or displayed', 'transient-heartbeat-guard' ), count( $thguard_visible ), $thguard_total ) );
			if ( $thguard_scan['records_truncated'] ) {
				echo ' · ' . esc_html__( 'list truncated to the first 1,000 records (counts above are complete)', 'transient-heartbeat-guard' );
			}
			?>
		</span>
		<?php
		Admin_Pages::pagination(
			$thguard_total,
			$thguard_paged,
			array(
				'page'   => 'thg-scanner',
				'filter' => $thguard_filter,
			)
		);
		?>
	</div>
</div>

<p class="thg-actions">
	<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=thg-cleanup' ) ); ?>">
		<?php
		/* translators: %d: eligible count. */
		echo esc_html( sprintf( __( 'Preview cleanup (%d eligible) →', 'transient-heartbeat-guard' ), $thguard_counts['eligible'] + $thguard_counts['orphan_eligible'] ) );
		?>
	</a>
</p>
