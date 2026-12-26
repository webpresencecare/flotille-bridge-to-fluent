<?php
/**
 * Community activity read from FluentCommunity's tables (made here with the columns the plugin reads): a member's
 * posts and comments, the network figures, a member's spaces, and portal addresses.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Community;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Community
 */
class CommunityTest extends Bridge_TestCase {

	/**
	 * Creates the tables before the test transactions (a CREATE TABLE inside one would end it), as real tables (the
	 * test library makes temporary ones inside tests, which SHOW TABLES does not list).
	 *
	 * @return void
	 */
	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		global $wpdb;
		$site = get_current_blog_id();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . Community::table( $site, 'posts' ) . " (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED, title VARCHAR(192), slug VARCHAR(192), message LONGTEXT, type VARCHAR(100) DEFAULT 'feed', space_id BIGINT UNSIGNED, status VARCHAR(100) DEFAULT 'published', created_at TIMESTAMP NULL)" );
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . Community::table( $site, 'post_comments' ) . " (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED, post_id BIGINT UNSIGNED, message LONGTEXT, status VARCHAR(100) DEFAULT 'published', created_at TIMESTAMP NULL)" );
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . Community::table( $site, 'spaces' ) . " (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(194), slug VARCHAR(194), type VARCHAR(100), privacy VARCHAR(100) DEFAULT 'public', status VARCHAR(100) DEFAULT 'published')" );
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . Community::table( $site, 'xprofile' ) . ' (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED, username VARCHAR(100))' );
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . Community::table( $site, 'space_user' ) . " (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, space_id BIGINT UNSIGNED, user_id BIGINT UNSIGNED, status VARCHAR(100) DEFAULT 'active', role VARCHAR(100) DEFAULT 'member', created_at TIMESTAMP NULL)" );
		// phpcs:enable
	}

	/**
	 * Drops the tables after the last test.
	 *
	 * @return void
	 */
	public static function tear_down_after_class(): void {
		global $wpdb;
		foreach ( array( 'posts', 'post_comments', 'spaces', 'space_user', 'xprofile' ) as $name ) {
			$wpdb->query( 'DROP TABLE IF EXISTS ' . Community::table( get_current_blog_id(), $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		}
		parent::tear_down_after_class();
	}

	public function tear_down(): void {
		delete_site_transient( Community::CACHE );
		parent::tear_down();
	}

	public function test_activity_summary_and_member(): void {
		global $wpdb;
		$site   = get_current_blog_id();
		$member = $this->user( 'subscriber' );
		$now    = (string) wp_date( 'Y-m-d H:i:s' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Community::table( $site, 'spaces' ),
			array(
				'title' => 'Garden',
				'slug'  => 'garden',
				'type'  => 'community',
			)
		);
		$space = (int) $wpdb->insert_id;
		$wpdb->insert(
			Community::table( $site, 'space_user' ),
			array(
				'space_id'   => $space,
				'user_id'    => $member,
				'created_at' => $now,
			)
		);
		$wpdb->insert(
			Community::table( $site, 'posts' ),
			array(
				'user_id'    => $member,
				'title'      => 'Hello garden',
				'slug'       => 'hello-garden',
				'space_id'   => $space,
				'created_at' => $now,
			)
		);
		$post = (int) $wpdb->insert_id;
		$wpdb->insert(
			Community::table( $site, 'posts' ),
			array(
				'user_id'    => $member,
				'title'      => 'Draft',
				'slug'       => 'draft',
				'status'     => 'draft',
				'created_at' => $now,
			)
		);
		$wpdb->insert(
			Community::table( $site, 'post_comments' ),
			array(
				'user_id'    => $member,
				'post_id'    => $post,
				'message'    => '<p>Nice <b>roses</b></p>',
				'created_at' => $now,
			)
		);
		// phpcs:enable

		$this->assertContains( $site, Community::sites() );
		$items = Community::activity( $site, $member, 10 );
		$this->assertCount( 2, $items, 'The draft is left out.' );
		$this->assertEqualsCanonicalizing( array( 'post', 'comment' ), array_column( $items, 'kind' ) );
		foreach ( $items as $item ) {
			$this->assertStringEndsWith( '/portal/space/garden/post/hello-garden', $item['url'], 'A comment links to its post.' );
		}
		$comment = 'comment' === $items[0]['kind'] ? $items[0] : $items[1];
		$this->assertSame( 'Nice roses', $comment['excerpt'] );

		$section = Community::section( array(), (object) array( 'user_id' => $member ) );
		$this->assertStringContainsString( 'Hello garden', $section['content_html'] );

		// "Date: activity" is its own entry for translators, apart from other texts with the same words.
		add_filter(
			'gettext_with_context_flotille-bridge-to-fluent',
			static function ( $translation, $text, $context ) {
				return '%1$s: %2$s' === $text && 'date and activity' === $context ? '%1$s | %2$s' : $translation;
			},
			10,
			3
		);
		$section = Community::section( array(), (object) array( 'user_id' => $member ) );
		$this->assertStringContainsString( ' | <a href="', $section['content_html'] );

		Settings::update( array( 'community' => array( 'sites' => array( $site ) ) ) );
		$summary = Community::summary( true );
		$this->assertSame( 1, $summary['sites'][0]['members'] );
		$this->assertSame( 1, $summary['sites'][0]['posts'] );
		$this->assertSame( 1, $summary['sites'][0]['comments'] );
		$this->assertSame( 'Garden', $summary['sites'][0]['spaces'][0]['title'] );
		$this->assertSame( 'Garden', Community::member( $member )[0]['title'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCommunity's table, made for this test.
		$wpdb->insert(
			Community::table( $site, 'xprofile' ),
			array(
				'user_id'  => $member,
				'username' => 'rose',
			)
		);
		$sites = Community::memberships( $member );
		$this->assertStringEndsWith( '/portal/u/rose/', $sites[0]['profile'] );
		$this->assertStringEndsWith( '/portal/space/garden/home', $sites[0]['items'][0]['url'] );
		$html = \Flotille\Bridge_To_Fluent\Account::community_html( $member );
		$this->assertStringContainsString( 'Your community profile', $html );
		$this->assertStringContainsString( 'Garden', $html );
	}

	public function test_private_and_secret_spaces_never_show_on_contacts(): void {
		global $wpdb;
		$site   = get_current_blog_id();
		$member = $this->user( 'subscriber' );
		$now    = (string) wp_date( 'Y-m-d H:i:s' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- FluentCommunity's tables, made for this test.
		foreach ( array( 'private', 'secret' ) as $privacy ) {
			$wpdb->insert(
				Community::table( $site, 'spaces' ),
				array(
					'title'   => 'Board ' . $privacy,
					'slug'    => 'board-' . $privacy,
					'type'    => 'community',
					'privacy' => $privacy,
				)
			);
			$space = (int) $wpdb->insert_id;
			$wpdb->insert(
				Community::table( $site, 'posts' ),
				array(
					'user_id'    => $member,
					'title'      => 'Minutes ' . $privacy,
					'slug'       => 'minutes-' . $privacy,
					'space_id'   => $space,
					'created_at' => $now,
				)
			);
			$wpdb->insert(
				Community::table( $site, 'post_comments' ),
				array(
					'user_id'    => $member,
					'post_id'    => (int) $wpdb->insert_id,
					'message'    => 'Comment ' . $privacy,
					'created_at' => $now,
				)
			);
		}
		$wpdb->insert(
			Community::table( $site, 'posts' ),
			array(
				'user_id'    => $member,
				'title'      => 'Outside any space',
				'slug'       => 'outside',
				'created_at' => $now,
			)
		);
		// phpcs:enable
		$items = Community::activity( $site, $member, 10 );
		$this->assertSame( array( 'Outside any space' ), array_column( $items, 'title' ) );
	}

	public function test_post_addresses(): void {
		$site = get_current_blog_id();
		$home = trailingslashit( is_multisite() ? get_home_url( $site ) : home_url() );
		$this->assertSame( $home . 'portal/post/hi', Community::post_url( $site, 'hi', '', 'feed' ) );
		$this->assertSame( $home . 'portal/course/web/lessons/one/view', Community::post_url( $site, 'one', 'web', 'course_lesson' ) );
		$this->assertSame( '', Community::post_url( $site, '', 'web', 'feed' ) );
	}
}
