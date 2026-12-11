<?php
/**
 * PHPUnit bootstrap file
 *
 * @package ppom-pro
 */

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// PHPUnit Polyfills — required by WP test bootstrap (WP 5.9+).
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	$_polyfills_path = getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' );
	if ( $_polyfills_path ) {
		define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_polyfills_path );
	}
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find $_tests_dir/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL;
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Ensure WooCommerce is active for plugin unit tests.
 *
 * @return array
 */
function _activate_woocommerce() {
	return array( 'woocommerce/woocommerce.php' );
}

/**
 * Registers theme
 */
function _register_module() {
	require_once dirname( dirname( dirname( __FILE__ ) ) ) . '/woocommerce-product-addon.php';
	include_once PPOM_PATH . '/classes/admin.class.php';

	$ppom_admin = new NM_PersonalizedProduct_Admin();

	// Ensure PPOM's custom DB table exists in the test database.
	PPOM_Meta_Repository::ensure_schema();
}

tests_add_filter( 'pre_option_active_plugins', '_activate_woocommerce' );
tests_add_filter( 'muplugins_loaded', '_register_module' );

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';

// WordPress 7.2 rebuilds the roles while it installs the test site. WooCommerce then
// grants its capabilities through WP_Roles::add_cap(), which leaves the WP_Role
// objects stale, so reload them from the stored roles.
wp_roles()->for_site();

require_once __DIR__ . '/class-ppom-test-case.php';
