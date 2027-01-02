/**
 * Commission Request Form — editor block (no-build IIFE).
 *
 * The form only does anything on the front end, so the editor shows a static
 * summary rather than a live copy: a rendered form invites someone to try
 * filling it in from the editor, which cannot work.
 *
 * @param blocks
 * @param element
 * @param blockEditor
 * @param components
 * @param i18n
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	const el = element.createElement;
	const Fragment = element.Fragment;
	const __ = i18n.__;
	const sprintf = i18n.sprintf;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const RichText = blockEditor.RichText;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const Placeholder = components.Placeholder;

	registerBlockType( 'producerkit/commission-form', {
		edit: function EditCommissionForm( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const blockProps = useBlockProps();

			const fields = [
				__( 'Name', 'producerkit' ),
				__( 'Email', 'producerkit' ),
			];
			if ( attributes.showBudget ) {
				fields.push( __( 'Budget', 'producerkit' ) );
			}
			if ( attributes.showDeadline ) {
				fields.push( __( 'Needed by', 'producerkit' ) );
			}
			if ( attributes.showLinks ) {
				fields.push( __( 'Links', 'producerkit' ) );
			}
			if ( attributes.showFiles ) {
				fields.push( __( 'Files', 'producerkit' ) );
			}

			const asked =
				( window.pkitSettings && window.pkitSettings.typeQuestions ) ||
				[];

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Form fields', 'producerkit' ) },
						el( ToggleControl, {
							label: __( 'Ask for a budget', 'producerkit' ),
							help: __(
								'A rough range helps you quote without a back-and-forth. You can change the amounts below the list of requests, in the ProducerKit menu.',
								'producerkit'
							),
							checked: !! attributes.showBudget,
							onChange( value ) {
								setAttributes( { showBudget: value } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Ask when they need it', 'producerkit' ),
							checked: !! attributes.showDeadline,
							onChange( value ) {
								setAttributes( { showDeadline: value } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Ask for links', 'producerkit' ),
							help: __(
								'Their website, something they like, or a shared folder.',
								'producerkit'
							),
							checked: !! attributes.showLinks,
							onChange( value ) {
								setAttributes( { showLinks: value } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Let them send files', 'producerkit' ),
							help: __(
								'Pictures and PDFs, which only people who can see requests can open. They are deleted 90 days after the request is finished or goes quiet.',
								'producerkit'
							),
							checked: !! attributes.showFiles,
							onChange( value ) {
								setAttributes( { showFiles: value } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					el( RichText, {
						tagName: 'h2',
						value: attributes.heading,
						allowedFormats: [],
						placeholder:
							( window.pkitSettings &&
							window.pkitSettings.requestWords
								? window.pkitSettings.requestWords.action
								: null ) ||
							__( 'Commission a piece', 'producerkit' ),
						onChange( value ) {
							setAttributes( { heading: value } );
						},
					} ),
					el( RichText, {
						tagName: 'p',
						value: attributes.intro,
						allowedFormats: [ 'core/bold', 'core/italic' ],
						placeholder: __(
							'Tell visitors what you take on, and roughly how long it takes.',
							'producerkit'
						),
						onChange( value ) {
							setAttributes( { intro: value } );
						},
					} ),
					el(
						Placeholder,
						{
							icon: 'clipboard',
							label: __(
								'Commission Request Form',
								'producerkit'
							),
							instructions: __(
								'The form appears on the front end. Type and material options come from your producer profile.',
								'producerkit'
							),
						},
						el(
							'p',
							{ style: { margin: 0, opacity: 0.75 } },
							fields.join( ' · ' ) +
								' · ' +
								__( 'What would you like made?', 'producerkit' )
						),
						asked.map( function ( about ) {
							return el(
								'p',
								{
									key: about.type,
									style: { margin: 0, opacity: 0.75 },
								},
								sprintf(
									/* translators: 1: a product type, e.g. "Website", 2: the questions it has. */
									__( '%1$s also asks: %2$s', 'producerkit' ),
									about.type,
									about.questions.join( ' · ' )
								)
							);
						} )
					)
				)
			);
		},

		// Server-rendered.
		save() {
			return null;
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
