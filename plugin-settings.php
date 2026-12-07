<?php
/** Plugin-level settings shared by admin views and AJAX handlers. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qbp_get_plugin_settings_schema() {
	return array(
		'question_topics_per_page' => array(
			'type' => 'integer', 'default' => 20, 'min' => 10, 'max' => 100,
			'label' => __( 'Question topics per page', 'quizbank-pro' ),
			'description' => __( 'Enter a whole number from 10 to 100.', 'quizbank-pro' ),
		),
		'questions_per_page' => array(
			'type' => 'integer', 'default' => 20, 'min' => 10, 'max' => 100,
			'label' => __( 'Questions per page', 'quizbank-pro' ),
			'description' => __( 'Enter a whole number from 10 to 100.', 'quizbank-pro' ),
		),
		'quiz_topics_per_page' => array(
			'type' => 'integer', 'default' => 20, 'min' => 10, 'max' => 100,
			'label' => __( 'Quiz topics per page', 'quizbank-pro' ),
			'description' => __( 'Enter a whole number from 10 to 100.', 'quizbank-pro' ),
		),
		'quizzes_per_page' => array(
			'type' => 'integer', 'default' => 20, 'min' => 10, 'max' => 100,
			'label' => __( 'Quizzes per page', 'quizbank-pro' ),
			'description' => __( 'Enter a whole number from 10 to 100.', 'quizbank-pro' ),
		),
		'assignment_questions_per_page' => array(
			'type'        => 'integer',
			'default'     => 10,
			'min'         => 5,
			'max'         => 100,
			'label'       => __( 'Number of questions per page in Manage Question Assignment', 'quizbank-pro' ),
			'description' => __( 'Applies to both Available Questions and Assigned Questions. Enter a whole number from 5 to 100.', 'quizbank-pro' ),
		),
		'enable_quiz_storage' => array(
			'type'        => 'bool',
			'default'     => true,
			'label'       => __( 'Enable browser storage for quiz progress', 'quizbank-pro' ),
			'description' => __( 'When disabled, progress works only while the quiz page remains open. Reloading or leaving the page resets the attempt; saved progress and quiz card status are unavailable. Existing browser data is not deleted.', 'quizbank-pro' ),
		),
		'quiz_storage_retention_days' => array(
			'type' => 'integer', 'default' => 30, 'min' => 1, 'max' => 100,
			'label' => __( 'Quiz progress retention (days)', 'quizbank-pro' ),
			'description' => __( 'Saved progress expires after this many days since its last update. Enter a whole number from 1 to 100.', 'quizbank-pro' ),
		),
		'grid_columns' => array(
			'type' => 'integer', 'default' => 3, 'min' => 1, 'max' => 5,
			'label' => __( 'Quiz card columns in the grid', 'quizbank-pro' ),
			'description' => __( 'Desktop columns from 1 to 5. A valid columns shortcode attribute overrides this setting.', 'quizbank-pro' ),
		),
		'grid_show_progress' => array(
			'type' => 'bool', 'default' => true,
			'label' => __( 'Enable quiz card progress bar', 'quizbank-pro' ),
			'description' => __( 'Show saved quiz progress on grid cards when browser storage is enabled.', 'quizbank-pro' ),
		),
		'grid_show_badges' => array(
			'type' => 'bool', 'default' => true,
			'label' => __( 'Enable quiz card status badges', 'quizbank-pro' ),
			'description' => __( 'Show progress and result badges on grid cards when browser storage is enabled.', 'quizbank-pro' ),
		),
	);
}

/** Group settings for display and section-level default restoration. */
function qbp_get_plugin_settings_sections() {
	return array(
		'pagination' => array( 'label' => __( 'Pagination Settings', 'quizbank-pro' ), 'keys' => array( 'question_topics_per_page', 'questions_per_page', 'quiz_topics_per_page', 'quizzes_per_page', 'assignment_questions_per_page' ) ),
		'storage' => array( 'label' => __( 'Quiz Progress Storage', 'quizbank-pro' ), 'keys' => array( 'enable_quiz_storage', 'quiz_storage_retention_days' ) ),
		'grid' => array( 'label' => __( 'Quizzes Grid Display Settings', 'quizbank-pro' ), 'keys' => array( 'grid_columns', 'grid_show_progress', 'grid_show_badges' ) ),
	);
}

/** Return the stored JSON object, or false if it cannot safely be read. */
function qbp_read_plugin_settings() {
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_settings';
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT setting_value FROM {$table} WHERE setting_key = %s", 'plugin_settings' ) );
	if ( $wpdb->last_error ) {
		return false;
	}
	if ( ! $row || null === $row->setting_value ) {
		return new stdClass();
	}
	$decoded = json_decode( $row->setting_value );
	return JSON_ERROR_NONE === json_last_error() && $decoded instanceof stdClass ? $decoded : false;
}

/** Return valid known values, falling back to defaults for missing or invalid data. */
function qbp_get_plugin_settings( $stored = null ) {
	if ( null === $stored ) {
		$stored = qbp_read_plugin_settings();
	}
	$values = array();
	foreach ( qbp_get_plugin_settings_schema() as $key => $definition ) {
		$value = $stored instanceof stdClass && property_exists( $stored, $key ) ? $stored->$key : $definition['default'];
		if ( 'integer' === $definition['type'] && is_int( $value ) && $value >= $definition['min'] && $value <= $definition['max'] ) {
			$values[ $key ] = $value;
		} elseif ( 'bool' === $definition['type'] && is_bool( $value ) ) {
			$values[ $key ] = $value;
		} else {
			$values[ $key ] = $definition['default'];
		}
	}
	return $values;
}

/** Validate a complete, unslashed submission against the settings schema. */
function qbp_sanitize_plugin_settings( $input ) {
	if ( ! is_array( $input ) ) {
		return false;
	}
	$clean = array();
	foreach ( qbp_get_plugin_settings_schema() as $key => $definition ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return false;
		}
		if ( 'bool' === $definition['type'] ) {
			if ( ! in_array( $input[ $key ], array( '0', '1' ), true ) ) {
				return false;
			}
			$clean[ $key ] = '1' === $input[ $key ];
			continue;
		}
		if ( 'integer' !== $definition['type'] || ! preg_match( '/\A[0-9]{1,3}\z/', $input[ $key ] ) ) {
			return false;
		}
		$value = (int) $input[ $key ];
		if ( $value < $definition['min'] || $value > $definition['max'] ) {
			return false;
		}
		$clean[ $key ] = $value;
	}
	return $clean;
}

/** Create the table on active installations, and retry if creation fails. */
function qbp_upgrade_plugin_settings_table() {
	if ( '1' === get_option( 'qbp_plugin_settings_schema_version' ) ) {
		return;
	}
	global $wpdb;
	require_once plugin_dir_path( __FILE__ ) . 'schema.php';
	qbp_create_settings_table();
	$table = $wpdb->prefix . 'qbp_settings';
	$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $table ) );
	if ( ! $wpdb->last_error && 1 === (int) $exists ) {
		update_option( 'qbp_plugin_settings_schema_version', '1', false );
	}
}
add_action( 'init', 'qbp_upgrade_plugin_settings_table', 0 );