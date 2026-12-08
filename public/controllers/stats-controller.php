<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A signed, text-free snapshot permits scoring even if the quiz is edited later. */
function qbp_stats_snapshot( $quiz, $settings ) {
	$questions = array();
	foreach ( $quiz->questions as $question ) {
		$answers = array();
		foreach ( $question->answers as $answer ) { $answers[ (string) $answer->answer_id ] = (int) $answer->is_correct; }
		$questions[ (string) $question->id ] = array( 'section' => $question->section_id, 'multi' => (int) $question->is_multiselect, 'answers' => $answers );
	}
	$sections = array();
	foreach ( $quiz->sections as $section ) { $sections[ (string) $section->id ] = array( 'scored' => (int) $section->is_scored, 'threshold' => $section->passing_score ); }
	$data = array( 'quiz' => (int) $quiz->id, 'fingerprint' => qbp_get_quiz_fingerprints( $quiz )['current'], 'questions' => $questions, 'sections' => $sections, 'scored' => (int) $quiz->is_scored, 'mode' => $quiz->scoring_mode, 'threshold' => $quiz->passing_score, 'epoch' => $settings['epoch'], 'issued' => time() );
	$json = wp_json_encode( $data );
	if ( false === $json || count( $questions ) > 200 ) { return ''; }
	$payload = rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' );
	if ( strlen( $payload ) > 40000 ) { return ''; }
	return $payload . '.' . hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
}

function qbp_stats_parse_snapshot( $token, $settings ) {
	if ( ! is_string( $token ) || strlen( $token ) > 100000 || ! preg_match( '/\A([A-Za-z0-9_-]+)\.([a-f0-9]{64})\z/', $token, $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[1], wp_salt( 'auth' ) ), $parts[2] ) ) { return false; }
	$data = json_decode( base64_decode( strtr( $parts[1], '-_', '+/' ), true ), true );
	if ( ! is_array( $data ) || empty( $data['issued'] ) || $data['issued'] > time() + 300 || $data['issued'] < time() - 30 * DAY_IN_SECONDS || empty( $settings['epoch'] ) || ! hash_equals( (string) $settings['epoch'], (string) ( $data['epoch'] ?? '' ) ) || empty( $data['questions'] ) || count( $data['questions'] ) > 200 ) { return false; }
	return $data;
}

/** Exact-set correctness mirrors the existing player, including multiselect. */
function qbp_stats_answer_result( $question, $selected ) {
	if ( ! is_array( $selected ) || ! $selected || count( $selected ) > 100 || count( array_unique( $selected, SORT_REGULAR ) ) !== count( $selected ) ) { return null; }
	$correct = 0;
	foreach ( $question['answers'] as $value ) { $correct += 1 === (int) $value ? 1 : 0; }
	if ( empty( $question['multi'] ) && count( $selected ) !== 1 ) { return null; }
	$all_correct = true;
	foreach ( $selected as $id ) {
		if ( ! is_string( $id ) || ! isset( $question['answers'][ $id ] ) ) { return null; }
		if ( 1 !== (int) $question['answers'][ $id ] ) { $all_correct = false; }
	}
	return $all_correct && count( $selected ) === $correct ? 'correct' : 'incorrect';
}

function qbp_stats_completion_result( $snapshot, $answers ) {
	if ( ! is_array( $answers ) || count( $answers ) !== count( $snapshot['questions'] ) ) { return false; }
	$results = array();
	foreach ( $snapshot['questions'] as $id => $question ) {
		if ( ! isset( $answers[ $id ] ) ) { return false; }
		$result = qbp_stats_answer_result( $question, $answers[ $id ] );
		if ( null === $result ) { return false; }
		$results[ $id ] = $result;
	}
	if ( ! $snapshot['scored'] ) { return 'unscored'; }
	$valid_threshold = function ( $value ) { return null !== $value && preg_match( '/\A(?:[0-9]|[1-9][0-9]|100)\z/', (string) $value ); };
	if ( 'overall' === $snapshot['mode'] ) {
		if ( ! $valid_threshold( $snapshot['threshold'] ) ) { return 'unavailable'; }
		return floor( count( array_filter( $results, function ( $r ) { return 'correct' === $r; } ) ) * 100 / count( $results ) ) >= (int) $snapshot['threshold'] ? 'passed' : 'failed';
	}
	if ( 'per_section' !== $snapshot['mode'] ) { return 'unavailable'; }
	foreach ( $snapshot['questions'] as $q ) { if ( ! isset( $snapshot['sections'][ $q['section'] ] ) ) { return 'unavailable'; } }
	$scored = 0; $passed = true;
	foreach ( $snapshot['sections'] as $id => $section ) {
		if ( ! $section['scored'] ) { continue; }
		++$scored; $total = 0; $correct = 0;
		foreach ( $snapshot['questions'] as $qid => $q ) { if ( (string) $q['section'] === (string) $id ) { ++$total; if ( 'correct' === $results[ $qid ] ) { ++$correct; } } }
		if ( ! $total || ! $valid_threshold( $section['threshold'] ) ) { return 'unavailable'; }
		if ( floor( $correct * 100 / $total ) < (int) $section['threshold'] ) { $passed = false; }
	}
	return ! $scored ? 'unavailable' : ( $passed ? 'passed' : 'failed' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'quizbank-pro/v1', '/events', array( 'methods' => 'POST', 'callback' => 'qbp_stats_receive_events', 'permission_callback' => '__return_true' ) );
} );

function qbp_stats_receive_events( $request ) {
	$settings = qbp_stats_settings();
	if ( empty( $settings['enabled'] ) ) { return new WP_REST_Response( array( 'error' => 'disabled' ), 403 ); }
	$body = $request->get_body();
	if ( strlen( $body ) > 131072 ) { return new WP_REST_Response( array( 'error' => 'too_large' ), 413 ); }
	$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	if ( ! $agent || preg_match( '/bot|crawler|spider|slurp|headless|curl|wget/i', $agent ) ) { return new WP_REST_Response( array( 'error' => 'blocked' ), 403 ); }
	$data = json_decode( $body, true );
	$snapshot = is_array( $data ) ? qbp_stats_parse_snapshot( $data['snapshot'] ?? null, $settings ) : false;
	$events = $data['events'] ?? null;
	if ( ! $snapshot || ! is_array( $events ) || ! count( $events ) || count( $events ) > 10 || ! isset( $data['attempt'] ) || ! is_string( $data['attempt'] ) || ! preg_match( '/\A[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}\z/', $data['attempt'] ) ) { return new WP_REST_Response( array( 'error' => 'invalid' ), 400 ); }
	$validated = array();
	// Snapshot expiry limits retries to 30 days; a shorter retention period applies only while cleanup is enabled.
	$event_age_days = empty( $settings['automatic_cleanup'] ) ? 30 : min( 30, max( 1, (int) $settings['retention_days'] ) );
	foreach ( $events as $event ) {
		if ( ! is_array( $event ) || ! isset( $event['id'], $event['type'], $event['time'] ) || ! is_string( $event['id'] ) || ! preg_match( '/\A[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}\z/', $event['id'] ) || ! is_int( $event['time'] ) || $event['time'] < ( time() - $event_age_days * DAY_IN_SECONDS ) * 1000 || $event['time'] > ( time() + 300 ) * 1000 ) { return new WP_REST_Response( array( 'error' => 'invalid_event' ), 400 ); }
		$type = $event['type']; $question_id = 0; $section = null; $outcome = null;
		if ( 'question_answered' === $type ) {
			$question_id = isset( $event['question'] ) && is_string( $event['question'] ) && ctype_digit( $event['question'] ) ? $event['question'] : '';
			if ( ! isset( $snapshot['questions'][ $question_id ] ) ) { return new WP_REST_Response( array( 'error' => 'invalid_question' ), 400 ); }
			$question = $snapshot['questions'][ $question_id ]; $section = $question['section'];
			$outcome = qbp_stats_answer_result( $question, $event['selected'] ?? null );
			if ( null === $outcome ) { return new WP_REST_Response( array( 'error' => 'invalid_answer' ), 400 ); }
		} elseif ( 'quiz_completed' === $type ) {
			$outcome = qbp_stats_completion_result( $snapshot, $event['answers'] ?? null );
			if ( false === $outcome ) { return new WP_REST_Response( array( 'error' => 'invalid_completion' ), 400 ); }
		} elseif ( 'quiz_started' !== $type ) { return new WP_REST_Response( array( 'error' => 'invalid_type' ), 400 ); }
		$validated[] = array( 'event_uuid' => $event['id'], 'attempt_uuid' => $data['attempt'], 'quiz_id' => (int) $snapshot['quiz'], 'question_id' => (int) $question_id, 'section_id' => $section, 'event_type' => $type, 'outcome' => $outcome, 'quiz_fingerprint' => $snapshot['fingerprint'], 'occurred_at_utc' => gmdate( 'Y-m-d H:i:s', (int) floor( $event['time'] / 1000 ) ), 'received_at_utc' => gmdate( 'Y-m-d H:i:s' ) );
	}
	global $wpdb;
	$budget = $wpdb->prefix . 'qbp_stats_budget'; $window = (int) floor( time() / 60 ); $count = count( $validated ); $limit = max( 10, min( 10000, (int) $settings['events_per_minute'] ) );
	// One atomic conditional update enforces a global limit even across PHP workers.
	$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$budget} SET event_count = IF(window_start = %d, event_count + %d, %d), window_start = %d WHERE id = 1 AND (window_start <> %d OR event_count + %d <= %d)", $window, $count, $count, $window, $window, $count, $limit ) );
	if ( 1 !== $updated ) { return new WP_REST_Response( array( 'error' => 'rate_limited' ), 429 ); }
	// A switch or purge may have occurred while this request was being validated.
	$latest = qbp_stats_settings();
	if ( empty( $latest['enabled'] ) || ! hash_equals( (string) $settings['epoch'], (string) $latest['epoch'] ) ) { return new WP_REST_Response( array( 'error' => 'disabled' ), 403 ); }
	$table = $wpdb->prefix . 'qbp_stat_events'; $accepted = array();
	foreach ( $validated as $row ) {
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (event_uuid, attempt_uuid, quiz_id, question_id, section_id, event_type, outcome, quiz_fingerprint, occurred_at_utc, received_at_utc) VALUES (%s,%s,%d,%d,NULLIF(%d,0),%s,NULLIF(%s,''),%s,%s,%s) ON DUPLICATE KEY UPDATE id = id", $row['event_uuid'], $row['attempt_uuid'], $row['quiz_id'], $row['question_id'], (int) $row['section_id'], $row['event_type'], (string) $row['outcome'], $row['quiz_fingerprint'], $row['occurred_at_utc'], $row['received_at_utc'] ) );
		if ( false !== $result ) { $accepted[] = $row['event_uuid']; }
	}
	return new WP_REST_Response( array( 'accepted' => $accepted ), 200 );
}