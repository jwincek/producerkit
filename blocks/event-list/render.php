<?php
/**
 * Server-side render for producerkit.
 *
 * Renders upcoming events with Interactivity API directives
 * for type filtering and inline RSVP form submission.
 *
 * @var array    $attributes
 * @var string   $content
 * @var WP_Block $block
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$show_past         = (bool) ( $attributes['showPastEvents'] ?? false );
$per_page          = (int) ( $attributes['perPage'] ?? 10 );
$show_images       = (bool) ( $attributes['showImages'] ?? true );
$show_rsvp         = (bool) ( $attributes['showRsvp'] ?? true );
$show_location     = (bool) ( $attributes['showLocation'] ?? true );
$show_type_filters = (bool) ( $attributes['showTypeFilters'] ?? true );
$event_type        = (string) ( $attributes['eventType'] ?? '' );
$empty_message     = trim( (string) ( $attributes['emptyMessage'] ?? '' ) );

if ( '' === $empty_message ) {
	$empty_message = __( 'No upcoming events right now — check back soon!', 'producerkit' );
}

// Fetch upcoming events.
$request = new \WP_REST_Request( 'GET', '/producerkit/v1/events/upcoming' );
$request->set_param( 'per_page', $per_page );
$request->set_param( 'event_type', $event_type );
$response = \ProducerKit\EventManager\REST\get_upcoming_events( $request );
$upcoming = $response->get_data();

// Fetch past events if enabled.
$past = [];
if ( $show_past ) {
	$past_request = new \WP_REST_Request( 'GET', '/producerkit/v1/events/past' );
	$past_request->set_param( 'per_page', $per_page );
	$past_request->set_param( 'event_type', $event_type );
	$past_response = \ProducerKit\EventManager\REST\get_past_events( $past_request );
	$past          = $past_response->get_data();
}

// The types to offer as filters: those in this list. A type whose events are
// all over used to get a button that emptied the page. A list limited to one
// type has nothing to choose between.
$filter_types = [];
if ( $show_type_filters && '' === $event_type ) {
	foreach ( array_merge( $upcoming, $past ) as $event ) {
		$filter_types += array_combine( $event['event_slugs'], $event['event_types'] );
	}
	natcasesort( $filter_types );
}

// A section goes when none of its events are of the chosen type, so its
// heading isn't left over nothing.
$types_in = static fn( array $events ): array => array_values( array_unique( array_merge( ...array_column( $events, 'event_slugs' ) ) ) );

$has_events = ! empty( $upcoming ) || ! empty( $past );

// The visitor's choice belongs to this list alone. Kept in the page's shared
// state, choosing a type in one list emptied any other beside it.
$context = [
	'showPast'        => $show_past,
	'activeEventType' => '',
	'restBase'        => esc_url_raw( rest_url( 'producerkit/v1' ) ),
];

$wrapper_attrs = get_block_wrapper_attributes(
	[
		'class' => 'pkit-event-list',
	]
);
?>

<div
	<?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes(). ?>
	data-wp-interactive="producerkit"
	<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns a pre-escaped data-wp-context attribute. ?>
>
	<?php if ( ! $has_events ) : ?>
		<p class="pkit-event-list__empty"><?php echo esc_html( $empty_message ); ?></p>
	<?php else : ?>

		<!-- ── Type filters ── -->
		<?php if ( count( $filter_types ) > 1 ) : ?>
			<div class="pkit-event-list__filters">
				<button
					type="button"
					class="pkit-event-list__filter-btn pkit-event-list__filter-btn--active"
					data-wp-on--click="actions.setEventTypeFilter"
					data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'filterType' => '' ] ) ); ?>'
					data-wp-class--pkit-event-list__filter-btn--active="state.isEventTypeActive"
					data-wp-bind--aria-pressed="state.isEventTypeActive"
					aria-pressed="true"
				><?php esc_html_e( 'All Events', 'producerkit' ); ?></button>
				<?php foreach ( $filter_types as $slug => $label ) : ?>
					<button
						type="button"
						class="pkit-event-list__filter-btn"
						data-wp-on--click="actions.setEventTypeFilter"
						data-wp-context='<?php echo esc_attr( wp_json_encode( [ 'filterType' => (string) $slug ] ) ); ?>'
						data-wp-class--pkit-event-list__filter-btn--active="state.isEventTypeActive"
						data-wp-bind--aria-pressed="state.isEventTypeActive"
						aria-pressed="false"
					><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<!-- ── Upcoming events ── -->
		<?php if ( ! empty( $upcoming ) ) : ?>
			<div
				class="pkit-event-list__section"
				data-wp-bind--hidden="state.isEventHidden"
				<?php echo wp_interactivity_data_wp_context( [ 'eventTypes' => $types_in( $upcoming ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns a pre-escaped data-wp-context attribute. ?>
			>
				<h3 class="pkit-event-list__section-title"><?php esc_html_e( 'Upcoming', 'producerkit' ); ?></h3>
				<?php
				foreach ( $upcoming as $event ) :
					echo \ProducerKit\EventManager\Render\render_event_card( $event, $show_images, $show_rsvp, $show_location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_event_card() escapes all output internally.
				endforeach;
				?>
			</div>
		<?php endif; ?>

		<!-- ── Past events ── -->
		<?php if ( $show_past && ! empty( $past ) ) : ?>
			<div
				class="pkit-event-list__section pkit-event-list__section--past"
				data-wp-bind--hidden="state.isEventHidden"
				<?php echo wp_interactivity_data_wp_context( [ 'eventTypes' => $types_in( $past ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- returns a pre-escaped data-wp-context attribute. ?>
			>
				<h3 class="pkit-event-list__section-title"><?php esc_html_e( 'Past Events', 'producerkit' ); ?></h3>
				<?php
				foreach ( $past as $event ) :
					echo \ProducerKit\EventManager\Render\render_event_card( $event, $show_images, false, $show_location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_event_card() escapes all output internally.
				endforeach;
				?>
			</div>
		<?php endif; ?>

	<?php endif; ?>
</div>


