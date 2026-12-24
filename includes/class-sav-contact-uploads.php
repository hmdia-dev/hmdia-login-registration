<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Private documents belonging only to accepted Contact Form submissions. */
final class HMDIA_Registration_Contact_Uploads {
    const META            = '_hmdia_registration_contact_upload';
    const SUBMISSION_META = '_hmdia_registration_contact_submission_id';
    const FORM_META       = '_hmdia_registration_contact_form_id';
    const EMAIL_META      = '_hmdia_registration_contact_email_hash';
    const CREATED_META    = '_hmdia_registration_contact_created_at';
    const CLEANUP_HOOK    = 'hmdia_registration_contact_upload_cleanup';
    const MAX_FILE_BYTES  = 5242880;
    const MAX_TOTAL_BYTES = 20971520;

    private static $staged = array();

    public static function bootstrap() {
        add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
        add_action( 'hmdia_registration_contact_submission_deleted', array( __CLASS__, 'delete_for_submission' ) );
        add_action( 'hmdia_registration_form_submission_attachments', array( __CLASS__, 'render_attachments' ) );
        add_action( 'hmdia_registration_contact_submissions_erased', array( __CLASS__, 'erase_email' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
        if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
        }
    }

    public static function deactivate() {
        foreach ( (array) HMDIA_Registration_Compatibility::_get_cron_array() as $timestamp => $hooks ) {
            foreach ( isset( $hooks[ self::CLEANUP_HOOK ] ) ? (array) $hooks[ self::CLEANUP_HOOK ] : array() as $event ) {
                $args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
                HMDIA_Registration_Compatibility::wp_unschedule_event( (int) $timestamp, self::CLEANUP_HOOK, $args );
            }
        }
    }

    private static function error( $message ) {
        return new WP_Error( 'hmdia_contact_upload', $message );
    }

    private static function file_field( $field ) {
        return is_array( $field ) && isset( $field['type'], $field['key'] ) && 'file' === $field['type'] && is_string( $field['key'] ) && preg_match( '/\A[a-z0-9_-]{1,50}\z/', $field['key'] ) && ( ! array_key_exists( 'enabled', $field ) || ! empty( $field['enabled'] ) );
    }

    /** Parse either one file or the parallel arrays generated for multiple uploads. */
    public static function validate_files( $raw, $field ) {
        $error = self::error( __( 'The document upload request is invalid.', 'hmdia-login-registration' ) );
        if ( ! is_array( $raw ) || ! isset( $raw['name'] ) ) { return $error; }
        $files = array();
        if ( is_array( $raw['name'] ) ) {
            $count = count( $raw['name'] );
            $limit = HMDIA_Field_Uploads::count_limit( $field );
            if ( ! $count || $limit < 2 || $count > $limit ) {
                return self::error( sprintf( /* translators: %s: file count limit. */ __( 'Maximum number of files is %s.', 'hmdia-login-registration' ), $limit ) );
            }
            $indices = range( 0, $count - 1 );
            foreach ( $raw as $key => $parts ) {
                if ( ! is_array( $parts ) || array_keys( $parts ) !== $indices ) { return $error; }
                foreach ( $parts as $index => $part ) { $files[ $index ][ $key ] = $part; }
            }
        } else {
            $files[] = $raw;
        }
        $validated = array();
        foreach ( $files as $file ) {
            $file = self::validate_file( $file, $field );
            if ( is_wp_error( $file ) ) { return $file; }
            if ( null === $file ) { return count( $files ) === 1 ? array() : $error; }
            if ( isset( $validated[ $file['tmp_name'] ] ) ) { return $error; }
            $validated[ $file['tmp_name'] ] = $file;
        }
        return array_values( $validated );
    }

    /** Check one PHP upload descriptor before any attachment is created. */
    private static function validate_file( $file, $field ) {
        $parts = array( 'name', 'type', 'tmp_name', 'error', 'size' );
        if ( ! is_array( $file ) || array_diff( $parts, array_keys( $file ) ) || array_diff( array_keys( $file ), array_merge( $parts, array( 'full_path' ) ) ) ) {
            return self::error( __( 'The document upload request is invalid.', 'hmdia-login-registration' ) );
        }
        foreach ( $file as $part ) {
            if ( ! is_scalar( $part ) ) { return self::error( __( 'The document upload request is invalid.', 'hmdia-login-registration' ) ); }
        }
        if ( ! is_string( $file['name'] ) || ! is_string( $file['type'] ) || ! is_string( $file['tmp_name'] ) || ( isset( $file['full_path'] ) && ! is_string( $file['full_path'] ) ) || ( ! is_int( $file['error'] ) && ! is_string( $file['error'] ) ) || ( ! is_int( $file['size'] ) && ! is_string( $file['size'] ) ) || ! preg_match( '/\A[0-9]+\z/', (string) $file['error'] ) || ! preg_match( '/\A[0-9]+\z/', (string) $file['size'] ) || false !== strpos( $file['name'] . $file['tmp_name'], "\0" ) ) {
            return self::error( __( 'The document upload request is invalid.', 'hmdia-login-registration' ) );
        }
        if ( UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
            return '' === $file['name'] && '' === $file['tmp_name'] && 0 === (int) $file['size'] ? null : self::error( __( 'The document upload request is invalid.', 'hmdia-login-registration' ) );
        }
        if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
            return self::error( __( 'The document could not be uploaded. Check the file size and try again.', 'hmdia-login-registration' ) );
        }
        if ( '' === $file['name'] || '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] ) || ! is_file( $file['tmp_name'] ) || is_link( $file['tmp_name'] ) ) {
            return self::error( __( 'Choose a valid document.', 'hmdia-login-registration' ) );
        }
        $size = filesize( $file['tmp_name'] );
        $limit = HMDIA_Field_Uploads::limit( $field );
        if ( false === $size || $size > $limit || $size !== (int) $file['size'] ) {
            return self::error( sprintf( /* translators: %s: maximum file size. */ __( 'Choose a valid document of %s or smaller.', 'hmdia-login-registration' ), size_format( $limit, 2 ) ) );
        }
        $mimes = HMDIA_Field_Uploads::mimes( $field );
        $file['name'] = sanitize_file_name( $file['name'] );
        $original = wp_check_filetype( $file['name'], $mimes );
        $type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
        if ( ! $mimes || empty( $original['ext'] ) || empty( $type['ext'] ) || empty( $type['type'] ) || $original['type'] !== $type['type'] || ! in_array( $type['type'], $mimes, true ) ) {
            return self::error( __( 'This document type is not allowed.', 'hmdia-login-registration' ) );
        }
        if ( ! self::verified_mime( $file['tmp_name'], $type['type'], $size ) ) {
            return self::error( __( 'The document contents do not match an allowed file type.', 'hmdia-login-registration' ) );
        }
        return $file;
    }

    /** Client MIME and an allowlisted extension alone do not identify a document. */
    private static function verified_mime( $path, $expected, $size ) {
        $actual = '';
        if ( function_exists( 'finfo_open' ) ) {
            $info = finfo_open( FILEINFO_MIME_TYPE );
            if ( $info ) { $actual = finfo_file( $info, $path ); }
        } elseif ( function_exists( 'mime_content_type' ) ) {
            $actual = mime_content_type( $path );
        }
        if ( 'text/plain' === $expected && 0 === $size ) { return in_array( $actual, array( 'application/x-empty', 'inode/x-empty', 'text/plain' ), true ); }
        if ( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' !== $expected ) { return $expected === $actual; }
        if ( ! in_array( $actual, array( $expected, 'application/zip' ), true ) ) { return false; }
        // DOCX is a ZIP container. Inspect its directory without extracting files.
        $tail = file_get_contents( $path, false, null, max( 0, $size - 65557 ) );
        $end = is_string( $tail ) ? strrpos( $tail, "PK\x05\x06" ) : false;
        if ( false === $end || strlen( $tail ) < $end + 22 ) { return false; }
        $directory = unpack( 'vdisk/vstart_disk/vdisk_entries/ventries', substr( $tail, $end + 4, 8 ) );
        if ( ! is_array( $directory ) || $directory['disk'] || $directory['start_disk'] || $directory['disk_entries'] !== $directory['entries'] || $directory['entries'] < 1 || $directory['entries'] > 2000 ) { return false; }
        $names = array();
        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            if ( true !== $zip->open( $path ) ) { return false; }
            if ( $zip->numFiles > 2000 ) { $zip->close(); return false; }
            for ( $index = 0; $index < $zip->numFiles; $index++ ) { $names[] = $zip->getNameIndex( $index ); }
            $zip->close();
        } else {
            require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
            $zip = new PclZip( $path );
            $entries = $zip->listContent();
            if ( ! is_array( $entries ) || count( $entries ) > 2000 ) { return false; }
            foreach ( $entries as $entry ) { if ( isset( $entry['filename'] ) ) { $names[] = $entry['filename']; } }
        }
        return in_array( '[Content_Types].xml', $names, true ) && in_array( 'word/document.xml', $names, true ) && ! in_array( 'word/vbaproject.bin', array_map( 'strtolower', $names ), true );
    }

    /** Request-origin, CAPTCHA and abuse checks are performed by Contact_Form::submit(). */
    public static function validate_request( $fields, $all_fields = null ) {
        $known = array();
        foreach ( is_array( $fields ) ? $fields : array() as $field ) {
            if ( ! self::file_field( $field ) ) { continue; }
            $known[ 'hmdia_contact_file_' . $field['key'] ] = $field;
        }
        $allowed_names = array_keys( $known );
        if ( is_array( $all_fields ) ) {
            foreach ( $all_fields as $field ) {
                if ( self::file_field( $field ) ) { $allowed_names[] = 'hmdia_contact_file_' . $field['key']; }
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after the Contact Form nonce, availability, rate-limit and CAPTCHA checks. Descriptors are strictly validated below; no uploaded bytes are persisted here.
        $files = isset( $_FILES ) ? $_FILES : array();
        if ( ! is_array( $files ) || array_diff( array_keys( $files ), $allowed_names ) ) {
            return self::error( __( 'The document upload request contains an unknown field.', 'hmdia-login-registration' ) );
        }
        $uploads = array();
        $total = 0;
        foreach ( $known as $name => $field ) {
            $selected = array_key_exists( $name, $files ) ? self::validate_files( $files[ $name ], $field ) : array();
            if ( is_wp_error( $selected ) ) { return $selected; }
            if ( ! $selected ) {
                if ( ! empty( $field['required'] ) ) {
                    return self::error( sprintf( /* translators: %s: upload field label. */ __( '%s is required.', 'hmdia-login-registration' ), isset( $field['label'] ) && is_scalar( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : __( 'Document', 'hmdia-login-registration' ) ) );
                }
                continue;
            }
            $total += array_sum( array_column( $selected, 'size' ) );
            if ( $total > self::MAX_TOTAL_BYTES ) {
                return self::error( __( 'The combined documents must be 20 MB or smaller.', 'hmdia-login-registration' ) );
            }
            $uploads[ $field['key'] ] = ! empty( $field['upload_rules']['multiple'] ) ? $selected : $selected[0];
        }
        return $uploads;
    }

    public static function stage( $field, $file ) {
        if ( ! self::file_field( $field ) ) { return self::error( __( 'The document upload field is unavailable.', 'hmdia-login-registration' ) ); }
        $file = self::validate_file( $file, $field );
        if ( is_wp_error( $file ) ) { return $file; }
        if ( null === $file ) { return self::error( __( 'Choose a document to upload.', 'hmdia-login-registration' ) ); }
        if ( array_sum( self::$staged ) + (int) $file['size'] > self::MAX_TOTAL_BYTES ) { return self::error( __( 'The combined documents must be 20 MB or smaller.', 'hmdia-login-registration' ) ); }
        $record = HMDIA_Registration_Private_Files::store_upload( $file );
        if ( is_wp_error( $record ) ) { return $record; }
        $id = isset( $record['attachment_id'] ) ? absint( $record['attachment_id'] ) : 0;
        if ( ! $id ) { return self::error( __( 'The document could not be stored.', 'hmdia-login-registration' ) ); }
        $created = (string) time();
        update_post_meta( $id, self::META, '1' );
        update_post_meta( $id, self::CREATED_META, $created );
        if ( ! self::is_owned( $id ) || ! get_post_meta( $id, '_hmdia_registration_pending_registration_upload', true ) || $created !== get_post_meta( $id, self::CREATED_META, true ) ) {
            // store_upload() created this exact private attachment in this request.
            wp_delete_attachment( $id, true );
            return self::error( __( 'The document could not be stored.', 'hmdia-login-registration' ) );
        }
        self::$staged[ $id ] = (int) $file['size'];
        return $record;
    }

    /** Ownership never relies on a supplied URL or a filesystem path. */
    public static function is_owned( $id ) {
        if ( ! is_scalar( $id ) || ! absint( $id ) ) { return false; }
        $id = absint( $id );
        $post = get_post( $id );
        if ( ! $post || 'attachment' !== $post->post_type || '1' !== get_post_meta( $id, self::META, true ) || get_post_meta( $id, '_hmdia_registration_registration_user_id', true ) ) { return false; }
        $record = get_post_meta( $id, HMDIA_Registration_Private_Files::META, true );
        return is_array( $record ) && isset( $record['id'], $record['name'], $record['mime'], $record['size'], $record['sha256'] ) && is_string( $record['id'] ) && preg_match( '/\A[a-f0-9]{48}\z/', $record['id'] ) && is_string( $record['name'] ) && '' !== $record['name'] && is_string( $record['mime'] ) && in_array( $record['mime'], HMDIA_Registration_Registration_Fields::allowed_upload_mimes(), true ) && is_scalar( $record['size'] ) && preg_match( '/\A[0-9]+\z/', (string) $record['size'] ) && (int) $record['size'] <= self::MAX_FILE_BYTES && is_string( $record['sha256'] ) && preg_match( '/\A[a-f0-9]{64}\z/', $record['sha256'] );
    }

    private static function email_hash( $email ) {
        $email = is_string( $email ) ? sanitize_email( $email ) : '';
        return is_email( $email ) ? hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) ) : '';
    }

    private static function clear_pending_event( $id ) {
        return HMDIA_Registration_Compatibility::wp_clear_scheduled_hook( 'hmdia_registration_cleanup_pending_registration_upload', array( absint( $id ) ), true );
    }

    public static function commit( $records, $submission_id, $sender_email, $form_id = 0 ) {
        $submission_id = absint( $submission_id );
        $form_id = absint( $form_id );
        $hash = self::email_hash( $sender_email );
        $created = (string) time();
        foreach ( is_array( $records ) ? $records : array() as $record ) {
            $id = is_array( $record ) && isset( $record['attachment_id'] ) ? absint( $record['attachment_id'] ) : 0;
            if ( ! isset( self::$staged[ $id ] ) || ! self::is_owned( $id ) || ! get_post_meta( $id, '_hmdia_registration_pending_registration_upload', true ) ) { return self::error( __( 'The document could not be attached to your message. Please try again.', 'hmdia-login-registration' ) ); }
            update_post_meta( $id, self::SUBMISSION_META, (string) $submission_id );
            if ( $form_id ) {
                update_post_meta( $id, self::FORM_META, (string) $form_id );
                if ( (string) $form_id !== get_post_meta( $id, self::FORM_META, true ) ) {
                    return self::error( __( 'The document could not be attached to your message. Please try again.', 'hmdia-login-registration' ) );
                }
            }
            update_post_meta( $id, self::EMAIL_META, $hash );
            update_post_meta( $id, self::CREATED_META, $created );
            if ( (string) $submission_id !== get_post_meta( $id, self::SUBMISSION_META, true ) || $hash !== get_post_meta( $id, self::EMAIL_META, true ) || $created !== get_post_meta( $id, self::CREATED_META, true ) ) { return self::error( __( 'The document could not be attached to your message. Please try again.', 'hmdia-login-registration' ) ); }
            delete_post_meta( $id, '_hmdia_registration_pending_registration_upload' );
            $cleared = self::clear_pending_event( $id );
            if ( metadata_exists( 'post', $id, '_hmdia_registration_pending_registration_upload' ) || false === $cleared || is_wp_error( $cleared ) || wp_next_scheduled( 'hmdia_registration_cleanup_pending_registration_upload', array( $id ) ) ) { return self::error( __( 'The document could not be attached to your message. Please try again.', 'hmdia-login-registration' ) ); }
        }
        return true;
    }

    public static function rollback( $records ) {
        foreach ( is_array( $records ) ? $records : array() as $record ) {
            $id = is_array( $record ) && isset( $record['attachment_id'] ) ? absint( $record['attachment_id'] ) : 0;
            if ( isset( self::$staged[ $id ] ) && self::is_owned( $id ) ) {
                self::clear_pending_event( $id );
                wp_delete_attachment( $id, true );
                unset( self::$staged[ $id ] );
            }
        }
    }

    /** Cursor batches remain stable while matching attachments are deleted. */
    private static function attachment_ids( $after = 0, $meta_key = '', $meta_value = '' ) {
        global $wpdb;
        $sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} owned ON owned.post_id = p.ID WHERE p.post_type = 'attachment' AND p.ID > %d AND owned.meta_key = %s AND owned.meta_value = '1'";
        $args = array( absint( $after ), self::META );
        if ( '' !== $meta_key ) {
            $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} binding WHERE binding.post_id = p.ID AND binding.meta_key = %s AND binding.meta_value = %s)";
            $args[] = $meta_key;
            $args[] = (string) $meta_value;
        }
        $sql .= ' ORDER BY p.ID ASC LIMIT 100';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed WordPress table identifiers and bound values; cursor-limited reads must reflect current ownership during deletion.
        return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) );
    }

    private static function delete_owned( $id ) {
        if ( ! self::is_owned( $id ) ) { return false; }
        self::clear_pending_event( $id );
        return (bool) wp_delete_attachment( $id, true );
    }

    private static function submission_exists( $id ) {
        if ( ! class_exists( 'HMDIA_Registration_Form_Submissions' ) || ! HMDIA_Registration_Form_Submissions::table_ready() ) { return null; }
        global $wpdb;
        $table = HMDIA_Registration_Form_Submissions::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed plugin-owned inbox table and bound ID; do not delete files when the database is unavailable.
        $found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d LIMIT 1", absint( $id ) ) );
        return $wpdb->last_error ? null : (bool) $found;
    }

    /** Reconcile retained files even when the Contact Form has been disabled. */
    public static function cleanup( $after = 0 ) {
        if ( ! $after && class_exists( 'HMDIA_Registration_Form_Submissions' ) ) {
            HMDIA_Registration_Form_Submissions::maybe_cleanup();
        }
        $ids = self::attachment_ids( $after );
        $retention = array();
        $now = time();
        $contact_class_loaded = class_exists( 'HMDIA_Registration_Contact_Form' );
        foreach ( $ids as $id ) {
            if ( ! self::is_owned( $id ) ) { continue; }
            $pending = get_post_meta( $id, '_hmdia_registration_pending_registration_upload', true );
            $created = absint( get_post_meta( $id, self::CREATED_META, true ) );
            if ( $pending ) {
                $started = absint( $pending ) ?: $created;
                if ( $started && $started <= time() - 3 * HOUR_IN_SECONDS ) { self::delete_owned( $id ); }
                continue;
            }
            $submission = absint( get_post_meta( $id, self::SUBMISSION_META, true ) );
            if ( $submission ) {
                // An inbox record owns its files for its whole lifetime.
                if ( false === self::submission_exists( $submission ) ) {
                    self::delete_owned( $id );
                }
                continue;
            }

            // Mail-only forms have no inbox row to define the cutoff.
            $form_id = absint( get_post_meta( $id, self::FORM_META, true ) );
            if ( ! array_key_exists( $form_id, $retention ) ) {
                $retention[ $form_id ] = $contact_class_loaded ? HMDIA_Registration_Contact_Form::form_retention_days( $form_id ) : null;
            }
            $days = $retention[ $form_id ];
            if ( $days && $created && $created < $now - $days * DAY_IN_SECONDS ) {
                self::delete_owned( $id );
            }
        }
        if ( 100 === count( $ids ) ) {
            $args = array( end( $ids ) );
            if ( ! wp_next_scheduled( self::CLEANUP_HOOK, $args ) ) { wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CLEANUP_HOOK, $args ); }
        }
    }

    public static function delete_for_submission( $submission_id ) {
        $submission_id = absint( $submission_id );
        if ( ! $submission_id ) { return; }
        $after = 0;
        do {
            $ids = self::attachment_ids( $after, self::SUBMISSION_META, $submission_id );
            foreach ( $ids as $id ) { self::delete_owned( $id ); $after = $id; }
        } while ( 100 === count( $ids ) );
    }

    public static function erase_email( $email ) {
        $hash = self::email_hash( $email );
        if ( ! $hash ) { return false; }
        $removed = false;
        $after = 0;
        do {
            $ids = self::attachment_ids( $after, self::EMAIL_META, $hash );
            foreach ( $ids as $id ) { $removed = self::delete_owned( $id ) || $removed; $after = $id; }
        } while ( 100 === count( $ids ) );
        return $removed;
    }

    public static function erasers( $erasers ) {
        $erasers['hmdia-contact-uploads'] = array( 'eraser_friendly_name' => __( 'HMDIA Contact Form uploads', 'hmdia-login-registration' ), 'callback' => array( __CLASS__, 'privacy_erase' ) );
        return $erasers;
    }

    public static function privacy_erase( $email, $page = 1 ) {
        $hash = self::email_hash( $email );
        $cursor_key = 'hmdia_registration_contact_upload_erase_' . $hash;
        $after = $hash && absint( $page ) > 1 ? absint( HMDIA_Registration_Compatibility::get_transient( $cursor_key ) ) : 0;
        if ( $hash && absint( $page ) <= 1 ) { HMDIA_Registration_Compatibility::delete_transient( $cursor_key ); }
        $ids = $hash ? self::attachment_ids( $after, self::EMAIL_META, $hash ) : array();
        $removed = false;
        $retained = false;
        foreach ( $ids as $id ) {
            if ( self::delete_owned( $id ) ) { $removed = true; } else { $retained = true; }
        }
        $done = count( $ids ) < 100;
        if ( $hash ) {
            if ( $done ) { HMDIA_Registration_Compatibility::delete_transient( $cursor_key ); }
            else { HMDIA_Registration_Compatibility::set_transient( $cursor_key, end( $ids ), DAY_IN_SECONDS ); }
        }
        return array( 'items_removed' => $removed, 'items_retained' => $retained, 'messages' => $retained ? array( __( 'Some Contact Form documents could not be removed.', 'hmdia-login-registration' ) ) : array(), 'done' => $done );
    }

    /** The existing private download handler independently authorizes every URL. */
    public static function render_attachments( $row ) {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! is_object( $row ) || empty( $row->id ) ) { return; }
        $files = array();
        foreach ( self::attachment_ids( 0, self::SUBMISSION_META, absint( $row->id ) ) as $id ) {
            if ( self::is_owned( $id ) && ! get_post_meta( $id, '_hmdia_registration_pending_registration_upload', true ) ) { $files[ $id ] = get_post_meta( $id, HMDIA_Registration_Private_Files::META, true ); }
        }
        if ( ! $files ) { return; }
        ?><div class="sav-submission-attachments"><h3><?php esc_html_e( 'Attachments', 'hmdia-login-registration' ); ?></h3><ul><?php foreach ( $files as $id => $file ) : ?><li><a href="<?php echo esc_url( HMDIA_Registration_Private_Files::url( $id ) ); ?>"><?php echo esc_html( $file['name'] ); ?></a> <span><?php echo esc_html( size_format( (int) $file['size'] ) ); ?></span></li><?php endforeach; ?></ul></div><?php
    }
}
