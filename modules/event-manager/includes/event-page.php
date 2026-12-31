<?php
/**
 * The RSVP form on an event's own page.
 *
 * The page said how many were coming, and left whoever read it to find the
 * list or the card with the form. Every card links here, and so does the
 * email, so this is where people arrive.
 */

declare(strict_types=1);

namespace ProducerKit\EventManager\EventPage;

use ProducerKit\Core\EventTimes;
use ProducerKit\EventManager\Render;
use ProducerKit\EventManager\REST;

defined( 'ABSPATH' ) || exit;

// After the details, which Core\SingleContent adds at 20.
add_filter( 'the_content', __NAMESPACE__ . '\\add_form', 21 );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_style' );

/**
 * Whether an event's page takes, or has stopped taking, RSVPs.
 *
 * Nothing at all once it is over or cancelled: the page says so already.
 */
function has_rsvps( int $event_id ): bool {
	return (bool) get_post_meta( $event_id, '_pkit_rsvp_enabled', true )
		&& ! get_post_meta( $event_id, '_pkit_cancelled', true )
		&& ! EventTimes\is_over( $event_id );
}

/** In time for the head. A classic theme has printed it before the content. */
function enqueue_style(): void {
	if ( is_singular( 'pkit_event' ) && has_rsvps( get_queried_object_id() ) ) {
		wp_enqueue_style( 'pkit-rsvp' );
	}
}

function add_form( string $content ): string {
	$post = get_post();

	// Only the event the page is about, and not a summary of it.
	if ( ! $post || ! is_singular( 'pkit_event' ) || get_queried_object_id() !== $post->ID || doing_filter( 'get_the_excerpt' ) ) {
		return $content;
	}

	if ( post_password_required( $post ) || ! has_rsvps( $post->ID ) ) {
		return $content;
	}

	// The owner has put an Event Card or an Event List in the description.
	if ( str_contains( $content, ' id="' . Render\rsvp_id_prefix( $post->ID ) ) ) {
		return $content;
	}

	return $content . form( $post );
}

function form( \WP_Post $post ): string {
	$event = REST\build_event_data( $post );

	wp_enqueue_script_module( generate_block_asset_handle( 'producerkit/event-card', 'viewScriptModule' ) );

	$context = wp_interactivity_data_wp_context(
		[ 'restBase' => esc_url_raw( rest_url( 'producerkit/v1' ) ) ] + Render\rsvp_context( $event )
	);

	$html = '<section class="pkit-single-rsvp" id="rsvp" aria-labelledby="rsvp-title" data-wp-interactive="producerkit" ' . $context . '>'
		. '<h2 class="pkit-single-rsvp__title" id="rsvp-title">' . esc_html__( 'RSVP', 'producerkit' ) . '</h2>'
		. Render\render_rsvp( $event )
		. '</section>';

	// WordPress does this for blocks, and this is not one. Without it, what is
	// for after a booking shows until the script has loaded.
	return wp_interactivity_process_directives( $html );
}
