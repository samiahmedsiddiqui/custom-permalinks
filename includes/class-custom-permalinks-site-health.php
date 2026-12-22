<?php
/**
 * Site Health info and status tests.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the plugin's details and checks to Tools > Site Health.
 *
 * @since 3.4.0
 */
final class Custom_Permalinks_Site_Health {
	/**
	 * Register the Site Health filters.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'register_tests' ) );
	}

	/**
	 * Add the plugin sections to the Info tab, so "Copy site info" includes them.
	 *
	 * @param array $info Site Health info sections.
	 *
	 * @return array Sections.
	 */
	public static function debug_information( $info ) {
		$info['custom-permalinks']               = Custom_Permalinks_Diagnostics::plugin_section();
		$info['custom-permalinks-customization'] = Custom_Permalinks_Diagnostics::customization_section();

		$info['custom-permalinks-customization']['description'] = __( 'Theme and plugin code that changes Custom Permalinks through its filters.', 'custom-permalinks' );

		return $info;
	}

	/**
	 * Register the status tests.
	 *
	 * @param array $tests Site Health tests.
	 *
	 * @return array Tests.
	 */
	public static function register_tests( $tests ) {
		$tests['direct']['custom_permalinks_structure']  = array(
			'label' => __( 'Custom Permalinks needs pretty permalinks', 'custom-permalinks' ),
			'test'  => array( __CLASS__, 'test_structure' ),
		);
		$tests['direct']['custom_permalinks_duplicates'] = array(
			'label' => __( 'Duplicate custom permalinks', 'custom-permalinks' ),
			'test'  => array( __CLASS__, 'test_duplicates' ),
		);
		$tests['direct']['custom_permalinks_migration']  = array(
			'label' => __( 'Custom Permalinks term migration', 'custom-permalinks' ),
			'test'  => array( __CLASS__, 'test_migration' ),
		);
		$tests['direct']['custom_permalinks_redirects']  = array(
			'label' => __( 'Custom Permalinks redirects', 'custom-permalinks' ),
			'test'  => array( __CLASS__, 'test_redirects' ),
		);

		return $tests;
	}

	/**
	 * The plugin can't work with plain permalinks.
	 *
	 * @return array Test result.
	 */
	public static function test_structure() {
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			return self::result(
				'custom_permalinks_structure',
				'good',
				__( 'Pretty permalinks are on, so custom permalinks can work', 'custom-permalinks' ),
				__( 'Custom Permalinks relies on a permalink structure other than Plain.', 'custom-permalinks' )
			);
		}

		return self::result(
			'custom_permalinks_structure',
			'critical',
			__( 'Custom permalinks don\'t work with Plain permalinks', 'custom-permalinks' ),
			__( 'Your permalink structure is set to Plain, so WordPress ignores the custom permalinks you set. Choose any other structure, such as Post name.', 'custom-permalinks' ),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-permalink.php' ) ),
				esc_html__( 'Open Permalink Settings', 'custom-permalinks' )
			)
		);
	}

	/**
	 * Two posts with the same permalink means one can't be reached.
	 *
	 * @return array Test result.
	 */
	public static function test_duplicates() {
		$count = Custom_Permalinks_Diagnostics::duplicate_permalink_count();
		if ( 0 === $count ) {
			return self::result(
				'custom_permalinks_duplicates',
				'good',
				__( 'Every custom permalink is used by only one post', 'custom-permalinks' ),
				__( 'No two posts in the same language share a custom permalink.', 'custom-permalinks' )
			);
		}

		return self::result(
			'custom_permalinks_duplicates',
			'recommended',
			sprintf(
				/* translators: %s: number of permalinks. */
				_n( '%s custom permalink is used by more than one post', '%s custom permalinks are used by more than one post', $count, 'custom-permalinks' ),
				number_format_i18n( $count )
			),
			__( 'When posts share a custom permalink, visitors only ever reach one of them. Search for the permalink in the Post Types Permalinks list and give each post its own.', 'custom-permalinks' ),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=cp-post-permalinks' ) ),
				esc_html__( 'Open Post Types Permalinks', 'custom-permalinks' )
			)
		);
	}

	/**
	 * Category and tag permalinks should finish moving to term meta.
	 *
	 * @return array Test result.
	 */
	public static function test_migration() {
		$state = Custom_Permalinks_Terms::get_migration();
		if ( 'done' === $state['status'] ) {
			return self::result(
				'custom_permalinks_migration',
				'good',
				__( 'Category and tag permalinks are stored in term meta', 'custom-permalinks' ),
				__( 'The move from the old custom_permalink_table option has finished.', 'custom-permalinks' )
			);
		}

		$cron_off  = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$scheduled = (bool) wp_next_scheduled( Custom_Permalinks_Terms::CRON_HOOK );
		if ( $scheduled && ! $cron_off ) {
			return self::result(
				'custom_permalinks_migration',
				'good',
				__( 'Category and tag permalinks are being moved to term meta', 'custom-permalinks' ),
				__( 'The move runs in the background with WP-Cron. Old permalinks keep working until it finishes.', 'custom-permalinks' )
			);
		}

		return self::result(
			'custom_permalinks_migration',
			'recommended',
			__( 'Category and tag permalinks haven\'t finished moving to term meta', 'custom-permalinks' ),
			( $cron_off
				? __( 'WP-Cron is turned off (DISABLE_WP_CRON), so the background move can\'t run.', 'custom-permalinks' )
				: __( 'The background move isn\'t scheduled.', 'custom-permalinks' ) )
				. ' ' . __( 'Old permalinks keep working, but finishing the move makes lookups faster. Run it from the Taxonomies Permalinks page or with WP-CLI: wp custom-permalinks migrate-terms', 'custom-permalinks' ),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=cp-taxonomy-permalinks' ) ),
				esc_html__( 'Open Taxonomies Permalinks', 'custom-permalinks' )
			)
		);
	}

	/**
	 * Old permalink redirects and another redirect plugin can both handle a changed URL.
	 *
	 * @return array Test result.
	 */
	public static function test_redirects() {
		if ( ! Custom_Permalinks_Redirects::is_enabled() ) {
			return self::result(
				'custom_permalinks_redirects',
				'good',
				__( 'Custom Permalinks doesn\'t redirect old custom permalinks', 'custom-permalinks' ),
				__( 'Redirect old permalinks is turned off in the Custom Permalinks settings, so another plugin can manage these redirects.', 'custom-permalinks' )
			);
		}

		$plugins = Custom_Permalinks_Diagnostics::redirect_plugins();
		if ( ! $plugins ) {
			return self::result(
				'custom_permalinks_redirects',
				'good',
				__( 'Old custom permalinks redirect to the current URL', 'custom-permalinks' ),
				__( 'When a custom permalink changes, Custom Permalinks redirects the old URL, and no other active plugin also does.', 'custom-permalinks' )
			);
		}

		return self::result(
			'custom_permalinks_redirects',
			'recommended',
			__( 'Two plugins may redirect changed custom permalinks', 'custom-permalinks' ),
			sprintf(
				/* translators: %s: plugin names. */
				__( '%s can also create redirects when a URL changes. Both working at once is harmless, but if you manage redirects there, turn off Redirect old permalinks in the Custom Permalinks settings.', 'custom-permalinks' ),
				implode( ', ', $plugins )
			),
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( Custom_Permalinks_Settings_Page::url() ),
				esc_html__( 'Open Custom Permalinks settings', 'custom-permalinks' )
			)
		);
	}

	/**
	 * Build a test result.
	 *
	 * @param string $test        Test ID.
	 * @param string $status      `good`, `recommended` or `critical`.
	 * @param string $label       Result title.
	 * @param string $description Plain-text explanation.
	 * @param string $actions     Action links HTML.
	 *
	 * @return array Test result.
	 */
	private static function result( $test, $status, $label, $description, $actions = '' ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Custom Permalinks', 'custom-permalinks' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => $actions ? '<p>' . $actions . '</p>' : '',
			'test'        => $test,
		);
	}
}
