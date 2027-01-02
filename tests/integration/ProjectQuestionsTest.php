<?php
/**
 * What a request is asked when one kind of job starts from different facts
 * than the rest, and the budgets it is offered.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Admin;
use ProducerKit\Commissions\Budgets;
use ProducerKit\Commissions\Portfolio;
use ProducerKit\Commissions\Questions;
use ProducerKit\Commissions\QuoteResponse;
use ProducerKit\Commissions\Store;
use ProducerKit\ProducerProfiles\Profiles;

require_once __DIR__ . '/onsite-spam-guard-stand-in.php';

final class ProjectQuestionsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( Profiles\OPTION, [ 'visual-arts' ] );
		foreach ( [ 'Website', 'Poster' ] as $type ) {
			if ( ! term_exists( $type, 'pkit_product_type' ) ) {
				wp_insert_term( $type, 'pkit_product_type' );
			}
		}
		add_filter( 'pkit_commission_rate_limit', static fn (): int => 1000 );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		delete_option( Budgets\OPTION );
		unset( $_POST['budgets'], $_REQUEST['_wpnonce'], $_POST['_wpnonce'] );
		parent::tear_down();
	}

	private const ANSWERS = [
		'pages'   => "Home\nShop",
		'stage'   => 'redesign',
		'address' => 'rivers.example',
		'builder' => 'My cousin, in WordPress',
		'brand'   => [ 'logo', 'fonts' ],
	];

	private function ask( array $with = [] ): array|WP_Error {
		return Store\create(
			$with + [
				'name'         => 'Dana Rivers',
				'email'        => 'dana@example.com',
				'description'  => 'Something calm and easy to read.',
				'product_type' => 'website',
				'answers'      => self::ANSWERS,
			]
		);
	}

	/** @return array<string, string> Key => what they said. */
	private static function said( array $commission ): array {
		return array_column( $commission['answers'], 'answer', 'key' );
	}

	private function form( array $attributes = [] ): string {
		return do_blocks( '<!-- wp:producerkit/commission-form ' . wp_json_encode( (object) $attributes ) . ' /-->' );
	}

	private function screen(): string {
		ob_start();
		Admin\render_page();
		return (string) ob_get_clean();
	}

	/* ── What is kept ─────────────────────────────────────────── */

	public function test_answers_are_kept_with_the_words_they_answered(): void {
		$made = $this->ask();
		$this->assertIsArray( $made );

		$kept = Store\to_public( Store\get( $made['id'] ) );
		$this->assertSame( $made['answers'], $kept['answers'] );
		$this->assertSame(
			[
				'pages'   => "Home\nShop",
				'stage'   => 'A redesign of the one I have',
				'address' => 'https://rivers.example',
				'builder' => 'My cousin, in WordPress',
				'brand'   => 'Logo, Fonts',
			],
			self::said( $kept )
		);
		$this->assertSame( 'Which pages do you need designed?', $kept['answers'][0]['question'] );
	}

	/** A question reworded next year was not the one this person answered. */
	public function test_an_answer_outlives_its_question(): void {
		$id = $this->ask()['id'];
		update_option( Profiles\OPTION, [ 'pottery' ] );

		$this->assertSame( [], Questions\sets() );
		$this->assertCount( 5, Store\to_public( Store\get( $id ) )['answers'] );
		$this->assertStringContainsString( 'My cousin, in WordPress', $this->screen() );
	}

	public function test_a_question_left_blank_is_not_kept(): void {
		$made = $this->ask(
			[
				'answers' => [
					'pages'   => '  ',
					'stage'   => '',
					'brand'   => [],
					'builder' => 'Me',
				],
			]
		);

		$this->assertSame( [ 'builder' => 'Me' ], self::said( $made ) );
	}

	public function test_only_the_chosen_type_is_asked(): void {
		$this->assertSame( [], $this->ask( [ 'product_type' => 'poster' ] )['answers'] );
		$this->assertSame( [], $this->ask( [ 'product_type' => '' ] )['answers'] );
		$this->assertSame( [], $this->ask( [ 'answers' => [] ] )['answers'] );
	}

	/**
	 * @dataProvider nonsense
	 */
	public function test_only_what_was_asked_can_be_answered( mixed $sent, array $kept ): void {
		$made = $this->ask( [ 'answers' => $sent ] );

		$this->assertIsArray( $made );
		$this->assertSame( $kept, self::said( $made ) );
	}

	public static function nonsense(): array {
		return [
			'not a list'           => [ 'hello', [] ],
			'a question of theirs' => [ [ 'price' => 'free' ], [] ],
			'a choice of theirs'   => [
				[
					'stage' => 'both',
					'brand' => [ 'logo', 'mascot' ],
				],
				[ 'brand' => 'Logo' ],
			],
			'a list for a line'    => [
				[
					'builder' => [ 'me', 'you' ],
					'pages'   => [ 'x' ],
				],
				[],
			],
			'lists in a list'      => [ [ 'brand' => [ [ 'logo' ], 'fonts' ] ], [ 'brand' => 'Fonts' ] ],
			'two for one choice'   => [ [ 'stage' => [ 'new', 'redesign' ] ], [] ],
			'markup'               => [ [ 'builder' => '<script>alert(1)</script>Me' ], [ 'builder' => 'Me' ] ],
			'not an address'       => [ [ 'address' => 'we only have a Facebook page' ], [ 'address' => 'we only have a Facebook page' ] ],
			'a disguised address'  => [ [ 'address' => 'https://bank.example@evil.example' ], [ 'address' => 'https://bank.example@evil.example' ] ],
		];
	}

	public function test_an_answer_has_a_limit(): void {
		$said = self::said(
			$this->ask(
				[
					'answers' => [
						'pages'   => str_repeat( 'é', 9000 ),
						'builder' => str_repeat( 'é', 9000 ),
					],
				]
			)
		);

		$this->assertSame( 2000, mb_strlen( $said['pages'] ) );
		$this->assertSame( 200, mb_strlen( $said['builder'] ) );
	}

	public function test_the_route_takes_them(): void {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/commissions' );
		$request->set_body_params(
			[
				'name'         => 'Dana Rivers',
				'email'        => 'dana@example.com',
				'description'  => 'A site.',
				'product_type' => 'website',
				'answers'      => self::ANSWERS,
			]
		);
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertCount( 5, $response->get_data()['answers'] );
	}

	public function test_the_spam_guard_reads_them(): void {
		SpamGuardStandIn::reset();
		$this->ask( [ 'answers' => [ 'builder' => 'buy pills at pills.example' ] ] );

		$this->assertSame( "Something calm and easy to read.\nbuy pills at pills.example", SpamGuardStandIn::$asked[0][0]['content'] );
		SpamGuardStandIn::reset();
	}

	/* ── Who sees them ────────────────────────────────────────── */

	public function test_the_maker_reads_them_on_the_screen(): void {
		$this->ask();
		$screen = $this->screen();

		$this->assertStringContainsString( 'Who will build it, and with what?', $screen );
		$this->assertStringContainsString( 'My cousin, in WordPress', $screen );
		$this->assertStringContainsString( '<a href="https://rivers.example" target="_blank" rel="noopener noreferrer nofollow"', $screen );
	}

	/** An address that goes somewhere else than it says is text. */
	public function test_a_disguised_address_is_not_a_link(): void {
		$this->ask( [ 'answers' => [ 'address' => 'https://bank.example@evil.example' ] ] );

		$this->assertStringContainsString( 'https://bank.example@evil.example', $this->screen() );
		$this->assertStringNotContainsString( 'href="https://bank.example', $this->screen() );
	}

	public function test_the_maker_is_emailed_them(): void {
		reset_phpmailer_instance();
		$this->ask();
		$body = tests_retrieve_phpmailer_instance()->get_sent()->body;

		$this->assertStringContainsString( 'Which pages do you need designed?', $body );
		$this->assertStringContainsString( 'Logo, Fonts', $body );
	}

	public function test_the_customer_sees_what_they_said(): void {
		ob_start();
		QuoteResponse\render_details( $this->ask() );
		$page = (string) ob_get_clean();

		$this->assertStringContainsString( '<dt>Who will build it, and with what?</dt>', $page );
		$this->assertStringContainsString( 'My cousin, in WordPress', $page );
	}

	public function test_an_ai_agent_is_told_about_them(): void {
		$schema = \ProducerKit\Commissions\Abilities\COMMISSION_SCHEMA['properties']['answers'] ?? [];

		$this->assertSame( array_keys( $this->ask()['answers'][0] ), array_keys( $schema['items']['properties'] ?? [] ) );
	}

	/** They are the customer's words about the customer's business. */
	public function test_they_stay_out_of_the_portfolio(): void {
		$made = $this->ask();
		foreach ( [ 'accepted', 'in_progress', 'complete' ] as $status ) {
			global $wpdb;
			$wpdb->update( Store\table_name(), [ 'status' => $status ], [ 'id' => $made['id'] ] );
		}
		$post = Portfolio\add( $made['id'] )['id'];

		$all = wp_json_encode( [ get_post( $post ), get_post_meta( $post ) ] );
		$this->assertStringNotContainsString( 'cousin', $all );
		$this->assertStringNotContainsString( 'rivers.example', $all );
	}

	/* ── The form ─────────────────────────────────────────────── */

	public function test_the_form_holds_them_back_until_the_type_is_chosen(): void {
		$tags = new WP_HTML_Tag_Processor( $this->form() );

		$this->assertTrue( $tags->next_tag( [ 'class_name' => 'pkit-commission-form__questions' ] ) );
		$this->assertSame( 'FIELDSET', $tags->get_tag() );
		$this->assertSame( 'website', $tags->get_attribute( 'data-for-type' ) );
		// Disabled, or the boxes nobody can see would be sent too.
		$this->assertTrue( $tags->get_attribute( 'hidden' ) );
		$this->assertTrue( $tags->get_attribute( 'disabled' ) );
	}

	/** Every box has a label and a name the route reads. */
	public function test_every_question_can_be_answered(): void {
		$form = $this->form();

		foreach ( [ 'pages', 'stage', 'address', 'builder' ] as $key ) {
			$this->assertSame( 1, preg_match( '/id="([^"]+)" name="answers\[' . $key . '\]"/', $form, $box ), $key );
			$this->assertStringContainsString( 'for="' . $box[1] . '"', $form );
		}
		$this->assertSame( 3, substr_count( $form, 'name="answers[brand][]"' ) );
		$this->assertStringContainsString( 'role="group"', $form );
	}

	/** A customer has a project in mind, not a product. */
	public function test_the_types_are_called_what_the_job_is(): void {
		$this->assertMatchesRegularExpression( '/-type">\s*Type of project\s*</', $this->form() );

		update_option( Profiles\OPTION, [ 'beekeeping' ] );
		$this->assertMatchesRegularExpression( '/-type">\s*Type of inquiry\s*</', $this->form() );
	}

	public function test_a_site_with_no_such_questions_has_the_plain_form(): void {
		update_option( Profiles\OPTION, [ 'pottery' ] );
		$form = $this->form();

		$this->assertStringNotContainsString( 'data-for-type', $form );
		$this->assertStringNotContainsString( 'data-not-for-type', $form );
		$this->assertStringNotContainsString( 'data-ranges', $form );
	}

	/** Deleting the type is how somebody says they don't do those. */
	public function test_deleting_the_type_takes_its_questions_with_it(): void {
		wp_delete_term( get_term_by( 'slug', 'website', 'pkit_product_type' )->term_id, 'pkit_product_type' );

		$this->assertSame( [], Questions\sets() );
		$this->assertStringNotContainsString( 'Which pages', $this->form() );
		$this->assertStringNotContainsString( 'budgets[website]', $this->screen() );
	}

	public function test_a_website_is_not_asked_about_its_medium(): void {
		\ProducerKit\ProducerProfiles\Taxonomies\register();
		wp_insert_term( 'Ink', 'pkit_material' );

		$found = false;
		$tags  = new WP_HTML_Tag_Processor( $this->form() );
		while ( $tags->next_tag( 'p' ) ) {
			$found = $found || 'website' === $tags->get_attribute( 'data-not-for-type' );
		}
		unregister_taxonomy( 'pkit_material' );
		$this->assertTrue( $found );
	}

	/* ── Trades ───────────────────────────────────────────────── */

	/** A question for a type no trade gives would never be asked. */
	public function test_every_trade_asks_about_types_it_has(): void {
		$asked = 0;
		foreach ( Profiles\get_slugs() as $slug ) {
			$profile = Profiles\get( $slug );
			$types   = array_map( 'sanitize_title', $profile['terms']['pkit_product_type'] ?? [] );

			foreach ( $profile['asks_about'] as $type => $set ) {
				++$asked;
				$this->assertContains( $type, $types, "{$slug} asks about {$type}." );
				$this->assertNotEmpty( $set['questions'] );
				foreach ( $set['questions'] as $key => $question ) {
					$this->assertMatchesRegularExpression( '/^[a-z_]+$/', $key );
					$this->assertContains( $question['kind'], Questions\KINDS );
					$this->assertSame( in_array( $question['kind'], [ 'one', 'any' ], true ), isset( $question['options'] ) );
				}
			}
		}
		$this->assertGreaterThan( 0, $asked );
	}

	public function test_two_trades_ask_both_their_questions(): void {
		update_option( Profiles\OPTION, [ 'pottery', 'visual-arts' ] );

		$this->assertSame( [ 'website' ], array_keys( Questions\sets() ) );
	}

	/** Another plugin's set may leave things out. */
	public function test_a_set_from_elsewhere_gets_what_it_left_out(): void {
		add_filter(
			'pkit_commission_questions',
			static fn ( array $sets ): array => [
				'poster' => [
					'questions' => [
						'hang' => [ 'label' => 'Where will it hang?' ],
						'odd'  => 'nope',
					],
				],
				'zzz'    => [ 'questions' => [ 'x' => [ 'label' => 'X' ] ] ],
				'other'  => 'nope',
			] + $sets
		);

		$sets = Questions\sets();
		$this->assertSame( [ 'poster', 'website' ], array_keys( $sets ) );
		$this->assertSame( 'text', $sets['poster']['questions']['hang']['kind'] );
		$this->assertSame( [ 'hang' ], array_keys( $sets['poster']['questions'] ) );
		$this->assertStringContainsString( 'Where will it hang?', $this->form() );
		$this->assertSame( Budgets\ranges(), Budgets\ranges( 'poster' ) );
	}

	/* ── Budgets ──────────────────────────────────────────────── */

	public function test_the_usual_budgets_are_the_ones_it_always_had(): void {
		$this->assertSame(
			[
				'under-50'      => 'Under $50',
				'50-100'        => '$50 – $100',
				'100-200'       => '$100 – $200',
				'200-500'       => '$200 – $500',
				'500-plus'      => '$500+',
				'no-preference' => 'No preference',
			],
			Budgets\ranges()
		);
	}

	public function test_a_website_is_offered_more(): void {
		$ranges = Budgets\ranges( 'website' );

		$this->assertSame( 'Under $500', reset( $ranges ) );
		$this->assertSame( '$5,000+', $ranges['5000-plus'] );
		$this->assertSame( Budgets\ranges(), Budgets\ranges( 'poster' ) );
	}

	/** @dataProvider typed */
	public function test_the_maker_sets_their_own( array $typed, array $amounts ): void {
		Budgets\save( [ 'website' => $typed ] );

		$this->assertSame( $amounts, Budgets\amounts( 'website' ) );
		$this->assertSame( [ 50, 100, 200, 500 ], Budgets\amounts() );
	}

	public static function typed(): array {
		$usual = [ 500, 1000, 2500, 5000 ];

		return [
			'in order'        => [ [ '800', '1500', '' ], [ 800, 1500 ] ],
			'out of order'    => [ [ '1500', '', '800', '800' ], [ 800, 1500 ] ],
			'one'             => [ [ '1000' ], [ 1000 ] ],
			'with cents'      => [ [ '99.50', '200' ], [ 100, 200 ] ],
			'a minus'         => [ [ '-800', '0', '900' ], [ 900 ] ],
			'words'           => [ [ 'lots' ], $usual ],
			'nothing'         => [ [ '', '' ], $usual ],
			'too much'        => [ [ '900', '99999999999' ], [ 900 ] ],
			'more than fit'   => [ [ '1', '2', '3', '4', '5', '6', '7', '8' ], [ 1, 2, 3, 4, 5, 6 ] ],
			'lists in a list' => [ [ [ '5' ], '700' ], [ 700 ] ],
		];
	}

	public function test_going_back_to_the_usual_ones_leaves_nothing_behind(): void {
		Budgets\save(
			[
				Budgets\USUAL => [ '20', '40' ],
				'website'     => [ '900' ],
			]
		);
		$this->assertSame( [ 20, 40 ], Budgets\amounts() );

		Budgets\save(
			[
				Budgets\USUAL => [ '50', '100', '200', '500' ],
				'website'     => [],
			]
		);
		$this->assertFalse( get_option( Budgets\OPTION ) );
	}

	public function test_a_type_without_its_own_amounts_is_not_saved(): void {
		Budgets\save(
			[
				'poster'      => [ '5' ],
				'nonsense'    => [ '5' ],
				Budgets\USUAL => 'nope',
			]
		);

		$this->assertFalse( get_option( Budgets\OPTION ) );
	}

	/** Ranges change. What somebody chose does not. */
	public function test_an_old_choice_still_reads_in_words(): void {
		$made = $this->ask( [ 'budget_range' => '1000-2500' ] );
		Budgets\save( [ 'website' => [ '300', '600' ] ] );

		$this->assertSame( '$1,000 – $2,500', Budgets\label( Store\to_public( Store\get( $made['id'] ) )['budget_range'] ) );
		$this->assertStringContainsString( '$1,000 – $2,500', $this->screen() );
	}

	/** From a page a cache kept since before the ranges changed. */
	public function test_a_choice_from_an_old_page_is_kept(): void {
		Budgets\save( [ 'website' => [ '300', '600' ] ] );

		$this->assertSame( '2500-5000', $this->ask( [ 'budget_range' => '2500-5000' ] )['budget_range'] );
	}

	/** @dataProvider not_budgets */
	public function test_what_is_not_a_budget_is_dropped( string $sent ): void {
		$this->assertSame( '', Budgets\label( $sent ) );
		$this->assertSame( '', $this->ask( [ 'budget_range' => $sent ] )['budget_range'] );
	}

	public static function not_budgets(): array {
		return array_map( static fn ( string $sent ): array => [ $sent ], [ 'a-squillion', 'under', '100', '200-100', '100-100', 'under-0', '50-100-200', 'under-9999999999', '-plus' ] );
	}

	public function test_a_site_can_still_word_its_own(): void {
		add_filter(
			'pkit_commission_budget_ranges',
			static fn ( array $ranges, string $type ): array => 'website' === $type ? [ 'day-rate' => 'By the day' ] : $ranges,
			10,
			2
		);

		$this->assertSame( [ 'day-rate' => 'By the day' ], Budgets\ranges( 'website' ) );
		$made = $this->ask( [ 'budget_range' => 'day-rate' ] );
		$this->assertSame( 'day-rate', $made['budget_range'] );
		$this->assertStringContainsString( 'By the day', $this->screen() );
	}

	public function test_the_form_carries_both_sets_of_ranges(): void {
		$tags = new WP_HTML_Tag_Processor( $this->form() );
		while ( $tags->next_tag( 'select' ) && 'budget_range' !== $tags->get_attribute( 'name' ) ) {
			continue;
		}
		$ranges = json_decode( (string) $tags->get_attribute( 'data-ranges' ), true );

		$this->assertSame( [ '', 'website' ], array_keys( $ranges ) );
		$this->assertSame( [ 'under-50', 'Under $50' ], $ranges[''][0] );
		$this->assertSame( [ 'under-500', 'Under $500' ], $ranges['website'][0] );
	}

	/* ── Setting them ─────────────────────────────────────────── */

	public function test_the_screen_has_a_row_for_each(): void {
		$screen = $this->screen();

		$this->assertSame( Budgets\MOST, substr_count( $screen, 'name="budgets[usual][]"' ) );
		$this->assertSame( Budgets\MOST, substr_count( $screen, 'name="budgets[website][]"' ) );
		$this->assertStringContainsString( 'value="2500"', $screen );
	}

	private function submit_budgets(): void {
		$_POST['budgets']     = [ 'website' => [ '700', '1400' ] ];
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'pkit_save_budgets' );
		add_filter(
			'wp_redirect',
			static function ( $to ): void {
				throw new RuntimeException( esc_html( (string) $to ) );
			}
		);
		do_action( 'admin_post_pkit_save_budgets' );
	}

	public function test_an_editor_can_save_them(): void {
		try {
			$this->submit_budgets();
			$this->fail( 'It should go back to the screen.' );
		} catch ( RuntimeException $to ) {
			$this->assertStringContainsString( 'page=producerkit-commissions', $to->getMessage() );
		}

		$this->assertSame( [ 700, 1400 ], Budgets\amounts( 'website' ) );
	}

	public function test_another_site_cannot_do_it_for_them(): void {
		$_POST['budgets'] = [ 'website' => [ '700' ] ];

		$this->expectException( WPDieException::class );
		try {
			do_action( 'admin_post_pkit_save_budgets' );
		} finally {
			$this->assertFalse( get_option( Budgets\OPTION ) );
		}
	}

	public function test_an_author_cannot(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

		try {
			$this->submit_budgets();
			$this->fail( 'It should refuse.' );
		} catch ( WPDieException $refused ) {
			$this->assertFalse( get_option( Budgets\OPTION ) );
		}
	}
}
