<?php
/**
 * Product categories and tags changed from the console: renamed, moved or deleted here too.
 *
 * The console names a term by its name, as products do. A rename keeps the term's address (slug)
 * unless the console sends a new one, so links to the category keep working. Deleting removes the
 * term only; products keep everything else, and WooCommerce's default category is never deleted.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed PATCH and DELETE /wds/v1/terms/{taxonomy}.
 */
class Welldosu_Connector_Terms {

	private const TAXONOMIES = array( 'product_cat', 'product_tag' );

	/** Register REST routes for this adapter. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/terms/(?P<taxonomy>product_cat|product_tag)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'update_term' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'delete_term' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
				),
			)
		);
	}

	/**
	 * Rename a term, or change its address, description or parent.
	 *
	 * Body: `name` (the term as it is now), and any of `new_name`, `slug`, `description` and
	 * `parent` (the parent's name; empty for the top level).
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function update_term( \WP_REST_Request $request ): \WP_REST_Response {
		$start = self::start( $request, 'edit_product_terms' );
		if ( $start instanceof \WP_REST_Response ) {
			return $start;
		}
		list( $taxonomy, $term, $json ) = $start;

		$args     = array();
		$warnings = array();
		if ( isset( $json['new_name'] ) && '' !== trim( (string) $json['new_name'] ) ) {
			$new_name = sanitize_text_field( (string) $json['new_name'] );
			$taken    = get_term_by( 'name', $new_name, $taxonomy );
			if ( $taken instanceof \WP_Term && (int) $taken->term_id !== (int) $term->term_id ) {
				return self::reply( $request, array( 'error' => 'Another term already has that name.' ), 409 );
			}
			$args['name'] = $new_name;
		}
		if ( isset( $json['slug'] ) && '' !== trim( (string) $json['slug'] ) ) {
			$args['slug'] = sanitize_title( (string) $json['slug'] );
		}
		if ( array_key_exists( 'description', $json ) ) {
			$args['description'] = sanitize_textarea_field( (string) $json['description'] );
		}
		if ( array_key_exists( 'parent', $json ) && 'product_cat' === $taxonomy ) {
			$parent_name = trim( (string) $json['parent'] );
			$parent      = '' === $parent_name ? null : get_term_by( 'name', $parent_name, $taxonomy );
			$parent_id   = $parent instanceof \WP_Term ? (int) $parent->term_id : 0;
			if ( '' !== $parent_name && ! $parent instanceof \WP_Term ) {
				// The rest of the change still applies; the category stays where it is.
				$warnings[] = 'The parent category was not found, so the category was not moved.';
			} elseif ( $parent_id === (int) $term->term_id || in_array( $parent_id, get_term_children( (int) $term->term_id, $taxonomy ), true ) ) {
				return self::reply( $request, array( 'error' => 'A category cannot be put inside itself.' ), 422 );
			} else {
				$args['parent'] = $parent_id;
			}
		}
		if ( array() === $args ) {
			return self::reply(
				$request,
				array(
					'term'     => self::shape( $term ),
					'warnings' => $warnings,
				),
				200
			);
		}

		$result = wp_update_term( (int) $term->term_id, $taxonomy, $args );
		if ( is_wp_error( $result ) ) {
			return self::reply( $request, array( 'error' => $result->get_error_message() ), 422 );
		}
		$fresh = get_term( (int) $result['term_id'], $taxonomy );
		return self::reply(
			$request,
			array(
				'term'     => $fresh instanceof \WP_Term ? self::shape( $fresh ) : null,
				'warnings' => $warnings,
			),
			200
		);
	}

	/**
	 * Delete a term. Its products lose it and keep everything else.
	 *
	 * Body: `name`.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function delete_term( \WP_REST_Request $request ): \WP_REST_Response {
		$start = self::start( $request, 'delete_product_terms' );
		if ( $start instanceof \WP_REST_Response ) {
			return $start;
		}
		list( $taxonomy, $term ) = $start;

		if ( 'product_cat' === $taxonomy && (int) get_option( 'default_product_cat', 0 ) === (int) $term->term_id ) {
			return self::reply( $request, array( 'error' => 'WooCommerce’s default category cannot be deleted.' ), 409 );
		}
		$result = wp_delete_term( (int) $term->term_id, $taxonomy );
		if ( is_wp_error( $result ) || true !== $result ) {
			return self::reply( $request, array( 'error' => is_wp_error( $result ) ? $result->get_error_message() : 'The term could not be deleted.' ), 422 );
		}
		return self::reply(
			$request,
			array(
				'deleted' => true,
				'term'    => self::shape( $term ),
			),
			200
		);
	}

	/**
	 * The checks every term write starts with: WooCommerce, idempotency, replay, the term, permission.
	 *
	 * @param \WP_REST_Request $request    Incoming REST request.
	 * @param string           $capability Capability the connected administrator needs.
	 * @return \WP_REST_Response|array{0: string, 1: \WP_Term, 2: array<string, mixed>}
	 */
	private static function start( \WP_REST_Request $request, string $capability ): \WP_REST_Response|array {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return new \WP_REST_Response(
				array(
					'supported' => false,
					'code'      => 'unsupported',
				),
				200
			);
		}
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}
		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}
		$taxonomy = (string) $request->get_param( 'taxonomy' );
		if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Unknown taxonomy.' ), 404 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( $capability ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot change product categories and tags.' ), 403 );
		}
		$json = $request->get_json_params();
		if ( ! is_array( $json ) ) {
			$json = array();
		}
		$name = trim( (string) ( $json['name'] ?? '' ) );
		$term = '' === $name ? false : get_term_by( 'name', $name, $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return new \WP_REST_Response( array( 'error' => 'Term not found.' ), 404 );
		}
		return array( $taxonomy, $term, $json );
	}

	/**
	 * A term as the console reads it: names as plain text.
	 *
	 * @param \WP_Term $term The term.
	 * @return array<string, mixed>
	 */
	private static function shape( \WP_Term $term ): array {
		$parent = $term->parent ? get_term( (int) $term->parent, $term->taxonomy ) : null;
		return array(
			'id'     => (int) $term->term_id,
			'name'   => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'slug'   => $term->slug,
			'parent' => $parent instanceof \WP_Term ? html_entity_decode( $parent->name, ENT_QUOTES, 'UTF-8' ) : '',
			'count'  => (int) $term->count,
		);
	}

	/**
	 * Answer and remember the answer for a repeated request with the same idempotency key.
	 *
	 * @param \WP_REST_Request     $request Incoming REST request.
	 * @param array<string, mixed> $data    Response body.
	 * @param int                  $status  HTTP status.
	 * @return \WP_REST_Response
	 */
	private static function reply( \WP_REST_Request $request, array $data, int $status ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );
		if ( $status < 300 ) {
			Welldosu_Connector_Rest::save_idempotency( $request, $response );
		}
		return $response;
	}
}
