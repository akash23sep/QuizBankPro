<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'qbp_save_section_assignments' );

/** Validate the complete, ordered client-side section draft. */
function qbp_parse_sections_draft( $json, $strict = true ) {
	if ( ! is_string( $json ) || strlen( $json ) > 2000000 || '[' !== substr( ltrim( $json ), 0, 1 ) ) {
		return false;
	}
	$sections = json_decode( $json, true );
	if ( ! is_array( $sections ) || ! $sections || array_values( $sections ) !== $sections ) {
		return false;
	}
	$seen_sections = array();
	$seen_questions = array();
	foreach ( $sections as &$section ) {
		if ( ! is_array( $section ) || ! isset( $section['key'], $section['title'], $section['active'], $section['scored'], $section['score'], $section['questions'] ) || ! is_string( $section['key'] ) || ! preg_match( '/\A(?:[1-9][0-9]*|new-[1-9][0-9]*)\z/', $section['key'] ) || isset( $seen_sections[ $section['key'] ] ) || ! is_string( $section['title'] ) || ! is_bool( $section['active'] ) || ! is_bool( $section['scored'] ) || ! is_string( $section['score'] ) || ! is_array( $section['questions'] ) || array_values( $section['questions'] ) !== $section['questions'] ) {
			return false;
		}
		$seen_sections[ $section['key'] ] = true;
		$section['title'] = trim( sanitize_text_field( $section['title'] ) );
		$section['score'] = trim( $section['score'] );
		if ( $strict && ( '' === $section['title'] || mb_strlen( $section['title'], 'UTF-8' ) > 255 || ( $section['scored'] && '' !== $section['score'] && ! preg_match( '/\A0*(?:[0-9]|[1-9][0-9]|100)\z/', $section['score'] ) ) ) ) {
			return false;
		}
		foreach ( $section['questions'] as $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/\A[1-9][0-9]*\z/', $id ) || (string) absint( $id ) !== $id || ( $strict && isset( $seen_questions[ $id ] ) ) ) {
				return false;
			}
			$seen_questions[ $id ] = true;
		}
	}
	unset( $section );
	return $sections;
}

/** Save all section drafts before the WordPress admin sends any output. */
function qbp_save_section_assignments() {
	if ( ! isset( $_POST['qbp_map_action'] ) || 'save_mapping' !== $_POST['qbp_map_action'] ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['qbp_map_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qbp_map_nonce'] ) ), 'qbp_save_map_verify' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'quizbank-pro' ) );
	}
	global $wpdb;
	$quiz_id = isset( $_POST['target_quiz_id'] ) ? absint( $_POST['target_quiz_id'] ) : 0;
	$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'quizbank-pro' !== $page || ! $quiz_id || ! isset( $_GET['manage_mapping'] ) || absint( $_GET['manage_mapping'] ) !== $quiz_id ) {
		wp_die( esc_html__( 'Invalid quiz assignment request.', 'quizbank-pro' ) );
	}
	$raw = isset( $_POST['qbp_sections_json'] ) && is_string( $_POST['qbp_sections_json'] ) ? wp_unslash( $_POST['qbp_sections_json'] ) : '';
	$draft = qbp_parse_sections_draft( $raw );
	$deleted = isset( $_POST['qbp_deleted_sections_json'] ) ? qbp_parse_mapping_ids( wp_unslash( $_POST['qbp_deleted_sections_json'] ) ) : false;
	$revision = isset( $_POST['qbp_mapping_revision'] ) && is_string( $_POST['qbp_mapping_revision'] ) ? wp_unslash( $_POST['qbp_mapping_revision'] ) : '';
	$valid = false !== $draft && false !== $deleted && isset( $_POST['qbp_mapping_ready'] ) && '1' === $_POST['qbp_mapping_ready'] && preg_match( '/\A[a-f0-9]{64}\z/', $revision );
	$quizzes = $wpdb->prefix . 'qbp_quizzes';
	$sections = $wpdb->prefix . 'qbp_quiz_sections';
	$mapping = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$questions = $wpdb->prefix . 'qbp_questions';
	$engines_ok = true;
	foreach ( array( $quizzes, $sections, $mapping ) as $table ) {
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		$engines_ok = $engines_ok && 'innodb' === strtolower( (string) $engine );
	}
	$started = $valid && $engines_ok && false !== $wpdb->query( 'START TRANSACTION' );
	$quiz = $started ? $wpdb->get_row( $wpdb->prepare( "SELECT id, is_scored, scoring_mode FROM {$quizzes} WHERE id = %d FOR UPDATE", $quiz_id ) ) : null;
	$success = (bool) $quiz;
	$section_scoring_enabled = $quiz && (int) $quiz->is_scored && 'per_section' === $quiz->scoring_mode;
	$conflict = false;
	if ( $success ) {
		$current_revision = qbp_get_section_revision( $quiz_id );
		$success = false !== $current_revision;
		if ( $success && ! hash_equals( $revision, $current_revision ) ) {
			$success = false;
			$conflict = true;
		}
	}
	if ( $success ) {
		$existing_sections = $wpdb->get_results( $wpdb->prepare( "SELECT id, is_scored, passing_score FROM {$sections} WHERE quiz_id = %d ORDER BY sort_order, id", $quiz_id ) );
		$success = ! $wpdb->last_error;
		$existing_ids = array();
		$existing_scoring = array();
		foreach ( (array) $existing_sections as $existing_section ) {
			$existing_ids[] = (string) $existing_section->id;
			$existing_scoring[ (string) $existing_section->id ] = $existing_section;
		}
		$submitted_ids = array();
		foreach ( $draft as $section ) {
			if ( 0 !== strpos( $section['key'], 'new-' ) ) {
				$submitted_ids[] = $section['key'];
			}
		}
		// Existing sections must each appear exactly once as retained or explicitly deleted.
		$combined = array_merge( $submitted_ids, $deleted );
		sort( $combined, SORT_STRING );
		sort( $existing_ids, SORT_STRING );
		$success = $success && count( array_unique( $combined ) ) === count( $combined ) && $existing_ids === $combined;
	}
	$old_mappings = array();
	if ( $success ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT question_id, created_at FROM {$mapping} WHERE quiz_id = %d", $quiz_id ) );
		$success = ! $wpdb->last_error;
		foreach ( (array) $rows as $row ) {
			$old_mappings[ (string) $row->question_id ] = $row->created_at;
		}
	}
	$all_ids = array();
	if ( $success ) {
		foreach ( $draft as $section ) {
			$all_ids = array_merge( $all_ids, $section['questions'] );
		}
		foreach ( array_chunk( $all_ids, 200 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, is_active FROM {$questions} WHERE id IN ({$placeholders})", $chunk ) );
			if ( $wpdb->last_error || count( $rows ) !== count( $chunk ) ) {
				$success = false;
				break;
			}
			foreach ( $rows as $row ) {
				if ( ! (int) $row->is_active && ! isset( $old_mappings[ (string) $row->id ] ) ) {
					$success = false;
				}
			}
		}
	}
	$now = current_time( 'mysql', 1 );
	$resolved_ids = array();
	if ( $success ) {
		foreach ( $draft as $index => $section ) {
			$data = array( 'title' => $section['title'], 'is_active' => (int) $section['active'], 'is_scored' => (int) $section['scored'], 'passing_score' => $section['scored'] && '' !== $section['score'] ? (int) $section['score'] : null, 'sort_order' => $index, 'modified_at' => $now );
			if ( ! $section_scoring_enabled ) {
				$previous = isset( $existing_scoring[ $section['key'] ] ) ? $existing_scoring[ $section['key'] ] : null;
				$data['is_scored'] = ! empty( $quiz->is_scored ) && $previous ? (int) $previous->is_scored : 0;
				$data['passing_score'] = ! empty( $quiz->is_scored ) && $previous && null !== $previous->passing_score ? (int) $previous->passing_score : null;
			}
			if ( 0 === strpos( $section['key'], 'new-' ) ) {
				$data['quiz_id'] = $quiz_id;
				$data['created_at'] = $now;
				$success = false !== $wpdb->insert( $sections, $data );
				$id = (int) $wpdb->insert_id;
			} else {
				$id = (int) $section['key'];
				$success = false !== $wpdb->update( $sections, $data, array( 'id' => $id, 'quiz_id' => $quiz_id ) );
			}
			if ( ! $success ) {
				break;
			}
			$resolved_ids[ $section['key'] ] = $id;
		}
	}
	if ( $success ) {
		$success = false !== $wpdb->delete( $mapping, array( 'quiz_id' => $quiz_id ), array( '%d' ) );
	}
	if ( $success ) {
		foreach ( $deleted as $id ) {
			if ( 1 !== $wpdb->delete( $sections, array( 'quiz_id' => $quiz_id, 'id' => (int) $id ), array( '%d', '%d' ) ) ) {
				$success = false;
				break;
			}
		}
	}
	if ( $success ) {
		$order = 0;
		foreach ( $draft as $section ) {
			foreach ( $section['questions'] as $id ) {
				$success = false !== $wpdb->insert( $mapping, array( 'quiz_id' => $quiz_id, 'question_id' => (int) $id, 'section_id' => $resolved_ids[ $section['key'] ], 'sort_order' => $order++, 'created_at' => isset( $old_mappings[ $id ] ) ? $old_mappings[ $id ] : $now ), array( '%d', '%d', '%d', '%d', '%s' ) );
				if ( ! $success ) {
					break 2;
				}
			}
		}
	}
	if ( $success ) {
		$success = false !== $wpdb->query( 'COMMIT' );
	}
	if ( ! $success && $started ) {
		$wpdb->query( 'ROLLBACK' );
	}
	if ( ! $success ) {
		$message = $conflict ? __( 'Quiz scoring, sections, or assignments changed since this page was opened. Reload and apply your changes again.', 'quizbank-pro' ) : __( 'Sections could not be saved. Check the section titles, scores, questions, and database transaction support.', 'quizbank-pro' );
		add_settings_error( 'qbp_messages', 'qbp_map_failed', $message, 'error' );
		return;
	}
	$active = isset( $_POST['qbp_active_section'] ) && is_string( $_POST['qbp_active_section'] ) ? wp_unslash( $_POST['qbp_active_section'] ) : '';
	$selected = isset( $resolved_ids[ $active ] ) ? $resolved_ids[ $active ] : reset( $resolved_ids );
	$token = wp_generate_uuid4();
	set_transient( 'qbp_section_notice_' . get_current_user_id() . '_' . $token, $quiz_id, 5 * MINUTE_IN_SECONDS );
	$url = add_query_arg( array( 'page' => 'quizbank-pro', 'manage_mapping' => $quiz_id, 'section_id' => $selected, 'qbp_section_notice' => $token ), admin_url( 'admin.php' ) );
	wp_safe_redirect( $url );
	exit;
}