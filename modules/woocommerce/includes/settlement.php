<?php
/**
 * Settlement: how a request gets paid for.
 *
 * Both request types — pre-orders and commissions — can settle two ways:
 *
 *   direct  the default, and what the plugin did before WooCommerce was
 *           involved at all. Cash at the stand, a Venmo link, an invoice the
 *           maker sends. No money moves through the plugin.
 *   wc      the customer pays at WooCommerce checkout, and the request is
 *           marked settled when that order is paid.
 *
 * The columns live here rather than in the request modules because they only
 * mean anything when WooCommerce is installed. A site that never installs it
 * never grows them.
 *
 * Added with a guarded ALTER rather than dbDelta: dbDelta needs the whole
 * CREATE TABLE to diff against, which would mean this module holding a copy
 * of two schemas owned by other modules — and they would drift.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\Settlement;

defined( 'ABSPATH' ) || exit;

const DB_VERSION = '1.2.0';
const OPTION     = 'pkit_wc_settlement_db_version';

/** How a request is paid for. */
const DIRECT = 'direct';
const VIA_WC = 'wc';

/** Which part of a payment an order represents. One in between has its own name, such as 'stage-1'. */
const LEG_DEPOSIT = 'deposit';
const LEG_BALANCE = 'balance';

/**
 * The request tables that gain settlement columns.
 *
 * @return array<string, string> Key => fully-qualified table name.
 */
function tables(): array {
	$tables = [];

	if ( function_exists( '\ProducerKit\PreOrder\Orders\table_name' ) ) {
		$tables['preorder'] = \ProducerKit\PreOrder\Orders\table_name();
	}

	if ( function_exists( '\ProducerKit\Commissions\Store\table_name' ) ) {
		$tables['commission'] = \ProducerKit\Commissions\Store\table_name();
	}

	return $tables;
}

/**
 * Columns added to each request table.
 *
 * @return array<string, string> Column => definition.
 */
function columns(): array {
	return [
		'settlement'         => "VARCHAR(20) NOT NULL DEFAULT '" . DIRECT . "'",
		'wc_order_id'        => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
		'wc_product_id'      => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
		'settled_at'         => 'DATETIME DEFAULT NULL',

		// The balance leg. A request may be paid in two goes — a deposit now
		// and the rest at pickup — and the producer decides per pre-order
		// whether that second leg is taken in person or through a second
		// order, so both a link and a hand-marked settlement have to be
		// recordable.
		'deposit_due'        => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
		'balance_due'        => 'DECIMAL(10,2) NOT NULL DEFAULT 0.00',
		'balance_order_id'   => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
		'balance_settled_at' => 'DATETIME DEFAULT NULL',
		'balance_method'     => "VARCHAR(20) NOT NULL DEFAULT ''",

		// Why money that should have been asked for was not, for the producer
		// to read. In the row rather than a transient, because the order it
		// is about may be collected weeks from now.
		'payment_problem'    => "VARCHAR(255) NOT NULL DEFAULT ''",

		// Any payments between those two, as JSON: what each is called, what
		// it comes to, its order, and when and how it was paid. Null for a
		// request that has none, which is most of them.
		'stage_payments'     => 'TEXT DEFAULT NULL',
	];
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\\maybe_upgrade', 30 );

/**
 * Add any missing columns.
 *
 * Runs at priority 30, after the request modules have created their tables at
 * 20.
 *
 * Genuinely self-healing, which the version-option early return it used to
 * open with was not: a site that enabled the commissions module *after* this
 * one had already stamped the option got a commissions table with no
 * settlement columns and no way back, so every attach_order() failed silently
 * for good. The columns are the source of truth, not the option.
 *
 * The cost is one SHOW COLUMNS per table per request, which is why
 * has_column() reads them all at once and remembers.
 */
function maybe_upgrade(): void {
	foreach ( tables() as $table ) {
		add_columns( $table );
	}

	update_option( OPTION, DB_VERSION );
}

/**
 * Add the settlement columns to one table, skipping any that exist.
 *
 * MySQL 8 has no ADD COLUMN IF NOT EXISTS — only MariaDB does — so the
 * existence check has to be explicit.
 */
function add_columns( string $table ): void {
	global $wpdb;

	$added = false;

	foreach ( columns() as $column => $definition ) {
		if ( has_column( $table, $column ) ) {
			continue;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Identifiers and definitions are internal constants; neither can be parameterized.
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN {$column} {$definition}" );
		$added = true;
	}

	// The memoised answers describe the old shape.
	if ( $added ) {
		flush_column_cache();
	}
}

function has_column( string $table, string $column ): bool {
	global $wpdb;

	// Memoised per request, a whole table at a time. maybe_upgrade() asks
	// about every column on every page load, and asking one by one was
	// eighteen queries before a page had done anything.
	$cache = &column_cache();

	if ( ! array_key_exists( $table, $cache ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier.
		$cache[ $table ] = array_map( 'strval', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ) );
	}

	return in_array( $column, $cache[ $table ], true );
}

/**
 * Backing store for has_column()'s memoisation.
 *
 * A named holder rather than a static inside has_column(), so the cache can
 * be cleared when the table shape actually changes.
 *
 * @return array<string, string[]> Table => the columns it has.
 */
function &column_cache(): array {
	static $cache = [];
	return $cache;
}

/**
 * Forget the memoised column checks.
 *
 * Needed after add_columns() alters a table mid-request, and by the tests,
 * which create and drop tables between cases.
 */
function flush_column_cache(): void {
	$cache = &column_cache();
	$cache = [];
}

/* ───────────────────────────────────────────────
 * Reading and writing settlement state
 * ─────────────────────────────────────────────── */

/**
 * Resolve a request type to its table, or null if that module is off.
 */
function table_for( string $type ): ?string {
	return tables()[ $type ] ?? null;
}

/**
 * Make an order the one that settles a request.
 *
 * Not once the request is finished: nothing is "up front" any more by then.
 *
 * @param string $type     'preorder' or 'commission'.
 * @param int    $id       Request id.
 * @param int    $order_id WooCommerce order id.
 * @param int    $replaces The order it had when the caller looked, or 0.
 */
function attach_order( string $type, int $id, int $order_id, int $replaces = 0 ): bool {
	return attach( $type, $id, $order_id, $replaces, 'wc_order_id', 'settled_at', "'cancelled', 'complete', 'picked_up'" );
}

/**
 * Point a request at the order for one part of its payment.
 *
 * A customer can pay any order that exists, and paying one its request does
 * not point at settles nothing. So this refuses, and the caller throws its
 * order away, when something else got there first: another order, the money
 * itself, or the end of the request. All of it is asked in the WHERE clause,
 * because asking beforehand leaves time for the answer to change.
 *
 * @param string $column  Where the order goes.
 * @param string $settled What is no longer empty once that part is paid.
 * @param string $over    Statuses it is too late in, quoted for SQL.
 */
function attach( string $type, int $id, int $order_id, int $replaces, string $column, string $settled, string $over ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 || $order_id < 1 ) {
		return false;
	}

	$also = 'wc_order_id' === $column ? ", settlement = '" . VIA_WC . "'" : '';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table, columns and statuses are this file's own; values are bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET {$column} = %d{$also}
			 WHERE id = %d AND {$column} = %d AND {$settled} IS NULL AND status NOT IN ({$over})",
			$order_id,
			$id,
			$replaces
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return (int) $updated > 0;
}

/**
 * Remember the hidden product a commission is paid through, unless somebody
 * else has just made one.
 *
 * @param int $replaces The product it had when the caller looked, or 0.
 */
function attach_product( int $id, int $product_id, int $replaces = 0 ): bool {
	global $wpdb;

	$table = table_for( 'commission' );
	if ( null === $table || $id < 1 || $product_id < 1 ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
	return (int) $wpdb->update(
		$table,
		[ 'wc_product_id' => $product_id ],
		[
			'id'            => $id,
			'wc_product_id' => $replaces,
		]
	) > 0;
}

/**
 * Record that the money has actually arrived.
 *
 * @param string $method VIA_WC when an order was paid, DIRECT when somebody
 *                       handed the money over in person.
 */
function mark_settled( string $type, int $id, string $method = VIA_WC ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 ) {
		return false;
	}

	// Only the first settlement counts. on_paid() is hooked to both
	// `processing` and `completed`, so a normal payment followed by the maker
	// marking the order complete fires it twice — and without this the second
	// pass overwrote settled_at with the fulfilment time and re-fired
	// pkit_request_settled, so anything listening ran twice per payment.
	//
	// The NULL check lives in the WHERE clause rather than in a read-then-write
	// so two concurrent status transitions cannot both see it unset.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; values are bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET settled_at = %s, settlement = %s WHERE id = %d AND settled_at IS NULL",
			current_time( 'mysql', true ),
			DIRECT === $method ? DIRECT : VIA_WC,
			$id
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// Zero rows means it was already settled, which is success for the caller
	// and a signal to on_paid() that it has nothing further to do.
	return (int) $updated > 0;
}

/**
 * Record what this request takes now and what it leaves for later.
 *
 * Stored rather than recomputed because a product's deposit can be edited
 * after an order is placed, and the customer is owed the split they agreed
 * to, not the one the settings would produce today.
 */
function record_split( string $type, int $id, float $due_now, float $balance ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
	return false !== $wpdb->update(
		$table,
		[
			'deposit_due' => round( max( 0.0, $due_now ), 2 ),
			'balance_due' => round( max( 0.0, $balance ), 2 ),
		],
		[ 'id' => $id ]
	);
}

/**
 * Record the payments in between, before any of them is asked for.
 *
 * Only once. Asking for the first payment again must not forget what has
 * happened to these since.
 *
 * @param array<int, array{name: string, amount: float}> $stages
 */
function record_stages( string $type, int $id, array $stages ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 || ! $stages ) {
		return false;
	}

	$rows = array_map(
		static fn ( array $stage ): array => [
			'name'       => (string) $stage['name'],
			'amount'     => round( (float) $stage['amount'], 2 ),
			'order'      => 0,
			'settled_at' => null,
			'method'     => '',
		],
		array_values( $stages )
	);

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; values are bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	return (int) $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET stage_payments = %s WHERE id = %d AND stage_payments IS NULL",
			wp_json_encode( $rows ),
			$id
		)
	) > 0;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Read the payments in between from their column.
 *
 * @return array<string, array{name: string, amount: float, order: int, settled_at: ?string, method: string}> Keyed 'stage-1' and so on.
 */
function read_stages( ?string $stored ): array {
	$stages = [];

	foreach ( (array) json_decode( (string) $stored, true ) as $i => $stage ) {
		$stages[ 'stage-' . ( $i + 1 ) ] = $stage;
	}

	return $stages;
}

/**
 * Change what is known about one payment in between, unless it is too late to.
 *
 * They share a column. So this writes only if the whole of it, and the status,
 * are still as they were read, and otherwise reads them again and asks again.
 * That leaves no moment for the answer to change in, as in attach().
 *
 * @param string   $which  Such as 'stage-1'.
 * @param callable $change Given the payment and the request's status. Gives what
 *                         is different, or null to leave it alone.
 */
function change_stage( string $type, int $id, string $which, callable $change ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 ) {
		return false;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; values are bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	for ( $tries = 0; $tries < 10; $tries++ ) {
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT status, stage_payments FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$stages = read_stages( $row['stage_payments'] ?? null );
		$new    = isset( $stages[ $which ] ) ? $change( $stages[ $which ], (string) $row['status'] ) : null;

		if ( null === $new ) {
			return false;
		}

		$stages[ $which ] = array_merge( $stages[ $which ], $new );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET stage_payments = %s WHERE id = %d AND status = %s AND stage_payments = %s",
				wp_json_encode( array_values( $stages ) ),
				$id,
				$row['status'],
				$row['stage_payments']
			)
		);

		if ( $updated ) {
			return true;
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return false;
}

/**
 * Make an order the one that pays a payment in between.
 *
 * Not once the piece is finished: whatever is still owed by then is asked for
 * together.
 *
 * @param int $replaces The order it had when the caller looked, or 0.
 */
function attach_stage_order( string $type, int $id, string $which, int $order_id, int $replaces = 0 ): bool {
	return $order_id > 0 && change_stage(
		$type,
		$id,
		$which,
		static fn ( array $stage, string $status ): ?array => $replaces === $stage['order']
			&& null === $stage['settled_at']
			&& ! in_array( $status, [ 'cancelled', 'complete' ], true )
				? [ 'order' => $order_id ]
				: null
	);
}

/**
 * Record that a payment in between has been made. Only the first time counts.
 *
 * @param string $method VIA_WC or DIRECT, as for mark_balance_settled().
 */
function mark_stage_settled( string $type, int $id, string $which, string $method = VIA_WC ): bool {
	return change_stage(
		$type,
		$id,
		$which,
		static fn ( array $stage ): ?array => null === $stage['settled_at']
			? [
				'settled_at' => current_time( 'mysql', true ),
				'method'     => VIA_WC === $method ? VIA_WC : DIRECT,
			]
			: null
	);
}

/**
 * The order last raised for one part, or 0.
 *
 * @param array|null $split From get_split().
 * @param string     $which As PaymentParts\parts() names it.
 */
function order_id_for( ?array $split, string $which ): int {
	return (int) match ( $which ) {
		'now'   => $split['order_id'] ?? 0,
		'later' => $split['balance_order_id'] ?? 0,
		default => $split['stages'][ $which ]['order'] ?? 0,
	};
}

/**
 * Keep the reason a payment was not asked for.
 */
function record_problem( string $type, int $id, string $problem ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 ) {
		return false;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
	return false !== $wpdb->update( $table, [ 'payment_problem' => mb_substr( $problem, 0, 255 ) ], [ 'id' => $id ] );
}

/**
 * How many requests still under way have paid online, or been asked to.
 *
 * A finished commission counts for as long as something is owed on it. One
 * paid for all at once at the end has only the balance marked as settled,
 * whatever else there was to pay before that.
 *
 * Asked before the module is switched off, since that is what stops anybody
 * being told about them.
 *
 * @param string $type 'preorder' or 'commission'.
 */
function open_payments( string $type ): int {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || ! has_column( $table, 'stage_payments' ) ) {
		return 0;
	}

	// The two kinds share no status, so one list does for both.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier. Disabled rather than ignored because the interpolation sits on a different line from the call.
	return (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$table}
		 WHERE ( deposit_due + balance_due > 0 OR stage_payments IS NOT NULL ) AND (
			status IN ('pending', 'confirmed', 'ready', 'accepted', 'in_progress')
			OR ( status = 'complete' AND balance_settled_at IS NULL AND (
				( deposit_due > 0 AND settled_at IS NULL )
				OR balance_due > 0
				OR stage_payments LIKE '%\"settled_at\":null%'
			) )
		 )"
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Make an order the one that pays a request's balance.
 *
 * @param int $replaces The order it had when the caller looked, or 0.
 */
function attach_balance_order( string $type, int $id, int $order_id, int $replaces = 0 ): bool {
	return attach( $type, $id, $order_id, $replaces, 'balance_order_id', 'balance_settled_at', "'cancelled'" );
}

/**
 * Record that the balance has been paid.
 *
 * $method distinguishes the two routes the producer may take — 'wc' when a
 * second order was raised and paid, 'direct' when they took cash at the table
 * and said so. Both are settlements; only one of them WooCommerce knows about.
 *
 * Like mark_settled(), the NULL check lives in the WHERE clause so two
 * concurrent transitions cannot both claim the settlement, and a repeat call
 * reports false rather than overwriting the original time.
 */
function mark_balance_settled( string $type, int $id, string $method = VIA_WC ): bool {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 ) {
		return false;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; values are bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET balance_settled_at = %s, balance_method = %s
			 WHERE id = %d AND balance_settled_at IS NULL",
			current_time( 'mysql', true ),
			VIA_WC === $method ? VIA_WC : DIRECT,
			$id
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return (int) $updated > 0;
}

/**
 * The payment split recorded against one request.
 *
 * Returns null when the request is gone or its table never gained the balance
 * columns, so callers can tell "no balance owed" from "cannot answer".
 *
 * @return array{status: string, settlement: string, order_id: int, settled_at: ?string, deposit_due: float, balance_due: float, balance_order_id: int, balance_settled_at: ?string, balance_method: string, problem: string, stages: array<string, array>}|null
 */
function get_split( string $type, int $id ): ?array {
	global $wpdb;

	$table = table_for( $type );
	if ( null === $table || $id < 1 || ! has_column( $table, 'stage_payments' ) ) {
		return null;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; the id is bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT status, settlement, wc_order_id, settled_at, deposit_due, balance_due, balance_order_id, balance_settled_at, balance_method, payment_problem, stage_payments
			 FROM {$table} WHERE id = %d",
			$id
		),
		ARRAY_A
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( ! $row ) {
		return null;
	}

	return [
		'status'             => (string) $row['status'],
		'settlement'         => (string) $row['settlement'],
		'order_id'           => (int) $row['wc_order_id'],
		'settled_at'         => $row['settled_at'],
		'deposit_due'        => (float) $row['deposit_due'],
		'balance_due'        => (float) $row['balance_due'],
		'balance_order_id'   => (int) $row['balance_order_id'],
		'balance_settled_at' => $row['balance_settled_at'],
		'balance_method'     => (string) $row['balance_method'],
		'problem'            => (string) $row['payment_problem'],
		'stages'             => read_stages( $row['stage_payments'] ),
	];
}

/**
 * Find the request an order was raised for.
 *
 * @return array{type: string, id: int, leg: string}|null
 */
function find_by_order( int $order_id ): ?array {
	global $wpdb;

	if ( $order_id < 1 ) {
		return null;
	}

	foreach ( tables() as $type => $table ) {
		// A table whose upgrade did not land is skipped rather than queried.
		// The availability table taught this one: a schema that silently
		// failed to apply turns every later read into a database error.
		if ( ! has_column( $table, 'wc_order_id' ) ) {
			continue;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; the order id is bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
		$id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE wc_order_id = %d LIMIT 1", $order_id )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $id > 0 ) {
			return [
				'type' => $type,
				'id'   => $id,
				'leg'  => LEG_DEPOSIT,
			];
		}

		// The same order id cannot be both legs, so this is only reached when
		// the first lookup missed. A pre-order whose balance was taken through
		// a second order settles here.
		if ( ! has_column( $table, 'balance_order_id' ) ) {
			continue;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; the order id is bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
		$id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE balance_order_id = %d LIMIT 1", $order_id )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $id > 0 ) {
			return [
				'type' => $type,
				'id'   => $id,
				'leg'  => LEG_BALANCE,
			];
		}

		if ( ! has_column( $table, 'stage_payments' ) ) {
			continue;
		}

		// A quotation mark inside a name is escaped, so no name can look like this.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier; the order id is bound. Disabled rather than ignored because the interpolation sits on a different line from the call.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, stage_payments FROM {$table} WHERE stage_payments LIKE %s LIMIT 1",
				'%' . $wpdb->esc_like( '"order":' . $order_id . ',' ) . '%'
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $row ) {
			return [
				'type' => $type,
				'id'   => (int) $row['id'],
				'leg'  => (string) array_search( $order_id, array_map( static fn ( array $stage ): int => $stage['order'], read_stages( $row['stage_payments'] ) ), true ),
			];
		}
	}

	return null;
}
