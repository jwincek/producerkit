<?php
/**
 * Producer profile: Author.
 *
 * A writer selling their own books — at readings, at fairs, and by post.
 * Binding and edition are the two axes that actually change the price, which
 * is why they take Material and Finish rather than anything about genre.
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

return [
	'label'           => __( 'Author', 'producerkit' ),
	'description'     => __( 'Self-published and small-press books, sold at readings and by post.', 'producerkit' ),
	'request_is_work' => false,
	'whole_pictures'  => true,
	'taxonomies'      => [ 'pkit_material', 'pkit_finish', 'pkit_component' ],
	'names'           => [
		'pkit_material'  => [ __( 'Binding', 'producerkit' ), __( 'Bindings', 'producerkit' ) ],
		'pkit_finish'    => [ __( 'Edition', 'producerkit' ), __( 'Editions', 'producerkit' ) ],
		'pkit_component' => [ __( 'Extra', 'producerkit' ), __( 'Extras', 'producerkit' ) ],
	],
	'post_type_names' => [
		'pkit_product' => [ __( 'Title', 'producerkit' ), __( 'Titles', 'producerkit' ), __( 'Titles', 'producerkit' ) ],
	],
	'request_names'   => [
		'singular' => __( 'Request', 'producerkit' ),
		'plural'   => __( 'Requests', 'producerkit' ),
		'menu'     => __( 'Requests', 'producerkit' ),
		'action'   => __( 'Request a signed copy or an appearance', 'producerkit' ),
	],
	'producer_names'  => [
		'byline'     => __( 'Written by', 'producerkit' ),
		'name_label' => __( 'Pen name or imprint', 'producerkit' ),
	],
	'meta_labels'     => [
		'_pkit_production_notes' => [ __( 'Book Notes', 'producerkit' ), __( 'Shown on the book page. Free-form.', 'producerkit' ) ],
		'_pkit_also_appearing'   => [ __( 'Also reading', 'producerkit' ), __( 'Who else is on the bill.', 'producerkit' ) ],
	],
	'sample'          => [
		'unit'        => 'copy',
		'price'       => '$18',
		'place'       => __( 'The Desk', 'producerkit' ),
		'place_blurb' => __( 'Where the writing happens, and where orders are posted from.', 'producerkit' ),
	],
	'terms'           => [
		'pkit_product_type' => [ 'Novel', 'Novella', 'Short Stories', 'Poetry', 'Chapbook', 'Zine', 'Anthology', 'Non-fiction', 'Illustrated', 'Childrens' ],
		'pkit_material'     => [ 'Hardcover', 'Trade Paperback', 'Mass Market', 'Perfect Bound', 'Saddle Stitched', 'Hand Sewn', 'Spiral Bound' ],
		'pkit_finish'       => [ 'First Edition', 'Second Printing', 'Signed', 'Numbered', 'Lettered', 'Advance Copy', 'Standard' ],
		'pkit_component'    => [ 'Dust Jacket', 'Bookplate', 'Slipcase', 'Broadside', 'Postcard', 'None' ],
		'pkit_event_type'   => [ 'Reading', 'Book Launch', 'Signing', 'Workshop', 'Book Fair', 'Panel' ],
	],
];
