<?php
/**
 * Confirmation dialog used for destructive actions.
 *
 * @package TransientHeartbeatGuard
 * @var array $data
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="thg-modal" id="thg-modal" hidden>
	<div class="thg-modal__backdrop" data-thg-modal-close></div>
	<div class="thg-modal__dialog" role="alertdialog" aria-modal="true" aria-labelledby="thg-modal-title" aria-describedby="thg-modal-text">
		<div class="thg-modal__head">
			<span class="thg-modal__icon" aria-hidden="true">!</span>
			<h2 id="thg-modal-title"><?php esc_html_e( 'Confirm transient cleanup', 'transient-heartbeat-guard' ); ?></h2>
		</div>
		<p id="thg-modal-text"></p>
		<p class="thg-muted"><?php esc_html_e( 'Deleted transient data cannot be restored. WordPress or plugins regenerate cache entries on demand. Expiration is re-checked at delete time, and uncertain entries are excluded.', 'transient-heartbeat-guard' ); ?></p>
		<div class="thg-modal__actions">
			<button type="button" class="button" data-thg-modal-close><?php esc_html_e( 'Cancel', 'transient-heartbeat-guard' ); ?></button>
			<button type="button" class="button button-primary thg-button-danger" data-thg-modal-confirm><?php esc_html_e( 'Delete expired transients', 'transient-heartbeat-guard' ); ?></button>
		</div>
	</div>
</div>
