<?php
/**
 * What a commission has had paid, and what it still owes.
 *
 * This module takes no money. It asks, through one filter, and the
 * WooCommerce module answers. The quote page, the emails, the admin screen
 * and the REST responses all read the answer here. When nothing answers, a
 * commission is what it has always been: the maker arranges payment.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Payments;

use ProducerKit\Core\Deposits;
use ProducerKit\Core\PaymentParts;

use const ProducerKit\Core\PaymentParts\{ DUE, PAID };

defined( 'ABSPATH' ) || exit;

/**
 * Where a commission's payment stands, or null when it is not paid for online.
 *
 * For one that is only quoted, this is what accepting would ask for, with
 * nowhere to pay it yet.
 *
 * `problem` is for staff: why money that should have been asked for was not.
 *
 * @param array $commission Public-safe commission data.
 * @return array{status: string, amount: string, pay_url: string, in_person: bool, shop_url: string, problem: string}|null
 */
function state( array $commission ): ?array {
	/**
	 * Filters where a commission's payment stands.
	 *
	 * @param array|null $state      Null when nothing is collected online. See PaymentParts\PART, plus `problem`.
	 * @param array      $commission Public-safe commission data, including id, status and quoted_price.
	 */
	$state = apply_filters( 'pkit_commission_payment', null, $commission );

	return is_array( $state )
		? PaymentParts\part( $state ) + [ 'problem' => (string) ( $state['problem'] ?? '' ) ]
		: null;
}

/**
 * The price to show, or '' before there is one.
 *
 * What will really be charged, where a shop is charging it, so that a quote
 * and the payment page never name two figures.
 */
function price( array $commission ): string {
	$state = state( $commission );

	if ( null !== $state ) {
		return $state['amount'];
	}

	$quoted = $commission['quoted_price'] ?? null;

	return null === $quoted ? '' : Deposits\money( (float) $quoted );
}

/**
 * What to tell the customer about paying, or '' when there is nothing to say.
 */
function sentence( array $commission ): string {
	$state  = state( $commission );
	$status = (string) ( $commission['status'] ?? '' );

	if ( null === $state ) {
		return 'accepted' === $status ? __( 'We will be in touch about payment and timing.', 'producerkit' ) : '';
	}

	if ( 'quoted' === $status ) {
		/* translators: %s: amount of money. */
		return sprintf( __( 'If you accept, you go on to pay %s online.', 'producerkit' ), $state['amount'] );
	}

	if ( 'cancelled' === $status && PAID === $state['status'] ) {
		return __( 'You had already paid for this, so we will be in touch about it.', 'producerkit' );
	}

	if ( DUE === $state['status'] ) {
		return '' === $state['pay_url']
			? __( 'We will be in touch about payment.', 'producerkit' )
			/* translators: %s: amount of money. */
			: sprintf( __( 'Please pay %s online.', 'producerkit' ), $state['amount'] );
	}

	return PaymentParts\sentence( $state );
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
		'pay_url' => (string) ( state( $commission )['pay_url'] ?? '' ),
	];
}
