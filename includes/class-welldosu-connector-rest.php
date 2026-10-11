<?php
/**
 * Common REST infrastructure for all wds/v1 write routes.
 *
 * Responsibilities:
 *   - Body-size guard (registered on rest_pre_dispatch).
 *   - Idempotency: X-WDS-Idempotency-Key header; first response cached and
 *     replayed on duplicate calls so the Worker can safely retry after timeouts.
 *   - Write authorisation: checks WordPress capabilities for the administrator
 *     who explicitly authorised the connection before a fixed content operation.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shared REST infrastructure for the write endpoints. */
final class Welldosu_Connector_Rest {

	/** WordPress user ID that explicitly authorised the current connection. */
	public const OPTION_AUTHORIZED_USER = 'welldosu_authorized_user_id';

	/** Maximum accepted request body in bytes (10 MB). */
	private const MAX_BODY_BYTES = 10 * 1024 * 1024;

	/** How long to cache an idempotency-key response, in seconds (24 h). */
	private const IDEMPOTENCY_TTL = 86400;

	/** Register the body-size and no-cache filters. Called from Welldosu_Connector::boot(). */
	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'guard_body_size' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( self::class, 'send_no_cache_headers' ), 10, 3 );
	}

	// -------------------------------------------------------------------------
	// Page caches
	// -------------------------------------------------------------------------

	/**
	 * Whether a route belongs to this plugin.
	 *
	 * @param string $route REST route, e.g. /wds/v1/orders.
	 */
	private static function is_own_route( string $route ): bool {
		return str_starts_with( $route, '/wds/v1' ) || str_starts_with( $route, '/welldosu/v1' );
	}

	/**
	 * Send WordPress's no-cache headers with every response from this plugin's routes.
	 *
	 * Connector responses are signed for one caller or belong to one signed-in customer. A page cache
	 * or host CDN that stores them by address would hand them to anyone who requests that address.
	 * Some caching plugins (LiteSpeed Cache, for one) ignore these headers on REST responses and
	 * only skip a request that defines DONOTCACHEPAGE, as WooCommerce does for cart and checkout.
	 *
	 * @param mixed            $response Response about to be sent.
	 * @param \WP_REST_Server  $server   REST server instance (unused).
	 * @param \WP_REST_Request $request  Incoming request.
	 * @return mixed
	 */
	public static function send_no_cache_headers( mixed $response, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( ! $response instanceof \WP_HTTP_Response || ! self::is_own_route( $request->get_route() ) ) {
			return $response;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared signal read by page-cache plugins, not a constant of this plugin.
		}
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$response->header( $name, $value );
			}
		}
		return $response;
	}

	// -------------------------------------------------------------------------
	// Body-size guard
	// -------------------------------------------------------------------------

	/**
	 * Short-circuit oversized bodies before any route handler runs.
	 *
	 * Checks Content-Length first (fast path, avoids reading the body) then
	 * falls back to the actual body length because the header is advisory and
	 * the Worker always sends it correctly.
	 *
	 * @param mixed            $result  Pre-dispatch result; null means not yet handled.
	 * @param \WP_REST_Server  $server  REST server instance (unused).
	 * @param \WP_REST_Request $request Incoming request.
	 * @return mixed WP_Error 413 for oversized bodies; $result unchanged otherwise.
	 */
	public static function guard_body_size( mixed $result, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( ! str_starts_with( $request->get_route(), '/wds/v1' ) ) {
			return $result;
		}

		$content_length = (int) ( $request->get_header( 'Content-Length' ) ?? 0 );
		$too_large      = $content_length > self::MAX_BODY_BYTES;
		if ( ! $too_large ) {
			// get_body() is null for internally dispatched requests (rest_do_request, /batch/v1).
			$too_large = strlen( (string) $request->get_body() ) > self::MAX_BODY_BYTES;
		}

		if ( $too_large ) {
			return new \WP_Error(
				'welldosu_body_too_large',
				__( 'Request body exceeds the 10 MB limit.', 'well-done-suite-connector' ),
				array( 'status' => 413 )
			);
		}

		return $result;
	}

	// -------------------------------------------------------------------------
	// Idempotency
	// -------------------------------------------------------------------------

	/**
	 * Return a cached response for a repeated write request, or null on first call.
	 *
	 * Only meaningful for write methods (POST / PUT / PATCH / DELETE). Read-only
	 * adapters should not call this.
	 *
	 * @param \WP_REST_Request $request Incoming write request.
	 * @return \WP_REST_Response|null Cached response, or null when the key is new.
	 */
	public static function check_idempotency( \WP_REST_Request $request ): ?\WP_REST_Response {
		$key = self::idempotency_header( $request );
		if ( '' === $key ) {
			return null;
		}

		$cached = get_transient( self::idempotency_cache_key( $request, $key ) );
		if ( false === $cached ) {
			return null;
		}

		return new \WP_REST_Response( $cached['data'], $cached['status'] );
	}

	/**
	 * Persist a successful write response under the request's idempotency key.
	 *
	 * Must only be called with a 2xx response. Caching an error response would
	 * permanently block retries for IDEMPOTENCY_TTL seconds.
	 *
	 * @param \WP_REST_Request  $request  The originating write request.
	 * @param \WP_REST_Response $response The successful response to cache.
	 */
	public static function save_idempotency( \WP_REST_Request $request, \WP_REST_Response $response ): void {
		if ( $response->get_status() >= 400 ) {
			return;
		}

		$key = self::idempotency_header( $request );
		if ( '' === $key ) {
			return;
		}

		// The HMAC replay claim is the atomic concurrency gate. This transient
		// stores the completed response for later network retries.
		set_transient(
			self::idempotency_cache_key( $request, $key ),
			array(
				'data'   => $response->get_data(),
				'status' => $response->get_status(),
			),
			self::IDEMPOTENCY_TTL
		);
	}

	// -------------------------------------------------------------------------
	// Write identity
	// -------------------------------------------------------------------------

	/**
	 * Run a write callable after checking the user who authorised the connection.
	 *
	 * The connector never impersonates a caller or changes WordPress's request
	 * identity; it checks
	 * the stored administrator's capability explicitly and passes that user's ID
	 * only where WordPress needs a post author for a newly created item.
	 *
	 * @param string   $capability Capability required for this operation.
	 * @param callable $callback   Write operation; receives the authorised user ID.
	 * @param int      $object_id  Optional object ID for a meta capability.
	 * @return mixed Return value of $callback, or WP_Error when no user is available.
	 */
	public static function with_authorized_user( string $capability, callable $callback, int $object_id = 0 ): mixed {
		$user_id = self::authorized_user_id();
		if ( 0 === $user_id || ! get_userdata( $user_id ) ) {
			return new \WP_Error(
				'welldosu_no_authorized_user',
				__( 'Reconnect the site to authorise content changes.', 'well-done-suite-connector' ),
				array( 'status' => 403 )
			);
		}
		if ( ! self::authorized_user_can( $capability, $object_id ) ) {
			return new \WP_Error(
				'welldosu_capability_denied',
				__( 'The user who connected this site cannot perform this action.', 'well-done-suite-connector' ),
				array( 'status' => 403 )
			);
		}

		return $callback( $user_id );
	}

	/**
	 * Check a capability against the user who authorised the connection.
	 *
	 * @param string $capability Capability to check.
	 * @param int    $object_id  Optional object ID for a meta capability.
	 */
	public static function authorized_user_can( string $capability, int $object_id = 0 ): bool {
		$user_id = self::authorized_user_id();
		if ( 0 === $user_id ) {
			return false;
		}
		return $object_id > 0 ? user_can( $user_id, $capability, $object_id ) : user_can( $user_id, $capability );
	}

	/** Return the WordPress user ID stored during pairing. */
	public static function authorized_user_id(): int {
		return (int) get_option( self::OPTION_AUTHORIZED_USER, 0 );
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the value of X-WDS-Idempotency-Key, or '' if absent.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private static function idempotency_header( \WP_REST_Request $request ): string {
		return (string) ( $request->get_header( 'X-WDS-Idempotency-Key' ) ?? '' );
	}

	/**
	 * Return a transient key unique per HTTP method, route, and idempotency value.
	 *
	 * Pipe delimiters prevent collisions when a route suffix matches a key prefix
	 * on a different route (e.g. /items/1 + key "2" vs /items/12 + key "").
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @param string           $key     Idempotency header value.
	 * @return string
	 */
	private static function idempotency_cache_key( \WP_REST_Request $request, string $key ): string {
		return 'welldosu_idem_' . md5( $request->get_method() . '|' . $request->get_route() . '|' . $key );
	}
}
