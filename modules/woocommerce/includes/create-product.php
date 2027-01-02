<?php
/**
 * Making the WooCommerce product a catalog entry is sold as.
 *
 * Somebody with forty prints in the same three sizes shouldn't type them
 * forty times. There is no list of usual sizes to keep here, though: that
 * would be a second place for prices to live. What they usually charge is
 * whatever they charged last time, so a new product is given the sizes and
 * prices of one that is already in the shop.
 *
 * Only those are copied, from a list of what may be, rather than copying the
 * lot and clearing what is wrong. A picture, a download or a stock count left
 * over from another print would reach a customer looking perfectly normal.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\CreateProduct;

use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

/** The kinds that can be copied. A subscription or a bundle has parts this knows nothing about. */
const COPYABLE = [ 'simple', 'variable' ];

/** Copied from a product, and from each of its sizes. */
const COPIED = [
	'regular_price',
	'weight',
	'length',
	'width',
	'height',
	'shipping_class_id',
	'tax_class',
	'virtual',
	'manage_stock',
	'backorders',
	'low_stock_amount',
];

/** The block types whose words make sense on another page. */
const TEXT_BLOCKS = [ 'core/paragraph', 'core/heading', 'core/list', 'core/quote' ];

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );

function register_route(): void {
	register_rest_route(
		'producerkit/v1',
		'/products/(?P<id>\d+)/shop-product',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\respond',
			'permission_callback' => static fn ( \WP_REST_Request $request ): bool => may_create() && current_user_can( 'edit_post', (int) $request['id'] ),
			'args'                => [
				'copy_from' => [
					'description' => __( 'The shop product to copy sizes and prices from. 0 for none.', 'producerkit' ),
					'type'        => 'integer',
					'default'     => 0,
					'minimum'     => 0,
				],
			],
		]
	);
}

/** Whether this person could make the product in WooCommerce themselves. */
function may_create(): bool {
	$type = get_post_type_object( 'product' );

	return null !== $type && current_user_can( $type->cap->create_posts );
}

function respond( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$made = create( (int) $request['id'], (int) $request['copy_from'] );

	return is_wp_error( $made ) ? $made : new \WP_REST_Response( $made, 201 );
}

/**
 * Draft a shop product for a catalog entry, and link the two.
 *
 * Always a draft. The sizes may be right and the price wrong for this one,
 * and nobody should be able to buy it before its maker has looked.
 *
 * @param int $work_id   The catalog entry.
 * @param int $copy_from A shop product to take sizes and prices from, or 0.
 * @return array{id: int, message: string}|\WP_Error
 */
function create( int $work_id, int $copy_from = 0 ): array|\WP_Error {
	$work = get_post( $work_id );

	if ( ! $work || 'pkit_product' !== $work->post_type || in_array( $work->post_status, [ 'trash', 'auto-draft' ], true ) ) {
		return new \WP_Error( 'pkit_no_product', __( 'Save this first, then create its shop product.', 'producerkit' ), [ 'status' => 404 ] );
	}

	if ( '' === trim( $work->post_title ) ) {
		return new \WP_Error( 'pkit_no_name', __( 'Give this a name first. The shop product is named after it.', 'producerkit' ), [ 'status' => 400 ] );
	}

	if ( is_linked( $work_id ) ) {
		return new \WP_Error( 'pkit_already_linked', __( 'This already has a shop product. Reload the page to see it.', 'producerkit' ), [ 'status' => 409 ] );
	}

	$source = $copy_from > 0 ? source( $copy_from ) : null;

	if ( $copy_from > 0 && null === $source ) {
		return new \WP_Error( 'pkit_cannot_copy', __( 'Sizes and prices can’t be copied from that shop product. Choose a simple product, or one with sizes.', 'producerkit' ), [ 'status' => 400 ] );
	}

	$product = wc_get_product_object( $source ? $source->get_type() : 'simple' );

	$product->set_name( $work->post_title );
	$product->set_status( 'draft' );
	$product->set_description( text( $work ) );
	$product->set_short_description( $work->post_excerpt );
	$product->set_image_id( (int) get_post_thumbnail_id( $work ) );

	if ( $source ) {
		copy_product( $source, $product );
	} else {
		$price = Checkout\chargeable_price( (string) get_post_meta( $work_id, '_pkit_price', true ) );
		$product->set_regular_price( null === $price ? '' : number_format( $price, 2, '.', '' ) );
	}

	$id = (int) $product->save();

	if ( $id < 1 ) {
		return new \WP_Error( 'pkit_not_saved', __( 'WooCommerce could not save the product. Try again.', 'producerkit' ), [ 'status' => 500 ] );
	}

	// Before the sizes, so that if one of those fails there is a link to the
	// half-made product and not a stray nobody can find.
	update_post_meta( $work_id, ShopLink\META, $id );

	if ( $source instanceof \WC_Product_Variable ) {
		copy_sizes( $source, $id );
	}

	return [
		'id'      => $id,
		'message' => implode( ' ', array_merge( [ __( 'Draft created. Check it in WooCommerce, then publish it to put it on sale.', 'producerkit' ) ], to_finish( $source, $product ) ) ),
	];
}

/** Whether the entry points at a shop product that still exists, published or not. */
function is_linked( int $work_id ): bool {
	$shop_id = (int) get_post_meta( $work_id, ShopLink\META, true );

	return $shop_id > 0 && 'product' === get_post_type( $shop_id ) && 'trash' !== get_post_status( $shop_id );
}

/** A shop product whose sizes and prices this person can copy, or null. */
function source( int $shop_id ): ?\WC_Product {
	if ( 'product' !== get_post_type( $shop_id ) || 'trash' === get_post_status( $shop_id ) ) {
		return null;
	}

	// The prices of one that isn't out yet are for whoever is working on it.
	if ( 'publish' !== get_post_status( $shop_id ) && ! current_user_can( 'edit_post', $shop_id ) ) {
		return null;
	}

	// One customer's quote, which is nobody else's price.
	if ( '' !== (string) get_post_meta( $shop_id, Checkout\REQUEST_META, true ) ) {
		return null;
	}

	$product = wc_get_product( $shop_id );

	return $product instanceof \WC_Product && $product->is_type( COPYABLE ) ? $product : null;
}

/* ── Copying ──────────────────────────────────────────────── */

function copy_product( \WC_Product $from, \WC_Product $to ): void {
	copy_settings( $from, $to );

	$to->set_tax_status( $from->get_tax_status( 'edit' ) );
	$to->set_sold_individually( $from->get_sold_individually( 'edit' ) );
	$to->set_category_ids( $from->get_category_ids( 'edit' ) );

	if ( ! $from instanceof \WC_Product_Variable ) {
		return;
	}

	// What the buyer chooses between. Anything else listed there, such as
	// "Medium: Linocut", is about the other product.
	$choices = array_filter( $from->get_attributes( 'edit' ), static fn ( $attribute ): bool => $attribute instanceof \WC_Product_Attribute && $attribute->get_variation() );

	$to->set_attributes( array_map( static fn ( \WC_Product_Attribute $attribute ): \WC_Product_Attribute => clone $attribute, $choices ) );
	$to->set_default_attributes( $from->get_default_attributes( 'edit' ) );
}

/** Each size, with its price. */
function copy_sizes( \WC_Product_Variable $from, int $product_id ): void {
	foreach ( $from->get_children() as $child_id ) {
		$size = wc_get_product( $child_id );

		if ( ! $size instanceof \WC_Product ) {
			continue;
		}

		$copy = wc_get_product_object( 'variation' );
		$copy->set_parent_id( $product_id );
		// One that is switched off is private, and stays that way.
		$copy->set_status( $size->get_status( 'edit' ) );
		$copy->set_menu_order( $size->get_menu_order( 'edit' ) );
		$copy->set_attributes( $size->get_attributes( 'edit' ) );
		$copy->set_description( $size->get_description( 'edit' ) );
		copy_settings( $size, $copy );
		$copy->save();
	}

	\WC_Product_Variable::sync( $product_id );
}

function copy_settings( \WC_Product $from, \WC_Product $to ): void {
	foreach ( COPIED as $prop ) {
		$to->{"set_{$prop}"}( $from->{"get_{$prop}"}( 'edit' ) );
	}

	// An edition of this one is a new edition, with none of it sold.
	$edition = Editions\size( $from->get_id() );

	if ( $edition > 0 ) {
		$to->update_meta_data( Editions\SIZE_META, (string) $edition );
		$to->set_stock_quantity( $edition );
		return;
	}

	// Twelve left of that one says nothing about this one. None is wrong too,
	// but it can't sell a print that doesn't exist, and it shows.
	if ( $from->get_manage_stock( 'edit' ) ) {
		$to->set_stock_quantity( 0 );
	}
}

/**
 * What the maker still has to fill in before it can be sold.
 *
 * @param bool $many Whether to say it of all those copied from this one, by name.
 * @return string[]
 */
function to_finish( ?\WC_Product $source, \WC_Product $product, bool $many = false ): array {
	if ( null === $source ) {
		return '' === (string) $product->get_regular_price( 'edit' ) ? [ __( 'It has no price yet.', 'producerkit' ) ] : [];
	}

	$name  = ShopLink\plain( $source->get_name() );
	$parts = [ $source ];

	if ( $source instanceof \WC_Product_Variable ) {
		$parts = array_merge( $parts, array_filter( array_map( 'wc_get_product', $source->get_children() ) ) );
	}

	$notes = [];

	$editions = array_filter( $parts, static fn ( \WC_Product $part ): bool => Editions\size( $part->get_id() ) > 0 );

	if ( $editions ) {
		$notes[] = $many
			/* translators: %s: name of a shop product. */
			? sprintf( __( 'Those copied from %s are limited editions of the same size, each starting at No. 1. Check that before any sell, because it can’t change after that.', 'producerkit' ), $name )
			: __( 'It’s a limited edition of the same size as the one you copied, starting at No. 1. Check that before the first one sells, because it can’t change after that.', 'producerkit' );
	}

	if ( array_filter( array_diff_key( $parts, $editions ), static fn ( \WC_Product $part ): bool => (bool) $part->get_manage_stock( 'edit' ) ) ) {
		$notes[] = $many
			/* translators: %s: name of a shop product. */
			? sprintf( __( 'Stock counts are not copied, so those copied from %s are sold out until you enter how many there are.', 'producerkit' ), $name )
			: __( 'Stock counts are not copied, so it’s sold out until you enter how many there are.', 'producerkit' );
	}

	if ( array_filter( $parts, static fn ( \WC_Product $part ): bool => (bool) $part->get_downloadable( 'edit' ) ) ) {
		$notes[] = $many
			/* translators: %s: name of a shop product. */
			? sprintf( __( 'Files to download are not copied, so add them to each one copied from %s.', 'producerkit' ), $name )
			: __( 'Files to download are not copied, so add this one’s own.', 'producerkit' );
	}

	return $notes;
}

/**
 * The words on the entry's page, without the blocks that only work there.
 *
 * Plain HTML, because WooCommerce's description box is not a block editor.
 */
function text( \WP_Post $work ): string {
	if ( ! has_blocks( $work ) ) {
		return trim( wp_kses_post( strip_shortcodes( $work->post_content ) ) );
	}

	$html = array_map(
		static fn ( array $block ): string => trim( (string) preg_replace( '/<!--.*?-->/s', '', serialize_block( $block ) ) ),
		text_blocks( parse_blocks( $work->post_content ) )
	);

	return trim( wp_kses_post( strip_shortcodes( implode( "\n\n", $html ) ) ) );
}

/**
 * The blocks that are only words, wherever on the page they are.
 *
 * @param array<int, array> $blocks
 * @return array<int, array>
 */
function text_blocks( array $blocks ): array {
	$text = [];

	foreach ( $blocks as $block ) {
		if ( in_array( $block['blockName'], TEXT_BLOCKS, true ) ) {
			// One that is filled in from this entry's own fields has only a
			// placeholder in it.
			if ( empty( $block['attrs']['metadata']['bindings'] ) ) {
				$text[] = $block;
			}
			continue;
		}

		$text = array_merge( $text, text_blocks( $block['innerBlocks'] ) );
	}

	return $text;
}

/* ── For the editor ───────────────────────────────────────── */

/**
 * What the Online Shop panel needs in order to offer this.
 *
 * @return array{allowed: bool, from: array{id: int, name: string}|null}
 */
function for_editor(): array {
	$work   = get_post();
	$source = may_create() && $work instanceof \WP_Post && 'pkit_product' === $work->post_type ? suggested( $work->ID ) : null;

	return [
		'allowed' => may_create(),
		'from'    => $source ? [
			'id'   => $source->get_id(),
			'name' => ShopLink\plain( $source->get_name() ),
		] : null,
	];
}

/**
 * The shop product most likely to have the right sizes, if any does.
 *
 * The newest one sold from an entry of the same type, since prints come in
 * print sizes and bags in colors. Entries with no type go by each other, for
 * somebody who never fills it in. Otherwise nothing: a wrong guess has to be
 * noticed and undone, and the maker can still choose one.
 */
function suggested( int $work_id ): ?\WC_Product {
	$types = wp_get_object_terms( $work_id, 'pkit_product_type', [ 'fields' => 'ids' ] );
	$typed = is_array( $types ) && $types;

	$others = get_posts(
		[
			'post_type'   => 'pkit_product',
			'post_status' => 'any',
			'exclude'     => [ $work_id ],
			'numberposts' => 10,
			'fields'      => 'ids',
			'meta_key'    => ShopLink\META,
			// A higher number is a newer product.
			'orderby'     => 'meta_value_num',
			'order'       => 'DESC',
			'tax_query'   => [
				[
					'taxonomy' => 'pkit_product_type',
					'operator' => $typed ? 'IN' : 'NOT EXISTS',
				] + ( $typed ? [ 'terms' => $types ] : [] ),
			],
		]
	);

	foreach ( $others as $other ) {
		$source = source( (int) get_post_meta( $other, ShopLink\META, true ) );

		if ( $source ) {
			return $source;
		}
	}

	return null;
}
