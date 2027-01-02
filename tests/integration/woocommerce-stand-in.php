<?php
/**
 * Just enough of WooCommerce to read a product and to raise an order.
 *
 * The suite runs without WooCommerce, and SettlementTest asserts as much, so
 * these stand in for the few calls the plugin makes. They copy what the real
 * ones return, including the ones that are easy to get wrong: a variable
 * product with nothing to offer gives false for a price, a grouped or
 * external product is never "purchasable", and only a pending or failed order
 * can be paid for. A refund is counted in negative numbers.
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

	/** @var array<string, ?string> Meta waiting for a save. Null is one to delete. */
	private array $unsaved = [];

	/** @param array<string, mixed> $data */
	public function __construct( protected int $id, protected array $data ) {}

	/**
	 * Every setting that is only kept and handed back. One nobody set is what
	 * WooCommerce would say it is: nothing.
	 *
	 * @param mixed[] $args
	 */
	public function __call( string $name, array $args ): mixed {
		[ $verb, $prop ] = explode( '_', $name, 2 );

		if ( 'set' === $verb ) {
			$this->data[ $prop ] = $args[0];
			return null;
		}

		return $this->data[ $prop ] ?? match ( $prop ) {
			'attributes', 'default_attributes', 'category_ids', 'children' => [],
			'manage_stock', 'downloadable', 'virtual'                       => false,
			default                                                         => '',
		};
	}

	public function save(): int {
		$post = [
			'post_type'    => $this->is_type( 'variation' ) ? 'product_variation' : 'product',
			'post_title'   => $this->data['name'] ?? '',
			'post_status'  => $this->data['status'] ?? 'publish',
			'post_parent'  => $this->data['parent_id'] ?? 0,
			'post_content' => $this->data['description'] ?? '',
		];

		$this->id = (int) wp_insert_post( wp_slash( $this->id ? [ 'ID' => $this->id ] + $post : $post ) );
		update_post_meta( $this->id, '_stand_in', wp_slash( $this->data ) );

		foreach ( $this->unsaved as $key => $value ) {
			null === $value ? delete_post_meta( $this->id, $key ) : update_post_meta( $this->id, $key, $value );
		}

		return $this->id;
	}

	public function update_meta_data( string $key, string $value ): void {
		$this->unsaved[ $key ] = $value;
	}

	public function delete_meta_data( string $key ): void {
		$this->unsaved[ $key ] = null;
	}

	/** Its own count, or for a size without one, the whole product's. */
	public function get_stock_managed_by_id(): int {
		$parent = empty( $this->data['manage_stock'] ) && $this->is_type( 'variation' ) ? wc_get_product( $this->data['parent_id'] ) : false;

		return $parent && $parent->get_manage_stock() ? $parent->get_id() : $this->id;
	}

	public function managing_stock(): bool {
		return ! empty( $this->data['manage_stock'] ) || $this->get_stock_managed_by_id() !== $this->id;
	}

	public function get_type(): string {
		return $this->data['type'] ?? 'simple';
	}

	public function is_type( string|array $type ): bool {
		return in_array( $this->get_type(), (array) $type, true );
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

	public function get_id(): int {
		return $this->id;
	}

	public function get_name(): string {
		return (string) get_post( $this->id )->post_title;
	}

	public function needs_shipping(): bool {
		return empty( $this->data['virtual'] );
	}

	public function has_enough_stock( int $qty ): bool {
		return ! isset( $this->data['stock'] ) || $this->data['stock'] >= $qty;
	}

	public function is_taxable(): bool {
		return (bool) ( $this->data['taxable'] ?? true );
	}

	public function get_tax_class(): string {
		return (string) ( $this->data['tax_class'] ?? '' );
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

	/** @return int[] */
	public function get_children(): array {
		return get_posts(
			[
				'post_type'   => 'product_variation',
				'post_parent' => $this->id,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
			]
		);
	}

	public static function sync( int $id ): void {}
}

/** Something a buyer chooses between, or only reads. */
class WC_Product_Attribute {

	/** @param string[] $options */
	public function __construct( public string $name, public array $options, private bool $variation ) {}

	public function get_variation(): bool {
		return $this->variation;
	}
}

/** A blank product of a kind, as the real one gives before anything is saved. */
function wc_get_product_object( string $type, int $id = 0 ): WC_Product {
	$data = [ 'type' => $type ];

	return 'variable' === $type ? new WC_Product_Variable( $id, $data ) : new WC_Product( $id, $data );
}

function wc_get_product( int $id ): WC_Product|false {
	$data = get_post_meta( $id, '_stand_in', true );

	if ( ! is_array( $data ) ) {
		return false;
	}

	return 'variable' === ( $data['type'] ?? '' ) ? new WC_Product_Variable( $id, $data ) : new WC_Product( $id, $data );
}

function wc_update_product_stock( WC_Product $product, int $quantity ): void {
	$product->set_stock_quantity( $quantity );
	$product->save();
}

/** Only the way the plugin asks for it: the choices on one line, without their names. */
function wc_get_formatted_variation( WC_Product $variation, bool $flat, bool $include_names ): string {
	return implode( ', ', $variation->get_attributes() );
}

function wc_price( float $price, array $args = [] ): string {
	return '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&#36;</span>' . number_format( $price, $args['decimals'] ?? 2 ) . '</bdi></span>';
}

function wc_get_price_to_display( WC_Product $product ): float {
	return (float) $product->get_price();
}

function get_woocommerce_currency(): string {
	return 'CAD';
}

/* ── Orders ───────────────────────────────────────────────── */

class WC_DateTime extends DateTime {}

function wc_format_datetime( WC_DateTime $date ): string {
	return $date->format( 'F j, Y' );
}

/** A line, remembering what it was told and nothing more. */
class WC_Order_Item_Product {

	public int $id = 0;

	/** @var array<string, string> */
	public array $meta = [];

	/** @var array<string, mixed> */
	public array $data = [
		'name'       => '',
		'quantity'   => 1,
		'total'      => 0.0,
		'tax_class'  => '',
		'product_id' => 0,
	];

	public function set_product( WC_Product $product ): void {
		$is_size = $product->is_type( 'variation' );

		$this->data['product_id']   = $is_size ? $product->get_parent_id() : $product->get_id();
		$this->data['variation_id'] = $is_size ? $product->get_id() : 0;
		$this->data['tax_class']    = $product->get_tax_class();
	}

	public function set_name( string $name ): void {
		$this->data['name'] = $name;
	}

	public function set_quantity( int $qty ): void {
		$this->data['quantity'] = $qty;
	}

	public function set_tax_class( string $tax_class ): void {
		$this->data['tax_class'] = $tax_class;
	}

	public function set_subtotal( string $amount ): void {}

	public function set_total( string $amount ): void {
		$this->data['total'] = (float) $amount;
	}

	public function get_id(): int {
		return $this->id;
	}

	public function get_name(): string {
		return (string) $this->data['name'];
	}

	public function get_quantity(): int {
		return (int) $this->data['quantity'];
	}

	public function get_product_id(): int {
		return (int) $this->data['product_id'];
	}

	public function get_variation_id(): int {
		return (int) ( $this->data['variation_id'] ?? 0 );
	}

	public function get_product(): WC_Product|false {
		return wc_get_product( $this->get_variation_id() ?: $this->get_product_id() );
	}

	public function get_meta( string $key ): string {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, string $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function delete_meta_data( string $key ): void {
		unset( $this->meta[ $key ] );
	}

	/** @return object[] Values come wrapped in a paragraph, as the real ones do. */
	public function get_formatted_meta_data( string $hide_prefix = '_', bool $include_all = false ): array {
		$shown = array_filter( $this->meta, static fn ( string $key ): bool => ! str_starts_with( $key, $hide_prefix ), ARRAY_FILTER_USE_KEY );

		return array_map(
			static fn ( string $key, string $value ): object => (object) [
				'key'           => $key,
				'display_key'   => $key,
				'display_value' => "<p>{$value}</p>\n",
			],
			array_keys( $shown ),
			$shown
		);
	}

	public function save(): int {
		return $this->id;
	}
}

class WC_Order {

	/** @var array<int, WC_Order> Every order saved, by ID. */
	public static array $all = [];

	/** @var WC_Order_Item_Product[] */
	public array $items = [];

	public string $status = 'pending';

	/** @var array<string, mixed> */
	public array $meta = [];

	/** @var array<string, string> */
	public array $billing = [];

	/** @var string[] */
	public array $notes = [];

	/** @var array<int, int> How many of a line have been refunded, by its ID. */
	public array $refunded = [];

	public ?WC_DateTime $paid = null;

	private float $total = 0.0;

	public function __construct( private int $id ) {}

	/** @return WC_Order_Item_Product[] */
	public function get_items(): array {
		return $this->items;
	}

	public function get_order_number(): string {
		return (string) $this->id;
	}

	public function get_date_paid(): ?WC_DateTime {
		return $this->paid;
	}

	public function get_date_created(): WC_DateTime {
		return new WC_DateTime( '2026-01-01' );
	}

	public function get_qty_refunded_for_item( int $item_id ): int {
		return - ( $this->refunded[ $item_id ] ?? 0 );
	}

	public function get_id(): int {
		return $this->id;
	}

	public function add_item( WC_Order_Item_Product $item ): void {
		static $next = 700;

		$item->id      = ++$next;
		$this->items[] = $item;
	}

	public function add_product( WC_Product $product, int $qty ): void {
		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		$item->set_name( get_the_title( $product->get_id() ) );
		$item->set_quantity( $qty );
		$item->set_total( (string) ( (float) $product->get_price() * $qty ) );
		$this->add_item( $item );
	}

	public function set_billing_email( string $email ): void {
		$this->billing['email'] = $email;
	}

	public function set_billing_first_name( string $name ): void {
		$this->billing['first'] = $name;
	}

	public function set_billing_last_name( string $name ): void {
		$this->billing['last'] = $name;
	}

	public function update_meta_data( string $key, mixed $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function get_meta( string $key ): mixed {
		return $this->meta[ $key ] ?? '';
	}

	/** Adds the tax WooCommerce would: 20% of anything not marked untaxed. */
	public function calculate_totals(): void {
		$this->total = 0.0;
		foreach ( $this->items as $item ) {
			$rate         = wc_tax_enabled() && '0' !== $item->data['tax_class'] ? 0.2 : 0.0;
			$this->total += $item->data['total'] * ( 1 + $rate );
		}
		$this->total = round( $this->total, 2 );
	}

	public function get_total(): string {
		return (string) $this->total;
	}

	public function get_currency(): string {
		return 'CAD';
	}

	public function add_order_note( string $note ): void {
		$this->notes[] = $note;
	}

	public function set_status( string $status, string $note = '' ): void {
		$this->status  = $status;
		$this->notes[] = $note;
	}

	/** As WooCommerce does when a gateway reports the money: with no product to send, there is nothing left to do. */
	public function payment_complete(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		$this->update_status( (string) apply_filters( 'woocommerce_payment_complete_order_status', array_filter( array_column( array_column( $this->items, 'data' ), 'product_id' ) ) ? 'processing' : 'completed', $this->id, $this ) );
	}

	/** Unlike set_status(), saves, and so fires the hook for the new status. */
	public function update_status( string $status, string $note = '' ): void {
		if ( $status === $this->status ) {
			return;
		}
		$this->set_status( $status, $note );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce's own hook.
		do_action( 'woocommerce_order_status_' . $status, $this->id );
	}

	/** @param string|string[] $status */
	public function has_status( string|array $status ): bool {
		return in_array( $this->status, (array) $status, true );
	}

	public function needs_payment(): bool {
		return $this->has_status( [ 'pending', 'failed' ] ) && $this->total > 0;
	}

	public function get_checkout_payment_url(): string {
		return 'https://shop.example/checkout/order-pay/' . $this->id . '/?pay_for_order=true&key=wc_order_' . $this->id;
	}

	public function get_edit_order_url(): string {
		return 'https://shop.example/wp-admin/order/' . $this->id;
	}

	public function save(): int {
		self::$all[ $this->id ] = $this;

		return $this->id;
	}

	public function delete( bool $force = false ): void {
		unset( self::$all[ $this->id ] );
	}
}

class WC_Order_Factory {

	public static function get_order_item( int $item_id ): WC_Order_Item_Product|false {
		foreach ( WC_Order::$all as $order ) {
			foreach ( $order->items as $item ) {
				if ( $item->id === $item_id ) {
					return $item;
				}
			}
		}

		return false;
	}
}

/* ── The shop's own screens ───────────────────────────────── */

class WC_Admin_Meta_Boxes {

	/** @var string[] */
	public static array $errors = [];

	public static function add_error( string $text ): void {
		self::$errors[] = $text;
	}
}

/** @param array<string, mixed> $field */
function woocommerce_wp_text_input( array $field ): void {
	printf(
		'<label for="%1$s">%2$s</label><input id="%1$s" name="%3$s" value="%4$s"%5$s><span>%6$s</span>',
		esc_attr( $field['id'] ),
		esc_html( $field['label'] ),
		esc_attr( $field['name'] ),
		esc_attr( $field['value'] ),
		isset( $field['custom_attributes']['readonly'] ) ? ' readonly' : '',
		esc_html( $field['description'] )
	);
}

/** @param array<string, mixed> $args */
function wc_create_order( array $args = [] ): WC_Order {
	static $next = 5000;

	$order = new WC_Order( ++$next );
	$order->save();

	return $order;
}

function wc_get_order( int $id ): WC_Order|false {
	return WC_Order::$all[ $id ] ?? false;
}

/**
 * Orders with a status, in the order they were made.
 *
 * @param array<string, mixed> $args
 */
function wc_get_orders( array $args ): object {
	$found = array_values( array_filter( WC_Order::$all, static fn ( WC_Order $order ): bool => $order->has_status( $args['status'] ) ) );

	return (object) [
		'orders' => array_slice( $found, 0, $args['limit'] ),
		'total'  => count( $found ),
	];
}

/* ── The shop's settings, read from options a test can set ── */

function wc_tax_enabled(): bool {
	return 'yes' === get_option( 'woocommerce_calc_taxes' );
}

function is_wc_endpoint_url( string $endpoint ): bool {
	return '' !== (string) get_query_var( $endpoint );
}

class WC_Tax {

	/** @return array<int, float> */
	public static function get_base_tax_rates( string $tax_class = '' ): array {
		return [ 1 => 20.0 ];
	}

	/**
	 * @param array<int, float> $rates
	 * @return array<int, float>
	 */
	public static function calc_tax( float $price, array $rates, bool $price_includes_tax = false ): array {
		return array_map( static fn ( float $rate ): float => $price_includes_tax ? $price - $price / ( 1 + $rate / 100 ) : $price * $rate / 100, $rates );
	}
}

/** The two parts of WooCommerce's own object the plugin reaches into. */
// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- WooCommerce's own name.
function WC(): object {
	return new class() {

		public object $countries;

		public function __construct() {
			$this->countries = new class() {
				public function ex_tax_or_vat(): string {
					return '(ex. tax)';
				}
			};
		}

		public function payment_gateways(): object {
			return new class() {
				/** @return array<int, object> */
				public function payment_gateways(): array {
					return array_map(
						static fn ( string $id ): object => (object) [
							'id'      => $id,
							'enabled' => 'yes',
						],
						(array) get_option( 'stand_in_gateways', [ 'bacs' ] )
					);
				}
			};
		}
	};
}
