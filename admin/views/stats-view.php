<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<div class="wrap">
	<h1><?php esc_html_e( 'QuizBank Pro Dashboard', 'quizbank-pro' ); ?></h1>
	<?php qbp_render_admin_tabs( 'qbp-stats' ); ?>
	<h2><?php esc_html_e( 'Stats / Reports', 'quizbank-pro' ); ?></h2>
	<p><?php echo esc_html( ! empty( $stats_settings['enabled'] ) ? __( 'Statistics collection is enabled. Counts are best-effort and may include automated traffic.', 'quizbank-pro' ) : __( 'Statistics collection is disabled. Existing statistics remain subject to your cleanup settings.', 'quizbank-pro' ) ); ?></p>
	<p class="description"><?php esc_html_e( 'Statistics support quizzes with up to 200 answerable questions and a snapshot up to 40 KB. Pages cached for more than 24 hours stop collecting statistics until the cache is refreshed. Re-enabling collection or deleting statistics invalidates previously loaded quiz pages; purge the page cache after changing these settings.', 'quizbank-pro' ); ?></p>
	<?php if ( is_array( $notice ) && 'deleted' === $notice['status'] ) : ?>
		<div class="notice notice-success"><p><?php echo esc_html( sprintf( __( 'Deleted %d events. If 1,000 were deleted, repeat the operation to remove any remaining events.', 'quizbank-pro' ), $notice['count'] ) ); ?></p></div>
	<?php elseif ( is_array( $notice ) && 'saved' === $notice['status'] ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Statistics settings saved.', 'quizbank-pro' ); ?></p></div>
	<?php elseif ( is_array( $notice ) && 'schedule_error' === $notice['status'] ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Settings were saved, but the automatic cleanup schedule could not be updated. Check WordPress cron configuration.', 'quizbank-pro' ); ?></p></div>
	<?php elseif ( is_array( $notice ) ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( 'settings_invalid' === $notice['status'] ? __( 'Invalid statistics settings. Check the permitted ranges.', 'quizbank-pro' ) : ( 'invalid' === $notice['status'] ? __( 'Enter a valid date in YYYY-MM-DD format that is not in the future.', 'quizbank-pro' ) : __( 'Statistics could not be deleted.', 'quizbank-pro' ) ) ); ?></p></div>
	<?php endif; ?>
	<?php if ( $load_failed ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Statistics could not be loaded.', 'quizbank-pro' ); ?></p></div>
	<?php else : ?>
		<table class="widefat striped"><tbody>
		<?php foreach ( array( 'started' => __( 'Quizzes started', 'quizbank-pro' ), 'finished' => __( 'Quizzes finished', 'quizbank-pro' ), 'failed' => __( 'Quizzes failed', 'quizbank-pro' ), 'passed' => __( 'Quizzes passed', 'quizbank-pro' ), 'answered' => __( 'Questions answered', 'quizbank-pro' ), 'correct' => __( 'Questions answered correctly', 'quizbank-pro' ), 'incorrect' => __( 'Questions answered incorrectly', 'quizbank-pro' ) ) as $key => $label ) : ?>
			<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( number_format_i18n( (int) $totals[ $key ] ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	<?php endif; ?>
	<h3><?php esc_html_e( 'Delete old statistics', 'quizbank-pro' ); ?></h3>
	<p><?php esc_html_e( 'Delete events received strictly before this date at midnight in the site timezone. Up to 1,000 events are deleted per submission. This cannot be undone.', 'quizbank-pro' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete statistics older than this date? This cannot be undone.', 'quizbank-pro' ) ); ?>');">
		<input type="hidden" name="action" value="qbp_delete_stats">
		<?php wp_nonce_field( 'qbp_delete_stats' ); ?>
		<label for="qbp-stats-cutoff"><?php esc_html_e( 'Cutoff date (YYYY-MM-DD)', 'quizbank-pro' ); ?></label>
		<input id="qbp-stats-cutoff" name="cutoff_date" type="date" required max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
		<?php submit_button( __( 'Delete old statistics', 'quizbank-pro' ), 'delete', 'submit', false ); ?>
	</form>
	<h3><?php esc_html_e( 'Statistics settings', 'quizbank-pro' ); ?></h3>
	<noscript><p><?php esc_html_e( 'JavaScript is required to change dependent statistics settings.', 'quizbank-pro' ); ?></p></noscript>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="qbp_save_stats_settings">
		<?php wp_nonce_field( 'qbp_save_stats_settings' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><?php esc_html_e( 'Collect statistics', 'quizbank-pro' ); ?></th><td><label><input type="checkbox" id="qbp-stats-enabled" name="enabled" value="1" <?php checked( ! empty( $stats_settings['enabled'] ) ); ?>> <?php esc_html_e( 'Enable anonymous quiz statistics', 'quizbank-pro' ); ?></label></td></tr>
			<tr><th scope="row"><label for="qbp-stats-mode"><?php esc_html_e( 'Collection mode', 'quizbank-pro' ); ?></label></th><td><select id="qbp-stats-mode" name="mode" <?php disabled( empty( $stats_settings['enabled'] ) ); ?>><option value="answer" <?php selected( $stats_settings['mode'], 'answer' ); ?>><?php esc_html_e( 'After each answer', 'quizbank-pro' ); ?></option><option value="batch" <?php selected( $stats_settings['mode'], 'batch' ); ?>><?php esc_html_e( 'In batches', 'quizbank-pro' ); ?></option></select></td></tr>
			<tr><th scope="row"><label for="qbp-stats-batch"><?php esc_html_e( 'Batch size', 'quizbank-pro' ); ?></label></th><td><input type="number" id="qbp-stats-batch" name="batch_size" min="2" max="10" value="<?php echo esc_attr( $stats_settings['batch_size'] ); ?>" <?php disabled( empty( $stats_settings['enabled'] ) || 'batch' !== $stats_settings['mode'] ); ?> <?php echo ! empty( $stats_settings['enabled'] ) && 'batch' === $stats_settings['mode'] ? 'required' : ''; ?>><p class="description"><?php esc_html_e( '2–10 answers; the first answer, final answer, and completion are always sent promptly.', 'quizbank-pro' ); ?></p></td></tr>
			<tr><th scope="row"><label for="qbp-stats-limit"><?php esc_html_e( 'Global event budget per minute', 'quizbank-pro' ); ?></label></th><td><input type="number" id="qbp-stats-limit" name="events_per_minute" min="10" max="10000" required value="<?php echo esc_attr( $stats_settings['events_per_minute'] ); ?>"><p class="description"><?php esc_html_e( '10–10,000 events. Events above this budget are rejected; this does not protect against a traffic flood reaching WordPress.', 'quizbank-pro' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Automatic cleanup', 'quizbank-pro' ); ?></th><td><label><input type="checkbox" id="qbp-stats-cleanup" name="automatic_cleanup" value="1" <?php checked( ! empty( $stats_settings['automatic_cleanup'] ) ); ?>> <?php esc_html_e( 'Automatically delete expired statistics', 'quizbank-pro' ); ?></label><p class="description"><?php esc_html_e( 'Runs through WordPress cron independently of stats collection. When off, data remains until manually deleted and the database may grow indefinitely.', 'quizbank-pro' ); ?></p></td></tr>
			<tr><th scope="row"><label for="qbp-stats-retention"><?php esc_html_e( 'Retention (days)', 'quizbank-pro' ); ?></label></th><td><input type="number" id="qbp-stats-retention" name="retention_days" min="1" max="3650" value="<?php echo esc_attr( $stats_settings['retention_days'] ); ?>" <?php disabled( empty( $stats_settings['automatic_cleanup'] ) ); ?> <?php echo ! empty( $stats_settings['automatic_cleanup'] ) ? 'required' : ''; ?>><p class="description"><?php esc_html_e( 'Events older than this number of days after receipt are deleted in batches of up to 10,000 when the hourly WordPress cron task runs. Cleanup may be delayed on low-traffic sites.', 'quizbank-pro' ); ?></p></td></tr>
		</table>
		<?php submit_button( __( 'Save statistics settings', 'quizbank-pro' ) ); ?>
	</form>
</div>