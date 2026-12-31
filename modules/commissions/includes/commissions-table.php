<?php
/**
 * Custom table: {prefix}_pkit_commissions
 *
 * A commission is the other public request type. Where a pre-order reserves
 * things that already exist, a commission asks for something that does not:
 * there is no product and no price until the maker quotes one, which is why
 * this is a second table rather than a nullable column on pkit_preorders.
 *
 * The guard rails in front of it — salted IP hash, honeypot, spam check,
 * token issue — come from Core\Requests, shared with pre-orders and RSVPs.
 *
 * Two tokens, deliberately:
 *   token        the customer's own long-lived reference to their request
 *   quote_token  issued with a quote, answers it once and within 30 days
 *
 * Splitting them means an expired quote link does not also destroy the
 * customer's ability to look at their own commission. Once the quote has been
 * answered, its link shows where the commission stands, and nothing more.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Store;

use ProducerKit\Commissions\Files;
use ProducerKit\Core\Deposits;
use ProducerKit\Core\Requests;

defined( 'ABSPATH' ) || exit;

/** Schema version; bumped to trigger the self-heal below. */
const DB_VERSION = '1.3.0';

/** Max commission requests from one IP per hour. */
const RATE_LIMIT_PER_IP = 3;

/**
 * Capability required to read commissions and issue quotes.
 *
 * Not edit_posts. That is Contributor, and these rows hold a customer's name,
 * email, phone and the text of what they asked for — and quoting sets a price
 * the business is then held to. Editor is the floor for both.
 *
 * @return string
 */
function manage_cap(): string {
	/**
	 * Filters the capability that gates commission management.
	 *
	 * @param string $cap Default 'edit_others_posts'.
	 */
	return (string) apply_filters( 'pkit_commission_manage_cap', 'edit_others_posts' );
}

/** How long an accept/decline link stays good, in days. */
const QUOTE_TTL_DAYS = 30;

/** The share of a price last asked for up front, which the next quote starts at. */
const USUAL_DEPOSIT_OPTION = 'pkit_commission_deposit_percent';

/** The changes and the use last allowed for, which the next quote starts at. */
const USUAL_TERMS_OPTION = 'pkit_commission_terms';

/** Longest accepted free-text description. */
const MAX_DESCRIPTION = 5000;

/** Most links one request can bring. */
const MAX_LINKS = 5;

/** What this form is called when Onsite Spam Guard is asked about it. */
const SPAM_CONTEXT = 'commission';

/**
 * Tell Onsite Spam Guard about the form, so that it has a name on that
 * plugin's settings page, and a limit on links that suits it.
 *
 * Its usual limit is three, which is right for a comment. Somebody asking for
 * a logo may well send five things they like, in the box this form has for
 * them, and mention another. Whatever the owner has set there still wins.
 */
add_filter(
	'simple_spam_shield_contexts',
	static function ( mixed $contexts ): array {
		$contexts                 = is_array( $contexts ) ? $contexts : [];
		$contexts[ SPAM_CONTEXT ] = [
			'label'    => __( 'ProducerKit request form', 'producerkit' ),
			'defaults' => [ 'simple_spam_shield_link_limit_max' => 10 ],
		];

		return $contexts;
	}
);

add_action(
	'plugins_loaded',
	function (): void {
		if ( get_option( 'pkit_commissions_db_version' ) !== DB_VERSION ) {
			create_table();
		}
	},
	20
);

function table_name(): string {
	global $wpdb;
	return $wpdb->prefix . 'pkit_commissions';
}

/**
 * Schema.
 *
 * Note the absence of DEFAULT on the TEXT columns: MySQL forbids defaults on
 * BLOB/TEXT, and a permissive server silently drops the column while a strict
 * one (STRICT_TRANS_TABLES, the default since MySQL 5.7) rejects the whole
 * CREATE — which is how the availability table came to not exist at all on
 * some hosts.
 */
function schema_sql( string $table ): string {
	global $wpdb;
	$charset = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table} (
        id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        token          VARCHAR(64)     NOT NULL,
        name           VARCHAR(200)    NOT NULL,
        email          VARCHAR(200)    NOT NULL DEFAULT '',
        phone          VARCHAR(50)     NOT NULL DEFAULT '',
        description    TEXT            NOT NULL,
        product_type   VARCHAR(100)    NOT NULL DEFAULT '',
        material       VARCHAR(100)    NOT NULL DEFAULT '',
        budget_range   VARCHAR(40)     NOT NULL DEFAULT '',
        links          TEXT            DEFAULT NULL,
        files          TEXT            DEFAULT NULL,
        deadline       DATE            DEFAULT NULL,
        status         VARCHAR(20)     NOT NULL DEFAULT 'new',
        quoted_price   DECIMAL(10,2)   DEFAULT NULL,
        quoted_deposit DECIMAL(10,2)   DEFAULT NULL,
        estimated_date DATE            DEFAULT NULL,
        scope          TEXT            DEFAULT NULL,
        revisions      SMALLINT UNSIGNED DEFAULT NULL,
        usage_rights   TEXT            DEFAULT NULL,
        maker_note     TEXT            NOT NULL,
        quote_token    VARCHAR(64)     NOT NULL DEFAULT '',
        quote_expires  DATETIME        DEFAULT NULL,
        product_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
        ip_hash        VARCHAR(64)     NOT NULL DEFAULT '',
        created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY idx_token (token),
        KEY idx_quote_token (quote_token),
        KEY idx_status (status),
        KEY idx_created (created_at)
    ) {$charset};";
}

function create_table(): void {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( schema_sql( table_name() ) );

	// Only claim the version once the table is actually there. Stamping it
	// unconditionally means a CREATE rejected by the server — strict mode, a
	// permissions problem — is never retried, and every read afterwards fails
	// against a table that does not exist. The availability table taught this.
	$table = table_name();
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return;
	}

	update_option( 'pkit_commissions_db_version', DB_VERSION );
}

/* ───────────────────────────────────────────────
 * Status machine
 * ─────────────────────────────────────────────── */

/**
 * @return string[]
 */
function valid_statuses(): array {
	return [ 'new', 'quoted', 'accepted', 'in_progress', 'complete', 'declined', 'cancelled' ];
}

/**
 * Legal transitions.
 *
 * Enforced rather than advisory: a commission that has been declined must not
 * quietly become accepted because a stale tab was left open on the admin
 * screen.
 *
 * @return array<string, string[]>
 */
function transitions(): array {
	return [
		'new'         => [ 'quoted', 'declined', 'cancelled' ],
		// 'quoted' -> 'quoted' is a re-quote: a revised price, or a fresh token
		// after the old one expired. Without it the customer is told to ask for
		// a new link and the maker has no way to issue one.
		'quoted'      => [ 'quoted', 'accepted', 'declined', 'cancelled' ],
		'accepted'    => [ 'in_progress', 'cancelled' ],
		'in_progress' => [ 'complete', 'cancelled' ],
		'complete'    => [],
		'declined'    => [],
		'cancelled'   => [],
	];
}

function can_transition( string $from, string $to ): bool {
	return in_array( $to, transitions()[ $from ] ?? [], true );
}

/**
 * Budget ranges offered on the request form.
 *
 * Values are stored, so they are stable identifiers; labels are translated
 * on the way out.
 *
 * @return array<string, string>
 */
function budget_ranges(): array {
	$ranges = [
		'under-50'      => __( 'Under $50', 'producerkit' ),
		'50-100'        => __( '$50 – $100', 'producerkit' ),
		'100-200'       => __( '$100 – $200', 'producerkit' ),
		'200-500'       => __( '$200 – $500', 'producerkit' ),
		'500-plus'      => __( '$500+', 'producerkit' ),
		'no-preference' => __( 'No preference', 'producerkit' ),
	];

	/**
	 * Filters the budget ranges offered on the commission form.
	 *
	 * @param array<string, string> $ranges Value => label.
	 */
	return (array) apply_filters( 'pkit_commission_budget_ranges', $ranges );
}

/* ───────────────────────────────────────────────
 * Create
 * ─────────────────────────────────────────────── */

/**
 * Record a public commission request.
 *
 * @param array{
 *     name:          string,
 *     email:         string,
 *     description:   string,
 *     phone?:        string,
 *     product_type?: string,
 *     material?:     string,
 *     budget_range?: string,
 *     deadline?:     string,
 *     links?:        string,
 *     files?:        mixed,
 *     files_key?:    string,
 *     honeypot?:     string,
 * } $data Links are one to a line; files are as PHP gives them.
 * @return array|\WP_Error Public-safe commission on success.
 */
function create( array $data ): array|\WP_Error {
	global $wpdb;

	// Hand back a plausible receipt, so the bot does not learn which field
	// caught it.
	if ( Requests\honeypot_tripped( $data['honeypot'] ?? '' ) ) {
		return [
			'id'     => 0,
			'token'  => Requests\issue_token(),
			'status' => 'new',
		];
	}

	$name = sanitize_text_field( $data['name'] ?? '' );
	if ( '' === $name ) {
		return new \WP_Error( 'name_required', __( 'Please provide your name.', 'producerkit' ) );
	}

	$email = sanitize_email( $data['email'] ?? '' );
	if ( ! is_email( $email ) ) {
		// Unlike a pre-order, there is no counter to collect this at — a
		// quote has to be able to reach them.
		return new \WP_Error( 'email_required', __( 'Please provide an email address so we can send you a quote.', 'producerkit' ) );
	}

	$description = trim( sanitize_textarea_field( $data['description'] ?? '' ) );
	if ( '' === $description ) {
		return new \WP_Error( 'description_required', __( 'Please describe what you would like made.', 'producerkit' ) );
	}
	if ( mb_strlen( $description ) > MAX_DESCRIPTION ) {
		return new \WP_Error( 'description_too_long', __( 'That description is too long. Please shorten it.', 'producerkit' ) );
	}

	$deadline = sanitize_text_field( $data['deadline'] ?? '' );
	if ( '' !== $deadline && ! valid_date( $deadline ) ) {
		return new \WP_Error( 'invalid_deadline', __( 'That deadline is not a valid date.', 'producerkit' ) );
	}

	$links = parse_links( (string) ( $data['links'] ?? '' ) );
	if ( is_wp_error( $links ) ) {
		return $links;
	}

	// Looked over here and kept further down, so that nothing is put on the
	// server for a request that goes no further.
	$uploads = Files\check( $data['files'] ?? null, (string) ( $data['files_key'] ?? '' ) );
	if ( is_wp_error( $uploads ) ) {
		return $uploads;
	}

	$budget = sanitize_key( $data['budget_range'] ?? '' );
	if ( '' !== $budget && ! isset( budget_ranges()[ $budget ] ) ) {
		$budget = '';
	}

	// ── Rate limiting by IP. ──
	$ip_hashed = Requests\hash_ip( Requests\get_client_ip() );
	$rate_key  = 'pkit_commission_rate_' . md5( $ip_hashed );

	/**
	 * Filters the max commission requests per IP per hour.
	 *
	 * @param int $limit Default 3.
	 */
	$rate_limit = (int) apply_filters( 'pkit_commission_rate_limit', RATE_LIMIT_PER_IP );

	$recent = (int) get_transient( $rate_key );
	if ( $recent >= $rate_limit ) {
		return new \WP_Error( 'rate_limited', __( 'Too many requests from this connection. Please try again later.', 'producerkit' ) );
	}

	// Last, once there is nothing left to send back to be put right. The spam
	// plugin remembers what it has passed and refuses to see it again for a
	// minute, so somebody who fixed a wrong date and pressed Send again would
	// be told they were repeating themselves.
	$spam = Requests\check_spam( spam_fields( $data, $links, array_column( $uploads, 'name' ) ), SPAM_CONTEXT );
	if ( is_wp_error( $spam ) ) {
		return $spam;
	}

	$files = Files\store( $uploads );
	if ( is_wp_error( $files ) ) {
		return $files;
	}

	$row = [
		'token'        => Requests\issue_token(),
		'name'         => $name,
		'email'        => $email,
		'phone'        => sanitize_text_field( $data['phone'] ?? '' ),
		'description'  => $description,
		// Stored as the slug the form submitted, but only when it names a real
		// term — an unknown slug is dropped rather than kept to be displayed
		// raw later. term_label() turns it back into words for output.
		'product_type' => known_term_slug( $data['product_type'] ?? '', 'pkit_product_type' ),
		'material'     => known_term_slug( $data['material'] ?? '', 'pkit_material' ),
		'budget_range' => $budget,
		'links'        => $links ? wp_json_encode( $links ) : null,
		'files'        => $files ? wp_json_encode( $files ) : null,
		'deadline'     => '' !== $deadline ? $deadline : null,
		'status'       => 'new',
		'maker_note'   => '',
		'ip_hash'      => $ip_hashed,
	];

	$inserted = $wpdb->insert(
		table_name(),
		$row,
		array_fill( 0, count( $row ), '%s' )
	);

	// Capture before set_transient(): that writes to wp_options and would
	// overwrite insert_id.
	$id = (int) $wpdb->insert_id;

	if ( ! $inserted || ! $id ) {
		Files\discard( $files );
		return new \WP_Error( 'db_error', __( 'Could not save the request.', 'producerkit' ) );
	}

	set_transient( $rate_key, $recent + 1, HOUR_IN_SECONDS );

	$commission = to_public( array_merge( [ 'id' => $id ], $row ) );

	/**
	 * Fires after a commission request is submitted.
	 *
	 * @param array $commission Public-safe commission data.
	 */
	do_action( 'pkit_commission_created', $commission );

	return $commission;
}

/**
 * The links in what somebody typed into the box for them.
 *
 * Most people leave the https:// off, some put two on a line, and a map's
 * address has commas in it.
 *
 * @return string[]|\WP_Error
 */
function parse_links( string $typed ): array|\WP_Error {
	$links = [];

	$words = [];

	foreach ( preg_split( '/\R/u', $typed ) ?: [] as $line ) {
		foreach ( preg_split( '/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $word ) {
			$words[] = [ rtrim( $word, ',;.' ), trim( $line ) ];
		}
	}

	foreach ( $words as [ $word, $line ] ) {
		if ( '' === $word ) {
			continue;
		}

		$link = preg_match( '#^[a-z][a-z0-9+.-]*:#i', $word ) && ! preg_match( '/^[^:]+:\d+(\/|$)/', $word ) ? $word : 'https://' . $word;
		$link = sanitize_url( $link, [ 'http', 'https' ] );
		$host = (string) wp_parse_url( $link, PHP_URL_HOST );

		// https://your-bank.com@example.com goes to example.com.
		$disguised = null !== wp_parse_url( $link, PHP_URL_USER );

		if ( $disguised || ! str_contains( trim( $host, '.' ), '.' ) || mb_strlen( $link ) > 2000 ) {
			return new \WP_Error(
				'invalid_link',
				sprintf(
					/* translators: %s: what the customer typed. */
					__( '“%s” does not look like a link. Put one web address on each line.', 'producerkit' ),
					wp_html_excerpt( $line, 60, '…' )
				)
			);
		}

		$links[] = $link;
	}

	$links = array_values( array_unique( $links ) );

	if ( count( $links ) > MAX_LINKS ) {
		/* translators: %d: number of links. */
		return new \WP_Error( 'too_many_links', sprintf( _n( 'You can add %d link.', 'You can add up to %d links.', MAX_LINKS, 'producerkit' ), MAX_LINKS ) );
	}

	return $links;
}

/**
 * What to show Onsite Spam Guard: everything the customer wrote, and whatever
 * of its own came back under a name it publishes.
 *
 * Links and the names of files go in with the message, so that its limit on
 * links and its list of words cover them too. It has no way to look inside a
 * file. Files\check() is all that does.
 *
 * @param array<string, mixed> $data  As create() takes it.
 * @param string[]             $links
 * @param string[]             $names The names of the files.
 * @return array<string, string>
 */
function spam_fields( array $data, array $links = [], array $names = [] ): array {
	$fields = [
		'content' => implode( "\n", array_filter( [ trim( (string) ( $data['description'] ?? '' ) ), ...$links, ...$names ] ) ),
		'author'  => (string) ( $data['name'] ?? '' ),
		'email'   => (string) ( $data['email'] ?? '' ),
	];

	foreach ( Requests\spam_guard_fields() as $field ) {
		// One that did not come is left out, not sent as blank: a blank trap box
		// is a person, and a missing one is the plugin's to go and find.
		if ( isset( $data[ $field ] ) ) {
			$fields[ $field ] = (string) $data[ $field ];
		}
	}

	return $fields;
}

/* ───────────────────────────────────────────────
 * Read
 * ─────────────────────────────────────────────── */

function get( int $id ): ?array {
	global $wpdb;

	$table = table_name();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

	return $row ?: null;
}

/**
 * Look a commission up by the customer's long-lived token.
 */
function find_by_token( string $token ): ?array {
	global $wpdb;

	if ( '' === $token ) {
		return null;
	}

	$table = table_name();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s", $token ), ARRAY_A );

	return $row ?: null;
}

/**
 * Look a commission up by a quote token that can still be answered.
 *
 * Returns null for one that has expired, or whose quote already has an answer,
 * so the caller cannot accidentally treat a stale accept link as valid.
 */
function find_by_quote_token( string $token ): ?array {
	global $wpdb;

	if ( '' === $token ) {
		return null;
	}

	$table = table_name();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE quote_token = %s", $token ), ARRAY_A );

	if ( ! $row || 'quoted' !== $row['status'] ) {
		return null;
	}

	$expires = (string) ( $row['quote_expires'] ?? '' );
	if ( '' !== $expires && strtotime( $expires ) < time() ) {
		return null;
	}

	return $row;
}

/**
 * Look a commission up by either link its customer may have.
 *
 * For showing it, never for answering a quote: this does not care whether the
 * quote has expired, or already has an answer.
 */
function find_for_customer( string $token ): ?array {
	global $wpdb;

	if ( '' === $token ) {
		return null;
	}

	$table = table_name();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s OR quote_token = %s", $token, $token ), ARRAY_A );

	return $row ?: null;
}

/**
 * List commissions for the admin screen.
 *
 * @param array{status?: string, limit?: int, offset?: int} $args
 * @return array{commissions: array[], total: int}
 */
function list_commissions( array $args = [] ): array {
	global $wpdb;

	$status = (string) ( $args['status'] ?? '' );
	$limit  = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
	$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
	$table  = table_name();

	$filtered = '' !== $status && in_array( $status, valid_statuses(), true );

	/*
	 * Written as two explicit query pairs rather than one with a $where
	 * variable. Building the clause dynamically works, but it hides the
	 * placeholders from static analysis — which is exactly the readability
	 * that makes an injection easy to miss on the next edit.
	 */
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is a $wpdb->prefix identifier, not user input; identifiers cannot be parameterized.
	if ( $filtered ) {
		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status )
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$status,
				$limit,
				$offset
			),
			ARRAY_A
		);
	} else {
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			ARRAY_A
		);
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return [
		'commissions' => array_map( __NAMESPACE__ . '\\to_public', $rows ?: [] ),
		'total'       => $total,
	];
}

/**
 * How many commissions sit at each status.
 *
 * One grouped query. The admin screen previously asked list_commissions() per
 * status just to read its total, which ran a COUNT and then a full SELECT it
 * threw away — about twenty queries to draw a row of filter links.
 *
 * @return array<string, int> Status => count, statuses with none omitted.
 */
function count_by_status(): array {
	global $wpdb;

	$table = table_name();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is an internal identifier and the query takes no user input.
	$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$out = [];
	foreach ( (array) $rows as $row ) {
		$out[ (string) $row['status'] ] = (int) $row['total'];
	}

	return $out;
}

/* ───────────────────────────────────────────────
 * Lifecycle
 * ─────────────────────────────────────────────── */

/**
 * Send a quote: price, an estimated date, and an accept/decline token.
 *
 * @param float|null $deposit      How much of the price to ask for when the quote
 *                                 is accepted, leaving the rest until the piece is
 *                                 finished. Null for all of it, 0 for none.
 * @param string     $deposit_kind 'percent' or 'fixed', as Deposits\split_line() takes it.
 * @param array{scope?: string, revisions?: int|null, usage_rights?: string} $terms
 *                                 What the price covers: what they get, how many
 *                                 rounds of changes, and what they may do with it.
 *                                 Any left out is not mentioned, which is not the
 *                                 same as 0 rounds.
 * @return array|\WP_Error The updated commission, including quote_token.
 */
function send_quote( int $id, float $price, string $estimated_date = '', string $maker_note = '', ?float $deposit = null, string $deposit_kind = 'percent', array $terms = [] ): array|\WP_Error {
	global $wpdb;

	$commission = get( $id );
	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ) );
	}

	if ( ! can_transition( (string) $commission['status'], 'quoted' ) ) {
		return new \WP_Error(
			'invalid_transition',
			/* translators: %s: current commission status. */
			sprintf( __( 'A commission that is %s cannot be quoted.', 'producerkit' ), (string) $commission['status'] )
		);
	}

	if ( $price <= 0 ) {
		return new \WP_Error( 'invalid_price', __( 'A quote needs a price greater than zero.', 'producerkit' ) );
	}

	$deposit = deposit_amount( $price, $deposit, $deposit_kind );
	if ( is_wp_error( $deposit ) ) {
		return $deposit;
	}

	if ( '' !== $estimated_date && ! valid_date( $estimated_date ) ) {
		return new \WP_Error( 'invalid_date', __( 'That estimated date is not a valid date.', 'producerkit' ) );
	}

	$revisions = $terms['revisions'] ?? null;
	if ( null !== $revisions && ( $revisions < 0 || $revisions > 99 ) ) {
		return new \WP_Error( 'invalid_revisions', __( 'Rounds of changes has to be between 0 and 99.', 'producerkit' ) );
	}

	$quote_token = Requests\issue_token();
	$expires     = gmdate( 'Y-m-d H:i:s', time() + ( QUOTE_TTL_DAYS * DAY_IN_SECONDS ) );

	$updated = $wpdb->update(
		table_name(),
		[
			'status'         => 'quoted',
			'quoted_price'   => number_format( $price, 2, '.', '' ),
			'quoted_deposit' => null === $deposit ? null : number_format( $deposit, 2, '.', '' ),
			'estimated_date' => '' !== $estimated_date ? $estimated_date : null,
			'scope'          => sanitize_textarea_field( $terms['scope'] ?? '' ),
			'revisions'      => $revisions,
			'usage_rights'   => sanitize_textarea_field( $terms['usage_rights'] ?? '' ),
			'maker_note'     => sanitize_textarea_field( $maker_note ),
			'quote_token'    => $quote_token,
			'quote_expires'  => $expires,
		],
		[ 'id' => $id ],
		[ '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' ],
		[ '%d' ]
	);

	if ( false === $updated ) {
		return new \WP_Error( 'db_error', __( 'Could not save the quote.', 'producerkit' ) );
	}

	$fresh = to_public( (array) get( $id ), true );

	/**
	 * Fires when a quote is sent to the customer.
	 *
	 * @param array $commission Commission data including the quote token.
	 */
	do_action( 'pkit_commission_quoted', $fresh );

	return $fresh;
}

/**
 * What a quote asks for up front, as money, or null when that is the whole price.
 *
 * Kept as money because that is what the customer agrees to. More than the
 * price is refused here, where a product's deposit is quietly capped: somebody
 * is typing this one for this customer, and 500 for 50 is worth asking about.
 */
function deposit_amount( float $price, ?float $deposit, string $kind ): float|null|\WP_Error {
	if ( null === $deposit ) {
		return null;
	}

	if ( $deposit < 0 || $deposit > ( 'fixed' === $kind ? $price : 100 ) ) {
		return new \WP_Error( 'invalid_deposit', __( 'What you ask for up front has to be between nothing and the full price.', 'producerkit' ) );
	}

	$split = Deposits\split_line(
		$price,
		[
			'mode'  => Deposits\MODE_DEPOSIT,
			'kind'  => $kind,
			'value' => $deposit,
		]
	);

	return Deposits\MODE_FULL === $split['mode'] ? null : $split['due_now'];
}

/**
 * Move a commission to a new status, enforcing the transition table.
 *
 * @param bool $by_customer Whether the customer did this themselves, just now.
 *                          They expect to hear back; one whose answer was
 *                          given over the phone and typed in later does not.
 * @return array|\WP_Error The updated commission.
 */
function set_status( int $id, string $status, bool $by_customer = false ): array|\WP_Error {
	global $wpdb;

	if ( ! in_array( $status, valid_statuses(), true ) ) {
		return new \WP_Error( 'invalid_status', __( 'Unknown commission status.', 'producerkit' ) );
	}

	// Quoting is not a status you can simply set: it needs a price, an
	// estimated date and a fresh token, and send_quote() is the only thing
	// that produces them. Allowing it here left rows marked quoted with a NULL
	// price and an empty token — and since the quote form only renders for a
	// new commission, that state could not be recovered from.
	if ( 'quoted' === $status ) {
		return new \WP_Error(
			'use_send_quote',
			__( 'Send a quote with a price rather than setting the status directly.', 'producerkit' )
		);
	}

	$commission = get( $id );
	if ( null === $commission ) {
		return new \WP_Error( 'not_found', __( 'Commission not found.', 'producerkit' ) );
	}

	$from = (string) $commission['status'];
	if ( $from === $status ) {
		return to_public( $commission );
	}

	if ( ! can_transition( $from, $status ) ) {
		return new \WP_Error(
			'invalid_transition',
			/* translators: 1: current status, 2: requested status. */
			sprintf( __( 'A commission cannot go from %1$s to %2$s.', 'producerkit' ), $from, $status )
		);
	}

	// The quote token stays, but find_by_quote_token() only answers for a
	// commission that is still quoted, so the link cannot be replayed. Wiping
	// it told a customer who had just accepted, and pressed Back or clicked
	// twice, that their link was no longer valid.
	//
	// Naming the old status too means only one of two clicks that arrive
	// together makes the change. Both would otherwise raise an order to pay.
	$updated = $wpdb->update(
		table_name(),
		[ 'status' => $status ],
		[
			'id'     => $id,
			'status' => $from,
		],
		[ '%s' ],
		[ '%d', '%s' ]
	);

	if ( false === $updated ) {
		return new \WP_Error( 'db_error', __( 'Could not update the commission.', 'producerkit' ) );
	}

	if ( 0 === $updated ) {
		return set_status( $id, $status, $by_customer );
	}

	$fresh = to_public( (array) get( $id ) );

	/**
	 * Fires whenever a commission changes status.
	 *
	 * @param array  $commission Public-safe commission data.
	 * @param string $from       Previous status.
	 * @param string $to         New status.
	 */
	do_action( 'pkit_commission_status_changed', $fresh, $from, $status );

	/**
	 * Fires on the specific transition, for notification listeners.
	 *
	 * Note that `pkit_commission_quoted` is NOT emitted here — send_quote()
	 * owns it, and its listeners need the quote token, which to_public()
	 * strips from this payload. Two emitters with different payload shapes
	 * behind one hook name is how the quote email came to build a URL with an
	 * empty token in it.
	 *
	 * @param array $commission  Public-safe commission data.
	 * @param bool  $by_customer Whether the customer did this themselves.
	 */
	do_action( "pkit_commission_{$status}", $fresh, $by_customer );

	return $fresh;
}

/**
 * Attach the catalogue product created for an accepted commission.
 */
function attach_product( int $id, int $product_id ): bool {
	global $wpdb;

	return false !== $wpdb->update(
		table_name(),
		[ 'product_id' => max( 0, $product_id ) ],
		[ 'id' => $id ],
		[ '%d' ],
		[ '%d' ]
	);
}

/* ───────────────────────────────────────────────
 * Helpers
 * ─────────────────────────────────────────────── */

/**
 * Keep a submitted slug only if it names a term that exists.
 *
 * The form offers a select built from the taxonomy, so anything else is either
 * stale or made up, and storing it means showing "live-edge-walnut" to the
 * maker later as though it were the customer's words.
 */
function known_term_slug( mixed $value, string $taxonomy ): string {
	$slug = sanitize_title( (string) $value );

	if ( '' === $slug || ! taxonomy_exists( $taxonomy ) ) {
		return '';
	}

	return get_term_by( 'slug', $slug, $taxonomy ) ? $slug : '';
}

/**
 * The human name for a stored slug, falling back to the slug itself.
 */
function term_label( string $slug, string $taxonomy ): string {
	if ( '' === $slug ) {
		return '';
	}

	$term = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : null;

	return $term instanceof \WP_Term ? $term->name : $slug;
}

function valid_date( string $date ): bool {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return false;
	}

	[ $y, $m, $d ] = array_map( 'intval', explode( '-', $date ) );

	return checkdate( $m, $d, $y );
}

/**
 * Shape a row for output.
 *
 * Drops ip_hash always, and the quote token unless the caller is the one
 * sending it — it is a capability, not a display field.
 *
 * @param array $row
 */
function to_public( array $row, bool $with_quote_token = false ): array {
	// An allowlist, not a denylist. This shapes a row that reaches an
	// unauthenticated caller through show_by_token(), and the table gains
	// columns from outside this module — the WooCommerce module ALTERs in
	// wc_order_id, wc_product_id and settled_at — so anything not named here
	// would leak the moment someone else added it.
	$public = [
		'id',
		'token',
		'name',
		'email',
		'phone',
		'description',
		'product_type',
		'material',
		'budget_range',
		'links',
		'files',
		'deadline',
		'status',
		'quoted_price',
		'quoted_deposit',
		'estimated_date',
		'scope',
		'revisions',
		'usage_rights',
		'maker_note',
		'quote_expires',
		'product_id',
		'created_at',
		'updated_at',
	];

	if ( $with_quote_token ) {
		$public[] = 'quote_token';
	}

	$row = array_intersect_key( $row, array_flip( $public ) );

	$row['id']         = (int) ( $row['id'] ?? 0 );
	$row['product_id'] = (int) ( $row['product_id'] ?? 0 );
	$row['links']      = json_decode( (string) ( $row['links'] ?? '' ), true ) ?: [];
	// What they are, and not where: this can reach the customer.
	$row['files'] = array_map(
		static fn ( array $file ): array => array_intersect_key( $file, array_flip( [ 'name', 'type', 'size' ] ) ),
		Files\of_row( $row )
	);

	$row['scope']        = (string) ( $row['scope'] ?? '' );
	$row['usage_rights'] = (string) ( $row['usage_rights'] ?? '' );
	$row['revisions']    = isset( $row['revisions'] ) ? (int) $row['revisions'] : null;

	foreach ( [ 'quoted_price', 'quoted_deposit' ] as $money ) {
		if ( isset( $row[ $money ] ) ) {
			$row[ $money ] = (float) $row[ $money ];
		}
	}

	return $row;
}
