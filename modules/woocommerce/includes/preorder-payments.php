<?php
/**
 * Taking money for a pre-order.
 *
 * The pre-order module asks what an order costs up front and where its
 * payment stands, and this answers. It raises the WooCommerce order as the
 * pre-order is placed, so the customer goes straight on to pay, and it keeps
 * the two in step when either side is cancelled.
 *
 * WooCommerce remains the authority on whether money arrived. What is written
 * back to its orders is only ever that nobody should pay one any more, or
 * that the thing it paid for has been collected.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\PreorderPayments;

use ProducerKit\Core\Deposits;
use ProducerKit\Core\LocalTime;
use ProducerKit\PreOrder\OrderResponse;
use ProducerKit\PreOrder\Orders;
use ProducerKit\PreOrder\Payments;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Settlement;

defined( 'ABSPATH' ) || exit;

const TYPE = 'preorder';

/**
 * Everything this file listens for, in one place.
 */
function listen(): void {
	add_filter( 'pkit_preorder_terms', __NAMESPACE__ . '\\terms', 10, 2 );
	add_filter( 'pkit_preorder_payment', __NAMESPACE__ . '\\state', 10, 2 );

	// Before the emails at 10, which have to say what is owed and where to pay it.
	add_action( 'pkit_preorder_created', __NAMESPACE__ . '\\on_created', 5 );

	add_action( 'pkit_preorder_cancelled', __NAMESPACE__ . '\\withdraw_unpaid' );
	add_action( 'pkit_preorder_deleted', __NAMESPACE__ . '\\withdraw_unpaid' );
	add_action( 'pkit_preorder_status_changed', __NAMESPACE__ . '\\on_status_changed', 10, 3 );
	add_action( 'pkit_request_settled', __NAMESPACE__ . '\\on_settled', 10, 2 );

	add_filter( 'woocommerce_available_payment_gateways', __NAMESPACE__ . '\\only_real_payments' );
	add_action( 'woocommerce_thankyou', __NAMESPACE__ . '\\show_pickup', 5 );
	add_filter( 'woocommerce_payment_complete_order_status', __NAMESPACE__ . '\\status_when_paid', 10, 2 );
	add_filter( 'woocommerce_email_enabled_customer_completed_order', __NAMESPACE__ . '\\nothing_is_on_its_way', 10, 2 );
	add_filter( 'woocommerce_email_enabled_cancelled_order', __NAMESPACE__ . '\\not_if_withdrawn', 10, 2 );
	add_filter( 'woocommerce_email_enabled_customer_cancelled_order', __NAMESPACE__ . '\\not_if_withdrawn', 10, 2 );
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );
}

listen();

/* ───────────────────────────────────────────────
 * Answering the pre-order module
 * ─────────────────────────────────────────────── */

/**
 * What a product asks for up front, in words, if it can really be asked for.
 *
 * @param mixed $terms Whatever an earlier filter said.
 */
function terms( mixed $terms, int $product_id ): mixed {
	$policy = Deposits\for_product( $product_id );

	if ( ! Deposits\asks_now( $policy ) || ! Checkout\can_take_payment() ) {
		return $terms;
	}

	$items = Orders\normalize_items(
		[
			[
				'product_id' => $product_id,
				'qty'        => 1,
			],
		]
	);
	if ( is_wp_error( $items ) ) {
		return $terms;
	}

	$priced = Checkout\price_preorder( [ 'items' => $items ] );
	if ( is_wp_error( $priced ) ) {
		return $terms;
	}

	// A $60 deposit on a $40 bowl is the full price, and should say so.
	return Deposits\describe( array_merge( $policy, [ 'mode' => $priced['lines'][0]['mode'] ] ) );
}

/**
 * Where a pre-order's payment stands.
 *
 * @param mixed $state Whatever an earlier filter said.
 * @param array $order Public-safe order data.
 */
function state( mixed $state, array $order ): mixed {
	$standing = Checkout\standing( TYPE, (int) ( $order['id'] ?? 0 ) );

	if ( null === $standing ) {
		return $state;
	}

	$now   = show( $standing['now'] );
	$later = show( $standing['later'] );

	// Nobody owes anything on a cancelled order. What was already paid still
	// matters, because somebody has to decide about giving it back.
	if ( 'cancelled' === ( $order['status'] ?? '' ) ) {
		$now   = $now && Payments\DUE !== $now['status'] ? $now : null;
		$later = $later && Payments\DUE !== $later['status'] ? $later : null;

		if ( ! $now && ! $later ) {
			return $state;
		}
	}

	$priced = Checkout\price_preorder( $order );

	return [
		'now'      => $now,
		'later'    => $later,
		'problem'  => $standing['problem'],
		'unpriced' => is_wp_error( $priced ) ? [] : $priced['unpriced'],
	];
}

/**
 * One half of a payment, in the pre-order module's words.
 */
function show( ?array $half ): ?array {
	if ( null === $half ) {
		return null;
	}

	$order = $half['order'];

	return [
		'status'    => match ( $half['status'] ) {
			Checkout\WAITING  => Payments\WAITING,
			Checkout\PAID     => Payments\PAID,
			Checkout\REVERSED => Payments\REVERSED,
			default           => Payments\DUE,
		},
		// Once there is an order, its total is what is really charged, tax
		// included. Before that, say when tax will be added to the figure.
		'amount'    => $order ? order_total( $order ) : trim( Deposits\money( $half['amount'] ) . ' ' . tax_note() ),
		'pay_url'   => $order && $order->needs_payment() ? (string) $order->get_checkout_payment_url() : '',
		'in_person' => $half['in_person'],
		'shop_url'  => $order ? (string) $order->get_edit_order_url() : '',
	];
}

function order_total( \WC_Order $order ): string {
	return html_entity_decode(
		wp_strip_all_tags( (string) wc_price( (float) $order->get_total(), [ 'currency' => $order->get_currency() ] ) ),
		ENT_QUOTES,
		'UTF-8'
	);
}

/** "(ex. tax)" where the shop adds tax to the prices it shows, or ''. */
function tax_note(): string {
	return wc_tax_enabled() && 'incl' !== get_option( 'woocommerce_tax_display_shop' )
		? (string) WC()->countries->ex_tax_or_vat()
		: '';
}

/* ───────────────────────────────────────────────
 * Following a pre-order through its life
 * ─────────────────────────────────────────────── */

/**
 * Raise the order for a pre-order that asks for money up front.
 *
 * A failure here is soft, as it is for a commission. The pre-order has been
 * saved and stands; the producer is told what went wrong, and the customer is
 * told to expect to hear from them.
 */
function on_created( array $order ): void {
	$id   = (int) ( $order['id'] ?? 0 );
	$asks = array_filter(
		(array) ( $order['items'] ?? [] ),
		static fn ( $item ): bool => Deposits\asks_now( Deposits\for_product( (int) ( $item['product_id'] ?? 0 ) ) )
	);

	if ( $id < 1 || ! $asks ) {
		return;
	}

	if ( ! Checkout\can_take_payment() ) {
		Settlement\record_problem( TYPE, $id, __( 'WooCommerce has no online payment method switched on.', 'producerkit' ) );
		return;
	}

	$checkout = Checkout\checkout_for_preorder( $order );

	if ( is_wp_error( $checkout ) ) {
		Settlement\record_problem( TYPE, $id, $checkout->get_error_message() );
	}
}

/**
 * Switch off any payment link for an order that is not going ahead.
 *
 * Nothing already paid is touched. Whether to give a deposit back is the
 * producer's decision, and WooCommerce is where they would do it.
 */
function withdraw_unpaid( array $order ): void {
	$standing = Checkout\standing( TYPE, (int) ( $order['id'] ?? 0 ) );

	foreach ( [ 'now', 'later' ] as $which ) {
		$half = $standing[ $which ] ?? null;

		if ( $half && $half['order'] && in_array( $half['status'], [ Checkout\DUE, Checkout\WAITING ], true ) ) {
			Checkout\withdraw( $half['order'], __( 'The pre-order was cancelled.', 'producerkit' ) );
		}
	}
}

/**
 * Staff moved an order along.
 */
function on_status_changed( array $order, string $old_status, string $new_status ): void {
	if ( 'cancelled' === $new_status ) {
		withdraw_unpaid( $order );
		return;
	}

	if ( 'picked_up' !== $new_status ) {
		return;
	}

	// Collected, so there is nothing left for the shop to process. Without
	// this every pre-order has to be finished off twice, once in each list.
	$standing = Checkout\standing( TYPE, (int) ( $order['id'] ?? 0 ) );

	foreach ( [ 'now', 'later' ] as $which ) {
		$paid = $standing[ $which ]['order'] ?? null;

		if ( $paid && $paid->has_status( 'processing' ) ) {
			$paid->update_status( 'completed', __( 'The pre-order was collected.', 'producerkit' ) );
		}
	}
}

/**
 * The money that holds an order has arrived, so the order is confirmed.
 *
 * Only from pending. A payment that lands after a cancellation must not bring
 * the order back, and one already marked ready must not be set back a step.
 */
function on_settled( string $type, int $id ): void {
	if ( TYPE !== $type ) {
		return;
	}

	$order = Orders\get_order( $id );

	if ( $order && 'pending' === $order['status'] ) {
		Orders\update_status( $id, 'confirmed' );
	}
}

/* ───────────────────────────────────────────────
 * On WooCommerce's own pages
 * ─────────────────────────────────────────────── */

/**
 * The pre-order a WooCommerce order is paying for, or null.
 */
function preorder_for( int $order_id ): ?array {
	$request = Settlement\find_by_order( $order_id );

	return $request && TYPE === $request['type'] ? Orders\get_order( $request['id'] ) : null;
}

/**
 * Leave cash on delivery off the page where a pre-order is paid for.
 *
 * WooCommerce counts an order placed with it as paid, so somebody choosing it
 * for their deposit would have the order confirmed for nothing.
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

	if ( preorder_for( absint( get_query_var( 'order-pay' ) ) ) ) {
		unset( $gateways['cod'] );
	}

	return $gateways;
}

/**
 * A paid pre-order is being worked on until somebody collects it.
 *
 * Left alone, WooCommerce sees lines with no product behind them, decides
 * there is nothing to send, and calls the order completed. The customer is
 * then thanked for a deposit with "your order has been fulfilled".
 *
 * @param mixed $status The status WooCommerce would give it.
 */
function status_when_paid( mixed $status, int $order_id ): mixed {
	$preorder = preorder_for( $order_id );

	if ( ! $preorder ) {
		return $status;
	}

	// A balance can be paid after the fact, and then it really is finished.
	return 'picked_up' === $preorder['status'] ? 'completed' : 'processing';
}

/**
 * Don't send "Your order is on its way!" to somebody who has just been handed it.
 *
 * @param mixed $enabled
 * @param mixed $order   The order, or nothing when WooCommerce is listing its emails.
 */
function nothing_is_on_its_way( mixed $enabled, mixed $order ): mixed {
	return $order instanceof \WC_Order && preorder_for( (int) $order->get_id() ) ? false : $enabled;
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

/**
 * After paying, say what the shop's own page cannot: when and where to come,
 * and what is left to pay.
 */
function show_pickup( int $order_id ): void {
	$preorder = preorder_for( $order_id );

	if ( ! $preorder ) {
		return;
	}

	$date = LocalTime\format( $preorder['pickup_date'], (string) get_option( 'date_format' ) );
	?>
	<section class="pkit-preorder-pickup">
		<h2><?php esc_html_e( 'Your pre-order', 'producerkit' ); ?></h2>
		<p>
			<?php
			echo esc_html(
				'' === $preorder['location_name']
					/* translators: %s: pickup date. */
					? sprintf( __( 'Pickup: %s', 'producerkit' ), $date )
					/* translators: 1: pickup date, 2: pickup location. */
					: sprintf( __( 'Pickup: %1$s, %2$s', 'producerkit' ), $date, $preorder['location_name'] )
			);
			?>
			<br>
			<?php echo esc_html( implode( ' ', Payments\sentences( $preorder ) ) ); ?>
		</p>
		<p>
			<a href="<?php echo esc_url( OrderResponse\url_for( $preorder['token'] ) ); ?>">
				<?php esc_html_e( 'View or cancel your pre-order', 'producerkit' ); ?>
			</a>
		</p>
	</section>
	<?php
}

/* ───────────────────────────────────────────────
 * What the producer can do about it
 * ─────────────────────────────────────────────── */

function register_route(): void {
	// Pre-orders can be switched off on their own.
	if ( ! function_exists( '\\ProducerKit\\PreOrder\\Orders\\get_order' ) ) {
		return;
	}

	register_rest_route(
		'producerkit/v1',
		'/preorders/(?P<id>\d+)/payment',
		[
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\act',
			'permission_callback' => __NAMESPACE__ . '\\can_act',
			'args'                => [
				'action' => [
					'type'     => 'string',
					'required' => true,
					'enum'     => [ 'send_link', 'in_person' ],
				],
				// Which half the screen was showing. Without it a second click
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

/**
 * Who may ask a customer for money, or say that it arrived.
 *
 * Higher than for moving an order along, which a contributor can do.
 */
function can_act(): bool {
	return current_user_can( 'edit_others_posts' );
}

function act( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
	$order = Orders\get_order( (int) $request['id'] );
	$which = (string) $request->get_param( 'which' );

	if ( ! $order ) {
		return new \WP_Error( 'not_found', __( 'Pre-order not found.', 'producerkit' ), [ 'status' => 404 ] );
	}

	if ( Payments\outstanding( Payments\state( $order ) ) !== $which ) {
		return new \WP_Error( 'nothing_due', __( 'That has changed since this page was loaded. Please reload it.', 'producerkit' ), [ 'status' => 409 ] );
	}

	if ( 'in_person' === $request->get_param( 'action' ) ) {
		$result = Checkout\take_in_person( TYPE, $order['id'], $which );

		return is_wp_error( $result ) ? conflict( $result ) : new \WP_REST_Response( [ 'message' => __( 'Payment recorded.', 'producerkit' ) ] );
	}

	return send_link( $order, $which );
}

function send_link( array $order, string $which ): \WP_REST_Response|\WP_Error {
	if ( 'later' === $which ) {
		$raised = Checkout\balance_checkout( TYPE, $order['id'], $order );

		if ( is_wp_error( $raised ) ) {
			return conflict( $raised );
		}
	}

	$part = Payments\state( $order )[ $which ] ?? null;

	if ( ! $part || '' === $part['pay_url'] ) {
		return new \WP_Error( 'not_payable', __( 'That payment is already on its way, so there is no link to send.', 'producerkit' ), [ 'status' => 409 ] );
	}

	$emailed = '' !== $order['email']
		&& function_exists( '\\ProducerKit\\Notifications\\PreOrder\\send_payment_link' )
		&& \ProducerKit\Notifications\PreOrder\send_payment_link( $order, $part );

	return new \WP_REST_Response(
		[
			'emailed' => $emailed,
			'pay_url' => $part['pay_url'],
			'message' => $emailed
				/* translators: %s: email address. */
				? sprintf( __( 'Payment link sent to %s.', 'producerkit' ), $order['email'] )
				: __( 'No email was sent, so please pass this link on yourself:', 'producerkit' ),
		]
	);
}

function conflict( \WP_Error $error ): \WP_Error {
	$error->add_data( [ 'status' => 409 ] );
	return $error;
}
