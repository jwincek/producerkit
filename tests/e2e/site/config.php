<?php
/**
 * The browser tests' wp-config.php. bin/install-e2e-site.sh copies it into the
 * site, and writes the database's details beside the site.
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- WordPress has not loaded yet.

$pkit_e2e_db = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/db.json' ), true );

define( 'DB_NAME', $pkit_e2e_db['name'] );
define( 'DB_USER', $pkit_e2e_db['user'] );
define( 'DB_PASSWORD', $pkit_e2e_db['pass'] );
define( 'DB_HOST', $pkit_e2e_db['host'] );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

$table_prefix = 'pkite2e_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This is where it is set.

// The same on every run, so that a session outlives a restart. The site is on
// this computer only, and its password is in the tests.
foreach ( [ 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ] as $pkit_e2e_key ) {
	define( $pkit_e2e_key . '_KEY', 'producerkit browser tests ' . $pkit_e2e_key );
	define( $pkit_e2e_key . '_SALT', 'producerkit browser tests salt ' . $pkit_e2e_key );
}

define( 'WP_HOME', getenv( 'E2E_URL' ) ?: 'http://127.0.0.1:8899' );
define( 'WP_SITEURL', WP_HOME );

// What PHP has to say goes in a file, which has to be empty at the end.
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', dirname( __DIR__ ) . '/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );

// Nothing leaves this computer, and nothing happens by itself.
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISABLE_WP_CRON', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once ABSPATH . 'wp-settings.php';
