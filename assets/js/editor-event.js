/**
 * Event Editor Sidebar — custom panels for pkit_event meta.
 *
 * Panels:
 *   1. Event Details   — date/time pickers, location, donation link
 *   2. RSVP Settings   — enable, cap, label, close, headcount display
 *   3. Event Info      — cost note, what to bring, cancelled toggle
 */
( function () {
	'use strict';

	const el = wp.element.createElement;
	const __ = wp.i18n.__;
	const registerPlugin = wp.plugins.registerPlugin;
	const PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel;
	const useEntityProp = wp.coreData.useEntityProp;
	const useSelect = wp.data.useSelect;
	const TextControl = wp.components.TextControl;
	const SelectControl = wp.components.SelectControl;
	const ToggleControl = wp.components.ToggleControl;
	const RangeControl = wp.components.RangeControl;
	const Notice = wp.components.Notice;
	const Spinner = wp.components.Spinner;
	const useState = wp.element.useState;

	/**
	 * The wording this trade uses for a field, resolved server-side from the
	 * active producer profile. Falls back to the neutral default if the
	 * settings blob is missing.
	 *
	 * @param key
	 * @param slot
	 * @param fallback
	 */
	function fieldText( key, slot, fallback ) {
		const labels =
			( window.pkitSettings && window.pkitSettings.metaLabels ) || {};

		return ( labels[ key ] && labels[ key ][ slot ] ) || fallback;
	}
	const useEffect = wp.element.useEffect;
	const apiFetch = wp.apiFetch;
	const Button = wp.components.Button;

	/* ─────────────────────────────────────────────
	 * Helpers
	 * ───────────────────────────────────────────── */

	/**
	 * Split ISO datetime "2026-06-06T18:00:00" into { date, time }.
	 * @param iso
	 */
	function splitDatetime( iso ) {
		if ( ! iso ) {
			return { date: '', time: '' };
		}
		const parts = iso.split( 'T' );
		return {
			date: parts[ 0 ] || '',
			time: ( parts[ 1 ] || '' ).substring( 0, 5 ), // HH:MM
		};
	}

	/**
	 * Combine date + time into ISO string.
	 *
	 * With no time chosen, a start is the first minute of its day and an end is
	 * the last. An end at 00:00 would close a show before its final day began.
	 * The page leaves both out, see event-times.php.
	 * @param date
	 * @param time
	 * @param unset
	 */
	function joinDatetime( date, time, unset ) {
		if ( ! date ) {
			return '';
		}
		return date + 'T' + ( time || unset ) + ':00';
	}

	/* ─────────────────────────────────────────────
	 * Panel 1: Event Details
	 * ───────────────────────────────────────────── */

	function EventDetailsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// Parse start/end into date + time.
		const start = splitDatetime( meta._pkit_start_datetime );
		const end = splitDatetime( meta._pkit_end_datetime );

		// Fetch locations for the selector.
		const locations = useSelect( function ( select ) {
			return (
				select( 'core' ).getEntityRecords(
					'postType',
					'pkit_location',
					{
						per_page: 50,
						status: 'publish',
						_fields: 'id,title',
					}
				) || []
			);
		}, [] );

		const locationOptions = [
			{ label: __( '— Select Location —', 'producerkit' ), value: 0 },
		].concat(
			locations.map( function ( loc ) {
				return {
					label:
						loc.title?.rendered ||
						__( '(untitled)', 'producerkit' ),
					value: loc.id,
				};
			} )
		);

		// Validation.
		const noStartDate = ! meta._pkit_start_datetime;
		const endsTooEarly =
			!! meta._pkit_start_datetime &&
			!! meta._pkit_end_datetime &&
			meta._pkit_end_datetime <= meta._pkit_start_datetime;

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-details',
				title: __( 'Event Details', 'producerkit' ),
				initialOpen: true,
				icon: 'calendar-alt',
			},

			noStartDate
				? el(
						Notice,
						{
							status: 'warning',
							isDismissible: false,
						},
						__(
							'Set a start date before publishing.',
							'producerkit'
						)
				  )
				: null,

			// Start date/time.
			el(
				'fieldset',
				{ className: 'pkit-panel__group' },
				el( 'legend', null, __( 'Start', 'producerkit' ) ),
				el(
					'div',
					{ className: 'pkit-panel__row' },
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Date', 'producerkit' ),
						type: 'date',
						value: start.date,
						onChange( val ) {
							updateMeta(
								'_pkit_start_datetime',
								joinDatetime( val, start.time, '00:00' )
							);
						},
					} ),
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Time', 'producerkit' ),
						type: 'time',
						value: start.time,
						onChange( val ) {
							updateMeta(
								'_pkit_start_datetime',
								joinDatetime( start.date, val, '00:00' )
							);
						},
					} )
				)
			),

			// End date/time.
			el(
				'fieldset',
				{ className: 'pkit-panel__group' },
				el( 'legend', null, __( 'End', 'producerkit' ) ),
				el(
					'div',
					{ className: 'pkit-panel__row' },
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Date', 'producerkit' ),
						type: 'date',
						value: end.date || start.date, // Default to same day.
						onChange( val ) {
							updateMeta(
								'_pkit_end_datetime',
								joinDatetime( val, end.time, '23:59' )
							);
						},
					} ),
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Time', 'producerkit' ),
						type: 'time',
						value: end.time,
						onChange( val ) {
							updateMeta(
								'_pkit_end_datetime',
								joinDatetime(
									end.date || start.date,
									val,
									'23:59'
								)
							);
						},
					} )
				),
				el(
					'p',
					{ className: 'components-base-control__help' },
					__(
						'For a show that runs for days or weeks, choose its closing day. It stays under Upcoming until then.',
						'producerkit'
					)
				)
			),

			endsTooEarly
				? el(
						Notice,
						{
							status: 'warning',
							isDismissible: false,
						},
						__(
							'The end is not after the start, so it will not be shown. Set it later, or clear its date.',
							'producerkit'
						)
				  )
				: null,

			// Location.
			el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Location', 'producerkit' ),
				value: meta._pkit_event_location_id || 0,
				options: locationOptions,
				onChange( val ) {
					updateMeta(
						'_pkit_event_location_id',
						parseInt( val, 10 )
					);
				},
				help: __( 'Where is this event happening?', 'producerkit' ),
			} ),

			// Donation link.
			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Donation / Payment Link', 'producerkit' ),
				value: meta._pkit_donation_link || '',
				onChange( val ) {
					updateMeta( '_pkit_donation_link', val );
				},
				placeholder: __(
					'https://venmo.com/examplefarm',
					'producerkit'
				),
				help: __( 'Venmo link or other payment URL.', 'producerkit' ),
				type: 'url',
			} )
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 2: RSVP Settings
	 * ───────────────────────────────────────────── */

	function EventRsvpPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		const rsvpEnabled = !! meta._pkit_rsvp_enabled;

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-rsvp',
				title: __( 'RSVP Settings', 'producerkit' ),
				initialOpen: false,
				icon: 'groups',
			},

			el( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Enable RSVPs', 'producerkit' ),
				checked: rsvpEnabled,
				onChange( val ) {
					updateMeta( '_pkit_rsvp_enabled', val );
				},
				help: __(
					'Adds a form to the event page, and to the Event List and Event Card blocks.',
					'producerkit'
				),
			} ),

			rsvpEnabled
				? el(
						wp.element.Fragment,
						null,
						el( RangeControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'RSVP Cap', 'producerkit' ),
							value: meta._pkit_rsvp_cap || 0,
							onChange( val ) {
								updateMeta( '_pkit_rsvp_cap', val );
							},
							min: 0,
							max: 200,
							help: __(
								'0 = unlimited. Total headcount including party sizes.',
								'producerkit'
							),
						} ),

						el( TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'Button Label', 'producerkit' ),
							value: meta._pkit_rsvp_label || '',
							onChange( val ) {
								updateMeta( '_pkit_rsvp_label', val );
							},
							placeholder: "I'm coming!",
							help: __(
								'Custom text for the RSVP button.',
								'producerkit'
							),
						} ),

						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Require an Email', 'producerkit' ),
							checked: !! meta._pkit_rsvp_email_required,
							onChange( val ) {
								updateMeta( '_pkit_rsvp_email_required', val );
							},
							help: __(
								'Worth turning on when places are limited, so you can reach every guest if plans change. Off, the email box is optional.',
								'producerkit'
							),
						} ),

						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Manually Close RSVPs', 'producerkit' ),
							checked: !! meta._pkit_rsvp_closed,
							onChange( val ) {
								updateMeta( '_pkit_rsvp_closed', val );
							},
							help: __(
								'Close RSVPs regardless of the cap.',
								'producerkit'
							),
						} )
				  )
				: null
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 3: Event Info
	 * ───────────────────────────────────────────── */

	function EventInfoPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-info',
				title: __( 'Event Info', 'producerkit' ),
				initialOpen: false,
				icon: 'info-outline',
			},

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Cost / Donation Note', 'producerkit' ),
				value: meta._pkit_cost_note || '',
				onChange( val ) {
					updateMeta( '_pkit_cost_note', val );
				},
				placeholder: __(
					'Donation-based — suggested $10/person',
					'producerkit'
				),
				help: __( 'Shown on the event card.', 'producerkit' ),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'What to Bring', 'producerkit' ),
				value: meta._pkit_what_to_bring || '',
				onChange( val ) {
					updateMeta( '_pkit_what_to_bring', val );
				},
				placeholder: __(
					'A side dish or dessert to share',
					'producerkit'
				),
				help: __(
					'Shown on the event card with a 🧺 icon.',
					'producerkit'
				),
			} ),

			el( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Event Cancelled', 'producerkit' ),
				checked: !! meta._pkit_cancelled,
				onChange( val ) {
					updateMeta( '_pkit_cancelled', val );
				},
				help: __(
					'Mark this event as cancelled. It will show a cancelled badge.',
					'producerkit'
				),
			} ),

			!! meta._pkit_cancelled
				? el(
						Notice,
						{
							status: 'error',
							isDismissible: false,
						},
						__(
							'This event is marked as cancelled. It will display with a cancelled badge on the front end.',
							'producerkit'
						)
				  )
				: null
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 4: Featured Products
	 *
	 * _pkit_featured_product_ids has been returned by two REST responses
	 * since it was registered and written by nothing, so a client could read
	 * an array that was always empty. This is the writer.
	 * ───────────────────────────────────────────── */

	function EventFeaturedProductsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const featuredIds = meta._pkit_featured_product_ids || [];

		// Extracted so the dependency is a plain value the linter can check;
		// an expression inline in the array cannot be verified statically.
		const featuredKey = featuredIds.join( ',' );

		const allProducts = useSelect( function ( select ) {
			return (
				select( 'core' ).getEntityRecords( 'postType', 'pkit_product', {
					per_page: 50,
					status: 'publish',
					_fields: 'id,title',
				} ) || []
			);
		}, [] );

		// Kept separate from allProducts: a featured product beyond the first
		// fifty, or one since unpublished, still has to render as a row the
		// producer can remove rather than vanishing from the panel while
		// staying in the meta.
		const featuredProducts = useSelect(
			function ( select ) {
				if ( ! featuredIds.length ) {
					return [];
				}

				return featuredIds
					.map( function ( id ) {
						return select( 'core' ).getEntityRecord(
							'postType',
							'pkit_product',
							id
						);
					} )
					.filter( Boolean );
			},
			[ featuredKey ]
		);

		function setFeatured( ids ) {
			setMeta(
				Object.assign( {}, meta, { _pkit_featured_product_ids: ids } )
			);
		}

		const available = allProducts.filter( function ( product ) {
			return featuredIds.indexOf( product.id ) === -1;
		} );

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-featured-products',
				title: __( 'Featured Products', 'producerkit' ),
				initialOpen: false,
				icon: 'tag',
			},

			el(
				'p',
				{ className: 'components-base-control__help' },
				__(
					'What you are bringing to this one. Shown on the event in the API, so a booth listing can name the three things worth the trip.',
					'producerkit'
				)
			),

			featuredProducts.length > 0
				? el(
						'div',
						null,
						featuredProducts.map( function ( product ) {
							return el(
								'div',
								{
									key: product.id,
									className: 'pkit-panel__item',
								},
								el(
									'span',
									null,
									product.title?.rendered ||
										__( '(untitled)', 'producerkit' )
								),
								el( Button, {
									size: 'compact',
									isDestructive: true,
									icon: 'no-alt',
									label: __( 'Remove', 'producerkit' ),
									onClick() {
										setFeatured(
											featuredIds.filter(
												function ( id ) {
													return id !== product.id;
												}
											)
										);
									},
								} )
							);
						} )
				  )
				: null,

			available.length > 0
				? el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Add a product', 'producerkit' ),
						hideLabelFromVision: true,
						value: '',
						options: [
							{
								label: __( '— Add a product —', 'producerkit' ),
								value: '',
							},
						].concat(
							available.map( function ( product ) {
								return {
									label:
										product.title?.rendered ||
										__( '(untitled)', 'producerkit' ),
									value: product.id,
								};
							} )
						),
						onChange( value ) {
							const id = parseInt( value, 10 );

							if ( id && featuredIds.indexOf( id ) === -1 ) {
								setFeatured( featuredIds.concat( [ id ] ) );
							}
						},
				  } )
				: el(
						'p',
						{ className: 'components-base-control__help' },
						allProducts.length === 0
							? __(
									'No products created yet. Add them under Catalog in the sidebar.',
									'producerkit'
							  )
							: __(
									'Every product is already featured.',
									'producerkit'
							  )
				  )
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel: Recurrence
	 *
	 * Most producers should never see an RRULE. The patterns below cover
	 * what a market, a class or a pickup day actually does; the raw field is
	 * there for the rest, behind a toggle.
	 *
	 * The server is the only thing that decides whether a rule is valid.
	 * Reimplementing RFC 5545 here would mean two parsers to keep agreeing
	 * with each other forever, and the one that disagreed would be this one.
	 * ───────────────────────────────────────────── */

	const WEEKDAY_CODES = [ 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' ];

	/**
	 * Build a rule from a pattern and the event's own start date.
	 *
	 * @param pattern
	 * @param startIso
	 */
	function ruleFor( pattern, startIso ) {
		const start = startIso ? new Date( startIso ) : new Date();
		const day = WEEKDAY_CODES[ start.getDay() ];

		switch ( pattern ) {
			case 'weekly':
				return 'FREQ=WEEKLY;BYDAY=' + day;
			case 'fortnightly':
				return 'FREQ=WEEKLY;INTERVAL=2;BYDAY=' + day;
			case 'monthly-date':
				return 'FREQ=MONTHLY';
			case 'monthly-first':
				return 'FREQ=MONTHLY;BYDAY=1' + day;
			case 'monthly-last':
				return 'FREQ=MONTHLY;BYDAY=-1' + day;
			case 'yearly':
				return 'FREQ=YEARLY';
			default:
				return '';
		}
	}

	/**
	 * Which pattern, if any, a stored rule came from — so reopening the event
	 * shows the choice the producer made rather than resetting to Custom.
	 *
	 * @param rule
	 * @param startIso
	 */
	function patternFor( rule, startIso ) {
		if ( ! rule ) {
			return 'none';
		}

		const patterns = [
			'weekly',
			'fortnightly',
			'monthly-date',
			'monthly-first',
			'monthly-last',
			'yearly',
		];

		for ( let i = 0; i < patterns.length; i++ ) {
			if ( ruleFor( patterns[ i ], startIso ) === rule ) {
				return patterns[ i ];
			}
		}

		return 'custom';
	}

	function EventRecurrencePanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const rule = meta._pkit_recurrence_rule || '';
		const startIso = meta._pkit_start_datetime || '';

		const _preview = useState( null );
		const preview = _preview[ 0 ];
		const setPreview = _preview[ 1 ];

		const _busy = useState( false );
		const busy = _busy[ 0 ];
		const setBusy = _busy[ 1 ];

		const _advanced = useState( false );
		const advanced = _advanced[ 0 ];
		const setAdvanced = _advanced[ 1 ];

		// Ask the server what the rule means, whenever it or the start moves.
		useEffect(
			function () {
				if ( ! rule ) {
					setPreview( null );
					return;
				}

				let cancelled = false;
				setBusy( true );

				apiFetch( {
					path: '/producerkit/v1/recurrence/preview',
					method: 'POST',
					data: { rule, start: startIso },
				} )
					.then( function ( result ) {
						if ( ! cancelled ) {
							setPreview( result );
							setBusy( false );
						}
					} )
					.catch( function () {
						if ( ! cancelled ) {
							// A failed request is not a failed rule; say so
							// rather than showing a refusal nobody caused.
							setPreview( null );
							setBusy( false );
						}
					} );

				return function () {
					cancelled = true;
				};
			},
			[ rule, startIso ]
		);

		function setRule( value ) {
			setMeta(
				Object.assign( {}, meta, { _pkit_recurrence_rule: value } )
			);
		}

		const pattern = patternFor( rule, startIso );

		const children = [
			el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'pattern',
				label: __( 'Repeats', 'producerkit' ),
				value: pattern,
				options: [
					{
						label: __( 'Does not repeat', 'producerkit' ),
						value: 'none',
					},
					{
						label: __( 'Every week', 'producerkit' ),
						value: 'weekly',
					},
					{
						label: __( 'Every other week', 'producerkit' ),
						value: 'fortnightly',
					},
					{
						label: __( 'Every month, on this date', 'producerkit' ),
						value: 'monthly-date',
					},
					{
						label: __(
							'Every month, on the first of this weekday',
							'producerkit'
						),
						value: 'monthly-first',
					},
					{
						label: __(
							'Every month, on the last of this weekday',
							'producerkit'
						),
						value: 'monthly-last',
					},
					{
						label: __( 'Every year', 'producerkit' ),
						value: 'yearly',
					},
					{
						label: __( 'Custom rule…', 'producerkit' ),
						value: 'custom',
					},
				],
				onChange( value ) {
					if ( value === 'custom' ) {
						setAdvanced( true );
						return;
					}

					setAdvanced( false );
					setRule( ruleFor( value, startIso ) );
				},
				help: startIso
					? __(
							'Worked out from this event’s own start date.',
							'producerkit'
					  )
					: __(
							'Set a start date first — the pattern is worked out from it.',
							'producerkit'
					  ),
			} ),
		];

		if ( advanced || pattern === 'custom' ) {
			children.push(
				el( TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					key: 'raw',
					label: __( 'Recurrence rule', 'producerkit' ),
					value: rule,
					onChange: setRule,
					help: __(
						'An iCal RRULE. Supported: FREQ, INTERVAL, COUNT, UNTIL, BYDAY, BYMONTHDAY, BYMONTH.',
						'producerkit'
					),
				} )
			);
		}

		if ( busy ) {
			children.push( el( Spinner, { key: 'busy' } ) );
		}

		// The refusal, finally shown to the person who caused it.
		if ( preview && ! preview.valid ) {
			children.push(
				el(
					Notice,
					{ key: 'error', status: 'error', isDismissible: false },
					preview.message
				)
			);
		}

		if (
			preview &&
			preview.valid &&
			preview.dates &&
			preview.dates.length
		) {
			children.push(
				el(
					'div',
					{ key: 'dates' },
					el( 'strong', null, __( 'Next dates', 'producerkit' ) ),
					el(
						'ul',
						{ className: 'pkit-panel__dates' },
						preview.dates.map( function ( d ) {
							return el( 'li', { key: d.iso }, d.label );
						} )
					),
					preview.more
						? el(
								'p',
								{ className: 'components-base-control__help' },
								__(
									'…and more. Dates are created about a year ahead and topped up daily.',
									'producerkit'
								)
						  )
						: null
				)
			);
		}

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-recurrence',
				title: __( 'Recurrence', 'producerkit' ),
				initialOpen: false,
				icon: 'update',
			},
			children
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel: Who and when
	 *
	 * Four things any event can have. Written as musician fields to begin
	 * with — support acts, doors, age limit, tickets — until it became clear
	 * that two farmers sharing a booth is a support act, and a co-teacher is
	 * too. The words come from the producer profile; the fields do not.
	 *
	 * Collapsed by default. A farm that never sets an age restriction loses
	 * nothing to a closed panel, and letting profiles opt in would put back
	 * the per-trade branching this avoids.
	 * ───────────────────────────────────────────── */

	function EventWhoAndWhenPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_event', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		const doors = meta._pkit_doors_datetime || '';
		const start = meta._pkit_start_datetime || '';

		// The comparison a sanitize_callback cannot make: it is handed the
		// value with no object id, so it never sees the start time. Told here
		// while the producer is still looking at it, rather than discarding
		// what they typed or printing "Doors 9pm, starts 7pm" on the site.
		const doorsAfterStart = doors && start && doors >= start;

		const children = [
			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'also',
				label: fieldText(
					'_pkit_also_appearing',
					'label',
					__( 'Also appearing', 'producerkit' )
				),
				value: meta._pkit_also_appearing || '',
				onChange( value ) {
					updateMeta( '_pkit_also_appearing', value );
				},
				// The link hint is appended rather than written into each
				// profile's help text: eight profiles override this field with
				// their own trade wording, and the sentence about pasting an
				// address is the same in all of them.
				help:
					fieldText(
						'_pkit_also_appearing',
						'help',
						__(
							'Who else is on this — another maker, another act, a co-teacher.',
							'producerkit'
						)
					) +
					' ' +
					__(
						'Paste their web address after the name to link to them.',
						'producerkit'
					),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'doors',
				label: fieldText(
					'_pkit_doors_datetime',
					'label',
					__( 'Doors open', 'producerkit' )
				),
				type: 'datetime-local',
				value: doors,
				onChange( value ) {
					updateMeta( '_pkit_doors_datetime', value );
				},
				help: fieldText(
					'_pkit_doors_datetime',
					'help',
					__(
						'When people can arrive, if that is earlier than when it starts.',
						'producerkit'
					)
				),
			} ),
		];

		if ( doorsAfterStart ) {
			children.push(
				el(
					Notice,
					{
						key: 'doors-warning',
						status: 'warning',
						isDismissible: false,
					},
					__(
						'Doors are at or after the start time, so they will not be shown. Set them earlier, or clear them.',
						'producerkit'
					)
				)
			);
		}

		children.push(
			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'age',
				label: fieldText(
					'_pkit_age_restriction',
					'label',
					__( 'Age restriction', 'producerkit' )
				),
				value: meta._pkit_age_restriction || '',
				onChange( value ) {
					updateMeta( '_pkit_age_restriction', value );
				},
				placeholder: __(
					'e.g. 18+, All ages, Under-12s with an adult',
					'producerkit'
				),
				help: fieldText(
					'_pkit_age_restriction',
					'help',
					__( 'Leave blank if anyone can come.', 'producerkit' )
				),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'tickets',
				label: fieldText(
					'_pkit_ticket_url',
					'label',
					__( 'Ticket link', 'producerkit' )
				),
				type: 'url',
				value: meta._pkit_ticket_url || '',
				onChange( value ) {
					updateMeta( '_pkit_ticket_url', value );
				},
				placeholder: 'https://',
				help: fieldText(
					'_pkit_ticket_url',
					'help',
					__(
						'Where tickets are sold. This plugin does not sell them.',
						'producerkit'
					)
				),
			} )
		);

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_event' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-event-who-and-when',
				title: __( 'Who and When', 'producerkit' ),
				initialOpen: false,
				icon: 'groups',
			},
			children
		);
	}

	/* ─────────────────────────────────────────────
	 * Register
	 * ───────────────────────────────────────────── */

	registerPlugin( 'pkit-event-details', {
		render: EventDetailsPanel,
		icon: 'calendar-alt',
	} );

	registerPlugin( 'pkit-event-rsvp', {
		render: EventRsvpPanel,
		icon: 'groups',
	} );

	registerPlugin( 'pkit-event-featured-products', {
		render: EventFeaturedProductsPanel,
		icon: 'tag',
	} );

	registerPlugin( 'pkit-event-recurrence', {
		render: EventRecurrencePanel,
		icon: 'update',
	} );

	registerPlugin( 'pkit-event-who-and-when', {
		render: EventWhoAndWhenPanel,
		icon: 'groups',
	} );

	registerPlugin( 'pkit-event-info', {
		render: EventInfoPanel,
		icon: 'info-outline',
	} );
} )();
