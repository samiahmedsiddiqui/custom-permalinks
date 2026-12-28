<?php
/**
 * General settings and the trailing slash rule.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the General settings. Each one is the default for its filter, so code still wins.
 *
 * @since 3.4.0
 */
final class Custom_Permalinks_Settings {
	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION = 'custom_permalinks_settings';

	/**
	 * Keep the trailing slash as entered.
	 *
	 * @var string
	 */
	const SLASH_KEEP = '';

	/**
	 * Always add a trailing slash.
	 *
	 * @var string
	 */
	const SLASH_ADD = 'add';

	/**
	 * Always remove the trailing slash.
	 *
	 * @var string
	 */
	const SLASH_REMOVE = 'remove';

	/**
	 * Default values, matching the plugin's behavior before these settings existed.
	 *
	 * @return array Default settings.
	 */
	public static function defaults() {
		return array(
			'allow_accents'           => false,
			'allow_caps'              => false,
			'keep_hyphens'            => false,
			'trailing_slash'          => self::SLASH_KEEP,
			'keep_page_number'        => false,
			'prefix_match'            => true,
			'redirect_old_permalinks' => true,
		);
	}

	/**
	 * Get all settings, filled in with defaults.
	 *
	 * @return array Settings.
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Setting name.
	 *
	 * @return mixed Setting value, or null for an unknown name.
	 */
	public static function get( $key ) {
		$settings = self::all();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Clean submitted settings.
	 *
	 * @param array $input Submitted values.
	 *
	 * @return array Settings to save.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$slash = isset( $input['trailing_slash'] ) ? sanitize_key( $input['trailing_slash'] ) : self::SLASH_KEEP;

		return array(
			'allow_accents'           => ! empty( $input['allow_accents'] ),
			'allow_caps'              => ! empty( $input['allow_caps'] ),
			'keep_hyphens'            => ! empty( $input['keep_hyphens'] ),
			'trailing_slash'          => in_array( $slash, array( self::SLASH_ADD, self::SLASH_REMOVE ), true ) ? $slash : self::SLASH_KEEP,
			'keep_page_number'        => ! empty( $input['keep_page_number'] ),
			'prefix_match'            => ! empty( $input['prefix_match'] ),
			'redirect_old_permalinks' => ! empty( $input['redirect_old_permalinks'] ),
		);
	}

	/**
	 * Apply the trailing slash rule to a permalink path.
	 *
	 * @param string $path Permalink path, without the home URL or query string.
	 *
	 * @return string Path with the trailing slash added or removed.
	 */
	public static function apply_trailing_slash( $path ) {
		$rule = self::get( 'trailing_slash' );
		if ( self::SLASH_KEEP === $rule || ! is_string( $path ) || '' === trim( $path, '/' ) ) {
			return $path;
		}

		// Leave file-like paths alone, e.g. `feed.xml` or `page.html`.
		$segments = explode( '/', untrailingslashit( $path ) );
		if ( false !== strpos( end( $segments ), '.' ) ) {
			return $path;
		}

		return self::SLASH_ADD === $rule ? trailingslashit( $path ) : untrailingslashit( $path );
	}
}
