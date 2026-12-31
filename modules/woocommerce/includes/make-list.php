<?php
/**
 * What paid shop orders still need made.
 *
 * WooCommerce shows one order at a time, which is how things are sent. It is
 * not how they are made: somebody with a printer set up for 11×14 on cotton
 * rag wants every order for that at once. So this adds the open orders up by
 * product and options, and remembers how many of each are done.
 *
 * What has been made is kept on the order line it was made for. A list kept
 * apart from the orders would have to be told about every refund, edit and
 * cancellation; this way there is nothing to put right.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\MakeList;

use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

/** Order line meta: how many of it have been made. */
const MADE_META = '_pkit_made';

/** WooCommerce product meta: never needs making, so never listed. */
const OFF_META = '_pkit_off_make_list';

/** The most orders read at once. The screen says so when there are more. */
const MAX_ORDERS = 500;

/** Paid, and not sent yet. Cash on delivery counts, as it has to be sent to be paid for. */
const OPEN = 'processing';

/** Placed, but the money hasn't arrived: a bank transfer or a check. */
const HELD = 'on-hold';

function listen(): void {
	add_filter( 'woocommerce_hidden_order_itemmeta', __NAMESPACE__ . '\\hide_raw_count' );
	add_action( 'woocommerce_after_order_itemmeta', __NAMESPACE__ . '\\show_on_order', 10, 2 );
	add_filter( 'woocommerce_duplicate_product_exclude_meta', __NAMESPACE__ . '\\not_on_a_copy' );
}

listen();

/**
 * The words for making things, in this site's trade.
 *
 * Whole phrases rather than a verb to build them from, because "Print" and
 * "Printed" are not the same change in every language.
 *
 * @return array{menu: string, to_do: string, mark: string, made: string, waiting: string, again: string, nothing: string}
 */
function words(): array {
	$defaults = [
		'menu'    => __( 'Make List', 'producerkit' ),
		'to_do'   => __( 'To make', 'producerkit' ),
		'mark'    => __( 'Mark as made', 'producerkit' ),
		'made'    => __( 'Made', 'producerkit' ),
		'waiting' => __( 'Made, not sent yet', 'producerkit' ),
		'again'   => __( 'Make again', 'producerkit' ),
		'nothing' => __( 'Nothing to make right now.', 'producerkit' ),
	];

	/**
	 * Filters what this site calls the list of things to make for shop orders.
	 *
	 * @param array<string, string> $words
	 */
	$filtered = (array) apply_filters( 'pkit_make_list_names', $defaults );

	$words = [];
	foreach ( $defaults as $slot => $fallback ) {
		$value          = isset( $filtered[ $slot ] ) ? trim( (string) $filtered[ $slot ] ) : '';
		$words[ $slot ] = '' !== $value ? $value : $fallback;
	}

	return $words;
}

/* ── Reading the orders ───────────────────────────────────── */

/**
 * Everything the screen shows.
 *
 * @return array{
 *     to_do: array<int, array>,
 *     made: array<int, array>,
 *     ready: array<int, array{number: string, url: string}>,
 *     held: array{count: int, orders: array<int, array{number: string, url: string}>},
 *     beyond: int
 * }
 */
function read(): array {
	$open = find_orders( OPEN );
	$held = find_orders( HELD );

	$lines = lines( $open['orders'] );
	$wait  = lines( $held['orders'] );

	return [
		'to_do'  => rows( $lines, 'left' ),
		'made'   => rows( $lines, 'made' ),
		'ready'  => ready_orders( $lines ),
		'held'   => [
			'count'  => array_sum( array_column( $wait, 'left' ) ),
			'orders' => order_links( $wait ),
		],
		'beyond' => $open['beyond'],
	];
}

/**
 * Shop orders with a status, the oldest first.
 *
 * @return array{orders: \WC_Order[], beyond: int} How many more there are than were read.
 */
function find_orders( string $status ): array {
	$found = wc_get_orders(
		[
			'type'     => 'shop_order',
			'status'   => [ $status ],
			'limit'    => MAX_ORDERS,
			'orderby'  => 'date',
			'order'    => 'ASC',
			'paginate' => true,
		]
	);

	return [
		'orders' => $found->orders,
		'beyond' => max( 0, (int) $found->total - count( $found->orders ) ),
	];
}

/**
 * The lines of these orders that are things to be made.
 *
 * @param \WC_Order[] $orders
 * @return array<int, array{
 *     item: \WC_Order_Item_Product, key: string, product_id: int, title: string, options: string[], image: int,
 *     wanted: int, made: int, left: int, number: string, url: string, date: ?\WC_DateTime,
 *     edition: int, numbers: int[]
 * }>
 */
function lines( array $orders ): array {
	$lines = [];

	foreach ( $orders as $order ) {
		// Raised for a pre-order or a commission, and tracked there.
		if ( '' !== (string) $order->get_meta( Checkout\REQUEST_META ) ) {
			continue;
		}

		foreach ( $order->get_items() as $item ) {
			$line = $item instanceof \WC_Order_Item_Product ? line( $order, $item ) : null;

			if ( null !== $line ) {
				$lines[] = $line;
			}
		}
	}

	$held = Editions\held_by( array_map( static fn ( array $line ): int => $line['item']->get_id(), $lines ) );

	foreach ( $lines as &$line ) {
		$own             = $held[ $line['item']->get_id() ] ?? [];
		$line['edition'] = $own['product_id'] ?? 0;
		$line['numbers'] = $own['numbers'] ?? [];
	}

	return $lines;
}

/** One order line, or null when there is nothing to make for it. */
function line( \WC_Order $order, \WC_Order_Item_Product $item ): ?array {
	$product    = $item->get_product();
	$product_id = (int) $item->get_product_id();

	// A download, a gift card, a class. WooCommerce already knows which
	// products are things. One deleted since is taken to have been.
	if ( $product && ! $product->needs_shipping() ) {
		return null;
	}

	if ( $product_id && is_left_off( $product_id ) ) {
		return null;
	}

	$wanted = (int) ceil( (float) $item->get_quantity() ) - (int) abs( $order->get_qty_refunded_for_item( $item->get_id() ) );

	if ( $wanted < 1 ) {
		return null;
	}

	// Capped, because the order can have been cut down since they were made.
	$made    = min( $wanted, max( 0, (int) $item->get_meta( MADE_META ) ) );
	$options = options( $item );
	$parent  = $product_id ? wc_get_product( $product_id ) : false;

	return [
		'item'       => $item,
		'key'        => md5(
			(string) wp_json_encode(
				[
					$product_id ?: $item->get_name(),
					$options ?: (int) $item->get_variation_id(),
				]
			)
		),
		'product_id' => $product_id,
		// The line's own name already has the size in it.
		'title'      => ShopLink\plain( $parent ? $parent->get_name() : $item->get_name() ),
		'options'    => $options,
		'image'      => $product ? (int) $product->get_image_id() : 0,
		'wanted'     => $wanted,
		'made'       => $made,
		'left'       => $wanted - $made,
		'number'     => (string) $order->get_order_number(),
		'url'        => (string) $order->get_edit_order_url(),
		'date'       => $order->get_date_paid() ?: $order->get_date_created(),
	];
}

/**
 * What the customer chose or asked for: "Size: 11×14", "Inscription: For Ada".
 *
 * Read from the order rather than from the product, so it still says what was
 * bought after the sizes have been changed, and includes anything another
 * plugin asked the customer for. Two prints with different inscriptions are
 * two different things to make.
 *
 * @return string[]
 */
function options( \WC_Order_Item_Product $item ): array {
	return array_map(
		/* translators: 1: name of an option, such as Size. 2: what was chosen, such as 11×14. */
		static fn ( array $choice ): string => sprintf( __( '%1$s: %2$s', 'producerkit' ), ...$choice ),
		choices( $item )
	);
}

/** @return array<int, array{0: string, 1: string}> The same, as names and values. */
function choices( \WC_Order_Item_Product $item ): array {
	// WooCommerce's own note on a line that was out of stock. Counted as an
	// option, it would split one print into two rows.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own hook and word, read as it writes them.
	$backordered = (string) apply_filters( 'woocommerce_backordered_item_meta_name', __( 'Backordered', 'woocommerce' ), $item );

	$options = [];

	foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
		if ( $backordered === $meta->key ) {
			continue;
		}

		$options[] = [ ShopLink\plain( (string) $meta->display_key ), ShopLink\plain( (string) $meta->display_value ) ];
	}

	return $options;
}

/**
 * Lines added up into one row for each different thing.
 *
 * @param array<int, array> $lines
 * @param string            $count Which count to add up: 'left' or 'made'.
 * @return array<int, array{title: string, options: string[], image: int, product_id: int, count: int, items: int[], orders: array<int, array{number: string, url: string, count: int}>, since: ?\WC_DateTime, edition: int, numbers: int[]}>
 */
function rows( array $lines, string $count ): array {
	$rows = [];

	foreach ( $lines as $line ) {
		if ( $line[ $count ] < 1 ) {
			continue;
		}

		$rows[ $line['key'] ] ??= [
			'title'      => $line['title'],
			'options'    => $line['options'],
			'image'      => $line['image'] ?: work_image( $line['product_id'] ),
			'product_id' => $line['product_id'],
			'count'      => 0,
			'items'      => [],
			'orders'     => [],
			'since'      => $line['date'],
			'edition'    => $line['edition'],
			'numbers'    => [],
		];

		$row = &$rows[ $line['key'] ];

		$row['count']  += $line[ $count ];
		$row['items'][] = $line['item']->get_id();
		$row['edition'] = $row['edition'] ?: $line['edition'];

		// The lowest are made first, so those are the ones that are done.
		$numbers        = 'made' === $count ? array_slice( $line['numbers'], 0, $line['made'] ) : array_slice( $line['numbers'], $line['made'] );
		$row['numbers'] = array_merge( $row['numbers'], $numbers );

		// The oldest order isn't always the first one paid for.
		if ( $line['date'] && $line['date'] < $row['since'] ) {
			$row['since'] = $line['date'];
		}

		// An order can have the same thing on two lines.
		$row['orders'][ $line['number'] ]          ??= [
			'number' => $line['number'],
			'url'    => $line['url'],
			'count'  => 0,
		];
		$row['orders'][ $line['number'] ]['count'] += $line[ $count ];

		unset( $row );
	}

	uasort(
		$rows,
		static fn ( array $a, array $b ): int => strnatcasecmp( $a['title'], $b['title'] )
			?: strnatcasecmp( implode( ' ', $a['options'] ), implode( ' ', $b['options'] ) )
	);

	return array_values( $rows );
}

/**
 * The picture on the catalog entry this product is sold from, for a shop
 * product that has none of its own.
 */
function work_image( int $shop_product_id ): int {
	$work = ShopLink\work_for( $shop_product_id, true );

	return $work ? (int) get_post_thumbnail_id( $work ) : 0;
}

/**
 * The orders with everything made and nothing left to wait for.
 *
 * @param array<int, array> $lines
 * @return array<int, array{number: string, url: string}>
 */
function ready_orders( array $lines ): array {
	$waiting = array_column( array_filter( $lines, static fn ( array $line ): bool => $line['left'] > 0 ), 'number' );

	return order_links( array_filter( $lines, static fn ( array $line ): bool => ! in_array( $line['number'], $waiting, true ) ) );
}

/**
 * The orders these lines are from, each once.
 *
 * @param array<int, array> $lines
 * @return array<int, array{number: string, url: string}>
 */
function order_links( array $lines ): array {
	$orders = [];

	foreach ( $lines as $line ) {
		$orders[ $line['number'] ] = [
			'number' => $line['number'],
			'url'    => $line['url'],
		];
	}

	return array_values( $orders );
}

/* ── Changing it ──────────────────────────────────────────── */

/**
 * Count some as made, or as needing to be made again.
 *
 * The oldest order gets the first one made. One to be made again is taken
 * from the newest, for the same reason.
 *
 * @param int[] $item_ids The order lines the row was drawn from. An order that
 *                        came in since is not among them, and is left alone.
 * @param int   $shown    How many the row said there were. If that has changed,
 *                        nothing is: a second click must not count twice.
 * @param int   $qty      How many of those.
 * @param bool  $made     True for made, false for to be made again.
 * @return array{count: int, name: string}|\WP_Error
 */
function record( array $item_ids, int $shown, int $qty, bool $made ): array|\WP_Error {
	$count = $made ? 'left' : 'made';
	$lines = array_values(
		array_filter(
			lines( find_orders( OPEN )['orders'] ),
			static fn ( array $line ): bool => $line[ $count ] > 0 && in_array( $line['item']->get_id(), $item_ids, true )
		)
	);

	if ( ! $lines || array_sum( array_column( $lines, $count ) ) !== $shown ) {
		return new \WP_Error( 'pkit_changed', __( 'Those orders have changed since you opened this page. Nothing was saved. Check the list below and try again.', 'producerkit' ) );
	}

	if ( $qty < 1 || $qty > $shown ) {
		return new \WP_Error(
			'pkit_quantity',
			sprintf(
				/* translators: %d: the most that can be entered. */
				__( 'Enter a number from 1 to %d. Nothing was saved.', 'producerkit' ),
				$shown
			)
		);
	}

	$to_go = $qty;

	foreach ( $made ? $lines : array_reverse( $lines ) as $line ) {
		$here = min( $to_go, $line[ $count ] );

		if ( $here < 1 ) {
			break;
		}

		$now = $made ? $line['made'] + $here : $line['made'] - $here;

		if ( $now > 0 ) {
			$line['item']->update_meta_data( MADE_META, (string) $now );
		} else {
			$line['item']->delete_meta_data( MADE_META );
		}

		$line['item']->save();
		$to_go -= $here;
	}

	return [
		'count' => $qty,
		'name'  => name( $lines[0] ),
	];
}

/** What a row is called in a sentence: "Heron (Size: 11×14, Paper: Cotton Rag)". */
function name( array $row ): string {
	if ( ! $row['options'] ) {
		return $row['title'];
	}

	return sprintf(
		/* translators: 1: product name, 2: the options chosen, separated by commas. */
		__( '%1$s (%2$s)', 'producerkit' ),
		$row['title'],
		implode( ', ', $row['options'] )
	);
}

function is_left_off( int $product_id ): bool {
	return '' !== (string) get_post_meta( $product_id, OFF_META, true );
}

/** Keep a product off the list, whatever size it is ordered in, or put it back. */
function leave_off( int $product_id, bool $off ): bool {
	if ( 'product' !== get_post_type( $product_id ) ) {
		return false;
	}

	if ( $off ) {
		update_post_meta( $product_id, OFF_META, '1' );
	} else {
		delete_post_meta( $product_id, OFF_META );
	}

	return true;
}

/**
 * WooCommerce's Duplicate copies every note on a product, this one included,
 * and nobody would think to look for the copy among the things left off.
 */
function not_on_a_copy( mixed $keys ): array {
	return array_merge( (array) $keys, [ OFF_META ] );
}

/**
 * The products kept off the list.
 *
 * @return \WP_Post[]
 */
function left_off(): array {
	return get_posts(
		[
			'post_type'   => 'product',
			'post_status' => 'any',
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
			'meta_key'    => OFF_META,
		]
	);
}

/* ── On the order itself ──────────────────────────────────── */

/**
 * Keep the bare count out of the order screen, which prints every key it isn't
 * told to hide.
 */
function hide_raw_count( mixed $keys ): array {
	return array_merge( (array) $keys, [ MADE_META ] );
}

/** Say on the order how much of a line is made, for whoever is packing it. */
function show_on_order( mixed $item_id, mixed $item = null ): void {
	if ( ! $item instanceof \WC_Order_Item_Product ) {
		return;
	}

	$made = (int) $item->get_meta( MADE_META );

	if ( $made < 1 ) {
		return;
	}

	printf(
		'<p class="pkit-made">%s</p>',
		esc_html( progress( $made, (int) $item->get_quantity() ) )
	);
}

function progress( int $made, int $wanted ): string {
	return sprintf(
		/* translators: 1: "Made" or "Printed", 2: how many are, 3: how many were ordered. */
		__( '%1$s: %2$d of %3$d', 'producerkit' ),
		words()['made'],
		min( $made, $wanted ),
		$wanted
	);
}
