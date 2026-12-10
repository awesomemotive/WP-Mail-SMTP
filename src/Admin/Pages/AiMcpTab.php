<?php

namespace WPMailSMTP\Admin\Pages;

use WPMailSMTP\Abilities\AbstractWriteAbility;
use WPMailSMTP\Admin\PageAbstract;
use WPMailSMTP\Helpers\UI;
use WPMailSMTP\Options;
use WPMailSMTP\PartnerPlugins\PartnerPlugin;
use WPMailSMTP\PartnerPlugins\Plugins\WPVibe;
use WPMailSMTP\WP;

/**
 * AI MCP tab: 1-click installs the Vibe AI MCP plugin and surfaces the read-only Abilities API.
 *
 * @since 4.9.0
 */
class AiMcpTab extends PageAbstract {

	/**
	 * The partner plugin this tab is about.
	 *
	 * @since 4.10.0
	 *
	 * @var PartnerPlugin|null
	 */
	private $plugin;

	/**
	 * WPVibe plugin basename on wp.org.
	 *
	 * @since 4.9.0
	 */
	const WPVIBE_BASENAME = WPVibe::BASENAME;

	/**
	 * WPVibe wp.org download URL.
	 *
	 * @since 4.9.0
	 */
	const WPVIBE_DOWNLOAD_URL = WPVibe::DOWNLOAD_URL;

	/**
	 * WPVibe top-level admin page slug.
	 *
	 * @since 4.9.0
	 */
	const WPVIBE_PAGE_SLUG = 'vibe-ai';

	/**
	 * Tab slug.
	 *
	 * @since 4.9.0
	 *
	 * @var string
	 */
	protected $slug = 'ai-mcp';

	/**
	 * Tab display priority.
	 *
	 * @since 4.9.0
	 *
	 * @var int
	 */
	protected $priority = 60;

	/**
	 * Link label of a tab.
	 *
	 * @since 4.9.0
	 *
	 * @return string
	 */
	public function get_label() {

		return esc_html__( 'AI MCP', 'wp-mail-smtp' );
	}

	/**
	 * Title of a tab.
	 *
	 * @since 4.9.0
	 *
	 * @return string
	 */
	public function get_title() {

		return $this->get_label();
	}

	/**
	 * Register tab hooks. Runs only when this tab is the current one.
	 *
	 * @since 4.9.0
	 */
	public function hooks() {

		add_action( 'wp_mail_smtp_admin_area_enqueue_assets', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Enqueue the tab's install/activate script.
	 *
	 * @since 4.9.0
	 */
	public function enqueue_assets() {

		wp_enqueue_script(
			'wp-mail-smtp-ai-mcp',
			wp_mail_smtp()->assets_url . '/js/smtp-ai-mcp' . WP::asset_min() . '.js',
			[ 'jquery', 'wp-mail-smtp-admin' ],
			WPMS_PLUGIN_VER,
			true
		);
	}

	/**
	 * The WPVibe plugin.
	 *
	 * @since 4.10.0
	 *
	 * @return WPVibe
	 */
	private function get_plugin() {

		if ( $this->plugin === null ) {
			$this->plugin = new WPVibe();
		}

		return $this->plugin;
	}

	/**
	 * Resolve the WPVibe install state: not installed, installed but inactive, or active.
	 *
	 * @since 4.9.0
	 *
	 * @return string One of the PartnerPlugin::STATE_* constants.
	 */
	private function get_wpvibe_state() {

		return $this->get_plugin()->get_install_state();
	}

	/**
	 * Output the state-dependent WPVibe CTA button.
	 *
	 * @since 4.9.0
	 *
	 * @param string $state     WPVibe state.
	 * @param string $setup_url WPVibe admin page URL for the active state.
	 */
	private function render_cta_button( $state, $setup_url ) {

		if ( $state === PartnerPlugin::STATE_ACTIVE ) {
			$label = $this->get_plugin()->is_configured()
				? esc_html__( 'Go To WPVibe', 'wp-mail-smtp' )
				: esc_html__( 'Setup AI MCP', 'wp-mail-smtp' );
			?>
			<a
				class="wp-mail-smtp-btn wp-mail-smtp-btn-lg wp-mail-smtp-btn-blueish"
				data-control="set_up_partner_plugin"
				data-prop-plugin="<?php echo esc_attr( $this->get_plugin()->get_slug() ); ?>"
				href="<?php echo esc_url( $setup_url ); ?>"
			><?php echo esc_html( $label ); ?></a>
			<?php

			return;
		}

		$is_installed = $state === PartnerPlugin::STATE_INACTIVE;
		?>
		<button
			type="button"
			class="wp-mail-smtp-btn wp-mail-smtp-btn-lg wp-mail-smtp-btn-orange wp-mail-smtp-ai-mcp-wpvibe-button"
			data-action="<?php echo esc_attr( $is_installed ? 'activate' : 'install' ); ?>"
			data-control="<?php echo esc_attr( $is_installed ? 'activate_partner_plugin' : 'install_partner_plugin' ); ?>"
			data-prop-plugin="<?php echo esc_attr( $this->get_plugin()->get_slug() ); ?>"
			data-plugin="<?php echo esc_attr( $is_installed ? $this->get_plugin()->get_basename() : $this->get_plugin()->get_download_url() ); ?>"
		><?php esc_html_e( 'Connect AI MCP', 'wp-mail-smtp' ); ?></button>
		<?php
	}

	/**
	 * Save the write abilities switch from the tab's toggle.
	 *
	 * @since 4.11.0
	 */
	public static function ajax_save_write_enabled() {

		if ( ! current_user_can( wp_mail_smtp()->get_capability_manage_global_options() ) ) {
			wp_send_json_error( esc_html__( 'You don\'t have the capability to perform this action.', 'wp-mail-smtp' ) );
		}

		$options = Options::init();

		if ( $options->is_const_defined( 'general', 'ai_mcp_write_enabled' ) ) {
			wp_send_json_error( esc_html__( 'This setting is set by a constant and can\'t be changed here.', 'wp-mail-smtp' ) );
		}

		$options->set(
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in Area::process_ajax().
			[ 'general' => [ 'ai_mcp_write_enabled' => (bool) absint( wp_unslash( $_POST['enabled'] ?? 0 ) ) ] ],
			false,
			false
		);

		wp_send_json_success( esc_html__( 'Settings were successfully saved.', 'wp-mail-smtp' ) );
	}

	/**
	 * Description of the write access setting.
	 *
	 * @since 4.11.0
	 *
	 * @return string
	 */
	public static function get_write_access_description() {

		return esc_html__( 'Let AI assistants send test emails, manage logs and change settings. Your API keys and passwords are never shared with them.', 'wp-mail-smtp' );
	}

	/**
	 * Output the write abilities toggle.
	 *
	 * @since 4.11.0
	 */
	private function render_write_toggle() {

		$options         = Options::init();
		$is_write_forced = $options->is_const_defined( 'general', 'ai_mcp_write_enabled' );
		?>
		<div class="wpms:flex wpms:flex-col wpms:items-center wpms:gap-[5px] wpms-reset">
			<div class="wpms:flex wpms:items-center wpms:justify-center wpms:gap-2.5 wpms-reset">
				<?php
				UI::toggle(
					[
						'name'     => 'wp-mail-smtp[general][ai_mcp_write_enabled]',
						'id'       => 'wp-mail-smtp-ai-mcp-write-enabled',
						'class'    => 'js-wp-mail-smtp-ai-mcp-write-toggle',
						'value'    => '1',
						'label'    => [],
						'checked'  => AbstractWriteAbility::is_write_enabled(),
						'disabled' => $is_write_forced,
					]
				);
				?>
				<label for="wp-mail-smtp-ai-mcp-write-enabled" class="wpms:text-[var(--wpms-text-primary,#2c3338)] wpms:text-sm wpms:font-medium wpms:leading-5 wpms-reset">
					<?php esc_html_e( 'Allow MCP write access', 'wp-mail-smtp' ); ?>
				</label>
			</div>

			<?php if ( $is_write_forced ) : ?>
				<p class="wpms:text-center wpms:text-[var(--wpms-text-tertiary,#646970)] wpms:text-xs wpms:font-normal wpms:leading-4 wpms-reset">
					<?php echo wp_kses_post( $options->get_const_set_message( 'WPMS_AI_MCP_WRITE_ENABLED' ) ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Output HTML of the tab.
	 *
	 * @since 4.9.0
	 */
	public function display() {

		$state  = $this->get_wpvibe_state();
		$is_pro = wp_mail_smtp()->is_pro();

		$docs_url = wp_mail_smtp()->get_utm_url(
			'https://wpmailsmtp.com/docs/using-wpmailsmtp-with-ai-assistants/',
			[
				'medium'  => 'ai-mcp',
				'content' => 'Learn more about Abilities API',
			]
		);

		$upgrade_url = wp_mail_smtp()->get_upgrade_link(
			[
				'medium'  => 'ai-mcp',
				'content' => 'Upgrade to Pro',
			]
		);

		// Icon and tile classes are literal so the Tailwind scanner can generate the utilities.
		// Each bullet maps its text to whether it needs Pro.
		$cards = [
			[
				'icon'    => 'wpms:icon-[fa6-solid--list] wpms:text-[var(--wpms-color-utility-yellow-50,#dba617)]',
				'tile'    => 'wpms:bg-[var(--wpms-color-utility-yellow-0,#fcf9e8)]',
				'title'   => esc_html__( 'Email Logs', 'wp-mail-smtp' ),
				'bullets' => [
					esc_html__( 'Browse and filter logged emails by status, mailer, date, recipient', 'wp-mail-smtp' ) => true,
					esc_html__( "Get a single email's full details and content", 'wp-mail-smtp' ) => true,
					esc_html__( 'Resend emails, recheck delivery status, and delete logs', 'wp-mail-smtp' ) => true,
				],
			],
			[
				'icon'    => 'wpms:icon-[fa6-solid--chart-line] wpms:text-[var(--wpms-color-utility-blue-bright-50,#0399ed)]',
				'tile'    => 'wpms:bg-[var(--wpms-color-utility-blue-bright-0,#e5f4fe)]',
				'title'   => esc_html__( 'Stats & Debugging', 'wp-mail-smtp' ),
				'bullets' => [
					esc_html__( 'List recorded send errors and debug entries', 'wp-mail-smtp' ) => false,
					esc_html__( 'See aggregate sending stats for any period or date range', 'wp-mail-smtp' ) => true,
					esc_html__( 'Scope stats to a single mailer and check the success rate', 'wp-mail-smtp' ) => true,
				],
			],
			[
				'icon'    => 'wpms:icon-[fa6-solid--gear] wpms:text-[var(--wpms-color-utility-purple-50,#7a30e2)]',
				'tile'    => 'wpms:bg-[var(--wpms-color-utility-purple-0,#f8f1fe)]',
				'title'   => esc_html__( 'Mailer Settings', 'wp-mail-smtp' ),
				'bullets' => [
					esc_html__( 'Send a test email', 'wp-mail-smtp' ) => false,
					esc_html__( 'Change mailer settings', 'wp-mail-smtp' ) => false,
					esc_html__( 'Manage additional connections and the backup connection', 'wp-mail-smtp' ) => true,
					esc_html__( 'Manage Smart Routing rules and alerts', 'wp-mail-smtp' ) => true,
				],
			],
		];

		?>
		<div class="wpms:w-full wpms:max-w-[700px] wpms:mx-auto wpms:flex wpms:flex-col wpms:items-center wpms:gap-[50px] wpms-reset">
			<div class="wpms:w-full wpms:flex wpms:flex-col wpms:items-center wpms-reset">

				<img
					class="wpms:relative wpms:w-full wpms:object-contain wpms-reset"
					src="<?php echo esc_url( wp_mail_smtp()->assets_url . '/images/ai-mcp/hero-illustration.svg' ); ?>"
					alt=""
					role="presentation"
				>

				<div class="wpms:w-full wpms:rounded-md wpms:shadow-[0px_2px_4px_0px_rgba(0,0,0,0.07)] wpms:outline wpms:outline-1 wpms:outline-offset-[-1px] wpms:outline-[var(--wpms-surface-divider,#dcdcde)] wpms:flex wpms:flex-col wpms:items-start wpms:overflow-hidden wpms-reset">

					<section class="wpms:w-full wpms:px-5 wpms:py-[30px] wpms:bg-[var(--wpms-surface-background-white,#ffffff)] wpms:shadow-[0px_2px_4px_0px_rgba(0,0,0,0.07)] wpms:flex wpms:flex-col wpms:justify-center wpms:items-center wpms:gap-[15px] wpms-reset">
						<p class="wpms:w-full wpms:text-center wpms:text-[var(--wpms-text-tertiary,#646970)] wpms:text-[length:var(--wpms-typography-font-size-12,12px)] wpms:font-medium wpms:uppercase wpms:leading-[17px] wpms-reset">
							<?php esc_html_e( 'WordPress Abilities API + WP Mail SMTP', 'wp-mail-smtp' ); ?>
						</p>
						<h2 class="wpms:w-full wpms:text-center wpms:text-[var(--wpms-text-primary,#2c3338)] wpms:text-2xl wpms:font-medium wpms:leading-[29.30px] wpms-reset">
							<?php esc_html_e( 'Use WP Mail SMTP With Your Favorite AI', 'wp-mail-smtp' ); ?>
						</h2>
						<p class="wpms:w-full wpms:max-w-[506px] wpms:text-center wpms:text-[var(--wpms-text-secondary,#50575e)] wpms:text-base wpms:font-normal wpms:leading-[22px] wpms-reset">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: %s - Abilities API documentation link. */
									__( 'Connect your WordPress site and WP Mail SMTP to AI assistants like Claude, ChatGPT, Cursor, and more. %s', 'wp-mail-smtp' ),
									sprintf(
										'<a href="%1$s" data-control="open_doc" data-prop-doc="abilities_api" target="_blank" rel="noopener noreferrer" class="wpms:text-[var(--wpms-text-link,#056aab)] wpms:underline">%2$s</a>',
										esc_url( $docs_url ),
										esc_html__( 'Learn more about Abilities API', 'wp-mail-smtp' )
									)
								),
								[
									'a' => [
										'href'          => [],
										'target'        => [],
										'rel'           => [],
										'class'         => [],
										'data-control'  => [],
										'data-prop-doc' => [],
									],
								]
							);
							?>
						</p>

						<?php if ( $state === PartnerPlugin::STATE_ACTIVE ) : ?>
							<?php $this->render_write_toggle(); ?>
						<?php endif; ?>

						<?php $this->render_cta_button( $state, $this->get_plugin()->get_setup_url() ); ?>

						<?php if ( $state !== PartnerPlugin::STATE_ACTIVE ) : ?>
							<p class="wpms:text-center wpms:text-[var(--wpms-text-icon,#a7aaad)] wpms:text-xs wpms:font-normal wpms:leading-4 wpms-reset">
								<?php
								echo wp_kses(
									sprintf(
										/* translators: %s - WPVibe.ai link. */
										__( 'Connecting AI MCP will install and activate our free sister plugin %s', 'wp-mail-smtp' ),
										sprintf(
											'<a href="%s" target="_blank" rel="noopener noreferrer" class="wpms:text-[var(--wpms-text-icon,#a7aaad)] wpms:underline">WPVibe.ai</a>',
											esc_url( 'https://wpvibe.ai/?utm_source=wpmailsmtpplugin&utm_medium=link&utm_campaign=ai-mcp-page' )
										)
									),
									[
										'a' => [
											'href'   => [],
											'target' => [],
											'rel'    => [],
											'class'  => [],
										],
									]
								);
								?>
							</p>
						<?php endif; ?>
					</section>

					<section class="wpms:w-full wpms:px-5 wpms:py-[30px] wpms:bg-[var(--wpms-surface-background-light,#f7f7f7)] wpms:flex wpms:flex-col wpms:justify-center wpms:items-center wpms:gap-[25px] wpms-reset">
						<div class="wpms:w-full wpms:flex wpms:flex-col wpms:items-center wpms:gap-2.5 wpms-reset">
							<h3 class="wpms:w-full wpms:text-center wpms:text-[var(--wpms-text-primary,#2c3338)] wpms:text-base wpms:font-medium wpms:leading-5 wpms-reset">
								<?php esc_html_e( 'Everything WP Mail SMTP Can Do With AI', 'wp-mail-smtp' ); ?>
							</h3>

							<?php if ( ! $is_pro ) : ?>
								<p class="wpms:w-full wpms:text-center wpms:text-[var(--wpms-text-tertiary,#646970)] wpms:text-xs wpms:leading-[16.8px] wpms-reset">
									<?php esc_html_e( 'Get the most out of AI MCP by upgrading to Pro and unlocking all of its abilities.', 'wp-mail-smtp' ); ?>
									<a
										href="<?php echo esc_url( $upgrade_url ); ?>"
										target="_blank"
										rel="noopener noreferrer"
										class="wpms:text-[var(--wpms-text-link,#056aab)] wpms:font-medium wpms:underline wpms-reset"
									><?php esc_html_e( 'Upgrade to Pro', 'wp-mail-smtp' ); ?></a>
								</p>
							<?php endif; ?>
						</div>

						<div class="wpms:self-stretch wpms:grid wpms:grid-cols-3 wpms:items-start wpms:gap-[15px] wpms:max-tablet:grid-cols-1 wpms-reset">
							<?php foreach ( $cards as $card ) : ?>
								<article class="wpms:flex-1 wpms:self-stretch wpms:p-[15px] wpms:bg-[var(--wpms-surface-background-white,#ffffff)] wpms:rounded-md wpms:outline wpms:outline-1 wpms:outline-offset-[-1px] wpms:outline-[var(--wpms-surface-divider,#dcdcde)] wpms:flex wpms:flex-col wpms:items-end wpms:gap-2.5 wpms:overflow-hidden wpms-reset">
									<header class="wpms:self-stretch wpms:flex wpms:justify-between wpms:items-center wpms:gap-2.5 wpms-reset">
										<h4 class="wpms:flex wpms:items-center wpms:gap-2.5 wpms:text-[var(--wpms-text-primary,#2c3338)] wpms:text-sm wpms:font-medium wpms:leading-[17.09px] wpms-reset">
											<?php echo esc_html( $card['title'] ); ?>
										</h4>
										<span class="wpms:size-8 wpms:shrink-0 wpms:flex wpms:items-center wpms:justify-center wpms:rounded-sm wpms:overflow-hidden <?php echo esc_attr( $card['tile'] ); ?> wpms-reset" aria-hidden="true">
											<span class="wpms:size-4 <?php echo esc_attr( $card['icon'] ); ?> wpms-reset"></span>
										</span>
									</header>

									<ul class="wpms:self-stretch wpms:flex wpms:flex-col wpms:items-start wpms:gap-2.5 wpms-reset">
										<?php foreach ( $card['bullets'] as $bullet => $is_pro_bullet ) : ?>
											<?php $this->render_card_bullet( $bullet, $is_pro_bullet && ! $is_pro ); ?>
										<?php endforeach; ?>
									</ul>
								</article>
							<?php endforeach; ?>
						</div>

					</section>

				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one ability card bullet, with a lock in place of the check when it needs Pro.
	 *
	 * @since 4.11.0
	 *
	 * @param string $text      Bullet text, already escaped at definition.
	 * @param bool   $is_locked Whether the bullet needs Pro on this site.
	 */
	private function render_card_bullet( string $text, bool $is_locked ) {

		?>
		<li class="wpms:self-stretch wpms:flex wpms:items-start wpms:gap-[5px] wpms-reset">
			<span class="wpms:w-[11px] wpms:pt-[3px] wpms:shrink-0 wpms:flex wpms:flex-col wpms:justify-center wpms:items-center wpms:gap-2.5 wpms-reset" aria-hidden="true">
				<?php if ( $is_locked ) : ?>
					<span class="wpms:size-3 wpms:icon-[fa6-solid--lock] wpms:text-[var(--wpms-text-icon,#a7aaad)] wpms-reset"></span>
				<?php else : ?>
					<span class="wpms:size-3 wpms:icon-[fa6-solid--check] wpms:text-[var(--wpms-text-success,#008a20)] wpms-reset"></span>
				<?php endif; ?>
			</span>
			<span class="wpms:flex-1 wpms:text-[var(--wpms-text-tertiary,#646970)] wpms:text-xs wpms:font-normal wpms:leading-[16.8px] wpms-reset">
				<?php echo esc_html( $text ); ?>
				<?php if ( $is_locked ) : ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Pro feature', 'wp-mail-smtp' ); ?></span>
				<?php endif; ?>
			</span>
		</li>
		<?php
	}
}
