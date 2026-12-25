<?php
/**
 * FluentCRM automation step "Remove points": removes points from the contact's member, never below zero.
 *
 * Loaded only when FluentCRM is active.
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The step.
 */
final class Crm_Remove_Points extends Crm_Add_Points {

	/** This step removes points. */
	protected const REMOVES = true;
}
