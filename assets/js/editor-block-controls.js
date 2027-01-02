/**
 * Controls the block editor scripts share (no-build IIFE).
 *
 * Eight blocks show one product, event or location, and each works out which
 * the same way: the one picked in the sidebar, else the one the block is
 * standing on, else the main location. This is the editor's half of
 * modules/core/includes/block-subject.php, and the two have to agree or the
 * preview shows something visitors won't see.
 *
 * Blocks reach it as window.pkitBlockControls. bin/make-block-assets.php turns
 * that into a dependency on the `pkit-block-controls` handle.
 * @param components
 * @param data
 * @param element
 * @param htmlEntities
 * @param i18n
 */
( function ( components, data, element, htmlEntities, i18n ) {
	'use strict';

	const el = element.createElement;
	const __ = i18n.__;
	const sprintf = i18n.sprintf;
	const decode = htmlEntities.decodeEntities;
	const useSelect = data.useSelect;
	const ComboboxControl = components.ComboboxControl;
	const Placeholder = components.Placeholder;
	const SelectControl = components.SelectControl;

	const WORDS = {
		pkit_product: {
			pick: __( 'Product', 'producerkit' ),
			current: __( 'This product', 'producerkit' ),
			help: __(
				'“This product” follows the page: use it in a product template or a Query Loop. Pick a product to always show that one.',
				'producerkit'
			),
			empty: __(
				'Pick a product to show here. In a product template or a Query Loop there is no need: the block shows each product in turn.',
				'producerkit'
			),
			template: __(
				'Shows the product whose page this is.',
				'producerkit'
			),
			unpublished: __(
				'Shows this product once it is published.',
				'producerkit'
			),
		},
		pkit_event: {
			pick: __( 'Event', 'producerkit' ),
			current: __( 'This event', 'producerkit' ),
			help: __(
				'“This event” follows the page: use it in an event template or a Query Loop. Pick an event to always show that one.',
				'producerkit'
			),
			empty: __(
				'Pick an event to show here. In an event template or a Query Loop there is no need: the block shows each event in turn.',
				'producerkit'
			),
			template: __(
				'Shows the event whose page this is.',
				'producerkit'
			),
			unpublished: __(
				'Shows this event once it is published and has a date.',
				'producerkit'
			),
		},
		pkit_location: {
			pick: __( 'Location', 'producerkit' ),
			current: __( 'This location', 'producerkit' ),
			help: __(
				'Pick a location to always show that one. Otherwise the block shows your main location, or on a location’s own page, that location.',
				'producerkit'
			),
			empty: __(
				'Publish a location and it will show here.',
				'producerkit'
			),
			template: __(
				'Shows the location whose page this is.',
				'producerkit'
			),
			unpublished: __(
				'Shows this location once it is published.',
				'producerkit'
			),
		},
	};

	/** The producer's own place, worked out on the server. */
	function mainLocation() {
		return (
			( window.pkitSettings || {} ).mainLocation || { id: 0, name: '' }
		);
	}

	/**
	 * What a block is showing, and why.
	 *
	 * @param {string} postType What the block shows.
	 * @param {number} chosen   The ID saved in the block, 0 for none.
	 * @param {Object} context  The block's context prop.
	 * @return {{id: number, from: string}} `from` is chosen, page, template,
	 *                                      main, or '' when there is nothing.
	 */
	function subjectOf( postType, chosen, context ) {
		if ( chosen ) {
			return { id: Number( chosen ), from: 'chosen' };
		}

		if ( context && context.postType === postType ) {
			const id = Number( context.postId ) || 0;
			// Editing a template, there is no one item to show yet.
			return { id, from: id ? 'page' : 'template' };
		}

		if ( postType === 'pkit_location' && mainLocation().id ) {
			return { id: Number( mainLocation().id ), from: 'main' };
		}

		return { id: 0, from: '' };
	}

	/**
	 * What to say when a preview could not be loaded.
	 *
	 * The likeliest reason, on an item's own page, is that it is a draft.
	 *
	 * @param {string} postType What the block shows.
	 * @param {Object} subject  From subjectOf().
	 * @param {string} fallback What to say otherwise.
	 * @return {string} The message.
	 */
	function whyMissing( postType, subject, fallback ) {
		return subject.from === 'page'
			? WORDS[ postType ].unpublished
			: fallback;
	}

	/**
	 * What leaving it unpicked means, in this place.
	 *
	 * @param {string} postType What the block shows.
	 * @param {Object} context  The block's context prop.
	 * @return {string} The label.
	 */
	function unpickedLabel( postType, context ) {
		const onItsPage = context && context.postType === postType;

		if ( postType !== 'pkit_location' || onItsPage ) {
			return WORDS[ postType ].current;
		}

		return mainLocation().name
			? sprintf(
					/* translators: %s: the name of a location. */
					__( 'Main location (%s)', 'producerkit' ),
					decode( mainLocation().name )
			  )
			: __( 'Main location', 'producerkit' );
	}

	/**
	 * Pick one item, or leave the block to follow the page.
	 *
	 * @param {Object}   props
	 * @param {string}   props.postType What to choose from.
	 * @param {number}   props.value    The ID saved in the block, 0 for none.
	 * @param {Object}   props.context  The block's context prop.
	 * @param {Function} props.onChange Called with an ID, 0 for none.
	 * @param {string}   props.unpicked What 0 is called, when it means
	 *                                  something other than following the page.
	 * @param {string}   props.label
	 * @param {string}   props.help
	 */
	function SubjectControl( props ) {
		const postType = props.postType;
		const value = Number( props.value ) || 0;

		// All of them. A hundred is a year's work for some people, and the
		// ones past it could not be picked.
		const records = useSelect(
			function ( select ) {
				return select( 'core' ).getEntityRecords(
					'postType',
					postType,
					{
						per_page: -1,
						status: 'publish',
						orderby: 'title',
						order: 'asc',
						_fields: 'id,title',
					}
				);
			},
			[ postType ]
		);

		const options = ( records || [] ).map( function ( record ) {
			return {
				value: record.id,
				label:
					decode( record.title?.rendered || '' ) ||
					__( '(untitled)', 'producerkit' ),
			};
		} );

		// Without this the box looks empty, as if nothing had been picked.
		if (
			records &&
			value &&
			! options.some( ( option ) => option.value === value )
		) {
			options.unshift( {
				value,
				label: __( '(no longer published)', 'producerkit' ),
			} );
		}

		options.unshift( {
			value: 0,
			label: props.unpicked || unpickedLabel( postType, props.context ),
		} );

		return el( ComboboxControl, {
			label: props.label || WORDS[ postType ].pick,
			help: props.help || WORDS[ postType ].help,
			value,
			options,
			allowReset: value > 0,
			onChange( picked ) {
				props.onChange( Number( picked ) || 0 );
			},
		} );
	}

	/**
	 * What stands in for the block when there is nothing to show.
	 *
	 * @param {Object}   props
	 * @param {string}   props.postType What the block shows.
	 * @param {Object}   props.subject  From subjectOf().
	 * @param {Object}   props.context  The block's context prop.
	 * @param {string}   props.icon
	 * @param {string}   props.label    The block's name.
	 * @param {Function} props.onChange Called with an ID.
	 */
	function SubjectPlaceholder( props ) {
		const words = WORDS[ props.postType ];
		const inTemplate = props.subject.from === 'template';

		return el(
			Placeholder,
			{
				icon: props.icon,
				label: props.label,
				instructions: inTemplate ? words.template : words.empty,
			},
			// No locations is the only way to have no main one, so there would
			// be nothing in the list.
			inTemplate || props.postType === 'pkit_location'
				? null
				: el( SubjectControl, {
						postType: props.postType,
						value: 0,
						context: props.context,
						onChange: props.onChange,
						// The placeholder has just said what leaving it means.
						help: ' ',
				  } )
		);
	}

	/**
	 * Limit a list to one term of a taxonomy, saved as its slug.
	 *
	 * @param {Object}   props
	 * @param {string}   props.taxonomy
	 * @param {string}   props.value    The slug, '' for all.
	 * @param {string}   props.label
	 * @param {string}   props.all      What '' is called.
	 * @param {string}   props.help
	 * @param {Function} props.onChange Called with a slug.
	 */
	function TermControl( props ) {
		const taxonomy = props.taxonomy;
		const terms = useSelect(
			function ( select ) {
				return select( 'core' ).getEntityRecords(
					'taxonomy',
					taxonomy,
					{ per_page: -1, _fields: 'id,name,slug' }
				);
			},
			[ taxonomy ]
		);

		const options = ( terms || [] ).map( function ( term ) {
			return { value: term.slug, label: decode( term.name ) };
		} );

		// Say so, rather than let the select fall back to "all" while the page
		// shows nothing.
		if (
			props.value &&
			! options.some( ( option ) => option.value === props.value )
		) {
			options.unshift( {
				value: props.value,
				label: terms
					? sprintf(
							/* translators: %s: the slug of a deleted type, e.g. "exhibition". */
							__( '%s (no longer exists)', 'producerkit' ),
							props.value
					  )
					: props.value,
			} );
		}

		return el( SelectControl, {
			label: props.label,
			help: props.help,
			value: props.value,
			options: [ { value: '', label: props.all } ].concat( options ),
			onChange: props.onChange,
		} );
	}

	// A small picture beside an address or a cost, as the page has it.
	const icon = ( emoji ) =>
		el( 'span', { className: 'pkit-icon', 'aria-hidden': 'true' }, emoji );

	/**
	 * One event, as the Event Card and the Event List show it. The page's half
	 * is render_event_card() in modules/event-manager/includes/render-helpers.php.
	 *
	 * @param {Object}  event         From the REST API.
	 * @param {Object}  show          What the block is set to show.
	 * @param {boolean} show.image
	 * @param {boolean} show.location
	 * @param {boolean} show.rsvp
	 * @return {Object} An element.
	 */
	function eventPreview( event, show ) {
		const rsvp = event.rsvp;

		return el(
			'article',
			{
				key: event.id,
				className:
					'pkit-event-card' +
					( event.cancelled ? ' pkit-event-card--cancelled' : '' ),
			},
			// Image.
			show.image && event.thumbnail_url
				? el(
						'div',
						{ className: 'pkit-event-card__image' },
						el( 'img', {
							src: event.thumbnail_url,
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
					event.event_types && event.event_types[ 0 ]
						? el(
								'span',
								{
									className: 'pkit-event-card__type-badge',
								},
								event.event_types[ 0 ]
						  )
						: null,
					event.cancelled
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
					el( 'span', null, event.title )
				),

				// Date & time.
				event.when.date
					? el(
							'p',
							{
								className: 'pkit-event-card__datetime',
							},
							el(
								'span',
								{
									className: 'pkit-event-card__date',
								},
								event.when.date
							),
							event.when.time
								? el(
										'span',
										{
											className: 'pkit-event-card__time',
										},
										event.when.time
								  )
								: null
					  )
					: null,

				// Location.
				show.location && event.location
					? el(
							'p',
							{
								className: 'pkit-event-card__location',
							},
							icon( '\uD83D\uDCCD' ),
							' ',
							event.location.title,
							event.location.address
								? el(
										'span',
										{
											className:
												'pkit-event-card__address',
										},
										' \u2014 ' + event.location.address
								  )
								: null
					  )
					: null,

				// Excerpt.
				event.excerpt
					? el(
							'p',
							{
								className: 'pkit-event-card__excerpt',
							},
							event.excerpt
					  )
					: null,

				// Details.
				event.cost_note || event.what_to_bring
					? el(
							'div',
							{
								className: 'pkit-event-card__details',
							},
							event.cost_note
								? el(
										'span',
										{
											className: 'pkit-event-card__cost',
										},
										icon( '\uD83D\uDCB8' ),
										' ',
										event.cost_note
								  )
								: null,
							event.what_to_bring
								? el(
										'span',
										{
											className: 'pkit-event-card__bring',
										},
										icon( '\uD83E\uDDFA' ),
										' ',
										event.what_to_bring
								  )
								: null
					  )
					: null,

				// A link with nowhere to go, or a click would leave the editor.
				event.donation_link && ! event.cancelled
					? el(
							'a',
							{ className: 'pkit-event-card__donate-link' },
							__( 'Donate / Pay', 'producerkit' )
					  )
					: null,

				// RSVP form, which can't be used here.
				show.rsvp && rsvp && rsvp.enabled && ! event.cancelled
					? rsvpPreview( rsvp )
					: null
			)
		);
	}

	/**
	 * What an event's RSVP area will look like. The words come from the
	 * server, so they are the ones visitors see.
	 *
	 * @param {Object} rsvp An event's rsvp, from the REST API.
	 * @return {Object} An element. Nothing in it can be used.
	 */
	function rsvpPreview( rsvp ) {
		const base = 'pkit-event-card__rsvp';
		const field = ( label, type, input, more ) =>
			el(
				'div',
				{ className: `${ base }-field ${ more || '' }` },
				el( 'label', null, label ),
				el( 'input', {
					type,
					className: `${ base }-${ input }`,
					defaultValue: type === 'number' ? 1 : undefined,
					disabled: true,
				} )
			);

		let body;
		if ( rsvp.is_full ) {
			body = el(
				'p',
				{ className: `${ base }-full` },
				__( 'This event is full!', 'producerkit' )
			);
		} else if ( rsvp.closed ) {
			body = el(
				'p',
				{ className: `${ base }-closed` },
				__( 'RSVPs are closed.', 'producerkit' )
			);
		} else {
			body = el(
				'div',
				{ className: `${ base }-form` },
				field( __( 'Your name', 'producerkit' ), 'text', 'input' ),
				field(
					rsvp.needs_email
						? __( 'Email', 'producerkit' )
						: __( 'Email (optional)', 'producerkit' ),
					'email',
					'input'
				),
				field(
					__( 'How many', 'producerkit' ),
					'number',
					'size',
					`${ base }-field--size`
				),
				el(
					'button',
					{
						type: 'button',
						className: `${ base }-btn wp-element-button`,
						disabled: true,
					},
					rsvp.button
				),
				rsvp.confirms
					? el(
							'p',
							{ className: `${ base }-why` },
							rsvp.needs_email
								? __(
										'We’ll send a confirmation and a link to cancel.',
										'producerkit'
								  )
								: __(
										'Leave your email for a confirmation and a link to cancel.',
										'producerkit'
								  )
					  )
					: null
			);
		}

		return el(
			'div',
			{ className: base },
			el( 'div', { className: `${ base }-summary` }, rsvp.text ),
			body
		);
	}

	window.pkitBlockControls = {
		eventPreview,
		icon,
		subjectOf,
		whyMissing,
		SubjectControl,
		SubjectPlaceholder,
		TermControl,
	};
} )(
	window.wp.components,
	window.wp.data,
	window.wp.element,
	window.wp.htmlEntities,
	window.wp.i18n
);
