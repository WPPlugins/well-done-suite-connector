<?php
/**
 * The [welldosu_form slug="..."] shortcode.
 *
 * A mechanism (an enquiry form, a booking or a quote calculator) is built in the Well Done Suite
 * console and served by the Well Done Suite service. The shortcode places that form on the page in
 * an iframe — the same form, with the same design, as the embed code the console gives out for any
 * other website — so the questions, validation, bookings and submissions all stay in one place.
 *
 * Nothing remote is executed on this site. The only script is the plugin's own
 * assets/js/mechanism-frame.js, which adjusts the frame's height when the form inside it tells it
 * to, and only for messages coming from the frame's own origin. The service is described in the
 * readme's "External services" section.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers and renders the [welldosu_form] shortcode. */
final class Welldosu_Connector_Mechanism {

	/** Front-end style handle. */
	private const STYLE_HANDLE = 'welldosu-form';

	/** Front-end script handle. */
	private const SCRIPT_HANDLE = 'welldosu-form-frame';

	/** How long the live/draft status of one form is remembered. */
	private const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/** Register hooks and the shortcode. */
	public static function register(): void {
		add_shortcode( 'welldosu_form', array( self::class, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
	}

	/** Register the local stylesheet and script; they are enqueued only on pages using the shortcode. */
	public static function register_assets(): void {
		wp_register_style(
			self::STYLE_HANDLE,
			plugin_dir_url( WELLDOSU_FILE ) . 'assets/css/mechanism.css',
			array(),
			WELLDOSU_VERSION
		);
		wp_register_script(
			self::SCRIPT_HANDLE,
			plugin_dir_url( WELLDOSU_FILE ) . 'assets/js/mechanism-frame.js',
			array(),
			WELLDOSU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * @param mixed $atts Shortcode attributes.
	 * @return string Escaped HTML.
	 */
	public static function render_shortcode( $atts ): string {
		$parsed = shortcode_atts(
			array(
				'slug'  => '',
				'title' => '',
			),
			(array) $atts,
			'welldosu_form'
		);

		$slug = sanitize_title( (string) $parsed['slug'] );
		if ( '' === $slug ) {
			return self::notice( __( 'This form shortcode has no slug. Copy the shortcode again from the Well Done Suite console.', 'well-done-suite-connector' ) );
		}

		$tenant_id = (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' );
		if ( '' === $tenant_id ) {
			return self::notice( __( 'This site is not connected to Well Done Suite yet, so the form cannot be shown. Connect it under Settings → Well Done Suite.', 'well-done-suite-connector' ) );
		}

		$status = self::status( $tenant_id, $slug );
		if ( is_array( $status ) && empty( $status['live'] ) ) {
			return self::notice( __( 'This form is not switched on yet. Visitors see nothing here until you switch it on in the Well Done Suite console.', 'well-done-suite-connector' ) );
		}

		$default_url = WELLDOSU_API_BASE . '/m/' . rawurlencode( $tenant_id ) . '/' . rawurlencode( $slug );
		$url         = is_array( $status ) && is_string( $status['embed_url'] ?? null ) && self::is_service_url( $status['embed_url'] )
			? $status['embed_url']
			: $default_url;

		$page = get_permalink();
		$src  = add_query_arg(
			array_filter(
				array(
					'embed' => '1',
					'src'   => is_string( $page ) ? rawurlencode( $page ) : '',
				)
			),
			$url
		);

		$title = sanitize_text_field( (string) $parsed['title'] );
		if ( '' === $title ) {
			$title = is_array( $status ) && is_string( $status['title'] ?? null ) && '' !== $status['title']
				? sanitize_text_field( $status['title'] )
				: __( 'Form', 'well-done-suite-connector' );
		}

		wp_enqueue_style( self::STYLE_HANDLE );
		wp_enqueue_script( self::SCRIPT_HANDLE );

		return sprintf(
			'<div class="welldosu-form-embed"><iframe class="welldosu-form-frame" src="%1$s" title="%2$s" data-welldosu-form="%3$s" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>',
			esc_url( $src ),
			esc_attr( $title ),
			esc_attr( $slug )
		);
	}

	/**
	 * Whether the form is live, remembered for a few minutes.
	 *
	 * Returns null when the service could not be asked: the frame is still rendered then, and the
	 * form inside it says for itself whether it is available.
	 *
	 * @param string $tenant_id Tenant identifier from pairing.
	 * @param string $slug      Mechanism slug.
	 * @return array<string, mixed>|null
	 */
	private static function status( string $tenant_id, string $slug ): ?array {
		$key    = 'welldosu_form_' . md5( $tenant_id . '|' . $slug );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			WELLDOSU_API_BASE . '/m/' . rawurlencode( $tenant_id ) . '/' . rawurlencode( $slug ) . '/status',
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			$status = array(
				'live'      => false,
				'embed_url' => '',
				'title'     => '',
			);
			set_transient( $key, $status, self::CACHE_TTL );
			return $status;
		}
		if ( 200 !== $code ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$status = array(
			'live'      => ! empty( $data['live'] ),
			'embed_url' => is_string( $data['embed_url'] ?? null ) ? esc_url_raw( $data['embed_url'] ) : '',
			'title'     => is_string( $data['title'] ?? null ) ? sanitize_text_field( $data['title'] ) : '',
		);
		set_transient( $key, $status, self::CACHE_TTL );
		return $status;
	}

	/**
	 * Only a form address on the Well Done Suite service is ever put in the frame.
	 *
	 * @param string $url Candidate address.
	 */
	private static function is_service_url( string $url ): bool {
		return 0 === strpos( $url, WELLDOSU_API_BASE . '/m/' );
	}

	/**
	 * A note for people who can edit the page; visitors see nothing.
	 *
	 * @param string $message Plain-text message.
	 */
	private static function notice( string $message ): string {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		wp_enqueue_style( self::STYLE_HANDLE );
		return '<p class="welldosu-form-notice">' . esc_html( $message ) . '</p>';
	}
}
