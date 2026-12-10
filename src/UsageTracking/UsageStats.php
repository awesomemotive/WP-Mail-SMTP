<?php

namespace WPMailSMTP\UsageTracking;

/**
 * Lifetime usage counters and stamps, kept on the site and reported with every usage ping.
 *
 * @since 4.11.0
 */
class UsageStats {

	/**
	 * Option holding every group of counters.
	 *
	 * @since 4.11.0
	 */
	const OPTION = 'wp_mail_smtp_usage_stats';

	/**
	 * Get one group of counters.
	 *
	 * @since 4.11.0
	 *
	 * @param string $group Group name.
	 *
	 * @return array Empty for a group never written.
	 */
	public function get_group( $group ) {

		$stats = get_option( self::OPTION, [] );

		return is_array( $stats ) && is_array( $stats[ $group ] ?? null ) ? $stats[ $group ] : [];
	}

	/**
	 * Replace one group of counters.
	 *
	 * @since 4.11.0
	 *
	 * @param string $group Group name.
	 * @param array  $data  The group's new values.
	 */
	public function update_group( $group, $data ) {

		$stats = get_option( self::OPTION, [] );

		if ( ! is_array( $stats ) ) {
			$stats = [];
		}

		$stats[ $group ] = $data;

		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Count one occurrence: add one to `count`, stamp `last`, and `first` when unset.
	 *
	 * @since 4.11.0
	 *
	 * @param string $group Group name.
	 * @param string $name  A fixed id to add to the group's sorted `names` list.
	 */
	public function count( $group, $name = '' ) {

		$data = $this->get_group( $group );
		$now  = time();

		$data['count'] = (int) ( $data['count'] ?? 0 ) + 1;
		$data['first'] = empty( $data['first'] ) ? $now : (int) $data['first'];
		$data['last']  = $now;

		if ( ! empty( $name ) ) {
			$names   = isset( $data['names'] ) && is_array( $data['names'] ) ? $data['names'] : [];
			$names[] = $name;
			$names   = array_values( array_unique( $names ) );

			sort( $names );

			$data['names'] = $names;
		}

		$this->update_group( $group, $data );
	}
}
