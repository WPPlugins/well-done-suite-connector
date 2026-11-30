<?php
/**
 * GET /wds/v1/capabilities
 *
 * Returns the site's WordPress/PHP/WooCommerce versions and a map of the reads and writes this
 * connector offers, so the console only shows what the site supports.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** REST adapter reporting connector and platform versions plus available feature flags. */
final class Welldosu_Connector_Capabilities {

	/** Register the /wds/v1/capabilities route. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/capabilities',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_capabilities' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
	}

	/**
	 * Return connector version, platform info, and per-feature availability flags.
	 *
	 * @param \WP_REST_Request $request REST request (unused; required by the REST callback signature).
	 * @return \WP_REST_Response
	 *
	 * @phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
	 */
	public static function get_capabilities( \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		global $wp_version;

		$woo_version = null;
		if ( defined( 'WC_VERSION' ) ) {
			$woo_version = WC_VERSION;
		}

		return new \WP_REST_Response(
			array(
				'connector_version' => WELLDOSU_VERSION,
				'wp_version'        => $wp_version,
				'php_version'       => PHP_VERSION,
				'woo_version'       => $woo_version,
				'capabilities'      => array(
					'content'         => true,
					'media_upload'    => true,
					'settings'        => true,
					'products'        => null !== $woo_version,
					'product_images'  => null !== $woo_version,
					'product_details' => null !== $woo_version,
					'services'        => null !== $woo_version,
					'orders'          => null !== $woo_version,
					'order_updates'   => null !== $woo_version,
					// 0.6.9: orders taken in the console are made here, and marked paid from it.
					'order_create'    => null !== $woo_version,
					'product_terms'   => null !== $woo_version,
					'forms'           => true,
					'privacy'         => true,
					'analytics_tag'   => true,
				),
				'access'            => array(
					'content'  => array(
						'read'  => true,
						'write' => true,
					),
					'media'    => array(
						'read'  => false,
						'write' => true,
					),
					'settings' => array(
						'read'  => true,
						'write' => false,
					),
					'products' => array(
						'read'  => null !== $woo_version,
						'write' => null !== $woo_version,
					),
					'orders'   => array(
						'read'  => null !== $woo_version,
						'write' => null !== $woo_version,
					),
				),
			),
			200
		);
	}
}
