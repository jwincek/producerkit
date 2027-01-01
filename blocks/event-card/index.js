/**
 * Event Card — editor block (no-build IIFE).
 * @param blocks
 * @param element
 * @param blockEditor
 * @param components
 * @param i18n
 * @param url
 * @param controls
 */
( function ( blocks, element, blockEditor, components, i18n, url, controls ) {
	'use strict';

	const el = element.createElement;
	const __ = i18n.__;
	const addQueryArgs = url.addQueryArgs;
	const Fragment = element.Fragment;
	const useState = element.useState;
	const useEffect = element.useEffect;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const Placeholder = components.Placeholder;
	const Spinner = components.Spinner;

	function getRestBase() {
		return (
			( window.pkitSettings || {} ).restBase || '/wp-json/producerkit/v1'
		);
	}

	registerBlockType( 'producerkit/event-card', {
		edit: function EditEventCard( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const subject = controls.subjectOf(
				'pkit_event',
				attributes.eventId,
				props.context
			);
			const eventId = subject.id;
			const showImage = attributes.showImage;
			const showRsvp = attributes.showRsvp;
			const showLocation = attributes.showLocation;

			// Event data from REST.
			const _ev = useState( null );
			const ev = _ev[ 0 ];
			const setEv = _ev[ 1 ];

			const _loading = useState( false );
			const loading = _loading[ 0 ];
			const setLoading = _loading[ 1 ];

			const _error = useState( '' );
			const error = _error[ 0 ];
			const setError = _error[ 1 ];

			// Fetch event data — search both upcoming and past.
			useEffect(
				function () {
					if ( ! eventId ) {
						setEv( null );
						return;
					}
					setLoading( true );
					setError( '' );

					Promise.all( [
						fetch(
							addQueryArgs( getRestBase() + '/events/upcoming', {
								per_page: 50,
							} )
						)
							.then( function ( r ) {
								return r.ok ? r.json() : [];
							} )
							.catch( function () {
								return [];
							} ),
						fetch(
							addQueryArgs( getRestBase() + '/events/past', {
								per_page: 50,
							} )
						)
							.then( function ( r ) {
								return r.ok ? r.json() : [];
							} )
							.catch( function () {
								return [];
							} ),
					] ).then( function ( results ) {
						const all = results[ 0 ].concat( results[ 1 ] );
						let match = null;
						for ( let i = 0; i < all.length; i++ ) {
							if ( all[ i ].id === eventId ) {
								match = all[ i ];
								break;
							}
						}
						setEv( match );
						if ( ! match ) {
							setError(
								__(
									'Event not found. It may be unpublished or not yet scheduled.',
									'producerkit'
								)
							);
						}
						setLoading( false );
					} );
				},
				[ eventId ]
			);

			const blockProps = useBlockProps( {
				className: 'pkit-event-card-wrapper',
			} );

			// Nothing to show here yet.
			if ( ! eventId ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( controls.SubjectPlaceholder, {
							postType: 'pkit_event',
							subject,
							context: props.context,
							icon: 'calendar',
							label: __( 'Event Card', 'producerkit' ),
							onChange: pick,
						} )
					)
				);
			}

			// Loading.
			if ( loading ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el(
							'div',
							{ className: 'pkit-event-card-wrapper__loading' },
							el( Spinner ),
							' Loading event\u2026'
						)
					)
				);
			}

			// Error.
			if ( error || ! ev ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( Placeholder, {
							icon: 'warning',
							label: __( 'Event Card', 'producerkit' ),
							instructions: controls.whyMissing(
								'pkit_event',
								subject,
								error ||
									__(
										'Event data unavailable.',
										'producerkit'
									)
							),
						} )
					)
				);
			}

			// Live preview.
			return el(
				Fragment,
				null,
				renderInspector(),
				el(
					'div',
					blockProps,
					controls.eventPreview( ev, {
						image: showImage,
						location: showLocation,
						rsvp: showRsvp,
					} )
				)
			);

			function pick( id ) {
				setAttributes( { eventId: id } );
			}

			function renderInspector() {
				return el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Event Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_event',
							value: attributes.eventId,
							context: props.context,
							onChange: pick,
						} ),
						el( ToggleControl, {
							label: __( 'Show image', 'producerkit' ),
							checked: showImage,
							onChange( val ) {
								setAttributes( { showImage: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show RSVP form', 'producerkit' ),
							checked: showRsvp,
							onChange( val ) {
								setAttributes( { showRsvp: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show location', 'producerkit' ),
							checked: showLocation,
							onChange( val ) {
								setAttributes( { showLocation: val } );
							},
						} )
					)
				);
			}
		},
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n,
	window.wp.url,
	window.pkitBlockControls
);
