<?php

namespace WPMailSMTP\Settings;

use WPMailSMTP\Helpers\Data;
use WPMailSMTP\Options;
use WPMailSMTP\WP;

/**
 * Settings writer.
 *
 * @since 4.11.0
 */
class Writer {

	/**
	 * Registry of args this writer resolves against.
	 *
	 * @since 4.9.0
	 *
	 * @var Registry
	 */
	protected $registry;

	/**
	 * Options instance the writer stores into.
	 *
	 * @since 4.11.0
	 *
	 * @var Options|null
	 */
	protected $options;

	/**
	 * Constructor.
	 *
	 * @since 4.9.0
	 * @since 4.11.0 Added the `$options` parameter.
	 *
	 * @param Registry|null $registry Optional injected registry; defaults to a fresh instance.
	 * @param Options|null  $options  Optional write target; defaults to the plugin options.
	 */
	public function __construct( $registry = null, $options = null ) {

		$this->registry = $registry !== null ? $registry : new Registry();
		$this->options  = $options;
	}

	/**
	 * Render validation errors as one message.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $errors Error messages from ::get_errors().
	 *
	 * @return string
	 */
	public function format_errors( array $errors ) {

		return __( 'Configuration errors:', 'wp-mail-smtp' ) . "\n  - " . implode( "\n  - ", $errors );
	}

	/**
	 * Get the warning for a flag that a wp-config constant overrides.
	 *
	 * @since 4.11.0
	 *
	 * @param string $flag Dotted flag (e.g. smtp.host).
	 *
	 * @return string
	 */
	public function get_shadowed_message( $flag ) {

		return sprintf(
			/* translators: %s is the dotted CLI flag whose underlying option is overridden by a wp-config constant (e.g. smtp.host). The flag itself is not translated. */
			__( 'A wp-config constant is defined for %s. The value was not stored. Remove the constant first, then re-run this command.', 'wp-mail-smtp' ),
			$flag
		);
	}

	/**
	 * Collect the validation errors for the resolved map, without any output.
	 * Enforces required, required_if, type, enum.
	 *
	 * @since 4.11.0
	 *
	 * @param array $resolved Map of flag => coerced value.
	 *
	 * @return string[] Error messages; empty when the map is valid.
	 */
	public function get_errors( array $resolved ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded, Generic.Metrics.NestingLevel.MaxExceeded

		$errors         = [];
		$reported_gates = []; // De-dup partial-chain "missing gate" messages across all rules.

		foreach ( $this->registry->get_args() as $arg ) {
			$flag    = $arg['flag'];
			$present = array_key_exists( $flag, $resolved );

			// Required.
			if ( ! empty( $arg['required'] ) && ! $present ) {
				$errors[] = sprintf(
					/* translators: %s is the dotted CLI flag (e.g. mail.from_email). The flag itself is not translated. */
					__( 'Missing required flag: --%s', 'wp-mail-smtp' ),
					$flag
				);

				continue;
			}

			// Required-if.
			if ( ! empty( $arg['required_if'] ) ) {
				$rule_match = $this->required_if_evaluate( $arg['required_if'], $resolved );

				if ( $rule_match['all_match'] && ! $present ) {
					$errors[] = sprintf(
						/* translators: %1$s is the dotted CLI flag that is missing (e.g. smtp.host). %2$s is a human-readable condition (e.g. "--mail.mailer=smtp"). Flags and values are not translated. */
						__( 'Missing required flag: --%1$s (required when %2$s)', 'wp-mail-smtp' ),
						$flag,
						$this->required_if_human( $arg['required_if'] )
					);

					continue;
				}

				// Partial-chain match: at least one gating flag matched but others are missing; report each missing gate once.
				if ( $rule_match['any_match'] && ! empty( $rule_match['missing'] ) ) {
					foreach ( $rule_match['missing'] as $missing_gate ) {
						if ( isset( $reported_gates[ $missing_gate ] ) ) {
							continue;
						}

						$reported_gates[ $missing_gate ] = true;

						$errors[] = sprintf(
							/* translators: %s is the dotted CLI flag that is missing (e.g. smtp.auth). The flag itself is not translated. */
							__( 'Missing required flag: --%s (needed to fully specify the configuration when other gating flags are set)', 'wp-mail-smtp' ),
							$missing_gate
						);
					}
				}
			}

			if ( ! $present ) {
				continue;
			}

			// Enum.
			if ( ( $arg['type'] ?? null ) === 'enum' && ! in_array( $resolved[ $flag ], $arg['enum'], true ) ) {
				$errors[] = sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. mail.mailer). %2$s is the value the operator provided. %3$s is a comma-separated list of allowed values. Flags and values are not translated. */
					__( 'Invalid value for --%1$s: %2$s (allowed: %3$s)', 'wp-mail-smtp' ),
					$flag,
					$resolved[ $flag ],
					implode( ', ', $arg['enum'] )
				);
			}

			// Email type sanity check.
			if ( ( $arg['type'] ?? null ) === 'email' && ! WP::is_email( $resolved[ $flag ] ) ) {
				$errors[] = sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. mail.from_email). %2$s is the value the operator provided. The flag is not translated. */
					__( 'Invalid email for --%1$s: %2$s', 'wp-mail-smtp' ),
					$flag,
					$resolved[ $flag ]
				);
			}

			// URL type sanity check.
			if ( ( $arg['type'] ?? null ) === 'url' && ! $this->is_http_url( $resolved[ $flag ] ) ) {
				$errors[] = $this->get_invalid_url_message( $flag, $resolved[ $flag ] );
			}

			// Int type sanity check. coerce() leaves non-numeric strings unmodified so they surface here instead of a silent 0.
			if ( ( $arg['type'] ?? null ) === 'int' && ! is_numeric( $resolved[ $flag ] ) ) {
				$errors[] = sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. smtp.port). %2$s is the value the operator provided. The flag is not translated. */
					__( 'Invalid integer for --%1$s: %2$s', 'wp-mail-smtp' ),
					$flag,
					$resolved[ $flag ]
				);
			}
		}

		return $errors;
	}

	/**
	 * Collect the validation errors for a single flag/value pair, without any output.
	 *
	 * @since 4.11.0
	 *
	 * @param string $flag  Dotted flag.
	 * @param mixed  $value Coerced value.
	 *
	 * @return string[] Error messages; empty when the pair is valid.
	 */
	public function get_single_errors( $flag, $value ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh

		$arg = $this->registry->find( $flag );

		if ( $arg === null ) {
			return [
				sprintf(
					/* translators: %s is the unknown dotted CLI flag (e.g. smtp.host). The flag itself is not translated. */
					__( 'Unknown flag: %s', 'wp-mail-smtp' ),
					$flag
				),
			];
		}

		$type = $arg['type'] ?? null;

		if ( $type === 'enum' && ! in_array( $value, $arg['enum'], true ) ) {
			return [
				sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. mail.mailer). %2$s is the value the operator provided. %3$s is a comma-separated list of allowed values. Flags and values are not translated. */
					__( 'Invalid value for --%1$s: %2$s (allowed: %3$s)', 'wp-mail-smtp' ),
					$flag,
					$value,
					implode( ', ', $arg['enum'] )
				),
			];
		}

		if ( $type === 'email' && ! WP::is_email( $value ) ) {
			return [
				sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. mail.from_email). %2$s is the value the operator provided. The flag is not translated. */
					__( 'Invalid email for --%1$s: %2$s', 'wp-mail-smtp' ),
					$flag,
					$value
				),
			];
		}

		if ( $type === 'url' && ! $this->is_http_url( $value ) ) {
			return [ $this->get_invalid_url_message( $flag, $value ) ];
		}

		if ( $type === 'int' && ! is_numeric( $value ) ) {
			return [
				sprintf(
					/* translators: %1$s is the dotted CLI flag (e.g. smtp.port). %2$s is the value the operator provided. The flag is not translated. */
					__( 'Invalid integer for --%1$s: %2$s', 'wp-mail-smtp' ),
					$flag,
					$value
				),
			];
		}

		return [];
	}

	/**
	 * Whether the value is an absolute http or https URL.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $value Value to check.
	 *
	 * @return bool
	 */
	private function is_http_url( $value ) {

		if ( ! is_string( $value ) || ! filter_var( trim( $value ), FILTER_VALIDATE_URL ) ) {
			return false;
		}

		return in_array( strtolower( (string) wp_parse_url( trim( $value ), PHP_URL_SCHEME ) ), [ 'http', 'https' ], true );
	}

	/**
	 * The error message for a value that is not an http or https URL.
	 *
	 * @since 4.11.0
	 *
	 * @param string $flag  Dotted flag.
	 * @param mixed  $value The value the operator provided.
	 *
	 * @return string
	 */
	private function get_invalid_url_message( $flag, $value ) {

		return sprintf(
			/* translators: %1$s is the dotted CLI flag (e.g. alert.slack.webhook_url). %2$s is the value the operator provided. The flag is not translated. */
			__( 'Invalid URL for --%1$s: %2$s (it must start with http:// or https://)', 'wp-mail-smtp' ),
			$flag,
			$value
		);
	}

	/**
	 * Store the resolved map through Options::set(), without any output.
	 *
	 * @since 4.11.0
	 *
	 * @param array $resolved Map of flag => coerced value.
	 *
	 * @return array{written: string[], shadowed: string[]}
	 */
	public function store( array $resolved ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh

		$result = [
			'written'  => [],
			'shadowed' => [],
		];

		if ( empty( $resolved ) ) {
			return $result;
		}

		$options = $this->options !== null ? $this->options : Options::init();

		$writable = [];

		foreach ( $resolved as $flag => $value ) {
			$arg  = $this->registry->find( $flag );
			$path = $this->storage_path( $arg !== null ? $arg : [ 'flag' => $flag ] );

			// Translate operator-facing enum values to storage values before the shadow check, so it operates on storage values.
			if ( $arg !== null && ! empty( $arg['enum_storage_map'] ) && is_array( $arg['enum_storage_map'] ) && array_key_exists( $value, $arg['enum_storage_map'] ) ) {
				$value = $arg['enum_storage_map'][ $value ];
			}

			// Shadow check is limited to the top-level group/key pair, matching WPMS's shallow WPMS_<GROUP>_<KEY> constants.
			$segments = explode( Data::KEY_SEPARATOR, $path, 3 );

			if ( isset( $segments[0], $segments[1] ) && $options->is_const_defined( $segments[0], $segments[1] ) ) {
				$result['shadowed'][] = $flag;
			} else {
				$writable[ $flag ] = [
					'value' => $value,
					'path'  => $path,
				];
			}
		}

		if ( empty( $writable ) ) {
			return $result;
		}

		$new = $options->get_all_raw();

		foreach ( $writable as $entry ) {
			Data::set( $new, $entry['path'], $entry['value'] );
		}

		$options->set( $new );

		$result['written'] = array_keys( $writable );

		return $result;
	}

	/**
	 * Resolve the storage path for an arg.
	 *
	 * Uses `storage_path` if set on the arg, otherwise falls back to the flag itself.
	 *
	 * @since 4.9.0
	 *
	 * @param array $arg Registry arg shape.
	 *
	 * @return string Dotted storage path, e.g. `alert_slack_webhook.connections.0.webhook_url`.
	 */
	private function storage_path( array $arg ) {

		return ! empty( $arg['storage_path'] ) ? $arg['storage_path'] : $arg['flag'];
	}

	/**
	 * Coerce a raw string value to the type declared by the arg.
	 *
	 * @since 4.9.0
	 * @since 4.11.0 Changed visibility to public.
	 *
	 * @param array $arg   Registry arg.
	 * @param mixed $value Raw value.
	 *
	 * @return mixed Coerced value.
	 */
	public function coerce( array $arg, $value ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh

		$type = $arg['type'] ?? 'string';

		if ( $type === 'bool' ) {
			return in_array( strtolower( (string) $value ), [ '1', 'true', 'yes', 'on' ], true );
		}

		if ( $type === 'int' ) {
			// Non-numeric values returned as-is so validate() can report them instead of silently casting to 0.
			return is_numeric( $value ) ? (int) $value : (string) $value;
		}

		return (string) $value;
	}

	/**
	 * Evaluate a required_if rule set against the resolved map.
	 *
	 * Returns:
	 *   - all_match: every gating flag is present AND equals its expected value.
	 *   - any_match: at least one gating flag is present AND equals its expected value.
	 *   - missing:   gating flags that aren't present in the resolved map.
	 *
	 * Callers use any_match + missing to detect a partial-chain match (a likely forgotten gating flag).
	 *
	 * @since 4.9.0
	 *
	 * @param array $rules    Map of flag => expected value.
	 * @param array $resolved Map of flag => resolved value.
	 *
	 * @return array
	 */
	private function required_if_evaluate( array $rules, array $resolved ) {

		$any_match = false;
		$all_match = true;
		$missing   = [];

		foreach ( $rules as $flag => $expected ) {
			if ( ! array_key_exists( $flag, $resolved ) ) {
				$missing[] = $flag;
				$all_match = false;

				continue;
			}

			if ( $resolved[ $flag ] === $expected ) {
				$any_match = true;
			} else {
				$all_match = false;
			}
		}

		return [
			'all_match' => $all_match,
			'any_match' => $any_match,
			'missing'   => $missing,
		];
	}

	/**
	 * Render a required_if rule set as a human-readable "--flag=value and ..." string.
	 *
	 * @since 4.9.0
	 *
	 * @param array $rules Map of flag => expected value.
	 *
	 * @return string
	 */
	private function required_if_human( array $rules ) {

		$parts = [];

		foreach ( $rules as $flag => $expected ) {
			$rendered = is_bool( $expected ) ? ( $expected ? 'true' : 'false' ) : (string) $expected;
			$parts[]  = sprintf( '--%s=%s', $flag, $rendered );
		}

		return implode( ' and ', $parts );
	}
}
