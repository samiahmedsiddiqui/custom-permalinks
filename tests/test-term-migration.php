<?php
/**
 * Tests for term permalinks in term meta and the move from the old option.
 *
 * @package CustomPermalinks
 */

/**
 * Term storage and migration tests.
 */
class Test_Term_Migration extends Custom_Permalinks_TestCase {

	/**
	 * Start every test before the migration has run.
	 */
	public function set_up() {
		parent::set_up();

		delete_option( Custom_Permalinks_Terms::MIGRATION_OPTION );
	}

	/**
	 * Mark the migration as finished, so the option is no longer read.
	 */
	private function finish_migration() {
		update_option( Custom_Permalinks_Terms::MIGRATION_OPTION, array( 'status' => 'done' ) );
	}

	/**
	 * Before the migration, permalinks in the old option still work.
	 */
	public function test_option_fallback_before_migration() {
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_legacy_term_permalink( $category, 'legacy-news/' );

		$this->assertSame( home_url( '/legacy-news/' ), get_term_link( $category ) );

		$this->go_to( home_url( '/legacy-news/' ) );

		$this->assertTrue( is_category() );
		$this->assertSame( $category->term_id, get_queried_object_id() );
	}

	/**
	 * After the migration, the old option is no longer read.
	 */
	public function test_option_ignored_after_migration() {
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$this->set_legacy_term_permalink( $category, 'legacy-news/' );
		$this->finish_migration();

		$this->assertFalse( Custom_Permalinks_Terms::get_permalink( $category->term_id ) );
		$this->assertSame( array(), Custom_Permalinks_Terms::find_by_request( 'legacy-news' ) );
	}

	/**
	 * The migration copies option entries into term meta and keeps the option.
	 */
	public function test_migration_moves_option_to_term_meta() {
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$tag      = self::factory()->tag->create_and_get( array( 'slug' => 'topic' ) );
		$this->set_legacy_term_permalink( $category, 'legacy-news/' );
		$this->set_legacy_term_permalink( $tag, 'legacy-topic/' );

		$this->assertTrue( Custom_Permalinks_Terms::migrate_batch() );
		$this->assertTrue( Custom_Permalinks_Terms::is_migrated() );

		$this->assertSame( 'legacy-news/', get_term_meta( $category->term_id, 'custom_permalink', true ) );
		$this->assertSame( 'legacy-topic/', get_term_meta( $tag->term_id, 'custom_permalink', true ) );
		$this->assertArrayHasKey( 'legacy-news/', Custom_Permalinks_Terms::get_table() );

		$this->go_to( home_url( '/legacy-topic/' ) );

		$this->assertTrue( is_tag() );
		$this->assertSame( $tag->term_id, get_queried_object_id() );
	}

	/**
	 * The migration runs in batches and resumes after the last term.
	 */
	public function test_migration_runs_in_batches() {
		$first  = self::factory()->category->create_and_get();
		$second = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $first, 'first/' );
		$this->set_legacy_term_permalink( $second, 'second/' );

		$this->assertFalse( Custom_Permalinks_Terms::migrate_batch( 1 ) );
		$this->assertSame( 'first/', get_term_meta( $first->term_id, 'custom_permalink', true ) );
		$this->assertSame( '', get_term_meta( $second->term_id, 'custom_permalink', true ) );

		$this->assertTrue( Custom_Permalinks_Terms::migrate_batch( 1 ) );
		$this->assertSame( 'second/', get_term_meta( $second->term_id, 'custom_permalink', true ) );
	}

	/**
	 * One cron run keeps migrating batches until it is done.
	 */
	public function test_cron_run_migrates_several_batches() {
		$terms = self::factory()->category->create_many( 3 );
		foreach ( $terms as $term_id ) {
			$this->set_legacy_term_permalink( get_term( $term_id ), 'term-' . $term_id . '/' );
		}

		$this->assertTrue( Custom_Permalinks_Terms::migrate_for( Custom_Permalinks_Terms::TIME_LIMIT, 1 ) );

		foreach ( $terms as $term_id ) {
			$this->assertSame( 'term-' . $term_id . '/', get_term_meta( $term_id, 'custom_permalink', true ) );
		}
	}

	/**
	 * With no time left, a run still does one batch.
	 */
	public function test_cron_run_does_one_batch_without_time() {
		$terms = self::factory()->category->create_many( 2 );
		foreach ( $terms as $term_id ) {
			$this->set_legacy_term_permalink( get_term( $term_id ), 'term-' . $term_id . '/' );
		}

		$this->assertFalse( Custom_Permalinks_Terms::migrate_for( 0, 1 ) );
		$this->assertSame( 'term-' . $terms[0] . '/', get_term_meta( $terms[0], 'custom_permalink', true ) );
		$this->assertSame( '', get_term_meta( $terms[1], 'custom_permalink', true ) );
	}

	/**
	 * Term meta which already exists is kept.
	 */
	public function test_migration_keeps_existing_term_meta() {
		$category = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $category, 'from-option/' );
		update_term_meta( $category->term_id, 'custom_permalink', 'from-meta/' );

		Custom_Permalinks_Terms::migrate_batch();

		$this->assertSame( 'from-meta/', get_term_meta( $category->term_id, 'custom_permalink', true ) );
	}

	/**
	 * A permalink already used by another term is skipped and reported.
	 */
	public function test_migration_reports_duplicates() {
		$owner = self::factory()->category->create_and_get();
		$other = self::factory()->category->create_and_get();
		update_term_meta( $owner->term_id, 'custom_permalink', 'shared/' );
		$this->set_legacy_term_permalink( $other, 'shared/' );

		Custom_Permalinks_Terms::migrate_batch();

		$state = Custom_Permalinks_Terms::get_migration();
		$this->assertSame( '', get_term_meta( $other->term_id, 'custom_permalink', true ) );
		$this->assertSame(
			array(
				array(
					'term_id'   => $other->term_id,
					'permalink' => 'shared/',
					'owner'     => $owner->term_id,
				),
			),
			$state['duplicates']
		);
	}

	/**
	 * Only the first option entry of a term is moved; the rest are reported.
	 */
	public function test_migration_reports_extra_entries() {
		$category = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $category, 'current/' );
		$this->set_legacy_term_permalink( $category, 'old/' );

		$this->assertSame( 'current/', Custom_Permalinks_Terms::get_permalink( $category->term_id ) );

		Custom_Permalinks_Terms::migrate_batch();

		$state = Custom_Permalinks_Terms::get_migration();
		$this->assertSame( 'current/', get_term_meta( $category->term_id, 'custom_permalink', true ) );
		$this->assertSame( 'old/', $state['extras'][0]['permalink'] );
	}

	/**
	 * Option entries of deleted terms are skipped.
	 */
	public function test_migration_skips_deleted_terms() {
		$table = array(
			'gone/' => array(
				'id'   => 999999,
				'kind' => 'category',
			),
		);
		update_option( 'custom_permalink_table', $table );

		$this->assertTrue( Custom_Permalinks_Terms::migrate_batch() );

		$state = Custom_Permalinks_Terms::get_migration();
		$this->assertSame( array(), $state['duplicates'] );
		$this->assertSame( array(), $state['extras'] );
	}

	/**
	 * Forcing the migration rebuilds term meta from the option.
	 */
	public function test_forced_migration_resyncs_term_meta() {
		$changed = self::factory()->category->create_and_get();
		$removed = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $changed, 'new/' );
		update_term_meta( $changed->term_id, 'custom_permalink', 'old/' );
		update_term_meta( $removed->term_id, 'custom_permalink', 'removed/' );

		Custom_Permalinks_Terms::reset_migration();
		$this->assertTrue( Custom_Permalinks_Terms::migrate_batch( 100, true ) );
		$this->assertSame( 1, Custom_Permalinks_Terms::remove_meta_missing_from_table() );

		$this->assertSame( 'new/', get_term_meta( $changed->term_id, 'custom_permalink', true ) );
		$this->assertSame( '', get_term_meta( $removed->term_id, 'custom_permalink', true ) );
	}

	/**
	 * Saving writes term meta and the option; deleting removes both.
	 */
	public function test_save_and_delete_write_both_stores() {
		$this->finish_migration();
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );

		Custom_Permalinks_Terms::save( $category->term_id, 'first/', 'category', 'news' );
		Custom_Permalinks_Terms::save( $category->term_id, 'second/', 'category', 'news' );

		$this->assertSame( 'second/', get_term_meta( $category->term_id, 'custom_permalink', true ) );
		$this->assertSame(
			array(
				'second/' => array(
					'id'   => $category->term_id,
					'kind' => 'category',
					'slug' => 'news',
				),
			),
			Custom_Permalinks_Terms::get_table()
		);

		Custom_Permalinks_Terms::delete( $category->term_id );

		$this->assertSame( '', get_term_meta( $category->term_id, 'custom_permalink', true ) );
		$this->assertSame( array(), Custom_Permalinks_Terms::get_table() );
	}

	/**
	 * Saving a permalink another term uses fails and keeps the old one.
	 */
	public function test_save_rejects_duplicate_permalink() {
		$this->finish_migration();
		$owner = self::factory()->category->create_and_get();
		$other = self::factory()->category->create_and_get();
		Custom_Permalinks_Terms::save( $owner->term_id, 'shared/', 'category', $owner->slug );
		Custom_Permalinks_Terms::save( $other->term_id, 'mine/', 'category', $other->slug );

		$result = Custom_Permalinks_Terms::save( $other->term_id, 'shared/', 'category', $other->slug );

		$this->assertWPError( $result );
		$this->assertSame( 'mine/', get_term_meta( $other->term_id, 'custom_permalink', true ) );
		$this->assertSame( 'shared/', get_term_meta( $owner->term_id, 'custom_permalink', true ) );
	}

	/**
	 * Overlapping term permalinks: exact match first, then the longest prefix.
	 *
	 * @dataProvider data_overlapping_save_order
	 *
	 * @param bool $child_first Save the longer permalink first.
	 */
	public function test_exact_term_permalink_wins( $child_first ) {
		$this->finish_migration();
		$parent = self::factory()->category->create_and_get( array( 'slug' => 'shop' ) );
		$child  = self::factory()->category->create_and_get( array( 'slug' => 'shoes' ) );

		// Two posts, one per page, so page 2 exists.
		update_option( 'posts_per_page', 1 );
		self::factory()->post->create_many( 2, array( 'post_category' => array( $child->term_id ) ) );

		$saves = array(
			array( $parent->term_id, 'shop/', 'shop' ),
			array( $child->term_id, 'shop/shoes/', 'shoes' ),
		);
		if ( $child_first ) {
			$saves = array_reverse( $saves );
		}

		foreach ( $saves as $save ) {
			Custom_Permalinks_Terms::save( $save[0], $save[1], 'category', $save[2] );
		}

		$this->go_to( home_url( '/shop/shoes/' ) );
		$this->assertSame( $child->term_id, get_queried_object_id() );

		$this->go_to( home_url( '/shop/shoes/page/2/' ) );
		$this->assertSame( $child->term_id, get_queried_object_id() );
		$this->assertSame( 2, (int) get_query_var( 'paged' ) );

		$this->go_to( home_url( '/shop/' ) );
		$this->assertSame( $parent->term_id, get_queried_object_id() );
	}

	/**
	 * Save orders for overlapping permalinks.
	 *
	 * @return array
	 */
	public function data_overlapping_save_order() {
		return array(
			'shorter saved first' => array( false ),
			'longer saved first'  => array( true ),
		);
	}

	/**
	 * Percent-encoded permalinks match the decoded request.
	 */
	public function test_encoded_term_permalink_matches_request() {
		$this->finish_migration();
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		Custom_Permalinks_Terms::save( $category->term_id, '%d8%ae%d8%a8%d8%b1/', 'category', 'news' );

		$this->go_to( home_url( '/%d8%ae%d8%a8%d8%b1/' ) );

		$this->assertTrue( is_category() );
		$this->assertSame( $category->term_id, get_queried_object_id() );
	}

	/**
	 * After the migration, the admin list reads term meta, not the option.
	 */
	public function test_admin_list_reads_term_meta_after_migration() {
		$category = self::factory()->category->create_and_get( array( 'slug' => 'news' ) );
		$tag      = self::factory()->tag->create_and_get( array( 'slug' => 'topic' ) );
		Custom_Permalinks_Terms::save( $category->term_id, 'custom-news/', 'category', 'news' );
		Custom_Permalinks_Terms::save( $tag->term_id, 'custom-topic/', 'tag', 'topic' );
		$this->finish_migration();

		// Only in the option, so it must not show up.
		$legacy = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $legacy, 'legacy-only/' );

		$this->assertSame( 2, Custom_Permalinks_Taxonomies::total_permalinks() );
		$this->assertSame(
			array(
				array(
					'ID'        => $tag->term_id,
					'permalink' => 'custom-topic/',
					'type'      => 'tag',
				),
				array(
					'ID'        => $category->term_id,
					'permalink' => 'custom-news/',
					'type'      => 'category',
				),
			),
			Custom_Permalinks_Taxonomies::get_permalinks()
		);

		$_REQUEST['s'] = '/custom-news';
		$this->assertSame( 1, Custom_Permalinks_Taxonomies::total_permalinks() );
		$this->assertSame( $category->term_id, Custom_Permalinks_Taxonomies::get_permalinks()[0]['ID'] );
		unset( $_REQUEST['s'] );
	}

	/**
	 * Before the migration, the admin list reads the option.
	 */
	public function test_admin_list_reads_option_before_migration() {
		$category = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $category, 'legacy-only/' );

		$this->assertSame( 1, Custom_Permalinks_Taxonomies::total_permalinks() );
		$this->assertSame( 'legacy-only/', Custom_Permalinks_Taxonomies::get_permalinks()[0]['permalink'] );
	}
}
