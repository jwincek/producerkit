/**
 * Opening Hours — editor block (no-build IIFE).
 * @param blocks
 * @param element
 * @param blockEditor
 * @param components
 * @param i18n
 * @param date
 * @param controls
 */
( function ( blocks, element, blockEditor, components, i18n, date, controls ) {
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

	const DAY_NAMES = [
		__( 'Sunday', 'producerkit' ),
		__( 'Monday', 'producerkit' ),
		__( 'Tuesday', 'producerkit' ),
		__( 'Wednesday', 'producerkit' ),
		__( 'Thursday', 'producerkit' ),
		__( 'Friday', 'producerkit' ),
		__( 'Saturday', 'producerkit' ),
	];

	function getRestBase() {
		return (
			( window.pkitSettings || {} ).restBase || '/wp-json/producerkit/v1'
		);
	}

	/**
	 * A time of day such as "14:00", in the site's own format.
	 *
	 * format() and not date(), which would move it between time zones.
	 *
	 * @param {string} time As stored.
	 * @return {string} As the page prints it.
	 */
	function formatTime( time ) {
		return date.format(
			date.getSettings().formats.time,
			'2000-01-01T' + time
		);
	}

	/**
	 * Parse schedule array into a map of day index → time strings.
	 * @param schedule
	 */
	function buildScheduleByDay( schedule ) {
		const byDay = {};
		if ( ! Array.isArray( schedule ) ) {
			return byDay;
		}
		schedule.forEach( function ( entry ) {
			const day = parseInt( entry.day, 10 );
			if ( day >= 0 && day <= 6 ) {
				if ( ! byDay[ day ] ) {
					byDay[ day ] = [];
				}
				const open = formatTime( entry.open || '00:00' );
				const close = formatTime( entry.close || '23:59' );
				byDay[ day ].push( open + ' \u2013 ' + close );
			}
		} );
		return byDay;
	}

	registerBlockType( 'producerkit/opening-hours', {
		edit: function EditSchedule( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const subject = controls.subjectOf(
				'pkit_location',
				attributes.locationId,
				props.context
			);
			const locationId = subject.id;
			const highlightToday = attributes.highlightToday;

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
									'Could not load schedule data.',
									'producerkit'
								)
							);
							setPlace( null );
							setLoading( false );
						} );
				},
				[ locationId ]
			);

			const blockProps = useBlockProps( {
				className: 'pkit-opening-hours',
			} );
			const today = new Date().getDay();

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
							icon: 'clock',
							label: __( 'Opening Hours', 'producerkit' ),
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
							{ className: 'pkit-opening-hours__loading' },
							el( Spinner ),
							' Loading schedule\u2026'
						)
					)
				);
			}

			// Error.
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
							label: __( 'Opening Hours', 'producerkit' ),
							instructions: controls.whyMissing(
								'pkit_location',
								subject,
								error ||
									__(
										'Schedule data unavailable.',
										'producerkit'
									)
							),
						} )
					)
				);
			}

			// Parse schedule.
			const byDay = buildScheduleByDay( place.schedule );
			const hasSchedule = Object.keys( byDay ).length > 0;

			// No schedule — show fallback or empty message.
			if ( ! hasSchedule ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'section',
						blockProps,
						place.hours
							? el(
									'p',
									{
										className:
											'pkit-opening-hours__fallback',
									},
									controls.icon( '\uD83D\uDD50' ),
									' ',
									place.hours
							  )
							: el(
									'p',
									{ className: 'pkit-opening-hours__empty' },
									__( 'No schedule set yet.', 'producerkit' )
							  )
					)
				);
			}

			// Live preview — table structure matching render.php.
			return el(
				Fragment,
				null,
				renderInspector(),
				el(
					'section',
					blockProps,
					el(
						'table',
						{
							className: 'pkit-opening-hours__table',
							role: 'table',
						},
						el(
							'tbody',
							null,
							DAY_NAMES.map( function ( dayName, d ) {
								const isToday = highlightToday && d === today;
								const hasHours = !! byDay[ d ];
								let classes = 'pkit-opening-hours__day';
								if ( isToday ) {
									classes +=
										' pkit-opening-hours__day--today';
								}
								if ( ! hasHours ) {
									classes +=
										' pkit-opening-hours__day--closed';
								}

								return el(
									'tr',
									{
										key: d,
										className: classes,
									},
									el(
										'th',
										{
											scope: 'row',
											className:
												'pkit-opening-hours__day-label',
										},
										dayName,
										isToday
											? el(
													'span',
													{
														className:
															'pkit-opening-hours__today-badge',
													},
													__( 'Today', 'producerkit' )
											  )
											: null
									),
									el(
										'td',
										{
											className:
												'pkit-opening-hours__day-hours',
										},
										hasHours
											? byDay[ d ].join( ', ' )
											: __( 'Closed', 'producerkit' )
									)
								);
							} )
						)
					)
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
							title: __( 'Schedule Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							value: attributes.locationId,
							context: props.context,
							onChange: pick,
						} ),
						el( ToggleControl, {
							label: __( 'Highlight today', 'producerkit' ),
							checked: highlightToday,
							onChange( val ) {
								setAttributes( { highlightToday: val } );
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
	window.wp.date,
	window.pkitBlockControls
);
