<?php
/**
 * What the request form gives Onsite Spam Guard to go on, and when.
 *
 * That plugin hides a box in the form for bots to fill in. The form used to be
 * sent as JSON, which is the one way of sending it that the plugin cannot read,
 * so a bot that filled the box in was let through.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Store;

final class SpamGuardHandoffTest extends WP_UnitTestCase {

	/** @var array<int, array{0: array<string, mixed>, 1: string}> What the stand-in was asked, and about which form. */
	public static array $asked = [];

	/** What it answers, or null for yes. */
	public static ?WP_Error $answer = null;

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once __DIR__ . '/onsite-spam-guard-stand-in.php';
	}

	public function set_up(): void {
		parent::set_up();
		self::$asked  = [];
		self::$answer = null;

		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%pkit_commission_rate%'" );
	}

	public function tear_down(): void {
		self::$asked  = [];
		self::$answer = null;
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function send( array $fields = [] ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/commissions' );
		$request->set_header( 'Content-Type', 'multipart/form-data; boundary=x' );
		$request->set_body_params(
			array_merge(
				[
					'name'        => 'Dana Rivers',
					'email'       => 'dana@example.com',
					'description' => 'A logo for a bakery.',
				],
				$fields
			)
		);

		return rest_do_request( $request );
	}

	private function total(): int {
		return Store\list_commissions()['total'];
	}

	public function test_it_is_shown_what_the_customer_wrote(): void {
		$this->assertSame( 201, $this->send()->get_status() );

		$this->assertCount( 1, self::$asked );
		[ $fields, $context ] = self::$asked[0];

		$this->assertSame( 'commission', $context );
		$this->assertSame( 'A logo for a bakery.', $fields['content'] );
		$this->assertSame( 'Dana Rivers', $fields['author'] );
		$this->assertSame( 'dana@example.com', $fields['email'] );
	}

	/**
	 * Given a value, the plugin takes it at its word. Given none, it looks for
	 * its box under the name it has on this site.
	 */
	public function test_the_plugin_is_left_to_find_its_own_trap(): void {
		$this->send(
			[
				'ossg_1a2b3c'                        => 'http://spam.example',
				'simple_spam_shield_form_loaded'     => '1798749669.abc',
				'simple_spam_shield_behavioral_data' => '{"clicks":2}',
			]
		);

		$fields = self::$asked[0][0];

		$this->assertArrayNotHasKey( 'simple_spam_shield_website_url', $fields, 'A blank here says the box was empty.' );
		$this->assertSame( '1798749669.abc', $fields['simple_spam_shield_form_loaded'] );
		$this->assertSame( '{"clicks":2}', $fields['simple_spam_shield_behavioral_data'] );
	}

	public function test_a_trap_sent_under_its_published_name_is_passed_on(): void {
		$this->send( [ 'simple_spam_shield_website_url' => 'http://spam.example' ] );

		$this->assertSame( 'http://spam.example', self::$asked[0][0]['simple_spam_shield_website_url'] );
	}

	public function test_what_it_refuses_is_not_kept(): void {
		$before       = $this->total();
		self::$answer = new WP_Error( 'honeypot_failed', 'Submission rejected.', [ 'status' => 403 ] );

		$response = $this->send();

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'Submission rejected.', $response->get_data()['message'] );
		$this->assertSame( $before, $this->total() );
	}

	/**
	 * It remembers what it has passed, and will not see it again for a minute.
	 * Somebody sent back to fix a date is about to send the same words.
	 *
	 * @dataProvider mistakes
	 */
	public function test_it_is_not_asked_about_a_request_that_is_going_back( array $mistake ): void {
		$this->assertSame( 400, $this->send( $mistake )->get_status() );
		$this->assertSame( [], self::$asked );

		$this->assertSame( 201, $this->send()->get_status(), 'Put right, it goes through.' );
	}

	public static function mistakes(): array {
		return [
			'no name'        => [ [ 'name' => ' ' ] ],
			'no address'     => [ [ 'email' => 'dana' ] ],
			'no description' => [ [ 'description' => ' ' ] ],
			'too long'       => [ [ 'description' => str_repeat( 'a', 5001 ) ] ],
			'a wrong date'   => [ [ 'deadline' => '2026-02-31' ] ],
		];
	}

	public function test_it_is_not_asked_once_a_connection_has_sent_too_many(): void {
		add_filter( 'pkit_commission_rate_limit', fn () => 1 );
		$this->send();
		self::$asked = [];

		$this->assertSame( 429, $this->send()->get_status() );
		$this->assertSame( [], self::$asked );
	}

	/**
	 * Three links is that plugin's limit for a comment, and its settings page
	 * has nothing to call a form that has not said what it is.
	 */
	public function test_the_form_introduces_itself(): void {
		$contexts = apply_filters( 'simple_spam_shield_contexts', [ 'comment' => [ 'label' => 'Comments' ] ] );

		$this->assertArrayHasKey( 'comment', $contexts, 'Nobody else is pushed out.' );
		$this->assertSame( 'ProducerKit request form', $contexts['commission']['label'] );
		$this->assertSame( 10, $contexts['commission']['defaults']['simple_spam_shield_link_limit_max'] );
	}

	/**
	 * WordPress does this, for as long as every field says that it is a string.
	 */
	public function test_a_field_sent_as_a_list_is_refused(): void {
		$before = $this->total();

		$this->assertSame( 400, $this->send( [ 'name' => [ 'a', 'b' ] ] )->get_status() );
		$this->assertSame( 400, $this->send( [ 'phone' => [ 'a' => 1 ] ] )->get_status() );
		$this->assertSame( $before, $this->total() );
	}

	public function test_the_form_can_say_thank_you_after_it_has_gone(): void {
		$html = do_blocks( '<!-- wp:producerkit/commission-form /-->' );

		$this->assertGreaterThan(
			strpos( $html, '</form>' ),
			strpos( $html, 'pkit-commission-form__message' ),
			'Inside the form, the message was hidden along with it.'
		);
		$this->assertStringContainsString( 'your request is in', $html, 'Worded in PHP, where it can be translated.' );
	}
}
