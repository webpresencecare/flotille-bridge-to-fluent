<?php
/**
 * Settings: defaults, checks on every value, saving groups.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Points;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Settings
 */
class SettingsTest extends Bridge_TestCase {

	public function test_defaults(): void {
		$all = Settings::clean( array() );
		$this->assertSame(
			array(
				'points'    => true,
				'account'   => true,
				'dates'     => false,
				'community' => false,
				'contacts'  => false,
			),
			$all['parts']
		);
		$this->assertSame( array_keys( Points::events() ), array_keys( $all['points']['events'] ) );
		foreach ( $all['points']['events'] as $event ) {
			$this->assertFalse( $event['on'], 'Every event starts off.' );
		}
		$this->assertSame( array(), $all['points']['rewards'] );
		$this->assertTrue( $all['points']['email'] );
		$this->assertFalse( $all['delete_data'], 'Data is kept on uninstall unless the owner opts in.' );
		$this->assertSame( 'smart', $all['dates']['mode'] );
		$this->assertSame( array( 'points', 'community', 'email', 'affiliate' ), $all['account']['tabs'] );
		$this->assertSame( array( 'email' ), Settings::clean( array( 'account' => array( 'tabs' => array( 'email', 'unknown' ) ) ) )['account']['tabs'] );
	}

	public function test_values_are_checked(): void {
		$all = Settings::clean(
			array(
				'points' => array(
					'events'        => array(
						'post' => array(
							'on'     => 'yes',
							'points' => -5,
							'daily'  => 99999,
						),
					),
					'rewards'       => array(
						array(
							'id'     => 'Ok Reward!',
							'label'  => '<b>Gift</b>',
							'cost'   => '300',
							'type'   => 'percentage',
							'amount' => 150,
							'days'   => -1,
						),
						array(
							'cost'   => 0,
							'amount' => 10,
						),
						'not a reward',
					),
					'forms'         => array( '3', 'x', -1, 3 ),
					'email_subject' => '<script>x</script>Hello',
					'shop_site'     => 999999,
				),
				'dates'  => array(
					'mode'  => 'other',
					'hours' => 0,
				),
			)
		);
		$this->assertSame(
			array(
				'on'     => true,
				'points' => 0,
				'daily'  => 1000,
			),
			$all['points']['events']['post']
		);
		$this->assertCount( 1, $all['points']['rewards'], 'Rewards without cost or amount are dropped.' );
		$this->assertSame(
			array(
				'id'     => 'okreward',
				'label'  => 'Gift',
				'cost'   => 300,
				'type'   => 'percentage',
				'amount' => 100.0,
				'days'   => 0,
			),
			$all['points']['rewards'][0]
		);
		$this->assertSame( array( 3 ), $all['points']['forms'] );
		$this->assertSame( 'Hello', $all['points']['email_subject'] );
		$this->assertSame( 0, $all['points']['shop_site'], 'A site that does not exist.' );
		$this->assertSame( 'smart', $all['dates']['mode'] );
		$this->assertSame( 1, $all['dates']['hours'] );
	}

	public function test_update_keeps_other_groups_and_finds_rewards(): void {
		Settings::update( array( 'dates' => array( 'mode' => 'absolute' ) ) );
		Settings::update(
			array(
				'points'  => array(
					'rewards' => array(
						array(
							'id'     => 'r1',
							'cost'   => 100,
							'amount' => 5,
						),
					),
				),
				'unknown' => 'x',
			)
		);
		$this->assertSame( 'absolute', Settings::all()['dates']['mode'] );
		$this->assertSame( 100, Settings::find_reward( 'r1' )['cost'] );
		$this->assertNull( Settings::find_reward( 'r2' ) );
		$this->assertArrayNotHasKey( 'unknown', Settings::all() );
	}

	public function test_network_administrators_manage_on_a_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Networks only.' );
		}
		$this->assertSame( 'manage_network_options', Settings::capability() );
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertFalse( Settings::can_manage(), 'A site administrator does not manage the network’s points.' );
		wp_set_current_user( $this->user( 'subscriber', true ) );
		$this->assertTrue( Settings::can_manage() );
		$this->assertSame( (int) get_main_site_id(), Settings::shop_site() );
		$this->assertSame( (int) get_main_site_id(), Settings::crm_site() );
	}
}
