<?php
/**
 * Define permalinks structure for each post type.
 *
 * @package CustomPermalinks
 */

/**
 * Post Types Permalinks Settings page.
 *
 * @since 3.0.0
 */
class Custom_Permalinks_Post_Types_Settings {
	/**
	 * Initializes WordPress hooks.
	 */
	public function __construct() {
		$this->post_settings();
	}

	/**
	 * Shows the main Settings Page Where user can provide different Permalink
	 * Structure for their Post Types.
	 *
	 * @since 3.0.0
	 */
	private function post_settings() {
		$current_user_id      = get_current_user_id();
		$custom_tag_error     = array();
		$notifications        = array();
		$message_type         = 'updated';
		$nonce_action         = 'custom-permalinks_post_types_settings_' . $current_user_id;
		$nonce_name           = '_custom-permalinks_post_types_settings';
		$saved_data           = filter_input_array( INPUT_POST );
		$settings_error       = array();
		$tags_page_url        = 'https://github.com/samiahmedsiddiqui/custom-permalinks#available-tags';
		$taxonomy_error       = array();
		$update_post_settings = array();
		$post_types           = $this->listed_post_types();
		$disabled_post_types  = get_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, array() );
		if ( ! is_array( $disabled_post_types ) ) {
			$disabled_post_types = array();
		}

		if ( isset( $saved_data[ $nonce_name ] )
			&& wp_verify_nonce( $saved_data[ $nonce_name ], $nonce_action )
		) {
			$update_post_settings = array();
			foreach ( $saved_data['post_type'] as $key => $value ) {
				// Avoid truncating %category% to tegory%.
				$value = str_replace( '%category%', '##CP_DEFAULT_CATEGORY##', $value );
				// Avoid truncating %day% to y%.
				$value = str_replace( '%day%', '##CP_POST_DAY##', $value );
				$key   = sanitize_text_field( $key );
				$value = sanitize_text_field( $value );

				$value = str_replace( '##CP_DEFAULT_CATEGORY##', '%category%', $value );
				$value = str_replace( '##CP_POST_DAY##', '%day%', $value );

				if ( false !== strpos( $value, 'ctax_TAXONOMY_NAME' )
					|| false !== strpos( $value, 'ctax_parent_TAXONOMY_NAME' )
					|| false !== strpos( $value, 'ctax_parents_TAXONOMY_NAME' )
				) {
					$settings_error[] = $key;
					$taxonomy_error[] = $key;
				} elseif ( false !== strpos( $value, 'custom_permalinks_TAG_NAME' ) ) {
					$custom_tag_error[] = $key;
					$settings_error[]   = $key;
				}

				$update_post_settings[ $key ] = str_replace( '//', '/', $value );
			}

			$disabled_post_types = $this->submitted_disabled_post_types( $post_types, $disabled_post_types, $saved_data );

			if ( ! empty( $settings_error ) ) {
				$message_type = 'error';
				if ( 1 === count( $taxonomy_error ) ) {
					$notifications[] = __( 'UPDATE FAILED: Replace "TAXONOMY_NAME" with the valid taxonomy name in the highlighted input field.', 'custom-permalinks' );
				} elseif ( 1 < count( $taxonomy_error ) ) {
					$notifications[] = __( 'UPDATE FAILED: Replace "TAXONOMY_NAME" with the valid taxonomy name in the highlighted input fields.', 'custom-permalinks' );
				}

				if ( 1 === count( $custom_tag_error ) ) {
					$notifications[] = __( 'UPDATE FAILED: Replace "TAG_NAME" with the valid tag name (string) in the highlighted input field.', 'custom-permalinks' );
				} elseif ( 1 < count( $custom_tag_error ) ) {
					$notifications[] = __( 'UPDATE FAILED: Replace "TAG_NAME" with the valid tag name (string) in the highlighted input fields.', 'custom-permalinks' );
				}
			} else {
				$is_updated = update_option( 'custom_permalinks_post_types_settings', $update_post_settings, false );
				update_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, $disabled_post_types, false );
				if ( isset( $saved_data['save_changes_flush_cache'] ) ) {
					// Remove rewrite rules and then recreate rewrite rules.
					flush_rewrite_rules();

					// Group flushing needs WP 6.1+ and a cache that supports it.
					if ( function_exists( 'wp_cache_supports' ) && function_exists( 'wp_cache_flush_group' )
						&& wp_cache_supports( 'flush_group' )
					) {
						wp_cache_flush_group( 'custom_permalinks' );
					} else {
						wp_cache_flush();
					}

					$notifications[] = __( 'Post Types Permalinks Settings are updated and cache cleared.', 'custom-permalinks' );
				} else {
					$notifications[] = __( 'Post Types Permalinks Settings are updated.', 'custom-permalinks' );
				}
			}
		}

		$permalink_counts = $this->permalink_counts();
		?>
		<div class="wrap">
			<h1>
				<?php esc_html_e( 'Post Types Permalinks Settings', 'custom-permalinks' ); ?>
			</h1>

			<?php
			if ( ! empty( $notifications ) ) :
				foreach ( $notifications as $notify ) :
					?>

					<div id="message" class="<?php echo esc_attr( $message_type ); ?> notice notice-success is-dismissible">
						<p><?php echo esc_html( $notify ); ?></p>
					</div>

					<?php
				endforeach;
			endif;
			?>

			<div class="notice notice-info">
				<p>
					<strong>
						<?php
						esc_html_e(
							'Customize Permalinks for Each Post Type',
							'custom-permalinks'
						);
						?>
					</strong>
				</p>

				<p>
					<?php
					printf(
						// translators: %1$s and %2$s adds link on the text.
						esc_html__(
							'You have the flexibility to set unique permalink structures for each Post Type — or stick with a unified format. If you don’t define a custom structure, WordPress will automatically fall back to the default structure configured in your %1$sPermalink Settings%2$s.',
							'custom-permalinks'
						),
						'<a href="options-permalink.php" target="_blank">',
						'</a>'
					);
					?>
				</p>

				<p>
					<?php
					printf(
						// translators: %1$s and %2$s makes the text bold.
						esc_html__(
							'Make use of %1$sStructure Tags%2$s to craft URLs that are meaningful and optimized. Apply them thoughtfully to your Post Types for better clarity, organization, and SEO.',
							'custom-permalinks'
						),
						'<strong>',
						'</strong>'
					);
					?>
				</p>

				<p>
					<a href="<?php echo esc_url( $tags_page_url ); ?>" class="button button-primary" target="_blank">
						<?php esc_html_e( 'View Permalink Tags & Documentation', 'custom-permalinks' ); ?>
					</a>
				</p>
			</div>

			<form method="post" action="" enctype="multipart/form-data" id="custom-permalinks-post-settings">
				<?php wp_nonce_field( $nonce_action, $nonce_name ); ?>

				<table class="form-table">
					<?php
					$post_types_count = 0;
					if ( ! empty( $update_post_settings ) && ! empty( $settings_error ) ) {
						$post_types_settings = $update_post_settings;
					} else {
						$post_types_settings = get_option( 'custom_permalinks_post_types_settings', array() );
					}
					foreach ( $post_types as $post_type_name => $single ) :
						$excluded_by_code = $this->is_excluded_by_code( $post_type_name );
						$is_enabled       = ! $excluded_by_code && ! in_array( $post_type_name, $disabled_post_types, true );
						$permalink_count  = isset( $permalink_counts[ $post_type_name ] ) ? $permalink_counts[ $post_type_name ] : 0;

						++$post_types_count;

						$tr_class = '';
						if ( 1 === $post_types_count ) {
							$tr_class = 'active-row';
						}

						$post_setting = '';
						if ( isset( $post_types_settings[ $post_type_name ] ) ) {
							$post_setting = $post_types_settings[ $post_type_name ];
						}

						$input_classes = 'regular-text post-settings-input';
						if ( ! empty( $settings_error ) && in_array( $post_type_name, $settings_error, true ) ) {
							$input_classes .= ' error';
						}
						?>

						<tr valign="top" class="<?php echo esc_attr( $tr_class ); ?>">
							<th scope="row">
								<label for="custom-permalinks-structure-<?php echo esc_attr( $post_type_name ); ?>"><?php echo esc_html( $single->labels->name ); ?></label>
								<label class="post-type-toggle">
									<input type="checkbox" class="post-type-enabled" name="enabled_post_types[]" value="<?php echo esc_attr( $post_type_name ); ?>" <?php checked( $is_enabled ); ?> <?php disabled( $excluded_by_code ); ?> />
									<?php esc_html_e( 'Enabled', 'custom-permalinks' ); ?>
								</label>
							</th>
							<td>
								<div class="post-type-structure">
									<?php echo esc_url( untrailingslashit( set_url_scheme( get_option( 'home' ) ) ) ); ?>/
									<input type="text" id="custom-permalinks-structure-<?php echo esc_attr( $post_type_name ); ?>" name="post_type[<?php echo esc_attr( $post_type_name ); ?>]" value="<?php echo esc_attr( $post_setting ); ?>" class="<?php echo esc_attr( $input_classes ); ?>" <?php echo $is_enabled ? '' : 'readonly'; ?> />
								</div>
								<?php if ( $excluded_by_code ) : ?>
									<p class="description">
										<?php esc_html_e( 'Turned off by code in your theme or a plugin (the custom_permalinks_exclude_post_type filter).', 'custom-permalinks' ); ?>
									</p>
								<?php endif; ?>
								<p class="description post-type-disabled-note" <?php echo $is_enabled ? 'hidden' : ''; ?>>
									<?php
									if ( 0 < $permalink_count ) {
										printf(
											// translators: %s: number of posts.
											esc_html( _n( '%s post of this type has a custom permalink. It keeps working; it just can\'t be edited or generated.', '%s posts of this type have custom permalinks. They keep working; they just can\'t be edited or generated.', $permalink_count, 'custom-permalinks' ) ),
											esc_html( number_format_i18n( $permalink_count ) )
										);
									} else {
										esc_html_e( 'The permalink box is hidden and permalinks aren\'t generated for this post type.', 'custom-permalinks' );
									}
									?>
								</p>
							</td>
						</tr>

						<?php if ( 1 === $post_types_count ) : ?>
							<tr valign="top" class="permalink-tags">
								<th class="pd-b-0" scope="row">Available tags:</th>
								<td class="pd-b-0">
									<ul role="list" class="avaliable-tag">
										<li><button type="button" class="button button-secondary" data-name="%year%">year</button></li>
										<li><button type="button" class="button button-secondary" data-name="%monthnum%">monthnum</button></li>
										<li><button type="button" class="button button-secondary" data-name="%day%">day</button></li>
										<li><button type="button" class="button button-secondary" data-name="%hour%">hour</button></li>
										<li><button type="button" class="button button-secondary" data-name="%minute%">minute</button></li>
										<li><button type="button" class="button button-secondary" data-name="%second%">second</button></li>
										<li><button type="button" class="button button-secondary" data-name="%post_id%">post_id</button></li>
										<li><button type="button" class="button button-secondary" data-name="%category%">category</button></li>
										<li><button type="button" class="button button-secondary" data-name="%author%">author</button></li>
										<li><button type="button" class="button button-secondary" data-name="%postname%">postname</button></li>
										<li><button type="button" class="button button-secondary" data-name="%parent_postname%">parent_postname</button></li>
										<li><button type="button" class="button button-secondary" data-name="%parents_postnames%">parents_postnames</button></li>
										<li><button type="button" class="button button-secondary" data-name="%title%">title</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_TAXONOMY_NAME%">ctax_TAXONOMY_NAME</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_TAXONOMY_NAME_name%">ctax_TAXONOMY_NAME_name</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_parent_TAXONOMY_NAME%">ctax_parent_TAXONOMY_NAME</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_parent_TAXONOMY_NAME_name%">ctax_parent_TAXONOMY_NAME_name</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_parents_TAXONOMY_NAME%">ctax_parents_TAXONOMY_NAME</button></li>
										<li><button type="button" class="button button-secondary" data-name="%ctax_parents_TAXONOMY_NAME_name%">ctax_parents_TAXONOMY_NAME_name</button></li>
										<li><button type="button" class="button button-secondary" data-name="%custom_permalinks_TAG_NAME%">custom_permalinks_TAG_NAME</button></li>
									</ul>
								</td>
							</tr>
						<?php endif; ?>
					<?php endforeach; ?>
				</table>

				<?php submit_button( 'Save Changes', 'primary', 'save_changes' ); ?>
				<?php submit_button( 'Save Changes and Flush cache', 'secondary', 'save_changes_flush_cache' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Post types that can have custom permalinks, in the order they're listed.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @return WP_Post_Type[] Post type objects keyed by name.
	 */
	private function listed_post_types() {
		$listed = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $post_type ) {
			if ( 'page' === $name || 'post' === $name
				|| ( $post_type->publicly_queryable && $post_type->rewrite )
			) {
				$listed[ $name ] = $post_type;
			}
		}

		return $listed;
	}

	/**
	 * Whether a theme or plugin turned the post type off with the exclude filter.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param string $post_type Post type name.
	 *
	 * @return bool True if excluded by the filter.
	 */
	private function is_excluded_by_code( $post_type ) {
		return '__true' === apply_filters( 'custom_permalinks_exclude_post_type', $post_type );
	}

	/**
	 * Work out the disabled post types from the submitted checkboxes.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param WP_Post_Type[] $post_types Listed post types.
	 * @param string[]       $disabled   Currently disabled post types.
	 * @param array          $saved_data Submitted form data.
	 *
	 * @return string[] Disabled post types.
	 */
	private function submitted_disabled_post_types( $post_types, $disabled, $saved_data ) {
		$enabled = array();
		if ( isset( $saved_data['enabled_post_types'] ) && is_array( $saved_data['enabled_post_types'] ) ) {
			$enabled = array_map( 'sanitize_key', $saved_data['enabled_post_types'] );
		}

		$editable = array();
		foreach ( array_keys( $post_types ) as $name ) {
			if ( ! $this->is_excluded_by_code( $name ) ) {
				$editable[] = $name;
			}
		}

		// Keep types that aren't on the form, e.g. from a deactivated plugin.
		$kept = array_diff( $disabled, $editable );

		return array_values( array_unique( array_merge( $kept, array_diff( $editable, $enabled ) ) ) );
	}

	/**
	 * Count posts with a custom permalink, per post type.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @return int[] Counts keyed by post type.
	 */
	private function permalink_counts() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin settings page only.
		$rows = $wpdb->get_results(
			"SELECT p.post_type, COUNT(*) AS total FROM {$wpdb->posts} AS p
			INNER JOIN {$wpdb->postmeta} AS pm ON (pm.post_id = p.ID)
			WHERE pm.meta_key = 'custom_permalink' AND pm.meta_value != ''
			AND p.post_status != 'trash'
			GROUP BY p.post_type"
		);

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ $row->post_type ] = (int) $row->total;
		}

		return $counts;
	}
}
