<?php
/**
 * Subsite contacts and the CRM site: copies, statuses both ways, deletions both ways, consent and lists. FluentCRM is
 * replaced by a stand-in with its rules and hooks (fixtures/fake-contact-store.php); the real FluentCRM is checked by
 * hand on a network (README, Development).
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Contacts;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Contacts
 * @covers \Flotille\Bridge_To_Fluent\Settings
 */
class ContactsTest extends Bridge_TestCase {

	/**
	 * FluentCRM's stand-in.
	 *
	 * @var Fake_Contact_Store
	 */
	private Fake_Contact_Store $store;

	/**
	 * The CRM site (the main site).
	 *
	 * @var int
	 */
	private int $crm;

	/**
	 * A French subsite.
	 *
	 * @var int
	 */
	private int $fr;

	/**
	 * A Spanish subsite.
	 *
	 * @var int
	 */
	private int $es;

	public function set_up(): void {
		parent::set_up();
		if ( ! is_multisite() ) {
			return;
		}
		require_once __DIR__ . '/fixtures/fake-contact-store.php';
		$this->crm        = (int) get_main_site_id();
		$this->fr         = self::factory()->blog->create( array( 'title' => 'Français' ) );
		$this->es         = self::factory()->blog->create( array( 'title' => 'Español' ) );
		$this->store      = new Fake_Contact_Store();
		$this->store->crm = array( $this->crm, $this->fr, $this->es );
		Contacts::use_store( $this->store );
	}

	public function tear_down(): void {
		Contacts::use_store( null );
		parent::tear_down();
	}

	/**
	 * Contacts on, with the given contacts settings; hooks as on a network with the part switched on.
	 *
	 * @param array<string, mixed> $contacts Contacts settings.
	 * @return void
	 */
	private function contacts_on( array $contacts = array() ): void {
		Settings::update(
			array(
				'parts'    => array( 'contacts' => true ),
				'contacts' => $contacts,
			)
		);
		Contacts::init();
	}

	private function networks_only(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Networks only.' );
		}
	}

	public function test_nothing_is_copied_without_fluentcrm_or_from_the_crm_site(): void {
		$this->networks_only();
		$contact = (object) array(
			'email'  => 'someone@example.com',
			'status' => 'subscribed',
		);
		$this->assertFalse( Contacts::copy( $contact, $this->crm ), 'From the CRM site to itself.' );
		$this->store->crm = array( $this->fr );
		$this->assertFalse( Contacts::copy( $contact, $this->fr ), 'FluentCRM is not on the CRM site.' );
		$this->assertFalse( Contacts::copy( (object) array( 'email' => 'not an email' ), $this->fr ) );
		Contacts::use_store( null );
		$this->assertFalse( Contacts::crm_on( $this->crm ), 'The real FluentCRM is not loaded in the tests.' );
	}

	public function test_copying_existing_contacts_needs_the_part_and_fluentcrm(): void {
		$this->networks_only();
		Contacts::use_store( null );
		$this->assertSame( 'flotille_bridge_to_fluent_contacts_off', Contacts::copy_page( $this->fr, 1 )->get_error_code() );
		Settings::update( array( 'parts' => array( 'contacts' => true ) ) );
		$this->assertSame( 'flotille_bridge_to_fluent_no_crm', Contacts::copy_page( $this->fr, 1 )->get_error_code() );
		$this->assertSame( 'flotille_bridge_to_fluent_no_crm', Contacts::copy_page( $this->crm, 1 )->get_error_code(), 'Not the CRM site itself.' );
	}

	public function test_the_contact_settings_are_checked(): void {
		$saved = Settings::update(
			array(
				'contacts' => array(
					'status'  => 'nonsense',
					'consent' => 'Global News, global-news, <b>x</b>',
					'lists'   => array( 'Language', '', array( 'no' ) ),
				),
			)
		)['contacts'];
		$this->assertSame( 'same', $saved['status'] );
		$this->assertSame( array( 'global-news', 'x' ), $saved['consent'] );
		$this->assertSame( array( 'language' ), $saved['lists'] );
		$this->assertFalse( $saved['deletions'], 'Deletions stay on their site until switched on (0.1.0 settings have no such key).' );
		$this->assertSame( 'overview', Settings::update( array( 'contacts' => array( 'status' => 'overview' ) ) )['contacts']['status'] );
	}

	public function test_a_subsite_contact_reaches_the_crm_site_with_its_tag_and_lists(): void {
		$this->networks_only();
		$this->contacts_on( array( 'lists' => array( 'language' ) ) );
		$this->store->add( $this->fr, 'ana@example.com', 'subscribed' );
		$copy = $this->store->on( $this->crm, 'ana@example.com' );
		$this->assertSame( 'subscribed', $copy['status'], 'Same status as on the subsite by default.' );
		$this->assertSame( array( 'site-' . $this->fr ), $copy['tags'] );
		$this->assertSame( array( 'language' ), $copy['lists'] );
	}

	public function test_overview_only_without_consent_is_transactional(): void {
		$this->networks_only();
		$this->contacts_on(
			array(
				'status'  => 'overview',
				'consent' => array( 'global-news' ),
			)
		);
		$this->store->add( $this->fr, 'no-consent@example.com', 'subscribed', array( 'newsletter' ), array( 'french' ) );
		$this->assertSame( 'transactional', $this->store->on( $this->crm, 'no-consent@example.com' )['status'] );
		$this->store->add( $this->es, 'pending@example.com', 'pending' );
		$this->assertSame( 'transactional', $this->store->on( $this->crm, 'pending@example.com' )['status'] );
	}

	public function test_overview_only_with_a_consent_tag_or_list_keeps_the_status(): void {
		$this->networks_only();
		$this->contacts_on(
			array(
				'status'  => 'overview',
				'consent' => array( 'global-news' ),
			)
		);
		$this->store->add( $this->fr, 'tag@example.com', 'subscribed', array( 'global-news' ) );
		$this->store->add( $this->es, 'list@example.com', 'subscribed', array(), array( 'global-news' ) );
		$this->assertSame( 'subscribed', $this->store->on( $this->crm, 'tag@example.com' )['status'] );
		$this->assertSame( 'subscribed', $this->store->on( $this->crm, 'list@example.com' )['status'] );
	}

	public function test_a_subscribed_crm_contact_is_never_downgraded_and_a_suppressed_one_never_subscribed(): void {
		$this->networks_only();
		$this->contacts_on( array( 'status' => 'overview' ) );
		$this->store->add( $this->crm, 'own@example.com', 'subscribed' );
		$this->store->add( $this->fr, 'own@example.com', 'subscribed' );
		$own = $this->store->on( $this->crm, 'own@example.com' );
		$this->assertSame( 'subscribed', $own['status'], 'Signed up on the CRM site itself: stays subscribed.' );
		$this->assertContains( 'site-' . $this->crm, $own['tags'], 'Its own contact gets the CRM site tag.' );

		$this->store->add( $this->crm, 'gone@example.com', 'unsubscribed' );
		Settings::update( array( 'contacts' => array( 'status' => 'same' ) ) );
		$this->store->add( $this->fr, 'gone@example.com', 'subscribed' );
		$this->assertSame( 'unsubscribed', $this->store->on( $this->crm, 'gone@example.com' )['status'] );
		$this->assertSame( 'unsubscribed', Contacts::crm_status( 'unsubscribed', array() ), 'An unsubscribe is always copied.' );
	}

	public function test_an_unsubscribe_on_the_crm_site_reaches_every_subsite_and_does_not_come_back(): void {
		$this->networks_only();
		$this->contacts_on();
		$this->store->add( $this->fr, 'leo@example.com', 'subscribed' );
		$this->store->add( $this->es, 'leo@example.com', 'subscribed' );
		$this->store->calls = array();

		switch_to_blog( $this->crm );
		$this->store->set_status( 'leo@example.com', 'unsubscribed' );
		restore_current_blog();

		$this->assertSame( 'unsubscribed', $this->store->on( $this->fr, 'leo@example.com' )['status'] );
		$this->assertSame( 'unsubscribed', $this->store->on( $this->es, 'leo@example.com' )['status'] );
		$this->assertSame(
			array(
				array( $this->crm, 'set_status', 'leo@example.com' ),
				// The CRM site's own tag (a change made there), then the other sites.
				array( $this->crm, 'save', 'leo@example.com' ),
				array( $this->fr, 'set_status', 'leo@example.com' ),
				array( $this->es, 'set_status', 'leo@example.com' ),
			),
			$this->store->calls,
			'No copy back to the CRM site: no loop.'
		);
	}

	public function test_the_crm_site_never_subscribes_anyone_on_a_subsite(): void {
		$this->networks_only();
		$this->contacts_on();
		$this->store->add( $this->fr, 'mia@example.com', 'unsubscribed' );
		switch_to_blog( $this->crm );
		$this->store->set_status( 'mia@example.com', 'subscribed' );
		restore_current_blog();
		$this->assertSame( 'unsubscribed', $this->store->on( $this->fr, 'mia@example.com' )['status'] );
		$this->assertSame( 0, Contacts::spread_status( 'mia@example.com', 'subscribed' ) );
		$this->assertSame( 0, Contacts::spread_status( 'nobody@example.com', 'bounced' ), 'Nobody to change.' );
	}

	public function test_a_subsite_unsubscribe_reaches_the_crm_site_only(): void {
		$this->networks_only();
		$this->contacts_on();
		$this->store->add( $this->fr, 'zoe@example.com', 'subscribed' );
		$this->store->add( $this->es, 'zoe@example.com', 'subscribed' );
		switch_to_blog( $this->fr );
		$this->store->set_status( 'zoe@example.com', 'unsubscribed' );
		restore_current_blog();
		$this->assertSame( 'unsubscribed', $this->store->on( $this->crm, 'zoe@example.com' )['status'] );
		$this->assertSame( 'subscribed', $this->store->on( $this->es, 'zoe@example.com' )['status'], 'Leaving the French newsletter is not leaving the Spanish one.' );
	}

	/**
	 * Puts a contact on a site as it was before the plugin copied anything: no hook runs, so no copy and no site tag.
	 *
	 * @param int          $site  Site.
	 * @param string       $email Email.
	 * @param list<string> $tags  Tag slugs.
	 * @return void
	 */
	private function older_contact( int $site, string $email, array $tags = array() ): void {
		$this->store->sites[ $site ][ $email ] = array(
			'id'     => 9000 + count( $this->store->sites, COUNT_RECURSIVE ),
			'email'  => $email,
			'status' => 'subscribed',
			'tags'   => $tags,
			'lists'  => array(),
		);
	}

	public function test_a_subsite_deletion_leaves_a_crm_site_contact_without_its_tag_alone(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		// On the CRM site since before the plugin (no site tag at all); the same address on a subsite, never copied.
		$this->older_contact( $this->crm, 'old@example.com', array( 'customers' ) );
		$this->older_contact( $this->fr, 'old@example.com' );
		// Copied from the Spanish site only; the same address on the French site, never copied.
		$this->store->add( $this->es, 'ines@example.com', 'subscribed' );
		$this->older_contact( $this->fr, 'ines@example.com' );
		$this->store->calls = array();

		switch_to_blog( $this->fr );
		$this->store->delete( 'old@example.com' );
		$this->store->delete( 'ines@example.com' );
		restore_current_blog();

		$own = $this->store->on( $this->crm, 'old@example.com' );
		$this->assertNotNull( $own, 'Never copied from the French site: the CRM site keeps its own contact.' );
		$this->assertSame( array( 'customers' ), $own['tags'] );
		$this->assertSame( array( 'site-' . $this->es ), $this->store->on( $this->crm, 'ines@example.com' )['tags'], 'Copied from the Spanish site only: not for the French site to remove.' );
		$this->assertNotNull( $this->store->on( $this->es, 'ines@example.com' ) );
		$this->assertSame(
			array(
				array( $this->fr, 'delete', 'old@example.com' ),
				array( $this->fr, 'delete', 'ines@example.com' ),
			),
			$this->store->calls,
			'Nothing is written on the CRM site.'
		);
	}

	public function test_a_subsite_deletion_deletes_a_copy_tagged_by_that_subsite_only(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'noa@example.com', 'subscribed' );
		$this->assertSame( array( 'site-' . $this->fr ), $this->store->on( $this->crm, 'noa@example.com' )['tags'] );
		$this->store->tag( $this->fr, 'noa@example.com', array( 'newsletter' ) );
		$this->store->calls = array();

		switch_to_blog( $this->fr );
		$this->store->delete( 'noa@example.com' );
		restore_current_blog();

		$this->assertNull( $this->store->on( $this->crm, 'noa@example.com' ), 'Its only site deleted it: the copy goes.' );
		$this->assertSame(
			array(
				array( $this->fr, 'delete', 'noa@example.com' ),
				array( $this->crm, 'delete', 'noa@example.com' ),
			),
			$this->store->calls
		);
	}

	public function test_a_subsite_deletion_removes_one_tag_of_a_copy_tagged_by_two_subsites(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'uma@example.com', 'subscribed' );
		$this->store->add( $this->es, 'uma@example.com', 'subscribed' );
		$this->store->calls = array();

		switch_to_blog( $this->es );
		$this->store->delete( 'uma@example.com' );
		restore_current_blog();

		$this->assertSame( array( 'site-' . $this->fr ), $this->store->on( $this->crm, 'uma@example.com' )['tags'] );
		$this->assertNotNull( $this->store->on( $this->fr, 'uma@example.com' ) );
		$this->assertSame(
			array(
				array( $this->es, 'delete', 'uma@example.com' ),
				array( $this->crm, 'untag', 'uma@example.com' ),
			),
			$this->store->calls
		);
	}

	public function test_a_status_change_on_the_crm_site_keeps_the_copy_when_the_subsite_deletes_theirs(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'gil@example.com', 'pending' );
		$this->assertSame( array( 'site-' . $this->fr ), $this->store->on( $this->crm, 'gil@example.com' )['tags'] );

		// An administrator of the CRM site subscribes the contact there: FluentCRM reports the status only.
		switch_to_blog( $this->crm );
		$this->store->set_status( 'gil@example.com', 'subscribed' );
		restore_current_blog();
		$this->assertContains( 'site-' . $this->crm, $this->store->on( $this->crm, 'gil@example.com' )['tags'] );
		$this->assertSame( 'pending', $this->store->on( $this->fr, 'gil@example.com' )['status'], 'Nobody is subscribed on a subsite from the CRM site.' );

		switch_to_blog( $this->fr );
		$this->store->delete( 'gil@example.com' );
		restore_current_blog();
		$own = $this->store->on( $this->crm, 'gil@example.com' );
		$this->assertNotNull( $own, 'Changed on the CRM site: kept.' );
		$this->assertSame( array( 'site-' . $this->crm ), $own['tags'], 'Only the subsite\'s tag goes.' );
		$this->assertSame( 'subscribed', $own['status'] );
	}

	public function test_a_crm_site_deletion_reaches_every_subsite(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'ian@example.com', 'subscribed' );
		$this->store->add( $this->es, 'ian@example.com', 'pending' );
		$this->store->calls = array();
		switch_to_blog( $this->crm );
		$this->store->delete( 'ian@example.com' );
		restore_current_blog();
		$this->assertNull( $this->store->on( $this->fr, 'ian@example.com' ) );
		$this->assertNull( $this->store->on( $this->es, 'ian@example.com' ) );
		$this->assertCount( 3, $this->store->calls, 'One deletion per site, nothing travels back.' );
	}

	public function test_deletions_stay_on_their_site_when_switched_off(): void {
		$this->networks_only();
		$this->contacts_on();
		$this->store->add( $this->fr, 'kai@example.com', 'subscribed' );
		switch_to_blog( $this->crm );
		$this->store->delete( 'kai@example.com' );
		restore_current_blog();
		$this->assertNotNull( $this->store->on( $this->fr, 'kai@example.com' ) );
		$this->assertArrayNotHasKey( Contacts::ERASER, apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_erasing_personal_data_deletes_the_contact_and_its_copies(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'liv@example.com', 'subscribed' );
		$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$this->assertArrayHasKey( Contacts::ERASER, $erasers );

		switch_to_blog( $this->crm );
		$result = call_user_func( $erasers[ Contacts::ERASER ]['callback'], 'liv@example.com', 1 );
		restore_current_blog();
		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertNull( $this->store->on( $this->crm, 'liv@example.com' ) );
		$this->assertNull( $this->store->on( $this->fr, 'liv@example.com' ) );
		$this->assertFalse( Contacts::erase( 'liv@example.com' )['items_removed'], 'Nothing left to erase.' );
	}

	public function test_a_consent_tag_added_later_reaches_the_crm_site(): void {
		$this->networks_only();
		$this->contacts_on(
			array(
				'status'  => 'overview',
				'consent' => array( 'global-news' ),
			)
		);
		$this->store->add( $this->fr, 'ana@example.com', 'subscribed' );
		$this->assertSame( 'transactional', $this->store->on( $this->crm, 'ana@example.com' )['status'] );
		$this->store->tag( $this->fr, 'ana@example.com', array( 'global-news' ) );
		$this->assertSame( 'subscribed', $this->store->on( $this->crm, 'ana@example.com' )['status'], 'Adding a tag fires no "updated" in FluentCRM.' );
	}

	public function test_a_crm_site_sign_up_after_a_copy_survives_the_subsite_deletion(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'ana@example.com', 'subscribed' );
		$this->store->tag( $this->crm, 'ana@example.com', array( 'main-newsletter' ) );
		$this->assertContains( 'site-' . $this->crm, $this->store->on( $this->crm, 'ana@example.com' )['tags'] );

		switch_to_blog( $this->fr );
		$this->store->delete( 'ana@example.com' );
		restore_current_blog();
		$own = $this->store->on( $this->crm, 'ana@example.com' );
		$this->assertNotNull( $own, 'Signed up on the CRM site too: kept.' );
		$this->assertNotContains( 'site-' . $this->fr, $own['tags'] );
	}

	public function test_erasing_from_a_subsite_deletes_the_contact_everywhere(): void {
		$this->networks_only();
		$this->contacts_on( array( 'deletions' => true ) );
		$this->store->add( $this->fr, 'eva@example.com', 'subscribed' );
		$this->store->add( $this->es, 'eva@example.com', 'subscribed' );
		$this->store->calls = array();
		switch_to_blog( $this->fr );
		$result = Contacts::erase( 'eva@example.com' );
		restore_current_blog();
		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		foreach ( array( $this->crm, $this->fr, $this->es ) as $site ) {
			$this->assertNull( $this->store->on( $site, 'eva@example.com' ) );
		}
		$this->assertCount( 3, $this->store->calls, 'Each site once.' );
	}
}
