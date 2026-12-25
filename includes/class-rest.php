<?php
/**
 * REST routes (namespace `flotille-bridge-to-fluent/v1`), all declared through Routes:
 *
 * - `points/redeem` (POST): a logged-in member spends their own points on a reward, on the shop site.
 * - For the plugin's managers (network administrators; administrators on a single site), policy manage_site refined
 *   by Settings::can_manage(): `points/entries` (GET), `points/adjust` (POST), `points/summary` (GET), `members`
 *   (GET, search), `settings` (GET, POST), `contacts/copy` (POST), `community/summary` (GET), `community/member`
 *   (GET).
 *
 * Input is checked by each route's schema and again where it is used. The settings route also lists the shop site's
 * published pages (to choose the points page).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's REST routes.
 */
final class Rest {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		$manager = array(
			'policy' => 'manage_site',
			'refine' => array( __CLASS__, 'manager' ),
		);
		$int     = static fn( int $min, int $max, bool $required = false ): array => array(
			'type'     => 'integer',
			'minimum'  => $min,
			'maximum'  => $max,
			'required' => $required,
		);

		Routes::rest(
			'/points/redeem',
			array(
				array(
					'methods'  => WP_REST_Server::CREATABLE,
					'callback' => array( __CLASS__, 'redeem' ),
					'policy'   => 'logged_in',
					'reason'   => 'A member spends their own points; the member is always the logged-in user, never a parameter.',
					'refine'   => array( __CLASS__, 'points_on' ),
					'args'     => array(
						'reward' => array(
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 20,
						),
					),
				),
			)
		);
		Routes::rest(
			'/points/entries',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'entries' ),
					'args'     => array(
						'page'     => $int( 1, 100000 ),
						'per_page' => $int( 1, 100 ),
						'user'     => $int( 0, PHP_INT_MAX ),
						'event'    => array(
							'type'      => 'string',
							'maxLength' => 40,
						),
						'search'   => array(
							'type'      => 'string',
							'maxLength' => 100,
						),
					),
				),
			)
		);
		Routes::rest(
			'/points/adjust',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::CREATABLE,
					'callback' => array( __CLASS__, 'adjust' ),
					'args'     => array(
						'user'   => $int( 1, PHP_INT_MAX, true ),
						'points' => $int( -100000, 100000, true ),
						'reason' => array(
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 255,
						),
					),
				),
			)
		);
		Routes::rest(
			'/points/summary',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'summary' ),
				),
			)
		);
		Routes::rest(
			'/members',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'members' ),
					'args'     => array(
						'search'  => array(
							'type'      => 'string',
							'maxLength' => 100,
						),
						'include' => $int( 0, PHP_INT_MAX ),
					),
				),
			)
		);
		Routes::rest(
			'/settings',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'get_settings' ),
				),
				$manager + array(
					'methods'  => WP_REST_Server::EDITABLE,
					'callback' => array( __CLASS__, 'save_settings' ),
					'args'     => array(
						'settings' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		Routes::rest(
			'/contacts/copy',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::CREATABLE,
					'callback' => array( __CLASS__, 'copy_contacts' ),
					'args'     => array(
						'site' => $int( 1, PHP_INT_MAX, true ),
						'page' => $int( 1, 100000 ),
					),
				),
			)
		);
		Routes::rest(
			'/community/summary',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'community_summary' ),
					'args'     => array(
						'refresh' => array( 'type' => 'boolean' ),
					),
				),
			)
		);
		Routes::rest(
			'/community/member',
			array(
				$manager + array(
					'methods'  => WP_REST_Server::READABLE,
					'callback' => array( __CLASS__, 'community_member' ),
					'args'     => array(
						'user' => $int( 1, PHP_INT_MAX, true ),
					),
				),
			)
		);
	}

	/**
	 * Refinement: the plugin's managers only (network administrators on a network).
	 *
	 * @return true|WP_Error
	 */
	public static function manager() {
		if ( ! Settings::can_manage() ) {
			// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own message, already translated by WordPress.
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * Refinement: the Points part is on.
	 *
	 * @return true|WP_Error
	 */
	public static function points_on() {
		if ( ! Settings::part( 'points' ) ) {
			return new WP_Error( 'flotille_bridge_to_fluent_points_off', __( 'Points are switched off.', 'flotille-bridge-to-fluent' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * POST points/redeem.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function redeem( WP_REST_Request $request ) {
		$result = Rewards::redeem( get_current_user_id(), (string) $request->get_param( 'reward' ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result );
	}

	/**
	 * GET points/entries: history rows with names (member, site, event).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function entries( WP_REST_Request $request ): WP_REST_Response {
		$result = Ledger::entries(
			array(
				'user'     => (int) $request->get_param( 'user' ),
				'event'    => (string) $request->get_param( 'event' ),
				'search'   => (string) $request->get_param( 'search' ),
				'page'     => (int) ( $request->get_param( 'page' ) ?? 1 ),
				'per_page' => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
			)
		);
		$labels = Points::labels();
		$items  = array();
		foreach ( $result['items'] as $row ) {
			$user    = get_userdata( $row['user_id'] );
			$actor   = $row['actor_id'] > 0 ? get_userdata( $row['actor_id'] ) : false;
			$items[] = $row + array(
				'member'      => $user ? $user->display_name : '#' . $row['user_id'],
				'member_mail' => $user ? $user->user_email : '',
				'actor'       => $actor ? $actor->display_name : '',
				'event_label' => $labels[ $row['event'] ] ?? $row['event'],
				'site'        => self::site_name( $row['site_id'] ),
				'date'        => Crm::date( $row['created_at'] ),
			);
		}
		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		return $response;
	}

	/**
	 * POST points/adjust: a manual change with a reason.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function adjust( WP_REST_Request $request ) {
		$user   = (int) $request->get_param( 'user' );
		$result = Crm::adjust( $user, $request->get_param( 'points' ), $request->get_param( 'reason' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'id'      => $result,
				'balance' => Ledger::balance( $user ),
			)
		);
	}

	/**
	 * GET points/summary.
	 *
	 * @return WP_REST_Response
	 */
	public static function summary(): WP_REST_Response {
		return new WP_REST_Response( Ledger::totals() );
	}

	/**
	 * GET members: accounts of the network matching a search (name, login, email), at most 20; or one by ID.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function members( WP_REST_Request $request ): WP_REST_Response {
		$args = array(
			'blog_id' => 0,
			'number'  => 20,
			'fields'  => array( 'ID', 'display_name', 'user_email' ),
			'orderby' => 'display_name',
		);
		$id   = (int) $request->get_param( 'include' );
		if ( $id > 0 ) {
			$args['include'] = array( $id );
		} else {
			$search = trim( (string) $request->get_param( 'search' ) );
			if ( '' === $search ) {
				return new WP_REST_Response( array() );
			}
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$users = array();
		foreach ( get_users( $args ) as $user ) {
			$users[] = array(
				'id'      => (int) $user->ID,
				'label'   => $user->display_name . ' (' . $user->user_email . ')',
				'balance' => Ledger::balance( (int) $user->ID ),
			);
		}
		return new WP_REST_Response( $users );
	}

	/**
	 * GET settings: the settings, the events and the sites.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_settings(): WP_REST_Response {
		return new WP_REST_Response( self::settings_payload() );
	}

	/**
	 * POST settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $request ): WP_REST_Response {
		$settings = $request->get_param( 'settings' );
		Settings::update( is_array( $settings ) ? $settings : array() );
		return new WP_REST_Response( self::settings_payload() );
	}

	/**
	 * What the settings screen needs.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings_payload(): array {
		$sites = array();
		foreach ( is_multisite() ? get_sites(
			array(
				'number'   => 500,
				'archived' => 0,
				'deleted'  => 0,
			)
		) : array() as $site ) {
			$sites[] = array(
				'id'   => (int) $site->blog_id,
				'name' => self::site_name( (int) $site->blog_id ),
			);
		}
		$switched = is_multisite() && get_current_blog_id() !== Settings::shop_site();
		if ( $switched ) {
			switch_to_blog( Settings::shop_site() );
		}
		$pages = array();
		$found = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 300,
				'sort_column' => 'post_title',
			)
		);
		foreach ( is_array( $found ) ? $found : array() as $page ) {
			$pages[] = array(
				'id'   => (int) $page->ID,
				'name' => '' !== $page->post_title ? $page->post_title : '#' . $page->ID,
			);
		}
		if ( $switched ) {
			restore_current_blog();
		}
		return array(
			'settings' => Settings::all(),
			'events'   => Points::events(),
			'sites'    => $sites,
			'pages'    => $pages,
			'defaults' => array(
				'email_subject' => Settings::default_subject(),
				'email_body'    => Settings::default_body(),
			),
		);
	}

	/**
	 * POST contacts/copy: copies one page of a subsite's contacts to the main CRM.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function copy_contacts( WP_REST_Request $request ) {
		$result = Contacts::copy_page( (int) $request->get_param( 'site' ), (int) ( $request->get_param( 'page' ) ?? 1 ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result );
	}

	/**
	 * GET community/summary.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function community_summary( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Community::summary( (bool) $request->get_param( 'refresh' ) ) );
	}

	/**
	 * GET community/member: a member's spaces and courses on each site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function community_member( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Community::member( (int) $request->get_param( 'user' ) ) );
	}

	/**
	 * A site's name (its title, or its address).
	 *
	 * @param int $site_id Site.
	 * @return string
	 */
	public static function site_name( int $site_id ): string {
		if ( ! is_multisite() ) {
			return (string) get_bloginfo( 'name' );
		}
		$site = get_site( $site_id );
		if ( ! $site ) {
			return '#' . $site_id;
		}
		$name = (string) $site->blogname;
		return '' !== $name ? $name : $site->domain . $site->path;
	}
}
