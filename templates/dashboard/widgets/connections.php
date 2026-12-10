<?php
/**
 * Connections widget body.
 *
 * @since 4.10.0
 *
 * @var array  $groups      Row groups: id, label, rows (each: icon_html, title, subtitle, status, action, locked).
 * @var string $cta_label   Trailing action label.
 * @var string $cta_url     Trailing action URL.
 * @var string $cta_control Trailing action id for click attribution.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( $groups as $group ) {
	wp_mail_smtp_render(
		'dashboard/widget-row-group',
		[
			'id'      => $group['id'] ?? '',
			'feature' => $group['feature'] ?? '',
			'label'   => $group['label'],
			'rows'    => $group['rows'],
		],
		true
	);
}
?>
<p class="wpms-dashboard-connections__action">
	<a href="<?php echo esc_url( $cta_url ); ?>" class="wp-mail-smtp-btn wp-mail-smtp-btn-md wp-mail-smtp-btn-grey"<?php echo empty( $cta_control ) ? '' : ' data-control="' . esc_attr( $cta_control ) . '"'; ?>>
		<?php echo esc_html( $cta_label ); ?>
	</a>
</p>
