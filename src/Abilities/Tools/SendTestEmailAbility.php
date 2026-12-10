<?php

namespace WPMailSMTP\Abilities\Tools;

use WP_Error;
use WPMailSMTP\Abilities\AbstractWriteAbility;
use WPMailSMTP\Helpers\EmailAddress;
use WPMailSMTP\TestEmail\SendDiagnostics;
use WPMailSMTP\TestEmail\TestEmail;

/**
 * Ability: send a test email through a connection and report the outcome.
 *
 * @since 4.11.0
 */
class SendTestEmailAbility extends AbstractWriteAbility {

	/**
	 * Ability slug, without the namespace prefix.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_name() {

		return 'send-test-email';
	}

	/**
	 * Human-readable label.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'Send Test Email', 'wp-mail-smtp' );
	}

	/**
	 * Human-readable description.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public function get_description() {

		return esc_html__( 'Send a test email and report whether it went out, with failure details and domain checks.', 'wp-mail-smtp' );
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
				'to'   => [
					'description' => esc_html__( 'Email address to send the test email to.', 'wp-mail-smtp' ),
					'type'        => 'string',
				],
				'html' => [
					'description' => esc_html__( 'Send the test email as HTML instead of plain text.', 'wp-mail-smtp' ),
					'type'        => 'boolean',
					'default'     => false,
				],
			],
			'required'             => [ 'to' ],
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
				'sent'         => [
					'description' => esc_html__( 'Whether the test email was sent.', 'wp-mail-smtp' ),
					'type'        => 'boolean',
				],
				'mailer'       => [
					'description' => esc_html__( 'Mailer the connection uses.', 'wp-mail-smtp' ),
					'type'        => 'string',
				],
				'failure'      => [
					'description' => esc_html__( 'Failure details, null when the email was sent.', 'wp-mail-smtp' ),
					'type'        => [ 'object', 'null' ],
				],
				'preflight'    => [
					'description' => esc_html__( 'Configuration probe results after a failed send, null when not available.', 'wp-mail-smtp' ),
					'type'        => [ 'object', 'null' ],
				],
				'domain_check' => [
					'description' => esc_html__( 'Domain checker results after a successful send, null when not available.', 'wp-mail-smtp' ),
					'type'        => [ 'object', 'null' ],
				],
			],
		];
	}

	/**
	 * Capability needed to send a test email.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	protected function get_capability(): string {

		return wp_mail_smtp()->get_capability_manage_global_options();
	}

	/**
	 * A test email removes nothing.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_destructive(): bool {

		return false;
	}

	/**
	 * Every call sends another email.
	 *
	 * @since 4.11.0
	 *
	 * @return bool
	 */
	protected function is_idempotent(): bool {

		return false;
	}

	/**
	 * A test email changes no settings, and the recipient is never logged.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return string[]
	 */
	protected function get_changed_keys( array $args ) {

		return [];
	}

	/**
	 * Connection the test email is sent through.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return object|WP_Error Connection object, or an error.
	 */
	protected function get_connection( array $args ) {

		return wp_mail_smtp()->get_connections_manager()->get_primary_connection();
	}

	/**
	 * Send the test email.
	 *
	 * @since 4.11.0
	 *
	 * @param array $args Normalized input.
	 *
	 * @return array|WP_Error
	 */
	protected function run( array $args ) {

		// An international domain is sent punycoded.
		$to = isset( $args['to'] ) && is_string( $args['to'] ) ? EmailAddress::get_valid_ascii_email( $args['to'] ) : false;

		if ( ! $to ) {
			return new WP_Error(
				'wp_mail_smtp_invalid_email',
				esc_html__( 'Please provide a valid email address.', 'wp-mail-smtp' ),
				[ 'status' => 400 ]
			);
		}

		$connection = $this->get_connection( $args );

		if ( is_wp_error( $connection ) ) {
			return $connection;
		}

		$test_email = ( new TestEmail() )
			->with_connection( $connection )
			->with_context( TestEmail::CONTEXT_ADMIN_TEST )
			->as_html( ! empty( $args['html'] ) )
			->with_domain_check( true );

		$test_email->send( $to );

		$sent        = $test_email->is_successful();
		$options     = $connection->get_options();
		$mailer      = (string) $options->get( 'mail', 'mailer' );
		$diagnostics = new SendDiagnostics();
		$result      = [
			'sent'         => $sent,
			'mailer'       => $mailer,
			'failure'      => null,
			'preflight'    => null,
			'domain_check' => null,
		];

		if ( ! $sent ) {
			$failure = $diagnostics->get_failure( $connection->get_id() );

			// The HTML log is for screens, not for API consumers.
			unset( $failure['error_log_html'] );

			// The steps are written for screens and can carry markup.
			$failure['steps'] = array_map( 'wp_strip_all_tags', $failure['steps'] );

			$result['failure']   = $failure;
			$result['preflight'] = $diagnostics->get_preflight( $mailer, (array) $options->get_group( $mailer ) );

			return $result;
		}

		$domain_checker = $test_email->get_domain_checker();

		// A check that could not run says nothing about the domain, so it is reported as absent.
		if ( $domain_checker && $domain_checker->is_supported_mailer() && ! $domain_checker->is_unavailable() ) {
			$result['domain_check'] = $this->plain_domain_check( $diagnostics->get_domain_check( $domain_checker ) );
		}

		return $result;
	}

	/**
	 * Reduce markup to plain text, keeping each link target as "text (URL)".
	 *
	 * @since 4.11.0
	 *
	 * @param string $text Text that can carry markup.
	 *
	 * @return string
	 */
	private function to_plain_text( $text ) {

		$text = preg_replace( '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '$2 ($1)', $text );

		return wp_strip_all_tags( (string) $text );
	}

	/**
	 * Reduce every message in a domain check to plain text.
	 *
	 * @since 4.11.0
	 *
	 * @param array $domain_check Domain check in wire shape.
	 *
	 * @return array
	 */
	private function plain_domain_check( array $domain_check ) {

		$domain_check['message'] = $this->to_plain_text( $domain_check['message'] );

		foreach ( $domain_check['checks'] as $key => $check ) {
			if ( is_array( $check ) && isset( $check['message'] ) && is_string( $check['message'] ) ) {
				$domain_check['checks'][ $key ]['message'] = $this->to_plain_text( $check['message'] );
			}
		}

		return $domain_check;
	}
}
