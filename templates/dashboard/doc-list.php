<?php
/**
 * Dashboard shared documentation list, each row rendered by the `doc-link` partial.
 *
 * @since 4.10.0
 *
 * @var array $links Documentation links: each item has `label` and `url`, and optionally `id` (sent as the `doc` property), `feature` and `control`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<ul class="wpms-dashboard-doc-list">
	<?php foreach ( $links as $doc_link ) : ?>
		<?php
		// Filtered data: skip items without a URL or label.
		if ( empty( $doc_link['url'] ) || empty( $doc_link['label'] ) ) {
			continue;
		}
		?>
		<li<?php echo empty( $doc_link['id'] ) ? '' : ' data-prop-doc="' . esc_attr( $doc_link['id'] ) . '"'; ?><?php echo empty( $doc_link['feature'] ) ? '' : ' data-prop-feature="' . esc_attr( $doc_link['feature'] ) . '"'; ?>>
			<?php
			wp_mail_smtp_render( 'dashboard/doc-link', $doc_link, true );
			?>
		</li>
	<?php endforeach; ?>
</ul>
