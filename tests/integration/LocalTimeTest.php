<?php
/**
 * A date the owner typed is the date the customer reads.
 *
 * Events and pickups are stored as the time on the owner's own clock, with no
 * zone. Four places read that as UTC and then moved it into the site's zone,
 * so west of Greenwich a pickup was announced for the day before and doors
 * opened five hours early — on the page and email the customer relies on.
 *
 * Every other test runs in UTC, where the two readings agree.
 */

declare(strict_types=1);

use ProducerKit\Core\LocalTime;
use ProducerKit\EventManager\RSVP;
use ProducerKit\EventManager\RSVPResponse;
use ProducerKit\PreOrder\OrderResponse;

final class LocalTimeTest extends WP_UnitTestCase {

	/** @var array<int, array> */
	private array $mail = [];

	public function set_up(): void {
		parent::set_up();

		update_option( 'date_format', 'F j, Y' );
		update_option( 'time_format', 'g:i a' );

		$this->mail = [];
		add_filter(
			'wp_mail',
			function ( array $args ): array {
				$this->mail[] = $args;
				return $args;
			}
		);
	}

	/**
	 * Behind UTC, ahead of it, and exactly on it.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function zones(): array {
		return [
			'New York' => [ 'America/New_York' ],
			'Auckland' => [ 'Pacific/Auckland' ],
			'UTC'      => [ 'UTC' ],
		];
	}

	/** @dataProvider zones */
	public function test_a_stored_time_is_read_on_the_sites_own_clock( string $zone ): void {
		update_option( 'timezone_string', $zone );

		$this->assertSame( 'January 15, 2027', LocalTime\format( '2027-01-15', 'F j, Y' ) );
		$this->assertSame( '6:30 pm', LocalTime\format( '2027-01-15T18:30', 'g:i a' ) );
		$this->assertSame( '6:30 pm', LocalTime\format( '2027-07-15 18:30:00', 'g:i a' ), 'Summer time must not move it either.' );
	}

	public function test_an_unreadable_time_is_left_out_not_shown_as_1970(): void {
		$this->assertSame( '', LocalTime\format( '', 'F j, Y' ) );
		$this->assertSame( '', LocalTime\format( 'next to never', 'F j, Y' ) );
	}

	/** @dataProvider zones */
	public function test_the_order_page_names_the_pickup_day_the_customer_chose( string $zone ): void {
		update_option( 'timezone_string', $zone );

		$page = $this->page(
			static fn () => OrderResponse\render_order(
				'token',
				[
					'name'        => 'Dana',
					'status'      => 'pending',
					'pickup_date' => '2027-01-15',
					'location_id' => 0,
					'items'       => [],
				]
			)
		);

		$this->assertStringContainsString( 'January 15, 2027', $page );
	}

	/** @dataProvider zones */
	public function test_an_events_doors_and_start_agree( string $zone ): void {
		update_option( 'timezone_string', $zone );

		$event = $this->an_event();
		update_post_meta( $event, '_pkit_doors_datetime', '2027-01-15T18:30' );

		$html = \ProducerKit\Core\SingleContent\render_event_details( get_post( $event ) );

		$this->assertStringContainsString( '7:00 pm', $html );
		$this->assertStringContainsString( '6:30 pm', $html, 'Doors open half an hour before the start, not the day before.' );
	}

	/** @dataProvider zones */
	public function test_a_guest_is_told_the_right_time_by_page_and_by_email( string $zone ): void {
		update_option( 'timezone_string', $zone );

		$event = $this->an_event();
		$rsvp  = [
			'id'         => 1,
			'token'      => 'token',
			'name'       => 'Jimmy',
			'email'      => 'jimmy@example.com',
			'party_size' => 1,
			'note'       => '',
		];

		$page = $this->page( static fn () => RSVPResponse\render_booking( 'token', $rsvp, get_post( $event ) ) );
		$this->assertStringContainsString( 'January 15, 2027, 7:00 pm', $page );

		do_action( 'pkit_rsvp_added', $rsvp, $event );

		$to_guest = array_values( array_filter( $this->mail, static fn ( $m ) => in_array( 'jimmy@example.com', (array) $m['to'], true ) ) );
		$this->assertNotEmpty( $to_guest, 'No confirmation was sent, so there is nothing to check.' );
		$this->assertStringContainsString( 'January 15, 2027, 7:00 pm', $to_guest[0]['message'] );
	}

	/**
	 * The organiser's list reads the column as UTC. MySQL's own clock, which
	 * filled it in, is whatever the host set it to.
	 */
	public function test_an_rsvp_is_stamped_in_utc_whatever_the_database_clock_says(): void {
		global $wpdb;

		$zone = (string) $wpdb->get_var( 'SELECT @@session.time_zone' );
		$wpdb->query( "SET time_zone = '+09:00'" );

		$before = time();
		$rsvp   = RSVP\add_rsvp(
			[
				'event_id' => $this->an_event(),
				'name'     => 'Jimmy',
			]
		);
		$table  = RSVP\table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is a $wpdb->prefix identifier.
		$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM {$table} WHERE token = %s", $rsvp['token'] ) );

		$wpdb->query( $wpdb->prepare( 'SET time_zone = %s', $zone ) );
		// add_rsvp() commits, so this row would outlive the test.
		$wpdb->delete( $table, [ 'token' => $rsvp['token'] ] );

		$this->assertNotSame( '', $stored, 'The row was not found, and an empty date reads as now.' );
		$this->assertEqualsWithDelta( $before, strtotime( $stored . ' UTC' ), 5 );
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	private function an_event(): int {
		$event = (int) self::factory()->post->create( [ 'post_type' => 'pkit_event' ] );
		update_post_meta( $event, '_pkit_start_datetime', '2027-01-15T19:00' );
		update_post_meta( $event, '_pkit_rsvp_enabled', true );

		return $event;
	}

	/**
	 * What a token page prints. It ends in exit, so it is stopped at the footer.
	 */
	private function page( callable $render ): string {
		add_filter( 'deprecated_file_trigger_error', '__return_false' );
		remove_all_actions( 'deprecated_file_included' );
		add_action(
			'get_footer',
			static function (): void {
				throw new RuntimeException( 'page printed' );
			}
		);

		ob_start();
		try {
			$render();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'page printed', $e->getMessage() );
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}
}
