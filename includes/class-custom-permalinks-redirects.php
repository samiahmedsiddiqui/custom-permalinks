<?php
/**
 * Old custom permalinks that redirect to the current URL.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a post's or term's previous custom permalinks so they can redirect.
 *
 * @since 3.5.0
 */
final class Custom_Permalinks_Redirects {
	/**
	 * Meta key holding one old permalink per row, for posts and terms.
	 *
	 * @var string
	 */
	const META_KEY = 'custom_permalink_old';

	/**
	 * Most old permalinks kept per post or term; the oldest are dropped.
	 *
	 * @var int
	 */
	const LIMIT = 20;

	/**
	 * Action that deletes one old permalink.
	 *
	 * @var string
	 */
	const DELETE_ACTION = 'custom_permalinks_delete_redirect';

	/**
	 * Posts and terms being deleted, whose permalinks must not be recorded.
	 *
	 * @var array
	 */
	private static $deleting = array(
		'post' => array(),
		'term' => array(),
	);

	/**
	 * Post status before the current update, keyed by post ID.
	 *
	 * @var string[]
	 */
	private static $previous_status = array();

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'post', 'term' ) as $type ) {
			add_action( "update_{$type}_meta", array( __CLASS__, "before_{$type}_update" ), 10, 4 );
			add_action( "delete_{$type}_meta", array( __CLASS__, "before_{$type}_delete" ), 10, 3 );
			add_action( "added_{$type}_meta", array( __CLASS__, "after_{$type}_save" ), 10, 4 );
			add_action( "updated_{$type}_meta", array( __CLASS__, "after_{$type}_save" ), 10, 4 );
		}

		add_action( 'pre_post_update', array( __CLASS__, 'remember_status' ) );
		add_action( 'wp_insert_post', array( __CLASS__, 'forget_status' ), 99 );
		add_action( 'before_delete_post', array( __CLASS__, 'start_post_delete' ) );
		add_action( 'deleted_post', array( __CLASS__, 'end_post_delete' ) );
		add_action( 'pre_delete_term', array( __CLASS__, 'start_term_delete' ) );
		add_action( 'delete_term', array( __CLASS__, 'end_term_delete' ), 99 );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( __CLASS__, 'admin_delete' ) );
	}

	/**
	 * Whether old permalinks are recorded and redirected.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		/**
		 * Record old custom permalinks and redirect them to the current URL.
		 *
		 * @since 3.5.0
		 *
		 * @param bool $enabled Default from the Redirect old permalinks setting.
		 */
		return (bool) apply_filters( 'custom_permalinks_redirect_old_permalinks', (bool) Custom_Permalinks_Settings::get( 'redirect_old_permalinks' ) );
	}

	/**
	 * Record a post's permalink before it is replaced.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     New value.
	 *
	 * @return void
	 */
	public static function before_post_update( $meta_id, $object_id, $meta_key, $value ) {
		self::before_update( 'post', $meta_id, $object_id, $meta_key, $value );
	}

	/**
	 * Record a term's permalink before it is replaced.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Term ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     New value.
	 *
	 * @return void
	 */
	public static function before_term_update( $meta_id, $object_id, $meta_key, $value ) {
		self::before_update( 'term', $meta_id, $object_id, $meta_key, $value );
	}

	/**
	 * Record a post's permalink before it is deleted.
	 *
	 * @param int[]  $meta_ids  Meta IDs.
	 * @param int    $object_id Post ID, or 0 when deleting for all posts.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	public static function before_post_delete( $meta_ids, $object_id, $meta_key ) {
		self::before_delete( 'post', $meta_ids, $object_id, $meta_key );
	}

	/**
	 * Record a term's permalink before it is deleted.
	 *
	 * @param int[]  $meta_ids  Meta IDs.
	 * @param int    $object_id Term ID, or 0 when deleting for all terms.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	public static function before_term_delete( $meta_ids, $object_id, $meta_key ) {
		self::before_delete( 'term', $meta_ids, $object_id, $meta_key );
	}

	/**
	 * Drop a post's old permalink once it is live again.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     Saved value.
	 *
	 * @return void
	 */
	public static function after_post_save( $meta_id, $object_id, $meta_key, $value ) {
		if ( 'custom_permalink' === $meta_key ) {
			self::forget( 'post', $object_id, $value );
		}
	}

	/**
	 * Drop a term's old permalink once it is live again.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Term ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     Saved value.
	 *
	 * @return void
	 */
	public static function after_term_save( $meta_id, $object_id, $meta_key, $value ) {
		if ( 'custom_permalink' === $meta_key ) {
			self::forget( 'term', $object_id, $value );
		}
	}

	/**
	 * Remember a post's status before it is updated.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public static function remember_status( $post_id ) {
		self::$previous_status[ (int) $post_id ] = (string) get_post_status( $post_id );
	}

	/**
	 * Forget a post's previous status once it is saved.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public static function forget_status( $post_id ) {
		unset( self::$previous_status[ (int) $post_id ] );
	}

	/**
	 * Mark a post as being deleted.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public static function start_post_delete( $post_id ) {
		self::$deleting['post'][ (int) $post_id ] = true;
	}

	/**
	 * Unmark a deleted post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 */
	public static function end_post_delete( $post_id ) {
		unset( self::$deleting['post'][ (int) $post_id ] );
	}

	/**
	 * Mark a term as being deleted.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function start_term_delete( $term_id ) {
		self::$deleting['term'][ (int) $term_id ] = true;
	}

	/**
	 * Unmark a deleted term.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function end_term_delete( $term_id ) {
		unset( self::$deleting['term'][ (int) $term_id ] );
	}

	/**
	 * Record the permalink a meta update is about to replace.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Object ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     New value.
	 *
	 * @return void
	 */
	private static function before_update( $type, $meta_id, $object_id, $meta_key, $value ) {
		if ( 'custom_permalink' !== $meta_key ) {
			return;
		}

		$row = get_metadata_by_mid( $type, $meta_id );
		if ( $row && is_string( $row->meta_value ) ) {
			self::record( $type, (int) $object_id, $row->meta_value, is_string( $value ) ? $value : '' );
		}
	}

	/**
	 * Record the permalinks a meta delete is about to remove.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int[]  $meta_ids  Meta IDs.
	 * @param int    $object_id Object ID, or 0 for a delete across all objects.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	private static function before_delete( $type, $meta_ids, $object_id, $meta_key ) {
		// A delete across all objects is a cleanup, not a permalink change.
		if ( 'custom_permalink' !== $meta_key || ! $object_id ) {
			return;
		}

		foreach ( (array) $meta_ids as $meta_id ) {
			$row = get_metadata_by_mid( $type, (int) $meta_id );
			if ( $row && is_string( $row->meta_value ) ) {
				self::record( $type, (int) $object_id, $row->meta_value, '' );
			}
		}
	}

	/**
	 * Store an old permalink for a post or term.
	 *
	 * Called from the meta hooks, and by Terms::delete() for a permalink only the old option held.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 * @param string $previous    Permalink being replaced.
	 * @param string $replacement Permalink replacing it, or empty when removed.
	 *
	 * @return void
	 */
	public static function record( $type, $object_id, $previous, $replacement ) {
		$old_path = trim( $previous, '/' );
		if ( '' === $old_path || trim( $replacement, '/' ) === $old_path || ! empty( self::$deleting[ $type ][ $object_id ] ) ) {
			return;
		}

		// Only a published post's permalink was ever public, as with core's `_wp_old_slug`.
		if ( 'post' === $type ) {
			$status = isset( self::$previous_status[ $object_id ] ) ? self::$previous_status[ $object_id ] : get_post_status( $object_id );
			if ( 'publish' !== $status ) {
				return;
			}
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// Move a repeated permalink to the newest position.
		self::forget( $type, $object_id, $previous );
		add_metadata( $type, $object_id, self::META_KEY, $previous );

		$rows = self::object_rows( $type, $object_id );
		foreach ( array_slice( $rows, self::LIMIT ) as $row ) {
			delete_metadata_by_mid( $type, (int) $row->meta_id );
		}
	}

	/**
	 * Delete an object's old permalink rows that match a path.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 * @param mixed  $permalink Permalink, with or without slashes.
	 *
	 * @return void
	 */
	private static function forget( $type, $object_id, $permalink ) {
		if ( ! is_string( $permalink ) ) {
			return;
		}

		$path = trim( $permalink, '/' );
		foreach ( self::object_rows( $type, (int) $object_id ) as $row ) {
			if ( trim( $row->meta_value, '/' ) === $path ) {
				delete_metadata_by_mid( $type, (int) $row->meta_id );
			}
		}
	}

	/**
	 * Get an object's old permalink rows, newest first.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 *
	 * @return object[] Rows with `meta_id` and `meta_value`.
	 */
	public static function object_rows( $type, $object_id ) {
		global $wpdb;

		list( $table, $column ) = self::table( $type );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column come from table().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, meta_value FROM $table WHERE $column = %d AND meta_key = %s ORDER BY meta_id DESC", $object_id, self::META_KEY ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Find old permalinks that exactly match a request.
	 *
	 * @param string $request Request without leading or trailing slashes.
	 *
	 * @return array[] Each item has `type`, `id`, `meta_id` and `permalink`.
	 */
	public static function find( $request ) {
		global $wpdb;

		$request = trim( $request, '/' );
		if ( '' === $request ) {
			return array();
		}

		$cache_name = 'cp$o_' . md5( $request ) . '_' . wp_cache_get_last_changed( 'custom_permalinks' );
		$found      = wp_cache_get( $cache_name, 'custom_permalinks' );
		if ( is_array( $found ) ) {
			return $found;
		}

		// Permalinks saved under an English locale are stored percent-encoded.
		$values = array();
		foreach ( array_unique( array( $request, utf8_uri_encode( $request ) ) ) as $candidate ) {
			$values[] = $candidate;
			$values[] = $candidate . '/';
		}

		$found        = array();
		$placeholders = implode( ', ', array_fill( 0, count( $values ), '%s' ) );
		foreach ( array( 'post', 'term' ) as $type ) {
			list( $table, $column ) = self::table( $type );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table and column come from table(); placeholders match $values.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, $column AS object_id, meta_value FROM $table WHERE meta_key = %s AND meta_value IN ($placeholders) ORDER BY meta_id DESC",
					array_merge( array( self::META_KEY ), $values )
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			foreach ( (array) $rows as $row ) {
				$found[] = array(
					'type'      => $type,
					'id'        => (int) $row->object_id,
					'meta_id'   => (int) $row->meta_id,
					'permalink' => (string) $row->meta_value,
				);
			}
		}

		wp_cache_set( $cache_name, $found, 'custom_permalinks', DAY_IN_SECONDS );

		return $found;
	}

	/**
	 * Get the URL an old permalink redirects to.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 *
	 * @return string Current URL, or empty if the post or term isn't public.
	 */
	public static function target_url( $type, $object_id ) {
		if ( 'post' === $type ) {
			if ( 'publish' !== get_post_status( $object_id ) ) {
				return '';
			}

			$url = get_permalink( $object_id );
		} else {
			$term = get_term( (int) $object_id );
			if ( ! $term instanceof WP_Term ) {
				return '';
			}

			$url = get_term_link( $term );
		}

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Count old permalinks, for the Redirects page.
	 *
	 * @param string $type   `post` or `term`.
	 * @param string $search Text the old permalink contains.
	 *
	 * @return int
	 */
	public static function count( $type, $search = '' ) {
		global $wpdb;

		list( $table, $column, $where, $args ) = self::list_query( $type, $search );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Built by list_query().
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $where", $args ) );
	}

	/**
	 * Get a page of old permalinks, for the Redirects page.
	 *
	 * @param string $type   `post` or `term`.
	 * @param string $search Text the old permalink contains.
	 * @param string $order  `ASC` or `DESC`.
	 * @param int    $limit  Rows to return.
	 * @param int    $offset Rows to skip.
	 *
	 * @return array[] Each item has `type`, `id`, `meta_id` and `permalink`.
	 */
	public static function get_list( $type, $search, $order, $limit, $offset ) {
		global $wpdb;

		list( $table, $column, $where, $args ) = self::list_query( $type, $search );
		$order                                 = 'DESC' === $order ? 'DESC' : 'ASC';
		$args[]                                = (int) $limit;
		$args[]                                = (int) $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Built by list_query(); $order is ASC or DESC.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, $column AS object_id, meta_value FROM $table WHERE $where ORDER BY meta_value $order, meta_id DESC LIMIT %d OFFSET %d", $args ) );

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = array(
				'type'      => $type,
				'id'        => (int) $row->object_id,
				'meta_id'   => (int) $row->meta_id,
				'permalink' => (string) $row->meta_value,
			);
		}

		return $items;
	}

	/**
	 * Build the table, column and WHERE clause for the Redirects page queries.
	 *
	 * @param string $type   `post` or `term`.
	 * @param string $search Text the old permalink contains.
	 *
	 * @return array Table, ID column, WHERE clause and its arguments.
	 */
	private static function list_query( $type, $search ) {
		global $wpdb;

		list( $table, $column ) = self::table( $type );
		$where                  = 'meta_key = %s';
		$args                   = array( self::META_KEY );
		if ( '' !== $search ) {
			$where .= ' AND meta_value LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		return array( $table, $column, $where, $args );
	}

	/**
	 * Get the meta table and its object ID column.
	 *
	 * @param string $type `post` or `term`.
	 *
	 * @return string[] Table name and column.
	 */
	private static function table( $type ) {
		global $wpdb;

		return 'term' === $type ? array( $wpdb->termmeta, 'term_id' ) : array( $wpdb->postmeta, 'post_id' );
	}

	/**
	 * Delete one old permalink if the current user can edit its post or term.
	 *
	 * @param string $type    `post` or `term`.
	 * @param int    $meta_id Meta ID.
	 *
	 * @return bool Whether it was deleted.
	 */
	public static function delete( $type, $meta_id ) {
		if ( 'post' !== $type && 'term' !== $type ) {
			return false;
		}

		$row = get_metadata_by_mid( $type, (int) $meta_id );
		if ( ! $row || self::META_KEY !== $row->meta_key ) {
			return false;
		}

		$object_id = 'term' === $type ? (int) $row->term_id : (int) $row->post_id;
		if ( ! current_user_can( 'term' === $type ? 'edit_term' : 'edit_post', $object_id ) ) {
			return false;
		}

		return delete_metadata_by_mid( $type, (int) $meta_id );
	}

	/**
	 * Get the link that deletes one old permalink.
	 *
	 * @param string $type    `post` or `term`.
	 * @param int    $meta_id Meta ID.
	 *
	 * @return string URL.
	 */
	public static function delete_url( $type, $meta_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => self::DELETE_ACTION,
					'type'    => $type,
					'meta_id' => (int) $meta_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::DELETE_ACTION . '_' . $type . '_' . (int) $meta_id
		);
	}

	/**
	 * Delete one old permalink from a Delete or Remove link, then go back.
	 *
	 * @return void
	 */
	public static function admin_delete() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below with the type and ID in the action.
		$type    = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$meta_id = isset( $_GET['meta_id'] ) ? absint( $_GET['meta_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::DELETE_ACTION . '_' . $type . '_' . $meta_id );

		$deleted  = self::delete( $type, $meta_id ) ? 1 : 0;
		$referer  = wp_get_referer();
		$fallback = admin_url( 'admin.php?page=' . Custom_Permalinks_Redirects_Table::SLUG );

		wp_safe_redirect( add_query_arg( 'cp_deleted', $deleted, remove_query_arg( 'cp_deleted', $referer ? $referer : $fallback ) ) );
		exit;
	}

	/**
	 * List an object's old permalinks for its edit screen.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 *
	 * @return string HTML, or empty if it has none.
	 */
	public static function edit_screen_html( $type, $object_id ) {
		$rows = self::object_rows( $type, (int) $object_id );
		if ( ! $rows ) {
			return '';
		}

		$can_edit = current_user_can( 'term' === $type ? 'edit_term' : 'edit_post', (int) $object_id );
		$items    = '';
		foreach ( $rows as $row ) {
			$items .= '<li><code>/' . esc_html( urldecode( ltrim( $row->meta_value, '/' ) ) ) . '</code>';
			if ( $can_edit ) {
				$items .= ' <a href="' . esc_url( self::delete_url( $type, (int) $row->meta_id ) ) . '">' . esc_html__( 'Remove', 'custom-permalinks' ) . '</a>';
			}
			$items .= '</li>';
		}

		$note = self::is_enabled()
			? __( 'These old permalinks redirect here.', 'custom-permalinks' )
			: __( 'Redirects are off. Saved ones are kept but not used.', 'custom-permalinks' );

		return '<div class="cp-old-permalinks"><p><strong>' . esc_html__( 'Old permalinks', 'custom-permalinks' ) . '</strong> '
			. '<span class="description">' . esc_html( $note ) . '</span></p><ul>' . $items . '</ul></div>';
	}
}
