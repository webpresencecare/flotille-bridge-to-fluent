<?php
/**
 * FluentCRM parts that need no FluentCRM to test: the contact's account, the Points section and its Adjust form,
 * smart codes, the balance condition and its comparisons, and the contact list's balance filter (its SQL runs on a
 * small contacts table made for the test, through a stand-in for FluentCRM's query).
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Crm;
use Flotille\Bridge_To_Fluent\Ledger;

/**
 * @covers \Flotille\Bridge_To_Fluent\Crm
 */
class CrmTest extends Bridge_TestCase {

	public function test_contacts_are_linked_by_account_or_email(): void {
		$user = $this->user( 'subscriber' );
		$this->assertSame( $user, Crm::user_of( (object) array( 'user_id' => $user ) ) );
		$this->assertSame( $user, Crm::user_of( (object) array( 'email' => get_userdata( $user )->user_email ) ) );
		$this->assertSame( 0, Crm::user_of( (object) array( 'email' => 'nobody@example.com' ) ) );
	}

	public function test_section_shows_balance_and_history_and_the_form_to_managers_only(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 12, 'manual', array( 'note' => '<b>Thanks</b>' ) );
		$contact = (object) array( 'user_id' => $user );

		wp_set_current_user( $this->user( 'editor' ) );
		$section = Crm::section( array(), $contact );
		$this->assertStringContainsString( '12', $section['content_html'] );
		$this->assertStringContainsString( '&lt;b&gt;Thanks&lt;/b&gt;', $section['content_html'], 'Notes are escaped.' );
		$this->assertArrayNotHasKey( 'crud', $section );

		wp_set_current_user( $this->user( 'administrator', is_multisite() ) );
		$this->assertArrayHasKey( 'crud', Crm::section( array(), $contact ) );
		$this->assertArrayNotHasKey( 'crud', Crm::section( array(), (object) array( 'email' => 'nobody@example.com' ) ), 'No account, no points.' );
	}

	public function test_a_history_row_in_words_is_its_own_entry_for_translators(): void {
		$row = array(
			'event' => 'manual',
			'note'  => 'Thanks',
		);
		$this->assertStringEndsWith( ': Thanks', Crm::describe( $row ) );

		add_filter(
			'gettext_with_context_flotille-bridge-to-fluent',
			static function ( $translation, $text, $context ) {
				return '%1$s: %2$s' === $text && 'points event and note' === $context ? '%1$s (%2$s)' : $translation;
			},
			10,
			3
		);
		$this->assertStringEndsWith( ' (Thanks)', Crm::describe( $row ) );
	}

	public function test_adjust_form(): void {
		$user    = $this->user( 'subscriber' );
		$contact = (object) array( 'user_id' => $user );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertWPError(
			Crm::save_section(
				'',
				array(
					'points' => 5,
					'reason' => 'x',
				),
				$contact
			)
		);
		wp_set_current_user( $this->user( 'administrator', is_multisite() ) );
		$this->assertWPError( Crm::save_section( '', array( 'points' => 5 ), $contact ), 'A reason is required.' );
		$this->assertSame(
			array( 'message' => 'Points saved.' ),
			Crm::save_section(
				'',
				array(
					'points' => '7',
					'reason' => 'Event help',
				),
				$contact
			)
		);
		$this->assertSame( 7, Ledger::balance( $user ) );
	}

	public function test_smart_codes(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 1500, 'manual' );
		$contact = (object) array( 'user_id' => $user );
		$this->assertSame( '1,500', Crm::smart_code( '', 'balance', '', $contact ) );
		$this->assertSame( 'none', Crm::smart_code( '', 'last_coupon', 'none', $contact ) );
		$this->assertSame( '0', Crm::smart_code( '', 'balance', '', (object) array() ) );
	}

	public function test_condition(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 500, 'manual' );
		$contact = (object) array( 'user_id' => $user );
		$this->assertTrue(
			Crm::assess(
				true,
				array(
					array(
						'data_key'   => 'balance',
						'operator'   => '>=',
						'data_value' => '500',
					),
				),
				$contact
			)
		);
		$this->assertFalse(
			Crm::assess(
				true,
				array(
					array(
						'data_key'   => 'balance',
						'operator'   => '>',
						'data_value' => '500',
					),
				),
				$contact
			)
		);
		$this->assertFalse( Crm::compare( 5, 'LIKE', 5 ), 'Unknown operators never match.' );
		$this->assertFalse( Crm::compare( 5, '=', 'abc' ) );
		$this->assertArrayHasKey( Crm::GROUP, Crm::condition_group( array() ) );
	}

	/**
	 * A stand-in for FluentCRM's contacts query: keeps the raw conditions the filter adds.
	 *
	 * @return object
	 */
	private function contacts_query(): object {
		return new class() {
			/**
			 * Raw conditions.
			 *
			 * @var list<string>
			 */
			public array $raw = array();

			/**
			 * As FluentCRM's query builder: adds a raw condition.
			 *
			 * @param string $sql Condition.
			 * @return static
			 */
			public function whereRaw( $sql ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's name.
				$this->raw[] = $sql;
				return $this;
			}
		};
	}

	public function test_contacts_filter_by_balance(): void {
		global $wpdb;
		$none = $this->user( 'subscriber' );
		$back = $this->user( 'subscriber' );
		$five = $this->user( 'subscriber' );
		$many = $this->user( 'subscriber' );
		Ledger::add( $five, 5, 'manual' );
		Ledger::add( $many, 20, 'manual' );
		Ledger::add( $many, 30, 'manual' );
		Ledger::add( $back, 5, 'manual' );
		Ledger::add( $back, -5, 'manual' );
		$this->assertSame( array( 0, 0, 5, 50 ), array_map( array( Ledger::class, 'balance' ), array( $none, $back, $five, $many ) ) );

		// Contacts as FluentCRM keeps them: a row each, linked to an account or not (the test library makes the table temporary).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table of this test, and the condition under test.
		$table = $wpdb->prefix . 'btf_test_contacts';
		$wpdb->query( "CREATE TABLE {$table} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, name varchar(20) NOT NULL, user_id bigint(20) unsigned DEFAULT NULL, PRIMARY KEY  (id))" );
		$balances = array(
			'no account'    => 0,
			'account zero'  => 0,
			'never earned'  => 0,
			'gave all back' => 0,
			'five'          => 5,
			'fifty'         => 50,
		);
		foreach ( array( null, 0, $none, $back, $five, $many ) as $index => $user ) {
			$wpdb->insert(
				$table,
				array(
					'name'    => array_keys( $balances )[ $index ],
					'user_id' => $user,
				)
			);
		}

		foreach ( Crm::OPERATORS as $operator ) {
			foreach ( array( 0, 5, 10, 50, '50' ) as $value ) {
				$query = $this->contacts_query();
				Crm::filter_contacts(
					$query,
					array(
						array(
							'property' => 'balance',
							'operator' => $operator,
							'value'    => $value,
						),
					)
				);
				$this->assertCount( 1, $query->raw, "$operator $value" );
				$found    = $wpdb->get_col( "SELECT name FROM {$table} WHERE {$query->raw[0]} ORDER BY id ASC" );
				$expected = array_keys( array_filter( $balances, static fn ( int $balance ): bool => Crm::compare( $balance, $operator, $value ) ) );
				$this->assertSame( '', $wpdb->last_error, "$operator $value" );
				$this->assertSame( $expected, $found, "Balance $operator $value: the same contacts as the automation condition." );
			}
		}
		$wpdb->query( "DROP TABLE {$table}" );
		// phpcs:enable
	}

	public function test_contacts_filter_ignores_what_it_does_not_know(): void {
		$query = $this->contacts_query();
		Crm::filter_contacts(
			$query,
			array(
				array(
					'property' => 'balance',
					'operator' => 'LIKE',
					'value'    => 5,
				),
				array(
					'property' => 'balance',
					'operator' => '>',
					'value'    => '5 OR 1=1',
				),
				array(
					'property' => 'other',
					'operator' => '>',
					'value'    => 5,
				),
				'nonsense',
			)
		);
		$this->assertSame( array(), $query->raw, 'Only a listed operator with a number becomes SQL.' );
		Crm::filter_contacts( $query, 'nonsense' );
		Crm::filter_contacts( new stdClass(), array() );
		Crm::filter_contacts( null, array() );
		$this->assertSame( array(), $query->raw );
	}
}
