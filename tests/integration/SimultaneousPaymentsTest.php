<?php
/**
 * Two people, or two tabs, dealing with the same payment at the same moment.
 *
 * A customer can pay any order that exists, so a request must never have two
 * that can be paid, and never one it does not know about.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use ProducerKit\Commissions\Portfolio;
use ProducerKit\Commissions\Store;
use ProducerKit\PreOrder\Orders;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\CommissionPayments;
use ProducerKit\WooCommerce\OrderSync;
use ProducerKit\WooCommerce\PreorderPayments;
use ProducerKit\WooCommerce\Settlement;

final class SimultaneousPaymentsTest extends WP_UnitTestCase {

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

		add_filter( 'pkit_commission_rate_limit', static fn (): int => 100 );
		add_filter( 'pre_wp_mail', '__return_true' );

		WC_Order::$all = [];
	}

	/* ── Two links asked for at once ──────────────────────────── */

	public function test_two_requests_for_the_rest_of_a_commission_share_one_order(): void {
		$c = $this->finished();

		$this->assertOneLink(
			'balance_order_id',
			static fn (): array|WP_Error => Checkout\balance_checkout( 'commission', $c['id'] )
		);

		$this->payable()[0]->payment_complete();
		$this->assertNotNull( Store\get( $c['id'] )['balance_settled_at'] );
	}

	public function test_two_requests_for_a_commissions_first_payment_share_one_order(): void {
		$c = $this->accepted( 50.0 );
		$this->payable()[0]->update_status( 'cancelled' );

		$this->assertOneLink(
			'wc_order_id',
			static fn (): array|WP_Error => Checkout\checkout_for_commission( $c['id'] )
		);

		$this->payable()[0]->payment_complete();
		$this->assertNotNull( Store\get( $c['id'] )['settled_at'] );
	}

	public function test_two_requests_for_the_balance_of_a_pre_order_share_one_order(): void {
		$order = $this->pre_order();

		$this->assertOneLink(
			'balance_order_id',
			static fn (): array|WP_Error => Checkout\balance_checkout( 'preorder', $order['id'] )
		);

		$this->payable()[0]->payment_complete();
		$this->assertNotNull( Settlement\get_split( 'preorder', $order['id'] )['balance_settled_at'] );
	}

	/** One after the other, the way balance_checkout() has always answered. */
	public function test_asking_again_for_the_first_payment_gives_the_same_link(): void {
		$c     = $this->accepted( 50.0 );
		$first = $this->payable()[0];
		$again = Checkout\checkout_for_commission( $c['id'] );

		$this->assertSame( $first->get_id(), $again['order_id'] );
		$this->assertCount( 1, WC_Order::$all );

		$first->payment_complete();
		$this->assertWPError( Checkout\checkout_for_commission( $c['id'] ) );
		$this->assertCount( 1, WC_Order::$all );
	}

	/* ── A link asked for while it is paid in person ──────────── */

	public function test_cash_taken_while_a_link_is_made_leaves_nothing_to_pay(): void {
		$c = $this->finished();
		$this->meanwhile(
			'balance_order_id',
			fn () => $this->assertTrue( Checkout\take_in_person( 'commission', $c['id'], 'later' ) )
		);

		$link = Checkout\balance_checkout( 'commission', $c['id'] );

		$this->assertWPError( $link );
		$this->assertSame( 'already_paid', $link->get_error_code() );
		$this->assertSame( [], $this->payable() );
	}

	/** It would read as the reason the rest has not been asked for. */
	public function test_already_paid_is_not_kept_as_a_problem(): void {
		$c = $this->accepted( 50.0 );
		$this->payable()[0]->update_status( 'cancelled' );
		$this->meanwhile(
			'wc_order_id',
			fn () => $this->assertTrue( Checkout\take_in_person( 'commission', $c['id'], 'now' ) )
		);

		$this->assertSame( 'already_paid', CommissionPayments\raise( $c )?->get_error_code() );
		$this->assertSame( '', Settlement\get_split( 'commission', $c['id'] )['problem'] );
		$this->assertSame( [], $this->payable() );
	}

	public function test_a_link_made_while_cash_is_taken_is_switched_off(): void {
		$c = $this->finished();
		$this->meanwhile(
			'balance_settled_at',
			fn () => $this->assertIsArray( Checkout\balance_checkout( 'commission', $c['id'] ) )
		);

		$this->assertTrue( Checkout\take_in_person( 'commission', $c['id'], 'later' ) );
		$this->assertSame( [], $this->payable() );
	}

	/* ── A link asked for while the request ends ──────────────── */

	public function test_a_request_cancelled_while_a_link_is_made_cannot_be_paid(): void {
		$c = $this->accepted( 50.0 );
		$this->payable()[0]->update_status( 'cancelled' );
		$this->meanwhile(
			'wc_order_id',
			fn () => $this->assertIsArray( Store\set_status( $c['id'], 'cancelled' ) )
		);

		$this->assertWPError( Checkout\checkout_for_commission( $c['id'] ) );
		$this->assertSame( [], $this->payable() );
	}

	public function test_a_pre_order_cancelled_while_a_link_is_made_cannot_be_paid(): void {
		$order = $this->pre_order();
		$this->meanwhile( 'balance_order_id', fn () => $this->assertTrue( Orders\cancel_order_by_token( $order['token'] ) ) );

		$this->assertWPError( Checkout\balance_checkout( 'preorder', $order['id'] ) );
		$this->assertSame( [], $this->payable() );
	}

	/** Finishing it asks for the full price, so a deposit link as well would be half of it again. */
	public function test_finishing_while_the_deposit_link_is_made_asks_once(): void {
		$c = $this->accepted( 50.0 );
		Store\set_status( $c['id'], 'in_progress' );
		$this->payable()[0]->update_status( 'cancelled' );
		$this->meanwhile(
			'wc_order_id',
			fn () => $this->assertIsArray( Store\set_status( $c['id'], 'complete' ) )
		);

		Checkout\checkout_for_commission( $c['id'] );

		$this->assertCount( 1, $this->payable() );
		$this->assertSame( '185', $this->payable()[0]->get_total() );
	}

	/* ── The product it is paid through ───────────────────────── */

	public function test_a_new_link_does_not_unlink_the_piece_from_its_request(): void {
		$c = $this->finished();
		Checkout\balance_checkout( 'commission', $c['id'] );

		$work = Portfolio\add( $c['id'] );
		$this->assertIsArray( $work );

		$this->payable()[0]->update_status( 'cancelled' );
		$this->assertIsArray( Checkout\balance_checkout( 'commission', $c['id'] ) );

		$this->assertSame( $work['id'], Portfolio\work( Store\get( $c['id'] ) )?->ID );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/** Ask twice, the second time while the first is about to save its order. */
	private function assertOneLink( string $column, callable $ask ): void {
		$other = null;
		$this->meanwhile(
			$column,
			static function () use ( $ask, &$other ): void {
				$other = $ask();
			}
		);

		$mine = $ask();

		$this->assertIsArray( $mine );
		$this->assertSame( $other, $mine, 'Both are told the same link.' );
		$this->assertCount( 1, $this->payable() );
		$this->assertSame( $mine['order_id'], $this->payable()[0]->get_id() );
	}

	/**
	 * Run something at the last moment before a column is written, once.
	 */
	private function meanwhile( string $column, callable $other ): void {
		$waiting = true;
		add_filter(
			'query',
			static function ( string $sql ) use ( $column, $other, &$waiting ): string {
				if ( $waiting && preg_match( "/^\s*UPDATE .*?SET .*?{$column}`? = .*?WHERE/s", $sql ) ) {
					$waiting = false;
					$other();
				}

				return $sql;
			}
		);
	}

	/** @return WC_Order[] */
	private function payable(): array {
		return array_values( array_filter( WC_Order::$all, static fn ( WC_Order $order ): bool => $order->needs_payment() ) );
	}

	/** A $185 commission, agreed, with this much of it asked for up front. */
	private function accepted( float $deposit ): array {
		$c = Store\create(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'description' => 'A heron at dusk, about 11 by 14.',
			]
		);
		$this->assertIsArray( $c );

		// See CommissionPaymentsTest: there is no real store to make it in.
		$product = (int) self::factory()->post->create( [ 'post_type' => 'product' ] );
		update_post_meta( $product, '_stand_in', [ 'price' => '185' ] );
		Settlement\attach_product( $c['id'], $product );

		$this->assertIsArray( Store\send_quote( $c['id'], 185.0, '2027-02-03', '', $deposit, 'percent' ) );
		$c = Store\set_status( $c['id'], 'accepted', true );
		$this->assertIsArray( $c );

		return $c;
	}

	/** One whose deposit is paid and whose piece is done, with no link for the rest yet. */
	private function finished(): array {
		$c = $this->accepted( 50.0 );
		$this->payable()[0]->payment_complete();
		$this->assertIsArray( Store\set_status( $c['id'], 'complete' ) );
		$this->payable()[0]->update_status( 'cancelled' );

		return $c;
	}

	/** A $200 pre-order with its $50 deposit paid. */
	private function pre_order(): array {
		$bees = (int) self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );
		update_post_meta( $bees, '_pkit_price', '$200' );
		update_post_meta( $bees, '_pkit_payment_mode', 'deposit' );
		update_post_meta( $bees, '_pkit_deposit_kind', 'fixed' );
		update_post_meta( $bees, '_pkit_deposit_value', 50 );

		$order = Orders\create_order(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'pickup_date' => wp_date( 'Y-m-d', time() + 3 * DAY_IN_SECONDS ),
				'items'       => [
					[
						'product_id' => $bees,
						'qty'        => 1,
					],
				],
			]
		);
		$this->assertIsArray( $order );
		$this->payable()[0]->payment_complete();

		return $order;
	}
}
