/**
 * Product Editor Sidebar — custom panels for pkit_product meta.
 *
 * Panels:
 *   1. Product Details — price, unit, growing notes
 *   2. Source Links    — search and link source posts
 *   3. Trade Details   — the fields this trade's profile switches on
 *   4. Online Shop     — the WooCommerce product this is sold as
 *   5. Pre-Order Payment
 */
( function () {
	'use strict';

	const el = wp.element.createElement;
	const __ = wp.i18n.__;

	/**
	 * The wording this trade uses for a field, resolved server-side from the
	 * active producer profile. Falls back to the farm wording if the settings
	 * blob is missing.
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
	const useState = wp.element.useState;
	const registerPlugin = wp.plugins.registerPlugin;
	const PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel;
	const useEntityProp = wp.coreData.useEntityProp;
	const useSelect = wp.data.useSelect;
	const TextControl = wp.components.TextControl;
	const TextareaControl = wp.components.TextareaControl;
	const SelectControl = wp.components.SelectControl;
	const Button = wp.components.Button;
	const Notice = wp.components.Notice;
	const FormTokenField = wp.components.FormTokenField;
	const ComboboxControl = wp.components.ComboboxControl;
	const useDispatch = wp.data.useDispatch;
	const useEffect = wp.element.useEffect;
	const useRef = wp.element.useRef;
	const useDebounce = wp.compose.useDebounce;
	const decodeEntities = wp.htmlEntities.decodeEntities;

	/**
	 * Is there a shop to sell through?
	 *
	 * Both halves matter: a site can have the module switched on with
	 * WooCommerce uninstalled, and a control for a shop that isn't there would
	 * silently do nothing.
	 */
	function hasStore() {
		const settings = window.pkitSettings || {};
		const modules = settings.activeModules || [];

		return (
			!! settings.hasWooCommerce &&
			modules.indexOf( 'woocommerce' ) !== -1
		);
	}

	/** Whether WooCommerce has a way to charge a customer online. */
	function takesPayments() {
		return !! ( window.pkitSettings || {} ).takesPayments;
	}

	/**
	 * The trade fields a producer profile switches on.
	 *
	 * Which of these exist, and what they are called, depends on the profile
	 * the *current user* reads the admin in — so both come from the REST
	 * taxonomy index at runtime rather than being hardcoded here.
	 */
	const TRADE_TAXONOMIES = [
		'pkit_material',
		'pkit_finish',
		'pkit_component',
	];

	const COMMON_UNITS = [
		{ label: __( '— Select —', 'producerkit' ), value: '' },
		{ label: __( 'bunch', 'producerkit' ), value: 'bunch' },
		{ label: __( 'bag', 'producerkit' ), value: 'bag' },
		{ label: __( 'loaf', 'producerkit' ), value: 'loaf' },
		{ label: __( 'half dozen', 'producerkit' ), value: 'half dozen' },
		{ label: __( 'dozen', 'producerkit' ), value: 'dozen' },
		{ label: __( 'pint', 'producerkit' ), value: 'pint' },
		{ label: __( 'pint jar', 'producerkit' ), value: 'pint jar' },
		{ label: __( 'quart', 'producerkit' ), value: 'quart' },
		{ label: __( 'half pound', 'producerkit' ), value: 'half pound' },
		{ label: __( 'pound', 'producerkit' ), value: 'pound' },
		{ label: __( 'each', 'producerkit' ), value: 'each' },
		{ label: __( 'plant', 'producerkit' ), value: 'plant' },
		{ label: __( 'flat', 'producerkit' ), value: 'flat' },
		{ label: __( 'other (type below)', 'producerkit' ), value: '__custom' },
	];

	/* ─────────────────────────────────────────────
	 * Panel 1: Product Details
	 * ───────────────────────────────────────────── */

	function ProductDetailsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_product', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const _customUnit = useState( false );
		const showCustomUnit = _customUnit[ 0 ];
		const setShowCustomUnit = _customUnit[ 1 ];

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// Check if current unit is in the common list.
		const currentUnit = meta._pkit_unit || '';
		const unitInList = COMMON_UNITS.some( function ( u ) {
			return u.value === currentUnit;
		} );
		const isCustom = showCustomUnit || ( currentUnit && ! unitInList );

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_product' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-product-details',
				title: __( 'Product Details', 'producerkit' ),
				initialOpen: true,
				icon: 'tag',
			},

			el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Price', 'producerkit' ),
				value: meta._pkit_price || '',
				onChange( val ) {
					updateMeta( '_pkit_price', val );
				},
				placeholder: '$4',
				help:
					hasStore() && meta._pkit_shop_product_id
						? __(
								'Linked to a shop product, so visitors see the shop’s price. This one is used only if the shop has none.',
								'producerkit'
						  )
						: __(
								'Display price. Can be "$5", "Donation", "$3–5", etc.',
								'producerkit'
						  ),
			} ),

			el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Unit of Sale', 'producerkit' ),
				value: isCustom ? '__custom' : currentUnit,
				options: COMMON_UNITS,
				onChange( val ) {
					if ( val === '__custom' ) {
						setShowCustomUnit( true );
					} else {
						setShowCustomUnit( false );
						updateMeta( '_pkit_unit', val );
					}
				},
				help: __( 'How this product is sold.', 'producerkit' ),
			} ),

			isCustom
				? el( TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Custom Unit', 'producerkit' ),
						value: currentUnit,
						onChange( val ) {
							updateMeta( '_pkit_unit', val );
						},
						placeholder: __( 'e.g. 4 oz bag', 'producerkit' ),
				  } )
				: null,

			el( TextareaControl, {
				__nextHasNoMarginBottom: true,
				label: fieldText(
					'_pkit_production_notes',
					'label',
					__( 'Growing / Baking Notes', 'producerkit' )
				),
				value: meta._pkit_production_notes || '',
				onChange( val ) {
					updateMeta( '_pkit_production_notes', val );
				},
				placeholder: __(
					'Heirloom variety, cold-hardy. No-till grown.',
					'producerkit'
				),
				help: __(
					'Shown on the product card and single product page.',
					'producerkit'
				),
				rows: 3,
			} )
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 2: Source Links
	 * ───────────────────────────────────────────── */

	function ProductSourcesPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_product', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const sourceIds = meta._pkit_source_ids || [];

		// Fetch all sources.
		const allSources = useSelect( function ( select ) {
			return (
				select( 'core' ).getEntityRecords( 'postType', 'pkit_source', {
					per_page: 50,
					status: 'publish',
					_fields: 'id,title',
				} ) || []
			);
		}, [] );

		// Fetch linked source details.
		const linkedSources = useSelect(
			function ( select ) {
				if ( ! sourceIds.length ) {
					return [];
				}
				return sourceIds
					.map( function ( id ) {
						return select( 'core' ).getEntityRecord(
							'postType',
							'pkit_source',
							id
						);
					} )
					.filter( Boolean );
			},
			[ sourceIds.join( ',' ) ]
		);

		function addSource( id ) {
			if ( sourceIds.indexOf( id ) === -1 ) {
				const updated = {};
				updated._pkit_source_ids = sourceIds.concat( [ id ] );
				setMeta( Object.assign( {}, meta, updated ) );
			}
		}

		function removeSource( id ) {
			const updated = {};
			updated._pkit_source_ids = sourceIds.filter( function ( s ) {
				return s !== id;
			} );
			setMeta( Object.assign( {}, meta, updated ) );
		}

		// Sources not already linked.
		const availableSources = allSources.filter( function ( s ) {
			return sourceIds.indexOf( s.id ) === -1;
		} );

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_product' ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-product-sources',
				title: __( 'Sources', 'producerkit' ),
				initialOpen: false,
				icon: 'admin-site-alt3',
			},

			el(
				'p',
				{ className: 'components-base-control__help' },
				__(
					'Link this product to grain origins or partner farms.',
					'producerkit'
				)
			),

			// Linked sources.
			linkedSources.length > 0
				? el(
						'div',
						null,
						linkedSources.map( function ( source ) {
							return el(
								'div',
								{
									key: source.id,
									className: 'pkit-panel__item',
								},
								el(
									'span',
									null,
									source.title?.rendered ||
										__( '(untitled)', 'producerkit' )
								),
								el( Button, {
									size: 'compact',
									isDestructive: true,
									icon: 'no-alt',
									label: __( 'Remove', 'producerkit' ),
									onClick() {
										removeSource( source.id );
									},
								} )
							);
						} )
				  )
				: null,

			// Add source dropdown.
			availableSources.length > 0
				? el( SelectControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Add a source', 'producerkit' ),
						hideLabelFromVision: true,
						value: '',
						options: [
							{
								label: __( '— Add a source —', 'producerkit' ),
								value: '',
							},
						].concat(
							availableSources.map( function ( s ) {
								return {
									label:
										s.title?.rendered ||
										__( '(untitled)', 'producerkit' ),
									value: s.id,
								};
							} )
						),
						onChange( val ) {
							if ( val ) {
								addSource( parseInt( val, 10 ) );
							}
						},
				  } )
				: sourceIds.length === 0
				? el(
						'p',
						{ className: 'components-base-control__help' },
						__(
							'No sources created yet. Add them under Sources in the sidebar.',
							'producerkit'
						)
				  )
				: null
		);
	}

	/* ─────────────────────────────────────────────
	 * Trade fields
	 * ───────────────────────────────────────────── */

	/**
	 * One panel for whichever trade fields this site's profiles switched on.
	 *
	 * These worked before through WordPress's own taxonomy panels, so a maker
	 * filled in price and unit in the plugin's panel and Clay Body somewhere
	 * else entirely. This gathers them, and removes the default panels so the
	 * same field is not offered twice in two different places.
	 */
	function ProductTradeFieldsPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		// Only the taxonomies that are actually registered right now, with the
		// labels this viewer's profile gives them.
		const taxonomies = useSelect( function ( select ) {
			const all = select( 'core' ).getTaxonomies( { per_page: -1 } );
			if ( ! all ) {
				return null;
			}

			return all.filter( function ( tax ) {
				return TRADE_TAXONOMIES.indexOf( tax.slug ) !== -1;
			} );
		}, [] );

		const removeEditorPanel =
			useDispatch( 'core/editor' ).removeEditorPanel;

		useEffect(
			function () {
				if ( ! removeEditorPanel ) {
					return;
				}

				TRADE_TAXONOMIES.forEach( function ( slug ) {
					removeEditorPanel( 'taxonomy-panel-' + slug );
				} );
			},
			[ removeEditorPanel ]
		);

		if (
			postType !== 'pkit_product' ||
			! taxonomies ||
			! taxonomies.length
		) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{
				name: 'pkit-product-trade-fields',
				title: __( 'Trade Details', 'producerkit' ),
				className: 'pkit-panel pkit-product-trade-fields',
			},
			taxonomies.map( function ( tax ) {
				return el( TradeField, { key: tax.slug, taxonomy: tax } );
			} )
		);
	}

	/**
	 * One taxonomy, as a token field.
	 *
	 * Tokens rather than a select: these are open vocabularies a maker adds to
	 * — a new glaze, a new wood — and the profile only seeds a starting set.
	 * @param props
	 */
	function TradeField( props ) {
		const taxonomy = props.taxonomy;
		const restBase = taxonomy.rest_base || taxonomy.slug;

		const terms = useSelect(
			function ( select ) {
				return select( 'core' ).getEntityRecords(
					'taxonomy',
					taxonomy.slug,
					{
						per_page: -1,
						_fields: 'id,name',
					}
				);
			},
			[ taxonomy.slug ]
		);

		const [ assigned, setAssigned ] = useEntityProp(
			'postType',
			'pkit_product',
			restBase
		);

		const byName = {};
		( terms || [] ).forEach( function ( term ) {
			byName[ term.name ] = term.id;
		} );

		const idToName = {};
		( terms || [] ).forEach( function ( term ) {
			idToName[ term.id ] = term.name;
		} );

		const values = ( assigned || [] )
			.map( function ( id ) {
				return idToName[ id ];
			} )
			.filter( Boolean );

		return el( FormTokenField, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			label: taxonomy.name,
			value: values,
			suggestions: Object.keys( byName ),
			onChange( next ) {
				// Only names that already resolve to a term. Creating terms
				// from here would need a separate request and a capability
				// check; the profile seeds the vocabulary and the taxonomy
				// screen adds to it.
				const ids = next
					.map( function ( name ) {
						return byName[ name ];
					} )
					.filter( Boolean );

				setAssigned( ids );
			},
			__experimentalExpandOnFocus: true,
		} );
	}

	/* ─────────────────────────────────────────────
	 * Panel 4: Online Shop
	 *
	 * Which WooCommerce product this is sold as. Sizes, prices, stock and
	 * shipping are all kept over there, so choosing it is the whole panel.
	 * ───────────────────────────────────────────── */

	// Published products only, and in the `view` context: `edit` is refused to
	// anyone who can write products here but not manage the shop, and a
	// refused list looks exactly like an empty one.
	const SHOP_QUERY = { context: 'view', _fields: 'id,title,status' };

	/**
	 * Shop products as options, narrowed as somebody types.
	 *
	 * @param {boolean} active Whether to ask at all.
	 * @return {Object} The options, and what to call as the search changes.
	 */
	function useShopOptions( active ) {
		const _search = useState( '' );
		const search = _search[ 0 ];
		const setSearch = useDebounce( _search[ 1 ], 250 );

		const found = useSelect(
			function ( select ) {
				if ( ! active ) {
					return null;
				}

				const query = Object.assign(
					{ per_page: 20, orderby: 'title', order: 'asc' },
					SHOP_QUERY
				);

				if ( search ) {
					query.search = search;
				}

				return select( 'core' ).getEntityRecords(
					'postType',
					'product',
					query
				);
			},
			[ active, search ]
		);

		return { options: ( found || [] ).map( toShopOption ), setSearch };
	}

	function toShopOption( product ) {
		return {
			value: String( product.id ),
			label:
				decodeEntities( product.title?.rendered || '' ) ||
				__( '(untitled)', 'producerkit' ),
		};
	}

	/**
	 * The options, with the chosen one among them.
	 *
	 * It may not be one of the twenty found, and a value with no option of its
	 * own shows as an empty box.
	 *
	 * @param {Array}       options
	 * @param {Object|null} chosen
	 */
	function withChosen( options, chosen ) {
		const isListed =
			! chosen ||
			options.some( function ( option ) {
				return option.value === chosen.value;
			} );

		return isListed ? options : [ chosen ].concat( options );
	}

	/**
	 * Draft the shop product from what is already here.
	 *
	 * @param {Object}   props
	 * @param {Function} props.onCreated Called with what to tell the owner.
	 */
	function CreateShopProduct( props ) {
		const suggested = ( window.pkitSettings.newShopProduct || {} ).from;
		const first = suggested
			? { value: String( suggested.id ), label: suggested.name }
			: null;

		const shop = useShopOptions( true );
		const _from = useState( first ? first.value : null );
		const from = _from[ 0 ];
		const _busy = useState( false );
		const _problem = useState( '' );
		const saveEntityRecord = useDispatch( 'core' ).saveEntityRecord;

		const post = useSelect( function ( select ) {
			const editor = select( 'core/editor' );

			return {
				id: editor.getCurrentPostId(),
				// The server reads what was last saved.
				isSaved:
					! editor.isEditedPostNew() && ! editor.isEditedPostDirty(),
			};
		}, [] );

		function create() {
			_busy[ 1 ]( true );
			_problem[ 1 ]( '' );

			wp.apiFetch( {
				path: '/producerkit/v1/products/' + post.id + '/shop-product',
				method: 'POST',
				data: { copy_from: parseInt( from, 10 ) || 0 },
			} )
				.then( function ( made ) {
					// Linked on the server already. This is how the editor finds
					// out, without being left with a change to save.
					return saveEntityRecord( 'postType', 'pkit_product', {
						id: post.id,
						meta: { _pkit_shop_product_id: made.id },
					} ).then( function () {
						props.onCreated( made.message );
					} );
				} )
				.catch( function ( error ) {
					_busy[ 1 ]( false );
					_problem[ 1 ](
						( error && error.message ) ||
							__(
								'Something went wrong. Try again.',
								'producerkit'
							)
					);
				} );
		}

		return el(
			'div',
			{ className: 'pkit-shop-create pkit-panel__stack' },
			el( 'hr' ),
			el(
				'p',
				null,
				__(
					'Not in the shop yet? Create it from this name, picture and text.',
					'producerkit'
				)
			),
			el( ComboboxControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Copy sizes and prices from', 'producerkit' ),
				value: from,
				options: withChosen( shop.options, first ),
				onFilterValueChange: shop.setSearch,
				onChange: _from[ 1 ],
				help: __(
					'A shop product you have already set up. Leave it empty to start with one price.',
					'producerkit'
				),
			} ),
			_problem[ 0 ]
				? el(
						'div',
						null,
						el(
							Notice,
							{ status: 'error', isDismissible: false },
							_problem[ 0 ]
						)
				  )
				: null,
			el(
				Button,
				{
					variant: 'secondary',
					onClick: create,
					isBusy: _busy[ 0 ],
					disabled: _busy[ 0 ] || ! post.isSaved,
					accessibleWhenDisabled: true,
					__next40pxDefaultSize: true,
				},
				__( 'Create shop product', 'producerkit' )
			),
			post.isSaved
				? null
				: el(
						'p',
						{ className: 'pkit-shop-create__save-first' },
						__(
							'Save your changes first, so the shop gets the latest name and picture.',
							'producerkit'
						)
				  )
		);
	}

	function ProductShopPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_product', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		const active = postType === 'pkit_product' && hasStore();
		const linkedId = meta._pkit_shop_product_id || 0;
		const shop = useShopOptions( active );

		// What was said when the product was created here, for as long as it
		// is the one that is linked.
		const _created = useState( '' );
		const editLink = useRef();

		useEffect(
			function () {
				// The button that was pressed is gone.
				if ( _created[ 0 ] && editLink.current ) {
					editLink.current.focus();
				}
			},
			[ _created[ 0 ] ]
		);

		const linked = useSelect(
			function ( select ) {
				return active && linkedId
					? select( 'core' ).getEntityRecord(
							'postType',
							'product',
							linkedId,
							SHOP_QUERY
					  )
					: null;
			},
			[ active, linkedId ]
		);

		const looked = useSelect(
			function ( select ) {
				return select( 'core' ).hasFinishedResolution(
					'getEntityRecord',
					[ 'postType', 'product', linkedId, SHOP_QUERY ]
				);
			},
			[ linkedId ]
		);

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_product' || ! active ) {
			return null;
		}

		const isLive = linked && linked.status === 'publish';
		// Deleted, or in the trash, where it can't be edited either.
		const isGone =
			linkedId && looked && ( ! linked || linked.status === 'trash' );
		const mayCreate = ( window.pkitSettings.newShopProduct || {} ).allowed;

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-product-shop',
				title: __( 'Online Shop', 'producerkit' ),
				initialOpen: true,
				icon: 'cart',
			},
			el( ComboboxControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Sold as', 'producerkit' ),
				value: linkedId ? String( linkedId ) : null,
				options: withChosen(
					shop.options,
					linked ? toShopOption( linked ) : null
				),
				onFilterValueChange: shop.setSearch,
				onChange( value ) {
					_created[ 1 ]( '' );
					setMeta(
						Object.assign( {}, meta, {
							_pkit_shop_product_id: parseInt( value, 10 ) || 0,
						} )
					);
				},
				help: __(
					'Choose a published WooCommerce product to show its price here, with a button to buy it.',
					'producerkit'
				),
			} ),
			linkedId && _created[ 0 ]
				? el(
						'div',
						null,
						el(
							Notice,
							{ status: 'success', isDismissible: false },
							_created[ 0 ]
						)
				  )
				: null,
			linkedId && looked && ! isLive && ! _created[ 0 ]
				? el(
						'p',
						{ className: 'pkit-shop-link__problem' },
						__(
							'That shop product isn’t published, so visitors don’t see its price or a button.',
							'producerkit'
						)
				  )
				: null,
			linkedId && ! isGone
				? el(
						Button,
						{
							variant: 'link',
							ref: editLink,
							href: 'post.php?post=' + linkedId + '&action=edit',
							target: '_blank',
						},
						__( 'Edit sizes, prices and stock', 'producerkit' )
				  )
				: null,
			mayCreate && ( ! linkedId || isGone )
				? el( CreateShopProduct, { onCreated: _created[ 1 ] } )
				: null
		);
	}

	/* ─────────────────────────────────────────────
	 * Panel 5: Pre-Order Payment
	 *
	 * Only rendered when the WooCommerce module is active. Without a store
	 * there is nothing to collect a deposit with, and a control that silently
	 * does nothing is worse than an absent one.
	 * ───────────────────────────────────────────── */

	function ProductPaymentPanel() {
		const postType = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );

		const _meta = useEntityProp( 'postType', 'pkit_product', 'meta' );
		const meta = _meta[ 0 ] || {};
		const setMeta = _meta[ 1 ];

		// After every hook, never before one: a hook that runs only
		// sometimes is a hook React cannot account for.
		if ( postType !== 'pkit_product' || ! hasStore() ) {
			return null;
		}

		function updateMeta( key, value ) {
			const updated = {};
			updated[ key ] = value;
			setMeta( Object.assign( {}, meta, updated ) );
		}

		const mode = meta._pkit_payment_mode || 'none';
		const kind = meta._pkit_deposit_kind || 'fixed';

		const children = [
			el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				key: 'mode',
				label: __( 'When a customer pre-orders this', 'producerkit' ),
				value: mode,
				options: [
					{
						label: __(
							'Reserve only — pay at pickup',
							'producerkit'
						),
						value: 'none',
					},
					{
						label: __( 'Take a deposit now', 'producerkit' ),
						value: 'deposit',
					},
					{
						label: __( 'Take the full amount now', 'producerkit' ),
						value: 'full',
					},
				],
				onChange( value ) {
					updateMeta( '_pkit_payment_mode', value );
				},
				help:
					mode === 'none'
						? __(
								'No money changes hands online. This is the default.',
								'producerkit'
						  )
						: __(
								'The customer goes on to WooCommerce’s payment page when they order, and gets the link by email. It needs one clear price, like “$40”. With “market price” or “2 for $5” they are not asked to pay, and you arrange it with them.',
								'producerkit'
						  ),
			} ),
		];

		if ( mode !== 'none' && ! takesPayments() ) {
			children.push(
				el(
					Notice,
					{
						key: 'no-gateway',
						status: 'warning',
						isDismissible: false,
						actions: [
							{
								label: __( 'Payment settings', 'producerkit' ),
								url: 'admin.php?page=wc-settings&tab=checkout',
							},
						],
					},
					__(
						'WooCommerce has no online payment method switched on, so nobody will be asked to pay for this yet. Cash on delivery does not count.',
						'producerkit'
					)
				)
			);
		}

		if ( mode === 'deposit' ) {
			children.push(
				el( SelectControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					key: 'kind',
					label: __( 'Deposit is', 'producerkit' ),
					value: kind,
					options: [
						{
							label: __(
								'A fixed amount per item',
								'producerkit'
							),
							value: 'fixed',
						},
						{
							label: __(
								'A percentage of the line',
								'producerkit'
							),
							value: 'percent',
						},
					],
					onChange( value ) {
						updateMeta( '_pkit_deposit_kind', value );
					},
				} )
			);

			children.push(
				el( TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					key: 'value',
					label:
						kind === 'percent'
							? __( 'Percent to take now', 'producerkit' )
							: __( 'Amount per item', 'producerkit' ),
					type: 'number',
					min: 0,
					step: kind === 'percent' ? 1 : 0.01,
					value: meta._pkit_deposit_value || 0,
					onChange( value ) {
						updateMeta(
							'_pkit_deposit_value',
							parseFloat( value ) || 0
						);
					},
					help:
						kind === 'percent'
							? __(
									'A deposit above 100% is charged as the full amount.',
									'producerkit'
							  )
							: __(
									'Multiplied by quantity — $50 on two items takes $100. A deposit above the item price is charged as the full amount.',
									'producerkit'
							  ),
				} )
			);
		}

		return el(
			PluginDocumentSettingPanel,
			{
				className: 'pkit-panel',
				name: 'pkit-product-payment',
				title: __( 'Pre-Order Payment', 'producerkit' ),
				initialOpen: false,
				icon: 'money-alt',
			},
			children
		);
	}

	/* ─────────────────────────────────────────────
	 * Register
	 * ───────────────────────────────────────────── */

	registerPlugin( 'pkit-product-details', {
		render: ProductDetailsPanel,
		icon: 'tag',
	} );

	registerPlugin( 'pkit-product-sources', {
		render: ProductSourcesPanel,
		icon: 'admin-site-alt3',
	} );

	registerPlugin( 'pkit-product-trade-fields', {
		render: ProductTradeFieldsPanel,
		icon: 'admin-appearance',
	} );

	registerPlugin( 'pkit-product-shop', {
		render: ProductShopPanel,
		icon: 'cart',
	} );

	registerPlugin( 'pkit-product-payment', {
		render: ProductPaymentPanel,
		icon: 'money-alt',
	} );

	// Here rather than on the button that started the draft, because this is
	// where it is published from, perhaps weeks later.
	if ( ( window.pkitSettings || {} ).askFirst ) {
		wp.data
			.dispatch( 'core/notices' )
			.createWarningNotice(
				__(
					'You made this for a customer. Ask them before you publish it.',
					'producerkit'
				),
				{ id: 'pkit-ask-first' }
			);
	}
} )();
