<?php
/**
 * Who may import and export products, and what an import leaves alone.
 *
 * An import writes to many products at once without opening any of them, so
 * none of the editor's own checks stand in its way.
 */

declare(strict_types=1);

use ProducerKit\Core\ProductIO;

final class ProductImportTest extends WP_UnitTestCase {

	public function tear_down(): void {
		unset( $_GET['pkit_export_products'], $_GET['_wpnonce'], $_POST['pkit_import_products'], $_POST['_wpnonce'] );
		remove_role( 'pkit_proofreader' );
		parent::tear_down();
	}

	private function become( string $role ): int {
		$id = self::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $id );

		return $id;
	}

	/** @return array<string, string> */
	private function row( string $title, string $status ): array {
		return [
			'title'  => $title,
			'status' => $status,
		];
	}

	private function product( string $title, string $status = 'publish', array $more = [] ): int {
		return self::factory()->post->create(
			$more + [
				'post_type'    => 'pkit_product',
				'post_title'   => $title,
				'post_status'  => $status,
				'post_excerpt' => 'Printed by hand.',
				'post_author'  => self::factory()->user->create( [ 'role' => 'administrator' ] ),
			]
		);
	}

	/* ── Who ──────────────────────────────────────────────────── */

	/** @return array<string, array{string, bool}> */
	public function roles(): array {
		return [
			'subscriber'    => [ 'subscriber', false ],
			'contributor'   => [ 'contributor', false ],
			'author'        => [ 'author', false ],
			'editor'        => [ 'editor', true ],
			'administrator' => [ 'administrator', true ],
		];
	}

	/** @dataProvider roles */
	public function test_the_screen_is_for_editors( string $role, bool $allowed ): void {
		global $submenu;
		$this->become( $role );
		$submenu = []; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back by the next admin_menu.

		ProductIO\register_page();

		$this->assertSame( $allowed, in_array( 'producerkit-product-io', array_column( $submenu['producerkit'] ?? [], 2 ), true ) );
	}

	/**
	 * With a good nonce and no file, somebody who may import is told there is
	 * no file. Anybody else gets no answer at all.
	 *
	 * @dataProvider roles
	 */
	public function test_an_upload_is_taken_from_editors_only( string $role, bool $allowed ): void {
		$this->become( $role );
		remove_all_actions( 'admin_notices' );
		$_POST['pkit_import_products'] = '1';
		$_POST['_wpnonce']             = wp_create_nonce( 'pkit_import_products' );

		ProductIO\handle_import();

		$this->assertSame( $allowed, (bool) has_action( 'admin_notices' ) );
	}

	/** The file holds drafts as well, so it is not for every contributor. */
	public function test_a_contributor_cannot_download_the_products(): void {
		foreach ( [ 'contributor', 'author' ] as $role ) {
			$this->become( $role );
			$_GET['pkit_export_products'] = '1';
			$_GET['_wpnonce']             = wp_create_nonce( 'pkit_export_products' );

			ob_start();
			ProductIO\handle_export();
			$this->assertSame( '', ob_get_clean(), $role );
		}
	}

	/* ── What each row may do ─────────────────────────────────── */

	/** A site can have roles of its own, between the ones WordPress ships. */
	private function proofreader(): void {
		add_role(
			'pkit_proofreader',
			'Proofreader',
			[
				'read'              => true,
				'edit_posts'        => true,
				'edit_others_posts' => true,
			]
		);
		$this->become( 'pkit_proofreader' );
	}

	public function test_a_product_you_may_not_edit_is_left_alone(): void {
		$id = $this->product( 'Heron Linocut' );
		$this->proofreader();

		$result = ProductIO\import_rows(
			[
				[
					'title' => 'Heron Linocut',
					'price' => '1.00',
				],
			]
		);

		$this->assertSame( 0, $result['updated'] );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'Heron Linocut', $result['errors'][0] );
		$this->assertSame( '', get_post_meta( $id, '_pkit_price', true ) );
	}

	public function test_someone_who_may_not_publish_sends_it_for_review(): void {
		$this->proofreader();
		$draft = $this->product( 'Tide Tables', 'draft' );

		$result = ProductIO\import_rows(
			[
				[
					'title'  => 'Night Train',
					'status' => 'publish',
				],
				[
					'title'  => 'Tide Tables',
					'status' => 'publish',
				],
				[ 'title' => 'Paper Boats' ],
			]
		);

		$this->assertSame( [ 2, 1 ], [ $result['created'], $result['updated'] ] );
		$this->assertSame( 'pending', get_post_status( $draft ) );
		$this->assertSame(
			[],
			get_posts(
				[
					'post_type'   => 'pkit_product',
					'post_status' => 'publish',
				]
			)
		);
	}

	/** Somebody trusted with published products does not take one offline. */
	public function test_what_is_published_already_stays_published(): void {
		$id = $this->product( 'Heron Linocut' );
		$this->proofreader();
		wp_get_current_user()->add_cap( 'edit_published_posts' );

		$result = ProductIO\import_rows( [ $this->row( 'Heron Linocut', 'publish' ) ] );

		$this->assertSame( 1, $result['updated'] );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	/* ── What an import leaves alone ──────────────────────────── */

	/** @return array<string, array{string}> */
	public function statuses(): array {
		return [
			'draft'   => [ 'draft' ],
			'pending' => [ 'pending' ],
			'private' => [ 'private' ],
			'publish' => [ 'publish' ],
		];
	}

	/**
	 * A sheet of titles and prices is a price change, not a launch.
	 *
	 * @dataProvider statuses
	 */
	public function test_without_a_status_column_nothing_is_published( string $status ): void {
		$id = $this->product( 'Heron Linocut', $status );
		$this->become( 'editor' );

		foreach ( [ [], [ 'status' => '' ] ] as $column ) {
			$result = ProductIO\import_rows(
				[
					[
						'title' => 'Heron Linocut',
						'price' => '45',
					] + $column,
				]
			);

			$this->assertSame( [ 0, 1 ], [ $result['created'], $result['updated'] ] );
			$this->assertSame( $status, get_post_status( $id ) );
		}
		$this->assertSame( '45', get_post_meta( $id, '_pkit_price', true ) );
	}

	/** Changed on the site since the sheet was made, or a word of our own. */
	public function test_a_status_we_do_not_know_changes_nothing(): void {
		$id = $this->product( 'Heron Linocut', 'private' );
		$this->become( 'editor' );

		$same = ProductIO\import_rows( [ $this->row( 'Heron Linocut', 'private' ) ] );
		$this->assertSame( [], $same['errors'], 'It is private already.' );

		$odd = ProductIO\import_rows( [ $this->row( 'Heron Linocut', 'hidden' ) ] );
		$this->assertCount( 1, $odd['errors'] );
		$this->assertSame( 1, $odd['updated'] );
		$this->assertSame( 'private', get_post_status( $id ) );
	}

	public function test_without_an_excerpt_column_the_description_stays(): void {
		$id = $this->product( 'Heron Linocut' );
		$this->become( 'editor' );

		ProductIO\import_rows(
			[
				[
					'title' => 'Heron Linocut',
					'price' => '45',
				],
			]
		);
		$this->assertSame( 'Printed by hand.', get_post( $id )->post_excerpt );

		ProductIO\import_rows(
			[
				[
					'title'   => 'Heron Linocut',
					'excerpt' => '',
				],
			]
		);
		$this->assertSame( '', get_post( $id )->post_excerpt, 'A column that is there and empty clears it.' );
	}

	public function test_a_new_product_is_published_unless_the_sheet_says_otherwise(): void {
		$this->become( 'editor' );

		$result = ProductIO\import_rows(
			[
				[ 'title' => 'No Column' ],
				[
					'title'  => 'Capital',
					'status' => ' Draft ',
				],
				[
					'title'  => 'Unknown',
					'status' => 'hidden',
				],
			]
		);

		$found = wp_list_pluck(
			get_posts(
				[
					'post_type'   => 'pkit_product',
					'post_status' => 'any',
					'numberposts' => -1,
				]
			),
			'post_status',
			'post_title'
		);
		$this->assertSame( 'publish', $found['No Column'] );
		$this->assertSame( 'draft', $found['Capital'] );
		$this->assertSame( 'draft', $found['Unknown'], 'A word we do not know is no reason to publish.' );
		$this->assertCount( 1, $result['errors'], 'And the person is told.' );
		$this->assertStringContainsString( 'hidden', $result['errors'][0] );
	}

	/** One in the trash was deleted on purpose. */
	public function test_a_deleted_product_is_not_brought_back(): void {
		$id = $this->product( 'Heron Linocut' );
		wp_trash_post( $id );
		$this->become( 'editor' );

		$result = ProductIO\import_rows(
			[
				[
					'title'  => 'Heron Linocut',
					'status' => 'publish',
				],
			]
		);

		$this->assertSame( [ 1, 0 ], [ $result['created'], $result['updated'] ] );
		$this->assertSame( 'trash', get_post_status( $id ) );
	}

	/* ── What the screen says ─────────────────────────────────── */

	/** The file has the drafts in it, so they are in the number too. */
	public function test_the_export_counts_drafts_and_does_not_pass_for_a_backup(): void {
		$this->become( 'editor' );
		$this->product( 'Heron' );
		$this->product( 'Unfinished Heron', 'draft' );
		$this->product( 'Old Heron', 'trash' );

		ob_start();
		ProductIO\render_page();
		$screen = (string) ob_get_clean();

		$this->assertStringContainsString( 'Download 2 products as a CSV file, drafts included.', $screen );
		$this->assertStringContainsString( 'This isn&#039;t a backup.', $screen );
	}
}
