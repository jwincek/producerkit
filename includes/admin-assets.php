<?php
/**
 * The script and stylesheet of each of ProducerKit's own screens.
 *
 * A screen says which it needs where it is added to the menu, and both are
 * loaded there and nowhere else. They are `assets/css/admin-{name}.css` and
 * `assets/js/admin-{name}.js`.
 *
 * Nothing in them comes from PHP. A script finds what it needs to know under
 * its name in `window.pkitAdmin`.
 */

declare(strict_types=1);

namespace ProducerKit\AdminAssets;

use const ProducerKit\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Load a stylesheet on a screen.
 *
 * @param string|false $hook What add_submenu_page() returned: false for
 *                           somebody who may not open the screen.
 */
function style( string|false $hook, string $name ): void {
	on( $hook, static fn () => add_style( $name ) );
}

/**
 * Load a script on a screen.
 *
 * @param string|false                   $hook     What add_submenu_page() returned.
 * @param callable(): array<string,mixed> $settings Asked only when the screen is opened.
 * @param array<int, string>             $needs    Handles of the scripts it uses.
 */
function script( string|false $hook, string $name, callable $settings, array $needs = [] ): void {
	on( $hook, static fn () => add_script( $name, $settings(), $needs ) );
}

function on( string|false $hook, callable $load ): void {
	if ( false === $hook ) {
		return;
	}

	add_action(
		'admin_enqueue_scripts',
		static function ( string $screen ) use ( $hook, $load ): void {
			if ( $screen === $hook ) {
				$load();
			}
		}
	);
}

/** @param array<int, string> $needs Handles of the stylesheets it follows. */
function add_style( string $name, array $needs = [] ): void {
	wp_enqueue_style( "pkit-admin-{$name}", url( "css/admin-{$name}.css" ), $needs, VERSION );
}

/**
 * @param array<string, mixed> $settings
 * @param array<int, string>   $needs
 */
function add_script( string $name, array $settings, array $needs = [] ): void {
	$handle = "pkit-admin-{$name}";

	wp_enqueue_script( $handle, url( "js/admin-{$name}.js" ), $needs, VERSION, [ 'in_footer' => true ] );
	wp_add_inline_script(
		$handle,
		sprintf(
			'window.pkitAdmin = window.pkitAdmin || {}; window.pkitAdmin[%s] = %s;',
			wp_json_encode( $name ),
			wp_json_encode( $settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES )
		),
		'before'
	);

	if ( in_array( 'wp-i18n', $needs, true ) ) {
		wp_set_script_translations( $handle, 'producerkit' );
	}
}

function url( string $path ): string {
	return plugins_url( 'assets/' . $path, \ProducerKit\PLUGIN_DIR . '/producerkit.php' );
}

/**
 * Where a script sends things, and its proof of who is sending.
 *
 * @return array{root: string, nonce: string}
 */
function rest(): array {
	return [
		'root'  => esc_url_raw( rest_url( 'producerkit/v1/' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
	];
}
