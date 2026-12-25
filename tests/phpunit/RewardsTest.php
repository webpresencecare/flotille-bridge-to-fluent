<?php
/**
 * Rewards: spending points for a single-use FluentCart coupon (a stand-in model), the coupon's fields, giving the
 * points back when the coupon fails, the email and the action.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use FluentCart\App\Models\Coupon;
use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Points;
use Flotille\Bridge_To_Fluent\Rewards;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Rewards
 */
class RewardsTest extends Bridge_TestCase {

	public function set_up(): void {
		parent::set_up();
		require_once __DIR__ . '/fixtures/fake-fluentcart.php';
		Coupon::$saved = array();
		Coupon::$fail  = false;
		reset_phpmailer_instance();
		Settings::update(
			array(
				'points' => array(
					'rewards' => array(
						array(
							'id'     => 'ten',
							'label'  => '',
							'cost'   => 500,
							'type'   => 'fixed',
							'amount' => 10,
							'days'   => 30,
						),
					),
				),
			)
		);
	}

	public function test_redeeming_makes_a_coupon_for_the_member_only(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 600, 'manual' );
		$fired = 0;
		add_action(
			'flotille_bridge_to_fluent_points_redeemed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		$result = Rewards::redeem( $user, 'ten' );
		$this->assertIsArray( $result );
		$this->assertStringStartsWith( Rewards::CODE_PREFIX, $result['code'] );
		$this->assertSame( 100, $result['balance'] );
		$this->assertTrue( $result['emailed'] );
		$this->assertSame( 1, $fired );

		$coupon = Coupon::$saved[ $result['code'] ];
		$this->assertSame( 'fixed', $coupon['type'] );
		$this->assertSame( 1000, $coupon['amount'], 'FluentCart keeps fixed amounts in cents.' );
		$this->assertSame( 1, $coupon['conditions']['max_uses'] );
		$this->assertSame( get_userdata( $user )->user_email, $coupon['conditions']['email_restrictions'] );
		$this->assertSame( 'no', $coupon['show_on_checkout'] );
		$this->assertNotNull( $coupon['end_date'] );
		$this->assertSame( $result['code'], Ledger::last_detail( $user, Points::REDEEM ) );

		$mail = tests_retrieve_phpmailer_instance()->get_sent();
		$this->assertStringContainsString( $result['code'], $mail->body );
	}

	public function test_not_enough_points_and_unknown_rewards(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 100, 'manual' );
		$this->assertSame( 'flotille_bridge_to_fluent_not_enough', Rewards::redeem( $user, 'ten' )->get_error_code() );
		$this->assertSame( 'flotille_bridge_to_fluent_no_reward', Rewards::redeem( $user, 'nope' )->get_error_code() );
		$this->assertSame( array(), Coupon::$saved );
		$this->assertSame( 100, Ledger::balance( $user ) );
	}

	public function test_a_failed_coupon_gives_the_points_back(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 500, 'manual' );
		Coupon::$fail = true;
		$this->assertWPError( Rewards::redeem( $user, 'ten' ) );
		$this->assertSame( 500, Ledger::balance( $user ) );
	}

	public function test_only_on_the_shop_site(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Networks only.' );
		}
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 500, 'manual' );
		switch_to_blog( self::factory()->blog->create() );
		$this->assertSame( 'flotille_bridge_to_fluent_no_shop', Rewards::redeem( $user, 'ten' )->get_error_code() );
		restore_current_blog();
		$this->assertSame( 500, Ledger::balance( $user ) );
	}

	public function test_no_email_when_switched_off(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 500, 'manual' );
		Settings::update( array( 'points' => array( 'email' => false ) ) );
		$this->assertFalse( Rewards::redeem( $user, 'ten' )['emailed'] );
		$this->assertFalse( tests_retrieve_phpmailer_instance()->get_sent() );
	}

	public function test_discount_words(): void {
		$this->assertSame(
			'20% off',
			Rewards::discount(
				array(
					'id'     => 'a',
					'label'  => '',
					'cost'   => 1,
					'type'   => 'percentage',
					'amount' => 20.0,
					'days'   => 0,
				)
			)
		);
		$this->assertSame(
			'10.00 off',
			Rewards::discount(
				array(
					'id'     => 'a',
					'label'  => '',
					'cost'   => 1,
					'type'   => 'fixed',
					'amount' => 10.0,
					'days'   => 0,
				)
			)
		);
	}
}
