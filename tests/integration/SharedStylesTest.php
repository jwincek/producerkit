<?php
/**
 * The blocks take their colors from the theme.
 *
 * They used to carry their own: near-black text and white cards. On a dark
 * theme most of the availability board and every heading above a list of
 * events disappeared, and nothing failed, because nothing looked.
 *
 * `npm run lint:css` keeps fixed colors out of the block stylesheets. These
 * cover what a linter cannot see: that the shared settings are really loaded
 * with each block, and that what is written with them can be read.
 */

declare(strict_types=1);

final class SharedStylesTest extends WP_UnitTestCase {

	private function root(): string {
		return dirname( __DIR__, 2 );
	}

	private function read( string $path ): string {
		$css = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a file of the plugin's own.

		return (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	}

	/**
	 * Every stylesheet, by its path in the plugin.
	 *
	 * @return array<string, string>
	 */
	private function all_sheets(): array {
		$sheets = [];
		foreach ( [ ...glob( $this->root() . '/blocks/*/*.css' ), ...glob( $this->root() . '/assets/css/*.css' ) ] as $path ) {
			$sheets[ substr( $path, strlen( $this->root() ) + 1 ) ] = $this->read( $path );
		}

		return $sheets;
	}

	/**
	 * Those that use the settings. WordPress's own screens have no theme.
	 *
	 * @return array<string, string>
	 */
	private function sheets(): array {
		return array_filter( $this->all_sheets(), static fn ( string $path ): bool => ! str_starts_with( $path, 'assets/css/admin-' ), ARRAY_FILTER_USE_KEY );
	}

	/** @return array<string, string> Setting name => value. */
	private function settings(): array {
		preg_match_all( '/^\s*(--pkit-[a-z-]+):\s*([^;]+);/m', $this->read( $this->root() . '/assets/css/shared.css' ), $found );

		return array_combine( $found[1], $found[2] );
	}

	private function contrast( string $a, string $b ): float {
		$light = array_map(
			static function ( string $hex ): float {
				$parts = array_map(
					static function ( string $pair ): float {
						$v = hexdec( $pair ) / 255;
						return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
					},
					str_split( ltrim( $hex, '#' ), 2 )
				);
				return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
			},
			[ $a, $b ]
		);

		return ( max( $light ) + 0.05 ) / ( min( $light ) + 0.05 );
	}

	/* ── Loaded with every block ─────────────────────────────── */

	public function test_every_block_loads_the_settings_with_its_own_styles(): void {
		$checked = 0;
		foreach ( glob( $this->root() . '/blocks/*/block.json' ) as $json ) {
			$dir = dirname( $json );
			foreach ( [
				'style.css'  => 'style_handles',
				'editor.css' => 'editor_style_handles',
			] as $file => $handles ) {
				if ( ! is_file( "$dir/$file" ) ) {
					continue;
				}

				$type = WP_Block_Type_Registry::get_instance()->get_registered( 'producerkit/' . basename( $dir ) );
				$this->assertContains( 'pkit-shared', $type->$handles, basename( $dir ) . "/$file is loaded without the settings and badges it relies on." );
				++$checked;
			}
		}

		$this->assertGreaterThanOrEqual( 11, $checked );
	}

	/**
	 * A block's own stylesheet keeps the name WordPress gives it, which a theme
	 * may have used to replace it. Listing the shared one first would rename it.
	 */
	public function test_a_blocks_own_stylesheet_keeps_its_name(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'producerkit/event-list' );

		$this->assertSame( [ 'producerkit-event-list-style', 'producerkit-event-card-style', 'pkit-rsvp', 'pkit-shared' ], $type->style_handles );
	}

	/** Asking for one that isn't there is no error. The block just arrives unstyled. */
	public function test_every_stylesheet_a_block_asks_for_by_name_is_there(): void {
		foreach ( glob( $this->root() . '/blocks/*/block.json' ) as $json ) {
			$name = basename( dirname( $json ) );
			$type = WP_Block_Type_Registry::get_instance()->get_registered( "producerkit/$name" );

			foreach ( [ ...$type->style_handles, ...$type->editor_style_handles ] as $handle ) {
				$this->assertTrue( wp_style_is( $handle, 'registered' ), "$name asks for $handle" );
			}
		}
	}

	/**
	 * A rule written in two files has to be changed in both, and a page that
	 * loads both follows whichever came last.
	 */
	public function test_no_rule_is_written_in_two_stylesheets(): void {
		$written = [];
		foreach ( $this->all_sheets() as $file => $css ) {
			foreach ( $this->rules( $css ) as $rule ) {
				$written[ $rule ][ $file ] = $file;
			}
		}
		$this->assertGreaterThan( 200, count( $written ) );

		$twice = array_filter( $written, static fn( array $files ): bool => count( $files ) > 1 );
		$this->assertSame( [], array_map( 'array_values', $twice ) );
	}

	/**
	 * Each selector with what is written for it, one line apiece.
	 *
	 * @return string[]
	 */
	private function rules( string $css, string $at = '' ): array {
		$rules = [];
		preg_match_all( '/([^{}]+)(\{(?:[^{}]|(?2))*\})/', $css, $found, PREG_SET_ORDER );

		foreach ( $found as [ , $head, $body ] ) {
			$head = trim( (string) preg_replace( '/\s+/', ' ', $head ) );
			$body = trim( substr( $body, 1, -1 ) );

			if ( str_starts_with( $head, '@' ) ) {
				$rules = [ ...$rules, ...$this->rules( $body, "$at$head " ) ];
				continue;
			}

			$lines = array_filter( array_map( 'trim', explode( ';', (string) preg_replace( '/\s+/', ' ', $body ) ) ) );
			sort( $lines );
			foreach ( explode( ',', $head ) as $selector ) {
				$rules[] = $at . trim( $selector ) . ' { ' . implode( '; ', $lines ) . ' }';
			}
		}

		return $rules;
	}

	public function test_the_shared_stylesheets_exist_where_they_are_registered(): void {
		foreach ( [ 'pkit-shared', 'pkit-single', 'pkit-rsvp' ] as $handle ) {
			$style = wp_styles()->registered[ $handle ] ?? null;
			$this->assertNotNull( $style, $handle );
			$this->assertFileExists( $style->extra['path'] );
			$this->assertStringEndsWith( '/assets/css/' . basename( $style->extra['path'] ), $style->src );
		}

		$this->assertSame( [ 'pkit-shared' ], wp_styles()->registered['pkit-single']->deps );
		$this->assertSame( [ 'pkit-shared' ], wp_styles()->registered['pkit-rsvp']->deps );
	}

	public function test_only_a_page_with_details_loads_the_detail_styles(): void {
		$product = self::factory()->post->create( [ 'post_type' => 'pkit_product' ] );
		$post    = self::factory()->post->create();

		wp_dequeue_style( 'pkit-single' );
		$this->go_to( get_permalink( $post ) );
		ProducerKit\Core\SingleStyles\enqueue();
		$this->assertFalse( wp_style_is( 'pkit-single' ) );

		$this->go_to( get_permalink( $product ) );
		ProducerKit\Core\SingleStyles\enqueue();
		$this->assertTrue( wp_style_is( 'pkit-single' ) );

		wp_dequeue_style( 'pkit-single' );
	}

	/* ── Spelled right ───────────────────────────────────────── */

	/**
	 * A misspelled setting is not an error to a browser. The line is dropped,
	 * and the block quietly loses a border.
	 *
	 * A picture's own shape is not a setting. It is written on each picture, so
	 * it is looked for where it is written instead.
	 */
	public function test_every_setting_used_is_defined_and_the_other_way_round(): void {
		$used = [];
		foreach ( $this->sheets() as $css ) {
			preg_match_all( '/var\(\s*(--pkit-[a-z-]+)/', $css, $found );
			$used = array_merge( $used, $found[1] );
		}

		$written = [ '--pkit-shape' => 'modules/core/includes/product-grid.php' ];
		foreach ( $written as $name => $file ) {
			$this->assertContains( $name, $used );
			$this->assertStringContainsString( "$name:", (string) file_get_contents( $this->root() . "/$file" ) );
		}

		$used    = array_diff( array_unique( $used ), array_keys( $written ) );
		$defined = array_keys( $this->settings() );
		sort( $used );
		sort( $defined );

		$this->assertSame( $defined, $used );
	}

	/**
	 * Each file is named twice: where to fetch it, and where to read it from when
	 * WordPress prints it into the page. Only one of them is used on any page, so
	 * a slip in the other waits for a site that is set up differently.
	 *
	 * @dataProvider shared_files
	 */
	public function test_a_shared_file_is_the_same_one_fetched_or_printed( string $handle ): void {
		$style = wp_styles()->query( $handle );
		$path  = (string) $style->extra['path'];

		$this->assertFileExists( $path );
		$this->assertStringEndsWith( '/assets/css/' . basename( $path ), (string) $style->src );
	}

	/** @return array<string, array{string}> */
	public static function shared_files(): array {
		return [
			'shared'        => [ 'pkit-shared' ],
			'single'        => [ 'pkit-single' ],
			'rsvp'          => [ 'pkit-rsvp' ],
			'whole picture' => [ 'pkit-whole-picture' ],
		];
	}

	/* ── Readable ────────────────────────────────────────────── */

	public function test_each_status_can_be_read_on_its_own_background(): void {
		$settings = $this->settings();

		foreach ( [ 'good', 'info', 'warn', 'bad', 'neutral' ] as $status ) {
			$this->assertGreaterThanOrEqual(
				4.5,
				$this->contrast( $settings[ "--pkit-$status-text" ], $settings[ "--pkit-$status-background" ] ),
				$status
			);
		}
	}

	/**
	 * Text is the theme's color, or a status pair. The filters on the board
	 * once filled the chosen one with currentcolor, the color of its own label.
	 */
	public function test_text_is_never_given_a_color_of_ours(): void {
		$pair    = 'var\(--pkit-(?:good|info|warn|bad|neutral)-(?:text|background)\)';
		$allowed = "/^(inherit|FieldText|LinkText|CanvasText|ButtonText|HighlightText|$pair|var\(--pkit-badge-ink, $pair\))$/i";

		foreach ( $this->sheets() as $path => $css ) {
			preg_match_all( '/(?<![\w-])color:\s*([^;}]+)/', $css, $found );
			foreach ( $found[1] as $color ) {
				$this->assertMatchesRegularExpression( $allowed, trim( $color ), $path );
			}

			$this->assertDoesNotMatchRegularExpression( '/background(-color)?:\s*currentcolor/i', $css, "$path hides text behind its own color." );
		}
	}

	/**
	 * A block's color controls are for its whole self, and the theme's Styles
	 * screen has the same ones. A background of ours on the wrapper would sit
	 * between the two and the page.
	 */
	public function test_no_block_paints_its_own_background(): void {
		foreach ( [ 'product-card', 'location-info', 'availability-board', 'event-list', 'event-card', 'open-closed-banner', 'opening-hours' ] as $block ) {
			$css     = $this->read( $this->root() . "/blocks/$block/style.css" );
			$class   = [
				'availability-board'   => 'pkit-avail-board',
				'event-card'           => 'pkit-event-card-wrapper',
				'open-closed-banner'  => 'pkit-open-closed-banner',
				'opening-hours' => 'pkit-opening-hours',
			][ $block ] ?? "pkit-$block";
			$matched = preg_match( '/(?:^|\n)\.' . $class . '\s*\{([^}]*)\}/', $css, $rule );

			$this->assertSame( 1, $matched, "$block has no wrapper rule." );
			$this->assertDoesNotMatchRegularExpression( '/(^|[\s;])(background|color)\b/', $rule[1], $block );
		}
	}

	/* ── Either way round ────────────────────────────────────── */

	/**
	 * Hidden fields are parked past the left edge. In a language read from the
	 * right that is where the page goes on, so it opened 10,000 pixels wide and
	 * blank. Named by where a line starts, they are off the page in both.
	 */
	public function test_hidden_fields_are_off_the_page_in_either_direction(): void {
		$parked = 0;
		foreach ( $this->sheets() as $path => $css ) {
			$this->assertDoesNotMatchRegularExpression( '/(?<![\w-])(left|right):\s*-\d{4}/', $css, $path );
			$parked += preg_match_all( '/inset-inline-start:\s*-9999px/', $css );
		}

		$this->assertSame( 4, $parked );
	}

	/* ── Hidden is hidden ────────────────────────────────────── */

	/**
	 * The event filters set `hidden` on the right cards and the cards stayed,
	 * because a card is laid out with flex. One rule covers whatever carries a
	 * class of ours. An element without one is safe only while no stylesheet
	 * lays out its bare tag.
	 */
	public function test_nothing_of_ours_can_be_laid_out_while_hidden(): void {
		$this->assertMatchesRegularExpression(
			'/\[class\*="pkit-"\]\[hidden\]\s*\{\s*display:\s*none\s*!important;\s*\}/',
			$this->read( $this->root() . '/assets/css/shared.css' )
		);

		$laid_out = [];
		foreach ( $this->sheets() as $css ) {
			preg_match_all( '/([^{}]+)\{[^{}]*(?<![\w-])display:\s*(?!none)[^{}]*\}/', $css, $rules );
			foreach ( explode( ',', implode( ',', $rules[1] ) ) as $selector ) {
				if ( preg_match( '/\s([a-z]+)\s*$/', $selector, $tag ) ) {
					$laid_out[] = $tag[1];
				}
			}
		}
		$this->assertContains( 'label', $laid_out, 'The search has stopped finding anything.' );

		$markup = '';
		foreach ( [ ...glob( $this->root() . '/blocks/*/render.php' ), ...glob( $this->root() . '/modules/*/includes/*.php' ) ] as $path ) {
			$markup .= file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a file of the plugin's own.
		}
		preg_match_all( '/<([a-z]+)\b((?:(?!<[a-z]).)*?)data-wp-bind--hidden/s', $markup, $hidden, PREG_SET_ORDER );
		$this->assertNotEmpty( $hidden );

		foreach ( $hidden as [ $found, $tag, $before ] ) {
			if ( ! str_contains( $before, 'class="pkit-' ) ) {
				$this->assertNotContains( $tag, $laid_out, $found );
			}
		}
	}

	/* ── The RSVP button is the theme's ──────────────────────── */

	public function test_the_rsvp_button_is_the_themes_own(): void {
		$event = self::factory()->post->create( [ 'post_type' => 'pkit_event' ] );
		update_post_meta( $event, '_pkit_rsvp_enabled', 1 );
		update_post_meta( $event, '_pkit_start_datetime', gmdate( 'Y-m-d\TH:i:s', time() + WEEK_IN_SECONDS ) );

		$html = do_blocks( '<!-- wp:producerkit/event-card {"eventId":' . $event . '} /-->' );

		$this->assertStringContainsString( 'class="pkit-event-card__rsvp-btn wp-element-button"', $html );
	}

	/**
	 * The form is printed by two blocks and an event's page. Two copies of its
	 * styles had already come to differ.
	 */
	public function test_the_forms_styles_are_kept_once_and_come_with_it(): void {
		foreach ( [ 'event-card', 'event-list' ] as $block ) {
			$type = WP_Block_Type_Registry::get_instance()->get_registered( "producerkit/{$block}" );

			$this->assertContains( 'pkit-rsvp', $type->style_handles, $block );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
			$this->assertStringNotContainsString( '__rsvp', (string) file_get_contents( dirname( __DIR__, 2 ) . "/blocks/{$block}/style.css" ), $block );
		}
	}
}
