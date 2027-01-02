<?php
/**
 * Commission Request Form — server render.
 *
 * A plain server-rendered form with a small viewScript that POSTs it, as a
 * form, to producerkit/v1/commissions. Deliberately not on the Interactivity API, unlike the
 * pre-order form: that one has to keep a live basket of products and
 * quantities in sync, whereas this is one submission with no intermediate
 * state, and a form element plus fetch says so more clearly.
 *
 * The type and material selects are populated from the taxonomies the active
 * producer profile switched on, so a woodworker's customers pick a Wood
 * Species and a beekeeper's pick a Floral Source without any configuration.
 * A type with questions of its own has them printed here and held back; the
 * script brings them out when that type is chosen.
 *
 * @var array    $attributes
 * @var string   $content
 * @var WP_Block $block
 */

declare(strict_types=1);

use ProducerKit\Commissions\Budgets;
use ProducerKit\Commissions\Files;
use ProducerKit\Commissions\Questions;
use ProducerKit\Commissions\Vocabulary;

defined( 'ABSPATH' ) || exit;

if ( ! \ProducerKit\is_module_active( 'commissions' ) ) {
	if ( current_user_can( 'edit_posts' ) ) {
		echo '<p class="pkit-commission-form__notice">'
			. esc_html__( 'The Commissions module is turned off, so this form is not shown to visitors.', 'producerkit' )
			. '</p>';
	}
	return;
}

$heading = (string) ( $attributes['heading'] ?? '' );
$intro   = (string) ( $attributes['intro'] ?? '' );
$budget  = ! empty( $attributes['showBudget'] );
$dead    = ! empty( $attributes['showDeadline'] );
$links   = ! empty( $attributes['showLinks'] );
$uid     = wp_unique_id( 'pkit-commission-' );

/**
 * Terms for one of the profile-driven selects, or an empty list when the
 * active profile does not use that taxonomy.
 *
 * @return WP_Term[]
 */
$terms_for = static function ( string $taxonomy ): array {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return [];
	}

	$terms = get_terms(
		[
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => 200,
		]
	);

	return is_wp_error( $terms ) ? [] : $terms;
};

$types     = $terms_for( 'pkit_product_type' );
$materials = $terms_for( 'pkit_material' );

$material_label = $materials && taxonomy_exists( 'pkit_material' )
	? get_taxonomy( 'pkit_material' )->labels->singular_name
	: '';

$sets = Questions\sets();
// Types it makes no sense to ask about a material for.
$no_material = array_keys( array_filter( $sets, static fn ( array $set ): bool => ! $set['material'] ) );

// Each type's budget ranges, with the usual ones under ''. As pairs, because a
// script reading an object puts keys that are numbers first.
$ranges = [];
if ( $budget ) {
	$pairs = static fn ( array $of ): array => array_map( null, array_map( 'strval', array_keys( $of ) ), array_values( $of ) );

	$ranges[''] = $pairs( Budgets\ranges() );
	foreach ( array_keys( $sets ) as $type ) {
		$own = $pairs( Budgets\ranges( $type ) );
		if ( $own !== $ranges[''] ) {
			$ranges[ $type ] = $own;
		}
	}
}

$limits = Files\limits();
// Not on a server that has uploads switched off, whatever the block says.
$files = ! empty( $attributes['showFiles'] ) && $limits['bytes'] > 0;
$body  = Files\body_limit();

// What the script says, worded here so that it can be translated.
$messages = [
	'sending' => __( 'Sending…', 'producerkit' ),
	'thanks'  => __( 'Thank you — your request is in. We will be in touch with a quote.', 'producerkit' ),
	'failed'  => __( 'Something went wrong. Please try again.', 'producerkit' ),
	'offline' => __( 'Could not reach the site. Please check your connection and try again.', 'producerkit' ),
	'tooMuch' => __( 'That is too much to send at once. Please send fewer files, or a link to them.', 'producerkit' ),
];

if ( $files ) {
	// The server's own wording, so that a file is refused in the same words
	// whichever of the two notices. %s is for the file's name.
	$messages += [
		'tooMany'   => Files\too_many( $limits['count'] ),
		'tooBig'    => Files\too_big( '%s', $limits['bytes'] ),
		'wrongType' => Files\wrong_type( '%s' ),
	];
}

$file_rules = [
	'count' => $limits['count'],
	'bytes' => $limits['bytes'],
	// With room left for the words. 0 is no limit.
	'total' => $body > 0 ? max( 1, $body - 100 * KB_IN_BYTES ) : 0,
];

$wrapper = get_block_wrapper_attributes( [ 'class' => 'pkit-commission-form' ] );
?>
<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns escaped HTML. Not wp_kses_data(): that treats an attribute string as content and double-encodes any & in it. */ ?>
<div <?php echo $wrapper; ?>
	data-pkit-commission-form
	data-endpoint="<?php echo esc_url( rest_url( 'producerkit/v1/commissions' ) ); ?>"
	data-messages="<?php echo esc_attr( (string) wp_json_encode( $messages ) ); ?>">

	<?php if ( '' !== $heading ) : ?>
		<h2 class="pkit-commission-form__heading"><?php echo esc_html( $heading ); ?></h2>
	<?php endif; ?>

	<?php if ( '' !== $intro ) : ?>
		<p class="pkit-commission-form__intro"><?php echo esc_html( $intro ); ?></p>
	<?php endif; ?>

	<form class="pkit-commission-form__form" novalidate>
		<p class="pkit-commission-form__field">
			<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Your name', 'producerkit' ); ?> <span aria-hidden="true">*</span></label>
			<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" name="name" required autocomplete="name">
		</p>

		<p class="pkit-commission-form__field">
			<label for="<?php echo esc_attr( $uid ); ?>-email"><?php esc_html_e( 'Email', 'producerkit' ); ?> <span aria-hidden="true">*</span></label>
			<input type="email" id="<?php echo esc_attr( $uid ); ?>-email" name="email" required autocomplete="email">
			<span class="pkit-commission-form__hint"><?php esc_html_e( 'We send your quote here.', 'producerkit' ); ?></span>
		</p>

		<p class="pkit-commission-form__field">
			<label for="<?php echo esc_attr( $uid ); ?>-phone"><?php esc_html_e( 'Phone (optional)', 'producerkit' ); ?></label>
			<input type="tel" id="<?php echo esc_attr( $uid ); ?>-phone" name="phone" autocomplete="tel">
		</p>

		<?php if ( $types ) : ?>
			<p class="pkit-commission-form__field">
				<label for="<?php echo esc_attr( $uid ); ?>-type">
					<?php
					/* translators: %s: this trade's word for a commission, lowercase singular, e.g. "project". */
					echo esc_html( sprintf( __( 'Type of %s', 'producerkit' ), Vocabulary\singular_lower() ) );
					?>
				</label>
				<select id="<?php echo esc_attr( $uid ); ?>-type" name="product_type">
					<option value=""><?php esc_html_e( '— No preference —', 'producerkit' ); ?></option>
					<?php foreach ( $types as $term ) : ?>
						<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>

		<?php if ( $materials ) : ?>
			<p class="pkit-commission-form__field"<?php echo $no_material ? ' data-not-for-type="' . esc_attr( implode( ' ', $no_material ) ) . '"' : ''; ?>>
				<label for="<?php echo esc_attr( $uid ); ?>-material"><?php echo esc_html( $material_label ); ?></label>
				<select id="<?php echo esc_attr( $uid ); ?>-material" name="material">
					<option value=""><?php esc_html_e( '— No preference —', 'producerkit' ); ?></option>
					<?php foreach ( $materials as $term ) : ?>
						<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>

		<?php
		foreach ( $sets as $type => $set ) {
			Questions\render( (string) $type, $set, $uid );
		}
		?>

		<p class="pkit-commission-form__field">
			<label for="<?php echo esc_attr( $uid ); ?>-description"><?php esc_html_e( 'What would you like made?', 'producerkit' ); ?> <span aria-hidden="true">*</span></label>
			<textarea id="<?php echo esc_attr( $uid ); ?>-description" name="description" rows="5" required
				placeholder="<?php esc_attr_e( 'Size, colors, how it will be used, anything it has to match…', 'producerkit' ); ?>"></textarea>
		</p>

		<?php if ( $links ) : ?>
			<p class="pkit-commission-form__field">
				<label for="<?php echo esc_attr( $uid ); ?>-links"><?php esc_html_e( 'Links (optional)', 'producerkit' ); ?></label>
				<textarea id="<?php echo esc_attr( $uid ); ?>-links" name="links" rows="3" inputmode="url" autocapitalize="none" spellcheck="false"
					aria-describedby="<?php echo esc_attr( $uid ); ?>-links-hint"></textarea>
				<span class="pkit-commission-form__hint" id="<?php echo esc_attr( $uid ); ?>-links-hint"><?php esc_html_e( 'Your website, something you like, or a shared folder. Put each one on its own line.', 'producerkit' ); ?></span>
			</p>
		<?php endif; ?>

		<?php if ( $files ) : ?>
			<p class="pkit-commission-form__field">
				<label for="<?php echo esc_attr( $uid ); ?>-files"><?php esc_html_e( 'Files (optional)', 'producerkit' ); ?></label>
				<input type="file" id="<?php echo esc_attr( $uid ); ?>-files" name="files[]" multiple
					accept="<?php echo esc_attr( Files\accept() ); ?>"
					data-rules="<?php echo esc_attr( (string) wp_json_encode( $file_rules ) ); ?>"
					aria-describedby="<?php echo esc_attr( $uid ); ?>-files-hint">
				<span class="pkit-commission-form__hint" id="<?php echo esc_attr( $uid ); ?>-files-hint">
					<?php
					printf(
						/* translators: 1: kinds of file, e.g. "JPG, PNG, PDF", 2: number of files, 3: a size, e.g. "10 MB". */
						esc_html__( '%1$s. Up to %2$d files of %3$s each. Only we can see them.', 'producerkit' ),
						esc_html( Files\kinds() ),
						(int) $limits['count'],
						esc_html( (string) size_format( $limits['bytes'] ) )
					);
					?>
				</span>
				<input type="hidden" name="files_key" value="<?php echo esc_attr( Files\form_key() ); ?>">
			</p>
		<?php endif; ?>

		<?php if ( $budget ) : ?>
			<p class="pkit-commission-form__field">
				<label for="<?php echo esc_attr( $uid ); ?>-budget"><?php esc_html_e( 'Budget', 'producerkit' ); ?></label>
				<select id="<?php echo esc_attr( $uid ); ?>-budget" name="budget_range"<?php echo count( $ranges ) > 1 ? ' data-ranges="' . esc_attr( (string) wp_json_encode( $ranges ) ) . '"' : ''; ?>>
					<option value=""><?php esc_html_e( '— Prefer not to say —', 'producerkit' ); ?></option>
					<?php foreach ( $ranges[''] as [ $value, $label ] ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>

		<?php if ( $dead ) : ?>
			<p class="pkit-commission-form__field">
				<label for="<?php echo esc_attr( $uid ); ?>-deadline"><?php esc_html_e( 'Needed by (optional)', 'producerkit' ); ?></label>
				<input type="date" id="<?php echo esc_attr( $uid ); ?>-deadline" name="deadline"
					min="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
			</p>
		<?php endif; ?>

		<?php
		/*
		 * Honeypot. Hidden from people with CSS and from screen readers with
		 * aria-hidden + tabindex, so only a bot filling every input trips it.
		 */
		?>
		<p class="pkit-commission-form__hp" aria-hidden="true">
			<label for="<?php echo esc_attr( $uid ); ?>-website"><?php esc_html_e( 'Website', 'producerkit' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $uid ); ?>-website" name="website" tabindex="-1" autocomplete="off">
		</p>

		<?php \ProducerKit\Core\Requests\print_spam_guard_fields(); ?>

		<p class="pkit-commission-form__actions">
			<button type="submit" class="pkit-commission-form__submit wp-element-button">
				<?php esc_html_e( 'Send request', 'producerkit' ); ?>
			</button>
		</p>
	</form>

	<?php /* Outside the form, which goes once the request is in. This is what is left. */ ?>
	<p class="pkit-commission-form__message" role="status" aria-live="polite" tabindex="-1"></p>
</div>
