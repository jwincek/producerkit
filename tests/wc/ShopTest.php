<?php
/**
 * What else the plugin does with the shop's own products and orders.
 *
 * One pass through each. The details are in tests/integration.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use ProducerKit\WooCommerce\CreateProduct;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\MakeList;
use ProducerKit\WooCommerce\ShopLink;

final class ShopTest extends StoreTestCase {

	public function test_a_linked_product_shows_the_shops_price(): void {
		[ $print ] = $this->print();
		$work      = $this->work( 'Heron Linocut', $print );

		$listing = ShopLink\listing( null, $work );

		$this->assertStringContainsString( '45', $listing['price'] );
		$this->assertStringContainsString( '65', $listing['price'] );
		$this->assertSame( get_permalink( $print ), $listing['url'] );
	}

	public function test_paid_orders_add_up_to_a_list_of_what_to_make(): void {
		[ , $small, $large ] = $this->print();

		$this->sell( [ [ $large, 2 ], [ $small, 1 ] ] )->payment_complete();
		$this->sell( [ [ $large, 1 ] ] )->payment_complete();
		$this->sell( [ [ $large, 9 ] ] );

		$rows = MakeList\read()['to_do'];
		$this->assertSame( [ 1, 3 ], array_column( $rows, 'count' ) );
		$this->assertStringContainsString( '11×14', implode( ' ', $rows[1]['options'] ) );

		$this->assertIsArray( MakeList\record( $rows[1]['items'], 3, 2, true ) );
		$list = MakeList\read();
		$this->assertSame( [ 1, 1 ], array_column( $list['to_do'], 'count' ) );
		$this->assertSame( [ 2 ], array_column( $list['made'], 'count' ) );
	}

	/** A commission or a pre-order is on its own screen, not on this list. */
	public function test_our_own_orders_are_not_on_the_list(): void {
		$this->order_for( 'commission', $this->commission(), 'now' )->payment_complete();

		$this->assertSame( [], MakeList\read()['to_do'] );
	}

	public function test_a_limited_edition_is_numbered_as_it_sells(): void {
		[ , , $large ] = $this->print();
		$product       = wc_get_product( $large );
		$this->assertSame( [], Editions\save( $product, '50', '1-3' ) );
		$product->save();
		$this->assertSame( 47, wc_get_product( $large )->get_stock_quantity() );

		$order = $this->sell( [ [ $large, 2 ] ] );
		$this->assertSame( [], $this->numbers( $order ), 'Not until it is paid for.' );

		$order->payment_complete();
		$this->assertSame( [ 4, 5 ], $this->numbers( $order ) );
		$this->assertSame( 45, wc_get_product( $large )->get_stock_quantity() );

		wc_get_order( $order->get_id() )->update_status( 'cancelled' );
		$this->assertSame( [], $this->numbers( $order ) );
		$this->assertSame( 47, wc_get_product( $large )->get_stock_quantity() );
		$this->assertSame( 4, Editions\left( $large )[0] );
	}

	public function test_a_new_product_copies_the_sizes_and_prices_of_another(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		[ $print ] = $this->print();
		$this->work( 'Heron Linocut', $print );
		$owl = $this->work( 'Barn Owl' );

		$made = CreateProduct\create( $owl, $print );
		$this->assertIsArray( $made );

		$copy = wc_get_product( $made['id'] );
		$this->assertSame( [ 'Barn Owl', 'draft', 'variable' ], [ $copy->get_name(), $copy->get_status(), $copy->get_type() ] );
		$this->assertSame(
			[
				'8×10'  => '45',
				'11×14' => '65',
			],
			array_reduce(
				array_map( 'wc_get_product', $copy->get_children() ),
				static fn ( array $sizes, WC_Product $size ): array => $sizes + [ $size->get_attributes()['size'] => $size->get_regular_price() ],
				[]
			)
		);
		$this->assertSame( $copy->get_id(), (int) get_post_meta( $owl, ShopLink\META, true ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/** @return int[] A print in the shop, then its 8×10 at $45 and its 11×14 at $65. */
	private function print(): array {
		$size = new WC_Product_Attribute();
		$size->set_name( 'Size' );
		$size->set_options( [ '8×10', '11×14' ] );
		$size->set_variation( true );
		$size->set_visible( true );

		$print = new WC_Product_Variable();
		$print->set_name( 'Heron Linocut' );
		$print->set_status( 'publish' );
		$print->set_attributes( [ $size ] );
		$ids = [ $print->save() ];

		foreach ( [
			'8×10'  => '45',
			'11×14' => '65',
		] as $name => $price ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $ids[0] );
			$variation->set_attributes( [ 'size' => $name ] );
			$variation->set_regular_price( $price );
			$ids[] = $variation->save();
		}

		WC_Product_Variable::sync( $ids[0] );

		return $ids;
	}

	private function work( string $title, int $shop_product = 0 ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_product',
				'post_title' => $title,
			]
		);
		if ( $shop_product ) {
			update_post_meta( $id, ShopLink\META, $shop_product );
		}

		return $id;
	}

	/** @param array<int, array{0: int, 1: int}> $lines Product ID and quantity. */
	private function sell( array $lines ): WC_Order {
		$order = wc_create_order();
		foreach ( $lines as [ $product, $qty ] ) {
			$order->add_product( wc_get_product( $product ), $qty );
		}
		$order->calculate_totals();
		$order->save();

		return $order;
	}

	/** @return int[] The edition numbers on an order's first line. */
	private function numbers( WC_Order $order ): array {
		$item = (int) array_key_first( wc_get_order( $order->get_id() )->get_items() );

		return Editions\held_by( [ $item ] )[ $item ]['numbers'] ?? [];
	}
}
