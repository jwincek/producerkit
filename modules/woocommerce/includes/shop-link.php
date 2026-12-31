<?php
/**
 * Selling a catalogue product through a WooCommerce product.
 *
 * A pre-order is a reservation for pickup. This is the other case: something
 * bought and posted, in a choice of sizes, with stock and shipping. That is
 * what WooCommerce is for, so nothing here repeats it. A ProducerKit product
 * points at a WooCommerce one, and its page shows that product's price and a
 * link to buy it.
 *
 * The shop is the only place the price is kept. Core\Shop asks for it when a
 * page is drawn, so changing it in WooCommerce changes it everywhere.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

/** Product meta holding the linked WooCommerce product's ID. */
const META = '_pkit_shop_product_id';

add_filter( 'pkit_shop_listing', __NAMESPACE__ . '\\listing', 10, 2 );

/**
 * The WooCommerce product a visitor may be sent to, or null.
 *
 * Only one they could already open. The ID comes from an editor field that
 * takes any number, and anything found here has its price printed on a public
 * page: a draft's price is not public, and neither is a private product's,
 * which is what an accepted quote is.
 */
function product_for( int $product_id ): ?\WC_Product {
	$shop_id = (int) get_post_meta( $product_id, META, true );

	// The post type rules out a variation, which reports itself published
	// while the product it belongs to is still a draft.
	if ( $shop_id < 1 || 'product' !== get_post_type( $shop_id ) || ! function_exists( 'wc_get_product' ) ) {
		return null;
	}

	$product = wc_get_product( $shop_id );

	if ( ! $product instanceof \WC_Product ) {
		return null;
	}

	return 'publish' === $product->get_status() && '' === (string) $product->get_post_password() ? $product : null;
}

/**
 * The other way: the catalog entry a shop product is sold from, or 0.
 *
 * @param bool $with_picture Pass over one that has no picture.
 */
function work_for( int $shop_id, bool $with_picture = false ): int {
	if ( $shop_id < 1 ) {
		return 0;
	}

	$linked = [
		[
			'key'   => META,
			'value' => (string) $shop_id,
		],
	];

	if ( $with_picture ) {
		$linked[] = [
			'key'     => '_thumbnail_id',
			'compare' => 'EXISTS',
		];
	}

	$works = get_posts(
		[
			'post_type'   => 'pkit_product',
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_query'  => $linked,
		]
	);

	return (int) ( $works[0] ?? 0 );
}

/**
 * Answer Core\Shop\listing() for a linked product.
 *
 * @param mixed $listing Whatever an earlier filter said.
 * @return mixed A listing, or what came in when nothing is linked.
 */
function listing( mixed $listing, int $product_id ): mixed {
	$product = product_for( $product_id );

	if ( null === $product ) {
		return $listing;
	}

	$range = price_range( $product );

	// WooCommerce calls neither of these purchasable, meaning only that they
	// don't go in the cart as they are. Their own pages say how to buy them.
	$sold_from_own_page = $product->is_type( [ 'grouped', 'external' ] );

	return [
		'price'       => $range ? price_text( $product, ...$range ) : '',
		'low'         => $range[0] ?? null,
		'high'        => $range[1] ?? null,
		'currency'    => (string) get_woocommerce_currency(),
		'url'         => (string) $product->get_permalink(),
		'can_buy'     => $product->is_in_stock() && ( $product->is_purchasable() || $sold_from_own_page ),
		'sold_out'    => ! $product->is_in_stock(),
		'has_options' => $product->is_type( [ 'variable', 'grouped' ] ),
	];
}

/**
 * The lowest and highest price a buyer would see, or [] when there isn't one.
 *
 * @return array{0: float, 1: float}|array{}
 */
function price_range( \WC_Product $product ): array {
	if ( $product->is_type( 'grouped' ) ) {
		// A bundle of separate products, and its own price is only the
		// cheapest of them. Printing that would be a promise nobody made.
		return [];
	}

	if ( $product instanceof \WC_Product_Variable ) {
		$low  = $product->get_variation_price( 'min', true );
		$high = $product->get_variation_price( 'max', true );
	} else {
		$low  = '' === (string) $product->get_price() ? '' : wc_get_price_to_display( $product );
		$high = $low;
	}

	// False when every size is hidden for being out of stock.
	return is_numeric( $low ) && is_numeric( $high ) ? [ (float) $low, (float) $high ] : [];
}

/**
 * The price as text: "$45.00", or "$45.00 – $120.00".
 *
 * Built here rather than taken from get_price_html(), whose markup includes a
 * second, spoken copy of a range that would be read out twice as plain text.
 */
function price_text( \WC_Product $product, float $low, float $high ): string {
	if ( $low !== $high ) {
		return sprintf(
			/* translators: 1: lowest price, 2: highest price. */
			__( '%1$s – %2$s', 'producerkit' ),
			plain( wc_price( $low ) ),
			plain( wc_price( $high ) )
		);
	}

	// "incl. VAT", where a shop has to say so. WooCommerce leaves it off a
	// range, whose sizes can be taxed differently.
	$suffix = $product instanceof \WC_Product_Variable ? '' : plain( $product->get_price_suffix() );

	return trim( plain( wc_price( $low ) ) . ' ' . $suffix );
}

function plain( string $html ): string {
	return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}
