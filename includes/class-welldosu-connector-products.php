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

	/** Cross-sells, upsells or bundle members accepted in one update. */
	private const MAX_RELATED = 50;

	/** Attributes accepted in one update. */
	private const MAX_ATTRIBUTES = 40;

	/**
	 * Names of shared attributes used in this request, by taxonomy. WooCommerce caches attribute
	 * names for the request, so one created here would otherwise read back as its taxonomy.
	 *
	 * @var array<string, string>
	 */
	private static array $attribute_labels = array();

	/**
	 * Variation rows from `_product_attributes` taken before a specification write, so a save that
	 * rebuilds that meta cannot drop an attribute a variation still points at.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $preserve_variation_meta = array();

	/**
	 * Product the remembered variation rows belong to.
	 *
	 * @var int
	 */
	private static int $preserve_variation_product = 0;

	/** Bundle members as JSON product_id/quantity rows, read by the Well Done Suite storefront. */
	private const BUNDLE_META = '_wds_bundle_members';

	/** Percentage off when the whole bundle is in the basket. */
	private const DISCOUNT_META = '_wds_bundle_discount_percent';

	/** The connector's own SEO fields: read back, and printed when no SEO plugin is active. */
	private const SEO_META = array(
		'seo_title'       => '_welldosu_seo_title',
		'seo_description' => '_welldosu_seo_description',
	);

	/** The fields Yoast SEO, Rank Math and SEOPress read, written only while that plugin is active. */
	private const SEO_PLUGIN_META = array(
		'yoast'     => array(
			'seo_title'       => '_yoast_wpseo_title',
			'seo_description' => '_yoast_wpseo_metadesc',
		),
		'rank_math' => array(
			'seo_title'       => 'rank_math_title',
			'seo_description' => 'rank_math_description',
		),
		'seopress'  => array(
			'seo_title'       => '_seopress_titles_title',
			'seo_description' => '_seopress_titles_desc',
		),
	);

	/** Print the console's SEO title and description on product pages when no SEO plugin does. */
	public static function register(): void {
		add_filter( 'pre_get_document_title', array( self::class, 'document_title' ), 20 );
		add_action( 'wp_head', array( self::class, 'meta_description' ), 1 );
	}

	/** Whether an SEO plugin that prints its own title and description is active. */
	private static function seo_plugin_active(): bool {
		return (bool) self::active_seo_plugins() || defined( 'AIOSEO_VERSION' );
	}

	/**
	 * The SEO plugins the connector writes for that are active on this site.
	 *
	 * @return array<int, string> Keys of SEO_PLUGIN_META.
	 */
	private static function active_seo_plugins(): array {
		$active = array(
			'yoast'     => defined( 'WPSEO_VERSION' ),
			'rank_math' => class_exists( 'RankMath' ),
			'seopress'  => defined( 'SEOPRESS_VERSION' ),
		);
		return array_keys( array_filter( $active ) );
	}

	/**
	 * Meta keys for one SEO field: the connector's own, then those of the active SEO plugins.
	 *
	 * @param string $key seo_title or seo_description.
	 * @return array<int, string>
	 */
	private static function seo_meta_keys( string $key ): array {
		$keys = array( self::SEO_META[ $key ] );
		foreach ( self::active_seo_plugins() as $plugin ) {
			$keys[] = self::SEO_PLUGIN_META[ $plugin ][ $key ];
		}
		return $keys;
	}

	/**
	 * The product's SEO title, when the console set one and no SEO plugin handles titles.
	 *
	 * @param string $title Title chosen so far.
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( self::seo_plugin_active() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return $title;
		}
		$own = (string) get_post_meta( (int) get_queried_object_id(), self::SEO_META['seo_title'], true );
		return '' !== $own ? $own : $title;
	}

	/** The product's meta description, when the console set one and no SEO plugin prints one. */
	public static function meta_description(): void {
		if ( self::seo_plugin_active() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$own = (string) get_post_meta( (int) get_queried_object_id(), self::SEO_META['seo_description'], true );
		if ( '' !== $own ) {
			printf( "<meta name=\"description\" content=\"%s\" />\n", esc_attr( $own ) );
		}
	}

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
		$warnings = array();
		if ( array_key_exists( 'sku', $json ) ) {
			$sku_warning = self::assign_sku( $product, sanitize_text_field( (string) $json['sku'] ) );
			if ( null !== $sku_warning ) {
				$warnings[] = $sku_warning;
			}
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
		$unknown = array();
		if ( array_key_exists( 'cross_sell_skus', $json ) ) {
			$product->set_cross_sell_ids( self::ids_for_skus( $json['cross_sell_skus'], $id, $unknown ) );
		}
		if ( array_key_exists( 'upsell_skus', $json ) ) {
			$product->set_upsell_ids( self::ids_for_skus( $json['upsell_skus'], $id, $unknown ) );
		}
		if ( array_key_exists( 'attributes', $json ) && is_array( $json['attributes'] ) ) {
			$attribute_error = self::apply_attributes( $product, $json['attributes'], $warnings );
			if ( is_wp_error( $attribute_error ) ) {
				return new \WP_REST_Response( array( 'error' => $attribute_error->get_error_message() ), 422 );
			}
		}
		if ( array_key_exists( 'bundle', $json ) ) {
			self::apply_bundle( $product, $json['bundle'], $unknown );
		}
		self::apply_seo( $product, $json );

		$saved = Welldosu_Connector_Rest::with_authorized_user(
			'edit_product',
			static function () use ( $product ) {
				try {
					return $product->save();
				} catch ( \Throwable $exception ) {
					return new \WP_Error( 'welldosu_product_save', $exception->getMessage() );
				}
			},
			$id
		);
		if ( is_wp_error( $saved ) ) {
			return new \WP_REST_Response( array( 'error' => $saved->get_error_message() ), 422 );
		}
		if ( array_key_exists( 'attributes', $json ) && is_array( $json['attributes'] ) ) {
			self::restore_variation_attribute_meta( $id );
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
			$variation_error = self::update_variations( $id, $json['variations'], $warnings );
			if ( is_wp_error( $variation_error ) ) {
				return new \WP_REST_Response( array( 'error' => $variation_error->get_error_message() ), 422 );
			}
		}
		if ( array_key_exists( 'image_alts', $json ) && is_array( $json['image_alts'] ) ) {
			self::apply_image_alts( $json['image_alts'] );
		}

		$fresh = wc_get_product( $id );
		if ( ! $fresh ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve updated product.' ), 500 );
		}

		$item = self::prepare_item( $fresh );
		if ( $unknown ) {
			$item['unknown_skus'] = array_values( array_unique( $unknown ) );
		}
		if ( $warnings ) {
			$item['warnings'] = array_values( array_unique( $warnings ) );
		}
		$response = new \WP_REST_Response( $item, 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Update child variations that belong to this product. Variations not listed are kept.
	 *
	 * @param int                $parent_id  Parent product ID.
	 * @param array<int, mixed>  $variations Submitted variation rows.
	 * @param array<int, string> $warnings   Messages for fields that were left unchanged.
	 * @return true|\WP_Error
	 */
	private static function update_variations( int $parent_id, array $variations, array &$warnings ) {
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
				$sku_warning = self::assign_sku( $variation, sanitize_text_field( (string) $row['sku'] ) );
				if ( null !== $sku_warning ) {
					$warnings[] = $sku_warning;
				}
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
			try {
				$variation->save();
			} catch ( \Throwable $exception ) {
				$warnings[] = $exception->getMessage();
			}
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
	 * The media library item already holding an image address: the file itself, a resized copy of
	 * it, or an image copied from that address before. 0 when there is none; nothing is copied.
	 *
	 * @param string $url Image address.
	 */
	private static function existing_attachment( string $url ): int {
		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return 0;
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
		return empty( $copied ) ? 0 : (int) $copied[0];
	}

	/**
	 * Set alt text on the product's images, keyed by the address the console knows each image by.
	 * Addresses that are not in the media library are skipped.
	 *
	 * @param array<string, mixed> $alts Image address => alt text.
	 */
	private static function apply_image_alts( array $alts ): void {
		foreach ( array_slice( $alts, 0, self::MAX_GALLERY + 1, true ) as $url => $alt ) {
			$image_id = self::existing_attachment( (string) $url );
			if ( $image_id > 0 && Welldosu_Connector_Rest::authorized_user_can( 'edit_post', $image_id ) ) {
				update_post_meta( $image_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $alt ) );
			}
		}
	}

	/**
	 * Product IDs for a list of SKUs. SKUs with no product are added to `$unknown`.
	 *
	 * @param mixed              $skus    Submitted SKUs.
	 * @param int                $self_id The product being edited, never linked to itself.
	 * @param array<int, string> $unknown SKUs that matched nothing.
	 * @return array<int, int>
	 */
	private static function ids_for_skus( $skus, int $self_id, array &$unknown ): array {
		$ids = array();
		foreach ( array_slice( is_array( $skus ) ? $skus : array(), 0, self::MAX_RELATED ) as $sku ) {
			$sku = sanitize_text_field( (string) $sku );
			if ( '' === $sku ) {
				continue;
			}
			$found = (int) wc_get_product_id_by_sku( $sku );
			if ( 0 === $found ) {
				$unknown[] = $sku;
			} elseif ( $found !== $self_id ) {
				$ids[] = $found;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * SKUs of the given products, skipping products without one.
	 *
	 * @param array<int, int> $ids Product IDs.
	 * @return array<int, string>
	 */
	private static function skus_for_ids( array $ids ): array {
		$skus = array();
		foreach ( $ids as $product_id ) {
			$sku = (string) get_post_meta( (int) $product_id, '_sku', true );
			if ( '' !== $sku ) {
				$skus[] = $sku;
			}
		}
		return $skus;
	}

	/**
	 * Set a SKU without letting WooCommerce's duplicate-SKU exception become a critical error.
	 * A variable product's parent SKU often matches one of its variations; leaving the SKU as it
	 * was lets the rest of the update, including the specification, still save.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $sku     Requested SKU.
	 * @return string|null Warning when the SKU was left unchanged.
	 */
	private static function assign_sku( \WC_Product $product, string $sku ): ?string {
		try {
			$product->set_sku( $sku );
			return null;
		} catch ( \Throwable $exception ) {
			return $exception->getMessage();
		}
	}

	/**
	 * Which existing attributes a specification write must not replace, and which submitted rows
	 * collide with them. Keys are already slugs (`sanitize_title` of the name, or the `pa_*` taxonomy).
	 *
	 * @param array<int, array{key: string, name: string, variation: bool}> $existing   Attributes on the product.
	 * @param array<int, array{key: string, taxonomy: string}>              $submitted  Rows about to be written.
	 * @param array<int, string>                                            $referenced Slugs child variations already use.
	 * @return array{protect: array<int, string>, skip: array<int, int>}
	 */
	public static function plan_attribute_merge( array $existing, array $submitted, array $referenced ): array {
		$protect    = array();
		$blocked    = array();
		$referenced = array_fill_keys( $referenced, true );
		foreach ( $existing as $attribute ) {
			$key  = (string) ( $attribute['key'] ?? '' );
			$name = (string) ( $attribute['name'] ?? '' );
			$used = ! empty( $attribute['variation'] ) || isset( $referenced[ $key ] ) || ( '' !== $name && isset( $referenced[ $name ] ) );
			if ( ! $used || '' === $key ) {
				continue;
			}
			$protect[]       = $key;
			$blocked[ $key ] = true;
			if ( '' !== $name ) {
				$blocked[ $name ] = true;
			}
		}
		$skip = array();
		foreach ( $submitted as $index => $row ) {
			$key      = (string) ( $row['key'] ?? '' );
			$taxonomy = (string) ( $row['taxonomy'] ?? '' );
			if ( ( '' !== $key && isset( $blocked[ $key ] ) ) || ( '' !== $taxonomy && isset( $blocked[ $taxonomy ] ) ) ) {
				$skip[] = (int) $index;
			}
		}
		return array(
			'protect' => $protect,
			'skip'    => $skip,
		);
	}

	/**
	 * Replace the product's non-variation attributes with the submitted list. Filter rows become
	 * shared WooCommerce attributes; the rest stay on this product only. An attribute that makes
	 * variations — or that any child variation already references — is copied through unchanged,
	 * and a submitted row that would land on the same key is ignored.
	 *
	 * WooCommerce's `set_attributes()` nulls every current key that is not supplied again, then
	 * deletes the terms of a nulled taxonomy. Supplying the variation attributes again is what
	 * stops that from clearing the terms a variation is built from.
	 *
	 * @param \WC_Product        $product  Product to change; saved by the caller.
	 * @param array<int, mixed>  $rows     Submitted rows.
	 * @param array<int, string> $warnings Messages for rows that were not written.
	 * @return true|\WP_Error
	 */
	private static function apply_attributes( \WC_Product $product, array $rows, array &$warnings ) {
		self::remember_variation_attribute_meta( $product->get_id() );
		$referenced = self::variation_attribute_keys( $product );
		$existing   = array();
		$protected  = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}
			$existing[] = array(
				'key'       => sanitize_title( $attribute->get_name() ),
				'name'      => $attribute->get_name(),
				'variation' => $attribute->get_variation(),
			);
		}
		$prepared = array();
		$offset   = 0;
		foreach ( array_slice( $rows, 0, self::MAX_ATTRIBUTES ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			if ( '' === $name || '' === sanitize_title( $name ) ) {
				continue;
			}
			$values = array();
			foreach ( is_array( $row['values'] ?? null ) ? $row['values'] : array() as $value ) {
				$value = sanitize_text_field( (string) $value );
				if ( '' !== $value ) {
					$values[] = $value;
				}
			}
			if ( ! $values ) {
				continue;
			}
			$filter     = ! empty( $row['filter'] );
			$taxonomy   = $filter ? self::predict_attribute_taxonomy( $name ) : '';
			$prepared[] = array(
				'index'    => $offset,
				'name'     => $name,
				'values'   => $values,
				'filter'   => $filter,
				'key'      => $filter ? $taxonomy : sanitize_title( $name ),
				'taxonomy' => $taxonomy,
			);
			++$offset;
		}
		$plan = self::plan_attribute_merge( $existing, $prepared, $referenced );
		$skip = array_fill_keys( $plan['skip'], true );
		foreach ( $product->get_attributes() as $attribute ) {
			if ( $attribute instanceof \WC_Product_Attribute && in_array( sanitize_title( $attribute->get_name() ), $plan['protect'], true ) ) {
				$protected[ sanitize_title( $attribute->get_name() ) ] = $attribute;
			}
		}

		$specs    = array();
		$position = count( $protected );
		foreach ( $prepared as $row ) {
			if ( isset( $skip[ $row['index'] ] ) ) {
				$current = $protected[ $row['key'] ] ?? ( '' !== $row['taxonomy'] ? ( $protected[ sanitize_title( $row['taxonomy'] ) ] ?? null ) : null );
				if ( ! $current instanceof \WC_Product_Attribute || ! self::same_attribute_values( $row['values'], self::attribute_value_labels( $current ) ) ) {
					$warnings[] = sprintf(
						/* translators: %s: attribute name. */
						__( 'The attribute "%s" was left unchanged because this product\'s variations are built from it.', 'well-done-suite-connector' ),
						$row['name']
					);
				}
				continue;
			}
			$attribute = new \WC_Product_Attribute();
			$attribute->set_position( $position );
			$attribute->set_visible( true );
			$attribute->set_variation( false );
			if ( $row['filter'] ) {
				$taxonomy = self::attribute_taxonomy( $row['name'] );
				if ( is_wp_error( $taxonomy ) ) {
					if ( 'welldosu_attribute_cap' === $taxonomy->get_error_code() ) {
						return $taxonomy;
					}
					$warnings[] = $taxonomy->get_error_message();
					continue;
				}
				if ( isset( $protected[ $taxonomy['name'] ] ) || isset( $protected[ sanitize_title( $taxonomy['name'] ) ] ) ) {
					continue;
				}
				$terms = self::attribute_terms( $taxonomy['name'], $row['values'] );
				if ( ! $terms ) {
					$warnings[] = sprintf(
						/* translators: %s: attribute name. */
						__( 'The attribute "%s" was not added because its values could not be saved.', 'well-done-suite-connector' ),
						$row['name']
					);
					continue;
				}
				$attribute->set_id( $taxonomy['id'] );
				$attribute->set_name( $taxonomy['name'] );
				$attribute->set_options( array_values( array_map( 'absint', $terms ) ) );
				$key = sanitize_title( $taxonomy['name'] );
			} else {
				$key = sanitize_title( $row['name'] );
				if ( isset( $protected[ $key ] ) ) {
					continue;
				}
				$attribute->set_id( 0 );
				$attribute->set_name( $row['name'] );
				$attribute->set_options( array_values( array_map( 'strval', $row['values'] ) ) );
			}
			$specs[ $key ] = $attribute;
			++$position;
		}
		// Protected attributes go last: set_attributes() keeps the last object for a shared key.
		$product->set_attributes( array_merge( array_values( $specs ), array_values( $protected ) ) );
		return true;
	}

	/**
	 * Whether a submitted value list says the same as the one the shop holds, ignoring order and case.
	 *
	 * @param array<int, string> $submitted Values from the console.
	 * @param array<int, string> $current   Values on the product now.
	 */
	public static function same_attribute_values( array $submitted, array $current ): bool {
		$normalise = static function ( array $values ): array {
			$values = array_values( array_unique( array_map( static fn( $value ) => strtolower( trim( (string) $value ) ), $values ) ) );
			sort( $values );
			return $values;
		};
		return $normalise( $submitted ) === $normalise( $current );
	}

	/**
	 * The value labels of a product attribute, as the console would send them.
	 *
	 * @param \WC_Product_Attribute $attribute Attribute on the product.
	 * @return array<int, string>
	 */
	private static function attribute_value_labels( \WC_Product_Attribute $attribute ): array {
		if ( ! $attribute->is_taxonomy() ) {
			return array_map( 'strval', $attribute->get_options() );
		}
		$labels = array();
		$terms  = $attribute->get_terms();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$labels[] = (string) $term->name;
		}
		return $labels;
	}

	/**
	 * Slugs of attributes child variations already store (`attribute_pa_size` → `pa_size`).
	 *
	 * @param \WC_Product $product Parent product.
	 * @return array<int, string>
	 */
	private static function variation_attribute_keys( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		$keys = array();
		foreach ( $product->get_children() as $child_id ) {
			foreach ( get_post_meta( (int) $child_id ) as $meta_key => $values ) {
				$meta_key = (string) $meta_key;
				if ( 0 !== strpos( $meta_key, 'attribute_' ) ) {
					continue;
				}
				$value = is_array( $values ) ? (string) ( $values[0] ?? '' ) : (string) $values;
				if ( '' === $value ) {
					continue;
				}
				$keys[] = substr( $meta_key, strlen( 'attribute_' ) );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Remember variation rows before they can be rewritten.
	 *
	 * @param int $product_id Parent product.
	 */
	private static function remember_variation_attribute_meta( int $product_id ): void {
		self::$preserve_variation_meta    = array();
		self::$preserve_variation_product = $product_id;
		$raw                              = get_post_meta( $product_id, '_product_attributes', true );
		if ( ! is_array( $raw ) ) {
			return;
		}
		foreach ( $raw as $key => $row ) {
			if ( is_array( $row ) && ! empty( $row['is_variation'] ) ) {
				self::$preserve_variation_meta[ (string) $key ] = $row;
			}
		}
	}

	/**
	 * Put variation attribute rows back if the save dropped them or cleared the variation flag.
	 * Terms belonging to those taxonomies are not touched here; the attribute object that was
	 * passed through `set_attributes()` writes them.
	 *
	 * @param int $product_id Parent product.
	 */
	private static function restore_variation_attribute_meta( int $product_id ): void {
		if ( ! self::$preserve_variation_meta || self::$preserve_variation_product !== $product_id ) {
			return;
		}
		$meta = get_post_meta( $product_id, '_product_attributes', true );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		$changed = false;
		foreach ( self::$preserve_variation_meta as $key => $row ) {
			$name = (string) ( $row['name'] ?? $key );
			$slot = isset( $meta[ $key ] ) ? $key : sanitize_title( $name );
			if ( ! isset( $meta[ $slot ] ) || empty( $meta[ $slot ]['is_variation'] ) ) {
				$meta[ $key ] = $row;
				if ( $slot !== $key && isset( $meta[ $slot ] ) && empty( $meta[ $slot ]['is_variation'] ) ) {
					unset( $meta[ $slot ] );
				}
				$changed = true;
			}
		}
		if ( $changed ) {
			update_post_meta( $product_id, '_product_attributes', $meta );
		}
		self::$preserve_variation_meta    = array();
		self::$preserve_variation_product = 0;
	}

	/**
	 * The taxonomy name a filter attribute would use, before it is created.
	 *
	 * @param string $label Attribute label.
	 * @return string
	 */
	private static function predict_attribute_taxonomy( string $label ): string {
		$slug = wc_sanitize_taxonomy_name( $label );
		$max  = function_exists( 'wc_get_attribute_slug_max_byte_length' ) ? (int) wc_get_attribute_slug_max_byte_length() : 28;
		if ( strlen( $slug ) > $max ) {
			$slug = substr( $slug, 0, $max );
		}
		return '' === $slug ? '' : wc_attribute_taxonomy_name( $slug );
	}

	/**
	 * The shared attribute with this name, created when missing and the connecting administrator
	 * may manage WooCommerce.
	 *
	 * @param string $label Attribute name as shoppers see it.
	 * @return array{id: int, name: string}|\WP_Error
	 */
	private static function attribute_taxonomy( string $label ) {
		$slug = wc_sanitize_taxonomy_name( $label );
		$max  = function_exists( 'wc_get_attribute_slug_max_byte_length' ) ? (int) wc_get_attribute_slug_max_byte_length() : 28;
		if ( strlen( $slug ) > $max ) {
			$slug = substr( $slug, 0, $max );
		}
		if ( '' === $slug ) {
			return new \WP_Error(
				'welldosu_attribute_slug',
				/* translators: %s: attribute name. */
				sprintf( __( 'The attribute "%s" has no usable name.', 'well-done-suite-connector' ), $label )
			);
		}
		$id         = 0;
		$taxonomies = wc_get_attribute_taxonomies();
		foreach ( is_array( $taxonomies ) ? $taxonomies : array() as $existing ) {
			if ( ! is_object( $existing ) ) {
				continue;
			}
			if ( 0 === strcasecmp( (string) $existing->attribute_label, $label ) || (string) $existing->attribute_name === $slug ) {
				$id    = (int) $existing->attribute_id;
				$slug  = (string) $existing->attribute_name;
				$label = (string) $existing->attribute_label;
				break;
			}
		}
		if ( 0 === $id ) {
			if ( ! Welldosu_Connector_Rest::authorized_user_can( 'manage_woocommerce' ) ) {
				return new \WP_Error(
					'welldosu_attribute_cap',
					/* translators: %s: attribute name. */
					sprintf( __( 'The user who connected this site cannot add the product attribute "%s".', 'well-done-suite-connector' ), $label )
				);
			}
			$created = wc_create_attribute(
				array(
					'name'         => $label,
					'slug'         => $slug,
					'type'         => 'select',
					'order_by'     => 'menu_order',
					'has_archives' => false,
				)
			);
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$id = (int) $created;
		}
		$taxonomy                            = wc_attribute_taxonomy_name( $slug );
		self::$attribute_labels[ $taxonomy ] = $label;
		if ( ! taxonomy_exists( $taxonomy ) ) {
			// WooCommerce registers attribute taxonomies on init; one created in this request is not yet.
			$registered = register_taxonomy(
				$taxonomy,
				array( 'product' ),
				array(
					'hierarchical' => false,
					'show_ui'      => false,
					'query_var'    => false,
					'rewrite'      => false,
				)
			);
			if ( is_wp_error( $registered ) || ! taxonomy_exists( $taxonomy ) ) {
				return new \WP_Error(
					'welldosu_attribute_taxonomy',
					/* translators: %s: attribute name. */
					sprintf( __( 'The attribute "%s" could not be registered.', 'well-done-suite-connector' ), $label )
				);
			}
		}
		return array(
			'id'   => $id,
			'name' => $taxonomy,
		);
	}

	/**
	 * Term IDs for attribute values, creating missing values when the connecting administrator may
	 * manage product terms.
	 *
	 * @param string             $taxonomy Attribute taxonomy (pa_*).
	 * @param array<int, string> $values   Value names.
	 * @return array<int, int>
	 */
	private static function attribute_terms( string $taxonomy, array $values ): array {
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$ids = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || '' === $value ) {
				continue;
			}
			$term = get_term_by( 'name', $value, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			if ( ! Welldosu_Connector_Rest::authorized_user_can( 'manage_product_terms' ) ) {
				continue;
			}
			$created = wp_insert_term( $value, $taxonomy );
			if ( ! is_wp_error( $created ) ) {
				$ids[] = (int) $created['term_id'];
			} elseif ( 'term_exists' === $created->get_error_code() ) {
				$ids[] = (int) $created->get_error_data();
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The product's attributes, without those that make variations.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int, array{name: string, values: array<int, string>, filter: bool}>
	 */
	private static function attribute_rows( \WC_Product $product ): array {
		$rows = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || $attribute->get_variation() ) {
				continue;
			}
			$taxonomy = $attribute->is_taxonomy();
			$terms    = $taxonomy ? $attribute->get_terms() : null;
			$rows[]   = array(
				'name'   => $taxonomy ? ( self::$attribute_labels[ $attribute->get_name() ] ?? wc_attribute_label( $attribute->get_name() ) ) : $attribute->get_name(),
				'values' => $taxonomy ? array_values( wp_list_pluck( is_array( $terms ) ? $terms : array(), 'name' ) ) : array_values( array_map( 'strval', $attribute->get_options() ) ),
				'filter' => $taxonomy,
			);
		}
		return $rows;
	}

	/**
	 * Store the bundle: members by SKU with quantities, and the discount for buying them together.
	 * An empty bundle removes it.
	 *
	 * @param \WC_Product        $product Product to change; saved by the caller.
	 * @param mixed              $bundle  Submitted bundle.
	 * @param array<int, string> $unknown SKUs that matched nothing.
	 */
	private static function apply_bundle( \WC_Product $product, $bundle, array &$unknown ): void {
		$items = is_array( $bundle ) && is_array( $bundle['items'] ?? null ) ? $bundle['items'] : array();
		if ( ! $items ) {
			$product->delete_meta_data( self::BUNDLE_META );
			$product->delete_meta_data( self::DISCOUNT_META );
			return;
		}
		$members = array();
		foreach ( array_slice( $items, 0, self::MAX_RELATED ) as $item ) {
			$sku   = is_array( $item ) ? sanitize_text_field( (string) ( $item['sku'] ?? '' ) ) : '';
			$found = '' === $sku ? 0 : (int) wc_get_product_id_by_sku( $sku );
			if ( 0 === $found ) {
				if ( '' !== $sku ) {
					$unknown[] = $sku;
				}
				continue;
			}
			$members[] = array(
				'product_id' => $found,
				'quantity'   => max( 1, absint( $item['quantity'] ?? 1 ) ),
			);
		}
		$product->update_meta_data( self::BUNDLE_META, (string) wp_json_encode( $members ) );
		$product->update_meta_data( self::DISCOUNT_META, (string) min( 100, max( 0, (float) ( $bundle['discount_percent'] ?? 0 ) ) ) );
	}

	/**
	 * The bundle with members as SKUs, or null when the product is not a bundle.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{items: array<int, array{sku: string, quantity: int}>, discount_percent: float}|null
	 */
	private static function bundle_of( \WC_Product $product ): ?array {
		$raw = json_decode( (string) $product->get_meta( self::BUNDLE_META, true ), true );
		if ( ! is_array( $raw ) || ! $raw ) {
			return null;
		}
		$items = array();
		foreach ( $raw as $row ) {
			$sku = is_array( $row ) ? (string) get_post_meta( (int) ( $row['product_id'] ?? 0 ), '_sku', true ) : '';
			if ( '' !== $sku ) {
				$items[] = array(
					'sku'      => $sku,
					'quantity' => max( 1, (int) ( $row['quantity'] ?? 1 ) ),
				);
			}
		}
		return array(
			'items'            => $items,
			'discount_percent' => (float) $product->get_meta( self::DISCOUNT_META, true ),
		);
	}

	/**
	 * Write the SEO title and meta description that are in the body, in the connector's own fields
	 * and those of the active SEO plugins. An empty value removes it.
	 *
	 * @param \WC_Product          $product Product to change; saved by the caller.
	 * @param array<string, mixed> $json    Request body.
	 */
	private static function apply_seo( \WC_Product $product, array $json ): void {
		foreach ( array_keys( self::SEO_META ) as $key ) {
			if ( ! array_key_exists( $key, $json ) ) {
				continue;
			}
			$value = sanitize_text_field( (string) $json[ $key ] );
			foreach ( self::seo_meta_keys( $key ) as $meta_key ) {
				if ( '' === $value ) {
					$product->delete_meta_data( $meta_key );
				} else {
					$product->update_meta_data( $meta_key, $value );
				}
			}
		}
	}

	/**
	 * The product's SEO title or description: the console's own, else the first active SEO plugin's.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $key     seo_title or seo_description.
	 */
	private static function seo_value( \WC_Product $product, string $key ): string {
		foreach ( self::seo_meta_keys( $key ) as $meta_key ) {
			$value = (string) $product->get_meta( $meta_key, true );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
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
		$existing = self::existing_attachment( $url );
		if ( $existing > 0 ) {
			return $existing;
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
			'rich_sync'         => true,
			'cross_sell_skus'   => self::skus_for_ids( $product->get_cross_sell_ids() ),
			'upsell_skus'       => self::skus_for_ids( $product->get_upsell_ids() ),
			'attributes'        => self::attribute_rows( $product ),
			'seo_title'         => self::seo_value( $product, 'seo_title' ),
			'seo_description'   => self::seo_value( $product, 'seo_description' ),
			'bundle'            => self::bundle_of( $product ),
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
