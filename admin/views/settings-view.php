<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap">
	<h1><?php esc_html_e( 'QuizBank Pro Dashboard', 'quizbank-pro' ); ?></h1>
	<?php qbp_render_admin_tabs( 'qbp-settings' ); ?>
	<?php settings_errors( 'qbp_messages' ); ?>
	<h2><?php esc_html_e( 'Settings', 'quizbank-pro' ); ?></h2>
	<form method="post" action="">
		<?php wp_nonce_field( 'qbp_save_plugin_settings', 'qbp_plugin_settings_nonce' ); ?>
		<input type="hidden" name="qbp_plugin_settings_action" value="save">
		<?php $settings_schema = qbp_get_plugin_settings_schema(); ?>
		<?php foreach ( qbp_get_plugin_settings_sections() as $section_key => $section ) : ?>
			<div class="qbp-settings-section qbp-<?php echo esc_attr( $section_key ); ?>-settings" aria-labelledby="qbp-<?php echo esc_attr( $section_key ); ?>-settings-heading">
				<h3 id="qbp-<?php echo esc_attr( $section_key ); ?>-settings-heading"><?php echo esc_html( $section['label'] ); ?></h3>
				<table class="form-table" role="presentation">
					<?php foreach ( $section['keys'] as $setting_key ) : ?>
						<?php $setting = $settings_schema[ $setting_key ]; $setting_id = 'qbp-plugin-setting-' . $setting_key; ?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $setting_id ); ?>"><?php echo esc_html( $setting['label'] ); ?></label></th>
							<td>
								<?php if ( 'bool' === $setting['type'] ) : ?>
									<input type="hidden" name="qbp_plugin_settings[<?php echo esc_attr( $setting_key ); ?>]" value="0">
									<input type="checkbox" id="<?php echo esc_attr( $setting_id ); ?>" name="qbp_plugin_settings[<?php echo esc_attr( $setting_key ); ?>]" value="1" <?php checked( $form_plugin_settings[ $setting_key ], true ); ?> data-setting-default="<?php echo $setting['default'] ? '1' : '0'; ?>" aria-describedby="<?php echo esc_attr( $setting_id . '-description' ); ?>">
								<?php else : ?>
									<input type="number" id="<?php echo esc_attr( $setting_id ); ?>" name="qbp_plugin_settings[<?php echo esc_attr( $setting_key ); ?>]" value="<?php echo esc_attr( $form_plugin_settings[ $setting_key ] ); ?>" min="<?php echo esc_attr( $setting['min'] ); ?>" max="<?php echo esc_attr( $setting['max'] ); ?>" data-setting-default="<?php echo esc_attr( $setting['default'] ); ?>" step="1" required aria-describedby="<?php echo esc_attr( $setting_id . '-description' ); ?>">
								<?php endif; ?>
								<p class="description" id="<?php echo esc_attr( $setting_id . '-description' ); ?>"><?php echo esc_html( $setting['description'] ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<button type="button" class="button qbp-restore-defaults" hidden aria-describedby="qbp-restore-defaults-help"><?php esc_html_e( 'Restore Defaults', 'quizbank-pro' ); ?></button>
			</div>
		<?php endforeach; ?>
		<p class="description" id="qbp-restore-defaults-help"><?php esc_html_e( 'Restore Defaults changes only the selected section. Save Settings to apply changes.', 'quizbank-pro' ); ?></p>
		<?php submit_button( __( 'Save Settings', 'quizbank-pro' ), 'primary', 'submit', true, false === $stored_plugin_settings ? array( 'disabled' => 'disabled' ) : array() ); ?>
	</form>
</div>