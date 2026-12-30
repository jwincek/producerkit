<?php
/**
 * Just enough of WooCommerce for the shop link to read a product.
 *
 * The suite runs without WooCommerce, and SettlementTest asserts as much, so
 * these stand in for the few calls ShopLink makes. They copy what the real
 * ones return, including the two that are easy to get wrong: a variable
 * product with nothing to offer gives false for a price, and a grouped or
 * external product is never "purchasable".
 *
 * Neither the WooCommerce class nor WC_Product_Simple is defined, because
 * those are what the plugin looks for to decide whether there is a shop.
 */

declare(strict_types=1);

if ( class_exists( 'WC_Product' ) ) {
	return;
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-ins, kept together so they can be read together.

class WC_Product {

	/** @param array<string, mixed> $data */
	public function __construct( protected int $id, protected array $data ) {}

	public function is_type( string|array $type ): bool {
		return in_array( $this->data['type'] ?? 'simple', (array) $type, true );
	}

	public function get_status(): string {
		return (string) get_post_status( $this->id );
	}

	public function get_post_password(): string {
		return (string) get_post( $this->id )->post_password;
	}

	public function get_permalink(): string {
		return 'https://shop.example/product/' . $this->id . '/';
	}

	public function get_price(): string {
		return (string) ( $this->data['price'] ?? '' );
	}

	public function get_price_suffix(): string {
		return (string) ( $this->data['suffix'] ?? '' );
	}

	public function is_in_stock(): bool {
		return (bool) ( $this->data['in_stock'] ?? true );
	}

	public function is_purchasable(): bool {
		return ! $this->is_type( [ 'grouped', 'external' ] ) && '' !== $this->get_price();
	}
}

class WC_Product_Variable extends WC_Product {

	public function get_variation_price( string $which, bool $for_display = false ): string|false {
		$prices = $this->data['prices'] ?? [];

		return $prices ? (string) ( 'min' === $which ? min( $prices ) : max( $prices ) ) : false;
	}

	public function get_price(): string {
		return (string) $this->get_variation_price( 'min' );
	}
}

function wc_get_product( int $id ): WC_Product|false {
	$data = get_post_meta( $id, '_stand_in', true );

	if ( ! is_array( $data ) ) {
		return false;
	}

	return 'variable' === ( $data['type'] ?? '' ) ? new WC_Product_Variable( $id, $data ) : new WC_Product( $id, $data );
}

function wc_price( float $price ): string {
	return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&#36;</span>' . number_format( $price, 2 ) . '</bdi></span>';
}

function wc_get_price_to_display( WC_Product $product ): float {
	return (float) $product->get_price();
}

function get_woocommerce_currency(): string {
	return 'CAD';
}
