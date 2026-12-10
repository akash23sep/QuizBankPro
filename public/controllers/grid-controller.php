<?php
/** Grid selection and conservative direct-content destination discovery. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Find shortcode IDs without executing content or counting escaped examples. */
function qbp_grid_shortcode_ids( $content ) {
	$content = preg_replace( '~<(pre|code|script|style)\b[^>]*>.*?</\1\s*>~is', '', $content );
	$content = preg_replace( '/<!--.*?-->/s', '', $content );
	$content = strip_tags( $content );
	$ids = array();
	if ( preg_match_all( '/' . get_shortcode_regex( array( 'quizbankpro_quiz' ) ) . '/s', $content, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) { continue; }
			$atts = shortcode_parse_atts( $match[3] );
			$id = isset( $atts['id'] ) && is_scalar( $atts['id'] ) ? trim( (string) $atts['id'] ) : '';
			if ( preg_match( '/^[1-9][0-9]*$/', $id ) && false !== filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) { $ids[ (int) $id ] = true; }
		}
	}
	return array_keys( $ids );
}

/** Inspect known direct-content blocks, recursively traversing ordinary containers. */
function qbp_grid_block_ids( $blocks ) {
	$ids = array();
	foreach ( $blocks as $block ) {
		$name = $block['blockName'];
		if ( in_array( $name, array( null, 'core/shortcode', 'core/paragraph', 'core/freeform' ), true ) ) {
			$ids = array_merge( $ids, qbp_grid_shortcode_ids( $block['innerHTML'] ) );
		} elseif ( in_array( $name, array( 'core/group', 'core/columns', 'core/column', 'core/cover' ), true ) && ! empty( $block['innerBlocks'] ) ) {
			$ids = array_merge( $ids, qbp_grid_block_ids( $block['innerBlocks'] ) );
		}
	}
	return array_unique( $ids );
}

/** Build once per request; never persist an outdated post mapping. */
function qbp_grid_destinations() {
	static $map = null;
	if ( null !== $map ) { return $map; }
	global $wpdb;
	$map = array();
	$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status = 'publish' AND post_password = '' AND post_content LIKE %s ORDER BY ID ASC", '%' . $wpdb->esc_like( '[quizbankpro_quiz' ) . '%' ) );
	foreach ( (array) $posts as $post ) {
		$ids = has_blocks( $post->post_content ) ? qbp_grid_block_ids( parse_blocks( $post->post_content ) ) : qbp_grid_shortcode_ids( $post->post_content );
		foreach ( $ids as $id ) { $map[ $id ][] = (int) $post->ID; }
	}
	return $map;
}

/** Return a positive ID, or zero for malformed input. */
function qbp_grid_positive_id( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	return preg_match( '/^[1-9][0-9]*$/', $value ) && false !== filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ? (int) $value : 0;
}

function qbp_render_grid_shortcode( $atts ) {
	global $wpdb;
	$atts = shortcode_atts( array( 'ids' => '', 'topic_id' => '', 'columns' => '' ), $atts, 'quizbankpro_grid' );
	$ids = array();
	if ( '' !== (string) $atts['ids'] ) {
		foreach ( explode( ',', (string) $atts['ids'] ) as $id ) { $id = qbp_grid_positive_id( $id ); if ( $id ) { $ids[ $id ] = $id; } }
		if ( ! $ids ) { return '<p class="qbp-notice">' . esc_html__( 'No quizzes are available.', 'quizbank-pro' ) . '</p>'; }
	}
	$topic = qbp_grid_positive_id( $atts['topic_id'] );
	if ( '' !== (string) $atts['topic_id'] && ! $topic ) { return '<p class="qbp-notice">' . esc_html__( 'No quizzes are available.', 'quizbank-pro' ) . '</p>'; }
	$columns = qbp_grid_positive_id( $atts['columns'] );
	$plugin_settings = qbp_get_plugin_settings();
	$columns = $columns >= 1 && $columns <= 5 ? $columns : $plugin_settings['grid_columns'];
	$table = $wpdb->prefix . 'qbp_quizzes';
	$topics_table = $wpdb->prefix . 'qbp_quiz_topics';
	$where = ' WHERE q.is_active = 1';
	if ( $ids ) { $where .= ' AND q.id IN (' . implode( ',', array_map( 'absint', $ids ) ) . ')'; }
	if ( $topic ) { $where .= $wpdb->prepare( ' AND q.quiz_topic_id = %d', $topic ); }
	$order = $ids ? ' ORDER BY FIELD(q.id,' . implode( ',', array_map( 'absint', $ids ) ) . ')' : ' ORDER BY q.created_at DESC, q.id DESC';
	$rows = $wpdb->get_results( "SELECT q.id, q.quiz_image, q.quiz_description, t.quiz_topic_name FROM {$table} q LEFT JOIN {$topics_table} t ON t.id = q.quiz_topic_id{$where}{$order}" );
	$destinations = qbp_grid_destinations();
	$cards = array();
	foreach ( (array) $rows as $row ) {
		if ( empty( $destinations[ $row->id ] ) ) { continue; }
		$quiz = qbp_get_public_quiz( (int) $row->id );
		if ( ! $quiz || empty( $quiz->questions ) ) { continue; }
		$url = get_permalink( $destinations[ $row->id ][0] );
		if ( ! $url ) { continue; }
		$cards[] = array( 'quiz' => $quiz, 'image' => $row->quiz_image, 'description' => $row->quiz_description, 'topic' => $row->quiz_topic_name, 'url' => $url . '#qbp-quiz-' . $row->id );
	}
	if ( ! $cards ) { return '<p class="qbp-notice">' . esc_html__( 'No quizzes are available.', 'quizbank-pro' ) . '</p>'; }
	wp_enqueue_style( 'qbp-public' );
	wp_enqueue_script( 'qbp-grid' );
	ob_start();
	include dirname( __DIR__ ) . '/views/grid-view.php';
	return ob_get_clean();
}