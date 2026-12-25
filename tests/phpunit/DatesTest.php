<?php
/**
 * FluentCommunity dates: the settings and the script are printed once in the portal.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Dates;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @covers \Flotille\Bridge_To_Fluent\Dates
 */
class DatesTest extends Bridge_TestCase {

	public function test_prints_settings_and_script_once(): void {
		Settings::update(
			array(
				'dates' => array(
					'mode'   => 'absolute',
					'format' => 'D MMM YYYY',
				),
			)
		);
		Dates::reset();
		ob_start();
		Dates::print();
		Dates::print();
		$html = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'build/dates/index.js' ) );
		$this->assertStringContainsString( '"mode":"absolute"', $html );
		$this->assertStringContainsString( 'D MMM YYYY', $html );
		Dates::reset();
	}
}
