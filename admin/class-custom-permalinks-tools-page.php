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
			'url-tester'    => __( 'URL tester', 'custom-permalinks' ),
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
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the tab.
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = array_key_first( $tabs );
		}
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

			<?php
			if ( 'system-report' === $current ) {
				self::system_report_tab();
			} else {
				self::url_tester_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Print the URL tester tab.
	 *
	 * @return void
	 */
	private static function url_tester_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only lookup.
		$url = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : '';
		?>
		<p>
			<?php esc_html_e( 'Enter a URL on this site to see which post or term Custom Permalinks matches, and whether it redirects. Nothing is changed.', 'custom-permalinks' ); ?>
		</p>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
			<input type="hidden" name="tab" value="url-tester" />
			<label for="cp-test-url" class="screen-reader-text"><?php esc_html_e( 'URL to test', 'custom-permalinks' ); ?></label>
			<input type="url" id="cp-test-url" name="url" class="regular-text code" value="<?php echo esc_attr( $url ); ?>" placeholder="<?php echo esc_attr( home_url( '/sample-page/' ) ); ?>" required />
			<?php submit_button( __( 'Test URL', 'custom-permalinks' ), 'primary', '', false ); ?>
		</form>
		<?php
		if ( '' === $url ) {
			return;
		}

		$rows = self::url_test_rows( $url, Custom_Permalinks_Frontend::test_url( $url ) );
		?>
		<h2><?php esc_html_e( 'Result', 'custom-permalinks' ); ?></h2>
		<table class="widefat striped" id="cp-url-test-result">
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row" style="width: 30%;"><?php echo esc_html( $row['label'] ); ?></th>
						<td>
							<?php echo esc_html( $row['value'] ); ?>
							<?php if ( ! empty( $row['link'] ) ) : ?>
								<a href="<?php echo esc_url( $row['link'] ); ?>"><?php esc_html_e( 'Edit', 'custom-permalinks' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php
		$lines = array( '### Custom Permalinks URL test' );
		foreach ( $rows as $row ) {
			$lines[] = $row['label'] . ': ' . $row['value'];
		}
		?>
		<p>
			<label for="cp-report-full" class="screen-reader-text"><?php esc_html_e( 'URL test result', 'custom-permalinks' ); ?></label>
			<textarea id="cp-report-full" class="large-text code" rows="8" readonly><?php echo esc_textarea( '```' . "\n" . implode( "\n", $lines ) . "\n" . '```' ); ?></textarea>
		</p>
		<p>
			<button type="button" class="button" id="cp-copy-report"><?php esc_html_e( 'Copy result', 'custom-permalinks' ); ?></button>
			<span id="cp-copy-status" role="status" data-copied="<?php esc_attr_e( 'Copied.', 'custom-permalinks' ); ?>"></span>
		</p>
		<?php
	}

	/**
	 * Turn a URL test into rows for the table and the copied text.
	 *
	 * @param string $url    Tested URL.
	 * @param array  $result Result of `Custom_Permalinks_Frontend::test_url()`.
	 *
	 * @return array[] Rows with `label`, `value` and an optional `link`.
	 */
	public static function url_test_rows( $url, $result ) {
		$rows = array(
			array(
				'label' => __( 'URL', 'custom-permalinks' ),
				'value' => $url,
			),
		);

		if ( 'other_site' === $result['error'] ) {
			$rows[] = array(
				'label' => __( 'Result', 'custom-permalinks' ),
				'value' => __( 'This URL is on another site. Enter a URL on this site.', 'custom-permalinks' ),
			);

			return $rows;
		}

		$rows[] = array(
			'label' => __( 'Path checked', 'custom-permalinks' ),
			'value' => '' === $result['path'] ? '/' : $result['path'],
		);

		if ( $result['paged'] ) {
			$rows[] = array(
				'label' => __( 'Page number', 'custom-permalinks' ),
				/* translators: %d: page number. */
				'value' => sprintf( __( 'Page %d, removed before matching and passed to WordPress', 'custom-permalinks' ), $result['paged'] ),
			);
		}

		if ( '' === $result['path'] ) {
			$rows[] = array(
				'label' => __( 'Result', 'custom-permalinks' ),
				'value' => __( 'This is the home page, which WordPress handles.', 'custom-permalinks' ),
			);

			return $rows;
		}

		if ( $result['ignored'] ) {
			$rows[] = array(
				'label' => __( 'Result', 'custom-permalinks' ),
				'value' => __( 'Skipped: the custom_permalinks_request_ignore filter tells the plugin to ignore this URL.', 'custom-permalinks' ),
			);

			return $rows;
		}

		$match = $result['match'];
		if ( $match ) {
			$object = $match['object'];
			if ( 'post' === $object['type'] ) {
				$post_type = get_post_type_object( (string) get_post_type( $object['id'] ) );
				$value     = sprintf(
					/* translators: 1: post type, 2: post ID, 3: title, 4: status. */
					__( '%1$s #%2$d “%3$s” (%4$s)', 'custom-permalinks' ),
					$post_type ? $post_type->labels->singular_name : __( 'Post', 'custom-permalinks' ),
					$object['id'],
					get_the_title( $object['id'] ),
					$object['status']
				);
				$link = get_edit_post_link( $object['id'], 'raw' );
			} else {
				$term     = get_term( $object['id'] );
				$taxonomy = $term instanceof WP_Term ? get_taxonomy( $term->taxonomy ) : null;
				$value    = sprintf(
					/* translators: 1: taxonomy, 2: term ID, 3: term name. */
					__( '%1$s #%2$d “%3$s”', 'custom-permalinks' ),
					$taxonomy ? $taxonomy->labels->singular_name : __( 'Term', 'custom-permalinks' ),
					$object['id'],
					$term instanceof WP_Term ? $term->name : ''
				);
				$link = $term instanceof WP_Term ? get_edit_term_link( $term ) : '';
			}

			$rows[] = array(
				'label' => __( 'Matched', 'custom-permalinks' ),
				'value' => $value,
				'link'  => $link,
			);
			$rows[] = array(
				'label' => __( 'Custom permalink', 'custom-permalinks' ),
				'value' => $match['found_permalink'],
			);
			$rows[] = array(
				'label' => __( 'How it matched', 'custom-permalinks' ),
				'value' => $match['exact']
					? __( 'The whole URL is the custom permalink.', 'custom-permalinks' )
					: __( 'The URL starts with the custom permalink and continues, e.g. an endpoint such as /amp/.', 'custom-permalinks' ),
			);
			$rows[] = array(
				'label' => __( 'Loads as', 'custom-permalinks' ),
				'value' => '/' . ltrim( $match['original_url'], '/' ),
			);
		} else {
			$rows[] = array(
				'label' => __( 'Matched', 'custom-permalinks' ),
				'value' => $result['native_id']
					/* translators: %d: post ID. */
					? sprintf( __( 'No custom permalink. WordPress loads post #%d from this URL.', 'custom-permalinks' ), $result['native_id'] )
					: __( 'No custom permalink. WordPress handles this URL itself (it may be an archive, or not found).', 'custom-permalinks' ),
				'link'  => $result['native_id'] ? get_edit_post_link( $result['native_id'], 'raw' ) : '',
			);
		}

		$reasons = array(
			'trailing_slash' => __( 'it differs from the custom permalink only by the trailing slash', 'custom-permalinks' ),
			'original'       => __( 'it is the post\'s original WordPress URL, which redirects to its custom permalink', 'custom-permalinks' ),
			'old_permalink'  => __( 'it is an old custom permalink, which redirects to the current URL', 'custom-permalinks' ),
		);
		if ( $result['redirect'] ) {
			$redirect = sprintf(
				/* translators: 1: URL, 2: reason. */
				__( '301 to %1$s, because %2$s.', 'custom-permalinks' ),
				$result['redirect'],
				$reasons[ $result['reason'] ]
			);
		} elseif ( $result['avoided'] ) {
			$redirect = __( 'None: a redirect would apply, but the custom_permalinks_avoid_redirect filter stops it.', 'custom-permalinks' );
		} else {
			$redirect = __( 'None.', 'custom-permalinks' );
		}

		$rows[] = array(
			'label' => __( 'Redirect', 'custom-permalinks' ),
			'value' => $redirect,
		);

		if ( $result['duplicates'] ) {
			$rows[] = array(
				'label' => __( 'Conflicts', 'custom-permalinks' ),
				/* translators: %s: comma-separated post IDs. */
				'value' => sprintf( __( 'Also used by post IDs %s. Only one of them can be reached at this URL.', 'custom-permalinks' ), implode( ', ', $result['duplicates'] ) ),
			);
		}

		return $rows;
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
