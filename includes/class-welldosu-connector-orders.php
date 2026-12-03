<?php
/**
 * Orders adapter (requires WooCommerce).
 *
 *   GET   /wds/v1/orders             – paginated list
 *   POST  /wds/v1/orders             – an order taken in the console, sent to the shop (0.6.9)
 *   GET   /wds/v1/orders/{id}        – single order, with its notes
 *   PATCH /wds/v1/orders/{id}        – status, paid, a note, tracking
 *
 * An order taken in the console carries its console id in `_welldosu_order_id`. WooCommerce never
 * changes stock for such an order: the console counted it already and tells the shop what it may
 * sell. Orders are never refunded, deleted or repriced here. Returns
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

	/** Order meta keys for an order taken in the console: its console id and its invoice number. */
	public const META_ORDER_ID     = '_welldosu_order_id';
	private const META_INVOICE_REF = '_welldosu_invoice_ref';

	/** Statuses an order taken in the console may arrive in. */
	private const CREATE_STATUSES = array( 'pending', 'on-hold', 'processing', 'completed' );

	/** The most lines one order sent from the console may have. */
	private const MAX_LINES = 200;

	/**
	 * Keep WooCommerce's hands off the stock of an order taken in the console. The console took the
	 * units when the order was made and tells the shop what it may sell, so WooCommerce reducing,
	 * restoring or adjusting them again would count the sale twice.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_can_reduce_order_stock', array( self::class, 'stock_untouched' ), 10, 2 );
		add_filter( 'woocommerce_can_restore_order_stock', array( self::class, 'stock_untouched' ), 10, 2 );
		add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', array( self::class, 'item_stock_untouched' ), 10, 2 );
	}

	/**
	 * False for an order taken in the console: WooCommerce must not change its products' stock.
	 *
	 * @param mixed $can   What WooCommerce or another plugin decided.
	 * @param mixed $order The order.
	 * @return mixed
	 */
	public static function stock_untouched( mixed $can, mixed $order ): mixed {
		return self::from_console( $order ) ? false : $can;
	}

	/**
	 * True (prevent) when the line item belongs to an order taken in the console.
	 *
	 * @param mixed $prevent What WooCommerce or another plugin decided.
	 * @param mixed $item    The order line item.
	 * @return mixed
	 */
	public static function item_stock_untouched( mixed $prevent, mixed $item ): mixed {
		if ( $item instanceof \WC_Order_Item && self::from_console( $item->get_order() ) ) {
			return true;
		}
		return $prevent;
	}

	/**
	 * Whether an order was taken in the console and sent here.
	 *
	 * @param mixed $order An order, or anything else.
	 */
	private static function from_console( mixed $order ): bool {
		return $order instanceof \WC_Order && '' !== (string) $order->get_meta( self::META_ORDER_ID );
	}

	/** Register REST routes for this adapter. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/orders',
			array(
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
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_item' ),
					'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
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
	 * Make the shop's copy of an order taken in the console (a trade-counter sale, a phone order).
	 *
	 * The JSON body:
	 *   wds_order_id         – the console's id for the order (required). The same id sent again
	 *                          returns the order already made for it, so a retry never makes two.
	 *   order_ref            – the console's order number, for the note.
	 *   invoice_ref          – the console's invoice number, kept as meta and in the note.
	 *   status               – pending, on-hold, processing or completed.
	 *   paid                 – true when the customer has paid; the order then has a paid date.
	 *   lines                – up to 200 of { product_id, variation_id, name, quantity, total }. A line
	 *                          with no product here (a service, an add-on) is kept by its name alone.
	 *   shipping             – { method_title, total } when it goes by courier.
	 *   billing, delivery    – name, company, email, phone and address, as WooCommerce keeps them.
	 *   payment_method, payment_method_title, customer_note, currency, total.
	 *
	 * The order's stock is marked as already reduced before its status is set, so WooCommerce never
	 * takes the units again: the console took them. WooCommerce's own e-mails are not sent for it,
	 * because the console tells the customer itself. Needs the administrator who connected the site
	 * to be allowed to edit shop orders.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public static function create_item( \WP_REST_Request $request ): \WP_REST_Response {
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
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'edit_shop_orders' ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot edit shop orders.' ), 403 );
		}

		$json = $request->get_json_params();
		if ( ! is_array( $json ) ) {
			$json = array();
		}

		$console_id = sanitize_text_field( (string) ( $json['wds_order_id'] ?? '' ) );
		if ( '' === $console_id || mb_strlen( $console_id ) > 64 ) {
			return new \WP_REST_Response( array( 'error' => 'The order needs its Well Done Suite id.' ), 422 );
		}

		// The same console order sent again (a retry, an answer that never arrived) gets the order made for it.
		$existing = self::find_from_console( $console_id );
		if ( $existing instanceof \WC_Order ) {
			$response = new \WP_REST_Response( array_merge( self::prepare_item( $existing, true ), array( 'created' => false ) ), 200 );
			Welldosu_Connector_Rest::save_idempotency( $request, $response );
			return $response;
		}

		$status = sanitize_key( (string) ( $json['status'] ?? 'pending' ) );
		if ( ! in_array( $status, self::CREATE_STATUSES, true ) ) {
			return new \WP_REST_Response( array( 'error' => 'An order from Well Done Suite can arrive pending payment, on hold, processing or completed.' ), 422 );
		}

		$lines = isset( $json['lines'] ) && is_array( $json['lines'] ) ? array_values( array_filter( $json['lines'], 'is_array' ) ) : array();
		if ( ! $lines ) {
			return new \WP_REST_Response( array( 'error' => 'The order has no lines.' ), 422 );
		}
		if ( count( $lines ) > self::MAX_LINES ) {
			return new \WP_REST_Response( array( 'error' => 'An order can have up to 200 lines.' ), 422 );
		}

		$order = new \WC_Order();
		$order->set_created_via( 'welldosu' );
		$order->set_status( 'pending' );
		$order->set_currency( self::currency( (string) ( $json['currency'] ?? '' ) ) );
		$order->update_meta_data( self::META_ORDER_ID, $console_id );
		$order->update_meta_data( self::META_INVOICE_REF, mb_substr( sanitize_text_field( (string) ( $json['invoice_ref'] ?? '' ) ), 0, 64 ) );

		foreach ( $lines as $line ) {
			$order->add_item( self::line_item( $line ) );
		}
		if ( isset( $json['shipping'] ) && is_array( $json['shipping'] ) ) {
			$title = mb_substr( sanitize_text_field( (string) ( $json['shipping']['method_title'] ?? '' ) ), 0, 120 );
			if ( '' !== $title ) {
				$shipping = new \WC_Order_Item_Shipping();
				$shipping->set_method_title( $title );
				$shipping->set_method_id( 'welldosu' );
				$shipping->set_total( wc_format_decimal( (string) ( $json['shipping']['total'] ?? '0' ), 2 ) );
				$order->add_item( $shipping );
			}
		}

		$order->set_address( self::address( $json['billing'] ?? array(), true ), 'billing' );
		$order->set_address( self::address( $json['delivery'] ?? array(), false ), 'shipping' );
		$order->set_payment_method( mb_substr( sanitize_key( (string) ( $json['payment_method'] ?? '' ) ), 0, 60 ) );
		$order->set_payment_method_title( mb_substr( sanitize_text_field( (string) ( $json['payment_method_title'] ?? '' ) ), 0, 120 ) );
		$order->set_customer_note( mb_substr( sanitize_textarea_field( (string) ( $json['customer_note'] ?? '' ) ), 0, 2000 ) );

		// The console's prices are what the customer pays: no tax is added here, and its total stands.
		$order->calculate_totals( false );
		if ( isset( $json['total'] ) && is_numeric( $json['total'] ) ) {
			$order->set_total( wc_format_decimal( (string) $json['total'], 2 ) );
		}
		$order->save();

		// Before any status change: the console took the units, so WooCommerce must not take them again.
		$order->get_data_store()->set_stock_reduced( $order->get_id(), true );

		$paid = ! empty( $json['paid'] );
		self::quietly(
			static function () use ( $order, $status, $paid ): void {
				if ( $paid ) {
					$order->set_date_paid( time() );
				}
				$order->set_status( $status );
				$order->save();
			}
		);

		$order_ref   = mb_substr( sanitize_text_field( (string) ( $json['order_ref'] ?? '' ) ), 0, 64 );
		$invoice_ref = (string) $order->get_meta( self::META_INVOICE_REF );
		self::add_note(
			$order,
			'' === $invoice_ref
				/* translators: %s: console order number. */
				? sprintf( __( 'Taken in Well Done Suite as order %s.', 'well-done-suite-connector' ), '' === $order_ref ? $console_id : $order_ref )
				/* translators: 1: console order number, 2: invoice number. */
				: sprintf( __( 'Taken in Well Done Suite as order %1$s, invoice %2$s.', 'well-done-suite-connector' ), '' === $order_ref ? $console_id : $order_ref, $invoice_ref ),
			false,
			''
		);

		$fresh = wc_get_order( $order->get_id() );
		if ( ! $fresh instanceof \WC_Order ) {
			return new \WP_REST_Response( array( 'error' => 'Failed to retrieve the new order.' ), 500 );
		}
		$response = new \WP_REST_Response( array_merge( self::prepare_item( $fresh, true ), array( 'created' => true ) ), 201 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Change an order's status, add a note, or record its tracking.
	 *
	 * Only keys present in the JSON body are acted on:
	 *   status          – one of SETTABLE_STATUSES, through WC_Order::update_status(), so WooCommerce
	 *                     sends its own customer emails and stock changes exactly as in wp-admin. An
	 *                     order taken in the console changes no stock and sends no e-mail.
	 *   paid            – true: the customer paid (0.6.9). Through WC_Order::payment_complete() when
	 *                     the order was waiting for payment, else its paid date is set. No stock moves
	 *                     and WooCommerce sends no e-mail for it. payment_method_title may come with it.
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

		$paid = ! empty( $json['paid'] );
		if ( $paid && 'refunded' === $order->get_status() ) {
			return new \WP_REST_Response( array( 'error' => 'This order was refunded. Change it in WooCommerce.' ), 409 );
		}
		if ( $paid && array_key_exists( 'payment_method_title', $json ) ) {
			$title = mb_substr( sanitize_text_field( (string) $json['payment_method_title'] ), 0, 120 );
			if ( '' !== $title ) {
				$order->set_payment_method_title( $title );
			}
		}

		$change = static function () use ( $order, $status ): void {
			if ( null !== $status && $status !== $order->get_status() ) {
				$order->update_status( $status, __( 'Changed in Well Done Suite.', 'well-done-suite-connector' ), true );
			} else {
				$order->save();
			}
		};
		// An order taken in the console: the console tells the customer, so WooCommerce stays quiet.
		if ( self::from_console( $order ) ) {
			self::quietly( $change );
		} else {
			$change();
		}

		if ( $paid && ! $order->get_date_paid() ) {
			self::quietly(
				static function () use ( $order ): void {
					if ( $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
						$order->payment_complete();
					} else {
						$order->set_date_paid( time() );
						$order->save();
					}
				}
			);
			self::add_note( $order, __( 'Marked paid in Well Done Suite.', 'well-done-suite-connector' ), false, $author );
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

	/**
	 * The order made here for a console order, whatever its status now, or null.
	 *
	 * @param string $console_id The console's id for the order.
	 */
	private static function find_from_console( string $console_id ): ?\WC_Order {
		// meta_key and meta_value work on both order stores (the posts table and HPOS); meta_query only on HPOS.
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'type'       => 'shop_order',
				'status'     => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
				'meta_key'   => self::META_ORDER_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one meta key, read only when the console sends an order.
				'meta_value' => $console_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
			)
		);
		$order = is_array( $found ) && $found ? reset( $found ) : null;
		// Only the order that really carries this id: a store that ignored the meta filter must not hand back another.
		return $order instanceof \WC_Order && (string) $order->get_meta( self::META_ORDER_ID ) === $console_id ? $order : null;
	}

	/**
	 * One line of a console order: the shop's product (or variation) when it names one that is here,
	 * else the line by its name alone. Its price is the console's.
	 *
	 * @param array<string, mixed> $line { product_id, variation_id, name, quantity, total }.
	 */
	private static function line_item( array $line ): \WC_Order_Item_Product {
		$item         = new \WC_Order_Item_Product();
		$product_id   = absint( $line['product_id'] ?? 0 );
		$variation_id = absint( $line['variation_id'] ?? 0 );
		$product      = $variation_id > 0 ? wc_get_product( $variation_id ) : null;
		if ( ! $product instanceof \WC_Product && $product_id > 0 ) {
			$product = wc_get_product( $product_id );
		}
		if ( $product instanceof \WC_Product ) {
			$item->set_product( $product );
		}
		$name = mb_substr( sanitize_text_field( (string) ( $line['name'] ?? '' ) ), 0, 200 );
		if ( '' !== $name ) {
			$item->set_name( $name );
		} elseif ( ! $product instanceof \WC_Product ) {
			$item->set_name( __( 'Item', 'well-done-suite-connector' ) );
		}
		$item->set_quantity( max( 1, absint( $line['quantity'] ?? 1 ) ) );
		$total = wc_format_decimal( (string) ( $line['total'] ?? '0' ), 2 );
		$item->set_subtotal( $total );
		$item->set_total( $total );
		return $item;
	}

	/**
	 * A billing or delivery address from the console, cleaned, in WooCommerce's keys.
	 *
	 * @param mixed $raw     The address as sent.
	 * @param bool  $billing Billing (with email) or delivery.
	 * @return array<string, string>
	 */
	private static function address( mixed $raw, bool $billing ): array {
		$raw  = is_array( $raw ) ? $raw : array();
		$keys = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = mb_substr( sanitize_text_field( (string) ( $raw[ $key ] ?? '' ) ), 0, 200 );
		}
		$out['country'] = strtoupper( mb_substr( $out['country'], 0, 2 ) );
		if ( $billing ) {
			$out['email'] = sanitize_email( (string) ( $raw['email'] ?? '' ) );
		}
		return $out;
	}

	/**
	 * A three-letter currency code WooCommerce knows, else the shop's own.
	 *
	 * @param string $code The currency sent.
	 */
	private static function currency( string $code ): string {
		$code = strtoupper( sanitize_key( $code ) );
		return '' !== $code && array_key_exists( $code, get_woocommerce_currencies() ) ? $code : get_woocommerce_currency();
	}

	/**
	 * Run a change with WooCommerce's e-mails switched off, for orders the console tells the customer about.
	 *
	 * @param callable $change The change.
	 */
	private static function quietly( callable $change ): void {
		$ids = array();
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( $email instanceof \WC_Email && '' !== (string) $email->id ) {
					$ids[] = (string) $email->id;
				}
			}
		}
		foreach ( $ids as $id ) {
			add_filter( 'woocommerce_email_enabled_' . $id, '__return_false', 999 );
		}
		try {
			$change();
		} finally {
			foreach ( $ids as $id ) {
				remove_filter( 'woocommerce_email_enabled_' . $id, '__return_false', 999 );
			}
		}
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
				$product = $item->get_product();
				$items[] = array(
					'product_id'   => $item->get_product_id(),
					'variation_id' => $item->get_variation_id(),
					'sku'          => $product instanceof \WC_Product ? $product->get_sku() : '',
					'name'         => $item->get_name(),
					'quantity'     => $item->get_quantity(),
					'subtotal'     => $item->get_subtotal(),
					'total'        => $item->get_total(),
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
			// The total above stays the original amount. A partial return leaves the order
			// processing or completed, so these say how much of it, and of its VAT, was given back.
			'total_refunded'       => wc_format_decimal( $order->get_total_refunded() ),
			'total_tax_refunded'   => wc_format_decimal( $order->get_total_tax_refunded() ),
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
			'date_paid'            => $order->get_date_paid() ? $order->get_date_paid()->date( 'Y-m-d H:i:s' ) : null,
			// An order taken in the console: its console id and invoice number, '' for the shop's own orders.
			'wds_order_id'         => (string) $order->get_meta( self::META_ORDER_ID ),
			'wds_invoice_ref'      => (string) $order->get_meta( self::META_INVOICE_REF ),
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
