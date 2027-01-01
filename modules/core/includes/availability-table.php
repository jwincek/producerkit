<?php
/**
 * Custom table: {prefix}_pkit_availability
 *
 * This is the shared, time-sensitive status layer. Each row represents:
 *   "Product X is [status] at Location Y as of [date]."
 *
 * Feature plugins (availability board, open or closed banner, pre-order builder)
 * all read/write this same table instead of maintaining their own state.
 */

declare(strict_types=1);

namespace ProducerKit\Core\Availability;

defined( 'ABSPATH' ) || exit;

/** Bumped whenever the schema changes, to trigger the self-heal below. */
const DB_VERSION = '1.0.1';

/** Statuses that say there is none to be had. */
const GONE = [ 'sold_out', 'unavailable' ];

/**
 * Re-run the schema when the stored version is behind.
 *
 * The RSVP and pre-order tables already self-heal this way. Availability did
 * not: it was created on activation only, and wrote pkit_availability_db_version
 * without anything ever reading it. That mattered once the schema was found to
 * be rejected outright by strict-mode MySQL — those sites have no table at all,
 * and without this they would need a manual deactivate/reactivate to get one.
 */
add_action(
	'plugins_loaded',
	function (): void {
		if ( get_option( 'pkit_availability_db_version' ) !== DB_VERSION ) {
			create_table();
		}
	},
	20
);

/**
 * Return the full table name with WP prefix.
 */
function table_name(): string {
	global $wpdb;
	return $wpdb->prefix . 'pkit_availability';
}

/**
 * Schema for the availability table.
 *
 * Separated from create_table() so the schema can be exercised against a
 * throwaway table name in tests without touching the live one.
 *
 * Note there is no DEFAULT on `notes`. MySQL forbids defaults on BLOB/TEXT
 * columns: on a non-strict server it drops the default with a warning, but
 * under STRICT_TRANS_TABLES — the default since MySQL 5.7 — the CREATE fails
 * outright and the table is never created. `notes` needs no default anyway,
 * since upsert() is the only writer and always supplies a value.
 *
 * @param string $table Fully-qualified table name.
 */
function schema_sql( string $table ): string {
	global $wpdb;

	$charset = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table} (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        product_id      BIGINT UNSIGNED NOT NULL,
        location_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
        status          VARCHAR(20)     NOT NULL DEFAULT 'available',
        quantity_note   VARCHAR(255)    NOT NULL DEFAULT '',
        effective_date  DATE            NOT NULL,
        expires_date    DATE            DEFAULT NULL,
        notes           TEXT            NOT NULL,
        created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_product_location (product_id, location_id),
        KEY idx_effective (effective_date),
        KEY idx_status (status)
    ) {$charset};";
}

function create_table(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( schema_sql( table_name() ) );

	update_option( 'pkit_availability_db_version', DB_VERSION );
}

/**
 * Valid status values — used for validation in REST and admin.
 *
 * @return string[]
 */
function valid_statuses(): array {
	return [ 'abundant', 'available', 'limited', 'sold_out', 'unavailable' ];
}

/**
 * What a status is called, in the site's language.
 *
 * The only place a status becomes words. Until #101 there were eleven others,
 * each building the label from the slug with ucfirst( str_replace( '_', ' ' ) )
 * — which produces English and can never be translated. So on a translated
 * site every availability badge stayed in English: the board, the product
 * card, the badge block, the product page, the admin columns and the
 * dashboard. The Fresh Sheet alone had a translated version, and nothing else
 * used it.
 *
 * bin/validate-config.php now fails the build on the slug-building pattern,
 * because an enumerated fix of eleven sites is what produced eleven sites.
 */
function status_label( string $status ): string {
	return match ( $status ) {
		'abundant'    => __( 'Abundant', 'producerkit' ),
		'available'   => __( 'Available', 'producerkit' ),
		'limited'     => __( 'Limited', 'producerkit' ),
		'sold_out'    => __( 'Sold out', 'producerkit' ),
		'unavailable' => __( 'Unavailable', 'producerkit' ),
		default       => $status,
	};
}

/* ───────────────────────────────────────────────
 * CRUD helpers
 * ─────────────────────────────────────────────── */

/**
 * Upsert an availability record.
 *
 * If a row already exists for the same product + location + effective_date,
 * it will be updated. Otherwise a new row is inserted.
 *
 * @param array{
 *     product_id:     int,
 *     location_id?:   int,
 *     status:         string,
 *     quantity_note?: string,
 *     effective_date: string,
 *     expires_date?:  string|null,
 *     notes?:         string,
 * } $data
 * @return int|false  Row ID on success, false on failure.
 */
function upsert( array $data ): int|false {
	global $wpdb;

	$table = table_name();

	if ( ! in_array( $data['status'] ?? '', valid_statuses(), true ) ) {
		return false;
	}

	$existing = $wpdb->get_var(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
			"SELECT id FROM {$table}
         WHERE product_id = %d AND location_id = %d AND effective_date = %s
         LIMIT 1",
			(int) $data['product_id'],
			(int) ( $data['location_id'] ?? 0 ),
			$data['effective_date'],
		)
	);

	$row = [
		'product_id'     => (int) $data['product_id'],
		'location_id'    => (int) ( $data['location_id'] ?? 0 ),
		'status'         => $data['status'],
		'quantity_note'  => sanitize_text_field( $data['quantity_note'] ?? '' ),
		'effective_date' => $data['effective_date'],
		'expires_date'   => $data['expires_date'] ?? null,
		'notes'          => sanitize_textarea_field( $data['notes'] ?? '' ),
	];

	$formats = [ '%d', '%d', '%s', '%s', '%s', '%s', '%s' ];

	if ( $existing ) {
		$wpdb->update( $table, $row, [ 'id' => (int) $existing ], $formats, [ '%d' ] );
		return (int) $existing;
	}

	$wpdb->insert( $table, $row, $formats );
	return $wpdb->insert_id ? (int) $wpdb->insert_id : false;
}

/**
 * Every row about a product that has begun and not expired, replaced or not.
 *
 * @return object[]
 */
function applying_rows( int $product_id, int $location_id = 0 ): array {
	global $wpdb;

	$table = table_name();
	$today = current_time( 'Y-m-d' );

	$where = $wpdb->prepare(
		'product_id = %d AND effective_date <= %s AND (expires_date IS NULL OR expires_date >= %s)',
		$product_id,
		$today,
		$today,
	);

	if ( $location_id > 0 ) {
		$where .= ' AND ' . location_clause( $location_id );
	}

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The interpolated fragments are $wpdb->prepare() output.
	return (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE {$where}" );
}

/**
 * What is said about a product now: one row for each place, or the one that
 * counts at a location.
 *
 * @return object[] The newest word first, so a caller wanting one reads [0].
 */
function get_current( int $product_id, int $location_id = 0 ): array {
	$rows = applying_rows( $product_id, $location_id );
	$rows = $location_id > 0 ? winners( $rows ) : in_force( $rows );
	usort( $rows, __NAMESPACE__ . '\\compare_precedence' );

	return $rows;
}

/**
 * Current availability as anyone may read it, for the public route and ability.
 *
 * Both take whatever product ID a caller supplies. Work that isn't published
 * gets the same empty answer as work with no availability, so counting through
 * IDs doesn't show what is being prepared.
 *
 * @return object[]
 */
function get_public( int $product_id = 0, int $location_id = 0 ): array {
	if ( $product_id < 1 ) {
		return get_all_current( $location_id, true );
	}

	$product = get_post( $product_id );

	if ( ! $product instanceof \WP_Post
		|| 'pkit_product' !== $product->post_type
		|| 'publish' !== $product->post_status
		|| '' !== (string) $product->post_password
	) {
		return [];
	}

	return get_current( $product_id, $location_id );
}

/**
 * The newest word on each product for somebody standing at one place: what is
 * said about that place, and where nothing is, what is said anywhere. So a
 * shop running out doesn't take a print off the studio's list, and an original
 * that sold on the shop's wall does come off it.
 *
 * @return array<int, string> Product ID => status.
 */
function said_at( int $location_id ): array {
	$said = [];

	// The place is read last, so it replaces the others.
	foreach ( array_unique( [ 0, $location_id ] ) as $place ) {
		foreach ( winners( get_all_current( $place ) ) as $row ) {
			$said[ (int) $row->product_id ] = (string) $row->status;
		}
	}

	return $said;
}

/**
 * What is said about every published product now: one row for each place, or
 * the one that counts at a location.
 *
 * @param int  $location_id Only what applies at this location; 0 for all.
 * @param bool $public_only Leave out products behind a password.
 * @return object[]
 */
function get_all_current( int $location_id = 0, bool $public_only = false ): array {
	global $wpdb;

	$table = table_name();
	$today = current_time( 'Y-m-d' );
	$where = $location_id > 0 ? 'AND ' . location_clause( $location_id, 'a.location_id' ) : '';

	if ( $public_only ) {
		$where .= " AND p.post_password = ''";
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized. $where is $wpdb->prepare() output and a literal. Disabled rather than ignored because the interpolation sits inside a multi-line string.
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.*, p.post_title AS product_name
         FROM {$table} a
         INNER JOIN {$wpdb->posts} p ON p.ID = a.product_id AND p.post_type = 'pkit_product' AND p.post_status = 'publish'
         WHERE a.effective_date <= %s
           AND (a.expires_date IS NULL OR a.expires_date >= %s)
           {$where}
         ORDER BY a.status ASC, p.post_title ASC",
			$today,
			$today,
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return $location_id > 0 ? winners( $rows ) : in_force( $rows );
}

/**
 * Delete a single availability row.
 */
function delete_row( int $id ): bool {
	global $wpdb;
	return (bool) $wpdb->delete( table_name(), [ 'id' => $id ], [ '%d' ] );
}

/**
 * Delete availability rows referencing a product or location that is
 * being permanently deleted, so the table never holds orphaned rows.
 *
 * Runs on before_delete_post (permanent delete only, not trash —
 * trashed posts can be restored, so their rows are kept).
 */
function on_post_delete( int $post_id, \WP_Post $post ): void {
	global $wpdb;

	if ( $post->post_type === 'pkit_product' ) {
		$wpdb->delete( table_name(), [ 'product_id' => $post_id ], [ '%d' ] );
	} elseif ( $post->post_type === 'pkit_location' ) {
		// location_id = 0 means "all locations" — only exact matches are orphans.
		$wpdb->delete( table_name(), [ 'location_id' => $post_id ], [ '%d' ] );
	}
}

add_action( 'before_delete_post', __NAMESPACE__ . '\\on_post_delete', 10, 2 );

/* ───────────────────────────────────────────────
 * Expiration cleanup (WP-Cron)
 * ─────────────────────────────────────────────── */

/**
 * Does a general availability row apply at this location?
 *
 * A row with location_id 0 means "generally available", and for a producer's
 * own places that is the whole point: if honey is available, it is available
 * at your stand and at the market you run.
 *
 * It is not true of somebody else's shop. A retailer carries what you
 * delivered to them and nothing else, so a general row is no evidence at all
 * that they have it. Rendering one made a shop stocking four things list
 * eleven — which reads as a mistake to anyone who has been in, and it is the
 * one screen a customer might act on by driving there.
 */
function general_rows_apply_at( int $location_id ): bool {
	$type = (string) get_post_meta( $location_id, '_pkit_location_type', true );

	/**
	 * Filters whether "available everywhere" reaches this location.
	 *
	 * @param bool   $applies Whether general rows are shown here.
	 * @param int    $location_id Location post ID.
	 * @param string $type    The location's type.
	 */
	return (bool) apply_filters( 'pkit_general_rows_apply_at', 'retailer' !== $type, $location_id, $type );
}

/**
 * The SQL condition selecting the rows that apply at one location.
 *
 * The only place that turns general_rows_apply_at() into SQL. Until #98 there
 * were three: get_for_location() applied the rule, the availability board
 * hardcoded the version from before #53 — so a board on a retailer's page
 * listed everything the producer makes — and get_current() matched the
 * location exactly, so at the producer's own stand a product marked
 * "available everywhere I sell" disappeared. Three answers to one question.
 *
 * @param string $column The column to test, as the caller's query names it.
 *                       A literal chosen in code, never input — and checked,
 *                       since it is interpolated into a prepare() format.
 */
function location_clause( int $location_id, string $column = 'location_id' ): string {
	global $wpdb;

	if ( ! preg_match( '/^[a-z_]+(\.[a-z_]+)?$/', $column ) ) {
		$column = 'location_id';
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $column is a validated identifier above; the location is bound.
	$clause = general_rows_apply_at( $location_id )
		? $wpdb->prepare( "( {$column} = %d OR {$column} = 0 )", $location_id )
		: $wpdb->prepare( "{$column} = %d", $location_id );
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return (string) $clause;
}

/**
 * Whether row $a beats row $b as the statement about one product.
 *
 * The most recent statement wins, so a correction made today replaces last
 * week's. On the same day, a statement about this specific place beats a
 * general one. After that, the one written last.
 *
 * The availability board used to pick by best status instead — its display
 * order — so a product marked sold out this morning kept showing last week's
 * "abundant". Display order and precedence are different questions; this
 * answers only the second.
 *
 * @return int Negative when $a wins, positive when $b wins.
 */
function compare_precedence( object $a, object $b ): int {
	$rank = static fn ( object $row ): array => [
		(string) ( $row->effective_date ?? '' ),
		(int) ( $row->location_id ?? 0 ),
		(int) ( $row->id ?? $row->availability_id ?? 0 ),
	];

	return $rank( $b ) <=> $rank( $a );
}

/**
 * The rows that win among those sharing a key, in the order they came.
 *
 * @param array<int, object>         $rows
 * @param callable( object ): string $key
 * @return array<string, object>
 */
function best_by( array $rows, callable $key ): array {
	$best = [];

	foreach ( $rows as $row ) {
		$name = $key( $row );
		if ( ! isset( $best[ $name ] ) || compare_precedence( $row, $best[ $name ] ) < 0 ) {
			// Out and in again, so it stands where the winner stood.
			unset( $best[ $name ] );
			$best[ $name ] = $row;
		}
	}

	return $best;
}

/**
 * One row per product: the one that wins.
 *
 * For a question with one answer, such as what the board shows. Filter by
 * status afterwards, never before: with this morning's "sold out" filtered
 * away, last week's "abundant" would win.
 *
 * @param array<int, object> $rows
 * @return array<int, object>
 */
function winners( array $rows ): array {
	return array_values( best_by( $rows, static fn ( object $row ): string => (string) $row->product_id ) );
}

/**
 * One row per product and place: what still holds.
 *
 * A row stays in the table after a newer one replaces it. A newer word about
 * everywhere replaces what was said about a place too, if it reaches there;
 * see general_rows_apply_at().
 *
 * @param array<int, object> $rows
 * @return array<int, object>
 */
function in_force( array $rows ): array {
	$key  = static fn ( object $row, ?int $place = null ): string => $row->product_id . '|' . ( $place ?? (int) $row->location_id );
	$best = best_by( $rows, $key );

	return array_values(
		array_filter(
			$best,
			static function ( object $row ) use ( $best, $key ): bool {
				$everywhere = $best[ $key( $row, 0 ) ] ?? null;

				return ! $everywhere
					|| compare_precedence( $row, $everywhere ) <= 0
					|| ! general_rows_apply_at( (int) $row->location_id );
			}
		)
	);
}

/**
 * Everything currently available at one location.
 *
 * The inverse of get_current(), which answers "where is this product". A shop
 * page needs the other direction: what is on the shelf here.
 *
 * Rows marked "available everywhere" are included for a producer's own places
 * and excluded for a retailer — see general_rows_apply_at().
 *
 * @param int  $location_id      Location post ID.
 * @param bool $include_sold_out Whether to keep sold-out rows, which a "we
 *                               had this last week" list may want and a
 *                               "walk here now" list does not.
 * @return array<int, object> Rows joined to their product, newest first.
 */
function get_for_location( int $location_id, bool $include_sold_out = false ): array {
	if ( $location_id < 1 ) {
		return [];
	}

	$rows = get_all_current( $location_id, true );

	if ( ! $include_sold_out ) {
		$rows = to_be_had( $rows );
	}

	usort(
		$rows,
		static fn ( object $a, object $b ): int => [ $b->effective_date, $a->product_name ] <=> [ $a->effective_date, $b->product_name ]
	);

	return $rows;
}

/**
 * Without what has sold out or isn't offered.
 *
 * @param array<int, object> $rows What counts, already chosen.
 * @return array<int, object>
 */
function to_be_had( array $rows ): array {
	return array_values( array_filter( $rows, static fn ( object $row ): bool => ! in_array( $row->status, GONE, true ) ) );
}

/**
 * Which locations currently have this product.
 *
 * The "stocked by" view: a customer looking at a jar of wildflower honey
 * wants to know which shop to walk to.
 *
 * @return array<int, object> Rows with location_id and status.
 */
function get_locations_for_product( int $product_id, bool $include_sold_out = false ): array {
	if ( $product_id < 1 ) {
		return [];
	}

	$rows = applying_rows( $product_id );
	$out  = [];

	foreach ( array_unique( array_map( 'intval', array_column( $rows, 'location_id' ) ) ) as $place ) {
		if ( $place < 1 ) {
			continue;
		}

		// What is said here: about this place, or about everywhere since.
		$reaches = general_rows_apply_at( $place );
		$here    = winners(
			array_filter(
				$rows,
				static fn ( object $row ): bool => (int) $row->location_id === $place || ( $reaches && ! (int) $row->location_id )
			)
		);

		$row              = clone $here[0];
		$row->location_id = (string) $place;
		$out[]            = $row;
	}

	if ( ! $include_sold_out ) {
		$out = to_be_had( $out );
	}

	usort( $out, __NAMESPACE__ . '\\compare_precedence' );

	return $out;
}

/**
 * Purge expired availability rows.
 *
 * Deletes any row where expires_date is in the past.
 * Called daily via WP-Cron (pkit_availability_cleanup).
 *
 * @return int Number of rows deleted.
 */
function purge_expired(): int {
	global $wpdb;

	$table = table_name();
	$today = current_time( 'Y-m-d' );

	$count = (int) $wpdb->query(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
			"DELETE FROM {$table} WHERE expires_date IS NOT NULL AND expires_date < %s",
			$today,
		)
	);

	if ( $count > 0 ) {
		do_action( 'pkit_availability_expired_purged', $count );
	}

	return $count;
}

add_action( 'pkit_availability_cleanup', __NAMESPACE__ . '\\purge_expired' );

/**
 * Schedule the daily cleanup cron event.
 * Safe to call multiple times — only schedules if not already scheduled.
 */
function schedule_cleanup(): void {
	if ( ! wp_next_scheduled( 'pkit_availability_cleanup' ) ) {
		// wp_schedule_event() wants a true UTC epoch. Basing the calculation on
		// current_time( 'timestamp' ) produced a local-wall-clock epoch instead,
		// so the "03:00" cleanup actually ran gmt_offset hours away from 3am.
		// Resolving 'tomorrow 03:00' inside wp_timezone() and taking the real
		// timestamp gets 3am site-local, correctly expressed in UTC.
		$next_run = new \DateTimeImmutable( 'tomorrow 03:00', wp_timezone() );

		wp_schedule_event(
			$next_run->getTimestamp(),
			'daily',
			'pkit_availability_cleanup',
		);
	}
}

/**
 * Unschedule the cleanup cron event.
 */
function unschedule_cleanup(): void {
	$timestamp = wp_next_scheduled( 'pkit_availability_cleanup' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'pkit_availability_cleanup' );
	}
}
