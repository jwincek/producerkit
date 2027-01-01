<?php
/**
 * Taking money for a commission.
 *
 * The commissions module asks where a payment stands, and this answers. It
 * raises a WooCommerce order the moment a quote is accepted, whoever records
 * that, so the customer can go straight on to pay. When the quote left some of
 * the price for later, a second order asks for that once the piece is finished.
 *
 * The link is always read from the order. It used to be kept on its own for a
 * week, on the maker's screen and nowhere else, so a customer who had said yes
 * was sent nothing, and after a week nobody had it.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\CommissionPayments;

use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\Store;
use ProducerKit\Core\PaymentParts;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\PaymentView;
use ProducerKit\WooCommerce\Settlement;

defined( 'ABSPATH' ) || exit;

const TYPE = 'commission';

/**
 * Everything this file listens for, in one place.
 */
function listen(): void {
	add_filter( 'pkit_commission_payment', __NAMESPACE__ . '\\state', 10, 2 );

	// Before the emails at 10, which have to say where to pay.
	add_action( 'pkit_commission_accepted', __NAMESPACE__ . '\\raise', 5 );
	add_action( 'pkit_commission_complete', __NAMESPACE__ . '\\on_finished', 5 );
	add_action( 'pkit_commission_cancelled', __NAMESPACE__ . '\\withdraw_unpaid' );
	add_action( 'pkit_request_settled', __NAMESPACE__ . '\\on_settled', 10, 2 );
	add_action( 'pkit_request_balance_settled', __NAMESPACE__ . '\\on_balance_settled', 10, 3 );
	add_filter( 'woocommerce_email_enabled_customer_completed_order', __NAMESPACE__ . '\\not_for_a_deposit', 10, 2 );
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );
}

listen();

/**
 * Where a commission's payment stands.
 *
 * @param mixed $state      Whatever an earlier filter said.
 * @param array $commission Public-safe commission data.
 */
function state( mixed $state, array $commission ): mixed {
	$status = (string) ( $commission['status'] ?? '' );
	$taxed  = Store\charges_tax( $commission );
	$price  = PaymentView\before_tax( (float) ( $commission['quoted_price'] ?? 0 ), $taxed );

	// Not agreed yet, so there is no order. Say what accepting would ask for.
	if ( 'quoted' === $status ) {
		$asked = array_map(
			static fn ( float $amount ): ?array => $amount > 0 ? [ 'amount' => PaymentView\before_tax( $amount, $taxed ) ] : null,
			Payments\split_price( $commission )
		);

		return array_filter( $asked ) && Checkout\can_take_payment() ? $asked + [ 'price' => $price ] : $state;
	}

	$standing = Checkout\standing( TYPE, (int) ( $commission['id'] ?? 0 ) );
	$parts    = PaymentView\both( $standing, 'cancelled' === $status, $taxed );

	return null === $parts ? $state : $parts + [
		'price'   => $price,
		'problem' => $standing['problem'],
	];
}

/**
 * Raise the order for what a quote asks for up front.
 *
 * Failure is deliberately soft: the quote has been accepted, and that must
 * stand whatever WooCommerce does. What is owed is recorded first, so the
 * maker sees both the amount and the reason, and can send the link once the
 * reason is dealt with, or take the money in person.
 *
 * @param array $commission Public-safe commission data.
 */
function raise( array $commission ): ?\WP_Error {
	$id    = (int) ( $commission['id'] ?? 0 );
	$split = Payments\split_price( $commission );

	Settlement\record_split( TYPE, $id, $split['now'], $split['later'] );

	if ( $split['now'] <= 0 ) {
		return null;
	}

	return note_problem( $id, Checkout\can_take_payment() ? Checkout\checkout_for_commission( $id ) : Checkout\no_payment_method() );
}

/**
 * Raise the order for whatever is still to be asked for.
 */
function raise_the_rest( array $commission ): ?\WP_Error {
	return note_problem( $commission['id'], Checkout\balance_checkout( TYPE, $commission['id'], $commission ) );
}

/**
 * Keep the reason an order could not be raised, or forget the last one.
 *
 * "Already paid" is not kept. It is an answer for whoever just asked, and
 * would otherwise be shown as the reason the rest has not been asked for.
 */
function note_problem( int $id, array|\WP_Error $raised ): ?\WP_Error {
	$problem = is_wp_error( $raised ) ? $raised : null;
	$keep    = $problem && 'already_paid' !== $problem->get_error_code();

	Settlement\record_problem( TYPE, $id, $keep ? $problem->get_error_message() : '' );

	return $problem;
}

/**
 * The piece is finished, so the rest of the price is due.
 *
 * A deposit nobody paid is not one any more, and asking for it and then for
 * the balance would be two payments on the same day. Its order is withdrawn,
 * and what it was for joins the rest. One that is on its way is left to
 * arrive, or the customer would be asked for that money twice.
 *
 * @param array $commission Public-safe commission data.
 */
function on_finished( array $commission ): void {
	$standing = Checkout\standing( TYPE, $commission['id'] );

	if ( PaymentParts\DUE !== ( $standing['later']['status'] ?? '' ) || PaymentParts\WAITING === ( $standing['now']['status'] ?? '' ) ) {
		return;
	}

	if ( PaymentParts\DUE === ( $standing['now']['status'] ?? '' ) && $standing['now']['order'] ) {
		Checkout\withdraw( $standing['now']['order'], __( 'The piece was finished first, so the full price is due instead.', 'producerkit' ) );
	}

	raise_the_rest( $commission );
}

/**
 * Switch off the payment links for one that is not going ahead.
 */
function withdraw_unpaid( array $commission ): void {
	Checkout\withdraw_unpaid( TYPE, (int) ( $commission['id'] ?? 0 ), __( 'The request was cancelled.', 'producerkit' ) );
}

/**
 * A commission that has been paid for is work to start.
 *
 * set_status() enforces the transition table, so this does nothing if the
 * maker already moved it on by hand, and it cannot resurrect a cancelled one.
 */
function on_settled( string $type, int $id ): void {
	if ( TYPE === $type ) {
		// Whatever stopped it being asked for is over, and must not be shown
		// as the reason the rest is unpaid.
		Settlement\record_problem( TYPE, $id, '' );
		Store\set_status( $id, 'in_progress' );
	}
}

/**
 * The rest was paid online, so the deposit's order has nothing left to do.
 *
 * Both name the piece, and the maker has only one to send. The second order is
 * left for them to finish when they do.
 */
function on_balance_settled( string $type, int $id, int $order_id ): void {
	$deposit = TYPE === $type && $order_id > 0 ? Checkout\standing( TYPE, $id )['now']['order'] ?? null : null;

	if ( $deposit && $deposit->has_status( 'processing' ) ) {
		$deposit->update_status(
			'completed',
			/* translators: %d: order number. */
			sprintf( __( 'The rest was paid with order %d, which is the one to finish when the piece is sent.', 'producerkit' ), $order_id )
		);
	}
}

/**
 * Don't send "Your order is on its way!" when it is only the deposit's order
 * being closed.
 *
 * @param mixed $enabled
 * @param mixed $order   The order, or nothing when WooCommerce is listing its emails.
 */
function not_for_a_deposit( mixed $enabled, mixed $order ): mixed {
	$request = $order instanceof \WC_Order ? Settlement\find_by_order( (int) $order->get_id() ) : null;

	if ( ! $request || TYPE !== $request['type'] || Settlement\LEG_DEPOSIT !== ( $request['leg'] ?? Settlement\LEG_DEPOSIT ) ) {
		return $enabled;
	}

	$rest = Checkout\standing( TYPE, $request['id'] )['later'] ?? null;

	return $rest && $rest['order'] && PaymentParts\PAID === $rest['status'] ? false : $enabled;
}

/* ───────────────────────────────────────────────
 * What the maker can do about it
 * ─────────────────────────────────────────────── */

function register_route(): void {
	// Commissions can be switched off on their own.
	if ( ! function_exists( '\\ProducerKit\\Commissions\\Store\\manage_cap' ) ) {
		return;
	}

	register_rest_route(
		'producerkit/v1',
		'/commissions/(?P<id>\d+)/payment',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\act',
			'permission_callback' => static fn (): bool => current_user_can( Store\manage_cap() ),
			'args'                => [
				'action' => [
					'type'     => 'string',
					'required' => true,
					'enum'     => [ 'send_link', 'in_person' ],
				],
				// Which part the screen was showing. Without it a second click
				// on "paid in person" would settle the balance as well.
				'which'  => [
					'type'     => 'string',
					'required' => true,
					'enum'     => [ 'now', 'later' ],
				],
			],
		]
	);
}

function act( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$row = Store\get( (int) $request['id'] );

	if ( null === $row ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ), [ 'status' => 404 ] );
	}

	$commission = Store\to_public( $row );
	$which      = (string) $request->get_param( 'which' );

	// A quote says what accepting it would cost, which nobody owes yet.
	if ( 'quoted' === $commission['status'] || PaymentParts\outstanding( Payments\state( $commission ) ) !== $which ) {
		return PaymentView\out_of_date();
	}

	if ( 'in_person' === $request->get_param( 'action' ) ) {
		$result = Checkout\take_in_person( TYPE, $commission['id'], $which );

		return is_wp_error( $result )
			? PaymentView\conflict( $result )
			: new \WP_REST_Response( [ 'message' => __( 'Payment recorded.', 'producerkit' ) ] );
	}

	return send_link( $commission, $which );
}

/**
 * @param array  $commission Public-safe commission data.
 * @param string $which      The part to ask for: 'now' or 'later'.
 */
function send_link( array $commission, string $which ): \WP_REST_Response|\WP_Error {
	$part = Payments\state( $commission )[ $which ];

	if ( PaymentParts\DUE !== $part['status'] ) {
		return PaymentView\not_payable();
	}

	// None was ever raised, or it was cancelled in WooCommerce since.
	if ( '' === $part['pay_url'] ) {
		$problem = 'now' === $which ? raise( $commission ) : raise_the_rest( $commission );

		if ( $problem ) {
			return PaymentView\conflict( $problem );
		}
	}

	$pay_url = PaymentParts\pay_url( Payments\state( $commission ) );
	$emailed = function_exists( '\\ProducerKit\\Notifications\\Commissions\\send_payment_link' )
		&& \ProducerKit\Notifications\Commissions\send_payment_link( $commission );

	return PaymentView\link_sent( $emailed, (string) $commission['email'], $pay_url );
}
