<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** File field settings shared by the registration and contact form builders. */
final class HMDIA_Field_Uploads {
    const MAX_MB = 5;
    const MAX_FILES = 10;

    private static function types() {
        return array( 'jpg' => 'JPG/JPEG', 'png' => 'PNG', 'webp' => 'WebP', 'pdf' => 'PDF', 'docx' => 'DOCX', 'txt' => 'TXT' );
    }

    public static function sanitize( $raw ) {
        $raw = is_array( $raw ) ? $raw : array();
        $allowed = array_keys( self::types() );
        if ( array_key_exists( 'types', $raw ) ) {
            $types = is_string( $raw['types'] ) ? explode( ',', $raw['types'] ) : $raw['types'];
            $allowed = array_intersect( $allowed, is_array( $types ) ? array_filter( $types, 'is_string' ) : array() );
        }
        $button = isset( $raw['button'] ) && is_string( $raw['button'] ) ? sanitize_text_field( $raw['button'] ) : '';
        $rules = array(
            'types'  => implode( ',', $allowed ),
            'size'   => isset( $raw['size'] ) && is_numeric( $raw['size'] ) ? max( 1, min( self::MAX_MB, (int) $raw['size'] ) ) : 5,
            'count'  => isset( $raw['count'] ) && is_numeric( $raw['count'] ) ? max( 2, min( self::MAX_FILES, (int) $raw['count'] ) ) : 3,
            'button' => function_exists( 'mb_substr' ) ? mb_substr( $button, 0, 60 ) : wp_check_invalid_utf8( substr( $button, 0, 60 ), true ),
        );
        foreach ( array( 'multiple' => 0, 'drop' => 0, 'preview' => 0, 'restrictions' => 1, 'progress' => 0 ) as $key => $default ) {
            $rules[ $key ] = isset( $raw[ $key ] ) ? (int) in_array( $raw[ $key ], array( 1, '1', true ), true ) : $default;
        }
        return $rules;
    }

    public static function mimes( $field ) {
        $rules = self::sanitize( $field['upload_rules'] ?? array() );
        $keys = explode( ',', $rules['types'] );
        $mimes = HMDIA_Registration_Registration_Fields::allowed_upload_mimes();
        return array_filter( $mimes, static function ( $key ) use ( $keys ) {
            return in_array( explode( '|', $key )[0], $keys, true );
        }, ARRAY_FILTER_USE_KEY );
    }

    public static function limit( $field ) {
        $rules = self::sanitize( $field['upload_rules'] ?? array() );
        return min( $rules['size'] * MB_IN_BYTES, wp_max_upload_size() );
    }

    public static function count_limit( $field ) {
        $rules = self::sanitize( $field['upload_rules'] ?? array() );
        return $rules['multiple'] ? min( $rules['count'], max( 1, (int) ini_get( 'max_file_uploads' ) ) ) : 1;
    }

    public static function editor( $field, $prefix ) {
        $rules = self::sanitize( $field['upload_rules'] ?? array() );
        $active = 'file' === ( $field['type'] ?? '' );
        $types = self::types();
        $selected = explode( ',', $rules['types'] );
        $prefix .= '[upload_rules]';
        $switches = array(
            'multiple'     => __( 'Allow multiple files', 'hmdia-login-registration' ),
            'drop'         => __( 'Allow drag and drop', 'hmdia-login-registration' ),
            'preview'      => __( 'Show file preview', 'hmdia-login-registration' ),
            'restrictions' => __( 'Show file restrictions', 'hmdia-login-registration' ),
            'progress'     => __( 'Show upload progress', 'hmdia-login-registration' ),
        );
        ?>
        <div class="hmdia-upload-options" data-hmdia-upload-options <?php if ( ! $active ) : ?>hidden<?php endif; ?>
            data-single="<?php esc_attr_e( 'Choose file', 'hmdia-login-registration' ); ?>" data-multiple="<?php esc_attr_e( 'Choose files', 'hmdia-login-registration' ); ?>"
            data-drop="<?php esc_attr_e( 'Drop files here', 'hmdia-login-registration' ); ?>"
            data-limit="<?php echo esc_attr( wp_max_upload_size() ); ?>" data-server-count="<?php echo esc_attr( max( 1, (int) ini_get( 'max_file_uploads' ) ) ); ?>"
            data-size-label="<?php echo esc_attr( self::size_label() ); ?>" data-count-label="<?php echo esc_attr( self::count_label() ); ?>">
            <fieldset class="hmdia-upload-types">
                <legend><?php esc_html_e( 'Allowed file types', 'hmdia-login-registration' ); ?></legend>
                <input type="hidden" name="<?php echo esc_attr( $prefix . '[types]' ); ?>" value="<?php echo esc_attr( $rules['types'] ); ?>" data-upload-setting="types" <?php disabled( ! $active ); ?>>
                <?php foreach ( array( __( 'Images', 'hmdia-login-registration' ) => array( 'jpg', 'png', 'webp' ), __( 'Documents', 'hmdia-login-registration' ) => array( 'pdf', 'docx', 'txt' ) ) as $label => $group ) : ?>
                    <div><strong><?php echo esc_html( $label ); ?></strong>
                        <?php foreach ( $group as $type ) : ?>
                            <label><input type="checkbox" data-upload-type="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $selected, true ) ); ?> <?php disabled( ! $active ); ?>><span><?php echo esc_html( $types[ $type ] ); ?></span></label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <label class="sav-field ui-field"><span><?php esc_html_e( 'Maximum file size (MB)', 'hmdia-login-registration' ); ?></span>
                <input type="number" min="1" max="<?php echo esc_attr( self::MAX_MB ); ?>" step="1" name="<?php echo esc_attr( $prefix . '[size]' ); ?>" data-upload-setting="size" value="<?php echo esc_attr( $rules['size'] ); ?>" <?php disabled( ! $active ); ?>>
            </label>
            <label class="sav-field ui-field"><span><?php esc_html_e( 'Button text', 'hmdia-login-registration' ); ?></span>
                <input type="text" maxlength="60" name="<?php echo esc_attr( $prefix . '[button]' ); ?>" data-upload-setting="button" value="<?php echo esc_attr( $rules['button'] ); ?>" placeholder="<?php echo esc_attr( $rules['multiple'] ? __( 'Choose files', 'hmdia-login-registration' ) : __( 'Choose file', 'hmdia-login-registration' ) ); ?>" <?php disabled( ! $active ); ?>>
            </label>
            <?php foreach ( $switches as $key => $label ) : ?>
                <label class="hmdia-upload-switch">
                    <span><?php echo esc_html( $label ); ?></span>
                    <input type="hidden" name="<?php echo esc_attr( $prefix . '[' . $key . ']' ); ?>" value="0" <?php disabled( ! $active ); ?>>
                    <span class="sav-switch"><input type="checkbox" name="<?php echo esc_attr( $prefix . '[' . $key . ']' ); ?>" value="1" <?php checked( $rules[ $key ] ); ?> data-upload-setting="<?php echo esc_attr( $key ); ?>" <?php disabled( ! $active ); ?>><i aria-hidden="true"></i></span>
                </label>
                <?php if ( 'multiple' === $key ) : ?>
                    <label class="sav-field ui-field" data-upload-count <?php if ( ! $rules['multiple'] ) : ?>hidden<?php endif; ?>><span><?php esc_html_e( 'Maximum number of files', 'hmdia-login-registration' ); ?></span>
                        <input type="number" min="2" max="<?php echo esc_attr( self::MAX_FILES ); ?>" step="1" name="<?php echo esc_attr( $prefix . '[count]' ); ?>" data-upload-setting="count" value="<?php echo esc_attr( $rules['count'] ); ?>" <?php disabled( ! $active || ! $rules['multiple'] ); ?>>
                    </label>
                <?php endif; ?>
            <?php endforeach; ?>
            <small><?php echo esc_html( sprintf( /* translators: %s: server file size limit. */ __( 'Files are stored privately. Maximum 20 MB per submission. Server limit per file is %s.', 'hmdia-login-registration' ), size_format( wp_max_upload_size(), 1 ) ) ); ?></small>
        </div>
        <?php
    }

    private static function size_label() {
        /* translators: %s: maximum file size in megabytes. */
        return __( 'Maximum %s MB per file.', 'hmdia-login-registration' );
    }

    private static function count_label() {
        /* translators: %s: number of files. */
        return __( 'Up to %s files.', 'hmdia-login-registration' );
    }

    public static function render( $field, $name, $required, $label_id, $preview = false ) {
        $rules = self::sanitize( $field['upload_rules'] ?? array() );
        $count = self::count_limit( $field );
        $limit = self::limit( $field );
        $multiple = $count > 1;
        $button = '' !== $rules['button'] ? $rules['button'] : ( $multiple ? __( 'Choose files', 'hmdia-login-registration' ) : __( 'Choose file', 'hmdia-login-registration' ) );
        $mimes = self::mimes( $field );
        $accept = array();
        foreach ( $mimes as $key => $mime ) {
            foreach ( explode( '|', $key ) as $extension ) { $accept[] = '.' . $extension; }
        }
        $types = array_intersect_key( self::types(), array_flip( explode( ',', $rules['types'] ) ) );
        $help = implode( ', ', $types ) . '. ' . sprintf( self::size_label(), round( $limit / MB_IN_BYTES, 3 ) );
        if ( $multiple ) { $help .= ' ' . sprintf( self::count_label(), $count ); }
        ?>
        <div class="ui-upload-control<?php echo $preview ? ' is-ready' : ''; ?><?php echo $rules['drop'] ? ' hmdia-upload-drop' : ''; ?>" data-ui-file-upload
             data-upload-size="<?php echo esc_attr( $limit ); ?>" data-upload-count-limit="<?php echo esc_attr( $count ); ?>"
             data-upload-server-count="<?php echo esc_attr( max( 1, (int) ini_get( 'max_file_uploads' ) ) ); ?>"
             data-upload-excess="<?php esc_attr_e( 'Too many files for this submission. Select fewer files and try again.', 'hmdia-login-registration' ); ?>"
             data-upload-preview="<?php echo esc_attr( $rules['preview'] ); ?>" data-upload-progress="<?php echo esc_attr( $rules['progress'] ); ?>"
             data-remove="<?php echo esc_attr( /* translators: %s: file name. */ __( 'Remove %s', 'hmdia-login-registration' ) ); ?>"
             data-upload-types="<?php echo esc_attr( implode( ',', $accept ) ); ?>" data-upload-error="<?php echo esc_attr( __( 'Choose a valid file.', 'hmdia-login-registration' ) . ' ' . $help ); ?>">
            <input class="ui-upload-native" type="file" name="<?php echo esc_attr( $preview ? '' : $name . ( $multiple ? '[]' : '' ) ); ?>" accept="<?php echo esc_attr( implode( ',', array_merge( $accept, array_values( $mimes ) ) ) ); ?>" aria-labelledby="<?php echo esc_attr( $label_id ); ?>"<?php if ( $required ) : ?> required aria-required="true"<?php endif; ?><?php if ( $multiple ) : ?> multiple<?php endif; ?><?php disabled( $preview ); ?> data-ui-file-input>
            <button type="button" class="ui-upload-button" data-ui-file-trigger aria-labelledby="<?php echo esc_attr( $label_id . ' ' . $label_id . '-choose ' . $label_id . '-name' ); ?>"<?php disabled( $preview ); ?>><span class="ui-upload-icon" aria-hidden="true">↑</span><span id="<?php echo esc_attr( $label_id . '-choose' ); ?>"><?php echo esc_html( $button ); ?></span></button>
            <span id="<?php echo esc_attr( $label_id . '-name' ); ?>" class="ui-upload-name" data-ui-file-name><?php esc_html_e( 'No file selected', 'hmdia-login-registration' ); ?></span>
            <?php if ( $rules['drop'] ) : ?><small class="hmdia-upload-hint"><?php esc_html_e( 'Drop files here', 'hmdia-login-registration' ); ?></small><?php endif; ?>
        </div>
        <?php if ( $rules['restrictions'] ) : ?><small class="ui-custom-file-help"><?php echo esc_html( $help ); ?></small><?php endif; ?>
        <div class="hmdia-upload-details" aria-live="polite" hidden></div>
        <?php if ( $rules['progress'] ) : ?><progress class="hmdia-upload-progress" aria-label="<?php esc_attr_e( 'Upload progress', 'hmdia-login-registration' ); ?>" max="100" value="0" hidden></progress><?php endif; ?>
        <?php
    }
}
