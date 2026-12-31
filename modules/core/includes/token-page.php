<?php
/**
 * A page a visitor reaches with a token instead of an account.
 *
 * Several things this plugin collects from anonymous visitors need a way back:
 * a quote to accept, an RSVP to cancel, a pre-order to change. None of those
 * people have a login, and asking them to make one to cancel a booking is how
 * you get a phone call instead.
 *
 * So the token is the capability. It arrives in an email, it opens a page that
 * shows what it refers to, and any action is a POST with a nonce — never a GET,
 * because a mail client prefetching a link must not be able to cancel someone's
 * booking or accept a quote on their behalf.
 *
 * The commission quote flow established this shape; RSVPs are the second use
 * and pre-orders will be the third, which is why it lives in core rather than
 * being copied a third time.
 */

declare(strict_types=1);

namespace ProducerKit\Core\TokenPage;

defined( 'ABSPATH' ) || exit;

/**
 * The address for a token page.
 *
 * A query var on the home URL rather than a page the site owner has to create:
 * the email has to know the address before any page exists, and a link that
 * depends on a page still being there is a link that breaks.
 *
 * @param string $query_var Registered query var, e.g. 'pkit_rsvp'.
 * @param string $token     The token itself.
 */
function url_for( string $query_var, string $token ): string {
	return add_query_arg( $query_var, rawurlencode( $token ), home_url( '/' ) );
}

/**
 * Whether this request carries a POST from a token page's own form.
 *
 * Split out because the nonce cannot be checked until the caller has resolved
 * the token, and the caller should not have to reimplement the method test.
 */
function is_submission( string $field ): bool {
	$method = isset( $_SERVER['REQUEST_METHOD'] )
		? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
		: 'GET';

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify the nonce once they have resolved the token; this only reports whether a POST happened.
	return 'POST' === $method && isset( $_POST[ $field ] );
}

/**
 * Verify the nonce guarding a token page's form.
 */
function verify( string $action, string $nonce_field = 'pkit_token_nonce' ): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This function is the verification.
	if ( ! isset( $_POST[ $nonce_field ] ) ) {
		return false;
	}

	return (bool) wp_verify_nonce(
		sanitize_key( wp_unslash( $_POST[ $nonce_field ] ) ),
		$action
	);
}

/**
 * Render a standalone page in the site's own theme, and stop.
 *
 * $body is echoed as built rather than passed through wp_kses_post(). Callers
 * build it with every interpolated value escaped at its own site, and kses is
 * for filtering *submitted* content — running it here strips `<form>` and
 * `<input>`, which are not in the post allowlist. That silently removed a
 * nonce field once and left buttons that posted nothing.
 *
 * @param string $title Page heading, plain text.
 * @param string $body  Markup, already escaped by the caller.
 */
function render( string $title, string $body ): void {
	print_page( $title, $body );
	exit;
}

/**
 * The whole page, headers included, without stopping.
 *
 * Apart from render() so that a test can reach the end of it. An exit in the
 * middle of a test run ends the run, and reports success.
 */
function print_page( string $title, string $body ): void {
	status_header( 200 );
	nocache_headers();

	// Those headers are for browsers. LiteSpeed Cache and most other page
	// caches go by this instead, and would go on showing a quote as unanswered
	// after it had been accepted.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name every page cache looks for.
	}

	// A token sits in the URL and the theme will echo that URL back in a
	// canonical link. Keep the page out of indexes, and out of the Referer
	// header on any outbound click, so the link cannot travel further than the
	// person it was sent to.
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
	add_action(
		'wp_head',
		static function (): void {
			echo '<meta name="referrer" content="no-referrer">' . "\n";
		},
		1
	);

	// The address is the home page's, and so would the browser tab's name be.
	add_filter(
		'document_title_parts',
		static fn (): array => [
			'title' => $title,
			'site'  => get_bloginfo( 'name', 'display' ),
		]
	);

	wp_enqueue_style( 'pkit-single' );

	if ( ! print_in_block_theme( $title, $body ) ) {
		get_header();
		print_main( $title, $body, 'max-width:38rem;margin:4rem auto;padding:0 1rem;' );
		get_footer();
	}
}

/**
 * The page itself, between the theme's header and footer.
 *
 * @param string $style Inline CSS, for a theme that does not lay it out.
 */
function print_main( string $title, string $body, string $style ): void {
	?>
	<main id="pkit-main" class="pkit-token-page wp-block-group has-global-padding is-layout-constrained" style="<?php echo esc_attr( $style ); ?>">
		<h1><?php echo esc_html( $title ); ?></h1>
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by the caller with each value escaped at its own site; see the note on render() for why kses is wrong here.
		echo $body;
		?>
	</main>
	<?php
}

/**
 * Print the page inside a block theme's own header and footer.
 *
 * get_header() has nothing to load there. WordPress falls back to a header and
 * footer from 2005, with "proudly powered by WordPress" under a customer's
 * quote.
 *
 * $body stays out of the block markup on purpose. A template also runs
 * shortcodes, and part of this is what a stranger typed into a form.
 *
 * @return bool False, with nothing printed, when the theme has no such parts.
 */
function print_in_block_theme( string $title, string $body ): bool {
	// Before the head, so that the blocks can still ask for their styles.
	$header = theme_part( 'header' );
	$footer = theme_part( 'footer' );

	if ( null === $header || null === $footer ) {
		return false;
	}

	// Some block themes declare title-tag and some do not. One title, always.
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );

	$has_width = (bool) wp_get_global_settings( [ 'layout', 'contentSize' ] );
	$spacing   = 'margin-block:clamp(1.5rem,5vw,3rem);';

	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( wp_get_document_title() ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<a class="pkit-skip-link" href="#pkit-main"><?php esc_html_e( 'Skip to content', 'producerkit' ); ?></a>
	<div class="wp-site-blocks">
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The theme's own blocks, rendered by WordPress.
		echo $header;
		print_main( $title, $body, $has_width ? $spacing : $spacing . 'margin-inline:auto;max-width:38rem;' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- As above.
		echo $footer;
		?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	return true;
}

/**
 * One of a block theme's own parts, as the site's owner has edited it.
 *
 * @param string $slug 'header' or 'footer', which is what themes call them.
 * @return string|null Null when the theme has no part by that name.
 */
function theme_part( string $slug ): ?string {
	if ( ! wp_is_block_theme() || ! get_block_template( get_stylesheet() . '//' . $slug, 'wp_template_part' ) ) {
		return null;
	}

	return do_blocks( sprintf( '<!-- wp:template-part {"slug":"%1$s","tagName":"%1$s"} /-->', $slug ) );
}

/**
 * The page shown when a token does not resolve.
 *
 * Deliberately the same answer for "no such token" and "expired": a guesser
 * learns nothing either way.
 */
function render_unknown( string $title, string $message ): void {
	render( $title, '<p>' . esc_html( $message ) . '</p>' );
}
