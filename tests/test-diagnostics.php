<?php
/**
 * Tests for the system report and Site Health checks.
 *
 * @package CustomPermalinks
 */

/**
 * Diagnostics and Site Health tests.
 */
class Test_Diagnostics extends Custom_Permalinks_TestCase {

	/**
	 * The report has every section, with the plugin version first.
	 */
	public function test_sections() {
		$sections = Custom_Permalinks_Diagnostics::sections();

		$this->assertSame(
			array( 'custom-permalinks', 'custom-permalinks-customization', 'wordpress', 'server', 'plugins', 'theme' ),
			array_keys( $sections )
		);
		$this->assertSame( CUSTOM_PERMALINKS_VERSION, $sections['custom-permalinks']['fields']['version']['value'] );
	}

	/**
	 * Filters added by other code are listed; the plugin's own hooks aren't.
	 */
	public function test_customizations_list_other_code_only() {
		$this->assertArrayNotHasKey( 'custom_permalinks_generate_post_permalink', Custom_Permalinks_Diagnostics::customizations() );

		add_filter( 'custom_permalinks_allow_caps', '__return_true' );
		$found = Custom_Permalinks_Diagnostics::customizations();

		$this->assertSame( array( '__return_true (location unknown)' ), $found['custom_permalinks_allow_caps'] );
	}

	/**
	 * The text report is fenced for GitHub and can hide the site's address.
	 */
	public function test_text_report_hides_site_address() {
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$sections = Custom_Permalinks_Diagnostics::sections();

		$full = Custom_Permalinks_Diagnostics::to_text( $sections );
		$this->assertStringStartsWith( "```\n### Custom Permalinks system report", $full );
		$this->assertStringContainsString( $host, $full );

		$hidden = Custom_Permalinks_Diagnostics::to_text( $sections, true );
		$this->assertStringNotContainsString( $host, $hidden );
		$this->assertStringContainsString( 'example.com', $hidden );
	}

	/**
	 * Shared permalinks are counted once each; trashed posts don't count.
	 */
	public function test_duplicate_permalink_count() {
		$this->assertSame( 0, Custom_Permalinks_Diagnostics::duplicate_permalink_count() );

		$first  = self::factory()->post->create();
		$second = self::factory()->post->create();
		$third  = self::factory()->post->create();
		$this->set_post_permalink( $first, 'shared/path/' );
		$this->set_post_permalink( $second, 'shared/path' );
		$this->set_post_permalink( $third, 'own/path/' );

		$this->assertSame( 1, Custom_Permalinks_Diagnostics::duplicate_permalink_count() );

		wp_trash_post( $second );
		$this->assertSame( 0, Custom_Permalinks_Diagnostics::duplicate_permalink_count() );
	}

	/**
	 * The plugin sections are added to the Site Health Info tab.
	 */
	public function test_debug_information_adds_sections() {
		$info = Custom_Permalinks_Site_Health::debug_information( array() );

		$this->assertArrayHasKey( 'custom-permalinks', $info );
		$this->assertArrayHasKey( 'custom-permalinks-customization', $info );
		$this->assertNotEmpty( $info['custom-permalinks']['fields'] );
	}

	/**
	 * Plain permalinks are reported as critical.
	 */
	public function test_structure_check() {
		$this->assertSame( 'good', Custom_Permalinks_Site_Health::test_structure()['status'] );

		$this->set_permalink_structure( '' );
		$this->assertSame( 'critical', Custom_Permalinks_Site_Health::test_structure()['status'] );
	}

	/**
	 * Shared permalinks are reported.
	 */
	public function test_duplicates_check() {
		$this->assertSame( 'good', Custom_Permalinks_Site_Health::test_duplicates()['status'] );

		$this->set_post_permalink( self::factory()->post->create(), 'shared/path/' );
		$this->set_post_permalink( self::factory()->post->create(), 'shared/path/' );

		$this->assertSame( 'recommended', Custom_Permalinks_Site_Health::test_duplicates()['status'] );
	}

	/**
	 * A migration that isn't done and isn't scheduled is reported.
	 */
	public function test_migration_check() {
		$this->assertSame( 'good', Custom_Permalinks_Site_Health::test_migration()['status'] );

		update_option( Custom_Permalinks_Terms::MIGRATION_OPTION, array( 'status' => 'running' ) );
		wp_clear_scheduled_hook( Custom_Permalinks_Terms::CRON_HOOK );
		$this->assertSame( 'recommended', Custom_Permalinks_Site_Health::test_migration()['status'] );

		wp_schedule_single_event( time() + HOUR_IN_SECONDS, Custom_Permalinks_Terms::CRON_HOOK );
		$result = Custom_Permalinks_Site_Health::test_migration();

		// The WordPress test bootstrap turns WP-Cron off, so a scheduled run still can't happen.
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$this->assertSame( 'recommended', $result['status'] );
			$this->assertStringContainsString( 'DISABLE_WP_CRON', $result['description'] );
		} else {
			$this->assertSame( 'good', $result['status'] );
		}
	}
}
