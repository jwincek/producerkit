<?php
/**
 * Asking for money, and noticing that it arrived.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use Automattic\WooCommerce\Utilities\OrderUtil;
use ProducerKit\Commissions\Store;
use ProducerKit\PreOrder\Orders;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Settlement;

final class PaymentsTest extends StoreTestCase {

	/** Or this suite would pass twice over the same storage. */
	public function test_orders_are_kept_where_this_run_says(): void {
		$this->assertSame( 'posts' !== getenv( 'PKIT_ORDERS' ), OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	/* ── A commission ─────────────────────────────────────────── */

	public function test_a_commission_is_paid_in_two_parts(): void {
		$id      = $this->commission();
		$deposit = $this->order_for( 'commission', $id, 'now' );

		$this->assertSame( '92.50', $deposit->get_total() );
		$this->assertTrue( $deposit->needs_payment() );
		$this->assertSame( 'dana@example.com', $deposit->get_billing_email() );
		$this->assertStringContainsString( $deposit->get_order_key(), $deposit->get_checkout_payment_url() );

		$deposit->payment_complete();
		$this->assertSame( 'processing', $this->order_for( 'commission', $id, 'now' )->get_status() );
		$this->assertSame( 'in_progress', Store\get( $id )['status'] );

		Store\set_status( $id, 'complete' );
		$balance = $this->order_for( 'commission', $id, 'later' );
		$this->assertSame( '92.50', $balance->get_total() );
		$this->assertSame( [ $balance->get_id() ], $this->payable( 'commission', $id ) );

		$balance->payment_complete();
		$this->assertNotNull( Settlement\get_split( 'commission', $id )['balance_settled_at'] );
		$this->assertSame( 'completed', $this->order_for( 'commission', $id, 'now' )->get_status(), 'One order to finish, not two.' );
		$this->assertSame( 'processing', $this->order_for( 'commission', $id, 'later' )->get_status() );
	}

	public function test_a_commission_is_paid_in_stages(): void {
		$id = $this->commission( 1000.0, 50.0, true, [ 'When the design is approved' => 25.0 ] );
		$this->order_for( 'commission', $id, 'now' )->payment_complete();
		$this->assertSame( [], $this->payable( 'commission', $id ), 'Nobody has asked for the next one.' );

		$this->assertIsArray( Checkout\part_checkout( 'commission', $id, 'stage-1' ) );
		$stage = $this->order_for( 'commission', $id, 'stage-1' );
		$items = $stage->get_items();
		$this->assertSame( '250.00', $stage->get_total() );
		$this->assertStringStartsWith( 'When the design is approved — ', reset( $items )->get_name() );
		$this->assertSame( (int) Store\get( $id )['wc_product_id'], reset( $items )->get_product_id() );
		$this->assertSame( [ $stage->get_id() ], $this->payable( 'commission', $id ) );

		$stage->payment_complete();
		$this->assertNotNull( Settlement\get_split( 'commission', $id )['stages']['stage-1']['settled_at'] );

		Store\set_status( $id, 'complete' );
		$last = $this->order_for( 'commission', $id, 'later' );
		$this->assertSame( '250.00', $last->get_total() );
		$this->assertSame( [ $last->get_id() ], $this->payable( 'commission', $id ) );

		$last->payment_complete();
		$statuses = array_map( fn ( string $which ): string => $this->order_for( 'commission', $id, $which )->get_status(), [ 'now', 'stage-1', 'later' ] );
		$this->assertSame( [ 'completed', 'completed', 'processing' ], $statuses, 'One order to finish, not three.' );
		$this->assertCount( 3, $this->orders_for( 'commission', $id ) );
	}

	public function test_finishing_early_asks_once_for_every_part_still_owed(): void {
		$id = $this->commission( 1000.0, 50.0, true, [ 'When the design is approved' => 25.0 ] );
		$this->order_for( 'commission', $id, 'now' )->payment_complete();
		Checkout\part_checkout( 'commission', $id, 'stage-1' );
		Store\set_status( $id, 'complete' );

		$this->assertSame( 'cancelled', $this->order_for( 'commission', $id, 'stage-1' )->get_status() );
		$this->assertSame( '500.00', $this->order_for( 'commission', $id, 'later' )->get_total() );
		$this->assertCount( 1, $this->payable( 'commission', $id ) );
	}

	public function test_the_product_it_is_paid_through_is_private(): void {
		$id      = $this->commission();
		$product = wc_get_product( (int) Store\get( $id )['wc_product_id'] );

		$this->assertSame( 'private', $product->get_status() );
		$this->assertSame( 'hidden', $product->get_catalog_visibility() );
		$this->assertStringNotContainsString( 'heron', strtolower( $product->get_description() ), 'The customer\'s own words stay out of the shop.' );

		// Both halves name it, and neither makes another.
		$this->order_for( 'commission', $id, 'now' )->payment_complete();
		Store\set_status( $id, 'complete' );
		$items = $this->order_for( 'commission', $id, 'later' )->get_items();
		$this->assertSame( $product->get_id(), reset( $items )->get_product_id() );
	}

	public function test_finishing_before_the_deposit_is_paid_asks_once_for_it_all(): void {
		$id = $this->commission();
		Store\set_status( $id, 'in_progress' );
		Store\set_status( $id, 'complete' );

		$this->assertSame( 'cancelled', $this->order_for( 'commission', $id, 'now' )->get_status() );
		$this->assertSame( '185.00', $this->order_for( 'commission', $id, 'later' )->get_total() );
		$this->assertCount( 1, $this->payable( 'commission', $id ) );
	}

	public function test_cancelling_switches_the_link_off(): void {
		$id = $this->commission();
		Store\set_status( $id, 'cancelled' );

		$this->assertSame( [], $this->payable( 'commission', $id ) );
	}

	public function test_cash_switches_the_link_off(): void {
		$id = $this->commission();

		$this->assertTrue( Checkout\take_in_person( 'commission', $id, 'now' ) );
		$this->assertSame( [], $this->payable( 'commission', $id ) );
		$this->assertSame( 'in_progress', Store\get( $id )['status'] );
	}

	public function test_a_refund_is_noticed(): void {
		$id = $this->commission();
		$this->order_for( 'commission', $id, 'now' )->payment_complete();

		$order = $this->order_for( 'commission', $id, 'now' );
		wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => $order->get_total(),
			]
		);

		$this->assertSame( 'refunded', $this->order_for( 'commission', $id, 'now' )->get_status() );
		$this->assertSame( \ProducerKit\Core\PaymentParts\REVERSED, Checkout\standing( 'commission', $id )['now']['status'] );
	}

	/* ── A pre-order ──────────────────────────────────────────── */

	public function test_a_pre_order_is_paid_in_two_parts(): void {
		$order   = $this->pre_order( $this->bees(), 2 );
		$deposit = $this->order_for( 'preorder', $order['id'], 'now' );

		$this->assertSame( '100.00', $deposit->get_total() );
		$this->assertSame( 'pending', Orders\get_order( $order['id'] )['status'] );

		$deposit->payment_complete();
		$this->assertSame( 'confirmed', Orders\get_order( $order['id'] )['status'] );

		$link    = Checkout\balance_checkout( 'preorder', $order['id'] );
		$balance = $this->order_for( 'preorder', $order['id'], 'later' );
		$this->assertSame( $balance->get_id(), $link['order_id'] );
		$this->assertSame( $balance->get_checkout_payment_url(), $link['pay_url'] );
		$this->assertSame( '300.00', $balance->get_total() );

		$balance->payment_complete();
		$this->assertNotNull( Settlement\get_split( 'preorder', $order['id'] )['balance_settled_at'] );
	}

	/** The deposit takes them out of the shop's stock. The balance must not do it again. */
	public function test_a_shop_product_leaves_stock_once(): void {
		$shop  = $this->shop_product( '200', [ 5 ] );
		$order = $this->pre_order( $this->bees( $shop->get_id() ), 2 );

		$this->order_for( 'preorder', $order['id'], 'now' )->payment_complete();
		$this->assertSame( 3, wc_get_product( $shop->get_id() )->get_stock_quantity() );

		Checkout\balance_checkout( 'preorder', $order['id'] );
		$this->order_for( 'preorder', $order['id'], 'later' )->payment_complete();
		$this->assertSame( 3, wc_get_product( $shop->get_id() )->get_stock_quantity() );
	}

	/* ── Sales tax ────────────────────────────────────────────── */

	/**
	 * @dataProvider taxes
	 */
	public function test_two_payments_come_to_the_price( string $rate, bool $included, bool $taxed, float $total, float $tax ): void {
		$this->charge_tax( $rate, $included );

		$id = $this->commission( 33.33, 50.0, $taxed );
		$this->order_for( 'commission', $id, 'now' )->payment_complete();
		Store\set_status( $id, 'complete' );

		$orders = [ $this->order_for( 'commission', $id, 'now' ), $this->order_for( 'commission', $id, 'later' ) ];
		$this->assertEqualsWithDelta( $total, $orders[0]->get_total() + $orders[1]->get_total(), 0.001 );
		$this->assertEqualsWithDelta( $tax, $orders[0]->get_total_tax() + $orders[1]->get_total_tax(), 0.011 );
	}

	/**
	 * @dataProvider taxes
	 */
	public function test_four_payments_come_to_the_price( string $rate, bool $included, bool $taxed, float $total, float $tax ): void {
		$this->charge_tax( $rate, $included );

		$parts = [ 'now', 'stage-1', 'stage-2', 'later' ];
		$id    = $this->commission(
			33.33,
			25.0,
			$taxed,
			[
				'A' => 25.0,
				'B' => 25.0,
			]
		);
		foreach ( $parts as $which ) {
			if ( 'later' === $which ) {
				Store\set_status( $id, 'complete' );
			} elseif ( 'now' !== $which ) {
				Checkout\part_checkout( 'commission', $id, $which );
			}
			$this->order_for( 'commission', $id, $which )->payment_complete();
		}

		$orders = array_map( fn ( string $which ): WC_Order => $this->order_for( 'commission', $id, $which ), $parts );
		$sum    = static fn ( string $what ): float => array_sum( array_map( static fn ( WC_Order $order ): float => (float) $order->$what(), $orders ) );
		// Each order rounds its own tax, so four can be two cents off one.
		$this->assertEqualsWithDelta( $total, $sum( 'get_total' ), $included || ! $taxed ? 0.001 : 0.021 );
		$this->assertEqualsWithDelta( $tax, $sum( 'get_total_tax' ), 0.021 );
	}

	/** @return array<string, array{0: string, 1: bool, 2: bool, 3: float, 4: float}> */
	public function taxes(): array {
		return [
			'added on top'         => [ '9.25', false, true, 36.41, 3.08 ],
			'already in the price' => [ '20', true, true, 33.33, 5.56 ],
			'not on this quote'    => [ '9.25', false, false, 33.33, 0.0 ],
			'nor out of the price' => [ '20', true, false, 33.33, 0.0 ],
		];
	}

	public function test_recalculating_an_untaxed_order_adds_no_tax(): void {
		$this->charge_tax( '9.25' );

		$order = $this->order_for( 'commission', $this->commission( 100.0, 100.0, false ), 'now' );

		$this->assertSame( '100.00', $this->recalculate( $order )->get_total() );
	}

	/** Taking a line off the order and putting the product back is an ordinary way to correct one. */
	public function test_an_untaxed_commission_stays_untaxed_when_added_by_hand(): void {
		$this->charge_tax( '9.25' );

		$product = Checkout\product_for_commission( $this->commission( 100.0, 100.0, false ) );
		$order   = wc_create_order();
		$order->add_product( wc_get_product( $product ) );
		$order->calculate_totals();

		$this->assertSame( '100.00', $order->get_total() );
	}

	/** The balance names no product, so the line alone says it isn't taxed. */
	public function test_the_balance_on_an_untaxed_product_is_not_taxed(): void {
		$this->charge_tax( '9.25' );

		$shop = $this->shop_product( '200' );
		$shop->set_tax_status( 'none' );
		$shop->save();

		$order = $this->pre_order( $this->bees( $shop->get_id() ) );
		$this->order_for( 'preorder', $order['id'], 'now' )->payment_complete();
		Checkout\balance_checkout( 'preorder', $order['id'] );
		$balance = $this->order_for( 'preorder', $order['id'], 'later' );

		$this->assertSame( '150.00', $balance->get_total() );
		$this->assertSame( '150.00', $this->recalculate( $balance )->get_total() );
	}

	/** What the order screen's Recalculate button does: send every line back, then work the tax out again. */
	private function recalculate( WC_Order $order ): WC_Order {
		$posted = [];
		foreach ( $order->get_items() as $id => $item ) {
			$posted['order_item_id'][]             = $id;
			$posted['order_item_name'][ $id ]      = $item->get_name();
			$posted['order_item_qty'][ $id ]       = $item->get_quantity();
			$posted['order_item_tax_class'][ $id ] = $item->get_tax_class();
			$posted['line_total'][ $id ]           = $item->get_total();
			$posted['line_subtotal'][ $id ]        = $item->get_subtotal();
		}
		parse_str( http_build_query( $posted ), $posted );

		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		wc_save_order_items( $order->get_id(), $posted );

		$order = wc_get_order( $order->get_id() );
		$order->calculate_taxes();
		$order->calculate_totals( false );

		return $order;
	}
}
