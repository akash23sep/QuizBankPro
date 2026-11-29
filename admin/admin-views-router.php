<?php
/**
 * Plugin Admin Dashboard View Router Pipeline
 * Path: admin-views-router.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function qbp_render_admin_tabs( $active_tab = 'quizbank-pro' ) {
	?>
	<h2 class="nav-tab-wrapper">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=quizbank-pro' ) ); ?>" class="nav-tab <?php echo $active_tab === 'quizbank-pro' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Manage Quizzes', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-quiz-topics' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-quiz-topics' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Quiz Topics', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-questions' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-questions' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Manage Questions', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-question-topics' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-question-topics' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Question Topics', 'quizbank-pro' ); ?></a>
	</h2>
	<?php
}

function qbp_render_quiz_topics_page() {
	global $wpdb;
	$table_quiz_topics = $wpdb->prefix . 'qbp_quiz_topics';

	$is_edit_mode        = ( isset( $_GET['action'], $_GET['quiz_topic_id'] ) && $_GET['action'] === 'edit' );
	$edit_quiz_topic_name = '';
	$target_quiz_topic_id = 0;

	if ( $is_edit_mode ) {
		$target_quiz_topic_id  = absint( $_GET['quiz_topic_id'] );
		$edit_quiz_topic_name = $wpdb->get_var( $wpdb->prepare( "SELECT quiz_topic_name FROM {$table_quiz_topics} WHERE id = %d", $target_quiz_topic_id ) );
	}

	$quiz_topics = $wpdb->get_results( "SELECT id, quiz_topic_name, created_at FROM {$table_quiz_topics} ORDER BY id DESC" );

	include plugin_dir_path( __FILE__ ) . 'views/quiz-topics-view.php';
}

function qbp_render_topics_page() {
	global $wpdb;
	$table_name = $wpdb->prefix . 'qbp_question_topics';

	// Check if we are currently in Edit Mode via context switches
	$is_edit_mode = ( isset( $_GET['action'] ) && $_GET['action'] === 'edit' && isset( $_GET['topic_id'] ) );
	$edit_topic_name = '';
	$target_topic_id = 0;

	if ( $is_edit_mode ) {
		$target_topic_id = absint( $_GET['topic_id'] );
		$edit_topic_name = $wpdb->get_var( $wpdb->prepare( "SELECT question_topic_name FROM {$table_name} WHERE id = %d", $target_topic_id ) );
	}

	$topics = $wpdb->get_results( "SELECT id, question_topic_name, created_at FROM {$table_name} ORDER BY id DESC" );
	
	include plugin_dir_path( __FILE__ ) . 'views/question-topics-view.php';
}

function qbp_render_questions_page() {
	global $wpdb;
	$table_question_topics    = $wpdb->prefix . 'qbp_question_topics';

	$topics    = $wpdb->get_results( "SELECT id, question_topic_name FROM {$table_question_topics} WHERE is_active = 1 ORDER BY question_topic_name ASC" );
	$qbp_questions_sort = qbp_get_questions_sort_args();
	$questions          = qbp_get_questions_for_display( $qbp_questions_sort['orderby'], $qbp_questions_sort['order'] );

	include plugin_dir_path( __FILE__ ) . 'views/questions-view.php';
}	

/**
 * 6. CORE RENDERING ENGINE (MANAGE QUIZZES VIEW)
 */
function qbp_render_quizzes_page() {
	global $wpdb;
	$quizzes_table = $wpdb->prefix . 'qbp_quizzes';
	$quiz_topics_table = $wpdb->prefix . 'qbp_quiz_topics';
	$mapping_table = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$table_questions = $wpdb->prefix . 'qbp_questions';

	// Catch safe mapping submissions
	if ( isset( $_POST['qbp_map_action'] ) && $_POST['qbp_map_action'] === 'save_mapping' ) {
		if ( ! isset( $_POST['qbp_map_nonce'] ) || ! wp_verify_nonce( $_POST['qbp_map_nonce'], 'qbp_save_map_verify' ) ) {
			wp_die( __( 'Security check failed.', 'quizbank-pro' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( __( 'Unauthorized access.', 'quizbank-pro' ) );
		}

		$current_quiz_id = isset( $_POST['target_quiz_id'] ) ? absint( $_POST['target_quiz_id'] ) : 0;
		$mapping_quiz_id = isset( $_GET['manage_mapping'] ) ? absint( $_GET['manage_mapping'] ) : 0;
		$quiz_exists = $current_quiz_id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$quizzes_table} WHERE id = %d", $current_quiz_id ) );
		if ( ! $quiz_exists || $mapping_quiz_id !== $current_quiz_id ) {
			wp_die( __( 'Quiz not found or assignment page does not match the submitted quiz.', 'quizbank-pro' ) );
		}
		
		$assigned_questions = isset( $_POST['assigned_questions_json'] ) ? qbp_parse_mapping_ids( wp_unslash( $_POST['assigned_questions_json'] ) ) : false;
		$revision = isset( $_POST['qbp_mapping_revision'] ) && is_string( $_POST['qbp_mapping_revision'] ) ? wp_unslash( $_POST['qbp_mapping_revision'] ) : '';
		$valid = false !== $assigned_questions && isset( $_POST['qbp_mapping_ready'] ) && '1' === $_POST['qbp_mapping_ready'] && preg_match( '/\A[a-f0-9]{64}\z/', $revision );
		$conflict = false;

		// Refuse to replace mappings unless rollback is supported.
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $mapping_table ) );
		$quiz_engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $quizzes_table ) );
		$transaction_started = $valid && 'innodb' === strtolower( (string) $engine ) && 'innodb' === strtolower( (string) $quiz_engine ) && false !== $wpdb->query( 'START TRANSACTION' );
		$success = $transaction_started;
		if ( $success ) {
			// Serialize concurrent assignment saves for this quiz.
			$success = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$quizzes_table} WHERE id = %d FOR UPDATE", $current_quiz_id ) );
		}
		if ( $success ) {
			$current_ids = $wpdb->get_col( $wpdb->prepare( "SELECT question_id FROM {$mapping_table} WHERE quiz_id = %d ORDER BY sort_order ASC, question_id ASC", $current_quiz_id ) );
			$success = empty( $wpdb->last_error );
			if ( $success && ! hash_equals( $revision, hash( 'sha256', implode( ',', $current_ids ) ) ) ) {
				$success = false;
				$conflict = true;
			}
		}
		if ( $success && $assigned_questions ) {
			$placeholders = implode( ', ', array_fill( 0, count( $assigned_questions ), '%d' ) );
			$args = array_merge( array( $current_quiz_id ), $assigned_questions );
			$allowed_ids = $wpdb->get_col( $wpdb->prepare( "SELECT q.id FROM {$table_questions} q LEFT JOIN {$mapping_table} m ON m.question_id = q.id AND m.quiz_id = %d WHERE (q.is_active = 1 OR m.question_id IS NOT NULL) AND q.id IN ({$placeholders})", $args ) );
			$success = count( $allowed_ids ) === count( $assigned_questions );
		}
		if ( $success ) {
			$success = false !== $wpdb->delete( $mapping_table, array( 'quiz_id' => $current_quiz_id ), array( '%d' ) );
		}
		if ( $success ) {
			$created_at = current_time( 'mysql', 1 );
			foreach ( array_chunk( $assigned_questions, 200, true ) as $chunk ) {
				$values = array();
				$args = array();
				foreach ( $chunk as $sort_idx => $q_id ) {
					$values[] = '(%d, %d, %d, %s)';
					array_push( $args, $current_quiz_id, (int) $q_id, $sort_idx, $created_at );
				}
				$sql = "INSERT INTO {$mapping_table} (quiz_id, question_id, sort_order, created_at) VALUES " . implode( ', ', $values );
				if ( false === $wpdb->query( $wpdb->prepare( $sql, $args ) ) ) {
					$success = false;
					break;
				}
			}
		}
		if ( $success ) {
			$success = false !== $wpdb->query( 'COMMIT' );
		}
		if ( ! $success && $transaction_started ) {
			$wpdb->query( 'ROLLBACK' );
		}
		if ( $success ) {
			add_settings_error( 'qbp_messages', 'qbp_map_success', __( 'Quiz question mappings updated successfully!', 'quizbank-pro' ), 'updated' );
		} else {
			$message = $conflict ? __( 'Assignments changed since this page was opened. Reload the page and apply your changes again.', 'quizbank-pro' ) : __( 'Assignments could not be saved. Check that the questions are valid and the mapping table supports transactions, then try again.', 'quizbank-pro' );
			add_settings_error( 'qbp_messages', 'qbp_map_failed', $message, 'error' );
		}
	}

	// Active navigation assignment mode check
	$active_quiz_id = isset( $_GET['manage_mapping'] ) ? absint( $_GET['manage_mapping'] ) : 0;

	// Query lists for context parsing
	$quiz_topics      = $wpdb->get_results( "SELECT id, quiz_topic_name FROM {$quiz_topics_table} WHERE is_active = 1 ORDER BY quiz_topic_name ASC" );
	$qbp_quizzes_sort = qbp_get_quizzes_sort_args();
	$quizzes          = qbp_get_quizzes_for_display( $qbp_quizzes_sort['orderby'], $qbp_quizzes_sort['order'] );

	include plugin_dir_path( __FILE__ ) . 'views/quizzes-view.php';

}
