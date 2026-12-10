<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Create or upgrade the plugin settings table. */
function qbp_create_settings_table() {
	global $wpdb;
	$table_settings = $wpdb->prefix . 'qbp_settings';
	$charset_collate = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$sql_settings = "CREATE TABLE $table_settings (
		setting_key VARCHAR(100) NOT NULL,
		setting_value LONGTEXT DEFAULT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (setting_key)
	) $charset_collate;";
	dbDelta( $sql_settings );
}

/** Create the event table independently so existing installations can upgrade. */
function qbp_create_stat_events_table() {
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_stat_events';
	$charset_collate = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$sql = "CREATE TABLE $table (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		event_uuid CHAR(36) NOT NULL,
		attempt_uuid CHAR(36) NOT NULL,
		quiz_id BIGINT(20) NOT NULL,
		question_id BIGINT(20) NOT NULL DEFAULT 0,
		section_id BIGINT(20) DEFAULT NULL,
		event_type VARCHAR(24) NOT NULL,
		outcome VARCHAR(24) DEFAULT NULL,
		quiz_fingerprint CHAR(64) NOT NULL,
		occurred_at_utc DATETIME NOT NULL,
		received_at_utc DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY event_uuid (event_uuid),
		UNIQUE KEY attempt_event_question (attempt_uuid,event_type,question_id),
		KEY received_at_utc (received_at_utc),
		KEY event_outcome (event_type,outcome),
		KEY quiz_received (quiz_id,received_at_utc)
	) $charset_collate;";
	dbDelta( $sql );
	$budget = $wpdb->prefix . 'qbp_stats_budget';
	$sql_budget = "CREATE TABLE $budget (
		id TINYINT(1) UNSIGNED NOT NULL,
		window_start BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
		event_count INT(11) UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id)
	) $charset_collate;";
	dbDelta( $sql_budget );
	$wpdb->query( "INSERT IGNORE INTO {$budget} (id, window_start, event_count) VALUES (1, 0, 0)" );
}

/**
 * Execute custom database migrations for QuizBank Pro.
 */
function qbp_execute_database_migrations() {
	global $wpdb;

	$charset_collate = $wpdb->get_charset_collate();

	// Load native WordPress dbDelta upgrade library engine
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	// Table Name References
	$table_question_topics    = $wpdb->prefix . 'qbp_question_topics';
	$table_quiz_topics        = $wpdb->prefix . 'qbp_quiz_topics';
	$table_questions 		  = $wpdb->prefix . 'qbp_questions';
	$table_answers   		  = $wpdb->prefix . 'qbp_answers';
	$table_quizzes   		  = $wpdb->prefix . 'qbp_quizzes';
	$table_mapping   		  = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$table_quiz_sections      = $wpdb->prefix . 'qbp_quiz_sections';

	// Schema 1: Quiz Topics Table
	$sql_quiz_topics = "CREATE TABLE $table_quiz_topics (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		quiz_topic_name VARCHAR(100) NOT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id)
	) $charset_collate;";

	// Schema 2: Question Topics Table
	$sql_question_topics = "CREATE TABLE $table_question_topics (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		question_topic_name VARCHAR(100) NOT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id)
	) $charset_collate;";

	// Schema 3: Quiz Configuration Master Table
	$sql_quizzes = "CREATE TABLE $table_quizzes (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		quiz_topic_id BIGINT(20) NOT NULL,
		title VARCHAR(255) NOT NULL,
		quiz_description TEXT DEFAULT NULL,
		quiz_image VARCHAR(255) DEFAULT NULL,
		layout_style VARCHAR(50) DEFAULT 'paged' NOT NULL,
		is_scored TINYINT(1) DEFAULT 0 NOT NULL,
		scoring_mode VARCHAR(50) DEFAULT NULL,
		passing_score TINYINT(3) DEFAULT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		quiz_settings LONGTEXT DEFAULT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id)
	) $charset_collate;";

	// Schema 4: Question Bank Table (With Explicit Foreign Key Index Setup)
	$sql_questions = "CREATE TABLE $table_questions (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		question_topic_id BIGINT(20) NOT NULL,
		question_text TEXT NOT NULL,
		question_explanation TEXT DEFAULT NULL,
		question_hint TEXT DEFAULT NULL,
		question_image VARCHAR(255) DEFAULT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		is_multiselect TINYINT(1) DEFAULT 0 NOT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY question_topic_id_idx (question_topic_id)
	) $charset_collate;";

	// Schema 5: Dynamic Answers Table (With Explicit Foreign Key Index Setup)
	$sql_answers = "CREATE TABLE $table_answers (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		question_id BIGINT(20) NOT NULL,
		sort_order INT(11) DEFAULT 0 NOT NULL,
		answer_text TEXT NOT NULL,
		is_correct TINYINT(1) DEFAULT 0 NOT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		KEY question_id_idx (question_id)
	) $charset_collate;";

	// Schema 6: Sections belonging to a quiz.
	$sql_quiz_sections = "CREATE TABLE $table_quiz_sections (
		id BIGINT(20) NOT NULL AUTO_INCREMENT,
		quiz_id BIGINT(20) NOT NULL,
		title VARCHAR(255) NOT NULL,
		is_scored TINYINT(1) DEFAULT 0 NOT NULL,
		passing_score TINYINT(3) DEFAULT NULL,
		is_active TINYINT(1) DEFAULT 1 NOT NULL,
		sort_order INT(11) DEFAULT 0 NOT NULL,
		created_at DATETIME NOT NULL,
		modified_at DATETIME NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY quiz_section_idx (quiz_id, id),
		KEY quiz_sort_order_idx (quiz_id, sort_order)
	) $charset_collate;";

	// Schema 7: Composite Many-to-Many Quiz Question Mapping Entry Relation
	$sql_mapping = "CREATE TABLE $table_mapping (
		quiz_id BIGINT(20) NOT NULL,
		question_id BIGINT(20) NOT NULL,
		section_id BIGINT(20) DEFAULT NULL,
		sort_order INT(11) DEFAULT 0 NOT NULL,
		created_at DATETIME NOT NULL,
		PRIMARY KEY  (quiz_id, question_id),
		KEY quiz_id_idx (quiz_id),
		KEY quiz_section_idx (quiz_id, section_id),
		KEY question_id_idx (question_id)
	) $charset_collate;";

	// Execute Native Isolation Engine Upgrades
	dbDelta( $sql_quiz_topics );
	dbDelta( $sql_question_topics );
	dbDelta( $sql_questions );
	dbDelta( $sql_answers );
	dbDelta( $sql_quizzes );
	dbDelta( $sql_quiz_sections );
	dbDelta( $sql_mapping );
	qbp_create_settings_table();
	qbp_create_stat_events_table();

	// =========================================================================
	// INTEGRATED RELATIONAL FOREIGN KEY CONSTRAINT ROUTINES
	// =========================================================================
	
	// Query database architecture layout schema directly to prevent double execution crashes
	$existing_constraints = $wpdb->get_col( $wpdb->prepare(
		"SELECT CONSTRAINT_NAME 
		 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
		 WHERE TABLE_SCHEMA = %s AND CONSTRAINT_NAME LIKE 'fk_qbp_%'",
		DB_NAME
	) );


	// 1. Safe Binding: Quiz -> Quiz Topics (Protected Rule)
	if ( ! in_array( 'fk_qbp_quizzes_topic', $existing_constraints, true ) ) {
		$wpdb->query( "ALTER TABLE {$table_quizzes} ADD CONSTRAINT fk_qbp_quizzes_topic FOREIGN KEY (quiz_topic_id) REFERENCES {$table_quiz_topics}(id) ON DELETE RESTRICT ON UPDATE CASCADE;" );
	}
	// 2. Safe Binding: Questions -> Question Topics (Protected Rule)
	if ( ! in_array( 'fk_qbp_questions_topic', $existing_constraints, true ) ) {
		$wpdb->query( "ALTER TABLE {$table_questions} ADD CONSTRAINT fk_qbp_questions_topic FOREIGN KEY (question_topic_id) REFERENCES {$table_question_topics}(id) ON DELETE RESTRICT ON UPDATE CASCADE;" );
	}

	// 3. Cascading Binding: Answers -> Questions (Auto-Wipe Rule)
	if ( ! in_array( 'fk_qbp_answers_question', $existing_constraints, true ) ) {
		$wpdb->query( "ALTER TABLE {$table_answers} ADD CONSTRAINT fk_qbp_answers_question FOREIGN KEY (question_id) REFERENCES {$table_questions}(id) ON DELETE CASCADE ON UPDATE CASCADE;" );
	}

	// 4. Composite Binding: Mapping -> Quizzes (Clean Association Link Rule)
	if ( ! in_array( 'fk_qbp_mapping_quiz', $existing_constraints, true ) ) {
		$wpdb->query( "ALTER TABLE {$table_mapping} ADD CONSTRAINT fk_qbp_mapping_quiz FOREIGN KEY (quiz_id) REFERENCES {$table_quizzes}(id) ON DELETE CASCADE ON UPDATE CASCADE;" );
	}

	// 5. Composite Binding: Mapping -> Questions (Clean Association Link Rule)
	if ( ! in_array( 'fk_qbp_mapping_question', $existing_constraints, true ) ) {
		$wpdb->query( "ALTER TABLE {$table_mapping} ADD CONSTRAINT fk_qbp_mapping_question FOREIGN KEY (question_id) REFERENCES {$table_questions}(id) ON DELETE CASCADE ON UPDATE CASCADE;" );
	}

	// Use table-specific names so separate WordPress prefixes do not collide.
	$sections_quiz_constraint = 'fk_qbp_section_quiz_' . substr( md5( $table_quiz_sections ), 0, 12 );
	$mapping_section_constraint = 'fk_qbp_mapping_section_' . substr( md5( $table_mapping ), 0, 12 );
	$section_constraints = array(
		array(
			'table' => $table_quiz_sections,
			'name'  => $sections_quiz_constraint,
			'sql'   => "ALTER TABLE {$table_quiz_sections} ADD CONSTRAINT {$sections_quiz_constraint} FOREIGN KEY (quiz_id) REFERENCES {$table_quizzes}(id) ON DELETE CASCADE ON UPDATE CASCADE",
		),
		array(
			'table' => $table_mapping,
			'name'  => $mapping_section_constraint,
			'sql'   => "ALTER TABLE {$table_mapping} ADD CONSTRAINT {$mapping_section_constraint} FOREIGN KEY (quiz_id, section_id) REFERENCES {$table_quiz_sections}(quiz_id, id) ON DELETE CASCADE ON UPDATE CASCADE",
		),
	);
	foreach ( $section_constraints as $constraint ) {
		$exists = $wpdb->get_var( $wpdb->prepare(
			'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s AND CONSTRAINT_TYPE = %s',
			DB_NAME,
			$constraint['table'],
			$constraint['name'],
			'FOREIGN KEY'
		) );
		if ( ! empty( $wpdb->last_error ) ) {
			error_log( 'QuizBank Pro: Could not check foreign key ' . $constraint['name'] . ': ' . $wpdb->last_error );
			continue;
		}
		if ( 0 === (int) $exists && false === $wpdb->query( $constraint['sql'] ) ) {
			error_log( 'QuizBank Pro: Could not add foreign key ' . $constraint['name'] . ': ' . $wpdb->last_error );
		}
	}
}
