<?php
/**
 * Read, list, write, edit and delete files (with Path_Guard rules).
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

use Sitewire\Path_Guard;
use Sitewire\Sandbox;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * File abilities.
 */
final class File_Abilities extends Base {

	const MAX_READ  = 1048576;
	const MAX_WRITE = 2097152;

	/**
	 * Files are for site administrators only (super admins on multisite).
	 *
	 * @return true|\WP_Error
	 */
	public static function permission() {
		if ( is_multisite() && ! is_super_admin() ) {
			return new \WP_Error( 'sitewire_forbidden', 'On multisite, only super admins can use file abilities.' );
		}
		return self::can( 'manage_options' );
	}

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		$perm = array( __CLASS__, 'permission' );
		$path = self::str( 'Path relative to the WordPress folder (e.g. wp-content/themes/my-theme/style.css) or absolute.' );
		return array(
			'list-directory' => array(
				'label'       => 'List a folder',
				'description' => 'List files and folders. wp-admin and wp-includes are blocked.',
				'readonly'    => true,
				'input'       => array(
					'path'  => self::str( 'Folder path. Default wp-content.' ),
					'depth' => self::int( 'How many levels deep, 1-3. Default 1.', array( 'minimum' => 1, 'maximum' => 3 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'list_directory' ),
			),
			'read-file'      => array(
				'label'       => 'Read a file',
				'description' => 'Read a text file (up to 1 MB), optionally only some lines. wp-config.php, wp-admin and wp-includes are blocked.',
				'readonly'    => true,
				'required'    => array( 'path' ),
				'input'       => array(
					'path'   => $path,
					'offset' => self::int( 'First line to return (1 = first line).', array( 'minimum' => 1 ) ),
					'limit'  => self::int( 'How many lines to return.', array( 'minimum' => 1 ) ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'read_file' ),
			),
			'write-file'     => array(
				'label'       => 'Write a file',
				'description' => 'Create or replace a file. PHP files only in the sandbox folder (needs "Run PHP code" on); they are syntax-checked and get a direct-access guard. .htaccess and similar server files are blocked.',
				'required'    => array( 'path', 'content' ),
				'destructive' => true,
				'idempotent'  => true,
				'input'       => array(
					'path'        => $path,
					'content'     => self::str( 'New file content.' ),
					'base64'      => self::bool( 'Content is base64-encoded (for binary files).' ),
					'overwrite'   => self::bool( 'Replace the file if it exists. Default true.' ),
					'create_dirs' => self::bool( 'Create missing folders. Default true.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'write_file' ),
			),
			'edit-file'      => array(
				'label'       => 'Edit a file',
				'description' => 'Replace an exact piece of text in a file. old_text must appear exactly once unless replace_all=true. Same safety rules as write-file.',
				'required'    => array( 'path', 'old_text', 'new_text' ),
				'destructive' => true,
				'input'       => array(
					'path'        => $path,
					'old_text'    => self::str( 'Exact text to find (copy it from read-file).' ),
					'new_text'    => self::str( 'Replacement text.' ),
					'replace_all' => self::bool( 'Replace every match. Default false.' ),
				),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'edit_file' ),
			),
			'delete-file'    => array(
				'label'       => 'Delete a file',
				'description' => 'Delete one file or one empty folder. Use dry_run=true first.',
				'required'    => array( 'path' ),
				'destructive' => true,
				'input'       => array( 'path' => $path ),
				'permission'  => $perm,
				'execute'     => array( __CLASS__, 'delete_file' ),
			),
		);
	}

	/**
	 * List a folder.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_directory( array $input ) {
		$abs = Path_Guard::check_read( (string) self::arg( $input, 'path', 'wp-content' ) );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_dir( $abs ) ) {
			return new \WP_Error( 'sitewire_not_dir', 'That is not a folder.' );
		}
		$depth   = min( 3, max( 1, (int) self::arg( $input, 'depth', 1 ) ) );
		$entries = array();
		self::walk( $abs, $depth, $entries );
		return array(
			'path'      => Path_Guard::relative( $abs ),
			'entries'   => $entries,
			'truncated' => count( $entries ) >= 500,
		);
	}

	/**
	 * Recursive folder walk (max 500 entries).
	 *
	 * @param string $dir     Folder.
	 * @param int    $depth   Levels left.
	 * @param array  $entries Collected entries.
	 */
	private static function walk( $dir, $depth, array &$entries ) {
		$items = scandir( $dir );
		if ( false === $items ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item || count( $entries ) >= 500 ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_wp_error( Path_Guard::check_read( $path ) ) ) {
				continue;
			}
			$is_dir    = is_dir( $path );
			$entries[] = array(
				'path'     => Path_Guard::relative( $path ),
				'type'     => $is_dir ? 'dir' : 'file',
				'size'     => $is_dir ? null : (int) filesize( $path ),
				'modified' => gmdate( 'c', (int) filemtime( $path ) ),
			);
			if ( $is_dir && $depth > 1 && ! is_link( $path ) ) {
				self::walk( $path, $depth - 1, $entries );
			}
		}
	}

	/**
	 * Read a file.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function read_file( array $input ) {
		$abs = Path_Guard::check_read( (string) $input['path'] );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_file( $abs ) || ! is_readable( $abs ) ) {
			return new \WP_Error( 'sitewire_not_found', 'File not found or not readable.' );
		}
		$size = (int) filesize( $abs );
		if ( $size > self::MAX_READ ) {
			return new \WP_Error( 'sitewire_too_big', 'File is larger than 1 MB (' . $size . ' bytes).' );
		}
		$content = (string) file_get_contents( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false !== strpos( $content, "\0" ) ) {
			return array(
				'path'   => Path_Guard::relative( $abs ),
				'size'   => $size,
				'binary' => true,
				'note'   => 'Binary file; content not shown.',
			);
		}
		$lines  = explode( "\n", $content );
		$total  = count( $lines );
		$offset = max( 1, (int) self::arg( $input, 'offset', 1 ) );
		$limit  = (int) self::arg( $input, 'limit', 0 );
		if ( $offset > 1 || $limit > 0 ) {
			$lines   = array_slice( $lines, $offset - 1, $limit > 0 ? $limit : null );
			$content = implode( "\n", $lines );
		}
		return array(
			'path'        => Path_Guard::relative( $abs ),
			'size'        => $size,
			'total_lines' => $total,
			'content'     => $content,
		);
	}

	/**
	 * Check, guard and syntax-check new content.
	 *
	 * @param string $abs     Path.
	 * @param string $content Content.
	 * @return string|\WP_Error Content to write.
	 */
	private static function prepare_content( $abs, $content ) {
		if ( strlen( $content ) > self::MAX_WRITE ) {
			return new \WP_Error( 'sitewire_too_big', 'Content is larger than 2 MB.' );
		}
		if ( Path_Guard::is_php( $abs ) && Settings::has_code_feature() ) {
			$content = Sandbox::add_direct_access_guard( $content );
			try {
				token_get_all( $content, TOKEN_PARSE );
			} catch ( \ParseError $e ) {
				return new \WP_Error( 'sitewire_php_syntax', 'PHP syntax error, file not saved: ' . $e->getMessage() . ' on line ' . $e->getLine() );
			}
		}
		return $content;
	}

	/**
	 * Write a file.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function write_file( array $input ) {
		$abs = Path_Guard::check_write( (string) $input['path'] );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		$content = (string) $input['content'];
		if ( ! empty( $input['base64'] ) ) {
			$content = base64_decode( $content, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $content ) {
				return new \WP_Error( 'sitewire_bad_base64', 'content is not valid base64.' );
			}
		}
		$exists = file_exists( $abs );
		if ( $exists && false === self::arg( $input, 'overwrite', true ) ) {
			return new \WP_Error( 'sitewire_exists', 'The file exists and overwrite=false.' );
		}
		if ( $exists && is_dir( $abs ) ) {
			return new \WP_Error( 'sitewire_is_dir', 'That path is a folder.' );
		}
		$content = self::prepare_content( $abs, $content );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		$rel = Path_Guard::relative( $abs );
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( ( $exists ? 'replace ' : 'create ' ) . $rel . ' (' . strlen( $content ) . ' bytes)' );
		}
		$dir = dirname( $abs );
		if ( ! is_dir( $dir ) ) {
			if ( false === self::arg( $input, 'create_dirs', true ) || ! wp_mkdir_p( $dir ) ) {
				return new \WP_Error( 'sitewire_no_dir', 'The folder does not exist and could not be created.' );
			}
		}
		if ( Path_Guard::is_php( $abs ) && Settings::has_code_feature() ) {
			Sandbox::ensure_dir();
		}
		if ( false === file_put_contents( $abs, $content ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new \WP_Error( 'sitewire_write_failed', 'Could not write the file (check folder permissions).' );
		}
		return array(
			'message' => ( $exists ? 'Replaced ' : 'Created ' ) . $rel . '.',
			'path'    => $rel,
			'bytes'   => strlen( $content ),
		);
	}

	/**
	 * Edit a file by exact text replacement.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function edit_file( array $input ) {
		$abs = Path_Guard::check_write( (string) $input['path'] );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! is_file( $abs ) ) {
			return new \WP_Error( 'sitewire_not_found', 'File not found.' );
		}
		$old_text = (string) $input['old_text'];
		if ( '' === $old_text ) {
			return new \WP_Error( 'sitewire_empty', 'old_text cannot be empty.' );
		}
		$content = (string) file_get_contents( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$count   = substr_count( $content, $old_text );
		if ( 0 === $count ) {
			return new \WP_Error( 'sitewire_no_match', 'old_text was not found. Read the file again and copy the text exactly.' );
		}
		if ( $count > 1 && empty( $input['replace_all'] ) ) {
			return new \WP_Error( 'sitewire_many_matches', 'old_text appears ' . $count . ' times. Add more surrounding text, or set replace_all=true.' );
		}
		$new = str_replace( $old_text, (string) $input['new_text'], $content );
		$new = self::prepare_content( $abs, $new );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$rel = Path_Guard::relative( $abs );
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( 'replace ' . $count . ' match(es) in ' . $rel );
		}
		if ( false === file_put_contents( $abs, $new ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new \WP_Error( 'sitewire_write_failed', 'Could not write the file.' );
		}
		return array(
			'message'      => 'Edited ' . $rel . '.',
			'replacements' => $count,
		);
	}

	/**
	 * Delete a file or empty folder.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function delete_file( array $input ) {
		$abs = Path_Guard::check_write( (string) $input['path'] );
		if ( is_wp_error( $abs ) ) {
			return $abs;
		}
		if ( ! file_exists( $abs ) ) {
			return new \WP_Error( 'sitewire_not_found', 'Nothing at that path.' );
		}
		$rel    = Path_Guard::relative( $abs );
		$is_dir = is_dir( $abs );
		if ( $is_dir && count( (array) scandir( $abs ) ) > 2 ) {
			return new \WP_Error( 'sitewire_not_empty', 'Only empty folders can be deleted. Delete the files inside first.' );
		}
		if ( self::is_dry_run( $input ) ) {
			return self::dry_run( 'delete ' . ( $is_dir ? 'folder ' : 'file ' ) . $rel );
		}
		$ok = $is_dir ? rmdir( $abs ) : unlink( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink
		return $ok ? array( 'message' => 'Deleted ' . $rel . '.' ) : new \WP_Error( 'sitewire_delete_failed', 'Could not delete (check permissions).' );
	}
}
