<?php
/**
 * Admin Bar quick-toggle for whether a location is open.
 *
 * Supports multiple locations. Each gets its own toggle action
 * and inline message input. Updates apply via REST without page
 * reload — the admin bar DOM updates in place.
 */

declare(strict_types=1);

namespace ProducerKit\LocationStatus\AdminBar;

use ProducerKit\AdminAssets;
use ProducerKit\Core\Locations;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_nodes', 100 );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\load' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\load' );

/**
 * What the top bar says about each location.
 *
 * @return array<array{post: \WP_Post, is_open: bool, message: string}>
 */
function get_data(): array {
	return array_map(
		static fn ( \WP_Post $place ): array => [
			'post'    => $place,
			'is_open' => Locations\is_open( $place->ID ),
			'message' => (string) get_post_meta( $place->ID, '_pkit_status_message', true ),
		],
		Locations\with_switch()
	);
}

function add_nodes( \WP_Admin_Bar $bar ): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$places = get_data();
	if ( empty( $places ) ) {
		return;
	}

	$text       = script_text();
	$total      = count( $places );
	$single     = $total === 1;
	$open_count = count( array_filter( $places, fn ( $d ) => $d['is_open'] ) );

	// Top-level node.
	if ( $single ) {
		$d         = $places[0];
		$top_title = sprintf(
			'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s%s',
			$d['is_open'] ? 'open' : 'closed',
			esc_html( sprintf( $text[ $d['is_open'] ? 'open' : 'closed' ], $d['post']->post_title ) ),
			$d['message'] ? ' &mdash; <span class="pkit-ab-msg">' . esc_html( $d['message'] ) . '</span>' : '',
		);
	} else {
		$top_title = sprintf(
			'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s',
			$open_count > 0 ? 'open' : 'closed',
			sprintf( $text['count'], $open_count, $total ),
		);
	}

	$bar->add_node(
		[
			'id'    => 'pkit-locations',
			'title' => $top_title,
			'href'  => '#',
			'meta'  => [ 'class' => 'pkit-ab-locations' ],
		]
	);

	// A node for each.
	foreach ( $places as $d ) {
		$place   = $d['post'];
		$id      = $place->ID;
		$is_open = $d['is_open'];
		$message = $d['message'];

		// With more than one, each gets a parent node.
		if ( ! $single ) {
			$bar->add_node(
				[
					'id'     => 'pkit-location-' . $id,
					'parent' => 'pkit-locations',
					'title'  => sprintf(
						'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s%s',
						$is_open ? 'open' : 'closed',
						esc_html( $place->post_title ),
						$message ? ' <span class="pkit-ab-msg">&mdash; ' . esc_html( $message ) . '</span>' : '',
					),
					'href'   => '#',
					'meta'   => [ 'class' => 'pkit-ab-location' ],
				]
			);
		}

		$parent = $single ? 'pkit-locations' : 'pkit-location-' . $id;

		// Toggle action.
		$bar->add_node(
			[
				'id'     => 'pkit-location-' . $id . '-toggle',
				'parent' => $parent,
				'title'  => $text[ $is_open ? 'toClose' : 'toOpen' ],
				'href'   => '#',
				// The script takes the location from this node's ID. WordPress
				// prints no data-* given here.
				'meta'   => [ 'class' => 'pkit-ab-toggle' ],
			]
		);

		// Inline message input.
		$input_html = sprintf(
			'<label class="screen-reader-text" for="pkit-ab-msg-%1$d">%2$s</label>'
			. '<input type="text" id="pkit-ab-msg-%1$d" class="pkit-ab-msg-input"'
			. ' placeholder="%3$s" value="%4$s" data-location-id="%1$d" />'
			. '<button type="button" class="pkit-ab-msg-save" data-location-id="%1$d">%5$s</button>',
			$id,
			esc_attr__( 'Status message', 'producerkit' ),
			esc_attr__( "Status message\u{2026}", 'producerkit' ),
			esc_attr( $message ),
			esc_html__( 'Save', 'producerkit' ),
		);

		$bar->add_node(
			[
				'id'     => 'pkit-location-' . $id . '-message',
				'parent' => $parent,
				'title'  => $input_html,
				'href'   => false,
				'meta'   => [ 'class' => 'pkit-ab-msg-form' ],
			]
		);

		$edit_url = get_edit_post_link( $id, 'raw' );
		if ( $edit_url ) {
			$bar->add_node(
				[
					'id'     => 'pkit-location-' . $id . '-edit',
					'parent' => $parent,
					'title'  => __( 'Edit Location', 'producerkit' ),
					'href'   => $edit_url,
				]
			);
		}
	}
}

/**
 * What the nodes above and the bar's script say.
 *
 * @return array<string, string>
 */
function script_text(): array {
	return [
		/* translators: %s: name of a location. */
		'open'      => __( '%s: open', 'producerkit' ),
		/* translators: %s: name of a location. */
		'closed'    => __( '%s: closed', 'producerkit' ),
		'toOpen'    => __( 'Mark as open', 'producerkit' ),
		'toClose'   => __( 'Mark as closed', 'producerkit' ),
		/* translators: %1$d: number of open locations, %2$d: total number of locations. */
		'count'     => __( 'Locations (%1$d/%2$d open)', 'producerkit' ),
		'updating'  => __( 'Updating…', 'producerkit' ),
		'overruled' => __( 'Its schedule or season decides this', 'producerkit' ),
		'failed'    => __( 'Not updated. Reload and try again.', 'producerkit' ),
		'save'      => __( 'Save', 'producerkit' ),
		'notSaved'  => __( 'Not saved', 'producerkit' ),
	];
}

/** Wherever the bar is, on the site and in the admin. */
function load(): void {
	if ( ! is_admin_bar_showing() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$places = new \stdClass();
	foreach ( get_data() as $d ) {
		$id          = $d['post']->ID;
		$places->$id = [
			'name'    => $d['post']->post_title,
			'isOpen'  => $d['is_open'],
			'message' => $d['message'],
		];
	}

	if ( [] === (array) $places ) {
		return;
	}

	// After WordPress's own, which resets everything in the bar.
	AdminAssets\add_style( 'bar', [ 'admin-bar' ] );
	AdminAssets\add_script(
		'bar',
		AdminAssets\rest() + [
			'places' => $places,
			'text'   => script_text(),
		]
	);
}
