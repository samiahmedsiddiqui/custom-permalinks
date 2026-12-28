<?php
/**
 * Actions that run after a custom permalink changes.
 *
 * @package CustomPermalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fires an action when a post's or term's custom permalink is added, changed or removed.
 *
 * @since 3.5.0
 */
final class Custom_Permalinks_Changes {
	/**
	 * Post permalinks about to be replaced or removed, keyed by meta ID.
	 *
	 * @var string[]
	 */
	private static $pending = array();

	/**
	 * Permalinks of terms being deleted, keyed by term ID.
	 *
	 * @var string[]
	 */
	private static $deleted_terms = array();

	/**
	 * Register hooks.
	 *
	 * Term permalinks fire from Custom_Permalinks_Terms, so the term meta migration doesn't count as a change.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'update_post_meta', array( __CLASS__, 'before_post_update' ), 10, 3 );
		add_action( 'delete_post_meta', array( __CLASS__, 'before_post_delete' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'after_post_add' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'after_post_update' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'after_post_delete' ), 10, 3 );
		add_action( 'pre_delete_term', array( __CLASS__, 'start_term_delete' ) );
		add_action( 'delete_term', array( __CLASS__, 'end_term_delete' ), 99 );
	}

	/**
	 * Remember a term's permalink, since its meta is gone before `delete_term` runs.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function start_term_delete( $term_id ) {
		self::$deleted_terms[ (int) $term_id ] = (string) Custom_Permalinks_Terms::get_permalink( $term_id );
	}

	/**
	 * Forget a deleted term's permalink.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return void
	 */
	public static function end_term_delete( $term_id ) {
		unset( self::$deleted_terms[ (int) $term_id ] );
	}

	/**
	 * Permalink a term had before it was deleted.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return string Empty unless the term is being deleted.
	 */
	public static function deleted_term_permalink( $term_id ) {
		return isset( self::$deleted_terms[ (int) $term_id ] ) ? self::$deleted_terms[ (int) $term_id ] : '';
	}

	/**
	 * Remember a post's permalink before it is replaced.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	public static function before_post_update( $meta_id, $object_id, $meta_key ) {
		if ( 'custom_permalink' === $meta_key ) {
			self::remember( (int) $meta_id );
		}
	}

	/**
	 * Remember a post's permalink before it is deleted.
	 *
	 * @param int[]  $meta_ids  Meta IDs.
	 * @param int    $object_id Post ID, or 0 when deleting for all posts.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	public static function before_post_delete( $meta_ids, $object_id, $meta_key ) {
		// A delete across all posts is a cleanup, not a permalink change.
		if ( 'custom_permalink' !== $meta_key || ! $object_id ) {
			return;
		}

		foreach ( (array) $meta_ids as $meta_id ) {
			self::remember( (int) $meta_id );
		}
	}

	/**
	 * Fire for a post's new permalink.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     Saved value.
	 *
	 * @return void
	 */
	public static function after_post_add( $meta_id, $object_id, $meta_key, $value ) {
		if ( 'custom_permalink' === $meta_key ) {
			self::post_changed( (int) $object_id, '', is_string( $value ) ? $value : '' );
		}
	}

	/**
	 * Fire for a post's replaced permalink.
	 *
	 * @param int    $meta_id   Meta ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $value     Saved value.
	 *
	 * @return void
	 */
	public static function after_post_update( $meta_id, $object_id, $meta_key, $value ) {
		if ( 'custom_permalink' === $meta_key ) {
			self::post_changed( (int) $object_id, self::take( (int) $meta_id ), is_string( $value ) ? $value : '' );
		}
	}

	/**
	 * Fire for a post's removed permalink.
	 *
	 * @param int[]  $meta_ids  Meta IDs.
	 * @param int    $object_id Post ID, or 0 when deleted for all posts.
	 * @param string $meta_key  Meta key.
	 *
	 * @return void
	 */
	public static function after_post_delete( $meta_ids, $object_id, $meta_key ) {
		if ( 'custom_permalink' !== $meta_key || ! $object_id ) {
			return;
		}

		foreach ( (array) $meta_ids as $meta_id ) {
			self::post_changed( (int) $object_id, self::take( (int) $meta_id ), '' );
		}
	}

	/**
	 * Fire the post action when the permalink differs.
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $old_permalink Previous permalink, or empty when added.
	 * @param string $new_permalink Current permalink, or empty when removed.
	 *
	 * @return void
	 */
	public static function post_changed( $post_id, $old_permalink, $new_permalink ) {
		if ( $old_permalink === $new_permalink ) {
			return;
		}

		/**
		 * Fires after a post's custom permalink is added, changed or removed.
		 *
		 * @since 3.5.0
		 *
		 * @param int    $post_id       Post ID.
		 * @param string $old_permalink Previous permalink, or empty when one was added.
		 * @param string $new_permalink Current permalink, or empty when it was removed.
		 */
		do_action( 'custom_permalinks_post_permalink_changed', $post_id, $old_permalink, $new_permalink );
	}

	/**
	 * Fire the term action when the permalink differs.
	 *
	 * @param int    $term_id       Term ID.
	 * @param string $old_permalink Previous permalink, or empty when added.
	 * @param string $new_permalink Current permalink, or empty when removed.
	 *
	 * @return void
	 */
	public static function term_changed( $term_id, $old_permalink, $new_permalink ) {
		if ( $old_permalink === $new_permalink ) {
			return;
		}

		/**
		 * Fires after a term's custom permalink is added, changed or removed.
		 *
		 * @since 3.5.0
		 *
		 * @param int    $term_id       Term ID.
		 * @param string $old_permalink Previous permalink, or empty when one was added.
		 * @param string $new_permalink Current permalink, or empty when it was removed.
		 */
		do_action( 'custom_permalinks_term_permalink_changed', $term_id, $old_permalink, $new_permalink );
	}

	/**
	 * Store a meta row's current value until the change is saved.
	 *
	 * @param int $meta_id Meta ID.
	 *
	 * @return void
	 */
	private static function remember( $meta_id ) {
		$row = get_metadata_by_mid( 'post', $meta_id );

		self::$pending[ $meta_id ] = ( $row && is_string( $row->meta_value ) ) ? $row->meta_value : '';
	}

	/**
	 * Return and forget a meta row's stored value.
	 *
	 * @param int $meta_id Meta ID.
	 *
	 * @return string
	 */
	private static function take( $meta_id ) {
		$value = isset( self::$pending[ $meta_id ] ) ? self::$pending[ $meta_id ] : '';
		unset( self::$pending[ $meta_id ] );

		return $value;
	}
}
