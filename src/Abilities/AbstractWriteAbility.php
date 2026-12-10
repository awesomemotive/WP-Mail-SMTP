<?php

namespace WPMailSMTP\Abilities;

use Exception;
use WP_Error;
use WPMailSMTP\Admin\DebugEvents\DebugEvents;
use WPMailSMTP\Admin\DebugEvents\Event;
use WPMailSMTP\Options;

/**
 * Base class for abilities that change plugin state.
 *
 * @since 4.11.0
 */
abstract class AbstractWriteAbility extends AbstractAbility {

	/**
	 * Whether write abilities are turned on; a switch that was never saved counts as on.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	public static function is_write_enabled() {

		$options = Options::init();

		if ( $options->is_const_defined( 'general', 'ai_mcp_write_enabled' ) ) {
			return (bool) $options->get( 'general', 'ai_mcp_write_enabled' );
		}

		$general = $options->get_all_raw()['general'] ?? [];

		return ! array_key_exists( 'ai_mcp_write_enabled', $general ) || (bool) $general['ai_mcp_write_enabled'];
	}

	/**
	 * Capability the current user needs to run this ability.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	abstract protected function get_capability(): string;

	/**
	 * Whether the ability removes or overwrites existing data.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	abstract protected function is_destructive(): bool;

	/**
	 * Whether repeating the call with the same input leaves the same state.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	abstract protected function is_idempotent(): bool;

	/**
	 * Perform the write.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	abstract protected function run( array $args );

	/**
	 * Write annotations.
	 *
	 * @since 4.11.0
	 *
	 * @return array
	 */
	public function get_annotations() {

		return [
			'readonly'    => false,
			'destructive' => $this->is_destructive(),
			'idempotent'  => $this->is_idempotent(),
		];
	}

	/**
	 * Write abilities are MCP-public only while writes are turned on.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	final public function is_mcp_public() { // phpcs:ignore WPForms.Formatting.EmptyLineAfterFunctionDeclaration.AddEmptyLine

		return self::is_write_enabled();
	}

	/**
	 * Permission gate: writes turned on and the user holds the capability.
	 *
	 * @since 4.11.0
	 *
	 * @return true|WP_Error
	 */
	final public function check_permission() {

		if ( ! self::is_write_enabled() ) {
			return new WP_Error(
				'wp_mail_smtp_writes_disabled',
				esc_html__( 'Write abilities are turned off. Turn them on in WP Mail SMTP > Settings > Misc.', 'wp-mail-smtp' ),
				[ 'status' => 403 ]
			);
		}

		if ( ! current_user_can( $this->get_capability() ) ) {
			return $this->forbidden();
		}

		return true;
	}

	/**
	 * Run the write and record the audit event.
	 *
	 * @since 4.11.0
	 *
	 * @param mixed $input Raw ability input.
	 *
	 * @return array|WP_Error
	 */
	final public function execute( $input ) {

		$args   = $this->normalize_input( $input );
		$result = $this->run( $args );

		if ( ! is_wp_error( $result ) ) {
			$this->log_write( $args );
		}

		return $result;
	}

	/**
	 * Input keys reported in the audit event.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string[]
	 */
	protected function get_changed_keys( array $args ) {

		return array_map( 'strval', array_keys( $args ) );
	}

	/**
	 * Save the audit event. Values never appear, only the changed keys.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 */
	private function log_write( array $args ) {

		// Saving into a missing table prints the database error into the REST response under WP_DEBUG.
		if ( ! DebugEvents::is_valid_db() ) {
			return;
		}

		$user = wp_get_current_user();
		$keys = $this->get_changed_keys( $args );

		try {
			$event = new Event();

			$event->set_type( Event::TYPE_DEBUG );
			$event->set_content(
				sprintf(
					'AI ability "%1$s" run by user #%2$d (%3$s). Changed: %4$s.',
					AbilityRegistrar::ABILITY_NAMESPACE . '/' . $this->get_name(),
					$user->ID,
					$user->user_login,
					$keys ? implode( ', ', $keys ) : 'none'
				)
			);
			$event->save();
		} catch ( Exception $exception ) {
			return;
		}
	}
}
