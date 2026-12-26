<?php
/**
 * Points in FluentCRM, on every site where FluentCRM runs (the balance is the network's):
 *
 * - a "Points" section on each contact: balance and recent history, and for the plugin's managers (network
 *   administrators; administrators on a single site) an "Adjust points" form in FluentCRM's own drawer;
 * - smart codes {{bridge_points.balance}} and {{bridge_points.last_coupon}};
 * - automation steps "Add points" and "Remove points", the trigger "Points redeemed", and a "Points balance"
 *   condition for automations and contact filters.
 *
 * Contacts are linked to members by their WordPress account, or by email when FluentCRM has no account for them.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCRM's extension points.
 */
final class Crm {

	/** Profile section key. */
	public const SECTION = 'flotille_bridge_points';

	/** Smart code group and condition group. */
	public const GROUP = 'bridge_points';

	/** History rows shown on a contact. */
	public const ROWS = 20;

	/** Comparisons the balance condition knows. */
	public const OPERATORS = array( '>', '<', '=', '!=', '>=', '<=' );

	/**
	 * Hooks (FluentCRM fires its after_init on init, late).
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'fluent_crm/after_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the section, smart codes, automation parts and condition.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'FluentCrmApi' ) ) {
			return;
		}
		$extender = FluentCrmApi( 'extender' );
		$extender->addProfileSection( self::SECTION, __( 'Points', 'flotille-bridge-to-fluent' ), array( __CLASS__, 'section' ), array( __CLASS__, 'save_section' ) );
		$extender->addSmartCode(
			self::GROUP,
			__( 'Points', 'flotille-bridge-to-fluent' ),
			array(
				'balance'     => __( 'Points balance', 'flotille-bridge-to-fluent' ),
				'last_coupon' => __( 'Last reward coupon code', 'flotille-bridge-to-fluent' ),
			),
			array( __CLASS__, 'smart_code' )
		);
		if ( class_exists( '\FluentCrm\App\Services\Funnel\BaseAction' ) ) {
			new Crm_Add_Points();
			new Crm_Remove_Points();
		}
		if ( class_exists( '\FluentCrm\App\Services\Funnel\BaseTrigger' ) ) {
			new Crm_Redeemed_Trigger();
		}
		add_filter( 'fluentcrm_automation_condition_groups', array( __CLASS__, 'condition_group' ) );
		add_filter( 'fluentcrm_advanced_filter_options', array( __CLASS__, 'condition_group' ) );
		add_filter( 'fluentcrm_automation_conditions_assess_' . self::GROUP, array( __CLASS__, 'assess' ), 10, 3 );
		add_action( 'fluentcrm_contacts_filter_' . self::GROUP, array( __CLASS__, 'filter_contacts' ), 10, 2 );
	}

	/**
	 * The WordPress account of a contact: its own, or the one with its email.
	 *
	 * @param mixed $contact FluentCRM contact.
	 * @return int
	 */
	public static function user_of( $contact ): int {
		$user = (int) Points_Community::prop( $contact, 'user_id', 0 );
		if ( $user > 0 && get_userdata( $user ) ) {
			return $user;
		}
		$email = Points_Community::prop( $contact, 'email', '' );
		$found = is_string( $email ) && is_email( $email ) ? get_user_by( 'email', $email ) : false;
		return $found ? (int) $found->ID : 0;
	}

	/**
	 * The contact's Points section.
	 *
	 * @param array<string, mixed>|mixed $content Section so far.
	 * @param mixed                      $contact Contact.
	 * @return array<string, mixed>
	 */
	public static function section( $content, $contact ): array {
		$content = is_array( $content ) ? $content : array();
		$user    = self::user_of( $contact );

		$content['heading'] = __( 'Points', 'flotille-bridge-to-fluent' );
		if ( $user < 1 ) {
			$content['content_html'] = '<p>' . esc_html__( 'This contact has no account on the website, so no points.', 'flotille-bridge-to-fluent' ) . '</p>';
			return $content;
		}
		$content['content_html'] = self::section_html( $user );
		if ( Settings::can_manage() ) {
			$content['crud'] = array(
				'btn_label'    => __( 'Adjust points', 'flotille-bridge-to-fluent' ),
				'form_heading' => __( 'Adjust points', 'flotille-bridge-to-fluent' ),
				'save_btn'     => __( 'Save', 'flotille-bridge-to-fluent' ),
				'fields'       => array(
					'points' => array(
						'type'          => 'input-number',
						'label'         => __( 'Points to add (a minus sign removes them)', 'flotille-bridge-to-fluent' ),
						'default_value' => '',
					),
					'reason' => array(
						'type'          => 'input-text',
						'label'         => __( 'Reason (kept in the history)', 'flotille-bridge-to-fluent' ),
						'default_value' => '',
					),
				),
			);
		}
		return $content;
	}

	/**
	 * Saves the Adjust points form.
	 *
	 * @param mixed $response Response so far.
	 * @param mixed $data     Sent values.
	 * @param mixed $contact  Contact.
	 * @return array{message: string}|\WP_Error
	 */
	public static function save_section( $response, $data, $contact ) {
		unset( $response );
		$data   = is_array( $data ) ? $data : array();
		$result = self::adjust( self::user_of( $contact ), $data['points'] ?? 0, $data['reason'] ?? '' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array( 'message' => __( 'Points saved.', 'flotille-bridge-to-fluent' ) );
	}

	/**
	 * A manual change by the current user (they must manage the plugin; a reason is required).
	 *
	 * @param int   $user_id Member.
	 * @param mixed $points  Points (negative removes).
	 * @param mixed $reason  Reason.
	 * @return int|\WP_Error The history row.
	 */
	public static function adjust( int $user_id, $points, $reason ) {
		if ( ! Settings::can_manage() ) {
			// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own message, already translated by WordPress.
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$points = is_numeric( $points ) ? (int) $points : 0;
		$reason = is_scalar( $reason ) ? trim( sanitize_text_field( (string) $reason ) ) : '';
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'flotille_bridge_to_fluent_no_member', __( 'This member does not exist.', 'flotille-bridge-to-fluent' ), array( 'status' => 404 ) );
		}
		if ( 0 === $points || abs( $points ) > 100000 ) {
			return new \WP_Error( 'flotille_bridge_to_fluent_bad_points', __( 'Enter a number of points between -100000 and 100000, other than 0.', 'flotille-bridge-to-fluent' ), array( 'status' => 400 ) );
		}
		if ( '' === $reason ) {
			return new \WP_Error( 'flotille_bridge_to_fluent_no_reason', __( 'Enter a reason.', 'flotille-bridge-to-fluent' ), array( 'status' => 400 ) );
		}
		$id = Ledger::add(
			$user_id,
			$points,
			Points::MANUAL,
			array(
				'note'  => $reason,
				'actor' => get_current_user_id(),
			)
		);
		if ( $id < 1 ) {
			return new \WP_Error( 'flotille_bridge_to_fluent_busy', __( 'The points could not be saved. Please try again.', 'flotille-bridge-to-fluent' ), array( 'status' => 409 ) );
		}
		return $id;
	}

	/**
	 * The section's HTML: balance and recent history (FluentCRM sanitises it again before showing it).
	 *
	 * @param int $user_id Member.
	 * @return string
	 */
	public static function section_html( int $user_id ): string {
		$balance = Ledger::balance( $user_id );
		$rows    = Ledger::entries(
			array(
				'user'     => $user_id,
				'per_page' => self::ROWS,
			)
		);
		$html    = '<p><strong>' . esc_html(
			sprintf(
				/* translators: %s: a number of points. */
				_n( 'Balance: %s point', 'Balance: %s points', $balance, 'flotille-bridge-to-fluent' ),
				number_format_i18n( $balance )
			)
		) . '</strong></p>';
		if ( ! $rows['items'] ) {
			return $html . '<p>' . esc_html__( 'No points yet.', 'flotille-bridge-to-fluent' ) . '</p>';
		}
		$html .= '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'flotille-bridge-to-fluent' ) . '</th><th>' . esc_html__( 'Points', 'flotille-bridge-to-fluent' ) . '</th><th>' . esc_html__( 'What', 'flotille-bridge-to-fluent' ) . '</th></tr></thead><tbody>';
		foreach ( $rows['items'] as $row ) {
			$html .= '<tr><td>' . esc_html( self::date( $row['created_at'] ) ) . '</td><td>' . esc_html( self::signed( $row['points'] ) ) . '</td><td>' . esc_html( self::describe( $row ) ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		if ( $rows['total'] > self::ROWS && Settings::can_manage() ) {
			$html .= '<p><a href="' . esc_url( Admin::url( 'points', array( 'user' => $user_id ) ) ) . '">' . esc_html__( 'Whole history', 'flotille-bridge-to-fluent' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * A history row in words: the event, then its note.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string
	 */
	public static function describe( array $row ): string {
		$labels = Points::labels();
		$event  = (string) $row['event'];
		$text   = $labels[ $event ] ?? $event;
		$note   = (string) $row['note'];
		/* translators: 1: what earned or spent the points, 2: a note. */
		return '' !== $note ? sprintf( _x( '%1$s: %2$s', 'points event and note', 'flotille-bridge-to-fluent' ), $text, $note ) : $text;
	}

	/**
	 * Points with their sign.
	 *
	 * @param int $points Points.
	 * @return string
	 */
	public static function signed( int $points ): string {
		return ( $points > 0 ? '+' : '' ) . number_format_i18n( $points );
	}

	/**
	 * A stored (UTC) date in the site's format and time zone.
	 *
	 * @param string $utc Date.
	 * @return string
	 */
	public static function date( string $utc ): string {
		$time = strtotime( $utc . ' UTC' );
		return false === $time ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * A date stored in the site's time zone (FluentCommunity's), in the site's format.
	 *
	 * @param string $local Date.
	 * @return string
	 */
	public static function local_date( string $local ): string {
		$text = mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $local );
		return is_string( $text ) ? $text : '';
	}

	/**
	 * Smart codes: {{bridge_points.balance}}, {{bridge_points.last_coupon}}.
	 *
	 * @param mixed $code      The whole code.
	 * @param mixed $value_key Which value.
	 * @param mixed $fallback  Value when empty.
	 * @param mixed $contact   Contact.
	 * @return string
	 */
	public static function smart_code( $code, $value_key, $fallback, $contact ): string {
		unset( $code );
		$user = self::user_of( $contact );
		$text = match ( $value_key ) {
			'balance'     => $user > 0 ? number_format_i18n( Ledger::balance( $user ) ) : '0',
			'last_coupon' => $user > 0 ? Ledger::last_detail( $user, Points::REDEEM ) : '',
			default       => '',
		};
		return '' !== $text ? $text : ( is_scalar( $fallback ) ? (string) $fallback : '' );
	}

	/**
	 * The "Points" condition group (automations and contact filters).
	 *
	 * @param mixed $groups Groups.
	 * @return array<string, mixed>
	 */
	public static function condition_group( $groups ): array {
		$groups                = is_array( $groups ) ? $groups : array();
		$groups[ self::GROUP ] = array(
			'label'    => __( 'Points', 'flotille-bridge-to-fluent' ),
			'value'    => self::GROUP,
			'children' => array(
				array(
					'label' => __( 'Points balance', 'flotille-bridge-to-fluent' ),
					'value' => 'balance',
					'type'  => 'numeric',
				),
			),
		);
		return $groups;
	}

	/**
	 * Assesses the condition in an automation.
	 *
	 * @param mixed $result     Result so far.
	 * @param mixed $conditions Conditions of the group.
	 * @param mixed $contact    Contact.
	 * @return bool
	 */
	public static function assess( $result, $conditions, $contact ): bool {
		unset( $result );
		$balance = Ledger::balance( self::user_of( $contact ) );
		foreach ( is_array( $conditions ) ? $conditions : array() as $condition ) {
			if ( ! is_array( $condition ) || 'balance' !== ( $condition['data_key'] ?? '' ) ) {
				continue;
			}
			if ( ! self::compare( $balance, (string) ( $condition['operator'] ?? '' ), $condition['data_value'] ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compares a balance.
	 *
	 * @param int    $balance  Balance.
	 * @param string $operator Operator.
	 * @param mixed  $value    Value.
	 * @return bool False for an unknown operator or a value that is not a number.
	 */
	public static function compare( int $balance, string $operator, $value ): bool {
		if ( ! is_numeric( $value ) ) {
			return false;
		}
		$value = (int) $value;
		return match ( $operator ) {
			'>'     => $balance > $value,
			'<'     => $balance < $value,
			'='     => $balance === $value,
			'!='    => $balance !== $value,
			'>='    => $balance >= $value,
			'<='    => $balance <= $value,
			default => false,
		};
	}

	/**
	 * Filters FluentCRM's contact list by points balance. Members without points have a balance of 0, and so do
	 * contacts without a linked account (`user_id`): unlike the automation condition, the filter does not look accounts
	 * up by email.
	 *
	 * @param mixed $query   FluentCRM's query (by reference in FluentCRM's call).
	 * @param mixed $filters Filters of the group.
	 * @return void
	 */
	public static function filter_contacts( $query, $filters ): void {
		global $wpdb;
		if ( ! is_object( $query ) || ! method_exists( $query, 'whereRaw' ) ) {
			return;
		}
		$table = Ledger::table();
		foreach ( is_array( $filters ) ? $filters : array() as $filter ) {
			$operator = is_array( $filter ) ? (string) ( $filter['operator'] ?? '' ) : '';
			$value    = is_array( $filter ) ? ( $filter['value'] ?? null ) : null;
			if ( 'balance' !== ( $filter['property'] ?? '' ) || ! in_array( $operator, self::OPERATORS, true ) || ! is_numeric( $value ) ) {
				continue;
			}
			// The operator comes from the list above; the value is a placeholder.
			if ( self::compare( 0, $operator, $value ) ) {
				// Balance 0 matches: everyone except members whose balance does not match.
				$sql = $wpdb->prepare( "(user_id IS NULL OR user_id = 0 OR user_id NOT IN (SELECT user_id FROM {$table} GROUP BY user_id HAVING NOT (SUM(points) {$operator} %d)))", (int) $value ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and a listed operator.
			} else {
				$sql = $wpdb->prepare( "user_id IN (SELECT user_id FROM {$table} GROUP BY user_id HAVING SUM(points) {$operator} %d)", (int) $value ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and a listed operator.
			}
			$query->whereRaw( $sql );
		}
	}
}
