<?php
/**
 * What a visitor may learn about work that isn't published.
 *
 * An event's details, an event's location and a product's availability could
 * each be read by counting through IDs, whatever state the post was in. A
 * draft location is where this matters most: it can be somebody's home.
 *
 * ProductSourcesExposureTest covers the same promise for sources (#102).
 */

declare(strict_types=1);

use ProducerKit\Core\Availability;

final class PublicExposureTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( 0 );
	}

	/**
	 * Post fields that keep something from the public.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public static function withheld(): array {
		return [
			'draft'    => [ [ 'post_status' => 'draft' ] ],
			'private'  => [ [ 'post_status' => 'private' ] ],
			'trashed'  => [ [ 'post_status' => 'trash' ] ],
			'password' => [ [ 'post_password' => 'hush' ] ],
		];
	}

	/**
	 * @dataProvider withheld
	 * @param array<string, string> $state
	 */
	public function test_an_unpublished_event_answers_as_if_it_did_not_exist( array $state ): void {
		$hidden  = $this->post( 'pkit_event', 'Secret Show', $state );
		$missing = $this->get( '/events/99999999/details' );
		$answer  = $this->get( "/events/{$hidden}/details" );

		$this->assertSame( 404, $answer->get_status() );
		$this->assertSame( $missing->get_data(), $answer->get_data(), 'A different answer would say that the ID exists.' );
	}

	/**
	 * @dataProvider withheld
	 * @param array<string, string> $state
	 */
	public function test_an_unpublished_location_is_not_named_by_a_published_event( array $state ): void {
		$place = $this->post( 'pkit_location', 'Hidden Studio', $state );
		update_post_meta( $place, '_pkit_address', '1 Hidden Street' );

		$event = $this->an_event_at( $place );

		foreach ( $this->everywhere_an_event_is_shown( $event ) as $where => $shown ) {
			$this->assertStringContainsString( 'Open Evening', $shown, "The event itself is missing from {$where}, so this proves nothing." );
			$this->assertStringNotContainsString( 'Hidden St', $shown, "The location was given away by {$where}." );
		}
	}

	public function test_a_published_location_still_is(): void {
		$place = $this->post( 'pkit_location', 'Main Street Studio' );
		$event = $this->an_event_at( $place );

		foreach ( $this->everywhere_an_event_is_shown( $event ) as $where => $shown ) {
			$this->assertStringContainsString( 'Main Street Studio', $shown, "Missing from {$where}." );
		}
	}

	/**
	 * @dataProvider withheld
	 * @param array<string, string> $state
	 */
	public function test_unpublished_work_has_no_public_availability( array $state ): void {
		$product = $this->post( 'pkit_product', 'Secret Print', $state );
		$this->available( $product );

		$this->assertSame( [], $this->availability( [ 'product' => $product ] ) );
	}

	public function test_published_work_still_does(): void {
		$product = $this->post( 'pkit_product', 'Heron Linocut' );
		$this->available( $product );

		$rows = $this->availability( [ 'product' => $product ] );

		$this->assertCount( 1, $rows );
		$this->assertSame( $product, (int) $rows[0]['product_id'] );
	}

	/**
	 * Both took a location and ignored it unless a product came too.
	 */
	public function test_availability_can_be_asked_for_by_location_alone(): void {
		$here  = $this->post( 'pkit_location', 'Here' );
		$there = $this->post( 'pkit_location', 'There' );
		update_post_meta( $here, '_pkit_location_type', 'retailer' );
		update_post_meta( $there, '_pkit_location_type', 'retailer' );

		$mine   = $this->post( 'pkit_product', 'Mine' );
		$theirs = $this->post( 'pkit_product', 'Theirs' );
		$this->available( $mine, $here );
		$this->available( $theirs, $there );

		$rows = $this->availability( [ 'location' => $here ] );

		$this->assertSame( [ $mine ], array_map( 'intval', array_column( $rows, 'product_id' ) ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/** @param array<string, string> $state */
	private function post( string $type, string $title, array $state = [] ): int {
		return (int) self::factory()->post->create(
			array_merge(
				[
					'post_type'  => $type,
					'post_title' => $title,
				],
				$state
			)
		);
	}

	private function an_event_at( int $place ): int {
		$event = $this->post( 'pkit_event', 'Open Evening' );
		update_post_meta( $event, '_pkit_event_location_id', $place );
		update_post_meta( $event, '_pkit_start_datetime', wp_date( 'Y-m-d\TH:i', time() + WEEK_IN_SECONDS ) );

		return $event;
	}

	private function available( int $product, int $location = 0 ): void {
		$saved = Availability\upsert(
			[
				'product_id'     => $product,
				'location_id'    => $location,
				'status'         => 'available',
				'effective_date' => current_time( 'Y-m-d' ),
			]
		);
		$this->assertNotFalse( $saved );
	}

	/* ── Behind a password, everywhere else ───────────────────── */

	/**
	 * WordPress keeps the title of a protected item public and nothing else.
	 * Its lists carried on with the price, the time and the address.
	 */
	public function test_the_lists_leave_out_what_is_behind_a_password(): void {
		$open   = $this->one_of_each( 'Open', [] );
		$hidden = $this->one_of_each( 'Cellar', [ 'post_password' => 'hush' ] );
		update_post_meta( $open['pkit_event'], '_pkit_featured_product_ids', [ $open['pkit_product'], $hidden['pkit_product'] ] );

		$lists                                   = $this->every_public_list( $open['pkit_location'] );
		$lists['the products an event features'] = (string) wp_json_encode( $this->get( "/events/{$open['pkit_event']}/details" )->get_data()['products'] );

		foreach ( $lists as $where => $shown ) {
			$this->assertStringContainsString( 'Open', $shown, "Nothing at all in {$where}, so this proves nothing." );
			$this->assertStringNotContainsString( 'Cellar', $shown, "Given away by {$where}." );
		}

		$this->assertSame( 404, $this->get( "/locations/{$hidden['pkit_location']}/info" )->get_status() );
		$this->assertSame( 200, $this->get( "/locations/{$open['pkit_location']}/info" )->get_status() );

		if ( function_exists( 'wp_get_ability' ) ) {
			$info = wp_get_ability( 'producerkit/get-location-info' );
			$this->assertStringNotContainsString( 'Cellar', (string) wp_json_encode( $info->execute( [ 'location_id' => $hidden['pkit_location'] ] ) ) );
			$this->assertStringContainsString( 'Open Street', (string) wp_json_encode( $info->execute( [ 'location_id' => $open['pkit_location'] ] ) ) );
		}
	}

	/**
	 * WordPress's own route for a post blanks its content and leaves its meta.
	 *
	 * @dataProvider kept_in_meta
	 */
	public function test_the_details_are_not_in_wordpress_s_own_route( string $type, string $key ): void {
		// The test library forgets registered meta between tests, before 7.2.
		ProducerKit\Core\Meta_Fields\register();
		ProducerKit\EventManager\Meta\register();

		$id    = $this->post( $type, 'Hidden', [ 'post_password' => 'hush' ] );
		$route = '/' . get_post_type_object( $type )->rest_base;
		update_post_meta( $id, $key, '1 Hidden Street' );

		$said = function ( string $path, array $params = [], array $body = [] ): string {
			$request = new WP_REST_Request( 'GET', '/producerkit/v1' . $path );
			$request->set_query_params( $params );
			$request->set_body_params( $body );
			if ( $body ) {
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( (string) wp_json_encode( $body ) );
			}

			return (string) wp_json_encode( rest_do_request( $request )->get_data() );
		};

		$this->assertStringNotContainsString( 'Hidden St', $said( "{$route}/{$id}" ) );
		$this->assertStringNotContainsString( 'Hidden St', $said( $route ) );

		// A wrong one is only turned away in the address of a single item.
		$this->assertStringNotContainsString( 'Hidden St', $said( "{$route}/{$id}", [ 'password' => 'guess' ] ) );
		$this->assertStringNotContainsString( 'Hidden St', $said( "{$route}/{$id}", [], [ 'password' => 'guess' ] ) );
		$this->assertStringNotContainsString( 'Hidden St', $said( $route, [ 'password' => 'guess' ] ) );

		$this->assertStringContainsString( 'Hidden St', $said( "{$route}/{$id}", [ 'password' => 'hush' ] ), 'The right one still opens it.' );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertStringContainsString( 'Hidden St', $said( "{$route}/{$id}", [ 'context' => 'edit' ] ), 'The editor needs it.' );

		// And without a password there is nothing to keep in.
		wp_set_current_user( 0 );
		wp_update_post(
			[
				'ID'            => $id,
				'post_password' => '',
			]
		);
		$this->assertStringContainsString( 'Hidden St', $said( "{$route}/{$id}" ) );
	}

	/** @return array<string, array{0: string, 1: string}> */
	public static function kept_in_meta(): array {
		return [
			'a product'  => [ 'pkit_product', '_pkit_price' ],
			'a source'   => [ 'pkit_source', '_pkit_source_location' ],
			'a location' => [ 'pkit_location', '_pkit_address' ],
			'an event'   => [ 'pkit_event', '_pkit_cost_note' ],
		];
	}

	public function test_nothing_is_ordered_from_behind_a_password(): void {
		$open   = $this->one_of_each( 'Open', [] );
		$hidden = $this->one_of_each( 'Cellar', [ 'post_password' => 'hush' ] );
		$order  = static fn ( int $product, int $location ) => ProducerKit\PreOrder\Orders\create_order(
			[
				'name'        => 'Jimmy',
				'email'       => 'jimmy@example.com',
				'location_id' => $location,
				'pickup_date' => wp_date( 'Y-m-d', time() + WEEK_IN_SECONDS ),
				'items'       => [
					[
						'product_id' => $product,
						'qty'        => 1,
					],
				],
			]
		);

		$this->assertSame( 'invalid_product', $order( $hidden['pkit_product'], $open['pkit_location'] )->get_error_code() );
		$this->assertSame( 'invalid_location', $order( $open['pkit_product'], $hidden['pkit_location'] )->get_error_code() );
		$this->assertNotWPError( $order( $open['pkit_product'], $open['pkit_location'] ) );
	}

	/**
	 * @param array<string, string> $state
	 * @return array<string, int>
	 */
	private function one_of_each( string $name, array $state ): array {
		$ids = [
			'pkit_location' => $this->post( 'pkit_location', "{$name} Studio", $state ),
			'pkit_product'  => $this->post( 'pkit_product', "{$name} Print", $state ),
			'pkit_event'    => $this->post( 'pkit_event', "{$name} Evening", $state ),
			'past'          => $this->post( 'pkit_event', "{$name} Last Year", $state ),
		];

		update_post_meta( $ids['pkit_location'], '_pkit_address', "1 {$name} Street" );
		update_post_meta( $ids['pkit_location'], '_pkit_location_type', 'stand' );
		update_post_meta( $ids['pkit_product'], '_pkit_price', '$45' );
		update_post_meta( $ids['pkit_event'], '_pkit_start_datetime', wp_date( 'Y-m-d\TH:i:s', time() + WEEK_IN_SECONDS ) );
		update_post_meta( $ids['past'], '_pkit_start_datetime', '2020-01-10T18:00:00' );

		ProducerKit\Core\Availability\upsert(
			[
				'product_id'     => $ids['pkit_product'],
				'location_id'    => 0,
				'status'         => 'available',
				'effective_date' => wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ),
			]
		);

		return $ids;
	}

	/** @return array<string, string> */
	private function every_public_list( int $location ): array {
		$lists = [
			'the Event List block'         => do_blocks( '<!-- wp:producerkit/event-list {"showPastEvents":true} /-->' ),
			'the Availability Board block' => do_blocks( '<!-- wp:producerkit/availability-board /-->' ),
			'the pre-order form'           => (string) wp_json_encode( ProducerKit\PreOrder\Orderable\products() ),
			'what a location has'          => (string) wp_json_encode( ProducerKit\Core\Availability\get_for_location( $location ) ),
		];

		foreach ( [ '/events/upcoming', '/events/past', '/availability', '/board', '/locations/status' ] as $path ) {
			$lists[ $path ] = (string) wp_json_encode( $this->get( $path )->get_data() );
		}

		if ( function_exists( 'wp_get_ability' ) ) {
			foreach ( [ 'list-products', 'list-locations', 'list-upcoming-events', 'get-availability', 'get-board' ] as $name ) {
				$ability = wp_get_ability( "producerkit/{$name}" );
				$answer  = $ability->get_input_schema() ? $ability->execute( [] ) : $ability->execute();

				$lists[ "the {$name} ability" ] = (string) wp_json_encode( $answer );
			}
		}

		return $lists;
	}

	/** @param array<string, int> $params */
	private function get( string $path, array $params = [] ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/producerkit/v1' . $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * The same question through both public doors, which must agree.
	 *
	 * @param array<string, int> $params
	 * @return array<int, array<string, mixed>>
	 */
	private function availability( array $params ): array {
		$rest = array_map( static fn ( $row ) => (array) $row, $this->get( '/availability', $params )->get_data() );

		if ( function_exists( 'wp_get_ability' ) ) {
			$input = [];
			foreach ( $params as $key => $value ) {
				$input[ $key . '_id' ] = $value;
			}
			$ability = wp_get_ability( 'producerkit/get-availability' )->execute( $input );

			$this->assertNotWPError( $ability );
			$this->assertEqualSets(
				array_map( 'intval', array_column( $rest, 'id' ) ),
				array_column( $ability, 'id' ),
				'REST and the ability answered differently.'
			);
		}

		return $rest;
	}

	/** @return array<string, string> */
	private function everywhere_an_event_is_shown( int $event ): array {
		$post = get_post( $event );
		$card = \ProducerKit\EventManager\REST\build_event_data( $post );

		return [
			'the details route' => (string) wp_json_encode( $this->get( "/events/{$event}/details" )->get_data() ),
			'the events list'   => (string) wp_json_encode( $this->get( '/events/upcoming' )->get_data() ),
			'the event card'    => \ProducerKit\EventManager\Render\render_event_card( $card, false, false, true ),
			'the event page'    => $post->post_title . \ProducerKit\Core\SingleContent\render_event_details( $post ),
		];
	}
}
