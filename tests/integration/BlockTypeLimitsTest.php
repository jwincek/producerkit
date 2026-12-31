<?php
/**
 * Lists and boards limited to one type, and what each block keeps to itself.
 *
 * An Exhibitions page could not leave workshops out, and a second board on a
 * page took over the first one's filters. The two go together: limiting by type
 * is a reason to put two of them on one page.
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;
use ProducerKit\Core\Taxonomies;

final class BlockTypeLimitsTest extends WP_UnitTestCase {

	/**
	 * @param string[] $types
	 */
	private function event( string $title, array $types, string $start = '+1 week' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_event',
				'post_status' => 'publish',
				'post_title'  => $title,
			]
		);
		update_post_meta( $id, '_pkit_start_datetime', gmdate( 'Y-m-d\TH:i:s', (int) strtotime( $start ) ) );
		wp_set_object_terms( $id, $types, 'pkit_event_type' );

		return $id;
	}

	/**
	 * @param string[]|int[] $types
	 */
	private function product( string $title, array $types, string $status = 'available' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'publish',
				'post_title'  => $title,
			]
		);
		wp_set_object_terms( $id, $types, 'pkit_product_type' );
		Availability\upsert(
			[
				'product_id'     => $id,
				'status'         => $status,
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);

		return $id;
	}

	private static function block( string $name, array $attrs = [] ): string {
		return do_blocks( sprintf( '<!-- wp:producerkit/%s %s /-->', $name, $attrs ? (string) wp_json_encode( $attrs ) : '' ) );
	}

	/**
	 * What the outermost block hands to its script.
	 *
	 * @return array<string, mixed>
	 */
	private static function context( string $html ): array {
		$tags = new WP_HTML_Tag_Processor( $html );
		$tags->next_tag();

		return json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
	}

	/**
	 * The words on each type filter.
	 *
	 * @return string[]
	 */
	private static function event_filters( string $html ): array {
		preg_match_all( '~class="pkit-event-list__filter-btn[^>]*>([^<]+)</button>~s', $html, $m );

		return array_map( 'html_entity_decode', $m[1] );
	}

	/* ── Events ────────────────────────────────────────── */

	public function test_an_event_list_can_show_one_type(): void {
		$this->event( 'Winter Show', [ 'Exhibition' ] );
		$this->event( 'Linocut Class', [ 'Workshop' ] );
		$this->event( 'Autumn Show', [ 'Exhibition' ], '-1 month' );
		$this->event( 'Etching Class', [ 'Workshop' ], '-1 month' );

		$html = self::block(
			'event-list',
			[
				'eventType'      => 'exhibition',
				'showPastEvents' => true,
			]
		);

		$this->assertStringContainsString( 'Winter Show', $html );
		$this->assertStringContainsString( 'Autumn Show', $html );
		$this->assertStringNotContainsString( 'Linocut Class', $html );
		$this->assertStringNotContainsString( 'Etching Class', $html, 'Past events are limited too.' );
		$this->assertSame( [], self::event_filters( $html ), 'One type leaves nothing to choose between.' );
	}

	/**
	 * Showing everything would put workshops on a page called Exhibitions.
	 */
	public function test_a_type_that_was_deleted_matches_nothing(): void {
		$this->event( 'Linocut Class', [ 'Workshop' ] );
		$this->product( 'Heron', [ 'Print' ] );

		$this->assertStringNotContainsString( 'Linocut Class', self::block( 'event-list', [ 'eventType' => 'exhibition' ] ) );
		$this->assertStringNotContainsString( 'Heron', self::block( 'availability-board', [ 'productType' => 'original' ] ) );
	}

	/**
	 * It is on this list because it is a workshop.
	 */
	public function test_an_event_with_two_types_is_named_by_the_one_asked_for(): void {
		$this->event( 'Print Week', [ 'Exhibition', 'Workshop' ] );

		$badge = '~pkit-event-card__type-badge">\s*%s\s*<~';

		$this->assertMatchesRegularExpression( sprintf( $badge, 'Exhibition' ), self::block( 'event-list' ) );
		$this->assertMatchesRegularExpression( sprintf( $badge, 'Workshop' ), self::block( 'event-list', [ 'eventType' => 'workshop' ] ) );
	}

	/**
	 * The buttons came from every type in use, so one whose events were all
	 * over emptied the page.
	 */
	public function test_the_filters_are_the_types_in_the_list(): void {
		$this->event( 'Winter Show', [ 'Exhibition' ] );
		$this->event( 'Linocut Class', [ 'Class & Workshop' ] );
		$this->event( 'Summer Fair', [ 'Art Fair' ], '-1 month' );

		$this->assertSame( [ 'All Events', 'Class & Workshop', 'Exhibition' ], self::event_filters( self::block( 'event-list' ) ) );
		$this->assertSame(
			[ 'All Events', 'Art Fair', 'Class & Workshop', 'Exhibition' ],
			self::event_filters( self::block( 'event-list', [ 'showPastEvents' => true ] ) )
		);
	}

	/**
	 * Each filter finds an event by any of its types, and a section's heading
	 * goes with its last event.
	 */
	public function test_events_and_sections_say_every_type_they_hold(): void {
		$this->event( 'Winter Show', [ 'Art Fair', 'Open Studio' ] );
		$this->event( 'Linocut Class', [ 'Workshop' ] );
		$this->event( 'Summer Fair', [ 'Art Fair' ], '-1 month' );
		$html = self::block( 'event-list', [ 'showPastEvents' => true ] );

		$this->assertSame( [ 'All Events', 'Art Fair', 'Open Studio', 'Workshop' ], self::event_filters( $html ) );

		$tags  = new WP_HTML_Tag_Processor( $html );
		$found = [];
		while ( $tags->next_tag() ) {
			if ( 'state.isEventHidden' !== $tags->get_attribute( 'data-wp-bind--hidden' ) ) {
				continue;
			}
			$types = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true )['eventTypes'];
			sort( $types );
			$found[] = strtok( (string) $tags->get_attribute( 'class' ), ' ' ) . ': ' . implode( ', ', $types );
		}

		$this->assertSame(
			[
				'pkit-event-list__section: art-fair, open-studio, workshop',
				'pkit-event-card: art-fair, open-studio',
				'pkit-event-card: workshop',
				'pkit-event-list__section: art-fair',
				'pkit-event-card: art-fair',
			],
			$found
		);
	}

	/* ── The board ─────────────────────────────────────── */

	public function test_a_board_can_show_one_type(): void {
		$this->product( 'Heron Linocut', [ 'Print' ] );
		$this->product( 'Night Field', [ 'Original' ] );

		$html = self::block( 'availability-board', [ 'productType' => 'print' ] );

		$this->assertStringContainsString( 'Heron Linocut', $html );
		$this->assertStringNotContainsString( 'Night Field', $html );
		$this->assertStringNotContainsString( 'setProductTypeFilter', $html, 'One type leaves nothing to choose between.' );
		$this->assertSame( 1, self::context( $html )['totalItems'] );
	}

	/**
	 * As it does in a Query Loop, or on the type's own archive.
	 */
	public function test_a_type_brings_the_types_under_it(): void {
		$print  = self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => 'Print',
				'slug'     => 'print',
			]
		);
		$giclee = self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => 'Giclée',
				'parent'   => $print,
			]
		);
		$this->product( 'Heron Linocut', [ $print ] );
		$this->product( 'Marsh at Dusk', [ $giclee ] );
		$this->product( 'Both Ways', [ $print, $giclee ] );
		$this->product( 'Night Field', [ 'Original' ] );

		$html = self::block( 'availability-board', [ 'productType' => 'print' ] );

		$this->assertStringContainsString( 'Marsh at Dusk', $html );
		$this->assertStringNotContainsString( 'Night Field', $html );
		$this->assertSame( 3, self::context( $html )['totalItems'], 'Something with both types is listed once.' );
	}

	/**
	 * Otherwise a board of prints has a heading that says Card Set.
	 */
	public function test_a_board_of_one_type_is_headed_by_it(): void {
		$this->product( 'Heron Notecards', [ 'Card Set', 'Print' ] );

		$heading = '~group-title">\s*%s\s*<~';

		$this->assertMatchesRegularExpression( sprintf( $heading, 'Card Set' ), self::block( 'availability-board' ) );
		$this->assertMatchesRegularExpression( sprintf( $heading, 'Print' ), self::block( 'availability-board', [ 'productType' => 'print' ] ) );
	}

	/**
	 * The board offers both types as filters, so both have to find it.
	 */
	public function test_a_product_with_two_types_can_be_found_by_either(): void {
		$this->product( 'Heron Notecards', [ 'Card Set', 'Print' ] );

		$this->assertSame( [ 'card-set', 'print' ], self::context( self::block( 'availability-board' ) )['allItems'][0]['types'] );
	}

	public function test_the_type_to_lead_with_comes_first_and_keeps_its_name(): void {
		$this->assertSame( [ [ 'b', 'a', 'c' ], [ 'B', 'A', 'C' ] ], Taxonomies\lead_with( [ 'a', 'b', 'c' ], [ 'A', 'B', 'C' ], 'b' ) );
		$this->assertSame( [ [ 'a', 'b' ], [ 'A', 'B' ] ], Taxonomies\lead_with( [ 'a', 'b' ], [ 'A', 'B' ], 'z' ) );
		$this->assertSame( [ [], [] ], Taxonomies\lead_with( [], [], '' ) );
	}

	/* ── What starts hidden ────────────────────────────── */

	public function test_the_board_starts_with_the_statuses_it_was_given(): void {
		$this->product( 'Heron', [ 'Print' ] );

		$on = static fn ( array $attrs ): array => array_keys( array_filter( self::context( self::block( 'availability-board', $attrs ) )['activeStatuses'] ) );

		$this->assertSame( [ 'abundant', 'available', 'limited' ], $on( [] ) );
		$this->assertSame( [ 'limited', 'sold_out' ], $on( [ 'defaultStatuses' => [ 'sold_out', 'limited' ] ] ) );
	}

	/**
	 * With none ticked nothing is hidden, and the sentence above the board has
	 * to say so rather than list all five as hidden.
	 */
	public function test_no_statuses_means_all_of_them(): void {
		$this->product( 'Heron', [ 'Print' ] );

		$context = self::context( self::block( 'availability-board', [ 'defaultStatuses' => [] ] ) );

		$this->assertNotContains( false, $context['activeStatuses'] );
		$this->assertSame( $context['activeStatuses'], $context['defaultStatuses'] );
	}

	/**
	 * The statuses are listed in block.json too, which cannot ask PHP for them.
	 */
	public function test_the_saved_statuses_are_the_real_ones(): void {
		$attributes = WP_Block_Type_Registry::get_instance()->get_registered( 'producerkit/availability-board' )->attributes;

		$this->assertSame( Availability\valid_statuses(), $attributes['defaultStatuses']['items']['enum'] );
	}

	/* ── Each block keeps its own choices ──────────────── */

	/**
	 * Two boards on a page each hold their own items. In the page's shared
	 * state the second one's replaced the first's.
	 */
	public function test_two_boards_do_not_share_their_items(): void {
		$this->product( 'Heron Linocut', [ 'Print' ] );
		$this->product( 'Marsh', [ 'Print' ] );
		$this->product( 'Night Field', [ 'Original' ] );

		$prints    = self::context( self::block( 'availability-board', [ 'productType' => 'print' ] ) );
		$originals = self::context( self::block( 'availability-board', [ 'productType' => 'original' ] ) );

		$this->assertCount( 2, $prints['allItems'] );
		$this->assertCount( 1, $originals['allItems'] );
		$this->assertSame( [], wp_interactivity_state( 'producerkit' )['allItems'] ?? [] );
	}

	/**
	 * Every filter a visitor can touch has to be read from the block, never
	 * from the state the whole page shares.
	 */
	public function test_no_filter_is_kept_in_the_shared_state(): void {
		$root = dirname( __DIR__, 2 );

		foreach (
			[
				'availability-board' => [ 'activeStatuses', 'allStatuses', 'activeType', 'activeTraits', 'allItems', 'totalItems', 'filtersOpen', 'defaultStatuses' ],
				'event-list'         => [ 'activeEventType' ],
			] as $name => $keys
		) {
			$source = file_get_contents( "{$root}/assets/js/interactivity/{$name}.js" )
				. file_get_contents( "{$root}/blocks/{$name}/render.php" );

			$this->assertStringNotContainsString( 'wp_interactivity_state(', $source, $name );

			foreach ( $keys as $key ) {
				$this->assertDoesNotMatchRegularExpression( '/\bstate\.' . $key . '\b/', $source, "{$name}: {$key}" );
				$this->assertMatchesRegularExpression( '/\bctx\.' . $key . '\b|getContext\(\)\.' . $key . '\b/', $source, "{$name}: {$key}" );
				$this->assertStringContainsString( "'{$key}'", $source, "{$name}: {$key} is never set." );
			}
		}
	}

	/* ── Wording and names ─────────────────────────────── */

	/**
	 * A default written in block.json is saved as it stands, in English, and no
	 * translation can reach it.
	 *
	 * @dataProvider empty_blocks
	 */
	public function test_the_empty_message_can_be_translated( string $name, string $english ): void {
		$this->assertSame( '', WP_Block_Type_Registry::get_instance()->get_registered( "producerkit/{$name}" )->attributes['emptyMessage']['default'] );
		$this->assertStringContainsString( $english, html_entity_decode( self::block( $name ), ENT_QUOTES ) );

		$translate = static fn ( string $translated, string $text ): string => $text === $english ? 'Nichts da.' : $translated;
		add_filter( 'gettext_producerkit', $translate, 10, 2 );
		$translated = self::block( $name );
		remove_filter( 'gettext_producerkit', $translate );

		$this->assertStringContainsString( 'Nichts da.', $translated );
		$this->assertStringContainsString( 'On holiday', self::block( $name, [ 'emptyMessage' => 'On holiday' ] ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function empty_blocks(): array {
		return [
			'events' => [ 'event-list', 'No upcoming events right now — check back soon!' ],
			'board'  => [ 'availability-board', "Check back soon — we're updating what's available this week!" ],
		];
	}

	/**
	 * The editor shows the same words, from its own copy.
	 *
	 * @dataProvider empty_blocks
	 */
	public function test_the_editor_uses_the_same_empty_message( string $name, string $english ): void {
		$this->assertStringContainsString( $english, (string) file_get_contents( dirname( __DIR__, 2 ) . "/blocks/{$name}/index.js" ) );
	}

	/**
	 * No default a block saves may be a sentence, for the same reason.
	 */
	public function test_no_block_saves_wording_as_a_default(): void {
		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( ! str_starts_with( $name, 'producerkit/' ) ) {
				continue;
			}

			foreach ( (array) $type->attributes as $key => $attribute ) {
				if ( is_string( $attribute['default'] ?? null ) ) {
					$this->assertStringNotContainsString( ' ', $attribute['default'], "{$name} {$key}" );
				}
			}
		}
	}

	public function test_payment_options_can_be_left_off(): void {
		$location = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
				'post_title'  => 'The Studio',
			]
		);
		update_post_meta( $location, '_pkit_payment_methods', wp_slash( '[{"type":"venmo","value":"studio","label":""}]' ) );

		foreach ( [ 'location-info', 'stand-status-banner' ] as $name ) {
			$this->assertStringContainsString( 'venmo.com', self::block( $name ), $name );
			$this->assertStringNotContainsString( 'venmo.com', self::block( $name, [ 'showPayments' => false ] ), $name );
		}
	}
}
