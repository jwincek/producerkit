<?php
/**
 * Turning a request into something WooCommerce can take money for.
 *
 * A commission becomes a single hidden product at the quoted price. A
 * pre-order becomes one line per product, priced from the catalogue.
 *
 * The products are hidden from the shop catalogue rather than published:
 * "Dana's walnut bowl, £185" is not something another customer should be able
 * to find and buy.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\Checkout;

use ProducerKit\Commissions\Store as Commissions;
use ProducerKit\Core\Deposits;
use ProducerKit\Core\PaymentParts;
use ProducerKit\WooCommerce\Settlement;

use const ProducerKit\Core\PaymentParts\{ DUE, PAID, REVERSED, WAITING };

defined( 'ABSPATH' ) || exit;

/** Meta linking a generated product or order back to the request it came from. */
const REQUEST_META = '_pkit_request';

/** Meta on a deposit order: what each line still owes, for the balance order. */
const BALANCE_META = '_pkit_balance_lines';

/** Meta on an order this plugin cancelled itself, because nobody should pay it. */
const WITHDRAWN_META = '_pkit_withdrawn';

/**
 * Create the hidden product a commission is paid through.
 *
 * @return int|\WP_Error Product id.
 */
function product_for_commission( int $commission_id ): int|\WP_Error {
	$commission = Commissions\get( $commission_id );
	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ) );
	}

	$price = $commission['quoted_price'] ?? null;
	if ( null === $price || (float) $price <= 0 ) {
		return new \WP_Error( 'not_quoted', __( 'This commission has no quoted price to charge.', 'producerkit' ) );
	}

	// Reuse the product if one was already made, so a retry does not litter the
	// catalogue. Not to be confused with `product_id`, which is the finished
	// piece in the maker's own catalog.
	$existing = (int) ( $commission['wc_product_id'] ?? 0 );
	if ( $existing > 0 && 'product' === get_post_type( $existing ) ) {
		return $existing;
	}

	if ( ! class_exists( '\WC_Product_Simple' ) ) {
		return new \WP_Error( 'no_woocommerce', __( 'WooCommerce is not available.', 'producerkit' ) );
	}

	$product = new \WC_Product_Simple();
	$product->set_name( commission_title( $commission ) );
	$product->set_regular_price( number_format( (float) $price, 2, '.', '' ) );
	// Hidden from the catalogue AND unreachable directly. catalog_visibility
	// alone leaves the post published, so /?p=<id> served the customer's name
	// and their verbatim commission description to anyone who guessed the id.
	$product->set_catalog_visibility( 'hidden' );
	$product->set_status( 'private' );
	$product->set_sold_individually( true );
	$product->set_virtual( false );
	$product->set_stock_status( 'instock' );
	// The order's own line says so too. This is for a line the maker adds by
	// hand, which WooCommerce taxes the way the product says.
	$product->set_tax_status( Commissions\charges_tax( $commission ) ? 'taxable' : 'none' );
	// Deliberately not the customer's description: it is their words about a
	// private commission, and a product post is the wrong place to keep them.
	// The admin queue is where the maker reads the request.
	$product->set_description(
		sprintf(
			/* translators: 1: this trade's word for a commission, 2: request id. */
			__( '%1$s #%2$d — agreed at the quoted price.', 'producerkit' ),
			\ProducerKit\Commissions\Vocabulary\singular(),
			$commission_id
		)
	);

	$product_id = (int) $product->save();
	if ( $product_id < 1 ) {
		return new \WP_Error( 'db_error', __( 'Could not create the product.', 'producerkit' ) );
	}

	if ( ! Settlement\attach_product( $commission_id, $product_id, $existing ) ) {
		$product->delete( true );
		$product_id = (int) ( Commissions\get( $commission_id )['wc_product_id'] ?? 0 );

		return $product_id > 0 && 'product' === get_post_type( $product_id )
			? $product_id
			: new \WP_Error( 'db_error', __( 'Could not create the product.', 'producerkit' ) );
	}

	update_post_meta( $product_id, REQUEST_META, 'commission:' . $commission_id );

	return $product_id;
}

/**
 * What a commission is called in the shop, such as "Commission for Dana Rivers".
 */
function commission_title( array $commission ): string {
	return sprintf(
		/* translators: 1: this trade's word for a commission, 2: customer name. */
		__( '%1$s for %2$s', 'producerkit' ),
		\ProducerKit\Commissions\Vocabulary\singular(),
		(string) $commission['name']
	);
}

/**
 * Read a price string that is safe to charge, or null if it is not.
 *
 * Deliberately NOT parse_price(). That makes its best guess, which is right
 * for describing a price and for sorting by it, and wrong for money: it reads
 * "$40–$95" as 40.00, and "2 for $5" as 5.00 for one.
 *
 * The rule here is that the string must contain **exactly one** number. That
 * is what separates the two shapes: in "$6.50/loaf" the number is the price
 * and the rest is a unit, while in "2 for $5" the first number is a quantity
 * and reading it as a price is a mischarge. A second number means the string
 * says something about quantity that this cannot safely interpret, so it
 * refuses and the operator is told which product to fix.
 *
 * Free text cannot be made completely safe, so the rule errs toward refusing:
 * anything it cannot read as one price plus a unit stops the checkout with the
 * product named, which is a problem the operator can see and fix.
 *
 * @param string $display Free-text price as entered.
 * @return float|null Amount, or null when the string cannot be charged.
 */
function chargeable_price( string $display ): ?float {
	$trimmed = trim( $display );
	if ( '' === $trimmed ) {
		return null;
	}

	// Thousands separators first, so 1,200.00 is one number and not two.
	$normalised = preg_replace( '/(?<=\d),(?=\d{3}\b)/', '', $trimmed );

	// Exactly one number, or the string is saying something extra.
	if ( 1 !== preg_match_all( '/\d+(?:\.\d+)?/', $normalised, $matches ) ) {
		return null;
	}

	$number = $matches[0][0];

	// A leading minus would otherwise be swallowed as punctuation and the
	// amount cast to a positive — the same trap as absint() turning -5 into 5,
	// except here it would charge for a credit.
	if ( preg_match( '/-\s*' . preg_quote( $number, '/' ) . '/', $normalised ) ) {
		return null;
	}

	// Reject more precision than money has; "4.005" is not a price.
	if ( str_contains( $number, '.' ) && strlen( explode( '.', $number )[1] ) > 2 ) {
		return null;
	}

	// Whatever surrounds it must be a currency mark or a unit, never digits
	// dressed up as words.
	$remainder = trim( str_replace( $number, '', $normalised ) );
	if ( '' !== $remainder && ! preg_match( '~^\p{Sc}?[\p{L}\s/\-.]*$~u', $remainder ) ) {
		return null;
	}

	$amount = (float) $number;

	return $amount > 0 ? $amount : null;
}

/**
 * Total a pre-order from its line items.
 *
 * Any line to be charged for that is not unambiguously priced refuses the
 * whole checkout and names the product, which turns a silent mischarge into a
 * visible problem the operator can fix.
 *
 * A line that is only reserved is another matter. Nothing is charged for it,
 * so tomatoes at "market price" are no reason to stop taking a deposit on the
 * bees in the same order. It is named in `unpriced` and left out of the sums.
 *
 * @param array $order Public-safe pre-order data.
 * @return array{lines: array<int, array{product_id: int, qty: int, title: string, price: float}>, total: float, due_now: float, balance: float, unpriced: string[]}|\WP_Error
 */
function price_preorder( array $order ): array|\WP_Error {
	$lines    = [];
	$unpriced = [];
	$total    = 0.0;
	$due_now  = 0.0;
	$balance  = 0.0;

	foreach ( (array) ( $order['items'] ?? [] ) as $item ) {
		// An amount is only there when it came from the shop as a number.
		$parsed = isset( $item['amount'] ) && (float) $item['amount'] > 0
			? (float) $item['amount']
			: chargeable_price( (string) ( $item['price'] ?? '' ) );

		$product_id = (int) ( $item['product_id'] ?? 0 );
		$policy     = Deposits\for_product( $product_id );

		if ( null === $parsed && ! Deposits\asks_now( $policy ) ) {
			$unpriced[] = (string) ( $item['title'] ?? '' );
			continue;
		}

		if ( null === $parsed ) {
			return new \WP_Error(
				'unpriceable',
				sprintf(
					/* translators: %s: product name. */
					__( '“%s” does not have one clear price, so it could not be paid for online. Give it a price like “4.00”.', 'producerkit' ),
					(string) ( $item['title'] ?? '' )
				)
			);
		}

		$qty        = max( 1, (int) ( $item['qty'] ?? 1 ) );
		$each       = (float) $parsed;
		$line_total = round( $each * $qty, 2 );

		// Fixed deposits are quoted per item, so they scale with quantity
		// before the split; percentages are proportional either way.
		if ( Deposits\MODE_DEPOSIT === $policy['mode'] && 'fixed' === $policy['kind'] ) {
			$policy['value'] = round( $policy['value'] * $qty, 2 );
		}

		$split = Deposits\split_line( $line_total, $policy );

		$total   += $line_total;
		$due_now += $split['due_now'];
		$balance += $split['balance'];
		$lines[]  = [
			'product_id' => $product_id,
			'qty'        => $qty,
			'title'      => (string) ( $item['title'] ?? '' ),
			'price'      => $each,
			'line_total' => $line_total,
			'due_now'    => $split['due_now'],
			'balance'    => $split['balance'],
			'mode'       => $split['mode'],
		];
	}

	if ( ! $lines && ! $unpriced ) {
		return new \WP_Error( 'empty_order', __( 'That order has no items to charge for.', 'producerkit' ) );
	}

	return [
		'lines'    => $lines,
		'total'    => round( $total, 2 ),
		'due_now'  => round( $due_now, 2 ),
		'balance'  => round( $balance, 2 ),
		'unpriced' => $unpriced,
	];
}

/**
 * What one charged line is called on the customer's order.
 *
 * A deposit line has to say so on the receipt and in the payment confirmation,
 * because the amount on its own looks like an underpayment — someone glancing
 * at "$100.00" against a $400 order will reasonably think something is wrong.
 */
function line_name( array $line, float $due_now, float $full ): string {
	$title = (string) ( $line['title'] ?? '' );

	if ( abs( $due_now - $full ) < 0.005 ) {
		return $title;
	}

	return sprintf(
		/* translators: 1: product name, 2: full line amount. */
		__( 'Deposit — %1$s (of %2$s)', 'producerkit' ),
		$title,
		\ProducerKit\Core\Deposits\money( $full )
	);
}

/**
 * An order line for an amount this plugin worked out itself.
 *
 * WooCommerce prices a line from its product, which a deposit does not match
 * and a typed price does not have.
 *
 * WooCommerce adds tax to whatever a line holds. Where a shop shows its prices
 * with the tax in, the customer has been shown an amount that includes it, so
 * it comes out here and WooCommerce puts it back. Leaving it in would charge a
 * British customer VAT twice.
 *
 * @param float            $shown     The amount as the customer was told it.
 * @param \WC_Product|null $product   The shop's product, where there is one. Naming
 *                                    it on the line is what takes it out of stock.
 * @param string|null      $tax_class How it is taxed, or null to go by the product.
 */
function order_line( string $name, int $qty, float $shown, ?\WC_Product $product = null, ?string $tax_class = null ): \WC_Order_Item_Product {
	$item = new \WC_Order_Item_Product();

	if ( $product ) {
		$item->set_product( $product );
	}

	$tax_class ??= $product ? tax_class( $product ) : '';

	$item->set_name( $name );
	$item->set_quantity( $qty );
	$item->set_tax_class( $tax_class );

	$charge = $shown;
	if ( UNTAXED !== $tax_class && wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_shop' ) ) {
		$charge -= array_sum( \WC_Tax::calc_tax( $shown, \WC_Tax::get_base_tax_rates( $tax_class ), true ) );
	}

	$item->set_subtotal( (string) $charge );
	$item->set_total( (string) $charge );

	return $item;
}

/** WooCommerce's own mark for an order line that no tax applies to. */
const UNTAXED = '0';

function tax_class( \WC_Product $product ): string {
	return $product->is_taxable() ? (string) $product->get_tax_class() : UNTAXED;
}

/**
 * Raise a pending WooCommerce order for a request and hand back its pay URL.
 *
 * Asked twice, it hands back the same link. See balance_checkout().
 *
 * A draft order rather than a cart redirect: the customer may be opening the
 * link from an email days later, on a different device, where a cart built in
 * their old session no longer exists.
 *
 * @param string                                                           $type  'commission' or 'preorder'.
 * @param int                                                              $id    Request id.
 * @param array{name: string, email: string, lines: array<int, array>}     $args  Customer and line data.
 * @return array{order_id: int, pay_url: string}|\WP_Error
 */
function create_order( string $type, int $id, array $args ): array|\WP_Error {
	if ( ! function_exists( 'wc_create_order' ) ) {
		return new \WP_Error( 'no_woocommerce', __( 'WooCommerce is not available.', 'producerkit' ) );
	}

	$replaces = Settlement\get_split( $type, $id )['order_id'] ?? 0;
	$answer   = answer( standing( $type, $id )['now'] ?? null );
	if ( null !== $answer ) {
		return $answer;
	}

	$order = wc_create_order( [ 'created_via' => 'producerkit' ] );
	if ( is_wp_error( $order ) ) {
		return $order;
	}

	$charged = 0;

	foreach ( $args['lines'] as $line ) {
		$qty = max( 1, (int) ( $line['qty'] ?? 1 ) );

		// A line priced but not charged up front — reserve-only — belongs on
		// the pre-order record and not on this order. Charging zero for it
		// would put a $0.00 row on the customer's receipt for something they
		// still owe for in full.
		$full    = round( (float) ( $line['line_total'] ?? (float) $line['price'] * $qty ), 2 );
		$due_now = round( (float) ( $line['due_now'] ?? $full ), 2 );

		if ( $due_now <= 0 ) {
			continue;
		}

		++$charged;

		$product = isset( $line['wc_product_id'] ) ? wc_get_product( (int) $line['wc_product_id'] ) : null;

		// add_product() prices the line from the product, which is right only
		// when the whole thing is being charged at the shop's own price. A
		// deposit, or a price agreed with the customer, has to state its own
		// total, so it takes the explicit path below.
		if ( $product && empty( $line['agreed'] ) && abs( $due_now - $full ) < 0.005 ) {
			$order->add_product( $product, $qty );
			continue;
		}

		$order->add_item( order_line( line_name( $line, $due_now, $full ), $qty, $due_now, $product ?: null, $line['tax_class'] ?? null ) );
	}

	if ( 0 === $charged ) {
		$order->delete( true );

		return new \WP_Error(
			'nothing_due',
			__( 'Nothing on this order is payable up front, so no payment is needed.', 'producerkit' )
		);
	}

	bill_to( $order, $args );

	$order->update_meta_data( REQUEST_META, $type . ':' . $id );
	if ( ! empty( $args['balance_lines'] ) ) {
		$order->update_meta_data( BALANCE_META, $args['balance_lines'] );
	}
	$order->calculate_totals();
	$order->set_status( 'pending', __( 'Awaiting payment for a ProducerKit request.', 'producerkit' ) );
	$order->save();

	if ( ! Settlement\attach_order( $type, $id, (int) $order->get_id(), $replaces ) ) {
		$order->delete( true );

		return answer( standing( $type, $id )['now'] ?? null ) ?? not_linked();
	}

	return link_to( $order );
}

/** @return array{order_id: int, pay_url: string} */
function link_to( \WC_Order $order ): array {
	return [
		'order_id' => (int) $order->get_id(),
		'pay_url'  => (string) $order->get_checkout_payment_url(),
	];
}

/**
 * What to say when half a payment needs no new order: the link it has, or that
 * it is paid. Null when it does need one.
 *
 * @param ?array $half From standing().
 * @return array{order_id: int, pay_url: string}|\WP_Error|null
 */
function answer( ?array $half ): array|\WP_Error|null {
	if ( null === $half ) {
		return null;
	}

	if ( DUE !== $half['status'] ) {
		return new \WP_Error( 'already_paid', __( 'This has already been paid, or the payment is on its way.', 'producerkit' ) );
	}

	return $half['order'] ? link_to( $half['order'] ) : null;
}

/** Why an order that was just made has been thrown away again. */
function not_linked(): \WP_Error {
	return new \WP_Error( 'not_linked', __( 'Could not save the payment link. Please reload and try again.', 'producerkit' ) );
}

/**
 * Put the customer's name and email on an order, as far as they are known.
 *
 * @param array{name?: string, email?: string} $customer
 */
function bill_to( \WC_Order $order, array $customer ): void {
	if ( ! empty( $customer['email'] ) ) {
		$order->set_billing_email( (string) $customer['email'] );
	}
	if ( ! empty( $customer['name'] ) ) {
		$parts = explode( ' ', trim( (string) $customer['name'] ), 2 );
		$order->set_billing_first_name( $parts[0] );
		$order->set_billing_last_name( $parts[1] ?? '' );
	}
}

/**
 * The whole flow for an accepted commission: product, order, pay link.
 *
 * For what its quote asks for up front. part_checkout() does the rest.
 *
 * @return array{order_id: int, pay_url: string}|\WP_Error
 */
function checkout_for_commission( int $commission_id ): array|\WP_Error {
	$commission = Commissions\get( $commission_id );
	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ) );
	}

	$product_id = product_for_commission( $commission_id );
	if ( is_wp_error( $product_id ) ) {
		return $product_id;
	}

	return create_order(
		'commission',
		$commission_id,
		[
			'name'       => (string) $commission['name'],
			'email'      => (string) $commission['email'],
			'lines'      => [
				[
					'wc_product_id' => $product_id,
					'qty'           => 1,
					'title'         => commission_title( $commission ),
					'price'         => (float) $commission['quoted_price'],
					'due_now'       => \ProducerKit\Commissions\Payments\split_price( $commission )['now'],
					'agreed'        => true,
					'tax_class'     => quoted_tax_class( $commission ),
				],
			],
		]
	);
}

/** How a quote is taxed: not at all when it says so, or else as its product is. */
function quoted_tax_class( array $commission ): ?string {
	return Commissions\charges_tax( $commission ) ? null : UNTAXED;
}

/**
 * Whether WooCommerce has a way to take a payment online.
 *
 * Cash on delivery does not count. WooCommerce marks an order placed with it
 * as paid straight away, which for a deposit would be recording money that
 * nobody has seen.
 */
function can_take_payment(): bool {
	if ( ! function_exists( 'WC' ) ) {
		return false;
	}

	foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
		if ( 'cod' !== $gateway->id && 'yes' === $gateway->enabled ) {
			return true;
		}
	}

	return false;
}

/** Why nobody was asked to pay, in a shop where nobody could have. */
function no_payment_method(): \WP_Error {
	return new \WP_Error( 'no_payment_method', __( 'WooCommerce has no online payment method switched on.', 'producerkit' ) );
}

/**
 * The shop's own product for a pre-order line, when it can supply the line.
 *
 * With it on the order, paying takes the item out of the shop's stock, so the
 * last print cannot be sold twice. A shop that has run out is left out of it,
 * because WooCommerce would refuse the payment, and the producer may have more
 * on the table than the shop knows about.
 */
function shop_product( int $product_id, int $qty ): ?\WC_Product {
	$product = \ProducerKit\WooCommerce\ShopLink\product_for( $product_id );

	return $product && $product->is_purchasable() && $product->is_in_stock() && $product->has_enough_stock( $qty )
		? $product
		: null;
}

/**
 * Raise a payment for a pre-order and hand back the pay URL.
 *
 * Returns null, not an error, when the order is reserve-only. That is the
 * ordinary case and the overwhelmingly common one: no product on the order
 * asks for money up front, so there is nothing to pay and the caller should
 * carry on rather than show a failure.
 *
 * @param array $order Public-safe pre-order data.
 * @return array{order_id: int, pay_url: string, due_now: float, balance: float}|null|\WP_Error
 */
function checkout_for_preorder( array $order ): array|null|\WP_Error {
	$id = (int) ( $order['id'] ?? 0 );
	if ( $id < 1 ) {
		return new \WP_Error( 'bad_request', __( 'That pre-order does not exist.', 'producerkit' ) );
	}

	$priced = price_preorder( $order );
	if ( is_wp_error( $priced ) ) {
		return $priced;
	}

	if ( $priced['due_now'] <= 0 ) {
		return null;
	}

	$balance_lines = [];
	foreach ( $priced['lines'] as &$line ) {
		$product = shop_product( $line['product_id'], $line['qty'] );
		if ( $product ) {
			$line['wc_product_id'] = $product->get_id();
		}

		if ( $line['balance'] > 0 ) {
			// Tax follows the product, so ask the shop's product even when it
			// cannot supply the line.
			$taxed_as        = \ProducerKit\WooCommerce\ShopLink\product_for( $line['product_id'] );
			$balance_lines[] = [
				'title'     => $line['title'],
				'qty'       => $line['qty'],
				'amount'    => $line['balance'],
				'full'      => $line['line_total'],
				'tax_class' => $taxed_as ? tax_class( $taxed_as ) : '',
			];
		}
	}
	unset( $line );

	$result = create_order(
		'preorder',
		$id,
		[
			'name'          => (string) ( $order['name'] ?? '' ),
			'email'         => (string) ( $order['email'] ?? '' ),
			'lines'         => $priced['lines'],
			'balance_lines' => $balance_lines,
		]
	);

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	Settlement\record_split( 'preorder', $id, $priced['due_now'], $priced['balance'] );

	return $result + [
		'due_now' => $priced['due_now'],
		'balance' => $priced['balance'],
	];
}

/* ───────────────────────────────────────────────
 * Where a request stands
 * ─────────────────────────────────────────────── */

/**
 * Every part of a request's payment, worked out from its row and its orders.
 *
 * Each is null, or its status, the amount as the customer was told it, the
 * WooCommerce order if there is one, and whether it was paid in person. Those
 * in between are in `stages`, and have a name too.
 *
 * An unpaid order that somebody cancelled or deleted in WooCommerce leaves
 * nothing to pay online, but the money is still owed. For a pre-order it moves
 * to `later`, to be settled at pickup. For a commission it stays where it is
 * until there is a new link, unless the piece is finished: nothing is "up
 * front" or "in between" any more by then, so it joins the rest.
 *
 * @return array{now: ?array, stages: array<string, array>, later: ?array, problem: string}|null Null when nothing was ever asked for.
 */
function standing( string $type, int $id ): ?array {
	$row = Settlement\get_split( $type, $id );

	if ( null === $row || ( $row['deposit_due'] <= 0 && $row['balance_due'] <= 0 && ! $row['stages'] && '' === $row['problem'] ) ) {
		return null;
	}

	$now    = half( $row['deposit_due'], $row['order_id'], $row['settled_at'], Settlement\DIRECT === $row['settlement'] );
	$stages = [];
	$owing  = $row['balance_due'];

	foreach ( $row['stages'] as $which => $stage ) {
		$stages[ $which ] = half( $stage['amount'], $stage['order'], $stage['settled_at'], Settlement\DIRECT === $stage['method'] ) + [ 'name' => $stage['name'] ];
	}

	if ( 'preorder' === $type || 'complete' === $row['status'] ) {
		$joins  = static fn ( ?array $part ): bool => $part && DUE === $part['status'] && ! $part['order'];
		$owing += array_sum( array_column( array_filter( [ $now, ...array_values( $stages ) ], $joins ), 'amount' ) );
		$now    = $joins( $now ) ? null : $now;
		$stages = array_filter( $stages, static fn ( array $stage ): bool => ! $joins( $stage ) );
	}

	return [
		'now'     => $now,
		'stages'  => $stages,
		'later'   => half( round( $owing, 2 ), $row['balance_order_id'], $row['balance_settled_at'], Settlement\DIRECT === $row['balance_method'] ),
		'problem' => $row['problem'],
	];
}

/** An order by its ID, or null when there is none or it was deleted. */
function find_order( int $order_id ): ?\WC_Order {
	$order = $order_id > 0 ? wc_get_order( $order_id ) : null;

	return $order instanceof \WC_Order ? $order : null;
}

/**
 * @return array{status: string, amount: float, order: ?\WC_Order, in_person: bool}|null
 */
function half( float $amount, int $order_id, ?string $settled_at, bool $in_person ): ?array {
	if ( $amount <= 0 ) {
		return null;
	}

	$order = find_order( $order_id );

	if ( null !== $settled_at ) {
		$reversed = ! $in_person && $order && $order->has_status( [ 'refunded', 'cancelled' ] );

		return [
			'status'    => $reversed ? REVERSED : PAID,
			'amount'    => $amount,
			'order'     => $in_person ? null : $order,
			'in_person' => $in_person,
		];
	}

	return [
		'status'    => $order && $order->has_status( 'on-hold' ) ? WAITING : DUE,
		'amount'    => $amount,
		// Only an order that can still be paid counts as one.
		'order'     => $order && ( $order->needs_payment() || $order->has_status( 'on-hold' ) ) ? $order : null,
		'in_person' => false,
	];
}

/**
 * The link for paying a request's balance. See part_checkout().
 *
 * @param array{name?: string, email?: string} $customer
 * @return array{order_id: int, pay_url: string}|\WP_Error
 */
function balance_checkout( string $type, int $id, array $customer = [] ): array|\WP_Error {
	return part_checkout( $type, $id, 'later', $customer );
}

/**
 * The link for paying any part but the first, raising an order for it if needed.
 *
 * For a pre-order this is the producer's choice, made per order rather than
 * baked into the product: some customers are standing at the table with a card,
 * some want a link the night before. take_in_person() is the other half of the
 * same decision. For a commission, finishing the piece asks for the rest, and
 * the maker asks for a payment in between when it is time.
 *
 * Asked twice, it hands back the same link, because two live links for one
 * payment is how a customer pays twice. That holds for two people asking at
 * once: both may make an order, but only the first to be attached is kept.
 *
 * @param string                               $which    'later', or one such as 'stage-1'.
 * @param array{name?: string, email?: string} $customer
 * @return array{order_id: int, pay_url: string}|\WP_Error
 */
function part_checkout( string $type, int $id, string $which, array $customer = [] ): array|\WP_Error {
	// Read first, so that an order attached after this is one it cannot replace.
	$replaces = Settlement\order_id_for( Settlement\get_split( $type, $id ), $which );
	$standing = standing( $type, $id );
	$part     = PaymentParts\parts( $standing )[ $which ] ?? null;

	if ( null === $part ) {
		return new \WP_Error( 'nothing_due', __( 'There is no balance outstanding on this.', 'producerkit' ) );
	}

	$answer = answer( $part );
	if ( null !== $answer ) {
		return $answer;
	}

	if ( ! function_exists( 'wc_create_order' ) ) {
		return new \WP_Error( 'no_woocommerce', __( 'WooCommerce is not available.', 'producerkit' ) );
	}

	if ( ! can_take_payment() ) {
		return no_payment_method();
	}

	$items = 'commission' === $type ? commission_lines( $id, $part ) : balance_lines( $standing, $part['amount'] );
	if ( is_wp_error( $items ) ) {
		return $items;
	}

	$order = wc_create_order( [ 'created_via' => 'producerkit' ] );
	if ( is_wp_error( $order ) ) {
		return $order;
	}

	foreach ( $items as $item ) {
		$order->add_item( $item );
	}

	bill_to( $order, $customer );

	$order->update_meta_data( REQUEST_META, $type . ':' . $id . ':' . ( 'later' === $which ? 'balance' : $which ) );
	$order->calculate_totals();
	$order->set_status(
		'pending',
		'later' === $which
			? __( 'Awaiting the balance on a ProducerKit request.', 'producerkit' )
			: __( 'Awaiting payment for a ProducerKit request.', 'producerkit' )
	);
	$order->save();

	$attached = 'later' === $which
		? Settlement\attach_balance_order( $type, $id, (int) $order->get_id(), $replaces )
		: Settlement\attach_stage_order( $type, $id, $which, (int) $order->get_id(), $replaces );

	if ( ! $attached ) {
		$order->delete( true );

		return answer( PaymentParts\parts( standing( $type, $id ) )[ $which ] ?? null ) ?? not_linked();
	}

	return link_to( $order );
}

/**
 * What to put on a balance order: a line for each product still owed on.
 *
 * The deposit order remembers them, because a deposit setting may have been
 * changed since. When they do not add up to what is owed, as when an unpaid
 * deposit has joined the balance, one line says the whole amount instead.
 *
 * None of them names the shop's product. The deposit already took it out of
 * stock, and a second line would take it out again.
 *
 * @return \WC_Order_Item_Product[]
 */
function balance_lines( array $standing, float $amount ): array {
	$deposit = $standing['now']['order'] ?? null;
	$saved   = $deposit ? $deposit->get_meta( BALANCE_META ) : [];
	$saved   = is_array( $saved ) ? $saved : [];

	if ( abs( array_sum( array_column( $saved, 'amount' ) ) - $amount ) >= 0.005 ) {
		return [ order_line( __( 'Balance due at pickup', 'producerkit' ), 1, $amount ) ];
	}

	return array_map(
		static fn ( array $line ): \WC_Order_Item_Product => order_line(
			balance_name( (string) $line['title'], (float) $line['amount'], (float) $line['full'] ),
			(int) $line['qty'],
			(float) $line['amount'],
			null,
			(string) $line['tax_class']
		),
		$saved
	);
}

/**
 * What a line on a balance order is called. The counterpart of line_name().
 */
function balance_name( string $title, float $amount, float $full ): string {
	return abs( $amount - $full ) < 0.005
		? $title
		: sprintf(
			/* translators: 1: product name, 2: full line amount. */
			__( 'Balance — %1$s (of %2$s)', 'producerkit' ),
			$title,
			Deposits\money( $full )
		);
}

/**
 * What to put on a commission's later orders: one line for the piece.
 *
 * It names the hidden product, unlike a pre-order's. That product has no stock
 * to take twice, and it is something still to be sent, so WooCommerce leaves
 * the paid order for the maker to finish instead of finishing it itself and
 * telling the customer their piece is on its way.
 *
 * @param array $part From standing(). One in between is called by its name.
 * @return \WC_Order_Item_Product[]|\WP_Error
 */
function commission_lines( int $commission_id, array $part ): array|\WP_Error {
	$product_id = product_for_commission( $commission_id );
	if ( is_wp_error( $product_id ) ) {
		return $product_id;
	}

	$commission = (array) Commissions\get( $commission_id );
	$title      = commission_title( $commission );
	$full       = (float) $commission['quoted_price'];
	$name       = isset( $part['name'] )
		? sprintf(
			/* translators: 1: when a payment is due, such as "When the design is approved", 2: what it is for, 3: the full price. */
			__( '%1$s — %2$s (of %3$s)', 'producerkit' ),
			$part['name'],
			$title,
			Deposits\money( $full )
		)
		: balance_name( $title, $part['amount'], $full );

	return [ order_line( $name, 1, $part['amount'], wc_get_product( $product_id ) ?: null, quoted_tax_class( $commission ) ) ];
}

/**
 * Record that the producer took what was owed in person.
 *
 * The other half of the per-request choice. No WooCommerce order is raised,
 * which is deliberate: money handed over at a pickup table is not a thing
 * WooCommerce witnessed, and inventing an order to represent it would make the
 * store's takings wrong.
 *
 * Any payment link already sent is switched off, or the customer could pay
 * for the same thing again.
 *
 * @param string $which 'now', 'later' or one such as 'stage-1', so a screen
 *                      left open cannot settle something other than what it
 *                      was showing.
 */
function take_in_person( string $type, int $id, string $which ): bool|\WP_Error {
	$half = PaymentParts\parts( standing( $type, $id ) )[ $which ] ?? null;

	if ( null === $half ) {
		return new \WP_Error( 'nothing_due', __( 'There is nothing outstanding on this.', 'producerkit' ) );
	}

	if ( ! in_array( $half['status'], [ DUE, WAITING ], true ) ) {
		return new \WP_Error( 'already_paid', __( 'That has already been paid.', 'producerkit' ) );
	}

	$recorded = match ( $which ) {
		'now'   => Settlement\mark_settled( $type, $id, Settlement\DIRECT ),
		'later' => Settlement\mark_balance_settled( $type, $id, Settlement\DIRECT ),
		default => Settlement\mark_stage_settled( $type, $id, $which, Settlement\DIRECT ),
	};

	if ( ! $recorded ) {
		return new \WP_Error( 'not_recorded', __( 'Could not record that payment. Please reload and try again.', 'producerkit' ) );
	}

	// Looked up again, because a link may have been made since. None can be
	// from here on.
	$order = find_order( Settlement\order_id_for( Settlement\get_split( $type, $id ), $which ) );

	if ( $order ) {
		withdraw( $order, __( 'Paid in person instead.', 'producerkit' ) );
	}

	// The same events as a paid order, by a different route.
	if ( 'now' === $which ) {
		do_action( 'pkit_request_settled', $type, $id, 0 );
	} elseif ( 'later' === $which ) {
		do_action( 'pkit_request_balance_settled', $type, $id, 0 );
	} else {
		do_action( 'pkit_request_stage_settled', $type, $id, 0, $which );
	}

	return true;
}

/**
 * Switch off every payment link for a request that is not going ahead.
 *
 * Nothing already paid is touched. Whether to give it back is the owner's
 * decision, and WooCommerce is where they would do it.
 */
function withdraw_unpaid( string $type, int $id, string $why ): void {
	foreach ( PaymentParts\parts( standing( $type, $id ) ) as $part ) {
		if ( $part['order'] ) {
			withdraw( $part['order'], $why );
		}
	}
}

/**
 * Stop an order from being paid, if it has not been already.
 *
 * Marked, because to WooCommerce this is a sale that fell through, and it
 * would write to say so. That is the wrong thing to hear for a producer who
 * has just been handed the cash, and worse for the customer who paid it.
 */
function withdraw( \WC_Order $order, string $why ): void {
	if ( $order->needs_payment() || $order->has_status( 'on-hold' ) ) {
		$order->update_meta_data( WITHDRAWN_META, 'yes' );
		$order->update_status( 'cancelled', $why );
	}
}
