<?php
if ( ! defined( "ABSPATH" ) ) exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'QuizBank Pro Dashboard', 'quizbank-pro' ); ?></h1>
	<?php
	qbp_render_admin_tabs( 'qbp-quiz-topics' );
	settings_errors( 'qbp_messages' );
	?>

	<div id="col-container" class="wp-clearfix" style="margin-top: 20px;">

		<!-- LEFT COLUMN: Dynamic Context Switch Form -->
		<div id="col-left" style="width: 35%; float: left;">
			<div class="form-wrap">
				<?php if ( $is_edit_mode ) : ?>
					<h2><?php esc_html_e( 'Edit Quiz Topic', 'quizbank-pro' ); ?></h2>
					<form method="POST" action="">
						<?php wp_nonce_field( 'qbp_quiz_topic_form_verify', 'qbp_quiz_topic_nonce' ); ?>
						<input type="hidden" name="qbp_quiz_topic_action" value="edit_quiz_topic">
						<input type="hidden" name="target_quiz_topic_id" value="<?php echo esc_attr( $target_quiz_topic_id ); ?>">

						<div class="form-field form-required">
							<label for="quiz_topic_name"><?php esc_html_e( 'Quiz Topic Name', 'quizbank-pro' ); ?></label>
							<input type="text" name="quiz_topic_name" id="quiz_topic_name" value="<?php echo esc_attr( $edit_quiz_topic_name ); ?>" required style="max-width: 100%;">
						</div>

						<div style="margin-top: 15px;">
							<?php submit_button( __( 'Update Quiz Topic', 'quizbank-pro' ), 'primary', 'submit', false ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=qbp-quiz-topics' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></a>
						</div>
					</form>
				<?php else : ?>
					<h2><?php esc_html_e( 'Add New Quiz Topic', 'quizbank-pro' ); ?></h2>
					<form method="POST" action="">
						<?php wp_nonce_field( 'qbp_quiz_topic_form_verify', 'qbp_quiz_topic_nonce' ); ?>
						<input type="hidden" name="qbp_quiz_topic_action" value="add_quiz_topic">

						<div class="form-field form-required">
							<label for="quiz_topic_name"><?php esc_html_e( 'Quiz Topic Name', 'quizbank-pro' ); ?></label>
							<input type="text" name="quiz_topic_name" id="quiz_topic_name" required style="max-width: 100%;">
						</div>

						<?php submit_button( __( 'Save Quiz Topic', 'quizbank-pro' ) ); ?>
					</form>
				<?php endif; ?>
			</div>
		</div>

		<!-- RIGHT COLUMN: Inventory with Row Actions Buttons -->
		<div id="col-right" style="width: 62%; float: right;">
			<table id="qbp-quiz_topics-table" class="wp-list-table widefat fixed striped table-view-list qbp-paginated-table">
				<thead>
					<tr>
						<th scope="col" style="width: 15%;"><?php esc_html_e( 'ID', 'quizbank-pro' ); ?></th>
						<th scope="col" style="width: 55%;"><?php esc_html_e( 'Name', 'quizbank-pro' ); ?></th>
						<th scope="col" style="width: 30%;"><?php esc_html_e( 'Created (EST)', 'quizbank-pro' ); ?></th>
					</tr>
				</thead>
				<tbody id="qbp-quiz_topics-table-body">
					<?php if ( $table_load_failed ) : ?><tr><td colspan="3"><?php esc_html_e( 'Could not load topics.', 'quizbank-pro' ); ?></td></tr><?php else : echo qbp_render_topic_table_rows( 'quiz_topics', $quiz_topics ); endif; ?>
				</tbody>
			</table>
            <?php qbp_render_table_pagination( $table_pagination, 'quiz_topics' ); ?>
		</div>
	</div>
</div>