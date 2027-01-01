/**
 * Location Editor Sidebar — custom panels for pkit_location meta.
 *
 * Registers two sidebar panels:
 *   1. Location Details — address, type, hours, Venmo, coordinates
 *   2. Stand Schedule   — season dates, weekly schedule builder, auto-toggle
 *
 * Uses PluginDocumentSettingPanel + useEntityProp (no build step).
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
	const Button = wp.components.Button;
	/* ─────────────────────────────────────────────
	 * Panel 1: Location Details
	 * ───────────────────────────────────────────── */

	function LocationDetailsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _address = useEntityProp( 'postType', 'pkit_location', 'meta' );
		const meta = _address[ 0 ];
		const setMeta = _address[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_location' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-location-details',
				title: __( 'Location Details', 'producerkit' ),
				initialOpen: true,
				icon: 'store',
			},

			el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Location Type', 'producerkit' ),
				value: meta._pkit_location_type || 'stand',
				options: [
					{
						label: __( 'Farm Stand', 'producerkit' ),
						value: 'stand',
					},
					{
						label: __( 'Farmers Market', 'producerkit' ),
						value: 'market',
					},
					{ label: __( 'On-Farm', 'producerkit' ), value: 'on-farm' },
					{
						label: __( 'Retailer', 'producerkit' ),
						value: 'retailer',
					},
					{ label: __( 'Other', 'producerkit' ), value: 'other' },
				],
				onChange( val ) {
					updateMeta( '_pkit_location_type', val );
				},
				help: __( 'What kind of location is this?', 'producerkit' ),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Address', 'producerkit' ),
				value: meta._pkit_address || '',
				onChange( val ) {
					updateMeta( '_pkit_address', val );
				},
				placeholder: __(
					'123 Farm Road, Yourtown, ST 00000',
					'producerkit'
				),
				help: __(
					'Full street address shown to visitors.',
					'producerkit'
				),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Hours', 'producerkit' ),
				value: meta._pkit_hours || '',
				onChange( val ) {
					updateMeta( '_pkit_hours', val );
				},
				placeholder: __(
					'Saturdays 1:00 – 4:00 PM, May – December',
					'producerkit'
				),
				help: __(
					'Displayed on the front end. Free-form text.',
					'producerkit'
				),
			} ),

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Venmo Handle', 'producerkit' ),
				value: meta._pkit_venmo_handle || '',
				onChange( val ) {
					updateMeta( '_pkit_venmo_handle', val.replace( /^@/, '' ) );
				},
				placeholder: __( 'examplefarm', 'producerkit' ),
				help: __(
					'Without the @. Used to generate the Venmo payment link.',
					'producerkit'
				),
			} ),

			el(
				'div',
				{ className: 'pkit-panel__row' },
				el( TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					label: __( 'Latitude', 'producerkit' ),
					type: 'number',
					step: 'any',
					value: meta._pkit_lat || '',
					onChange( val ) {
						updateMeta( '_pkit_lat', parseFloat( val ) || 0 );
					},
				} ),
				el( TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					label: __( 'Longitude', 'producerkit' ),
					type: 'number',
					step: 'any',
					value: meta._pkit_lng || '',
					onChange( val ) {
						updateMeta( '_pkit_lng', parseFloat( val ) || 0 );
					},
				} )
			),

			el( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Currently Open', 'producerkit' ),
				checked: !! meta._pkit_is_open,
				onChange( val ) {
					updateMeta( '_pkit_is_open', val );
				},
				help: __(
					'Toggle this location open or closed right now.',
					'producerkit'
				),
			} ),

			meta._pkit_status_message !== undefined
				? el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Status Message', 'producerkit' ),
						value: meta._pkit_status_message || '',
						onChange( val ) {
							updateMeta( '_pkit_status_message', val );
						},
						placeholder: __( 'Back at 2 PM', 'producerkit' ),
						help: __(
							'Optional message shown alongside open/closed status.',
							'producerkit'
						),
				  } )
				: null
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 2: Stand Schedule & Season
	 * ───────────────────────────────────────────── */

	const DAY_LABELS = [
		__( 'Sunday', 'producerkit' ),
		__( 'Monday', 'producerkit' ),
		__( 'Tuesday', 'producerkit' ),
		__( 'Wednesday', 'producerkit' ),
		__( 'Thursday', 'producerkit' ),
		__( 'Friday', 'producerkit' ),
		__( 'Saturday', 'producerkit' ),
	];

	function StandSchedulePanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_location', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// Parse schedule JSON into array.
		const scheduleRaw = meta._pkit_weekly_schedule || '[]';
		let schedule;
		try {
			schedule = JSON.parse( scheduleRaw );
			if ( ! Array.isArray( schedule ) ) {
				schedule = [];
			}
		} catch ( e ) {
			schedule = [];
		}

		function updateSchedule( newSchedule ) {
			updateMeta(
				'_pkit_weekly_schedule',
				JSON.stringify( newSchedule )
			);
		}

		function addDay() {
			// Find first day not in schedule.
			const usedDays = schedule.map( function ( e ) {
				return e.day;
			} );
			let nextDay = 6; // Default to Saturday.
			for ( let d = 0; d <= 6; d++ ) {
				if ( usedDays.indexOf( d ) === -1 ) {
					nextDay = d;
					break;
				}
			}
			const updated = schedule.concat( [
				{ day: nextDay, open: '09:00', close: '16:00' },
			] );
			updateSchedule( updated );
		}

		function removeDay( index ) {
			const updated = schedule.filter( function ( _, i ) {
				return i !== index;
			} );
			updateSchedule( updated );
		}

		function updateDay( index, field, value ) {
			const updated = schedule.map( function ( entry, i ) {
				if ( i !== index ) {
					return entry;
				}
				const copy = Object.assign( {}, entry );
				copy[ field ] = field === 'day' ? parseInt( value, 10 ) : value;
				return copy;
			} );
			updateSchedule( updated );
		}

		// Season date handling.
		const seasonStart = meta._pkit_season_start || '';
		const seasonEnd = meta._pkit_season_end || '';

		// Pickup blackout dates (JSON array of YYYY-MM-DD in meta).
		const blackouts = parseBlackouts();

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_location' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-stand-schedule',
				title: __( 'Schedule & Season', 'producerkit' ),
				initialOpen: false,
				icon: 'clock',
			},

			// Season dates.
			el(
				'fieldset',
				{ className: 'pkit-panel__group' },
				el( 'legend', null, __( 'Season Dates', 'producerkit' ) ),
				el(
					'p',
					{ className: 'components-base-control__help' },
					__( 'Leave blank if open year-round.', 'producerkit' )
				),
				el(
					'div',
					{ className: 'pkit-panel__row' },
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Start', 'producerkit' ),
						type: 'date',
						value: seasonStart,
						onChange( val ) {
							updateMeta( '_pkit_season_start', val );
						},
					} ),
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'End', 'producerkit' ),
						type: 'date',
						value: seasonEnd,
						onChange( val ) {
							updateMeta( '_pkit_season_end', val );
						},
					} )
				)
			),

			// Auto-toggle.
			el( ToggleControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Auto-toggle from schedule', 'producerkit' ),
				checked: !! meta._pkit_auto_toggle,
				onChange( val ) {
					updateMeta( '_pkit_auto_toggle', val );
				},
				help: __(
					'Automatically open/close based on the weekly schedule below.',
					'producerkit'
				),
			} ),

			// Weekly schedule entries.
			el(
				'fieldset',
				{ className: 'pkit-panel__group' },
				el( 'legend', null, __( 'Weekly Schedule', 'producerkit' ) ),

				schedule.length === 0
					? el(
							'p',
							{ className: 'components-base-control__help' },
							__(
								'No schedule set. Add a day below.',
								'producerkit'
							)
					  )
					: null,

				schedule.map( function ( entry, i ) {
					// Two lines: a day, two times and a button do not fit on one.
					return el(
						'div',
						{ key: i, className: 'pkit-panel__card' },
						el(
							'div',
							{ className: 'pkit-panel__row' },
							el( SelectControl, {
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
								label: __( 'Day', 'producerkit' ),
								hideLabelFromVision: true,
								value: entry.day,
								options: DAY_LABELS.map( function ( label, d ) {
									return { label, value: d };
								} ),
								onChange( val ) {
									updateDay( i, 'day', val );
								},
							} ),
							el( Button, {
								isDestructive: true,
								size: 'compact',
								icon: 'no-alt',
								label: __( 'Remove', 'producerkit' ),
								onClick() {
									removeDay( i );
								},
							} )
						),
						el(
							'div',
							{ className: 'pkit-panel__row' },
							el( TextControl, {
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
								label: __( 'Open', 'producerkit' ),
								type: 'time',
								value: entry.open || '09:00',
								onChange( val ) {
									updateDay( i, 'open', val );
								},
							} ),
							el( TextControl, {
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
								label: __( 'Close', 'producerkit' ),
								type: 'time',
								value: entry.close || '16:00',
								onChange( val ) {
									updateDay( i, 'close', val );
								},
							} )
						)
					);
				} ),

				schedule.length < 7
					? el(
							Button,
							{
								variant: 'secondary',
								size: 'compact',
								icon: 'plus-alt2',
								onClick: addDay,
							},
							__( 'Add Day', 'producerkit' )
					  )
					: null
			),

			// Pickup blackout dates (holidays, closures).
			el(
				'fieldset',
				{ className: 'pkit-panel__group' },
				el( 'legend', null, __( 'Closed Dates', 'producerkit' ) ),
				el(
					'p',
					{ className: 'components-base-control__help' },
					__(
						'Specific dates with no pickups — holidays, closures. Pre-orders for these dates are refused.',
						'producerkit'
					)
				),

				blackouts.map( function ( date, i ) {
					return el(
						'div',
						{ key: 'b' + i, className: 'pkit-panel__row' },
						el( TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'Closed date', 'producerkit' ),
							hideLabelFromVision: true,
							type: 'date',
							value: date,
							onChange( val ) {
								updateBlackout( i, val );
							},
						} ),
						el( Button, {
							isDestructive: true,
							size: 'compact',
							icon: 'no-alt',
							label: __( 'Remove', 'producerkit' ),
							onClick() {
								removeBlackout( i );
							},
						} )
					);
				} ),

				el(
					Button,
					{
						variant: 'secondary',
						size: 'compact',
						icon: 'plus-alt2',
						onClick: addBlackout,
					},
					__( 'Add Closed Date', 'producerkit' )
				)
			)
		);

		function parseBlackouts() {
			try {
				const parsed = JSON.parse(
					meta._pkit_pickup_blackouts || '[]'
				);
				return Array.isArray( parsed ) ? parsed : [];
			} catch ( e ) {
				return [];
			}
		}

		function saveBlackouts( next ) {
			// Empty rows stay while editing; the server-side sanitizer
			// drops anything that isn't a valid date on save.
			updateMeta( '_pkit_pickup_blackouts', JSON.stringify( next ) );
		}

		function addBlackout() {
			saveBlackouts( blackouts.concat( [ '' ] ) );
		}

		function removeBlackout( index ) {
			saveBlackouts(
				blackouts.filter( function ( _, i ) {
					return i !== index;
				} )
			);
		}

		function updateBlackout( index, value ) {
			saveBlackouts(
				blackouts.map( function ( d, i ) {
					return i === index ? value : d;
				} )
			);
		}
	}

	/* ─────────────────────────────────────────────
	 * Panel 3: Payment Options
	 * ───────────────────────────────────────────── */

	// Mirrors ProducerKit\Core\Payments\method_types(). kind: handle | url | badge.
	const PAYMENT_TYPES = [
		{ value: 'venmo', label: __( 'Venmo', 'producerkit' ), kind: 'handle' },
		{
			value: 'cashapp',
			label: __( 'Cash App', 'producerkit' ),
			kind: 'handle',
		},
		{
			value: 'paypal',
			label: __( 'PayPal', 'producerkit' ),
			kind: 'handle',
		},
		{
			value: 'link',
			label: __( 'Payment Link', 'producerkit' ),
			kind: 'url',
		},
		{ value: 'cash', label: __( 'Cash', 'producerkit' ), kind: 'badge' },
		{ value: 'check', label: __( 'Check', 'producerkit' ), kind: 'badge' },
		{
			value: 'snap_ebt',
			label: __( 'SNAP/EBT', 'producerkit' ),
			kind: 'badge',
		},
		{
			value: 'market_voucher',
			label: __( 'Market Vouchers (WIC/Sr FMNP)', 'producerkit' ),
			kind: 'badge',
		},
	];

	function paymentKind( type ) {
		const found = PAYMENT_TYPES.filter( function ( t ) {
			return t.value === type;
		} )[ 0 ];
		return found ? found.kind : 'badge';
	}

	function PaymentOptionsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_location', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const currentId = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );

		// Other locations that already have a list worth copying. Read through
		// the entity store the panel already uses, so this needs no endpoint
		// of its own — one less permanent route for the sake of one control.
		const donors = useSelect(
			function ( select ) {
				const records = select( 'core' ).getEntityRecords(
					'postType',
					'pkit_location',
					{ per_page: 50, status: 'any', _locale: 'user' }
				);

				if ( ! records ) {
					return [];
				}

				return records
					.filter( function ( record ) {
						if ( record.id === currentId ) {
							return false;
						}
						const raw =
							( record.meta || {} )._pkit_payment_methods || '';
						try {
							return JSON.parse( raw || '[]' ).length > 0;
						} catch ( e ) {
							return false;
						}
					} )
					.map( function ( record ) {
						return {
							id: record.id,
							title:
								( record.title && record.title.rendered ) ||
								__( '(no title)', 'producerkit' ),
							raw: ( record.meta || {} )._pkit_payment_methods,
						};
					} );
			},
			[ currentId ]
		);

		const methodsRaw = meta._pkit_payment_methods || '[]';
		let methods;
		try {
			methods = JSON.parse( methodsRaw );
			if ( ! Array.isArray( methods ) ) {
				methods = [];
			}
		} catch ( e ) {
			methods = [];
		}

		function updateMethods( next ) {
			const updated = {};
			updated._pkit_payment_methods = JSON.stringify( next );
			setMeta( Object.assign( {}, meta, updated ) );
		}

		function copyFrom( donorId ) {
			const donor = donors.filter( function ( entry ) {
				return String( entry.id ) === String( donorId );
			} )[ 0 ];

			if ( ! donor ) {
				return;
			}

			try {
				const parsed = JSON.parse( donor.raw || '[]' );
				if ( Array.isArray( parsed ) && parsed.length ) {
					updateMethods( parsed );
				}
			} catch ( e ) {
				// A donor whose meta will not parse is simply not copied.
			}
		}

		function addMethod() {
			updateMethods(
				methods.concat( [ { type: 'cash', value: '', label: '' } ] )
			);
		}

		function removeMethod( index ) {
			updateMethods(
				methods.filter( function ( _, i ) {
					return i !== index;
				} )
			);
		}

		function updateMethod( index, field, value ) {
			updateMethods(
				methods.map( function ( entry, i ) {
					if ( i !== index ) {
						return entry;
					}
					const copy = Object.assign( {}, entry );
					copy[ field ] = value;
					// Reset the value when switching to a badge type.
					if (
						field === 'type' &&
						paymentKind( value ) === 'badge'
					) {
						copy.value = '';
					}
					return copy;
				} )
			);
		}

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_location' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-payment-options',
				title: __( 'Payment Options', 'producerkit' ),
				initialOpen: false,
				icon: 'money-alt',
			},

			el(
				'p',
				{ className: 'components-base-control__help' },
				__(
					'Links (Venmo, Cash App, PayPal, custom) and accepted-payment badges (cash, SNAP/EBT, …) shown on the front end. The legacy Venmo Handle field still works if this list is empty.',
					'producerkit'
				)
			),

			methods.length === 0
				? el(
						'p',
						{ className: 'components-base-control__help' },
						__(
							'No payment options set. Add one below.',
							'producerkit'
						)
				  )
				: null,

			// Offered only while this location has nothing set and another one
			// does. It is a starting point, not a sync: what a stand takes and
			// what a market booth takes genuinely differ, which is why these
			// live per location in the first place. Copying into a list
			// already being filled in would risk overwriting the work it is
			// meant to save.
			methods.length === 0 && donors.length > 0
				? el(
						'div',
						null,
						el( SelectControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __(
								'Copy from another location',
								'producerkit'
							),
							value: '',
							options: [
								{
									value: '',
									label: __(
										'Choose a location…',
										'producerkit'
									),
								},
							].concat(
								donors.map( function ( donor ) {
									return {
										value: String( donor.id ),
										label: donor.title,
									};
								} )
							),
							onChange( value ) {
								if ( value ) {
									copyFrom( value );
								}
							},
							help: __(
								'Copies its payment options here so you can edit them. It does not keep the two in step afterwards.',
								'producerkit'
							),
						} )
				  )
				: null,

			methods.map( function ( entry, i ) {
				const kind = paymentKind( entry.type );
				return el(
					'div',
					{ key: i, className: 'pkit-panel__card' },
					el(
						'div',
						{ className: 'pkit-panel__row' },
						el( SelectControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'Method', 'producerkit' ),
							value: entry.type,
							options: PAYMENT_TYPES.map( function ( t ) {
								return { label: t.label, value: t.value };
							} ),
							onChange( val ) {
								updateMethod( i, 'type', val );
							},
						} ),
						el( Button, {
							isDestructive: true,
							size: 'compact',
							icon: 'no-alt',
							label: __( 'Remove', 'producerkit' ),
							onClick() {
								removeMethod( i );
							},
						} )
					),
					kind === 'handle'
						? el( TextControl, {
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
								label: __( 'Handle', 'producerkit' ),
								value: entry.value || '',
								onChange( val ) {
									updateMethod(
										i,
										'value',
										val.replace( /^[@$]/, '' )
									);
								},
								placeholder: __( 'examplefarm', 'producerkit' ),
								help: __(
									'Username without the @ or $.',
									'producerkit'
								),
						  } )
						: null,
					kind === 'url'
						? el( TextControl, {
								__nextHasNoMarginBottom: true,
								__next40pxDefaultSize: true,
								label: __( 'URL', 'producerkit' ),
								type: 'url',
								value: entry.value || '',
								onChange( val ) {
									updateMethod( i, 'value', val );
								},
								placeholder: __(
									'https://squareup.com/…',
									'producerkit'
								),
						  } )
						: null,
					el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Display label (optional)', 'producerkit' ),
						value: entry.label || '',
						onChange( val ) {
							updateMethod( i, 'label', val );
						},
						placeholder: '',
					} )
				);
			} ),

			el(
				Button,
				{
					variant: 'secondary',
					size: 'compact',
					icon: 'plus-alt2',
					onClick: addMethod,
				},
				__( 'Add Payment Option', 'producerkit' )
			)
		);
	}

	/* ─────────────────────────────────────────────
	 * Register
	 * ───────────────────────────────────────────── */

	registerPlugin( 'pkit-location-details', {
		render: LocationDetailsPanel,
		icon: 'store',
	} );

	registerPlugin( 'pkit-stand-schedule', {
		render: StandSchedulePanel,
		icon: 'clock',
	} );

	registerPlugin( 'pkit-payment-options', {
		render: PaymentOptionsPanel,
		icon: 'money-alt',
	} );
} )();
