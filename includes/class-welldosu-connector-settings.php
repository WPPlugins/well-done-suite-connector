<?php
/**
 * GET /wds/v1/settings — the few public site details the console shows next to the site.
 *
 * Read-only. Nothing here changes a WordPress setting.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exposes the site name, address, language and date/time preferences. */
final class Welldosu_Connector_Settings {

	/** Register the read-only settings route. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/settings',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_settings' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
	}

	/**
	 * Return the public site details.
	 *
	 * @param \WP_REST_Request $request REST request (unused; required by the REST callback signature).
	 * @return \WP_REST_Response
	 */
	public static function get_settings( \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return new \WP_REST_Response(
			array(
				'title'         => (string) get_option( 'blogname', '' ),
				'description'   => (string) get_option( 'blogdescription', '' ),
				'url'           => home_url(),
				'language'      => get_locale(),
				'timezone'      => wp_timezone_string(),
				'date_format'   => (string) get_option( 'date_format', '' ),
				'time_format'   => (string) get_option( 'time_format', '' ),
				'start_of_week' => (int) get_option( 'start_of_week', 1 ),
			),
			200
		);
	}
}
