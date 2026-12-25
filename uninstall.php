<?php
/**
 * Uninstall: keeps the data unless the owner opted in (Settings, "Delete data on uninstall"; see
 * includes/class-uninstall.php).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'settings', 'points', 'account', 'ledger', 'community', 'uninstall' ) as $flotille_bridge_to_fluent_class ) {
	require_once __DIR__ . '/includes/class-' . $flotille_bridge_to_fluent_class . '.php';
}

Flotille\Bridge_To_Fluent\Uninstall::run();
