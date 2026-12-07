<?php
/**
 * Yoast SEO fields for posts and pages (only when Yoast SEO is active).
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast SEO abilities.
 */
final class Seo_Abilities extends Base {

	/**
	 * Friendly field => Yoast post meta key.
	 */
	const FIELDS = array(
		'title'                 => '_yoast_wpseo_title',
		'description'           => '_yoast_wpseo_metadesc',
		'focus_keyphrase'       => '_yoast_wpseo_focuskw',
		'canonical'             => '_yoast_wpseo_canonical',
		'noindex'               => '_yoast_wpseo_meta-robots-noindex',
		'nofollow'              => '_yoast_wpseo_meta-robots-nofollow',
		'breadcrumb_title'      => '_yoast_wpseo_bctitle',
		'og_title'              => '_yoast_wpseo_opengraph-title',
		'og_description'        => '_yoast_wpseo_opengraph-description',
		'og_image'              => '_yoast_wpseo_opengraph-image',
		'twitter_title'         => '_yoast_wpseo_twitter-title',
		'twitter_description'   => '_yoast_wpseo_twitter-description',
		'primary_category'      => '_yoast_wpseo_primary_category',
	);

	/**
	 * Only when Yoast SEO is active.
	 *
	 * @return bool
	 */
	public static function available() {
		return defined( 'WPSEO_VERSION' );
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		$fields = array(
			'title'               => self::str( 'SEO title. Yoast variables like %%title%% %%sep%% %%sitename%% work.' ),
			'description'         => self::str( 'Meta description (about 120-156 characters).' ),
			'focus_keyphrase'     => self::str( 'Focus keyphrase.' ),
			'canonical'           => self::str( 'Canonical URL, or "" for default.' ),
			'noindex'             => self::str( '"default", "noindex" or "index".', array( 'enum' => array( 'default', 'noindex', 'index' ) ) ),
			'nofollow'            => self::bool( 'true to add nofollow.' ),
			'breadcrumb_title'    => self::str( 'Breadcrumb title.' ),
			'og_title'            => self::str( 'Facebook / Open Graph title.' ),
			'og_description'      => self::str( 'Facebook / Open Graph description.' ),
			'og_image'            => self::str( 'Open Graph image URL.' ),
			'twitter_title'       => self::str( 'X (Twitter) title.' ),
			'twitter_description' => self::str( 'X (Twitter) description.' ),
			'primary_category'    => self::int( 'Primary category term ID.' ),
		);
		return array(
			'yoast-get-meta'    => array(
				'label'       => 'Get Yoast SEO fields',
				'description' => 'Read the Yoast SEO fields of a post or page, plus the final title and description Yoast outputs.',
				'readonly'    => true,
				'required'    => array( 'post_id' ),
				'input'       => array( 'post_id' => self::int( 'Post or page ID.' ) ),
				'permission'  => static function ( $input ) {
					return self::can( 'edit_post', (int) self::arg( $input, 'post_id', 0 ) );
				},
				'execute'     => array( __CLASS__, 'get_meta' ),
			),
			'yoast-update-meta' => array(
				'label'       => 'Update Yoast SEO fields',
				'description' => 'Change Yoast SEO fields of a post or page. Only the fields you send change; send "" to clear a field. Use dry_run=true to preview.',
				'required'    => array( 'post_id' ),
				'destructive' => true,
				'idempotent'  => true,
				'input'       => array_merge( array( 'post_id' => self::int( 'Post or page ID.' ) ), $fields ),
				'permission'  => static function ( $input ) {
					return self::can( 'edit_post', (int) self::arg( $input, 'post_id', 0 ) );
				},
				'execute'     => array( __CLASS__, 'update_meta' ),
			),
		);
	}

	/**
	 * Stored fields in friendly form.
	 *
	 * @param int $id Post ID.
	 * @return array
	 */
	private static function stored( $id ) {
		$out = array();
		foreach ( self::FIELDS as $field => $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( 'noindex' === $field ) {
				$value = '1' === (string) $value ? 'noindex' : ( '2' === (string) $value ? 'index' : 'default' );
			} elseif ( 'nofollow' === $field ) {
				$value = '1' === (string) $value;
			} elseif ( 'primary_category' === $field ) {
				$value = (int) $value;
			}
			$out[ $field ] = $value;
		}
		return $out;
	}

	/**
	 * Read fields.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_meta( array $input ) {
		$id = (int) $input['post_id'];
		if ( ! get_post( $id ) ) {
			return new \WP_Error( 'sitewire_not_found', 'No post with that ID.' );
		}
		$out = array(
			'post_id' => $id,
			'fields'  => self::stored( $id ),
		);
		if ( function_exists( 'YoastSEO' ) ) {
			try {
				$meta = YoastSEO()->meta->for_post( $id );
				if ( $meta ) {
					$out['output'] = array(
						'title'       => $meta->title,
						'description' => $meta->description,
						'canonical'   => $meta->canonical,
						'robots'      => $meta->robots,
					);
				}
			} catch ( \Throwable $e ) {
				$out['output_error'] = $e->getMessage();
			}
		}
		return $out;
	}

	/**
	 * Update fields.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_meta( array $input ) {
		$id = (int) $input['post_id'];
		if ( ! get_post( $id ) ) {
			return new \WP_Error( 'sitewire_not_found', 'No post with that ID.' );
		}
		$changes = array();
		foreach ( self::FIELDS as $field => $key ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = $input[ $field ];
			if ( 'noindex' === $field ) {
				$value = 'noindex' === $value ? '1' : ( 'index' === $value ? '2' : '' );
			} elseif ( 'nofollow' === $field ) {
				$value = $value ? '1' : '';
			} elseif ( 'canonical' === $field || 'og_image' === $field ) {
				$value = '' === $value ? '' : esc_url_raw( (string) $value );
			} elseif ( 'primary_category' === $field ) {
				$value = (int) $value ? (string) (int) $value : '';
			} else {
				$value = sanitize_text_field( (string) $value );
			}
			$changes[ $key ] = $value;
		}
		if ( empty( $changes ) ) {
			return new \WP_Error( 'sitewire_nothing', 'Send at least one field to change.' );
		}
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run(
				'update ' . count( $changes ) . ' Yoast field(s) on #' . $id,
				array(
					'before' => self::stored( $id ),
					'set'    => array_keys( array_intersect( self::FIELDS, array_keys( $changes ) ) ),
				)
			);
		}
		foreach ( $changes as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $id, $key );
			} else {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
		self::refresh_indexable( $id );
		return array(
			'message' => 'Yoast SEO fields updated.',
			'fields'  => self::stored( $id ),
		);
	}

	/**
	 * Ask Yoast to rebuild its cached data for the post (best effort).
	 *
	 * @param int $id Post ID.
	 */
	private static function refresh_indexable( $id ) {
		clean_post_cache( $id );
		if ( ! function_exists( 'YoastSEO' ) ) {
			return;
		}
		try {
			$repo    = YoastSEO()->classes->get( 'Yoast\WP\SEO\Repositories\Indexable_Repository' );
			$builder = YoastSEO()->classes->get( 'Yoast\WP\SEO\Builders\Indexable_Builder' );
			if ( $repo && $builder && method_exists( $builder, 'build_for_id_and_type' ) ) {
				$indexable = $repo->find_by_id_and_type( $id, 'post', false );
				$builder->build_for_id_and_type( $id, 'post', $indexable );
			}
		} catch ( \Throwable $e ) {
			// Yoast rebuilds on the next save; nothing else to do.
			unset( $e );
		}
	}
}
