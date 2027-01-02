<?php
/**
 * The dashboard, which is the first thing anybody opens.
 */

declare(strict_types=1);

final class DashboardTest extends WP_UnitTestCase {

	private function dashboard( string $role = 'administrator' ): string {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );

		ob_start();
		\ProducerKit\Admin\render_dashboard();

		return (string) ob_get_clean();
	}

	private function place(): int {
		return self::factory()->post->create(
			[
				'post_type'  => 'pkit_location',
				'post_title' => 'The Studio',
			]
		);
	}

	public function test_every_section_is_there_in_order(): void {
		$this->place();
		$html = $this->dashboard();

		$order = array_map(
			static fn ( string $words ): int|false => strpos( $html, $words ),
			[
				'pkit-dashboard__version',
				'pkit-dashboard__location-card',
				'<h2>Content</h2>',
				'<h2>Needs Attention</h2>',
				'id="pkit-modules"',
				'<h2>Platform</h2>',
				'pkit-dashboard__pages-table',
				'pkit-style-preview',
				'Sample Data</h2>',
			]
		);

		$this->assertNotContains( false, $order, wp_json_encode( $order ) );
		$sorted = $order;
		sort( $sorted );
		$this->assertSame( $sorted, $order );
	}

	public function test_a_section_with_nothing_to_say_is_left_out(): void {
		$html = $this->dashboard();

		$this->assertStringNotContainsString( 'pkit-dashboard__location-card', $html );
		$this->assertStringNotContainsString( '<h2>Availability</h2>', $html );
	}

	public function test_nobody_is_sent_to_edit_a_location_they_may_not(): void {
		$link = 'post.php?post=' . $this->place() . '&#038;action=edit';

		$this->assertStringContainsString( $link, $this->dashboard( 'editor' ) );

		$html = $this->dashboard( 'contributor' );
		$this->assertStringContainsString( 'The Studio', $html );
		$this->assertStringNotContainsString( $link, $html );
		$this->assertStringNotContainsString( 'href=""', $html );
	}
}
