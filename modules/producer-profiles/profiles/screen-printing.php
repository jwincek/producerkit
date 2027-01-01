<?php
/**
 * Producer profile: Screen Printing.
 *
 * Substrate, ink and colour count are the three things a print shop quotes
 * from, so they take the three optional axes directly. Often runs alongside
 * the Musician profile — a band printing its own shirts is both trades at
 * once, which is what multi-profile is for.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'label'          => __( 'Screen Printing', 'producerkit' ),
	'description'    => __( 'Printed shirts, totes and posters, priced by substrate, ink and color count.', 'producerkit' ),
	// The job starts from the customer's own artwork.
	'takes_files'     => true,
	'whole_pictures' => true,
	'taxonomies'     => [ 'pkit_material', 'pkit_finish', 'pkit_component' ],
	'names'          => [
		'pkit_material'  => [ __( 'Substrate', 'producerkit' ), __( 'Substrates', 'producerkit' ) ],
		'pkit_finish'    => [ __( 'Ink', 'producerkit' ), __( 'Inks', 'producerkit' ) ],
		'pkit_component' => [ __( 'Colors', 'producerkit' ), __( 'Colors', 'producerkit' ) ],
	],
	'make_names'     => [
		'menu'    => __( 'Print List', 'producerkit' ),
		'to_do'   => __( 'To print', 'producerkit' ),
		'mark'    => __( 'Mark as printed', 'producerkit' ),
		'made'    => __( 'Printed', 'producerkit' ),
		'waiting' => __( 'Printed, not sent yet', 'producerkit' ),
		'again'   => __( 'Print again', 'producerkit' ),
		'nothing' => __( 'Nothing to print right now.', 'producerkit' ),
	],
	'producer_names' => [
		'byline'     => __( 'Printed by', 'producerkit' ),
		'name_label' => __( 'Print shop name', 'producerkit' ),
	],
	'meta_labels'    => [
		'_pkit_source_name'             => [ __( 'Blank Supplier', 'producerkit' ), __( 'Who supplied the blanks. Falls back to the post title on the front end if left empty.', 'producerkit' ) ],
		'_pkit_source_history'          => [ __( 'Background', 'producerkit' ), __( 'The story behind this blank or supplier.', 'producerkit' ) ],
		'_pkit_source_processing_notes' => [ __( 'Printing Notes', 'producerkit' ), __( 'Inks, mesh, cure — how it was printed.', 'producerkit' ) ],
		'_pkit_production_notes'        => [ __( 'Printing Notes', 'producerkit' ), __( 'Shown on the product page. Free-form.', 'producerkit' ) ],
	],
	'sample'         => [
		'unit'        => 'each',
		'price'       => '$28',
		'place'       => __( 'The Print Shop', 'producerkit' ),
		'place_blurb' => __( 'Where the screens are burned and the work is printed.', 'producerkit' ),
	],
	'terms'          => [
		'pkit_product_type' => [ 'T-Shirt', 'Long Sleeve', 'Hoodie', 'Crewneck', 'Tote Bag', 'Poster', 'Art Print', 'Tea Towel', 'Patch', 'Sticker' ],
		'pkit_material'     => [ 'Ring-Spun Cotton', 'Heavyweight Cotton', 'Tri-Blend', 'Poly-Cotton', 'Organic Cotton', 'Canvas', 'Cover Stock', 'French Paper', 'Newsprint' ],
		'pkit_finish'       => [ 'Water-Based', 'Discharge', 'Plastisol', 'Puff', 'Metallic', 'Glow in the Dark', 'Soft Hand' ],
		'pkit_component'    => [ '1 Color', '2 Color', '3 Color', '4 Color', 'Halftone', 'Split Fountain', 'Full Bleed' ],
		'pkit_event_type'   => [ 'Print Sale', 'Studio Sale', 'Market', 'Workshop', 'Live Printing' ],
	],
];
