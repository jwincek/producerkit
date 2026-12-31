<?php
/**
 * A certificate for each numbered print, to sign and send with it.
 *
 * Several US states say what a seller of limited edition prints has to put in
 * writing, and New York's list is the one this follows: who made it, how, how
 * many there are, which one this is, and whether the same picture was made in
 * any other edition. It states what is known and leaves lines for the rest. A
 * year or a signature filled in by a computer would be a guess.
 *
 * A page of its own rather than an admin screen, so that what is printed is
 * the certificate and nothing around it.
 */

declare(strict_types=1);

namespace ProducerKit\WooCommerce\Certificates;

use ProducerKit\Core\Producers;
use ProducerKit\WooCommerce\Editions;
use ProducerKit\WooCommerce\MakeList;
use ProducerKit\WooCommerce\ShopLink;

defined( 'ABSPATH' ) || exit;

const ACTION = 'pkit_certificates';

/** The same people who can see the orders. */
const CAPABILITY = 'edit_shop_orders';

add_action( 'admin_action_' . ACTION, __NAMESPACE__ . '\\show' );

/**
 * @param int   $edition_of The product or size the edition belongs to.
 * @param int[] $numbers
 */
function url( int $edition_of, array $numbers ): string {
	return add_query_arg(
		[
			'action'  => ACTION,
			'edition' => $edition_of,
			'numbers' => rawurlencode( str_replace( '–', '-', Editions\ranges( $numbers ) ) ),
		],
		admin_url( 'admin.php' )
	);
}

/** Changes nothing, so it needs a permission and not a nonce. */
function show(): void {
	if ( ! current_user_can( CAPABILITY ) ) {
		wp_die( esc_html__( 'You are not allowed to print these.', 'producerkit' ), '', [ 'response' => 403 ] );
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only, as above.
	$certificates = read(
		absint( wp_unslash( $_GET['edition'] ?? 0 ) ),
		Editions\parse( sanitize_text_field( wp_unslash( $_GET['numbers'] ?? '' ) ) ) ?? []
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! $certificates ) {
		wp_die( esc_html__( 'Those numbers aren’t in an edition, or haven’t been sold yet.', 'producerkit' ), '', [ 'response' => 404 ] );
	}

	render( $certificates );
	exit;
}

/**
 * What goes on each one.
 *
 * Only for numbers that are gone. One for a print still in the drawer is a
 * loose certificate waiting to be sold with something else.
 *
 * @param int[] $numbers
 * @return array<int, array{title: string, maker: string, image: int, number: int, size: int, facts: array<string, string>}>
 */
function read( int $edition_of, array $numbers ): array {
	$size    = Editions\size( $edition_of );
	$product = $size > 0 ? wc_get_product( $edition_of ) : null;

	if ( ! $product instanceof \WC_Product ) {
		return [];
	}

	$shop_id = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : $edition_of;
	$work    = ShopLink\work_for( $shop_id );
	$parent  = $shop_id === $edition_of ? $product : wc_get_product( $shop_id );
	$others  = $parent instanceof \WC_Product ? other_editions( $parent, $edition_of ) : '';
	$gone    = Editions\gone( $edition_of );
	$out     = [];

	foreach ( $numbers as $number ) {
		if ( ! isset( $gone[ $number ] ) ) {
			continue;
		}

		$facts = made_of( $work ) + chosen( $product, $gone[ $number ]['item_id'] );

		if ( '' !== $others ) {
			$facts[ __( 'Also made as', 'producerkit' ) ] = $others;
		}

		$out[] = [
			'title'  => ShopLink\plain( get_the_title( $work ?: $shop_id ) ),
			'maker'  => maker( $work ),
			'image'  => (int) ( get_post_thumbnail_id( $work ?: $shop_id ) ?: ( $parent instanceof \WC_Product ? $parent->get_image_id() : 0 ) ),
			'number' => $number,
			'size'   => $size,
			'facts'  => $facts,
		];
	}

	return $out;
}

/** The name the maker gave, never a login. */
function maker( int $work ): string {
	$name = $work ? Producers\declared_name_for( (int) get_post_field( 'post_author', $work ) ) : '';

	return '' !== $name ? $name : ShopLink\plain( get_bloginfo( 'name' ) );
}

/**
 * The medium: "Linocut".
 *
 * @return array<string, string>
 */
function made_of( int $work ): array {
	$terms = $work && taxonomy_exists( 'pkit_material' ) ? get_the_terms( $work, 'pkit_material' ) : [];

	return is_array( $terms ) && $terms
		? [ get_taxonomy( 'pkit_material' )->labels->singular_name => implode( ', ', wp_list_pluck( $terms, 'name' ) ) ]
		: [];
}

/**
 * The size and paper. From the order when there is one, since that is what
 * was bought, and from the product when it was sold in person.
 *
 * @return array<string, string>
 */
function chosen( \WC_Product $product, int $item_id ): array {
	$item  = $item_id > 0 ? \WC_Order_Factory::get_order_item( $item_id ) : false;
	$facts = [];

	if ( $item instanceof \WC_Order_Item_Product ) {
		foreach ( MakeList\choices( $item ) as [ $name, $value ] ) {
			$facts[ $name ] = $value;
		}

		return $facts;
	}

	if ( $product->is_type( 'variation' ) ) {
		$facts[ __( 'Size or type', 'producerkit' ) ] = Editions\choice( $product );
	}

	return $facts;
}

/**
 * Whether the same picture is sold any other way: "8×10, edition of 100".
 */
function other_editions( \WC_Product $product, int $but_not ): string {
	if ( ! $product instanceof \WC_Product_Variable || $product->get_id() === $but_not ) {
		return '';
	}

	$others = [];

	foreach ( array_filter( array_map( 'wc_get_product', $product->get_children() ) ) as $variation ) {
		if ( $variation->get_id() === $but_not || 'publish' !== $variation->get_status() ) {
			continue;
		}

		$size     = Editions\size( Editions\holder( $variation ) );
		$others[] = $size > 0
			/* translators: 1: a size or other option, such as 11×14. 2: how many are in its edition. */
			? sprintf( __( '%1$s, edition of %2$s', 'producerkit' ), Editions\choice( $variation ), number_format_i18n( $size ) )
			/* translators: %s: a size or other option, such as 11×14. */
			: sprintf( __( '%s, open edition', 'producerkit' ), Editions\choice( $variation ) );
	}

	return implode( '; ', $others );
}

/** @param array<int, array{title: string, maker: string, image: int, number: int, size: int, facts: array<string, string>}> $certificates */
function render( array $certificates ): void {
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( sprintf( '%1$s %2$s', __( 'Certificate of authenticity', 'producerkit' ), $certificates[0]['title'] ) ); ?></title>
	<style>
	* { box-sizing: border-box; }
	body { margin: 0; background: #e8e8e8; color: #1a1a1a; font: 16px/1.5 Georgia, "Times New Roman", serif; }
	.bar { padding: 16px; text-align: center; font-family: system-ui, sans-serif; }
	.bar button { padding: 8px 20px; font: inherit; cursor: pointer; }
	.sheet { display: flex; flex-direction: column; width: 100%; max-width: 7.5in; min-height: 9.5in; margin: 0 auto 24px; padding: 0.6in; background: #fff; }
	.kind { margin: 0 0 0.35in; text-align: center; font-size: 0.8rem; font-weight: 400; letter-spacing: 0.18em; text-transform: uppercase; }
	.picture { margin: 0 0 0.35in; text-align: center; }
	.picture img { display: inline-block; width: auto; max-width: 100%; height: auto; max-height: 3.2in; }
	.title { margin: 0; text-align: center; font-size: 1.9rem; font-weight: 400; line-height: 1.2; }
	.maker { margin: 0.3em 0 0; text-align: center; font-size: 1.1rem; }
	.number { margin: 0.3in 0; text-align: center; font-size: 1.5rem; }
	.facts { display: grid; grid-template-columns: max-content 1fr; gap: 6px 20px; width: fit-content; max-width: 100%; margin: 0 auto 0.3in; }
	.facts dt { color: #555; }
	.facts dd { margin: 0; overflow-wrap: anywhere; }
	.promise { max-width: 32em; margin: 0 auto; text-align: center; text-wrap: balance; }
	.sign { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 24px; margin-top: auto; padding-top: 0.6in; }
	.sign span { border-top: 1px solid #1a1a1a; padding-top: 6px; font-size: 0.85rem; }
	@media print {
		@page { margin: 0.5in; }
		body { background: none; }
		.bar { display: none; }
		.sheet { max-width: none; min-height: 0; height: 9.4in; margin: 0; padding: 0.2in; break-after: page; }
		.sheet:last-child { break-after: auto; }
	}
	</style>
</head>
<body>
	<div class="bar"><button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'producerkit' ); ?></button></div>
	<?php foreach ( $certificates as $certificate ) : ?>
		<section class="sheet">
			<h1 class="kind"><?php esc_html_e( 'Certificate of authenticity', 'producerkit' ); ?></h1>
			<?php if ( $certificate['image'] ) : ?>
				<p class="picture"><?php echo wp_get_attachment_image( $certificate['image'], 'large', false, [ 'alt' => '' ] ); ?></p>
			<?php endif; ?>
			<h2 class="title"><?php echo esc_html( $certificate['title'] ); ?></h2>
			<p class="maker"><?php echo esc_html( $certificate['maker'] ); ?></p>
			<p class="number"><?php echo esc_html( Editions\label( [ $certificate['number'] ], $certificate['size'] ) ); ?></p>
			<?php if ( $certificate['facts'] ) : ?>
				<dl class="facts">
					<?php foreach ( $certificate['facts'] as $name => $value ) : ?>
						<dt><?php echo esc_html( (string) $name ); ?></dt>
						<dd><?php echo esc_html( $value ); ?></dd>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>
			<p class="promise">
				<?php
				printf(
					/* translators: %s: how many are in the edition. */
					esc_html__( 'This is one of a limited edition of %s. No more will be made in this edition.', 'producerkit' ),
					esc_html( number_format_i18n( $certificate['size'] ) )
				);
				?>
			</p>
			<div class="sign">
				<span><?php esc_html_e( 'Signature', 'producerkit' ); ?></span>
				<span><?php esc_html_e( 'Year made', 'producerkit' ); ?></span>
				<span><?php esc_html_e( 'Date signed', 'producerkit' ); ?></span>
			</div>
		</section>
	<?php endforeach; ?>
</body>
</html>
	<?php
}
