<?php

namespace WPMailSMTP\Abilities\Settings;

use WPMailSMTP\Abilities\AbstractAbility;
use WPMailSMTP\Settings\Registry;

/**
 * Ability: read the stored plugin settings.
 *
 * @since 4.11.0
 */
class GetSettingsAbility extends AbstractAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'get-settings';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Get Settings', 'wp-mail-smtp' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Read the stored plugin settings. Secrets are never returned, only whether they are set.', 'wp-mail-smtp' );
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
			'default'              => [],
			'properties'           => [
				'keys' => ( new SettingsAccess( [] ) )->get_keys_property(),
			],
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
				'settings' => [
					'type'        => 'object',
					'description' => esc_html__( 'Map of setting key to stored value. Secrets are reported as is_set, last_chars and length.', 'wp-mail-smtp' ),
				],
			],
		];
	}

	/**
	 * Permission gate: the user can manage global plugin options.
	 *
	 * @since 4.11.0
	 *
	 * @return true|\WP_Error
	 */
	public function check_permission() {

		if ( ! current_user_can( wp_mail_smtp()->get_capability_manage_global_options() ) ) {
			return $this->forbidden();
		}

		return true;
	}

	/**
	 * Execute.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $input Input data.
	 *
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {

		$access = new SettingsAccess( ( new Registry() )->get_args() );
		$keys   = isset( $input['keys'] ) ? (array) $input['keys'] : [];
		$valid  = $access->check_keys( $keys );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		return [ 'settings' => $access->read( $keys ) ];
	}
}
