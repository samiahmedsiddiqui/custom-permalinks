<?php
/**
 * Tests for the General settings and the trailing slash rule.
 *
 * @package CustomPermalinks
 */

/**
 * General settings tests.
 */
class Test_Settings extends Custom_Permalinks_TestCase {

	/**
	 * Save a trailing slash rule.
	 *
	 * @param string $rule Rule.
	 */
	private function set_trailing_slash( $rule ) {
		update_option( Custom_Permalinks_Settings::OPTION, array( 'trailing_slash' => $rule ) );
	}

	/**
	 * Unsaved settings fall back to the old behavior.
	 */
	public function test_defaults_match_previous_behavior() {
		$this->assertSame( Custom_Permalinks_Settings::defaults(), Custom_Permalinks_Settings::all() );
		$this->assertTrue( Custom_Permalinks_Settings::get( 'prefix_match' ) );
		$this->assertTrue( Custom_Permalinks_Settings::get( 'redirect_old_permalinks' ) );
		$this->assertSame( Custom_Permalinks_Settings::SLASH_KEEP, Custom_Permalinks_Settings::get( 'trailing_slash' ) );
	}

	/**
	 * Submitted values are reduced to known settings and values.
	 */
	public function test_sanitize() {
		$settings = Custom_Permalinks_Settings::sanitize(
			array(
				'allow_caps'     => '1',
				'trailing_slash' => 'sideways',
				'unknown'        => 'x',
			)
		);

		$this->assertTrue( $settings['allow_caps'] );
		$this->assertFalse( $settings['allow_accents'] );
		$this->assertFalse( $settings['prefix_match'] );
		$this->assertFalse( $settings['redirect_old_permalinks'] );
		$this->assertSame( Custom_Permalinks_Settings::SLASH_KEEP, $settings['trailing_slash'] );
		$this->assertArrayNotHasKey( 'unknown', $settings );
	}

	/**
	 * Paths and the rule applied to them.
	 *
	 * @return array[]
	 */
	public function data_apply_trailing_slash() {
		return array(
			'keep, with slash'    => array( '', 'about/', 'about/' ),
			'keep, without slash' => array( '', 'about', 'about' ),
			'add'                 => array( 'add', 'about', 'about/' ),
			'add, already there'  => array( 'add', 'about/', 'about/' ),
			'remove'              => array( 'remove', 'shop/shoes/', 'shop/shoes' ),
			'add skips files'     => array( 'add', 'feeds/news.xml', 'feeds/news.xml' ),
			'remove skips files'  => array( 'remove', 'page.html', 'page.html' ),
			'empty path'          => array( 'add', '', '' ),
		);
	}

	/**
	 * The rule adds or removes the slash, except on file-like paths.
	 *
	 * @dataProvider data_apply_trailing_slash
	 *
	 * @param string $rule     Rule.
	 * @param string $path     Path.
	 * @param string $expected Expected path.
	 */
	public function test_apply_trailing_slash( $rule, $path, $expected ) {
		$this->set_trailing_slash( $rule );

		$this->assertSame( $expected, Custom_Permalinks_Settings::apply_trailing_slash( $path ) );
	}

	/**
	 * Links follow the rule without changing the saved permalink.
	 */
	public function test_links_follow_rule() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );

		$this->set_trailing_slash( 'remove' );
		$this->assertSame( home_url( '/custom/post-path' ), get_permalink( $post_id ) );
		$this->assertSame( 'custom/post-path/', get_post_meta( $post_id, 'custom_permalink', true ) );

		$this->set_trailing_slash( 'add' );
		$this->set_post_permalink( $post_id, 'custom/no-slash' );
		$this->assertSame( home_url( '/custom/no-slash/' ), get_permalink( $post_id ) );
	}

	/**
	 * Term links follow the rule.
	 */
	public function test_term_links_follow_rule() {
		$term = self::factory()->category->create_and_get( array( 'slug' => 'original-category' ) );
		$this->set_term_permalink( $term, 'custom/category/' );

		$this->set_trailing_slash( 'remove' );

		$this->assertSame( home_url( '/custom/category' ), get_term_link( $term ) );
	}

	/**
	 * The other form redirects to the one the rule asks for.
	 */
	public function test_request_redirects_to_rule_form() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );
		$this->set_trailing_slash( 'remove' );

		$this->assertSame(
			home_url( '/custom/post-path?utm_source=test' ),
			$this->get_redirect( home_url( '/custom/post-path/?utm_source=test' ) )
		);
	}

	/**
	 * The form the rule asks for loads without a redirect.
	 */
	public function test_rule_form_loads_without_redirect() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );
		$this->set_trailing_slash( 'remove' );

		$this->assertNull( $this->get_redirect( home_url( '/custom/post-path' ) ) );
		$this->assertSame( $post_id, get_queried_object_id() );
	}

	/**
	 * The original permalink redirects straight to the rule form, not via the stored one.
	 */
	public function test_original_permalink_redirects_to_rule_form() {
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $post_id, 'custom/post-path/' );
		$this->set_trailing_slash( 'remove' );

		$this->assertSame(
			home_url( '/custom/post-path' ),
			$this->get_redirect( home_url( '/original-post/' ) )
		);
	}

	/**
	 * Allowing capital letters keeps them when a permalink is saved.
	 */
	public function test_allow_caps_keeps_capitals_on_save() {
		update_option( Custom_Permalinks_Settings::OPTION, array( 'allow_caps' => true ) );
		$post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );

		$this->log_in( 'administrator' );
		$_REQUEST['custom_permalink'] = 'Mixed/Case/';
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

		$this->assertSame( 'Mixed/Case/', get_post_meta( $post_id, 'custom_permalink', true ) );
	}
}
