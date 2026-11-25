<?php
/**
 * Orders adapter (requires WooCommerce).
 *
 *   GET   /wds/v1/orders             – paginated list
 *   GET   /wds/v1/orders/{id}        – single order, with its notes
 *   PATCH /wds/v1/orders/{id}        – status, a note, tracking
 *
 * Orders are never created, refunded, deleted or repriced here. Returns
 * {supported: false, code: "unsupported"} when WooCommerce is not active.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orders adapter — exposes WooCommerce orders via REST (requires WooCommerce).
 */
final class Welldosu_Connector_Orders {

	/**
	 * Statuses the console may set. Refunded and failed belong to the payment provider, and
	 * checkout drafts to the checkout.
	 */
	private const SETTABLE_STATUSES = array( 'pending', 'on-hold', 'processing', 'completed', 'cancelled' );

	/** Order meta keys for the tracking the console records. */
	private const META_TRACKING_NUMBER = '_welldosu_tracking_number';
	private const META_TRACKING_URL    = '_welldosu_tracking_url';

	/** Register REST routes for this adapter. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/orders',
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
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'customer' => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					// Billing e-mail, for the customer portal: one customer's orders, guest orders included.
					'email'    => array(
						'default'           => '',
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);

		$id_arg = array(
			'id' => array(
				'validate_callback' => static function ( $v ) {
					return is_numeric( $v ) && (int) $v > 0; },
				'sanitize_callback' => 'absint',
			),
		);
		register_rest_route(
			'wds/v1',
			'/orders/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'get_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => $id_arg,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( self::class, 'update_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
					'args'                => $id_arg,
				),
			)
		);
	}

	/**
	 * Return a paginated list of orders.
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
		$status   = sanitize_text_field( $request->get_param( 'status' ) ?? '' );
		$customer = absint( $request->get_param( 'customer' ) ?? 0 );
		$email    = sanitize_email( (string) ( $request->get_param( 'email' ) ?? '' ) );

		$args = array(
			'limit'   => $per_page,
			'page'    => $page,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
			// Refunds are separate WC_Order_Refund objects without billing data or line items.
			'type'    => 'shop_order',
		);

		if ( '' !== $status ) {
			$args['status'] = $status;
		}

		if ( $customer > 0 ) {
			$args['customer_id'] = $customer;
		} elseif ( '' !== $email ) {
			$args['billing_email'] = $email;
		}

		// Use paginate=true so WooCommerce returns a count without a full scan.
		$paginated = wc_get_orders( array_merge( $args, array( 'paginate' => true ) ) );
		$orders    = isset( $paginated->orders ) ? $paginated->orders : array();
		$total     = isset( $paginated->total ) ? (int) $paginated->total : 0;
		$pages     = $per_page > 0 ? (int) ceil( $total / $per_page ) : 0;

		$items = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order ) {
				$items[] = self::prepare_item( $order );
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
	 * Return a single order by ID.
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

		$id    = absint( $request->get_param( 'id' ) );
		$order = wc_get_order( $id );

		// wc_get_order() also returns refunds, which are not WC_Order and would fatal in prepare_item().
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_REST_Response( array( 'error' => 'Order not found.' ), 404 );
		}

		return new \WP_REST_Response( self::prepare_item( $order, true ), 200 );
	}

	/**
	 * Change an order's status, add a note, or record its tracking.
	 *
	 * Only keys present in the JSON body are acted on:
	 *   status          – one of SETTABLE_STATUSES, through WC_Order::update_status(), so WooCommerce
	 *                     sends its own customer emails and stock changes exactly as in wp-admin.
	 *   note            – plain text; with customer_note true WooCommerce emails it to the customer.
	 *   author          – name shown on the note.
	 *   tracking_number – stored on the order with tracking_url and noted privately.
	 *
	 * Needs the administrator who connected the site to be allowed to edit shop orders.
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

		$id    = absint( $request->get_param( 'id' ) );
		$order = wc_get_order( $id );
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_REST_Response( array( 'error' => 'Order not found.' ), 404 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_shop_orders' ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot edit shop orders.' ), 403 );
		}

		$json = $request->get_json_params();
		if ( ! is_array( $json ) ) {
			$json = array();
		}

		$status = null;
		if ( array_key_exists( 'status', $json ) ) {
			$status = sanitize_key( (string) $json['status'] );
			if ( ! in_array( $status, self::SETTABLE_STATUSES, true ) ) {
				return new \WP_REST_Response( array( 'error' => 'This status cannot be set from Well Done Suite.' ), 422 );
			}
			if ( in_array( $order->get_status(), array( 'refunded', 'failed' ), true ) ) {
				return new \WP_REST_Response( array( 'error' => 'This order was settled by the payment provider. Change it in WooCommerce.' ), 409 );
			}
		}

		$note = array_key_exists( 'note', $json ) ? trim( sanitize_textarea_field( (string) $json['note'] ) ) : '';
		if ( mb_strlen( $note ) > 2000 ) {
			return new \WP_REST_Response( array( 'error' => 'A note can be up to 2,000 characters.' ), 422 );
		}
		$author = array_key_exists( 'author', $json ) ? sanitize_text_field( (string) $json['author'] ) : '';

		// Tracking is noted only when it changes: an empty number on an order that never had one
		// is not a removal, and the same number sent again says nothing new.
		$tracking = false;
		if ( array_key_exists( 'tracking_number', $json ) ) {
			$number   = mb_substr( sanitize_text_field( (string) $json['tracking_number'] ), 0, 80 );
			$url      = esc_url_raw( (string) ( $json['tracking_url'] ?? '' ), array( 'http', 'https' ) );
			$tracking = (string) $order->get_meta( self::META_TRACKING_NUMBER ) !== $number
				|| (string) $order->get_meta( self::META_TRACKING_URL ) !== $url;
			if ( $tracking ) {
				$order->update_meta_data( self::META_TRACKING_NUMBER, $number );
				$order->update_meta_data( self::META_TRACKING_URL, $url );
			}
		}

		if ( null !== $status && $status !== $order->get_status() ) {
			$order->update_status( $status, __( 'Changed in Well Done Suite.', 'well-done-suite-connector' ), true );
		} else {
			$order->save();
		}

		if ( $tracking ) {
			$tracking_note = '' === $number
				? __( 'Tracking removed in Well Done Suite.', 'well-done-suite-connector' )
				/* translators: 1: tracking number, 2: tracking link or nothing. */
				: trim( sprintf( __( 'Tracking set in Well Done Suite: %1$s %2$s', 'well-done-suite-connector' ), $number, $url ) );
			self::add_note( $order, $tracking_note, false, $author );
		}
		if ( '' !== $note ) {
			self::add_note( $order, $note, ! empty( $json['customer_note'] ), $author );
		}

		$fresh = wc_get_order( $id );
		if ( ! $fresh instanceof \WC_Order ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve updated order.' ), 500 );
		}

		$response = new \WP_REST_Response( self::prepare_item( $fresh, true ), 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	// -------------------------------------------------------------------------

	/**
	 * Add an order note under the name of the person who wrote it in the console.
	 *
	 * @param \WC_Order $order    The order.
	 * @param string    $note     Plain-text note.
	 * @param bool      $customer True to email it to the customer, through WooCommerce.
	 * @param string    $author   Name of the console user, or '' for Well Done Suite.
	 */
	private static function add_note( \WC_Order $order, string $note, bool $customer, string $author ): void {
		$name = '' === $author
			? 'Well Done Suite'
			/* translators: %s: name of the person in the console. */
			: sprintf( __( '%s (Well Done Suite)', 'well-done-suite-connector' ), $author );
		$credit = static function ( array $data ) use ( $name ): array {
			$data['comment_author'] = $name;
			return $data;
		};
		add_filter( 'woocommerce_new_order_note_data', $credit );
		$order->add_order_note( $note, $customer ? 1 : 0, false );
		remove_filter( 'woocommerce_new_order_note_data', $credit );
	}

	/**
	 * The order's notes, newest first, as plain text.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<int, array<string, mixed>>
	 */
	private static function notes( \WC_Order $order ): array {
		if ( ! function_exists( 'wc_get_order_notes' ) ) {
			return array();
		}
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			$notes[] = array(
				'id'            => (int) $note->id,
				'content'       => wp_strip_all_tags( (string) $note->content ),
				'customer_note' => (bool) $note->customer_note,
				'author'        => (string) $note->added_by,
				'date'          => $note->date_created ? $note->date_created->date( 'Y-m-d H:i:s' ) : null,
			);
		}
		return $notes;
	}

	/** Return true when WooCommerce is active. */
	private static function woo_active(): bool {
		return function_exists( 'wc_get_orders' ) && class_exists( '\WC_Order' );
	}

	/**
	 * Build the API representation of a single order.
	 *
	 * @param \WC_Order $order      The order object.
	 * @param bool      $with_notes Include the order notes (single-order responses only).
	 * @return array<string, mixed>
	 */
	private static function prepare_item( \WC_Order $order, bool $with_notes = false ): array {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$items[] = array(
					'product_id' => $item->get_product_id(),
					'name'       => $item->get_name(),
					'quantity'   => $item->get_quantity(),
					'subtotal'   => $item->get_subtotal(),
					'total'      => $item->get_total(),
				);
			}
		}

		// How the buyer chose to have it sent, so the packer books the courier they paid for.
		$shipping_lines = array();
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			if ( $line instanceof \WC_Order_Item_Shipping ) {
				$shipping_lines[] = array(
					'method_id'    => $line->get_method_id(),
					'method_title' => $line->get_method_title(),
					'total'        => $line->get_total(),
				);
			}
		}

		$data = array(
			'id'                   => $order->get_id(),
			'status'               => $order->get_status(),
			'currency'             => $order->get_currency(),
			'total'                => $order->get_total(),
			'subtotal'             => $order->get_subtotal(),
			'total_tax'            => $order->get_total_tax(),
			'shipping_total'       => $order->get_shipping_total(),
			'discount_total'       => $order->get_discount_total(),
			'payment_method'       => $order->get_payment_method(),
			'payment_method_title' => $order->get_payment_method_title(),
			'customer_id'          => $order->get_customer_id(),
			'customer_email'       => $order->get_billing_email(),
			'billing'              => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'country'    => $order->get_billing_country(),
				'state'      => $order->get_billing_state(),
				'city'       => $order->get_billing_city(),
				'postcode'   => $order->get_billing_postcode(),
				'phone'      => $order->get_billing_phone(),
			),
			'shipping'             => array(
				'first_name' => $order->get_shipping_first_name(),
				'last_name'  => $order->get_shipping_last_name(),
				'company'    => $order->get_shipping_company(),
				'address_1'  => $order->get_shipping_address_1(),
				'address_2'  => $order->get_shipping_address_2(),
				'country'    => $order->get_shipping_country(),
				'state'      => $order->get_shipping_state(),
				'city'       => $order->get_shipping_city(),
				'postcode'   => $order->get_shipping_postcode(),
				'phone'      => $order->get_shipping_phone(),
			),
			'shipping_method'      => $order->get_shipping_method(),
			'shipping_lines'       => $shipping_lines,
			'items'                => $items,
			'item_count'           => $order->get_item_count(),
			'date_created'         => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : null,
			'date_modified'        => $order->get_date_modified() ? $order->get_date_modified()->date( 'Y-m-d H:i:s' ) : null,
			'date_completed'       => $order->get_date_completed() ? $order->get_date_completed()->date( 'Y-m-d H:i:s' ) : null,
			'note'                 => $order->get_customer_note(),
			'tracking_number'      => (string) $order->get_meta( self::META_TRACKING_NUMBER ),
			'tracking_url'         => (string) $order->get_meta( self::META_TRACKING_URL ),
		);
		if ( $with_notes ) {
			$data['notes'] = self::notes( $order );
		}
		return $data;
	}
}
