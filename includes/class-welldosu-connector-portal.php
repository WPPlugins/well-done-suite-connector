<?php
/**
 * How this shop's customers get their customer portal. One choice, made here:
 *
 * - "hosted": the Well Done Suite customer portal at its own address. My Account stays as it is and gets
 *   a menu item and one sentence linking to it.
 * - "own": the shop's own My Account page, connected to Well Done Suite. The dashboard, its order pages and
 *   the sign-in/registration form show the portal: the customer's shop orders next to the quotes, invoices,
 *   support requests and bookings the business keeps in the console.
 * - none: the standard WooCommerce account page.
 *
 * The choice is sent to Well Done Suite with the portal settings request, so the console shows it and has
 * no second switch to disagree with it.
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
 *   It says the address is verified only when this site can prove the customer reads that mailbox
 *   (see Welldosu_Connector_Portal_Verified); otherwise the portal asks its quick check first.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gives the shop's customers the Well Done Suite customer portal the way an administrator chose. */
final class Welldosu_Connector_Portal {

	/** The choice: 'hosted', 'own' or '' (the standard WooCommerce account page). Off by default. */
	public const OPTION_CHOICE = 'welldosu_portal_choice';

	/** The two things a customer portal can be here. */
	public const CHOICE_HOSTED = 'hosted';
	public const CHOICE_OWN    = 'own';

	/** The switch used before 0.6.6 ('1' meant "own"). Read once and moved to OPTION_CHOICE. */
	public const OPTION_ENABLED = 'welldosu_portal_enabled';

	/** Cached portal settings from the service. */
	public const TRANSIENT_CONFIG = 'welldosu_portal_config';

	/** The My Account menu item that links to the hosted portal. It is not a WooCommerce endpoint; only a link. */
	private const MENU_ITEM = 'welldosu-portal';

	/** REST namespace for the browser-facing routes (cookie-authenticated, not the signed wds/v1 routes). */
	private const REST_NAMESPACE = 'welldosu/v1';

	private const SCRIPT_HANDLE = 'welldosu-portal';
	private const STYLE_HANDLE  = 'welldosu-portal';
	private const NONCE_CHOICE  = 'welldosu_portal_choice';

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
		add_action( 'admin_post_' . self::NONCE_CHOICE, array( self::class, 'handle_choice' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest_routes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate_template' ), 20, 2 );
		// "hosted": My Account stays as it is and gets a link to the hosted portal.
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'add_menu_item' ), 20 );
		add_filter( 'woocommerce_get_endpoint_url', array( self::class, 'menu_item_url' ), 10, 2 );
		add_action( 'woocommerce_account_dashboard', array( self::class, 'render_dashboard_link' ) );
		Welldosu_Connector_Portal_Verified::register();
	}

	/**
	 * What an administrator chose: 'hosted', 'own' or '' (the standard WooCommerce account page).
	 *
	 * A site that has not chosen yet but had the earlier switch on keeps it: that switch meant "own".
	 */
	public static function choice(): string {
		$stored = get_option( self::OPTION_CHOICE, null );
		if ( null === $stored ) {
			return '1' === (string) get_option( self::OPTION_ENABLED, '' ) ? self::CHOICE_OWN : '';
		}
		$stored = (string) $stored;
		return in_array( $stored, array( self::CHOICE_HOSTED, self::CHOICE_OWN ), true ) ? $stored : '';
	}

	/**
	 * Moves the earlier switch to the choice, once, without losing what was set: on became "own", off stays off.
	 * A choice that was already made is never overwritten.
	 */
	public static function migrate_choice(): void {
		$legacy = get_option( self::OPTION_ENABLED, null );
		if ( null === $legacy ) {
			return;
		}
		if ( null === get_option( self::OPTION_CHOICE, null ) ) {
			add_option( self::OPTION_CHOICE, '1' === (string) $legacy ? self::CHOICE_OWN : '', '', false );
			delete_transient( self::TRANSIENT_CONFIG );
		}
		delete_option( self::OPTION_ENABLED );
	}

	/** Whether WooCommerce is active with an account page. */
	public static function woocommerce_ready(): bool {
		return function_exists( 'wc_get_page_permalink' ) && function_exists( 'is_account_page' ) && function_exists( 'wc_create_new_customer' );
	}

	/**
	 * Whether the portal replaces the account screens ("own"): chosen here, connected, WooCommerce present, the
	 * portal on in Well Done Suite and the service agreeing it is the shop's own My Account. Any failure falls
	 * back to the standard WooCommerce pages.
	 */
	public static function active(): bool {
		if ( self::CHOICE_OWN !== self::choice() || ! self::woocommerce_ready() || ! Welldosu_Connector_Pairing::is_paired() ) {
			return false;
		}
		$config = self::config();
		return is_array( $config )
			&& ! empty( $config['module_active'] )
			&& ! empty( $config['active'] )
			&& 'replace_account' === ( $config['connector_mode'] ?? '' );
	}

	/**
	 * The address of the hosted portal when that is the choice and the portal is live for the business, else ''.
	 * It comes from the service's own answer (https only) and is never built from anything a customer typed.
	 */
	public static function hosted_url(): string {
		if ( self::CHOICE_HOSTED !== self::choice() || ! Welldosu_Connector_Pairing::is_paired() ) {
			return '';
		}
		$config = self::config();
		if ( ! is_array( $config ) || empty( $config['module_active'] ) || empty( $config['active'] ) ) {
			return '';
		}
		return (string) ( $config['portal_url'] ?? '' );
	}

	/**
	 * Portal settings from the service: name, colours, layout and whether the business has switched
	 * the portal on for this shop. Cached; null when the service could not be asked.
	 *
	 * @param bool $refresh Ask the service now instead of using the cached copy.
	 * @return array<string, mixed>|null
	 */
	public static function config( bool $refresh = false ): ?array {
		$choice = self::choice();
		if ( ! $refresh ) {
			$cached = get_transient( self::TRANSIENT_CONFIG );
			// What was cached was asked with the choice the site had then; a different choice asks again.
			if ( is_array( $cached ) && ( $cached['asked_with'] ?? null ) === $choice ) {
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
				// What the administrator chose: the service stores where the portal runs from it.
				'choice'      => '' === $choice ? 'standard' : $choice,
				'local'       => self::CHOICE_OWN === $choice ? '1' : '0',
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
			set_transient(
				self::TRANSIENT_CONFIG,
				array(
					'unavailable' => true,
					'asked_with'  => $choice,
				),
				self::CONFIG_RETRY_TTL
			);
			return null;
		}

		$config               = self::clean_config( $data );
		$config['asked_with'] = $choice;
		set_transient( self::TRANSIENT_CONFIG, $config, self::CONFIG_TTL );
		return $config;
	}

	/**
	 * The address of the hosted portal as the service gave it, or '' when it is not a plain https address.
	 *
	 * @param mixed $value Raw value from the service.
	 */
	private static function clean_portal_url( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$url   = esc_url_raw( trim( $value ), array( 'https' ) );
		$parts = '' === $url ? false : wp_parse_url( $url );
		// A scheme is required: esc_url_raw() leaves "//host" where it strips a protocol it does not allow.
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $url;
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
			// What the service holds as the shop's choice, and where the hosted portal is (the own domain once it is live).
			'choice'         => in_array( $data['choice'] ?? '', array( self::CHOICE_HOSTED, self::CHOICE_OWN ), true ) ? (string) $data['choice'] : '',
			'portal_url'     => self::clean_portal_url( $data['portal_live_url'] ?? '' ),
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
			// WordPress's own React; the portal build does not bundle a copy.
			array( 'react', 'react-dom' ),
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

		$response = new \WP_REST_Response( array( 'token' => self::handoff_token( $user, $tenant_id, $secret, time() ) ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * What the signed hand-off says about the customer. `verified: true` is there only when this site can prove
	 * the customer reads the mailbox of the address they are signed in with; otherwise the key is left out, and
	 * the portal asks its quick check before it shows anything.
	 *
	 * @param \WP_User $user      The signed-in customer.
	 * @param string   $tenant_id The business.
	 * @param int      $now       The time, in seconds.
	 * @return array<string, mixed>
	 */
	public static function handoff_claims( \WP_User $user, string $tenant_id, int $now ): array {
		$claims = array(
			't'   => $tenant_id,
			'e'   => $user->user_email,
			'u'   => (int) $user->ID,
			'n'   => $user->display_name,
			'iat' => $now,
			'exp' => $now + self::HANDOFF_TTL,
			'j'   => bin2hex( random_bytes( 12 ) ),
		);
		if ( Welldosu_Connector_Portal_Verified::is_verified( $user ) ) {
			$claims['verified'] = true;
		}
		return $claims;
	}

	/**
	 * The signed hand-off token: base64url(json) and its HMAC-SHA256 with the shared secret.
	 *
	 * @param \WP_User $user      The signed-in customer.
	 * @param string   $tenant_id The business.
	 * @param string   $secret    The shared secret.
	 * @param int      $now       The time, in seconds.
	 */
	public static function handoff_token( \WP_User $user, string $tenant_id, string $secret, int $now ): string {
		$payload = wp_json_encode( self::handoff_claims( $user, $tenant_id, $now ) );
		$encoded = rtrim( strtr( base64_encode( (string) $payload ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url encoding of a signed token, not obfuscation.
		return $encoded . '.' . hash_hmac( 'sha256', 'portal-handoff|' . $encoded, $secret );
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

	/**
	 * Saves the choice. Returns the notice to show: 'portal_hosted', 'portal_own', 'portal_off', or the reason it
	 * was not saved ('portal_pick', 'portal_woo', 'portal_pair'). Nothing is changed unless it was saved.
	 *
	 * @param string $action 'save' for the two options, or 'standard' for the quiet "use the standard account page".
	 * @param string $picked The option picked, 'hosted' or 'own'; ignored for 'standard'.
	 */
	public static function save_choice( string $action, string $picked ): string {
		if ( 'standard' === $action ) {
			$choice = '';
		} elseif ( in_array( $picked, array( self::CHOICE_HOSTED, self::CHOICE_OWN ), true ) ) {
			$choice = $picked;
		} else {
			return 'portal_pick';
		}
		if ( '' !== $choice && ! Welldosu_Connector_Pairing::is_paired() ) {
			return 'portal_pair';
		}
		if ( self::CHOICE_OWN === $choice && ! self::woocommerce_ready() ) {
			return 'portal_woo';
		}

		update_option( self::OPTION_CHOICE, $choice, false );
		delete_option( self::OPTION_ENABLED );
		delete_transient( self::TRANSIENT_CONFIG );
		// Tells the service straight away what this site chose, so the console and the portal agree.
		if ( Welldosu_Connector_Pairing::is_paired() ) {
			self::config( true );
		}

		return '' === $choice ? 'portal_off' : 'portal_' . $choice;
	}

	/** Save the choice from the settings screen. */
	public static function handle_choice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'well-done-suite-connector' ) );
		}
		check_admin_referer( self::NONCE_CHOICE );

		$action = isset( $_POST['welldosu_portal_action'] ) ? sanitize_key( wp_unslash( $_POST['welldosu_portal_action'] ) ) : 'save';
		$picked = isset( $_POST['welldosu_portal_choice'] ) ? sanitize_key( wp_unslash( $_POST['welldosu_portal_choice'] ) ) : '';

		wp_safe_redirect( add_query_arg( 'welldosu_notice', self::save_choice( $action, $picked ), Welldosu_Connector_Pairing::settings_url() ) );
		exit;
	}

	/**
	 * Adds "Quotes, invoices and visits" to the My Account menu, linking to the hosted portal. Nothing else on
	 * My Account changes.
	 *
	 * @param mixed $items Menu items, endpoint => label.
	 * @return mixed
	 */
	public static function add_menu_item( $items ) {
		if ( ! is_array( $items ) || '' === self::hosted_url() ) {
			return $items;
		}
		$out   = array();
		$added = false;
		foreach ( $items as $endpoint => $label ) {
			if ( 'customer-logout' === $endpoint ) {
				$out[ self::MENU_ITEM ] = __( 'Quotes, invoices and visits', 'well-done-suite-connector' );
				$added                  = true;
			}
			$out[ $endpoint ] = $label;
		}
		if ( ! $added ) {
			$out[ self::MENU_ITEM ] = __( 'Quotes, invoices and visits', 'well-done-suite-connector' );
		}
		return $out;
	}

	/**
	 * The menu item goes straight to the hosted portal, in the same tab. WooCommerce asks for every menu item's
	 * address; only this one is answered here.
	 *
	 * @param mixed  $url      The address WooCommerce built.
	 * @param string $endpoint The menu item.
	 * @return mixed
	 */
	public static function menu_item_url( $url, $endpoint = '' ) {
		if ( self::MENU_ITEM !== $endpoint ) {
			return $url;
		}
		$portal = self::hosted_url();
		return '' !== $portal ? $portal : $url;
	}

	/** One sentence on the My Account dashboard that says where the customer's quotes, invoices, orders and visits are. */
	public static function render_dashboard_link(): void {
		$url = self::hosted_url();
		if ( '' === $url ) {
			return;
		}
		$shown = (string) preg_replace( '#^https://#', '', untrailingslashit( $url ) );
		printf(
			'<p class="welldosu-portal-link">%s</p>',
			wp_kses(
				sprintf(
					/* translators: %s: link to the customer portal, shown as its address */
					__( 'Your quotes, invoices, orders and visits are in your customer portal: %s.', 'well-done-suite-connector' ),
					'<a href="' . esc_url( $url ) . '" rel="noopener">' . esc_html( $shown ) . '</a>'
				),
				array(
					'a' => array(
						'href' => array(),
						'rel'  => array(),
					),
				)
			)
		);
	}

	/**
	 * The notice a saved or refused choice leaves on the connection screen. Returns false for a notice that is
	 * not about the portal.
	 *
	 * @param string $notice The `welldosu_notice` value.
	 */
	public static function render_notice( string $notice ): bool {
		$saved  = array(
			'portal_hosted' => __( 'Saved. Your customers use the Well Done Suite customer portal, and My Account links to it.', 'well-done-suite-connector' ),
			'portal_own'    => __( 'Saved. My Account shows your customer portal, connected to Well Done Suite.', 'well-done-suite-connector' ),
			'portal_off'    => __( 'Saved. My Account shows the standard WooCommerce account page.', 'well-done-suite-connector' ),
		);
		$failed = array(
			'portal_pick' => __( 'Choose one of the two options first.', 'well-done-suite-connector' ),
			'portal_woo'  => __( 'WooCommerce is not active on this site, so My Account cannot show the customer portal.', 'well-done-suite-connector' ),
			'portal_pair' => __( 'Connect this site to Well Done Suite first.', 'well-done-suite-connector' ),
		);
		if ( isset( $saved[ $notice ] ) ) {
			echo '<div class="welldosu-notice welldosu-notice--positive" role="status"><p>' . esc_html( $saved[ $notice ] ) . '</p></div>';
			return true;
		}
		if ( isset( $failed[ $notice ] ) ) {
			echo '<div class="welldosu-notice welldosu-notice--error" role="alert"><p>' . esc_html( $failed[ $notice ] ) . '</p></div>';
			return true;
		}
		return false;
	}

	/** The Customer portal card on the connection screen: a choice of two, and a way back to the standard page. */
	public static function render_settings_card(): void {
		$choice  = self::choice();
		$woo     = self::woocommerce_ready();
		$config  = self::config();
		$known   = is_array( $config );
		$on      = $known && ! empty( $config['module_active'] ) && ! empty( $config['active'] );
		$address = $known ? (string) ( $config['portal_url'] ?? '' ) : '';
		$shown   = '' !== $address ? (string) preg_replace( '#^https://#', '', untrailingslashit( $address ) ) : '';
		$own_on  = self::active();
		$hosted  = '' !== self::hosted_url();
		$live    = $own_on || $hosted;
		$agreed  = $known && ( $config['choice'] ?? '' ) === $choice;
		?>
		<div class="welldosu-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_CHOICE ); ?>">
				<?php wp_nonce_field( self::NONCE_CHOICE ); ?>
				<div class="welldosu-card-body">
					<div class="welldosu-card-title-row">
						<h2 class="welldosu-card-heading"><?php esc_html_e( 'Customer portal', 'well-done-suite-connector' ); ?></h2>
						<span class="welldosu-status <?php echo esc_attr( $live ? 'welldosu-status--connected' : 'welldosu-status--disconnected' ); ?>">
							<span class="welldosu-status-dot"></span>
							<?php
							if ( $own_on ) {
								esc_html_e( 'On My Account', 'well-done-suite-connector' );
							} elseif ( $hosted ) {
								esc_html_e( 'Linked from My Account', 'well-done-suite-connector' );
							} else {
								esc_html_e( 'Off', 'well-done-suite-connector' );
							}
							?>
						</span>
					</div>
					<p><?php esc_html_e( 'How should your customers get their quotes, invoices, orders and visits?', 'well-done-suite-connector' ); ?></p>

					<fieldset class="welldosu-choice">
						<legend class="screen-reader-text"><?php esc_html_e( 'How your customers get their customer portal', 'well-done-suite-connector' ); ?></legend>

						<label class="welldosu-choice-option">
							<input type="radio" name="welldosu_portal_choice" value="<?php echo esc_attr( self::CHOICE_HOSTED ); ?>" <?php checked( self::CHOICE_HOSTED, $choice ); ?>>
							<span>
								<strong><?php esc_html_e( 'The Well Done Suite customer portal', 'well-done-suite-connector' ); ?></strong>
								<span class="welldosu-choice-help">
									<?php
									if ( '' !== $shown ) {
										printf(
											/* translators: %s: the address of the customer portal */
											esc_html__( 'Your customers open their quotes, invoices, orders and visits at %s. Your WooCommerce My Account page stays as it is and gets a link to it.', 'well-done-suite-connector' ),
											'<code>' . esc_html( $shown ) . '</code>'
										);
									} else {
										esc_html_e( 'Your customers open their quotes, invoices, orders and visits at your Well Done Suite portal address. Your WooCommerce My Account page stays as it is and gets a link to it.', 'well-done-suite-connector' );
									}
									?>
								</span>
							</span>
						</label>

						<label class="welldosu-choice-option">
							<input type="radio" name="welldosu_portal_choice" value="<?php echo esc_attr( self::CHOICE_OWN ); ?>" <?php checked( self::CHOICE_OWN, $choice ); ?> <?php disabled( ! $woo ); ?>>
							<span>
								<strong><?php esc_html_e( 'My own customer portal, connected to Well Done Suite', 'well-done-suite-connector' ); ?></strong>
								<span class="welldosu-choice-help"><?php esc_html_e( 'Your WooCommerce My Account page shows what is kept in Well Done Suite (quotes, invoices, support requests, bookings) next to the shop orders. Sign-in, registration and passwords stay in WordPress.', 'well-done-suite-connector' ); ?></span>
								<?php if ( ! $woo ) : ?>
									<span class="welldosu-choice-help"><strong><?php esc_html_e( 'WooCommerce is not active on this site, so there is no My Account page to connect.', 'well-done-suite-connector' ); ?></strong></span>
								<?php endif; ?>
							</span>
						</label>
					</fieldset>

					<?php if ( '' === $choice ) : ?>
						<p class="welldosu-choice-state"><?php esc_html_e( 'Not chosen. Customers see the standard WooCommerce account page.', 'well-done-suite-connector' ); ?></p>
					<?php elseif ( $own_on ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'On. My Account shows your customer portal.', 'well-done-suite-connector' ); ?></strong></p>
					<?php elseif ( $hosted ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'On. My Account links to your customer portal.', 'well-done-suite-connector' ); ?></strong></p>
					<?php elseif ( self::CHOICE_OWN === $choice && ! $woo ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'Chosen here, but WooCommerce is not active, so customers see the standard account page.', 'well-done-suite-connector' ); ?></strong></p>
					<?php elseif ( ! $known ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'Chosen here. Well Done Suite could not be reached just now, so customers see the standard account page. This screen asks again every few minutes.', 'well-done-suite-connector' ); ?></strong></p>
					<?php elseif ( ! $on ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'Chosen here. The customer portal is switched off in Well Done Suite, so customers see the standard account page until it is switched on.', 'well-done-suite-connector' ); ?></strong></p>
					<?php elseif ( ! $agreed ) : ?>
						<p class="welldosu-choice-state"><strong><?php esc_html_e( 'Chosen here. Well Done Suite has not confirmed it yet, so customers still see the standard account page. Reload this screen in a minute.', 'well-done-suite-connector' ); ?></strong></p>
					<?php endif; ?>

					<p class="welldosu-legal"><?php esc_html_e( 'Both options need this site to be connected. Adding ?welldosu_classic=1 to the My Account address always shows the standard page.', 'well-done-suite-connector' ); ?></p>
				</div>
				<div class="welldosu-card-footer welldosu-card-footer-row">
					<span>
						<button type="submit" name="welldosu_portal_action" value="save" class="welldosu-btn welldosu-btn-primary"><?php esc_html_e( 'Save', 'well-done-suite-connector' ); ?></button>
						<?php if ( '' !== $choice ) : ?>
							<button type="submit" name="welldosu_portal_action" value="standard" class="welldosu-btn-quiet"><?php esc_html_e( 'Use the standard account page', 'well-done-suite-connector' ); ?></button>
						<?php endif; ?>
					</span>
					<?php if ( $own_on && $woo ) : ?>
						<p class="welldosu-legal"><a href="<?php echo esc_url( (string) wc_get_page_permalink( 'myaccount' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open My Account', 'well-done-suite-connector' ); ?></a></p>
					<?php elseif ( $hosted ) : ?>
						<p class="welldosu-legal"><a href="<?php echo esc_url( $address ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the customer portal', 'well-done-suite-connector' ); ?></a></p>
					<?php endif; ?>
				</div>
			</form>
		</div>
		<?php
	}
}
