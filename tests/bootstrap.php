<?php
/**
 * Test bootstrap: a real WordPress with a real WooCommerce.
 *
 * WooCommerce is found beside the site the library is worked on in
 * (wp-content/plugins/woocommerce) or at WC_PLUGIN_PATH, which CI sets after
 * fetching it from WordPress.org.
 *
 * @package SugarCommerce\WC
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$wc_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';

if ( ! is_readable( $wc_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "Could not find the WordPress test library at {$wc_tests_dir}. Run 'composer install', or set WP_TESTS_DIR.\n" );
	exit( 1 );
}

require_once $wc_tests_dir . '/includes/functions.php';

// WooCommerce loads as a plugin would, before WordPress finishes booting.
tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		$wc_plugin = getenv( 'WC_PLUGIN_PATH' ) ?: dirname( __DIR__, 4 ) . '/woocommerce/woocommerce.php';

		if ( ! is_readable( $wc_plugin ) ) {
			fwrite( STDERR, "Could not find WooCommerce at {$wc_plugin}. Set WC_PLUGIN_PATH.\n" );
			exit( 1 );
		}

		require_once $wc_plugin;

		// The extensions the library reads, as stand-ins: see the file.
		require_once __DIR__ . '/Stubs/stand-ins.php';
	}
);

// WooCommerce's tables and options, made before the suite turns CREATE TABLE
// into temporary tables -- its own order tables too, so a test can keep
// orders either way a shop does.
tests_add_filter(
	'setup_theme',
	static function (): void {
		WC_Install::install();
		wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
	}
);

require_once $wc_tests_dir . '/includes/bootstrap.php';
