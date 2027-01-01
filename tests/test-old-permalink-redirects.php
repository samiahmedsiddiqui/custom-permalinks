<?php
/**
 * Tests for redirecting old custom permalinks.
 *
 * @package CustomPermalinks
 */

/**
 * Old permalink redirect tests.
 */
class Test_Old_Permalink_Redirects extends Custom_Permalinks_TestCase {

	/**
	 * Get the old permalinks stored for a post or term, newest first.
	 *
	 * @param string $type      `post` or `term`.
	 * @param int    $object_id Object ID.
	 *
	 * @return string[]
	 */
	private function old_permalinks( $type, $object_id ) {
		return wp_list_pluck( Custom_Permalinks_Redirects::object_rows( $type, $object_id ), 'meta_value' );
	}

	/**
	 * Create a published post and move its custom permalink from `old/path/` to `new/path/`.
	 *
	 * @return int Post ID.
	 */
	private function moved_post() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'moved-post' ) );
		$this->set_post_permalink( $post_id, 'old/path/' );
		$this->set_post_permalink( $post_id, 'new/path/' );

		return $post_id;
	}

	/**
	 * A published post's old custom permalink redirects to the new one.
	 */
	public function test_changed_post_permalink_redirects() {
		$post_id = $this->moved_post();

		$this->assertSame( array( 'old/path/' ), $this->old_permalinks( 'post', $post_id ) );
		$this->assertSame( home_url( '/new/path/' ), $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * The old permalink also matches without its trailing slash.
	 */
	public function test_request_without_trailing_slash_redirects() {
		$this->moved_post();

		$this->assertSame( home_url( '/new/path/' ), $this->get_redirect( home_url( '/old/path' ) ) );
	}

	/**
	 * The page number and query string survive the redirect.
	 */
	public function test_redirect_keeps_page_number_and_query() {
		$this->moved_post();

		$this->assertSame(
			home_url( '/new/path/page/2/?utm_source=test' ),
			$this->get_redirect( home_url( '/old/path/page/2/?utm_source=test' ) )
		);
	}

	/**
	 * The new permalink itself doesn't redirect.
	 */
	public function test_new_permalink_does_not_redirect() {
		$this->moved_post();

		$this->assertNull( $this->get_redirect( home_url( '/new/path/' ) ) );
	}

	/**
	 * A removed custom permalink redirects to the post's WordPress URL.
	 */
	public function test_removed_permalink_redirects_to_original_url() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'plain-post' ) );
		$this->set_post_permalink( $post_id, 'custom/path/' );
		delete_post_meta( $post_id, 'custom_permalink' );

		$this->assertSame( home_url( '/plain-post/' ), $this->get_redirect( home_url( '/custom/path/' ) ) );
	}

	/**
	 * Changes made before a post is published are never public, so they aren't kept.
	 */
	public function test_draft_permalink_change_is_not_kept() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->set_post_permalink( $post_id, 'draft/one/' );
		$this->set_post_permalink( $post_id, 'draft/two/' );

		$this->assertSame( array(), $this->old_permalinks( 'post', $post_id ) );
	}

	/**
	 * Publishing a draft with a new permalink doesn't keep the draft's permalink.
	 */
	public function test_publishing_with_new_permalink_does_not_keep_draft_permalink() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$this->set_post_permalink( $post_id, 'draft/path/' );

		// Publish and change the permalink in one save, as the edit screen does.
		$this->log_in( 'administrator' );
		$_REQUEST['custom_permalink'] = 'live/path/';
		try {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'publish',
				)
			);
		} finally {
			unset( $_REQUEST['custom_permalink'] );
		}

		$this->assertSame( 'live/path/', get_post_meta( $post_id, 'custom_permalink', true ) );
		$this->assertSame( array(), $this->old_permalinks( 'post', $post_id ) );
	}

	/**
	 * Changing a published post's permalink on the edit screen keeps the old one.
	 */
	public function test_edit_screen_change_keeps_old_permalink() {
		$post_id = self::factory()->post->create();
		$this->set_post_permalink( $post_id, 'first/path/' );

		$this->log_in( 'administrator' );
		$_REQUEST['custom_permalink'] = 'second/path/';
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

		$this->assertSame( 'second/path/', get_post_meta( $post_id, 'custom_permalink', true ) );
		$this->assertSame( array( 'first/path/' ), $this->old_permalinks( 'post', $post_id ) );
	}

	/**
	 * Changing back to an old permalink drops it from the list.
	 */
	public function test_changing_back_drops_old_permalink() {
		$post_id = $this->moved_post();
		$this->set_post_permalink( $post_id, 'old/path/' );

		$this->assertSame( array( 'new/path/' ), $this->old_permalinks( 'post', $post_id ) );
		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * A repeated old permalink is kept once, as the newest.
	 */
	public function test_repeated_old_permalink_is_kept_once() {
		$post_id = $this->moved_post();
		$this->set_post_permalink( $post_id, 'old/path/' );
		$this->set_post_permalink( $post_id, 'third/path/' );

		$this->assertSame( array( 'old/path/', 'new/path/' ), $this->old_permalinks( 'post', $post_id ) );
	}

	/**
	 * Only the newest old permalinks are kept.
	 */
	public function test_old_permalinks_are_capped() {
		$post_id = self::factory()->post->create();
		for ( $i = 0; $i <= Custom_Permalinks_Redirects::LIMIT + 2; $i++ ) {
			$this->set_post_permalink( $post_id, 'path-' . $i . '/' );
		}

		$old = $this->old_permalinks( 'post', $post_id );
		$this->assertCount( Custom_Permalinks_Redirects::LIMIT, $old );
		$this->assertSame( 'path-' . ( Custom_Permalinks_Redirects::LIMIT + 1 ) . '/', $old[0] );
		$this->assertNotContains( 'path-0/', $old );
	}

	/**
	 * A post that now uses the old permalink wins over the redirect.
	 */
	public function test_live_permalink_wins() {
		$this->moved_post();
		$other_id = self::factory()->post->create();
		$this->set_post_permalink( $other_id, 'old/path/' );

		$this->go_to( home_url( '/old/path/' ) );
		$this->assertSame( $other_id, get_queried_object_id() );
		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * An unpublished post's old permalinks don't redirect.
	 */
	public function test_unpublished_post_does_not_redirect() {
		$post_id = $this->moved_post();
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			)
		);

		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * Turning the setting off stops recording and redirecting, but keeps what was saved.
	 */
	public function test_setting_off_stops_recording_and_redirecting() {
		$post_id = $this->moved_post();
		update_option( Custom_Permalinks_Settings::OPTION, array( 'redirect_old_permalinks' => false ) );
		$this->set_post_permalink( $post_id, 'third/path/' );

		$this->assertSame( array( 'old/path/' ), $this->old_permalinks( 'post', $post_id ) );
		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * The filter overrides the setting.
	 */
	public function test_filter_overrides_setting() {
		$this->moved_post();
		add_filter( 'custom_permalinks_redirect_old_permalinks', '__return_false' );

		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * The avoid redirect filter still stops the redirect.
	 */
	public function test_avoid_redirect_filter_is_respected() {
		$this->moved_post();
		add_filter( 'custom_permalinks_avoid_redirect', '__return_true' );

		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * A term's old custom permalink redirects to the new one.
	 */
	public function test_changed_term_permalink_redirects() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_term_permalink( $term, 'old-news/' );
		$this->set_term_permalink( $term, 'new-news/' );

		$this->assertSame( array( 'old-news/' ), $this->old_permalinks( 'term', $term->term_id ) );
		$this->assertSame( home_url( '/new-news/' ), $this->get_redirect( home_url( '/old-news/' ) ) );
	}

	/**
	 * A term whose permalink is only in the old option still keeps it when changed.
	 */
	public function test_changed_unmigrated_term_permalink_redirects() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_legacy_term_permalink( $term, 'old-news/' );
		$this->set_term_permalink( $term, 'new-news/' );

		$this->assertSame( array( 'old-news/' ), $this->old_permalinks( 'term', $term->term_id ) );
		$this->assertSame( home_url( '/new-news/' ), $this->get_redirect( home_url( '/old-news/' ) ) );
	}

	/**
	 * Removing an unmigrated term's permalink redirects it to the term's WordPress URL.
	 */
	public function test_removed_unmigrated_term_permalink_redirects() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_legacy_term_permalink( $term, 'old-news/' );
		Custom_Permalinks_Terms::delete( $term->term_id );

		$this->assertSame( array( 'old-news/' ), $this->old_permalinks( 'term', $term->term_id ) );
		$this->assertSame( home_url( '/category/news/' ), $this->get_redirect( home_url( '/old-news/' ) ) );
	}

	/**
	 * Deleting an unmigrated term keeps nothing.
	 */
	public function test_deleting_unmigrated_term_keeps_nothing() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_legacy_term_permalink( $term, 'old-news/' );
		wp_delete_term( $term->term_id, 'category' );

		$this->assertSame( 0, Custom_Permalinks_Redirects::count( 'term' ) );
	}

	/**
	 * Deleting a post keeps nothing and removes its old permalinks.
	 */
	public function test_deleting_post_removes_old_permalinks() {
		$post_id = $this->moved_post();
		wp_delete_post( $post_id, true );

		$this->assertSame( array(), $this->old_permalinks( 'post', $post_id ) );
	}

	/**
	 * Deleting a term keeps nothing and removes its old permalinks.
	 */
	public function test_deleting_term_removes_old_permalinks() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_term_permalink( $term, 'old-news/' );
		$this->set_term_permalink( $term, 'new-news/' );
		wp_delete_term( $term->term_id, 'category' );

		$this->assertSame( array(), $this->old_permalinks( 'term', $term->term_id ) );
	}

	/**
	 * Only a user who can edit the post can delete its redirect.
	 */
	public function test_delete_checks_capability() {
		$post_id = $this->moved_post();
		$rows    = Custom_Permalinks_Redirects::object_rows( 'post', $post_id );
		$meta_id = (int) $rows[0]->meta_id;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( Custom_Permalinks_Redirects::delete( 'post', $meta_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( Custom_Permalinks_Redirects::delete( 'post', $meta_id ) );
		$this->assertSame( array(), $this->old_permalinks( 'post', $post_id ) );
		$this->assertNull( $this->get_redirect( home_url( '/old/path/' ) ) );
	}

	/**
	 * Delete only removes old permalink rows.
	 */
	public function test_delete_ignores_other_meta() {
		$post_id = self::factory()->post->create();
		$meta_id = add_post_meta( $post_id, 'custom_permalink', 'live/path/' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( Custom_Permalinks_Redirects::delete( 'post', (int) $meta_id ) );
		$this->assertFalse( Custom_Permalinks_Redirects::delete( 'user', (int) $meta_id ) );
		$this->assertSame( 'live/path/', get_post_meta( $post_id, 'custom_permalink', true ) );
	}

	/**
	 * The URL tester reports an old permalink and where it redirects.
	 */
	public function test_url_tester_reports_old_permalink() {
		$this->moved_post();

		$result = Custom_Permalinks_Frontend::test_url( home_url( '/old/path/?utm_source=test' ) );

		$this->assertSame( 'old_permalink', $result['reason'] );
		$this->assertSame( home_url( '/new/path/?utm_source=test' ), $result['redirect'] );
	}

	/**
	 * The list helpers count, search and page through old permalinks.
	 */
	public function test_list_helpers() {
		$this->moved_post();
		$term = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_term_permalink( $term, 'old-news/' );
		$this->set_term_permalink( $term, 'new-news/' );

		$this->assertSame( 1, Custom_Permalinks_Redirects::count( 'post' ) );
		$this->assertSame( 1, Custom_Permalinks_Redirects::count( 'term' ) );
		$this->assertSame( 0, Custom_Permalinks_Redirects::count( 'post', 'news' ) );

		$list = Custom_Permalinks_Redirects::get_list( 'term', 'news', 'ASC', 10, 0 );
		$this->assertCount( 1, $list );
		$this->assertSame( $term->term_id, $list[0]['id'] );
		$this->assertSame( 'old-news/', $list[0]['permalink'] );
	}
}
