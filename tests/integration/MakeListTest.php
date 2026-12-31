<?php
/**
 * What paid shop orders still need made.
 *
 * The orders are stand-ins. The same rules were checked against the real
 * WooCommerce, in both of the ways it can store orders.
 */

declare(strict_types=1);

use ProducerKit\ProducerProfiles\Profiles;
use ProducerKit\WooCommerce\Checkout;
use ProducerKit\WooCommerce\MakeList;
use ProducerKit\WooCommerce\MakeListScreen;
use ProducerKit\WooCommerce\ShopLink;

final class MakeListTest extends WP_UnitTestCase {

	private int $heron;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();

		require_once __DIR__ . '/woocommerce-stand-in.php';
		foreach ( [ 'settlement', 'checkout', 'shop-link', 'editions', 'certificates', 'make-list', 'admin-make-list' ] as $file ) {
			require_once dirname( __DIR__, 2 ) . "/modules/woocommerce/includes/{$file}.php";
		}
		ProducerKit\WooCommerce\Editions\create_table();
	}

	public function set_up(): void {
		parent::set_up();

		if ( ! post_type_exists( 'product' ) ) {
			register_post_type( 'product' );
		}

		WC_Order::$all = [];
		$this->heron   = $this->product( 'Heron' );
	}

	public function tear_down(): void {
		unregister_post_type( 'product' );
		delete_option( Profiles\OPTION );
		$GLOBALS['wp_settings_errors'] = [];
		unset( $_REQUEST['_wpnonce'] );
		parent::tear_down();
	}

	private function product( string $name, array $data = [] ): int {
		return (int) self::factory()->post->create(
			[
				'post_type'  => 'product',
				'post_title' => $name,
				'meta_input' => [ '_stand_in' => $data + [ 'price' => '45' ] ],
			]
		);
	}

	/** @param array<int, array{0: int, 1: int, 2?: array<string, string>}> $lines Product, quantity, options. */
	private function order( array $lines, string $status = 'processing' ): WC_Order {
		$order = wc_create_order();

		foreach ( $lines as $line ) {
			$order->add_product( wc_get_product( $line[0] ), $line[1] );
			end( $order->items )->meta = $line[2] ?? [];
		}
		$order->status = $status;

		return $order;
	}

	/** @return array<string, int> How many of each thing, as "Heron (Size: 11×14)". */
	private function counts( string $which = 'to_do' ): array {
		$counts = [];

		foreach ( MakeList\read()[ $which ] as $row ) {
			$counts[ MakeList\name( $row ) ] = $row['count'];
		}

		return $counts;
	}

	private function mark( int $qty, bool $made = true, int $row = 0 ): array|WP_Error {
		$shown = MakeList\read()[ $made ? 'to_do' : 'made' ][ $row ];

		return MakeList\record( $shown['items'], $shown['count'], $qty, $made );
	}

	/* ── What is on it ────────────────────────────────────────── */

	public function test_the_same_size_and_paper_is_added_up_across_orders(): void {
		$large  = [
			'Size'  => '11×14',
			'Paper' => 'Cotton Rag',
		];
		$first  = $this->order( [ [ $this->heron, 2, $large ], [ $this->heron, 1, [ 'Size' => '8×10' ] ] ] );
		$second = $this->order( [ [ $this->heron, 1, $large ] ] );

		$this->assertSame(
			[
				'Heron (Size: 8×10)'                     => 1,
				'Heron (Size: 11×14, Paper: Cotton Rag)' => 3,
			],
			$this->counts()
		);
		$this->assertSame(
			[
				$first->get_order_number()  => 2,
				$second->get_order_number() => 1,
			],
			array_map( static fn ( array $order ): int => $order['count'], MakeList\read()['to_do'][1]['orders'] )
		);
	}

	public function test_only_orders_that_are_paid_and_not_sent_count(): void {
		foreach ( [ 'pending', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' ] as $status ) {
			$this->order( [ [ $this->heron, 1 ] ], $status );
		}
		$this->assertSame( [], $this->counts() );

		$this->order( [ [ $this->heron, 1 ] ] );
		$this->assertSame( [ 'Heron' => 1 ], $this->counts() );
	}

	public function test_orders_waiting_for_their_money_are_mentioned(): void {
		$held = $this->order( [ [ $this->heron, 3 ] ], 'on-hold' );

		$this->assertSame( 3, MakeList\read()['held']['count'] );
		$this->assertSame( [ $held->get_order_number() ], array_column( MakeList\read()['held']['orders'], 'number' ) );
	}

	/** Those are on the Harvest List and the Commissions screen already. */
	public function test_orders_raised_for_a_request_are_not_counted_twice(): void {
		$this->order( [ [ $this->heron, 1 ] ] )->meta[ Checkout\REQUEST_META ] = 'preorder:4';

		$this->assertSame( [], $this->counts() );
	}

	public function test_something_that_is_not_sent_is_not_made(): void {
		$this->order( [ [ $this->product( 'Phone Wallpaper', [ 'virtual' => true ] ), 1 ] ] );

		$this->assertSame( [], $this->counts() );
	}

	public function test_a_refunded_one_is_no_longer_wanted(): void {
		$order = $this->order( [ [ $this->heron, 3 ] ] );

		$order->refunded[ $order->items[0]->id ] = 1;
		$this->assertSame( [ 'Heron' => 2 ], $this->counts() );

		$order->refunded[ $order->items[0]->id ] = 3;
		$this->assertSame( [], $this->counts() );
	}

	public function test_two_inscriptions_are_two_things_to_make(): void {
		$this->order( [ [ $this->heron, 1, [ 'Inscription' => 'For Ada' ] ], [ $this->heron, 1, [ 'Inscription' => 'For Ben' ] ] ] );

		$this->assertCount( 2, $this->counts() );
	}

	/** WooCommerce notes on a line that it was out of stock. It is the same print. */
	public function test_being_out_of_stock_does_not_split_a_row(): void {
		$this->order( [ [ $this->heron, 1 ], [ $this->heron, 1, [ 'Backordered' => '1' ] ] ] );

		$this->assertSame( [ 'Heron' => 2 ], $this->counts() );
	}

	/** Somebody paid for it, whatever has happened to the product since. */
	public function test_a_deleted_product_is_still_listed(): void {
		$this->order( [ [ $this->heron, 2 ] ] );
		wp_delete_post( $this->heron, true );

		$this->assertSame( [ 'Heron' => 2 ], $this->counts() );
	}

	public function test_a_row_says_how_long_the_first_to_pay_has_waited(): void {
		$this->order( [ [ $this->heron, 1 ] ] )->paid = new WC_DateTime( '2026-03-09' );
		$this->order( [ [ $this->heron, 1 ] ] )->paid = new WC_DateTime( '2026-03-02' );

		$this->assertSame( '2026-03-02', MakeList\read()['to_do'][0]['since']->format( 'Y-m-d' ) );
	}

	public function test_a_product_without_a_picture_borrows_the_works(): void {
		$picture = (int) self::factory()->attachment->create();
		$work    = self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );
		update_post_meta( $work, ShopLink\META, $this->heron );
		update_post_meta( $work, '_thumbnail_id', $picture );
		$this->order( [ [ $this->heron, 1 ], [ $this->product( 'Owl', [ 'image_id' => 77 ] ), 1 ] ] );

		$this->assertSame( [ $picture, 77 ], array_column( MakeList\read()['to_do'], 'image' ) );
	}

	/* ── Marking them ─────────────────────────────────────────── */

	public function test_some_of_a_batch_can_be_marked(): void {
		$first  = $this->order( [ [ $this->heron, 2 ] ] );
		$second = $this->order( [ [ $this->heron, 3 ] ] );

		$this->assertSame(
			[
				'count' => 3,
				'name'  => 'Heron',
			],
			$this->mark( 3 )
		);
		$this->assertSame( [ 'Heron' => 2 ], $this->counts() );
		$this->assertSame( [ 'Heron' => 3 ], $this->counts( 'made' ) );

		// The oldest order is filled first, so it is the one ready to send.
		$this->assertSame( [ $first->get_order_number() ], array_column( MakeList\read()['ready'], 'number' ) );
		$this->assertSame( '1', $second->items[0]->get_meta( MakeList\MADE_META ) );
	}

	public function test_a_second_click_does_not_count_twice(): void {
		$this->order( [ [ $this->heron, 5 ] ] );
		$row = MakeList\read()['to_do'][0];

		MakeList\record( $row['items'], 5, 2, true );
		$again = MakeList\record( $row['items'], 5, 2, true );

		$this->assertWPError( $again );
		$this->assertSame( 'pkit_changed', $again->get_error_code() );
		$this->assertSame( [ 'Heron' => 3 ], $this->counts() );
	}

	public function test_an_order_that_arrives_meanwhile_is_not_marked(): void {
		$this->order( [ [ $this->heron, 1 ] ] );
		$row = MakeList\read()['to_do'][0];
		$this->order( [ [ $this->heron, 1 ] ] );

		$this->assertIsArray( MakeList\record( $row['items'], 1, 1, true ) );
		$this->assertSame( [ 'Heron' => 1 ], $this->counts() );
	}

	public function test_more_than_were_ordered_cannot_be_marked(): void {
		$this->order( [ [ $this->heron, 2 ] ] );

		foreach ( [ 0, -1, 3 ] as $qty ) {
			$this->assertSame( 'pkit_quantity', $this->mark( $qty )->get_error_code() );
		}
		$this->assertSame( [ 'Heron' => 2 ], $this->counts() );
	}

	public function test_a_spoiled_one_goes_back_on_the_list(): void {
		$first  = $this->order( [ [ $this->heron, 1 ] ] );
		$second = $this->order( [ [ $this->heron, 1 ] ] );
		$this->mark( 2 );

		$this->mark( 1, false );

		$this->assertSame( [ 'Heron' => 1 ], $this->counts() );
		$this->assertSame( '1', $first->items[0]->get_meta( MakeList\MADE_META ) );
		$this->assertArrayNotHasKey( MakeList\MADE_META, $second->items[0]->meta );
	}

	public function test_an_order_is_ready_only_when_all_of_it_is(): void {
		$this->order( [ [ $this->heron, 1 ], [ $this->product( 'Owl' ), 1 ] ] );

		$this->mark( 1 );
		$this->assertSame( [], MakeList\read()['ready'] );

		$this->mark( 1 );
		$this->assertCount( 1, MakeList\read()['ready'] );
	}

	public function test_an_order_cut_down_after_it_was_made_does_not_owe_any(): void {
		$order = $this->order( [ [ $this->heron, 3 ] ] );
		$this->mark( 3 );
		$order->items[0]->set_quantity( 2 );

		$this->assertSame( [], $this->counts() );
		$this->assertSame( [ 'Heron' => 2 ], $this->counts( 'made' ) );
	}

	/* ── Things that never need making ────────────────────────── */

	public function test_a_product_can_be_left_off_and_put_back(): void {
		$this->order( [ [ $this->heron, 1 ], [ $this->product( 'Owl' ), 1 ] ] );

		$this->assertStringContainsString(
			'Heron is left off',
			MakeListScreen\act(
				[
					'do'      => 'leave_off',
					'product' => (string) $this->heron,
				]
			)
		);
		$this->assertSame( [ 'Owl' => 1 ], $this->counts() );
		$this->assertSame( [ $this->heron ], wp_list_pluck( MakeList\left_off(), 'ID' ) );

		// The rest of the order doesn't wait for it.
		$this->mark( 1 );
		$this->assertCount( 1, MakeList\read()['ready'] );

		MakeListScreen\act(
			[
				'do'      => 'put_back',
				'product' => (string) $this->heron,
			]
		);
		$this->assertSame( [ 'Heron' => 1 ], $this->counts() );
		$this->assertSame( '', get_post_meta( $this->heron, MakeList\OFF_META, true ) );
	}

	/** Its copy is another product, and nobody would know it was missing. */
	public function test_a_duplicate_of_one_left_off_is_not_left_off(): void {
		MakeList\listen();

		$this->assertContains( MakeList\OFF_META, apply_filters( 'woocommerce_duplicate_product_exclude_meta', [], [] ) );
	}

	public function test_only_a_shop_product_can_be_left_off(): void {
		$page = self::factory()->post->create( [ 'post_type' => 'page' ] );

		$this->assertWPError(
			MakeListScreen\act(
				[
					'do'      => 'leave_off',
					'product' => (string) $page,
				]
			)
		);
		$this->assertSame( '', get_post_meta( $page, MakeList\OFF_META, true ) );
	}

	/* ── The screen ───────────────────────────────────────────── */

	private function screen( string $cap = 'edit_shop_orders' ): string {
		$user = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$user->add_cap( $cap );
		wp_set_current_user( $user->ID );

		ob_start();
		MakeListScreen\render();

		return (string) ob_get_clean();
	}

	public function test_a_printmaker_prints_and_a_potter_makes(): void {
		$this->order( [ [ $this->heron, 2 ] ] );

		update_option( Profiles\OPTION, [ 'visual-arts' ] );
		$html = $this->screen();
		$this->assertStringContainsString( 'Print List', $html );
		$this->assertStringContainsString( 'To print (2)', $html );
		$this->assertStringContainsString( 'Mark as printed', $html );

		update_option( Profiles\OPTION, [ 'pottery' ] );
		$html = $this->screen();
		$this->assertStringContainsString( 'Make List', $html );
		$this->assertStringContainsString( 'To make (2)', $html );
	}

	public function test_a_name_from_an_order_is_text_not_markup(): void {
		$this->order( [ [ $this->heron, 1, [ 'Inscription' => 'Tom &amp; <script>alert(1)</script>Jo' ] ] ] );

		$html = $this->screen();
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( 'Inscription: Tom &amp; Jo', $html );
	}

	/** Order numbers and what customers asked for are for whoever may see orders. */
	public function test_an_editor_who_cannot_see_orders_cannot_see_this(): void {
		$this->order( [ [ $this->heron, 1 ] ] );

		$this->assertSame( '', $this->screen( 'read' ) );
	}

	/** A real button, pressed by somebody who shouldn't have been shown it. */
	public function test_an_editor_who_cannot_see_orders_cannot_change_this(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( MakeListScreen\ACTION );

		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'You are not allowed to change this list.' );
		MakeListScreen\handle();
	}

	public function test_a_link_from_elsewhere_cannot_change_it(): void {
		$user = self::factory()->user->create_and_get( [ 'role' => 'editor' ] );
		$user->add_cap( 'edit_shop_orders' );
		wp_set_current_user( $user->ID );

		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'The link you followed has expired.' );
		MakeListScreen\handle();
	}

	public function test_the_order_says_how_many_are_made(): void {
		$order = $this->order( [ [ $this->heron, 3 ] ] );
		$item  = $order->items[0];

		ob_start();
		MakeList\show_on_order( $item->id, $item );
		$this->assertSame( '', ob_get_clean() );

		$this->mark( 2 );
		ob_start();
		MakeList\show_on_order( $item->id, $item );
		$this->assertStringContainsString( 'Made: 2 of 3', (string) ob_get_clean() );

		$this->assertContains( MakeList\MADE_META, MakeList\hide_raw_count( [ '_qty' ] ) );
	}
}
