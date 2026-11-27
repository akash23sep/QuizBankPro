<?php
/** Public quiz entry points. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'controllers/quiz-controller.php';

/** Enqueue early enough for shortcode use in any theme content area. */
function qbp_enqueue_public_assets() {
	$base_url = plugin_dir_url( __FILE__ );
	wp_enqueue_style( 'qbp-public', $base_url . 'css/qbp-public.css', array(), '1.1.1' );
	wp_enqueue_script( 'qbp-public', $base_url . 'js/qbp-public.js', array(), '1.1.2', true );
}
add_action( 'wp_enqueue_scripts', 'qbp_enqueue_public_assets' );

/** Render a quiz without printing directly from the shortcode callback. */
function qbp_render_quiz_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'id' => '' ), $atts, 'quizbank_quiz' );
	$id   = is_scalar( $atts['id'] ) ? (string) $atts['id'] : '';
	if ( ! preg_match( '/^[1-9][0-9]*$/', $id ) || false === filter_var( $id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
		return '<p class="qbp-notice">' . esc_html__( 'This quiz is not available.', 'quizbank-pro' ) . '</p>';
	}

	$quiz = qbp_get_public_quiz( (int) $id );
	if ( ! $quiz || empty( $quiz->questions ) ) {
		return '<p class="qbp-notice">' . esc_html__( 'This quiz is not available.', 'quizbank-pro' ) . '</p>';
	}

	$instance_id = wp_unique_id( 'qbp-quiz-' );
	ob_start();
	include plugin_dir_path( __FILE__ ) . 'views/quiz-view.php';
	return ob_get_clean();
}
add_shortcode( 'quizbank_quiz', 'qbp_render_quiz_shortcode' );
