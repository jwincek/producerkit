<?php
/**
 * Make a new WordPress site in the browser tests' tables, with ProducerKit on.
 *
 * Usage: php install.php <site folder>
 */

declare(strict_types=1);

// phpcs:disable WordPress.DB.RestrictedFunctions, WordPress.DB.RestrictedClasses, WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.IniSet -- Runs on the command line, and starts before there is a WordPress.

$pkit_e2e_site = rtrim( $argv[1] ?? '', '/' );
$pkit_e2e_db   = json_decode( (string) file_get_contents( dirname( $pkit_e2e_site ) . '/db.json' ), true );

// "host", "host:port" or "host:/path/to/socket", as in wp-config.php.
[ $pkit_e2e_host, $pkit_e2e_at ] = explode( ':', $pkit_e2e_db['host'], 2 ) + [ 1 => '' ];

mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$pkit_e2e_link = new mysqli(
	$pkit_e2e_host,
	$pkit_e2e_db['user'],
	$pkit_e2e_db['pass'],
	'',
	ctype_digit( $pkit_e2e_at ) ? (int) $pkit_e2e_at : 3306,
	str_starts_with( $pkit_e2e_at, '/' ) ? $pkit_e2e_at : null
);

$pkit_e2e_name = '`' . str_replace( '`', '``', $pkit_e2e_db['name'] ) . '`';
$pkit_e2e_link->query( "CREATE DATABASE IF NOT EXISTS $pkit_e2e_name DEFAULT CHARACTER SET utf8mb4" );
$pkit_e2e_link->query( "USE $pkit_e2e_name" );

// Only the tests' own tables. The database may have somebody else's in it.
foreach ( $pkit_e2e_link->query( "SHOW TABLES LIKE 'pkite2e\\_%'" )->fetch_all() as [ $pkit_e2e_table ] ) {
	$pkit_e2e_link->query( "DROP TABLE `$pkit_e2e_table`" );
}
$pkit_e2e_link->close();

define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1';

require_once $pkit_e2e_site . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

// The password is in tests/e2e/lib/sign-in.js too. The site is on this computer
// only, for as long as the tests run.
wp_install( 'Mill Street Studio', 'admin', 'admin@example.test', true, '', 'password' );

// An owner for each of Playwright's workers, and no more than that many workers.
for ( $pkit_e2e_worker = 0; $pkit_e2e_worker < 8; $pkit_e2e_worker++ ) {
	wp_insert_user(
		[
			'user_login' => "owner-$pkit_e2e_worker",
			'user_email' => "owner-$pkit_e2e_worker@example.test",
			'user_pass'  => 'password',
			'role'       => 'administrator',
		]
	);
}

$pkit_e2e_result = activate_plugin( 'producerkit/producerkit.php' );
if ( is_wp_error( $pkit_e2e_result ) ) {
	fwrite( STDERR, $pkit_e2e_result->get_error_message() . "\n" );
	exit( 1 );
}
