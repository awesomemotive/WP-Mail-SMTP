<?php

namespace WPMailSMTP;

use WP_Error;
use WP_Filesystem_Direct;
use WPMailSMTP\Deprecated\Uploads as DeprecatedMethods;

/**
 * WPMailSMTP uploads.
 *
 * @since 2.8.0
 */
class Uploads {

	/**
	 * Backward-compatibility methods relocated from this class.
	 *
	 * @since 4.11.0
	 */
	use DeprecatedMethods;

	/**
	 * Uploads dir name.
	 *
	 * @since 4.1.1
	 */
	const ROOT_FOLDER_NAME = 'wp-mail-smtp';

	/**
	 * Get a WPMailSMTP upload directory path and URL, creating it with its protection files if needed.
	 *
	 * @since 2.8.0
	 * @since 4.11.0 Added the `$subdir`, `$create_dir` and `$is_private` parameters.
	 *
	 * @param string $subdir     Subdirectory relative to the WPMailSMTP upload directory, or empty for the directory itself.
	 * @param bool   $create_dir Whether to create the directory and check that it's writable.
	 * @param bool   $is_private Whether to deny all web access to the subdirectory.
	 *
	 * @return array|WP_Error Directory path (no trailing slash) and URL. When `$create_dir` is false, an error only if the uploads directory is unknown.
	 */
	public static function upload_dir( $subdir = '', $create_dir = true, $is_private = false ) {

		$upload_root = self::get_upload_root( $create_dir );

		if ( is_wp_error( $upload_root ) ) {
			return $upload_root;
		}

		$dir = [
			'path' => untrailingslashit( trailingslashit( $upload_root['path'] ) . $subdir ),
			'url'  => untrailingslashit( trailingslashit( $upload_root['url'] ) . $subdir ),
		];

		if ( ! $create_dir ) {
			return $dir;
		}

		foreach ( array_unique( [ $upload_root['path'], $dir['path'] ] ) as $path ) {
			$is_dir_ready = self::prepare_dir( $path );

			if ( is_wp_error( $is_dir_ready ) ) {
				return $is_dir_ready;
			}

			self::create_index_file( $path );
		}

		self::create_htaccess_file( $upload_root['path'] );

		if ( $is_private ) {
			self::create_deny_all_htaccess_file( $dir['path'] );
		}

		return $dir;
	}

	/**
	 * Get the WPMailSMTP upload directory path and URL from the WordPress uploads directory.
	 *
	 * @since 4.11.0
	 *
	 * @param bool $create_dir Whether the directory is about to be created.
	 *
	 * @return array|WP_Error Directory path and URL.
	 */
	private static function get_upload_root( $create_dir ) {

		// Don't let WP create the dated uploads folder, so any error here comes from an `upload_dir` filter.
		$upload_dir = wp_upload_dir( null, false );

		if ( empty( $upload_dir['basedir'] ) || ( $create_dir && ! empty( $upload_dir['error'] ) ) ) {
			return new WP_Error(
				'wp_upload_dir_error',
				! empty( $upload_dir['error'] ) ? $upload_dir['error'] : __( 'Unable to locate the uploads directory.', 'wp-mail-smtp' )
			);
		}

		$base_dir = realpath( $upload_dir['basedir'] );

		if ( $base_dir === false ) {
			$base_dir = $upload_dir['basedir'];
		}

		return [
			/**
			 * Filters upload dir path.
			 *
			 * @since 2.8.0
			 *
			 * @param string $upload_root Upload dir path.
			 */
			'path' => apply_filters( 'wp_mail_smtp_uploads_upload_dir_root', trailingslashit( $base_dir ) . self::ROOT_FOLDER_NAME ),
			/**
			 * Filters upload dir URL.
			 *
			 * @since 4.11.0
			 *
			 * @param string $upload_root_url Upload dir URL.
			 */
			'url'  => apply_filters( 'wp_mail_smtp_uploads_upload_dir_root_url', trailingslashit( $upload_dir['baseurl'] ) . self::ROOT_FOLDER_NAME ),
		];
	}

	/**
	 * Create a directory if it doesn't exist and check that it's writable.
	 *
	 * @since 4.11.0
	 *
	 * @param string $path Directory path.
	 *
	 * @return true|WP_Error
	 */
	private static function prepare_dir( $path ) {

		if ( ! file_exists( $path ) && ! wp_mkdir_p( $path ) ) {
			return new WP_Error(
				'wp_mail_smtp_upload_dir_unable_create',
				sprintf(
				/* translators: %s: Directory path. */
					__( 'Unable to create directory %s. Is its parent directory writable by the server?', 'wp-mail-smtp' ),
					esc_html( $path )
				)
			);
		}

		if ( ! wp_is_writable( $path ) ) {
			return new WP_Error(
				'wp_mail_smtp_upload_dir_not_writable',
				sprintf(
				/* translators: %s: Directory path. */
					__( 'Unable to write in WPMailSMTP upload directory %s. Is it writable by the server?', 'wp-mail-smtp' ),
					esc_html( $path )
				)
			);
		}

		return true;
	}

	/**
	 * Create the .htaccess file that disables script execution in the WPMailSMTP upload directory.
	 *
	 * @since 4.11.0
	 *
	 * @param string $upload_root WPMailSMTP upload directory path.
	 *
	 * @return bool True when the .htaccess file exists, false on failure.
	 */
	private static function create_htaccess_file( $upload_root ) {

		/**
		 * Filters create upload dir htaccess file.
		 *
		 * @since 2.8.0
		 *
		 * @param bool $is_create Creates upload dir htaccess file.
		 */
		if ( ! apply_filters( 'wp_mail_smtp_uploads_create_upload_dir_htaccess_file', true ) ) {
			return false;
		}

		$htaccess_file = wp_normalize_path( trailingslashit( $upload_root ) . '.htaccess' );
		$cache_key     = 'wp_mail_smtp_upload_dir_htaccess_file';

		if ( is_file( $htaccess_file ) ) {
			$cached_stat = get_transient( $cache_key );
			$stat        = array_intersect_key(
				stat( $htaccess_file ),
				[
					'size'  => 0,
					'mtime' => 0,
					'ctime' => 0,
				]
			);

			if ( $cached_stat === $stat ) {
				return true;
			}

			wp_delete_file( $htaccess_file );
		}

		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		/**
		 * Filters upload dir htaccess file content.
		 *
		 * @since 2.8.0
		 *
		 * @param bool $content Upload dir htaccess file content.
		 */
		$contents = apply_filters(
			'wp_mail_smtp_uploads_create_upload_dir_htaccess_file_content',
			'# Disable PHP and Python scripts parsing.
<Files *>
  SetHandler none
  SetHandler default-handler
  RemoveHandler .cgi .php .php3 .php4 .php5 .phtml .pl .py .pyc .pyo
  RemoveType .cgi .php .php3 .php4 .php5 .phtml .pl .py .pyc .pyo
</Files>
<IfModule mod_php5.c>
  php_flag engine off
</IfModule>
<IfModule mod_php7.c>
  php_flag engine off
</IfModule>
<IfModule mod_php8.c>
  php_flag engine off
</IfModule>
<IfModule headers_module>
  Header set X-Robots-Tag "noindex"
</IfModule>'
		);

		$created = insert_with_markers( $htaccess_file, 'WPMailSMTP', $contents );

		if ( $created ) {
			clearstatcache( true, $htaccess_file );
			$stat = array_intersect_key(
				stat( $htaccess_file ),
				[
					'size'  => 0,
					'mtime' => 0,
					'ctime' => 0,
				]
			);

			set_transient( $cache_key, $stat );
		}

		return $created;
	}

	/**
	 * Create an .htaccess file that denies all web access in the specified directory, if it doesn't exist.
	 *
	 * @since 4.11.0
	 *
	 * @param string $path Path to the directory.
	 *
	 * @return int|false Number of bytes that were written to the file, or false on failure.
	 */
	private static function create_deny_all_htaccess_file( $path ) {

		if ( ! is_dir( $path ) || is_link( $path ) ) {
			return false;
		}

		$htaccess_file = wp_normalize_path( trailingslashit( $path ) . '.htaccess' );

		if ( file_exists( $htaccess_file ) ) {
			return false;
		}

		$contents = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n";

		return file_put_contents( $htaccess_file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Create an empty index.html file in the specified directory if it doesn't exist.
	 *
	 * @since 4.11.0
	 *
	 * @param string $path Path to the directory.
	 *
	 * @return int|false Number of bytes that were written to the file, or false on failure.
	 */
	private static function create_index_file( $path ) {

		if ( ! is_dir( $path ) || is_link( $path ) ) {
			return false;
		}

		$index_file = wp_normalize_path( trailingslashit( $path ) . 'index.html' );

		// Do nothing if index.html exists in the directory.
		if ( file_exists( $index_file ) ) {
			return false;
		}

		// Create empty index.html.
		return file_put_contents( $index_file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Delete the WPMailSMTP uploads directory.
	 *
	 * @since 4.1.1
	 *
	 * @return void
	 */
	public static function delete_upload_dir() {

		$upload_dir = self::upload_dir( '', false );

		if ( is_wp_error( $upload_dir ) || ! is_dir( $upload_dir['path'] ) ) {
			return;
		}

		$upload_root = $upload_dir['path'];

		// Get WP Filesystembase files.
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		// Initialize WP_Filesystem_Direct.
		$wp_filesystem = new WP_Filesystem_Direct( false );

		// Delete the directory.
		$wp_filesystem->delete( $upload_root, true );
	}
}
