<?php
/**
 * Diagnostics screen.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

use TransientHeartbeatGuard\Diagnostics;

defined( 'ABSPATH' ) || exit;

$thguard_checks = Diagnostics::run();
$thguard_passed = count(
	array_filter(
		$thguard_checks,
		static function ( $c ) {
			return 'passed' === $c['status'];
		}
	)
);
$thguard_meta   = array(
	'passed'  => array( '✓', __( 'Passed', 'transient-heartbeat-guard' ) ),
	'warning' => array( '!', __( 'Warning', 'transient-heartbeat-guard' ) ),
	'failed'  => array( '✕', __( 'Failed', 'transient-heartbeat-guard' ) ),
	'na'      => array( '–', __( 'N/A', 'transient-heartbeat-guard' ) ),
);
?>
<div class="thg-actions thg-diag-actions">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="thguard_run_diagnostics">
		<?php wp_nonce_field( 'thguard_run_diagnostics' ); ?>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Run checks', 'transient-heartbeat-guard' ); ?></button>
	</form>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="thguard_export_diagnostics">
		<?php wp_nonce_field( 'thguard_export_diagnostics' ); ?>
		<button type="submit" class="button"><?php esc_html_e( 'Export sanitized report', 'transient-heartbeat-guard' ); ?></button>
	</form>
	<span class="thg-muted">
		<?php
		/* translators: 1: passed count, 2: total. */
		echo esc_html( sprintf( __( '%1$d of %2$d checks passed · evaluated live on page load', 'transient-heartbeat-guard' ), $thguard_passed, count( $thguard_checks ) ) );
		?>
	</span>
</div>
<div class="thg-card">
	<ul class="thg-diag">
		<?php foreach ( $thguard_checks as $thguard_c ) : ?>
			<li>
				<span class="thg-diag__icon thg-badge--<?php echo esc_attr( $thguard_c['status'] ); ?>" aria-hidden="true"><?php echo esc_html( $thguard_meta[ $thguard_c['status'] ][0] ); ?></span>
				<div class="thg-diag__main"><strong><?php echo esc_html( $thguard_c['label'] ); ?></strong><span class="thg-muted"><?php echo esc_html( $thguard_c['detail'] ); ?></span></div>
				<span class="thg-badge thg-badge--<?php echo esc_attr( $thguard_c['status'] ); ?>"><?php echo esc_html( $thguard_meta[ $thguard_c['status'] ][1] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
