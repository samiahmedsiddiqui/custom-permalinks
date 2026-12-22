<?php
/**
 * Redirects page.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	include_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists old custom permalinks and where they redirect.
 *
 * @since 3.5.0
 */
final class Custom_Permalinks_Redirects_Table extends WP_List_Table {
	/**
	 * Menu slug.
	 *
	 * @var string
	 */
	const SLUG = 'cp-redirects';

	/**
	 * Capability to view the page.
	 *
	 * @var string
	 */
	const CAPABILITY = 'cp_view_post_permalinks';

	/**
	 * Per-page screen option. Ends in `_page` so WordPress saves it.
	 *
	 * @var string
	 */
	const PER_PAGE_OPTION = 'cp_redirects_per_page';

	/**
	 * Where to suggest and follow features.
	 *
	 * @var string
	 */
	const FEEDBACK_URL = 'https://github.com/samiahmedsiddiqui/custom-permalinks/issues?q=is%3Aissue+is%3Aopen+label%3Aenhancement';

	/**
	 * Singleton instance.
	 *
	 * @var Custom_Permalinks_Redirects_Table|null
	 */
	private static $instance;

	/**
	 * Set up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'redirect',
				'plural'   => 'redirects',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get the table, handling a bulk delete first. Runs on the page's load hook.
	 *
	 * @return Custom_Permalinks_Redirects_Table
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
			self::$instance->screen->add_option(
				'per_page',
				array(
					'default' => 20,
					'option'  => self::PER_PAGE_OPTION,
				)
			);
			self::$instance->process_bulk_action();
		}

		return self::$instance;
	}

	/**
	 * Whether the current user can see category and tag rows.
	 *
	 * @return bool
	 */
	private static function can_view_terms() {
		return current_user_can( 'cp_view_category_permalinks' );
	}

	/**
	 * Get the selected view.
	 *
	 * @return string `all`, `post` or `term`.
	 */
	private function current_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the view.
		$view = isset( $_GET['object_type'] ) ? sanitize_key( wp_unslash( $_GET['object_type'] ) ) : 'all';
		if ( ! self::can_view_terms() ) {
			return 'post';
		}

		return in_array( $view, array( 'post', 'term' ), true ) ? $view : 'all';
	}

	/**
	 * Get the search text.
	 *
	 * @return string
	 */
	private function search() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only filters the list.
		return isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	}

	/**
	 * Delete the selected redirects, then reload the page without the action.
	 *
	 * @return void
	 */
	private function process_bulk_action() {
		if ( 'delete' !== $this->current_action() ) {
			return;
		}

		check_admin_referer( 'bulk-redirects' );

		$deleted = 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each item is parsed below.
		$selected = isset( $_REQUEST['redirect'] ) ? (array) wp_unslash( $_REQUEST['redirect'] ) : array();
		foreach ( $selected as $item ) {
			$parts = explode( ':', (string) $item );
			if ( 2 === count( $parts ) && Custom_Permalinks_Redirects::delete( $parts[0], absint( $parts[1] ) ) ) {
				++$deleted;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array( 'cp_deleted' => $deleted ),
				remove_query_arg( array( 'action', 'action2', 'redirect', '_wpnonce', '_wp_http_referer', 'cp_deleted' ) )
			)
		);
		exit;
	}

	/**
	 * Print the page.
	 *
	 * @return void
	 */
	public static function output() {
		$table = self::instance();
		$table->prepare_items();
		$search = $table->search();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.
		$deleted = isset( $_GET['cp_deleted'] ) ? absint( $_GET['cp_deleted'] ) : null;
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Redirects', 'custom-permalinks' ); ?></h1>
			<?php if ( '' !== $search ) : ?>
				<span class="subtitle">
					<?php
					/* translators: %s: search text. */
					printf( esc_html__( 'Search results for: %s', 'custom-permalinks' ), '<strong>' . esc_html( $search ) . '</strong>' );
					?>
				</span>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( ! Custom_Permalinks_Redirects::is_enabled() ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php esc_html_e( 'Redirects are off. Saved ones are kept but not used.', 'custom-permalinks' ); ?>
						<a href="<?php echo esc_url( Custom_Permalinks_Settings_Page::url() ); ?>"><?php esc_html_e( 'Change in Settings', 'custom-permalinks' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( null !== $deleted ) : ?>
				<div class="notice <?php echo $deleted ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p>
						<?php
						echo esc_html(
							$deleted
								/* translators: %s: number of redirects. */
								? sprintf( _n( '%s redirect deleted.', '%s redirects deleted.', $deleted, 'custom-permalinks' ), number_format_i18n( $deleted ) )
								: __( 'No redirects were deleted. You can only delete redirects of posts and terms you can edit.', 'custom-permalinks' )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<p><?php esc_html_e( 'When you change a post\'s or term\'s custom permalink, its old URL is kept here and redirects (301) to the current one.', 'custom-permalinks' ); ?></p>

			<?php $table->views(); ?>

			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<input type="hidden" name="object_type" value="<?php echo esc_attr( $table->current_view() ); ?>" />
				<?php
				$table->search_box( __( 'Search old permalinks', 'custom-permalinks' ), 'cp-redirects-search' );
				$table->display();
				?>
			</form>

			<p class="description">
				<?php
				printf(
					/* translators: %s: link to GitHub. */
					esc_html__( 'Missing something? %s', 'custom-permalinks' ),
					'<a href="' . esc_url( self::FEEDBACK_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Suggest it or follow what\'s planned on GitHub.', 'custom-permalinks' ) . '</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Text for an empty table.
	 *
	 * @return void
	 */
	public function no_items() {
		if ( '' !== $this->search() ) {
			esc_html_e( 'No redirects match your search.', 'custom-permalinks' );

			return;
		}

		esc_html_e( 'No redirects yet. When you change a post\'s or term\'s custom permalink, its old URL will show here and redirect to the new one.', 'custom-permalinks' );
	}

	/**
	 * Views for all, posts and terms.
	 *
	 * @return string[]
	 */
	protected function get_views() {
		if ( ! self::can_view_terms() ) {
			return array();
		}

		$search  = $this->search();
		$current = $this->current_view();
		$counts  = array(
			'all'  => Custom_Permalinks_Redirects::count( 'post', $search ) + Custom_Permalinks_Redirects::count( 'term', $search ),
			'post' => Custom_Permalinks_Redirects::count( 'post', $search ),
			'term' => Custom_Permalinks_Redirects::count( 'term', $search ),
		);
		$labels  = array(
			'all'  => __( 'All', 'custom-permalinks' ),
			'post' => __( 'Posts', 'custom-permalinks' ),
			'term' => __( 'Categories and tags', 'custom-permalinks' ),
		);

		$views = array();
		foreach ( $labels as $view => $label ) {
			$url            = add_query_arg(
				array(
					'page'        => self::SLUG,
					'object_type' => $view,
					's'           => '' !== $search ? $search : false,
				),
				admin_url( 'admin.php' )
			);
			$views[ $view ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$view === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $view ] ) )
			);
		}

		return $views;
	}

	/**
	 * Columns.
	 *
	 * @return string[]
	 */
	public function get_columns() {
		$columns = array(
			'cb'        => '<input type="checkbox" />',
			'permalink' => __( 'Old permalink', 'custom-permalinks' ),
			'target'    => __( 'Redirects to', 'custom-permalinks' ),
			'item'      => __( 'Post or term', 'custom-permalinks' ),
			'type'      => __( 'Type', 'custom-permalinks' ),
		);

		if ( class_exists( 'SitePress' ) || defined( 'POLYLANG_VERSION' ) ) {
			$columns['language'] = __( 'Language', 'custom-permalinks' );
		}

		return $columns;
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'permalink' => array( 'permalink', false ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return string[]
	 */
	protected function get_bulk_actions() {
		return array(
			'delete' => __( 'Delete', 'custom-permalinks' ),
		);
	}

	/**
	 * Load the rows for the current page. Posts come before terms in the All view.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'permalink' );

		$view     = $this->current_view();
		$search   = $this->search();
		$per_page = $this->get_items_per_page( self::PER_PAGE_OPTION );
		$offset   = ( $this->get_pagenum() - 1 ) * $per_page;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only sorts the list.
		$order = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'DESC' : 'ASC';

		$post_count = 'term' === $view ? 0 : Custom_Permalinks_Redirects::count( 'post', $search );
		$term_count = 'post' === $view ? 0 : Custom_Permalinks_Redirects::count( 'term', $search );

		$items = array();
		if ( $offset < $post_count ) {
			$items = Custom_Permalinks_Redirects::get_list( 'post', $search, $order, $per_page, $offset );
		}

		$remaining = $per_page - count( $items );
		if ( 0 < $remaining && 0 < $term_count ) {
			$items = array_merge( $items, Custom_Permalinks_Redirects::get_list( 'term', $search, $order, $remaining, max( 0, $offset - $post_count ) ) );
		}

		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => $post_count + $term_count,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Whether the current user can edit the row's post or term.
	 *
	 * @param array $item Row.
	 *
	 * @return bool
	 */
	private function can_edit( $item ) {
		return current_user_can( 'term' === $item['type'] ? 'edit_term' : 'edit_post', $item['id'] );
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_cb( $item ) {
		if ( ! $this->can_edit( $item ) ) {
			return '';
		}

		$value = $item['type'] . ':' . $item['meta_id'];

		return sprintf(
			'<label class="screen-reader-text" for="cb-select-%1$s">%2$s</label><input id="cb-select-%1$s" type="checkbox" name="redirect[]" value="%3$s" />',
			esc_attr( str_replace( ':', '-', $value ) ),
			/* translators: %s: old permalink. */
			esc_html( sprintf( __( 'Select %s', 'custom-permalinks' ), $this->display_path( $item['permalink'] ) ) ),
			esc_attr( $value )
		);
	}

	/**
	 * Old permalink column, with the Delete row action.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_permalink( $item ) {
		$actions = array();
		if ( $this->can_edit( $item ) ) {
			$actions['delete'] = sprintf(
				'<a href="%s" class="submitdelete" aria-label="%s">%s</a>',
				esc_url( Custom_Permalinks_Redirects::delete_url( $item['type'], $item['meta_id'] ) ),
				/* translators: %s: old permalink. */
				esc_attr( sprintf( __( 'Delete the redirect from %s', 'custom-permalinks' ), $this->display_path( $item['permalink'] ) ) ),
				esc_html__( 'Delete', 'custom-permalinks' )
			);
		}

		return '<code>' . esc_html( $this->display_path( $item['permalink'] ) ) . '</code>' . $this->row_actions( $actions );
	}

	/**
	 * Redirects to column.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_target( $item ) {
		$url = Custom_Permalinks_Redirects::target_url( $item['type'], $item['id'] );
		if ( '' === $url ) {
			return '<span class="description">' . esc_html__( 'Not redirecting: the post isn\'t published.', 'custom-permalinks' ) . '</span>';
		}

		return sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>', esc_url( $url ), esc_html( urldecode( $url ) ) );
	}

	/**
	 * Post or term column.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_item( $item ) {
		if ( 'term' === $item['type'] ) {
			$term = get_term( $item['id'] );
			$name = $term instanceof WP_Term ? $term->name : '';
			$link = $term instanceof WP_Term ? get_edit_term_link( $term ) : '';
		} else {
			$name = get_the_title( $item['id'] );
			$link = get_edit_post_link( $item['id'] );
		}

		$name = '' !== $name ? $name : __( '(no title)', 'custom-permalinks' );
		if ( ! $link ) {
			return esc_html( $name );
		}

		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $name ) );
	}

	/**
	 * Type column.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_type( $item ) {
		if ( 'term' === $item['type'] ) {
			$term   = get_term( $item['id'] );
			$object = $term instanceof WP_Term ? get_taxonomy( $term->taxonomy ) : null;
		} else {
			$object = get_post_type_object( (string) get_post_type( $item['id'] ) );
		}

		return $object ? esc_html( $object->labels->singular_name ) : '';
	}

	/**
	 * Language column.
	 *
	 * @param array $item Row.
	 *
	 * @return string
	 */
	protected function column_language( $item ) {
		if ( 'term' === $item['type'] ) {
			$language = function_exists( 'pll_get_term_language' ) ? pll_get_term_language( $item['id'] ) : '';
		} else {
			$language = apply_filters(
				'wpml_element_language_code',
				null,
				array(
					'element_id'   => $item['id'],
					'element_type' => get_post_type( $item['id'] ),
				)
			);
			if ( ! $language && function_exists( 'pll_get_post_language' ) ) {
				$language = pll_get_post_language( $item['id'] );
			}
			if ( ! $language ) {
				$language = get_post_meta( $item['id'], 'custom_permalink_language', true );
			}
		}

		return esc_html( is_string( $language ) ? $language : '' );
	}

	/**
	 * Show a stored permalink as a readable path.
	 *
	 * @param string $permalink Stored permalink.
	 *
	 * @return string
	 */
	private function display_path( $permalink ) {
		return '/' . urldecode( ltrim( $permalink, '/' ) );
	}
}
