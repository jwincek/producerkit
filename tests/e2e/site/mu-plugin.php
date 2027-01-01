<?php
/**
 * What the browser tests need the site to do differently.
 *
 * As little as possible. Everything else is as a customer's site has it.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Keep mail in a folder, for a test to read, instead of sending it.
 */
add_filter(
	'pre_wp_mail',
	static function ( $sent, array $mail ): bool {
		$folder = dirname( WP_DEBUG_LOG ) . '/mail';
		wp_mkdir_p( $folder );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A throwaway site on this computer.
		file_put_contents(
			$folder . '/' . uniqid( '', true ) . '.json',
			wp_json_encode(
				[
					'to'      => (array) $mail['to'],
					'subject' => $mail['subject'],
					'message' => $mail['message'],
				]
			)
		);

		return true;
	},
	10,
	2
);

/**
 * Leave out the check for updates. It can't reach anybody, and says so in the
 * log that has to be empty at the end.
 */
foreach ( [ '_maybe_update_core', '_maybe_update_plugins', '_maybe_update_themes' ] as $pkit_e2e_check ) {
	remove_action( 'admin_init', $pkit_e2e_check );
}

/**
 * Each test is a visitor of its own. They all come from one computer, so the
 * limits on how much one visitor may send would stop the later ones.
 */
add_filter(
	'pkit_client_ip',
	static fn ( string $ip ): string => sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_E2E_VISITOR'] ?? '' ) ) ?: $ip
);

/**
 * Show a page in the plain theme when its address ends in `?plain`. Only that
 * page, because other tests are using the site at the same time.
 */
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- It chooses how a made-up page looks.
if ( isset( $_GET['plain'] ) ) {
	foreach ( [ 'template', 'stylesheet' ] as $pkit_e2e_part ) {
		add_filter( 'pre_option_' . $pkit_e2e_part, static fn (): string => 'plain-theme' );
	}
}
