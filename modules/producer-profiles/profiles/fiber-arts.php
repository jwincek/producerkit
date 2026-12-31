<?php
/**
 * Producer profile: Fiber Arts.
 *
 * Ported from WC Artisan Tools' craft profiles.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'label'          => __( 'Fiber Arts', 'producerkit' ),
	'description'    => __( 'Knitted, woven and stitched textiles.', 'producerkit' ),
	'taxonomies'     => [ 'pkit_material', 'pkit_finish', 'pkit_component' ],
	'names'          => [
		'pkit_material'  => [ __( 'Fiber', 'producerkit' ), __( 'Fibers', 'producerkit' ) ],
		'pkit_component' => [ __( 'Technique', 'producerkit' ), __( 'Techniques', 'producerkit' ) ],
	],
	'producer_names' => [
		'byline'     => __( 'Made by', 'producerkit' ),
		'name_label' => __( 'Studio name', 'producerkit' ),
	],
	'meta_labels'    => [
		'_pkit_source_name'             => [ __( 'Flock / Mill', 'producerkit' ), __( 'Where the fiber came from. Falls back to the post title on the front end if left empty.', 'producerkit' ) ],
		'_pkit_source_history'          => [ __( 'Background', 'producerkit' ), __( 'The story behind this flock or fiber.', 'producerkit' ) ],
		'_pkit_source_processing_notes' => [ __( 'Processing Notes', 'producerkit' ), __( 'How it was scoured, carded, spun and plied.', 'producerkit' ) ],
		'_pkit_production_notes'        => [ __( 'Making Notes', 'producerkit' ), __( 'Shown on the product page. Free-form.', 'producerkit' ) ],
	],
	'sample'         => [
		'unit'        => 'skein',
		'price'       => '$24',
		'place'       => __( 'The Studio', 'producerkit' ),
		'place_blurb' => __( 'Where the fiber is spun, dyed and worked.', 'producerkit' ),
	],
	'terms'          => [
		'pkit_product_type' => [ 'Scarf', 'Blanket', 'Bag', 'Hat', 'Mittens', 'Shawl', 'Wall Hanging', 'Table Runner', 'Pillow', 'Garment' ],
		'pkit_event_type'   => [ 'Open Studio', 'Fiber Festival', 'Workshop', 'Craft Fair' ],
		'pkit_material'     => [ 'Merino Wool', 'Alpaca', 'Cotton', 'Linen', 'Silk', 'Bamboo', 'Hemp', 'Cashmere', 'Mohair', 'Wool Blend' ],
		'pkit_finish'       => [ 'Natural', 'Hand Dyed', 'Plant Dyed', 'Felted', 'Blocked', 'Raw' ],
		'pkit_component'    => [ 'Hand Knit', 'Hand Woven', 'Crocheted', 'Macrame', 'Punch Needle', 'Embroidered', 'Quilted', 'Hand Sewn' ],
	],
];
