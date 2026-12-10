<?php

namespace WPMailSMTP\WPCLI\Options;

use WP_CLI;
use WPMailSMTP\Settings\Writer as SettingsWriter;

/**
 * WP-CLI settings writer.
 *
 * @since 4.9.0
 */
class Writer extends SettingsWriter {

	/**
	 * Resolve every registry arg against the assoc args passed on the CLI.
	 *
	 * Precedence per arg: literal flag value > --<flag>-file=<path> > env var.
	 * Returns a map of flag => value for flags that resolved to something.
	 *
	 * @since 4.9.0
	 *
	 * @param array $assoc_args WP-CLI assoc args.
	 *
	 * @return array
	 */
	public function resolve( array $assoc_args ) {

		$resolved = [];

		foreach ( $this->registry->get_args() as $arg ) {
			$value = $this->resolve_one_arg( $arg, $assoc_args );

			if ( $value !== null ) {
				$resolved[ $arg['flag'] ] = $this->coerce( $arg, $value );
			}
		}

		return $resolved;
	}

	/**
	 * Resolve a single flag by name.
	 *
	 * @since 4.9.0
	 *
	 * @param string $flag       Dotted flag (e.g. `smtp.host`).
	 * @param array  $assoc_args WP-CLI assoc args.
	 *
	 * @return mixed|null Coerced value, or null if not resolved.
	 */
	public function resolve_single( $flag, array $assoc_args ) {

		$arg = $this->registry->find( $flag );

		if ( $arg === null ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s is the unknown dotted CLI flag (e.g. smtp.host). The flag itself is not translated. */
					__( 'Unknown flag: %s', 'wp-mail-smtp' ),
					$flag
				)
			);
		}

		$value = $this->resolve_one_arg( $arg, $assoc_args );

		return $value === null ? null : $this->coerce( $arg, $value );
	}

	/**
	 * Validate the resolved map. Enforces required, required_if, type, enum.
	 * Accumulates ALL errors and reports them in one WP_CLI::error call.
	 *
	 * @since 4.9.0
	 *
	 * @param array $resolved Map of flag => coerced value.
	 *
	 * @return void
	 */
	public function validate( array $resolved ) {

		$errors = $this->get_errors( $resolved );

		if ( ! empty( $errors ) ) {
			WP_CLI::error( $this->format_errors( $errors ) );
		}
	}

	/**
	 * Validate a single resolved flag/value pair without applying required/required_if.
	 * Used by `option set` where the operator is updating one key in isolation.
	 *
	 * @since 4.9.0
	 *
	 * @param string $flag  Dotted flag.
	 * @param mixed  $value Coerced value.
	 *
	 * @return void
	 */
	public function validate_single( $flag, $value ) {

		$errors = $this->get_single_errors( $flag, $value );

		if ( ! empty( $errors ) ) {
			WP_CLI::error( $errors[0] );
		}
	}

	/**
	 * Write the resolved map through Options::set().
	 *
	 * Each flag is written to its `storage_path` (see ::storage_path()). Keys
	 * shadowed by a wp-config constant are skipped and warned about: Options::set()
	 * forces the stored value to '' whenever the constant is defined, which would
	 * silently wipe the value.
	 *
	 * @since 4.9.0
	 *
	 * @param array $resolved Map of flag => coerced value.
	 *
	 * @return array Map with two keys: 'written' (flags actually stored) and
	 *               'shadowed' (flags skipped because a wp-config constant is set).
	 */
	public function write( array $resolved ) {

		$result = $this->store( $resolved );

		foreach ( $result['shadowed'] as $flag ) {
			WP_CLI::warning( $this->get_shadowed_message( $flag ) );
		}

		return $result;
	}

	/**
	 * Write a single key (used by `option set`).
	 *
	 * @since 4.9.0
	 *
	 * @param string $flag  Dotted flag.
	 * @param mixed  $value Coerced value.
	 *
	 * @return array See ::write().
	 */
	public function write_single( $flag, $value ) {

		return $this->write( [ $flag => $value ] );
	}

	/**
	 * Resolve a single arg's value from assoc args using
	 * literal > --<flag>-file > env var precedence.
	 *
	 * @since 4.9.0
	 *
	 * @param array $arg        Registry arg.
	 * @param array $assoc_args WP-CLI assoc args.
	 *
	 * @return string|null Raw string value, or null if not resolved.
	 */
	private function resolve_one_arg( array $arg, array $assoc_args ) {

		$flag      = $arg['flag'];
		$file_flag = $flag . '-file';

		if ( array_key_exists( $flag, $assoc_args ) ) {
			return (string) $assoc_args[ $flag ];
		}

		if ( array_key_exists( $file_flag, $assoc_args ) ) {
			$path = $assoc_args[ $file_flag ];

			if ( ! is_readable( $path ) ) {
				WP_CLI::error(
					sprintf(
						/* translators: %1$s is the dotted CLI flag with a -file suffix (e.g. smtp.pass-file). %2$s is the absolute file path that could not be read. */
						__( 'Cannot read --%1$s file: %2$s', 'wp-mail-smtp' ),
						$file_flag,
						$path
					)
				);
			}

			return rtrim( (string) file_get_contents( $path ) );
		}

		$env_var = $arg['env_var'] ?? ( 'WPMS_' . strtoupper( str_replace( '.', '_', $flag ) ) );

		// An explicit empty env_var opts the arg out of the env fallback.
		if ( $env_var === '' ) {
			return null;
		}

		$env = getenv( $env_var );

		if ( $env !== false && $env !== '' ) {
			return $env;
		}

		return null;
	}
}
