<?php
/**
 * Producer profile: Visual Arts Studio.
 *
 * For one person working across several media: a designer who also shoots and
 * sells prints. Painting, Comics and Screen Printing each cover one of those
 * trades well, but ticking all three merges their vocabularies into the same
 * three fields, and a Medium list offering Ring-Spun Cotton beside Oil suits
 * nobody. This is one vocabulary for the mixed practice instead.
 *
 * Edition takes the third field where Painting has Framing. When the same
 * image can be sold many times over, how many exist is the first thing a
 * buyer asks; a frame is an extra on top.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'label'           => __( 'Visual Arts Studio', 'producerkit' ),
	'description'     => __( 'Photography, prints, illustration and graphic design from one studio.', 'producerkit' ),
	// The job starts from the client's own logo, photo or copy.
	'takes_files'     => true,
	'whole_pictures'  => true,
	'taxonomies'      => [ 'pkit_material', 'pkit_finish', 'pkit_component' ],
	'names'           => [
		'pkit_material'  => [ __( 'Medium', 'producerkit' ), __( 'Media', 'producerkit' ) ],
		'pkit_finish'    => [ __( 'Surface', 'producerkit' ), __( 'Surfaces', 'producerkit' ) ],
		'pkit_component' => [ __( 'Edition', 'producerkit' ), __( 'Editions', 'producerkit' ) ],
	],
	// "Work" covers a print for sale and a logo that is only there to be seen.
	// "Product" would be wrong for the second.
	'post_type_names' => [
		'pkit_product' => [ __( 'Work', 'producerkit' ), __( 'Works', 'producerkit' ), __( 'Portfolio', 'producerkit' ) ],
	],
	// A portrait is a commission, but nobody commissions a menu redesign.
	// "Project" is true of both.
	'request_names'   => [
		'singular' => __( 'Project', 'producerkit' ),
		'plural'   => __( 'Projects', 'producerkit' ),
		'menu'     => __( 'Projects', 'producerkit' ),
		'action'   => __( 'Start a project', 'producerkit' ),
	],
	// A website turns on how big it is and who builds it, neither of which
	// "size, colors, how it will be used" would bring up. The questions are for
	// designing one. Building it is another trade.
	'asks_about'      => [
		'website' => [
			'heading'   => __( 'About the website', 'producerkit' ),
			'questions' => [
				'pages'   => [
					'label' => __( 'Which pages do you need designed?', 'producerkit' ),
					'kind'  => 'long',
					'hint'  => __( 'For example: Home, About, Shop and Contact. A rough list is fine.', 'producerkit' ),
				],
				'stage'   => [
					'label'   => __( 'Is this a new website, or a redesign?', 'producerkit' ),
					'kind'    => 'one',
					'options' => [
						'new'      => __( 'A new website', 'producerkit' ),
						'redesign' => __( 'A redesign of the one I have', 'producerkit' ),
					],
				],
				'address' => [
					'label' => __( 'The address of your website now, if you have one', 'producerkit' ),
					'kind'  => 'address',
				],
				'builder' => [
					'label' => __( 'Who will build it, and with what?', 'producerkit' ),
					'kind'  => 'text',
					'hint'  => __( 'For example: my developer, in WordPress. “Not sure yet” is fine too.', 'producerkit' ),
				],
				'brand'   => [
					'label'   => __( 'What do you have already?', 'producerkit' ),
					'kind'    => 'any',
					'options' => [
						'logo'   => __( 'Logo', 'producerkit' ),
						'colors' => __( 'Colors', 'producerkit' ),
						'fonts'  => __( 'Fonts', 'producerkit' ),
					],
				],
			],
			'budgets'   => [ 500, 1000, 2500, 5000 ],
			// A website has no medium.
			'material'  => false,
		],
	],
	'make_names'      => [
		'menu'    => __( 'Print List', 'producerkit' ),
		'to_do'   => __( 'To print', 'producerkit' ),
		'mark'    => __( 'Mark as printed', 'producerkit' ),
		'made'    => __( 'Printed', 'producerkit' ),
		'waiting' => __( 'Printed, not sent yet', 'producerkit' ),
		'again'   => __( 'Print again', 'producerkit' ),
		'nothing' => __( 'Nothing to print right now.', 'producerkit' ),
	],
	'producer_names'  => [
		'byline'     => __( 'Made by', 'producerkit' ),
		'name_label' => __( 'Studio name', 'producerkit' ),
	],
	'meta_labels'     => [
		'_pkit_source_name'             => [ __( 'Printer or Supplier', 'producerkit' ), __( 'Who printed it, or who made the paper. Falls back to the post title on the front end if left empty.', 'producerkit' ) ],
		'_pkit_source_history'          => [ __( 'Background', 'producerkit' ), __( 'Why you work with them.', 'producerkit' ) ],
		'_pkit_source_processing_notes' => [ __( 'Printing Notes', 'producerkit' ), __( 'Paper, inks, process — how the print is made.', 'producerkit' ) ],
		'_pkit_production_notes'        => [ __( 'About This Work', 'producerkit' ), __( 'Shown on the work’s page. Free-form.', 'producerkit' ) ],
		'_pkit_also_appearing'          => [ __( 'Also showing', 'producerkit' ), __( 'Another artist exhibiting alongside you.', 'producerkit' ) ],
	],
	'sample'          => [
		'unit'        => 'each',
		'price'       => '$45',
		'place'       => __( 'The Studio', 'producerkit' ),
		'place_blurb' => __( 'Where the work is made, and where you can see it in person.', 'producerkit' ),
		'long_events' => [ 'Exhibition' ],
		// Named rather than generated: pairing a medium with a type gives
		// "Photography Photograph".
		'products'    => [
			[ 'Foggy Harbor Photograph', 'Photograph', 'Photography' ],
			[ 'Heron Linocut', 'Art Print', 'Linocut' ],
			[ 'Farmers Market Poster', 'Poster', 'Digital Illustration' ],
			[ 'Botanical Card Set', 'Card Set', 'Watercolor' ],
			[ 'Night Train Illustration', 'Illustration', 'Digital Illustration' ],
			// Finished client work: there to be seen, not bought.
			[ 'Bakery Logo', 'Design Project', 'Graphic Design', false ],
			[ 'Wildflower Calendar', 'Calendar', 'Photography' ],
			// Last, because the eighth sample is the sold-out one and an
			// original is the thing there is only one of.
			[ 'Barn Owl Collage', 'Original', 'Collage' ],
		],
	],
	'terms'           => [
		'pkit_product_type' => [ 'Photograph', 'Art Print', 'Poster', 'Illustration', 'Original', 'Card Set', 'Calendar', 'Sticker', 'Zine', 'Website', 'Design Project' ],
		'pkit_material'     => [ 'Photography', 'Digital Illustration', 'Graphic Design', 'Watercolor', 'Ink', 'Linocut', 'Screen Print', 'Letterpress', 'Risograph', 'Collage', 'Mixed Media' ],
		'pkit_finish'       => [ 'Matte Paper', 'Luster Paper', 'Glossy Paper', 'Cotton Rag', 'Cardstock', 'Canvas', 'Metal', 'Wood Panel' ],
		'pkit_component'    => [ 'Open Edition', 'Limited Edition', 'Signed & Numbered', 'Artist Proof', 'One of a Kind' ],
		'pkit_event_type'   => [ 'Exhibition', 'Open Studio', 'Art Fair', 'Print Sale', 'Workshop', 'Artist Talk' ],
		// A print has no growing season. As with the musician profile, the
		// field stays there for anyone who wants it, and starts empty.
		'pkit_season'       => [],
	],
];
