<?php
/**
 * One rule for which availability applies at a location, and which row wins (#98).
 *
 * Three paths used to answer these differently: get_for_location() applied
 * the #53 rule, the board hardcoded the version from before it, and
 * get_current() matched the location exactly. The board also chose each
 * product's row by best status rather than latest, so a correction made this
 * morning lost to last week's "abundant".
 *
 * Every assertion here is written as agreement between paths, because that is
 * what broke.
 */

declare(strict_types=1);

namespace ProducerKit\Tests\Integration;

use WP_REST_Request;
use WP_UnitTestCase;

use ProducerKit\Core\Availability;

class AvailabilityOneRuleTest extends WP_UnitTestCase {

	private int $stand;
	private int $shop;

	public function set_up(): void {
		parent::set_up();

		\ProducerKit\Core\Post_Types\register();
		\ProducerKit\Core\Taxonomies\register();
		Availability\create_table();

		$this->stand = $this->location( 'stand' );
		$this->shop  = $this->location( 'retailer' );
	}

	private function location( string $type ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $id, '_pkit_location_type', $type );
		return $id;
	}

	private function product( string $title ): int {
		return (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'publish',
				'post_title'  => $title,
			]
		);
	}

	private function say( int $product, int $location, string $status, string $when = 'today' ): void {
		Availability\upsert(
			[
				'product_id'     => $product,
				'location_id'    => $location,
				'status'         => $status,
				'effective_date' => 'today' === $when ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d', (int) strtotime( $when ) ),
			]
		);
	}

	/**
	 * What the board says about each product at a location, by title.
	 *
	 * @return array<string, string>
	 */
	private function board( int $location, string $status = '' ): array {
		$request = new WP_REST_Request( 'GET', '/producerkit/v1/board' );
		$request->set_param( 'location', $location );
		if ( '' !== $status ) {
			$request->set_param( 'status', $status );
		}

		$out = [];
		foreach ( (array) ( rest_do_request( $request )->get_data()['groups'] ?? [] ) as $group ) {
			foreach ( $group['items'] as $item ) {
				$out[ get_the_title( (int) $item['product_id'] ) ] = $item['status'];
			}
		}
		return $out;
	}

	/**
	 * @return array<string, string>
	 */
	private function helper( int $location ): array {
		$out = [];
		foreach ( Availability\get_for_location( $location, true ) as $row ) {
			$out[ get_the_title( (int) $row->product_id ) ] = $row->status;
		}
		return $out;
	}

	/* ── Which rows apply ─────────────────────────────── */

	/**
	 * "Available everywhere I sell" applies at your own stand and not at a
	 * shop, which carries only what it stocks — on every path.
	 */
	public function test_a_general_row_applies_at_your_stand_and_not_at_a_shop(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, 0, 'available' );

		foreach ( [
			'stand' => [ $this->stand, true ],
			'shop'  => [ $this->shop, false ],
		] as $where => [ $location, $expected ] ) {
			$this->assertSame( $expected, isset( $this->helper( $location )['Honey'] ), "get_for_location() at the $where." );
			$this->assertSame( $expected, isset( $this->board( $location )['Honey'] ), "The board at the $where." );
			$this->assertSame( $expected, [] !== Availability\get_current( $honey, $location ), "get_current() at the $where." );
		}
	}

	/**
	 * The regression from #53, in the board: a shop's page listing what the
	 * producer sells rather than what the shop carries.
	 */
	public function test_a_board_on_a_shops_page_lists_only_what_the_shop_carries(): void {
		$this->say( $this->product( 'Honey' ), 0, 'available' );
		$this->say( $this->product( 'Jam' ), $this->shop, 'available' );

		$this->assertSame( [ 'Jam' => 'available' ], $this->board( $this->shop ) );
	}

	/* ── Which row wins ───────────────────────────────── */

	/**
	 * The board used to pick by best status, so this morning's sold out lost
	 * to last week's abundant.
	 */
	public function test_todays_correction_beats_last_weeks_statement_everywhere(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-7 days' );
		$this->say( $honey, $this->stand, 'sold_out' );

		$this->assertSame( 'sold_out', $this->helper( $this->stand )['Honey'] );
		$this->assertSame( 'sold_out', $this->board( $this->stand )['Honey'] );
		$this->assertSame( 'sold_out', Availability\get_current( $honey, $this->stand )[0]->status );
	}

	/**
	 * On the same day, what you said about this place beats what you said
	 * about everywhere.
	 */
	public function test_on_the_same_day_a_statement_about_this_place_wins(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, 0, 'available' );
		$this->say( $honey, $this->stand, 'limited' );

		$this->assertSame( 'limited', $this->helper( $this->stand )['Honey'] );
		$this->assertSame( 'limited', $this->board( $this->stand )['Honey'] );
		$this->assertSame( 'limited', Availability\get_current( $honey, $this->stand )[0]->status );
	}

	/**
	 * Filtering before choosing would let last week's abundant survive a
	 * filter that this morning's sold out did not, and win. The get-board
	 * ability passes a status, so an agent would have been told the honey was
	 * abundant.
	 */
	public function test_a_status_filter_never_resurrects_a_corrected_row(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-7 days' );
		$this->say( $honey, $this->stand, 'sold_out' );

		$this->assertArrayNotHasKey(
			'Honey',
			$this->board( $this->stand, 'abundant,available' ),
			'Sold out this morning, so it must not appear among what is abundant.'
		);
	}

	/* ── And the board still looks the same ───────────── */

	public function test_the_board_still_shows_best_news_first_then_alphabetically(): void {
		foreach ( [ [ 'Zucchini', 'abundant' ], [ 'Apples', 'limited' ], [ 'Beets', 'abundant' ], [ 'Carrots', 'available' ] ] as [ $title, $status ] ) {
			$this->say( $this->product( $title ), $this->stand, $status );
		}

		$this->assertSame(
			[ 'Beets', 'Zucchini', 'Carrots', 'Apples' ],
			array_keys( $this->board( $this->stand ) )
		);
	}

	/**
	 * The weekly screen shows what is current beside each product, and starts
	 * its controls from that. It showed last week's "sold out" instead.
	 */
	public function test_the_weekly_screen_starts_from_todays_statement(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, 0, 'sold_out', '-7 days' );
		$this->say( $honey, 0, 'available' );

		ob_start();
		\ProducerKit\AvailabilityBoard\Admin\render_page();
		$screen = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-original="available"', $screen );
		$this->assertStringNotContainsString( 'data-original="sold_out"', $screen );
	}

	/* ── What a replaced row must not do ──────────────── */

	/**
	 * The public list, as place => status for one product.
	 *
	 * @param array<string, int> $filter
	 * @return array<int, string>
	 */
	private function listed( array $filter = [] ): array {
		$request = new WP_REST_Request( 'GET', '/producerkit/v1/availability' );
		foreach ( $filter as $name => $value ) {
			$request->set_param( $name, $value );
		}

		$out = [];
		foreach ( (array) rest_do_request( $request )->get_data() as $row ) {
			$this->assertArrayNotHasKey( (int) $row->location_id, $out, 'Two answers about one place.' );
			$out[ (int) $row->location_id ] = $row->status;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * It used to hand over every row ever written, so one product was both
	 * abundant and sold out.
	 */
	public function test_the_public_list_says_one_thing_about_each_place(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-3 days' );
		$this->say( $honey, $this->stand, 'sold_out' );
		$this->say( $honey, $this->shop, 'limited', '-3 days' );

		$expected = [
			$this->stand => 'sold_out',
			$this->shop  => 'limited',
		];
		ksort( $expected );

		$this->assertSame( $expected, $this->listed(), 'Two places may differ.' );
		$this->assertSame( $expected, $this->listed( [ 'product' => $honey ] ) );
		$this->assertSame( [ $this->stand => 'sold_out' ], $this->listed( [ 'location' => $this->stand ] ) );

		$agent = (array) wp_get_ability( 'producerkit/get-availability' )->execute( [ 'product_id' => $honey ] );
		$this->assertEqualsCanonicalizing( [ 'sold_out', 'limited' ], array_column( $agent, 'status' ) );
	}

	/**
	 * "Sold out everywhere", said today, covers the stand. It says nothing
	 * about a shop, which has what it was brought.
	 */
	public function test_a_newer_word_about_everywhere_replaces_the_stands_and_not_the_shops(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-3 days' );
		$this->say( $honey, $this->shop, 'available', '-3 days' );
		$this->say( $honey, 0, 'sold_out' );

		$this->assertSame(
			[
				0           => 'sold_out',
				$this->shop => 'available',
			],
			$this->listed()
		);
	}

	/**
	 * Leaving out what has sold out before choosing the row that counts let
	 * last week's answer through.
	 */
	public function test_a_location_page_does_not_offer_what_sold_out_today(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-3 days' );
		$this->assertCount( 1, Availability\get_for_location( $this->stand ) );

		$this->say( $honey, $this->stand, 'sold_out' );
		$this->assertSame( [], Availability\get_for_location( $this->stand ) );
	}

	public function test_where_to_find_it_follows_the_same_rule(): void {
		$honey  = $this->product( 'Honey' );
		$places = static fn ( bool $all = false ): array => array_map( 'intval', array_column( Availability\get_locations_for_product( $honey, $all ), 'location_id' ) );

		$this->say( $honey, $this->stand, 'abundant', '-3 days' );
		$this->say( $honey, $this->shop, 'available', '-3 days' );
		$this->assertEqualsCanonicalizing( [ $this->stand, $this->shop ], $places() );

		// There is more everywhere, which is no reason to drop the stand.
		$this->say( $honey, 0, 'abundant', '-1 day' );
		$this->assertEqualsCanonicalizing( [ $this->stand, $this->shop ], $places() );

		$this->say( $honey, 0, 'sold_out' );
		$this->assertSame( [ $this->shop ], $places() );
		$this->assertEqualsCanonicalizing( [ $this->stand, $this->shop ], $places( true ) );
	}

	/* ── The dashboard ────────────────────────────────── */

	/** @return array<int, string> */
	private function needs_attention(): array {
		return array_column( \ProducerKit\Admin\get_content_gaps(), 'label' );
	}

	public function test_the_dashboard_counts_a_product_once(): void {
		$honey = $this->product( 'Honey' );
		$this->say( $honey, $this->stand, 'abundant', '-3 days' );
		$this->say( $honey, 0, 'limited', '-2 days' );
		$this->say( $honey, $this->stand, 'sold_out' );
		$this->say( $this->product( 'Jam' ), 0, 'abundant' );

		$this->assertSame(
			[
				'abundant' => 1,
				'sold_out' => 1,
			],
			\ProducerKit\Admin\get_availability_summary()
		);
	}

	/**
	 * It took one count from another, so a draft with a status hid a published
	 * product without one.
	 */
	public function test_a_draft_does_not_hide_a_product_missing_from_the_board(): void {
		$draft = $this->product( 'Not finished' );
		$this->say( $draft, 0, 'available' );
		wp_update_post(
			[
				'ID'          => $draft,
				'post_status' => 'draft',
			]
		);

		$this->product( 'Honey' );
		$this->say( $this->product( 'Jam' ), 0, 'limited' );

		$this->assertContains( '1 product not on the availability board', $this->needs_attention() );
		$this->assertSame( [ 'limited' => 1 ], \ProducerKit\Admin\get_availability_summary(), 'Nobody can see a draft on the board.' );
	}

	/**
	 * Otherwise a product updated this morning is nagged about for as long as
	 * last month's row is there, which is for good.
	 */
	public function test_only_the_row_that_counts_can_be_out_of_date(): void {
		global $wpdb;

		$honey = $this->product( 'Honey' );
		$this->say( $honey, 0, 'available', '-10 days' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET updated_at = %s', Availability\table_name(), gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ) ) );

		$this->assertContains( '1 product with availability over a week old', $this->needs_attention() );

		$this->say( $honey, 0, 'limited' );
		$this->assertNotContains( '1 product with availability over a week old', $this->needs_attention() );
	}
}
