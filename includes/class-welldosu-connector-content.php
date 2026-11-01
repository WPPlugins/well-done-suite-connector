<?php
/**
 * Content adapter.
 *
 * Exposes posts, pages, and registered custom post types to the Worker.
 *
 *   GET    /wds/v1/content         – paginated list
 *   GET    /wds/v1/content/{id}    – single item
 *   POST   /wds/v1/content         – create item
 *   PATCH  /wds/v1/content/{id}    – update item (post_type is immutable)
 *   DELETE /wds/v1/content/{id}    – move item to trash
 *
 * All endpoints require a valid HMAC signature (Welldosu_Connector_Auth).
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content adapter — exposes posts, pages, and CPTs via REST.
 */
final class Welldosu_Connector_Content {

	/** Post types excluded from the listing regardless of registration. */
	private const EXCLUDED_TYPES = array(
		'attachment',
		'revision',
		'nav_menu_item',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_global_styles',
		'wp_navigation',
	);

	/** Allowed post statuses for write operations. */
	private const ALLOWED_STATUSES = array( 'draft', 'publish', 'private', 'pending' );

	/** WP_Error codes wp_insert_post / wp_update_post emit for database failures. */
	private const DB_ERROR_CODES = array( 'db_insert_error', 'db_update_error', 'db_query_error' );

	/** Register REST routes for this adapter. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/content',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_items' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => self::collection_args(),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => self::create_args(),
				),
			)
		);

		register_rest_route(
			'wds/v1',
			'/content/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => self::id_arg(),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'update_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => array_merge( self::id_arg(), self::update_args() ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'delete_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => self::id_arg(),
				),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Read handlers
	// -------------------------------------------------------------------------

	/**
	 * Return a paginated list of content items.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		$page         = max( 1, absint( $request->get_param( 'page' ) ?? 1 ) );
		$per_page     = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?? 20 ) ) );
		$query_params = $request->get_query_params();
		$ids          = Welldosu_Connector_Ids::parse( (string) $request->get_param( 'ids' ) );
		$status       = isset( $query_params['status'] ) ? sanitize_text_field( (string) $query_params['status'] ) : 'publish';
		$type         = sanitize_key( $request->get_param( 'type' ) ?? '' );
		$search       = sanitize_text_field( $request->get_param( 'search' ) ?? '' );

		if ( is_wp_error( $ids ) ) {
			return new \WP_REST_Response( array( 'error' => $ids->get_error_message() ), 422 );
		}

		if ( array() !== $ids && ! isset( $query_params['status'] ) ) {
			$status = 'any';
		}
		if ( ! in_array( $status, self::read_post_statuses(), true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Invalid post status.' ), 400 );
		}

		$allowed_types = self::public_post_types();
		if ( '' !== $type && ! in_array( $type, $allowed_types, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Invalid post type.' ), 400 );
		}
		$post_types = '' !== $type ? array( $type ) : $allowed_types;

		$query_args = array(
			'post_type'      => $post_types,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		if ( array() !== $ids ) {
			$page                         = 1;
			$query_args['post__in']       = $ids;
			$query_args['posts_per_page'] = count( $ids );
			$query_args['paged']          = 1;
			$query_args['orderby']        = 'post__in';
			unset( $query_args['order'] );
		}

		$query = new \WP_Query( $query_args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$items[] = self::prepare_item( $post );
		}

		return new \WP_REST_Response(
			array(
				'items' => $items,
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
				'page'  => $page,
			),
			200
		);
	}

	/**
	 * Return a single content item by ID.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_item( \WP_REST_Request $request ): \WP_REST_Response {
		$id   = absint( $request->get_param( 'id' ) );
		$post = get_post( $id );

		if ( ! $post || ! in_array( $post->post_type, self::public_post_types(), true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Post not found.' ), 404 );
		}

		return new \WP_REST_Response( self::prepare_item( $post ), 200 );
	}

	// -------------------------------------------------------------------------
	// Write handlers
	// -------------------------------------------------------------------------

	/**
	 * Create a new post.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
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

		$type   = sanitize_key( $request->get_param( 'post_type' ) ?? 'post' );
		$status = sanitize_key( $request->get_param( 'post_status' ) ?? 'draft' );
		$title  = sanitize_text_field( $request->get_param( 'post_title' ) ?? '' );

		if ( '' === $title ) {
			return new \WP_REST_Response( array( 'error' => 'post_title is required.' ), 422 );
		}

		if ( ! in_array( $type, self::writable_post_types(), true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Invalid post_type.' ), 422 );
		}

		if ( ! in_array( $status, self::ALLOWED_STATUSES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Invalid post_status.' ), 422 );
		}

		$post_type_object = get_post_type_object( $type );
		if ( ! $post_type_object ) {
			return new \WP_REST_Response( array( 'error' => 'Invalid post_type.' ), 422 );
		}
		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! Welldosu_Connector_Rest::authorized_user_can( $post_type_object->cap->publish_posts ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot publish this content.' ), 403 );
		}

		$postarr = array(
			'post_type'    => $type,
			'post_status'  => $status,
			'post_title'   => $title,
			'post_content' => (string) ( $request->get_param( 'post_content' ) ?? '' ),
			'post_excerpt' => (string) ( $request->get_param( 'post_excerpt' ) ?? '' ),
		);

		$result = Welldosu_Connector_Rest::with_authorized_user(
			$post_type_object->cap->create_posts,
			static function ( int $user_id ) use ( $postarr ) {
				$postarr['post_author'] = $user_id;
				return wp_insert_post( $postarr, true );
			}
		);

		if ( is_wp_error( $result ) ) {
			$error_data  = $result->get_error_data();
			$status_code = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 422;
			if ( in_array( $result->get_error_code(), self::DB_ERROR_CODES, true ) ) {
				$status_code = 500;
			}
			return new \WP_REST_Response( array( 'error' => $result->get_error_message() ), $status_code );
		}

		$post = get_post( (int) $result );
		if ( ! $post ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve created post.' ), 500 );
		}

		$response = new \WP_REST_Response( self::prepare_item( $post ), 201 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Update an existing post.
	 *
	 * Only fields present in the request body are updated; missing fields are unchanged.
	 * Post type is immutable — it cannot be changed via PATCH.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function update_item( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}

		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}

		$id   = absint( $request->get_param( 'id' ) );
		$post = get_post( $id );

		if ( ! $post || in_array( $post->post_type, self::EXCLUDED_TYPES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Post not found.' ), 404 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_post', $id ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot edit this content.' ), 403 );
		}
		if ( ! in_array( $post->post_type, self::writable_post_types(), true ) ) {
			return new \WP_REST_Response( array( 'error' => 'This post type is read-only.' ), 403 );
		}

		$postarr = array( 'ID' => $id );

		if ( null !== $request->get_param( 'post_status' ) ) {
			$status = sanitize_key( $request->get_param( 'post_status' ) );
			if ( ! in_array( $status, self::ALLOWED_STATUSES, true ) ) {
				return new \WP_REST_Response( array( 'error' => 'Invalid post_status.' ), 422 );
			}
			$post_type_object = get_post_type_object( $post->post_type );
			if ( in_array( $status, array( 'publish', 'private' ), true ) && ( ! $post_type_object || ! Welldosu_Connector_Rest::authorized_user_can( $post_type_object->cap->publish_posts ) ) ) {
				return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot publish this content.' ), 403 );
			}
			$postarr['post_status'] = $status;
		}

		if ( null !== $request->get_param( 'post_title' ) ) {
			$title = sanitize_text_field( $request->get_param( 'post_title' ) );
			if ( '' === $title ) {
				return new \WP_REST_Response( array( 'error' => 'post_title must not be empty.' ), 422 );
			}
			$postarr['post_title'] = $title;
		}

		if ( null !== $request->get_param( 'post_content' ) ) {
			$postarr['post_content'] = (string) $request->get_param( 'post_content' );
		}

		if ( null !== $request->get_param( 'post_excerpt' ) ) {
			$postarr['post_excerpt'] = (string) $request->get_param( 'post_excerpt' );
		}

		$result = Welldosu_Connector_Rest::with_authorized_user(
			'edit_post',
			static function () use ( $postarr ) {
				return wp_update_post( $postarr, true );
			},
			$id
		);

		if ( is_wp_error( $result ) ) {
			$error_data  = $result->get_error_data();
			$status_code = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 422;
			if ( in_array( $result->get_error_code(), self::DB_ERROR_CODES, true ) ) {
				$status_code = 500;
			}
			return new \WP_REST_Response( array( 'error' => $result->get_error_message() ), $status_code );
		}

		$updated = get_post( $id );
		if ( ! $updated ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve updated post.' ), 500 );
		}

		$response = new \WP_REST_Response( self::prepare_item( $updated ), 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Move a post to trash so the operation remains recoverable.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function delete_item( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}

		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}

		$id   = absint( $request->get_param( 'id' ) );
		$post = get_post( $id );

		if ( ! $post || in_array( $post->post_type, self::EXCLUDED_TYPES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'Post not found.' ), 404 );
		}

		if ( ! in_array( $post->post_type, self::writable_post_types(), true ) ) {
			return new \WP_REST_Response( array( 'error' => 'This post type is read-only.' ), 403 );
		}
		// Core permanently deletes posts when Trash is disabled.
		if ( ! EMPTY_TRASH_DAYS ) {
			return new \WP_REST_Response( array( 'error' => 'Trash is disabled. Permanent deletion is not supported.' ), 403 );
		}

		$result = Welldosu_Connector_Rest::with_authorized_user(
			'delete_post',
			static function () use ( $id, $post ) {
				return 'trash' === $post->post_status ? $post : wp_trash_post( $id );
			},
			$id
		);
		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response( array( 'error' => $result->get_error_message() ), 403 );
		}
		if ( ! $result ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to trash post.' ), 500 );
		}

		$response = new \WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			),
			200
		);
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Build the API representation of a single post.
	 *
	 * @param \WP_Post $post The post object.
	 * @return array<string, mixed>
	 */
	private static function prepare_item( \WP_Post $post ): array {
		return array(
			'id'           => $post->ID,
			'type'         => $post->post_type,
			'status'       => $post->post_status,
			'slug'         => $post->post_name,
			'title'        => $post->post_title,
			'excerpt'      => get_the_excerpt( $post ),
			'content'      => $post->post_content,
			'date'         => $post->post_date_gmt,
			'modified'     => $post->post_modified_gmt,
			'author_id'    => (int) $post->post_author,
			'url'          => get_permalink( $post->ID ),
			'thumbnail_id' => self::nullable_int( get_post_thumbnail_id( $post->ID ) ),
			'parent_id'    => $post->post_parent > 0 ? $post->post_parent : null,
			'menu_order'   => (int) $post->menu_order,
			// Whether the post has a password, never the password itself: the console imports such posts as private.
			'has_password' => ! empty( $post->post_password ),
			'date_gmt'     => $post->post_date_gmt,
		);
	}

	/**
	 * Return $value cast to int, or null when zero.
	 *
	 * @param mixed $value Value to cast.
	 * @return int|null
	 */
	private static function nullable_int( mixed $value ): ?int {
		$int = (int) $value;
		return $int > 0 ? $int : null;
	}

	/**
	 * Return all public, non-excluded post type slugs (used by GET routes).
	 *
	 * @return string[]
	 */
	private static function public_post_types(): array {
		$all = get_post_types( array( 'public' => true ), 'names' );
		return array_values( array_diff( (array) $all, self::EXCLUDED_TYPES ) );
	}

	/**
	 * Return post type slugs allowed for write operations.
	 *
	 * Restricted to types with show_in_rest=true per CONTRACT.md §9, so the
	 * connector cannot write to types the site owner has intentionally hidden
	 * from the REST API.
	 *
	 * @return string[]
	 */
	private static function writable_post_types(): array {
		$all = get_post_types(
			array(
				'public'       => true,
				'show_in_rest' => true,
			),
			'names'
		);
		// Commerce remains read-only even when its types are public and REST-enabled.
		$commerce_types = array( 'product', 'product_variation', 'shop_order', 'shop_order_refund', 'shop_coupon' );
		if ( function_exists( 'wc_get_order_types' ) ) {
			$commerce_types = array_merge( $commerce_types, wc_get_order_types() );
		}
		return array_values( array_diff( (array) $all, self::EXCLUDED_TYPES, $commerce_types ) );
	}

	/**
	 * Build the REST route argument definitions for the collection endpoint.
	 *
	 * @return array<string, mixed>
	 */
	private static function collection_args(): array {
		return array(
			'page'     => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default'           => 20,
				'sanitize_callback' => 'absint',
			),
			'status'   => array(
				'default'           => 'publish',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'type'     => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_key',
			),
			'search'   => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'ids'      => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Return read statuses accepted by the collection endpoint.
	 *
	 * @return string[]
	 */
	private static function read_post_statuses(): array {
		return array( 'any', 'publish', 'future', 'draft', 'pending', 'private', 'trash' );
	}

	/**
	 * Build the `id` route argument definition shared by item-level routes.
	 *
	 * @return array<string, mixed>
	 */
	private static function id_arg(): array {
		return array(
			'id' => array(
				'validate_callback' => static function ( $v ) {
					return is_numeric( $v ) && (int) $v > 0; },
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Build argument definitions for the POST (create) route.
	 *
	 * @return array<string, mixed>
	 */
	private static function create_args(): array {
		return array(
			'post_type'    => array(
				'default'           => 'post',
				'sanitize_callback' => 'sanitize_key',
			),
			'post_status'  => array(
				'default'           => 'draft',
				'sanitize_callback' => 'sanitize_key',
			),
			'post_title'   => array(
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'post_content' => array(
				'default'           => '',
				'sanitize_callback' => 'wp_kses_post',
			),
			'post_excerpt' => array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
			),
		);
	}

	/**
	 * Build argument definitions for the PATCH (update) route.
	 *
	 * All fields are optional; only supplied fields are written.
	 * post_type is intentionally absent — post type is immutable after creation.
	 *
	 * @return array<string, mixed>
	 */
	private static function update_args(): array {
		return array(
			'post_status'  => array(
				'default'           => null,
				'sanitize_callback' => 'sanitize_key',
			),
			'post_title'   => array(
				'default'           => null,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'post_content' => array(
				'default'           => null,
				'sanitize_callback' => 'wp_kses_post',
			),
			'post_excerpt' => array(
				'default'           => null,
				'sanitize_callback' => 'sanitize_textarea_field',
			),
		);
	}
}
