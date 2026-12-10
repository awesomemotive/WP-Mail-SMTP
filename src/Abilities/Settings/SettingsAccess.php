<?php

namespace WPMailSMTP\Abilities\Settings;

use WP_Error;
use WPMailSMTP\Helpers\SecretHint;
use WPMailSMTP\Options;
use WPMailSMTP\Settings\ArgsRegistry;
use WPMailSMTP\Settings\Reader;
use WPMailSMTP\Settings\Writer;

/**
 * Settings access for the abilities.
 *
 * @since 4.11.0
 */
class SettingsAccess {

	/**
	 * JSON-schema type per registry arg type; anything else is a string.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	private const JSON_TYPES = [
		'int'  => 'integer',
		'bool' => 'boolean',
	];

	/**
	 * Flags only the user can change: they decide where email and the SMTP password are sent.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	const USER_ONLY_FLAGS = [ 'smtp.host', 'smtp.port', 'smtp.encryption', 'smtp.autotls' ];

	/**
	 * Registry arg definitions.
	 *
	 * @since 4.11.0
	 *
	 * @var array
	 */
	private $args;

	/**
	 * Options instance the args live in.
	 *
	 * @since 4.11.0
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Writer over the same args and options.
	 *
	 * @since 4.11.0
	 *
	 * @var Writer
	 */
	private $writer;

	/**
	 * Constructor.
	 *
	 * @since 4.11.0
	 *
	 * @param array        $args    Registry arg definitions.
	 * @param Options|null $options Options instance; defaults to the plugin options.
	 */
	public function __construct( array $args, $options = null ) {

		$this->args    = $args;
		$this->options = $options !== null ? $options : Options::init();
		$this->writer  = new Writer( new ArgsRegistry( $args ), $this->options );
	}

	/**
	 * Get the writer used to coerce and store values.
	 *
	 * @since 4.11.0
	 *
	 * @return Writer
	 */
	public function get_writer() {

		return $this->writer;
	}

	/**
	 * Find an arg by its flag.
	 *
	 * @since 4.11.0
	 *
	 * @param string $flag Dotted flag.
	 *
	 * @return array|null
	 */
	public function find( $flag ) {

		foreach ( $this->args as $arg ) {
			if ( $arg['flag'] === $flag ) {
				return $arg;
			}
		}

		return null;
	}

	/**
	 * JSON-schema properties for the args that may be set through an ability.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_properties() {

		$properties = [];

		foreach ( $this->args as $arg ) {
			if ( $this->is_user_only( $arg ) ) {
				continue;
			}

			$type     = $arg['type'] ?? 'string';
			$property = [ 'type' => self::JSON_TYPES[ $type ] ?? 'string' ];

			if ( $type === 'enum' ) {
				$property['enum'] = $arg['enum'];
			}

			$property['description'] = $arg['description'] ?? '';

			$properties[ $arg['flag'] ] = $property;
		}

		return $properties;
	}

	/**
	 * Schema admitting the user-only keys, which core would otherwise reject before validate() can link to the settings.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_pattern_properties() {

		$flags = [];

		foreach ( $this->args as $arg ) {
			if ( $this->is_user_only( $arg ) ) {
				$flags[] = preg_quote( $arg['flag'], '#' );
			}
		}

		if ( ! $flags ) {
			return [];
		}

		return [
			'^(?:' . implode( '|', $flags ) . ')$' => [
				'description' => esc_html__( 'Can\'t be set by an AI assistant.', 'wp-mail-smtp' ),
				'type'        => [ 'string', 'number', 'integer', 'boolean', 'null' ],
			],
		];
	}

	/**
	 * Validate raw input values before anything is stored.
	 *
	 * @since 4.11.0
	 *
	 * @param array  $values       Map of flag => raw value.
	 * @param string $settings_url Page where the user can enter secrets.
	 *
	 * @return true|WP_Error
	 */
	public function validate( array $values, $settings_url ) {

		[ $secret_keys, $user_only_keys, $unknown_keys ] = $this->classify_keys( array_keys( $values ) );

		if ( $secret_keys ) {
			return new WP_Error(
				'wp_mail_smtp_secret_manual_entry',
				sprintf(
					/* translators: %s is the URL of the plugin settings page. */
					esc_html__( 'API keys, passwords and webhook URLs can\'t be set by an AI assistant. Ask the user to enter them here: %s', 'wp-mail-smtp' ),
					$settings_url
				),
				[
					'status' => 400,
					'keys'   => $secret_keys,
				]
			);
		}

		if ( $user_only_keys ) {
			return new WP_Error(
				'wp_mail_smtp_secret_bound_setting',
				sprintf(
					/* translators: %s is the URL of the plugin settings page. */
					esc_html__( 'The SMTP host, port and encryption decide where your site\'s email and SMTP password are sent, so an AI assistant can\'t change them. Ask the user to set them here: %s', 'wp-mail-smtp' ),
					$settings_url
				),
				[
					'status' => 400,
					'keys'   => $user_only_keys,
				]
			);
		}

		if ( $unknown_keys ) {
			return $this->unknown_keys_error( $unknown_keys );
		}

		$errors = [];

		foreach ( $values as $flag => $value ) {
			if ( ! is_scalar( $value ) ) {
				$errors[] = sprintf(
					/* translators: %s is a setting key. */
					esc_html__( 'Invalid value for %s', 'wp-mail-smtp' ),
					$flag
				);

				continue;
			}

			$errors = array_merge( $errors, $this->writer->get_single_errors( (string) $flag, $value ) );
		}

		if ( $errors ) {
			return new WP_Error(
				'wp_mail_smtp_invalid_setting',
				$this->writer->format_errors( $errors ),
				[
					'status' => 400,
					'errors' => $errors,
				]
			);
		}

		return true;
	}

	/**
	 * Split submitted flags into secret, user-only and unknown ones.
	 *
	 * @since 4.11.0
	 *
	 * @param array $flags Submitted flags.
	 *
	 * @return array[] Lists of secret, user-only and unknown flags, in that order.
	 */
	private function classify_keys( array $flags ) {

		$secret    = [];
		$user_only = [];
		$unknown   = [];

		foreach ( $flags as $flag ) {
			$arg = $this->find( (string) $flag );

			if ( $arg === null ) {
				$unknown[] = (string) $flag;
			} elseif ( ! empty( $arg['sensitive'] ) ) {
				$secret[] = (string) $flag;
			} elseif ( $this->is_user_only( $arg ) ) {
				$user_only[] = (string) $flag;
			}
		}

		return [ $secret, $user_only, $unknown ];
	}

	/**
	 * Whether an arg can only be changed by the user: secrets and the SMTP transport keys.
	 *
	 * @since 4.11.0
	 *
	 * @param array $arg Registry arg.
	 *
	 * @return bool
	 */
	private function is_user_only( array $arg ) {

		return ! empty( $arg['sensitive'] ) || in_array( $arg['flag'], self::USER_ONLY_FLAGS, true );
	}

	/**
	 * JSON-schema property for the optional list of keys to return.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_keys_property() {

		return [
			'type'        => 'array',
			'description' => esc_html__( 'Setting keys to return, as listed by describe-settings. Omit to return every setting.', 'wp-mail-smtp' ),
			'items'       => [ 'type' => 'string' ],
			'uniqueItems' => true,
		];
	}

	/**
	 * Check that every requested key is a known setting.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Requested keys.
	 *
	 * @return true|WP_Error
	 */
	public function check_keys( array $keys ) {

		$unknown_keys = array_values( array_filter( $keys, fn( $key ) => $this->find( (string) $key ) === null ) );

		return $unknown_keys ? $this->unknown_keys_error( $unknown_keys ) : true;
	}

	/**
	 * Describe the args, all of them or only the given keys.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Keys to describe; empty for all.
	 *
	 * @return array
	 */
	public function describe( array $keys = [] ) {

		$fields = [];

		foreach ( $this->get_args( $keys ) as $arg ) {
			$field = [
				'key'  => $arg['flag'],
				'type' => $arg['type'] ?? 'string',
			];

			if ( ! empty( $arg['enum'] ) ) {
				$field['enum'] = $arg['enum'];
			}

			$field['description'] = $arg['description'] ?? '';
			$field['sensitive']   = ! empty( $arg['sensitive'] );
			$field['user_only']   = $this->is_user_only( $arg );
			$field['locked']      = $this->is_locked( $arg );

			if ( $field['sensitive'] ) {
				$field['is_set'] = $this->get_secret_value( $arg ) !== '';
			}

			$fields[] = $field;
		}

		return $fields;
	}

	/**
	 * Read the stored args, all of them or only the given keys, with secrets replaced by a hint.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Keys to read; empty for all.
	 *
	 * @return array<string, mixed>
	 */
	public function read( array $keys = [] ) {

		$reader = new Reader( $this->options );
		$values = [];

		foreach ( $this->get_args( $keys ) as $arg ) {
			if ( ! empty( $arg['sensitive'] ) ) {
				$allow_hint = $this->get_path( $arg ) !== 'smtp.pass' && ! $this->is_locked( $arg );

				$values[ $arg['flag'] ] = SecretHint::describe( $this->get_secret_value( $arg ), $allow_hint );

				continue;
			}

			$value = $reader->get( $arg );

			if ( $value !== null ) {
				$values[ $arg['flag'] ] = $value;
			}
		}

		return $values;
	}

	/**
	 * Get the args, all of them or only those with the given keys.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Keys to keep; empty for all.
	 *
	 * @return array
	 */
	private function get_args( array $keys ) {

		if ( empty( $keys ) ) {
			return $this->args;
		}

		return array_filter( $this->args, static fn( $arg ) => in_array( $arg['flag'], $keys, true ) );
	}

	/**
	 * Build the error for keys that match no setting.
	 *
	 * @since 4.11.0
	 *
	 * @param string[] $keys Unknown keys.
	 *
	 * @return WP_Error
	 */
	private function unknown_keys_error( array $keys ) {

		return new WP_Error(
			'wp_mail_smtp_unknown_setting',
			sprintf(
				/* translators: %s is a comma-separated list of setting keys. */
				esc_html__( 'Unknown settings: %s', 'wp-mail-smtp' ),
				implode( ', ', $keys )
			),
			[
				'status' => 400,
				'keys'   => $keys,
			]
		);
	}

	/**
	 * Get the effective value of a secret, including one a wp-config constant supplies.
	 *
	 * @since 4.11.0
	 *
	 * @param array $arg Registry arg.
	 *
	 * @return string Empty string when no value is set.
	 */
	private function get_secret_value( array $arg ) {

		$segments = explode( '.', $this->get_path( $arg ), 3 );

		// Nested storage paths have no constants; read what is stored.
		$value = isset( $segments[2] ) ? ( new Reader( $this->options ) )->get( $arg ) : $this->options->get( $segments[0], $segments[1] );

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Get the storage path of an arg.
	 *
	 * @since 4.11.0
	 *
	 * @param array $arg Registry arg.
	 *
	 * @return string
	 */
	private function get_path( array $arg ) {

		return ! empty( $arg['storage_path'] ) ? $arg['storage_path'] : $arg['flag'];
	}

	/**
	 * Whether a wp-config constant overrides the arg.
	 *
	 * @since 4.11.0
	 *
	 * @param array $arg Registry arg.
	 *
	 * @return bool
	 */
	private function is_locked( array $arg ) {

		$segments = explode( '.', $this->get_path( $arg ), 3 );

		return isset( $segments[0], $segments[1] ) && $this->options->is_const_defined( $segments[0], $segments[1] );
	}
}
