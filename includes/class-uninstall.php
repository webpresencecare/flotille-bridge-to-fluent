<?php
/**
 * Uninstall (called by uninstall.php): keeps everything unless "Delete data on uninstall" is on. Then it deletes the
 * points history (its table), the settings and the cached community figures. Coupons made in FluentCart and contacts
 * copied into FluentCRM belong to those plugins and stay.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes the plugin's data where its owner opted in.
 */
final class Uninstall {

	/**
	 * Runs once (the settings and the table are the network's).
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( ! Settings::all()['delete_data'] ) {
			return;
		}
		Ledger::drop();
		delete_site_transient( Community::CACHE );
		delete_site_option( Settings::OPTION );
		delete_option( Settings::OPTION );
		Settings::forget();
	}
}
