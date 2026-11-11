<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes every option, transient and scheduled event the connector created.
 * Does not call the Well Done Suite service — the site owner is responsible for
 * disconnecting before uninstalling so the service releases the secret cleanly.
 *
 * @package Welldosu_Connector
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Remove connector data from the current site. */
function welldosu_remove_options(): void {
	global $wpdb;

	delete_option( 'welldosu_shared_secret' );
	delete_option( 'welldosu_tenant_id' );
	delete_option( 'welldosu_authorized_user_id' );
	delete_option( 'welldosu_activated' );
	delete_option( 'welldosu_version' );
	delete_option( 'welldosu_portal_enabled' );
	delete_option( 'welldosu_portal_choice' );
	delete_option( 'welldosu_analytics_tag' );
	delete_option( 'welldosu_consent_banner' );
	delete_transient( 'welldosu_portal_config' );

	// Short-lived replay rows and pairing codes are internal connector state and contain no customer data.
	foreach ( array( 'welldosu_sig_', 'welldosu_pair_' ) as $welldosu_prefix ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $welldosu_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	// Pairing codes left by 0.4.0 and earlier, cached write responses and the cached live/draft status of forms.
	foreach ( array( 'welldosu_pair_', 'welldosu_idem_', 'welldosu_form_' ) as $welldosu_prefix ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $welldosu_prefix ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . $welldosu_prefix ) . '%'
			)
		);
	}

	// The proof of a customer's e-mail address that the customer portal's hand-off uses (one row per customer).
	delete_metadata( 'user', 0, 'welldosu_verified_email', '', true );

	wp_unschedule_hook( 'welldosu_delete_replay_key' );
	wp_unschedule_hook( 'welldosu_delete_pair_code' );
}

welldosu_remove_options();

// Multisite: clean every sub-site.
if ( is_multisite() ) {
	$welldosu_sites = get_sites(
		array(
			'number' => 0,
			'fields' => 'ids',
		)
	);
	foreach ( $welldosu_sites as $welldosu_site_id ) {
		switch_to_blog( $welldosu_site_id );
		welldosu_remove_options();
		restore_current_blog();
	}
}
