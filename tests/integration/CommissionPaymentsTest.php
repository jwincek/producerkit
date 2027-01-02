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

		$this->assertSame( $this->pay_url(), Payments\for_customer( $c )['pay_url'] );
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
		$this->assertSame( '', Payments\for_customer( $c )['pay_url'] );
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
	public function test_the_customer_is_asked_for_what_the_quote_said( string $display, string $price, string $quoted, string $charged, string $then ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', $display );
		$quote = $this->quoted( [], 40.0 );
		$this->assertSame( $price, Payments\price( $quote ) );
		$this->assertSame( "If you accept, you go on to pay a deposit of {$quoted} online. The other {$then} is due when the piece is finished.", Payments\sentence( $quote ) );

		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( $price, Payments\price( $c ), 'What was agreed does not change.' );
		$this->assertSame( "Please pay a deposit of {$charged} online. The other {$then} is due when the piece is finished.", Payments\sentence( $c ) );
	}

	public static function tax(): array {
		return [
			'tax in the price'       => [ 'incl', '$185.00', '$74.00', '$74.00', '$111.00' ],
			'tax on top, which says' => [ 'excl', '$185.00 (ex. tax)', '$74.00 (ex. tax)', '$88.80', '$111.00 (ex. tax)' ],
		];
	}

	/** Not every job is taxed. Then the quote, both payments and the price are one sum. */
	private function quoted_untaxed( ?float $deposit = null ): array {
		$quote = Store\send_quote( $this->quoted()['id'], 185.0, '', '', $deposit, 'percent', [ 'charge_tax' => false ] );
		$this->assertIsArray( $quote );

		return $quote;
	}

	/** @dataProvider tax_display */
	public function test_an_untaxed_quote_charges_what_it_says_and_no_more( string $display ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_display_shop', $display );
		$quote = $this->quoted_untaxed( 40.0 );
		$this->assertSame( '$185.00', Payments\price( $quote ) );
		$this->assertStringContainsString( 'pay a deposit of $74.00 online. The other $111.00 is due', $this->mail_to( 'dana@example.com' ) );
		$this->assertStringNotContainsString( 'tax', $this->mail_to( 'dana@example.com' ) );

		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( 74.0, (float) $this->only_shop_order()->get_total() );
		$this->assertSame( 'Please pay a deposit of $74.00 online. The other $111.00 is due when the piece is finished.', Payments\sentence( $c ) );

		$this->only_shop_order()->payment_complete();
		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( 111.0, (float) end( WC_Order::$all )->get_total() );
		$this->assertSame( '$185.00', Payments\price( $c ) );
	}

	public static function tax_display(): array {
		return [
			'a shop with tax in its prices' => [ 'incl' ],
			'a shop that adds it on top'    => [ 'excl' ],
		];
	}

	public function test_an_untaxed_quote_for_the_full_price(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		Store\set_status( $this->quoted_untaxed()['id'], 'accepted', true );

		$this->assertSame( 185.0, (float) $this->only_shop_order()->get_total() );
	}

	/** Each quote replaces the last one whole, and this is no different. */
	public function test_quoting_again_is_taxed_unless_it_says_not(): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		$again = Store\send_quote( $this->quoted_untaxed()['id'], 185.0 );

		$this->assertTrue( $again['charge_tax'] );
		Store\set_status( $again['id'], 'accepted', true );
		$this->assertSame( 222.0, (float) $this->only_shop_order()->get_total() );
	}

	public function test_the_choice_is_offered_only_where_the_shop_charges_tax(): void {
		$form = static fn ( array $c ): string => get_echo( 'ProducerKit\\Commissions\\Admin\\render_quote_form', [ $c, '$' ] );
		$note = static fn ( array $c ): string => get_echo( 'ProducerKit\\Commissions\\Admin\\render_untaxed', [ $c ] );
		$box  = '/class="pkit-charge-tax"\s+checked/';

		$taxed = $this->quoted();
		$free  = $this->quoted_untaxed();
		$this->assertStringNotContainsString( 'pkit-charge-tax', $form( $taxed ) );
		$this->assertSame( '', $note( $free ) );

		update_option( 'woocommerce_calc_taxes', 'yes' );
		$this->assertMatchesRegularExpression( $box, $form( $taxed ) );
		$this->assertSame( '', $note( $taxed ) );
		$this->assertStringContainsString( 'class="pkit-charge-tax"', $form( $free ) );
		$this->assertDoesNotMatchRegularExpression( $box, $form( $free ), 'It starts from what the last quote said.' );
		$this->assertStringContainsString( 'No sales tax', $note( $free ) );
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

	/* ── Part now, the rest when it is finished ───────────────── */

	public function test_a_deposit_now_and_the_rest_when_it_is_finished(): void {
		$c       = $this->accepted( [], 50.0 );
		$deposit = $this->only_shop_order();
		$this->assertSame( '92.5', $deposit->get_total() );
		$this->assertSame( 'Deposit — Commission for Dana Rivers (of $185.00)', $deposit->items[0]->data['name'] );
		$this->assertStringContainsString( 'Please pay a deposit of $92.50 online. The other $92.50 is due when the piece is finished.', $this->mail_to( 'dana@example.com' ) );
		$this->assertStringContainsString( 'Pay $92.50', QuoteResponse\standing_html( $c ) );
		$this->assertStringContainsString( 'You agreed to take $92.50 when the piece is finished', $this->mail_to( get_option( 'admin_email' ), 'Quote accepted' ) );

		$deposit->payment_complete();
		$c = $this->fresh( $c );
		$this->assertSame( 'in_progress', $c['status'] );
		$this->assertSame( 'You have paid $92.50. The other $92.50 is due when the piece is finished.', Payments\sentence( $c ) );
		$this->assertStringNotContainsString( 'wp-element-button', QuoteResponse\standing_html( $c ), 'Not yet.' );
		$this->assertStringContainsString( '$92.50 balance: due when finished', $this->quote_cell( $c ) );
		$this->only_shop_order();

		$this->mail = [];
		$c          = Store\set_status( $c['id'], 'complete' );
		$rest       = end( WC_Order::$all );
		$this->assertCount( 2, WC_Order::$all );
		$this->assertSame( '92.5', $rest->get_total() );
		$this->assertSame( 'Balance — Commission for Dana Rivers (of $185.00)', $rest->items[0]->data['name'] );
		$this->assertSame( 'dana@example.com', $rest->billing['email'] );

		$mail = html_entity_decode( $this->mail_to( 'dana@example.com' ) );
		$this->assertStringContainsString( 'Your piece is done', $mail );
		$this->assertStringContainsString( 'You have paid $92.50. Please pay the other $92.50 online.', $mail );
		$this->assertStringContainsString( $rest->get_checkout_payment_url(), $mail );

		$rest->payment_complete();
		$this->assertSame( 'You have paid $92.50. You have paid the balance of $92.50. Nothing is left to pay.', Payments\sentence( $c ) );
		$this->assertSame( '$185.00', Payments\price( $c ) );
	}

	/** Two orders name the piece, and it is only sent once. */
	public function test_the_maker_has_one_order_left_to_finish(): void {
		$c       = $this->accepted( [], 50.0 );
		$deposit = $this->only_shop_order();
		$deposit->payment_complete();
		$this->assertTrue( CommissionPayments\not_for_a_deposit( true, $deposit ), 'Until then it is the only one.' );
		Store\set_status( $c['id'], 'complete' );
		$rest = end( WC_Order::$all );
		$this->assertTrue( $deposit->has_status( 'processing' ) );

		$rest->payment_complete();
		$this->assertTrue( $deposit->has_status( 'completed' ) );
		$this->assertTrue( $rest->has_status( 'processing' ) );
		$this->assertFalse( CommissionPayments\not_for_a_deposit( true, $deposit ), 'Nothing is on its way.' );
		$this->assertTrue( CommissionPayments\not_for_a_deposit( true, $rest ) );
		$this->assertTrue( CommissionPayments\not_for_a_deposit( true, null ) );
	}

	public function test_nothing_up_front_asks_for_it_all_at_the_end(): void {
		$quote = $this->quoted( [], 0.0 );
		$this->assertSame( '$185.00 is due when the piece is finished.', Payments\sentence( $quote ) );

		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( [], WC_Order::$all );
		$this->assertSame( '$185.00 is due when the piece is finished.', Payments\sentence( $c ) );
		$this->assertSame( QuoteResponse\url_for( $c['token'] ), QuoteResponse\after_answering( $c ) );
		$staff = $this->mail_to( get_option( 'admin_email' ), 'Quote accepted' );
		$this->assertStringContainsString( 'You agreed to take $185.00 when the piece is finished', $staff );
		$this->assertStringNotContainsString( 'due online', $staff );

		Store\set_status( $c['id'], 'in_progress' );
		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( '185', $this->only_shop_order()->get_total() );
		$this->assertSame( 'Commission for Dana Rivers', $this->only_shop_order()->items[0]->data['name'] );
		$this->assertSame( 'Please pay $185.00 online.', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'Payment of $185.00: not paid', $this->quote_cell( $c ) );
	}

	/** Two payments on one day would be silly, and the second easy to miss. */
	public function test_a_deposit_nobody_paid_joins_the_rest(): void {
		$c       = $this->accepted( [], 50.0 );
		$deposit = $this->only_shop_order();
		Store\set_status( $c['id'], 'in_progress' );
		$c = Store\set_status( $c['id'], 'complete' );

		$this->assertTrue( $deposit->has_status( 'cancelled' ) );
		$this->assertFalse( OrderSync\not_if_withdrawn( true, $deposit ), 'WooCommerce would call it a failed sale.' );
		$rest = end( WC_Order::$all );
		$this->assertSame( '185', $rest->get_total() );
		$this->assertSame( 'Commission for Dana Rivers', $rest->items[0]->data['name'] );
		$this->assertSame( 'Please pay $185.00 online.', Payments\sentence( $c ) );

		$rest->payment_complete();
		$this->assertSame( 'You have paid $185.00.', Payments\sentence( $c ) );
		$this->assertSame( 0, Settlement\open_payments( 'commission' ) );
	}

	public function test_a_deposit_on_its_way_is_not_asked_for_again(): void {
		$c = $this->accepted( [], 50.0 );
		$this->only_shop_order()->update_status( 'on-hold' );
		Store\set_status( $c['id'], 'in_progress' );
		$c = Store\set_status( $c['id'], 'complete' );

		$this->assertTrue( $this->only_shop_order()->has_status( 'on-hold' ) );
		$this->assertSame(
			'We are waiting for your payment of $92.50 to arrive. $92.50 is left to pay, and we will be in touch about it.',
			Payments\sentence( $c )
		);

		$this->only_shop_order()->payment_complete();
		$this->sign_in( 'editor' );
		$this->assertTrue( $this->act( $c, 'send_link', 'later' )->get_data()['emailed'] );
		$this->assertSame( '92.5', end( WC_Order::$all )->get_total() );
	}

	public function test_the_deposit_comes_first(): void {
		$c = $this->accepted( [], 50.0 );
		$this->sign_in( 'editor' );

		$this->assertSame( 409, $this->act( $c, 'send_link', 'later' )->get_status() );
		$this->assertSame( 409, $this->act( $c, 'in_person', 'later' )->get_status() );
		$this->only_shop_order();
		$this->assertStringContainsString( '$92.50 balance: due when finished', $this->quote_cell( $c ) );
	}

	public function test_the_rest_can_be_handed_over(): void {
		$c       = $this->accepted( [], 50.0 );
		$deposit = $this->only_shop_order();
		$deposit->payment_complete();
		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertStringContainsString( '$92.50 up front: paid online', $this->quote_cell( $c ) );
		$this->assertStringContainsString( '$92.50 balance: not paid', $this->quote_cell( $c ) );

		$this->sign_in( 'editor' );
		$this->assertSame( 409, $this->act( $c, 'in_person', 'now' )->get_status(), 'A screen left open from before the deposit was paid.' );
		$this->assertSame( 200, $this->act( $c, 'in_person', 'later' )->get_status() );
		$this->assertSame( 409, $this->act( $c, 'in_person', 'later' )->get_status(), 'Once is enough.' );

		$this->assertTrue( end( WC_Order::$all )->has_status( 'cancelled' ), 'The link is dead.' );
		$this->assertTrue( $deposit->has_status( 'processing' ), 'The only order left to finish.' );
		$this->assertStringContainsString( '$92.50 balance: paid in person', $this->quote_cell( $c ) );
		$this->assertStringNotContainsString( 'pkit-payment-action', $this->quote_cell( $c ) );
	}

	public function test_the_rest_can_be_asked_for_before_it_is_finished(): void {
		$c = $this->accepted( [], 50.0 );
		$this->only_shop_order()->payment_complete();
		$c = $this->fresh( $c );
		$this->sign_in( 'editor' );
		$this->mail = [];

		$sent = $this->act( $c, 'send_link', 'later' )->get_data();
		$this->assertSame( $this->pay_url(), $sent['pay_url'] );
		$this->assertStringContainsString( 'You have paid $92.50. Please pay the other $92.50 online.', $this->mail_to( 'dana@example.com' ) );

		Store\set_status( $c['id'], 'complete' );
		$this->assertCount( 2, WC_Order::$all, 'The same link, or they could pay twice.' );
	}

	public function test_cancelling_after_the_deposit_kills_only_what_is_unpaid(): void {
		$c       = $this->accepted( [], 50.0 );
		$deposit = $this->only_shop_order();
		$deposit->payment_complete();
		$this->sign_in( 'editor' );
		$this->act( $this->fresh( $c ), 'send_link', 'later' );
		$c = Store\set_status( $c['id'], 'cancelled' );

		$this->assertTrue( $deposit->has_status( 'processing' ) );
		$this->assertTrue( end( WC_Order::$all )->has_status( 'cancelled' ) );
		$this->assertSame( 'You had already made a payment for this, so we will be in touch about it.', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'Payment of $92.50: paid online', $this->quote_cell( $c ) );
		$this->assertStringNotContainsString( 'balance', $this->quote_cell( $c ) );
	}

	public function test_a_shop_that_cannot_charge_at_the_end_says_so_and_recovers(): void {
		$c = $this->accepted( [], 50.0 );
		$this->only_shop_order()->payment_complete();
		update_option( 'stand_in_gateways', [] );
		$c = Store\set_status( $c['id'], 'complete' );

		$this->assertSame( 'You have paid $92.50. $92.50 is left to pay, and we will be in touch about it.', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'no online payment method', $this->quote_cell( $c ) );
		$this->sign_in( 'editor' );
		$this->assertSame( 409, $this->act( $c, 'send_link', 'later' )->get_status() );

		update_option( 'stand_in_gateways', [ 'bacs' ] );
		$this->assertSame( 200, $this->act( $c, 'send_link', 'later' )->get_status() );
		$this->assertStringNotContainsString( 'no online payment method', $this->quote_cell( $c ) );
	}

	public function test_an_old_problem_is_not_given_as_the_reason_for_the_rest(): void {
		update_option( 'stand_in_gateways', [] );
		$c = $this->accepted( [], 50.0 );
		$this->assertStringContainsString( 'no online payment method', $this->quote_cell( $c ) );
		$this->sign_in( 'editor' );
		$this->act( $c, 'in_person' );

		$this->assertStringNotContainsString( 'no online payment method', $this->quote_cell( $this->fresh( $c ) ) );
	}

	public function test_without_a_shop_the_terms_are_still_told(): void {
		remove_all_filters( 'pkit_commission_payment' );
		remove_all_actions( 'pkit_commission_accepted', 5 );
		$terms = 'A deposit of $92.50 is due before work starts, and the other $92.50 when the piece is finished.';

		$quote = $this->quoted( [], 50.0 );
		$this->assertSame( $terms, Payments\sentence( $quote ) );
		$this->assertStringContainsString( $terms, $this->mail_to( 'dana@example.com' ) );
		$this->assertStringContainsString( '$92.50 up front', get_echo( 'ProducerKit\\Commissions\\Admin\\render_terms', [ $quote ] ) );
		$c = Store\set_status( $quote['id'], 'accepted', true );
		$this->assertSame( $terms . ' We will be in touch about payment and timing.', Payments\sentence( $c ) );
		$this->assertStringContainsString( '$92.50 up front', get_echo( 'ProducerKit\\Commissions\\Admin\\render_terms', [ $c ] ) );

		$this->assertSame( '$185.00 is due when the piece is finished.', Payments\sentence( $this->quoted( [], 0.0 ) ) );
		$this->assertSame( '', Payments\sentence( $this->quoted() ) );
	}

	/** @dataProvider asked_up_front */
	public function test_what_can_be_asked_for_up_front( ?float $deposit, string $kind, ?float $stored ): void {
		$quote = $this->quoted( [], $deposit, $kind );

		$this->assertSame( $stored, $quote['quoted_deposit'] );
		$split = Payments\split_price( $quote );
		$this->assertSame( 185.0, $split['now'] + $split['later'], 'The two always make the price.' );
	}

	public static function asked_up_front(): array {
		return [
			'unsaid'                 => [ null, 'percent', null ],
			'all of it'              => [ 100.0, 'percent', null ],
			'half'                   => [ 50.0, 'percent', 92.5 ],
			'a third'                => [ 33.3, 'percent', 61.61 ],
			'none'                   => [ 0.0, 'percent', 0.0 ],
			'an amount'              => [ 60.0, 'fixed', 60.0 ],
			'the price as an amount' => [ 185.0, 'fixed', null ],
		];
	}

	/** @dataProvider too_much */
	public function test_more_than_the_price_is_refused( float $deposit, string $kind ): void {
		$c = $this->quoted();

		$this->assertSame( 'invalid_deposit', Store\send_quote( $c['id'], 185.0, '', '', $deposit, $kind )->get_error_code() );
		$this->assertSame( $c['quote_token'], Store\get( $c['id'] )['quote_token'], 'The quote they have still stands.' );
	}

	public static function too_much(): array {
		return [
			'over 100%'       => [ 150.0, 'percent' ],
			'over the price'  => [ 185.01, 'fixed' ],
			'less than none'  => [ -5.0, 'percent' ],
			'an amount below' => [ -5.0, 'fixed' ],
		];
	}

	public function test_a_revised_quote_for_the_whole_price_drops_the_deposit(): void {
		$c = $this->quoted( [], 50.0 );

		$this->assertNull( Store\send_quote( $c['id'], 200.0 )['quoted_deposit'] );
	}

	/** @dataProvider requests */
	public function test_the_quote_form_sends_a_deposit( array $sent, int $status, ?float $stored, mixed $usual ): void {
		$c = $this->quoted( [], 10.0 );
		$this->sign_in( 'editor' );
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$c['id']}/quote" );
		$request->set_body_params( [ 'price' => '185' ] + $sent );

		$this->assertSame( $status, rest_do_request( $request )->get_status() );
		$this->assertSame( $stored, $this->fresh( $c )['quoted_deposit'] );
		$this->assertEquals( $usual, get_option( 'pkit_commission_deposit_percent' ), 'What the next quote starts at.' );
	}

	public static function requests(): array {
		return [
			'a share'            => [ [ 'deposit' => '40' ], 200, 74.0, 40.0 ],
			'an amount'          => [
				[
					'deposit'      => '60.50',
					'deposit_kind' => 'fixed',
				],
				200,
				60.5,
				false,
			],
			'nothing said'       => [ [], 200, null, false ],
			'not a number'       => [ [ 'deposit' => 'half' ], 400, 18.5, false ],
			'not a kind'         => [
				[
					'deposit'      => '40',
					'deposit_kind' => 'apples',
				],
				400,
				18.5,
				false,
			],
			'more than there is' => [ [ 'deposit' => '140' ], 400, 18.5, false ],
		];
	}

	/** @dataProvider form_starts */
	public function test_the_form_starts_from_the_last_quote( ?float $deposit, string $kind, float $value, string $as ): void {
		$quote = $this->quoted( [], $deposit, $kind );

		$this->assertSame(
			[
				'kind'   => $as,
				'value'  => $value,
				'stages' => [],
			],
			ProducerKit\Commissions\Stages\typed( $quote )
		);
	}

	public static function form_starts(): array {
		return [
			'the whole price'   => [ null, 'percent', 100.0, 'percent' ],
			'a share'           => [ 40.0, 'percent', 40.0, 'percent' ],
			'nothing'           => [ 0.0, 'percent', 0.0, 'percent' ],
			'an amount'         => [ 60.0, 'fixed', 60.0, 'fixed' ],
			'an amount, a half' => [ 92.5, 'fixed', 50.0, 'percent' ],
		];
	}

	public function test_the_first_quote_starts_from_what_is_usual(): void {
		$new = [
			'status'       => 'new',
			'quoted_price' => null,
		];
		$this->assertSame( 100.0, ProducerKit\Commissions\Stages\typed( $new )['value'] );
		update_option( 'pkit_commission_deposit_percent', 30.0 );
		$this->assertSame( 30.0, ProducerKit\Commissions\Stages\typed( $new )['value'] );
		update_option( 'pkit_commission_deposit_percent', 0.0 );
		$this->assertSame( 0.0, ProducerKit\Commissions\Stages\typed( $new )['value'] );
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
		$this->assertSame( $this->pay_url(), Payments\for_customer( $c )['pay_url'] );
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
		$this->assertTrue( Payments\state( $c )['now']['in_person'] );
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
		$this->assertStringContainsString( 'already made a payment for this', Payments\sentence( $c ) );
		$this->assertStringContainsString( 'paid online', $this->quote_cell( $c ) );
	}

	public function test_payments_under_way_are_mentioned_before_switching_off(): void {
		$this->accepted();
		$done = $this->accepted();
		Store\set_status( $done['id'], 'cancelled' );

		$this->assertSame( 1, Settlement\open_payments( 'commission' ) );
		$this->assertSame( 0, Settlement\open_payments( 'preorder' ) );
		$this->assertStringContainsString( '1 accepted quote', implode( ProducerKit\Modules\open_payment_usage() ) );

		// Nothing up front, and then finished but still to be paid for.
		$last = $this->accepted( [], 0.0 );
		$this->assertSame( 2, Settlement\open_payments( 'commission' ) );
		Store\set_status( $last['id'], 'in_progress' );
		Store\set_status( $last['id'], 'complete' );
		$this->assertSame( 2, Settlement\open_payments( 'commission' ) );
		end( WC_Order::$all )->payment_complete();
		$this->assertSame( 1, Settlement\open_payments( 'commission' ) );

		$both = $this->accepted( [], 50.0 );
		end( WC_Order::$all )->payment_complete();
		Store\set_status( $both['id'], 'complete' );
		$this->assertSame( 2, Settlement\open_payments( 'commission' ), 'The deposit is in, the rest is not.' );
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
				'singular' => 'Inquiry',
				'plural'   => 'Inquiries',
			]
		);
		$c = $this->accepted(
			[
				'product_type' => 'bulk-honey',
				'budget_range' => '100-200',
				'deadline'     => '2027-03-05',
			]
		);

		$first = $this->mail_to( get_option( 'admin_email' ), 'New inquiry from Dana Rivers' );
		$this->assertStringContainsString( 'Bulk Honey', $first );
		$this->assertStringContainsString( '$100 – $200', $first );
		$this->assertStringContainsString( 'March 5, 2027', $first );
		$this->assertStringNotContainsString( 'bulk-honey', $first );

		$all = implode( array_column( $this->mail, 'message' ) ) . implode( array_column( $this->mail, 'subject' ) );
		$this->assertStringContainsString( 'your inquiry is confirmed', $all );
		$this->assertStringNotContainsStringIgnoringCase( 'your commission', $all );
		$this->assertStringContainsString( 'February 3, 2027', QuoteResponse\standing_html( $c ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private function quoted( array $more = [], ?float $deposit = null, string $kind = 'percent' ): array {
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
		Settlement\attach_product( $c['id'], $product );

		$quote = Store\send_quote( $c['id'], 185.0, '2027-02-03', '', $deposit, $kind );
		$this->assertIsArray( $quote );

		return $quote;
	}

	private function accepted( array $more = [], ?float $deposit = null ): array {
		$c = Store\set_status( $this->quoted( $more, $deposit )['id'], 'accepted', true );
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

	private function act( array $commission, string $action, string $which = 'now' ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$commission['id']}/payment" );
		$request->set_body_params(
			[
				'action' => $action,
				'which'  => $which,
			]
		);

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
