<?php
/**
 * Tests for term custom permalinks.
 *
 * @package CustomPermalinks
 */

/**
 * Term permalink tests.
 */
class Test_Term_Permalinks extends Custom_Permalinks_TestCase {

	/**
	 * Category with a custom permalink and two posts, one per archive page.
	 *
	 * @var WP_Term
	 */
	private $category;

	/**
	 * Create the category and its posts.
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'posts_per_page', 1 );

		$this->category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		self::factory()->post->create_many( 2, array( 'post_category' => array( $this->category->term_id ) ) );

		$this->set_term_permalink( $this->category, 'custom-news/' );
	}

	/**
	 * The term link uses the custom permalink.
	 */
	public function test_term_link_uses_custom_permalink() {
		$this->assertSame( home_url( '/custom-news/' ), get_term_link( $this->category ) );
	}

	/**
	 * Requesting the custom permalink loads the category archive.
	 */
	public function test_custom_permalink_request_loads_category() {
		$this->go_to( home_url( '/custom-news/' ) );

		$this->assertTrue( is_category() );
		$this->assertSame( $this->category->term_id, get_queried_object_id() );
	}

	/**
	 * Paged requests on the custom permalink load the requested page.
	 */
	public function test_paged_custom_permalink_request_loads_page() {
		$this->go_to( home_url( '/custom-news/page/2/' ) );

		$this->assertTrue( is_category() );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );
	}

	/**
	 * Requesting the original term link redirects to the custom one.
	 */
	public function test_original_term_link_redirects_to_custom_permalink() {
		$this->assertSame(
			home_url( '/custom-news/' ),
			$this->get_redirect( home_url( '/category/news/' ) )
		);
	}

	/**
	 * The page number survives the redirect to the custom permalink.
	 */
	public function test_redirect_keeps_page_number() {
		$this->assertSame(
			home_url( '/custom-news/page/2/' ),
			$this->get_redirect( home_url( '/category/news/page/2/' ) )
		);
	}

	/**
	 * Deleting the term removes its custom permalink.
	 */
	public function test_deleting_term_removes_custom_permalink() {
		wp_delete_term( $this->category->term_id, 'category' );

		$this->assertArrayNotHasKey( 'custom-news/', (array) get_option( 'custom_permalink_table', array() ) );
	}

	/**
	 * Set up a numeric category whose custom permalink is its own slug, under `/%category%/%postname%/`.
	 *
	 * @param string $permalink Custom permalink for the category.
	 *
	 * @return array Category and post IDs.
	 */
	private function set_up_category_base_permalink( $permalink ) {
		$this->set_permalink_structure( '/%category%/%postname%/' );

		$category = self::factory()->category->create_and_get( array( 'slug' => '101' ) );
		$post_id  = self::factory()->post->create(
			array(
				'post_name'     => 'post-name',
				'post_category' => array( $category->term_id ),
			)
		);
		$this->set_term_permalink( $category, $permalink );

		return array( $category->term_id, $post_id );
	}

	/**
	 * Category permalinks with and without a trailing slash.
	 *
	 * @return array
	 */
	public function data_category_base_permalinks() {
		return array(
			'no trailing slash' => array( '101' ),
			'trailing slash'    => array( '101/' ),
		);
	}

	/**
	 * Posts under a category permalink that matches their native path still load.
	 *
	 * @dataProvider data_category_base_permalinks
	 *
	 * @param string $permalink Custom permalink for the category.
	 */
	public function test_post_under_category_permalink_loads_post( $permalink ) {
		list( $category_id, $post_id ) = $this->set_up_category_base_permalink( $permalink );

		$this->go_to( home_url( '/101/post-name/' ) );

		$this->assertTrue( is_single() );
		$this->assertSame( $post_id, get_queried_object_id() );

		$this->go_to( home_url( '/' . $permalink ) );

		$this->assertTrue( is_category() );
		$this->assertSame( $category_id, get_queried_object_id() );
	}

	/**
	 * Feeds under a category permalink still load the category feed.
	 */
	public function test_feed_under_category_permalink_loads_category_feed() {
		list( $category_id ) = $this->set_up_category_base_permalink( '101/' );

		$this->go_to( home_url( '/101/feed/' ) );

		$this->assertTrue( is_feed() );
		$this->assertTrue( is_category() );
		$this->assertSame( $category_id, get_queried_object_id() );
	}

	/**
	 * A permalink without a trailing slash only matches longer URLs after a slash.
	 */
	public function test_prefix_match_ends_at_slash() {
		$tag = self::factory()->tag->create_and_get();
		$this->set_term_permalink( $tag, 'shop' );

		$match = Custom_Permalinks_Frontend::test_url( home_url( '/shop/feed/' ) )['match'];
		$this->assertSame( $tag->term_id, $match['object']['id'] );
		$this->assertNull( Custom_Permalinks_Frontend::test_url( home_url( '/shopping/' ) )['match'] );
	}

	/**
	 * A new term whose default link is another term's custom permalink gets a free slug.
	 */
	public function test_new_term_default_link_clash_changes_slug() {
		$this->set_term_permalink( $this->category, 'category/new-1/' );

		$term_id = self::factory()->category->create( array( 'name' => 'New 1' ) );

		$this->assertSame( 'new-1-2', get_term( $term_id )->slug );
		$this->assertSame( home_url( '/category/new-1-2/' ), get_term_link( $term_id ) );

		$this->go_to( home_url( '/category/new-1-2/' ) );

		$this->assertTrue( is_category() );
		$this->assertSame( $term_id, get_queried_object_id() );
	}

	/**
	 * Renaming a term's slug onto another term's custom permalink gets a free slug.
	 */
	public function test_edited_term_default_link_clash_changes_slug() {
		$this->set_term_permalink( $this->category, 'category/taken/' );
		$term_id = self::factory()->category->create( array( 'slug' => 'free' ) );

		wp_update_term( $term_id, 'category', array( 'slug' => 'taken' ) );

		$this->assertSame( 'taken-2', get_term( $term_id )->slug );
	}

	/**
	 * Editing a term without changing its slug or parent never renames it, so post URLs under it stay.
	 */
	public function test_edited_term_without_move_keeps_slug() {
		$term_id = self::factory()->category->create( array( 'slug' => 'existing' ) );
		// An older clash, saved before this check existed.
		update_term_meta( $this->category->term_id, Custom_Permalinks_Terms::META_KEY, 'category/existing/' );

		wp_update_term( $term_id, 'category', array( 'description' => 'Edited' ) );

		$this->assertSame( 'existing', get_term( $term_id )->slug );
	}

	/**
	 * A term without a clash keeps its slug.
	 */
	public function test_new_term_without_clash_keeps_slug() {
		$term_id = self::factory()->category->create( array( 'slug' => 'unique' ) );

		$this->assertSame( 'unique', get_term( $term_id )->slug );
	}

	/**
	 * A custom permalink can't take another term's default link.
	 */
	public function test_save_rejects_other_terms_default_link() {
		$tag    = self::factory()->tag->create_and_get( array( 'slug' => 'owned' ) );
		$result = Custom_Permalinks_Terms::save( $this->category->term_id, 'tag/owned/', 'category', 'news' );

		$this->assertWPError( $result );
		$this->assertSame( $tag->term_id, $result->get_error_data()['term_id'] );
		$this->assertSame( 'custom-news/', Custom_Permalinks_Terms::get_permalink( $this->category->term_id ) );
	}

	/**
	 * A custom permalink can't take another term's custom permalink with a different trailing slash.
	 */
	public function test_save_rejects_other_terms_permalink_without_slash() {
		$tag    = self::factory()->tag->create_and_get();
		$result = Custom_Permalinks_Terms::save( $tag->term_id, 'custom-news', 'tag', $tag->slug );

		$this->assertWPError( $result );
		$this->assertSame( $this->category->term_id, $result->get_error_data()['term_id'] );
	}

	/**
	 * A custom permalink can't take a post's custom permalink.
	 */
	public function test_save_rejects_post_custom_permalink() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'custom_permalink', 'blog/hello/' );

		$result = Custom_Permalinks_Terms::save( $this->category->term_id, 'blog/hello', 'category', 'news' );

		$this->assertWPError( $result );
		$this->assertSame( $post_id, $result->get_error_data()['post_id'] );
		$this->assertSame( 'custom-news/', Custom_Permalinks_Terms::get_permalink( $this->category->term_id ) );
	}

	/**
	 * A custom permalink can't take a page's default link.
	 */
	public function test_save_rejects_post_default_link() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'about',
			)
		);

		$result = Custom_Permalinks_Terms::save( $this->category->term_id, 'about/', 'category', 'news' );

		$this->assertWPError( $result );
		$this->assertSame( $page_id, $result->get_error_data()['post_id'] );
	}

	/**
	 * A new term whose default link is a post's custom permalink gets a free slug.
	 */
	public function test_new_term_default_link_post_clash_changes_slug() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'custom_permalink', 'category/blog/' );

		$term_id = self::factory()->category->create( array( 'slug' => 'blog' ) );

		$this->assertSame( 'blog-2', get_term( $term_id )->slug );
	}
}
