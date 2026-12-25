<?php
/**
 * Subsite contacts and the main CRM (networks only).
 *
 * - Subsite to CRM site: when a contact is added or changed in a subsite's FluentCRM, the same contact is added or
 *   updated in the FluentCRM of the CRM site (Settings::crm_site(), the main site unless chosen), tagged with its site
 *   ("Site: <name>", slug `site-<id>`) and added to the chosen lists. Its status there follows the "Status on the CRM
 *   site" setting: the subsite's status, or "overview only" (transactional, never in marketing emails) unless the
 *   contact has one of the consent tags or lists on its subsite. FluentCRM's rules apply on top: an unsubscribe
 *   (bounce, complaint, spam) is always copied, a subscribed contact is never downgraded, a suppressed one never
 *   subscribed again.
 * - CRM site to subsites: when a contact of the CRM site becomes unsubscribed, bounced, complained or spammed there,
 *   the contact with that email on every other site with FluentCRM gets the same status. Nobody is ever subscribed on
 *   a subsite from the CRM site.
 * - Deletions (setting, off by default): a contact deleted on a subsite is deleted on the CRM site only when the
 *   contact there carries that subsite's tag and no other site's (with another site's tag, only that subsite's tag is
 *   removed; without that subsite's tag, nothing changes: the contact was never copied from that subsite); a contact
 *   deleted on the CRM site is deleted on every other site that has it. A contact added or changed on the CRM site
 *   itself (its fields, tags, lists or status) gets the CRM site's tag, which keeps it. FluentCRM does not report
 *   everything that happens to a contact, so the tag is not a promise: a contact on the CRM site with one subsite's
 *   tag and no other site tag is deleted with that subsite's contact (README). With this setting, WordPress's Erase
 *   Personal Data deletes the person's contact on every site.
 *
 * No webhook and no secret: on one network the plugin writes to the other sites directly (FluentCRM follows
 * switch_to_blog()). While it writes, its own hooks are ignored, so nothing travels back and forth.
 *
 * Contacts that already exist are copied with "Copy existing contacts" (settings screen), one page at a time.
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
 * Copies contacts, their statuses and their deletions.
 *
 * @phpstan-import-type Contact from Contact_Store
 */
final class Contacts {

	/** Contacts per page when copying existing ones. */
	public const PAGE = 100;

	/** Statuses that stop all marketing email (FluentCRM's "strict" statuses). */
	public const SUPPRESSED = array( 'unsubscribed', 'bounced', 'complained', 'spammed' );

	/** Eraser ID (Tools, Erase Personal Data). */
	public const ERASER = 'flotille-bridge-to-fluent-contacts';

	/**
	 * True while writing to another site, so the contact actions it causes there are not copied again.
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * The contacts of FluentCRM (a stand-in in the tests).
	 *
	 * @var Contact_Store|null
	 */
	private static ?Contact_Store $store = null;

	/**
	 * Whether FluentCRM runs on a site, per site, for this request.
	 *
	 * @var array<int, bool>
	 */
	private static array $crm = array();

	/**
	 * Hooks (when the Contacts part is on, on a network).
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'fluent_crm/contact_created', array( __CLASS__, 'changed' ), 30, 1 );
		add_action( 'fluent_crm/contact_updated', array( __CLASS__, 'changed' ), 30, 1 );
		// Tags and lists added to a contact fire only these (no "updated"): a consent tag must still be copied.
		add_action( 'fluent_crm/contact_added_to_tags', array( __CLASS__, 'changed' ), 30, 1 );
		add_action( 'fluent_crm/contact_added_to_lists', array( __CLASS__, 'changed' ), 30, 1 );
		add_action( 'fluent_crm/subscriber_status_changed', array( __CLASS__, 'status_changed' ), 30, 3 );
		add_action( 'fluentcrm_before_subscribers_deleted', array( __CLASS__, 'deleting' ), 30, 1 );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Replaces the FluentCRM store (tests); null puts FluentCRM's back.
	 *
	 * @param Contact_Store|null $store Store.
	 * @return void
	 */
	public static function use_store( ?Contact_Store $store ): void {
		self::$store = $store;
		self::$crm   = array();
	}

	/**
	 * The store.
	 *
	 * @return Contact_Store
	 */
	private static function store(): Contact_Store {
		if ( null === self::$store ) {
			self::$store = new Contact_Store();
		}
		return self::$store;
	}

	/**
	 * A contact was added or changed: a subsite's is copied to the CRM site; one added or changed on the CRM site itself
	 * gets the CRM site's tag, which keeps it when a subsite deletes theirs.
	 *
	 * @param mixed $contact Contact.
	 * @return void
	 */
	public static function changed( $contact ): void {
		if ( self::$writing ) {
			return;
		}
		if ( get_current_blog_id() === Settings::crm_site() ) {
			self::mark_own( $contact );
			return;
		}
		self::copy( $contact, get_current_blog_id() );
	}

	/**
	 * Gives a contact of the CRM site that site's tag (once).
	 *
	 * @param mixed $contact Contact of the CRM site.
	 * @return bool Whether the tag was added.
	 */
	private static function mark_own( $contact ): bool {
		$email = Points_Community::prop( $contact, 'email', '' );
		$crm   = Settings::crm_site();
		if ( ! is_string( $email ) || ! is_email( $email ) ) {
			return false;
		}
		return (bool) self::on_site(
			$crm,
			static function () use ( $email, $crm ): bool {
				$own = self::store()->find( $email );
				if ( null === $own || in_array( 'site-' . $crm, $own['tags'], true ) ) {
					return false;
				}
				return self::store()->save( array( 'email' => $email ), array( self::site_tag( $crm ) ), array() );
			}
		);
	}

	/**
	 * The tag naming a site.
	 *
	 * @param int $site Site.
	 * @return array{title: string, slug: string}
	 */
	private static function site_tag( int $site ): array {
		return array(
			/* translators: %s: a site's name. */
			'title' => sprintf( __( 'Site: %s', 'flotille-bridge-to-fluent' ), Rest::site_name( $site ) ),
			'slug'  => 'site-' . $site,
		);
	}

	/**
	 * A contact's status changed: on a subsite it is copied to the CRM site; on the CRM site the contact gets the CRM
	 * site's tag (FluentCRM reports a change of status alone, from the contact list, the profile or a confirmed
	 * double opt-in, through this action only, not as an update), and an unsubscribe, bounce, complaint or spam report
	 * reaches every other site that has the contact.
	 *
	 * @param mixed  $contact    Contact.
	 * @param string $old_status Status before.
	 * @param string $new_status Status now.
	 * @return void
	 */
	public static function status_changed( $contact, $old_status = '', $new_status = '' ): void {
		unset( $old_status );
		if ( self::$writing ) {
			return;
		}
		if ( get_current_blog_id() !== Settings::crm_site() ) {
			self::copy( $contact, get_current_blog_id() );
			return;
		}
		self::mark_own( $contact );
		$email  = Points_Community::prop( $contact, 'email', '' );
		$status = is_string( $new_status ) && '' !== $new_status ? $new_status : Points_Community::prop( $contact, 'status', '' );
		if ( is_string( $email ) && is_string( $status ) ) {
			self::spread_status( $email, $status );
		}
	}

	/**
	 * Gives a suppressed status of the CRM site to the contact with that email on every other site.
	 *
	 * @param string $email  Email address.
	 * @param string $status Status on the CRM site.
	 * @return int Sites changed.
	 */
	public static function spread_status( string $email, string $status ): int {
		if ( ! is_email( $email ) || ! in_array( $status, self::SUPPRESSED, true ) ) {
			return 0;
		}
		$changed = 0;
		foreach ( self::sites_except( Settings::crm_site() ) as $site ) {
			if ( self::on_site( $site, static fn () => self::store()->set_status( $email, $status ) ) ) {
				++$changed;
			}
		}
		return $changed;
	}

	/**
	 * FluentCRM is about to delete contacts on the current site: their deletion reaches the other sites (when the
	 * Deletions setting is on).
	 *
	 * @param mixed $ids Contact IDs.
	 * @return void
	 */
	public static function deleting( $ids ): void {
		if ( self::$writing || ! Settings::all()['contacts']['deletions'] ) {
			return;
		}
		$ids    = array_values( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array( $ids ) ) ) );
		$emails = self::store()->emails( $ids );
		$here   = get_current_blog_id();
		$crm    = Settings::crm_site();
		$sites  = $emails && $crm === $here ? self::sites_except( $here ) : array();
		foreach ( $emails as $email ) {
			if ( $crm === $here ) {
				foreach ( $sites as $site ) {
					self::on_site( $site, static fn () => self::store()->delete( $email ) );
				}
			} else {
				self::on_site( $crm, static fn () => self::remove_copy( $email, $here ) );
			}
		}
	}

	/**
	 * On the CRM site: a subsite deleted its contact. The contact there is touched only when it carries that subsite's
	 * tag (it was copied from that subsite): it is deleted unless another site's tag remains on it, and then only that
	 * subsite's tag is removed. A contact without that subsite's tag is left alone: it is the CRM site's own (for
	 * example from before the plugin) or another subsite's, with the same address by coincidence.
	 *
	 * @param string $email Email address.
	 * @param int    $from  The subsite.
	 * @return bool Whether something changed.
	 */
	private static function remove_copy( string $email, int $from ): bool {
		$copy = self::store()->available() ? self::store()->find( $email ) : null;
		$mine = 'site-' . $from;
		if ( null === $copy || ! in_array( $mine, $copy['tags'], true ) ) {
			return false;
		}
		$others = array_filter( $copy['tags'], static fn ( string $slug ): bool => $mine !== $slug && 1 === preg_match( '/^site-\d+$/', $slug ) );
		if ( $others ) {
			return self::store()->untag( $email, $mine );
		}
		return self::store()->delete( $email );
	}

	/**
	 * Whether FluentCRM runs on a site.
	 *
	 * @param int $site_id Site.
	 * @return bool
	 */
	public static function crm_on( int $site_id ): bool {
		self::$crm[ $site_id ] ??= (bool) self::on_site( $site_id, static fn () => self::store()->available(), false );
		return self::$crm[ $site_id ];
	}

	/**
	 * The status a subsite's contact gets on the CRM site. FluentCRM then keeps a subscribed contact subscribed and a
	 * suppressed one suppressed (the write is never forced).
	 *
	 * @param string   $status Status on the subsite.
	 * @param string[] $slugs  Slugs of its tags and lists on the subsite.
	 * @return string|null Null: no status to give.
	 */
	public static function crm_status( string $status, array $slugs ): ?string {
		if ( in_array( $status, self::SUPPRESSED, true ) ) {
			return $status;
		}
		$contacts = Settings::all()['contacts'];
		if ( 'overview' === $contacts['status'] && ! array_intersect( $contacts['consent'], $slugs ) ) {
			return 'transactional';
		}
		return '' !== $status ? $status : null;
	}

	/**
	 * Copies one contact to the CRM site.
	 *
	 * @param mixed $contact Contact of the site $from.
	 * @param int   $from    Its site.
	 * @return bool Whether it was written.
	 */
	public static function copy( $contact, int $from ): bool {
		$email  = Points_Community::prop( $contact, 'email', '' );
		$target = Settings::crm_site();
		if ( ! is_string( $email ) || ! is_email( $email ) || $from === $target || ! self::crm_on( $target ) ) {
			return false;
		}
		$data = array( 'email' => $email );
		foreach ( array( 'first_name', 'last_name', 'phone', 'country', 'city' ) as $field ) {
			$value = Points_Community::prop( $contact, $field, '' );
			if ( is_string( $value ) && '' !== $value ) {
				$data[ $field ] = $value;
			}
		}
		$source = self::on_site( $from, static fn () => self::store()->available() ? self::store()->find( $email ) : null, null );
		$status = is_array( $source ) ? $source['status'] : Points_Community::prop( $contact, 'status', '' );
		$slugs  = is_array( $source ) ? array_values( array_map( 'strval', array_merge( $source['tags'], $source['lists'] ) ) ) : array();
		$tags   = array( self::site_tag( $from ) );
		$lists  = array();
		foreach ( Settings::all()['contacts']['lists'] as $slug ) {
			$lists[] = array(
				'title' => $slug,
				'slug'  => $slug,
			);
		}
		return (bool) self::on_site(
			$target,
			static function () use ( $data, $status, $slugs, $tags, $lists, $email, $target ): bool {
				$existing = self::store()->find( $email );
				$next     = self::crm_status( is_string( $status ) ? $status : '', $slugs );
				if ( null !== $next ) {
					$data['status'] = $next;
				}
				if ( null !== $existing && ! preg_grep( '/^site-\d+$/', $existing['tags'] ) ) {
					// The CRM site's own contact before any copy: its own tag keeps it when a subsite deletes theirs.
					$tags[] = self::site_tag( $target );
				}
				return self::store()->save( $data, $tags, $lists );
			},
			false
		);
	}

	/**
	 * Copies one page of a subsite's existing contacts.
	 *
	 * @param int $site_id Subsite.
	 * @param int $page    Page, from 1.
	 * @return array{copied: int, total: int, done: bool}|WP_Error
	 */
	public static function copy_page( int $site_id, int $page ) {
		if ( ! is_multisite() || ! Settings::part( 'contacts' ) ) {
			return new WP_Error( 'flotille_bridge_to_fluent_contacts_off', __( 'Copying contacts is switched off.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) );
		}
		if ( Settings::crm_site() === $site_id || ! get_site( $site_id ) || ! self::crm_on( $site_id ) || ! self::crm_on( Settings::crm_site() ) ) {
			return new WP_Error( 'flotille_bridge_to_fluent_no_crm', __( 'FluentCRM does not run on this site or on the CRM site.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) );
		}
		global $wpdb;
		$table = $wpdb->get_blog_prefix( $site_id ) . 'fc_subscribers';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCRM's table of that site, read only.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT email, first_name, last_name, status, phone, country, city FROM {$table} ORDER BY id ASC LIMIT %d OFFSET %d", self::PAGE, ( max( 1, $page ) - 1 ) * self::PAGE ) );
		// phpcs:enable
		$copied = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( self::copy( $row, $site_id ) ) {
				++$copied;
			}
		}
		return array(
			'copied' => $copied,
			'total'  => $total,
			'done'   => $page * self::PAGE >= $total,
		);
	}

	/**
	 * Registers the eraser (only while deletions travel between sites).
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ): array {
		$erasers = (array) $erasers;
		if ( Settings::all()['contacts']['deletions'] ) {
			$erasers[ self::ERASER ] = array(
				'eraser_friendly_name' => __( 'FluentCRM contacts of the network', 'flotille-bridge-to-fluent' ),
				'callback'             => array( __CLASS__, 'erase' ),
			);
		}
		return $erasers;
	}

	/**
	 * Eraser: deletes the person's FluentCRM contact on the CRM site and on every other site with FluentCRM, through
	 * FluentCRM (each site once: the deletions it causes are not passed on again).
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$email   = (string) $email;
		$removed = false;
		if ( is_email( $email ) ) {
			$crm = Settings::crm_site();
			foreach ( array_merge( array( $crm ), self::sites_except( $crm ) ) as $site ) {
				$removed = (bool) self::on_site( $site, static fn () => self::store()->available() && self::store()->delete( $email ) ) || $removed;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Every other site of the network with FluentCRM.
	 *
	 * @param int $except The site left out.
	 * @return list<int>
	 */
	private static function sites_except( int $except ): array {
		$ids = get_sites(
			array(
				'fields'   => 'ids',
				'number'   => 0,
				'deleted'  => 0,
				'archived' => 0,
				'spam'     => 0,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			if ( (int) $id !== $except && self::crm_on( (int) $id ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Runs a task on a site while marked as writing, so the contact hooks it causes there are ignored.
	 *
	 * @param int      $site     Site.
	 * @param callable $task     Task.
	 * @param mixed    $fallback Result when the task fails.
	 * @return mixed
	 */
	private static function on_site( int $site, callable $task, $fallback = false ) {
		$was           = self::$writing;
		self::$writing = true;
		$switched      = get_current_blog_id() !== $site;
		if ( $switched ) {
			switch_to_blog( $site );
		}
		try {
			$result = $task();
		} catch ( \Throwable $error ) {
			unset( $error );
			$result = $fallback;
		} finally {
			if ( $switched ) {
				restore_current_blog();
			}
			self::$writing = $was;
		}
		return $result;
	}
}
