<?php
/**
 * FluentCommunity dates: real dates instead of "3 days ago" in FluentCommunity's portal, always (absolute mode) or
 * once older than a number of hours (smart mode), in FluentCommunity's date format or the one set here (dayjs
 * format, for example `D MMM YYYY, HH:mm`).
 *
 * The script (src/dates/index.js) is printed in the portal's footer: FluentCommunity's portal is its own page, so
 * WordPress's script queue is not used there.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the dates script.
 */
final class Dates {

	/**
	 * Whether the script was printed in this request.
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Hooks (when the Dates part is on): every way FluentCommunity renders its portal; only one prints.
	 *
	 * @return void
	 */
	public static function init(): void {
		foreach ( array( 'fluent_community/portal_footer', 'fluent_community/headless/footer', 'fluent_community/before_js_loaded', 'fluent_community/headless/before_js_loaded' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'print' ), 100 );
		}
	}

	/**
	 * Prints the settings and the script, once.
	 *
	 * @return void
	 */
	public static function print(): void {
		if ( self::$printed || ! is_readable( FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/build/dates/index.js' ) ) {
			return;
		}
		self::$printed = true;
		$dates         = Settings::all()['dates'];
		$asset         = Admin::asset( 'index', 'dates' );
		wp_print_inline_script_tag(
			'window.flotilleBridgeToFluentDates = ' . wp_json_encode(
				array(
					'mode'   => $dates['mode'],
					'hours'  => $dates['hours'],
					'format' => $dates['format'],
				)
			) . ';',
			array( 'id' => 'flotille-bridge-to-fluent-dates-settings' )
		);
		wp_print_script_tag(
			array(
				'id'  => 'flotille-bridge-to-fluent-dates',
				'src' => add_query_arg( 'ver', $asset['version'], plugins_url( 'build/dates/index.js', FLOTILLE_BRIDGE_TO_FLUENT_FILE ) ),
			)
		);
	}

	/**
	 * Forgets that the script was printed (tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$printed = false;
	}
}
