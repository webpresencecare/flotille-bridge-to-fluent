<?php
/**
 * Start-up: hooks every part that is switched on.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the plugin.
 */
final class Plugin {

	/**
	 * Hooks everything (on plugins_loaded). Works on a single site and on a network.
	 *
	 * @return void
	 */
	public static function boot(): void {
		Ledger::maybe_install();
		Routes::init();
		Blocks::init();
		Rest::init();
		Privacy::init();
		Cli::init();
		if ( Settings::part( 'points' ) ) {
			Points::init();
			Crm::init();
		}
		Account::init();
		if ( Settings::part( 'dates' ) ) {
			Dates::init();
		}
		if ( Settings::part( 'community' ) ) {
			Community::init();
		}
		if ( Settings::part( 'contacts' ) ) {
			Contacts::init();
		}
		if ( is_admin() ) {
			Admin::init();
		}
		Updater::init();
	}
}
