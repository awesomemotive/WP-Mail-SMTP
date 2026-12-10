<?php

namespace WPMailSMTP\TestEmail;

use Throwable;
use WPMailSMTP\Admin\DomainChecker;
use WPMailSMTP\Admin\EmailSendingErrors\EmailSendingErrors;
use WPMailSMTP\EmailSendingDebug;
use WPMailSMTP\Providers\Preflight\Code as PreflightCode;
use WPMailSMTP\Providers\Preflight\Finding as PreflightFinding;
use WPMailSMTP\Providers\Preflight\PreflightInterface;

/**
 * Shapes what is known about a test email send into plain arrays.
 *
 * @since 4.11.0
 */
class SendDiagnostics {

	/**
	 * Reduce the failure record left by the send that just ran on a connection to the wire shape.
	 *
	 * @since 4.11.0
	 *
	 * @param string $connection_id Connection ID.
	 *
	 * @return array
	 */
	public function get_failure( $connection_id ) {

		$record = EmailSendingDebug::get( $connection_id );

		$failure = [
			'error_key'      => '',
			'error_code'     => '',
			'error_message'  => '',
			'error_log_html' => '',
			'steps'          => [],
		];

		if ( empty( $record ) ) {
			return $failure;
		}

		foreach ( [ 'error_key', 'error_code', 'error_message' ] as $field ) {
			if ( isset( $record[ $field ] ) ) {
				$failure[ $field ] = (string) $record[ $field ];
			}
		}

		$errors = new EmailSendingErrors();
		$info   = $errors->get_local_failure_info( $record );

		// `steps` is on every registry entry and on the generic fallback bundle.
		$failure['error_log_html'] = $errors->build_error_log( $record );
		$failure['steps']          = array_values( (array) $info['steps'] );

		return $failure;
	}

	/**
	 * Probe the saved configuration behind a send that just failed.
	 *
	 * @since 4.11.0
	 *
	 * @param string $mailer Mailer slug.
	 * @param array  $config The mailer's own settings group.
	 *
	 * @return array|null Null when the mailer has nothing to probe.
	 */
	public function get_preflight( $mailer, $config ) {

		$preflight = wp_mail_smtp()->get_providers()->get_preflight( $mailer );

		if ( ! $preflight instanceof PreflightInterface ) {
			return null;
		}

		return [
			'findings' => $this->run_preflight( $preflight, $config ),
			'checked'  => true,
		];
	}

	/**
	 * Run one mailer's probe, reducing a provider bug to an inconclusive finding.
	 *
	 * @since 4.11.0
	 *
	 * @param PreflightInterface $preflight The mailer's probe.
	 * @param array              $config    The mailer's own settings group.
	 *
	 * @return array Findings in wire shape.
	 */
	public function run_preflight( $preflight, $config ) {

		try {
			return $preflight->run( $config )->to_array();
		} catch ( Throwable $exception ) {
			// A provider bug must not cost the caller the rest of the report.
			return [ ( new PreflightFinding( PreflightCode::UNEXPECTED_RESPONSE, null, PreflightFinding::INCONCLUSIVE ) )->to_array() ];
		}
	}

	/**
	 * Reduce the Domain Checker API results, a json_decode() of a remote body, to the
	 * three keys the clients index into.
	 *
	 * @since 4.11.0
	 *
	 * @param DomainChecker $domain_checker Domain checker that has run.
	 *
	 * @return array
	 */
	public function get_domain_check( $domain_checker ) {

		$results = (array) $domain_checker->get_results();

		return [
			'success' => ! empty( $results['success'] ),
			'message' => isset( $results['message'] ) ? (string) $results['message'] : '',
			'checks'  => ! empty( $results['checks'] ) ? array_values( (array) $results['checks'] ) : [],
		];
	}
}
