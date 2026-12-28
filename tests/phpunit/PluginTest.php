<?php
/**
 * Headers, constants and what the plugin registers.
 *
 * @package Flotille\Bridge_To_Fluent
 */

use Flotille\Bridge_To_Fluent\Ledger;
use Flotille\Bridge_To_Fluent\Routes;
use Flotille\Bridge_To_Fluent\Settings;

/**
 * @coversNothing
 */
class PluginTest extends Bridge_TestCase {

	/**
	 * The main file's headers.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		return get_file_data(
			FLOTILLE_BRIDGE_TO_FLUENT_FILE,
			array(
				'Version'    => 'Version',
				'WP'         => 'Requires at least',
				'PHP'        => 'Requires PHP',
				'TextDomain' => 'Text Domain',
				'Network'    => 'Network',
				'UpdateURI'  => 'Update URI',
			)
		);
	}

	public function test_headers_match_the_constants_and_the_conventions(): void {
		$headers = $this->headers();
		$slug    = basename( FLOTILLE_BRIDGE_TO_FLUENT_FILE, '.php' );
		$this->assertSame( FLOTILLE_BRIDGE_TO_FLUENT_VERSION, $headers['Version'] );
		$this->assertSame( '7.2', $headers['WP'] );
		$this->assertSame( '8.4', $headers['PHP'] );
		$this->assertSame( $slug, $headers['TextDomain'] );
		$this->assertSame( 'https://github.com/webpresencecare/' . $slug, $headers['UpdateURI'], 'Always set, so wordpress.org never offers another plugin of the same name as an update.' );
	}

	public function test_network_header_matches_the_settings_mode(): void {
		$this->assertSame( Settings::network_only(), 'true' === strtolower( $this->headers()['Network'] ) );
	}

	public function test_version_is_the_same_in_package_json_and_readme(): void {
		$package = json_decode( (string) file_get_contents( FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/package.json' ), true );
		$this->assertIsArray( $package );
		$this->assertSame( FLOTILLE_BRIDGE_TO_FLUENT_VERSION, $package['version'] );
		$this->assertMatchesRegularExpression( '/^Stable tag: ' . preg_quote( FLOTILLE_BRIDGE_TO_FLUENT_VERSION, '/' ) . '$/m', (string) file_get_contents( FLOTILLE_BRIDGE_TO_FLUENT_DIR . '/readme.txt' ) );
	}

	public function test_registers_the_block_the_routes_and_the_table(): void {
		global $wpdb;
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'flotille-bridge-to-fluent/points' ) );
		$routes = rest_get_server()->get_routes();
		foreach ( array( 'points/redeem', 'points/entries', 'points/adjust', 'points/summary', 'members', 'settings', 'contacts/copy', 'community/summary', 'community/member' ) as $route ) {
			$this->assertArrayHasKey( '/' . Routes::REST_NAMESPACE . '/' . $route, $routes, $route );
		}
		$this->assertSame( Ledger::table(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Ledger::table() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a table check.
		$this->assertStringStartsWith( $wpdb->base_prefix, Ledger::table(), 'One table for the whole network.' );
	}
}
