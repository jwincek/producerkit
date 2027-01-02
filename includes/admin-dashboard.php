<?php
/**
 * ProducerKit admin dashboard.
 *
 * A single admin page that shows:
 *  - Active/registered modules with status indicators
 *  - Content counts for each CPT
 *  - Whether a location is open (if location-status module is active)
 *  - Quick links to relevant admin screens
 *
 * Hooked at the plugin root level, not inside a module,
 * because it needs visibility across all modules.
 */

declare(strict_types=1);

namespace ProducerKit\Admin;

use ProducerKit\AdminAssets;
use ProducerKit\Core\Availability;
use ProducerKit\Core\Locations;
use ProducerKit\Modules;

defined( 'ABSPATH' ) || exit;

// Priority 9, ahead of core's _add_post_type_submenus() at 10. Post types
// that attach here with show_in_menu => 'producerkit' are pushed into
// $submenu['producerkit'] by that callback, and WordPress links a top-level
// menu to $submenu[...][0] (wp-admin/menu-header.php). Registering later left
// Sources sitting at index 0, so clicking ProducerKit opened an empty Sources
// list and the dashboard could not be reached from the menu at all.
add_action( 'admin_menu', __NAMESPACE__ . '\\register_dashboard_page', 9 );

function register_dashboard_page(): void {
	$hook = add_menu_page(
		__( 'ProducerKit', 'producerkit' ),
		__( 'ProducerKit', 'producerkit' ),
		'edit_posts',
		// Page slug stays as-is: it is in admin URLs and is the parent slug
		// for five submenus. Only the display label and icon change.
		'producerkit',
		__NAMESPACE__ . '\\render_dashboard',
		'dashicons-store',
		// Sits with its own content types (26, 27) rather than above Posts.
		// add_menu_page() nudges by a fraction on collision, so landing on
		// Comments' 25 puts this directly beneath it rather than replacing it.
		25,
	);

	AdminAssets\style( $hook, 'dashboard' );

	// add_menu_page() registers the page callback but no submenu entry for
	// itself. Without this the dashboard is absent from $submenu entirely and
	// only reachable by typing its URL.
	add_submenu_page(
		'producerkit',
		__( 'ProducerKit Dashboard', 'producerkit' ),
		__( 'Dashboard', 'producerkit' ),
		'edit_posts',
		'producerkit',
		__NAMESPACE__ . '\\render_dashboard',
	);
}

function render_dashboard(): void {
	?>
	<div class="wrap pkit-dashboard">
		<h1 class="pkit-dashboard__title">
			<?php esc_html_e( 'ProducerKit', 'producerkit' ); ?>
			<span class="pkit-dashboard__version">v<?php echo esc_html( \ProducerKit\VERSION ); ?></span>
		</h1>
		<?php
		render_location();
		render_content();
		render_availability();
		render_gaps();
		render_modules();
		render_platform();
		\ProducerKit\DefaultPages\render_section();
		\ProducerKit\Styles\render_section();
		echo \ProducerKit\SampleData\get_dashboard_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_dashboard_html() escapes all output internally.
		?>
	</div>
	<?php
}

/** Whether the newest location is open. First, because it changes by the day. */
function render_location(): void {
	if ( ! \ProducerKit\is_module_active( 'location-status' ) ) {
		return;
	}

	$places = Locations\with_switch(
		[
			'numberposts' => 1,
			'orderby'     => 'date',
			'order'       => 'DESC',
		]
	);
	if ( ! $places ) {
		return;
	}

	$place        = $places[0];
	$is_open      = Locations\is_open( $place->ID );
	$message      = get_post_meta( $place->ID, '_pkit_status_message', true );
	$toggled      = get_post_meta( $place->ID, '_pkit_last_toggled', true );
	$season_start = get_post_meta( $place->ID, '_pkit_season_start', true );
	$season_end   = get_post_meta( $place->ID, '_pkit_season_end', true );
	// Nothing, for somebody who may not edit it.
	$edit_url = get_edit_post_link( $place->ID, 'raw' );
	?>
	<div class="pkit-dashboard__location-card pkit-dashboard__location-card--<?php echo $is_open ? 'open' : 'closed'; ?>">
		<div class="pkit-dashboard__location-header">
			<span class="pkit-dashboard__location-dot"></span>
			<strong>
				<?php echo esc_html( $place->post_title ); ?>
				— 
				<?php
				echo $is_open
					? esc_html__( 'Open', 'producerkit' )
					: esc_html__( 'Closed', 'producerkit' );
				?>
			</strong>
		</div>
		<?php if ( $message ) : ?>
			<p class="pkit-dashboard__location-message">
				<?php echo esc_html( $message ); ?>
			</p>
		<?php endif; ?>
		<div class="pkit-dashboard__location-meta">
			<?php
			if ( $toggled ) :
				// Both true epochs. current_time( 'timestamp' ) has the offset added.
				$ago = human_time_diff( strtotime( $toggled ), time() );
				?>
				<span>
				<?php
					/* translators: %s: human-readable time since the last update (e.g. "5 mins"). */
					printf( esc_html__( 'Updated %s ago', 'producerkit' ), esc_html( $ago ) );
				?>
				</span>
			<?php endif; ?>
			<?php if ( $season_start && $season_end ) : ?>
				<span>
					<?php
					printf(
						/* translators: %1$s: season start date, %2$s: season end date. */
						esc_html__( 'Season: %1$s – %2$s', 'producerkit' ),
						esc_html( date_i18n( 'M j', strtotime( $season_start ) ) ),
						esc_html( date_i18n( 'M j', strtotime( $season_end ) ) ),
					);
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php if ( $edit_url ) : ?>
			<a href="<?php echo esc_url( $edit_url ); ?>" class="button">
				<?php esc_html_e( 'Edit Location', 'producerkit' ); ?>
			</a>
		<?php endif; ?>
	</div>
	<?php
}

/** How many there are of each thing, with the ways in. */
function render_content(): void {
	$types = [
		'pkit_product'  => [
			'label' => __( 'Products', 'producerkit' ),
			'icon'  => '🏷️',
		],
		'pkit_source'   => [
			'label' => __( 'Sources', 'producerkit' ),
			'icon'  => '📇',
		],
		'pkit_location' => [
			'label' => __( 'Locations', 'producerkit' ),
			'icon'  => '📍',
		],
		'pkit_event'    => [
			'label' => __( 'Events', 'producerkit' ),
			'icon'  => '📅',
		],
	];
	?>
	<div class="pkit-dashboard__section">
		<h2><?php esc_html_e( 'Content', 'producerkit' ); ?></h2>
		<div class="pkit-dashboard__cards">
			<?php
			foreach ( $types as $post_type => [ 'label' => $label, 'icon' => $icon ] ) :
				$counts = wp_count_posts( $post_type );
				$drafts = (int) ( $counts->draft ?? 0 );
				?>
				<div class="pkit-dashboard__card">
					<span class="pkit-dashboard__card-icon"><?php echo esc_html( $icon ); ?></span>
					<div class="pkit-dashboard__card-body">
						<span class="pkit-dashboard__card-count"><?php echo (int) ( $counts->publish ?? 0 ); ?></span>
						<span class="pkit-dashboard__card-label"><?php echo esc_html( $label ); ?></span>
						<?php if ( $drafts > 0 ) : ?>
							<span class="pkit-dashboard__card-draft">
								+<?php echo (int) $drafts; ?> <?php esc_html_e( 'drafts', 'producerkit' ); ?>
							</span>
						<?php endif; ?>
					</div>
					<div class="pkit-dashboard__card-actions">
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $post_type ) ); ?>"><?php esc_html_e( 'View', 'producerkit' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . $post_type ) ); ?>"><?php esc_html_e( 'Add New', 'producerkit' ); ?></a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/** How many products are at each status. Nothing when none has one. */
function render_availability(): void {
	$summary = get_availability_summary();
	if ( ! $summary ) {
		return;
	}
	?>
	<div class="pkit-dashboard__section">
		<h2><?php esc_html_e( 'Availability', 'producerkit' ); ?></h2>
		<div class="pkit-dashboard__availability-bar">
			<?php foreach ( $summary as $status => $count ) : ?>
				<span class="pkit-availability-badge pkit-availability-badge--<?php echo esc_attr( $status ); ?>">
					<?php echo esc_html( Availability\status_label( (string) $status ) ); ?>:
					<?php echo (int) $count; ?>
				</span>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

/** What is unfinished, each with the way to finish it. */
function render_gaps(): void {
	$gaps = get_content_gaps();
	if ( ! $gaps ) {
		return;
	}
	?>
	<div class="pkit-dashboard__section">
		<h2><?php esc_html_e( 'Needs Attention', 'producerkit' ); ?></h2>
		<div class="pkit-dashboard__gaps">
			<?php foreach ( $gaps as $gap ) : ?>
				<div class="pkit-dashboard__gap pkit-dashboard__gap--<?php echo esc_attr( $gap['severity'] ); ?>">
					<span class="pkit-dashboard__gap-icon"><?php echo esc_html( $gap['icon'] ); ?></span>
					<div class="pkit-dashboard__gap-body">
						<strong><?php echo esc_html( $gap['label'] ); ?></strong>
						<span class="pkit-dashboard__gap-detail"><?php echo esc_html( $gap['detail'] ); ?></span>
					</div>
					<?php if ( $gap['url'] ) : ?>
						<a href="<?php echo esc_url( $gap['url'] ); ?>" class="button button-small">
							<?php echo esc_html( $gap['action'] ); ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
}

function module_label( string $slug ): string {
	return \ProducerKit\get_module_labels()[ $slug ] ?? $slug;
}

/** Every module, and the button that switches it. */
function render_modules(): void {
	?>
	<div class="pkit-dashboard__section" id="pkit-modules">
		<h2><?php esc_html_e( 'Modules', 'producerkit' ); ?></h2>

		<?php render_module_notice(); ?>

		<p class="description">
			<?php esc_html_e( 'Switching a module off hides its screens and stops its features. It never deletes anything, and switching it back on restores everything.', 'producerkit' ); ?>
		</p>

		<table class="widefat pkit-dashboard__modules-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Module', 'producerkit' ); ?></th>
					<th><?php esc_html_e( 'Status', 'producerkit' ); ?></th>
					<th><?php esc_html_e( 'Type', 'producerkit' ); ?></th>
					<th><?php esc_html_e( 'Action', 'producerkit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( \ProducerKit\get_registered_modules() as $slug => $config ) {
					render_module( $slug, $config['required'] );
				}
				?>
			</tbody>
		</table>
	</div>
	<?php
}

/** What the last switch did, after the redirect. */
function render_module_notice(): void {
	// Display-only flags, set by our own redirect after the
	// nonce-checked action in includes/modules.php already ran.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$done = isset( $_GET['pkit_module_done'] ) ? sanitize_key( wp_unslash( $_GET['pkit_module_done'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$now = isset( $_GET['pkit_module_now'] ) ? sanitize_key( wp_unslash( $_GET['pkit_module_now'] ) ) : '';

	if ( '' === $done ) {
		return;
	}
	?>
	<div class="notice notice-success inline" style="margin-bottom:0.75rem;">
		<p>
			<?php
			printf(
				'off' === $now
					/* translators: %s: module name. */
					? esc_html__( '%s is switched off. Nothing was deleted — switching it back on restores everything.', 'producerkit' )
					/* translators: %s: module name. */
					: esc_html__( '%s is switched on.', 'producerkit' ),
				'<strong>' . esc_html( module_label( $done ) ) . '</strong>'
			);
			?>
		</p>
	</div>
	<?php
}

/** One row of the table. */
function render_module( string $slug, bool $required ): void {
	$is_active  = \ProducerKit\is_module_active( $slug );
	$can_toggle = in_array( $slug, Modules\toggleable(), true );
	$offer      = $is_active ? '' : Modules\offer( $slug );
	$usage      = $is_active && $can_toggle
		? Modules\usage( $slug )
		: [
			'lines'      => [],
			'holds_data' => false,
		];
	?>
	<tr>
		<td>
			<strong><?php echo esc_html( module_label( $slug ) ); ?></strong>
			<code class="pkit-dashboard__module-slug"><?php echo esc_html( $slug ); ?></code>
			<?php foreach ( $usage['lines'] as $line ) : ?>
				<p class="description pkit-dashboard__module-usage"><?php echo esc_html( $line ); ?></p>
			<?php endforeach; ?>
			<?php if ( '' !== $offer ) : ?>
				<p class="description pkit-dashboard__module-usage"><?php echo esc_html( $offer ); ?></p>
			<?php endif; ?>
		</td>
		<td>
			<span class="pkit-dashboard__module-status pkit-dashboard__module-status--<?php echo $is_active ? 'active' : 'inactive'; ?>">
				<?php
				echo $is_active
					? esc_html__( 'Active', 'producerkit' )
					: esc_html__( 'Off', 'producerkit' );
				?>
			</span>
		</td>
		<td>
			<?php
			echo $required
				? esc_html__( 'Required', 'producerkit' )
				: esc_html__( 'Optional', 'producerkit' );
			?>
		</td>
		<td>
			<?php if ( ! $can_toggle ) : ?>
				<span class="description">&mdash;</span>
			<?php else : ?>
				<?php
				// Confirm only when something would actually be
				// stranded — the same rule Clear everything
				// follows in staying disabled until it would do
				// something.
				$confirm = '';

				if ( $is_active && ( $usage['holds_data'] || $usage['lines'] ) ) {
					$confirm = sprintf(
						/* translators: %s: what the module is currently holding. */
						__( "Switch this off?\n\n%s\n\nNothing is deleted, and switching it back on restores everything.", 'producerkit' ),
						implode( "\n", $usage['lines'] )
					);
				}
				?>
				<a
					href="<?php echo esc_url( Modules\toggle_url( $slug ) ); ?>"
					class="button<?php echo $is_active ? '' : ' button-primary'; ?>"
					<?php if ( '' !== $confirm ) : ?>
						onclick="return confirm( <?php echo esc_attr( wp_json_encode( $confirm ) ); ?> );"
					<?php endif; ?>
				>
					<?php
					echo $is_active
						? esc_html__( 'Switch off', 'producerkit' )
						: esc_html__( 'Switch on', 'producerkit' );
					?>
				</a>
			<?php endif; ?>
		</td>
	</tr>
	<?php
}

/** What this site runs on, for a support request. */
function render_platform(): void {
	$abilities_available = function_exists( 'wp_register_ability' );
	?>
	<div class="pkit-dashboard__section">
		<h2><?php esc_html_e( 'Platform', 'producerkit' ); ?></h2>
		<ul class="pkit-dashboard__platform-list">
			<li>
				<?php
				/* translators: %s: WordPress version number. */
				printf( esc_html__( 'WordPress %s', 'producerkit' ), esc_html( get_bloginfo( 'version' ) ) );
				?>
			</li>
			<li>
				<?php
				/* translators: %s: PHP version number. */
				printf( esc_html__( 'PHP %s', 'producerkit' ), esc_html( PHP_VERSION ) );
				?>
			</li>
			<li>
				<?php esc_html_e( 'Interactivity API:', 'producerkit' ); ?>
				<span class="pkit-dashboard__check pkit-dashboard__check--yes">
					<?php esc_html_e( 'Available', 'producerkit' ); ?>
				</span>
			</li>
			<li>
				<?php esc_html_e( 'Abilities API:', 'producerkit' ); ?>
				<span class="pkit-dashboard__check pkit-dashboard__check--<?php echo $abilities_available ? 'yes' : 'no'; ?>">
					<?php
					echo $abilities_available
						? esc_html__( 'Available', 'producerkit' )
						: esc_html__( 'Not available (requires WP 6.9+)', 'producerkit' );
					?>
				</span>
			</li>
		</ul>
	</div>
	<?php
}

/* ───────────────────────────────────────────────
 * Helpers
 * ─────────────────────────────────────────────── */

/**
 * Check for content gaps that need attention.
 *
 * @return array<array{icon:string,label:string,detail:string,severity:string,url:string,action:string}>
 */
function get_content_gaps(): array {
	global $wpdb;
	$gaps = [];

	// No pages chosen. Only once the trade is settled, because it names them.
	if (
		\ProducerKit\DefaultPages\may_choose()
		&& \ProducerKit\DefaultPages\undecided()
		&& ( ! function_exists( '\\ProducerKit\\ProducerProfiles\\FirstRun\\trade_settled' ) || \ProducerKit\ProducerProfiles\FirstRun\trade_settled() )
	) {
		$gaps[] = [
			'icon'     => '📄',
			'label'    => __( 'No pages yet', 'producerkit' ),
			'detail'   => __( 'Visitors see your work, events and forms on the pages you choose.', 'producerkit' ),
			'severity' => 'info',
			'url'      => '#' . \ProducerKit\DefaultPages\ANCHOR,
			'action'   => __( 'Choose pages', 'producerkit' ),
		];
	}

	// Products without featured images.
	$no_thumb       = new \WP_Query(
		[
			'post_type'      => 'pkit_product',
			'post_status'    => 'publish',
			'meta_query'     => [
				[
					'key'     => '_thumbnail_id',
					'compare' => 'NOT EXISTS',
				],
			],
			'fields'         => 'ids',
			'posts_per_page' => -1,
		]
	);
	$no_thumb_count = $no_thumb->found_posts;
	if ( $no_thumb_count > 0 ) {
		$gaps[] = [
			'icon'     => '📷',
			/* translators: %d: number of products without a featured photo. */
			'label'    => sprintf( _n( '%d product without a photo', '%d products without photos', $no_thumb_count, 'producerkit' ), $no_thumb_count ),
			'detail'   => __( 'Products look better on the availability board with images.', 'producerkit' ),
			'severity' => 'info',
			'url'      => admin_url( 'edit.php?post_type=pkit_product' ),
			'action'   => __( 'View Products', 'producerkit' ),
		];
	}

	// Products without a price.
	$no_price = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_pkit_price'
         WHERE p.post_type = 'pkit_product' AND p.post_status = 'publish'
           AND (pm.meta_value IS NULL OR pm.meta_value = '')"
	);
	// One sold in the online shop has its price there.
	$no_price_count = count(
		array_filter(
			$no_price,
			static fn ( string $id ): bool => '' === \ProducerKit\Core\Shop\price_parts( (int) $id )['price']
		)
	);
	if ( $no_price_count > 0 ) {
		$gaps[] = [
			'icon'     => '💲',
			/* translators: %d: number of products without a price. */
			'label'    => sprintf( _n( '%d product without a price', '%d products without prices', $no_price_count, 'producerkit' ), $no_price_count ),
			'detail'   => __( 'Visitors see the price on the availability board and product pages.', 'producerkit' ),
			'severity' => 'warning',
			'url'      => admin_url( 'edit.php?post_type=pkit_product' ),
			'action'   => __( 'View Products', 'producerkit' ),
		];
	}

	// Events without a start date.
	$no_date_count = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_pkit_start_datetime'
         WHERE p.post_type = 'pkit_event' AND p.post_status = 'publish'
           AND (pm.meta_value IS NULL OR pm.meta_value = '')"
	);
	if ( $no_date_count > 0 ) {
		$gaps[] = [
			'icon'     => '📅',
			/* translators: %d: number of events without a start date. */
			'label'    => sprintf( _n( '%d event without a start date', '%d events without start dates', $no_date_count, 'producerkit' ), $no_date_count ),
			'detail'   => __( 'Events need a start date to appear in the event list.', 'producerkit' ),
			'severity' => 'warning',
			'url'      => admin_url( 'edit.php?post_type=pkit_event' ),
			'action'   => __( 'View Events', 'producerkit' ),
		];
	}

	// Locations without an address.
	$no_addr_count = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} p
         LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_pkit_address'
         WHERE p.post_type = 'pkit_location' AND p.post_status = 'publish'
           AND (pm.meta_value IS NULL OR pm.meta_value = '')"
	);
	if ( $no_addr_count > 0 ) {
		$gaps[] = [
			'icon'     => '📍',
			/* translators: %d: number of locations without an address. */
			'label'    => sprintf( _n( '%d location without an address', '%d locations without addresses', $no_addr_count, 'producerkit' ), $no_addr_count ),
			'detail'   => __( 'The address shows on location cards and the open or closed banner.', 'producerkit' ),
			'severity' => 'warning',
			'url'      => admin_url( 'edit.php?post_type=pkit_location' ),
			'action'   => __( 'View Locations', 'producerkit' ),
		];
	}

	// Stale availability and unlisted products.
	$avail_table = $wpdb->prefix . 'pkit_availability';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	if ( $wpdb->get_var( "SHOW TABLES LIKE '{$avail_table}'" ) === $avail_table ) {
		$week_ago = gmdate( 'Y-m-d', strtotime( '-7 days', current_time( 'timestamp' ) ) );

		$said = Availability\winners( Availability\get_all_current() );

		// Products with availability older than 7 days.
		$stale_count = count( array_filter( $said, static fn ( object $row ): bool => $row->updated_at < $week_ago . ' 00:00:00' ) );
		if ( $stale_count > 0 ) {
			$gaps[] = [
				'icon'     => '🕐',
				/* translators: %d: number of products with availability over a week old. */
				'label'    => sprintf( _n( '%d product with availability over a week old', '%d products with availability over a week old', $stale_count, 'producerkit' ), $stale_count ),
				'detail'   => __( 'Consider refreshing the availability board.', 'producerkit' ),
				'severity' => 'info',
				'url'      => admin_url( 'admin.php?page=producerkit-availability' ),
				'action'   => __( 'Update Availability', 'producerkit' ),
			];
		}

		// Products not on the board at all.
		$published = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'pkit_product' AND post_status = 'publish'" );
		$unlisted  = count( array_diff( $published, array_column( $said, 'product_id' ) ) );
		if ( $unlisted > 0 ) {
			$gaps[] = [
				'icon'     => '🫥',
				/* translators: %d: number of products not on the availability board. */
				'label'    => sprintf( _n( '%d product not on the availability board', '%d products not on the availability board', $unlisted, 'producerkit' ), $unlisted ),
				'detail'   => __( 'These products won\'t show up for visitors until you set their status.', 'producerkit' ),
				'severity' => 'info',
				'url'      => admin_url( 'admin.php?page=producerkit-availability' ),
				'action'   => __( 'Update Availability', 'producerkit' ),
			];
		}
	}

	return $gaps;
}

/**
 * How many products the board shows at each status, best news first.
 *
 * @return array<string, int>
 */
function get_availability_summary(): array {
	global $wpdb;

	$table = Availability\table_name();

	// Check if table exists.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) {
		return [];
	}

	$counts = array_count_values( array_column( Availability\winners( Availability\get_all_current() ), 'status' ) );

	return array_intersect_key( array_replace( array_flip( Availability\valid_statuses() ), $counts ), $counts );
}
