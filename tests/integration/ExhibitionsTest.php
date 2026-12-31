<?php
/**
 * An event lasts until it ends.
 *
 * Everything used to turn on the start. A show that ran for a month moved to
 * "Past Events" the moment it opened, its card gave one day and never said
 * when it closed, and an event that finished last spring still took RSVPs.
 *
 * The rule is written twice, in SQL for the lists and in PHP for everything
 * else, so every case here is put to both.
 */

declare(strict_types=1);

use ProducerKit\Core\EventTimes;
use ProducerKit\EventManager\RSVP;

final class ExhibitionsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
		update_option( 'time_format', 'g:i a' );
	}

	/* ── When it is over ──────────────────────────────────────── */

	/**
	 * Start, end, and whether it is over by now.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function events(): array {
		return [
			'a show halfway through its run'      => [ '-2 weeks', '+2 weeks', false ],
			'a show that closed an hour ago'      => [ '-2 weeks', '-1 hour', true ],
			'a class going on now'                => [ '-1 hour', '+1 hour', false ],
			'one still to come'                   => [ '+3 days', '+4 days', false ],
			'today, with no end given'            => [ 'today', '', false ],
			'yesterday evening, with no end given' => [ 'yesterday 23:59', '', true ],
			'next week, with no end given'        => [ '+1 week', '', false ],
			'started, with an end typed too early' => [ '-1 hour', '-3 days', true ],
			'ahead, with an end typed too early'  => [ '+3 days', '+1 day', false ],
			'ahead, with an end already gone'     => [ '+3 days', '-1 day', false ],
		];
	}

	/** @dataProvider events */
	public function test_the_lists_and_the_rsvp_agree_on_what_is_over( string $start, string $end, bool $over ): void {
		foreach ( [ 'America/New_York', 'Pacific/Auckland', 'UTC' ] as $zone ) {
			update_option( 'timezone_string', $zone );

			$event = $this->event( $this->moment( $start ), '' === $end ? '' : $this->moment( $end ) );
			update_post_meta( $event, '_pkit_rsvp_enabled', true );

			$this->assertSame( $over, EventTimes\is_over( $event ), $zone );
			$this->assertSame( ! $over, in_array( $event, $this->listed( 'upcoming' ), true ), "Upcoming, {$zone}" );
			$this->assertSame( $over, in_array( $event, $this->listed( 'past' ), true ), "Past, {$zone}" );

			$rsvp = $this->rsvp( $event );
			$this->assertSame( $over ? 'event_over' : 'accepted', $rsvp, $zone );
		}
	}

	public function test_an_event_with_no_start_is_in_neither_list(): void {
		$event = $this->event( '', $this->moment( '+1 week' ) );

		$this->assertNotContains( $event, $this->listed( 'upcoming' ) );
		$this->assertNotContains( $event, $this->listed( 'past' ) );
		$this->assertFalse( EventTimes\is_over( $event ), 'Nothing says when it is, so nothing says it is over.' );
	}

	public function test_a_running_show_comes_before_one_still_to_open(): void {
		$next = $this->event( $this->moment( '+3 days' ), '' );
		$now  = $this->event( $this->moment( '-3 weeks' ), $this->moment( '+1 week' ) );

		$this->assertSame( [ $now, $next ], $this->listed( 'upcoming' ) );
	}

	public function test_a_finished_event_offers_no_form(): void {
		$event = $this->event( $this->moment( '-2 weeks' ), $this->moment( '-1 week' ) );
		update_post_meta( $event, '_pkit_rsvp_enabled', true );

		$html = $this->card( $event );

		$this->assertStringContainsString( 'RSVPs are closed.', $html );
		$this->assertStringNotContainsString( 'submitRsvp', $html );
	}

	/* ── What is said about it ────────────────────────────────── */

	/**
	 * Years far from this one, so that the year is always part of the answer.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function wordings(): array {
		return [
			'one evening'              => [ '2031-01-09T19:00:00', '2031-01-09T21:00:00', 'Thursday, January 9, 2031', '7:00 pm – 9:00 pm' ],
			'no end'                   => [ '2031-01-09T19:00:00', '', 'Thursday, January 9, 2031', '7:00 pm' ],
			'past midnight'            => [ '2031-01-09T20:00:00', '2031-01-10T01:00:00', 'Thursday, January 9, 2031', '8:00 pm – 1:00 am' ],
			'until midnight'           => [ '2031-01-09T20:00:00', '2031-01-10T00:00:00', 'Thursday, January 9, 2031', '8:00 pm – 12:00 am' ],
			'a weekend'                => [ '2031-01-11T10:00:00', '2031-01-12T16:00:00', 'January 11 – January 12, 2031', '' ],
			'a month'                  => [ '2031-01-09T18:00:00', '2031-02-06T17:00:00', 'January 9 – February 6, 2031', '' ],
			'over new year'            => [ '2030-12-12T18:00:00', '2031-01-30T17:00:00', 'December 12, 2030 – January 30, 2031', '' ],
			'an end before the start'  => [ '2031-01-09T19:00:00', '2031-01-02T21:00:00', 'Thursday, January 9, 2031', '7:00 pm' ],
			'no times chosen'          => [ '2031-01-09T00:00:00', '2031-01-09T23:59:00', 'Thursday, January 9, 2031', '' ],
			'no closing time chosen'   => [ '2031-01-09T19:00:00', '2031-01-09T23:59:00', 'Thursday, January 9, 2031', '7:00 pm' ],
			'no start'                 => [ '', '2031-01-09T21:00:00', '', '' ],
		];
	}

	/** @dataProvider wordings */
	public function test_the_card_says_when( string $start, string $end, string $date, string $time ): void {
		$when = EventTimes\describe( $start, $end );

		$this->assertSame( $date, $when['date'] );
		$this->assertSame( $time, $when['time'] );
	}

	public function test_the_year_is_left_out_when_it_is_this_one(): void {
		$year = current_time( 'Y' );

		$this->assertSame( 'March 9 – April 6', EventTimes\describe( "{$year}-03-09T10:00", "{$year}-04-06T17:00" )['date'] );
		$this->assertStringNotContainsString( $year, EventTimes\describe( "{$year}-03-09T10:00", '' )['date'] );
	}

	public function test_times_follow_the_sites_own_format(): void {
		update_option( 'time_format', 'H:i' );
		$event = $this->event( '2031-01-09T19:00:00', '2031-01-09T21:00:00' );

		foreach ( [ $this->card( $event ), $this->page( $event ), $this->column( $event ) ] as $shown ) {
			$this->assertStringContainsString( '19:00 – 21:00', $shown );
		}
	}

	public function test_a_show_gives_its_closing_date_wherever_it_is_named(): void {
		$event = $this->event( '2031-01-09T18:00:00', '2031-02-06T17:00:00' );

		$this->assertStringContainsString( 'January 9 – February 6, 2031', $this->card( $event ) );
		$this->assertStringContainsString( 'Jan 9 – Feb 6, 2031', $this->column( $event ) );

		$page = $this->page( $event );
		$this->assertMatchesRegularExpression( '/Starts\s+Thursday, January 9, 2031, 6:00 pm/', $page );
		$this->assertMatchesRegularExpression( '/Ends\s+Thursday, February 6, 2031, 5:00 pm/', $page );
	}

	public function test_a_closing_date_with_no_time_does_not_invent_one(): void {
		$page = $this->page( $this->event( '2031-01-09T18:00:00', '2031-02-06T23:59:00' ) );

		$this->assertStringContainsString( 'February 6, 2031', $page );
		$this->assertStringNotContainsString( '11:59', $page );
	}

	public function test_the_events_table_calls_a_show_past_only_once_it_closes(): void {
		$running = $this->event( $this->moment( '-1 week' ), $this->moment( '+1 week' ) );
		$closed  = $this->event( $this->moment( '-2 weeks' ), $this->moment( '-1 week' ) );

		$this->assertStringNotContainsString( 'Past', $this->column( $running ) );
		$this->assertStringContainsString( 'Past', $this->column( $closed ) );
	}

	/** The editor previews print this, so that they read the same as the page. */
	public function test_the_feed_carries_the_wording(): void {
		$event = $this->event( $this->moment( '-1 week' ), $this->moment( '+3 weeks' ) );
		$feed  = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/events/upcoming' ) )->get_data();

		$this->assertSame( $event, $feed[0]['id'] );
		$this->assertStringContainsString( $feed[0]['when']['date'], $this->card( $event ) );
		$this->assertStringContainsString( ' – ', $feed[0]['when']['date'] );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private function moment( string $when ): string {
		return ( new DateTimeImmutable( $when, wp_timezone() ) )->format( 'Y-m-d\TH:i:s' );
	}

	private function event( string $start, string $end ): int {
		$id = (int) self::factory()->post->create( [ 'post_type' => 'pkit_event' ] );
		update_post_meta( $id, '_pkit_start_datetime', $start );
		if ( '' !== $end ) {
			update_post_meta( $id, '_pkit_end_datetime', $end );
		}

		return $id;
	}

	/** @return int[] */
	private function listed( string $which ): array {
		$request = new WP_REST_Request( 'GET', "/producerkit/v1/events/{$which}" );
		$request->set_param( 'per_page', 50 );

		return array_column( rest_do_request( $request )->get_data(), 'id' );
	}

	private function rsvp( int $event ): string {
		$result = RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Jimmy',
			]
		);

		if ( is_wp_error( $result ) ) {
			return (string) $result->get_error_code();
		}

		RSVP\cancel_rsvp( $result['token'] );
		return 'accepted';
	}

	private function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
	}

	private function card( int $event ): string {
		return \ProducerKit\EventManager\Render\render_event_card(
			\ProducerKit\EventManager\REST\build_event_data( get_post( $event ) ),
			false,
			true,
			false
		);
	}

	private function page( int $event ): string {
		return $this->text( \ProducerKit\Core\SingleContent\render_event_details( get_post( $event ) ) );
	}

	private function column( int $event ): string {
		ob_start();
		do_action( 'manage_pkit_event_posts_custom_column', 'pkit_event_date', $event );
		return $this->text( (string) ob_get_clean() );
	}
}
