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

/**
 * Published products the form can offer, by title.
 *
 * @param bool $only_available Leave out what is sold out or unavailable.
 * @return array<int, array{id: int, title: string, price: string, unit: string, status: string, terms: string}>
 */
function products( bool $only_available = true ): array {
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

	// Current availability status per product (0 = any location).
	$status_by_product = [];
	foreach ( Availability\get_all_current() as $row ) {
		$pid = (int) $row->product_id;
		if ( ! isset( $status_by_product[ $pid ] ) ) {
			$status_by_product[ $pid ] = (string) $row->status;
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
		if ( $only_available && in_array( $status, [ 'sold_out', 'unavailable' ], true ) ) {
			continue;
		}

		$price_parts = Shop\price_parts( $product->ID );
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
