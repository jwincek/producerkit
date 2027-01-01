<?php
/**
 * What can be pre-ordered right now.
 *
 * The form lists it, and renders nothing at all when it is empty. The page
 * checklist on the dashboard asks the same question before it offers to make a
 * page for the form.
 */

declare(strict_types=1);

namespace ProducerKit\PreOrder\Orderable;

use ProducerKit\Core\Availability;
use ProducerKit\Core\Shop;
use ProducerKit\PreOrder\Payments;

defined( 'ABSPATH' ) || exit;

/** Statuses that say there is none to be had. */
const GONE = [ 'sold_out', 'unavailable' ];

/**
 * Whether anything says this is for sale: a price, or a place on the board.
 *
 * A catalog doubles as a portfolio, so it also holds finished commissions and
 * pictures that sold years ago. They have neither. A price in words, such as
 * "market price", is still a price.
 *
 * @param string ...$statuses Current availability, '' where none is set.
 */
function is_for_sale( string $price, string ...$statuses ): bool {
	return '' !== $price || array_diff( $statuses, [ '', ...GONE ] );
}

/**
 * Published products the form can offer, by title.
 *
 * @param bool $only_available Leave out what is sold out or unavailable.
 * @param int  $location_id    Where it is collected, so that a shop running
 *                             out doesn't take it off the studio's form. With
 *                             0, or nothing said about that place, the newest
 *                             word from anywhere decides.
 * @return array<int, array{id: int, title: string, price: string, unit: string, status: string, terms: string}>
 */
function products( bool $only_available = true, int $location_id = 0 ): array {
	$products = get_posts(
		[
			'post_type'    => 'pkit_product',
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => 100,
			'orderby'      => 'title',
			'order'        => 'ASC',
		]
	);

	if ( ! $products ) {
		return [];
	}

	// The row that speaks for each product. Older ones stay in the table. What
	// is said about this place is read last, so it replaces what is said about
	// any other.
	$status_by_product = [];
	foreach ( array_unique( [ 0, $location_id ] ) as $place ) {
		foreach ( Availability\winners( Availability\get_all_current( $place ) ) as $row ) {
			$status_by_product[ (int) $row->product_id ] = (string) $row->status;
		}
	}

	$orderable = [];
	foreach ( $products as $product ) {
		$shop = Shop\listing( $product->ID );
		if ( null !== $shop && $shop['has_options'] ) {
			// There is nowhere here to say which size, so it is ordered in the shop.
			continue;
		}

		$status = $status_by_product[ $product->ID ] ?? ( null !== $shop && $shop['sold_out'] ? 'sold_out' : '' );
		if ( $only_available && in_array( $status, GONE, true ) ) {
			continue;
		}

		$price_parts = Shop\price_parts( $product->ID );
		if ( ! is_for_sale( $price_parts['price'], $status ) ) {
			continue;
		}

		$orderable[] = [
			'id'     => $product->ID,
			'title'  => $product->post_title,
			'price'  => $price_parts['price'],
			'unit'   => $price_parts['unit'],
			'status' => $status,
			'terms'  => Payments\terms( $product->ID ),
		];
	}

	return $orderable;
}
