<?php
/**
 * HMAC-SHA256 request verification for inbound Worker calls.
 *
 * Signing scheme:
 *   HMAC-SHA256( X-WDS-Timestamp + "|" + METHOD + "|" + route[?query] + "|" + body, shared_secret )
 *   hex-encoded, timing-safe comparison via hash_equals().
 *
 * route is WP_REST_Request::get_route() (e.g. /wds/v1/content). Every query
 * parameter is sorted and included in the signed route.
 *
 * ±300 s replay window.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** HMAC-SHA256 authentication layer for all inbound Worker REST requests. */
final class Welldosu_Connector_Auth {

	public const OPTION_SECRET = 'welldosu_shared_secret';

	private const HMAC_WINDOW_SECONDS = 300;

	/**
	 * Verify an inbound REST request from the Worker.
	 *
	 * @param \WP_REST_Request $request Incoming request carrying HMAC headers.
	 * @return true|\WP_Error True on success; WP_Error with HTTP 401 on failure.
	 */
	public static function verify( \WP_REST_Request $request ): mixed {
		$secret = (string) get_option( self::OPTION_SECRET, '' );
		if ( '' === $secret ) {
			return new \WP_Error( 'welldosu_auth_not_paired', __( 'Not paired with Well Done Suite.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		$timestamp = (string) ( $request->get_header( 'X-WDS-Timestamp' ) ?? '' );
		$signature = (string) ( $request->get_header( 'X-WDS-Signature' ) ?? '' );
		$tenant_id = (string) ( $request->get_header( 'X-WDS-Tenant-Id' ) ?? '' );
		$paired_id = (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' );

		if ( ! preg_match( '/^\d{10}$/', $timestamp ) || ! preg_match( '/^[0-9a-f]{64}$/', $signature ) || '' === $tenant_id ) {
			return new \WP_Error( 'welldosu_auth_missing_headers', __( 'Missing authentication headers.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}
		if ( '' === $paired_id || ! hash_equals( $paired_id, $tenant_id ) ) {
			return new \WP_Error( 'welldosu_auth_tenant_mismatch', __( 'Invalid tenant.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		$ts = (int) $timestamp;
		if ( abs( time() - $ts ) > self::HMAC_WINDOW_SECONDS ) {
			return new \WP_Error( 'welldosu_auth_expired', __( 'Request timestamp expired.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		$method       = strtoupper( $request->get_method() );
		$signed_route = self::signed_route( $request );
		$body         = $request->get_body();
		$expected     = hash_hmac( 'sha256', $timestamp . '|' . $method . '|' . $signed_route . '|' . $body, $secret );

		if ( ! hash_equals( $expected, $signature ) ) {
			return new \WP_Error( 'welldosu_auth_invalid', __( 'Invalid signature.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * Mark a write request as processed to prevent replay attacks.
	 *
	 * Call this inside the write handler — not in permission_callback — so the
	 * signature is burned only when the handler actually runs, not before.
	 *
	 * Uses add_option (a unique-key INSERT) so concurrent requests cannot both
	 * claim the same signature. A scheduled event removes the short-lived row.
	 *
	 * @param \WP_REST_Request $request Incoming write request.
	 * @return true|\WP_Error True when first seen; WP_Error 401 on replay.
	 */
	public static function record_write( \WP_REST_Request $request ): mixed {
		$signature = (string) ( $request->get_header( 'X-WDS-Signature' ) ?? '' );
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $signature ) ) {
			return new \WP_Error( 'welldosu_auth_missing_headers', __( 'Missing authentication headers.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		// Full 64-char hex key stays comfortably within the option-name index.
		$replay_key = 'welldosu_sig_' . $signature;
		$expires_at = time() + self::HMAC_WINDOW_SECONDS;
		$existing   = (int) get_option( $replay_key, 0 );

		if ( $existing > 0 && $existing <= time() ) {
			delete_option( $replay_key );
		}

		if ( ! add_option( $replay_key, $expires_at, '', false ) ) {
			return new \WP_Error( 'welldosu_auth_replay', __( 'Request already processed.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}

		wp_schedule_single_event( $expires_at + 1, 'welldosu_delete_replay_key', array( $replay_key ) );

		return true;
	}

	/**
	 * Remove an expired replay option created by record_write().
	 *
	 * @param string $option_name Replay option name supplied by WP-Cron.
	 */
	public static function delete_replay_key( string $option_name ): void {
		if ( ! str_starts_with( $option_name, 'welldosu_sig_' ) ) {
			return;
		}
		$expires_at = (int) get_option( $option_name, 0 );
		if ( 0 === $expires_at || $expires_at <= time() ) {
			delete_option( $option_name );
		}
	}

	/**
	 * Return the canonical route signed by the Worker.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private static function signed_route( \WP_REST_Request $request ): string {
		$route = rtrim( $request->get_route(), '/' );
		$query = self::signed_query( $request );

		return '' === $query ? $route : $route . '?' . $query;
	}

	/**
	 * Return the query string that must be covered by HMAC.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private static function signed_query( \WP_REST_Request $request ): string {
		$params = $request->get_query_params();
		unset( $params['rest_route'] );
		if ( array() === $params ) {
			return '';
		}

		ksort( $params );
		return http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}
}
