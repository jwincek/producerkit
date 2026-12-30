<?php
/**
 * The sources behind a product, and the products behind a source, as the
 * public may see them.
 *
 * Two public paths answer "where does this product come from?" for any product
 * ID a caller supplies: GET /products/{id}/sources and the get-product-sources
 * ability. Both filtered the sources they returned to published ones, and
 * neither checked the product. So a draft or private product's sources could
 * be read by anyone counting upward through IDs, and neither path even
 * confirmed the ID was a product (#102). Both now ask this.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Sources;

defined( 'ABSPATH' ) || exit;

/**
 * Published sources for a published product.
 *
 * Anything else — a draft, a private product, a trashed one, an ID that is not
 * a product at all — gets the same empty answer as a product with no sources.
 * Distinguishing "no such product" from "no sources" would tell a guesser what
 * exists, which is the thing being withheld.
 *
 * @return array<int, \WP_Post>
 */
function for_product( int $product_id ): array {
	$product = get_post( $product_id );

	if ( ! $product instanceof \WP_Post
		|| 'pkit_product' !== $product->post_type
		|| 'publish' !== $product->post_status
		|| '' !== (string) $product->post_password
	) {
		return [];
	}

	$source_ids = get_post_meta( $product_id, '_pkit_source_ids', true );

	if ( ! is_array( $source_ids ) || [] === $source_ids ) {
		return [];
	}

	return get_posts(
		[
			'post_type'    => 'pkit_source',
			'post__in'     => array_map( 'intval', $source_ids ),
			'numberposts'  => 20,
			'post_status'  => 'publish',
			'has_password' => false,
		]
	);
}

/** Most products one source's page will name. */
const MAX_PRODUCTS = 20;

/**
 * Published products that name this source, alphabetically.
 *
 * The mirror of for_product(), under the same rule: a draft, private or
 * password-protected product is left out, because naming it from the source's
 * side gives away the link that for_product() withholds.
 *
 * `_pkit_source_ids` is a serialized list of integers. The search used to look
 * for a quoted string, which is how that list would read if it held strings,
 * so it matched nothing and no source's page ever listed a product.
 *
 * The LIKE only narrows the field. In `a:2:{i:0;i:9;i:1;i:4;}` the positions
 * look exactly like the values, so what comes back is checked against the real
 * list before anything is named.
 *
 * @return array<int, \WP_Post>
 */
function products_for( int $source_id ): array {
	if ( $source_id < 1 ) {
		return [];
	}

	$candidates = get_posts(
		[
			'post_type'    => 'pkit_product',
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => -1,
			'orderby'      => 'title',
			'order'        => 'ASC',
			'meta_query'   => [
				[
					'key'     => '_pkit_source_ids',
					'value'   => sprintf( ';i:%d;', $source_id ),
					'compare' => 'LIKE',
				],
			],
		]
	);

	$products = array_filter(
		$candidates,
		static fn ( \WP_Post $product ): bool => in_array(
			$source_id,
			array_map( 'intval', (array) get_post_meta( $product->ID, '_pkit_source_ids', true ) ),
			true
		)
	);

	return array_slice( array_values( $products ), 0, MAX_PRODUCTS );
}
