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

			// Live preview — mirrors render_event_card() structure.
			const dt = ev.when;
			const rsvp = ev.rsvp;

			return el(
				Fragment,
				null,
				renderInspector(),
				el(
					'div',
					blockProps,
					el(
						'article',
						{
							className:
								'pkit-event-card' +
								( ev.cancelled
									? ' pkit-event-card--cancelled'
									: '' ),
						},
						// Image.
						showImage && ev.thumbnail_url
							? el(
									'div',
									{ className: 'pkit-event-card__image' },
									el( 'img', {
										src: ev.thumbnail_url,
										alt: '',
										loading: 'lazy',
									} )
							  )
							: null,

						// Body.
						el(
							'div',
							{ className: 'pkit-event-card__body' },

							// Header.
							el(
								'div',
								{ className: 'pkit-event-card__header' },
								ev.event_types && ev.event_types[ 0 ]
									? el(
											'span',
											{
												className:
													'pkit-event-card__type-badge',
											},
											ev.event_types[ 0 ]
									  )
									: null,
								ev.cancelled
									? el(
											'span',
											{
												className:
													'pkit-event-card__cancelled-badge',
											},
											__( 'Cancelled', 'producerkit' )
									  )
									: null
							),

							// Title.
							el(
								'h3',
								{ className: 'pkit-event-card__title' },
								el( 'span', null, ev.title )
							),

							// Date & time.
							dt.date
								? el(
										'p',
										{
											className:
												'pkit-event-card__datetime',
										},
										el(
											'span',
											{
												className:
													'pkit-event-card__date',
											},
											dt.date
										),
										dt.time
											? el(
													'span',
													{
														className:
															'pkit-event-card__time',
													},
													dt.time
											  )
											: null
								  )
								: null,

							// Location.
							showLocation && ev.location
								? el(
										'p',
										{
											className:
												'pkit-event-card__location',
										},
										'\uD83D\uDCCD ',
										ev.location.title,
										ev.location.address
											? el(
													'span',
													{
														className:
															'pkit-event-card__address',
													},
													' \u2014 ' +
														ev.location.address
											  )
											: null
								  )
								: null,

							// Excerpt.
							ev.excerpt
								? el(
										'p',
										{
											className:
												'pkit-event-card__excerpt',
										},
										ev.excerpt
								  )
								: null,

							// Details.
							ev.cost_note || ev.what_to_bring
								? el(
										'div',
										{
											className:
												'pkit-event-card__details',
										},
										ev.cost_note
											? el(
													'span',
													{
														className:
															'pkit-event-card__cost',
													},
													'\uD83D\uDCB8 ' +
														ev.cost_note
											  )
											: null,
										ev.what_to_bring
											? el(
													'span',
													{
														className:
															'pkit-event-card__bring',
													},
													'\uD83E\uDDFA ' +
														ev.what_to_bring
											  )
											: null
								  )
								: null,

							// RSVP summary (preview only — form is disabled in editor).
							showRsvp && rsvp && rsvp.enabled && ! ev.cancelled
								? el(
										'div',
										{ className: 'pkit-event-card__rsvp' },
										el(
											'div',
											{
												className:
													'pkit-event-card__rsvp-summary',
											},
											rsvp.headcount +
												' people coming' +
												( rsvp.spots_left !== null
													? ' \u00b7 ' +
													  rsvp.spots_left +
													  ' spots left'
													: '' )
										),
										rsvp.is_full
											? el(
													'p',
													{
														className:
															'pkit-event-card__rsvp-full',
													},
													__(
														'This event is full!',
														'producerkit'
													)
											  )
											: rsvp.closed
											? el(
													'p',
													{
														className:
															'pkit-event-card__rsvp-closed',
													},
													__(
														'RSVPs are closed.',
														'producerkit'
													)
											  )
											: el(
													'div',
													{
														className:
															'pkit-event-card__rsvp-form',
													},
													el( 'input', {
														type: 'text',
														className:
															'pkit-event-card__rsvp-input',
														placeholder: __(
															'Your name',
															'producerkit'
														),
														disabled: true,
													} ),
													el( 'input', {
														type: 'number',
														className:
															'pkit-event-card__rsvp-size',
														value: 1,
														disabled: true,
													} ),
													el(
														'button',
														{
															type: 'button',
															className:
																'pkit-event-card__rsvp-btn wp-element-button',
															disabled: true,
														},
														"I'm coming!"
													)
											  )
								  )
								: null
						)
					)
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
