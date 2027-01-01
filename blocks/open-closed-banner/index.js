/**
 * Open or Closed Banner — editor block (no-build IIFE).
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
	const sprintf = i18n.sprintf;
	const Fragment = element.Fragment;
	const useState = element.useState;
	const useEffect = element.useEffect;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const SelectControl = components.SelectControl;
	const Placeholder = components.Placeholder;
	const Spinner = components.Spinner;

	function getRestBase() {
		return (
			( window.pkitSettings || {} ).restBase || '/wp-json/producerkit/v1'
		);
	}

	/**
	 * Format a YYYY-MM-DD date string for display.
	 * short = "Apr 15", long = "April 15".
	 * @param dateStr
	 * @param style
	 */
	function formatDate( dateStr, style ) {
		if ( ! dateStr ) {
			return '';
		}
		const d = new Date( dateStr + 'T00:00:00' );
		if ( isNaN( d ) ) {
			return dateStr;
		}
		const month = style === 'short' ? 'short' : 'long';
		return d.toLocaleDateString( undefined, {
			month,
			day: 'numeric',
		} );
	}

	registerBlockType( 'producerkit/open-closed-banner', {
		edit: function EditBanner( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const subject = controls.subjectOf(
				'pkit_location',
				attributes.locationId,
				props.context
			);
			const locationId = subject.id;
			const showAddress = attributes.showAddress;
			const showHours = attributes.showHours;
			const showPayments = attributes.showPayments;
			const showSeasonDates = attributes.showSeasonDates;
			const layout = attributes.layout;
			const pollingEnabled = attributes.pollingEnabled;

			// The location, from REST.
			const _place = useState( null );
			const place = _place[ 0 ];
			const setPlace = _place[ 1 ];

			const _loading = useState( false );
			const loading = _loading[ 0 ];
			const setLoading = _loading[ 1 ];

			const _error = useState( '' );
			const error = _error[ 0 ];
			const setError = _error[ 1 ];

			// Fetch it when locationId changes.
			useEffect(
				function () {
					if ( ! locationId ) {
						setPlace( null );
						return;
					}
					setLoading( true );
					setError( '' );
					fetch(
						getRestBase() + '/locations/' + locationId + '/info'
					)
						.then( function ( r ) {
							if ( ! r.ok ) {
								throw new Error(
									r.status + ' ' + r.statusText
								);
							}
							return r.json();
						} )
						.then( function ( payload ) {
							setPlace( payload );
							setLoading( false );
						} )
						.catch( function () {
							setError(
								__(
									'Could not load this location.',
									'producerkit'
								)
							);
							setPlace( null );
							setLoading( false );
						} );
				},
				[ locationId ]
			);

			// Derive display values from it.
			const statusSlug = place
				? place.is_open
					? 'open'
					: 'closed'
				: 'closed';
			const statusLabel = place
				? place.is_open
					? __( 'Open Now', 'producerkit' )
					: __( 'Closed', 'producerkit' )
				: '';
			const updated = place ? place.text.updated : '';
			// The first method that is a link, as on the page.
			const payLink = ( ( place && place.payment_methods ) || [] ).find(
				( method ) => method.is_link
			);
			const hasSeasonDates =
				place && place.season_start && place.season_end;

			const blockProps = useBlockProps( {
				className:
					'pkit-open-closed-banner pkit-open-closed-banner--' +
					layout +
					( place ? ' pkit-open-closed-banner--' + statusSlug : '' ),
			} );

			// --- Render ---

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
							label: __( 'Open or Closed Banner', 'producerkit' ),
							onChange: pick,
						} )
					)
				);
			}

			// Loading state.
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
							{ className: 'pkit-open-closed-banner__loading' },
							el( Spinner ),
							' ' + __( 'Loading…', 'producerkit' )
						)
					)
				);
			}

			// Error state.
			if ( error || ! place ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( Placeholder, {
							icon: 'warning',
							label: __( 'Open or Closed Banner', 'producerkit' ),
							instructions: controls.whyMissing(
								'pkit_location',
								subject,
								error ||
									__(
										'This location can’t be shown. Check that it’s still published.',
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

					// Main status area.
					el(
						'div',
						{ className: 'pkit-open-closed-banner__main' },
						el(
							'div',
							{
								className:
									'pkit-open-closed-banner__status-row',
							},
							el( 'span', {
								className:
									'pkit-open-closed-banner__indicator pkit-open-closed-banner__indicator--' +
									statusSlug,
							} ),
							el(
								'span',
								{
									className:
										'pkit-open-closed-banner__status-label',
								},
								statusLabel
							)
						),
						el(
							'h2',
							{ className: 'pkit-open-closed-banner__name' },
							place.name
						),
						place.status_message
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__message',
									},
									place.status_message
							  )
							: null,
						place.text.next_open
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__next-open',
									},
									place.text.next_open
							  )
							: null,
						updated
							? el(
									'span',
									{
										className:
											'pkit-open-closed-banner__updated',
									},
									updated
							  )
							: null
					),

					// Details area.
					el(
						'div',
						{ className: 'pkit-open-closed-banner__details' },
						// Off-season notice.
						! place.in_season && showSeasonDates && hasSeasonDates
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__off-season',
									},
									sprintf(
										/* translators: 1: season start date, 2: season end date. */
										__(
											'Our season runs %1$s – %2$s. See you then!',
											'producerkit'
										),
										formatDate(
											place.season_start,
											'long'
										),
										formatDate( place.season_end, 'long' )
									)
							  )
							: null,
						// In-season note.
						place.in_season && showSeasonDates && hasSeasonDates
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__season-note',
									},
									sprintf(
										/* translators: 1: season start date, 2: season end date. */
										__(
											'Season: %1$s – %2$s',
											'producerkit'
										),
										formatDate(
											place.season_start,
											'short'
										),
										formatDate( place.season_end, 'short' )
									)
							  )
							: null,
						// Address.
						showAddress && place.address
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__address',
									},
									el(
										'span',
										{
											className:
												'pkit-open-closed-banner__icon pkit-icon',
											'aria-hidden': 'true',
										},
										'\uD83D\uDCCD'
									),
									place.address
							  )
							: null,
						// Hours.
						showHours && place.hours
							? el(
									'p',
									{
										className:
											'pkit-open-closed-banner__hours',
									},
									el(
										'span',
										{
											className:
												'pkit-open-closed-banner__icon pkit-icon',
											'aria-hidden': 'true',
										},
										'\uD83D\uDD50'
									),
									place.hours
							  )
							: null,
						// Payment link.
						showPayments && payLink
							? el(
									'span',
									{
										className:
											'pkit-open-closed-banner__payment-link',
									},
									el(
										'span',
										{
											className:
												'pkit-open-closed-banner__icon pkit-icon',
											'aria-hidden': 'true',
										},
										'\uD83D\uDCB8'
									),
									[ 'venmo', 'cashapp', 'paypal' ].includes(
										payLink.type
									)
										? sprintf(
												/* translators: 1: payment service name, 2: account handle. */
												__(
													'Pay with %1$s (@%2$s)',
													'producerkit'
												),
												payLink.label,
												payLink.value
										  )
										: sprintf(
												/* translators: %s: payment method label. */
												__(
													'Pay online: %s',
													'producerkit'
												),
												payLink.label
										  )
							  )
							: null
					)
				)
			);

			function pick( id ) {
				setAttributes( { locationId: id } );
			}

			/**
			 * Sidebar inspector — extracted to avoid repeating in every branch.
			 */
			function renderInspector() {
				return el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Location', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							value: attributes.locationId,
							context: props.context,
							onChange: pick,
						} )
					),
					el(
						PanelBody,
						{
							title: __( 'Display Options', 'producerkit' ),
							initialOpen: true,
						},
						el( SelectControl, {
							label: __( 'Layout', 'producerkit' ),
							value: layout,
							options: [
								{
									label: __( 'Full Banner', 'producerkit' ),
									value: 'banner',
								},
								{
									label: __( 'Compact Strip', 'producerkit' ),
									value: 'compact',
								},
								{
									label: __( 'Card', 'producerkit' ),
									value: 'card',
								},
							],
							onChange( val ) {
								setAttributes( { layout: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show address', 'producerkit' ),
							checked: showAddress,
							onChange( val ) {
								setAttributes( { showAddress: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show hours', 'producerkit' ),
							checked: showHours,
							onChange( val ) {
								setAttributes( { showHours: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show payment link', 'producerkit' ),
							checked: showPayments,
							onChange( val ) {
								setAttributes( { showPayments: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show season dates', 'producerkit' ),
							checked: showSeasonDates,
							onChange( val ) {
								setAttributes( { showSeasonDates: val } );
							},
						} )
					),
					el(
						PanelBody,
						{
							title: __( 'Live Updates', 'producerkit' ),
							initialOpen: false,
						},
						el( ToggleControl, {
							label: __(
								'Auto-refresh status (polls every 60s)',
								'producerkit'
							),
							checked: pollingEnabled,
							onChange( val ) {
								setAttributes( { pollingEnabled: val } );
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
	window.pkitBlockControls
);
