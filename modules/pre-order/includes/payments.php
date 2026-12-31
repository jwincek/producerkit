<?php
/**
 * What a pre-order has paid, and what it still owes.
 *
 * This module takes no money. It asks, through two filters, and the
 * WooCommerce module answers. Everything that tells somebody about payment
 * reads the answer here: the form, the customer's page, the emails, the
 * orders screen and the harvest list. When nothing answers, a pre-order is
 * what it has always been, a reservation paid for at pickup.
 *
 * An order has up to two parts. `now` is what was asked for when it was
 * placed, and `later` is what is left for pickup.
 */

declare(strict_types=1);

namespace ProducerKit\PreOrder\Payments;

defined( 'ABSPATH' ) || exit;

/** Not paid. */
const DUE = 'due';

/** On its way but not here, such as a check or a bank transfer. */
const WAITING = 'waiting';

const PAID = 'paid';

/** Paid once, then refunded or cancelled in the shop. */
const REVERSED = 'reversed';

/**
 * What each part says, and what it means when nobody does.
 *
 * `amount` is text, ready to show. `pay_url` is only set while paying is
 * possible, and `shop_url` is where staff see the payment itself.
 */
const PART = [
	'status'    => DUE,
	'amount'    => '',
	'pay_url'   => '',
	'in_person' => false,
	'shop_url'  => '',
];

/**
 * What a product asks for when it is pre-ordered, in words, or ''.
 *
 * Empty for a reservation, and also when the producer asked for a deposit
 * that nothing is able to collect: a form must not promise a payment page
 * that will not appear.
 */
function terms( int $product_id ): string {
	/**
	 * Filters what a customer is told a product costs up front.
	 *
	 * Answer only when the money would really be asked for.
	 *
	 * @param string $terms      A sentence, or '' when nothing is due up front.
	 * @param int    $product_id Product post ID.
	 */
	return (string) apply_filters( 'pkit_preorder_terms', '', $product_id );
}

/**
 * Whether any of these items has to be paid for up front.
 *
 * @param array<int, array{product_id?: int}> $items
 */
function takes_money( array $items ): bool {
	foreach ( $items as $item ) {
		if ( '' !== terms( (int) ( $item['product_id'] ?? 0 ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Where an order's payment stands, or null when it is simply paid at pickup.
 *
 * `problem` is for staff: why money that should have been asked for was not.
 * `unpriced` names items with no fixed price, such as "market price", which
 * no figure here includes.
 *
 * @param array $order Public-safe order data.
 * @return array{now: ?array, later: ?array, problem: string, unpriced: string[]}|null
 */
function state( array $order ): ?array {
	/**
	 * Filters where a pre-order's payment stands.
	 *
	 * @param array|null $state Null when nothing is collected online. See PART for the parts.
	 * @param array      $order Public-safe order data, including id and status.
	 */
	$state = apply_filters( 'pkit_preorder_payment', null, $order );

	if ( ! is_array( $state ) ) {
		return null;
	}

	return [
		'now'      => part( $state['now'] ?? null ),
		'later'    => part( $state['later'] ?? null ),
		'problem'  => (string) ( $state['problem'] ?? '' ),
		'unpriced' => array_map( 'strval', (array) ( $state['unpriced'] ?? [] ) ),
	];
}

/**
 * @return array{status: string, amount: string, pay_url: string, in_person: bool, shop_url: string}|null
 */
function part( mixed $part ): ?array {
	return is_array( $part ) ? array_merge( PART, array_intersect_key( $part, PART ) ) : null;
}

/**
 * Which part has to be paid next: 'now', 'later' or '' when nothing is owed.
 */
function outstanding( ?array $state ): string {
	foreach ( [ 'now', 'later' ] as $which ) {
		if ( in_array( $state[ $which ]['status'] ?? '', [ DUE, WAITING ], true ) ) {
			return $which;
		}
	}

	return '';
}

/**
 * Where the customer can pay what is owed next, or ''.
 */
function pay_url( ?array $state ): string {
	$which = outstanding( $state );

	return '' === $which ? '' : (string) $state[ $which ]['pay_url'];
}

/**
 * Whether an order is still waiting for the money that holds it.
 */
function is_unpaid( ?array $state ): bool {
	return 'now' === outstanding( $state );
}

/**
 * Whether the customer has handed over anything that they still have not had back.
 */
function has_paid( ?array $state ): bool {
	return PAID === ( $state['now']['status'] ?? '' ) || PAID === ( $state['later']['status'] ?? '' );
}

/**
 * What to tell the customer about paying, one sentence at a time.
 *
 * @param array $order Public-safe order data.
 * @return string[] Plain text. Never empty for an order still to be collected.
 */
function sentences( array $order ): array {
	$state = state( $order );

	if ( 'cancelled' === ( $order['status'] ?? '' ) ) {
		return has_paid( $state )
			? [ __( 'You had already paid for part or all of this order, so we will be in touch about it.', 'producerkit' ) ]
			: [];
	}

	if ( null === $state ) {
		return [ __( 'Payment is at pickup.', 'producerkit' ) ];
	}

	if ( '' !== $state['problem'] ) {
		return [ __( 'We will be in touch about payment.', 'producerkit' ) ];
	}

	$said = array_filter( [ now_sentence( $state['now'] ), later_sentence( $state['later'] ) ] );

	if ( $state['unpriced'] ) {
		$said[] = sprintf(
			/* translators: %s: comma-separated list of products. */
			__( 'You pay for %s at pickup, at the price on the day.', 'producerkit' ),
			implode( ', ', $state['unpriced'] )
		);
	} elseif ( '' === outstanding( $state ) && has_paid( $state ) ) {
		$said[] = __( 'Nothing is left to pay.', 'producerkit' );
	}

	return array_values( $said );
}

function now_sentence( ?array $part ): string {
	return match ( $part['status'] ?? '' ) {
		/* translators: %s: amount of money. */
		DUE      => sprintf( __( 'Please pay %s online to hold your order.', 'producerkit' ), $part['amount'] ),
		/* translators: %s: amount of money. */
		WAITING  => sprintf( __( 'We are waiting for your payment of %s to arrive.', 'producerkit' ), $part['amount'] ),
		/* translators: %s: amount of money. */
		PAID     => sprintf( __( 'You have paid %s.', 'producerkit' ), $part['amount'] ),
		/* translators: %s: amount of money. */
		REVERSED => sprintf( __( 'Your payment of %s was cancelled or refunded.', 'producerkit' ), $part['amount'] ),
		default  => '',
	};
}

function later_sentence( ?array $part ): string {
	if ( DUE === ( $part['status'] ?? '' ) ) {
		return '' === $part['pay_url']
			/* translators: %s: amount of money. */
			? sprintf( __( '%s is due at pickup.', 'producerkit' ), $part['amount'] )
			/* translators: %s: amount of money. */
			: sprintf( __( '%s is left to pay, online or at pickup.', 'producerkit' ), $part['amount'] );
	}

	if ( PAID === ( $part['status'] ?? '' ) ) {
		/* translators: %s: amount of money. */
		return sprintf( __( 'You have paid the balance of %s.', 'producerkit' ), $part['amount'] );
	}

	return now_sentence( $part );
}

/**
 * One item's price, as shown beside "2 × Walnut Bowl".
 *
 * The price is for one, which nobody would guess once there is a total to pay
 * further up. "Each" is only added to a plain amount: "2 for $5 each" and
 * "market price each" would both be wrong.
 *
 * @param array{qty?: int, price?: string} $item
 */
function price_label( array $item ): string {
	$price = (string) ( $item['price'] ?? '' );

	return (int) ( $item['qty'] ?? 1 ) > 1 && preg_match( '/^\p{Sc}?\s?\d[\d.,]*\s?\p{Sc}?$/u', $price )
		/* translators: %s: price of one item. */
		? sprintf( __( '%s each', 'producerkit' ), $price )
		: $price;
}

/**
 * The sentences and the link together, for a caller that is not PHP.
 *
 * @param array $order Public-safe order data.
 * @return array{note: string, pay_url: string}
 */
function for_customer( array $order ): array {
	return [
		'note'    => implode( ' ', sentences( $order ) ),
		'pay_url' => pay_url( state( $order ) ),
	];
}
