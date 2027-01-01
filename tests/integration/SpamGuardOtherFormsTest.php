<?php
/**
 * Bookings and pre-orders are shown to Onsite Spam Guard too.
 *
 * Pre-orders never were. Bookings were, but without the plugin's own fields, so
 * its trap box caught nobody; and before anything else had been checked, so the
 * second event somebody booked looked like the first one sent twice. An agent's
 * bookings and orders, which nobody has to sign in to make, went round it.
 *
 * @see SpamGuardHandoffTest for the request form, and for what the stand-in does.
 */

declare(strict_types=1);

use ProducerKit\Core\Requests;
use ProducerKit\EventManager\RSVP;
use ProducerKit\PreOrder\Orders;

final class SpamGuardOtherFormsTest extends WP_UnitTestCase {

	private int $event;
	private int $product;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/onsite-spam-guard-stand-in.php';
	}

	public function set_up(): void {
		parent::set_up();
		SpamGuardStandIn::reset();

		// add_rsvp() opens a transaction for an event with a cap, which ends the
		// test's own, so rows can be left from another test.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . RSVP\table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own table name.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%pkit_rsvp_rate%' OR option_name LIKE '%pkit_preorder_rate%'" );

		$this->event   = $this->an_event();
		$this->product = self::factory()->post->create(
			[
				'post_type'  => 'pkit_product',
				'post_title' => 'Heron Print',
				'meta_input' => [ '_pkit_price' => '$4' ],
			]
		);
	}

	public function tear_down(): void {
		SpamGuardStandIn::reset();
		parent::tear_down();
	}

	private function an_event(): int {
		$event = self::factory()->post->create( [ 'post_type' => 'pkit_event' ] );
		update_post_meta( $event, '_pkit_rsvp_enabled', 1 );
		update_post_meta( $event, '_pkit_start_datetime', wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS ) );

		return $event;
	}

	/**
	 * What a form has in it, filled in properly.
	 *
	 * @return array<string, mixed>
	 */
	private function filled_in( string $form ): array {
		$who = [
			'name'  => 'Dana Rivers',
			'email' => 'dana@example.com',
			'note'  => 'See <a href="http://spam.example">this</a>.',
		];

		// Everything is a word when it comes from a form.
		return 'rsvp' === $form ? $who + [ 'party_size' => '2' ] : $who + [
			'pickup_date' => wp_date( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ),
			'location_id' => '0',
			'items'       => [
				[
					'product_id' => (string) $this->product,
					'qty'        => '3',
				],
			],
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function send( string $form, array $fields = [], ?int $event = null ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/' . ( 'rsvp' === $form ? 'events/' . ( $event ?? $this->event ) . '/rsvp' : 'preorders' ) );
		$request->set_header( 'Content-Type', 'multipart/form-data; boundary=x' );
		$request->set_body_params( array_merge( $this->filled_in( $form ), $fields ) );

		return rest_do_request( $request );
	}

	private function kept( string $form ): int {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ( 'rsvp' === $form ? RSVP\table_name() : Orders\table_name() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own table name.
	}

	public static function forms(): array {
		return [
			'a booking'   => [ 'rsvp' ],
			'a pre-order' => [ 'preorder' ],
		];
	}

	/** @dataProvider forms */
	public function test_it_is_shown_what_was_written_as_it_was_written( string $form ): void {
		$this->assertSame( 201, $this->send( $form )->get_status() );

		$this->assertCount( 1, SpamGuardStandIn::$asked );
		[ $fields, $context ] = SpamGuardStandIn::$asked[0];

		$this->assertSame( 'pkit_' . $form, $context );
		$this->assertStringContainsString( 'See <a href="http://spam.example">this</a>.', $fields['content'], 'The link goes when it is cleaned up.' );
		$this->assertSame( 'Dana Rivers', $fields['author'] );
		$this->assertSame( 'dana@example.com', $fields['email'] );
	}

	/** @dataProvider forms */
	public function test_its_own_fields_are_handed_back_and_its_trap_left_to_it( string $form ): void {
		$this->send(
			$form,
			[
				'ossg_1a2b3c'                        => 'http://spam.example',
				'simple_spam_shield_form_loaded'     => '1798749669.abc',
				'simple_spam_shield_behavioral_data' => '{"clicks":2}',
			]
		);

		$fields = SpamGuardStandIn::$asked[0][0];

		$this->assertArrayNotHasKey( 'simple_spam_shield_website_url', $fields, 'A blank here says the box was empty.' );
		$this->assertSame( '1798749669.abc', $fields['simple_spam_shield_form_loaded'] );
		$this->assertSame( '{"clicks":2}', $fields['simple_spam_shield_behavioral_data'] );
	}

	/** @dataProvider forms */
	public function test_its_fields_are_single_values( string $form ): void {
		$this->assertSame( 400, $this->send( $form, [ 'simple_spam_shield_behavioral_data' => [ 'x' ] ] )->get_status() );
		$this->assertSame( [], SpamGuardStandIn::$asked );
	}

	/** @dataProvider forms */
	public function test_what_it_refuses_is_not_kept( string $form ): void {
		$before                   = $this->kept( $form );
		SpamGuardStandIn::$answer = new WP_Error( 'honeypot_failed', 'Submission rejected.', [ 'status' => 403 ] );

		$response = $this->send( $form );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'Submission rejected.', $response->get_data()['message'] );
		$this->assertSame( $before, $this->kept( $form ) );
	}

	/**
	 * It will not see the same words again for a minute, and somebody sent back
	 * to put something right is about to send them.
	 *
	 * @dataProvider mistakes
	 */
	public function test_it_is_not_asked_about_one_that_is_going_back( string $form, array $mistake ): void {
		$this->assertSame( 400, $this->send( $form, $mistake )->get_status() );
		$this->assertSame( [], SpamGuardStandIn::$asked );
		$this->assertSame( 201, $this->send( $form )->get_status(), 'Put right, it goes through.' );
	}

	public static function mistakes(): array {
		return [
			'a booking without a name'       => [ 'rsvp', [ 'name' => ' ' ] ],
			'a pre-order without a name'     => [ 'preorder', [ 'name' => ' ' ] ],
			'a pre-order for the wrong day'  => [ 'preorder', [ 'pickup_date' => '2020-01-01' ] ],
			'a pre-order for something gone' => [
				'preorder',
				[
					'items' => [
						[
							'product_id' => 999999,
							'qty'        => 1,
						],
					],
				],
			],
		];
	}

	public function test_it_is_not_asked_about_a_booking_already_made(): void {
		$this->send( 'rsvp' );
		SpamGuardStandIn::$asked = [];

		$this->assertSame( 409, $this->send( 'rsvp' )->get_status() );
		$this->assertSame( [], SpamGuardStandIn::$asked );
	}

	/** @dataProvider forms */
	public function test_it_is_not_asked_about_a_bot_our_own_trap_has( string $form ): void {
		$before = $this->kept( $form );

		$this->assertSame( 201, $this->send( $form, [ 'website' => '0' ] )->get_status(), 'It is not told.' );
		$this->assertSame( [], SpamGuardStandIn::$asked );
		$this->assertSame( $before, $this->kept( $form ) );
	}

	/**
	 * The plugin's own log is a table, and an event that turns out to be full
	 * undoes whatever was written since the count began.
	 */
	public function test_it_is_asked_before_the_seats_are_counted(): void {
		update_post_meta( $this->event, '_pkit_rsvp_cap', 5 );
		$order = [];
		add_filter(
			'query',
			static function ( string $sql ) use ( &$order ): string {
				if ( 'START TRANSACTION' === $sql ) {
					$order[] = count( SpamGuardStandIn::$asked );
				}
				return $sql;
			}
		);

		$this->send( 'rsvp' );

		$this->assertSame( [ 1 ], $order );
	}

	/**
	 * Most notes are empty. By their names alone, an order for what somebody
	 * forgot is the same as the one before it.
	 */
	public function test_two_different_orders_do_not_look_the_same(): void {
		$this->send( 'preorder', [ 'note' => '' ] );
		$this->send( 'preorder', [ 'note' => '' ] );
		$this->send(
			'preorder',
			[
				'note'  => '',
				'items' => [
					[
						'product_id' => $this->product,
						'qty'        => 1,
					],
				],
			]
		);

		[ $first, $again, $other ] = array_column( array_column( SpamGuardStandIn::$asked, 0 ), 'content' );

		$this->assertSame( $first, $again, 'Sent twice by mistake, it is one order.' );
		$this->assertNotSame( $first, $other );
		$this->assertStringNotContainsString( 'Heron', $first, 'A blocked word in a product name would turn every order away.' );
	}

	/** Nor two bookings: somebody going to both events is not repeating themselves. */
	public function test_bookings_for_two_events_do_not_look_the_same(): void {
		$this->send( 'rsvp', [ 'note' => '' ] );
		$this->event = $this->an_event();
		$this->send( 'rsvp', [ 'note' => '' ] );

		[ $first, $second ] = array_column( array_column( SpamGuardStandIn::$asked, 0 ), 'content' );

		$this->assertNotSame( $first, $second );
	}

	/**
	 * Anybody can use these, signed in or not, so they are another way in.
	 *
	 * @dataProvider abilities
	 */
	public function test_an_agent_is_checked_as_well( string $form, string $ability ): void {
		wp_set_current_user( 0 );
		$before                   = $this->kept( $form );
		SpamGuardStandIn::$answer = new WP_Error( 'link_limit_failed', 'Too many links.', [ 'status' => 403 ] );

		$input = $this->filled_in( $form );
		if ( 'rsvp' === $form ) {
			$input = array_merge(
				$input,
				[
					'event_id'   => $this->event,
					'party_size' => 2,
				]
			);
		} else {
			$input['location_id'] = 0;
			$input['items']       = [
				[
					'product_id' => $this->product,
					'qty'        => 3,
				],
			];
		}

		$result = wp_get_ability( $ability )->execute( $input );

		$this->assertSame( 'pkit_' . $form, SpamGuardStandIn::$asked[0][1] );
		$this->assertFalse( $result['success'] );
		$this->assertSame( 'Too many links.', $result['message'] );
		$this->assertSame( $before, $this->kept( $form ) );
	}

	public static function abilities(): array {
		return [
			'booking'  => [ 'rsvp', 'producerkit/rsvp-to-event' ],
			'ordering' => [ 'preorder', 'producerkit/create-preorder' ],
		];
	}

	public function test_both_have_a_name_on_its_settings_page(): void {
		$contexts = apply_filters( 'simple_spam_shield_contexts', [] );

		$this->assertSame( 'ProducerKit RSVPs', $contexts['pkit_rsvp']['label'] );
		$this->assertSame( 'ProducerKit pre-order form', $contexts['pkit_preorder']['label'] );
		$this->assertSame( 1, $contexts['pkit_rsvp']['defaults']['simple_spam_shield_duplicate_window_seconds'], 'One name at two events is not a repeat.' );
		$this->assertSame( [], $contexts['pkit_preorder']['defaults'] );
	}

	/* ── The forms themselves ─────────────────────────────────── */

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function blocks(): array {
		return [
			'the request form'     => [ 'commission-form', '' ],
			'the pre-order form'   => [ 'preorder-form', '' ],
			'an event card'        => [ 'event-card', 'eventId' ],
			'a card in the events' => [ 'event-list', '' ],
		];
	}

	/** @dataProvider blocks */
	public function test_its_fields_are_inside_a_form( string $block, string $about ): void {
		$html = do_blocks( "<!-- wp:producerkit/{$block} " . ( $about ? wp_json_encode( [ $about => $this->event ] ) : '' ) . ' /-->' );

		$this->assertSame( 1, preg_match( '#<form.*?</form>#s', $html, $form ), 'The plugin only looks after a form.' );
		$this->assertStringContainsString( 'name="ossg_1a2b3c"', $form[0] );
		$this->assertStringContainsString( 'name="simple_spam_shield_form_loaded"', $form[0] );
		$this->assertStringContainsString( 'value="1798749669.abc"', $form[0], 'Without its signed time, the plugin cannot tell how long the form took.' );
		$this->assertStringContainsString( 'name="simple_spam_shield_behavioral_data"', $form[0] );
		$this->assertStringContainsString( 'name="website"', $form[0], 'And our own trap, read from the form like the rest.' );
		$this->assertStringContainsString( 'type="submit"', $form[0] );
		$this->assertStringNotContainsString( 'id="ossg_', $html, 'The same id on every event in a list.' );
	}

	/**
	 * With its protection switched off, the plugin gives out the box and not the
	 * stylesheet that hides it.
	 */
	public function test_the_box_is_out_of_sight_whether_or_not_the_plugin_hides_it(): void {
		ob_start();
		Requests\print_spam_guard_fields();
		$html = (string) ob_get_clean();

		$this->assertStringStartsWith( '<div class="pkit-unseen" aria-hidden="true">', $html );
		$this->assertStringContainsString( '.pkit-unseen {', (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/shared.css' ) );
	}
}
