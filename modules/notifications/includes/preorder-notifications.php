<?php
/**
 * Pre-order email notifications.
 *
 * Hooks the pre-order module's actions; if that module is disabled the
 * actions simply never fire. Suppress filters:
 *   - 'pkit_notify_preorder_created'        → bool (staff email)
 *   - 'pkit_notify_preorder_confirmation'   → bool (customer email)
 *   - 'pkit_notify_preorder_status_changed' → bool (customer "ready" email)
 *   - 'pkit_notify_preorder_cancelled'      → bool (staff email, paid orders only)
 */

declare(strict_types=1);

namespace ProducerKit\Notifications\PreOrder;

use ProducerKit\Core\LocalTime;
use ProducerKit\PreOrder\OrderResponse;
use ProducerKit\PreOrder\Payments;

use function ProducerKit\Notifications\Email\send;

defined( 'ABSPATH' ) || exit;

/**
 * Render the order's item lines as simple HTML rows.
 */
function items_html( array $order ): string {
	$cell = 'padding:6px 12px;border-bottom:1px solid #f3f4f6;';
	$html = '<table style="border-collapse:collapse;width:100%;margin:12px 0;">';
	foreach ( $order['items'] as $item ) {
		$html .= '<tr><td style="' . $cell . '">'
			. (int) $item['qty'] . ' × <strong>' . esc_html( $item['title'] ) . '</strong>'
			. ( $item['unit'] !== '' ? ' <span style="color:#6b7280;">(' . esc_html( $item['unit'] ) . ')</span>' : '' )
			. '</td>'
			. ( $item['price'] !== '' ? '<td style="' . $cell . 'color:#4b5563;">' . esc_html( Payments\price_label( $item ) ) . '</td>' : '' )
			. '</tr>';
	}
	$html .= '</table>';
	return $html;
}

/**
 * The pickup date as the site writes dates.
 */
function pickup_date( array $order ): string {
	return LocalTime\format( (string) $order['pickup_date'], (string) get_option( 'date_format' ) );
}

/**
 * When and where to collect, such as "January 14, 2027, at Studio".
 */
function pickup( array $order ): string {
	if ( '' === (string) $order['location_name'] ) {
		return pickup_date( $order );
	}

	return sprintf(
		/* translators: 1: pickup date, 2: pickup location. */
		__( '%1$s, at %2$s', 'producerkit' ),
		pickup_date( $order ),
		(string) $order['location_name']
	);
}

function paragraph( string $text ): string {
	return '<p>' . esc_html( $text ) . '</p>';
}

/**
 * A sentence, then a link on a line of its own.
 */
function paragraph_with_link( string $text, string $url ): string {
	return '<p>' . esc_html( $text ) . '<br><a href="' . esc_url( $url ) . '" style="color:#065f46;">' . esc_html( $url ) . '</a></p>';
}

/**
 * What the customer needs to know about paying, and the way to do it.
 */
function payment_html( array $order ): string {
	$html    = paragraph( implode( ' ', Payments\sentences( $order ) ) );
	$pay_url = Payments\pay_url( Payments\state( $order ) );

	return '' === $pay_url ? $html : $html . paragraph_with_link( __( 'If you have not paid yet, you can do that here:', 'producerkit' ), $pay_url );
}

/**
 * The way back to the order. The form says it can be changed, and this is
 * the only place a customer who closed the tab can find the link.
 */
function manage_html( array $order ): string {
	return paragraph_with_link(
		__( 'Plans change — you can view or cancel this order here:', 'producerkit' ),
		OrderResponse\url_for( (string) $order['token'] )
	);
}

/**
 * What staff need to know about the money, or ''.
 */
function staff_payment_html( array $order ): string {
	$state = Payments\state( $order );

	if ( null === $state ) {
		return '';
	}

	if ( '' !== $state['problem'] ) {
		return paragraph(
			sprintf(
				/* translators: %s: what went wrong. */
				__( 'The customer was not asked to pay online: %s They have been told you will be in touch about payment.', 'producerkit' ),
				$state['problem']
			)
		);
	}

	return Payments\is_unpaid( $state )
		? paragraph(
			sprintf(
				/* translators: %s: amount of money. */
				__( 'They were asked to pay %s online. The order stays off your harvest list until they do, or until you confirm it yourself.', 'producerkit' ),
				$state['now']['amount']
			)
		)
		: '';
}

/* ── New pre-order → staff ─────────────────────── */

add_action(
	'pkit_preorder_created',
	function ( array $order ): void {
		if ( ! apply_filters( 'pkit_notify_preorder_created', true, $order ) ) {
			return;
		}

		$subject = sprintf(
			/* translators: 1: customer name, 2: pickup date. */
			__( 'New pre-order: %1$s, pickup %2$s', 'producerkit' ),
			$order['name'],
			pickup_date( $order )
		);

		$body  = paragraph(
			sprintf(
				/* translators: 1: customer name, 2: pickup date and place. */
				__( '%1$s placed a pre-order. Pickup: %2$s.', 'producerkit' ),
				$order['name'],
				pickup( $order )
			)
		);
		$body .= items_html( $order );
		$body .= staff_payment_html( $order );
		if ( $order['email'] ) {
			/* translators: %s: email address. */
			$body .= paragraph( sprintf( __( 'Email: %s', 'producerkit' ), $order['email'] ) );
		}
		if ( $order['phone'] ) {
			/* translators: %s: phone number. */
			$body .= paragraph( sprintf( __( 'Phone: %s', 'producerkit' ), $order['phone'] ) );
		}
		if ( $order['note'] ) {
			/* translators: %s: the customer's note. */
			$body .= paragraph( sprintf( __( 'Note: %s', 'producerkit' ), $order['note'] ) );
		}
		$body .= paragraph_with_link( __( 'Manage pre-orders:', 'producerkit' ), admin_url( 'admin.php?page=producerkit-preorders' ) );

		send( $subject, $body );
	}
);

/* ── New pre-order → customer ──────────────────── */

add_action(
	'pkit_preorder_created',
	function ( array $order ): void {
		if ( ! $order['email'] || ! apply_filters( 'pkit_notify_preorder_confirmation', true, $order ) ) {
			return;
		}

		$body  = paragraph(
			sprintf(
				/* translators: 1: customer name, 2: pickup date and place. */
				__( 'Thanks, %1$s! We received your pre-order. Pickup: %2$s.', 'producerkit' ),
				$order['name'],
				pickup( $order )
			)
		);
		$body .= items_html( $order );
		$body .= payment_html( $order );
		$body .= paragraph( __( 'We will email you when your order is ready.', 'producerkit' ) );
		$body .= manage_html( $order );

		/* translators: %s: pickup date. */
		send( sprintf( __( 'Your pre-order for %s', 'producerkit' ), pickup_date( $order ) ), $body, [ $order['email'] ] );
	}
);

/* ── Ready for pickup → customer ───────────────── */

add_action(
	'pkit_preorder_status_changed',
	function ( array $order, string $old, string $new ): void {
		if ( $new !== 'ready' || ! $order['email'] ) {
			return;
		}
		if ( ! apply_filters( 'pkit_notify_preorder_status_changed', true, $order, $old, $new ) ) {
			return;
		}

		$body  = paragraph(
			sprintf(
				/* translators: 1: customer name, 2: pickup date and place. */
				__( 'Hi %1$s, your pre-order is ready. Pickup: %2$s.', 'producerkit' ),
				$order['name'],
				pickup( $order )
			)
		);
		$body .= items_html( $order );
		$body .= payment_html( $order );

		send( __( 'Your pre-order is ready for pickup', 'producerkit' ), $body, [ $order['email'] ] );
	},
	10,
	3
);

/* ── Cancelled after paying → staff ─────────────
 *
 * Only when there is money to give back. Somebody has to decide about it, and
 * neither WooCommerce nor anything else here would tell them.
 */

add_action(
	'pkit_preorder_cancelled',
	function ( array $order ): void {
		$state = Payments\state( $order );

		if ( ! Payments\has_paid( $state ) || ! apply_filters( 'pkit_notify_preorder_cancelled', true, $order ) ) {
			return;
		}

		$body = paragraph(
			sprintf(
				/* translators: 1: customer name, 2: pickup date and place. */
				__( '%1$s cancelled a pre-order they had paid for. Pickup was: %2$s.', 'producerkit' ),
				$order['name'],
				pickup( $order )
			)
		);
		$body .= items_html( $order );
		$body .= paragraph( __( 'Nothing has been refunded. They have been told you will be in touch about it.', 'producerkit' ) );

		foreach ( [ 'now', 'later' ] as $which ) {
			$part = $state[ $which ];
			if ( Payments\PAID === ( $part['status'] ?? '' ) && '' !== $part['shop_url'] ) {
				/* translators: %s: amount of money. */
				$body .= paragraph_with_link( sprintf( __( 'The payment of %s, to refund it in WooCommerce:', 'producerkit' ), $part['amount'] ), $part['shop_url'] );
			}
		}

		/* translators: %s: customer name. */
		send( sprintf( __( 'Paid pre-order cancelled: %s', 'producerkit' ), $order['name'] ), $body );
	}
);

/* ── Payment link → customer, when staff ask ───── */

/**
 * Email a customer the link for paying what they owe next.
 *
 * @param array $order Public-safe order data.
 * @param array $part  The part to pay, from Payments\state().
 */
function send_payment_link( array $order, array $part ): bool {
	$body  = paragraph(
		sprintf(
			/* translators: 1: customer name, 2: pickup date and place. */
			__( 'Hi %1$s, this is about your pre-order. Pickup: %2$s.', 'producerkit' ),
			$order['name'],
			pickup( $order )
		)
	);
	$body .= items_html( $order );
	/* translators: %s: amount of money. */
	$body .= paragraph_with_link( sprintf( __( 'You can pay %s online here:', 'producerkit' ), $part['amount'] ), $part['pay_url'] );
	$body .= manage_html( $order );

	return send( __( 'Payment link for your pre-order', 'producerkit' ), $body, [ $order['email'] ] );
}
