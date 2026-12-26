<?php
/**
 * Community activity:
 *
 * - on each FluentCRM contact, a "Community activity" section: the member's latest posts and comments in
 *   FluentCommunity, on this site and on the sites that share their activity (Settings: community sites), from public
 *   spaces only (or outside any space): private and secret spaces never show to CRM users;
 * - for the plugin's managers, network figures per sharing site (members, posts and comments of the last 30 days,
 *   spaces and courses with their members), and a member's spaces and courses on every sharing site.
 *
 * Reads FluentCommunity's tables of each site directly (read only), so the sites need not run the same plugins as the
 * site asking. A site shares nothing unless it is chosen in the settings; the current site is always shown on its own
 * contacts.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCommunity's data, read only.
 */
final class Community {

	/** Profile section key. */
	public const SECTION = 'flotille_bridge_community';

	/** Site transient holding the network figures. */
	public const CACHE = 'flotille_bridge_to_fluent_community';

	/**
	 * Hooks (when the Community part is on).
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'fluent_crm/after_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the contact section.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( function_exists( 'FluentCrmApi' ) ) {
			FluentCrmApi( 'extender' )->addProfileSection( self::SECTION, __( 'Community activity', 'flotille-bridge-to-fluent' ), array( __CLASS__, 'section' ) );
		}
	}

	/**
	 * The sites whose activity may be read: the current one and those chosen in the settings, when FluentCommunity's
	 * tables are there.
	 *
	 * @param bool $with_current Include the current site.
	 * @return list<int>
	 */
	public static function sites( bool $with_current = true ): array {
		$sites = is_multisite() ? Settings::all()['community']['sites'] : array();
		if ( $with_current ) {
			array_unshift( $sites, get_current_blog_id() );
		}
		$found = array();
		foreach ( array_unique( $sites ) as $site ) {
			if ( ( ! is_multisite() || get_site( $site ) ) && self::has_tables( $site ) ) {
				$found[] = $site;
			}
		}
		return $found;
	}

	/**
	 * Whether a site has FluentCommunity's posts table.
	 *
	 * @param int $site_id Site.
	 * @return bool
	 */
	public static function has_tables( int $site_id ): bool {
		global $wpdb;
		$table = self::table( $site_id, 'posts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a table check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * A FluentCommunity table of a site.
	 *
	 * @param int    $site_id Site.
	 * @param string $name    posts, post_comments, spaces, space_user or xprofile.
	 * @return string
	 */
	public static function table( int $site_id, string $name ): string {
		global $wpdb;
		return ( is_multisite() ? $wpdb->get_blog_prefix( $site_id ) : $wpdb->prefix ) . 'fcom_' . $name;
	}

	/**
	 * The contact's section.
	 *
	 * @param array<string, mixed>|mixed $content Section so far.
	 * @param mixed                      $contact Contact.
	 * @return array<string, mixed>
	 */
	public static function section( $content, $contact ): array {
		$content            = is_array( $content ) ? $content : array();
		$content['heading'] = __( 'Community activity', 'flotille-bridge-to-fluent' );
		$user               = Crm::user_of( $contact );
		if ( $user < 1 ) {
			$content['content_html'] = '<p>' . esc_html__( 'This contact has no account on the website.', 'flotille-bridge-to-fluent' ) . '</p>';
			return $content;
		}
		$limit = Settings::all()['community']['limit'];
		$html  = '';
		foreach ( self::sites() as $site ) {
			$items = self::activity( $site, $user, $limit );
			if ( ! $items ) {
				continue;
			}
			$html .= '<h3>' . esc_html( Rest::site_name( $site ) ) . '</h3><ul>';
			foreach ( $items as $item ) {
				$what = $item['title'];
				if ( 'comment' === $item['kind'] ) {
					/* translators: %s: title of the post commented on. */
					$what = sprintf( __( 'Comment on “%s”', 'flotille-bridge-to-fluent' ), $item['title'] );
				}
				$link  = '' !== $item['url'] ? '<a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $what ) . '</a>' : esc_html( $what );
				$html .= '<li>' . sprintf(
					/* translators: 1: date, 2: a post or comment (a link). */
					esc_html_x( '%1$s: %2$s', 'date and activity', 'flotille-bridge-to-fluent' ),
					esc_html( Crm::local_date( $item['date'] ) ),
					$link
				) . ( '' !== $item['excerpt'] ? ' <span>' . esc_html( $item['excerpt'] ) . '</span>' : '' ) . '</li>';
			}
			$html .= '</ul>';
		}
		$content['content_html'] = '' !== $html ? $html : '<p>' . esc_html__( 'No posts or comments yet.', 'flotille-bridge-to-fluent' ) . '</p>';
		return $content;
	}

	/**
	 * A member's latest published posts and comments on a site, newest first.
	 *
	 * @param int $site_id Site.
	 * @param int $user_id Member.
	 * @param int $limit   Most items.
	 * @return list<array{kind: string, title: string, excerpt: string, date: string, url: string}>
	 */
	public static function activity( int $site_id, int $user_id, int $limit ): array {
		global $wpdb;
		$posts    = self::table( $site_id, 'posts' );
		$comments = self::table( $site_id, 'post_comments' );
		$spaces   = self::table( $site_id, 'spaces' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCommunity's tables, read only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"(SELECT 'post' AS kind, p.title, p.message AS text, p.slug, p.type, s.slug AS space, p.created_at FROM {$posts} p LEFT JOIN {$spaces} s ON s.id = p.space_id WHERE p.user_id = %d AND p.status = 'published' AND (p.space_id IS NULL OR p.space_id = 0 OR s.privacy = 'public'))
				UNION ALL
				(SELECT 'comment' AS kind, p.title, c.message AS text, p.slug, p.type, s.slug AS space, c.created_at FROM {$comments} c JOIN {$posts} p ON p.id = c.post_id LEFT JOIN {$spaces} s ON s.id = p.space_id WHERE c.user_id = %d AND c.status = 'published' AND (p.space_id IS NULL OR p.space_id = 0 OR s.privacy = 'public'))
				ORDER BY created_at DESC LIMIT %d",
				$user_id,
				$user_id,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable
		$items = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$text    = trim( wp_strip_all_tags( (string) $row['text'] ) );
			$title   = trim( (string) $row['title'] );
			$items[] = array(
				'kind'    => (string) $row['kind'],
				'title'   => '' !== $title ? $title : wp_html_excerpt( $text, 60, '…' ),
				'excerpt' => 'comment' === $row['kind'] ? wp_html_excerpt( $text, 120, '…' ) : '',
				'date'    => (string) $row['created_at'],
				'url'     => self::post_url( $site_id, (string) $row['slug'], (string) $row['space'], (string) $row['type'] ),
			);
		}
		return $items;
	}

	/**
	 * A post's address in a site's FluentCommunity portal (as FluentCommunity builds it: portal slug, then the space
	 * and the post, or the course and the lesson).
	 *
	 * @param int    $site_id Site.
	 * @param string $slug    Post slug.
	 * @param string $space   Space slug.
	 * @param string $type    Post type.
	 * @return string
	 */
	public static function post_url( int $site_id, string $slug, string $space, string $type ): string {
		if ( '' === $slug ) {
			return '';
		}
		$lesson = 'course_lesson' === $type;
		$path   = ( $lesson ? 'lessons/' : 'post/' ) . $slug;
		if ( '' !== $space ) {
			$path = ( $lesson ? 'course/' : 'space/' ) . $space . '/' . $path . ( $lesson ? '/view' : '' );
		}
		return self::portal_url( $site_id, $path );
	}

	/**
	 * An address in a site's FluentCommunity portal (its slug from FluentCommunity's settings, "portal" by default).
	 *
	 * @param int    $site_id Site.
	 * @param string $path    Path in the portal, empty for its home.
	 * @return string
	 */
	public static function portal_url( int $site_id, string $path = '' ): string {
		$settings = is_multisite() ? get_blog_option( $site_id, 'fluent_community_settings', array() ) : get_option( 'fluent_community_settings', array() );
		$portal   = is_array( $settings ) && is_string( $settings['slug'] ?? null ) ? $settings['slug'] : 'portal';
		$home     = is_multisite() ? get_home_url( $site_id ) : home_url();
		$url      = trailingslashit( $home ) . trim( $portal, '/' ) . '/';
		return '' === $path ? $url : $url . ltrim( $path, '/' );
	}

	/**
	 * A member's community on each site where FluentCommunity runs (this one, and those sharing their activity): the
	 * portal, their profile there, and their spaces and courses with links.
	 *
	 * @param int $user_id Member.
	 * @return list<array{name: string, portal: string, profile: string, items: list<array{title: string, type: string, url: string}>}>
	 */
	public static function memberships( int $user_id ): array {
		global $wpdb;
		$found = array();
		foreach ( self::sites() as $site ) {
			$spaces  = self::table( $site, 'spaces' );
			$members = self::table( $site, 'space_user' );
			$profile = self::table( $site, 'xprofile' );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCommunity's tables, read only.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.title, s.slug, s.type FROM {$members} m JOIN {$spaces} s ON s.id = m.space_id WHERE m.user_id = %d AND m.status = 'active' AND s.status = 'published' ORDER BY s.type, s.title", $user_id ), ARRAY_A );
			$name = $wpdb->get_var( $wpdb->prepare( "SELECT username FROM {$profile} WHERE user_id = %d LIMIT 1", $user_id ) );
			// phpcs:enable
			$items = array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$course  = 'course' === $row['type'];
				$items[] = array(
					'title' => (string) $row['title'],
					'type'  => $course ? 'course' : 'space',
					'url'   => self::portal_url( $site, ( $course ? 'course/' : 'space/' ) . $row['slug'] . ( $course ? '/lessons' : '/home' ) ),
				);
			}
			if ( ! $items && ! is_string( $name ) ) {
				continue;
			}
			$found[] = array(
				'name'    => Rest::site_name( $site ),
				'portal'  => self::portal_url( $site ),
				'profile' => is_string( $name ) && '' !== $name ? self::portal_url( $site, 'u/' . rawurlencode( $name ) . '/' ) : '',
				'items'   => $items,
			);
		}
		return $found;
	}

	/**
	 * Network figures for each sharing site (cached ten minutes).
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return array{sites: list<array<string, mixed>>, built: string}
	 */
	public static function summary( bool $refresh = false ): array {
		$cached = $refresh ? false : get_site_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['sites'], $cached['built'] ) ) {
			return $cached;
		}
		global $wpdb;
		// FluentCommunity keeps its dates in the site's time zone.
		$since = (string) wp_date( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$sites = array();
		foreach ( self::sites( ! is_multisite() ) as $site ) {
			$posts    = self::table( $site, 'posts' );
			$comments = self::table( $site, 'post_comments' );
			$spaces   = self::table( $site, 'spaces' );
			$members  = self::table( $site, 'space_user' );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCommunity's tables, read only.
			$list    = $wpdb->get_results( "SELECT s.id, s.title, s.type, s.privacy, (SELECT COUNT(*) FROM {$members} m WHERE m.space_id = s.id AND m.status = 'active') AS members FROM {$spaces} s WHERE s.status = 'published' ORDER BY s.type, s.title LIMIT 200", ARRAY_A );
			$sites[] = array(
				'id'       => $site,
				'name'     => Rest::site_name( $site ),
				'members'  => (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$members} WHERE status = 'active'" ),
				'posts'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$posts} WHERE status = 'published' AND created_at >= %s", $since ) ),
				'comments' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$comments} WHERE status = 'published' AND created_at >= %s", $since ) ),
				'spaces'   => array_map(
					static fn( array $row ): array => array(
						'id'      => (int) $row['id'],
						'title'   => (string) $row['title'],
						'type'    => 'course' === $row['type'] ? 'course' : 'space',
						'privacy' => (string) $row['privacy'],
						'members' => (int) $row['members'],
					),
					is_array( $list ) ? $list : array()
				),
			);
			// phpcs:enable
		}
		$summary = array(
			'sites' => $sites,
			'built' => Crm::date( gmdate( 'Y-m-d H:i:s' ) ),
		);
		set_site_transient( self::CACHE, $summary, 10 * MINUTE_IN_SECONDS );
		return $summary;
	}

	/**
	 * A member's spaces and courses on every sharing site.
	 *
	 * @param int $user_id Member.
	 * @return list<array{site: string, title: string, type: string, role: string, since: string}>
	 */
	public static function member( int $user_id ): array {
		global $wpdb;
		$found = array();
		foreach ( self::sites( ! is_multisite() ) as $site ) {
			$spaces  = self::table( $site, 'spaces' );
			$members = self::table( $site, 'space_user' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCommunity's tables, read only.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.title, s.type, m.role, m.created_at FROM {$members} m JOIN {$spaces} s ON s.id = m.space_id WHERE m.user_id = %d AND m.status = 'active' ORDER BY s.title", $user_id ), ARRAY_A );
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$found[] = array(
					'site'  => Rest::site_name( $site ),
					'title' => (string) $row['title'],
					'type'  => 'course' === $row['type'] ? 'course' : 'space',
					'role'  => (string) $row['role'],
					'since' => Crm::local_date( (string) $row['created_at'] ),
				);
			}
		}
		return $found;
	}
}
