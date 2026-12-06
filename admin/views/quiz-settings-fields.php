<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="qbp-quiz-settings">
<h3><?php esc_html_e( 'Quiz settings', 'quizbank-pro' ); ?></h3>
<input type="hidden" name="qbp_quiz_settings_present" value="1">
<?php foreach ( qbp_get_quiz_settings_schema() as $setting_key => $setting ) : ?>
    <?php $setting_id = 'qbp-setting-' . $setting_key; ?>
    <div class="form-field">
        <?php if ( 'bool' === $setting['type'] ) : ?>
            <input type="hidden" name="qbp_quiz_settings[<?php echo esc_attr( $setting_key ); ?>]" value="0">
            <label for="<?php echo esc_attr( $setting_id ); ?>"><input type="checkbox" id="<?php echo esc_attr( $setting_id ); ?>" name="qbp_quiz_settings[<?php echo esc_attr( $setting_key ); ?>]" value="1" <?php checked( $form_quiz_settings[ $setting_key ], true ); ?> aria-describedby="<?php echo esc_attr( $setting_id . '-description' ); ?>"> <?php echo esc_html( $setting['label'] ); ?></label>
        <?php elseif ( 'select' === $setting['type'] ) : ?>
            <label for="<?php echo esc_attr( $setting_id ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
            <select id="<?php echo esc_attr( $setting_id ); ?>" name="qbp_quiz_settings[<?php echo esc_attr( $setting_key ); ?>]" aria-describedby="<?php echo esc_attr( $setting_id . '-description' ); ?>">
                <?php foreach ( $setting['options'] as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $form_quiz_settings[ $setting_key ], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
            </select>
        <?php elseif ( 'text' === $setting['type'] ) : ?>
            <label for="<?php echo esc_attr( $setting_id ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
            <input type="text" id="<?php echo esc_attr( $setting_id ); ?>" name="qbp_quiz_settings[<?php echo esc_attr( $setting_key ); ?>]" value="<?php echo esc_attr( $form_quiz_settings[ $setting_key ] ); ?>" aria-describedby="<?php echo esc_attr( $setting_id . '-description' ); ?>">
        <?php endif; ?>
        <p id="<?php echo esc_attr( $setting_id . '-description' ); ?>"><?php echo esc_html( $setting['description'] ); ?></p>
    </div>
<?php endforeach; ?>
</div>