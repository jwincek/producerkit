<?php
/**
 * How this module answers a question about a payment.
 *
 * Checkout works in amounts and orders. The modules that ask want something to
 * show, so this turns one into the other, for pre-orders and commissions alike.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\PaymentView;

use ProducerKit\Core\Deposits;
use ProducerKit\Core\PaymentParts;

defined( 'ABSPATH' ) || exit;

/**
 * One payment, ready to show.
 *
 * @param array|null $half  From Checkout\standing().
 * @param bool       $taxed Whether the shop's tax applies to it at all.
 */
function show( ?array $half, bool $taxed = true ): ?array {
	if ( null === $half ) {
		return null;
	}

	$order = $half['order'];

	return [
		'name'      => $half['name'] ?? '',
		'status'    => $half['status'],
		// Once there is an order, its total is what is really charged, tax
		// included.
		'amount'    => $order ? order_total( $order ) : before_tax( $half['amount'], $taxed ),
		'pay_url'   => $order && $order->needs_payment() ? (string) $order->get_checkout_payment_url() : '',
		'in_person' => $half['in_person'],
		'shop_url'  => $order ? (string) $order->get_edit_order_url() : '',
	];
}

/**
 * Every part as the pages and emails read them.
 *
 * Nobody owes anything on a request that was called off. What was already paid
 * still matters, because somebody has to decide about giving it back.
 *
 * @param array|null $standing From Checkout\standing().
 * @return array{now: ?array, stages: array<string, array>, later: ?array}|null Null when that leaves nothing to say.
 */
function parts( ?array $standing, bool $called_off, bool $taxed = true ): ?array {
	$show  = static fn ( ?array $part ): ?array => $called_off && PaymentParts\DUE === ( $part['status'] ?? '' )
		? null
		: show( $part, $taxed );
	$parts = [
		'now'    => $show( $standing['now'] ?? null ),
		'stages' => array_filter( array_map( $show, $standing['stages'] ?? [] ) ),
		'later'  => $show( $standing['later'] ?? null ),
	];

	return null === $standing || ( $called_off && ! PaymentParts\parts( $parts ) ) ? null : $parts;
}

function order_total( \WC_Order $order ): string {
	return html_entity_decode(
		wp_strip_all_tags( (string) wc_price( (float) $order->get_total(), [ 'currency' => $order->get_currency() ] ) ),
		ENT_QUOTES,
		'UTF-8'
	);
}

/**
 * An amount there is no order for yet, saying so when tax will be added to it.
 */
function before_tax( float $amount, bool $taxed = true ): string {
	return trim( Deposits\money( $amount ) . ' ' . ( $taxed ? tax_note() : '' ) );
}

function charges_tax(): bool {
	return function_exists( 'wc_tax_enabled' ) && wc_tax_enabled();
}

/** "(ex. tax)" where the shop adds tax to the prices it shows, or ''. */
function tax_note(): string {
	return wc_tax_enabled() && 'incl' !== get_option( 'woocommerce_tax_display_shop' )
		? (string) WC()->countries->ex_tax_or_vat()
		: '';
}

/**
 * What staff are told after asking for a payment link to be sent.
 */
function link_sent( bool $emailed, string $email, string $pay_url ): \WP_REST_Response {
	return new \WP_REST_Response(
		[
			'emailed' => $emailed,
			'pay_url' => $pay_url,
			'message' => $emailed
				/* translators: %s: email address. */
				? sprintf( __( 'Payment link sent to %s.', 'producerkit' ), $email )
				: __( 'No email was sent, so please pass this link on yourself:', 'producerkit' ),
		]
	);
}

/** The screen was showing something that is no longer so. */
function out_of_date(): \WP_Error {
	return new \WP_Error( 'nothing_due', __( 'That has changed since this page was loaded. Please reload it.', 'producerkit' ), [ 'status' => 409 ] );
}

/** There is an order, but the money is already on its way. */
function not_payable(): \WP_Error {
	return new \WP_Error( 'not_payable', __( 'That payment is already on its way, so there is no link to send.', 'producerkit' ), [ 'status' => 409 ] );
}

function conflict( \WP_Error $error ): \WP_Error {
	$error->add_data( [ 'status' => 409 ] );
	return $error;
}
