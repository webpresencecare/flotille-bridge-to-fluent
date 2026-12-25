<?php
/**
 * The points history: once per reference, daily limits, taking back, partial reductions, spending under the balance,
 * refunds, totals and deletion.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Points;

/**
 * @covers \Flotille\Bridge_To_Fluent\Ledger
 */
class LedgerTest extends Bridge_TestCase {

	public function test_a_reference_is_awarded_once_while_it_counts(): void {
		$user = $this->user( 'subscriber' );
		$this->assertGreaterThan( 0, Ledger::add( $user, 10, 'post', array( 'ref' => 'post/1/5' ) ) );
		$this->assertSame( 0, Ledger::add( $user, 10, 'post', array( 'ref' => 'post/1/5' ) ), 'The same post never gives points twice.' );
		$this->assertSame( 10, Ledger::balance( $user ) );

		$this->assertSame( 10, Ledger::take_back( 'post/1/5' ) );
		$this->assertSame( 0, Ledger::balance( $user ) );
		$this->assertSame( 0, Ledger::take_back( 'post/1/5' ), 'Nothing left to take back.' );
		$this->assertGreaterThan( 0, Ledger::add( $user, 10, 'post', array( 'ref' => 'post/1/5' ) ), 'Once taken back, it may be awarded again.' );
		$this->assertSame( 10, Ledger::balance( $user ) );
	}

	public function test_daily_limit_counts_awards_of_the_last_24_hours(): void {
		$user = $this->user( 'subscriber' );
		for ( $i = 1; $i <= 3; $i++ ) {
			Ledger::add(
				$user,
				2,
				'comment',
				array(
					'ref'   => 'comment/1/' . $i,
					'daily' => 2,
				)
			);
		}
		$this->assertSame( 4, Ledger::balance( $user ), 'The third comment of the day gives nothing.' );
		$this->assertSame( 2, Ledger::count_since( $user, 'comment', time() - DAY_IN_SECONDS ) );
	}

	public function test_partial_take_back_and_reduce_to(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 100, 'referral', array( 'ref' => 'referral/1/9' ) );
		$this->assertSame( 30, Ledger::take_back( 'referral/1/9', 30 ) );
		$this->assertSame( 70, Ledger::counting_award( 'referral/1/9' )['left'] );
		$this->assertSame( 20, Ledger::reduce_to( 'referral/1/9', 50 ) );
		$this->assertSame( 0, Ledger::reduce_to( 'referral/1/9', 80 ), 'Never adds points back.' );
		$this->assertSame( 50, Ledger::take_back( 'referral/1/9', 500 ), 'Never more than what is left.' );
		$this->assertSame( 0, Ledger::balance( $user ) );
	}

	public function test_spending_refuses_more_than_the_balance(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 40, 'manual' );
		$error = Ledger::spend( $user, 50, Points::REDEEM );
		$this->assertWPError( $error );
		$this->assertSame( 'flotille_bridge_to_fluent_not_enough', $error->get_error_code() );
		$this->assertSame( 40, Ledger::balance( $user ) );

		$entry = Ledger::spend( $user, 30, Points::REDEEM, '10% off' );
		$this->assertIsInt( $entry );
		$this->assertSame( 10, Ledger::balance( $user ) );
		$this->assertGreaterThan( 0, Ledger::refund( $entry ) );
		$this->assertSame( 40, Ledger::balance( $user ), 'A failed reward gives the points back.' );
		$this->assertSame( 0, Ledger::refund( Ledger::add( $user, 5, 'manual' ) ), 'Only spending rows are refunded.' );
	}

	public function test_entries_details_totals_and_deletion(): void {
		$one = $this->user( 'subscriber' );
		$two = $this->user( 'subscriber' );
		Ledger::add( $one, 100, 'post', array( 'ref' => 'post/1/1' ) );
		Ledger::add(
			$two,
			20,
			'manual',
			array(
				'note'  => 'Thank you',
				'actor' => 1,
			)
		);
		$entry = Ledger::spend( $one, 60, Points::REDEEM, 'Reward' );
		Ledger::set_detail( $entry, 'PTS-ABC' );
		$this->assertSame( 'PTS-ABC', Ledger::last_detail( $one, Points::REDEEM ) );

		$all = Ledger::entries();
		$this->assertSame( 3, $all['total'] );
		$this->assertSame( $entry, $all['items'][0]['id'], 'Newest first.' );
		$this->assertSame( 1, Ledger::entries( array( 'search' => 'thank' ) )['total'] );
		$this->assertSame( 2, Ledger::entries( array( 'user' => $one ) )['total'] );
		$this->assertSame( 1, Ledger::entries( array( 'event' => 'post' ) )['total'] );

		$this->assertSame(
			array(
				'earned'   => 120,
				'spent'    => 60,
				'held'     => 60,
				'members'  => 2,
				'redeemed' => 1,
			),
			Ledger::totals()
		);
		$this->assertSame( 2, Ledger::delete_user( $one ) );
		$this->assertSame( 0, Ledger::balance( $one ) );
		$this->assertSame( 20, Ledger::balance( $two ) );
	}

	public function test_nothing_for_no_member_or_no_points(): void {
		$this->assertSame( 0, Ledger::add( 0, 10, 'post' ) );
		$this->assertSame( 0, Ledger::add( $this->user( 'subscriber' ), 0, 'post' ) );
		$this->assertWPError( Ledger::spend( $this->user( 'subscriber' ), 0, Points::REDEEM ) );
		$this->assertNull( Ledger::counting_award( '' ) );
	}

	public function test_changes_fire_an_action(): void {
		$user  = $this->user( 'subscriber' );
		$fired = array();
		add_action(
			'flotille_bridge_to_fluent_points_changed',
			static function ( $who, $points ) use ( &$fired ) {
				$fired[] = array( $who, $points );
			},
			10,
			2
		);
		Ledger::add( $user, 7, 'manual' );
		$this->assertSame( array( array( $user, 7 ) ), $fired );
	}

	public function test_a_removal_with_a_reference_is_written_once_and_never_below_zero(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 5, 'manual' );
		$options = array(
			'ref'   => 'automation/1/7/3',
			'floor' => true,
		);
		$this->assertGreaterThan( 0, Ledger::add( $user, -10, 'automation', $options ) );
		$this->assertSame( 0, Ledger::balance( $user ), 'Only the 5 points there were.' );
		Ledger::add( $user, 20, 'manual' );
		$this->assertSame( 0, Ledger::add( $user, -10, 'automation', $options ), 'The same run of the step removes nothing more.' );
		$this->assertSame( 20, Ledger::balance( $user ) );
		$this->assertSame( 0, Ledger::add( $this->user( 'subscriber' ), -10, 'automation', array( 'floor' => true ) ), 'Nothing to remove from 0.' );
		$this->assertGreaterThan( 0, Ledger::add( $user, -30, 'manual' ), 'A manual change without floor may go below zero.' );
		$this->assertSame( -10, Ledger::balance( $user ) );
	}
}
