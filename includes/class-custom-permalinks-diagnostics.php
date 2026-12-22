<?php
/**
 * Site and plugin details for the system report and Site Health.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects the details support needs, in the Site Health field format.
 *
 * Never includes user data, post content or visitor details.
 *
 * @since 3.4.0
 */
final class Custom_Permalinks_Diagnostics {
	/**
	 * Plugins that change URLs, redirects or caching, keyed by name.
	 *
	 * @var string[] Constant that each plugin defines.
	 */
	const RELATED_PLUGINS = array(
		'WPML'              => 'ICL_SITEPRESS_VERSION',
		'Polylang'          => 'POLYLANG_VERSION',
		'WooCommerce'       => 'WC_VERSION',
		'Yoast SEO'         => 'WPSEO_VERSION',
		'Rank Math'         => 'RANK_MATH_VERSION',
		'Redirection'       => 'REDIRECTION_VERSION',
		'Yoast SEO Premium' => 'WPSEO_PREMIUM_VERSION',
		'WP Rocket'         => 'WP_ROCKET_VERSION',
		'LiteSpeed Cache'   => 'LSCWP_V',
		'W3 Total Cache'    => 'W3TC_VERSION',
		'WP Super Cache'    => 'WPCACHEHOME',
	);

	/**
	 * Get every section of the report.
	 *
	 * @return array[] Sections with `label` and `fields`, keyed by ID.
	 */
	public static function sections() {
		return array(
			'custom-permalinks'               => self::plugin_section(),
			'custom-permalinks-customization' => self::customization_section(),
			'wordpress'                       => self::wordpress_section(),
			'server'                          => self::server_section(),
			'plugins'                         => self::plugins_section(),
			'theme'                           => self::theme_section(),
		);
	}

	/**
	 * Plugin version, settings and permalink counts.
	 *
	 * @return array Section.
	 */
	public static function plugin_section() {
		$settings  = Custom_Permalinks_Settings::all();
		$slash     = array(
			Custom_Permalinks_Settings::SLASH_KEEP   => 'Keep as entered',
			Custom_Permalinks_Settings::SLASH_ADD    => 'Always add',
			Custom_Permalinks_Settings::SLASH_REMOVE => 'Always remove',
		);
		$migration = Custom_Permalinks_Terms::get_migration();
		$next_run  = wp_next_scheduled( Custom_Permalinks_Terms::CRON_HOOK );
		$disabled  = get_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, array() );
		$related   = array();
		foreach ( self::RELATED_PLUGINS as $name => $constant ) {
			if ( defined( $constant ) ) {
				$related[] = $name;
			}
		}

		$fields = array(
			'version'          => array(
				'label' => 'Version',
				'value' => CUSTOM_PERMALINKS_VERSION,
			),
			'db_version'       => array(
				'label' => 'Last upgraded to',
				'value' => (string) get_option( 'custom_permalinks_plugin_version', 'unknown' ),
			),
			'allow_accents'    => array(
				'label' => 'Allow accented letters',
				'value' => self::yes_no( $settings['allow_accents'] ),
			),
			'allow_caps'       => array(
				'label' => 'Allow capital letters',
				'value' => self::yes_no( $settings['allow_caps'] ),
			),
			'keep_hyphens'     => array(
				'label' => 'Keep hyphens at start and end',
				'value' => self::yes_no( $settings['keep_hyphens'] ),
			),
			'trailing_slash'   => array(
				'label' => 'Trailing slash',
				'value' => isset( $slash[ $settings['trailing_slash'] ] ) ? $slash[ $settings['trailing_slash'] ] : $settings['trailing_slash'],
			),
			'keep_page_number' => array(
				'label' => 'Keep /page/N in requests',
				'value' => self::yes_no( $settings['keep_page_number'] ),
			),
			'prefix_match'     => array(
				'label' => 'Match URLs after a permalink',
				'value' => self::yes_no( $settings['prefix_match'] ),
			),
			'redirect_old'     => array(
				'label' => 'Redirect old permalinks',
				'value' => self::yes_no( Custom_Permalinks_Redirects::is_enabled() ),
			),
			'old_permalinks'   => array(
				'label' => 'Old permalinks kept',
				'value' => (string) ( Custom_Permalinks_Redirects::count( 'post' ) + Custom_Permalinks_Redirects::count( 'term' ) ),
			),
			'disabled_types'   => array(
				'label' => 'Turned-off post types',
				'value' => is_array( $disabled ) && $disabled ? implode( ', ', $disabled ) : 'None',
			),
			'structures'       => array(
				'label' => 'Post type structures',
				'value' => self::structures(),
			),
			'term_migration'   => array(
				'label' => 'Term migration',
				'value' => ( '' === $migration['status'] ? 'not started' : $migration['status'] )
					. ( $next_run ? ', next run ' . gmdate( 'Y-m-d H:i', $next_run ) . ' UTC' : '' )
					. ( $migration['duplicates'] || $migration['extras']
						? sprintf( ', %d skipped duplicates, %d extra rows', count( $migration['duplicates'] ), count( $migration['extras'] ) )
						: '' ),
			),
			'post_permalinks'  => array(
				'label' => 'Posts with custom permalinks',
				'value' => (string) self::post_permalink_count(),
			),
			'term_permalinks'  => array(
				'label' => 'Terms with custom permalinks',
				'value' => (string) self::term_permalink_count(),
			),
			'duplicates'       => array(
				'label' => 'Duplicate post permalinks',
				'value' => (string) self::duplicate_permalink_count(),
			),
			'related_plugins'  => array(
				'label' => 'Related plugins',
				'value' => $related ? implode( ', ', $related ) : 'None',
			),
		);

		return array(
			'label'  => 'Custom Permalinks',
			'fields' => $fields,
		);
	}

	/**
	 * Active plugins that can also redirect changed URLs.
	 *
	 * @since 3.5.0
	 *
	 * @return string[] Plugin names.
	 */
	public static function redirect_plugins() {
		$names = array();
		foreach ( array( 'Redirection', 'Rank Math', 'Yoast SEO Premium' ) as $name ) {
			if ( defined( self::RELATED_PLUGINS[ $name ] ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Theme and plugin code hooked into the plugin's filters.
	 *
	 * @return array Section.
	 */
	public static function customization_section() {
		$fields = array();
		foreach ( self::customizations() as $hook => $sources ) {
			$fields[ $hook ] = array(
				'label' => $hook,
				'value' => implode( '; ', $sources ),
			);
		}

		if ( ! $fields ) {
			$fields['none'] = array(
				'label' => 'Filters',
				'value' => 'No theme or plugin code uses the plugin\'s filters.',
			);
		}

		return array(
			'label'  => 'Custom Permalinks: filters in use',
			'fields' => $fields,
		);
	}

	/**
	 * WordPress version and the settings that affect URLs.
	 *
	 * @return array Section.
	 */
	public static function wordpress_section() {
		$structure = (string) get_option( 'permalink_structure' );

		return array(
			'label'  => 'WordPress',
			'fields' => array(
				'version'      => array(
					'label' => 'Version',
					'value' => get_bloginfo( 'version' ),
				),
				'home_url'     => array(
					'label'   => 'Site address',
					'value'   => home_url(),
					'private' => true,
				),
				'site_url'     => array(
					'label'   => 'WordPress address',
					'value'   => site_url(),
					'private' => true,
				),
				'multisite'    => array(
					'label' => 'Multisite',
					'value' => self::yes_no( is_multisite() ),
				),
				'locale'       => array(
					'label' => 'Language',
					'value' => get_locale(),
				),
				'structure'    => array(
					'label' => 'Permalink structure',
					'value' => '' === $structure ? 'Plain (custom permalinks need pretty permalinks)' : $structure,
				),
				'object_cache' => array(
					'label' => 'Persistent object cache',
					'value' => self::yes_no( wp_using_ext_object_cache() ),
				),
				'debug'        => array(
					'label' => 'WP_DEBUG',
					'value' => self::yes_no( defined( 'WP_DEBUG' ) && WP_DEBUG ),
				),
				'cron'         => array(
					'label' => 'WP-Cron',
					'value' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
						? 'Disabled (DISABLE_WP_CRON)'
						: ( defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON ? 'Alternate (ALTERNATE_WP_CRON)' : 'Default' ),
				),
				'memory_limit' => array(
					'label' => 'PHP memory limit',
					'value' => (string) ini_get( 'memory_limit' ),
				),
			),
		);
	}

	/**
	 * PHP, database and web server versions.
	 *
	 * @return array Section.
	 */
	public static function server_section() {
		global $wpdb;

		return array(
			'label'  => 'Server',
			'fields' => array(
				'php'      => array(
					'label' => 'PHP version',
					'value' => PHP_VERSION,
				),
				'database' => array(
					'label' => 'Database version',
					'value' => (string) $wpdb->db_version(),
				),
				'server'   => array(
					'label' => 'Web server',
					'value' => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
				),
			),
		);
	}

	/**
	 * Active, must-use and drop-in plugins with versions.
	 *
	 * @return array Section.
	 */
	public static function plugins_section() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		$fields = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$fields[ $file ] = array(
					'label' => $all[ $file ]['Name'],
					'value' => $all[ $file ]['Version'],
				);
			}
		}

		foreach ( get_mu_plugins() as $file => $data ) {
			$fields[ 'mu-' . $file ] = array(
				'label' => $data['Name'] ? $data['Name'] : $file,
				'value' => trim( $data['Version'] . ' (must-use)' ),
			);
		}

		foreach ( array_keys( get_dropins() ) as $file ) {
			if ( file_exists( WP_CONTENT_DIR . '/' . $file ) ) {
				$fields[ 'dropin-' . $file ] = array(
					'label' => $file,
					'value' => 'drop-in',
				);
			}
		}

		return array(
			'label'  => 'Active plugins',
			'fields' => $fields,
		);
	}

	/**
	 * Active theme and its parent.
	 *
	 * @return array Section.
	 */
	public static function theme_section() {
		$theme  = wp_get_theme();
		$fields = array(
			'theme' => array(
				'label' => 'Theme',
				'value' => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			),
		);

		if ( $theme->parent() ) {
			$fields['parent'] = array(
				'label' => 'Parent theme',
				'value' => $theme->parent()->get( 'Name' ) . ' ' . $theme->parent()->get( 'Version' ),
			);
		}

		return array(
			'label'  => 'Theme',
			'fields' => $fields,
		);
	}

	/**
	 * Format the sections as plain text for a support ticket.
	 *
	 * @param array[] $sections  Sections from `sections()`.
	 * @param bool    $hide_urls Replace the site's addresses with a placeholder.
	 *
	 * @return string Report.
	 */
	public static function to_text( $sections, $hide_urls = false ) {
		$lines = array( '### Custom Permalinks system report', '' );
		foreach ( $sections as $section ) {
			$lines[] = '## ' . $section['label'];
			foreach ( $section['fields'] as $field ) {
				$lines[] = $field['label'] . ': ' . $field['value'];
			}
			$lines[] = '';
		}

		$text = implode( "\n", $lines );
		if ( $hide_urls ) {
			$hosts = array_unique(
				array_filter(
					array(
						wp_parse_url( home_url(), PHP_URL_HOST ),
						wp_parse_url( site_url(), PHP_URL_HOST ),
					)
				)
			);
			foreach ( $hosts as $host ) {
				$text = str_ireplace( $host, 'example.com', $text );
			}
		}

		return '```' . "\n" . trim( $text ) . "\n" . '```';
	}

	/**
	 * Callbacks other code added to the plugin's filters, with where they live.
	 *
	 * @return string[][] Sources, keyed by hook name.
	 */
	public static function customizations() {
		global $wp_filter;

		$found = array();
		foreach ( $wp_filter as $hook => $hook_object ) {
			if ( 0 !== strpos( $hook, 'custom_permalink' ) && 0 !== strpos( $hook, 'cp_' ) ) {
				continue;
			}

			foreach ( $hook_object->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$source = self::callback_source( $callback['function'] );
					if ( null !== $source ) {
						$found[ $hook ][] = $source;
					}
				}
			}
		}

		ksort( $found );

		return $found;
	}

	/**
	 * Describe where a callback is defined, or null for the plugin's own code.
	 *
	 * @param callable $callback Callback.
	 *
	 * @return string|null Source, e.g. `theme: functions.php:42`.
	 */
	private static function callback_source( $callback ) {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}

			if ( is_array( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_string( $callback ) && in_array( $callback, array( '__return_true', '__return_false', '__return_null', '__return_empty_string', '__return_zero', '__return_empty_array' ), true ) ) {
				return $callback . ' (location unknown)';
			} elseif ( is_string( $callback ) || $callback instanceof Closure ) {
				$reflection = new ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) ) {
				$reflection = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return 'unknown callback';
			}
		} catch ( ReflectionException $e ) {
			return 'unknown callback';
		}

		$file = (string) $reflection->getFileName();
		if ( '' === $file ) {
			return 'internal';
		}

		$file = wp_normalize_path( $file );
		if ( 0 === strpos( $file, wp_normalize_path( CUSTOM_PERMALINKS_PATH ) ) ) {
			return null;
		}

		return self::describe_path( $file ) . ':' . $reflection->getStartLine();
	}

	/**
	 * Turn a file path into `theme: …`, `plugin: …` or `mu-plugin: …`.
	 *
	 * @param string $file Normalized absolute path.
	 *
	 * @return string Short description.
	 */
	private static function describe_path( $file ) {
		$places = array(
			'theme'     => wp_normalize_path( get_theme_root() ),
			'mu-plugin' => wp_normalize_path( WPMU_PLUGIN_DIR ),
			'plugin'    => wp_normalize_path( WP_PLUGIN_DIR ),
		);
		foreach ( $places as $type => $dir ) {
			if ( 0 === strpos( $file, $dir . '/' ) ) {
				return $type . ': ' . substr( $file, strlen( $dir ) + 1 );
			}
		}

		return 'other: ' . ltrim( str_replace( wp_normalize_path( ABSPATH ), '', $file ), '/' );
	}

	/**
	 * List the saved permalink structure for each post type.
	 *
	 * @return string Structures, or `None`.
	 */
	private static function structures() {
		$saved = array_filter( (array) get_option( 'custom_permalinks_post_types_settings', array() ) );
		$parts = array();
		foreach ( $saved as $post_type => $structure ) {
			$parts[] = $post_type . ' = ' . $structure;
		}

		return $parts ? implode( ', ', $parts ) : 'None';
	}

	/**
	 * Count posts that have a custom permalink.
	 *
	 * @return int Count.
	 */
	public static function post_permalink_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin report only.
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM $wpdb->postmeta AS pm
			INNER JOIN $wpdb->posts AS p ON p.ID = pm.post_id
			WHERE pm.meta_key = 'custom_permalink' AND pm.meta_value != '' AND p.post_status != 'trash'"
		);
	}

	/**
	 * Count terms that have a custom permalink.
	 *
	 * @return int Count.
	 */
	public static function term_permalink_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin report only.
		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT term_id) FROM $wpdb->termmeta WHERE meta_key = 'custom_permalink' AND meta_value != ''"
		);
	}

	/**
	 * Count custom permalinks used by more than one post in the same language.
	 *
	 * @return int Number of permalinks that are shared.
	 */
	public static function duplicate_permalink_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin report only.
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM (
				SELECT 1 FROM $wpdb->postmeta AS pm
				INNER JOIN $wpdb->posts AS p ON p.ID = pm.post_id
				LEFT JOIN $wpdb->postmeta AS lang ON lang.post_id = pm.post_id AND lang.meta_key = 'custom_permalink_language'
				WHERE pm.meta_key = 'custom_permalink' AND pm.meta_value != ''
				AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
				GROUP BY LOWER(TRIM(BOTH '/' FROM pm.meta_value)), lang.meta_value
				HAVING COUNT(*) > 1
			) AS shared"
		);
	}

	/**
	 * Format a boolean.
	 *
	 * @param bool $value Value.
	 *
	 * @return string `Yes` or `No`.
	 */
	private static function yes_no( $value ) {
		return $value ? 'Yes' : 'No';
	}
}
