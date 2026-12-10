<?php
if ( ! defined( "ABSPATH" ) ) exit;

add_action( 'admin_init', 'qbp_process_quiz_form' );
add_action( 'admin_init', 'qbp_process_quiz_delete' );
add_action( 'wp_ajax_qbp_sort_quizzes', 'qbp_ajax_sort_quizzes' );
add_action( 'wp_ajax_qbp_mapping_page', 'qbp_ajax_mapping_page' );

/** Validate a JSON-encoded ordered list of unique positive question IDs. */
function qbp_parse_mapping_ids( $json ) {
	if ( ! is_string( $json ) || '[' !== substr( ltrim( $json ), 0, 1 ) ) {
		return false;
	}
	$ids = json_decode( $json, true );
	if ( ! is_array( $ids ) || array_values( $ids ) !== $ids ) {
		return false;
	}
	$seen = array();
	foreach ( $ids as $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/', $id ) || (string) absint( $id ) !== $id || isset( $seen[ $id ] ) ) {
			return false;
		}
		$seen[ $id ] = true;
	}
	return $ids;
}

/** Snapshot all section settings and assignments for optimistic concurrency checks. */
function qbp_get_section_revision( $quiz_id, $quiz_settings = null ) {
	global $wpdb;
	$sections = $wpdb->prefix . 'qbp_quiz_sections';
	$mapping = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$quizzes = $wpdb->prefix . 'qbp_quizzes';
	if ( null === $quiz_settings ) {
		$quiz_settings = $wpdb->get_row( $wpdb->prepare( "SELECT is_scored, scoring_mode FROM {$quizzes} WHERE id = %d", $quiz_id ), ARRAY_A );
		if ( $wpdb->last_error || ! $quiz_settings ) {
			return false;
		}
	}
	$section_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, is_active, is_scored, passing_score, sort_order, modified_at FROM {$sections} WHERE quiz_id = %d ORDER BY sort_order, id", $quiz_id ), ARRAY_A );
	if ( $wpdb->last_error ) {
		return false;
	}
	$mapping_rows = $wpdb->get_results( $wpdb->prepare( "SELECT question_id, section_id, sort_order FROM {$mapping} WHERE quiz_id = %d ORDER BY question_id", $quiz_id ), ARRAY_A );
	if ( $wpdb->last_error ) {
		return false;
	}
	return hash( 'sha256', wp_json_encode( array( $quiz_settings, $section_rows, $mapping_rows ) ) );
}

/** Fetch only the visible question details for an unsaved assignment state. */
function qbp_ajax_mapping_page() {
	check_ajax_referer( 'qbp_mapping_page', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'quizbank-pro' ) ), 403 );
	}
	global $wpdb;
	$quiz_id = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
	$section_id = isset( $_POST['section_id'] ) ? absint( $_POST['section_id'] ) : 0;
	$ids = isset( $_POST['ids'] ) ? qbp_parse_mapping_ids( wp_unslash( $_POST['ids'] ) ) : false;
	$excluded_ids = isset( $_POST['excluded_ids'] ) ? qbp_parse_mapping_ids( wp_unslash( $_POST['excluded_ids'] ) ) : false;
	$column = isset( $_POST['column'] ) && is_string( $_POST['column'] ) ? sanitize_key( wp_unslash( $_POST['column'] ) ) : '';
	$page = isset( $_POST['page_number'] ) ? max( 1, absint( $_POST['page_number'] ) ) : 1;
	$topic_raw = isset( $_POST['topic_id'] ) && is_string( $_POST['topic_id'] ) ? wp_unslash( $_POST['topic_id'] ) : '';
	$topic_valid = ( ! isset( $_POST['topic_id'] ) || is_string( $_POST['topic_id'] ) ) && ( '' === $topic_raw || ( preg_match( '/^[1-9][0-9]*$/', $topic_raw ) && (string) absint( $topic_raw ) === $topic_raw ) );
	$quizzes = $wpdb->prefix . 'qbp_quizzes';
	$questions = $wpdb->prefix . 'qbp_questions';
	$topics = $wpdb->prefix . 'qbp_question_topics';
	$sections = $wpdb->prefix . 'qbp_quiz_sections';
	if ( false === $ids || false === $excluded_ids || ! $topic_valid || ! in_array( $column, array( 'available', 'assigned' ), true ) || ! $quiz_id || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$quizzes} WHERE id = %d", $quiz_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid assignment request.', 'quizbank-pro' ) ), 400 );
	}
	if ( $section_id && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$sections} WHERE quiz_id = %d AND id = %d", $quiz_id, $section_id ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid section request.', 'quizbank-pro' ) ), 400 );
	}
	$select = "SELECT q.id, q.question_text, q.is_active, t.question_topic_name FROM {$questions} q LEFT JOIN {$topics} t ON t.id = q.question_topic_id";
	$topic_sql = '' !== $topic_raw ? $wpdb->prepare( ' AND q.question_topic_id = %d', (int) $topic_raw ) : '';
	$plugin_settings = qbp_get_plugin_settings();
	$per_page = $plugin_settings['assignment_questions_per_page'];
	if ( 'available' === $column ) {
		$excluded_ids = array_values( array_unique( array_merge( $ids, $excluded_ids ) ) );
		$exclude = $excluded_ids ? ' AND q.id NOT IN (' . implode( ',', array_map( 'absint', $excluded_ids ) ) . ')' : '';
		$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$questions} q WHERE q.is_active = 1{$exclude}{$topic_sql}" );
		if ( ! empty( $wpdb->last_error ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not load questions.', 'quizbank-pro' ) ), 500 );
		}
		$total = (int) $total;
		$page = min( $page, max( 1, (int) ceil( $total / $per_page ) ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "{$select} WHERE q.is_active = 1{$exclude}{$topic_sql} ORDER BY q.id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) );
	} else {
		$id_sql = implode( ',', array_map( 'absint', $ids ) );
		$total = $ids ? $wpdb->get_var( "SELECT COUNT(*) FROM {$questions} q WHERE q.id IN ({$id_sql}){$topic_sql}" ) : 0;
		if ( ! empty( $wpdb->last_error ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not load questions.', 'quizbank-pro' ) ), 500 );
		}
		$total = (int) $total;
		$page = min( $page, max( 1, (int) ceil( $total / $per_page ) ) );
		$rows = $ids ? $wpdb->get_results( $wpdb->prepare( "{$select} WHERE q.id IN ({$id_sql}){$topic_sql} ORDER BY FIELD(q.id, {$id_sql}) LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) ) : array();
	}
	if ( ! empty( $wpdb->last_error ) ) {
		wp_send_json_error( array( 'message' => __( 'Could not load questions. A question may have been deleted; reload the page.', 'quizbank-pro' ) ), 500 );
	}
	wp_send_json_success( array( 'rows' => $rows, 'page' => $page, 'total' => $total, 'per_page' => $per_page ) );
}

function qbp_get_quizzes_sort_args( $orderby = 'id', $order = 'desc' ) {
	$allowed_orderby = array(
		'id'           => 'q.id',
		'topic'        => 'qt.quiz_topic_name',
		'is_active'    => 'q.is_active',
		'is_scored'    => 'q.is_scored',
		'scoring_mode' => "CASE WHEN q.is_scored = 0 THEN 0 WHEN CAST(q.scoring_mode AS BINARY) = 'overall' THEN 2 WHEN CAST(q.scoring_mode AS BINARY) = 'per_section' THEN 3 ELSE 1 END",
		'layout_style' => 'q.layout_style',
		'questions'    => 'COUNT(m.question_id)',
	);

	$orderby        = sanitize_key( $orderby );
	$order          = sanitize_key( $order );
	$is_valid_sort  = isset( $allowed_orderby[ $orderby ] );
	$is_valid_order = in_array( $order, array( 'asc', 'desc' ), true );

	if ( ! $is_valid_sort || ! $is_valid_order ) {
		$orderby = 'id';
		$order   = 'desc';
	}

	return array(
		'orderby' => $orderby,
		'order'   => $order,
		'column'  => $allowed_orderby[ $orderby ],
	);
}

function qbp_get_quizzes_for_display( $orderby = 'id', $order = 'desc', $offset = 0, $per_page = 20 ) {
	global $wpdb;

	$sort              = qbp_get_quizzes_sort_args( $orderby, $order );
	$quizzes_table     = $wpdb->prefix . 'qbp_quizzes';
	$quiz_topics_table = $wpdb->prefix . 'qbp_quiz_topics';
	$mapping_table     = $wpdb->prefix . 'qbp_quiz_question_mapping';
	$order_sql         = strtoupper( $sort['order'] );
	$secondary_order   = 'q.id' === $sort['column'] ? '' : ', q.id DESC';

	return $wpdb->get_results( $wpdb->prepare(
		"SELECT q.id, q.title, q.layout_style, q.quiz_image, q.is_scored, q.scoring_mode, q.passing_score, q.is_active, q.created_at, qt.quiz_topic_name, COUNT(m.question_id) AS total_questions
		FROM {$quizzes_table} q
		LEFT JOIN {$quiz_topics_table} qt ON q.quiz_topic_id = qt.id
		LEFT JOIN {$mapping_table} m ON q.id = m.quiz_id
		GROUP BY q.id, q.title, q.layout_style, q.quiz_image, q.is_scored, q.scoring_mode, q.passing_score, q.is_active, q.created_at, qt.quiz_topic_name
		ORDER BY {$sort['column']} {$order_sql}{$secondary_order} LIMIT %d OFFSET %d", $per_page, $offset
	) );
}

function qbp_get_quizzes_table_page( $orderby = 'id', $order = 'desc', $page = 1 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_quizzes';
	$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	if ( $wpdb->last_error ) {
		return false;
	}
	$settings = qbp_get_plugin_settings();
	$per_page = $settings['quizzes_per_page'];
	$pagination = qbp_table_pagination( $total, $page, $per_page );
	$rows = qbp_get_quizzes_for_display( $orderby, $order, $pagination['offset'], $per_page );
	return $wpdb->last_error ? false : array( 'rows' => $rows, 'pagination' => $pagination );
}

/** Render the shortcode and its accessible copy control. */
function qbp_render_admin_quiz_shortcode_control( $quiz_id ) {
	$shortcode = '[quizbankpro_quiz id="' . absint( $quiz_id ) . '"]';
	ob_start();
	?>
	<span class="qbp-shortcode" data-copied-text="<?php esc_attr_e( 'Shortcode copied!', 'quizbank-pro' ); ?>" data-copied-tooltip="<?php esc_attr_e( 'Shortcode copied', 'quizbank-pro' ); ?>" data-error-text="<?php esc_attr_e( 'Could not copy. Please select and copy the shortcode manually.', 'quizbank-pro' ); ?>">
		<code><?php echo esc_html( $shortcode ); ?></code>
		<button type="button" class="qbp-copy-shortcode" aria-label="<?php esc_attr_e( 'Copy shortcode', 'quizbank-pro' ); ?>" title="<?php esc_attr_e( 'Copy shortcode', 'quizbank-pro' ); ?>"><svg class="qbp-copy-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M8 18H6a3 3 0 0 1-3-3V5a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v2"/><rect x="8" y="7" width="13" height="15" rx="3"/></svg></button>
		<span class="qbp-copy-status" role="status" aria-live="polite"></span>
	</span>
	<?php
	return ob_get_clean();
}

function qbp_render_quizzes_table_rows( $quizzes ) {
	$destinations = qbp_grid_destinations();
	ob_start();
	?>
	<?php if ( empty( $quizzes ) ) : ?>
		<tr>
			<td colspan="11" class="colspanchange"><?php esc_html_e( 'No quizzes defined yet. Use Add New Quiz to create your first quiz.', 'quizbank-pro' ); ?></td>
		</tr>
	<?php else : ?>
		<?php foreach ( $quizzes as $quiz ) : ?>
			<?php
			$quiz_id      = absint( $quiz->id );
			$delete_nonce = wp_create_nonce( 'qbp_delete_quiz_' . $quiz_id );
			$edit_url     = admin_url( 'admin.php?page=quizbank-pro&action=edit&quiz_id=' . $quiz_id );
			$mapping_url  = admin_url( 'admin.php?page=quizbank-pro&manage_mapping=' . $quiz_id );
			$delete_url   = admin_url( 'admin.php?page=quizbank-pro&action=delete&quiz_id=' . $quiz_id . '&_wpnonce=' . $delete_nonce );
			$is_scored    = ! empty( $quiz->is_scored );
			?>
			<tr class="qbp-row-hover">
				<td><strong><?php echo esc_html( $quiz_id ); ?></strong></td>
				<td style="text-align:center; vertical-align:middle;">
					<?php if ( ! empty( $quiz->quiz_image ) ) : ?>
						<img src="<?php echo esc_url( $quiz->quiz_image ); ?>" class="qbp-table-thumbnail" alt="<?php echo esc_attr( $quiz->title ); ?>">
					<?php else : ?>
						<span class="qbp-thumbnail-placeholder dashicons dashicons-format-image" title="<?php esc_attr_e( 'No Image', 'quizbank-pro' ); ?>"></span>
					<?php endif; ?>
				</td>
				<td>
					<div class="row-title" style="font-weight: 600; color: #2271b1; font-size:14px;"><?php echo esc_html( $quiz->title ); ?></div>
					<div><?php echo qbp_render_admin_quiz_shortcode_control( $quiz_id ); ?></div>
					<div class="row-actions" style="font-size: 12px; padding: 2px 0 0 0;">
						<span class="edit">
							<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'quizbank-pro' ); ?></a> |
						</span>
						<span class="edit">
							<a href="<?php echo esc_url( $mapping_url ); ?>" title="<?php esc_attr_e( 'Assign questions to this quiz', 'quizbank-pro' ); ?>">
								<?php esc_html_e( 'Manage Questions Assignment', 'quizbank-pro' ); ?>
							</a> |
						</span>
						<span class="trash">
							<a href="<?php echo esc_url( $delete_url ); ?>" style="color:#b32d2e;" onclick="return confirm('<?php echo esc_js( __( 'Are you absolutely sure you want to delete this quiz?', 'quizbank-pro' ) ); ?>');">
								<?php esc_html_e( 'Delete', 'quizbank-pro' ); ?>
							</a>
						</span>
					</div>
				</td>
				<td>
					<?php if ( ! empty( $quiz->quiz_topic_name ) ) : ?>
						<span class="qbp-topic-badge" style="display:inline-block; background:#f0f6fc; color:#135e96; border:1px solid #c5d9ed; border-radius:999px; padding:3px 9px; font-size:11px; font-weight:600; line-height:1.4;">
							<?php echo esc_html( $quiz->quiz_topic_name ); ?>
						</span>
					<?php else : ?>
						<span class="qbp-topic-badge qbp-topic-badge-unassigned" style="display:inline-block; background:#f6f7f7; color:#646970; border:1px solid #dcdcde; border-radius:999px; padding:3px 9px; font-size:11px; font-weight:600; line-height:1.4;">
							<?php esc_html_e( 'Unassigned', 'quizbank-pro' ); ?>
						</span>
					<?php endif; ?>
				</td>
				<td>
					<?php echo $is_scored ? esc_html__( 'Yes', 'quizbank-pro' ) : esc_html__( 'No', 'quizbank-pro' ); ?>
				</td>
				<td>
					<?php if ( ! $is_scored ) : ?>
						&mdash;
					<?php elseif ( 'overall' === $quiz->scoring_mode ) : ?>
						<?php esc_html_e( 'Overall', 'quizbank-pro' ); ?>
					<?php elseif ( 'per_section' === $quiz->scoring_mode ) : ?>
						<?php esc_html_e( 'Per Section', 'quizbank-pro' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Not set', 'quizbank-pro' ); ?>
					<?php endif; ?>
				</td>
				<td>
					<?php if ( ! $is_scored ) : ?>
						&mdash;
					<?php elseif ( 'overall' === $quiz->scoring_mode ) : ?>
						<?php echo null === $quiz->passing_score || '' === $quiz->passing_score ? esc_html__( 'Not set', 'quizbank-pro' ) : esc_html( $quiz->passing_score ); ?>
					<?php elseif ( 'per_section' === $quiz->scoring_mode ) : ?>
						<a href="<?php echo esc_url( $mapping_url ); ?>"><?php esc_html_e( 'View Section Passing Score', 'quizbank-pro' ); ?></a>
					<?php else : ?>
						&mdash;
					<?php endif; ?>
				</td>
				<td>
					<?php echo ! empty( $quiz->is_active ) ? esc_html__( 'Active', 'quizbank-pro' ) : esc_html__( 'Inactive', 'quizbank-pro' ); ?>
				</td>
				<td>
					<code><?php echo esc_html( $quiz->layout_style ); ?></code>
				</td>
				<td style="text-align: center;">
					<span class="count-badge" style="background: #2271b1; color: #fff; padding: 2px 8px; border-radius: 10px; font-weight: 600; font-size: 11px;">
						<?php echo esc_html( absint( $quiz->total_questions ) ); ?>
					</span>
				</td>
				<td class="qbp-grid-destination">
					<?php if ( empty( $quiz->is_active ) ) : ?>
						<strong><?php esc_html_e( 'Inactive', 'quizbank-pro' ); ?></strong><br><?php esc_html_e( 'Excluded from grids.', 'quizbank-pro' ); ?>
					<?php else : ?>
						<?php $public_quiz = qbp_get_public_quiz( $quiz_id ); ?>
						<?php if ( ! $public_quiz ) : ?>
							<strong><?php esc_html_e( 'Unable to check quiz', 'quizbank-pro' ); ?></strong>
						<?php elseif ( empty( $public_quiz->questions ) ) : ?>
							<strong><?php esc_html_e( 'No playable questions', 'quizbank-pro' ); ?></strong><br><?php esc_html_e( 'Excluded from grids until answerable questions are assigned.', 'quizbank-pro' ); ?>
						<?php elseif ( empty( $destinations[ $quiz_id ] ) ) : ?>
							<strong><?php esc_html_e( 'No destination found', 'quizbank-pro' ); ?></strong><br><?php esc_html_e( 'Add the quiz shortcode directly to a published, non-password-protected post or page. Synced patterns, templates and page builders may not be detected.', 'quizbank-pro' ); ?>
						<?php else : ?>
							<strong><?php echo count( $destinations[ $quiz_id ] ) > 1 ? esc_html__( 'Multiple destinations', 'quizbank-pro' ) : esc_html__( 'Linked', 'quizbank-pro' ); ?></strong>
							<?php foreach ( $destinations[ $quiz_id ] as $index => $post_id ) : ?>
								<br><?php echo 0 === $index ? esc_html__( 'Grid links to: ', 'quizbank-pro' ) : esc_html__( 'Also found: ', 'quizbank-pro' ); ?><a href="<?php echo esc_url( get_edit_post_link( $post_id, 'raw' ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ?: __( '(no title)', 'quizbank-pro' ) ); ?> (#<?php echo esc_html( $post_id ); ?>)</a>
							<?php endforeach; ?>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php
	return ob_get_clean();
}

function qbp_ajax_sort_quizzes() {
	check_ajax_referer( 'qbp_sort_quizzes', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error(
			array( 'message' => __( 'Unauthorized access.', 'quizbank-pro' ) ),
			403
		);
	}

	$orderby = isset( $_POST['orderby'] ) ? sanitize_key( wp_unslash( (string) $_POST['orderby'] ) ) : 'id';
	$order   = isset( $_POST['order'] ) ? sanitize_key( wp_unslash( (string) $_POST['order'] ) ) : 'desc';
	$sort    = qbp_get_quizzes_sort_args( $orderby, $order );
	$page = isset( $_POST['page_number'] ) ? absint( $_POST['page_number'] ) : 1;
	$result = qbp_get_quizzes_table_page( $sort['orderby'], $sort['order'], $page );
	if ( false === $result ) {
		wp_send_json_error( array( 'message' => __( 'Could not load quizzes.', 'quizbank-pro' ) ), 500 );
	}

	wp_send_json_success(
		array_merge( $result['pagination'], array(
			'rows'    => qbp_render_quizzes_table_rows( $result['rows'] ),
			'orderby' => $sort['orderby'],
			'order'   => $sort['order'],
		) )
	);
}

/** Redirect to the saved quiz, with a user-specific, one-time success notice. */
function qbp_redirect_to_saved_quiz( $quiz_id, $message_type ) {
	$token = wp_generate_uuid4();
	$key   = 'qbp_quiz_notice_' . get_current_user_id() . '_' . $token;
	set_transient( $key, array( 'quiz_id' => $quiz_id, 'type' => $message_type ), 5 * MINUTE_IN_SECONDS );
	$url = add_query_arg(
		array( 'page' => 'quizbank-pro', 'action' => 'edit', 'quiz_id' => $quiz_id, 'qbp_notice' => $token ),
		admin_url( 'admin.php' )
	);
	wp_safe_redirect( $url );
	exit;
}

function qbp_process_quiz_form() {
	if ( ! isset( $_POST['qbp_quiz_action'] ) || ! in_array( $_POST['qbp_quiz_action'], array( 'add_quiz', 'edit_quiz' ), true ) ) {
		return;
	}

	$quiz_action = sanitize_key( wp_unslash( $_POST['qbp_quiz_action'] ) );
	$nonce_action = 'edit_quiz' === $quiz_action ? 'qbp_edit_quiz_verify' : 'qbp_add_quiz_verify';

	if ( ! isset( $_POST['qbp_quiz_nonce'] ) || ! wp_verify_nonce( $_POST['qbp_quiz_nonce'], $nonce_action ) ) {
		wp_die( __( 'Security check failed.', 'quizbank-pro' ) );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( __( 'Unauthorized access.', 'quizbank-pro' ) );
	}

	$quiz_settings = isset( $_POST['qbp_quiz_settings_present'], $_POST['qbp_quiz_settings'] ) && '1' === $_POST['qbp_quiz_settings_present'] && is_array( $_POST['qbp_quiz_settings'] )
		? qbp_sanitize_quiz_settings( wp_unslash( $_POST['qbp_quiz_settings'] ) ) : false;
	if ( false === $quiz_settings ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_settings_invalid', __( 'Quiz settings are missing or invalid. Please reload the form and try again.', 'quizbank-pro' ), 'error' );
		return;
	}

	$target_quiz_id = isset( $_POST['target_quiz_id'] ) ? absint( $_POST['target_quiz_id'] ) : 0;
	$title         = isset( $_POST['quiz_title'] ) ? sanitize_text_field( wp_unslash( $_POST['quiz_title'] ) ) : '';
	if ( isset( $_POST['quiz_description'] ) && ! is_string( $_POST['quiz_description'] ) ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_description_invalid', __( 'Quiz description is invalid.', 'quizbank-pro' ), 'error' );
		return;
	}
	$quiz_description = isset( $_POST['quiz_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['quiz_description'] ) ) : '';
	$quiz_topic_id = isset( $_POST['quiz_topic_id'] ) ? absint( $_POST['quiz_topic_id'] ) : 0;
	$is_active     = ! empty( $_POST['is_active'] ) ? 1 : 0;
	$layout_style = isset( $_POST['layout_style'] ) ? sanitize_key( wp_unslash( $_POST['layout_style'] ) ) : 'paged';
	$allowed_layout_styles = array( 'paged', 'single_scroll' );
	$is_scored = ! empty( $_POST['is_scored'] ) ? 1 : 0;
	$scoring_mode = isset( $_POST['scoring_mode'] ) && is_string( $_POST['scoring_mode'] ) ? wp_unslash( $_POST['scoring_mode'] ) : '';
	$passing_score = null;

	if ( $is_scored && ! in_array( $scoring_mode, array( 'overall', 'per_section' ), true ) ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_scoring_mode_invalid', __( 'Select a scoring mode for a scored quiz.', 'quizbank-pro' ), 'error' );
		return;
	}
	if ( $is_scored && 'overall' === $scoring_mode ) {
		$score_input = isset( $_POST['passing_score'] ) && is_string( $_POST['passing_score'] ) ? trim( wp_unslash( $_POST['passing_score'] ) ) : '';
		if ( ! preg_match( '/\A0*(?:[0-9]|[1-9][0-9]|100)\z/', $score_input ) ) {
			add_settings_error( 'qbp_messages', 'qbp_quiz_passing_score_invalid', __( 'An overall passing score is required and must be a whole number from 0 to 100.', 'quizbank-pro' ), 'error' );
			return;
		}
		$passing_score = (int) $score_input;
	}
	$scoring_mode = $is_scored ? $scoring_mode : null;

	if ( ! in_array( $layout_style, $allowed_layout_styles, true ) ) {
		$layout_style = 'paged';
	}

	if ( empty( $title ) || empty( $quiz_topic_id ) ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_empty', __( 'Quiz title and topic are required.', 'quizbank-pro' ), 'error' );
		return;
	}

	if ( mb_strlen( $title, 'UTF-8' ) > 255 ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_title_too_long', __( 'Quiz title cannot exceed 255 characters.', 'quizbank-pro' ), 'error' );
		return;
	}
	if ( mb_strlen( $quiz_description, 'UTF-8' ) > 150 ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_description_too_long', __( 'Quiz description cannot exceed 150 characters.', 'quizbank-pro' ), 'error' );
		return;
	}

	global $wpdb;
	$table_name        = $wpdb->prefix . 'qbp_quizzes';
	$table_quiz_topics = $wpdb->prefix . 'qbp_quiz_topics';
	$topic_exists      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$table_quiz_topics} WHERE id = %d AND is_active = 1", $quiz_topic_id ) );

	if ( ! $topic_exists ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_topic_invalid', __( 'Please select a valid active quiz topic.', 'quizbank-pro' ), 'error' );
		return;
	}

	$existing_quiz = null;
	if ( 'edit_quiz' === $quiz_action ) {
		if ( empty( $target_quiz_id ) ) {
			add_settings_error( 'qbp_messages', 'qbp_quiz_missing', __( 'Unable to identify the quiz to update.', 'quizbank-pro' ), 'error' );
			return;
		}

		$existing_quiz = $wpdb->get_row( $wpdb->prepare( "SELECT id, quiz_image, quiz_settings FROM {$table_name} WHERE id = %d", $target_quiz_id ) );
		if ( ! $existing_quiz ) {
			add_settings_error( 'qbp_messages', 'qbp_quiz_not_found', __( 'Quiz not found.', 'quizbank-pro' ), 'error' );
			return;
		}
	}

	$stored_settings = qbp_decode_quiz_settings( $existing_quiz ? $existing_quiz->quiz_settings : null );
	if ( false === $stored_settings ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_settings_corrupt', __( 'The saved quiz settings are invalid. They were not overwritten; please contact an administrator.', 'quizbank-pro' ), 'error' );
		return;
	}
	foreach ( $quiz_settings as $key => $value ) {
		$stored_settings->$key = $value;
	}
	$settings_json = wp_json_encode( $stored_settings );
	if ( false === $settings_json ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_settings_encode', __( 'Quiz settings could not be encoded. The quiz was not saved.', 'quizbank-pro' ), 'error' );
		return;
	}

	// Safe WordPress Media Upload Handling for quiz_image
	$quiz_image_url = $existing_quiz ? $existing_quiz->quiz_image : null;
	$remove_quiz_image = ! empty( $_POST['remove_quiz_image'] );

	if ( $remove_quiz_image ) {
		$quiz_image_url = null;
	}

	if ( ! empty( $_FILES['quiz_image']['name'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Upload file to the standard WordPress uploads folder and add it to media attachments library
		$attachment_id = media_handle_upload( 'quiz_image', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			add_settings_error( 'qbp_messages', 'qbp_quiz_upload_fail', __( 'Quiz Image Upload Error: ', 'quizbank-pro' ) . $attachment_id->get_error_message(), 'error' );
			return;
		} else {
			// Extract full original storage path URL string to persist inside custom schema string entry
			$quiz_image_url = wp_get_attachment_url( $attachment_id );
		}
	}

	$current_time = current_time( 'mysql', 1 ); // Explicit UTC standard timestamping

	if ( 'edit_quiz' === $quiz_action ) {
		$sections_table = $wpdb->prefix . 'qbp_quiz_sections';
		$transaction_started = false;
		if ( ! $is_scored ) {
			foreach ( array( $table_name, $sections_table ) as $transaction_table ) {
				$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $transaction_table ) );
				if ( 'innodb' !== strtolower( (string) $engine ) ) {
					add_settings_error( 'qbp_messages', 'qbp_quiz_update_failed', __( 'Quiz and section tables must support transactions to disable scoring.', 'quizbank-pro' ), 'error' );
					return;
				}
			}
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				add_settings_error( 'qbp_messages', 'qbp_quiz_update_failed', __( 'Could not start the quiz update transaction.', 'quizbank-pro' ), 'error' );
				return;
			}
			$transaction_started = true;
			$locked_quiz = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table_name} WHERE id = %d FOR UPDATE", $target_quiz_id ) );
			if ( ! $locked_quiz || $wpdb->last_error ) {
				$wpdb->query( 'ROLLBACK' );
				add_settings_error( 'qbp_messages', 'qbp_quiz_update_failed', __( 'Could not lock the quiz for updating.', 'quizbank-pro' ), 'error' );
				return;
			}
		}
		$updated = $wpdb->update(
			$table_name,
			array(
				'quiz_topic_id' => $quiz_topic_id,
				'title'        => $title,
				'quiz_description' => $quiz_description,
				'layout_style' => $layout_style,
				'quiz_image'   => $quiz_image_url,
				'is_scored'    => $is_scored,
				'scoring_mode' => $scoring_mode,
				'passing_score' => $passing_score,
				'is_active'    => $is_active,
				'quiz_settings' => $settings_json,
				'modified_at'  => $current_time,
			),
			array( 'id' => $target_quiz_id ),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);

		if ( false !== $updated && $transaction_started ) {
			$updated = $wpdb->update(
				$sections_table,
				array( 'is_scored' => 0, 'passing_score' => null, 'modified_at' => $current_time ),
				array( 'quiz_id' => $target_quiz_id ),
				array( '%d', '%d', '%s' ),
				array( '%d' )
			);
			if ( false !== $updated && false === $wpdb->query( 'COMMIT' ) ) {
				$updated = false;
			}
		}
		if ( false !== $updated ) {
			qbp_redirect_to_saved_quiz( $target_quiz_id, 'updated' );
		}
		if ( $transaction_started ) {
			$wpdb->query( 'ROLLBACK' );
		}

		add_settings_error( 'qbp_messages', 'qbp_quiz_update_failed', __( 'Database update failed.', 'quizbank-pro' ), 'error' );
		return;
	}

	$sections_table = $wpdb->prefix . 'qbp_quiz_sections';
	foreach ( array( $table_name, $sections_table ) as $transaction_table ) {
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $transaction_table ) );
		if ( 'innodb' !== strtolower( (string) $engine ) ) {
			add_settings_error( 'qbp_messages', 'qbp_quiz_failed', __( 'Quiz and section tables must support transactions.', 'quizbank-pro' ), 'error' );
			return;
		}
	}
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_failed', __( 'Could not start the quiz creation transaction.', 'quizbank-pro' ), 'error' );
		return;
	}
	$inserted = $wpdb->insert(
		$table_name,
		array(
			'quiz_topic_id' => $quiz_topic_id,
			'title'        => $title,
			'quiz_description' => $quiz_description,
			'layout_style' => $layout_style,
			'quiz_image'   => $quiz_image_url,
			'is_scored'    => $is_scored,
			'scoring_mode' => $scoring_mode,
			'passing_score' => $passing_score,
			'is_active'    => $is_active,
			'quiz_settings' => $settings_json,
			'created_at'   => $current_time,
			'modified_at'  => $current_time,
		),
		array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
	);

	$new_quiz_id = $inserted ? (int) $wpdb->insert_id : 0;
	$section_inserted = $new_quiz_id && $wpdb->insert( $sections_table, array( 'quiz_id' => $new_quiz_id, 'title' => __( 'Section 1', 'quizbank-pro' ), 'is_scored' => 0, 'passing_score' => null, 'is_active' => 1, 'sort_order' => 0, 'created_at' => $current_time, 'modified_at' => $current_time ), array( '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s' ) );
	if ( $section_inserted && false !== $wpdb->query( 'COMMIT' ) ) {
		qbp_redirect_to_saved_quiz( $new_quiz_id, 'created' );
	}
	$wpdb->query( 'ROLLBACK' );
	add_settings_error( 'qbp_messages', 'qbp_quiz_failed', __( 'Quiz and default section could not be created.', 'quizbank-pro' ), 'error' );
}

function qbp_process_quiz_delete() {
	$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

	if ( 'quizbank-pro' !== $page || 'delete' !== $action || ! isset( $_GET['quiz_id'] ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( __( 'Unauthorized access.', 'quizbank-pro' ) );
	}

	$quiz_id = absint( $_GET['quiz_id'] );
	if ( empty( $quiz_id ) ) {
		return;
	}

	if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'qbp_delete_quiz_' . $quiz_id ) ) {
		wp_die( __( 'Security check failed.', 'quizbank-pro' ) );
	}

	global $wpdb;
	$table_name = $wpdb->prefix . 'qbp_quizzes';

	$deleted = $wpdb->delete(
		$table_name,
		array( 'id' => $quiz_id ),
		array( '%d' )
	);

	if ( false !== $deleted && $deleted > 0 ) {
		add_settings_error( 'qbp_messages', 'qbp_quiz_deleted', __( 'Quiz deleted successfully.', 'quizbank-pro' ), 'updated' );
	} else {
		add_settings_error( 'qbp_messages', 'qbp_quiz_delete_failed', __( 'Unable to delete quiz.', 'quizbank-pro' ), 'error' );
	}

	wp_safe_redirect( admin_url( 'admin.php?page=quizbank-pro' ) );
	exit;
}
