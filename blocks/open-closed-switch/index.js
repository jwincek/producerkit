/**
 * Open/Closed Switch — editor-only control block (no-build IIFE).
 *
 * Renders a toggle switch + message input that hit the REST API
 * directly from the editor. Renders nothing on the front end.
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
	const useState = element.useState;
	const useEffect = element.useEffect;
	const useCallback = element.useCallback;
	const Fragment = element.Fragment;
	const registerBlockType = blocks.registerBlockType;
	const InspectorControls = blockEditor.InspectorControls;
	const useBlockProps = blockEditor.useBlockProps;
	const PanelBody = components.PanelBody;
	const ToggleControl = components.ToggleControl;
	const TextControl = components.TextControl;
	const Button = components.Button;
	const Spinner = components.Spinner;
	const Notice = components.Notice;

	function getRestBase() {
		return (
			( window.pkitSettings || {} ).restBase || '/wp-json/producerkit/v1'
		);
	}

	function getNonce() {
		return ( window.pkitSettings || {} ).nonce || '';
	}

	/**
	 * The body of an answer, unless it was a refusal.
	 *
	 * An error comes back as JSON too, and has no is_open in it. Read as an
	 * answer, it said the place was closed.
	 *
	 * @param {Response} r
	 * @return {Promise<Object>} What the server sent.
	 */
	function answerOf( r ) {
		if ( ! r.ok ) {
			throw new Error( r.status );
		}
		return r.json();
	}

	registerBlockType( 'producerkit/open-closed-switch', {
		edit: function EditSwitch( props ) {
			const attributes = props.attributes;
			const setAttributes = props.setAttributes;
			const subject = controls.subjectOf(
				'pkit_location',
				attributes.locationId,
				props.context
			);
			const locationId = subject.id;
			const blockProps = useBlockProps( {
				className: 'pkit-open-closed-switch',
			} );

			const _state = useState( false );
			const isOpen = _state[ 0 ];
			const setIsOpen = _state[ 1 ];

			const _msg = useState( '' );
			const message = _msg[ 0 ];
			const setMessage = _msg[ 1 ];

			const _name = useState( '' );
			const name = _name[ 0 ];
			const setName = _name[ 1 ];

			const _saving = useState( false );
			const saving = _saving[ 0 ];
			const setSaving = _saving[ 1 ];

			// What visitors are told, and so what the heading says. The switch
			// is only a wish until it is saved.
			const _saved = useState( false );
			const savedOpen = _saved[ 0 ];
			const setSavedOpen = _saved[ 1 ];

			// { status, text }, or null.
			const _notice = useState( null );
			const notice = _notice[ 0 ];
			const setNotice = _notice[ 1 ];

			const _loaded = useState( false );
			const loaded = _loaded[ 0 ];
			const setLoaded = _loaded[ 1 ];

			const _unknown = useState( false );
			const unknown = _unknown[ 0 ];
			const setUnknown = _unknown[ 1 ];

			// Load current state from REST.
			useEffect(
				function () {
					if ( ! locationId ) {
						return;
					}
					setLoaded( false );
					setUnknown( false );
					fetch(
						getRestBase() + '/locations/' + locationId + '/info'
					)
						.then( answerOf )
						.then( function ( payload ) {
							setIsOpen( !! payload.is_open );
							setSavedOpen( !! payload.is_open );
							setMessage( payload.status_message || '' );
							setName( payload.name || '' );
							setLoaded( true );
						} )
						.catch( function () {
							setUnknown( true );
							setLoaded( true );
						} );
				},
				[ locationId ]
			);

			// Save handler.
			const save = useCallback(
				function () {
					if ( ! locationId ) {
						return;
					}
					setSaving( true );
					setNotice( null );
					fetch(
						getRestBase() + '/locations/' + locationId + '/status',
						{
							method: 'PATCH',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': getNonce(),
							},
							body: JSON.stringify( {
								is_open: isOpen,
								status_message: message,
							} ),
						}
					)
						.then( answerOf )
						.then( function ( payload ) {
							const nowOpen = !! payload.is_open;
							const named =
								name || __( 'This location', 'producerkit' );
							setSaving( false );
							setSavedOpen( nowOpen );

							if ( nowOpen !== isOpen ) {
								setIsOpen( nowOpen );
								setNotice( {
									status: 'warning',
									text: nowOpen
										? __(
												'Saved, but still open: its weekly schedule decides.',
												'producerkit'
										  )
										: __(
												'Saved, but still closed: its weekly schedule or season decides.',
												'producerkit'
										  ),
								} );
								return;
							}

							setNotice( {
								status: 'success',
								text: nowOpen
									? sprintf(
											/* translators: %s: name of a location. */
											__(
												'%s is now open.',
												'producerkit'
											),
											named
									  )
									: sprintf(
											/* translators: %s: name of a location. */
											__(
												'%s is now closed.',
												'producerkit'
											),
											named
									  ),
							} );
							setTimeout( function () {
								setNotice( null );
							}, 4000 );
						} )
						.catch( function () {
							setSaving( false );
							setNotice( {
								status: 'error',
								text: __(
									'That wasn’t saved. Reload the page and try again.',
									'producerkit'
								),
							} );
						} );
				},
				[ locationId, isOpen, message, name ]
			);

			function pick( id ) {
				setAttributes( { locationId: id } );
			}

			return el(
				Fragment,
				null,
				el(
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
					)
				),
				el(
					'div',
					blockProps,
					! locationId
						? el( controls.SubjectPlaceholder, {
								postType: 'pkit_location',
								subject,
								context: props.context,
								icon: 'controls-repeat',
								label: __(
									'Open/Closed Switch',
									'producerkit'
								),
								onChange: pick,
						  } )
						: ! loaded
						? el(
								'div',
								{
									className:
										'pkit-open-closed-switch__loading',
								},
								el( Spinner ),
								' ' + __( 'Loading…', 'producerkit' )
						  )
						: unknown
						? el(
								Notice,
								{ status: 'error', isDismissible: false },
								__(
									'Couldn’t read whether this location is open. Check that it’s published, then reload the page.',
									'producerkit'
								)
						  )
						: el(
								'div',
								{ className: 'pkit-open-closed-switch__panel' },
								el(
									'div',
									{
										className:
											'pkit-open-closed-switch__header',
									},
									el( 'span', {
										className:
											'pkit-open-closed-switch__dot pkit-open-closed-switch__dot--' +
											( savedOpen ? 'open' : 'closed' ),
									} ),
									el(
										'strong',
										null,
										savedOpen
											? __( 'Open Now', 'producerkit' )
											: __( 'Closed', 'producerkit' )
									),
									// Which one, since the button below changes
									// it and nobody may have picked it.
									name
										? el(
												'span',
												{
													className:
														'pkit-open-closed-switch__name',
												},
												name
										  )
										: null
								),
								el( ToggleControl, {
									label: isOpen
										? __( 'Open', 'producerkit' )
										: __( 'Closed', 'producerkit' ),
									checked: isOpen,
									onChange( val ) {
										setIsOpen( val );
									},
								} ),
								el( TextControl, {
									label: __(
										'Status message (optional)',
										'producerkit'
									),
									value: message,
									onChange( val ) {
										setMessage( val );
									},
									placeholder: __(
										'e.g. "Back at 2 PM" or "Sold out for today"',
										'producerkit'
									),
								} ),
								el(
									'div',
									{
										className:
											'pkit-open-closed-switch__actions',
									},
									el(
										Button,
										{
											variant: 'primary',
											onClick: save,
											isBusy: saving,
											disabled: saving,
										},
										saving
											? __( 'Saving…', 'producerkit' )
											: __( 'Update', 'producerkit' )
									)
								),
								notice
									? el(
											Notice,
											{
												status: notice.status,
												isDismissible: true,
												onDismiss() {
													setNotice( null );
												},
											},
											notice.text
									  )
									: null
						  )
				)
			);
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
