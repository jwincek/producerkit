<?php
/**
 * The Make List screen, called the Print List where the trade prints.
 *
 * Plain forms, so it works without JavaScript and every button says what it
 * did after the page comes back.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\MakeListScreen;

use ProducerKit\WooCommerce\Certificates;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\MakeList;

defined( 'ABSPATH' ) || exit;

const PAGE_SLUG = 'producerkit-make-list';

/** Both the form's action and its nonce. */
const ACTION = 'pkit_make_list';

/** WooCommerce's own, held by administrators and shop managers. */
const CAPABILITY = 'edit_shop_orders';

add_action( 'admin_menu', __NAMESPACE__ . '\\register_page' );
add_action( 'admin_post_' . ACTION, __NAMESPACE__ . '\\handle' );

function register_page(): void {
	$name = MakeList\words()['menu'];

	add_submenu_page( 'producerkit', $name, $name, CAPABILITY, PAGE_SLUG, __NAMESPACE__ . '\\render' );
}

function url(): string {
	return admin_url( 'admin.php?page=' . PAGE_SLUG );
}

/* ── The buttons ──────────────────────────────────────────── */

function handle(): void {
	if ( ! current_user_can( CAPABILITY ) ) {
		wp_die( esc_html__( 'You are not allowed to change this list.', 'producerkit' ), '', [ 'response' => 403 ] );
	}

	check_admin_referer( ACTION );

	$did = act( wp_unslash( $_POST ) );

	// The way WordPress carries a message across a redirect.
	add_settings_error(
		ACTION,
		ACTION,
		esc_html( is_wp_error( $did ) ? $did->get_error_message() : $did ),
		is_wp_error( $did ) ? 'error' : 'success'
	);
	set_transient( 'settings_errors', get_settings_errors(), 30 );

	wp_safe_redirect( add_query_arg( 'settings-updated', 'true', url() ) );
	exit;
}

/**
 * Do what a button asked, and say what was done.
 *
 * @param array<string, mixed> $posted
 */
function act( array $posted ): string|\WP_Error {
	$do = sanitize_key( $posted['do'] ?? '' );

	if ( 'leave_off' === $do || 'put_back' === $do ) {
		$product_id = (int) ( $posted['product'] ?? 0 );

		if ( ! MakeList\leave_off( $product_id, 'leave_off' === $do ) ) {
			return new \WP_Error( 'pkit_no_product', __( 'That product no longer exists.', 'producerkit' ) );
		}

		return sprintf(
			'leave_off' === $do
				/* translators: %s: product name. */
				? __( '%s is left off this list from now on. You can put it back at the bottom of the page.', 'producerkit' )
				/* translators: %s: product name. */
				: __( '%s is back on this list.', 'producerkit' ),
			get_the_title( $product_id )
		);
	}

	if ( 'made' !== $do && 'again' !== $do ) {
		return new \WP_Error( 'pkit_unknown', __( 'Nothing was saved.', 'producerkit' ) );
	}

	$done = MakeList\record(
		array_map( 'intval', explode( ',', (string) ( $posted['items'] ?? '' ) ) ),
		(int) ( $posted['shown'] ?? 0 ),
		(int) ( $posted['qty'] ?? 0 ),
		'made' === $do
	);

	if ( is_wp_error( $done ) ) {
		return $done;
	}

	$words = MakeList\words();

	return sprintf(
		/* translators: 1: "Printed" or "To print", 2: how many, 3: what. */
		__( '%1$s: %2$d × %3$s', 'producerkit' ),
		'made' === $do ? $words['made'] : $words['to_do'],
		$done['count'],
		$done['name']
	);
}

/* ── The screen ───────────────────────────────────────────── */

function render(): void {
	if ( ! current_user_can( CAPABILITY ) ) {
		return;
	}

	$words = MakeList\words();
	$list  = MakeList\read();
	?>
	<div class="wrap pkit-make">
		<h1 class="wp-heading-inline"><?php echo esc_html( $words['menu'] ); ?></h1>
		<?php if ( $list['to_do'] ) : ?>
			<button type="button" class="page-title-action" onclick="window.print()"><?php esc_html_e( 'Print this page', 'producerkit' ); ?></button>
		<?php endif; ?>
		<hr class="wp-header-end">

		<?php settings_errors( ACTION ); ?>

		<p class="pkit-make__intro">
			<?php esc_html_e( 'Everything in your paid WooCommerce orders, added up. An order leaves this page when you mark it Completed in WooCommerce.', 'producerkit' ); ?>
			<?php render_harvest_link(); ?>
		</p>

		<?php if ( $list['beyond'] ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				printf(
					/* translators: 1: number of orders read, 2: number of orders not read. */
					esc_html__( 'This counts your %1$s oldest open orders. %2$s newer ones are not included.', 'producerkit' ),
					esc_html( number_format_i18n( MakeList\MAX_ORDERS ) ),
					esc_html( number_format_i18n( $list['beyond'] ) )
				);
				?>
			</p></div>
		<?php endif; ?>

		<h2><?php render_heading( $words['to_do'], $list['to_do'] ); ?></h2>
		<?php
		if ( $list['to_do'] ) {
			render_table( $list['to_do'], $words, 'made' );
		} else {
			echo '<p>' . esc_html( $words['nothing'] ) . '</p>';
		}
		render_held( $list['held'] );
		?>

		<?php if ( $list['made'] ) : ?>
			<div class="pkit-make__made">
				<h2><?php render_heading( $words['waiting'], $list['made'] ); ?></h2>
				<?php if ( $list['ready'] ) : ?>
					<p>
						<?php
						esc_html_e( 'Ready to send:', 'producerkit' );
						echo ' ';
						render_orders( $list['ready'] );
						?>
					</p>
				<?php endif; ?>
				<?php render_table( $list['made'], $words, 'again' ); ?>
			</div>
		<?php endif; ?>

		<?php render_left_off(); ?>
	</div>

	<style>
	.pkit-make table { max-width: 70em; }
	.pkit-make td { vertical-align: middle; }
	.pkit-make__picture { width: 60px; }
	.pkit-make__picture img { display: block; width: 60px; height: 60px; object-fit: cover; }
	.pkit-make td.pkit-make__count { width: 5em; font-size: 1.4em; font-weight: 600; }
	.pkit-make__name { font-size: 1.1em; font-weight: 600; }
	.pkit-make__done { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
	.pkit-make__done input[type="number"] { width: 5em; }
	.pkit-make__off { margin-top: 2em; }
	.pkit-make__off form { display: inline; }
	@media screen and (max-width: 782px) {
		.pkit-make thead { display: none; }
		.pkit-make tr { display: grid; grid-template-columns: 76px 1fr; }
		.pkit-make td, .pkit-make td.pkit-make__count { width: auto; font-size: inherit; }
		.pkit-make__count::before { content: attr(data-label) ": "; font-weight: 400; }
		.pkit-make td:nth-child(n+3) { grid-column: 2; }
	}
	@media print {
		#adminmenumain, #wpadminbar, #wpfooter, #screen-meta-links, .notice, .settings-error,
		.pkit-make .page-title-action, .pkit-make__intro, .pkit-make__act, .pkit-make__made, .pkit-make__off, .pkit-make .button-link { display: none !important; }
		#wpcontent, #wpbody-content { margin: 0 !important; padding: 0 !important; }
		.pkit-make table { max-width: none; border: 1px solid #000; }
		.pkit-make tr { break-inside: avoid; }
		.pkit-make a { color: inherit; text-decoration: none; }
	}
	</style>
	<?php
}

/** Pre-orders are for pickup, on their own list by date. */
function render_harvest_link(): void {
	if ( ! function_exists( '\ProducerKit\PreOrder\Orders\get_harvest_list' )
		|| ! current_user_can( \ProducerKit\PreOrder\Orders\manage_cap() )
		|| ! \ProducerKit\PreOrder\Orders\get_harvest_list() ) {
		return;
	}

	printf(
		'%s <a href="%s">%s</a>',
		esc_html__( 'Pre-orders for pickup are on a list of their own:', 'producerkit' ),
		esc_url( admin_url( 'admin.php?page=producerkit-preorders&view=harvest' ) ),
		esc_html__( 'Harvest List', 'producerkit' )
	);
}

/** @param array<int, array> $rows */
function render_heading( string $words, array $rows ): void {
	$total = array_sum( array_column( $rows, 'count' ) );

	echo esc_html( $total ? $words . ' (' . number_format_i18n( $total ) . ')' : $words );
}

/**
 * @param array<int, array>     $rows
 * @param array<string, string> $words
 * @param string                $action What the button does: 'made' or 'again'.
 */
function render_table( array $rows, array $words, string $action ): void {
	?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Picture', 'producerkit' ); ?></span></th>
				<th scope="col"><?php esc_html_e( 'Item', 'producerkit' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'producerkit' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Orders', 'producerkit' ); ?></th>
				<th scope="col" class="pkit-make__act"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'producerkit' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $rows as $i => $row ) : ?>
				<?php $id = "pkit-make-{$action}-{$i}"; ?>
				<tr>
					<td class="pkit-make__picture"><?php echo $row['image'] ? wp_get_attachment_image( $row['image'], 'thumbnail', false, [ 'alt' => '' ] ) : ''; ?></td>
					<td>
						<span class="pkit-make__name" id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row['title'] ); ?></span>
						<?php foreach ( $row['options'] as $option ) : ?>
							<br><?php echo esc_html( $option ); ?>
						<?php endforeach; ?>
						<?php
						if ( 'made' === $action && $row['product_id'] && 'product' === get_post_type( $row['product_id'] ) ) {
							render_product_button( $row['product_id'], 'leave_off', __( 'Leave off this list', 'producerkit' ), $id );
						}
						?>
					</td>
					<td class="pkit-make__count" data-label="<?php esc_attr_e( 'Quantity', 'producerkit' ); ?>"><?php echo esc_html( number_format_i18n( $row['count'] ) ); ?></td>
					<td>
						<?php render_numbers( $row, $action ); ?>
						<?php render_orders( $row['orders'] ); ?>
						<?php if ( 'made' === $action && $row['since'] ) : ?>
							<br>
							<?php
							printf(
								/* translators: %s: a date. */
								esc_html__( 'Waiting since %s', 'producerkit' ),
								esc_html( wc_format_datetime( $row['since'] ) )
							);
							?>
						<?php endif; ?>
					</td>
					<td class="pkit-make__act"><?php render_count_form( $row, $words, $action, $id ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * What to write on them, and once they are made, the papers to send along.
 *
 * @param array<string, mixed> $row
 */
function render_numbers( array $row, string $action ): void {
	if ( ! $row['numbers'] ) {
		return;
	}

	echo '<strong>' . esc_html( Editions\label( $row['numbers'], Editions\size( $row['edition'] ) ) ) . '</strong><br>';

	if ( 'again' === $action ) {
		printf(
			'<a href="%s" target="_blank">%s</a><br>',
			esc_url( Certificates\url( $row['edition'], $row['numbers'] ) ),
			esc_html( _n( 'Print certificate', 'Print certificates', count( $row['numbers'] ), 'producerkit' ) )
		);
	}
}

/** @param array<int|string, array{number: string, url: string, count?: int}> $orders */
function render_orders( array $orders ): void {
	$first = true;

	foreach ( $orders as $order ) {
		echo $first ? '' : ', ';
		$first = false;

		printf(
			'<a href="%s">%s</a>',
			esc_url( $order['url'] ),
			/* translators: %s: order number. */
			esc_html( sprintf( __( '#%s', 'producerkit' ), $order['number'] ) )
		);

		// One each is the usual case, and doesn't need saying.
		if ( ( $order['count'] ?? 1 ) > 1 ) {
			echo esc_html( ' × ' . number_format_i18n( $order['count'] ) );
		}
	}
}

/**
 * How many, and the button. Made starts at all of them, which is a batch
 * coming off the press; again starts at one, which is a print that was spoiled.
 *
 * @param array<string, mixed>  $row
 * @param array<string, string> $words
 */
function render_count_form( array $row, array $words, string $action, string $name_id ): void {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pkit-make__done">
		<?php wp_nonce_field( ACTION, '_wpnonce', true ); ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( ACTION ); ?>">
		<input type="hidden" name="do" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="items" value="<?php echo esc_attr( implode( ',', $row['items'] ) ); ?>">
		<input type="hidden" name="shown" value="<?php echo esc_attr( (string) $row['count'] ); ?>">
		<label class="screen-reader-text" for="<?php echo esc_attr( $name_id ); ?>-qty"><?php esc_html_e( 'How many', 'producerkit' ); ?></label>
		<input type="number" name="qty" id="<?php echo esc_attr( $name_id ); ?>-qty" aria-describedby="<?php echo esc_attr( $name_id ); ?>" min="1" max="<?php echo esc_attr( (string) $row['count'] ); ?>" value="<?php echo esc_attr( (string) ( 'made' === $action ? $row['count'] : 1 ) ); ?>" required>
		<button type="submit" class="button<?php echo 'made' === $action ? ' button-primary' : ''; ?>" aria-describedby="<?php echo esc_attr( $name_id ); ?>"><?php echo esc_html( 'made' === $action ? $words['mark'] : $words['again'] ); ?></button>
	</form>
	<?php
}

function render_product_button( int $product_id, string $action, string $label, string $name_id ): void {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( ACTION, '_wpnonce', true ); ?>
		<input type="hidden" name="action" value="<?php echo esc_attr( ACTION ); ?>">
		<input type="hidden" name="do" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="product" value="<?php echo esc_attr( (string) $product_id ); ?>">
		<button type="submit" class="button-link" aria-describedby="<?php echo esc_attr( $name_id ); ?>"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

/** @param array{count: int, orders: array<int, array{number: string, url: string}>} $held */
function render_held( array $held ): void {
	if ( $held['count'] < 1 ) {
		return;
	}

	echo '<p>';
	echo esc_html(
		sprintf(
			/* translators: %s: number of items. */
			_n( 'Not counting %s item in an order that is on hold until it’s paid:', 'Not counting %s items in orders that are on hold until they’re paid:', $held['count'], 'producerkit' ),
			number_format_i18n( $held['count'] )
		)
	);
	echo ' ';
	render_orders( $held['orders'] );
	echo '</p>';
}

function render_left_off(): void {
	$products = MakeList\left_off();

	if ( ! $products ) {
		return;
	}
	?>
	<div class="pkit-make__off">
		<h2><?php esc_html_e( 'Left off this list', 'producerkit' ); ?></h2>
		<p><?php esc_html_e( 'Orders for these are still in WooCommerce. They are not counted here.', 'producerkit' ); ?></p>
		<ul>
			<?php foreach ( $products as $product ) : ?>
				<li>
					<span id="pkit-off-<?php echo esc_attr( (string) $product->ID ); ?>"><?php echo esc_html( get_the_title( $product ) ); ?></span>
					<?php render_product_button( $product->ID, 'put_back', __( 'Put back', 'producerkit' ), 'pkit-off-' . $product->ID ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}
