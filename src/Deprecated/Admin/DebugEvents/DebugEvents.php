<?php

namespace WPMailSMTP\Deprecated\Admin\DebugEvents;

/**
 * Deprecated WPMailSMTP\Admin\DebugEvents\DebugEvents methods, kept for backward compatibility.
 *
 * @since 4.11.0
 */
trait DebugEvents {

	/**
	 * Detect debug events retention period constant change.
	 *
	 * @since      3.6.0
	 * @deprecated 4.11.0
	 *
	 * @return void
	 */
	public function detect_debug_events_retention_period_constant_change() {

		_deprecated_function( __METHOD__, '4.11.0' );
	}

	/**
	 * Cancel previous debug events cleanup task if retention period option was changed.
	 *
	 * @since      3.6.0
	 * @deprecated 4.11.0
	 *
	 * @param array $options Currently processed options passed to a filter hook.
	 *
	 * @return array
	 */
	public function maybe_cancel_debug_events_cleanup_task( $options ) {

		_deprecated_function( __METHOD__, '4.11.0' );

		return $options;
	}
}
