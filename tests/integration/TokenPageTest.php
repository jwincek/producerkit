<?php
/**
 * The pages a customer opens from a link: a quote, a pre-order, a booking.
 */

declare(strict_types=1);

use ProducerKit\Core\TokenPage;

final class TokenPageTest extends WP_UnitTestCase {

	private string $theme = '';

	public function set_up(): void {
		parent::set_up();

		$this->theme = get_stylesheet();

		// Printing the real head marks every style as done for the tests after
		// this one. What goes between the head and the foot is what matters here.
		remove_all_actions( 'wp_head' );
		remove_all_actions( 'wp_body_open' );
		remove_all_actions( 'wp_footer' );
	}

	public function tear_down(): void {
		switch_theme( $this->theme );
		parent::tear_down();
	}

	private function part( string $slug, string $text, string $theme = 'block-theme' ): void {
		$id = self::factory()->post->create(
			[
				'post_type'    => 'wp_template_part',
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->',
			]
		);

		wp_set_post_terms( $id, [ $theme ], 'wp_theme' );
		wp_set_post_terms( $id, [ $slug ], 'wp_template_part_area' );
	}

	/** @return array{0: bool, 1: string} Whether it was printed, and what. */
	private function print( string $body = '<p>Something</p>' ): array {
		ob_start();
		$printed = TokenPage\print_in_block_theme( 'Your <quote>', $body );

		return [ $printed, (string) ob_get_clean() ];
	}

	/** WordPress has its own for a theme without them, and it says "proudly powered by". */
	public function test_a_block_theme_brings_its_own_header_and_footer(): void {
		switch_theme( 'block-theme' );
		$this->part( 'header', 'Our own header' );
		$this->part( 'footer', 'Our own footer' );

		[ $printed, $html ] = $this->print();

		$this->assertTrue( $printed );
		$this->assertMatchesRegularExpression(
			'#<header[^>]*>.*Our own header.*</header>.*<main id="pkit-main".*Your &lt;quote&gt;</h1>.*<p>Something</p>.*</main>.*<footer[^>]*>.*Our own footer.*</footer>#s',
			$html
		);
		$this->assertStringNotContainsString( 'powered by', $html );
		$this->assertStringContainsString( 'name="viewport"', $html );
		$this->assertSame( 1, substr_count( $html, '<title>' ) );

		// Past a menu that can be long, for anyone using the keyboard.
		$this->assertStringContainsString( 'href="#pkit-main"', $html );
	}

	/** Part of the page is what a stranger typed into a form. */
	public function test_nothing_a_customer_typed_is_run(): void {
		switch_theme( 'block-theme' );
		$this->part( 'header', 'Header' );
		$this->part( 'footer', 'Footer' );
		add_shortcode( 'pkit_test_secret', static fn (): string => 'LEAKED' );

		[ , $html ] = $this->print( '<p>[pkit_test_secret]</p><!-- wp:site-title /-->' );
		remove_shortcode( 'pkit_test_secret' );

		$this->assertStringContainsString( '[pkit_test_secret]', $html );
		$this->assertStringNotContainsString( 'LEAKED', $html );
		$this->assertStringNotContainsString( 'wp-block-site-title', $html );
	}

	/** Half a theme would be worse than the plain page. */
	public function test_a_theme_without_both_parts_gets_the_plain_page(): void {
		$this->assertSame( [ false, '' ], $this->print() );

		switch_theme( 'block-theme' );
		$this->part( 'header', 'Our own header' );
		$this->assertSame( [ false, '' ], $this->print() );
	}

	/** Saved from a time when the site had another theme, or by another plugin. */
	public function test_a_classic_theme_keeps_its_own_header(): void {
		$this->part( 'header', 'Stray', get_stylesheet() );
		$this->part( 'footer', 'Stray', get_stylesheet() );

		$this->assertSame( [ false, '' ], $this->print() );
	}

	/** get_header() would print WordPress's own header above the theme's. */
	public function test_a_block_theme_is_never_asked_for_a_header_file(): void {
		switch_theme( 'block-theme' );
		$this->part( 'header', 'Our own header' );
		$this->part( 'footer', 'Our own footer' );

		foreach ( [ 'get_header', 'wp_footer' ] as $reached ) {
			add_action(
				$reached,
				static function () use ( $reached ): void {
					throw new RuntimeException( esc_html( $reached ) );
				}
			);
		}

		ob_start();

		try {
			TokenPage\print_page( 'Your quote', '<p>Something</p>' );
			$this->fail( 'The page never got to its end.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'wp_footer', $e->getMessage() );
		} finally {
			ob_end_clean();
			wp_dequeue_style( 'pkit-single' );
		}
	}

	public function test_the_browser_tab_names_the_page(): void {
		add_action(
			'get_header',
			static function (): void {
				throw new RuntimeException( esc_html( wp_get_document_title() ) );
			}
		);

		try {
			TokenPage\print_page( 'Your quote', '<p>Something</p>' );
			$this->fail( 'The page never asked for its header.' );
		} catch ( RuntimeException $e ) {
			$this->assertStringStartsWith( 'Your quote ', $e->getMessage() );
			$this->assertStringEndsWith( get_bloginfo( 'name' ), $e->getMessage() );
		} finally {
			wp_dequeue_style( 'pkit-single' );
		}
	}
}
