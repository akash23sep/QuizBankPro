<?php
/** Variables supplied by qbp_render_grid_shortcode. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$plugin_settings = qbp_get_plugin_settings();
?>
<div class="qbp-grid qbp-grid--overlay-bar qbp-grid--columns-<?php echo esc_attr( $columns ); ?>" data-storage-enabled="<?php echo $plugin_settings['enable_quiz_storage'] ? '1' : '0'; ?>" data-retention-days="<?php echo esc_attr( $plugin_settings['quiz_storage_retention_days'] ); ?>" data-show-progress="<?php echo $plugin_settings['grid_show_progress'] ? '1' : '0'; ?>" data-show-badges="<?php echo $plugin_settings['grid_show_badges'] ? '1' : '0'; ?>">
	<?php foreach ( $cards as $card ) : ?>
		<?php
		$quiz = $card['quiz'];
		$fingerprints = qbp_get_quiz_fingerprints( $quiz );
		$settings = qbp_get_quiz_settings( $quiz );
		$data = array( 'fingerprint' => $fingerprints['current'], 'legacy' => $fingerprints['legacy'], 'autoCheck' => ! $settings['show_check_answer_button'], 'scored' => (int) $quiz->is_scored, 'mode' => $quiz->scoring_mode, 'threshold' => $quiz->passing_score, 'questions' => array(), 'sections' => array() );
		foreach ( $quiz->questions as $question ) {
			$answers = array();
			foreach ( $question->answers as $answer ) { $answers[] = array( 'id' => (string) $answer->answer_id, 'correct' => 1 === (int) $answer->is_correct ); }
			$data['questions'][] = array( 'id' => (string) $question->id, 'section' => $question->section_id, 'multi' => (bool) $question->is_multiselect, 'answers' => $answers );
		}
		foreach ( $quiz->sections as $section ) { $data['sections'][] = array( 'id' => (string) $section->id, 'scored' => (int) $section->is_scored, 'threshold' => $section->passing_score ); }
		?>
		<article class="qbp-grid-card" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>" data-user-id="<?php echo esc_attr( get_current_user_id() ); ?>" data-quiz="<?php echo esc_attr( wp_json_encode( $data ) ); ?>" data-in-progress="<?php esc_attr_e( 'In progress', 'quizbank-pro' ); ?>" data-passed="<?php esc_attr_e( 'Passed', 'quizbank-pro' ); ?>" data-failed="<?php esc_attr_e( 'Not passed', 'quizbank-pro' ); ?>" data-completed="<?php esc_attr_e( 'Completed', 'quizbank-pro' ); ?>" data-unavailable="<?php esc_attr_e( 'Result unavailable', 'quizbank-pro' ); ?>" data-progress-format="<?php esc_attr_e( '%1$d of %2$d questions answered', 'quizbank-pro' ); ?>">
			<a class="qbp-grid-card__link" href="<?php echo esc_url( $card['url'] ); ?>">
				<div class="qbp-grid-card__image">
					<?php if ( ! empty( $card['image'] ) ) : ?><img src="<?php echo esc_url( $card['image'] ); ?>" alt="" loading="lazy"><?php else : ?><span class="qbp-grid-card__placeholder" aria-hidden="true">&#9638;</span><?php endif; ?>
					<span class="qbp-grid-card__status" hidden><span aria-hidden="true"></span><span class="qbp-grid-card__sr"></span></span>
				</div>
				<div class="qbp-grid-card__content">
					<div class="qbp-grid-card__meta"><span><?php printf( esc_html( _n( '%d Question', '%d Questions', count( $quiz->questions ), 'quizbank-pro' ) ), count( $quiz->questions ) ); ?></span><span class="qbp-grid-card__progress" hidden><span class="qbp-grid-card__segments" aria-hidden="true"></span><span class="qbp-grid-card__sr qbp-grid-card__progress-label"></span></span></div>
					<h3 class="qbp-grid-card__title"><?php echo esc_html( $quiz->title ); ?></h3>
				</div>
			</a>
		</article>
	<?php endforeach; ?>
</div>