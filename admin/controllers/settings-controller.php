<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_init', 'qbp_process_plugin_settings_form' );

function qbp_process_plugin_settings_form() {
	if ( ! isset( $_POST['qbp_plugin_settings_action'] ) || 'save' !== $_POST['qbp_plugin_settings_action'] ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['qbp_plugin_settings_nonce'] ) || ! is_string( $_POST['qbp_plugin_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qbp_plugin_settings_nonce'] ) ), 'qbp_save_plugin_settings' ) ) {
		wp_die( esc_html__( 'Security check failed.', 'quizbank-pro' ) );
	}
	$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( 'qbp-settings' !== $page ) {
		wp_die( esc_html__( 'Invalid settings request.', 'quizbank-pro' ) );
	}
	$input = isset( $_POST['qbp_plugin_settings'] ) && is_array( $_POST['qbp_plugin_settings'] ) ? wp_unslash( $_POST['qbp_plugin_settings'] ) : false;
	$clean = qbp_sanitize_plugin_settings( $input );
	if ( false === $clean ) {
		add_settings_error( 'qbp_messages', 'qbp_settings_invalid', __( 'Enter a whole number within the range shown for each setting.', 'quizbank-pro' ), 'error' );
		return;
	}
	$stored = qbp_read_plugin_settings();
	if ( false === $stored ) {
		add_settings_error( 'qbp_messages', 'qbp_settings_read_failed', __( 'Settings could not be read safely and were not saved.', 'quizbank-pro' ), 'error' );
		return;
	}
	foreach ( $clean as $key => $value ) {
		$stored->$key = $value;
	}
	$json = wp_json_encode( $stored );
	global $wpdb;
	$table = $wpdb->prefix . 'qbp_settings';
	$now = current_time( 'mysql', 1 );
	$result = false === $json ? false : $wpdb->query( $wpdb->prepare(
		"INSERT INTO {$table} (setting_key, setting_value, created_at, modified_at) VALUES (%s, %s, %s, %s) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), modified_at = VALUES(modified_at)",
		'plugin_settings', $json, $now, $now
	) );
	if ( false === $result ) {
		add_settings_error( 'qbp_messages', 'qbp_settings_save_failed', __( 'Settings could not be saved.', 'quizbank-pro' ), 'error' );
		return;
	}
	$token = wp_generate_uuid4();
	set_transient( 'qbp_plugin_settings_notice_' . get_current_user_id() . '_' . $token, true, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( add_query_arg( array( 'page' => 'qbp-settings', 'qbp_settings_notice' => $token ), admin_url( 'admin.php' ) ) );
	exit;
}