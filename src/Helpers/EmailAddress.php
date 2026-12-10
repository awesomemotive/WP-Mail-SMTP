<?php

namespace WPMailSMTP\Helpers;

use WPMailSMTP\WP;

/**
 * Internationalized (IDN) email address handling.
 *
 * @since 4.11.0
 *
 * @link https://www.rfc-editor.org/rfc/rfc5890
 */
class EmailAddress {

	/**
	 * The UTS #46 profile PHPMailer's punyencodeAddress() uses, for both directions.
	 *
	 * @since 4.11.0
	 */
	private const IDNA_OPTIONS = IDNA_DEFAULT | IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_NONTRANSITIONAL_TO_UNICODE;

	/**
	 * Convert the domain part of an email address to its Punycode (ASCII) representation.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $email Email address, with a Unicode or ASCII domain.
	 *
	 * @return mixed Email address with an ASCII domain. The unmodified input if it is not
	 *               a string, the domain is already ASCII, or the conversion fails.
	 */
	public static function punyencode_email( $email ) {

		if ( ! is_string( $email ) ) {
			return $email;
		}

		list( $local_part, $domain ) = self::split( $email );

		if ( $domain === '' || ! preg_match( '/[\x80-\xFF]/', $domain ) ) {
			return $email;
		}

		if ( ! self::is_idn_supported() ) {
			return $email;
		}

		$encoded = idn_to_ascii( $domain, self::IDNA_OPTIONS, INTL_IDNA_VARIANT_UTS46 );

		if ( empty( $encoded ) ) {
			return $email;
		}

		return $local_part . '@' . $encoded;
	}

	/**
	 * Convert the Punycode domain part of an email address back to Unicode, for display.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $email Email address, with an ASCII domain.
	 *
	 * @return mixed Email address with a Unicode domain. The unmodified input if it is not
	 *               a string, the domain is not Punycode, or the conversion fails.
	 */
	public static function punydecode_email( $email ) {

		if ( ! is_string( $email ) ) {
			return $email;
		}

		list( $local_part, $domain ) = self::split( $email );

		if ( $domain === '' || stripos( $domain, 'xn--' ) === false ) {
			return $email;
		}

		if ( ! self::is_idn_supported() ) {
			return $email;
		}

		$decoded = idn_to_utf8( $domain, self::IDNA_OPTIONS, INTL_IDNA_VARIANT_UTS46 );

		if ( empty( $decoded ) || idn_to_ascii( $decoded, self::IDNA_OPTIONS, INTL_IDNA_VARIANT_UTS46 ) !== $domain ) {
			return $email;
		}

		return $local_part . '@' . $decoded;
	}

	/**
	 * Get the ASCII (Punycode) form of a valid email address.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $email Email address, with a Unicode or ASCII domain.
	 *
	 * @return string|false Email address with an ASCII domain, or false if it is not valid.
	 */
	public static function get_valid_ascii_email( $email ) {

		$email = self::punyencode_email( $email );

		return WP::is_email( $email ) ? $email : false;
	}

	/**
	 * Whether the intl extension's IDN functions are available.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	private static function is_idn_supported() {

		return extension_loaded( 'intl' ) && function_exists( 'idn_to_ascii' ) && function_exists( 'idn_to_utf8' );
	}

	/**
	 * Split an email address into its local and domain part.
	 *
	 * @since 4.11.0
	 *
	 * @param string $email Email address to split.
	 *
	 * @return string[] The local part and the domain part. Both are empty strings if the
	 *                  address does not contain an `@`.
	 */
	private static function split( $email ) {

		$position = strrpos( $email, '@' );

		if ( $position === false ) {
			return [ '', '' ];
		}

		return [ substr( $email, 0, $position ), substr( $email, $position + 1 ) ];
	}
}
