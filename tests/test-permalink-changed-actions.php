<?php
/**
 * Tests for the actions that fire when a custom permalink changes.
 *
 * @package CustomPermalinks
 */

/**
 * Permalink changed action tests.
 */
class Test_Permalink_Changed_Actions extends Custom_Permalinks_TestCase {

	/**
	 * Calls to each action, as arrays of their arguments.
	 *
	 * @var array[]
	 */
	private $calls = array(
		'post' => array(),
		'term' => array(),
	);

	/**
	 * Record the actions' calls.
	 */
	public function set_up() {
		parent::set_up();

		foreach ( array( 'post', 'term' ) as $type ) {
			add_action(
				"custom_permalinks_{$type}_permalink_changed",
				function ( $object_id, $old_permalink, $new_permalink ) use ( $type ) {
					$this->calls[ $type ][] = array( $object_id, $old_permalink, $new_permalink );
				},
				10,
				3
			);
		}
	}

	/**
	 * Adding, changing and removing a post's permalink each fire once.
	 */
	public function test_post_add_change_and_remove() {
		$post_id = self::factory()->post->create();
		$this->set_post_permalink( $post_id, 'first/' );
		$this->set_post_permalink( $post_id, 'second/' );
		delete_post_meta( $post_id, 'custom_permalink' );

		$this->assertSame(
			array(
				array( $post_id, '', 'first/' ),
				array( $post_id, 'first/', 'second/' ),
				array( $post_id, 'second/', '' ),
			),
			$this->calls['post']
		);
	}

	/**
	 * Saving the same permalink again doesn't fire.
	 */
	public function test_post_unchanged_does_not_fire() {
		$post_id = self::factory()->post->create();
		$this->set_post_permalink( $post_id, 'same/' );
		$this->set_post_permalink( $post_id, 'same/' );

		$this->assertCount( 1, $this->calls['post'] );
	}

	/**
	 * Deleting a post fires once with an empty new permalink.
	 */
	public function test_post_delete_fires() {
		$post_id = self::factory()->post->create();
		$this->set_post_permalink( $post_id, 'gone/' );
		$this->calls['post'] = array();
		wp_delete_post( $post_id, true );

		$this->assertSame( array( array( $post_id, 'gone/', '' ) ), $this->calls['post'] );
	}

	/**
	 * Other post meta doesn't fire.
	 */
	public function test_other_post_meta_does_not_fire() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'custom_permalink_language', 'en' );

		$this->assertSame( array(), $this->calls['post'] );
	}

	/**
	 * Adding, changing and removing a term's permalink each fire once.
	 */
	public function test_term_add_change_and_remove() {
		$term = self::factory()->category->create_and_get();
		$this->set_term_permalink( $term, 'first/' );
		$this->set_term_permalink( $term, 'second/' );
		Custom_Permalinks_Terms::delete( $term->term_id );

		$this->assertSame(
			array(
				array( $term->term_id, '', 'first/' ),
				array( $term->term_id, 'first/', 'second/' ),
				array( $term->term_id, 'second/', '' ),
			),
			$this->calls['term']
		);
	}

	/**
	 * Saving the same term permalink again doesn't fire.
	 */
	public function test_term_unchanged_does_not_fire() {
		$term = self::factory()->category->create_and_get();
		$this->set_term_permalink( $term, 'same/' );
		$this->set_term_permalink( $term, 'same/' );

		$this->assertCount( 1, $this->calls['term'] );
	}

	/**
	 * Deleting a term fires once with its permalink.
	 */
	public function test_term_delete_fires() {
		$term = self::factory()->category->create_and_get();
		$this->set_term_permalink( $term, 'gone/' );
		$this->calls['term'] = array();
		wp_delete_term( $term->term_id, 'category' );

		$this->assertSame( array( array( $term->term_id, 'gone/', '' ) ), $this->calls['term'] );
	}

	/**
	 * A term whose permalink is only in the old option reports it as the old value.
	 */
	public function test_unmigrated_term_change_reports_option_value() {
		update_option( Custom_Permalinks_Terms::MIGRATION_OPTION, array( 'status' => '' ) );
		$term = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $term, 'legacy/' );
		$this->set_term_permalink( $term, 'current/' );

		$this->assertSame( array( array( $term->term_id, 'legacy/', 'current/' ) ), $this->calls['term'] );
	}

	/**
	 * Moving term permalinks to term meta isn't a change.
	 */
	public function test_migration_does_not_fire() {
		update_option( Custom_Permalinks_Terms::MIGRATION_OPTION, array( 'status' => '' ) );
		$term = self::factory()->category->create_and_get();
		$this->set_legacy_term_permalink( $term, 'legacy/' );
		Custom_Permalinks_Terms::migrate_batch( 100, true );

		$this->assertSame( 'legacy/', get_term_meta( $term->term_id, Custom_Permalinks_Terms::META_KEY, true ) );
		$this->assertSame( array(), $this->calls['term'] );
	}
}
