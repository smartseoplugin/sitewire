<?php
/**
 * Users. Passwords are never read or set through Sitewire.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * User abilities.
 */
final class User_Abilities extends Base {

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'list-users'  => array(
				'label'       => 'List users',
				'description' => 'List users with their roles. Filter by role or search (login, email, name).',
				'readonly'    => true,
				'input'       => array(
					'role'     => self::str( 'Role slug, e.g. editor.' ),
					'search'   => self::str( 'Search words.' ),
					'per_page' => self::int( '1-100. Default 20.', array( 'minimum' => 1, 'maximum' => 100 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					'page'     => self::int( 'Page number. Default 1.', array( 'minimum' => 1 ) ),
				),
				'permission'  => static function () {
					return self::can( 'list_users' );
				},
				'execute'     => array( __CLASS__, 'list_users' ),
			),
			'get-user'    => array(
				'label'       => 'Get a user',
				'description' => 'Read one user by id, login or email.',
				'readonly'    => true,
				'input'       => array(
					'id'    => self::int( 'User ID.' ),
					'login' => self::str( 'Username.' ),
					'email' => self::str( 'Email.' ),
				),
				'permission'  => static function () {
					return self::can( 'list_users' );
				},
				'execute'     => array( __CLASS__, 'get_user' ),
			),
			'create-user' => array(
				'label'       => 'Create a user',
				'description' => 'Create a user with a random password. Set send_notification=true to email them a link to set their own password.',
				'required'    => array( 'username', 'email' ),
				'input'       => array(
					'username'          => self::str( 'Username (cannot be changed later).' ),
					'email'             => self::str( 'Email address.' ),
					'role'              => self::str( 'Role slug. Default: the site\'s default role (usually subscriber).' ),
					'first_name'        => self::str( 'First name.' ),
					'last_name'         => self::str( 'Last name.' ),
					'display_name'      => self::str( 'Public name.' ),
					'send_notification' => self::bool( 'Email the new user. Default false.' ),
				),
				'permission'  => static function ( $input ) {
					$ok = self::can( 'create_users' );
					if ( true !== $ok ) {
						return $ok;
					}
					$role = (string) self::arg( $input, 'role', get_option( 'default_role', 'subscriber' ) );
					// Like wp-admin: any role other than the site's default role also needs promote_users.
					if ( get_option( 'default_role', 'subscriber' ) !== $role ) {
						$ok = self::can( 'promote_users' );
					}
					return true === $ok ? self::role_allowed( $role ) : $ok;
				},
				'execute'     => array( __CLASS__, 'create_user' ),
			),
			'update-user' => array(
				'label'       => 'Update a user',
				'description' => 'Change a user\'s email, names, website, bio or role. You cannot change your own role.',
				'required'    => array( 'id' ),
				'idempotent'  => true,
				'input'       => array(
					'id'           => self::int( 'User ID.' ),
					'email'        => self::str( 'Email.' ),
					'first_name'   => self::str( 'First name.' ),
					'last_name'    => self::str( 'Last name.' ),
					'display_name' => self::str( 'Public name.' ),
					'url'          => self::str( 'Website.' ),
					'description'  => self::str( 'Biography.' ),
					'role'         => self::str( 'New role slug.' ),
				),
				'permission'  => static function ( $input ) {
					$id = (int) self::arg( $input, 'id', 0 );
					$ok = self::can( 'edit_user', $id );
					if ( true === $ok && isset( $input['role'] ) ) {
						if ( get_current_user_id() === $id ) {
							return new \WP_Error( 'sitewire_own_role', 'You cannot change your own role through Sitewire.' );
						}
						$ok = self::can( 'promote_user', $id );
						$ok = true === $ok ? self::role_allowed( (string) $input['role'] ) : $ok;
					}
					return $ok;
				},
				'execute'     => array( __CLASS__, 'update_user' ),
			),
			'delete-user' => array(
				'label'       => 'Delete a user',
				'description' => 'Delete a user. Their content is given to reassign_to (a user ID) or deleted if you leave it out. You cannot delete yourself. Use dry_run=true first.',
				'required'    => array( 'id' ),
				'destructive' => true,
				'input'       => array(
					'id'          => self::int( 'User ID.' ),
					'reassign_to' => self::int( 'User ID that receives their posts.' ),
				),
				'permission'  => static function ( $input ) {
					$id = (int) self::arg( $input, 'id', 0 );
					if ( get_current_user_id() === $id ) {
						return new \WP_Error( 'sitewire_self', 'You cannot delete yourself through Sitewire.' );
					}
					return self::can( 'delete_user', $id );
				},
				'execute'     => array( __CLASS__, 'delete_user' ),
			),
		);
	}

	/**
	 * Is the current user allowed to hand out this role?
	 *
	 * @param string $role Role slug.
	 * @return true|\WP_Error
	 */
	private static function role_allowed( $role ) {
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		if ( ! array_key_exists( $role, get_editable_roles() ) ) {
			return new \WP_Error( 'sitewire_bad_role', 'You cannot give the role "' . $role . '".' );
		}
		return true;
	}

	/**
	 * Safe user summary.
	 *
	 * @param \WP_User $user User.
	 * @return array
	 */
	private static function summary( \WP_User $user ) {
		return array(
			'id'           => (int) $user->ID,
			'login'        => $user->user_login,
			'email'        => $user->user_email,
			'display_name' => $user->display_name,
			'first_name'   => $user->first_name,
			'last_name'    => $user->last_name,
			'roles'        => array_values( (array) $user->roles ),
			'registered'   => $user->user_registered,
			'url'          => $user->user_url,
			'posts'        => (int) count_user_posts( $user->ID ),
		);
	}

	/**
	 * List users.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_users( array $input ) {
		$args = array(
			'number' => min( 100, max( 1, (int) self::arg( $input, 'per_page', 20 ) ) ),
			'paged'  => max( 1, (int) self::arg( $input, 'page', 1 ) ),
		);
		if ( ! empty( $input['role'] ) ) {
			$args['role'] = (string) $input['role'];
		}
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = '*' . $input['search'] . '*';
		}
		$query = new \WP_User_Query( $args );
		return array(
			'total' => (int) $query->get_total(),
			'items' => array_map( array( __CLASS__, 'summary' ), $query->get_results() ),
		);
	}

	/**
	 * Find one user.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_user( array $input ) {
		$user = false;
		if ( ! empty( $input['id'] ) ) {
			$user = get_user_by( 'id', (int) $input['id'] );
		} elseif ( ! empty( $input['login'] ) ) {
			$user = get_user_by( 'login', (string) $input['login'] );
		} elseif ( ! empty( $input['email'] ) ) {
			$user = get_user_by( 'email', (string) $input['email'] );
		}
		return $user ? self::summary( $user ) : new \WP_Error( 'sitewire_not_found', 'User not found. Send id, login or email.' );
	}

	/**
	 * Create.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function create_user( array $input ) {
		$id = wp_insert_user(
			array(
				'user_login'   => sanitize_user( (string) $input['username'], true ),
				'user_email'   => sanitize_email( (string) $input['email'] ),
				'user_pass'    => wp_generate_password( 24, true, true ),
				'role'         => (string) self::arg( $input, 'role', get_option( 'default_role', 'subscriber' ) ),
				'first_name'   => (string) self::arg( $input, 'first_name', '' ),
				'last_name'    => (string) self::arg( $input, 'last_name', '' ),
				'display_name' => (string) self::arg( $input, 'display_name', '' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! empty( $input['send_notification'] ) ) {
			wp_new_user_notification( $id, null, 'user' );
		}
		return array(
			'message' => 'User created. They can set a password with "Lost your password?" on the login page' . ( ! empty( $input['send_notification'] ) ? ' or the email they were sent.' : '.' ),
			'user'    => self::summary( get_user_by( 'id', $id ) ),
		);
	}

	/**
	 * Update.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_user( array $input ) {
		$id = (int) $input['id'];
		if ( ! get_user_by( 'id', $id ) ) {
			return new \WP_Error( 'sitewire_not_found', 'User not found.' );
		}
		$map  = array(
			'email'        => 'user_email',
			'first_name'   => 'first_name',
			'last_name'    => 'last_name',
			'display_name' => 'display_name',
			'url'          => 'user_url',
			'description'  => 'description',
			'role'         => 'role',
		);
		$args = array( 'ID' => $id );
		foreach ( $map as $in => $out ) {
			if ( array_key_exists( $in, $input ) ) {
				$args[ $out ] = $input[ $in ];
			}
		}
		$result = wp_update_user( $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'message' => 'User updated.',
			'user'    => self::summary( get_user_by( 'id', $id ) ),
		);
	}

	/**
	 * Delete.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_user( array $input ) {
		$user = get_user_by( 'id', (int) $input['id'] );
		if ( ! $user ) {
			return new \WP_Error( 'sitewire_not_found', 'User not found.' );
		}
		$reassign = isset( $input['reassign_to'] ) ? (int) $input['reassign_to'] : null;
		if ( $reassign && ( ! get_user_by( 'id', $reassign ) || $reassign === (int) $user->ID ) ) {
			return new \WP_Error( 'sitewire_bad_reassign', 'reassign_to must be another existing user.' );
		}
		$posts = (int) count_user_posts( $user->ID, array_values( get_post_types( array( 'show_ui' => true ) ) ) );
		$what  = 'delete user #' . $user->ID . ' (' . $user->user_login . ') and ' . ( $reassign ? 'give their ' . $posts . ' posts to user #' . $reassign : 'delete their ' . $posts . ' posts' );
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( $what );
		}
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		if ( ! wp_delete_user( $user->ID, $reassign ) ) {
			return new \WP_Error( 'sitewire_delete_failed', 'WordPress could not delete the user.' );
		}
		return array( 'message' => 'Done: ' . $what . '.' );
	}
}
