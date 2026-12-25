<?php
/**
 * Settings: one set for the whole network (a network option), or for the site on a single installation (an option).
 * The plugin is network-only, so on a network the network always decides.
 *
 * Groups:
 * - `parts`: which parts run (points, account, dates, community, contacts);
 * - `points`: each event's switch, points and daily limit, the rewards, the shop site and its points page, the coupon
 *   email;
 * - `dates`: FluentCommunity's dates (mode, hours, format);
 * - `community`: the sites whose community activity may be shown on other sites, how many items to list;
 * - `contacts`: the site whose FluentCRM receives every subsite's contacts, the status copies get there (the
 *   subsite's, or "overview only" without consent), the consent tags or lists, the lists every copy joins, and
 *   whether deletions travel between sites;
 * - `account`: the tabs added to FluentCart's account page (points, community, email, affiliate);
 * - `delete_data`: whether uninstalling deletes the points history and the settings.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and saves the settings.
 *
 * @phpstan-type Event array{on: bool, points: int, daily: int}
 * @phpstan-type Reward array{id: string, label: string, cost: int, type: string, amount: float, days: int}
 * @phpstan-type Values array{
 *     parts: array{points: bool, account: bool, dates: bool, community: bool, contacts: bool},
 *     points: array{events: array<string, Event>, rewards: list<Reward>, shop_site: int, page: int, zero_commission: bool, forms: list<int>, email: bool, email_subject: string, email_body: string},
 *     dates: array{mode: string, hours: int, format: string},
 *     community: array{sites: list<int>, limit: int},
 *     contacts: array{crm_site: int, status: string, consent: list<string>, lists: list<string>, deletions: bool},
 *     account: array{tabs: list<string>},
 *     delete_data: bool
 * }
 */
final class Settings {

	/** Whether the plugin is network-only. Matches the `Network:` header. */
	public const NETWORK_ONLY = true;

	/** The option (a network option on a network). */
	public const OPTION = 'flotille_bridge_to_fluent_settings';

	/** Most rewards. */
	public const REWARDS_MAX = 20;

	/** Most consent slugs and most lists. */
	public const SLUGS_MAX = 20;

	/** Longest email text, in characters. */
	public const EMAIL_MAX = 5000;

	/**
	 * Settings read in this request (cleared on save).
	 *
	 * @var array<string, mixed>|null
	 * @phpstan-var Values|null
	 */
	private static ?array $cache = null;

	/**
	 * Whether the plugin is network-only (as a function so checks do not take it for a fixed value).
	 *
	 * @return bool
	 */
	public static function network_only(): bool {
		return self::NETWORK_ONLY;
	}

	/**
	 * Whether the network decides (always, on a network).
	 *
	 * @return bool
	 */
	public static function network_wide(): bool {
		return is_multisite();
	}

	/**
	 * The capability that manages the plugin: network administrators on a network, administrators on a single site.
	 *
	 * @return string
	 */
	public static function capability(): string {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether the current user manages the plugin.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( self::capability() );
	}

	/**
	 * The default coupon email subject (in the reader's language).
	 *
	 * @return string
	 */
	public static function default_subject(): string {
		return __( 'Your discount code', 'flotille-bridge-to-fluent' );
	}

	/**
	 * The default coupon email text (in the reader's language). Placeholders: {name}, {code}, {reward}, {expiry}.
	 *
	 * @return string
	 */
	public static function default_body(): string {
		return __( "Hello {name},\n\nThank you for taking part. Here is your discount code for {reward}:\n\n{code}\n\nEnter it at checkout. {expiry}", 'flotille-bridge-to-fluent' );
	}

	/**
	 * Every setting, checked, with defaults for what is missing.
	 *
	 * @return array<string, mixed>
	 * @phpstan-return Values
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = is_multisite() ? get_site_option( self::OPTION, array() ) : get_option( self::OPTION, array() );
			self::$cache = self::clean( is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Whether a part runs.
	 *
	 * @param string $part points, dates, community or contacts.
	 * @return bool
	 */
	public static function part( string $part ): bool {
		return (bool) ( self::all()['parts'][ $part ] ?? false );
	}

	/**
	 * Saves changes: each group given replaces the stored one (after checking); unknown keys are ignored.
	 *
	 * @param array<string, mixed> $changes Changes.
	 * @return array<string, mixed> The saved settings.
	 * @phpstan-return Values
	 */
	public static function update( array $changes ): array {
		$values = self::all();
		foreach ( array( 'parts', 'points', 'dates', 'community', 'contacts', 'account' ) as $group ) {
			if ( isset( $changes[ $group ] ) && is_array( $changes[ $group ] ) ) {
				$values[ $group ] = array_merge( $values[ $group ], $changes[ $group ] );
			}
		}
		if ( array_key_exists( 'delete_data', $changes ) ) {
			$values['delete_data'] = $changes['delete_data'];
		}
		$values = self::clean( $values );
		if ( is_multisite() ) {
			update_site_option( self::OPTION, $values );
		} else {
			update_option( self::OPTION, $values, false );
		}
		self::$cache = null;
		return self::all();
	}

	/**
	 * Forgets the settings read in this request (after a change outside update(), and in tests).
	 *
	 * @return void
	 */
	public static function forget(): void {
		self::$cache = null;
	}

	/**
	 * Checks every value and fills in defaults.
	 *
	 * @param array<mixed> $raw Stored or sent values.
	 * @return array<string, mixed>
	 * @phpstan-return Values
	 */
	public static function clean( array $raw ): array {
		$parts     = self::group( $raw, 'parts' );
		$points    = self::group( $raw, 'points' );
		$dates     = self::group( $raw, 'dates' );
		$community = self::group( $raw, 'community' );
		$contacts  = self::group( $raw, 'contacts' );
		$account   = self::group( $raw, 'account' );
		$tabs      = isset( $account['tabs'] ) && is_array( $account['tabs'] ) ? $account['tabs'] : array_keys( Account::TABS );

		$events = array();
		$given  = isset( $points['events'] ) && is_array( $points['events'] ) ? $points['events'] : array();
		foreach ( Points::DEFAULTS as $id => $event ) {
			$one           = isset( $given[ $id ] ) && is_array( $given[ $id ] ) ? $given[ $id ] : array();
			$events[ $id ] = array(
				'on'     => self::flag( $one, 'on', false ),
				'points' => self::number( $one['points'] ?? $event['points'], 0, 100000 ),
				'daily'  => self::number( $one['daily'] ?? $event['daily'], 0, 1000 ),
			);
		}

		$rewards = array();
		$list    = isset( $points['rewards'] ) && is_array( $points['rewards'] ) ? array_values( $points['rewards'] ) : array();
		foreach ( array_slice( $list, 0, self::REWARDS_MAX ) as $reward ) {
			$reward = self::reward( $reward );
			if ( null !== $reward ) {
				$rewards[] = $reward;
			}
		}

		$forms = isset( $points['forms'] ) && is_array( $points['forms'] ) ? $points['forms'] : array();
		$sites = isset( $community['sites'] ) && is_array( $community['sites'] ) ? $community['sites'] : array();

		return array(
			'parts'       => array(
				'points'    => self::flag( $parts, 'points', true ),
				'account'   => self::flag( $parts, 'account', true ),
				'dates'     => self::flag( $parts, 'dates', false ),
				'community' => self::flag( $parts, 'community', false ),
				'contacts'  => self::flag( $parts, 'contacts', false ),
			),
			'points'      => array(
				'events'          => $events,
				'rewards'         => $rewards,
				'shop_site'       => self::site( $points['shop_site'] ?? 0 ),
				'page'            => self::number( $points['page'] ?? 0, 0, PHP_INT_MAX ),
				'zero_commission' => self::flag( $points, 'zero_commission', false ),
				'forms'           => self::ids( $forms ),
				'email'           => self::flag( $points, 'email', true ),
				'email_subject'   => self::text( $points['email_subject'] ?? '', 200 ),
				'email_body'      => self::text( $points['email_body'] ?? '', self::EMAIL_MAX, true ),
			),
			'dates'       => array(
				'mode'   => in_array( $dates['mode'] ?? '', array( 'smart', 'absolute' ), true ) ? (string) $dates['mode'] : 'smart',
				'hours'  => self::number( $dates['hours'] ?? 168, 1, 87600 ),
				'format' => self::text( $dates['format'] ?? '', 60 ),
			),
			'community'   => array(
				'sites' => self::ids( $sites ),
				'limit' => self::number( $community['limit'] ?? 10, 1, 50 ),
			),
			'contacts'    => array(
				'crm_site'  => self::site( $contacts['crm_site'] ?? 0 ),
				'status'    => 'overview' === ( $contacts['status'] ?? '' ) ? 'overview' : 'same',
				'consent'   => self::slugs( $contacts['consent'] ?? array() ),
				'lists'     => self::slugs( $contacts['lists'] ?? array() ),
				'deletions' => self::flag( $contacts, 'deletions', false ),
			),
			'account'     => array(
				'tabs' => array_values( array_intersect( array_keys( Account::TABS ), $tabs ) ),
			),
			'delete_data' => self::flag( $raw, 'delete_data', false ),
		);
	}

	/**
	 * A reward, checked, or null when it has no cost or no amount.
	 *
	 * @param mixed $raw Reward.
	 * @return array<string, mixed>|null
	 * @phpstan-return Reward|null
	 */
	private static function reward( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$type   = 'fixed' === ( $raw['type'] ?? '' ) ? 'fixed' : 'percentage';
		$amount = is_numeric( $raw['amount'] ?? null ) ? round( (float) $raw['amount'], 2 ) : 0.0;
		$amount = 'percentage' === $type ? min( 100.0, max( 0.0, $amount ) ) : min( 1000000.0, max( 0.0, $amount ) );
		$cost   = self::number( $raw['cost'] ?? 0, 0, 10000000 );
		if ( $cost < 1 || $amount <= 0 ) {
			return null;
		}
		$id = is_string( $raw['id'] ?? null ) ? sanitize_key( $raw['id'] ) : '';
		return array(
			'id'     => '' !== $id ? substr( $id, 0, 20 ) : substr( md5( (string) wp_json_encode( $raw ) ), 0, 8 ),
			'label'  => self::text( $raw['label'] ?? '', 100 ),
			'cost'   => $cost,
			'type'   => $type,
			'amount' => $amount,
			'days'   => self::number( $raw['days'] ?? 30, 0, 3650 ),
		);
	}

	/**
	 * A reward by its ID.
	 *
	 * @param string $id Reward ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Reward|null
	 */
	public static function find_reward( string $id ): ?array {
		foreach ( self::all()['points']['rewards'] as $reward ) {
			if ( $reward['id'] === $id ) {
				return $reward;
			}
		}
		return null;
	}

	/**
	 * The site holding FluentCart (rewards are redeemed there): the setting, or the main site.
	 *
	 * @return int
	 */
	public static function shop_site(): int {
		$site = self::all()['points']['shop_site'];
		return $site > 0 ? $site : ( is_multisite() ? (int) get_main_site_id() : get_current_blog_id() );
	}

	/**
	 * The address of the points page (a published page of the shop site, with the Points block), or an empty string.
	 *
	 * @return string
	 */
	public static function points_page_url(): string {
		$id = self::all()['points']['page'];
		if ( $id < 1 ) {
			return '';
		}
		$switched = is_multisite() && get_current_blog_id() !== self::shop_site();
		if ( $switched ) {
			switch_to_blog( self::shop_site() );
		}
		$page = get_post( $id );
		$url  = $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
		if ( $switched ) {
			restore_current_blog();
		}
		return $url;
	}

	/**
	 * The site whose FluentCRM receives every subsite's contacts: the setting, or the main site.
	 *
	 * @return int
	 */
	public static function crm_site(): int {
		$site = self::all()['contacts']['crm_site'];
		return $site > 0 ? $site : ( is_multisite() ? (int) get_main_site_id() : get_current_blog_id() );
	}

	/**
	 * A group of values, or an empty array.
	 *
	 * @param array<mixed> $raw Values.
	 * @param string       $key Group.
	 * @return array<mixed>
	 */
	private static function group( array $raw, string $key ): array {
		return isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
	}

	/**
	 * A whole number between two limits.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Smallest.
	 * @param int   $max   Largest.
	 * @return int
	 */
	private static function number( $value, int $min, int $max ): int {
		$number = is_numeric( $value ) ? (int) $value : $min;
		return max( $min, min( $max, $number ) );
	}

	/**
	 * A site ID that exists (0 for none or unknown).
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	private static function site( $value ): int {
		$id = is_numeric( $value ) ? (int) $value : 0;
		if ( $id < 1 ) {
			return 0;
		}
		if ( ! is_multisite() ) {
			return get_current_blog_id() === $id ? $id : 0;
		}
		return get_site( $id ) ? $id : 0;
	}

	/**
	 * Positive whole numbers, without repeats.
	 *
	 * @param array<mixed> $values Values.
	 * @return list<int>
	 */
	private static function ids( array $values ): array {
		$ids = array();
		foreach ( $values as $value ) {
			if ( is_numeric( $value ) && (int) $value > 0 ) {
				$ids[] = (int) $value;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Slugs of FluentCRM tags or lists (a list, or text separated by commas), without repeats.
	 *
	 * @param mixed $values Values.
	 * @return list<string>
	 */
	private static function slugs( $values ): array {
		if ( is_string( $values ) ) {
			$values = explode( ',', $values );
		}
		$slugs = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			$slug = is_scalar( $value ) ? sanitize_title( (string) $value ) : '';
			if ( '' !== $slug ) {
				$slugs[] = substr( $slug, 0, 190 );
			}
		}
		return array_slice( array_values( array_unique( $slugs ) ), 0, self::SLUGS_MAX );
	}

	/**
	 * Plain text (several lines when asked), at most a number of characters.
	 *
	 * @param mixed $value     Value.
	 * @param int   $max       Longest.
	 * @param bool  $multiline Keep line breaks.
	 * @return string
	 */
	private static function text( $value, int $max, bool $multiline = false ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = $multiline ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
		return mb_substr( trim( $text ), 0, $max );
	}

	/**
	 * A yes or no value from an array.
	 *
	 * @param array<mixed> $values   Values.
	 * @param string       $key      Key.
	 * @param bool         $fallback Value when the key is missing.
	 * @return bool
	 */
	private static function flag( array $values, string $key, bool $fallback ): bool {
		return array_key_exists( $key, $values ) ? (bool) filter_var( $values[ $key ], FILTER_VALIDATE_BOOLEAN ) : $fallback;
	}
}
