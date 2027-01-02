<?php
/**
 * A commission paid for in more than two goes.
 *
 * Each payment in between is asked for when the maker says so, and only once
 * the one before it is out of the way. However the job goes, the customer is
 * asked for the price and no more.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use ProducerKit\Commissions\Payments;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Stages;
use ProducerKit\Commissions\Store;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\CommissionPayments;
use ProducerKit\WooCommerce\OrderSync;
use ProducerKit\WooCommerce\PreorderPayments;
use ProducerKit\WooCommerce\Settlement;

final class StagedPaymentsTest extends WP_UnitTestCase {

	private const DESIGN = 'When the design is approved';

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

		remove_all_filters( 'pkit_commission_names' );
		add_filter( 'pkit_commission_rate_limit', static fn (): int => 100 );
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
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/* ── From the first payment to the last ───────────────────── */

	public function test_each_is_asked_for_in_its_turn(): void {
		$c = $this->accepted();
		$this->assertSame( [ 500.0 ], $this->totals() );
		$this->assertLines( $c, 'Please pay $500.00 online.', 'Up front: $500.00, due now', 'When the design is approved: $250.00', 'When it is finished: $250.00' );

		$this->newest()->payment_complete();
		$c = $this->fresh( $c );
		$this->assertSame( 'in_progress', $c['status'] );
		$this->assertSame( [ 500.0 ], $this->totals(), 'Nobody has said the design is approved.' );
		$this->assertLines( $c, 'Nothing is due right now.', 'Up front: $500.00, paid', 'When the design is approved: $250.00', 'When it is finished: $250.00' );

		$sent = $this->act( $c, 'send_link', 'stage-1' );
		$this->assertSame( 200, $sent->get_status() );
		$this->assertTrue( $sent->get_data()['emailed'] );
		$this->assertSame( [ 500.0, 250.0 ], $this->totals() );
		$this->assertSame( 'When the design is approved — Commission for Dana Rivers (of $1,000.00)', $this->newest()->items[0]->data['name'] );
		$this->assertSame( 'dana@example.com', $this->newest()->billing['email'] );
		$this->assertLines( $c, 'Please pay $250.00 online.', 'Up front: $500.00, paid', 'When the design is approved: $250.00, due now', 'When it is finished: $250.00' );
		$this->assertStringContainsString( $this->newest()->get_checkout_payment_url(), $this->last_mail() );

		$this->newest()->payment_complete();
		$this->assertLines( $c, 'Nothing is due right now.', 'Up front: $500.00, paid', 'When the design is approved: $250.00, paid', 'When it is finished: $250.00' );

		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( [ 500.0, 250.0, 250.0 ], $this->totals() );
		$this->assertLines( $c, 'Please pay $250.00 online.', 'Up front: $500.00, paid', 'When the design is approved: $250.00, paid', 'When it is finished: $250.00, due now' );
		$this->assertSame( 1, Settlement\open_payments( 'commission' ) );

		$this->newest()->payment_complete();
		$this->assertStringStartsWith( 'Nothing is left to pay.', Payments\sentence( $this->fresh( $c ) ) );
		$this->assertSame( 0, Settlement\open_payments( 'commission' ) );
	}

	/** Two links for one payment is how a customer pays twice. */
	public function test_asking_again_sends_the_same_link(): void {
		$c     = $this->started();
		$first = $this->act( $c, 'send_link', 'stage-1' )->get_data()['pay_url'];

		$this->assertSame( $first, $this->act( $c, 'send_link', 'stage-1' )->get_data()['pay_url'] );
		$this->assertCount( 2, WC_Order::$all );
	}

	public function test_a_link_cancelled_in_the_shop_is_replaced(): void {
		$c   = $this->started();
		$old = $this->act( $c, 'send_link', 'stage-1' )->get_data()['pay_url'];
		$this->newest()->update_status( 'cancelled' );
		$this->assertStringStartsWith( 'Nothing is due right now.', Payments\sentence( $c ) );

		$this->assertNotSame( $old, $this->act( $c, 'send_link', 'stage-1' )->get_data()['pay_url'] );
		$this->newest()->payment_complete();
		$this->assertSame( 'paid', $this->state( $c )['stages']['stage-1']['status'] );
	}

	/** @dataProvider out_of_turn */
	public function test_only_what_is_owed_next_can_be_asked_for( string $which ): void {
		$c = $this->accepted(
			[
				50.0,
				[
					self::DESIGN               => 20.0,
					'When the pages are built' => 20.0,
				],
			]
		);

		$this->assertSame( 409, $this->act( $c, 'send_link', $which )->get_status() );
		$this->assertSame( 409, $this->act( $c, 'in_person', $which )->get_status() );
		$this->assertCount( 1, WC_Order::$all );
	}

	public static function out_of_turn(): array {
		return [
			'the next one' => [ 'stage-1' ],
			'one further'  => [ 'stage-2' ],
			'one too far'  => [ 'stage-3' ],
			'the last'     => [ 'later' ],
		];
	}

	public function test_a_payment_that_cannot_exist_is_refused(): void {
		$this->assertSame( 400, $this->act( $this->accepted(), 'send_link', 'stage-0' )->get_status() );
		$this->assertSame( 400, $this->act( $this->accepted(), 'send_link', 'stages' )->get_status() );
	}

	/** Its name is the customer's only word on it, and it comes from a form. */
	public function test_a_name_is_shown_as_it_was_written(): void {
		$name = 'After 100% of "Anna & Ben\'s" \\ order":7, café 🎨';
		$c    = $this->started( [ 50.0, [ $name => 25.0 ] ] );
		$this->act( $c, 'send_link', 'stage-1' );

		$this->assertSame( $name, $c['quoted_stages'][0]['name'] );
		$this->assertSame( $name, $this->state( $c )['stages']['stage-1']['name'] );
		$this->assertStringContainsString( $name . ': $250.00, due now', Payments\sentence( $c ) );
		$this->assertStringContainsString( esc_html( $name ), QuoteResponse\standing_html( $c ) );
		$this->assertNull( Settlement\find_by_order( 7 ) );

		$this->newest()->payment_complete();
		$this->assertSame( 'paid', $this->state( $c )['stages']['stage-1']['status'] );
	}

	/* ── What a quote may ask for ─────────────────────────────── */

	/** @dataProvider amounts */
	public function test_they_always_come_to_the_price( float $price, string $kind, float $deposit, array $asked, array $amounts ): void {
		$quote = $this->quoted( [ $deposit, $asked ], $price, $kind );
		$split = Payments\split_price( $quote );

		$this->assertSame( $amounts, [ $split['now'], ...array_column( $split['stages'], 'amount' ), $split['later'] ] );
		$this->assertSame( round( $price, 2 ), round( array_sum( $amounts ), 2 ) );
	}

	public static function amounts(): array {
		return [
			'quarters'                   => [ 1000.0, 'percent', 50.0, [ 'A' => 25.0 ], [ 500.0, 250.0, 250.0 ] ],
			'an odd cent'                => [ 10.03, 'percent', 50.0, [ 'A' => 25.0 ], [ 5.02, 2.5, 2.51 ] ],
			'nothing left for the end'   => [
				10.03,
				'percent',
				50.0,
				[
					'A' => 25.0,
					'B' => 25.0,
				],
				[ 5.02, 2.5, 2.51, 0.0 ],
			],
			'thirds that are not quite'  => [
				100.0,
				'percent',
				33.3,
				[
					'A' => 33.3,
					'B' => 33.4,
				],
				[ 33.3, 33.3, 33.4, 0.0 ],
			],
			'a sum that is a hair short' => [ 185.0, 'percent', 0.1, [ 'A' => 9.2 ], [ 0.19, 17.02, 167.79 ] ],
			'nothing up front'           => [ 400.0, 'percent', 0.0, [ 'A' => 50.0 ], [ 0.0, 200.0, 200.0 ] ],
			'money'                      => [ 400.0, 'fixed', 100.0, [ 'A' => 99.99 ], [ 100.0, 99.99, 200.01 ] ],
			'money, all of it'           => [ 0.3, 'fixed', 0.1, [ 'A' => 0.2 ], [ 0.1, 0.2, 0.0 ] ],
			'as many as there can be'    => [
				600.0,
				'percent',
				50.0,
				[
					'A' => 10.0,
					'B' => 10.0,
					'C' => 10.0,
					'D' => 10.0,
				],
				[ 300.0, 60.0, 60.0, 60.0, 60.0, 60.0 ],
			],
		];
	}

	/** @dataProvider refused */
	public function test_a_quote_that_does_not_add_up_is_refused( array $sent, string $says ): void {
		$c        = $this->quoted( null );
		$response = $this->send( $c, $sent );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( $says, $response->get_data()['message'] );
		$this->assertSame( $c['quote_token'], Store\get( $c['id'] )['quote_token'], 'The quote they have still stands.' );
		$this->assertArrayNotHasKey( 'stages', (array) get_option( 'pkit_commission_terms', [] ) );
	}

	public static function refused(): array {
		$stage = static fn ( string $name, float $amount ): array => compact( 'name', 'amount' );

		return [
			'more than the price'   => [
				[
					'deposit' => 50,
					'stages'  => [ $stage( 'A', 30 ), $stage( 'B', 30 ) ],
				],
				'more than the price',
			],
			'more, in money'        => [
				[
					'deposit'      => 500,
					'deposit_kind' => 'fixed',
					'stages'       => [ $stage( 'A', 500.01 ) ],
				],
				'more than the price',
			],
			'one without a name'    => [
				[
					'deposit' => 50,
					'stages'  => [ $stage( ' ', 25 ) ],
				],
				'when each payment is due',
			],
			'one without an amount' => [
				[
					'deposit' => 50,
					'stages'  => [ $stage( 'A', 0 ) ],
				],
				'how much each payment is',
			],
			'one below nothing'     => [
				[
					'deposit' => 50,
					'stages'  => [ $stage( 'A', -5 ), $stage( 'B', 20 ) ],
				],
				'how much each payment is',
			],
			'less than a cent'      => [
				[
					'deposit' => 50,
					'stages'  => [ $stage( 'A', 0.0001 ) ],
				],
				'how much each payment is',
			],
			'nothing said up front' => [ [ 'stages' => [ $stage( 'A', 25 ) ] ], 'how much is due up front' ],
			'too many'              => [
				[
					'deposit' => 50,
					'stages'  => array_fill( 0, 5, $stage( 'A', 5 ) ),
				],
				'',
			],
			'not payments at all'   => [
				[
					'deposit' => 50,
					'stages'  => [ 'A' ],
				],
				'',
			],
		];
	}

	/** An agent's words come straight to the store, past the route's checks. */
	public function test_too_many_are_refused_however_they_are_sent(): void {
		$c = $this->quoted( null );

		$this->assertSame(
			'invalid_stages',
			$this->quote(
				$c['id'],
				[
					50.0,
					[
						'A' => 1.0,
						'B' => 1.0,
						'C' => 1.0,
						'D' => 1.0,
						'E' => 1.0,
					],
				]
			)->get_error_code()
		);
	}

	public function test_quoting_again_replaces_them_all(): void {
		$c = $this->quoted();

		$this->assertSame( [], $this->quote( $c['id'], null )['quoted_stages'] );
		$this->assertNull( Store\get( $c['id'] )['quoted_stages'] );
	}

	/* ── Without a first or a last ────────────────────────────── */

	public function test_nothing_up_front_waits_for_the_maker(): void {
		$c = $this->quoted( [ 0.0, [ self::DESIGN => 50.0 ] ] );
		$this->assertLines( $c, 'Nothing is due when you accept.', 'When the design is approved: $500.00', 'When it is finished: $500.00' );

		$c = Store\set_status( $c['id'], 'accepted', true );
		$this->assertSame( [], WC_Order::$all );
		$this->assertLines( $c, 'Nothing is due right now.', 'When the design is approved: $500.00', 'When it is finished: $500.00' );

		$this->act( $c, 'send_link', 'stage-1' );
		$this->newest()->payment_complete();
		$this->assertSame( 'in_progress', $this->fresh( $c )['status'], 'Being paid means there is work to do.' );
	}

	public function test_when_the_last_one_is_paid_finishing_asks_for_nothing(): void {
		$c = $this->started( [ 50.0, [ 'Before the files are handed over' => 50.0 ] ] );
		$this->act( $c, 'send_link', 'stage-1' );
		$this->newest()->payment_complete();
		$this->assertStringStartsWith( 'Nothing is left to pay.', Payments\sentence( $c ) );

		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( [ 500.0, 500.0 ], $this->totals() );
		$this->assertNull( $this->state( $c )['later'] );
		$this->assertSame( 0, Settlement\open_payments( 'commission' ) );
	}

	/* ── Finished sooner than that ────────────────────────────── */

	public function test_finishing_asks_once_for_all_that_was_not_asked_for(): void {
		$c = Store\set_status( $this->started()['id'], 'complete' );

		$this->assertSame( [ 500.0, 500.0 ], $this->totals() );
		$this->assertLines( $c, 'You have paid $500.00. Please pay the other $500.00 online.' );

		$this->newest()->payment_complete();
		$this->assertStringEndsWith( 'Nothing is left to pay.', Payments\sentence( $this->fresh( $c ) ) );
		$this->assertSame( 0, Settlement\open_payments( 'commission' ) );
	}

	public function test_finishing_withdraws_a_link_to_ask_for_everything(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		$asked = $this->newest();
		$c     = Store\set_status( $c['id'], 'complete' );

		$this->assertTrue( $asked->has_status( 'cancelled' ) );
		$this->assertSame( [ 500.0 ], array_values( array_map( static fn ( WC_Order $order ): float => (float) $order->get_total(), $this->payable() ) ) );
		$this->assertStringContainsString( 'Please pay the other $500.00 online.', Payments\sentence( $c ) );
	}

	public function test_finishing_before_anything_is_paid_asks_for_the_price(): void {
		$c = $this->accepted();
		Store\set_status( $c['id'], 'in_progress' );
		Store\set_status( $c['id'], 'complete' );

		$this->assertCount( 1, $this->payable() );
		$this->assertSame( '1000', $this->payable()[0]->get_total() );
	}

	/** They have the link, and it is for the right amount. */
	public function test_the_only_link_left_stays_good(): void {
		$c = $this->started( [ 50.0, [ self::DESIGN => 50.0 ] ] );
		$this->act( $c, 'send_link', 'stage-1' );
		$asked = $this->newest();
		$c     = Store\set_status( $c['id'], 'complete' );

		$this->assertSame( [ $asked ], $this->payable() );
		$this->assertStringContainsString( '$500.00, due now', Payments\sentence( $c ) );
		$this->assertSame( 1, Settlement\open_payments( 'commission' ) );
	}

	public function test_money_on_its_way_is_not_asked_for_again(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		$this->newest()->update_status( 'on-hold' );
		$this->assertLines( $c, 'We are waiting for your payment of $250.00 to arrive.', 'Up front: $500.00, paid', 'When the design is approved: $250.00, on its way', 'When it is finished: $250.00' );
		$this->assertSame( 409, $this->act( $c, 'send_link', 'stage-1' )->get_status() );

		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( [], $this->payable() );
		$this->newest()->payment_complete();

		$this->act( $c, 'send_link', 'later' );
		$this->assertSame( [ 500.0, 250.0, 250.0 ], $this->totals() );
	}

	/* ── Cash, refunds and calling it off ─────────────────────── */

	public function test_cash_for_one_switches_its_link_off(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		$this->assertSame( 200, $this->act( $c, 'in_person', 'stage-1' )->get_status() );

		$this->assertTrue( $this->newest()->has_status( 'cancelled' ) );
		$this->assertTrue( $this->state( $c )['stages']['stage-1']['in_person'] );
		$this->assertStringContainsString( '$250.00, When the design is approved: paid in person', $this->cell( $c ) );
		$this->assertSame( 409, $this->act( $c, 'in_person', 'stage-1' )->get_status(), 'Once is enough.' );

		Store\set_status( $c['id'], 'complete' );
		$this->assertSame( '250', $this->payable()[0]->get_total() );
	}

	public function test_cash_can_be_taken_for_every_one_of_them(): void {
		update_option( 'stand_in_gateways', [] );
		$c = $this->accepted();
		foreach ( [ 'now', 'stage-1' ] as $which ) {
			$this->assertSame( 200, $this->act( $c, 'in_person', $which )->get_status() );
		}
		$c = Store\set_status( $c['id'], 'complete' );
		$this->assertSame( 200, $this->act( $c, 'in_person', 'later' )->get_status() );

		$this->assertStringStartsWith( 'Nothing is left to pay.', Payments\sentence( $this->fresh( $c ) ) );
		$this->assertSame( [], WC_Order::$all );
	}

	public function test_a_refund_is_noticed(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		$this->newest()->payment_complete();
		$this->newest()->update_status( 'refunded' );

		$this->assertStringContainsString( 'When the design is approved: $250.00, cancelled or refunded', Payments\sentence( $c ) );
		$this->assertSame( 409, $this->act( $c, 'send_link', 'stage-1' )->get_status() );
	}

	public function test_cancelling_switches_every_link_off(): void {
		$c = $this->accepted( [ 0.0, [ self::DESIGN => 50.0 ] ] );
		$this->act( $c, 'send_link', 'stage-1' );
		$c = Store\set_status( $c['id'], 'cancelled' );

		$this->assertSame( [], $this->payable() );
		$this->assertNull( Payments\state( $c ) );
	}

	public function test_cancelling_after_one_was_paid_gives_nothing_back_by_itself(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		$this->newest()->payment_complete();
		$c = Store\set_status( $c['id'], 'cancelled' );

		$this->assertStringContainsString( 'already made a payment for this', Payments\sentence( $c ) );
		$this->assertStringContainsString( '$250.00, When the design is approved: paid online', $this->cell( $c ) );
		$this->assertStringNotContainsString( 'balance', $this->cell( $c ) );
	}

	/* ── Two things at once ───────────────────────────────────── */

	public function test_two_requests_for_a_link_share_one_order(): void {
		$c     = $this->started();
		$ask   = static fn (): array|WP_Error => Checkout\part_checkout( 'commission', $c['id'], 'stage-1' );
		$other = null;
		$this->meanwhile(
			function () use ( $ask, &$other ): void {
				$other = $ask();
			}
		);
		$mine = $ask();

		$this->assertIsArray( $other, 'The other request never happened.' );
		$this->assertSame( $other, $mine );
		$this->assertCount( 1, $this->payable() );
		$this->payable()[0]->payment_complete();
		$this->assertSame( 'paid', $this->state( $c )['stages']['stage-1']['status'] );
	}

	/** @dataProvider meanwhiles */
	public function test_a_link_is_not_made_for_what_is_settled_meanwhile( string $what, float $still_owed ): void {
		$c = $this->started();
		$this->meanwhile(
			fn () => 'cash' === $what
				? Checkout\take_in_person( 'commission', $c['id'], 'stage-1' )
				: Store\set_status( $c['id'], $what )
		);
		$this->assertWPError( Checkout\part_checkout( 'commission', $c['id'], 'stage-1' ) );

		$this->assertSame( $still_owed, (float) array_sum( array_map( static fn ( WC_Order $order ): float => (float) $order->get_total(), $this->payable() ) ) );
	}

	public static function meanwhiles(): array {
		return [
			'paid in person' => [ 'cash', 0.0 ],
			'cancelled'      => [ 'cancelled', 0.0 ],
			'finished'       => [ 'complete', 500.0 ],
		];
	}

	/** They share a column, so the one written second must not undo the first. */
	public function test_two_different_ones_changed_at_once_are_both_kept(): void {
		$c = $this->started(
			[
				50.0,
				[
					'A' => 10.0,
					'B' => 10.0,
				],
			]
		);
		$this->meanwhile( static fn () => Settlement\mark_stage_settled( 'commission', $c['id'], 'stage-2', Settlement\DIRECT ) );

		$this->assertTrue( Settlement\mark_stage_settled( 'commission', $c['id'], 'stage-1' ) );
		$stages = Settlement\get_split( 'commission', $c['id'] )['stages'];
		$this->assertSame( [ 'wc', 'direct' ], array_column( $stages, 'method' ) );
		$this->assertFalse( Settlement\mark_stage_settled( 'commission', $c['id'], 'stage-1', Settlement\DIRECT ), 'Once is enough.' );
		$this->assertFalse( Settlement\mark_stage_settled( 'commission', $c['id'], 'stage-3' ) );
	}

	/** Asking for the first payment again must not forget the ones that were made. */
	public function test_they_are_recorded_once(): void {
		$c = $this->accepted();
		Settlement\mark_stage_settled( 'commission', $c['id'], 'stage-1' );
		CommissionPayments\raise( $c );

		$this->assertNotNull( Settlement\get_split( 'commission', $c['id'] )['stages']['stage-1']['settled_at'] );
	}

	/* ── The shop's own orders and emails ─────────────────────── */

	public function test_only_the_newest_paid_order_is_left_to_finish(): void {
		$c = $this->started();
		$this->act( $c, 'send_link', 'stage-1' );
		[ $first, $second ] = array_values( WC_Order::$all );
		$second->payment_complete();

		$this->assertTrue( $first->has_status( 'completed' ) );
		$this->assertTrue( $second->has_status( 'processing' ) );
		$this->assertFalse( CommissionPayments\not_for_a_deposit( true, $first ), 'Nothing is on its way to them yet.' );
		$this->assertTrue( CommissionPayments\not_for_a_deposit( true, $second ) );

		Store\set_status( $c['id'], 'complete' );
		$this->newest()->payment_complete();
		$this->assertTrue( $second->has_status( 'completed' ) );
		$this->assertFalse( CommissionPayments\not_for_a_deposit( true, $second ) );
		$this->assertTrue( CommissionPayments\not_for_a_deposit( true, $this->newest() ) );
	}

	public function test_others_hear_about_each_payment(): void {
		$heard = [];
		add_action(
			'pkit_request_stage_settled',
			static function ( ...$said ) use ( &$heard ): void {
				$heard[] = $said;
			},
			10,
			4
		);
		$c = $this->started(
			[
				50.0,
				[
					'A' => 10.0,
					'B' => 10.0,
				],
			]
		);
		$this->act( $c, 'send_link', 'stage-1' );
		$order = $this->newest();
		$order->payment_complete();
		$order->update_status( 'completed' );
		$this->act( $c, 'in_person', 'stage-2' );

		$this->assertSame(
			[
				[ 'commission', $c['id'], $order->get_id(), 'stage-1' ],
				[ 'commission', $c['id'], 0, 'stage-2' ],
			],
			$heard
		);
	}

	/* ── What everyone reads ──────────────────────────────────── */

	public function test_the_quote_lists_them_before_it_is_accepted(): void {
		$c    = $this->quoted();
		$says = [ 'If you accept, you go on to pay $500.00 online.', 'Up front: $500.00', 'When the design is approved: $250.00', 'When it is finished: $250.00' ];

		$this->assertLines( $c, ...$says );
		foreach ( [ QuoteResponse\confirmation_html( $c['quote_token'], $c ), $this->last_mail() ] as $page ) {
			$this->assertStringContainsString( implode( '<br>', $says ), $this->one_kind_of_break( $page ) );
		}
		$this->assertSame( [], WC_Order::$all );
	}

	public function test_staff_see_how_each_stands_and_what_to_do_next(): void {
		$c = $this->accepted();
		$this->assertStringContainsString( 'When the design is approved: $250.00. They are asked for it when you press Email payment link', implode( array_column( $this->mail, 'message' ) ) );

		$this->newest()->payment_complete();
		$cell = $this->cell( $c );
		$this->assertStringContainsString( '$500.00 up front: paid online', $cell );
		$this->assertStringContainsString( '$250.00, When the design is approved: not asked for yet', $cell );
		$this->assertStringContainsString( '$250.00 balance: due when finished', $cell );
		$this->assertStringContainsString( esc_attr( '{"which":"stage-1"}' ), $cell );

		$this->act( $c, 'send_link', 'stage-1' );
		$this->assertStringContainsString( '$250.00, When the design is approved: not paid', $this->cell( $c ) );
	}

	public function test_without_a_shop_the_terms_are_still_told(): void {
		remove_all_filters( 'pkit_commission_payment' );
		remove_all_actions( 'pkit_commission_accepted', 5 );
		$c    = $this->quoted();
		$list = [ 'This is how it is paid:', 'Up front: $500.00', 'When the design is approved: $250.00', 'When it is finished: $250.00' ];

		$this->assertLines( $c, ...$list );
		$this->assertStringContainsString( 'When the design is approved: $250.00', get_echo( 'ProducerKit\\Commissions\\Admin\\render_terms', [ $c ] ) );
		$c = Store\set_status( $c['id'], 'accepted', true );
		$this->assertLines( $c, ...[ ...$list, 'We will be in touch about payment and timing.' ] );
	}

	public function test_a_shop_that_cannot_charge_keeps_the_list_and_recovers(): void {
		update_option( 'stand_in_gateways', [] );
		$c = $this->accepted();
		$this->assertLines( $c, 'We will be in touch about payment.', 'Up front: $500.00', 'When the design is approved: $250.00', 'When it is finished: $250.00' );

		update_option( 'stand_in_gateways', [ 'bacs' ] );
		$this->act( $c, 'send_link', 'now' );
		$this->newest()->payment_complete();
		$this->assertSame( 200, $this->act( $c, 'send_link', 'stage-1' )->get_status() );
	}

	/* ── The form ─────────────────────────────────────────────── */

	public function test_the_form_sends_them_and_offers_the_same_next_time(): void {
		$c = $this->quoted( null );
		$this->send(
			$c,
			[
				'deposit'      => '50',
				'revisions'    => '2',
				'usage_rights' => 'Print and web',
				'stages'       => [
					[
						'name'   => ' ' . self::DESIGN . ' ',
						'amount' => '25',
					],
				],
			]
		);
		$stage = [
			'name'   => self::DESIGN,
			'amount' => 250.0,
		];
		$this->assertSame( [ $stage ], $this->fresh( $c )['quoted_stages'] );
		$this->assertSame( [ [ 'amount' => 25.0 ] + $stage ], array_map( static fn ( array $s ): array => [ 'amount' => (float) $s['amount'] ] + $s, Stages\usual() ) );

		// A small job without any says nothing about the next big one.
		$this->send( $c, [ 'revisions' => '1' ] );
		$this->assertCount( 1, Stages\usual() );
		$this->assertSame( 1, get_option( 'pkit_commission_terms' )['revisions'] );

		// And money was right for that price only.
		$this->send(
			$c,
			[
				'deposit'      => '50',
				'deposit_kind' => 'fixed',
				'stages'       => [ $stage ],
			]
		);
		$this->assertSame( '', Stages\usual()[0]['amount'] );
		$this->assertSame( 1, get_option( 'pkit_commission_terms' )['revisions'], 'The rest is not forgotten.' );
	}

	/** @dataProvider typed */
	public function test_quoting_again_starts_from_what_was_typed( float $price, array $asked, string $kind, array $again ): void {
		$typed = Stages\typed( $this->quoted( $asked, $price, $kind ) );

		$this->assertSame( $again, [ $typed['kind'], $typed['value'], ...array_column( $typed['stages'], 'amount' ) ] );
		$this->assertSame( array_keys( $asked[1] ), array_column( $typed['stages'], 'name' ) );
	}

	public static function typed(): array {
		return [
			'percentages'                     => [ 1000.0, [ 50.0, [ 'A' => 25.0 ] ], 'percent', [ 'percent', 50.0, 25.0 ] ],
			'percentages of an awkward price' => [
				10.03,
				[
					50.0,
					[
						'A' => 25.0,
						'B' => 25.0,
					],
				],
				'percent',
				[ 'percent', 50.0, 25.0, 25.0 ],
			],
			'money'                           => [ 1000.0, [ 333.0, [ 'A' => 100.0 ] ], 'fixed', [ 'fixed', 333.0, 100.0 ] ],
		];
	}

	public function test_a_new_quote_starts_without_any_and_can_add_the_usual_ones(): void {
		update_option(
			'pkit_commission_terms',
			[
				'stages' => [
					[
						'name'   => 'A "b"',
						'amount' => 25.0,
					],
				],
			]
		);
		$new                  = $this->request();
		$form                 = get_echo( 'ProducerKit\\Commissions\\Admin\\render_quote_form', [ $new, '$' ] );
		[ $shown, $template ] = explode( '<template>', $form );

		$this->assertStringNotContainsString( 'pkit-stage-name', $shown );
		$this->assertStringContainsString( 'pkit-add-stage', $shown );
		$this->assertStringContainsString( esc_attr( '[{"name":"A \"b\"","amount":25}]' ), $shown );
		$this->assertStringContainsString( 'pkit-stage-name', $template );

		$form = get_echo( 'ProducerKit\\Commissions\\Admin\\render_quote_form', [ $this->quoted(), '$' ] );
		$this->assertMatchesRegularExpression( '/pkit-stage-name.*value="When the design is approved".*pkit-stage-amount.*value="25".*<template>/s', $form );
	}

	public function test_an_agent_can_quote_in_stages(): void {
		$c      = $this->quoted( null );
		$result = wp_get_ability( 'producerkit/send-commission-quote' )->execute(
			[
				'id'      => $c['id'],
				'price'   => 1000,
				'deposit' => 50,
				'stages'  => [
					[
						'name'   => self::DESIGN,
						'amount' => 25,
					],
				],
			]
		);

		$this->assertIsArray( $result );
		$this->assertSame(
			[
				[
					'name'   => self::DESIGN,
					'amount' => 250.0,
				],
			],
			$this->fresh( $c )['quoted_stages']
		);
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private const USUAL = [ 50.0, [ self::DESIGN => 25.0 ] ];

	private function request(): array {
		$c = Store\create(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'description' => 'A site for the gallery.',
			]
		);
		$this->assertIsArray( $c );

		// See CommissionPaymentsTest: there is no real store to make it in.
		$product = (int) self::factory()->post->create( [ 'post_type' => 'product' ] );
		update_post_meta( $product, '_stand_in', [ 'price' => '1000' ] );
		Settlement\attach_product( $c['id'], $product );

		return $c;
	}

	/** @param array{0: float, 1: array<string, float>}|null $asked What is due up front, and then each in between by name. */
	private function quote( int $id, ?array $asked, float $price = 1000.0, string $kind = 'percent' ): array|WP_Error {
		$stages = [];
		foreach ( $asked[1] ?? [] as $name => $amount ) {
			$stages[] = compact( 'name', 'amount' );
		}

		return Store\send_quote( $id, $price, '', '', $asked[0] ?? null, $kind, [ 'stages' => $stages ] );
	}

	private function quoted( ?array $asked = self::USUAL, float $price = 1000.0, string $kind = 'percent' ): array {
		$quote = $this->quote( $this->request()['id'], $asked, $price, $kind );
		$this->assertIsArray( $quote );

		return $quote;
	}

	private function accepted( array $asked = self::USUAL ): array {
		$c = Store\set_status( $this->quoted( $asked )['id'], 'accepted', true );
		$this->assertIsArray( $c );

		return $c;
	}

	/** One whose first payment is in. */
	private function started( array $asked = self::USUAL ): array {
		$c = $this->accepted( $asked );
		$this->newest()->payment_complete();

		return $this->fresh( $c );
	}

	private function fresh( array $commission ): array {
		return Store\to_public( Store\get( $commission['id'] ) );
	}

	private function state( array $commission ): ?array {
		return Payments\state( $this->fresh( $commission ) );
	}

	private function newest(): WC_Order {
		return end( WC_Order::$all );
	}

	/** @return WC_Order[] */
	private function payable(): array {
		return array_values( array_filter( WC_Order::$all, static fn ( WC_Order $order ): bool => $order->needs_payment() ) );
	}

	/** @return float[] */
	private function totals(): array {
		return array_map( static fn ( WC_Order $order ): float => (float) $order->get_total(), array_values( WC_Order::$all ) );
	}

	private function assertLines( array $commission, string ...$lines ): void {
		$this->assertSame( $lines, explode( "\n", Payments\sentence( $this->fresh( $commission ) ) ) );
	}

	private function one_kind_of_break( string $html ): string {
		return (string) preg_replace( '#\s*<br\s*/?>\s*#', '<br>', $html );
	}

	private function last_mail(): string {
		return html_entity_decode( end( $this->mail )['message'] );
	}

	private function cell( array $commission ): string {
		return get_echo( 'ProducerKit\\Commissions\\Admin\\render_payment', [ $this->fresh( $commission ) ] );
	}

	private function act( array $commission, string $action, string $which ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$commission['id']}/payment" );
		$request->set_body_params( compact( 'action', 'which' ) );

		return rest_do_request( $request );
	}

	private function send( array $commission, array $sent ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$commission['id']}/quote" );
		$request->set_body_params( [ 'price' => '1000' ] + $sent );

		return rest_do_request( $request );
	}

	/** See SimultaneousPaymentsTest: do this just before the next write to the stages. */
	private function meanwhile( callable $other ): void {
		$waiting = true;
		add_filter(
			'query',
			static function ( string $sql ) use ( $other, &$waiting ): string {
				if ( $waiting && preg_match( '/^\s*UPDATE .*?SET stage_payments = /s', $sql ) ) {
					$waiting = false;
					$other();
				}

				return $sql;
			}
		);
	}
}
