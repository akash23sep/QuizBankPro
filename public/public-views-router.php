<?php
/** Public quiz entry points. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'controllers/quiz-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'controllers/grid-controller.php';

/** Register assets before shortcode rendering in both block and classic themes. */
function qbp_register_public_assets() {
	$base_url = plugin_dir_url( __FILE__ );
	wp_register_style( 'qbp-public', $base_url . 'css/qbp-public.css', array(), '1.1.39' );
	wp_register_script( 'qbp-stats', $base_url . 'js/qbp-stats.js', array(), '1.0.0', true );
	wp_register_script( 'qbp-public', $base_url . 'js/qbp-public.js', array( 'qbp-stats' ), '1.1.24', true );
	wp_register_script( 'qbp-grid', $base_url . 'js/qbp-grid.js', array(), '1.0.3', true );
}
add_action( 'init', 'qbp_register_public_assets' );

/**
 * Block templates expand shortcodes before rendering blocks. In that case the
 * Shortcode block's wpautop() would add paragraphs and breaks inside our HTML.
 * Preserve the original block content only when it already contains a plugin
 * output root; normal shortcode blocks and other plugins are unaffected.
 */
function qbp_preserve_rendered_shortcode_block( $content, $block ) {
	$original = isset( $block['innerHTML'] ) ? $block['innerHTML'] : '';
	if ( ! is_string( $original ) || false === strpos( $original, 'qbp-' ) ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $original );
	while ( $tags->next_tag() ) {
		if ( ( 'DIV' === $tags->get_tag() && $tags->has_class( 'qbp-grid' ) ) ||
			( 'SECTION' === $tags->get_tag() && $tags->has_class( 'qbp-quiz' ) ) ) {
			return $original;
		}
	}
	return $content;
}
add_filter( 'render_block_core/shortcode', 'qbp_preserve_rendered_shortcode_block', 10, 2 );

/** Render a quiz without printing directly from the shortcode callback. */
function qbp_render_quiz_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'id' => '' ), $atts, 'quizbankpro_quiz' );
	$id   = is_scalar( $atts['id'] ) ? trim( (string) $atts['id'] ) : '';
	if ( ! preg_match( '/^[1-9][0-9]*$/', $id ) || false === filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
		return '<p class="qbp-notice">' . esc_html__( 'Sorry, this quiz is not available right now. Please check back later.', 'quizbank-pro' ) . '</p>';
	}

	$quiz = qbp_get_public_quiz( (int) $id );
	if ( ! $quiz || empty( $quiz->questions ) ) {
		return '<p class="qbp-notice">' . esc_html__( 'Sorry, this quiz is not available right now. Please check back later.', 'quizbank-pro' ) . '</p>';
	}

	wp_enqueue_style( 'qbp-public' );
	wp_enqueue_script( 'qbp-public' );

	$instance_id = wp_unique_id( 'qbp-quiz-' );
	static $anchored_quizzes = array();
	$quiz_anchor = isset( $anchored_quizzes[ $id ] ) ? '' : 'qbp-quiz-' . $id;
	$anchored_quizzes[ $id ] = true;
	ob_start();
	include plugin_dir_path( __FILE__ ) . 'views/quiz-view.php';
	return ob_get_clean();
}
add_shortcode( 'quizbankpro_quiz', 'qbp_render_quiz_shortcode' );
add_shortcode( 'quizbankpro_grid', 'qbp_render_grid_shortcode' );
