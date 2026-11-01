<?php
/**
 * The Google Analytics 4 tag, set from the console.
 *
 *  - GET /wds/v1/analytics/tag — the measurement ID and whether the tag is on, and any plugin that already adds a Google tag.
 *  - PUT /wds/v1/analytics/tag — the console saves the measurement ID and switches the tag on or off.
 *
 * Off by default. When it is on, visitors' browsers load Google's tag (gtag.js) from Google. If the
 * connector's cookie notice is switched on and asks about analytics, the tag waits until the visitor
 * accepts analytics. If another plugin already adds a Google tag, nothing is added, so no visit is
 * counted twice.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Puts the business's GA4 tag on the site, as set in the console. */
final class Welldosu_Connector_Analytics {

	public const OPTION = 'welldosu_analytics_tag';

	/** Hook the routes and the front-end script. */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/** Register both signed routes. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/analytics/tag',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_tag' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( self::class, 'save_tag' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
				),
			)
		);
	}

	/**
	 * The saved tag settings.
	 *
	 * @return array{measurement_id: string, enabled: bool}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$id    = isset( $saved['measurement_id'] ) ? (string) $saved['measurement_id'] : '';
		return array(
			'measurement_id' => self::valid_id( $id ) ? $id : '',
			'enabled'        => ! empty( $saved['enabled'] ),
		);
	}

	/**
	 * GET /wds/v1/analytics/tag.
	 *
	 * @param \WP_REST_Request $request REST request (unused; required by the REST callback signature).
	 * @return \WP_REST_Response
	 */
	public static function get_tag( \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return new \WP_REST_Response( self::state(), 200 );
	}

	/**
	 * PUT /wds/v1/analytics/tag: { measurement_id: "G-…", enabled: bool }.
	 *
	 * @param \WP_REST_Request $request Signed request from the console.
	 * @return \WP_REST_Response
	 */
	public static function save_tag( \WP_REST_Request $request ): \WP_REST_Response {
		$input    = $request->get_json_params();
		$input    = is_array( $input ) ? $input : array();
		$settings = self::settings();
		if ( isset( $input['measurement_id'] ) ) {
			$id = strtoupper( trim( (string) $input['measurement_id'] ) );
			if ( '' !== $id && ! self::valid_id( $id ) ) {
				return new \WP_REST_Response( array( 'error' => __( 'That is not a GA4 measurement ID.', 'well-done-suite-connector' ) ), 400 );
			}
			$settings['measurement_id'] = $id;
			if ( '' === $id ) {
				$settings['enabled'] = false;
			}
		}
		if ( isset( $input['enabled'] ) ) {
			$settings['enabled'] = (bool) $input['enabled'] && '' !== $settings['measurement_id'];
		}
		update_option( self::OPTION, $settings, true );
		// The tag is printed into every page, so a page cache would keep serving pages from before the change.
		Welldosu_Connector_Privacy::purge_page_caches();
		return new \WP_REST_Response( self::state(), 200 );
	}

	/** Load the tag script, only while the tag is on and nothing else already adds one. */
	public static function enqueue(): void {
		$settings = self::settings();
		if ( ! $settings['enabled'] || '' === $settings['measurement_id'] || '' !== self::other_tag() ) {
			return;
		}
		$consent = class_exists( 'Welldosu_Connector_Privacy' ) ? Welldosu_Connector_Privacy::settings() : array();
		$waits   = ! empty( $consent['enabled'] ) && in_array( 'analytics', (array) ( $consent['purposes'] ?? array() ), true );
		wp_enqueue_script( 'welldosu-analytics', plugins_url( 'assets/analytics/analytics.js', WELLDOSU_FILE ), array(), WELLDOSU_VERSION, true );
		wp_localize_script(
			'welldosu-analytics',
			'WDS_ANALYTICS',
			array(
				'id'      => $settings['measurement_id'],
				'consent' => $waits ? '1' : '',
				'cookie'  => Welldosu_Connector_Privacy::COOKIE,
			)
		);
	}

	/**
	 * Settings plus anything that already tags the site.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$settings = self::settings();
		$other    = self::other_tag();
		return array(
			'measurement_id' => $settings['measurement_id'],
			'enabled'        => $settings['enabled'],
			'other_tag'      => $other,
			'active'         => $settings['enabled'] && '' !== $settings['measurement_id'] && '' === $other,
		);
	}

	/** The name of a plugin that already adds a Google tag, or an empty string. */
	private static function other_tag(): string {
		$site_kit = get_option( 'googlesitekit_analytics-4_settings', array() );
		if ( ( defined( 'GOOGLESITEKIT_VERSION' ) || class_exists( 'Google\\Site_Kit\\Plugin' ) ) && is_array( $site_kit ) && ! empty( $site_kit['useSnippet'] ) && ! empty( $site_kit['measurementID'] ) ) {
			return 'Site Kit by Google';
		}
		if ( self::analytics_plugin_tags( 'MonsterInsights', 'monsterinsights_get_v4_id' ) ) {
			return 'MonsterInsights';
		}
		if ( self::analytics_plugin_tags( 'ExactMetrics', 'exactmetrics_get_v4_id' ) ) {
			return 'ExactMetrics';
		}
		return '';
	}

	/**
	 * Whether a Google Analytics plugin is active and, where it can tell us, has a GA4 property set.
	 *
	 * An installed but unconnected plugin adds no tag, so it must not stop ours.
	 *
	 * @param string $plugin  The plugin's main function name.
	 * @param string $id_func The plugin's function returning its GA4 measurement ID.
	 */
	private static function analytics_plugin_tags( string $plugin, string $id_func ): bool {
		if ( ! function_exists( $plugin ) && ! class_exists( $plugin . '_Lite' ) ) {
			return false;
		}
		return ! function_exists( $id_func ) || '' !== (string) $id_func();
	}

	/**
	 * A GA4 measurement ID: G- and letters or digits.
	 *
	 * @param string $id Candidate ID.
	 */
	private static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^G-[A-Z0-9]{4,20}$/', $id );
	}
}
