<?php
/**
 * Lets PHP's own web server run WordPress with its usual addresses.
 */

// phpcs:disable WordPress.Security, WordPress.WP.AlternativeFunctions -- This runs before WordPress, to find the file to hand the request to.

$pkit_e2e_root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/' );
$pkit_e2e_path = rtrim( rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ), '/' );

// A file is served as it is, or run if it is PHP.
if ( '' !== $pkit_e2e_path && is_file( $pkit_e2e_root . $pkit_e2e_path ) ) {
	return false;
}

// A folder with an index.php, such as wp-admin, or else the site itself.
$pkit_e2e_index = is_file( $pkit_e2e_root . $pkit_e2e_path . '/index.php' ) ? $pkit_e2e_path . '/index.php' : '/index.php';

$_SERVER['SCRIPT_NAME']     = $pkit_e2e_index;
$_SERVER['PHP_SELF']        = $pkit_e2e_index;
$_SERVER['SCRIPT_FILENAME'] = $pkit_e2e_root . $pkit_e2e_index;
chdir( dirname( $_SERVER['SCRIPT_FILENAME'] ) );

require $_SERVER['SCRIPT_FILENAME'];
