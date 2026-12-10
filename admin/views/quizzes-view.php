<?php
if ( ! defined( "ABSPATH" ) ) exit;

$quizzes_sort    = isset( $qbp_quizzes_sort ) && is_array( $qbp_quizzes_sort ) ? $qbp_quizzes_sort : array( 'orderby' => 'id', 'order' => 'desc' );
$current_orderby = isset( $quizzes_sort['orderby'] ) ? sanitize_key( $quizzes_sort['orderby'] ) : 'id';
$current_order   = isset( $quizzes_sort['order'] ) ? sanitize_key( $quizzes_sort['order'] ) : 'desc';
$sortable_header = function( $column, $label ) use ( $current_orderby, $current_order ) {
    $column        = sanitize_key( $column );
    $is_active     = $current_orderby === $column;
    $current_order = 'asc' === $current_order ? 'asc' : 'desc';
    $next_order    = $is_active && 'asc' === $current_order ? 'desc' : 'asc';
    $arrow         = 'desc' === $current_order ? '&uarr;' : '&darr;';

    ob_start();
    ?>
    <button
        type="button"
        class="qbp-sort-button<?php echo $is_active ? ' is-active' : ''; ?>"
        data-sort-column="<?php echo esc_attr( $column ); ?>"
        data-sort-next-order="<?php echo esc_attr( $next_order ); ?>"
        aria-sort="<?php echo $is_active ? esc_attr( 'desc' === $current_order ? 'descending' : 'ascending' ) : 'none'; ?>"
    >
        <span><?php echo esc_html( $label ); ?></span>
        <span class="qbp-sort-arrow" aria-hidden="true"><?php echo $is_active ? $arrow : ''; ?></span>
    </button>
    <?php
    return ob_get_clean();
};
?>
<div class="wrap">
    <h1><?php esc_html_e( 'QuizBank Pro Dashboard', 'quizbank-pro' ); ?></h1>
    <?php 
    qbp_render_admin_tabs( 'quizbank-pro' ); 
    settings_errors( 'qbp_messages' );

    $is_edit_mode = false;
    $edit_quiz    = null;
    $action       = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
    $is_mapping_page = isset( $_GET['manage_mapping'] );
    $is_add_page = ! $is_mapping_page && 'add' === $action;
    $is_edit_page = ! $is_mapping_page && 'edit' === $action;
    $list_url = admin_url( 'admin.php?page=quizbank-pro' );
    $target_title = null;

    if ( isset( $_GET['quiz_id'] ) && $is_edit_page ) {
        $target_quiz_id = absint( wp_unslash( $_GET['quiz_id'] ) );
        if ( $target_quiz_id ) {
            $edit_quiz = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, quiz_description, quiz_topic_id, layout_style, quiz_image, is_scored, scoring_mode, passing_score, is_active, quiz_settings FROM {$quizzes_table} WHERE id = %d", $target_quiz_id ) );
            $is_edit_mode = (bool) $edit_quiz;
        }
    }

    if ( $is_mapping_page && $active_quiz_id ) {
        $mapping_quiz = $wpdb->get_row( $wpdb->prepare( "SELECT title, is_scored, scoring_mode FROM {$quizzes_table} WHERE id = %d", $active_quiz_id ) );
        $target_title = $mapping_quiz ? $mapping_quiz->title : null;
    }

    if ( $is_edit_mode && isset( $_GET['qbp_notice'] ) && is_string( $_GET['qbp_notice'] ) ) {
        $notice_token = sanitize_text_field( wp_unslash( $_GET['qbp_notice'] ) );
        if ( preg_match( '/\A[a-f0-9-]{36}\z/', $notice_token ) ) {
            $notice_key = 'qbp_quiz_notice_' . get_current_user_id() . '_' . $notice_token;
            $notice = get_transient( $notice_key );
            if ( is_array( $notice ) && isset( $notice['quiz_id'], $notice['type'] ) && (int) $notice['quiz_id'] === (int) $edit_quiz->id && in_array( $notice['type'], array( 'created', 'updated' ), true ) ) {
                delete_transient( $notice_key );
                $notice_message = 'created' === $notice['type'] ? __( 'Quiz created successfully!', 'quizbank-pro' ) : __( 'Quiz updated successfully!', 'quizbank-pro' );
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $notice_message ) . '</p></div>';
            }
        }
    }

    $submitted_quiz_form = isset( $_POST['qbp_quiz_action'] ) && (
        ( $is_add_page && 'add_quiz' === $_POST['qbp_quiz_action'] ) ||
        ( $is_edit_mode && 'edit_quiz' === $_POST['qbp_quiz_action'] && isset( $_POST['target_quiz_id'] ) && absint( $_POST['target_quiz_id'] ) === (int) $edit_quiz->id )
    );
    $form_title = $is_edit_mode ? $edit_quiz->title : '';
    $form_description = $is_edit_mode && null !== $edit_quiz->quiz_description ? $edit_quiz->quiz_description : '';
    $form_topic_id = $is_edit_mode ? (int) $edit_quiz->quiz_topic_id : 0;
    $form_passing_score = $is_edit_mode && null !== $edit_quiz->passing_score ? (string) $edit_quiz->passing_score : '';
    $form_is_scored = $is_edit_mode ? (int) $edit_quiz->is_scored : 0;
    $form_scoring_mode = $is_edit_mode && null !== $edit_quiz->scoring_mode ? $edit_quiz->scoring_mode : '';
    $form_is_active = $is_edit_mode ? (int) $edit_quiz->is_active : 1;
    $form_layout_style = $is_edit_mode ? $edit_quiz->layout_style : 'paged';
    $form_quiz_settings = qbp_get_quiz_settings( $edit_quiz );
    if ( $submitted_quiz_form ) {
        $form_title = isset( $_POST['quiz_title'] ) && is_string( $_POST['quiz_title'] ) ? sanitize_text_field( wp_unslash( $_POST['quiz_title'] ) ) : '';
        $form_description = isset( $_POST['quiz_description'] ) && is_string( $_POST['quiz_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['quiz_description'] ) ) : '';
        $form_topic_id = isset( $_POST['quiz_topic_id'] ) ? absint( $_POST['quiz_topic_id'] ) : 0;
        $form_passing_score = isset( $_POST['passing_score'] ) && is_string( $_POST['passing_score'] ) ? wp_unslash( $_POST['passing_score'] ) : '';
        $form_is_scored = ! empty( $_POST['is_scored'] ) ? 1 : 0;
        $form_scoring_mode = isset( $_POST['scoring_mode'] ) && is_string( $_POST['scoring_mode'] ) ? sanitize_key( wp_unslash( $_POST['scoring_mode'] ) ) : '';
        $form_is_active = ! empty( $_POST['is_active'] ) ? 1 : 0;
        $form_layout_style = isset( $_POST['layout_style'] ) && is_string( $_POST['layout_style'] ) ? sanitize_key( wp_unslash( $_POST['layout_style'] ) ) : 'paged';
        $submitted_settings = isset( $_POST['qbp_quiz_settings'] ) && is_array( $_POST['qbp_quiz_settings'] ) ? qbp_sanitize_quiz_settings( wp_unslash( $_POST['qbp_quiz_settings'] ) ) : false;
        if ( false !== $submitted_settings ) {
            $form_quiz_settings = $submitted_settings;
        }
    }
    ?>

    <?php if ( ( $is_edit_page && ! $is_edit_mode ) || ( $is_mapping_page && ( ! $active_quiz_id || null === $target_title ) ) ) : ?>
        <div class="notice notice-error inline"><p><?php esc_html_e( 'Quiz not found.', 'quizbank-pro' ); ?></p></div>
        <p><a href="<?php echo esc_url( $list_url ); ?>" class="button"><?php esc_html_e( 'Back to Manage Quizzes', 'quizbank-pro' ); ?></a></p>
    <?php elseif ( $is_mapping_page || $is_edit_page || $is_add_page ) : ?>
        <div class="qbp-quiz-form-page<?php echo $is_mapping_page ? ' qbp-mapping-page' : ''; ?>">
            <?php if ( $is_mapping_page ) :
                $sections_table = $wpdb->prefix . 'qbp_quiz_sections';
                $section_scoring_enabled = ! empty( $mapping_quiz->is_scored ) && 'per_section' === $mapping_quiz->scoring_mode;
                $sections = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$sections_table} WHERE quiz_id = %d ORDER BY sort_order, id", $active_quiz_id ) );
                $mapping_load_failed = ! empty( $wpdb->last_error );
                $mapping_rows = $wpdb->get_results( $wpdb->prepare( "SELECT section_id, question_id FROM {$mapping_table} WHERE quiz_id = %d ORDER BY sort_order, question_id", $active_quiz_id ) );
                $mapping_load_failed = $mapping_load_failed || ! empty( $wpdb->last_error );
                $mapping_revision = qbp_get_section_revision( $active_quiz_id, array( 'is_scored' => $mapping_quiz->is_scored, 'scoring_mode' => $mapping_quiz->scoring_mode ) );
                $mapping_load_failed = $mapping_load_failed || false === $mapping_revision;
                $section_drafts = array();
                foreach ( (array) $sections as $section ) {
                    $section_drafts[] = array( 'key' => (string) $section->id, 'title' => $section->title, 'active' => (bool) $section->is_active, 'scored' => (bool) $section->is_scored, 'score' => null === $section->passing_score ? '' : (string) $section->passing_score, 'questions' => array() );
                }
                if ( ! $section_drafts ) {
                    $section_drafts[] = array( 'key' => 'new-1', 'title' => __( 'Section 1', 'quizbank-pro' ), 'active' => true, 'scored' => false, 'score' => '', 'questions' => array() );
                }
                $draft_indexes = array();
                foreach ( $section_drafts as $index => $draft ) {
                    $draft_indexes[ $draft['key'] ] = $index;
                }
                foreach ( (array) $mapping_rows as $row ) {
                    $key = null === $row->section_id ? $section_drafts[0]['key'] : (string) $row->section_id;
                    if ( ! isset( $draft_indexes[ $key ] ) ) {
                        $mapping_load_failed = true;
                        continue;
                    }
                    $section_drafts[ $draft_indexes[ $key ] ]['questions'][] = (string) $row->question_id;
                }
                $requested_section = isset( $_GET['section_id'] ) ? (string) absint( $_GET['section_id'] ) : '';
                $active_key = isset( $draft_indexes[ $requested_section ] ) ? $requested_section : $section_drafts[0]['key'];
                $submitted_draft = isset( $_POST['qbp_sections_json'] ) && is_string( $_POST['qbp_sections_json'] ) ? qbp_parse_sections_draft( wp_unslash( $_POST['qbp_sections_json'] ), false ) : false;
                $deleted_draft = isset( $_POST['qbp_deleted_sections_json'] ) ? qbp_parse_mapping_ids( wp_unslash( $_POST['qbp_deleted_sections_json'] ) ) : array();
                if ( false !== $submitted_draft ) {
                    $section_drafts = $submitted_draft;
                    $active_key = isset( $_POST['qbp_active_section'] ) && is_string( $_POST['qbp_active_section'] ) ? wp_unslash( $_POST['qbp_active_section'] ) : $section_drafts[0]['key'];
                    if ( isset( $_POST['qbp_mapping_revision'] ) && is_string( $_POST['qbp_mapping_revision'] ) && preg_match( '/\A[a-f0-9]{64}\z/', $_POST['qbp_mapping_revision'] ) ) {
                        $mapping_revision = wp_unslash( $_POST['qbp_mapping_revision'] );
                    }
                }
                if ( empty( $mapping_quiz->is_scored ) ) {
                    foreach ( $section_drafts as &$section_draft ) {
                        $section_draft['scored'] = false;
                        $section_draft['score'] = '';
                    }
                    unset( $section_draft );
                }
                $question_topics_table = $wpdb->prefix . 'qbp_question_topics';
                $mapping_topics = $wpdb->get_results( "SELECT id, question_topic_name, is_active FROM {$question_topics_table} ORDER BY question_topic_name ASC, id ASC" );
                $mapping_load_failed = $mapping_load_failed || ! empty( $wpdb->last_error );
                $draft_load_failed = ( isset( $_POST['qbp_sections_json'] ) && false === $submitted_draft ) || false === $deleted_draft;
                ?>
                <div class="form-wrap qbp-mapping-form">
                    <h2><?php printf( esc_html__( 'Manage Question Assignment: %s', 'quizbank-pro' ), esc_html( $target_title ) ); ?></h2>
                    <nav class="qbp-section-tabs" aria-label="<?php esc_attr_e( 'Quiz sections', 'quizbank-pro' ); ?>"></nav>
                    <p class="description"><?php esc_html_e( 'Drag section tabs to reorder them, or use the move buttons in the section settings. Save to apply changes.', 'quizbank-pro' ); ?></p>
                    <span id="qbp-section-order-status" class="screen-reader-text" role="status" aria-live="polite"></span>
                    <?php if ( $mapping_load_failed ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'Questions could not be loaded. Assignments cannot be saved; please try again.', 'quizbank-pro' ); ?></p></div><?php endif; ?>
                    <?php if ( $draft_load_failed ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'The submitted draft could not be restored. Saving is disabled to protect existing assignments; reload the page to continue.', 'quizbank-pro' ); ?></p></div><?php endif; ?>
                    <form method="POST" action="" id="qbp-mapping-form" data-section-scoring-enabled="<?php echo $section_scoring_enabled ? '1' : '0'; ?>" data-load-failed="<?php echo $mapping_load_failed || $draft_load_failed ? '1' : '0'; ?>" data-submitted="<?php echo isset( $_POST['qbp_sections_json'] ) ? '1' : '0'; ?>">
                        <?php wp_nonce_field( 'qbp_save_map_verify', 'qbp_map_nonce' ); ?>
                        <input type="hidden" name="qbp_map_action" value="save_mapping">
                        <input type="hidden" name="target_quiz_id" value="<?php echo esc_attr( $active_quiz_id ); ?>">
                        <input type="hidden" name="qbp_active_section" value="<?php echo esc_attr( $active_key ); ?>">
                        <input type="hidden" name="qbp_mapping_ready" value="0">
                        <input type="hidden" name="qbp_mapping_revision" value="<?php echo esc_attr( $mapping_revision ); ?>">
                        <input type="hidden" name="qbp_sections_json" value="<?php echo esc_attr( wp_json_encode( $section_drafts ) ); ?>">
                        <input type="hidden" name="qbp_deleted_sections_json" value="<?php echo esc_attr( wp_json_encode( false === $deleted_draft ? array() : $deleted_draft ) ); ?>">
                        <div class="qbp-section-settings">
	                            <div><label for="qbp-section-title"><?php esc_html_e( 'Section title', 'quizbank-pro' ); ?></label><input id="qbp-section-title" name="section_title" type="text" maxlength="255" required value=""></div>
	                            <div><label for="qbp-section-active"><input id="qbp-section-active" name="section_is_active" type="checkbox" value="1" aria-describedby="qbp-section-active-description"> <?php esc_html_e( 'Is active', 'quizbank-pro' ); ?></label><span class="description" id="qbp-section-active-description"><?php esc_html_e( 'Inactive sections and their questions are hidden from the public quiz and excluded from results.', 'quizbank-pro' ); ?></span></div>
	                            <div><label for="qbp-section-scored"><input id="qbp-section-scored" name="section_is_scored" type="checkbox" value="1" disabled aria-describedby="qbp-section-scored-description"> <?php esc_html_e( 'Is scored', 'quizbank-pro' ); ?></label><span class="description" id="qbp-section-scored-description"><?php echo esc_html( $section_scoring_enabled ? __( 'Choose whether this section is scored. Section settings are available because the quiz uses Per section scoring.', 'quizbank-pro' ) : ( ! empty( $mapping_quiz->is_scored ) ? __( 'Unavailable in Overall mode; saved section scoring settings are preserved.', 'quizbank-pro' ) : __( 'Unavailable for an unscored quiz. Saving a quiz as unscored clears all section scoring settings. Enable scoring and choose Per section to configure them.', 'quizbank-pro' ) ) ); ?></span></div>
	                            <div><label for="qbp-section-score"><?php esc_html_e( 'Passing score (%)', 'quizbank-pro' ); ?></label><input id="qbp-section-score" name="section_passing_score" type="text" inputmode="numeric" pattern="0*(?:[0-9]|[1-9][0-9]|100)" value="" disabled aria-describedby="qbp-section-score-description"><span class="description" id="qbp-section-score-description"><?php esc_html_e( 'Enter a whole number from 0 to 100 for each scored section. A section may be saved without a score, but the public quiz cannot produce a pass/fail verdict until one is set.', 'quizbank-pro' ); ?></span></div>
	                            <div class="qbp-section-actions"><button type="button" class="button" id="qbp-section-move-left"><?php esc_html_e( 'Move section left', 'quizbank-pro' ); ?></button><button type="button" class="button" id="qbp-section-move-right"><?php esc_html_e( 'Move section right', 'quizbank-pro' ); ?></button><button type="button" class="button qbp-section-delete" id="qbp-section-delete" aria-describedby="qbp-section-delete-help"><?php esc_html_e( 'Delete Section', 'quizbank-pro' ); ?></button><span class="description" id="qbp-section-delete-help"><?php esc_html_e( 'A quiz must have at least one section. Changes apply when saved.', 'quizbank-pro' ); ?></span></div>
	                        </div>
	                        <p class="description"><?php esc_html_e( 'In Per section mode, every active scored section needs a passing score and at least one answerable question for a public pass/fail result. Unscored and inactive sections do not affect the verdict.', 'quizbank-pro' ); ?></p>
	                        <p class="description"><?php esc_html_e( 'Questions assigned to another section are unavailable here. Remove them there before adding them to this section.', 'quizbank-pro' ); ?></p>
                        <p class="description"><?php esc_html_e( 'Add or remove questions, then drag assigned questions or use the arrows to change their order. Save to apply your changes.', 'quizbank-pro' ); ?></p>
                        <p class="description"><?php esc_html_e( 'Drag questions within a page, or use the arrows to move them across pages.', 'quizbank-pro' ); ?></p>
                        <p class="description"><?php esc_html_e( 'When filtering assigned questions, arrows move a question in the full section order, including questions hidden by the filter. Dragging moves it relative to the visible target in that full order.', 'quizbank-pro' ); ?></p>
                        <noscript><p class="notice notice-error inline"><?php esc_html_e( 'JavaScript is required to edit assignments.', 'quizbank-pro' ); ?></p></noscript>
                        <div id="qbp-mapping-error" class="notice notice-error inline" role="alert" hidden><p></p><p><button type="button" class="button" id="qbp-mapping-retry"><?php esc_html_e( 'Retry loading questions', 'quizbank-pro' ); ?></button></p></div>
                        <div class="qbp-mapping-columns">
                            <section class="qbp-mapping-column" aria-labelledby="qbp-available-heading">
                                <h3 id="qbp-available-heading"><?php esc_html_e( 'Available Questions', 'quizbank-pro' ); ?></h3>
                                <div class="qbp-mapping-filter" data-column="available">
                                    <label for="qbp-available-topic"><?php esc_html_e( 'Question Topic', 'quizbank-pro' ); ?></label>
                                    <select id="qbp-available-topic" class="qbp-mapping-topic"><option value=""><?php esc_html_e( 'All Topics', 'quizbank-pro' ); ?></option><?php foreach ( (array) $mapping_topics as $topic ) : ?><option value="<?php echo esc_attr( $topic->id ); ?>"><?php echo esc_html( $topic->question_topic_name . ( empty( $topic->is_active ) ? ' (' . __( 'Inactive', 'quizbank-pro' ) . ')' : '' ) ); ?></option><?php endforeach; ?></select>
                                    <button type="button" class="button qbp-mapping-search"><?php esc_html_e( 'Search', 'quizbank-pro' ); ?></button>
                                </div>
                                <p class="qbp-mapping-empty" id="qbp-available-empty" hidden><?php esc_html_e( 'No available questions match this filter.', 'quizbank-pro' ); ?></p>
                                <ul id="qbp-available-questions" class="qbp-mapping-list" aria-busy="true"></ul>
                                <div class="qbp-mapping-pagination" data-column="available"><button type="button" class="button qbp-page-prev" disabled><?php esc_html_e( 'Previous', 'quizbank-pro' ); ?></button><span class="qbp-page-status" aria-live="polite"></span><button type="button" class="button qbp-page-next" disabled><?php esc_html_e( 'Next', 'quizbank-pro' ); ?></button></div>
                            </section>
                            <section class="qbp-mapping-column" aria-labelledby="qbp-assigned-heading">
                                <h3 id="qbp-assigned-heading"><?php esc_html_e( 'Assigned Questions', 'quizbank-pro' ); ?></h3>
                                <div class="qbp-mapping-filter" data-column="assigned">
                                    <label for="qbp-assigned-topic"><?php esc_html_e( 'Question Topic', 'quizbank-pro' ); ?></label>
                                    <select id="qbp-assigned-topic" class="qbp-mapping-topic"><option value=""><?php esc_html_e( 'All Topics', 'quizbank-pro' ); ?></option><?php foreach ( (array) $mapping_topics as $topic ) : ?><option value="<?php echo esc_attr( $topic->id ); ?>"><?php echo esc_html( $topic->question_topic_name . ( empty( $topic->is_active ) ? ' (' . __( 'Inactive', 'quizbank-pro' ) . ')' : '' ) ); ?></option><?php endforeach; ?></select>
                                    <button type="button" class="button qbp-mapping-search"><?php esc_html_e( 'Search', 'quizbank-pro' ); ?></button>
                                </div>
                                <p class="qbp-mapping-empty" id="qbp-assigned-empty" hidden><?php esc_html_e( 'No assigned questions match this filter.', 'quizbank-pro' ); ?></p>
                                <ul id="qbp-assigned-questions" class="qbp-mapping-list" aria-busy="true"></ul>
                                <div class="qbp-mapping-pagination" data-column="assigned"><button type="button" class="button qbp-page-prev" disabled><?php esc_html_e( 'Previous', 'quizbank-pro' ); ?></button><span class="qbp-page-status" aria-live="polite"></span><button type="button" class="button qbp-page-next" disabled><?php esc_html_e( 'Next', 'quizbank-pro' ); ?></button></div>
                            </section>
                        </div>
                        <div class="qbp-quiz-form-actions">
                            <button type="submit" class="button button-primary" id="qbp-save-mapping" disabled><?php esc_html_e( 'Save Sections and Assignments', 'quizbank-pro' ); ?></button>
                            <a href="<?php echo esc_url( $list_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Back to Manage Quizzes', 'quizbank-pro' ); ?></a>
                        </div>
                    </form>
                </div>
            <?php elseif ( $is_edit_mode ) : ?>
                <div class="form-wrap">
                    <h2><?php esc_html_e( 'Edit Quiz', 'quizbank-pro' ); ?></h2>
                    <p><strong><?php esc_html_e( 'Shortcode:', 'quizbank-pro' ); ?></strong> <?php echo qbp_render_admin_quiz_shortcode_control( $edit_quiz->id ); ?></p>
                    <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=quizbank-pro&manage_mapping=' . absint( $edit_quiz->id ) ) ); ?>"><?php esc_html_e( 'Manage Questions Assignment', 'quizbank-pro' ); ?></a></p>
                    <?php if ( empty( $quiz_topics ) ) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e( 'Please create at least one Quiz Topic before editing quizzes.', 'quizbank-pro' ); ?></p></div>
                        <p><a href="<?php echo esc_url( $list_url ); ?>" class="button"><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></a></p>
                    <?php else : ?>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <?php wp_nonce_field( 'qbp_edit_quiz_verify', 'qbp_quiz_nonce' ); ?>
                            <input type="hidden" name="qbp_quiz_action" value="edit_quiz">
                            <input type="hidden" name="target_quiz_id" value="<?php echo esc_attr( $edit_quiz->id ); ?>">
                        
                            <div class="form-field form-required">
                                <label for="quiz_title"><?php esc_html_e( 'Quiz Title', 'quizbank-pro' ); ?></label>
                                <input type="text" name="quiz_title" id="quiz_title" value="<?php echo esc_attr( $form_title ); ?>" required style="max-width: 100%;">
                                <p><?php esc_html_e( 'The display name for your quiz module instance.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field">
                                <label for="quiz_description"><?php esc_html_e( 'Quiz Description', 'quizbank-pro' ); ?></label>
                                <textarea name="quiz_description" id="quiz_description" maxlength="150" rows="3" aria-describedby="quiz-description-help"><?php echo esc_textarea( $form_description ); ?></textarea>
                                <p id="quiz-description-help"><?php esc_html_e( 'Optional. Maximum 150 characters.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field form-required">
                                <label for="quiz_topic_id"><?php esc_html_e( 'Select Topic for this Quiz', 'quizbank-pro' ); ?></label>
                                <select name="quiz_topic_id" id="quiz_topic_id" required style="max-width:100%;">
                                    <option value=""><?php esc_html_e( 'Select a quiz topic', 'quizbank-pro' ); ?></option>
                                    <?php foreach ( $quiz_topics as $quiz_topic ) : ?>
                                        <option value="<?php echo esc_attr( $quiz_topic->id ); ?>" <?php selected( $form_topic_id, (int) $quiz_topic->id ); ?>><?php echo esc_html( $quiz_topic->quiz_topic_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p><?php esc_html_e( 'Groups this quiz under one of your active Quiz Topics.', 'quizbank-pro' ); ?></p>
                            </div>

                            <?php include __DIR__ . '/quiz-scoring-fields.php'; ?>

                            <div class="form-field">
                                <label for="quiz_is_active">
                                    <input type="checkbox" name="is_active" id="quiz_is_active" value="1" <?php checked( $form_is_active, 1 ); ?>>
                                    <?php esc_html_e( 'Active', 'quizbank-pro' ); ?>
                                </label>
                            </div>

                            <div class="form-field">
                                <label for="layout_style"><?php esc_html_e( 'Layout Engine Style', 'quizbank-pro' ); ?></label>
                                <select name="layout_style" id="layout_style">
                                    <option value="paged" <?php selected( $form_layout_style, 'paged' ); ?>><?php esc_html_e( 'Paged (One Question Per Screen View)', 'quizbank-pro' ); ?></option>
                                    <option value="single_scroll" <?php selected( $form_layout_style, 'single_scroll' ); ?>><?php esc_html_e( 'Single Page (All Questions Listed Vertically)', 'quizbank-pro' ); ?></option>
                                </select>
                                <p><?php esc_html_e( 'Determines frontend application user interface flow logic.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field qbp-image-upload-field">
                                <label for="quiz_image"><?php esc_html_e( 'Quiz Image (Optional)', 'quizbank-pro' ); ?></label>
                                <input type="file" name="quiz_image" id="quiz_image" accept="image/*" class="qbp-file-input">
                            
                                <div id="qbp-quiz-preview-container" class="qbp-preview-container" style="<?php echo ! empty( $edit_quiz->quiz_image ) ? 'display: block;' : 'display: none;'; ?>">
                                    <img id="qbp-quiz-image-preview" class="qbp-image-preview" src="<?php echo ! empty( $edit_quiz->quiz_image ) ? esc_url( $edit_quiz->quiz_image ) : '#'; ?>" data-original-src="<?php echo esc_attr( $edit_quiz->quiz_image ); ?>" alt="<?php esc_attr_e( 'Quiz image live preview', 'quizbank-pro' ); ?>">
                                </div>
                                <?php if ( ! empty( $edit_quiz->quiz_image ) ) : ?>
                                    <label class="qbp-question-image-remove">
                                        <input type="checkbox" name="remove_quiz_image" id="remove_quiz_image" value="1" <?php checked( $submitted_quiz_form && ! empty( $_POST['remove_quiz_image'] ) ); ?>>
                                        <?php esc_html_e( 'Remove current image', 'quizbank-pro' ); ?>
                                    </label>
                                <?php endif; ?>
                                <p class="description"><?php esc_html_e( 'Upload a new image to replace the current quiz image.', 'quizbank-pro' ); ?></p>
                            </div>

                            <?php include __DIR__ . '/quiz-settings-fields.php'; ?>

                            <div style="display:flex; gap:10px; align-items:center;">
                                <?php submit_button( __( 'Update Quiz', 'quizbank-pro' ), 'primary', 'submit', false ); ?>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=quizbank-pro' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <div class="form-wrap">
                    <h2><?php esc_html_e( 'Create New Quiz', 'quizbank-pro' ); ?></h2>
                    <?php if ( empty( $quiz_topics ) ) : ?>
                        <div class="notice notice-warning inline"><p><?php esc_html_e( 'Please create at least one Quiz Topic before adding quizzes.', 'quizbank-pro' ); ?></p></div>
                        <p><a href="<?php echo esc_url( $list_url ); ?>" class="button"><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></a></p>
                    <?php else : ?>
                        <form method="POST" action="" enctype="multipart/form-data">
                            <?php wp_nonce_field( 'qbp_add_quiz_verify', 'qbp_quiz_nonce' ); ?>
                            <input type="hidden" name="qbp_quiz_action" value="add_quiz">
                        
                            <div class="form-field form-required">
                                <label for="quiz_title"><?php esc_html_e( 'Quiz Title', 'quizbank-pro' ); ?></label>
                                <input type="text" name="quiz_title" id="quiz_title" value="<?php echo esc_attr( $form_title ); ?>" required style="max-width: 100%;">
                                <p><?php esc_html_e( 'The display name for your quiz module instance.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field">
                                <label for="quiz_description"><?php esc_html_e( 'Quiz Description', 'quizbank-pro' ); ?></label>
                                <textarea name="quiz_description" id="quiz_description" maxlength="150" rows="3" aria-describedby="quiz-description-help"><?php echo esc_textarea( $form_description ); ?></textarea>
                                <p id="quiz-description-help"><?php esc_html_e( 'Optional. Maximum 150 characters.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field form-required">
                                <label for="quiz_topic_id"><?php esc_html_e( 'Select Topic for this Quiz', 'quizbank-pro' ); ?></label>
                                <select name="quiz_topic_id" id="quiz_topic_id" required style="max-width:100%;">
                                    <option value=""><?php esc_html_e( 'Select a quiz topic', 'quizbank-pro' ); ?></option>
                                    <?php foreach ( $quiz_topics as $quiz_topic ) : ?>
                                        <option value="<?php echo esc_attr( $quiz_topic->id ); ?>" <?php selected( $form_topic_id, (int) $quiz_topic->id ); ?>><?php echo esc_html( $quiz_topic->quiz_topic_name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p><?php esc_html_e( 'Groups this quiz under one of your active Quiz Topics.', 'quizbank-pro' ); ?></p>
                            </div>

                            <?php include __DIR__ . '/quiz-scoring-fields.php'; ?>

                            <div class="form-field">
                                <label for="quiz_is_active">
                                    <input type="checkbox" name="is_active" id="quiz_is_active" value="1" <?php checked( $form_is_active, 1 ); ?>>
                                    <?php esc_html_e( 'Active', 'quizbank-pro' ); ?>
                                </label>
                            </div>

                            <div class="form-field">
                                <label for="layout_style"><?php esc_html_e( 'Layout Engine Style', 'quizbank-pro' ); ?></label>
                                <select name="layout_style" id="layout_style">
                                    <option value="paged" <?php selected( $form_layout_style, 'paged' ); ?>><?php esc_html_e( 'Paged (One Question Per Screen View)', 'quizbank-pro' ); ?></option>
                                    <option value="single_scroll" <?php selected( $form_layout_style, 'single_scroll' ); ?>><?php esc_html_e( 'Single Page (All Questions Listed Vertically)', 'quizbank-pro' ); ?></option>
                                </select>
                                <p><?php esc_html_e( 'Determines frontend application user interface flow logic.', 'quizbank-pro' ); ?></p>
                            </div>

                            <div class="form-field qbp-image-upload-field">
                                <label for="quiz_image"><?php esc_html_e( 'Quiz Image (Optional)', 'quizbank-pro' ); ?></label>
                                <input type="file" name="quiz_image" id="quiz_image" accept="image/*" class="qbp-file-input">
                            
                                <div id="qbp-quiz-preview-container" class="qbp-preview-container" style="display: none;">
                                    <img id="qbp-quiz-image-preview" class="qbp-image-preview" src="#" alt="<?php esc_attr_e( 'Quiz image live preview', 'quizbank-pro' ); ?>">
                                </div>
                                <p class="description"><?php esc_html_e( 'Supports PNG, JPG, or GIF images for quiz dashboard and frontend display usage.', 'quizbank-pro' ); ?></p>
                            </div>

                            <?php include __DIR__ . '/quiz-settings-fields.php'; ?>

                            <div class="qbp-quiz-form-actions">
                                <?php submit_button( __( 'Create Quiz', 'quizbank-pro' ), 'primary', 'submit', false ); ?>
                                <a href="<?php echo esc_url( $list_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Cancel', 'quizbank-pro' ); ?></a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="qbp-grid-documentation">
            <h2><?php esc_html_e( 'Quiz grid shortcode', 'quizbank-pro' ); ?></h2>
            <p><?php esc_html_e( 'Create an active quiz with answerable questions, then add its player shortcode directly to a published, non-password-protected post or page. Add the grid shortcode to the page where visitors should browse quizzes. A quiz without an eligible destination will not appear in the grid; check the Grid destination column below.', 'quizbank-pro' ); ?></p>
            <p><code>[quizbankpro_quiz id="5"]</code> &mdash; <?php esc_html_e( 'Example player shortcode for quiz 5. Copy each quiz’s own shortcode from its row.', 'quizbank-pro' ); ?></p>
            <ul>
                <li><code>[quizbankpro_grid]</code> &mdash; <?php esc_html_e( 'All eligible quizzes, newest first.', 'quizbank-pro' ); ?></li>
                <li><code>[quizbankpro_grid ids="1,3,4"]</code> &mdash; <?php esc_html_e( 'Specific quizzes in the specified order.', 'quizbank-pro' ); ?></li>
                <li><code>[quizbankpro_grid topic_id="2"]</code> &mdash; <?php esc_html_e( 'Quizzes in topic 2.', 'quizbank-pro' ); ?></li>
                <li><code>[quizbankpro_grid columns="3"]</code> &mdash; <?php esc_html_e( 'Three desktop columns; the grid adjusts on smaller screens. Valid values 1–5 override the default in Settings; omitted or invalid values use that default.', 'quizbank-pro' ); ?></li>
                <li><code>[quizbankpro_grid ids="1,3,4" topic_id="2"]</code></li>
                <li><code>[quizbankpro_grid ids="1,3,4" topic_id="2" columns="3"]</code></li>
                <li><code>[quizbankpro_grid topic_id="2" columns="2"]</code></li>
                <li><code>[quizbankpro_grid ids="4,1" columns="3"]</code></li>
            </ul>
            <p><?php esc_html_e( 'Attributes can be combined in any order. When IDs and a topic are both supplied, only quizzes matching both are shown, in the ID order. Inactive, missing and unavailable quizzes are skipped.', 'quizbank-pro' ); ?></p>
            <p><?php esc_html_e( 'Only directly placed player shortcodes are detected. Shortcodes inserted through synced patterns, templates or page builders may not be found. When multiple eligible posts or pages contain the same quiz, the grid links to the one with the lowest post ID; the destination column lists the matches.', 'quizbank-pro' ); ?></p>
        </div>
        <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=quizbank-pro&action=add' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Add New Quiz', 'quizbank-pro' ); ?></a></p>
        <?php if ( $quiz_table_load_failed ) : ?><div class="notice notice-error inline"><p><?php esc_html_e( 'Quizzes could not be loaded. Please try again.', 'quizbank-pro' ); ?></p></div><?php endif; ?>
        <div class="qbp-quizzes-table-container">
            <table
                id="qbp-quizzes-table"
                class="wp-list-table widefat fixed striped table-view-list qbp-quizzes-table"
                data-current-orderby="<?php echo esc_attr( $current_orderby ); ?>"
                data-current-order="<?php echo esc_attr( $current_order ); ?>"
            >
                <thead>
                    <tr>
                        <th scope="col" class="manage-column column-id" style="width: 5%;"><?php echo $sortable_header( 'id', __( 'ID', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-image" style="width: 10%; text-align: center;"><?php esc_html_e( 'Image', 'quizbank-pro' ); ?></th>
                        <th scope="col" class="manage-column column-title" style="width: 20%;"><?php esc_html_e( 'Quiz Title', 'quizbank-pro' ); ?></th>
                        <th scope="col" class="manage-column column-topic" style="width: 10%;"><?php echo $sortable_header( 'topic', __( 'Topic', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-is-scored" style="width: 7%;"><?php echo $sortable_header( 'is_scored', __( 'Is Scored', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-score-mode" style="width: 9%;"><?php echo $sortable_header( 'scoring_mode', __( 'Score Mode', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-passing-score" style="width: 12%;"><?php esc_html_e( 'Passing Score (%)', 'quizbank-pro' ); ?></th>
                        <th scope="col" class="manage-column column-active" style="width: 8%;"><?php echo $sortable_header( 'is_active', __( 'Status', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-style" style="width: 11%;"><?php echo $sortable_header( 'layout_style', __( 'Layout Style', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-count" style="width: 8%; text-align: center;"><?php echo $sortable_header( 'questions', __( 'Questions', 'quizbank-pro' ) ); ?></th>
                        <th scope="col" class="manage-column column-grid-destination"><?php esc_html_e( 'Grid destination', 'quizbank-pro' ); ?></th>
                    </tr>
                </thead>
                <tbody id="qbp-quizzes-table-body">
                    <?php if ( ! $quiz_table_load_failed ) : ?><?php echo qbp_render_quizzes_table_rows( $quizzes ); ?><?php endif; ?>
                </tbody>
            </table>
            <?php if ( ! $quiz_table_load_failed ) : ?><?php qbp_render_table_pagination( $quiz_table_pagination, 'quizzes' ); ?><?php endif; ?>
        </div>
    <?php endif; ?>
</div>
