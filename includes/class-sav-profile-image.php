<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Account-owned profile images. Only a processed, bounded PNG is published. */
final class HMDIA_Registration_Profile_Image {
    const META          = '_hmdia_registration_profile_image';
    const OWNER_META    = '_hmdia_registration_profile_image_owner';
    const BLOG_META     = '_hmdia_registration_profile_image_blog';
    const CREATED_META  = '_hmdia_registration_profile_image_created';
    const CLEANUP_HOOK  = 'hmdia_registration_profile_image_cleanup';
    const MAX_BYTES     = 2097152;
    const MAX_DIMENSION = 4096;
    const MAX_PIXELS    = 16000000;

    private static $booted = false;
    private static $deleting = array();

    public static function bootstrap() {
        if ( self::$booted ) { return; }
        self::$booted = true;
        add_action( 'wp_ajax_hmdia_registration_account_avatar_update', array( __CLASS__, 'upload' ) );
        add_action( 'wp_ajax_hmdia_registration_account_avatar_remove', array( __CLASS__, 'remove' ) );
        add_action( self::CLEANUP_HOOK, array( __CLASS__, 'cleanup_orphans' ) );
        add_action( 'delete_user', array( __CLASS__, 'erase_user' ) );
        add_action( 'remove_user_from_blog', array( __CLASS__, 'remove_from_blog' ), 10, 2 );
        add_action( 'wpmu_delete_user', array( __CLASS__, 'erase_network_user' ) );
        add_action( 'delete_attachment', array( __CLASS__, 'attachment_deleted' ) );
        add_action( 'deleted_post', array( __CLASS__, 'post_deleted' ) );
    }

    public static function deactivate( $network_wide = false ) {
        if ( $network_wide && is_multisite() ) {
            foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) {
                switch_to_blog( absint( $blog_id ) );
                try { wp_clear_scheduled_hook( self::CLEANUP_HOOK ); }
                finally { restore_current_blog(); }
            }
            return;
        }
        wp_clear_scheduled_hook( self::CLEANUP_HOOK );
    }

    public static function meta_key() {
        return 'hmdia_registration_profile_image_' . get_current_blog_id();
    }

    private static function error( $message ) {
        return new WP_Error( 'hmdia_profile_image', $message );
    }

    private static function lock_name( $user_id ) {
        return 'hmdia_profile_image_' . get_current_blog_id() . '_' . absint( $user_id );
    }

    private static function current_image_id( $user_id, $fresh = false ) {
        if ( $fresh ) { wp_cache_delete( absint( $user_id ), 'user_meta' ); }
        return absint( get_user_meta( absint( $user_id ), self::meta_key(), true ) );
    }

    private static function directory( $create = false ) {
        $uploads = wp_get_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return self::error( __( 'Profile image storage is unavailable.', 'hmdia-login-registration' ) );
        }
        $directory = trailingslashit( $uploads['basedir'] ) . 'hmdia-profile-images';
        if ( is_link( $directory ) || ( $create && ! wp_mkdir_p( $directory ) ) ) {
            return self::error( __( 'Profile image storage is unavailable.', 'hmdia-login-registration' ) );
        }
        return $directory;
    }

    /** Ownership includes the current site, author and an exact managed path. */
    private static function owned( $attachment_id, $user_id = 0 ) {
        $post = get_post( absint( $attachment_id ) );
        if ( ! $post || 'attachment' !== $post->post_type || '1' !== (string) get_post_meta( $post->ID, self::META, true ) ) { return false; }
        $owner = absint( get_post_meta( $post->ID, self::OWNER_META, true ) );
        if ( ! $owner || ( $user_id && $owner !== absint( $user_id ) ) || (int) $post->post_author !== $owner || absint( get_post_meta( $post->ID, self::BLOG_META, true ) ) !== get_current_blog_id() || 'image/png' !== $post->post_mime_type ) { return false; }
        $relative = get_post_meta( $post->ID, '_wp_attached_file', true );
        if ( ! is_string( $relative ) || ! preg_match( '#\Ahmdia-profile-images/hmdia-avatar-[a-f0-9]{32}\.png\z#', $relative ) ) { return false; }
        $directory = self::directory();
        $path = get_attached_file( $post->ID, true );
        if ( is_wp_error( $directory ) || ! is_string( $path ) || wp_normalize_path( $path ) !== wp_normalize_path( $directory . '/' . basename( $relative ) ) || is_link( $path ) ) { return false; }
        return $post;
    }

    public static function has_custom( $user_id ) {
        $id = self::current_image_id( $user_id );
        return $id && self::owned( $id, $user_id ) && (bool) wp_get_attachment_url( $id );
    }

    public static function url( $user_id, $size = 96 ) {
        $id = self::current_image_id( $user_id );
        if ( $id && self::owned( $id, $user_id ) ) {
            $url = wp_get_attachment_url( $id );
            if ( $url ) { return esc_url_raw( $url ); }
        }
        if ( ! get_option( 'show_avatars' ) ) { return ''; }
        return get_avatar_url( absint( $user_id ), array( 'size' => min( 512, max( 16, absint( $size ) ) ) ) );
    }

    private static function check_request() {
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'hmdia-login-registration' ) ), 401 );
        }
        if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || ! wp_verify_nonce( HMDIA_Registration_Security::nonce_value( 'nonce', true ), 'sav_account' ) ) {
            wp_send_json_error( array( 'message' => __( 'Security verification expired. Refresh the page and try again.', 'hmdia-login-registration' ) ), 403 );
        }
        HMDIA_Registration_Security::require_post_shape( array( 'action', 'nonce' ) );
        // No target ID, attachment ID or profile fields can be supplied here.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The account nonce was verified immediately above.
        if ( ! is_array( $_POST ) || array_diff( array_keys( $_POST ), array( 'action', 'nonce' ) ) ) {
            wp_send_json_error( array( 'message' => __( 'The profile image request is invalid.', 'hmdia-login-registration' ) ), 400 );
        }
        $user = wp_get_current_user();
        $provider = HMDIA_Registration_Features::pro_class( 'strong-auth' );
        if ( is_callable( array( $provider, 'user_must_enroll' ) ) && call_user_func( array( $provider, 'user_must_enroll' ), $user ) ) {
            wp_send_json_error( array( 'message' => __( 'Set up two-factor authentication before changing your profile image.', 'hmdia-login-registration' ) ), 403 );
        }
        $allowed = HMDIA_Registration_Request_Limiter::allow( 'profile-image', get_current_blog_id() . ':' . $user->ID, 30, HOUR_IN_SECONDS );
        if ( is_wp_error( $allowed ) ) {
            wp_send_json_error( array( 'message' => $allowed->get_error_message() ), 429 );
        }
        return $user->ID;
    }

    private static function validated_upload() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after check_request(); descriptors and file bytes are validated before image processing.
        $files = isset( $_FILES ) ? $_FILES : array();
        if ( ! is_array( $files ) || array_keys( $files ) !== array( 'profile_image' ) || ! is_array( $files['profile_image'] ) ) {
            return self::error( __( 'Choose one JPG, PNG or WebP profile image.', 'hmdia-login-registration' ) );
        }
        $file = $files['profile_image'];
        $required = array( 'name', 'type', 'tmp_name', 'error', 'size' );
        if ( array_diff( $required, array_keys( $file ) ) || array_diff( array_keys( $file ), array_merge( $required, array( 'full_path' ) ) ) ) {
            return self::error( __( 'The profile image upload is invalid.', 'hmdia-login-registration' ) );
        }
        foreach ( $file as $value ) {
            if ( ! is_scalar( $value ) ) { return self::error( __( 'Choose one profile image.', 'hmdia-login-registration' ) ); }
        }
        if ( ! is_string( $file['name'] ) || ! is_string( $file['type'] ) || ! is_string( $file['tmp_name'] ) || ( isset( $file['full_path'] ) && ! is_string( $file['full_path'] ) ) || ! preg_match( '/\A[0-9]+\z/', (string) $file['error'] ) || ! preg_match( '/\A[0-9]+\z/', (string) $file['size'] ) || false !== strpos( $file['tmp_name'] . $file['name'], "\0" ) ) {
            return self::error( __( 'The profile image upload is invalid.', 'hmdia-login-registration' ) );
        }
        if ( UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) || ! is_file( $file['tmp_name'] ) || is_link( $file['tmp_name'] ) ) {
            return self::error( __( 'The profile image could not be uploaded. Choose an image of 2 MB or smaller.', 'hmdia-login-registration' ) );
        }
        $bytes = filesize( $file['tmp_name'] );
        if ( ! $bytes || $bytes > self::MAX_BYTES || $bytes !== (int) $file['size'] ) {
            return self::error( __( 'Choose a profile image of 2 MB or smaller.', 'hmdia-login-registration' ) );
        }
        $allowed = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
        $extension = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
        $mime = wp_get_image_mime( $file['tmp_name'] );
        $dimensions = wp_getimagesize( $file['tmp_name'] );
        if ( ! isset( $allowed[ $extension ] ) || $allowed[ $extension ] !== $mime || ! is_array( $dimensions ) || empty( $dimensions[0] ) || empty( $dimensions[1] ) || $dimensions[0] > self::MAX_DIMENSION || $dimensions[1] > self::MAX_DIMENSION || $dimensions[0] * $dimensions[1] > self::MAX_PIXELS ) {
            return self::error( __( 'Choose a valid JPG, PNG or WebP image no larger than 4096 pixels on either side and 16 megapixels.', 'hmdia-login-registration' ) );
        }
        return array( 'path' => $file['tmp_name'], 'mime' => $mime );
    }

    private static function editor( $path, $mime ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
        require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
        if ( WP_Image_Editor_GD::test( array( 'mime_type' => $mime ) ) && WP_Image_Editor_GD::supports_mime_type( $mime ) && WP_Image_Editor_GD::supports_mime_type( 'image/png' ) ) {
            $editor = new WP_Image_Editor_GD( $path );
            $loaded = $editor->load();
            if ( ! is_wp_error( $loaded ) ) { return $editor; }
        }
        $editor = hmdia_registration_profile_image_imagick_editor( $path, $mime );
        if ( ! is_wp_error( $editor ) ) {
            $loaded = $editor->load();
            if ( ! is_wp_error( $loaded ) ) { return $editor; }
        }
        return self::error( __( 'The server cannot safely process this profile image. Please contact the site administrator.', 'hmdia-login-registration' ) );
    }

    private static function store( $user_id, $file ) {
        if ( ! get_user_by( 'id', $user_id ) ) { return self::error( __( 'This account is no longer available.', 'hmdia-login-registration' ) ); }
        $editor = self::editor( $file['path'], $file['mime'] );
        if ( is_wp_error( $editor ) ) { return $editor; }
        $rotated = $editor->maybe_exif_rotate();
        if ( is_wp_error( $rotated ) ) { return self::error( __( 'This profile image could not be processed.', 'hmdia-login-registration' ) ); }
        if ( $editor instanceof HMDIA_Registration_Profile_Image_Imagick ) {
            $stripped = $editor->strip_profile_metadata();
            if ( is_wp_error( $stripped ) ) { return $stripped; }
        }
        $size = $editor->get_size();
        $edge = min( (int) $size['width'], (int) $size['height'] );
        $output_edge = min( 512, $edge );
        $cropped = $editor->crop( (int) floor( ( $size['width'] - $edge ) / 2 ), (int) floor( ( $size['height'] - $edge ) / 2 ), $edge, $edge, $output_edge, $output_edge );
        if ( is_wp_error( $cropped ) ) { return self::error( __( 'This profile image could not be processed.', 'hmdia-login-registration' ) ); }
        $directory = self::directory( true );
        if ( is_wp_error( $directory ) ) { return $directory; }
        try { $name = 'hmdia-avatar-' . bin2hex( random_bytes( 16 ) ) . '.png'; }
        catch ( Throwable $error ) { return self::error( __( 'Profile image storage is unavailable. Please try again.', 'hmdia-login-registration' ) ); }
        $path = $directory . '/' . $name;
        if ( file_exists( $path ) ) { return self::error( __( 'Please try the profile image upload again.', 'hmdia-login-registration' ) ); }
        if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK ); }
        // Reserve ownership before writing: interrupted requests still leave a
        // marked orphan for cleanup, never an untracked file in public uploads.
        $attachment_id = wp_insert_attachment( array(
            'post_mime_type' => 'image/png', 'post_title' => __( 'Profile image', 'hmdia-login-registration' ),
            'post_author' => $user_id, 'post_status' => 'private',
            'meta_input' => array( self::META => '1', self::OWNER_META => $user_id, self::BLOG_META => get_current_blog_id(), self::CREATED_META => time() ),
        ), $path, 0, true );
        if ( is_wp_error( $attachment_id ) ) { return self::error( __( 'The profile image could not be saved.', 'hmdia-login-registration' ) ); }
        if ( ! self::owned( $attachment_id, $user_id ) ) {
            if ( (int) get_post_field( 'post_author', $attachment_id ) === (int) $user_id && get_attached_file( $attachment_id, true ) === $path ) { wp_delete_attachment( $attachment_id, true ); }
            return self::error( __( 'The profile image could not be saved.', 'hmdia-login-registration' ) );
        }
        // This surface always stores PNG; unrelated output-format preferences
        // must not create an untracked file under another extension.
        $keep_png = static function ( $formats, $filename ) use ( $path ) { return wp_normalize_path( (string) $filename ) === wp_normalize_path( $path ) ? array() : $formats; };
        add_filter( 'image_editor_output_format', $keep_png, PHP_INT_MAX, 2 );
        try { $saved = $editor->save( $path, 'image/png' ); }
        finally { remove_filter( 'image_editor_output_format', $keep_png, PHP_INT_MAX ); }
        $dimensions = is_file( $path ) ? wp_getimagesize( $path ) : false;
        if ( is_wp_error( $saved ) || empty( $saved['path'] ) || wp_normalize_path( $saved['path'] ) !== wp_normalize_path( $path ) || ! is_array( $dimensions ) || $dimensions[0] !== $output_edge || $dimensions[1] !== $output_edge || 'image/png' !== wp_get_image_mime( $path ) || filesize( $path ) > self::MAX_BYTES || is_link( $path ) ) {
            self::delete_owned( $attachment_id, $user_id );
            return self::error( __( 'The processed profile image could not be saved.', 'hmdia-login-registration' ) );
        }
        wp_update_attachment_metadata( $attachment_id, array( 'width' => $output_edge, 'height' => $output_edge, 'file' => 'hmdia-profile-images/' . $name, 'sizes' => array(), 'image_meta' => array() ) );
        $previous = self::current_image_id( $user_id, true );
        $updated = update_user_meta( $user_id, self::meta_key(), $attachment_id );
        if ( false === $updated || self::current_image_id( $user_id, true ) !== (int) $attachment_id ) {
            self::delete_owned( $attachment_id, $user_id );
            return self::error( __( 'The profile image could not be saved. Your previous image was kept.', 'hmdia-login-registration' ) );
        }
        if ( $previous && $previous !== (int) $attachment_id ) { self::delete_owned( $previous, $user_id ); }
        return true;
    }

    public static function upload() {
        $user_id = self::check_request();
        $file = self::validated_upload();
        if ( is_wp_error( $file ) ) { wp_send_json_error( array( 'message' => $file->get_error_message() ), 400 ); }
        $result = HMDIA_Registration_Security::with_lock( self::lock_name( $user_id ), static function () use ( $user_id, $file ) { return self::store( $user_id, $file ); } );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
        wp_send_json_success( array( 'message' => __( 'Profile image updated.', 'hmdia-login-registration' ), 'avatar_url' => self::url( $user_id ), 'has_custom_avatar' => self::has_custom( $user_id ) ) );
    }

    public static function remove() {
        $user_id = self::check_request();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_request() has already verified the nonce and current account.
        if ( ! empty( $_FILES ) ) { wp_send_json_error( array( 'message' => __( 'The profile image request is invalid.', 'hmdia-login-registration' ) ), 400 ); }
        $result = self::erase_user( $user_id );
        if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 ); }
        wp_send_json_success( array( 'message' => __( 'Profile image removed.', 'hmdia-login-registration' ), 'avatar_url' => self::url( $user_id ), 'has_custom_avatar' => self::has_custom( $user_id ) ) );
    }

    private static function delete_owned( $attachment_id, $user_id = 0 ) {
        $post = self::owned( $attachment_id, $user_id );
        if ( ! $post ) { return false; }
        $path = get_attached_file( $post->ID, true );
        $effective_path = get_attached_file( $post->ID );
        $meta = wp_get_attachment_metadata( $post->ID );
        $backups = get_post_meta( $post->ID, '_wp_attachment_backup_sizes', true );
        // This feature never generates thumbnails, originals or backup files.
        // Decline altered media instead of allowing native deletion to traverse
        // filtered paths or metadata-derived sibling filenames.
        if ( ! is_string( $effective_path ) || wp_normalize_path( $effective_path ) !== wp_normalize_path( $path ) || ! empty( $backups ) || ( is_array( $meta ) && ( ! empty( $meta['sizes'] ) || ! empty( $meta['thumb'] ) || ! empty( $meta['original_image'] ) ) ) ) { return false; }
        $snapshot = get_post_meta( $post->ID );
        $was_active = self::current_image_id( (int) $post->post_author, true ) === (int) $post->ID;
        $pin_file = static function ( $file, $id ) use ( $path, $post ) { return (int) $id === (int) $post->ID ? $path : $file; };
        $pin_meta = static function ( $data, $id ) use ( $meta, $post ) { return (int) $id === (int) $post->ID ? $meta : $data; };
        $pin_backups = static function ( $value, $id, $key ) use ( $post ) { return (int) $id === (int) $post->ID && '_wp_attachment_backup_sizes' === $key ? array( array() ) : $value; };
        add_filter( 'get_attached_file', $pin_file, PHP_INT_MAX, 2 );
        add_filter( 'wp_get_attachment_metadata', $pin_meta, PHP_INT_MAX, 2 );
        add_filter( 'get_post_metadata', $pin_backups, PHP_INT_MAX, 3 );
        try { $deleted = wp_delete_attachment( $post->ID, true ); }
        finally {
            remove_filter( 'get_attached_file', $pin_file, PHP_INT_MAX );
            remove_filter( 'wp_get_attachment_metadata', $pin_meta, PHP_INT_MAX );
            remove_filter( 'get_post_metadata', $pin_backups, PHP_INT_MAX );
        }
        clean_post_cache( $post->ID );
        $remaining = get_post( $post->ID );
        if ( is_wp_error( $deleted ) || ! $deleted || $remaining ) {
            // Native deletion removes metadata before its final SQL delete.
            // Restore missing metadata if that delete failed, keeping the old
            // image usable without overwriting another hook's changed values.
            if ( $remaining && 'attachment' === $remaining->post_type && (int) $remaining->post_author === (int) $post->post_author && $remaining->post_mime_type === $post->post_mime_type && $remaining->guid === $post->guid ) {
                foreach ( $snapshot as $key => $values ) {
                    if ( metadata_exists( 'post', $post->ID, $key ) || ! is_array( $values ) ) { continue; }
                    foreach ( $values as $value ) { add_post_meta( $post->ID, $key, wp_slash( maybe_unserialize( $value ) ) ); }
                }
            }
            unset( self::$deleting[ get_current_blog_id() . ':' . $post->ID ] );
            return false;
        }
        clearstatcache( true, $path );
        if ( file_exists( $path ) ) {
            // Core's attachment deletion does not propagate an unlink failure.
            // Keep a marked, private record so retry/retention cleanup can still
            // find this file, and restore the active pointer when appropriate.
            $restored = wp_insert_attachment( array(
                'import_id' => $post->ID, 'post_mime_type' => 'image/png',
                'post_title' => $post->post_title, 'post_author' => (int) $post->post_author,
                'post_status' => 'private',
                'meta_input' => array( self::META => '1', self::OWNER_META => (int) $post->post_author, self::BLOG_META => get_current_blog_id(), self::CREATED_META => time() ),
            ), $path, 0, true );
            if ( ! is_wp_error( $restored ) ) {
                foreach ( $snapshot as $key => $values ) {
                    if ( metadata_exists( 'post', $restored, $key ) || ! is_array( $values ) ) { continue; }
                    foreach ( $values as $value ) { add_post_meta( $restored, $key, wp_slash( maybe_unserialize( $value ) ) ); }
                }
                if ( $was_active && ! self::current_image_id( (int) $post->post_author, true ) ) { update_user_meta( (int) $post->post_author, self::meta_key(), $restored ); }
            }
            return false;
        }
        delete_user_meta( (int) $post->post_author, self::meta_key(), (string) $post->ID );
        return true;
    }

    public static function attachment_deleted( $attachment_id ) {
        $post = self::owned( $attachment_id );
        if ( $post ) { self::$deleting[ get_current_blog_id() . ':' . $post->ID ] = (int) $post->post_author; }
    }

    public static function post_deleted( $post_id ) {
        $key = get_current_blog_id() . ':' . absint( $post_id );
        if ( ! isset( self::$deleting[ $key ] ) ) { return; }
        $owner = self::$deleting[ $key ];
        unset( self::$deleting[ $key ] );
        clean_post_cache( $post_id );
        if ( ! get_post( $post_id ) ) { delete_user_meta( $owner, self::meta_key(), (string) $post_id ); }
    }

    private static function owned_ids( $user_id = 0, $orphans = false ) {
        $query = array( 'post_type' => 'attachment', 'post_status' => array_values( get_post_stati() ), 'fields' => 'ids', 'posts_per_page' => -1,
            'meta_query' => array( array( 'key' => self::META, 'value' => '1' ), array( 'key' => self::BLOG_META, 'value' => get_current_blog_id() ) ) );
        if ( $user_id ) { $query['meta_query'][] = array( 'key' => self::OWNER_META, 'value' => absint( $user_id ) ); }
        if ( $orphans ) { $query['meta_query'][] = array( 'key' => self::CREATED_META, 'value' => time() - DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ); }
        return get_posts( $query );
    }

    /** Current-site privacy erasure and user deletion share replacement's lock. */
    public static function erase_user( $user_id ) {
        $user_id = absint( $user_id );
        if ( ! $user_id ) { return false; }
        return HMDIA_Registration_Security::with_lock( self::lock_name( $user_id ), static function () use ( $user_id ) {
            $removed = false;
            $failed = false;
            foreach ( self::owned_ids( $user_id ) as $id ) {
                if ( ! self::owned( $id, $user_id ) ) { continue; }
                if ( self::delete_owned( $id, $user_id ) ) { $removed = true; }
                else { $failed = true; }
            }
            if ( $failed ) { return self::error( __( 'The profile image could not be removed. Please contact the site administrator.', 'hmdia-login-registration' ) ); }
            // A stale/invalid pointer may be cleared, but never proves media ownership.
            if ( metadata_exists( 'user', $user_id, self::meta_key() ) ) { $removed = delete_user_meta( $user_id, self::meta_key() ) || $removed; }
            return $removed;
        } );
    }

    public static function remove_from_blog( $user_id, $blog_id ) {
        $switch = is_multisite() && get_current_blog_id() !== absint( $blog_id );
        if ( $switch ) { switch_to_blog( absint( $blog_id ) ); }
        try { self::erase_user( $user_id ); }
        finally { if ( $switch ) { restore_current_blog(); } }
    }

    public static function erase_network_user( $user_id ) {
        if ( ! is_multisite() ) { return self::erase_user( $user_id ); }
        foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $blog_id ) { self::remove_from_blog( $user_id, $blog_id ); }
    }

    /** Runs only during explicit site cleanup; requires WordPress core alone. */
    public static function cleanup_owned() {
        $removed = 0;
        foreach ( self::owned_ids() as $id ) { if ( self::delete_owned( $id ) ) { ++$removed; } }
        // This exact, site-scoped key belongs only to this feature. An invalid
        // pointer is removable data, never authority to remove other media.
        delete_metadata( 'user', 0, self::meta_key(), '', true );
        return $removed;
    }

    public static function cleanup_orphans() {
        foreach ( self::owned_ids( 0, true ) as $id ) {
            $owner = absint( get_post_meta( $id, self::OWNER_META, true ) );
            if ( ! $owner ) { continue; }
            HMDIA_Registration_Security::with_lock( self::lock_name( $owner ), static function () use ( $id, $owner ) {
                if ( self::current_image_id( $owner, true ) !== absint( $id ) ) { self::delete_owned( $id, $owner ); }
            } );
        }
    }
}

/** Lazy WordPress Imagick adapter with stricter profile-image metadata removal. */
function hmdia_registration_profile_image_imagick_editor( $path, $mime ) {
    require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';
    if ( ! WP_Image_Editor_Imagick::test( array( 'mime_type' => $mime ) ) || ! WP_Image_Editor_Imagick::supports_mime_type( $mime ) || ! WP_Image_Editor_Imagick::supports_mime_type( 'image/png' ) ) {
        return new WP_Error( 'hmdia_profile_editor', __( 'Safe image processing is unavailable.', 'hmdia-login-registration' ) );
    }
    if ( ! class_exists( 'HMDIA_Registration_Profile_Image_Imagick', false ) ) {
        class HMDIA_Registration_Profile_Image_Imagick extends WP_Image_Editor_Imagick {
            public function strip_profile_metadata() {
                try {
                    $this->image->setIteratorIndex( 0 );
                    $frame = $this->image->getImage();
                    $this->image->clear();
                    $this->image = $frame;
                    if ( ! $this->image->stripImage() || ! $this->image->setImagePage( 0, 0, 0, 0 ) ) {
                        return new WP_Error( 'hmdia_profile_editor', __( 'Image metadata could not be removed safely.', 'hmdia-login-registration' ) );
                    }
                    return true;
                } catch ( Throwable $error ) {
                    return new WP_Error( 'hmdia_profile_editor', __( 'Image metadata could not be removed safely.', 'hmdia-login-registration' ) );
                }
            }
        }
    }
    return new HMDIA_Registration_Profile_Image_Imagick( $path );
}
