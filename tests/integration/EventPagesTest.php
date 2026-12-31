<?php
/**
 * An event has a page of its own. A repeating series does not.
 *
 * A series is a description of events, so its page and its entry in a list
 * are left to the occurrences made from it. The check was whether a
 * "repeats" value was stored, and the editor stores an empty one on every
 * event it saves. So every event made in the editor had a page that returned
 * a 404, with its card linking to it.
 */

declare(strict_types=1);

use ProducerKit\EventManager\Series;

final class EventPagesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		// Older test libraries drop registered meta after every test, and
		// REST then leaves it out of what the editor reads and sends back.
		\ProducerKit\Core\Meta_Fields\register();
		\ProducerKit\EventManager\Meta\register();
	}

	public function test_an_event_saved_in_the_editor_has_a_page(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$event = $this->saved_by_the_editor( 'Spring Exhibition' );
		$this->assertTrue( metadata_exists( 'post', $event, '_pkit_recurrence_rule' ), 'The editor stores the empty rule, which is the case being tested.' );

		wp_set_current_user( 0 );
		$this->go_to( get_permalink( $event ) );

		$this->assertFalse( is_404() );
		$this->assertTrue( is_singular( 'pkit_event' ) );
		$this->assertSame( $event, get_queried_object_id() );
	}

	public function test_an_event_with_no_rule_stored_has_one_too(): void {
		$event = $this->event( 'Sample Night' );

		$this->go_to( get_permalink( $event ) );

		$this->assertTrue( is_singular( 'pkit_event' ) );
	}

	public function test_a_series_still_has_none(): void {
		$series = $this->series();

		$this->go_to( get_permalink( $series ) );

		$this->assertTrue( is_404() );
	}

	public function test_a_series_is_listed_through_its_occurrences_and_not_as_well(): void {
		$series = $this->series();
		$listed = $this->listed( 'upcoming' );

		$this->assertNotContains( $series, array_column( $listed, 'id' ), 'The first date would be listed twice, once with a link that goes nowhere.' );
		$this->assertCount( 3, $listed );
		$this->assertCount( 3, array_unique( array_column( $listed, 'start' ) ) );
	}

	public function test_a_series_that_began_long_ago_is_not_listed_as_past(): void {
		$series = $this->series( '-3 weeks' );

		$this->assertNotContains( $series, array_column( $this->listed( 'past' ), 'id' ) );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/**
	 * What the block editor does: send back every field it was given, with
	 * the ones that were filled in changed.
	 */
	private function saved_by_the_editor( string $title ): int {
		$event = $this->event( $title );
		delete_post_meta( $event, '_pkit_start_datetime' );

		$route = '/producerkit/v1/events/' . $event;
		$read  = new WP_REST_Request( 'GET', $route );
		$read->set_param( 'context', 'edit' );
		$meta = rest_do_request( $read )->get_data()['meta'];

		$write = new WP_REST_Request( 'POST', $route );
		$write->set_param( 'meta', array_merge( $meta, [ '_pkit_start_datetime' => $this->day( '+1 week' ) ] ) );
		$this->assertSame( 200, rest_do_request( $write )->get_status() );

		return $event;
	}

	private function day( string $when ): string {
		return ( new DateTimeImmutable( $when, wp_timezone() ) )->format( 'Y-m-d' ) . 'T10:00:00';
	}

	private function event( string $title, string $when = '+1 week' ): int {
		$id = (int) self::factory()->post->create(
			[
				'post_type'  => 'pkit_event',
				'post_title' => $title,
			]
		);
		update_post_meta( $id, '_pkit_start_datetime', $this->day( $when ) );

		return $id;
	}

	private function series( string $when = '+1 week' ): int {
		$id = $this->event( 'Weekly Market', $when );
		update_post_meta( $id, '_pkit_recurrence_rule', 'FREQ=WEEKLY;COUNT=3' );
		Series\generate( $id );

		return $id;
	}

	/** @return array<int, array<string, mixed>> */
	private function listed( string $which ): array {
		$request = new WP_REST_Request( 'GET', "/producerkit/v1/events/{$which}" );
		$request->set_param( 'per_page', 50 );

		return rest_do_request( $request )->get_data();
	}
}
