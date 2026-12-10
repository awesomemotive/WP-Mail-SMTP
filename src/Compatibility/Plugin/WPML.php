<?php

namespace WPMailSMTP\Compatibility\Plugin;

use SitePress;
use WPMailSMTP\ConnectionInterface;
use WPMailSMTP\Queue\Email;

/**
 * WPML compatibility plugin.
 *
 * @since 4.6.0
 */
class WPML extends PluginAbstract {

	/**
	 * Class constructor.
	 *
	 * @since 4.6.0
	 */
	public function __construct() { // phpcs:ignore WPForms.PHP.HooksMethod.InvalidPlaceForAddingHooks

		add_action( 'wpml_loaded', [ $this, 'load' ], PHP_INT_MAX );
	}

	/**
	 * Get plugin name.
	 *
	 * @since 4.6.0
	 *
	 * @return string
	 */
	public static function get_name() {

		return 'WPML Multilingual CMS';
	}

	/**
	 * Get plugin path.
	 *
	 * @since 4.6.0
	 *
	 * @return string
	 */
	public static function get_path() {

		return 'sitepress-multilingual-cms/sitepress.php';
	}

	/**
	 * Execute after the WPML plugin is loaded.
	 *
	 * @param SitePress $wpml The WPML instance.
	 *
	 * @since 4.6.0
	 */
	public function load( $wpml = null ) { // phpcs:ignore WPForms.PHP.HooksMethod.InvalidPlaceForAddingHooks

		add_filter( 'wp_mail_smtp_processor_filter_mail_from_name', [ $this, 'translate_from_name' ], 10, 2 );
		add_filter( 'wp_mail_smtp_queue_enqueue_email_connection_data', [ $this, 'store_queued_email_language' ] );
		add_action( 'wp_mail_smtp_queue_send_email_before', [ $this, 'switch_to_queued_email_language' ] );
		add_action( 'wp_mail_smtp_queue_send_email_after', [ $this, 'restore_language_after_queued_email' ] );

		if (
			! $wpml instanceof SitePress ||
			! method_exists( $wpml, 'get_setting' ) ||
			! defined( 'WPML_LANGUAGE_NEGOTIATION_TYPE_DOMAIN' ) ||
			WPML_LANGUAGE_NEGOTIATION_TYPE_DOMAIN !== (int) $wpml->get_setting( 'language_negotiation_type' )
		) {
			return;
		}

		// Use unfiltered site URL for multidomain setup.
		add_filter( 'wp_mail_smtp_wp_get_site_url_unfiltered', '__return_true' );
	}

	/**
	 * Translate the From Name into the current language.
	 *
	 * @since 4.11.0
	 *
	 * @param string              $name       From Name from the connection settings.
	 * @param ConnectionInterface $connection The connection that sends the email.
	 *
	 * @return string
	 */
	public function translate_from_name( $name, $connection ) {

		// Only the primary connection From Name is registered in wpml-config.xml. Constants stay as defined.
		if ( ! $connection->is_primary() || $connection->get_options()->is_const_defined( 'mail', 'from_name' ) ) {
			return $name;
		}

		// The options are read before WPML sets the request language, so look the translation up now.
		return apply_filters( 'wpml_translate_single_string', $name, 'admin_texts_wp_mail_smtp', '[wp_mail_smtp][mail]from_name' ); // phpcs:ignore WPForms.Comments.PHPDocHooks.RequiredHookDocumentation, WPForms.PHP.ValidateHooks.InvalidHookName
	}

	/**
	 * Store the current language with a queued email.
	 *
	 * @since 4.11.0
	 *
	 * @param array $connection_data Connection data stored with the queued email.
	 *
	 * @return array
	 */
	public function store_queued_email_language( $connection_data ) {

		$connection_data['wpml_language'] = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WPForms.Comments.PHPDocHooks.RequiredHookDocumentation, WPForms.PHP.ValidateHooks.InvalidHookName

		return $connection_data;
	}

	/**
	 * Switch to the language a queued email was queued in.
	 *
	 * @since 4.11.0
	 *
	 * @param Email $email The queued email.
	 */
	public function switch_to_queued_email_language( $email ) {

		$language = $email->get_connection_data()['wpml_language'] ?? null;

		// The send task runs in the default language.
		if ( ! empty( $language ) ) {
			do_action( 'wpml_switch_language', $language ); // phpcs:ignore WPForms.Comments.PHPDocHooks.RequiredHookDocumentation, WPForms.PHP.ValidateHooks.InvalidHookName
		}
	}

	/**
	 * Switch back to the default language after a queued email is sent.
	 *
	 * @since 4.11.0
	 *
	 * @param Email $email The queued email.
	 */
	public function restore_language_after_queued_email( $email ) {

		if ( ! empty( $email->get_connection_data()['wpml_language'] ) ) {
			do_action( 'wpml_switch_language', null ); // phpcs:ignore WPForms.Comments.PHPDocHooks.RequiredHookDocumentation, WPForms.PHP.ValidateHooks.InvalidHookName
		}
	}
}
