<?php
/**
 * Custom Permalinks term storage.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores term permalinks in term meta, with the legacy option as a fallback.
 */
final class Custom_Permalinks_Terms {
	/**
	 * Term meta key.
	 *
	 * @var string
	 */
	const META_KEY = 'custom_permalink';

	/**
	 * Legacy option, still written so downgrading keeps working.
	 *
	 * @var string
	 */
	const TABLE_OPTION = 'custom_permalink_table';

	/**
	 * Migration state option.
	 *
	 * @var string
	 */
	const MIGRATION_OPTION = 'custom_permalinks_term_migration';

	/**
	 * Cron hook which runs a migration batch.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'custom_permalinks_migrate_terms';

	/**
	 * Lock held while a batch runs.
	 *
	 * @var string
	 */
	const LOCK = 'custom_permalinks_term_migration_lock';

	/**
	 * Terms per migration batch.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 100;

	/**
	 * Most entries kept in each migration report list.
	 *
	 * @var int
	 */
	const REPORT_LIMIT = 100;

	/**
	 * Seconds a cron run or admin click keeps migrating batches.
	 *
	 * @var int
	 */
	const TIME_LIMIT = 20;

	/**
	 * Slug and parent of terms being edited, keyed by term ID.
	 *
	 * @var array[]
	 */
	private static $locations = array();

	/**
	 * Initialize WordPress hooks.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule_migration' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_batch' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );
		add_action( 'admin_post_custom_permalinks_migrate_terms', array( __CLASS__, 'admin_run_migration' ) );
		add_action( 'admin_post_custom_permalinks_dismiss_term_report', array( __CLASS__, 'admin_dismiss_report' ) );
		add_action( 'created_term', array( __CLASS__, 'free_default_link' ), 5, 3 );
		add_action( 'edit_terms', array( __CLASS__, 'remember_location' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'free_moved_default_link' ), 5, 3 );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'custom-permalinks migrate-terms', array( __CLASS__, 'cli_migrate' ) );
		}
	}

	/**
	 * Get the migration state.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return array
	 */
	public static function get_migration() {
		$state = get_option( self::MIGRATION_OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'     => '',
				'cursor'     => 0,
				'duplicates' => array(),
				'extras'     => array(),
				'dismissed'  => false,
			)
		);
	}

	/**
	 * Whether every option entry has been moved to term meta.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return bool
	 */
	public static function is_migrated() {
		$state = self::get_migration();

		return 'done' === $state['status'];
	}

	/**
	 * Get the legacy option.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return array
	 */
	public static function get_table() {
		$table = get_option( self::TABLE_OPTION );

		return is_array( $table ) ? $table : array();
	}

	/**
	 * Get a term's custom permalink.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return string|false Permalink, or false if the term has none.
	 */
	public static function get_permalink( $term_id ) {
		$term_id   = (int) $term_id;
		$permalink = get_term_meta( $term_id, self::META_KEY, true );
		if ( is_string( $permalink ) && '' !== $permalink ) {
			return $permalink;
		}

		if ( ! self::is_migrated() ) {
			foreach ( self::get_table() as $link => $info ) {
				if ( isset( $info['id'] ) && $info['id'] === $term_id ) {
					return (string) $link;
				}
			}
		}

		return false;
	}

	/**
	 * Find term permalinks that the request starts with, longest first.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string $request Request without leading or trailing slashes.
	 *
	 * @return array[] Each item has `term_id` and decoded `permalink`.
	 */
	public static function find_by_request( $request ) {
		global $wpdb;

		// Saves still write the option, so an empty one means no term permalinks.
		$table = self::get_table();
		if ( ! $table ) {
			return array();
		}

		$cache_name = 'cp$t_' . md5( $request ) . '_' . wp_cache_get_last_changed( 'custom_permalinks' );
		$links      = wp_cache_get( $cache_name, 'custom_permalinks' );

		if ( false === $links ) {
			$links = array();

			// Permalinks saved under an English locale are stored percent-encoded.
			foreach ( array_unique( array( $request, utf8_uri_encode( $request ) ) ) as $candidate ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT term_id, meta_value FROM $wpdb->termmeta " .
						" WHERE meta_key = %s AND meta_value != '' " .
						' AND ( meta_value = LEFT(%s, CHAR_LENGTH(meta_value)) ' .
						'  OR meta_value = LEFT(%s, CHAR_LENGTH(meta_value)) )',
						self::META_KEY,
						$candidate,
						$candidate . '/'
					)
				);

				foreach ( $rows as $row ) {
					if ( ! isset( $links[ $row->meta_value ] ) ) {
						$links[ $row->meta_value ] = (int) $row->term_id;
					}
				}
			}

			wp_cache_set( $cache_name, $links, 'custom_permalinks', DAY_IN_SECONDS );
		}

		if ( ! self::is_migrated() ) {
			foreach ( $table as $link => $info ) {
				if ( isset( $info['id'] ) && ! isset( $links[ $link ] ) ) {
					$links[ $link ] = $info['id'];
				}
			}
		}

		// The query is case-insensitive; match case, and only up to a slash.
		$matches = array();
		foreach ( $links as $link => $term_id ) {
			$permalink = rawurldecode( (string) $link );
			$prefix    = '/' === substr( $permalink, -1 ) ? $permalink : $permalink . '/';
			if ( 0 === strpos( $request . '/', $prefix ) ) {
				$matches[] = array(
					'term_id'   => $term_id,
					'permalink' => $permalink,
				);
			}
		}

		// An exact match is always the longest, so it comes first.
		usort(
			$matches,
			function ( $a, $b ) {
				return strlen( $b['permalink'] ) - strlen( $a['permalink'] );
			}
		);

		return $matches;
	}

	/**
	 * Get the term that already uses a permalink.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string $permalink Permalink.
	 *
	 * @return int Term ID, or 0 if no term uses it.
	 */
	public static function find_owner( $permalink ) {
		$owner = self::find_meta_owner( $permalink );
		if ( ! $owner ) {
			$table = self::get_table();
			if ( isset( $table[ $permalink ]['id'] ) ) {
				$owner = (int) $table[ $permalink ]['id'];
			}
		}

		return $owner;
	}

	/**
	 * Get the term whose term meta holds a permalink.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param string $permalink Permalink.
	 *
	 * @return int Term ID, or 0 if no term uses it.
	 */
	private static function find_meta_owner( $permalink ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term_id, meta_value FROM $wpdb->termmeta WHERE meta_key = %s AND meta_value = %s",
				self::META_KEY,
				$permalink
			)
		);

		foreach ( $rows as $row ) {
			if ( $row->meta_value === $permalink ) {
				return (int) $row->term_id;
			}
		}

		return 0;
	}

	/**
	 * Save a term's custom permalink.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int    $term_id   Term ID.
	 * @param string $permalink Sanitized permalink.
	 * @param string $kind      `category` or `tag`.
	 * @param string $slug      Term slug.
	 *
	 * @return true|WP_Error Error if the permalink is reserved or already used.
	 */
	public static function save( $term_id, $permalink, $kind, $slug ) {
		$term_id = (int) $term_id;
		$path    = trim( $permalink, '/' );
		if ( Custom_Permalinks_Frontend::is_reserved_path( $path ) ) {
			return new WP_Error(
				'custom_permalinks_reserved',
				sprintf(
					/* translators: %s: Permalink. */
					__( 'The permalink "%s" is reserved by WordPress. The previous permalink was kept.', 'custom-permalinks' ),
					urldecode( $permalink )
				)
			);
		}

		$owner = self::find_custom_owner( $path );
		if ( ! $owner || $owner === $term_id ) {
			$owner = self::find_default_link_owner( $path );
		}

		$post_id = $owner ? 0 : self::find_post_owner( $path, true );
		if ( $post_id ) {
			return new WP_Error(
				'custom_permalinks_duplicate',
				sprintf(
					/* translators: 1: Permalink, 2: Post title. */
					__( 'The permalink "%1$s" is already used by "%2$s". The previous permalink was kept.', 'custom-permalinks' ),
					urldecode( $permalink ),
					get_the_title( $post_id )
				),
				array( 'post_id' => $post_id )
			);
		}

		if ( $owner && $owner !== $term_id ) {
			return new WP_Error(
				'custom_permalinks_duplicate',
				sprintf(
					/* translators: 1: Permalink, 2: Term name. */
					__( 'The permalink "%1$s" is already used by "%2$s". The previous permalink was kept.', 'custom-permalinks' ),
					urldecode( $permalink ),
					self::term_name( $owner )
				),
				array( 'term_id' => $owner )
			);
		}

		$previous = (string) self::get_permalink( $term_id );
		self::remove( $term_id );
		update_term_meta( $term_id, self::META_KEY, $permalink );

		$table               = self::get_table();
		$table[ $permalink ] = array(
			'id'   => $term_id,
			'kind' => $kind,
			'slug' => $slug,
		);
		update_option( self::TABLE_OPTION, $table );
		Custom_Permalinks_Changes::term_changed( $term_id, $previous, $permalink );

		return true;
	}

	/**
	 * Delete a term's custom permalink.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function delete( $term_id ) {
		$term_id  = (int) $term_id;
		$previous = (string) self::get_permalink( $term_id );
		if ( '' === $previous ) {
			$previous = Custom_Permalinks_Changes::deleted_term_permalink( $term_id );
		}

		self::remove( $term_id );
		Custom_Permalinks_Changes::term_changed( $term_id, $previous, '' );
	}

	/**
	 * Remove a term's custom permalink from term meta and the old option.
	 *
	 * @since 3.5.0
	 * @access private
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	private static function remove( $term_id ) {
		$has_meta = '' !== (string) get_term_meta( $term_id, self::META_KEY, true );
		delete_term_meta( $term_id, self::META_KEY );

		$table = self::get_table();
		foreach ( $table as $link => $info ) {
			if ( isset( $info['id'] ) && $info['id'] === $term_id ) {
				// Not migrated yet, so no meta change recorded the old permalink.
				if ( ! $has_meta ) {
					Custom_Permalinks_Redirects::record( 'term', $term_id, (string) $link, '' );
				}

				unset( $table[ $link ] );
				update_option( self::TABLE_OPTION, $table );
				break;
			}
		}
	}

	/**
	 * Get a term's default link path, without custom permalinks.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return string Path without leading or trailing slashes.
	 */
	private static function default_path( $term_id ) {
		$frontend = new Custom_Permalinks_Frontend();

		return trim( $frontend->original_term_link( $term_id ), '/' );
	}

	/**
	 * Get the category or tag whose default link is a permalink.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param string $permalink Permalink.
	 *
	 * @return int Term ID, or 0 if no term without a custom permalink has it.
	 */
	private static function find_default_link_owner( $permalink ) {
		$path = trim( $permalink, '/' );
		if ( '' === $path ) {
			return 0;
		}

		$slug = basename( $path );
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term instanceof WP_Term
				&& ! self::get_permalink( $term->term_id )
				&& self::default_path( $term->term_id ) === $path
			) {
				return (int) $term->term_id;
			}
		}

		return 0;
	}

	/**
	 * Remember a term's slug and parent before it is edited.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return void
	 */
	public static function remember_location( $term_id, $taxonomy ) {
		$term = get_term( $term_id, $taxonomy );
		if ( $term instanceof WP_Term ) {
			self::$locations[ $term->term_id ] = array( $term->slug, (int) $term->parent );
		}
	}

	/**
	 * Free an edited term's default link, only if its slug or parent changed.
	 *
	 * Otherwise its URL, and those of posts under it, stay as they are.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return void
	 */
	public static function free_moved_default_link( $term_id, $tt_id, $taxonomy ) {
		$before = isset( self::$locations[ $term_id ] ) ? self::$locations[ $term_id ] : null;
		unset( self::$locations[ $term_id ] );

		$term = get_term( $term_id, $taxonomy );
		if ( null === $before || ! $term instanceof WP_Term || array( $term->slug, (int) $term->parent ) === $before ) {
			return;
		}

		self::free_default_link( $term_id, $tt_id, $taxonomy );
	}

	/**
	 * Change a term's slug if another term's custom permalink uses its default link.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return void
	 */
	public static function free_default_link( $term_id, $tt_id, $taxonomy ) {
		global $wpdb;

		if ( 'category' !== $taxonomy && 'post_tag' !== $taxonomy ) {
			return;
		}

		$term = get_term( $term_id, $taxonomy );
		$path = self::default_path( $term_id );
		if ( ! $term instanceof WP_Term || '' === $term->slug
			|| substr( $path, -strlen( $term->slug ) ) !== $term->slug
			|| ! self::is_custom_permalink_taken( $path, $term->term_id )
		) {
			return;
		}

		$slug = self::free_slug(
			$term->slug,
			$path,
			function ( $candidate ) use ( $taxonomy ) {
				return (bool) get_term_by( 'slug', $candidate, $taxonomy );
			},
			$term->term_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->update( $wpdb->terms, array( 'slug' => $slug ), array( 'term_id' => $term->term_id ) );
		clean_term_cache( $term->term_id, $taxonomy );
	}

	/**
	 * Get the first numbered slug whose default link no custom permalink uses.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string   $slug         Current slug, which ends the default link.
	 * @param string   $path         Default link path without leading or trailing slashes.
	 * @param callable $slug_is_used Whether WordPress already gives a slug to another item.
	 * @param int      $term_id      Term to ignore.
	 * @param int      $post_id      Post to ignore.
	 *
	 * @return string Free slug.
	 */
	public static function free_slug( $slug, $path, $slug_is_used, $term_id = 0, $post_id = 0 ) {
		$prefix = substr( $path, 0, -strlen( $slug ) );
		$number = 2;
		do {
			$candidate = $slug . '-' . $number;
			++$number;
		} while ( $slug_is_used( $candidate )
			|| self::is_custom_permalink_taken( $prefix . $candidate, $term_id, $post_id )
		);

		return $candidate;
	}

	/**
	 * Check whether a post's or term's custom permalink is exactly a path.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string $path    Path without leading or trailing slashes.
	 * @param int    $term_id Term to ignore.
	 * @param int    $post_id Post to ignore.
	 *
	 * @return bool
	 */
	public static function is_custom_permalink_taken( $path, $term_id = 0, $post_id = 0 ) {
		if ( self::find_post_owner( $path, false, $post_id ) ) {
			return true;
		}

		$owner = self::find_custom_owner( $path );

		return $owner && $owner !== (int) $term_id;
	}

	/**
	 * Check whether a category or tag uses a path as its custom permalink or default link.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param string $path Path, with or without slashes.
	 *
	 * @return bool
	 */
	public static function is_path_used_by_term( $path ) {
		$path = trim( $path, '/' );
		if ( '' === $path ) {
			return false;
		}

		return self::find_custom_owner( $path ) || self::find_default_link_owner( $path );
	}

	/**
	 * Get the term whose custom permalink is exactly a path.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param string $path Path without leading or trailing slashes.
	 *
	 * @return int Term ID, or 0 if no term uses it.
	 */
	private static function find_custom_owner( $path ) {
		$path = rawurldecode( $path );
		foreach ( self::find_by_request( $path ) as $match ) {
			if ( trim( $match['permalink'], '/' ) === $path ) {
				return (int) $match['term_id'];
			}
		}

		return 0;
	}

	/**
	 * Get the post that uses a path as its custom permalink or, optionally, its default link.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param string $path         Path without leading or trailing slashes.
	 * @param bool   $default_link Also match posts' default links.
	 * @param int    $exclude      Post to ignore.
	 *
	 * @return int Post ID, or 0 if no post uses it.
	 */
	private static function find_post_owner( $path, $default_link, $exclude = 0 ) {
		global $wpdb;

		if ( '' === $path ) {
			return 0;
		}

		// Permalinks saved under an English locale are stored percent-encoded.
		$encoded = utf8_uri_encode( rawurldecode( $path ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT pm.post_id FROM $wpdb->postmeta AS pm
				INNER JOIN $wpdb->posts AS p ON p.ID = pm.post_id
				WHERE pm.meta_key = 'custom_permalink'
					AND pm.post_id != %d
					AND p.post_status NOT IN ('inherit', 'trash', 'auto-draft')
					AND pm.meta_value IN ( %s, %s, %s, %s )
				LIMIT 1",
				(int) $exclude,
				$path,
				$path . '/',
				$encoded,
				$encoded . '/'
			)
		);
		if ( $post_id ) {
			return $post_id;
		}

		if ( ! $default_link ) {
			return 0;
		}

		// Only native links, so custom permalinks don't loop back here.
		Custom_Permalinks_Frontend::$skip_url_to_postid = true;
		try {
			$post_id = url_to_postid( home_url( '/' . $path . '/' ) );
		} finally {
			Custom_Permalinks_Frontend::$skip_url_to_postid = false;
		}

		// Attachments don't conflict: the custom permalink is served first.
		if ( $post_id && 'attachment' !== get_post_type( $post_id ) ) {
			return $post_id;
		}

		return 0;
	}

	/**
	 * Schedule the migration if it hasn't finished.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function schedule_migration() {
		if ( self::is_migrated() || wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		$state = self::get_migration();
		if ( '' === $state['status'] ) {
			$state['status'] = 'running';
			update_option( self::MIGRATION_OPTION, $state );
		}

		wp_schedule_single_event( time(), self::CRON_HOOK );
	}

	/**
	 * Run one batch from cron and queue the next one.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function run_scheduled_batch() {
		if ( get_transient( self::LOCK ) ) {
			return;
		}

		set_transient( self::LOCK, 1, MINUTE_IN_SECONDS );
		$done = self::migrate_for( self::TIME_LIMIT );
		delete_transient( self::LOCK );

		if ( ! $done ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Migrate batches until done or the time runs out.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int $seconds Seconds to keep going; at least one batch runs.
	 * @param int $limit   Terms per batch.
	 *
	 * @return bool Whether the migration is done.
	 */
	public static function migrate_for( $seconds, $limit = self::BATCH_SIZE ) {
		$started = time();
		do {
			$done = self::migrate_batch( $limit );
		} while ( ! $done && time() - $started < $seconds );

		return $done;
	}

	/**
	 * Start the migration again from the first term.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function reset_migration() {
		update_option( self::MIGRATION_OPTION, array( 'status' => 'running' ) );
	}

	/**
	 * Move the next batch of option entries into term meta.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param int  $limit Most terms to process.
	 * @param bool $force Overwrite term meta that differs from the option.
	 *
	 * @return bool Whether the migration is done.
	 */
	public static function migrate_batch( $limit = self::BATCH_SIZE, $force = false ) {
		$state = self::get_migration();
		if ( 'done' === $state['status'] ) {
			return true;
		}

		$state['status'] = 'running';
		$processed       = 0;
		$finished        = true;

		foreach ( self::get_links_by_term() as $term_id => $links ) {
			if ( $term_id <= $state['cursor'] ) {
				continue;
			}

			if ( $processed >= $limit ) {
				$finished = false;
				break;
			}

			++$processed;
			$state['cursor'] = $term_id;
			self::migrate_term( $term_id, $links, $state, $force );
		}

		if ( $finished ) {
			$state['status'] = 'done';
		}

		update_option( self::MIGRATION_OPTION, $state );

		return $finished;
	}

	/**
	 * Group the option entries by term ID, keeping their order.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @return array Term ID => permalinks.
	 */
	private static function get_links_by_term() {
		$links = array();
		foreach ( self::get_table() as $link => $info ) {
			if ( isset( $info['id'] ) && is_numeric( $info['id'] ) && '' !== (string) $link ) {
				$links[ (int) $info['id'] ][] = (string) $link;
			}
		}

		ksort( $links );

		return $links;
	}

	/**
	 * Move one term's option entry into term meta.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param int   $term_id Term ID.
	 * @param array $links   The term's permalinks in the option, first one in use.
	 * @param array $state   Migration state, updated with what was skipped.
	 * @param bool  $force   Overwrite term meta that differs from the option.
	 *
	 * @return void
	 */
	private static function migrate_term( $term_id, $links, &$state, $force ) {
		if ( ! get_term( $term_id ) instanceof WP_Term ) {
			return;
		}

		// The frontend only links to the first entry; the rest stop resolving.
		$permalink = array_shift( $links );
		foreach ( $links as $extra ) {
			self::add_report( $state, 'extras', $term_id, $extra );
		}

		$existing = get_term_meta( $term_id, self::META_KEY, true );
		if ( $existing === $permalink || ( '' !== $existing && ! $force ) ) {
			return;
		}

		$owner = self::find_meta_owner( $permalink );
		if ( $owner && $owner !== $term_id ) {
			self::add_report( $state, 'duplicates', $term_id, $permalink, $owner );
			return;
		}

		update_term_meta( $term_id, self::META_KEY, $permalink );
	}

	/**
	 * Add an entry to a migration report list.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param array  $state     Migration state.
	 * @param string $report    `duplicates` or `extras`.
	 * @param int    $term_id   Term ID.
	 * @param string $permalink Permalink.
	 * @param int    $owner     Term which already uses the permalink.
	 *
	 * @return void
	 */
	private static function add_report( &$state, $report, $term_id, $permalink, $owner = 0 ) {
		if ( count( $state[ $report ] ) >= self::REPORT_LIMIT ) {
			return;
		}

		$entry = array(
			'term_id'   => $term_id,
			'permalink' => $permalink,
			'owner'     => $owner,
		);

		if ( ! in_array( $entry, $state[ $report ], true ) ) {
			$state[ $report ][] = $entry;
			$state['dismissed'] = false;
		}
	}

	/**
	 * Delete term meta for terms which are not in the option.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return int Number of terms cleared.
	 */
	public static function remove_meta_missing_from_table() {
		global $wpdb;

		$links = self::get_links_by_term();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$term_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT term_id FROM $wpdb->termmeta WHERE meta_key = %s",
				self::META_KEY
			)
		);

		$removed = 0;
		foreach ( $term_ids as $term_id ) {
			if ( ! isset( $links[ (int) $term_id ] ) ) {
				delete_term_meta( (int) $term_id, self::META_KEY );
				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * Get a term's name for messages.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return string
	 */
	private static function term_name( $term_id ) {
		$term = get_term( $term_id );
		if ( $term instanceof WP_Term ) {
			return $term->name;
		}

		/* translators: %d: Term ID. */
		return sprintf( __( 'term #%d', 'custom-permalinks' ), $term_id );
	}

	/**
	 * Remember an error to show on the next admin page load.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param WP_Error $error Error.
	 *
	 * @return void
	 */
	public static function add_save_error( $error ) {
		set_transient( 'custom_permalinks_term_error_' . get_current_user_id(), $error->get_error_message(), MINUTE_IN_SECONDS * 5 );
	}

	/**
	 * Show save errors, migration progress and the migration report.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function admin_notices() {
		$error_key = 'custom_permalinks_term_error_' . get_current_user_id();
		$error     = get_transient( $error_key );
		if ( $error ) {
			delete_transient( $error_key );
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $error ) );
		}

		if ( ! current_user_can( 'cp_view_category_permalinks' ) ) {
			return;
		}

		$state  = self::get_migration();
		$screen = get_current_screen();
		if ( 'done' !== $state['status']
			&& $screen
			&& false !== strpos( $screen->id, 'cp-taxonomy-permalinks' )
			&& current_user_can( 'manage_options' )
		) {
			self::pending_notice();
		}

		if ( 'done' === $state['status']
			&& ! $state['dismissed']
			&& ( $state['duplicates'] || $state['extras'] )
		) {
			self::report_notice( $state );
		}
	}

	/**
	 * Show that the migration is still running, with a button to finish it.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @return void
	 */
	private static function pending_notice() {
		?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'Custom Permalinks is moving category and tag permalinks to term meta in the background. If WP-Cron is disabled on this site, run it now.', 'custom-permalinks' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="custom_permalinks_migrate_terms" />
				<?php wp_nonce_field( 'custom_permalinks_migrate_terms' ); ?>
				<p><?php submit_button( __( 'Run migration now', 'custom-permalinks' ), 'secondary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php
	}

	/**
	 * List permalinks the migration couldn't move.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @param array $state Migration state.
	 *
	 * @return void
	 */
	private static function report_notice( $state ) {
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=custom_permalinks_dismiss_term_report' ),
			'custom_permalinks_dismiss_term_report'
		);
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'Custom Permalinks could not move some category and tag permalinks to term meta.', 'custom-permalinks' ); ?></strong></p>
			<?php if ( $state['duplicates'] ) : ?>
				<p><?php esc_html_e( 'These permalinks are already used by another term, so they were skipped:', 'custom-permalinks' ); ?></p>
				<ul>
					<?php foreach ( $state['duplicates'] as $entry ) : ?>
						<li>
							<?php
							printf(
								/* translators: 1: Permalink, 2: Term name, 3: Term name already using it. */
								esc_html__( '/%1$s on "%2$s" (used by "%3$s")', 'custom-permalinks' ),
								esc_html( urldecode( $entry['permalink'] ) ),
								esc_html( self::term_name( $entry['term_id'] ) ),
								esc_html( self::term_name( $entry['owner'] ) )
							);
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $state['extras'] ) : ?>
				<p><?php esc_html_e( 'These older permalinks were left over from earlier edits and will stop working. Add redirects if they are still linked:', 'custom-permalinks' ); ?></p>
				<ul>
					<?php foreach ( $state['extras'] as $entry ) : ?>
						<li>
							<?php
							printf(
								/* translators: 1: Permalink, 2: Term name. */
								esc_html__( '/%1$s on "%2$s"', 'custom-permalinks' ),
								esc_html( urldecode( $entry['permalink'] ) ),
								esc_html( self::term_name( $entry['term_id'] ) )
							);
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'custom-permalinks' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Run the whole migration from the admin button.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function admin_run_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to run this migration.', 'custom-permalinks' ) );
		}

		check_admin_referer( 'custom_permalinks_migrate_terms' );

		self::migrate_for( self::TIME_LIMIT );
		self::redirect_back();
	}

	/**
	 * Hide the migration report.
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @return void
	 */
	public static function admin_dismiss_report() {
		if ( ! current_user_can( 'cp_view_category_permalinks' ) ) {
			wp_die( esc_html__( 'You are not allowed to dismiss this notice.', 'custom-permalinks' ) );
		}

		check_admin_referer( 'custom_permalinks_dismiss_term_report' );

		$state              = self::get_migration();
		$state['dismissed'] = true;
		update_option( self::MIGRATION_OPTION, $state );

		self::redirect_back();
	}

	/**
	 * Redirect to the previous admin page.
	 *
	 * @since 3.4.0
	 * @access private
	 *
	 * @return void
	 */
	private static function redirect_back() {
		$referer = wp_get_referer();
		wp_safe_redirect( $referer ? $referer : admin_url( 'admin.php?page=cp-taxonomy-permalinks' ) );
		exit;
	}

	/**
	 * Move category and tag permalinks into term meta.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Rebuild term meta from the old option, overwriting values that differ and removing ones it doesn't have. Use after downgrading and upgrading again.
	 *
	 * ## EXAMPLES
	 *
	 *     wp custom-permalinks migrate-terms
	 *
	 * @since 3.4.0
	 * @access public
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 *
	 * @return void
	 */
	public static function cli_migrate( $args, $assoc_args ) {
		$force = ! empty( $assoc_args['force'] );

		if ( ! $force && self::is_migrated() ) {
			WP_CLI::success( 'Term permalinks are already in term meta.' );
			return;
		}

		if ( $force ) {
			self::reset_migration();
		}

		do {
			$done = self::migrate_batch( self::BATCH_SIZE, $force );
		} while ( ! $done );

		if ( $force ) {
			$removed = self::remove_meta_missing_from_table();
			WP_CLI::log( sprintf( 'Removed term meta from %d terms not in the old option.', $removed ) );
		}

		$state = self::get_migration();
		foreach ( $state['duplicates'] as $entry ) {
			WP_CLI::warning( sprintf( 'Skipped /%s on term %d: already used by term %d.', urldecode( $entry['permalink'] ), $entry['term_id'], $entry['owner'] ) );
		}

		foreach ( $state['extras'] as $entry ) {
			WP_CLI::warning( sprintf( 'Left over /%s on term %d will stop working.', urldecode( $entry['permalink'] ), $entry['term_id'] ) );
		}

		WP_CLI::success( 'Term permalinks moved to term meta.' );
	}
}
