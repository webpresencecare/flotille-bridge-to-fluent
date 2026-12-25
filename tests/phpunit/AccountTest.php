<?php
/**
 * The account page: which tabs show, the Points tab's content, FluentCart's account page address, and the one link
 * in FluentCommunity's menu.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Account;
use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Account
 */
class AccountTest extends Bridge_TestCase {

	/**
	 * A published page set as FluentCart's account page.
	 *
	 * @return int Page ID.
	 */
	private function account_page(): int {
		$page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'account',
			)
		);
		update_option( 'fluent_cart_store_settings', array( 'customer_profile_page_id' => $page ) );
		return $page;
	}

	public function test_tabs_need_their_plugin_and_part(): void {
		$tabs = Account::tabs();
		$this->assertArrayHasKey( 'points', $tabs );
		$this->assertArrayNotHasKey( 'email', $tabs, 'FluentCRM is not loaded in the tests.' );
		$this->assertArrayNotHasKey( 'affiliate', $tabs, 'Nor FluentAffiliate.' );
		Settings::update( array( 'parts' => array( 'points' => false ) ) );
		$this->assertArrayNotHasKey( 'points', Account::tabs() );
		Settings::update(
			array(
				'parts'   => array( 'points' => true ),
				'account' => array( 'tabs' => array() ),
			)
		);
		$this->assertSame( array(), Account::tabs() );
	}

	public function test_points_tab_shows_the_members_points(): void {
		$user = $this->user( 'subscriber' );
		Ledger::add( $user, 80, 'manual' );
		wp_set_current_user( $user );
		$html = Account::render( 'points' );
		$this->assertStringContainsString( 'Your points: 80', $html );
		$this->assertStringContainsString( 'flotille-bridge-to-fluent-account-points', $html );
	}

	public function test_account_address_and_tab_addresses(): void {
		$this->assertSame( '', Account::url(), 'No FluentCart account page.' );
		$page = $this->account_page();
		$this->assertSame( get_permalink( $page ), Account::url() );
		$this->assertSame( trailingslashit( (string) get_permalink( $page ) ) . 'points/', Account::url( 'points' ) );
		$this->assertSame( trailingslashit( (string) get_permalink( $page ) ) . 'email-preferences/', Account::url( 'email' ) );
	}

	public function test_one_link_in_fluentcommunitys_menu(): void {
		$this->assertSame( array( 'home' => array() ), Account::menu_item( array( 'home' => array() ) ), 'No account page, no points page: no link.' );

		$points = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		Settings::update( array( 'points' => array( 'page' => $points ) ) );
		$items = Account::menu_item( array() );
		$this->assertSame( 'My points', $items['flotille_bridge_account']['title'], 'Without an account page, the points page.' );
		$this->assertSame( get_permalink( $points ), $items['flotille_bridge_account']['permalink'] );

		$account = $this->account_page();
		$items   = Account::menu_item( array() );
		$this->assertSame( 'My account', $items['flotille_bridge_account']['title'] );
		$this->assertSame( get_permalink( $account ), $items['flotille_bridge_account']['permalink'] );
		$this->assertCount( 1, $items, 'One link, never two.' );

		wp_update_post(
			array(
				'ID'          => $points,
				'post_status' => 'draft',
			)
		);
		$this->assertSame( '', Settings::points_page_url(), 'Only a published page.' );
	}
}
