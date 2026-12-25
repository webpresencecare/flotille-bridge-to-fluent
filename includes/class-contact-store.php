<?php
/**
 * FluentCRM's contacts of the current site, as Contacts needs them: find one by email, save one (FluentCRM's own
 * createOrUpdate, so its rules and hooks apply), change a status, remove a tag, delete one (FluentCRM's own
 * deleteContacts, so its hooks run). Callers switch to the site first.
 *
 * The tests replace it with a stand-in (Contacts::use_store()), as FluentCRM is not loaded there.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCRM's contacts on the current site.
 *
 * @phpstan-type Contact array{id: int, email: string, status: string, tags: list<string>, lists: list<string>}
 * @phpstan-type Term array{title: string, slug: string}
 */
class Contact_Store {

	private const SUBSCRIBER = '\FluentCrm\App\Models\Subscriber';
	private const TAG        = '\FluentCrm\App\Models\Tag';
	private const LISTS      = '\FluentCrm\App\Models\Lists';
	private const HELPER     = '\FluentCrm\App\Services\Helper';

	/**
	 * Whether FluentCRM runs on the current site (its contacts table is there and the plugin is loaded).
	 *
	 * @return bool
	 */
	public function available(): bool {
		global $wpdb;
		if ( ! function_exists( 'FluentCrmApi' ) || ! class_exists( self::SUBSCRIBER ) ) {
			return false;
		}
		$table = $wpdb->prefix . 'fc_subscribers';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a table check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * A contact by email, with the slugs of its tags and lists, or null.
	 *
	 * @param string $email Email address.
	 * @return array<string, mixed>|null
	 * @phpstan-return Contact|null
	 */
	public function find( string $email ): ?array {
		$model = self::SUBSCRIBER;
		$row   = $model::where( 'email', $email )->first();
		if ( ! $row ) {
			return null;
		}
		return array(
			'id'     => (int) $row->id,
			'email'  => (string) $row->email,
			'status' => (string) $row->status,
			'tags'   => self::slugs( $row->tags ),
			'lists'  => self::slugs( $row->lists ),
		);
	}

	/**
	 * The email addresses of contacts by ID.
	 *
	 * @param int[] $ids Contact IDs.
	 * @return list<string>
	 */
	public function emails( array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		$model  = self::SUBSCRIBER;
		$emails = array();
		foreach ( $model::whereIn( 'id', $ids )->get() as $row ) {
			$emails[] = (string) $row->email;
		}
		return $emails;
	}

	/**
	 * Adds or updates a contact through FluentCRM (never forced: a suppressed contact stays suppressed), with tags and
	 * lists made when missing (found by slug).
	 *
	 * @param array<string, string> $data  Email, status and other fields.
	 * @param list<array>           $tags  Tags to add.
	 * @param list<array>           $lists Lists to add.
	 * @phpstan-param list<Term> $tags
	 * @phpstan-param list<Term> $lists
	 * @return bool
	 */
	public function save( array $data, array $tags, array $lists ): bool {
		$data['tags']  = self::ids( self::TAG, 'tags', $tags );
		$data['lists'] = self::ids( self::LISTS, 'lists', $lists );
		return (bool) FluentCrmApi( 'contacts' )->createOrUpdate( $data );
	}

	/**
	 * Changes an existing contact's status (FluentCRM's hooks run). Nothing for an unknown email.
	 *
	 * @param string $email  Email address.
	 * @param string $status New status.
	 * @return bool Whether the status changed.
	 */
	public function set_status( string $email, string $status ): bool {
		$model = self::SUBSCRIBER;
		$row   = $model::where( 'email', $email )->first();
		if ( ! $row || $status === (string) $row->status ) {
			return false;
		}
		$row->updateStatus( $status );
		return true;
	}

	/**
	 * Removes a tag (by slug) from a contact.
	 *
	 * @param string $email Email address.
	 * @param string $slug  Tag slug.
	 * @return bool
	 */
	public function untag( string $email, string $slug ): bool {
		$model = self::SUBSCRIBER;
		$tag   = self::TAG;
		$row   = $model::where( 'email', $email )->first();
		$term  = $tag::where( 'slug', $slug )->first();
		if ( ! $row || ! $term ) {
			return false;
		}
		$row->detachTags( array( (int) $term->id ) );
		return true;
	}

	/**
	 * Deletes a contact through FluentCRM (its deletion hooks run).
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public function delete( string $email ): bool {
		$model  = self::SUBSCRIBER;
		$helper = self::HELPER;
		$row    = $model::where( 'email', $email )->first();
		if ( ! $row ) {
			return false;
		}
		return (bool) $helper::deleteContacts( array( (int) $row->id ) );
	}

	/**
	 * The slugs of a collection of tags or lists.
	 *
	 * @param mixed $terms Collection.
	 * @return list<string>
	 */
	private static function slugs( $terms ): array {
		$slugs = array();
		foreach ( is_iterable( $terms ) ? $terms : array() as $term ) {
			$slugs[] = (string) $term->slug;
		}
		return $slugs;
	}

	/**
	 * The IDs of tags or lists by slug, made when missing (an existing one keeps its title).
	 *
	 * @param string      $model Model class.
	 * @param string      $api   FluentCRM API part (tags or lists).
	 * @param list<array> $terms Terms.
	 * @phpstan-param list<Term> $terms
	 * @return list<int>
	 */
	private static function ids( string $model, string $api, array $terms ): array {
		$ids = array();
		foreach ( $terms as $term ) {
			$found = $model::where( 'slug', $term['slug'] )->first();
			if ( ! $found ) {
				$made  = FluentCrmApi( $api )->importBulk( array( $term ) );
				$found = is_array( $made ) && $made ? reset( $made ) : null;
			}
			if ( $found ) {
				$ids[] = (int) $found->id;
			}
		}
		return array_values( array_filter( $ids ) );
	}
}
