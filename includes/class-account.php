<?php
/**
 * The member's account page: FluentCart's own account page (orders, subscriptions, downloads, addresses) gets tabs
 * for Points, Community, Email preferences and Affiliate, through FluentCart's API for account tabs
 * (`fluent_cart_api()->addCustomerDashboardEndpoint()`), so members have one place for everything.
 *
 * - Points: the Points block (balance, rewards, recent points), when the Points part is on.
 * - Community: the member's spaces and courses on this site and on the sites that share their activity, with links
 *   into each site's community portal and to their community profile.
 * - Email preferences: FluentCRM's own form (`[fluentcrm_pref]`: name, mailing lists, unsubscribe), when FluentCRM
 *   runs on this site.
 * - Affiliate: FluentAffiliate's own portal (`[fluent_affiliate_portal]`), when FluentAffiliate runs on this site.
 *
 * FluentCommunity's main menu gets one "My account" link to that page (or "My points" to the points page when there
 * is no account page).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Account tabs and the menu link.
 */
final class Account {

	/** Tab slugs (the last part of the tab's address) by tab. */
	public const TABS = array(
		'points'    => 'points',
		'community' => 'community',
		'email'     => 'email-preferences',
		'affiliate' => 'affiliate',
	);

	/**
	 * Hooks: the menu link always, the tabs when the Account part is on.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'fluent_community/default_main_menu_items', array( __CLASS__, 'menu_item' ) );
		if ( Settings::part( 'account' ) ) {
			// FluentCart loads on plugins_loaded; its API is there by init.
			add_action( 'init', array( __CLASS__, 'register_tabs' ), 20 );
		}
	}

	/**
	 * Adds the chosen tabs that make sense on this site to FluentCart's account page.
	 *
	 * @return void
	 */
	public static function register_tabs(): void {
		if ( ! function_exists( 'fluent_cart_api' ) ) {
			return;
		}
		foreach ( self::tabs() as $tab => $info ) {
			try {
				fluent_cart_api()->addCustomerDashboardEndpoint(
					self::TABS[ $tab ],
					array(
						'title'           => $info['title'],
						'icon_svg'        => $info['icon'],
						'render_callback' => static function () use ( $tab ): void {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in render().
							echo self::render( $tab );
						},
					)
				);
			} catch ( \Throwable $error ) {
				// A slug FluentCart refuses (reserved): that tab is left out.
				unset( $error );
			}
		}
	}

	/**
	 * The tabs to show on this site: chosen in the settings, and with what they need.
	 *
	 * @return array<string, array{title: string, icon: string}>
	 */
	public static function tabs(): array {
		$chosen = Settings::all()['account']['tabs'];
		$tabs   = array();
		$icon   = static fn( string $path ): string => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="' . $path . '" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/></svg>';
		if ( in_array( 'points', $chosen, true ) && Settings::part( 'points' ) ) {
			$tabs['points'] = array(
				'title' => __( 'Points', 'flotille-bridge-to-fluent' ),
				'icon'  => $icon( 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8-4.3-4.1 5.9-.9L12 3.5z' ),
			);
		}
		// Whether FluentCommunity runs somewhere is decided when the tab is shown (no table checks on every request).
		if ( in_array( 'community', $chosen, true ) ) {
			$tabs['community'] = array(
				'title' => __( 'Community', 'flotille-bridge-to-fluent' ),
				'icon'  => $icon( 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2.5 19a5.5 5.5 0 0 1 11 0M16 11a3 3 0 1 0 0-6M17.5 19a5.5 5.5 0 0 0-3-4.9' ),
			);
		}
		if ( in_array( 'email', $chosen, true ) && function_exists( 'FluentCrmApi' ) && shortcode_exists( 'fluentcrm_pref' ) ) {
			$tabs['email'] = array(
				'title' => __( 'Email preferences', 'flotille-bridge-to-fluent' ),
				'icon'  => $icon( 'M3.5 6.5h17v11h-17zM3.5 7l8.5 6 8.5-6' ),
			);
		}
		if ( in_array( 'affiliate', $chosen, true ) && shortcode_exists( 'fluent_affiliate_portal' ) ) {
			$tabs['affiliate'] = array(
				'title' => __( 'Affiliate', 'flotille-bridge-to-fluent' ),
				'icon'  => $icon( 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1' ),
			);
		}
		return $tabs;
	}

	/**
	 * A tab's content (FluentCart shows its account page to logged-in customers only).
	 *
	 * @param string $tab points, community, email or affiliate.
	 * @return string
	 */
	public static function render( string $tab ): string {
		$html = match ( $tab ) {
			'points'    => do_blocks( '<!-- wp:flotille-bridge-to-fluent/points {"historyCount":20} /-->' ),
			'community' => self::community_html( get_current_user_id() ),
			'email'     => do_shortcode( '[fluentcrm_pref]' ),
			'affiliate' => do_shortcode( '[fluent_affiliate_portal]' ),
			default     => '',
		};
		return '<div class="flotille-bridge-to-fluent-account flotille-bridge-to-fluent-account-' . esc_attr( $tab ) . '">' . $html . '</div>';
	}

	/**
	 * The Community tab: on each site, links to the portal and the member's profile, then their spaces and courses.
	 *
	 * @param int $user_id Member.
	 * @return string
	 */
	public static function community_html( int $user_id ): string {
		$sites = $user_id > 0 ? Community::memberships( $user_id ) : array();
		if ( ! $sites ) {
			return '<p>' . esc_html__( 'You have not joined any space or course yet.', 'flotille-bridge-to-fluent' ) . '</p>';
		}
		$html  = '';
		$multi = count( $sites ) > 1;
		foreach ( $sites as $site ) {
			if ( $multi ) {
				$html .= '<h3>' . esc_html( $site['name'] ) . '</h3>';
			}
			$links = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $site['portal'] ), esc_html__( 'Go to the community', 'flotille-bridge-to-fluent' ) );
			if ( '' !== $site['profile'] ) {
				$links .= ' · ' . sprintf( '<a href="%1$s">%2$s</a>', esc_url( $site['profile'] ), esc_html__( 'Your community profile', 'flotille-bridge-to-fluent' ) );
			}
			$html .= '<p>' . $links . '</p>';
			if ( ! $site['items'] ) {
				$html .= '<p>' . esc_html__( 'You have not joined any space or course here yet.', 'flotille-bridge-to-fluent' ) . '</p>';
				continue;
			}
			$html .= '<ul>';
			foreach ( $site['items'] as $item ) {
				$html .= sprintf(
					'<li><a href="%1$s">%2$s</a> <span>(%3$s)</span></li>',
					esc_url( $item['url'] ),
					esc_html( $item['title'] ),
					esc_html( 'course' === $item['type'] ? __( 'course', 'flotille-bridge-to-fluent' ) : __( 'space', 'flotille-bridge-to-fluent' ) )
				);
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/**
	 * The account page's address (FluentCart's account page on the shop site), or an empty string.
	 *
	 * @param string $tab A tab, or empty for the page itself.
	 * @return string
	 */
	public static function url( string $tab = '' ): string {
		$switched = is_multisite() && get_current_blog_id() !== Settings::shop_site();
		if ( $switched ) {
			switch_to_blog( Settings::shop_site() );
		}
		$store = get_option( 'fluent_cart_store_settings', array() );
		$id    = is_array( $store ) && is_numeric( $store['customer_profile_page_id'] ?? null ) ? (int) $store['customer_profile_page_id'] : 0;
		$page  = $id > 0 ? get_post( $id ) : null;
		$url   = $page instanceof \WP_Post && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
		if ( $switched ) {
			restore_current_blog();
		}
		if ( '' === $url || '' === $tab || ! isset( self::TABS[ $tab ] ) ) {
			return $url;
		}
		return trailingslashit( $url ) . self::TABS[ $tab ] . '/';
	}

	/**
	 * One link in FluentCommunity's main menu: "My account" to the account page (Account part on), otherwise "My
	 * points" to the points page. FluentCommunity's menu settings can move or hide it.
	 *
	 * @param mixed $items Menu items by slug.
	 * @return mixed
	 */
	public static function menu_item( $items ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}
		$url   = Settings::part( 'account' ) ? self::url() : '';
		$title = __( 'My account', 'flotille-bridge-to-fluent' );
		if ( '' === $url && Settings::part( 'points' ) ) {
			$url   = Settings::points_page_url();
			$title = __( 'My points', 'flotille-bridge-to-fluent' );
		}
		if ( '' === $url ) {
			return $items;
		}
		$items['flotille_bridge_account'] = array(
			'slug'         => 'flotille_bridge_account',
			'title'        => $title,
			'is_system'    => 'yes',
			'is_locked'    => 'no',
			'enabled'      => 'yes',
			'permalink'    => $url,
			'link_classes' => 'fcom_flotille_bridge_account',
			'shape_svg'    => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.5 20a7.5 7.5 0 0 1 15 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>',
		);
		return $items;
	}
}
