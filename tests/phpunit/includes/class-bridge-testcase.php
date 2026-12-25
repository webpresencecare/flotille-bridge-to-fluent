<?php
/**
 * Shared helpers for the tests.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * Base test case: the points table exists, the settings are read afresh, every event is on.
 */
abstract class Bridge_TestCase extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Ledger::install();
		Settings::forget();
	}

	public function tear_down(): void {
		Settings::forget();
		parent::tear_down();
	}

	/**
	 * Switches every event on (with its default points and limits), the welcome bonus only when asked (otherwise every
	 * user a test makes would get it), and the given parts.
	 *
	 * @param array<string, bool> $parts   Parts.
	 * @param bool                $welcome Welcome bonus on.
	 * @return void
	 */
	protected function points_on( array $parts = array(), bool $welcome = false ): void {
		$events = array();
		foreach ( \Flotille\Bridge_To_Fluent\Points::events() as $id => $event ) {
			$events[ $id ] = array(
				'on'     => 'welcome' !== $id || $welcome,
				'points' => $event['points'],
				'daily'  => $event['daily'],
			);
		}
		Settings::update(
			array(
				'parts'  => $parts + array( 'points' => true ),
				'points' => array( 'events' => $events ),
			)
		);
	}

	/**
	 * Activates the plugin for the whole network (the tests load it as a must-use plugin, which is neither).
	 *
	 * @return void
	 */
	protected function activate_for_network(): void {
		$file            = plugin_basename( FLOTILLE_BRIDGE_TO_FLUENT_FILE );
		$active          = get_site_option( 'active_sitewide_plugins', array() );
		$active          = is_array( $active ) ? $active : array();
		$active[ $file ] = time();
		update_site_option( 'active_sitewide_plugins', $active );
	}

	/**
	 * A user with a role on the current site, made a super admin when asked.
	 *
	 * @param string $role  Role.
	 * @param bool   $super Super admin.
	 * @return int User ID.
	 */
	protected function user( string $role, bool $super = false ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( $super ) {
			grant_super_admin( $id );
		}
		return $id;
	}
}
