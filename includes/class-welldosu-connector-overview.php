<?php
/**
 * Site overview and external-service disclosure.
 *
 * @package Welldosu_Connector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shows administrators exactly what the public connector exposes. */
final class Welldosu_Connector_Overview {

	/** Overview screen slug (options-general.php?page=…). */
	private const PAGE_SLUG = 'well-done-suite-connector-overview';

	/** Register admin-menu and asset hooks. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
	}

	/** Add suggested text to the WordPress privacy-policy guide. */
	public static function add_privacy_policy_content(): void {
		$paragraphs = array(
			__( 'When an administrator connects this site to Well Done Suite, the Well Done Suite service can read: posts, pages and other public content, including drafts and private or trashed items; the site name, tagline, address, language, time zone, date and time format and first day of the week; the name, login and roles of the administrator who connected the site; and, when WooCommerce is active, the product catalogue and orders. Order data includes order and customer identifiers, totals, payment-method labels, billing and delivery name, company, address, phone number and email address, the delivery method chosen, line items, customer notes, order notes and tracking.', 'well-done-suite-connector' ),
			__( 'The service can also create and update content, move content to the trash, create draft products, update product details, add images or PDF files to the media library, and change an order’s status, add order notes and record its tracking. Every change is checked against the WordPress permissions of the administrator who connected the site.', 'well-done-suite-connector' ),
			__( 'Pages that contain a Well Done Suite form shortcode show the form in a frame loaded from api.welldonesuite.com. The visitor’s browser sends its IP address and browser details to that service, and the answers a visitor submits — such as name, email address, phone number, message, a chosen appointment time and a consent choice — are stored by Well Done Suite for the site owner.', 'well-done-suite-connector' ),
			__( 'If the customer portal is shown on the My Account page, a signed-in customer who opens it is identified to Well Done Suite by their WordPress user ID, email address and display name, in a token signed by this site that expires after two minutes. The token also says whether this site could prove the customer reads that mailbox, which it records as the email address the customer set their password through the link e-mailed to; when it cannot, the portal asks the customer a quick question before it shows anything. Their browser then loads their own orders, quotes, invoices, support requests and bookings from api.welldonesuite.com, sending its IP address and browser details like any web request. Messages and support requests the customer writes in the portal are stored by Well Done Suite for the site owner. Sign-in, registration and passwords stay in WordPress.', 'well-done-suite-connector' ),
			__( 'The connector never sends passwords or password hashes, other users’ details, private keys, payment card or bank-account data, gateway credentials or WordPress options other than those listed above. Disconnecting removes the local connection credentials.', 'well-done-suite-connector' ),
		);
		$content    = '';
		foreach ( $paragraphs as $paragraph ) {
			$content .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		wp_add_privacy_policy_content( 'Well Done Suite Connector', wp_kses_post( $content ) );
	}

	/**
	 * Enqueue styles only on the connector overview.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue_assets( string $hook ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'welldosu-admin',
			plugin_dir_url( WELLDOSU_FILE ) . 'assets/css/admin.css',
			array(),
			WELLDOSU_VERSION
		);
	}

	/** Add the overview page under Settings. */
	public static function add_menu(): void {
		add_options_page(
			__( 'Well Done Suite — Overview', 'well-done-suite-connector' ),
			__( 'Well Done Suite — Overview', 'well-done-suite-connector' ),
			'manage_options',
			self::PAGE_SLUG,
			array( self::class, 'render_page' )
		);
	}

	/** Render the overview page. */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wp_version;
		$woo_active = class_exists( 'WooCommerce' );
		$paired     = Welldosu_Connector_Pairing::is_paired();
		$icon_url   = plugin_dir_url( WELLDOSU_FILE ) . 'assets/img/wd-icon.svg';
		$links      = array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
		?>
		<div class="wrap welldosu-page-wrap">
			<div class="welldosu-page-header">
				<span class="welldosu-mark" aria-hidden="true"><img src="<?php echo esc_url( $icon_url ); ?>" alt="" width="36" height="36"></span>
				<h1>Well Done<span>SUITE</span></h1>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'About this connector', 'well-done-suite-connector' ); ?></h2>
					<p><?php esc_html_e( 'The connector links this site to the Well Done Suite hosted console so you can manage pages, posts and your WooCommerce catalogue there, see your shop orders and move them along — status, notes and tracking — and place console-built forms on your pages.', 'well-done-suite-connector' ); ?></p>
					<p><?php esc_html_e( 'The service never creates or changes WordPress users, changes WordPress settings, installs, activates or updates plugins or themes, runs downloaded code, creates, refunds, reprices or deletes orders, or permanently deletes anything. Content can only be moved to the trash.', 'well-done-suite-connector' ); ?></p>
					<p><?php esc_html_e( 'With the optional customer portal connected to My Account, customers sign in and register on My Account through WordPress’s and WooCommerce’s own functions (registration only when WooCommerce allows it), exactly as with the standard account form.', 'well-done-suite-connector' ); ?></p>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'External service', 'well-done-suite-connector' ); ?></h2>
					<p>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: 1: service link, 2: privacy link, 3: terms link. */
								__( 'Nothing is sent before an administrator clicks Connect. Pairing opens %1$s with this site’s address, a return address and a random five-minute code. After approval, the service sends signed HTTPS requests to the endpoints below and receives only what the requested endpoint returns. See the %2$s and %3$s.', 'well-done-suite-connector' ),
								'<a href="https://welldonesuite.com/" target="_blank" rel="noopener noreferrer">welldonesuite.com</a>',
								'<a href="https://welldonesuite.com/privacy-notice/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Notice', 'well-done-suite-connector' ) . '</a>',
								'<a href="https://welldonesuite.com/terms-conditions/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'well-done-suite-connector' ) . '</a>'
							),
							$links
						);
						?>
					</p>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Pairing and console:', 'well-done-suite-connector' ); ?> <code>app.welldonesuite.com</code></li>
						<li><?php esc_html_e( 'Signed requests, disconnect, forms and the customer portal:', 'well-done-suite-connector' ); ?> <code>api.welldonesuite.com</code></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'REST endpoints', 'well-done-suite-connector' ); ?></h2>
					<p><?php esc_html_e( 'These routes are not public data feeds, and their responses are sent with no-cache headers so page caches do not keep them. Except for the one-time pairing callback, every request needs an active connection, a current timestamp and a valid HMAC-SHA256 signature. Every write is also locked against replay and checked against the WordPress permissions of the administrator who approved the connection. A successful write can be safely retried for up to 24 hours with the same idempotency key.', 'well-done-suite-connector' ); ?></p>
					<table class="widefat striped welldosu-endpoint-table">
						<thead><tr>
							<th class="welldosu-endpoint-col"><?php esc_html_e( 'Endpoint', 'well-done-suite-connector' ); ?></th>
							<th><?php esc_html_e( 'Purpose', 'well-done-suite-connector' ); ?></th>
							<th class="welldosu-requirement-col"><?php esc_html_e( 'Protection', 'well-done-suite-connector' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( self::endpoints() as $row ) : ?>
								<tr><td><code><?php echo esc_html( $row[0] ); ?></code></td><td><?php echo esc_html( $row[1] ); ?></td><td><small><?php echo esc_html( $row[2] ); ?></small></td></tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'Forms on your pages', 'well-done-suite-connector' ); ?></h2>
					<p><?php esc_html_e( 'Enquiry forms, bookings, reservations and quote calculators built in the console can be added to any page with the shortcode the console gives you, for example:', 'well-done-suite-connector' ); ?> <code>[welldosu_form slug="contact"]</code></p>
					<p><?php esc_html_e( 'Only pages with the shortcode are affected. WordPress checks whether the form is switched on (sending only the tenant identifier and the form name, cached for five minutes), and the visitor’s browser loads the form in a frame from api.welldonesuite.com. The plugin loads no remote scripts or styles: its only front-end files are a small stylesheet and a script that fits the frame to the form’s height.', 'well-done-suite-connector' ); ?></p>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'Customer portal', 'well-done-suite-connector' ); ?></h2>
					<p><?php esc_html_e( 'Optional and off by default. Under Settings → Well Done Suite you choose one of two: the Well Done Suite customer portal, which opens at its own address while My Account stays as it is and gets a link to it, or your own customer portal, connected to Well Done Suite, where the WooCommerce My Account dashboard, its order pages and its sign-in form show the portal. The second uses WooCommerce template filters only; no page content is changed. Addresses, payment methods, downloads and account details stay on the standard WooCommerce pages.', 'well-done-suite-connector' ); ?></p>
					<p><?php esc_html_e( 'The portal on My Account is the plugin’s own script and stylesheet in assets/portal/ (readable source in assets/portal/src/). WordPress fetches the portal design from api.welldonesuite.com every five minutes, sending the My Account address, the plugin version, whether WooCommerce is active and which of the two you chose. A signed-in customer’s browser receives a two-minute token with their user ID, email address and display name, signed by this site, and loads their records from api.welldonesuite.com. The token says the address is verified only when this site can prove the customer reads that mailbox; otherwise the portal asks the customer a quick question first.', 'well-done-suite-connector' ); ?></p>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.10', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'A shop order now says how much of it was given back, and how much of that was VAT. The order total stays the original amount.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.9', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'An order taken in the console, such as a trade-counter sale, can come to this shop as a WooCommerce order, with the console’s order and invoice numbers on it. The console counted its stock, so WooCommerce never takes the units again.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'When the order is paid in the console it is marked paid here too, and a payment taken here marks it paid in the console. The invoice stays the console’s.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.8', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'A product category or tag renamed in the console is renamed here too, and keeps its address, description and place among the categories. Before, a new category was made and the old one stayed behind, empty.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'A category or tag deleted in the console is deleted here too, instead of staying behind with no products.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.7', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'The console now gets each shop order’s delivery address, phone number and the delivery method the customer chose, so the packer can book the courier they paid for.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'A tracking note is added to an order only when its tracking actually changes.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.6', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'The customer portal is now one choice of two under Settings → Well Done Suite: the Well Done Suite customer portal, or your own My Account page connected to Well Done Suite. There is no second switch in the console. A site that had the portal on keeps it, as the second choice.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'The signed hand-off to the portal says a customer’s email address is verified only when this site can prove it: the customer set their password through the link e-mailed to it. Otherwise the portal asks a quick question before it shows anything. A shop can assert verification another way with the welldosu_portal_email_verified filter.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.5', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'The console can put your Google Analytics 4 tag on this site. It waits for the visitor’s answer when the cookie notice asks about analytics, and is not added when another plugin already adds a Google tag.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.4.1', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Saving the cookie notice or publishing the privacy notice page clears the site’s page cache, so visitors see the change straight away.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.4', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'A cookie notice, set in the console under Settings → Privacy and shown here only once it is switched on there. Each answer goes to the business’s consent log as a random id, the purposes accepted and the words shown.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'The console can publish a privacy & cookies notice page and set it as the privacy policy page. A page the connector did not create is never changed.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.3', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'When the console sends a specification to a variable product, the response names each attribute that was left unchanged because the product’s variations are built from it.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.2', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Saving a specification on a variable product leaves the attributes its variations are built from exactly as they are, including attributes a variation uses even when they are not marked as variation attributes. A duplicate SKU no longer stops the update with a critical error; that field is left unchanged and the response says so.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.1', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Product updates from the console can set cross-sells and upsells by SKU, attributes (shared ones for filters, product-only ones for the rest of the specification), the SEO title and meta description, alt text on the product’s images, and a bundle with a discount. Attributes that make variations are never changed.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'The SEO title and description are kept in this plugin’s own product fields, and also written to Yoast SEO, Rank Math or SEOPress when that plugin is active; their fields are not touched while they are inactive. With no SEO plugin active, this plugin prints them on the product page.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'New shared attributes and values are created only when the administrator who connected the site may manage WooCommerce and product terms.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.6.0', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Shop orders can be moved along from the console: their status (pending payment, on hold, processing, completed or cancelled), order notes and tracking. Status changes go through WooCommerce, so its customer emails and stock changes happen as they do in wp-admin. Each change needs the administrator who connected the site to be allowed to edit shop orders. Orders are still never created, refunded, repriced or deleted from the console.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'One order now comes with its order notes, and every order with the tracking recorded in the console.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'What changed in 0.5.0', 'well-done-suite-connector' ); ?></h2>
					<ul class="welldosu-disclosure-list">
						<li><?php esc_html_e( 'Security: responses from the connector’s REST routes are sent with WordPress’s no-cache headers and mark the request with DONOTCACHEPAGE, which caching plugins such as LiteSpeed Cache read, so a page cache or host CDN in front of this site no longer stores them and serves them to someone else.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'Connecting works on hosts with a persistent object cache. The one-time pairing code is now kept in this site’s database instead of the object cache, which could drop it and make the approval fail as expired. The code still lasts five minutes, can be used once, and WP-Cron removes it when it expires.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'Optional customer portal on the WooCommerce My Account page, off by default.', 'well-done-suite-connector' ); ?></li>
						<li><?php esc_html_e( 'The orders endpoint can be narrowed to one customer by billing email, for that portal.', 'well-done-suite-connector' ); ?></li>
					</ul>
				</div>
			</div>

			<div class="welldosu-card">
				<div class="welldosu-card-body">
					<h2 class="welldosu-card-heading"><?php esc_html_e( 'System status', 'well-done-suite-connector' ); ?></h2>
					<table class="widefat welldosu-status-table"><tbody>
						<tr><td><?php esc_html_e( 'Connector version', 'well-done-suite-connector' ); ?></td><td><code><?php echo esc_html( WELLDOSU_VERSION ); ?></code></td></tr>
						<tr><td><?php esc_html_e( 'WordPress version', 'well-done-suite-connector' ); ?></td><td><code><?php echo esc_html( (string) $wp_version ); ?></code></td></tr>
						<tr><td>PHP</td><td><code><?php echo esc_html( PHP_VERSION ); ?></code></td></tr>
						<tr><td>WooCommerce</td><td class="<?php echo esc_attr( $woo_active ? 'welldosu-status-positive' : 'welldosu-status-muted' ); ?>"><?php echo esc_html( $woo_active ? __( 'Active', 'well-done-suite-connector' ) : __( 'Not active', 'well-done-suite-connector' ) ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Connection status', 'well-done-suite-connector' ); ?></td><td class="<?php echo esc_attr( $paired ? 'welldosu-status-positive' : 'welldosu-status-muted' ); ?>"><?php echo esc_html( $paired ? __( 'Connected', 'well-done-suite-connector' ) : __( 'Not connected', 'well-done-suite-connector' ) ); ?></td></tr>
					</tbody></table>
				</div>
				<div class="welldosu-card-footer welldosu-card-footer-row">
					<a href="<?php echo esc_url( Welldosu_Connector_Pairing::settings_url() ); ?>" class="welldosu-btn welldosu-btn-primary"><?php esc_html_e( 'Connection settings', 'well-done-suite-connector' ); ?></a>
					<a href="https://welldonesuite.com/wordpress-connector/" target="_blank" rel="noopener noreferrer" class="welldosu-btn"><?php esc_html_e( 'Connector documentation', 'well-done-suite-connector' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The public connector contract shown to administrators: endpoint, purpose, protection.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	private static function endpoints(): array {
		$read  = __( 'Signed read', 'well-done-suite-connector' );
		$write = __( 'Signed, replay-locked write; permission checked', 'well-done-suite-connector' );
		return array(
			array( 'GET /wds/v1/capabilities', __( 'Connector, WordPress, PHP and WooCommerce versions, and which features this site supports.', 'well-done-suite-connector' ), $read ),
			array( 'GET /wds/v1/settings', __( 'Site name, tagline, address, language, time zone, date and time format and first day of the week. Nothing else.', 'well-done-suite-connector' ), $read ),
			array( 'GET /wds/v1/me', __( 'Login, display name, roles and a fixed list of permission flags of the administrator who connected the site. No email address.', 'well-done-suite-connector' ), $read ),
			array( 'GET /wds/v1/content', __( 'Posts, pages and other public, REST-enabled content: title, body, excerpt, status, author ID, dates and address. Signed requests may ask for drafts, private or trashed items.', 'well-done-suite-connector' ), $read ),
			array( 'GET /wds/v1/content/{id}', __( 'One content item with the same fields.', 'well-done-suite-connector' ), $read ),
			array( 'POST /wds/v1/content', __( 'Create a post, page or other public, REST-enabled content item, attributed to the administrator who connected the site.', 'well-done-suite-connector' ), $write ),
			array( 'PATCH /wds/v1/content/{id}', __( 'Update the title, body, excerpt or status of a content item. Its author is kept.', 'well-done-suite-connector' ), $write ),
			array( 'DELETE /wds/v1/content/{id}', __( 'Move a content item to the trash. Refused when the trash is disabled; nothing is deleted permanently.', 'well-done-suite-connector' ), $write ),
			array( 'POST /wds/v1/media', __( 'Add one image (JPEG, PNG, GIF, WebP, AVIF) or PDF to the media library. The file’s real type must match its name.', 'well-done-suite-connector' ), $write ),
			array( 'GET /wds/v1/products', __( 'WooCommerce catalogue: names, descriptions, SKUs, prices, stock, categories, tags, images with alt text, variations, attributes, cross-sells, upsells, bundles, SEO title and description, and addresses.', 'well-done-suite-connector' ), $read ),
			array( 'GET /wds/v1/products/{id}', __( 'One product with the same fields.', 'well-done-suite-connector' ), $read ),
			array( 'POST /wds/v1/products', __( 'Create a draft simple product, or a hidden virtual product that stands for a service sold through quotes and bookings.', 'well-done-suite-connector' ), $write ),
			array( 'PATCH /wds/v1/products/{id}', __( 'Update a product’s name, descriptions, prices, SKU, stock, status, categories, tags, images and their alt text, attributes, cross-sells, upsells, bundle, SEO title and description, and listed variations. An image given as a web address is copied into the media library once. Never deletes a product or a variation.', 'well-done-suite-connector' ), $write ),
			array( 'PATCH /wds/v1/terms/{taxonomy}', __( 'Rename a product category or tag, or change its address, description or parent category, when it changes in the console. A rename keeps the category’s address unless the console sends a new one.', 'well-done-suite-connector' ), $write ),
			array( 'DELETE /wds/v1/terms/{taxonomy}', __( 'Delete a product category or tag deleted in the console. Its products keep everything else. WooCommerce’s default category is never deleted.', 'well-done-suite-connector' ), $write ),
			array( 'GET /wds/v1/orders', __( 'WooCommerce orders: order and customer IDs, status, totals, payment-method label, billing and delivery name, company, address, phone, email, delivery method, line items, dates (paid date included), customer note and tracking, and for an order taken in the console its Well Done Suite order and invoice numbers. Never card, bank or gateway data. Can be narrowed to one customer by user ID or billing email, for the customer portal.', 'well-done-suite-connector' ), $read ),
			array( 'POST /wds/v1/orders', __( 'Make the shop’s copy of an order taken in the console, such as a trade-counter sale: its lines (by product, or by name when the product is not in the shop), prices and total as the console has them, billing and delivery details, payment-method label, status, a customer note with the console’s order and invoice numbers, and those numbers as order meta. The same console order sent again returns the order already made. Its stock is marked as already reduced, because the console counted it, and WooCommerce never reduces, restores or adjusts stock for it. WooCommerce sends no e-mail for it.', 'well-done-suite-connector' ), $write ),
			array( 'GET /wds/v1/orders/{id}', __( 'One order with the same fields and its order notes.', 'well-done-suite-connector' ), $read ),
			array( 'PATCH /wds/v1/orders/{id}', __( 'Set an order to pending payment, on hold, processing, completed or cancelled through WooCommerce, which sends its usual customer emails; mark an order paid when it was paid in the console; add an order note, emailed by WooCommerce when it is for the customer; record a tracking number and link. An order taken in the console changes no stock and WooCommerce sends no e-mail for it. Never refunds, reprices or deletes an order.', 'well-done-suite-connector' ), $write ),
			array( 'GET /wds/v1/privacy', __( 'The cookie notice settings, which page is set as the privacy policy and whether it is published, and whether the theme has its own cookie notice.', 'well-done-suite-connector' ), $read ),
			array( 'PUT /wds/v1/privacy/banner', __( 'Save the cookie notice settings: shown or not, where, its wording and button labels, and whether the theme’s own notice is switched off.', 'well-done-suite-connector' ), $write ),
			array( 'POST /wds/v1/privacy/notice', __( 'Publish a privacy & cookies notice page and set it as the privacy policy page. A page this endpoint did not create is never changed; a new page is made instead.', 'well-done-suite-connector' ), $write ),
			array( 'GET /wds/v1/analytics/tag', __( 'The Google Analytics 4 measurement ID set from the console, whether the tag is on, and whether another plugin already adds a Google tag.', 'well-done-suite-connector' ), $read ),
			array( 'PUT /wds/v1/analytics/tag', __( 'Save the GA4 measurement ID and switch the tag on or off. Nothing else is changed.', 'well-done-suite-connector' ), $write ),
			array( 'POST /welldosu/v1/consent', __( 'Cookie notice: a visitor’s answer (a random id and the purposes they accepted), passed on to Well Done Suite as a signed event. Only while the notice is switched on.', 'well-done-suite-connector' ), __( 'Public; accepts only a random id and a choice', 'well-done-suite-connector' ) ),
			array( 'POST /wds/v1/pair', __( 'Store the tenant ID, a site-specific shared secret and the connecting administrator, only after checking an unused five-minute code that administrator created. The code is kept in this site’s database and removed when it is used or expires.', 'well-done-suite-connector' ), __( 'Single-use administrator code', 'well-done-suite-connector' ) ),
			array( 'POST /welldosu/v1/portal/handoff', __( 'Customer portal: a two-minute token, signed by this site, with the signed-in customer’s user ID, email address and display name, and whether this site can prove they read that mailbox.', 'well-done-suite-connector' ), __( 'Signed-in customer on this site (cookie and REST nonce); portal connected to My Account', 'well-done-suite-connector' ) ),
			array( 'POST /welldosu/v1/portal/login', __( 'Customer portal sign-in form: WordPress’s own wp_signon().', 'well-done-suite-connector' ), __( 'REST nonce from this site; portal connected to My Account', 'well-done-suite-connector' ) ),
			array( 'POST /welldosu/v1/portal/register', __( 'Customer portal registration form: WooCommerce’s own wc_create_new_customer(), only when WooCommerce allows registration on My Account.', 'well-done-suite-connector' ), __( 'REST nonce from this site; portal connected to My Account and WooCommerce registration switched on', 'well-done-suite-connector' ) ),
		);
	}
}
