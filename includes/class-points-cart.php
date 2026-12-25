<?php
/**
 * Points for FluentCart orders: the event's points for each whole currency unit paid (FluentCart keeps amounts in
 * cents), for the customer's WordPress account; refunds take back their share.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCart's actions.
 */
final class Points_Cart {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'fluent_cart/order_paid_done', array( __CLASS__, 'paid' ), 20, 1 );
		add_action( 'fluent_cart/order_refunded', array( __CLASS__, 'refunded' ), 20, 1 );
	}

	/**
	 * An order was paid.
	 *
	 * @param array<string, mixed>|mixed $data Order, transaction and customer.
	 * @return void
	 */
	public static function paid( $data ): void {
		$order = is_array( $data ) ? ( $data['order'] ?? null ) : null;
		$id    = (int) Points_Community::prop( $order, 'id', 0 );
		$user  = self::customer_user( $order, is_array( $data ) ? ( $data['customer'] ?? null ) : null );
		$rate  = Points::setting( 'order' )['points'] ?? 0;
		$paid  = Points_Community::prop( $order, 'total_paid', 0 );
		if ( $id < 1 || $user < 1 || $rate < 1 || ! is_numeric( $paid ) ) {
			return;
		}
		$points = self::points_for( (float) $paid, $rate );
		if ( $points > 0 ) {
			// The amount paid stays with the award, for partial refunds.
			Points::earn( 'order', $user, self::ref( $id ), $points, (string) (float) $paid );
		}
	}

	/**
	 * An order was refunded, fully or in part.
	 *
	 * @param array<string, mixed>|mixed $data Order, refunded amount (cents) and type (full or partial).
	 * @return void
	 */
	public static function refunded( $data ): void {
		if ( ! is_array( $data ) ) {
			return;
		}
		$ref = self::ref( (int) Points_Community::prop( $data['order'] ?? null, 'id', 0 ) );
		if ( 'full' === ( $data['type'] ?? '' ) ) {
			Points::undo( $ref, null, __( 'Order refunded.', 'flotille-bridge-to-fluent' ) );
			return;
		}
		// The award's own share of the refund, whatever the rate is today.
		$award  = Ledger::counting_award( $ref );
		$row    = null !== $award ? Ledger::get( $award['id'] ) : null;
		$paid   = (float) ( null !== $row && is_numeric( $row['detail'] ) ? $row['detail'] : 0 );
		$amount = $data['refunded_amount'] ?? 0;
		if ( null === $award || $paid <= 0 || ! is_numeric( $amount ) ) {
			return;
		}
		$points = (int) floor( $award['points'] * min( 1.0, (float) $amount / $paid ) );
		if ( $points > 0 ) {
			Points::undo( $ref, $points, __( 'Order partly refunded.', 'flotille-bridge-to-fluent' ) );
		}
	}

	/**
	 * Points for an amount in cents: the rate for each whole unit.
	 *
	 * @param float $cents Amount in cents.
	 * @param int   $rate  Points per unit.
	 * @return int
	 */
	public static function points_for( float $cents, int $rate ): int {
		return max( 0, (int) floor( $cents / 100 ) * $rate );
	}

	/**
	 * The order's reference.
	 *
	 * @param int $id Order ID.
	 * @return string
	 */
	public static function ref( int $id ): string {
		return $id > 0 ? 'order/' . Points::site() . '/' . $id : '';
	}

	/**
	 * The customer's WordPress account: the one FluentCart linked, or the one with the customer's email.
	 *
	 * @param mixed $order    Order.
	 * @param mixed $customer Customer.
	 * @return int
	 */
	private static function customer_user( $order, $customer ): int {
		$customer = $customer ?? Points_Community::prop( $order, 'customer', null );
		$user     = (int) Points_Community::prop( $customer, 'user_id', 0 );
		if ( $user > 0 ) {
			return $user;
		}
		$email = Points_Community::prop( $customer, 'email', '' );
		$found = is_string( $email ) && is_email( $email ) ? get_user_by( 'email', $email ) : false;
		return $found ? (int) $found->ID : 0;
	}
}
