<?php
/**
 * Tabbed Tools page.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools page, starting with the system report.
 *
 * @since 3.4.0
 */
final class Custom_Permalinks_Tools_Page {
	/**
	 * Menu slug.
	 *
	 * @var string
	 */
	const SLUG = 'custom-permalinks-tools';

	/**
	 * Capability needed, since the report shows site details.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Action and nonce for downloading the report.
	 *
	 * @var string
	 */
	const DOWNLOAD_ACTION = 'custom_permalinks_system_report';

	/**
	 * Register the download handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( __CLASS__, 'download' ) );
	}

	/**
	 * Get the tabs, keyed by slug.
	 *
	 * @return string[] Tab labels.
	 */
	private static function tabs() {
		return array(
			'system-report' => __( 'System report', 'custom-permalinks' ),
		);
	}

	/**
	 * Load the copy button script on the page.
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_register_script( 'custom-permalinks-tools', false, array(), CUSTOM_PERMALINKS_VERSION, true );
		wp_enqueue_script( 'custom-permalinks-tools' );
		wp_add_inline_script(
			'custom-permalinks-tools',
			"document.addEventListener('DOMContentLoaded',function(){var h=document.getElementById('cp-hide-urls'),b=document.getElementById('cp-copy-report'),s=document.getElementById('cp-copy-status');" .
			"function current(){return document.getElementById(h&&h.checked?'cp-report-hidden':'cp-report-full');}" .
			"if(h){h.addEventListener('change',function(){document.getElementById('cp-report-full').hidden=h.checked;document.getElementById('cp-report-hidden').hidden=!h.checked;var d=document.getElementById('cp-download-report');if(d){d.href=d.getAttribute(h.checked?'data-hidden-href':'data-full-href');}});}" .
			"if(b){b.addEventListener('click',function(){var t=current();t.select();var done=function(){s.textContent=s.getAttribute('data-copied');};if(navigator.clipboard){navigator.clipboard.writeText(t.value).then(done,function(){document.execCommand('copy');done();});}else{document.execCommand('copy');done();}});}});"
		);
	}

	/**
	 * Print the page.
	 *
	 * @return void
	 */
	public static function output() {
		$tabs    = self::tabs();
		$current = array_key_first( $tabs );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Custom Permalinks Tools', 'custom-permalinks' ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Tools sections', 'custom-permalinks' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $slug, admin_url( 'admin.php?page=' . self::SLUG ) ) ); ?>" class="nav-tab <?php echo $slug === $current ? 'nav-tab-active' : ''; ?>" <?php echo $slug === $current ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php self::system_report_tab(); ?>
		</div>
		<?php
	}

	/**
	 * Print the System report tab.
	 *
	 * @return void
	 */
	private static function system_report_tab() {
		$sections = Custom_Permalinks_Diagnostics::sections();
		$download = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD_ACTION ), self::DOWNLOAD_ACTION );
		?>
		<p>
			<?php esc_html_e( 'If you ask for help, copy this report into your support request or GitHub issue. It lists your WordPress, server, plugin and theme details and the Custom Permalinks settings.', 'custom-permalinks' ); ?>
		</p>
		<p>
			<?php esc_html_e( 'It never includes user accounts, email addresses, post content or visitor details. Tick the box below to hide your site\'s address too.', 'custom-permalinks' ); ?>
		</p>

		<p>
			<label>
				<input type="checkbox" id="cp-hide-urls" />
				<?php esc_html_e( 'Hide my site\'s address', 'custom-permalinks' ); ?>
			</label>
		</p>

		<label for="cp-report-full" class="screen-reader-text"><?php esc_html_e( 'System report', 'custom-permalinks' ); ?></label>
		<textarea id="cp-report-full" class="large-text code" rows="14" readonly><?php echo esc_textarea( Custom_Permalinks_Diagnostics::to_text( $sections ) ); ?></textarea>
		<textarea id="cp-report-hidden" class="large-text code" rows="14" readonly hidden aria-label="<?php esc_attr_e( 'System report with the site address hidden', 'custom-permalinks' ); ?>"><?php echo esc_textarea( Custom_Permalinks_Diagnostics::to_text( $sections, true ) ); ?></textarea>

		<p>
			<button type="button" class="button button-primary" id="cp-copy-report"><?php esc_html_e( 'Copy for support', 'custom-permalinks' ); ?></button>
			<a class="button" id="cp-download-report" href="<?php echo esc_url( $download ); ?>" data-full-href="<?php echo esc_url( $download ); ?>" data-hidden-href="<?php echo esc_url( add_query_arg( 'hide_urls', '1', $download ) ); ?>"><?php esc_html_e( 'Download as text file', 'custom-permalinks' ); ?></a>
			<span id="cp-copy-status" role="status" data-copied="<?php esc_attr_e( 'Copied.', 'custom-permalinks' ); ?>"></span>
		</p>

		<?php foreach ( $sections as $id => $section ) : ?>
			<h2><?php echo esc_html( $section['label'] ); ?></h2>
			<table class="widefat striped" id="<?php echo esc_attr( 'cp-report-' . $id ); ?>">
				<tbody>
					<?php foreach ( $section['fields'] as $field ) : ?>
						<tr>
							<th scope="row" style="width: 30%;"><?php echo esc_html( $field['label'] ); ?></th>
							<td><?php echo esc_html( $field['value'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Send the report as a text file.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to download the system report.', 'custom-permalinks' ), 403 );
		}

		check_admin_referer( self::DOWNLOAD_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked by check_admin_referer() above.
		$hide_urls = ! empty( $_GET['hide_urls'] );
		$report    = Custom_Permalinks_Diagnostics::to_text( Custom_Permalinks_Diagnostics::sections(), $hide_urls );

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="custom-permalinks-system-report.txt"' );

		echo $report; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text download.
		exit;
	}
}
