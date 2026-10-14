<?php
/**
 * Shared screen header.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="thg-header">
	<p class="thg-breadcrumb">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=thg-overview' ) ); ?>"><?php esc_html_e( 'T&H Guard', 'transient-heartbeat-guard' ); ?></a>
		<?php if ( 'thg-overview' !== $data['page'] ) : ?>
			<span aria-hidden="true">›</span> <?php echo esc_html( $data['title'] ); ?>
		<?php endif; ?>
	</p>
	<h1 class="thg-title"><?php echo esc_html( $data['title'] ); ?></h1>
	<p class="thg-subtitle"><?php echo esc_html( $data['subtitle'] ); ?></p>
</div>
<hr class="wp-header-end">

<?php if ( $data['notice'] ) : ?>
	<div class="notice notice-<?php echo esc_attr( $data['notice']['type'] ); ?> is-dismissible"><p><?php echo esc_html( $data['notice']['text'] ); ?></p></div>
<?php endif; ?>

<?php if ( empty( $data['settings']['features_enabled'] ) ) : ?>
	<div class="thg-callout thg-callout--warning">
		<strong><?php esc_html_e( 'Plugin features are disabled.', 'transient-heartbeat-guard' ); ?></strong>
		<?php esc_html_e( 'Scanning, cleanup and Heartbeat management are paused. Re-enable them in Settings.', 'transient-heartbeat-guard' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=thg-settings' ) ); ?>"><?php esc_html_e( 'Open Settings', 'transient-heartbeat-guard' ); ?></a>
	</div>
<?php endif; ?>
<div class="thg-live" role="status" aria-live="polite"></div>
