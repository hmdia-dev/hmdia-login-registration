<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Encrypted registration documents with authenticated downloads and staged migration. */
final class HMDIA_Registration_Private_Files {
    const META = '_hmdia_registration_private_file';
    const OWNER = '_hmdia_registration_registration_user_id';
    const RETRY_ERASURE = 'hmdia_registration_retry_deleted_user_files';
    const MAGIC = "HMDIAFILE1\n";

    public static function bootstrap() {
        add_action( 'admin_post_hmdia_private_download', array( __CLASS__, 'download' ) );
        add_action( 'admin_post_nopriv_hmdia_private_download', array( __CLASS__, 'download' ) );
        add_action( 'admin_post_hmdia_private_migrate', array( __CLASS__, 'admin_migrate' ) );
        add_action( 'wp_ajax_hmdia_registration_private_document_tools', array( __CLASS__, 'ajax_render_tools' ) );
        add_filter( 'wp_get_attachment_url', array( __CLASS__, 'attachment_url' ), 100, 2 );
        add_filter( 'rest_prepare_attachment', array( __CLASS__, 'rest_attachment' ), 100, 3 );
        add_filter( 'rest_attachment_query', array( __CLASS__, 'hide_rest_files' ) );
        add_action( 'delete_attachment', array( __CLASS__, 'delete_storage' ) );
        add_action( 'deleted_user', array( __CLASS__, 'account_deleted' ) );
        add_action( self::RETRY_ERASURE, array( __CLASS__, 'retry_deleted_user' ) );
    }

    private static function error( $message ) {
        return new WP_Error( 'hmdia_private_file', $message );
    }

    private static function key() {
        return hash( 'sha256', wp_salt( 'auth' ) . '|hmdia-private-files-v1', true );
    }

    private static function filesystem() {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        return new WP_Filesystem_Direct( null );
    }

    private static function directory() {
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) ) { return self::error( __( 'The upload directory is unavailable.', 'hmdia-login-registration' ) ); }
        $path = trailingslashit( $uploads['basedir'] ) . 'hmdia-private';
        if ( ! wp_mkdir_p( $path ) || ! self::filesystem()->is_writable( $path ) || is_link( $path ) ) {
            return self::error( __( 'Private storage is unavailable. Check directory permissions.', 'hmdia-login-registration' ) );
        }
        // Confidentiality comes from authenticated encryption. These files add
        // defense in depth; protection does not depend on Apache rewrite rules.
        if ( ! file_exists( $path . '/index.php' ) ) { file_put_contents( $path . '/index.php', "<?php // No directory listing.\n" ); }
        if ( ! file_exists( $path . '/.htaccess' ) ) { file_put_contents( $path . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); }
        return $path;
    }

    private static function encrypt_file( $source, $name, $mime ) {
        if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) ) {
            return self::error( __( 'Private uploads require OpenSSL with AES-256-GCM. No public file was created.', 'hmdia-login-registration' ) );
        }
        $dir = self::directory();
        if ( is_wp_error( $dir ) ) { return $dir; }
        if ( ! is_file( $source ) || is_link( $source ) || filesize( $source ) > 20 * MB_IN_BYTES ) {
            return self::error( __( 'The source document cannot be safely read.', 'hmdia-login-registration' ) );
        }
        $plain = file_get_contents( $source );
        if ( false === $plain ) { return self::error( __( 'The source document could not be read.', 'hmdia-login-registration' ) ); }
        try { $iv = random_bytes( 12 ); $id = bin2hex( random_bytes( 24 ) ); }
        catch ( Throwable $e ) { return self::error( __( 'Secure randomness is unavailable.', 'hmdia-login-registration' ) ); }
        $tag = '';
        $cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $id );
        if ( false === $cipher || 16 !== strlen( $tag ) ) { return self::error( __( 'The document could not be encrypted.', 'hmdia-login-registration' ) ); }
        $payload = self::MAGIC . $iv . $tag . $cipher;
        $path = $dir . '/' . $id . '.bin';
        if ( file_exists( $path ) ) { return self::error( __( 'Please retry the document upload.', 'hmdia-login-registration' ) ); }
        $written = self::filesystem()->put_contents( $path, $payload, 0600 );
        $record = array( 'id' => $id, 'name' => sanitize_file_name( $name ), 'mime' => sanitize_mime_type( $mime ), 'size' => strlen( $plain ), 'sha256' => hash( 'sha256', $plain ) );
        $check = self::read_record( $record );
        if ( ! $written || is_wp_error( $check ) || ! hash_equals( hash( 'sha256', $plain ), hash( 'sha256', $check ) ) ) {
            wp_delete_file( $path );
            return self::error( __( 'The encrypted document failed verification. The original was kept.', 'hmdia-login-registration' ) );
        }
        return $record;
    }

    public static function read_record( $record ) {
        if ( ! is_array( $record ) || empty( $record['id'] ) || ! preg_match( '/\A[a-f0-9]{48}\z/', $record['id'] ) || ! function_exists( 'openssl_decrypt' ) ) {
            return self::error( __( 'The private document is unavailable.', 'hmdia-login-registration' ) );
        }
        $dir = self::directory();
        if ( is_wp_error( $dir ) ) { return $dir; }
        $path = $dir . '/' . $record['id'] . '.bin';
        if ( ! is_file( $path ) || is_link( $path ) || filesize( $path ) > 21 * MB_IN_BYTES ) {
            return self::error( __( 'The private document is unavailable.', 'hmdia-login-registration' ) );
        }
        $bytes = file_get_contents( $path );
        $offset = strlen( self::MAGIC );
        if ( false === $bytes || substr( $bytes, 0, $offset ) !== self::MAGIC || strlen( $bytes ) < $offset + 28 ) {
            return self::error( __( 'The private document is damaged.', 'hmdia-login-registration' ) );
        }
        $plain = openssl_decrypt( substr( $bytes, $offset + 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $bytes, $offset, 12 ), substr( $bytes, $offset + 12, 16 ), $record['id'] );
        if ( false === $plain || ! isset( $record['sha256'] ) || ! hash_equals( $record['sha256'], hash( 'sha256', $plain ) ) ) {
            return self::error( __( 'The private document could not be verified. Check the site encryption keys or restore a backup.', 'hmdia-login-registration' ) );
        }
        return $plain;
    }

    public static function store_upload( $file ) {
        if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) || ! isset( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || empty( $file['name'] ) || filesize( $file['tmp_name'] ) > HMDIA_Registration_Registration_Fields::max_upload_bytes() ) {
            return self::error( __( 'Choose a valid document of 5 MB or smaller.', 'hmdia-login-registration' ) );
        }
        $type = wp_check_filetype_and_ext( $file['tmp_name'], sanitize_file_name( $file['name'] ), HMDIA_Registration_Registration_Fields::allowed_upload_mimes() );
        if ( empty( $type['ext'] ) || empty( $type['type'] ) ) { return self::error( __( 'This document type is not allowed.', 'hmdia-login-registration' ) ); }
        $record = self::encrypt_file( $file['tmp_name'], $file['name'], $type['type'] );
        if ( is_wp_error( $record ) ) { return $record; }
        $dir = self::directory();
        $id = wp_insert_attachment( array(
            'post_mime_type' => $type['type'], 'post_title' => sanitize_text_field( pathinfo( $file['name'], PATHINFO_FILENAME ) ),
            'post_status' => 'private', 'post_author' => 0,
            'meta_input' => array( self::META => $record, '_hmdia_registration_pending_registration_upload' => (string) time() ),
        ), $dir . '/' . $record['id'] . '.bin', 0, true );
        if ( is_wp_error( $id ) ) { wp_delete_file( $dir . '/' . $record['id'] . '.bin' ); return $id; }
        wp_schedule_single_event( time() + 3 * HOUR_IN_SECONDS, 'hmdia_registration_cleanup_pending_registration_upload', array( $id ) );
        return array( 'attachment_id' => $id, 'name' => $record['name'], 'url' => self::url( $id ), 'mime' => $record['mime'], 'size' => $record['size'] );
    }

    public static function url( $id ) {
        return add_query_arg( array( 'action' => 'hmdia_private_download', 'attachment_id' => absint( $id ) ), admin_url( 'admin-post.php' ) );
    }

    public static function attachment_url( $url, $id ) {
        return get_post_meta( $id, self::META, true ) ? self::url( $id ) : $url;
    }

    public static function can_download( $id ) {
        $owner = absint( get_post_meta( $id, '_hmdia_registration_registration_user_id', true ) );
        return is_user_logged_in() && ( current_user_can( 'manage_options' ) || ( $owner && get_current_user_id() === $owner ) );
    }

    public static function download() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only download; every request separately requires a signed-in user and can_download() ownership/administrator authorization.
        $id = isset( $_GET['attachment_id'] ) ? absint( $_GET['attachment_id'] ) : 0; // Read-only route; authorization is checked for every request.
        if ( ! is_user_logged_in() ) { auth_redirect(); exit; }
        if ( ! self::can_download( $id ) ) { wp_die( esc_html__( 'You cannot access this document.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) ); }
        $record = get_post_meta( $id, self::META, true );
        $plain = self::read_record( $record );
        if ( is_wp_error( $plain ) ) { wp_die( esc_html( $plain->get_error_message() ), '', array( 'response' => 404 ) ); }
        nocache_headers();
        header( 'Cache-Control: private, no-store, max-age=0' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Referrer-Policy: no-referrer' );
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\'' . rawurlencode( $record['name'] ) );
        header( 'Content-Length: ' . strlen( $plain ) );
        echo $plain; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- verified binary download, never HTML.
        exit;
    }

    public static function rest_attachment( $response, $post, $request ) {
        if ( get_post_meta( $post->ID, self::META, true ) && ! self::can_download( $post->ID ) ) {
            return new WP_Error( 'rest_forbidden', __( 'You cannot access this document.', 'hmdia-login-registration' ), array( 'status' => 403 ) );
        }
        return $response;
    }

    public static function hide_rest_files( $args ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            $existing = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Metadata filter is necessary to exclude private documents or find bounded migration batches; WordPress handles query caching and pagination.
            $args['meta_query'] = HMDIA_Registration_Compatibility::meta_query( array( 'relation' => 'AND', $existing, array( 'key' => self::META, 'compare' => 'NOT EXISTS' ) ) );
        }
        return $args;
    }

    public static function delete_storage( $id ) {
        $records = get_post_meta( $id, '_hmdia_registration_private_archives', true );
        $records = is_array( $records ) ? $records : array();
        $records[] = get_post_meta( $id, self::META, true );
        $dir = self::directory();
        if ( is_wp_error( $dir ) ) { return; }
        foreach ( $records as $record ) {
            if ( is_array( $record ) && is_string( $record['id'] ?? null ) && preg_match( '/\A[a-f0-9]{48}\z/', $record['id'] ) ) {
                $path = $dir . '/' . $record['id'] . '.bin';
                if ( file_exists( $path ) ) { wp_delete_file( $path ); }
            }
        }
    }

    private static function belongs_to_user( $id, $user_id ) {
        if ( ! $user_id || 'attachment' !== get_post_type( $id )
            || metadata_exists( 'post', $id, HMDIA_Registration_Contact_Uploads::META )
            || ! get_post_meta( $id, self::META, true ) ) {
            return false;
        }
        $owners = array_merge( get_post_meta( $id, self::OWNER ), get_post_meta( $id, '_sav_registration_user_id' ) );
        foreach ( $owners as $owner ) {
            if ( ! is_scalar( $owner ) || (string) $owner !== (string) $user_id ) {
                return false;
            }
        }
        return ! empty( $owners );
    }

    /** Find finalized private uploads independently of the current form and user metadata. */
    public static function registration_documents( $user_id ) {
        global $wpdb;
        $user_id = absint( $user_id );
        if ( ! $user_id ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Include private and trashed attachments, even after the user and their metadata have been removed.
        $ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
             WHERE p.post_type = 'attachment' AND m.meta_key IN (%s, %s) AND m.meta_value = %s",
            self::OWNER, '_sav_registration_user_id', (string) $user_id
        ) );
        if ( $wpdb->last_error ) {
            return self::error( __( 'Unable to retrieve registration documents.', 'hmdia-login-registration' ) );
        }
        $documents = array();
        foreach ( $ids as $id ) {
            if ( self::belongs_to_user( $id, $user_id ) ) {
                $record = get_post_meta( $id, self::META, true );
                $name = is_string( $record['name'] ?? null ) ? $record['name'] : '';
                $documents[ (int) $id ] = sanitize_file_name( wp_basename( $name ) );
            }
        }
        return $documents;
    }

    /** Keep the attachment and its owner available for retry if a file cannot be removed. */
    private static function remove_document_files( $id, $user_id ) {
        if ( ! self::belongs_to_user( $id, $user_id ) ) {
            return false;
        }
        $pending = get_post_meta( $id, '_hmdia_registration_private_cleanup_pending', true );
        if ( $pending && ( ! is_array( $pending ) || true !== self::retry_cleanup( $id, $pending ) ) ) {
            return false;
        }
        $dir = self::directory();
        if ( is_wp_error( $dir ) ) {
            return false;
        }
        $record = get_post_meta( $id, self::META, true );
        $archives = get_post_meta( $id, '_hmdia_registration_private_archives', true );
        $paths = array();
        foreach ( array_merge( array( $record ), $archives ? (array) $archives : array() ) as $file ) {
            if ( ! is_array( $file ) || ! is_string( $file['id'] ?? null ) || ! preg_match( '/\A[a-f0-9]{48}\z/', $file['id'] ) ) {
                return false;
            }
            $path = $dir . '/' . $file['id'] . '.bin';
            if ( is_link( $path ) ) {
                return false;
            }
            $paths[] = $path;
        }
        $attached = get_attached_file( $id, true );
        if ( $attached && wp_normalize_path( $attached ) !== wp_normalize_path( $paths[0] ) ) {
            return false;
        }
        global $wpdb;
        // Do not remove an encrypted file shared with another Media Library attachment.
        foreach ( $paths as $path ) {
            $relative = 'hmdia-private/' . wp_basename( $path );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify exclusive ownership before deleting the file.
            $shared = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (%s, %s) AND post_id <> %d LIMIT 1", $relative, $path, $id ) );
            if ( $wpdb->last_error || $shared ) {
                return false;
            }
        }
        foreach ( $paths as $path ) {
            if ( file_exists( $path ) ) {
                wp_delete_file( $path );
                clearstatcache( true, $path );
                if ( file_exists( $path ) ) {
                    return false;
                }
            }
        }
        return true;
    }

    private static function erase_document( $id, $user_id ) {
        // Respect deletion vetoes before touching the encrypted data.
        $guard = static function ( $delete, $post ) use ( $id, $user_id ) {
            if ( null !== $delete || (int) $post->ID !== $id ) {
                return $delete;
            }
            return self::remove_document_files( $id, $user_id ) ? null : false;
        };
        add_filter( 'pre_delete_attachment', $guard, PHP_INT_MAX, 2 );
        try {
            return wp_delete_attachment( $id, true ) && ! get_post( $id );
        } finally {
            remove_filter( 'pre_delete_attachment', $guard, PHP_INT_MAX );
        }
    }

    public static function erase_registration_documents( $user_id, &$retained ) {
        $documents = self::registration_documents( $user_id );
        if ( is_wp_error( $documents ) ) {
            $retained = true;
            return false;
        }
        $removed = false;
        foreach ( array_keys( $documents ) as $id ) {
            $result = HMDIA_Registration_Security::with_lock( 'private_migrate_' . $id, static function () use ( $id, $user_id ) {
                return self::erase_document( $id, $user_id );
            } );
            if ( true === $result ) {
                $removed = true;
            } else {
                $retained = true;
            }
        }
        return $removed;
    }

    public static function retry_deleted_user( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ( get_userdata( $user_id ) && ( ! is_multisite() || is_user_member_of_blog( $user_id ) ) ) ) {
            return;
        }
        $retained = false;
        self::erase_registration_documents( $user_id, $retained );
        if ( $retained && ! wp_next_scheduled( self::RETRY_ERASURE, array( $user_id ) ) ) {
            wp_schedule_single_event( time() + DAY_IN_SECONDS, self::RETRY_ERASURE, array( $user_id ) );
        }
    }

    public static function account_deleted( $user_id ) {
        if ( ! is_multisite() || get_userdata( $user_id ) ) {
            self::retry_deleted_user( $user_id );
            return;
        }
        // Network deletion also removes uploads on sites the user previously left.
        foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
            switch_to_blog( $site_id );
            try {
                self::retry_deleted_user( $user_id );
            } finally {
                restore_current_blog();
            }
        }
    }

    /** Enumerate only files proven to belong to an HMDIA registration attachment. */
    public static function migration_plan( $id ) {
        $id = absint( $id );
        if ( ! get_post_meta( $id, '_hmdia_registration_registration_user_id', true ) && ! get_post_meta( $id, '_hmdia_registration_pending_registration_upload', true ) ) {
            return self::error( __( 'This attachment is not a registration document.', 'hmdia-login-registration' ) );
        }
        if ( get_post_meta( $id, self::META, true ) ) {
            $pending = get_post_meta( $id, '_hmdia_registration_private_cleanup_pending', true );
            return $pending ? $pending : self::error( __( 'This document is already migrated.', 'hmdia-login-registration' ) );
        }
        $main = get_attached_file( $id, true );
        $uploads = wp_upload_dir();
        $root = realpath( $uploads['basedir'] );
        if ( ! $main || ! $root || ! is_file( $main ) ) { return self::error( __( 'The original local file is missing. Restore it before migrating.', 'hmdia-login-registration' ) ); }
        $files = array( $main );
        $meta = wp_get_attachment_metadata( $id );
        $base = dirname( $main );
        foreach ( isset( $meta['sizes'] ) ? (array) $meta['sizes'] : array() as $size ) {
            if ( ! empty( $size['file'] ) ) { $files[] = $base . '/' . $size['file']; }
        }
        if ( ! empty( $meta['original_image'] ) ) { $files[] = $base . '/' . $meta['original_image']; }
        foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
            if ( is_array( $size ) && ! empty( $size['file'] ) ) { $files[] = $base . '/' . $size['file']; }
        }
        $plan = array();
        foreach ( array_unique( $files ) as $file ) {
            if ( ! file_exists( $file ) ) { continue; }
            $real = realpath( $file );
            if ( is_link( $file ) || ! $real || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) ) {
                return self::error( __( 'A document path is outside the local upload directory.', 'hmdia-login-registration' ) );
            }
            $plan[] = array( 'path' => $real, 'sha256' => hash_file( 'sha256', $real ), 'size' => filesize( $real ) );
        }
        global $wpdb;
        $relative = get_post_meta( $id, '_wp_attached_file', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared migration safety check must see current shared file references before deleting a public source.
        $shared = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1", $relative, $id ) );
        if ( $shared ) { return self::error( __( 'Another attachment uses this source file. Resolve that shared reference before migrating.', 'hmdia-login-registration' ) ); }
        return $plan;
    }

    public static function migrate( $id ) {
        if ( ! current_user_can( 'manage_options' ) ) { return self::error( __( 'Administrator access is required.', 'hmdia-login-registration' ) ); }
        return HMDIA_Registration_Security::with_lock( 'private_migrate_' . absint( $id ), static function () use ( $id ) {
            $plan = self::migration_plan( $id );
            if ( is_wp_error( $plan ) ) { return $plan; }
            if ( get_post_meta( $id, self::META, true ) ) { return self::retry_cleanup( $id, $plan ); }
            $records = array();
            foreach ( $plan as $file ) {
                $record = self::encrypt_file( $file['path'], basename( $file['path'] ), get_post_mime_type( $id ) );
                if ( is_wp_error( $record ) ) { return $record; }
                if ( ! hash_equals( $file['sha256'], $record['sha256'] ) ) { return self::error( __( 'A source document changed. The originals were kept.', 'hmdia-login-registration' ) ); }
                $records[] = $record;
            }
            if ( ! $records ) { return self::error( __( 'No local files were found.', 'hmdia-login-registration' ) ); }
            // Recheck all originals before switching metadata or removing a byte.
            foreach ( $plan as $file ) {
                if ( ! is_file( $file['path'] ) || ! hash_equals( $file['sha256'], hash_file( 'sha256', $file['path'] ) ) ) { return self::error( __( 'A source file changed during migration. Originals were kept.', 'hmdia-login-registration' ) ); }
            }
            $record = array_shift( $records );
            update_post_meta( $id, '_hmdia_registration_private_archives', $records );
            update_post_meta( $id, '_hmdia_registration_private_legacy_metadata', array( 'file' => get_post_meta( $id, '_wp_attached_file', true ), 'metadata' => wp_get_attachment_metadata( $id ), 'backups' => get_post_meta( $id, '_wp_attachment_backup_sizes', true ) ) );
            update_post_meta( $id, self::META, $record );
            if ( get_post_meta( $id, self::META, true ) !== $record ) { return self::error( __( 'Migration metadata could not be saved. Originals were kept.', 'hmdia-login-registration' ) ); }
            $dir = self::directory();
            update_attached_file( $id, $dir . '/' . $record['id'] . '.bin' );
            delete_post_meta( $id, '_wp_attachment_metadata' );
            delete_post_meta( $id, '_wp_attachment_backup_sizes' );
            wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
            $left = array();
            foreach ( $plan as $file ) {
                if ( ! is_file( $file['path'] ) || ! hash_equals( $file['sha256'], hash_file( 'sha256', $file['path'] ) ) ) { $left[] = $file; continue; }
                wp_delete_file( $file['path'] );
                if ( file_exists( $file['path'] ) ) { $left[] = $file; }
            }
            update_post_meta( $id, '_hmdia_registration_private_cleanup_pending', $left );
            self::refresh_user_links( $id );
            if ( $left ) { return self::error( __( 'The encrypted copy is verified, but some public local copies could not be removed. Correct their permissions and retry cleanup.', 'hmdia-login-registration' ) ); }
            return true;
        }, 5 );
    }

    private static function retry_cleanup( $id, $plan ) {
        $records = (array) get_post_meta( $id, '_hmdia_registration_private_archives', true );
        $records[] = get_post_meta( $id, self::META, true );
        foreach ( $records as $record ) { if ( is_wp_error( self::read_record( $record ) ) ) { return self::error( __( 'Verify the encrypted backup before retrying cleanup.', 'hmdia-login-registration' ) ); } }
        $uploads = wp_upload_dir(); $root = realpath( $uploads['basedir'] ); $left = array();
        foreach ( $plan as $file ) {
            if ( ! file_exists( $file['path'] ) ) { continue; }
            $real = realpath( $file['path'] );
            if ( ! $root || ! $real || is_link( $file['path'] ) || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) || ! hash_equals( $file['sha256'], hash_file( 'sha256', $real ) ) ) { $left[] = $file; continue; }
            wp_delete_file( $real ); if ( file_exists( $real ) ) { $left[] = $file; }
        }
        update_post_meta( $id, '_hmdia_registration_private_cleanup_pending', $left );
        return $left ? self::error( __( 'Some public copies still need manual review. No changed files were deleted.', 'hmdia-login-registration' ) ) : true;
    }

    public static function refresh_user_links( $id ) {
        $owner = absint( get_post_meta( $id, '_hmdia_registration_registration_user_id', true ) );
        if ( ! $owner ) { return; }
        foreach ( get_user_meta( $owner ) as $key => $stored ) {
            $key = HMDIA_Registration_Compatibility::canonical_meta_key( $key );
            if ( 0 !== strpos( $key, 'hmdia_registration_reg_field_' ) && ! in_array( $key, array( 'hmdia_registration_registration_custom_fields', 'hmdia_registration_registration_fields_snapshot' ), true ) ) { continue; }
            $value = get_user_meta( $owner, $key, true );
            $walk = static function ( $entry ) use ( &$walk, $id ) {
                if ( ! is_array( $entry ) ) { return $entry; }
                if ( isset( $entry['attachment_id'] ) && absint( $entry['attachment_id'] ) === absint( $id ) ) { $entry['url'] = self::url( $id ); return $entry; }
                foreach ( $entry as $k => $v ) { $entry[ $k ] = $walk( $v ); }
                return $entry;
            };
            update_user_meta( $owner, $key, $walk( $value ) );
        }
    }

    public static function ajax_render_tools() {
        if ( ! current_user_can( 'manage_options' ) || false === check_ajax_referer( 'hmdia_registration_private_document_tools', 'nonce', false ) ) {
            wp_send_json_error( null, 403 );
        }

        ob_start();
        self::render_tools();
        wp_send_json_success( array( 'html' => ob_get_clean() ) );
    }

    public static function render_tools() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Metadata filter is necessary to exclude private documents or find bounded migration batches; WordPress handles query caching and pagination.
        $ids = HMDIA_Registration_Compatibility::get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => 20, 'fields' => 'ids', 'meta_query' => array( 'relation' => 'AND', array( 'key' => '_hmdia_registration_registration_user_id', 'compare' => 'EXISTS' ), array( 'key' => self::META, 'compare' => 'NOT EXISTS' ) ) ) );
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Metadata filter is necessary to exclude private documents or find bounded migration batches; WordPress handles query caching and pagination.
        $pending_ids = HMDIA_Registration_Compatibility::get_posts( array( 'post_type' => 'attachment', 'post_status' => 'private', 'posts_per_page' => 20, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_hmdia_registration_private_cleanup_pending', 'value' => 'a:0:{}', 'compare' => '!=' ) ) ) );
        $ids = array_unique( array_merge( $ids, $pending_ids ) );
        $has_upload_field = false;
        $fields = class_exists( 'HMDIA_Registration_Registration_Fields' ) && class_exists( 'HMDIA_Registration_Settings' )
            ? HMDIA_Registration_Registration_Fields::sanitize_definitions( HMDIA_Registration_Settings::get( 'reg_custom_fields' ) ) : array();
        foreach ( $fields as $field ) {
            if ( 'file' === $field['type'] ) { $has_upload_field = true; break; }
        }
        // Existing encrypted files still need backup guidance even after an
        // upload field is removed or the Pro add-on is deactivated.
        $private_ids = ( ! $ids && ! $has_upload_field ) ? HMDIA_Registration_Compatibility::get_posts( array(
            'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Metadata filter is necessary to exclude private documents or find bounded migration batches; WordPress handles query caching and pagination.
            'meta_query' => array( array( 'key' => self::META, 'compare' => 'EXISTS' ) ),
        ) ) : array();
        if ( ! $has_upload_field && ! $ids && ! $private_ids ) { return; }
        ?>
        <div class="sav-general-block sav-diagnostics-section sav-private-documents-settings">
            <h3 class="sav-option-label-line"><span><?php esc_html_e( 'Private registration documents', 'hmdia-login-registration' ); ?></span><?php HMDIA_Registration_Settings::render_info_help( 'private_registration_documents', __( 'Private registration documents', 'hmdia-login-registration' ), array( __( 'Only document owners and administrators can download encrypted files. Back up your original WordPress security salts to preserve access.', 'hmdia-login-registration' ) ) ); ?></h3>
                <p class="sav-section-help"><?php esc_html_e( 'Keep your original WordPress security salts with your backups. Encrypted files need them to remain readable.', 'hmdia-login-registration' ); ?></p>
            
            
            <?php if ( $ids ) : ?>
                <p class="sav-section-help"><?php esc_html_e( 'Review the older documents below to protect their public local copies.', 'hmdia-login-registration' ); ?></p>
                <ul class="sav-private-document-list">
                    <?php foreach ( $ids as $id ) :
                        $url = wp_nonce_url( add_query_arg( array( 'action' => 'hmdia_private_migrate', 'attachment_id' => $id ), admin_url( 'admin-post.php' ) ), 'hmdia_private_migrate_' . $id );
                        ?>
                        <li class="sav-private-document-row">
                            <span><?php echo esc_html( get_the_title( $id ) . ' (#' . $id . ')' ); ?></span>
                            <a class="button" href="<?php echo esc_url( $url ); ?>"><span class="dashicons dashicons-media-document" aria-hidden="true"></span><?php esc_html_e( 'Review migration', 'hmdia-login-registration' ); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function admin_migrate() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Administrator access is required.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) ); }
        $id = HMDIA_Registration_Security::action_id( 'attachment_id' );
        $hmdia_nonce_result = wp_verify_nonce( HMDIA_Registration_Security::nonce_value(), 'hmdia_private_migrate_' . $id );
        if ( false === $hmdia_nonce_result ) {
            wp_die( esc_html__( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ), '', array( 'response' => 403 ) );
        }
        if ( 'POST' === HMDIA_Registration_Security::request_method() ) {
            $result = self::migrate( $id );
            wp_die( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Local document copies are now encrypted. Purge their old public URLs from any CDN, cache, or offload provider. Previously downloaded copies cannot be revoked.', 'hmdia-login-registration' ) ), esc_html__( 'Document migration', 'hmdia-login-registration' ), array( 'back_link' => true ) );
        }
        $plan = self::migration_plan( $id );
        if ( is_wp_error( $plan ) ) { wp_die( esc_html( $plan->get_error_message() ), '', array( 'back_link' => true ) ); }
        $body = '<p>' . esc_html__( 'Migration will encrypt and verify each file, preserve the attachment and its owner, then remove the listed public local copies. Purge old copies in external caches or offload storage separately.', 'hmdia-login-registration' ) . '</p><ul>';
        foreach ( $plan as $file ) { $body .= '<li>' . esc_html( basename( $file['path'] ) . ' — ' . size_format( $file['size'] ) ) . '</li>'; }
        $body .= '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hmdia_private_migrate"><input type="hidden" name="attachment_id" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'hmdia_private_migrate_' . $id, '_wpnonce', true, false ) . '<button type="submit">' . esc_html__( 'Encrypt and migrate these files', 'hmdia-login-registration' ) . '</button></form>';
        wp_die( wp_kses( $body, HMDIA_Registration_Security::allowed_ui_html() ), esc_html__( 'Review document migration', 'hmdia-login-registration' ), array( 'response' => 200, 'back_link' => true ) );
    }
}
