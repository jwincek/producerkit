<?php
/**
 * Whether an RSVP can be reached after it is made — by the guest who made it,
 * and by the person running the event.
 *
 * Before this it could be reached by neither. Every notification went to the
 * site admin, so the guest got no confirmation at all; "Cancel my RSVP" worked
 * only in the tab they had submitted from, because the token lived in that
 * page's Interactivity context; and the organiser had a count on the events
 * list and no screen behind it.
 */

declare(strict_types=1);

use ProducerKit\EventManager\RSVP;
use ProducerKit\EventManager\RSVPResponse;

final class RsvpLoopTest extends WP_UnitTestCase {

	/** @var array<int, array> */
	private array $mail = [];

	public function set_up(): void {
		parent::set_up();

		// add_rsvp() issues START TRANSACTION for its cap check, and MySQL has
		// no nested transactions — that implicitly commits the one
		// WP_UnitTestCase opened, so rows written here survive the rollback
		// and leak into the next test. Clear the table rather than rely on it.
		global $wpdb;
		$table = RSVP\table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Test fixture teardown; the table name is a $wpdb->prefix identifier.
		$wpdb->query( "DELETE FROM {$table}" );

		$this->mail = [];
		add_filter(
			'wp_mail',
			function ( array $args ): array {
				$this->mail[] = $args;
				return $args;
			}
		);
	}

	/* ── The button ───────────────────────────────────────────── */

	/** Its text was filled in by the page's script, which only knew the usual words. */
	public function test_the_button_says_what_the_owner_wrote(): void {
		$event = $this->an_event();
		$block = '<!-- wp:producerkit/event-card {"eventId":' . $event . '} /-->';
		$words = static function () use ( $block ): string {
			preg_match( '#<button[^>]*pkit-event-card__rsvp-btn.*?</button>#s', do_blocks( $block ), $button );
			return trim( (string) preg_replace( '#<span[^>]*\shidden.*?</span>|<[^>]+>|\s+#s', ' ', $button[0] ?? '' ) );
		};

		$this->assertSame( 'I&#039;m coming!', $words() );

		update_post_meta( $event, '_pkit_rsvp_label', 'Save me a seat' );
		$this->assertSame( 'Save me a seat', $words() );
	}

	/* ── The guest gets a way back ────────────────────────────── */

	public function test_a_guest_who_leaves_an_email_gets_a_confirmation_with_a_cancel_link(): void {
		$event = $this->an_event();
		$rsvp  = RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Jimmy',
				'email'    => 'jimmy@example.com',
			]
		);

		$to_guest = $this->mail_to( 'jimmy@example.com' );

		$this->assertNotNull( $to_guest, 'The guest previously received nothing at all.' );
		$this->assertStringContainsString( 'pkit_rsvp=', $to_guest['message'], 'Without the link the booking is unreachable once the tab closes.' );
		$this->assertStringContainsString( $rsvp['token'], $to_guest['message'] );
	}

	/**
	 * Email is optional on the form. A guest who leaves it blank simply has no
	 * remote cancellation — that is a normal path, not an error to log.
	 */
	public function test_no_confirmation_is_attempted_without_an_address(): void {
		RSVP\add_rsvp(
			[
				'event_id' => $this->an_event(),
				'name'     => 'Anonymous',
			]
		);

		$this->assertSame( [], $this->mail_addressed_beyond_admin() );
	}

	/**
	 * The honeypot hands back a fake receipt with id 0 and stores nothing.
	 * Mailing on that would confirm to a bot that its address is live.
	 */
	public function test_the_honeypot_receipt_does_not_send_mail(): void {
		RSVP\add_rsvp(
			[
				'event_id' => $this->an_event(),
				'name'     => 'Bot',
				'email'    => 'bot@example.com',
				'honeypot' => 'gotcha',
			]
		);

		$this->assertNull( $this->mail_to( 'bot@example.com' ) );
	}

	public function test_the_confirmation_can_be_suppressed(): void {
		add_filter( 'pkit_notify_rsvp_confirmation', '__return_false' );

		RSVP\add_rsvp(
			[
				'event_id' => $this->an_event(),
				'name'     => 'Jimmy',
				'email'    => 'jimmy@example.com',
			]
		);

		$this->assertNull( $this->mail_to( 'jimmy@example.com' ) );

		remove_filter( 'pkit_notify_rsvp_confirmation', '__return_false' );
	}

	/**
	 * Saving the rate limit writes to the options table, and the ID was read
	 * after that. So the first booking from a connection came back carrying an
	 * option's ID: a number for nobody's booking, or somebody else's.
	 */
	public function test_a_booking_comes_back_with_its_own_id(): void {
		$event = $this->an_event();

		foreach ( [ 'Jimmy', 'Dana' ] as $name ) {
			$rsvp  = RSVP\add_rsvp(
				[
					'event_id' => $event,
					'name'     => $name,
				]
			);
			$found = RSVP\find_by_id( (int) $rsvp['id'] );

			$this->assertNotNull( $found, "{$name}'s booking cannot be found by the ID it was given." );
			$this->assertSame( $name, $found['name'] );
		}
	}

	/* ── The form asks for the address ────────────────────────── */

	/**
	 * The confirmation, and the link to cancel, were there from the start. The
	 * form never asked where to send them.
	 */
	public function test_the_form_has_a_box_for_an_email(): void {
		$html = do_blocks( '<!-- wp:producerkit/event-card {"eventId":' . $this->an_event() . '} /-->' );
		$box  = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $box->next_tag( [ 'class_name' => 'pkit-event-card__rsvp-form' ] ) );
		while ( $box->next_tag( 'input' ) && 'email' !== $box->get_attribute( 'type' ) ) {
			continue;
		}

		$this->assertSame( 'email', $box->get_attribute( 'type' ) );
		$this->assertNull( $box->get_attribute( 'required' ), 'Nobody has to give one.' );
		$this->assertSame( 'actions.updateRsvpEmail', $box->get_attribute( 'data-wp-on--input' ) );
		$this->assertStringContainsString( '<label for="' . $box->get_attribute( 'id' ) . '">Email (optional)</label>', $html );
		$this->assertMatchesRegularExpression( '#id="' . $box->get_attribute( 'aria-describedby' ) . '">\s*Leave your email for a confirmation#', $html, 'It says what it is for.' );
	}

	/** The Notifications module is off, so nothing will arrive. */
	public function test_the_form_promises_no_email_when_none_is_sent(): void {
		$event                     = \ProducerKit\EventManager\REST\build_event_data( get_post( $this->an_event() ) );
		$event['rsvp']['confirms'] = false;

		$html = \ProducerKit\EventManager\Render\render_event_card( $event, false, true, false );

		$this->assertStringContainsString( 'type="email"', $html, 'The owner still sees it.' );
		$this->assertStringNotContainsString( 'confirmation', $html );
		$this->assertStringNotContainsString( 'aria-describedby', $html );
	}

	/* ── Unless the owner needs one ───────────────────────────── */

	/** Twelve seats and a guest nobody can reach is a seat that stays taken. */
	public function test_an_event_can_need_an_email(): void {
		$event = $this->an_event();
		update_post_meta( $event, '_pkit_rsvp_email_required', 1 );

		foreach ( [ '', '   ' ] as $blank ) {
			$response = $this->book( $event, [ 'email' => $blank ] );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'email_required', $response->get_data()['code'] );
		}

		$mistyped = $this->book( $event, [ 'email' => 'dana@example' ] )->get_data();
		$this->assertSame( 'invalid_email', $mistyped['code'] );
		$this->assertStringNotContainsString( 'leave it out', $mistyped['message'], 'They cannot.' );

		$this->assertSame( 0, RSVP\get_headcount( $event ) );
		$this->assertSame( 201, $this->book( $event, [ 'email' => 'dana@example.com' ] )->get_status() );
	}

	/** An agent books without the form, so the form can't be what asks. */
	public function test_an_agent_needs_one_too_and_can_tell(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API came in 6.9.' );
		}

		$event = $this->an_event();
		update_post_meta( $event, '_pkit_rsvp_email_required', 1 );

		$listed = array_column( wp_get_ability( 'producerkit/list-upcoming-events' )->execute( [] ), 'rsvp', 'id' );
		$this->assertTrue( $listed[ $event ]['needs_email'] );

		$booking = [
			'event_id' => $event,
			'name'     => 'Dana',
		];
		$book    = static fn ( array $more ) => wp_get_ability( 'producerkit/rsvp-to-event' )->execute( $booking + $more );

		$this->assertFalse( $book( [] )['success'] );
		$this->assertTrue( $book( [ 'email' => 'dana@example.com' ] )['success'] );
	}

	public function test_the_form_says_so(): void {
		$event = $this->an_event();
		$html  = static fn (): string => do_blocks( '<!-- wp:producerkit/event-card {"eventId":' . $event . '} /-->' );
		$box   = static function ( string $html ): WP_HTML_Tag_Processor {
			$tags = new WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag( 'input' ) && 'email' !== $tags->get_attribute( 'type' ) ) {
				continue;
			}
			return $tags;
		};

		$this->assertNull( $box( $html() )->get_attribute( 'required' ) );

		update_post_meta( $event, '_pkit_rsvp_email_required', 1 );
		$needed = $html();
		$input  = $box( $needed );

		$this->assertTrue( $input->get_attribute( 'required' ) );
		$this->assertStringContainsString( '<label for="' . $input->get_attribute( 'id' ) . '">Email</label>', $needed );
		$this->assertStringNotContainsString( 'optional', $needed );
		$this->assertMatchesRegularExpression( '#id="' . $input->get_attribute( 'aria-describedby' ) . '">\s*We’ll send a confirmation#', $needed );
	}

	/** An event can be in a list and in a card of its own on the same page. */
	public function test_two_forms_for_one_event_do_not_share_ids(): void {
		$card = '<!-- wp:producerkit/event-card {"eventId":' . $this->an_event() . '} /-->';
		preg_match_all( '/ id="([^"]+)"/', do_blocks( $card . $card ), $ids );

		$this->assertNotEmpty( $ids[1] );
		$this->assertSame( array_unique( $ids[1] ), $ids[1] );
	}

	/** Dropped without a word, a mistyped one leaves somebody waiting for an email. */
	public function test_a_mistyped_address_is_sent_back(): void {
		$event = $this->an_event();

		$response = $this->book( $event, [ 'email' => 'dana@example' ] );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_email', $response->get_data()['code'] );
		$this->assertSame( 0, RSVP\get_headcount( $event ) );

		$this->assertSame( 201, $this->book( $event, [ 'email' => ' ' ] )->get_status(), 'Blank is leaving it out.' );
	}

	public function test_the_page_says_where_the_confirmation_went(): void {
		$with = $this->book( $this->an_event(), [ 'email' => 'dana@example.com' ] )->get_data();
		$this->assertSame( "You're on the list! We've sent the details to dana@example.com.", $with['message'] );

		$without = $this->book( $this->an_event() )->get_data();
		$this->assertSame( "You're on the list! See you there.", $without['message'] );
	}

	/** @dataProvider not_sent */
	public function test_it_does_not_say_so_when_nothing_was_sent( string $hook ): void {
		add_filter( $hook, '__return_false' );

		$data = $this->book( $this->an_event(), [ 'email' => 'dana@example.com' ] )->get_data();
		$this->assertSame( "You're on the list! See you there.", $data['message'] );
	}

	public static function not_sent(): array {
		return [
			'the owner stopped it'   => [ 'pkit_notify_rsvp_confirmation' ],
			'the server cannot send' => [ 'pre_wp_mail' ],
		];
	}

	public function test_the_confirmation_says_when_and_where(): void {
		$event = $this->an_event();
		$place = self::factory()->post->create(
			[
				'post_type'  => 'pkit_location',
				'post_title' => 'Garden Studio',
			]
		);
		wp_update_post(
			[
				'ID'         => $event,
				'post_title' => 'Ink & Paper',
			]
		);
		update_post_meta( $event, '_pkit_event_location_id', $place );
		update_post_meta( $event, '_pkit_start_datetime', '2099-01-09T18:00:00' );
		update_post_meta( $event, '_pkit_end_datetime', '2099-01-09T21:00:00' );
		update_post_meta( $place, '_pkit_address', '12 Mill Lane' );

		$this->book( $event, [ 'email' => 'dana@example.com' ] );
		$mail = $this->mail_to( 'dana@example.com' );

		$this->assertStringContainsString( 'You are booked for Ink & Paper', $mail['subject'], 'A subject is not HTML.' );
		$this->assertStringContainsString( 'Friday, January 9, 2099, 6:00 pm – 9:00 pm', $mail['message'] );
		$this->assertStringContainsString( 'Garden Studio, 12 Mill Lane', $mail['message'] );
		$this->assertStringContainsString( esc_url( get_permalink( $event ) ), $mail['message'] );

		// A draft is quite likely to be somebody's home.
		wp_update_post(
			[
				'ID'          => $place,
				'post_status' => 'draft',
			]
		);
		$this->book(
			$event,
			[
				'name'  => 'Ada',
				'email' => 'ada@example.com',
			]
		);
		$this->assertStringNotContainsString( 'Mill Lane', $this->mail_to( 'ada@example.com' )['message'] );
	}

	/** A show that runs for weeks was confirmed for its opening hour. */
	public function test_an_event_of_several_days_is_given_in_full(): void {
		$event = $this->an_event();
		update_post_meta( $event, '_pkit_start_datetime', '2099-01-09T18:00:00' );
		update_post_meta( $event, '_pkit_end_datetime', '2099-02-06T17:00:00' );

		$this->assertSame(
			'Friday, January 9, 2099, 6:00 pm – Friday, February 6, 2099, 5:00 pm',
			\ProducerKit\Core\EventTimes\in_words( $event )
		);
		$this->assertSame( '', \ProducerKit\Core\EventTimes\in_words( self::factory()->post->create( [ 'post_type' => 'pkit_event' ] ) ) );
	}

	/* ── How many are coming ──────────────────────────────────── */

	public function test_one_person_is_not_one_people(): void {
		$this->assertSame( '0 people coming', RSVP\headcount_text( 0, null ) );
		$this->assertSame( '1 person coming · 1 spot left', RSVP\headcount_text( 1, 1 ) );
		$this->assertSame( '1,200 people coming · 0 spots left', RSVP\headcount_text( 1200, 0 ) );
	}

	/** The page has nothing to work it out from, so each answer has to bring it. */
	public function test_booking_and_cancelling_both_say_how_many_that_leaves(): void {
		$event = $this->an_event( 5 );
		$card  = '<!-- wp:producerkit/event-card {"eventId":' . $event . '} /-->';

		$booked = $this->book( $event )->get_data();
		$this->assertSame( '1 person coming · 4 spots left', $booked['summary']['text'] );
		$this->assertStringContainsString( '1 person coming · 4 spots left</span>', do_blocks( $card ) );

		$gone = rest_do_request( new WP_REST_Request( 'DELETE', '/producerkit/v1/rsvp/' . $booked['rsvp']['token'] ) );
		$this->assertSame( '0 people coming · 5 spots left', $gone->get_data()['summary']['text'] );
	}

	/* ── The token resolves ───────────────────────────────────── */

	public function test_a_token_resolves_to_its_booking(): void {
		$event = $this->an_event();
		$rsvp  = RSVP\add_rsvp(
			[
				'event_id'   => $event,
				'name'       => 'Jimmy',
				'party_size' => 3,
			]
		);

		$found = RSVP\find_by_token( $rsvp['token'] );

		$this->assertNotNull( $found );
		$this->assertSame( 'Jimmy', $found['name'] );
		$this->assertSame( $event, (int) $found['event_id'] );
	}

	/**
	 * Same answer for an unknown token and one already cancelled, so a guesser
	 * learns nothing from the difference.
	 */
	public function test_an_unknown_token_resolves_to_nothing(): void {
		$this->assertNull( RSVP\find_by_token( 'nosuchtokenatall1234' ) );
		$this->assertNull( RSVP\find_by_token( '' ) );
	}

	public function test_cancelling_by_token_frees_the_place(): void {
		$event = $this->an_event( 6 );
		$rsvp  = RSVP\add_rsvp(
			[
				'event_id'   => $event,
				'name'       => 'Jimmy',
				'party_size' => 2,
			]
		);

		$this->assertNotWPError( $rsvp, is_wp_error( $rsvp ) ? $rsvp->get_error_message() : '' );
		$this->assertSame( 2, RSVP\get_event_rsvp_summary( $event )['headcount'] );

		RSVP\cancel_rsvp( $rsvp['token'] );

		$this->assertSame( 0, RSVP\get_event_rsvp_summary( $event )['headcount'] );
		$this->assertNull( RSVP\find_by_token( $rsvp['token'] ) );
	}

	/** The guest is who is asking, and WordPress gives a guest no edit links. */
	public function test_the_owners_email_links_to_the_event(): void {
		$event = $this->an_event();
		$this->book( $event, [ 'email' => 'dana@example.com' ] );

		$owner = $this->mail_to( get_option( 'admin_email' ) );
		$guest = $this->mail_to( 'dana@example.com' );

		$this->assertStringContainsString( esc_url( admin_url( "post.php?post={$event}&action=edit" ) ), (string) ( $owner['message'] ?? '' ) );
		$this->assertStringContainsString( 'ProducerKit plugin', (string) ( $owner['message'] ?? '' ) );

		// Somebody coming to an event has never heard of it.
		$this->assertStringNotContainsString( 'ProducerKit', (string) ( $guest['message'] ?? 'nothing sent: ProducerKit' ) );
		$this->assertStringContainsString( '>' . untrailingslashit( home_url() ) . '</a></p></body>', $guest['message'] );

		// The one about availability named a page that is not there.
		add_filter( 'pkit_notify_availability_expired', '__return_true' );
		$this->mail = [];
		do_action( 'pkit_availability_expired_purged', 3 );
		$this->assertStringContainsString( 'page=producerkit-availability"', (string) ( $this->mail[0]['message'] ?? '' ) );
	}

	public function test_the_booking_url_carries_the_token(): void {
		$this->assertStringContainsString( 'pkit_rsvp=abc123', RSVPResponse\url_for( 'abc123' ) );
	}

	/* ── The organiser can read them ──────────────────────────── */

	public function test_the_organiser_can_list_who_is_coming(): void {
		$event = $this->an_event();
		RSVP\add_rsvp(
			[
				'event_id'   => $event,
				'name'       => 'Jimmy',
				'party_size' => 2,
			]
		);
		RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Johnny',
			]
		);

		$names = wp_list_pluck( RSVP\get_event_rsvps( $event ), 'name' );

		$this->assertCount( 2, $names );
		$this->assertContains( 'Jimmy', $names );
		$this->assertContains( 'Johnny', $names );
	}

	/** Cancelling takes the guest's token, and nothing else may pass it on. */
	public function test_only_the_screen_gets_the_token_that_cancels(): void {
		$event = $this->an_event();
		$token = RSVP\add_rsvp(
			[
				'event_id' => $event,
				'name'     => 'Jimmy',
			]
		)['token'];
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$_GET['event'] = (string) $event;
		$screen        = get_echo( 'ProducerKit\EventManager\Admin\render_page' );
		unset( $_GET['event'] );

		$this->assertStringContainsString( 'data-token="' . $token . '"', $screen );

		$list  = rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/events/{$event}/rsvps" ) )->get_data();
		$agent = wp_get_ability( 'producerkit/list-event-rsvps' )->execute( [ 'event_id' => $event ] );

		foreach ( [ $list, $agent ] as $answer ) {
			$said = (string) wp_json_encode( $answer );
			$this->assertStringContainsString( 'Jimmy', $said );
			$this->assertStringNotContainsString( $token, $said );
		}
	}

	/**
	 * A guest list is names and email addresses; Contributor is too low a bar.
	 */
	public function test_reading_a_guest_list_requires_more_than_contributor(): void {
		$cap = RSVP\manage_cap();

		$this->assertFalse( user_can( self::factory()->user->create( [ 'role' => 'contributor' ] ), $cap ) );
		$this->assertTrue( user_can( self::factory()->user->create( [ 'role' => 'editor' ] ), $cap ) );
	}

	/* ── The export is a spreadsheet, which executes things ───── */

	/**
	 * A guest controls their own name and note. A cell starting = + - @ runs
	 * as a formula when the organiser opens the list in Excel or Sheets, where
	 * HYPERLINK and WEBSERVICE can send the rest of the sheet somewhere.
	 *
	 * @dataProvider csv_provider
	 */
	public function test_csv_cells_cannot_become_formulas( string $input, string $expected ): void {
		$this->assertSame( $expected, RSVP\esc_csv_field( $input ) );
	}

	public function csv_provider(): array {
		return [
			'ordinary name'   => [ 'Jimmy', 'Jimmy' ],
			'apostrophe name' => [ "O'Brien", "O'Brien" ],
			'equals'          => [ '=HYPERLINK("http://evil.example","click")', "'=HYPERLINK(\"http://evil.example\",\"click\")" ],
			'plus'            => [ '+1-555-0100', "'+1-555-0100" ],
			'minus'           => [ '-2+3', "'-2+3" ],
			'at'              => [ '@SUM(A1:A9)', "'@SUM(A1:A9)" ],
			'tab'             => [ "\tinjected", "'\tinjected" ],
			'plain number'    => [ '42', '42' ],
			'decimal'         => [ '4.50', '4.50' ],
			'empty'           => [ '', '' ],
		];
	}

	/* ── Helpers ──────────────────────────────────────────────── */

	/**
	 * As the form sends it.
	 *
	 * @param array<string, string> $fields
	 */
	private function book( int $event, array $fields = [] ): WP_REST_Response {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%pkit_rsvp_rate%'" );

		$request = new WP_REST_Request( 'POST', "/producerkit/v1/events/{$event}/rsvp" );
		$request->set_header( 'Content-Type', 'multipart/form-data; boundary=x' );
		$request->set_body_params( $fields + [ 'name' => 'Dana' ] );

		return rest_do_request( $request );
	}

	private function an_event( int $cap = 0 ): int {
		$event = self::factory()->post->create(
			[
				'post_type'   => 'pkit_event',
				'post_status' => 'publish',
			]
		);

		update_post_meta( $event, '_pkit_rsvp_enabled', 1 );
		update_post_meta( $event, '_pkit_start_datetime', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );

		if ( $cap > 0 ) {
			update_post_meta( $event, '_pkit_rsvp_cap', $cap );
		}

		return $event;
	}

	private function mail_to( string $address ): ?array {
		foreach ( $this->mail as $mail ) {
			if ( in_array( $address, (array) $mail['to'], true ) ) {
				return $mail;
			}
		}

		return null;
	}

	/**
	 * Mail sent to anyone other than the site admin.
	 *
	 * @return array<int, array>
	 */
	private function mail_addressed_beyond_admin(): array {
		$admin = get_option( 'admin_email' );

		return array_values(
			array_filter(
				$this->mail,
				static fn ( array $m ): bool => (array) $m['to'] !== [ $admin ]
			)
		);
	}
}
