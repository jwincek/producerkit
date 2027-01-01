<?php
/**
 * The button that goes to the request form, and isn't there when the form
 * isn't.
 */

declare(strict_types=1);

use ProducerKit\Core\ProductGrid;
use ProducerKit\Core\RequestLink;
use ProducerKit\DefaultPages;
use ProducerKit\ProducerProfiles\Profiles;

final class RequestLinkTest extends WP_UnitTestCase {

	private const FORM = '<!-- wp:producerkit/commission-form /-->';

	public function set_up(): void {
		parent::set_up();
		update_option( Profiles\OPTION, [ 'visual-arts' ] );
	}

	public function tear_down(): void {
		delete_option( Profiles\OPTION );
		parent::tear_down();
	}

	private function page( array $with = [] ): int {
		return self::factory()->post->create(
			$with + [
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => self::FORM,
			]
		);
	}

	private function shown(): string {
		return do_blocks( RequestLink\button_markup() );
	}

	private function switch_off(): void {
		add_filter( 'pkit_active_modules', static fn ( array $on ): array => array_values( array_diff( $on, [ 'commissions' ] ) ), 99 );
	}

	public function test_it_goes_to_the_form(): void {
		$page = $this->page();

		$link = new WP_HTML_Tag_Processor( $this->shown() );
		$this->assertTrue( $link->next_tag( 'a' ) );
		$this->assertSame( get_permalink( $page ), $link->get_attribute( 'href' ) );
		$this->assertStringContainsString( '>Start a project</a>', $this->shown() );
	}

	/**
	 * Not an empty row either, which would still take up space.
	 *
	 * @dataProvider out_of_reach
	 */
	public function test_there_is_no_button_when_nobody_can_reach_the_form( ?array $page ): void {
		if ( null !== $page ) {
			$this->page( $page );
		}

		$this->assertSame( '', trim( $this->shown() ) );

		// The owner sees what a visitor would. Somebody signed in can find pages
		// that a visitor can't.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( '', trim( $this->shown() ) );
	}

	public static function out_of_reach(): array {
		return [
			'no page at all'         => [ null ],
			'still a draft'          => [ [ 'post_status' => 'draft' ] ],
			'private'                => [ [ 'post_status' => 'private' ] ],
			'in the trash'           => [ [ 'post_status' => 'trash' ] ],
			'behind a password'      => [ [ 'post_password' => 'secret' ] ],
			'a post, not a page'     => [ [ 'post_type' => 'post' ] ],
			'only mentions the form' => [ [ 'post_content' => '<!-- wp:paragraph --><p>Add producerkit/commission-form here.</p><!-- /wp:paragraph -->' ] ],
		];
	}

	public function test_it_goes_when_the_form_is_taken_down(): void {
		$page = $this->page();
		$this->assertNotSame( '', $this->shown() );

		wp_update_post(
			[
				'ID'          => $page,
				'post_status' => 'draft',
			]
		);

		$this->assertSame( '', trim( $this->shown() ) );
	}

	public function test_it_goes_with_the_module(): void {
		$this->page();
		$markup = RequestLink\button_markup();
		$this->switch_off();

		$this->assertSame( '', trim( do_blocks( $markup ) ) );
	}

	/**
	 * A button that loads the page it is on looks broken.
	 */
	public function test_it_is_not_shown_beside_the_form_itself(): void {
		$page = $this->page();
		$this->go_to( get_permalink( $page ) );

		$this->assertSame( '', trim( $this->shown() ) );
	}

	public function test_our_page_comes_before_an_older_one(): void {
		$old  = $this->page();
		$ours = $this->page( [ 'meta_input' => [ DefaultPages\PAGE_META => 'requests' ] ] );

		$this->assertSame( $ours, RequestLink\page()->ID );

		// Unless the form has been taken off it.
		wp_update_post(
			[
				'ID'           => $ours,
				'post_content' => 'Call us.',
			]
		);
		$this->assertSame( $old, RequestLink\page()->ID );
	}

	public function test_other_buttons_are_left_alone(): void {
		$dead = '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Theirs</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$this->assertStringContainsString( 'Theirs', do_blocks( $dead ) );

		// In the same row as ours, theirs stays and the row with it.
		$both = str_replace( '<!-- /wp:buttons -->', '', $dead );
		$ours = parse_blocks( RequestLink\button_markup() )[0]['innerBlocks'][0];
		$both = str_replace( '</div><!-- /wp:button --></div>', '</div><!-- /wp:button -->' . serialize_block( $ours ) . '</div><!-- /wp:buttons -->', $both );

		$html = do_blocks( $both );
		$this->assertStringContainsString( 'Theirs', $html );
		$this->assertStringNotContainsString( 'Start a project', $html );
	}

	/* ── On the page, and for other pages ─────────────────────── */

	public function test_a_new_portfolio_page_ends_with_it(): void {
		$blocks = array_values( array_filter( parse_blocks( DefaultPages\catalog_content() ), static fn ( array $b ): bool => null !== $b['blockName'] ) );

		$this->assertSame( [ 'core/query', 'core/buttons' ], array_column( $blocks, 'blockName' ) );
		$this->assertTrue( RequestLink\is_ours( $blocks[1]['innerBlocks'][0] ) );

		$this->switch_off();
		$this->assertSame( ProductGrid\page_markup(), DefaultPages\catalog_content() );
	}

	public function test_it_says_what_the_trade_says(): void {
		update_option( Profiles\OPTION, [ 'beekeeping' ] );

		$this->assertStringContainsString( '>Ask about bulk orders</a>', RequestLink\button_markup() );
	}

	/**
	 * Words from a filter, going into HTML and into a comment made of JSON.
	 */
	public function test_awkward_words_are_still_words(): void {
		add_filter( 'pkit_commission_names', static fn ( array $names ): array => [ 'action' => 'Cups & <b>"saucers"</b> -->' ] + $names, 99 );
		$this->page();

		$html = $this->shown();
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertSame( 'Cups & <b>"saucers"</b> -->', trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ) ) );
	}

	public function test_there_is_a_pattern_for_a_page_that_already_exists(): void {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( RequestLink\PATTERN );

		$this->assertSame( [ 'producerkit' ], $pattern['categories'] );
		$this->assertStringContainsString( RequestLink\SOURCE, $pattern['content'] );
	}

	/**
	 * It shows in the editor and not on the site until the form is published,
	 * so the checklist says which page it is waiting for.
	 */
	public function test_the_checklist_explains_the_missing_button(): void {
		$this->assertStringNotContainsString( 'Start a project', DefaultPages\definitions()['requests']['about'] );

		$page = DefaultPages\create( [ 'catalog' ] )['created'][0]['id'];
		$this->assertStringContainsString( '“Start a project” button', DefaultPages\definitions()['requests']['about'] );

		wp_update_post(
			[
				'ID'           => $page,
				'post_content' => ProductGrid\page_markup(),
			]
		);
		$this->assertStringNotContainsString( 'Start a project', DefaultPages\definitions()['requests']['about'] );
	}
}
