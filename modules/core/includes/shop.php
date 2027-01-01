<?php
/**
 * What an online shop says about a product.
 *
 * A product's price is typed in by hand, as text, which is right for "$4 a
 * bunch" and wrong once the same thing is also for sale in a shop: two prices,
 * kept by hand, drift apart. So when something answers for a product here, its
 * price is the one shown everywhere, and the typed one waits underneath.
 *
 * Core does not know what a shop is. It asks through a filter, and the
 * WooCommerce module is what answers. Everything that shows a price or a
 * status goes through this file, so there is one place to be wrong in.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Shop;

use ProducerKit\Core\Availability;

use function ProducerKit\Core\StructuredData\parse_price;

defined( 'ABSPATH' ) || exit;

/**
 * What a listing contains, and what each part means when nobody says.
 *
 * `low` and `high` are the same for a single price, and null when the shop has
 * no price to give. `has_options` means the buyer has to choose, such as a
 * size, so the product cannot be ordered by name alone.
 */
const NOTHING = [
	'price'       => '',
	'low'         => null,
	'high'        => null,
	'currency'    => '',
	'url'         => '',
	'can_buy'     => false,
	'sold_out'    => false,
	'has_options' => false,
];

/**
 * The shop's listing for a product, or null when it isn't sold in one.
 *
 * @return array{price: string, low: ?float, high: ?float, currency: string, url: string, can_buy: bool, sold_out: bool, has_options: bool}|null
 */
function listing( int $product_id ): ?array {
	/**
	 * Filters what an online shop says about a product.
	 *
	 * Whatever is returned is shown to the public, so answer only for
	 * something a visitor could open in the shop themselves.
	 *
	 * @param array|null $listing    Null when no shop sells it. See NOTHING for the parts.
	 * @param int        $product_id Product post ID.
	 */
	$listing = apply_filters( 'pkit_shop_listing', null, $product_id );

	return is_array( $listing ) ? array_merge( NOTHING, array_intersect_key( $listing, NOTHING ) ) : null;
}

/**
 * The price and unit to show for a product.
 *
 * The shop's price replaces the typed one. The unit stays, because "/ jar" is
 * as true in the shop as it is at the stand.
 *
 * @return array{price: string, unit: string}
 */
function price_parts( int $product_id ): array {
	$listing = listing( $product_id );
	$price   = $listing['price'] ?? '';

	return [
		'price' => '' !== $price ? $price : trim( (string) get_post_meta( $product_id, '_pkit_price', true ) ),
		'unit'  => trim( (string) get_post_meta( $product_id, '_pkit_unit', true ) ),
	];
}

/**
 * What the price shown comes to, for putting products in order of it. From
 * the lowest, where the shop has several, and null where there is no number.
 */
function amount( int $product_id ): ?float {
	$amount = listing( $product_id )['low'] ?? parse_price( price_parts( $product_id )['price'] );

	return null === $amount ? null : (float) $amount;
}

/**
 * A product's status given what Availability\said_at() answered, or '' when
 * nobody has said. Selling out in the shop fills the gap, as in status_rows().
 *
 * @param array<int, string> $said
 */
function status_now( int $product_id, array $said ): string {
	return $said[ $product_id ] ?? ( listing( $product_id )['sold_out'] ?? false ? 'sold_out' : '' );
}

/**
 * The availability to show for a product, the row that speaks for it first.
 *
 * Selling out in the shop only fills a gap. A status set by hand wins, because
 * the two are often about different things: the last posted jar has gone, and
 * there are forty on the table.
 *
 * @return array<int, object> Rows with at least a status and a quantity_note.
 */
function status_rows( int $product_id ): array {
	$rows = Availability\get_current( $product_id );

	if ( $rows ) {
		return $rows;
	}

	$listing = listing( $product_id );

	if ( null === $listing || ! $listing['sold_out'] ) {
		return [];
	}

	return [
		(object) [
			'product_id'    => $product_id,
			'location_id'   => 0,
			'status'        => 'sold_out',
			'quantity_note' => '',
		],
	];
}
