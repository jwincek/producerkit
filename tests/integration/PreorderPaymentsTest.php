<?php
/**
 * Paying for a pre-order.
 *
 * For several versions a product could be set to take a deposit and nothing
 * was ever charged: the pricing, the order and the balance were each written
 * and tested on their own, and no code ran from one to the next. So these
 * start where a customer does, by placing a pre-order, and look at what
 * everybody involved is told.
 *
 * The orders are stand-ins. What a real store does with them, from the
 * payment page to the receipt, has to be checked in a browser.
 */

declare(strict_types=1);

use ProducerKit\PreOrder\Orders;
use ProducerKit\PreOrder\Payments;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\PreorderPayments;
use ProducerKit\WooCommerce\Settlement;
use ProducerKit\WooCommerce\ShopLink;

final class PreorderPaymentsTest extends WP_UnitTestCase {

	/** @var array<int, array> */
	private array $mail = [];

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		foreach ( [ 'settlement', 'checkout', 'order-sync', 'shop-link', 'preorder-payments' ] as $file ) {
			require_once dirname( __DIR__, 2 ) . "/modules/woocommerce/includes/{$file}.php";
		}

		foreach ( Settlement\tables() as $table ) {
			Settlement\add_columns( $table );
		}
	}

	public function set_up(): void {
		parent::set_up();

		// Hooks are put back after every test to how they were before any ran,
		// which was before the module's files were loaded.
		PreorderPayments\listen();
		add_filter( 'pkit_shop_listing', 'ProducerKit\\WooCommerce\\ShopLink\\listing', 10, 2 );
		add_action( 'woocommerce_order_status_processing', 'ProducerKit\\WooCommerce\\OrderSync\\on_paid' );
		add_action( 'woocommerce_order_status_completed', 'ProducerKit\\WooCommerce\\OrderSync\\on_paid' );
		add_action( 'woocommerce_order_status_cancelled', 'ProducerKit\\WooCommerce\\OrderSync\\on_cancelled' );
		add_action( 'woocommerce_order_status_refunded', 'ProducerKit\\WooCommerce\\OrderSync\\on_cancelled' );

		add_filter( 'pkit_preorder_rate_limit', static fn (): int => 100 );

		// An earlier test may have built the list of routes without these.
		$GLOBALS['wp_rest_server'] = null;

		WC_Order::$all = [];
		$this->mail    = [];
		add_filter(
			'wp_mail',
			function ( array $args ): array {
				$this->mail[] = $args;
				return $args;
			}
		);
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/* ── Placing one ──────────────────────────────────────────── */

	public function test_a_deposit_is_asked_for_as_soon_as_the_order_is_placed(): void {
		$order = $this->order( [ [ $this->bees(), 2 ] ] );
		$state = Payments\state( $order );

		$this->assertCount( 1, WC_Order::$all, 'A deposit that raises no order is a deposit nobody pays.' );
		$this->assertSame( '100', $this->only_shop_order()->get_total(), '$50 each, for two.' );
		$this->assertSame( 'Deposit — Nucleus Colony (of $400.00)', $this->only_shop_order()->items[0]->data['name'] );

		$this->assertSame( [ 'due', '$100.00' ], [ $state['now']['status'], $state['now']['amount'] ] );
		$this->assertSame( [ 'due', '$300.00' ], [ $state['later']['status'], $state['later']['amount'] ] );
		$this->assertStringContainsString( 'order-pay', Payments\pay_url( $state ) );
		$this->assertSame(
			[ 'Please pay $100.00 online to hold your order.', '$300.00 is due at pickup.' ],
			Payments\sentences( $order )
		);
	}

	public function test_full_payment_leaves_nothing_for_pickup(): void {
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$state = Payments\state( $order );

		$this->assertSame( '$40.00', $state['now']['amount'] );
		$this->assertNull( $state['later'] );
		$this->assertSame( [ 'Please pay $40.00 online to hold your order.' ], Payments\sentences( $order ) );

		$this->pay();
		$this->assertSame( [ 'You have paid $40.00.', 'Nothing is left to pay.' ], Payments\sentences( $order ) );
	}

	public function test_a_reservation_is_left_alone(): void {
		$order = $this->order( [ [ $this->product( '$9' ), 3 ] ] );

		$this->assertSame( [], WC_Order::$all );
		$this->assertNull( Payments\state( $order ) );
		$this->assertSame( [ 'Payment is at pickup.' ], Payments\sentences( $order ) );
	}

	public function test_something_at_market_price_does_not_stop_a_deposit_on_something_else(): void {
		$order = $this->order( [ [ $this->bees(), 1 ], [ $this->product( 'market price', [], 'Tomatoes' ), 4 ] ] );

		$this->assertSame( '50', $this->only_shop_order()->get_total() );
		$this->assertSame( [ 'Tomatoes' ], Payments\state( $order )['unpriced'] );
		$this->assertContains( 'You pay for Tomatoes at pickup, at the price on the day.', Payments\sentences( $order ) );

		$this->pay();
		$this->assertNotContains( 'Nothing is left to pay.', Payments\sentences( $order ) );
	}

	/* ── When it can't be asked for ───────────────────────────── */

	public function test_a_price_that_cannot_be_charged_is_the_producers_problem_not_the_customers(): void {
		$id    = $this->product( '2 for $5', [ 'payment_mode' => 'full' ], 'Sweetcorn' );
		$order = $this->order( [ [ $id, 1 ] ] );
		$state = Payments\state( $order );

		$this->assertSame( '', Payments\terms( $id ), 'The form must not promise a payment that never comes.' );
		$this->assertSame( [], WC_Order::$all );
		$this->assertStringContainsString( 'Sweetcorn', $state['problem'] );
		$this->assertSame( [ 'We will be in touch about payment.' ], Payments\sentences( $order ) );
		$this->assertStringContainsString( 'Sweetcorn', $this->mail_to( get_option( 'admin_email' ) ) );
		$this->assertStringContainsString( 'was not asked to pay online', $this->mail_to( get_option( 'admin_email' ) ) );
	}

	/**
	 * @dataProvider shops_that_cannot_charge
	 * @param string[] $gateways
	 */
	public function test_a_shop_that_cannot_charge_promises_nothing( array $gateways ): void {
		update_option( 'stand_in_gateways', $gateways );

		$id    = $this->bowl();
		$order = $this->order( [ [ $id, 1 ] ] );

		$this->assertSame( '', Payments\terms( $id ) );
		$this->assertSame( [], WC_Order::$all );
		$this->assertStringContainsString( 'no online payment method', Payments\state( $order )['problem'] );
	}

	public static function shops_that_cannot_charge(): array {
		return [
			'nothing switched on'   => [ [] ],
			'only cash on delivery' => [ [ 'cod' ] ],
		];
	}

	public function test_an_email_is_needed_to_pay_but_not_to_reserve(): void {
		$paid = $this->place( [ [ $this->bowl(), 1 ] ], [ 'email' => '' ] );

		$this->assertWPError( $paid );
		$this->assertSame( 'email_required', $paid->get_error_code() );
		$this->assertSame( 0, Orders\get_orders()['total'], 'Nothing may be saved for an order that was turned away.' );

		$this->assertIsArray( $this->place( [ [ $this->product( '$9' ), 1 ] ], [ 'email' => '' ] ) );
	}

	/* ── What the form says ───────────────────────────────────── */

	public function test_the_form_says_what_each_product_costs_up_front(): void {
		$bees  = $this->bees();
		$bowl  = $this->bowl();
		$small = $this->product(
			'$40',
			[
				'payment_mode'  => 'deposit',
				'deposit_value' => 60,
			],
			'Small Bowl'
		);
		$jar   = $this->product( '$9', [], 'Honey' );
		$html  = do_blocks( '<!-- wp:producerkit/preorder-form /-->' );

		$this->assertSame( '$50.00 deposit per item when you order, balance at pickup.', Payments\terms( $bees ) );
		$this->assertSame( 'Paid in full when you order.', Payments\terms( $bowl ) );
		$this->assertSame( 'Paid in full when you order.', Payments\terms( $small ), 'A deposit above the price is the price.' );
		$this->assertSame( '', Payments\terms( $jar ) );

		$this->assertSame( 3, substr_count( $html, 'pkit-preorder-form__product-terms' ) );
		preg_match( '/data-wp-context=([\'"])(.*?)\1/s', $html, $m );
		$context = json_decode( html_entity_decode( $m[2] ), true );
		$this->assertEqualsCanonicalizing( [ $bees, $bowl, $small ], $context['paidUpFront'] );
	}

	public function test_a_form_with_only_reservations_never_mentions_paying_online(): void {
		$this->product( '$9' );
		$html = do_blocks( '<!-- wp:producerkit/preorder-form /-->' );

		$this->assertStringContainsString( 'No payment now', $html );
		$this->assertStringNotContainsString( 'Place Pre-Order and Pay', $html );
		$this->assertStringNotContainsString( 'state.paysUpFront" hidden', $html );
	}

	public function test_the_form_is_sent_on_to_pay(): void {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/preorders' );
		$request->set_body_params( $this->details( [ [ $this->bowl(), 1 ] ] ) );
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( $this->only_shop_order()->get_checkout_payment_url(), $data['payment']['pay_url'] );
		$this->assertSame( 'Please pay $40.00 online to hold your order.', $data['payment']['note'] );

		$again = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/preorders/' . $data['order']['token'] ) );
		$this->assertSame( $data['payment'], $again->get_data()['payment'] );
	}

	/* ── Being paid ───────────────────────────────────────────── */

	public function test_paying_confirms_the_order_once(): void {
		$order   = $this->order( [ [ $this->bees(), 1 ] ] );
		$settled = did_action( 'pkit_request_settled' );

		$this->pay();
		$this->assertSame( 'processing', $this->only_shop_order()->status, 'Nothing has been handed over yet.' );
		$this->only_shop_order()->update_status( 'completed' );

		$order = Orders\get_order( $order['id'] );
		$this->assertSame( 'confirmed', $order['status'] );
		$this->assertSame( $settled + 1, did_action( 'pkit_request_settled' ) );
		$this->assertSame( [ 'You have paid $50.00.', '$150.00 is due at pickup.' ], Payments\sentences( $order ) );
		$this->assertSame( '', Payments\pay_url( Payments\state( $order ) ) );
	}

	public function test_paying_does_not_set_an_order_back_a_step(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		Orders\update_status( $order['id'], 'ready' );
		$this->pay();

		$this->assertSame( 'ready', Orders\get_order( $order['id'] )['status'] );
	}

	public function test_a_check_in_the_post_is_neither_paid_nor_payable_again(): void {
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$this->only_shop_order()->update_status( 'on-hold' );
		$state = Payments\state( $order );

		$this->assertSame( 'waiting', $state['now']['status'] );
		$this->assertSame( '', Payments\pay_url( $state ) );
		$this->assertSame( [ 'We are waiting for your payment of $40.00 to arrive.' ], Payments\sentences( $order ) );
		$this->assertSame( 'pending', Orders\get_order( $order['id'] )['status'] );
	}

	/**
	 * Picking for somebody who left the payment page is the waste a deposit
	 * is there to prevent.
	 */
	public function test_the_harvest_list_waits_for_the_money(): void {
		$bees = $this->bees();
		$this->order( [ [ $bees, 2 ] ] );

		$group = Orders\get_harvest_list()[0];
		$this->assertSame( [ 0, 1, [] ], [ $group['order_count'], $group['unpaid_count'], $group['items'] ] );

		$this->pay();
		$group = Orders\get_harvest_list()[0];
		$this->assertSame( [ 1, 0, 2 ], [ $group['order_count'], $group['unpaid_count'], $group['items'][0]['total_qty'] ] );
	}

	public function test_confirming_by_hand_puts_an_unpaid_order_on_the_harvest_list(): void {
		$order = $this->order( [ [ $this->bees(), 2 ] ] );
		Orders\update_status( $order['id'], 'confirmed' );

		$this->assertSame( 2, Orders\get_harvest_list()[0]['items'][0]['total_qty'] );
	}

	/* ── Cancelling ───────────────────────────────────────────── */

	/** @dataProvider ways_to_cancel */
	public function test_cancelling_switches_off_an_unpaid_link( string $who ): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->cancel( $order, $who );

		$this->assertSame( 'cancelled', $this->only_shop_order()->status );
		$order = Orders\get_order( $order['id'] );
		$this->assertNull( Payments\state( $order ) );
		$this->assertSame( [], Payments\sentences( $order ), 'A cancelled order owes nothing.' );
	}

	/** @dataProvider ways_to_cancel */
	public function test_cancelling_never_touches_money_already_paid( string $who ): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->pay();
		$this->mail = [];
		$this->cancel( $order, $who );

		$this->assertSame( 'processing', $this->only_shop_order()->status );
		$order = Orders\get_order( $order['id'] );
		$this->assertSame( 'paid', Payments\state( $order )['now']['status'] );
		$this->assertNull( Payments\state( $order )['later'], 'The balance is not owed any more.' );
		$this->assertStringContainsString( 'in touch', Payments\sentences( $order )[0] );

		if ( 'customer' === $who ) {
			$told = $this->mail_to( get_option( 'admin_email' ) );
			$this->assertStringContainsString( 'Nothing has been refunded', $told, 'Nobody else will tell the producer.' );
			$this->assertStringContainsString( $this->only_shop_order()->get_edit_order_url(), $told );
		}
	}

	public static function ways_to_cancel(): array {
		return [
			'the customer' => [ 'customer' ],
			'staff'        => [ 'staff' ],
		];
	}

	public function test_cancelling_an_unpaid_order_sends_nobody_an_email(): void {
		$order      = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->mail = [];
		$this->cancel( $order, 'customer' );

		$this->assertSame( [], $this->mail );
	}

	/** A bank can take days, and the customer may have given up in between. */
	public function test_a_late_payment_does_not_bring_a_cancelled_order_back(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->cancel( $order, 'customer' );
		$this->pay();

		$order = Orders\get_order( $order['id'] );
		$this->assertSame( 'cancelled', $order['status'] );
		$this->assertSame( 'paid', Payments\state( $order )['now']['status'], 'It still has to be seen, to be given back.' );
	}

	public function test_deleting_the_location_switches_off_its_links(): void {
		$location = (int) self::factory()->post->create( [ 'post_type' => 'pkit_location' ] );
		$this->order( [ [ $this->bees(), 1 ] ], [ 'location_id' => $location ] );
		wp_delete_post( $location, true );

		$this->assertSame( 'cancelled', $this->only_shop_order()->status );
	}

	/** Cancelled in WooCommerce, by somebody who agreed on cash instead. */
	public function test_an_order_cancelled_in_the_shop_is_owed_at_pickup(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->only_shop_order()->update_status( 'cancelled' );
		$state = Payments\state( $order );

		$this->assertNull( $state['now'] );
		$this->assertSame( '$200.00', $state['later']['amount'], 'The deposit is still owed, just not online.' );
		$this->assertSame( [ '$200.00 is due at pickup.' ], Payments\sentences( $order ) );
		$this->assertSame( 1, Orders\get_harvest_list()[0]['order_count'] );
	}

	public function test_a_refund_shows(): void {
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$this->pay();
		$this->only_shop_order()->update_status( 'refunded' );

		$this->assertSame( 'reversed', Payments\state( $order )['now']['status'] );
		$this->assertSame( [ 'Your payment of $40.00 was cancelled or refunded.' ], Payments\sentences( $order ) );
	}

	/* ── The balance ──────────────────────────────────────────── */

	public function test_a_balance_link_is_raised_once_and_settles_when_paid(): void {
		$order = $this->order( [ [ $this->bees(), 2 ], [ $this->product( '$9', [], 'Honey' ), 3 ] ] );
		$this->pay();
		$this->sign_in( 'editor' );

		$first  = $this->act( $order, 'send_link', 'later' );
		$second = $this->act( $order, 'send_link', 'later' );

		$this->assertSame( 200, $first->get_status() );
		$this->assertSame( $first->get_data()['pay_url'], $second->get_data()['pay_url'], 'Two live links for one balance is how a customer pays twice.' );
		$this->assertCount( 2, WC_Order::$all );

		$balance = end( WC_Order::$all );
		$this->assertSame( '327', $balance->get_total() );
		$this->assertSame(
			[ 'Balance — Nucleus Colony (of $400.00)', 'Honey' ],
			array_map( static fn ( $item ) => $item->data['name'], $balance->items )
		);

		$balance->update_status( 'processing' );
		$order = Orders\get_order( $order['id'] );
		$this->assertSame(
			[ 'You have paid $100.00.', 'You have paid the balance of $327.00.', 'Nothing is left to pay.' ],
			Payments\sentences( $order )
		);
	}

	/** It used to refuse for good, and tell the producer to cancel the order they had cancelled. */
	public function test_a_cancelled_balance_link_can_be_replaced(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->pay();
		$first = Checkout\balance_checkout( 'preorder', $order['id'] );
		WC_Order::$all[ $first['order_id'] ]->update_status( 'cancelled' );
		$second = Checkout\balance_checkout( 'preorder', $order['id'] );

		$this->assertIsArray( $second );
		$this->assertNotSame( $first['order_id'], $second['order_id'] );
	}

	public function test_taking_the_balance_in_person_switches_off_its_link(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->pay();
		$this->sign_in( 'editor' );
		$this->act( $order, 'send_link', 'later' );
		$link = end( WC_Order::$all );

		$this->assertSame( 200, $this->act( $order, 'in_person', 'later' )->get_status() );
		$this->assertSame( 'cancelled', $link->status, 'Or the customer pays online as well.' );
		$this->assertSame( 'processing', reset( WC_Order::$all )->status, 'The deposit was paid, and stays paid.' );

		$later = Payments\state( $order )['later'];
		$this->assertSame( [ 'paid', true ], [ $later['status'], $later['in_person'] ] );
		$this->assertSame( 409, $this->act( $order, 'in_person', 'later' )->get_status() );
	}

	public function test_taking_a_deposit_in_person_leaves_the_balance_owing(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->sign_in( 'editor' );

		$this->assertSame( 200, $this->act( $order, 'in_person', 'now' )->get_status() );
		$this->assertSame( 409, $this->act( $order, 'in_person', 'now' )->get_status(), 'A second click must not settle the balance.' );

		$order = Orders\get_order( $order['id'] );
		$this->assertSame( 'confirmed', $order['status'] );
		$this->assertSame( 'cancelled', $this->only_shop_order()->status );
		$this->assertSame( [ 'You have paid $50.00.', '$150.00 is due at pickup.' ], Payments\sentences( $order ) );
	}

	public function test_the_balance_cannot_be_asked_for_before_the_deposit(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->sign_in( 'editor' );

		$this->assertSame( 409, $this->act( $order, 'send_link', 'later' )->get_status() );
		$this->assertCount( 1, WC_Order::$all );
	}

	public function test_changing_the_deposit_afterwards_changes_nothing_already_agreed(): void {
		$bees  = $this->bees();
		$order = $this->order( [ [ $bees, 1 ] ] );
		update_post_meta( $bees, '_pkit_deposit_value', 120 );
		$this->pay();

		$this->assertSame( [ 'You have paid $50.00.', '$150.00 is due at pickup.' ], Payments\sentences( $order ) );
	}

	public function test_collecting_an_order_finishes_it_in_the_shop_too(): void {
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$this->pay();
		Orders\update_status( $order['id'], 'picked_up' );

		$this->assertSame( 'completed', $this->only_shop_order()->status );
	}

	public function test_a_balance_paid_after_collection_is_finished_at_once(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->pay();
		Orders\update_status( $order['id'], 'picked_up' );
		$balance = WC_Order::$all[ Checkout\balance_checkout( 'preorder', $order['id'] )['order_id'] ];
		$balance->payment_complete();

		$this->assertSame( 'completed', $balance->status );
	}

	/** WooCommerce's email for a completed order says that it is on its way. */
	public function test_nobody_is_told_that_a_pickup_is_on_its_way(): void {
		$this->order( [ [ $this->bees(), 1 ] ] );
		$other = wc_create_order();
		$ask   = static fn ( mixed $order ): mixed => apply_filters( 'woocommerce_email_enabled_customer_completed_order', true, $order, null );

		$this->assertFalse( $ask( reset( WC_Order::$all ) ) );
		$this->assertTrue( $ask( $other ), 'The shop’s own orders are not ours to change.' );
		$this->assertTrue( $ask( false ) );
		$this->assertSame( 'completed', apply_filters( 'woocommerce_payment_complete_order_status', 'completed', $other->get_id(), $other ) );
	}

	/** @dataProvider cancelled_emails */
	public function test_being_paid_in_person_is_not_announced_as_a_cancellation( string $email ): void {
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$ask   = fn (): mixed => apply_filters( 'woocommerce_email_enabled_' . $email, true, $this->only_shop_order(), null );
		$this->assertTrue( $ask() );

		Checkout\take_in_person( 'preorder', $order['id'], 'now' );
		$this->assertSame( 'cancelled', $this->only_shop_order()->status );
		$this->assertFalse( $ask() );
	}

	/** @dataProvider cancelled_emails */
	public function test_one_cancelled_by_hand_still_is( string $email ): void {
		$this->order( [ [ $this->bowl(), 1 ] ] );
		$this->only_shop_order()->update_status( 'cancelled' );

		$this->assertTrue( apply_filters( 'woocommerce_email_enabled_' . $email, true, $this->only_shop_order(), null ) );
	}

	public static function cancelled_emails(): array {
		return [
			'to the shop'     => [ 'cancelled_order' ],
			'to the customer' => [ 'customer_cancelled_order' ],
		];
	}

	/* ── Who may ───────────────────────────────────────────────── */

	/** @dataProvider roles */
	public function test_who_may_ask_for_money_or_record_it( string $role, int $status ): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->sign_in( $role );

		$this->assertSame( $status, $this->act( $order, 'in_person', 'now' )->get_status() );
	}

	public static function roles(): array {
		return [
			'a visitor'     => [ '', 401 ],
			'a contributor' => [ 'contributor', 403 ],
			'an editor'     => [ 'editor', 200 ],
		];
	}

	public function test_a_link_is_handed_over_when_it_cannot_be_emailed(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );
		$this->sign_in( 'editor' );
		$this->mail = [];

		$sent = $this->act( $order, 'send_link', 'now' )->get_data();
		$this->assertTrue( $sent['emailed'] );
		$this->assertStringContainsString( $sent['pay_url'], html_entity_decode( $this->mail_to( 'dana@example.com' ) ) );

		global $wpdb;
		$wpdb->update( Orders\table_name(), [ 'email' => '' ], [ 'id' => $order['id'] ] );
		$kept = $this->act( $order, 'send_link', 'now' )->get_data();
		$this->assertFalse( $kept['emailed'] );
		$this->assertSame( $sent['pay_url'], $kept['pay_url'] );
	}

	public function test_the_orders_screen_offers_only_what_can_be_done(): void {
		$order = $this->order( [ [ $this->bees(), 1 ] ] );

		$this->sign_in( 'contributor' );
		$this->assertStringNotContainsString( 'pkit-payment-action', $this->payment_cell( $order ) );

		$this->sign_in( 'editor' );
		$cell = $this->payment_cell( $order );
		$this->assertStringContainsString( '$50.00 up front: not paid', $cell );
		$this->assertSame( 2, substr_count( $cell, 'data-which="now"' ) );

		$this->only_shop_order()->update_status( 'on-hold' );
		$this->assertStringNotContainsString( 'send_link', $this->payment_cell( $order ), 'There is no link for money already on its way.' );

		$this->pay();
		$this->assertStringContainsString( 'data-which="later"', $this->payment_cell( $order ) );
	}

	/* ── Emails ───────────────────────────────────────────────── */

	public function test_the_confirmation_asks_for_the_money(): void {
		update_option( 'date_format', 'F j, Y' );
		update_option( 'timezone_string', 'America/New_York' );
		$order = $this->order( [ [ $this->bowl(), 1 ] ] );
		$body  = $this->mail_to( 'dana@example.com' );

		$this->assertStringNotContainsString( 'Payment is at pickup', $body );
		$this->assertStringContainsString( 'Please pay $40.00 online', $body );
		$this->assertStringContainsString( $this->only_shop_order()->get_checkout_payment_url(), html_entity_decode( $body ) );
		$this->assertStringContainsString( ( new DateTimeImmutable( $order['pickup_date'] ) )->format( 'F j, Y' ), $body );
		$this->assertStringNotContainsString( $order['pickup_date'], $body );
	}

	/** @dataProvider prices */
	public function test_a_price_says_when_it_is_for_one( int $qty, string $price, string $shown ): void {
		$this->assertSame(
			$shown,
			Payments\price_label(
				[
					'qty'   => $qty,
					'price' => $price,
				]
			)
		);
	}

	public static function prices(): array {
		return [
			'one of them'       => [ 1, '$40', '$40' ],
			'several'           => [ 2, '$1,200.00', '$1,200.00 each' ],
			'currency after'    => [ 3, '12,00 €', '12,00 € each' ],
			'a price for a few' => [ 2, '2 for $5', '2 for $5' ],
			'no number'         => [ 2, 'market price', 'market price' ],
			'its own unit'      => [ 2, '$6.50/loaf', '$6.50/loaf' ],
			'no price'          => [ 2, '', '' ],
		];
	}

	public function test_a_plain_text_email_reads_as_sentences(): void {
		$text = \ProducerKit\Notifications\Email\to_plain_text(
			\ProducerKit\Notifications\PreOrder\items_html( $this->order( [ [ $this->bowl(), 1 ] ] ) )
			. \ProducerKit\Notifications\PreOrder\paragraph_with_link( 'Pay here:', 'https://shop.example/?a=1&b=2' )
		);

		$this->assertStringContainsString( '1 × Walnut Bowl — $40', $text );
		$this->assertStringContainsString( "Pay here:\nhttps://shop.example/?a=1&b=2", $text );
		$this->assertSame( 1, substr_count( $text, 'shop.example' ) );
	}

	/* ── The shop's own product, stock and tax ────────────────── */

	public function test_a_product_sold_in_the_shop_comes_out_of_its_stock_once(): void {
		$print = $this->shop_product(
			[
				'price' => '80',
				'stock' => 1,
			],
			[
				'payment_mode'  => 'deposit',
				'deposit_value' => 20,
			]
		);
		$order = $this->order( [ [ $print, 1 ] ] );
		$shop  = (int) get_post_meta( $print, ShopLink\META, true );

		$this->assertSame( $shop, $this->only_shop_order()->items[0]->data['product_id'] );
		$this->assertSame( '20', $this->only_shop_order()->get_total() );

		$this->pay();
		$balance = Checkout\balance_checkout( 'preorder', $order['id'] );
		$this->assertSame( 0, WC_Order::$all[ $balance['order_id'] ]->items[0]->data['product_id'] );
	}

	public function test_a_shop_that_has_run_out_does_not_block_the_payment(): void {
		$print = $this->shop_product(
			[
				'price' => '80',
				'stock' => 1,
			],
			[ 'payment_mode' => 'full' ]
		);
		$this->order( [ [ $print, 2 ] ] );

		$this->assertSame( 0, $this->only_shop_order()->items[0]->data['product_id'] );
		$this->assertSame( '160', $this->only_shop_order()->get_total() );
	}

	/** Where prices are shown with the tax in, what was shown is what is charged. */
	public function test_tax_already_in_the_price_is_not_added_again(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		$order = $this->order( [ [ $this->bees(), 1 ] ] );

		$this->assertSame( '50', $this->only_shop_order()->get_total() );
		$this->pay();
		$this->assertSame( '150', WC_Order::$all[ Checkout\balance_checkout( 'preorder', $order['id'] )['order_id'] ]->get_total() );
	}

	public function test_tax_still_to_come_is_mentioned(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', 'excl' );
		$state = Payments\state( $this->order( [ [ $this->bees(), 1 ] ] ) );

		$this->assertSame( '$60.00', $state['now']['amount'], 'What the payment page will ask for.' );
		$this->assertSame( '$150.00 (ex. tax)', $state['later']['amount'] );
	}

	public function test_something_untaxed_stays_untaxed_in_both_halves(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', 'excl' );
		$honey = $this->shop_product(
			[
				'price'   => '80',
				'taxable' => false,
			],
			[
				'payment_mode'  => 'deposit',
				'deposit_value' => 20,
			]
		);
		$order = $this->order( [ [ $honey, 1 ] ] );
		$this->assertSame( '20', $this->only_shop_order()->get_total() );

		$this->pay();
		$this->assertSame( '60', WC_Order::$all[ Checkout\balance_checkout( 'preorder', $order['id'] )['order_id'] ]->get_total() );
	}

	/* ── WooCommerce's pages ──────────────────────────────────── */

	public function test_cash_on_delivery_is_not_a_way_to_pay_a_deposit(): void {
		$this->order( [ [ $this->bees(), 1 ] ] );
		$gateways = [
			'cod'  => 'cash',
			'bacs' => 'bank',
		];

		$this->assertSame( $gateways, PreorderPayments\only_real_payments( $gateways ), 'The checkout itself is not ours to change.' );

		set_query_var( 'order-pay', '1' );
		$this->assertSame( $gateways, PreorderPayments\only_real_payments( $gateways ), 'Nor is somebody else’s order.' );

		set_query_var( 'order-pay', (string) $this->only_shop_order()->get_id() );
		$this->assertSame( [ 'bacs' => 'bank' ], PreorderPayments\only_real_payments( $gateways ) );
	}

	public function test_the_receipt_says_when_and_where_to_come(): void {
		$location = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_location',
				'post_title' => 'Studio',
			]
		);
		$order    = $this->order( [ [ $this->bees(), 1 ] ], [ 'location_id' => $location ] );
		$this->pay();

		$said = get_echo( 'ProducerKit\\WooCommerce\\PreorderPayments\\show_pickup', [ $this->only_shop_order()->get_id() ] );
		$this->assertStringContainsString( 'Studio', $said );
		$this->assertStringContainsString( '$150.00 is due at pickup.', $said );
		$this->assertStringContainsString( $order['token'], $said );
		$this->assertSame( '', get_echo( 'ProducerKit\\WooCommerce\\PreorderPayments\\show_pickup', [ 1 ] ) );
	}

	/* ── Switching the module off ─────────────────────────────── */

	public function test_payments_under_way_are_counted_before_switching_off(): void {
		$this->order( [ [ $this->bees(), 1 ] ] );
		$this->order( [ [ $this->product( '$9' ), 1 ] ] );
		$done = $this->order( [ [ $this->bowl(), 1 ] ] );
		Orders\update_status( $done['id'], 'picked_up' );

		$this->assertSame( 1, Settlement\open_payments() );
		$this->assertStringContainsString( '1 pre-order', implode( ProducerKit\Modules\open_payment_usage() ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private function product( string $price, array $policy = [], string $title = 'Honey' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_product',
				'post_title' => $title,
			]
		);
		update_post_meta( $id, '_pkit_price', $price );
		foreach ( $policy as $key => $value ) {
			update_post_meta( $id, '_pkit_' . $key, $value );
		}

		return $id;
	}

	/** $200, with $50 down on each. */
	private function bees(): int {
		return $this->product(
			'$200',
			[
				'payment_mode'  => 'deposit',
				'deposit_kind'  => 'fixed',
				'deposit_value' => 50,
			],
			'Nucleus Colony'
		);
	}

	/** $40, all of it when ordered. */
	private function bowl(): int {
		return $this->product( '$40', [ 'payment_mode' => 'full' ], 'Walnut Bowl' );
	}

	private function shop_product( array $shop, array $policy ): int {
		$id      = $this->product( '$1', $policy, 'Heron Linocut' );
		$shop_id = (int) self::factory()->post->create( [ 'post_type' => 'product' ] );
		update_post_meta( $shop_id, '_stand_in', $shop );
		update_post_meta( $id, ShopLink\META, $shop_id );

		return $id;
	}

	/** @param array<int, array{0: int, 1: int}> $lines Product ID and quantity. */
	private function details( array $lines, array $more = [] ): array {
		return array_merge(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'pickup_date' => wp_date( 'Y-m-d', time() + 3 * DAY_IN_SECONDS ),
				'items'       => array_map(
					static fn ( array $line ): array => [
						'product_id' => $line[0],
						'qty'        => $line[1],
					],
					$lines
				),
			],
			$more
		);
	}

	private function place( array $lines, array $more = [] ): array|WP_Error {
		return Orders\create_order( $this->details( $lines, $more ) );
	}

	private function order( array $lines, array $more = [] ): array {
		$order = $this->place( $lines, $more );
		$this->assertIsArray( $order );

		return $order;
	}

	private function only_shop_order(): WC_Order {
		$this->assertCount( 1, WC_Order::$all );

		return reset( WC_Order::$all );
	}

	private function pay(): void {
		$this->only_shop_order()->payment_complete();
	}

	private function cancel( array $order, string $who ): void {
		if ( 'staff' === $who ) {
			Orders\update_status( $order['id'], 'cancelled' );
		} else {
			$this->assertTrue( Orders\cancel_order_by_token( $order['token'] ) );
		}
	}

	private function sign_in( string $role ): void {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( [ 'role' => $role ] ) );
	}

	private function act( array $order, string $action, string $which ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/preorders/{$order['id']}/payment" );
		$request->set_body_params(
			[
				'action' => $action,
				'which'  => $which,
			]
		);

		return rest_do_request( $request );
	}

	private function payment_cell( array $order ): string {
		return get_echo( 'ProducerKit\\PreOrder\\Admin\\render_payment', [ Orders\get_order( $order['id'] ) ] );
	}

	private function mail_to( string $address ): string {
		foreach ( $this->mail as $mail ) {
			if ( in_array( $address, (array) $mail['to'], true ) ) {
				return $mail['message'];
			}
		}

		$this->fail( "Nothing was sent to {$address}." );
	}
}
