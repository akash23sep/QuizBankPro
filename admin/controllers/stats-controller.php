<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Upgrade without requiring the plugin to be reactivated. */
function qbp_upgrade_stat_events_table() {
	if ( '2' === get_option( 'qbp_stat_events_schema_version' ) ) {
		return;
	}
	global $wpdb;
	require_once dirname( dirname( __DIR__ ) ) . '/schema.php';
	qbp_create_stat_events_table();
	$table = $wpdb->prefix . 'qbp_stat_events';
	$columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 );
	$required = array( 'id', 'event_uuid', 'attempt_uuid', 'quiz_id', 'question_id', 'section_id', 'event_type', 'outcome', 'quiz_fingerprint', 'occurred_at_utc', 'received_at_utc' );
	if ( $wpdb->last_error || ! is_array( $columns ) || ! empty( array_diff( $required, $columns ) ) ) {
		return;
	}
	$indexes = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A );
	$index_columns = array();
	$unique_indexes = array();
	foreach ( (array) $indexes as $index ) {
		$index_columns[ $index['Key_name'] ][ (int) $index['Seq_in_index'] ] = $index['Column_name'];
		$unique_indexes[ $index['Key_name'] ] = 0 === (int) $index['Non_unique'];
	}
	if ( ! $wpdb->last_error && ! empty( $unique_indexes['event_uuid'] ) && ! empty( $unique_indexes['attempt_event_question'] ) && isset( $index_columns['event_uuid'], $index_columns['attempt_event_question'] ) && array_values( $index_columns['event_uuid'] ) === array( 'event_uuid' ) && array_values( $index_columns['attempt_event_question'] ) === array( 'attempt_uuid', 'event_type', 'question_id' ) ) {
		$budget = $wpdb->prefix . 'qbp_stats_budget';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $budget ) );
		if ( ! $wpdb->last_error && 1 === (int) $exists ) {
			update_option( 'qbp_stat_events_schema_version', '2', false );
		}
	}
}
add_action( 'init', 'qbp_upgrade_stat_events_table', 0 );

/** Stats settings are separate from quiz progress and the general settings form. */
function qbp_stats_settings() {
	// Default to the previous automatic-cleanup behavior for existing installations.
	$defaults = array( 'enabled' => false, 'mode' => 'answer', 'batch_size' => 5, 'events_per_minute' => 300, 'retention_days' => 90, 'epoch' => '', 'automatic_cleanup' => true );
	global $wpdb;
	// Read the authoritative row, bypassing an object cache that may lag a setting change.
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'qbp_stats_settings' ) );
	$value = null === $value ? array() : maybe_unserialize( $value );
	return wp_parse_args( is_array( $value ) ? $value : array(), $defaults );
}

/** Validate active controls only, preserving values of disabled controls. */
function qbp_sanitize_stats_settings( $input, $old ) {
	if ( ! is_array( $input ) || ! is_array( $old ) ) {
		return false;
	}
	foreach ( array( 'enabled', 'automatic_cleanup' ) as $key ) {
		if ( isset( $input[ $key ] ) && ( ! is_string( $input[ $key ] ) || '1' !== $input[ $key ] ) ) {
			return false;
		}
	}
	$enabled = isset( $input['enabled'] );
	$automatic_cleanup = isset( $input['automatic_cleanup'] );
	$mode = $old['mode'];
	$batch = (int) $old['batch_size'];
	$retention = (int) $old['retention_days'];
	if ( $enabled ) {
		if ( ! isset( $input['mode'] ) || ! is_string( $input['mode'] ) || ! in_array( $input['mode'], array( 'answer', 'batch' ), true ) ) {
			return false;
		}
		$mode = $input['mode'];
		if ( 'batch' === $mode ) {
			if ( ! isset( $input['batch_size'] ) || ! is_string( $input['batch_size'] ) || ! preg_match( '/\A(?:[2-9]|10)\z/', $input['batch_size'] ) ) {
				return false;
			}
			$batch = (int) $input['batch_size'];
		}
	}
	if ( $automatic_cleanup ) {
		if ( ! isset( $input['retention_days'] ) || ! is_string( $input['retention_days'] ) || ! preg_match( '/\A[0-9]{1,4}\z/', $input['retention_days'] ) || (int) $input['retention_days'] < 1 || (int) $input['retention_days'] > 3650 ) {
			return false;
		}
		$retention = (int) $input['retention_days'];
	}
	if ( ! isset( $input['events_per_minute'] ) || ! is_string( $input['events_per_minute'] ) || ! preg_match( '/\A[0-9]{1,5}\z/', $input['events_per_minute'] ) || (int) $input['events_per_minute'] < 10 || (int) $input['events_per_minute'] > 10000 ) {
		return false;
	}
	$new = $old;
	$new['enabled'] = $enabled;
	$new['mode'] = $mode;
	$new['batch_size'] = $batch;
	$new['events_per_minute'] = (int) $input['events_per_minute'];
	$new['retention_days'] = $retention;
	$new['automatic_cleanup'] = $automatic_cleanup;
	$new['epoch'] = ! empty( $old['epoch'] ) && $enabled === (bool) $old['enabled'] ? $old['epoch'] : wp_generate_uuid4();
	return $new;
}

add_action( 'admin_post_qbp_save_stats_settings', 'qbp_save_stats_settings' );
function qbp_save_stats_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'quizbank-pro' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'qbp_save_stats_settings' );
	global $wpdb;
	$old = qbp_stats_settings();
	$new = $wpdb->last_error ? false : qbp_sanitize_stats_settings( wp_unslash( $_POST ), $old );
	$status = 'settings_invalid';
	if ( false !== $new ) {
		update_option( 'qbp_stats_settings', $new, false );
		if ( qbp_stats_settings() === $new ) {
			$status = qbp_sync_stats_cleanup_schedule() ? 'saved' : 'schedule_error';
		}
	}
	$token = wp_generate_uuid4();
	set_transient( 'qbp_stats_notice_' . get_current_user_id() . '_' . $token, array( 'status' => $status, 'count' => 0 ), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( array( 'page' => 'qbp-stats', 'notice' => $token ), admin_url( 'admin.php' ) ) );
	exit;
}

/** Cleanup is deliberately bounded; subsequent runs continue cleanup. */
function qbp_stats_retention_cleanup() {
	global $wpdb;
	$settings = qbp_stats_settings();
	if ( $wpdb->last_error || empty( $settings['automatic_cleanup'] ) ) {
		return;
	}
	$days = max( 1, min( 3650, (int) $settings['retention_days'] ) );
	$table = $wpdb->prefix . 'qbp_stat_events';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE received_at_utc < %s ORDER BY received_at_utc, id LIMIT 10000", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
}
add_action( 'qbp_stats_retention_cleanup', 'qbp_stats_retention_cleanup' );
/** Keep the schedule in sync, including after reactivation and failed attempts. */
function qbp_sync_stats_cleanup_schedule() {
	global $wpdb;
	$scheduled = wp_next_scheduled( 'qbp_stats_retention_cleanup' );
	$settings = qbp_stats_settings();
	if ( $wpdb->last_error ) {
		return false;
	}
	if ( empty( $settings['automatic_cleanup'] ) ) {
		return ! $scheduled || false !== wp_clear_scheduled_hook( 'qbp_stats_retention_cleanup' );
	}
	return $scheduled || false !== wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'qbp_stats_retention_cleanup' );
}
add_action( 'init', 'qbp_sync_stats_cleanup_schedule' );

/** Return an exact, strictly parsed site-local date as an exclusive UTC cutoff. */
function qbp_stats_delete_cutoff( $value ) {
	if ( ! is_string( $value ) || ! preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $value ) ) {
		return false;
	}
	$zone = wp_timezone();
	$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );
	$errors = DateTimeImmutable::getLastErrors();
	if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d' ) !== $value ) {
		return false;
	}
	$today = new DateTimeImmutable( 'today', $zone );
	if ( $date > $today ) {
		return false;
	}
	return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}

add_action( 'admin_post_qbp_delete_stats', 'qbp_delete_old_stats' );
function qbp_delete_old_stats() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'quizbank-pro' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'qbp_delete_stats' );
	$date = isset( $_POST['cutoff_date'] ) && is_string( $_POST['cutoff_date'] ) ? wp_unslash( $_POST['cutoff_date'] ) : '';
	$cutoff = qbp_stats_delete_cutoff( $date );
	$notice = array( 'status' => 'invalid', 'count' => 0 );
	if ( false !== $cutoff ) {
		global $wpdb;
		// Invalidate previously issued snapshots so queued events cannot recreate deleted data.
		$settings = qbp_stats_settings();
		$settings['epoch'] = wp_generate_uuid4();
		update_option( 'qbp_stats_settings', $settings, false );
		$table = $wpdb->prefix . 'qbp_stat_events';
		// A bounded batch avoids holding a long database lock. The admin may repeat it.
		$count = qbp_stats_settings()['epoch'] === $settings['epoch'] ? $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE received_at_utc < %s ORDER BY received_at_utc, id LIMIT 1000", $cutoff ) ) : false;
		$notice = false === $count ? array( 'status' => 'error', 'count' => 0 ) : array( 'status' => 'deleted', 'count' => (int) $count );
	}
	$token = wp_generate_uuid4();
	set_transient( 'qbp_stats_notice_' . get_current_user_id() . '_' . $token, $notice, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( array( 'page' => 'qbp-stats', 'notice' => $token ), admin_url( 'admin.php' ) ) );
	exit;
}

function qbp_render_stats_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Unauthorized access.', 'quizbank-pro' ) );
	}
	global $wpdb;
	$stats_settings = qbp_stats_settings();
	$table = $wpdb->prefix . 'qbp_stat_events';
	$totals = $wpdb->get_row( "SELECT
		COALESCE(SUM(event_type = 'quiz_started'),0) AS started,
		COALESCE(SUM(event_type = 'quiz_completed'),0) AS finished,
		COALESCE(SUM(event_type = 'quiz_completed' AND outcome = 'failed'),0) AS failed,
		COALESCE(SUM(event_type = 'quiz_completed' AND outcome = 'passed'),0) AS passed,
		COALESCE(SUM(event_type = 'question_answered'),0) AS answered,
		COALESCE(SUM(event_type = 'question_answered' AND outcome = 'correct'),0) AS correct,
		COALESCE(SUM(event_type = 'question_answered' AND outcome = 'incorrect'),0) AS incorrect
		FROM {$table}", ARRAY_A );
	$load_failed = ! empty( $wpdb->last_error ) || ! is_array( $totals );
	$notice = false;
	if ( isset( $_GET['notice'] ) && is_string( $_GET['notice'] ) ) {
		$token = wp_unslash( $_GET['notice'] );
		if ( preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
			$key = 'qbp_stats_notice_' . get_current_user_id() . '_' . $token;
			$notice = get_transient( $key );
			delete_transient( $key );
		}
	}
	include dirname( __DIR__ ) . '/views/stats-view.php';
}