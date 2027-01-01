<?php
/**
 * Tests for post and page custom permalinks.
 *
 * @package CustomPermalinks
 */

/**
 * Post and page permalink tests.
 */
class Test_Post_Permalinks extends Custom_Permalinks_TestCase {

	/**
	 * The post link uses the custom permalink.
	 */
	public function test_post_link_uses_custom_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->assertSame( home_url( '/custom/post-path/' ), get_permalink( $post_id ) );
	}

	/**
	 * The page link uses the custom permalink.
	 */
	public function test_page_link_uses_custom_permalink() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'original-page',
			)
		);
		$this->set_post_permalink( $page_id, 'custom/page-path/' );

		$this->assertSame( home_url( '/custom/page-path/' ), get_permalink( $page_id ) );
	}

	/**
	 * Requesting the custom permalink loads the post.
	 */
	public function test_custom_permalink_request_loads_post() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->go_to( home_url( '/custom/post-path/' ) );

		$this->assertTrue( is_single() );
		$this->assertSame( $post_id, get_queried_object_id() );
	}

	/**
	 * Requesting the custom permalink loads the page.
	 */
	public function test_custom_permalink_request_loads_page() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'original-page',
			)
		);
		$this->set_post_permalink( $page_id, 'custom/page-path/' );

		$this->go_to( home_url( '/custom/page-path/' ) );

		$this->assertTrue( is_page() );
		$this->assertSame( $page_id, get_queried_object_id() );
	}

	/**
	 * A percent-encoded request matches a custom permalink saved unencoded.
	 */
	public function test_percent_encoded_request_matches_unencoded_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'привет-мир/' );

		$this->go_to( home_url( '/' . rawurlencode( 'привет-мир' ) . '/' ) );

		$this->assertTrue( is_single() );
		$this->assertSame( $post_id, get_queried_object_id() );
	}

	/**
	 * A shorter permalink the request starts with doesn't win over an exact
	 * percent-encoded match.
	 */
	public function test_encoded_permalink_wins_over_shorter_prefix_permalink() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'shop',
			)
		);
		$this->set_post_permalink( $page_id, 'product/' );

		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'product/' . utf8_uri_encode( 'سلام' ) . '/' );

		$this->go_to( home_url( '/product/' . rawurlencode( 'سلام' ) . '/' ) );

		$this->assertTrue( is_single() );
		$this->assertSame( $post_id, get_queried_object_id() );
	}

	/**
	 * A permalink only matches longer URLs that continue after a slash.
	 *
	 * @dataProvider data_prefix_permalinks
	 *
	 * @param string $permalink Custom permalink.
	 */
	public function test_prefix_match_ends_at_slash( $permalink ) {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, $permalink );

		$match = Custom_Permalinks_Frontend::test_url( home_url( '/shop/cart/' ) )['match'];
		$this->assertSame( $post_id, $match['object']['id'] );
		$this->assertFalse( $match['exact'] );

		foreach ( array( '/shopping/', '/shop-sale/', '/shopping/cart/' ) as $path ) {
			$this->assertNull( Custom_Permalinks_Frontend::test_url( home_url( $path ) )['match'], $path );
		}
	}

	/**
	 * The same permalink with and without a trailing slash.
	 *
	 * @return array[]
	 */
	public function data_prefix_permalinks() {
		return array(
			'no trailing slash' => array( 'shop' ),
			'trailing slash'    => array( 'shop/' ),
		);
	}

	/**
	 * A pending post's short permalink doesn't take over a page.
	 */
	public function test_short_pending_permalink_does_not_take_over_page() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'about',
			)
		);
		$post_id = self::factory()->post->create( array( 'post_status' => 'pending' ) );
		$this->set_post_permalink( $post_id, 'a' );

		$this->go_to( home_url( '/about/' ) );

		$this->assertSame( $page_id, get_queried_object_id() );
	}

	/**
	 * A multibyte custom permalink still matches with an endpoint appended.
	 */
	public function test_multibyte_permalink_matches_with_endpoint() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'سلام/' );

		$this->go_to( home_url( '/' . rawurlencode( 'سلام' ) . '/feed/' ) );

		$this->assertTrue( is_feed() );
		$this->assertSame( 'original-post', get_query_var( 'name' ) );
	}

	/**
	 * The canonical redirect keeps a percent-encoded permalink without a
	 * trailing slash, so it doesn't loop with the plugin's own redirect.
	 */
	public function test_encoded_permalink_without_trailing_slash_has_no_canonical_redirect() {
		$page_id   = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'original-page',
			)
		);
		$permalink = utf8_uri_encode( 'パワーエレクトロニクス' );
		$this->set_post_permalink( $page_id, $permalink );

		$url = home_url( '/' . $permalink . '?utm_source=x' );
		$this->go_to( $url );

		$this->assertTrue( is_page() );
		$this->assertSame( $page_id, get_queried_object_id() );
		$this->assertNull( redirect_canonical( $url, false ) );
	}

	/**
	 * Requesting the original permalink redirects to the custom one.
	 */
	public function test_original_permalink_redirects_to_custom_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->assertSame(
			home_url( '/custom/post-path/' ),
			$this->get_redirect( home_url( '/original-post/' ) )
		);
	}

	/**
	 * Requesting the custom permalink doesn't redirect.
	 */
	public function test_custom_permalink_request_does_not_redirect() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->assertNull( $this->get_redirect( home_url( '/custom/post-path/' ) ) );
	}

	/**
	 * The query string survives the redirect to the custom permalink.
	 */
	public function test_redirect_keeps_query_string() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->assertSame(
			home_url( '/custom/post-path/?utm_source=test' ),
			$this->get_redirect( home_url( '/original-post/?utm_source=test' ) )
		);
	}

	/**
	 * Posts without a custom permalink keep the default one.
	 */
	public function test_post_without_custom_permalink_is_unchanged() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'plain-post' ) );

		$this->assertSame( home_url( '/plain-post/' ), get_permalink( $post_id ) );
		$this->assertNull( $this->get_redirect( home_url( '/plain-post/' ) ) );
	}

	/**
	 * Deleting the post removes its custom permalink.
	 */
	public function test_deleting_post_removes_custom_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		wp_delete_post( $post_id, true );

		$this->assertSame( 0, url_to_postid( home_url( '/custom/post-path/' ) ) );
	}

	/**
	 * A turned-off post type keeps its existing permalink and ignores edits.
	 */
	public function test_disabled_post_type_keeps_existing_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'kept/path/' );
		update_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, array( 'post' ) );

		$this->assertSame( 'kept/path/', $this->save_requested_permalink( $post_id, 'new/path/' ) );

		$this->go_to( home_url( '/kept/path/' ) );
		$this->assertSame( $post_id, get_queried_object_id() );
		$this->assertSame( home_url( '/kept/path/' ), get_permalink( $post_id ) );
	}

	/**
	 * Permalinks are only generated from the structure for turned-on post types.
	 */
	public function test_disabled_post_type_skips_generation() {
		update_option( 'custom_permalinks_post_types_settings', array( 'post' => 'blog/%postname%/' ) );

		$enabled_id = self::factory()->post->create( array( 'post_name' => 'enabled-post' ) );
		$this->assertSame( 'blog/enabled-post/', get_post_meta( $enabled_id, 'custom_permalink', true ) );

		update_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, array( 'post' ) );
		$disabled_id = self::factory()->post->create( array( 'post_name' => 'disabled-post' ) );
		$this->assertSame( '', get_post_meta( $disabled_id, 'custom_permalink', true ) );
	}

	/**
	 * Only the listed post types are turned off.
	 */
	public function test_is_post_type_enabled() {
		$this->assertTrue( Custom_Permalinks_Form::is_post_type_enabled( 'post' ) );

		update_option( Custom_Permalinks_Form::DISABLED_POST_TYPES_OPTION, array( 'product' ) );
		$this->assertTrue( Custom_Permalinks_Form::is_post_type_enabled( 'post' ) );
		$this->assertFalse( Custom_Permalinks_Form::is_post_type_enabled( 'product' ) );
	}

	/**
	 * A cached lookup is dropped when the permalink moves to another post.
	 */
	public function test_cached_lookup_follows_permalink_change() {
		$first_id  = self::factory()->post->create( array( 'post_name' => 'first-post' ) );
		$second_id = self::factory()->post->create( array( 'post_name' => 'second-post' ) );
		$this->set_post_permalink( $first_id, 'shared/path/' );

		$this->go_to( home_url( '/shared/path/' ) );
		$this->assertSame( $first_id, get_queried_object_id() );

		$this->set_post_permalink( $first_id, 'moved/path/' );
		$this->set_post_permalink( $second_id, 'shared/path/' );

		$this->go_to( home_url( '/shared/path/' ) );
		$this->assertSame( $second_id, get_queried_object_id() );
	}

	/**
	 * Trashing or restoring a post with a custom permalink clears the cached lookups.
	 */
	public function test_trash_and_untrash_clear_cached_lookups() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'trash-post' ) );
		$this->set_post_permalink( $post_id, 'trash/path/' );

		$before = wp_cache_get_last_changed( 'custom_permalinks' );
		wp_trash_post( $post_id );
		$trashed = wp_cache_get_last_changed( 'custom_permalinks' );
		$this->assertNotSame( $before, $trashed );

		wp_untrash_post( $post_id );
		$this->assertNotSame( $trashed, wp_cache_get_last_changed( 'custom_permalinks' ) );
	}

	/**
	 * Requests that differ only by slash or hyphen don't share a cache entry.
	 */
	public function test_slash_and_hyphen_requests_are_cached_apart() {
		$slash_id  = self::factory()->post->create( array( 'post_name' => 'slash-post' ) );
		$hyphen_id = self::factory()->post->create( array( 'post_name' => 'hyphen-post' ) );
		$this->set_post_permalink( $slash_id, 'alpha/beta/' );
		$this->set_post_permalink( $hyphen_id, 'alpha-beta/' );

		$this->go_to( home_url( '/alpha/beta/' ) );
		$this->assertSame( $slash_id, get_queried_object_id() );

		$this->go_to( home_url( '/alpha-beta/' ) );
		$this->assertSame( $hyphen_id, get_queried_object_id() );
	}

	/**
	 * Save a custom permalink the way the edit screen does.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $permalink Requested custom permalink.
	 *
	 * @return string Saved custom permalink.
	 */
	private function save_requested_permalink( $post_id, $permalink ) {
		$this->log_in( 'administrator' );
		$_REQUEST['custom_permalink'] = $permalink;
		try {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => 'Updated',
				)
			);
		} finally {
			unset( $_REQUEST['custom_permalink'] );
		}

		return get_post_meta( $post_id, 'custom_permalink', true );
	}

	/**
	 * An attachment with the same slug doesn't add a number to the permalink.
	 */
	public function test_attachment_slug_does_not_suffix_permalink() {
		self::factory()->attachment->create(
			array(
				'post_name'      => 'shared-slug',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->assertSame( 'shared-slug/', $this->save_requested_permalink( $post_id, 'shared-slug/' ) );
		$this->assertSame( 'blog/shared-slug/', $this->save_requested_permalink( $post_id, 'blog/shared-slug/' ) );
	}

	/**
	 * Another post's original permalink still adds a number to the permalink.
	 */
	public function test_other_post_permalink_suffixes_permalink() {
		self::factory()->post->create( array( 'post_name' => 'taken-slug' ) );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->assertSame( 'taken-slug-2/', $this->save_requested_permalink( $post_id, 'taken-slug/' ) );
	}

	/**
	 * A trashed post's custom permalink can be reused.
	 */
	public function test_trashed_post_permalink_can_be_reused() {
		$trashed_id = self::factory()->post->create( array( 'post_name' => 'trash-post' ) );
		$this->set_post_permalink( $trashed_id, 'reused/path/' );
		wp_trash_post( $trashed_id );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->assertSame( 'reused/path/', $this->save_requested_permalink( $post_id, 'reused/path/' ) );
	}

	/**
	 * Restoring a post whose custom permalink was reused adds a number to it.
	 */
	public function test_restored_post_gets_free_permalink() {
		$trashed_id = self::factory()->post->create( array( 'post_name' => 'trash-post' ) );
		$this->set_post_permalink( $trashed_id, 'reused/path/' );
		wp_trash_post( $trashed_id );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->save_requested_permalink( $post_id, 'reused/path/' );

		wp_untrash_post( $trashed_id );

		$this->assertSame( 'reused/path-2/', get_post_meta( $trashed_id, 'custom_permalink', true ) );
		$this->assertSame( 'reused/path/', get_post_meta( $post_id, 'custom_permalink', true ) );
	}

	/**
	 * Restoring a post whose custom permalink is still free keeps it.
	 */
	public function test_restored_post_keeps_free_permalink() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'trash-post' ) );
		$this->set_post_permalink( $post_id, 'kept/path/' );
		wp_trash_post( $post_id );

		wp_untrash_post( $post_id );

		$this->assertSame( 'kept/path/', get_post_meta( $post_id, 'custom_permalink', true ) );
	}

	/**
	 * A category's custom permalink adds a number to the post permalink.
	 */
	public function test_term_custom_permalink_suffixes_permalink() {
		$category = self::factory()->category->create_and_get();
		$this->set_term_permalink( $category, 'latest-news/' );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->assertSame( 'latest-news-2/', $this->save_requested_permalink( $post_id, 'latest-news/' ) );
		$this->assertSame( 'latest-news-2', $this->save_requested_permalink( $post_id, 'latest-news' ) );
	}

	/**
	 * A category's default link adds a number to the post permalink.
	 */
	public function test_term_default_link_suffixes_permalink() {
		self::factory()->category->create( array( 'slug' => 'plain' ) );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->assertSame( 'category/plain-2/', $this->save_requested_permalink( $post_id, 'category/plain/' ) );
	}

	/**
	 * A new page whose default link is another post's custom permalink gets a free slug.
	 */
	public function test_new_page_default_link_clash_changes_slug() {
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'plans-and-pricing/' );

		$page_id = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Plans and Pricing',
			)
		);

		$this->assertSame( 'plans-and-pricing-2', get_post( $page_id )->post_name );

		$this->go_to( home_url( '/plans-and-pricing-2/' ) );

		$this->assertTrue( is_page() );
		$this->assertSame( $page_id, get_queried_object_id() );
	}

	/**
	 * A new post whose default link is a term's custom permalink gets a free slug.
	 */
	public function test_new_post_default_link_term_clash_changes_slug() {
		$category = self::factory()->category->create_and_get();
		$this->set_term_permalink( $category, 'latest-news/' );

		$post_id = self::factory()->post->create( array( 'post_title' => 'Latest News' ) );

		$this->assertSame( 'latest-news-2', get_post( $post_id )->post_name );
	}

	/**
	 * Editing a published page without changing its slug or parent never renames it, so its child pages stay.
	 */
	public function test_edited_page_without_move_keeps_slug() {
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'parent-page',
			)
		);
		// An older clash, saved before this check existed.
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'parent-page/' );

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => 'Edited',
			)
		);

		$this->assertSame( 'parent-page', get_post( $page_id )->post_name );
	}

	/**
	 * Changing a published page's slug onto a custom permalink gets a free slug.
	 */
	public function test_page_slug_change_onto_custom_permalink_changes_slug() {
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'taken-page/' );
		$page_id = self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'free-page',
			)
		);

		wp_update_post(
			array(
				'ID'        => $page_id,
				'post_name' => 'taken-page',
			)
		);

		$this->assertSame( 'taken-page-2', get_post( $page_id )->post_name );
	}

	/**
	 * Publishing a draft whose default link is taken gets a free slug.
	 */
	public function test_publishing_draft_onto_custom_permalink_changes_slug() {
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'draft-taken/' );
		$post_id = self::factory()->post->create(
			array(
				'post_name'   => 'draft-taken',
				'post_status' => 'draft',
			)
		);

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'draft-taken-2', get_post( $post_id )->post_name );
	}

	/**
	 * A post with its own custom permalink keeps its slug.
	 */
	public function test_post_with_custom_permalink_keeps_slug() {
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'kept-slug/' );

		$post_id = self::factory()->post->create(
			array(
				'post_name'   => 'draft-slug',
				'post_status' => 'draft',
			)
		);
		$this->set_post_permalink( $post_id, 'own/path/' );
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_name'   => 'kept-slug',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'kept-slug', get_post( $post_id )->post_name );
	}

	/**
	 * A draft keeps its slug until it is published.
	 */
	public function test_draft_keeps_slug() {
		$owner_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $owner_id, 'draft-clash/' );

		$post_id = self::factory()->post->create(
			array(
				'post_name'   => 'draft-clash',
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 'draft-clash', get_post( $post_id )->post_name );
	}
}
