<?php
/**
 * PHPUnit bootstrap: the WordPress test library (multisite with phpunit.xml.dist, single site with
 * phpunit-single.xml.dist), with this plugin loaded as a must-use plugin would be.
 *
 * Environment:
 * - WP_TESTS_DIR: the test library (tests/phpunit of wordpress-develop). Default: /tmp/wp-tests/develop/tests/phpunit,
 *   where `bash bin/install-wp-tests.sh /tmp/wp-tests` installs it.
 * - WP_TESTS_CONFIG_FILE_PATH: its wp-tests-config.php. Default: the one bin/install-wp-tests.sh writes next to its
 *   `develop` folder; without it, the test library looks in its own folders.
 * - WP_TESTS_PHPUNIT_POLYFILLS_PATH: the PHPUnit Polyfills, when the plugin's own vendor folder (composer install) has
 *   none.
 *
 * The tests use their own WordPress copy and test database, never a site's data. On GitHub (ci.yml),
 * bin/install-wp-tests.sh installs them.
 *
 * @package Flotille\Bridge_To_Fluent
 */

$flotille_bridge_to_fluent_tests_dir = getenv( 'WP_TESTS_DIR' ) ? rtrim( getenv( 'WP_TESTS_DIR' ), '/' ) : '/tmp/wp-tests/develop/tests/phpunit';
if ( ! is_file( $flotille_bridge_to_fluent_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "The WordPress test library was not found in $flotille_bridge_to_fluent_tests_dir: run `bash bin/install-wp-tests.sh /tmp/wp-tests`, or set WP_TESTS_DIR (README.md, Development).\n" );
	exit( 1 );
}

// The configuration: the one named, or the one bin/install-wp-tests.sh writes next to its develop folder; otherwise
// the test library finds its own.
$flotille_bridge_to_fluent_config = getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) ? getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) : dirname( $flotille_bridge_to_fluent_tests_dir, 3 ) . '/wp-tests-config.php';
if ( getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) || ( 'develop' === basename( dirname( $flotille_bridge_to_fluent_tests_dir, 2 ) ) && is_file( $flotille_bridge_to_fluent_config ) ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', $flotille_bridge_to_fluent_config );
}

// The PHPUnit Polyfills: the plugin's own (composer install), or the ones named.
$flotille_bridge_to_fluent_polyfills = dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills';
if ( ! is_dir( $flotille_bridge_to_fluent_polyfills ) ) {
	$flotille_bridge_to_fluent_polyfills = (string) getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
}
if ( '' !== $flotille_bridge_to_fluent_polyfills ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $flotille_bridge_to_fluent_polyfills );
}

require_once $flotille_bridge_to_fluent_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/flotille-bridge-to-fluent.php';
	}
);

require $flotille_bridge_to_fluent_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/includes/class-bridge-testcase.php';
