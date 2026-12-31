<?php
/**
 * Limited editions: which numbered print went to which order.
 *
 * A number is written on the print in pencil. Giving one out twice, or losing
 * track of who has it, can't be put right with an update.
 *
 * The shop is a stand-in. The same rules were checked against the real
 * WooCommerce, in both of the ways it can store orders, and with several
 * orders paying at the same moment.
 */

declare(strict_types=1);

use ProducerKit\Core\Producers;
use ProducerKit\WooCommerce\Certificates;
use ProducerKit\WooCommerce\CreateProduct;
use ProducerKit\WooCommerce\EditionFields;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\MakeList;
use ProducerKit\WooCommerce\MakeListScreen;
use ProducerKit\WooCommerce\ShopLink;

final class EditionsTest extends WP_UnitTestCase {

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		foreach ( [ 'settlement', 'checkout', 'shop-link', 'editions', 'admin-editions', 'certificates', 'create-product', 'make-list', 'admin-make-list' ] as $file ) {
			require_once dirname( __DIR__, 2 ) . "/modules/woocommerce/includes/{$file}.php";
		}
		Editions\create_table();
	}

	public function set_up(): void {
		parent::set_up();
		register_post_type( 'product' );
		Editions\listen();
		WC_Order::$all               = [];
		WC_Admin_Meta_Boxes::$errors = [];
	}

	public function tear_down(): void {
		unregister_post_type( 'product' );
		unset( $GLOBALS['product_object'], $_GET['edition'], $_GET['numbers'] );
		$_POST = [];
		parent::tear_down();
	}

	/* ── A shop to sell from ──────────────────────────────────── */

	/** @param array<string, mixed> $settings */
	private function product( string $name = 'Fern', int $edition = 0, string $gone = '', array $settings = [], string $type = 'simple' ): int {
		$product = wc_get_product_object( $type );

		foreach ( $settings + [
			'name'  => $name,
			'price' => '45',
		] as $prop => $value ) {
			$product->{"set_{$prop}"}( $value );
		}
		$id = $product->save();

		if ( $edition ) {
			$this->assertSame( [], $this->edit( $id, (string) $edition, $gone ) );
		}

		return $id;
	}

	/**
	 * Heron, in three sizes.
	 *
	 * @param array<string, int> $editions How many of each size, 0 for no limit.
	 * @return array<string, int> IDs by size, with the whole product's under "all".
	 */
	private function heron( array $editions, int $across_all = 0 ): array {
		$ids = [ 'all' => $this->product( 'Heron', 0, '', [], 'variable' ) ];

		foreach ( $editions as $size => $edition ) {
			$ids[ $size ] = $this->product(
				"Heron {$size}",
				$edition,
				'',
				[
					'parent_id'  => $ids['all'],
					'attributes' => [ 'size' => $size ],
				],
				'variation'
			);
		}

		if ( $across_all ) {
			$this->edit( $ids['all'], (string) $across_all );
		}

		return $ids;
	}

	/** @return string[] What couldn't be done. */
	private function edit( int $id, string $size, string $gone = '' ): array {
		$product  = wc_get_product( $id );
		$problems = Editions\save( $product, $size, $gone );
		$product->save();

		return $problems;
	}

	private function stock( int $id ): int {
		return (int) wc_get_product( $id )->get_stock_quantity();
	}

	/**
	 * Somebody pays. WooCommerce takes the stock, notes how much on each line,
	 * and says so.
	 *
	 * @param array<int, int> $lines How many, by product or size.
	 */
	private function sell( array $lines ): WC_Order {
		$order = wc_create_order();

		foreach ( $lines as $id => $qty ) {
			$order->add_product( wc_get_product( $id ), $qty );
		}

		foreach ( $order->items as $item ) {
			$product = $item->get_product();

			if ( $product->managing_stock() ) {
				$counted = wc_get_product( $product->get_stock_managed_by_id() );
				wc_update_product_stock( $counted, $counted->get_stock_quantity() - $item->get_quantity() );
				$item->update_meta_data( '_reduced_stock', (string) $item->get_quantity() );
			}
		}

		$this->fire( 'woocommerce_reduce_order_stock', $order );

		return $order;
	}

	/** Some of a line goes back on the shelf. */
	private function restock( WC_Order $order, int $qty, string $hook = 'woocommerce_restore_order_stock', int $line = 0 ): void {
		$item    = $order->items[ $line ];
		$counted = wc_get_product( $item->get_product()->get_stock_managed_by_id() );
		wc_update_product_stock( $counted, $counted->get_stock_quantity() + $qty );
		$item->update_meta_data( '_reduced_stock', (string) ( (int) $item->get_meta( '_reduced_stock' ) - $qty ) );

		$args = 'woocommerce_restock_refunded_item' === $hook ? [ $item->get_product_id(), 0, 0, $order ] : [ $order ];
		$this->fire( $hook, ...$args );
	}

	private function fire( string $hook, mixed ...$args ): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce's own hooks.
		do_action( $hook, ...$args );
	}

	/** @return int[] */
	private function numbers( WC_Order $order, int $line = 0 ): array {
		$id = $order->items[ $line ]->get_id();

		return Editions\held_by( [ $id ] )[ $id ]['numbers'] ?? [];
	}

	/** Only the plugin's own, since a status change leaves one too. */
	private function last_note( WC_Order $order ): string {
		return (string) end( $order->notes );
	}

	/* ── Giving numbers out ───────────────────────────────────── */

	public function test_whoever_pays_first_gets_the_lowest_numbers(): void {
		$fern   = $this->product( 'Fern', 10 );
		$first  = $this->sell( [ $fern => 2 ] );
		$second = $this->sell( [ $fern => 1 ] );

		$this->assertSame( [ 1, 2 ], $this->numbers( $first ) );
		$this->assertSame( [ 3 ], $this->numbers( $second ) );
		$this->assertSame( 7, $this->stock( $fern ) );
		$this->assertCount( 7, Editions\left( $fern ) );
	}

	public function test_hearing_about_a_sale_twice_gives_nothing_more(): void {
		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 2 ] );
		$this->fire( 'woocommerce_reduce_order_stock', $order );
		$this->fire( 'woocommerce_ajax_order_items_added', $order->items, $order );

		$this->assertSame( [ 1, 2 ], $this->numbers( $order ) );
		$this->assertCount( 2, Editions\gone( $fern ) );
	}

	public function test_more_on_the_same_line_adds_only_what_is_missing(): void {
		$order = $this->sell( [ $this->product( 'Fern', 10 ) => 1 ] );
		$this->restock( $order, -2, 'woocommerce_reduce_order_stock' );

		$this->assertSame( [ 1, 2, 3 ], $this->numbers( $order ) );
	}

	public function test_a_number_already_gone_is_passed_over(): void {
		$fern = $this->product( 'Fern', 10, '1-3, 5' );

		$this->assertSame( 6, $this->stock( $fern ) );
		$this->assertSame( [ 4, 6 ], $this->numbers( $this->sell( [ $fern => 2 ] ) ) );
	}

	/** Two payments in the same second both read the list before either writes. */
	public function test_a_number_somebody_else_just_took_is_not_given_out_again(): void {
		global $wpdb;

		$fern  = $this->product( 'Fern', 10 );
		$taken = false;
		add_filter(
			'query',
			static function ( string $sql ) use ( &$taken, $fern, $wpdb ): string {
				if ( ! $taken && str_starts_with( $sql, 'INSERT IGNORE INTO' ) ) {
					$taken = true;
					$wpdb->insert(
						Editions\table_name(),
						[
							'product_id'     => $fern,
							'edition_number' => 1,
							'order_id'       => 9,
							'item_id'        => 9,
						]
					);
				}
				return $sql;
			}
		);

		$this->assertSame( [ 2, 3 ], $this->numbers( $this->sell( [ $fern => 2 ] ) ) );
		$this->assertSame( 9, Editions\gone( $fern )[1]['order_id'] );
	}

	public function test_selling_more_than_exist_is_said_and_not_made_up(): void {
		$fern  = $this->product( 'Fern', 2 );
		$order = $this->sell( [ $fern => 3 ] );

		$this->assertSame( [ 1, 2 ], $this->numbers( $order ) );
		$this->assertStringContainsString( 'no edition number left for Fern', $this->last_note( $order ) );
	}

	public function test_each_size_is_numbered_on_its_own(): void {
		$heron = $this->heron(
			[
				'8×10'  => 100,
				'11×14' => 50,
				'16×20' => 0,
			]
		);
		$order = $this->sell(
			[
				$heron['8×10']  => 1,
				$heron['11×14'] => 2,
				$heron['16×20'] => 1,
			]
		);

		$this->assertSame( [ [ 1 ], [ 1, 2 ], [] ], [ $this->numbers( $order, 0 ), $this->numbers( $order, 1 ), $this->numbers( $order, 2 ) ] );
	}

	public function test_an_edition_across_every_size_is_numbered_once(): void {
		$heron = $this->heron(
			[
				'8×10'  => 0,
				'11×14' => 0,
			],
			10
		);
		$order = $this->sell(
			[
				$heron['8×10']  => 1,
				$heron['11×14'] => 2,
			]
		);

		$this->assertSame( [ [ 1 ], [ 2, 3 ] ], [ $this->numbers( $order, 0 ), $this->numbers( $order, 1 ) ] );
		$this->assertSame( 7, $this->stock( $heron['all'] ) );
	}

	/* ── Taking them back ─────────────────────────────────────── */

	public function test_a_cancelled_order_gives_its_numbers_to_the_next_buyer(): void {
		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 2 ] );
		$this->restock( $order, 2 );

		$this->assertSame( [], $this->numbers( $order ) );
		$this->assertStringContainsString( 'No. 1–2 of 10 of Fern can be sold again.', $this->last_note( $order ) );
		$this->assertSame( [ 1 ], $this->numbers( $this->sell( [ $fern => 1 ] ) ) );
	}

	public function test_one_restocked_refund_gives_back_the_highest(): void {
		$order = $this->sell( [ $this->product( 'Fern', 10 ) => 3 ] );
		$this->restock( $order, 1, 'woocommerce_restock_refunded_item' );

		$this->assertSame( [ 1, 2 ], $this->numbers( $order ) );
	}

	/** The money went back and the print didn't. It is still out there. */
	public function test_a_refund_without_the_print_keeps_the_number(): void {
		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 1 ] );
		$order->refunded[ $order->items[0]->get_id() ] = 1;
		$this->fire( 'woocommerce_restock_refunded_item', $fern, 0, 0, $order );

		$this->assertSame( [ 1 ], $this->numbers( $order ) );
	}

	/** Those were counted as gone by hand, and mustn't be counted twice. */
	public function test_an_order_from_before_the_edition_is_left_without(): void {
		$fern = $this->product(
			'Fern',
			0,
			'',
			[
				'manage_stock'   => true,
				'stock_quantity' => 9,
			]
		);
		$old  = $this->sell( [ $fern => 3 ] );
		$this->edit( $fern, '25', '1-3' );
		$this->restock( $old, 1, 'woocommerce_restock_refunded_item' );
		EditionFields\save_order_lines( $old->get_id(), [] );

		$this->assertSame( [], $this->numbers( $old ) );
		$this->assertCount( 3, Editions\gone( $fern ) );
	}

	public function test_a_line_taken_off_an_order_frees_its_number(): void {
		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 1 ] );
		$this->fire( 'woocommerce_delete_order_item', $order->items[0]->get_id() );

		$this->assertSame( [], Editions\gone( $fern ) );
	}

	/** An empty ID would match every number that went some other way. */
	public function test_a_line_with_no_id_frees_nothing(): void {
		$fern = $this->product( 'Fern', 10, '1-4' );
		$this->fire( 'woocommerce_delete_order_item', 0 );

		$this->assertCount( 4, Editions\gone( $fern ) );
	}

	/* ── What the maker sets ──────────────────────────────────── */

	public function test_an_edition_sets_the_stock_count(): void {
		$fern    = $this->product( 'Fern', 50, '1-7, 12', [ 'backorders' => 'yes' ] );
		$product = wc_get_product( $fern );

		$this->assertSame( 50, Editions\size( $fern ) );
		$this->assertSame( [ true, 42, 'no' ], [ $product->get_manage_stock(), $product->get_stock_quantity(), $product->get_backorders() ] );
	}

	/** @dataProvider not_sizes */
	public function test_a_size_that_is_no_size_changes_nothing( string $typed ): void {
		$fern = $this->product( 'Fern', 50 );

		$this->assertCount( 1, $this->edit( $fern, $typed ) );
		$this->assertSame( 50, Editions\size( $fern ) );
	}

	/** @return array<string, array{0: string}> */
	public static function not_sizes(): array {
		return [
			'a word'    => [ 'fifty' ],
			'a part'    => [ '12.5' ],
			'less'      => [ '-5' ],
			'too large' => [ '5001' ],
		];
	}

	/** It is written on the print that sold: 1 of 50. */
	public function test_the_size_is_fixed_once_one_has_sold(): void {
		$fern  = $this->product( 'Fern', 50 );
		$order = $this->sell( [ $fern => 1 ] );

		foreach ( [ '75', '' ] as $typed ) {
			$this->assertStringContainsString( 'still an edition of 50', implode( $this->edit( $fern, $typed ) ) );
			$this->assertSame( 50, Editions\size( $fern ) );
		}
		$this->assertSame( [ 1 ], $this->numbers( $order ) );
		$this->assertSame( 49, $this->stock( $fern ) );
	}

	public function test_it_can_change_until_then(): void {
		$fern = $this->product( 'Fern', 50, '1-3' );

		$this->assertSame( [], $this->edit( $fern, '30', '1-3' ) );
		$this->assertSame( [ 30, 27 ], [ Editions\size( $fern ), $this->stock( $fern ) ] );

		$this->assertSame( [], $this->edit( $fern, '' ) );
		$this->assertSame( [ 0, [] ], [ Editions\size( $fern ), Editions\gone( $fern ) ] );
	}

	public function test_numbers_already_gone_that_make_no_sense_are_said(): void {
		$fern  = $this->product( 'Fern', 10, '9' );
		$order = $this->sell( [ $fern => 1 ] );

		$this->assertStringContainsString( 'Write them like this', implode( $this->edit( $fern, '10', '1-x' ) ) );
		$this->assertSame( [ 1, 9 ], array_keys( Editions\gone( $fern ) ), 'What was there before is kept.' );

		$said = implode( ' ', $this->edit( $fern, '10', '1, 4, 10-12' ) );
		$this->assertStringContainsString( 'Left out 11–12', $said );
		$this->assertStringContainsString( 'Left out 1,', $said );
		$this->assertSame( [ 1, 4, 10 ], array_keys( Editions\gone( $fern ) ) );
		$this->assertSame( [ 1 ], $this->numbers( $order ) );
		$this->assertSame( 7, $this->stock( $fern ) );
	}

	public function test_a_shop_that_counts_no_stock_is_told(): void {
		update_option( 'woocommerce_manage_stock', 'no' );

		$this->assertStringContainsString( 'isn’t counting stock', implode( $this->edit( $this->product(), '10' ) ) );
	}

	/** @dataProvider typed_numbers */
	public function test_numbers_are_read_as_people_write_them( string $typed, ?array $numbers ): void {
		$this->assertSame( $numbers, Editions\parse( $typed ) );
	}

	/** @return array<string, array{0: string, 1: ?array}> */
	public static function typed_numbers(): array {
		return [
			'a run and one'     => [ '1-3, 12', [ 1, 2, 3, 12 ] ],
			'a long dash'       => [ '1 – 3', [ 1, 2, 3 ] ],
			'only spaces'       => [ '5 2  2', [ 2, 5 ] ],
			'nothing'           => [ ' ', [] ],
			'backward'          => [ '7-1', null ],
			'nought'            => [ '0', null ],
			'words'             => [ '1 to 3', null ],
			'far too long'      => [ '1-99999', null ],
			'an unfinished run' => [ '1-', null ],
		];
	}

	/* ── Changing a number on an order ────────────────────────── */

	public function test_a_buyer_can_have_another_number(): void {
		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 2 ] );

		$this->assertSame( '', Editions\change( $order->items[0], '2, 7' ) );
		$this->assertSame( [ 2, 7 ], $this->numbers( $order ) );
		$this->assertSame( 8, $this->stock( $fern ) );
		$this->assertSame( [ 1 ], $this->numbers( $this->sell( [ $fern => 1 ] ) ) );
	}

	public function test_selling_one_that_was_kept_back_puts_the_other_on_sale(): void {
		$fern  = $this->product( 'Fern', 10, '1' );
		$order = $this->sell( [ $fern => 1 ] );

		$this->assertSame( [ 2 ], $this->numbers( $order ) );
		$this->assertSame( '', Editions\change( $order->items[0], '1' ) );
		$this->assertSame( [ 1 ], $this->numbers( $order ) );
		$this->assertSame( 9, $this->stock( $fern ) );
	}

	/** The list was read, and then another payment came in. */
	public function test_a_number_taken_while_changing_is_said(): void {
		global $wpdb;

		$fern  = $this->product( 'Fern', 10 );
		$order = $this->sell( [ $fern => 1 ] );
		$taken = false;
		add_filter(
			'query',
			static function ( string $sql ) use ( &$taken, $fern, $wpdb ): string {
				if ( ! $taken && str_starts_with( $sql, 'UPDATE IGNORE' ) ) {
					$taken = true;
					$wpdb->insert(
						Editions\table_name(),
						[
							'product_id'     => $fern,
							'edition_number' => 7,
							'order_id'       => 9,
							'item_id'        => 9,
						]
					);
				}
				return $sql;
			}
		);

		$this->assertStringContainsString( 'No. 7 was taken by another order', Editions\change( $order->items[0], '7' ) );
		$this->assertSame( [ 1 ], $this->numbers( $order ) );
	}

	/** @dataProvider wrong_numbers */
	public function test_a_number_it_cannot_have_changes_nothing( string $typed ): void {
		$fern  = $this->product( 'Fern', 10 );
		$other = $this->sell( [ $fern => 1 ] );
		Editions\change( $other->items[0], '6' );
		$order = $this->sell( [ $fern => 2 ] );

		$this->assertNotSame( '', Editions\change( $order->items[0], $typed ) );
		$this->assertSame( [ [ 6 ], [ 1, 2 ] ], [ $this->numbers( $other ), $this->numbers( $order ) ] );
	}

	/** @return array<string, array{0: string}> */
	public static function wrong_numbers(): array {
		return [
			'somebody has it'     => [ '5, 6' ],
			'not in the edition'  => [ '5, 11' ],
			'too few'             => [ '5' ],
			'too many'            => [ '4-6' ],
			'not a number at all' => [ 'five, six' ],
		];
	}

	/* ── In the shop's own screens ────────────────────────────── */

	public function test_the_product_screen_saves_it_and_then_locks_it(): void {
		$fern    = $this->product();
		$product = wc_get_product( $fern );
		$_POST   = [
			'pkit_edition_size' => '10',
			'pkit_edition_gone' => '1-2',
		];
		EditionFields\save_product( $product );
		$product->save();
		$this->assertSame( [ 10, 8 ], [ Editions\size( $fern ), $this->stock( $fern ) ] );

		$GLOBALS['product_object'] = wc_get_product( $fern );
		$before                    = get_echo( 'ProducerKit\WooCommerce\EditionFields\render_for_product' );
		$this->assertStringContainsString( '8 of 10 left. The next one sold is No. 3.', $before );
		$this->assertStringContainsString( 'value="1-2"', $before );
		$this->assertStringNotContainsString( ' readonly', $before );

		$order = $this->sell( [ $fern => 1 ] );
		$after = get_echo( 'ProducerKit\WooCommerce\EditionFields\render_for_product' );
		$this->assertStringContainsString( ' readonly', $after );
		$this->assertStringContainsString( 'No. 3 of 10: <a href="' . $order->get_edit_order_url() . '">order #' . $order->get_id(), $after );
	}

	public function test_a_size_reads_its_own_boxes(): void {
		$heron  = $this->heron(
			[
				'8×10'  => 0,
				'11×14' => 0,
			]
		);
		$_POST  = [
			'pkit_size_edition_size' => [
				0 => '',
				1 => '50',
			],
			'pkit_size_edition_gone' => [
				0 => '',
				1 => 'x',
			],
		];
		$small  = wc_get_product( $heron['8×10'] );
		$larger = wc_get_product( $heron['11×14'] );
		EditionFields\save_size( $small, 0 );
		EditionFields\save_size( $larger, 1 );
		$small->save();
		$larger->save();

		$this->assertSame( [ 0, 50 ], [ Editions\size( $heron['8×10'] ), Editions\size( $heron['11×14'] ) ] );
		$this->assertCount( 1, WC_Admin_Meta_Boxes::$errors );
	}

	/** One saved from elsewhere, such as the list of products, has no boxes. */
	public function test_saving_without_the_boxes_leaves_the_edition_alone(): void {
		$fern = $this->product( 'Fern', 10 );
		EditionFields\save_product( wc_get_product( $fern ) );
		EditionFields\save_size( wc_get_product( $fern ), 0 );

		$this->assertSame( 10, Editions\size( $fern ) );
	}

	public function test_the_order_screen_shows_and_changes_the_number(): void {
		$order = $this->sell( [ $this->product( 'Fern', 10 ) => 1 ] );
		$line  = $order->items[0]->get_id();
		$html  = get_echo( 'ProducerKit\WooCommerce\EditionFields\render_on_order', [ $line, $order->items[0] ] );
		$this->assertStringContainsString( 'No. 1 of 10', $html );
		$this->assertStringContainsString( "name=\"pkit_edition_numbers[{$line}]\" value=\"1\"", $html );

		$save = static fn ( string $typed, string $shown ) => EditionFields\save_order_lines(
			$order->get_id(),
			[
				'pkit_edition_numbers' => [ $line => $typed ],
				'pkit_edition_shown'   => [ $line => $shown ],
			]
		);

		$save( '6', '1' );
		$this->assertSame( [ 6 ], $this->numbers( $order ) );

		// A page left open since before that change says nothing about it.
		$save( '1', '1' );
		$this->assertSame( [ 6 ], $this->numbers( $order ) );

		$save( '99', '6' );
		$this->assertCount( 1, WC_Admin_Meta_Boxes::$errors );

		// Without a page to load, only the notes are refreshed.
		add_filter( 'wp_doing_ajax', '__return_true' );
		$save( '98', '6' );
		$this->assertCount( 1, WC_Admin_Meta_Boxes::$errors );
		$this->assertStringContainsString( 'No. 98 is already taken', $this->last_note( $order ) );
	}

	/** Two fewer on the line, saved from the order's own screen. */
	public function test_an_edited_line_gives_back_what_it_no_longer_holds(): void {
		$order = $this->sell( [ $this->product( 'Fern', 10 ) => 3 ] );
		$order->items[0]->update_meta_data( '_reduced_stock', '1' );
		$this->fire( 'woocommerce_saved_order_items', $order->get_id(), [] );
		EditionFields\save_order_lines( $order->get_id(), [] );

		$this->assertSame( [ 1 ], $this->numbers( $order ) );
	}

	/* ── In words, for buyers ─────────────────────────────────── */

	public function test_the_works_page_says_how_many_there_are(): void {
		$heron = $this->heron(
			[
				'8×10'  => 100,
				'11×14' => 50,
				'16×20' => 0,
			]
		);
		$fern  = $this->product( 'Fern', 25 );
		$works = [];

		foreach ( [ $heron['all'], $fern, $this->product( 'Open' ) ] as $shop ) {
			$work    = self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );
			$works[] = $work;
			update_post_meta( $work, ShopLink\META, $shop );
		}

		$this->assertSame(
			[ [ 'Limited edition' => '8×10: 100, 11×14: 50' ], [ 'Limited edition' => '25' ], [] ],
			array_map( static fn ( int $work ): array => apply_filters( 'pkit_product_facts', [], $work ), $works )
		);
		$this->assertStringContainsString( '8×10: 100, 11×14: 50', ProducerKit\Core\SingleContent\render_product_details( get_post( $works[0] ) ) );
	}

	public function test_the_shop_says_how_many_are_left(): void {
		$product = wc_get_product( $this->product( 'Fern', 50, '1-3' ) );

		$this->assertSame( 'Limited edition of 50, 47 left', Editions\availability_text( '47 in stock', $product ) );
		$this->assertSame( 'Limited edition of 50', Editions\availability_text( '', $product ), 'A shop set not to show its stock.' );

		$product->set_in_stock( false );
		$this->assertSame( 'Sold out. This was a limited edition of 50.', Editions\availability_text( 'Out of stock', $product ) );
		$this->assertSame( '3 in stock', Editions\availability_text( '3 in stock', wc_get_product( $this->product( 'Open' ) ) ) );
	}

	public function test_the_buyer_is_told_their_number(): void {
		$order = $this->sell( [ $this->product( 'Fern', 10 ) => 2 ] );
		$line  = $order->items[0]->get_id();
		$show  = static fn ( int $id, bool $plain ): string => get_echo( 'ProducerKit\WooCommerce\Editions\show_to_customer', [ $id, null, null, $plain ] );

		$this->assertSame( '<div class="pkit-edition">Limited edition: No. 1–2 of 10</div>', $show( $line, false ) );
		$this->assertSame( "\nLimited edition: No. 1–2 of 10", $show( $line, true ) );
		$this->assertSame( '', $show( $line + 1, false ) );
	}

	/* ── Certificates ─────────────────────────────────────────── */

	public function test_a_certificate_states_what_is_known(): void {
		// Only some trades have it, each with its own word.
		register_taxonomy( 'pkit_material', 'pkit_product', [ 'labels' => [ 'singular_name' => 'Medium' ] ] );
		$heron = $this->heron(
			[
				'8×10'  => 100,
				'11×14' => 50,
				'16×20' => 0,
			]
		);
		$maker = self::factory()->user->create( [ 'display_name' => 'login-name' ] );
		$work  = self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_title'  => 'Heron & Reeds',
				'post_author' => $maker,
			]
		);
		update_post_meta( $work, ShopLink\META, $heron['all'] );
		wp_set_object_terms( $work, [ 'Linocut' ], 'pkit_material' );
		$this->edit( $heron['11×14'], '50', '1' );
		$order                  = $this->sell( [ $heron['11×14'] => 1 ] );
		$order->items[0]->meta += [
			'Size'  => '11×14',
			'Paper' => 'Cotton Rag',
		];

		$sheets = Certificates\read( $heron['11×14'], [ 1, 2, 3, 99 ] );

		$this->assertSame( [ 1, 2 ], array_column( $sheets, 'number' ), 'Only for prints that are gone.' );
		$this->assertSame( [ 'Heron & Reeds', 50, get_bloginfo( 'name' ) ], [ $sheets[0]['title'], $sheets[0]['size'], $sheets[0]['maker'] ] );
		$this->assertSame(
			[
				'Medium'       => 'Linocut',
				'Size or type' => '11×14',
				'Also made as' => '8×10, edition of 100; 16×20, open edition',
			],
			$sheets[0]['facts'],
			'Sold in person.'
		);
		$this->assertSame(
			[
				'Medium'       => 'Linocut',
				'Size'         => '11×14',
				'Paper'        => 'Cotton Rag',
				'Also made as' => '8×10, edition of 100; 16×20, open edition',
			],
			$sheets[1]['facts'],
			'Sold online.'
		);

		update_user_meta( $maker, Producers\USER_META, 'Robin Printmaker' );
		$this->assertSame( 'Robin Printmaker', Certificates\read( $heron['11×14'], [ 1 ] )[0]['maker'] );
		unregister_taxonomy( 'pkit_material' );
	}

	public function test_the_printed_page_has_a_sheet_for_each(): void {
		$fern = $this->product( 'Fern & <b>Moss</b>', 10, '1-3' );
		$html = get_echo( 'ProducerKit\WooCommerce\Certificates\render', [ Certificates\read( $fern, [ 1, 3 ] ) ] );

		$this->assertSame( 2, substr_count( $html, '<section class="sheet">' ) );
		$this->assertStringContainsString( 'No. 3 of 10', $html );
		$this->assertStringContainsString( '<h2 class="title">Fern &amp; Moss</h2>', $html );
	}

	public function test_only_people_who_see_orders_can_print_them(): void {
		$_GET['edition'] = (string) $this->product( 'Fern', 10, '1' );
		$_GET['numbers'] = '2';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'not allowed' );
		Certificates\show();
	}

	public function test_an_unsold_number_has_no_certificate(): void {
		$_GET['edition'] = (string) $this->product( 'Fern', 10, '1' );
		$_GET['numbers'] = '2';
		$user            = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$user->add_cap( Certificates\CAPABILITY );
		wp_set_current_user( $user->ID );

		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'haven’t been sold' );
		Certificates\show();
	}

	/* ── Elsewhere ────────────────────────────────────────────── */

	/** The lowest are made first, so those have the certificates. */
	public function test_the_print_list_says_which_numbers(): void {
		$order         = $this->sell( [ $this->product( 'Fern', 10 ) => 3 ] );
		$order->paid   = new WC_DateTime( '2026-01-02' );
		$order->status = 'processing';
		MakeList\record( [ $order->items[0]->get_id() ], 3, 1, true );
		$read = MakeList\read();

		$this->assertSame( [ [ 2, 3 ], [ 1 ] ], [ $read['to_do'][0]['numbers'], $read['made'][0]['numbers'] ] );

		$to_do = get_echo( 'ProducerKit\WooCommerce\MakeListScreen\render_numbers', [ $read['to_do'][0], 'made' ] );
		$made  = get_echo( 'ProducerKit\WooCommerce\MakeListScreen\render_numbers', [ $read['made'][0], 'again' ] );
		$this->assertStringContainsString( 'No. 2–3 of 10', $to_do );
		$this->assertStringNotContainsString( 'certificate', $to_do );
		$this->assertStringContainsString( 'Print certificate<', $made );
	}

	public function test_a_product_made_from_an_edition_is_a_new_one(): void {
		$heron = $this->heron(
			[
				'8×10'  => 0,
				'11×14' => 50,
			]
		);
		$this->sell( [ $heron['11×14'] => 4 ] );
		$work = self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );
		$made = CreateProduct\create( $work, $heron['all'] );
		$kids = wc_get_product( $made['id'] )->get_children();

		$this->assertSame( [ 0, 50 ], array_map( 'ProducerKit\WooCommerce\Editions\size', $kids ) );
		$this->assertSame( 50, $this->stock( $kids[1] ) );
		$this->assertStringContainsString( 'starting at No. 1', $made['message'] );
		$this->assertStringNotContainsString( 'Stock counts are not copied', $made['message'] );
	}

	/** WooCommerce's copy has the same stock count, and none of the sales. */
	public function test_a_woocommerce_duplicate_is_not_an_edition(): void {
		$this->assertContains( Editions\SIZE_META, apply_filters( 'woocommerce_duplicate_product_exclude_meta', [] ) );
	}

	public function test_uninstalling_takes_the_numbers_with_it(): void {
		global $wpdb;

		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );

		foreach ( [ substr( Editions\table_name(), strlen( $wpdb->prefix ) ), Editions\OPTION, Editions\SIZE_META ] as $name ) {
			$this->assertStringContainsString( "'{$name}'", $source );
		}
		$this->assertSame( Editions\table_name(), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Editions\table_name() ) ) );
	}
}
