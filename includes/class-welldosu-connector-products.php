<?php
/**
 * Products adapter (requires WooCommerce).
 *
 *   GET   /wds/v1/products           – paginated list
 *   GET   /wds/v1/products/{id}      – single product
 *   POST  /wds/v1/products           – create a draft product (or a hidden service product)
 *   PATCH /wds/v1/products/{id}      – update an existing product, images included
 *
 * Returns {supported: false, code: "unsupported"} when WooCommerce is not active.
 * Updates are limited to catalogue fields, checked against the administrator who
 * authorised pairing, and never delete a product or a variation.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products adapter — exposes WooCommerce products via REST (requires WooCommerce).
 */
final class Welldosu_Connector_Products {

	/** Product meta flagging the shop side of a console service. */
	private const SERVICE_META = '_welldosu_is_service';

	/** Attachment meta holding the address an image was copied from. */
	private const SOURCE_META = '_welldosu_source_url';

	/** Gallery images accepted in one update. */
	private const MAX_GALLERY = 20;

	/** Register REST routes for this adapter. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_items' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
				'args'                => array(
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
					'search'   => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'category' => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'wds/v1',
			'/products',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'create_item' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);

		register_rest_route(
			'wds/v1',
			'/products/(?P<id>[\d]+)',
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
					'args'                => self::id_arg(),
				),
			)
		);
	}

	/**
	 * Return a paginated list of products.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_items( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::woo_active() ) {
			return new \WP_REST_Response(
				array(
					'supported' => false,
					'code'      => 'unsupported',
				),
				200
			);
		}

		$page     = max( 1, absint( $request->get_param( 'page' ) ?? 1 ) );
		$per_page = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?? 20 ) ) );
		$status   = sanitize_text_field( $request->get_param( 'status' ) ?? 'publish' );
		$search   = sanitize_text_field( $request->get_param( 'search' ) ?? '' );
		$category = sanitize_text_field( $request->get_param( 'category' ) ?? '' );

		$args = array(
			'status'  => $status,
			'limit'   => $per_page,
			'page'    => $page,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		);

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		if ( '' !== $category ) {
			$args['category'] = array( $category );
		}

		// Use paginate=true so WooCommerce returns a count without a full scan.
		$paginated = wc_get_products( array_merge( $args, array( 'paginate' => true ) ) );
		$products  = isset( $paginated->products ) ? $paginated->products : array();
		$total     = isset( $paginated->total ) ? (int) $paginated->total : 0;
		$pages     = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

		$items = array();
		foreach ( $products as $product ) {
			if ( $product instanceof \WC_Product ) {
				$items[] = self::prepare_item( $product );
			}
		}

		return new \WP_REST_Response(
			array(
				'items' => $items,
				'total' => $total,
				'pages' => $pages,
				'page'  => $page,
			),
			200
		);
	}

	/**
	 * Return a single product by ID.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function get_item( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::woo_active() ) {
			return new \WP_REST_Response(
				array(
					'supported' => false,
					'code'      => 'unsupported',
				),
				200
			);
		}

		$id      = absint( $request->get_param( 'id' ) );
		$product = wc_get_product( $id );

		if ( ! $product ) {
			return new \WP_REST_Response( array( 'error' => 'Product not found.' ), 404 );
		}

		return new \WP_REST_Response( self::prepare_item( $product ), 200 );
	}

	/**
	 * Update catalogue fields on an existing product.
	 *
	 * Only keys present in the JSON body are written. The product is not deleted,
	 * its type is not changed, and variations that are absent from the body are left
	 * in place. Publishing requires the authorising administrator to be allowed to
	 * publish products.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function update_item( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::woo_active() ) {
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

		$id      = absint( $request->get_param( 'id' ) );
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return new \WP_REST_Response( array( 'error' => 'Product not found.' ), 404 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_product', $id ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot edit this product.' ), 403 );
		}

		$json = $request->get_json_params();
		if ( ! is_array( $json ) ) {
			$json = array();
		}

		if ( array_key_exists( 'status', $json ) ) {
			$status = sanitize_key( (string) $json['status'] );
			if ( ! in_array( $status, array( 'draft', 'publish', 'private', 'pending' ), true ) ) {
				return new \WP_REST_Response( array( 'error' => 'Invalid product status.' ), 422 );
			}
			if ( in_array( $status, array( 'publish', 'private' ), true ) && ! Welldosu_Connector_Rest::authorized_user_can( 'publish_products' ) ) {
				return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot publish products.' ), 403 );
			}
			$product->set_status( $status );
		}

		if ( array_key_exists( 'name', $json ) ) {
			$name = sanitize_text_field( (string) $json['name'] );
			if ( '' === $name ) {
				return new \WP_REST_Response( array( 'error' => 'Product name must not be empty.' ), 422 );
			}
			$product->set_name( $name );
		}
		if ( array_key_exists( 'sku', $json ) ) {
			$product->set_sku( sanitize_text_field( (string) $json['sku'] ) );
		}
		if ( array_key_exists( 'description', $json ) ) {
			$product->set_description( wp_kses_post( (string) $json['description'] ) );
		}
		if ( array_key_exists( 'short_description', $json ) ) {
			$product->set_short_description( wp_kses_post( (string) $json['short_description'] ) );
		}
		if ( array_key_exists( 'regular_price', $json ) ) {
			$product->set_regular_price( wc_format_decimal( (string) $json['regular_price'] ) );
		}
		if ( array_key_exists( 'sale_price', $json ) ) {
			$sale = (string) $json['sale_price'];
			$product->set_sale_price( '' === $sale ? '' : wc_format_decimal( $sale ) );
		}
		if ( array_key_exists( 'weight', $json ) ) {
			$product->set_weight( wc_format_decimal( (string) $json['weight'] ) );
		}
		if ( array_key_exists( 'manage_stock', $json ) ) {
			$product->set_manage_stock( (bool) $json['manage_stock'] );
		}
		if ( array_key_exists( 'stock_quantity', $json ) && '' !== (string) $json['stock_quantity'] && null !== $json['stock_quantity'] ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $json['stock_quantity'] );
		}
		if ( array_key_exists( 'stock_status', $json ) ) {
			$stock_status = sanitize_key( (string) $json['stock_status'] );
			if ( in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				$product->set_stock_status( $stock_status );
			}
		}
		if ( ! empty( $json['is_service'] ) ) {
			self::mark_as_service( $product );
		}
		$image_error = self::apply_images( $product, $json );
		if ( is_wp_error( $image_error ) ) {
			return new \WP_REST_Response( array( 'error' => $image_error->get_error_message() ), 422 );
		}

		$saved = Welldosu_Connector_Rest::with_authorized_user(
			'edit_product',
			static function () use ( $product ) {
				try {
					return $product->save();
				} catch ( \Exception $exception ) {
					return new \WP_Error( 'welldosu_product_save', $exception->getMessage() );
				}
			},
			$id
		);
		if ( is_wp_error( $saved ) ) {
			return new \WP_REST_Response( array( 'error' => $saved->get_error_message() ), 422 );
		}

		if ( self::is_service( $product ) ) {
			self::hide_from_storefront( $id );
		} else {
			if ( array_key_exists( 'categories', $json ) ) {
				self::assign_named_terms( $id, 'product_cat', (string) $json['categories'] );
			}
			if ( array_key_exists( 'tags', $json ) ) {
				self::assign_named_terms( $id, 'product_tag', (string) $json['tags'] );
			}
		}
		if ( array_key_exists( 'variations', $json ) && is_array( $json['variations'] ) ) {
			$variation_error = self::update_variations( $id, $json['variations'] );
			if ( is_wp_error( $variation_error ) ) {
				return new \WP_REST_Response( array( 'error' => $variation_error->get_error_message() ), 422 );
			}
		}

		$fresh = wc_get_product( $id );
		if ( ! $fresh ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve updated product.' ), 500 );
		}

		$response = new \WP_REST_Response( self::prepare_item( $fresh ), 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Update child variations that belong to this product. Variations not listed are kept.
	 *
	 * @param int               $parent_id  Parent product ID.
	 * @param array<int, mixed> $variations Submitted variation rows.
	 * @return true|\WP_Error
	 */
	private static function update_variations( int $parent_id, array $variations ) {
		foreach ( $variations as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$variation_id = absint( $row['id'] ?? 0 );
			if ( 0 === $variation_id ) {
				continue;
			}
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || 'variation' !== $variation->get_type() || (int) $variation->get_parent_id() !== $parent_id ) {
				return new \WP_Error( 'welldosu_variation', __( 'A variation in this update does not belong to the product.', 'well-done-suite-connector' ) );
			}
			if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_product', $variation_id ) ) {
				return new \WP_Error( 'welldosu_variation_cap', __( 'The user who connected this site cannot edit a variation.', 'well-done-suite-connector' ) );
			}
			if ( array_key_exists( 'sku', $row ) ) {
				$variation->set_sku( sanitize_text_field( (string) $row['sku'] ) );
			}
			if ( array_key_exists( 'regular_price', $row ) ) {
				$variation->set_regular_price( wc_format_decimal( (string) $row['regular_price'] ) );
			}
			if ( array_key_exists( 'sale_price', $row ) ) {
				$sale = (string) $row['sale_price'];
				$variation->set_sale_price( '' === $sale ? '' : wc_format_decimal( $sale ) );
			}
			if ( array_key_exists( 'stock_quantity', $row ) ) {
				$variation->set_manage_stock( true );
				$variation->set_stock_quantity( (int) $row['stock_quantity'] );
			}
			if ( array_key_exists( 'enabled', $row ) ) {
				$variation->set_status( $row['enabled'] ? 'publish' : 'private' );
			}
			$variation->save();
		}
		return true;
	}

	/**
	 * Turn a product into the shop side of a console service: virtual, and hidden from the
	 * storefront so it is only bought through a quote or a booking.
	 *
	 * @param \WC_Product $product Product to change; saved by the caller.
	 */
	private static function mark_as_service( \WC_Product $product ): void {
		$product->set_virtual( true );
		$product->set_catalog_visibility( 'hidden' );
		$product->update_meta_data( self::SERVICE_META, '1' );
	}

	/**
	 * Whether a product stands for a console service rather than something the shop lists.
	 *
	 * @param \WC_Product $product Product to check.
	 */
	private static function is_service( \WC_Product $product ): bool {
		return '1' === (string) $product->get_meta( self::SERVICE_META, true );
	}

	/**
	 * Keep a service product out of shop categories and tags, where a storefront would list it.
	 *
	 * @param int $product_id Product ID.
	 */
	private static function hide_from_storefront( int $product_id ): void {
		wp_set_object_terms( $product_id, array(), 'product_cat' );
		wp_set_object_terms( $product_id, array(), 'product_tag' );
	}

	/**
	 * Set the main image and gallery from the addresses the console sends.
	 *
	 * An empty `image` removes the main image; `gallery` replaces the whole gallery. Keys that
	 * are absent leave the product's images as they are.
	 *
	 * @param \WC_Product          $product Product to change; saved by the caller.
	 * @param array<string, mixed> $json    Request body.
	 * @return true|\WP_Error
	 */
	private static function apply_images( \WC_Product $product, array $json ) {
		if ( array_key_exists( 'image', $json ) ) {
			$url = trim( (string) $json['image'] );
			if ( '' === $url ) {
				$product->set_image_id( 0 );
			} else {
				$image_id = self::attachment_for_url( $url, $product->get_id() );
				if ( is_wp_error( $image_id ) ) {
					return $image_id;
				}
				$product->set_image_id( $image_id );
			}
		}
		if ( array_key_exists( 'gallery', $json ) && is_array( $json['gallery'] ) ) {
			$ids = array();
			foreach ( array_slice( $json['gallery'], 0, self::MAX_GALLERY ) as $entry ) {
				$url = trim( (string) $entry );
				if ( '' === $url ) {
					continue;
				}
				$image_id = self::attachment_for_url( $url, $product->get_id() );
				if ( is_wp_error( $image_id ) ) {
					return $image_id;
				}
				$ids[] = $image_id;
			}
			$product->set_gallery_image_ids( array_values( array_unique( $ids ) ) );
		}
		return true;
	}

	/**
	 * Find the media library item for an image address, copying it into the library first when
	 * it lives elsewhere. A copied image remembers where it came from, so sending the same
	 * address again reuses it instead of copying it twice.
	 *
	 * @param string $url        Image address.
	 * @param int    $product_id Product the copied image is attached to.
	 * @return int|\WP_Error Attachment ID.
	 */
	private static function attachment_for_url( string $url, int $product_id ) {
		$url = esc_url_raw( $url );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new \WP_Error( 'welldosu_image_url', __( 'An image address is not valid.', 'well-done-suite-connector' ) );
		}
		$local = attachment_url_to_postid( $url );
		if ( 0 === $local ) {
			// A resized copy (photo-300x300.jpg) is the same library item as the original file.
			$original = (string) preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $url );
			$local    = $original !== $url ? attachment_url_to_postid( $original ) : 0;
		}
		if ( $local > 0 ) {
			return $local;
		}
		$copied = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed lookup per image, only when the address is not a local file.
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			)
		);
		if ( ! empty( $copied ) ) {
			return (int) $copied[0];
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$image_id = Welldosu_Connector_Rest::with_authorized_user(
			'upload_files',
			static function ( int $user_id ) use ( $url, $product_id ) {
				$copied_id = media_sideload_image( $url, $product_id, null, 'id' );
				if ( ! is_wp_error( $copied_id ) ) {
					wp_update_post(
						array(
							'ID'          => (int) $copied_id,
							'post_author' => $user_id,
						)
					);
				}
				return $copied_id;
			}
		);
		if ( is_wp_error( $image_id ) ) {
			return new \WP_Error(
				'welldosu_image_copy',
				/* translators: %s: reason the image could not be copied. */
				sprintf( __( 'An image could not be copied to the shop: %s', 'well-done-suite-connector' ), $image_id->get_error_message() )
			);
		}
		update_post_meta( (int) $image_id, self::SOURCE_META, $url );
		return (int) $image_id;
	}

	/**
	 * Replace a product's terms in one taxonomy with the named list.
	 *
	 * Existing terms are reused. A missing name is created only when the authorising
	 * administrator can manage product terms. An empty list clears the taxonomy.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   product_cat or product_tag.
	 * @param string $csv        Comma-separated term names.
	 */
	private static function assign_named_terms( int $product_id, string $taxonomy, string $csv ): void {
		$names = array_values(
			array_filter(
				array_map( 'trim', explode( ',', $csv ) ),
				static function ( $name ) {
					return '' !== $name;
				}
			)
		);
		$ids   = array();
		foreach ( $names as $name ) {
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			if ( ! Welldosu_Connector_Rest::authorized_user_can( 'manage_product_terms' ) ) {
				continue;
			}
			$created = wp_insert_term( $name, $taxonomy );
			if ( ! is_wp_error( $created ) && isset( $created['term_id'] ) ) {
				$ids[] = (int) $created['term_id'];
			}
		}
		wp_set_object_terms( $product_id, $ids, $taxonomy );
	}

	/**
	 * Argument definition for the product ID.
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

	// -------------------------------------------------------------------------

	/** Return true when WooCommerce is active. */
	private static function woo_active(): bool {
		return function_exists( 'wc_get_products' ) && class_exists( '\WC_Product' );
	}

	/**
	 * Build the API representation of a single product.
	 *
	 * @param \WC_Product $product The product object.
	 * @return array<string, mixed>
	 */
	private static function prepare_item( \WC_Product $product ): array {
		return array(
			'id'                => $product->get_id(),
			'type'              => $product->get_type(),
			'status'            => $product->get_status(),
			'slug'              => $product->get_slug(),
			'name'              => $product->get_name(),
			'description'       => $product->get_description(),
			'short_description' => $product->get_short_description(),
			'sku'               => $product->get_sku(),
			'price'             => $product->get_price(),
			'regular_price'     => $product->get_regular_price(),
			'sale_price'        => $product->get_sale_price(),
			'on_sale'           => $product->is_on_sale(),
			'stock_status'      => $product->get_stock_status(),
			'stock_quantity'    => $product->get_stock_quantity(),
			'manage_stock'      => $product->get_manage_stock(),
			'weight'            => $product->get_weight(),
			'categories'        => wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) ),
			'tags'              => wp_get_post_terms( $product->get_id(), 'product_tag', array( 'fields' => 'names' ) ),
			'images'            => self::product_images( $product ),
			'image_sync'        => true,
			'is_service'        => self::is_service( $product ),
			'url'               => get_permalink( $product->get_id() ),
			'date_created'      => $product->get_date_created() ? $product->get_date_created()->date( 'Y-m-d H:i:s' ) : null,
			'date_modified'     => $product->get_date_modified() ? $product->get_date_modified()->date( 'Y-m-d H:i:s' ) : null,
			'variations'        => self::variation_rows( $product ),
		);
	}

	/**
	 * Child variations, shaped for the console quick editor.
	 *
	 * @param \WC_Product $product Parent product.
	 * @return array<int, array<string, mixed>>
	 */
	private static function variation_rows( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$rows = array();
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child ) {
				continue;
			}
			$rows[] = array(
				'id'             => $child->get_id(),
				'name'           => $child->get_name(),
				'sku'            => $child->get_sku(),
				'regular_price'  => $child->get_regular_price(),
				'sale_price'     => $child->get_sale_price(),
				'stock_quantity' => $child->get_stock_quantity(),
				'enabled'        => 'publish' === $child->get_status(),
			);
		}
		return $rows;
	}

	/**
	 * Return the main image then the gallery. `url` is the shop thumbnail, `full` the original
	 * file, and `source` the address an image was copied from (empty for images added in the shop).
	 *
	 * @param \WC_Product $product The product object.
	 * @return array<int, array<string, mixed>>
	 */
	private static function product_images( \WC_Product $product ): array {
		$images    = array();
		$image_ids = array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() );

		foreach ( array_filter( $image_ids ) as $img_id ) {
			$src = wp_get_attachment_image_src( $img_id, 'woocommerce_thumbnail' );
			if ( $src ) {
				$images[] = array(
					'id'     => (int) $img_id,
					'url'    => $src[0],
					'full'   => (string) wp_get_attachment_url( $img_id ),
					'source' => (string) get_post_meta( $img_id, self::SOURCE_META, true ),
					'alt'    => get_post_meta( $img_id, '_wp_attachment_image_alt', true ),
				);
			}
		}

		return $images;
	}

	/**
	 * Create a simple product from the console, always as a draft. With `is_service` it is the
	 * shop side of a console service: virtual and hidden from the storefront.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function create_item( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! self::woo_active() || ! class_exists( 'WC_Product_Simple' ) ) {
			return new \WP_REST_Response( array( 'supported' => false ), 200 );
		}
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}
		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_products' ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot create products.' ), 403 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$product = new \WC_Product_Simple();
		$product->set_name( sanitize_text_field( (string) ( $body['name'] ?? 'Product' ) ) );
		if ( isset( $body['sku'] ) ) {
			$product->set_sku( sanitize_text_field( (string) $body['sku'] ) );
		}
		if ( isset( $body['regular_price'] ) ) {
			$product->set_regular_price( wc_format_decimal( (string) $body['regular_price'] ) );
		}
		if ( ! empty( $body['is_service'] ) ) {
			self::mark_as_service( $product );
		}
		$product->set_status( 'draft' );
		try {
			$product->save();
		} catch ( \Exception $exception ) {
			return new \WP_REST_Response( array( 'error' => $exception->getMessage() ), 422 );
		}
		if ( self::is_service( $product ) ) {
			self::hide_from_storefront( $product->get_id() );
		}
		$response = new \WP_REST_Response( self::prepare_item( $product ), 201 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}
}
