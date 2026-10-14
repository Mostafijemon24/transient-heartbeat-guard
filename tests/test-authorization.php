<?php
/**
 * AJAX authorization tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Admin\Admin_Actions;
use TransientHeartbeatGuard\Plugin;

class Test_Authorization extends WP_Ajax_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Plugin::instance();
		if ( ! has_action( 'wp_ajax_thguard_scan_start' ) ) {
			( new Admin_Actions() )->register_hooks();
		}
		delete_option( 'thguard_scan' );
		delete_option( 'thguard_cleanup_lock' );
		delete_option( 'thguard_cleanup_job' );
	}

	private function call( $action, array $post ) {
		$_POST = $post;
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( WPAjaxDieStopException $e ) {
			unset( $e );
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return $response;
	}

	public function test_missing_nonce_rejected() {
		$this->_setRole( 'administrator' );
		$response = $this->call( 'thguard_scan_start', array( 'scope' => 'all' ) );
		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( 'thguard_scan' ) );
	}

	public function test_invalid_nonce_rejected() {
		$this->_setRole( 'administrator' );
		$response = $this->call(
			'thguard_scan_start',
			array(
				'scope' => 'all',
				'nonce' => 'nope',
			)
		);
		$this->assertFalse( $response['success'] );
	}

	public function test_insufficient_capability_rejected() {
		$this->_setRole( 'editor' );
		$response = $this->call(
			'thguard_scan_start',
			array(
				'scope' => 'all',
				'nonce' => wp_create_nonce( Admin_Actions::AJAX_NONCE ),
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( 'thguard_scan' ) );
	}

	public function test_unauthorized_cleanup_rejected() {
		$this->_setRole( 'subscriber' );
		$response = $this->call(
			'thguard_cleanup_start',
			array(
				'confirm' => '1',
				'nonce'   => wp_create_nonce( Admin_Actions::AJAX_NONCE ),
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( 'thguard_cleanup_job' ) );
	}

	public function test_cleanup_requires_explicit_confirmation() {
		$this->_setRole( 'administrator' );
		$response = $this->call( 'thguard_cleanup_start', array( 'nonce' => wp_create_nonce( Admin_Actions::AJAX_NONCE ) ) );
		$this->assertFalse( $response['success'] );
		$this->assertFalse( get_option( 'thguard_cleanup_job' ) );
	}

	public function test_administrator_can_scan() {
		$this->_setRole( 'administrator' );
		$response = $this->call(
			'thguard_scan_start',
			array(
				'scope' => 'all',
				'nonce' => wp_create_nonce( Admin_Actions::AJAX_NONCE ),
			)
		);
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'scanning', $response['data']['status'] );
		$this->assertArrayNotHasKey( 'records', $response['data'] );
	}

	public function test_capability_filter_is_respected() {
		add_filter(
			'thguard_required_capability',
			static function () {
				return 'manage_network';
			}
		);
		$this->_setRole( 'administrator' );
		$response = $this->call(
			'thguard_scan_start',
			array(
				'scope' => 'all',
				'nonce' => wp_create_nonce( Admin_Actions::AJAX_NONCE ),
			)
		);
		$this->assertFalse( $response['success'] );
	}
}
