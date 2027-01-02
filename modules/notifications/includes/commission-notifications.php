<?php
/**
 * Commission email notifications.
 *
 * Hooks the commissions module's actions; if that module is disabled the
 * actions simply never fire. Suppress filters:
 *   - 'pkit_notify_commission_created'      → bool (staff: a request arrived)
 *   - 'pkit_notify_commission_quoted'       → bool (customer: here is the quote)
 *   - 'pkit_notify_commission_accepted'     → bool (staff: they said yes)
 *   - 'pkit_notify_commission_confirmation' → bool (customer: thank you, and here is where to pay)
 *   - 'pkit_notify_commission_declined'     → bool (staff: they said no)
 *   - 'pkit_notify_commission_complete'     → bool (customer: it is finished)
 *
 * wc-artisan-tools built these on WC_Email subclasses, which meant the
 * commission workflow could not run without WooCommerce. Here they are plain
 * wp_mail through the notifications module, so a maker with no store still
 * gets their mail. The woocommerce module may later re-home them onto
 * WC_Email so they appear under WooCommerce → Settings → Emails, but that is
 * an enhancement rather than a dependency.
 *
 * They use the trade's own word for the job, as the form does.
 */

declare(strict_types=1);

namespace ProducerKit\Notifications\Commissions;

use ProducerKit\Commissions\Budgets;
use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Questions;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Store;
use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\LocalTime;
use ProducerKit\Core\PaymentParts;

use function ProducerKit\Notifications\Email\{ paragraph, paragraph_with_link, send };

defined( 'ABSPATH' ) || exit;

/**
 * The customer-facing link for a quote decision.
 *
 * Filterable because a site may have its own page for this.
 */
function decision_url( array $commission, string $decision ): string {
	// The confirmation page, not the REST route. That route is POST-only on
	// purpose — a mail client prefetching a link must not be able to accept a
	// quote — and a click is a GET, so linking straight at it 404'd every
	// customer who tried.
	$url = QuoteResponse\url_for( (string) ( $commission['quote_token'] ?? '' ) );

	/**
	 * Filters the accept/decline URL sent to the customer.
	 *
	 * @param string $url        Default confirmation page.
	 * @param array  $commission Commission data.
	 * @param string $decision   'accept' or 'decline'.
	 */
	return (string) apply_filters( 'pkit_commission_decision_url', $url, $commission, $decision );
}

/**
 * A two-column table, leaving out anything with no value.
 *
 * @param array<string, string> $rows Label => value, both plain text.
 */
function table_html( array $rows ): string {
	$rows = array_filter( $rows );

	if ( ! $rows ) {
		return '';
	}

	$cell = 'padding:6px 12px;border-bottom:1px solid #f3f4f6;';
	$html = '<table style="border-collapse:collapse;width:100%;margin:12px 0;">';
	foreach ( $rows as $label => $value ) {
		$html .= '<tr><td style="' . $cell . 'color:#6b7280;">' . esc_html( (string) $label )
			. '</td><td style="' . $cell . '"><strong>' . nl2br( esc_html( $value ) ) . '</strong></td></tr>';
	}

	return $html . '</table>';
}

/**
 * Summarise what was asked for, using whatever the customer supplied.
 */
function request_summary( array $commission ): string {
	$deadline = (string) ( $commission['deadline'] ?? '' );

	return '<p>' . nl2br( esc_html( (string) ( $commission['description'] ?? '' ) ) ) . '</p>'
		. table_html(
			[
				// Stored as slugs, which are nobody's words.
				__( 'Type', 'producerkit' )     => Store\term_label( (string) ( $commission['product_type'] ?? '' ), 'pkit_product_type' ),
				__( 'Material', 'producerkit' ) => Store\term_label( (string) ( $commission['material'] ?? '' ), 'pkit_material' ),
				...Questions\rows( $commission ),
				__( 'Budget', 'producerkit' )   => Budgets\label( (string) ( $commission['budget_range'] ?? '' ), (string) ( $commission['product_type'] ?? '' ) ),
				__( 'Deadline', 'producerkit' ) => '' === $deadline ? '' : LocalTime\format( $deadline, (string) get_option( 'date_format' ) ),
				__( 'Links', 'producerkit' )    => implode( "\n", (array) ( $commission['links'] ?? [] ) ),
				// Their names only. Somebody has to be signed in to open one.
				__( 'Files', 'producerkit' )    => QuoteResponse\file_names( $commission ),
			]
		);
}

/**
 * What was agreed.
 */
function quote_summary( array $commission ): string {
	return table_html(
		[
			__( 'Price', 'producerkit' )           => Payments\price( $commission ),
			__( 'Estimated ready', 'producerkit' ) => QuoteResponse\estimated_date( $commission ),
			...QuoteResponse\terms( $commission ),
		]
	);
}

/**
 * What the customer needs to know about paying, and the way to do it, or ''.
 */
function payment_html( array $commission ): string {
	$payment = Payments\for_customer( $commission );

	if ( '' === $payment['note'] ) {
		return '';
	}

	$html = paragraph( $payment['note'] );

	return '' === $payment['pay_url']
		? $html
		: $html . paragraph_with_link( __( 'If you have not paid yet, you can do that here:', 'producerkit' ), $payment['pay_url'] );
}

/**
 * The way back to it, for as long as the commission exists.
 */
function standing_html( array $commission ): string {
	return paragraph_with_link(
		__( 'You can see where things stand here at any time:', 'producerkit' ),
		QuoteResponse\url_for( (string) $commission['token'] )
	);
}

/**
 * What staff need to know about the money, or ''.
 */
function staff_payment_html( array $commission ): string {
	$state = Payments\state( $commission );
	$which = PaymentParts\outstanding( $state );
	$html  = '';

	if ( '' === $which ) {
		return '';
	}

	if ( '' !== $state['problem'] ) {
		return paragraph(
			sprintf(
				/* translators: %s: what went wrong. */
				__( 'Payment could not be asked for online: %s You can send the payment link yourself once that is sorted out.', 'producerkit' ),
				$state['problem']
			)
		);
	}

	if ( 'now' === $which ) {
		$html .= paragraph(
			sprintf(
				/* translators: %s: amount of money. */
				__( '%s is due online. This moves to In progress once it is paid.', 'producerkit' ),
				$state['now']['amount']
			)
		);
	}

	foreach ( $state['stages'] as $stage ) {
		$html .= paragraph(
			sprintf(
				/* translators: 1: when a payment is due, such as "When the design is approved", 2: amount of money, 3: the name of a button. */
				__( '%1$s: %2$s. They are asked for it when you press %3$s beside their request.', 'producerkit' ),
				$stage['name'],
				$stage['amount'],
				__( 'Email payment link', 'producerkit' )
			)
		);
	}

	return null === $state['later'] ? $html : $html . paragraph(
		sprintf(
			/* translators: 1: amount of money, 2: the name of a button. */
			__( 'You agreed to take %1$s when the piece is finished. They are asked for it when you press %2$s.', 'producerkit' ),
			$state['later']['amount'],
			__( 'Complete', 'producerkit' )
		)
	);
}

function staff_link_html(): string {
	return paragraph_with_link( __( 'See all requests:', 'producerkit' ), admin_url( 'admin.php?page=producerkit-commissions' ) );
}

/**
 * Write to the customer, if there is an address to write to.
 */
function send_to_customer( array $commission, string $subject, string $body ): bool {
	$email = (string) ( $commission['email'] ?? '' );

	return is_email( $email ) && send( $subject, $body, [ $email ] );
}

/* ── New request → staff ───────────────────────── */

add_action(
	'pkit_commission_created',
	function ( array $commission ): void {
		// The honeypot receipt has id 0 and was never stored; do not mail on it.
		if ( 0 === (int) ( $commission['id'] ?? 0 ) ) {
			return;
		}

		if ( ! apply_filters( 'pkit_notify_commission_created', true, $commission ) ) {
			return;
		}

		/* translators: %s: customer name. */
		$body  = paragraph( sprintf( __( '%s has sent you a request.', 'producerkit' ), (string) $commission['name'] ) );
		$body .= request_summary( $commission );
		/* translators: %s: email address. */
		$body .= paragraph( sprintf( __( 'Email: %s', 'producerkit' ), (string) $commission['email'] ) );
		if ( ! empty( $commission['phone'] ) ) {
			/* translators: %s: phone number. */
			$body .= paragraph( sprintf( __( 'Phone: %s', 'producerkit' ), (string) $commission['phone'] ) );
		}
		$body .= staff_link_html();

		send(
			sprintf(
				/* translators: 1: this trade's word for a commission, lowercase singular, 2: customer name. */
				__( 'New %1$s from %2$s', 'producerkit' ),
				Vocabulary\singular_lower(),
				(string) $commission['name']
			),
			$body
		);
	}
);

/* ── Quote sent → customer ─────────────────────── */

add_action(
	'pkit_commission_quoted',
	function ( array $commission ): void {
		if ( ! apply_filters( 'pkit_notify_commission_quoted', true, $commission ) ) {
			return;
		}

		$body = paragraph( __( 'Thank you for your inquiry. Here is a quote for the piece you described.', 'producerkit' ) );

		$body .= quote_summary( $commission );
		if ( ! empty( $commission['maker_note'] ) ) {
			$body .= '<p>' . nl2br( esc_html( (string) $commission['maker_note'] ) ) . '</p>';
		}
		$body .= payment_html( $commission );
		$body .= paragraph_with_link( __( 'To accept or decline, open:', 'producerkit' ), decision_url( $commission, 'accept' ) );
		$body .= paragraph(
			sprintf(
				/* translators: %d: number of days. */
				_n( 'This quote is good for %d day.', 'This quote is good for %d days.', Store\QUOTE_TTL_DAYS, 'producerkit' ),
				Store\QUOTE_TTL_DAYS
			)
		);

		send_to_customer( $commission, __( 'Your quote is ready', 'producerkit' ), $body );
	}
);

/* ── Accepted → customer, who did it themselves ── */

add_action(
	'pkit_commission_accepted',
	function ( array $commission, bool $by_customer = false ): void {
		// An answer staff typed in is one the customer gave some other way.
		// The payment link has its own button for that.
		if ( ! $by_customer || ! apply_filters( 'pkit_notify_commission_confirmation', true, $commission ) ) {
			return;
		}

		$body = paragraph(
			sprintf(
				/* translators: 1: customer name, 2: this trade's word for a commission, lowercase singular. */
				__( 'Thank you, %1$s — your %2$s is confirmed.', 'producerkit' ),
				(string) $commission['name'],
				Vocabulary\singular_lower()
			)
		);
		$body .= quote_summary( $commission );
		$body .= payment_html( $commission );
		$body .= standing_html( $commission );

		send_to_customer(
			$commission,
			sprintf(
				/* translators: %s: this trade's word for a commission, lowercase singular. */
				__( 'Your %s is confirmed', 'producerkit' ),
				Vocabulary\singular_lower()
			),
			$body
		);
	},
	10,
	2
);

/* ── Accepted / declined → staff ───────────────── */

add_action(
	'pkit_commission_accepted',
	function ( array $commission ): void {
		if ( ! apply_filters( 'pkit_notify_commission_accepted', true, $commission ) ) {
			return;
		}

		/* translators: %s: customer name. */
		$body  = paragraph( sprintf( __( '%s accepted the quote.', 'producerkit' ), (string) $commission['name'] ) );
		$body .= quote_summary( $commission );
		$body .= staff_payment_html( $commission );
		$body .= request_summary( $commission );
		$body .= staff_link_html();

		/* translators: %s: customer name. */
		send( sprintf( __( 'Quote accepted by %s', 'producerkit' ), (string) $commission['name'] ), $body );
	}
);

add_action(
	'pkit_commission_declined',
	function ( array $commission ): void {
		if ( ! apply_filters( 'pkit_notify_commission_declined', true, $commission ) ) {
			return;
		}

		send(
			/* translators: %s: customer name. */
			sprintf( __( 'Quote declined by %s', 'producerkit' ), (string) $commission['name'] ),
			/* translators: %s: customer name. */
			paragraph( sprintf( __( '%s declined the quote.', 'producerkit' ), (string) $commission['name'] ) )
		);
	}
);

/* ── Complete → customer ───────────────────────── */

add_action(
	'pkit_commission_complete',
	function ( array $commission ): void {
		if ( ! apply_filters( 'pkit_notify_commission_complete', true, $commission ) ) {
			return;
		}

		$owed  = '' !== PaymentParts\outstanding( Payments\state( $commission ) );
		$body  = paragraph( __( 'Your piece is done. We will be in touch about getting it to you.', 'producerkit' ) );
		$body .= $owed ? payment_html( $commission ) : '';
		$body .= standing_html( $commission );

		send_to_customer(
			$commission,
			sprintf(
				/* translators: %s: this trade's word for a commission, lowercase singular. */
				__( 'Your %s is finished', 'producerkit' ),
				Vocabulary\singular_lower()
			),
			$body
		);
	}
);

/* ── Payment link → customer, when staff ask ───── */

/**
 * Email a customer the link for paying what they owe next.
 *
 * @param array $commission Public-safe commission data.
 */
function send_payment_link( array $commission ): bool {
	$word    = Vocabulary\singular_lower();
	$payment = Payments\for_customer( $commission );

	$body = paragraph(
		sprintf(
			/* translators: 1: customer name, 2: this trade's word for a commission, lowercase singular. */
			__( 'Hi %1$s, this is about your %2$s.', 'producerkit' ),
			(string) $commission['name'],
			$word
		)
	);
	$body .= quote_summary( $commission );
	$body .= paragraph( $payment['note'] );
	$body .= paragraph_with_link( __( 'You can pay online here:', 'producerkit' ), $payment['pay_url'] );
	$body .= standing_html( $commission );

	return send_to_customer(
		$commission,
		/* translators: %s: this trade's word for a commission, lowercase singular. */
		sprintf( __( 'Payment link for your %s', 'producerkit' ), $word ),
		$body
	);
}
