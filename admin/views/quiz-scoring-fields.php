<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<noscript><p class="description"><?php esc_html_e( 'JavaScript is required to change scoring controls.', 'quizbank-pro' ); ?></p></noscript>
<div class="form-field">
    <label for="quiz_is_scored"><input type="checkbox" name="is_scored" id="quiz_is_scored" value="1" data-existing-quiz="<?php echo $is_edit_mode ? '1' : '0'; ?>" <?php checked( $form_is_scored, 1 ); ?> aria-describedby="quiz_is_scored_description"> <?php esc_html_e( 'Is scored', 'quizbank-pro' ); ?></label>
    <p id="quiz_is_scored_description"><?php esc_html_e( 'Enable scoring to choose how passing scores are configured. Saving an unscored quiz clears its scoring mode and passing score, and permanently clears scoring and passing scores from all sections.', 'quizbank-pro' ); ?></p>
</div>
<div class="form-field">
    <label for="scoring_mode"><?php esc_html_e( 'Scoring mode', 'quizbank-pro' ); ?></label>
    <select name="scoring_mode" id="scoring_mode" aria-describedby="scoring_mode_description" <?php disabled( ! $form_is_scored ); ?> <?php echo $form_is_scored ? 'required' : ''; ?>>
        <option value=""><?php esc_html_e( 'Select a scoring mode', 'quizbank-pro' ); ?></option>
        <option value="overall" <?php selected( $form_scoring_mode, 'overall' ); ?>><?php esc_html_e( 'Overall', 'quizbank-pro' ); ?></option>
        <option value="per_section" <?php selected( $form_scoring_mode, 'per_section' ); ?>><?php esc_html_e( 'Per section', 'quizbank-pro' ); ?></option>
    </select>
    <p id="scoring_mode_description"><?php esc_html_e( 'Overall: set one required passing score for the whole quiz; section scoring controls are unavailable, but saved section settings are preserved. Per section: configure scoring on each section instead; the quiz-level passing score is unavailable.', 'quizbank-pro' ); ?></p>
    <p><?php esc_html_e( 'In Per section mode, learners must pass every active scored section. Unscored and inactive sections do not affect the result. Each active scored section needs a passing score and at least one answerable question; at least one active section must be scored.', 'quizbank-pro' ); ?></p>
</div>
<div class="form-field">
    <label for="passing_score"><?php esc_html_e( 'Passing Score (%)', 'quizbank-pro' ); ?></label>
    <input type="text" inputmode="numeric" pattern="0*(?:[0-9]|[1-9][0-9]|100)" name="passing_score" id="passing_score" value="<?php echo esc_attr( $form_passing_score ); ?>" aria-describedby="passing_score_description" <?php disabled( ! $form_is_scored || 'overall' !== $form_scoring_mode ); ?> <?php echo $form_is_scored && 'overall' === $form_scoring_mode ? 'required' : ''; ?>>
    <p id="passing_score_description"><?php esc_html_e( 'Required for Overall scoring: enter a whole number from 0 to 100. For Per section or an unscored quiz, this field is unavailable.', 'quizbank-pro' ); ?></p>
</div>