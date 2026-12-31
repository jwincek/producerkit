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
			'draft'     => [ [ 'post_status' => 'draft' ] ],
			'private'   => [ [ 'post_status' => 'private' ] ],
			'trashed'   => [ [ 'post_status' => 'trash' ] ],
			'password'  => [ [ 'post_password' => 'hush' ] ],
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
