<?php
/**
 * The scripts and styles of ProducerKit's own screens are files.
 *
 * One printed from PHP is out of the linters' sight, can't be cached, and is
 * something WordPress.org's reviewers send back. A file has its own way to go
 * wrong: nothing on the screen says that it wasn't asked for.
 */

declare(strict_types=1);

final class AdminAssetsTest extends WP_UnitTestCase {

	/** What each screen needs: its capability's holder is an administrator here. */
	private const SCREENS = [
		'producerkit'              => [ 'styles' => [ 'dashboard' ] ],
		'producerkit-availability' => [
			'styles'  => [ 'availability' ],
			'scripts' => [ 'availability' ],
		],
		'producerkit-price-sheet'  => [ 'styles' => [ 'print', 'price-sheet' ] ],
		'producerkit-commissions'  => [ 'scripts' => [ 'requests', 'payments' ] ],
		'producerkit-preorders'    => [ 'scripts' => [ 'preorders', 'payments' ] ],
		'producerkit-rsvps'        => [ 'scripts' => [ 'rsvps' ] ],
		'producerkit-product-io'   => [ 'styles' => [ 'product-import' ] ],
		'producerkit-guide'        => [ 'styles' => [ 'guide' ] ],
	];

	private $registered;

	public function set_up(): void {
		parent::set_up();

		$this->registered = [ wp_scripts(), wp_styles() ];

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->forget();
	}

	public function tear_down(): void {
		$this->forget();
		[ $GLOBALS['wp_scripts'], $GLOBALS['wp_styles'] ] = $this->registered;
		parent::tear_down();
	}

	private function forget(): void {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
		unset( $GLOBALS['submenu'], $GLOBALS['menu'], $GLOBALS['_wp_submenu_nopriv'] );
	}

	/** Every PHP file that prints anything. */
	private function sources(): array {
		$root  = dirname( __DIR__, 2 );
		$files = [ "{$root}/producerkit.php" ];

		foreach ( [ 'includes', 'modules', 'blocks' ] as $dir ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "{$root}/{$dir}" ) ) as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}

		return $files;
	}

	/** Its text without comments, which may well mention a tag. */
	private function printed( string $file ): string {
		$text = '';

		foreach ( token_get_all( (string) file_get_contents( $file ) ) as $token ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a file of the plugin's own.
			if ( ! is_array( $token ) || ! in_array( $token[0], [ T_COMMENT, T_DOC_COMMENT ], true ) ) {
				$text .= is_array( $token ) ? $token[1] : $token;
			}
		}

		return $text;
	}

	public function test_no_script_or_style_is_printed_from_php(): void {
		$files = $this->sources();
		$this->assertGreaterThan( 100, count( $files ), 'The files were not found, so nothing was checked.' );

		$found = [];
		foreach ( $files as $file ) {
			// What search engines read is data. Nothing runs it.
			$text = str_replace( '<script type="application/ld+json">', '', $this->printed( $file ) );

			if ( preg_match( '/<(script|style)\b/i', $text, $tag ) ) {
				$found[] = basename( $file ) . " prints a <{$tag[1]}>";
			}
		}

		$this->assertSame( [], $found );
	}

	/** Ask for what a screen asks for when it is opened. */
	private function open( string $page ): void {
		do_action( 'admin_menu', '' );

		$hook = get_plugin_page_hookname( $page, 'producerkit' === $page ? '' : 'producerkit' );
		set_current_screen( $hook );
		do_action( 'admin_enqueue_scripts', $hook );
	}

	/** @return array<int, string> The plugin's own, by the name of the file. */
	private function asked_for( WP_Dependencies $all ): array {
		$names = [];

		foreach ( $all->queue as $handle ) {
			if ( str_starts_with( $handle, 'pkit-admin-' ) ) {
				$names[] = substr( $handle, strlen( 'pkit-admin-' ) );
			}
		}

		return $names;
	}

	/** @dataProvider screens */
	public function test_each_screen_asks_for_its_own( string $page, array $styles, array $scripts ): void {
		$this->open( $page );

		$this->assertSame( $styles, $this->asked_for( wp_styles() ), 'styles' );
		$this->assertSame( $scripts, $this->asked_for( wp_scripts() ), 'scripts' );

		foreach ( [ wp_styles(), wp_scripts() ] as $all ) {
			foreach ( $all->queue as $handle ) {
				if ( ! str_starts_with( $handle, 'pkit-admin-' ) ) {
					continue;
				}

				$src  = (string) $all->registered[ $handle ]->src;
				$file = \ProducerKit\PLUGIN_DIR . '/assets/' . explode( '/assets/', $src )[1];

				$this->assertFileExists( $file );
				$this->assertSame( \ProducerKit\VERSION, $all->registered[ $handle ]->ver );
			}
		}
	}

	public static function screens(): array {
		$cases = [];
		foreach ( self::SCREENS as $page => $needs ) {
			$cases[ $page ] = [ $page, $needs['styles'] ?? [], $needs['scripts'] ?? [] ];
		}

		return $cases;
	}

	public function test_the_harvest_list_is_dressed_for_paper_and_the_orders_are_not(): void {
		ob_start();
		\ProducerKit\PreOrder\Admin\render_page();
		$this->assertSame( [], $this->asked_for( wp_styles() ) );

		$_GET['view'] = 'harvest';
		\ProducerKit\PreOrder\Admin\render_page();
		unset( $_GET['view'] );
		ob_end_clean();

		$this->assertSame( [ 'print', 'harvest' ], $this->asked_for( wp_styles() ) );
	}

	public function test_somebody_elses_screen_gets_nothing(): void {
		do_action( 'admin_menu', '' );
		set_current_screen( 'edit.php' );
		do_action( 'admin_enqueue_scripts', 'edit.php' );

		$this->assertSame( [], $this->asked_for( wp_styles() ) );
		$this->assertSame( [], $this->asked_for( wp_scripts() ) );
	}

	/** Each script reads these before anything is pressed. */
	public function test_a_script_is_told_where_to_send_things(): void {
		$this->open( 'producerkit-commissions' );

		foreach ( [ 'requests', 'payments' ] as $name ) {
			$before = implode( '', (array) wp_scripts()->get_data( "pkit-admin-{$name}", 'before' ) );

			$this->assertStringContainsString( "window.pkitAdmin[\"{$name}\"] = {", $before );
			$this->assertStringContainsString( wp_create_nonce( 'wp_rest' ), $before );
			$this->assertStringContainsString( 'producerkit', $before );
		}
	}

	/** The bar is on the site as well, so it asks for its own on both. */
	public function test_the_top_bar_brings_its_switch_where_there_is_one(): void {
		$load = static function (): array {
			do_action( 'wp_enqueue_scripts' );

			return [ wp_style_is( 'pkit-admin-bar' ), wp_script_is( 'pkit-admin-bar' ) ];
		};
		add_filter( 'show_admin_bar', '__return_true' );

		$this->assertSame( [ false, false ], $load(), 'There is no location to switch.' );

		$place = self::factory()->post->create(
			[
				'post_type'  => 'pkit_location',
				'post_title' => 'The </script> Studio',
			]
		);
		$this->assertSame( [ true, true ], $load() );

		$before = implode( '', (array) wp_scripts()->get_data( 'pkit-admin-bar', 'before' ) );
		$this->assertStringContainsString( "\"{$place}\":{", $before );
		$this->assertStringNotContainsString( '</script', $before );

		$this->forget();
		add_filter( 'show_admin_bar', '__return_false' );
		$this->assertSame( [ false, false ], $load(), 'There is no bar.' );

		$this->forget();
		remove_filter( 'show_admin_bar', '__return_false' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertSame( [ false, false ], $load(), 'They may not use it.' );
	}

	/** Words come from translators, and a name from whoever typed it. */
	public function test_settings_cannot_close_the_script_they_are_in(): void {
		$hook = 'admin_page_pkit-test';
		\ProducerKit\AdminAssets\script( $hook, 'rsvps', static fn (): array => [ 'text' => '</script><b>' ] );
		set_current_screen( $hook );
		do_action( 'admin_enqueue_scripts', $hook );

		$before = implode( '', (array) wp_scripts()->get_data( 'pkit-admin-rsvps', 'before' ) );

		$this->assertStringContainsString( 'window.pkitAdmin', $before );
		$this->assertStringNotContainsString( '</script', $before );
	}
}
