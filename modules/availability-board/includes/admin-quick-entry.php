<?php
/**
 * Availability Board admin quick-entry page.
 *
 * A dedicated admin page for the weekly "what's available" workflow.
 * Shows all published products in a table with status dropdowns
 * and quantity note fields. Saves via AJAX to the existing
 * REST availability endpoint.
 *
 * Accessible under the ProducerKit menu.
 */

declare(strict_types=1);

namespace ProducerKit\AvailabilityBoard\Admin;

use ProducerKit\AdminAssets;
use ProducerKit\Core\Availability;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\register_page' );

function register_page(): void {
	$hook = add_submenu_page(
		'producerkit',
		__( 'Update Availability', 'producerkit' ),
		__( 'Availability', 'producerkit' ),
		'edit_posts',
		'producerkit-availability',
		__NAMESPACE__ . '\\render_page',
	);

	AdminAssets\style( $hook, 'availability' );
	AdminAssets\script( $hook, 'availability', __NAMESPACE__ . '\\settings', [ 'wp-i18n' ] );
}

/** The row that speaks for each product now, by the product's ID. */
function current_rows(): array {
	$rows = [];
	foreach ( Availability\winners( Availability\get_all_current() ) as $row ) {
		$rows[ (int) $row->product_id ] = $row;
	}

	return $rows;
}

/**
 * What the screen's script needs to know. `lastWeek` is for Copy Last Week.
 *
 * @return array<string, mixed>
 */
function settings(): array {
	$last_week = new \stdClass();
	foreach ( current_rows() as $product_id => $row ) {
		$last_week->$product_id = [
			'status' => $row->status,
			'note'   => $row->quantity_note ?? '',
		];
	}

	return AdminAssets\rest() + [ 'lastWeek' => $last_week ];
}

function render_page(): void {
	// Get all published products grouped by type.
	$products = get_posts(
		[
			'post_type'   => 'pkit_product',
			'post_status' => 'publish',
			'numberposts' => 200,
			'orderby'     => 'title',
			'order'       => 'ASC',
		]
	);

	// Get current availability: for each product, the row that speaks for it.
	$by_product = current_rows();

	// Get locations for the location selector.
	$locations = get_posts(
		[
			'post_type'   => 'pkit_location',
			'post_status' => 'publish',
			'numberposts' => 50,
			'orderby'     => 'title',
			'order'       => 'ASC',
		]
	);

	$statuses = Availability\valid_statuses();
	$today    = current_time( 'Y-m-d' );
	?>
	<div class="wrap pkit-quick-entry">
		<h1><?php esc_html_e( 'Update Availability', 'producerkit' ); ?></h1>
		<p class="description">
			<?php esc_html_e( 'Set what\'s available this week. Changes take effect immediately on the site.', 'producerkit' ); ?>
		</p>

		<div class="pkit-quick-entry__toolbar">
			<label for="pkit-qe-location">
				<?php esc_html_e( 'Location:', 'producerkit' ); ?>
			</label>
			<select id="pkit-qe-location">
				<option value="0"><?php esc_html_e( 'All locations', 'producerkit' ); ?></option>
				<?php foreach ( $locations as $loc ) : ?>
					<option value="<?php echo (int) $loc->ID; ?>">
						<?php echo esc_html( $loc->post_title ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<label for="pkit-qe-date">
				<?php esc_html_e( 'Effective date:', 'producerkit' ); ?>
			</label>
			<input type="date" id="pkit-qe-date" value="<?php echo esc_attr( $today ); ?>">

			<button type="button" id="pkit-qe-copy-last" class="button">
				<?php esc_html_e( 'Copy Last Week', 'producerkit' ); ?>
			</button>

			<button type="button" id="pkit-qe-save-all" class="button button-primary" disabled>
				<?php esc_html_e( 'Save All Changes', 'producerkit' ); ?>
			</button>
			<span id="pkit-qe-status" class="pkit-quick-entry__save-status"></span>
		</div>

		<table class="wp-list-table widefat striped pkit-quick-entry__table">
			<thead>
				<tr>
					<th class="pkit-qe-col-thumb"></th>
					<th class="pkit-qe-col-product"><?php esc_html_e( 'Product', 'producerkit' ); ?></th>
					<th class="pkit-qe-col-type"><?php esc_html_e( 'Type', 'producerkit' ); ?></th>
					<th class="pkit-qe-col-status"><?php esc_html_e( 'Status', 'producerkit' ); ?></th>
					<th class="pkit-qe-col-note"><?php esc_html_e( 'Quantity Note', 'producerkit' ); ?></th>
					<th class="pkit-qe-col-current"><?php esc_html_e( 'Current', 'producerkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $products as $product ) :
					$pid      = $product->ID;
					$existing = $by_product[ $pid ] ?? null;
					$types    = get_the_terms( $pid, 'pkit_product_type' );
					$type_str = ( $types && ! is_wp_error( $types ) )
						? implode( ', ', wp_list_pluck( $types, 'name' ) )
						: '—';
					$thumb    = \ProducerKit\Core\Product_Images\thumbnail_url( $pid, 'thumbnail' );
					?>
					<tr class="pkit-qe-row" data-product-id="<?php echo (int) $pid; ?>">
						<td class="pkit-qe-col-thumb">
							<?php if ( $thumb ) : ?>
								<img src="<?php echo esc_url( $thumb ); ?>" alt="" class="pkit-qe-thumb">
							<?php else : ?>
								<span class="pkit-qe-thumb-placeholder">📷</span>
							<?php endif; ?>
						</td>
						<td class="pkit-qe-col-product">
							<strong><?php echo esc_html( $product->post_title ); ?></strong>
							<?php
								[ 'price' => $price, 'unit' => $unit ] = \ProducerKit\Core\Shop\price_parts( $pid );
							if ( $price ) :
								?>
								<span class="pkit-qe-price"><?php echo esc_html( $price ); ?>
								<?php
								if ( $unit ) {
									echo ' / ' . esc_html( $unit );
								}
								?>
								</span>
							<?php endif; ?>
						</td>
						<td class="pkit-qe-col-type">
							<span class="pkit-qe-type-label"><?php echo esc_html( $type_str ); ?></span>
						</td>
						<td class="pkit-qe-col-status">
							<select class="pkit-qe-status-select" data-original="<?php echo esc_attr( $existing->status ?? '' ); ?>">
								<option value=""><?php esc_html_e( '— Not listed —', 'producerkit' ); ?></option>
								<?php foreach ( $statuses as $s ) : ?>
									<option
										value="<?php echo esc_attr( $s ); ?>"
										<?php selected( $existing->status ?? '', $s ); ?>
									>
										<?php echo esc_html( Availability\status_label( (string) $s ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
						<td class="pkit-qe-col-note">
							<input
								type="text"
								class="pkit-qe-note-input"
								value="<?php echo esc_attr( $existing->quantity_note ?? '' ); ?>"
								data-original="<?php echo esc_attr( $existing->quantity_note ?? '' ); ?>"
								placeholder="<?php esc_attr_e( 'e.g. ~3 bunches left', 'producerkit' ); ?>"
							>
						</td>
						<td class="pkit-qe-col-current">
							<?php if ( $existing ) : ?>
								<span class="pkit-availability-badge pkit-availability-badge--<?php echo esc_attr( $existing->status ); ?>">
									<?php echo esc_html( Availability\status_label( (string) $existing->status ) ); ?>
								</span>
							<?php else : ?>
								<span class="pkit-qe-not-listed"><?php esc_html_e( 'Not listed', 'producerkit' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( empty( $products ) ) : ?>
			<p class="pkit-quick-entry__empty">
				<?php
				printf(
					wp_kses(
						/* translators: %s: URL of the "Add New Product" admin screen. */
						__( 'No products found. <a href="%s">Add your first product</a> to get started.', 'producerkit' ),
						[ 'a' => [ 'href' => [] ] ],
					),
					esc_url( admin_url( 'post-new.php?post_type=pkit_product' ) ),
				);
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}
