<?php
/**
 * Links and files sent with a request.
 *
 * Anybody can fill in the form, so most of this is about what is turned away,
 * and about nothing being left on the server when it is.
 */

declare(strict_types=1);

use ProducerKit\Commissions\Files;
use ProducerKit\Commissions\Store;

final class SentFilesTest extends WP_UnitTestCase {

	private const GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
	private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";

	/** An uploads folder of this test's own, since others run beside it. */
	private string $uploads = '';

	public static function set_up_before_class(): void {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once __DIR__ . '/onsite-spam-guard-stand-in.php';
	}

	public function set_up(): void {
		parent::set_up();
		SpamGuardStandIn::reset();

		$this->uploads = get_temp_dir() . 'pkit-' . wp_generate_password( 12, false );
		wp_mkdir_p( $this->uploads );
		add_filter( 'upload_dir', fn ( array $dirs ): array => array_merge( $dirs, [ 'basedir' => $this->uploads ] ), 1 );
		add_filter( 'pkit_commission_rate_limit', fn () => 100 );
	}

	public function tear_down(): void {
		SpamGuardStandIn::reset();
		WP_Filesystem();
		$GLOBALS['wp_filesystem']->rmdir( $this->uploads, true );
		parent::tear_down();
	}

	/**
	 * What PHP gives for a box named files[], from names and contents.
	 *
	 * @param array<string, string|int> $files Name => contents, or an upload error.
	 */
	private function upload( array $files ): array {
		$out = array_fill_keys( [ 'name', 'type', 'tmp_name', 'error', 'size' ], [] );

		foreach ( $files as $name => $contents ) {
			$tmp = '';
			if ( is_string( $contents ) ) {
				$tmp = wp_tempnam( 'pkit', $this->uploads . '/' );
				file_put_contents( $tmp, $contents );
			}

			$out['name'][] = $name;
			// The browser's word for it, which nothing should be relying on.
			$out['type'][]     = 'image/png';
			$out['tmp_name'][] = $tmp;
			$out['error'][]    = is_int( $contents ) ? $contents : UPLOAD_ERR_OK;
			$out['size'][]     = is_string( $contents ) ? strlen( $contents ) : 0;
		}

		return $out;
	}

	private function submit( array $data = [], array $files = [] ): array|WP_Error {
		return Store\create(
			array_merge(
				[
					'name'        => 'Dana Rivers',
					'email'       => 'dana@example.com',
					'description' => 'A logo for a bakery.',
					'files'       => $files ? $this->upload( $files ) : null,
					'files_key'   => Files\form_key(),
				],
				$data
			)
		);
	}

	/** @return string[] What is in the private folder, apart from what keeps it private. */
	private function kept(): array {
		return array_values( array_diff( is_dir( Files\folder() ) ? scandir( Files\folder() ) : [], [ '.', '..', '.htaccess', 'index.html' ] ) );
	}

	/* ── Links ────────────────────────────────────────────────── */

	/** @dataProvider links */
	public function test_links_are_read_as_people_type_them( string $typed, array $expected ): void {
		$this->assertSame( $expected, Store\parse_links( $typed ) );
	}

	public static function links(): array {
		return [
			'nothing'             => [ " \n ", [] ],
			'whole'               => [ 'https://example.com/a?b=1&c=2#d', [ 'https://example.com/a?b=1&c=2#d' ] ],
			'without the https'   => [ 'www.example.com', [ 'https://www.example.com' ] ],
			'a port'              => [ 'example.com:8080/x', [ 'https://example.com:8080/x' ] ],
			'one to a line'       => [ "example.com\r\nhttp://example.org\n", [ 'https://example.com', 'http://example.org' ] ],
			'commas between them' => [ 'example.com, example.org.', [ 'https://example.com', 'https://example.org' ] ],
			'commas inside one'   => [ 'https://maps.example.com/@41.4,-79.7,15z', [ 'https://maps.example.com/@41.4,-79.7,15z' ] ],
			'the same one twice'  => [ "example.com\nhttps://example.com", [ 'https://example.com' ] ],
		];
	}

	/** @dataProvider not_links */
	public function test_what_is_not_a_link_is_sent_back( string $typed ): void {
		$result = Store\parse_links( $typed );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_link', $result->get_error_code() );
	}

	public static function not_links(): array {
		return [
			'a word'            => [ 'instagram' ],
			'a script'          => [ 'javascript:alert(document.domain)' ],
			'a file'            => [ 'file:///etc/passwd' ],
			'data'              => [ 'data:text/html,hello.there' ],
			'another host'      => [ 'https://your-bank.com@example.com/' ],
			'no end to it'      => [ 'https://example.com/' . str_repeat( 'a', 2000 ) ],
			'one of them is ok' => [ "example.com\nmy other one" ],
		];
	}

	/** “my” does not look like a link, but nobody typed that. */
	public function test_the_whole_line_is_quoted_back(): void {
		$this->assertStringContainsString( '“my other website”', Store\parse_links( "example.com\nmy other website" )->get_error_message() );
	}

	public function test_there_is_a_limit_to_how_many(): void {
		$six = implode( "\n", array_map( fn ( $n ) => "example.com/{$n}", range( 1, 6 ) ) );

		$this->assertSame( 'too_many_links', $this->submit( [ 'links' => $six ] )->get_error_code() );
		$this->assertCount( 5, $this->submit( [ 'links' => substr( $six, 0, strrpos( $six, "\n" ) ) ] )['links'] );
	}

	public function test_a_request_without_either_says_so_the_same_way(): void {
		$c = $this->submit();

		$this->assertSame( [], $c['links'] );
		$this->assertSame( [], $c['files'] );
		$this->assertSame( [], Store\to_public( Store\get( $c['id'] ) )['links'] );
		$this->assertSame( [], Store\to_public( Store\get( $c['id'] ) )['files'] );
		$this->assertDirectoryDoesNotExist( Files\folder() );
	}

	/* ── Files taken in ───────────────────────────────────────── */

	public function test_files_are_kept_with_the_request_and_nowhere_else(): void {
		$c = $this->submit(
			[],
			[
				'Old logo.gif'    => self::GIF,
				'Brand guide.PDF' => self::PDF,
			]
		);

		$this->assertSame( [ 'Old logo.gif', 'Brand guide.PDF' ], array_column( $c['files'], 'name' ) );
		$this->assertSame( [ 'image/gif', 'application/pdf' ], array_column( $c['files'], 'type' ) );
		$this->assertSame( [ strlen( self::GIF ), strlen( self::PDF ) ], array_column( $c['files'], 'size' ) );

		$kept = $this->kept();
		$this->assertCount( 2, $kept );
		foreach ( $kept as $name ) {
			$this->assertMatchesRegularExpression( '/^[a-z0-9]{40}$/', $name, 'A name nobody could guess, and no ending to run it by.' );
		}

		$this->assertSame( self::GIF, file_get_contents( Files\path( Files\of_row( Store\get( $c['id'] ) )[0] ) ) );
		$lock = file_get_contents( Files\folder() . '/.htaccess' );
		$this->assertStringContainsString( 'Require all denied', $lock );
		$this->assertStringContainsString( 'RewriteRule .* - [F,L]', $lock, 'For a server that only reads rewrite rules.' );
		$this->assertFileExists( Files\folder() . '/index.html' );
		$this->assertSame(
			[],
			get_posts(
				[
					'post_type'   => 'attachment',
					'post_status' => 'any',
				]
			),
			'Not in the Media Library.'
		);
	}

	public function test_nobody_is_told_where_a_file_is(): void {
		$c    = $this->submit( [], [ 'logo.gif' => self::GIF ] );
		$kept = $this->kept()[0];

		foreach (
			[
				$c,
				Store\to_public( Store\get( $c['id'] ) ),
				Store\list_commissions(),
				rest_do_request( new WP_REST_Request( 'GET', '/producerkit/v1/commissions/token/' . $c['token'] ) )->get_data(),
			] as $seen
		) {
			$this->assertStringContainsString( 'logo.gif', wp_json_encode( $seen ) );
			$this->assertStringNotContainsString( $kept, wp_json_encode( $seen ) );
		}
	}

	public function test_the_folder_is_put_back_the_way_it_was_for_everybody_else(): void {
		$before = wp_upload_dir();
		$this->submit( [], [ 'logo.gif' => self::GIF ] );

		$this->assertSame( $before['path'], wp_upload_dir()['path'] );
	}

	public function test_a_box_left_empty_is_not_a_file(): void {
		$c = $this->submit( [ 'files_key' => '' ], [ '' => UPLOAD_ERR_NO_FILE ] );

		$this->assertIsArray( $c );
		$this->assertSame( [], $c['files'] );
	}

	/** People rename things. What it is counts, not what it says it is. */
	public function test_a_picture_with_the_wrong_ending_is_put_right(): void {
		$file = $this->submit( [], [ 'logo.png' => self::GIF ] )['files'][0];

		$this->assertSame( 'logo.gif', $file['name'] );
		$this->assertSame( 'image/gif', $file['type'] );
	}

	/* ── Files turned away ────────────────────────────────────── */

	/** @dataProvider unwanted */
	public function test_an_unwanted_file_turns_the_request_back( string $code, array $files, array $data = [] ): void {
		$before = Store\list_commissions()['total'];
		$result = $this->submit( $data, $files );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $before, Store\list_commissions()['total'] );
		$this->assertSame( [], $this->kept() );
		$this->assertSame( [], SpamGuardStandIn::$asked, 'Or the next try would be a repeat.' );
	}

	public static function unwanted(): array {
		$php = "<?php echo 'hello';";

		return [
			'a script'                => [ 'wrong_file_type', [ 'hello.php' => $php ] ],
			'a script called a photo' => [ 'wrong_file_type', [ 'hello.jpg' => $php ] ],
			'two endings'             => [ 'wrong_file_type', [ 'hello.jpg.php' => self::GIF ] ],
			'a script called a PDF'   => [ 'wrong_file_type', [ 'hello.pdf' => $php ] ],
			'a zip called a PDF'      => [ 'wrong_file_type', [ 'hello.pdf' => "PK\x03\x04" . str_repeat( "\0", 60 ) ] ],
			'an SVG'                  => [ 'wrong_file_type', [ 'logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>' ] ],
			'a web page'              => [ 'wrong_file_type', [ 'logo.gif' => '<html><body>hello</body></html>' ] ],
			'one bad one of two'      => [
				'wrong_file_type',
				[
					'logo.gif' => self::GIF,
					'x.exe'    => 'MZ',
				],
			],
			'an empty one'            => [ 'file_not_received', [ 'logo.gif' => '' ] ],
			'one cut off'             => [ 'file_not_received', [ 'logo.gif' => UPLOAD_ERR_PARTIAL ] ],
			'too big for PHP'         => [ 'file_too_big', [ 'logo.gif' => UPLOAD_ERR_INI_SIZE ] ],
			'too many'                => [ 'too_many_files', array_fill_keys( [ 'a.gif', 'b.gif', 'c.gif', 'd.gif', 'e.gif', 'f.gif' ], self::GIF ) ],
			'a form without files'    => [ 'files_not_taken', [ 'logo.gif' => self::GIF ], [ 'files_key' => '' ] ],
			'a made up key'           => [ 'files_not_taken', [ 'logo.gif' => self::GIF ], [ 'files_key' => str_repeat( 'a', 32 ) ] ],
		];
	}

	public function test_too_big_is_judged_by_the_file_and_not_by_its_word(): void {
		add_filter( 'pkit_request_file_limits', fn ( array $l ): array => array_merge( $l, [ 'bytes' => 20 ] ) );
		$files            = $this->upload( [ 'logo.gif' => self::GIF ] );
		$files['size'][0] = 1;

		$result = $this->submit( [ 'files' => $files ] );

		$this->assertSame( 'file_too_big', $result->get_error_code() );
		$this->assertStringContainsString( 'logo.gif', $result->get_error_message() );
	}

	public function test_boxes_inside_boxes_are_not_followed(): void {
		$result = $this->submit(
			[
				'files' => [
					'name'     => [ 'a' => [ 'b' => 'logo.gif' ] ],
					'tmp_name' => [ 'a' => [ 'b' => '/etc/hosts' ] ],
					'error'    => [ 'a' => [ 'b' => 0 ] ],
				],
			]
		);

		$this->assertSame( 'file_not_received', $result->get_error_code() );
	}

	public function test_there_is_only_so_much_room(): void {
		add_filter( 'pkit_request_file_limits', fn ( array $l ): array => array_merge( $l, [ 'storage' => strlen( self::GIF ) + 10 ] ) );

		$this->assertIsArray( $this->submit( [], [ 'a.gif' => self::GIF ] ) );
		$this->assertTrue( Files\is_full() );
		$this->assertSame( 'file_storage_full', $this->submit( [], [ 'b.gif' => self::GIF ] )->get_error_code() );
		$this->assertCount( 1, $this->kept() );
	}

	public function test_spam_leaves_nothing_behind(): void {
		SpamGuardStandIn::$answer = new WP_Error( 'honeypot_failed', 'Submission rejected.' );

		$this->assertWPError( $this->submit( [ 'links' => 'example.com' ], [ 'cheap-pills.gif' => self::GIF ] ) );
		$this->assertSame( [], $this->kept() );

		$content = SpamGuardStandIn::$asked[0][0]['content'];
		$this->assertSame( "A logo for a bakery.\nhttps://example.com\ncheap-pills.gif", $content, 'Links and names are words too.' );
	}

	public function test_a_bot_that_fills_our_own_trap_leaves_nothing_behind(): void {
		$c = $this->submit( [ 'honeypot' => 'x' ], [ 'logo.gif' => self::GIF ] );

		$this->assertSame( 0, $c['id'] );
		$this->assertSame( [], $this->kept() );
	}

	public function test_files_go_if_the_request_cannot_be_saved(): void {
		global $wpdb;
		add_filter( 'query', fn ( string $sql ): string => str_starts_with( $sql, 'INSERT INTO `' . Store\table_name() ) ? 'SELECT 1 FROM no_such_table' : $sql );
		$wpdb->suppress_errors( true );
		$result = $this->submit( [], [ 'logo.gif' => self::GIF ] );
		$wpdb->suppress_errors( false );

		$this->assertSame( 'db_error', $result->get_error_code() );
		$this->assertSame( [], $this->kept() );
	}

	/** Through the front door, as a browser sends it. */
	public function test_all_of_them_are_kept_or_none(): void {
		$second = static function ( array $file ): array {
			if ( 'b.gif' === $file['name'] ) {
				$file['error'] = 'The disk is full.';
			}
			return $file;
		};
		add_filter( 'wp_handle_upload_prefilter', $second );
		add_filter( 'wp_handle_mock_upload_prefilter', $second );

		$result = $this->submit(
			[],
			[
				'a.gif' => self::GIF,
				'b.gif' => self::GIF,
			]
		);

		$this->assertWPError( $result );
		$this->assertSame( 'files_not_stored', $result->get_error_code() );
		$this->assertSame( [], $this->kept() );
	}

	public function test_the_route_takes_files_from_its_box(): void {
		$request = new WP_REST_Request( 'POST', '/producerkit/v1/commissions' );
		$request->set_body_params(
			[
				'name'        => 'Dana Rivers',
				'email'       => 'dana@example.com',
				'description' => 'A logo.',
				'links'       => 'example.com',
				'files_key'   => Files\form_key(),
			]
		);
		$request->set_file_params( [ 'files' => $this->upload( [ 'logo.gif' => self::GIF ] ) ] );

		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( [ 'https://example.com' ], $response->get_data()['links'] );
		$this->assertSame( 'logo.gif', $response->get_data()['files'][0]['name'] );
	}

	/* ── Opening one ──────────────────────────────────────────── */

	/** @dataProvider places */
	public function test_only_a_name_this_wrote_is_opened( string $name ): void {
		Files\prepare_folder();
		file_put_contents( $this->uploads . '/secret', 'x' );

		$this->assertSame( '', Files\path( [ 'file' => $name ] ) );
	}

	public static function places(): array {
		return [
			'up one'      => [ '../secret' ],
			'elsewhere'   => [ '/etc/hosts' ],
			'the guard'   => [ '.htaccess' ],
			'nothing'     => [ '' ],
			'not there'   => [ str_repeat( 'a', 40 ) ],
			'a line more' => [ "secret\n" ],
		];
	}

	/**
	 * Follow the link in the admin, as far as whatever it is refused with.
	 */
	private function refused( int $id, int $number, string $role, string $nonce_for ): string {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
		$_GET     = [
			'id' => (string) $id,
			'n'  => (string) $number,
		];
		$_REQUEST = $_GET + [ '_wpnonce' => wp_create_nonce( $nonce_for ) ];

		try {
			Files\serve();
		} catch ( WPDieException $e ) {
			return $e->getMessage();
		} finally {
			$_GET     = [];
			$_REQUEST = [];
		}

		return '';
	}

	/**
	 * The file that is asked for is not there, so that one which gets past both
	 * checks says so and does not end the run.
	 */
	public function test_opening_one_takes_both_the_right_person_and_the_right_link(): void {
		$id = (int) $this->submit( [], [ 'a.gif' => self::GIF ] )['id'];

		$this->assertStringContainsString( 'no longer here', $this->refused( $id, 7, 'editor', Files\ACTION . $id ) );
		$this->assertStringContainsString( 'do not have permission', $this->refused( $id, 7, 'author', Files\ACTION . $id ) );
		$this->assertStringContainsString( 'link you followed has expired', $this->refused( $id, 7, 'editor', Files\ACTION . ( $id + 1 ) ) );
	}

	public function test_pictures_open_and_anything_else_is_saved(): void {
		$picture = Files\headers_for(
			[
				'type' => 'image/png',
				'name' => 'logo.png',
			]
		);
		$pdf     = Files\headers_for(
			[
				'type' => 'application/pdf',
				'name' => 'a.pdf',
			]
		);
		$svg     = Files\headers_for(
			[
				'type' => 'image/svg+xml',
				'name' => 'a.svg',
			]
		);

		$this->assertStringStartsWith( 'inline;', $picture['Content-Disposition'] );
		$this->assertStringStartsWith( 'attachment;', $pdf['Content-Disposition'] );
		$this->assertStringStartsWith( 'attachment;', $svg['Content-Disposition'], 'Let in by a filter, and still not opened.' );
		$this->assertSame( 'nosniff', $picture['X-Content-Type-Options'] );
		$this->assertStringContainsString( 'sandbox', $picture['Content-Security-Policy'] );
	}

	public function test_a_name_cannot_write_a_header_of_its_own(): void {
		$header = Files\headers_for(
			[
				'type' => 'image/png',
				'name' => "é\"; x=\"\r\nSet-Cookie: a=b.png",
			]
		)['Content-Disposition'];

		$this->assertDoesNotMatchRegularExpression( '/[\r\n]/', $header );
		$this->assertSame( 2, substr_count( $header, '"' ) );
		$this->assertStringContainsString( "filename*=UTF-8''%C3%A9", $header );
	}

	public function test_staff_can_delete_them_and_nobody_else_can(): void {
		$c     = $this->submit( [], [ 'logo.gif' => self::GIF ] );
		$route = new WP_REST_Request( 'DELETE', "/producerkit/v1/commissions/{$c['id']}/files" );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $route )->get_status() );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
		$this->assertSame( 403, rest_do_request( $route )->get_status() );
		$this->assertCount( 1, $this->kept() );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$response = rest_do_request( $route );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [], $response->get_data()['files'] );
		$this->assertSame( [], $this->kept() );
		$this->assertSame( 'Dana Rivers', Store\get( $c['id'] )['name'], 'The request itself stays.' );
	}

	/* ── Clearing up ──────────────────────────────────────────── */

	private function aged( string $status, int $days ): int {
		global $wpdb;
		$id = $this->submit( [], [ "{$status}.gif" => self::GIF ] )['id'];
		$wpdb->update(
			Store\table_name(),
			[
				'status'     => $status,
				// The database's clock, which is not always UTC.
				'updated_at' => $wpdb->get_var( $wpdb->prepare( 'SELECT DATE_SUB( CURRENT_TIMESTAMP, INTERVAL %d DAY )', $days ) ),
			],
			[ 'id' => $id ]
		);

		return $id;
	}

	public function test_files_go_once_nobody_is_working_on_the_request(): void {
		$gone = array_map( fn ( $s ) => $this->aged( $s, 91 ), [ 'new', 'quoted', 'declined', 'cancelled', 'complete' ] );
		$stay = [ $this->aged( 'accepted', 400 ), $this->aged( 'in_progress', 400 ), $this->aged( 'complete', 89 ) ];

		$this->assertSame( 5, Files\cleanup() );

		$left = fn ( int $id ): int => count( Files\of_row( Store\get( $id ) ) );
		$this->assertSame( [ 0, 0, 0, 0, 0 ], array_map( $left, $gone ) );
		$this->assertSame( [ 1, 1, 1 ], array_map( $left, $stay ) );
		$this->assertCount( 3, $this->kept() );
		$this->assertSame( 0, Files\cleanup(), 'And only once.' );
	}

	public function test_a_site_can_keep_them_for_good(): void {
		add_filter( 'pkit_request_file_limits', fn ( array $l ): array => array_merge( $l, [ 'days' => 0 ] ) );
		$this->aged( 'complete', 4000 );

		$this->assertSame( 0, Files\cleanup() );
		$this->assertCount( 1, $this->kept() );
	}

	public function test_clearing_up_is_scheduled_until_the_plugin_is_switched_off(): void {
		Files\unschedule_cleanup();
		Files\schedule_cleanup();
		$at = wp_next_scheduled( Files\CLEANUP_HOOK );
		Files\schedule_cleanup();

		$this->assertSame( '04:00', wp_date( 'H:i', (int) $at ) );
		$this->assertSame( $at, wp_next_scheduled( Files\CLEANUP_HOOK ) );

		\ProducerKit\deactivate();
		$this->assertFalse( wp_next_scheduled( Files\CLEANUP_HOOK ) );
		Files\schedule_cleanup();
	}

	/* ── The form, and what staff see ─────────────────────────── */

	private function form( string $attrs ): string {
		return do_blocks( "<!-- wp:producerkit/commission-form {$attrs} /-->" );
	}

	public function test_a_form_takes_links_unless_told_not_to_and_files_only_if_told(): void {
		$usual = $this->form( '' );
		$this->assertStringContainsString( 'name="links"', $usual );
		$this->assertStringNotContainsString( 'type="file"', $usual );
		$this->assertStringNotContainsString( Files\form_key(), $usual, 'Without the key, nobody can send one.' );

		$this->assertStringNotContainsString( 'name="links"', $this->form( '{"showLinks":false}' ) );

		$files = $this->form( '{"showFiles":true}' );
		$this->assertStringContainsString( 'accept=".jpg,.jpeg,.png,.gif,.webp,.pdf"', $files );
		$this->assertStringContainsString( Files\form_key(), $files );
		$this->assertStringContainsString( 'JPG, PNG, GIF, WEBP, PDF. Up to 5 files of', $files );
	}

	public function test_a_server_that_takes_no_uploads_offers_none(): void {
		add_filter( 'upload_size_limit', '__return_zero' );

		$this->assertStringNotContainsString( 'type="file"', $this->form( '{"showFiles":true}' ) );
	}

	/** Forty words were shown, and a quote sent on the strength of them. */
	public function test_staff_see_the_whole_request(): void {
		$brief = implode( ' ', array_fill( 0, 80, 'word' ) ) . ' and please, no bread puns.';
		$this->submit(
			[
				'description' => $brief,
				'links'       => 'example.com/like-this',
			],
			[ 'Old "logo" <b>.gif' => self::GIF ]
		);
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		ob_start();
		\ProducerKit\Commissions\Admin\render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'no bread puns.', $html );
		$this->assertStringContainsString( '>https://example.com/like-this</a>', $html );
		$this->assertStringContainsString( 'action=pkit_request_file', $html );
		$this->assertStringContainsString( 'pkit-delete-files', $html );
		$this->assertStringNotContainsString( '<b>.gif', $html );
		$this->assertStringNotContainsString( $this->kept()[0], $html );
	}
}
