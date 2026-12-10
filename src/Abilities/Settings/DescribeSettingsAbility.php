<?php

namespace WPMailSMTP\Abilities\Settings;

use WPMailSMTP\Abilities\AbstractAbility;
use WPMailSMTP\Settings\Registry;

/**
 * Ability: list the plugin settings that can be read and written.
 *
 * @since 4.11.0
 */
class DescribeSettingsAbility extends AbstractAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'describe-settings';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Describe Settings', 'wp-mail-smtp' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'List every plugin setting with its type, allowed values and whether a wp-config constant locks it. API keys, passwords and webhook URLs are entered by the user at the settings_url in the result, not through abilities.', 'wp-mail-smtp' );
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
				'settings'     => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'key'         => [ 'type' => 'string' ],
							'type'        => [ 'type' => 'string' ],
							'enum'        => [
								'type'  => 'array',
								'items' => [ 'type' => 'string' ],
							],
							'description' => [ 'type' => 'string' ],
							'sensitive'   => [ 'type' => 'boolean' ],
							'user_only'   => [ 'type' => 'boolean' ],
							'is_set'      => [ 'type' => 'boolean' ],
							'locked'      => [ 'type' => 'boolean' ],
						],
					],
				],
				'settings_url' => [ 'type' => 'string' ],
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

		return [
			'settings'     => $access->describe( $keys ),
			'settings_url' => wp_mail_smtp()->get_admin()->get_admin_page_url(),
		];
	}
}
