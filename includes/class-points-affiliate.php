<?php
/**
 * Points for FluentAffiliate referrals, for the affiliate:
 *
 * - awarded when FluentAffiliate marks a referral's commission as due (`referral_marked_unpaid`: a first sale, a sale
 *   paid at once, or a subscription renewal alike);
 * - taken back when the referral is rejected or deleted;
 * - reduced in proportion when a partial refund lowers the referral's order total (the total at the time of the award
 *   is kept as the row's detail).
 *
 * "Count referrals with zero commission" (a points-only programme at 0%) switches off FluentAffiliate's filter that
 * skips referrals worth nothing.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentAffiliate's actions.
 */
final class Points_Affiliate {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( Settings::all()['points']['zero_commission'] ) {
			add_filter( 'fluent_affiliate/ignore_zero_amount_referral', '__return_false', 20 );
		}
		add_action( 'fluent_affiliate/referral_marked_unpaid', array( __CLASS__, 'due' ), 20, 1 );
		add_action( 'fluent_affiliate/referral_marked_rejected', array( __CLASS__, 'rejected' ), 20, 1 );
		add_action( 'fluent_affiliate/referral/deleted', array( __CLASS__, 'deleted' ), 20, 1 );
		add_action( 'fluent_affiliate/referral_commission_updated', array( __CLASS__, 'updated' ), 20, 1 );
	}

	/**
	 * A referral's commission is due: points for the affiliate.
	 *
	 * @param object|mixed $referral Referral.
	 * @return void
	 */
	public static function due( $referral ): void {
		$id   = (int) Points_Community::prop( $referral, 'id', 0 );
		$user = self::affiliate_user( $referral );
		if ( $id < 1 || $user < 1 ) {
			return;
		}
		$total = Points_Community::prop( $referral, 'order_total', 0 );
		Points::earn( 'referral', $user, self::ref( $id ), null, is_numeric( $total ) ? (string) (float) $total : '' );
	}

	/**
	 * A referral was rejected.
	 *
	 * @param object|mixed $referral Referral.
	 * @return void
	 */
	public static function rejected( $referral ): void {
		Points::undo( self::ref( (int) Points_Community::prop( $referral, 'id', 0 ) ), null, __( 'Referral rejected.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A referral was deleted.
	 *
	 * @param int|mixed $referral_id Referral ID.
	 * @return void
	 */
	public static function deleted( $referral_id ): void {
		Points::undo( self::ref( is_numeric( $referral_id ) ? (int) $referral_id : 0 ), null, __( 'Referral deleted.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A referral's commission changed (a partial refund): its points follow the order total in proportion.
	 *
	 * @param object|mixed $referral Referral.
	 * @return void
	 */
	public static function updated( $referral ): void {
		$ref   = self::ref( (int) Points_Community::prop( $referral, 'id', 0 ) );
		$award = Ledger::counting_award( $ref );
		if ( null === $award ) {
			return;
		}
		$row      = Ledger::get( $award['id'] );
		$original = null !== $row && is_numeric( $row['detail'] ) ? (float) $row['detail'] : 0.0;
		$current  = Points_Community::prop( $referral, 'order_total', null );
		if ( $original <= 0 || ! is_numeric( $current ) ) {
			return;
		}
		$ratio = min( 1.0, max( 0.0, (float) $current / $original ) );
		Ledger::reduce_to( $ref, (int) round( $award['points'] * $ratio ), __( 'Referral partly refunded.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * The referral's reference.
	 *
	 * @param int $id Referral ID.
	 * @return string
	 */
	public static function ref( int $id ): string {
		return $id > 0 ? 'referral/' . Points::site() . '/' . $id : '';
	}

	/**
	 * The WordPress user of a referral's affiliate.
	 *
	 * @param object|mixed $referral Referral.
	 * @return int
	 */
	private static function affiliate_user( $referral ): int {
		$affiliate = Points_Community::prop( $referral, 'affiliate', null );
		$user      = (int) Points_Community::prop( $affiliate, 'user_id', 0 );
		/**
		 * Filters the WordPress user who gets a referral's points.
		 *
		 * @param int    $user     User ID (0: none found).
		 * @param object $referral Referral.
		 */
		return (int) apply_filters( 'flotille_bridge_to_fluent_referral_user', $user, $referral );
	}
}
