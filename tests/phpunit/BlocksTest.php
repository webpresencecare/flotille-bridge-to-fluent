<?php
/**
 * The Points block: a login link for visitors, the member's balance, rewards and history.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use FluentCart\App\Models\Coupon;
use Flotille\Bridge_To_Fluent\Blocks;
use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Blocks
 */
class BlocksTest extends Bridge_TestCase {

	public function test_block_is_registered(): void {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'flotille-bridge-to-fluent/points' );
		$this->assertNotNull( $block );
		$this->assertTrue( $block->supports['interactivity'] );
	}

	public function test_visitors_get_a_login_link(): void {
		wp_set_current_user( 0 );
		$html = Blocks::render_points( array() );
		$this->assertStringContainsString( 'wp-login.php', $html );
		$this->assertStringNotContainsString( 'data-wp-interactive', $html );
	}

	public function test_members_see_balance_rewards_and_history(): void {
		require_once __DIR__ . '/fixtures/fake-fluentcart.php';
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 250, 'manual', array( 'note' => 'Gift' ) );
		Settings::update(
			array(
				'points' => array(
					'rewards' => array(
						array(
							'id'     => 'big',
							'label'  => 'Big discount',
							'cost'   => 1000,
							'amount' => 20,
						),
						array(
							'id'     => 'small',
							'label'  => 'Small discount',
							'cost'   => 100,
							'amount' => 5,
						),
					),
				),
			)
		);
		wp_set_current_user( $user );
		$html = Blocks::render_points( array() );
		$this->assertStringContainsString( 'Your points: 250', $html );
		$this->assertStringContainsString( 'Big discount', $html );
		$this->assertStringContainsString( 'Gift', $html );
		$this->assertSame( 1, substr_count( $html, 'data-wp-on--click="actions.ask" disabled' ), 'Only the reward the member cannot afford is disabled.' );
		$this->assertTrue( class_exists( Coupon::class ) );

		$this->assertStringNotContainsString( 'Recent points', Blocks::render_points( array( 'showHistory' => false ) ) );
		$this->assertStringNotContainsString( 'Big discount', Blocks::render_points( array( 'showRewards' => false ) ) );
	}

	public function test_nothing_when_points_are_off(): void {
		Settings::update( array( 'parts' => array( 'points' => false ) ) );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( '', Blocks::render_points( array() ) );
	}

	public function test_member_text_shows_their_coupon_code(): void {
		$text = Blocks::member_text(
			array(
				'event'  => 'redeem',
				'note'   => '20% off',
				'detail' => 'PTS-XYZ',
				'points' => -500,
			)
		);
		$this->assertStringContainsString( 'PTS-XYZ', $text );
	}

	public function test_server_rendered_directives_show_the_right_state(): void {
		require_once __DIR__ . '/fixtures/fake-fluentcart.php';
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 250, 'manual' );
		Settings::update(
			array(
				'points' => array(
					'rewards' => array(
						array(
							'id'     => 'big',
							'label'  => 'Big discount',
							'cost'   => 1000,
							'amount' => 20,
						),
					),
				),
			)
		);
		wp_set_current_user( $user );
		$html = do_blocks( '<!-- wp:flotille-bridge-to-fluent/points /-->' );
		$this->assertStringContainsString( '>Your points: 250</p>', $html, 'The balance is there before any script runs.' );
		$this->assertMatchesRegularExpression( '/<button[^>]*data-wp-on--click="actions.ask"[^>]*disabled/', $html, 'A reward the member cannot afford stays disabled.' );
		$this->assertMatchesRegularExpression( '/<span hidden[^>]*data-wp-bind--hidden="state.notConfirming"/', $html, 'The confirm step is hidden until asked.' );
	}
}
