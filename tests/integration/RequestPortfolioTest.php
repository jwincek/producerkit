<?php
/**
 * From a finished request to a draft in the catalog, carrying over nothing
 * that belongs to the customer.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Admin;
use ProducerKit\Commissions\Portfolio;
use ProducerKit\Commissions\Store;
use ProducerKit\ProducerProfiles\Profiles;

final class RequestPortfolioTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%pkit_commission_rate%'" );

		$this->trade( 'visual-arts' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		\ProducerKit\Core\Post_Types\register();

		parent::tear_down();
	}

	private function trade( string ...$slugs ): void {
		update_option( Profiles\OPTION, $slugs );
		\ProducerKit\Core\Post_Types\register();
	}

	/** A request that has got as far as `$status`. */
	private function request( string $status = 'complete', array $with = [] ): int {
		global $wpdb;

		$made = Store\create(
			$with + [
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'phone'       => '555-0100',
				'description' => 'A logo for the cafe I have not told anybody about.',
				'links'       => 'https://example.com/secret-cafe',
			]
		);
		$this->assertIsArray( $made );

		$wpdb->update(
			Store\table_name(),
			[
				'status'       => $status,
				'quoted_price' => 314159,
				'scope'        => 'Three sketches, then one logo.',
				'maker_note'   => 'Lovely to meet you, Dana.',
			],
			[ 'id' => $made['id'] ]
		);

		return (int) $made['id'];
	}

	private function press( int $id ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$id}/product" ) );
	}

	private function screen(): string {
		ob_start();
		Admin\render_page();

		return (string) ob_get_clean();
	}

	/* ── What the draft has in it ─────────────────────────────── */

	public function test_it_starts_a_draft(): void {
		$answer = $this->press( $this->request() );

		$this->assertSame( 201, $answer->get_status() );

		$work = get_post( $answer->get_data()['id'] );
		$this->assertSame( 'pkit_product', $work->post_type );
		$this->assertSame( 'draft', $work->post_status );
		$this->assertSame( get_current_user_id(), (int) $work->post_author );
		$this->assertStringContainsString( "post={$work->ID}&action=edit", $answer->get_data()['edit_url'] );
	}

	/**
	 * Looked for everywhere a post keeps anything, so that a field added to
	 * either side later is covered too.
	 */
	public function test_nothing_of_the_customers_comes_with_it(): void {
		$id   = $this->press( $this->request() )->get_data()['id'];
		$work = wp_json_encode(
			[
				get_post( $id ),
				get_post_meta( $id ),
				wp_get_object_terms( $id, get_object_taxonomies( 'pkit_product' ), [ 'fields' => 'names' ] ),
				get_comments( [ 'post_id' => $id ] ),
			]
		);

		// Whole numbers, and long ones: "555" was also the work's own ID once.
		foreach ( [ 'Dana', 'Rivers', 'dana@', '555-0100', 'cafe', 'logo', 'sketches', '314159' ] as $theirs ) {
			$this->assertStringNotContainsStringIgnoringCase( $theirs, $work );
		}
		$this->assertSame( '', get_post( $id )->post_content );
	}

	public function test_the_kind_and_material_do(): void {
		$type     = self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => 'Signwriting',
			]
		);
		$taxonomy = taxonomy_exists( 'pkit_material' );
		$request  = [ 'product_type' => 'signwriting' ];

		if ( $taxonomy ) {
			$material = self::factory()->term->create(
				[
					'taxonomy' => 'pkit_material',
					'name'     => 'Gold Leaf',
				]
			);
			$request += [ 'material' => 'gold-leaf' ];
		}

		$id = $this->press( $this->request( 'complete', $request ) )->get_data()['id'];

		$this->assertSame( [ $type ], wp_get_object_terms( $id, 'pkit_product_type', [ 'fields' => 'ids' ] ) );
		if ( $taxonomy ) {
			$this->assertSame( [ $material ], wp_get_object_terms( $id, 'pkit_material', [ 'fields' => 'ids' ] ) );
		}
	}

	public function test_a_kind_since_deleted_is_left_out(): void {
		$type    = self::factory()->term->create(
			[
				'taxonomy' => 'pkit_product_type',
				'name'     => 'Signwriting',
			]
		);
		$request = $this->request( 'complete', [ 'product_type' => 'signwriting' ] );
		wp_delete_term( $type, 'pkit_product_type' );

		$id = $this->press( $request )->get_data()['id'];

		$this->assertSame( [], wp_get_object_terms( $id, 'pkit_product_type', [ 'fields' => 'ids' ] ) );
		$this->assertFalse( get_term_by( 'slug', 'signwriting', 'pkit_product_type' ), 'And not brought back.' );
	}

	/* ── Once ─────────────────────────────────────────────────── */

	public function test_pressing_again_finds_the_same_one(): void {
		$request = $this->request();
		$first   = $this->press( $request )->get_data();
		wp_publish_post( $first['id'] );

		$second = $this->press( $request );

		$this->assertSame( 200, $second->get_status() );
		$this->assertSame( $first['id'], $second->get_data()['id'] );
		$this->assertFalse( $second->get_data()['created'] );
	}

	/** @dataProvider ways_to_be_gone */
	public function test_one_that_is_gone_can_be_started_again( bool $for_good ): void {
		$request = $this->request();
		$first   = $this->press( $request )->get_data()['id'];
		$for_good ? wp_delete_post( $first, true ) : wp_trash_post( $first );

		$this->assertStringContainsString( 'class="button pkit-add-work"', $this->screen() );

		$second = $this->press( $request );
		$this->assertSame( 201, $second->get_status() );
		$this->assertNotSame( $first, $second->get_data()['id'] );
	}

	public static function ways_to_be_gone(): array {
		return [
			'in the trash' => [ false ],
			'deleted'      => [ true ],
		];
	}

	/* ── When, and who ────────────────────────────────────────── */

	/** @dataProvider not_finished */
	public function test_only_a_finished_request_has_something_to_show( string $status ): void {
		$answer = $this->press( $this->request( $status ) );

		$this->assertSame( 409, $answer->get_status() );
		$this->assertSame( 0, (int) wp_count_posts( 'pkit_product' )->draft );
		$this->assertStringNotContainsString( 'class="button pkit-add-work"', $this->screen() );
	}

	public static function not_finished(): array {
		return [
			'new'         => [ 'new' ],
			'in progress' => [ 'in_progress' ],
			'declined'    => [ 'declined' ],
			'cancelled'   => [ 'cancelled' ],
		];
	}

	public function test_a_request_that_does_not_exist(): void {
		$this->assertSame( 404, $this->press( 999999 )->get_status() );
	}

	/** @dataProvider roles */
	public function test_who_may( string $role, int $status ): void {
		$request = $this->request();
		wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( [ 'role' => $role ] ) );

		$this->assertSame( $status, $this->press( $request )->get_status() );
	}

	public static function roles(): array {
		return [
			'an editor'     => [ 'editor', 201 ],
			'an author'     => [ 'author', 403 ],
			'a contributor' => [ 'contributor', 403 ],
			'a visitor'     => [ '', 401 ],
		];
	}

	/** @dataProvider trades */
	public function test_it_is_offered_where_a_finished_request_is_a_piece_of_work( array $trades, string $button ): void {
		$this->request();
		$this->trade( ...$trades );

		$screen = $this->screen();

		if ( '' === $button ) {
			$this->assertStringNotContainsString( 'class="button pkit-add-work"', $screen );
			return;
		}

		$this->assertStringContainsString( 'class="button pkit-add-work"', $screen );
		$this->assertStringContainsString( $button, $screen );
	}

	public static function trades(): array {
		return [
			'visual arts'        => [ [ 'visual-arts' ], 'Add to Portfolio' ],
			'taxidermy'          => [ [ 'taxidermy' ], 'Add to Mounts' ],
			'pottery'            => [ [ 'pottery' ], 'Add to ' ],
			'a band'             => [ [ 'musician' ], '' ],
			'an author'          => [ [ 'author' ], '' ],
			'a farm'             => [ [ 'farm' ], '' ],
			'a bakery'           => [ [ 'bakery' ], '' ],
			'a beekeeper'        => [ [ 'beekeeping' ], '' ],
			'a farm that paints' => [ [ 'farm', 'painting' ], 'Add to ' ],
		];
	}

	/* ── Afterwards ───────────────────────────────────────────── */

	public function test_the_screen_links_to_it(): void {
		$id = $this->press( $this->request() )->get_data()['id'];
		wp_update_post(
			[
				'ID'         => $id,
				'post_title' => 'Cups & <b>Saucers</b>',
			]
		);

		$screen = $this->screen();
		$this->assertStringContainsString( 'In your Portfolio:', $screen );
		$this->assertStringContainsString( 'Draft', $screen );
		$this->assertStringNotContainsString( '<b>Saucers', $screen );
		$this->assertStringNotContainsString( 'class="button pkit-add-work"', $screen );

		wp_publish_post( $id );
		$this->assertStringNotContainsString( '</a> (', $this->screen(), 'Published goes without saying.' );
	}

	/**
	 * The editor says to ask first, for as long as there is still time to.
	 */
	public function test_the_editor_knows_to_ask_first(): void {
		$theirs = $this->press( $this->request() )->get_data()['id'];
		$own    = self::factory()->post->create(
			[
				'post_type'   => 'pkit_product',
				'post_status' => 'draft',
			]
		);

		$this->assertTrue( Portfolio\needs_asking( $theirs ) );
		$this->assertFalse( Portfolio\needs_asking( $own ) );

		// Every request starts out pointing at 0, which WordPress also takes to
		// mean whatever post is loaded.
		$this->request();
		$GLOBALS['post'] = get_post( $own );
		$this->assertFalse( Portfolio\needs_asking( 0 ) );
		unset( $GLOBALS['post'] );

		wp_publish_post( $theirs );
		$this->assertFalse( Portfolio\needs_asking( $theirs ) );
	}
}
