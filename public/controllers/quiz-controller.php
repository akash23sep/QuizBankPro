<?php
/** Fetch data for the public quiz. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qbp_get_public_quiz( $quiz_id ) {
	global $wpdb;
	$quizzes   = $wpdb->prefix . 'qbp_quizzes';
	$mapping   = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$questions = $wpdb->prefix . 'qbp_questions';
	$answers   = $wpdb->prefix . 'qbp_answers';
	$sections  = $wpdb->prefix . 'qbp_quiz_sections';

	$quiz = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, is_scored, scoring_mode, passing_score, is_active, quiz_settings FROM {$quizzes} WHERE id = %d", $quiz_id ) );
	if ( ! $quiz || 1 !== (int) $quiz->is_active ) {
		return null;
	}

	$quiz->sections = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, is_scored, passing_score FROM {$sections} WHERE quiz_id = %d AND is_active = 1 ORDER BY sort_order, id", $quiz_id ) );
	if ( $wpdb->last_error ) {
		return null;
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT q.id AS question_id, q.question_text, q.question_explanation, q.question_hint, q.question_image, q.is_multiselect, s.id AS section_id, s.title AS section_title,
			 a.id AS answer_id, a.answer_text, a.is_correct
			 FROM {$mapping} m
			 INNER JOIN {$questions} q ON q.id = m.question_id AND q.is_active = 1
			 LEFT JOIN {$sections} s ON s.id = m.section_id AND s.quiz_id = m.quiz_id
			 INNER JOIN {$answers} a ON a.question_id = q.id AND a.is_active = 1
			 WHERE m.quiz_id = %d AND (m.section_id IS NULL OR s.is_active = 1)
			 ORDER BY m.sort_order ASC, q.id ASC, a.sort_order ASC, a.id ASC",
			$quiz_id
		)
	);
	if ( $wpdb->last_error ) {
		return null;
	}

	$grouped      = array();
	$seen_answers = array();
	foreach ( (array) $rows as $row ) {
		$id = (int) $row->question_id;
		if ( ! isset( $grouped[ $id ] ) ) {
			$grouped[ $id ] = (object) array(
				'id'            => $id,
				'question_text'  => $row->question_text,
				'section_id'    => null === $row->section_id ? null : (string) $row->section_id,
				'section_title' => $row->section_title,
				'question_explanation' => $row->question_explanation,
				'question_hint'  => $row->question_hint,
				'question_image' => $row->question_image,
				'is_multiselect' => (int) $row->is_multiselect,
				'correct_count'  => 0,
				'answers'        => array(),
			);
			$seen_answers[ $id ] = array();
		}
		$answer_id = (int) $row->answer_id;
		if ( isset( $seen_answers[ $id ][ $answer_id ] ) ) {
			continue;
		}
		$seen_answers[ $id ][ $answer_id ] = true;
		$grouped[ $id ]->answers[] = $row;
		$grouped[ $id ]->correct_count += (int) ( 1 === (int) $row->is_correct );
	}

	// An unanswerable question must not trap visitors in the quiz.
	$quiz->questions = array_values(
		array_filter(
			$grouped,
			function ( $question ) {
				return count( $question->answers ) >= 2 && $question->correct_count > 0;
			}
		)
	);
	return $quiz;
}