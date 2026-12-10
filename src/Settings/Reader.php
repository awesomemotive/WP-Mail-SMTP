<?php

namespace WPMailSMTP\Settings;

use stdClass;
use WPMailSMTP\Helpers\Data;
use WPMailSMTP\Options;

/**
 * Settings reader.
 *
 * @since 4.11.0
 */
class Reader {

	/**
	 * Options instance values are read from.
	 *
	 * @since 4.11.0
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Constructor.
	 *
	 * @since 4.11.0
	 *
	 * @param Options|null $options Optional options instance; defaults to the plugin options.
	 */
	public function __construct( $options = null ) {

		$this->options = $options !== null ? $options : Options::init();
	}

	/**
	 * Get the stored value of a registry arg.
	 *
	 * `smtp.pass` is decrypted, and `enum_storage_map` storage values are
	 * translated back to their operator-facing form.
	 *
	 * @since 4.11.0
	 *
	 * @param array $arg Registry arg.
	 *
	 * @return mixed|null Stored value, or null when the storage path is absent.
	 */
	public function get( array $arg ) {

		$path     = ! empty( $arg['storage_path'] ) ? $arg['storage_path'] : $arg['flag'];
		$sentinel = new stdClass();
		$value    = Data::get( $this->options->get_all_raw(), $path, $sentinel );

		if ( $value === $sentinel ) {
			return null;
		}

		// smtp.pass is the only encrypted key; route it through Options::get() so the stored ciphertext is decrypted.
		if ( $path === 'smtp.pass' ) {
			$value = $this->options->get( 'smtp', 'pass' );
		}

		if ( ! empty( $arg['enum_storage_map'] ) && is_array( $arg['enum_storage_map'] ) && is_string( $value ) ) {
			$reverse = array_flip( $arg['enum_storage_map'] );

			if ( array_key_exists( $value, $reverse ) ) {
				return $reverse[ $value ];
			}
		}

		return $value;
	}
}
