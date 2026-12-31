<?php
/**
 * Files a customer sends with a request: a photo, a logo, a page of notes.
 *
 * Anybody on the internet can send these, so they are handled as things a
 * stranger left at the door rather than as uploads to the site:
 *
 * - A request brings its files with it. There is no address that takes a file
 *   on its own, so there is nothing to use as free storage.
 * - Files are only taken when a form on the site offers it. The form carries a
 *   key, and without one a file is refused.
 * - Only pictures and PDFs, judged by what is in them and not by their name.
 * - They never join the Media Library. They sit in a folder of their own that
 *   the web server is told not to serve, under names nobody could guess, which
 *   covers a server that ignores being told.
 * - Only somebody who may read requests can open one, through serve() below.
 * - They go again once nobody is working on the request. See cleanup().
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Files;

use ProducerKit\Commissions\Store;

defined( 'ABSPATH' ) || exit;

/** The folder they are kept in, inside uploads. */
const FOLDER = 'producerkit-requests';

/** What both the address that opens a file and its nonce are called. */
const ACTION = 'pkit_request_file';

const CLEANUP_HOOK = 'pkit_request_files_cleanup';

add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\\serve' );
add_action( CLEANUP_HOOK, __NAMESPACE__ . '\\cleanup' );
add_action( 'init', __NAMESPACE__ . '\\schedule_cleanup', 20 );

/* ───────────────────────────────────────────────
 * What is allowed
 * ─────────────────────────────────────────────── */

/**
 * @return array{count: int, bytes: int, storage: int, days: int}
 */
function limits(): array {
	$defaults = [
		// How many files one request can bring.
		'count'   => 5,
		// How big each can be.
		'bytes'   => 10 * MB_IN_BYTES,
		// How much all of them together can take up on the server.
		'storage' => GB_IN_BYTES,
		// How long they are kept once nobody is working on the request. 0 keeps
		// them for good.
		'days'    => 90,
	];

	/**
	 * Filters how many files a request can bring, how big, and how long they stay.
	 *
	 * @param array{count: int, bytes: int, storage: int, days: int} $limits Sizes are in bytes.
	 */
	$limits = array_map( 'intval', array_merge( $defaults, (array) apply_filters( 'pkit_request_file_limits', $defaults ) ) );

	// The server has the last word, and its own message for this is a blank one.
	$limits['bytes'] = min( $limits['bytes'], (int) wp_max_upload_size() );

	return $limits;
}

/**
 * The most a whole request can weigh, or 0 when the server sets no limit.
 *
 * Past this PHP throws everything away, the customer's name included, and the
 * request looks like an empty form.
 */
function body_limit(): int {
	return (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
}

/**
 * The kinds of file taken, as WordPress lists them: endings, then type.
 *
 * No SVG, which can carry a script, and nothing a browser or a computer would
 * run. A client with a Photoshop file can send a link to it.
 *
 * @return array<string, string>
 */
function allowed_types(): array {
	/**
	 * Filters the kinds of file a request can bring.
	 *
	 * @param array<string, string> $types Endings, separated by a bar => MIME type.
	 */
	return (array) apply_filters(
		'pkit_request_file_types',
		[
			'jpg|jpeg' => 'image/jpeg',
			'png'      => 'image/png',
			'gif'      => 'image/gif',
			'webp'     => 'image/webp',
			'pdf'      => 'application/pdf',
		]
	);
}

/**
 * The endings, as a file box takes them: ".jpg,.jpeg,.png".
 */
function accept(): string {
	return '.' . implode( ',.', explode( '|', implode( '|', array_keys( allowed_types() ) ) ) );
}

/**
 * The same, for people: "JPG, PNG, GIF, WEBP, PDF".
 */
function kinds(): string {
	return strtoupper( implode( ', ', array_map( static fn ( string $endings ): string => explode( '|', $endings )[0], array_keys( allowed_types() ) ) ) );
}

/**
 * What a form that takes files carries, to show that it does.
 *
 * The same on every page and every day, so that a cached page still works. It
 * is not a secret from anybody who can see the form. It is there so that a site
 * whose forms do not take files does not take them either, however they arrive.
 */
function form_key(): string {
	return substr( hash_hmac( 'sha256', 'pkit-request-files', wp_salt( 'auth' ) ), 0, 32 );
}

/* ───────────────────────────────────────────────
 * Taking them in
 * ─────────────────────────────────────────────── */

/**
 * Look over the files that came with a request, without keeping any.
 *
 * @param mixed  $uploads What PHP gave for the form's file box.
 * @param string $key     The form's key.
 * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>|\WP_Error
 */
function check( mixed $uploads, string $key ): array|\WP_Error {
	$uploads = sent( $uploads );

	if ( ! $uploads ) {
		return [];
	}

	if ( ! hash_equals( form_key(), $key ) ) {
		return new \WP_Error( 'files_not_taken', __( 'This form does not take files. Please add a link to them instead.', 'producerkit' ) );
	}

	$limits = limits();

	if ( count( $uploads ) > $limits['count'] ) {
		return new \WP_Error( 'too_many_files', too_many( $limits['count'] ) );
	}

	$checked = [];
	foreach ( $uploads as $upload ) {
		$file = check_one( $upload, $limits['bytes'] );

		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$checked[] = $file;
	}

	if ( stored_bytes() + array_sum( array_column( $checked, 'size' ) ) > $limits['storage'] ) {
		return new \WP_Error( 'file_storage_full', __( 'We cannot take files just now. Please send a link to them instead.', 'producerkit' ) );
	}

	return $checked;
}

/**
 * PHP's own way of listing several files, turned into one entry each.
 *
 * A box left empty still arrives, as a file with no name.
 *
 * @return array<int, array{name: string, tmp_name: string, error: int}>
 */
function sent( mixed $uploads ): array {
	if ( ! is_array( $uploads ) || ! isset( $uploads['name'], $uploads['tmp_name'], $uploads['error'] ) ) {
		return [];
	}

	$files = [];
	foreach ( (array) $uploads['name'] as $i => $name ) {
		$tmp   = ( (array) $uploads['tmp_name'] )[ $i ] ?? '';
		$error = ( (array) $uploads['error'] )[ $i ] ?? UPLOAD_ERR_NO_FILE;

		// Boxes named to nest deeper than one level, which no form here has.
		if ( ! is_string( $name ) || ! is_string( $tmp ) || ! is_int( $error ) ) {
			$error = UPLOAD_ERR_EXTENSION;
			$name  = '';
			$tmp   = '';
		}

		if ( UPLOAD_ERR_NO_FILE !== $error ) {
			$files[] = [
				'name'     => $name,
				'tmp_name' => $tmp,
				'error'    => $error,
			];
		}
	}

	return $files;
}

/**
 * @param array{name: string, tmp_name: string, error: int} $upload
 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|\WP_Error
 */
function check_one( array $upload, int $most ): array|\WP_Error {
	$name = display_name( $upload['name'] );

	if ( in_array( $upload['error'], [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
		return new \WP_Error( 'file_too_big', too_big( $name, $most ) );
	}

	$size = UPLOAD_ERR_OK === $upload['error'] && is_file( $upload['tmp_name'] ) ? (int) filesize( $upload['tmp_name'] ) : 0;

	if ( $size < 1 ) {
		/* translators: %s: file name. */
		return new \WP_Error( 'file_not_received', sprintf( __( '%s did not arrive. Please try again.', 'producerkit' ), $name ) );
	}

	if ( $size > $most ) {
		return new \WP_Error( 'file_too_big', too_big( $name, $most ) );
	}

	$real = wp_check_filetype_and_ext( $upload['tmp_name'], $name, allowed_types() );

	// WordPress lets a PDF through when it cannot tell what it is, which is
	// also what a zip renamed to .pdf looks like.
	if ( ! $real['type'] || ( 'application/pdf' === $real['type'] && ! looks_like_pdf( $upload['tmp_name'] ) ) ) {
		return new \WP_Error( 'wrong_file_type', wrong_type( $name ) );
	}

	return [
		// A JPEG called .png is put right rather than refused.
		'name'     => $real['proper_filename'] ? $real['proper_filename'] : $name,
		'type'     => (string) $real['type'],
		'tmp_name' => $upload['tmp_name'],
		'error'    => UPLOAD_ERR_OK,
		'size'     => $size,
	];
}

function looks_like_pdf( string $path ): bool {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The start of a file PHP has just received, not an address.
	return str_contains( (string) file_get_contents( $path, false, null, 0, 1024 ), '%PDF-' );
}

/**
 * The customer's own name for it, for showing and never for a path.
 */
function display_name( string $name ): string {
	$name = sanitize_text_field( wp_basename( $name ) );

	if ( mb_strlen( $name ) > 100 ) {
		// The end says what kind of file it is.
		$name = mb_substr( $name, 0, 80 ) . '…' . mb_substr( $name, -15 );
	}

	return '' === $name ? __( 'A file', 'producerkit' ) : $name;
}

function too_many( int $most ): string {
	/* translators: %d: number of files. */
	return sprintf( _n( 'You can send %d file.', 'You can send up to %d files.', $most, 'producerkit' ), $most );
}

function too_big( string $name, int $most ): string {
	/* translators: 1: file name, 2: a size, e.g. "10 MB". */
	return sprintf( __( '%1$s is too big. Each file can be up to %2$s. For anything bigger, send a link.', 'producerkit' ), $name, size_format( $most ) );
}

function wrong_type( string $name ): string {
	/* translators: 1: file name, 2: kinds of file, e.g. "JPG, PNG, PDF". */
	return sprintf( __( 'We cannot take %1$s. You can send %2$s. For any other kind of file, send a link.', 'producerkit' ), $name, kinds() );
}

/**
 * Keep files that check() has passed.
 *
 * All of them or none: a request that says it has three pictures and has two
 * is worse than one that was sent again.
 *
 * @param array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
 * @return array<int, array{name: string, type: string, size: int, file: string}>|\WP_Error
 */
function store( array $files ): array|\WP_Error {
	if ( ! $files ) {
		return [];
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';

	if ( ! prepare_folder() ) {
		return not_stored();
	}

	$options = [
		'test_form'                => false,
		'mimes'                    => allowed_types(),
		// No ending, so that a server asked for one has no idea what it is.
		'unique_filename_callback' => static fn (): string => strtolower( wp_generate_password( 40, false ) ),
	];

	// As WordPress does in its own uploads controller: is_uploaded_file() can
	// only be true of a real request.
	if ( defined( 'DIR_TESTDATA' ) && DIR_TESTDATA ) {
		$options['action'] = 'wp_handle_mock_upload';
	}

	// Worked out first. folder() goes through the same filter, and asking for it
	// from inside would never come back.
	$folder = folder();
	$into   = static fn ( array $dirs ): array => array_merge(
		$dirs,
		[
			'path'   => $folder,
			'url'    => '',
			'subdir' => '',
		]
	);

	$stored = [];
	add_filter( 'upload_dir', $into );

	try {
		foreach ( $files as $file ) {
			$done = wp_handle_upload( $file, $options );

			if ( empty( $done['file'] ) ) {
				discard( $stored );
				return not_stored();
			}

			$stored[] = [
				'name' => $file['name'],
				'type' => (string) $done['type'],
				'size' => $file['size'],
				'file' => wp_basename( $done['file'] ),
			];
		}
	} finally {
		remove_filter( 'upload_dir', $into );
	}

	return $stored;
}

function not_stored(): \WP_Error {
	return new \WP_Error( 'files_not_stored', __( 'We could not save your files. Please try again, or send a link to them instead.', 'producerkit' ), [ 'status' => 500 ] );
}

/* ───────────────────────────────────────────────
 * Where they are kept
 * ─────────────────────────────────────────────── */

function folder(): string {
	return untrailingslashit( wp_upload_dir( null, false )['basedir'] ) . '/' . FOLDER;
}

/**
 * Make the folder, and tell the web server to keep out of it, before anything
 * is put there.
 */
function prepare_folder(): bool {
	$folder = folder();

	if ( ! wp_mkdir_p( $folder ) ) {
		return false;
	}

	$guards = [
		// Apache and LiteSpeed go by the first two. OpenLiteSpeed reads only
		// rewrite rules, which is what the third is for.
		'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [F,L]\n</IfModule>\n",
		'index.html' => '',
	];

	foreach ( $guards as $name => $contents ) {
		if ( file_exists( "{$folder}/{$name}" ) ) {
			continue;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		if ( ! ( new \WP_Filesystem_Direct( null ) )->put_contents( "{$folder}/{$name}", $contents, 0644 ) ) {
			return false;
		}
	}

	return true;
}

/**
 * How much room the files take up.
 */
function stored_bytes(): int {
	$total = 0;

	foreach ( glob( folder() . '/*' ) ?: [] as $path ) {
		$total += (int) filesize( $path );
	}

	return $total;
}

function is_full(): bool {
	$limits = limits();

	// Full enough that the next request might be turned away.
	return stored_bytes() + $limits['count'] * $limits['bytes'] > $limits['storage'];
}

/**
 * Where one of a request's files is, or '' when it is not there.
 */
function path( array $file ): string {
	$name = (string) ( $file['file'] ?? '' );

	// Only ever a name this wrote. Anything else came from somewhere else.
	if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $name ) || str_starts_with( $name, '.' ) ) {
		return '';
	}

	$path = folder() . '/' . $name;

	return is_file( $path ) ? $path : '';
}

/**
 * @param array<int, array<string, mixed>> $files
 */
function discard( array $files ): void {
	foreach ( $files as $file ) {
		$path = path( $file );

		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}
}

/**
 * A request's files, with where each is kept.
 *
 * For this file only. What everybody else gets from Store\to_public() has the
 * names and not the places.
 *
 * @return array<int, array<string, mixed>>
 */
function of_row( array $row ): array {
	$files = json_decode( (string) ( $row['files'] ?? '' ), true );

	return is_array( $files ) ? array_values( array_filter( $files, 'is_array' ) ) : [];
}

/**
 * Delete everything that came with one request, and say so on its row.
 */
function discard_for( array $row ): void {
	global $wpdb;

	discard( of_row( $row ) );
	$wpdb->update( Store\table_name(), [ 'files' => null ], [ 'id' => (int) $row['id'] ], [ '%s' ], [ '%d' ] );
}

/* ───────────────────────────────────────────────
 * Opening one
 * ─────────────────────────────────────────────── */

/**
 * The address a member of staff opens a file at.
 */
function url( int $id, int $number ): string {
	return add_query_arg(
		[
			'action'   => ACTION,
			'id'       => $id,
			'n'        => $number,
			'_wpnonce' => wp_create_nonce( ACTION . $id ),
		],
		admin_url( 'admin-post.php' )
	);
}

/**
 * Send one file to somebody who may read requests.
 */
function serve(): void {
	$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$number = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;

	check_admin_referer( ACTION . $id );

	if ( ! current_user_can( Store\manage_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to open this file.', 'producerkit' ), 403 );
	}

	$file = of_row( (array) Store\get( $id ) )[ $number ] ?? [];
	$path = path( $file );

	if ( '' === $path ) {
		wp_die( esc_html__( 'That file is no longer here.', 'producerkit' ), 404 );
	}

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	foreach ( headers_for( $file ) as $name => $value ) {
		header( "{$name}: {$value}" );
	}
	header( 'Content-Length: ' . filesize( $path ) );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Sent as it is read, where WP_Filesystem would hold all of it in memory first.
	readfile( $path );
	exit;
}

/**
 * How a browser is told to treat a file that a stranger sent.
 *
 * @return array<string, string>
 */
function headers_for( array $file ): array {
	$type    = (string) ( $file['type'] ?? '' );
	$picture = in_array( $type, [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ], true );
	$name    = (string) ( $file['name'] ?? '' );

	return [
		'Content-Type'            => '' === $type ? 'application/octet-stream' : $type,
		// Pictures open; anything else is saved. A PDF can hold a script, and
		// so might whatever a filter has let in.
		'Content-Disposition'     => sprintf(
			"%s; filename=\"%s\"; filename*=UTF-8''%s",
			$picture ? 'inline' : 'attachment',
			// Plain letters for anything too old to read the second one.
			preg_replace( '/[^A-Za-z0-9._ -]/', '_', remove_accents( $name ) ),
			rawurlencode( $name )
		),
		'X-Content-Type-Options'  => 'nosniff',
		'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
		'Cache-Control'           => 'private, no-store',
		'X-Robots-Tag'            => 'noindex',
	];
}

/* ───────────────────────────────────────────────
 * Clearing up
 * ─────────────────────────────────────────────── */

/**
 * Delete the files of requests nobody is working on any more.
 *
 * That is one that was finished, turned down or never answered, and has not
 * changed for a while. The request itself stays, with its words and its links.
 *
 * @return int How many requests lost their files.
 */
function cleanup(): int {
	global $wpdb;

	$days = limits()['days'];

	if ( $days < 1 ) {
		return 0;
	}

	$table = Store\table_name();
	// By the database's own clock, which is what stamps updated_at.
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, files FROM {$table}
			 WHERE files IS NOT NULL
			   AND status NOT IN ( 'accepted', 'in_progress' )
			   AND updated_at < DATE_SUB( CURRENT_TIMESTAMP, INTERVAL %d DAY )
			 LIMIT 200",
			$days
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	foreach ( (array) $rows as $row ) {
		discard_for( $row );
	}

	return count( (array) $rows );
}

/**
 * Safe to call on every load, and called on every load, so that switching the
 * module off and on again is enough to put it back.
 */
function schedule_cleanup(): void {
	if ( ! wp_next_scheduled( CLEANUP_HOOK ) ) {
		// Half an hour after the last of the other nightly jobs.
		wp_schedule_event( ( new \DateTimeImmutable( 'tomorrow 04:00', wp_timezone() ) )->getTimestamp(), 'daily', CLEANUP_HOOK );
	}
}

function unschedule_cleanup(): void {
	wp_clear_scheduled_hook( CLEANUP_HOOK );
}
