<?php
/**
 * Earning and taking back points for each source: switches, the welcome bonus, FluentCommunity, FluentAffiliate,
 * FluentCart and Fluent Forms (their actions fired with objects shaped like theirs).
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Points;
use Flotille\Bridge_To_Fluent\Points_Affiliate;
use Flotille\Bridge_To_Fluent\Points_Cart;
use Flotille\Bridge_To_Fluent\Points_Community;
use Flotille\Bridge_To_Fluent\Points_Forms;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Points
 * @covers \Flotille\Bridge_To_Fluent\Points_Community
 * @covers \Flotille\Bridge_To_Fluent\Points_Affiliate
 * @covers \Flotille\Bridge_To_Fluent\Points_Cart
 * @covers \Flotille\Bridge_To_Fluent\Points_Forms
 */
class PointsTest extends Bridge_TestCase {

	public function test_events_are_off_until_switched_on(): void {
		$user = $this->user( 'subscriber' );
		$this->assertFalse( Points::on( 'post' ) );
		$this->assertSame( 0, Points::earn( 'post', $user, 'post/1/1' ) );
		$this->points_on();
		$this->assertSame( 10, Points::earn( 'post', $user, 'post/1/1' ) );
		$this->assertSame( 0, Points::earn( 'post', $user, '' ), 'Never without a reference.' );
		$this->assertSame( 0, Points::earn( 'unknown', $user, 'x/1' ) );
		$this->assertSame( 0, Points::earn( 'post', 999999, 'post/1/2' ), 'Never for an account that does not exist.' );
	}

	public function test_welcome_bonus_once_per_account(): void {
		$this->points_on( array(), true );
		$user = $this->user( 'subscriber' );
		Points::welcome( $user );
		Points::welcome( $user );
		$this->assertSame( 50, Ledger::balance( $user ) );
	}

	public function test_community_posts_comments_likes_and_spaces(): void {
		$this->points_on();
		$author = $this->user( 'subscriber' );
		$fan    = $this->user( 'subscriber' );
		$feed   = (object) array(
			'id'      => 12,
			'user_id' => $author,
			'status'  => 'published',
		);

		Points_Community::post_created( $feed );
		Points_Community::post_created(
			(object) array(
				'id'      => 13,
				'user_id' => $author,
				'status'  => 'pending',
			)
		);
		$this->assertSame( 10, Ledger::balance( $author ), 'Published posts only.' );

		Points_Community::like_added( (object) array( 'user_id' => $fan ), $feed );
		Points_Community::like_added( (object) array( 'user_id' => $author ), $feed );
		$this->assertSame( 11, Ledger::balance( $author ), 'Own likes never count.' );
		wp_set_current_user( $fan );
		Points_Community::like_removed( $feed );
		$this->assertSame( 10, Ledger::balance( $author ) );

		Points_Community::comment_added(
			(object) array(
				'id'      => 3,
				'user_id' => $fan,
				'status'  => 'published',
			)
		);
		$this->assertSame( 2, Ledger::balance( $fan ) );
		Points_Community::comment_deleted( 3 );
		$this->assertSame( 0, Ledger::balance( $fan ) );

		Points_Community::post_deleted( 12 );
		$this->assertSame( 0, Ledger::balance( $author ) );

		$space = (object) array( 'id' => 4 );
		Points_Community::space_joined( $space, $fan );
		Points_Community::space_joined( $space, $fan );
		$this->assertSame( 5, Ledger::balance( $fan ) );
		Points_Community::space_left( $space, $fan );
		$this->assertSame( 0, Ledger::balance( $fan ) );

		Points_Community::followed(
			(object) array(
				'follower_id' => $fan,
				'followed_id' => $author,
			)
		);
		$this->assertSame( 1, Ledger::balance( $fan ) );
		Points_Community::unfollowed(
			(object) array(
				'follower_id' => $fan,
				'followed_id' => $author,
			)
		);
		$this->assertSame( 0, Ledger::balance( $fan ) );
	}

	public function test_references_name_the_site(): void {
		$this->assertSame( 'post/' . get_current_blog_id() . '/7', Points_Community::ref( 'post', 7 ) );
		$this->assertSame( '', Points_Community::ref( 'post', 0 ) );
	}

	public function test_referrals_due_rejected_and_partly_refunded(): void {
		$this->points_on();
		$affiliate = $this->user( 'subscriber' );
		$referral  = (object) array(
			'id'          => 21,
			'order_total' => 200.0,
			'affiliate'   => (object) array( 'user_id' => $affiliate ),
		);
		Points_Affiliate::due( $referral );
		Points_Affiliate::due( $referral );
		$this->assertSame( 100, Ledger::balance( $affiliate ) );

		$referral->order_total = 50.0;
		Points_Affiliate::updated( $referral );
		$this->assertSame( 25, Ledger::balance( $affiliate ), 'A quarter of the order is left.' );

		Points_Affiliate::rejected( $referral );
		$this->assertSame( 0, Ledger::balance( $affiliate ) );
		Points_Affiliate::deleted( 21 );
		$this->assertSame( 0, Ledger::balance( $affiliate ), 'Taken back once.' );
	}

	public function test_zero_commission_setting_keeps_zero_referrals(): void {
		Settings::update( array( 'points' => array( 'zero_commission' => true ) ) );
		remove_all_filters( 'fluent_affiliate/ignore_zero_amount_referral' );
		Points_Affiliate::init();
		$this->assertFalse( apply_filters( 'fluent_affiliate/ignore_zero_amount_referral', true ) );
	}

	public function test_orders_paid_and_refunded(): void {
		$this->points_on();
		$buyer = $this->user( 'subscriber' );
		$order = (object) array(
			'id'         => 30,
			'total_paid' => 4999,
			'customer'   => (object) array( 'user_id' => $buyer ),
		);
		Points_Cart::paid( array( 'order' => $order ) );
		$this->assertSame( 49, Ledger::balance( $buyer ), 'One point per whole unit: 49.99 gives 49.' );
		Points_Cart::refunded(
			array(
				'order'           => $order,
				'refunded_amount' => 1000,
				'type'            => 'partial',
			)
		);
		$this->assertSame( 40, Ledger::balance( $buyer ), 'A fifth of the order refunded: a fifth of its 49 points, rounded down (9).' );
		Points_Cart::refunded(
			array(
				'order' => $order,
				'type'  => 'full',
			)
		);
		$this->assertSame( 0, Ledger::balance( $buyer ) );
	}

	public function test_a_partial_refund_follows_the_award_not_todays_rate(): void {
		$this->points_on();
		$buyer = $this->user( 'subscriber' );
		$order = (object) array(
			'id'         => 32,
			'total_paid' => 10000,
			'customer'   => (object) array( 'user_id' => $buyer ),
		);
		Points_Cart::paid( array( 'order' => $order ) );
		$this->assertSame( 100, Ledger::balance( $buyer ) );
		$events          = Settings::all()['points']['events'];
		$events['order'] = array(
			'on'     => true,
			'points' => 10,
			'daily'  => 0,
		);
		Settings::update( array( 'points' => array( 'events' => $events ) ) );
		Points_Cart::refunded(
			array(
				'order'           => $order,
				'refunded_amount' => 2000,
				'type'            => 'partial',
			)
		);
		$this->assertSame( 80, Ledger::balance( $buyer ), 'A fifth refunded takes back a fifth, at the rate the points were earned.' );
	}

	public function test_orders_find_the_account_by_email(): void {
		$this->points_on();
		$buyer = $this->user( 'subscriber' );
		Points_Cart::paid(
			array(
				'order'    => (object) array(
					'id'         => 31,
					'total_paid' => 1000,
				),
				'customer' => (object) array(
					'user_id' => 0,
					'email'   => get_userdata( $buyer )->user_email,
				),
			)
		);
		$this->assertSame( 10, Ledger::balance( $buyer ) );
	}

	public function test_forms_for_logged_in_members_and_chosen_forms(): void {
		$this->points_on();
		$member = $this->user( 'subscriber' );
		Points_Forms::sent( 1, array(), (object) array( 'id' => 3 ) );
		$this->assertSame( 0, Ledger::balance( $member ), 'Visitors get nothing.' );
		wp_set_current_user( $member );
		Points_Forms::sent( 1, array(), (object) array( 'id' => 3 ) );
		$this->assertSame( 5, Ledger::balance( $member ) );
		Settings::update( array( 'points' => array( 'forms' => array( 7 ) ) ) );
		Points_Forms::sent( 2, array(), (object) array( 'id' => 3 ) );
		$this->assertSame( 5, Ledger::balance( $member ), 'Another form than the chosen ones.' );
		Points_Forms::sent( 3, array(), (object) array( 'id' => 7 ) );
		$this->assertSame( 10, Ledger::balance( $member ) );
	}

	public function test_deleting_the_account_deletes_its_history(): void {
		$this->points_on( array(), true );
		$user = $this->user( 'subscriber' );
		$this->assertSame( 50, Ledger::balance( $user ), 'The account got its welcome bonus.' );
		if ( is_multisite() ) {
			wpmu_delete_user( $user );
		} else {
			wp_delete_user( $user );
		}
		$this->assertSame( 0, Ledger::entries( array( 'user' => $user ) )['total'] );
	}
}
