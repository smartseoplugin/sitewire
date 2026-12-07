<?php
/**
 * Classic navigation menus.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Menu abilities (classic menus; block themes use the Navigation block instead).
 */
final class Menu_Abilities extends Base {

	/**
	 * Permission: edit_theme_options.
	 *
	 * @return true|\WP_Error
	 */
	public static function permission() {
		return self::can( 'edit_theme_options' );
	}

	/**
	 * Menu item fields.
	 *
	 * @return array
	 */
	private static function item_fields() {
		return array(
			'title'     => self::str( 'Link text.' ),
			'type'      => self::str( 'custom (a URL), post_type (a page/post) or taxonomy (a category/tag).', array( 'enum' => array( 'custom', 'post_type', 'taxonomy' ) ) ),
			'url'       => self::str( 'URL, for type=custom.' ),
			'object'    => self::str( 'For post_type/taxonomy items: page, post, category...' ),
			'object_id' => self::int( 'For post_type/taxonomy items: the post or term ID.' ),
			'parent_id' => self::int( 'Parent menu item ID (0 for top level).' ),
			'position'  => self::int( 'Position (1 = first).' ),
			'target'    => self::str( '"_blank" to open in a new tab, or "".' ),
			'classes'   => self::str( 'CSS classes, space separated.' ),
		);
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		$perm = array( __CLASS__, 'permission' );
		return array(
			'list-menus'        => array(
				'label'       => 'List menus',
				'description' => 'List classic menus with their items and the theme menu locations. (Block themes store navigation in wp_navigation posts instead.)',
				'readonly'    => true,
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'list_menus' ),
			),
			'create-menu'       => array(
				'label'       => 'Create a menu',
				'description' => 'Create an empty classic menu, optionally assigned to a theme location.',
				'required'    => array( 'name' ),
				'input'       => array(
					'name'     => self::str( 'Menu name.' ),
					'location' => self::str( 'Theme location slug (see list-menus).' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'create_menu' ),
			),
			'add-menu-item'     => array(
				'label'       => 'Add a menu item',
				'description' => 'Add a link, page, post or category to a menu.',
				'required'    => array( 'menu_id', 'title' ),
				'input'       => array_merge( array( 'menu_id' => self::int( 'Menu ID.' ) ), self::item_fields() ),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'save_item' ),
			),
			'update-menu-item'  => array(
				'label'       => 'Update a menu item',
				'description' => 'Change a menu item. Only fields you send are changed.',
				'required'    => array( 'menu_id', 'item_id' ),
				'idempotent'  => true,
				'input'       => array_merge(
					array(
						'menu_id' => self::int( 'Menu ID.' ),
						'item_id' => self::int( 'Menu item ID.' ),
					),
					self::item_fields()
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'save_item' ),
			),
			'delete-menu-item'  => array(
				'label'       => 'Delete a menu item',
				'description' => 'Remove one item from a menu.',
				'required'    => array( 'item_id' ),
				'destructive' => true,
				'input'       => array( 'item_id' => self::int( 'Menu item ID.' ) ),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'delete_item' ),
			),
			'delete-menu'       => array(
				'label'       => 'Delete a menu',
				'description' => 'Delete a whole menu and its items.',
				'required'    => array( 'menu_id' ),
				'destructive' => true,
				'input'       => array( 'menu_id' => self::int( 'Menu ID.' ) ),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'delete_menu' ),
			),
			'set-menu-location' => array(
				'label'       => 'Assign a menu to a location',
				'description' => 'Show a menu in a theme location (or menu_id 0 to empty the location).',
				'required'    => array( 'menu_id', 'location' ),
				'idempotent'  => true,
				'input'       => array(
					'menu_id'  => self::int( 'Menu ID, or 0.' ),
					'location' => self::str( 'Theme location slug.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'set_location' ),
			),
		);
	}

	/**
	 * List menus.
	 *
	 * @return array
	 */
	public static function list_menus() {
		$locations = get_nav_menu_locations();
		$menus     = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = array();
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				$items[] = array(
					'item_id'   => (int) $item->ID,
					'title'     => $item->title,
					'url'       => $item->url,
					'type'      => $item->type,
					'object'    => $item->object,
					'object_id' => (int) $item->object_id,
					'parent_id' => (int) $item->menu_item_parent,
					'position'  => (int) $item->menu_order,
				);
			}
			$menus[] = array(
				'menu_id'   => (int) $menu->term_id,
				'name'      => $menu->name,
				'locations' => array_keys( array_map( 'intval', $locations ), (int) $menu->term_id, true ),
				'items'     => $items,
			);
		}
		return array(
			'menus'     => $menus,
			'locations' => get_registered_nav_menus(),
		);
	}

	/**
	 * Create a menu.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function create_menu( array $input ) {
		$id = wp_create_nav_menu( sanitize_text_field( $input['name'] ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $input['location'] ) ) {
			self::set_location(
				array(
					'menu_id'  => $id,
					'location' => $input['location'],
				)
			);
		}
		return array(
			'message' => 'Menu created.',
			'menu_id' => (int) $id,
		);
	}

	/**
	 * Add or update an item.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function save_item( array $input ) {
		$menu_id = (int) $input['menu_id'];
		if ( ! is_nav_menu( $menu_id ) ) {
			return new \WP_Error( 'sitewire_not_found', 'No menu with that ID.' );
		}
		$item_id = (int) self::arg( $input, 'item_id', 0 );
		$data    = array();
		if ( $item_id ) {
			$item = get_post( $item_id );
			if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
				return new \WP_Error( 'sitewire_not_found', 'No menu item with that ID.' );
			}
			$existing = wp_setup_nav_menu_item( $item );
			$data     = array(
				'menu-item-title'     => $existing->title,
				'menu-item-url'       => $existing->url,
				'menu-item-type'      => $existing->type,
				'menu-item-object'    => $existing->object,
				'menu-item-object-id' => $existing->object_id,
				'menu-item-parent-id' => $existing->menu_item_parent,
				'menu-item-position'  => $existing->menu_order,
				'menu-item-target'    => $existing->target,
				'menu-item-classes'   => implode( ' ', (array) $existing->classes ),
				'menu-item-status'    => 'publish',
			);
		}
		$map = array(
			'title'     => 'menu-item-title',
			'url'       => 'menu-item-url',
			'type'      => 'menu-item-type',
			'object'    => 'menu-item-object',
			'object_id' => 'menu-item-object-id',
			'parent_id' => 'menu-item-parent-id',
			'position'  => 'menu-item-position',
			'target'    => 'menu-item-target',
			'classes'   => 'menu-item-classes',
		);
		foreach ( $map as $in => $out ) {
			if ( array_key_exists( $in, $input ) ) {
				$data[ $out ] = $input[ $in ];
			}
		}
		$data['menu-item-status'] = 'publish';
		if ( empty( $data['menu-item-type'] ) ) {
			$data['menu-item-type'] = 'custom';
		}
		$saved = wp_update_nav_menu_item( $menu_id, $item_id, $data );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array(
			'message' => $item_id ? 'Menu item updated.' : 'Menu item added.',
			'item_id' => (int) $saved,
		);
	}

	/**
	 * Delete an item.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_item( array $input ) {
		$item = get_post( (int) $input['item_id'] );
		if ( ! $item || 'nav_menu_item' !== $item->post_type ) {
			return new \WP_Error( 'sitewire_not_found', 'No menu item with that ID.' );
		}
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( 'delete menu item #' . $item->ID . ' "' . $item->post_title . '"' );
		}
		wp_delete_post( $item->ID, true );
		return array( 'message' => 'Menu item deleted.' );
	}

	/**
	 * Delete a menu.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_menu( array $input ) {
		$menu = wp_get_nav_menu_object( (int) $input['menu_id'] );
		if ( ! $menu ) {
			return new \WP_Error( 'sitewire_not_found', 'No menu with that ID.' );
		}
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( 'delete menu "' . $menu->name . '" with ' . (int) $menu->count . ' items' );
		}
		$done = wp_delete_nav_menu( $menu->term_id );
		return is_wp_error( $done ) ? $done : array( 'message' => 'Menu deleted.' );
	}

	/**
	 * Assign a location.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function set_location( array $input ) {
		$location = (string) $input['location'];
		if ( ! array_key_exists( $location, get_registered_nav_menus() ) ) {
			return new \WP_Error( 'sitewire_bad_location', 'This theme has no menu location called "' . $location . '".' );
		}
		$locations              = get_nav_menu_locations();
		$locations[ $location ] = (int) $input['menu_id'];
		set_theme_mod( 'nav_menu_locations', $locations );
		return array( 'message' => 'Location "' . $location . '" updated.' );
	}
}
