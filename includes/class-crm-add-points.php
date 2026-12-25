<?php
/**
 * FluentCRM automation step "Add points": adds points to the contact's member, once per run of the step.
 *
 * Loaded only when FluentCRM is active (it extends FluentCRM's BaseAction).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

use FluentCrm\App\Services\Funnel\BaseAction;
use FluentCrm\App\Services\Funnel\FunnelHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The step.
 */
class Crm_Add_Points extends BaseAction {

	/** Whether this step removes points (Crm_Remove_Points). */
	protected const REMOVES = false;

	/**
	 * Registers the step with FluentCRM.
	 */
	public function __construct() {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- FluentCRM's property.
		$this->actionName = static::REMOVES ? 'flotille_bridge_remove_points' : 'flotille_bridge_add_points';
		$this->priority   = 90;
		parent::__construct();
	}

	/**
	 * The step in the automation editor.
	 *
	 * @return array<string, mixed>
	 */
	public function getBlock() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		return array(
			'category'    => __( 'Points', 'flotille-bridge-to-fluent' ),
			'title'       => static::REMOVES ? __( 'Remove points', 'flotille-bridge-to-fluent' ) : __( 'Add points', 'flotille-bridge-to-fluent' ),
			'description' => static::REMOVES
				? __( 'Remove points from the contact (never below zero).', 'flotille-bridge-to-fluent' )
				: __( 'Add points to the contact.', 'flotille-bridge-to-fluent' ),
			'icon'        => static::REMOVES ? 'fc-icon-remove_tag' : 'fc-icon-apply_tag',
			'settings'    => array(
				'points' => 10,
				'note'   => '',
			),
		);
	}

	/**
	 * The step's settings.
	 *
	 * @return array<string, mixed>
	 */
	public function getBlockFields() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- FluentCRM's method name.
		return array(
			'title'     => static::REMOVES ? __( 'Remove points', 'flotille-bridge-to-fluent' ) : __( 'Add points', 'flotille-bridge-to-fluent' ),
			'sub_title' => __( 'Only contacts with an account on the website have points.', 'flotille-bridge-to-fluent' ),
			'fields'    => array(
				'points' => array(
					'type'  => 'input-number',
					'label' => __( 'Points', 'flotille-bridge-to-fluent' ),
				),
				'note'   => array(
					'type'        => 'input-text',
					'label'       => __( 'Note in the points history', 'flotille-bridge-to-fluent' ),
					'placeholder' => __( 'Optional', 'flotille-bridge-to-fluent' ),
				),
			),
		);
	}

	/**
	 * Runs the step for a contact.
	 *
	 * @param mixed $subscriber           Contact.
	 * @param mixed $sequence             Step, with its settings.
	 * @param mixed $funnel_subscriber_id The contact's run of the automation.
	 * @param mixed $funnel_metric        Metric.
	 * @return void
	 */
	public function handle( $subscriber, $sequence, $funnel_subscriber_id, $funnel_metric ) {
		unset( $funnel_metric );
		$settings = Points_Community::prop( $sequence, 'settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$points   = is_numeric( $settings['points'] ?? null ) ? abs( (int) $settings['points'] ) : 0;
		$user     = Crm::user_of( $subscriber );
		$step     = (int) Points_Community::prop( $sequence, 'id', 0 );
		if ( ! Settings::part( 'points' ) || $user < 1 || $points < 1 || $points > 100000 ) {
			FunnelHelper::changeFunnelSubSequenceStatus( $funnel_subscriber_id, $step, 'skipped' );
			return;
		}
		$note = is_string( $settings['note'] ?? null ) ? sanitize_text_field( $settings['note'] ) : '';
		$id   = Ledger::add(
			$user,
			static::REMOVES ? -$points : $points,
			Points::AUTOMATION,
			array(
				// Once per run of this step, even if FluentCRM runs it again; a removal never goes below zero.
				'ref'   => 'automation/' . get_current_blog_id() . '/' . (int) $funnel_subscriber_id . '/' . $step,
				'floor' => static::REMOVES,
				'note'  => $note,
			)
		);
		if ( $id < 1 ) {
			FunnelHelper::changeFunnelSubSequenceStatus( $funnel_subscriber_id, $step, 'skipped' );
		}
	}
}
