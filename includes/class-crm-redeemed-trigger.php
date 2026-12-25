<?php
/**
 * FluentCRM automation trigger "Points redeemed": starts when a member redeems points for a coupon (on the shop
 * site's FluentCRM). The coupon code is the smart code {{bridge_points.last_coupon}}.
 *
 * Loaded only when FluentCRM is active (it extends FluentCRM's BaseTrigger).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use FluentCrm\App\Services\Funnel\BaseTrigger;
use FluentCrm\App\Services\Funnel\FunnelHelper;
use FluentCrm\App\Services\Funnel\FunnelProcessor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The trigger.
 */
final class Crm_Redeemed_Trigger extends BaseTrigger {

	/**
	 * Registers the trigger with FluentCRM.
	 */
	public function __construct() {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- FluentCRM's properties.
		$this->triggerName  = 'flotille_bridge_to_fluent_points_redeemed';
		$this->priority     = 20;
		$this->actionArgNum = 4;
		// phpcs:enable
		parent::__construct();
	}

	/**
	 * The trigger in the automation editor.
	 *
	 * @return array<string, string>
	 */
	public function getTrigger() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		return array(
			'category'    => __( 'Points', 'flotille-bridge-to-fluent' ),
			'label'       => __( 'Points redeemed', 'flotille-bridge-to-fluent' ),
			'description' => __( 'Starts when a member spends points on a reward. The coupon code is {{bridge_points.last_coupon}}.', 'flotille-bridge-to-fluent' ),
			'icon'        => 'fc-icon-trigger',
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, string>
	 */
	public function getFunnelSettingsDefaults() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		return array( 'subscription_status' => 'subscribed' );
	}

	/**
	 * Default conditions: run again for each reward.
	 *
	 * @param mixed $funnel Automation.
	 * @return array<string, string>
	 */
	public function getFunnelConditionDefaults( $funnel ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		unset( $funnel );
		return array( 'run_multiple' => 'yes' );
	}

	/**
	 * Settings in the automation editor.
	 *
	 * @param mixed $funnel Automation.
	 * @return array<string, mixed>
	 */
	public function getSettingsFields( $funnel ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		unset( $funnel );
		return array(
			'title'     => __( 'Points redeemed', 'flotille-bridge-to-fluent' ),
			'sub_title' => __( 'Starts when a member spends points on a reward.', 'flotille-bridge-to-fluent' ),
			'fields'    => array(
				'subscription_status' => array(
					'type'        => 'option_selectors',
					'option_key'  => 'editable_statuses',
					'is_multiple' => false,
					'label'       => __( 'Subscription status of a new contact', 'flotille-bridge-to-fluent' ),
				),
			),
		);
	}

	/**
	 * Conditions in the automation editor.
	 *
	 * @param mixed $funnel Automation.
	 * @return array<string, mixed>
	 */
	public function getConditionFields( $funnel ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		unset( $funnel );
		return array(
			'run_multiple' => array(
				'type'        => 'yes_no_check',
				'label'       => '',
				'check_label' => __( 'Run again for each reward', 'flotille-bridge-to-fluent' ),
			),
		);
	}

	/**
	 * Starts the automation for the member.
	 *
	 * @param mixed $funnel        Automation.
	 * @param mixed $original_args The action's arguments: user ID, code, reward, history row.
	 * @return void
	 */
	public function handle( $funnel, $original_args ) {
		$args = is_array( $original_args ) ? $original_args : array();
		$user = get_userdata( (int) ( $args[0] ?? 0 ) );
		if ( ! $user ) {
			return;
		}
		$settings = Points_Community::prop( $funnel, 'settings', array() );
		$status   = is_array( $settings ) && is_string( $settings['subscription_status'] ?? null ) ? $settings['subscription_status'] : 'subscribed';
		$data     = array(
			'email'      => $user->user_email,
			'first_name' => $user->first_name,
			'last_name'  => $user->last_name,
			'user_id'    => $user->ID,
			'status'     => $status,
		);
		$contact  = FunnelHelper::getSubscriber( $user->user_email );
		$id       = (int) Points_Community::prop( $funnel, 'id', 0 );
		if ( $contact && FunnelHelper::ifAlreadyInFunnel( $id, (int) Points_Community::prop( $contact, 'id', 0 ) ) ) {
			$conditions = Points_Community::prop( $funnel, 'conditions', array() );
			if ( ! is_array( $conditions ) || 'yes' !== ( $conditions['run_multiple'] ?? 'yes' ) ) {
				return;
			}
			FunnelHelper::removeSubscribersFromFunnel( $id, array( (int) Points_Community::prop( $contact, 'id', 0 ) ) );
		}
		( new FunnelProcessor() )->startFunnelSequence(
			$funnel,
			$data,
			array(
				'source_trigger_name' => $this->triggerName, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- FluentCRM's property.
				'source_ref_id'       => (int) ( $args[3] ?? 0 ),
			),
			$contact ? $contact : false
		);
	}
}
