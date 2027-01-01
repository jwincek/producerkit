/**
 * Pre-Order Form — editor block (no-build IIFE).
 *
 * The Interactivity view module only runs on the front end, so the
 * editor shows a static summary placeholder.
 * @param blocks
 * @param element
 * @param blockEditor
 * @param components
 * @param data
 * @param i18n
 * @param controls
 */
( function ( blocks, element, blockEditor, components, data, i18n, controls ) {
	'use strict';

	const el = element.createElement;
	const __ = i18n.__;
	const sprintf = i18n.sprintf;
	const Fragment = element.Fragment;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const Placeholder = components.Placeholder;
	const useSelect = data.useSelect;
	const decodeEntities = window.wp.htmlEntities.decodeEntities;

	registerBlockType( 'producerkit/preorder-form', {
		edit: function EditPreorderForm( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const blockProps = useBlockProps();

			const subject = controls.subjectOf(
				'pkit_location',
				attributes.locationId,
				props.context
			);
			const location = useSelect(
				function ( select ) {
					return subject.id
						? select( 'core' ).getEntityRecord(
								'postType',
								'pkit_location',
								subject.id
						  )
						: null;
				},
				[ subject.id ]
			);

			let pickup = __( '(none)', 'producerkit' );
			if ( subject.from === 'template' ) {
				pickup = __( 'the one whose page this is', 'producerkit' );
			} else if ( location ) {
				pickup =
					decodeEntities( location.title?.rendered || '' ) ||
					__( '(untitled)', 'producerkit' );
			}

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Pre-Order Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							label: __( 'Pickup location', 'producerkit' ),
							value: attributes.locationId,
							context: props.context,
							onChange( id ) {
								setAttributes( { locationId: id } );
							},
						} ),
						el( ToggleControl, {
							label: __(
								'Hide sold-out products',
								'producerkit'
							),
							checked: !! attributes.onlyAvailable,
							onChange( val ) {
								setAttributes( { onlyAvailable: val } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( Placeholder, {
						icon: 'cart',
						label: __( 'Pre-Order Form', 'producerkit' ),
						// Built with sprintf rather than concatenation: a
						// translator needs the whole sentence, because word
						// order is not the same in every language and the
						// fragments alone cannot be reassembled correctly.
						instructions: sprintf(
							/* translators: 1: pickup location name, 2: a sentence about whether sold-out products are shown. */
							__(
								'Visitors pick products and a pickup date, then pay when they collect. Pickup location: %1$s. %2$s The full form renders on the front end and needs the Pre-Orders module enabled.',
								'producerkit'
							),
							pickup,
							attributes.onlyAvailable
								? __(
										'Sold-out products are hidden.',
										'producerkit'
								  )
								: __(
										'Sold-out products are shown too.',
										'producerkit'
								  )
						),
					} )
				)
			);
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.data,
	window.wp.i18n,
	window.pkitBlockControls
);
