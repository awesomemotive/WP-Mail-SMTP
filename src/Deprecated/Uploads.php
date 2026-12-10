<?php

namespace WPMailSMTP\Deprecated;

/**
 * Deprecated WPMailSMTP\Uploads methods, kept for backward compatibility.
 *
 * @since 4.11.0
 */
trait Uploads {

	/**
	 * Create .htaccess file in the WPMailSMTP upload directory.
	 *
	 * @since      2.8.0
	 * @deprecated 4.11.0
	 *
	 * @return bool True when the .htaccess file exists, false on failure.
	 */
	public static function create_upload_dir_htaccess_file() {

		_deprecated_function( __CLASS__ . '::' . __FUNCTION__, '4.11.0', '\WPMailSMTP\Uploads::upload_dir' );

		return false;
	}

	/**
	 * Create an .htaccess file that denies all web access in the specified directory, if it doesn't exist.
	 *
	 * @since      4.10.1
	 * @deprecated 4.11.0
	 *
	 * @param string $path Path to the directory.
	 *
	 * @return int|false Number of bytes that were written to the file, or false on failure.
	 */
	public static function create_deny_htaccess_file( $path ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		_deprecated_function( __CLASS__ . '::' . __FUNCTION__, '4.11.0', '\WPMailSMTP\Uploads::upload_dir' );

		return false;
	}

	/**
	 * Create index.html file in the specified directory if it doesn't exist.
	 *
	 * @since      2.8.0
	 * @deprecated 4.11.0
	 *
	 * @param string $path Path to the directory.
	 *
	 * @return int|false Number of bytes that were written to the file, or false on failure.
	 */
	public static function create_index_html_file( $path ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		_deprecated_function( __CLASS__ . '::' . __FUNCTION__, '4.11.0', '\WPMailSMTP\Uploads::upload_dir' );

		return false;
	}
}
