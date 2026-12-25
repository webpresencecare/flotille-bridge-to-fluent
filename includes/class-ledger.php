<?php
/**
 * The points history: one table for the whole network (`{base prefix}flotille_bridge_to_fluent_points`), one row per
 * change of a member's points. A balance is the sum of the member's rows.
 *
 * - An award may carry a reference (`ref`, for example `post/12/345`): while it still counts, the same reference is
 *   never awarded again, so an event that fires twice gives points once.
 * - Taking points back (a deleted post, a refund) adds rows that point to the award (`reverses`), never more than
 *   what the award still counts; once nothing is left, the reference may be awarded again.
 * - Spending checks the balance and writes the row while holding a database lock on that member, so two requests
 *   at the same moment cannot both spend the same points.
 *
 * Every write for a member happens under that lock (GET_LOCK, per member and per network).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the points history.
 *
 * @phpstan-type Entry array{id: int, user_id: int, points: int, event: string, ref: string, reverses: int, site_id: int, actor_id: int, note: string, detail: string, created_at: string}
 */
final class Ledger {

	/** Table name after the base prefix. */
	public const TABLE = 'flotille_bridge_to_fluent_points';

	/** Version of the table's structure. */
	public const DB_VERSION = '1';

	/** Network option (or option) holding the installed structure version. */
	public const DB_OPTION = 'flotille_bridge_to_fluent_db_version';

	/** Seconds to wait for a member's lock. */
	public const LOCK_WAIT = 5;

	/**
	 * The table's full name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->base_prefix . self::TABLE;
	}

	/**
	 * Creates or updates the table when its structure version changed (cheap otherwise: one cached option).
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		$installed = is_multisite() ? get_site_option( self::DB_OPTION, '' ) : get_option( self::DB_OPTION, '' );
		if ( self::DB_VERSION !== $installed ) {
			self::install();
		}
	}

	/**
	 * Creates or updates the table (dbDelta).
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  points int(11) NOT NULL,
  event varchar(40) NOT NULL DEFAULT '',
  ref varchar(191) DEFAULT NULL,
  reverses bigint(20) unsigned DEFAULT NULL,
  site_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  detail varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_created (user_id,created_at),
  KEY ref (ref),
  KEY reverses (reverses),
  KEY event_created (event,created_at)
) {$collate};"
		);
		if ( is_multisite() ) {
			update_site_option( self::DB_OPTION, self::DB_VERSION );
		} else {
			update_option( self::DB_OPTION, self::DB_VERSION );
		}
	}

	/**
	 * Removes the table and its version (uninstall).
	 *
	 * @return void
	 */
	public static function drop(): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table, name from the prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_site_option( self::DB_OPTION );
		delete_option( self::DB_OPTION );
	}

	/**
	 * Adds points for an event, once per reference while that award still counts.
	 *
	 * Options: `ref` (reference, empty for none), `daily` (most awards of this event for this member in 24 hours, 0
	 * for no limit), `floor` (a removal never takes the balance below zero: it removes at most the balance), `note`,
	 * `detail`, `actor` (who did it, for manual changes), `site` (default: the current site).
	 *
	 * A removal (negative points) with a reference is written once: any earlier row with that reference refuses it.
	 *
	 * @param int                  $user_id Member.
	 * @param int                  $points  Points (positive: earned; negative only for manual and automation changes).
	 * @param string               $event   Event ID.
	 * @param array<string, mixed> $options Options.
	 * @return int The new row's ID, or 0 when nothing was added (already awarded, daily limit, no points, busy).
	 */
	public static function add( int $user_id, int $points, string $event, array $options = array() ): int {
		if ( $user_id < 1 || 0 === $points ) {
			return 0;
		}
		$ref   = is_string( $options['ref'] ?? null ) ? substr( $options['ref'], 0, 191 ) : '';
		$daily = is_int( $options['daily'] ?? null ) ? $options['daily'] : 0;
		$floor = ! empty( $options['floor'] );
		return (int) self::locked(
			$user_id,
			static function () use ( $user_id, $points, $event, $ref, $daily, $floor, $options ): int {
				if ( '' !== $ref && ( $points < 0 ? self::has_ref( $ref ) : null !== self::counting_award( $ref ) ) ) {
					return 0;
				}
				if ( $points < 0 && $floor ) {
					// Under the lock: two removals at the same moment cannot both take the same points.
					$points = -min( -$points, max( 0, self::balance( $user_id ) ) );
					if ( 0 === $points ) {
						return 0;
					}
				}
				if ( $daily > 0 && self::count_since( $user_id, $event, time() - DAY_IN_SECONDS ) >= $daily ) {
					return 0;
				}
				return self::insert(
					array(
						'user_id'  => $user_id,
						'points'   => $points,
						'event'    => $event,
						'ref'      => '' !== $ref ? $ref : null,
						'site_id'  => is_int( $options['site'] ?? null ) ? $options['site'] : get_current_blog_id(),
						'actor_id' => is_int( $options['actor'] ?? null ) ? $options['actor'] : 0,
						'note'     => is_string( $options['note'] ?? null ) ? $options['note'] : '',
						'detail'   => is_string( $options['detail'] ?? null ) ? $options['detail'] : '',
					)
				);
			},
			0
		);
	}

	/**
	 * Takes back points of an award: all that it still counts, or at most a number of points.
	 *
	 * @param string   $ref    The award's reference.
	 * @param int|null $points Points to take back (null: all that is left).
	 * @param string   $note   Why.
	 * @return int Points taken back (0 when nothing counted).
	 */
	public static function take_back( string $ref, ?int $points = null, string $note = '' ): int {
		$award = self::counting_award( $ref );
		if ( null === $award ) {
			return 0;
		}
		return (int) self::locked(
			$award['user_id'],
			static function () use ( $ref, $points, $note ): int {
				// Again under the lock: another request may have taken some back meanwhile.
				$award = self::counting_award( $ref );
				if ( null === $award ) {
					return 0;
				}
				$left  = $award['left'];
				$taken = null === $points ? $left : max( 0, min( $left, $points ) );
				if ( $taken < 1 ) {
					return 0;
				}
				self::insert(
					array(
						'user_id'  => $award['user_id'],
						'points'   => -$taken,
						'event'    => $award['event'],
						'reverses' => $award['id'],
						'site_id'  => get_current_blog_id(),
						'note'     => $note,
					)
				);
				return $taken;
			},
			0
		);
	}

	/**
	 * Brings an award down to a number of points (partial refunds): takes back the difference, never adds.
	 *
	 * @param string $ref    The award's reference.
	 * @param int    $target What the award should count from now on.
	 * @param string $note   Why.
	 * @return int Points taken back.
	 */
	public static function reduce_to( string $ref, int $target, string $note = '' ): int {
		$award = self::counting_award( $ref );
		if ( null === $award ) {
			return 0;
		}
		return self::take_back( $ref, $award['left'] - max( 0, $target ), $note );
	}

	/**
	 * Spends points: refuses when the balance is too low. Balance check and row are written under the member's lock.
	 *
	 * @param int    $user_id Member.
	 * @param int    $cost    Points.
	 * @param string $event   Event ID.
	 * @param string $note    What for.
	 * @return int|WP_Error The new row's ID.
	 */
	public static function spend( int $user_id, int $cost, string $event, string $note = '' ) {
		if ( $user_id < 1 || $cost < 1 ) {
			return new WP_Error( 'flotille_bridge_to_fluent_bad_cost', __( 'Nothing to spend.', 'flotille-bridge-to-fluent' ), array( 'status' => 400 ) );
		}
		$result = self::locked(
			$user_id,
			static function () use ( $user_id, $cost, $event, $note ) {
				if ( self::balance( $user_id ) < $cost ) {
					return new WP_Error( 'flotille_bridge_to_fluent_not_enough', __( 'You do not have enough points.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) );
				}
				return self::insert(
					array(
						'user_id' => $user_id,
						'points'  => -$cost,
						'event'   => $event,
						'site_id' => get_current_blog_id(),
						'note'    => $note,
					)
				);
			},
			new WP_Error( 'flotille_bridge_to_fluent_busy', __( 'Another change to your points is under way. Please try again in a moment.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) )
		);
		return is_wp_error( $result ) ? $result : (int) $result;
	}

	/**
	 * Gives back points that were spent (a reward that could not be made).
	 *
	 * @param int    $entry_id The spending row.
	 * @param string $note     Why.
	 * @return int The new row's ID, or 0.
	 */
	public static function refund( int $entry_id, string $note = '' ): int {
		$entry = self::get( $entry_id );
		if ( null === $entry || $entry['points'] >= 0 ) {
			return 0;
		}
		return (int) self::locked(
			$entry['user_id'],
			static fn(): int => self::insert(
				array(
					'user_id'  => $entry['user_id'],
					'points'   => -$entry['points'],
					'event'    => $entry['event'],
					'reverses' => $entry['id'],
					'site_id'  => get_current_blog_id(),
					'note'     => $note,
				)
			),
			0
		);
	}

	/**
	 * Sets a row's detail (the coupon code of a reward).
	 *
	 * @param int    $entry_id Row.
	 * @param string $detail   Detail.
	 * @return void
	 */
	public static function set_detail( int $entry_id, string $detail ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		$wpdb->update( self::table(), array( 'detail' => substr( $detail, 0, 100 ) ), array( 'id' => $entry_id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * A member's balance.
	 *
	 * @param int $user_id Member.
	 * @return int
	 */
	public static function balance( int $user_id ): int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; a balance must never come from a cache.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(points), 0) FROM {$table} WHERE user_id = %d", $user_id ) );
	}

	/**
	 * One row.
	 *
	 * @param int $id Row ID.
	 * @return array<string, mixed>|null
	 * @phpstan-return Entry|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? self::entry( $row ) : null;
	}

	/**
	 * Rows, newest first. Arguments: `user` (ID), `event`, `search` (in notes and details), `page`, `per_page`.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 * @phpstan-return array{items: list<Entry>, total: int}
	 */
	public static function entries( array $args = array() ): array {
		global $wpdb;
		$table = self::table();
		// Always one placeholder, so every query goes through prepare().
		$where  = array( 'user_id >= %d' );
		$values = array( 0 );
		if ( is_int( $args['user'] ?? null ) && $args['user'] > 0 ) {
			$where[]  = 'user_id = %d';
			$values[] = $args['user'];
		}
		if ( is_string( $args['event'] ?? null ) && '' !== $args['event'] ) {
			$where[]  = 'event = %s';
			$values[] = $args['event'];
		}
		if ( is_string( $args['search'] ?? null ) && '' !== trim( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			$where[]  = '(note LIKE %s OR detail LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}
		$per_page = is_int( $args['per_page'] ?? null ) ? max( 1, min( 100, $args['per_page'] ) ) : 20;
		$page     = is_int( $args['page'] ?? null ) ? max( 1, $args['page'] ) : 1;
		$sql      = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin’s own table; every value is a placeholder (built above).
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $values ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => array_values( array_map( array( __CLASS__, 'entry' ), is_array( $rows ) ? $rows : array() ) ),
			'total' => $total,
		);
	}

	/**
	 * The most recent detail a member got for an event (the last coupon code).
	 *
	 * @param int    $user_id Member.
	 * @param string $event   Event ID.
	 * @return string
	 */
	public static function last_detail( int $user_id, string $event ): string {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT detail FROM {$table} WHERE user_id = %d AND event = %s AND detail <> '' ORDER BY id DESC LIMIT 1", $user_id, $event ) );
	}

	/**
	 * Network totals: points earned, spent and still held, members with points, rewards redeemed.
	 *
	 * @return array{earned: int, spent: int, held: int, members: int, redeemed: int}
	 */
	public static function totals(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table, no input.
		$row   = $wpdb->get_row( "SELECT COALESCE(SUM(CASE WHEN points > 0 AND reverses IS NULL THEN points ELSE 0 END), 0) AS earned, COALESCE(SUM(points), 0) AS held, COUNT(DISTINCT user_id) AS members FROM {$table}", ARRAY_A );
		$spent = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(-SUM(points), 0) FROM {$table} WHERE event = %s", Points::REDEEM ) );
		// Rewards spent, less those given back because the coupon could not be made.
		$redeemed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(CASE WHEN reverses IS NULL THEN 1 ELSE -1 END), 0) FROM {$table} WHERE event = %s", Points::REDEEM ) );
		// phpcs:enable
		$row = is_array( $row ) ? $row : array();
		return array(
			'earned'   => (int) ( $row['earned'] ?? 0 ),
			'spent'    => $spent,
			'held'     => (int) ( $row['held'] ?? 0 ),
			'members'  => (int) ( $row['members'] ?? 0 ),
			'redeemed' => $redeemed,
		);
	}

	/**
	 * Deletes a member's rows (their account was deleted, or their personal data erased).
	 *
	 * @param int $user_id Member.
	 * @return int Rows deleted.
	 */
	public static function delete_user( int $user_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		return (int) $wpdb->delete( self::table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/**
	 * The award of a reference that still counts (points left after what was taken back), or null.
	 *
	 * @param string $ref Reference.
	 * @return array{id: int, user_id: int, event: string, points: int, left: int}|null
	 */
	public static function counting_award( string $ref ): ?array {
		global $wpdb;
		if ( '' === $ref ) {
			return null;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; must be current.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.id, a.user_id, a.event, a.points, a.points + COALESCE((SELECT SUM(r.points) FROM {$table} r WHERE r.reverses = a.id), 0) AS left_points FROM {$table} a WHERE a.ref = %s AND a.reverses IS NULL ORDER BY a.id DESC", $ref ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( (int) $row['left_points'] > 0 ) {
				return array(
					'id'      => (int) $row['id'],
					'user_id' => (int) $row['user_id'],
					'event'   => (string) $row['event'],
					'points'  => (int) $row['points'],
					'left'    => (int) $row['left_points'],
				);
			}
		}
		return null;
	}

	/**
	 * Whether any row has a reference.
	 *
	 * @param string $ref Reference.
	 * @return bool
	 */
	public static function has_ref( string $ref ): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; must be current.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ref = %s LIMIT 1", $ref ) );
	}

	/**
	 * How many awards of an event a member got since a time (daily limits).
	 *
	 * @param int    $user_id Member.
	 * @param string $event   Event ID.
	 * @param int    $since   Unix time.
	 * @return int
	 */
	public static function count_since( int $user_id, string $event, int $since ): int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; must be current.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND event = %s AND points > 0 AND reverses IS NULL AND created_at >= %s", $user_id, $event, gmdate( 'Y-m-d H:i:s', $since ) ) );
	}

	/**
	 * Runs a callback holding the member's lock; returns the fallback when the lock was not free in time.
	 *
	 * @param int      $user_id  Member.
	 * @param callable $callback Work.
	 * @param mixed    $fallback Result when busy.
	 * @return mixed
	 */
	private static function locked( int $user_id, callable $callback, $fallback ) {
		global $wpdb;
		$name = 'flotille_btf_' . md5( $wpdb->base_prefix . $wpdb->dbname ) . '_' . $user_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a database lock, not data.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT ) ) ) {
			return $fallback;
		}
		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a database lock, not data.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * Writes a row; fires `flotille_bridge_to_fluent_points_changed` with the row.
	 *
	 * @param array<string, mixed> $row Values.
	 * @return int The row's ID, or 0.
	 */
	private static function insert( array $row ): int {
		global $wpdb;
		$row = array(
			'user_id'    => (int) $row['user_id'],
			'points'     => (int) $row['points'],
			'event'      => substr( (string) $row['event'], 0, 40 ),
			'ref'        => $row['ref'] ?? null,
			'reverses'   => $row['reverses'] ?? null,
			'site_id'    => (int) ( $row['site_id'] ?? 0 ),
			'actor_id'   => (int) ( $row['actor_id'] ?? 0 ),
			'note'       => mb_substr( (string) ( $row['note'] ?? '' ), 0, 255 ),
			'detail'     => substr( (string) ( $row['detail'] ?? '' ), 0, 100 ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
		if ( ! $wpdb->insert( self::table(), $row, array( '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' ) ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		/**
		 * Fires after a member's points changed.
		 *
		 * @param int                  $user_id Member.
		 * @param int                  $points  Points added (negative: removed).
		 * @param array<string, mixed> $row     The row.
		 */
		do_action( 'flotille_bridge_to_fluent_points_changed', $row['user_id'], $row['points'], array( 'id' => $id ) + $row );
		return $id;
	}

	/**
	 * A row with its types.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return array<string, mixed>
	 * @phpstan-return Entry
	 */
	public static function entry( array $row ): array {
		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'user_id'    => (int) ( $row['user_id'] ?? 0 ),
			'points'     => (int) ( $row['points'] ?? 0 ),
			'event'      => (string) ( $row['event'] ?? '' ),
			'ref'        => (string) ( $row['ref'] ?? '' ),
			'reverses'   => (int) ( $row['reverses'] ?? 0 ),
			'site_id'    => (int) ( $row['site_id'] ?? 0 ),
			'actor_id'   => (int) ( $row['actor_id'] ?? 0 ),
			'note'       => (string) ( $row['note'] ?? '' ),
			'detail'     => (string) ( $row['detail'] ?? '' ),
			'created_at' => (string) ( $row['created_at'] ?? '' ),
		);
	}
}
