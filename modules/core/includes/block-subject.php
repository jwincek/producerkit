<?php
/**
 * What a block is about when nobody has said.
 *
 * Every block that shows one product, event or location used to need its ID
 * picked by hand, and printed nothing without one. So a product template could
 * not hold a Product Card, a Query Loop repeated an empty space, and a producer
 * with one studio had to choose it in every block.
 *
 * Nothing picked now means the item the block is standing on: the page being
 * viewed, or this turn of a Query Loop. A location has one more answer, since
 * most producers have a place of their own that a footer or a contact page is
 * plainly about.
 *
 * Something picked always wins, even when it has since been unpublished. The
 * producer asked for that one, and quietly showing another would be worse than
 * showing nothing.
 *
 * The editor works out the same thing in assets/js/editor-block-controls.js.
 */

declare(strict_types=1);

namespace ProducerKit\Core\BlockSubject;

use ProducerKit\Core\Locations;
use ProducerKit\Core\ProductFields;

defined( 'ABSPATH' ) || exit;

/**
 * The product, event or location this block should show, or null.
 *
 * The block has to list postId and postType under usesContext in its
 * block.json, or WordPress will not say where it is.
 *
 * @param string    $post_type What the block shows.
 * @param mixed     $chosen    The ID saved in the block. 0 when nothing was picked.
 * @param \WP_Block $block     The block being rendered.
 */
function find( string $post_type, mixed $chosen, \WP_Block $block ): ?\WP_Post {
	$chosen = (int) $chosen;

	if ( $chosen > 0 ) {
		return if_public( $post_type, $chosen );
	}

	if ( ( $block->context['postType'] ?? '' ) === $post_type ) {
		$post = get_post( (int) ( $block->context['postId'] ?? 0 ) );

		// Whoever is on this page can already read it, so somebody previewing
		// a draft sees the block they are laying out.
		return $post instanceof \WP_Post
			&& $post_type === $post->post_type
			&& ProductFields\is_visible( $post )
			? $post
			: null;
	}

	return 'pkit_location' === $post_type ? if_public( $post_type, Locations\main_id() ) : null;
}

/**
 * The same, as an ID. 0 for none.
 */
function find_id( string $post_type, mixed $chosen, \WP_Block $block ): int {
	return (int) ( find( $post_type, $chosen, $block )->ID ?? 0 );
}

/**
 * One post, if everyone may see it.
 *
 * Not "if this visitor may": a producer looking at their own page should see
 * what their customers see, not a draft that only appears for them.
 */
function if_public( string $post_type, int $id ): ?\WP_Post {
	$post = $id > 0 ? get_post( $id ) : null;

	return $post instanceof \WP_Post
		&& $post_type === $post->post_type
		&& 'publish' === $post->post_status
		&& '' === (string) $post->post_password
		? $post
		: null;
}
