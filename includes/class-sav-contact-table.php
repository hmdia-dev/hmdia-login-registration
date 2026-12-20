<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class HMDIA_Registration_Contact_Table {
    const SCRIPT = 'hmdia-registration-contact-table';
    const MAX_COLUMNS = 5;
    const MAX_ROWS = 10;
    const CELL_LENGTH = 120;
    const LABEL_LENGTH = 60;

    private static function types() {
        return array(
            'text'   => __( 'Text', 'hmdia-login-registration' ),
            'email'  => __( 'Email', 'hmdia-login-registration' ),
            'number' => __( 'Number', 'hmdia-login-registration' ),
            'select' => __( 'Dropdown', 'hmdia-login-registration' ),
        );
    }

    private static function trim_length( $value, $length ) {
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $length, 'UTF-8' );
        }
        preg_match( '/^.{0,' . $length . '}/us', $value, $parts );
        return $parts[0] ?? '';
    }

    public static function enqueue() {
        if ( wp_script_is( self::SCRIPT ) ) {
            return;
        }
        $path = 'assets/js/contact-table.js';
        $version = HMDIA_REGISTRATION_VERSION . '.' . substr( (string) md5_file( HMDIA_REGISTRATION_DIR . $path ), 0, 12 );
        wp_enqueue_script( self::SCRIPT, HMDIA_REGISTRATION_URL . $path, array( 'hmdia-registration-contact-multiselect' ), $version, true );
        wp_localize_script( self::SCRIPT, 'HMDIA_Contact_Table_Settings', array(
            'maxColumns' => self::MAX_COLUMNS,
            'maxRows'    => self::MAX_ROWS,
            /* translators: %s: Column number. */
            'column'     => __( 'Column %s', 'hmdia-login-registration' ),
            /* translators: %s: Row number. */
            'row'        => __( 'Row %s', 'hmdia-login-registration' ),
            'rowHeading' => __( 'Row', 'hmdia-login-registration' ),
            'rowActions' => __( 'Row actions', 'hmdia-login-registration' ),
            /* translators: 1: Column label, 2: Row label. */
            'cellName'   => __( '%1$s, %2$s', 'hmdia-login-registration' ),
            'addRow'     => __( 'Add row', 'hmdia-login-registration' ),
            'removeRow'  => __( 'Remove row', 'hmdia-login-registration' ),
            'select'     => __( 'Select an option', 'hmdia-login-registration' ),
        ) );
    }

    public static function sanitize_columns( $raw ) {
        if ( is_string( $raw ) && strlen( $raw ) <= 50000 ) {
            $raw = json_decode( $raw, true, 5 );
        }
        $types = self::types();
        $columns = array();
        foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MAX_COLUMNS ) as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $label = is_string( $item['label'] ?? null ) ? self::trim_length( sanitize_text_field( $item['label'] ), self::LABEL_LENGTH ) : '';
            $type = is_string( $item['type'] ?? null ) && isset( $types[ $item['type'] ] ) ? $item['type'] : 'text';
            $options = array();
            if ( 'select' === $type && is_array( $item['options'] ?? null ) ) {
                foreach ( array_slice( $item['options'], 0, 20 ) as $option ) {
                    $option = is_string( $option ) ? self::trim_length( sanitize_text_field( $option ), self::CELL_LENGTH ) : '';
                    if ( '' !== $option ) {
                        $options[] = $option;
                    }
                }
            }
            $columns[] = array(
                /* translators: %d: Column number. */
                'label'   => '' !== $label ? $label : sprintf( __( 'Column %d', 'hmdia-login-registration' ), count( $columns ) + 1 ),
                'type'    => $type,
                'options' => array_values( array_unique( $options ) ),
                'placeholder' => is_string( $item['placeholder'] ?? null ) ? self::trim_length( sanitize_text_field( $item['placeholder'] ), self::CELL_LENGTH ) : '',
                'required'    => ! empty( $item['required'] ) ? 1 : 0,
            );
        }
        return $columns ?: array( array( 'label' => __( 'Column 1', 'hmdia-login-registration' ), 'type' => 'text', 'options' => array(), 'placeholder' => '', 'required' => 0 ) );
    }

    public static function sanitize_row_mode( $raw ) {
        return 'fixed' === $raw ? 'fixed' : 'visitor';
    }

    public static function sanitize_rows( $raw, $mode = 'fixed' ) {
        if ( is_string( $raw ) && strlen( $raw ) <= 5000 ) {
            $raw = json_decode( $raw, true, 2 );
        }
        $rows = array();
        foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, self::MAX_ROWS ) as $value ) {
            if ( ! is_string( $value ) ) {
                continue;
            }
            $label = self::trim_length( sanitize_text_field( $value ), self::LABEL_LENGTH );
            /* translators: %d: Row number. */
            $rows[] = '' !== $label ? $label : sprintf( __( 'Row %d', 'hmdia-login-registration' ), count( $rows ) + 1 );
        }
        if ( 'fixed' === $mode && ! $rows ) {
            $rows[] = __( 'Row 1', 'hmdia-login-registration' );
        }
        return $rows;
    }

    public static function schema( $field ) {
        $columns = $field['table_columns'];
        foreach ( $columns as &$column ) {
            unset( $column['placeholder'] );
            if ( empty( $column['required'] ) ) {
                unset( $column['required'] );
            }
        }
        unset( $column );
        $definition = 'fixed' === ( $field['table_row_mode'] ?? 'visitor' )
            ? array( 'mode' => 'fixed', 'columns' => $columns, 'rows' => $field['table_rows'] )
            : $columns;
        return hash( 'sha256', (string) wp_json_encode( $definition ) );
    }

    public static function posted_rows( $field, $raw ) {
        $mode = $field['table_row_mode'] ?? 'visitor';
        $fixed = 'fixed' === $mode;
        $row_labels = $fixed ? $field['table_rows'] : array();
        if ( ! $fixed && '' === $raw ) {
            return array();
        }
        $columns = $field['table_columns'];
        $error = new WP_Error( 'hmdia_contact_table_format', sprintf(
            /* translators: %s: Table field label. */
            __( 'Check the entries in %s. If the table has changed, reload the form and try again.', 'hmdia-login-registration' ),
            $field['label']
        ) );
        $input = is_string( $raw ) && strlen( $raw ) <= 50000 ? json_decode( wp_unslash( $raw ), true, 5 ) : null;
        if ( ! is_array( $input ) || ( $input['schema'] ?? '' ) !== self::schema( $field ) || ! is_array( $input['rows'] ?? null ) || count( $input['rows'] ) > self::MAX_ROWS ) {
            return $error;
        }
        if ( $fixed && array_keys( $input['rows'] ) !== array_keys( $row_labels ) ) {
            return $error;
        }
        $rows = array();
        $has_entries = false;
        $missing_cell = null;
        foreach ( array_values( $input['rows'] ) as $row_index => $row ) {
            if ( ! is_array( $row ) || array_keys( $row ) !== array_keys( $columns ) ) {
                return $error;
            }
            $values = array();
            foreach ( $columns as $index => $column ) {
                $raw_cell = $row[ $index ];
                if ( ! is_string( $raw_cell ) || strlen( $raw_cell ) > 4 * self::CELL_LENGTH ) {
                    return $error;
                }
                $cell = sanitize_text_field( $raw_cell );
                if ( self::trim_length( $cell, self::CELL_LENGTH ) !== $cell ) {
                    return $error;
                }
                if ( '' !== $cell ) {
                    if ( ( 'email' === $column['type'] && ! is_email( $cell ) )
                        || ( 'number' === $column['type'] && ( ! is_numeric( $cell ) || ! is_finite( (float) $cell ) ) )
                        || ( 'select' === $column['type'] && ! in_array( $cell, $column['options'], true ) ) ) {
                        return $error;
                    }
                }
                $values[] = $cell;
            }
            $filled_row = (bool) array_filter( $values, static function ( $cell ) { return '' !== $cell; } );
            if ( ! $fixed && ! $filled_row ) {
                continue;
            }
            $has_entries = $has_entries || $filled_row;
            if ( null === $missing_cell ) {
                foreach ( $columns as $index => $column ) {
                    if ( $column['required'] && '' === $values[ $index ] ) {
                        if ( ! $fixed ) {
                            /* translators: 1: Column label, 2: Row number, 3: Table field label. */
                            $message = sprintf( __( 'Complete %1$s in row %2$d of %3$s.', 'hmdia-login-registration' ), $column['label'], $row_index + 1, $field['label'] );
                            return new WP_Error( 'hmdia_contact_table_required_cell', $message );
                        }
                        $missing_cell = array( 'column' => $column['label'], 'row' => $row_index );
                        break;
                    }
                }
            }
            $rows[] = $values;
        }
        if ( ! $has_entries ) {
            return array();
        }
        if ( null !== $missing_cell ) {
            /* translators: 1: Column label, 2: Row label, 3: Table field label. */
            $message = sprintf( __( 'Complete %1$s for %2$s in %3$s.', 'hmdia-login-registration' ), $missing_cell['column'], $row_labels[ $missing_cell['row'] ], $field['label'] );
            return new WP_Error( 'hmdia_contact_table_required_cell', $message );
        }
        // The contact inbox stores each field as up to 10,000 bytes of text.
        if ( strlen( self::value_text( $rows, $columns, $row_labels ) ) > 10000 ) {
            return new WP_Error( 'hmdia_contact_table_length', __( 'The table entries are too long. Shorten the entries and try again.', 'hmdia-login-registration' ) );
        }
        return $rows;
    }

    public static function value_text( $rows, $columns, $row_labels = array() ) {
        $lines = array();
        foreach ( $rows as $row_index => $row ) {
            $cells = array();
            foreach ( $columns as $column_index => $column ) {
                $cells[] = $column['label'] . ': ' . $row[ $column_index ];
            }
            $heading = isset( $row_labels[ $row_index ] ) ? $row_labels[ $row_index ] . ' — ' : '';
            $lines[] = $heading . implode( ' | ', $cells );
        }
        return implode( "\n", $lines );
    }

    /** Preserve the labels and cells of validated rows for presentation. */
    public static function display_rows( $rows, $columns, $row_labels = array() ) {
        $display = array();
        foreach ( $rows as $row_index => $row ) {
            $cells = array();
            foreach ( $columns as $column_index => $column ) {
                $cells[] = array( 'label' => $column['label'], 'value' => $row[ $column_index ] );
            }
            /* translators: %d: Row number. */
            $label = $row_labels[ $row_index ] ?? sprintf( __( 'Row %d', 'hmdia-login-registration' ), $row_index + 1 );
            $display[] = array( 'label' => $label, 'cells' => $cells );
        }
        return $display;
    }

    public static function render( $field, $name, $preview ) {
        $columns = $field['table_columns'];
        $mode = self::sanitize_row_mode( $field['table_row_mode'] ?? '' );
        $fixed = 'fixed' === $mode;
        $row_labels = $fixed ? self::sanitize_rows( $field['table_rows'] ?? array() ) : array( '' );
        $label_id = wp_unique_id( 'hmdia-contact-table-' );
        ?>
        <div class="ui-contact-field ui-contact-field-table" data-table-row-mode="<?php echo esc_attr( $mode ); ?>" role="group" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" data-contact-preview-field="<?php echo esc_attr( $field['key'] ); ?>"<?php if ( ! $preview ) : ?> data-ui-contact-table data-schema="<?php echo esc_attr( $field['table_schema'] ?? self::schema( $field ) ); ?>" data-max-rows="<?php echo esc_attr( (string) self::MAX_ROWS ); ?>"<?php endif; ?>>
            <span id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php if ( $field['required'] ) : ?><i aria-hidden="true">*</i><?php endif; ?></span>
            <?php if ( '' !== $field['placeholder'] ) : ?><small><?php echo esc_html( $field['placeholder'] ); ?></small><?php endif; ?>
            <?php if ( ! $preview ) : ?><input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="" data-ui-contact-table-value><?php endif; ?>
            <div class="ui-contact-table-scroll" role="region" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" tabindex="0">
                <table>
                    <thead><tr>
                        <?php if ( $fixed ) : ?><th scope="col" class="ui-contact-table-row-heading"><span class="screen-reader-text"><?php esc_html_e( 'Row', 'hmdia-login-registration' ); ?></span></th><?php endif; ?>
                        <?php foreach ( $columns as $column ) : ?><th scope="col"><?php echo esc_html( $column['label'] ); ?><?php if ( $column['required'] ) : ?><i aria-hidden="true">*</i><?php endif; ?></th><?php endforeach; ?>
                        <?php if ( ! $fixed ) : ?><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Row actions', 'hmdia-login-registration' ); ?></span></th><?php endif; ?>
                    </tr></thead>
                    <tbody><?php foreach ( $row_labels as $index => $row_label ) { self::render_row( $columns, $preview, $field['table_row_labels'][ $index ] ?? $row_label ); } ?></tbody>
                </table>
            </div>
            <?php if ( ! $fixed ) : ?>
                <button type="button" class="ui-contact-table-action" data-ui-contact-table-add<?php disabled( $preview ); ?>><?php esc_html_e( 'Add row', 'hmdia-login-registration' ); ?></button>
                <?php if ( ! $preview ) : ?><template data-ui-contact-table-row><?php self::render_row( $columns, false ); ?></template><?php endif; ?>
            <?php endif; ?>
            <?php HMDIA_Registration_Settings::render_field_description( $field['description'] ?? '' ); ?>
        </div>
        <?php
    }

    private static function render_row( $columns, $preview, $row_label = '' ) {
        ?>
        <tr>
            <?php if ( '' !== $row_label ) : ?><th scope="row"><?php echo esc_html( $row_label ); ?></th><?php endif; ?>
            <?php foreach ( $columns as $column ) : ?>
                <?php
                $cell_label = $column['label'];
                if ( '' !== $row_label ) {
                    /* translators: 1: Column label, 2: Row label. */
                    $cell_label = sprintf( __( '%1$s, %2$s', 'hmdia-login-registration' ), $column['label'], $row_label );
                }
                ?>
                <td>
                    <?php if ( 'select' === $column['type'] ) : ?>
                        <?php $placeholder = '' !== $column['placeholder'] ? $column['placeholder'] : __( 'Select an option', 'hmdia-login-registration' ); ?>
                        <div class="ui-choice-scope" data-ui-choice-select>
                            <select aria-label="<?php echo esc_attr( $cell_label ); ?>"<?php if ( $column['required'] ) : ?> aria-required="true"<?php endif; ?> data-ui-contact-table-cell data-ui-contact-multi-native data-sav-native-select data-placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php disabled( $preview ); ?>>
                                <option value=""><?php echo esc_html( $placeholder ); ?></option>
                                <?php foreach ( $column['options'] as $option ) : ?><option value="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $column['option_labels'][ $option ] ?? $option ); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php else : ?>
                        <input type="text" inputmode="<?php echo esc_attr( 'email' === $column['type'] ? 'email' : ( 'number' === $column['type'] ? 'decimal' : 'text' ) ); ?>" maxlength="<?php echo esc_attr( (string) self::CELL_LENGTH ); ?>" placeholder="<?php echo esc_attr( $column['placeholder'] ); ?>" aria-label="<?php echo esc_attr( $cell_label ); ?>"<?php if ( $column['required'] ) : ?> aria-required="true"<?php endif; ?> data-ui-contact-table-cell<?php disabled( $preview ); ?>>
                    <?php endif; ?>
                </td>
            <?php endforeach; ?>
            <?php if ( '' === $row_label ) : ?><td><button type="button" class="ui-contact-table-action" data-ui-contact-table-remove aria-label="<?php esc_attr_e( 'Remove row', 'hmdia-login-registration' ); ?>" disabled>×</button></td><?php endif; ?>
        </tr>
        <?php
    }

    public static function render_editor( $field, $index ) {
        $is_table = 'table' === $field['type'];
        $mode = $is_table ? self::sanitize_row_mode( $field['table_row_mode'] ?? '' ) : 'fixed';
        ?>
        <div class="sav-field sav-field-full sav-contact-table-editor" data-sav-contact-table-editor<?php echo $is_table ? '' : ' hidden'; ?>>
            <label class="sav-field sav-contact-table-mode">
                <span><?php esc_html_e( 'Row mode', 'hmdia-login-registration' ); ?></span>
                <select name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][table_row_mode]" data-sav-contact-table-row-mode<?php disabled( ! $is_table ); ?>>
                    <option value="fixed"<?php selected( $mode, 'fixed' ); ?>><?php esc_html_e( 'Admin-defined rows', 'hmdia-login-registration' ); ?></option>
                    <option value="visitor"<?php selected( $mode, 'visitor' ); ?>><?php esc_html_e( 'Visitor-added rows', 'hmdia-login-registration' ); ?></option>
                </select>
            </label>
            <div class="sav-contact-table-rows" data-sav-contact-table-rows-editor<?php echo 'fixed' === $mode ? '' : ' hidden'; ?>>
                <strong><?php esc_html_e( 'Rows', 'hmdia-login-registration' ); ?></strong>
                <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][table_rows]" value="<?php echo esc_attr( (string) wp_json_encode( $field['table_rows'] ?? array() ) ); ?>" data-sav-contact-table-rows<?php disabled( ! $is_table ); ?>>
                <div data-sav-contact-table-row-list></div>
                <button type="button" class="button" data-sav-contact-table-add-row><?php esc_html_e( 'Add row', 'hmdia-login-registration' ); ?></button>
                <template data-sav-contact-table-editor-row-template>
                    <div class="sav-contact-table-editor-row">
                        <label class="sav-field"><span><?php esc_html_e( 'Row label', 'hmdia-login-registration' ); ?></span><input type="text" maxlength="<?php echo esc_attr( (string) self::LABEL_LENGTH ); ?>" data-table-row-label></label>
                        <div class="sav-contact-table-column-actions">
                            <button type="button" class="sav-contact-row-toggle" data-table-row-up aria-label="<?php esc_attr_e( 'Move row up', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
                            <button type="button" class="sav-contact-row-toggle" data-table-row-down aria-label="<?php esc_attr_e( 'Move row down', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
                            <button type="button" class="sav-contact-row-remove" data-table-row-remove aria-label="<?php esc_attr_e( 'Remove row', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                        </div>
                    </div>
                </template>
            </div>
            <strong><?php esc_html_e( 'Columns', 'hmdia-login-registration' ); ?></strong>
            <input type="hidden" name="hmdia_contact[fields][<?php echo esc_attr( $index ); ?>][table_columns]" value="<?php echo esc_attr( (string) wp_json_encode( $field['table_columns'] ?? array() ) ); ?>" data-sav-contact-table-columns<?php disabled( ! $is_table ); ?>>
            <div data-sav-contact-table-column-list></div>
            <button type="button" class="button" data-sav-contact-table-add><?php esc_html_e( 'Add column', 'hmdia-login-registration' ); ?></button>
            <template data-sav-contact-table-column-template>
                <div class="sav-contact-table-column">
                    <label class="sav-field"><span><?php esc_html_e( 'Column label', 'hmdia-login-registration' ); ?></span><input type="text" maxlength="<?php echo esc_attr( (string) self::LABEL_LENGTH ); ?>" data-table-column-label></label>
                    <label class="sav-field"><span><?php esc_html_e( 'Column type', 'hmdia-login-registration' ); ?></span><select data-table-column-type>
                        <?php foreach ( self::types() as $type => $label ) : ?><option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
                    </select></label>
                    <div class="sav-contact-table-column-actions">
                        <button type="button" class="sav-contact-row-toggle" data-table-column-up aria-label="<?php esc_attr_e( 'Move column left', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></button>
                        <button type="button" class="sav-contact-row-toggle" data-table-column-down aria-label="<?php esc_attr_e( 'Move column right', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>
                        <button type="button" class="sav-contact-row-remove" data-table-column-remove aria-label="<?php esc_attr_e( 'Remove column', 'hmdia-login-registration' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
                    </div>
                    <label class="sav-field"><span><?php esc_html_e( 'Placeholder', 'hmdia-login-registration' ); ?></span><input type="text" maxlength="<?php echo esc_attr( (string) self::CELL_LENGTH ); ?>" data-table-column-placeholder></label>
                    <label class="sav-field sav-contact-required-toggle sav-contact-table-required">
                        <span><?php esc_html_e( 'Required', 'hmdia-login-registration' ); ?></span>
                        <span class="sav-switch"><input type="checkbox" data-table-column-required><i aria-hidden="true"></i></span>
                    </label>
                    <label class="sav-field sav-contact-table-options" hidden><span><?php esc_html_e( 'Dropdown choices (one per line)', 'hmdia-login-registration' ); ?></span><textarea data-table-column-options rows="3" maxlength="2420"></textarea></label>
                </div>
            </template>
        </div>
        <?php
    }
}
