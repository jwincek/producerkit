<?php
/**
 * Producer profile: Bakery.
 *
 * Frequently runs alongside the farm profile rather than instead of it — a
 * grower who mills and bakes, or two businesses sharing one site. The Source
 * post type already models that join: a loaf links to the grain it came from,
 * and `_pkit_source_processing_notes` records the step between them.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'label'           => __( 'Bakery', 'producerkit' ),
	'description'     => __( 'Bread and pastry, graded by flour and method.', 'producerkit' ),
	'request_is_work' => false,
	'from_a_stand'    => true,
	'taxonomies'      => [ 'pkit_material', 'pkit_finish', 'pkit_component' ],
	'names'           => [
		'pkit_material'  => [ __( 'Flour', 'producerkit' ), __( 'Flours', 'producerkit' ) ],
		'pkit_finish'    => [ __( 'Method', 'producerkit' ), __( 'Methods', 'producerkit' ) ],
		'pkit_component' => [ __( 'Add-in', 'producerkit' ), __( 'Add-ins', 'producerkit' ) ],
	],
	'post_type_names' => [
		'pkit_product' => [ '', '', __( 'Bakery', 'producerkit' ) ],
	],
	'request_names'   => [
		'singular' => __( 'Special Order', 'producerkit' ),
		'plural'   => __( 'Special Orders', 'producerkit' ),
		'menu'     => __( 'Special Orders', 'producerkit' ),
		'action'   => __( 'Order something special', 'producerkit' ),
	],
	'producer_names'  => [
		'byline'     => __( 'Baked by', 'producerkit' ),
		'name_label' => __( 'Bakery name', 'producerkit' ),
	],
	'meta_labels'     => [
		'_pkit_source_name'             => [ __( 'Mill / Farm', 'producerkit' ), __( 'Who grew or milled it. Falls back to the post title on the front end if left empty.', 'producerkit' ) ],
		'_pkit_source_processing_notes' => [ __( 'Milling Notes', 'producerkit' ), __( 'Grind, extraction rate, how fresh it was milled.', 'producerkit' ) ],
		'_pkit_production_notes'        => [ __( 'Baking Notes', 'producerkit' ), __( 'Shown on the product page. Free-form.', 'producerkit' ) ],
		'_pkit_also_appearing'          => [ __( 'Sharing the table', 'producerkit' ), __( 'Another baker or maker selling alongside you.', 'producerkit' ) ],
	],
	'sample'          => [
		'unit'        => 'loaf',
		'price'       => '$9',
		'place'       => __( 'The Bakehouse', 'producerkit' ),
		'place_blurb' => __( 'Where the baking happens, and where you collect.', 'producerkit' ),
	],
	'terms'           => [
		'pkit_product_type' => [ 'Sourdough', 'Baguette', 'Focaccia', 'Bagel', 'Croissant', 'Rye Loaf', 'Brioche', 'Pastry', 'Cookie', 'Scone' ],
		'pkit_material'     => [ 'Bread Flour', 'Whole Wheat', 'Rye', 'Spelt', 'Einkorn', 'Semolina', 'All-Purpose' ],
		'pkit_finish'       => [ 'Naturally Leavened', 'Yeasted', 'Enriched', 'Laminated', 'Par-Baked' ],
		'pkit_component'    => [ 'Seeded', 'Olive', 'Walnut', 'Raisin', 'Chocolate', 'Cheese', 'Herb', 'Plain' ],
		'pkit_event_type'   => [ 'Bake Day', 'Bread Class', 'Market', 'Pop-Up' ],
	],
];
