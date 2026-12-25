<?php
/**
 * WP-CLI: `wp flotille-bridge-to-fluent contacts copy --site=<id> [--run]` copies a subsite's existing FluentCRM
 * contacts to the CRM site (a dry run, counting them, unless `--run`).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The command.
 */
final class Cli {

	/**
	 * Registers the command when WP-CLI runs.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( WP_CLI::class ) ) {
			WP_CLI::add_command( 'flotille-bridge-to-fluent contacts copy', array( __CLASS__, 'copy' ) );
		}
	}

	/**
	 * Copies a subsite's existing FluentCRM contacts to the CRM site, tagged with their site. Counts them unless --run
	 * is given. The Contacts part must be on.
	 *
	 * ## OPTIONS
	 *
	 * --site=<id>
	 * : The subsite.
	 *
	 * [--run]
	 * : Copy. Without it, nothing is written (dry run).
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public static function copy( array $args, array $assoc_args ): void {
		unset( $args );
		$site = isset( $assoc_args['site'] ) ? (int) $assoc_args['site'] : 0;
		if ( ! is_multisite() || $site < 1 || ! get_site( $site ) ) {
			WP_CLI::error( 'Give --site=<id> of a site of this network.' );
		}
		if ( ! isset( $assoc_args['run'] ) ) {
			global $wpdb;
			$table = $wpdb->get_blog_prefix( $site ) . 'fc_subscribers';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- FluentCRM's table, read only.
			$total = Contacts::crm_on( $site ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) : 0;
			WP_CLI::log( sprintf( 'Dry run: %1$d contacts of site %2$d would be copied to site %3$d. Add --run to copy them.', $total, $site, Settings::crm_site() ) );
			return;
		}
		$page   = 1;
		$copied = 0;
		do {
			$result = Contacts::copy_page( $site, $page );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			$copied += $result['copied'];
			++$page;
		} while ( ! $result['done'] );
		WP_CLI::success( sprintf( '%1$d of %2$d contacts copied to site %3$d.', $copied, $result['total'], Settings::crm_site() ) );
	}
}
