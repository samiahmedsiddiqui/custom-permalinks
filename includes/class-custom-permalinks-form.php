<?php
/**
 * Custom Permalinks Form.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class that shows permalink form on edit post/category and saves it.
 */
class Custom_Permalinks_Form {

	/**
	 * Nonce action prefix for the post form, followed by the post ID.
	 *
	 * Post and term IDs overlap, so each form needs its own action.
	 *
	 * @var string
	 */
	const POST_NONCE_ACTION = 'custom-permalinks-edit-post_';

	/**
	 * Nonce action prefix for the term form, followed by the term ID or taxonomy.
	 *
	 * @var string
	 */
	const TERM_NONCE_ACTION = 'custom-permalinks-edit-term_';

	/**
	 * Option holding the post types turned off on the settings page.
	 *
	 * @since 3.4.0
	 *
	 * @var string
	 */
	const DISABLED_POST_TYPES_OPTION = 'custom_permalinks_disabled_post_types';

	/**
	 * JS file suffix extension.
	 *
	 * @var string
	 */
	private $js_file_suffix = '.min.js';

	/**
	 * Decide whether to show metabox or override WordPress default Permalink box.
	 *
	 * @var int
	 */
	private $permalink_metabox = 0;

	/**
	 * Slug, parent and status of posts being updated, keyed by post ID.
	 *
	 * @var array[]
	 */
	private $post_locations = array();

	/**
	 * Initialize WordPress Hooks.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'permalink_edit_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_post' ), 10, 3 );
		add_action( 'pre_post_update', array( $this, 'remember_post_location' ), 10, 1 );
		add_action( 'wp_insert_post', array( $this, 'free_post_default_link' ), 20, 3 );
		add_action( 'pmxi_saved_post', array( $this, 'pmxi_post_permalink' ), 10, 3 );
		add_action(
			'custom_permalinks_generate_post_permalink',
			array( $this, 'generate_post_permalink' ),
			10,
			1
		);
		add_action( 'delete_post', array( $this, 'delete_permalink' ), 10 );
		add_action( 'category_add_form', array( $this, 'term_options' ) );
		add_action( 'category_edit_form', array( $this, 'term_options' ) );
		add_action( 'post_tag_add_form', array( $this, 'term_options' ) );
		add_action( 'post_tag_edit_form', array( $this, 'term_options' ) );
		add_action( 'created_term', array( $this, 'save_term' ) );
		add_action( 'edited_term', array( $this, 'save_term' ) );
		add_action( 'delete_term', array( $this, 'delete_term_permalink' ) );
		add_action( 'rest_api_init', array( $this, 'rest_edit_form' ) );
		add_action(
			'update_option_page_on_front',
			array( $this, 'static_homepage' ),
			10,
			2
		);

		add_filter(
			'get_sample_permalink_html',
			array( $this, 'sample_permalink_html' ),
			10,
			2
		);
		add_filter( 'is_protected_meta', array( $this, 'protect_meta' ), 10, 2 );

		// Refresh the cached permalink lookups and lists whenever a permalink changes.
		add_action( 'added_post_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'added_term_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'updated_term_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'deleted_term_meta', array( $this, 'post_meta_changed' ), 10, 3 );
		add_action( 'trashed_post', array( $this, 'post_status_changed' ) );
		add_action( 'untrashed_post', array( $this, 'restore_permalink' ), 5 );
		add_action( 'untrashed_post', array( $this, 'post_status_changed' ) );
		add_action( 'add_option_custom_permalink_table', array( $this, 'clear_list_cache' ) );
		add_action( 'update_option_custom_permalink_table', array( $this, 'clear_list_cache' ) );
	}

	/**
	 * Clear the permalink caches when a post or term permalink changes.
	 *
	 * @since 3.3.0
	 * @access public
	 *
	 * @param int|array $meta_id   Meta ID(s).
	 * @param int       $object_id Post or term ID.
	 * @param string    $meta_key  Meta key.
	 *
	 * @return void
	 */
	public function post_meta_changed( $meta_id, $object_id, $meta_key ) {
		if ( 'custom_permalink' === $meta_key || Custom_Permalinks_Redirects::META_KEY === $meta_key ) {
			$this->clear_list_cache();
		}
	}

	/**
	 * Clear the permalink caches when a post with a custom permalink is trashed or restored.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function post_status_changed( $post_id ) {
		if ( '' !== get_post_meta( $post_id, 'custom_permalink', true ) ) {
			$this->clear_list_cache();
		}
	}

	/**
	 * Add a number to a restored post's custom permalink if another post or term took it.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function restore_permalink( $post_id ) {
		$permalink = get_post_meta( $post_id, 'custom_permalink', true );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$language_code = get_post_meta( $post_id, 'custom_permalink_language', true );
		if ( '' === $language_code ) {
			$language_code = null;
		}

		$free = $this->check_permalink_exists( $post_id, $permalink, $language_code );
		if ( $free !== $permalink ) {
			update_post_meta( $post_id, 'custom_permalink', $free );
		}
	}

	/**
	 * Invalidate the cached permalink lookups and lists.
	 *
	 * @since 3.3.0
	 * @access public
	 *
	 * @return void
	 */
	public function clear_list_cache() {
		wp_cache_delete( 'last_changed', 'custom_permalinks' );
	}

	/**
	 * Check whether the post type is turned on in the plugin settings.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string $post_type Post type name.
	 *
	 * @return bool True unless the post type was turned off.
	 */
	public static function is_post_type_enabled( $post_type ) {
		$disabled = get_option( self::DISABLED_POST_TYPES_OPTION, array() );

		return ! is_array( $disabled ) || ! in_array( $post_type, $disabled, true );
	}

	/**
	 * Check whether the permalink can be customized/generates on this post or not.
	 *
	 * @since 1.6.0
	 * @access private
	 *
	 * @param object $post WP Post Object.
	 *
	 * return bool Whether Custom Permalink is customizable or not.
	 */
	private function is_permalink_customizable( $post ) {
		if ( ! ( $post instanceof WP_Post ) ) {
			return false;
		}

		$exclude_post_types = apply_filters(
			'custom_permalinks_exclude_post_type',
			$post->post_type
		);

		/*
		 * Exclude custom permalink `form` from any post(s) if filter returns `true`.
		 *
		 * @since 1.6.0
		 */
		$exclude_posts     = apply_filters(
			'custom_permalinks_exclude_posts',
			$post
		);
		$post_types        = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);
		$public_post_types = array();

		foreach ( $post_types as $post_type_name => $single ) {
			// Check conditions for accessible single post URLs.
			if ( 'page' === $post_type_name || 'post' === $post_type_name ) {
				$public_post_types[ $post_type_name ] = $single;
			} elseif ( $single->publicly_queryable && $single->rewrite ) {
				$public_post_types[ $post_type_name ] = $single;
			}
		}

		$check_availability = true;
		if ( isset( $this->permalink_metabox ) && 1 === $this->permalink_metabox ) {
			$check_availability = false;
		} elseif ( 'attachment' === $post->post_type ) {
			$check_availability = false;
		} elseif ( intval( get_option( 'page_on_front' ) ) === $post->ID ) {
			$check_availability = false;
		} elseif ( ! isset( $public_post_types[ $post->post_type ] ) ) {
			$check_availability = false;
		} elseif ( '__true' === $exclude_post_types ) {
			$check_availability = false;
		} elseif ( ! self::is_post_type_enabled( $post->post_type ) ) {
			$check_availability = false;
		} elseif ( is_bool( $exclude_posts ) && $exclude_posts ) {
			$check_availability = false;
		}

		return $check_availability;
	}

	/**
	 * Register meta box(es).
	 *
	 * @since 1.4.0
	 * @access public
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post being edited.
	 *
	 * @return void
	 */
	public function permalink_edit_box( $post_type = '', $post = null ) {
		// Pin the edited post; global $post may be changed by other loops before render.
		$post_id = $post instanceof WP_Post ? $post->ID : 0;

		add_meta_box(
			'custom-permalinks-edit-box',
			__( 'Custom Permalinks', 'custom-permalinks' ),
			array( $this, 'meta_edit_form' ),
			null,
			'normal',
			'high',
			array(
				'__back_compat_meta_box' => false,
				'post_id'                => $post_id,
			)
		);
	}

	/**
	 * Set the meta_keys to protected which is created by the plugin.
	 *
	 * @since 1.4.0
	 * @access public
	 *
	 * @param bool   $is_protected Whether the key is protected or not.
	 * @param string $meta_key Meta key.
	 *
	 * @return bool `true` for the custom_permalink key.
	 */
	public function protect_meta( $is_protected, $meta_key ) {
		if ( 'custom_permalink' === $meta_key || Custom_Permalinks_Redirects::META_KEY === $meta_key ) {
			$is_protected = true;
		}

		return $is_protected;
	}

	/**
	 * Sanitize given string to make it standard URL. It's a copy of default
	 * `sanitize_title_with_dashes` function with few changes.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @param string      $permalink     String that needs to be sanitized.
	 * @param string|null $language_code Language code.
	 *
	 * @return string Sanitized permalink.
	 */
	private function sanitize_permalink( $permalink, $language_code ) {
		/*
		 * Add Capability to allow Accents letter (if required). By default, It is
		 * disabled.
		 */
		$check_accents_filter = apply_filters( 'custom_permalinks_allow_accents', (bool) Custom_Permalinks_Settings::get( 'allow_accents' ) );

		/*
		 * Add Capability to allow Capital letter (if required). By default, It is
		 * disabled.
		 */
		$check_caps_filter = apply_filters( 'custom_permalinks_allow_caps', (bool) Custom_Permalinks_Settings::get( 'allow_caps' ) );

		$allow_accents = false;
		$allow_caps    = false;

		if ( is_bool( $check_accents_filter ) && $check_accents_filter ) {
			$allow_accents = $check_accents_filter;
		}

		if ( is_bool( $check_caps_filter ) && $check_caps_filter ) {
			$allow_caps = $check_caps_filter;
		}

		if ( ! $allow_accents ) {
			$permalink = remove_accents( $permalink );
		}

		if ( empty( $language_code ) ) {
			$language_code = get_locale();
		}

		$permalink = wp_strip_all_tags( $permalink );
		// Preserve escaped octets.
		$permalink = preg_replace( '|%([a-fA-F0-9][a-fA-F0-9])|', '---$1---', $permalink );
		// Remove percent signs that are not part of an octet.
		$permalink = str_replace( '%', '', $permalink );
		// Restore octets.
		$permalink = preg_replace( '|---([a-fA-F0-9][a-fA-F0-9])---|', '%$1', $permalink );

		if ( preg_match( '/^en(?:[-_]|$)/', $language_code ) ) {
			if ( function_exists( 'wp_is_valid_utf8' ) ) {
				$is_utf8 = wp_is_valid_utf8( $permalink );
			} else {
				// phpcs:ignore WordPress.WP.DeprecatedFunctions.seems_utf8Found -- Fallback for WP < 6.9.
				$is_utf8 = seems_utf8( $permalink );
			}

			if ( $is_utf8 ) {
				if ( ! $allow_accents ) {
					if ( function_exists( 'mb_strtolower' ) ) {
						if ( ! $allow_caps ) {
							$permalink = mb_strtolower( $permalink, 'UTF-8' );
						}
					}
					$permalink = utf8_uri_encode( $permalink );
				}
			}
		}

		if ( ! $allow_caps ) {
			$permalink = strtolower( $permalink );
		}

		// Convert &nbsp, &ndash, and &mdash to hyphens.
		$permalink = str_replace( array( '%c2%a0', '%e2%80%93', '%e2%80%94' ), '-', $permalink );
		// Convert &nbsp, &ndash, and &mdash HTML entities to hyphens.
		$permalink = str_replace( array( '&nbsp;', '&#160;', '&ndash;', '&#8211;', '&mdash;', '&#8212;' ), '-', $permalink );

		// Strip these characters entirely.
		$permalink = str_replace(
			array(
				// Soft hyphens.
				'%c2%ad',
				// &iexcl and &iquest.
				'%c2%a1',
				'%c2%bf',
				// Angle quotes.
				'%c2%ab',
				'%c2%bb',
				'%e2%80%b9',
				'%e2%80%ba',
				// Curly quotes.
				'%e2%80%98',
				'%e2%80%99',
				'%e2%80%9c',
				'%e2%80%9d',
				'%e2%80%9a',
				'%e2%80%9b',
				'%e2%80%9e',
				'%e2%80%9f',
				// Bullet.
				'%e2%80%a2',
				// Copy, &reg, &deg, HORIZONTAL ELLIPSIS, and &trade.
				'%c2%a9',
				'%c2%ae',
				'%c2%b0',
				'%e2%80%a6',
				'%e2%84%a2',
				// Acute accents.
				'%c2%b4',
				'%cb%8a',
				'%cc%81',
				'%cd%81',
				// Grave accent, macron, caron.
				'%cc%80',
				'%cc%84',
				'%cc%8c',
			),
			'',
			$permalink
		);

		// Convert &times to 'x'.
		$permalink = str_replace( '%c3%97', 'x', $permalink );
		// Kill entities.
		$permalink = preg_replace( '/&.+?;/', '', $permalink );

		// Avoid removing characters of other languages like persian etc.
		if ( preg_match( '/^en(?:[-_]|$)/', $language_code ) ) {
			// Allow Alphanumeric and few symbols only.
			if ( ! $allow_caps ) {
				$permalink = preg_replace( '/[^%a-z0-9 \.\/_-]/', '', $permalink );
			} else {
				// Allow Capital letters.
				$permalink = preg_replace( '/[^%a-zA-Z0-9 \.\/_-]/', '', $permalink );
			}
		} else {
			$reserved_chars = array(
				'(',
				')',
				'[',
				']',
			);
			$unsafe_chars   = array(
				'<',
				'>',
				'{',
				'}',
				'|',
				'`',
				'^',
				'\\',
			);

			$permalink = str_replace( $reserved_chars, '', $permalink );
			$permalink = str_replace( $unsafe_chars, '', $permalink );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode
			$permalink = urlencode( $permalink );
			// Replace encoded slash input with slash.
			$permalink = str_replace( '%2F', '/', $permalink );

			$replace_hyphen = array( '%20', '%2B', '+' );
			$split_path     = explode( '%3F', $permalink );
			if ( 1 < count( $split_path ) ) {
				// Replace encoded space and plus input with hyphen.
				$replaced_path = str_replace( $replace_hyphen, '-', $split_path[0] );
				$replaced_path = preg_replace( '/(\-+)/', '-', $replaced_path );
				$permalink     = str_replace(
					$split_path[0],
					$replaced_path,
					$permalink
				);
			} else {
				// Replace encoded space and plus input with hyphen.
				$permalink = str_replace( $replace_hyphen, '-', $permalink );
				$permalink = preg_replace( '/(\-+)/', '-', $permalink );
			}
		}

		$permalink = preg_replace( '/\s+/', '-', $permalink );
		$permalink = preg_replace( '/(\-+)/', '-', $permalink );
		$permalink = str_replace( '-/', '/', $permalink );
		$permalink = str_replace( '/-', '/', $permalink );

		/*
		 * Avoid trimming hyphens if filter returns `false`.
		 *
		 * @since 2.4.0
		 */
		$trim_hyphen = apply_filters( 'custom_permalinks_redundant_hyphens', (bool) Custom_Permalinks_Settings::get( 'keep_hyphens' ) );
		if ( ! is_bool( $trim_hyphen ) || ! $trim_hyphen ) {
			$permalink = trim( $permalink, '-' );
		}

		return $permalink;
	}

	/**
	 * Check whether the permalink exists or not. If exists append unique number
	 * at the end of it to prevent making duplicate permalinks.
	 *
	 * @since 3.0.0
	 * @access private
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $permalink     Permalink which is going to be set.
	 * @param string $language_code Page Language if multi-langauge is enabled.
	 *
	 * @return string
	 */
	private function check_permalink_exists( $post_id, $permalink, $language_code ) {
		global $wpdb;

		$trailing_slash = substr( $permalink, -1 );
		if ( '/' === $trailing_slash ) {
			$permalink = rtrim( $permalink, '/' );
		}

		$append_number  = 1;
		$init_permalink = $permalink;
		while ( 1 ) {
			// First, check permalink before appending number.
			if ( 1 < $append_number ) {
				$permalink = $init_permalink . '-' . $append_number;
			}

			if ( null !== $language_code ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$existing_url_ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT pm.`post_id` FROM $wpdb->postmeta AS pm
						INNER JOIN $wpdb->posts AS p ON (p.`ID` = pm.`post_id`)
						WHERE pm.`post_id` != %d
							AND pm.`meta_key` = 'custom_permalink'
							AND p.`post_status` NOT IN ('inherit', 'trash')
							AND (pm.`meta_value` = %s OR pm.`meta_value` = %s)",
						$post_id,
						$permalink,
						$permalink . '/'
					)
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching

				$check_exist_url = null;
				foreach ( $existing_url_ids as $existing_url_id ) {
					$existing_url_lang = get_post_meta( $existing_url_id, 'custom_permalink_language', true );
					if ( $existing_url_lang === $language_code ) {
						$check_exist_url = 1;
						break;
					}
				}
			} else {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$check_exist_url = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(pm.`post_id`) FROM $wpdb->postmeta AS pm
						INNER JOIN $wpdb->posts AS p ON (p.`ID` = pm.`post_id`)
						WHERE pm.`post_id` != %d
							AND pm.`meta_key` = 'custom_permalink'
							AND p.`post_status` NOT IN ('inherit', 'trash')
							AND (pm.`meta_value` = %s OR pm.`meta_value` = %s)",
						$post_id,
						$permalink,
						$permalink . '/'
					)
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching
			}

			// Check URL should not be duplicated in any post Permalink.
			if ( empty( $check_exist_url ) ) {
				// Only check native permalinks to prevent an infinite loop.
				Custom_Permalinks_Frontend::$skip_url_to_postid = true;
				try {
					$existing_post_id = url_to_postid( $permalink );
				} finally {
					Custom_Permalinks_Frontend::$skip_url_to_postid = false;
				}

				// Attachments don't conflict: the custom permalink is served first.
				if ( ( 0 === $existing_post_id
						|| $post_id === $existing_post_id
						|| 'attachment' === get_post_type( $existing_post_id ) )
					&& ! Custom_Permalinks_Terms::is_path_used_by_term( $permalink )
				) {
					break;
				}
			}

			++$append_number;
		}

		if ( '/' === $trailing_slash ) {
			$permalink = $permalink . '/';
		}

		if ( 0 === strpos( $permalink, '/' ) ) {
			$permalink = substr( $permalink, 1 );
		}

		return $permalink;
	}

	/**
	 * Save per-post options.
	 *
	 * @access public
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated or not.
	 */
	public function save_post( $post_id, $post, $update ) {
		if ( ! is_object( $post ) || false === $this->is_permalink_customizable( $post ) ) {
			return;
		}

		/*
		 * Enable permalink regeneration on creating new post if permalink structure
		 * is defined for the post type.
		 */
		if ( ! $update ) {
			$permalink_structure = '';
			$post_types_settings = get_option( 'custom_permalinks_post_types_settings', array() );

			if ( isset( $post_types_settings[ $post->post_type ] ) ) {
				$permalink_structure = $post_types_settings[ $post->post_type ];
			}

			/*
			 * Permalink structure is not defined in the Plugin Settings.
			 */
			if ( ! empty( $permalink_structure ) ) {
				// Make it 1 to keep generating permalink on updating the post.
				update_post_meta( $post_id, 'custom_permalink_regenerate_status', 1 );
			}
		}

		if ( 'auto-draft' === sanitize_title( $post->post_title ) ) {
			return;
		}

		if ( isset( $_REQUEST['_custom_permalinks_post_nonce'] )
			&& isset( $_REQUEST['custom_permalink'] )
		) {
			$action = self::POST_NONCE_ACTION . $post_id;
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! wp_verify_nonce( $_REQUEST['_custom_permalinks_post_nonce'], $action ) ) {
				return;
			}
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}

		if ( 'inherit' === $post->post_status ) {
			$post_parent_id = $post->post_parent;
			if ( ! empty( $post_parent_id ) ) {
				$post_id = $post_parent_id;
				$post    = get_post( $post_parent_id );
			}
		}

		$current_permalink = get_post_meta( $post_id, 'custom_permalink', true );
		$is_refresh        = get_post_meta( $post_id, 'custom_permalink_regenerate_status', true );

		// Make it 0 if not exist.
		if ( empty( $is_refresh ) ) {
			$is_refresh = 0;
		}

		/*
		 * Use a local copy of the requested permalink instead of mutating the
		 * `$_REQUEST` superglobal. Bulk actions (e.g. WooCommerce/WordPress
		 * bulk edit) call `wp_update_post()` for every selected post within
		 * the same request, so writing back to `$_REQUEST` here would leak
		 * one post's permalink into the next post processed in that request.
		 */
		$requested_permalink = isset( $_REQUEST['custom_permalink'] ) && current_user_can( 'edit_post', $post_id )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			? $_REQUEST['custom_permalink']
			: null;

		/*
		 * Make sure that the post saved from quick edit form or from regeneration
		 * code so, just make the $requested_permalink same as $current_permalink
		 * to regenerate permalink if applicable.
		 */
		if ( null === $requested_permalink || false === $update ) {
			$requested_permalink = $current_permalink;
		}

		$is_regenerated = false;
		if ( 'trash' !== $post->post_status
			&& $current_permalink === $requested_permalink
			&& 1 === (int) $is_refresh
		) {
			$cp_post_permalinks  = new Custom_Permalinks_Generate_Post_Permalinks();
			$generated_permalink = $cp_post_permalinks->generate( $post_id, $post );

			if ( false !== $generated_permalink ) {
				$requested_permalink = $generated_permalink;
				$is_regenerated      = true;
			}
		}

		$cp_frontend   = new Custom_Permalinks_Frontend();
		$original_link = $cp_frontend->original_post_link( $post_id );
		if ( ! empty( $requested_permalink )
			&& $requested_permalink !== $original_link
			&& $requested_permalink !== $current_permalink
		) {
			$language_code = apply_filters(
				'wpml_element_language_code',
				null,
				array(
					'element_id'   => $post_id,
					'element_type' => $post->post_type,
				)
			);
			if ( null !== $language_code ) {
				update_post_meta( $post_id, 'custom_permalink_language', $language_code );
			} else {
				delete_metadata( 'post', $post_id, 'custom_permalink_language' );
			}

			$permalink = $this->sanitize_permalink(
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				wp_unslash( $requested_permalink ),
				$language_code
			);
			$permalink = $this->check_permalink_exists( $post_id, $permalink, $language_code );
			$permalink = apply_filters(
				'custom_permalink_before_saving',
				$permalink,
				$post_id,
				$language_code
			);

			// Keep the previous permalink rather than take over a WordPress URL.
			if ( Custom_Permalinks_Frontend::is_reserved_path( $permalink ) ) {
				return;
			}

			update_post_meta( $post_id, 'custom_permalink', $permalink );

			// If true means it triggers from the regeneration code so don't override it.
			if ( ! $is_regenerated ) {
				// Delete to prevent generating permalink on updating the post.
				delete_post_meta( $post_id, 'custom_permalink_regenerate_status' );
			}
		} elseif ( '' === $requested_permalink && '' !== $current_permalink ) {
			delete_post_meta( $post_id, 'custom_permalink' );
			delete_metadata( 'post', $post_id, 'custom_permalink_language' );
			delete_post_meta( $post_id, 'custom_permalink_regenerate_status' );
		}
	}

	/**
	 * This action fires when WP All Import saves a post of any type.
	 *
	 * @since 3.0.0
	 * @access public
	 *
	 * @param int              $post_id   The ID of the item (post/user/taxonomy) saved or updated.
	 * @param SimpleXMLElement $xml_node  The libxml resource of the current XML element.
	 * @param int|bool         $is_update Returns 0 for new item 1 for updated item.
	 *
	 * @return void
	 */
	public function pmxi_post_permalink( $post_id, $xml_node, $is_update ) {
		$post = get_post( $post_id );
		if ( is_object( $post ) && isset( $post->post_type ) ) {
			$updated = false;
			if ( $is_update ) {
				$updated = true;
			}

			$this->save_post( $post_id, $post, $updated );
		}
	}

	/**
	 * Generates post permalink for the provided post id.
	 *
	 * @since 3.0.0
	 * @access public
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function generate_post_permalink( $post_id ) {
		$post = get_post( $post_id );
		if ( is_object( $post ) && isset( $post->post_type ) ) {
			$this->save_post( $post_id, $post, false );
		}
	}

	/**
	 * Delete Post Permalink.
	 *
	 * @access public
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function delete_permalink( $post_id ) {
		delete_metadata( 'post', $post_id, 'custom_permalink' );
	}

	/**
	 * Result Permalink HTML Form for classic editor.
	 *
	 * @since 1.6.0
	 * @access private
	 *
	 * @param object $post WP Post Object.
	 *
	 * @return string Permalink Form HTML.
	 */
	private function get_permalink_html( $post ) {
		$cp_frontend = new Custom_Permalinks_Frontend();
		$post_id     = $post->ID;
		$permalink   = get_post_meta( $post_id, 'custom_permalink', true );

		if ( 'page' === $post->post_type ) {
			$original_permalink = $cp_frontend->original_page_link( $post_id );
			$view_post          = __( 'View Page', 'custom-permalinks' );
		} else {
			$post_type_name   = '';
			$post_type_object = get_post_type_object( $post->post_type );
			if ( is_object( $post_type_object ) && isset( $post_type_object->labels )
				&& isset( $post_type_object->labels->singular_name )
			) {
				$post_type_name = ' ' . $post_type_object->labels->singular_name;
			} elseif ( is_object( $post_type_object )
				&& isset( $post_type_object->label )
			) {
				$post_type_name = ' ' . $post_type_object->label;
			}

			$original_permalink = $cp_frontend->original_post_link( $post_id );
			$view_post          = __( 'View', 'custom-permalinks' ) . $post_type_name;
		}

		ob_start();

		$this->get_permalink_form(
			$permalink,
			$original_permalink,
			$post_id,
			false,
			$post->post_name
		);

		$content = ob_get_contents();
		ob_end_clean();

		if ( 'trash' !== $post->post_status ) {
			$home_url = trailingslashit( home_url() );
			if ( isset( $permalink ) && ! empty( $permalink ) ) {
				if ( defined( 'POLYLANG_VERSION' ) ) {
					$home_url = trailingslashit( pll_home_url() );
				}

				$view_post_link = $home_url . $permalink;
			} elseif ( 'draft' === $post->post_status
				|| 'pending' === $post->post_status
			) {
				$view_post      = 'Preview';
				$view_post_link = $home_url . '?';
				if ( 'page' === $post->post_type ) {
					$view_post_link .= 'page_id';
				} elseif ( 'post' === $post->post_type ) {
					$view_post_link .= 'p';
				} else {
					$view_post_link .= 'post_type=' . $post->post_type . '&p';
				}

				$view_post_link .= '=' . $post_id . '&preview=true';
			} else {
				$view_post_link = $home_url . $original_permalink;
			}

			$content .= ' <span id="view-post-btn">' .
				'<a href="' . $view_post_link . '" class="button button-medium" target="_blank">' . $view_post . '</a>' .
			'</span><br>';
		}

		return '<strong>' . __( 'Permalink:', 'custom-permalinks' ) . '</strong> ' . $content
			. Custom_Permalinks_Redirects::edit_screen_html( 'post', $post_id );
	}

	/**
	 * Result Permalink HTML Form for Gutenberg.
	 *
	 * @since 2.6.0
	 * @access private
	 *
	 * @param object $post WP Post Object.
	 *
	 * @return void
	 */
	private function get_permalink_meta_html( $post ) {
		$cp_frontend = new Custom_Permalinks_Frontend();
		$post_id     = $post->ID;
		$permalink   = get_post_meta( $post_id, 'custom_permalink', true );

		if ( 'page' === $post->post_type ) {
			$original_permalink = $cp_frontend->original_page_link( $post_id );
			$view_post          = __( 'View Page', 'custom-permalinks' );
		} else {
			$post_type_name   = '';
			$post_type_object = get_post_type_object( $post->post_type );
			if ( is_object( $post_type_object ) && isset( $post_type_object->labels )
				&& isset( $post_type_object->labels->singular_name )
			) {
				$post_type_name = ' ' . $post_type_object->labels->singular_name;
			} elseif ( is_object( $post_type_object )
				&& isset( $post_type_object->label )
			) {
				$post_type_name = ' ' . $post_type_object->label;
			}

			$original_permalink = $cp_frontend->original_post_link( $post_id );
			$view_post          = __( 'View', 'custom-permalinks' ) . $post_type_name;
		}

		echo '<strong>' . esc_html__( 'Permalink:', 'custom-permalinks' ) . '</strong> ';

		$this->get_permalink_form(
			$permalink,
			$original_permalink,
			$post_id,
			false,
			$post->post_name
		);

		if ( 'trash' !== $post->post_status ) {
			$home_url = trailingslashit( home_url() );
			if ( isset( $permalink ) && ! empty( $permalink ) ) {
				if ( defined( 'POLYLANG_VERSION' ) ) {
					$home_url = trailingslashit( pll_home_url() );
				}

				$view_post_link = $home_url . $permalink;
			} elseif ( 'draft' === $post->post_status
				|| 'pending' === $post->post_status
			) {
				$view_post      = 'Preview';
				$view_post_link = $home_url . '?';
				if ( 'page' === $post->post_type ) {
					$view_post_link .= 'page_id';
				} elseif ( 'post' === $post->post_type ) {
					$view_post_link .= 'p';
				} else {
					$view_post_link .= 'post_type=' . $post->post_type . '&p';
				}
					$view_post_link .= '=' . $post_id . '&preview=true';
			} else {
				$view_post_link = $home_url . $original_permalink;
			}
			?>

			<span id="view-post-btn">
				<a href="<?php echo esc_url( $view_post_link ); ?>" class="button button-medium" target="_blank">
					<?php echo esc_html( $view_post ); ?>
				</a>
			</span>
			<br>
			<style>.editor-post-permalink,.cp-permalink-hidden{display:none;}</style>

			<?php
		}

		echo Custom_Permalinks_Redirects::edit_screen_html( 'post', $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
	}

	/**
	 * Per-post/page options (WordPress > 2.9).
	 *
	 * @access public
	 *
	 * @param string $html WP Post Permalink HTML.
	 * @param int    $post_id Post ID.
	 *
	 * @return string Edit Form string.
	 */
	public function sample_permalink_html( $html, $post_id ) {
		$post = get_post( $post_id );

		$is_customizable         = $this->is_permalink_customizable( $post );
		$this->permalink_metabox = 1;
		if ( false === $is_customizable ) {
			return $html;
		}

		return $this->get_permalink_html( $post );
	}

	/**
	 * Adds the Permalink Edit Meta box for the user with validating the
	 * PostTypes to make compatibility with Gutenberg.
	 *
	 * @access public
	 *
	 * @param object $post    WP Post Object.
	 * @param array  $metabox Meta box arguments.
	 *
	 * @return void
	 */
	public function meta_edit_form( $post, $metabox = array() ) {
		if ( ! empty( $metabox['args']['post_id'] ) ) {
			$post = get_post( $metabox['args']['post_id'] );
		}

		$is_customizable = $this->is_permalink_customizable( $post );
		if ( false === $is_customizable ) {
			wp_enqueue_script(
				'custom-permalinks-form',
				plugins_url(
					'/assets/js/script-form' . $this->js_file_suffix,
					CUSTOM_PERMALINKS_FILE
				),
				array(),
				CUSTOM_PERMALINKS_VERSION,
				true
			);

			return;
		}

		$screen = get_current_screen();
		if ( 'add' === $screen->action ) {
			echo '<input value="add" type="hidden" name="custom-permalinks-add" id="custom-permalinks-add" />';
		}

		$this->get_permalink_meta_html( $post );
	}

	/**
	 * Per-category/tag options.
	 *
	 * @access public
	 *
	 * @param object|string $tag Current taxonomy term object for Edit form
	 *                           otherwise the taxonomy slug.
	 *
	 * @return void
	 */
	public function term_options( $tag ) {
		$permalink          = '';
		$original_permalink = '';

		if ( is_object( $tag ) && isset( $tag->term_id ) ) {
			$cp_frontend = new Custom_Permalinks_Frontend();
			if ( $tag->term_id ) {
				$permalink          = $cp_frontend->term_permalink( $tag->term_id );
				$original_permalink = $cp_frontend->original_term_link(
					$tag->term_id
				);
			}

			$this->get_permalink_form( $permalink, $original_permalink, $tag->term_id );
			if ( $tag->term_id ) {
				echo Custom_Permalinks_Redirects::edit_screen_html( 'term', $tag->term_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
			}
		} else {
			$this->get_permalink_form( $permalink, $original_permalink, $tag );
		}

		// Move the save button to above this form.
		wp_enqueue_script( 'jquery' );
		?>
		<script type="text/javascript">
		jQuery(document).ready(function() {
			var button = jQuery('#custom_permalink_form').parent().find('.submit');
			button.remove().insertAfter(jQuery('#custom_permalink_form'));
		});
		</script>
		<?php
	}

	/**
	 * Helper function to render form.
	 *
	 * @access private
	 *
	 * @param string     $permalink Permalink which is created by the plugin.
	 * @param string     $original  Permalink which set by WordPress.
	 * @param int|string $id        Post ID for Posts, Pages and custom post
	 *                              types, Term ID for Taxonomy Edit form and
	 *                              taxonomy slug in case of term add.
	 * @param bool       $render_containers Shows Post/Term Edit.
	 * @param string     $postname          Post Name.
	 *
	 * @return void
	 */
	private function get_permalink_form(
		$permalink,
		$original,
		$id,
		$render_containers = true,
		$postname = ''
	) {
		$base_url          = trailingslashit( home_url() );
		$encoded_permalink = htmlspecialchars( urldecode( $permalink ) );
		$home_url          = trailingslashit( home_url() );

		if ( defined( 'POLYLANG_VERSION' ) ) {
			$home_url = trailingslashit( pll_home_url() );
		}

		if ( $render_containers ) {
			wp_nonce_field(
				self::TERM_NONCE_ACTION . $id,
				'_custom_permalinks_term_nonce',
				false,
				true
			);
		} else {
			wp_nonce_field(
				self::POST_NONCE_ACTION . $id,
				'_custom_permalinks_post_nonce',
				false,
				true
			);
		}
		?>

		<input value="<?php echo esc_url( $base_url ); ?>" type="hidden" name="custom_permalinks_base_url" id="custom_permalinks_base_url" />
		<input value="<?php echo esc_url( $home_url ); ?>" type="hidden" name="custom_permalinks_home_url" id="custom_permalinks_home_url" />
		<input value="<?php echo esc_attr( $encoded_permalink ); ?>" type="hidden" name="custom_permalink" id="custom_permalink" />

		<?php
		if ( $render_containers ) :
			?>
			<table class="form-table" id="custom_permalink_form">
				<tr>
					<th scope="row">
						<label for="custom-permalinks-post-slug"><?php esc_html_e( 'Custom Permalink', 'custom-permalinks' ); ?></label>
					</th>
					<td>
			<?php
		endif;

		if ( '' === $permalink ) {
			$original = $this->check_conflicts( $original );
		}

		$original_encoded_url = '';
		if ( $original ) {
			$original_encoded_url = htmlspecialchars( urldecode( $original ) );
		}

		if ( $permalink ) {
			$post_slug = htmlspecialchars( urldecode( $permalink ) );
		} else {
			$post_slug = $original_encoded_url;
		}

		wp_enqueue_script(
			'custom-permalinks-form',
			plugins_url(
				'/assets/js/script-form' . $this->js_file_suffix,
				CUSTOM_PERMALINKS_FILE
			),
			array(),
			CUSTOM_PERMALINKS_VERSION,
			true
		);
		?>

		<span id="uneditable-permalink"><?php echo esc_url( $home_url ); ?></span>
		<span id="editable-post-name" title="Click to edit this part of the permalink">

		<?php if ( isset( $postname ) && '' !== $postname ) : ?>

			<input type="hidden" id="new-post-slug" class="text" value="<?php echo esc_attr( $postname ); ?>" />

			<?php
		endif;

		$field_style = 'width: 250px;';
		if ( ! $permalink ) {
			$field_style .= ' color: #646970;';
		}
		?>

		<input type="hidden" id="original-permalink" value="<?php echo esc_attr( $original_encoded_url ); ?>" />
		<input type="text" id="custom-permalinks-post-slug" class="text" value="<?php echo esc_attr( $post_slug ); ?>" style="<?php echo esc_attr( $field_style ); ?>" />
		</span>

		<?php
		if ( $render_containers ) :
			?>
			<br />
			<small>
				<?php esc_html_e( 'Leave blank to disable', 'custom-permalinks' ); ?>
			</small>
			</td>
			</tr>
			</table>
			<?php
		endif;
	}

	/**
	 * Remember a post's slug, parent and status before it is updated.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public function remember_post_location( $post_id ) {
		$post = get_post( $post_id );
		if ( $post instanceof WP_Post ) {
			$this->post_locations[ $post->ID ] = array( $post->post_name, (int) $post->post_parent, $post->post_status );
		}
	}

	/**
	 * Change a post's slug if a custom permalink already uses its default link.
	 *
	 * Runs only when the post is new, first published, or its slug or parent
	 * changed, so editing a post never moves it or its child pages.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether an existing post was updated.
	 *
	 * @return void
	 */
	public function free_post_default_link( $post_id, $post, $update = false ) {
		global $wpdb;

		$before = isset( $this->post_locations[ $post_id ] ) ? $this->post_locations[ $post_id ] : null;
		unset( $this->post_locations[ $post_id ] );

		$public = array( 'publish', 'future', 'private' );
		if ( $update && $post instanceof WP_Post ) {
			if ( null === $before ) {
				return;
			}

			list( $old_name, $old_parent, $old_status ) = $before;
			if ( $old_name === $post->post_name
				&& (int) $post->post_parent === $old_parent
				&& in_array( $old_status, $public, true )
			) {
				return;
			}
		}

		if ( ! $post instanceof WP_Post
			|| '' === $post->post_name
			|| 'attachment' === $post->post_type
			|| wp_is_post_revision( $post )
			|| ! in_array( $post->post_status, $public, true )
			|| get_post_meta( $post_id, 'custom_permalink', true )
			// A structure will give it a custom permalink.
			|| get_post_meta( $post_id, 'custom_permalink_regenerate_status', true )
		) {
			return;
		}

		$cp_frontend = new Custom_Permalinks_Frontend();
		$path        = trim( $cp_frontend->original_post_link( $post_id ), '/' );
		$slug        = $post->post_name;
		if ( '' === $path || false !== strpos( $path, '?' )
			|| substr( $path, -strlen( $slug ) ) !== $slug
			|| ! Custom_Permalinks_Terms::is_custom_permalink_taken( $path, 0, $post_id )
		) {
			return;
		}

		$candidate = Custom_Permalinks_Terms::free_slug(
			$slug,
			$path,
			function ( $candidate ) use ( $post ) {
				return wp_unique_post_slug( $candidate, $post->ID, $post->post_status, $post->post_type, $post->post_parent ) !== $candidate;
			},
			0,
			$post_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update( $wpdb->posts, array( 'post_name' => $candidate ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	/**
	 * Save term (common to tags and categories).
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public function save_term( $term_id ) {
		$term = get_term( $term_id );

		if ( ! $term instanceof WP_Term
			|| ! isset( $_REQUEST['custom_permalink'] )
			|| ! isset( $_REQUEST['_custom_permalinks_term_nonce'] )
		) {
			return;
		}

		// Users who can only assign terms may still create tags, e.g. over REST.
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$action1 = self::TERM_NONCE_ACTION . $term_id;
		$action2 = self::TERM_NONCE_ACTION . $term->taxonomy;
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( ! wp_verify_nonce( $_REQUEST['_custom_permalinks_term_nonce'], $action1 )
			&& ! wp_verify_nonce( $_REQUEST['_custom_permalinks_term_nonce'], $action2 )
		) {
			return;
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		$taxonomy_name = $term->taxonomy;
		if ( 'category' === $taxonomy_name || 'post_tag' === $taxonomy_name ) {
			if ( 'post_tag' === $taxonomy_name ) {
				$taxonomy_name = 'tag';
			}

			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$new_permalink = ltrim(
				stripcslashes( $_REQUEST['custom_permalink'] ),
				'/'
			);
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

			if ( empty( $new_permalink ) ) {
				return;
			}

			$cp_frontend   = new Custom_Permalinks_Frontend();
			$old_permalink = $cp_frontend->original_term_link( $term_id );
			if ( $new_permalink === $old_permalink ) {
				return;
			}

			$language_code = '';
			if ( isset( $term->term_taxonomy_id ) ) {
				$term_type = $term->taxonomy;

				$language_code = apply_filters(
					'wpml_element_language_code',
					null,
					array(
						'element_id'   => $term->term_taxonomy_id,
						'element_type' => $term_type,
					)
				);
			}

			$permalink = $this->sanitize_permalink( $new_permalink, $language_code );
			if ( ! $permalink ) {
				return;
			}

			$saved = Custom_Permalinks_Terms::save( $term_id, $permalink, $taxonomy_name, $term->slug );
			if ( is_wp_error( $saved ) ) {
				Custom_Permalinks_Terms::add_save_error( $saved );
			}
		}
	}

	/**
	 * Delete term.
	 *
	 * @access public
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public function delete_term_permalink( $term_id ) {
		Custom_Permalinks_Terms::delete( $term_id );
	}

	/**
	 * Check Conflicts and resolve it (e.g: Polylang) UPDATED for Polylang
	 * hide_default setting.
	 *
	 * @since 1.2.0
	 * @access public
	 *
	 * @param string $requested_url Original permalink.
	 *
	 * @return string requested URL by removing the language/ from it if exist.
	 */
	public function check_conflicts( $requested_url = '' ) {
		if ( '' === $requested_url ) {
			return $requested_url;
		}

		// Check if the Polylang Plugin is installed so, make changes in the URL.
		if ( defined( 'POLYLANG_VERSION' ) ) {
			$polylang_config = get_option( 'polylang' );
			if ( 1 === $polylang_config['force_lang'] ) {
				if ( false !== strpos( $requested_url, 'language/' ) ) {
					$requested_url = str_replace( 'language/', '', $requested_url );
				}

				/*
				 * Check if `hide_default` is `true` and the current language is not
				 * the default. Otherwise remove the lang code from the URL.
				 */
				if ( true === $polylang_config['hide_default'] || 1 === $polylang_config['hide_default'] ) {
					$current_language = '';
					if ( function_exists( 'pll_current_language' ) ) {
						// Get current language.
						$current_language = pll_current_language();
					}

					// Get default language.
					$default_language = $polylang_config['default_lang'];
					if ( $current_language !== $default_language ) {
						$remove_lang = ltrim( strstr( $requested_url, '/' ), '/' );
						if ( '' !== $remove_lang ) {
							return $remove_lang;
						}
					}
				} else {
					$remove_lang = ltrim( strstr( $requested_url, '/' ), '/' );
					if ( '' !== $remove_lang ) {
						return $remove_lang;
					}
				}
			}
		}

		return $requested_url;
	}

	/**
	 * Refresh Permalink using AJAX Call.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param object $data Contains post id with some default REST Values.
	 *
	 * @return void
	 */
	public function refresh_meta_form( $data ) {
		if ( isset( $data['id'] ) && is_numeric( $data['id'] ) ) {
			$post           = get_post( $data['id'] );
			$all_permalinks = array(
				'custom_permalink' => get_post_meta( $data['id'], 'custom_permalink', true ),
			);

			if ( ! $all_permalinks['custom_permalink'] ) {
				if ( 'draft' === $post->post_status
					|| 'pending' === $post->post_status
				) {
					$view_post_link = '?';
					if ( 'page' === $post->post_type ) {
						$view_post_link .= 'page_id';
					} elseif ( 'post' === $post->post_type ) {
						$view_post_link .= 'p';
					} else {
						$view_post_link .= 'post_type=' . $post->post_type . '&p';
					}
					$view_post_link .= '=' . $data['id'] . '&preview=true';

					$all_permalinks['preview_permalink'] = $view_post_link;
				}
			} else {
				$all_permalinks['custom_permalink'] = htmlspecialchars(
					urldecode(
						$all_permalinks['custom_permalink']
					)
				);
			}

			$cp_frontend = new Custom_Permalinks_Frontend();
			if ( 'page' === $post->post_type ) {
				$all_permalinks['original_permalink'] = $cp_frontend->original_page_link(
					$data['id']
				);
			} else {
				$all_permalinks['original_permalink'] = $cp_frontend->original_post_link(
					$data['id']
				);
			}

			echo wp_json_encode( $all_permalinks );
			exit;
		}
	}

	/**
	 * Added Custom Endpoints for refreshing the permalink.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @return void
	 */
	public function rest_edit_form() {
		register_rest_route(
			'custom-permalinks/v1',
			'/get-permalink/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'refresh_meta_form' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => function ( $pid ) {
							return is_numeric( $pid );
						},
					),
				),
				'permission_callback' => function ( $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
			)
		);
	}

	/**
	 * Delete the permalink for the page selected as the static Homepage.
	 *
	 * @since 1.6.0
	 * @access public
	 *
	 * @param int $prev_homepage_id Page ID of previously set Front Page.
	 * @param int $new_homepage_id  Page ID of current Front Page.
	 *
	 * @return void
	 */
	public function static_homepage( $prev_homepage_id, $new_homepage_id ) {
		if ( $prev_homepage_id !== $new_homepage_id ) {
			$this->delete_permalink( $new_homepage_id );
		}
	}
}
