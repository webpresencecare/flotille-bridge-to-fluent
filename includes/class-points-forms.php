<?php
/**
 * Points for Fluent Forms entries sent by logged-in members, from the chosen forms (or every form when none is
 * chosen).
 *
 * @package Flotille\Bridge_To_Fluent
 */

declare( strict_types=1 );

namespace Flotille\Bridge_To_Fluent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fluent Forms' action.
 */
final class Points_Forms {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'sent' ), 20, 3 );
	}

	/**
	 * A form entry was saved.
	 *
	 * @param int|mixed    $entry_id  Entry ID.
	 * @param mixed        $form_data Submitted values.
	 * @param object|mixed $form      Form.
	 * @return void
	 */
	public static function sent( $entry_id, $form_data, $form ): void {
		unset( $form_data );
		$user    = get_current_user_id();
		$form_id = (int) Points_Community::prop( $form, 'id', 0 );
		$chosen  = Settings::all()['points']['forms'];
		if ( $user < 1 || $form_id < 1 || (int) $entry_id < 1 || ( $chosen && ! in_array( $form_id, $chosen, true ) ) ) {
			return;
		}
		Points::earn( 'form', $user, 'form/' . Points::site() . '/' . (int) $entry_id );
	}
}
