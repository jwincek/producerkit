<?php
/**
 * The budget ranges a customer chooses from.
 *
 * The maker types the amounts where one range ends and the next begins, and
 * the ranges follow: 50, 100 gives "Under $50", "$50 – $100" and "$100+". A
 * product type with questions of its own can have amounts of its own, because
 * nobody's website costs what their birthday card does.
 *
 * A range is kept as the amounts in it, such as 100-200, which says what was
 * chosen whatever the ranges are by the time somebody reads it.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Budgets;

use ProducerKit\Commissions\Questions;
use ProducerKit\Commissions\Store;
use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\Deposits;

defined( 'ABSPATH' ) || exit;

/** The amounts the maker has changed: USUAL or a product type => amounts. */
const OPTION = 'pkit_commission_budgets';

/** Where the amounts for everything without its own are kept. */
const USUAL = 'usual';

const USUAL_AMOUNTS = [ 50, 100, 200, 500 ];

/** The most amounts one set can have. That makes seven ranges, and a longer list is no help. */
const MOST = 6;

const SAVE = 'pkit_save_budgets';

const ANCHOR = 'pkit-budgets';

add_action( 'admin_post_' . SAVE, __NAMESPACE__ . '\\handle_save' );

/* ── The ranges ───────────────────────────────────────────── */

/**
 * The amounts that divide the ranges, smallest first.
 *
 * @param string $type Product type slug, or '' for the usual ones.
 * @return int[]
 */
function amounts( string $type = '' ): array {
	$starting = starting_amounts();
	$key      = isset( $starting[ $type ] ) ? $type : USUAL;
	$saved    = (array) get_option( OPTION, [] );

	return clean( $saved[ $key ] ?? [] ) ?: $starting[ $key ];
}

/**
 * What each set starts out as.
 *
 * @return array<string, int[]>
 */
function starting_amounts(): array {
	$own = array_map( static fn ( array $set ): array => clean( $set['budgets'] ), Questions\sets() );

	return [ USUAL => USUAL_AMOUNTS ] + array_filter( $own );
}

/**
 * Whole amounts above nothing, in order, each once.
 *
 * @return int[]
 */
function clean( mixed $amounts ): array {
	$out = [];

	foreach ( (array) $amounts as $amount ) {
		$amount = is_numeric( $amount ) ? (int) round( (float) $amount ) : 0;

		// What label() can read back.
		if ( $amount > 0 && $amount < 10 ** 9 ) {
			$out[] = $amount;
		}
	}

	$out = array_values( array_unique( $out ) );
	sort( $out );

	return array_slice( $out, 0, MOST );
}

/**
 * The ranges offered for a type: what is kept => what it says.
 *
 * @param string $type Product type slug, or '' for the usual ones.
 * @return array<string, string>
 */
function ranges( string $type = '' ): array {
	$amounts = amounts( $type );
	$keys    = [ 'under-' . $amounts[0] ];

	foreach ( array_slice( $amounts, 1 ) as $i => $amount ) {
		$keys[] = $amounts[ $i ] . '-' . $amount;
	}

	$keys[] = end( $amounts ) . '-plus';
	$ranges = array_combine( $keys, array_map( __NAMESPACE__ . '\\words', $keys ) );

	$ranges['no-preference'] = __( 'No preference', 'producerkit' );

	/**
	 * Filters the budget ranges offered on the request form.
	 *
	 * @param array<string, string> $ranges Value => label.
	 * @param string                $type   Product type slug, or '' for the usual ones.
	 */
	return (array) apply_filters( 'pkit_commission_budget_ranges', $ranges, $type );
}

/**
 * What a stored budget says, or '' when it isn't one.
 *
 * One that is no longer offered still counts: the ranges have changed since it
 * was chosen, or the page it came from was an old copy.
 *
 * @param string $type The product type it was chosen for.
 */
function label( string $budget, string $type = '' ): string {
	return (string) ( ranges( $type )[ $budget ] ?? ranges()[ $budget ] ?? words( $budget ) );
}

/** A range in words, or '' for what isn't one. */
function words( string $range ): string {
	if ( ! preg_match( '/^(?:under-([1-9]\d{0,8})|([1-9]\d{0,8})-(?:([1-9]\d{0,8})|plus))$/', $range, $found, PREG_UNMATCHED_AS_NULL ) ) {
		return '';
	}

	[ , $under, $from, $to ] = $found;

	if ( null !== $under ) {
		/* translators: %s: amount of money, e.g. "$50". */
		return sprintf( __( 'Under %s', 'producerkit' ), money( $under ) );
	}

	if ( null === $to ) {
		/* translators: %s: amount of money, e.g. "$500". The range has no upper end. */
		return sprintf( __( '%s+', 'producerkit' ), money( $from ) );
	}

	/* translators: 1: amount of money, 2: a larger amount of money. */
	return (int) $from < (int) $to ? sprintf( __( '%1$s – %2$s', 'producerkit' ), money( $from ), money( $to ) ) : '';
}

/** Without the cents, which say nothing in a rough range. */
function money( string $amount ): string {
	return Deposits\money( (float) $amount, 0 );
}

/* ── Changing them ────────────────────────────────────────── */

/**
 * Keep what differs from what each set starts as. Clearing one puts it back.
 *
 * @param array<string, mixed> $typed USUAL or a product type => amounts.
 */
function save( array $typed ): void {
	$saved = [];

	foreach ( starting_amounts() as $key => $starting ) {
		$amounts = clean( $typed[ $key ] ?? [] );

		if ( $amounts && $amounts !== $starting ) {
			$saved[ $key ] = $amounts;
		}
	}

	if ( $saved ) {
		update_option( OPTION, $saved );
	} else {
		delete_option( OPTION );
	}
}

function handle_save(): void {
	if ( ! current_user_can( Store\manage_cap() ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'producerkit' ), '', [ 'response' => 403 ] );
	}

	check_admin_referer( SAVE );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() keeps whole numbers and nothing else.
	save( (array) wp_unslash( $_POST['budgets'] ?? [] ) );

	wp_safe_redirect( admin_url( 'admin.php?page=producerkit-commissions&pkit_budgets=saved#' . ANCHOR ) );
	exit;
}

/** Under the list of requests. Closed, because it is changed once a year. */
function render_settings(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says that it went well.
	$saved = isset( $_GET['pkit_budgets'] );
	?>
	<details id="<?php echo esc_attr( ANCHOR ); ?>" style="clear:both;margin-top:2em;max-width:62em;"<?php echo $saved ? ' open' : ''; ?>>
		<summary style="cursor:pointer;font-size:14px;font-weight:600;"><?php esc_html_e( 'Budget choices on your request form', 'producerkit' ); ?></summary>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Budget choices saved.', 'producerkit' ); ?></p></div>
		<?php endif; ?>

		<p><?php esc_html_e( 'Type the amounts where one choice ends and the next begins. For example, 50 and 100 offer three choices: under 50, 50 to 100, and more than 100. Leave the boxes you don’t need empty, or clear them all to go back to the amounts you started with.', 'producerkit' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( SAVE ); ?>">
			<?php wp_nonce_field( SAVE ); ?>
			<?php
			foreach ( array_keys( starting_amounts() ) as $key ) {
				render_amounts( (string) $key );
			}
			submit_button( __( 'Save budget choices', 'producerkit' ), 'secondary' );
			?>
		</form>
	</details>
	<?php
}

function render_amounts( string $key ): void {
	$type    = USUAL === $key ? '' : $key;
	$amounts = amounts( $type );
	$sign    = Deposits\currency_symbol();
	$name    = '' === $type
		/* translators: %s: this trade's word for commissions, lowercase plural. */
		? sprintf( __( 'Most %s', 'producerkit' ), Vocabulary\plural_lower() )
		: Store\term_label( $type, 'pkit_product_type' );
	?>
	<fieldset style="margin:1.5em 0 0;">
		<legend style="font-weight:600;"><?php echo esc_html( $name ); ?></legend>
		<p style="display:flex;flex-wrap:wrap;gap:.5em 1em;margin:.5em 0;">
			<?php for ( $i = 0; $i < MOST; $i++ ) : ?>
				<label style="white-space:nowrap;">
					<?php /* translators: %d: which amount this is, counting from 1. */ ?>
					<span class="screen-reader-text"><?php echo esc_html( sprintf( __( 'Amount %d', 'producerkit' ), $i + 1 ) ); ?></span>
					<span aria-hidden="true"><?php echo esc_html( $sign ); ?></span>
					<input type="number" name="budgets[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( (string) ( $amounts[ $i ] ?? '' ) ); ?>" min="1" max="999999999" step="1" style="width:7em;">
				</label>
			<?php endfor; ?>
		</p>
		<p class="description">
			<?php
			/* translators: %s: the choices, e.g. "Under $50 · $50 – $100 · $100+". */
			echo esc_html( sprintf( __( 'Customers choose from: %s', 'producerkit' ), implode( ' · ', ranges( $type ) ) ) );
			?>
		</p>
	</fieldset>
	<?php
}
