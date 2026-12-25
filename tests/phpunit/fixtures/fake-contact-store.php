<?php
/**
 * A stand-in for FluentCRM's contacts (FluentCRM is not loaded in the tests): contacts kept in memory per site, with
 * FluentCRM's rules for a write that is not forced (a suppressed status is always taken; a subscribed contact is never
 * downgraded; a suppressed one is never subscribed again) and its hooks as FluentCRM fires them (created; updated only
 * when a field changed; added to tags or lists; status changed; before contacts are deleted), so the plugin's own hooks
 * run as they would.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Contact_Store;
use Flotille\Bridge_To_Fluent\Contacts;

/**
 * Contacts in memory.
 */
class Fake_Contact_Store extends Contact_Store {

	/**
	 * Contacts per site: email => contact.
	 *
	 * @var array<int, array<string, array{id: int, email: string, status: string, tags: list<string>, lists: list<string>, first_name?: string}>>
	 */
	public array $sites = array();

	/**
	 * Sites with FluentCRM.
	 *
	 * @var list<int>
	 */
	public array $crm = array();

	/**
	 * Calls made, for the tests: [ site, method, email ].
	 *
	 * @var list<array{0: int, 1: string, 2: string}>
	 */
	public array $calls = array();

	/** Next contact ID. */
	private int $next = 1;

	/**
	 * Adds a contact directly (as a sign-up on that site would), firing the created hook.
	 *
	 * @param int          $site   Site.
	 * @param string       $email  Email.
	 * @param string       $status Status.
	 * @param list<string> $tags   Tag slugs.
	 * @param list<string> $lists  List slugs.
	 * @return void
	 */
	public function add( int $site, string $email, string $status, array $tags = array(), array $lists = array() ): void {
		switch_to_blog( $site );
		$this->sites[ $site ][ $email ] = array(
			'id'     => $this->next++,
			'email'  => $email,
			'status' => $status,
			'tags'   => $tags,
			'lists'  => $lists,
		);
		do_action( 'fluent_crm/contact_created', (object) $this->sites[ $site ][ $email ] );
		restore_current_blog();
	}

	/**
	 * A contact on a site, or null.
	 *
	 * @param int    $site  Site.
	 * @param string $email Email.
	 * @return array<string, mixed>|null
	 */
	public function on( int $site, string $email ): ?array {
		return $this->sites[ $site ][ $email ] ?? null;
	}

	/**
	 * Adds tags to an existing contact on a site, as FluentCRM's attachTags does (only "added to tags" fires).
	 *
	 * @param int          $site  Site.
	 * @param string       $email Email.
	 * @param list<string> $slugs Tag slugs.
	 * @return void
	 */
	public function tag( int $site, string $email, array $slugs ): void {
		switch_to_blog( $site );
		$this->sites[ $site ][ $email ]['tags'] = array_values( array_unique( array_merge( $this->sites[ $site ][ $email ]['tags'], $slugs ) ) );
		do_action( 'fluent_crm/contact_added_to_tags', (object) $this->sites[ $site ][ $email ], $slugs );
		restore_current_blog();
	}

	public function available(): bool {
		return in_array( get_current_blog_id(), $this->crm, true );
	}

	public function find( string $email ): ?array {
		$found = $this->sites[ get_current_blog_id() ][ $email ] ?? null;
		if ( null === $found ) {
			return null;
		}
		return array(
			'id'     => $found['id'],
			'email'  => $found['email'],
			'status' => $found['status'],
			'tags'   => $found['tags'],
			'lists'  => $found['lists'],
		);
	}

	public function emails( array $ids ): array {
		$emails = array();
		foreach ( $this->sites[ get_current_blog_id() ] ?? array() as $contact ) {
			if ( in_array( $contact['id'], $ids, true ) ) {
				$emails[] = $contact['email'];
			}
		}
		return $emails;
	}

	public function save( array $data, array $tags, array $lists ): bool {
		$site  = get_current_blog_id();
		$email = $data['email'];
		$this->calls[] = array( $site, 'save', $email );
		$exist = $this->sites[ $site ][ $email ] ?? null;
		$old   = $exist['status'] ?? '';
		$next  = $data['status'] ?? null;
		if ( null !== $next && null !== $exist && ! in_array( $next, Contacts::SUPPRESSED, true ) && in_array( $exist['status'], array_merge( Contacts::SUPPRESSED, array( 'subscribed' ) ), true ) ) {
			$next = null;
		}
		$contact = $exist ?? array(
			'id'     => $this->next++,
			'email'  => $email,
			'status' => 'pending',
			'tags'   => array(),
			'lists'  => array(),
		);
		if ( null !== $next ) {
			$contact['status'] = $next;
		}
		foreach ( array( 'first_name', 'last_name', 'phone', 'country', 'city' ) as $field ) {
			if ( isset( $data[ $field ] ) ) {
				$contact[ $field ] = $data[ $field ];
			}
		}
		$dirty                          = null !== $exist && $contact !== $exist;
		$new_tags                       = array_values( array_diff( array_column( $tags, 'slug' ), $contact['tags'] ) );
		$new_lists                      = array_values( array_diff( array_column( $lists, 'slug' ), $contact['lists'] ) );
		$contact['tags']                = array_merge( $contact['tags'], $new_tags );
		$contact['lists']               = array_merge( $contact['lists'], $new_lists );
		$this->sites[ $site ][ $email ] = $contact;
		if ( null === $exist ) {
			do_action( 'fluent_crm/contact_created', (object) $contact );
		} elseif ( $dirty ) {
			do_action( 'fluent_crm/contact_updated', (object) $contact );
		}
		if ( null !== $exist && $new_lists ) {
			do_action( 'fluent_crm/contact_added_to_lists', (object) $contact, $new_lists );
		}
		if ( null !== $exist && $new_tags ) {
			do_action( 'fluent_crm/contact_added_to_tags', (object) $contact, $new_tags );
		}
		if ( null !== $exist && $old !== $contact['status'] ) {
			do_action( 'fluent_crm/subscriber_status_changed', (object) $contact, $old, $contact['status'] );
		}
		return true;
	}

	public function set_status( string $email, string $status ): bool {
		$site = get_current_blog_id();
		if ( ! isset( $this->sites[ $site ][ $email ] ) || $status === $this->sites[ $site ][ $email ]['status'] ) {
			return false;
		}
		$this->calls[]                            = array( $site, 'set_status', $email );
		$old                                      = $this->sites[ $site ][ $email ]['status'];
		$this->sites[ $site ][ $email ]['status'] = $status;
		do_action( 'fluent_crm/subscriber_status_changed', (object) $this->sites[ $site ][ $email ], $old, $status );
		return true;
	}

	public function untag( string $email, string $slug ): bool {
		$site = get_current_blog_id();
		if ( ! isset( $this->sites[ $site ][ $email ] ) ) {
			return false;
		}
		$this->calls[]                          = array( $site, 'untag', $email );
		$this->sites[ $site ][ $email ]['tags'] = array_values( array_diff( $this->sites[ $site ][ $email ]['tags'], array( $slug ) ) );
		return true;
	}

	public function delete( string $email ): bool {
		$site = get_current_blog_id();
		if ( ! isset( $this->sites[ $site ][ $email ] ) ) {
			return false;
		}
		$this->calls[] = array( $site, 'delete', $email );
		do_action( 'fluentcrm_before_subscribers_deleted', array( $this->sites[ $site ][ $email ]['id'] ) );
		unset( $this->sites[ $site ][ $email ] );
		return true;
	}
}
