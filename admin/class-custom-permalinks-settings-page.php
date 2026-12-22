<?php
/**
 * Tabbed Settings page.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page with General and Post Types tabs.
 *
 * @since 3.4.0
 */
final class Custom_Permalinks_Settings_Page {
	/**
	 * Menu slug of the Settings page.
	 *
	 * @var string
	 */
	const SLUG = 'custom-permalinks-settings';

	/**
	 * Menu slug of the old Post Types Settings page.
	 *
	 * @var string
	 */
	const OLD_SLUG = 'custom-permalinks-post-settings';

	/**
	 * Get the tabs, keyed by slug.
	 *
	 * @return string[] Tab labels.
	 */
	private static function tabs() {
		return array(
			'general'    => __( 'General', 'custom-permalinks' ),
			'post-types' => __( 'Post Types', 'custom-permalinks' ),
		);
	}

	/**
	 * Get the URL of a tab.
	 *
	 * @param string $tab Tab slug.
	 *
	 * @return string Tab URL.
	 */
	public static function url( $tab = 'general' ) {
		return add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Send the old Post Types Settings address to its tab.
	 *
	 * @return void
	 */
	public static function redirect_old_slug() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		if ( isset( $_GET['page'] ) && self::OLD_SLUG === $_GET['page'] ) {
			wp_safe_redirect( self::url( 'post-types' ) );
			exit;
		}
	}

	/**
	 * Print the page.
	 *
	 * @return void
	 */
	public static function output() {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the tab.
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = 'general';
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Custom Permalinks Settings', 'custom-permalinks' ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'custom-permalinks' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="nav-tab <?php echo $slug === $current ? 'nav-tab-active' : ''; ?>" <?php echo $slug === $current ? 'aria-current="page"' : ''; ?>>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'post-types' === $current ) {
				new Custom_Permalinks_Post_Types_Settings();
			} else {
				self::general_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Save and print the General tab.
	 *
	 * @return void
	 */
	private static function general_tab() {
		$nonce_action = 'custom-permalinks_general_settings';
		$nonce_name   = '_custom-permalinks_general_settings';
		$notice       = '';

		if ( isset( $_POST[ $nonce_name ] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $nonce_name ] ) ), $nonce_action )
			&& current_user_can( 'custom_permalinks_post_settings' )
		) {
			$old_slash = Custom_Permalinks_Settings::get( 'trailing_slash' );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Custom_Permalinks_Settings::sanitize().
			$input    = isset( $_POST['custom_permalinks_settings'] ) ? wp_unslash( $_POST['custom_permalinks_settings'] ) : array();
			$settings = Custom_Permalinks_Settings::sanitize( $input );
			update_option( Custom_Permalinks_Settings::OPTION, $settings );

			$notice = __( 'Settings saved.', 'custom-permalinks' );
			if ( $old_slash !== $settings['trailing_slash'] ) {
				$notice .= ' ' . __( 'Links now follow the new trailing slash rule. If you use a page cache or CDN, clear it so cached pages pick up the change.', 'custom-permalinks' );
			}
		}

		$settings = Custom_Permalinks_Settings::all();
		$name     = Custom_Permalinks_Settings::OPTION;
		?>
		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<p>
			<?php esc_html_e( 'Each setting is the default for its filter, so code in a theme or plugin that uses the filter still takes priority.', 'custom-permalinks' ); ?>
		</p>

		<form method="post" action="">
			<?php wp_nonce_field( $nonce_action, $nonce_name ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Characters', 'custom-permalinks' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Characters', 'custom-permalinks' ); ?></legend>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_accents]" value="1" <?php checked( $settings['allow_accents'] ); ?> />
								<?php esc_html_e( 'Allow accented letters (é, ü, ñ)', 'custom-permalinks' ); ?>
							</label>
							<br />
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_caps]" value="1" <?php checked( $settings['allow_caps'] ); ?> />
								<?php esc_html_e( 'Allow capital letters', 'custom-permalinks' ); ?>
							</label>
							<br />
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[keep_hyphens]" value="1" <?php checked( $settings['keep_hyphens'] ); ?> />
								<?php esc_html_e( 'Keep hyphens at the start and end of a permalink', 'custom-permalinks' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Applies when a permalink is saved. Existing permalinks are not changed.', 'custom-permalinks' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Trailing slash', 'custom-permalinks' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Trailing slash', 'custom-permalinks' ); ?></legend>
							<label>
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[trailing_slash]" value="<?php echo esc_attr( Custom_Permalinks_Settings::SLASH_KEEP ); ?>" <?php checked( $settings['trailing_slash'], Custom_Permalinks_Settings::SLASH_KEEP ); ?> />
								<?php esc_html_e( 'Keep as entered', 'custom-permalinks' ); ?>
							</label>
							<br />
							<label>
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[trailing_slash]" value="<?php echo esc_attr( Custom_Permalinks_Settings::SLASH_ADD ); ?>" <?php checked( $settings['trailing_slash'], Custom_Permalinks_Settings::SLASH_ADD ); ?> />
								<?php esc_html_e( 'Always add', 'custom-permalinks' ); ?> <code>/about/</code>
							</label>
							<br />
							<label>
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[trailing_slash]" value="<?php echo esc_attr( Custom_Permalinks_Settings::SLASH_REMOVE ); ?>" <?php checked( $settings['trailing_slash'], Custom_Permalinks_Settings::SLASH_REMOVE ); ?> />
								<?php esc_html_e( 'Always remove', 'custom-permalinks' ); ?> <code>/about</code>
							</label>
							<p class="description">
								<?php esc_html_e( 'Applies to custom permalinks right away: links use the chosen form, and requests for the other form get a 301 redirect. Saved permalinks are not changed, so switching back restores them. File-like permalinks such as feed.xml are left alone. Changing this changes your canonical URLs.', 'custom-permalinks' ); ?>
							</p>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Pagination', 'custom-permalinks' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[keep_page_number]" value="1" <?php checked( $settings['keep_page_number'] ); ?> />
							<?php esc_html_e( 'Keep /page/2/ in the requested URL', 'custom-permalinks' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn on only if pagination doesn\'t work on a custom archive page.', 'custom-permalinks' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Endpoints', 'custom-permalinks' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[prefix_match]" value="1" <?php checked( $settings['prefix_match'] ); ?> />
							<?php esc_html_e( 'Match URLs that continue after a custom permalink', 'custom-permalinks' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Needed for endpoints such as /my-page/amp/ or WooCommerce account pages. Turn off only if it causes wrong matches on your site.', 'custom-permalinks' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Redirects', 'custom-permalinks' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[redirect_old_permalinks]" value="1" <?php checked( $settings['redirect_old_permalinks'] ); ?> />
							<?php esc_html_e( 'Redirect a post\'s or term\'s old custom permalink to its new one', 'custom-permalinks' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Applies to published posts and to terms. Turn off if another plugin already manages your redirects. Old permalinks saved so far are kept, so turning it back on redirects them again.', 'custom-permalinks' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Custom_Permalinks_Redirects_Table::SLUG ) ); ?>"><?php esc_html_e( 'View redirects', 'custom-permalinks' ); ?></a>
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
		<?php
	}
}
