<?php
/**
 * Questions for one kind of job.
 *
 * "Size, colors, how it will be used" gets a maker most of the way to a quote
 * for a print. It gets nobody near one for a website, which turns on how many
 * pages there are and who is going to build it. So a product type can have
 * questions of its own, and the form asks them once that type is chosen.
 *
 * Which ones is for the trade to say, so they come in by filter, and with the
 * producer-profiles module off there are none. Each answer is kept beside the
 * question as it was asked. The questions can be reworded, and the trade
 * changed, without changing what somebody said.
 */

declare(strict_types=1);

namespace ProducerKit\Commissions\Questions;

use ProducerKit\Commissions\Store;

defined( 'ABSPATH' ) || exit;

/**
 * How a question is answered: on a line, in a box, with a web address, or by
 * choosing one or any of its options.
 */
const KINDS = [ 'text', 'long', 'address', 'one', 'any' ];

/** The most characters kept of an answer, by kind. */
const LIMITS = [
	'text'    => 200,
	'long'    => 2000,
	'address' => 500,
];

/**
 * The questions for each product type that has some and is there to choose.
 *
 * @return array<string, array{heading: string, questions: array<string, array>, budgets: int[], material: bool}>
 */
function sets(): array {
	/**
	 * Filters the questions asked about some kinds of request.
	 *
	 * Keyed by product type slug. Each has:
	 *   heading   What the questions are about.
	 *   questions Key => label, kind (see KINDS), and, where they apply, hint
	 *             and options (value => label). The key is kept with the answer.
	 *   budgets   Whole amounts that divide its budget ranges. Left out, it
	 *             gets the usual ones.
	 *   material  False when asking about materials makes no sense for it.
	 *
	 * @param array<string, array> $sets
	 */
	$sets = (array) apply_filters( 'pkit_commission_questions', [] );
	$out  = [];

	foreach ( $sets as $type => $set ) {
		$questions = is_array( $set ) ? questions_in( (array) ( $set['questions'] ?? [] ) ) : [];

		if ( ! $questions || '' === Store\known_term_slug( $type, 'pkit_product_type' ) ) {
			continue;
		}

		$out[ (string) $type ] = [
			'heading'   => (string) ( $set['heading'] ?? '' ),
			'questions' => $questions,
			'budgets'   => (array) ( $set['budgets'] ?? [] ),
			'material'  => (bool) ( $set['material'] ?? true ),
		];
	}

	return $out;
}

/** @return array<string, array{label: string, kind: string, hint: string, options: array<string, string>}> */
function questions_in( array $questions ): array {
	$out = [];

	foreach ( $questions as $key => $question ) {
		if ( ! is_array( $question ) || '' === (string) ( $question['label'] ?? '' ) ) {
			continue;
		}

		$kind = (string) ( $question['kind'] ?? '' );

		$out[ (string) $key ] = [
			'label'   => (string) $question['label'],
			'kind'    => in_array( $kind, KINDS, true ) ? $kind : 'text',
			'hint'    => (string) ( $question['hint'] ?? '' ),
			'options' => (array) ( $question['options'] ?? [] ),
		];
	}

	return $out;
}

/* ── Reading the answers ──────────────────────────────────── */

/**
 * What was said to the questions for a type, without any left blank.
 *
 * @param string $type Product type slug.
 * @param mixed  $sent Question key => answer, as it arrived.
 * @return array<int, array{key: string, question: string, answer: string}>
 */
function read( string $type, mixed $sent ): array {
	$questions = sets()[ $type ]['questions'] ?? [];
	$answers   = [];

	foreach ( is_array( $sent ) ? $questions : [] as $key => $question ) {
		$answer = answer( $question, $sent[ $key ] ?? '' );

		if ( '' !== $answer ) {
			$answers[] = [
				'key'      => $key,
				'question' => $question['label'],
				'answer'   => $answer,
			];
		}
	}

	return $answers;
}

/** One answer in words, or '' for none. */
function answer( array $question, mixed $sent ): string {
	$kind = $question['kind'];

	if ( 'any' === $kind ) {
		$chosen = array_filter( (array) $sent, 'is_string' );

		return implode( ', ', array_intersect_key( $question['options'], array_flip( $chosen ) ) );
	}

	if ( ! is_string( $sent ) ) {
		return '';
	}

	if ( 'one' === $kind ) {
		return (string) ( $question['options'][ $sent ] ?? '' );
	}

	$said = trim( 'long' === $kind ? sanitize_textarea_field( $sent ) : sanitize_text_field( $sent ) );
	$said = mb_substr( $said, 0, LIMITS[ $kind ] );

	// "We only have a Facebook page" is an answer too, so what isn't an
	// address is kept as it is.
	return 'address' === $kind ? ( address_in( $said ) ?: $said ) : $said;
}

/** The web address somebody typed, in full, or '' when it isn't one. */
function address_in( string $said ): string {
	$links = Store\parse_links( $said );

	return is_array( $links ) && 1 === count( $links ) ? $links[0] : '';
}

/**
 * The answers as label => words, for a list of what was asked for.
 *
 * @return array<string, string>
 */
function rows( array $commission ): array {
	return array_column( (array) ( $commission['answers'] ?? [] ), 'answer', 'question' );
}

/* ── Asking them ──────────────────────────────────────────── */

/**
 * The questions for one type, held back until the form's script finds that
 * type chosen. Disabled as well as hidden, or they would be sent anyway.
 *
 * @param string $type Product type slug.
 * @param array  $set  One of sets().
 * @param string $uid  Starts every id, so that two forms can share a page.
 */
function render( string $type, array $set, string $uid ): void {
	?>
	<fieldset class="pkit-commission-form__questions" data-for-type="<?php echo esc_attr( $type ); ?>" hidden disabled>
		<?php if ( '' !== $set['heading'] ) : ?>
			<legend class="pkit-commission-form__legend"><?php echo esc_html( $set['heading'] ); ?></legend>
		<?php endif; ?>

		<?php
		foreach ( $set['questions'] as $key => $question ) {
			render_question( $question, "answers[{$key}]", "{$uid}-{$type}-{$key}" );
		}
		?>
	</fieldset>
	<?php
}

function render_question( array $question, string $name, string $id ): void {
	$kind  = $question['kind'];
	$hint  = '' === $question['hint'] ? '' : "{$id}-hint";
	$group = 'any' === $kind;
	?>
	<div class="pkit-commission-form__field"<?php echo $group ? ' role="group" aria-labelledby="' . esc_attr( $id ) . '-label"' : ''; ?>>
		<?php if ( $group ) : ?>
			<span class="pkit-commission-form__label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $question['label'] ); ?></span>
			<span class="pkit-commission-form__options">
				<?php foreach ( $question['options'] as $value => $label ) : ?>
					<label class="pkit-commission-form__option">
						<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( (string) $value ); ?>">
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</span>
		<?php else : ?>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $question['label'] ); ?></label>
			<?php if ( 'one' === $kind ) : ?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<option value=""><?php esc_html_e( '— Choose one —', 'producerkit' ); ?></option>
					<?php foreach ( $question['options'] as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( 'long' === $kind ) : ?>
				<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" maxlength="<?php echo esc_attr( (string) LIMITS[ $kind ] ); ?>"<?php echo $hint ? ' aria-describedby="' . esc_attr( $hint ) . '"' : ''; ?>></textarea>
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="<?php echo esc_attr( (string) LIMITS[ $kind ] ); ?>"<?php echo 'address' === $kind ? ' inputmode="url" autocapitalize="none" spellcheck="false"' : ''; ?><?php echo $hint ? ' aria-describedby="' . esc_attr( $hint ) . '"' : ''; ?>>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $hint ) : ?>
			<span class="pkit-commission-form__hint" id="<?php echo esc_attr( $hint ); ?>"><?php echo esc_html( $question['hint'] ); ?></span>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * What the editor says about them, since the form there is only a summary.
 *
 * @return array<int, array{type: string, questions: string[]}>
 */
function for_editor(): array {
	$out = [];

	foreach ( sets() as $type => $set ) {
		$out[] = [
			'type'      => Store\term_label( $type, 'pkit_product_type' ),
			'questions' => array_column( $set['questions'], 'label' ),
		];
	}

	return $out;
}
