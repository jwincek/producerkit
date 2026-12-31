<?php
/**
 * The RSVP form on an event's own page.
 *
 * The page said how many were coming and had nowhere to say you were: only the
 * Event List and Event Card blocks had the form, and both of them link here.
 */

declare(strict_types=1);

use ProducerKit\EventManager\EventPage;
use ProducerKit\EventManager\RSVP;

final class EventPageRsvpTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		// add_rsvp() commits, so its rows outlive the test that made them.
		global $wpdb;
		$table = RSVP\table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test fixture teardown; the table name is a $wpdb->prefix identifier.
		$wpdb->query( "DELETE FROM {$table}" );
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_dequeue_style( 'pkit-rsvp' );
	}

	/* ── It is there ──────────────────────────────────────────── */

	public function test_the_page_has_the_form_under_the_details(): void {
		$event = $this->an_event( [ '_pkit_cost_note' => 'Ten dollars' ] );
		$page  = $this->page( $event );

		$this->assertSame( 1, substr_count( $page, '<form class="pkit-event-card__rsvp-form"' ) );
		$this->assertStringContainsString( 'id="rsvp"', $page );
		$this->assertStringContainsString( '0 people coming', $page );
		$this->assertGreaterThan( strpos( $page, 'Ten dollars' ), strpos( $page, 'pkit-single-rsvp' ) );
	}

	/** Without the script's address and its ID, the button does nothing. */
	public function test_the_form_knows_where_to_send_a_booking(): void {
		$event = $this->an_event();
		$tags  = new WP_HTML_Tag_Processor( $this->page( $event ) );

		$this->assertTrue( $tags->next_tag( [ 'class_name' => 'pkit-single-rsvp' ] ) );
		$this->assertSame( 'producerkit', $tags->get_attribute( 'data-wp-interactive' ) );

		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( rest_url( 'producerkit/v1' ), $context['restBase'] );
		$this->assertSame( $event, $context['eventId'] );
		$this->assertFalse( $context['rsvpSubmitted'] );
	}

	/** What is for after a booking stays out of sight before the script loads. */
	public function test_the_thanks_and_the_cancel_button_start_hidden(): void {
		$tags = new WP_HTML_Tag_Processor( $this->page( $this->an_event() ) );
		$seen = [];

		while ( $tags->next_tag() ) {
			$when = $tags->get_attribute( 'data-wp-bind--hidden' );
			if ( null !== $when ) {
				$seen[ $when ] = $tags->get_attribute( 'hidden' );
			}
		}

		$this->assertTrue( $seen['!context.rsvpSubmitted'] ?? null );
		$this->assertTrue( $seen['!context.rsvpError'] ?? null );
		$this->assertNull( $seen['context.rsvpSubmitted'] ?? null, 'The form itself must show.' );
	}

	public function test_its_script_and_styles_come_with_it(): void {
		$event = $this->an_event();
		$page  = $this->page( $event );

		EventPage\enqueue_style();
		$this->assertTrue( wp_style_is( 'pkit-rsvp' ) );

		ob_start();
		wp_script_modules()->print_enqueued_script_modules();
		$this->assertStringContainsString( 'blocks/event-card/view.js', (string) ob_get_clean() );
		$this->assertNotSame( '', $page );
	}

	/* ── Or says why it isn't ─────────────────────────────────── */

	public function test_a_full_event_and_one_that_has_closed_say_so(): void {
		$full = $this->an_event( [ '_pkit_rsvp_cap' => 1 ] );
		RSVP\add_rsvp(
			[
				'event_id' => $full,
				'name'     => 'Jimmy',
			]
		);
		$this->assertStringContainsString( 'This event is full!', $this->page( $full ) );
		$this->assertStringNotContainsString( '<form', $this->page( $full ) );

		$closed = $this->an_event( [ '_pkit_rsvp_closed' => 1 ] );
		$this->assertStringContainsString( 'RSVPs are closed.', $this->page( $closed ) );
		$this->assertStringNotContainsString( '<form', $this->page( $closed ) );
	}

	/** @return array<string, array{0: array<string, mixed>}> */
	public static function events_without_one(): array {
		return [
			'RSVPs off' => [ [ '_pkit_rsvp_enabled' => 0 ] ],
			'cancelled' => [ [ '_pkit_cancelled' => 1 ] ],
			'over'      => [ [ '_pkit_start_datetime' => '2020-01-10T18:00:00' ] ],
		];
	}

	/**
	 * @dataProvider events_without_one
	 * @param array<string, mixed> $meta
	 */
	public function test_an_event_not_taking_any_has_no_section( array $meta ): void {
		$event = $this->an_event( $meta );

		$this->assertStringNotContainsString( 'pkit-single-rsvp', $this->page( $event ) );

		EventPage\enqueue_style();
		$this->assertFalse( wp_style_is( 'pkit-rsvp' ) );
	}

	/* ── Once, and only on its own page ───────────────────────── */

	public function test_an_owner_who_put_a_card_in_the_description_gets_one_form(): void {
		$event = $this->an_event();
		wp_update_post(
			[
				'ID'           => $event,
				'post_content' => '<!-- wp:producerkit/event-card {"eventId":' . $event . '} /-->',
			]
		);
		$page = $this->page( $event );

		$this->assertSame( 1, substr_count( $page, '<form class="pkit-event-card__rsvp-form"' ) );
		$this->assertStringNotContainsString( 'pkit-single-rsvp', $page );
	}

	/** A card for next month's event is not a form for this one. */
	public function test_a_card_for_another_event_does_not_replace_it(): void {
		$other = $this->an_event();
		$event = $this->an_event();
		wp_update_post(
			[
				'ID'           => $event,
				'post_content' => '<!-- wp:producerkit/event-card {"eventId":' . $other . '} /-->',
			]
		);
		$page = $this->page( $event );

		$this->assertSame( 2, substr_count( $page, '<form class="pkit-event-card__rsvp-form"' ) );
		$this->assertStringContainsString( 'pkit-single-rsvp', $page );
	}

	public function test_an_event_shown_somewhere_else_has_no_form(): void {
		$event = $this->an_event();
		$other = $this->an_event();
		$post  = self::factory()->post->create();

		foreach ( [ $other, $post ] as $page ) {
			$this->go_to( get_permalink( $page ) );
			$this->assertStringNotContainsString( 'pkit-single-rsvp', $this->content_of( $event ) );
		}
	}

	/** WordPress makes a summary from the content when nobody has written one. */
	public function test_a_summary_of_the_event_is_only_its_own_words(): void {
		$event = $this->an_event( [ '_pkit_cost_note' => 'Ten dollars' ] );
		wp_update_post(
			[
				'ID'           => $event,
				'post_content' => 'Come along.',
				'post_excerpt' => '',
			]
		);
		$this->go_to( get_permalink( $event ) );

		$this->assertSame( 'Come along.', trim( get_the_excerpt( $event ) ) );
		$this->assertStringContainsString( 'Ten dollars', $this->content_of( $event ), 'The page itself still has them.' );
	}

	/* ── Behind a password ────────────────────────────────────── */

	/** @return array<string, array{0: string, 1: string}> */
	public static function details(): array {
		return [
			'an event'   => [ 'pkit_event', '_pkit_cost_note' ],
			'a product'  => [ 'pkit_product', '_pkit_price' ],
			'a location' => [ 'pkit_location', '_pkit_address' ],
			'a source'   => [ 'pkit_source', '_pkit_source_location' ],
		];
	}

	/** @dataProvider details */
	public function test_a_password_keeps_the_details_in_too( string $type, string $key ): void {
		$id = $this->an_event( [ $key => '12 Hidden Street' ], $type );
		$this->assertStringContainsString( '12 Hidden Street', $this->page( $id ), 'Nothing was shown to begin with, so this proves nothing.' );

		wp_update_post(
			[
				'ID'            => $id,
				'post_password' => 'hush',
			]
		);
		$page = $this->page( $id );

		ob_start();
		ProducerKit\Core\StructuredData\print_json_ld();
		$page .= ob_get_clean();

		$this->assertStringContainsString( 'post_password', $page, 'WordPress asks for it.' );
		$this->assertStringNotContainsString( '12 Hidden Street', $page );
		$this->assertStringNotContainsString( 'pkit-single', $page );
		$this->assertStringNotContainsString( 'ld+json', $page );
	}

	public function test_somebody_with_the_password_sees_it_all_and_can_book(): void {
		$event = $this->a_protected_event();
		$this->with_the_password();

		$this->assertStringContainsString( 'pkit-single-rsvp', $this->page( $event ) );
		$this->assertNotWPError( $this->book( $event ) );
	}

	/** The confirmation would have told them where and when. */
	public function test_nobody_books_a_protected_event_without_it(): void {
		$event = $this->a_protected_event();

		$this->assertSame( 'invalid_event', $this->book( $event )->get_error_code() );
		$this->assertSame( 0, RSVP\get_rsvp_count( $event ) );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertNotWPError( $this->book( $event ), 'Whoever runs the event can still add a guest.' );
	}

	public function tear_down(): void {
		unset( $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );
		parent::tear_down();
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/** @param array<string, mixed> $meta */
	private function an_event( array $meta = [], string $type = 'pkit_event' ): int {
		$id = self::factory()->post->create( [ 'post_type' => $type ] );

		if ( 'pkit_event' === $type ) {
			$meta += [
				'_pkit_rsvp_enabled'   => 1,
				'_pkit_start_datetime' => wp_date( 'Y-m-d\TH:i:s', time() + WEEK_IN_SECONDS ),
			];
		}

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	private function a_protected_event(): int {
		$event = $this->an_event();
		wp_update_post(
			[
				'ID'            => $event,
				'post_password' => 'hush',
			]
		);

		return $event;
	}

	/** As WordPress remembers it once it has been typed. */
	private function with_the_password(): void {
		require_once ABSPATH . WPINC . '/class-phpass.php';
		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = ( new PasswordHash( 8, true ) )->HashPassword( 'hush' );
	}

	/** @return array|WP_Error */
	private function book( int $event ) {
		return RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Jimmy',
				'email'    => 'jimmy@example.com',
			]
		);
	}

	/** The content of a post's own page. */
	private function page( int $id ): string {
		$this->go_to( get_permalink( $id ) );

		return $this->content_of( $id );
	}

	private function content_of( int $id ): string {
		$GLOBALS['post'] = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- What the loop does.
		setup_postdata( $GLOBALS['post'] );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own filter, as a theme calls it.
		return (string) apply_filters( 'the_content', get_the_content() );
	}
}
