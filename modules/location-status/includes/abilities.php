<?php
/**
 * Abilities API registration for Location Status.
 *
 * Extends the core producerkit-locations category with
 * abilities for opening, closing and asking about a location.
 *
 * Requires WordPress 6.9+ (gracefully skips on older versions).
 */

declare(strict_types=1);

namespace ProducerKit\LocationStatus\Abilities;

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_abilities_api_init',
	function (): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			'producerkit/set-location-status',
			[
				'label'               => __( 'Set Location Status', 'producerkit' ),
				'description'         => __( 'Open or close a location and optionally set a status message. Records a timestamp of the change. The answer says whether it is open now, which a weekly schedule or season can overrule.', 'producerkit' ),
				'category'            => 'producerkit-locations',
				'execute_callback'    => function ( array $input ): array {
					$location_id    = (int) $input['location_id'];
					$is_open        = (bool) $input['is_open'];
					$status_message = sanitize_text_field( $input['status_message'] ?? '' );

					$post = get_post( $location_id );
					if ( ! $post || $post->post_type !== 'pkit_location' ) {
						return [
							'success' => false,
							'message' => 'Location not found.',
						];
					}

					update_post_meta( $location_id, '_pkit_is_open', $is_open );
					update_post_meta( $location_id, '_pkit_status_message', $status_message );
					update_post_meta( $location_id, '_pkit_last_toggled', gmdate( 'c' ) );

					do_action( 'pkit_location_status_changed', $location_id, $is_open, $status_message );

					return [
						'success'        => true,
						'id'             => $location_id,
						'is_open'        => \ProducerKit\Core\Locations\is_open( $location_id ),
						'status_message' => $status_message,
					];
				},
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'location_id'    => [
							'type'        => 'integer',
							'description' => 'The location post ID.',
						],
						'is_open'        => [
							'type'        => 'boolean',
							'description' => 'True to open, false to close.',
						],
						'status_message' => [
							'type'        => 'string',
							'description' => 'Optional message like "Back at 2 PM".',
						],
					],
					'required'   => [ 'location_id', 'is_open' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'success'        => [ 'type' => 'boolean' ],
						'id'             => [ 'type' => 'integer' ],
						'is_open'        => [ 'type' => 'boolean' ],
						'status_message' => [ 'type' => 'string' ],
						'message'        => [ 'type' => 'string' ],
					],
				],
				'permission_callback' => fn () => current_user_can( 'edit_posts' ),
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [ 'idempotent' => true ],
				],
			]
		);

		wp_register_ability(
			'producerkit/get-location-info',
			[
				'label'               => __( 'Get Location Info', 'producerkit' ),
				'description'         => __( 'Retrieve the current status, schedule, season dates, address, hours, and Venmo handle for a location.', 'producerkit' ),
				'category'            => 'producerkit-locations',
				'execute_callback'    => function ( array $input ): array {
					$post = \ProducerKit\Core\BlockSubject\if_public( 'pkit_location', (int) $input['location_id'] );
					if ( ! $post ) {
						return [ 'error' => 'Location not found.' ];
					}
					return \ProducerKit\LocationStatus\REST\build_data( $post );
				},
				'input_schema'        => [
					'type'       => 'object',
					'properties' => [
						'location_id' => [
							'type'        => 'integer',
							'description' => 'The location post ID.',
						],
					],
					'required'   => [ 'location_id' ],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'id'              => [ 'type' => 'integer' ],
						'name'            => [ 'type' => 'string' ],
						'type'            => [ 'type' => 'string' ],
						'type_label'      => [ 'type' => 'string' ],
						'is_open'         => [ 'type' => 'boolean' ],
						'in_season'       => [ 'type' => 'boolean' ],
						'status_message'  => [ 'type' => 'string' ],
						'address'         => [ 'type' => 'string' ],
						'hours'           => [ 'type' => 'string' ],
						'venmo_handle'    => [
							'type'        => 'string',
							'description' => 'Legacy Venmo handle; prefer payment_methods.',
						],
						'payment_methods' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'type'    => [ 'type' => 'string' ],
									'label'   => [ 'type' => 'string' ],
									'value'   => [ 'type' => 'string' ],
									'url'     => [ 'type' => 'string' ],
									'is_link' => [ 'type' => 'boolean' ],
								],
							],
						],
						'season_start'    => [ 'type' => 'string' ],
						'season_end'      => [ 'type' => 'string' ],
					],
				],
				'permission_callback' => '__return_true',
				'meta'                => [
					'show_in_rest' => true,
					'annotations'  => [ 'readonly' => true ],
				],
			]
		);
	}
);
