<?php
/**
 * Posts, pages and other post types.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Content CRUD abilities.
 */
final class Content_Abilities extends Base {

	/**
	 * Fields shared by create and update.
	 *
	 * @return array
	 */
	private static function post_fields() {
		return array(
			'title'          => self::str( 'Title.' ),
			'content'        => self::str( 'Content. Block markup (<!-- wp:paragraph -->...) or plain HTML.' ),
			'excerpt'        => self::str( 'Excerpt.' ),
			'status'         => self::str( 'draft, publish, pending, private or future. New posts default to draft.', array( 'enum' => array( 'draft', 'publish', 'pending', 'private', 'future' ) ) ),
			'slug'           => self::str( 'URL slug.' ),
			'date'           => self::str( 'Publish date, "YYYY-MM-DD HH:MM:SS" in site time.' ),
			'parent'         => self::int( 'Parent post ID (pages).' ),
			'menu_order'     => self::int( 'Order (pages).' ),
			'author'         => self::int( 'Author user ID.' ),
			'featured_media' => self::int( 'Attachment ID for the featured image (0 removes it).' ),
			'template'       => self::str( 'Page template file name, or "" for default.' ),
			'categories'     => array(
				'type'        => 'array',
				'items'       => array( 'type' => array( 'integer', 'string' ) ),
				'description' => 'Category IDs or names (names are created if missing). Replaces existing categories.',
			),
			'tags'           => array(
				'type'        => 'array',
				'items'       => array( 'type' => array( 'integer', 'string' ) ),
				'description' => 'Tag names or IDs. Replaces existing tags.',
			),
			'meta'           => array(
				'type'        => 'object',
				'description' => 'Custom fields to set, as key => value. Keys starting with "_" are refused (use the Yoast abilities for SEO fields).',
			),
		);
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'list-posts'  => array(
				'label'       => 'List posts or pages',
				'description' => 'Find posts, pages or any other post type. Returns IDs, titles, status and links (no content). Use get-post to read one.',
				'readonly'    => true,
				'input'       => array(
					'post_type' => self::str( 'Post type, e.g. post, page, product. Default post.' ),
					'status'    => self::str( 'Status filter, e.g. publish, draft, any. Default any.' ),
					'search'    => self::str( 'Search words.' ),
					'per_page'  => self::int( 'Results per page, 1-100. Default 20.', array( 'minimum' => 1, 'maximum' => 100 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					'page'      => self::int( 'Page number. Default 1.', array( 'minimum' => 1 ) ),
					'orderby'   => self::str( 'date, modified, title, menu_order or ID. Default date.', array( 'enum' => array( 'date', 'modified', 'title', 'menu_order', 'ID' ) ) ),
					'order'     => self::str( 'ASC or DESC. Default DESC.', array( 'enum' => array( 'ASC', 'DESC' ) ) ),
				),
				'permission'  => static function ( $input ) {
					$type = get_post_type_object( (string) self::arg( $input, 'post_type', 'post' ) );
					return $type ? self::can( $type->cap->edit_posts ) : new \WP_Error( 'sitewire_bad_type', 'Unknown post type.' );
				},
				'execute'     => array( __CLASS__, 'list_posts' ),
			),
			'get-post'    => array(
				'label'       => 'Get a post or page',
				'description' => 'Read one post/page by ID, including its raw content, excerpt, categories, tags, featured image and custom fields.',
				'readonly'    => true,
				'required'    => array( 'id' ),
				'input'       => array(
					'id' => self::int( 'Post ID.' ),
				),
				'permission'  => static function ( $input ) {
					return self::can( 'edit_post', (int) self::arg( $input, 'id', 0 ) );
				},
				'execute'     => array( __CLASS__, 'get_post' ),
			),
			'create-post' => array(
				'label'       => 'Create a post or page',
				'description' => 'Create a post, page or other post type. Saved as a draft unless you set status.',
				'required'    => array( 'title' ),
				'input'       => array_merge( array( 'post_type' => self::str( 'Post type. Default post.' ) ), self::post_fields() ),
				'permission'  => static function ( $input ) {
					$type = get_post_type_object( (string) self::arg( $input, 'post_type', 'post' ) );
					if ( ! $type ) {
						return new \WP_Error( 'sitewire_bad_type', 'Unknown post type.' );
					}
					$ok = self::can( $type->cap->create_posts );
					return true === $ok ? self::can_set_status_and_author( $type, $input ) : $ok;
				},
				'execute'     => array( __CLASS__, 'create_post' ),
			),
			'update-post' => array(
				'label'       => 'Update a post or page',
				'description' => 'Change fields of an existing post/page. Only the fields you send are changed.',
				'required'    => array( 'id' ),
				'idempotent'  => true,
				'input'       => array_merge( array( 'id' => self::int( 'Post ID.' ) ), self::post_fields() ),
				'permission'  => static function ( $input ) {
					$id = (int) self::arg( $input, 'id', 0 );
					$ok = self::can( 'edit_post', $id );
					if ( true !== $ok ) {
						return $ok;
					}
					$type = get_post_type_object( (string) get_post_type( $id ) );
					return $type ? self::can_set_status_and_author( $type, $input ) : new \WP_Error( 'sitewire_not_found', 'Post not found.' );
				},
				'execute'     => array( __CLASS__, 'update_post' ),
			),
			'delete-post' => array(
				'label'       => 'Delete a post or page',
				'description' => 'Move a post/page to the trash (default) or delete it permanently with force=true. Use dry_run=true to check first.',
				'required'    => array( 'id' ),
				'destructive' => true,
				'input'       => array(
					'id'    => self::int( 'Post ID.' ),
					'force' => self::bool( 'Skip the trash and delete permanently. Default false.' ),
				),
				'permission'  => static function ( $input ) {
					return self::can( 'delete_post', (int) self::arg( $input, 'id', 0 ) );
				},
				'execute'     => array( __CLASS__, 'delete_post' ),
			),
		);
	}

	/**
	 * Publishing (publish, private, future) needs the post type's publish
	 * capability, and giving a post to another author needs edit_others_posts,
	 * the same rules as the WordPress editor.
	 *
	 * @param \WP_Post_Type $type  Post type.
	 * @param array         $input Input.
	 * @return true|\WP_Error
	 */
	private static function can_set_status_and_author( $type, $input ) {
		if ( in_array( self::arg( $input, 'status' ), array( 'publish', 'private', 'future' ), true ) ) {
			$ok = self::can( $type->cap->publish_posts );
			if ( true !== $ok ) {
				return $ok;
			}
		}
		$author = (int) self::arg( $input, 'author', 0 );
		if ( $author && get_current_user_id() !== $author ) {
			if ( ! get_userdata( $author ) ) {
				return new \WP_Error( 'sitewire_bad_author', 'That author does not exist.' );
			}
			return self::can( $type->cap->edit_others_posts );
		}
		return true;
	}

	/**
	 * List posts.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_posts( array $input ) {
		$query = new \WP_Query(
			array(
				'post_type'           => (string) self::arg( $input, 'post_type', 'post' ),
				'post_status'         => (string) self::arg( $input, 'status', 'any' ),
				's'                   => (string) self::arg( $input, 'search', '' ),
				'posts_per_page'      => min( 100, max( 1, (int) self::arg( $input, 'per_page', 20 ) ) ),
				'paged'               => max( 1, (int) self::arg( $input, 'page', 1 ) ),
				'orderby'             => (string) self::arg( $input, 'orderby', 'date' ),
				'order'               => (string) self::arg( $input, 'order', 'DESC' ),
				'ignore_sticky_posts' => true,
				'no_found_rows'       => false,
			)
		);
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$items[] = self::post_summary( $post );
			}
		}
		return array(
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'items'       => $items,
		);
	}

	/**
	 * Read one post.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_post( array $input ) {
		$post = get_post( (int) $input['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'sitewire_not_found', 'No post with that ID.' );
		}
		$out                   = self::post_summary( $post );
		$out['content']        = $post->post_content;
		$out['excerpt']        = $post->post_excerpt;
		$out['template']       = (string) get_page_template_slug( $post );
		$out['featured_media'] = (int) get_post_thumbnail_id( $post );

		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $tax ) {
			$list = wp_get_post_terms( $post->ID, $tax, array( 'fields' => 'id=>name' ) );
			if ( ! is_wp_error( $list ) && $list ) {
				$terms[ $tax ] = $list;
			}
		}
		$out['terms'] = (object) $terms;

		$meta = array();
		foreach ( get_post_meta( $post->ID ) as $key => $values ) {
			if ( is_protected_meta( $key, 'post' ) ) {
				continue;
			}
			$meta[ $key ] = 1 === count( $values ) ? maybe_unserialize( $values[0] ) : array_map( 'maybe_unserialize', $values );
		}
		$out['meta'] = (object) $meta;
		return $out;
	}

	/**
	 * Map input to wp_insert_post fields.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	private static function post_args( array $input ) {
		$map  = array(
			'title'      => 'post_title',
			'content'    => 'post_content',
			'excerpt'    => 'post_excerpt',
			'status'     => 'post_status',
			'slug'       => 'post_name',
			'date'       => 'post_date',
			'parent'     => 'post_parent',
			'menu_order' => 'menu_order',
			'author'     => 'post_author',
			'template'   => 'page_template',
		);
		$args = array();
		foreach ( $map as $in => $out ) {
			if ( array_key_exists( $in, $input ) ) {
				$args[ $out ] = $input[ $in ];
			}
		}
		return $args;
	}

	/**
	 * Apply categories, tags, featured image and meta after saving.
	 *
	 * @param int   $id    Post ID.
	 * @param array $input Input.
	 * @return array Notes about what was skipped.
	 */
	private static function apply_extras( $id, array $input ) {
		$notes = array();
		if ( isset( $input['categories'] ) && is_array( $input['categories'] ) ) {
			$ids = array();
			foreach ( $input['categories'] as $cat ) {
				if ( is_numeric( $cat ) ) {
					$ids[] = (int) $cat;
					continue;
				}
				$term = term_exists( (string) $cat, 'category' );
				if ( ! $term && current_user_can( 'manage_categories' ) ) {
					$term = wp_insert_term( (string) $cat, 'category' );
				}
				if ( is_array( $term ) ) {
					$ids[] = (int) $term['term_id'];
				}
			}
			wp_set_post_categories( $id, $ids );
		}
		if ( isset( $input['tags'] ) && is_array( $input['tags'] ) ) {
			wp_set_post_tags( $id, $input['tags'] );
		}
		if ( array_key_exists( 'featured_media', $input ) ) {
			if ( (int) $input['featured_media'] > 0 ) {
				set_post_thumbnail( $id, (int) $input['featured_media'] );
			} else {
				delete_post_thumbnail( $id );
			}
		}
		if ( isset( $input['meta'] ) && is_array( $input['meta'] ) ) {
			foreach ( $input['meta'] as $key => $value ) {
				$key = (string) $key;
				if ( is_protected_meta( $key, 'post' ) || ! current_user_can( 'edit_post_meta', $id, $key ) ) {
					$notes[] = "Skipped protected custom field {$key}.";
					continue;
				}
				update_post_meta( $id, $key, $value );
			}
		}
		return $notes;
	}

	/**
	 * Create.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function create_post( array $input ) {
		$args              = self::post_args( $input );
		$args['post_type'] = (string) self::arg( $input, 'post_type', 'post' );
		if ( empty( $args['post_status'] ) ) {
			$args['post_status'] = 'draft';
		}
		$id = wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$notes = self::apply_extras( $id, $input );
		return array(
			'message' => 'Created ' . $args['post_type'] . ' #' . $id . '.',
			'post'    => self::post_summary( get_post( $id ) ),
			'notes'   => $notes,
		);
	}

	/**
	 * Update.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_post( array $input ) {
		$id   = (int) $input['id'];
		$post = get_post( $id );
		if ( ! $post ) {
			return new \WP_Error( 'sitewire_not_found', 'No post with that ID.' );
		}
		$args = self::post_args( $input );
		if ( $args ) {
			$args['ID'] = $id;
			$result     = wp_update_post( wp_slash( $args ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$notes = self::apply_extras( $id, $input );
		return array(
			'message' => 'Updated #' . $id . '.',
			'post'    => self::post_summary( get_post( $id ) ),
			'notes'   => $notes,
		);
	}

	/**
	 * Delete or trash.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_post( array $input ) {
		$post = get_post( (int) $input['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'sitewire_not_found', 'No post with that ID.' );
		}
		$force = ! empty( $input['force'] ) || ! EMPTY_TRASH_DAYS;
		$what  = ( $force ? 'permanently delete' : 'move to trash' ) . ' ' . $post->post_type . ' #' . $post->ID . ' "' . get_the_title( $post ) . '"';
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( $what, array( 'post' => self::post_summary( $post ) ) );
		}
		$done = $force ? wp_delete_post( $post->ID, true ) : wp_trash_post( $post->ID );
		if ( ! $done ) {
			return new \WP_Error( 'sitewire_delete_failed', 'WordPress could not delete this post.' );
		}
		return array( 'message' => 'Done: ' . $what . '.' );
	}
}
