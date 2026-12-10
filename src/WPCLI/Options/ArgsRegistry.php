<?php

namespace WPMailSMTP\WPCLI\Options;

use WP_CLI;
use WPMailSMTP\Settings\ArgsRegistry as SettingsArgsRegistry;

/**
 * WP-CLI settings registry over a fixed list of args.
 *
 * @since 4.11.0
 */
class ArgsRegistry extends SettingsArgsRegistry {

	/**
	 * Fail on assoc args that match no flag in this registry, so a typo
	 * is not silently dropped.
	 *
	 * @since 4.11.0
	 *
	 * @param array $assoc_args WP-CLI assoc args.
	 *
	 * @return void
	 */
	public function reject_unknown( array $assoc_args ) {

		$unknown = [];

		foreach ( array_keys( $assoc_args ) as $key ) {
			$flag = substr( $key, -5 ) === '-file' ? substr( $key, 0, -5 ) : $key;

			if ( $this->find( $flag ) === null ) {
				$unknown[] = '--' . $key;
			}
		}

		if ( ! empty( $unknown ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s is a comma-separated list of CLI flags (e.g. --smtp.hots). Flags are not translated. */
					__( 'Unknown flags: %s', 'wp-mail-smtp' ),
					implode( ', ', $unknown )
				)
			);
		}
	}
}
