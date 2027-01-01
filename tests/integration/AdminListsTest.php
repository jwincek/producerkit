<?php
/**
 * The lists an owner works from: products, events, locations, and the events
 * that take RSVPs.
 *
 * Sorting one by a stored detail used to drop every item without it. The
 * Events list sorts by date as it opens, so an event begun with only a title
 * was missing from the one screen where it could be found again.
 */

declare(strict_types=1);

use function ProducerKit\EventManager\Admin\rsvp_events;

class AdminListsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * @param array<string, string> $meta
	 */
	private function item( string $type, string $title, array $meta = [], string $status = 'publish' ): int {
		return self::factory()->post->create(
			[
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => $status,
				'meta_input'  => $meta,
			]
		);
	}

	/**
	 * What the list shows, by title, in order.
	 *
	 * @param array<string, mixed> $query What the address asks for.
	 * @return string[]
	 */
	private function listed( string $type, array $query = [] ): array {
		global $wp_query, $wp_the_query;

		set_current_screen( "edit-{$type}" );
		$wp_query     = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The list is the main query.
		$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.
		$wp_query->query( $query + [ 'post_type' => $type ] );

		return wp_list_pluck( $wp_query->posts, 'post_title' );
	}

	/* ── Nothing goes missing ─────────────────────────── */

	public function test_the_events_list_opens_with_every_event_on_it(): void {
		$this->item( 'pkit_event', 'March show', [ '_pkit_start_datetime' => '2027-03-01T18:00' ] );
		$this->item( 'pkit_event', 'January show', [ '_pkit_start_datetime' => '2027-01-05T18:00' ] );
		$this->item( 'pkit_event', 'Just a title', [], 'draft' );
		// Saved from the editor with the date left empty.
		$this->item( 'pkit_event', 'No date yet', [ '_pkit_start_datetime' => '' ], 'draft' );

		$listed = $this->listed( 'pkit_event', [ 'post_status' => [ 'publish', 'draft' ] ] );

		// What still needs a date comes first, then the dates in order.
		$this->assertEqualsCanonicalizing( [ 'Just a title', 'No date yet' ], array_slice( $listed, 0, 2 ) );
		$this->assertSame( [ 'January show', 'March show' ], array_slice( $listed, 2 ) );
	}

	/**
	 * @dataProvider sortable_columns
	 */
	public function test_sorting_keeps_the_items_with_nothing_to_sort_by( string $type, string $column, string $key, string $low, string $high ): void {
		$this->item( $type, 'High', [ $key => $high ] );
		$this->item( $type, 'None' );
		$this->item( $type, 'Low', [ $key => $low ] );

		$this->assertSame(
			[ 'None', 'Low', 'High' ],
			$this->listed(
				$type,
				[
					'orderby' => $column,
					'order'   => 'asc',
				]
			)
		);
		$this->assertSame(
			[ 'High', 'Low', 'None' ],
			$this->listed(
				$type,
				[
					'orderby' => $column,
					'order'   => 'desc',
				]
			)
		);
	}

	/**
	 * @return array<string, string[]>
	 */
	public static function sortable_columns(): array {
		return [
			// As text, "$120" comes before "$45".
			'price' => [ 'pkit_product', 'pkit_price', '_pkit_price', '$45', '$120' ],
			'date'  => [ 'pkit_event', 'pkit_event_date', '_pkit_start_datetime', '2027-01-05T18:00', '2027-03-01T18:00' ],
			'type'  => [ 'pkit_location', 'pkit_loc_type', '_pkit_location_type', 'market', 'retailer' ],
		];
	}

	/**
	 * Every one without a price is equal, and MySQL may return equals in any
	 * order, so across two pages one could show twice and another not at all.
	 */
	public function test_each_item_is_on_one_page_only(): void {
		$titles = [ 'Ash', 'Birch', 'Cedar', 'Elm', 'Fir' ];
		foreach ( [ 3, 0, 4, 1, 2 ] as $i ) {
			$this->item( 'pkit_product', $titles[ $i ] );
		}

		$seen = [];
		foreach ( [ 1, 2, 3 ] as $page ) {
			$seen = array_merge(
				$seen,
				$this->listed(
					'pkit_product',
					[
						'orderby'        => 'pkit_price',
						'order'          => 'desc',
						'posts_per_page' => 2,
						'paged'          => $page,
					]
				)
			);
		}

		$this->assertSame( $titles, $seen );
	}

	/**
	 * @dataProvider sortable_columns
	 */
	public function test_sorting_leaves_other_conditions_alone( string $type, string $column, string $key, string $low, string $high ): void {
		$kept = [ '_kept' => '1' ];
		$this->item( $type, 'Kept', $kept );
		$this->item( $type, 'Sorted and kept', $kept + [ $key => $high ] );
		$this->item( $type, 'Left out', [ $key => $low ] );

		$this->assertSame(
			[ 'Kept', 'Sorted and kept' ],
			$this->listed(
				$type,
				[
					'orderby'    => $column,
					'order'      => 'asc',
					'meta_query' => [
						[
							'key'   => '_kept',
							'value' => '1',
						],
					],
				]
			)
		);
	}

	/* ── Prices ───────────────────────────────────────── */

	/**
	 * Prices are typed by hand, so the column holds more than amounts.
	 */
	public function test_prices_sort_by_what_they_come_to(): void {
		foreach ( [ '$1,200', 'Ask me', '2 for $5', '$.50 each', '$45 / framed', '' ] as $i => $price ) {
			$this->item( 'pkit_product', "{$i}: {$price}", '' === $price ? [] : [ '_pkit_price' => $price ] );
		}

		$this->assertSame(
			[ '1: Ask me', '5:', '3: $.50 each', '2: 2 for $5', '4: $45 / framed', '0: $1,200' ],
			array_map( 'trim', $this->by_price( 'asc' ) )
		);
	}

	/**
	 * The column shows the shop's price for a work sold there, so that is the
	 * one to sort by. What was typed underneath may be years old.
	 */
	public function test_a_price_from_the_shop_is_the_one_sorted_by(): void {
		$this->item( 'pkit_product', 'Typed', [ '_pkit_price' => '$45' ] );
		$sold = $this->item( 'pkit_product', 'In the shop', [ '_pkit_price' => '$1' ] );

		add_filter(
			'pkit_shop_listing',
			static fn ( $listing, int $id ) => $id === $sold ? [
				// A shop that writes thousands with a space.
				'price' => '1 200,00 zł – 3 000,00 zł',
				'low'   => 1200.0,
				'high'  => 3000.0,
			] : $listing,
			10,
			2
		);

		$this->assertSame( [ 'Typed', 'In the shop' ], $this->by_price( 'asc' ) );
	}

	public function test_sorting_by_price_keeps_to_the_view(): void {
		$this->item( 'pkit_product', 'Published', [ '_pkit_price' => '$45' ] );
		$this->item( 'pkit_product', 'Binned', [ '_pkit_price' => '$9' ], 'trash' );
		$this->item( 'pkit_product', 'Cheap draft', [ '_pkit_price' => '$5' ], 'draft' );
		$dear = $this->item( 'pkit_product', 'Dear draft', [ '_pkit_price' => '$500' ], 'draft' );

		$this->assertSame( [ 'Dear draft', 'Cheap draft' ], $this->by_price( 'desc', [ 'post_status' => 'draft' ] ) );
		$this->assertSame( [ 'Binned' ], $this->by_price( 'desc', [ 'post_status' => 'trash' ] ) );

		// Something else narrowed the list first.
		$only = [
			'post_status' => 'draft',
			'post__in'    => [ $dear ],
		];
		$this->assertSame( [ 'Dear draft' ], $this->by_price( 'desc', $only ) );
	}

	/**
	 * @param array<string, mixed> $query
	 * @return string[]
	 */
	private function by_price( string $order, array $query = [] ): array {
		return $this->listed(
			'pkit_product',
			$query + [
				'orderby' => 'pkit_price',
				'order'   => $order,
			]
		);
	}

	/* ── The RSVPs screen ─────────────────────────────── */

	public function test_the_rsvp_screen_lists_events_newest_first_and_misses_none(): void {
		$on = [ '_pkit_rsvp_enabled' => '1' ];
		$this->item( 'pkit_event', 'February', $on + [ '_pkit_start_datetime' => '2027-02-01T18:00' ] );
		$this->item( 'pkit_event', 'April', $on + [ '_pkit_start_datetime' => '2027-04-01T18:00' ] );
		$this->item( 'pkit_event', 'No date yet', $on, 'draft' );
		$this->item( 'pkit_event', 'March', $on + [ '_pkit_start_datetime' => '2027-03-01T18:00' ] );
		$this->item( 'pkit_event', 'Takes none', [ '_pkit_start_datetime' => '2027-05-01T18:00' ] );

		$this->assertSame( [ 'April', 'March', 'February', 'No date yet' ], wp_list_pluck( rsvp_events(), 'post_title' ) );
	}

	/* ── One way to open and close ────────────────────── */

	public function test_there_is_one_address_for_opening_and_closing_a_place(): void {
		$routes = array_filter(
			array_keys( rest_get_server()->get_routes( 'producerkit/v1' ) ),
			static fn ( string $route ): bool => str_contains( $route, '/locations/(?P<id>\d+)/' )
		);

		$this->assertEqualsCanonicalizing(
			[ '/producerkit/v1/locations/(?P<id>\d+)/status', '/producerkit/v1/locations/(?P<id>\d+)/info' ],
			array_values( $routes )
		);
	}
}
