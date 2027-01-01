<?php
/**
 * The Product Grid, as a block and as page content.
 *
 * It is a Query Loop set up to show the catalog. Three things need it: the
 * editor, to insert one; the page checklist on the dashboard, to write a page
 * containing one; and the "section" pattern, for a page that already exists.
 * So it is described once, here, as a block template. The editor is handed the
 * template, and to_markup() writes it out as post content for the other two.
 */

declare(strict_types=1);

namespace ProducerKit\Core\ProductGrid;

use ProducerKit\Core\ProductFields;

defined( 'ABSPATH' ) || exit;

/** The Query Loop variation. Stored in post content, so it cannot be renamed. */
const VARIATION = 'producerkit/product-grid';

/** The pattern. The editor stores the name with whatever it inserts. */
const PATTERN = 'producerkit/product-grid-section';

/**
 * The look that shows all of a picture. Stored in post content, as the class
 * `is-style-pkit-whole-picture`, so it cannot be renamed.
 */
const WHOLE_PICTURE = 'pkit-whole-picture';

/** How many products are on a page of the grid, and how wide each is at least. */
const PER_PAGE  = 12;
const MIN_WIDTH = '16rem';

/**
 * The same for a section, where six fill two rows of three. Wider, so that
 * common theme widths fit three across and not four, which would leave a gap.
 */
const PER_SECTION       = 6;
const SECTION_MIN_WIDTH = '22rem';

/**
 * The Query Loop's own attributes.
 *
 * @return array<string, mixed>
 */
function attributes( int $per_page = PER_PAGE ): array {
	return [
		'namespace' => VARIATION,
		'query'     => [
			'perPage'  => $per_page,
			'pages'    => 0,
			'offset'   => 0,
			'postType' => 'pkit_product',
			'order'    => 'desc',
			'orderBy'  => 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => [],
			'sticky'   => '',
			'inherit'  => false,
		],
	];
}

/**
 * Whether a new grid starts out showing all of each picture.
 *
 * A square crop is tidy, and costs a loaf or a mug nothing. It cuts the edges
 * off a print, and the title off a book cover.
 */
function starts_whole(): bool {
	/**
	 * Filters whether new product grids show all of each picture.
	 *
	 * Either way, an owner can switch a grid over in the editor.
	 *
	 * @param bool $whole False for a square crop.
	 */
	return (bool) apply_filters( 'pkit_whole_pictures', false );
}

/**
 * What goes inside it, as [ name, attributes, inner blocks ].
 *
 * The shape is the editor's own for a block template.
 *
 * @param bool   $paged     Whether to offer more pages. A section shows the
 *                          newest few and links to the rest.
 * @param string $min_width How narrow a product may get before one fewer fits.
 * @return array<int, array{0: string, 1: array<string, mixed>, 2: array}>
 */
function inner_blocks( bool $paged = true, string $min_width = MIN_WIDTH ): array {
	// The space is square in both looks, so the names under the pictures line up.
	$picture = [
		'isLink'      => true,
		'aspectRatio' => '1',
		'sizeSlug'    => 'large',
	];

	if ( starts_whole() ) {
		$picture['className'] = 'is-style-' . WHOLE_PICTURE;
	}

	$card = [
		[ 'core/post-featured-image', $picture, [] ],
		[
			'core/post-title',
			[
				'isLink'   => true,
				'level'    => 3,
				'fontSize' => 'medium',
			],
			[],
		],
		bound_paragraph( 'price' ),
		bound_paragraph( 'status' ),
	];

	$blocks = [
		[
			'core/post-template',
			[
				'layout' => [
					'type'               => 'grid',
					'minimumColumnWidth' => $min_width,
				],
			],
			[
				[ 'core/group', [ 'style' => [ 'spacing' => [ 'blockGap' => '0.5rem' ] ] ], $card ],
			],
		],
	];

	if ( $paged ) {
		// Named one by one. The editor would fill an empty pagination block in
		// by itself, but a page that is never opened there would have no links.
		$blocks[] = [
			'core/query-pagination',
			[],
			[
				[ 'core/query-pagination-previous', [], [] ],
				[ 'core/query-pagination-numbers', [], [] ],
				[ 'core/query-pagination-next', [], [] ],
			],
		];
	}

	$blocks[] = [
		'core/query-no-results',
		[],
		[
			[ 'core/paragraph', [ 'content' => esc_html__( 'Nothing here yet. Check back soon.', 'producerkit' ) ], [] ],
		],
	];

	return $blocks;
}

/**
 * A paragraph that shows one of the product's fields.
 *
 * @return array{0: string, 1: array<string, mixed>, 2: array}
 */
function bound_paragraph( string $field ): array {
	return [
		'core/paragraph',
		[
			'fontSize' => 'small',
			'metadata' => [
				// What List View calls it. Otherwise both are "Paragraph".
				'name'     => ProductFields\fields()[ $field ] ?? $field,
				'bindings' => [
					'content' => [
						'source' => ProductFields\SOURCE,
						'args'   => [ 'field' => $field ],
					],
				],
			],
		],
		[],
	];
}

/**
 * One block of a template as post content.
 *
 * WordPress can only do this in the browser, because the HTML around a static
 * block comes from its JavaScript. So this knows the static blocks used here
 * and in request-link.php, and no others. The rest are drawn by the server and need no HTML.
 *
 * `content` is HTML, as it is in the editor, so escape it before it gets here.
 *
 * @param array{0: string, 1?: array<string, mixed>, 2?: array} $block
 */
function to_markup( array $block ): string {
	$name  = $block[0];
	$attrs = $block[1] ?? [];
	$inner = implode( "\n\n", array_map( __NAMESPACE__ . '\\to_markup', $block[2] ?? [] ) );
	$align = isset( $attrs['align'] ) ? ' align' . $attrs['align'] : '';
	$text  = (string) ( $attrs['content'] ?? '' );

	// Kept in the HTML, not in the block's comment.
	unset( $attrs['content'] );

	$html = match ( $name ) {
		'core/query'     => sprintf( '<div class="wp-block-query%s">%s</div>', esc_attr( $align ), $inner ),
		'core/group'     => sprintf( '<div class="wp-block-group%s">%s</div>', esc_attr( $align ), $inner ),
		'core/buttons'   => sprintf( '<div class="wp-block-buttons%s">%s</div>', esc_attr( $align ), $inner ),
		'core/button'    => sprintf( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">%s</a></div>', $text ),
		'core/heading'   => sprintf( '<h2 class="wp-block-heading">%s</h2>', $text ),
		'core/paragraph' => isset( $attrs['fontSize'] )
			? sprintf( '<p class="has-%s-font-size">%s</p>', esc_attr( $attrs['fontSize'] ), $text )
			: sprintf( '<p>%s</p>', $text ),
		default          => $inner,
	};

	return get_comment_delimited_block_content( $name, $attrs, '' === $html ? '' : "\n" . $html . "\n" );
}

/**
 * The whole catalog, for a page of its own.
 */
function page_markup(): string {
	return to_markup( [ 'core/query', [ 'align' => 'wide' ] + attributes(), inner_blocks() ] );
}

/**
 * The newest few under a heading, for part of a page.
 *
 * @param string $more_url Where the rest is, or '' to leave the link out.
 */
function section_markup( string $more_url = '' ): string {
	$blocks = [
		[ 'core/heading', [ 'content' => esc_html( label() ) ], [] ],
		[ 'core/query', attributes( PER_SECTION ), inner_blocks( false, SECTION_MIN_WIDTH ) ],
	];

	if ( '' !== $more_url ) {
		$blocks[] = [
			'core/paragraph',
			[
				'content' => sprintf(
					'<a href="%s">%s</a>',
					esc_url( $more_url ),
					esc_html__( 'See everything', 'producerkit' )
				),
			],
			[],
		];
	}

	return to_markup( [ 'core/group', [ 'align' => 'wide' ], $blocks ] );
}

/**
 * What this trade calls its catalog: "Portfolio", "Merch", "Catalog".
 */
function label(): string {
	$type = get_post_type_object( 'pkit_product' );

	return $type ? (string) $type->labels->menu_name : __( 'Catalog', 'producerkit' );
}

/**
 * What the section is called in the editor's list of patterns.
 */
function pattern_title(): string {
	/* translators: %s: what this trade calls its catalog, e.g. "Portfolio". */
	return sprintf( __( '%s section', 'producerkit' ), label() );
}

add_action( 'init', __NAMESPACE__ . '\\register_look' );

/**
 * Offer "Whole picture" beside the default look of a featured image.
 *
 * It is a block style, so the editor already has the switch for it, with a
 * preview. It belongs to WordPress's picture block rather than to the grid,
 * because that is what somebody clicks on when it is the picture they mean.
 */
function register_look(): void {
	register_block_style(
		'core/post-featured-image',
		[
			'name'         => WHOLE_PICTURE,
			'label'        => __( 'Whole picture', 'producerkit' ),
			// Loads it in the editor.
			'style_handle' => WHOLE_PICTURE,
		]
	);
}

add_filter( 'render_block_core/post-featured-image', __NAMESPACE__ . '\\finish_look', 10, 2 );

/**
 * Give a picture shown whole its rules, and tell them its shape.
 *
 * WordPress loads a block style's file too, but starts watching for the block
 * as it prints the head. A block theme has drawn the whole page by then.
 *
 * The shape is for phones, where a picture takes its own height. A browser
 * ignores the real one while `sizes` is "auto", which WordPress makes it on
 * any picture further down the page.
 *
 * @param array<string, mixed> $block
 */
function finish_look( string $html, array $block ): string {
	if ( '' === $html || ! str_contains( (string) ( $block['attrs']['className'] ?? '' ), 'is-style-' . WHOLE_PICTURE ) ) {
		return $html;
	}

	wp_enqueue_style( WHOLE_PICTURE );

	$picture = new \WP_HTML_Tag_Processor( $html );

	// A height somebody typed in is the height they want, on a phone too.
	if ( ! empty( $block['attrs']['height'] ) || ! $picture->next_tag( 'img' ) ) {
		return $html;
	}

	$width  = (int) $picture->get_attribute( 'width' );
	$height = (int) $picture->get_attribute( 'height' );

	if ( $width > 0 && $height > 0 ) {
		$style = rtrim( (string) $picture->get_attribute( 'style' ), '; ' );
		$picture->set_attribute( 'style', ltrim( "{$style};--pkit-shape:{$width}/{$height}", ';' ) );
	}

	return $picture->get_updated_html();
}

// After the post types, which the title is worded from.
add_action( 'init', __NAMESPACE__ . '\\register_pattern', 20 );

function register_pattern(): void {
	register_block_pattern_category( 'producerkit', [ 'label' => __( 'ProducerKit', 'producerkit' ) ] );

	register_block_pattern(
		PATTERN,
		[
			'title'         => pattern_title(),
			'description'   => __( 'Your newest work under a heading, for part of a page.', 'producerkit' ),
			'categories'    => [ 'producerkit' ],
			'keywords'      => [ __( 'portfolio', 'producerkit' ), __( 'gallery', 'producerkit' ), __( 'shop', 'producerkit' ) ],
			'viewportWidth' => 1200,
			// A file, so that WordPress works the content out only when
			// somebody asks for it and not on every request.
			'filePath'      => dirname( __DIR__ ) . '/patterns/product-grid-section.php',
		]
	);
}

/**
 * The grid as the editor script needs it.
 *
 * @return array{name: string, attributes: array<string, mixed>, innerBlocks: array}
 */
function for_editor(): array {
	return [
		'name'        => VARIATION,
		'attributes'  => [ 'align' => 'wide' ] + attributes(),
		'innerBlocks' => array_map( __NAMESPACE__ . '\\for_json', inner_blocks() ),
	];
}

/**
 * PHP writes an empty array as a JSON list, and block attributes are an object.
 *
 * @param array{0: string, 1: array<string, mixed>, 2: array} $block
 */
function for_json( array $block ): array {
	return [ $block[0], (object) $block[1], array_map( __NAMESPACE__ . '\\for_json', $block[2] ) ];
}
