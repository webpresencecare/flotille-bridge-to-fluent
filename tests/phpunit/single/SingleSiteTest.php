<?php
/**
 * On a single site (no multisite): the site's administrators manage the plugin, settings are a site option, the
 * Contacts part does nothing, uninstall with opt-in. Run with phpunit-single.xml.dist.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Admin;
use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Settings;
use Flotille\Bridge_To_Fluent\Uninstall;

/**
 * @covers \Flotille\Bridge_To_Fluent\Settings
 * @covers \Flotille\Bridge_To_Fluent\Uninstall
 */
class SingleSiteTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Ledger::install();
		Settings::forget();
	}

	public function test_administrators_manage_the_plugin(): void {
		$this->assertFalse( is_multisite() );
		$this->assertSame( 'manage_options', Settings::capability() );
		$this->assertStringContainsString( 'admin.php?page=' . Admin::PAGES['settings'], Admin::url( 'settings' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/flotille-bridge-to-fluent/v1/settings' ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/flotille-bridge-to-fluent/v1/settings' ) )->get_status() );
		Settings::update( array( 'dates' => array( 'mode' => 'absolute' ) ) );
		$this->assertSame( 'absolute', get_option( Settings::OPTION )['dates']['mode'] );
		$this->assertSame( get_current_blog_id(), Settings::shop_site() );
	}

	public function test_uninstall_with_opt_in(): void {
		Ledger::add( self::factory()->user->create(), 5, 'manual' );
		Settings::update( array( 'delete_data' => true ) );
		Uninstall::run();
		$this->assertFalse( get_option( Settings::OPTION ) );
		// The test library turns DROP TABLE into DROP TEMPORARY TABLE, so the table itself cannot be checked here.
		$this->assertFalse( get_option( Ledger::DB_OPTION ) );
		Ledger::install();
	}
}
