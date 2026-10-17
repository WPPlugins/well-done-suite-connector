<?php
/**
 * The cookie notice on this site, set from the console.
 *
 *  - GET  /wds/v1/privacy         — the notice settings and the state of the privacy notice page.
 *  - PUT  /wds/v1/privacy/banner  — the console saves the notice settings here.
 *  - POST /wds/v1/privacy/notice  — publishes a privacy & cookies notice page the console wrote and
 *                                   points Settings → Privacy at it. An existing page is never
 *                                   overwritten: the page set there may be somebody's terms.
 *  - POST /welldosu/v1/consent    — public; a visitor's answer, passed on to the console's consent
 *                                   log as a signed `site.consent` event.
 *
 * Nothing is shown to visitors until the notice is switched on in the console. Where the Well Done
 * Suite plugin or the Well Done Suite Website plugin already draws a notice, this one stays out.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The cookie notice and the privacy notice page. */
final class Welldosu_Connector_Privacy {

	/** Notice settings, as last saved from the console. */
	public const OPTION = 'welldosu_consent_banner';

	/** The visitor's own record of their answer: a random id, what they granted, when. */
	private const COOKIE = 'welldosu_consent';

	/** Where answers go in the console. */
	private const OUTBOX_PATH = '/v1/connector/outbox';

	/** Register the public hooks. Called from Welldosu_Connector::boot(). */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		if ( self::other_notice_active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'render' ), 5 );
		add_action( 'init', array( self::class, 'suppress_theme_notice' ), 20 );
	}

	/** Whether another Well Done Suite plugin already draws a notice on this site. */
	private static function other_notice_active(): bool {
		return defined( 'WELL_DONE_SUITE_VERSION' ) || class_exists( 'WDS_Website_Standalone' );
	}

	/** Register the signed console routes and the public answer route. */
	public static function register_routes(): void {
		register_rest_route(
			'wds/v1',
			'/privacy',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_state' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
		register_rest_route(
			'wds/v1',
			'/privacy/banner',
			array(
				'methods'             => 'PUT',
				'callback'            => array( self::class, 'save_banner' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
		register_rest_route(
			'wds/v1',
			'/privacy/notice',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'publish_notice' ),
				'permission_callback' => array( 'Welldosu_Connector_Auth', 'verify' ),
			)
		);
		register_rest_route(
			'welldosu/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'record_answer' ),
				// A visitor has no account and no nonce. The answer carries only a random id and a choice.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The notice settings, with the defaults filled in.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$settings = array(
			'enabled'               => false,
			'position'              => 'bottom',
			'title'                 => 'This site uses cookies',
			'body'                  => 'Necessary cookies keep the site working. With your say-so we also measure which pages lead to enquiries. You can change your mind at any time.',
			'accept_label'          => 'Accept',
			'reject_label'          => 'Necessary only',
			'policy_label'          => 'Privacy notice',
			'purposes'              => array( 'analytics' ),
			'suppress_theme_notice' => true,
		);
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $settings;
		}
		foreach ( $settings as $key => $value ) {
			if ( array_key_exists( $key, $stored ) ) {
				$settings[ $key ] = is_array( $value ) ? (array) $stored[ $key ] : $stored[ $key ];
			}
		}
		return $settings;
	}

	/**
	 * GET /wds/v1/privacy.
	 *
	 * @param \WP_REST_Request $request REST request (unused; required by the REST callback signature).
	 * @return \WP_REST_Response
	 */
	public static function get_state( \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		return new \WP_REST_Response( self::state(), 200 );
	}

	/**
	 * PUT /wds/v1/privacy/banner — keep the settings the console sent.
	 *
	 * @param \WP_REST_Request $request Signed request whose JSON body holds the settings.
	 * @return \WP_REST_Response
	 */
	public static function save_banner( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}
		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'manage_options' ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot change site settings.' ), 403 );
		}
		$input    = (array) $request->get_json_params();
		$settings = self::settings();
		foreach ( array( 'enabled', 'suppress_theme_notice' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$settings[ $key ] = (bool) $input[ $key ];
			}
		}
		if ( isset( $input['position'] ) && in_array( $input['position'], array( 'bottom', 'corner' ), true ) ) {
			$settings['position'] = (string) $input['position'];
		}
		foreach ( array( 'title', 'accept_label', 'reject_label', 'policy_label' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$settings[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		if ( isset( $input['body'] ) && is_scalar( $input['body'] ) ) {
			$settings['body'] = sanitize_textarea_field( (string) $input['body'] );
		}
		if ( isset( $input['purposes'] ) && is_array( $input['purposes'] ) ) {
			$settings['purposes'] = array_values( array_filter( array_map( 'sanitize_key', $input['purposes'] ) ) );
		}
		update_option( self::OPTION, $settings, false );
		if ( self::other_notice_active() ) {
			// The plugin drawing the notice here reads its own option, with the same keys.
			update_option( 'well_done_suite_consent_banner', $settings, false );
		}
		self::purge_page_caches();
		$response = new \WP_REST_Response( self::state(), 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * POST /wds/v1/privacy/notice — publish the page the console wrote and point Settings → Privacy at it.
	 *
	 * Updates the page only when it is the one this route made before; otherwise a new page is created
	 * and the old one is left exactly as it was.
	 *
	 * @param \WP_REST_Request $request Signed request with `title` and `content` (block markup).
	 * @return \WP_REST_Response
	 */
	public static function publish_notice( \WP_REST_Request $request ): \WP_REST_Response {
		$cached = Welldosu_Connector_Rest::check_idempotency( $request );
		if ( null !== $cached ) {
			return $cached;
		}
		$replay = Welldosu_Connector_Auth::record_write( $request );
		if ( is_wp_error( $replay ) ) {
			return new \WP_REST_Response( array( 'error' => $replay->get_error_message() ), 401 );
		}
		// Setting which page is the privacy policy is its own capability in WordPress.
		if ( ! Welldosu_Connector_Rest::authorized_user_can( 'manage_privacy_options' ) ) {
			return new \WP_REST_Response( array( 'error' => 'The user who connected this site cannot change the privacy policy page.' ), 403 );
		}
		$input   = (array) $request->get_json_params();
		$title   = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		$content = wp_kses_post( (string) ( $input['content'] ?? '' ) );
		if ( '' === $title || '' === trim( $content ) ) {
			return new \WP_REST_Response( array( 'error' => 'The notice needs a title and some text.' ), 422 );
		}

		$current = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$payload = array(
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'page',
		);
		if ( $current <= 0 || '1' !== (string) get_post_meta( $current, '_welldosu_privacy_notice', true ) ) {
			// A page made here before, since unset as the privacy page: update it rather than add another.
			$earlier = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'meta_key'       => '_welldosu_privacy_notice', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One flagged page per site.
					'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One flagged page per site.
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$current = $earlier ? (int) $earlier[0] : $current;
		}
		$ours   = $current > 0 && '1' === (string) get_post_meta( $current, '_welldosu_privacy_notice', true );
		$result = Welldosu_Connector_Rest::with_authorized_user(
			'publish_pages',
			static function ( int $user_id ) use ( $payload, $ours, $current ) {
				if ( $ours ) {
					$payload['ID'] = $current;
					return wp_update_post( wp_slash( $payload ), true );
				}
				$payload['post_name']   = 'privacy-notice';
				$payload['post_author'] = $user_id;
				return wp_insert_post( wp_slash( $payload ), true );
			}
		);
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			return new \WP_REST_Response( array( 'error' => $result->get_error_message() ), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500 );
		}
		if ( ! $result ) {
			return new \WP_REST_Response( array( 'error' => 'WordPress could not save the page.' ), 500 );
		}
		update_post_meta( (int) $result, '_welldosu_privacy_notice', '1' );
		update_option( 'wp_page_for_privacy_policy', (int) $result );
		clean_post_cache( (int) $result );
		self::purge_page_caches();
		$response = new \WP_REST_Response( self::state(), 200 );
		Welldosu_Connector_Rest::save_idempotency( $request, $response );
		return $response;
	}

	/**
	 * Clear full-page caches, so visitors see the notice and the privacy link as soon as they change.
	 *
	 * The notice is printed into every page, and a page cache would keep serving pages from before
	 * the change. Each call is that cache plugin's own public purge, and does nothing without it.
	 */
	private static function purge_page_caches(): void {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
	}

	/**
	 * What the console shows: the settings, the privacy notice page, and whether the theme has its own notice.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		return array(
			'settings'     => self::settings(),
			'policy'       => self::policy_state(),
			'theme_notice' => is_array( get_option( 'mfn-opts' ) ),
			'drawn_here'   => ! self::other_notice_active(),
		);
	}

	/**
	 * The privacy page the notice links to. WordPress's own "Suggested text" draft does not count.
	 *
	 * @return array{id:int,title:string,status:string,url:string,is_suggested:bool,usable:bool}
	 */
	private static function policy_state(): array {
		$id    = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		$empty = array(
			'id'           => 0,
			'title'        => '',
			'status'       => '',
			'url'          => '',
			'is_suggested' => false,
			'usable'       => false,
		);
		$post  = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post ) {
			return $empty;
		}
		$content      = (string) $post->post_content;
		$is_suggested = str_contains( $content, 'privacy-policy-tutorial' ) || str_contains( $content, 'Suggested text:' );
		$usable       = 'publish' === $post->post_status && ! $is_suggested;
		return array(
			'id'           => $id,
			'title'        => (string) $post->post_title,
			'status'       => (string) $post->post_status,
			'url'          => $usable ? (string) get_permalink( $id ) : '',
			'is_suggested' => $is_suggested,
			'usable'       => $usable,
		);
	}

	/** Load the notice's script and style, only while the notice is switched on. */
	public static function enqueue(): void {
		$settings = self::settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}
		wp_enqueue_style( 'welldosu-consent', plugins_url( 'assets/consent/consent.css', WELLDOSU_FILE ), array(), WELLDOSU_VERSION );
		wp_enqueue_script( 'welldosu-consent', plugins_url( 'assets/consent/consent.js', WELLDOSU_FILE ), array(), WELLDOSU_VERSION, true );
		wp_add_inline_script(
			'welldosu-consent',
			'window.WDS_CONSENT=' . wp_json_encode(
				array(
					'cookie'   => self::COOKIE,
					'endpoint' => esc_url_raw( rest_url( 'welldosu/v1/consent' ) ),
					'purposes' => array_values( (array) $settings['purposes'] ),
				)
			) . ';',
			'before'
		);
	}

	/** The notice, rendered hidden; the script shows it only to a visitor who has not answered yet. */
	public static function render(): void {
		$settings = self::settings();
		if ( empty( $settings['enabled'] ) || is_admin() ) {
			return;
		}
		$policy = self::policy_state();
		?>
		<div class="wds-consent wds-consent--<?php echo esc_attr( (string) $settings['position'] ); ?>" data-wds-consent hidden role="dialog" aria-live="polite" aria-label="<?php echo esc_attr( (string) $settings['title'] ); ?>">
			<div class="wds-consent__text">
				<b><?php echo esc_html( (string) $settings['title'] ); ?></b>
				<p><?php echo esc_html( (string) $settings['body'] ); ?></p>
				<?php if ( '' !== $policy['url'] ) : ?>
					<a href="<?php echo esc_url( $policy['url'] ); ?>"><?php echo esc_html( (string) $settings['policy_label'] ); ?></a>
				<?php endif; ?>
			</div>
			<div class="wds-consent__actions">
				<?php /* Refusing is as prominent as accepting, or the answer is not freely given. */ ?>
				<button type="button" data-wds-consent-reject><?php echo esc_html( (string) $settings['reject_label'] ); ?></button>
				<button type="button" data-wds-consent-accept class="is-primary"><?php echo esc_html( (string) $settings['accept_label'] ); ?></button>
			</div>
		</div>
		<button type="button" class="wds-consent-reopen" data-wds-consent-reopen hidden aria-label="<?php esc_attr_e( 'Cookie settings', 'well-done-suite-connector' ); ?>" title="<?php esc_attr_e( 'Cookie settings', 'well-done-suite-connector' ); ?>"><span aria-hidden="true">🍪</span></button>
		<?php
	}

	/** BeTheme's own cookie bar would ask the same question twice. */
	public static function suppress_theme_notice(): void {
		$settings = self::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['suppress_theme_notice'] ) ) {
			return;
		}
		add_filter(
			'option_mfn-opts',
			static function ( $value ) {
				if ( ! is_array( $value ) ) {
					return $value;
				}
				foreach ( array( 'cookies', 'cookies-enable', 'gdpr', 'gdpr-enable' ) as $key ) {
					if ( array_key_exists( $key, $value ) ) {
						$value[ $key ] = 0;
					}
				}
				return $value;
			}
		);
	}

	/**
	 * POST /welldosu/v1/consent — pass a visitor's answer to the console, with the words they were shown.
	 *
	 * @param \WP_REST_Request $request Public request: `id` (random), `granted` (purposes), `url` (path).
	 * @return \WP_REST_Response
	 */
	public static function record_answer( \WP_REST_Request $request ): \WP_REST_Response {
		$settings = self::settings();
		$body     = (array) $request->get_json_params();
		$visitor  = substr( sanitize_key( (string) ( $body['id'] ?? '' ) ), 0, 64 );
		if ( '' === $visitor || empty( $settings['enabled'] ) ) {
			return new \WP_REST_Response( array( 'recorded' => false ), 200 );
		}
		$purposes = array_values( array_filter( array_map( 'sanitize_key', (array) $settings['purposes'] ) ) );
		$granted  = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $body['granted'] ?? array() ) ), $purposes ) );
		$path     = '/' . ltrim( (string) wp_parse_url( (string) ( $body['url'] ?? '' ), PHP_URL_PATH ), '/' );
		$sent     = self::send_event(
			array(
				'event'       => 'site.consent',
				'object_id'   => $visitor . '-' . wp_generate_uuid4(),
				'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'payload'     => array(
					'visitor'  => $visitor,
					'purposes' => $purposes,
					'granted'  => $granted,
					'text'     => trim( (string) $settings['title'] . ' — ' . (string) $settings['body'] ),
					'url'      => home_url( $path ),
				),
			)
		);
		return new \WP_REST_Response( array( 'recorded' => $sent ), 200 );
	}

	/**
	 * Sign one event into the console outbox: timestamp|METHOD|path|body, as the console verifies.
	 *
	 * @param array<string, mixed> $event Event envelope.
	 * @return bool Whether the console accepted it.
	 */
	private static function send_event( array $event ): bool {
		$tenant = (string) get_option( Welldosu_Connector_Pairing::OPTION_TENANT_ID, '' );
		$secret = (string) get_option( Welldosu_Connector_Auth::OPTION_SECRET, '' );
		if ( '' === $tenant || '' === $secret ) {
			return false;
		}
		$event['tenant_id'] = $tenant;
		$body               = (string) wp_json_encode( $event );
		$timestamp          = (string) time();
		$response           = wp_remote_post(
			trailingslashit( WELLDOSU_API_BASE ) . ltrim( self::OUTBOX_PATH, '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'    => 'application/json',
					'X-WDS-Tenant-Id' => $tenant,
					'X-WDS-Timestamp' => $timestamp,
					'X-WDS-Signature' => hash_hmac( 'sha256', $timestamp . '|POST|' . self::OUTBOX_PATH . '|' . $body, $secret ),
				),
				'body'        => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		return $status >= 200 && $status < 300;
	}
}
