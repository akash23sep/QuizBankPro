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
	wp_register_style( 'qbp-public', $base_url . 'css/qbp-public.css', array(), '1.1.34' );
	wp_register_script( 'qbp-stats', $base_url . 'js/qbp-stats.js', array(), '1.0.0', true );
	wp_register_script( 'qbp-public', $base_url . 'js/qbp-public.js', array( 'qbp-stats' ), '1.1.24', true );
	wp_register_script( 'qbp-grid', $base_url . 'js/qbp-grid.js', array(), '1.0.2', true );
}
add_action( 'init', 'qbp_register_public_assets' );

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
