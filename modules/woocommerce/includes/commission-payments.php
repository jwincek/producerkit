<?php
/**
 * Taking money for a commission.
 *
 * The commissions module asks where a payment stands, and this answers. It
 * raises the WooCommerce order the moment a quote is accepted, whoever
 * records that, so the customer can go straight on to pay.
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
	add_action( 'pkit_commission_cancelled', __NAMESPACE__ . '\\withdraw_unpaid' );
	add_action( 'pkit_request_settled', __NAMESPACE__ . '\\on_settled', 10, 2 );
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

	// Not agreed yet, so there is no order. Say what accepting would ask for.
	if ( 'quoted' === $status ) {
		$price = (float) ( $commission['quoted_price'] ?? 0 );

		return $price > 0 && Checkout\can_take_payment()
			? [ 'amount' => PaymentView\before_tax( $price ) ]
			: $state;
	}

	$standing = Checkout\standing( TYPE, (int) ( $commission['id'] ?? 0 ) );
	$part     = PaymentView\show( $standing['now'] ?? null );

	// Nobody owes anything on a cancelled one. What was already paid still
	// matters, because somebody has to decide about giving it back.
	if ( null === $part || ( 'cancelled' === $status && PaymentParts\DUE === $part['status'] ) ) {
		return $state;
	}

	return $part + [ 'problem' => $standing['problem'] ];
}

/**
 * Raise the order a commission is paid through.
 *
 * Failure is deliberately soft: the quote has been accepted, and that must
 * stand whatever WooCommerce does. What is owed is recorded first, so the
 * maker sees both the amount and the reason, and can send the link once the
 * reason is dealt with, or take the money in person.
 *
 * @param array $commission Public-safe commission data.
 * @return array{order_id: int, pay_url: string}|\WP_Error
 */
function raise( array $commission ): array|\WP_Error {
	$id = (int) ( $commission['id'] ?? 0 );

	Settlement\record_split( TYPE, $id, (float) ( $commission['quoted_price'] ?? 0 ), 0.0 );

	$raised = Checkout\can_take_payment()
		? Checkout\checkout_for_commission( $id )
		: new \WP_Error( 'no_payment_method', __( 'WooCommerce has no online payment method switched on.', 'producerkit' ) );

	Settlement\record_problem( TYPE, $id, is_wp_error( $raised ) ? $raised->get_error_message() : '' );

	return $raised;
}

/**
 * Switch off the payment link for one that is not going ahead.
 *
 * Nothing already paid is touched. Whether to give it back is the maker's
 * decision, and WooCommerce is where they would do it.
 */
function withdraw_unpaid( array $commission ): void {
	$owed = Checkout\standing( TYPE, (int) ( $commission['id'] ?? 0 ) )['now'] ?? null;

	if ( $owed && $owed['order'] && PaymentParts\is_owed( $owed ) ) {
		Checkout\withdraw( $owed['order'], __( 'The request was cancelled.', 'producerkit' ) );
	}
}

/**
 * A commission that has been paid for is work to start.
 *
 * set_status() enforces the transition table, so this does nothing if the
 * maker already moved it on by hand, and it cannot resurrect a cancelled one.
 */
function on_settled( string $type, int $id ): void {
	if ( TYPE === $type ) {
		Store\set_status( $id, 'in_progress' );
	}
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
	$state      = Payments\state( $commission );

	// A quote says what accepting it would cost, which nobody owes yet.
	if ( 'quoted' === $commission['status'] || ! PaymentParts\is_owed( $state ) ) {
		return PaymentView\out_of_date();
	}

	if ( 'in_person' === $request->get_param( 'action' ) ) {
		$result = Checkout\take_in_person( TYPE, $commission['id'], 'now' );

		return is_wp_error( $result )
			? PaymentView\conflict( $result )
			: new \WP_REST_Response( [ 'message' => __( 'Payment recorded.', 'producerkit' ) ] );
	}

	return PaymentParts\DUE === $state['status'] ? send_link( $commission, $state ) : PaymentView\not_payable();
}

/**
 * @param array $commission Public-safe commission data.
 * @param array $state      Where its payment stands, from Payments\state().
 */
function send_link( array $commission, array $state ): \WP_REST_Response|\WP_Error {
	// None was ever raised, or it was cancelled in WooCommerce since.
	if ( '' === $state['pay_url'] ) {
		$raised = raise( $commission );

		if ( is_wp_error( $raised ) ) {
			return PaymentView\conflict( $raised );
		}

		$state = Payments\state( $commission );
	}

	$emailed = function_exists( '\\ProducerKit\\Notifications\\Commissions\\send_payment_link' )
		&& \ProducerKit\Notifications\Commissions\send_payment_link( $commission, $state );

	return PaymentView\link_sent( $emailed, (string) $commission['email'], $state['pay_url'] );
}
