<?php
/**
 * Customer portal on the WooCommerce My Account page.
 *
 * When the business switches it on in the Well Done Suite console AND an administrator switches it
 * on here, the My Account dashboard, its order pages and the sign-in/registration form show the Well
 * Done Suite customer portal: the customer's shop orders next to the quotes, invoices, support
 * requests and bookings the business keeps in the console.
 *
 * - Only WooCommerce template filters are used; no page content is written or changed.
 * - The portal script and stylesheet are the plugin's own files (assets/portal/, readable source in
 *   assets/portal/src/). Nothing remote is loaded into the page.
 * - WordPress keeps sign-in, registration and passwords. The REST routes below call wp_signon() and,
 *   only when WooCommerce registration is enabled, wc_create_new_customer() — the same functions
 *   WooCommerce's own forms use. Password changes, addresses, payment methods and downloads stay on
 *   the standard WooCommerce account pages.
 * - A signed-in customer is introduced to the portal with a token signed with the site's shared
 *   secret: tenant, user ID, e-mail address and display name, valid for two minutes and accepted once.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Swaps the WooCommerce account screens for the Well Done Suite customer portal, when switched on. */
final class Welldosu_Connector_Portal {

	/** Local switch: '1' when an administrator chose to use the portal on this site. Off by default. */
	public const OPTION_ENABLED = 'welldosu_portal_enabled';

	/** Cached portal settings from the service. */
	public const TRANSIENT_CONFIG = 'welldosu_portal_config';

	/** REST namespace for the browser-facing routes (cookie-authenticated, not the signed wds/v1 routes). */
	private const REST_NAMESPACE = 'welldosu/v1';

	private const SCRIPT_HANDLE = 'welldosu-portal';
	private const STYLE_HANDLE  = 'welldosu-portal';
	private const NONCE_TOGGLE  = 'welldosu_portal_toggle';

	/** How long the portal settings are remembered. */
	private const CONFIG_TTL = 5 * MINUTE_IN_SECONDS;

	/** How long a failed settings request is remembered, so a service outage does not slow every page. */
	private const CONFIG_RETRY_TTL = MINUTE_IN_SECONDS;

	/** Lifetime of a handoff token, in seconds. The service refuses anything over five minutes. */
	private const HANDOFF_TTL = 120;

	/** Query argument that shows the standard WooCommerce account page instead of the portal. */
	private const CLASSIC_ARG = 'welldosu_classic';

	/** Register hooks. */
	public static function register(): void {
		add_action( 'admin_post_' . self::NONCE_TOGGLE, array( self::class, 'handle_toggle' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest_routes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate_template' ), 20, 2 );
	}

	/** Whether the administrator switched the portal on here. */
	public static function locally_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_ENABLED, '' );
	}

	/** Whether WooCommerce is active with an account page. */
	public static function woocommerce_ready(): bool {
		return function_exists( 'wc_get_page_permalink' ) && function_exists( 'is_account_page' ) && function_exists( 'wc_create_new_customer' );
	}

	/**
	 * Whether the portal replaces the account screens: connected, switched on here and in the
	 * console, and WooCommerce present. Any failure falls back to the standard WooCommerce pages.
	 */
	public static function active(): bool {
		if ( ! self::locally_enabled() || ! self::woocommerce_ready() || ! Welldosu_Connector_Pairing::is_paired() ) {
			return false;
		}
		$config = self::config();
		return is_array( $config )
			&& ! empty( $config['module_active'] )
			&& ! empty( $config['active'] )
			&& 'replace_account' === ( $config['connector_mode'] ?? '' );
	}

	/**
	 * Portal settings from the service: name, colours, layout and whether the business has switched
	 * the portal on for this shop. Cached; null when the service could not be asked.
	 *
	 * @param bool $refresh Ask the service now instead of using the cached copy.
	 * @return array<string, mixed>|null
	 */
	public static function config( bool $refresh = false ): ?array {
		if ( ! $refresh ) {
			$cached = get_transient( self::TRANSIENT_CONFIG );
			if ( is_array( $cached ) ) {
				return empty( $cached['unavailable'] ) ? $cached : null;
			}
		}

		$tenant_id = (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' );
		$secret    = (string) get_option( Welldosu_Connector_Auth::OPTION_SECRET, '' );
		if ( '' === $tenant_id || '' === $secret ) {
			return null;
		}

		$query     = http_build_query(
			array(
				'account_url' => self::woocommerce_ready() ? (string) wc_get_page_permalink( 'myaccount' ) : '',
				'local'       => self::locally_enabled() ? '1' : '0',
				'woo'         => self::woocommerce_ready() ? '1' : '0',
				'version'     => WELLDOSU_VERSION,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$path      = '/v1/p/' . rawurlencode( $tenant_id ) . '/connector-config?' . $query;
		$timestamp = (string) time();
		// Same scheme as every signed request to the service: timestamp|METHOD|path|body.
		$signature = hash_hmac( 'sha256', $timestamp . '|GET|' . $path . '|', $secret );

		$response = wp_remote_get(
			untrailingslashit( WELLDOSU_API_BASE ) . $path,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array(
					'Accept'          => 'application/json',
					'X-WDS-Tenant-Id' => $tenant_id,
					'X-WDS-Timestamp' => $timestamp,
					'X-WDS-Signature' => $signature,
				),
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$data     = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;
		if ( ! is_array( $data ) ) {
			set_transient( self::TRANSIENT_CONFIG, array( 'unavailable' => true ), self::CONFIG_RETRY_TTL );
			return null;
		}

		$config = self::clean_config( $data );
		set_transient( self::TRANSIENT_CONFIG, $config, self::CONFIG_TTL );
		return $config;
	}

	/**
	 * Keep only the known, display-only settings, sanitised for output into the page.
	 *
	 * @param array<string, mixed> $data Answer from the service.
	 * @return array<string, mixed>
	 */
	private static function clean_config( array $data ): array {
		$brand   = is_array( $data['brand'] ?? null ) ? $data['brand'] : array();
		$contact = is_array( $data['contact'] ?? null ) ? $data['contact'] : array();
		$chrome  = is_array( $data['chrome'] ?? null ) ? $data['chrome'] : array();
		$sign_in = is_array( $data['sign_in'] ?? null ) ? $data['sign_in'] : array();
		$accent  = sanitize_hex_color( (string) ( $brand['accent'] ?? '' ) );
		$text    = static fn( $value, int $max = 200 ): string => mb_substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, $max );

		return array(
			'tenant_id'      => $text( $data['tenant_id'] ?? '', 128 ),
			'name'           => $text( $data['name'] ?? get_bloginfo( 'name' ), 120 ),
			'module_active'  => ! empty( $data['module_active'] ),
			'active'         => ! empty( $data['active'] ),
			'connector_mode' => 'replace_account' === ( $data['connector_mode'] ?? '' ) ? 'replace_account' : 'off',
			'sign_in'        => array(
				'magic'       => ! empty( $sign_in['magic'] ),
				'self_signup' => ! empty( $sign_in['self_signup'] ),
			),
			'brand'          => array(
				'accent'        => $accent ? $accent : '#0667CD',
				'logo_url'      => esc_url_raw( (string) ( $brand['logo_url'] ?? '' ) ),
				'logo_dark_url' => esc_url_raw( (string) ( $brand['logo_dark_url'] ?? '' ) ),
				'initial'       => $text( $brand['initial'] ?? '', 2 ),
			),
			'contact'        => array(
				'email' => sanitize_email( (string) ( $contact['email'] ?? '' ) ),
				'phone' => $text( $contact['phone'] ?? '', 60 ),
			),
			'chrome'         => array(
				'sector'     => $text( $chrome['sector'] ?? '', 40 ),
				'audience'   => $text( $chrome['audience'] ?? '', 10 ),
				'nav'        => $text( $chrome['nav'] ?? '', 10 ),
				'status'     => $text( $chrome['status'] ?? '', 10 ),
				'theme_mode' => $text( $chrome['theme_mode'] ?? '', 10 ),
				'density'    => $text( $chrome['density'] ?? '', 20 ),
				'header'     => $text( $chrome['header'] ?? '', 10 ),
				'font'       => $text( $chrome['font'] ?? '', 20 ),
				'radius'     => absint( $chrome['radius'] ?? 10 ),
				'blocks'     => self::clean_blocks( $chrome['blocks'] ?? array() ),
				'labels'     => self::clean_labels( $chrome['labels'] ?? array() ),
			),
		);
	}

	/**
	 * Saved block layouts: `{ "Sector:audience": [ { id, on, home, span } ] }`.
	 *
	 * @param mixed $blocks Raw value.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function clean_blocks( $blocks ): array {
		$out = array();
		if ( ! is_array( $blocks ) ) {
			return $out;
		}
		foreach ( $blocks as $key => $list ) {
			if ( ! is_string( $key ) || ! is_array( $list ) || count( $out ) >= 40 ) {
				continue;
			}
			$clean = array();
			foreach ( array_slice( $list, 0, 30 ) as $block ) {
				if ( is_array( $block ) && isset( $block['id'] ) ) {
					$clean[] = array(
						'id'   => sanitize_key( (string) $block['id'] ),
						'on'   => ! empty( $block['on'] ),
						'home' => ! empty( $block['home'] ),
						'span' => 'full' === ( $block['span'] ?? '' ) ? 'full' : 'half',
					);
				}
			}
			$out[ sanitize_text_field( $key ) ] = $clean;
		}
		return $out;
	}

	/**
	 * Renamed sections: `{ "Sector:module": "Label" }`.
	 *
	 * @param mixed $labels Raw value.
	 * @return array<string, string>
	 */
	private static function clean_labels( $labels ): array {
		$out = array();
		if ( ! is_array( $labels ) ) {
			return $out;
		}
		foreach ( array_slice( $labels, 0, 200, true ) as $key => $label ) {
			if ( is_string( $key ) && is_scalar( $label ) ) {
				$out[ sanitize_text_field( $key ) ] = mb_substr( sanitize_text_field( (string) $label ), 0, 60 );
			}
		}
		return $out;
	}

	/** Whether this request shows an account screen the portal replaces. */
	private static function replaces_this_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only switch to the standard account page.
		if ( isset( $_GET[ self::CLASSIC_ARG ] ) || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return false;
		}
		if ( ! is_user_logged_in() ) {
			return ! is_wc_endpoint_url( 'lost-password' ) && ! is_wc_endpoint_url( 'customer-logout' );
		}
		return ! is_wc_endpoint_url() || is_wc_endpoint_url( 'orders' ) || is_wc_endpoint_url( 'view-order' );
	}

	/**
	 * Use the portal template for the account dashboard, its order pages and the sign-in form.
	 *
	 * @param string $template      Located template path.
	 * @param string $template_name Template name relative to the WooCommerce templates folder.
	 */
	public static function locate_template( $template, $template_name ) {
		if ( ! in_array( $template_name, array( 'myaccount/my-account.php', 'myaccount/form-login.php' ), true ) ) {
			return $template;
		}
		if ( ! self::replaces_this_page() || ! self::active() ) {
			return $template;
		}
		return WELLDOSU_DIR . 'templates/portal.php';
	}

	/** Enqueue the plugin's own portal files on the account screens the portal replaces. */
	public static function enqueue_assets(): void {
		if ( ! self::replaces_this_page() || ! self::active() ) {
			return;
		}
		$config = self::config();
		$base   = plugin_dir_url( WELLDOSU_FILE );

		wp_enqueue_style( self::STYLE_HANDLE, $base . 'assets/portal/portal.css', array(), WELLDOSU_VERSION );
		wp_add_inline_style(
			self::STYLE_HANDLE,
			sprintf(
				"@font-face{font-family:'Onest';font-weight:400;font-display:swap;src:url('%1\$s') format('truetype')}@font-face{font-family:'Onest';font-weight:500;font-display:swap;src:url('%2\$s') format('truetype')}@font-face{font-family:'Onest';font-weight:600;font-display:swap;src:url('%3\$s') format('truetype')}",
				esc_url( $base . 'assets/fonts/onest-400.ttf' ),
				esc_url( $base . 'assets/fonts/onest-500.ttf' ),
				esc_url( $base . 'assets/fonts/onest-600.ttf' )
			)
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			$base . 'assets/portal/portal.js',
			array(),
			WELLDOSU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$account = (string) wc_get_page_permalink( 'myaccount' );
		$links   = array();
		if ( is_user_logged_in() ) {
			foreach ( wc_get_account_menu_items() as $endpoint => $label ) {
				if ( in_array( $endpoint, array( 'dashboard', 'orders', 'customer-logout' ), true ) ) {
					continue;
				}
				$links[] = array(
					'label' => wp_strip_all_tags( (string) $label ),
					'url'   => esc_url_raw( wc_get_account_endpoint_url( $endpoint ) ),
				);
			}
		}

		$data = array(
			'tenantId'         => (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' ),
			'apiBase'          => untrailingslashit( WELLDOSU_API_BASE ),
			'restUrl'          => esc_url_raw( rest_url( self::REST_NAMESPACE . '/portal/' ) ),
			'nonce'            => wp_create_nonce( 'wp_rest' ),
			'loggedIn'         => is_user_logged_in(),
			'canRegister'      => 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ),
			'generatePassword' => 'yes' === get_option( 'woocommerce_registration_generate_password' ),
			'privacyNote'      => function_exists( 'wc_get_privacy_policy_text' ) && function_exists( 'wc_replace_policy_page_link_placeholders' )
				? wp_kses_post( wc_replace_policy_page_link_placeholders( wc_get_privacy_policy_text( 'registration' ) ) )
				: '',
			'lostPasswordUrl'  => esc_url_raw( wc_lostpassword_url() ),
			'logoutUrl'        => is_user_logged_in() ? esc_url_raw( wc_logout_url( $account ) ) : '',
			'classicUrl'       => esc_url_raw( add_query_arg( self::CLASSIC_ARG, '1', $account ) ),
			'links'            => $links,
			'config'           => $config,
		);
		wp_add_inline_script( self::SCRIPT_HANDLE, 'window.welldosuPortal = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/** Browser-facing routes used by the portal script on this site. */
	public static function register_rest_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/portal/handoff',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_handoff' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/portal/login',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_login' ),
				'permission_callback' => array( self::class, 'verify_browser_nonce' ),
				'args'                => array(
					'username' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_user',
					),
					'password' => array(
						'required' => true,
						'type'     => 'string',
					),
					'remember' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/portal/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_register' ),
				'permission_callback' => array( self::class, 'verify_browser_nonce' ),
				'args'                => array(
					'email'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'password' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Sign-in and registration come only from this site's own pages: the REST nonce is required even
	 * for visitors who are not signed in yet.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 */
	public static function verify_browser_nonce( \WP_REST_Request $request ): bool {
		return false !== wp_verify_nonce( (string) $request->get_header( 'X-WP-Nonce' ), 'wp_rest' );
	}

	/**
	 * A short-lived token that introduces the signed-in customer to the portal.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_handoff() {
		if ( ! self::active() ) {
			return new \WP_Error( 'welldosu_portal_off', __( 'The customer portal is not switched on for this shop.', 'well-done-suite-connector' ), array( 'status' => 403 ) );
		}
		$user      = wp_get_current_user();
		$tenant_id = (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' );
		$secret    = (string) get_option( Welldosu_Connector_Auth::OPTION_SECRET, '' );
		if ( ! $user->exists() || '' === $user->user_email || '' === $tenant_id || '' === $secret ) {
			return new \WP_Error( 'welldosu_portal_unavailable', __( 'Your account could not be opened. Reload the page.', 'well-done-suite-connector' ), array( 'status' => 409 ) );
		}

		$now     = time();
		$payload = wp_json_encode(
			array(
				't'   => $tenant_id,
				'e'   => $user->user_email,
				'u'   => (int) $user->ID,
				'n'   => $user->display_name,
				'iat' => $now,
				'exp' => $now + self::HANDOFF_TTL,
				'j'   => bin2hex( random_bytes( 12 ) ),
			)
		);
		$encoded = rtrim( strtr( base64_encode( (string) $payload ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url encoding of a signed token, not obfuscation.
		$token   = $encoded . '.' . hash_hmac( 'sha256', 'portal-handoff|' . $encoded, $secret );

		$response = new \WP_REST_Response( array( 'token' => $token ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Sign in with WordPress's own wp_signon(), so security plugins and login limits apply as usual.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_login( \WP_REST_Request $request ) {
		if ( ! self::active() ) {
			return new \WP_Error( 'welldosu_portal_off', __( 'Use the standard sign-in form on this page.', 'well-done-suite-connector' ), array( 'status' => 403 ) );
		}
		$user = wp_signon(
			array(
				'user_login'    => (string) $request->get_param( 'username' ),
				'user_password' => (string) $request->get_param( 'password' ),
				'remember'      => (bool) $request->get_param( 'remember' ),
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			return new \WP_Error( 'welldosu_login_failed', __( 'That e-mail, username or password is not right.', 'well-done-suite-connector' ), array( 'status' => 401 ) );
		}
		return new \WP_REST_Response( array( 'signed_in' => true ), 200 );
	}

	/**
	 * Register with WooCommerce's own wc_create_new_customer(), only when the shop allows registration
	 * on the account page.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_register( \WP_REST_Request $request ) {
		if ( ! self::active() || 'yes' !== get_option( 'woocommerce_enable_myaccount_registration' ) ) {
			return new \WP_Error( 'welldosu_register_off', __( 'This shop does not take new accounts here.', 'well-done-suite-connector' ), array( 'status' => 403 ) );
		}
		$email = (string) $request->get_param( 'email' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'welldosu_register_email', __( 'Enter a valid e-mail address.', 'well-done-suite-connector' ), array( 'status' => 422 ) );
		}
		$generate = 'yes' === get_option( 'woocommerce_registration_generate_password' );
		$password = $generate ? '' : (string) $request->get_param( 'password' );
		if ( ! $generate && '' === $password ) {
			return new \WP_Error( 'welldosu_register_password', __( 'Choose a password.', 'well-done-suite-connector' ), array( 'status' => 422 ) );
		}
		$username = 'yes' === get_option( 'woocommerce_registration_generate_username', 'yes' ) ? '' : wc_create_new_customer_username( $email );

		$customer_id = wc_create_new_customer( $email, $username, $password );
		if ( is_wp_error( $customer_id ) ) {
			return new \WP_Error( 'welldosu_register_failed', wp_strip_all_tags( $customer_id->get_error_message() ), array( 'status' => 422 ) );
		}
		// Same rule as WooCommerce's own registration form.
		if ( apply_filters( 'woocommerce_registration_auth_new_customer', true, $customer_id ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
			wc_set_customer_auth_cookie( $customer_id );
			return new \WP_REST_Response( array( 'signed_in' => true ), 201 );
		}
		return new \WP_REST_Response(
			array(
				'signed_in' => false,
				'message'   => __( 'Your account is ready. Check your e-mail to finish setting it up.', 'well-done-suite-connector' ),
			),
			201
		);
	}

	/** Save the local switch from the settings screen. */
	public static function handle_toggle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'well-done-suite-connector' ) );
		}
		check_admin_referer( self::NONCE_TOGGLE );

		$enable = isset( $_POST['welldosu_portal_enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['welldosu_portal_enabled'] ) );
		update_option( self::OPTION_ENABLED, $enable ? '1' : '', false );
		delete_transient( self::TRANSIENT_CONFIG );
		// Tells the console straight away whether this site uses the portal.
		self::config( true );

		wp_safe_redirect( add_query_arg( 'welldosu_notice', $enable ? 'portal_on' : 'portal_off', Welldosu_Connector_Pairing::settings_url() ) );
		exit;
	}

	/** The Customer portal card on the connection screen. */
	public static function render_settings_card(): void {
		$enabled = self::locally_enabled();
		$woo     = self::woocommerce_ready();
		$config  = $enabled ? self::config() : null;
		$console = is_array( $config ) && 'replace_account' === ( $config['connector_mode'] ?? '' ) && ! empty( $config['module_active'] );
		$live    = $enabled && $woo && $console && ! empty( $config['active'] );
		?>
		<div class="welldosu-card">
			<div class="welldosu-card-body">
				<div class="welldosu-card-title-row">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'Customer portal', 'well-done-suite-connector' ); ?></h2>
					<span class="welldosu-status <?php echo esc_attr( $live ? 'welldosu-status--connected' : 'welldosu-status--disconnected' ); ?>">
						<span class="welldosu-status-dot"></span>
						<?php $live ? esc_html_e( 'On My Account', 'well-done-suite-connector' ) : esc_html_e( 'Off', 'well-done-suite-connector' ); ?>
					</span>
				</div>
				<p><?php esc_html_e( 'Shows the Well Done Suite customer portal on the WooCommerce My Account page: shop orders next to the quotes, invoices, support requests and bookings kept in your console, in your portal design. Sign-in, registration and passwords stay in WordPress; addresses, payment methods and account details stay on the standard WooCommerce pages.', 'well-done-suite-connector' ); ?></p>
				<p><?php esc_html_e( 'It takes two switches: this one, and Customer portal → Where the portal runs in the Well Done Suite console. While either is off, customers see the standard WooCommerce account page.', 'well-done-suite-connector' ); ?></p>
				<?php if ( ! $woo ) : ?>
					<p><strong><?php esc_html_e( 'WooCommerce is not active, so there is no account page to show the portal on.', 'well-done-suite-connector' ); ?></strong></p>
				<?php elseif ( $enabled && ! $console ) : ?>
					<p><strong><?php esc_html_e( 'Switched on here. Waiting for the portal to be switched on for this shop in the console.', 'well-done-suite-connector' ); ?></strong></p>
				<?php endif; ?>
			</div>
			<div class="welldosu-card-footer welldosu-card-footer-row">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_TOGGLE ); ?>">
					<input type="hidden" name="welldosu_portal_enabled" value="<?php echo esc_attr( $enabled ? '0' : '1' ); ?>">
					<?php wp_nonce_field( self::NONCE_TOGGLE ); ?>
					<button type="submit" class="welldosu-btn <?php echo esc_attr( $enabled ? 'welldosu-btn-destructive' : 'welldosu-btn-primary' ); ?>" <?php disabled( ! $woo && ! $enabled ); ?>>
						<?php $enabled ? esc_html_e( 'Use the standard account page', 'well-done-suite-connector' ) : esc_html_e( 'Use the customer portal on My Account', 'well-done-suite-connector' ); ?>
					</button>
				</form>
				<?php if ( $live ) : ?>
					<p class="welldosu-legal"><a href="<?php echo esc_url( (string) wc_get_page_permalink( 'myaccount' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open My Account', 'well-done-suite-connector' ); ?></a></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
