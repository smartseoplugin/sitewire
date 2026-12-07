<?php
/**
 * Shared helpers for ability groups.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for an ability group.
 */
abstract class Base {

	/**
	 * Ability definitions for this group, keyed by short name.
	 *
	 * @return array
	 */
	abstract public static function definitions();

	/**
	 * Can this group work on this site (for example, is Yoast active)?
	 *
	 * @return bool
	 */
	public static function available() {
		return true;
	}

	/**
	 * Capability check that explains what is missing.
	 *
	 * @param string $cap  Capability.
	 * @param mixed  ...$args Object ID etc.
	 * @return true|\WP_Error
	 */
	protected static function can( $cap, ...$args ) {
		if ( current_user_can( $cap, ...$args ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined
			return true;
		}
		return new \WP_Error( 'sitewire_forbidden', sprintf( 'Your WordPress user lacks the "%s" capability for this action.', $cap ), array( 'status' => 403 ) );
	}

	/**
	 * Read an input value.
	 *
	 * @param array  $input   Input.
	 * @param string $key     Key.
	 * @param mixed  $fallback Value when the key is missing.
	 * @return mixed
	 */
	protected static function arg( array $input, $key, $fallback = null ) {
		return array_key_exists( $key, $input ) ? $input[ $key ] : $fallback;
	}

	/**
	 * Is this a dry run?
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	protected static function is_dry_run( array $input ) {
		return ! empty( $input['dry_run'] );
	}

	/**
	 * Standard dry-run answer.
	 *
	 * @param string $would What would happen.
	 * @param array  $data  Extra details.
	 * @return array
	 */
	protected static function dry_run( $would, array $data = array() ) {
		return array_merge(
			array(
				'dry_run' => true,
				'message' => 'Dry run, nothing changed. Would: ' . $would,
			),
			$data
		);
	}

	/**
	 * Small, readable post summary.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	protected static function post_summary( \WP_Post $post ) {
		return array(
			'id'       => (int) $post->ID,
			'type'     => $post->post_type,
			'status'   => $post->post_status,
			'title'    => get_the_title( $post ),
			'slug'     => $post->post_name,
			'date'     => $post->post_date,
			'modified' => $post->post_modified,
			'author'   => (int) $post->post_author,
			'parent'   => (int) $post->post_parent,
			'link'     => get_permalink( $post ),
		);
	}

	/**
	 * JSON schema helpers.
	 *
	 * @param string $description Description.
	 * @param array  $extra       Extra keys.
	 * @return array
	 */
	protected static function str( $description, array $extra = array() ) {
		return array_merge(
			array(
				'type'        => 'string',
				'description' => $description,
			),
			$extra
		);
	}

	/**
	 * Integer schema.
	 *
	 * @param string $description Description.
	 * @param array  $extra       Extra keys.
	 * @return array
	 */
	protected static function int( $description, array $extra = array() ) {
		return array_merge(
			array(
				'type'        => 'integer',
				'description' => $description,
			),
			$extra
		);
	}

	/**
	 * Boolean schema.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	protected static function bool( $description ) {
		return array(
			'type'        => 'boolean',
			'description' => $description,
		);
	}

	/**
	 * Any JSON value.
	 *
	 * @param string $description Description.
	 * @return array
	 */
	protected static function any( $description ) {
		return array(
			'type'        => array( 'string', 'number', 'integer', 'boolean', 'array', 'object', 'null' ),
			'description' => $description,
		);
	}
}
