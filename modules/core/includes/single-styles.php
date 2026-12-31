<?php
/**
 * Styles for the details added to a product, source, location or event page.
 */

declare(strict_types=1);

namespace ProducerKit\Core\SingleStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Load the detail styles on the four page types that have details.
 */
function enqueue(): void {
	if ( ! is_singular( [ 'pkit_product', 'pkit_source', 'pkit_location', 'pkit_event' ] ) ) {
		return;
	}

	wp_enqueue_style( 'pkit-single' );
}

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );
