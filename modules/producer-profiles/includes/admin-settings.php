<?php
/**
 * Producer profile picker.
 *
 * Two settings that look similar and are not:
 *
 *   Site      which trades this site practises. Decides which optional
 *             fields exist and which vocabulary is seeded. Both union, and
 *             both are physical facts about the install, so this is one
 *             answer for everybody. Needs manage_options.
 *   Personal  which of those trades' words you read the admin in. Labels
 *             cannot union — there is one Material field and one label — but
 *             a label is display, so two people sharing an install can each
 *             see their own. Anyone who can edit content sets their own.
 *
 * Switching a profile on is additive: it seeds the new trade's vocabulary and
 * never deletes a term or a product. Switching one off leaves everything
 * where it is; only the offer of that vocabulary goes away.
 */

declare(strict_types=1);

namespace ProducerKit\ProducerProfiles\Admin;

use ProducerKit\ProducerProfiles\FirstRun;
use ProducerKit\ProducerProfiles\Profiles;

defined( 'ABSPATH' ) || exit;

/** Set when the site's profiles change; consumed by a rewrite flush next load. */
const FLUSH_FLAG = 'pkit_producer_profile_flush';

add_action( 'admin_menu', __NAMESPACE__ . '\\register_page' );
add_action( 'admin_post_pkit_save_producer_profile', __NAMESPACE__ . '\\handle_save' );

function register_page(): void {
	add_submenu_page(
		'producerkit',
		__( 'Producer Profile', 'producerkit' ),
		__( 'Producer Profile', 'producerkit' ),
		'edit_posts',
		'pkit-producer-profile',
		__NAMESPACE__ . '\\render_page'
	);
}

function menu_url(): string {
	return admin_url( 'admin.php?page=pkit-producer-profile' );
}

/**
 * Persist whichever of the two settings the current user may change.
 */
function handle_save(): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You do not have permission to change producer profiles.', 'producerkit' ), 403 );
	}

	check_admin_referer( 'pkit_save_producer_profile' );

	$choices = Profiles\choices();
	$notice  = 'saved';

	// ── Site: which trades this install practises. ──
	if ( current_user_can( 'manage_options' ) ) {
		// Missing altogether when nothing is ticked: a browser sends no
		// unticked checkboxes.
		$requested = array_values(
			array_intersect(
				array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['site_profiles'] ?? [] ) ) ),
				array_keys( $choices )
			)
		);

		if ( ! $requested ) {
			// Refuse to leave the site with none: every field would revert and
			// the admin would look broken for reasons nobody could see. The
			// other settings on the page do not depend on it, so carry on.
			$notice = 'none';
		} elseif ( ! FirstRun\profile_chosen() || $requested !== Profiles\active_slugs() ) {
			// An unset site already reports farm as active, so choosing farm
			// looks like no change. It still has to be stored, or the question
			// stays open.
			update_option( Profiles\OPTION, $requested );
			// Taxonomy rewrite slugs come and go with the set.
			update_option( FLUSH_FLAG, 1 );
			$notice = 'changed';
		}
	}

	// ── Site: what happens to the data if the plugin is deleted. ──
	if ( current_user_can( 'manage_options' ) ) {
		update_option( 'pkit_delete_data_on_uninstall', isset( $_POST['delete_on_uninstall'] ) ? 1 : 0 );
	}

	// ── Personal: whose words this person reads. ──
	$mine = isset( $_POST['my_profile'] ) ? sanitize_key( wp_unslash( $_POST['my_profile'] ) ) : '';

	if ( '' === $mine || ! isset( $choices[ $mine ] ) ) {
		delete_user_meta( get_current_user_id(), Profiles\USER_META );
	} else {
		update_user_meta( get_current_user_id(), Profiles\USER_META, $mine );
	}

	wp_safe_redirect( add_query_arg( 'pkit_profile', $notice, menu_url() ) );
	exit;
}

/**
 * Flush rewrites once, after the new set of taxonomies has registered.
 */
function maybe_flush(): void {
	if ( get_option( FLUSH_FLAG ) ) {
		delete_option( FLUSH_FLAG );
		flush_rewrite_rules( false );
	}
}

function render_page(): void {
	$active = Profiles\active_slugs();
	// Farm is only the fallback until somebody chooses. Showing it ticked
	// meant a potter who ticked Pottery got a farm that also makes pots.
	$ticked   = FirstRun\trade_settled() ? $active : [];
	$mine     = Profiles\user_slug( get_current_user_id() );
	$optional = Profiles\optional_taxonomies();
	$can_site = current_user_can( 'manage_options' );

	/*
	 * Not form input: the redirect marker set by handle_save(), which did
	 * verify a nonce. It only selects which canned notice to print.
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = isset( $_GET['pkit_profile'] ) ? sanitize_key( wp_unslash( $_GET['pkit_profile'] ) ) : '';
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Producer Profile', 'producerkit' ); ?></h1>

		<?php if ( 'changed' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php esc_html_e( 'Updated. New vocabulary has been added; nothing was removed.', 'producerkit' ); ?>
			</p></div>
		<?php elseif ( 'saved' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php esc_html_e( 'Saved.', 'producerkit' ); ?>
			</p></div>
		<?php elseif ( 'none' === $notice ) : ?>
			<div class="notice notice-error is-dismissible"><p>
				<?php esc_html_e( 'Pick at least one trade — with none, every field loses its name. Everything else on this page was saved.', 'producerkit' ); ?>
			</p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pkit_save_producer_profile">
			<?php wp_nonce_field( 'pkit_save_producer_profile' ); ?>

			<?php if ( $can_site ) : ?>
				<h2><?php esc_html_e( 'What this site makes', 'producerkit' ); ?></h2>
				<p class="description" style="max-width:44em">
					<?php esc_html_e( 'Tick every trade practised here. This decides which product fields exist and which vocabulary is suggested. Ticking more only ever adds — existing terms and products are never removed.', 'producerkit' ); ?>
				</p>

				<table class="form-table" role="presentation">
					<tbody>
					<?php foreach ( Profiles\choices() as $slug => $label ) : ?>
						<?php $profile = Profiles\get( $slug ); ?>
						<tr>
							<th scope="row" style="padding-bottom:0">
								<label for="pkit-site-<?php echo esc_attr( $slug ); ?>">
									<input
										type="checkbox"
										name="site_profiles[]"
										id="pkit-site-<?php echo esc_attr( $slug ); ?>"
										value="<?php echo esc_attr( $slug ); ?>"
										<?php checked( in_array( $slug, $ticked, true ) ); ?>
									>
									<strong><?php echo esc_html( $label ); ?></strong>
								</label>
							</th>
							<td style="padding-bottom:0">
								<p style="margin:0"><?php echo esc_html( (string) $profile['description'] ); ?></p>
								<?php
								$fields = [];
								foreach ( (array) $profile['taxonomies'] as $taxonomy ) {
									if ( isset( $optional[ $taxonomy ] ) ) {
										$names    = $profile['names'][ $taxonomy ] ?? $optional[ $taxonomy ];
										$fields[] = (string) $names[0];
									}
								}
								?>
								<p class="description" style="margin:.25em 0 0">
									<?php
									if ( $fields ) {
										printf(
											/* translators: %s: comma-separated list of extra product field names. */
											esc_html__( 'Adds fields: %s', 'producerkit' ),
											esc_html( implode( ', ', $fields ) )
										);
									} else {
										esc_html_e( 'No extra product fields.', 'producerkit' );
									}
									?>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php if ( $can_site ) : ?>
				<h2><?php esc_html_e( 'If you delete this plugin', 'producerkit' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Your data', 'producerkit' ); ?></th>
							<td>
								<label for="pkit-delete-on-uninstall">
									<input
										type="checkbox"
										name="delete_on_uninstall"
										id="pkit-delete-on-uninstall"
										value="1"
										<?php checked( (bool) get_option( 'pkit_delete_data_on_uninstall' ) ); ?>
									>
									<?php esc_html_e( 'Delete everything when the plugin is deleted', 'producerkit' ); ?>
								</label>
								<p class="description" style="max-width:44em">
									<?php esc_html_e( 'Off by default, because deleting a plugin to troubleshoot something should not destroy a catalogue. Version numbers, scheduled jobs and rate-limit records are always cleaned up either way; this decides the rest — products, sources, locations, events, and the RSVPs, pre-orders and commissions that go with them.', 'producerkit' ); ?>
								</p>
								<p class="description" style="max-width:44em">
									<strong><?php esc_html_e( 'There is no undo.', 'producerkit' ); ?></strong>
									<?php esc_html_e( 'Deactivating the plugin never deletes anything; only deleting it does, and only with this ticked.', 'producerkit' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'What you call things', 'producerkit' ); ?></h2>
			<p class="description" style="max-width:44em">
				<?php esc_html_e( 'When a site practises more than one trade the fields are shared, but the words need not be. Pick the trade you work in and the admin uses its vocabulary for you — everyone else keeps theirs.', 'producerkit' ); ?>
			</p>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="pkit-my-profile"><?php esc_html_e( 'My vocabulary', 'producerkit' ); ?></label>
						</th>
						<td>
							<select name="my_profile" id="pkit-my-profile">
								<option value=""><?php esc_html_e( '— Follow the site —', 'producerkit' ); ?></option>
								<?php foreach ( $active as $slug ) : ?>
									<?php $profile = Profiles\get( $slug ); ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $mine ); ?>>
										<?php echo esc_html( (string) $profile['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( count( $active ) < 2 ) : ?>
								<p class="description">
									<?php esc_html_e( 'Only matters once the site practises more than one trade.', 'producerkit' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( __( 'Save', 'producerkit' ) ); ?>
		</form>
	</div>
	<?php
}
