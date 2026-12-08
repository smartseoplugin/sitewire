<?php
/**
 * Temporary upload links: AI clients cannot send big files through MCP, so they
 * ask for a one-time link and upload the file there with a normal HTTP POST.
 *
 * @package Sitewire
 */

namespace Sitewire\Abilities;

use Sitewire\OAuth\Store;
use Sitewire\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Media abilities and the upload route.
 */
final class Media_Abilities extends Base {

	/**
	 * Definitions.
	 *
	 * @return array
	 */
	public static function definitions() {
		return array(
			'create-upload-link' => array(
				'label'       => 'Create a temporary upload link',
				'description' => 'Get a one-time URL (valid 15 minutes by default) for uploading one file into the Media Library. Upload with: curl -F "file=@photo.jpg" "<upload_url>". Optional form fields: title, alt, caption, post_id (attach to a post).',
				'input'       => array(
					'expires_minutes' => self::int( 'Minutes the link stays valid, 1-60. Default 15.', array( 'minimum' => 1, 'maximum' => 60 ) ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
				),
				'permission'  => static function () {
					return self::can( 'upload_files' );
				},
				'execute'     => array( __CLASS__, 'create_link' ),
			),
		);
	}

	/**
	 * Create the link.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function create_link( array $input ) {
		$minutes = min( 60, max( 1, (int) self::arg( $input, 'expires_minutes', 15 ) ) );
		$token   = Store::create_token( 'upload', '', get_current_user_id(), $minutes * MINUTE_IN_SECONDS );
		if ( ! $token ) {
			return new \WP_Error( 'sitewire_token_failed', 'Could not create the link.' );
		}
		$url = rest_url( 'sitewire/v1/upload/' . $token );
		return array(
			'message'     => 'Upload link created. It works once and expires in ' . $minutes . ' minutes.',
			'upload_url'  => $url,
			'expires_at'  => gmdate( 'c', time() + $minutes * MINUTE_IN_SECONDS ),
			'max_size'    => size_format( wp_max_upload_size() ),
			'curl'        => 'curl -F "file=@/path/to/file.jpg" -F "alt=Describe the image" "' . $url . '"',
		);
	}

	/**
	 * Register the upload route (always, so links made earlier keep working
	 * until they expire; the link itself is the permission).
	 */
	public static function boot_upload_route() {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'sitewire/v1',
					'/upload/(?P<token>swup_[a-f0-9]{48})',
					array(
						'methods'             => 'POST',
						'callback'            => array( __CLASS__, 'handle_upload' ),
						'permission_callback' => '__return_true',
					)
				);
			}
		);
	}

	/**
	 * Receive the file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_upload( \WP_REST_Request $request ) {
		$row = Store::find_token( (string) $request['token'], 'upload' );
		if ( ! $row || ! Settings::group_enabled( 'media' ) ) {
			return new \WP_Error( 'sitewire_link_invalid', 'This upload link is invalid, used or expired. Ask for a new one.', array( 'status' => 403 ) );
		}
		if ( Settings::get( 'read_only', false ) ) {
			return new \WP_Error( 'sitewire_read_only', 'Sitewire is in read-only mode, so uploads are turned off.', array( 'status' => 403 ) );
		}
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new \WP_Error( 'sitewire_no_file', 'Send the file as multipart form field "file".', array( 'status' => 400 ) );
		}
		// One use only: remove the link before doing the work.
		if ( ! Store::delete_token( $row['id'] ) ) {
			return new \WP_Error( 'sitewire_link_invalid', 'This upload link was already used.', array( 'status' => 403 ) );
		}

		wp_set_current_user( (int) $row['user_id'] );
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'sitewire_forbidden', 'The user who made this link can no longer upload files.', array( 'status' => 403 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$post_id = (int) $request->get_param( 'post_id' );
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			$post_id = 0;
		}
		$data = array();
		if ( $request->get_param( 'title' ) ) {
			$data['post_title'] = sanitize_text_field( (string) $request->get_param( 'title' ) );
		}
		if ( $request->get_param( 'caption' ) ) {
			$data['post_excerpt'] = sanitize_text_field( (string) $request->get_param( 'caption' ) );
		}

		// media_handle_upload() reads $_FILES; WordPress checks the file type against allowed types.
		$id = media_handle_upload( 'file', $post_id, $data, array( 'test_form' => false ) );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			\Sitewire\Audit_Log::record( 'sitewire/upload', 'error', array( 'file' => $files['file']['name'] ), $id->get_error_message() );
			return $id;
		}
		if ( $request->get_param( 'alt' ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $request->get_param( 'alt' ) ) );
		}
		\Sitewire\Audit_Log::record( 'sitewire/upload', 'success', array( 'file' => $files['file']['name'] ), 'Attachment #' . $id );

		return rest_ensure_response(
			array(
				'message'       => 'Uploaded.',
				'attachment_id' => (int) $id,
				'url'           => wp_get_attachment_url( $id ),
				'mime_type'     => get_post_mime_type( $id ),
			)
		);
	}
}
