<?php
/**
 * Price Sheet: what is for sale at one place, ready to print.
 *
 * The site's name, the date, what there is with its price, and the place's
 * hours, payment options and a payment QR code. A farmer tapes it to the stand
 * each morning; an artist puts it on the table at a fair.
 */

declare(strict_types=1);

namespace ProducerKit\AvailabilityBoard\PriceSheet;

use ProducerKit\Core\Availability;
use ProducerKit\Core\Locations;
use ProducerKit\Core\Shop;
use ProducerKit\DefaultPages;

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function (): void {
		add_submenu_page(
			'producerkit',
			__( 'Price Sheet', 'producerkit' ),
			__( 'Price Sheet', 'producerkit' ),
			'edit_posts',
			'producerkit-price-sheet',
			__NAMESPACE__ . '\\render_page',
		);
	}
);

/**
 * What goes on the sheet for a place, by type of product.
 *
 * A stand has what was marked available today. Any other trade prices a piece
 * once and sells it until it has gone, so theirs also lists everything with a
 * price, by title under each type.
 *
 * @return array<int, array{label: string, items: array<int, array<string, mixed>>}>
 */
function groups( int $location_id ): array {
	// The same code path as the block and the ability.
	$request = new \WP_REST_Request( 'GET', '/producerkit/v1/board' );
	$request->set_param( 'status', 'abundant,available,limited' );
	$request->set_param( 'location', $location_id );

	$groups = \ProducerKit\AvailabilityBoard\REST\get_board( $request )->get_data()['groups'];

	if ( DefaultPages\sells_from_a_stand() ) {
		return $groups;
	}

	$groups = array_column( $groups, null, 'slug' );

	// Somebody else's shop has what was delivered to it, whatever has a price.
	if ( Availability\general_rows_apply_at( $location_id ) ) {
		$groups = with_priced( $groups, $location_id );
	}

	foreach ( $groups as &$group ) {
		usort( $group['items'], static fn ( array $a, array $b ): int => strnatcasecmp( $a['product_name'], $b['product_name'] ) );

		// Being listed says it is for sale. The word on a few of them would
		// suggest that the rest are not.
		foreach ( $group['items'] as &$item ) {
			$item['status'] = 'limited' === $item['status'] ? 'limited' : '';
		}
		unset( $item );
	}
	unset( $group );

	// By type, and then whatever has none.
	usort(
		$groups,
		static fn ( array $a, array $b ): int =>
			( 'other' === $a['slug'] ) <=> ( 'other' === $b['slug'] ) ?: strnatcasecmp( $a['label'], $b['label'] )
	);

	return $groups;
}

/**
 * The same groups, with everything that has a price and hasn't gone.
 *
 * @param array<string, array<string, mixed>> $groups By the type's slug.
 * @return array<string, array<string, mixed>>
 */
function with_priced( array $groups, int $location_id ): array {
	$listed = array_column( array_merge( ...array_column( $groups, 'items' ), ...[ [] ] ), 'product_id' );
	$said   = Availability\said_at( $location_id );
	$works  = get_posts(
		[
			'post_type'    => 'pkit_product',
			'post_status'  => 'publish',
			'has_password' => false,
			'post__not_in' => $listed,
			'numberposts'  => -1,
		]
	);

	foreach ( $works as $work ) {
		[ 'price' => $price, 'unit' => $unit ] = Shop\price_parts( $work->ID );

		if ( '' === $price || in_array( Shop\status_now( $work->ID, $said ), Availability\GONE, true ) ) {
			continue;
		}

		$types = get_the_terms( $work->ID, 'pkit_product_type' );
		$type  = is_array( $types ) ? $types[0] : null;
		$slug  = $type->slug ?? 'other';

		$groups[ $slug ]          ??= [
			'slug'  => $slug,
			'label' => $type->name ?? __( 'Other', 'producerkit' ),
			'items' => [],
		];
		$groups[ $slug ]['items'][] = [
			'product_id'    => $work->ID,
			'product_name'  => $work->post_title,
			'price'         => $price,
			'unit'          => $unit,
			'status'        => '',
			'quantity_note' => '',
		];
	}

	return $groups;
}

function render_page(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$locations = get_posts(
		[
			'post_type'   => 'pkit_location',
			'post_status' => 'publish',
			'numberposts' => 50,
			'orderby'     => 'title',
			'order'       => 'ASC',
		]
	);

	// Read-only location picker; no state change happens on GET.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$location_id = isset( $_GET['location_id'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['location_id'] ) ) : 0;

	// Only one of these: the sheet prints the title of whatever it is given.
	if ( ! in_array( $location_id, wp_list_pluck( $locations, 'ID' ), true ) ) {
		$location_id = Locations\main_id() ?: (int) ( $locations[0]->ID ?? 0 );
	}

	$groups          = groups( $location_id );
	$hours           = $location_id ? (string) get_post_meta( $location_id, '_pkit_hours', true ) : '';
	$address         = $location_id ? (string) get_post_meta( $location_id, '_pkit_address', true ) : '';
	$payment_methods = $location_id ? \ProducerKit\Core\Payments\get_payment_methods( $location_id ) : [];

	$qr_link = null;
	foreach ( $payment_methods as $method ) {
		if ( $method['is_link'] ) {
			$qr_link = $method;
			break;
		}
	}
	if ( $qr_link ) {
		wp_enqueue_script( 'pkit-qr' );
	}
	?>
	<div class="wrap pkit-price-sheet-admin">
		<h1>
			<?php esc_html_e( 'Price Sheet', 'producerkit' ); ?>
			<button type="button" class="page-title-action pkit-price-sheet__print" onclick="window.print()">
				<?php esc_html_e( 'Print', 'producerkit' ); ?>
			</button>
		</h1>

		<?php if ( count( $locations ) > 1 ) : ?>
			<form method="get" class="pkit-price-sheet__picker">
				<input type="hidden" name="page" value="producerkit-price-sheet">
				<label for="pkit-ps-location"><?php esc_html_e( 'Location:', 'producerkit' ); ?></label>
				<select name="location_id" id="pkit-ps-location" onchange="this.form.submit()">
					<?php foreach ( $locations as $location ) : ?>
						<option value="<?php echo (int) $location->ID; ?>" <?php selected( $location_id, $location->ID ); ?>>
							<?php echo esc_html( $location->post_title ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</form>
		<?php endif; ?>

		<div class="pkit-price-sheet" id="pkit-price-sheet">
			<header class="pkit-price-sheet__header">
				<h2 class="pkit-price-sheet__site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h2>
				<p class="pkit-price-sheet__date">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ), current_time( 'timestamp' ) ) ); ?>
					<?php if ( $location_id ) : ?>
						— <?php echo esc_html( get_the_title( $location_id ) ); ?>
					<?php endif; ?>
				</p>
				<?php if ( $hours ) : ?>
					<p class="pkit-price-sheet__hours"><?php echo esc_html( $hours ); ?></p>
				<?php endif; ?>
				<?php if ( $address ) : ?>
					<p class="pkit-price-sheet__address"><?php echo esc_html( $address ); ?></p>
				<?php endif; ?>
			</header>

			<?php if ( ! $groups && ! DefaultPages\sells_from_a_stand() && Availability\general_rows_apply_at( $location_id ) ) : ?>
				<p><?php esc_html_e( 'Nothing for sale has a price yet. Add one to each piece, and it will be listed here until it sells.', 'producerkit' ); ?></p>
			<?php elseif ( ! $groups ) : ?>
				<p><?php esc_html_e( 'Nothing is marked available here right now. Update that first, under ProducerKit → Availability.', 'producerkit' ); ?></p>
			<?php endif; ?>

			<?php foreach ( $groups as $group ) : ?>
				<section class="pkit-price-sheet__group">
					<h3><?php echo esc_html( $group['label'] ); ?></h3>
					<table>
						<tbody>
							<?php foreach ( $group['items'] as $item ) : ?>
								<tr>
									<?php $note = implode( ' — ', array_filter( [ $item['status'] ? Availability\status_label( $item['status'] ) : '', $item['quantity_note'] ] ) ); ?>
									<td class="pkit-price-sheet__product">
										<?php echo esc_html( $item['product_name'] ); ?>
										<?php if ( $note ) : ?>
											<span class="pkit-price-sheet__status<?php echo 'limited' === $item['status'] ? ' pkit-price-sheet__status--limited' : ''; ?>"><?php echo esc_html( $note ); ?></span>
										<?php endif; ?>
									</td>
									<td class="pkit-price-sheet__price">
										<?php echo esc_html( $item['price'] ); ?><?php echo $item['unit'] ? esc_html( ' / ' . $item['unit'] ) : ''; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</section>
			<?php endforeach; ?>

			<?php if ( $payment_methods ) : ?>
				<footer class="pkit-price-sheet__footer">
					<div class="pkit-price-sheet__payments">
						<h3><?php esc_html_e( 'We accept', 'producerkit' ); ?></h3>
						<p>
							<?php echo esc_html( implode( ' · ', array_column( $payment_methods, 'label' ) ) ); ?>
						</p>
					</div>
					<?php if ( $qr_link ) : ?>
						<div class="pkit-price-sheet__qr">
							<div
								class="pkit-price-sheet__qr-code"
								data-pkit-qr="<?php echo esc_attr( $qr_link['url'] ); ?>"
								data-pkit-qr-label="
								<?php
									printf(
										/* translators: %s: payment method label. */
										esc_attr__( 'QR code: pay with %s', 'producerkit' ),
										esc_attr( $qr_link['label'] ),
									);
								?>
								"
							></div>
							<p class="pkit-price-sheet__qr-caption">
								<?php
								printf(
									/* translators: %s: payment method label. */
									esc_html__( 'Scan to pay with %s', 'producerkit' ),
									esc_html( $qr_link['label'] ),
								);
								?>
							</p>
						</div>
					<?php endif; ?>
				</footer>
			<?php endif; ?>
		</div>
	</div>

	<style>
	.pkit-price-sheet {
		background: #fff;
		border: 1px solid #e5e7eb;
		border-radius: 8px;
		max-width: 46rem;
		margin-top: 1rem;
		padding: 2rem 2.5rem;
	}
	.pkit-price-sheet__header { text-align: center; margin-bottom: 1.5rem; }
	.pkit-price-sheet__site { font-size: 1.75rem; margin: 0 0 0.25rem; }
	.pkit-price-sheet__date { font-size: 1.05rem; margin: 0 0 0.25rem; }
	.pkit-price-sheet__hours,
	.pkit-price-sheet__address { color: #4b5563; margin: 0; }
	.pkit-price-sheet__group h3 {
		border-bottom: 2px solid #111827;
		padding-bottom: 0.25rem;
		margin: 1.25rem 0 0.25rem;
	}
	.pkit-price-sheet__group table { width: 100%; border-collapse: collapse; }
	.pkit-price-sheet__group td { padding: 0.3rem 0.25rem; border-bottom: 1px solid #f3f4f6; }
	.pkit-price-sheet__product { font-weight: 600; }
	.pkit-price-sheet__price { text-align: end; vertical-align: top; white-space: nowrap; }
	.pkit-price-sheet__status { color: #4b5563; font-weight: 400; margin-inline-start: 0.5rem; }
	.pkit-price-sheet__status--limited { color: #92400e; }
	.pkit-price-sheet__footer {
		display: flex;
		justify-content: space-between;
		align-items: center;
		gap: 1.5rem;
		margin-top: 1.75rem;
		border-top: 2px solid #111827;
		padding-top: 1rem;
	}
	.pkit-price-sheet__footer h3 { margin: 0 0 0.25rem; }
	.pkit-price-sheet__qr { text-align: center; }
	.pkit-price-sheet__qr-code { width: 8rem; }
	.pkit-price-sheet__qr-code svg { display: block; width: 100%; height: auto; }
	.pkit-price-sheet__qr-caption { font-size: 0.8125rem; color: #4b5563; margin: 0.25rem 0 0; }

	/* The page's margin, not the sheet's padding, so that page two has one. */
	@page { margin: 0.5in; }

	@media print {
		#adminmenumain, #wpadminbar, #wpfooter, .notice,
		.pkit-price-sheet-admin > h1, .pkit-price-sheet__picker { display: none !important; }
		#wpcontent, #wpbody-content { margin: 0 !important; padding: 0 !important; }
		.pkit-price-sheet { border: none; border-radius: 0; max-width: none; margin: 0; padding: 0; }
		.pkit-price-sheet__qr-code { width: 11rem; }
		.pkit-price-sheet__group h3 { break-after: avoid; }
		.pkit-price-sheet tr, .pkit-price-sheet__footer { break-inside: avoid; }
	}
	</style>
	<?php
}
