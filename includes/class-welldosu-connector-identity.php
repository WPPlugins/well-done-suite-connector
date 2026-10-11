<?php
/**
 * GET /wds/v1/me — who authorised the connection, so the console can match its screens to that
 * administrator's WordPress permissions.
 *
 * Read-only, no parameters, nothing stored. The user ID comes from the stored pairing, never from
 * the request, so there is no identifier to tamper with and no account to impersonate.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Identity of the administrator who authorised the connection. */
final class Welldosu_Connector_Identity {

	/**
	 * Capabilities reported as booleans. A fixed list instead of the full capability map; names that
	 * do not exist on the site (WooCommerce ones without WooCommerce) resolve to false.
	 */
	private const REPORTED_CAPABILITIES = array(
		'manage_options',
		'edit_posts',
		'edit_pages',
		'publish_posts',
		'publish_pages',
		'edit_others_posts',
		'delete_posts',
		'upload_files',
		'edit_products',
		'publish_products',
		'manage_woocommerce',
	);

	/** Register the read-only /wds/v1/me route. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/me',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_me' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
	}

	/**
	 * Login, display name, roles and the fixed capability flags. No email address, no credentials.
	 *
	 * @param \WP_REST_Request $request REST request (unused; required by the REST callback signature).
	 * @return \WP_REST_Response
	 */
	public static function get_me( \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$user_id = Welldosu_Connector_Rest::authorized_user_id();
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return new \WP_REST_Response( array( 'error' => 'Reconnect the site to authorise content changes.' ), 403 );
		}

		$capabilities = array();
		foreach ( self::REPORTED_CAPABILITIES as $capability ) {
			$capabilities[ $capability ] = user_can( $user, $capability );
		}

		return new \WP_REST_Response(
			array(
				'id'           => (int) $user->ID,
				'login'        => $user->user_login,
				'display_name' => $user->display_name,
				'roles'        => array_values( (array) $user->roles ),
				'capabilities' => $capabilities,
			),
			200
		);
	}
}
