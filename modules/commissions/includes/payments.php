<?php
/**
 * What a commission has had paid, and what it still owes.
 *
 * This module takes no money. It asks, through one filter, and the
 * WooCommerce module answers. The quote page, the emails, the admin screen
 * and the REST responses all read the answer here. When nothing answers, a
 * commission is what it has always been: the maker arranges payment.
 *
 * A quote can ask for all of its price when it is accepted, or part of it, or
 * none. Whatever is left is due when the piece is finished.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Payments;

use ProducerKit\Core\Deposits;
use ProducerKit\Core\PaymentParts;

use const ProducerKit\Core\PaymentParts\DUE;

defined( 'ABSPATH' ) || exit;

/**
 * What a quote asks for up front, and what it leaves until the piece is finished.
 *
 * @param array $commission Public-safe commission data.
 * @return array{now: float, later: float} Both 0 before there is a price.
 */
function split_price( array $commission ): array {
	$price = round( (float) ( $commission['quoted_price'] ?? 0 ), 2 );
	$now   = min( $price, (float) ( $commission['quoted_deposit'] ?? $price ) );

	return [
		'now'   => $now,
		'later' => round( $price - $now, 2 ),
	];
}

/**
 * Where a commission's payment stands, or null when it is not paid for online.
 *
 * For one that is only quoted, this is what accepting would ask for, with
 * nowhere to pay it yet.
 *
 * `price` is the whole price, as the shop would show it. `problem` is for
 * staff: why money that should have been asked for was not.
 *
 * @param array $commission Public-safe commission data.
 * @return array{now: ?array, later: ?array, price: string, problem: string}|null
 */
function state( array $commission ): ?array {
	/**
	 * Filters where a commission's payment stands.
	 *
	 * @param array|null $state      Null when nothing is collected online. See PaymentParts\PART for `now` and `later`.
	 * @param array      $commission Public-safe commission data, including id, status, quoted_price and quoted_deposit.
	 */
	$state = apply_filters( 'pkit_commission_payment', null, $commission );

	if ( ! is_array( $state ) ) {
		return null;
	}

	return [
		'now'     => PaymentParts\part( $state['now'] ?? null ),
		'later'   => PaymentParts\part( $state['later'] ?? null ),
		'price'   => (string) ( $state['price'] ?? '' ),
		'problem' => (string) ( $state['problem'] ?? '' ),
	];
}

/**
 * The price to show, or '' before there is one.
 */
function price( array $commission ): string {
	$quoted = $commission['quoted_price'] ?? null;

	return (string) ( state( $commission )['price'] ?? '' )
		?: ( null === $quoted ? '' : Deposits\money( (float) $quoted ) );
}

/**
 * What to tell the customer about paying, or '' when there is nothing to say.
 */
function sentence( array $commission ): string {
	$state  = state( $commission );
	$status = (string) ( $commission['status'] ?? '' );

	if ( null === $state ) {
		return sentence_without_a_shop( $commission );
	}

	if ( 'quoted' === $status ) {
		return sentence_for_a_quote( $state );
	}

	if ( 'cancelled' === $status && PaymentParts\has_paid( $state ) ) {
		return __( 'You had already made a payment for this, so we will be in touch about it.', 'producerkit' );
	}

	// Without a way to pay the first part, talk of the second only confuses.
	if ( DUE === ( $state['now']['status'] ?? '' ) && '' === $state['now']['pay_url'] ) {
		return __( 'We will be in touch about payment.', 'producerkit' );
	}

	$said = [
		now_sentence( $state['now'], null !== $state['later'] ),
		later_sentence( $state['later'], null !== $state['now'], 'complete' === $status ),
	];

	if ( $state['now'] && $state['later'] && '' === PaymentParts\outstanding( $state ) && PaymentParts\has_paid( $state ) ) {
		$said[] = __( 'Nothing is left to pay.', 'producerkit' );
	}

	return implode( ' ', array_filter( $said ) );
}

/**
 * What accepting a quote leads to.
 */
function sentence_for_a_quote( array $state ): string {
	if ( ! $state['now'] ) {
		return later_sentence( $state['later'], false, false );
	}

	if ( ! $state['later'] ) {
		/* translators: %s: amount of money. */
		return sprintf( __( 'If you accept, you go on to pay %s online.', 'producerkit' ), $state['now']['amount'] );
	}

	/* translators: %s: amount of money. */
	return sprintf( __( 'If you accept, you go on to pay a deposit of %s online.', 'producerkit' ), $state['now']['amount'] )
		. ' ' . later_sentence( $state['later'], true, false );
}

/**
 * The terms of a quote, where the maker takes the money some other way.
 *
 * Nothing is said about a quote for the full price. When to pay it is between
 * the two of them, as it was before a quote could ask for less.
 */
function sentence_without_a_shop( array $commission ): string {
	$status = (string) ( $commission['status'] ?? '' );
	$split  = split_price( $commission );
	$said   = [];

	if ( ! in_array( $status, [ 'quoted', 'accepted' ], true ) ) {
		return '';
	}

	if ( $split['later'] > 0 ) {
		$said[] = $split['now'] > 0
			? sprintf(
				/* translators: 1: amount of money, 2: amount of money. */
				__( 'A deposit of %1$s is due before work starts, and the other %2$s when the piece is finished.', 'producerkit' ),
				Deposits\money( $split['now'] ),
				Deposits\money( $split['later'] )
			)
			: later_sentence( PaymentParts\part( [ 'amount' => Deposits\money( $split['later'] ) ] ), false, false );
	}

	if ( 'accepted' === $status ) {
		$said[] = __( 'We will be in touch about payment and timing.', 'producerkit' );
	}

	return implode( ' ', $said );
}

/**
 * @param bool $is_deposit Whether there is another part to come.
 */
function now_sentence( ?array $part, bool $is_deposit ): string {
	if ( DUE !== ( $part['status'] ?? '' ) ) {
		return PaymentParts\sentence( $part );
	}

	return $is_deposit
		/* translators: %s: amount of money. */
		? sprintf( __( 'Please pay a deposit of %s online.', 'producerkit' ), $part['amount'] )
		/* translators: %s: amount of money. */
		: sprintf( __( 'Please pay %s online.', 'producerkit' ), $part['amount'] );
}

/**
 * @param bool $is_balance Whether another part came first. Two halves are the
 *                         same amount, so it has to be plain which is meant.
 */
function later_sentence( ?array $part, bool $is_balance, bool $finished ): string {
	if ( DUE !== ( $part['status'] ?? '' ) ) {
		return PaymentParts\sentence( $part, $is_balance );
	}

	if ( '' !== $part['pay_url'] ) {
		return $is_balance
			/* translators: %s: amount of money. */
			? sprintf( __( 'Please pay the other %s online.', 'producerkit' ), $part['amount'] )
			/* translators: %s: amount of money. */
			: sprintf( __( 'Please pay %s online.', 'producerkit' ), $part['amount'] );
	}

	if ( $finished ) {
		/* translators: %s: amount of money. */
		return sprintf( __( '%s is left to pay, and we will be in touch about it.', 'producerkit' ), $part['amount'] );
	}

	return $is_balance
		/* translators: %s: amount of money. */
		? sprintf( __( 'The other %s is due when the piece is finished.', 'producerkit' ), $part['amount'] )
		/* translators: %s: amount of money. */
		: sprintf( __( '%s is due when the piece is finished.', 'producerkit' ), $part['amount'] );
}

/**
 * The sentence and the link together, for a caller that is not PHP.
 *
 * @param array $commission Public-safe commission data.
 * @return array{note: string, pay_url: string}
 */
function for_customer( array $commission ): array {
	return [
		'note'    => sentence( $commission ),
		'pay_url' => PaymentParts\pay_url( state( $commission ) ),
	];
}
