<?php
/**
 * What the tests against the real WooCommerce share.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

use ProducerKit\Commissions\Store;
use ProducerKit\PreOrder\Orders;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\Settlement;

abstract class StoreTestCase extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		add_filter( 'pkit_commission_rate_limit', static fn (): int => 100 );
		add_filter( 'pkit_preorder_rate_limit', static fn (): int => 100 );
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/** The order paying one part of a request, or null. */
	protected function order_for( string $type, int $id, string $which ): ?WC_Order {
		$order = wc_get_order( Settlement\order_id_for( Settlement\get_split( $type, $id ), $which ) );

		return $order instanceof WC_Order ? $order : null;
	}

	/** @return WC_Order[] Every order made for a request, whether or not it knows about it. */
	protected function orders_for( string $type, int $id ): array {
		return array_values(
			array_filter(
				wc_get_orders( [ 'limit' => -1 ] ),
				static fn ( $order ): bool => str_starts_with( $order->get_meta( Checkout\REQUEST_META ) . ':', "{$type}:{$id}:" )
			)
		);
	}

	/** @return int[] */
	protected function payable( string $type, int $id ): array {
		return array_values(
			array_map(
				static fn ( WC_Order $order ): int => $order->get_id(),
				array_filter( $this->orders_for( $type, $id ), static fn ( WC_Order $order ): bool => $order->needs_payment() )
			)
		);
	}

	/** Charge tax on everything: on top, as in the US, or already in the price, as in the UK. */
	protected function charge_tax( string $rate, bool $included = false ): void {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', $included ? 'yes' : 'no' );
		update_option( 'woocommerce_tax_display_shop', $included ? 'incl' : 'excl' );
		WC_Tax::_insert_tax_rate(
			[
				'tax_rate_country'  => '',
				'tax_rate_state'    => '',
				'tax_rate'          => $rate,
				'tax_rate_name'     => 'Tax',
				'tax_rate_priority' => 1,
				'tax_rate_compound' => 0,
				'tax_rate_shipping' => 0,
				'tax_rate_order'    => 1,
				'tax_rate_class'    => '',
			]
		);
		WC_Cache_Helper::invalidate_cache_group( 'taxes' );
	}

	/**
	 * An accepted commission, with this much of its price asked for up front.
	 *
	 * @param array<string, float> $stages And this much of it in between, by name.
	 */
	protected function commission( float $price = 185.0, float $up_front = 50.0, bool $taxed = true, array $stages = [] ): int {
		$c = Store\create(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'description' => 'A heron at dusk, about 11 by 14.',
			]
		);
		$this->assertIsArray( $c );

		$terms = [
			'charge_tax' => $taxed,
			'stages'     => array_map(
				static fn ( string $name, float $amount ): array => compact( 'name', 'amount' ),
				array_keys( $stages ),
				$stages
			),
		];
		$this->assertIsArray( Store\send_quote( $c['id'], $price, '', '', $up_front, 'percent', $terms ) );
		$this->assertIsArray( Store\set_status( $c['id'], 'accepted', true ) );

		return (int) $c['id'];
	}

	/** One for $200 each, $50 of it when ordered. */
	protected function bees( int $shop_product = 0 ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_product',
				'post_title' => 'Nucleus Colony',
			]
		);
		update_post_meta( $id, '_pkit_price', '$200' );
		update_post_meta( $id, '_pkit_payment_mode', 'deposit' );
		update_post_meta( $id, '_pkit_deposit_kind', 'fixed' );
		update_post_meta( $id, '_pkit_deposit_value', 50 );
		if ( $shop_product ) {
			update_post_meta( $id, \ProducerKit\WooCommerce\ShopLink\META, $shop_product );
		}

		return $id;
	}

	protected function pre_order( int $product, int $qty = 1 ): array {
		$order = Orders\create_order(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'pickup_date' => wp_date( 'Y-m-d', time() + 3 * DAY_IN_SECONDS ),
				'items'       => [
					[
						'product_id' => $product,
						'qty'        => $qty,
					],
				],
			]
		);
		$this->assertIsArray( $order );

		return $order;
	}

	protected function shop_product( string $price, array $stock = [] ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Heron Linocut' );
		$product->set_regular_price( $price );
		if ( $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock[0] );
		}
		$product->save();

		return $product;
	}
}
