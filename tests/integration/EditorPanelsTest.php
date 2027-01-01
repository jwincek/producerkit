<?php
/**
 * The settings panels beside the editor: spaced by their stylesheet, and only
 * where there are panels to space.
 *
 * WordPress 7.2 stopped putting space under each control. A panel or a control
 * added later without these would look fine on 6.9 and run together on 7.2.
 *
 * @package ProducerKit
 */

declare(strict_types=1);

final class EditorPanelsTest extends WP_UnitTestCase {

	private const EDITORS = [ 'event', 'location', 'product', 'source' ];

	private const HANDLE = 'pkit-editor-panels';

	private function file( string $path ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a file of the plugin's own.
	}

	private function script( string $editor ): string {
		return $this->file( "js/editor-{$editor}.js" );
	}

	public function tear_down(): void {
		wp_dequeue_style( self::HANDLE );
		wp_deregister_style( self::HANDLE );
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what the test set.
		parent::tear_down();
	}

	public function test_every_panel_is_spaced_by_the_stylesheet(): void {
		foreach ( self::EDITORS as $editor ) {
			preg_match_all( '/PluginDocumentSettingPanel,\s*\{(.*?)\n\t+\},/s', $this->script( $editor ), $panels );
			$this->assertNotEmpty( $panels[1], $editor );

			foreach ( $panels[1] as $props ) {
				$this->assertMatchesRegularExpression( "/className: 'pkit-panel[ ']/", $props, $editor );
			}
		}
	}

	public function test_every_control_leaves_its_space_and_height_to_the_panel(): void {
		foreach ( self::EDITORS as $editor ) {
			preg_match_all( '/el\( (\w+Control|FormTokenField), \{(.*?)\n\t+\} \)/s', $this->script( $editor ), $controls, PREG_SET_ORDER );
			$this->assertNotEmpty( $controls, $editor );

			foreach ( $controls as [ , $name, $props ] ) {
				$this->assertStringContainsString( '__nextHasNoMarginBottom: true', $props, "{$editor}: {$name}" );
				// These two have no height to choose.
				if ( ! in_array( $name, [ 'ToggleControl', 'TextareaControl' ], true ) ) {
					$this->assertStringContainsString( '__next40pxDefaultSize: true', $props, "{$editor}: {$name}" );
				}
			}
		}
	}

	public function test_every_control_has_a_label(): void {
		foreach ( self::EDITORS as $editor ) {
			preg_match_all( '/el\( (\w+Control|FormTokenField), \{(.*?)\n\t+\} \)/s', $this->script( $editor ), $controls, PREG_SET_ORDER );

			foreach ( $controls as [ $code, , $props ] ) {
				$this->assertMatchesRegularExpression( '/\blabel(:|,)/', $props, "{$editor}: {$code}" );
				$this->assertDoesNotMatchRegularExpression( "/\blabel: .*: ''/", $props, "{$editor}: {$code}" );
			}
		}
	}

	public function test_every_class_a_panel_uses_is_in_the_stylesheet(): void {
		$css = $this->file( 'css/editor-panels.css' );

		foreach ( self::EDITORS as $editor ) {
			$this->assertStringNotContainsString( 'style: {', $this->script( $editor ), $editor );

			preg_match_all( '/pkit-panel(?:__[a-z]+)?/', $this->script( $editor ), $used );
			foreach ( array_unique( $used[0] ) as $name ) {
				$this->assertMatchesRegularExpression( '/\.' . $name . '[\s,]/', $css, "{$editor}: {$name}" );
			}
		}
	}

	/** A date, a time and a fieldset all refuse to shrink until they are told to. */
	public function test_nothing_side_by_side_can_push_past_the_edge(): void {
		$css = $this->file( 'css/editor-panels.css' );

		$this->assertMatchesRegularExpression( '/\.pkit-panel__row \{[^}]*flex-wrap: wrap;/', $css );
		$this->assertMatchesRegularExpression( '/\.pkit-panel__row > \.components-base-control \{[^}]*min-width: 0;/', $css );
		$this->assertMatchesRegularExpression( '/\.pkit-panel__group \{[^}]*min-width: 0;/', $css );
	}

	public function test_it_loads_beside_our_own_editors_and_no_others(): void {
		foreach ( self::EDITORS as $editor ) {
			wp_dequeue_style( self::HANDLE );
			set_current_screen( 'pkit_' . $editor );
			do_action( 'enqueue_block_editor_assets' );
			$this->assertTrue( wp_style_is( self::HANDLE ), $editor );
		}
		$this->assertStringEndsWith( '/assets/css/editor-panels.css', wp_styles()->registered[ self::HANDLE ]->src );

		wp_dequeue_style( self::HANDLE );
		set_current_screen( 'page' );
		do_action( 'enqueue_block_editor_assets' );
		$this->assertFalse( wp_style_is( self::HANDLE ) );
	}
}
