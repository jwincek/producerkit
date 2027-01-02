<?php
/**
 * Two people, or two tabs, dealing with the same payment at the same moment.
 *
 * The same rules as SimultaneousPaymentsTest, on orders that really are saved,
 * found, paid and deleted by WooCommerce.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use ProducerKit\Commissions\Store;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Settlement;

final class ClashingPaymentsTest extends StoreTestCase {

	public function test_two_requests_for_a_first_payment_share_one_order_and_product(): void {
		// Accepted in a shop that could not take the money yet, so that
		// neither the order nor the product it is paid through exists.
		add_filter( 'woocommerce_payment_gateways', '__return_empty_array' );
		WC()->payment_gateways()->init();
		$id = $this->commission();
		remove_filter( 'woocommerce_payment_gateways', '__return_empty_array' );
		WC()->payment_gateways()->init();
		$this->assertSame( [], $this->orders_for( 'commission', $id ) );

		$this->assertOneOrder( 'commission', $id, 'wc_order_id', static fn (): array|WP_Error => Checkout\checkout_for_commission( $id ) );
		$this->assertNotNull( Settlement\get_split( 'commission', $id )['settled_at'] );
	}

	public function test_two_requests_for_its_product_share_one(): void {
		$id      = $this->commission();
		$product = (int) Store\get( $id )['wc_product_id'];
		wp_delete_post( $product, true );

		$other = 0;
		$this->meanwhile(
			'wc_product_id',
			static function () use ( $id, &$other ): void {
				$other = Checkout\product_for_commission( $id );
			}
		);
		$mine = Checkout\product_for_commission( $id );

		$this->assertGreaterThan( 0, $other );
		$this->assertSame( $other, $mine );
		$this->assertCount(
			1,
			get_posts(
				[
					'post_type'   => 'product',
					'post_status' => 'any',
					'numberposts' => -1,
				]
			)
		);
	}

	public function test_two_requests_for_the_rest_share_one_order(): void {
		$id = $this->finished();

		$this->assertOneOrder( 'commission', $id, 'balance_order_id', static fn (): array|WP_Error => Checkout\balance_checkout( 'commission', $id ) );
		$this->assertNotNull( Settlement\get_split( 'commission', $id )['balance_settled_at'] );
	}

	public function test_two_requests_for_a_pre_orders_balance_share_one_order(): void {
		$id = $this->pre_order( $this->bees() )['id'];
		$this->order_for( 'preorder', $id, 'now' )->payment_complete();

		$this->assertOneOrder( 'preorder', $id, 'balance_order_id', static fn (): array|WP_Error => Checkout\balance_checkout( 'preorder', $id ) );
		$this->assertNotNull( Settlement\get_split( 'preorder', $id )['balance_settled_at'] );
	}

	public function test_two_requests_for_a_payment_in_between_share_one_order(): void {
		$id = $this->under_way();

		$this->assertOneOrder( 'commission', $id, 'stage_payments', static fn (): array|WP_Error => Checkout\part_checkout( 'commission', $id, 'stage-1' ) );
		$this->assertNotNull( Settlement\get_split( 'commission', $id )['stages']['stage-1']['settled_at'] );
	}

	/** @dataProvider meanwhiles */
	public function test_a_payment_in_between_is_not_asked_for_twice( string $what, int $links ): void {
		$id = $this->under_way();
		$this->meanwhile(
			'stage_payments',
			static fn () => 'cash' === $what
				? Checkout\take_in_person( 'commission', $id, 'stage-1' )
				: Store\set_status( $id, $what )
		);

		$this->assertWPError( Checkout\part_checkout( 'commission', $id, 'stage-1' ) );
		$this->assertCount( $links, $this->payable( 'commission', $id ) );
	}

	/** @return array<string, array{0: string, 1: int}> */
	public function meanwhiles(): array {
		return [
			'paid in person meanwhile' => [ 'cash', 0 ],
			'cancelled meanwhile'      => [ 'cancelled', 0 ],
			'finished meanwhile'       => [ 'complete', 1 ],
		];
	}

	public function test_cash_taken_while_a_link_is_made_leaves_nothing_to_pay(): void {
		$id = $this->finished();
		$this->meanwhile( 'balance_order_id', fn () => $this->assertTrue( Checkout\take_in_person( 'commission', $id, 'later' ) ) );

		$this->assertWPError( Checkout\balance_checkout( 'commission', $id ) );
		$this->assertSame( [], $this->payable( 'commission', $id ) );
	}

	public function test_a_link_made_while_cash_is_taken_is_switched_off(): void {
		$id = $this->finished();
		$this->meanwhile( 'balance_settled_at', fn () => $this->assertIsArray( Checkout\balance_checkout( 'commission', $id ) ) );

		$this->assertTrue( Checkout\take_in_person( 'commission', $id, 'later' ) );
		$this->assertSame( [], $this->payable( 'commission', $id ) );
	}

	public function test_a_request_cancelled_while_a_link_is_made_cannot_be_paid(): void {
		$id = $this->commission();
		$this->order_for( 'commission', $id, 'now' )->update_status( 'cancelled' );
		$this->meanwhile( 'wc_order_id', fn () => $this->assertIsArray( Store\set_status( $id, 'cancelled' ) ) );

		$this->assertWPError( Checkout\checkout_for_commission( $id ) );
		$this->assertSame( [], $this->payable( 'commission', $id ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/** One whose first payment is in, with another to ask for before the last. */
	private function under_way(): int {
		$id = $this->commission( 1000.0, 50.0, true, [ 'When the design is approved' => 25.0 ] );
		$this->order_for( 'commission', $id, 'now' )->payment_complete();

		return $id;
	}

	/** One whose deposit is paid and whose piece is done, with no link for the rest yet. */
	private function finished(): int {
		$id = $this->commission();
		$this->order_for( 'commission', $id, 'now' )->payment_complete();
		Store\set_status( $id, 'complete' );
		$this->order_for( 'commission', $id, 'later' )->update_status( 'cancelled' );
		$this->assertSame( [], $this->payable( 'commission', $id ) );

		return $id;
	}

	/** Ask twice, the second time while the first is about to save its order, then pay. */
	private function assertOneOrder( string $type, int $id, string $column, callable $ask ): void {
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
		$this->assertSame( [ $mine['order_id'] ], $this->payable( $type, $id ) );

		wc_get_order( $mine['order_id'] )->payment_complete();
	}

	/** Run something at the last moment before a column is written, once. */
	private function meanwhile( string $column, callable $other ): void {
		$waiting = true;
		add_filter(
			'query',
			static function ( string $sql ) use ( $column, $other, &$waiting ): string {
				if ( $waiting && preg_match( "/^\s*UPDATE .*?pkit_.*?SET .*?{$column}`? = .*?WHERE/s", $sql ) ) {
					$waiting = false;
					$other();
				}

				return $sql;
			}
		);
	}
}
