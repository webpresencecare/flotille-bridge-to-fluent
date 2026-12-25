<?php
/**
 * Privacy: suggested text for the privacy policy, and WordPress's personal data exporter and eraser (Tools, Export
 * Personal Data and Erase Personal Data).
 *
 * Personal data kept by the plugin: the points history (a member's account ID, points, what earned or spent them,
 * notes written by administrators, coupon codes of rewards, the site and the time). The exporter lists every row of
 * the member's history; the eraser deletes it. Contacts copied to the CRM site's FluentCRM and coupons made in
 * FluentCart belong to those plugins; while deletions travel between sites, Contacts adds its own eraser for the
 * FluentCRM contacts of the network.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Policy text, exporter and eraser.
 */
final class Privacy {

	/** Rows handled per exporter page. */
	public const PER_PAGE = 100;

	/** Exporter and eraser ID. */
	public const ID = 'flotille-bridge-to-fluent';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested text for each site's privacy policy (Settings, Privacy, Policy guide).
	 *
	 * @return void
	 */
	public static function policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'Members with an account collect points for actions in the community, referrals, orders and forms. For each change of points this website keeps the member’s account, the points, what earned or spent them, a note when an administrator changed them, the code of a reward coupon, the site and the time. Members see their own points; administrators of the network see everyone’s. The history is deleted with the member’s account, or on request.', 'flotille-bridge-to-fluent' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If the network copies contacts between its sites’ mailing lists, a contact added on one site (email address, name, subscription status) is also added to the main mailing list, tagged with that site. Unsubscribing from the main mailing list also unsubscribes from the sites’ lists.', 'flotille-bridge-to-fluent' );
		if ( Settings::all()['contacts']['deletions'] ) {
			$text .= ' ' . esc_html__( 'Deleting a contact, or a request to erase personal data, deletes it on the other sites too.', 'flotille-bridge-to-fluent' );
		}
		$text .= '</p>';
		wp_add_privacy_policy_content( 'Flotille Bridge to Fluent', wp_kses_post( $text ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ): array {
		$exporters             = (array) $exporters;
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Points', 'flotille-bridge-to-fluent' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ): array {
		$erasers             = (array) $erasers;
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Points', 'flotille-bridge-to-fluent' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exporter: every row of the member's points history.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$user = get_user_by( 'email', (string) $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$rows = Ledger::entries(
			array(
				'user'     => (int) $user->ID,
				'page'     => max( 1, (int) $page ),
				'per_page' => self::PER_PAGE,
			)
		);
		$data = array();
		foreach ( $rows['items'] as $row ) {
			$data[] = array(
				'group_id'    => self::ID,
				'group_label' => __( 'Points', 'flotille-bridge-to-fluent' ),
				'item_id'     => 'flotille-bridge-to-fluent-points-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'flotille-bridge-to-fluent' ),
						'value' => $row['created_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Points', 'flotille-bridge-to-fluent' ),
						'value' => Crm::signed( $row['points'] ),
					),
					array(
						'name'  => __( 'What', 'flotille-bridge-to-fluent' ),
						'value' => Blocks::member_text( $row ),
					),
					array(
						'name'  => __( 'Site', 'flotille-bridge-to-fluent' ),
						'value' => Rest::site_name( $row['site_id'] ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $rows['items'] ) < self::PER_PAGE,
		);
	}

	/**
	 * Eraser: deletes the member's points history.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$user    = get_user_by( 'email', (string) $email );
		$removed = $user ? Ledger::delete_user( (int) $user->ID ) : 0;
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
