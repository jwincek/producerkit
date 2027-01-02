<?php
/**
 * Sample Data front-end markers.
 *
 * When sample data is loaded, this file:
 *  1. Adds "(Sample)" to the title of any post that has the
 *     _pkit_sample_data meta.
 *  2. Shows a site-wide banner on the front end (logged-in editors only)
 *     reminding them sample data is active.
 *  3. Shows a persistent admin notice on all admin pages.
 */

declare(strict_types=1);

namespace ProducerKit\SampleData\Markers;

use ProducerKit\AdminAssets;

defined( 'ABSPATH' ) || exit;

/**
 * Only activate markers if sample data is loaded.
 */
if ( ! get_option( 'pkit_sample_data_loaded', false ) ) {
	return;
}

/* ───────────────────────────────────────────────
 * 1. Title mark — appends "(Sample)" to post titles
 *    for any post with the _pkit_sample_data meta.
 * ─────────────────────────────────────────────── */

add_filter( 'the_title', __NAMESPACE__ . '\\mark_title', 10, 2 );

/**
 * Say that a title belongs to a sample.
 *
 * In words, never in markup. Most places escape a title before they print it,
 * and emails and exports have nowhere to put a tag, so a badge made of HTML
 * came out as code.
 */
function mark_title( string $title, int $post_id = 0 ): string {
	if ( $post_id < 1 ) {
		return $title;
	}

	// Only tag our custom post types.
	$our_types = [ 'pkit_product', 'pkit_source', 'pkit_location', 'pkit_event' ];

	if ( ! in_array( get_post_type( $post_id ), $our_types, true ) ) {
		return $title;
	}

	if ( ! get_post_meta( $post_id, '_pkit_sample_data', true ) ) {
		return $title;
	}

	// Some samples say so in their own names.
	return str_contains( $title, '(Sample)' ) ? $title : $title . ' (Sample)';
}

/* ───────────────────────────────────────────────
 * 2. Front-end banner — shown to logged-in editors
 *    at the top of every page.
 * ─────────────────────────────────────────────── */

add_action(
	'wp_enqueue_scripts',
	function (): void {
		if ( current_user_can( 'edit_posts' ) ) {
			AdminAssets\add_style( 'sample-banner' );
		}
	}
);

add_action(
	'wp_footer',
	function (): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$remove_url = wp_nonce_url(
			admin_url( 'admin.php?page=producerkit&pkit_sample_action=remove' ),
			'pkit_sample_action',
		);
		?>
	<div class="pkit-sample-banner">
		<span class="pkit-sample-banner__icon">🧪</span>
		<span class="pkit-sample-banner__text">
			<?php esc_html_e( 'Sample data is active. Content marked "Sample" is test data.', 'producerkit' ); ?>
		</span>
		<a href="<?php echo esc_url( $remove_url ); ?>" class="pkit-sample-banner__link">
			<?php esc_html_e( 'Remove sample data →', 'producerkit' ); ?>
		</a>
	</div>
		<?php
	}
);

/* ───────────────────────────────────────────────
 * 3. Admin notice — persistent reminder on all
 *    admin pages when sample data is loaded.
 * ─────────────────────────────────────────────── */

add_action(
	'admin_notices',
	function (): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Don't show on the dashboard page itself (it has its own section).
		$screen = get_current_screen();
		if ( $screen && $screen->id === 'toplevel_page_producerkit' ) {
			return;
		}

		$remove_url = wp_nonce_url(
			admin_url( 'admin.php?page=producerkit&pkit_sample_action=remove' ),
			'pkit_sample_action',
		);

		printf(
			'<div class="notice notice-warning"><p>🧪 %s <a href="%s">%s</a></p></div>',
			esc_html__( 'ProducerKit sample data is loaded. Remember to remove it before going live.', 'producerkit' ),
			esc_url( $remove_url ),
			esc_html__( 'Remove sample data →', 'producerkit' ),
		);
	}
);
