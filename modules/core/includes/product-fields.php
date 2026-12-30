<?php
/**
 * A product's price and availability, for WordPress's own text blocks.
 *
 * The availability board lists what you have this week, and leaves out anything
 * without a current status. That is right for a stand and wrong for a
 * portfolio, where a piece that sold last year is still worth showing. Listing
 * everything is what core's Query Loop is for, and it can already show a
 * product's photo, title and terms. What it cannot show is the price: core's
 * post-meta binding refuses any key beginning with an underscore, and all of
 * ours do.
 *
 * So this registers a block bindings source that answers for two fields. The
 * Product Grid in assets/js/editor-product-grid.js is a Query Loop using it,
 * and a paragraph or heading anywhere a product is in context can use it too.
 *
 * The text is worked out here and nowhere else. The editor reads the same
 * strings from a REST field rather than rebuilding them in JavaScript, so the
 * preview cannot drift from the page.
 */

declare(strict_types=1);

namespace ProducerKit\Core\ProductFields;

use ProducerKit\Core\Availability;

defined( 'ABSPATH' ) || exit;

/** The block bindings source. Stored in post content, so it cannot be renamed. */
const SOURCE = 'producerkit/product';

/** The REST field the editor reads the same values from. */
const REST_FIELD = 'pkit_display';

/**
 * The fields a block can be bound to.
 *
 * The keys are stored in post content alongside the source name, so they are
 * as permanent as it is.
 *
 * @return array<string, string> Field => label.
 */
function fields(): array {
	return [
		'price'  => __( 'Price', 'producerkit' ),
		'status' => __( 'Availability', 'producerkit' ),
	];
}

/**
 * One field of one product, as text, or '' when there is nothing to say.
 */
function value( int $product_id, string $field ): string {
	return match ( $field ) {
		'price'  => price( $product_id ),
		'status' => status( $product_id ),
		default  => '',
	};
}

/**
 * The price as the product card writes it: "$45 / print", or just "$45".
 *
 * A unit with no price is not a price, so it says nothing on its own.
 */
function price( int $product_id ): string {
	$price = trim( (string) get_post_meta( $product_id, '_pkit_price', true ) );
	$unit  = trim( (string) get_post_meta( $product_id, '_pkit_unit', true ) );

	if ( '' === $price || '' === $unit ) {
		return $price;
	}

	return $price . ' / ' . $unit;
}

/**
 * The current availability status, in words.
 */
function status( int $product_id ): string {
	$rows = Availability\get_current( $product_id );

	return $rows ? Availability\status_label( (string) $rows[0]->status ) : '';
}

/**
 * May this visitor be shown this product's details?
 *
 * The same test core applies before it reveals post meta through a binding.
 */
function is_visible( \WP_Post $product ): bool {
	if ( post_password_required( $product ) ) {
		return false;
	}

	return is_post_publicly_viewable( $product ) || current_user_can( 'read_post', $product->ID );
}

add_action( 'init', __NAMESPACE__ . '\\register_source' );

function register_source(): void {
	register_block_bindings_source(
		SOURCE,
		[
			'label'              => __( 'Product details', 'producerkit' ),
			'get_value_callback' => __NAMESPACE__ . '\\binding_value',
			'uses_context'       => [ 'postId', 'postType' ],
		]
	);
}

/**
 * Answer a bound block.
 *
 * Always a string, never null. Null tells core to leave whatever text was
 * saved in the block, which would put the editor's stand-in words in front of
 * a visitor. An empty string clears it, and drop_empty() then removes the
 * block.
 *
 * @param array<string, mixed> $args  Binding arguments: [ 'field' => 'price' ].
 * @param \WP_Block            $block The bound block.
 */
function binding_value( array $args, \WP_Block $block ): string {
	if ( 'pkit_product' !== ( $block->context['postType'] ?? '' ) ) {
		return '';
	}

	$product = get_post( (int) ( $block->context['postId'] ?? 0 ) );

	if ( ! $product instanceof \WP_Post || 'pkit_product' !== $product->post_type || ! is_visible( $product ) ) {
		return '';
	}

	return value( $product->ID, (string) ( $args['field'] ?? '' ) );
}

add_filter( 'render_block_core/paragraph', __NAMESPACE__ . '\\drop_empty', 10, 2 );
add_filter( 'render_block_core/heading', __NAMESPACE__ . '\\drop_empty', 10, 2 );

/**
 * Remove a bound paragraph or heading that has nothing in it.
 *
 * A piece with no price would otherwise leave an empty <p>, which still takes
 * up its line and leaves a gap in the grid.
 *
 * @param string               $content Rendered block.
 * @param array<string, mixed> $block   Parsed block.
 */
function drop_empty( string $content, array $block ): string {
	if ( SOURCE !== ( $block['attrs']['metadata']['bindings']['content']['source'] ?? '' ) ) {
		return $content;
	}

	return '' === trim( wp_strip_all_tags( $content ) ) ? '' : $content;
}

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_rest' );

/**
 * Give the editor the finished text.
 *
 * Only in the `edit` context, which the editor asks for and the public cannot.
 * A public caller already has the price in the product's meta and the status
 * from the board, so this would be a third copy that costs a query per product.
 */
function register_rest(): void {
	$properties = [];

	foreach ( fields() as $field => $label ) {
		$properties[ $field ] = [
			'type'        => 'string',
			'description' => $label,
			'context'     => [ 'edit' ],
			'readonly'    => true,
		];
	}

	register_rest_field(
		'pkit_product',
		REST_FIELD,
		[
			'get_callback' => static function ( array $product ): array {
				$id = (int) ( $product['id'] ?? 0 );

				return array_map(
					static fn ( string $field ): string => value( $id, $field ),
					array_combine( array_keys( fields() ), array_keys( fields() ) )
				);
			},
			'schema'       => [
				'type'        => 'object',
				'description' => __( 'Price and availability as they are shown to visitors.', 'producerkit' ),
				'context'     => [ 'edit' ],
				'readonly'    => true,
				'properties'  => $properties,
			],
		]
	);
}

/**
 * What the editor script needs: the field list, and this trade's word for a
 * product so that searching the inserter for it finds the grid.
 *
 * @return array{source: string, sourceLabel: string, restField: string, fields: array<int, array{field: string, label: string}>, keywords: string[]}
 */
function for_editor(): array {
	$fields = [];

	foreach ( fields() as $field => $label ) {
		$fields[] = [
			'field' => $field,
			'label' => $label,
		];
	}

	$type = get_post_type_object( 'pkit_product' );

	return [
		'source'      => SOURCE,
		'sourceLabel' => __( 'Product details', 'producerkit' ),
		'restField'   => REST_FIELD,
		'fields'      => $fields,
		'keywords'    => $type
			? array_values( array_unique( [ (string) $type->labels->name, (string) $type->labels->menu_name ] ) )
			: [],
	];
}
