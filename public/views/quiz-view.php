<?php
/** Public quiz template. Variables are supplied by the shortcode controller. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$total = count( $quiz->questions );
$quiz_settings = qbp_get_quiz_settings( $quiz );
$show_check_answer_button = $quiz_settings['show_check_answer_button'];
// Sort by persistent IDs so display order does not change the content version.
$fingerprint_questions = array();
foreach ( $quiz->questions as $fingerprint_question ) {
	$fingerprint_answers = array();
	foreach ( $fingerprint_question->answers as $fingerprint_answer ) {
		$fingerprint_answers[] = array( (string) $fingerprint_answer->answer_id, $fingerprint_answer->answer_text, (int) $fingerprint_answer->is_correct );
	}
	usort( $fingerprint_answers, function ( $a, $b ) { return strcmp( $a[0], $b[0] ); } );
	$fingerprint_questions[] = array(
		(string) $fingerprint_question->id,
		$fingerprint_question->question_text,
		$fingerprint_question->question_explanation,
		$fingerprint_question->question_hint,
		$fingerprint_question->question_image,
		$fingerprint_question->section_id,
		(int) $fingerprint_question->is_multiselect,
		$fingerprint_answers,
	);
}
usort( $fingerprint_questions, function ( $a, $b ) { return strcmp( $a[0], $b[0] ); } );
$fingerprint_sections = array();
foreach ( $quiz->sections as $section ) {
	$fingerprint_sections[] = array( (string) $section->id, $section->title, (int) $section->is_scored, null === $section->passing_score ? null : (int) $section->passing_score );
}
usort( $fingerprint_sections, function ( $a, $b ) { return strcmp( $a[0], $b[0] ); } );
$quiz_fingerprint = hash( 'sha256', wp_json_encode( array( $quiz->title, (int) $quiz->is_scored, $quiz->scoring_mode, null === $quiz->passing_score ? null : (int) $quiz->passing_score, $fingerprint_sections, $fingerprint_questions ) ) );
$legacy_fingerprint = $quiz_fingerprint;
$structural_questions = array();
foreach ( $fingerprint_questions as $question_data ) {
	$answers = array();
	foreach ( $question_data[7] as $answer_data ) { $answers[] = array( $answer_data[0], $answer_data[2] ); }
	$structural_questions[] = array( $question_data[0], $question_data[5], $question_data[6], $answers );
}
$structural_sections = array();
foreach ( $fingerprint_sections as $section_data ) { $structural_sections[] = array( $section_data[0], $section_data[2], $section_data[3] ); }
$quiz_fingerprint = hash( 'sha256', wp_json_encode( array( (int) $quiz->is_scored, $quiz->scoring_mode, null === $quiz->passing_score ? null : (int) $quiz->passing_score, $structural_sections, $structural_questions ) ) );
?>
<section class="qbp-quiz" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>" data-user-id="<?php echo esc_attr( get_current_user_id() ); ?>" data-quiz-fingerprint="<?php echo esc_attr( $quiz_fingerprint ); ?>" data-legacy-fingerprint="<?php echo esc_attr( $legacy_fingerprint ); ?>" data-question-order="<?php echo esc_attr( $quiz_settings['question_order'] ); ?>" data-shuffle-answers="<?php echo $quiz_settings['shuffle_answers'] ? '1' : '0'; ?>" data-progress-long="<?php esc_attr_e( 'Question %1$d of %2$d', 'quizbank-pro' ); ?>" data-progress-short="<?php esc_attr_e( 'Q %1$d / %2$d', 'quizbank-pro' ); ?>" data-next-label="<?php esc_attr_e( 'Next', 'quizbank-pro' ); ?>" data-finish-label="<?php esc_attr_e( 'Finish', 'quizbank-pro' ); ?>" data-show-check-answer-button="<?php echo $show_check_answer_button ? '1' : '0'; ?>" aria-label="<?php echo esc_attr( $quiz->title ); ?>">
	<noscript><p class="qbp-quiz__notice"><?php esc_html_e( 'Please enable JavaScript to take this quiz.', 'quizbank-pro' ); ?></p></noscript>
	<div class="qbp-quiz__body" hidden>
		<div class="qbp-quiz__resume" hidden>
			<h3 tabindex="-1"><?php esc_html_e( 'Continue your quiz?', 'quizbank-pro' ); ?></h3>
			<p><?php esc_html_e( 'You have an unfinished attempt. Resume where you left off or restart the quiz.', 'quizbank-pro' ); ?></p>
			<div class="qbp-quiz__resume-actions"><button type="button" class="qbp-button qbp-button--primary" data-action="resume"><?php esc_html_e( 'Resume quiz', 'quizbank-pro' ); ?></button><button type="button" class="qbp-button qbp-button--secondary" data-action="restart-prompt"><?php esc_html_e( 'Restart quiz', 'quizbank-pro' ); ?></button></div>
		</div>
		<?php foreach ( $quiz->questions as $index => $question ) : ?>
			<?php $question_id = $instance_id . '-question-' . $question->id; ?>
			<div class="qbp-question" data-question-id="<?php echo esc_attr( $question->id ); ?>" data-section-id="<?php echo esc_attr( $question->section_id ); ?>" data-correct-count="<?php echo esc_attr( $question->correct_count ); ?>"<?php echo 0 === $index ? '' : ' hidden'; ?>>
				<div class="qbp-question__progress">
					<button type="button" class="qbp-question__grid-toggle" data-action="toggle-grid" aria-expanded="false" aria-controls="<?php echo esc_attr( $instance_id . '-question-grid' ); ?>"><span><span class="qbp-question__progress-long"><?php printf( esc_html__( 'Question %1$d of %2$d', 'quizbank-pro' ), $index + 1, $total ); ?></span><span class="qbp-question__progress-short" aria-hidden="true"><?php printf( esc_html__( 'Q %1$d / %2$d', 'quizbank-pro' ), $index + 1, $total ); ?></span> (<span class="qbp-question__progress-value">0%</span>)</span><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="currentColor"><path d="M7 10l5 5 5-5z"/></svg></button>
				</div>
				<?php if ( 0 === $index ) : ?>
					<div class="qbp-progress-wrap">
						<div class="qbp-question__progress-track" role="list" aria-label="<?php esc_attr_e( 'Question results', 'quizbank-pro' ); ?>" data-unanswered="<?php esc_attr_e( 'Unanswered.', 'quizbank-pro' ); ?>" data-correct="<?php esc_attr_e( 'Correct.', 'quizbank-pro' ); ?>" data-wrong="<?php esc_attr_e( 'Incorrect.', 'quizbank-pro' ); ?>" data-current="<?php esc_attr_e( 'Current question.', 'quizbank-pro' ); ?>" data-available="<?php esc_attr_e( 'Available to answer.', 'quizbank-pro' ); ?>">
							<?php foreach ( $quiz->questions as $segment_index => $segment_question ) : ?>
								<span class="qbp-question__progress-segment<?php echo 0 === $segment_index ? ' is-current' : ''; ?>" role="listitem"><span class="qbp-question__progress-text"><?php printf( esc_html__( 'Question %d:', 'quizbank-pro' ), $segment_index + 1 ); ?> <span class="qbp-question__progress-status"><?php esc_html_e( 'Unanswered.', 'quizbank-pro' ); ?></span> <span class="qbp-question__progress-current"><?php echo 0 === $segment_index ? esc_html__( 'Current question.', 'quizbank-pro' ) : ''; ?></span></span></span>
							<?php endforeach; ?>
						</div>
						<div id="<?php echo esc_attr( $instance_id . '-question-grid' ); ?>" class="qbp-question-grid" aria-label="<?php esc_attr_e( 'Question navigation', 'quizbank-pro' ); ?>" aria-hidden="true" inert>
							<div class="qbp-question-grid__inner">
								<div class="qbp-question-grid__box">
									<div class="qbp-question-grid__items">
										<?php foreach ( $quiz->questions as $grid_index => $grid_question ) : ?>
											<button type="button" class="qbp-question-grid__item<?php echo 0 === $grid_index ? ' is-current' : ''; ?>" data-action="jump-question" data-index="<?php echo esc_attr( $grid_index ); ?>"<?php echo 0 === $grid_index ? ' aria-current="step"' : ' disabled'; ?>><span aria-hidden="true"><?php echo esc_html( $grid_index + 1 ); ?></span><span class="qbp-question__progress-text"><?php printf( esc_html__( 'Question %d:', 'quizbank-pro' ), $grid_index + 1 ); ?> <span class="qbp-question-grid__status"><?php esc_html_e( 'Unanswered.', 'quizbank-pro' ); ?></span> <span class="qbp-question-grid__current"><?php echo 0 === $grid_index ? esc_html__( 'Current question.', 'quizbank-pro' ) : ''; ?></span></span></button>
										<?php endforeach; ?>
									</div>
									<button type="button" class="qbp-question-grid__collapse" data-action="collapse-grid"><?php esc_html_e( 'Collapse', 'quizbank-pro' ); ?></button>
								</div>
							</div>
						</div>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $question->question_image ) ) : ?>
					<img class="qbp-question__image" src="<?php echo esc_url( $question->question_image ); ?>" alt="<?php esc_attr_e( 'Question illustration', 'quizbank-pro' ); ?>" loading="lazy">
				<?php endif; ?>
				<div class="qbp-question__heading" id="<?php echo esc_attr( $question_id ); ?>" tabindex="-1"><?php echo wp_kses_post( $question->question_text ); ?></div>
				<?php if ( isset( $question->section_title ) && '' !== trim( $question->section_title ) ) : ?>
					<div class="qbp-question__topic-row"><span class="qbp-question__topic"><?php echo esc_html( $question->section_title ); ?></span></div>
				<?php endif; ?>
				<fieldset class="qbp-question__answers" aria-labelledby="<?php echo esc_attr( $question_id . ' ' . $question_id . '-instruction' ); ?>">
					<legend><span class="qbp-question__instruction-row"><span id="<?php echo esc_attr( $question_id . '-instruction' ); ?>"><?php if ( $question->is_multiselect && ! $show_check_answer_button ) : ?><?php /* translators: %d: Number of answers to select. */ printf( esc_html( _n( 'Select %d answer', 'Select %d answers', (int) $question->correct_count, 'quizbank-pro' ) ), (int) $question->correct_count ); ?><?php else : ?><?php echo $question->is_multiselect ? esc_html__( 'Select all that apply', 'quizbank-pro' ) : esc_html__( 'Select one answer', 'quizbank-pro' ); ?><?php endif; ?></span><?php if ( 0 === $index ) : ?><a href="#" class="qbp-restart" data-action="restart" aria-disabled="true" tabindex="-1"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5"/></svg><?php esc_html_e( 'Restart Quiz', 'quizbank-pro' ); ?></a><?php endif; ?></span></legend>
					<?php foreach ( $question->answers as $answer ) : ?>
						<label class="qbp-answer" data-correct="<?php echo esc_attr( (int) $answer->is_correct === 1 ? '1' : '0' ); ?>">
							<input type="<?php echo $question->is_multiselect ? 'checkbox' : 'radio'; ?>" name="<?php echo esc_attr( $question_id ); ?>" value="<?php echo esc_attr( $answer->answer_id ); ?>">
							<span class="qbp-answer__text"><?php echo esc_html( $answer->answer_text ); ?></span>
							<span class="qbp-answer__result qbp-answer__result--correct" hidden><?php esc_html_e( 'Correct answer', 'quizbank-pro' ); ?></span>
							<span class="qbp-answer__result qbp-answer__result--wrong" hidden><?php esc_html_e( 'Incorrect choice', 'quizbank-pro' ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<?php if ( ! empty( $question->question_hint ) ) : ?>
					<details class="qbp-question__hint"><summary><svg class="qbp-question__hint-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6m-5 3h4M8.5 14.5a6.5 6.5 0 1 1 7 0c-.9.6-1.5 1.4-1.5 2.5h-4c0-1.1-.6-1.9-1.5-2.5Z"/></svg><span class="qbp-question__hint-show"><?php esc_html_e( 'Show hint', 'quizbank-pro' ); ?></span><span class="qbp-question__hint-hide"><?php esc_html_e( 'Hide hint', 'quizbank-pro' ); ?></span></summary><div class="qbp-question__hint-content"><?php echo wp_kses_post( $question->question_hint ); ?></div></details>
				<?php endif; ?>
				<div class="qbp-question__feedback">
					<p class="qbp-question__feedback-message" role="status" aria-live="polite" data-success="<?php esc_attr_e( 'Correct! Well done.', 'quizbank-pro' ); ?>" data-error="<?php esc_attr_e( 'Not quite. Review the correct answers above.', 'quizbank-pro' ); ?>"></p>
					<?php if ( isset( $question->question_explanation ) && '' !== trim( $question->question_explanation ) ) : ?>
						<div class="qbp-question__explanation" hidden>
							<div class="qbp-question__explanation-title"><svg class="qbp-question__explanation-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg><?php esc_html_e( 'Explanation', 'quizbank-pro' ); ?></div>
							<div class="qbp-question__explanation-content"><?php echo wp_kses_post( $question->question_explanation ); ?></div>
						</div>
					<?php endif; ?>
				</div>
				<div class="qbp-quiz__navigation">
					<button type="button" class="qbp-button qbp-button--secondary" data-action="back"<?php echo 0 === $index ? ' disabled' : ''; ?>><?php esc_html_e( 'Back', 'quizbank-pro' ); ?></button>
					<button type="button" class="qbp-button qbp-button--primary qbp-question__check" data-action="check" disabled<?php echo $show_check_answer_button ? '' : ' hidden'; ?>><?php esc_html_e( 'Check Answer', 'quizbank-pro' ); ?></button>
					<button type="button" class="qbp-button qbp-button--primary" data-action="next" disabled><?php echo $index === $total - 1 ? esc_html__( 'Finish', 'quizbank-pro' ) : esc_html__( 'Next', 'quizbank-pro' ); ?></button>
				</div>
			</div>
		<?php endforeach; ?>
		<div class="qbp-quiz__complete" data-is-scored="<?php echo esc_attr( (int) $quiz->is_scored ); ?>" data-scoring-mode="<?php echo esc_attr( $quiz->scoring_mode ); ?>" data-passing-score="<?php echo esc_attr( $quiz->passing_score ); ?>" data-pass-title="<?php esc_attr_e( 'Congratulations, you passed!', 'quizbank-pro' ); ?>" data-pass-message="<?php esc_attr_e( 'Great work! Your effort has paid off.', 'quizbank-pro' ); ?>" data-fail-title="<?php esc_attr_e( 'Keep going!', 'quizbank-pro' ); ?>" data-fail-message="<?php esc_attr_e( 'Every attempt is a step forward. Review your answers and try again—you can do it!', 'quizbank-pro' ); ?>" data-incomplete-title="<?php esc_attr_e( 'Result unavailable', 'quizbank-pro' ); ?>" data-incomplete-message="<?php esc_attr_e( 'This quiz’s scoring configuration is incomplete. Please contact the quiz administrator.', 'quizbank-pro' ); ?>" data-score-format="<?php esc_attr_e( 'Your score: %1$s%% (%2$s of %3$s correct).', 'quizbank-pro' ); ?>" data-section-score-format="<?php esc_attr_e( 'Score: %1$s%% (%2$s of %3$s correct).', 'quizbank-pro' ); ?>" data-threshold-format="<?php esc_attr_e( 'Passing score: %1$s%%.', 'quizbank-pro' ); ?>" data-passed="<?php esc_attr_e( 'Passed', 'quizbank-pro' ); ?>" data-failed="<?php esc_attr_e( 'Not passed', 'quizbank-pro' ); ?>" data-not-scored="<?php esc_attr_e( 'Not scored', 'quizbank-pro' ); ?>" data-section-incomplete="<?php esc_attr_e( 'Scoring configuration incomplete', 'quizbank-pro' ); ?>" data-no-questions="<?php esc_attr_e( 'No answerable questions.', 'quizbank-pro' ); ?>" data-no-threshold="<?php esc_attr_e( 'Passing score not set.', 'quizbank-pro' ); ?>" hidden>
			<div class="qbp-quiz__complete-icon" aria-hidden="true">&#10003;</div>
			<h3 tabindex="-1"><?php esc_html_e( 'Thank you for taking the quiz!', 'quizbank-pro' ); ?></h3>
			<p class="qbp-quiz__score" hidden></p>
			<p class="qbp-quiz__complete-message"><?php esc_html_e( 'You have reached the end of this quiz.', 'quizbank-pro' ); ?></p>
			<div class="qbp-quiz__section-results" hidden>
				<?php foreach ( $quiz->sections as $section ) : ?>
					<section class="qbp-quiz__section-result" data-section-id="<?php echo esc_attr( $section->id ); ?>" data-scored="<?php echo esc_attr( (int) $section->is_scored ); ?>" data-passing-score="<?php echo esc_attr( $section->passing_score ); ?>">
						<h4><?php echo esc_html( $section->title ); ?></h4>
						<p class="qbp-quiz__section-status"></p>
						<p class="qbp-quiz__section-score"></p>
						<p class="qbp-quiz__section-threshold"></p>
					</section>
				<?php endforeach; ?>
			</div>
			<div class="qbp-quiz__complete-actions">
				<button type="button" class="qbp-button qbp-button--primary" data-action="retake"><?php esc_html_e( 'Retake Quiz', 'quizbank-pro' ); ?></button>
				<button type="button" class="qbp-button qbp-button--secondary" data-action="review"><?php esc_html_e( 'Review Your Answers', 'quizbank-pro' ); ?></button>
				<button type="button" class="qbp-button qbp-button--secondary" data-action="back"><?php esc_html_e( 'Back to last question', 'quizbank-pro' ); ?></button>
			</div>
		</div>
		<dialog class="qbp-restart-dialog" aria-labelledby="<?php echo esc_attr( $instance_id . '-restart-title' ); ?>" aria-describedby="<?php echo esc_attr( $instance_id . '-restart-message' ); ?>">
			<h2 id="<?php echo esc_attr( $instance_id . '-restart-title' ); ?>"><?php esc_html_e( 'Restart quiz?', 'quizbank-pro' ); ?></h2>
			<p id="<?php echo esc_attr( $instance_id . '-restart-message' ); ?>"><?php esc_html_e( 'Your current quiz progress, including saved answers, will be reset. This cannot be undone.', 'quizbank-pro' ); ?></p>
			<div class="qbp-restart-dialog__actions">
				<button type="button" class="qbp-button qbp-button--secondary" data-action="cancel-restart" autofocus><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></button>
				<button type="button" class="qbp-button qbp-button--primary" data-action="confirm-restart"><?php esc_html_e( 'Restart', 'quizbank-pro' ); ?></button>
			</div>
		</dialog>
	</div>
</section>