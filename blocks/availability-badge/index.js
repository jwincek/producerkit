/**
 * Availability Badge — editor block (no-build IIFE).
 * @param blocks
 * @param element
 * @param blockEditor
 * @param components
 * @param i18n
 * @param controls
 */
( function ( blocks, element, blockEditor, components, i18n, controls ) {
	'use strict';

	const el = element.createElement;
	const __ = i18n.__;
	const { registerBlockType } = blocks;
	const { InspectorControls, useBlockProps } = blockEditor;
	const { PanelBody } = components;

	registerBlockType( 'producerkit/availability-badge', {
		edit: function EditAvailabilityBadge( props ) {
			const { attributes, setAttributes, context } = props;
			const subject = controls.subjectOf(
				'pkit_product',
				attributes.productId,
				context
			);
			const blockProps = useBlockProps();

			function pick( id ) {
				setAttributes( { productId: id } );
			}

			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Badge Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_product',
							value: attributes.productId,
							context,
							onChange: pick,
						} ),
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							label: __( 'Availability at', 'producerkit' ),
							unpicked: __( 'Any location', 'producerkit' ),
							help: __(
								'Pick a location to show only what is available there.',
								'producerkit'
							),
							value: attributes.locationId,
							context,
							onChange( id ) {
								setAttributes( { locationId: id } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					! subject.id && subject.from !== 'template'
						? el( controls.SubjectPlaceholder, {
								postType: 'pkit_product',
								subject,
								context,
								icon: 'visibility',
								label: __(
									'Availability Badge',
									'producerkit'
								),
								onChange: pick,
						  } )
						: el(
								'span',
								{
									className:
										'pkit-availability-badge pkit-availability-badge--available',
								},
								__( 'Available (preview)', 'producerkit' )
						  )
				)
			);
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n,
	window.pkitBlockControls
);
