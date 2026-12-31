/**
 * Location Info — editor block (no-build IIFE).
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
			( window.pkitStandSettings || window.pkitSettings || {} )
				.restBase || '/wp-json/producerkit/v1'
		);
	}

	registerBlockType( 'producerkit/location-info', {
		edit: function EditLocationInfo( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const subject = controls.subjectOf(
				'pkit_location',
				attributes.locationId,
				props.context
			);
			const locationId = subject.id;
			const showPayments = attributes.showPayments;
			const showStatus = attributes.showStatus;
			const showQR = attributes.showQR;

			// Location data from REST.
			const _stand = useState( null );
			const stand = _stand[ 0 ];
			const setStand = _stand[ 1 ];

			const _loading = useState( false );
			const loading = _loading[ 0 ];
			const setLoading = _loading[ 1 ];

			const _error = useState( '' );
			const error = _error[ 0 ];
			const setError = _error[ 1 ];

			// Fetch stand info when locationId changes.
			useEffect(
				function () {
					if ( ! locationId ) {
						setStand( null );
						return;
					}
					setLoading( true );
					setError( '' );
					fetch( getRestBase() + '/stand/' + locationId + '/info' )
						.then( function ( r ) {
							if ( ! r.ok ) {
								throw new Error(
									r.status + ' ' + r.statusText
								);
							}
							return r.json();
						} )
						.then( function ( payload ) {
							setStand( payload );
							setLoading( false );
						} )
						.catch( function () {
							setError(
								__(
									'Could not load location data.',
									'producerkit'
								)
							);
							setStand( null );
							setLoading( false );
						} );
				},
				[ locationId ]
			);

			const blockProps = useBlockProps( {
				className: 'pkit-location-info',
			} );

			// Payment methods come enriched from the stand info endpoint.
			const payMethods = ( stand && stand.payment_methods ) || [];

			// Nothing to show here yet.
			if ( ! locationId ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( controls.SubjectPlaceholder, {
							postType: 'pkit_location',
							subject,
							context: props.context,
							icon: 'store',
							label: __( 'Location Info', 'producerkit' ),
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
							{ className: 'pkit-location-info__loading' },
							el( Spinner ),
							' Loading location\u2026'
						)
					)
				);
			}

			// Error.
			if ( error || ! stand ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( Placeholder, {
							icon: 'warning',
							label: __( 'Location Info', 'producerkit' ),
							instructions: controls.whyMissing(
								'pkit_location',
								subject,
								error ||
									__(
										'Location data unavailable.',
										'producerkit'
									)
							),
						} )
					)
				);
			}

			// Live preview — mirrors render.php structure.
			return el(
				Fragment,
				null,
				renderInspector(),
				el(
					'section',
					blockProps,

					// Header: title + status badge.
					el(
						'div',
						{ className: 'pkit-location-info__header' },
						el(
							'h3',
							{ className: 'pkit-location-info__title' },
							stand.name
						),
						showStatus
							? el(
									'span',
									{
										className:
											'pkit-location-info__status pkit-location-info__status--' +
											( stand.is_open
												? 'open'
												: 'closed' ),
									},
									stand.is_open
										? __( 'Open Now', 'producerkit' )
										: __( 'Closed', 'producerkit' )
							  )
							: null
					),

					// Location type.
					stand.location_type
						? el(
								'span',
								{ className: 'pkit-location-info__type' },
								stand.location_type.charAt( 0 ).toUpperCase() +
									stand.location_type.slice( 1 )
						  )
						: null,

					// Address.
					stand.address
						? el(
								'p',
								{ className: 'pkit-location-info__address' },
								stand.address
						  )
						: null,

					// Hours.
					stand.hours
						? el(
								'p',
								{ className: 'pkit-location-info__hours' },
								stand.hours
						  )
						: null,

					// Payment options.
					showPayments && payMethods.length
						? el(
								'div',
								{ className: 'pkit-location-info__payments' },
								el(
									'span',
									{
										className:
											'pkit-location-info__payments-label',
									},
									__( 'Payment options:', 'producerkit' )
								),
								showQR &&
									payMethods.some( function ( m ) {
										return m.is_link;
									} )
									? el(
											'div',
											{
												className:
													'pkit-location-info__qr pkit-location-info__qr--editor',
											},
											el(
												'div',
												{
													className:
														'pkit-location-info__qr-code',
													style: {
														width: '96px',
														height: '96px',
														display: 'flex',
														alignItems: 'center',
														justifyContent:
															'center',
														border: '1px dashed #9ca3af',
														borderRadius: '4px',
														fontSize: '11px',
														color: '#6b7280',
														textAlign: 'center',
													},
												},
												__(
													'QR renders on the front end',
													'producerkit'
												)
											)
									  )
									: null,
								el(
									'ul',
									{
										className:
											'pkit-location-info__payments-list',
									},
									payMethods.map( function ( m, i ) {
										const text =
											[
												'venmo',
												'cashapp',
												'paypal',
											].indexOf( m.type ) !== -1
												? m.label +
												  ' (@' +
												  m.value +
												  ')'
												: m.label;
										return el(
											'li',
											{
												key: i,
												className:
													'pkit-location-info__payment pkit-location-info__payment--' +
													m.type,
											},
											m.is_link
												? el(
														'span',
														{
															className:
																'pkit-location-info__payment-link',
														},
														text
												  )
												: el(
														'span',
														{
															className:
																'pkit-location-info__payment-badge',
														},
														text
												  )
										);
									} )
								)
						  )
						: null
				)
			);

			function pick( id ) {
				setAttributes( { locationId: id } );
			}

			function renderInspector() {
				return el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Location Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							value: attributes.locationId,
							context: props.context,
							onChange: pick,
						} ),
						el( ToggleControl, {
							label: __(
								'Show open/closed status',
								'producerkit'
							),
							checked: showStatus,
							onChange( val ) {
								setAttributes( { showStatus: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show payment options', 'producerkit' ),
							checked: showPayments,
							onChange( val ) {
								setAttributes( { showPayments: val } );
							},
							help: __(
								'Links and accepted-payment badges from the location\u2019s Payment Options panel.',
								'producerkit'
							),
						} ),
						el( ToggleControl, {
							label: __( 'Show payment QR code', 'producerkit' ),
							checked: !! showQR,
							onChange( val ) {
								setAttributes( { showQR: val } );
							},
							help: __(
								'A scannable code for the first payment link \u2014 handy for signage at the stand.',
								'producerkit'
							),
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
	window.pkitBlockControls
);
