<?php

namespace WPMailSMTP\Abilities\Settings;

use WP_Error;
use WPMailSMTP\Abilities\AbstractWriteAbility;
use WPMailSMTP\Settings\Registry;

/**
 * Ability: change plugin settings.
 *
 * @since 4.11.0
 */
class UpdateSettingsAbility extends AbstractWriteAbility {

	/**
	 * Setting keys written by the last run.
	 *
	 * @since 4.11.0
	 *
	 * @var string[]
	 */
	private $written = [];

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'update-settings';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Update Settings', 'wp-mail-smtp' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Change plugin settings. Settings locked by a wp-config constant are reported as shadowed and not stored. SMTP host, port and encryption are set by the user on the settings page. API keys, passwords and webhook URLs can\'t be set through this ability; ask the user to enter them on the settings page.', 'wp-mail-smtp' );
	}

	/**
	 * Input schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_input_schema() {

		return [
			'type'                 => 'object',
			'properties'           => [
				'settings' => [
					'type'                 => 'object',
					'description'          => esc_html__( 'Map of setting key to new value.', 'wp-mail-smtp' ),
					'properties'           => $this->get_settings_access()->get_input_properties(),
					'patternProperties'    => $this->get_settings_access()->get_pattern_properties(),
					'additionalProperties' => false,
					'minProperties'        => 1,
				],
			],
			'required'             => [ 'settings' ],
			'additionalProperties' => false,
		];
	}

	/**
	 * Output schema.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_output_schema() {

		return [
			'type'       => 'object',
			'properties' => [
				'written'  => [
					'description' => esc_html__( 'Keys that were stored.', 'wp-mail-smtp' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
				],
				'shadowed' => [
					'description' => esc_html__( 'Keys skipped because a wp-config constant overrides them.', 'wp-mail-smtp' ),
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
				],
			],
		];
	}

	/**
	 * Capability needed to change settings.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_capability_manage_global_options();
	}

	/**
	 * Settings are changed in place, not removed.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Storing the same values again leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return true;
	}

	/**
	 * Report the keys that were stored.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string[]
	 */
	protected function get_changed_keys( array $args ) {

		return $this->written;
	}

	/**
	 * Validate and store the settings.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		$this->written = [];

		$values = isset( $args['settings'] ) ? $this->normalize_input( $args['settings'] ) : [];
		$access = $this->get_settings_access();

		if ( ! $values ) {
			return new WP_Error(
				'wp_mail_smtp_invalid_setting',
				esc_html__( 'Provide at least one setting to update.', 'wp-mail-smtp' ),
				[ 'status' => 400 ]
			);
		}

		$valid = $access->validate( $values, wp_mail_smtp()->get_admin()->get_admin_page_url() );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$writer   = $access->get_writer();
		$resolved = [];

		foreach ( $values as $flag => $value ) {
			$resolved[ $flag ] = $writer->coerce( $access->find( $flag ), $value );
		}

		$result        = $writer->store( $resolved );
		$this->written = $result['written'];

		return $result;
	}

	/**
	 * Build the settings access over the full registry.
	 *
	 * @since 4.11.0
	 *
	 * @return SettingsAccess
	 */
	private function get_settings_access() {

		return new SettingsAccess( ( new Registry() )->get_args() );
	}
}
