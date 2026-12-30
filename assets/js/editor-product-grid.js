/**
 * Product Grid — a Query Loop set up to show the catalogue.
 *
 * Two registrations:
 *
 * 1. The editor half of the `producerkit/product` bindings source, so a bound
 *    paragraph previews the real price rather than the words "Product
 *    details". The text itself comes from the server; see
 *    modules/core/includes/product-fields.php.
 * 2. The grid, as a variation of core/query. It is core's own block, so the
 *    layout, filtering, pagination and typography controls are core's too.
 */
( function () {
	'use strict';

	const blocks = window.wp.blocks;
	const __ = window.wp.i18n.__;
	const config = ( window.pkitSettings || {} ).productFields;

	if ( ! config ) {
		return;
	}

	const POST_TYPE = 'pkit_product';

	function labelFor( field ) {
		const match = config.fields.find( function ( item ) {
			return item.field === field;
		} );
		return match ? match.label : config.sourceLabel;
	}

	blocks.registerBlockBindingsSource( {
		name: config.source,
		label: config.sourceLabel,
		usesContext: [ 'postId', 'postType' ],

		getValues( { select, context, bindings } ) {
			const values = {};
			const record =
				context.postType === POST_TYPE && context.postId
					? select( 'core' ).getEntityRecord(
							'postType',
							POST_TYPE,
							context.postId
					  )
					: null;

			Object.keys( bindings ).forEach( function ( attribute ) {
				const field = ( bindings[ attribute ].args || {} ).field;
				const shown = record && record[ config.restField ];

				// With no product to read — a template being designed, or a
				// record still loading — the field's name stands in for it.
				values[ attribute ] = shown
					? shown[ field ] || ''
					: labelFor( field );
			} );

			return values;
		},

		getFieldsList( { context } ) {
			if ( ! context || context.postType !== POST_TYPE ) {
				return [];
			}

			return config.fields.map( function ( item ) {
				return {
					label: item.label,
					type: 'string',
					args: { field: item.field },
				};
			} );
		},
	} );

	/**
	 * A paragraph that shows one of the product's fields.
	 *
	 * @param {string} field Field name.
	 * @return {Array} Inner block template.
	 */
	function boundParagraph( field ) {
		return [
			'core/paragraph',
			{
				fontSize: 'small',
				metadata: {
					// What List View calls it. Otherwise both are "Paragraph".
					name: labelFor( field ),
					bindings: {
						content: {
							source: config.source,
							args: { field },
						},
					},
				},
			},
		];
	}

	blocks.registerBlockVariation( 'core/query', {
		name: 'producerkit/product-grid',
		title: __( 'Product Grid', 'producerkit' ),
		description: __(
			'Everything in your catalog, with a photo, title, price and availability for each. Unlike the Availability Board, it includes items that have no current status.',
			'producerkit'
		),
		category: 'producerkit',
		icon: 'screenoptions',
		keywords: [
			__( 'portfolio', 'producerkit' ),
			__( 'gallery', 'producerkit' ),
			__( 'shop', 'producerkit' ),
		].concat( config.keywords ),
		scope: [ 'inserter' ],
		isActive: [ 'namespace' ],
		// The controls that make sense for a catalogue. Post type is left out
		// on purpose: changing it would leave the price and status blank.
		allowedControls: [
			'order',
			'taxQuery',
			'search',
			'postCount',
			'offset',
			'pages',
		],
		attributes: {
			namespace: 'producerkit/product-grid',
			align: 'wide',
			query: {
				perPage: 12,
				pages: 0,
				offset: 0,
				postType: POST_TYPE,
				order: 'desc',
				orderBy: 'date',
				author: '',
				search: '',
				exclude: [],
				sticky: '',
				inherit: false,
			},
		},
		innerBlocks: [
			[
				'core/post-template',
				{ layout: { type: 'grid', minimumColumnWidth: '16rem' } },
				[
					[
						'core/group',
						{ style: { spacing: { blockGap: '0.5rem' } } },
						[
							[
								'core/post-featured-image',
								{
									isLink: true,
									aspectRatio: '1',
									sizeSlug: 'large',
								},
							],
							[
								'core/post-title',
								{ isLink: true, level: 3, fontSize: 'medium' },
							],
							boundParagraph( 'price' ),
							boundParagraph( 'status' ),
						],
					],
				],
			],
			[ 'core/query-pagination' ],
			[
				'core/query-no-results',
				{},
				[
					[
						'core/paragraph',
						{
							content: __(
								'Nothing here yet. Check back soon.',
								'producerkit'
							),
						},
					],
				],
			],
		],
	} );
} )();
