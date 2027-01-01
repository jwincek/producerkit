<?php
/**
 * The style: how ProducerKit's blocks and pages are drawn, chosen once for
 * the whole site.
 *
 * A style is a short stylesheet that changes settings from shared.css and
 * nothing else. It is printed straight after that file, so it goes wherever
 * the blocks go: the site, the editor, a product's page, the page a customer's
 * link opens. Colors and fonts are the theme's, whichever is chosen.
 *
 * Not a style picked block by block, which could never reach those pages, and
 * would leave two looks on one site the first time somebody forgot.
 */

declare(strict_types=1);

namespace ProducerKit\Styles;

defined( 'ABSPATH' ) || exit;

const OPTION = 'pkit_style';

/** The look with no style applied. Nothing is stored for it. */
const STANDARD = 'standard';

const ANCHOR = 'pkit-style';

add_action( 'admin_post_pkit_save_style', __NAMESPACE__ . '\\handle_save' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_preview' );

/** @return array<string, array{name: string, about: string}> */
function all(): array {
	return [
		STANDARD       => [
			'name'  => __( 'Standard', 'producerkit' ),
			'about' => __( 'Softly rounded, with room to breathe.', 'producerkit' ),
		],
		'professional' => [
			'name'  => __( 'Professional', 'producerkit' ),
			'about' => __( 'Square corners, thin lines and closer spacing.', 'producerkit' ),
		],
		'gallery'      => [
			'name'  => __( 'Gallery', 'producerkit' ),
			'about' => __( 'No boxes, larger pictures and open space.', 'producerkit' ),
		],
	];
}

/** The one in use. One that no longer exists counts as none. */
function current(): string {
	$chosen = get_option( OPTION );

	return is_string( $chosen ) && isset( all()[ $chosen ] ) ? $chosen : STANDARD;
}

/** Its settings, or '' for the standard look, which is what shared.css holds. */
function css( string $style ): string {
	if ( STANDARD === $style || ! isset( all()[ $style ] ) ) {
		return '';
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
	return without_comments( (string) file_get_contents( \ProducerKit\PLUGIN_DIR . "/assets/css/styles/{$style}.css" ) );
}

/** Called as `pkit-shared` is registered, so that everything that loads it gets both. */
function apply(): void {
	$css = css( current() );

	if ( '' !== $css ) {
		wp_add_inline_style( 'pkit-shared', $css );
	}
}

function without_comments( string $css ): string {
	return trim( (string) preg_replace( '#/\*.*?\*/#s', '', $css ) );
}

/* ── Choosing one ─────────────────────────────────────────── */

function handle_save(): void {
	if ( ! may_choose() ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'producerkit' ), '', [ 'response' => 403 ] );
	}

	check_admin_referer( 'pkit_save_style' );
	save( sanitize_key( $_POST['pkit_style'] ?? '' ) );

	wp_safe_redirect( admin_url( 'admin.php?page=producerkit&pkit_style=saved#' . ANCHOR ) );
	exit;
}

function save( string $style ): void {
	if ( STANDARD === $style ) {
		delete_option( OPTION );
	} elseif ( isset( all()[ $style ] ) ) {
		update_option( OPTION, $style );
	}
}

/** The dashboard is open to anybody who can write a post. The site's look isn't theirs. */
function may_choose(): bool {
	return current_user_can( 'manage_options' );
}

/* ── The dashboard section ────────────────────────────────── */

/**
 * The blocks' own stylesheets, and each style's settings held to its own
 * preview. The real thing in small, so it can't fall behind.
 */
function enqueue_preview( string $hook ): void {
	if ( 'toplevel_page_producerkit' !== $hook || ! may_choose() ) {
		return;
	}

	foreach ( [ 'pkit-shared', 'producerkit-product-card-style', 'producerkit-event-card-style' ] as $handle ) {
		wp_enqueue_style( $handle );
	}

	// The standard settings go first in each, because :root on this page has
	// those of whichever is in use.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of the plugin's own.
	$standard = settings_in( (string) file_get_contents( \ProducerKit\PLUGIN_DIR . '/assets/css/shared.css' ) );
	$css      = '';

	foreach ( array_keys( all() ) as $style ) {
		$css .= ".pkit-style-preview--{$style} { {$standard} " . settings_in( css( $style ) ) . ' }';
	}

	wp_add_inline_style( 'producerkit-event-card-style', $css );
}

/** What is inside a stylesheet's `:root { }`. */
function settings_in( string $css ): string {
	return preg_match( '/:root\s*\{([^}]*)\}/', without_comments( $css ), $found ) ? trim( $found[1] ) : '';
}

function render_section(): void {
	if ( ! may_choose() ) {
		return;
	}

	$current = current();
	?>
	<div class="pkit-dashboard__section" id="<?php echo esc_attr( ANCHOR ); ?>">
		<h2><?php esc_html_e( 'Style', 'producerkit' ); ?></h2>
		<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says that the save, which was checked, is done. ?>
		<?php if ( isset( $_GET['pkit_style'] ) ) : ?>
			<div class="notice notice-success inline">
				<p>
					<?php esc_html_e( 'Style saved.', 'producerkit' ); ?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'See your site', 'producerkit' ); ?></a>
				</p>
			</div>
		<?php endif; ?>
		<p class="description">
			<?php esc_html_e( 'How everything ProducerKit adds to your site is drawn. Colors and fonts come from your theme, and anything you have set on a single block stays as you set it.', 'producerkit' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pkit_save_style">
			<?php wp_nonce_field( 'pkit_save_style' ); ?>
			<fieldset class="pkit-dashboard__styles">
				<legend class="screen-reader-text"><?php esc_html_e( 'Style', 'producerkit' ); ?></legend>
				<?php foreach ( all() as $style => $words ) : ?>
					<div class="pkit-dashboard__style">
						<label>
							<input type="radio" name="pkit_style" value="<?php echo esc_attr( $style ); ?>" aria-describedby="pkit-style-<?php echo esc_attr( $style ); ?>"<?php checked( $style, $current ); ?>>
							<strong><?php echo esc_html( $words['name'] ); ?></strong>
						</label>
						<p class="description" id="pkit-style-<?php echo esc_attr( $style ); ?>"><?php echo esc_html( $words['about'] ); ?></p>
						<?php render_preview( $style ); ?>
					</div>
				<?php endforeach; ?>
			</fieldset>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save style', 'producerkit' ); ?></button></p>
		</form>
	</div>
	<?php
}

/** A product and an event, drawn as the blocks draw them. Nothing in it can be pressed. */
function render_preview( string $style ): void {
	?>
	<div class="pkit-style-preview pkit-style-preview--<?php echo esc_attr( $style ); ?>" aria-hidden="true">
		<div class="pkit-product-card">
			<div class="pkit-product-card__body">
				<p class="pkit-product-card__title"><strong><?php esc_html_e( 'Something you make', 'producerkit' ); ?></strong></p>
				<span class="pkit-product-card__type"><?php esc_html_e( 'Product type', 'producerkit' ); ?></span>
				<div class="pkit-product-card__price">$24.00</div>
				<div class="pkit-product-card__availability">
					<span class="pkit-availability-badge pkit-availability-badge--limited"><?php echo esc_html( \ProducerKit\Core\Availability\status_label( 'limited' ) ); ?></span>
				</div>
				<div class="pkit-product-card__notes"><?php esc_html_e( 'A note about how it was made.', 'producerkit' ); ?></div>
			</div>
		</div>
		<div class="pkit-event-card">
			<div class="pkit-event-card__body">
				<div class="pkit-event-card__header"><span class="pkit-event-card__type-badge"><?php esc_html_e( 'Workshop', 'producerkit' ); ?></span></div>
				<p class="pkit-event-card__title"><strong><?php esc_html_e( 'An event of yours', 'producerkit' ); ?></strong></p>
				<p class="pkit-event-card__datetime"><span class="pkit-event-card__date"><?php echo esc_html( wp_date( (string) get_option( 'date_format' ), time() + WEEK_IN_SECONDS ) ); ?></span></p>
			</div>
		</div>
	</div>
	<?php
}
