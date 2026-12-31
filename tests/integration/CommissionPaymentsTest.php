<?php
/**
 * Paying for a commission.
 *
 * An accepted quote raised an order, and its payment link went into a cache
 * that only the maker's screen read, for a week. The customer had just said
 * yes and was sent nothing. So these start with an answer to a quote, and look
 * at what the customer is told and given.
 *
 * The orders are stand-ins, and so is the hidden product each one is for. What
 * a real store does with them has to be checked in a browser.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Store;
use ProducerKit\WooCommerce\CommissionPayments;
use ProducerKit\WooCommerce\OrderSync;
use ProducerKit\WooCommerce\PreorderPayments;
use ProducerKit\WooCommerce\Settlement;

final class CommissionPaymentsTest extends WP_UnitTestCase {

	/** @var array<int, array> */
	private array $mail = [];

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		foreach ( [ 'settlement', 'checkout', 'order-sync', 'payment-view', 'shop-link', 'preorder-payments', 'commission-payments' ] as $file ) {
			require_once dirname( __DIR__, 2 ) . "/modules/woocommerce/includes/{$file}.php";
		}

		foreach ( Settlement\tables() as $table ) {
			Settlement\add_columns( $table );
		}
	}

	public function set_up(): void {
		parent::set_up();

		// See PreorderPaymentsTest: hooks go back to how they were before the
		// module's files were loaded.
		OrderSync\listen();
		PreorderPayments\listen();
		CommissionPayments\listen();

		// The plain words, not those of whichever trade the site starts as.
		remove_all_filters( 'pkit_commission_names' );
		add_filter( 'pkit_commission_rate_limit', static fn (): int => 100 );
		update_option( 'date_format', 'F j, Y' );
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

	/* ── Accepting ────────────────────────────────────────────── */

	public function test_accepting_takes_the_customer_to_pay(): void {
		$c = $this->accepted();

		$this->assertSame( '185', $this->only_shop_order()->get_total() );
		$this->assertSame( 'Commission for Dana Rivers', $this->only_shop_order()->items[0]->data['name'] );
		$this->assertSame( 'dana@example.com', $this->only_shop_order()->billing['email'] );
		$this->assertSame( 'Please pay $185.00 online.', Payments\sentence( $c ) );

		$this->send_people_to( 'shop.example' );
		$this->assertSame( $this->pay_url(), QuoteResponse\after_answering( $c ) );
	}

	/** WordPress would send them to the login screen instead. */
	public function test_a_payment_page_elsewhere_is_reached_from_our_own(): void {
		$c = $this->accepted();

		$this->assertSame( QuoteResponse\url_for( $c['token'] ), QuoteResponse\after_answering( $c ) );
		$this->assertStringContainsString( $this->pay_url(), html_entity_decode( QuoteResponse\standing_html( $c ) ) );
	}

	public function test_the_customer_is_emailed_the_link(): void {
		$c    = $this->accepted();
		$body = html_entity_decode( $this->mail_to( 'dana@example.com' ) );

		$this->assertStringContainsString( 'your commission is confirmed', $body );
		$this->assertStringContainsString( 'Please pay $185.00 online.', $body );
		$this->assertStringContainsString( $this->pay_url(), $body );
		$this->assertStringContainsString( QuoteResponse\url_for( $c['token'] ), $body );
	}

	public function test_the_quote_says_beforehand_that_accepting_means_paying(): void {
		$c = $this->quoted();

		$this->assertSame( 'If you accept, you go on to pay $185.00 online.', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'you go on to pay $185.00 online', $this->mail_to( 'dana@example.com' ) );
		$this->assertStringContainsString( 'you go on to pay $185.00 online', QuoteResponse\confirmation_html( $c['quote_token'], $c ) );
		$this->assertSame( [], WC_Order::$all, 'Nothing is owed on a quote.' );
	}

	public function test_accepting_through_the_api_is_the_same(): void {
		$c        = $this->quoted();
		$response = rest_do_request( new WP_REST_Request( 'POST', "/producerkit/v1/commissions/quote/{$c['quote_token']}/accept" ) )->get_data();

		$this->assertSame( 'accepted', $response['status'] );
		$this->assertSame( $this->pay_url(), $response['payment']['pay_url'] );
		$this->assertArrayNotHasKey( 'quote_token', $response );
		$this->assertStringContainsString( $this->pay_url(), html_entity_decode( $this->mail_to( 'dana@example.com' ) ) );

		$seen = rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/commissions/token/{$c['token']}" ) )->get_data();
		$this->assertSame( $this->pay_url(), $seen['payment']['pay_url'] );
	}

	/** Somebody said yes on the phone. The maker decides what to send them. */
	public function test_an_answer_typed_in_by_staff_raises_the_payment_and_emails_nobody_else(): void {
		$c          = $this->quoted();
		$this->mail = [];
		$c          = Store\set_status( $c['id'], 'accepted' );

		$this->assertSame( $this->pay_url(), Payments\state( $c )['pay_url'] );
		$this->assertSame( [ [ get_option( 'admin_email' ) ] ], array_column( $this->mail, 'to' ) );
	}

	public function test_accepting_twice_raises_one_order_and_sends_one_email(): void {
		$c          = $this->quoted();
		$this->mail = [];

		// The second click reads "quoted" before the first has written, so its
		// own write is the first thing to find out.
		$once = true;
		add_filter(
			'query',
			function ( string $sql ) use ( $c, &$once ): string {
				if ( $once && str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, "'accepted'" ) ) {
					$once = false;
					Store\set_status( $c['id'], 'accepted', true );
				}
				return $sql;
			}
		);

		$this->assertSame( 'accepted', Store\set_status( $c['id'], 'accepted', true )['status'] );
		$this->assertCount( 1, WC_Order::$all );
		$this->assertCount( 2, $this->mail, 'One to the customer, one to staff.' );
	}

	public function test_declining_asks_for_nothing(): void {
		$c = $this->quoted();
		$c = Store\set_status( $c['id'], 'declined', true );

		$this->assertSame( [], WC_Order::$all );
		$this->assertNull( Payments\state( $c ) );
		$this->assertSame( QuoteResponse\url_for( $c['token'] ), QuoteResponse\after_answering( $c ) );
		$this->assertStringContainsString( 'Nothing further will happen', QuoteResponse\standing_html( $c ) );
	}

	/* ── The links ────────────────────────────────────────────── */

	/** Pressing Back, or clicking twice, used to say the link was no longer valid. */
	public function test_the_quotes_own_link_still_shows_the_commission_once_answered(): void {
		$quote = $this->quoted();
		Store\set_status( $quote['id'], 'accepted', true );

		$this->assertNull( Store\find_by_quote_token( $quote['quote_token'] ), 'It cannot be answered again.' );
		$this->assertSame( $quote['id'], (int) Store\find_for_customer( $quote['quote_token'] )['id'] );
		$this->assertSame( $quote['id'], (int) Store\find_for_customer( $quote['token'] )['id'] );
		$this->assertNull( Store\find_for_customer( '' ) );
		$this->assertNull( Store\find_for_customer( 'nope' ) );
	}

	public function test_a_quote_that_was_revised_leaves_the_first_link_dead(): void {
		$first  = $this->quoted();
		$second = Store\send_quote( $first['id'], 200.0 );

		$this->assertNull( Store\find_for_customer( $first['quote_token'] ) );
		$this->assertNotNull( Store\find_by_quote_token( $second['quote_token'] ) );
	}

	/** @dataProvider links */
	public function test_opening_a_link_shows_the_right_page( string $status, string $which, string $says, string $never ): void {
		$quote = $this->quoted();
		if ( 'expired' === $status ) {
			global $wpdb;
			$wpdb->update( Store\table_name(), [ 'quote_expires' => '2020-01-01 00:00:00' ], [ 'id' => $quote['id'] ] );
		} elseif ( 'quoted' !== $status ) {
			Store\set_status( $quote['id'], $status, true );
		}

		$page = $this->open( 'bogus' === $which ? 'nope' : $quote[ $which ] );
		$this->assertStringContainsString( $says, $page );
		$this->assertStringNotContainsString( $never, $page );
	}

	public static function links(): array {
		return [
			'a quote to answer'              => [ 'quoted', 'quote_token', 'Accept this quote', 'order-pay' ],
			'its link, after accepting'      => [ 'accepted', 'quote_token', 'Pay $185.00', 'Accept this quote' ],
			'the lasting link'               => [ 'accepted', 'token', 'Pay $185.00', 'Accept this quote' ],
			'its link, after declining'      => [ 'declined', 'quote_token', 'Nothing further will happen', 'Accept this quote' ],
			'a quote that ran out'           => [ 'expired', 'quote_token', 'the quote has expired', 'Accept this quote' ],
			'the lasting link, before a yes' => [ 'quoted', 'token', 'not open here', 'Accept this quote' ],
			'nothing at all'                 => [ 'quoted', 'bogus', 'not valid', 'Dana' ],
		];
	}

	/* ── Paying ───────────────────────────────────────────────── */

	public function test_paying_starts_the_work(): void {
		$c = $this->accepted();
		$this->only_shop_order()->payment_complete();
		$c = $this->fresh( $c );

		$this->assertSame( 'in_progress', $c['status'] );
		$this->assertSame( 'You have paid $185.00.', Payments\sentence( $c ) );
		$this->assertSame( '', Payments\state( $c )['pay_url'] );
		$this->assertStringNotContainsString( 'Pay $185.00', QuoteResponse\standing_html( $c ) );
	}

	public function test_money_on_its_way_is_not_asked_for_again(): void {
		$c = $this->accepted();
		$this->only_shop_order()->update_status( 'on-hold' );

		$this->assertSame( 'We are waiting for your payment of $185.00 to arrive.', Payments\sentence( $c ) );
		$this->assertSame( 'accepted', $this->fresh( $c )['status'] );
		$this->sign_in( 'editor' );
		$this->assertSame( 409, $this->act( $c, 'send_link' )->get_status() );
	}

	public function test_finishing_before_it_is_paid_reminds_them(): void {
		$c = $this->accepted();
		Store\set_status( $c['id'], 'in_progress' );
		$this->mail = [];
		Store\set_status( $c['id'], 'complete' );
		$this->assertStringContainsString( $this->pay_url(), html_entity_decode( $this->mail_to( 'dana@example.com' ) ) );

		$paid = $this->accepted();
		end( WC_Order::$all )->payment_complete();
		$this->mail = [];
		Store\set_status( $paid['id'], 'complete' );
		$this->assertStringNotContainsString( 'order-pay', $this->mail_to( 'dana@example.com' ) );
	}

	/** @dataProvider tax */
	public function test_the_quote_and_the_payment_page_name_the_same_figure( string $display, string $quoted, string $charged ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', $display );
		$quote = $this->quoted();
		$this->assertSame( $quoted, Payments\price( $quote ) );

		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( $charged, Payments\price( $c ) );
	}

	public static function tax(): array {
		return [
			'tax in the price'       => [ 'incl', '$185.00', '$185.00' ],
			'tax on top, which says' => [ 'excl', '$185.00 (ex. tax)', '$222.00' ],
		];
	}

	public function test_cash_on_delivery_is_not_a_way_to_start_the_work(): void {
		$this->accepted();
		set_query_var( 'order-pay', (string) $this->only_shop_order()->get_id() );

		$this->assertSame(
			[ 'bacs' => 'bank' ],
			OrderSync\only_real_payments(
				[
					'cod'  => 'cash',
					'bacs' => 'bank',
				]
			)
		);
	}

	/* ── When it can't be asked for ───────────────────────────── */

	public function test_a_shop_that_cannot_charge_promises_nothing_and_recovers(): void {
		update_option( 'stand_in_gateways', [ 'cod' ] );
		$quote = $this->quoted();
		$this->assertSame( '', Payments\sentence( $quote ) );

		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( [], WC_Order::$all );
		$this->assertSame( 'We will be in touch about payment.', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'no online payment method', $this->mail_to( get_option( 'admin_email' ), 'Quote accepted' ) );
		$this->assertStringContainsString( 'no online payment method', $this->quote_cell( $c ) );

		$this->sign_in( 'editor' );
		$this->assertSame( 409, $this->act( $c, 'send_link' )->get_status(), 'Still not switched on.' );

		update_option( 'stand_in_gateways', [ 'bacs' ] );
		$this->assertTrue( $this->act( $c, 'send_link' )->get_data()['emailed'] );
		$this->assertSame( $this->pay_url(), Payments\state( $c )['pay_url'] );
		$this->assertStringNotContainsString( 'no online payment method', $this->quote_cell( $c ) );
	}

	public function test_without_a_shop_the_maker_arranges_it(): void {
		remove_all_filters( 'pkit_commission_payment' );
		remove_all_actions( 'pkit_commission_accepted', 5 );
		$c = $this->accepted();

		$this->assertNull( Payments\state( $c ) );
		$this->assertSame( 'We will be in touch about payment and timing.', Payments\sentence( $c ) );
		$this->assertSame( '', $this->quote_cell( $c ) );
	}

	/* ── What the maker can do ────────────────────────────────── */

	public function test_the_link_can_be_sent_again_for_as_long_as_it_is_owed(): void {
		$c = $this->accepted();
		$this->sign_in( 'editor' );
		$this->mail = [];

		$sent = $this->act( $c, 'send_link' )->get_data();
		$this->assertTrue( $sent['emailed'] );
		$this->assertSame( $this->pay_url(), $sent['pay_url'], 'The same link, or they could pay twice.' );
		$this->assertStringContainsString( $this->pay_url(), html_entity_decode( $this->mail_to( 'dana@example.com' ) ) );
	}

	public function test_a_link_cancelled_in_the_shop_is_replaced(): void {
		$c   = $this->accepted();
		$old = $this->only_shop_order();
		$old->update_status( 'cancelled' );
		$this->assertSame( 'We will be in touch about payment.', Payments\sentence( $c ) );

		$this->sign_in( 'editor' );
		$new = $this->act( $c, 'send_link' )->get_data()['pay_url'];
		$this->assertNotSame( $old->get_checkout_payment_url(), $new );

		end( WC_Order::$all )->payment_complete();
		$this->assertSame( 'in_progress', $this->fresh( $c )['status'] );
	}

	public function test_money_handed_over_starts_the_work_and_kills_the_link(): void {
		$c = $this->accepted();
		$this->sign_in( 'editor' );
		$this->assertSame( 200, $this->act( $c, 'in_person' )->get_status() );

		$c = $this->fresh( $c );
		$this->assertSame( 'in_progress', $c['status'] );
		$this->assertTrue( Payments\state( $c )['in_person'] );
		$this->assertTrue( $this->only_shop_order()->has_status( 'cancelled' ) );
		$this->assertFalse( OrderSync\not_if_withdrawn( true, $this->only_shop_order() ) );
		$this->assertStringContainsString( 'paid in person', $this->quote_cell( $c ) );
		$this->assertSame( 409, $this->act( $c, 'in_person' )->get_status(), 'Once is enough.' );
	}

	public function test_cash_can_be_recorded_even_when_no_link_could_be_made(): void {
		update_option( 'stand_in_gateways', [] );
		$c = $this->accepted();
		$this->sign_in( 'editor' );

		$this->assertSame( 200, $this->act( $c, 'in_person' )->get_status() );
		$this->assertSame( 'You have paid $185.00.', Payments\sentence( $this->fresh( $c ) ) );
		$this->assertStringNotContainsString( 'Not asked for', $this->quote_cell( $this->fresh( $c ) ) );
	}

	public function test_a_quote_nobody_has_accepted_cannot_be_paid(): void {
		$c = $this->quoted();
		$this->sign_in( 'editor' );

		$this->assertSame( 409, $this->act( $c, 'in_person' )->get_status() );
		$this->assertSame( 409, $this->act( $c, 'send_link' )->get_status() );
		$this->assertSame( '', $this->quote_cell( $c ) );
	}

	/** @dataProvider people */
	public function test_only_staff_who_manage_commissions_may_act( string $role, int $status ): void {
		$c = $this->accepted();
		$this->sign_in( $role );

		$this->assertSame( $status, $this->act( $c, 'in_person' )->get_status() );
		$this->assertSame( 200 === $status ? 'in_progress' : 'accepted', $this->fresh( $c )['status'] );
	}

	public static function people(): array {
		return [
			'a visitor'     => [ '', 401 ],
			'a contributor' => [ 'contributor', 403 ],
			'an editor'     => [ 'editor', 200 ],
		];
	}

	/* ── Calling it off ───────────────────────────────────────── */

	public function test_cancelling_switches_the_link_off(): void {
		$c = $this->accepted();
		$c = Store\set_status( $c['id'], 'cancelled' );

		$this->assertTrue( $this->only_shop_order()->has_status( 'cancelled' ) );
		$this->assertNull( Payments\state( $c ) );
		$this->assertSame( '', $this->quote_cell( $c ) );
	}

	public function test_cancelling_after_payment_gives_nothing_back_by_itself(): void {
		$c = $this->accepted();
		$this->only_shop_order()->payment_complete();
		$c = Store\set_status( $c['id'], 'cancelled' );

		$this->assertFalse( $this->only_shop_order()->has_status( 'cancelled' ) );
		$this->assertStringContainsString( 'already paid for this', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'paid online', $this->quote_cell( $c ) );
	}

	public function test_payments_under_way_are_mentioned_before_switching_off(): void {
		$this->accepted();
		$done = $this->accepted();
		Store\set_status( $done['id'], 'cancelled' );

		$this->assertSame( 1, Settlement\open_payments( 'commission' ) );
		$this->assertSame( 0, Settlement\open_payments( 'preorder' ) );
		$this->assertStringContainsString( '1 accepted quote', implode( ProducerKit\Modules\open_payment_usage() ) );
	}

	/* ── In words people use ──────────────────────────────────── */

	public function test_the_emails_use_the_trades_word_and_no_slugs(): void {
		self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => 'Bulk Honey',
				'slug'     => 'bulk-honey',
			]
		);
		add_filter(
			'pkit_commission_names',
			static fn (): array => [
				'singular' => 'Enquiry',
				'plural'   => 'Enquiries',
			]
		);
		$c = $this->accepted(
			[
				'product_type' => 'bulk-honey',
				'budget_range' => '100-200',
				'deadline'     => '2027-03-05',
			]
		);

		$first = $this->mail_to( get_option( 'admin_email' ), 'New enquiry from Dana Rivers' );
		$this->assertStringContainsString( 'Bulk Honey', $first );
		$this->assertStringContainsString( '$100 – $200', $first );
		$this->assertStringContainsString( 'March 5, 2027', $first );
		$this->assertStringNotContainsString( 'bulk-honey', $first );

		$all = implode( array_column( $this->mail, 'message' ) ) . implode( array_column( $this->mail, 'subject' ) );
		$this->assertStringContainsString( 'your enquiry is confirmed', $all );
		$this->assertStringNotContainsStringIgnoringCase( 'your commission', $all );
		$this->assertStringContainsString( 'February 3, 2027', QuoteResponse\standing_html( $c ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private function quoted( array $more = [] ): array {
		$c = Store\create(
			array_merge(
				[
					'name'        => 'Dana Rivers',
					'email'       => 'dana@example.com',
					'description' => 'A heron at dusk, about 11 by 14.',
				],
				$more
			)
		);
		$this->assertIsArray( $c );

		// WC_Product_Simple is what tells the plugin there is a real store, so
		// the hidden product is made here instead of by the plugin.
		$product = (int) self::factory()->post->create(
			[
				'post_type'   => 'product',
				'post_status' => 'private',
			]
		);
		update_post_meta( $product, '_stand_in', [ 'price' => '185' ] );
		Store\attach_product( $c['id'], $product );

		$quote = Store\send_quote( $c['id'], 185.0, '2027-02-03' );
		$this->assertIsArray( $quote );

		return $quote;
	}

	private function accepted( array $more = [] ): array {
		$c = Store\set_status( $this->quoted( $more )['id'], 'accepted', true );
		$this->assertIsArray( $c );

		return $c;
	}

	private function fresh( array $commission ): array {
		return Store\to_public( Store\get( $commission['id'] ) );
	}

	private function only_shop_order(): WC_Order {
		$this->assertCount( 1, WC_Order::$all );

		return reset( WC_Order::$all );
	}

	private function pay_url(): string {
		return end( WC_Order::$all )->get_checkout_payment_url();
	}

	private function send_people_to( string $host ): void {
		add_filter( 'allowed_redirect_hosts', static fn ( array $hosts ): array => array_merge( $hosts, [ $host ] ) );
	}

	/** What maybe_render() puts on the page, stopped before the theme is asked for a header. */
	private function open( string $token ): string {
		$quoted = Store\find_by_quote_token( $token );
		if ( $quoted ) {
			return QuoteResponse\confirmation_html( $token, Store\to_public( $quoted ) );
		}

		return implode( ' ', QuoteResponse\standing_page( Store\find_for_customer( $token ) ) );
	}

	private function sign_in( string $role ): void {
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( [ 'role' => $role ] ) );
	}

	private function act( array $commission, string $action ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$commission['id']}/payment" );
		$request->set_body_params( [ 'action' => $action ] );

		return rest_do_request( $request );
	}

	private function quote_cell( array $commission ): string {
		return get_echo( 'ProducerKit\\Commissions\\Admin\\render_payment', [ $commission ] );
	}

	/** The last thing sent to an address, or the last with this in its subject. */
	private function mail_to( string $address, string $subject = '' ): string {
		foreach ( array_reverse( $this->mail ) as $mail ) {
			if ( in_array( $address, (array) $mail['to'], true ) && str_contains( $mail['subject'], $subject ) ) {
				return $mail['message'];
			}
		}

		$this->fail( "Nothing was sent to {$address}." );
	}
}
