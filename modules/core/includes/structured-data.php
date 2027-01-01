<?php
/**
 * Schema.org JSON-LD for product and location singles.
 *
 * Products emit Product (+ Offer when the free-text display price has a
 * parseable amount) with availability mapped from the availability table.
 * Locations emit LocalBusiness with address, geo, opening hours from the
 * weekly schedule, and accepted payment methods.
 *
 * Filter the final array (or return [] to suppress) via
 * 'pkit_structured_data'.
 */

declare(strict_types=1);

namespace ProducerKit\Core\StructuredData;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', __NAMESPACE__ . '\\print_json_ld' );

function print_json_ld(): void {
	if ( ! is_singular( [ 'pkit_product', 'pkit_location' ] ) ) {
		return;
	}

	$post = get_queried_object();
	if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
		return;
	}

	$data = $post->post_type === 'pkit_product'
		? product_data( $post )
		: location_data( $post );

	/**
	 * Filters the JSON-LD array before output. Return an empty array
	 * to suppress structured data for this post.
	 *
	 * @param array    $data Schema.org data.
	 * @param \WP_Post $post The queried post.
	 */
	$data = apply_filters( 'pkit_structured_data', $data, $post );
	if ( ! $data ) {
		return;
	}

	// JSON_HEX_TAG/AMP prevent </script> breakouts from stored content.
	echo '<script type="application/ld+json">'
		. wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP )
		. '</script>' . "\n";
}

/**
 * Extract a numeric amount from the free-text display price
 * ("$5/loaf" → 5.00). Returns null when there's nothing parseable or
 * the price is donation-style.
 *
 * The number after a currency sign is the price, so "2 for $5" is 5.00.
 * Without a sign it is the first one. Good enough to describe and to sort by,
 * not to charge: that is chargeable_price() in the WooCommerce module.
 */
function parse_price( string $display_price ): ?string {
	if ( $display_price === '' || stripos( $display_price, 'donation' ) !== false ) {
		return null;
	}
	if ( ! preg_match( '/\p{Sc}\s*(\.?\d[\d.,]*)/u', $display_price, $m ) && ! preg_match( '/(\.?\d[\d.,]*)/', $display_price, $m ) ) {
		return null;
	}

	// One or two digits after the last point or comma are cents. Any other
	// point or comma is between thousands: "1,200.00" and "1.200,00" agree.
	$number = rtrim( $m[1], '.,' );
	$cents  = preg_match( '/[.,](\d{1,2})$/', $number, $c ) ? $c[1] : '';
	$whole  = preg_replace( '/\D/', '', '' === $cents ? $number : substr( $number, 0, -strlen( $c[0] ) ) );

	return number_format( (float) "{$whole}.{$cents}", 2, '.', '' );
}

/**
 * Map an availability status to a schema.org ItemAvailability URL.
 */
function availability_url( string $status ): ?string {
	return match ( $status ) {
		'abundant', 'available' => 'https://schema.org/InStock',
		'limited'               => 'https://schema.org/LimitedAvailability',
		'sold_out'              => 'https://schema.org/SoldOut',
		'unavailable'           => 'https://schema.org/OutOfStock',
		default                 => null,
	};
}

function product_data( \WP_Post $post ): array {
	$data = [
		'@context' => 'https://schema.org',
		'@type'    => 'Product',
		'name'     => $post->post_title,
		'url'      => get_permalink( $post ),
	];

	if ( $post->post_excerpt ) {
		$data['description'] = wp_strip_all_tags( $post->post_excerpt );
	}
	$image = get_the_post_thumbnail_url( $post, 'large' );
	if ( $image ) {
		$data['image'] = $image;
	}

	// Brand: only when the producer declared a name. Falling back to a
	// display name would publish "admin" as the maker of a jar of honey.
	$producer_name = \ProducerKit\Core\Producers\declared_name_for( (int) $post->post_author );
	if ( '' !== $producer_name ) {
		$data['brand'] = [
			'@type' => 'Brand',
			'name'  => $producer_name,
		];
	}

	$shop = \ProducerKit\Core\Shop\listing( $post->ID );
	if ( null !== $shop && null !== $shop['low'] ) {
		$data['offers'] = shop_offer( $shop );
		return $data;
	}

	// Offer: only when the display price parses to a number.
	$price = parse_price( (string) get_post_meta( $post->ID, '_pkit_price', true ) );
	if ( $price !== null ) {
		$offer = [
			'@type'         => 'Offer',
			'price'         => $price,
			/**
			 * Filters the currency used in structured-data offers.
			 *
			 * @param string $currency ISO 4217 code. Default 'USD'.
			 */
			'priceCurrency' => apply_filters( 'pkit_structured_data_currency', 'USD' ),
			'url'           => get_permalink( $post ),
		];

		$rows = \ProducerKit\Core\Availability\get_current( $post->ID );
		if ( $rows ) {
			$availability = availability_url( (string) $rows[0]->status );
			if ( $availability ) {
				$offer['availability'] = $availability;
			}
		}

		$data['offers'] = $offer;
	}

	return $data;
}

/**
 * The offer for something sold in an online shop.
 *
 * Real numbers rather than parse_price()'s reading of the text, which would
 * take "$45.00 – $120.00" to mean that everything costs $45.
 *
 * @param array{low: float, high: float, currency: string, url: string, can_buy: bool, sold_out: bool} $shop
 */
function shop_offer( array $shop ): array {
	$amount = static fn ( float $price ): string => number_format( $price, 2, '.', '' );

	$offer = $shop['low'] === $shop['high']
		? [
			'@type' => 'Offer',
			'price' => $amount( $shop['low'] ),
		]
		: [
			'@type'     => 'AggregateOffer',
			'lowPrice'  => $amount( $shop['low'] ),
			'highPrice' => $amount( $shop['high'] ),
		];

	$offer['priceCurrency'] = $shop['currency'];
	$offer['url']           = $shop['url'];

	if ( $shop['sold_out'] ) {
		$offer['availability'] = availability_url( 'sold_out' );
	} elseif ( $shop['can_buy'] ) {
		$offer['availability'] = availability_url( 'available' );
	}

	return $offer;
}

function location_data( \WP_Post $post ): array {
	$data = [
		'@context' => 'https://schema.org',
		'@type'    => 'LocalBusiness',
		'name'     => $post->post_title,
		'url'      => get_permalink( $post ),
	];

	$address = (string) get_post_meta( $post->ID, '_pkit_address', true );
	if ( $address !== '' ) {
		$data['address'] = $address;
	}

	$lat = (float) get_post_meta( $post->ID, '_pkit_lat', true );
	$lng = (float) get_post_meta( $post->ID, '_pkit_lng', true );
	if ( $lat !== 0.0 || $lng !== 0.0 ) {
		$data['geo'] = [
			'@type'     => 'GeoCoordinates',
			'latitude'  => $lat,
			'longitude' => $lng,
		];
	}

	// Weekly schedule → schema openingHours ("Sa 09:00-16:00").
	$schedule = json_decode( (string) get_post_meta( $post->ID, '_pkit_weekly_schedule', true ), true );
	if ( is_array( $schedule ) && $schedule ) {
		$abbrev = [ 'Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa' ];
		$hours  = [];
		foreach ( $schedule as $entry ) {
			$day = (int) ( $entry['day'] ?? -1 );
			if ( $day >= 0 && $day <= 6 && ! empty( $entry['open'] ) && ! empty( $entry['close'] ) ) {
				$hours[] = $abbrev[ $day ] . ' ' . $entry['open'] . '-' . $entry['close'];
			}
		}
		if ( $hours ) {
			$data['openingHours'] = $hours;
		}
	}

	$methods = \ProducerKit\Core\Payments\get_payment_methods( $post->ID );
	if ( $methods ) {
		$data['paymentAccepted'] = implode( ', ', array_column( $methods, 'label' ) );
	}

	$image = get_the_post_thumbnail_url( $post, 'large' );
	if ( $image ) {
		$data['image'] = $image;
	}

	return $data;
}
