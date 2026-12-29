<?php
/**
 * Signed copies and other files. They hold signatures and amounts, so they
 * are not in the Media Library: they go in uploads/promissory-private/,
 * which is closed to the web (.htaccess for Apache; on nginx the long
 * random file names keep them from being guessed), and they are only ever
 * sent by an admin-only download link.
 *
 * @package Promissory
 */

defined( 'ABSPATH' ) || exit;

/** Allowed types: extension => MIME. */
function prom_file_types() {
	return array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
	);
}

/**
 * The private folder (made, and closed to the web, when missing).
 *
 * @return string Absolute path with a trailing slash.
 */
function prom_private_dir() {
	$up  = wp_upload_dir( null, false );
	$dir = trailingslashit( $up['basedir'] ) . 'promissory-private/';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '.htaccess' ) ) {
		file_put_contents( $dir . '.htaccess', "# Promissory: files are sent only through WordPress.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	if ( ! file_exists( $dir . 'index.php' ) ) {
		file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
	return $dir;
}

/**
 * Store a file for a note.
 *
 * @param int    $note_id  Note.
 * @param string $tmp      Path of the file (an upload's tmp_name).
 * @param string $name     Original name.
 * @param string $kind     signed|other.
 * @param bool   $uploaded True for a PHP upload (moved), false to copy (tests, imports).
 * @return int|string File ID, or an error message.
 */
function prom_store_file( $note_id, $tmp, $name, $kind = 'signed', $uploaded = true ) {
	global $wpdb;
	$name  = trim( sanitize_text_field( $name ) ); // Shown and used as the download name; the file on disk gets a random name.
	$check = wp_check_filetype_and_ext( $tmp, sanitize_file_name( $name ), prom_file_types() );
	$ext   = $check['ext'];
	if ( ! $ext || ! isset( prom_file_types()[ strtolower( $ext ) ] ) ) {
		return __( 'Only PDF, JPG and PNG files can be added.', 'promissory' );
	}
	$size = (int) filesize( $tmp );
	if ( $size <= 0 || $size > 25 * MB_IN_BYTES ) {
		return __( 'The file is empty or larger than 25 MB.', 'promissory' );
	}
	$key    = (int) $note_id . '-' . wp_generate_password( 32, false, false ) . '.' . strtolower( $ext );
	$dest   = prom_private_dir() . $key;
	$ok     = $uploaded ? move_uploaded_file( $tmp, $dest ) : copy( $tmp, $dest );
	if ( ! $ok ) {
		return __( 'The file could not be saved.', 'promissory' );
	}
	$wpdb->insert(
		prom_table( 'files' ),
		array(
			'note_id'    => (int) $note_id,
			'kind'       => 'other' === $kind ? 'other' : 'signed',
			'name'       => mb_substr( $name, 0, 200 ),
			'file_key'   => $key,
			'mime'       => prom_file_types()[ strtolower( $ext ) ],
			'size'       => $size,
			'created_by' => get_current_user_id() ? get_current_user_id() : null,
			'created_at' => current_time( 'mysql', true ),
		)
	);
	return (int) $wpdb->insert_id;
}

/**
 * @param int $note_id Note.
 * @return array[]
 */
function prom_files( $note_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'files' ) . ' WHERE note_id = %d ORDER BY created_at DESC, id DESC', $note_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * @param int $id File.
 * @return array|null
 */
function prom_file( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . prom_table( 'files' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Remove a file (row and disk).
 *
 * @param int $id File.
 * @return bool
 */
function prom_delete_file( $id ) {
	global $wpdb;
	$f = prom_file( $id );
	if ( ! $f ) {
		return false;
	}
	$path = prom_private_dir() . basename( $f['file_key'] );
	if ( is_file( $path ) ) {
		wp_delete_file( $path );
	}
	return (bool) $wpdb->delete( prom_table( 'files' ), array( 'id' => (int) $id ) );
}

/**
 * Admin-only link to open a file.
 *
 * @param array $f File row.
 * @return string
 */
function prom_file_url( $f ) {
	return wp_nonce_url( admin_url( 'admin-post.php?action=prom_file&id=' . (int) $f['id'] ), 'prom_file_' . (int) $f['id'] );
}

/** Send a file (admins only). */
function prom_file_download() {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'promissory' ), 403 );
	}
	check_admin_referer( 'prom_file_' . $id );
	$f    = prom_file( $id );
	$path = $f ? prom_private_dir() . basename( $f['file_key'] ) : '';
	if ( ! $f || ! is_file( $path ) ) {
		wp_die( esc_html__( 'File not found.', 'promissory' ), 404 );
	}
	nocache_headers();
	header( 'Content-Type: ' . $f['mime'] );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'Content-Disposition: ' . ( 'application/pdf' === $f['mime'] || 0 === strpos( $f['mime'], 'image/' ) ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $f['name'] ) . '"' );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	exit;
}
add_action( 'admin_post_prom_file', 'prom_file_download' );
