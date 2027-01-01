<?php
/**
 * The site's style: one choice, and everything of ours follows it.
 */

declare(strict_types=1);

use ProducerKit\Styles;

final class StylesTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
	}

	public function tear_down(): void {
		$_POST = [];
		unset( $_REQUEST['_wpnonce'], $_GET['pkit_style'] );
		delete_option( Styles\OPTION );
		$this->register();

		parent::tear_down();
	}

	private function file( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
		return Styles\without_comments( (string) file_get_contents( dirname( __DIR__, 2 ) . "/assets/css/{$path}" ) );
	}

	/** @return array<string, string> Setting => value. */
	private function settings_in( string $css ): array {
		preg_match_all( '/(--pkit-[a-z-]+):\s*([^;]+);/', $css, $found );

		return array_combine( $found[1], $found[2] );
	}

	/** What is printed after the shared stylesheet, as the next request would have it. */
	private function register(): string {
		wp_deregister_style( 'pkit-shared' );
		wp_deregister_style( 'pkit-single' );
		\ProducerKit\register_shared_styles();

		return implode( '', wp_styles()->registered['pkit-shared']->extra['after'] ?? [] );
	}

	private function submit( string $style ): string {
		$_POST                = [ 'pkit_style' => $style ];
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'pkit_save_style' );

		$sent_to = '';
		$stop    = static function ( string $location ) use ( &$sent_to ): void {
			$sent_to = $location;
			throw new RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $stop );

		try {
			Styles\handle_save();
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $stop );
		}

		return $sent_to;
	}

	private function section(): string {
		ob_start();
		Styles\render_section();

		return (string) ob_get_clean();
	}

	/* ── The files ─────────────────────────────────────── */

	public function test_every_style_has_a_file_and_every_file_a_style(): void {
		$files = array_map( static fn ( string $path ): string => basename( $path, '.css' ), glob( dirname( __DIR__, 2 ) . '/assets/css/styles/*.css' ) );

		$this->assertEqualsCanonicalizing( [ Styles\STANDARD, ...$files ], array_keys( Styles\all() ) );
	}

	/**
	 * Only settings, so a style cannot restyle one block and miss the next.
	 * And never a color, because those are the theme's.
	 */
	public function test_a_style_only_changes_settings_that_exist(): void {
		$standard = $this->settings_in( $this->file( 'shared.css' ) );
		$this->assertGreaterThan( 20, count( $standard ) );

		foreach ( array_diff( array_keys( Styles\all() ), [ Styles\STANDARD ] ) as $style ) {
			$css = $this->file( "styles/{$style}.css" );
			$this->assertMatchesRegularExpression( '/^:root\s*\{[^{}]*\}$/', $css, $style );

			$changed = $this->settings_in( $css );
			$this->assertSame( [], array_diff_key( $changed, $standard ), "{$style} sets something no block reads." );
			$this->assertSame( [], array_intersect_assoc( $changed, $standard ), "{$style} repeats the standard look." );
			$this->assertSame( [], preg_grep( '/(line|background|text|mark|halo|hover)$/', array_keys( $changed ) ), "{$style} sets a color." );
			unset( $changed['--pkit-badge-ink'] ); // The test below has this one.
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3}|\brgb|\bhsl|color|gradient/i', implode( ' ', $changed ), $style );
		}
	}

	/**
	 * A badge's text color is chosen for its own background. Take one away and
	 * leave the other, and "Sold out" is dark red on a dark page.
	 */
	public function test_a_style_changes_all_of_a_badge_or_none_of_it(): void {
		$plain = [
			'--pkit-badge-fill' => 'none',
			'--pkit-badge-ink'  => 'currentcolor',
			'--pkit-badge-dot'  => '""',
		];

		foreach ( array_diff( array_keys( Styles\all() ), [ Styles\STANDARD ] ) as $style ) {
			$changed = array_intersect_key( $this->settings_in( $this->file( "styles/{$style}.css" ) ), $plain );
			$this->assertContains( $changed, [ [], $plain ], $style );
		}

		$this->assertSame( array_values( $plain ), array_values( array_intersect_key( $this->settings_in( Styles\css( 'gallery' ) ), $plain ) ) );
	}

	/** Every badge that is filled in gives up its color with the fill, and has a dot to take its place. */
	public function test_every_badge_can_be_a_dot_and_words(): void {
		$badges = [];

		foreach ( [ ...glob( dirname( __DIR__, 2 ) . '/blocks/*/style.css' ), ...glob( dirname( __DIR__, 2 ) . '/assets/css/*.css' ) ] as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
			preg_match_all( '/([^{}]+)\{([^{}]*)\}/', Styles\without_comments( (string) file_get_contents( $path ) ), $rules, PREG_SET_ORDER );

			foreach ( $rules as [ , $selector, $rule ] ) {
				// A notice across the page is not a badge.
				if ( ':root' === trim( $selector ) || str_contains( $selector, '__alert' ) || ! preg_match( '/background: [^;]*-(?:background|text)\b/', $rule ) ) {
					continue;
				}

				$this->assertMatchesRegularExpression( '/background: var\(--pkit-badge-fill, /', $rule, $selector );
				$this->assertMatchesRegularExpression( '/[^-]color: var\(--pkit-badge-ink, /', $rule, $selector );
				$this->assertMatchesRegularExpression( '/--_pkit-mark: var\(--pkit-[a-z]+-mark\);/', $rule, $selector );
				$badges[] = preg_replace( '/--[a-z_]+$/', '', trim( $selector ) );
			}
		}

		$this->assertGreaterThan( 10, count( $badges ) );
		$this->assertSame( 1, preg_match( '/:is\(([^)]*)\)::before\s*\{\s*content: var\(--pkit-badge-dot, none\)/', $this->file( 'shared.css' ), $dotted ) );
		$this->assertSame( [], array_diff( $badges, explode( ', ', $dotted[1] ) ) );
	}

	/**
	 * Without its box, a card's words start at its edge. That's wrong once an
	 * owner gives it a background, so those blocks get the box back.
	 */
	public function test_a_block_with_a_background_of_its_own_has_its_box(): void {
		$this->assertSame( 1, preg_match( '/:is\(([^)]*)\):is\(\.has-background, \[style\*="border"\]\)\s*\{\s*--pkit-box: 1;/', $this->file( 'shared.css' ), $boxed ) );
		$boxed = explode( ', ', $boxed[1] );
		$drawn = 0;

		foreach ( glob( dirname( __DIR__, 2 ) . '/blocks/*/style.css' ) as $path ) {
			$type = WP_Block_Type_Registry::get_instance()->get_registered( 'producerkit/' . basename( dirname( $path ) ) );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
			if ( empty( $type->supports['color']['background'] ) || ! str_contains( (string) file_get_contents( $path ), '--pkit-box' ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
			$this->assertSame( 1, preg_match( "/'class'\s*=>\s*'(pkit-[a-z-]+)/", (string) file_get_contents( dirname( $path ) . '/render.php' ), $outer ), $path );
			$this->assertContains( ".{$outer[1]}", $boxed );
			++$drawn;
		}

		$this->assertSame( count( $boxed ), $drawn );
	}

	/**
	 * `initial` means "whatever each block was drawn with", so a rule has to
	 * say what that is. Without it, the standard look loses its capitals.
	 */
	public function test_a_setting_left_open_always_has_something_to_fall_back_on(): void {
		$open = array_keys( $this->settings_in( $this->file( 'shared.css' ) ), 'initial', true );
		$this->assertContains( '--pkit-label-case', $open );

		foreach ( [ ...glob( dirname( __DIR__, 2 ) . '/blocks/*/*.css' ), ...glob( dirname( __DIR__, 2 ) . '/assets/css/*.css' ) ] as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
			preg_match_all( '/var\(\s*(--pkit-[a-z-]+)\s*([,)])/', Styles\without_comments( (string) file_get_contents( $path ) ), $uses, PREG_SET_ORDER );

			foreach ( $uses as [ , $setting, $next ] ) {
				$this->assertSame( in_array( $setting, $open, true ) ? ',' : ')', $next, basename( dirname( $path ) ) . '/' . basename( $path ) . " uses {$setting}" );
			}
		}
	}

	/* ── In use ────────────────────────────────────────── */

	public function test_a_new_site_has_the_standard_look(): void {
		$this->assertSame( Styles\STANDARD, Styles\current() );
		$this->assertSame( '', $this->register() );
	}

	public function test_the_chosen_style_is_printed_after_the_settings_it_changes(): void {
		foreach ( [ 'professional', 'gallery' ] as $style ) {
			update_option( Styles\OPTION, $style );
			$added = $this->register();

			$this->assertSame( $this->file( "styles/{$style}.css" ), $added );
			$this->assertStringNotContainsString( '/*', $added );
		}

		// Everything asks for this one by name, a product's page included.
		$this->assertContains( 'pkit-shared', wp_styles()->registered['pkit-single']->deps );
	}

	public function test_a_style_that_no_longer_exists_counts_as_none(): void {
		foreach ( [ 'victorian', '', '../shared', [ 'professional' ], null ] as $stored ) {
			update_option( Styles\OPTION, $stored );

			$this->assertSame( Styles\STANDARD, Styles\current(), (string) wp_json_encode( $stored ) );
			$this->assertSame( '', $this->register() );
		}

		// The name becomes part of a path.
		$this->assertSame( '', Styles\css( '../shared' ) );
	}

	/** A quote or a booking opens on a page with no block on it to bring the styles along. */
	public function test_a_customers_own_page_has_the_styles(): void {
		wp_dequeue_style( 'pkit-single' );
		add_action(
			'get_header',
			static function (): void {
				throw new RuntimeException( 'header' );
			}
		);

		try {
			\ProducerKit\Core\TokenPage\print_page( 'A page', '<p>Something</p>' );
			$this->fail( 'The page never asked for its header.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'header', $e->getMessage() );
		}

		// Asked for before the header is printed, which is the last chance.
		$this->assertTrue( wp_style_is( 'pkit-single' ) );
		wp_dequeue_style( 'pkit-single' );

		// A page cache that keeps it goes on showing a quote as unanswered.
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE );
	}

	/* ── Choosing ──────────────────────────────────────── */

	public function test_the_choice_is_saved(): void {
		$sent_to = $this->submit( 'professional' );

		$this->assertSame( 'professional', Styles\current() );
		$this->assertStringContainsString( 'page=producerkit&pkit_style=saved#' . Styles\ANCHOR, $sent_to );
		$this->assertStringContainsString( 'id="' . Styles\ANCHOR . '"', $this->section() );

		// Going back leaves nothing behind.
		$this->submit( Styles\STANDARD );
		$this->assertFalse( get_option( Styles\OPTION ) );
	}

	public function test_a_made_up_style_changes_nothing(): void {
		$this->submit( 'professional' );

		foreach ( [ 'victorian', '../shared', '' ] as $style ) {
			$this->submit( $style );
			$this->assertSame( 'professional', get_option( Styles\OPTION ) );
		}
	}

	public function test_only_an_administrator_can_choose(): void {
		$_GET['pkit_style'] = 'saved';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( '', $this->section() );

		$this->expectException( \WPDieException::class );
		$this->submit( 'professional' );
	}

	public function test_a_request_from_elsewhere_is_refused(): void {
		$_POST                = [ 'pkit_style' => 'professional' ];
		$_REQUEST['_wpnonce'] = 'not-the-nonce';

		$this->expectException( \WPDieException::class );
		Styles\handle_save();
	}

	/* ── The previews ──────────────────────────────────── */

	public function test_the_section_shows_which_is_in_use(): void {
		$this->assertMatchesRegularExpression( '/value="standard"[^>]*checked/', $this->section() );

		update_option( Styles\OPTION, 'professional' );
		$section = $this->section();
		$this->assertMatchesRegularExpression( '/value="professional"[^>]*checked/', $section );
		$this->assertSame( 1, substr_count( $section, "checked='checked'" ) );
		$this->assertStringNotContainsString( 'Style saved', $section );
	}

	/**
	 * Each preview has to hold every setting. One that leaned on the page
	 * would show the style in use twice, and the other never.
	 */
	public function test_each_preview_is_drawn_in_its_own_style(): void {
		update_option( Styles\OPTION, 'professional' );
		$this->register();
		Styles\enqueue_preview( 'toplevel_page_producerkit' );
		$css = implode( '', wp_styles()->registered['producerkit-event-card-style']->extra['after'] ?? [] );

		$standard = $this->settings_in( $this->file( 'shared.css' ) );

		foreach ( array_keys( Styles\all() ) as $style ) {
			$this->assertSame( 1, preg_match( '/\.pkit-style-preview--' . $style . '\s*\{([^}]*)\}/', $css, $found ), $style );

			$expected = Styles\STANDARD === $style ? [] : $this->settings_in( $this->file( "styles/{$style}.css" ) );
			$this->assertEquals( array_merge( $standard, $expected ), $this->settings_in( $found[1] ), $style );
			$this->assertStringContainsString( "pkit-style-preview--{$style}\"", $this->section() );
		}

		unset( wp_styles()->registered['producerkit-event-card-style']->extra['after'] );
	}

	/** The preview is only worth having while it is made of the real thing. */
	public function test_the_preview_uses_classes_the_blocks_have(): void {
		preg_match_all( '/class="([^"]*pkit-(?:product|event)-card[^"]*)"/', $this->section(), $found );
		$classes = array_unique( explode( ' ', implode( ' ', $found[1] ) ) );
		$this->assertGreaterThan( 8, count( $classes ) );

		$blocks = '';
		foreach ( [ 'blocks/product-card/render.php', 'modules/event-manager/includes/render-helpers.php' ] as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
			$blocks .= file_get_contents( dirname( __DIR__, 2 ) . "/{$path}" );
		}

		foreach ( $classes as $class ) {
			$this->assertStringContainsString( $class, $blocks );
		}
	}

	public function test_other_screens_do_not_load_the_previews(): void {
		wp_dequeue_style( 'producerkit-event-card-style' );
		Styles\enqueue_preview( 'edit.php' );

		$this->assertFalse( wp_style_is( 'producerkit-event-card-style' ) );
	}
}
