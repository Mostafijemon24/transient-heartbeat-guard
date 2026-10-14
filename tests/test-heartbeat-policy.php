<?php
/**
 * Heartbeat policy tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Heartbeat_Policy;
use TransientHeartbeatGuard\Settings;

class Test_Heartbeat_Policy extends THGuard_TestCase {

	public function tear_down() {
		$GLOBALS['pagenow'] = 'index.php';
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_default_policy_changes_nothing() {
		$this->assertFalse( Heartbeat_Policy::is_active() );
		$this->assertSame( array( 'nonce' => 'x' ), Heartbeat_Policy::filter_settings( array( 'nonce' => 'x' ) ) );
	}

	public function test_preset_applies_values() {
		$policy = Heartbeat_Policy::save(
			array(
				'enabled' => '1',
				'preset'  => 'balanced',
			)
		);
		$this->assertSame( 120, $policy['dashboard'] );
		$this->assertSame( 30, $policy['editor'] );
		$this->assertSame( 'off', $policy['frontend'] );
	}

	public function test_valid_custom_policy() {
		$policy = Heartbeat_Policy::save(
			array(
				'enabled'   => '1',
				'preset'    => 'custom',
				'dashboard' => '300',
				'editor'    => '60',
				'frontend'  => 'off',
			)
		);
		$this->assertIsArray( $policy );
		$this->assertSame( 300, Heartbeat_Policy::get()['dashboard'] );
	}

	public function test_invalid_frequencies_rejected_and_nothing_saved() {
		Heartbeat_Policy::save(
			array(
				'enabled' => '1',
				'preset'  => 'conservative',
			)
		);
		foreach ( array(
			array(
				'dashboard' => '5',
				'editor'    => '30',
				'frontend'  => '60',
			),
			array(
				'dashboard' => '60',
				'editor'    => '300',
				'frontend'  => '60',
			),
			array(
				'dashboard' => '60',
				'editor'    => 'off',
				'frontend'  => '60',
			),
			array(
				'dashboard' => '60; DROP',
				'editor'    => '30',
				'frontend'  => '60',
			),
			array(
				'dashboard' => '60',
				'editor'    => '30',
			),
		) as $input ) {
			$this->assertWPError(
				Heartbeat_Policy::save(
					array_merge(
						array(
							'enabled' => '1',
							'preset'  => 'custom',
						),
						$input
					)
				)
			);
		}
		$this->assertWPError(
			Heartbeat_Policy::save(
				array(
					'enabled' => '1',
					'preset'  => 'turbo',
				)
			)
		);
		$this->assertSame( 'conservative', Heartbeat_Policy::get()['preset'] );
	}

	public function test_reset_restores_default() {
		Heartbeat_Policy::save(
			array(
				'enabled' => '1',
				'preset'  => 'aggressive',
			)
		);
		Heartbeat_Policy::reset();
		$this->assertSame( Heartbeat_Policy::defaults(), Heartbeat_Policy::get() );
		$this->assertFalse( Heartbeat_Policy::is_active() );
	}

	public function test_context_specific_intervals() {
		Heartbeat_Policy::save(
			array(
				'enabled'   => '1',
				'preset'    => 'custom',
				'dashboard' => '120',
				'editor'    => '30',
				'frontend'  => '60',
			)
		);

		$this->assertSame( 60, Heartbeat_Policy::filter_settings( array() )['interval'], 'Frontend context.' );

		set_current_screen( 'dashboard' );
		$GLOBALS['pagenow'] = 'index.php';
		$this->assertSame( 120, Heartbeat_Policy::filter_settings( array() )['interval'] );

		$GLOBALS['pagenow'] = 'post.php';
		$this->assertSame( 'editor', Heartbeat_Policy::current_context() );
		$this->assertSame( 30, Heartbeat_Policy::filter_settings( array() )['interval'] );
	}

	public function test_frontend_off_dequeues_but_never_deregisters() {
		Heartbeat_Policy::save(
			array(
				'enabled' => '1',
				'preset'  => 'conservative',
			)
		);
		wp_enqueue_script( 'heartbeat' );
		Heartbeat_Policy::maybe_dequeue_frontend();
		$this->assertFalse( wp_script_is( 'heartbeat', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'heartbeat', 'registered' ) );
		$this->assertArrayNotHasKey( 'interval', Heartbeat_Policy::filter_settings( array() ) );
	}

	public function test_management_switch_disables_policy() {
		Heartbeat_Policy::save(
			array(
				'enabled' => '1',
				'preset'  => 'balanced',
			)
		);
		$this->assertTrue( Heartbeat_Policy::is_active() );
		Settings::save( array_merge( Settings::defaults(), array( 'manage_heartbeat' => false ) ) );
		$this->assertFalse( Heartbeat_Policy::is_active() );
		Settings::save( array_merge( Settings::defaults(), array( 'features_enabled' => false ) ) );
		$this->assertFalse( Heartbeat_Policy::is_active() );
	}

	public function test_admin_interval_reapplied_after_core_scripts() {
		Heartbeat_Policy::save(
			array(
				'enabled'   => '1',
				'preset'    => 'custom',
				'dashboard' => '120',
				'editor'    => '60',
				'frontend'  => '60',
			)
		);
		$GLOBALS['wp_scripts'] = null;
		set_current_screen( 'edit-post' );
		$GLOBALS['pagenow'] = 'edit.php';
		Heartbeat_Policy::enqueue_admin_interval();
		$after = wp_scripts()->get_data( 'heartbeat', 'after' );
		$this->assertStringContainsString( 'wp.heartbeat.interval( 120 )', implode( "\n", (array) $after ) );
	}

	public function test_no_inline_script_when_inactive() {
		$GLOBALS['wp_scripts'] = null;
		set_current_screen( 'dashboard' );
		Heartbeat_Policy::enqueue_admin_interval();
		$this->assertEmpty( wp_scripts()->get_data( 'heartbeat', 'after' ) );
	}

	public function test_disabled_policy_is_inactive() {
		Heartbeat_Policy::save( array( 'preset' => 'balanced' ) );
		$this->assertFalse( Heartbeat_Policy::is_active() );
	}

	public function test_editor_never_exceeds_post_lock_window() {
		foreach ( Heartbeat_Policy::presets() as $preset ) {
			$this->assertLessThan( 150, $preset['editor'] );
		}
		$this->assertLessThan( 150, max( Heartbeat_Policy::EDITOR_VALUES ) );
	}

	public function test_corrupted_stored_policy_falls_back_to_default() {
		update_option(
			Heartbeat_Policy::OPTION,
			array(
				'enabled'   => true,
				'preset'    => 'custom',
				'dashboard' => 1,
				'editor'    => 1,
				'frontend'  => 1,
			)
		);
		$this->assertSame( Heartbeat_Policy::defaults(), Heartbeat_Policy::get() );
	}
}
