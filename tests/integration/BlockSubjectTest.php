<?php
/**
 * What a block shows when nobody picked anything.
 *
 * Eight blocks show one product, event or location. Each used to print nothing
 * until its ID was picked by hand, so none of them worked in a template or a
 * Query Loop. Rendered here as a page would render them, because the part that
 * goes wrong silently is WordPress not passing the context along.
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;
use ProducerKit\Core\Locations;

final class BlockSubjectTest extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $GLOBALS['post'] );

		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $args
	 */
	private function item( string $type, string $title, array $args = [] ): int {
		$id = (int) self::factory()->post->create(
			array_merge(
				[
					'post_type'   => $type,
					'post_status' => 'publish',
					'post_title'  => $title,
				],
				$args
			)
		);

		if ( 'pkit_product' === $type ) {
			Availability\upsert(
				[
					'product_id'     => $id,
					'status'         => 'available',
					'effective_date' => current_time( 'Y-m-d' ),
				]
			);
		}

		if ( 'pkit_event' === $type ) {
			update_post_meta( $id, '_pkit_start_datetime', gmdate( 'Y-m-d\TH:i:s', time() + WEEK_IN_SECONDS ) );
		}

		if ( 'pkit_location' === $type ) {
			update_post_meta( $id, '_pkit_hours', 'Hours of ' . $title );
		}

		return $id;
	}

	/** Render a block as part of a post's own page. */
	private function on_page_of( int $id, string $markup ): string {
		$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standing on this page is what is being tested.

		return do_blocks( $markup );
	}

	private static function block( string $name, array $attrs = [] ): string {
		return sprintf( '<!-- wp:producerkit/%s %s /-->', $name, $attrs ? (string) wp_json_encode( $attrs ) : '' );
	}

	private static function loop( string $type, string $inner ): string {
		return do_blocks(
			'<!-- wp:query {"queryId":1,"query":{"perPage":12,"pages":0,"offset":0,"postType":"' . $type . '","order":"asc","orderBy":"title","inherit":false}} -->'
			. '<div class="wp-block-query"><!-- wp:post-template -->' . $inner . '<!-- /wp:post-template --></div><!-- /wp:query -->'
		);
	}

	/**
	 * Every block that shows one item, what it shows, and where that is saved.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function blocks(): array {
		return [
			'product card'       => [ 'product-card', 'pkit_product', 'productId' ],
			'availability badge' => [ 'availability-badge', 'pkit_product', 'productId' ],
			'event card'         => [ 'event-card', 'pkit_event', 'eventId' ],
			'location info'      => [ 'location-info', 'pkit_location', 'locationId' ],
			'hours'              => [ 'stand-hours-schedule', 'pkit_location', 'locationId' ],
			'status banner'      => [ 'stand-status-banner', 'pkit_location', 'locationId' ],
		];
	}

	/* ── Following the page ────────────────────────────── */

	/**
	 * @dataProvider blocks
	 */
	public function test_it_shows_the_item_whose_page_this_is( string $name, string $type ): void {
		$this->item( $type, 'Another One' );
		$here = $this->item( $type, 'The One Here' );

		$html = $this->on_page_of( $here, self::block( $name ) );

		$this->assertStringContainsString( 'The One Here', $html );
		$this->assertStringNotContainsString( 'Another One', $html );
	}

	/**
	 * @dataProvider blocks
	 */
	public function test_a_query_loop_gives_each_item_its_own( string $name, string $type ): void {
		$this->item( $type, 'Alpha' );
		$this->item( $type, 'Beta' );

		// Standing on some other page, which must not get in the way.
		$GLOBALS['post'] = get_post( $this->item( 'page', 'Shop' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As above.

		$items = preg_split( '~(?=<li )~', self::loop( $type, self::block( $name ) ) );

		$this->assertCount( 3, $items );
		$this->assertStringContainsString( 'Alpha', $items[1] );
		$this->assertStringNotContainsString( 'Beta', $items[1] );
		$this->assertStringContainsString( 'Beta', $items[2] );
	}

	/**
	 * @dataProvider blocks
	 */
	public function test_a_picked_item_wins_over_the_page( string $name, string $type, string $saved_as ): void {
		$picked = $this->item( $type, 'Picked' );
		$here   = $this->item( $type, 'The One Here' );

		$html = $this->on_page_of( $here, self::block( $name, [ $saved_as => $picked ] ) );

		$this->assertStringContainsString( 'Picked', $html );
		$this->assertStringNotContainsString( 'The One Here', $html );
	}

	/**
	 * Quietly showing something else would be worse than a gap.
	 *
	 * @dataProvider blocks
	 */
	public function test_a_picked_item_that_has_gone_is_not_replaced( string $name, string $type, string $saved_as ): void {
		$picked = $this->item( $type, 'Picked', [ 'post_status' => 'draft' ] );
		$here   = $this->item( $type, 'The One Here' );

		$this->assertSame( '', trim( $this->on_page_of( $here, self::block( $name, [ $saved_as => $picked ] ) ) ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function one_item_blocks(): array {
		return [
			'product card'       => [ 'product-card' ],
			'availability badge' => [ 'availability-badge' ],
			'event card'         => [ 'event-card' ],
		];
	}

	/**
	 * @dataProvider one_item_blocks
	 */
	public function test_a_page_about_something_else_shows_nothing( string $name ): void {
		$this->item( 'pkit_product', 'Heron' );
		$this->item( 'pkit_event', 'Opening' );

		$this->assertSame( '', trim( $this->on_page_of( $this->item( 'page', 'About' ), self::block( $name ) ) ) );
	}

	/* ── Who may see it ────────────────────────────────── */

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, string>}>
	 */
	public static function withheld(): array {
		$cases = [];

		foreach ( self::blocks() as $label => [ $name, $type, $saved_as ] ) {
			foreach (
				[
					'draft'    => [ 'post_status' => 'draft' ],
					'private'  => [ 'post_status' => 'private' ],
					'password' => [ 'post_password' => 'secret' ],
				] as $state => $args
			) {
				$cases[ "{$label}, {$state}" ] = [ $name, $type, $saved_as, $args ];
			}
		}

		return $cases;
	}

	/**
	 * @dataProvider withheld
	 *
	 * @param array<string, string> $state
	 */
	public function test_a_visitor_is_never_shown_an_unpublished_item( string $name, string $type, string $saved_as, array $state ): void {
		$hidden = $this->item( $type, 'Hidden', $state );

		$this->assertSame( '', trim( $this->on_page_of( $hidden, self::block( $name ) ) ), 'On its own page.' );
		$this->assertSame(
			'',
			trim( $this->on_page_of( $this->item( 'page', 'About' ), self::block( $name, [ $saved_as => $hidden ] ) ) ),
			'Picked on another page.'
		);
	}

	/**
	 * Somebody laying out a page for a draft has to see what is on it. The same
	 * draft picked on another page stays hidden, so they see what visitors do.
	 */
	public function test_an_author_previewing_a_draft_sees_the_block(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$draft = $this->item( 'pkit_product', 'Unfinished', [ 'post_status' => 'draft' ] );

		$this->assertStringContainsString( 'Unfinished', $this->on_page_of( $draft, self::block( 'product-card' ) ) );
		$this->assertSame(
			'',
			trim( $this->on_page_of( $this->item( 'page', 'About' ), self::block( 'product-card', [ 'productId' => $draft ] ) ) )
		);
	}

	/* ── The main location ─────────────────────────────── */

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function location_blocks(): array {
		return [
			'location info' => [ 'location-info' ],
			'hours'         => [ 'stand-hours-schedule' ],
			'status banner' => [ 'stand-status-banner' ],
		];
	}

	/**
	 * @dataProvider location_blocks
	 */
	public function test_any_other_page_shows_the_main_location( string $name ): void {
		$this->item( 'pkit_location', 'The Studio' );

		$this->assertStringContainsString( 'The Studio', $this->on_page_of( $this->item( 'page', 'Contact' ), self::block( $name ) ) );
		$this->assertStringContainsString( 'The Studio', $this->on_page_of( $this->item( 'pkit_product', 'Heron' ), self::block( $name ) ) );
	}

	/**
	 * @dataProvider location_blocks
	 */
	public function test_no_location_at_all_shows_nothing( string $name ): void {
		$this->assertSame( '', trim( do_blocks( self::block( $name ) ) ) );
	}

	/**
	 * Adding a market in spring must not move every block on the site to it.
	 */
	public function test_a_second_location_does_not_take_over(): void {
		$studio = $this->item( 'pkit_location', 'The Studio', [ 'post_date' => '2026-01-01 09:00:00' ] );
		$this->item( 'pkit_location', 'Spring Market', [ 'post_date' => '2026-06-01 09:00:00' ] );

		$this->assertSame( $studio, Locations\main_id() );
	}

	/**
	 * A retailer that carries your goods is not where someone visits you.
	 */
	public function test_a_retailer_is_only_the_main_location_when_there_is_no_other(): void {
		$shop = $this->item( 'pkit_location', 'Corner Shop', [ 'post_date' => '2026-01-01 09:00:00' ] );
		update_post_meta( $shop, '_pkit_location_type', 'retailer' );
		$this->assertSame( $shop, Locations\main_id() );

		$studio = $this->item( 'pkit_location', 'The Studio', [ 'post_date' => '2026-06-01 09:00:00' ] );
		$this->assertSame( $studio, Locations\main_id() );
	}

	/**
	 * A location kept behind a password is quite likely somebody's home.
	 */
	public function test_a_withheld_location_is_never_the_main_one(): void {
		$this->item( 'pkit_location', 'Home', [ 'post_password' => 'secret' ] );
		$this->item( 'pkit_location', 'Not Yet', [ 'post_status' => 'draft' ] );

		$this->assertSame( 0, Locations\main_id() );
		$this->assertSame(
			[
				'id'   => 0,
				'name' => '',
			],
			Locations\main_for_editor()
		);
	}

	/**
	 * Without one the customer isn't told where to come.
	 */
	public function test_the_preorder_form_collects_from_the_main_location(): void {
		$this->item( 'pkit_product', 'Heron' );
		$studio = $this->item( 'pkit_location', 'The Studio' );

		$html = do_blocks( self::block( 'preorder-form' ) );

		$this->assertStringContainsString( '"locationId":' . $studio, html_entity_decode( $html ) );
	}

	/* ── The two halves agree ──────────────────────────── */

	/**
	 * WordPress only passes a block the context its block.json asks for, and
	 * says nothing when it was never asked.
	 */
	public function test_every_block_that_follows_the_page_asks_where_it_is(): void {
		$follows = 0;

		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/blocks/*', GLOB_ONLYDIR ) as $dir ) {
			$name    = basename( $dir );
			$render  = (string) file_get_contents( $dir . '/render.php' );
			$script  = (string) file_get_contents( $dir . '/index.js' );
			$context = WP_Block_Type_Registry::get_instance()->get_registered( 'producerkit/' . $name )->uses_context;

			if ( ! str_contains( $script, 'controls.subjectOf(' ) ) {
				$this->assertStringNotContainsString( 'BlockSubject', $render, "{$name}: the page follows and the editor does not." );
				continue;
			}

			++$follows;
			$this->assertContains( 'postId', $context, $name );
			$this->assertContains( 'postType', $context, $name );

			// Stand Quick Toggle is for the editor and prints nothing.
			if ( 'stand-toggle' !== $name ) {
				$this->assertStringContainsString( 'BlockSubject', $render, "{$name}: the editor follows and the page does not." );
			}
		}

		$this->assertSame( 8, $follows );
	}

	/**
	 * The shared editor script has to be loaded before the blocks that use it.
	 */
	public function test_the_shared_controls_are_registered_and_asked_for(): void {
		$this->assertTrue( wp_script_is( 'pkit-block-controls', 'registered' ) );
		$this->assertSame( 'producerkit', wp_scripts()->query( 'pkit-block-controls' )->textdomain );

		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/blocks/*/index.js' ) as $script ) {
			$asset = require dirname( $script ) . '/index.asset.php';

			$this->assertSame(
				str_contains( (string) file_get_contents( $script ), 'window.pkitBlockControls' ),
				in_array( 'pkit-block-controls', $asset['dependencies'], true ),
				basename( dirname( $script ) )
			);
		}
	}
}
