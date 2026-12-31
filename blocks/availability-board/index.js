/**
 * Availability Board — editor block (no-build IIFE).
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
	const _n = i18n._n;
	const addQueryArgs = url.addQueryArgs;
	const sprintf = i18n.sprintf;
	const Fragment = element.Fragment;
	const useState = element.useState;
	const useEffect = element.useEffect;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const CheckboxControl = components.CheckboxControl;
	const SelectControl = components.SelectControl;
	const TextControl = components.TextControl;
	const Placeholder = components.Placeholder;
	const Spinner = components.Spinner;

	const ALL_STATUSES = [
		'abundant',
		'available',
		'limited',
		'sold_out',
		'unavailable',
	];

	const STATUS_LABELS = {
		abundant: __( 'Abundant', 'producerkit' ),
		available: __( 'Available', 'producerkit' ),
		limited: __( 'Limited', 'producerkit' ),
		sold_out: __( 'Sold out', 'producerkit' ),
		unavailable: __( 'Unavailable', 'producerkit' ),
	};

	function getRestBase() {
		return (
			( window.pkitSettings || {} ).restBase || '/wp-json/producerkit/v1'
		);
	}

	function statusLabel( slug ) {
		return STATUS_LABELS[ slug ] || slug;
	}

	// What visitors read when the setting is left empty. Written there and not
	// saved as the setting's default, which could never be translated.
	const EMPTY_MESSAGE = __(
		"Check back soon — we're updating what's available this week!",
		'producerkit'
	);

	/**
	 * The count, worded as the page words it.
	 *
	 * @param {number} showing
	 * @param {number} total
	 */
	function countText( showing, total ) {
		if ( showing === total ) {
			return sprintf(
				/* translators: %d: number of items shown on the availability board. */
				_n(
					'Showing %d item',
					'Showing %d items',
					total,
					'producerkit'
				),
				total
			);
		}

		return sprintf(
			/* translators: 1: items currently showing. 2: items on the board in total. */
			_n(
				'Showing %1$d of %2$d item',
				'Showing %1$d of %2$d items',
				total,
				'producerkit'
			),
			showing,
			total
		);
	}

	registerBlockType( 'producerkit/availability-board', {
		edit: function EditBoard( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const layout = attributes.layout;
			const showFilters = attributes.showFilters;
			const showImages = attributes.showImages;
			const showPrices = attributes.showPrices;
			const showQuantityNotes = attributes.showQuantityNotes;
			const locationId = attributes.locationId;
			const productType = attributes.productType;

			// None ticked hides nothing, which is the same as all of them.
			const shownStatuses = attributes.defaultStatuses.length
				? attributes.defaultStatuses
				: ALL_STATUSES;

			// Board data from REST.
			const _board = useState( null );
			const board = _board[ 0 ];
			const setBoard = _board[ 1 ];

			const _loading = useState( false );
			const loading = _loading[ 0 ];
			const setLoading = _loading[ 1 ];

			const _error = useState( '' );
			const error = _error[ 0 ];
			const setError = _error[ 1 ];

			// Fetch board data when locationId changes.
			useEffect(
				function () {
					setLoading( true );
					setError( '' );
					fetch(
						addQueryArgs( getRestBase() + '/board', {
							location: locationId || undefined,
							product_type: productType || undefined,
						} )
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
							setBoard( payload );
							setLoading( false );
						} )
						.catch( function () {
							setError(
								__(
									'Could not load board data.',
									'producerkit'
								)
							);
							setBoard( null );
							setLoading( false );
						} );
				},
				[ locationId, productType ]
			);

			const blockProps = useBlockProps( {
				className: 'pkit-avail-board pkit-avail-board--' + layout,
			} );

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
							{ className: 'pkit-avail-board__loading' },
							el( Spinner ),
							' Loading availability data\u2026'
						)
					)
				);
			}

			// Error state.
			if ( error || ! board ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'div',
						blockProps,
						el( Placeholder, {
							icon: 'warning',
							label: __( 'Availability Board', 'producerkit' ),
							instructions:
								error ||
								__( 'Board data unavailable.', 'producerkit' ),
						} )
					)
				);
			}

			// Empty board.
			// The page hides the other statuses until a visitor asks for them.
			const groups = ( board.groups || [] )
				.map( function ( group ) {
					return Object.assign( {}, group, {
						items: group.items.filter( function ( item ) {
							return shownStatuses.includes( item.status );
						} ),
					} );
				} )
				.filter( function ( group ) {
					return group.items.length > 0;
				} );
			const total = board.total_items || 0;
			const showing = groups.reduce( function ( sum, group ) {
				return sum + group.items.length;
			}, 0 );
			const hidden = ( board.statuses || [] ).filter( function ( s ) {
				return ! shownStatuses.includes( s );
			} );

			if ( total === 0 ) {
				return el(
					Fragment,
					null,
					renderInspector(),
					el(
						'section',
						blockProps,
						el(
							'p',
							{ className: 'pkit-avail-board__empty' },
							attributes.emptyMessage.trim() || EMPTY_MESSAGE
						)
					)
				);
			}

			// Live preview.
			return el(
				Fragment,
				null,
				renderInspector(),
				el(
					'section',
					blockProps,

					// What is showing, as the page says it, with the filters
					// folded away.
					el(
						'p',
						{ className: 'pkit-avail-board__state' },
						el(
							'span',
							{ className: 'pkit-avail-board__count' },
							countText( showing, total )
						),
						showFilters && ! hidden.length
							? el(
									'span',
									{
										className:
											'pkit-avail-board__state-note',
									},
									__(
										'· everything on the board',
										'producerkit'
									)
							  )
							: null,
						showFilters
							? hidden.map( function ( status ) {
									return el(
										'span',
										{
											key: status,
											className: 'pkit-avail-board__pill',
										},
										el(
											'span',
											null,
											sprintf(
												/* translators: %s: an availability status, e.g. "Sold out". */
												__(
													'hiding %s',
													'producerkit'
												),
												statusLabel( status )
											)
										),
										el(
											'button',
											{
												type: 'button',
												disabled: true,
												'aria-hidden': true,
											},
											'\u00d7'
										)
									);
							  } )
							: null
					),
					showFilters
						? el(
								'span',
								{ className: 'pkit-avail-board__disclosure' },
								el(
									'span',
									{
										className: 'pkit-avail-board__caret',
										'aria-hidden': true,
									},
									'\u203a'
								),
								el(
									'span',
									null,
									__( 'Filter', 'producerkit' )
								)
						  )
						: null,

					// Groups.
					groups.map( function ( group ) {
						return el(
							'div',
							{
								key: group.slug,
								className: 'pkit-avail-board__group',
							},
							el(
								'h3',
								{ className: 'pkit-avail-board__group-title' },
								group.label,
								el(
									'span',
									{
										className:
											'pkit-avail-board__group-count',
									},
									group.items.length
								)
							),
							el(
								'div',
								{
									className:
										'pkit-avail-board__items pkit-avail-board__items--' +
										layout,
								},
								group.items.map( function ( item ) {
									return el(
										'article',
										{
											key:
												item.availability_id ||
												item.product_id,
											className: 'pkit-avail-board__item',
										},
										// Thumbnail.
										showImages && item.thumbnail_url
											? el(
													'div',
													{
														className:
															'pkit-avail-board__item-image',
													},
													el( 'img', {
														src: item.thumbnail_url,
														alt: '',
														loading: 'lazy',
														width: 80,
														height: 80,
													} )
											  )
											: null,
										// Body.
										el(
											'div',
											{
												className:
													'pkit-avail-board__item-body',
											},
											el(
												'div',
												{
													className:
														'pkit-avail-board__item-header',
												},
												el(
													'span',
													{
														className:
															'pkit-avail-board__item-name',
													},
													item.product_name
												),
												el(
													'span',
													{
														className:
															'pkit-availability-badge pkit-availability-badge--' +
															item.status,
													},
													statusLabel( item.status )
												)
											),
											showPrices && item.price
												? el(
														'span',
														{
															className:
																'pkit-avail-board__item-price',
														},
														item.price,
														item.unit
															? el(
																	'span',
																	{
																		className:
																			'pkit-avail-board__item-unit',
																	},
																	' / ' +
																		item.unit
															  )
															: null
												  )
												: null,
											showQuantityNotes &&
												item.quantity_note
												? el(
														'span',
														{
															className:
																'pkit-avail-board__item-note',
														},
														item.quantity_note
												  )
												: null,
											item.seasons && item.seasons.length
												? el(
														'div',
														{
															className:
																'pkit-avail-board__item-seasons',
														},
														item.seasons.map(
															function ( s ) {
																return el(
																	'span',
																	{
																		key: s,
																		className:
																			'pkit-avail-board__season-tag',
																	},
																	s
																);
															}
														)
												  )
												: null
										)
									);
								} )
							)
						);
					} )
				)
			);

			/**
			 * Sidebar inspector — shared across all render branches.
			 */
			function renderInspector() {
				return el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{
							title: __( 'Board Settings', 'producerkit' ),
							initialOpen: true,
						},
						el( SelectControl, {
							label: __( 'Layout', 'producerkit' ),
							value: layout,
							options: [
								{
									label: __( 'Grid', 'producerkit' ),
									value: 'grid',
								},
								{
									label: __( 'List', 'producerkit' ),
									value: 'list',
								},
							],
							onChange( val ) {
								setAttributes( { layout: val } );
							},
						} ),
						el( controls.SubjectControl, {
							postType: 'pkit_location',
							unpicked: __( 'All locations', 'producerkit' ),
							help: __(
								'Pick a location to show only what is available there.',
								'producerkit'
							),
							value: locationId,
							context: props.context,
							onChange( id ) {
								setAttributes( { locationId: id } );
							},
						} ),
						el( controls.TermControl, {
							taxonomy: 'pkit_product_type',
							label: __( 'Product type', 'producerkit' ),
							all: __( 'All types', 'producerkit' ),
							value: productType,
							onChange( slug ) {
								setAttributes( { productType: slug } );
							},
						} ),
						el( TextControl, {
							label: __( 'Empty state message', 'producerkit' ),
							value: attributes.emptyMessage,
							placeholder: EMPTY_MESSAGE,
							onChange( val ) {
								setAttributes( { emptyMessage: val } );
							},
						} )
					),
					el(
						PanelBody,
						{
							title: __( 'Default Visibility', 'producerkit' ),
							initialOpen: true,
						},
						ALL_STATUSES.map( function ( status ) {
							return el( CheckboxControl, {
								key: status,
								label: statusLabel( status ),
								checked: shownStatuses.includes( status ),
								onChange( checked ) {
									// Kept in the order they are listed in.
									setAttributes( {
										defaultStatuses: ALL_STATUSES.filter(
											function ( s ) {
												return s === status
													? checked
													: shownStatuses.includes(
															s
													  );
											}
										),
									} );
								},
							} );
						} )
					),
					el(
						PanelBody,
						{
							title: __( 'Display Options', 'producerkit' ),
							initialOpen: false,
						},
						el( ToggleControl, {
							label: __( 'Show filter controls', 'producerkit' ),
							checked: showFilters,
							onChange( val ) {
								setAttributes( { showFilters: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show product images', 'producerkit' ),
							checked: showImages,
							onChange( val ) {
								setAttributes( { showImages: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show prices', 'producerkit' ),
							checked: showPrices,
							onChange( val ) {
								setAttributes( { showPrices: val } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Show quantity notes', 'producerkit' ),
							checked: showQuantityNotes,
							onChange( val ) {
								setAttributes( { showQuantityNotes: val } );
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
