<?php
/** Quiz-level settings shared by the admin and public code. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qbp_get_quiz_settings_schema() {
	return array(
		'show_check_answer_button' => array(
			'type'        => 'bool',
			'default'     => false,
			'label'       => __( 'Show Check Answer Button', 'quizbank-pro' ),
			'description' => __( 'When enabled, learners select their answers and click Check Answer. When disabled, answers are checked automatically after one choice for single-select questions or the required number of choices for multi-select questions.', 'quizbank-pro' ),
		),
		'shuffle_answers' => array(
			'type' => 'bool', 'default' => false,
			'label' => __( 'Randomize answer options', 'quizbank-pro' ),
			'description' => __( 'Shuffle answer options once per attempt.', 'quizbank-pro' ),
		),
		'question_order' => array(
			'type' => 'select', 'default' => 'ordered',
			'label' => __( 'Question order', 'quizbank-pro' ),
			'description' => __( 'Randomized order stays the same when a learner resumes an attempt.', 'quizbank-pro' ),
			'options' => array( 'ordered' => __( 'Original order', 'quizbank-pro' ), 'quiz' => __( 'Randomize across quiz', 'quizbank-pro' ), 'section' => __( 'Randomize within sections', 'quizbank-pro' ) ),
		),
	);
}

/** Decode an object without losing unknown nested JSON values. False means invalid data. */
function qbp_decode_quiz_settings( $json ) {
	if ( null === $json ) {
		return new stdClass();
	}
	if ( ! is_string( $json ) ) {
		return false;
	}
	$decoded = json_decode( $json );
	if ( JSON_ERROR_NONE !== json_last_error() || ! ( $decoded instanceof stdClass ) ) {
		return false;
	}
	// Preserve settings saved before the setting was renamed. The new key wins if both exist.
	if ( property_exists( $decoded, 'show_check_answer' ) ) {
		if ( ! property_exists( $decoded, 'show_check_answer_button' ) ) {
			$decoded->show_check_answer_button = $decoded->show_check_answer;
		}
		unset( $decoded->show_check_answer );
	}
	return $decoded;
}

/** Return known, typed values; missing or invalid stored values use schema defaults. */
function qbp_get_quiz_settings( $quiz = null ) {
	$stored = qbp_decode_quiz_settings( is_object( $quiz ) && property_exists( $quiz, 'quiz_settings' ) ? $quiz->quiz_settings : null );
	$values = array();
	foreach ( qbp_get_quiz_settings_schema() as $key => $definition ) {
		$value = false !== $stored && property_exists( $stored, $key ) ? $stored->$key : $definition['default'];
		if ( 'bool' === $definition['type'] && is_bool( $value ) ) {
			$values[ $key ] = $value;
		} elseif ( 'select' === $definition['type'] && is_string( $value ) && isset( $definition['options'][ $value ] ) ) {
			$values[ $key ] = $value;
		} elseif ( 'text' === $definition['type'] && is_string( $value ) ) {
			$values[ $key ] = sanitize_text_field( $value );
		} else {
			$values[ $key ] = $definition['default'];
		}
	}
	return $values;
}

/** Validate a complete, unslashed form submission. Never accept unknown form keys. */
function qbp_sanitize_quiz_settings( $input ) {
	if ( ! is_array( $input ) ) {
		return false;
	}
	$clean = array();
	foreach ( qbp_get_quiz_settings_schema() as $key => $definition ) {
		if ( ! array_key_exists( $key, $input ) || ! is_string( $input[ $key ] ) ) {
			return false;
		}
		if ( 'bool' === $definition['type'] && in_array( $input[ $key ], array( '0', '1' ), true ) ) {
			$clean[ $key ] = '1' === $input[ $key ];
		} elseif ( 'select' === $definition['type'] && isset( $definition['options'][ $input[ $key ] ] ) ) {
			$clean[ $key ] = $input[ $key ];
		} elseif ( 'text' === $definition['type'] ) {
			$clean[ $key ] = sanitize_text_field( $input[ $key ] );
		} else {
			return false;
		}
	}
	return $clean;
}

/** Add the column on active installations, retrying on a later request if it fails. */
function qbp_upgrade_quiz_settings_column() {
	if ( '1' === get_option( 'qbp_quiz_settings_schema_version' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_quizzes';
	$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like( 'quiz_settings' ) ) );
	if ( $wpdb->last_error ) {
		return;
	}
	if ( 'quiz_settings' !== $column ) {
		$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN quiz_settings LONGTEXT DEFAULT NULL" );
		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like( 'quiz_settings' ) ) );
	}
	if ( ! $wpdb->last_error && 'quiz_settings' === $column ) {
		update_option( 'qbp_quiz_settings_schema_version', '1', false );
	}
}
add_action( 'init', 'qbp_upgrade_quiz_settings_column', 0 );