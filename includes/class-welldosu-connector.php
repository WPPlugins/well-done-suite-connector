<?php
/**
 * Main bootstrap class — loaded on `plugins_loaded`.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Main bootstrap class for the public connector. */
final class Welldosu_Connector {

	/** Stored plugin version; a mismatch runs the one-time upgrade routine. */
	private const OPTION_VERSION = 'welldosu_version';

	/** Flag that shows the "connect your site" notice once after activation. */
	private const OPTION_ACTIVATED = 'welldosu_activated';

	/**
	 * Option names used before 0.4.0, mapped to their current names. They are read once, moved and
	 * deleted, so a site that was already connected stays connected after the update.
	 */
	private const LEGACY_OPTIONS = array(
		'wds_connector_shared_secret'      => 'welldosu_shared_secret',
		'wds_connector_tenant_id'          => 'welldosu_tenant_id',
		'wds_connector_authorized_user_id' => 'welldosu_authorized_user_id',
		'wds_connector_activated'          => '',
	);

	/** Bootstrap the plugin on plugins_loaded. */
	public static function boot(): void {
		self::maybe_upgrade();
		Welldosu_Connector_Rest::register();
		add_action( 'welldosu_delete_replay_key', array( 'Welldosu_Connector_Auth', 'delete_replay_key' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest_routes' ) );
		add_action( 'admin_notices', array( self::class, 'activation_notice' ) );
		Welldosu_Connector_Pairing::register();
		Welldosu_Connector_Overview::register();
		Welldosu_Connector_Mechanism::register();
		Welldosu_Connector_Portal::register();
		Welldosu_Connector_Products::register();
		Welldosu_Connector_Orders::register();
		Welldosu_Connector_Privacy::register();
		Welldosu_Connector_Analytics::register();
	}

	/** Activation hook: remember to show the one-time notice. Nothing is sent anywhere. */
	public static function activate(): void {
		add_option( self::OPTION_ACTIVATED, '1', '', false );
	}

	/** Register all wds/v1 REST routes by delegating to each adapter class. */
	public static function register_rest_routes(): void {
		Welldosu_Connector_Capabilities::register_routes();
		Welldosu_Connector_Identity::register_routes();
		Welldosu_Connector_Settings::register_routes();
		Welldosu_Connector_Content::register_routes();
		Welldosu_Connector_Media::register_routes();
		Welldosu_Connector_Products::register_routes();
		Welldosu_Connector_Orders::register_routes();
		Welldosu_Connector_Terms::register_routes();
		// Pairing route is registered by Welldosu_Connector_Pairing::register() via rest_api_init.
	}

	/**
	 * One dismissible notice on the Plugins screen, once, right after activation.
	 */
	public static function activation_notice(): void {
		if ( ! get_option( self::OPTION_ACTIVATED ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		delete_option( self::OPTION_ACTIVATED );
		if ( Welldosu_Connector_Pairing::is_paired() ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			wp_kses(
				sprintf(
					/* translators: %s: settings page link */
					__( 'Well Done Suite Connector is active. <a href="%s">Connect your site</a> when you are ready.', 'well-done-suite-connector' ),
					esc_url( admin_url( 'options-general.php?page=' . Welldosu_Connector_Pairing::PAGE_SLUG ) )
				),
				array( 'a' => array( 'href' => array() ) )
			)
		);
	}

	/** Move pre-0.4.0 connection data to the current option names, once per version. */
	private static function maybe_upgrade(): void {
		if ( WELLDOSU_VERSION === get_option( self::OPTION_VERSION ) ) {
			return;
		}

		foreach ( self::LEGACY_OPTIONS as $legacy => $current ) {
			$value = get_option( $legacy, null );
			if ( null === $value ) {
				continue;
			}
			if ( '' !== $current && false === get_option( $current, false ) ) {
				update_option( $current, $value, false );
			}
			delete_option( $legacy );
		}

		// Short-lived replay rows of the old name; they hold only an expiry time.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wds_sig_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		wp_unschedule_hook( 'wds_connector_delete_replay_key' );

		// 0.6.6: the portal switch became a choice of two. A site that had it on keeps it, as "own".
		Welldosu_Connector_Portal::migrate_choice();

		update_option( self::OPTION_VERSION, WELLDOSU_VERSION );
	}
}
