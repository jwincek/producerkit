<?php
/**
 * Keeping a request in step with the order that pays for it.
 *
 * One direction only: WooCommerce is the authority on whether money arrived,
 * and the request follows. Nothing here writes back to the order. The few
 * rules at the end are for WooCommerce's own page and emails, where an order
 * that pays for a request is not quite like one from the shop.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\OrderSync;

use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Settlement;

defined( 'ABSPATH' ) || exit;

/**
 * Everything this file listens for, in one place.
 */
function listen(): void {
	// Both fire on payment; processing is the usual one, completed covers an
	// order marked paid by hand in the admin.
	add_action( 'woocommerce_order_status_processing', __NAMESPACE__ . '\\on_paid' );
	add_action( 'woocommerce_order_status_completed', __NAMESPACE__ . '\\on_paid' );
	add_action( 'woocommerce_order_status_cancelled', __NAMESPACE__ . '\\on_cancelled' );
	add_action( 'woocommerce_order_status_refunded', __NAMESPACE__ . '\\on_cancelled' );

	add_filter( 'woocommerce_available_payment_gateways', __NAMESPACE__ . '\\only_real_payments' );
	add_filter( 'woocommerce_email_enabled_cancelled_order', __NAMESPACE__ . '\\not_if_withdrawn', 10, 2 );
	add_filter( 'woocommerce_email_enabled_customer_cancelled_order', __NAMESPACE__ . '\\not_if_withdrawn', 10, 2 );
}

listen();

/**
 * Money arrived: mark the request settled and move it along.
 */
function on_paid( int $order_id ): void {
	$request = Settlement\find_by_order( $order_id );
	if ( null === $request ) {
		return;
	}

	// A balance payment is the second leg of a request that was already
	// settled once. Routing it through mark_settled() would find settled_at
	// already stamped, return false, and drop the payment on the floor — the
	// customer would have paid the balance with nothing recording it.
	if ( Settlement\LEG_BALANCE === $request['leg'] ) {
		if ( ! Settlement\mark_balance_settled( $request['type'], $request['id'], Settlement\VIA_WC ) ) {
			return;
		}

		/**
		 * Fires when the balance on a part-paid request has been paid.
		 *
		 * @param string $type     'preorder' or 'commission'.
		 * @param int    $id       Request id.
		 * @param int    $order_id WooCommerce order id of the balance order, or 0 when it was paid in person.
		 */
		do_action( 'pkit_request_balance_settled', $request['type'], $request['id'], $order_id );

		return;
	}

	if ( Settlement\LEG_DEPOSIT !== $request['leg'] ) {
		if ( ! Settlement\mark_stage_settled( $request['type'], $request['id'], $request['leg'], Settlement\VIA_WC ) ) {
			return;
		}

		/**
		 * Fires when a payment between the first and the last has been made.
		 *
		 * @param string $type     'commission'. Nothing else has any.
		 * @param int    $id       Request id.
		 * @param int    $order_id WooCommerce order id, or 0 when it was paid in person.
		 * @param string $which    Which one: 'stage-1', 'stage-2' and so on.
		 */
		do_action( 'pkit_request_stage_settled', $request['type'], $request['id'], $order_id, $request['leg'] );

		return;
	}

	// False means it was already settled — the second of the processing /
	// completed pair, or a status flapped by hand. Everything below is
	// once-only, so stop here rather than re-running it.
	if ( ! Settlement\mark_settled( $request['type'], $request['id'] ) ) {
		return;
	}

	/**
	 * Fires when a request has been paid for, or has had its deposit paid.
	 *
	 * @param string $type     'preorder' or 'commission'.
	 * @param int    $id       Request id.
	 * @param int    $order_id WooCommerce order id, or 0 when it was paid in person.
	 */
	do_action( 'pkit_request_settled', $request['type'], $request['id'], $order_id );
}

/**
 * The order went away.
 *
 * Deliberately does not cancel the request. A refund is often a correction
 * rather than an abandonment — the maker re-quoting, a payment method
 * changing — and silently cancelling a commission someone has already started
 * cutting wood for would be worse than leaving it for a human to decide.
 */
function on_cancelled( int $order_id ): void {
	$request = Settlement\find_by_order( $order_id );
	if ( null === $request ) {
		return;
	}

	/**
	 * Fires when the order paying for a request is cancelled or refunded.
	 *
	 * @param string $type     'preorder' or 'commission'.
	 * @param int    $id       Request id.
	 * @param int    $order_id WooCommerce order id.
	 */
	do_action( 'pkit_request_payment_reversed', $request['type'], $request['id'], $order_id );
}

/* ───────────────────────────────────────────────
 * On WooCommerce's own page and in its emails
 * ─────────────────────────────────────────────── */

/**
 * Leave cash on delivery off the page where a request is paid for.
 *
 * WooCommerce counts an order placed with it as paid, so somebody choosing it
 * would have their pre-order confirmed, or their commission started, for
 * nothing.
 *
 * WooCommerce's API for paying an order counts as that page too, so this holds
 * there as well.
 *
 * @param mixed $gateways
 */
function only_real_payments( mixed $gateways ): mixed {
	if ( ! is_array( $gateways ) || ! isset( $gateways['cod'] ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
		return $gateways;
	}

	if ( Settlement\find_by_order( absint( get_query_var( 'order-pay' ) ) ) ) {
		unset( $gateways['cod'] );
	}

	return $gateways;
}

/**
 * Leave out WooCommerce's "cancelled" emails for an order the plugin withdrew.
 *
 * One cancelled by hand in WooCommerce still sends them.
 *
 * @param mixed $enabled
 * @param mixed $order   The order, or nothing when WooCommerce is listing its emails.
 */
function not_if_withdrawn( mixed $enabled, mixed $order ): mixed {
	return $order instanceof \WC_Order && 'yes' === $order->get_meta( Checkout\WITHDRAWN_META ) ? false : $enabled;
}
