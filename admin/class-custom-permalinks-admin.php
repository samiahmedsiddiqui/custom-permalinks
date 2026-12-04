<?php
/**
 * Custom Permalinks Admin.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create admin menu, add privacy policy etc.
 */
class Custom_Permalinks_Admin {
	/**
	 * Css file suffix extension.
	 *
	 * @var string
	 */
	private $css_file_suffix = '.min.css';

	/**
	 * JS file suffix extension.
	 *
	 * @var string
	 */
	private $js_file_suffix = '.min.js';

	/**
	 * Initializes WordPress hooks.
	 */
	public function __construct() {
		/*
		 * CSS file suffix (version number with extension).
		 */
		$this->css_file_suffix = '-' . CUSTOM_PERMALINKS_VERSION . '.min.css';

		/*
		 * JS file suffix (version number with extension).
		 */
		$this->js_file_suffix = '-' . CUSTOM_PERMALINKS_VERSION . '.min.js';

		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
		add_action( 'admin_init', array( 'Custom_Permalinks_Settings_Page', 'redirect_old_slug' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );

		add_filter(
			'plugin_action_links_' . CUSTOM_PERMALINKS_BASENAME,
			array( $this, 'settings_link' )
		);
	}

	/**
	 * Added Pages in Menu for Settings.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @return void
	 */
	public function admin_menu() {
		add_menu_page(
			_x( 'Custom Permalinks', 'Menu Item', 'custom-permalinks' ),
			_x( 'Custom Permalinks', 'Menu Item', 'custom-permalinks' ),
			'cp_view_post_permalinks',
			'cp-post-permalinks',
			array( $this, 'post_permalinks_page' ),
			'dashicons-admin-links'
		);
		$post_permalinks_hook     = add_submenu_page(
			'cp-post-permalinks',
			__( 'Post Types Permalinks', 'custom-permalinks' ),
			__( 'Post Types Permalinks', 'custom-permalinks' ),
			'cp_view_post_permalinks',
			'cp-post-permalinks',
			array( $this, 'post_permalinks_page' )
		);
		$taxonomy_permalinks_hook = add_submenu_page(
			'cp-post-permalinks',
			__( 'Taxonomies Permalinks', 'custom-permalinks' ),
			__( 'Taxonomies Permalinks', 'custom-permalinks' ),
			'cp_view_category_permalinks',
			'cp-taxonomy-permalinks',
			array( $this, 'taxonomy_permalinks_page' )
		);
		$post_settings_page       = add_submenu_page(
			'cp-post-permalinks',
			__( 'Custom Permalinks Settings', 'custom-permalinks' ),
			__( 'Settings', 'custom-permalinks' ),
			'custom_permalinks_post_settings',
			Custom_Permalinks_Settings_Page::SLUG,
			array( $this, 'post_settings_page' )
		);
		$tools_page               = add_submenu_page(
			'cp-post-permalinks',
			__( 'Custom Permalinks Tools', 'custom-permalinks' ),
			__( 'Tools', 'custom-permalinks' ),
			Custom_Permalinks_Tools_Page::CAPABILITY,
			Custom_Permalinks_Tools_Page::SLUG,
			array( $this, 'tools_page' )
		);
		$about_page               = add_submenu_page(
			'cp-post-permalinks',
			__( 'About Custom Permalinks', 'custom-permalinks' ),
			__( 'About', 'custom-permalinks' ),
			'install_plugins',
			'cp-about-plugins',
			array( $this, 'about_plugin' )
		);

		add_action(
			'admin_print_scripts-' . $tools_page,
			array( 'Custom_Permalinks_Tools_Page', 'enqueue' )
		);
		add_action(
			'load-' . $post_permalinks_hook,
			'Custom_Permalinks_Post_Types_Table::instance'
		);
		add_action(
			'load-' . $taxonomy_permalinks_hook,
			'Custom_Permalinks_Taxonomies_Table::instance'
		);
		add_action(
			'admin_print_styles-' . $post_settings_page,
			array( $this, 'add_post_settings_style' )
		);
		add_action(
			'admin_print_styles-' . $about_page . '',
			array( $this, 'add_about_style' )
		);
	}

	/**
	 * Add post settings page style.
	 *
	 * @since 3.0.0
	 */
	public function add_post_settings_style() {
		wp_enqueue_script(
			'custom-permalinks-post-settings',
			plugins_url(
				'/assets/js/post-settings' . $this->js_file_suffix,
				CUSTOM_PERMALINKS_FILE
			),
			array(),
			CUSTOM_PERMALINKS_VERSION,
			array(
				'strategy'  => 'async',
				'in_footer' => true,
			)
		);

		wp_enqueue_style(
			'custom-permalinks-post-settings',
			plugins_url(
				'/assets/css/post-settings' . $this->css_file_suffix,
				CUSTOM_PERMALINKS_FILE
			),
			array(),
			CUSTOM_PERMALINKS_VERSION
		);
	}

	/**
	 * Add about page style.
	 *
	 * @since 2.0.0
	 * @access public
	 *
	 * @return void
	 */
	public function add_about_style() {
		wp_enqueue_style(
			'custom-permalinks-about-style',
			plugins_url(
				'/assets/css/about-plugins' . $this->css_file_suffix,
				CUSTOM_PERMALINKS_FILE
			),
			array(),
			CUSTOM_PERMALINKS_VERSION
		);
	}

	/**
	 * Calls another Function which shows the Post Types Permalinks Page.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @return void
	 */
	public function post_permalinks_page() {
		Custom_Permalinks_Post_Types_Table::output();

		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
	}

	/**
	 * Calls another Function which shows the Taxonomies Permalinks Page.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @return void
	 */
	public function taxonomy_permalinks_page() {
		Custom_Permalinks_Taxonomies_Table::output();

		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
	}

	/**
	 * Shows the tabbed Settings page.
	 *
	 * @since 3.0.0
	 */
	public function post_settings_page() {
		Custom_Permalinks_Settings_Page::output();

		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
	}

	/**
	 * Shows the tabbed Tools page.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public function tools_page() {
		Custom_Permalinks_Tools_Page::output();

		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
	}

	/**
	 * Add About Plugins Page.
	 *
	 * @since 1.2.11
	 * @access public
	 *
	 * @return void
	 */
	public function about_plugin() {
		include_once CUSTOM_PERMALINKS_PATH . 'admin/class-custom-permalinks-about.php';
		new Custom_Permalinks_About();

		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
	}

	/**
	 * Add Plugin Support and Follow Message in the footer of Admin Pages.
	 *
	 * @since 1.2.11
	 * @access public
	 *
	 * @return string Shows version, website link and twitter.
	 */
	public function admin_footer_text() {
		$cp_footer_text = __( 'Custom Permalinks version', 'custom-permalinks' ) .
		' ' . CUSTOM_PERMALINKS_VERSION . ' ' .
		__( 'by', 'custom-permalinks' ) .
		' <a href="https://www.yasglobal.com/" target="_blank">' .
			__( 'Sami Ahmed Siddiqui', 'custom-permalinks' ) .
		'</a>' .
		' - ' .
		'<a href="https://wordpress.org/support/plugin/custom-permalinks" target="_blank">' .
			__( 'Support forums', 'custom-permalinks' ) .
		'</a>' .
		' - ' .
		'Follow on Twitter:' .
		' <a href="https://twitter.com/samisiddiqui91" target="_blank">' .
			__( 'Sami Ahmed Siddiqui', 'custom-permalinks' ) .
		'</a>';

		return $cp_footer_text;
	}

	/**
	 * Add About and Premium Settings Page Link on the Plugin Page under the
	 * Plugin Name.
	 *
	 * @since 1.2.11
	 * @access public
	 *
	 * @param array $links Contains the Plugin Basic Link (Activate/Deactivate/Delete).
	 *
	 * @return array Plugin Basic Links and added some customer link for Settings,
	 * Contact, and About.
	 */
	public function settings_link( $links ) {
		$about_link   = '<a href="admin.php?page=cp-about-plugins" target="_blank">' .
			__( 'About', 'custom-permalinks' ) .
		'</a>';
		$support_link = '<a href="https://www.custompermalinks.com/#pricing-section" target="_blank">' .
			__( 'Premium Support', 'custom-permalinks' ) .
		'</a>';
		$contact_link = '<a href="https://www.custompermalinks.com/contact-us/" target="_blank">' .
			__( 'Contact', 'custom-permalinks' ) .
		'</a>';

		array_unshift( $links, $contact_link );
		array_unshift( $links, $support_link );
		array_unshift( $links, $about_link );

		if ( current_user_can( 'custom_permalinks_post_settings' ) ) {
			array_unshift(
				$links,
				'<a href="' . esc_url( Custom_Permalinks_Settings_Page::url() ) . '">' . __( 'Settings', 'custom-permalinks' ) . '</a>'
			);
		}

		return $links;
	}

	/**
	 * Add Privacy Policy about the Plugin.
	 *
	 * @since 1.2.23
	 * @access public
	 *
	 * @return void
	 */
	public function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$cp_privacy = esc_html__(
			'This plugin collect information about the site like URL, WordPress version etc. This plugin doesn\'t collect any user related information. To have any kind of further query please feel free to',
			'custom-permalinks'
		);
		$cp_privacy = $cp_privacy .
		' <a href="https://www.custompermalinks.com/contact-us/" target="_blank">' .
			esc_html__( 'contact us', 'custom-permalinks' ) .
		'</a>';

		wp_add_privacy_policy_content(
			'Custom Permalinks',
			wp_kses_post( wpautop( $cp_privacy, false ) )
		);
	}
}

new Custom_Permalinks_Admin();
