<?php
/**
 * Media upload.
 *
 *   POST /wds/v1/media – upload an image or PDF into the media library
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Uploads an image or PDF sent from the console into the media library. */
final class Welldosu_Connector_Media {

	/** File types the console may upload. */
	private const UPLOAD_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'application/pdf' );

	/** Register the POST /wds/v1/media route. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/media',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create_item' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
	}

	/**
	 * Upload one file sent by the console as base64 JSON ({filename, data, alt}).
	 *
	 * Only images and PDFs are accepted, the file's real type must match its name, and the
	 * administrator who authorised the connection must be allowed to upload files.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function create_item( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}
		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}

		$json = $request->get_json_params();
		if ( ! is_array( $json ) ) {
			$json = array();
		}
		$filename = sanitize_file_name( (string) ( $json['filename'] ?? '' ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The signed JSON body carries the uploaded file as base64.
		$bits = base64_decode( (string) ( $json['data'] ?? '' ), true );
		if ( '' === $filename || false === $bits || '' === $bits ) {
			return new \WP_REST_Response( array( 'error' => 'Send a file name and the file contents.' ), 422 );
		}
		$declared = wp_check_filetype( $filename );
		if ( ! in_array( $declared['type'], self::UPLOAD_TYPES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Only images and PDF files can be uploaded.' ), 422 );
		}

		$alt    = sanitize_text_field( (string) ( $json['alt'] ?? '' ) );
		$result = Welldosu_Connector_Rest::with_authorized_user(
			'upload_files',
			static function ( int $user_id ) use ( $filename, $bits, $alt ) {
				$upload = wp_upload_bits( $filename, null, $bits );
				if ( ! empty( $upload['error'] ) ) {
					return new \WP_Error( 'welldosu_upload', (string) $upload['error'] );
				}
				$checked = wp_check_filetype_and_ext( $upload['file'], $filename );
				if ( empty( $checked['type'] ) || ! in_array( $checked['type'], self::UPLOAD_TYPES, true ) ) {
					wp_delete_file( $upload['file'] );
					return new \WP_Error( 'welldosu_upload_type', __( 'The file is not the type its name says.', 'well-done-suite-connector' ) );
				}
				$attachment_id = wp_insert_attachment(
					array(
						'post_mime_type' => $checked['type'],
						'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
						'post_status'    => 'inherit',
						'post_author'    => $user_id,
					),
					$upload['file'],
					0,
					true
				);
				if ( is_wp_error( $attachment_id ) ) {
					wp_delete_file( $upload['file'] );
					return $attachment_id;
				}
				require_once ABSPATH . 'wp-admin/includes/image.php';
				wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
				if ( '' !== $alt ) {
					update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
				}
				return $attachment_id;
			}
		);
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 422;
			return new \WP_REST_Response( array( 'error' => $result->get_error_message() ), $status );
		}

		$post = get_post( (int) $result );
		if ( ! $post ) {
			return new \WP_REST_Response( array( 'error' => 'The upload could not be read back.' ), 500 );
		}
		$response = new \WP_REST_Response( self::prepare_item( $post ), 201 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	// -------------------------------------------------------------------------

	/**
	 * Build the API representation of an uploaded attachment.
	 *
	 * @param \WP_Post $post Attachment post object.
	 * @return array<string, mixed>
	 */
	private static function prepare_item( \WP_Post $post ): array {
		$meta = wp_get_attachment_metadata( $post->ID );
		return array(
			'id'        => $post->ID,
			'title'     => $post->post_title,
			'alt'       => get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
			'mime_type' => $post->post_mime_type,
			'url'       => wp_get_attachment_url( $post->ID ),
			'width'     => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : null,
			'height'    => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : null,
		);
	}
}
