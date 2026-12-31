<?php
/**
 * A product sold as a WooCommerce product.
 *
 * Two promises. The shop's price is the only one shown, wherever a price is
 * shown. And linking never publishes something the shop itself is keeping
 * back, since the link is a number anyone who can edit a product may type.
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;
use ProducerKit\Core\ProductFields;
use ProducerKit\Core\Shop;
use ProducerKit\Core\StructuredData;
use ProducerKit\PreOrder\Orders;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\ShopLink;

final class ShopLinkTest extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		require_once dirname( __DIR__, 2 ) . '/modules/woocommerce/includes/shop-link.php';
		require_once dirname( __DIR__, 2 ) . '/modules/woocommerce/includes/settlement.php';
		require_once dirname( __DIR__, 2 ) . '/modules/woocommerce/includes/checkout.php';
	}

	public function set_up(): void {
		parent::set_up();

		// Hooks are put back after every test to how they were before any ran,
		// which was before the module's file was loaded.
		add_filter( 'pkit_shop_listing', 'ProducerKit\\WooCommerce\\ShopLink\\listing', 10, 2 );
	}

	/**
	 * @param array<string, mixed> $shop Null links nothing.
	 * @param array<string, mixed> $post Overrides for the shop product's post.
	 */
	private function product( ?array $shop, array $post = [], string $typed = '$45', string $unit = '' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_product',
				'post_title' => 'Heron Linocut',
			]
		);
		update_post_meta( $id, '_pkit_price', $typed );
		update_post_meta( $id, '_pkit_unit', $unit );

		if ( null !== $shop ) {
			$shop_id = (int) self::factory()->post->create( array_merge( [ 'post_type' => 'product' ], $post ) );
			update_post_meta( $shop_id, '_stand_in', $shop );
			update_post_meta( $id, ShopLink\META, $shop_id );
		}

		return $id;
	}

	private function sizes( array $more = [] ): array {
		return array_merge(
			[
				'type'   => 'variable',
				'prices' => [ 45, 80, 120 ],
			],
			$more
		);
	}

	private function page( int $id ): string {
		$this->go_to( (string) get_permalink( $id ) );
		the_post();

		return (string) apply_filters( 'the_content', '' );
	}

	/* ── The price ────────────────────────────────────────────── */

	public function test_the_shops_price_replaces_the_typed_one_everywhere(): void {
		$id = $this->product( $this->sizes() );
		Availability\upsert(
			[
				'product_id'     => $id,
				'status'         => 'available',
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);

		$range = '$45.00 – $120.00';

		$this->assertSame( $range, ProductFields\value( $id, 'price' ), 'Product Grid' );
		$this->assertStringContainsString( $range, $this->page( $id ), 'The product page' );
		$this->assertStringContainsString( $range, do_blocks( '<!-- wp:producerkit/product-card {"productId":' . $id . '} /-->' ), 'Product Card' );

		$board = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/board' ) )->get_data();
		$this->assertStringContainsString( $range, (string) wp_json_encode( $board, JSON_UNESCAPED_UNICODE ), 'Availability Board' );
	}

	/** The card does not name the places, so "Available Available" says nothing. */
	public function test_a_card_says_a_status_once_however_many_places_have_it(): void {
		$id = $this->product( null );

		foreach ( [ 'available', 'available', 'limited' ] as $status ) {
			Availability\upsert(
				[
					'product_id'     => $id,
					'location_id'    => self::factory()->post->create( [ 'post_type' => 'pkit_location' ] ),
					'status'         => $status,
					'effective_date' => current_time( 'Y-m-d' ),
				]
			);
		}

		$card = do_blocks( '<!-- wp:producerkit/product-card {"productId":' . $id . '} /-->' );

		$this->assertSame( 1, substr_count( $card, 'pkit-availability-badge--available' ) );
		$this->assertSame( 1, substr_count( $card, 'pkit-availability-badge--limited' ) );
	}

	public function test_one_price_is_not_written_as_a_range(): void {
		$this->assertSame( '$45.00', Shop\price_parts( $this->product( [ 'price' => '45' ] ) )['price'] );
		$this->assertSame( '$45.00', Shop\price_parts( $this->product( $this->sizes( [ 'prices' => [ 45, 45 ] ] ) ) )['price'] );
	}

	public function test_a_tax_note_the_shop_must_show_comes_along(): void {
		$id = $this->product(
			[
				'price'  => '45',
				'suffix' => ' <small class="woocommerce-price-suffix">incl. VAT</small>',
			]
		);

		$this->assertSame( '$45.00 incl. VAT', Shop\price_parts( $id )['price'] );
	}

	public function test_the_unit_stays(): void {
		$id = $this->product( [ 'price' => '12' ], [], '$10', 'jar' );

		$this->assertSame( '$12.00 / jar', ProductFields\value( $id, 'price' ) );
	}

	public function test_the_typed_price_is_used_when_the_shop_has_none(): void {
		$this->assertSame( '$45', Shop\price_parts( $this->product( null ) )['price'], 'Not linked.' );
		$this->assertSame( '$45', Shop\price_parts( $this->product( [ 'price' => '' ] ) )['price'], 'No price in the shop.' );
		$this->assertSame( '$45', Shop\price_parts( $this->product( $this->sizes( [ 'prices' => [] ] ) ) )['price'], 'Every size hidden.' );
		$this->assertSame(
			'$45',
			Shop\price_parts(
				$this->product(
					[
						'type'  => 'grouped',
						'price' => '5',
					]
				)
			)['price'],
			'A grouped product only knows its cheapest part.'
		);
	}

	/* ── What must not get out ────────────────────────────────── */

	/**
	 * @dataProvider kept_back
	 */
	public function test_a_product_the_shop_keeps_back_gives_nothing_away( array $post ): void {
		$id = $this->product( $this->sizes( [ 'prices' => [ 999 ] ] ), $post );

		// Even for somebody who could read it: this text is cached and shared.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertNull( Shop\listing( $id ) );
		$this->assertStringNotContainsString( '999', $this->page( $id ) );
		$this->assertStringNotContainsString( 'shop.example', $this->page( $id ) );
	}

	public static function kept_back(): array {
		return [
			'draft'               => [ [ 'post_status' => 'draft' ] ],
			'private'             => [ [ 'post_status' => 'private' ] ],
			'scheduled'           => [
				[
					'post_status' => 'future',
					'post_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
				],
			],
			'password-protected'  => [ [ 'post_password' => 'studio' ] ],
			'in the trash'        => [ [ 'post_status' => 'trash' ] ],
			'one size on its own' => [ [ 'post_type' => 'product_variation' ] ],
			'not a product'       => [ [ 'post_type' => 'post' ] ],
		];
	}

	public function test_a_link_to_nothing_is_harmless(): void {
		$id = $this->product( null );
		update_post_meta( $id, ShopLink\META, 987654321 );

		$this->assertNull( Shop\listing( $id ) );
		$this->assertStringContainsString( '$45', $this->page( $id ) );
	}

	/**
	 * absint() would have turned -5 into product 5.
	 */
	public function test_only_a_positive_number_is_a_link(): void {
		$id = $this->product( null );

		foreach ( [ [ -5, 0 ], [ 'abc', 0 ], [ '', 0 ], [ '12', 12 ], [ 12, 12 ] ] as [ $given, $kept ] ) {
			update_post_meta( $id, ShopLink\META, $given );
			$this->assertSame( $kept, (int) get_post_meta( $id, ShopLink\META, true ), 'Given ' . wp_json_encode( $given ) );
		}
	}

	/* ── Buying it ────────────────────────────────────────────── */

	public function test_the_page_links_to_the_shop(): void {
		$id   = $this->product( $this->sizes() );
		$page = $this->page( $id );

		$this->assertStringContainsString( 'href="https://shop.example/product/' . get_post_meta( $id, ShopLink\META, true ) . '/"', $page );
		$this->assertStringContainsString( 'Buy online', $page );
		$this->assertStringNotContainsString( 'Buy online', $this->page( $this->product( null ) ) );
	}

	public function test_products_with_their_own_way_to_buy_still_get_a_link(): void {
		foreach ( [ 'grouped', 'external' ] as $type ) {
			$this->assertTrue( Shop\listing( $this->product( [ 'type' => $type ] ) )['can_buy'], $type );
		}

		$this->assertFalse( Shop\listing( $this->product( [ 'price' => '' ] ) )['can_buy'], 'Nothing can be bought without a price.' );
	}

	public function test_selling_out_in_the_shop_shows(): void {
		$id   = $this->product( $this->sizes( [ 'in_stock' => false ] ) );
		$page = $this->page( $id );

		$this->assertSame( 'Sold out', ProductFields\value( $id, 'status' ) );
		$this->assertStringContainsString( 'Sold out online', $page );
		$this->assertStringNotContainsString( 'Buy online', $page );
		$this->assertStringContainsString( 'Sold out', do_blocks( '<!-- wp:producerkit/availability-badge {"productId":' . $id . '} /-->' ) );
	}

	/**
	 * The last posted jar has gone, and there are forty on the table.
	 */
	public function test_a_status_set_by_hand_wins(): void {
		$id = $this->product(
			[
				'price'    => '12',
				'in_stock' => false,
			]
		);
		Availability\upsert(
			[
				'product_id'     => $id,
				'status'         => 'abundant',
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);

		$this->assertSame( 'Abundant', ProductFields\value( $id, 'status' ) );
		$this->assertStringContainsString( 'Sold out online', $this->page( $id ) );
	}

	public function test_nothing_is_said_about_stock_that_is_there(): void {
		$this->assertSame( '', ProductFields\value( $this->product( $this->sizes() ), 'status' ) );
	}

	/* ── Search engines ───────────────────────────────────────── */

	public function test_search_engines_are_given_the_real_range(): void {
		$offer = StructuredData\product_data( get_post( $this->product( $this->sizes() ) ) )['offers'];

		$this->assertSame( 'AggregateOffer', $offer['@type'] );
		$this->assertSame( [ '45.00', '120.00', 'CAD' ], [ $offer['lowPrice'], $offer['highPrice'], $offer['priceCurrency'] ] );
		$this->assertSame( 'https://schema.org/InStock', $offer['availability'] );

		$single = StructuredData\product_data(
			get_post(
				$this->product(
					[
						'price'    => '12',
						'in_stock' => false,
					]
				)
			)
		)['offers'];

		$this->assertSame( [ 'Offer', '12.00' ], [ $single['@type'], $single['price'] ] );
		$this->assertSame( 'https://schema.org/SoldOut', $single['availability'] );
	}

	/* ── Pre-orders ───────────────────────────────────────────── */

	/**
	 * A pre-order has nowhere to say which size.
	 */
	public function test_something_with_sizes_cannot_be_pre_ordered(): void {
		$sized = $this->product( $this->sizes() );
		$plain = $this->product( null );

		wp_update_post(
			[
				'ID'         => $plain,
				'post_title' => 'Honey Jar',
			]
		);

		$form = do_blocks( '<!-- wp:producerkit/preorder-form /-->' );
		$this->assertStringContainsString( 'Honey Jar', $form );
		$this->assertStringNotContainsString( 'Heron Linocut', $form );

		$items = Orders\normalize_items(
			[
				[
					'product_id' => $sized,
					'qty'        => 1,
				],
			]
		);
		$this->assertWPError( $items );
		$this->assertSame( 'has_options', $items->get_error_code() );
	}

	/**
	 * Charged from the shop's number, not read back out of its text, which in
	 * a shop that writes "12,00 €" would refuse the whole order.
	 */
	public function test_a_deposit_is_worked_out_from_the_shops_number(): void {
		add_filter(
			'pkit_shop_listing',
			static fn (): array => [
				'price' => '12,00 €',
				'low'   => 12.0,
				'high'  => 12.0,
			],
			20
		);

		$id = $this->product( null, [], '$10' );
		update_post_meta( $id, '_pkit_payment_mode', 'full' );

		$items = Orders\normalize_items(
			[
				[
					'product_id' => $id,
					'qty'        => 3,
				],
			]
		);
		$this->assertSame( '12,00 €', $items[0]['price'] );

		$priced = Checkout\price_preorder( [ 'items' => $items ] );
		$this->assertSame( 36.0, $priced['due_now'] );
	}

	/* ── The rest ─────────────────────────────────────────────── */

	public function test_the_dashboard_does_not_ask_for_a_price_the_shop_has(): void {
		$asks = static fn (): int => count(
			array_filter(
				ProducerKit\Admin\get_content_gaps(),
				static fn ( array $gap ): bool => str_contains( $gap['label'], 'without a price' )
			)
		);

		$this->product( $this->sizes(), [], '' );
		$this->assertSame( 0, $asks() );

		$this->product( null, [], '' );
		$this->assertSame( 1, $asks() );
	}

	public function test_switching_the_module_off_says_what_is_linked(): void {
		$this->product( null );
		$this->assertSame( [], ProducerKit\Modules\shop_link_usage() );

		$this->product( $this->sizes() );
		$this->product( $this->sizes() );
		$this->assertStringContainsString( '2 products are linked', ProducerKit\Modules\shop_link_usage()[0] );
	}

	public function test_without_the_module_the_typed_price_is_back(): void {
		$id = $this->product( $this->sizes() );
		remove_all_filters( 'pkit_shop_listing' );

		$this->assertSame( '$45', ProductFields\value( $id, 'price' ) );
		$this->assertStringNotContainsString( 'Buy online', $this->page( $id ) );
	}

	/**
	 * A shop other than WooCommerce can answer, and need not know every part.
	 */
	public function test_a_partial_answer_is_filled_in(): void {
		add_filter(
			'pkit_shop_listing',
			static fn (): array => [
				'url'     => 'https://elsewhere.example/heron',
				'can_buy' => true,
				'unknown' => 'ignored',
			],
			20
		);

		$id = $this->product( null );

		$this->assertSame( array_keys( Shop\NOTHING ), array_keys( Shop\listing( $id ) ) );
		$this->assertStringContainsString( 'https://elsewhere.example/heron', $this->page( $id ) );
		$this->assertStringContainsString( '$45', $this->page( $id ) );
	}
}
