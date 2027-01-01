<?php
/**
 * What kind of place a location is, and what follows from it.
 *
 * The plugin began with one farm stand and named everything after it. A
 * studio is opened and closed just the same, so it gets the same button, and
 * nothing that is hard to rename later says "stand".
 */

declare(strict_types=1);

use ProducerKit\Core\Locations;
use ProducerKit\ProducerProfiles\Profiles;

class LocationTypesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		\ProducerKit\Core\Post_Types\register();
		\ProducerKit\Core\Taxonomies\register();
		\ProducerKit\Core\Meta_Fields\register();
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		\ProducerKit\Core\Meta_Fields\register();
		parent::tear_down();
	}

	private function trade( string $slug ): void {
		update_option( Profiles\OPTION, [ $slug ] );
		\ProducerKit\Core\Meta_Fields\register();
	}

	private function place( string $title, string $type = '' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
				'post_title'  => $title,
			]
		);
		if ( '' !== $type ) {
			update_post_meta( $id, '_pkit_location_type', $type );
		}
		return $id;
	}

	/* ── Who gets the button ──────────────────────────── */

	public function test_the_places_you_open_yourself_get_the_button(): void {
		$stand  = $this->place( 'A stand', 'stand' );
		$studio = $this->place( 'B studio', 'studio' );
		$this->place( 'C market', 'market' );
		$this->place( 'D shop', 'retailer' );
		// Saved with a title and nothing else, so no type is stored. The
		// editor shows it as the default, which is one of these.
		$plain = $this->place( 'E plain' );

		$expected = [ $stand, $studio, $plain ];

		$this->assertSame( $expected, wp_list_pluck( Locations\with_switch(), 'ID' ) );

		$listed = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/locations/status' ) )->get_data();
		$this->assertSame( $expected, array_column( $listed, 'id' ) );

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$bar = new WP_Admin_Bar();
		\ProducerKit\LocationStatus\AdminBar\add_nodes( $bar );

		foreach ( $expected as $id ) {
			$this->assertNotNull( $bar->get_node( "pkit-location-{$id}-toggle" ) );
		}
		$this->assertStringContainsString( 'Locations (0/3 open)', $bar->get_node( 'pkit-locations' )->title );
	}

	public function test_a_single_place_is_called_by_its_own_name(): void {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$id = $this->place( 'Ink & Paper', 'studio' );

		$bar = new WP_Admin_Bar();
		\ProducerKit\LocationStatus\AdminBar\add_nodes( $bar );
		$this->assertStringContainsString( ': closed', $bar->get_node( 'pkit-locations' )->title );
		$this->assertStringContainsString( 'Ink &amp; Paper', $bar->get_node( 'pkit-locations' )->title );
		$this->assertSame( 'Mark as open', $bar->get_node( "pkit-location-{$id}-toggle" )->title );

		update_post_meta( $id, '_pkit_is_open', true );
		$bar = new WP_Admin_Bar();
		\ProducerKit\LocationStatus\AdminBar\add_nodes( $bar );
		$this->assertStringContainsString( ': open', $bar->get_node( 'pkit-locations' )->title );
		$this->assertSame( 'Mark as closed', $bar->get_node( "pkit-location-{$id}-toggle" )->title );
	}

	/* ── What a new one is ────────────────────────────── */

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function trades(): array {
		return [
			'farm'        => [ 'farm', 'stand' ],
			'beekeeping'  => [ 'beekeeping', 'stand' ],
			'visual arts' => [ 'visual-arts', 'studio' ],
			'woodworking' => [ 'woodworking', 'studio' ],
		];
	}

	/**
	 * @dataProvider trades
	 */
	public function test_a_new_place_suits_the_trade( string $trade, string $type ): void {
		$this->trade( $trade );

		$this->assertSame( $type, Locations\default_type() );
		$this->assertSame( $type, get_post_meta( $this->place( 'New' ), '_pkit_location_type', true ) );
		// with_switch() counts a place with no type stored on the strength of this.
		$this->assertContains( $type, Locations\OPENED_BY_HAND );
	}

	/* ── What people read ─────────────────────────────── */

	/** The stored word was printed with a capital: "On-farm", and never translated. */
	public function test_visitors_read_the_name_the_editor_offers(): void {
		$id   = $this->place( 'Ink and Paper', 'studio' );
		$card = render_block(
			[
				'blockName'    => 'producerkit/location-info',
				'attrs'        => [ 'locationId' => $id ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);
		$info = rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/locations/{$id}/info" ) )->get_data();

		ob_start();
		do_action( 'manage_pkit_location_posts_custom_column', 'pkit_loc_type', $id );
		$column = (string) ob_get_clean();

		$this->assertStringContainsString( 'Studio or Workshop', $card );
		$this->assertStringContainsString( 'Studio or Workshop', \ProducerKit\Core\SingleContent\render_location_details( get_post( $id ) ) );
		$this->assertSame( 'Studio or Workshop', $column );
		$this->assertSame( 'Studio or Workshop', $info['type_label'] );
		$this->assertSame( 'studio', $info['type'] );
	}

	public function test_an_unknown_type_is_still_readable(): void {
		$this->assertSame( 'Warehouse', Locations\type_label( $this->place( 'Depot', 'warehouse' ) ) );
	}

	/* ── Names that last ──────────────────────────────── */

	/** Saved in pages, called by other software, or typed by hand: hard to change once anybody uses them. */
	public function test_no_lasting_name_is_about_a_stand(): void {
		$names = array_merge(
			array_keys( \ProducerKit\get_registered_modules() ),
			array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ),
			array_filter( array_keys( rest_get_server()->get_routes() ), static fn ( string $route ): bool => str_starts_with( $route, '/producerkit/' ) ),
			array_map( static fn ( $ability ): string => $ability->get_name(), wp_get_abilities() )
		);

		$this->assertContains( 'producerkit/opening-hours', $names );
		$this->assertContains( 'producerkit/open-closed-banner', $names );
		$this->assertContains( 'producerkit/open-closed-switch', $names );
		$this->assertContains( 'producerkit/set-location-status', $names );
		$this->assertSame( [], array_values( preg_grep( '/stand/i', $names ) ) );
	}

	/** WordPress serves the post type at /locations. A route of ours there would be hidden, or hide it. */
	public function test_wordpress_still_serves_the_locations_themselves(): void {
		$id   = $this->place( 'Ink and Paper', 'retailer' );
		$list = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/locations' ) )->get_data();

		$this->assertSame( [ $id ], array_column( $list, 'id' ) );
		$this->assertArrayHasKey( 'rendered', $list[0]['title'] );
	}
}
