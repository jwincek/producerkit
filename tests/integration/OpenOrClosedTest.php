<?php
/**
 * One answer to "is it open right now?", and the controls that change it.
 *
 * A location can open and close by its weekly schedule, and only within its
 * season. Anything that reads the switch alone contradicts the banner beside
 * it for the rest of the week.
 */

declare(strict_types=1);

namespace ProducerKit\Tests\Integration;

use WP_REST_Request;
use WP_UnitTestCase;

use ProducerKit\Core\Locations;
use ProducerKit\LocationStatus;

class OpenOrClosedTest extends WP_UnitTestCase {

	private int $place;

	public function set_up(): void {
		parent::set_up();

		\ProducerKit\Core\Post_Types\register();
		\ProducerKit\Core\Taxonomies\register();

		$this->place = (int) self::factory()->post->create(
			[
				'post_type'   => 'pkit_location',
				'post_status' => 'publish',
				'post_title'  => 'The Studio',
			]
		);
		update_post_meta( $this->place, '_pkit_location_type', 'stand' );
	}

	/** Open all day today by the schedule, or closed all day. */
	private function schedule( bool $open_now ): void {
		$today = (int) current_datetime()->format( 'w' );
		update_post_meta(
			$this->place,
			'_pkit_weekly_schedule',
			wp_json_encode(
				[
					[
						'day'   => $open_now ? $today : ( $today + 3 ) % 7,
						'open'  => '00:00',
						'close' => '24:00',
					],
				]
			)
		);
		update_post_meta( $this->place, '_pkit_auto_toggle', true );
	}

	private function out_of_season(): void {
		update_post_meta( $this->place, '_pkit_season_start', gmdate( 'Y-m-d', strtotime( '-90 days' ) ) );
		update_post_meta( $this->place, '_pkit_season_end', gmdate( 'Y-m-d', strtotime( '-30 days' ) ) );
	}

	/**
	 * What each place that says so says.
	 *
	 * @return array<string, bool>
	 */
	private function answers(): array {
		$block = static fn ( string $name, int $id ): string => render_block(
			[
				'blockName'    => $name,
				'attrs'        => [ 'locationId' => $id ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		ob_start();
		do_action( 'manage_pkit_location_posts_custom_column', 'pkit_loc_status', $this->place );
		$column = (string) ob_get_clean();

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		ob_start();
		\ProducerKit\Admin\render_dashboard();
		$dashboard = (string) ob_get_clean();

		$info   = rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/locations/{$this->place}/info" ) )->get_data();
		$all = rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/locations/status' ) )->get_data();
		$listed = array_column( (array) wp_get_ability( 'producerkit/list-locations' )->execute(), 'is_open', 'id' );

		return [
			'the banner'             => (bool) preg_match( '/\sclass="[^"]*pkit-open-closed-banner--open/', $block( 'producerkit/open-closed-banner', $this->place ) ),
			'the location block'     => str_contains( $block( 'producerkit/location-info', $this->place ), 'pkit-location-info__status--open' ),
			'its own page'           => str_contains( \ProducerKit\Core\SingleContent\render_location_details( get_post( $this->place ) ), 'pkit-location-info__status--open' ),
			'the list of locations'  => str_contains( $column, '>Open<' ),
			'the dashboard'          => str_contains( $dashboard, 'pkit-dashboard__location-card--open' ),
			'the top bar'            => str_contains( $this->admin_bar(), 'pkit-ab-indicator--open' ),
			'the route for one'      => (bool) $info['is_open'],
			'the route for them all' => (bool) $all[0]['is_open'],
			'an AI agent'            => (bool) $listed[ $this->place ],
		];
	}

	private function admin_bar(): string {
		$bar = $this->bar();
		ob_start();
		$bar->render();
		return (string) ob_get_clean();
	}

	private function bar(): \WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$bar = new \WP_Admin_Bar();
		LocationStatus\AdminBar\add_nodes( $bar );
		return $bar;
	}

	/**
	 * @return array<string, array{0: bool, 1: string, 2: bool}>
	 */
	public function situations(): array {
		return [
			'open by hand'                          => [ true, '', true ],
			'closed by hand'                        => [ false, '', false ],
			'open by schedule, switch off'          => [ false, 'in hours', true ],
			'closed by schedule, switch on'         => [ true, 'out of hours', false ],
			'open by hand, hours only for show'     => [ true, 'out of hours, by hand', true ],
			'switched on, out of season'            => [ true, 'out of season', false ],
			'open by schedule, but out of season'   => [ false, 'in hours, out of season', false ],
		];
	}

	/**
	 * @dataProvider situations
	 */
	public function test_everywhere_gives_the_same_answer( bool $switch, string $what, bool $open ): void {
		update_post_meta( $this->place, '_pkit_is_open', $switch );

		if ( str_contains( $what, 'hours' ) ) {
			$this->schedule( str_contains( $what, 'in hours' ) );
		}
		if ( str_contains( $what, 'by hand' ) ) {
			delete_post_meta( $this->place, '_pkit_auto_toggle' );
		}
		if ( str_contains( $what, 'out of season' ) ) {
			$this->out_of_season();
		}

		$answers = $this->answers();

		$this->assertSame( array_fill_keys( array_keys( $answers ), $open ), $answers );
		$this->assertSame( $open, Locations\is_open( $this->place ) );
	}

	/* ── Changing it ──────────────────────────────────── */

	/**
	 * WP_Admin_Bar prints the keys it knows and drops the rest without a word.
	 * The location's ID was in one it drops, so pressing the button did nothing.
	 */
	public function test_the_top_bar_uses_only_what_wordpress_prints(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$known = [ 'html', 'class', 'rel', 'lang', 'dir', 'onclick', 'target', 'title', 'tabindex', 'menu_title' ];
		$nodes = (array) $this->bar()->get_nodes();

		$this->assertNotEmpty( $nodes );
		foreach ( $nodes as $node ) {
			$this->assertSame( [], array_diff( array_keys( $node->meta ), $known ), "{$node->id} carries something that is never printed." );
		}

		// Where the script finds the ID instead.
		$this->assertStringContainsString( "id='wp-admin-bar-pkit-location-{$this->place}-toggle'", str_replace( '"', "'", $this->admin_bar() ) );
	}

	private function press( bool $open ): array {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$request = new WP_REST_Request( 'PATCH', "/producerkit/v1/locations/{$this->place}/status" );
		$request->set_param( 'is_open', $open );

		return rest_do_request( $request )->get_data();
	}

	public function test_opening_it_says_it_is_open(): void {
		$this->assertTrue( $this->press( true )['is_open'] );
		$this->assertFalse( $this->press( false )['is_open'] );
	}

	/**
	 * The button would otherwise say "Open" until the page was next loaded.
	 */
	public function test_opening_it_out_of_season_says_it_is_still_closed(): void {
		$this->out_of_season();

		$this->assertFalse( $this->press( true )['is_open'] );
		$this->assertTrue( (bool) get_post_meta( $this->place, '_pkit_is_open', true ), 'What was asked for is still kept.' );
	}

	public function test_an_agent_is_told_when_the_schedule_overrules_it(): void {
		$this->schedule( false );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );

		$result = wp_get_ability( 'producerkit/set-location-status' )->execute(
			[
				'location_id' => $this->place,
				'is_open'     => true,
			]
		);

		$this->assertTrue( $result['success'] );
		$this->assertFalse( $result['is_open'] );
	}

	/* ── Opening hours ────────────────────────────────── */

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function time_formats(): array {
		return [
			'24-hour'           => [ 'H:i', '13:00', '16:30' ],
			'the default'       => [ 'g:i a', '1:00 pm', '4:30 pm' ],
			'12-hour, capitals' => [ 'g:i A', '1:00 PM', '4:30 PM' ],
		];
	}

	/**
	 * Events already followed Settings → General. The hours were always "1:00 PM".
	 *
	 * @dataProvider time_formats
	 */
	public function test_hours_follow_the_sites_own_time_format( string $format, string $opens, string $closes ): void {
		update_option( 'time_format', $format );
		// West of Greenwich, where a bare time read as UTC moves.
		update_option( 'timezone_string', 'America/New_York' );

		$tomorrow = ( (int) current_datetime()->format( 'w' ) + 1 ) % 7;
		$schedule = (string) wp_json_encode(
			[
				[
					'day'   => $tomorrow,
					'open'  => '13:00',
					'close' => '16:30',
				],
			]
		);
		update_post_meta( $this->place, '_pkit_weekly_schedule', $schedule );

		$hours = render_block(
			[
				'blockName'    => 'producerkit/opening-hours',
				'attrs'        => [ 'locationId' => $this->place ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);

		$this->assertStringContainsString( "{$opens} – {$closes}", $hours );
		$this->assertSame( "Tomorrow at {$opens}", LocationStatus\REST\compute_next_open( $schedule ) );
	}

	/* ── What the banner says ─────────────────────────── */

	/** @return array{status: string, next_open: string, updated: string} */
	private function refreshed(): array {
		return rest_do_request( new WP_REST_Request( 'GET', "/producerkit/v1/locations/{$this->place}/info" ) )->get_data()['text'];
	}

	/**
	 * The script used to put these together itself, in English.
	 */
	public function test_a_refreshed_banner_says_what_a_fresh_page_does(): void {
		update_option( 'time_format', 'H:i' );
		$this->schedule( false );
		$changed = time() - 5 * MINUTE_IN_SECONDS;
		update_post_meta( $this->place, '_pkit_last_toggled', gmdate( 'c', $changed ) );

		$text = $this->refreshed();
		$this->assertSame( 'Closed', $text['status'] );
		$this->assertStringStartsWith( 'Next open: ', $text['next_open'] );
		$this->assertStringEndsWith( 'at 00:00', $text['next_open'] );
		$this->assertSame( 'Updated ' . human_time_diff( $changed, time() ) . ' ago', $text['updated'] );

		$banner = render_block(
			[
				'blockName'    => 'producerkit/open-closed-banner',
				'attrs'        => [ 'locationId' => $this->place ],
				'innerBlocks'  => [],
				'innerHTML'    => '',
				'innerContent' => [],
			]
		);
		foreach ( $text as $words ) {
			$this->assertStringContainsString( ">{$words}</", $banner );
		}
	}

	public function test_no_opening_is_promised_while_it_is_open_or_out_of_season(): void {
		$this->schedule( true );
		$this->assertSame( '', $this->refreshed()['next_open'], 'Open now.' );

		$this->schedule( false );
		$this->assertNotSame( '', $this->refreshed()['next_open'] );

		$this->out_of_season();
		$this->assertSame( '', $this->refreshed()['next_open'], 'Not before next season.' );
	}
}
