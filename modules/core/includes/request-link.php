<?php
/**
 * A button that goes to the request form, wherever it is.
 *
 * Somebody who has just looked through a portfolio is the likeliest person to
 * want something made, and the form is on another page. An ordinary button
 * would need an address, which isn't known while both pages are drafts and
 * goes wrong if the form moves. So this is WordPress's own Button block with
 * its link filled in as the page is drawn. The theme styles it, and an owner
 * can reword it like any other button.
 *
 * While no visitor can reach the form, there is no button either.
 */

declare(strict_types=1);

namespace ProducerKit\Core\RequestLink;

use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\ProductGrid;
use ProducerKit\DefaultPages;

defined( 'ABSPATH' ) || exit;

/** The block bindings source. Stored in post content, so it cannot be renamed. */
const SOURCE = 'producerkit/request-page';

/** The pattern. The editor stores the name with whatever it inserts. */
const PATTERN = 'producerkit/request-button';

const FORM = 'producerkit/commission-form';

/**
 * The published page with the request form on it, or null.
 *
 * The one from the page checklist if there is a choice, and otherwise the
 * oldest. Found by looking, so a form an owner put on a page of their own
 * counts, and one they took off ours does not.
 */
function page(): ?\WP_Post {
	if ( ! \ProducerKit\is_module_active( 'commissions' ) ) {
		return null;
	}

	$pages = array_filter(
		get_posts(
			[
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'has_password'   => false,
				's'              => FORM,
				'search_columns' => [ 'post_content' ],
				'numberposts'    => 20,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			]
		),
		// A page can mention the block without having it.
		static fn ( \WP_Post $page ): bool => has_block( FORM, $page )
	);

	foreach ( $pages as $page ) {
		if ( 'requests' === get_post_meta( $page->ID, DefaultPages\PAGE_META, true ) ) {
			return $page;
		}
	}

	return array_values( $pages )[0] ?? null;
}

/**
 * Where the button goes, or '' when there is nowhere to go.
 *
 * Nowhere, too, from the page the form is already on.
 */
function url(): string {
	$page = page();

	return null === $page || is_page( $page->ID ) ? '' : (string) get_permalink( $page );
}

add_action( 'init', __NAMESPACE__ . '\\register_source' );

function register_source(): void {
	register_block_bindings_source(
		SOURCE,
		[
			// What an owner sees in the editor, where the button always shows.
			'label'              => __( 'Your request form’s page (hidden until it is published)', 'producerkit' ),
			// Always a string. Null would leave a button that goes nowhere.
			'get_value_callback' => static fn (): string => url(),
		]
	);
}

/** Whether a parsed block is this button. */
function is_ours( array $block ): bool {
	return 'core/button' === ( $block['blockName'] ?? '' )
		&& SOURCE === ( $block['attrs']['metadata']['bindings']['url']['source'] ?? '' );
}

add_filter( 'render_block_core/button', __NAMESPACE__ . '\\drop_dead_button', 10, 2 );

/**
 * Remove the button when it has nowhere to go.
 *
 * @param array<string, mixed> $block Parsed block.
 */
function drop_dead_button( string $html, array $block ): string {
	if ( ! is_ours( $block ) ) {
		return $html;
	}

	$link = new \WP_HTML_Tag_Processor( $html );

	return $link->next_tag( 'a' ) && '' !== (string) $link->get_attribute( 'href' ) ? $html : '';
}

add_filter( 'render_block_core/buttons', __NAMESPACE__ . '\\drop_empty_row', 10, 2 );

/**
 * And the row it was in, if that leaves it empty. It would still take up space.
 *
 * @param array<string, mixed> $block Parsed block.
 */
function drop_empty_row( string $html, array $block ): string {
	if ( ! array_filter( $block['innerBlocks'] ?? [], __NAMESPACE__ . '\\is_ours' ) ) {
		return $html;
	}

	return str_contains( $html, 'wp-block-button__link' ) ? $html : '';
}

/**
 * The button as post content, saying what this trade says: "Start a project",
 * "Ask about bulk orders".
 */
function button_markup(): string {
	$button = [
		'core/button',
		[
			'content'  => esc_html( Vocabulary\action() ),
			'metadata' => [
				'bindings' => [
					'url' => [ 'source' => SOURCE ],
				],
			],
		],
		[],
	];

	return ProductGrid\to_markup( [ 'core/buttons', [ 'align' => 'wide' ], [ $button ] ] );
}

/** Whether a page has the button on it. */
function is_on( \WP_Post $page ): bool {
	return str_contains( $page->post_content, '"' . SOURCE . '"' );
}

// After the category, which the grid's pattern registers.
add_action( 'init', __NAMESPACE__ . '\\register_pattern', 21 );

/**
 * For a page that already exists.
 */
function register_pattern(): void {
	if ( ! \ProducerKit\is_module_active( 'commissions' ) ) {
		return;
	}

	register_block_pattern(
		PATTERN,
		[
			/* translators: %s: what the button says, e.g. "Start a project". */
			'title'       => sprintf( __( '“%s” button', 'producerkit' ), Vocabulary\action() ),
			'description' => __( 'Goes to the page with your request form. Hidden until that page is published.', 'producerkit' ),
			'categories'  => [ 'producerkit' ],
			'keywords'    => [ __( 'request', 'producerkit' ), __( 'commission', 'producerkit' ), __( 'contact', 'producerkit' ) ],
			'content'     => button_markup(),
		]
	);
}
