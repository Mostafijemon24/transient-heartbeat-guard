<?php
/**
 * Activity Logs screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Activity_Log;
use TransientHeartbeatGuard\Admin\Admin_Pages;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
$thguard_sev    = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : 'all';
$thguard_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$thguard_paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable
if ( 'all' !== $thguard_sev && ! in_array( $thguard_sev, Activity_Log::SEVERITIES, true ) ) {
	$thguard_sev = 'all';
}
$thguard_entries = Activity_Log::query(
	array(
		'severity' => $thguard_sev,
		'search'   => $thguard_search,
	)
);
$thguard_total   = count( $thguard_entries );
$thguard_visible = array_slice( $thguard_entries, ( $thguard_paged - 1 ) * Admin_Pages::PER_PAGE, Admin_Pages::PER_PAGE );
$thguard_sevs    = array(
	'all'     => __( 'All severities', 'transient-heartbeat-guard' ),
	'info'    => __( 'Info', 'transient-heartbeat-guard' ),
	'success' => __( 'Success', 'transient-heartbeat-guard' ),
	'warning' => __( 'Warning', 'transient-heartbeat-guard' ),
	'error'   => __( 'Error', 'transient-heartbeat-guard' ),
);
?>
<div class="thg-card">
	<div class="thg-card__head">
		<h2><?php esc_html_e( 'Activity log', 'transient-heartbeat-guard' ); ?></h2>
		<form method="get" class="thg-inline-form">
			<input type="hidden" name="page" value="thg-logs">
			<label class="screen-reader-text" for="thg-log-sev"><?php esc_html_e( 'Severity', 'transient-heartbeat-guard' ); ?></label>
			<select id="thg-log-sev" name="severity" data-thg-autosubmit>
				<?php foreach ( $thguard_sevs as $thguard_key => $thguard_label ) : ?>
					<option value="<?php echo esc_attr( $thguard_key ); ?>" <?php selected( $thguard_sev, $thguard_key ); ?>><?php echo esc_html( $thguard_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="thg-log-search"><?php esc_html_e( 'Search events', 'transient-heartbeat-guard' ); ?></label>
			<input type="search" id="thg-log-search" name="s" value="<?php echo esc_attr( $thguard_search ); ?>" placeholder="<?php esc_attr_e( 'Search events…', 'transient-heartbeat-guard' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'transient-heartbeat-guard' ); ?></button>
		</form>
	</div>
	<?php if ( ! Activity_Log::raw() ) : ?>
		<div class="thg-card__body"><p class="thg-muted"><?php esc_html_e( 'No activity recorded yet. Events appear here after you scan, clean or change settings.', 'transient-heartbeat-guard' ); ?></p></div>
	<?php else : ?>
		<div class="thg-table-wrap">
			<table class="thg-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Time', 'transient-heartbeat-guard' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Event', 'transient-heartbeat-guard' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Severity', 'transient-heartbeat-guard' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Message', 'transient-heartbeat-guard' ); ?></th>
				</tr></thead>
				<tbody>
					<?php if ( ! $thguard_visible ) : ?>
						<tr><td colspan="4" class="thg-muted"><?php esc_html_e( 'No events match these filters.', 'transient-heartbeat-guard' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $thguard_visible as $thguard_e ) : ?>
						<tr>
							<td class="thg-nowrap"><?php echo esc_html( Admin_Pages::datetime( $thguard_e['time'] ) ); ?></td>
							<td><strong><?php echo esc_html( $thguard_e['label'] ); ?></strong></td>
							<td><span class="thg-badge thg-badge--<?php echo esc_attr( $thguard_e['severity'] ); ?>"><?php echo esc_html( $thguard_sevs[ $thguard_e['severity'] ] ); ?></span></td>
							<td><?php echo esc_html( $thguard_e['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<div class="thg-card__foot">
		<span class="thg-muted">
			<?php
			/* translators: 1: count, 2: retention days. */
			echo esc_html( sprintf( __( '%1$d events · retention %2$d days · sanitized — no payloads or credentials recorded', 'transient-heartbeat-guard' ), $thguard_total, $data['settings']['retention_days'] ) );
			?>
		</span>
		<?php
		Admin_Pages::pagination(
			$thguard_total,
			$thguard_paged,
			array(
				'page'     => 'thg-logs',
				'severity' => $thguard_sev,
				's'        => $thguard_search,
			)
		);
		?>
	</div>
</div>
