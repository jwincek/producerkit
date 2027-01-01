<?php
/**
 * Admin Bar quick-toggle for stand status.
 *
 * Supports multiple stands. Each stand gets its own toggle action
 * and inline message input. Updates apply via REST without page
 * reload — the admin bar DOM updates in place.
 */

declare(strict_types=1);

namespace ProducerKit\StandStatus\AdminBar;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_bar_menu', __NAMESPACE__ . '\\add_stand_nodes', 100 );
add_action( 'wp_head', __NAMESPACE__ . '\\inline_styles' );
add_action( 'admin_head', __NAMESPACE__ . '\\inline_styles' );
add_action( 'wp_footer', __NAMESPACE__ . '\\inline_script' );
add_action( 'admin_footer', __NAMESPACE__ . '\\inline_script' );

/**
 * Get all published stand-type locations.
 *
 * @return \WP_Post[]
 */
function get_all_stands(): array {
	return get_posts(
		[
			'post_type'   => 'pkit_location',
			'post_status' => 'publish',
			'numberposts' => 20,
			'meta_query'  => [
				[
					'key'   => '_pkit_location_type',
					'value' => 'stand',
				],
			],
			'orderby'     => 'title',
			'order'       => 'ASC',
		]
	);
}

/**
 * What the top bar says about each stand.
 *
 * @return array<array{post: \WP_Post, is_open: bool, message: string}>
 */
function get_stand_data(): array {
	return array_map(
		static fn ( \WP_Post $stand ): array => [
			'post'    => $stand,
			'is_open' => \ProducerKit\Core\Locations\is_open( $stand->ID ),
			'message' => (string) get_post_meta( $stand->ID, '_pkit_status_message', true ),
		],
		get_all_stands()
	);
}

function add_stand_nodes( \WP_Admin_Bar $bar ): void {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$stand_data = get_stand_data();
	if ( empty( $stand_data ) ) {
		return;
	}

	$total      = count( $stand_data );
	$single     = $total === 1;
	$open_count = count( array_filter( $stand_data, fn ( $d ) => $d['is_open'] ) );

	// Top-level node.
	if ( $single ) {
		$d         = $stand_data[0];
		$top_title = sprintf(
			'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s%s',
			$d['is_open'] ? 'open' : 'closed',
			$d['is_open'] ? __( 'Stand Open', 'producerkit' ) : __( 'Stand Closed', 'producerkit' ),
			$d['message'] ? ' &mdash; <span class="pkit-ab-msg">' . esc_html( $d['message'] ) . '</span>' : '',
		);
	} else {
		$top_title = sprintf(
			'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s',
			$open_count > 0 ? 'open' : 'closed',
			/* translators: %1$d: number of open stands, %2$d: total number of stands. */
			sprintf( __( 'Stands (%1$d/%2$d open)', 'producerkit' ), $open_count, $total ),
		);
	}

	$bar->add_node(
		[
			'id'    => 'pkit-stands',
			'title' => $top_title,
			'href'  => '#',
			'meta'  => [ 'class' => 'pkit-stands-node' ],
		]
	);

	// Per-stand nodes.
	foreach ( $stand_data as $d ) {
		$stand   = $d['post'];
		$sid     = $stand->ID;
		$is_open = $d['is_open'];
		$message = $d['message'];

		// For multiple stands, add a parent node per stand.
		if ( ! $single ) {
			$bar->add_node(
				[
					'id'     => 'pkit-stand-' . $sid,
					'parent' => 'pkit-stands',
					'title'  => sprintf(
						'<span class="pkit-ab-indicator pkit-ab-indicator--%s"></span>%s%s',
						$is_open ? 'open' : 'closed',
						esc_html( $stand->post_title ),
						$message ? ' <span class="pkit-ab-msg">&mdash; ' . esc_html( $message ) . '</span>' : '',
					),
					'href'   => '#',
					'meta'   => [ 'class' => 'pkit-stand-item' ],
				]
			);
		}

		$parent = $single ? 'pkit-stands' : 'pkit-stand-' . $sid;

		// Toggle action.
		$bar->add_node(
			[
				'id'     => 'pkit-stand-' . $sid . '-toggle',
				'parent' => $parent,
				'title'  => $is_open
					? __( 'Close the Stand', 'producerkit' )
					: __( 'Open the Stand', 'producerkit' ),
				'href'   => '#',
				// The script takes the stand from this node's ID. WordPress
				// prints no data-* given here.
				'meta'   => [ 'class' => 'pkit-stand-toggle-action' ],
			]
		);

		// Inline message input.
		$input_html = sprintf(
			'<label class="screen-reader-text" for="pkit-ab-msg-%1$d">%2$s</label>'
			. '<input type="text" id="pkit-ab-msg-%1$d" class="pkit-ab-msg-input"'
			. ' placeholder="%3$s" value="%4$s" data-stand-id="%1$d" />'
			. '<button type="button" class="pkit-ab-msg-save" data-stand-id="%1$d">%5$s</button>',
			$sid,
			esc_attr__( 'Status message', 'producerkit' ),
			esc_attr__( "Status message\u{2026}", 'producerkit' ),
			esc_attr( $message ),
			esc_html__( 'Save', 'producerkit' ),
		);

		$bar->add_node(
			[
				'id'     => 'pkit-stand-' . $sid . '-message',
				'parent' => $parent,
				'title'  => $input_html,
				'href'   => false,
				'meta'   => [ 'class' => 'pkit-stand-msg-form' ],
			]
		);

		// Edit location link.
		$bar->add_node(
			[
				'id'     => 'pkit-stand-' . $sid . '-edit',
				'parent' => $parent,
				'title'  => __( 'Edit Stand Settings', 'producerkit' ),
				'href'   => get_edit_post_link( $sid, 'raw' ),
			]
		);
	}
}

function inline_styles(): void {
	if ( ! current_user_can( 'edit_posts' ) || empty( get_all_stands() ) ) {
		return;
	}
	?>
	<style>
		/* Under #wpadminbar, or WordPress's reset of everything in it wins. */

		/* ── Indicator dot ── */
		#wpadminbar .pkit-ab-indicator {
			display: inline-block;
			width: 8px;
			height: 8px;
			border-radius: 50%;
			margin-right: 6px;
			vertical-align: middle;
		}
		#wpadminbar .pkit-ab-indicator--open  { background: #22c55e; box-shadow: 0 0 4px #22c55e; }
		#wpadminbar .pkit-ab-indicator--closed { background: #ef4444; box-shadow: 0 0 4px #ef4444; }

		#wp-admin-bar-pkit-stands > .ab-item { cursor: pointer; }

		/* ── Message text in node labels ── */
		#wpadminbar .pkit-ab-msg { opacity: 0.7; font-size: 0.9em; }

		/* ── Updating state ── */
		#wpadminbar .pkit-stand-toggle-action.pkit-ab-updating > .ab-item {
			opacity: 0.5;
			pointer-events: none;
		}

		/* ── Inline message form ── */
		#wpadminbar .pkit-stand-msg-form .ab-item {
			display: flex !important;
			align-items: center;
			gap: 4px;
			height: auto !important;
			padding: 4px 8px !important;
		}
		#wpadminbar .pkit-ab-msg-input {
			width: 150px;
			padding: 3px 6px;
			font-size: 12px;
			border: 1px solid #5b5d5f;
			border-radius: 3px;
			background: #32373c;
			color: #eee;
			line-height: 1.4;
		}
		#wpadminbar .pkit-ab-msg-input:focus {
			border-color: #72aee6;
			outline: none;
			box-shadow: 0 0 0 1px #72aee6;
		}
		#wpadminbar .pkit-ab-msg-input::placeholder { color: #9ca3af; }
		#wpadminbar .pkit-ab-msg-save {
			padding: 3px 8px;
			font-size: 11px;
			font-weight: 600;
			border: none;
			border-radius: 3px;
			background: #2271b1;
			color: #fff;
			cursor: pointer;
			white-space: nowrap;
			line-height: 1.4;
		}
		#wpadminbar .pkit-ab-msg-save:hover { background: #135e96; }
		#wpadminbar .pkit-ab-msg-save:disabled {
			opacity: 0.5;
			pointer-events: none;
		}

		/* ── Phones, where WordPress hides what it didn't add itself ── */
		@media screen and (max-width: 782px) {
			#wpadminbar #wp-admin-bar-pkit-stands {
				display: block;
				position: static;
			}

			/* The menu takes the screen's width, or it runs off the side. */
			#wpadminbar #wp-admin-bar-pkit-stands > .ab-sub-wrapper {
				top: 46px;
				right: 0;
				left: 0;
				width: auto;
			}
			#wpadminbar .pkit-ab-msg-input {
				flex: 1;
				width: auto;
				min-width: 0;
				font-size: 16px;
			}
			#wpadminbar .pkit-ab-msg-save {
				padding: 8px 14px;
				font-size: 14px;
			}

			/* Only the dot fits, so it has a shape as well as a color. */
			#wpadminbar #wp-admin-bar-pkit-stands > .ab-item {
				position: relative;
				width: 52px;
				padding: 0;
				overflow: hidden;
				text-indent: 100%;
				white-space: nowrap;
			}
			#wp-admin-bar-pkit-stands > .ab-item > .pkit-ab-indicator.pkit-ab-indicator {
				position: absolute;
				top: 16px;
				left: 19px;
				width: 14px;
				height: 14px;
				margin: 0;
			}
			#wp-admin-bar-pkit-stands > .ab-item > .pkit-ab-indicator--closed.pkit-ab-indicator {
				background: transparent;
				box-shadow: inset 0 0 0 4px #ef4444;
			}
		}
	</style>
	<?php
}

/**
 * What the script below says.
 *
 * @return array<string, string>
 */
function script_text(): array {
	return [
		'open'      => __( 'Stand Open', 'producerkit' ),
		'closed'    => __( 'Stand Closed', 'producerkit' ),
		'toOpen'    => __( 'Open the Stand', 'producerkit' ),
		'toClose'   => __( 'Close the Stand', 'producerkit' ),
		/* translators: %1$d: number of open stands, %2$d: total number of stands. */
		'count'     => __( 'Stands (%1$d/%2$d open)', 'producerkit' ),
		'updating'  => __( 'Updating…', 'producerkit' ),
		'overruled' => __( 'Its schedule or season decides this', 'producerkit' ),
		'failed'    => __( 'Not updated. Reload and try again.', 'producerkit' ),
		'save'      => __( 'Save', 'producerkit' ),
		'notSaved'  => __( 'Not saved', 'producerkit' ),
	];
}

function inline_script(): void {
	if ( ! current_user_can( 'edit_posts' ) || empty( get_all_stands() ) ) {
		return;
	}

	$stand_data = get_stand_data();
	$js_stands  = new \stdClass();
	foreach ( $stand_data as $d ) {
		$id             = $d['post']->ID;
		$js_stands->$id = [
			'name'    => $d['post']->post_title,
			'isOpen'  => $d['is_open'],
			'message' => $d['message'],
		];
	}
	?>
	<script>
	( function () {
		'use strict';

		var restBase = <?php echo wp_json_encode( esc_url_raw( rest_url( 'producerkit/v1' ) ) ); ?>;
		var nonce    = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;
		var stands   = <?php echo wp_json_encode( $js_stands ); ?>;
		var total    = Object.keys( stands ).length;
		var text     = <?php echo wp_json_encode( script_text() ); ?>;

		/**
		 * PATCH stand status via REST API. Rejects when it was refused.
		 */
		function patchStand( id, isOpen, message ) {
			return fetch( restBase + '/stand/' + id + '/status', {
				method: 'PATCH',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify( {
					is_open: !! isOpen,
					status_message: message,
				} ),
			} ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( r.status );
				}
				return r.json();
			} );
		}

		/**
		 * Escape HTML for safe insertion into innerHTML.
		 */
		function esc( str ) {
			var d = document.createElement( 'div' );
			d.appendChild( document.createTextNode( str ) );
			return d.innerHTML;
		}

		/**
		 * Update all admin bar DOM nodes for a stand after a state change.
		 */
		function updateDOM( id ) {
			var s = stands[ id ];
			var slug = s.isOpen ? 'open' : 'closed';

			// Toggle action: swap text.
			var toggleItem = document.querySelector(
				'#wp-admin-bar-pkit-stand-' + id + '-toggle .ab-item'
			);
			if ( toggleItem ) {
				toggleItem.textContent = s.isOpen ? text.toClose : text.toOpen;
			}

			// Message input: sync value.
			var msgInput = document.getElementById( 'pkit-ab-msg-' + id );
			if ( msgInput ) {
				msgInput.value = s.message;
			}

			if ( total === 1 ) {
				// Single stand: update the top-level node directly.
				var topItem = document.querySelector( '#wp-admin-bar-pkit-stands > .ab-item' );
				if ( topItem ) {
					var label = s.isOpen ? text.open : text.closed;
					var msgHtml = s.message
						? ' &mdash; <span class="pkit-ab-msg">' + esc( s.message ) + '</span>'
						: '';
					topItem.innerHTML =
						'<span class="pkit-ab-indicator pkit-ab-indicator--' + slug + '"></span>' +
						esc( label ) + msgHtml;
				}
			} else {
				// Multi-stand: update the per-stand node.
				var standItem = document.querySelector(
					'#wp-admin-bar-pkit-stand-' + id + ' > .ab-item'
				);
				if ( standItem ) {
					var msgHtml2 = s.message
						? ' <span class="pkit-ab-msg">&mdash; ' + esc( s.message ) + '</span>'
						: '';
					standItem.innerHTML =
						'<span class="pkit-ab-indicator pkit-ab-indicator--' + slug + '"></span>' +
						esc( s.name ) + msgHtml2;
				}

				// Update the top-level summary count.
				var openCount = 0;
				var ids = Object.keys( stands );
				for ( var i = 0; i < ids.length; i++ ) {
					if ( stands[ ids[ i ] ].isOpen ) openCount++;
				}
				var topItem2 = document.querySelector( '#wp-admin-bar-pkit-stands > .ab-item' );
				if ( topItem2 ) {
					var topSlug = openCount > 0 ? 'open' : 'closed';
					topItem2.innerHTML =
						'<span class="pkit-ab-indicator pkit-ab-indicator--' + topSlug + '"></span>' +
						esc( text.count.replace( '%1$d', openCount ).replace( '%2$d', total ) );
				}
			}
		}

		// ── Toggle click handler ──

		document.addEventListener( 'click', function ( e ) {
			var toggleLink = e.target.closest( '.pkit-stand-toggle-action' );
			if ( ! toggleLink ) return;

			e.preventDefault();
			var id = ( /-(\d+)-toggle$/.exec( toggleLink.id ) || [] )[ 1 ];
			if ( ! id || ! stands[ id ] ) return;

			// Show updating state.
			toggleLink.classList.add( 'pkit-ab-updating' );
			var item = toggleLink.querySelector( '.ab-item' );
			function say( words ) {
				if ( item ) {
					item.setAttribute( 'aria-live', 'polite' );
					item.textContent = words;
				}
			}
			say( text.updating );

			var newOpen = ! stands[ id ].isOpen;
			var message = stands[ id ].message; // Preserve current message.

			patchStand( id, newOpen, message )
				.then( function ( data ) {
					stands[ id ].isOpen = !! data.is_open;
					stands[ id ].message = data.status_message;
					updateDOM( id );
					if ( stands[ id ].isOpen !== newOpen ) {
						say( text.overruled );
					}
				} )
				.catch( function () {
					say( text.failed );
				} )
				.finally( function () {
					toggleLink.classList.remove( 'pkit-ab-updating' );
				} );
		} );

		// ── Message save click handler ──

		document.addEventListener( 'click', function ( e ) {
			var saveBtn = e.target.closest( '.pkit-ab-msg-save' );
			if ( ! saveBtn ) return;

			e.preventDefault();
			e.stopPropagation();
			var id = saveBtn.getAttribute( 'data-stand-id' );
			if ( ! id || ! stands[ id ] ) return;

			var input = document.getElementById( 'pkit-ab-msg-' + id );
			if ( ! input ) return;

			var msg = input.value.trim();
			saveBtn.disabled = true;
			saveBtn.textContent = '\u2026';

			patchStand( id, stands[ id ].isOpen, msg )
				.then( function ( data ) {
					stands[ id ].message = data.status_message;
					updateDOM( id );
					saveBtn.textContent = text.save;
				} )
				.catch( function () {
					// What was typed stays, to be tried again.
					saveBtn.textContent = text.notSaved;
				} )
				.finally( function () {
					saveBtn.disabled = false;
				} );
		} );

		// ── Message input: Enter to save, prevent menu close on click ──

		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Enter' ) return;
			var input = e.target.closest( '.pkit-ab-msg-input' );
			if ( ! input ) return;

			e.preventDefault();
			var id = input.getAttribute( 'data-stand-id' );
			var saveBtn = document.querySelector(
				'.pkit-ab-msg-save[data-stand-id="' + id + '"]'
			);
			if ( saveBtn ) saveBtn.click();
		} );

		document.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '.pkit-stand-msg-form' ) ) {
				e.stopPropagation();
			}
		} );

	} )();
	</script>
	<?php
}
