<?php
/**
 * Plugin Name:       QuizBank Pro
 * Plugin URI:        https://example.com/quizbank-pro
 * Description:       A professional quiz management system.
 * Version:           1.1.0
 * Author:            Your Name
 * Author URI:        https://example.com
 * License:           GPLv2 or later
 * Text Domain:       quizbank-pro
 * Prefix:            qbp_
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 *	Register the activation hook to initialize custom database tables.
 */
register_activation_hook( __FILE__, 'qbp_activate_plugin' );
register_deactivation_hook( __FILE__, 'qbp_deactivate_plugin' );

require_once plugin_dir_path( __FILE__ ) . 'quiz-settings.php';
require_once plugin_dir_path( __FILE__ ) . 'plugin-settings.php';

function qbp_activate_plugin() {
	require_once plugin_dir_path( __FILE__ ) . 'schema.php';
	qbp_execute_database_migrations();
}

/** Remove scheduled work without deleting retained statistics or settings. */
function qbp_deactivate_plugin() {
	wp_clear_scheduled_hook( 'qbp_stats_retention_cleanup' );
}

/** Preserve the previous score-based behavior for quizzes created before scoring modes. */
function qbp_migrate_legacy_quiz_scoring() {
	if ( get_option( 'qbp_quiz_scoring_migrated' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_quizzes';
	$result = $wpdb->query( "UPDATE {$table} SET is_scored = 1, scoring_mode = 'overall' WHERE is_scored = 0 AND scoring_mode IS NULL AND passing_score IS NOT NULL" );
	if ( false !== $result ) {
		update_option( 'qbp_quiz_scoring_migrated', '1', false );
	}
}
add_action( 'init', 'qbp_migrate_legacy_quiz_scoring', 1 );

/** Clear stale section scoring for quizzes already marked unscored. */
function qbp_clear_unscored_quiz_sections_once() {
	if ( get_option( 'qbp_unscored_sections_cleared' ) || ! get_option( 'qbp_quiz_scoring_migrated' ) ) {
		return;
	}
	global $wpdb;
	$quizzes = $wpdb->prefix . 'qbp_quizzes';
	$sections = $wpdb->prefix . 'qbp_quiz_sections';
	$result = $wpdb->query( "UPDATE {$sections} s INNER JOIN {$quizzes} q ON q.id = s.quiz_id SET s.is_scored = 0, s.passing_score = NULL WHERE q.is_scored = 0 AND (s.is_scored <> 0 OR s.passing_score IS NOT NULL)" );
	if ( false !== $result ) {
		update_option( 'qbp_unscored_sections_cleared', '1', false );
	}
}
add_action( 'init', 'qbp_clear_unscored_quiz_sections_once', 2 );

function qbp_enqueue_admin_assets( $hook_suffix ) {
	wp_enqueue_style( 'qbp-admin-css', plugin_dir_url( __FILE__ ) . 'admin/css/qbp-admin.css', array(), '1.1.14' );
	if ( 'quizbank-pro_page_qbp-stats' === $hook_suffix ) {
		wp_enqueue_script( 'qbp-stats-admin', plugin_dir_url( __FILE__ ) . 'admin/js/qbp-stats-admin.js', array(), '1.0.0', true );
	}

	if ( in_array( $hook_suffix, array( 'toplevel_page_quizbank-pro', 'quizbank-pro_page_qbp-questions', 'quizbank-pro_page_qbp-quiz-topics', 'quizbank-pro_page_qbp-question-topics', 'quizbank-pro_page_qbp-settings' ), true ) ) {
		wp_enqueue_script( 'qbp-admin-js', plugin_dir_url( __FILE__ ) . 'admin/js/qbp-admin.js', array(), '1.1.17', true );
		wp_localize_script(
			'qbp-admin-js',
			'qbpAdmin',
			array(
				'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
				'sortQuestionsNonce'      => wp_create_nonce( 'qbp_sort_questions' ),
				'sortQuestionsErrorText'  => __( 'Could not sort questions. Please try again.', 'quizbank-pro' ),
				'topicTableNonce'         => wp_create_nonce( 'qbp_topic_table_page' ),
				'tablePageErrorText'      => __( 'Could not load this page. Please try again.', 'quizbank-pro' ),
				'tablePageText'           => __( 'Page %1$s of %2$s (%3$s items)', 'quizbank-pro' ),
				'sortQuizzesNonce'        => wp_create_nonce( 'qbp_sort_quizzes' ),
				'sortQuizzesErrorText'    => __( 'Could not sort quizzes. Please try again.', 'quizbank-pro' ),
				'mappingNonce'            => wp_create_nonce( 'qbp_mapping_page' ),
				'mappingErrorText'        => __( 'Could not load questions. Please try again.', 'quizbank-pro' ),
				'mappingPageText'         => __( 'Page %1$s of %2$s (%3$s questions)', 'quizbank-pro' ),
				'mappingAddText'          => __( 'Add', 'quizbank-pro' ),
				'mappingRemoveText'       => __( 'Remove', 'quizbank-pro' ),
				'mappingUpText'           => __( 'Move question %s up', 'quizbank-pro' ),
				'mappingDownText'         => __( 'Move question %s down', 'quizbank-pro' ),
				'mappingAddLabel'         => __( 'Add question %s', 'quizbank-pro' ),
				'mappingRemoveLabel'      => __( 'Remove question %s', 'quizbank-pro' ),
				'mappingInactiveText'     => __( 'Inactive', 'quizbank-pro' ),
				'mappingUnassignedText'   => __( 'Unassigned', 'quizbank-pro' ),
				'sectionUnsavedText'      => __( 'You have unsaved section changes. Leave without saving?', 'quizbank-pro' ),
				'sectionAddText'          => __( '+ Add a Section', 'quizbank-pro' ),
				'sectionDefaultText'      => __( 'Section %s', 'quizbank-pro' ),
				'sectionInvalidText'      => __( 'Enter a title and a valid passing score for each section before saving.', 'quizbank-pro' ),
				'sectionDeleteConfirm'    => __( 'Delete section "%s"? Its assigned questions will be removed from this quiz but will remain in the question bank. This change takes effect when you save.', 'quizbank-pro' ),
				'quizUnscoredConfirm'     => __( 'Making this quiz unscored will clear the scoring flag and passing score for every section when you save. These settings cannot be restored automatically. Continue?', 'quizbank-pro' ),
				'sectionMovedText'        => __( 'Section %1$s moved to position %2$s of %3$s.', 'quizbank-pro' ),
				'sectionDragLabel'        => __( 'Drag to reorder section %s', 'quizbank-pro' ),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'qbp_enqueue_admin_assets' );

require_once plugin_dir_path( __FILE__ ) . 'admin/views/admin-menu.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/quiz-topics-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/quizzes-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/section-assignments-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/question-topics-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/questions-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/settings-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/controllers/stats-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'public/controllers/stats-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/admin-views-router.php';
require_once plugin_dir_path( __FILE__ ) . 'public/public-views-router.php';
