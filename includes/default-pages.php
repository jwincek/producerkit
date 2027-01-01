<?php
/**
 * The page checklist: which pages this site should have.
 *
 * Every post type registers with has_archive => false, so there is no
 * /products/ or /events/ index — the blocks are the index, which is what makes
 * them configurable in ways an archive template is not. The cost is that a
 * fresh install has nothing to navigate to, and nothing tells a producer the
 * pages are theirs to build. Someone who adds "Products" to their menu gets a
 * 404.
 *
 * So the dashboard lists the pages worth having, and creates the ones ticked,
 * with their blocks already pointed at the site's own location. A page that
 * cannot work yet is listed with the reason, rather than left out.
 *
 * Four rules it does not break:
 *
 * 1. Pages are drafts. The sample-data button published to a live site without
 *    saying so (#68); creating a whole page set would repeat that at a larger
 *    size. The producer reviews and publishes.
 * 2. Nothing is overwritten, and nothing is removed. Pages that exist have no
 *    box to untick. Somebody may have written on them, so taking one down
 *    belongs in the Pages screen.
 * 3. Nothing comes back by itself. A page is ticked only the first time it is
 *    offered. One that was turned down or deleted is there to tick again.
 * 4. The nav menu and front page are left alone. Both are opinionated and
 *    awkward to undo.
 */

declare(strict_types=1);

namespace ProducerKit\DefaultPages;

use ProducerKit\Commissions\Vocabulary;
use ProducerKit\Core\Locations;
use ProducerKit\Core\ProductGrid;
use ProducerKit\Core\RequestLink;
use ProducerKit\PreOrder\Orderable;
use ProducerKit\ProducerProfiles\Profiles;

defined( 'ABSPATH' ) || exit;

/**
 * Says which of our pages a page is, so that it is still known after its
 * title or address has been changed. Holds a key from definitions().
 */
const PAGE_META = '_pkit_generated_page';

/**
 * Pages that have been offered on the checklist, whether or not they were
 * ticked. Holds keys from definitions().
 */
const OFFERED_OPTION = 'pkit_offered_pages';

/** Where the checklist is on the dashboard. */
const ANCHOR = 'pkit-pages';

/**
 * Serialise one dynamic block. All of these render server-side, so they are
 * self-closing and carry no inner content.
 *
 * @param array<string, mixed> $attrs
 */
function block( string $name, array $attrs = [] ): string {
	if ( ! $attrs ) {
		return sprintf( '<!-- wp:producerkit/%s /-->', $name );
	}

	return sprintf(
		'<!-- wp:producerkit/%s %s /-->',
		$name,
		wp_json_encode( $attrs )
	);
}

/**
 * Whether any of the site's trades sells what it has this week from a stand.
 *
 * With the profiles module filtered off everything keeps a farm's wording, so
 * it keeps a farm's home page too.
 */
function sells_from_a_stand(): bool {
	return ! \ProducerKit\is_module_active( 'producer-profiles' ) || any_trade( 'from_a_stand' );
}

/**
 * Whether any of the site's trades says yes to one of a profile's questions.
 */
function any_trade( string $flag ): bool {
	return \ProducerKit\is_module_active( 'producer-profiles' ) && Profiles\any( $flag );
}

/**
 * The pages this site could have, in the order they are listed and created.
 *
 * Titles come from the registered post type labels and the commissions
 * vocabulary, both of which already vary by producer profile — a musician's
 * events are "Shows" and their requests are "Bookings" — so this needs no new
 * profile key.
 *
 * - `about` is a line saying what the page is for.
 * - `needs` is null, or what has to happen before the page would show anything.
 * - `block` is the block that is empty until then.
 * - `content` is worked out when the page is created, so that the home page
 *   can link to a catalog page made a moment earlier.
 *
 * @return array<string, array{slug: string, title: string, about: string, needs: ?array{text: string, url: string, action: string}, block: string, content: callable(): string}>
 */
function definitions(): array {
	$event_type = get_post_type_object( 'pkit_event' );
	$events     = $event_type ? (string) $event_type->labels->menu_name : __( 'Events', 'producerkit' );
	$catalog    = ProductGrid\label();
	$requests   = requests_title();

	return [
		// Before the home page, which links to it.
		'catalog'   => [
			'slug'    => sanitize_title( $catalog ),
			'title'   => $catalog,
			'about'   => __( 'Everything you make, in a grid of photos.', 'producerkit' ),
			'needs'   => null,
			'block'   => '',
			'content' => __NAMESPACE__ . '\\catalog_content',
		],
		// A starter rather than a front page: something to copy blocks from,
		// not something that takes over the site.
		'home'      => [
			'slug'    => 'home-starter',
			'title'   => __( 'Home (starter)', 'producerkit' ),
			'about'   => sells_from_a_stand()
				? __( 'What you have this week, and what is coming up. It won\'t replace your front page.', 'producerkit' )
				: __( 'Your newest work, and what is coming up. It won\'t replace your front page.', 'producerkit' ),
			'needs'   => null,
			'block'   => '',
			'content' => __NAMESPACE__ . '\\home_content',
		],
		'visit'     => [
			'slug'    => 'visit',
			'title'   => __( 'Visit', 'producerkit' ),
			'about'   => __( 'Where to find you, and when you are open.', 'producerkit' ),
			'needs'   => Locations\main_id() > 0 ? null : [
				'text'   => __( 'Needs a location first.', 'producerkit' ),
				'url'    => admin_url( 'post-new.php?post_type=pkit_location' ),
				'action' => __( 'Add a location', 'producerkit' ),
			],
			'block'   => 'producerkit/location-info',
			// No location named here or below. Left alone, these blocks show the
			// main one, and go on doing so if it is ever replaced.
			'content' => static fn (): string => implode(
				"\n\n",
				[
					block( 'location-info' ),
					block( 'stand-hours-schedule' ),
				]
			),
		],
		'events'    => [
			'slug'    => sanitize_title( $events ),
			'title'   => $events,
			'about'   => __( 'What is coming up, with a way to RSVP.', 'producerkit' ),
			'needs'   => null,
			'block'   => '',
			'content' => static fn (): string => block(
				'event-list',
				[
					'showRsvp'        => true,
					'showTypeFilters' => true,
				]
			),
		],
		'preorders' => [
			'slug'    => 'pre-orders',
			'title'   => __( 'Pre-orders', 'producerkit' ),
			'about'   => __( 'A form for reserving things to pick up.', 'producerkit' ),
			'needs'   => preorders_need(),
			'block'   => 'producerkit/preorder-form',
			'content' => static fn (): string => block( 'preorder-form' ),
		],
		'requests'  => [
			'slug'    => sanitize_title( $requests ),
			'title'   => $requests,
			'about'   => requests_about( $catalog ),
			'needs'   => module_needed( 'commissions' ),
			'block'   => 'producerkit/commission-form',
			'content' => static fn (): string => block( 'commission-form', any_trade( 'takes_files' ) ? [ 'showFiles' => true ] : [] ),
		],
	];
}

/**
 * Everything they make, and then a way to ask for something.
 */
function catalog_content(): string {
	return ProductGrid\page_markup()
		. ( \ProducerKit\is_module_active( 'commissions' ) ? "\n\n" . RequestLink\button_markup() : '' );
}

/**
 * The starter home page.
 *
 * A stand's is about today: is it open, and what is there. Anyone else's is
 * about the work, whether or not there is any of it left to buy.
 */
function home_content(): string {
	$blocks = [];

	if ( sells_from_a_stand() ) {
		$blocks[] = block( 'stand-status-banner' );
		$blocks[] = block(
			'availability-board',
			[
				'showFilters' => true,
				'showPrices'  => true,
			]
		);
	} else {
		$catalog  = find( 'catalog' );
		$blocks[] = ProductGrid\section_markup(
			null !== $catalog && 'trash' !== $catalog->post_status ? (string) get_permalink( $catalog ) : ''
		);
	}

	$blocks[] = block(
		'event-list',
		[
			'perPage'  => 3,
			'showRsvp' => false,
		]
	);

	return implode( "\n\n", $blocks );
}

/**
 * What the request page is for, and the button that waits for it.
 *
 * The button shows in the editor and not on the site until this page is
 * published, which needs explaining somewhere an owner will look.
 */
function requests_about( string $catalog ): string {
	$about = __( 'A form for asking you to make something.', 'producerkit' );
	$page  = find( 'catalog' );

	if ( null === $page || ! RequestLink\is_on( $page ) || ! \ProducerKit\is_module_active( 'commissions' ) ) {
		return $about;
	}

	return $about . ' ' . sprintf(
		/* translators: 1: what a button says, e.g. "Start a project". 2: page title, e.g. "Portfolio". */
		__( 'Once it is published, the “%1$s” button on your %2$s page goes to it.', 'producerkit' ),
		Vocabulary\action(),
		$catalog
	);
}

/**
 * This trade's word for made-to-order requests, or the module's own name while
 * it is switched off and its vocabulary is not loaded.
 */
function requests_title(): string {
	return \ProducerKit\is_module_active( 'commissions' )
		? Vocabulary\plural()
		: \ProducerKit\get_module_labels()['commissions'];
}

/**
 * What to say when a page depends on a module that is off, or null.
 *
 * @return array{text: string, url: string, action: string}|null
 */
function module_needed( string $slug ): ?array {
	if ( \ProducerKit\is_module_active( $slug ) ) {
		return null;
	}

	return [
		'text'   => sprintf(
			/* translators: %s: module name, e.g. "Pre-Orders". */
			__( 'The %s module is switched off.', 'producerkit' ),
			\ProducerKit\get_module_labels()[ $slug ]
		),
		'url'    => admin_url( 'admin.php?page=producerkit#pkit-modules' ),
		'action' => __( 'See modules', 'producerkit' ),
	];
}

/**
 * What the pre-order page is waiting for, or null.
 *
 * The form renders nothing at all when there is nothing to order, which is
 * right on a live site and wrong on a fresh install, where its page would be
 * blank. The catalog and event list have empty states and say so.
 *
 * @return array{text: string, url: string, action: string}|null
 */
function preorders_need(): ?array {
	$module = module_needed( 'pre-order' );

	if ( null !== $module ) {
		return $module;
	}

	// The form on a new page is collected from the producer's own place.
	if ( Orderable\products( true, Locations\main_id() ) ) {
		return null;
	}

	if ( (int) ( wp_count_posts( 'pkit_product' )->publish ?? 0 ) > 0 ) {
		return [
			'text'   => __( 'Nothing you have published can be pre-ordered. The form leaves out anything sold out, anything with no price that isn’t marked available, and anything your online shop sells in sizes.', 'producerkit' ),
			'url'    => '',
			'action' => '',
		];
	}

	$type = get_post_type_object( 'pkit_product' );

	return [
		'text'   => __( 'Needs something to order first.', 'producerkit' ),
		'url'    => admin_url( 'post-new.php?post_type=pkit_product' ),
		'action' => $type ? (string) $type->labels->add_new_item : __( 'Add New Product', 'producerkit' ),
	];
}

/* ───────────────────────────────────────────────
 * Which pages exist
 * ─────────────────────────────────────────────── */

/**
 * The pages this checklist created, by key, wherever they are now.
 *
 * Copying a page copies its marker too, so there can be several. A published
 * one is the likeliest to be the real one, and a deleted one the least.
 *
 * @return array<string, \WP_Post>
 */
function created_pages(): array {
	$rank  = [
		'publish' => 0,
		'trash'   => 2,
	];
	$found = [];

	$pages = get_posts(
		[
			'post_type'     => 'page',
			// "any" leaves the trash out.
			'post_status'   => [ 'publish', 'future', 'private', 'pending', 'draft', 'trash' ],
			'numberposts'   => 100,
			'orderby'       => 'ID',
			'order'         => 'ASC',
			'no_found_rows' => true,
			'meta_key'      => PAGE_META,
		]
	);

	foreach ( $pages as $page ) {
		$key = (string) get_post_meta( $page->ID, PAGE_META, true );

		if (
			! isset( $found[ $key ] )
			|| ( $rank[ $page->post_status ] ?? 1 ) < ( $rank[ $found[ $key ]->post_status ] ?? 1 )
		) {
			$found[ $key ] = $page;
		}
	}

	return $found;
}

/**
 * One of our pages, or null. It may be in the trash.
 */
function find( string $key ): ?\WP_Post {
	return created_pages()[ $key ] ?? null;
}

/**
 * Where a visitor finds one of our pages, or '' if they cannot.
 */
function published_url( string $key ): string {
	$page = find( $key );

	return null !== $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
}

/**
 * The checklist, ready to show.
 *
 * - `page` is the page that already exists, or null.
 * - `can_create` is whether there is a box to tick.
 * - `ticked` is whether it starts ticked.
 *
 * @return array<string, array{title: string, about: string, page: ?\WP_Post, needs: ?array{text: string, url: string, action: string}, can_create: bool, ticked: bool}>
 */
function checklist(): array {
	$created = created_pages();
	$offered = (array) get_option( OFFERED_OPTION, [] );
	$known   = definitions();
	$rows    = [];

	foreach ( $known as $key => $def ) {
		$page = $created[ $key ] ?? null;

		// A page the producer made themselves, at the address ours would have.
		// Unless it is another of ours, that happens to share the word. Up to
		// 2.9.1 the marker was a bare 1, which says ours but not which.
		if ( null === $page ) {
			$theirs = get_page_by_path( $def['slug'], OBJECT, 'page' );
			$page   = $theirs instanceof \WP_Post && ! isset( $known[ (string) get_post_meta( $theirs->ID, PAGE_META, true ) ] )
				? $theirs
				: null;
		}

		$exists = null !== $page && 'trash' !== $page->post_status;
		$needs  = $def['needs'];

		// An existing page only needs what its own block is waiting for. Theirs
		// may not have the block at all.
		if ( $exists && null !== $needs && ! has_block( $def['block'], $page ) ) {
			$needs = null;
		}

		$can_create = ! $exists && null === $needs;

		$rows[ $key ] = [
			'title'      => $exists ? get_the_title( $page ) : $def['title'],
			'about'      => $def['about'],
			'page'       => $page,
			'needs'      => $needs,
			'can_create' => $can_create,
			'ticked'     => $can_create && ! in_array( $key, $offered, true ),
		];
	}

	return $rows;
}

/**
 * Has anybody still to decide what pages this site has?
 *
 * Not once the checklist has been used, and not on a site whose owner has
 * already put our blocks where they want them.
 */
function undecided(): bool {
	if ( false !== get_option( OFFERED_OPTION, false ) || created_pages() ) {
		return false;
	}

	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One count for the dashboard; there is no API for searching post content for a block prefix.
	return 0 === (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_status = 'publish'
			 AND post_type IN ( 'page', 'post', 'wp_template', 'wp_template_part' )
			 AND post_content LIKE %s",
			'%' . $wpdb->esc_like( 'producerkit/' ) . '%'
		)
	);
}

/* ───────────────────────────────────────────────
 * Creating them
 * ─────────────────────────────────────────────── */

/**
 * Create the pages asked for, except any that exist or cannot work yet.
 *
 * @param string[] $keys Keys from definitions().
 * @return array{created: array<int, array{id: int, title: string}>, skipped: string[], failed: string[]}
 */
function create( array $keys ): array {
	$result = [
		'created' => [],
		'skipped' => [],
		'failed'  => [],
	];

	$rows = checklist();

	foreach ( definitions() as $key => $def ) {
		if ( ! in_array( $key, $keys, true ) ) {
			continue;
		}

		if ( ! $rows[ $key ]['can_create'] ) {
			$result['skipped'][] = $rows[ $key ]['title'];
			continue;
		}

		// Slashed, because wp_insert_post() takes a layer off, and block
		// attributes are JSON that can contain backslashes.
		$id = wp_insert_post(
			wp_slash(
				[
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $def['title'],
					'post_name'    => $def['slug'],
					'post_content' => $def['content'](),
					'meta_input'   => [ PAGE_META => $key ],
				]
			),
			true
		);

		if ( is_wp_error( $id ) || ! $id ) {
			$result['failed'][] = $def['title'];
			continue;
		}

		$result['created'][] = [
			'id'    => (int) $id,
			'title' => $def['title'],
		];
	}

	return $result;
}

add_action( 'admin_post_pkit_create_pages', __NAMESPACE__ . '\\handle_create' );

/**
 * Handle the checklist being submitted.
 */
function handle_create(): void {
	if ( ! may_choose() ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'producerkit' ), '', [ 'response' => 403 ] );
	}

	check_admin_referer( 'pkit_create_pages' );

	$known  = array_keys( definitions() );
	$posted = static function ( string $field ) use ( $known ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$keys = isset( $_POST[ $field ] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST[ $field ] ) ) : [];

		return array_values( array_intersect( $known, $keys ) );
	};

	set_transient( result_key(), create( $posted( 'pages' ) ), MINUTE_IN_SECONDS );

	// Only what was on the form. A page that became possible after it was
	// opened has not been offered to anybody.
	$offered = array_merge( (array) get_option( OFFERED_OPTION, [] ), $posted( 'offered' ) );
	update_option( OFFERED_OPTION, array_values( array_unique( $offered ) ), false );

	wp_safe_redirect( admin_url( 'admin.php?page=producerkit&pkit_pages=done#' . ANCHOR ) );
	exit;
}

/**
 * Where the outcome waits for the next page load. Per person, so two people on
 * the dashboard do not read each other's.
 */
function result_key(): string {
	return 'pkit_created_pages_' . get_current_user_id();
}

/* ───────────────────────────────────────────────
 * The dashboard section
 * ─────────────────────────────────────────────── */

/**
 * Where this site's menu is edited, or '' for somebody who may not.
 */
function menu_url(): string {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return '';
	}

	if ( wp_is_block_theme() ) {
		return add_query_arg( 'p', rawurlencode( '/navigation' ), admin_url( 'site-editor.php' ) );
	}

	return current_theme_supports( 'menus' ) ? admin_url( 'nav-menus.php' ) : '';
}

/**
 * What happened, after the checklist was submitted.
 */
function render_result(): void {
	// Display-only flag, set by our own redirect after the nonce-checked action
	// above already ran. Nothing here changes state.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $_GET['pkit_pages'] ) ) {
		return;
	}

	$result = get_transient( result_key() );
	delete_transient( result_key() );

	// Reloading the page: it has been said.
	if ( ! is_array( $result ) ) {
		return;
	}

	$type = $result['created'] ? 'success' : 'info';
	$type = $result['failed'] ? 'error' : $type;
	?>
	<div class="notice notice-<?php echo esc_attr( $type ); ?> inline pkit-dashboard__pages-result">
		<?php if ( $result['created'] ) : ?>
			<p>
				<?php
				esc_html_e( 'Created as drafts. Look each one over, then publish it:', 'producerkit' );
				foreach ( $result['created'] as $i => $page ) {
					printf(
						'%s <a href="%s">%s</a>',
						$i ? ',' : '',
						esc_url( (string) get_edit_post_link( $page['id'], 'raw' ) ),
						esc_html( $page['title'] )
					);
				}
				?>
			</p>
		<?php elseif ( ! $result['skipped'] && ! $result['failed'] ) : ?>
			<p><?php esc_html_e( 'No pages were ticked, so none were created.', 'producerkit' ); ?></p>
		<?php endif; ?>
		<?php if ( $result['skipped'] ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: list of page titles. */
					esc_html__( 'Left alone, because it already exists or cannot be created yet: %s.', 'producerkit' ),
					esc_html( implode( ', ', $result['skipped'] ) )
				);
				?>
			</p>
		<?php endif; ?>
		<?php if ( $result['failed'] ) : ?>
			<p>
				<?php
				printf(
					/* translators: %s: list of page titles. */
					esc_html__( 'WordPress could not save: %s. Please try again.', 'producerkit' ),
					esc_html( implode( ', ', $result['failed'] ) )
				);
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * May this person choose the site's pages? The dashboard itself is open to
 * anybody who can write a post.
 */
function may_choose(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * The dashboard section (called from admin-dashboard.php).
 */
function render_section(): void {
	if ( ! may_choose() ) {
		return;
	}

	$rows  = checklist();
	$offer = array_keys( array_filter( $rows, static fn ( array $row ): bool => $row['can_create'] ) );
	$menu  = menu_url();
	?>
	<div class="pkit-dashboard__section" id="<?php echo esc_attr( ANCHOR ); ?>">
		<h2><?php esc_html_e( 'Pages', 'producerkit' ); ?></h2>
		<?php render_result(); ?>
		<p class="description">
			<?php esc_html_e( 'Tick the pages you want on your site. They are created as drafts with everything in place, and pages you already have are never changed.', 'producerkit' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="pkit_create_pages">
			<?php wp_nonce_field( 'pkit_create_pages' ); ?>
			<?php foreach ( $offer as $key ) : ?>
				<input type="hidden" name="offered[]" value="<?php echo esc_attr( $key ); ?>">
			<?php endforeach; ?>

			<table class="widefat pkit-dashboard__pages-table">
				<thead>
					<tr>
						<td class="check-column"><span class="screen-reader-text"><?php esc_html_e( 'Create', 'producerkit' ); ?></span></td>
						<th scope="col"><?php esc_html_e( 'Page', 'producerkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'producerkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'producerkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $key => $row ) : ?>
						<tr>
							<?php render_row( $key, $row ); ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p>
				<button type="submit" class="button button-primary"<?php disabled( ! $offer ); ?>>
					<?php esc_html_e( 'Create pages', 'producerkit' ); ?>
				</button>
			</p>
		</form>

		<p class="description">
			<?php
			printf(
				/* translators: %s: name of a block pattern, e.g. "Portfolio section". */
				esc_html__( 'To show your work on a page you already have, edit that page and insert the “%s” pattern.', 'producerkit' ),
				esc_html( ProductGrid\pattern_title() )
			);
			?>
		</p>
		<?php if ( '' !== $menu ) : ?>
			<p class="description">
				<?php esc_html_e( 'Some themes add published pages to your menu by themselves. If yours doesn\'t:', 'producerkit' ); ?>
				<a href="<?php echo esc_url( $menu ); ?>"><?php esc_html_e( 'Edit your menu', 'producerkit' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * The cells of one row.
 *
 * @param array{title: string, about: string, page: ?\WP_Post, needs: ?array{text: string, url: string, action: string}, can_create: bool, ticked: bool} $row
 */
function render_row( string $key, array $row ): void {
	$page    = $row['page'];
	$trashed = null !== $page && 'trash' === $page->post_status;
	$exists  = null !== $page && ! $trashed;
	$status  = null !== $page ? get_post_status_object( $page->post_status ) : null;
	$id      = 'pkit-page-' . $key;
	?>
	<th scope="row" class="check-column">
		<?php if ( ! $exists ) : ?>
			<input
				type="checkbox"
				name="pages[]"
				id="<?php echo esc_attr( $id ); ?>"
				value="<?php echo esc_attr( $key ); ?>"
				aria-describedby="<?php echo esc_attr( $id ); ?>-status"
				<?php checked( $row['ticked'] ); ?>
				<?php disabled( ! $row['can_create'] ); ?>
			>
		<?php endif; ?>
	</th>
	<td>
		<?php if ( $exists ) : ?>
			<strong><?php echo esc_html( $row['title'] ); ?></strong>
		<?php else : ?>
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $row['title'] ); ?></strong></label>
		<?php endif; ?>
		<p class="description"><?php echo esc_html( $row['about'] ); ?></p>
	</td>
	<td id="<?php echo esc_attr( $id ); ?>-status">
		<?php echo $status ? esc_html( $status->label ) : esc_html__( 'Not created', 'producerkit' ); ?>
		<?php if ( null !== $row['needs'] ) : ?>
			<p class="description"><?php echo esc_html( $row['needs']['text'] ); ?></p>
		<?php endif; ?>
	</td>
	<td>
		<?php if ( $exists ) : ?>
			<a href="<?php echo esc_url( (string) get_edit_post_link( $page, 'raw' ) ); ?>">
				<?php esc_html_e( 'Edit', 'producerkit' ); ?>
				<span class="screen-reader-text"><?php echo esc_html( $row['title'] ); ?></span>
			</a>
			<?php if ( 'publish' === $page->post_status ) : ?>
				<a href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>">
					<?php esc_html_e( 'View', 'producerkit' ); ?>
					<span class="screen-reader-text"><?php echo esc_html( $row['title'] ); ?></span>
				</a>
			<?php endif; ?>
		<?php elseif ( $trashed ) : ?>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'post.php?post=' . $page->ID . '&action=untrash' ), 'untrash-post_' . $page->ID ) ); ?>">
				<?php esc_html_e( 'Restore', 'producerkit' ); ?>
				<span class="screen-reader-text"><?php echo esc_html( $row['title'] ); ?></span>
			</a>
		<?php endif; ?>
		<?php if ( null !== $row['needs'] && '' !== $row['needs']['url'] ) : ?>
			<a href="<?php echo esc_url( $row['needs']['url'] ); ?>"><?php echo esc_html( $row['needs']['action'] ); ?></a>
		<?php endif; ?>
	</td>
	<?php
}
