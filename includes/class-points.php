<?php
/**
 * Points: the events members earn points for (each switched on or off in the settings, with its points and daily
 * limit), and the one way to award or take back points for an event.
 *
 * The integrations (Points_Community, Points_Affiliate, Points_Cart, Points_Forms, and the welcome bonus here) only
 * call Points::earn() and Points::undo(); the history and its rules live in Ledger.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events, earning and taking back.
 *
 * @phpstan-type EventInfo array{label: string, source: string, help: string, points: int, daily: int}
 */
final class Points {

	/** Event ID of manual changes. */
	public const MANUAL = 'manual';

	/** Event ID of changes made by a FluentCRM automation. */
	public const AUTOMATION = 'automation';

	/** Event ID of rewards. */
	public const REDEEM = 'redeem';

	/**
	 * Every event's default points and daily limit, without texts (the settings read it on plugins_loaded, before
	 * translations may load; labels are in events()).
	 */
	public const DEFAULTS = array(
		'welcome'           => array(
			'points' => 50,
			'daily'  => 0,
		),
		'space_join'        => array(
			'points' => 5,
			'daily'  => 5,
		),
		'course_enroll'     => array(
			'points' => 5,
			'daily'  => 5,
		),
		'lesson_complete'   => array(
			'points' => 5,
			'daily'  => 20,
		),
		'course_complete'   => array(
			'points' => 50,
			'daily'  => 0,
		),
		'post'              => array(
			'points' => 10,
			'daily'  => 5,
		),
		'comment'           => array(
			'points' => 2,
			'daily'  => 10,
		),
		'reaction_received' => array(
			'points' => 1,
			'daily'  => 20,
		),
		'poll_vote'         => array(
			'points' => 1,
			'daily'  => 5,
		),
		'follow'            => array(
			'points' => 1,
			'daily'  => 5,
		),
		'referral'          => array(
			'points' => 100,
			'daily'  => 0,
		),
		'order'             => array(
			'points' => 1,
			'daily'  => 0,
		),
		'form'              => array(
			'points' => 5,
			'daily'  => 3,
		),
	);

	/**
	 * Hooks (when the Points part is on).
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'user_register', array( __CLASS__, 'welcome' ), 20 );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
		add_action( 'wpmu_delete_user', array( __CLASS__, 'forget_user' ) );
		Points_Community::init();
		Points_Affiliate::init();
		Points_Cart::init();
		Points_Forms::init();
	}

	/**
	 * Every event members can earn points for: label, source plugin, what takes the points back, default points and
	 * daily limit.
	 *
	 * @return array<string, array<string, mixed>>
	 * @phpstan-return array<string, EventInfo>
	 */
	public static function events(): array {
		$texts  = array(
			'welcome'           => array(
				'label'  => __( 'Creates an account', 'flotille-bridge-to-fluent' ),
				'source' => 'WordPress',
				'help'   => __( 'Once per member.', 'flotille-bridge-to-fluent' ),
			),
			'space_join'        => array(
				'label'  => __( 'Joins a space', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Leaving the space takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'course_enroll'     => array(
				'label'  => __( 'Enrolls in a course', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Leaving the course takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'lesson_complete'   => array(
				'label'  => __( 'Completes a lesson', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Marking it incomplete again takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'course_complete'   => array(
				'label'  => __( 'Completes a course', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Once per course.', 'flotille-bridge-to-fluent' ),
			),
			'post'              => array(
				'label'  => __( 'Writes a post', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Deleting the post takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'comment'           => array(
				'label'  => __( 'Writes a comment', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Deleting the comment takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'reaction_received' => array(
				'label'  => __( 'Gets a like on a post', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'For the author; removing the like takes the points back. Own likes never count.', 'flotille-bridge-to-fluent' ),
			),
			'poll_vote'         => array(
				'label'  => __( 'Votes in a poll', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity',
				'help'   => __( 'Once per poll.', 'flotille-bridge-to-fluent' ),
			),
			'follow'            => array(
				'label'  => __( 'Follows a member', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCommunity Pro',
				'help'   => __( 'Unfollowing takes the points back.', 'flotille-bridge-to-fluent' ),
			),
			'referral'          => array(
				'label'  => __( 'Brings a paid referral', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentAffiliate',
				'help'   => __( 'For the affiliate, when the commission is due. A rejected or deleted referral takes the points back; a partial refund takes back its share.', 'flotille-bridge-to-fluent' ),
			),
			'order'             => array(
				'label'  => __( 'Pays an order (points per currency unit)', 'flotille-bridge-to-fluent' ),
				'source' => 'FluentCart',
				'help'   => __( 'Points for each whole unit paid (1 point per euro, for example). Refunds take back their share.', 'flotille-bridge-to-fluent' ),
			),
			'form'              => array(
				'label'  => __( 'Sends a form', 'flotille-bridge-to-fluent' ),
				'source' => 'Fluent Forms',
				'help'   => __( 'Logged-in members only. Choose the forms below, or leave empty for all.', 'flotille-bridge-to-fluent' ),
			),
		);
		$events = array();
		foreach ( self::DEFAULTS as $id => $defaults ) {
			$events[ $id ] = $texts[ $id ] + $defaults;
		}
		return $events;
	}

	/**
	 * Labels of every event, those of manual, automation and reward changes included (history screens).
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array_map( static fn( array $event ): string => $event['label'], self::events() );
		return $labels + array(
			self::MANUAL     => __( 'Changed by hand', 'flotille-bridge-to-fluent' ),
			self::AUTOMATION => __( 'FluentCRM automation', 'flotille-bridge-to-fluent' ),
			self::REDEEM     => __( 'Reward', 'flotille-bridge-to-fluent' ),
		);
	}

	/**
	 * Awards a member the points of an event, when the event is on (its points, unless $points is given, and its daily
	 * limit). Once per reference while that award counts.
	 *
	 * @param string   $event   Event ID.
	 * @param int      $user_id Member.
	 * @param string   $ref     Reference of what earned the points (empty: none).
	 * @param int|null $points  Points (null: the event's setting; for orders, already computed).
	 * @param string   $detail  Detail kept with the row (for referrals: the order total).
	 * @return int Points awarded (0 when none).
	 */
	public static function earn( string $event, int $user_id, string $ref, ?int $points = null, string $detail = '' ): int {
		$setting = self::setting( $event );
		if ( '' === $ref || null === $setting || ! $setting['on'] || $user_id < 1 || ! get_userdata( $user_id ) ) {
			return 0;
		}
		$points = $points ?? $setting['points'];
		if ( $points < 1 ) {
			return 0;
		}
		$id = Ledger::add(
			$user_id,
			$points,
			$event,
			array(
				'ref'    => $ref,
				'daily'  => $setting['daily'],
				'detail' => $detail,
			)
		);
		return $id > 0 ? $points : 0;
	}

	/**
	 * Takes back an event's points (all that the award still counts, or a number).
	 *
	 * @param string   $ref    Reference.
	 * @param int|null $points Points (null: all).
	 * @param string   $note   Why.
	 * @return int Points taken back.
	 */
	public static function undo( string $ref, ?int $points = null, string $note = '' ): int {
		return Ledger::take_back( $ref, $points, $note );
	}

	/**
	 * An event's setting, or null for an unknown event.
	 *
	 * @param string $event Event ID.
	 * @return array{on: bool, points: int, daily: int}|null
	 */
	public static function setting( string $event ): ?array {
		return Settings::all()['points']['events'][ $event ] ?? null;
	}

	/**
	 * Whether an event is on.
	 *
	 * @param string $event Event ID.
	 * @return bool
	 */
	public static function on( string $event ): bool {
		return (bool) ( self::setting( $event )['on'] ?? false );
	}

	/**
	 * Welcome bonus, once per account (`user_register`).
	 *
	 * @param int $user_id New member.
	 * @return void
	 */
	public static function welcome( $user_id ): void {
		self::earn( 'welcome', (int) $user_id, 'welcome/' . (int) $user_id );
	}

	/**
	 * Deletes the history of an account deleted from the network (or from a single site).
	 *
	 * @param int $user_id Member.
	 * @return void
	 */
	public static function forget_user( $user_id ): void {
		// On a network, deleted_user also fires when a user is only removed from one site: keep their points then.
		if ( is_multisite() && 'deleted_user' === current_action() ) {
			return;
		}
		Ledger::delete_user( (int) $user_id );
	}

	/**
	 * The current site's ID, for references (a post on one site is not a post on another).
	 *
	 * @return int
	 */
	public static function site(): int {
		return get_current_blog_id();
	}
}
