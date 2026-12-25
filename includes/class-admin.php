<?php
/**
 * Admin screens (React), for the plugin's managers: Network Admin on a network, the site's admin on a single site.
 * One menu, "Bridge to Fluent":
 *
 * - Points: totals, the whole history (DataViews) and Adjust points;
 * - Community: figures of the sites that share their activity, and a member's spaces and courses (when the
 *   Community part is on);
 * - Settings: parts, points events, rewards, email, dates, community and contacts.
 *
 * Each screen reads and saves through the plugin's REST routes (Rest).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu entries, pages and scripts.
 */
final class Admin {

	/** Page slugs by screen. */
	public const PAGES = array(
		'points'    => 'flotille-bridge-to-fluent',
		'community' => 'flotille-bridge-to-fluent-community',
		'settings'  => 'flotille-bridge-to-fluent-settings',
	);

	/** Menu icon: a core icon (follows the admin colour scheme). */
	public const ICON = 'core/star-filled';

	/**
	 * Hook suffixes of the pages added, and their screen.
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( ( is_multisite() ? 'network_admin_' : '' ) . 'plugin_action_links_' . plugin_basename( FLOTILLE_BRIDGE_TO_FLUENT_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * A screen's address.
	 *
	 * @param string               $screen points, community or settings.
	 * @param array<string, mixed> $args   Query arguments.
	 * @return string
	 */
	public static function url( string $screen = 'points', array $args = array() ): string {
		$page = self::PAGES[ $screen ] ?? self::PAGES['points'];
		$base = is_multisite() ? network_admin_url( 'admin.php' ) : admin_url( 'admin.php' );
		return add_query_arg( array( 'page' => $page ) + $args, $base );
	}

	/**
	 * The menu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$cap = Settings::capability();
		// The plugin's name is not translated.
		$hook = add_menu_page( 'Bridge to Fluent', 'Bridge to Fluent', $cap, self::PAGES['points'], array( __CLASS__, 'render' ), self::ICON, 58 );
		self::remember( $hook, 'points' );
		self::remember( add_submenu_page( self::PAGES['points'], __( 'Points', 'flotille-bridge-to-fluent' ), __( 'Points', 'flotille-bridge-to-fluent' ), $cap, self::PAGES['points'], array( __CLASS__, 'render' ) ), 'points' );
		if ( Settings::part( 'community' ) ) {
			self::remember( add_submenu_page( self::PAGES['points'], __( 'Community', 'flotille-bridge-to-fluent' ), __( 'Community', 'flotille-bridge-to-fluent' ), $cap, self::PAGES['community'], array( __CLASS__, 'render' ) ), 'community' );
		}
		self::remember( add_submenu_page( self::PAGES['points'], __( 'Settings', 'flotille-bridge-to-fluent' ), __( 'Settings', 'flotille-bridge-to-fluent' ), $cap, self::PAGES['settings'], array( __CLASS__, 'render' ) ), 'settings' );
	}

	/**
	 * Remembers a page's hook suffix.
	 *
	 * @param string|false $hook   Hook suffix.
	 * @param string       $screen Screen.
	 * @return void
	 */
	private static function remember( $hook, string $screen ): void {
		if ( is_string( $hook ) && '' !== $hook ) {
			self::$hooks[ $hook ] = $screen;
		}
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function action_links( $links ): array {
		$links = (array) $links;
		if ( Settings::can_manage() ) {
			array_unshift( $links, sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url( 'settings' ) ), esc_html__( 'Settings', 'flotille-bridge-to-fluent' ) ) );
		}
		return $links;
	}

	/**
	 * The page: a heading and the root the React screen fills.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		echo '<div id="flotille-bridge-to-fluent-admin"><noscript><p>' . esc_html__( 'This screen needs JavaScript.', 'flotille-bridge-to-fluent' ) . '</p></noscript></div></div>';
	}

	/**
	 * Loads a screen's script and styles on its page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ): void {
		$screen = self::$hooks[ (string) $hook_suffix ] ?? '';
		if ( '' === $screen ) {
			return;
		}
		$handle = 'flotille-bridge-to-fluent-' . $screen;
		$asset  = self::asset( $screen );
		wp_enqueue_script( $handle, plugins_url( 'build/admin/' . $screen . '.js', FLOTILLE_BRIDGE_TO_FLUENT_FILE ), $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'flotille-bridge-to-fluent', FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/languages' );
		wp_add_inline_script(
			$handle,
			'window.flotilleBridgeToFluent = ' . wp_json_encode(
				array(
					'screen'    => $screen,
					'multisite' => is_multisite(),
					'mainSite'  => is_multisite() ? (int) get_main_site_id() : get_current_blog_id(),
					'user'      => isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter of a list, read only.
					'urls'      => array(
						'points'   => self::url( 'points' ),
						'settings' => self::url( 'settings' ),
					),
				)
			) . ';',
			'before'
		);
		if ( is_readable( FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/build/admin/' . $screen . '.css' ) ) {
			wp_enqueue_style( $handle, plugins_url( 'build/admin/' . $screen . '.css', FLOTILLE_BRIDGE_TO_FLUENT_FILE ), array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Dependencies and version of a built script (build/<folder>/<name>.asset.php).
	 *
	 * @param string $name   Entry name.
	 * @param string $folder Folder in build/.
	 * @return array{dependencies: array<int, non-falsy-string>, version: string}
	 */
	public static function asset( string $name, string $folder = 'admin' ): array {
		$file  = FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/build/' . $folder . '/' . $name . '.asset.php';
		$asset = is_readable( $file ) ? require $file : array();
		return array(
			'dependencies' => is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? array_values( array_filter( array_map( 'strval', $asset['dependencies'] ) ) ) : array(),
			'version'      => is_array( $asset ) && isset( $asset['version'] ) ? (string) $asset['version'] : FLOTILLE_BRIDGE_TO_FLUENT_VERSION,
		);
	}
}
