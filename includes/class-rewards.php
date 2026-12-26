<?php
/**
 * Rewards: a member spends points for a single-use FluentCart coupon, on the shop site (the site holding FluentCart).
 *
 * The coupon works once, for that member's email only, with the reward's discount (a percentage, or a fixed amount
 * in the shop's currency) and expiry. When FluentCart cannot make it, the points are given back. Then:
 * - the plugin's own email (when switched on), sent through FluentCRM when it is active, otherwise WordPress's mail;
 * - the action `flotille_bridge_to_fluent_points_redeemed`, which also starts FluentCRM automations with the
 *   "Points redeemed" trigger (the code is the smart code {{bridge_points.last_coupon}}).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redeeming points.
 *
 * @phpstan-import-type Reward from Settings
 */
final class Rewards {

	/** FluentCart's coupon model. */
	public const COUPON_MODEL = '\FluentCart\App\Models\Coupon';

	/** Coupon codes start with this. */
	public const CODE_PREFIX = 'PTS-';

	/**
	 * Whether rewards can be redeemed on the current site (the shop site, with FluentCart active).
	 *
	 * @return bool
	 */
	public static function available_here(): bool {
		return Settings::part( 'points' ) && get_current_blog_id() === Settings::shop_site() && class_exists( self::COUPON_MODEL );
	}

	/**
	 * Spends a member's points on a reward.
	 *
	 * @param int    $user_id   Member.
	 * @param string $reward_id Reward ID.
	 * @return array{code: string, balance: int, emailed: bool}|WP_Error
	 */
	public static function redeem( int $user_id, string $reward_id ) {
		$user   = get_userdata( $user_id );
		$reward = Settings::find_reward( $reward_id );
		if ( ! $user || null === $reward ) {
			return new WP_Error( 'flotille_bridge_to_fluent_no_reward', __( 'This reward does not exist.', 'flotille-bridge-to-fluent' ), array( 'status' => 404 ) );
		}
		if ( ! self::available_here() ) {
			return new WP_Error( 'flotille_bridge_to_fluent_no_shop', __( 'Rewards cannot be redeemed on this site.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) );
		}
		$label = self::label( $reward );
		$entry = Ledger::spend( $user_id, $reward['cost'], Points::REDEEM, $label );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$coupon = self::make_coupon( $user, $reward );
		if ( is_wp_error( $coupon ) ) {
			Ledger::refund( $entry, __( 'The coupon could not be made: points given back.', 'flotille-bridge-to-fluent' ) );
			return $coupon;
		}
		Ledger::set_detail( $entry, $coupon['code'] );
		$emailed = Settings::all()['points']['email'] && self::email( $user, $reward, $coupon );
		/**
		 * Fires after a member redeemed points for a coupon (also starts FluentCRM's "Points redeemed" automations).
		 *
		 * @param int                  $user_id Member.
		 * @param string               $code    Coupon code.
		 * @param array<string, mixed> $reward  Reward.
		 * @param int                  $entry   History row.
		 */
		do_action( 'flotille_bridge_to_fluent_points_redeemed', $user_id, $coupon['code'], $reward, $entry );
		return array(
			'code'    => $coupon['code'],
			'balance' => Ledger::balance( $user_id ),
			'emailed' => $emailed,
		);
	}

	/**
	 * A reward's name: its label, or its discount.
	 *
	 * @param array<string, mixed> $reward Reward.
	 * @phpstan-param Reward $reward
	 * @return string
	 */
	public static function label( array $reward ): string {
		return '' !== $reward['label'] ? $reward['label'] : self::discount( $reward );
	}

	/**
	 * A reward's discount in words ("20% off", "10.00 off").
	 *
	 * @param array<string, mixed> $reward Reward.
	 * @phpstan-param Reward $reward
	 * @return string
	 */
	public static function discount( array $reward ): string {
		if ( 'percentage' === $reward['type'] ) {
			/* translators: %s: a percentage, for example 20. */
			return sprintf( __( '%s%% off', 'flotille-bridge-to-fluent' ), number_format_i18n( $reward['amount'], floor( $reward['amount'] ) === $reward['amount'] ? 0 : 2 ) );
		}
		/* translators: %s: an amount in the shop's currency, for example 10.00. */
		return sprintf( __( '%s off', 'flotille-bridge-to-fluent' ), number_format_i18n( $reward['amount'], 2 ) );
	}

	/**
	 * Makes the coupon in FluentCart.
	 *
	 * @param WP_User              $user   Member.
	 * @param array<string, mixed> $reward Reward.
	 * @phpstan-param Reward $reward
	 * @return array{code: string, end: int}|WP_Error End: Unix time, 0 for none.
	 */
	private static function make_coupon( WP_User $user, array $reward ) {
		$model = self::COUPON_MODEL;
		try {
			$code = self::unique_code();
			$end  = $reward['days'] > 0 ? time() + $reward['days'] * DAY_IN_SECONDS : 0;
			$data = array(
				'code'             => $code,
				'title'            => sprintf(
					/* translators: 1: reward, 2: member's display name. */
					__( 'Points reward: %1$s for %2$s', 'flotille-bridge-to-fluent' ),
					self::label( $reward ),
					$user->display_name
				),
				'type'             => $reward['type'],
				// FluentCart keeps fixed amounts in cents.
				'amount'           => 'fixed' === $reward['type'] ? (int) round( $reward['amount'] * 100 ) : $reward['amount'],
				'status'           => 'active',
				'stackable'        => 'no',
				'show_on_checkout' => 'no',
				'priority'         => 1,
				'start_date'       => gmdate( 'Y-m-d H:i:s' ),
				'end_date'         => $end > 0 ? gmdate( 'Y-m-d H:i:s', $end ) : null,
				'conditions'       => array(
					'max_uses'           => 1,
					'max_per_customer'   => 1,
					'email_restrictions' => $user->user_email,
				),
			);
			/**
			 * Filters the FluentCart coupon made for a reward.
			 *
			 * @param array<string, mixed> $data   Coupon fields.
			 * @param WP_User              $user   Member.
			 * @param array<string, mixed> $reward Reward.
			 */
			$data   = (array) apply_filters( 'flotille_bridge_to_fluent_coupon', $data, $user, $reward );
			$coupon = new $model();
			$coupon->fill( $data );
			$coupon->save();
			if ( empty( $coupon->id ) ) {
				return new WP_Error( 'flotille_bridge_to_fluent_coupon', __( 'The coupon could not be made.', 'flotille-bridge-to-fluent' ), array( 'status' => 500 ) );
			}
		} catch ( \Throwable $error ) {
			unset( $error );
			return new WP_Error( 'flotille_bridge_to_fluent_coupon', __( 'The coupon could not be made.', 'flotille-bridge-to-fluent' ), array( 'status' => 500 ) );
		}
		return array(
			'code' => $code,
			'end'  => $end,
		);
	}

	/**
	 * A coupon code FluentCart does not have yet.
	 *
	 * @return string
	 */
	private static function unique_code(): string {
		$model = self::COUPON_MODEL;
		do {
			$code = self::CODE_PREFIX . strtoupper( wp_generate_password( 10, false, false ) );
		} while ( $model::where( 'code', $code )->first() );
		return $code;
	}

	/**
	 * Sends the coupon email (FluentCRM's mailer when FluentCRM is active, otherwise WordPress's mail).
	 *
	 * @param WP_User                       $user   Member.
	 * @param array<string, mixed>          $reward Reward.
	 * @param array{code: string, end: int} $coupon Coupon.
	 * @phpstan-param Reward $reward
	 * @return bool Whether it was handed to the mailer.
	 */
	private static function email( WP_User $user, array $reward, array $coupon ): bool {
		$points = Settings::all()['points'];
		$expiry = '';
		if ( $coupon['end'] > 0 ) {
			/* translators: %s: a date. */
			$expiry = sprintf( __( 'It can be used until %s.', 'flotille-bridge-to-fluent' ), wp_date( (string) get_option( 'date_format' ), $coupon['end'] ) );
		}
		$replace = array(
			'{name}'   => '' !== $user->first_name ? $user->first_name : $user->display_name,
			'{code}'   => $coupon['code'],
			'{reward}' => self::label( $reward ),
			'{expiry}' => $expiry,
		);
		$subject = strtr( '' !== $points['email_subject'] ? $points['email_subject'] : Settings::default_subject(), $replace );
		$text    = strtr( '' !== $points['email_body'] ? $points['email_body'] : Settings::default_body(), $replace );
		$html    = wpautop( esc_html( $text ) );

		$mailer = '\FluentCrm\App\Services\Libs\Mailer\Mailer';
		if ( class_exists( $mailer ) && function_exists( 'FluentCrmApi' ) ) {
			$contact = FluentCrmApi( 'contacts' )->getContactByUserId( $user->ID );
			$sent    = $mailer::send(
				array(
					'to'      => array(
						'email' => $user->user_email,
						'name'  => $user->display_name,
					),
					'subject' => $subject,
					'body'    => $html,
				),
				$contact ? $contact : null
			);
			return false !== $sent && ! is_wp_error( $sent );
		}
		return wp_mail( $user->user_email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
