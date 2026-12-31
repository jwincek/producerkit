<?php
/**
 * Limited editions: which numbered print went to which order.
 *
 * WooCommerce can count fifty prints down to none. What it can't say is that
 * this order's print is number 12, which is written on the print in pencil and
 * can't be given to anybody else.
 *
 * One rule keeps the two in step: an order holds as many numbers as it holds
 * stock. WooCommerce keeps that count on each order line, in `_reduced_stock`,
 * and changes it for a payment, a cancellation, a restocked refund or an edit.
 * Numbers follow it. A refund that doesn't put the print back in stock doesn't
 * free its number either, which is right: it is still out there.
 *
 * An edition belongs to whatever WooCommerce counts the stock of. That is one
 * size, for an edition of fifty at 11×14, or the whole product, for an edition
 * of fifty in any size.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\Editions;

use ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

/** How many there will ever be, on a product or on one of its sizes. */
const SIZE_META = '_pkit_edition_size';

/** Larger than anybody numbers by hand, and small enough to list. */
const MAX_SIZE = 5000;

const DB_VERSION = '1.0.0';
const OPTION     = 'pkit_editions_db_version';

add_action( 'plugins_loaded', __NAMESPACE__ . '\\maybe_create_table', 30 );
listen();

function listen(): void {
	add_action( 'woocommerce_reduce_order_stock', __NAMESPACE__ . '\\settle_order' );
	add_action( 'woocommerce_restore_order_stock', __NAMESPACE__ . '\\settle_order' );
	add_action( 'woocommerce_restock_refunded_item', __NAMESPACE__ . '\\settle_refund', 10, 4 );
	add_action( 'woocommerce_ajax_order_items_added', __NAMESPACE__ . '\\settle_added', 10, 2 );
	add_action( 'woocommerce_delete_order_item', __NAMESPACE__ . '\\release_item' );
	add_filter( 'woocommerce_duplicate_product_exclude_meta', __NAMESPACE__ . '\\not_on_a_copy' );
	add_filter( 'woocommerce_get_availability_text', __NAMESPACE__ . '\\availability_text', 10, 2 );
	add_filter( 'pkit_product_facts', __NAMESPACE__ . '\\fact_for_page', 10, 2 );
	add_action( 'woocommerce_order_item_meta_end', __NAMESPACE__ . '\\show_to_customer', 10, 4 );
}

/* ── Storage ──────────────────────────────────────────────── */

function table_name(): string {
	global $wpdb;
	return $wpdb->prefix . 'pkit_edition_numbers';
}

function maybe_create_table(): void {
	if ( get_option( OPTION ) !== DB_VERSION ) {
		create_table();
	}
}

/**
 * One row for each number that is gone.
 *
 * The key is what stops two people who pay in the same second being given the
 * same print. An order_id of 0 is one the maker says went some other way.
 */
function create_table(): void {
	global $wpdb;

	$table   = table_name();
	$charset = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE {$table} (
        product_id     BIGINT UNSIGNED NOT NULL,
        edition_number INT UNSIGNED    NOT NULL,
        order_id       BIGINT UNSIGNED NOT NULL DEFAULT 0,
        item_id        BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY  (product_id, edition_number),
        KEY item_id (item_id)
    ) {$charset};"
	);

	update_option( OPTION, DB_VERSION );
}

/* ── Asking about an edition ──────────────────────────────── */

/** How many are in this product's or size's own edition, or 0. */
function size( int $product_id ): int {
	return $product_id > 0 ? max( 0, (int) get_post_meta( $product_id, SIZE_META, true ) ) : 0;
}

/** The product or size whose edition a sale of this one is numbered from, or 0. */
function holder( \WC_Product $product ): int {
	$id = $product->managing_stock() ? (int) $product->get_stock_managed_by_id() : 0;

	return size( $id ) > 0 ? $id : 0;
}

/**
 * The numbers that are gone, and where to.
 *
 * @return array<int, array{order_id: int, item_id: int}> By number, lowest first.
 */
function gone( int $product_id ): array {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table, and a stale answer would give a number out twice.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT edition_number, order_id, item_id FROM %i WHERE product_id = %d ORDER BY edition_number', table_name(), $product_id ) );
	$gone = [];

	foreach ( $rows as $row ) {
		$gone[ (int) $row->edition_number ] = [
			'order_id' => (int) $row->order_id,
			'item_id'  => (int) $row->item_id,
		];
	}

	return $gone;
}

/** @return int[] The numbers still to be sold, lowest first. */
function left( int $product_id ): array {
	$size = size( $product_id );

	return $size > 0 ? array_values( array_diff( range( 1, $size ), array_keys( gone( $product_id ) ) ) ) : [];
}

/**
 * The numbers some order lines hold.
 *
 * @param int[] $item_ids
 * @return array<int, array{product_id: int, numbers: int[]}> By order line. One with none isn't in it.
 */
function held_by( array $item_ids ): array {
	global $wpdb;

	$item_ids = array_filter( array_map( 'intval', $item_ids ), static fn ( int $id ): bool => $id > 0 );

	if ( ! $item_ids ) {
		return [];
	}

	$places = implode( ', ', array_fill( 0, count( $item_ids ), '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Our own table; $places is only %d, once for each ID.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, edition_number, item_id FROM %i WHERE item_id IN ( {$places} ) ORDER BY edition_number", table_name(), ...$item_ids ) );
	$held = [];

	foreach ( $rows as $row ) {
		$held[ (int) $row->item_id ]['product_id'] = (int) $row->product_id;
		$held[ (int) $row->item_id ]['numbers'][]  = (int) $row->edition_number;
	}

	return $held;
}

/* ── Giving numbers out, and taking them back ─────────────── */

function settle_order( mixed $order ): void {
	if ( $order instanceof \WC_Order ) {
		settle( $order, $order->get_items(), true );
	}
}

/** Only ever takes back, as does an edit to a line that never had a number. */
function settle_refund( mixed $product_id, mixed $old_stock, mixed $new_stock, mixed $order ): void {
	if ( $order instanceof \WC_Order ) {
		settle( $order, $order->get_items(), false );
	}
}

/** Lines added on the order's own screen, where no payment happens to notice them. */
function settle_added( mixed $items, mixed $order ): void {
	if ( $order instanceof \WC_Order && is_array( $items ) ) {
		settle( $order, $items, true );
	}
}

/**
 * Give each line as many numbers as it holds stock, or take back what is over.
 *
 * Safe to run any number of times, which it is: WooCommerce fires more than
 * one of these for some changes.
 *
 * @param array<int, mixed> $items
 * @param bool              $is_sale Whether these lines are only now taking their
 *                                   stock. Otherwise one with no numbers is left
 *                                   without: it was sold before this was an
 *                                   edition, and the maker has counted it as gone.
 */
function settle( \WC_Order $order, array $items, bool $is_sale ): void {
	$items = array_filter( $items, static fn ( $item ): bool => $item instanceof \WC_Order_Item_Product );
	$held  = held_by( array_map( static fn ( \WC_Order_Item_Product $item ): int => $item->get_id(), $items ) );

	foreach ( $items as $item ) {
		$has    = $held[ $item->get_id() ]['numbers'] ?? [];
		$wanted = max( 0, (int) $item->get_meta( '_reduced_stock' ) );

		if ( count( $has ) > $wanted ) {
			take_back( $order, $held[ $item->get_id() ]['product_id'], array_slice( $has, $wanted ) );
			continue;
		}

		$product = count( $has ) < $wanted && ( $is_sale || $has ) ? $item->get_product() : null;
		$holder  = $product instanceof \WC_Product ? holder( $product ) : 0;

		if ( $holder ) {
			give( $order, $item, $holder, $wanted - count( $has ) );
		}
	}
}

/** The lowest numbers left. Whoever buys first gets the first. */
function give( \WC_Order $order, \WC_Order_Item_Product $item, int $holder, int $qty ): void {
	global $wpdb;

	$missing = $qty;

	foreach ( left( $holder ) as $number ) {
		if ( $missing < 1 ) {
			return;
		}

		// Somebody else's payment can have had it since the list was read. The
		// key then refuses the row, and the next number is tried.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$missing -= (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( product_id, edition_number, order_id, item_id ) VALUES ( %d, %d, %d, %d )', table_name(), $holder, $number, $order->get_id(), $item->get_id() ) );
	}

	if ( $missing > 0 ) {
		$order->add_order_note(
			sprintf(
				/* translators: 1: product name, 2: how many are in the edition. */
				__( 'There is no edition number left for %1$s. All %2$s are taken, so more were sold than exist.', 'producerkit' ),
				ShopLink\plain( $item->get_name() ),
				number_format_i18n( size( $holder ) )
			)
		);
	}
}

/** @param int[] $numbers */
function take_back( \WC_Order $order, int $holder, array $numbers ): void {
	global $wpdb;

	foreach ( $numbers as $number ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete(
			table_name(),
			[
				'product_id'     => $holder,
				'edition_number' => $number,
			],
			'%d'
		);
	}

	$order->add_order_note(
		sprintf(
			/* translators: 1: edition numbers, such as "No. 12 of 50". 2: product name. */
			__( '%1$s of %2$s can be sold again.', 'producerkit' ),
			label( $numbers, size( $holder ) ),
			ShopLink\plain( get_the_title( $holder ) )
		)
	);
}

/**
 * A line taken off an order. Deleting a whole order doesn't come through here,
 * and shouldn't: its prints were sent, and are still numbered.
 */
function release_item( mixed $item_id ): void {
	global $wpdb;

	if ( (int) $item_id > 0 ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( table_name(), [ 'item_id' => (int) $item_id ], '%d' );
	}
}

/* ── What the maker sets ──────────────────────────────────── */

/**
 * Make this product or size an edition, or change the one it has.
 *
 * Sets the stock count too, on the object only: whoever called this is about
 * to save it. Two counts of the same prints, both kept by hand, would drift.
 *
 * @param string $size_typed How many there will be. Empty for no edition.
 * @param string $gone_typed Numbers that went some other way: "1-7, 12".
 * @return string[] What couldn't be done, in words for the maker.
 */
function save( \WC_Product $product, string $size_typed, string $gone_typed ): array {
	$id         = $product->get_id();
	$old        = size( $id );
	$size_typed = trim( $size_typed );
	$size       = ctype_digit( $size_typed ) ? (int) $size_typed : 0;
	$problems   = [];

	if ( '' !== $size_typed && ( ! ctype_digit( $size_typed ) || $size > MAX_SIZE ) ) {
		/* translators: %s: the largest edition allowed. */
		return [ sprintf( __( 'The edition was not changed. Its size has to be a whole number, up to %s.', 'producerkit' ), number_format_i18n( MAX_SIZE ) ) ];
	}

	if ( $size < 1 && $old < 1 ) {
		return [];
	}

	$gone = gone( $id );
	$sold = array_filter( $gone, static fn ( array $row ): bool => $row['order_id'] > 0 );

	// It is written on the ones that are sold.
	if ( $sold && $size !== $old ) {
		/* translators: %s: how many are in the edition. */
		$problems[] = sprintf( __( 'This is still an edition of %s. The size can’t change once one has sold, because it is written on that print.', 'producerkit' ), number_format_i18n( $old ) );
		$size       = $old;
	}

	if ( $size < 1 ) {
		set_elsewhere( $id, [] );
		$product->delete_meta_data( SIZE_META );

		return [];
	}

	$elsewhere = parse( $gone_typed );

	if ( null === $elsewhere ) {
		$problems[] = __( 'The numbers already gone were not changed. Write them like this: 1-7, 12.', 'producerkit' );
		$elsewhere  = array_keys( array_diff_key( $gone, $sold ) );
	}

	$beyond = array_filter( $elsewhere, static fn ( int $number ): bool => $number > $size );

	if ( $beyond ) {
		/* translators: 1: edition numbers, 2: how many are in the edition. */
		$problems[] = sprintf( __( 'Left out %1$s, because there are only %2$s in the edition.', 'producerkit' ), ranges( $beyond ), number_format_i18n( $size ) );
	}

	$on_orders = array_intersect( $elsewhere, array_keys( $sold ) );

	if ( $on_orders ) {
		/* translators: %s: edition numbers. */
		$problems[] = sprintf( __( 'Left out %s, which an order already has.', 'producerkit' ), ranges( $on_orders ) );
	}

	set_elsewhere( $id, array_diff( $elsewhere, $beyond, $on_orders ) );

	$product->update_meta_data( SIZE_META, (string) $size );
	$product->set_manage_stock( true );
	$product->set_backorders( 'no' );
	$product->set_stock_quantity( $size - count( gone( $id ) ) );

	if ( 'yes' !== get_option( 'woocommerce_manage_stock', 'yes' ) ) {
		$problems[] = __( 'No numbers will be given out yet, because WooCommerce isn’t counting stock. Turn on “Enable stock management” under WooCommerce → Settings → Products → Inventory.', 'producerkit' );
	}

	return $problems;
}

/**
 * Note the numbers that went some other way than through an order.
 *
 * @param int[] $numbers
 */
function set_elsewhere( int $product_id, array $numbers ): void {
	global $wpdb;

	$table = table_name();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
	$wpdb->delete(
		$table,
		[
			'product_id' => $product_id,
			'order_id'   => 0,
		],
		'%d'
	);

	foreach ( array_chunk( $numbers, 500 ) as $some ) {
		$rows = implode( ', ', array_map( static fn ( int $number ): string => $wpdb->prepare( '( %d, %d )', $product_id, $number ), $some ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Each pair in $rows was prepared on the line above.
		$wpdb->query( "INSERT IGNORE INTO {$table} ( product_id, edition_number ) VALUES {$rows}" );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Give an order line other numbers: somebody asked for number 7, or the one
 * that came out of the drawer wasn't the next in line.
 *
 * @return string What went wrong, or '' when nothing did.
 */
function change( \WC_Order_Item_Product $item, string $typed ): string {
	global $wpdb;

	$held   = held_by( [ $item->get_id() ] )[ $item->get_id() ] ?? null;
	$wanted = parse( $typed );

	if ( null === $held || $wanted === $held['numbers'] ) {
		return '';
	}

	if ( null === $wanted || count( $wanted ) !== count( $held['numbers'] ) ) {
		return sprintf(
			/* translators: %s: how many numbers are needed. */
			_n( 'The edition number was not changed. This line needs %s.', 'The edition numbers were not changed. This line needs %s of them, such as 12, 13.', count( $held['numbers'] ), 'producerkit' ),
			number_format_i18n( count( $held['numbers'] ) )
		);
	}

	$holder = $held['product_id'];
	$gone   = gone( $holder );
	$new    = array_values( array_diff( $wanted, $held['numbers'] ) );
	$old    = array_values( array_diff( $held['numbers'], $wanted ) );
	$said   = '';

	foreach ( $new as $number ) {
		if ( $number > size( $holder ) || ( $gone[ $number ]['order_id'] ?? 0 ) > 0 ) {
			/* translators: %s: an edition number. */
			return sprintf( __( 'The edition numbers were not changed. No. %s is already taken, or isn’t in the edition.', 'producerkit' ), number_format_i18n( $number ) );
		}
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
	foreach ( $new as $i => $number ) {
		// One that was kept back, and has now been sold.
		$wpdb->delete(
			table_name(),
			[
				'product_id'     => $holder,
				'edition_number' => $number,
				'order_id'       => 0,
			],
			'%d'
		);

		$moved = $wpdb->query( $wpdb->prepare( 'UPDATE IGNORE %i SET edition_number = %d WHERE product_id = %d AND edition_number = %d AND item_id = %d', table_name(), $number, $holder, $old[ $i ], $item->get_id() ) );

		if ( 1 !== $moved ) {
			/* translators: %s: an edition number. */
			$said = sprintf( __( 'No. %s was taken by another order a moment ago. Check the numbers and try again.', 'producerkit' ), number_format_i18n( $number ) );
			break;
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// Taking a number that was kept back frees one that wasn't.
	$product = wc_get_product( $holder );

	if ( $product instanceof \WC_Product && count( left( $holder ) ) !== (int) $product->get_stock_quantity() ) {
		wc_update_product_stock( $product, count( left( $holder ) ) );
	}

	return $said;
}

/**
 * Edition numbers as somebody would write them: "1-7, 12".
 *
 * @return int[]|null In order, each once. Null when it can't be read.
 */
function parse( string $typed ): ?array {
	$numbers = [];

	foreach ( preg_split( '/[\s,;]+/', trim( (string) preg_replace( '/\s*[-–—]\s*/u', '-', $typed ) ), -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
		if ( ! preg_match( '/^(\d{1,4})(?:-(\d{1,4}))?$/', $part, $ends ) ) {
			return null;
		}

		$from = (int) $ends[1];
		$to   = (int) ( $ends[2] ?? $from );

		if ( $from < 1 || $to < $from ) {
			return null;
		}

		array_push( $numbers, ...range( $from, $to ) );
	}

	$numbers = array_values( array_unique( $numbers ) );
	sort( $numbers );

	return $numbers;
}

/* ── In words ─────────────────────────────────────────────── */

/**
 * The other way round: "1–7, 12".
 *
 * @param int[] $numbers
 */
function ranges( array $numbers ): string {
	sort( $numbers );
	$runs = [];

	foreach ( $numbers as $number ) {
		$last = array_key_last( $runs );

		if ( null !== $last && $runs[ $last ][1] === $number - 1 ) {
			$runs[ $last ][1] = $number;
		} else {
			$runs[] = [ $number, $number ];
		}
	}

	return implode( ', ', array_map( static fn ( array $run ): string => $run[0] === $run[1] ? (string) $run[0] : "{$run[0]}–{$run[1]}", $runs ) );
}

/**
 * "No. 12 of 50", or "No. 12–14 of 50".
 *
 * @param int[] $numbers
 */
function label( array $numbers, int $size ): string {
	/* translators: 1: edition numbers, such as 12 or 12–14. 2: how many are in the edition. */
	return sprintf( __( 'No. %1$s of %2$s', 'producerkit' ), ranges( $numbers ), $size );
}

/** On the shop's page, where WooCommerce says "38 in stock". */
function availability_text( mixed $text, mixed $product = null ): mixed {
	$size = $product instanceof \WC_Product ? size( holder( $product ) ) : 0;

	if ( $size < 1 ) {
		return $text;
	}

	if ( ! $product->is_in_stock() ) {
		/* translators: %s: how many are in the edition. */
		return sprintf( __( 'Sold out. This was a limited edition of %s.', 'producerkit' ), number_format_i18n( $size ) );
	}

	// Whether to tell visitors how many are left is a setting of the shop's.
	if ( ! preg_match( '/\d/', (string) $text ) ) {
		/* translators: %s: how many are in the edition. */
		return sprintf( __( 'Limited edition of %s', 'producerkit' ), number_format_i18n( $size ) );
	}

	/* translators: 1: how many are in the edition, 2: how many haven't been sold. */
	return sprintf( __( 'Limited edition of %1$s, %2$s left', 'producerkit' ), number_format_i18n( $size ), number_format_i18n( (int) $product->get_stock_quantity() ) );
}

/** On the page of the catalog entry that is sold this way. */
function fact_for_page( mixed $facts, mixed $work_id = 0 ): mixed {
	$product = is_array( $facts ) ? ShopLink\product_for( (int) $work_id ) : null;
	$text    = $product ? summary( $product ) : '';

	return '' === $text ? $facts : $facts + [ __( 'Limited edition', 'producerkit' ) => $text ];
}

/**
 * How many there are: "50", or "8×10: 100, 11×14: 50" where each size has an
 * edition of its own. Empty when nothing about it is limited.
 */
function summary( \WC_Product $product ): string {
	if ( ! $product instanceof \WC_Product_Variable ) {
		$size = size( holder( $product ) );

		return $size > 0 ? number_format_i18n( $size ) : '';
	}

	$shared = size( holder( $product ) );
	$parts  = [];

	foreach ( editions_of( $product ) as $variation ) {
		if ( 'publish' === $variation->get_status() ) {
			/* translators: 1: a size or other option, such as 11×14. 2: how many are in its edition. */
			$parts[] = sprintf( __( '%1$s: %2$s', 'producerkit' ), choice( $variation ), number_format_i18n( size( $variation->get_id() ) ) );
		}
	}

	if ( $shared > 0 && ! $parts ) {
		return number_format_i18n( $shared );
	}

	return implode( ', ', $parts );
}

/**
 * The sizes of a product that have an edition of their own.
 *
 * @return \WC_Product[]
 */
function editions_of( \WC_Product_Variable $product ): array {
	$variations = array_filter( array_map( 'wc_get_product', $product->get_children() ) );

	return array_values( array_filter( $variations, static fn ( \WC_Product $variation ): bool => $variation->get_id() === holder( $variation ) ) );
}

/** What a buyer chooses to get this one: "11×14, Cotton Rag". */
function choice( \WC_Product $variation ): string {
	return ShopLink\plain( wc_get_formatted_variation( $variation, true, false ) );
}

/** On the order confirmation, the account page and the emails. */
function show_to_customer( mixed $item_id, mixed $item = null, mixed $order = null, mixed $plain_text = false ): void {
	$held = held_by( [ (int) $item_id ] )[ (int) $item_id ] ?? null;

	if ( null === $held ) {
		return;
	}

	/* translators: %s: edition numbers, such as "No. 12 of 50". */
	$text = sprintf( __( 'Limited edition: %s', 'producerkit' ), label( $held['numbers'], size( $held['product_id'] ) ) );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The first is a plain-text email, where an entity would be read as one.
	echo $plain_text ? "\n" . wp_strip_all_tags( $text ) : '<div class="pkit-edition">' . esc_html( $text ) . '</div>';
}

/**
 * A copy is another picture. Its numbers start again, and WooCommerce copies
 * the stock count but not what has been sold.
 */
function not_on_a_copy( mixed $keys ): array {
	return array_merge( (array) $keys, [ SIZE_META ] );
}
