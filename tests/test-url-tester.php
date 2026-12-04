<?php
/**
 * Tests for the URL tester.
 *
 * @package CustomPermalinks
 */

/**
 * URL tester tests.
 */
class Test_URL_Tester extends Custom_Permalinks_TestCase {

	/**
	 * Post with a custom permalink.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Create a post at `custom/post-path/`.
	 */
	public function set_up() {
		parent::set_up();

		$this->post_id = self::factory()->post->create( array( 'post_name' => 'original-post' ) );
		$this->set_post_permalink( $this->post_id, 'custom/post-path/' );
	}

	/**
	 * The exact custom permalink matches its post without a redirect.
	 */
	public function test_exact_match() {
		$result = Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path/' ) );

		$this->assertSame( 'post', $result['match']['object']['type'] );
		$this->assertSame( $this->post_id, $result['match']['object']['id'] );
		$this->assertTrue( $result['match']['exact'] );
		$this->assertSame( '', $result['redirect'] );
	}

	/**
	 * A URL that continues after the permalink matches as a prefix.
	 */
	public function test_prefix_match() {
		$result = Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path/extra/' ) );

		$this->assertSame( $this->post_id, $result['match']['object']['id'] );
		$this->assertFalse( $result['match']['exact'] );
	}

	/**
	 * The other slash form redirects to the stored one, keeping the query string.
	 */
	public function test_slash_redirect() {
		$result = Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path?utm_source=x' ) );

		$this->assertSame( 'trailing_slash', $result['reason'] );
		$this->assertSame( home_url( '/custom/post-path/?utm_source=x' ), $result['redirect'] );
	}

	/**
	 * The trailing slash rule decides the redirect target.
	 */
	public function test_slash_redirect_follows_rule() {
		update_option( Custom_Permalinks_Settings::OPTION, array( 'trailing_slash' => 'remove' ) );

		$this->assertSame( home_url( '/custom/post-path' ), Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path/' ) )['redirect'] );
		$this->assertSame( '', Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path' ) )['redirect'] );
	}

	/**
	 * The original WordPress URL redirects to the custom permalink.
	 */
	public function test_original_url_redirect() {
		$result = Custom_Permalinks_Frontend::test_url( home_url( '/original-post/' ) );

		$this->assertNull( $result['match'] );
		$this->assertSame( $this->post_id, $result['native_id'] );
		$this->assertSame( 'original', $result['reason'] );
		$this->assertSame( home_url( '/custom/post-path/' ), $result['redirect'] );
	}

	/**
	 * A URL without a custom permalink is left to WordPress.
	 */
	public function test_no_match() {
		$plain_id = self::factory()->post->create( array( 'post_name' => 'plain-post' ) );
		$result   = Custom_Permalinks_Frontend::test_url( home_url( '/plain-post/' ) );

		$this->assertNull( $result['match'] );
		$this->assertSame( $plain_id, $result['native_id'] );
		$this->assertSame( '', $result['redirect'] );
	}

	/**
	 * URLs on other sites are refused.
	 */
	public function test_other_site() {
		$this->assertSame( 'other_site', Custom_Permalinks_Frontend::test_url( 'https://other.example/custom/post-path/' )['error'] );
	}

	/**
	 * Other posts with the same permalink are reported.
	 */
	public function test_duplicates() {
		$other_id = self::factory()->post->create();
		$this->set_post_permalink( $other_id, 'custom/post-path' );

		$result = Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path/' ) );
		$ids    = array( $result['match']['object']['id'] );
		$ids    = array_merge( $ids, $result['duplicates'] );
		sort( $ids );

		$expected = array( $this->post_id, $other_id );
		sort( $expected );
		$this->assertSame( $expected, $ids );
	}

	/**
	 * The redirect filters are reported.
	 */
	public function test_filters_are_reported() {
		add_filter( 'custom_permalinks_avoid_redirect', '__return_true' );
		$result = Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path' ) );
		$this->assertTrue( $result['avoided'] );
		$this->assertSame( '', $result['redirect'] );

		add_filter(
			'custom_permalinks_request_ignore',
			function () {
				return '__true';
			}
		);
		$this->assertTrue( Custom_Permalinks_Frontend::test_url( home_url( '/custom/post-path/' ) )['ignored'] );
	}

	/**
	 * Testing a URL doesn't change the current request.
	 */
	public function test_no_side_effects() {
		$_SERVER['REQUEST_URI'] = '/somewhere-else/';

		Custom_Permalinks_Frontend::test_url( home_url( '/original-post/' ) );

		$this->assertSame( '/somewhere-else/', $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Test reads back the value it set.
	}

	/**
	 * The result table names the matched post and the redirect.
	 */
	public function test_result_rows() {
		$url  = home_url( '/custom/post-path' );
		$rows = Custom_Permalinks_Tools_Page::url_test_rows( $url, Custom_Permalinks_Frontend::test_url( $url ) );
		$text = wp_list_pluck( $rows, 'value', 'label' );

		$this->assertStringContainsString( '#' . $this->post_id, $text['Matched'] );
		$this->assertStringContainsString( '301 to ' . home_url( '/custom/post-path/' ), $text['Redirect'] );
	}
}
