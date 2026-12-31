<?php
/**
 * What a quote says its price covers: what is included, how many rounds of
 * changes, and what the customer may do with it.
 *
 * It has to read the same in the email, on the page where they accept it, and
 * on the maker's own screen afterwards, since it is what gets argued about.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Admin;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Store;

final class QuoteTermsTest extends WP_UnitTestCase {

	/** @var array<int, array{to: mixed, message: string}> */
	private array $mail = [];

	private const TERMS = [
		'scope'        => "Logo in color and black\nBusiness card",
		'revisions'    => 2,
		'usage_rights' => 'On your website & menus <not> on shirts.',
	];

	public function set_up(): void {
		parent::set_up();
		$this->mail = [];
		add_filter( 'pkit_commission_rate_limit', fn () => 100 );
		add_filter(
			'pre_wp_mail',
			function ( $sent, array $mail ) {
				$this->mail[] = $mail;
				return true;
			},
			10,
			2
		);
		delete_option( Store\USUAL_TERMS_OPTION );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	private function request(): array {
		return Store\create(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'description' => 'A logo for a bakery.',
			]
		);
	}

	private function quote( int $id, array $params = [] ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', "/producerkit/v1/commissions/{$id}/quote" );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array_merge( [ 'price' => '300' ], $params ) ) );

		return rest_do_request( $request );
	}

	private function screen(): string {
		ob_start();
		Admin\render_page();

		return (string) ob_get_clean();
	}

	public function test_they_are_kept_and_given_back(): void {
		$c = $this->quote( $this->request()['id'], self::TERMS + [ 'maker_note' => 'Looking forward to it.' ] )->get_data();

		$this->assertSame( self::TERMS['scope'], $c['scope'] );
		$this->assertSame( 2, $c['revisions'] );
		// As WordPress cleans any plain text: a stray "<" is kept, a tag is not.
		$this->assertStringStartsWith( 'On your website & menus', $c['usage_rights'] );
		$this->assertSame( 'Looking forward to it.', $c['maker_note'] );
	}

	/** Saying there are no changes, and not mentioning them, are different. */
	public function test_none_is_not_the_same_as_not_said(): void {
		$none = $this->quote( $this->request()['id'], [ 'revisions' => 0 ] )->get_data();
		$this->assertSame( 0, $none['revisions'] );
		$this->assertSame( [ 'Changes included' => 'None' ], QuoteResponse\terms( $none ) );

		foreach ( [ [], [ 'revisions' => null ] ] as $unsaid ) {
			$c = $this->quote( $this->request()['id'], $unsaid )->get_data();
			$this->assertNull( $c['revisions'] );
			$this->assertSame( [], QuoteResponse\terms( $c ) );
		}
	}

	public function test_one_round_is_not_rounds(): void {
		$this->assertSame( [ 'Changes included' => '1 round' ], QuoteResponse\terms( [ 'revisions' => 1 ] ) );
		$this->assertSame( [ 'Changes included' => '2 rounds' ], QuoteResponse\terms( [ 'revisions' => 2 ] ) );
	}

	/** @dataProvider wrong_rounds */
	public function test_a_number_of_rounds_that_makes_no_sense_is_refused( mixed $rounds ): void {
		$id = $this->request()['id'];

		$this->assertSame( 400, $this->quote( $id, [ 'revisions' => $rounds ] )->get_status() );
		$this->assertSame( 'new', Store\get( $id )['status'], 'And no quote goes out.' );
	}

	public static function wrong_rounds(): array {
		return [ [ -1 ], [ 100 ], [ 'two' ], [ 1.5 ] ];
	}

	public function test_the_other_way_in_refuses_them_too(): void {
		$this->assertSame( 'invalid_revisions', Store\send_quote( $this->request()['id'], 300.0, terms: [ 'revisions' => -1 ] )->get_error_code() );
	}

	public function test_the_customer_reads_them_before_accepting(): void {
		$this->mail = [];
		$c          = $this->quote( $this->request()['id'], self::TERMS )->get_data();

		$email = end( $this->mail )['message'];
		$page  = QuoteResponse\confirmation_html( (string) $c['quote_token'], $c );

		foreach ( [ $email, $page ] as $html ) {
			$this->assertStringContainsString( 'What is included', $html );
			$this->assertMatchesRegularExpression( '/Logo in color and black<br ?\/?>\s*Business card/', $html );
			$this->assertStringContainsString( '2 rounds', $html );
			$this->assertStringContainsString( 'website &amp; menus', $html );
		}
	}

	public function test_both_can_read_them_afterwards(): void {
		$id = $this->request()['id'];
		$this->quote( $id, self::TERMS + [ 'maker_note' => 'See you soon.' ] );
		$c = Store\set_status( $id, 'accepted' );

		$this->assertStringContainsString( '2 rounds', QuoteResponse\standing_html( $c ) );

		$screen = $this->screen();
		$this->assertStringContainsString( '2 rounds', $screen );
		$this->assertStringContainsString( 'Business card', $screen );
		$this->assertStringContainsString( 'See you soon.', $screen );
	}

	/**
	 * The note was sent with the quote and then wiped by the next one, because
	 * the form had nowhere to show it.
	 */
	public function test_quoting_again_starts_from_the_last_quote(): void {
		$this->quote( $this->request()['id'], self::TERMS + [ 'maker_note' => 'See you soon.' ] );

		$screen = $this->screen();
		$this->assertStringContainsString( 'Business card</textarea>', $screen );
		$this->assertStringContainsString( 'See you soon.</textarea>', $screen );
		$this->assertMatchesRegularExpression( '/class="pkit-revisions"[^>]*value="2"/', $screen );
		$this->assertMatchesRegularExpression( '/<details class="pkit-terms"[^>]*open/', $screen, 'Nothing goes out unseen.' );
	}

	/** Two rounds, and the same words about use, are what most of them offer everybody. */
	public function test_a_quote_for_somebody_else_starts_with_the_usual_terms(): void {
		$this->quote( $this->request()['id'], self::TERMS + [ 'maker_note' => 'See you soon.' ] );
		$usual = Admin\usual_terms( Store\to_public( Store\get( $this->request()['id'] ) ) );

		$this->assertSame( '2', $usual['revisions'] );
		$this->assertStringStartsWith( 'On your website', $usual['usage_rights'] );
		$this->assertSame( '', $usual['scope'], 'This was for the last customer.' );
		$this->assertSame( '', $usual['maker_note'], 'So was this.' );
	}

	public function test_a_quote_that_says_nothing_about_them_changes_nothing(): void {
		$this->quote( $this->request()['id'], self::TERMS );
		$this->quote( $this->request()['id'] );
		$this->assertSame( 2, get_option( Store\USUAL_TERMS_OPTION )['revisions'] );

		$this->quote(
			$this->request()['id'],
			[
				'revisions'    => null,
				'usage_rights' => '',
			]
		);
		$this->assertNull( get_option( Store\USUAL_TERMS_OPTION )['revisions'], 'Emptying the boxes does.' );
	}

	public function test_a_trade_that_never_uses_them_finds_them_folded_away(): void {
		$this->request();

		$this->assertDoesNotMatchRegularExpression( '/<details class="pkit-terms"[^>]*open/', $this->screen() );
	}

	public function test_an_assistant_can_set_them(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Needs the Abilities API.' );
		}

		$result = wp_get_ability( 'producerkit/send-commission-quote' )->execute(
			[
				'id'    => $this->request()['id'],
				'price' => 300,
			] + self::TERMS
		);

		$this->assertTrue( $result['success'] );
		$this->assertSame( 2, $result['commission']['revisions'] );
		$this->assertSame( self::TERMS['scope'], $result['commission']['scope'] );
	}
}
