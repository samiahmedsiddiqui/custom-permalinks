<?php
/**
 * Tests for who can save custom permalinks and which paths they can use.
 *
 * @package CustomPermalinks
 */

/**
 * Permission, nonce and reserved path tests.
 */
class Test_Permalink_Security extends Custom_Permalinks_TestCase {

	/**
	 * Remove the submitted form fields.
	 */
	public function tear_down() {
		unset(
			$_REQUEST['custom_permalink'],
			$_REQUEST['_custom_permalinks_term_nonce'],
			$_REQUEST['_custom_permalinks_post_nonce']
		);

		parent::tear_down();
	}

	/**
	 * Submit the term form for an existing tag.
	 *
	 * @param WP_Term $tag       Tag.
	 * @param string  $permalink Requested custom permalink.
	 * @param string  $action    Nonce action.
	 *
	 * @return string|null Saved custom permalink.
	 */
	private function submit_term( $tag, $permalink, $action ) {
		$_REQUEST['custom_permalink']              = $permalink;
		$_REQUEST['_custom_permalinks_term_nonce'] = wp_create_nonce( $action );
		wp_update_term( $tag->term_id, 'post_tag', array( 'description' => 'Updated' ) );

		return get_term_meta( $tag->term_id, Custom_Permalinks_Terms::META_KEY, true );
	}

	/**
	 * Submit the post form.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $permalink Requested custom permalink.
	 *
	 * @return string Saved custom permalink.
	 */
	private function submit_post( $post_id, $permalink ) {
		$_REQUEST['custom_permalink']              = $permalink;
		$_REQUEST['_custom_permalinks_post_nonce'] = wp_create_nonce( Custom_Permalinks_Form::POST_NONCE_ACTION . $post_id );
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => 'Updated',
			)
		);

		return get_post_meta( $post_id, 'custom_permalink', true );
	}

	/**
	 * A user who can edit terms can save a term permalink from either form.
	 */
	public function test_editor_can_save_term_permalink() {
		$this->log_in( 'editor' );
		$tag = self::factory()->tag->create_and_get();

		$this->assertSame( 'from/edit/', $this->submit_term( $tag, 'from/edit/', Custom_Permalinks_Form::TERM_NONCE_ACTION . $tag->term_id ) );
		$this->assertSame( 'from/add/', $this->submit_term( $tag, 'from/add/', Custom_Permalinks_Form::TERM_NONCE_ACTION . 'post_tag' ) );
	}

	/**
	 * A contributor can't save a term permalink, even with a valid nonce.
	 */
	public function test_contributor_cannot_save_term_permalink() {
		$this->log_in( 'contributor' );
		$tag = self::factory()->tag->create_and_get();

		$this->assertSame( '', $this->submit_term( $tag, 'taken/', Custom_Permalinks_Form::TERM_NONCE_ACTION . $tag->term_id ) );
	}

	/**
	 * A nonce from the post form isn't accepted for the term with the same ID.
	 */
	public function test_post_nonce_is_rejected_for_term() {
		$this->log_in( 'administrator' );
		$tag = self::factory()->tag->create_and_get();

		$this->assertSame( '', $this->submit_term( $tag, 'taken/', Custom_Permalinks_Form::POST_NONCE_ACTION . $tag->term_id ) );
	}

	/**
	 * A contributor can set the permalink of their own pending post only.
	 */
	public function test_contributor_can_only_save_own_post_permalink() {
		$user_id = $this->log_in( 'contributor' );
		$own     = self::factory()->post->create(
			array(
				'post_author' => $user_id,
				'post_status' => 'pending',
			)
		);
		$other   = self::factory()->post->create( array( 'post_author' => 0 ) );

		$this->assertSame( 'my/post/', $this->submit_post( $own, 'my/post/' ) );
		$this->assertSame( '', $this->submit_post( $other, 'not/mine/' ) );
	}

	/**
	 * Permalinks that WordPress needs for itself.
	 *
	 * @return array[]
	 */
	public function data_reserved_permalinks() {
		return array(
			'rest prefix'      => array( 'wp-json' ),
			'trailing slash'   => array( 'wp-json/' ),
			'rest route'       => array( 'wp-json/wp/v2/posts' ),
			'capital letters'  => array( 'WP-JSON' ),
			'double slash'     => array( 'wp-json//wp' ),
			'encoded'          => array( 'wp%2djson' ),
			'index permalinks' => array( 'index.php/wp-json' ),
			'robots'           => array( 'robots.txt' ),
			'sitemap'          => array( 'wp-sitemap.xml' ),
		);
	}

	/**
	 * A post or term can't take a reserved path, and keeps its previous permalink.
	 *
	 * @dataProvider data_reserved_permalinks
	 *
	 * @param string $permalink Reserved permalink.
	 */
	public function test_reserved_path_is_rejected( $permalink ) {
		$this->log_in( 'administrator' );
		$post_id = self::factory()->post->create();
		$this->set_post_permalink( $post_id, 'previous/post/' );
		$tag = self::factory()->tag->create_and_get();
		$this->set_term_permalink( $tag, 'previous/tag/' );

		$this->assertTrue( Custom_Permalinks_Frontend::is_reserved_path( $permalink ) );
		$this->assertSame( 'previous/post/', $this->submit_post( $post_id, $permalink ) );

		$result = Custom_Permalinks_Terms::save( $tag->term_id, $permalink, 'tag', $tag->slug );
		$this->assertWPError( $result );
		$this->assertSame( 'custom_permalinks_reserved', $result->get_error_code() );
		$this->assertSame( 'previous/tag/', Custom_Permalinks_Terms::get_permalink( $tag->term_id ) );
	}

	/**
	 * Paths that only look like a reserved one stay available.
	 */
	public function test_similar_paths_are_not_reserved() {
		foreach ( array( '', 'wp-json-guide/', 'blog/wp-json/', 'robots/' ) as $path ) {
			$this->assertFalse( Custom_Permalinks_Frontend::is_reserved_path( $path ), $path );
		}
	}

	/**
	 * The filter reserves more paths.
	 */
	public function test_filter_reserves_path() {
		add_filter(
			'custom_permalinks_reserved_paths',
			function ( $paths ) {
				$paths[] = '/feed/';

				return $paths;
			}
		);

		$this->assertTrue( Custom_Permalinks_Frontend::is_reserved_path( 'feed/rss2' ) );
	}

	/**
	 * A permalink saved before paths were reserved no longer breaks the REST API.
	 */
	public function test_saved_permalink_does_not_take_over_rest_api() {
		$tag = self::factory()->tag->create_and_get();
		update_term_meta( $tag->term_id, Custom_Permalinks_Terms::META_KEY, 'wp-json' );
		update_option(
			'custom_permalink_table',
			array(
				'wp-json' => array(
					'id'   => $tag->term_id,
					'kind' => 'tag',
				),
			)
		);

		// The second one is shorter, and would match as the start of the request.
		foreach ( array( 'wp-json', 'wp-j' ) as $permalink ) {
			$post_id = self::factory()->post->create( array( 'post_status' => 'pending' ) );
			$this->set_post_permalink( $post_id, $permalink );
		}

		foreach ( array( '/wp-json', '/wp-json/wp/v2/posts' ) as $path ) {
			$result = Custom_Permalinks_Frontend::test_url( home_url( $path ) );

			$this->assertNull( $result['match'], $path );
			$this->assertSame( '', $result['redirect'], $path );
		}
	}
}
