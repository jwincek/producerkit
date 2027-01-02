<?php
/**
 * Creating the shop product a catalog entry is sold as.
 *
 * The danger is in what comes along with the sizes and prices. A picture, a
 * file or a stock count from another print would sell the wrong thing, and
 * look perfectly normal doing it.
 *
 * The shop is a stand-in. The same rules were checked against the real
 * WooCommerce.
 */

declare(strict_types=1);

use ProducerKit\Core\Shop;
use ProducerKit\WooCommerce\BulkCreate;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\CreateProduct;
use ProducerKit\WooCommerce\ShopLink;

final class CreateShopProductTest extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		foreach ( [ 'settlement', 'checkout', 'shop-link', 'editions', 'create-product', 'bulk-create' ] as $file ) {
			require_once dirname( __DIR__, 2 ) . "/modules/woocommerce/includes/{$file}.php";
		}
		ProducerKit\WooCommerce\Editions\create_table();
	}

	public function set_up(): void {
		parent::set_up();

		// As WooCommerce registers it, so that "edit this one" means the same.
		register_post_type(
			'product',
			[
				'capability_type' => 'product',
				'map_meta_cap'    => true,
				'show_ui'         => true,
			]
		);
		add_action( 'rest_api_init', 'ProducerKit\\WooCommerce\\CreateProduct\\register_route' );
		add_filter( 'pkit_shop_listing', 'ProducerKit\\WooCommerce\\ShopLink\\listing', 10, 2 );
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		unregister_post_type( 'product' );
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/** Somebody who can edit the whole catalog, and maybe the shop as well. */
	private function log_in( bool $can_sell = true ): void {
		$user = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );

		if ( $can_sell ) {
			$user->add_cap( 'edit_products' );
		}
		wp_set_current_user( $user->ID );
	}

	/** @param array<string, mixed> $post */
	private function work( string $title = 'Barn Owl', string $price = '', array $post = [], string $type = '' ): int {
		$id = (int) self::factory()->post->create(
			$post + [
				'post_type'    => 'pkit_product',
				'post_title'   => $title,
				'post_excerpt' => '',
				'post_content' => '',
			]
		);
		update_post_meta( $id, '_pkit_price', $price );

		if ( $type ) {
			wp_set_object_terms( $id, [ $type ], 'pkit_product_type' );
		}

		return $id;
	}

	/** @param array<string, mixed> $settings */
	private function shop( array $settings = [], string $type = 'simple' ): int {
		$product = wc_get_product_object( $type );

		foreach ( $settings + [
			'name'          => 'Heron',
			'regular_price' => '18',
		] as $prop => $value ) {
			$product->{"set_{$prop}"}( $value );
		}

		return $product->save();
	}

	/** Heron, in two sizes: the larger one an edition with twelve left. */
	private function heron(): int {
		$id = $this->shop(
			[
				'regular_price'      => '',
				'image_id'           => 501,
				'sku'                => 'HERON',
				'shipping_class_id'  => 9,
				'category_ids'       => [ 4 ],
				'default_attributes' => [ 'size' => '8×10' ],
				'attributes'         => [
					'size'   => new WC_Product_Attribute( 'Size', [ '8×10', '11×14' ], true ),
					'medium' => new WC_Product_Attribute( 'Medium', [ 'Linocut' ], false ),
				],
			],
			'variable'
		);

		foreach ( [
			[
				'attributes'    => [ 'size' => '8×10' ],
				'regular_price' => '45',
				'status'        => 'private',
			],
			[
				'attributes'     => [ 'size' => '11×14' ],
				'regular_price'  => '65',
				'sale_price'     => '50',
				'weight'         => '0.4',
				'image_id'       => 502,
				'sku'            => 'HERON-L',
				'manage_stock'   => true,
				'stock_quantity' => 12,
			],
		] as $size ) {
			$this->shop( [ 'parent_id' => $id ] + $size, 'variation' );
		}

		return $id;
	}

	/* ── What is made ─────────────────────────────────────────── */

	public function test_it_is_a_draft_with_this_works_name_picture_and_words(): void {
		$work = $this->work( 'Owl & "Moon"', '$65', [ 'post_excerpt' => 'A barn owl.' ] );
		update_post_meta( $work, '_thumbnail_id', 77 );

		$made    = CreateProduct\create( $work );
		$product = wc_get_product( $made['id'] );

		$this->assertSame( get_post( $work )->post_title, get_post( $made['id'] )->post_title );
		$this->assertStringContainsString( '"Moon"', get_post( $made['id'] )->post_title );
		$this->assertSame( 'draft', $product->get_status() );
		$this->assertSame( 77, $product->get_image_id() );
		$this->assertSame( 'A barn owl.', $product->get_short_description() );
		$this->assertSame( '65.00', $product->get_regular_price() );
		$this->assertSame( $made['id'], (int) get_post_meta( $work, ShopLink\META, true ) );
		$this->assertStringContainsString( 'then publish it', $made['message'] );
	}

	public function test_visitors_see_nothing_of_it_until_it_is_published(): void {
		$work = $this->work( price: '$65' );
		$made = CreateProduct\create( $work, $this->shop() );

		$this->assertNull( Shop\listing( $work ) );

		wp_publish_post( $made['id'] );
		$this->assertNotNull( Shop\listing( $work ) );
	}

	/** "Market price" is not a number, and guessing one would sell at it. */
	public function test_a_price_that_is_not_one_number_is_left_for_the_maker(): void {
		$made = CreateProduct\create( $this->work( price: 'from $40 to $90' ) );

		$this->assertSame( '', wc_get_product( $made['id'] )->get_regular_price() );
		$this->assertStringContainsString( 'no price yet', $made['message'] );
	}

	public function test_only_the_words_on_the_page_are_used(): void {
		$content = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>Cut by hand.</p><!-- /wp:paragraph --><!-- wp:producerkit/product-card /--></div><!-- /wp:group -->'
			. '<!-- wp:list --><ul><!-- wp:list-item --><li>Signed</li><!-- /wp:list-item --></ul><!-- /wp:list -->'
			. '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"producerkit/product","args":{"key":"price"}}}}} --><p>Placeholder</p><!-- /wp:paragraph -->';

		$this->assertSame(
			"<p>Cut by hand.</p>\n\n<ul><li>Signed</li></ul>",
			CreateProduct\text( get_post( $this->work( post: [ 'post_content' => $content ] ) ) )
		);
		$this->assertSame(
			'<p>Typed in the old editor.</p>',
			CreateProduct\text( get_post( $this->work( post: [ 'post_content' => '<p>Typed in the old editor.</p>[gallery]' ] ) ) )
		);
	}

	/* ── What is copied, and what must not be ─────────────────── */

	public function test_sizes_and_prices_are_copied(): void {
		$heron   = $this->heron();
		$product = wc_get_product( CreateProduct\create( $this->work(), $heron )['id'] );
		$sizes   = array_map( 'wc_get_product', $product->get_children() );

		$this->assertSame( 'variable', $product->get_type() );
		$this->assertSame( [ [ 'size' => '8×10' ], [ 'size' => '11×14' ] ], array_map( static fn ( $size ) => $size->get_attributes(), $sizes ) );
		$this->assertSame( [ '45', '65' ], array_map( static fn ( $size ) => $size->get_regular_price(), $sizes ) );
		$this->assertSame( [ 'private', 'publish' ], array_map( static fn ( $size ) => $size->get_status(), $sizes ), 'A size that is switched off stays off.' );
		$this->assertSame( '0.4', $sizes[1]->get_weight() );
		$this->assertSame( 9, $product->get_shipping_class_id() );
		$this->assertSame( [ 4 ], $product->get_category_ids() );
		$this->assertSame( [ 'size' => '8×10' ], $product->get_default_attributes() );
		$this->assertCount( 2, wc_get_product( $heron )->get_children(), 'The one copied from keeps its own.' );
	}

	public function test_nothing_about_the_other_print_comes_along(): void {
		$product = wc_get_product( CreateProduct\create( $this->work(), $this->heron() )['id'] );
		$large   = wc_get_product( $product->get_children()[1] );

		$this->assertSame( 0, $product->get_image_id() );
		$this->assertSame( '', $product->get_sku() . $large->get_sku() );
		$this->assertSame( '', $large->get_image_id(), 'A picture of the other print in that size.' );
		$this->assertSame( '', $large->get_sale_price(), 'A sale on that one is not a sale on this.' );
		$this->assertSame( [ 'size' ], array_keys( $product->get_attributes() ), 'The medium is about the other one.' );
	}

	/** Twelve left of another edition would oversell, or undersell, this one. */
	public function test_a_stock_count_is_not_copied(): void {
		$made  = CreateProduct\create( $this->work(), $this->heron() );
		$large = wc_get_product( wc_get_product( $made['id'] )->get_children()[1] );

		$this->assertTrue( $large->get_manage_stock() );
		$this->assertSame( 0, $large->get_stock_quantity() );
		$this->assertStringContainsString( 'Stock counts are not copied', $made['message'] );
	}

	/** Or the buyer of one would be sent the other. */
	public function test_a_download_is_not_copied(): void {
		$made = CreateProduct\create(
			$this->work(),
			$this->shop(
				[
					'downloadable' => true,
					'downloads'    => [ 'heron.pdf' ],
				]
			)
		);

		$product = wc_get_product( $made['id'] );
		$this->assertFalse( $product->get_downloadable() );
		$this->assertSame( '', $product->get_downloads() );
		$this->assertStringContainsString( 'Files to download are not copied', $made['message'] );
	}

	public function test_a_plain_copy_has_nothing_to_warn_about(): void {
		$this->assertSame(
			'Draft created. Check it in WooCommerce, then publish it to put it on sale.',
			CreateProduct\create( $this->work(), $this->shop() )['message']
		);
	}

	/* ── When it shouldn't happen ─────────────────────────────── */

	public function test_an_entry_gets_only_one(): void {
		$work = $this->work();
		$made = CreateProduct\create( $work );

		$this->assertSame( 'pkit_already_linked', CreateProduct\create( $work )->get_error_code() );

		// Thrown away, so there is nothing to protect.
		wp_trash_post( $made['id'] );
		$this->assertIsArray( CreateProduct\create( $work ) );
	}

	public function test_only_a_product_with_a_price_of_its_own_can_be_copied(): void {
		$quote = $this->shop();
		update_post_meta( $quote, Checkout\REQUEST_META, 'commission:4' );
		$binned = $this->shop();
		wp_trash_post( $binned );
		$work = $this->work();

		// Somebody who may edit all of them, so that isn't what stops it.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		foreach ( [ 'edit_products', 'edit_others_products', 'edit_published_products' ] as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
		$this->assertTrue( current_user_can( 'edit_post', $binned ) );

		foreach ( [
			'another kind'       => $this->shop( [], 'subscription' ),
			"a customer's quote" => $quote,
			'in the trash'       => $binned,
			'not in the shop'    => $this->work( 'Fern' ),
			'nothing at all'     => 999999,
		] as $what => $from ) {
			$made = CreateProduct\create( $work, $from );
			$this->assertWPError( $made, $what );
			$this->assertSame( 'pkit_cannot_copy', $made->get_error_code(), $what );
		}

		$this->assertSame( 0, (int) get_post_meta( $work, ShopLink\META, true ) );
	}

	/** A copy would tell whoever made it what the other one will cost. */
	public function test_an_unpublished_product_is_copied_only_by_somebody_who_can_edit_it(): void {
		$draft = $this->shop( [ 'status' => 'draft' ] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
		wp_get_current_user()->add_cap( 'edit_products' );
		$this->assertSame( 'pkit_cannot_copy', CreateProduct\create( $this->work(), $draft )->get_error_code() );

		foreach ( [ 'edit_others_products', 'edit_others_posts' ] as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
		$this->assertIsArray( CreateProduct\create( $this->work(), $draft ) );
	}

	public function test_something_unsaved_or_unnamed_is_refused(): void {
		$this->assertSame( 'pkit_no_product', CreateProduct\create( $this->work( post: [ 'post_status' => 'auto-draft' ] ) )->get_error_code() );
		$this->assertSame( 'pkit_no_product', CreateProduct\create( (int) self::factory()->post->create() )->get_error_code() );
		$this->assertSame(
			'pkit_no_name',
			CreateProduct\create(
				$this->work(
					' ',
					post: [
						'post_status'  => 'draft',
						'post_content' => 'Words',
					]
				)
			)->get_error_code()
		);
	}

	private function ask( int $work, array $caps ): int {
		$user = self::factory()->user->create_and_get( [ 'role' => 'author' ] );
		array_map( [ $user, 'add_cap' ], $caps );
		wp_set_current_user( $user->ID );

		return rest_do_request( new WP_REST_Request( 'POST', "/producerkit/v1/products/{$work}/shop-product" ) )->get_status();
	}

	public function test_it_takes_both_the_shop_and_the_entry_to_be_theirs(): void {
		$work = $this->work();

		$this->assertSame( 403, $this->ask( $work, [ 'edit_others_posts', 'edit_published_posts' ] ), 'Not the shop.' );
		$this->assertSame( 403, $this->ask( $work, [ 'edit_products' ] ), 'Not the entry.' );
		$this->assertSame( 0, (int) get_post_meta( $work, ShopLink\META, true ) );

		$this->assertSame( 201, $this->ask( $work, [ 'edit_products', 'edit_others_posts', 'edit_published_posts' ] ) );
		$this->assertGreaterThan( 0, (int) get_post_meta( $work, ShopLink\META, true ) );
	}

	/* ── Which one to copy ────────────────────────────────────── */

	public function test_it_suggests_the_newest_of_the_same_type(): void {
		$print = $this->shop( [ 'name' => 'Old print' ] );
		$newer = $this->shop( [ 'name' => 'New print' ] );
		$cards = $this->shop( [ 'name' => 'Cards' ] );

		foreach ( [
			[ $print, 'Art Print' ],
			[ $newer, 'Art Print' ],
			[ $cards, 'Card Set' ],
		] as [ $shop, $type ] ) {
			update_post_meta( $this->work( type: $type ), ShopLink\META, $shop );
		}

		$this->assertSame( $newer, CreateProduct\suggested( $this->work( type: 'Art Print' ) )->get_id() );
		$this->assertNull( CreateProduct\suggested( $this->work( type: 'Zine' ) ), 'A zine doesn’t come in the sizes of cards.' );

		// Gone since, so the one before it.
		wp_trash_post( $newer );
		$this->assertSame( $print, CreateProduct\suggested( $this->work( type: 'Art Print' ) )->get_id() );
	}

	public function test_those_with_no_type_go_by_each_other(): void {
		$plain = $this->shop( [ 'name' => 'Plain' ] );
		$print = $this->shop( [ 'name' => 'Print' ] );
		$typed = $this->work( type: 'Art Print' );
		$bare  = $this->work( type: '' );
		update_post_meta( $typed, ShopLink\META, $print );

		$this->assertNull( CreateProduct\suggested( $this->work( type: '' ) ), 'There is no telling whether it is a print.' );

		// Somebody who never fills types in still gets the last one they set up.
		update_post_meta( $bare, ShopLink\META, $plain );
		$this->assertSame( $plain, CreateProduct\suggested( $this->work( type: '' ) )->get_id() );
		$this->assertSame( $print, CreateProduct\suggested( $this->work( type: 'Art Print' ) )->get_id() );
	}

	public function test_the_first_one_has_nothing_to_copy(): void {
		$this->assertNull( CreateProduct\suggested( $this->work() ) );
	}

	public function test_the_panel_offers_it_only_to_somebody_who_can_use_it(): void {
		update_post_meta( $this->work(), ShopLink\META, $this->shop() );
		$GLOBALS['post'] = get_post( $this->work() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame(
			[
				'allowed' => false,
				'from'    => null,
			],
			CreateProduct\for_editor()
		);

		wp_get_current_user()->add_cap( 'edit_products' );
		$offer = CreateProduct\for_editor();
		$this->assertTrue( $offer['allowed'] );
		$this->assertSame( 'Heron', $offer['from']['name'] );
	}

	/* ── Many at once ─────────────────────────────────────────── */

	public function test_each_is_copied_from_the_newest_of_its_own_type(): void {
		$this->log_in();
		$heron = $this->heron();
		$cards = $this->shop( [ 'name' => 'Cards' ] );
		update_post_meta( $this->work( type: 'Art Print' ), ShopLink\META, $heron );
		update_post_meta( $this->work( type: 'Card Set' ), ShopLink\META, $cards );

		$works  = [ $this->work( type: 'Art Print' ), $this->work( type: 'Card Set' ), $this->work( type: 'Art Print' ) ];
		$result = BulkCreate\make( $works, 60 );
		$made   = array_map( static fn ( int $work ): WC_Product => wc_get_product( (int) get_post_meta( $work, ShopLink\META, true ) ), $works );

		$this->assertSame( 3, $result['made'] );
		$this->assertSame( [ 'variable', 'simple', 'variable' ], array_map( static fn ( WC_Product $product ): string => $product->get_type(), $made ) );
		$this->assertSame( [ 'draft', 'draft', 'draft' ], array_map( static fn ( WC_Product $product ): string => $product->get_status(), $made ) );
		// Not from the draft made a moment before, which would be the newest.
		$this->assertSame( "{$heron},{$cards}", $result['from'] );
	}

	public function test_one_of_a_new_type_gets_its_own_price_and_no_sizes(): void {
		$this->log_in();
		$heron = $this->heron();
		update_post_meta( $this->work( type: 'Art Print' ), ShopLink\META, $heron );
		$print = $this->work( type: 'Art Print' );
		$bag   = $this->work( type: 'Bag' );
		$free  = $this->work( type: 'Zine' );
		update_post_meta( $bag, '_pkit_price', '$48' );
		delete_post_meta( $free, '_pkit_price' );

		$result = BulkCreate\make( [ $print, $bag, $free ], 60 );

		$this->assertSame( [ 2, 1, 1 ], [ $result['made'], $result['plain'], $result['bare'] ] );
		$this->assertSame( (string) $heron, $result['from'] );

		$made = wc_get_product( (int) get_post_meta( $bag, ShopLink\META, true ) );
		$this->assertSame( 'simple', $made->get_type() );
		$this->assertSame( '48.00', $made->get_regular_price() );

		$said = implode( ' ', BulkCreate\say( array_map( 'intval', $result ), [ wc_get_product( $heron ) ] ) );
		$this->assertStringContainsString( '1 has only its own price', $said );
		$this->assertStringContainsString( 'no shop product of the same type to copy', $said );
	}

	public function test_those_that_cannot_be_made_are_counted_by_reason(): void {
		$this->log_in();
		$linked = $this->work();
		update_post_meta( $linked, ShopLink\META, $this->shop() );
		wp_trash_post( (int) get_post_meta( $linked, ShopLink\META, true ) );
		$done = $this->work();
		update_post_meta( $done, ShopLink\META, $grouped = $this->shop( [], 'grouped' ) );

		$result = BulkCreate\make( [ $done, $this->work( ' ', '$5', [ 'post_excerpt' => 'No name' ] ), $this->work( 'No price' ), $this->work( 'Priced', '$40' ), $linked ], 60 );

		$this->assertSame(
			[
				'made'    => 1,
				'plain'   => 1,
				'linked'  => 1,
				'unnamed' => 1,
				'bare'    => 2,
				'from'    => '',
			],
			$result,
			'A shop product in the trash is as good as none, and a grouped one has nothing to copy.'
		);
		$this->assertSame( $grouped, (int) get_post_meta( $done, ShopLink\META, true ) );
	}

	public function test_it_stops_before_the_host_does(): void {
		$this->log_in();
		$works = [ $this->work( 'One', '$5' ), $this->work( 'Two', '$5' ) ];

		$this->assertSame( 2, BulkCreate\make( $works, -1 )['later'] );
		$this->assertSame( 2, BulkCreate\make( $works, 60 )['made'], 'Asking again does the rest.' );
	}

	public function test_only_entries_they_can_edit(): void {
		$this->log_in();
		$theirs = $this->work( 'Theirs', '$5', [ 'post_author' => self::factory()->user->create() ] );
		wp_get_current_user()->add_cap( 'edit_others_posts', false );

		$this->assertSame( [ 'from' => '' ], BulkCreate\make( [ $theirs ], 60 ) );
	}

	public function test_the_list_offers_it_only_where_it_can_be_used(): void {
		$this->log_in( false );
		$this->assertSame( [ 'edit' => 'Edit' ], BulkCreate\offer( [ 'edit' => 'Edit' ] ) );
		$this->assertSame( 'list.php', BulkCreate\handle( 'list.php', BulkCreate\ACTION, [ $this->work( 'One', '$5' ) ] ) );

		$this->log_in();
		$this->assertArrayHasKey( BulkCreate\ACTION, BulkCreate\offer( [] ) );
		$this->assertSame( 'list.php', BulkCreate\handle( 'list.php', 'trash', [ $this->work( 'One', '$5' ) ] ) );
		$this->assertStringContainsString( 'pkit_shop_made%5Bmade%5D=1', BulkCreate\handle( 'list.php', BulkCreate\ACTION, [ (string) $this->work( 'One', '$5' ) ] ) );

		$_GET['post_status'] = 'trash';
		$this->assertSame( [], BulkCreate\offer( [] ) );
		unset( $_GET['post_status'] );
	}

	public function test_the_notice_says_what_came_of_it(): void {
		$lines = implode(
			"\n",
			BulkCreate\say(
				[
					'made'  => 12,
					'later' => 3,
				],
				[ wc_get_product( $this->heron() ), wc_get_product( $this->shop( [ 'name' => 'Cards' ] ) ) ]
			)
		);

		$this->assertStringContainsString( '12 shop products drafted. Sizes and prices were copied from Heron and Cards.', $lines );
		$this->assertStringContainsString( 'those copied from Heron are sold out until', $lines );
		$this->assertStringNotContainsString( 'copied from Cards are', $lines );
		$this->assertStringContainsString( 'time for 3 more', $lines );
		$this->assertSame( [], BulkCreate\say( [], [] ) );
	}

	/** It is read from the page's address, which anybody can write. */
	public function test_the_notice_shows_nothing_it_was_not_sure_of(): void {
		$secret = $this->shop(
			[
				'name'   => 'Secret',
				'status' => 'private',
			]
		);
		$this->log_in();
		set_current_screen( 'edit-pkit_product' );
		$_GET[ BulkCreate\RESULT ] = [
			'made' => '<b>2',
			'from' => "{$secret},999",
			'x'    => [ 'y' ],
		];
		$this->assertSame( '', get_echo( 'ProducerKit\WooCommerce\BulkCreate\render_result' ) );

		$_GET[ BulkCreate\RESULT ]['made'] = '2';
		$html                              = get_echo( 'ProducerKit\WooCommerce\BulkCreate\render_result' );
		$this->assertStringContainsString( '2 shop products drafted.', $html );
		$this->assertStringNotContainsString( 'Secret', $html );

		$_GET[ BulkCreate\RESULT ] = 'text';
		$this->assertSame( '', get_echo( 'ProducerKit\WooCommerce\BulkCreate\render_result' ) );
		unset( $_GET[ BulkCreate\RESULT ] );
		set_current_screen( 'front' );
	}

	public function test_the_list_shows_which_are_in_the_shop(): void {
		$this->log_in();
		wp_get_current_user()->add_cap( 'edit_published_products' );
		$cell = static fn ( int $work ): string => get_echo( 'ProducerKit\WooCommerce\BulkCreate\render_column', [ BulkCreate\COLUMN, $work ] );
		$sold = $this->work();
		update_post_meta( $sold, ShopLink\META, $this->shop() );
		$draft = $this->work( 'Draft', '$5' );
		CreateProduct\create( $draft );

		$this->assertStringContainsString( '>In the shop</a>', $cell( $sold ) );
		$this->assertStringContainsString( '>Draft</a>', $cell( $draft ) );
		$this->assertStringContainsString( 'Not in the shop', $cell( $this->work() ) );

		$this->log_in( false );
		$this->assertSame( 'In the shop', $cell( $sold ), 'No link to a screen they can’t open.' );
		$this->assertSame( [ 'title', 'pkit_availability', 'pkit_shop', 'author' ], array_keys( BulkCreate\add_column( array_flip( [ 'title', 'pkit_availability', 'author' ] ) ) ) );
	}
}
