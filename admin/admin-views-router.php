<?php
/**
 * Plugin Admin Dashboard View Router Pipeline
 * Path: admin-views-router.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_qbp_topic_table_page', 'qbp_ajax_topic_table_page' );

/** Compute a valid page after rows have been added or removed. */
function qbp_table_pagination( $total, $page = 1, $per_page = 20 ) {
	$total = max( 0, (int) $total );
	$per_page = max( 1, (int) $per_page );
	$pages = max( 1, (int) ceil( $total / $per_page ) );
	$page = min( max( 1, absint( $page ) ), $pages );
	return array( 'total' => $total, 'pages' => $pages, 'page' => $page, 'offset' => ( $page - 1 ) * $per_page );
}

function qbp_render_table_pagination( $pagination, $type ) {
	?>
	<div class="qbp-table-pagination" data-table-type="<?php echo esc_attr( $type ); ?>" data-page="<?php echo esc_attr( $pagination['page'] ); ?>" data-pages="<?php echo esc_attr( $pagination['pages'] ); ?>">
		<button type="button" class="button qbp-table-prev" <?php disabled( true ); ?>><?php esc_html_e( 'Previous', 'quizbank-pro' ); ?></button>
		<span class="qbp-table-page-status" aria-live="polite"><?php echo esc_html( sprintf( __( 'Page %1$d of %2$d (%3$d items)', 'quizbank-pro' ), $pagination['page'], $pagination['pages'], $pagination['total'] ) ); ?></span>
		<button type="button" class="button qbp-table-next" <?php disabled( true ); ?>><?php esc_html_e( 'Next', 'quizbank-pro' ); ?></button>
	</div>
	<noscript><p><?php esc_html_e( 'JavaScript is required to navigate table pages.', 'quizbank-pro' ); ?></p></noscript>
	<?php
}

function qbp_get_topic_table_page( $type, $page = 1 ) {
	global $wpdb;
	$tables = array( 'quiz_topics' => 'qbp_quiz_topics', 'question_topics' => 'qbp_question_topics' );
	if ( ! isset( $tables[ $type ] ) ) {
		return false;
	}
	$table = $wpdb->prefix . $tables[ $type ];
	$name = 'quiz_topics' === $type ? 'quiz_topic_name' : 'question_topic_name';
	$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	if ( $wpdb->last_error ) {
		return false;
	}
	$settings = qbp_get_plugin_settings();
	$per_page = $settings[ 'quiz_topics' === $type ? 'quiz_topics_per_page' : 'question_topics_per_page' ];
	$pagination = qbp_table_pagination( $total, $page, $per_page );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, {$name}, created_at FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $pagination['offset'] ) );
	return $wpdb->last_error ? false : array( 'rows' => $rows, 'pagination' => $pagination );
}

function qbp_render_topic_table_rows( $type, $rows ) {
	ob_start();
	if ( 'quiz_topics' === $type ) {
		$quiz_topics = $rows;
		include plugin_dir_path( __FILE__ ) . 'views/quiz-topic-table-rows.php';
	} else {
		$topics = $rows;
		include plugin_dir_path( __FILE__ ) . 'views/question-topic-table-rows.php';
	}
	return ob_get_clean();
}

function qbp_ajax_topic_table_page() {
	check_ajax_referer( 'qbp_topic_table_page', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'quizbank-pro' ) ), 403 );
	}
	$type = isset( $_POST['table_type'] ) && is_string( $_POST['table_type'] ) ? sanitize_key( wp_unslash( $_POST['table_type'] ) ) : '';
	$page = isset( $_POST['page_number'] ) ? absint( $_POST['page_number'] ) : 1;
	$result = qbp_get_topic_table_page( $type, $page );
	if ( false === $result ) {
		wp_send_json_error( array( 'message' => __( 'Could not load topics.', 'quizbank-pro' ) ), 400 );
	}
	wp_send_json_success( array_merge( $result['pagination'], array( 'rows' => qbp_render_topic_table_rows( $type, $result['rows'] ) ) ) );
}

function qbp_render_admin_tabs( $active_tab = 'quizbank-pro' ) {
	?>
	<h2 class="nav-tab-wrapper">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=quizbank-pro' ) ); ?>" class="nav-tab <?php echo $active_tab === 'quizbank-pro' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Manage Quizzes', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-quiz-topics' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-quiz-topics' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Quiz Topics', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-questions' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-questions' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Manage Questions', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-question-topics' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-question-topics' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Question Topics', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-stats' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-stats' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Stats / Reports', 'quizbank-pro' ); ?></a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-settings' ) ); ?>" class="nav-tab <?php echo $active_tab === 'qbp-settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'quizbank-pro' ); ?></a>
	</h2>
	<?php
}

function qbp_render_settings_page() {
	$stored_plugin_settings = qbp_read_plugin_settings();
	$form_plugin_settings = qbp_get_plugin_settings( $stored_plugin_settings );
	if ( false === $stored_plugin_settings ) {
		add_settings_error( 'qbp_messages', 'qbp_settings_load_failed', __( 'Settings could not be loaded. Saving is disabled to protect existing data.', 'quizbank-pro' ), 'error' );
	}
	if ( isset( $_POST['qbp_plugin_settings_action'], $_POST['qbp_plugin_settings'] ) && 'save' === $_POST['qbp_plugin_settings_action'] && is_array( $_POST['qbp_plugin_settings'] ) ) {
		foreach ( qbp_get_plugin_settings_schema() as $key => $definition ) {
			if ( isset( $_POST['qbp_plugin_settings'][ $key ] ) && is_string( $_POST['qbp_plugin_settings'][ $key ] ) ) {
				$form_plugin_settings[ $key ] = wp_unslash( $_POST['qbp_plugin_settings'][ $key ] );
			}
		}
	}
	if ( isset( $_GET['qbp_settings_notice'] ) && is_string( $_GET['qbp_settings_notice'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_GET['qbp_settings_notice'] ) );
		if ( preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
			$key = 'qbp_plugin_settings_notice_' . get_current_user_id() . '_' . $token;
			if ( get_transient( $key ) ) {
				delete_transient( $key );
				add_settings_error( 'qbp_messages', 'qbp_settings_saved', __( 'Settings saved successfully.', 'quizbank-pro' ), 'updated' );
			}
		}
	}
	include plugin_dir_path( __FILE__ ) . 'views/settings-view.php';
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

	$table_result = qbp_get_topic_table_page( 'quiz_topics' );
	$quiz_topics = $table_result ? $table_result['rows'] : array();
	$table_pagination = $table_result ? $table_result['pagination'] : qbp_table_pagination( 0 );
	$table_load_failed = false === $table_result;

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

	$table_result = qbp_get_topic_table_page( 'question_topics' );
	$topics = $table_result ? $table_result['rows'] : array();
	$table_pagination = $table_result ? $table_result['pagination'] : qbp_table_pagination( 0 );
	$table_load_failed = false === $table_result;
	
	include plugin_dir_path( __FILE__ ) . 'views/question-topics-view.php';
}

function qbp_render_questions_page() {
	global $wpdb;
	$table_question_topics    = $wpdb->prefix . 'qbp_question_topics';

	if ( isset( $_GET['qbp_question_notice'] ) && is_string( $_GET['qbp_question_notice'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_GET['qbp_question_notice'] ) );
		if ( preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
			$key = 'qbp_question_notice_' . get_current_user_id() . '_' . $token;
			$action = get_transient( $key );
			if ( in_array( $action, array( 'add_question', 'edit_question' ), true ) ) {
				delete_transient( $key );
				$message = 'edit_question' === $action ? __( 'Question updated successfully!', 'quizbank-pro' ) : __( 'Question and answers stored successfully!', 'quizbank-pro' );
				add_settings_error( 'qbp_messages', 'qbp_quest_success', $message, 'updated' );
			}
		}
	}

	$topics    = $wpdb->get_results( "SELECT id, question_topic_name FROM {$table_question_topics} WHERE is_active = 1 ORDER BY question_topic_name ASC" );
	$filter_topics = $wpdb->get_results( "SELECT id, question_topic_name, is_active FROM {$table_question_topics} ORDER BY question_topic_name ASC, id ASC" );
	$filter_topics_load_failed = ! empty( $wpdb->last_error );
	$qbp_questions_sort = qbp_get_questions_sort_args();
	$table_result       = qbp_get_questions_table_page( $qbp_questions_sort['orderby'], $qbp_questions_sort['order'] );
	$questions          = $table_result ? $table_result['rows'] : array();
	$table_pagination   = $table_result ? $table_result['pagination'] : qbp_table_pagination( 0 );
	$table_load_failed  = false === $table_result;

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
	$sections_table = $wpdb->prefix . 'qbp_quiz_sections';

	// Active navigation assignment mode check
	$active_quiz_id = isset( $_GET['manage_mapping'] ) ? absint( $_GET['manage_mapping'] ) : 0;
	if ( $active_quiz_id && isset( $_GET['qbp_section_notice'] ) && is_string( $_GET['qbp_section_notice'] ) ) {
		$token = sanitize_text_field( wp_unslash( $_GET['qbp_section_notice'] ) );
		if ( preg_match( '/\A[a-f0-9-]{36}\z/', $token ) ) {
			$key = 'qbp_section_notice_' . get_current_user_id() . '_' . $token;
			if ( (int) get_transient( $key ) === $active_quiz_id ) {
				delete_transient( $key );
				add_settings_error( 'qbp_messages', 'qbp_map_success', __( 'Section and question assignments saved.', 'quizbank-pro' ), 'updated' );
			}
		}
	}

	// Query lists for context parsing
	$quiz_topics      = $wpdb->get_results( "SELECT id, quiz_topic_name FROM {$quiz_topics_table} WHERE is_active = 1 ORDER BY quiz_topic_name ASC" );
	$qbp_quizzes_sort = qbp_get_quizzes_sort_args();
	$quiz_table_result = qbp_get_quizzes_table_page( $qbp_quizzes_sort['orderby'], $qbp_quizzes_sort['order'] );
	$quizzes = $quiz_table_result ? $quiz_table_result['rows'] : array();
	$quiz_table_pagination = $quiz_table_result ? $quiz_table_result['pagination'] : qbp_table_pagination( 0 );
	$quiz_table_load_failed = false === $quiz_table_result;

	include plugin_dir_path( __FILE__ ) . 'views/quizzes-view.php';

}
