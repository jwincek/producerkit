<?php
/**
 * Bootstrap for the tests that run against the real WooCommerce.
 *
 * tests/integration uses a stand-in for it, which is fast and needs no
 * download, but only knows what it was told. This suite is the check on that.
 *
 * WooCommerce can keep orders in tables of its own or as posts. Set PKIT_ORDERS
 * to "posts" for the second; composer test:wc runs both.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test library not found at {$_tests_dir}. Run bin/install-wp-tests.sh first. See tests/README.md.\n" );
	exit( 1 );
}

$_wc_dir = getenv( 'WC_PLUGIN_DIR' );
if ( ! $_wc_dir ) {
	$_core   = getenv( 'WP_CORE_DIR' );
	$_core   = $_core ? $_core : rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress';
	$_wc_dir = rtrim( $_core, '/\\' ) . '/wp-content/plugins/woocommerce';
}

if ( ! file_exists( $_wc_dir . '/woocommerce.php' ) ) {
	fwrite( STDERR, "WooCommerce not found at {$_wc_dir}. Run bin/install-woocommerce.sh, or set WC_PLUGIN_DIR. See tests/README.md.\n" );
	exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
}

require_once $_tests_dir . '/includes/functions.php';

// Every module on, the WooCommerce one included. A new site starts without it.
tests_add_filter( 'pre_option_pkit_disabled_modules', static fn (): array => [] );

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $_wc_dir ): void {
		require $_wc_dir . '/woocommerce.php';
		require dirname( __DIR__, 2 ) . '/producerkit.php';
	}
);

tests_add_filter(
	'setup_theme',
	static function (): void {
		\WC_Install::install();

		// Made here because the test library makes any table created during a
		// test a temporary one, and MySQL can't read one of those twice in a
		// query, as WooCommerce does.
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();

		// Not before the tables are there. A filter and not the option, which
		// WooCommerce won't let anyone change once there are orders.
		tests_add_filter(
			'pre_option_woocommerce_custom_orders_table_enabled',
			static fn (): string => 'posts' === getenv( 'PKIT_ORDERS' ) ? 'no' : 'yes'
		);

		// The test library only starts WordPress's own tables afresh. Orders
		// left in the others by a run that was stopped would meet new ones
		// with the same IDs.
		global $wpdb;
		$tables = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::class )->get_all_table_names();
		array_push(
			$tables,
			$wpdb->prefix . 'woocommerce_order_items',
			$wpdb->prefix . 'woocommerce_order_itemmeta',
			$wpdb->prefix . 'woocommerce_tax_rates',
			\ProducerKit\PreOrder\Orders\table_name(),
			\ProducerKit\Commissions\Store\table_name(),
			\ProducerKit\WooCommerce\Editions\table_name()
		);
		foreach ( $tables as $table ) {
			$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are WooCommerce's and this plugin's own.
		}

		// A way to be paid, or the plugin asks nobody for anything.
		update_option( 'woocommerce_bacs_settings', [ 'enabled' => 'yes' ] );

		// The roles WooCommerce has just added.
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Read again on the next line.
		wp_roles();
	}
);

require $_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/StoreTestCase.php';

// So a run that never got its setting can be told from one that did.
printf(
	"WooCommerce %s, orders kept %s.\n\n",
	WC()->version, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- To a terminal.
	\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'in their own tables' : 'as posts'
);
